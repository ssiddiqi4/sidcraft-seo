<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A readable sitemap page for visitors: [sidcraft_sitemap]. Lists the pages that are open to search engines, grouped by type. */
class Sidcraft_RankBoost_HtmlSitemap {

	public static function init() {
		add_shortcode( 'sidcraft_sitemap', array( __CLASS__, 'shortcode' ) );
		add_action( 'save_post', array( __CLASS__, 'flush' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
	}
	public static function flush() { global $wpdb; $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s", $wpdb->esc_like( '_transient_sidcraft_rankboost_hsm_' ) . '%', $wpdb->esc_like( '_transient_timeout_sidcraft_rankboost_hsm_' ) . '%' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- clears this feature's own cached lists.

	/** [sidcraft_sitemap types="page,post" dates="no" taxonomies="category" limit="500"] */
	public static function shortcode( $atts ) {
		$a = shortcode_atts( array( 'types' => 'page,post', 'dates' => 'no', 'taxonomies' => '', 'limit' => 500 ), $atts, 'sidcraft_sitemap' );
		$key = 'sidcraft_rankboost_hsm_' . md5( wp_json_encode( $a ) ); $hit = get_transient( $key ); if ( is_string( $hit ) ) { return $hit; }
		$types = array_intersect( array_map( 'sanitize_key', explode( ',', (string) $a['types'] ) ), Sidcraft_RankBoost_Util::post_types() ); $limit = max( 1, min( 2000, (int) $a['limit'] ) ); $html = '<div class="sidcraft-html-sitemap">';
		foreach ( $types as $pt ) {
			$o = get_post_type_object( $pt ); if ( ! $o ) { continue; }
			$posts = get_posts( array( 'post_type' => $pt, 'post_status' => 'publish', 'numberposts' => $limit, 'orderby' => $o->hierarchical ? 'menu_order title' : 'date', 'order' => $o->hierarchical ? 'ASC' : 'DESC', 'has_password' => false, 'no_found_rows' => true ) );
			$li = ''; foreach ( $posts as $p ) { if ( in_array( (int) $p->ID, Sidcraft_RankBoost_Store::private_page_ids(), true ) || '1' === (string) get_post_meta( $p->ID, '_sidcraft_rankboost_noindex', true ) || '1' === (string) get_post_meta( $p->ID, '_sidcraft_rankboost_nosite', true ) ) { continue; } $li .= '<li><a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>' . ( 'yes' === $a['dates'] ? ' <small>' . esc_html( get_the_date( '', $p ) ) . '</small>' : '' ) . '</li>'; }
			if ( '' !== $li ) { $html .= '<h2>' . esc_html( $o->labels->name ) . '</h2><ul>' . $li . '</ul>'; }
		}
		foreach ( array_filter( array_map( 'sanitize_key', explode( ',', (string) $a['taxonomies'] ) ) ) as $tx ) {
			$terms = taxonomy_exists( $tx ) ? get_terms( array( 'taxonomy' => $tx, 'hide_empty' => true, 'number' => $limit ) ) : array(); if ( is_wp_error( $terms ) || ! $terms ) { continue; }
			$t = get_taxonomy( $tx ); $html .= '<h2>' . esc_html( $t->labels->name ) . '</h2><ul>'; foreach ( $terms as $term ) { $html .= '<li><a href="' . esc_url( get_term_link( $term ) ) . '">' . esc_html( $term->name ) . '</a></li>'; } $html .= '</ul>';
		}
		$html .= '</div>'; set_transient( $key, $html, 12 * HOUR_IN_SECONDS ); return $html;
	}
}
