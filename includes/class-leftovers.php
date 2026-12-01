<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.WP.AlternativeFunctions -- finding and removing the leftovers of deleted plugins works on WordPress's own tables; table names come from the database, every value is prepared, and a copy is saved first.

/**
 * Finds what plugins that are no longer installed left in the database, and removes it on request.
 *
 * Only well-known plugins are recognised (see signatures()), and only when NONE of their plugin folders is present,
 * active or not. Posts, pages and post meta are never touched, because that is your content. Before anything is
 * deleted, a copy of the removed tables and option rows is saved as an SQL file.
 */
class Sidcraft_RankBoost_Leftovers {

	const CACHE = 'sidcraft_rankboost_leftovers';
	const CUSTOM = 'sidcraft_rankboost_lo_custom';
	/** Tables put aside (renamed) by the "suspend" test get this after the site prefix. */
	const SUSP = 'sbsoff_';

	/**
	 * Known plugins: id => name, owner folder patterns (if any of these is installed the plugin is NOT treated as gone),
	 * option-name prefixes, table-name prefixes (after the site prefix), scheduled-task prefixes.
	 */
	public static function signatures() {
		return array(
			'yoast'       => array( 'Yoast SEO', array( 'wordpress-seo', 'wordpress-seo-*', 'wp-seo-*' ), array( 'wpseo', 'yoast_', 'yoast-' ), array( 'yoast_' ), array( 'wpseo', 'yoast' ) ),
			'rankmath'    => array( 'Rank Math SEO', array( 'seo-by-rank-math*', 'rank-math*' ), array( 'rank_math', 'rank-math' ), array( 'rank_math_' ), array( 'rank_math' ) ),
			'aioseo'      => array( 'All in One SEO', array( 'all-in-one-seo-pack*' ), array( 'aioseo', 'aioseop' ), array( 'aioseo_' ), array( 'aioseo' ) ),
			'woocommerce' => array( 'WooCommerce', array( 'woocommerce', 'woocommerce-*', 'wc-*' ), array( 'woocommerce_', 'wc_' ), array( 'woocommerce_', 'wc_' ), array( 'woocommerce_', 'wc_' ) ),
			'elementor'   => array( 'Elementor', array( 'elementor', 'elementor-*' ), array( 'elementor_', 'elementor-' ), array(), array( 'elementor' ) ),
			'jetpack'     => array( 'Jetpack', array( 'jetpack', 'jetpack-*' ), array( 'jetpack_', 'jetpack-' ), array( 'jetpack_' ), array( 'jetpack' ) ),
			'w3tc'        => array( 'W3 Total Cache', array( 'w3-total-cache*' ), array( 'w3tc' ), array(), array( 'w3tc' ) ),
			'litespeed'   => array( 'LiteSpeed Cache', array( 'litespeed-cache*' ), array( 'litespeed.' ), array( 'litespeed_' ), array( 'litespeed' ) ),
			'wordfence'   => array( 'Wordfence', array( 'wordfence*' ), array( 'wordfence_', 'wf_' ), array( 'wf' ), array( 'wordfence' ) ),
			'wpforms'     => array( 'WPForms', array( 'wpforms*' ), array( 'wpforms' ), array( 'wpforms_' ), array( 'wpforms' ) ),
			'cf7'         => array( 'Contact Form 7', array( 'contact-form-7*' ), array( 'wpcf7' ), array(), array() ),
			'akismet'     => array( 'Akismet', array( 'akismet*' ), array( 'akismet_' ), array(), array( 'akismet' ) ),
			'wpmailsmtp'  => array( 'WP Mail SMTP', array( 'wp-mail-smtp*' ), array( 'wp_mail_smtp', 'wp-mail-smtp' ), array( 'wpmailsmtp_' ), array( 'wp_mail_smtp' ) ),
			'redirection' => array( 'Redirection', array( 'redirection*' ), array( 'redirection_' ), array( 'redirection_' ), array( 'redirection' ) ),
			'updraft'     => array( 'UpdraftPlus', array( 'updraftplus*' ), array( 'updraft_', 'updraftplus' ), array(), array( 'updraft' ) ),
			'smush'       => array( 'Smush', array( 'wp-smush*' ), array( 'wp-smush', 'wp_smush', 'dir_smush' ), array( 'smush_dir_images' ), array( 'wp_smush' ) ),
			'wpml'        => array( 'WPML', array( 'sitepress-multilingual-cms*', 'wpml-*', 'wp-seo-multilingual*' ), array( 'icl_', 'wpml' ), array( 'icl_' ), array( 'wpml' ) ),
			'polylang'    => array( 'Polylang', array( 'polylang*' ), array( 'polylang' ), array(), array( 'polylang' ) ),
			'mc4wp'       => array( 'Mailchimp for WordPress', array( 'mailchimp-for-wp*' ), array( 'mc4wp' ), array(), array( 'mc4wp' ) ),
			'mailpoet'    => array( 'MailPoet', array( 'mailpoet*' ), array( 'mailpoet' ), array( 'mailpoet_' ), array( 'mailpoet' ) ),
			'nextgen'     => array( 'NextGEN Gallery', array( 'nextgen-gallery*' ), array( 'ngg_', 'ngg-' ), array( 'ngg_' ), array() ),
			'revslider'   => array( 'Slider Revolution', array( 'revslider*', 'slider-revolution*' ), array( 'revslider' ), array( 'revslider_' ), array( 'revslider' ) ),
			'ninjaforms'  => array( 'Ninja Forms', array( 'ninja-forms*' ), array( 'ninja_forms', 'nf_' ), array( 'nf3_' ), array( 'ninja_forms' ) ),
			'gravity'     => array( 'Gravity Forms', array( 'gravityforms*' ), array( 'gravityforms', 'rg_' ), array( 'gf_', 'rg_' ), array( 'gravityforms' ) ),
			'edd'         => array( 'Easy Digital Downloads', array( 'easy-digital-downloads*' ), array( 'edd_' ), array( 'edd_' ), array( 'edd_' ) ),
			'tablepress'  => array( 'TablePress', array( 'tablepress*' ), array( 'tablepress' ), array(), array() ),
			'wpfc'        => array( 'WP Fastest Cache', array( 'wp-fastest-cache*' ), array( 'WpFastestCache' ), array(), array() ),
			'rsssl'       => array( 'Really Simple SSL', array( 'really-simple-ssl*' ), array( 'rsssl_', 'rlrsssl' ), array(), array( 'rsssl' ) ),
			'itsec'       => array( 'Solid Security (iThemes Security)', array( 'ithemes-security*', 'solid-security*' ), array( 'itsec' ), array( 'itsec_' ), array( 'itsec' ) ),
			'aiowps'      => array( 'All In One WP Security', array( 'all-in-one-wp-security*' ), array( 'aio_wp_security', 'aiowps' ), array( 'aiowps_' ), array( 'aiowps' ) ),
			'buddypress'  => array( 'BuddyPress', array( 'buddypress*', 'bp-*' ), array( 'bp-', 'bp_' ), array( 'bp_' ), array( 'bp_' ) ),
			'bbpress'     => array( 'bbPress', array( 'bbpress*' ), array( '_bbp_' ), array(), array() ),
			'duplicate'   => array( 'Yoast Duplicate Post', array( 'duplicate-post*' ), array( 'duplicate_post' ), array(), array() ),
			'classicedit' => array( 'Classic Editor', array( 'classic-editor*' ), array( 'classic-editor-' ), array(), array() ),
			'sitekit'     => array( 'Site Kit by Google', array( 'google-site-kit*' ), array( 'googlesitekit' ), array(), array( 'googlesitekit' ) ),
			'monsterins'  => array( 'MonsterInsights', array( 'google-analytics-for-wordpress*', 'google-analytics-premium*', 'monsterinsights*' ), array( 'monsterinsights' ), array(), array( 'monsterinsights' ) ),
			'wpoptimize'  => array( 'WP-Optimize', array( 'wp-optimize*' ), array( 'wpo_', 'wp-optimize' ), array( 'wpo_' ), array( 'wpo_', 'wp_optimize' ) ),
			'autoptimize' => array( 'Autoptimize', array( 'autoptimize*' ), array( 'autoptimize_' ), array(), array( 'ao_' ) ),
			'wprocket'    => array( 'WP Rocket', array( 'wp-rocket*' ), array( 'wp_rocket', 'rocket_' ), array( 'wpr_' ), array( 'rocket_' ) ),
			'complianz'   => array( 'Complianz', array( 'complianz*' ), array( 'cmplz', 'complianz' ), array( 'cmplz_' ), array( 'cmplz' ) ),
			'sucuri'      => array( 'Sucuri Security', array( 'sucuri-scanner*' ), array( 'sucuriscan' ), array(), array( 'sucuriscan' ) ),
			'translatepr' => array( 'TranslatePress', array( 'translatepress*' ), array( 'trp_' ), array( 'trp_' ), array() ),
			'tec'         => array( 'The Events Calendar', array( 'the-events-calendar*', 'events-calendar-pro*' ), array( 'tribe_', 'tribe-', 'tec_' ), array( 'tec_' ), array( 'tribe', 'tec_' ) ),
			'learndash'   => array( 'LearnDash', array( 'sfwd-lms*', 'learndash*' ), array( 'learndash' ), array( 'learndash_' ), array( 'learndash' ) ),
			'um'          => array( 'Ultimate Member', array( 'ultimate-member*' ), array( 'um_' ), array( 'um_' ), array( 'um_' ) ),
			'formidable'  => array( 'Formidable Forms', array( 'formidable*' ), array( 'frm_', 'frmpro' ), array( 'frm_' ), array( 'frm' ) ),
			'wpstats'     => array( 'WP Statistics', array( 'wp-statistics*' ), array( 'wp_statistics' ), array( 'statistics_' ), array( 'wp_statistics' ) ),
			'blc'         => array( 'Broken Link Checker', array( 'broken-link-checker*' ), array( 'wsblc', 'blc_' ), array( 'blc_' ), array( 'blc_' ) ),
			'shortpixel'  => array( 'ShortPixel Image Optimizer', array( 'shortpixel-image-optimiser*' ), array( 'wp-short-pixel', 'shortpixel' ), array( 'shortpixel_' ), array( 'shortpixel' ) ),
			'smartslider' => array( 'Nextend Smart Slider 3', array( 'smart-slider-3*', 'smart-slider3*', 'nextend-smart-slider*', 'smart-slider-pro*' ), array( 'n2_ss3', 'n2_', 'smartslider3', 'widget_smartslider3', 'nextend' ), array( 'nextend2_', 'nextend_' ), array( 'smartslider', 'n2_' ) ),
			'seopress'    => array( 'SEOPress', array( 'wp-seopress*' ), array( 'seopress' ), array( 'seopress_' ), array( 'seopress' ) ),
			'metaslider'  => array( 'MetaSlider', array( 'ml-slider*' ), array( 'metaslider', 'ml-slider' ), array(), array( 'metaslider' ) ),
			'fluentform'  => array( 'Fluent Forms', array( 'fluentform*' ), array( 'fluentform', '_fluentform' ), array( 'fluentform_' ), array( 'fluentform' ) ),
			'wpsupercache' => array( 'WP Super Cache', array( 'wp-super-cache*' ), array( 'wpsupercache', 'wp_super_cache' ), array(), array( 'wp_cache', 'wpsc' ) ),
			'duplicator'  => array( 'Duplicator', array( 'duplicator*' ), array( 'duplicator_' ), array( 'duplicator_' ), array( 'duplicator' ) ),
			'sidccommerce' => array( 'Sidcraft Commerce', array( 'sidcraft-commerce*' ), array( 'sidcraft_commerce_', 'sidccofo_' ), array( 'sidccofo_' ), array( 'sidcraft_commerce', 'sidccofo' ) ),
			'botvanguard' => array( 'Sidcraft BotVanguard', array( 'sidcraft-bot-shield*', 'botvanguard*' ), array( 'botvanguard' ), array( 'botvanguard_' ), array( 'botvanguard' ) ),
			'vidcellar'   => array( 'VidCellar', array( 'vidcellar*' ), array( 'vidcellar' ), array( 'vidcellar_' ), array( 'vidcellar' ) ),
			'sidmail'     => array( 'Sidcraft Mail SMTP', array( 'sidcraft-mail-smtp*' ), array( 'sidcraft_mail_smtp' ), array( 'sidcraft_mail_smtp_' ), array( 'sidcraft_mail_smtp' ) ),
			'sidbuilder'  => array( 'Sidcraft Page Builder', array( 'sidcraft-page-builder*', 'sidcraft-builder-pro*', 'canvasly-wordpress-builder*' ), array( 'sidcraft_builder_pro', 'sidsyn_' ), array( 'sidcraft_builder_pro_' ), array( 'sidcraft_builder', 'sidsyn' ) ),
			'autoseo'     => array( 'Sidcraft AutoSEO (the earlier name of Search Boost Suite)', array( 'sidcraft-autoseo*' ), array( 'sidcraft_autoseo', 'sidcraft-autoseo' ), array( 'sidcraft_autoseo_' ), array( 'sidcraft_autoseo' ) ),
			'loginizer'   => array( 'Loginizer', array( 'loginizer*' ), array( 'loginizer' ), array( 'loginizer_' ), array( 'loginizer' ) ),
		);
	}

