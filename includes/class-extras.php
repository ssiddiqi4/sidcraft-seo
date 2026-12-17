<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * More SEO settings: site verification codes, external-link rules, strip the category base, advanced robots rules,
 * extra noindex rules, title capitalisation, extra social tags (Facebook, X, Slack), what happens to the address of a deleted page,
 * keeping a page's "modified" date, link counts, a WordPress dashboard widget, and settings export / import.
 * Everything is off or harmless until you change it.
 */
class Sidcraft_RankBoost_Extras {
	const OPTION = 'sidcraft_rankboost_x';
	const LOCK   = '_sidcraft_rankboost_lock_modified';
	const LC     = '_sidcraft_rankboost_lc';
	const LCIN   = '_sidcraft_rankboost_lc_in';
	const NONCE  = 'sidcraft_rankboost_x';

	public static function defaults() {
		return array(
			'v_google' => '', 'v_bing' => '', 'v_baidu' => '', 'v_yandex' => '', 'v_pinterest' => '', 'v_norton' => '', 'v_custom' => '',
			'ext_nofollow' => 0, 'ext_exclude' => '', 'ext_newtab' => 0, 'img_nofollow' => 0, 'strip_cat' => 0,
			'r_snippet' => '-1', 'r_image' => 'large', 'r_video' => '-1', 'r_noarchive' => 0, 'r_nosnippet' => 0, 'r_noimageindex' => 0,
			'n_empty_tax' => 0, 'n_paged_single' => 0, 'n_password' => 0, 'n_subpages' => 0, 'no_date' => 0,
			'capitalize' => 0, 'tw_card' => 'auto', 'fb_app' => '', 'fb_admin' => '', 'fb_page' => '', 'fb_author' => 0, 'tw_creator' => 0, 'slack' => 0, 'og_article' => 1,
			'on_trash' => 'none', 'lock_on' => 0, 'widget' => 1, 'fs_on' => 0, 'fs_types' => array( 'post', 'page' ), 'fs_pos' => 'after', 'fs_who' => 'all', 'fs_text' => 'SEO score: %score%/100', 'bbp_replies' => 1, 'bp_members_noindex' => 0, 'bp_member_schema' => 1, 'img_alt_fmt' => '', 'img_alt_override' => 0, 'img_title_fmt' => '', 'img_title_override' => 0,
		);
	}
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function get( $k ) { $a = self::all(); return $a[ $k ] ?? null; }

	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $d = self::defaults(); $o = array(); $old = self::all();
		foreach ( array( 'v_google', 'v_bing', 'v_baidu', 'v_yandex', 'v_pinterest', 'v_norton' ) as $k ) {
			$v = trim( (string) ( $in[ $k ] ?? '' ) ); if ( preg_match( '/content\s*=\s*["\']([^"\']+)["\']/i', $v, $m ) ) { $v = $m[1]; } $o[ $k ] = substr( preg_replace( '/[^A-Za-z0-9_\-]/', '', $v ), 0, 120 );
		}
		$o['v_custom'] = self::clean_meta_tags( (string) ( $in['v_custom'] ?? '' ) );
		foreach ( array( 'ext_nofollow', 'ext_newtab', 'img_nofollow', 'strip_cat', 'r_noarchive', 'r_nosnippet', 'r_noimageindex', 'n_empty_tax', 'n_paged_single', 'n_password', 'n_subpages', 'no_date', 'capitalize', 'fb_author', 'tw_creator', 'slack', 'og_article', 'lock_on', 'widget', 'bbp_replies', 'bp_members_noindex', 'bp_member_schema' ) as $k ) { $o[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		$dom = array(); foreach ( preg_split( '/[\s,]+/', (string) ( $in['ext_exclude'] ?? '' ) ) as $x ) { $x = Sidcraft_RankBoost_Util::lower( preg_replace( '#^www\.#i', '', preg_replace( '#^https?://|/.*$#i', '', trim( $x ) ) ) ); if ( preg_match( '/^[a-z0-9\-]+(\.[a-z0-9\-]+)+$/', $x ) && count( $dom ) < 100 ) { $dom[ $x ] = $x; } }
		$o['ext_exclude'] = implode( "\n", $dom );
		$sn = (string) ( $in['r_snippet'] ?? '-1' ); $o['r_snippet'] = ( '-1' === $sn || ctype_digit( $sn ) ) ? $sn : '-1';
		$o['r_image'] = in_array( $in['r_image'] ?? '', array( 'large', 'standard', 'none' ), true ) ? $in['r_image'] : 'large';
		$vd = (string) ( $in['r_video'] ?? '-1' ); $o['r_video'] = ( '-1' === $vd || ctype_digit( $vd ) ) ? $vd : '-1';
		$o['tw_card'] = in_array( $in['tw_card'] ?? '', array( 'auto', 'summary', 'summary_large_image' ), true ) ? $in['tw_card'] : 'auto';
		$o['fb_app'] = preg_replace( '/\D/', '', (string) ( $in['fb_app'] ?? '' ) ); $o['fb_admin'] = preg_replace( '/\D/', '', (string) ( $in['fb_admin'] ?? '' ) );
		$o['fb_page'] = esc_url_raw( trim( (string) ( $in['fb_page'] ?? '' ) ) );
		foreach ( array( 'img_alt_fmt', 'img_title_fmt' ) as $k ) { $o[ $k ] = substr( preg_replace( '/[^A-Za-z0-9%_ \-.,:;()|\/&\x{00C0}-\x{024F}]/u', '', sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ) ), 0, 120 ); }
		foreach ( array( 'img_alt_override', 'img_title_override' ) as $k ) { $o[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		$o['fs_on'] = empty( $in['fs_on'] ) ? 0 : 1; $o['fs_types'] = array_values( array_intersect( (array) ( $in['fs_types'] ?? array() ), Sidcraft_RankBoost_Util::post_types() ) ); $o['fs_pos'] = in_array( $in['fs_pos'] ?? '', array( 'before', 'after', 'shortcode' ), true ) ? $in['fs_pos'] : 'after'; $o['fs_who'] = 'editors' === ( $in['fs_who'] ?? '' ) ? 'editors' : 'all'; $o['fs_text'] = substr( sanitize_text_field( (string) ( $in['fs_text'] ?? 'SEO score: %score%/100' ) ), 0, 60 ) ?: 'SEO score: %score%/100';
		$o['on_trash'] = in_array( $in['on_trash'] ?? '', array( 'none', '410', 'home' ), true ) ? $in['on_trash'] : 'none';
		if ( (int) $o['strip_cat'] !== (int) $old['strip_cat'] ) { delete_option( 'rewrite_rules' ); }
		return $o;
	}

	/**
	 * Verification tags only: each tag is rebuilt from its name (or property) and content. Everything else,
	 * including http-equiv (which could redirect the home page) and charset, is dropped.
	 */
	public static function clean_meta_tags( $raw ) {
		$out = array();
		if ( preg_match_all( '/<meta\b((?:"[^"]*"|\'[^\']*\'|[^\'">])*)>/i', (string) $raw, $m ) ) {
			foreach ( array_slice( $m[1], 0, 20 ) as $attributes ) {
				$a = array();
				foreach ( wp_kses_hair( rtrim( $attributes, " /\t\r\n" ), wp_allowed_protocols() ) as $x ) { $a[ strtolower( $x['name'] ) ] = html_entity_decode( $x['value'], ENT_QUOTES, 'UTF-8' ); }
				if ( isset( $a['http-equiv'] ) || ! isset( $a['content'] ) ) { continue; }
				$key = isset( $a['name'] ) ? 'name' : ( isset( $a['property'] ) ? 'property' : '' );
				if ( '' === $key || ! preg_match( '/^[A-Za-z0-9_.:\-]{1,100}$/', $a[ $key ] ) ) { continue; }
				$out[] = '<meta ' . $key . '="' . esc_attr( $a[ $key ] ) . '" content="' . esc_attr( sanitize_text_field( $a['content'] ) ) . '" />';
			}
		}
		return implode( "\n", $out );
	}

	public static function init() {
		$o = self::all();
		add_action( 'wp_head', array( __CLASS__, 'head_verify' ), 1 );
		add_action( 'wp_head', array( __CLASS__, 'head_social' ), 3 );
		add_filter( 'wp_robots', array( __CLASS__, 'robots' ), 25 );
		add_filter( 'sidcraft_rankboost_current', array( __CLASS__, 'noindex_rules' ), 20 );
		add_filter( 'sidcraft_rankboost_twitter_card', array( __CLASS__, 'card' ), 10, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'no_date' ), 1 );
		if ( $o['capitalize'] ) { add_filter( 'pre_get_document_title', array( __CLASS__, 'capitalize' ), 99 ); }
		if ( $o['ext_nofollow'] || $o['ext_newtab'] || $o['img_nofollow'] ) { add_filter( 'the_content', array( __CLASS__, 'links' ), 98 ); }
		if ( $o['strip_cat'] ) {
			add_filter( 'category_rewrite_rules', array( __CLASS__, 'cat_rules' ) );
			add_filter( 'category_link', array( __CLASS__, 'cat_link' ), 20 );
			add_action( 'template_redirect', array( __CLASS__, 'cat_redirect' ), 2 );
			foreach ( array( 'created_category', 'edited_category', 'delete_category' ) as $h ) { add_action( $h, array( __CLASS__, 'flush_cat' ) ); }
		}
		if ( '' !== $o['img_alt_fmt'] || '' !== $o['img_title_fmt'] ) { add_filter( 'wp_get_attachment_image_attributes', array( __CLASS__, 'img_attrs' ), 30, 2 ); add_filter( 'the_content', array( __CLASS__, 'img_content' ), 100 ); }
		if ( 'none' !== $o['on_trash'] ) { add_action( 'wp_trash_post', array( __CLASS__, 'on_trash' ) ); }
		if ( $o['lock_on'] ) { add_action( 'pre_post_update', array( __CLASS__, 'remember_modified' ), 10, 1 ); add_action( 'save_post', array( __CLASS__, 'restore_modified' ), 99, 1 ); add_action( 'init', function () { foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { add_action( 'rest_after_insert_' . $pt, array( __CLASS__, 'restore_modified_rest' ), 99, 1 ); } }, 30 ); }
		add_action( 'save_post', array( __CLASS__, 'count_links' ), 30, 2 );
		add_action( 'init', array( __CLASS__, 'register' ), 30 );
		if ( $o['widget'] ) { add_action( 'wp_dashboard_setup', array( __CLASS__, 'widget_setup' ) ); }
		add_action( 'admin_post_sidcraft_rankboost_export', array( __CLASS__, 'export' ) );
		add_action( 'admin_post_sidcraft_rankboost_import', array( __CLASS__, 'import' ) );
		add_action( 'wp_ajax_sidcraft_rankboost_lc', array( __CLASS__, 'ajax_lc' ) );
		if ( is_admin() ) {
			add_action( 'init', function () { foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { add_filter( "manage_{$pt}_posts_columns", array( __CLASS__, 'col' ) ); add_action( "manage_{$pt}_posts_custom_column", array( __CLASS__, 'col_cell' ), 10, 2 ); } }, 30 );
		}
	}

	public static function register() {
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) {
			register_post_meta( $pt, self::LOCK, array( 'single' => true, 'type' => 'string', 'show_in_rest' => true, 'default' => '', 'auth_callback' => function () { return current_user_can( 'edit_posts' ); }, 'sanitize_callback' => function ( $v ) { return $v ? '1' : ''; } ) );
		}
	}

