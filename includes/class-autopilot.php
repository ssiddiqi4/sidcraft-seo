<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Autopilot: after the daily check, the low-risk repairs are applied by themselves (missing excerpts, orphan-page links, missing image
 * descriptions). Every change is written to a log with the old value, and any of them can be undone with one click.
 */
class Sidcraft_RankBoost_Autopilot {
	const OPTION = 'sidcraft_rankboost_auto';
	private static $capture = false;

	public static function table() { global $wpdb; return $wpdb->prefix . 'sidcraft_rankboost_changes'; }
	public static function defaults() { return array( 'on' => 0, 'excerpt' => 1, 'orphan' => 1, 'alt' => 1 ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function sanitize( $in ) { $in = is_array( $in ) ? $in : array(); $o = array(); foreach ( self::defaults() as $k => $v ) { $o[ $k ] = empty( $in[ $k ] ) ? 0 : 1; } return $o; }

	public static function install() {
		global $wpdb; require_once ABSPATH . 'wp-admin/includes/upgrade.php'; $c = $wpdb->get_charset_collate();
		dbDelta( 'CREATE TABLE ' . self::table() . " (
			id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
			t int(10) unsigned NOT NULL,
			post_id bigint(20) unsigned NOT NULL,
			kind varchar(8) NOT NULL,
			k varchar(64) NOT NULL,
			old longtext NULL,
			new longtext NULL,
			had tinyint(1) NOT NULL DEFAULT 1,
			undone tinyint(1) NOT NULL DEFAULT 0,
			PRIMARY KEY  (id),
			KEY t (t)
		) $c;" );
		update_option( 'sidcraft_rankboost_changes_db', '1', false );
	}

	public static function init() {
		add_action( 'init', function () { if ( '1' !== get_option( 'sidcraft_rankboost_changes_db' ) ) { self::install(); } } );
		add_action( 'sidcraft_rankboost_after_daily', array( __CLASS__, 'daily' ) );
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['autopilot'] = __( 'Autopilot', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_autopilot', array( __CLASS__, 'render' ) );
		add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_auto_group', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ), 'default' => self::defaults() ) ); } );
		add_action( 'admin_post_sidcraft_rankboost_autopilot', array( __CLASS__, 'action' ) );
	}

	/* ---------- recording ---------- */

	private static function log( $post_id, $kind, $key, $old, $new, $had = 1 ) {
		global $wpdb; $wpdb->insert( self::table(), array( 't' => time(), 'post_id' => (int) $post_id, 'kind' => $kind, 'k' => $key, 'old' => $old, 'new' => $new, 'had' => $had ? 1 : 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
	}

	public static function on_post_updated( $id, $after, $before ) { if ( self::$capture && $after->post_excerpt !== $before->post_excerpt ) { self::log( $id, 'field', 'post_excerpt', $before->post_excerpt, $after->post_excerpt ); } }
	public static function on_meta( $check, $object_id, $key, $value ) {
		if ( self::$capture && in_array( $key, array( Sidcraft_RankBoost_Fixer::EXTRA, '_wp_attachment_image_alt' ), true ) ) { $had = metadata_exists( 'post', $object_id, $key ); self::log( $object_id, 'meta', $key, $had ? (string) get_post_meta( $object_id, $key, true ) : null, (string) $value, $had ); }
		return $check;
	}

	private static function capture( $on ) {
		self::$capture = $on;
		if ( $on ) { add_action( 'post_updated', array( __CLASS__, 'on_post_updated' ), 10, 3 ); add_filter( 'update_post_metadata', array( __CLASS__, 'on_meta' ), 10, 4 ); add_filter( 'add_post_metadata', array( __CLASS__, 'on_meta' ), 10, 4 ); }
		else { remove_action( 'post_updated', array( __CLASS__, 'on_post_updated' ), 10 ); remove_filter( 'update_post_metadata', array( __CLASS__, 'on_meta' ), 10 ); remove_filter( 'add_post_metadata', array( __CLASS__, 'on_meta' ), 10 ); }
	}

	/** Apply the chosen safe fixes and log them. Returns the number of changes. */
	public static function run() {
		global $wpdb; $s = self::all(); $before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		self::capture( true );
		try {
			if ( $s['excerpt'] ) { self::excerpts(); }
			if ( $s['alt'] ) { Sidcraft_RankBoost_Images::fix_library( 100 ); }
			if ( $s['orphan'] ) { Sidcraft_RankBoost_Fixer::orphans(); }
		} finally { self::capture( false ); }
		$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE t < %d', self::table(), time() - 90 * DAY_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', self::table() ) ) - $before; // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Write missing excerpts, but never again for a page whose automatic excerpt was undone. */
	private static function excerpts() {
		$ids = get_posts( array( 'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'posts_per_page' => 100, 'fields' => 'ids', 'no_found_rows' => true ) );
		foreach ( $ids as $id ) {
			$post = get_post( $id ); if ( '' !== trim( $post->post_excerpt ) || '1' === (string) get_post_meta( $id, '_sidcraft_rankboost_no_auto_excerpt', true ) ) { continue; }
			$text = Sidcraft_RankBoost_Util::lead_text( $post ); if ( Sidcraft_RankBoost_Util::len( $text ) < 60 ) { continue; }
			remove_action( 'save_post', array( 'Sidcraft_RankBoost_Meta', 'on_save' ), 20 );
			wp_update_post( wp_slash( array( 'ID' => $id, 'post_excerpt' => Sidcraft_RankBoost_Util::truncate( $text, 200 ) ) ) );
			add_action( 'save_post', array( 'Sidcraft_RankBoost_Meta', 'on_save' ), 20, 2 );
		}
	}

	public static function daily() { if ( self::all()['on'] ) { self::run(); } }

	/* ---------- undo ---------- */

	/** Put one change back, unless the value was changed by someone since. Returns true, or a message. */
	public static function undo( $id ) {
		global $wpdb; $r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), (int) $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( ! $r || $r['undone'] ) { return __( 'Already undone.', 'sidcraft-search-boost-suite' ); }
		$pid = (int) $r['post_id'];
		if ( 'field' === $r['kind'] ) {
			$p = get_post( $pid ); if ( ! $p ) { return __( 'The page no longer exists.', 'sidcraft-search-boost-suite' ); }
			if ( (string) $p->post_excerpt !== (string) $r['new'] ) { return __( 'Someone edited this since. Left as it is.', 'sidcraft-search-boost-suite' ); }
			remove_action( 'save_post', array( 'Sidcraft_RankBoost_Meta', 'on_save' ), 20 ); // the plugin's own "write an excerpt when saving" would put it straight back.
			wp_update_post( wp_slash( array( 'ID' => $pid, $r['k'] => (string) $r['old'] ) ) );
			add_action( 'save_post', array( 'Sidcraft_RankBoost_Meta', 'on_save' ), 20, 2 );
			if ( 'post_excerpt' === $r['k'] && '' === trim( (string) $r['old'] ) ) { update_post_meta( $pid, '_sidcraft_rankboost_no_auto_excerpt', '1' ); }
		} else {
			$cur = metadata_exists( 'post', $pid, $r['k'] ) ? (string) get_post_meta( $pid, $r['k'], true ) : null;
			if ( $cur !== (string) $r['new'] ) { return __( 'Someone edited this since. Left as it is.', 'sidcraft-search-boost-suite' ); }
			if ( $r['had'] ) { update_post_meta( $pid, $r['k'], (string) $r['old'] ); } else { delete_post_meta( $pid, $r['k'] ); }
		}
		$wpdb->update( self::table(), array( 'undone' => 1 ), array( 'id' => (int) $id ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		if ( get_post( $pid ) && ! in_array( get_post_type( $pid ), array( 'attachment' ), true ) ) { Sidcraft_RankBoost_Audit::store( $pid ); }
		return true;
	}

	public static function describe( array $r ) {
		$p = get_post( (int) $r['post_id'] ); $name = $p ? ( 'attachment' === $p->post_type ? basename( (string) get_attached_file( $p->ID ) ) : get_the_title( $p ) ) : '#' . $r['post_id'];
		if ( 'post_excerpt' === $r['k'] ) { return sprintf( /* translators: 1: title 2: excerpt */ __( 'Wrote an excerpt for “%1$s”: %2$s', 'sidcraft-search-boost-suite' ), $name, Sidcraft_RankBoost_Util::truncate( (string) $r['new'], 90 ) ); }
		if ( '_wp_attachment_image_alt' === $r['k'] ) { return sprintf( /* translators: 1: file 2: text */ __( 'Wrote an image description for %1$s: %2$s', 'sidcraft-search-boost-suite' ), $name, (string) $r['new'] ); }
		return sprintf( /* translators: %s: title */ __( 'Added links to related pages on “%s”', 'sidcraft-search-boost-suite' ), $name );
	}

	public static function action() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.', 403 ); }
		check_admin_referer( 'sidcraft_rankboost_autopilot' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; $msg = '';
		if ( 'run' === $do ) { $n = self::run(); $msg = sprintf( /* translators: %d: number of changes */ _n( '%d change made.', '%d changes made.', $n, 'sidcraft-search-boost-suite' ), $n ); }
		elseif ( 'undo' === $do ) { $r = self::undo( isset( $_POST['id'] ) ? (int) $_POST['id'] : 0 ); $msg = true === $r ? __( 'Put back.', 'sidcraft-search-boost-suite' ) : $r; }
		elseif ( 'undo_all' === $do ) { global $wpdb; $n = 0; foreach ( (array) $wpdb->get_col( $wpdb->prepare( 'SELECT id FROM %i WHERE undone = 0 ORDER BY id DESC LIMIT 500', self::table() ) ) as $id ) { if ( true === self::undo( $id ) ) { $n++; } } $msg = sprintf( /* translators: %d: number of changes */ _n( '%d change put back.', '%d changes put back.', $n, 'sidcraft-search-boost-suite' ), $n ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		set_transient( 'sidcraft_rankboost_auto_msg', $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=autopilot' ) ); exit;
	}

	private static function btn( $do, $label, $class = 'button', array $extra = array(), $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 6px 6px 0"' . ( '' !== $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '>'; wp_nonce_field( 'sidcraft_rankboost_autopilot' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_autopilot"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">'; foreach ( $extra as $k => $v ) { echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">'; }
		echo '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function render() {
		global $wpdb; $m = get_transient( 'sidcraft_rankboost_auto_msg' ); if ( $m ) { delete_transient( 'sidcraft_rankboost_auto_msg' ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
		$s = self::all(); $n = esc_attr( self::OPTION );
		echo '<p style="max-width:860px">' . esc_html__( 'Autopilot repairs the small things by itself after the daily check, and keeps a log so you can undo any change. It never rewrites your text, titles or addresses.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_auto_group' );
		foreach ( array( 'on' => __( 'Turn Autopilot on', 'sidcraft-search-boost-suite' ), 'excerpt' => __( 'Write a short excerpt for pages that have none', 'sidcraft-search-boost-suite' ), 'orphan' => __( 'Link pages that nothing links to from a related page', 'sidcraft-search-boost-suite' ), 'alt' => __( 'Write descriptions for images that have none', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<label style="display:block;margin:4px 0' . ( 'on' === $k ? ';font-weight:600' : '' ) . '"><input type="checkbox" name="' . $n . '[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $s[ $k ] ), true, false ) . '> ' . esc_html( $l ) . '</label>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $n escaped above.
		submit_button( __( 'Save', 'sidcraft-search-boost-suite' ) ); echo '</form>';
		self::btn( 'run', __( 'Run the repairs now', 'sidcraft-search-boost-suite' ) ); self::btn( 'undo_all', __( 'Undo every change below', 'sidcraft-search-boost-suite' ), 'button', array(), __( 'Put back every change in the log?', 'sidcraft-search-boost-suite' ) );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT 100', self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		echo '<h2>' . esc_html__( 'Change log', 'sidcraft-search-boost-suite' ) . '</h2><table class="widefat striped" style="max-width:1000px"><thead><tr><th style="width:140px">' . esc_html__( 'When', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Change', 'sidcraft-search-boost-suite' ) . '</th><th style="width:110px"></th></tr></thead><tbody>';
		foreach ( (array) $rows as $r ) { echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $r['t'] ) ) . '</td><td>' . esc_html( self::describe( $r ) ) . '</td><td>' . ( $r['undone'] ? '<em>' . esc_html__( 'undone', 'sidcraft-search-boost-suite' ) . '</em>' : '' ); if ( ! $r['undone'] ) { self::btn( 'undo', __( 'Undo', 'sidcraft-search-boost-suite' ), 'button button-small', array( 'id' => $r['id'] ) ); } echo '</td></tr>'; }
		if ( ! $rows ) { echo '<tr><td colspan="3">' . esc_html__( 'Nothing has been changed yet.', 'sidcraft-search-boost-suite' ) . '</td></tr>'; }
		echo '</tbody></table>';
	}
}
