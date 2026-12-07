<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Google Indexing API: tell Google at once when a page is added, changed or removed.
 * Google officially supports this for job posting and live-stream pages only; use it for those. It needs the Google service account
 * from the Insights tab, added as an owner of the site in Search Console. Limit: 200 notifications a day.
 */
class Sidcraft_RankBoost_GIndex {
	const OPTION = 'sidcraft_rankboost_gi';
	const SCOPE  = 'https://www.googleapis.com/auth/indexing';
	const URL    = 'https://indexing.googleapis.com/v3/urlNotifications:publish';
	const LOG    = 'sidcraft_rankboost_gi_log';
	const NONCE  = 'sidcraft_rankboost_gi';

	public static function defaults() { return array( 'on' => 0, 'types' => array() ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function sanitize( $in ) {
		$t = array(); foreach ( (array) ( $in['types'] ?? array() ) as $x ) { if ( in_array( $x, Sidcraft_RankBoost_Util::post_types(), true ) ) { $t[] = $x; } }
		return array( 'on' => empty( $in['on'] ) ? 0 : 1, 'types' => array_values( array_unique( $t ) ) );
	}

	public static function init() {
		add_action( 'transition_post_status', array( __CLASS__, 'on_status' ), 20, 3 );
		add_action( 'wp_ajax_sidcraft_rankboost_gi', array( __CLASS__, 'ajax' ) );
	}

	public static function ready() { return null !== Sidcraft_RankBoost_Google::account(); }
	private static function used_today() { $u = get_option( 'sidcraft_rankboost_gi_n', array() ); return ( is_array( $u ) && ( $u['d'] ?? '' ) === gmdate( 'Y-m-d' ) ) ? (int) $u['n'] : 0; }

	/** Send one notification. $type: URL_UPDATED or URL_DELETED. Returns true or WP_Error. */
	public static function notify( $url, $type = 'URL_UPDATED' ) {
		$url = esc_url_raw( $url ); if ( '' === $url ) { return new WP_Error( 'sbs_gi', 'Bad address' ); }
		if ( ! in_array( $type, array( 'URL_UPDATED', 'URL_DELETED' ), true ) ) { $type = 'URL_UPDATED'; }
		if ( ! self::ready() ) { return new WP_Error( 'sbs_gi', __( 'Connect the Google service account on the Insights tab first.', 'sidcraft-search-boost-suite' ) ); }
		if ( self::used_today() >= 200 ) { return new WP_Error( 'sbs_gi', __( 'Google allows 200 notifications a day and today’s are used up.', 'sidcraft-search-boost-suite' ) ); }
		update_option( 'sidcraft_rankboost_gi_n', array( 'd' => gmdate( 'Y-m-d' ), 'n' => self::used_today() + 1 ), false );
		$r = Sidcraft_RankBoost_Google::api( self::URL, array( 'url' => $url, 'type' => $type ), self::SCOPE );
		$log = get_option( self::LOG, array() ); $log = is_array( $log ) ? $log : array(); array_unshift( $log, array( 't' => time(), 'u' => $url, 'k' => $type, 'ok' => ! is_wp_error( $r ), 'm' => is_wp_error( $r ) ? $r->get_error_message() : '' ) ); update_option( self::LOG, array_slice( $log, 0, 25 ), false );
		return is_wp_error( $r ) ? $r : true;
	}

	public static function on_status( $new, $old, $post ) {
		$o = self::all(); if ( empty( $o['on'] ) || ! in_array( $post->post_type, (array) $o['types'], true ) || ! self::ready() || ! Sidcraft_RankBoost_IndexNow::allowed() ) { return; }
		if ( 'publish' === $new ) { self::notify( get_permalink( $post ), 'URL_UPDATED' ); }
		elseif ( 'publish' === $old && 'publish' !== $new ) { self::notify( get_permalink( $post ), 'URL_DELETED' ); }
	}

	public static function ajax() {
		check_ajax_referer( self::NONCE ); if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		$urls = array(); $host = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		foreach ( isset( $_POST['urls'] ) ? preg_split( '/\s+/', trim( sanitize_textarea_field( wp_unslash( $_POST['urls'] ) ) ) ) : array() as $u ) { // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
			$h = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( $u, PHP_URL_HOST ) ) );
			if ( preg_match( '#^https?://#i', $u ) && $h === $host && count( $urls ) < 20 ) { $urls[] = esc_url_raw( $u ); } // only addresses on this site.
		} // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$type = ( isset( $_POST['kind'] ) && 'remove' === sanitize_key( wp_unslash( $_POST['kind'] ) ) ) ? 'URL_DELETED' : 'URL_UPDATED'; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		if ( ! $urls ) { wp_send_json_error( array( 'message' => __( 'Type at least one full address (https://…) from this site.', 'sidcraft-search-boost-suite' ) ) ); }
		$ok = 0; $err = ''; foreach ( $urls as $u ) { $r = self::notify( $u, $type ); if ( is_wp_error( $r ) ) { $err = $r->get_error_message(); break; } $ok++; }
		wp_send_json_success( array( 'ok' => $ok, 'error' => $err ) );
	}

