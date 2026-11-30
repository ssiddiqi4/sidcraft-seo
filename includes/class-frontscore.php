<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Show a page's SEO score on the page itself (off by default): above or below the text, or wherever you put [sidcraft_seo_score]. */
class Sidcraft_RankBoost_FrontScore {

	public static function init() {
		add_shortcode( 'sidcraft_seo_score', array( __CLASS__, 'shortcode' ) );
		add_filter( 'the_content', array( __CLASS__, 'content' ), 40 );
	}

	public static function visible_to_me() { return 'editors' !== Sidcraft_RankBoost_Extras::get( 'fs_who' ) || current_user_can( 'edit_posts' ); }

	/** The score as a small badge, or '' when the page has none yet. */
	public static function badge( $post ) {
		$post = get_post( $post ); if ( ! $post ) { return ''; }
		$raw = get_post_meta( $post->ID, '_sidcraft_rankboost_score', true ); if ( '' === (string) $raw ) { return ''; }
		$s = max( 0, min( 100, (int) $raw ) ); $tpl = (string) Sidcraft_RankBoost_Extras::get( 'fs_text' ); if ( '' === trim( $tpl ) ) { $tpl = 'SEO score: %score%/100'; }
		$col = $s >= 80 ? '#00a32a' : ( $s >= 60 ? '#dba617' : '#d63638' );
		return '<div class="sidcraft-seo-score" style="display:inline-block;margin:8px 0;padding:4px 10px;border-radius:14px;border:1px solid ' . esc_attr( $col ) . ';color:' . esc_attr( $col ) . ';font-size:13px;font-weight:600">' . esc_html( str_replace( '%score%', (string) $s, $tpl ) ) . '</div>';
	}

	public static function shortcode() { return is_singular() && self::visible_to_me() ? self::badge( get_the_ID() ) : ''; }

	public static function content( $html ) {
		$o = Sidcraft_RankBoost_Extras::all(); if ( empty( $o['fs_on'] ) || 'shortcode' === $o['fs_pos'] || ! is_singular() || ! in_the_loop() || ! is_main_query() || ! self::visible_to_me() ) { return $html; }
		$p = get_post(); if ( ! $p || ! in_array( $p->post_type, (array) $o['fs_types'], true ) ) { return $html; }
		$b = self::badge( $p ); if ( '' === $b ) { return $html; }
		return 'before' === $o['fs_pos'] ? $b . $html : $html . $b;
	}
}
