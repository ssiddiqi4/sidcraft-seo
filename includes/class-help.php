<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** The Help tab: shows the bundled User Guide (docs/index.html) inside the dashboard. */
class Sidcraft_RankBoost_Help {

	/** Admin tab => guide page that explains it. */
	public static function map() {
		return array(
			'overview' => 'dashboard', 'pages' => 'dashboard', 'suggest' => 'suggestions', 'appearance' => 'appearance', 'bulk' => 'bulk-editor', 'schema' => 'schema',
			'schematpl' => 'schema-templates', 'podcast' => 'podcast', 'moreseo' => 'more-seo', 'locations' => 'locations', 'insights' => 'insights', 'compete' => 'competitor-check',
			'contentai' => 'content-ai', 'linkgenius' => 'link-genius', 'aivis' => 'ai-visibility', 'aisetup' => 'ai-setup', 'links' => 'broken-links', 'unlinked' => 'unlinked-content',
			'urls' => 'broken-urls', 'redirects' => 'redirects', 'files' => 'files', 'autopilot' => 'autopilot', 'migrate' => 'migrate', 'speed' => 'speed', 'settings' => 'settings',
			'roles' => 'roles', 'setup' => 'setup-wizard', 'imgtext' => 'image-text', 'imageopt' => 'speed', 'trends' => 'google-trends', 'advanced' => 'more-tools', 'clients' => 'clients-reports',
		);
	}

	public static function init() {
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['help'] = __( 'Help', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_help', array( __CLASS__, 'render_tab' ) );
	}

	/** Address of a guide page, or '' when it does not exist. Only plain page names are accepted. */
	private static function url( $doc ) {
		$doc = preg_match( '/^[a-z0-9-]{1,40}$/', (string) $doc ) ? (string) $doc : 'index';
		if ( ! is_readable( SIDCRAFT_RANKBOOST_DIR . 'docs/' . $doc . '.html' ) ) { $doc = 'index'; }
		return is_readable( SIDCRAFT_RANKBOOST_DIR . 'docs/' . $doc . '.html' ) ? plugins_url( 'docs/' . $doc . '.html', SIDCRAFT_RANKBOOST_FILE ) : '';
	}

	/** A small link under the tabs that opens the guide page for the current screen. */
	public static function context_link( $tab ) {
		$map = self::map();
		if ( ! isset( $map[ $tab ] ) ) { return; }
		printf( '<p style="margin:8px 0 0;text-align:right"><a href="%s">%s</a></p>', esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=help&doc=' . $map[ $tab ] ) ), esc_html__( 'Help for this screen', 'sidcraft-search-boost-suite' ) );
	}

	public static function render_tab() {
		$doc = isset( $_GET['doc'] ) ? sanitize_key( wp_unslash( $_GET['doc'] ) ) : 'index'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; the value is checked against a pattern and an existing file.
		$url = self::url( $doc );
		if ( '' === $url ) { echo '<p>' . esc_html__( 'The User Guide files are missing from this installation. Reinstall the plugin to restore them.', 'sidcraft-search-boost-suite' ) . '</p>'; return; }
		echo '<p style="margin:10px 0">' . esc_html__( 'Browse or search the User Guide below.', 'sidcraft-search-boost-suite' ) . ' <a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open it in its own tab', 'sidcraft-search-boost-suite' ) . '</a></p>';
		printf( '<iframe src="%s" title="%s" style="width:100%%;height:calc(100vh - 230px);min-height:620px;border:1px solid #c3c4c7;background:#fff;border-radius:4px"></iframe>', esc_url( $url ), esc_attr__( 'Search Boost Suite User Guide', 'sidcraft-search-boost-suite' ) );
	}
}
