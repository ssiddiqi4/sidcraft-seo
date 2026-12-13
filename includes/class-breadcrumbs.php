<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Visible breadcrumbs: a block, a shortcode [sidcraft_breadcrumbs] and the function sidcraft_rankboost_breadcrumbs(). The same trail feeds the structured data. */
class Sidcraft_RankBoost_Breadcrumbs {
	const OPTION = 'sidcraft_rankboost_bc';

	public static function defaults() { return array( 'sep' => '›', 'home' => '', 'show_home' => 1, 'show_current' => 1, 'prefix' => '', 'style' => 1 ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $o = array();
		$o['sep'] = mb_substr( sanitize_text_field( (string) ( $in['sep'] ?? '›' ) ) ?: '›', 0, 4 ); $o['home'] = sanitize_text_field( (string) ( $in['home'] ?? '' ) ); $o['prefix'] = sanitize_text_field( (string) ( $in['prefix'] ?? '' ) );
		foreach ( array( 'show_home', 'show_current', 'style' ) as $k ) { $o[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		return $o;
	}

	public static function init() {
		add_shortcode( 'sidcraft_breadcrumbs', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'block' ) );
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'graph' ), 15, 2 );
	}

	/** The trail for the current request: array of array( name, url ). The last item is the current page (url may be empty). */
	public static function items() {
		$s = self::all(); $items = array();
		$items[] = array( '' !== $s['home'] ? $s['home'] : __( 'Home', 'sidcraft-search-boost-suite' ), home_url( '/' ) );
		if ( is_front_page() ) { return apply_filters( 'sidcraft_rankboost_breadcrumb_items', $items ); }
		$term_chain = function ( $term ) { $c = array(); while ( $term && ! is_wp_error( $term ) ) { array_unshift( $c, array( $term->name, get_term_link( $term ) ) ); $term = $term->parent ? get_term( $term->parent, $term->taxonomy ) : null; } return $c; };
		if ( is_singular() ) {
			$post = get_queried_object();
			if ( 'post' === $post->post_type && get_option( 'page_for_posts' ) ) { $items[] = array( get_the_title( get_option( 'page_for_posts' ) ), get_permalink( get_option( 'page_for_posts' ) ) ); }
			elseif ( ! in_array( $post->post_type, array( 'post', 'page' ), true ) ) { $pto = get_post_type_object( $post->post_type ); if ( $pto && $pto->has_archive ) { $items[] = array( $pto->labels->name, get_post_type_archive_link( $post->post_type ) ); } }
			if ( is_post_type_hierarchical( $post->post_type ) ) { foreach ( array_reverse( get_post_ancestors( $post ) ) as $a ) { $items[] = array( get_the_title( $a ), get_permalink( $a ) ); } }
			else {
				foreach ( get_object_taxonomies( $post->post_type, 'objects' ) as $tax ) {
					if ( ! $tax->public || ! $tax->hierarchical || 'post_format' === $tax->name ) { continue; }
					$terms = get_the_terms( $post->ID, $tax->name );
					if ( is_array( $terms ) && $terms ) { $deep = $terms[0]; foreach ( $terms as $t ) { if ( count( get_ancestors( $t->term_id, $tax->name ) ) > count( get_ancestors( $deep->term_id, $tax->name ) ) ) { $deep = $t; } } $pr = Sidcraft_RankBoost_Primary::term( $post, $tax->name ); if ( $pr ) { $deep = $pr; } $items = array_merge( $items, $term_chain( $deep ) ); break; }
				}
			}
			$items[] = array( get_the_title( $post ), '' );
		} elseif ( is_category() || is_tag() || is_tax() ) {
			$items = array_merge( $items, $term_chain( get_queried_object() ) ); $last = array_pop( $items ); $items[] = array( $last[0], '' );
		} elseif ( is_author() ) { $u = get_queried_object(); $items[] = array( $u ? $u->display_name : __( 'Author', 'sidcraft-search-boost-suite' ), '' ); }
		elseif ( is_post_type_archive() ) { $o = get_queried_object(); $items[] = array( $o && isset( $o->labels->name ) ? $o->labels->name : __( 'Archive', 'sidcraft-search-boost-suite' ), '' ); }
		elseif ( is_search() ) { /* translators: %s: search words */ $items[] = array( sprintf( __( 'Search results for “%s”', 'sidcraft-search-boost-suite' ), get_search_query() ), '' ); }
		elseif ( is_404() ) { $items[] = array( __( 'Page not found', 'sidcraft-search-boost-suite' ), '' ); }
		elseif ( is_date() ) { $items[] = array( wp_strip_all_tags( get_the_archive_title() ), '' ); }
		elseif ( is_home() ) { $items[] = array( get_the_title( get_option( 'page_for_posts' ) ) ?: __( 'Blog', 'sidcraft-search-boost-suite' ), '' ); }
		return apply_filters( 'sidcraft_rankboost_breadcrumb_items', $items );
	}

