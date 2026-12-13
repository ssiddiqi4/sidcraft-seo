<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Role manager: choose which user roles may use which parts of Search Boost Suite.
 *
 * How it works without touching each permission check: a role gets a plugin capability for an area (reports, content, redirects, search
 * settings, or editing SEO fields in the editor). When a person who holds that capability opens a screen, runs a button or saves a form that
 * belongs to that area, the plugin's own "can this person manage options" question is answered yes for that one request, and only when the
 * question is asked by this plugin's code or by WordPress's own settings, ajax and form handlers. Everything else (other admin screens, other
 * plugins, areas the role was not given, and the "admin" area: AI keys, Google keys, speed and database tools, migration, roles) stays
 * administrators only. Administrators always have everything.
 */
class Sidcraft_RankBoost_Roles {
	const OPTION = 'sidcraft_rankboost_roles';
	const NONCE  = 'sidcraft_rankboost_roles';

	/** The area keys. No translated text here: this is called whenever WordPress asks about a capability, which can be before translations may load. */
	public static function area_keys() { return array( 'reports', 'content', 'redirects', 'search', 'edit_seo' ); }

	/** Assignable areas: key => array( label, what it covers ). Translated text, so only call it when a screen is drawn. */
	public static function areas() {
		return array(
			'reports'   => array( __( 'Reports', 'sidcraft-search-boost-suite' ), __( 'Overview, pages and posts, Insights, AI Visibility, rank tracker', 'sidcraft-search-boost-suite' ) ),
			'content'   => array( __( 'Content tools', 'sidcraft-search-boost-suite' ), __( 'Bulk editor, Content AI, Link Genius, broken links, unlinked content', 'sidcraft-search-boost-suite' ) ),
			'redirects' => array( __( 'Redirects and 404s', 'sidcraft-search-boost-suite' ), __( 'Redirects, broken URLs, the 404 monitor', 'sidcraft-search-boost-suite' ) ),
			'search'    => array( __( 'Search settings', 'sidcraft-search-boost-suite' ), __( 'Search appearance, schema and schema templates, More SEO, Local SEO, robots and llms.txt', 'sidcraft-search-boost-suite' ) ),
			'edit_seo'  => array( __( 'Edit SEO fields', 'sidcraft-search-boost-suite' ), __( 'The SEO panel and box in the page editor', 'sidcraft-search-boost-suite' ) ),
		);
	}

	/** Tab => area. Tabs not listed here are administrators only. */
	public static function tab_areas() {
		return array( 'overview' => 'reports', 'pages' => 'reports', 'insights' => 'reports', 'aivis' => 'reports', 'suggest' => 'reports', 'edit' => 'reports',
			'bulk' => 'content', 'contentai' => 'content', 'linkgenius' => 'content', 'links' => 'content', 'unlinked' => 'content',
			'redirects' => 'redirects', 'urls' => 'redirects',
			'appearance' => 'search', 'schema' => 'search', 'schematpl' => 'search', 'moreseo' => 'search', 'locations' => 'search', 'files' => 'search', 'podcast' => 'search', 'compete' => 'reports', 'imgtext' => 'content', 'trends' => 'reports', 'advanced' => 'search' );
	}

	/** Buttons and ajax calls: request action (and "do" for the shared form handler) => area. Anything not listed gets no elevation. */
	public static function action_areas() {
		return array(
			'sidcraft_rankboost_bulk' => 'content', 'sidcraft_rankboost_cai' => 'content', 'sidcraft_rankboost_lg' => 'content', 'sidcraft_rankboost_audit' => 'reports', 'sidcraft_rankboost_fix' => 'content',
			'sidcraft_rankboost_vis' => 'reports', 'sidcraft_rankboost_rt' => 'reports', 'sidcraft_rankboost_gi' => 'reports', 'sidcraft_rankboost_lc' => 'search', 'sidcraft_rankboost_inspect' => 'reports', 'sidcraft_rankboost_compete' => 'reports',
			'sidcraft_rankboost_rm' => 'redirects', 'sidcraft_rankboost_stpl' => 'search',
		);
	}
	public static function do_areas() {
		$m = array();
		foreach ( array( 'add_redirect', 'del_redirect', 'csv_export', 'csv_import', 'url_redirect', 'url_dismiss', 'urls_dismiss_all', 'urls_fix_all', 'urls_gone', 'urls_gone_remove', 'redirect_meta', 'urls_bulk', 'urls_csv' ) as $d ) { $m[ $d ] = 'redirects'; }
		foreach ( array( 'links_scan', 'links_segment', 'links_fix_all', 'link_replace_all', 'link_unlink_all', 'link_replace', 'link_redirect', 'link_unlink', 'link_ignore', 'unl_scan', 'unl_archive', 'fix', 'fix_all', 'fix_post', 'alt', 'sugg_apply' ) as $d ) { $m[ $d ] = 'content'; }
		foreach ( array( 'audit', 'sitemap_now', 'sitemap_rebuild', 'sitemap_submit' ) as $d ) { $m[ $d ] = 'reports'; }
		return $m;
	}
	public static function option_areas() {
		return array( 'sidcraft_rankboost_tpl_group' => 'search', 'sidcraft_rankboost_biz_group' => 'search', 'sidcraft_rankboost_files_group' => 'search', 'sidcraft_rankboost_x_group' => 'search', 'sidcraft_rankboost_loc_group' => 'search', 'sidcraft_rankboost_bc_group' => 'search', 'sidcraft_rankboost_pod_group' => 'search',
			'sidcraft_rankboost_vis_group' => 'reports', 'sidcraft_rankboost_gi_group' => 'reports', 'sidcraft_rankboost_rm_group' => 'redirects' );
	}

