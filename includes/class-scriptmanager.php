<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Script Manager: switch off a script or stylesheet on the pages, devices or visitors where it is not needed.
 * Rules are checked just before WordPress prints its scripts and styles, so a plugin that loads late is still caught.
 */
class Sidcraft_RankBoost_ScriptManager {

	const OPTION = 'sidcraft_rankboost_sm';
	const SEEN   = 'sidcraft_rankboost_sm_seen';

	public static function defaults() { return array( 'testing' => 1, 'rules' => array() ); }

	public static function all() {
		$o = get_option( self::OPTION, array() );
		$o = wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() );
		$o['rules'] = is_array( $o['rules'] ) ? $o['rules'] : array();
		return $o;
	}

	/* ---------------------------------------------------------------- apply */

	public static function init() {
		if ( is_admin() ) { return; }
		add_action( 'admin_bar_menu', array( __CLASS__, 'bar' ), 101 );
		if ( self::scanning() ) { add_action( 'wp_print_footer_scripts', array( __CLASS__, 'record' ), 9999 ); }
		$o = self::all();
		if ( ! $o['rules'] || ( isset( $_GET['sbs_sm_off'] ) && current_user_can( 'manage_options' ) ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- admins only: show the page with no rules, to compare.
		add_filter( 'print_scripts_array', function ( $h ) { return self::filter( $h, 'script' ); }, 9999 );
		add_filter( 'print_styles_array', function ( $h ) { return self::filter( $h, 'style' ); }, 9999 );
	}

	private static function scanning() { return isset( $_GET['sbs_sm'] ) && current_user_can( 'manage_options' ); } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: an administrator asked to list this page's files.

	public static function bar( $bar ) {
		if ( ! current_user_can( 'manage_options' ) || is_admin() ) { return; }
		$bar->add_node( array( 'id' => 'sbs-sm', 'title' => esc_html__( 'Scan scripts', 'sidcraft-search-boost-suite' ), 'href' => esc_url( add_query_arg( 'sbs_sm', '1' ) ) ) );
	}

	/** Remember what this page loaded, so the screen can offer it as a list. */
	public static function record() {
		$seen = get_option( self::SEEN, array() ); $seen = is_array( $seen ) ? $seen : array();
		$key  = self::path();
		$row  = array( 't' => time(), 'script' => array(), 'style' => array() );
		foreach ( array( 'script' => wp_scripts(), 'style' => wp_styles() ) as $type => $deps ) {
			foreach ( (array) $deps->done as $h ) { $d = isset( $deps->registered[ $h ] ) ? $deps->registered[ $h ] : null; $row[ $type ][ $h ] = $d && is_string( $d->src ) ? substr( $d->src, 0, 300 ) : ''; }
		}
		unset( $seen[ $key ] ); $seen[ $key ] = $row;
		update_option( self::SEEN, array_slice( $seen, -15, 15, true ), false );
	}

	/** The page's path and query, without the domain, e.g. /shop/?page=2 (the scan flags are removed). */
	private static function path() {
		$u = isset( $_SERVER['REQUEST_URI'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '/';
		$u = remove_query_arg( array( 'sbs_sm', 'sbs_sm_off' ), $u );
		return substr( $u, 0, 200 );
	}

	/** Does this rule apply to the current visitor and page? */
	public static function applies( array $r, $path, $logged, $mobile, $is_admin ) {
		if ( empty( $r['on'] ) ) { return false; }
		if ( 'out' === $r['login'] && $logged ) { return false; }
		if ( 'in' === $r['login'] && ! $logged ) { return false; }
		if ( 'desktop' === $r['device'] && $mobile ) { return false; }
		if ( 'mobile' === $r['device'] && ! $mobile ) { return false; }
		$hit = self::matches( (string) $r['pages'], $path );
		if ( 'only' === $r['mode'] ) { return $hit; }
		if ( 'except' === $r['mode'] ) { return ! $hit; }
		return true;
	}

	/** One pattern per line: a path start (/shop), a wildcard (/blog/*), or regex:/pattern/ ; empty = no match. */
	public static function matches( $lines, $path ) {
		foreach ( preg_split( '/\R/', (string) $lines ) as $l ) {
			$l = trim( $l ); if ( '' === $l ) { continue; }
			if ( 0 === strpos( $l, 'regex:' ) ) { $re = substr( $l, 6 ); if ( '' !== $re && 1 === @preg_match( '~' . str_replace( '~', '\~', $re ) . '~i', $path ) ) { return true; } continue; } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a bad pattern must not break the page.
			if ( '*' === $l ) { return true; }
			if ( '/' === $l ) { if ( '/' === strtok( $path, '?' ) ) { return true; } continue; }
			if ( '*' === substr( $l, -1 ) ) { if ( 0 === strpos( $path, rtrim( $l, '*' ) ) ) { return true; } continue; }
			if ( untrailingslashit( strtok( $path, '?' ) ) === untrailingslashit( $l ) ) { return true; }
		}
		return false;
	}

	public static function filter( $handles, $type ) {
		if ( ! is_array( $handles ) || ! $handles ) { return $handles; }
		$o = self::all(); $logged = is_user_logged_in();
		if ( $o['testing'] && ! current_user_can( 'manage_options' ) ) { return $handles; }
		$path = self::path(); $mobile = wp_is_mobile(); $drop = array();
		foreach ( $o['rules'] as $r ) {
			if ( $r['type'] !== $type || ! self::applies( $r, $path, $logged, $mobile, false ) ) { continue; }
			$drop[] = $r['handle'];
		}
		if ( ! $drop ) { return $handles; }
		$deps = 'script' === $type ? wp_scripts() : wp_styles();
		return array_values( array_filter( $handles, function ( $h ) use ( $drop, $deps ) {
			if ( in_array( $h, $drop, true ) ) { return false; }
			$src = isset( $deps->registered[ $h ] ) && is_string( $deps->registered[ $h ]->src ) ? $deps->registered[ $h ]->src : '';
			foreach ( $drop as $d ) { if ( '' !== $src && ( false !== strpos( $d, '/' ) ) && false !== strpos( $src, $d ) ) { return false; } }
			return true;
		} ) );
	}

	/* ----------------------------------------------------------------- save */

	public static function clean_rule( $in ) {
		$h = isset( $in['handle'] ) ? trim( sanitize_text_field( $in['handle'] ) ) : '';
		if ( '' === $h ) { return null; }
		$pages = isset( $in['pages'] ) ? implode( "\n", array_slice( Sidcraft_RankBoost_Speed::lines( sanitize_textarea_field( $in['pages'] ) ), 0, 50 ) ) : '';
		$mode  = isset( $in['mode'] ) && in_array( $in['mode'], array( 'everywhere', 'only', 'except' ), true ) ? $in['mode'] : 'everywhere';
		if ( 'everywhere' !== $mode && '' === $pages ) { $mode = 'everywhere'; }
		return array(
			'id' => substr( md5( uniqid( '', true ) ), 0, 8 ), 'handle' => substr( $h, 0, 200 ),
			'type' => isset( $in['type'] ) && 'style' === $in['type'] ? 'style' : 'script', 'mode' => $mode, 'pages' => $pages,
			'device' => isset( $in['device'] ) && in_array( $in['device'], array( 'desktop', 'mobile' ), true ) ? $in['device'] : 'all',
			'login' => isset( $in['login'] ) && in_array( $in['login'], array( 'out', 'in' ), true ) ? $in['login'] : 'all', 'on' => 1,
		);
	}

	public static function handle( $do, $post ) {
		$o = self::all();
		switch ( $do ) {
			case 'sm_testing': $o['testing'] = empty( $post['testing'] ) ? 0 : 1; $msg = $o['testing'] ? __( 'Testing mode is on: only administrators see the rules at work.', 'sidcraft-search-boost-suite' ) : __( 'Testing mode is off: the rules now apply to every visitor.', 'sidcraft-search-boost-suite' ); break;
			case 'sm_add':
				$r = self::clean_rule( $post ); if ( ! $r ) { return __( 'Enter the name of a script or stylesheet.', 'sidcraft-search-boost-suite' ); }
				if ( count( $o['rules'] ) >= 200 ) { return __( 'Too many rules.', 'sidcraft-search-boost-suite' ); }
				$o['rules'][] = $r; $msg = __( 'Rule added.', 'sidcraft-search-boost-suite' ); break;
			case 'sm_del': $id = isset( $post['rid'] ) ? sanitize_key( $post['rid'] ) : ''; $o['rules'] = array_values( array_filter( $o['rules'], function ( $r ) use ( $id ) { return $r['id'] !== $id; } ) ); $msg = __( 'Rule deleted.', 'sidcraft-search-boost-suite' ); break;
			case 'sm_toggle': $id = isset( $post['rid'] ) ? sanitize_key( $post['rid'] ) : ''; foreach ( $o['rules'] as &$r ) { if ( $r['id'] === $id ) { $r['on'] = empty( $r['on'] ) ? 1 : 0; } } unset( $r ); $msg = __( 'Saved.', 'sidcraft-search-boost-suite' ); break;
			case 'sm_clear_seen': delete_option( self::SEEN ); return __( 'The list was cleared.', 'sidcraft-search-boost-suite' );
			default: return '';
		}
		update_option( self::OPTION, $o, true );
		Sidcraft_RankBoost_Cache::clear_all();
		return $msg;
	}

	/* --------------------------------------------------------------- screen */

	private static function open( $do ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( 'sidcraft_rankboost_speed' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_speed"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
	}

	private static function sel( $name, $opts, $val = '' ) {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( $opts as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $val, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select>';
	}

	public static function render() {
		$o = self::all();
		echo '<p>' . esc_html__( 'Switch off a script or stylesheet where it is not needed: a contact-form plugin on pages without a form, a slider on mobile, a social widget for visitors who are logged in. Each rule names one file, and says where it is switched off. Nothing is deleted; the file simply is not sent to the page.', 'sidcraft-search-boost-suite' ) . '</p>';
		self::open( 'sm_testing' );
		echo '<p><label><input type="checkbox" name="testing" value="1"' . checked( ! empty( $o['testing'] ), true, false ) . '> <strong>' . esc_html__( 'Testing mode', 'sidcraft-search-boost-suite' ) . '</strong></label> <button class="button">' . esc_html__( 'Save', 'sidcraft-search-boost-suite' ) . '</button><br><span class="description" style="margin-left:24px;display:inline-block">' . esc_html__( 'While on, rules apply only to you (logged in as an administrator), so visitors are never affected while you check the site. Untick it when the pages look right. Add ?sbs_sm_off=1 to an address to see it with all rules off.', 'sidcraft-search-boost-suite' ) . '</span></p></form>';

		echo '<h2>' . esc_html__( 'Rules', 'sidcraft-search-boost-suite' ) . '</h2>';
		if ( ! $o['rules'] ) { echo '<p>' . esc_html__( 'No rules yet.', 'sidcraft-search-boost-suite' ) . '</p>'; } else {
			echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'File', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Where', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Who', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $o['rules'] as $r ) {
				$where = 'everywhere' === $r['mode'] ? __( 'Every page', 'sidcraft-search-boost-suite' ) : ( 'only' === $r['mode'] ? __( 'Only on:', 'sidcraft-search-boost-suite' ) : __( 'Everywhere except:', 'sidcraft-search-boost-suite' ) ) . ' ' . str_replace( "\n", ', ', $r['pages'] );
				$who = array( 'all' => __( 'everyone', 'sidcraft-search-boost-suite' ), 'out' => __( 'logged-out visitors', 'sidcraft-search-boost-suite' ), 'in' => __( 'logged-in users', 'sidcraft-search-boost-suite' ) );
				$dev = array( 'all' => __( 'all devices', 'sidcraft-search-boost-suite' ), 'desktop' => __( 'desktop', 'sidcraft-search-boost-suite' ), 'mobile' => __( 'mobile', 'sidcraft-search-boost-suite' ) );
				echo '<tr' . ( empty( $r['on'] ) ? ' style="opacity:.55"' : '' ) . '><td><code>' . esc_html( $r['handle'] ) . '</code><br><span class="description">' . esc_html( 'style' === $r['type'] ? __( 'stylesheet', 'sidcraft-search-boost-suite' ) : __( 'script', 'sidcraft-search-boost-suite' ) ) . '</span></td><td>' . esc_html( $where ) . '</td><td>' . esc_html( $who[ $r['login'] ] . ', ' . $dev[ $r['device'] ] ) . '</td><td>';
				foreach ( array( 'sm_toggle' => empty( $r['on'] ) ? __( 'Turn on', 'sidcraft-search-boost-suite' ) : __( 'Pause', 'sidcraft-search-boost-suite' ), 'sm_del' => __( 'Delete', 'sidcraft-search-boost-suite' ) ) as $do => $l ) { self::open( $do ); echo '<input type="hidden" name="rid" value="' . esc_attr( $r['id'] ) . '"><button class="button button-small" style="margin:0 4px 0 0">' . esc_html( $l ) . '</button></form>'; }
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}

		echo '<h2>' . esc_html__( 'Add a rule', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::open( 'sm_add' );
		echo '<table class="form-table" style="max-width:900px"><tr><th><label for="sbs-sm-h">' . esc_html__( 'Script or style name', 'sidcraft-search-boost-suite' ) . '</label></th><td><input id="sbs-sm-h" type="text" name="handle" class="regular-text" placeholder="contact-form-7" required> ';
		self::sel( 'type', array( 'script' => __( 'JavaScript file', 'sidcraft-search-boost-suite' ), 'style' => __( 'Stylesheet', 'sidcraft-search-boost-suite' ) ) );
		echo '<br><span class="description">' . esc_html__( 'The handle from the list below, or part of the file address (it must contain a slash, for example /plugins/my-slider/).', 'sidcraft-search-boost-suite' ) . '</span></td></tr>';
		echo '<tr><th>' . esc_html__( 'Switch it off', 'sidcraft-search-boost-suite' ) . '</th><td>';
		self::sel( 'mode', array( 'everywhere' => __( 'On every page', 'sidcraft-search-boost-suite' ), 'except' => __( 'Everywhere except the pages below', 'sidcraft-search-boost-suite' ), 'only' => __( 'Only on the pages below', 'sidcraft-search-boost-suite' ) ) );
		echo '<br><textarea name="pages" rows="3" cols="50" class="code" placeholder="/contact&#10;/shop/*&#10;regex:^/blog/20\d\d/"></textarea><br><span class="description">' . esc_html__( 'One per line. /contact is that page; /shop/* is everything under it; / is the home page; regex:… is a regular expression on the address.', 'sidcraft-search-boost-suite' ) . '</span></td></tr>';
		echo '<tr><th>' . esc_html__( 'For', 'sidcraft-search-boost-suite' ) . '</th><td>';
		self::sel( 'login', array( 'all' => __( 'Everyone', 'sidcraft-search-boost-suite' ), 'out' => __( 'Logged-out visitors', 'sidcraft-search-boost-suite' ), 'in' => __( 'Logged-in users', 'sidcraft-search-boost-suite' ) ) ); echo ' ';
		self::sel( 'device', array( 'all' => __( 'All devices', 'sidcraft-search-boost-suite' ), 'desktop' => __( 'Desktop only', 'sidcraft-search-boost-suite' ), 'mobile' => __( 'Mobile only', 'sidcraft-search-boost-suite' ) ) );
		echo '</td></tr></table><p><button class="button button-primary">' . esc_html__( 'Add rule', 'sidcraft-search-boost-suite' ) . '</button></p></form>';

		echo '<h2>' . esc_html__( 'What your pages load', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<p>' . esc_html__( 'Open any page of your site while logged in and press "Scan scripts" in the black admin bar. The files that page loaded are listed here, with a button to start a rule.', 'sidcraft-search-boost-suite' ) . '</p>';
		$seen = get_option( self::SEEN, array() ); $seen = is_array( $seen ) ? array_reverse( $seen, true ) : array();
		if ( ! $seen ) { echo '<p class="description">' . esc_html__( 'Nothing scanned yet.', 'sidcraft-search-boost-suite' ) . '</p>'; return; }
		foreach ( $seen as $path => $row ) {
			echo '<details style="max-width:1000px;margin:6px 0"><summary><strong>' . esc_html( $path ) . '</strong> · ' . esc_html( sprintf( /* translators: 1: number of scripts, 2: number of styles */ __( '%1$d scripts, %2$d styles', 'sidcraft-search-boost-suite' ), count( $row['script'] ), count( $row['style'] ) ) ) . '</summary><table class="widefat striped"><tbody>';
			foreach ( array( 'script', 'style' ) as $t ) {
				foreach ( $row[ $t ] as $h => $src ) {
					echo '<tr><td><code>' . esc_html( $h ) . '</code><br><span class="description">' . esc_html( $src ) . '</span></td><td style="width:260px">';
					self::open( 'sm_add' );
					echo '<input type="hidden" name="handle" value="' . esc_attr( $h ) . '"><input type="hidden" name="type" value="' . esc_attr( $t ) . '"><input type="hidden" name="mode" value="except"><input type="hidden" name="pages" value="' . esc_attr( strtok( $path, '?' ) ) . '"><button class="button button-small">' . esc_html__( 'Switch off everywhere except here', 'sidcraft-search-boost-suite' ) . '</button></form></td></tr>';
				}
			}
			echo '</tbody></table></details>';
		}
		self::open( 'sm_clear_seen' ); echo '<p><button class="button">' . esc_html__( 'Clear this list', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
	}
}
