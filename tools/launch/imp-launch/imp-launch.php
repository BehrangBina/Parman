<?php
/**
 * Plugin Name: IMP launch
 * Description: One-time switch of iranianmonarchy.info to the IMP theme (Tools → IMP launch). Every step shows
 *              exactly what it will change, runs only when you press its button, and can be undone. It never
 *              deletes anything it did not create itself. Also exports / imports a snapshot (page texts, live
 *              menu, form #3 layout — no entries, no personal data) for the rehearsal on the test site.
 *              Deactivate and delete after the launch.
 * Version:     1.0.0
 */

defined( 'ABSPATH' ) || exit;

/**
 * Steps, state and the admin page. State lives in one option so a step can be undone later.
 */
final class IMP_Launch {

	const STATE  = 'imp_launch_state';
	const BACKUP = 'imp_launch_form3_backup';
	const PAGE   = 'imp-launch';
	const FORM   = 3;

	/** Step key => [title, when]. "before": safe while Neve is still active; "after": run once IMP is active. */
	const STEPS = array(
		'fee'      => array( 'A · صفحه هزینه هموندی (membership-fee)', 'before' ),
		'reader'   => array( 'B · متن خواننده برای مرامنامه و اساسنامه', 'before' ),
		'people'   => array( 'C · اعضای حزب: گروه‌ها، افراد و عکس‌ها', 'before' ),
		'issues'   => array( 'D · نشریه ایرانگرا: شماره ۱ و ۲', 'before' ),
		'about'    => array( 'E · درباره ما: فقط متن آغازین', 'after' ),
		'magazine' => array( 'I · نشریه ایرانگرا: فقط متن آغازین', 'after' ),
		'gtrans'   => array( 'H · GTranslate: پرچم‌ها در سربرگ (نه شناور)', 'after' ),
		'form'     => array( 'F · فرم هموندی #3: چیدمان فیگما (با پشتیبان)', 'after' ),
		'digest'   => array( 'G · گزارش هفتگی: از Code Snippet به پوسته', 'after' ),
	);

	/** Pages copied by the snapshot (decoded slugs). */
	const SNAPSHOT_PAGES = array( 'about-us', 'partys-motto', 'party-constitution', 'affidavit', 'نشریه-ایرانگرا', 'membership-form', 'membership-form-guide', 'donate', 'news', 'bcd31-contact-us' );

	/**
	 * Hook into WordPress.
	 */
	public static function register() {
		add_action( 'init', array( __CLASS__, 'register_types' ), 20 );
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_post_imp_launch', array( __CLASS__, 'handle' ) );
	}

	/**
	 * Steps C/D run while Neve is still active: register the theme's post types if the theme does not.
	 */
	public static function register_types() {
		if ( ! post_type_exists( 'imp_person' ) ) {
			register_post_type( 'imp_person', array( 'public' => false, 'supports' => array( 'title', 'thumbnail', 'page-attributes' ) ) );
		}
		if ( ! taxonomy_exists( 'imp_person_group' ) ) {
			register_taxonomy( 'imp_person_group', 'imp_person', array( 'public' => false, 'hierarchical' => true ) );
		}
		if ( ! post_type_exists( 'imp_issue' ) ) {
			register_post_type( 'imp_issue', array( 'public' => false, 'supports' => array( 'title', 'excerpt', 'thumbnail' ) ) );
		}
	}

	/* -------------------------------------------------------------------------------------------
	 * Admin page
	 * ----------------------------------------------------------------------------------------- */

	public static function menu() {
		add_management_page( 'IMP launch', 'IMP launch', 'manage_options', self::PAGE, array( __CLASS__, 'page' ) );
	}

	public static function page() {
		$state    = (array) get_option( self::STATE, array() );
		$imp_live = 'imp' === get_stylesheet();
		$notice   = get_transient( 'imp_launch_notice' );
		delete_transient( 'imp_launch_notice' );

		echo '<div class="wrap" dir="rtl"><h1>IMP launch</h1>';
		if ( $notice ) {
			echo '<div class="notice notice-info"><pre style="white-space:pre-wrap;margin:8px 0">' . esc_html( $notice ) . '</pre></div>';
		}
		echo '<p>پوسته فعال: <strong>' . esc_html( wp_get_theme()->get( 'Name' ) ) . '</strong>' . ( $imp_live ? ' ✅' : ' — گام‌های «پس از فعال‌سازی» هنوز غیرفعال‌اند.' ) . '</p>';
		echo '<p>ترتیب روز انتشار: A، B، C، D → فعال‌سازی پوسته IMP → E، I، H، F، G. هر گام را می‌توان برگرداند.</p>';
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>گام</th><th>چه خواهد شد (پیش‌نمایش)</th><th>وضعیت</th><th></th></tr></thead><tbody>';
		foreach ( self::STEPS as $key => $step ) {
			list( $title, $when ) = $step;
			$ran     = isset( $state[ $key ] );
			$blocked = 'after' === $when && ! $imp_live && ! $ran;
			try {
				$plan = self::plan( $key );
			} catch ( \Throwable $e ) {
				$plan = array( '⚠ ' . $e->getMessage() );
			}
			echo '<tr><td><strong>' . esc_html( $title ) . '</strong><br><small>' . ( 'after' === $when ? 'پس از فعال‌سازی پوسته' : 'پیش از فعال‌سازی' ) . '</small></td>';
			echo '<td><ul style="margin:0;list-style:disc;padding-inline-start:18px">';
			foreach ( $plan as $line ) {
				echo '<li>' . esc_html( $line ) . '</li>';
			}
			echo '</ul></td><td>' . ( $ran ? '✅ ' . esc_html( $state[ $key ]['time'] ) : '—' ) . '</td><td style="white-space:nowrap">';
			if ( ! $ran ) {
				self::button( 'run', $key, 'اجرا', $blocked );
			} else {
				self::button( 'undo', $key, 'برگرداندن', false, true );
			}
			echo '</td></tr>';
		}
		echo '</tbody></table>';

		echo '<h2>Snapshot (تمرین روی سایت آزمایشی)</h2><p>Export: متن برگه‌ها، منوی اصلی، چیدمان فرم #3 و تنظیمات GTranslate — بدون درخواست‌ها و بدون داده شخصی.</p>';
		self::button( 'export', '', 'دانلود snapshot', false );
		if ( defined( 'IMP_STAGING_GUARD' ) ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" style="margin-top:12px">';
			echo '<input type="hidden" name="action" value="imp_launch"><input type="hidden" name="do" value="import">';
			wp_nonce_field( 'imp_launch_import' );
			echo '<input type="file" name="snapshot" accept=".json"> ';
			submit_button( 'وارد کردن snapshot (فقط سایت آزمایشی)', 'secondary', 'submit', false );
			echo '</form>';
		}
		echo '</div>';
	}