	/** The saved matrix: role => list of areas. Roles that can edit posts may edit SEO fields until you change it. */
	public static function matrix() {
		$m = get_option( self::OPTION, null ); if ( is_array( $m ) ) { return $m; }
		$d = array(); foreach ( wp_roles()->roles as $slug => $r ) { if ( ! empty( $r['capabilities']['edit_posts'] ) ) { $d[ $slug ] = array( 'edit_seo' ); } }
		return $d;
	}
	public static function sanitize( $in ) {
		$out = array(); $ok = self::area_keys();
		foreach ( wp_roles()->roles as $slug => $r ) {
			if ( 'administrator' === $slug ) { continue; }
			$out[ $slug ] = array_values( array_intersect( $ok, array_map( 'sanitize_key', (array) ( $in[ $slug ] ?? array() ) ) ) );
		}
		return $out;
	}

	public static function init() {
		add_filter( 'user_has_cap', array( __CLASS__, 'grant' ), 5, 4 );
		add_filter( 'user_has_cap', array( __CLASS__, 'elevate' ), 20, 4 );
		add_filter( 'map_meta_cap', array( __CLASS__, 'meta_cap' ), 10, 4 );
		add_action( 'admin_post_sidcraft_rankboost_roles', array( __CLASS__, 'save' ) );
	}

	/** Plugin capabilities from the matrix. People who can manage options (administrators) hold all of them. */
	public static function grant( $allcaps, $caps, $args, $user ) {
		if ( ! empty( $allcaps['manage_options'] ) ) { foreach ( self::area_keys() as $a ) { $allcaps[ 'sidcraft_rankboost_' . $a ] = true; } $allcaps['sidcraft_rankboost_access'] = true; return $allcaps; }
		$m = self::matrix(); $any = false;
		foreach ( (array) ( $user->roles ?? array() ) as $role ) { foreach ( (array) ( $m[ $role ] ?? array() ) as $a ) { $allcaps[ 'sidcraft_rankboost_' . $a ] = true; if ( 'edit_seo' !== $a ) { $any = true; } } }
		if ( $any ) { $allcaps['sidcraft_rankboost_access'] = true; }
		return $allcaps;
	}

	/** Which area is the current request for? '' when it is not one of ours (or is administrators only). */
	public static function request_area() {
		static $area = null; if ( null !== $area ) { return $area; }
		$area = '';
		$g = function ( $k ) { return isset( $_REQUEST[ $k ] ) && is_string( $_REQUEST[ $k ] ) ? sanitize_key( wp_unslash( $_REQUEST[ $k ] ) ) : ''; }; // phpcs:ignore WordPress.Security.NonceVerification -- only used to decide which area a request belongs to; each handler still checks its own nonce.
		$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- compared with fixed names only.
		if ( 'admin.php' === $script && 'sidcraft-search-boost-suite' === $g( 'page' ) ) { $t = $g( 'tab' ) ?: 'overview'; $area = self::tab_areas()[ $t ] ?? ''; }
		elseif ( 'options.php' === $script ) { $area = self::option_areas()[ $g( 'option_page' ) ] ?? ''; }
		elseif ( 'admin-ajax.php' === $script ) { $area = self::action_areas()[ $g( 'action' ) ] ?? ''; }
		elseif ( 'admin-post.php' === $script ) {
			$act = $g( 'action' );
			if ( 'sidcraft_rankboost_action' === $act ) { $area = self::do_areas()[ $g( 'do' ) ] ?? ''; }
			elseif ( 'sidcraft_rankboost_rm' === $act || 'sidcraft_rankboost_stpl' === $act ) { $area = self::action_areas()[ $act ]; }
		}
		return $area;
	}

	/** True when the code asking is ours or one of WordPress's own handlers for settings, forms and ajax (not menus or other plugins). */
	private static function asked_by_us() {
		$dir = wp_normalize_path( SIDCRAFT_RANKBOOST_DIR ); $core = wp_normalize_path( ABSPATH . WPINC );
		foreach ( debug_backtrace( DEBUG_BACKTRACE_IGNORE_ARGS, 25 ) as $f ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_debug_backtrace -- decides who is asking; nothing is logged.
			if ( empty( $f['file'] ) ) { continue; }
			$file = wp_normalize_path( $f['file'] );
			if ( 0 === strpos( $file, $core ) || __FILE__ === $f['file'] ) { continue; }
			if ( 0 === strpos( $file, $dir ) ) { return true; }
			return in_array( basename( $file ), array( 'options.php', 'admin-post.php', 'admin-ajax.php' ), true );
		}
		return false;
	}

