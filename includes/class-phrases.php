<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Up to five search phrases per page: the main phrase plus up to four others, each with its own score.
 * The block-editor sidebar runs the same seven checks live in includes/assets/sidebar.js; keep the two in step.
 */
class Sidcraft_RankBoost_Phrases {
	const META  = '_sidcraft_rankboost_extra';
	const EXTRA = 4;

	/** A typed list ("red shoes, trail shoes") as clean lower-case phrases, without repeats or the main phrase. */
	public static function parse( $list, $main = '' ) {
		$out  = array();
		$main = self::norm( $main );
		foreach ( preg_split( '/[,\r\n]+/', (string) $list ) as $p ) {
			$p = self::norm( $p );
			if ( '' !== $p && $p !== $main && ! in_array( $p, $out, true ) ) { $out[] = $p; }
		}
		return array_slice( $out, 0, self::EXTRA );
	}

	private static function norm( $s ) {
		$s = html_entity_decode( wp_strip_all_tags( (string) $s ), ENT_QUOTES, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', Sidcraft_RankBoost_Util::lower( $s ) ) );
	}

	private static function has( $haystack, $needle ) { return false !== Sidcraft_RankBoost_Util::pos( $haystack, $needle ); }

	/** The parts of a page that phrases are looked for in. */
	private static function parts( $post ) {
		$title = Sidcraft_RankBoost_Meta::override( $post->ID, 'title' );
		$desc  = Sidcraft_RankBoost_Meta::override( $post->ID, 'desc' );
		$alts  = array();
		if ( preg_match_all( '#<img\b[^>]*\balt=(["\'])(.*?)\1#is', $post->post_content, $m ) ) { $alts = $m[2]; }
		$data = json_decode( (string) get_post_meta( $post->ID, '_sidsyn_document_data', true ), true ); // Sidcraft Page Builder pages.
		if ( is_array( $data ) ) {
			array_walk_recursive( $data, function ( $v, $k ) use ( &$alts ) { if ( 'alt' === $k && is_string( $v ) ) { $alts[] = $v; } } );
		}
		$thumb = (int) get_post_thumbnail_id( $post );
		if ( $thumb ) { $alts[] = (string) get_post_meta( $thumb, '_wp_attachment_image_alt', true ); }
		$heads = array();
		foreach ( (array) Sidcraft_RankBoost_Util::headings( $post ) as $h ) { if ( $h[0] > 1 ) { $heads[] = $h[1]; } }
		return array(
			'title' => self::norm( '' !== $title ? $title : Sidcraft_RankBoost_Meta::auto_title( $post ) ),
			'desc'  => self::norm( '' !== $desc ? $desc : Sidcraft_RankBoost_Meta::auto_description( $post ) ),
			'slug'  => self::norm( str_replace( '-', ' ', urldecode( (string) $post->post_name ) ) ),
			'intro' => self::norm( Sidcraft_RankBoost_Util::lead_text( $post ) ),
			'heads' => self::norm( implode( ' | ', $heads ) ),
			'text'  => self::norm( Sidcraft_RankBoost_Util::post_text( $post ) ),
			'alts'  => self::norm( implode( ' | ', $alts ) ),
		);
	}

	/** Score one phrase against the parts: 0-100 and the places it is missing from. */
	private static function check( $phrase, array $p ) {
		$labels = array(
			'title' => __( 'SEO title', 'sidcraft-search-boost-suite' ),
			'desc'  => __( 'meta description', 'sidcraft-search-boost-suite' ),
			'slug'  => __( 'web address', 'sidcraft-search-boost-suite' ),
			'intro' => __( 'first paragraph', 'sidcraft-search-boost-suite' ),
			'heads' => __( 'a subheading', 'sidcraft-search-boost-suite' ),
			'text'  => __( 'the text', 'sidcraft-search-boost-suite' ),
			'alts'  => __( 'an image description', 'sidcraft-search-boost-suite' ),
		);
		$missing = array();
		foreach ( $labels as $key => $label ) {
			if ( 'slug' === $key ) {
				$found = true;
				foreach ( explode( ' ', $phrase ) as $w ) { if ( '' !== $w && ! self::has( $p['slug'], $w ) ) { $found = false; } }
			} else {
				$found = self::has( $p[ $key ], $phrase );
			}
			if ( ! $found ) { $missing[] = $label; }
		}
		return array( 'score' => (int) round( ( count( $labels ) - count( $missing ) ) / count( $labels ) * 100 ), 'missing' => $missing );
	}

	/** Every phrase of a page with its score; the main phrase comes first. */
	public static function report( $post ) {
		$post = get_post( $post );
		if ( ! $post ) { return array(); }
		$main  = self::norm( Sidcraft_RankBoost_Meta::focus_for_post( $post->ID ) );
		$list  = array_merge( '' !== $main ? array( $main ) : array(), self::parse( get_post_meta( $post->ID, self::META, true ), $main ) );
		if ( ! $list ) { return array(); }
		$parts = self::parts( $post );
		$out   = array();
		foreach ( $list as $i => $phrase ) { $out[] = array( 'phrase' => $phrase, 'main' => 0 === $i && '' !== $main ) + self::check( $phrase, $parts ); }
		return $out;
	}

	/** Table for the editing-screen box. */
	public static function table( $post ) {
		$rows = self::report( $post );
		if ( ! $rows ) { return ''; }
		$h = '<table class="widefat striped" style="margin-top:8px"><thead><tr><th>' . esc_html__( 'Phrase', 'sidcraft-search-boost-suite' ) . '</th><th style="width:60px">' . esc_html__( 'Score', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Not found in', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$h .= '<tr><td>' . esc_html( $r['phrase'] ) . ( $r['main'] ? ' <em>(' . esc_html__( 'main', 'sidcraft-search-boost-suite' ) . ')</em>' : '' ) . '</td><td>' . (int) $r['score'] . '</td><td>' . esc_html( $r['missing'] ? implode( ', ', $r['missing'] ) : '✔' ) . '</td></tr>';
		}
		return $h . '</tbody></table>';
	}
}
