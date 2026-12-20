<?php
/**
 * Plugin Name:       Sidcraft Search Boost Suite
 * Description:       Hands-off SEO for WordPress pages and posts: automatic titles and descriptions, social cards, structured data, sitemap, redirects, image alt text, instant search-engine notification and a daily self-audit, speed tools and private visitor statistics. Works out of the box with no setup.
 * Version:           3.10.5
 * Requires at least: 6.2
 * Requires PHP:      7.4
 * Author:            Suhaib Siddiqi
 * Author URI:        https://profiles.wordpress.org/ssiddiqi4/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       sidcraft-search-boost-suite
 *
 * @package Sidcraft_RankBoost
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SIDCRAFT_RANKBOOST_VERSION', '3.10.5' );
define( 'SIDCRAFT_RANKBOOST_FILE', __FILE__ );
define( 'SIDCRAFT_RANKBOOST_DIR', plugin_dir_path( __FILE__ ) );

// Visitor Stats module (formerly the separate Sidcraft Visitor Stats plugin).
define( 'SIDCRAFT_VS_VERSION', SIDCRAFT_RANKBOOST_VERSION );
define( 'SIDCRAFT_VS_FILE', __FILE__ );
define( 'SIDCRAFT_VS_URL', plugin_dir_url( __FILE__ ) . 'includes/visitors/' );

require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-util.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-settings.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-meta.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-schema.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-schema-builder.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-templates.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-bulk.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-migrate.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-sidebar.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-files.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-google.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-gsc.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-cwv.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-insights.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-ai.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-llm.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-ai-library.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-contentai.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-linkgenius.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-visibility.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-ai-admin.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-roles.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-frontscore.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-wizard.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-help.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-tools.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-advanced.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-schema-more.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-clients.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-compete.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-inspect.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-podcast.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-integrations.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-schematpl.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-extras.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-primary.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-htmlsitemap.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-locations.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-gindex.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-ranktracker.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-autopilot.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-rest.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-breadcrumbs.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-multilang.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-sitemap.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-adminbar.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-redirects.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-redirects-plus.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-images.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-imageopt.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-imageopt-cdn.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-imageopt-resize.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-imagerename.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-hygiene.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-related.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-indexnow.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-audit.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-fixer.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-links.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-unlinked.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-suggest.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-phrases.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-store.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-editor.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-minify.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-speed.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-tweaks.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-scriptmanager.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-cache.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-dbclean.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-dbbackup.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-leftovers.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-perf.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-speed-admin.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-other-plugins.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-admin.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/visitors/class-settings.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/visitors/class-db.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/visitors/class-ua.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/visitors/class-tracker.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/visitors/class-admin.php';
require_once SIDCRAFT_RANKBOOST_DIR . 'includes/visitors/class-quality.php';

// Serve a saved copy of the page (when the page cache is on) before WordPress does any more work.
Sidcraft_RankBoost_Cache::maybe_serve();

register_activation_hook( __FILE__, array( 'Sidcraft_RankBoost_Redirects', 'install' ) );
register_activation_hook( __FILE__, array( 'Sidcraft_RankBoost_Audit', 'schedule' ) );
register_activation_hook( __FILE__, array( 'Sidcraft_VS_DB', 'install' ) );
register_deactivation_hook( __FILE__, array( 'Sidcraft_RankBoost_Audit', 'unschedule' ) );
register_deactivation_hook( __FILE__, function () { foreach ( array( 'sidcraft_rankboost_gsc_sync', 'sidcraft_rankboost_digest', 'sidcraft_rankboost_cwv', 'sidcraft_rankboost_vis_daily', 'sidcraft_rankboost_vis_more', 'sidcraft_rankboost_rt_sync' ) as $h ) { wp_clear_scheduled_hook( $h ); } wp_clear_scheduled_hook( 'sidcraft_rankboost_sitemap_send' ); wp_clear_scheduled_hook( 'sidcraft_rankboost_sitemap_write' ); Sidcraft_RankBoost_Sitemap::delete_files(); } );
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( 'sidcraft_vs_purge' ); } );
register_deactivation_hook( __FILE__, function () { wp_clear_scheduled_hook( Sidcraft_RankBoost_DbClean::HOOK ); wp_clear_scheduled_hook( Sidcraft_RankBoost_Cache::CLEAR_HOOK ); wp_clear_scheduled_hook( Sidcraft_RankBoost_Cache::HOOK, array( 0 ) ); Sidcraft_RankBoost_Cache::clear_all(); wp_clear_scheduled_hook( Sidcraft_RankBoost_Unlinked::EVENT ); } );

add_action(
	'plugins_loaded',
	function () {
		Sidcraft_RankBoost_Settings::init();
		Sidcraft_RankBoost_Redirects::init();
		Sidcraft_RankBoost_Tools::init();
		Sidcraft_RankBoost_Advanced::init();
		Sidcraft_RankBoost_SchemaMore::init();
		Sidcraft_RankBoost_Clients::init();
		Sidcraft_RankBoost_Images::init();
		Sidcraft_RankBoost_ImageOpt::init();
		Sidcraft_RankBoost_Hygiene::init();
		Sidcraft_RankBoost_Related::init();
		Sidcraft_RankBoost_Breadcrumbs::init();
		Sidcraft_RankBoost_Files::init();
		Sidcraft_RankBoost_Rest::init();
		Sidcraft_RankBoost_Gsc::init();
		Sidcraft_RankBoost_Autopilot::init();
		Sidcraft_RankBoost_Cwv::init();
		Sidcraft_RankBoost_IndexNow::init();
		Sidcraft_RankBoost_Audit::init();
		Sidcraft_RankBoost_Links::init();
		Sidcraft_RankBoost_Unlinked::init();
		Sidcraft_RankBoost_Speed::init();
		Sidcraft_RankBoost_Tweaks::init();
		Sidcraft_RankBoost_ScriptManager::init();
		Sidcraft_RankBoost_Cache::init();
		Sidcraft_RankBoost_Bar::init();
		Sidcraft_RankBoost_Minify::init();
		Sidcraft_RankBoost_DbClean::init();
		Sidcraft_RankBoost_Perf::init();
		Sidcraft_RankBoost_ContentAI::init();
		Sidcraft_RankBoost_LinkGenius::init();
		Sidcraft_RankBoost_Visibility::init();
		Sidcraft_RankBoost_Roles::init();
		Sidcraft_RankBoost_FrontScore::init();
		Sidcraft_RankBoost_Compete::init();
		Sidcraft_RankBoost_Inspect::init();
		Sidcraft_RankBoost_Podcast::init();
		Sidcraft_RankBoost_Integrations::init();
		Sidcraft_RankBoost_SchemaTpl::init();
		Sidcraft_RankBoost_Extras::init();
		Sidcraft_RankBoost_Primary::init();
		Sidcraft_RankBoost_HtmlSitemap::init();
		Sidcraft_RankBoost_Locations::init();
		Sidcraft_RankBoost_GIndex::init();
		Sidcraft_RankBoost_Store::init();
		Sidcraft_RankBoost_RankTracker::init();
		Sidcraft_VS_DB::maybe_upgrade();
		Sidcraft_VS_Tracker::init();
		if ( is_admin() ) {
			Sidcraft_RankBoost_Admin::init();
			Sidcraft_RankBoost_Bulk::init();
			Sidcraft_RankBoost_Insights::init();
			Sidcraft_RankBoost_AiAdmin::init();
			Sidcraft_RankBoost_Wizard::init();
			Sidcraft_RankBoost_Help::init();
			add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['moreseo'] = __( 'More SEO', 'sidcraft-search-boost-suite' ); $t['locations'] = __( 'Local SEO', 'sidcraft-search-boost-suite' ); $t['roles'] = __( 'Roles', 'sidcraft-search-boost-suite' ); $t['schematpl'] = __( 'Schema templates', 'sidcraft-search-boost-suite' ); $t['podcast'] = __( 'Podcast', 'sidcraft-search-boost-suite' ); $t['compete'] = __( 'Competitor check', 'sidcraft-search-boost-suite' ); $t['setup'] = __( 'Setup wizard', 'sidcraft-search-boost-suite' ); return $t; } );
			add_action( 'sidcraft_rankboost_render_tab_moreseo', array( 'Sidcraft_RankBoost_Extras', 'render_tab' ) );
			add_action( 'sidcraft_rankboost_render_tab_locations', array( 'Sidcraft_RankBoost_Locations', 'render_tab' ) );
			add_action( 'sidcraft_rankboost_render_tab_roles', array( 'Sidcraft_RankBoost_Roles', 'render_tab' ) );
			add_action( 'sidcraft_rankboost_render_tab_schematpl', array( 'Sidcraft_RankBoost_SchemaTpl', 'render_tab' ) );
			add_action( 'sidcraft_rankboost_render_tab_podcast', array( 'Sidcraft_RankBoost_Podcast', 'render_tab' ) );
			add_action( 'sidcraft_rankboost_render_tab_compete', array( 'Sidcraft_RankBoost_Compete', 'render_tab' ) );
			add_action( 'sidcraft_rankboost_render_tab_setup', array( 'Sidcraft_RankBoost_Wizard', 'render_tab' ) );
			add_action( 'admin_init', function () {
				register_setting( 'sidcraft_rankboost_x_group', Sidcraft_RankBoost_Extras::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Extras', 'sanitize' ), 'default' => Sidcraft_RankBoost_Extras::defaults() ) );
				register_setting( 'sidcraft_rankboost_loc_group', Sidcraft_RankBoost_Locations::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Locations', 'sanitize' ), 'default' => Sidcraft_RankBoost_Locations::defaults() ) );
				register_setting( 'sidcraft_rankboost_rm_group', Sidcraft_RankBoost_Redirects::M404, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Redirects', 'm404_sanitize' ), 'default' => Sidcraft_RankBoost_Redirects::m404_defaults() ) );
				register_setting( 'sidcraft_rankboost_pod_group', Sidcraft_RankBoost_Podcast::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Podcast', 'sanitize' ), 'default' => Sidcraft_RankBoost_Podcast::defaults() ) );
				register_setting( 'sidcraft_rankboost_gi_group', Sidcraft_RankBoost_GIndex::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_GIndex', 'sanitize' ), 'default' => Sidcraft_RankBoost_GIndex::defaults() ) );
			} );
			add_action( 'admin_enqueue_scripts', function ( $hook ) { $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; if ( false !== strpos( (string) $hook, 'sidcraft-search-boost-suite' ) && in_array( $tab, array( 'moreseo', 'insights' ), true ) ) { wp_enqueue_script( 'sidcraft-sbs-more', plugins_url( 'includes/assets/more.js', SIDCRAFT_RANKBOOST_FILE ), array(), SIDCRAFT_RANKBOOST_VERSION, true ); } } ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
			Sidcraft_RankBoost_Migrate::init();
			add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['appearance'] = __( 'Search appearance', 'sidcraft-search-boost-suite' ); return $t; } );
			add_action( 'sidcraft_rankboost_render_tab_appearance', array( 'Sidcraft_RankBoost_Templates', 'render_tab' ) );
			add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['schema'] = __( 'Schema', 'sidcraft-search-boost-suite' ); return $t; } );
			add_action( 'sidcraft_rankboost_render_tab_schema', array( 'Sidcraft_RankBoost_SchemaBuilder', 'render_tab' ) );
			add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['files'] = __( 'Robots, llms.txt & feeds', 'sidcraft-search-boost-suite' ); return $t; } );
			add_action( 'sidcraft_rankboost_render_tab_files', array( 'Sidcraft_RankBoost_Files', 'render_tab' ) );
			add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_files_group', Sidcraft_RankBoost_Files::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Files', 'sanitize' ), 'default' => Sidcraft_RankBoost_Files::defaults() ) ); } );
			add_action( 'sidcraft_rankboost_appearance_after', array( 'Sidcraft_RankBoost_Breadcrumbs', 'render_settings' ) );
			add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_bc_group', Sidcraft_RankBoost_Breadcrumbs::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Breadcrumbs', 'sanitize' ), 'default' => Sidcraft_RankBoost_Breadcrumbs::defaults() ) ); } );
			add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_biz_group', Sidcraft_RankBoost_SchemaBuilder::SITE, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_SchemaBuilder', 'sanitize_site' ), 'default' => Sidcraft_RankBoost_SchemaBuilder::site_defaults() ) ); } );
			Sidcraft_RankBoost_Speed_Admin::init();
			Sidcraft_VS_Admin::init();
			Sidcraft_VS_Quality::init();
			if ( ! Sidcraft_RankBoost_Util::other_seo_plugin() ) { Sidcraft_RankBoost_Editor::init(); }
		}
		// Output modules step aside when another SEO plugin is already doing the same job.
		if ( ! Sidcraft_RankBoost_Util::other_seo_plugin() ) {
			Sidcraft_RankBoost_Meta::init();
			Sidcraft_RankBoost_Templates::init();
			Sidcraft_RankBoost_Multilang::init();
			Sidcraft_RankBoost_Sidebar::init();
			Sidcraft_RankBoost_Schema::init();
			Sidcraft_RankBoost_SchemaBuilder::init();
			Sidcraft_RankBoost_Sitemap::init();
		}
	},
	20
);

if ( defined( 'WP_CLI' ) && WP_CLI ) {
	require_once SIDCRAFT_RANKBOOST_DIR . 'includes/class-cli.php';
	WP_CLI::add_command( 'sidcraft-seo', 'Sidcraft_RankBoost_Cli' );
}
