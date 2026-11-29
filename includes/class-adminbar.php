<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** One "Search Boost" menu in the top admin bar (front end and dashboard): clear caches, regenerate the sitemap. */
class Sidcraft_RankBoost_Bar {

	public static function init() {
		add_action( 'admin_bar_menu', array( __CLASS__, 'menu' ), 80 );
		add_action( 'admin_notices', array( __CLASS__, 'notice_admin' ) );
		add_action( 'wp_footer', array( __CLASS__, 'notice_front' ) );
	}

	private static function link( $do ) {
		return wp_nonce_url( admin_url( 'admin-post.php?action=sidcraft_rankboost_speed&do=' . $do . '&back=ref' ), 'sidcraft_rankboost_speed' );
	}

	public static function menu( $bar ) {
		if ( ! is_user_logged_in() || ! current_user_can( 'manage_options' ) || ! is_admin_bar_showing() ) { return; }
		$id = 'sidcraft-rankboost-bar';
		$bar->add_node( array( 'id' => $id, 'title' => '<span class="ab-icon dashicons dashicons-performance" style="font-family:dashicons;top:2px"></span><span class="ab-label">' . esc_html__( 'Search Boost', 'sidcraft-search-boost-suite' ) . '</span>', 'href' => admin_url( 'admin.php?page=sidcraft-search-boost-suite' ) ) );
		$items = array(
			array( 'clear_cache', __( 'Clear page cache', 'sidcraft-search-boost-suite' ) ),
			array( 'clear_min', __( 'Clear minified files', 'sidcraft-search-boost-suite' ) ),
			array( 'clear_everything', __( 'Clear page cache + minified files', 'sidcraft-search-boost-suite' ) ),
		);
		if ( Sidcraft_RankBoost_Speed::all()['cache'] ) { $items[] = array( 'preload', __( 'Preload cache now', 'sidcraft-search-boost-suite' ) ); }
		if ( Sidcraft_RankBoost_Sitemap::own() ) { $items[] = array( 'sitemap_now', __( 'Generate sitemap & notify search engines', 'sidcraft-search-boost-suite' ) ); }
		foreach ( $items as $it ) {
			$bar->add_node( array( 'parent' => $id, 'id' => $id . '-' . $it[0], 'title' => esc_html( $it[1] ), 'href' => self::link( $it[0] ) ) );
		}
		$bar->add_node( array( 'parent' => $id, 'id' => $id . '-dash', 'title' => esc_html__( 'Open Search Boost dashboard', 'sidcraft-search-boost-suite' ), 'href' => admin_url( 'admin.php?page=sidcraft-search-boost-suite' ) ) );
	}

	/** Result message of the last bar action, shown once on the next page. */
	public static function remember( $msg ) { set_transient( 'sidcraft_rb_bar_' . get_current_user_id(), $msg, 60 ); }

	private static function take() {
		$k = 'sidcraft_rb_bar_' . get_current_user_id(); $m = get_transient( $k );
		if ( $m ) { delete_transient( $k ); }
		return is_string( $m ) ? $m : '';
	}

	public static function notice_admin() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$m = self::take();
		if ( '' !== $m ) { echo '<div class="notice notice-success is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
	}

	public static function notice_front() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$m = self::take();
		if ( '' !== $m ) { echo '<div style="position:fixed;top:44px;right:16px;z-index:99999;max-width:360px;background:#1d2327;color:#fff;padding:10px 14px;border-radius:4px;font:14px/1.4 sans-serif" onclick="this.remove()">' . esc_html( $m ) . '</div>'; }
	}
}