	public static function render() {
		$o = self::all(); $n = self::OPTION;
		echo '<h2>' . esc_html__( 'Google Indexing API', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'Tells Google straight away when a page is added, changed or removed. It uses the Google service account above, which must also be added as an owner of your site in Search Console.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<div class="notice notice-warning inline"><p><strong>' . esc_html__( 'For job posting and live-stream pages only.', 'sidcraft-search-boost-suite' ) . '</strong> ' . esc_html__( 'Google does not support this API for ordinary pages, posts or products, so do not expect them to be indexed any faster. Choose only job posting or live-stream content, both for automatic notices and for addresses you send by hand. For everything else, submit your sitemap in Search Console.', 'sidcraft-search-boost-suite' ) . '</p></div>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_gi_group' );
		echo '<p><label><input type="checkbox" name="' . esc_attr( $n ) . '[on]" value="1" ' . checked( ! empty( $o['on'] ), true, false ) . '> ' . esc_html__( 'Notify Google when pages of these types are published, updated or unpublished:', 'sidcraft-search-boost-suite' ) . '</label></p><p>';
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { $po = get_post_type_object( $pt ); if ( $po ) { echo '<label style="margin-right:14px"><input type="checkbox" name="' . esc_attr( $n ) . '[types][]" value="' . esc_attr( $pt ) . '" ' . checked( in_array( $pt, (array) $o['types'], true ), true, false ) . '> ' . esc_html( $po->labels->name ) . '</label>'; } }
		echo '</p>'; if ( ! self::ready() ) { echo '<p class="description">' . esc_html__( 'No Google service account is saved yet.', 'sidcraft-search-boost-suite' ) . '</p>'; }
		submit_button(); echo '</form>';
		echo '<p><textarea id="sbs-gi-urls" rows="3" class="large-text" placeholder="' . esc_attr__( 'Addresses, one per line (up to 20)', 'sidcraft-search-boost-suite' ) . '"></textarea><br><button type="button" class="button" data-gi="update">' . esc_html__( 'Tell Google these were added or changed', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button" data-gi="remove">' . esc_html__( 'Tell Google these were removed', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-gi-msg" aria-live="polite"></span></p>';
		wp_add_inline_script( 'sidcraft-sbs-more', 'window.sidcraftGi=' . wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ) ) ) . ';', 'before' );
		$log = get_option( self::LOG, array() ); if ( is_array( $log ) && $log ) { echo '<h3>' . esc_html__( 'Recent notifications', 'sidcraft-search-boost-suite' ) . '</h3><table class="widefat striped" style="max-width:900px"><tbody>'; foreach ( array_slice( $log, 0, 10 ) as $l ) { echo '<tr><td>' . esc_html( human_time_diff( (int) $l['t'] ) ) . ' ' . esc_html__( 'ago', 'sidcraft-search-boost-suite' ) . '</td><td>' . esc_html( $l['k'] ) . '</td><td>' . esc_html( $l['u'] ) . '</td><td>' . ( $l['ok'] ? '✔' : esc_html( $l['m'] ) ) . '</td></tr>'; } echo '</tbody></table>'; }
	}
}