	public static function elevate( $allcaps, $caps, $args, $user ) {
		if ( ! in_array( 'manage_options', (array) $caps, true ) || ! empty( $allcaps['manage_options'] ) || ! is_admin() ) { return $allcaps; }
		if ( ! $user || ! $user->exists() || get_current_user_id() !== (int) $user->ID ) { return $allcaps; }
		$area = self::request_area(); if ( '' === $area || empty( $allcaps[ 'sidcraft_rankboost_' . $area ] ) ) { return $allcaps; }
		if ( self::asked_by_us() ) { $allcaps['manage_options'] = true; }
		return $allcaps;
	}

	/** Without the "edit SEO fields" capability, the plugin's post fields cannot be changed from the editor or the custom-fields box. */
	public static function meta_cap( $caps, $cap, $user_id, $args ) {
		if ( in_array( $cap, array( 'edit_post_meta', 'add_post_meta', 'delete_post_meta' ), true ) && isset( $args[1] ) && is_string( $args[1] ) && 0 === strpos( $args[1], '_sidcraft_rankboost_' ) && ! user_can( $user_id, 'sidcraft_rankboost_edit_seo' ) ) { return array( 'do_not_allow' ); }
		return $caps;
	}

	public static function can_tab( $tab ) {
		if ( 'help' === $tab ) { return current_user_can( 'sidcraft_rankboost_access' ); }
		if ( current_user_can( 'manage_options' ) && ! self::elevated_only() ) { return true; }
		$a = self::tab_areas()[ $tab ] ?? ''; return '' !== $a && current_user_can( 'sidcraft_rankboost_' . $a );
	}
	/** True when the person is not a real administrator (so only role areas count, not the elevated manage_options). */
	private static function elevated_only() { $u = wp_get_current_user(); return $u && $u->exists() && ! $u->has_cap( 'delete_users' ) && ! is_super_admin( $u->ID ) && ! in_array( 'administrator', (array) $u->roles, true ); }
	public static function is_admin_user() { $u = wp_get_current_user(); return $u && $u->exists() && ( in_array( 'administrator', (array) $u->roles, true ) || is_super_admin( $u->ID ) || $u->has_cap( 'delete_users' ) ); }
	public static function filter_tabs( array $tabs ) { if ( self::is_admin_user() ) { return $tabs; } foreach ( $tabs as $k => $l ) { if ( ! self::can_tab( $k ) ) { unset( $tabs[ $k ] ); } } return $tabs; }

	public static function save() {
		if ( ! self::is_admin_user() || ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE );
		$in = isset( $_POST['sbs_roles'] ) && is_array( $_POST['sbs_roles'] ) ? wp_unslash( $_POST['sbs_roles'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- sanitised role by role in sanitize().
		update_option( self::OPTION, self::sanitize( $in ), false );
		wp_safe_redirect( add_query_arg( 'done', rawurlencode( __( 'Roles saved.', 'sidcraft-search-boost-suite' ) ), admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=roles' ) ) ); exit;
	}

	public static function render_tab() {
		if ( ! self::is_admin_user() ) { return; }
		$m = self::matrix(); $areas = self::areas();
		echo '<p>' . esc_html__( 'Choose what each role may do. Administrators can always do everything. AI and Google keys, speed and database tools, migration and this screen stay for administrators.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_rankboost_roles">'; wp_nonce_field( self::NONCE );
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Role', 'sidcraft-search-boost-suite' ) . '</th>'; foreach ( $areas as $k => $a ) { echo '<th title="' . esc_attr( $a[1] ) . '">' . esc_html( $a[0] ) . '</th>'; } echo '</tr></thead><tbody>';
		foreach ( wp_roles()->roles as $slug => $r ) {
			echo '<tr><td><strong>' . esc_html( translate_user_role( $r['name'] ) ) . '</strong></td>';
			foreach ( $areas as $k => $a ) { if ( 'administrator' === $slug ) { echo '<td>✔</td>'; } else { echo '<td><input type="checkbox" name="sbs_roles[' . esc_attr( $slug ) . '][]" value="' . esc_attr( $k ) . '" ' . checked( in_array( $k, (array) ( $m[ $slug ] ?? array() ), true ), true, false ) . '></td>'; } }
			echo '</tr>';
		}
		echo '</tbody></table><ul class="ul-disc" style="max-width:900px;margin-top:12px">'; foreach ( $areas as $k => $a ) { echo '<li><strong>' . esc_html( $a[0] ) . ':</strong> ' . esc_html( $a[1] ) . '</li>'; } echo '</ul>'; submit_button( __( 'Save roles', 'sidcraft-search-boost-suite' ) ); echo '</form>';
	}
}