	/** Is this table WordPress core or one of Search Boost Suite's own? $suffix is the name after the site prefix. */
	private static function is_core_table( $suffix ) {
		$suffix = preg_replace( '/^\d+_/', '', $suffix ); // Multisite: "2_posts".
		if ( in_array( $suffix, array( 'posts', 'postmeta', 'comments', 'commentmeta', 'terms', 'termmeta', 'term_taxonomy', 'term_relationships', 'options', 'links', 'users', 'usermeta', 'blogs', 'blogmeta', 'site', 'sitemeta', 'signups', 'registration_log', 'blog_versions' ), true ) ) { return true; }
		return 0 === strpos( $suffix, 'sidcraft_rankboost_' ) || 0 === strpos( $suffix, 'sidcraft_vs_' ) || 0 === strpos( $suffix, 'svs_hits' ) || 0 === strpos( $suffix, self::SUSP );
	}

	/** Folder names of everything installed (active or not), lower case. */
	public static function installed() {
		if ( ! function_exists( 'get_plugins' ) ) { require_once ABSPATH . 'wp-admin/includes/plugin.php'; }
		$out = array();
		foreach ( array_keys( get_plugins() ) as $f ) { $out[] = strtolower( false !== strpos( $f, '/' ) ? dirname( $f ) : basename( $f, '.php' ) ); }
		foreach ( array_keys( get_mu_plugins() ) as $f ) { $out[] = strtolower( basename( $f, '.php' ) ); }
		return array_values( array_unique( $out ) );
	}

