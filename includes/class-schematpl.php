<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Schema templates: write structured data once (JSON-LD with variables such as %%title%% and %%url%%) and choose where it appears
 * with display conditions: all pages, one or more content types, pages in a category or tag, single pages, the home page, or addresses
 * that match a pattern. Each template can also have "except" conditions. Everything is checked and cleaned when saved, and the
 * variables are filled in after the JSON is read, so a page title can never break the JSON.
 */
class Sidcraft_RankBoost_SchemaTpl {
	const OPTION = 'sidcraft_rankboost_stpl';
	const NONCE  = 'sidcraft_rankboost_stpl';
	const MAX    = 30;

	public static function kinds() {
		return array( 'all' => __( 'Every page', 'sidcraft-search-boost-suite' ), 'front' => __( 'The home page', 'sidcraft-search-boost-suite' ), 'post_type' => __( 'Content type (slug, e.g. post)', 'sidcraft-search-boost-suite' ), 'term' => __( 'In a category or tag (taxonomy:slug, e.g. category:news)', 'sidcraft-search-boost-suite' ), 'post' => __( 'One page (ID)', 'sidcraft-search-boost-suite' ), 'url' => __( 'Address contains or matches (use * for any text)', 'sidcraft-search-boost-suite' ) );
	}

	public static function all() { $o = get_option( self::OPTION, array() ); return is_array( $o ) ? array_values( $o ) : array(); }

	/** Read and clean what the screen sent. Returns array( templates, problems ). */
	public static function sanitize( $in ) {
		$out = array(); $problems = array(); $kinds = self::kinds();
		foreach ( array_slice( (array) $in, 0, self::MAX ) as $i => $t ) {
			if ( ! is_array( $t ) ) { continue; }
			$name = trim( sanitize_text_field( (string) ( $t['name'] ?? '' ) ) ); if ( '' === $name ) { $name = 'Template ' . ( $i + 1 ); }
			$raw = trim( (string) ( $t['json'] ?? '' ) ); $json = '';
			if ( '' !== $raw ) {
				$j = json_decode( $raw, true );
				if ( ! is_array( $j ) || JSON_ERROR_NONE !== json_last_error() ) { $problems[] = sprintf( /* translators: %s: template name */ __( '“%s”: the JSON is not valid.', 'sidcraft-search-boost-suite' ), $name ); }
				elseif ( strlen( $raw ) > 30000 ) { $problems[] = sprintf( /* translators: %s: template name */ __( '“%s”: too long (30,000 characters at most).', 'sidcraft-search-boost-suite' ), $name ); }
				else {
					$nodes = isset( $j['@graph'] ) ? (array) $j['@graph'] : ( isset( $j['@type'] ) ? array( $j ) : $j ); $keep = array();
					foreach ( $nodes as $n ) { if ( is_array( $n ) && ! empty( $n['@type'] ) ) { unset( $n['@context'] ); $keep[] = $n; } }
					if ( ! $keep ) { $problems[] = sprintf( /* translators: %s: template name */ __( '“%s”: it needs at least one object with an @type.', 'sidcraft-search-boost-suite' ), $name ); }
					else { array_walk_recursive( $keep, function ( &$v ) { if ( is_string( $v ) ) { $v = wp_strip_all_tags( $v ); } } ); $json = wp_json_encode( $keep, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ); }
				}
			}
			$cond = function ( $list ) use ( $kinds ) { $o = array(); foreach ( array_slice( (array) $list, 0, 20 ) as $c ) { $k = isset( $c['kind'] ) ? sanitize_key( $c['kind'] ) : ''; if ( ! isset( $kinds[ $k ] ) ) { continue; } $v = trim( sanitize_text_field( (string) ( $c['value'] ?? '' ) ) ); if ( ! in_array( $k, array( 'all', 'front' ), true ) && '' === $v ) { continue; } $o[] = array( 'kind' => $k, 'value' => Sidcraft_RankBoost_Util::sub( $v, 0, 191 ) ); } return $o; };
			// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- "exclude" is a key of this plugin's own template data, not a query parameter.
			$out[] = array( 'id' => substr( preg_replace( '/[^a-z0-9]/', '', strtolower( (string) ( $t['id'] ?? '' ) ) ) ?: wp_generate_password( 6, false ), 0, 12 ), 'name' => $name, 'on' => empty( $t['on'] ) ? 0 : 1, 'json' => $json, 'include' => $cond( $t['include'] ?? array() ), 'exclude' => $cond( $t['exclude'] ?? array() ) );
		}
		return array( $out, $problems );
	}

