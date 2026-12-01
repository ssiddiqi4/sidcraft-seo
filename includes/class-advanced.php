<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * The "More tools" tab and what it controls: Easy Digital Downloads, bbPress and page-builder structured data switches,
 * cloaked (affiliate) link marking, a logo watermark on social images, pillar posts, and PageSpeed results per page.
 */
class Sidcraft_RankBoost_Advanced {

	const OPTION = 'sidcraft_rankboost_adv';
	const PILLAR = '_sidcraft_rankboost_pillar';
	const PSI = '_sidcraft_rankboost_psi';
	const NONCE = 'sidcraft_rankboost_adv';

	public static function defaults() {
		return array( 'edd_schema' => 1, 'edd_noindex' => 1, 'bbp_qa' => 1, 'builder_faq' => 1,
			'cloak_on' => 0, 'cloak_prefixes' => "/go/\n/out/\n/recommends/\n/refer/", 'cloak_rel' => 'sponsored', 'cloak_newtab' => 1,
			'wm_on' => 0, 'wm_logo' => '', 'wm_pos' => 'br', 'wm_size' => 18 );
	}
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function opt( $k ) { return self::all()[ $k ] ?? null; }

	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $d = self::defaults(); $o = array();
		foreach ( array( 'edd_schema', 'edd_noindex', 'bbp_qa', 'builder_faq', 'cloak_on', 'cloak_newtab', 'wm_on' ) as $k ) { $o[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		$pf = array(); foreach ( preg_split( '/\R/', (string) ( $in['cloak_prefixes'] ?? '' ) ) as $p ) { $p = trim( sanitize_text_field( $p ) ); if ( '' !== $p && preg_match( '#^/[A-Za-z0-9._~/-]{1,60}$#', $p ) ) { $pf[] = trailingslashit( $p ); } if ( count( $pf ) >= 20 ) { break; } }
		$o['cloak_prefixes'] = $pf ? implode( "\n", array_unique( $pf ) ) : $d['cloak_prefixes'];
		$o['cloak_rel'] = in_array( $in['cloak_rel'] ?? '', array( 'nofollow', 'sponsored', 'nofollow sponsored', 'none' ), true ) ? $in['cloak_rel'] : 'sponsored';
		$o['wm_logo'] = esc_url_raw( trim( (string) ( $in['wm_logo'] ?? '' ) ) );
		$o['wm_pos'] = in_array( $in['wm_pos'] ?? '', array( 'tl', 'tr', 'bl', 'br', 'c' ), true ) ? $in['wm_pos'] : 'br';
		$o['wm_size'] = max( 5, min( 50, (int) ( $in['wm_size'] ?? 18 ) ) );
		return $o;
	}

	public static function init() {
		add_filter( 'the_content', array( __CLASS__, 'cloak' ), 30 );
		add_filter( 'sidcraft_rankboost_current', array( __CLASS__, 'current' ), 20 );
		add_action( 'init', array( __CLASS__, 'late' ) );
		if ( ! is_admin() ) { return; }
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['advanced'] = __( 'More tools', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_advanced', array( __CLASS__, 'render' ) );
		add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_adv_group', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ), 'default' => self::defaults() ) ); } );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save_box' ), 10, 2 );
		add_filter( 'display_post_states', array( __CLASS__, 'state' ), 10, 2 );
		add_action( 'admin_post_' . self::NONCE, array( __CLASS__, 'handle' ) );
	}

	public static function late() { /* kept for filters other classes may add. */ }

	/* ---------- cloaked links ---------- */