	/* ---------- verification and social tags ---------- */

	public static function head_verify() {
		if ( ! is_front_page() && ! is_home() ) { return; }
		$o = self::all(); $map = array( 'v_google' => 'google-site-verification', 'v_bing' => 'msvalidate.01', 'v_baidu' => 'baidu-site-verification', 'v_yandex' => 'yandex-verification', 'v_pinterest' => 'p:domain_verify', 'v_norton' => 'norton-safeweb-site-verification' ); $out = array();
		foreach ( $map as $k => $name ) { if ( '' !== $o[ $k ] ) { $out[] = '<meta name="' . esc_attr( $name ) . '" content="' . esc_attr( $o[ $k ] ) . '" />'; } }
		if ( '' !== $o['v_custom'] ) { $out[] = self::clean_meta_tags( $o['v_custom'] ); }
		if ( $out ) { echo "\n" . implode( "\n", $out ) . "\n"; } // phpcs:ignore WordPress.Security.EscapeOutput -- built with esc_attr or run through wp_kses (meta tags only).
	}

	public static function card( $card, $c ) { $t = self::get( 'tw_card' ); return in_array( $t, array( 'summary', 'summary_large_image' ), true ) ? $t : $card; }

	public static function head_social() {
		if ( is_feed() || is_embed() || is_robots() || ! Sidcraft_RankBoost_Settings::on( 'social_cards' ) ) { return; }
		$o = self::all(); $out = array(); $c = Sidcraft_RankBoost_Meta::current(); $post = $c['post'] ?? null;
		if ( '' !== $o['fb_app'] ) { $out[] = '<meta property="fb:app_id" content="' . esc_attr( $o['fb_app'] ) . '" />'; }
		if ( '' !== $o['fb_admin'] ) { $out[] = '<meta property="fb:admins" content="' . esc_attr( $o['fb_admin'] ) . '" />'; }
		if ( 'article' === ( $c['type'] ?? '' ) && $post ) {
			if ( '' !== $o['fb_page'] ) { $out[] = '<meta property="article:publisher" content="' . esc_url( $o['fb_page'] ) . '" />'; }
			$soc = (array) get_user_meta( $post->post_author, 'sidcraft_rankboost_social', true );
			if ( $o['fb_author'] && ! empty( $soc['facebook'] ) ) { $out[] = '<meta property="article:author" content="' . esc_url( $soc['facebook'] ) . '" />'; }
			if ( $o['tw_creator'] && ! empty( $soc['twitter'] ) && preg_match( '#(?:twitter|x)\.com/@?([A-Za-z0-9_]+)#i', $soc['twitter'], $m ) ) { $out[] = '<meta name="twitter:creator" content="@' . esc_attr( $m[1] ) . '" />'; }
			if ( $o['og_article'] ) {
				$cat = Sidcraft_RankBoost_Primary::term( $post, 'category' ); if ( ! $cat ) { $cs = get_the_category( $post->ID ); $cat = $cs ? $cs[0] : null; } if ( $cat ) { $out[] = '<meta property="article:section" content="' . esc_attr( $cat->name ) . '" />'; }
				$tags = get_the_tags( $post->ID ); if ( $tags ) { foreach ( array_slice( $tags, 0, 6 ) as $t ) { $out[] = '<meta property="article:tag" content="' . esc_attr( $t->name ) . '" />'; } }
			}
			if ( $o['slack'] ) {
				$u = get_userdata( $post->post_author ); $words = Sidcraft_RankBoost_Util::word_count( Sidcraft_RankBoost_Util::post_text( $post ) ); $mins = max( 1, (int) ceil( $words / 220 ) );
				if ( $u ) { $out[] = '<meta name="twitter:label1" content="' . esc_attr__( 'Written by', 'sidcraft-search-boost-suite' ) . '" />'; $out[] = '<meta name="twitter:data1" content="' . esc_attr( $u->display_name ) . '" />'; }
				$out[] = '<meta name="twitter:label2" content="' . esc_attr__( 'Time to read', 'sidcraft-search-boost-suite' ) . '" />';
				$out[] = '<meta name="twitter:data2" content="' . esc_attr( sprintf( /* translators: %d: minutes */ _n( '%d minute', '%d minutes', $mins, 'sidcraft-search-boost-suite' ), $mins ) ) . '" />';
			}
		}
		if ( $out ) { echo implode( "\n", $out ) . "\n"; } // phpcs:ignore WordPress.Security.EscapeOutput -- every value escaped above.
	}

