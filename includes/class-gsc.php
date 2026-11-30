<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Search Console insights: real queries per page, a main phrase suggested from what the page already ranks for, "striking distance"
 * pages (positions 8-20 with many impressions), pages whose title earns fewer clicks than their position should, a weekly email,
 * and the numbers shown in the editor sidebar. Data is read with a Google service account and kept in a table on this site.
 */
class Sidcraft_RankBoost_Gsc {
	const CRON = 'sidcraft_rankboost_gsc_sync';
	const DIGEST = 'sidcraft_rankboost_digest';

	public static function table() { global $wpdb; return $wpdb->prefix . 'sidcraft_rankboost_gsc'; }

	public static function install() {
		global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php'; $c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			period tinyint(1) NOT NULL DEFAULT 0,
			url_hash char(32) NOT NULL,
			url varchar(500) NOT NULL,
			q varchar(191) NOT NULL DEFAULT '',
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			impr int(10) unsigned NOT NULL DEFAULT 0,
			pos float NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY pu (period, url_hash),
			KEY pi (period, impr)
		) $c;" );
		update_option( 'sidcraft_rankboost_gsc_db', '1', false );
	}

	public static function init() {
		add_action( 'init', function () { if ( '1' !== get_option( 'sidcraft_rankboost_gsc_db' ) ) { self::install(); } } );
		add_action( self::CRON, array( __CLASS__, 'sync' ) );
		add_action( self::DIGEST, array( __CLASS__, 'digest' ) );
		add_action( 'init', array( __CLASS__, 'plan' ) );
	}

	public static function plan() {
		if ( Sidcraft_RankBoost_Google::connected() ) { if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 1800, 'daily', self::CRON ); } } else { wp_clear_scheduled_hook( self::CRON ); }
		if ( Sidcraft_RankBoost_Google::all()['digest_on'] && Sidcraft_RankBoost_Google::connected() ) { if ( ! wp_next_scheduled( self::DIGEST ) ) { wp_schedule_event( time() + 3 * DAY_IN_SECONDS, 'weekly', self::DIGEST ); } } else { wp_clear_scheduled_hook( self::DIGEST ); }
	}

	public static function hash( $url ) { return md5( strtolower( untrailingslashit( preg_replace( '/[#?].*$/', '', (string) $url ) ) ) ); }

	/* ---------- fetching ---------- */

	private static function query( $start, $end, array $dims, $limit_rows = 50000 ) {
		$site = Sidcraft_RankBoost_Google::all()['gsc_site']; $rows = array(); $start_row = 0;
		while ( count( $rows ) < $limit_rows ) {
			$j = Sidcraft_RankBoost_Google::api( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site ) . '/searchAnalytics/query', array( 'startDate' => $start, 'endDate' => $end, 'dimensions' => $dims, 'rowLimit' => 25000, 'startRow' => $start_row, 'type' => 'web' ) );
			if ( is_wp_error( $j ) ) { return $j; }
			$batch = (array) ( $j['rows'] ?? array() ); foreach ( $batch as $r ) { $rows[] = $r; }
			if ( count( $batch ) < 25000 ) { break; } $start_row += 25000;
		}
		return $rows;
	}

	/** Download the last 28 days (and the 28 before, per page) and replace the stored data. Returns array( pages, rows ) or WP_Error. */
	public static function sync() {
		if ( ! Sidcraft_RankBoost_Google::connected() ) { return new WP_Error( 'sbs_g', __( 'Not connected.', 'sidcraft-search-boost-suite' ) ); }
		global $wpdb; $end = gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ); $start = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS ); $pe = gmdate( 'Y-m-d', time() - 31 * DAY_IN_SECONDS ); $ps = gmdate( 'Y-m-d', time() - 58 * DAY_IN_SECONDS );
		$cur = self::query( $start, $end, array( 'page', 'query' ) ); if ( is_wp_error( $cur ) ) { self::status( $cur->get_error_message() ); return $cur; }
		$prev = self::query( $ps, $pe, array( 'page' ), 25000 ); if ( is_wp_error( $prev ) ) { $prev = array(); }
		$t = self::table(); $wpdb->query( $wpdb->prepare( 'TRUNCATE TABLE %i', $t ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		$pages = array();
		$ins = function ( $period, $rows, $has_q ) use ( $wpdb, $t, &$pages ) {
			foreach ( array_chunk( $rows, 400 ) as $chunk ) {
				$v = array(); $a = array();
				foreach ( $chunk as $r ) { $url = (string) $r['keys'][0]; $q = $has_q ? mb_substr( (string) $r['keys'][1], 0, 190 ) : ''; $v[] = '(%d, %s, %s, %s, %d, %d, %f)'; array_push( $a, $period, self::hash( $url ), mb_substr( $url, 0, 500 ), $q, (int) $r['clicks'], (int) $r['impressions'], (float) $r['position'] ); if ( ! $period ) { $pages[ self::hash( $url ) ] = 1; } }
				if ( $v ) { $wpdb->query( $wpdb->prepare( "INSERT INTO %i (period, url_hash, url, q, clicks, impr, pos) VALUES " . implode( ',', $v ), array_merge( array( $t ), $a ) ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- only %d / %s / %f placeholders are joined; every value goes through prepare().
			}
		};
		$ins( 0, $cur, true ); $ins( 1, $prev, false );
		$ga = Sidcraft_RankBoost_Google::ga4_pages(); if ( ! is_wp_error( $ga ) ) { update_option( 'sidcraft_rankboost_ga', $ga, false ); }
		$bq = Sidcraft_RankBoost_Bing::queries(); if ( ! is_wp_error( $bq ) ) { update_option( 'sidcraft_rankboost_bing', $bq, false ); }
		self::status( '' ); update_option( 'sidcraft_rankboost_gsc_last', array( 'time' => time(), 'pages' => count( $pages ), 'rows' => count( $cur ), 'from' => $start, 'to' => $end ), false );
		return array( 'pages' => count( $pages ), 'rows' => count( $cur ) );
	}

	private static function status( $err ) { update_option( 'sidcraft_rankboost_gsc_err', $err, false ); }

	/* ---------- reading ---------- */

	public static function last() { $l = get_option( 'sidcraft_rankboost_gsc_last', array() ); return is_array( $l ) ? $l : array(); }

	/** Everything known about one page. */
	public static function for_post( $post ) {
		$post = get_post( $post ); if ( ! $post ) { return array( 'connected' => false ); }
		if ( ! Sidcraft_RankBoost_Google::connected() ) { return array( 'connected' => false, 'message' => __( 'Connect Google Search Console under Search Boost Suite > Insights to see what this page ranks for.', 'sidcraft-search-boost-suite' ) ); }
		global $wpdb; $h = self::hash( get_permalink( $post ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT q AS query, clicks, impr AS impressions, pos AS position FROM %i WHERE period = 0 AND url_hash = %s ORDER BY impr DESC LIMIT 25', self::table(), $h ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$tot = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(clicks) AS c, SUM(impr) AS i, SUM(pos * impr) / NULLIF(SUM(impr), 0) AS p FROM %i WHERE period = 0 AND url_hash = %s', self::table(), $h ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$focus = ''; foreach ( (array) $rows as $r ) { if ( (int) $r['impressions'] >= 5 && (float) $r['position'] <= 40 && str_word_count( $r['query'] ) <= 6 ) { $focus = $r['query']; break; } }
		$v = Sidcraft_RankBoost_Cwv::summary( $post );
		$ga = get_option( 'sidcraft_rankboost_ga', array() ); $path = (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH ); $g = is_array( $ga ) && isset( $ga[ $path ] ) ? $ga[ $path ] : null;
		return array( 'connected' => true, 'clicks' => (int) ( $tot['c'] ?? 0 ), 'impressions' => (int) ( $tot['i'] ?? 0 ), 'position' => (float) ( $tot['p'] ?? 0 ), 'queries' => $rows ?: array(), 'suggested_focus' => $focus, 'vitals' => $v, 'sessions' => $g ? $g[0] : null );
	}

	public static function totals( $period = 0 ) {
		global $wpdb; $r = $wpdb->get_row( $wpdb->prepare( 'SELECT SUM(clicks) AS c, SUM(impr) AS i, SUM(pos * impr) / NULLIF(SUM(impr), 0) AS p FROM %i WHERE period = %d', self::table(), $period ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$c = (int) ( $r['c'] ?? 0 ); $i = (int) ( $r['i'] ?? 0 ); return array( 'clicks' => $c, 'impr' => $i, 'ctr' => $i ? $c / $i * 100 : 0, 'pos' => (float) ( $r['p'] ?? 0 ) );
	}

	public static function top_pages( $n = 15 ) {
		global $wpdb; return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT url, url_hash, SUM(clicks) AS clicks, SUM(impr) AS impr, SUM(pos * impr) / NULLIF(SUM(impr), 0) AS pos FROM %i WHERE period = 0 GROUP BY url_hash, url ORDER BY clicks DESC, impr DESC LIMIT %d', self::table(), $n ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	public static function top_queries( $n = 15 ) {
		global $wpdb; return (array) $wpdb->get_results( $wpdb->prepare( "SELECT q, SUM(clicks) AS clicks, SUM(impr) AS impr, SUM(pos * impr) / NULLIF(SUM(impr), 0) AS pos FROM %i WHERE period = 0 AND q <> '' GROUP BY q ORDER BY clicks DESC, impr DESC LIMIT %d", self::table(), $n ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Query/page pairs at positions 8-20 with enough impressions: one push from page one. */
	public static function striking( $n = 25 ) {
		global $wpdb; $min = (int) Sidcraft_RankBoost_Google::all()['min_impr'];
		return (array) $wpdb->get_results( $wpdb->prepare( "SELECT url, q, clicks, impr, pos FROM %i WHERE period = 0 AND q <> '' AND pos >= 8 AND pos <= 20 AND impr >= %d ORDER BY impr DESC LIMIT %d", self::table(), $min, $n ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** The share of searchers who click at a given average position (typical values). */
	public static function expected_ctr( $pos ) {
		$curve = array( 1 => 28, 2 => 15, 3 => 11, 4 => 8, 5 => 6.5, 6 => 5, 7 => 4, 8 => 3.2, 9 => 2.8, 10 => 2.5 );
		$p = (int) round( max( 1, $pos ) ); if ( isset( $curve[ $p ] ) ) { return $curve[ $p ]; }
		return max( 0.4, 2.5 - ( $p - 10 ) * 0.12 );
	}

	/** Pages that show up a lot but earn far fewer clicks than their position normally does. */
	public static function low_ctr( $n = 20 ) {
		$min = max( 100, (int) Sidcraft_RankBoost_Google::all()['min_impr'] * 2 ); $out = array();
		foreach ( self::top_pages( 400 ) as $r ) {
			if ( (int) $r['impr'] < $min || (float) $r['pos'] > 20 ) { continue; }
			$ctr = $r['impr'] ? $r['clicks'] / $r['impr'] * 100 : 0; $exp = self::expected_ctr( (float) $r['pos'] );
			if ( $ctr < $exp * 0.5 ) { $r['ctr'] = $ctr; $r['expected'] = $exp; $out[] = $r; }
		}
		usort( $out, function ( $a, $b ) { return ( $b['impr'] * ( $b['expected'] - $b['ctr'] ) ) <=> ( $a['impr'] * ( $a['expected'] - $a['ctr'] ) ); } );
		return array_slice( $out, 0, $n );
	}

	/** Ready-made title and description ideas that include the phrase people already use to find the page. */
	public static function ideas( $post, $query ) {
		$post = get_post( $post ); if ( ! $post ) { return array(); }
		$title = Sidcraft_RankBoost_Util::clean( get_the_title( $post ) ); $q = trim( $query ); $Q = mb_strtoupper( mb_substr( $q, 0, 1 ) ) . mb_substr( $q, 1 ); $y = gmdate( 'Y' ); $out = array();
		$tl = Sidcraft_RankBoost_Util::lower( $title ); $ql = Sidcraft_RankBoost_Util::lower( $q );
		$cands = array();
		if ( false === strpos( $tl, $ql ) ) { $cands[] = $Q . ': ' . $title; $cands[] = $title . ' – ' . $Q; } else { $cands[] = $title . ' (' . $y . ' guide)'; $cands[] = $Q . ': what you need to know (' . $y . ')'; }
		$cands[] = 'How to ' . $ql . ' – ' . $title; $seen = array();
		foreach ( $cands as $c ) { $c = Sidcraft_RankBoost_Util::truncate( $c, 60 ); if ( ! isset( $seen[ $c ] ) && Sidcraft_RankBoost_Util::len( $c ) >= 20 ) { $seen[ $c ] = 1; $out[] = array( 'apply' => 'title', 'value' => $c ); } }
		$d = Sidcraft_RankBoost_Meta::description_for_post( $post ); if ( false === strpos( Sidcraft_RankBoost_Util::lower( $d ), $ql ) ) { $out[] = array( 'apply' => 'desc', 'value' => Sidcraft_RankBoost_Util::truncate( $Q . ': ' . $d, 158 ) ); }
		return array_slice( $out, 0, 4 );
	}

	/* ---------- weekly email ---------- */

	public static function digest_text() {
		$now = self::totals( 0 ); $prev = self::totals( 1 ); $l = self::last();
		$d = function ( $a, $b ) { if ( ! $b ) { return ''; } $p = ( $a - $b ) / $b * 100; return sprintf( ' (%s%d%%)', $p >= 0 ? '+' : '', round( $p ) ); };
		$t = sprintf( "Search Console, last 28 days (%s to %s)\n\nClicks: %d%s\nImpressions: %d%s\nAverage position: %.1f\n\n", $l['from'] ?? '', $l['to'] ?? '', $now['clicks'], $d( $now['clicks'], $prev['clicks'] ), $now['impr'], $d( $now['impr'], $prev['impr'] ), $now['pos'] );
		global $wpdb;
		$cur = $wpdb->get_results( $wpdb->prepare( "SELECT url_hash, url, SUM(clicks) AS c FROM %i WHERE period = 0 GROUP BY url_hash, url", self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$pv = array(); foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT url_hash, SUM(clicks) AS c FROM %i WHERE period = 1 GROUP BY url_hash', self::table() ), ARRAY_A ) as $r ) { $pv[ $r['url_hash'] ] = (int) $r['c']; } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$chg = array(); foreach ( (array) $cur as $r ) { $chg[] = array( $r['url'], (int) $r['c'] - ( $pv[ $r['url_hash'] ] ?? 0 ), (int) $r['c'] ); }
		usort( $chg, function ( $a, $b ) { return $b[1] <=> $a[1]; } );
		$up = array_slice( array_filter( $chg, function ( $x ) { return $x[1] > 0; } ), 0, 5 ); $down = array_slice( array_reverse( array_filter( $chg, function ( $x ) { return $x[1] < 0; } ) ), 0, 5 );
		if ( $up ) { $t .= "Pages gaining clicks\n"; foreach ( $up as $x ) { $t .= sprintf( "  +%d  %s\n", $x[1], $x[0] ); } $t .= "\n"; }
		if ( $down ) { $t .= "Pages losing clicks\n"; foreach ( $down as $x ) { $t .= sprintf( "  %d  %s\n", $x[1], $x[0] ); } $t .= "\n"; }
		$st = self::striking( 5 ); if ( $st ) { $t .= "Closest to page one (positions 8-20)\n"; foreach ( $st as $r ) { $t .= sprintf( "  “%s” — position %.1f, %d impressions — %s\n", $r['q'], $r['pos'], $r['impr'], $r['url'] ); } $t .= "\n"; }
		$lc = self::low_ctr( 3 ); if ( $lc ) { $t .= "Titles worth rewriting (few clicks for their position)\n"; foreach ( $lc as $r ) { $t .= sprintf( "  %s — %.1f%% clicks, about %.1f%% expected — %s\n", $r['url'], $r['ctr'], $r['expected'], $r['url'] ); } $t .= "\n"; }
		return $t . admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=insights' ) . "\n";
	}

	public static function digest() {
		$o = Sidcraft_RankBoost_Google::all(); if ( ! $o['digest_on'] ) { return; }
		$to = '' !== $o['digest_email'] ? $o['digest_email'] : get_option( 'admin_email' ); if ( ! self::last() ) { return; }
		wp_mail( $to, '[' . Sidcraft_RankBoost_Meta::site_name() . '] ' . __( 'Your weekly search report', 'sidcraft-search-boost-suite' ), self::digest_text() );
	}
}