	/** Is any of the plugin's folders installed? */
	private static function owned( array $patterns, array $installed ) {
		foreach ( $patterns as $p ) {
			foreach ( $installed as $i ) { if ( fnmatch( $p, $i ) ) { return true; } }
		}
		return false;
	}

	private static function starts( $name, array $prefixes ) {
		foreach ( $prefixes as $p ) { if ( '' !== $p && 0 === stripos( $name, $p ) ) { return true; } }
		return false;
	}

	/** Strip the transient wrappers. Returns array( base name, is transient ). */
	private static function unwrap( $name ) {
		foreach ( array( '_site_transient_timeout_', '_transient_timeout_', '_site_transient_', '_transient_' ) as $w ) {
			if ( 0 === strpos( $name, $w ) ) { return array( substr( $name, strlen( $w ) ), true ); }
		}
		return array( $name, false );
	}

	/** Scan the database. Returns the plugins that are gone but left data, and tables nobody recognises. */
	public static function scan() {
		global $wpdb;
		$installed = self::installed(); $sigs = self::signatures(); $gone = array();
		foreach ( $sigs as $id => $s ) { if ( ! self::owned( $s[1], $installed ) ) { $gone[ $id ] = $s; } }
		$res = array( 'time' => time(), 'plugins' => array(), 'unknown' => array(), 'suspended' => array(), 'other' => array(), 'known' => count( $sigs ) );

		// Options and transients: one pass over the names.
		$bucket = array();
		if ( $gone ) {
			$rows = $wpdb->get_results( "SELECT option_name AS n, LENGTH(option_value) AS b FROM {$wpdb->options} LIMIT 200000", ARRAY_A );
			foreach ( (array) $rows as $r ) {
				list( $base, $tr ) = self::unwrap( $r['n'] );
				foreach ( $gone as $id => $s ) {
					if ( ! self::starts( $base, $s[2] ) ) { continue; }
					if ( ! isset( $bucket[ $id ] ) ) { $bucket[ $id ] = array( 'o' => 0, 'ob' => 0, 't' => 0, 'sample' => array() ); }
					if ( $tr ) { $bucket[ $id ]['t']++; } else { $bucket[ $id ]['o']++; $bucket[ $id ]['ob'] += (int) $r['b']; if ( count( $bucket[ $id ]['sample'] ) < 5 ) { $bucket[ $id ]['sample'][] = $r['n']; } }
					break;
				}
			}
		}
		// Scheduled tasks.
		$cron = array();
		$arr  = _get_cron_array();
		if ( is_array( $arr ) && $gone ) {
			foreach ( $arr as $events ) {
				foreach ( (array) $events as $hook => $e ) {
					foreach ( $gone as $id => $s ) { if ( self::starts( $hook, $s[4] ) ) { $cron[ $id ][ $hook ] = true; break; } }
				}
			}
		}
		// Tables.
		$tbl = array(); $unknown = array();
		$sizes = array();
		foreach ( Sidcraft_RankBoost_DbClean::tables() as $r ) { $sizes[ $r['name'] ] = (int) $r['data'] + (int) $r['idx']; }
		// Other WordPress installs that share this database (their own options table, with another prefix): never offered for clean-up.
		$all = Sidcraft_RankBoost_DbBackup::tables(); $others = array();
		foreach ( $all as $t ) { if ( 'options' === substr( $t, -7 ) && $t !== $wpdb->options && 0 === strpos( $t, $wpdb->prefix ) && strlen( $t ) > strlen( $wpdb->prefix ) + 7 && preg_match( '/_$/', substr( $t, 0, -7 ) ) ) { $others[ substr( $t, 0, -7 ) ] = 0; } }
		foreach ( $all as $t ) {
			$suffix = substr( $t, strlen( $wpdb->prefix ) );
			if ( 0 === strpos( $suffix, self::SUSP ) ) { $res['suspended'][] = array( 'name' => $t, 'orig' => $wpdb->prefix . substr( $suffix, strlen( self::SUSP ) ), 'rows' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) ), 'bytes' => isset( $sizes[ $t ] ) ? $sizes[ $t ] : 0 ); continue; }
			if ( self::is_core_table( $suffix ) ) { continue; }
			foreach ( $others as $op => $x ) { if ( 0 === strpos( $t, $op ) ) { $others[ $op ]++; continue 2; } }
			$suffix = preg_replace( '/^\d+_/', '', $suffix );
			$owner = '';
			foreach ( $sigs as $id => $s ) { if ( self::starts( $suffix, $s[3] ) ) { $owner = $id; break; } }
			$row = array( 'name' => $t, 'rows' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) ), 'bytes' => isset( $sizes[ $t ] ) ? $sizes[ $t ] : 0 );
			if ( '' !== $owner ) {
				if ( isset( $gone[ $owner ] ) ) { $tbl[ $owner ][] = $row; }
				continue; // Belongs to a plugin that is installed.
			}
			// Not a known plugin: if the name starts with an installed plugin's folder name it is theirs, otherwise report it as unrecognised.
			$mine = false;
			foreach ( $installed as $i ) {
				$norm = str_replace( '-', '_', $i ); $first = strtok( $norm, '_' );
				if ( 0 === strpos( $suffix, $norm ) || ( strlen( $first ) >= 4 && 0 === strpos( $suffix, $first ) ) ) { $mine = true; break; }
			}
			if ( ! $mine ) { if ( preg_match( '/^[a-z0-9]{1,8}_sidcraft_(rankboost|autoseo|vs)_/', $suffix ) ) { $row['hint'] = 'copy'; } $row['sfx'] = $suffix; $unknown[] = $row; }
		}
		foreach ( $gone as $id => $s ) {
			if ( ! isset( $bucket[ $id ] ) && empty( $cron[ $id ] ) && empty( $tbl[ $id ] ) ) { continue; }
			$b = isset( $bucket[ $id ] ) ? $bucket[ $id ] : array( 'o' => 0, 'ob' => 0, 't' => 0, 'sample' => array() );
			$res['plugins'][ $id ] = array( 'name' => $s[0], 'options' => $b['o'], 'bytes' => $b['ob'], 'transients' => $b['t'], 'sample' => $b['sample'], 'cron' => isset( $cron[ $id ] ) ? count( $cron[ $id ] ) : 0, 'tables' => isset( $tbl[ $id ] ) ? $tbl[ $id ] : array() );
		}
		// Keep only tables that no installed plugin, must-use plugin or theme refers to. If the files cannot all be checked in time, list none.
		$res['in_use'] = 0; $res['unchecked'] = 0;
		if ( $unknown ) {
			$chk = self::code_uses( wp_list_pluck( $unknown, 'sfx' ) );
			if ( ! $chk['complete'] ) { $res['unchecked'] = count( $unknown ); $unknown = array(); }
			else { $keep = array(); foreach ( $unknown as $u ) { if ( ! empty( $chk['used'][ $u['sfx'] ] ) ) { $res['in_use']++; } else { $keep[] = $u; } } $unknown = $keep; }
		}
		$res['unknown'] = $unknown; foreach ( $others as $op => $n ) { $res['other'][] = array( 'prefix' => $op, 'tables' => $n ); }
		set_transient( self::CACHE, $res, HOUR_IN_SECONDS );
		return $res;
	}

	public static function last() { $c = get_transient( self::CACHE ); return is_array( $c ) ? $c : null; }

	/**
	 * Remove the chosen leftovers. Everything is checked again against a fresh scan, a copy is saved first,
	 * and nothing is deleted if the copy cannot be written.
	 *
	 * @param string[] $ids    Plugin ids from signatures().
	 * @param string[] $tables Table names the person ticked (only tables of the chosen plugins are accepted).
	 * @return array|WP_Error  Counts and the saved file name.
	 */
	public static function cleanup( array $ids, array $tables ) {
		global $wpdb;
		if ( ! Sidcraft_RankBoost_DbBackup::allowed() ) { return new WP_Error( 'denied', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); }
		$fresh = self::scan(); $sigs = self::signatures(); $plan = array(); $drop = array();
		foreach ( $ids as $id ) {
			if ( ! isset( $fresh['plugins'][ $id ], $sigs[ $id ] ) ) { continue; }
			$plan[ $id ] = $sigs[ $id ];
			foreach ( $fresh['plugins'][ $id ]['tables'] as $t ) { if ( in_array( $t['name'], $tables, true ) ) { $drop[] = $t['name']; } }
		}
		if ( ! $plan ) { return new WP_Error( 'none', __( 'Nothing to remove. Run the scan again.', 'sidcraft-search-boost-suite' ) ); }

		return self::run( $plan, $drop );
	}

	/** Save a copy of what will be removed, then remove it. $plan = list of signature-shaped arrays, $drop = tables. */
	private static function run( array $plan, array $drop ) {
		global $wpdb;
		// 1. Save a copy of what will be removed.
		$dir = Sidcraft_RankBoost_DbBackup::dir();
		if ( '' === $dir ) { return new WP_Error( 'dir', __( 'The safety copy could not be saved (the uploads folder is not writable), so nothing was removed.', 'sidcraft-search-boost-suite' ) ); }
		$name = 'cleanup-' . gmdate( 'Ymd-His' ) . '-' . bin2hex( random_bytes( 8 ) ) . '.sql.php';
		$fh   = fopen( $dir . '/' . $name, 'wb' );
		if ( ! $fh ) { return new WP_Error( 'file', __( 'The safety copy could not be saved, so nothing was removed.', 'sidcraft-search-boost-suite' ) ); }
		$bad   = false;
		$write = static function ( $s ) use ( $fh, &$bad ) { if ( false === fwrite( $fh, $s ) ) { $bad = true; } };
		$write( "<?php exit; ?>\n" ); // the copy is a .php file whose first line stops it, so it prints nothing even on a server that ignores the folder's access rules.
		$write( Sidcraft_RankBoost_DbBackup::header_text( 'Copy of leftovers removed by Sidcraft Search Boost Suite: ' . ( $plan ? implode( ', ', array_map( static function ( $p ) { return $p[0]; }, $plan ) ) : 'tables' ) ) );
		$ident = '`' . str_replace( '`', '``', $wpdb->options ) . '`';
		foreach ( $plan as $s ) {
			foreach ( $s[2] as $p ) {
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $p ) . '%' ), ARRAY_A );
				foreach ( (array) $rows as $r ) {
					$write( 'INSERT IGNORE INTO ' . $ident . ' (option_name, option_value, autoload) VALUES (' . self::lit( $r['option_name'] ) . ',' . self::lit( $r['option_value'] ) . ',' . self::lit( $r['autoload'] ) . ");\n" );
				}
			}
		}
		foreach ( $drop as $t ) { Sidcraft_RankBoost_DbBackup::dump_table( $t, $write ); }
		$write( Sidcraft_RankBoost_DbBackup::footer_text() );
		fclose( $fh );
		if ( $bad ) { wp_delete_file( $dir . '/' . $name ); return new WP_Error( 'write', __( 'The safety copy could not be written completely (disk full?), so nothing was removed.', 'sidcraft-search-boost-suite' ) ); }

		// 2. Remove.
		$n = array( 'options' => 0, 'transients' => 0, 'cron' => 0, 'tables' => 0 );
		foreach ( $plan as $s ) {
			foreach ( $s[2] as $p ) {
				$n['options'] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $p ) . '%' ) );
				foreach ( array( '_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_' ) as $w ) {
					$n['transients'] += (int) $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( $w . $p ) . '%' ) );
				}
			}
			$arr   = _get_cron_array();
			$hooks = array();
			foreach ( is_array( $arr ) ? $arr : array() as $events ) {
				foreach ( (array) $events as $hook => $e ) { if ( self::starts( $hook, $s[4] ) ) { $hooks[ $hook ] = true; } }
			}
			foreach ( array_keys( $hooks ) as $hook ) { wp_unschedule_hook( $hook ); $n['cron']++; }
		}
		foreach ( array_unique( $drop ) as $t ) { $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $t ) ); $n['tables']++; }
		wp_cache_flush();
		self::scan();
		$n['file'] = $name;
		return $n;
	}

	/* ---------- any plugin: tables nobody recognises, and clean-up by name ---------- */

	/** Php files of everything installed that could use a table: plugins (active or not), must-use plugins and the themes in use. */
	private static function code_files() {
		$dirs = array(); foreach ( array_keys( get_plugins() ) as $f ) { $dirs[] = false !== strpos( $f, '/' ) ? WP_PLUGIN_DIR . '/' . dirname( $f ) : WP_PLUGIN_DIR . '/' . $f; }
		foreach ( array_keys( get_mu_plugins() ) as $f ) { $dirs[] = WPMU_PLUGIN_DIR . '/' . $f; }
		$dirs[] = get_template_directory(); $dirs[] = get_stylesheet_directory();
		$self = untrailingslashit( wp_normalize_path( SIDCRAFT_RANKBOOST_DIR ) ); // this plugin only lists names, it does not use other plugins' tables.
		return array_values( array_filter( array_unique( $dirs ), static function ( $d ) use ( $self ) { return untrailingslashit( wp_normalize_path( $d ) ) !== $self && ! is_link( $d ) || untrailingslashit( wp_normalize_path( (string) realpath( $d ) ) ) !== $self; } ) );
	}

	/**
	 * Does the code of an installed plugin or theme mention a table? $suffixes are table names without the site prefix.
	 * A table counts as used when its whole name, or its leading word with the underscore (for example "sidccofo_"), appears in any installed code.
	 * Returns array( 'used' => suffix => bool, 'complete' => false when the time or file limit was reached ).
	 */
	public static function code_uses( array $suffixes ) {
		$need = array(); foreach ( array_unique( $suffixes ) as $x ) { $x = (string) $x; $lead = strstr( $x, '_', true ); $need[ $x ] = array_values( array_filter( array( $x, false !== $lead && strlen( $lead ) >= 5 ? $lead . '_' : '' ) ) ); }
		$used = array_fill_keys( array_keys( $need ), false ); $start = microtime( true ); $files = 0; $complete = true;
		foreach ( self::code_files() as $dir ) {
			if ( is_file( $dir ) ) { $list = array( $dir ); }
			elseif ( is_dir( $dir ) ) { try { $list = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $dir, FilesystemIterator::SKIP_DOTS | FilesystemIterator::FOLLOW_SYMLINKS ), RecursiveIteratorIterator::LEAVES_ONLY, RecursiveIteratorIterator::CATCH_GET_CHILD ); } catch ( Exception $e ) { continue; } }
			else { continue; }
			foreach ( $list as $f ) {
				$path = is_string( $f ) ? $f : $f->getPathname(); if ( '.php' !== substr( $path, -4 ) ) { continue; }
				if ( ++$files > 60000 || microtime( true ) - $start > 25 ) { $complete = false; break 2; }
				$size = @filesize( $path ); if ( ! $size || $size > 4 * MB_IN_BYTES ) { continue; } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable file is skipped.
				$c = @file_get_contents( $path ); if ( false === $c ) { continue; } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reading installed plugin code, local files.
				foreach ( $need as $x => $words ) { if ( $used[ $x ] ) { continue; } foreach ( $words as $w ) { if ( false !== strpos( $c, $w ) ) { $used[ $x ] = true; break; } } }
				if ( ! in_array( false, $used, true ) ) { break 2; }
			}
		}
		return array( 'used' => $used, 'complete' => $complete );
	}

	/** Only tables from a fresh scan (unrecognised or suspended) can be acted on. */
	private static function pick( array $names, $which ) {
		$fresh = self::scan(); $ok = array();
		foreach ( $fresh[ $which ] as $t ) { $ok[ $t['name'] ] = $t; }
		$out = array(); foreach ( array_unique( $names ) as $n ) { if ( isset( $ok[ $n ] ) ) { $out[] = $ok[ $n ]; } }
		return $out;
	}

	/** Put tables aside by renaming them. Nothing is lost, and the site shows whether anything still needs them. */
	public static function suspend( array $names ) {
		global $wpdb; if ( ! Sidcraft_RankBoost_DbBackup::allowed() ) { return 0; } $n = 0;
		foreach ( self::pick( $names, 'unknown' ) as $t ) {
			$new = $wpdb->prefix . self::SUSP . substr( $t['name'], strlen( $wpdb->prefix ) ); if ( strlen( $new ) > 64 || $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $new ) ) ) ) { continue; }
			if ( false !== $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $t['name'], $new ) ) ) { $n++; }
		}
		self::scan(); return $n;
	}

	public static function restore( array $names ) {
		global $wpdb; if ( ! Sidcraft_RankBoost_DbBackup::allowed() ) { return 0; } $n = 0;
		foreach ( self::pick( $names, 'suspended' ) as $t ) {
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $t['orig'] ) ) ) ) { continue; }
			if ( false !== $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $t['name'], $t['orig'] ) ) ) { $n++; }
		}
		self::scan(); return $n;
	}

	/** Delete tables (unrecognised or suspended) after saving a copy. */
	public static function drop( array $names ) {
		if ( ! Sidcraft_RankBoost_DbBackup::allowed() ) { return new WP_Error( 'denied', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); }
		$t = array_merge( self::pick( $names, 'unknown' ), self::pick( $names, 'suspended' ) ); if ( ! $t ) { return new WP_Error( 'none', __( 'Nothing to remove. Run the scan again.', 'sidcraft-search-boost-suite' ) ); }
		return self::run( array(), array_values( array_unique( wp_list_pluck( $t, 'name' ) ) ) );
	}

	/** One table as an SQL file (any table from the scan lists). Sends the file and exits. */
	public static function send_table( $name ) {
		if ( ! Sidcraft_RankBoost_DbBackup::allowed() ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		$t = array_merge( self::pick( array( $name ), 'unknown' ), self::pick( array( $name ), 'suspended' ) ); if ( ! $t ) { wp_die( esc_html__( 'Unknown table.', 'sidcraft-search-boost-suite' ), 404 ); }
		nocache_headers(); header( 'Content-Type: application/sql; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $t[0]['name'] ) . '.sql"' ); header( 'X-Content-Type-Options: nosniff' );
		$sent = 0; $write = static function ( $s ) use ( &$sent ) { echo $s; $sent += strlen( $s ); if ( $sent > 262144 ) { $sent = 0; flush(); } }; // phpcs:ignore WordPress.Security.EscapeOutput -- an SQL file.
		$write( Sidcraft_RankBoost_DbBackup::header_text( 'Copy of one table' ) ); Sidcraft_RankBoost_DbBackup::dump_table( $t[0]['name'], $write ); $write( Sidcraft_RankBoost_DbBackup::footer_text() ); exit;
	}

	/** Clean the text a person typed into safe name starts. Returns array( prefixes, error text or '' ). */
	public static function custom_prefixes( $raw ) {
		$out = array(); $installed = self::installed(); $bad = array( 'wp_', 'wp-', 'widget_', 'theme_', 'transient', 'site_', 'user_', 'cron', 'active_', 'sidebars', 'blog', 'comment', 'post', 'term', 'default', 'admin', 'siteurl', 'home', 'upload', 'sidcraft', 'svs_', 'sbsoff' );
		foreach ( preg_split( '/[\s,]+/', strtolower( (string) $raw ) ) as $p ) {
			$p = trim( $p ); if ( '' === $p ) { continue; }
			if ( ! preg_match( '/^[a-z0-9_-]{4,40}$/', $p ) ) { /* translators: %s: the text typed */ return array( array(), sprintf( __( '“%s” is not usable. Use 4 to 40 letters, digits, - or _.', 'sidcraft-search-boost-suite' ), $p ) ); }
			foreach ( $bad as $b ) { if ( 0 === strpos( $p, $b ) || 0 === strpos( $b, $p ) ) { /* translators: %s: the text typed */ return array( array(), sprintf( __( '“%s” could match WordPress itself or this plugin, so it is not allowed.', 'sidcraft-search-boost-suite' ), $p ) ); } }
			foreach ( $installed as $i ) { $norm = str_replace( '-', '_', $i ); $q = str_replace( '-', '_', $p ); if ( 0 === strpos( $norm, $q ) || ( strlen( strtok( $norm, '_' ) ) >= 4 && 0 === strpos( $q, strtok( $norm, '_' ) ) ) ) { /* translators: 1: text typed, 2: plugin folder */ return array( array(), sprintf( __( '“%1$s” matches a plugin that is still installed (%2$s). Delete that plugin first.', 'sidcraft-search-boost-suite' ), $p, $i ) ); } }
			$out[] = $p; if ( count( $out ) >= 5 ) { break; }
		}
		return array( $out, $out ? '' : __( 'Type the name the plugin uses in the database, for example nextend2_ or smartslider.', 'sidcraft-search-boost-suite' ) );
	}

	/** What carries one of these name starts: tables, settings, temporary data and scheduled tasks. */
	public static function custom_scan( array $prefixes ) {
		global $wpdb; $res = array( 'time' => time(), 'prefixes' => $prefixes, 'options' => 0, 'bytes' => 0, 'transients' => 0, 'sample' => array(), 'cron' => array(), 'tables' => array() );
		if ( ! $prefixes ) { return $res; }
		$sizes = array(); foreach ( Sidcraft_RankBoost_DbClean::tables() as $r ) { $sizes[ $r['name'] ] = (int) $r['data'] + (int) $r['idx']; }
		foreach ( Sidcraft_RankBoost_DbBackup::tables() as $t ) {
			$suffix = preg_replace( '/^\d+_/', '', substr( $t, strlen( $wpdb->prefix ) ) ); if ( self::is_core_table( $suffix ) ) { continue; }
			if ( self::starts( $suffix, $prefixes ) ) { $res['tables'][] = array( 'name' => $t, 'rows' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $t ) ), 'bytes' => isset( $sizes[ $t ] ) ? $sizes[ $t ] : 0 ); }
		}
		foreach ( (array) $wpdb->get_results( "SELECT option_name AS n, LENGTH(option_value) AS b FROM {$wpdb->options} LIMIT 200000", ARRAY_A ) as $r ) {
			list( $base, $tr ) = self::unwrap( $r['n'] ); if ( ! self::starts( $base, $prefixes ) ) { continue; }
			if ( $tr ) { $res['transients']++; } else { $res['options']++; $res['bytes'] += (int) $r['b']; if ( count( $res['sample'] ) < 6 ) { $res['sample'][] = $r['n']; } }
		}
		$arr = _get_cron_array(); foreach ( is_array( $arr ) ? $arr : array() as $events ) { foreach ( (array) $events as $hook => $e ) { if ( self::starts( $hook, $prefixes ) ) { $res['cron'][ $hook ] = true; } } }
		$res['cron'] = array_keys( $res['cron'] );
		if ( $res['tables'] ) {
			$sfx = array(); foreach ( $res['tables'] as $i => $t ) { $sfx[ $i ] = preg_replace( '/^\d+_/', '', substr( $t['name'], strlen( $wpdb->prefix ) ) ); }
			$chk = self::code_uses( $sfx ); foreach ( $res['tables'] as $i => $t ) { $res['tables'][ $i ]['used'] = ! $chk['complete'] || ! empty( $chk['used'][ $sfx[ $i ] ] ); }
		}
		set_transient( self::CUSTOM, $res, HOUR_IN_SECONDS ); return $res;
	}

	public static function custom_last() { $c = get_transient( self::CUSTOM ); return is_array( $c ) ? $c : null; }

	/** Remove what a name-start scan found (settings, temporary data, scheduled tasks always; tables only the ticked ones). */
	public static function custom_cleanup( $raw, array $tables ) {
		if ( ! Sidcraft_RankBoost_DbBackup::allowed() ) { return new WP_Error( 'denied', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); }
		list( $pf, $err ) = self::custom_prefixes( $raw ); if ( $err ) { return new WP_Error( 'prefix', $err ); }
		$fresh = self::custom_scan( $pf ); $ok = wp_list_pluck( array_filter( $fresh['tables'], static function ( $t ) { return empty( $t['used'] ); } ), 'name' ); $drop = array_values( array_intersect( $tables, $ok ) );
		if ( ! $fresh['options'] && ! $fresh['transients'] && ! $fresh['cron'] && ! $drop ) { return new WP_Error( 'none', __( 'Nothing to remove.', 'sidcraft-search-boost-suite' ) ); }
		$r = self::run( array( 'custom' => array( implode( ', ', $pf ), array(), $pf, array(), $pf ) ), $drop ); delete_transient( self::CUSTOM ); return $r;
	}

	private static function lit( $v ) {
		return null === $v ? 'NULL' : "'" . str_replace( array( '\\', "'", "\n", "\r", "\0", "\x1a" ), array( '\\\\', "\\'", '\\n', '\\r', '\\0', '\\Z' ), (string) $v ) . "'";
	}
}
