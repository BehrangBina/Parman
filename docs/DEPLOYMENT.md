# Deployment plan — IMP theme to iranianmonarchy.info

Status: **plan only, nothing applied to production yet** (agreed 2026-10-09).
Production today: WordPress 7.1.3 on IONOS, plain Neve 4.2.3, membership form = Fluent Forms #3.

## 1. Code → GitHub (source of truth)

- Repository: `BehrangBina/Parman`. Work happens on `feature/desktop`.
- When ready: merge into **`master`** by pull request. `master` = what runs on the live site.
- Tag every release (`v1.0.0`, `v1.0.1`, …) so it is always clear which version is live and the
  previous one can be restored.

## 2. GitHub → website (how the theme reaches IONOS)

| Option | How | When |
|---|---|---|
| **A. Manual zip** (recommended first) | Build `imp-vX.Y.Z.zip` from the tag (`git archive` of `theme/imp`); an admin uploads it in Appearance → Themes → Upload | First release; no server access needed |
| **B. Automatic** (later) | GitHub Action uploads `theme/imp` over SFTP to IONOS when a release is tagged; credentials stored as GitHub secrets | When releases become frequent |

Only `theme/imp` is deployed. `tools/`, `docs/`, Docker files and `.env` never go to the server.

## 3. Rehearsal on staging

**Test site (set up 2026-10-17):** https://imp.iranianmonarchy.info/wordpress/ — a separate, empty
WordPress (not a copy of the live site) with our theme and the localhost test content. It holds no
real personal data.

How it was built (repeatable):
1. Plugins → Upload `dist/imp-staging-guard.zip` and activate **first**: blocks every outgoing email,
   hides the site from search engines, shows a red "TEST SITE" bar. Only acts on
   `imp.iranianmonarchy.info` (does nothing anywhere else).
2. Install the Neve theme and the Fluent Forms plugin (from wordpress.org), site language Persian.
3. Themes → Upload the theme zip and activate it. Build it from `master`:
   `git archive --format=zip --prefix=imp/ -o dist/imp-theme-<commit>.zip master:theme/imp`
4. Plugins → Upload `dist/imp-staging-setup.zip`, activate, Tools → **IMP staging setup** → button.
   It recreates pages, news (with images), issues, people, menus and form #3 from
   `tools/staging/imp-staging-setup/content/` — refresh that folder from localhost with
   `tools/export-staging-content.php` (see its header), then rebuild the zip.

To update the theme there: build a new zip and upload it (WordPress offers "Replace current with
uploaded").

A **full rehearsal** with a copy of the live site (IONOS clone or WPvivid) is optional. If done: guard
first (as a must-use plugin, before anyone opens the copy), password-protect the folder, deactivate
Super Page Cache (Cloudflare key), Optimole, Hyve and Feedzy, set UpdraftPlus to manual with no remote
storage, deactivate the digest snippet — and delete the copy afterwards (it holds members' personal data).

## 4. Release day on production (≈1–1.5 h, quiet time) — with the launch plugin

The content work is done by the **IMP launch** plugin (`tools/launch/imp-launch`, zip: `dist/imp-launch.zip`):
Tools → IMP launch lists every step with a preview of exactly what it will change; a step runs only on its
button, refuses to run twice and has an Undo. Rehearsed on the test site on 2026-10-28 with a snapshot of the
live site (all steps, Undo of form #3, live menu at 1024–1440 px).

0. **Backup**: UpdraftPlus → Backup Now (database + files) → download. Fluent Forms → Tools → Export form #3.
1. **Upload** the IMP theme zip (do **not** activate) and make sure IMP launch is the latest version.
2. Tools → IMP launch: read the previews, then run **A** (fee page), **B** (reader texts), **C** (people + photos),
   **D** (Nashriye issues). These are invisible or harmless while Neve is active.
3. **Activate the IMP theme** (Appearance → Themes).
4. Tools → IMP launch: run **E** (About intro), **I** (Nashriye intro), **H** (GTranslate flags in the header),
   **F** (form #3 Figma layout, automatic backup), **G** (digest snippet off → theme digest).
5. **Purge caches**: Super Page Cache / Cloudflare, WP-Optimize, Optimole.
6. **Check** on phone and desktop: home, About (people + photos), documents + reader, Nashriye (issues 1–2),
   news, statements, Hamyari + fee popup, contact, membership form (incl. phone + ID upload — Pro fields),
   GTranslate en/de/fa, menu. One test submission with your own email → office + welcome emails arrive →
   delete that entry.
7. Leave IMP launch active for a day (Undo), then deactivate and delete it.

The live menu (primary location) is used as is; on narrower desktops its 9 items shrink to fit beside the logo.

## 5. Rollback

- Any single step: its **Undo** button (form #3 is restored from the backup the step saved).
- Whole design: reactivate **Neve** (1 click); then Undo E and I to bring back the old About/Nashriye content.
- Digest: Undo G (reactivates the snippet). GTranslate: Undo H.
- Everything: UpdraftPlus restore.

## 6. Later releases

- **WhatsApp** — Meta Business account + approved templates (`imp_new_member`, `imp_welcome`), then
  `IMP_WHATSAPP_TOKEN`, `IMP_WHATSAPP_PHONE_ID`, `IMP_WHATSAPP_OFFICE` in the server's
  `wp-config.php` (never in git). Until then the module stays in test mode.
- **Housekeeping** — plugin/Neve updates, remove duplicate plugins (two statistics, two snippet
  plugins, Tumblr Importer, Use Any Font), remove the IONOS CVE mu-plugin after updating WordPress,
  personal admin accounts instead of one shared admin, decide on forms #4/#5/#6.
- **Automatic deploys** (option B).

## Open questions

- Does the IONOS plan include staging?
- Who has IONOS hosting access (SFTP/SSH, cron settings)?
- Manual zip releases first, or automatic deploys from the start?
