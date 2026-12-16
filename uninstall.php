<?php
/**
 * Removes plugin data on uninstall (only when the "delete all data" option was ticked).
 *
 * @package Sidcraft_RankBoost
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/** Clean up. Wrapped in a function so no global variables are created. */
function sidcraft_rankboost_uninstall() {
	global $wpdb;
	// Archived pages and posts would be hidden once the plugin is gone, so put them back as drafts.
	$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->posts} SET post_status = 'draft' WHERE post_status = %s", 'ucar_archive' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- returning our own archived items to a visible status.
	$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s", '_ucar_prev_status' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own post meta.
	delete_option( 'sidcraft_rankboost_unlinked' );
	delete_option( 'sidcraft_rankboost_unlinked_state' );
	$settings = get_option( 'sidcraft_rankboost_settings' );
	if ( is_array( $settings ) && ! empty( $settings['remove_data'] ) ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sidcraft_rankboost_redirects' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing our own tables.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sidcraft_rankboost_404' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing our own tables.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_sidcraft_rankboost_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing our own post meta.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $wpdb->esc_like( '_sidcraft_rankboost_' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing our own term meta.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key = %s OR meta_key = %s", $wpdb->esc_like( '_sidcraft_rankboost_' ) . '%', 'sidcraft_rankboost_social', 'botvanguard_countries' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- removing our own user meta.
		foreach ( array( 'sidcraft_rankboost_gsc', 'sidcraft_rankboost_changes', 'sidcraft_rankboost_aivis', 'sidcraft_rankboost_rank' ) as $t ) { $wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . $t ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing our own tables.
		foreach ( array( 'sidcraft_rankboost_tpl', 'sidcraft_rankboost_store', 'sidcraft_rankboost_imageopt', 'sidcraft_rankboost_biz', 'sidcraft_rankboost_bc', 'sidcraft_rankboost_files', 'sidcraft_rankboost_google', 'sidcraft_rankboost_auto', 'sidcraft_rankboost_rules', 'sidcraft_rankboost_gsc_db', 'sidcraft_rankboost_gsc_last', 'sidcraft_rankboost_gsc_err', 'sidcraft_rankboost_ga', 'sidcraft_rankboost_bing', 'sidcraft_rankboost_cwv_data', 'sidcraft_rankboost_cwv_err', 'sidcraft_rankboost_changes_db', 'sidcraft_rankboost_sm_written', 'sidcraft_rankboost_integrity_none', 'sidcraft_rankboost_llm', 'sidcraft_rankboost_llm_usage', 'sidcraft_rankboost_lg', 'sidcraft_rankboost_lg_rules', 'sidcraft_rankboost_vis', 'sidcraft_rankboost_vis_plan', 'sidcraft_rankboost_vis_db', 'sidcraft_rankboost_x', 'sidcraft_rankboost_loc', 'sidcraft_rankboost_loc_flushed', 'sidcraft_rankboost_gi', 'sidcraft_rankboost_gi_log', 'sidcraft_rankboost_gi_n', 'sidcraft_rankboost_rt', 'sidcraft_rankboost_rt_db', 'sidcraft_rankboost_lc_state', 'sidcraft_rankboost_roles', 'sidcraft_rankboost_tweaks', 'sidcraft_rankboost_sm', 'sidcraft_rankboost_sm_seen', 'sidcraft_rankboost_stpl', 'sidcraft_rankboost_pod', 'sidcraft_rankboost_wizard', 'sidcraft_rankboost_m404', 'sidcraft_rankboost_inspect_n' ) as $option_name ) { delete_option( $option_name ); }
		delete_transient( 'sidcraft_rankboost_gtoken' ); delete_transient( 'sidcraft_rankboost_llms' ); delete_transient( 'sidcraft_rankboost_ai_report' );
		foreach ( array( 'sidcraft_rankboost_ht_redirects', 'sidcraft_rankboost_file_copies', 'sidcraft_rankboost_storage', 'sidcraft_rankboost_speakable', 'sidcraft_rankboost_imgtext_undo', 'sidcraft_rankboost_winlose', 'sidcraft_rankboost_adv', 'sidcraft_rankboost_wl', 'sidcraft_rankboost_clients' ) as $option_name ) { delete_option( $option_name ); }
		wp_clear_scheduled_hook( 'sidcraft_rankboost_clients_cron' );
		foreach ( array( 'sidcraft_rankboost_gsc_sync', 'sidcraft_rankboost_digest', 'sidcraft_rankboost_cwv', 'sidcraft_rankboost_sitemap_send', 'sidcraft_rankboost_sitemap_write', 'sidcraft_rankboost_vis_daily', 'sidcraft_rankboost_vis_more', 'sidcraft_rankboost_rt_sync' ) as $hook ) { wp_clear_scheduled_hook( $hook ); }
		foreach ( array( 'sidcraft_rankboost_settings', 'sidcraft_rankboost_db_version', 'sidcraft_rankboost_indexnow_key', 'sidcraft_rankboost_indexnow_last', 'sidcraft_rankboost_sm_ver', 'sidcraft_rankboost_sitemap_sent', 'sidcraft_rankboost_last_run', 'sidcraft_rankboost_links_items', 'sidcraft_rankboost_links_state', 'sidcraft_rankboost_links_ignored' ) as $option_name ) {
			delete_option( $option_name );
		}
	}
	if ( is_array( $settings ) && ! empty( $settings['remove_data'] ) ) {
		$up = wp_get_upload_dir();
		if ( empty( $up['error'] ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
			foreach ( array( 'pages', 'min', 'social', 'private' ) as $sub ) {
				$dir = trailingslashit( $up['basedir'] ) . 'sidcraft-search-boost-suite/' . $sub;
				if ( $wp_filesystem && is_dir( $dir ) ) { $wp_filesystem->delete( $dir, true ); }
			}
		}
		foreach ( array( 'sidcraft_rankboost_speed', 'sidcraft_rankboost_slow', 'sidcraft_rankboost_min_bad' ) as $option_name ) { delete_option( $option_name ); }
	}
	$vs = get_option( 'sidcraft_vs_settings' );
	if ( is_array( $vs ) && ! empty( $vs['delete_on_uninstall'] ) ) {
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'sidcraft_vs_hits' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing this plugin's own table.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $wpdb->prefix . 'svs_hits' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQuery.SchemaChange -- removing our own table.
		foreach ( array( 'sidcraft_vs_settings', 'sidcraft_vs_db', 'sidcraft_vs_salt', 'sidcraft_vs_actions' ) as $option_name ) { delete_option( $option_name ); }
	}
	wp_clear_scheduled_hook( 'sidcraft_vs_purge' );
	wp_clear_scheduled_hook( 'sidcraft_rankboost_db_auto' );
	wp_clear_scheduled_hook( 'sidcraft_rankboost_cache_clear' );
	wp_clear_scheduled_hook( 'sidcraft_rankboost_preload', array( 0 ) );
	wp_clear_scheduled_hook( 'sidcraft_rankboost_daily_audit' );
	wp_clear_scheduled_hook( 'sidcraft_rankboost_audit_more' );
	wp_clear_scheduled_hook( 'sidcraft_rankboost_links_more' );
}

sidcraft_rankboost_uninstall();
