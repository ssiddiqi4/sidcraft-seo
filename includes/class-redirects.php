<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** 301 redirects created automatically when a URL changes, plus a 404 log that repairs near-miss URLs by itself. */
class Sidcraft_RankBoost_Redirects {

	public static function table()  { global $wpdb; return $wpdb->prefix . 'sidcraft_rankboost_redirects'; }
	public static function table404() { global $wpdb; return $wpdb->prefix . 'sidcraft_rankboost_404'; }

	public static function install() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		$charset = $wpdb->get_charset_collate();
		dbDelta( "CREATE TABLE " . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			source varchar(191) NOT NULL,
			target text NOT NULL,
			code smallint(3) NOT NULL DEFAULT 301,
			kind varchar(8) NOT NULL DEFAULT 'exact',
			auto tinyint(1) NOT NULL DEFAULT 0,
			hits bigint(20) unsigned NOT NULL DEFAULT 0,
			created datetime NOT NULL,
			last_hit datetime NULL,
			active_from datetime NULL,
			active_to datetime NULL,
			cat varchar(40) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			UNIQUE KEY source (source),
			KEY cat (cat)
		) $charset;" );
		dbDelta( "CREATE TABLE " . self::table404() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			path varchar(191) NOT NULL,
			hits bigint(20) unsigned NOT NULL DEFAULT 1,
			last_seen datetime NOT NULL,
			referrer varchar(250) NOT NULL DEFAULT '',
			ips varchar(250) NOT NULL DEFAULT '',
			first_seen datetime NULL,
			ua varchar(250) NOT NULL DEFAULT '',
			bot tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY path (path)
		) $charset;" );
		update_option( 'sidcraft_rankboost_db_version', SIDCRAFT_RANKBOOST_VERSION, false );
		self::rebuild_rules();
	}

	public static function init() {
		add_action( 'init', function () { if ( get_option( 'sidcraft_rankboost_db_version' ) !== SIDCRAFT_RANKBOOST_VERSION ) { self::install(); } } );
		add_action( 'init', array( __CLASS__, 'junk_hit' ), 1 );
		if ( ! Sidcraft_RankBoost_Settings::on( 'auto_redirects' ) ) { return; }
		add_action( 'template_redirect', array( __CLASS__, 'handle' ), 0 );
		add_action( 'template_redirect', array( __CLASS__, 'handle_404' ), 99 );
		add_action( 'post_updated', array( __CLASS__, 'on_post_updated' ), 10, 3 );
		add_action( 'transition_post_status', array( __CLASS__, 'on_publish' ), 10, 3 );
	}

	/** A page published at an address that has an automatic redirect: the redirect goes, so the page can be reached. */
	public static function on_publish( $new, $old, $post ) {
		if ( 'publish' !== $new || 'publish' === $old || ! in_array( $post->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { return; }
		$url = get_permalink( $post );
		if ( ! $url ) { return; }
		global $wpdb;
		$wpdb->delete( self::table(), array( 'source' => self::normalize( $url ), 'auto' => 1 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
	}

	/** Normalise a request path or URL to "/path" without query string or trailing slash. */
	public static function normalize( $url ) {
		$path = wp_parse_url( (string) $url, PHP_URL_PATH );
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$path = (string) $path;
		if ( '' !== $home && 0 === strpos( $path, $home ) ) { $path = substr( $path, strlen( $home ) ); }
		$path = '/' . trim( rawurldecode( $path ), '/' );
		return strtolower( substr( $path, 0, 190 ) );
	}

	const RULES = 'sidcraft_rankboost_rules';

	/** The pattern of a regex rule as a full PCRE expression (case-insensitive). */
	private static function rx( $p ) { return '~' . str_replace( '~', '\\~', $p ) . '~i'; }

	/**
	 * Add or replace a redirect. $kind: exact (one address), prefix (everything that starts with the address; a * in the target
	 * stands for the rest) or regex (a pattern; $1, $2 ... in the target). A $code of 410 or 451 needs no target.
	 */
	/** $from, $to (local time, 'Y-m-d H:i' or 'Y-m-d\TH:i') and $cat: leave them out (false) to keep what is stored, or pass null / '' to clear. */
	public static function add( $source, $target, $auto = 0, $code = 301, $kind = 'exact', $from = false, $to = false, $cat = false ) {
		global $wpdb;
		$kind = in_array( $kind, array( 'exact', 'prefix', 'regex' ), true ) ? $kind : 'exact';
		$code = in_array( (int) $code, array( 301, 302, 307, 308, 410, 451 ), true ) ? (int) $code : 301;
		if ( 'regex' === $kind ) {
			$src = substr( trim( (string) $source ), 0, 191 );
			if ( '' === $src || in_array( $src, array( '.*', '^.*$', '.+', '^.+$', '^', '$' ), true ) || false === @preg_match( self::rx( $src ), '' ) ) { return false; } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- checks that the pattern compiles.
		} else {
			$src = self::normalize( $source );
			if ( '/' === $src || '' === $src ) { return false; }
		}
		if ( in_array( $code, array( 410, 451 ), true ) ) { $target = ''; }
		else {
			$target = esc_url_raw( $target );
			if ( '' === $target || ( 'exact' === $kind && self::normalize( $target ) === $src ) ) { return false; }
		}
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
			'INSERT INTO %i (source, target, code, kind, auto, created) VALUES (%s, %s, %d, %s, %d, %s) ON DUPLICATE KEY UPDATE target = VALUES(target), code = VALUES(code), kind = VALUES(kind)',
			self::table(), $src, $target, $code, $kind, (int) $auto, current_time( 'mysql', true )
		) );
		if ( false !== $from || false !== $to || false !== $cat ) {
			$set = array();
			if ( false !== $from ) { $set['active_from'] = self::dt( $from ); }
			if ( false !== $to ) { $set['active_to'] = self::dt( $to ); }
			if ( false !== $cat ) { $set['cat'] = substr( trim( sanitize_text_field( (string) $cat ) ), 0, 40 ); }
			$wpdb->update( self::table(), $set, array( 'source' => $src ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		}
		if ( 'exact' === $kind ) { $wpdb->delete( self::table404(), array( 'path' => $src ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		else { self::rebuild_rules(); }
		do_action( 'sidcraft_rankboost_redirects_changed' );
		return true;
	}

	/** Pattern rules live in one small autoloaded option, so requests that match nothing cost no extra query. */

	/** A local date-time typed on a form to UTC for the database, or null when empty or not a date. */
	public static function dt( $v ) {
		$v = trim( str_replace( 'T', ' ', (string) $v ) ); if ( '' === $v ) { return null; }
		$ts = strtotime( $v ); if ( false === $ts ) { return null; }
		return get_gmt_from_date( gmdate( 'Y-m-d H:i:s', $ts ) );
	}
	/** 'scheduled', 'expired' or 'active' for a row that may have a window. */
	public static function window_state( $from, $to ) {
		$now = gmdate( 'Y-m-d H:i:s' );
		if ( ! empty( $from ) && $from > $now ) { return 'scheduled'; }
		if ( ! empty( $to ) && $to < $now ) { return 'expired'; }
		return 'active';
	}
	public static function update_meta( $id, $cat, $from, $to ) {
		global $wpdb; $id = (int) $id; if ( $id < 1 ) { return false; }
		$r = $wpdb->update( self::table(), array( 'cat' => substr( trim( sanitize_text_field( (string) $cat ) ), 0, 40 ), 'active_from' => self::dt( $from ), 'active_to' => self::dt( $to ) ), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		self::rebuild_rules(); do_action( 'sidcraft_rankboost_redirects_changed' ); return false !== $r;
	}
	public static function categories() { global $wpdb; return (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT cat FROM %i WHERE cat <> '' ORDER BY cat ASC LIMIT 100", self::table() ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.

	/* ---------- 404 monitor settings ---------- */

	const M404 = 'sidcraft_rankboost_m404';
	public static function m404_defaults() { return array( 'ignore_bots' => 0, 'ignore_paths' => '', 'days' => 90, 'max' => 1000 ); }
	public static function m404() { $o = get_option( self::M404, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::m404_defaults() ); }
	public static function m404_sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $paths = array();
		foreach ( preg_split( '/\R/', (string) ( $in['ignore_paths'] ?? '' ) ) as $l ) { $l = trim( sanitize_text_field( $l ) ); if ( '' !== $l && count( $paths ) < 100 ) { $paths[ $l ] = $l; } }
		return array( 'ignore_bots' => empty( $in['ignore_bots'] ) ? 0 : 1, 'ignore_paths' => implode( "\n", $paths ), 'days' => max( 7, min( 365, (int) ( $in['days'] ?? 90 ) ) ), 'max' => max( 100, min( 5000, (int) ( $in['max'] ?? 1000 ) ) ) );
	}
	public static function is_bot( $ua ) { return '' === trim( (string) $ua ) || (bool) preg_match( '/bot|crawl|spider|slurp|bingpreview|facebookexternalhit|embedly|quora|pinterest|headless|python|curl|wget|java\/|go-http|libwww|scrapy|monitor|uptime|check|fetch|httpclient|okhttp|axios|node-fetch|postman|phantom|lighthouse|gtmetrix|pingdom/i', (string) $ua ); }
	/** Paths to leave out of the list: a start ("/old/"), or a pattern with * for any text ("/*.php"). */
	public static function path_ignored( $path ) {
		foreach ( preg_split( '/\R/', (string) self::m404()['ignore_paths'] ) as $p ) {
			$p = trim( $p ); if ( '' === $p ) { continue; }
			if ( false !== strpos( $p, '*' ) ) { if ( preg_match( '#^' . str_replace( '\*', '.*', preg_quote( $p, '#' ) ) . '$#i', $path ) ) { return true; } }
			elseif ( 0 === stripos( $path, $p ) ) { return true; }
		}
		return false;
	}

	public static function rebuild_rules() {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, source, target, code, kind, active_from, active_to FROM %i WHERE kind <> 'exact' ORDER BY id ASC LIMIT 500", self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		update_option( self::RULES, is_array( $rows ) ? $rows : array(), true );
	}

	/** Find the first pattern rule that matches this request path. Returns array( rule, target ) or null. */
	public static function match_rule( $raw_path ) {
		$rules = get_option( self::RULES, array() ); if ( ! is_array( $rules ) || ! $rules ) { return null; }
		$norm = self::normalize( $raw_path );
		foreach ( $rules as $r ) {
			if ( 'active' !== self::window_state( $r['active_from'] ?? null, $r['active_to'] ?? null ) ) { continue; }
			if ( 'prefix' === $r['kind'] ) {
				$p = (string) $r['source'];
				if ( $norm === $p || 0 === strpos( $norm, $p . '/' ) ) {
					$rest = ltrim( substr( $norm, strlen( $p ) ), '/' );
					return array( $r, false !== strpos( (string) $r['target'], '*' ) ? str_replace( '*', $rest, (string) $r['target'] ) : (string) $r['target'] );
				}
			} elseif ( 'regex' === $r['kind'] ) {
				$path = '/' . ltrim( rawurldecode( (string) wp_parse_url( $raw_path, PHP_URL_PATH ) ), '/' ); // the address as typed, trailing slash included.
				$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' ); if ( '' !== $home && 0 === strpos( $path, $home ) ) { $path = substr( $path, strlen( $home ) ); }
				$rx = self::rx( (string) $r['source'] );
				if ( 1 === @preg_match( $rx, $path ) ) { return array( $r, (string) preg_replace( $rx, (string) $r['target'], $path, 1 ) ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad pattern must never break the site.
			}
		}
		return null;
	}

	/** Answer "gone": the address was removed on purpose. */
	public static function send_gone( $code = 410 ) {
		status_header( (int) $code ); nocache_headers(); header( 'X-Robots-Tag: noindex' );
		wp_die( esc_html( 451 === (int) $code ? __( 'This content is not available for legal reasons.', 'sidcraft-search-boost-suite' ) : __( 'This page has been removed permanently.', 'sidcraft-search-boost-suite' ) ), '', array( 'response' => (int) $code ) );
	}

	/** CSV of all redirects: source,target,code,kind. */
	public static function export_csv() {
		global $wpdb; $out = "source,target,code,kind,category,from,to\n";
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT source, target, code, kind, cat, active_from, active_to FROM %i ORDER BY id ASC', self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		$cell = function ( $v ) { $v = (string) $v; if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) { $v = "'" . $v; } return '"' . str_replace( '"', '""', $v ) . '"'; };
		foreach ( (array) $rows as $r ) { $out .= implode( ',', array( $cell( $r['source'] ), $cell( $r['target'] ), (int) $r['code'], $cell( $r['kind'] ), $cell( $r['cat'] ), $cell( $r['active_from'] ? get_date_from_gmt( $r['active_from'], 'Y-m-d H:i' ) : '' ), $cell( $r['active_to'] ? get_date_from_gmt( $r['active_to'], 'Y-m-d H:i' ) : '' ) ) ) . "\n"; }
		return $out;
	}

	/** Import "source,target[,code[,kind]]" lines. Returns array( added, skipped ). */
	public static function import_csv( $text ) {
		$added = $skipped = 0; $n = 0;
		foreach ( preg_split( '/\R/', (string) $text ) as $line ) {
			if ( '' === trim( $line ) ) { continue; }
			$f = str_getcsv( $line ); $n++;
			if ( 1 === $n && 'source' === strtolower( trim( (string) $f[0] ) ) ) { continue; }
			$src = ltrim( trim( (string) ( $f[0] ?? '' ) ), "'" ); $tgt = ltrim( trim( (string) ( $f[1] ?? '' ) ), "'" );
			$code = isset( $f[2] ) && is_numeric( $f[2] ) ? (int) $f[2] : 301; $kind = isset( $f[3] ) ? strtolower( trim( $f[3] ) ) : 'exact';
			if ( $n > 5000 ) { break; }
			if ( '' !== $tgt && 0 === strpos( $tgt, '/' ) ) { $tgt = home_url( $tgt ); }
			$cat = isset( $f[4] ) ? ltrim( trim( (string) $f[4] ), "'" ) : false; $from = isset( $f[5] ) && '' !== trim( (string) $f[5] ) ? trim( (string) $f[5] ) : false; $to = isset( $f[6] ) && '' !== trim( (string) $f[6] ) ? trim( (string) $f[6] ) : false;
			self::add( $src, $tgt, 0, $code, $kind, $from, $to, $cat ) ? $added++ : $skipped++;
		}
		return array( $added, $skipped );
	}

	public static function delete( $id ) {
		global $wpdb;
		$r = $wpdb->delete( self::table(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		self::rebuild_rules();
		do_action( 'sidcraft_rankboost_redirects_changed' );
		return $r;
	}

	private static function skip_request() {
		return isset( $_SERVER['HTTP_X_SIDCRAFT_LINKCHECK'] ) || is_admin() || wp_doing_ajax() || wp_doing_cron() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || is_customize_preview() || is_preview();
	}

	public static function handle() {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : 'GET';
		if ( self::skip_request() || 'GET' !== $method ) { return; }
		global $wpdb;
		$path = self::normalize( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
		$now  = gmdate( 'Y-m-d H:i:s' );
		$row  = $wpdb->get_row( $wpdb->prepare( "SELECT id, target, code, auto FROM %i WHERE source = %s AND kind = 'exact' AND (active_from IS NULL OR active_from <= %s) AND (active_to IS NULL OR active_to >= %s)", self::table(), $path, $now, $now ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table, redirect lookups must be live.
		if ( ! $row ) {
			$m = self::match_rule( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '' );
			if ( ! $m ) { return; }
			$row = (object) array( 'id' => (int) $m[0]['id'], 'target' => $m[1], 'code' => (int) $m[0]['code'] );
		}
		// An automatic redirect (made when a slug changed) must never hide a page that now lives at that address: that sent visitors round in circles.
		if ( ! empty( $row->auto ) && is_singular() && self::normalize( (string) get_permalink( get_queried_object_id() ) ) === $path ) {
			$wpdb->delete( self::table(), array( 'id' => (int) $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
			return;
		}
		$wpdb->query( $wpdb->prepare( 'UPDATE %i SET hits = hits + 1, last_hit = %s WHERE id = %d', self::table(), current_time( 'mysql', true ), $row->id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		if ( in_array( (int) $row->code, array( 410, 451 ), true ) ) { self::send_gone( (int) $row->code ); }
		$row->target = esc_url_raw( $row->target );
		if ( 0 === strpos( $row->target, '/' ) && 0 !== strpos( $row->target, '//' ) ) { $row->target = home_url( $row->target ); }
		wp_redirect( $row->target, (int) $row->code ); // phpcs:ignore WordPress.Security.SafeRedirect -- target was validated with esc_url_raw when saved; may be external by design.
		exit;
	}

	/** Slug changed on a published post: the old URL keeps working. */
	public static function on_post_updated( $post_id, $after, $before ) {
		if ( 'publish' !== $after->post_status || 'publish' !== $before->post_status ) { return; }
		if ( ! in_array( $after->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { return; }
		$old = get_permalink( $before );
		$new = get_permalink( $after );
		if ( $old && $new && $old !== $new ) {
			self::add( $old, $new, 1 );
			// Keep redirects one hop: anything that pointed at the old address now points at the new one.
			global $wpdb;
			$wpdb->query( $wpdb->prepare( 'UPDATE %i SET target = %s WHERE target = %s', self::table(), esc_url_raw( $new ), esc_url_raw( $old ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		}
	}

	const GONE = 'sidcraft_rankboost_gone';

	/** Address beginnings (like /itm/) that never existed on this site and are answered with 410 Gone. */
	public static function gone_prefixes() { $g = get_option( self::GONE, array() ); return is_array( $g ) ? array_values( $g ) : array(); }

	public static function is_gone( $path ) {
		foreach ( self::gone_prefixes() as $p ) { if ( 0 === strpos( $path . '/', $p ) ) { return true; } }
		return false;
	}

	/** Is any published page or post at an address that starts like this? Then it must not be marked as gone. */
	public static function prefix_in_use( $prefix ) {
		foreach ( get_posts( array( 'post_type' => 'any', 'post_status' => 'publish', 'posts_per_page' => 3000, 'fields' => 'ids', 'no_found_rows' => true ) ) as $id ) {
			if ( 0 === strpos( self::normalize( get_permalink( $id ) ) . '/', $prefix ) ) { return true; }
		}
		return false;
	}

	/** Add a prefix and remove the matching entries from the broken-URL list. Returns the number removed, or false if the prefix is not allowed. */
	public static function mark_gone( $prefix ) {
		$prefix = strtolower( '/' . trim( preg_replace( '#[^a-zA-Z0-9/_\-.~%]#', '', (string) $prefix ), '/' ) . '/' );
		if ( strlen( $prefix ) < 3 || '/wp-' === substr( $prefix, 0, 4 ) || self::prefix_in_use( $prefix ) ) { return false; }
		$g = self::gone_prefixes(); if ( ! in_array( $prefix, $g, true ) ) { $g[] = $prefix; update_option( self::GONE, array_slice( $g, 0, 100 ), false ); }
		global $wpdb;
		$n = (int) $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE path LIKE %s', self::table404(), $wpdb->esc_like( rtrim( $prefix, '/' ) ) . '/%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		return $n;
	}

	public static function unmark_gone( $prefix ) { update_option( self::GONE, array_values( array_diff( self::gone_prefixes(), array( $prefix ) ) ), false ); }

	/** On a 404: try to find the page the visitor meant; otherwise record it. */
	public static function handle_404() {
		if ( self::skip_request() || ! is_404() ) { return; }
		$raw  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = self::normalize( $raw );
		if ( self::is_gone( $path ) ) { status_header( 410 ); nocache_headers(); header( 'X-Robots-Tag: noindex' ); return; } // never existed here: tell search engines to forget it, and do not list it.
		if ( preg_match( '#\.(?:jpe?g|png|gif|webp|svg|ico|css|js|map|woff2?|ttf|php|xml|txt|zip|pdf)$#', $path ) ) { return; }
		if ( self::is_scanner_path( $path ) ) { return; } // bot probes are not worth logging or fixing.
		$ua = isset( $_SERVER['HTTP_USER_AGENT'] ) ? substr( sanitize_text_field( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ) ), 0, 250 ) : ''; $isbot = self::is_bot( $ua ) ? 1 : 0;
		if ( ( $isbot && self::m404()['ignore_bots'] ) || self::path_ignored( $path ) ) { return; }
		if ( Sidcraft_RankBoost_Settings::on( 'fuzzy_404' ) ) {
			$target = self::guess( $path );
			if ( $target ) {
				self::add( $raw, $target, 1 );
				wp_redirect( $target, 301 ); // phpcs:ignore WordPress.Security.SafeRedirect -- internal permalink.
				exit;
			}
		}
		global $wpdb;
		$ref = isset( $_SERVER['HTTP_REFERER'] ) ? substr( esc_url_raw( wp_unslash( $_SERVER['HTTP_REFERER'] ) ), 0, 250 ) : '';
		$ips = self::remember_ip( $path );
		$wpdb->query( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
			'INSERT INTO %i (path, hits, last_seen, referrer, ips, first_seen, ua, bot) VALUES (%s, 1, %s, %s, %s, %s, %s, %d) ON DUPLICATE KEY UPDATE hits = hits + 1, last_seen = VALUES(last_seen), ua = VALUES(ua), bot = LEAST(bot, VALUES(bot)), referrer = IF(VALUES(referrer) <> %s, VALUES(referrer), referrer), ips = VALUES(ips)',
			self::table404(), $path, current_time( 'mysql', true ), $ref, $ips, current_time( 'mysql', true ), $ua, $isbot, ''
		) );
	}

	/** The address of the visitor. Uses Sidcraft BotVanguard's setting for proxies and Cloudflare when that plugin is active. */
	public static function visitor_ip() {
		$G = Sidcraft_RankBoost_Admin::bv( 'Guard' );
		if ( '' !== $G ) { return (string) $G::client_ip(); }
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		return filter_var( $ip, FILTER_VALIDATE_IP ) ? $ip : '';
	}

	/** The last few different addresses that asked for this path (newest first), as a comma-separated string. */
	private static function remember_ip( $path ) {
		global $wpdb;
		$ip  = self::visitor_ip();
		$old = (string) $wpdb->get_var( $wpdb->prepare( 'SELECT ips FROM %i WHERE path = %s', self::table404(), $path ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		$list = array_values( array_filter( array_unique( array_merge( '' !== $ip ? array( $ip ) : array(), '' !== $old ? explode( ',', $old ) : array() ) ) ) );
		return substr( implode( ',', array_slice( $list, 0, 5 ) ), 0, 250 );
	}

	/** Paths that only vulnerability scanners ask for (web shells, config files, admin panels). */
	public static function is_scanner_path( $path ) {
		// A path that is only a random ID (UUID) is never a real page: bots and browser tools generate these.
		if ( preg_match( '#^/?[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/?$#i', (string) $path ) ) { return true; }
		return (bool) preg_match( '#(^|/)(shell|shells|webshell|cmd|c99|r57|wso|b37[4]k|backdoor|eval-stdin|phpmyadmin|pma|myadmin|adminer|wp-admin|wp-login|wp-config|wp-includes|xmlrpc|cgi-bin|boaform|actuator|solr|wp-content/plugins|\.env|\.git|\.svn|\.ds_store|\.aws|vendor/phpunit)(/|$|\.)#i', (string) $path );
	}

	/** Find the published page or post this missing URL most likely meant. */
	public static function guess( $path, $min = 88 ) {
		$segments = array_values( array_filter( explode( '/', $path ) ) );
		if ( ! $segments ) { return ''; }
		$last = sanitize_title( end( $segments ) );
		if ( '' === $last || strlen( $last ) < 3 ) { return ''; }
		$slugs = get_transient( 'sidcraft_rankboost_slugs' );
		if ( ! is_array( $slugs ) ) {
			global $wpdb;
			$types = Sidcraft_RankBoost_Util::post_types();
			$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
			$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_name FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ($in) AND post_name <> '' LIMIT 5000", $types ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- one %s per post type, built above.
			$slugs = wp_list_pluck( $rows, 'post_name', 'ID' );
			set_transient( 'sidcraft_rankboost_slugs', $slugs, HOUR_IN_SECONDS );
		}
		$best = 0; $best_id = 0;
		foreach ( $slugs as $id => $slug ) {
			if ( $slug === $last ) { $best = 100; $best_id = $id; break; }
			similar_text( $last, $slug, $pct );
			// A slug that merely starts with the missing one (or the reverse) is a strong hint too.
			if ( strlen( $last ) >= 6 && ( 0 === strpos( $slug, $last ) || 0 === strpos( $last, $slug ) ) ) { $pct = max( $pct, 90 ); }
			if ( $pct > $best ) { $best = $pct; $best_id = $id; }
		}
		if ( $best_id && $best >= $min ) {
			$link = get_permalink( $best_id );
			if ( $link && self::normalize( $link ) !== $path ) { return $link; }
		}
		return '';
	}

	public static function counts() {
		global $wpdb;
		return array(
			'redirects' => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
			'auto'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE auto = %d', self::table(), 1 ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
			'hits'      => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(hits),0) FROM %i', self::table() ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
			'missing'   => (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table404() ) ), // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		);
	}

	/** Remove every address from the broken-URL list. Returns how many were removed. */
	public static function clear_404() {
		global $wpdb;
		$n = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table404() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i', self::table404() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		return $n;
	}

	public static function delete_404( $id ) {
		global $wpdb;
		$wpdb->delete( self::table404(), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
	}

	/** Keep the 404 log small: drop entries older than 90 days and cap the table. */
	public static function prune() {
		global $wpdb;
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, path FROM %i LIMIT %d', self::table404(), 1000 ) ) as $row ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
			if ( self::is_scanner_path( $row->path ) ) { self::delete_404( $row->id ); }
		}
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE last_seen < %s', self::table404(), gmdate( 'Y-m-d H:i:s', time() - (int) self::m404()['days'] * DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE id NOT IN (SELECT id FROM (SELECT id FROM %i ORDER BY hits DESC, last_seen DESC LIMIT %d) t)', self::table404(), self::table404(), (int) self::m404()['max'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
	}

	/* ---------- Junk paths (for example /-/-/-/-/-/-/) ---------- */

	/** True for a path or search text made only of slashes, dashes, dots, underscores and tildes (6 or more slashes, or 10+ characters), or that holds one of the owner's extra patterns. */
	public static function is_junk( $text ) {
		$t = trim( (string) rawurldecode( (string) $text ) );
		if ( '' === $t ) { return false; }
		if ( preg_match( '#^[/\\\\\-_.~\s]+$#', $t ) && ( substr_count( $t, '/' ) + substr_count( $t, '\\' ) ) >= 6 ) { return true; }
		$extra = (string) Sidcraft_RankBoost_Settings::get( 'junk_extra' );
		if ( '' !== $extra ) {
			$tl = strtolower( $t );
			foreach ( preg_split( '/\R/', $extra, -1, PREG_SPLIT_NO_EMPTY ) as $l ) { $l = strtolower( trim( $l ) ); if ( strlen( $l ) >= 4 && false !== strpos( $tl, $l ) ) { return true; } }
		}
		return false;
	}

	/** The last addresses blocked by the junk rule. */
	public static function recent_junk() { $r = get_option( 'sidcraft_rankboost_junk', array() ); return is_array( $r ) ? array_slice( $r, 0, 15 ) : array(); }

	/** Runs early on every visitor request: an address that asks for a junk path is refused, and blocked for good through Sidcraft BotVanguard. */
	public static function junk_hit() {
		if ( ! Sidcraft_RankBoost_Settings::on( 'junk_block' ) || self::skip_request() || ( defined( 'WP_CLI' ) && WP_CLI ) ) { return; }
		$uri  = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH );
		$s    = isset( $_GET['s'] ) && is_string( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read only, matched against a pattern.
		if ( ! self::is_junk( $path ) && ! self::is_junk( $s ) ) { return; }
		if ( is_user_logged_in() ) { return; }
		$ip = self::visitor_ip();
		$S  = Sidcraft_RankBoost_Admin::bv( 'Settings' );
		$perm = false;
		if ( '' !== $ip ) {
			if ( '' !== $S && method_exists( $S, 'is_allowed_ip' ) && $S::is_allowed_ip( $ip ) ) { return; } // the owner's own never-block list.
			list( $engine ) = Sidcraft_RankBoost_Admin::search_engine( $ip );
			if ( $engine ) { return; } // a genuine search engine crawler is never blocked.
			// A permanent block needs three junk requests from the same IPv4 address within a day, so one bad link or one odd request never blocks anyone. IPv6 addresses are only refused: a search engine's IPv6 crawler cannot be verified here.
			$k = 'sidcraft_rankboost_junk_' . md5( $ip ); $hits = (int) get_transient( $k ) + 1; set_transient( $k, $hits, DAY_IN_SECONDS );
			if ( $hits >= 3 && false === strpos( $ip, ':' ) && '' !== $S && false !== $S::add_line( 'ip_block', $ip ) ) { $perm = true; }
			$log = self::recent_junk(); array_unshift( $log, array( 'ip' => sanitize_text_field( $ip ), 't' => time(), 'path' => sanitize_text_field( substr( '' !== $path ? $path : $s, 0, 80 ) ), 'perm' => $perm ) );
			update_option( 'sidcraft_rankboost_junk', array_slice( $log, 0, 30 ), false );
		}
		if ( ! headers_sent() ) { status_header( 403 ); nocache_headers(); header( 'Content-Type: text/plain; charset=utf-8' ); header( 'X-Robots-Tag: noindex' ); }
		echo 'Forbidden';
		exit;
	}
}
