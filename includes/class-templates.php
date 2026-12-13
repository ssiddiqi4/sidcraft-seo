<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Search appearance: title and description templates with %%variables%% for every kind of address (post types, taxonomies,
 * authors, archives, search, 404, home), noindex / sitemap switches per kind, and the SEO fields of category, tag and author pages.
 * A template left empty keeps the automatic behaviour. Fields typed by hand on one page, term or author always win.
 */
class Sidcraft_RankBoost_Templates {
	const OPTION = 'sidcraft_rankboost_tpl';

	/* ---------- settings ---------- */

	public static function defaults() { return array( 'title' => array(), 'desc' => array(), 'noindex' => array(), 'nosite' => array() ); }

	public static function all() {
		$o = get_option( self::OPTION, array() );
		return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() );
	}

	/** Every kind of address that can have a template: key => array( label, kind ). */
	public static function contexts() {
		$out = array( 'home' => array( __( 'Home page / blog', 'sidcraft-search-boost-suite' ), 'home' ) );
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { $o = get_post_type_object( $pt ); if ( $o ) { $out[ 'post:' . $pt ] = array( $o->labels->name, 'post' ); } }
		foreach ( get_taxonomies( array( 'public' => true ), 'objects' ) as $t ) { if ( 'post_format' !== $t->name ) { $out[ 'tax:' . $t->name ] = array( $t->labels->name, 'tax' ); } }
		foreach ( get_post_types( array( 'public' => true, 'has_archive' => true ), 'objects' ) as $p ) { $out[ 'archive:' . $p->name ] = array( sprintf( /* translators: %s: post type name */ __( '%s archive', 'sidcraft-search-boost-suite' ), $p->labels->name ), 'archive' ); }
		$out['author'] = array( __( 'Author pages', 'sidcraft-search-boost-suite' ), 'author' );
		$out['date']   = array( __( 'Date archives', 'sidcraft-search-boost-suite' ), 'date' );
		$out['search'] = array( __( 'Search results', 'sidcraft-search-boost-suite' ), 'search' );
		$out['404']    = array( __( 'Page not found', 'sidcraft-search-boost-suite' ), '404' );
		return $out;
	}

	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $out = self::defaults(); $ctx = self::contexts();
		foreach ( array( 'title', 'desc' ) as $f ) {
			foreach ( (array) ( $in[ $f ] ?? array() ) as $k => $v ) {
				$k = (string) $k; if ( ! isset( $ctx[ $k ] ) ) { continue; }
				$v = trim( preg_replace( '/\s+/', ' ', sanitize_text_field( (string) $v ) ) ); if ( '' !== $v ) { $out[ $f ][ $k ] = substr( $v, 0, 300 ); }
			}
		}
		foreach ( array( 'noindex', 'nosite' ) as $f ) { foreach ( (array) ( $in[ $f ] ?? array() ) as $k => $v ) { if ( ! empty( $v ) && isset( $ctx[ (string) $k ] ) ) { $out[ $f ][ (string) $k ] = 1; } } }
		return $out;
	}

	public static function template( $ctx, $field ) { $a = self::all(); return isset( $a[ $field ][ $ctx ] ) ? (string) $a[ $field ][ $ctx ] : ''; }
	public static function flag( $ctx, $field ) { $a = self::all(); return ! empty( $a[ $field ][ $ctx ] ); }

	/* ---------- variables ---------- */

	public static function variables() {
		return array(
			'title' => __( 'Title of the page, term or author', 'sidcraft-search-boost-suite' ), 'sitename' => __( 'Site name', 'sidcraft-search-boost-suite' ), 'sitedesc' => __( 'Site tagline', 'sidcraft-search-boost-suite' ), 'sep' => __( 'Separator', 'sidcraft-search-boost-suite' ),
			'excerpt' => __( 'Automatic description of the page', 'sidcraft-search-boost-suite' ), 'category' => __( 'First category', 'sidcraft-search-boost-suite' ), 'tag' => __( 'First tag', 'sidcraft-search-boost-suite' ), 'date' => __( 'Publish date', 'sidcraft-search-boost-suite' ), 'modified' => __( 'Last modified date', 'sidcraft-search-boost-suite' ),
			'name' => __( 'Author name', 'sidcraft-search-boost-suite' ), 'focuskw' => __( 'Main phrase', 'sidcraft-search-boost-suite' ), 'parent_title' => __( 'Parent page title', 'sidcraft-search-boost-suite' ), 'term_title' => __( 'Category / tag name', 'sidcraft-search-boost-suite' ), 'term_description' => __( 'Category / tag description', 'sidcraft-search-boost-suite' ),
			'price' => __( 'Product price', 'sidcraft-search-boost-suite' ), 'sku' => __( 'Product SKU', 'sidcraft-search-boost-suite' ), 'brand' => __( 'Product brand', 'sidcraft-search-boost-suite' ), 'stock' => __( 'Product stock status', 'sidcraft-search-boost-suite' ),
			'pt_single' => __( 'Post type, singular', 'sidcraft-search-boost-suite' ), 'pt_plural' => __( 'Post type, plural', 'sidcraft-search-boost-suite' ), 'searchphrase' => __( 'What was searched for', 'sidcraft-search-boost-suite' ), 'page' => __( 'Page 2 of 5 (empty on page 1)', 'sidcraft-search-boost-suite' ), 'currentyear' => __( 'Current year', 'sidcraft-search-boost-suite' ), 'id' => __( 'Post ID', 'sidcraft-search-boost-suite' ),
		);
	}

	/** Replace %%variables%% using what $o holds (post, term, user, pt, search). Unknown variables become empty. */
	public static function render( $tpl, array $o = array() ) {
		if ( '' === trim( (string) $tpl ) ) { return ''; }
		$sep = trim( (string) Sidcraft_RankBoost_Settings::get( 'title_sep' ) ) ?: '|';
		$val = function ( $name ) use ( $o, $sep ) {
			$post = $o['post'] ?? null;
			if ( 0 === strpos( $name, 'cf_' ) ) { // %%cf_fieldname%%: a custom field (also works with Advanced Custom Fields).
				$key = substr( $name, 3 ); if ( ! $post || '' === $key || 0 === strpos( $key, '_' ) ) { return ''; }
				$v = get_post_meta( $post->ID, $key, true ); return is_scalar( $v ) ? Sidcraft_RankBoost_Util::clean( wp_strip_all_tags( (string) $v ) ) : '';
			} $term = $o['term'] ?? null; $user = $o['user'] ?? null; $pt = $o['pt'] ?? ( $post ? $post->post_type : '' );
			switch ( $name ) {
				case 'title':    return $post ? Sidcraft_RankBoost_Util::clean( get_the_title( $post ) ) : ( $term ? $term->name : ( $user ? $user->display_name : ( $o['title'] ?? '' ) ) );
				case 'sitename': return Sidcraft_RankBoost_Meta::site_name();
				case 'sitedesc': return trim( wp_strip_all_tags( get_bloginfo( 'description' ) ) );
				case 'sep':      return $sep;
				case 'excerpt':  return $post ? Sidcraft_RankBoost_Meta::auto_description_plain( $post ) : '';
				case 'category': if ( $post ) { $pc = Sidcraft_RankBoost_Primary::term( $post, 'category' ); if ( $pc ) { return $pc->name; } $c = get_the_category( $post->ID ); return $c ? $c[0]->name : ''; } return '';
				case 'tag':      if ( $post ) { $t = get_the_tags( $post->ID ); return $t ? reset( $t )->name : ''; } return '';
				case 'date':     return $post ? get_the_date( '', $post ) : '';
				case 'modified': return $post ? get_the_modified_date( '', $post ) : '';
				case 'name':     $u = $user ?: ( $post ? get_userdata( $post->post_author ) : null ); return $u ? $u->display_name : '';
				case 'focuskw':  return $post ? Sidcraft_RankBoost_Meta::focus_for_post( $post->ID ) : '';
				case 'parent_title': return ( $post && $post->post_parent ) ? Sidcraft_RankBoost_Util::clean( get_the_title( $post->post_parent ) ) : '';
				case 'term_title': return $term ? $term->name : '';
				case 'term_description': return $term ? Sidcraft_RankBoost_Util::clean( wp_strip_all_tags( term_description( $term ) ) ) : '';
				case 'pt_single': $x = $pt ? get_post_type_object( $pt ) : null; return $x ? $x->labels->singular_name : '';
				case 'pt_plural': $x = $pt ? get_post_type_object( $pt ) : null; return $x ? $x->labels->name : '';
				case 'searchphrase': return $o['search'] ?? get_search_query();
				case 'page':     $n = (int) max( 1, get_query_var( 'paged' ), get_query_var( 'page' ) ); global $wp_query; $m = isset( $wp_query->max_num_pages ) ? (int) $wp_query->max_num_pages : 1; /* translators: 1: page number 2: number of pages */ return ( $n > 1 && ! empty( $o['paged'] ) ) ? sprintf( __( 'Page %1$d of %2$d', 'sidcraft-search-boost-suite' ), $n, max( $n, $m ) ) : '';
				case 'currentyear': return gmdate( 'Y' );
				case 'id':       return $post ? (string) $post->ID : '';
				case 'price': case 'sku': case 'brand': case 'stock': return Sidcraft_RankBoost_Store::variable( $name, $post );
			}
			return '';
		};
		$s = preg_replace_callback( '/%%([a-z0-9_\-]+)%%/i', function ( $m ) use ( $val ) { return (string) $val( 0 === stripos( $m[1], 'cf_' ) ? 'cf_' . substr( $m[1], 3 ) : strtolower( $m[1] ) ); }, (string) $tpl );
		$s = preg_replace( '/\s+/', ' ', $s );
		$q = preg_quote( $sep, '/' );
		$s = preg_replace( '/(?:\s*' . $q . '\s*){2,}/u', ' ' . $sep . ' ', $s );          // two separators in a row (an empty variable between them).
		$s = preg_replace( '/^\s*' . $q . '\s*|\s*' . $q . '\s*$/u', '', $s );               // no separator at the start or end.
		return trim( $s );
	}

	/* ---------- pages and posts (used by Meta::auto_title / auto_description) ---------- */

	public static function for_post( $post, $field ) {
		$post = get_post( $post ); if ( ! $post ) { return ''; }
		$tpl = self::template( 'post:' . $post->post_type, $field ); if ( '' === $tpl ) { return ''; }
		$out = self::render( $tpl, array( 'post' => $post ) );
		return 'title' === $field ? Sidcraft_RankBoost_Util::sub( $out, 0, 200 ) : Sidcraft_RankBoost_Util::truncate( $out, 300 );
	}

	/* ---------- hooks ---------- */

	public static function init() {
		add_filter( 'sidcraft_rankboost_current', array( __CLASS__, 'apply' ), 5 );
		add_action( 'update_option_' . self::OPTION, array( 'Sidcraft_RankBoost_Sitemap', 'bump' ) );
		foreach ( get_taxonomies( array( 'public' => true ) ) as $tax ) {
			if ( 'post_format' === $tax ) { continue; }
			add_action( $tax . '_edit_form_fields', array( __CLASS__, 'term_fields' ), 10, 1 );
			add_action( $tax . '_add_form_fields', array( __CLASS__, 'term_fields_new' ), 10, 0 );
			add_action( 'edited_' . $tax, array( __CLASS__, 'term_save' ), 10, 1 );
			add_action( 'created_' . $tax, array( __CLASS__, 'term_save' ), 10, 1 );
		}
		add_action( 'show_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'edit_user_profile', array( __CLASS__, 'user_fields' ) );
		add_action( 'personal_options_update', array( __CLASS__, 'user_save' ) );
		add_action( 'edit_user_profile_update', array( __CLASS__, 'user_save' ) );
	}

	private static function ov( $kind, $id, $key ) {
		$v = 'term' === $kind ? get_term_meta( $id, '_sidcraft_rankboost_' . $key, true ) : get_user_meta( $id, '_sidcraft_rankboost_' . $key, true );
		return trim( (string) $v );
	}

	/** Titles, descriptions and robots for everything that is not a single post: terms, authors, archives, search, 404, date, home. */
	public static function apply( $c ) {
		if ( is_singular() && ! empty( $c['post'] ) ) {
			if ( self::flag( 'post:' . $c['post']->post_type, 'noindex' ) && '' === Sidcraft_RankBoost_Meta::override( $c['post']->ID, 'noindex_off' ) ) { $c['noindex'] = true; }
			return $c;
		}
		$paged = (int) get_query_var( 'paged' ) > 1; $o = array( 'paged' => $paged );
		if ( is_category() || is_tag() || is_tax() ) {
			$term = get_queried_object(); if ( ! $term instanceof WP_Term ) { return $c; }
			$ctx = 'tax:' . $term->taxonomy; $o['term'] = $term;
			$t = self::ov( 'term', $term->term_id, 'title' ); $d = self::ov( 'term', $term->term_id, 'desc' );
			if ( '' === $t ) { $t = self::render( self::template( $ctx, 'title' ), $o ); }
			if ( '' === $d ) { $d = self::render( self::template( $ctx, 'desc' ), $o ); }
			if ( '' !== $t ) { $c['title'] = $t; } if ( '' !== $d ) { $c['desc'] = Sidcraft_RankBoost_Util::truncate( $d, 300 ); }
			if ( self::flag( $ctx, 'noindex' ) || '' !== self::ov( 'term', $term->term_id, 'noindex' ) ) { $c['noindex'] = true; }
			$can = self::ov( 'term', $term->term_id, 'canonical' ); if ( '' !== $can && ! $paged ) { $c['url'] = $can; }
			$img = self::ov( 'term', $term->term_id, 'og_image' ); if ( '' !== $img ) { $c['image'] = array( 'url' => $img, 'w' => 0, 'h' => 0 ); }
		} elseif ( is_author() ) {
			$u = get_queried_object(); if ( ! $u instanceof WP_User ) { return $c; }
			$o['user'] = $u;
			$t = self::ov( 'user', $u->ID, 'title' ); $d = self::ov( 'user', $u->ID, 'desc' );
			if ( '' === $t ) { $t = self::render( self::template( 'author', 'title' ), $o ); }
			if ( '' === $d ) { $d = self::render( self::template( 'author', 'desc' ), $o ); }
			if ( '' !== $t ) { $c['title'] = $t; } if ( '' !== $d ) { $c['desc'] = Sidcraft_RankBoost_Util::truncate( $d, 300 ); }
			if ( self::flag( 'author', 'noindex' ) || '' !== self::ov( 'user', $u->ID, 'noindex' ) ) { $c['noindex'] = true; }
		} elseif ( is_post_type_archive() ) {
			$pt = (string) get_query_var( 'post_type' ); $o['pt'] = $pt; $ctx = 'archive:' . $pt;
			$t = self::render( self::template( $ctx, 'title' ), $o ); $d = self::render( self::template( $ctx, 'desc' ), $o );
			if ( '' !== $t ) { $c['title'] = $t; } if ( '' !== $d ) { $c['desc'] = Sidcraft_RankBoost_Util::truncate( $d, 300 ); }
			if ( self::flag( $ctx, 'noindex' ) ) { $c['noindex'] = true; }
		} elseif ( is_search() ) {
			$o['search'] = get_search_query(); $t = self::render( self::template( 'search', 'title' ), $o ); if ( '' !== $t ) { $c['title'] = $t; }
		} elseif ( is_404() ) {
			$t = self::render( self::template( '404', 'title' ), $o ); if ( '' !== $t ) { $c['title'] = $t; }
		} elseif ( is_date() ) {
			$o['title'] = wp_strip_all_tags( get_the_archive_title() ); $t = self::render( self::template( 'date', 'title' ), $o ); if ( '' !== $t ) { $c['title'] = $t; }
		} elseif ( is_front_page() || is_home() ) {
			$t = self::render( self::template( 'home', 'title' ), $o ); $d = self::render( self::template( 'home', 'desc' ), $o );
			if ( '' !== $t ) { $c['title'] = $t; } if ( '' !== $d ) { $c['desc'] = Sidcraft_RankBoost_Util::truncate( $d, 300 ); }
			if ( self::flag( 'home', 'noindex' ) ) { $c['noindex'] = true; }
		}
		return $c;
	}

	/* ---------- term fields ---------- */

	private static function field_rows( $get ) {
		return array(
			'title' => array( __( 'SEO title', 'sidcraft-search-boost-suite' ), 'text' ), 'desc' => array( __( 'Meta description', 'sidcraft-search-boost-suite' ), 'textarea' ),
			'canonical' => array( __( 'Canonical address', 'sidcraft-search-boost-suite' ), 'url' ), 'og_image' => array( __( 'Social share image URL', 'sidcraft-search-boost-suite' ), 'url' ),
		);
	}

	public static function term_fields( $term ) {
		wp_nonce_field( 'sidcraft_rankboost_term', 'sidcraft_rankboost_term_nonce' );
		echo '<tr class="form-field"><th colspan="2"><h2 style="margin:0">Sidcraft Search Boost Suite</h2></th></tr>';
		foreach ( self::field_rows( null ) as $k => $f ) {
			$v = self::ov( 'term', $term->term_id, $k );
			echo '<tr class="form-field"><th scope="row"><label for="sbs_' . esc_attr( $k ) . '">' . esc_html( $f[0] ) . '</label></th><td>';
			if ( 'textarea' === $f[1] ) { echo '<textarea id="sbs_' . esc_attr( $k ) . '" name="sidcraft_rankboost_' . esc_attr( $k ) . '" rows="3">' . esc_textarea( $v ) . '</textarea>'; }
			else { echo '<input type="' . esc_attr( $f[1] ) . '" id="sbs_' . esc_attr( $k ) . '" name="sidcraft_rankboost_' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">'; }
			echo '</td></tr>';
		}
		echo '<tr class="form-field"><th scope="row">' . esc_html__( 'Search engines', 'sidcraft-search-boost-suite' ) . '</th><td><label><input type="checkbox" name="sidcraft_rankboost_noindex" value="1" ' . checked( '' !== self::ov( 'term', $term->term_id, 'noindex' ), true, false ) . '> ' . esc_html__( 'Keep this page out of search results', 'sidcraft-search-boost-suite' ) . '</label><p class="description">' . esc_html__( 'Leave the other fields empty to keep them automatic.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>';
	}

	public static function term_fields_new() {
		wp_nonce_field( 'sidcraft_rankboost_term', 'sidcraft_rankboost_term_nonce' );
		echo '<div class="form-field"><label for="sbs_title">' . esc_html__( 'SEO title (Search Boost Suite)', 'sidcraft-search-boost-suite' ) . '</label><input type="text" id="sbs_title" name="sidcraft_rankboost_title"></div>';
		echo '<div class="form-field"><label for="sbs_desc">' . esc_html__( 'Meta description (Search Boost Suite)', 'sidcraft-search-boost-suite' ) . '</label><textarea id="sbs_desc" name="sidcraft_rankboost_desc" rows="3"></textarea></div>';
	}

	public static function term_save( $term_id ) {
		if ( ! isset( $_POST['sidcraft_rankboost_term_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sidcraft_rankboost_term_nonce'] ) ), 'sidcraft_rankboost_term' ) || ! current_user_can( 'edit_term', $term_id ) ) { return; }
		foreach ( array( 'title' => 'text', 'desc' => 'text', 'canonical' => 'url', 'og_image' => 'url' ) as $k => $type ) {
			if ( ! isset( $_POST[ 'sidcraft_rankboost_' . $k ] ) ) { continue; }
			$raw = wp_unslash( $_POST[ 'sidcraft_rankboost_' . $k ] ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below by type.
			$v = 'url' === $type ? esc_url_raw( trim( (string) $raw ) ) : sanitize_text_field( (string) $raw );
			if ( '' === $v ) { delete_term_meta( $term_id, '_sidcraft_rankboost_' . $k ); } else { update_term_meta( $term_id, '_sidcraft_rankboost_' . $k, $v ); }
		}
		if ( ! empty( $_POST['sidcraft_rankboost_noindex'] ) ) { update_term_meta( $term_id, '_sidcraft_rankboost_noindex', '1' ); } else { delete_term_meta( $term_id, '_sidcraft_rankboost_noindex' ); }
		if ( class_exists( 'Sidcraft_RankBoost_Sitemap' ) ) { Sidcraft_RankBoost_Sitemap::bump(); }
	}

	/* ---------- author fields ---------- */

	public static function social_fields() {
		return array( 'jobtitle' => __( 'Job title', 'sidcraft-search-boost-suite' ), 'twitter' => 'X (Twitter) URL', 'linkedin' => 'LinkedIn URL', 'facebook' => 'Facebook URL', 'instagram' => 'Instagram URL', 'youtube' => 'YouTube URL', 'github' => 'GitHub URL', 'website' => __( 'Other website or profile', 'sidcraft-search-boost-suite' ), 'wikipedia' => 'Wikipedia / Wikidata URL' );
	}

	public static function user_fields( $user ) {
		if ( ! current_user_can( 'edit_user', $user->ID ) ) { return; }
		wp_nonce_field( 'sidcraft_rankboost_user', 'sidcraft_rankboost_user_nonce' );
		echo '<h2>Sidcraft Search Boost Suite</h2><table class="form-table" role="presentation"><tbody>';
		$rows = array( 'title' => array( __( 'SEO title of the author page', 'sidcraft-search-boost-suite' ), 'text' ), 'desc' => array( __( 'Meta description of the author page', 'sidcraft-search-boost-suite' ), 'text' ) );
		foreach ( $rows as $k => $f ) { echo '<tr><th><label>' . esc_html( $f[0] ) . '</label></th><td><input type="text" class="regular-text" name="sidcraft_rankboost_u_' . esc_attr( $k ) . '" value="' . esc_attr( self::ov( 'user', $user->ID, $k ) ) . '"></td></tr>'; }
		echo '<tr><th>' . esc_html__( 'Search engines', 'sidcraft-search-boost-suite' ) . '</th><td><label><input type="checkbox" name="sidcraft_rankboost_u_noindex" value="1" ' . checked( '' !== self::ov( 'user', $user->ID, 'noindex' ), true, false ) . '> ' . esc_html__( 'Keep my author page out of search results', 'sidcraft-search-boost-suite' ) . '</label></td></tr>';
		$soc = (array) get_user_meta( $user->ID, 'sidcraft_rankboost_social', true );
		foreach ( self::social_fields() as $k => $label ) { echo '<tr><th><label>' . esc_html( $label ) . '</label></th><td><input type="' . ( 'jobtitle' === $k ? 'text' : 'url' ) . '" class="regular-text" name="sidcraft_rankboost_s_' . esc_attr( $k ) . '" value="' . esc_attr( (string) ( $soc[ $k ] ?? '' ) ) . '"></td></tr>'; }
		echo '</tbody></table><p class="description">' . esc_html__( 'These profiles are added to the author’s structured data (Person), which helps search engines and AI assistants recognise who wrote a page.', 'sidcraft-search-boost-suite' ) . '</p>';
	}

	public static function user_save( $uid ) {
		if ( ! isset( $_POST['sidcraft_rankboost_user_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sidcraft_rankboost_user_nonce'] ) ), 'sidcraft_rankboost_user' ) || ! current_user_can( 'edit_user', $uid ) ) { return; }
		foreach ( array( 'title', 'desc' ) as $k ) {
			$v = isset( $_POST[ 'sidcraft_rankboost_u_' . $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ 'sidcraft_rankboost_u_' . $k ] ) ) : '';
			if ( '' === $v ) { delete_user_meta( $uid, '_sidcraft_rankboost_' . $k ); } else { update_user_meta( $uid, '_sidcraft_rankboost_' . $k, $v ); }
		}
		if ( ! empty( $_POST['sidcraft_rankboost_u_noindex'] ) ) { update_user_meta( $uid, '_sidcraft_rankboost_noindex', '1' ); } else { delete_user_meta( $uid, '_sidcraft_rankboost_noindex' ); }
		$soc = array();
		foreach ( self::social_fields() as $k => $label ) {
			$raw = isset( $_POST[ 'sidcraft_rankboost_s_' . $k ] ) ? wp_unslash( $_POST[ 'sidcraft_rankboost_s_' . $k ] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- cleaned below.
			$v = 'jobtitle' === $k ? sanitize_text_field( (string) $raw ) : esc_url_raw( trim( (string) $raw ) );
			if ( '' !== $v ) { $soc[ $k ] = $v; }
		}
		if ( $soc ) { update_user_meta( $uid, 'sidcraft_rankboost_social', $soc ); } else { delete_user_meta( $uid, 'sidcraft_rankboost_social' ); }
	}

	/* ---------- settings screen ---------- */

	public static function render_tab() {
		$a = self::all(); $n = esc_attr( self::OPTION ); $sep = (string) Sidcraft_RankBoost_Settings::get( 'title_sep' );
		echo '<p style="max-width:860px">' . esc_html__( 'Choose how titles and descriptions are built for each kind of page. Leave a box empty to keep the automatic behaviour. A title or description typed on one page, category or author always wins.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p class="description" style="max-width:860px"><strong>' . esc_html__( 'Variables (click to add to the box you last used):', 'sidcraft-search-boost-suite' ) . '</strong> ';
		foreach ( self::variables() as $k => $label ) { echo '<a href="#" class="sbs-var" data-v="%%' . esc_attr( $k ) . '%%" title="' . esc_attr( $label ) . '" style="display:inline-block;margin:2px 6px 2px 0;padding:1px 6px;background:#f0f0f1;border-radius:3px;text-decoration:none"><code>%%' . esc_html( $k ) . '%%</code></a>'; }
		echo '</p>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_tpl_group' );
		echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:170px">' . esc_html__( 'Kind of page', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Title template', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Description template', 'sidcraft-search-boost-suite' ) . '</th><th style="width:90px">' . esc_html__( 'Noindex', 'sidcraft-search-boost-suite' ) . '</th><th style="width:100px">' . esc_html__( 'Not in sitemap', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( self::contexts() as $k => $c ) {
			$ek = esc_attr( $k ); $has_desc = ! in_array( $c[1], array( 'search', '404', 'date' ), true ); $can_map = in_array( $c[1], array( 'post', 'tax', 'author' ), true );
			echo '<tr><td><strong>' . esc_html( $c[0] ) . '</strong><br><span class="description">' . esc_html( $k ) . '</span></td>';
			echo '<td><input type="text" class="large-text sbs-tpl" name="' . $n . '[title][' . $ek . ']" value="' . esc_attr( $a['title'][ $k ] ?? '' ) . '" placeholder="%%title%% %%sep%% %%sitename%%"></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped above.
			echo '<td>' . ( $has_desc ? '<input type="text" class="large-text sbs-tpl" name="' . $n . '[desc][' . $ek . ']" value="' . esc_attr( $a['desc'][ $k ] ?? '' ) . '" placeholder="%%excerpt%%">' : '<span class="description">—</span>' ) . '</td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td><input type="checkbox" name="' . $n . '[noindex][' . $ek . ']" value="1" ' . checked( ! empty( $a['noindex'][ $k ] ), true, false ) . '></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td>' . ( $can_map ? '<input type="checkbox" name="' . $n . '[nosite][' . $ek . ']" value="1" ' . checked( ! empty( $a['nosite'][ $k ] ), true, false ) . '>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		echo '</tbody></table>';
		/* translators: %s: separator character */
		echo '<p class="description">' . esc_html( sprintf( __( 'The separator (currently “%s”) is set under Settings.', 'sidcraft-search-boost-suite' ), $sep ) ) . '</p>';
		submit_button();
		echo '</form>';
		do_action( 'sidcraft_rankboost_appearance_after' );
		Sidcraft_RankBoost_Util::inline_js( 'templates', '(function(){var last=null;document.querySelectorAll(".sbs-tpl").forEach(function(i){i.addEventListener("focus",function(){last=i})});document.querySelectorAll(".sbs-var").forEach(function(a){a.addEventListener("click",function(e){e.preventDefault();var t=last||document.querySelector(".sbs-tpl");if(!t)return;var s=t.selectionStart||t.value.length;t.value=t.value.slice(0,s)+a.dataset.v+t.value.slice(s);t.focus()})})})();' );
	}
}
