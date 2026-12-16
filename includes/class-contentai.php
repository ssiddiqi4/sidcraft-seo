<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Content AI: keyword and search-result research, writing tools, long-form drafts, bulk titles/descriptions,
 * bulk image descriptions and an assistant. Everything the AI writes is shown to you first; nothing is
 * published or saved to a page until you press the button that applies it (drafts stay drafts).
 */
class Sidcraft_RankBoost_ContentAI {
	const NONCE = 'sidcraft_rankboost_cai';

	public static function init() {
		add_action( 'wp_ajax_sidcraft_rankboost_cai', array( __CLASS__, 'ajax' ) );
		add_action( 'rest_api_init', function () {
			register_rest_route( 'sidcraft-rankboost/v1', '/post/(?P<id>\d+)/ai-fix', array(
				'methods' => 'POST', 'callback' => array( __CLASS__, 'rest_fix' ),
				'permission_callback' => function ( $r ) { return current_user_can( 'edit_post', (int) $r['id'] ) && current_user_can( 'sidcraft_rankboost_edit_seo' ); },
			) );
		} );
	}

	/* ---------- helpers ---------- */

	private static function median( array $a ) { if ( ! $a ) { return 0; } sort( $a ); $n = count( $a ); $m = (int) floor( $n / 2 ); return $n % 2 ? $a[ $m ] : (int) round( ( $a[ $m - 1 ] + $a[ $m ] ) / 2 ); }

	/** Plain text of a post for prompts, capped so a long page does not become an expensive request. */
	private static function post_snip( $post, $max = 5000 ) { return Sidcraft_RankBoost_Util::sub( Sidcraft_RankBoost_Util::post_text( $post ), 0, $max ); }

	/* ---------- writing tools ---------- */

	public static function run_tool( $id, $topic, $text ) {
		$tools = Sidcraft_RankBoost_AiLibrary::tools(); if ( ! isset( $tools[ $id ] ) ) { return new WP_Error( 'sbs_tool', __( 'Unknown tool.', 'sidcraft-search-boost-suite' ) ); }
		$t = $tools[ $id ]; $topic = trim( Sidcraft_RankBoost_Util::sub( $topic, 0, 300 ) ); $text = trim( Sidcraft_RankBoost_Util::sub( $text, 0, 8000 ) );
		if ( 'text' !== $t['in'] && '' === $topic ) { return new WP_Error( 'sbs_tool', __( 'Type the topic first.', 'sidcraft-search-boost-suite' ) ); }
		if ( 'topic' !== $t['in'] && 'both' !== $t['in'] && '' === $text ) { return new WP_Error( 'sbs_tool', __( 'Paste the text first.', 'sidcraft-search-boost-suite' ) ); }
		$task = strtr( $t['do'], array( '{topic}' => '"' . str_replace( '"', "'", $topic ) . '"', '{text}' => '' !== $text ? Sidcraft_RankBoost_Llm::data( $text ) : '(none)' ) );
		if ( 'text' === $t['in'] ) { $task .= "\n\n" . Sidcraft_RankBoost_Llm::data( $text ); }
		return Sidcraft_RankBoost_Llm::text( Sidcraft_RankBoost_Llm::persona(), $task, array( 'max' => 2000 ) );
	}

	/* ---------- search-result research ---------- */

