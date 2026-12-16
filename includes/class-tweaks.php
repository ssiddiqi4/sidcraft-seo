<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Tweaks and loading: the small "switch it off" clean-ups, script loading (defer, delay until the visitor interacts),
 * resource hints, speculative loading, a custom login address and header/body/footer code. Every switch is off until you turn it on.
 */
class Sidcraft_RankBoost_Tweaks {

	const OPTION = 'sidcraft_rankboost_tweaks';
	/** True when this request is for the custom login address. */
	public static $login_ok = false;

	public static function defaults() {
		return array(
			// Clean-ups.
			'no_jqmigrate' => 0, 'no_xmlrpc' => 0, 'no_feeds' => 0, 'no_feed_links' => 0, 'no_pwmeter' => 0, 'blank_favicon' => 0, 'no_selfping' => 0,
			'no_rest_links' => 0, 'rest_loggedout' => 0, 'rest_allow' => "contact-form-7\noembed\nwc/store", 'no_gfonts' => 0, 'no_globalstyles' => 0, 'sep_blockstyles' => 0, 'no_gmaps' => 0,
			'no_comments' => 0, 'no_comment_url' => 0, 'no_revisions' => 0, 'autosave' => 0,
			// WooCommerce.
			'woo_frag' => 0, 'woo_scripts' => 0, 'woo_widgets' => 0, 'woo_status' => 0,
			// Loading.
			'defer_js' => 0, 'defer_jquery' => 0, 'defer_exclude' => '', 'delay_js' => 0, 'delay_match' => "gtag\ngoogletagmanager\ngoogle-analytics\nfbq(\nconnect.facebook.net\nhotjar\nclarity.ms", 'delay_timeout' => 0,
			'lazy_iframes' => 0, 'lazy_video' => 0, 'dns_prefetch' => '', 'preconnect' => '', 'preload' => '', 'spec' => '', 'spec_eager' => 'moderate',
			// Login address and code.
			'login_slug' => '', 'code_head' => '', 'code_body' => '', 'code_footer' => '',
		);
	}

