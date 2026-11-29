<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Tells Bing, Yandex and other IndexNow search engines about new and changed pages the moment you publish. */
class Sidcraft_RankBoost_IndexNow {

	private static $queue = array();

	public static function init() {
		if ( ! Sidcraft_RankBoost_Settings::on( 'indexnow' ) ) { return; }
		add_action( 'template_redirect', array( __CLASS__, 'serve_key' ), 0 );
		add_action( 'transition_post_status', array( __CLASS__, 'queue' ), 10, 3 );
		add_action( 'created_term', array( __CLASS__, 'queue_term' ), 10, 3 );
		add_action( 'edited_term', array( __CLASS__, 'queue_term' ), 10, 3 );
		add_action( 'shutdown', array( __CLASS__, 'send' ) );
	}

	public static function key() {
		$key = get_option( 'sidcraft_rankboost_indexnow_key' );
		if ( ! is_string( $key ) || ! preg_match( '/^[a-f0-9]{32}$/', $key ) ) {
			$key = bin2hex( random_bytes( 16 ) );
			update_option( 'sidcraft_rankboost_indexnow_key', $key, false );
		}
		return $key;
	}

	public static function key_url() { return home_url( '/' . self::key() . '.txt' ); }

	public static function serve_key() {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		if ( $path && substr( (string) $path, -37 ) === '/' . self::key() . '.txt' ) {
			status_header( 200 );
			header( 'Content-Type: text/plain; charset=utf-8' );
			echo esc_html( self::key() );
			exit;
		}
	}

	/** Public, live sites only: never ping from localhost, staging or a "discourage search engines" site. */
	public static function allowed() {
		if ( ! get_option( 'blog_public' ) || wp_get_environment_type() !== 'production' ) { return false; }
		$host = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		if ( '' === $host || 'localhost' === $host || filter_var( $host, FILTER_VALIDATE_IP ) || preg_match( '/\.(local|test|localhost|invalid|example)$/', $host ) ) { return false; }
		return (bool) apply_filters( 'sidcraft_rankboost_indexnow_allowed', true );
	}

	public static function queue( $new, $old, $post ) {
		if ( ! in_array( $post->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { return; }
		if ( 'publish' !== $new && 'publish' !== $old ) { return; }
		if ( wp_is_post_revision( $post ) ) { return; }
		$url = get_permalink( $post );
		if ( $url ) { self::$queue[ $url ] = true; }
	}

	/** A new or changed category/tag page is in the sitemap too, so tell the search engines about it. */
	public static function queue_term( $term_id, $tt_id, $taxonomy ) {
		if ( ! in_array( $taxonomy, Sidcraft_RankBoost_Sitemap::tax_names(), true ) ) { return; }
		$url = get_term_link( (int) $term_id, $taxonomy );
		if ( is_string( $url ) ) { self::$queue[ $url ] = true; }
	}

	/** Weekly (and once shortly after the sitemap is first created): send every sitemap address. */
	public static function cron_send() {
		if ( ! Sidcraft_RankBoost_Settings::on( 'indexnow' ) || ! Sidcraft_RankBoost_Settings::on( 'sitemap_autosend' ) || ! Sidcraft_RankBoost_Sitemap::own() ) { return; }
		Sidcraft_RankBoost_Sitemap::write_files();
		self::submit_all();
	}

	public static function send() {
		if ( ! self::$queue || ! self::allowed() ) { return; }
		$urls = array_slice( array_keys( self::$queue ), 0, 100 );
		$body = array( 'host' => wp_parse_url( home_url(), PHP_URL_HOST ), 'key' => self::key(), 'keyLocation' => self::key_url(), 'urlList' => $urls );
		wp_remote_post( 'https://api.indexnow.org/indexnow', array(
			'timeout' => 5, 'blocking' => false,
			'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'body'    => wp_json_encode( $body ),
		) );
		update_option( 'sidcraft_rankboost_indexnow_last', array( 'time' => time(), 'count' => count( $urls ) ), false );
		self::$queue = array();
	}

	/** Sends every sitemap address to IndexNow in batches. Returns array( count, code ) or WP_Error. */
	public static function submit_all() {
		if ( ! self::allowed() ) { return new WP_Error( 'paused', __( 'IndexNow is paused here because this looks like a local, staging or private site.', 'sidcraft-search-boost-suite' ) ); }
		$urls = Sidcraft_RankBoost_Sitemap::all_urls( 50000 );
		if ( ! $urls ) { return new WP_Error( 'empty', __( 'There are no addresses to send yet.', 'sidcraft-search-boost-suite' ) ); }
		$code = 0;
		foreach ( array_chunk( $urls, 10000 ) as $chunk ) {
			$res = wp_remote_post( 'https://api.indexnow.org/indexnow', array(
				'timeout' => 20,
				'headers' => array( 'Content-Type' => 'application/json; charset=utf-8' ),
				'body'    => wp_json_encode( array( 'host' => wp_parse_url( home_url(), PHP_URL_HOST ), 'key' => self::key(), 'keyLocation' => self::key_url(), 'urlList' => $chunk ) ),
			) );
			if ( is_wp_error( $res ) ) { return $res; }
			$code = (int) wp_remote_retrieve_response_code( $res );
			if ( $code < 200 || $code > 299 ) {
				/* translators: %d: HTTP status code */
				return new WP_Error( 'http', sprintf( __( 'The search engines answered with code %d. Check that the key file opens in your browser, then try again.', 'sidcraft-search-boost-suite' ), $code ) );
			}
		}
		update_option( 'sidcraft_rankboost_sitemap_sent', array( 'time' => time(), 'count' => count( $urls ), 'code' => $code ), false );
		update_option( 'sidcraft_rankboost_indexnow_last', array( 'time' => time(), 'count' => count( $urls ) ), false );
		return array( 'count' => count( $urls ), 'code' => $code );
	}
}
