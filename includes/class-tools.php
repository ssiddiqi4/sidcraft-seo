<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Five smaller tools: winning and losing phrases/pages (Search Console), redirects written to .htaccess,
 * find and replace for image text, Google Trends, and Speakable structured data.
 */
class Sidcraft_RankBoost_Tools {

	const HT_OPT = 'sidcraft_rankboost_ht_redirects';
	const HT_MARK = 'Sidcraft Search Boost redirects';
	const SPEAK = 'sidcraft_rankboost_speakable';
	const UNDO = 'sidcraft_rankboost_imgtext_undo';
	const WL = 'sidcraft_rankboost_winlose';
	const ACTION = 'sidcraft_rankboost_tools';

	private static $ht_queued = false;

	public static function init() {
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'speakable_graph' ), 20, 2 );
		add_action( 'sidcraft_rankboost_redirects_changed', array( __CLASS__, 'queue_ht' ) );
		if ( ! is_admin() ) { return; }
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['imgtext'] = __( 'Image text', 'sidcraft-search-boost-suite' ); $t['trends'] = __( 'Google Trends', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_imgtext', array( __CLASS__, 'render_imgtext' ) );
		add_action( 'sidcraft_rankboost_render_tab_trends', array( __CLASS__, 'render_trends' ) );
		add_action( 'sidcraft_rankboost_render_tab_schema', array( __CLASS__, 'render_speakable' ), 20 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
		add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_speak_group', self::SPEAK, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'speak_sanitize' ), 'default' => self::speak_defaults() ) ); } );
	}

	private static function back( $tab, $msg ) {
		set_transient( 'sidcraft_rankboost_tools_msg_' . get_current_user_id(), (string) $msg, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=' . $tab ) ); exit;
	}

	private static function notice() {
		$k = 'sidcraft_rankboost_tools_msg_' . get_current_user_id(); $m = get_transient( $k );
		if ( $m ) { delete_transient( $k ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
	}

	private static function form( $do, $extra = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0">'; wp_nonce_field( self::ACTION );
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		foreach ( $extra as $k => $v ) { echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">'; }
	}

	/* =========================================================================================
	 * 1. Winning and losing phrases and pages
	 * ======================================================================================= */

	/** Clicks per phrase or page for one 28-day period from Search Console. Returns key => clicks, or WP_Error. */
	private static function gsc_clicks( $dim, $start, $end ) {
		$site = Sidcraft_RankBoost_Google::all()['gsc_site'];
		$j = Sidcraft_RankBoost_Google::api( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site ) . '/searchAnalytics/query', array( 'startDate' => $start, 'endDate' => $end, 'dimensions' => array( $dim ), 'rowLimit' => 2000 ) );
		if ( is_wp_error( $j ) ) { return $j; }
		$out = array(); foreach ( (array) ( $j['rows'] ?? array() ) as $r ) { $k = (string) ( $r['keys'][0] ?? '' ); if ( '' !== $k ) { $out[ $k ] = (int) round( (float) ( $r['clicks'] ?? 0 ) ); } }
		return $out;
	}

	/** Pure comparison, so it can be tested without Google: top winners and losers by change in clicks. */
	public static function compare( array $now, array $before, $n = 5 ) {
		$d = array();
		foreach ( array_unique( array_merge( array_keys( $now ), array_keys( $before ) ) ) as $k ) { $a = (int) ( $now[ $k ] ?? 0 ); $b = (int) ( $before[ $k ] ?? 0 ); if ( $a !== $b ) { $d[] = array( 'k' => (string) $k, 'now' => $a, 'before' => $b, 'diff' => $a - $b ); } }
		$win = array_filter( $d, function ( $r ) { return $r['diff'] > 0; } ); $lose = array_filter( $d, function ( $r ) { return $r['diff'] < 0; } );
		usort( $win, function ( $x, $y ) { return $y['diff'] <=> $x['diff']; } ); usort( $lose, function ( $x, $y ) { return $x['diff'] <=> $y['diff']; } );
		return array( 'win' => array_slice( $win, 0, $n ), 'lose' => array_slice( $lose, 0, $n ) );
	}

	public static function refresh_winlose() {
		if ( ! Sidcraft_RankBoost_Google::connected() ) { return new WP_Error( 'sbs_wl', __( 'Connect Search Console on the Insights tab first.', 'sidcraft-search-boost-suite' ) ); }
		$end = time() - 3 * DAY_IN_SECONDS; $cs = $end - 27 * DAY_IN_SECONDS; $pe = $cs - DAY_IN_SECONDS; $ps = $pe - 27 * DAY_IN_SECONDS; $f = function ( $t ) { return gmdate( 'Y-m-d', $t ); };
		$res = array( 'time' => time(), 'range' => array( $f( $cs ), $f( $end ), $f( $ps ), $f( $pe ) ) );
		foreach ( array( 'query' => 'q', 'page' => 'p' ) as $dim => $key ) {
			$now = self::gsc_clicks( $dim, $f( $cs ), $f( $end ) ); if ( is_wp_error( $now ) ) { return $now; }
			$before = self::gsc_clicks( $dim, $f( $ps ), $f( $pe ) ); if ( is_wp_error( $before ) ) { return $before; }
			$res[ $key ] = self::compare( $now, $before );
		}
		update_option( self::WL, $res, false );
		return $res;
	}

	private static function wl_table( $title, array $rows, $good, $is_page ) {
		echo '<div style="flex:1;min-width:300px"><h3>' . esc_html( $title ) . '</h3>';
		if ( ! $rows ) { echo '<p class="description">' . esc_html__( 'Nothing changed enough to list.', 'sidcraft-search-boost-suite' ) . '</p></div>'; return; }
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html( $is_page ? __( 'Page', 'sidcraft-search-boost-suite' ) : __( 'Phrase', 'sidcraft-search-boost-suite' ) ) . '</th><th>' . esc_html__( 'Clicks now', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Before', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Change', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$label = $r['k'];
			if ( $is_page ) { $id = url_to_postid( $r['k'] ); $label = $id ? get_the_title( $id ) : (string) wp_parse_url( $r['k'], PHP_URL_PATH ); }
			echo '<tr><td>' . esc_html( $label ) . '</td><td>' . (int) $r['now'] . '</td><td>' . (int) $r['before'] . '</td><td style="color:' . ( $good ? '#00a32a' : '#d63638' ) . '">' . esc_html( ( $good ? '▲ +' : '▼ ' ) . $r['diff'] ) . '</td></tr>';
		}
		echo '</tbody></table></div>';
	}

	public static function render_winlose() {
		self::notice();
		echo '<h2>' . esc_html__( 'Winners and losers', 'sidcraft-search-boost-suite' ) . '</h2>';
		if ( ! Sidcraft_RankBoost_Google::connected() ) { echo '<p>' . esc_html__( 'Connect Search Console (above) to see which phrases and pages gained or lost clicks.', 'sidcraft-search-boost-suite' ) . '</p>'; return; }
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'The last 28 days compared with the 28 days before them, from Google Search Console. The five phrases and five pages that gained the most clicks, and the five of each that lost the most.', 'sidcraft-search-boost-suite' ) . '</p>';
		self::form( 'wl_refresh' ); echo '<button class="button">' . esc_html__( 'Compare now', 'sidcraft-search-boost-suite' ) . '</button></form>';
		$d = get_option( self::WL, array() ); if ( ! is_array( $d ) || empty( $d['q'] ) ) { return; }
		/* translators: 1: time ago, 2: current period start, 3: current period end, 4: earlier period start, 5: earlier period end */
		echo '<p class="description">' . esc_html( sprintf( __( 'Compared %1$s ago: %2$s to %3$s against %4$s to %5$s.', 'sidcraft-search-boost-suite' ), human_time_diff( (int) $d['time'] ), $d['range'][0], $d['range'][1], $d['range'][2], $d['range'][3] ) ) . '</p>';
		echo '<div style="display:flex;gap:20px;flex-wrap:wrap;max-width:1200px">';
		self::wl_table( __( 'Winning phrases', 'sidcraft-search-boost-suite' ), $d['q']['win'], true, false ); self::wl_table( __( 'Losing phrases', 'sidcraft-search-boost-suite' ), $d['q']['lose'], false, false );
		echo '</div><div style="display:flex;gap:20px;flex-wrap:wrap;max-width:1200px">';
		self::wl_table( __( 'Winning pages', 'sidcraft-search-boost-suite' ), $d['p']['win'], true, true ); self::wl_table( __( 'Losing pages', 'sidcraft-search-boost-suite' ), $d['p']['lose'], false, true );
		echo '</div>';
	}

	/* =========================================================================================
	 * 2. Redirects written to .htaccess
	 * ======================================================================================= */

	/** Apache rules for the plain redirects (one address, or everything starting with an address). Scheduled, pattern and special-code redirects stay with PHP. */
	public static function ht_lines() {
		global $wpdb; $out = array();
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT source, target, code, kind FROM %i WHERE kind IN ('exact','prefix') AND active_from IS NULL AND active_to IS NULL ORDER BY id ASC LIMIT 1000", Sidcraft_RankBoost_Redirects::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		foreach ( (array) $rows as $r ) {
			$src = ltrim( (string) $r['source'], '/' ); $code = (int) $r['code'];
			if ( '' === $src || ! preg_match( '#^[a-z0-9._~/-]+$#i', $src ) || false !== strpos( $src, '..' ) ) { continue; }
			$p = str_replace( '.', '\\.', $src );
			if ( 410 === $code ) {
				$out[] = 'RewriteRule ^' . $p . ( 'prefix' === $r['kind'] ? '(/.*)?$' : '/?$' ) . ' - [G,NC,L]'; continue;
			}
			$t = (string) $r['target'];
			if ( ! in_array( $code, array( 301, 302, 307, 308 ), true ) || ! preg_match( '#^https?://[^\s"\'$%]+$#', $t ) ) { continue; }
			if ( 'exact' === $r['kind'] ) { $out[] = 'RewriteRule ^' . $p . '/?$ ' . $t . ' [R=' . $code . ',NC,L]'; continue; }
			if ( false !== strpos( $t, '*' ) ) { $out[] = 'RewriteRule ^' . $p . '/?$ ' . str_replace( '*', '', $t ) . ' [R=' . $code . ',NC,L]'; $out[] = 'RewriteRule ^' . $p . '/(.+)$ ' . str_replace( '*', '$1', $t ) . ' [R=' . $code . ',NC,L]'; }
			else { $out[] = 'RewriteRule ^' . $p . '(/.*)?$ ' . $t . ' [R=' . $code . ',NC,L]'; }
		}
		return $out ? array_merge( array( '<IfModule mod_rewrite.c>', 'RewriteEngine On' ), $out, array( '</IfModule>' ) ) : array();
	}

	/** The file text with our block replaced (or removed). The block goes before WordPress's own rules so it is reached first. */
	public static function ht_compose( $file, array $lines ) {
		$b = '# BEGIN ' . self::HT_MARK; $e = '# END ' . self::HT_MARK;
		$file = (string) preg_replace( '/\R?' . preg_quote( $b, '/' ) . '.*?' . preg_quote( $e, '/' ) . '\R?/s', "\n", $file );
		if ( ! $lines ) { return ltrim( (string) preg_replace( "/\n{3,}/", "\n\n", $file ), "\n" ); }
		$block = $b . "\n" . implode( "\n", $lines ) . "\n" . $e . "\n";
		$wp = strpos( $file, '# BEGIN WordPress' );
		$file = false === $wp ? $block . "\n" . ltrim( $file, "\n" ) : rtrim( substr( $file, 0, $wp ) ) . ( '' === trim( substr( $file, 0, $wp ) ) ? '' : "\n\n" ) . $block . "\n" . substr( $file, $wp );
		return (string) preg_replace( "/\n{3,}/", "\n\n", $file );
	}

	/** Write (or remove) the block, check the site still answers, undo it if not. Returns '' or an error text. */
	public static function ht_write( $remove = false ) {
		if ( ! Sidcraft_RankBoost_Files::ht_supported() ) { return __( 'This server does not use .htaccess or the file cannot be written.', 'sidcraft-search-boost-suite' ); }
		$file = Sidcraft_RankBoost_Files::ht_path(); $before = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our backup of a local file.
		$lines = $remove ? array() : self::ht_lines(); $after = self::ht_compose( $before, $lines );
		if ( $after === $before ) { return ''; }
		$up = wp_upload_dir(); $dir = trailingslashit( $up['basedir'] ) . 'sidcraft-search-boost-suite/'; wp_mkdir_p( $dir ); file_put_contents( $dir . 'index.php', "<?php\n// Silence." ); file_put_contents( $dir . '.htaccess', "Deny from all\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- backup folder, closed to visitors.
		file_put_contents( $dir . 'htaccess-' . gmdate( 'Ymd-His' ) . '.bak.php', "<?php exit; ?>\n" . $before ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( false === file_put_contents( $file, $after ) ) { return __( 'The .htaccess file could not be written.', 'sidcraft-search-boost-suite' ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		if ( $lines ) {
			$r = wp_remote_get( add_query_arg( 'sbs_ht', time(), home_url( '/' ) ), array( 'timeout' => 10, 'redirection' => 0, 'sslverify' => false, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			$ok = ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) > 0 && (int) wp_remote_retrieve_response_code( $r ) < 500;
			if ( ! apply_filters( 'sidcraft_rankboost_ht_check', $ok ) ) { file_put_contents( $file, $before ); return __( 'The site stopped answering with these lines, so the previous .htaccess was put back. Nothing was changed.', 'sidcraft-search-boost-suite' ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return '';
	}

	public static function queue_ht() {
		if ( ! get_option( self::HT_OPT ) || self::$ht_queued ) { return; }
		self::$ht_queued = true; add_action( 'shutdown', function () { self::ht_write(); } );
	}

	public static function render_ht() {
		self::notice();
		echo '<h2>.htaccess</h2><p class="description" style="max-width:860px">' . esc_html__( 'Let the web server do the plain redirects (one address, or everything starting with an address) before WordPress starts. That is a little faster. Redirects with dates, patterns, and the codes 451 are still handled by WordPress. Redirects answered by the server are not counted in the hit column.', 'sidcraft-search-boost-suite' ) . '</p>';
		if ( ! Sidcraft_RankBoost_Files::ht_supported() ) { echo '<p><em>' . esc_html__( 'Not available: this server does not use Apache .htaccess files, or the file is not writable.', 'sidcraft-search-boost-suite' ) . '</em></p>'; return; }
		$n = max( 0, count( self::ht_lines() ) - 3 );
		/* translators: %d: number of redirects */
		echo '<p>' . esc_html( sprintf( _n( '%d redirect is ready to be written.', '%d redirects are ready to be written.', $n, 'sidcraft-search-boost-suite' ), $n ) ) . '</p>';
		self::form( 'ht_write' ); echo '<button class="button button-primary">' . esc_html__( 'Write redirects to .htaccess now', 'sidcraft-search-boost-suite' ) . '</button></form>';
		self::form( 'ht_remove' ); echo '<button class="button">' . esc_html__( 'Remove them from .htaccess', 'sidcraft-search-boost-suite' ) . '</button></form>';
		self::form( 'ht_auto', array( 'on' => get_option( self::HT_OPT ) ? 0 : 1 ) ); echo '<button class="button">' . esc_html( get_option( self::HT_OPT ) ? __( 'Stop keeping .htaccess up to date', 'sidcraft-search-boost-suite' ) : __( 'Keep .htaccess up to date automatically', 'sidcraft-search-boost-suite' ) ) . '</button></form>';
		echo '<p class="description">' . esc_html__( 'Only a marked block is changed, the site is checked afterwards, and the previous file is put back if it stops answering.', 'sidcraft-search-boost-suite' ) . '</p>';
	}

	/* =========================================================================================
	 * 3. Find and replace in image text
	 * ======================================================================================= */

	const FIELDS = array( 'alt', 'title', 'caption' );

	private static function img_get( $id, $f ) {
		if ( 'alt' === $f ) { return (string) get_post_meta( $id, '_wp_attachment_image_alt', true ); }
		$p = get_post( $id ); if ( ! $p ) { return ''; }
		return 'title' === $f ? (string) $p->post_title : (string) $p->post_excerpt;
	}

	private static function img_set( $id, $f, $v ) {
		if ( 'alt' === $f ) { update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $v ) ); return; }
		wp_update_post( array( 'ID' => $id, 'post_' . ( 'title' === $f ? 'title' : 'excerpt' ) => wp_slash( $v ) ) );
	}

	/** Pure: the text after replacing. */
	public static function img_replace( $text, $find, $repl, $case ) {
		return $case ? str_replace( $find, $repl, $text ) : str_ireplace( $find, $repl, $text );
	}

	/** List the changes (apply = false) or make them (apply = true). Returns array( changes, truncated ), each change = id, field, old, new. */
	public static function img_run( $find, $repl, array $fields, $case, $apply ) {
		$ids = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => 'image', 'posts_per_page' => 10000, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'ID', 'order' => 'ASC' ) );
		$ch = array(); $undo = array();
		foreach ( $ids as $id ) {
			foreach ( $fields as $f ) {
				$old = self::img_get( $id, $f ); if ( '' === $old ) { continue; }
				$new = self::img_replace( $old, $find, $repl, $case ); if ( $new === $old ) { continue; }
				$ch[] = array( 'id' => $id, 'f' => $f, 'old' => $old, 'new' => $new );
				if ( $apply ) { self::img_set( $id, $f, $new ); if ( count( $undo ) < 3000 ) { $undo[] = array( $id, $f, $old ); } }
			}
		}
		if ( $apply ) { update_option( self::UNDO, $undo, false ); }
		return array( $ch, count( $ids ) >= 10000 );
	}

	public static function render_imgtext() {
		self::notice();
		echo '<p style="max-width:860px">' . esc_html__( 'Find a word or phrase in the alternative text, title or caption of your pictures and replace it. You see the list first, and the last change can be undone.', 'sidcraft-search-boost-suite' ) . '</p>';
		$prev = get_transient( 'sidcraft_rankboost_imgtext_prev_' . get_current_user_id() );
		$v = is_array( $prev ) ? $prev['in'] : array( 'find' => '', 'repl' => '', 'fields' => array( 'alt' ), 'case' => 0 );
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( self::ACTION ); echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="img_preview">';
		echo '<table class="form-table"><tbody>';
		echo '<tr><th><label for="sbs-it-find">' . esc_html__( 'Find', 'sidcraft-search-boost-suite' ) . '</label></th><td><input type="text" id="sbs-it-find" name="find" class="regular-text" maxlength="200" value="' . esc_attr( $v['find'] ) . '"></td></tr>';
		echo '<tr><th><label for="sbs-it-repl">' . esc_html__( 'Replace with', 'sidcraft-search-boost-suite' ) . '</label></th><td><input type="text" id="sbs-it-repl" name="repl" class="regular-text" maxlength="200" value="' . esc_attr( $v['repl'] ) . '"> <span class="description">' . esc_html__( 'Leave empty to remove the text.', 'sidcraft-search-boost-suite' ) . '</span></td></tr>';
		echo '<tr><th>' . esc_html__( 'Look in', 'sidcraft-search-boost-suite' ) . '</th><td>';
		foreach ( array( 'alt' => __( 'Alternative text', 'sidcraft-search-boost-suite' ), 'title' => __( 'Title', 'sidcraft-search-boost-suite' ), 'caption' => __( 'Caption', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<label style="margin-right:14px"><input type="checkbox" name="fields[]" value="' . esc_attr( $k ) . '" ' . checked( in_array( $k, $v['fields'], true ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }
		echo '<br><label><input type="checkbox" name="case" value="1" ' . checked( ! empty( $v['case'] ), true, false ) . '> ' . esc_html__( 'Match upper and lower case exactly', 'sidcraft-search-boost-suite' ) . '</label></td></tr></tbody></table>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Show what would change', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		if ( is_array( $prev ) ) {
			$n = count( $prev['ch'] );
			if ( ! $n ) { echo '<p><strong>' . esc_html__( 'No picture text contains that.', 'sidcraft-search-boost-suite' ) . '</strong></p>'; }
			else {
				/* translators: %d: number of changes */
				echo '<h2>' . esc_html( sprintf( _n( '%d change', '%d changes', $n, 'sidcraft-search-boost-suite' ), $n ) ) . '</h2>';
				echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Picture', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Field', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Now', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'After', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
				foreach ( array_slice( $prev['ch'], 0, 100 ) as $c ) { echo '<tr><td>' . esc_html( get_the_title( $c['id'] ) ) . '</td><td>' . esc_html( $c['f'] ) . '</td><td>' . esc_html( $c['old'] ) . '</td><td>' . esc_html( $c['new'] ) . '</td></tr>'; }
				echo '</tbody></table>';
				if ( $n > 100 ) { echo '<p class="description">' . esc_html__( 'Only the first 100 are listed; all are changed.', 'sidcraft-search-boost-suite' ) . '</p>'; }
				if ( ! empty( $prev['trunc'] ) ) { echo '<p class="description">' . esc_html__( 'Only the first 10,000 pictures are searched. Run it again after this one for the rest.', 'sidcraft-search-boost-suite' ) . '</p>'; }
				self::form( 'img_apply', array( 'find' => $prev['in']['find'], 'repl' => $prev['in']['repl'], 'case' => (int) $prev['in']['case'] ) );
				foreach ( $prev['in']['fields'] as $f ) { echo '<input type="hidden" name="fields[]" value="' . esc_attr( $f ) . '">'; }
				echo '<button class="button button-primary" data-sidcraft-confirm="' . esc_attr__( 'Change these picture texts now?', 'sidcraft-search-boost-suite' ) . '">' . esc_html__( 'Make these changes', 'sidcraft-search-boost-suite' ) . '</button></form>';
			}
		}
		$u = get_option( self::UNDO, array() );
		if ( is_array( $u ) && $u ) { echo '<hr>'; self::form( 'img_undo' ); echo '<button class="button">' . esc_html( sprintf( /* translators: %d: number of values */ _n( 'Undo the last change (%d value)', 'Undo the last change (%d values)', count( $u ), 'sidcraft-search-boost-suite' ), count( $u ) ) ) . '</button></form>'; }
	}

	/* =========================================================================================
	 * 4. Google Trends
	 * ======================================================================================= */

	public static function countries() {
		return array( 'US' => 'United States', 'GB' => 'United Kingdom', 'CA' => 'Canada', 'AU' => 'Australia', 'IE' => 'Ireland', 'IN' => 'India', 'PK' => 'Pakistan', 'AE' => 'United Arab Emirates', 'SA' => 'Saudi Arabia', 'DE' => 'Germany', 'FR' => 'France', 'ES' => 'Spain', 'IT' => 'Italy', 'NL' => 'Netherlands', 'BR' => 'Brazil', 'MX' => 'Mexico', 'NG' => 'Nigeria', 'ZA' => 'South Africa', 'SG' => 'Singapore', 'JP' => 'Japan' );
	}

	/** Parse Google's public "trending now" feed. Returns a list of array( term, traffic ) or WP_Error. */
	public static function trends_parse( $xml ) {
		$x = @simplexml_load_string( (string) $xml, 'SimpleXMLElement', LIBXML_NONET | LIBXML_NOCDATA ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- bad XML is handled below.
		if ( ! $x || ! isset( $x->channel->item ) ) { return new WP_Error( 'sbs_tr', __( 'Google did not return a list that could be read.', 'sidcraft-search-boost-suite' ) ); }
		$out = array();
		foreach ( $x->channel->item as $it ) { $ht = $it->children( 'ht', true ); $t = trim( (string) $it->title ); if ( '' !== $t ) { $out[] = array( 'term' => mb_substr( $t, 0, 100 ), 'traffic' => mb_substr( trim( (string) ( $ht->approx_traffic ?? '' ) ), 0, 20 ) ); } if ( count( $out ) >= 25 ) { break; } }
		return $out;
	}

	private static function trends_list( $geo ) {
		$k = 'sidcraft_rankboost_trends_' . $geo; $c = get_transient( $k ); if ( is_array( $c ) ) { return $c; }
		$r = wp_safe_remote_get( 'https://trends.google.com/trending/rss?geo=' . rawurlencode( $geo ), array( 'timeout' => 12 ) );
		if ( is_wp_error( $r ) ) { return $r; }
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { return new WP_Error( 'sbs_tr', __( 'Google Trends did not answer. Try again later.', 'sidcraft-search-boost-suite' ) ); }
		$l = self::trends_parse( wp_remote_retrieve_body( $r ) ); if ( ! is_wp_error( $l ) ) { set_transient( $k, $l, HOUR_IN_SECONDS ); }
		return $l;
	}

	public static function render_trends() {
		$geo = isset( $_GET['geo'] ) ? strtoupper( sanitize_key( wp_unslash( $_GET['geo'] ) ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only; checked against a list.
		$cs = self::countries(); if ( ! isset( $cs[ $geo ] ) ) { $loc = strtoupper( substr( (string) get_locale(), 3, 2 ) ); $geo = isset( $cs[ $loc ] ) ? $loc : 'US'; }
		echo '<p style="max-width:860px">' . esc_html__( 'See what people are searching for right now, and compare how interest in your phrases changes over time. Google offers no official data feed for this, so the numbers come from the public Google Trends pages. Nothing is sent to Google until you press a button; then Google can see your server’s IP address and the country you chose, and nothing else from your site.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<h2>' . esc_html__( 'Compare phrases', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<form method="get" action="https://trends.google.com/trends/explore" target="_blank" rel="noopener"><p><input type="text" name="q" class="regular-text" maxlength="200" placeholder="' . esc_attr__( 'up to 5 phrases, separated by commas', 'sidcraft-search-boost-suite' ) . '"> ';
		echo '<select name="geo"><option value="">' . esc_html__( 'Worldwide', 'sidcraft-search-boost-suite' ) . '</option>'; foreach ( $cs as $c => $n ) { echo '<option value="' . esc_attr( $c ) . '" ' . selected( $geo, $c, false ) . '>' . esc_html( $n ) . '</option>'; } echo '</select> ';
		echo '<select name="date"><option value="today 12-m">' . esc_html__( 'Past 12 months', 'sidcraft-search-boost-suite' ) . '</option><option value="today 3-m">' . esc_html__( 'Past 90 days', 'sidcraft-search-boost-suite' ) . '</option><option value="now 7-d">' . esc_html__( 'Past 7 days', 'sidcraft-search-boost-suite' ) . '</option><option value="today 5-y">' . esc_html__( 'Past 5 years', 'sidcraft-search-boost-suite' ) . '</option></select> ';
		echo '<button class="button button-primary">' . esc_html__( 'Open in Google Trends', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		echo '<h2>' . esc_html__( 'Trending now', 'sidcraft-search-boost-suite' ) . '</h2><form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="sidcraft-search-boost-suite"><input type="hidden" name="tab" value="trends"><input type="hidden" name="show" value="1"><input type="hidden" name="_wpnonce" value="' . esc_attr( wp_create_nonce( 'sidcraft_rankboost_trends' ) ) . '"><select name="geo">';
		foreach ( $cs as $c => $n ) { echo '<option value="' . esc_attr( $c ) . '" ' . selected( $geo, $c, false ) . '>' . esc_html( $n ) . '</option>'; } echo '</select> <button class="button">' . esc_html__( 'Show', 'sidcraft-search-boost-suite' ) . '</button></form>';
		// Nothing is sent to Google until the owner presses the button (or a list from an earlier press is still saved here).
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the nonce is checked on the next line.
		$asked = isset( $_GET['show'], $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'sidcraft_rankboost_trends' );
		if ( ! $asked && ! is_array( get_transient( 'sidcraft_rankboost_trends_' . $geo ) ) ) {
			echo '<p style="max-width:700px"><em>' . esc_html__( 'The list is not loaded until you press Show. Pressing it contacts Google (trends.google.com): Google can see your server’s IP address and the country you chose. Nothing else from your site is sent.', 'sidcraft-search-boost-suite' ) . '</em></p>';
			return;
		}
		$l = self::trends_list( $geo );
		if ( is_wp_error( $l ) ) { echo '<p><em>' . esc_html( $l->get_error_message() ) . '</em></p>'; return; }
		echo '<table class="widefat striped" style="max-width:700px;margin-top:10px"><thead><tr><th>' . esc_html__( 'Search', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Searches (about)', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $l as $r ) { echo '<tr><td>' . esc_html( $r['term'] ) . '</td><td>' . esc_html( $r['traffic'] ) . '</td><td><a href="' . esc_url( add_query_arg( array( 'q' => $r['term'], 'geo' => $geo ), 'https://trends.google.com/trends/explore' ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'Open in Google Trends', 'sidcraft-search-boost-suite' ) . '</a></td></tr>'; }
		echo '</tbody></table><p class="description">' . esc_html__( 'Refreshed every hour. Use these as ideas for timely posts; check that they really fit your site first.', 'sidcraft-search-boost-suite' ) . '</p>';
	}

	/* =========================================================================================
	 * 5. Speakable structured data
	 * ======================================================================================= */

	public static function speak_defaults() { return array( 'on' => 0, 'types' => array( 'post' ), 'sel' => "h1\n.entry-content > p:first-of-type" ); }
	public static function speak() { $o = get_option( self::SPEAK, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::speak_defaults() ); }

	public static function speak_sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $types = array();
		foreach ( (array) ( $in['types'] ?? array() ) as $t ) { $t = sanitize_key( $t ); if ( post_type_exists( $t ) ) { $types[] = $t; } }
		$sel = array(); foreach ( preg_split( '/\R/', (string) ( $in['sel'] ?? '' ) ) as $s ) { $s = trim( $s ); if ( '' !== $s && strlen( $s ) <= 100 && preg_match( '/^[A-Za-z0-9_#.\-\s>+~,:\[\]="\'()*^$|]+$/', $s ) ) { $sel[] = $s; } if ( count( $sel ) >= 6 ) { break; } }
		return array( 'on' => empty( $in['on'] ) ? 0 : 1, 'types' => $types, 'sel' => $sel ? implode( "\n", $sel ) : self::speak_defaults()['sel'] );
	}

	/** Adds the speakable part to the page's WebPage data. */
	public static function speakable_graph( $graph, $c ) {
		$o = self::speak(); if ( empty( $o['on'] ) || ! is_singular() || empty( $c['post'] ) || ! in_array( get_post_type( $c['post'] ), (array) $o['types'], true ) ) { return $graph; }
		$sel = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $o['sel'] ) ) ) );
		$sel = apply_filters( 'sidcraft_rankboost_speakable', $sel, $c['post'] ); if ( ! is_array( $sel ) || ! $sel ) { return $graph; }
		foreach ( $graph as $i => $n ) { if ( is_array( $n ) && 'WebPage' === ( $n['@type'] ?? '' ) ) { $graph[ $i ]['speakable'] = array( '@type' => 'SpeakableSpecification', 'cssSelector' => $sel ); } }
		return $graph;
	}

	public static function render_speakable() {
		$o = self::speak(); $n = esc_attr( self::SPEAK );
		echo '<h2>' . esc_html__( 'Speakable', 'sidcraft-search-boost-suite' ) . '</h2><p class="description" style="max-width:860px">' . esc_html__( 'Marks the parts of a page that suit being read aloud by voice assistants (news and article pages mainly). Give the parts as CSS selectors, one per line.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_speak_group' );
		echo '<p><label><input type="checkbox" name="' . esc_attr( $n ) . '[on]" value="1" ' . checked( ! empty( $o['on'] ), true, false ) . '> ' . esc_html__( 'Add speakable data', 'sidcraft-search-boost-suite' ) . '</label></p><p>';
		foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $pt ) { if ( 'attachment' === $pt->name ) { continue; } echo '<label style="margin-right:14px"><input type="checkbox" name="' . esc_attr( $n ) . '[types][]" value="' . esc_attr( $pt->name ) . '" ' . checked( in_array( $pt->name, (array) $o['types'], true ), true, false ) . '> ' . esc_html( $pt->labels->name ) . '</label>'; }
		echo '</p><p><textarea name="' . esc_attr( $n ) . '[sel]" rows="3" class="large-text code" style="max-width:520px">' . esc_textarea( $o['sel'] ) . '</textarea><br><span class="description">' . esc_html__( 'Example: h1 and .entry-content > p:first-of-type (the title and the first paragraph). Check that they match your theme.', 'sidcraft-search-boost-suite' ) . '</span></p>';
		submit_button( __( 'Save speakable settings', 'sidcraft-search-boost-suite' ) ); echo '</form>';
	}

	/* =========================================================================================
	 * Form handler
	 * ======================================================================================= */

	public static function handle() {
		check_admin_referer( self::ACTION );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( in_array( $do, array( 'img_preview', 'img_apply', 'img_undo' ), true ) ) {
			if ( ! current_user_can( 'upload_files' ) || ! Sidcraft_RankBoost_Roles::can_tab( 'imgtext' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
			$uid = get_current_user_id();
			if ( 'img_undo' === $do ) {
				$u = get_option( self::UNDO, array() ); $n = 0; foreach ( is_array( $u ) ? $u : array() as $r ) { if ( get_post( (int) $r[0] ) ) { self::img_set( (int) $r[0], (string) $r[1], (string) $r[2] ); $n++; } }
				delete_option( self::UNDO ); delete_transient( 'sidcraft_rankboost_imgtext_prev_' . $uid );
				/* translators: %d: number of values */
				self::back( 'imgtext', sprintf( _n( '%d value restored.', '%d values restored.', $n, 'sidcraft-search-boost-suite' ), $n ) );
			}
			$find = isset( $_POST['find'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['find'] ) ) ) : ''; $repl = isset( $_POST['repl'] ) ? sanitize_text_field( wp_unslash( $_POST['repl'] ) ) : '';
			$fields = isset( $_POST['fields'] ) ? array_values( array_intersect( self::FIELDS, array_map( 'sanitize_key', (array) wp_unslash( $_POST['fields'] ) ) ) ) : array(); $case = ! empty( $_POST['case'] );
			if ( '' === $find || ! $fields ) { self::back( 'imgtext', __( 'Type the text to find and tick at least one field.', 'sidcraft-search-boost-suite' ) ); }
			$apply = 'img_apply' === $do; list( $ch, $trunc ) = self::img_run( $find, $repl, $fields, $case, $apply );
			if ( $apply ) { delete_transient( 'sidcraft_rankboost_imgtext_prev_' . $uid ); /* translators: %d: number of values */ self::back( 'imgtext', sprintf( _n( '%d value changed. You can undo it below.', '%d values changed. You can undo them below.', count( $ch ), 'sidcraft-search-boost-suite' ), count( $ch ) ) ); }
			set_transient( 'sidcraft_rankboost_imgtext_prev_' . $uid, array( 'in' => array( 'find' => $find, 'repl' => $repl, 'fields' => $fields, 'case' => $case ? 1 : 0 ), 'ch' => $ch, 'trunc' => $trunc ), HOUR_IN_SECONDS );
			self::back( 'imgtext', '' );
		}
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		if ( 'wl_refresh' === $do ) { $r = self::refresh_winlose(); self::back( 'insights', is_wp_error( $r ) ? $r->get_error_message() : __( 'Compared.', 'sidcraft-search-boost-suite' ) ); }
		if ( 'ht_write' === $do || 'ht_remove' === $do ) { $e = self::ht_write( 'ht_remove' === $do ); self::back( 'redirects', '' === $e ? ( 'ht_remove' === $do ? __( 'The redirect lines were removed from .htaccess.', 'sidcraft-search-boost-suite' ) : __( '.htaccess updated and checked: the site still answers.', 'sidcraft-search-boost-suite' ) ) : $e ); }
		if ( 'ht_auto' === $do ) { $on = ! empty( $_POST['on'] ); update_option( self::HT_OPT, $on ? 1 : 0, false ); $e = $on ? self::ht_write() : ''; self::back( 'redirects', '' !== $e ? $e : ( $on ? __( 'Done. .htaccess will be kept up to date.', 'sidcraft-search-boost-suite' ) : __( 'Automatic updates are off. Lines already written stay until you remove them.', 'sidcraft-search-boost-suite' ) ) ); }
		self::back( 'overview', '' );
	}
}
