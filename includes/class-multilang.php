<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * hreflang for multilingual sites: reads the translations from Polylang or WPML, or from addresses typed on the page
 * (one per line: "fr-FR | https://example.com/fr/page"). Prints <link rel="alternate" hreflang> and x-default in the head
 * and gives the sitemap the same alternates.
 */
class Sidcraft_RankBoost_Multilang {
	const META = '_sidcraft_rankboost_hreflang';

	public static function init() {
		add_action( 'wp_head', array( __CLASS__, 'head' ), 3 );
	}

	public static function engine() {
		if ( function_exists( 'pll_get_post_translations' ) && function_exists( 'pll_languages_list' ) ) { return 'polylang'; }
		if ( defined( 'ICL_SITEPRESS_VERSION' ) || has_filter( 'wpml_active_languages' ) ) { return 'wpml'; }
		return 'manual';
	}

	/** "fr_FR" or "fr" to the hreflang form "fr-FR" / "fr". */
	public static function code( $s ) { $s = str_replace( '_', '-', trim( (string) $s ) ); return preg_match( '/^[a-z]{2,3}(-[A-Za-z0-9]{2,8})?$/i', $s ) ? $s : ''; }

	/** Language => URL for a post (and the default-language URL), from the active engine. */
	public static function post_alternates( $post_id ) {
		$out = array(); $default = '';
		// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- these are WPML's own public filters and actions, called to read its translations.
		switch ( self::engine() ) {
			case 'polylang':
				$tr = (array) pll_get_post_translations( $post_id ); $locs = function_exists( 'pll_languages_list' ) ? array_combine( (array) pll_languages_list( array( 'fields' => 'slug' ) ), (array) pll_languages_list( array( 'fields' => 'locale' ) ) ) : array();
				foreach ( $tr as $slug => $pid ) { if ( 'publish' !== get_post_status( $pid ) ) { continue; } $c = self::code( $locs[ $slug ] ?? $slug ); if ( '' !== $c ) { $out[ $c ] = get_permalink( $pid ); } }
				if ( function_exists( 'pll_default_language' ) ) { $dl = pll_default_language(); if ( isset( $tr[ $dl ] ) ) { $default = (string) get_permalink( $tr[ $dl ] ); } }
				break;
			case 'wpml':
				$langs = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 1 ) ); $dl = apply_filters( 'wpml_default_language', null );
				foreach ( (array) $langs as $code => $l ) { $pid = apply_filters( 'wpml_object_id', $post_id, get_post_type( $post_id ), false, $code ); if ( ! $pid || 'publish' !== get_post_status( $pid ) ) { continue; } do_action( 'wpml_switch_language', $code ); $u = get_permalink( $pid ); do_action( 'wpml_switch_language', null ); $c = self::code( $l['default_locale'] ?? $code ); if ( '' !== $c && $u ) { $out[ $c ] = $u; if ( $code === $dl ) { $default = $u; } } }
				break;
			default:
				foreach ( preg_split( '/\R/', (string) get_post_meta( $post_id, self::META, true ) ) as $line ) {
					$p = array_map( 'trim', explode( '|', $line, 2 ) ); if ( 2 !== count( $p ) ) { continue; }
					$c = 'x-default' === strtolower( $p[0] ) ? 'x-default' : self::code( $p[0] ); $u = esc_url_raw( $p[1] );
					if ( '' !== $c && '' !== $u ) { 'x-default' === $c ? $default = $u : $out[ $c ] = $u; }
				}
				if ( $out ) { $own = self::code( get_bloginfo( 'language' ) ); if ( '' !== $own && ! isset( $out[ $own ] ) ) { $out[ $own ] = (string) get_permalink( $post_id ); } }
		}
		// phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return array( 'alt' => $out, 'default' => $default );
	}

	public static function head() {
		if ( ! is_singular() || is_front_page() && ! is_singular() ) { return; }
		$post = get_queried_object(); if ( ! $post ) { return; }
		$a = self::post_alternates( $post->ID ); if ( count( $a['alt'] ) < 2 ) { return; }
		$out = array(); foreach ( $a['alt'] as $c => $u ) { $out[] = '<link rel="alternate" hreflang="' . esc_attr( $c ) . '" href="' . esc_url( $u ) . '" />'; }
		if ( '' !== $a['default'] ) { $out[] = '<link rel="alternate" hreflang="x-default" href="' . esc_url( $a['default'] ) . '" />'; }
		echo implode( "\n", $out ) . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- every part escaped above.
	}

	/** <xhtml:link> lines for a sitemap entry. */
	public static function sitemap_links( $post_id ) {
		$a = self::post_alternates( $post_id ); if ( count( $a['alt'] ) < 2 ) { return ''; }
		$x = ''; foreach ( $a['alt'] as $c => $u ) { $x .= '<xhtml:link rel="alternate" hreflang="' . htmlspecialchars( $c, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '" href="' . htmlspecialchars( $u, ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '"/>'; }
		if ( '' !== $a['default'] ) { $x .= '<xhtml:link rel="alternate" hreflang="x-default" href="' . htmlspecialchars( $a['default'], ENT_XML1 | ENT_QUOTES, 'UTF-8' ) . '"/>'; }
		return $x;
	}

	/** Query arguments that make the sitemap list posts of every language. */
	public static function sitemap_query_args() {
		return function_exists( 'pll_get_post_translations' ) ? array( 'lang' => '' ) : array();
	}
}