	/** HTML of the trail. $args: sep, home, show_home, show_current. */
	public static function render( array $args = array() ) {
		$s = wp_parse_args( $args, self::all() ); $items = self::items();
		if ( ! $s['show_home'] && count( $items ) > 1 ) { array_shift( $items ); }
		if ( ! $s['show_current'] ) { array_pop( $items ); }
		if ( count( $items ) < 1 || ( 1 === count( $items ) && is_front_page() ) ) { return ''; }
		$html = '<nav class="sidcraft-breadcrumbs" aria-label="' . esc_attr__( 'Breadcrumb', 'sidcraft-search-boost-suite' ) . '">' . ( '' !== $s['prefix'] ? '<span class="sbc-prefix">' . esc_html( $s['prefix'] ) . ' </span>' : '' ) . '<ol>';
		$n = count( $items );
		foreach ( $items as $i => $it ) {
			$last = ( $i === $n - 1 );
			$html .= '<li' . ( $last ? ' aria-current="page"' : '' ) . '>' . ( ! $last && '' !== (string) $it[1] ? '<a href="' . esc_url( $it[1] ) . '">' . esc_html( $it[0] ) . '</a>' : '<span>' . esc_html( $it[0] ) . '</span>' ) . ( $last ? '' : '<span class="sbc-sep" aria-hidden="true"> ' . esc_html( $s['sep'] ) . ' </span>' ) . '</li>';
		}
		$html .= '</ol></nav>';
		if ( ! empty( $s['style'] ) ) { self::print_style(); }
		return $html;
	}

	public static function shortcode( $atts ) { $a = shortcode_atts( array( 'sep' => '', 'home' => '', 'prefix' => '' ), $atts, 'sidcraft_breadcrumbs' ); return self::render( array_filter( $a, 'strlen' ) ); }

	/** The block "Breadcrumbs" (server-rendered). */
	public static function block() {
		if ( ! function_exists( 'register_block_type' ) ) { return; }
		wp_register_script( 'sidcraft-sbs-bc-block', plugins_url( 'includes/assets/breadcrumbs-block.js', SIDCRAFT_RANKBOOST_FILE ), array( 'wp-blocks', 'wp-element', 'wp-server-side-render', 'wp-i18n', 'wp-block-editor' ), SIDCRAFT_RANKBOOST_VERSION, true );
		register_block_type( 'sidcraft-search-boost/breadcrumbs', array( 'editor_script' => 'sidcraft-sbs-bc-block', 'render_callback' => function () { return self::render(); }, 'attributes' => new stdClass() ) );
	}