	/** The ten results a search engine shows for a phrase, from the search service chosen in AI Setup. Returns array( results, questions, related ) or WP_Error. */
	private static function serp( $q ) {
		$a = Sidcraft_RankBoost_Llm::all(); $key = Sidcraft_RankBoost_Secret::dec( $a['key_serp'] );
		if ( 'none' === $a['serp'] || '' === $key ) { return null; }
		if ( 'serper' === $a['serp'] ) {
			$r = wp_remote_post( 'https://google.serper.dev/search', array( 'timeout' => 25, 'headers' => array( 'X-API-KEY' => $key, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( array( 'q' => $q, 'gl' => $a['country'], 'num' => 10 ) ) ) );
		} else {
			$r = wp_remote_get( add_query_arg( array( 'q' => $q, 'country' => $a['country'], 'count' => 10 ), 'https://api.search.brave.com/res/v1/web/search' ), array( 'timeout' => 25, 'headers' => array( 'X-Subscription-Token' => $key, 'Accept' => 'application/json' ) ) );
		}
		if ( is_wp_error( $r ) ) { return $r; }
		$code = (int) wp_remote_retrieve_response_code( $r ); $j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 400 || ! is_array( $j ) ) { return new WP_Error( 'sbs_serp', sprintf( /* translators: %d: HTTP status */ __( 'The search service answered with an error (HTTP %d). Check the key in AI Setup.', 'sidcraft-search-boost-suite' ), $code ) ); }
		$res = array(); $qs = array(); $rel = array();
		if ( 'serper' === $a['serp'] ) {
			foreach ( (array) ( $j['organic'] ?? array() ) as $o ) { if ( ! empty( $o['link'] ) ) { $res[] = array( 'url' => (string) $o['link'], 'title' => (string) ( $o['title'] ?? '' ) ); } }
			foreach ( (array) ( $j['peopleAlsoAsk'] ?? array() ) as $o ) { if ( ! empty( $o['question'] ) ) { $qs[] = (string) $o['question']; } }
			foreach ( (array) ( $j['relatedSearches'] ?? array() ) as $o ) { if ( ! empty( $o['query'] ) ) { $rel[] = (string) $o['query']; } }
		} else {
			foreach ( (array) ( $j['web']['results'] ?? array() ) as $o ) { if ( ! empty( $o['url'] ) ) { $res[] = array( 'url' => (string) $o['url'], 'title' => wp_strip_all_tags( (string) ( $o['title'] ?? '' ) ) ); } }
			foreach ( (array) ( $j['query']['related'] ?? array() ) as $o ) { if ( is_string( $o ) ) { $rel[] = $o; } }
			foreach ( (array) ( $j['faq']['results'] ?? array() ) as $o ) { if ( ! empty( $o['question'] ) ) { $qs[] = (string) $o['question']; } }
		}
		return array( 'results' => array_slice( $res, 0, 10 ), 'questions' => array_slice( $qs, 0, 10 ), 'related' => array_slice( $rel, 0, 12 ) );
	}