	public static function init() {
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'graph' ), 30, 2 );
		add_action( 'wp_ajax_sidcraft_rankboost_stpl', array( __CLASS__, 'ajax' ) );
	}

	/* ---------- who sees it ---------- */

	/** What the current request is, for the conditions. */
	public static function subject_now() {
		$p = is_singular() ? get_queried_object() : null; $uri = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only the path is compared.
		$term = ( is_category() || is_tag() || is_tax() ) ? get_queried_object() : null;
		return array( 'post' => $p instanceof WP_Post ? $p : null, 'front' => is_front_page() || is_home(), 'path' => $uri, 'term' => $term instanceof WP_Term ? $term : null );
	}
	public static function subject_post( $post ) { return array( 'post' => $post, 'front' => false, 'path' => (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH ), 'term' => null ); }

	private static function one( array $c, array $s ) {
		$v = (string) $c['value'];
		switch ( $c['kind'] ) {
			case 'all': return true;
			case 'front': return ! empty( $s['front'] );
			case 'post_type': return $s['post'] && in_array( $s['post']->post_type, array_map( 'trim', explode( ',', $v ) ), true );
			case 'post': return $s['post'] && in_array( (int) $s['post']->ID, array_map( 'intval', explode( ',', $v ) ), true );
			case 'term':
				foreach ( array_map( 'trim', explode( ',', $v ) ) as $x ) {
					$p = explode( ':', $x, 2 ); if ( 2 !== count( $p ) ) { continue; }
					if ( $s['post'] && has_term( is_numeric( $p[1] ) ? (int) $p[1] : $p[1], $p[0], $s['post'] ) ) { return true; }
					if ( $s['term'] && $s['term']->taxonomy === $p[0] && ( (string) $s['term']->slug === $p[1] || (string) $s['term']->term_id === $p[1] ) ) { return true; }
				}
				return false;
			case 'url':
				$path = (string) $s['path'];
				if ( false !== strpos( $v, '*' ) ) { return (bool) preg_match( '#^' . str_replace( '\*', '.*', preg_quote( $v, '#' ) ) . '$#i', $path ); }
				return false !== stripos( $path, $v );
		}
		return false;
	}
	/** Shown when it matches an "include" condition (or has none, meaning every page) and no "except" condition. */
	public static function shows( array $t, array $s ) {
		foreach ( (array) $t['exclude'] as $c ) { if ( self::one( $c, $s ) ) { return false; } }
		if ( empty( $t['include'] ) ) { return true; }
		foreach ( (array) $t['include'] as $c ) { if ( self::one( $c, $s ) ) { return true; } }
		return false;
	}

	/* ---------- variables ---------- */

	private static function value( $name, array $s, $url ) {
		$post = $s['post'];
		switch ( $name ) {
			case 'url': return $url;
			case 'home': return home_url( '/' );
			case 'sitename': return Sidcraft_RankBoost_Meta::site_name();
			case 'image': $i = $post ? Sidcraft_RankBoost_Util::post_image( $post ) : null; return ! empty( $i['url'] ) ? $i['url'] : '';
			case 'date_iso': return $post ? get_the_date( 'c', $post ) : '';
			case 'modified_iso': return $post ? get_the_modified_date( 'c', $post ) : '';
			case 'author_url': return $post ? get_author_posts_url( $post->post_author ) : '';
			case 'words': return $post ? (string) Sidcraft_RankBoost_Util::word_count( Sidcraft_RankBoost_Util::post_text( $post ) ) : '';
			case 'title': if ( ! $post && $s['term'] ) { return $s['term']->name; } break;
		}
		return Sidcraft_RankBoost_Templates::render( '%%' . $name . '%%', array( 'post' => $post, 'term' => $s['term'] ) );
	}
	private static function fill( $node, array $s, $url ) {
		if ( is_array( $node ) ) { foreach ( $node as $k => $v ) { $node[ $k ] = self::fill( $v, $s, $url ); } return $node; }
		if ( ! is_string( $node ) || false === strpos( $node, '%%' ) ) { return $node; }
		return preg_replace_callback( '/%%([a-zA-Z0-9_\-]+)%%/', function ( $m ) use ( $s, $url ) { return (string) self::value( 0 === stripos( $m[1], 'cf_' ) ? 'cf_' . substr( $m[1], 3 ) : strtolower( $m[1] ), $s, $url ); }, $node );
	}

	/** The nodes of every matching template for a subject. Empty values are dropped from the result. */
	public static function nodes_for( array $s, $url ) {
		$out = array();
		foreach ( self::all() as $t ) {
			if ( empty( $t['on'] ) || '' === $t['json'] || ! self::shows( $t, $s ) ) { continue; }
			$nodes = json_decode( $t['json'], true ); if ( ! is_array( $nodes ) ) { continue; }
			foreach ( $nodes as $i => $n ) {
				$n = self::fill( $n, $s, $url ); $n = self::prune( $n ); if ( empty( $n['@type'] ) ) { continue; }
				if ( empty( $n['@id'] ) ) { $n['@id'] = $url . '#tpl-' . $t['id'] . '-' . $i; }
				$out[] = $n;
			}
		}
		return $out;
	}
	private static function prune( $n ) { if ( ! is_array( $n ) ) { return $n; } foreach ( $n as $k => $v ) { $v = self::prune( $v ); if ( '' === $v || array() === $v || null === $v ) { unset( $n[ $k ] ); } else { $n[ $k ] = $v; } } return $n; }

	public static function graph( $graph, $c ) {
		$url = (string) ( $c['url'] ?? '' ); if ( '' === $url ) { return $graph; }
		foreach ( self::nodes_for( self::subject_now(), $url ) as $n ) { $graph[] = $n; }
		return $graph;
	}

	/* ---------- screen ---------- */

	public static function ajax() {
		check_ajax_referer( self::NONCE ); if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		if ( 'save' === $do ) {
			$in = isset( $_POST['templates'] ) ? json_decode( wp_unslash( $_POST['templates'] ), true ) : array(); // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- decoded and cleaned field by field in sanitize().
			list( $clean, $problems ) = self::sanitize( is_array( $in ) ? $in : array() );
			if ( $problems ) { wp_send_json_error( array( 'message' => implode( ' ', $problems ) ) ); }
			update_option( self::OPTION, $clean, false ); wp_send_json_success( array( 'n' => count( $clean ), 'templates' => $clean ) );
		}
		if ( 'preview' === $do ) {
			$id = isset( $_POST['post'] ) ? absint( $_POST['post'] ) : 0; $p = $id ? get_post( $id ) : null; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
			if ( ! $p || ! current_user_can( 'read_post', $p->ID ) ) { wp_send_json_error( array( 'message' => __( 'Type the ID of a page or post.', 'sidcraft-search-boost-suite' ) ) ); }
			wp_send_json_success( array( 'nodes' => self::nodes_for( self::subject_post( $p ), get_permalink( $p ) ) ) );
		}
		wp_send_json_error( array( 'message' => 'Unknown action' ) );
	}

	public static function render_tab() {
		wp_enqueue_script( 'sidcraft-sbs-stpl', plugins_url( 'includes/assets/stpl.js', SIDCRAFT_RANKBOOST_FILE ), array(), SIDCRAFT_RANKBOOST_VERSION, true );
		wp_add_inline_script( 'sidcraft-sbs-stpl', 'window.sidcraftStpl=' . wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ), 'kinds' => self::kinds(), 'templates' => self::all() ) ) . ';', 'before' );
		echo '<p>' . esc_html__( 'Write structured data once and show it on the pages you choose. Use variables in the values:', 'sidcraft-search-boost-suite' ) . ' <code>%%title%%</code> <code>%%url%%</code> <code>%%excerpt%%</code> <code>%%image%%</code> <code>%%date_iso%%</code> <code>%%modified_iso%%</code> <code>%%name%%</code> <code>%%author_url%%</code> <code>%%category%%</code> <code>%%sitename%%</code> <code>%%home%%</code> <code>%%words%%</code> <code>%%cf_fieldname%%</code></p>';
		echo '<p class="description">' . esc_html__( 'Lines left empty after the variables are filled in (for example a missing image) are dropped, so you never publish blank values.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<div id="sbs-stpl"></div><p><button type="button" class="button" data-stpl="add">' . esc_html__( 'Add a template', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button button-primary" data-stpl="save">' . esc_html__( 'Save templates', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-stpl-msg" aria-live="polite"></span></p>';
		echo '<h3>' . esc_html__( 'Try it on a page', 'sidcraft-search-boost-suite' ) . '</h3><p><input type="number" id="sbs-stpl-post" placeholder="' . esc_attr__( 'Page or post ID', 'sidcraft-search-boost-suite' ) . '"> <button type="button" class="button" data-stpl="preview">' . esc_html__( 'Show what this page would get', 'sidcraft-search-boost-suite' ) . '</button></p><pre id="sbs-stpl-out" style="max-width:900px;max-height:380px;overflow:auto;background:#fff;border:1px solid #c3c4c7;padding:8px" hidden></pre>';
	}
}
