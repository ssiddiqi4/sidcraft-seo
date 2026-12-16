<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Link Genius: internal links without the busywork.
 *
 * - Suggestions: for any page, finds words in its text that match the title or main phrase of another page, and adds the link in one click (with undo).
 * - Pages that need links: for a page nothing links to, finds the pages that already mention it.
 * - Auto-links: keyword rules (with variations, which the AI can propose) that are linked while the page is shown, without changing the saved text.
 * - Bulk update: change one address to another across the whole site.
 * The matching is done on your own server with plain text analysis; the AI is only used, when you ask, to write keyword variations and to pick a better anchor.
 */
class Sidcraft_RankBoost_LinkGenius {
	const RULES  = 'sidcraft_rankboost_lg_rules';
	const OPTION = 'sidcraft_rankboost_lg';
	const IDX    = 'sidcraft_rankboost_lg_idx';
	const UNDO   = '_sidcraft_rankboost_lg_undo';
	const NONCE  = 'sidcraft_rankboost_lg';
	const SKIP   = array( 'a', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'code', 'pre', 'script', 'style', 'button', 'textarea', 'select', 'option', 'label', 'figcaption', 'nav', 'summary', 'kbd', 'svg', 'iframe' );

	public static function init() {
		add_action( 'wp_ajax_sidcraft_rankboost_lg', array( __CLASS__, 'ajax' ) );
		add_action( 'save_post', array( __CLASS__, 'flush' ) );
		add_action( 'deleted_post', array( __CLASS__, 'flush' ) );
		add_filter( 'the_content', array( __CLASS__, 'autolink' ), 22 );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'sidcraft-rankboost/v1', '/post/(?P<id>\d+)/links', array( 'methods' => 'GET', 'callback' => function ( $r ) { return array( 'items' => self::suggest( (int) $r['id'], 8 ) ); }, 'permission_callback' => function ( $r ) { return current_user_can( 'edit_post', (int) $r['id'] ) && current_user_can( 'sidcraft_rankboost_edit_seo' ); } ) );
		} );
	}

	public static function flush() { delete_transient( self::IDX ); }
	public static function settings() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), array( 'auto_on' => 0, 'cap' => 5 ) ); }
	public static function rules() { $r = get_option( self::RULES, array() ); return is_array( $r ) ? $r : array(); }

	/* ---------- reading text safely ---------- */

	/**
	 * Split HTML into pieces. Returns a list of array( text, linkable ): tags and comments are never linkable; text inside links, headings, code and the like is not either.
	 */
	public static function pieces( $html ) {
		$parts = preg_split( '/(<!--.*?-->|<[^>]+>)/s', (string) $html, -1, PREG_SPLIT_DELIM_CAPTURE ); $out = array(); $stack = array();
		foreach ( $parts as $p ) {
			if ( '' === $p ) { continue; }
			if ( '<' === $p[0] ) {
				if ( preg_match( '#^<(/?)([a-z0-9]+)\b[^>]*?(/?)>$#is', $p, $m ) && 0 !== strpos( $p, '<!--' ) ) {
					$tag = strtolower( $m[2] );
					if ( in_array( $tag, self::SKIP, true ) ) { if ( '/' === $m[1] ) { if ( ( $i = array_search( $tag, array_reverse( $stack, true ), true ) ) !== false ) { array_splice( $stack, $i, 1 ); } } elseif ( '/' !== $m[3] ) { $stack[] = $tag; } }
				}
				$out[] = array( $p, false ); continue;
			}
			$out[] = array( $p, ! $stack && ! preg_match( '/^\s*$/', $p ) );
		}
		return $out;
	}

	private static function plain_linkable( $html ) { $t = ''; foreach ( self::pieces( $html ) as $p ) { if ( $p[1] ) { $t .= ' ' . $p[0]; } } return $t; }

	/** A phrase as a unicode word-bounded, case-insensitive pattern. */
	private static function rx( $phrase ) { return '/(?<![\p{L}\p{N}])' . str_replace( '\ ', '\s+', preg_quote( trim( $phrase ), '/' ) ) . '(?![\p{L}\p{N}])/iu'; }

	/** First place in the linkable text where the phrase appears: returns array( exact text, snippet ) or null. */
	public static function find( $html, $phrase ) {
		foreach ( self::pieces( $html ) as $p ) {
			if ( $p[1] && preg_match( self::rx( $phrase ), $p[0], $m, PREG_OFFSET_CAPTURE ) ) {
				$at = (int) $m[0][1]; $s = max( 0, $at - 60 ); $snip = trim( wp_strip_all_tags( substr( $p[0], $s, strlen( $m[0][0] ) + 120 ) ) );
				return array( $m[0][0], ( $s > 0 ? '…' : '' ) . $snip . '…' );
			}
		}
		return null;
	}

	/* ---------- the index of pages ---------- */

	/** Every public page: title, address, main phrase and its most telling words (cached). */
	public static function index() {
		$hit = get_transient( self::IDX ); if ( is_array( $hit ) ) { return $hit; }
		$ids = get_posts( array( 'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'numberposts' => 1000, 'fields' => 'ids', 'orderby' => 'modified', 'no_found_rows' => true ) );
		$stop = array_flip( (array) Sidcraft_RankBoost_Util::stopwords() ); $docs = array(); $df = array();
		foreach ( $ids as $id ) {
			$post = get_post( $id ); $w = preg_split( '/[^\p{L}\p{N}\'-]+/u', Sidcraft_RankBoost_Util::lower( Sidcraft_RankBoost_Util::sub( Sidcraft_RankBoost_Util::post_text( $post ), 0, 12000 ) ), -1, PREG_SPLIT_NO_EMPTY ); $tf = array();
			foreach ( $w as $x ) { if ( Sidcraft_RankBoost_Util::len( $x ) >= 4 && ! isset( $stop[ $x ] ) && ! ctype_digit( $x ) ) { $tf[ $x ] = ( $tf[ $x ] ?? 0 ) + 1; } }
			foreach ( $tf as $x => $_ ) { $df[ $x ] = ( $df[ $x ] ?? 0 ) + 1; }
			$docs[ $id ] = array( $post, $tf, count( $w ) );
		}
		$n = max( 1, count( $docs ) ); $idx = array();
		foreach ( $docs as $id => $d ) {
			$sc = array(); foreach ( $d[1] as $x => $c ) { if ( $c >= 2 ) { $sc[ $x ] = ( $c / max( 1, $d[2] ) ) * log( 1 + $n / $df[ $x ] ); } } arsort( $sc );
			$idx[ $id ] = array( 't' => get_the_title( $d[0] ), 'u' => get_permalink( $d[0] ), 'k' => trim( (string) Sidcraft_RankBoost_Meta::focus_for_post( $id ) ), 'w' => array_keys( array_slice( $sc, 0, 10, true ) ) );
		}
		set_transient( self::IDX, $idx, 6 * HOUR_IN_SECONDS ); return $idx;
	}

	private static function phrases( $id, array $d ) {
		$p = array(); $title = trim( preg_replace( '/\s+/u', ' ', wp_specialchars_decode( $d['t'], ENT_QUOTES ) ) );
		$wc = count( preg_split( '/\s+/u', $title, -1, PREG_SPLIT_NO_EMPTY ) );
		if ( $wc >= 2 && Sidcraft_RankBoost_Util::len( $title ) <= 70 || ( 1 === $wc && Sidcraft_RankBoost_Util::len( $title ) >= 6 ) ) { $p[] = array( $title, 'title' ); }
		$k = $d['k']; if ( '' !== $k && ( count( preg_split( '/\s+/u', $k, -1, PREG_SPLIT_NO_EMPTY ) ) >= 2 || Sidcraft_RankBoost_Util::len( $k ) >= 6 ) ) { $p[] = array( $k, 'keyword' ); }
		foreach ( self::rules() as $r ) { if ( ! empty( $r['on'] ) && self::rule_post( $r ) === (int) $id ) { foreach ( array_merge( array( $r['kw'] ), (array) $r['vars'] ) as $v ) { if ( '' !== $v ) { $p[] = array( $v, 'rule' ); } } } }
		return $p;
	}

	private static function rule_post( array $r ) { return (int) url_to_postid( (string) $r['url'] ); }

	private static function links_to( $html, $url ) { $path = untrailingslashit( (string) wp_parse_url( $url, PHP_URL_PATH ) ); return '' !== $path && false !== stripos( $html, $path . '/' ) || ( '' !== $path && false !== stripos( $html, $path . '"' ) ); }

	/* ---------- suggestions ---------- */

	/** Where in $post_id's text a link to another page could go. */
	public static function suggest( $post_id, $limit = 15 ) {
		$post = get_post( $post_id ); if ( ! $post ) { return array(); }
		$html = (string) $post->post_content; $own = self::plain_linkable( $html ); $out = array(); $src_words = array_flip( preg_split( '/[^\p{L}\p{N}\'-]+/u', Sidcraft_RankBoost_Util::lower( $own ), -1, PREG_SPLIT_NO_EMPTY ) );
		foreach ( self::index() as $id => $d ) {
			if ( (int) $id === (int) $post_id || self::links_to( $html, $d['u'] ) ) { continue; }
			$best = null;
			foreach ( self::phrases( $id, $d ) as $ph ) { $f = self::find( $html, $ph[0] ); if ( $f ) { $score = 10 + 2 * count( preg_split( '/\s+/u', $ph[0] ) ) + ( 'title' === $ph[1] ? 2 : 0 ); if ( ! $best || $score > $best['score'] ) { $best = array( 'anchor' => $f[0], 'snippet' => $f[1], 'score' => $score, 'kind' => $ph[1] ); } } }
			if ( ! $best ) {
				$hit = array_values( array_filter( $d['w'], function ( $w ) use ( $src_words ) { return isset( $src_words[ $w ] ); } ) );
				if ( count( $hit ) >= 3 ) { $f = self::find( $html, $hit[0] ); if ( $f ) { $best = array( 'anchor' => $f[0], 'snippet' => $f[1], 'score' => count( $hit ), 'kind' => 'related' ); } }
			}
			if ( $best ) { $out[] = array_merge( array( 'target' => (int) $id, 'title' => $d['t'], 'url' => $d['u'] ), $best ); }
		}
		foreach ( $out as $i => $o ) { if ( Sidcraft_RankBoost_Advanced::is_pillar( $o['target'] ) ) { $out[ $i ]['score'] += 8; $out[ $i ]['pillar'] = 1; } } // pillar pages are linked to first.
		usort( $out, function ( $a, $b ) { return $b['score'] <=> $a['score']; } );
		$seen = array(); $res = array(); foreach ( $out as $o ) { $k = Sidcraft_RankBoost_Util::lower( $o['anchor'] ); if ( isset( $seen[ $k ] ) ) { continue; } $seen[ $k ] = 1; $res[] = $o; if ( count( $res ) >= $limit ) { break; } }
		return $res;
	}

	/** Pages that already mention $target_id and do not link to it yet. */
	public static function inbound( $target_id, $limit = 15 ) {
		$idx = self::index(); if ( ! isset( $idx[ $target_id ] ) ) { return array(); }
		$d = $idx[ $target_id ]; $ph = self::phrases( $target_id, $d ); $out = array();
		foreach ( $idx as $id => $x ) {
			if ( (int) $id === (int) $target_id ) { continue; }
			if ( post_password_required( $id ) && ! current_user_can( 'edit_post', $id ) ) { continue; }
			$html = (string) get_post_field( 'post_content', $id ); if ( '' === $html || self::links_to( $html, $d['u'] ) ) { continue; }
			foreach ( $ph as $p ) { $f = self::find( $html, $p[0] ); if ( $f ) { $out[] = array( 'source' => (int) $id, 'title' => $x['t'], 'anchor' => $f[0], 'snippet' => $f[1], 'url' => $d['u'], 'kind' => $p[1] ); break; } }
			if ( count( $out ) >= $limit ) { break; }
		}
		return $out;
	}

	/** Ask the AI to pick the best words in the page to link to another page. The answer must exist in the text, or it is ignored. */
	public static function ai_anchor( $post_id, $target_id ) {
		$post = get_post( $post_id ); $t = get_post( $target_id ); if ( ! $post || ! $t ) { return new WP_Error( 'sbs_nf', 'Not found' ); }
		// Both pages' text goes to the AI service: the user must be able to edit the source, and the target must be theirs to edit or already public.
		if ( ! current_user_can( 'edit_post', $post->ID ) || ! ( current_user_can( 'edit_post', $t->ID ) || ( is_post_publicly_viewable( $t ) && '' === $t->post_password ) ) ) { return new WP_Error( 'sbs_cap', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); }
		$j = Sidcraft_RankBoost_Llm::json( Sidcraft_RankBoost_Llm::persona(), 'Pick the best 2 to 5 words in the TEXT to use as link text pointing to the target page. They must appear in the TEXT exactly, in one place, and read naturally; avoid exact repetition of the target title. Target title: ' . Sidcraft_RankBoost_Llm::data( get_the_title( $t ) ) . ' Target summary: ' . Sidcraft_RankBoost_Llm::data( Sidcraft_RankBoost_Util::sub( Sidcraft_RankBoost_Util::post_text( $t ), 0, 600 ) ) . ' TEXT: ' . Sidcraft_RankBoost_Llm::data( Sidcraft_RankBoost_Util::sub( self::plain_linkable( $post->post_content ), 0, 6000 ) ) . ' Return {"anchor":"..."}.', array( 'max' => 100 ) );
		if ( is_wp_error( $j ) ) { return $j; }
		$a = trim( sanitize_text_field( (string) ( $j['anchor'] ?? '' ) ) ); $f = '' !== $a ? self::find( $post->post_content, $a ) : null;
		return $f ? array( 'anchor' => $f[0], 'snippet' => $f[1] ) : new WP_Error( 'sbs_anchor', __( 'The AI picked words that are not in the page text. Try again, or choose the words yourself.', 'sidcraft-search-boost-suite' ) );
	}

	/* ---------- adding a link ---------- */

	public static function apply( $post_id, $anchor, $url, $new_tab = false ) {
		$post = get_post( $post_id ); if ( ! $post || ! current_user_can( 'edit_post', $post_id ) ) { return new WP_Error( 'sbs_cap', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); }
		$url = esc_url_raw( $url ); if ( '' === $url || '' === trim( $anchor ) ) { return new WP_Error( 'sbs_arg', 'Missing' ); }
		$done = false; $out = '';
		foreach ( self::pieces( $post->post_content ) as $p ) {
			if ( ! $done && $p[1] && preg_match( self::rx( $anchor ), $p[0], $m, PREG_OFFSET_CAPTURE ) ) {
				$a = '<a href="' . esc_url( $url ) . '"' . ( $new_tab ? ' target="_blank" rel="noopener"' : '' ) . '>' . $m[0][0] . '</a>';
				$p[0] = substr( $p[0], 0, $m[0][1] ) . $a . substr( $p[0], $m[0][1] + strlen( $m[0][0] ) ); $done = true;
			}
			$out .= $p[0];
		}
		if ( ! $done ) { return new WP_Error( 'sbs_none', __( 'Those words were not found in a place that can hold a link (they may have changed, or sit in a heading or an existing link).', 'sidcraft-search-boost-suite' ) ); }
		update_post_meta( $post_id, self::UNDO, wp_slash( $post->post_content ) );
		$r = wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $out ) ), true );
		return is_wp_error( $r ) ? $r : true;
	}

	public static function undo( $post_id ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) { return new WP_Error( 'sbs_cap', 'Not allowed.' ); }
		$old = get_post_meta( $post_id, self::UNDO, true ); if ( ! is_string( $old ) || '' === $old ) { return new WP_Error( 'sbs_undo', __( 'Nothing to undo for this page.', 'sidcraft-search-boost-suite' ) ); }
		wp_update_post( array( 'ID' => $post_id, 'post_content' => wp_slash( $old ) ) ); delete_post_meta( $post_id, self::UNDO ); return true;
	}

	/* ---------- automatic links (rules) ---------- */

	public static function sanitize_rules( $in ) {
		$out = array();
		foreach ( array_slice( (array) $in, 0, 100 ) as $r ) {
			if ( ! is_array( $r ) ) { continue; }
			$kw = trim( sanitize_text_field( (string) ( $r['kw'] ?? '' ) ) ); $url = esc_url_raw( trim( (string) ( $r['url'] ?? '' ) ) );
			if ( '' === $kw || '' === $url ) { continue; }
			$vars = is_array( $r['vars'] ?? null ) ? $r['vars'] : preg_split( '/[,\n]/', (string) ( $r['vars'] ?? '' ) ); $vv = array();
			foreach ( $vars as $v ) { $v = trim( sanitize_text_field( (string) $v ) ); if ( '' !== $v && Sidcraft_RankBoost_Util::lower( $v ) !== Sidcraft_RankBoost_Util::lower( $kw ) && count( $vv ) < 12 ) { $vv[ Sidcraft_RankBoost_Util::lower( $v ) ] = $v; } }
			$out[] = array( 'kw' => $kw, 'vars' => array_values( $vv ), 'url' => $url, 'max' => max( 1, min( 5, (int) ( $r['max'] ?? 1 ) ) ), 'nf' => empty( $r['nf'] ) ? 0 : 1, 'tab' => empty( $r['tab'] ) ? 0 : 1, 'on' => array_key_exists( 'on', $r ) && empty( $r['on'] ) ? 0 : 1 );
		}
		return $out;
	}

	/** Add the links to a page's text for display. The saved text is not touched. */
	public static function autolink( $content ) {
		$s = self::settings(); if ( empty( $s['auto_on'] ) || is_admin() || is_feed() || ! is_singular() || ! in_the_loop() || ! is_main_query() ) { return $content; }
		$post = get_post(); if ( ! $post || '1' === (string) get_post_meta( $post->ID, '_sidcraft_rankboost_lg_off', true ) ) { return $content; }
		$rules = array_values( array_filter( self::rules(), function ( $r ) { return ! empty( $r['on'] ); } ) ); if ( ! $rules ) { return $content; }
		return self::weave( $content, $rules, (int) $s['cap'], (string) get_permalink( $post ) );
	}

	/** The linking itself (separate from WordPress for testing). */
	public static function weave( $content, array $rules, $cap, $here ) {
		$map = array(); $terms = array();
		foreach ( $rules as $i => $r ) {
			if ( untrailingslashit( $r['url'] ) === untrailingslashit( $here ) ) { continue; }
			foreach ( array_merge( array( $r['kw'] ), (array) $r['vars'] ) as $t ) { $k = Sidcraft_RankBoost_Util::lower( preg_replace( '/\s+/u', ' ', $t ) ); if ( '' !== $k && ! isset( $map[ $k ] ) ) { $map[ $k ] = $i; $terms[] = $k; } }
		}
		if ( ! $terms ) { return $content; }
		usort( $terms, function ( $a, $b ) { return strlen( $b ) <=> strlen( $a ); } ); $terms = array_slice( $terms, 0, 400 );
		$re = '/(?<![\p{L}\p{N}])(' . implode( '|', array_map( function ( $t ) { return str_replace( '\ ', '\s+', preg_quote( $t, '/' ) ); }, $terms ) ) . ')(?![\p{L}\p{N}])/iu';
		$per = array(); $used = array(); $total = 0; $out = '';
		foreach ( self::pieces( $content ) as $p ) {
			if ( $p[1] && $total < $cap ) {
				$p[0] = preg_replace_callback( $re, function ( $m ) use ( &$per, &$used, &$total, $map, $rules, $cap ) {
					$k = Sidcraft_RankBoost_Util::lower( preg_replace( '/\s+/u', ' ', $m[0] ) ); $i = $map[ $k ] ?? null;
					if ( null === $i || $total >= $cap || isset( $used[ $k ] ) || ( $per[ $i ] ?? 0 ) >= (int) $rules[ $i ]['max'] ) { return $m[0]; }
					$r = $rules[ $i ]; $used[ $k ] = 1; $per[ $i ] = ( $per[ $i ] ?? 0 ) + 1; $total++;
					return '<a href="' . esc_url( $r['url'] ) . '" class="sbs-autolink"' . ( ! empty( $r['tab'] ) ? ' target="_blank" rel="noopener' . ( ! empty( $r['nf'] ) ? ' nofollow' : '' ) . '"' : ( ! empty( $r['nf'] ) ? ' rel="nofollow"' : '' ) ) . '>' . $m[0] . '</a>';
				}, $p[0] );
			}
			$out .= $p[0];
		}
		return $out;
	}

	public static function variations( $kw ) {
		$j = Sidcraft_RankBoost_Llm::json( Sidcraft_RankBoost_Llm::persona(), 'Give 8 natural ways people write or say ' . Sidcraft_RankBoost_Llm::data( $kw ) . ' in running text (synonyms, plural or verb forms, close related phrases) that a link could use as its anchor, so the same exact words are not repeated. Return {"variations":["..."]}.', array( 'max' => 300 ) );
		if ( is_wp_error( $j ) ) { return $j; }
		$o = array(); foreach ( (array) ( $j['variations'] ?? array() ) as $v ) { $v = trim( sanitize_text_field( (string) $v ) ); if ( '' !== $v && Sidcraft_RankBoost_Util::lower( $v ) !== Sidcraft_RankBoost_Util::lower( $kw ) ) { $o[] = $v; } }
		return array_slice( array_values( array_unique( $o ) ), 0, 10 );
	}

	/* ---------- bulk address update ---------- */

	public static function find_url( $old ) {
		$old = trim( (string) $old ); if ( strlen( $old ) < 4 ) { return array(); }
		$q = new WP_Query( array( 's' => $old, 'post_type' => 'any', 'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ), 'posts_per_page' => 300, 'no_found_rows' => true, 'fields' => 'ids' ) );
		$o = array(); foreach ( $q->posts as $id ) { $c = (string) get_post_field( 'post_content', $id ); $n = substr_count( $c, $old ); if ( $n && current_user_can( 'edit_post', $id ) ) { $o[] = array( 'id' => (int) $id, 'title' => get_the_title( $id ), 'n' => $n ); } }
		return $o;
	}

	/* ---------- AJAX ---------- */

	public static function ajax() {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$s = function ( $k, $max = 400 ) { return isset( $_POST[ $k ] ) ? Sidcraft_RankBoost_Util::sub( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), 0, $max ) : ''; }; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$admin = array( 'save_rules', 'bulk_find', 'bulk_do', 'save_settings' );
		if ( in_array( $do, $admin, true ) && ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		switch ( $do ) {
			case 'suggest': $id = (int) $s( 'id', 12 ); $r = current_user_can( 'edit_post', $id ) ? array( 'items' => self::suggest( $id ) ) : new WP_Error( 'sbs_cap', 'Not allowed.' ); break;
			case 'inbound': $id = (int) $s( 'id', 12 ); $r = current_user_can( 'edit_post', $id ) ? array( 'items' => self::inbound( $id ) ) : new WP_Error( 'sbs_cap', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); break;
			case 'apply': $r = self::apply( (int) $s( 'id', 12 ), $s( 'anchor', 200 ), $s( 'url', 500 ), ! empty( $_POST['tab'] ) ); $r = is_wp_error( $r ) ? $r : array( 'ok' => 1 ); break; // phpcs:ignore WordPress.Security.NonceVerification
			case 'undo': $r = self::undo( (int) $s( 'id', 12 ) ); $r = is_wp_error( $r ) ? $r : array( 'ok' => 1 ); break;
			case 'ai_anchor': if ( ! Sidcraft_RankBoost_Llm::ready() ) { $r = new WP_Error( 'sbs_nokey', __( 'Add an AI key in the AI Setup tab first.', 'sidcraft-search-boost-suite' ) ); } else { $r = self::ai_anchor( (int) $s( 'id', 12 ), (int) $s( 'target', 12 ) ); } break;
			case 'variations': if ( ! Sidcraft_RankBoost_Llm::ready() ) { $r = new WP_Error( 'sbs_nokey', __( 'Add an AI key in the AI Setup tab first.', 'sidcraft-search-boost-suite' ) ); } else { $r = self::variations( $s( 'kw', 120 ) ); $r = is_wp_error( $r ) ? $r : array( 'items' => $r ); } break;
			case 'save_rules': $in = Sidcraft_RankBoost_Util::post_json( 'rules' ); $clean = self::sanitize_rules( is_array( $in ) ? $in : array() ); update_option( self::RULES, $clean, false ); $r = array( 'n' => count( $clean ) ); break; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- decoded and every field sanitized in sanitize_rules().
			case 'save_settings': update_option( self::OPTION, array( 'auto_on' => empty( $_POST['auto_on'] ) ? 0 : 1, 'cap' => max( 1, min( 30, (int) $s( 'cap', 3 ) ) ) ), false ); $r = array( 'ok' => 1 ); break; // phpcs:ignore WordPress.Security.NonceVerification
			case 'bulk_find': $r = array( 'items' => self::find_url( $s( 'old', 500 ) ) ); break;
			case 'bulk_do':
				$old = $s( 'old', 500 ); $new = esc_url_raw( $s( 'new', 500 ) ); $ids = isset( $_POST['ids'] ) ? array_map( 'absint', explode( ',', sanitize_text_field( wp_unslash( $_POST['ids'] ) ) ) ) : array(); // phpcs:ignore WordPress.Security.NonceVerification
				if ( '' === $old || '' === $new ) { $r = new WP_Error( 'sbs_arg', __( 'Type both addresses.', 'sidcraft-search-boost-suite' ) ); break; }
				$n = 0; foreach ( array_slice( array_filter( $ids ), 0, 300 ) as $id ) { if ( current_user_can( 'edit_post', $id ) ) { $n += Sidcraft_RankBoost_Links::replace( $id, $old, $new ); } }
				$r = array( 'n' => $n ); break;
			default: $r = new WP_Error( 'sbs_do', 'Unknown action' );
		}
		if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ) ); }
		wp_send_json_success( $r );
	}
}