	/** Read one public page and count what matters: words, headings, links, images. */
	public static function analyze_page( $url, $html = null ) {
		if ( null === $html ) {
			$r = wp_safe_remote_get( $url, array( 'timeout' => 10, 'redirection' => 3, 'limit_response_size' => 1500000, 'user-agent' => 'Mozilla/5.0 (compatible; SidcraftSearchBoost; +' . home_url( '/' ) . ')' ) );
			if ( is_wp_error( $r ) || (int) wp_remote_retrieve_response_code( $r ) >= 400 ) { return null; }
			$html = (string) wp_remote_retrieve_body( $r );
		}
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) { return null; }
		$prev = libxml_use_internal_errors( true ); $d = new DOMDocument(); $d->loadHTML( '<?xml encoding="utf-8"?>' . $html ); libxml_clear_errors(); libxml_use_internal_errors( $prev );
		$x = new DOMXPath( $d ); $host = wp_parse_url( $url, PHP_URL_HOST );
		foreach ( $x->query( '//script|//style|//noscript|//nav|//footer|//aside|//header|//form|//svg' ) as $n ) { $n->parentNode->removeChild( $n ); }
		$root = $x->query( '//main|//article' )->item( 0 ); if ( ! $root ) { $root = $x->query( '//body' )->item( 0 ); } if ( ! $root ) { return null; }
		$text = trim( preg_replace( '/\s+/u', ' ', $root->textContent ) );
		$h2 = array(); foreach ( $x->query( './/h2', $root ) as $n ) { $h2[] = trim( $n->textContent ); }
		$h3 = $x->query( './/h3', $root )->length; $imgs = $x->query( './/img', $root )->length; $li = 0; $le = 0;
		foreach ( $x->query( './/a[@href]', $root ) as $n ) { $h = (string) $n->getAttribute( 'href' ); if ( preg_match( '#^https?://#i', $h ) ) { if ( wp_parse_url( $h, PHP_URL_HOST ) === $host ) { $li++; } else { $le++; } } elseif ( '' !== $h && '#' !== $h[0] && 0 !== strpos( $h, 'mailto:' ) && 0 !== strpos( $h, 'tel:' ) && 0 !== stripos( $h, 'javascript:' ) ) { $li++; } }
		$title = $x->query( '//title' )->item( 0 );
		return array( 'url' => $url, 'title' => $title ? trim( $title->textContent ) : '', 'words' => Sidcraft_RankBoost_Util::word_count( $text ), 'h2' => array_slice( array_filter( $h2 ), 0, 20 ), 'h3' => $h3, 'imgs' => $imgs, 'li' => $li, 'le' => $le, 'text' => Sidcraft_RankBoost_Util::sub( $text, 0, 20000 ) );
	}

	/** Words and two/three-word phrases that most of the pages share, left after removing the phrase itself. */
	public static function shared_terms( array $texts, $keyword, $limit = 25 ) {
		$stop = array_flip( (array) Sidcraft_RankBoost_Util::stopwords() ); $kwl = trim( Sidcraft_RankBoost_Util::lower( $keyword ) ); $kw = array_flip( preg_split( '/\s+/u', $kwl, -1, PREG_SPLIT_NO_EMPTY ) );
		$df = array(); $tf = array(); $n = count( $texts );
		foreach ( $texts as $t ) {
			$w = preg_split( '/[^\p{L}\p{N}\'-]+/u', Sidcraft_RankBoost_Util::lower( $t ), -1, PREG_SPLIT_NO_EMPTY ); $seen = array(); $c = count( $w );
			for ( $i = 0; $i < $c; $i++ ) {
				for ( $len = 1; $len <= 3 && $i + $len <= $c; $len++ ) {
					$g = array_slice( $w, $i, $len ); if ( isset( $stop[ $g[0] ] ) || isset( $stop[ $g[ $len - 1 ] ] ) || Sidcraft_RankBoost_Util::len( $g[0] ) < 3 || Sidcraft_RankBoost_Util::len( $g[ $len - 1 ] ) < 3 || ctype_digit( $g[0] ) ) { continue; }
					$p = implode( ' ', $g ); if ( 1 === $len && isset( $kw[ $p ] ) ) { continue; }
					if ( $len > 1 && ( ! array_diff( $g, array_keys( $kw ) ) || false !== strpos( $p, $kwl ) ) ) { continue; } // the phrase itself, or only its words.
					$tf[ $p ] = ( $tf[ $p ] ?? 0 ) + 1; $seen[ $p ] = 1;
				}
			}
			foreach ( $seen as $p => $_ ) { $df[ $p ] = ( $df[ $p ] ?? 0 ) + 1; }
		}
		$need = max( 2, (int) ceil( $n * 0.6 ) ); $rows = array();
		foreach ( $df as $p => $d ) { if ( $d >= $need && $tf[ $p ] >= $need * 2 ) { $rows[ $p ] = $d * 1000 + $tf[ $p ] * ( 1 + substr_count( $p, ' ' ) * 0.25 ); } }
		arsort( $rows ); $out = array();
		foreach ( array_keys( $rows ) as $p ) { $dup = false; foreach ( $out as $o ) { if ( false !== strpos( $o, $p ) ) { $dup = true; break; } } if ( ! $dup ) { $out[] = $p; } if ( count( $out ) >= $limit ) { break; } }
		return $out;
	}

	public static function research( $keyword ) {
		$keyword = trim( Sidcraft_RankBoost_Util::sub( $keyword, 0, 120 ) ); if ( '' === $keyword ) { return new WP_Error( 'sbs_kw', __( 'Type the keyword first.', 'sidcraft-search-boost-suite' ) ); }
		$ck = 'sidcraft_rankboost_cai_r_' . md5( Sidcraft_RankBoost_Util::lower( $keyword ) . Sidcraft_RankBoost_Llm::all()['serp'] . Sidcraft_RankBoost_Llm::all()['country'] ); $hit = get_transient( $ck ); if ( is_array( $hit ) ) { return $hit; }
		$s = self::serp( $keyword ); if ( is_wp_error( $s ) ) { return $s; }
		if ( is_array( $s ) && $s['results'] ) {
			$pages = array(); $texts = array();
			foreach ( array_slice( $s['results'], 0, 6 ) as $r ) { $p = self::analyze_page( $r['url'] ); if ( $p && $p['words'] >= 80 ) { if ( '' === $p['title'] ) { $p['title'] = $r['title']; } $texts[] = $p['text']; unset( $p['text'] ); $pages[] = $p; } }
			$heads = array(); foreach ( $pages as $p ) { foreach ( array_slice( $p['h2'], 0, 6 ) as $h ) { $heads[] = $h; } }
			$out = array( 'mode' => 'live', 'keyword' => $keyword, 'results' => $s['results'], 'pages' => $pages, 'questions' => $s['questions'], 'related' => $s['related'], 'headings' => array_slice( array_values( array_unique( $heads ) ), 0, 20 ),
				'rec' => array( 'words' => $pages ? (int) ( round( self::median( wp_list_pluck( $pages, 'words' ) ) / 50 ) * 50 ) : 0, 'h2' => self::median( array_map( 'count', wp_list_pluck( $pages, 'h2' ) ) ), 'h3' => self::median( wp_list_pluck( $pages, 'h3' ) ), 'imgs' => self::median( wp_list_pluck( $pages, 'imgs' ) ), 'li' => self::median( wp_list_pluck( $pages, 'li' ) ), 'le' => self::median( wp_list_pluck( $pages, 'le' ) ) ),
				'terms' => count( $texts ) >= 2 ? self::shared_terms( $texts, $keyword ) : array(), 'when' => time() );
		} else {
			$j = Sidcraft_RankBoost_Llm::json( Sidcraft_RankBoost_Llm::persona(), 'Estimate what a page needs to compete for the search phrase ' . Sidcraft_RankBoost_Llm::data( $keyword ) . '. Return {"words":int,"h2":int,"imgs":int,"links":int,"terms":[20 related terms],"questions":[8 questions people ask],"headings":[10 section headings top pages usually have]}.', array( 'max' => 1200 ) );
			if ( is_wp_error( $j ) ) { return $j; }
			$out = array( 'mode' => 'ai', 'keyword' => $keyword, 'results' => array(), 'pages' => array(), 'questions' => array_slice( array_map( 'sanitize_text_field', (array) ( $j['questions'] ?? array() ) ), 0, 10 ), 'related' => array(), 'headings' => array_slice( array_map( 'sanitize_text_field', (array) ( $j['headings'] ?? array() ) ), 0, 12 ),
				'rec' => array( 'words' => (int) ( $j['words'] ?? 0 ), 'h2' => (int) ( $j['h2'] ?? 0 ), 'h3' => 0, 'imgs' => (int) ( $j['imgs'] ?? 0 ), 'li' => (int) ( $j['links'] ?? 0 ), 'le' => 0 ), 'terms' => array_slice( array_map( 'sanitize_text_field', (array) ( $j['terms'] ?? array() ) ), 0, 25 ), 'when' => time() );
		}
		set_transient( $ck, $out, DAY_IN_SECONDS ); return $out;
	}

	/* ---------- long-form article ---------- */

	public static function outline( $keyword, $extra ) {
		$r = get_transient( 'sidcraft_rankboost_cai_r_' . md5( Sidcraft_RankBoost_Util::lower( $keyword ) . Sidcraft_RankBoost_Llm::all()['serp'] . Sidcraft_RankBoost_Llm::all()['country'] ) );
		$ctx = is_array( $r ) ? ' Research on the top results: aim for about ' . (int) $r['rec']['words'] . ' words, ' . (int) $r['rec']['h2'] . ' H2 sections; cover these terms where natural: ' . implode( ', ', array_slice( (array) $r['terms'], 0, 15 ) ) . '; answer these questions: ' . implode( ' | ', array_slice( (array) $r['questions'], 0, 6 ) ) . '.' : '';
		$j = Sidcraft_RankBoost_Llm::json( Sidcraft_RankBoost_Llm::persona(), 'Plan an article for the main phrase ' . Sidcraft_RankBoost_Llm::data( $keyword ) . '.' . $ctx . ( '' !== $extra ? ' Extra notes from the owner: ' . Sidcraft_RankBoost_Llm::data( $extra ) : '' ) . ' Return {"title":"SEO title under 60 chars","description":"meta description 130-155 chars","sections":[{"h2":"heading","points":["what to cover"]}]} with 6 to 9 sections, the last being a short conclusion, and an FAQ section if useful.', array( 'max' => 1500 ) );
		if ( is_wp_error( $j ) ) { return $j; }
		$secs = array(); foreach ( (array) ( $j['sections'] ?? array() ) as $s ) { $h = sanitize_text_field( (string) ( $s['h2'] ?? '' ) ); if ( '' !== $h && count( $secs ) < 12 ) { $secs[] = array( 'h2' => $h, 'points' => array_slice( array_map( 'sanitize_text_field', (array) ( $s['points'] ?? array() ) ), 0, 6 ) ); } }
		return $secs ? array( 'title' => sanitize_text_field( (string) ( $j['title'] ?? $keyword ) ), 'description' => sanitize_text_field( (string) ( $j['description'] ?? '' ) ), 'sections' => $secs ) : new WP_Error( 'sbs_json', __( 'The AI service did not return a usable outline. Try again.', 'sidcraft-search-boost-suite' ) );
	}

	public static function section( $keyword, $title, $h2, array $points, $first ) {
		$t = Sidcraft_RankBoost_Llm::text( Sidcraft_RankBoost_Llm::persona() . ' Output clean HTML only: <p>, <ul>, <ol>, <li>, <strong>, <h3>, <table> when it helps. Start with the <h2> given. No <h1>, no markdown.', 'Write the section "' . $h2 . '" of an article titled ' . Sidcraft_RankBoost_Llm::data( $title ) . ' for the main phrase ' . Sidcraft_RankBoost_Llm::data( $keyword ) . '. Cover: ' . implode( '; ', $points ) . '. About 150 to 250 words.' . ( $first ? ' This is the first section: open with one direct sentence that answers the main question.' : '' ), array( 'max' => 1200 ) );
		if ( is_wp_error( $t ) ) { return $t; }
		$t = preg_replace( '/^```(?:html)?\s*|\s*```$/i', '', trim( $t ) );
		return wp_kses_post( $t );
	}

	public static function save_draft( $title, $html, $desc, $keyword ) {
		if ( ! current_user_can( 'edit_posts' ) ) { return new WP_Error( 'sbs_cap', 'Not allowed.' ); }
		$id = wp_insert_post( array( 'post_title' => sanitize_text_field( $title ), 'post_content' => wp_slash( wp_kses_post( $html ) ), 'post_status' => 'draft', 'post_type' => 'post', 'post_author' => get_current_user_id() ), true );
		if ( is_wp_error( $id ) ) { return $id; }
		if ( '' !== $desc ) { update_post_meta( $id, '_sidcraft_rankboost_desc', sanitize_text_field( $desc ) ); }
		if ( '' !== $keyword ) { update_post_meta( $id, '_sidcraft_rankboost_focus', sanitize_text_field( $keyword ) ); }
		update_post_meta( $id, '_sidcraft_rankboost_ai_draft', '1' );
		return (int) $id;
	}

	/* ---------- editor suggestions and bulk ---------- */

	/** Several options for one field of a page: title, desc, focus, intro, faq. Returns array( options ) or WP_Error. */
	public static function fix( $post_id, $what ) {
		$post = get_post( $post_id ); if ( ! $post ) { return new WP_Error( 'sbs_nf', 'Not found' ); }
		if ( ! current_user_can( 'edit_post', $post->ID ) ) { return new WP_Error( 'sbs_cap', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); }
		$focus = trim( (string) Sidcraft_RankBoost_Meta::focus_for_post( $post->ID ) ); $body = self::post_snip( $post, 4000 );
		$spec = array(
			'title' => 'Write 5 SEO titles of 45 to 60 characters. Put the main phrase near the start. Specific, not clickbait.',
			'desc'  => 'Write 5 meta descriptions of 130 to 155 characters that include the main phrase once and give a reason to click.',
			'focus' => 'Suggest 5 main search phrases (2 to 4 words) this page could realistically rank for.',
			'intro' => 'Write 3 alternative opening paragraphs of 40 to 70 words. The first sentence must directly answer the main question and include the main phrase.',
			'faq'   => 'Write 5 question-and-answer pairs (answers 30 to 55 words) that readers of this page would ask. Format each option as "Question? Answer".',
		);
		if ( ! isset( $spec[ $what ] ) ) { return new WP_Error( 'sbs_what', 'Unknown' ); }
		$j = Sidcraft_RankBoost_Llm::json( Sidcraft_RankBoost_Llm::persona(), $spec[ $what ] . ' Page title: ' . Sidcraft_RankBoost_Llm::data( get_the_title( $post ) ) . ' Main phrase: ' . Sidcraft_RankBoost_Llm::data( $focus ) . ' Page text: ' . Sidcraft_RankBoost_Llm::data( $body ) . ' Return {"options":["..."]}.', array( 'max' => 1200 ) );
		if ( is_wp_error( $j ) ) { return $j; }
		$o = array(); foreach ( (array) ( $j['options'] ?? array() ) as $s ) { $s = trim( sanitize_text_field( (string) $s ) ); if ( '' !== $s ) { $o[] = $s; } }
		return array_slice( $o, 0, 6 );
	}

	public static function rest_fix( $req ) { $r = self::fix( (int) $req['id'], sanitize_key( (string) $req['what'] ) ); return is_wp_error( $r ) ? $r : array( 'options' => $r ); }

	/** Pages with no custom title or description (newest first). */
	public static function missing_meta( $offset = 0 ) {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an administrator-only list of at most 30 pages per request.
		$q = new WP_Query( array( 'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'posts_per_page' => 30, 'offset' => (int) $offset, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => true, 'fields' => 'ids',
			'meta_query' => array( 'relation' => 'OR', array( 'key' => '_sidcraft_rankboost_desc', 'compare' => 'NOT EXISTS' ), array( 'key' => '_sidcraft_rankboost_desc', 'value' => '' ) ) ) );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$o = array(); foreach ( $q->posts as $id ) { if ( ! current_user_can( 'edit_post', $id ) ) { continue; } $o[] = array( 'id' => (int) $id, 'title' => get_the_title( $id ), 'seo_title' => (string) get_post_meta( $id, '_sidcraft_rankboost_title', true ), 'desc' => '' ); }
		return $o;
	}

	public static function make_meta( $post_id ) {
		$post = get_post( $post_id ); if ( ! $post ) { return new WP_Error( 'sbs_nf', 'Not found' ); }
		if ( ! current_user_can( 'edit_post', $post->ID ) ) { return new WP_Error( 'sbs_cap', __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ); }
		$focus = trim( (string) Sidcraft_RankBoost_Meta::focus_for_post( $post->ID ) );
		$j = Sidcraft_RankBoost_Llm::json( Sidcraft_RankBoost_Llm::persona(), 'Write one SEO title (45 to 60 characters, main phrase near the start) and one meta description (130 to 155 characters) for this page. Title: ' . Sidcraft_RankBoost_Llm::data( get_the_title( $post ) ) . ' Main phrase: ' . Sidcraft_RankBoost_Llm::data( $focus ) . ' Text: ' . Sidcraft_RankBoost_Llm::data( self::post_snip( $post, 3000 ) ) . ' Return {"title":"","desc":""}.', array( 'max' => 400 ) );
		if ( is_wp_error( $j ) ) { return $j; }
		return array( 'id' => (int) $post->ID, 'title' => Sidcraft_RankBoost_Util::truncate( sanitize_text_field( (string) ( $j['title'] ?? '' ) ), 70 ), 'desc' => Sidcraft_RankBoost_Util::truncate( sanitize_text_field( (string) ( $j['desc'] ?? '' ) ), 170 ) );
	}

	/** Images in the library with no description. */
	public static function missing_alt( $offset = 0 ) {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- an administrator-only list of at most 30 pictures per request.
		$q = new WP_Query( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), 'posts_per_page' => 30, 'offset' => (int) $offset, 'no_found_rows' => true, 'fields' => 'ids',
			'meta_query' => array( 'relation' => 'OR', array( 'key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS' ), array( 'key' => '_wp_attachment_image_alt', 'value' => '' ) ) ) );
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		$o = array(); foreach ( $q->posts as $id ) { if ( ! current_user_can( 'edit_post', $id ) ) { continue; } $t = wp_get_attachment_image_src( $id, 'thumbnail' ); $o[] = array( 'id' => (int) $id, 'thumb' => $t ? $t[0] : '', 'name' => wp_basename( (string) get_attached_file( $id ) ) ); }
		return $o;
	}

	public static function make_alt( $att_id ) {
		if ( ! current_user_can( 'edit_post', $att_id ) ) { return new WP_Error( 'sbs_cap', 'Not allowed.' ); }
		$img = Sidcraft_RankBoost_Llm::image( $att_id ); if ( is_wp_error( $img ) ) { return $img; }
		$parent = (int) wp_get_post_parent_id( $att_id ); $ctx = $parent && current_user_can( 'edit_post', $parent ) ? ' The image is used on a page titled ' . Sidcraft_RankBoost_Llm::data( get_the_title( $parent ) ) . '.' : '';
		$t = Sidcraft_RankBoost_Llm::text( 'You write alt text for web images. One plain sentence under 125 characters that says what is in the picture, without "image of" or "picture of". Do not guess names of people. Reply with the alt text only.', 'Describe this image for its alt attribute.' . $ctx, array( 'image' => $img, 'max' => 120 ) );
		if ( is_wp_error( $t ) ) { return $t; }
		return array( 'id' => (int) $att_id, 'alt' => Sidcraft_RankBoost_Util::truncate( sanitize_text_field( trim( $t, " \t\n\r\0\x0B\"'" ) ), 125 ) );
	}

	/* ---------- assistant ---------- */

	public static function chat( array $messages ) {
		$messages = array_slice( $messages, -12 ); $tr = ''; $last = '';
		foreach ( $messages as $m ) { $role = ( 'assistant' === ( $m['role'] ?? '' ) ) ? 'Assistant' : 'User'; $c = Sidcraft_RankBoost_Util::sub( (string) ( $m['content'] ?? '' ), 0, 4000 ); $tr .= $role . ': ' . $c . "\n"; if ( 'User' === $role ) { $last = $c; } }
		if ( '' === trim( $last ) ) { return new WP_Error( 'sbs_chat', __( 'Type a message first.', 'sidcraft-search-boost-suite' ) ); }
		return Sidcraft_RankBoost_Llm::text( Sidcraft_RankBoost_Llm::persona() . ' You are RankBot, a practical marketing and SEO assistant. Be specific and brief. Say when you are unsure. You cannot see the live web or this site\'s analytics unless the user pastes them.', "Conversation so far:\n" . Sidcraft_RankBoost_Llm::data( $tr ) . "\nReply to the last User message.", array( 'max' => 1600 ) );
	}

	/* ---------- AJAX ---------- */

	public static function ajax() {
		check_ajax_referer( self::NONCE );
		if ( ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : '';
		$s = function ( $k, $max = 300 ) { return isset( $_POST[ $k ] ) ? Sidcraft_RankBoost_Util::sub( sanitize_text_field( wp_unslash( $_POST[ $k ] ) ), 0, $max ) : ''; }; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		$t = function ( $k, $max = 8000 ) { return isset( $_POST[ $k ] ) ? Sidcraft_RankBoost_Util::sub( sanitize_textarea_field( wp_unslash( $_POST[ $k ] ) ), 0, $max ) : ''; }; // phpcs:ignore WordPress.Security.NonceVerification -- checked above.
		if ( in_array( $do, array( 'tool', 'outline', 'section', 'fixmeta', 'makealt', 'chat' ), true ) && ! Sidcraft_RankBoost_Llm::ready() ) { wp_send_json_error( array( 'message' => __( 'Add an AI key in the AI Setup tab first.', 'sidcraft-search-boost-suite' ) ) ); }
		$r = null;
		switch ( $do ) {
			case 'tool': $r = self::run_tool( $s( 'tool', 40 ), $s( 'topic' ), $t( 'text' ) ); $r = is_wp_error( $r ) ? $r : array( 'text' => $r ); break;
			case 'research': $r = self::research( $s( 'keyword', 120 ) ); break;
			case 'outline': $r = self::outline( $s( 'keyword', 120 ), $t( 'extra', 1000 ) ); break;
			case 'section': $pts = array_filter( array_map( 'trim', explode( "\n", $t( 'points', 1500 ) ) ) ); $r = self::section( $s( 'keyword', 120 ), $s( 'title', 200 ), $s( 'h2', 200 ), $pts, ! empty( $_POST['first'] ) ); $r = is_wp_error( $r ) ? $r : array( 'html' => $r ); break; // phpcs:ignore WordPress.Security.NonceVerification
			case 'draft': $id = self::save_draft( $s( 'title', 200 ), isset( $_POST['html'] ) ? wp_kses_post( wp_unslash( $_POST['html'] ) ) : '', $s( 'desc', 200 ), $s( 'keyword', 120 ) ); $r = is_wp_error( $id ) ? $id : array( 'id' => $id, 'url' => get_edit_post_link( $id, 'raw' ) ); break; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- sanitized with wp_kses_post.
			case 'list_meta': $r = array( 'rows' => self::missing_meta( (int) $s( 'offset', 8 ) ) ); break;
			case 'make_meta': $r = self::make_meta( (int) $s( 'id', 12 ) ); break;
			case 'apply_meta':
				$rows = array(); $in = Sidcraft_RankBoost_Util::post_json( 'rows' );
				foreach ( (array) $in as $x ) { if ( is_array( $x ) && ! empty( $x['id'] ) ) { $rows[] = array( 'id' => (int) $x['id'], 'title' => (string) ( $x['title'] ?? '' ), 'desc' => (string) ( $x['desc'] ?? '' ) ); } }
				$r = array( 'n' => Sidcraft_RankBoost_Bulk::save_rows( array_slice( $rows, 0, 60 ) ) ); break;
			case 'list_alt': $r = array( 'rows' => self::missing_alt( (int) $s( 'offset', 8 ) ) ); break;
			case 'make_alt': $r = self::make_alt( (int) $s( 'id', 12 ) ); break;
			case 'apply_alt':
				$in = Sidcraft_RankBoost_Util::post_json( 'rows' ); $n = 0; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- decoded; each value sanitized below.
				foreach ( array_slice( (array) $in, 0, 60 ) as $x ) { $id = (int) ( $x['id'] ?? 0 ); $alt = sanitize_text_field( (string) ( $x['alt'] ?? '' ) ); if ( $id && '' !== $alt && 'attachment' === get_post_type( $id ) && current_user_can( 'edit_post', $id ) ) { update_post_meta( $id, '_wp_attachment_image_alt', $alt ); $n++; } }
				$r = array( 'n' => $n ); break;
			case 'chat': $in = Sidcraft_RankBoost_Util::post_json( 'messages' ); $r = self::chat( is_array( $in ) ? $in : array() ); $r = is_wp_error( $r ) ? $r : array( 'text' => $r ); break; // phpcs:ignore WordPress.Security.NonceVerification, WordPress.Security.ValidatedSanitizedInput -- decoded; fields trimmed and used as text only.
			case 'test': $r = Sidcraft_RankBoost_Llm::text( 'Reply with the single word OK.', 'Say OK.', array( 'max' => 20 ) ); $r = is_wp_error( $r ) ? $r : array( 'text' => sanitize_text_field( $r ) ); break;
			default: $r = new WP_Error( 'sbs_do', 'Unknown action' );
		}
		if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ) ); }
		wp_send_json_success( $r );
	}
}
