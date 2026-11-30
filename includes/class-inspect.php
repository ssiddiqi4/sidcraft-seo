<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Search Console URL inspection: ask Google how it sees one of your pages (indexed or not, which page it picked as the main one, when it last
 * visited, mobile and rich-result status). Uses the Google service account from the Insights tab. Google allows about 2,000 checks a day per site.
 */
class Sidcraft_RankBoost_Inspect {
	const URL   = 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect';
	const NONCE = 'sidcraft_rankboost_inspect';

	public static function init() { add_action( 'wp_ajax_sidcraft_rankboost_inspect', array( __CLASS__, 'ajax' ) ); }

	private static function used_today() { $u = get_option( 'sidcraft_rankboost_inspect_n', array() ); return ( is_array( $u ) && ( $u['d'] ?? '' ) === gmdate( 'Y-m-d' ) ) ? (int) $u['n'] : 0; }

	/** Plain words for Google's codes. */
	public static function verdict_text( $v ) { $m = array( 'PASS' => __( 'Good', 'sidcraft-search-boost-suite' ), 'NEUTRAL' => __( 'Not indexed (not an error)', 'sidcraft-search-boost-suite' ), 'PARTIAL' => __( 'Partly good', 'sidcraft-search-boost-suite' ), 'FAIL' => __( 'Problem', 'sidcraft-search-boost-suite' ), 'VERDICT_UNSPECIFIED' => __( 'Unknown', 'sidcraft-search-boost-suite' ) ); return $m[ $v ] ?? (string) $v; }

	/** Reduce Google's answer to what a person needs. */
	public static function summarize( array $j ) {
		$r = (array) ( $j['inspectionResult'] ?? array() ); $ix = (array) ( $r['indexStatusResult'] ?? array() ); $mo = (array) ( $r['mobileUsabilityResult'] ?? array() ); $rr = (array) ( $r['richResultsResult'] ?? array() );
		$items = array(); foreach ( (array) ( $rr['detectedItems'] ?? array() ) as $it ) { $items[] = (string) ( $it['richResultType'] ?? '' ); }
		$same = ! empty( $ix['googleCanonical'] ) && ! empty( $ix['userCanonical'] ) ? ( $ix['googleCanonical'] === $ix['userCanonical'] ) : null;
		return array(
			'verdict' => (string) ( $ix['verdict'] ?? '' ), 'verdict_text' => self::verdict_text( (string) ( $ix['verdict'] ?? '' ) ), 'coverage' => (string) ( $ix['coverageState'] ?? '' ), 'robots' => (string) ( $ix['robotsTxtState'] ?? '' ), 'indexing' => (string) ( $ix['indexingState'] ?? '' ), 'fetch' => (string) ( $ix['pageFetchState'] ?? '' ),
			'last_crawl' => (string) ( $ix['lastCrawlTime'] ?? '' ), 'crawled_as' => (string) ( $ix['crawledAs'] ?? '' ), 'google_canonical' => (string) ( $ix['googleCanonical'] ?? '' ), 'user_canonical' => (string) ( $ix['userCanonical'] ?? '' ), 'canonical_match' => $same,
			'sitemaps' => array_map( 'strval', (array) ( $ix['sitemap'] ?? array() ) ), 'mobile' => (string) ( $mo['verdict'] ?? '' ), 'rich' => (string) ( $rr['verdict'] ?? '' ), 'rich_items' => array_values( array_filter( $items ) ), 'link' => (string) ( $r['inspectionResultLink'] ?? '' ),
		);
	}

	public static function run( $url ) {
		$g = Sidcraft_RankBoost_Google::all(); if ( ! Sidcraft_RankBoost_Google::connected() ) { return new WP_Error( 'sbs_i', __( 'Connect Search Console on the Insights tab first.', 'sidcraft-search-boost-suite' ) ); }
		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) ); $h = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		if ( '' === $url || $h !== Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ) ) { return new WP_Error( 'sbs_i', __( 'Type a full address from this site (https://…).', 'sidcraft-search-boost-suite' ) ); }
		$ck = 'sidcraft_rankboost_insp_' . md5( $url ); $hit = get_transient( $ck ); if ( is_array( $hit ) ) { return $hit; }
		if ( self::used_today() >= 1500 ) { return new WP_Error( 'sbs_i', __( 'Today’s limit of checks is used up. Try again tomorrow.', 'sidcraft-search-boost-suite' ) ); }
		update_option( 'sidcraft_rankboost_inspect_n', array( 'd' => gmdate( 'Y-m-d' ), 'n' => self::used_today() + 1 ), false );
		$j = Sidcraft_RankBoost_Google::api( self::URL, array( 'inspectionUrl' => $url, 'siteUrl' => $g['gsc_site'], 'languageCode' => substr( get_locale(), 0, 2 ) ) );
		if ( is_wp_error( $j ) ) { return $j; }
		$s = self::summarize( $j ); $s['url'] = $url; set_transient( $ck, $s, HOUR_IN_SECONDS ); return $s;
	}

	public static function ajax() {
		check_ajax_referer( self::NONCE ); if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		$u = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$r = self::run( $u ); if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ) ); } wp_send_json_success( $r );
	}

	public static function render() {
		if ( ! Sidcraft_RankBoost_Google::connected() ) { return; }
		wp_add_inline_script( 'sidcraft-sbs-more', 'window.sidcraftIns=' . wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ), 'home' => home_url( '/' ) ) ) . ';', 'before' );
		echo '<h2>' . esc_html__( 'Inspect a page in Google', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'Ask Google how it sees one of your pages: indexed or not, which address it chose as the main one, when it last visited, and mobile and rich-result status.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p><input type="url" id="sbs-ins-url" class="regular-text" placeholder="' . esc_attr( home_url( '/' ) ) . '"> <button type="button" class="button" data-ins="go">' . esc_html__( 'Inspect', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-ins-msg" aria-live="polite"></span></p><div id="sbs-ins-out"></div>';
	}
}