	private static function button( $do, $step, $label, $disabled, $confirm = false ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		echo '<input type="hidden" name="action" value="imp_launch"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="step" value="' . esc_attr( $step ) . '">';
		wp_nonce_field( 'imp_launch_' . $do . $step );
		echo '<button class="button ' . ( 'run' === $do ? 'button-primary' : '' ) . '" type="submit"' . ( $disabled ? ' disabled' : '' ) . ( $confirm ? ' onclick="return confirm(\'برگرداندن این گام؟\')"' : '' ) . '>' . esc_html( $label ) . '</button></form>';
	}

	/**
	 * Run / undo / export / import.
	 */
	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( 'Not allowed.', 403 );
		}
		$do   = isset( $_POST['do'] ) ? sanitize_key( $_POST['do'] ) : '';
		$step = isset( $_POST['step'] ) ? sanitize_key( $_POST['step'] ) : '';
		check_admin_referer( 'import' === $do ? 'imp_launch_import' : 'imp_launch_' . $do . $step );

		if ( 'export' === $do ) {
			self::export();
		}
		$message = '';
		try {
			if ( 'import' === $do ) {
				$message = self::import();
			} elseif ( isset( self::STEPS[ $step ] ) && in_array( $do, array( 'run', 'undo' ), true ) ) {
				$message = 'run' === $do ? self::run( $step ) : self::undo( $step );
			}
		} catch ( \Throwable $e ) {
			$message = '⚠ ' . $e->getMessage();
			error_log( '[IMP launch] ' . $do . ' ' . $step . ' failed: ' . $e->getMessage() ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
		set_transient( 'imp_launch_notice', $message, 300 );
		wp_safe_redirect( admin_url( 'tools.php?page=' . self::PAGE ) );
		exit;
	}

	/* -------------------------------------------------------------------------------------------
	 * Steps
	 * ----------------------------------------------------------------------------------------- */

	private static function content( $file ) {
		$path = __DIR__ . '/content/' . $file;
		if ( ! is_readable( $path ) ) {
			throw new \RuntimeException( 'Missing bundled file: ' . $file );
		}
		return (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
	}

	private static function text_length( $html ) {
		return mb_strlen( trim( preg_replace( '/\s+/u', ' ', wp_strip_all_tags( strip_shortcodes( (string) $html ) ) ) ) );
	}

	private static function find_page( $slug ) {
		$page = get_page_by_path( $slug );
		return $page && 'trash' !== $page->post_status ? $page : null;
	}

	/** Reader texts: slug => bundled file. */
	private static function reader_pages() {
		return array(
			'partys-motto'       => 'maramname.html',
			'party-constitution' => 'asasname.html',
		);
	}

	/** Pages whose content becomes a short intro (E, I): step => [slug, file]. */
	private static function intro_pages() {
		return array(
			'about'    => array( 'about-us', 'about-intro.html' ),
			'magazine' => array( 'نشریه-ایرانگرا', 'magazine-intro.html' ),
		);
	}

	/**
	 * What a step would change, without changing anything.
	 *
	 * @param string $key Step.
	 * @return string[]
	 */
	public static function plan( $key ) {
		switch ( $key ) {
			case 'fee':
				return self::find_page( 'membership-fee' )
					? array( 'برگه membership-fee از قبل هست — کاری انجام نمی‌شود.' )
					: array( 'ساخت برگه «هزینه هموندی» (membership-fee) با متن حق هموندی (' . self::text_length( self::content( 'fee.html' ) ) . ' نویسه).' );
			case 'reader':
				$lines = array();
				foreach ( self::reader_pages() as $slug => $file ) {
					$page = self::find_page( $slug );
					if ( ! $page ) {
						$lines[] = $slug . ': برگه پیدا نشد ⚠';
					} elseif ( self::text_length( $page->post_content ) > 150 ) {
						$lines[] = $slug . ': از قبل متن دارد — کاری انجام نمی‌شود.';
					} else {
						$lines[] = $slug . ': افزودن متن (' . self::text_length( self::content( $file ) ) . ' نویسه) زیر محتوای فعلی (PDF/dFlip می‌ماند).';
					}
				}
				return $lines;
			case 'people':
				$data   = json_decode( self::content( 'people.json' ), true );
				$new_g  = array_filter( $data['groups'], function ( $g ) { return ! term_exists( $g['name'], 'imp_person_group' ); } );
				$new_p  = array_filter( $data['people'], function ( $p ) { return ! self::find_post( 'imp_person', $p['name'] ); } );
				$photos = count( array_filter( $new_p, function ( $p ) { return '' !== $p['photo']; } ) );
				return array( 'گروه‌های جدید: ' . count( $new_g ) . ' از ' . count( $data['groups'] ), 'افراد جدید: ' . count( $new_p ) . ' از ' . count( $data['people'] ) . ' (با عکس: ' . $photos . ')', 'پیوندهای اینستاگرام/X: «#» — بعداً در پیشخوان ویرایش می‌شوند.' );
			case 'issues':
				$issues = json_decode( self::content( 'issues.json' ), true );
				$lines  = array();
				foreach ( $issues as $issue ) {
					$lines[] = $issue['title'] . ': ' . ( self::find_post( 'imp_issue', $issue['title'] ) ? 'از قبل هست' : 'ساخته می‌شود (' . $issue['excerpt'] . ')' );
				}
				return $lines;
			case 'about':
			case 'magazine':
				list( $slug, $file ) = self::intro_pages()[ $key ];
				$page = self::find_page( $slug );
				if ( ! $page ) {
					return array( $slug . ': برگه پیدا نشد ⚠' );
				}
				return array( $slug . ': محتوا (' . self::text_length( $page->post_content ) . ' نویسه) با متن آغازین (' . self::text_length( self::content( $file ) ) . ' نویسه) جایگزین می‌شود.', 'محتوای قبلی در «نسخه‌ها» و برای برگرداندن نگه داشته می‌شود.' );
			case 'gtrans':
				$o = get_option( 'GTranslate' );
				if ( ! is_array( $o ) ) {
					return array( 'GTranslate نصب/تنظیم نشده ⚠' );
				}
				return array( 'پرچم شناور: ' . ( $o['floating_language_selector'] ?? '?' ) . ' → خاموش', 'نمای ابزارک: ' . ( $o['widget_look'] ?? '?' ) . ' → flags (en, de, fa، سه‌بعدی)', 'تنظیمات قبلی برای برگرداندن ذخیره می‌شود.' );
			case 'form':
				$form = self::form_row();
				if ( ! $form ) {
					return array( 'فرم #3 پیدا نشد ⚠' );
				}
				$result = self::transform_form( $form->form_fields );
				return array_merge( array( 'پشتیبان چیدمان فعلی ذخیره می‌شود؛ درخواست‌ها و ایمیل‌ها دست نمی‌خورند.' ), $result['report'] );
			case 'digest':
				$row = self::digest_snippet();
				return $row
					? array( 'Code Snippet «' . $row->name . '» (فعال: ' . ( $row->active ? 'بله' : 'خیر' ) . ') غیرفعال می‌شود؛ گزارش هفتگی پوسته جای آن را می‌گیرد.' )
					: array( 'Code Snippet گزارش هفتگی پیدا نشد — کاری انجام نمی‌شود.' );
		}
		return array();
	}

	/**
	 * Run a step and remember how to undo it.
	 *
	 * @param string $key Step.
	 * @return string Message.
	 */
	private static function run( $key ) {
		$state = (array) get_option( self::STATE, array() );
		if ( isset( $state[ $key ] ) ) {
			return 'این گام قبلاً اجرا شده است.';
		}
		if ( 'after' === self::STEPS[ $key ][1] && 'imp' !== get_stylesheet() ) {
			throw new \RuntimeException( 'First activate the IMP theme.' );
		}
		$undo = array();
		$log  = array();
		switch ( $key ) {
			case 'fee':
				if ( ! self::find_page( 'membership-fee' ) ) {
					$undo['created'] = self::insert( array( 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => 'membership-fee', 'post_title' => 'هزینه هموندی', 'post_content' => self::content( 'fee.html' ) ) );
					$log[]           = 'برگه membership-fee ساخته شد (#' . $undo['created'] . ').';
				}
				break;
			case 'reader':
				foreach ( self::reader_pages() as $slug => $file ) {
					$page = self::find_page( $slug );
					if ( $page && self::text_length( $page->post_content ) <= 150 ) {
						$undo['pages'][ $page->ID ] = $page->post_content;
						self::insert( array( 'ID' => $page->ID, 'post_content' => $page->post_content . "\n\n" . self::content( $file ) ) );
						$log[] = $slug . ': متن افزوده شد.';
					}
				}
				break;
			case 'people':
				list( $undo, $log ) = self::create_people();
				break;
			case 'issues':
				foreach ( json_decode( self::content( 'issues.json' ), true ) as $issue ) {
					if ( self::find_post( 'imp_issue', $issue['title'] ) ) {
						continue;
					}
					$id = self::insert( array( 'post_type' => 'imp_issue', 'post_status' => 'publish', 'post_title' => $issue['title'], 'post_excerpt' => $issue['excerpt'], 'post_date' => $issue['date'] ) );
					update_post_meta( $id, '_imp_pdf', esc_url_raw( $issue['pdf'] ) );
					$undo['posts'][] = $id;
					$log[]           = $issue['title'] . ' ساخته شد.';
				}
				break;
			case 'about':
			case 'magazine':
				list( $slug, $file ) = self::intro_pages()[ $key ];
				$page = self::find_page( $slug );
				if ( ! $page ) {
					throw new \RuntimeException( 'Page not found: ' . $slug );
				}
				$undo['pages'][ $page->ID ] = $page->post_content;
				self::insert( array( 'ID' => $page->ID, 'post_content' => self::content( $file ) ) );
				$log[] = $slug . ': محتوا جایگزین شد (نسخه قبلی نگه داشته شد).';
				break;
			case 'gtrans':
				$o = get_option( 'GTranslate' );
				if ( ! is_array( $o ) ) {
					throw new \RuntimeException( 'GTranslate settings not found.' );
				}
				$undo['option']                 = $o;
				$o['floating_language_selector'] = 'no';
				$o['widget_look']                = 'flags';
				$o['flag_style']                 = '3d';
				$o['incl_langs']                 = array( 'en', 'de', 'fa' );
				$o['fincl_langs']                = array( 'en', 'de', 'fa' );
				$o['default_language']           = 'fa';
				update_option( 'GTranslate', $o );
				$log[] = 'GTranslate: پرچم‌ها در سربرگ، شناور خاموش.';
				break;
			case 'form':
				global $wpdb;
				$form = self::form_row();
				if ( ! $form ) {
					throw new \RuntimeException( 'Form #3 not found.' );
				}
				$result = self::transform_form( $form->form_fields );
				if ( ! $result['ok'] ) {
					throw new \RuntimeException( implode( ' / ', $result['report'] ) );
				}
				update_option( self::BACKUP, array( 'time' => current_time( 'mysql' ), 'form_fields' => $form->form_fields ), false );
				$wpdb->update( $wpdb->prefix . 'fluentform_forms', array( 'form_fields' => wp_json_encode( $result['data'], JSON_UNESCAPED_UNICODE ), 'updated_at' => current_time( 'mysql' ) ), array( 'id' => self::FORM ) ); // phpcs:ignore WordPress.DB
				$undo['backup'] = true;
				$log[]          = 'فرم #3: چیدمان فیگما اعمال شد؛ پشتیبان در ' . self::BACKUP . '.';
				break;
			case 'digest':
				$row = self::digest_snippet();
				if ( $row && $row->active ) {
					global $wpdb;
					$wpdb->update( $wpdb->prefix . 'snippets', array( 'active' => 0 ), array( 'id' => $row->id ) ); // phpcs:ignore WordPress.DB
					self::clear_snippet_cache();
					$undo['snippet'] = (int) $row->id;
					$log[]           = 'Code Snippet #' . $row->id . ' غیرفعال شد.';
				}
				break;
		}
		$state[ $key ] = array( 'time' => current_time( 'mysql' ), 'user' => get_current_user_id(), 'undo' => $undo, 'log' => $log );
		update_option( self::STATE, $state, false );
		return implode( "\n", $log ? $log : array( 'کاری لازم نبود.' ) );
	}

	/**
	 * Undo a step from what run() remembered.
	 *
	 * @param string $key Step.
	 * @return string Message.
	 */
	private static function undo( $key ) {
		global $wpdb;
		$state = (array) get_option( self::STATE, array() );
		if ( ! isset( $state[ $key ] ) ) {
			return 'این گام اجرا نشده است.';
		}
		$undo = (array) $state[ $key ]['undo'];
		if ( ! empty( $undo['created'] ) ) {
			wp_trash_post( (int) $undo['created'] );
		}
		foreach ( (array) ( $undo['pages'] ?? array() ) as $id => $content ) {
			self::insert( array( 'ID' => (int) $id, 'post_content' => $content ) );
		}
		foreach ( (array) ( $undo['posts'] ?? array() ) as $id ) {
			wp_trash_post( (int) $id );
		}
		foreach ( (array) ( $undo['terms'] ?? array() ) as $term_id ) {
			wp_delete_term( (int) $term_id, 'imp_person_group' );
		}
		if ( isset( $undo['option'] ) ) {
			update_option( 'GTranslate', $undo['option'] );
		}
		if ( ! empty( $undo['backup'] ) ) {
			$backup = get_option( self::BACKUP );
			if ( empty( $backup['form_fields'] ) ) {
				throw new \RuntimeException( 'Form backup missing — restore form #3 from the Fluent export.' );
			}
			$wpdb->update( $wpdb->prefix . 'fluentform_forms', array( 'form_fields' => $backup['form_fields'], 'updated_at' => current_time( 'mysql' ) ), array( 'id' => self::FORM ) ); // phpcs:ignore WordPress.DB
		}
		if ( ! empty( $undo['snippet'] ) ) {
			$wpdb->update( $wpdb->prefix . 'snippets', array( 'active' => 1 ), array( 'id' => (int) $undo['snippet'] ) ); // phpcs:ignore WordPress.DB
			self::clear_snippet_cache();
		}
		unset( $state[ $key ] );
		update_option( self::STATE, $state, false );
		return self::STEPS[ $key ][0] . ': برگردانده شد.';
	}

	/* -------------------------------------------------------------------------------------------
	 * Helpers
	 * ----------------------------------------------------------------------------------------- */

	private static function insert( array $post ) {
		if ( isset( $post['post_content'] ) ) {
			$post['post_content'] = wp_slash( $post['post_content'] );
		}
		$id = ! empty( $post['ID'] ) ? wp_update_post( $post, true ) : wp_insert_post( $post, true ); // ID 0 = new
		if ( is_wp_error( $id ) ) {
			throw new \RuntimeException( $id->get_error_message() );
		}
		return (int) $id;
	}

	private static function find_post( $type, $title ) {
		$found = get_posts( array( 'post_type' => $type, 'title' => $title, 'post_status' => array( 'publish', 'draft', 'private' ), 'numberposts' => 1, 'fields' => 'ids' ) );
		return $found ? (int) $found[0] : 0;
	}

	/**
	 * Groups, people and photos from content/people.json (only what is missing).
	 *
	 * @return array [undo, log]
	 */
	private static function create_people() {
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$data = json_decode( self::content( 'people.json' ), true );
		$undo = array( 'terms' => array(), 'posts' => array() );
		$log  = array();
		foreach ( $data['groups'] as $group ) {
			if ( term_exists( $group['name'], 'imp_person_group' ) ) {
				continue;
			}
			$term = wp_insert_term( $group['name'], 'imp_person_group' );
			if ( is_wp_error( $term ) ) {
				throw new \RuntimeException( $term->get_error_message() );
			}
			update_term_meta( $term['term_id'], 'imp_order', (int) $group['order'] );
			update_term_meta( $term['term_id'], 'imp_mobile_style', sanitize_key( $group['mobile'] ) );
			$undo['terms'][] = (int) $term['term_id'];
			$log[]           = 'گروه «' . $group['name'] . '» ساخته شد.';
		}
		foreach ( $data['people'] as $person ) {
			if ( self::find_post( 'imp_person', $person['name'] ) ) {
				continue;
			}
			$id = self::insert( array( 'post_type' => 'imp_person', 'post_status' => 'publish', 'post_title' => $person['name'], 'menu_order' => (int) $person['order'] ) );
			foreach ( array( 'role' => '_imp_role', 'instagram' => '_imp_instagram', 'x' => '_imp_x' ) as $key => $meta ) {
				if ( '' !== (string) ( $person['meta'][ $key ] ?? '' ) ) {
					update_post_meta( $id, $meta, sanitize_text_field( $person['meta'][ $key ] ) );
				}
			}
			wp_set_object_terms( $id, $person['groups'], 'imp_person_group' );
			if ( '' !== $person['photo'] ) {
				$upload = wp_upload_bits( $person['photo'], null, self::content( 'images/' . $person['photo'] ) );
				if ( empty( $upload['error'] ) ) {
					$attachment = wp_insert_attachment( array( 'post_mime_type' => 'image/png', 'post_title' => $person['name'], 'post_status' => 'inherit' ), $upload['file'], $id );
					wp_update_attachment_metadata( $attachment, wp_generate_attachment_metadata( $attachment, $upload['file'] ) );
					set_post_thumbnail( $id, $attachment );
				}
			}
			$undo['posts'][] = $id;
			$log[]           = $person['name'] . ' ساخته شد.';
		}
		return array( $undo, $log );
	}

	private static function form_row() {
		global $wpdb;
		$table = $wpdb->prefix . 'fluentform_forms';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB
			return null;
		}
		return $wpdb->get_row( $wpdb->prepare( "SELECT id, title, form_fields FROM {$table} WHERE id = %d", self::FORM ) ); // phpcs:ignore WordPress.DB
	}

	private static function digest_snippet() {
		global $wpdb;
		$table = $wpdb->prefix . 'snippets';
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) !== $table ) { // phpcs:ignore WordPress.DB
			return null;
		}
		return $wpdb->get_row( "SELECT id, name, active FROM {$table} WHERE name LIKE '%Weekly Membership Digest%' ORDER BY id DESC LIMIT 1" ); // phpcs:ignore WordPress.DB
	}

	private static function clear_snippet_cache() {
		if ( function_exists( '\Code_Snippets\clean_snippets_cache' ) ) {
			\Code_Snippets\clean_snippets_cache( 'snippets' );
		}
		wp_cache_flush();
	}

	/**
	 * Figma layout for form #3, built from the live form's own field definitions (so Pro fields keep their
	 * settings and every field keeps its name). Same order/labels as tools/build-membership-form.php.
	 *
	 * @param string $json Current form_fields.
	 * @return array{ok:bool, data:array, report:string[]}
	 */
	public static function transform_form( $json ) {
		$data   = json_decode( (string) $json, true );
		$fields = array();
		$walk   = function ( $list ) use ( &$walk, &$fields ) {
			foreach ( (array) $list as $field ) {
				$name = $field['attributes']['name'] ?? '';
				if ( 'container' === ( $field['element'] ?? '' ) ) {
					foreach ( (array) ( $field['columns'] ?? array() ) as $column ) {
						$walk( $column['fields'] ?? array() );
					}
				} elseif ( '' !== $name ) {
					$fields[ $name ] = $field;
				}
			}
		};
		$walk( $data['fields'] ?? array() );

		// Field name => [label, placeholder] (null = keep).
		$figma   = array(
			'names'                     => array( null, null ),
			'datetime'                  => array( 'زادروز', null ),
			'email'                     => array( 'آدرس ایمیل', 'you@example.com' ),
			'phone'                     => array( 'شماره تلفن', null ),
			'input_text_2'              => array( 'شغل', 'شغل خود را وارد کنید' ),
			'input_text_3'              => array( 'تحصیلات', 'آخرین مدرک تحصیلی' ),
			'input_text_7'              => array( 'لطفاً آیدی تلگرام خود را وارد نمایید', '@telegram_id' ),
			'input_text'                => array( 'زادگاه', 'شهر یا کشور محل تولد' ),
			'dropdown'                  => array( 'جنسیت', null ),
			'input_text_1'              => array( 'شهر محل اقامت', 'شهر' ),
			'country-list'              => array( 'کشور محل اقامت', null ),
			'subject'                   => array( 'سوابق کارهای سیاسی قبلی', 'در صورت وجود' ),
			'message'                   => array( 'انگیزه درخواست هموندی', 'لطفاً کوتاه شرح دهید' ),
			'input_radio'               => array( 'آیا اکنون هموند سازمان سیاسی دیگری هستید؟', null ),
			'input_text_5'              => array( 'کدام حزب یا سازمان؟', null ),
			'input_radio_1'             => array( 'آیا شما به غیر از ایران دارای ملیت دیگری میباشید؟', null ),
			'input_text_6'              => array( 'ملیت چه کشوری؟', null ),
			'file-upload_1'             => array( 'آپلود مدرک شناسایی', null ),
			'membership_fee_commitment' => array( null, null ),
			'terms-n-condition'         => array( null, null ),
		);
		$missing = array_diff( array_keys( $figma ), array_keys( $fields ) );
		if ( $missing ) {
			return array( 'ok' => false, 'data' => array(), 'report' => array( '⚠ فیلدهای موردانتظار پیدا نشدند: ' . implode( ', ', $missing ) . ' — فرم تغییر نمی‌کند.' ) );
		}
		$take = function ( $name ) use ( &$fields, $figma ) {
			$field = $fields[ $name ];
			list( $label, $placeholder ) = $figma[ $name ];
			if ( null !== $label ) {
				$field['settings']['label'] = $label;
			}
			if ( null !== $placeholder ) {
				$field['attributes']['placeholder'] = $placeholder;
			}
			return $field;
		};
		$n   = 0;
		$key = function () use ( &$n ) {
			return 'el_imp_launch_' . ( ++$n );
		};
		$tnc = function ( $name, $text, $required ) use ( $key ) {
			return array(
				'element'        => 'terms_and_condition',
				'attributes'     => array( 'type' => 'checkbox', 'name' => $name, 'value' => false, 'class' => '' ),
				'settings'       => array( 'tnc_html' => $text, 'has_checkbox' => true, 'admin_field_label' => wp_strip_all_tags( $text ), 'container_class' => '', 'validation_rules' => array( 'required' => array( 'value' => $required, 'message' => 'لطفاً این مورد را تأیید کنید' ) ), 'conditional_logics' => array() ),
				'editor_options' => array( 'title' => 'Terms & Conditions', 'icon_class' => 'ff-edit-terms-condition', 'template' => 'termsCheckbox' ),
				'uniqElKey'      => $key(),
			);
		};
		$docs = '<div class="imp-ff-docs"><p class="imp-ff-docs__title">لطفاً پیش از ارسال فرم، اسناد زیر را با دقت مطالعه فرمایید</p>'
			. '<p class="imp-ff-docs__links"><a class="imp-ff-pill" href="/party-constitution/" target="_blank">اساسنامه</a><a class="imp-ff-pill" href="/affidavit/" target="_blank">سوگندنامه</a><a class="imp-ff-pill" href="/partys-motto/" target="_blank">مرامنامه حزب</a></p>'
			. '<p class="imp-ff-docs__fee"><a href="/donate/#fee" data-imp-dialog="imp-fee-dialog">درباره هزینه هموندی</a></p></div>';

		$new = array(
			$take( 'names' ), $take( 'datetime' ), $take( 'email' ), $take( 'phone' ), $take( 'input_text_2' ), $take( 'input_text_3' ),
			$take( 'input_text_7' ), $take( 'input_text' ), $take( 'dropdown' ),
			array(
				'element'        => 'container',
				'attributes'     => array(),
				'settings'       => array( 'container_class' => '', 'conditional_logics' => array(), 'container_width' => '', 'is_width_auto_calc' => true ),
				'columns'        => array( array( 'width' => 50, 'fields' => array( $take( 'input_text_1' ) ) ), array( 'width' => 50, 'fields' => array( $take( 'country-list' ) ) ) ),
				'editor_options' => array( 'title' => 'Two Column Container', 'icon_class' => 'ff-edit-column-2' ),
				'uniqElKey'      => $key(),
			),
			$take( 'subject' ), $take( 'message' ), $take( 'input_radio' ), $take( 'input_text_5' ), $take( 'input_radio_1' ), $take( 'input_text_6' ),
			$take( 'file-upload_1' ),
			array(
				'element'        => 'custom_html',
				'attributes'     => array(),
				'settings'       => array( 'html_codes' => $docs, 'conditional_logics' => array(), 'container_class' => '' ),
				'editor_options' => array( 'title' => 'Custom HTML', 'icon_class' => 'ff-edit-html', 'template' => 'customHTML' ),
				'uniqElKey'      => $key(),
			),
			$take( 'membership_fee_commitment' ),
			$tnc( 'confirm_documents', 'اینجانب تأیید می‌کنم که مرامنامه، راهنمای هموندی و سوگندنامه را مطالعه کرده‌ام و با مفاد آن موافقم.', true ),
			$take( 'terms-n-condition' ),
			$tnc( 'whatsapp_consent', 'مایلم پیام خوش‌آمدگویی و اطلاع‌رسانی‌های هموندی را از طریق واتساپ (به شماره بالا) دریافت کنم.', false ),
		);
		foreach ( $new as $i => $field ) {
			$new[ $i ]['index'] = $i;
		}
		$kept    = array_keys( $figma );
		$removed = array_values( array_diff( array_keys( $fields ), $kept ) );
		$data['fields'] = $new;
		if ( isset( $data['submitButton']['settings']['button_ui'] ) ) {
			$data['submitButton']['settings']['button_ui']['text'] = 'ارسال';
		}
		return array(
			'ok'     => true,
			'data'   => $data,
			'report' => array(
				'همه ' . count( $kept ) . ' فیلد با همان نام‌ها می‌مانند (برچسب و ترتیب فیگما).',
				'حذف از فرم (داده‌های قبلی در درخواست‌ها می‌مانند): ' . ( $removed ? implode( ', ', $removed ) : '—' ),
				'افزوده: بلوک اسناد، تأیید اسناد (confirm_documents)، رضایت واتساپ (whatsapp_consent).',
			),
		);
	}

	/* -------------------------------------------------------------------------------------------
	 * Snapshot (rehearsal)
	 * ----------------------------------------------------------------------------------------- */

	private static function export() {
		global $wpdb;
		$snapshot = array( 'site' => home_url(), 'time' => current_time( 'mysql' ), 'pages' => array(), 'menu' => array(), 'form' => null, 'gtranslate' => get_option( 'GTranslate' ) );
		foreach ( self::SNAPSHOT_PAGES as $slug ) {
			$page = self::find_page( $slug );
			if ( $page ) {
				$snapshot['pages'][] = array( 'slug' => $slug, 'title' => $page->post_title, 'content' => $page->post_content );
			}
		}
		$front = get_post( (int) get_option( 'page_on_front' ) );
		if ( $front ) {
			$snapshot['front'] = array( 'slug' => urldecode( $front->post_name ), 'title' => $front->post_title );
		}
		$locations = get_nav_menu_locations();
		if ( ! empty( $locations['primary'] ) ) {
			$items = (array) wp_get_nav_menu_items( $locations['primary'] );
			$index = array();
			foreach ( $items as $i => $item ) {
				$index[ $item->ID ] = $i;
			}
			foreach ( $items as $item ) {
				$ref = '';
				if ( 'post_type' === $item->type ) {
					$ref = urldecode( get_post_field( 'post_name', $item->object_id ) );
				} elseif ( 'taxonomy' === $item->type ) {
					$term = get_term( (int) $item->object_id, $item->object );
					$ref  = $term && ! is_wp_error( $term ) ? urldecode( $term->slug ) : '';
				}
				$snapshot['menu'][] = array( 'title' => $item->title, 'type' => $item->type, 'object' => $item->object, 'ref' => $ref, 'url' => 'custom' === $item->type ? $item->url : '', 'parent' => $item->menu_item_parent ? ( $index[ $item->menu_item_parent ] ?? -1 ) : -1 );
			}
		}
		$form = self::form_row();
		if ( $form ) {
			$metas            = $wpdb->get_results( $wpdb->prepare( "SELECT meta_key, value FROM {$wpdb->prefix}fluentform_form_meta WHERE form_id = %d AND meta_key IN ('formSettings','notifications')", self::FORM ) ); // phpcs:ignore WordPress.DB
			$snapshot['form'] = array( 'title' => $form->title, 'form_fields' => $form->form_fields, 'metas' => $metas );
		}
		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="imp-snapshot-' . gmdate( 'Ymd-His' ) . '.json"' );
		echo wp_json_encode( $snapshot, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download.
		exit;
	}

	private static function import() {
		global $wpdb;
		if ( ! defined( 'IMP_STAGING_GUARD' ) ) {
			throw new \RuntimeException( 'Import only runs on the test site (IMP staging guard).' );
		}
		if ( empty( $_FILES['snapshot']['tmp_name'] ) ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput
			throw new \RuntimeException( 'No file chosen.' );
		}
		$snapshot = json_decode( (string) file_get_contents( $_FILES['snapshot']['tmp_name'] ), true ); // phpcs:ignore
		if ( empty( $snapshot['pages'] ) ) {
			throw new \RuntimeException( 'Not a snapshot file.' );
		}
		if ( untrailingslashit( (string) ( $snapshot['site'] ?? '' ) ) === untrailingslashit( home_url() ) ) {
			throw new \RuntimeException( 'This snapshot was made on this test site itself — download it on the live site (iranianmonarchy.info) instead.' );
		}
		$log = array( 'Snapshot از ' . ( $snapshot['site'] ?? '?' ) . ' — ' . ( $snapshot['time'] ?? '?' ) );
		foreach ( $snapshot['pages'] as $page ) {
			$existing = self::find_page( $page['slug'] );
			self::insert( array( 'ID' => $existing ? $existing->ID : 0, 'post_type' => 'page', 'post_status' => 'publish', 'post_name' => $page['slug'], 'post_title' => $page['title'], 'post_content' => $page['content'] ) );
		}
		$log[] = 'برگه‌ها: ' . count( $snapshot['pages'] );
		// The pages that the launch creates must not exist yet, so the rehearsal starts like the live site.
		foreach ( array( 'membership-fee' ) as $slug ) {
			$page = self::find_page( $slug );
			if ( $page ) {
				wp_trash_post( $page->ID );
				$log[] = $slug . ' به زباله‌دان رفت (مانند سایت اصلی وجود ندارد).';
			}
		}
		foreach ( array( 'imp_person', 'imp_issue' ) as $type ) {
			foreach ( get_posts( array( 'post_type' => $type, 'numberposts' => -1, 'fields' => 'ids', 'post_status' => 'any' ) ) as $id ) {
				wp_trash_post( $id );
			}
		}
		foreach ( get_terms( array( 'taxonomy' => 'imp_person_group', 'hide_empty' => false, 'fields' => 'ids' ) ) as $term_id ) {
			wp_delete_term( $term_id, 'imp_person_group' );
		}
		$log[] = 'اعضا، گروه‌ها و شماره‌های نشریه پاک شدند (مانند سایت اصلی).';
		if ( $snapshot['menu'] ) {
			$menu = wp_get_nav_menu_object( 'Live primary (snapshot)' );
			$id   = $menu ? $menu->term_id : wp_create_nav_menu( 'Live primary (snapshot)' );
			foreach ( (array) wp_get_nav_menu_items( $id ) as $old ) {
				wp_delete_post( $old->ID, true );
			}
			$ids = array();
			foreach ( $snapshot['menu'] as $i => $item ) {
				$args = array( 'menu-item-title' => $item['title'], 'menu-item-status' => 'publish', 'menu-item-position' => $i + 1, 'menu-item-parent-id' => $item['parent'] >= 0 && isset( $ids[ $item['parent'] ] ) ? $ids[ $item['parent'] ] : 0 );
				$page = 'post_type' === $item['type'] ? self::find_page( $item['ref'] ) : null;
				$cat  = 'taxonomy' === $item['type'] ? get_category_by_slug( $item['ref'] ) : null;
				if ( $page ) {
					$args += array( 'menu-item-type' => 'post_type', 'menu-item-object' => 'page', 'menu-item-object-id' => $page->ID );
				} elseif ( $cat ) {
					$args += array( 'menu-item-type' => 'taxonomy', 'menu-item-object' => 'category', 'menu-item-object-id' => $cat->term_id );
				} else {
					$args += array( 'menu-item-type' => 'custom', 'menu-item-url' => $item['url'] ? $item['url'] : home_url( '/' . $item['ref'] . '/' ) );
				}
				$ids[ $i ] = wp_update_nav_menu_item( $id, 0, $args );
			}
			set_theme_mod( 'nav_menu_locations', array( 'primary' => $id ) ); // like the live site: no IMP locations, header falls back to primary
			$log[] = 'منوی اصلی: ' . count( $snapshot['menu'] ) . ' مورد';
		}
		if ( ! empty( $snapshot['front']['slug'] ) && self::find_page( $snapshot['front']['slug'] ) ) {
			update_option( 'show_on_front', 'page' );
			update_option( 'page_on_front', self::find_page( $snapshot['front']['slug'] )->ID );
		}
		if ( $snapshot['form'] && self::form_row() ) {
			$wpdb->update( $wpdb->prefix . 'fluentform_forms', array( 'title' => $snapshot['form']['title'], 'form_fields' => $snapshot['form']['form_fields'] ), array( 'id' => self::FORM ) ); // phpcs:ignore WordPress.DB
			foreach ( $snapshot['form']['metas'] as $meta ) {
				$wpdb->delete( $wpdb->prefix . 'fluentform_form_meta', array( 'form_id' => self::FORM, 'meta_key' => $meta['meta_key'] ) ); // phpcs:ignore WordPress.DB
			}
			foreach ( $snapshot['form']['metas'] as $meta ) {
				$wpdb->insert( $wpdb->prefix . 'fluentform_form_meta', array( 'form_id' => self::FORM, 'meta_key' => $meta['meta_key'], 'value' => $meta['value'] ) ); // phpcs:ignore WordPress.DB
			}
			$log[] = 'فرم #3: چیدمان و ایمیل‌های سایت اصلی';
		}
		if ( is_array( $snapshot['gtranslate'] ) ) {
			update_option( 'GTranslate', $snapshot['gtranslate'] );
			$log[] = 'تنظیمات GTranslate سایت اصلی';
		}
		delete_option( self::STATE );
		delete_option( self::BACKUP );
		$log[] = 'وضعیت گام‌ها پاک شد — تمرین از اول.';
		return implode( "\n", $log );
	}
}

IMP_Launch::register();