	public static function all() {
		$o = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() );
	}

	private static function lists() { return array( 'rest_allow', 'defer_exclude', 'delay_match', 'dns_prefetch', 'preconnect', 'preload' ); }
	private static function codes() { return array( 'code_head', 'code_body', 'code_footer' ); }

	public static function save( $in ) {
		$old = self::all(); $d = self::defaults(); $o = array();
		foreach ( $d as $k => $def ) {
			$v = isset( $in[ $k ] ) ? $in[ $k ] : null;
			if ( in_array( $k, self::lists(), true ) ) { $o[ $k ] = implode( "\n", array_slice( Sidcraft_RankBoost_Speed::lines( is_string( $v ) ? sanitize_textarea_field( $v ) : '' ), 0, 100 ) ); }
			elseif ( in_array( $k, self::codes(), true ) ) { $o[ $k ] = current_user_can( 'unfiltered_html' ) ? ( is_string( $v ) ? trim( self::without_http_equiv( $v ) ) : '' ) : $old[ $k ]; }
			elseif ( 'autosave' === $k ) { $n = (int) $v; $o[ $k ] = 0 === $n ? 0 : max( 60, min( 3600, $n ) ); }
			elseif ( 'delay_timeout' === $k ) { $o[ $k ] = max( 0, min( 30, (int) $v ) ); }
			elseif ( 'spec' === $k ) { $o[ $k ] = in_array( $v, array( '', 'prefetch', 'prerender' ), true ) ? $v : ''; }
			elseif ( 'spec_eager' === $k ) { $o[ $k ] = in_array( $v, array( 'conservative', 'moderate', 'eager' ), true ) ? $v : 'moderate'; }
			elseif ( 'login_slug' === $k ) { $o[ $k ] = self::clean_slug( is_string( $v ) ? $v : '' ); }
			else { $o[ $k ] = empty( $v ) ? 0 : 1; }
		}
		update_option( self::OPTION, $o, true );
		Sidcraft_RankBoost_Cache::clear_all();
	}

	/** A safe login word: letters, digits and dashes, not a name WordPress already uses. */
	public static function clean_slug( $s ) {
		$s = sanitize_title( $s );
		return in_array( $s, array( 'wp-admin', 'wp-login', 'wp-login-php', 'admin', 'login', 'dashboard', 'wp-content', 'wp-includes', 'wp-json' ), true ) ? '' : $s;
	}

	/* ------------------------------------------------------------------ boot */

	public static function init() {
		$o = self::all();
		// Login address first and always: it must be able to run on every request.
		if ( '' !== $o['login_slug'] && ! defined( 'SIDCRAFT_SBS_LOGIN_OFF' ) ) { self::login_boot( $o['login_slug'] ); }

		if ( $o['no_xmlrpc'] ) { add_filter( 'xmlrpc_enabled', '__return_false' ); add_filter( 'xmlrpc_methods', '__return_empty_array' ); add_filter( 'wp_headers', function ( $h ) { unset( $h['X-Pingback'] ); return $h; } ); }
		if ( $o['no_selfping'] ) { add_action( 'pre_ping', array( __CLASS__, 'self_ping' ) ); }
		if ( $o['no_revisions'] ) { add_filter( 'wp_revisions_to_keep', '__return_zero', 20 ); }
		if ( $o['sep_blockstyles'] ) { add_filter( 'should_load_separate_core_block_assets', '__return_true' ); }
		if ( $o['no_feeds'] ) { add_action( 'template_redirect', array( __CLASS__, 'block_feed' ), 1 ); }
		if ( $o['no_feeds'] || $o['no_feed_links'] ) { remove_action( 'wp_head', 'feed_links', 2 ); remove_action( 'wp_head', 'feed_links_extra', 3 ); }
		if ( $o['no_rest_links'] ) { remove_action( 'wp_head', 'rest_output_link_wp_head' ); remove_action( 'template_redirect', 'rest_output_link_header', 11 ); }
		if ( $o['rest_loggedout'] ) { add_filter( 'rest_pre_dispatch', array( __CLASS__, 'rest_gate' ), 10, 3 ); }
		if ( $o['autosave'] > 0 ) { add_filter( 'block_editor_settings_all', array( __CLASS__, 'autosave_block' ) ); add_action( 'admin_enqueue_scripts', array( __CLASS__, 'autosave_classic' ), 20 ); }
		if ( $o['no_comments'] ) { self::comments_off(); }
		if ( $o['no_comment_url'] ) { add_filter( 'comment_form_default_fields', function ( $f ) { unset( $f['url'] ); return $f; } ); add_filter( 'get_comment_author_url', '__return_empty_string' ); }
		if ( $o['no_globalstyles'] ) { remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles' ); remove_action( 'wp_footer', 'wp_enqueue_global_styles', 1 ); remove_action( 'wp_body_open', 'wp_global_styles_render_svg_filters' ); remove_action( 'wp_enqueue_scripts', 'wp_enqueue_global_styles_css_custom_properties' ); }
		if ( $o['woo_widgets'] ) { add_action( 'widgets_init', array( __CLASS__, 'woo_widgets' ), 99 ); }
		if ( $o['woo_status'] ) { add_action( 'wp_dashboard_setup', function () { remove_meta_box( 'woocommerce_dashboard_status', 'dashboard', 'normal' ); }, 40 ); }
		if ( $o['blank_favicon'] ) { add_action( 'wp_head', array( __CLASS__, 'favicon' ), 1 ); }

		if ( is_admin() ) { return; }
		// Front-end only below.
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'dequeue_scripts' ), 9999 );
		add_action( 'wp_print_scripts', array( __CLASS__, 'dequeue_late' ), 100 );
		if ( $o['no_jqmigrate'] ) { add_action( 'wp_default_scripts', array( __CLASS__, 'jq_migrate' ) ); }
		if ( $o['defer_js'] ) { add_filter( 'script_loader_tag', array( __CLASS__, 'defer_tag' ), 20, 3 ); }
		if ( $o['lazy_iframes'] || $o['lazy_video'] ) { add_filter( 'the_content', array( __CLASS__, 'lazy_media' ), 102 ); }
		if ( '' !== $o['dns_prefetch'] || '' !== $o['preconnect'] ) { add_filter( 'wp_resource_hints', array( __CLASS__, 'hints' ), 10, 2 ); }
		if ( '' !== $o['preload'] ) { add_action( 'wp_head', array( __CLASS__, 'preload' ), 2 ); }
		if ( '' !== $o['spec'] ) { add_filter( 'wp_speculation_rules_configuration', array( __CLASS__, 'spec' ) ); }
		if ( '' !== $o['code_head'] ) { add_action( 'wp_head', function () { self::code( 'code_head' ); }, 99 ); }
		if ( '' !== $o['code_body'] ) { add_action( 'wp_body_open', function () { self::code( 'code_body' ); } ); }
		if ( '' !== $o['code_footer'] ) { add_action( 'wp_footer', function () { self::code( 'code_footer' ); }, 99 ); }
		if ( $o['delay_js'] || $o['no_gfonts'] ) { add_action( 'template_redirect', array( __CLASS__, 'buffer_start' ), 0 ); }
	}

	/** Refresh and other http-equiv tags are never printed: they can silently send visitors to another site. */
	public static function without_http_equiv( $code ) { return (string) preg_replace( '/<meta\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*?\bhttp-equiv\b(?:"[^"]*"|\'[^\']*\'|[^\'">])*>/i', '', (string) $code ); }

	private static function code( $k ) { echo "\n" . self::without_http_equiv( self::all()[ $k ] ) . "\n"; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- code the site owner (unfiltered_html) typed on purpose.

	/* --------------------------------------------------------------- clean-ups */

	public static function self_ping( &$links ) {
		$home = home_url();
		foreach ( $links as $i => $l ) { if ( 0 === strpos( $l, $home ) ) { unset( $links[ $i ] ); } }
	}

	public static function block_feed() {
		if ( ! is_feed() ) { return; }
		$f = get_query_var( 'feed' );
		if ( in_array( $f, array( 'feed', 'rdf', 'rss', 'rss2', 'atom', 'comments-rss2', 'comments-atom' ), true ) ) { wp_safe_redirect( home_url( '/' ), 301 ); exit; }
	}

	public static function rest_gate( $result, $server, $request ) {
		if ( is_user_logged_in() || null !== $result ) { return $result; }
		$route = ltrim( (string) $request->get_route(), '/' );
		foreach ( Sidcraft_RankBoost_Speed::lines( self::all()['rest_allow'] ) as $a ) { $a = trim( $a, '/ ' ); if ( '' !== $a && 0 === strpos( $route, $a ) ) { return $result; } }
		return new WP_Error( 'rest_login_required', __( 'The REST API is only available to logged-in users on this site.', 'sidcraft-search-boost-suite' ), array( 'status' => 401 ) );
	}

	public static function autosave_block( $s ) { $s['autosaveInterval'] = (int) self::all()['autosave']; return $s; }
	public static function autosave_classic() { wp_add_inline_script( 'autosave', 'if(window.autosaveL10n){autosaveL10n.autosaveInterval=' . (int) self::all()['autosave'] . ';}', 'before' ); }

	public static function favicon() { if ( ! has_site_icon() ) { echo '<link rel="icon" href="data:,">' . "\n"; } }

	public static function woo_widgets() {
		if ( ! class_exists( 'WooCommerce' ) ) { return; }
		foreach ( array( 'WC_Widget_Cart', 'WC_Widget_Layered_Nav_Filters', 'WC_Widget_Layered_Nav', 'WC_Widget_Price_Filter', 'WC_Widget_Product_Categories', 'WC_Widget_Product_Search', 'WC_Widget_Product_Tag_Cloud', 'WC_Widget_Products', 'WC_Widget_Recently_Viewed', 'WC_Widget_Top_Rated_Products', 'WC_Widget_Recent_Reviews', 'WC_Widget_Rating_Filter' ) as $w ) { unregister_widget( $w ); }
	}

	public static function jq_migrate( $scripts ) {
		if ( isset( $scripts->registered['jquery'] ) && ! empty( $scripts->registered['jquery']->deps ) ) { $scripts->registered['jquery']->deps = array_diff( $scripts->registered['jquery']->deps, array( 'jquery-migrate' ) ); }
	}

	private static function comments_off() {
		add_filter( 'comments_open', '__return_false', 20 ); add_filter( 'pings_open', '__return_false', 20 ); add_filter( 'comments_array', '__return_empty_array', 20 ); add_filter( 'get_comments_number', '__return_zero', 20 );
		add_action( 'init', function () { foreach ( get_post_types() as $pt ) { if ( post_type_supports( $pt, 'comments' ) ) { remove_post_type_support( $pt, 'comments' ); remove_post_type_support( $pt, 'trackbacks' ); } } }, 100 );
		add_action( 'admin_menu', function () { remove_menu_page( 'edit-comments.php' ); remove_submenu_page( 'options-general.php', 'options-discussion.php' ); }, 999 );
		add_action( 'admin_init', function () { global $pagenow; if ( in_array( $pagenow, array( 'edit-comments.php', 'options-discussion.php' ), true ) ) { wp_safe_redirect( admin_url() ); exit; } remove_meta_box( 'dashboard_recent_comments', 'dashboard', 'normal' ); } );
		add_action( 'admin_bar_menu', function ( $bar ) { $bar->remove_node( 'comments' ); }, 999 );
		add_action( 'wp_before_admin_bar_render', function () { global $wp_admin_bar; if ( $wp_admin_bar ) { $wp_admin_bar->remove_menu( 'comments' ); } } );
		add_action( 'widgets_init', function () { unregister_widget( 'WP_Widget_Recent_Comments' ); } );
		add_filter( 'feed_links_show_comments_feed', '__return_false' );
	}

	/* ----------------------------------------------------- scripts and styles */

	/** Styles and scripts that should not load at all. */
	public static function dequeue_scripts() {
		$o = self::all();
		if ( class_exists( 'WooCommerce' ) ) {
			if ( $o['woo_frag'] && ! ( function_exists( 'is_cart' ) && ( is_cart() || is_checkout() ) ) ) { wp_dequeue_script( 'wc-cart-fragments' ); }
			if ( $o['woo_scripts'] && ! ( function_exists( 'is_woocommerce' ) && ( is_woocommerce() || is_cart() || is_checkout() || is_account_page() ) ) ) {
				foreach ( array( 'woocommerce-general', 'woocommerce-layout', 'woocommerce-smallscreen', 'wc-blocks-style', 'wc-blocks-vendors-style', 'wc-block-style' ) as $h ) { wp_dequeue_style( $h ); }
				foreach ( array( 'woocommerce', 'wc-add-to-cart', 'wc-cart-fragments', 'wc-add-to-cart-variation', 'wc-single-product', 'jquery-blockui', 'js-cookie', 'sourcebuster-js', 'wc-order-attribution' ) as $h ) { wp_dequeue_script( $h ); }
			}
		}
		if ( $o['no_gfonts'] ) { self::drop_matching( wp_styles(), array( 'fonts.googleapis.com', 'fonts.gstatic.com' ) ); }
	}

	/** Scripts printed with the other scripts, after every plugin had its say. */
	public static function dequeue_late() {
		$o = self::all();
		if ( $o['no_gmaps'] ) { self::drop_matching( wp_scripts(), array( 'maps.googleapis.com', 'maps.google.com/maps/api' ) ); }
		if ( $o['no_pwmeter'] && ! ( function_exists( 'is_account_page' ) && ( is_account_page() || is_checkout() ) ) ) { wp_dequeue_script( 'password-strength-meter' ); wp_dequeue_script( 'zxcvbn-async' ); }
	}

	private static function drop_matching( $deps, array $needles ) {
		foreach ( (array) $deps->registered as $h => $d ) {
			$src = is_string( $d->src ) ? $d->src : '';
			foreach ( $needles as $n ) { if ( '' !== $src && false !== strpos( $src, $n ) ) { $deps->dequeue( $h ); break; } }
		}
	}

	/** Add defer to scripts, except those you list (and jQuery unless you ask for it). */
	public static function defer_tag( $tag, $handle, $src ) {
		$o = self::all();
		if ( '' === $src || is_admin() || is_customize_preview() || false !== stripos( $tag, ' defer' ) || false !== stripos( $tag, ' async' ) || false !== stripos( $tag, 'type="module"' ) || false !== stripos( $tag, 'nomodule' ) ) { return $tag; }
		if ( ! $o['defer_jquery'] && in_array( $handle, array( 'jquery', 'jquery-core', 'jquery-migrate' ), true ) ) { return $tag; }
		foreach ( Sidcraft_RankBoost_Speed::lines( $o['defer_exclude'] ) as $x ) { if ( $x === $handle || false !== strpos( $src, $x ) ) { return $tag; } }
		return preg_replace( '/<script\b/i', '<script defer', $tag, 1 );
	}

	public static function lazy_media( $html ) {
		$o = self::all();
		if ( $o['lazy_iframes'] ) { $html = preg_replace_callback( '/<iframe\b[^>]*>/i', function ( $m ) { return preg_match( '/\sloading\s*=/i', $m[0] ) ? $m[0] : preg_replace( '/<iframe\b/i', '<iframe loading="lazy"', $m[0], 1 ); }, $html ); }
		if ( $o['lazy_video'] ) { $html = preg_replace_callback( '/<video\b[^>]*>/i', function ( $m ) { return preg_match( '/\spreload\s*=/i', $m[0] ) ? $m[0] : preg_replace( '/<video\b/i', '<video preload="none"', $m[0], 1 ); }, $html ); }
		return $html;
	}

	/* -------------------------------------------------- hints, preload, rules */

	public static function hints( $urls, $type ) {
		$o = self::all();
		if ( 'dns-prefetch' === $type ) { foreach ( Sidcraft_RankBoost_Speed::lines( $o['dns_prefetch'] ) as $l ) { $urls[] = esc_url_raw( $l ); } }
		if ( 'preconnect' === $type ) {
			foreach ( Sidcraft_RankBoost_Speed::lines( $o['preconnect'] ) as $l ) {
				$cors = (bool) preg_match( '/\s+crossorigin$/i', $l ); $u = esc_url_raw( trim( preg_replace( '/\s+crossorigin$/i', '', $l ) ) );
				if ( '' !== $u ) { $urls[] = $cors ? array( 'href' => $u, 'crossorigin' => 'anonymous' ) : $u; }
			}
		}
		return $urls;
	}

	public static function preload() {
		foreach ( Sidcraft_RankBoost_Speed::lines( self::all()['preload'] ) as $l ) {
			$u = esc_url( $l ); if ( '' === $u ) { continue; }
			$ext = strtolower( pathinfo( (string) wp_parse_url( $l, PHP_URL_PATH ), PATHINFO_EXTENSION ) ); $as = ''; $cors = '';
			if ( 'css' === $ext ) { $as = 'style'; } elseif ( 'js' === $ext ) { $as = 'script'; } elseif ( in_array( $ext, array( 'woff2', 'woff', 'ttf', 'otf' ), true ) ) { $as = 'font'; $cors = ' crossorigin'; } elseif ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg' ), true ) ) { $as = 'image'; }
			if ( '' !== $as ) { echo '<link rel="preload" href="' . $u . '" as="' . esc_attr( $as ) . '"' . $cors . '>' . "\n"; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $u is esc_url(); the rest is fixed text.
		}
	}

	/** WordPress 6.8 and newer: speculative loading (prefetch or prerender the page a visitor is about to open). */
	public static function spec( $c ) {
		$o = self::all();
		return array( 'mode' => $o['spec'], 'eagerness' => $o['spec_eager'] );
	}

	/* --------------------------------------------- delay scripts, strip fonts */

	public static function buffer_start() {
		if ( is_admin() || is_feed() || is_embed() || is_customize_preview() || wp_doing_ajax() || is_user_logged_in() && current_user_can( 'edit_posts' ) || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) { return; }
		if ( isset( $_GET['elementor-preview'] ) || isset( $_GET['fl_builder'] ) || isset( $_GET['et_fb'] ) || isset( $_GET['ct_builder'] ) ) { return; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: skip page-builder previews.
		ob_start( array( __CLASS__, 'buffer' ) );
	}

	public static function buffer( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '</html>' ) ) { return $html; }
		$o = self::all();
		if ( $o['no_gfonts'] ) { $html = (string) preg_replace( '#<link\b[^>]*(?:fonts\.googleapis\.com|fonts\.gstatic\.com)[^>]*>\s*#i', '', $html ); }
		if ( $o['delay_js'] ) { $html = self::delay( $html, Sidcraft_RankBoost_Speed::lines( $o['delay_match'] ), (int) $o['delay_timeout'] ); }
		return $html;
	}

	/** Park the scripts that match your list as text/sbs-delay; a tiny loader runs them in order on the first touch, key or scroll. */
	private static function delay( $html, array $match, $timeout ) {
		if ( ! $match ) { return $html; }
		$n = 0;
		$out = preg_replace_callback( '#<script\b([^>]*)>(.*?)</script>#is', function ( $m ) use ( $match, &$n ) {
			$attrs = $m[1]; $body = $m[2];
			if ( preg_match( '#\btype\s*=\s*["\']([^"\']*)["\']#i', $attrs, $t ) && ! in_array( strtolower( trim( $t[1] ) ), array( 'text/javascript', 'application/javascript', '' ), true ) ) { return $m[0]; } // module, JSON, ld+json, templates.
			if ( false !== stripos( $attrs, 'data-sbs-nodelay' ) || false !== stripos( $m[0], 'sbsDelayGo' ) ) { return $m[0]; }
			$hay = $attrs . ' ' . $body; $hit = false;
			foreach ( $match as $x ) { if ( false !== stripos( $hay, $x ) ) { $hit = true; break; } }
			if ( ! $hit ) { return $m[0]; }
			$n++;
			$attrs = preg_replace( '/\s(type|defer|async)\s*=\s*(["\'])[^"\']*\2/i', '', $attrs ); $attrs = preg_replace( '/\s(defer|async)(?=\s|$)/i', '', $attrs );
			$attrs = preg_replace( '/\ssrc\s*=\s*(["\'])(.*?)\1/i', ' data-sbs-src="$2"', $attrs );
			return '<script type="text/sbs-delay"' . $attrs . '>' . $body . '</script>';
		}, $html );
		if ( null === $out || 0 === $n ) { return $html; }
		$js = '(function(){var d=false,t=' . (int) $timeout . ';function go(){if(d)return;d=true;["mousemove","keydown","touchstart","scroll","wheel","click"].forEach(function(e){removeEventListener(e,go,{passive:true})});var l=[].slice.call(document.querySelectorAll(\'script[type="text/sbs-delay"]\'));(function next(){var s=l.shift();if(!s)return;var n=document.createElement("script");[].forEach.call(s.attributes,function(a){if(a.name==="type")return;if(a.name==="data-sbs-src"){n.src=a.value}else{n.setAttribute(a.name,a.value)}});if(!s.hasAttribute("data-sbs-src")){n.text=s.text;s.parentNode.replaceChild(n,s);next();return}n.onload=n.onerror=next;s.parentNode.replaceChild(n,s)})()}["mousemove","keydown","touchstart","scroll","wheel","click"].forEach(function(e){addEventListener(e,go,{passive:true})});if(t>0)setTimeout(go,t*1000)})();window.sbsDelayGo=1;';
		$tag = '<script data-sbs-nodelay>' . $js . '</script>';
		return false !== stripos( $out, '</body>' ) ? preg_replace( '#</body>#i', $tag . '</body>', $out, 1 ) : $out . $tag;
	}

	/* --------------------------------------------------------- login address */

	private static function login_boot( $slug ) {
		add_action( 'plugins_loaded', function () use ( $slug ) {
			$path = trim( (string) wp_parse_url( isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '', PHP_URL_PATH ), '/' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- parsed as a path only.
			$home = trim( (string) wp_parse_url( home_url(), PHP_URL_PATH ), '/' );
			if ( '' !== $home && 0 === strpos( $path, $home ) ) { $path = trim( substr( $path, strlen( $home ) ), '/' ); }
			self::$login_ok = false;
			if ( $path === $slug ) { self::$login_ok = true; $GLOBALS['pagenow'] = 'wp-login.php'; add_action( 'wp_loaded', array( __CLASS__, 'serve_login' ), 1 ); return; }
			$script = isset( $_SERVER['SCRIPT_NAME'] ) ? basename( sanitize_text_field( wp_unslash( $_SERVER['SCRIPT_NAME'] ) ) ) : '';
			if ( ( 'wp-login.php' === $script || 'wp-login.php' === basename( $path ) ) && ! is_user_logged_in() ) { self::hide( $path ); }
		}, 9999 );
		add_filter( 'site_url', array( __CLASS__, 'rewrite' ), 10, 4 );
		add_filter( 'network_site_url', array( __CLASS__, 'rewrite' ), 10, 3 );
		add_filter( 'wp_redirect', array( __CLASS__, 'rewrite_redirect' ), 10, 1 );
		add_action( 'admin_init', function () { /* logged-out visitors of /wp-admin are sent to the login address through site_url above. */ } );
	}

	/** Answer as a 404 so the old address shows nothing. */
	private static function hide( $path ) {
		// Password-protected posts and a few core actions still post to wp-login.php.
		$act = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only reads the action name.
		if ( in_array( $act, array( 'postpass' ), true ) ) { return; }
		status_header( 404 ); nocache_headers();
		wp_die( esc_html__( 'Not found.', 'sidcraft-search-boost-suite' ), esc_html__( 'Not found', 'sidcraft-search-boost-suite' ), 404 );
	}

	public static function serve_login() {
		global $error, $interim_login, $action, $user_login;
		$user_login = ''; $error = ''; $interim_login = false; $action = isset( $_REQUEST['action'] ) ? sanitize_key( wp_unslash( $_REQUEST['action'] ) ) : 'login'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- wp-login.php does its own checks.
		require_once ABSPATH . 'wp-login.php';
		exit;
	}

	public static function rewrite( $url, $path = '', $scheme = null, $blog = null ) {
		$slug = self::all()['login_slug'];
		if ( '' === $slug || ! is_string( $url ) || false === strpos( $url, 'wp-login.php' ) ) { return $url; }
		return preg_replace( '#/wp-login\.php#', '/' . $slug, $url, 1 );
	}

	public static function rewrite_redirect( $loc ) { return self::rewrite( $loc ); }
}
