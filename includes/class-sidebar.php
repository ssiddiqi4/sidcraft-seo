<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** The block editor sidebar (live preview, scores, readability, fixes, schema) and the REST routes it talks to. */
class Sidcraft_RankBoost_Sidebar {

	public static function init() {
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'assets' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'hide_old_box' ), 99 );
		add_action( 'rest_api_init', array( __CLASS__, 'routes' ) );
	}

	/** The box with the same fields is replaced by the sidebar in the block editor; the classic editor keeps it. */
	public static function hide_old_box() {
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $s && method_exists( $s, 'is_block_editor' ) && $s->is_block_editor() ) {
			foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { remove_meta_box( 'sidcraft-search-boost-suite-box', $pt, 'normal' ); remove_meta_box( 'sidcraft_rankboost_box', $pt, 'side' ); } // both would save the old values over what the sidebar changed.
		}
	}

	public static function assets() {
		if ( ! current_user_can( 'sidcraft_rankboost_edit_seo' ) ) { return; }
		$s = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $s || ! in_array( (string) $s->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { return; }
		wp_enqueue_script( 'sidcraft-sbs-sidebar', plugins_url( 'includes/assets/sidebar.js', SIDCRAFT_RANKBOOST_FILE ), array( 'wp-plugins', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch', 'wp-editor', 'wp-edit-post' ), SIDCRAFT_RANKBOOST_VERSION, true );
		$types = array(); foreach ( Sidcraft_RankBoost_SchemaBuilder::types() as $k => $t ) { $types[ $k ] = array( 'label' => $t['label'], 'fields' => (object) $t['fields'] ); }
		wp_add_inline_script( 'sidcraft-sbs-sidebar', 'window.sidcraftSbs=' . wp_json_encode( array(
			'home' => home_url( '/' ), 'siteName' => Sidcraft_RankBoost_Meta::site_name(), 'sep' => trim( (string) Sidcraft_RankBoost_Settings::get( 'title_sep' ) ) ?: '|', 'favicon' => get_site_icon_url( 32 ),
			'isEnglish' => 0 === strpos( determine_locale(), 'en' ), 'lockOn' => (bool) Sidcraft_RankBoost_Extras::get( 'lock_on' ), 'aiReady' => Sidcraft_RankBoost_Llm::ready(), 'aiSetup' => admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=aisetup' ), 'lgUrl' => admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=linkgenius' ), 'schemaTypes' => $types,
		) ) . ';', 'before' );
		wp_set_script_translations( 'sidcraft-sbs-sidebar', 'sidcraft-search-boost-suite' );
	}

	public static function routes() {
		register_rest_route( 'sidcraft-rankboost/v1', '/post/(?P<id>\d+)/audit', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'audit' ), 'permission_callback' => function ( $r ) { return current_user_can( 'edit_post', (int) $r['id'] ) && current_user_can( 'sidcraft_rankboost_edit_seo' ); } ) );
		register_rest_route( 'sidcraft-rankboost/v1', '/post/(?P<id>\d+)/insights', array( 'methods' => 'GET', 'callback' => array( __CLASS__, 'insights' ), 'permission_callback' => function ( $r ) { return current_user_can( 'edit_post', (int) $r['id'] ) && current_user_can( 'sidcraft_rankboost_edit_seo' ); } ) );
	}

	public static function audit( $req ) {
		$post = get_post( (int) $req['id'] ); if ( ! $post ) { return new WP_Error( 'nf', 'Not found', array( 'status' => 404 ) ); }
		$r = Sidcraft_RankBoost_Audit::analyze( $post ); $sug = array();
		foreach ( $r['issues'] as $i ) { if ( in_array( $i['id'], Sidcraft_RankBoost_Suggest::supported(), true ) ) { $sug[ $i['id'] ] = Sidcraft_RankBoost_Suggest::for_issue( $post, $i['id'] ); } }
		$img = Sidcraft_RankBoost_Util::post_image( $post );
		return array(
			'score' => (int) $r['score'], 'issues' => $r['issues'], 'suggestions' => $sug,
			'auto' => array( 'title' => Sidcraft_RankBoost_Meta::auto_title( $post ), 'desc' => Sidcraft_RankBoost_Meta::auto_description( $post ), 'focus' => Sidcraft_RankBoost_Meta::focus_for_post( $post->ID ), 'image' => ! empty( $img['url'] ) ? $img['url'] : '' ),
			'ai' => class_exists( 'Sidcraft_RankBoost_Ai' ) ? Sidcraft_RankBoost_Ai::checks( $post ) : array(),
		);
	}

	public static function insights( $req ) {
		$post = get_post( (int) $req['id'] ); if ( ! $post ) { return new WP_Error( 'nf', 'Not found', array( 'status' => 404 ) ); }
		if ( class_exists( 'Sidcraft_RankBoost_Gsc' ) ) { return Sidcraft_RankBoost_Gsc::for_post( $post ); }
		return array( 'connected' => false );
	}
}
