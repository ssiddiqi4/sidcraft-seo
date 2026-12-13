<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** REST API (namespace sidcraft-rankboost/v1) for agencies, headless sites and other tools. The editor sidebar uses /post/{id}/audit and /insights (see Sidebar). */
class Sidcraft_RankBoost_Rest {
	const NS = 'sidcraft-rankboost/v1';

	public static function init() { add_action( 'rest_api_init', array( __CLASS__, 'routes' ) ); }

	private static function can_post() { return function ( $r ) { return current_user_can( 'edit_post', (int) $r['id'] ) && current_user_can( 'sidcraft_rankboost_edit_seo' ); }; }
	private static function admin() { return function () { return current_user_can( 'manage_options' ); }; }

	public static function routes() {
		$id = array( 'id' => array( 'validate_callback' => function ( $v ) { return is_numeric( $v ); } ) );
		register_rest_route( self::NS, '/post/(?P<id>\d+)/seo', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'get_seo' ), 'permission_callback' => self::can_post(), 'args' => $id ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'set_seo' ), 'permission_callback' => self::can_post(), 'args' => $id ),
		) );
		register_rest_route( self::NS, '/audit/summary', array( 'methods' => 'GET', 'callback' => function () { return Sidcraft_RankBoost_Audit::summary( true ); }, 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/audit/run', array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'audit_run' ), 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/redirects', array(
			array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'redirects_list' ), 'permission_callback' => self::admin() ),
			array( 'methods' => 'POST', 'callback' => array( __CLASS__, 'redirects_add' ), 'permission_callback' => self::admin() ),
		) );
		register_rest_route( self::NS, '/redirects/(?P<id>\d+)', array( 'methods' => 'DELETE', 'callback' => function ( $r ) { Sidcraft_RankBoost_Redirects::delete( (int) $r['id'] ); return array( 'deleted' => true ); }, 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/redirects/import', array( 'methods' => 'POST', 'callback' => function ( $r ) { list( $a, $s ) = Sidcraft_RankBoost_Redirects::import_csv( (string) $r->get_param( 'csv' ) ); return array( 'added' => $a, 'skipped' => $s ); }, 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/redirects/export', array( 'methods' => 'GET', 'callback' => function () { return array( 'csv' => Sidcraft_RankBoost_Redirects::export_csv() ); }, 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/sitemap/generate', array( 'methods' => 'POST', 'callback' => function () { return array( 'message' => Sidcraft_RankBoost_Sitemap::generate_now(), 'url' => Sidcraft_RankBoost_Sitemap::index_url() ); }, 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/insights/summary', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'insights_summary' ), 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/ai/report', array( 'methods' => 'GET', 'callback' => function () { return Sidcraft_RankBoost_Ai::report(); }, 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/migrate', array( 'methods' => 'POST', 'callback' => function ( $r ) { $x = Sidcraft_RankBoost_Migrate::step( sanitize_key( (string) $r['src'] ), sanitize_key( (string) $r['stage'] ), (int) $r['cursor'], ! empty( $r['overwrite'] ), ! empty( $r['dry'] ) ); return is_wp_error( $x ) ? $x : $x; }, 'permission_callback' => self::admin() ) );
		register_rest_route( self::NS, '/migrate/detect', array( 'methods' => 'GET', 'callback' => function () { return Sidcraft_RankBoost_Migrate::detect(); }, 'permission_callback' => self::admin() ) );
	}

	public static function get_seo( $req ) {
		$post = get_post( (int) $req['id'] ); if ( ! $post ) { return new WP_Error( 'nf', 'Not found', array( 'status' => 404 ) ); }
		$f = array(); foreach ( array( 'title', 'desc', 'focus', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_desc', 'og_image' ) as $k ) { $f[ $k ] = Sidcraft_RankBoost_Meta::override( $post->ID, $k ); }
		return array( 'id' => $post->ID, 'fields' => $f, 'effective' => array( 'title' => Sidcraft_RankBoost_Meta::title_for_post( $post ), 'desc' => Sidcraft_RankBoost_Meta::description_for_post( $post ), 'focus' => Sidcraft_RankBoost_Meta::focus_for_post( $post->ID ), 'canonical' => Sidcraft_RankBoost_Meta::canonical_for_post( $post ) ), 'schema' => Sidcraft_RankBoost_SchemaBuilder::get_config( $post->ID ), 'score' => (int) get_post_meta( $post->ID, '_sidcraft_rankboost_score', true ) );
	}

	public static function set_seo( $req ) {
		$id = (int) $req['id']; $n = 0;
		foreach ( array( 'title' => 'text', 'desc' => 'text', 'focus' => 'text', 'canonical' => 'url', 'og_title' => 'text', 'og_desc' => 'text', 'og_image' => 'url', 'noindex' => 'flag', 'nofollow' => 'flag' ) as $k => $t ) {
			if ( null === $req->get_param( $k ) ) { continue; } $raw = $req->get_param( $k );
			$v = 'flag' === $t ? ( $raw ? '1' : '' ) : ( 'url' === $t ? esc_url_raw( trim( (string) $raw ) ) : trim( sanitize_text_field( (string) $raw ) ) );
			if ( '' === $v ) { delete_post_meta( $id, '_sidcraft_rankboost_' . $k ); } else { update_post_meta( $id, '_sidcraft_rankboost_' . $k, $v ); } $n++;
		}
		if ( null !== $req->get_param( 'schema' ) ) { $j = Sidcraft_RankBoost_SchemaBuilder::clean_config( $req->get_param( 'schema' ) ); if ( '' === $j ) { delete_post_meta( $id, Sidcraft_RankBoost_SchemaBuilder::META ); } else { update_post_meta( $id, Sidcraft_RankBoost_SchemaBuilder::META, wp_slash( $j ) ); } $n++; }
		Sidcraft_RankBoost_Audit::store( $id ); do_action( 'sidcraft_rankboost_manual_saved', $id );
		return self::get_seo( $req );
	}

	public static function audit_run() { $more = Sidcraft_RankBoost_Audit::batch( 40, 15 ); return array( 'left' => (int) Sidcraft_RankBoost_Audit::pending(), 'total' => (int) Sidcraft_RankBoost_Audit::total(), 'done' => ! $more ); }

	public static function redirects_list() {
		global $wpdb; return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT id, source, target, code, kind, hits FROM %i ORDER BY id DESC LIMIT 500', Sidcraft_RankBoost_Redirects::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
	}

	public static function redirects_add( $r ) {
		$ok = Sidcraft_RankBoost_Redirects::add( sanitize_text_field( (string) $r['source'] ), esc_url_raw( (string) $r['target'] ), 0, (int) ( $r['code'] ?: 301 ), sanitize_key( (string) ( $r['kind'] ?: 'exact' ) ) );
		return $ok ? array( 'saved' => true ) : new WP_Error( 'bad', 'Check the addresses: a pattern must be valid and not match everything.', array( 'status' => 400 ) );
	}

	public static function insights_summary() {
		if ( ! Sidcraft_RankBoost_Google::connected() ) { return array( 'connected' => false ); }
		return array( 'connected' => true, 'last' => Sidcraft_RankBoost_Gsc::last(), 'totals' => Sidcraft_RankBoost_Gsc::totals( 0 ), 'previous' => Sidcraft_RankBoost_Gsc::totals( 1 ), 'striking' => Sidcraft_RankBoost_Gsc::striking( 25 ), 'low_ctr' => Sidcraft_RankBoost_Gsc::low_ctr( 20 ) );
	}
}