	/** A BreadcrumbList for every kind of page, not only single posts. */
	public static function graph( array $graph, array $c ) {
		if ( is_front_page() || is_404() || is_search() ) { return $graph; }
		foreach ( $graph as $n ) { if ( ( $n['@type'] ?? '' ) === 'BreadcrumbList' ) { return $graph; } }
		$items = self::items(); if ( count( $items ) < 2 ) { return $graph; }
		$list = array(); foreach ( $items as $i => $it ) { $e = array( '@type' => 'ListItem', 'position' => $i + 1, 'name' => wp_strip_all_tags( $it[0] ) ); $u = '' !== (string) $it[1] ? $it[1] : $c['url']; $e['item'] = $u; $list[] = $e; }
		$graph[] = array( '@type' => 'BreadcrumbList', '@id' => $c['url'] . '#breadcrumb', 'itemListElement' => $list );
		return $graph;
	}

	public static function render_settings() {
		$s = self::all(); $n = esc_attr( self::OPTION );
		echo '<h2>' . esc_html__( 'Breadcrumbs', 'sidcraft-search-boost-suite' ) . '</h2><p style="max-width:820px">' . esc_html__( 'Show the trail “Home › Category › Page” on your pages. Add it with the Breadcrumbs block, the shortcode [sidcraft_breadcrumbs], or in a theme with', 'sidcraft-search-boost-suite' ) . ' <code>&lt;?php sidcraft_rankboost_breadcrumbs(); ?&gt;</code>. ' . esc_html__( 'The same trail is always added to the structured data.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_bc_group' );
		echo '<p>' . esc_html__( 'Separator', 'sidcraft-search-boost-suite' ) . ' <input type="text" size="4" name="' . $n . '[sep]" value="' . esc_attr( $s['sep'] ) . '"> &nbsp; ' . esc_html__( 'Home label', 'sidcraft-search-boost-suite' ) . ' <input type="text" name="' . $n . '[home]" value="' . esc_attr( $s['home'] ) . '" placeholder="' . esc_attr__( 'Home', 'sidcraft-search-boost-suite' ) . '"> &nbsp; ' . esc_html__( 'Text before', 'sidcraft-search-boost-suite' ) . ' <input type="text" name="' . $n . '[prefix]" value="' . esc_attr( $s['prefix'] ) . '"></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $n escaped above.
		foreach ( array( 'show_home' => __( 'Show the Home link', 'sidcraft-search-boost-suite' ), 'show_current' => __( 'Show the current page (not a link)', 'sidcraft-search-boost-suite' ), 'style' => __( 'Use the plugin’s simple styling', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<label style="display:block;margin:3px 0"><input type="checkbox" name="' . $n . '[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $s[ $k ] ), true, false ) . '> ' . esc_html( $l ) . '</label>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		submit_button( __( 'Save breadcrumbs', 'sidcraft-search-boost-suite' ) ); echo '</form>';
	}
	/** The small default look, added once through WordPress's style queue (it prints in the footer when the breadcrumbs sit in the content). */
	private static function print_style() {
		if ( wp_style_is( 'sidcraft-sbs-breadcrumbs', 'enqueued' ) ) { return; }
		wp_register_style( 'sidcraft-sbs-breadcrumbs', false, array(), SIDCRAFT_RANKBOOST_VERSION );
		wp_enqueue_style( 'sidcraft-sbs-breadcrumbs' );
		wp_add_inline_style( 'sidcraft-sbs-breadcrumbs', '.sidcraft-breadcrumbs ol{list-style:none;margin:0;padding:0;display:flex;flex-wrap:wrap;font-size:.9em}.sidcraft-breadcrumbs li{display:inline-flex;align-items:center}.sidcraft-breadcrumbs .sbc-sep{opacity:.5;padding:0 .35em}' );
	}

}

/** Template function for themes. */
function sidcraft_rankboost_breadcrumbs( $args = array(), $echo = true ) {
	$html = Sidcraft_RankBoost_Breadcrumbs::render( (array) $args );
	if ( $echo ) { echo wp_kses_post( $html ); return ''; }
	return $html;
}