	/* ---------- robots and noindex ---------- */

	public static function robots( $r ) {
		if ( '0' === (string) get_option( 'blog_public' ) ) { return $r; }
		$o = self::all();
		$r['max-snippet'] = (string) $o['r_snippet']; $r['max-image-preview'] = $o['r_image']; $r['max-video-preview'] = (string) $o['r_video'];
		if ( 'none' === $o['r_image'] ) { unset( $r['max-image-preview'] ); $r['max-image-preview'] = 'none'; }
		foreach ( array( 'r_noarchive' => 'noarchive', 'r_nosnippet' => 'nosnippet', 'r_noimageindex' => 'noimageindex' ) as $k => $v ) { if ( $o[ $k ] ) { $r[ $v ] = true; } }
		return $r;
	}

	public static function noindex_rules( $c ) {
		$o = self::all();
		if ( $o['n_empty_tax'] && ( is_category() || is_tag() || is_tax() ) ) { $t = get_queried_object(); if ( $t instanceof WP_Term && 0 === (int) $t->count ) { $c['noindex'] = true; } }
		if ( $o['n_paged_single'] && is_singular() && (int) get_query_var( 'page' ) > 1 ) { $c['noindex'] = true; }
		if ( $o['n_password'] && is_singular() ) { $p = get_queried_object(); if ( $p instanceof WP_Post && '' !== $p->post_password ) { $c['noindex'] = true; } }
		if ( $o['n_subpages'] && ! is_singular() && is_paged() ) { $c['noindex'] = true; }
		return $c;
	}

	public static function no_date() { if ( self::get( 'no_date' ) && is_date() ) { wp_safe_redirect( home_url( '/' ), 301 ); exit; } }

	/* ---------- titles ---------- */

	public static function capitalize( $title ) {
		if ( ! is_string( $title ) || '' === $title ) { return $title; }
		$small = array( 'a', 'an', 'and', 'as', 'at', 'but', 'by', 'for', 'in', 'nor', 'of', 'on', 'or', 'the', 'to', 'up', 'via', 'vs' );
		$w = preg_split( '/(\s+)/u', $title, -1, PREG_SPLIT_DELIM_CAPTURE ); $n = count( $w ); $first = true;
		foreach ( $w as $i => $x ) {
			if ( '' === trim( $x ) || preg_match( '/^[|\-–—:]$/u', $x ) ) { if ( preg_match( '/^[|\-–—:]$/u', $x ) ) { $first = true; } continue; }
			$l = Sidcraft_RankBoost_Util::lower( $x ); $last = ( $i >= $n - 1 );
			if ( preg_match( '/.\p{Lu}|\d|\.|@|\//u', $x ) ) { $first = false; continue; } // acronyms, product codes and addresses keep their form.
			if ( ! $first && ! $last && in_array( $l, $small, true ) ) { $w[ $i ] = $l; } else { $w[ $i ] = Sidcraft_RankBoost_Util::upper_first( $l ); }
			$first = false;
		}
		return implode( '', $w );
	}

