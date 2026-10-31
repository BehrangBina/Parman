# WP-Cron crash on iranianmonarchy.info: findings and requests for IONOS

## Summary

The site's WordPress scheduler (WP-Cron) has not run since **20 August 2026, 06:47 (server time)**.
Every request to `wp-cron.php` ends in a PHP fatal error ("There has been a critical error on this website",
HTTP 500). The public site, admin and forms work normally. Only scheduled tasks are affected: the weekly
membership digest email, plugin cleanups and statistics summaries.

We need two things from IONOS:

1. **Find and fix the fatal error in `wp-cron.php`.** Check the PHP error log, which we cannot see.
2. **Set up a real server cron job** that calls `wp-cron.php` every 15 minutes.

## Site facts

| Item | Value |
|---|---|
| Domain | https://iranianmonarchy.info |
| WordPress | 7.1.3 (auto-updated to 7.1 on 20 Aug 2026, 06:48) |
| PHP | 8.4 |
| WordPress path | `/home/www/iranianmonarchy-org/wordpress/` |
| Theme | IMP (child theme of Neve) |
| Page cache | `WP_CACHE` enabled; drop-in `wp-content/advanced-cache.php` (Super Page Cache and WP-Optimize are both active) |
| Must-use plugins | **IONOS WordPress Template Guard** 1.0.1 ("Temporary mitigation for CVE-2026-87902. Remove after updating WordPress and verifying the upstream fix."); **Burst REST API Optimizer** 1.0.0 |
| `DISABLE_WP_CRON` / `ALTERNATE_WP_CRON` | Not defined |
| `WP_DEBUG` / `WP_DEBUG_LOG` | Both off |

## Findings (tests done on 28 Oct 2026)

1. **WP Crontrol** (plugin) lists about 50 scheduled events. All of them are overdue since 20 Aug 2026
   06:47–09:00, including WordPress core events. Its spawn check reports:
   *"Unexpected HTTP response code: 500"*.
2. **Opening `https://iranianmonarchy.info/wp-cron.php` in a browser** shows WordPress's
   "critical error" page every time.
3. **No single event is the cause.** Even one-off events that WordPress removes before running them stay
   queued, so the crash happens **before any event runs**.
4. **It happens before normal plugins load.** We added a temporary Code Snippet that records any fatal error
   during cron (`wp_should_handle_php_error` filter). It recorded nothing, so the crash occurs before the
   snippet loads. That means it is in a must-use plugin, the `advanced-cache.php` drop-in, WordPress core,
   or a plugin that loads very early.
5. **WordPress sent no "technical issue" email.** WordPress only sends one when the error is in a normal
   plugin or theme. This also points to a must-use plugin, a drop-in or core.
6. **Burst Statistics is ruled out.** Switching it off did not change anything.
7. **Loopback requests are fine.** Site Health reports loopback and HTTPS as good.
8. **Timing:** the scheduler stopped at the same minute WordPress auto-updated itself to 7.1.

**Main suspect:** the IONOS must-use plugin **"IONOS WordPress Template Guard"** (CVE-2026-87902
mitigation). Its own description says to remove it after updating WordPress.
**Second suspect:** the `advanced-cache.php` drop-in.

## Requests

### 1. Find the fatal error

- Please check the **PHP error log** for requests to `/wp-cron.php` since 20 Aug 2026 and send us the
  exact error message (file and line).
- If logging is off, you can briefly turn it on in `wp-config.php`, call `wp-cron.php` once, and read
  `wp-content/debug.log`:
  ```php
  define( 'WP_DEBUG', true );
  define( 'WP_DEBUG_LOG', true );
  define( 'WP_DEBUG_DISPLAY', false );
  ```
  Please remove these lines again afterwards.

### 2. Fix it

- **If the error is in "IONOS WordPress Template Guard":** WordPress is now 7.1.3, so please remove or
  update this must-use plugin (`wp-content/mu-plugins/`) if the CVE-2026-87902 fix is part of 7.1.3.
- **If the error is in `advanced-cache.php`:** tell us. We can regenerate the file from the cache plugin's
  settings.
- **If the error is elsewhere:** please send us the error message.

**Check that it's fixed:** `https://iranianmonarchy.info/wp-cron.php?doing_wp_cron` returns an empty page
with HTTP 200, not the critical error page.

### 3. Set up a server cron job (after step 2 works)

- **Interval:** every 15 minutes
- **Command:** either of these
  ```
  wget -q -O /dev/null "https://iranianmonarchy.info/wp-cron.php?doing_wp_cron"
  ```
  ```
  curl -s "https://iranianmonarchy.info/wp-cron.php?doing_wp_cron" > /dev/null
  ```
  or with PHP CLI:
  ```
  cd /home/www/iranianmonarchy-org/wordpress && php wp-cron.php
  ```
- **Then** add this line to `wp-config.php`, above `/* That's all, stop editing! */`:
  ```php
  define( 'DISABLE_WP_CRON', true );
  ```
  Only add it once the cron job works. Otherwise no scheduled task will run at all.

If our hosting plan has no cron jobs, please tell us which plan includes them, or whether IONOS has another
way to call a URL on a schedule.

## What happens when it runs again

The first run will process the backlog since August. That includes plugin cleanups, statistics summaries
and update checks. Plugin auto-updates are off. WordPress core auto-updates are on, and core is already
up to date.

## Please send us back

- the exact fatal error message (file and line);
- what was changed (for example, the must-use plugin removed);
- whether the cron job is set up, and its interval.
