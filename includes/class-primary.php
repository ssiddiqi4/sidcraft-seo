<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Primary category (or other category-like taxonomy) for a post: used by breadcrumbs, structured data, titles and, if you use %category% in your links, the address. */
class Sidcraft_RankBoost_Primary {
	const META = '_sidcraft_rankboost_primary_';
	const NONCE = 'sidcraft_rankboost_primary';

	public static function init() {
		add_action( 'add_meta_boxes', array( __CLASS__, 'boxes' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'post_link_category', array( __CLASS__, 'permalink' ), 10, 3 );
	}

	/** The primary term of a post for a taxonomy, or null when none is chosen (or the choice no longer applies). */
	public static function term( $post, $tax ) {
		$post = get_post( $post ); if ( ! $post ) { return null; }
		$id = (int) get_post_meta( $post->ID, self::META . $tax, true ); if ( ! $id ) { return null; }
		$t = get_term( $id, $tax ); return ( $t instanceof WP_Term && has_term( $t->term_id, $tax, $post ) ) ? $t : null;
	}

	public static function permalink( $cat, $cats, $post ) { $t = self::term( $post, 'category' ); return $t ? $t : $cat; }

	private static function taxes( $pt ) { $o = array(); foreach ( get_object_taxonomies( $pt, 'objects' ) as $t ) { if ( $t->public && $t->hierarchical && 'post_format' !== $t->name ) { $o[ $t->name ] = $t; } } return $o; }

	public static function boxes() {
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { if ( self::taxes( $pt ) ) { add_meta_box( 'sidcraft_rankboost_primary', __( 'Primary category', 'sidcraft-search-boost-suite' ), array( __CLASS__, 'box' ), $pt, 'side', 'low' ); } }
	}

	public static function box( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE . '_n' ); $shown = false;
		foreach ( self::taxes( $post->post_type ) as $tax ) {
			$terms = wp_get_object_terms( $post->ID, $tax->name ); if ( is_wp_error( $terms ) || count( $terms ) < 2 ) { continue; }
			$cur = (int) get_post_meta( $post->ID, self::META . $tax->name, true ); $shown = true;
			echo '<p><label for="sbs-pc-' . esc_attr( $tax->name ) . '"><strong>' . esc_html( $tax->labels->singular_name ) . '</strong></label><br><select id="sbs-pc-' . esc_attr( $tax->name ) . '" name="sidcraft_rankboost_pc[' . esc_attr( $tax->name ) . ']"><option value="0">' . esc_html__( 'Automatic', 'sidcraft-search-boost-suite' ) . '</option>';
			foreach ( $terms as $t ) { echo '<option value="' . (int) $t->term_id . '" ' . selected( $cur, (int) $t->term_id, false ) . '>' . esc_html( $t->name ) . '</option>'; }
			echo '</select></p>';
		}
		echo $shown ? '' : '<p class="description">' . esc_html__( 'Choose two or more categories and save the page. You can then pick the main one here.', 'sidcraft-search-boost-suite' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed strings.
	}

	public static function save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! isset( $_POST[ self::NONCE . '_n' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_n' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		$in = isset( $_POST['sidcraft_rankboost_pc'] ) && is_array( $_POST['sidcraft_rankboost_pc'] ) ? array_map( 'absint', wp_unslash( $_POST['sidcraft_rankboost_pc'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value cast to an integer.
		foreach ( self::taxes( $post->post_type ) as $tax ) {
			$id = (int) ( $in[ $tax->name ] ?? 0 );
			if ( $id && has_term( $id, $tax->name, $post ) ) { update_post_meta( $post_id, self::META . $tax->name, $id ); } else { delete_post_meta( $post_id, self::META . $tax->name ); }
		}
	}
}