	/** Add rel (and target) to links whose address starts with a cloaking folder such as /go/. */
	public static function cloak( $html ) {
		$o = self::all(); if ( empty( $o['cloak_on'] ) || '' === (string) $html || false === stripos( (string) $html, '<a' ) ) { return $html; }
		$pf = array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $o['cloak_prefixes'] ) ) ) ); if ( ! $pf ) { return $html; }
		$host = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); $home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		return (string) preg_replace_callback( '/<a\b([^>]*?)\shref\s*=\s*(["\'])(.*?)\2([^>]*)>/is', function ( $m ) use ( $pf, $host, $home, $o ) {
			$h = html_entity_decode( $m[3] ); $p = wp_parse_url( $h ); if ( ! is_array( $p ) || empty( $p['path'] ) ) { return $m[0]; }
			if ( ! empty( $p['host'] ) && Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', $p['host'] ) ) !== $host ) { return $m[0]; }
			$path = $p['path']; if ( '' !== $home && 0 === strpos( $path, $home ) ) { $path = substr( $path, strlen( $home ) ); }
			$hit = false; foreach ( $pf as $x ) { if ( 0 === stripos( $path, $x ) ) { $hit = true; break; } } if ( ! $hit ) { return $m[0]; }
			$attrs = $m[1] . ' ' . $m[4]; $rel = array();
			if ( preg_match( '/\srel\s*=\s*(["\'])(.*?)\1/i', $attrs, $r ) ) { $rel = preg_split( '/\s+/', trim( $r[2] ) ); $attrs = preg_replace( '/\srel\s*=\s*(["\']).*?\1/i', '', $attrs ); }
			if ( 'none' !== $o['cloak_rel'] ) { $rel = array_merge( $rel, explode( ' ', $o['cloak_rel'] ) ); }
			if ( ! empty( $o['cloak_newtab'] ) ) { $rel[] = 'noopener'; if ( ! preg_match( '/\starget\s*=/i', $attrs ) ) { $attrs .= ' target="_blank"'; } }
			$rel = array_values( array_unique( array_filter( $rel ) ) );
			return '<a' . rtrim( $attrs ) . ' href=' . $m[2] . $m[3] . $m[2] . ( $rel ? ' rel="' . esc_attr( implode( ' ', $rel ) ) . '"' : '' ) . '>';
		}, (string) $html );
	}

	/* ---------- current page: Easy Digital Downloads pages out of search, watermarked social image ---------- */

	public static function current( $c ) {
		if ( self::opt( 'edd_noindex' ) && ( ( function_exists( 'edd_is_checkout' ) && edd_is_checkout() ) || ( function_exists( 'edd_is_success_page' ) && edd_is_success_page() ) || ( function_exists( 'edd_is_failed_transaction_page' ) && edd_is_failed_transaction_page() ) || ( function_exists( 'edd_is_purchase_history_page' ) && edd_is_purchase_history_page() ) ) ) { $c['noindex'] = true; }
		if ( self::opt( 'wm_on' ) && ! empty( $c['image']['url'] ) ) { $u = self::watermarked( (string) $c['image']['url'] ); if ( '' !== $u ) { $c['image']['url'] = $u; } }
		return $c;
	}

	/* ---------- watermark ---------- */

	private static function local_path( $url ) {
		$up = wp_get_upload_dir(); $url = strtok( (string) $url, '?' ); if ( '' === $url || 0 !== strpos( $url, $up['baseurl'] . '/' ) ) { return ''; }
		$p = $up['basedir'] . '/' . ltrim( rawurldecode( substr( $url, strlen( $up['baseurl'] ) ) ), '/' ); $rp = realpath( $p ); $base = realpath( $up['basedir'] );
		return ( $rp && $base && 0 === strpos( $rp, $base . DIRECTORY_SEPARATOR ) && is_file( $rp ) && is_readable( $rp ) && filesize( $rp ) < 15 * MB_IN_BYTES ) ? $rp : '';
	}
	private static function load( $path ) {
		$i = @getimagesize( $path ); if ( ! $i || $i[0] * $i[1] > 24000000 ) { return null; } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not an image is handled.
		$s = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file in uploads.
		$g = false !== $s ? @imagecreatefromstring( $s ) : false; return $g ?: null; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/** Address of the picture with the logo on it (made once, then reused), or '' when it cannot be made. */
	public static function watermarked( $url ) {
		$o = self::all(); if ( ! function_exists( 'imagecreatefromstring' ) || '' === $o['wm_logo'] ) { return ''; }
		$src = self::local_path( $url ); $logo = self::local_path( $o['wm_logo'] ); if ( '' === $src || '' === $logo ) { return ''; }
		$key = md5( $src . filemtime( $src ) . $logo . filemtime( $logo ) . $o['wm_pos'] . $o['wm_size'] ); $up = wp_get_upload_dir(); $dir = $up['basedir'] . '/sidcraft-social'; $file = $dir . '/' . $key . '.jpg'; $out = $up['baseurl'] . '/sidcraft-social/' . $key . '.jpg';
		if ( is_file( $file ) ) { return $out; }
		$a = self::load( $src ); $b = self::load( $logo ); if ( ! $a || ! $b ) { return ''; }
		$aw = imagesx( $a ); $ah = imagesy( $a ); $lw = max( 8, (int) round( $aw * $o['wm_size'] / 100 ) ); $lh = max( 8, (int) round( imagesy( $b ) * $lw / imagesx( $b ) ) );
		$logo2 = imagecreatetruecolor( $lw, $lh ); imagealphablending( $logo2, false ); imagesavealpha( $logo2, true ); imagefill( $logo2, 0, 0, imagecolorallocatealpha( $logo2, 0, 0, 0, 127 ) ); imagecopyresampled( $logo2, $b, 0, 0, 0, 0, $lw, $lh, imagesx( $b ), imagesy( $b ) );
		$m = (int) round( $aw * 0.03 ); $pos = array( 'tl' => array( $m, $m ), 'tr' => array( $aw - $lw - $m, $m ), 'bl' => array( $m, $ah - $lh - $m ), 'br' => array( $aw - $lw - $m, $ah - $lh - $m ), 'c' => array( (int) ( ( $aw - $lw ) / 2 ), (int) ( ( $ah - $lh ) / 2 ) ) )[ $o['wm_pos'] ];
		$canvas = imagecreatetruecolor( $aw, $ah ); imagefill( $canvas, 0, 0, imagecolorallocate( $canvas, 255, 255, 255 ) ); imagecopy( $canvas, $a, 0, 0, 0, 0, $aw, $ah ); imagealphablending( $canvas, true ); imagecopy( $canvas, $logo2, max( 0, $pos[0] ), max( 0, $pos[1] ), 0, 0, $lw, $lh );
		wp_mkdir_p( $dir ); if ( ! is_file( $dir . '/index.php' ) ) { file_put_contents( $dir . '/index.php', "<?php\n// Silence." ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- uploads folder.
		$ok = imagejpeg( $canvas, $file, 86 ); foreach ( array( $a, $b, $logo2, $canvas ) as $g ) { imagedestroy( $g ); }
		return $ok ? $out : '';
	}

	/* ---------- pillar posts ---------- */

	public static function is_pillar( $id ) { return '1' === (string) get_post_meta( (int) $id, self::PILLAR, true ); }
	public static function add_box() { foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { add_meta_box( 'sidcraft-rankboost-pillar', __( 'Pillar content', 'sidcraft-search-boost-suite' ), array( __CLASS__, 'box' ), $pt, 'side', 'default' ); } }
	public static function box( $post ) {
		wp_nonce_field( self::NONCE . $post->ID, 'sidcraft_rankboost_pillar_nonce' );
		echo '<label><input type="checkbox" name="sidcraft_rankboost_pillar" value="1" ' . checked( self::is_pillar( $post->ID ), true, false ) . '> ' . esc_html__( 'This is a pillar page', 'sidcraft-search-boost-suite' ) . '</label><p class="description">' . esc_html__( 'Your most important page on a topic. Link Genius suggests more links to it, and the More tools tab shows how many pages link to it.', 'sidcraft-search-boost-suite' ) . '</p>';
	}
	public static function save_box( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! isset( $_POST['sidcraft_rankboost_pillar_nonce'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sidcraft_rankboost_pillar_nonce'] ) ), self::NONCE . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		if ( ! empty( $_POST['sidcraft_rankboost_pillar'] ) ) { update_post_meta( $post_id, self::PILLAR, '1' ); } else { delete_post_meta( $post_id, self::PILLAR ); }
	}
	public static function state( $states, $post ) { if ( self::is_pillar( $post->ID ) ) { $states['sbs_pillar'] = __( 'Pillar', 'sidcraft-search-boost-suite' ); } return $states; }

	public static function pillars() { return get_posts( array( 'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'meta_key' => self::PILLAR, 'meta_value' => '1', 'posts_per_page' => 100, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true ) ); } // phpcs:ignore WordPress.DB.SlowDBQuery -- a short admin list.

	/* ---------- PageSpeed Insights per page ---------- */

	/** Turn Google's answer into the few numbers we keep. Pure, so it can be tested. */
	public static function psi_parse( $j ) {
		if ( ! is_array( $j ) || ! isset( $j['lighthouseResult']['categories']['performance']['score'] ) ) { return null; }
		$a = (array) ( $j['lighthouseResult']['audits'] ?? array() ); $n = function ( $k ) use ( $a ) { return isset( $a[ $k ]['numericValue'] ) ? (float) $a[ $k ]['numericValue'] : null; };
		return array( 'score' => (int) round( (float) $j['lighthouseResult']['categories']['performance']['score'] * 100 ), 'lcp' => $n( 'largest-contentful-paint' ), 'fcp' => $n( 'first-contentful-paint' ), 'cls' => $n( 'cumulative-layout-shift' ), 'tbt' => $n( 'total-blocking-time' ), 'si' => $n( 'speed-index' ), 'time' => time() );
	}

	public static function psi_run( $post_id, $strategy ) {
		$url = get_permalink( $post_id ); if ( ! $url ) { return new WP_Error( 'sbs_psi', __( 'Unknown page.', 'sidcraft-search-boost-suite' ) ); }
		$args = array( 'url' => $url, 'strategy' => 'desktop' === $strategy ? 'desktop' : 'mobile', 'category' => 'performance' ); $key = Sidcraft_RankBoost_Google::secret( 'crux_key' ); if ( '' !== $key ) { $args['key'] = $key; }
		$r = wp_remote_get( add_query_arg( $args, 'https://www.googleapis.com/pagespeedonline/v5/runPagespeed' ), array( 'timeout' => 70 ) );
		if ( is_wp_error( $r ) ) { return $r; }
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true ); $code = (int) wp_remote_retrieve_response_code( $r );
		if ( $code >= 400 ) { return new WP_Error( 'sbs_psi' . $code, (string) ( $j['error']['message'] ?? 'HTTP ' . $code ) ); }
		$p = self::psi_parse( $j ); if ( ! $p ) { return new WP_Error( 'sbs_psi', __( 'Google did not return a score for this page.', 'sidcraft-search-boost-suite' ) ); }
		$all = get_post_meta( $post_id, self::PSI, true ); $all = is_array( $all ) ? $all : array(); $all[ $args['strategy'] ] = $p; update_post_meta( $post_id, self::PSI, $all );
		return $p;
	}

	/* ---------- tab ---------- */

	private static function msg() { $k = 'sidcraft_rankboost_adv_msg_' . get_current_user_id(); $m = get_transient( $k ); if ( $m ) { delete_transient( $k ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; } }

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE ); $do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; $m = '';
		if ( 'psi' === $do ) {
			$id = isset( $_POST['post'] ) ? (int) $_POST['post'] : 0; $st = isset( $_POST['strategy'] ) ? sanitize_key( wp_unslash( $_POST['strategy'] ) ) : 'mobile';
			if ( ! $id || ! get_post( $id ) ) { $m = __( 'Choose a page.', 'sidcraft-search-boost-suite' ); }
			else { $r = self::psi_run( $id, $st ); /* translators: %d: score */ $m = is_wp_error( $r ) ? $r->get_error_message() : sprintf( __( 'Done: score %d.', 'sidcraft-search-boost-suite' ), $r['score'] ); }
		}
		set_transient( 'sidcraft_rankboost_adv_msg_' . get_current_user_id(), $m, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=advanced' ) . '#sbs-psi' ); exit;
	}

	private static function ms( $v ) { return null === $v ? '–' : ( $v >= 1000 ? round( $v / 1000, 1 ) . ' s' : round( $v ) . ' ms' ); }

	public static function render() {
		self::msg(); $o = self::all(); $n = esc_attr( self::OPTION );
		echo '<p style="max-width:860px">' . esc_html__( 'Smaller features that suit particular sites. Each can be switched on or off.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_adv_group' );
		$cb = function ( $k, $label ) use ( $o, $n ) { return '<label style="display:block;margin:4px 0"><input type="checkbox" name="' . esc_attr( $n ) . '[' . $k . ']" value="1" ' . checked( ! empty( $o[ $k ] ), true, false ) . '> ' . esc_html( $label ) . '</label>'; };
		echo '<h2>' . esc_html__( 'Structured data for other plugins', 'sidcraft-search-boost-suite' ) . '</h2>';
		$edd = function_exists( 'edd_get_download_price' ); $bb = function_exists( 'bbp_get_topic_id' ) || post_type_exists( 'topic' );
		echo $cb( 'edd_schema', __( 'Easy Digital Downloads: product data (price, currency, availability) for each download', 'sidcraft-search-boost-suite' ) ) . $cb( 'edd_noindex', __( 'Easy Digital Downloads: keep the checkout, receipt, failed-payment and purchase-history pages out of search results', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput -- built with esc_html above.
		echo '<p class="description">' . esc_html( $edd ? __( 'Easy Digital Downloads is active.', 'sidcraft-search-boost-suite' ) : __( 'Easy Digital Downloads is not installed here, so these have no effect yet.', 'sidcraft-search-boost-suite' ) ) . '</p>';
		echo $cb( 'bbp_qa', __( 'bbPress: question-and-answer data for forum topics that have replies', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p class="description">' . esc_html( $bb ? __( 'bbPress is active.', 'sidcraft-search-boost-suite' ) : __( 'bbPress is not installed here, so this has no effect yet.', 'sidcraft-search-boost-suite' ) ) . '</p>';
		echo $cb( 'builder_faq', __( 'Page builders (Sidcraft Page Builder, Elementor): FAQ data from FAQ, accordion and toggle elements', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<h2>' . esc_html__( 'Cloaked links', 'sidcraft-search-boost-suite' ) . '</h2><p class="description" style="max-width:860px">' . esc_html__( 'Affiliate links are often hidden behind an address on your own site such as /go/shop, which then redirects elsewhere. They look internal, but they lead to another website. List those folders and the plugin treats the links as external.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo $cb( 'cloak_on', __( 'Mark links in these folders as external', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><textarea name="' . esc_attr( $n ) . '[cloak_prefixes]" rows="4" class="code" style="width:260px">' . esc_textarea( $o['cloak_prefixes'] ) . '</textarea><br><span class="description">' . esc_html__( 'One folder per line, starting with a slash.', 'sidcraft-search-boost-suite' ) . '</span></p>';
		echo '<p>' . esc_html__( 'Add to the link:', 'sidcraft-search-boost-suite' ) . ' <select name="' . esc_attr( $n ) . '[cloak_rel]">'; foreach ( array( 'sponsored' => 'rel="sponsored"', 'nofollow' => 'rel="nofollow"', 'nofollow sponsored' => 'rel="nofollow sponsored"', 'none' => __( 'nothing', 'sidcraft-search-boost-suite' ) ) as $v => $l ) { echo '<option value="' . esc_attr( $v ) . '" ' . selected( $o['cloak_rel'], $v, false ) . '>' . esc_html( $l ) . '</option>'; } echo '</select></p>';
		echo $cb( 'cloak_newtab', __( 'Open them in a new tab (with rel="noopener")', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<h2>' . esc_html__( 'Logo on social images', 'sidcraft-search-boost-suite' ) . '</h2><p class="description" style="max-width:860px">' . esc_html__( 'Puts your logo on the picture people see when a page is shared on Facebook, LinkedIn or X. Your original pictures are not changed; a copy is made once and reused.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo $cb( 'wm_on', __( 'Add my logo to social images', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput
		echo '<p><label>' . esc_html__( 'Logo address (a PNG in your Media Library)', 'sidcraft-search-boost-suite' ) . '<br><input type="url" class="regular-text" name="' . esc_attr( $n ) . '[wm_logo]" value="' . esc_attr( $o['wm_logo'] ) . '" placeholder="' . esc_attr( content_url( '/uploads/logo.png' ) ) . '"></label></p>';
		echo '<p>' . esc_html__( 'Position', 'sidcraft-search-boost-suite' ) . ' <select name="' . esc_attr( $n ) . '[wm_pos]">'; foreach ( array( 'br' => __( 'Bottom right', 'sidcraft-search-boost-suite' ), 'bl' => __( 'Bottom left', 'sidcraft-search-boost-suite' ), 'tr' => __( 'Top right', 'sidcraft-search-boost-suite' ), 'tl' => __( 'Top left', 'sidcraft-search-boost-suite' ), 'c' => __( 'Centre', 'sidcraft-search-boost-suite' ) ) as $v => $l ) { echo '<option value="' . esc_attr( $v ) . '" ' . selected( $o['wm_pos'], $v, false ) . '>' . esc_html( $l ) . '</option>'; } echo '</select> ' . esc_html__( 'Logo width', 'sidcraft-search-boost-suite' ) . ' <input type="number" class="small-text" min="5" max="50" name="' . esc_attr( $n ) . '[wm_size]" value="' . (int) $o['wm_size'] . '">% ' . esc_html( function_exists( 'imagecreatefromstring' ) ? '' : __( '(the PHP image library is missing on this server, so this cannot work)', 'sidcraft-search-boost-suite' ) ) . '</p>';
		submit_button( __( 'Save', 'sidcraft-search-boost-suite' ) ); echo '</form>';

		echo '<h2>' . esc_html__( 'Pillar posts', 'sidcraft-search-boost-suite' ) . '</h2><p class="description" style="max-width:860px">' . esc_html__( 'Tick “This is a pillar page” in the box at the side of the editor for your most important pages. They are marked in the page lists, Link Genius suggests more links to them, and they are listed here with the pages that link to them.', 'sidcraft-search-boost-suite' ) . '</p>';
		$ps = self::pillars();
		if ( ! $ps ) { echo '<p><em>' . esc_html__( 'No pillar pages yet.', 'sidcraft-search-boost-suite' ) . '</em></p>'; }
		else {
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Page', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Pages linking to it', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Links on it (own site, other sites)', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $ps as $p ) {
				$lc = explode( ',', (string) get_post_meta( $p->ID, Sidcraft_RankBoost_Extras::LC, true ) . ',' ); $in = get_post_meta( $p->ID, Sidcraft_RankBoost_Extras::LCIN, true );
				echo '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $p->ID ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a></td><td>' . ( '' === $in ? '?' : '<span style="color:' . ( (int) $in < 3 ? '#b32d2e' : '#00a32a' ) . '">' . (int) $in . '</span>' ) . '</td><td>' . (int) $lc[0] . ' + ' . (int) $lc[1] . '</td><td><a href="' . esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=linkgenius&post=' . $p->ID ) ) . '">' . esc_html__( 'Find pages to link from', 'sidcraft-search-boost-suite' ) . '</a></td></tr>';
			}
			echo '</tbody></table><p class="description">' . esc_html__( 'A pillar page with fewer than 3 incoming links is shown in red. Counts come from Search Boost Suite → More SEO → Count all links now.', 'sidcraft-search-boost-suite' ) . '</p>';
		}

		echo '<h2 id="sbs-psi">' . esc_html__( 'PageSpeed per page', 'sidcraft-search-boost-suite' ) . '</h2><p class="description" style="max-width:860px">' . esc_html__( 'Runs Google PageSpeed Insights for one page and keeps the score and the main timings. The page address is sent to Google. The Chrome UX Report key from the Insights tab is used if you have set one; without a key Google allows only a few tests a day.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( self::NONCE ); echo '<input type="hidden" name="action" value="' . esc_attr( self::NONCE ) . '"><input type="hidden" name="do" value="psi"><select name="post"><option value="">' . esc_html__( 'Choose a page…', 'sidcraft-search-boost-suite' ) . '</option>';
		foreach ( get_posts( array( 'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'posts_per_page' => 150, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true ) ) as $p ) { echo '<option value="' . (int) $p->ID . '">' . esc_html( get_the_title( $p ) ) . '</option>'; }
		echo '</select> <select name="strategy"><option value="mobile">' . esc_html__( 'Mobile', 'sidcraft-search-boost-suite' ) . '</option><option value="desktop">' . esc_html__( 'Desktop', 'sidcraft-search-boost-suite' ) . '</option></select> <button class="button button-primary">' . esc_html__( 'Test this page', 'sidcraft-search-boost-suite' ) . '</button> <span class="description">' . esc_html__( 'Takes up to a minute.', 'sidcraft-search-boost-suite' ) . '</span></form>';
		$rows = get_posts( array( 'post_type' => 'any', 'post_status' => 'publish', 'meta_key' => self::PSI, 'posts_per_page' => 50, 'no_found_rows' => true ) ); // phpcs:ignore WordPress.DB.SlowDBQuery -- a short admin list.
		if ( $rows ) {
			echo '<table class="widefat striped" style="max-width:1000px;margin-top:12px"><thead><tr><th>' . esc_html__( 'Page', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Device', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Score', 'sidcraft-search-boost-suite' ) . '</th><th>LCP</th><th>CLS</th><th>TBT</th><th>FCP</th><th>' . esc_html__( 'Tested', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $p ) { foreach ( (array) get_post_meta( $p->ID, self::PSI, true ) as $dev => $r ) { if ( ! is_array( $r ) ) { continue; } $col = $r['score'] >= 90 ? '#00a32a' : ( $r['score'] >= 50 ? '#996800' : '#b32d2e' ); echo '<tr><td>' . esc_html( get_the_title( $p ) ) . '</td><td>' . esc_html( 'desktop' === $dev ? __( 'Desktop', 'sidcraft-search-boost-suite' ) : __( 'Mobile', 'sidcraft-search-boost-suite' ) ) . '</td><td><strong style="color:' . esc_attr( $col ) . '">' . (int) $r['score'] . '</strong></td><td>' . esc_html( self::ms( $r['lcp'] ) ) . '</td><td>' . esc_html( null === $r['cls'] ? '–' : (string) round( $r['cls'], 3 ) ) . '</td><td>' . esc_html( self::ms( $r['tbt'] ) ) . '</td><td>' . esc_html( self::ms( $r['fcp'] ) ) . '</td><td>' . esc_html( human_time_diff( (int) $r['time'] ) ) . '</td></tr>'; } }
			echo '</tbody></table>';
		}
	}
}
