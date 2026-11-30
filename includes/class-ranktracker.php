<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Rank tracker: pick the search phrases that matter and see their average Google position day by day (from Search Console).
 * Needs the Google service account from the Insights tab. History comes from Search Console, so a new phrase shows the last 28 days at once.
 */
class Sidcraft_RankBoost_RankTracker {
	const OPTION = 'sidcraft_rankboost_rt';
	const CRON   = 'sidcraft_rankboost_rt_sync';
	const NONCE  = 'sidcraft_rankboost_rt';
	const MAX    = 30;

	public static function table() { global $wpdb; return $wpdb->prefix . 'sidcraft_rankboost_rank'; }
	public static function install() {
		global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php'; $c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			day date NOT NULL,
			q varchar(191) NOT NULL,
			pos float NOT NULL DEFAULT 0,
			clicks int(10) unsigned NOT NULL DEFAULT 0,
			impr int(10) unsigned NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			UNIQUE KEY dq (day, q),
			KEY q (q)
		) $c;" );
		update_option( 'sidcraft_rankboost_rt_db', '1', false );
	}

	public static function keywords() { $k = get_option( self::OPTION, array() ); return is_array( $k ) ? array_values( $k ) : array(); }
	public static function sanitize( $in ) {
		$raw = is_array( $in ) ? implode( "\n", $in ) : (string) $in; $o = array();
		foreach ( preg_split( '/\R/', $raw ) as $l ) { $l = Sidcraft_RankBoost_Util::lower( trim( preg_replace( '/\s+/u', ' ', sanitize_text_field( $l ) ) ) ); if ( '' !== $l && count( $o ) < self::MAX ) { $o[ $l ] = $l; } }
		return array_values( $o );
	}

	public static function init() {
		add_action( 'init', function () { if ( '1' !== get_option( 'sidcraft_rankboost_rt_db' ) ) { self::install(); } if ( self::keywords() && Sidcraft_RankBoost_Google::connected() ) { if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 2 * HOUR_IN_SECONDS, 'daily', self::CRON ); } } else { wp_clear_scheduled_hook( self::CRON ); } } );
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( 'wp_ajax_sidcraft_rankboost_rt', array( __CLASS__, 'ajax' ) );
	}

	/** Fetch the last 28 days for one phrase and store them. Returns the number of days stored, or WP_Error. */
	public static function sync_keyword( $q ) {
		if ( ! Sidcraft_RankBoost_Google::connected() ) { return new WP_Error( 'sbs_rt', __( 'Connect Search Console on the Insights tab first.', 'sidcraft-search-boost-suite' ) ); }
		$site = Sidcraft_RankBoost_Google::all()['gsc_site']; $end = gmdate( 'Y-m-d', time() - 3 * DAY_IN_SECONDS ); $start = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		$j = Sidcraft_RankBoost_Google::api( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site ) . '/searchAnalytics/query', array( 'startDate' => $start, 'endDate' => $end, 'dimensions' => array( 'date' ), 'rowLimit' => 40, 'dimensionFilterGroups' => array( array( 'filters' => array( array( 'dimension' => 'query', 'operator' => 'equals', 'expression' => $q ) ) ) ) ) );
		if ( is_wp_error( $j ) ) { return $j; }
		global $wpdb; $n = 0;
		foreach ( (array) ( $j['rows'] ?? array() ) as $r ) {
			$day = (string) ( $r['keys'][0] ?? '' ); if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $day ) ) { continue; }
			$wpdb->query( $wpdb->prepare( 'INSERT INTO %i (day, q, pos, clicks, impr) VALUES (%s, %s, %f, %d, %d) ON DUPLICATE KEY UPDATE pos = VALUES(pos), clicks = VALUES(clicks), impr = VALUES(impr)', self::table(), $day, $q, (float) ( $r['position'] ?? 0 ), (int) ( $r['clicks'] ?? 0 ), (int) ( $r['impressions'] ?? 0 ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$n++;
		}
		return $n;
	}

	public static function cron() {
		$t = time(); foreach ( self::keywords() as $q ) { if ( time() - $t > 45 ) { wp_schedule_single_event( time() + 120, self::CRON ); return; } self::sync_keyword( $q ); }
	}

	/** Per phrase: latest position, change over about a week, 28 days of points, clicks and impressions. */
	public static function report() {
		global $wpdb; $out = array();
		foreach ( self::keywords() as $q ) {
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT day, pos, clicks, impr FROM %i WHERE q = %s ORDER BY day DESC LIMIT 30', self::table(), $q ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
			$rows = array_reverse( (array) $rows ); $last = $rows ? end( $rows ) : null; $prev = null;
			if ( $last ) { foreach ( $rows as $r ) { if ( strtotime( $r['day'] ) <= strtotime( $last['day'] ) - 6 * DAY_IN_SECONDS ) { $prev = $r; } } }
			$out[] = array( 'q' => $q, 'pos' => $last ? round( (float) $last['pos'], 1 ) : null, 'change' => ( $last && $prev ) ? round( (float) $prev['pos'] - (float) $last['pos'], 1 ) : null, 'clicks' => array_sum( array_map( 'intval', wp_list_pluck( $rows, 'clicks' ) ) ), 'impr' => array_sum( array_map( 'intval', wp_list_pluck( $rows, 'impr' ) ) ), 'points' => array_map( 'floatval', wp_list_pluck( $rows, 'pos' ) ) );
		}
		return $out;
	}

	public static function ajax() {
		check_ajax_referer( self::NONCE ); if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'save' === $do ) { $k = self::sanitize( isset( $_POST['kw'] ) ? sanitize_textarea_field( wp_unslash( $_POST['kw'] ) ) : '' ); update_option( self::OPTION, $k, false ); wp_send_json_success( array( 'n' => count( $k ) ) ); } // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		if ( 'sync' === $do ) { $q = isset( $_POST['q'] ) ? Sidcraft_RankBoost_Util::lower( sanitize_text_field( wp_unslash( $_POST['q'] ) ) ) : ''; if ( ! in_array( $q, self::keywords(), true ) ) { wp_send_json_error( array( 'message' => 'Unknown phrase' ) ); } $r = self::sync_keyword( $q ); if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ) ); } wp_send_json_success( array( 'days' => $r ) ); } // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		wp_send_json_error( array( 'message' => 'Unknown action' ) );
	}

	private static function spark( array $pts ) {
		if ( count( $pts ) < 2 ) { return ''; } $w = 120; $h = 28; $min = min( $pts ); $max = max( $pts ); $rng = max( 0.1, $max - $min ); $d = '';
		foreach ( $pts as $i => $v ) { $x = round( $i / ( count( $pts ) - 1 ) * $w, 1 ); $y = round( ( ( $v - $min ) / $rng ) * ( $h - 4 ) + 2, 1 ); $d .= ( 0 === $i ? 'M' : 'L' ) . $x . ' ' . $y; } // position 1 is the top, so a falling line is an improvement.
		return '<svg width="' . (int) $w . '" height="' . (int) $h . '" role="img" aria-label="' . esc_attr__( 'Position over the last days', 'sidcraft-search-boost-suite' ) . '"><path d="' . esc_attr( $d ) . '" fill="none" stroke="#2271b1" stroke-width="1.5"/></svg>';
	}

	public static function render() {
		echo '<h2>' . esc_html__( 'Rank tracker', 'sidcraft-search-boost-suite' ) . '</h2>';
		if ( ! Sidcraft_RankBoost_Google::connected() ) { echo '<p>' . esc_html__( 'Connect Search Console (above) to track the position of your search phrases.', 'sidcraft-search-boost-suite' ) . '</p>'; return; }
		echo '<p>' . esc_html( sprintf( /* translators: %d: maximum phrases */ __( 'Type up to %d phrases, one per line. Positions are daily averages from Google Search Console (about 3 days behind), updated every day.', 'sidcraft-search-boost-suite' ), self::MAX ) ) . '</p>';
		echo '<p><textarea id="sbs-rt-kw" rows="5" class="large-text">' . esc_textarea( implode( "\n", self::keywords() ) ) . '</textarea><br><button type="button" class="button button-primary" data-rt="save">' . esc_html__( 'Save and update', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-rt-msg" aria-live="polite"></span></p>';
		wp_add_inline_script( 'sidcraft-sbs-more', 'window.sidcraftRt=' . wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ) ) ) . ';', 'before' );
		$rep = self::report(); if ( ! $rep ) { return; }
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Phrase', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Position', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Change (7 days)', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( '28 days', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Clicks', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Impressions', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $rep as $r ) {
			$ch = null === $r['change'] ? '–' : ( $r['change'] > 0 ? '▲ ' . $r['change'] : ( $r['change'] < 0 ? '▼ ' . abs( $r['change'] ) : '=' ) );
			echo '<tr><td>' . esc_html( $r['q'] ) . '</td><td>' . esc_html( null === $r['pos'] ? '–' : (string) $r['pos'] ) . '</td><td style="color:' . ( ( $r['change'] ?? 0 ) > 0 ? '#00a32a' : ( ( $r['change'] ?? 0 ) < 0 ? '#d63638' : 'inherit' ) ) . '">' . esc_html( $ch ) . '</td><td>' . self::spark( $r['points'] ) . '</td><td>' . (int) $r['clicks'] . '</td><td>' . (int) $r['impr'] . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput -- spark() escapes its output.
		}
		echo '</tbody></table><p class="description">' . esc_html__( '▲ means the page moved up (a lower number is better). “–” means Google had no data for the phrase yet.', 'sidcraft-search-boost-suite' ) . '</p>';
	}
}