	/* ---------- links in content ---------- */

	public static function links( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<a ' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) { return $html; }
		$o = self::all(); $host = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$ex = array_filter( preg_split( '/\s+/', (string) $o['ext_exclude'] ) );
		$p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag( 'a' ) ) {
			$href = (string) $p->get_attribute( 'href' ); if ( '' === $href ) { continue; }
			$rel = Sidcraft_RankBoost_Util::lower( (string) $p->get_attribute( 'rel' ) ); $parts = array_filter( preg_split( '/\s+/', $rel ) );
			$add = array(); $tab = false;
			$h = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( $href, PHP_URL_HOST ) ) );
			$external = preg_match( '#^(https?:)?//#i', $href ) && '' !== $h && $h !== $host && ! self::sub_of( $h, $host );
			if ( $external ) {
				$skip = false; foreach ( $ex as $d ) { if ( $h === $d || self::sub_of( $h, $d ) ) { $skip = true; break; } }
				if ( $o['ext_nofollow'] && ! $skip ) { $add[] = 'nofollow'; }
				if ( $o['ext_newtab'] && ! $skip ) { $tab = true; $add[] = 'noopener'; }
			}
			if ( $o['img_nofollow'] && preg_match( '/\.(jpe?g|png|gif|webp|avif|svg)(\?|#|$)/i', $href ) ) { $add[] = 'nofollow'; }
			if ( $tab ) { $p->set_attribute( 'target', '_blank' ); }
			if ( $add ) { $p->set_attribute( 'rel', implode( ' ', array_values( array_unique( array_merge( $parts, $add ) ) ) ) ); }
		}
		return $p->get_updated_html();
	}
	private static function sub_of( $h, $d ) { return '' !== $d && strlen( $h ) > strlen( $d ) && '.' . $d === substr( $h, -strlen( $d ) - 1 ); }


	/* ---------- image text from a format ---------- */

	/** %title% (the page), %name% (the file name, cleaned), %category%, %sitename%. */
	public static function img_text( $fmt, $src, $page_id ) {
		$name = Sidcraft_RankBoost_Images::alt_from_name( $src, '' ); $post = $page_id ? get_post( $page_id ) : null; $cat = '';
		if ( $post ) { $pc = Sidcraft_RankBoost_Primary::term( $post, 'category' ); if ( $pc ) { $cat = $pc->name; } else { $c = get_the_category( $post->ID ); $cat = $c ? $c[0]->name : ''; } }
		$t = strtr( $fmt, array( '%title%' => $post ? wp_strip_all_tags( get_the_title( $post ) ) : '', '%name%' => $name, '%category%' => $cat, '%sitename%' => Sidcraft_RankBoost_Meta::site_name() ) );
		return trim( preg_replace( '/\s+/u', ' ', $t ) );
	}
	public static function img_attrs( $attr, $att ) {
		$o = self::all(); $src = (string) $att->guid; $page = $att->post_parent ?: ( is_singular() ? get_queried_object_id() : 0 );
		if ( '' !== $o['img_alt_fmt'] && ( $o['img_alt_override'] || '' === trim( (string) ( $attr['alt'] ?? '' ) ) ) ) { $v = self::img_text( $o['img_alt_fmt'], $src, $page ); if ( '' !== $v ) { $attr['alt'] = $v; } }
		if ( '' !== $o['img_title_fmt'] && ( $o['img_title_override'] || '' === trim( (string) ( $attr['title'] ?? '' ) ) ) ) { $v = self::img_text( $o['img_title_fmt'], $src, $page ); if ( '' !== $v ) { $attr['title'] = $v; } }
		return $attr;
	}
	public static function img_content( $html ) {
		if ( ! is_string( $html ) || false === stripos( $html, '<img' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) { return $html; }
		$o = self::all(); $page = is_singular() ? get_queried_object_id() : 0; $p = new WP_HTML_Tag_Processor( $html );
		while ( $p->next_tag( 'img' ) ) {
			if ( in_array( Sidcraft_RankBoost_Util::lower( (string) $p->get_attribute( 'role' ) ), array( 'presentation', 'none' ), true ) || 'true' === (string) $p->get_attribute( 'aria-hidden' ) ) { continue; }
			$src = (string) $p->get_attribute( 'src' ); $alt = (string) $p->get_attribute( 'alt' ); $title = (string) $p->get_attribute( 'title' );
			if ( '' !== $o['img_alt_fmt'] && ( $o['img_alt_override'] || '' === trim( $alt ) ) ) { $v = self::img_text( $o['img_alt_fmt'], $src, $page ); if ( '' !== $v ) { $p->set_attribute( 'alt', $v ); } }
			if ( '' !== $o['img_title_fmt'] && ( $o['img_title_override'] || '' === trim( $title ) ) ) { $v = self::img_text( $o['img_title_fmt'], $src, $page ); if ( '' !== $v ) { $p->set_attribute( 'title', $v ); } }
		}
		return $p->get_updated_html();
	}

	/* ---------- strip the category base ---------- */

	public static function cat_base() { $b = trim( (string) get_option( 'category_base' ), '/' ); return '' !== $b ? $b : 'category'; }
	public static function cat_link( $link ) { return str_replace( '/' . self::cat_base() . '/', '/', $link ); }
	public static function flush_cat() { delete_option( 'rewrite_rules' ); }
	public static function cat_rules( $rules ) {
		$new = array();
		foreach ( get_categories( array( 'hide_empty' => false ) ) as $c ) {
			$path = untrailingslashit( (string) get_category_parents( $c->term_id, false, '/', true ) ); if ( '' === $path || is_wp_error( $path ) ) { continue; }
			$q = preg_quote( $path, '#' );
			$new[ '(' . $q . ')/(?:feed/)?(feed|rdf|rss|rss2|atom)/?$' ] = 'index.php?category_name=$matches[1]&feed=$matches[2]';
			$new[ '(' . $q . ')/page/?([0-9]{1,})/?$' ] = 'index.php?category_name=$matches[1]&paged=$matches[2]';
			$new[ '(' . $q . ')/?$' ] = 'index.php?category_name=$matches[1]';
		}
		return $new;
	}
	/** The old address with the base still works: send it to the new one. */
	public static function cat_redirect() {
		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared and used after esc_url_raw().
		$path = (string) wp_parse_url( $uri, PHP_URL_PATH ); $home = untrailingslashit( (string) wp_parse_url( home_url(), PHP_URL_PATH ) ); $rel = ltrim( substr( $path, strlen( $home ) ), '/' ); $b = self::cat_base() . '/';
		if ( 0 !== strpos( $rel, $b ) ) { return; }
		$rest = substr( $rel, strlen( $b ) ); $slug = strtok( $rest, '/' ); if ( '' === (string) $slug ) { return; }
		$q = (string) wp_parse_url( $uri, PHP_URL_QUERY );
		wp_safe_redirect( esc_url_raw( home_url( '/' . $rest ) . ( '' !== $q ? '?' . $q : '' ) ), 301 ); exit;
	}

	/* ---------- deleted pages ---------- */

	public static function on_trash( $post_id ) {
		$p = get_post( $post_id ); $mode = self::get( 'on_trash' );
		if ( ! $p || 'publish' !== $p->post_status || ! in_array( $p->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { return; }
		$url = get_permalink( $p ); if ( ! $url ) { return; }
		if ( '410' === $mode ) { Sidcraft_RankBoost_Redirects::add( $url, '', 1, 410 ); } elseif ( 'home' === $mode ) { Sidcraft_RankBoost_Redirects::add( $url, home_url( '/' ), 1, 301 ); }
	}

	/* ---------- keep the modified date ---------- */

	private static $mod = array();
	public static function remember_modified( $post_id ) { $p = get_post( $post_id ); if ( $p ) { self::$mod[ $post_id ] = array( $p->post_modified, $p->post_modified_gmt ); } }
	public static function restore_modified( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( self::$mod[ $post_id ] ) || '1' !== (string) get_post_meta( $post_id, self::LOCK, true ) ) { return; }
		global $wpdb; $wpdb->update( $wpdb->posts, array( 'post_modified' => self::$mod[ $post_id ][0], 'post_modified_gmt' => self::$mod[ $post_id ][1] ), array( 'ID' => $post_id ) ); clean_post_cache( $post_id ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- puts back the date the page already had.
	}
	public static function restore_modified_rest( $post ) { if ( $post instanceof WP_Post ) { self::restore_modified( $post->ID ); } }

	/* ---------- link counts ---------- */

	public static function count_links( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! in_array( $post->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { return; }
		$c = self::count_in( (string) $post->post_content ); update_post_meta( $post_id, self::LC, $c[0] . ',' . $c[1] );
	}
	/** array( internal, external ) links in some HTML. */
	public static function count_in( $html ) {
		$host = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) ); $i = 0; $e = 0;
		if ( preg_match_all( '/<a\b[^>]*\shref\s*=\s*["\']([^"\']+)["\']/i', $html, $m ) ) {
			foreach ( $m[1] as $u ) {
				if ( preg_match( '/^(#|mailto:|tel:|javascript:)/i', $u ) ) { continue; }
				if ( preg_match( '#^(https?:)?//#i', $u ) ) { $h = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( $u, PHP_URL_HOST ) ) ); if ( $h === $host ) { $i++; } else { $e++; } } else { $i++; }
			}
		}
		return array( $i, $e );
	}
	public static function col( $cols ) { $cols['sbs_links'] = __( 'Links in / out', 'sidcraft-search-boost-suite' ); return $cols; }
	public static function col_cell( $col, $id ) {
		if ( 'sbs_links' !== $col ) { return; }
		$lc = (string) get_post_meta( $id, self::LC, true ); $in = get_post_meta( $id, self::LCIN, true );
		if ( '' === $lc ) { echo '–'; return; }
		$p = explode( ',', $lc ); echo esc_html( ( '' === $in ? '?' : (int) $in ) . ' / ' . (int) $p[0] . ' + ' . (int) ( $p[1] ?? 0 ) );
	}

	/** Rebuild incoming-link counts in chunks (called from the settings screen). */
	public static function lc_step( $reset ) {
		$key = 'sidcraft_rankboost_lc_state'; $st = get_option( $key );
		if ( $reset || ! is_array( $st ) ) { $ids = get_posts( array( 'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'numberposts' => 5000, 'fields' => 'ids', 'no_found_rows' => true ) ); $st = array( 'ids' => $ids, 'i' => 0, 'in' => array(), 'map' => array() ); foreach ( $ids as $id ) { $u = untrailingslashit( (string) wp_parse_url( get_permalink( $id ), PHP_URL_PATH ) ); if ( '' !== $u ) { $st['map'][ $u ] = $id; } } }
		$n = 0;
		while ( $st['i'] < count( $st['ids'] ) && $n < 60 ) {
			$id = $st['ids'][ $st['i']++ ]; $n++;
			$html = (string) get_post_field( 'post_content', $id ); $c = self::count_in( $html ); update_post_meta( $id, self::LC, $c[0] . ',' . $c[1] );
			if ( preg_match_all( '/<a\b[^>]*\shref\s*=\s*["\']([^"\'#?]+)/i', $html, $m ) ) { $seen = array(); foreach ( $m[1] as $u ) { $path = untrailingslashit( (string) wp_parse_url( $u, PHP_URL_PATH ) ); if ( isset( $st['map'][ $path ] ) && (int) $st['map'][ $path ] !== (int) $id && ! isset( $seen[ $path ] ) ) { $seen[ $path ] = 1; $t = $st['map'][ $path ]; $st['in'][ $t ] = ( $st['in'][ $t ] ?? 0 ) + 1; } } }
		}
		$done = $st['i'] >= count( $st['ids'] );
		if ( $done ) { foreach ( $st['ids'] as $id ) { update_post_meta( $id, self::LCIN, (int) ( $st['in'][ $id ] ?? 0 ) ); } delete_option( $key ); } else { update_option( $key, $st, false ); }
		return array( 'done' => $done, 'total' => count( $st['ids'] ), 'i' => min( $st['i'], count( $st['ids'] ) ) );
	}
	public static function ajax_lc() {
		check_ajax_referer( self::NONCE ); if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 ); }
		wp_send_json_success( self::lc_step( ! empty( $_POST['reset'] ) ) ); // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
	}

	/* ---------- dashboard widget ---------- */

	public static function widget_setup() {
		if ( ! current_user_can( 'edit_posts' ) ) { return; }
		wp_add_dashboard_widget( 'sidcraft_rankboost_widget', __( 'SEO health (Search Boost Suite)', 'sidcraft-search-boost-suite' ), array( __CLASS__, 'widget' ) );
	}
	public static function widget() {
		$s = Sidcraft_RankBoost_Audit::summary( false ); $base = admin_url( 'admin.php?page=sidcraft-search-boost-suite' );
		if ( empty( $s ) || empty( $s['total'] ) ) { echo '<p>' . esc_html__( 'No audit yet.', 'sidcraft-search-boost-suite' ) . ' <a href="' . esc_url( $base ) . '">' . esc_html__( 'Run the first audit', 'sidcraft-search-boost-suite' ) . '</a></p>'; return; }
		echo '<p style="font-size:28px;margin:0"><strong>' . (int) $s['avg'] . '</strong><small>/100</small> <span style="font-size:13px">' . esc_html( sprintf( /* translators: %d: pages checked */ _n( 'average score over %d page', 'average score over %d pages', (int) $s['total'], 'sidcraft-search-boost-suite' ), (int) $s['total'] ) ) . '</span></p>';
		echo '<p>' . esc_html( sprintf( /* translators: %d: pages with problems */ _n( '%d page has problems to fix.', '%d pages have problems to fix.', (int) ( $s['bad'] ?? 0 ), 'sidcraft-search-boost-suite' ), (int) ( $s['bad'] ?? 0 ) ) ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( $base ) . '">' . esc_html__( 'Open Search Boost Suite', 'sidcraft-search-boost-suite' ) . '</a></p>';
	}

	/* ---------- export and import of settings ---------- */

	/** Option name => sanitiser. Secrets (AI and Google keys) are never exported. */
	public static function portable() {
		return array(
			Sidcraft_RankBoost_Settings::OPTION => array( 'Sidcraft_RankBoost_Settings', 'sanitize' ), Sidcraft_RankBoost_Templates::OPTION => array( 'Sidcraft_RankBoost_Templates', 'sanitize' ),
			Sidcraft_RankBoost_SchemaBuilder::SITE => array( 'Sidcraft_RankBoost_SchemaBuilder', 'sanitize_site' ), Sidcraft_RankBoost_Files::OPTION => array( 'Sidcraft_RankBoost_Files', 'sanitize' ),
			Sidcraft_RankBoost_Breadcrumbs::OPTION => array( 'Sidcraft_RankBoost_Breadcrumbs', 'sanitize' ), self::OPTION => array( __CLASS__, 'sanitize' ),
			Sidcraft_RankBoost_LinkGenius::RULES => array( 'Sidcraft_RankBoost_LinkGenius', 'sanitize_rules' ), Sidcraft_RankBoost_Visibility::OPTION => array( 'Sidcraft_RankBoost_Visibility', 'sanitize' ),
			Sidcraft_RankBoost_Locations::OPTION => array( 'Sidcraft_RankBoost_Locations', 'sanitize' ),
		);
	}
	public static function export() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE );
		$out = array( 'plugin' => 'sidcraft-search-boost-suite', 'version' => SIDCRAFT_RANKBOOST_VERSION, 'site' => home_url( '/' ), 'options' => array() );
		foreach ( array_keys( self::portable() ) as $k ) { $v = get_option( $k, null ); if ( null !== $v ) { $out['options'][ $k ] = $v; } }
		nocache_headers(); header( 'Content-Type: application/json; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="search-boost-settings-' . gmdate( 'Y-m-d' ) . '.json"' );
		echo wp_json_encode( $out, JSON_PRETTY_PRINT ); exit; // phpcs:ignore WordPress.Security.EscapeOutput -- a JSON file download.
	}
	/** Apply a decoded export. Returns the number of option groups imported. */
	public static function apply_import( array $j ) {
		if ( 'sidcraft-search-boost-suite' !== ( $j['plugin'] ?? '' ) || ! is_array( $j['options'] ?? null ) ) { return new WP_Error( 'sbs_imp', __( 'That is not a Search Boost Suite settings file.', 'sidcraft-search-boost-suite' ) ); }
		$n = 0; $map = self::portable();
		foreach ( $j['options'] as $k => $v ) { if ( isset( $map[ $k ] ) && is_array( $v ) ) { $clean = call_user_func( $map[ $k ], $v ); if ( is_array( $clean ) ) { update_option( $k, $clean, false ); $n++; } } }
		delete_option( 'rewrite_rules' ); return $n;
	}
	public static function import() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE );
		$msg = __( 'Choose a settings file first.', 'sidcraft-search-boost-suite' );
		if ( ! empty( $_FILES['sbs_file']['tmp_name'] ) && is_uploaded_file( $_FILES['sbs_file']['tmp_name'] ) && (int) ( $_FILES['sbs_file']['size'] ?? 0 ) < 2 * MB_IN_BYTES ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- the temporary path is checked with is_uploaded_file(); the content is decoded and sanitised option by option.
			$raw = file_get_contents( $_FILES['sbs_file']['tmp_name'] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- uploaded file, read once.
			$j = json_decode( (string) $raw, true ); $r = is_array( $j ) ? self::apply_import( $j ) : new WP_Error( 'sbs_imp', __( 'That file could not be read.', 'sidcraft-search-boost-suite' ) );
			/* translators: %d: number of setting groups */
			$msg = is_wp_error( $r ) ? $r->get_error_message() : sprintf( __( 'Imported %d groups of settings.', 'sidcraft-search-boost-suite' ), $r );
		}
		wp_safe_redirect( add_query_arg( 'done', rawurlencode( $msg ), admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=moreseo' ) ) ); exit;
	}

	/* ---------- the screen ---------- */

	public static function render_tab() {
		$o = self::all(); $n = self::OPTION;
		$chk = function ( $k, $label, $help = '' ) use ( $o, $n ) { return '<label style="display:block;margin:4px 0"><input type="checkbox" name="' . esc_attr( $n ) . '[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $o[ $k ] ), true, false ) . '> ' . esc_html( $label ) . '</label>' . ( $help ? '<p class="description" style="margin:0 0 6px 24px">' . esc_html( $help ) . '</p>' : '' ); };
		$txt = function ( $k, $ph = '', $w = 'regular-text' ) use ( $o, $n ) { return '<input type="text" class="' . esc_attr( $w ) . '" name="' . esc_attr( $n ) . '[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $o[ $k ] ) . '" placeholder="' . esc_attr( $ph ) . '">'; };
		$sel = function ( $k, array $opts ) use ( $o, $n ) { $h = '<select name="' . esc_attr( $n ) . '[' . esc_attr( $k ) . ']">'; foreach ( $opts as $v => $l ) { $h .= '<option value="' . esc_attr( (string) $v ) . '" ' . selected( (string) $o[ $k ], (string) $v, false ) . '>' . esc_html( $l ) . '</option>'; } return $h . '</select>'; };
		$row = function ( $label, $html ) { echo '<tr><th style="width:240px">' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; }; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts above.
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_x_group' );
		echo '<h2>' . esc_html__( 'Site verification', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'Paste the code, or the whole tag the service gives you. It is added to the home page only.', 'sidcraft-search-boost-suite' ) . '</p><table class="form-table" role="presentation">';
		foreach ( array( 'v_google' => 'Google Search Console', 'v_bing' => 'Bing Webmaster Tools', 'v_baidu' => 'Baidu', 'v_yandex' => 'Yandex', 'v_pinterest' => 'Pinterest', 'v_norton' => 'Norton Safe Web' ) as $k => $l ) { $row( $l, $txt( $k ) ); }
		$row( __( 'Other meta tags', 'sidcraft-search-boost-suite' ), '<textarea class="large-text code" rows="3" name="' . esc_attr( $n ) . '[v_custom]">' . esc_textarea( $o['v_custom'] ) . '</textarea><p class="description">' . esc_html__( 'Only <meta> tags with a name or property and a content value are kept.', 'sidcraft-search-boost-suite' ) . '</p>' );
		echo '</table><h2>' . esc_html__( 'Links', 'sidcraft-search-boost-suite' ) . '</h2><table class="form-table" role="presentation">';
		$row( __( 'Links to other sites', 'sidcraft-search-boost-suite' ), $chk( 'ext_nofollow', __( 'Add rel="nofollow" to links to other websites', 'sidcraft-search-boost-suite' ) ) . $chk( 'ext_newtab', __( 'Open links to other websites in a new tab', 'sidcraft-search-boost-suite' ), __( 'Adds rel="noopener" too.', 'sidcraft-search-boost-suite' ) ) . '<p>' . esc_html__( 'Never change these websites (one per line):', 'sidcraft-search-boost-suite' ) . '</p><textarea class="regular-text" rows="3" name="' . esc_attr( $n ) . '[ext_exclude]">' . esc_textarea( $o['ext_exclude'] ) . '</textarea>' );
		$row( __( 'Image links', 'sidcraft-search-boost-suite' ), $chk( 'img_nofollow', __( 'Add rel="nofollow" to links that go straight to an image file', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Category address', 'sidcraft-search-boost-suite' ), $chk( 'strip_cat', __( 'Remove the “category” part: /category/news/ becomes /news/', 'sidcraft-search-boost-suite' ), __( 'The old address is sent to the new one. A page with the same slug as a category will lose to the category.', 'sidcraft-search-boost-suite' ) ) );
		echo '</table><h2>' . esc_html__( 'Search results', 'sidcraft-search-boost-suite' ) . '</h2><table class="form-table" role="presentation">';
		$row( __( 'How much search engines may show', 'sidcraft-search-boost-suite' ), esc_html__( 'Text snippet (characters, -1 = no limit):', 'sidcraft-search-boost-suite' ) . ' <input type="text" size="5" name="' . esc_attr( $n ) . '[r_snippet]" value="' . esc_attr( (string) $o['r_snippet'] ) . '"><br>' . esc_html__( 'Image preview:', 'sidcraft-search-boost-suite' ) . ' ' . $sel( 'r_image', array( 'large' => __( 'Large', 'sidcraft-search-boost-suite' ), 'standard' => __( 'Standard', 'sidcraft-search-boost-suite' ), 'none' => __( 'None', 'sidcraft-search-boost-suite' ) ) ) . '<br>' . esc_html__( 'Video preview (seconds, -1 = no limit):', 'sidcraft-search-boost-suite' ) . ' <input type="text" size="5" name="' . esc_attr( $n ) . '[r_video]" value="' . esc_attr( (string) $o['r_video'] ) . '">' );
		$row( __( 'Everywhere', 'sidcraft-search-boost-suite' ), $chk( 'r_noarchive', __( 'noarchive: do not show a cached copy', 'sidcraft-search-boost-suite' ) ) . $chk( 'r_nosnippet', __( 'nosnippet: show no text snippet at all', 'sidcraft-search-boost-suite' ) ) . $chk( 'r_noimageindex', __( 'noimageindex: do not index images', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Keep out of search results', 'sidcraft-search-boost-suite' ), $chk( 'n_empty_tax', __( 'Categories and tags with no posts', 'sidcraft-search-boost-suite' ) ) . $chk( 'n_paged_single', __( 'Page 2, 3… of a long post', 'sidcraft-search-boost-suite' ) ) . $chk( 'n_password', __( 'Password-protected pages', 'sidcraft-search-boost-suite' ) ) . $chk( 'n_subpages', __( 'Page 2, 3… of archives and the blog', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Date archives', 'sidcraft-search-boost-suite' ), $chk( 'no_date', __( 'Turn off date archives (send them to the home page)', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Titles', 'sidcraft-search-boost-suite' ), $chk( 'capitalize', __( 'Capitalise words in page titles (small words like “and”, “of” stay lower case)', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Image text', 'sidcraft-search-boost-suite' ), esc_html__( 'Description (alt) format:', 'sidcraft-search-boost-suite' ) . ' ' . $txt( 'img_alt_fmt', '%name% - %title%' ) . $chk( 'img_alt_override', __( 'Replace descriptions that already exist', 'sidcraft-search-boost-suite' ) ) . esc_html__( 'Title attribute format:', 'sidcraft-search-boost-suite' ) . ' ' . $txt( 'img_title_fmt', '%title%' ) . $chk( 'img_title_override', __( 'Replace titles that already exist', 'sidcraft-search-boost-suite' ), sprintf( /* translators: %s: list of variables */ __( 'Variables: %s. Leave a format empty to keep things as they are.', 'sidcraft-search-boost-suite' ), '%name% (file name), %title% (page title), %category%, %sitename%' ) ) );
		echo '</table><h2>' . esc_html__( 'Social sharing', 'sidcraft-search-boost-suite' ) . '</h2><table class="form-table" role="presentation">';
		$row( __( 'X (Twitter) card', 'sidcraft-search-boost-suite' ), $sel( 'tw_card', array( 'auto' => __( 'Automatic (large when there is an image)', 'sidcraft-search-boost-suite' ), 'summary' => __( 'Small summary', 'sidcraft-search-boost-suite' ), 'summary_large_image' => __( 'Large image', 'sidcraft-search-boost-suite' ) ) ) . $chk( 'tw_creator', __( 'Add the author’s X account as the creator (from their profile)', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Facebook', 'sidcraft-search-boost-suite' ), esc_html__( 'App ID', 'sidcraft-search-boost-suite' ) . ' ' . $txt( 'fb_app', '', 'regular-text' ) . '<br>' . esc_html__( 'Admin ID', 'sidcraft-search-boost-suite' ) . ' ' . $txt( 'fb_admin' ) . '<br>' . esc_html__( 'Page address (article publisher)', 'sidcraft-search-boost-suite' ) . ' ' . $txt( 'fb_page', 'https://www.facebook.com/yourpage' ) . $chk( 'fb_author', __( 'Add the author’s Facebook address on posts (from their profile)', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Article tags', 'sidcraft-search-boost-suite' ), $chk( 'og_article', __( 'Add article:section and article:tag to posts', 'sidcraft-search-boost-suite' ) ) . $chk( 'slack', __( 'Slack: show author and reading time in link previews', 'sidcraft-search-boost-suite' ) ) );
		echo '</table><h2>' . esc_html__( 'Other', 'sidcraft-search-boost-suite' ) . '</h2><table class="form-table" role="presentation">';
		$row( __( 'When a published page is moved to the trash', 'sidcraft-search-boost-suite' ), $sel( 'on_trash', array( 'none' => __( 'Do nothing', 'sidcraft-search-boost-suite' ), '410' => __( 'Tell search engines it is gone (410)', 'sidcraft-search-boost-suite' ), 'home' => __( 'Redirect its address to the home page (301)', 'sidcraft-search-boost-suite' ) ) ) );
		$row( __( 'Keep the modified date', 'sidcraft-search-boost-suite' ), $chk( 'lock_on', __( 'Allow “keep the modified date” on each page (a switch in the editor’s Advanced box)', 'sidcraft-search-boost-suite' ) ) );
		$row( __( 'Forums and communities', 'sidcraft-search-boost-suite' ), $chk( 'bbp_replies', __( 'bbPress: keep single reply pages out of search results', 'sidcraft-search-boost-suite' ), Sidcraft_RankBoost_Integrations::bbpress() ? __( 'bbPress is active.', 'sidcraft-search-boost-suite' ) : __( 'Used only when bbPress is installed.', 'sidcraft-search-boost-suite' ) ) . $chk( 'bp_members_noindex', __( 'BuddyPress: keep member profiles out of search results', 'sidcraft-search-boost-suite' ), Sidcraft_RankBoost_Integrations::buddypress() ? __( 'BuddyPress is active. Private and hidden groups are always kept out.', 'sidcraft-search-boost-suite' ) : __( 'Used only when BuddyPress is installed.', 'sidcraft-search-boost-suite' ) ) . $chk( 'bp_member_schema', __( 'BuddyPress: add profile structured data to member pages', 'sidcraft-search-boost-suite' ) ) );
		$types = ''; foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { $po = get_post_type_object( $pt ); if ( $po ) { $types .= '<label style="margin-right:12px"><input type="checkbox" name="' . esc_attr( $n ) . '[fs_types][]" value="' . esc_attr( $pt ) . '" ' . checked( in_array( $pt, (array) $o['fs_types'], true ), true, false ) . '> ' . esc_html( $po->labels->name ) . '</label>'; } }
		$row( __( 'SEO score on the page', 'sidcraft-search-boost-suite' ), $chk( 'fs_on', __( 'Show a page’s SEO score on the page itself', 'sidcraft-search-boost-suite' ), __( 'Uses the score from the last audit. Pages without a score show nothing. Or place [sidcraft_seo_score] where you want it.', 'sidcraft-search-boost-suite' ) ) . $types . '<p>' . $sel( 'fs_pos', array( 'after' => __( 'Below the text', 'sidcraft-search-boost-suite' ), 'before' => __( 'Above the text', 'sidcraft-search-boost-suite' ), 'shortcode' => __( 'Only where I place the shortcode', 'sidcraft-search-boost-suite' ) ) ) . ' ' . $sel( 'fs_who', array( 'all' => __( 'Everyone sees it', 'sidcraft-search-boost-suite' ), 'editors' => __( 'Only people who can edit', 'sidcraft-search-boost-suite' ) ) ) . ' ' . $txt( 'fs_text', 'SEO score: %score%/100' ) . '</p>' );
		$row( __( 'Dashboard', 'sidcraft-search-boost-suite' ), $chk( 'widget', __( 'Show an SEO health box on the WordPress dashboard', 'sidcraft-search-boost-suite' ) ) );
		echo '</table>'; submit_button(); echo '</form>';
		echo '<h2>' . esc_html__( 'Link counts', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'The page list has a “Links in / out” column: links from other pages to this one, then links on this page to your own pages + to other websites. The count for outgoing links updates when a page is saved; press the button to count everything, including incoming links.', 'sidcraft-search-boost-suite' ) . '</p><p><button type="button" class="button" id="sbs-lc">' . esc_html__( 'Count all links now', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-lc-msg" aria-live="polite"></span></p>';
		wp_add_inline_script( 'sidcraft-sbs-more', 'window.sidcraftMore=' . wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ) ) ) . ';', 'before' );
		echo '<h2>' . esc_html__( 'Export and import settings', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'Move your Search Boost settings to another site. Keys for AI services and Google are never included.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p><a class="button" href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidcraft_rankboost_export' ), self::NONCE ) ) . '">' . esc_html__( 'Download settings file', 'sidcraft-search-boost-suite' ) . '</a></p>';
		echo '<form method="post" enctype="multipart/form-data" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_rankboost_import">'; wp_nonce_field( self::NONCE ); echo '<input type="file" name="sbs_file" accept=".json,application/json"> '; submit_button( __( 'Import settings', 'sidcraft-search-boost-suite' ), 'secondary', 'submit', false ); echo '</form>';
	}
}
