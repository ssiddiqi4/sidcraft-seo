<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Competitor check: compare one of your pages with up to three other pages, side by side. It reads the public pages the way a search engine
 * would (speed of the answer, title, description, headings, length, images, links, structured data, social tags) and lists the gaps in
 * plain words. If you added an AI key, it can also turn the numbers into an action list (it sends only the numbers, not page text).
 */
class Sidcraft_RankBoost_Compete {
	const NONCE = 'sidcraft_rankboost_compete';

	public static function init() { add_action( 'wp_ajax_sidcraft_rankboost_compete', array( __CLASS__, 'ajax' ) ); }

	/** Measure one page from its HTML. Pure function, so it can be tested without a network. */
	public static function inspect_html( $html, $url, $keyword = '' ) {
		$r = array( 'url' => $url, 'title' => '', 'title_len' => 0, 'desc_len' => 0, 'canonical' => '', 'robots' => '', 'h1' => 0, 'h2' => 0, 'words' => 0, 'imgs' => 0, 'imgs_alt' => 0, 'links_in' => 0, 'links_out' => 0, 'schema' => array(), 'og' => 0, 'twitter_card' => 0, 'viewport' => 0, 'lang' => '', 'hreflang' => 0, 'kw_title' => null, 'kw_h1' => null, 'kw_intro' => null, 'kw_count' => null, 'size_kb' => (int) round( strlen( $html ) / 1024 ) );
		if ( '' === trim( $html ) || ! class_exists( 'DOMDocument' ) ) { return $r; }
		$prev = libxml_use_internal_errors( true ); $d = new DOMDocument(); $d->loadHTML( '<?xml encoding="utf-8"?>' . $html ); libxml_clear_errors(); libxml_use_internal_errors( $prev ); $x = new DOMXPath( $d );
		$host = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) );
		$t = $x->query( '//title' )->item( 0 ); $r['title'] = $t ? trim( $t->textContent ) : ''; $r['title_len'] = Sidcraft_RankBoost_Util::len( $r['title'] );
		foreach ( $x->query( '//meta' ) as $m ) {
			$n = Sidcraft_RankBoost_Util::lower( (string) $m->getAttribute( 'name' ) ); $pr = Sidcraft_RankBoost_Util::lower( (string) $m->getAttribute( 'property' ) ); $c = (string) $m->getAttribute( 'content' );
			if ( 'description' === $n ) { $r['desc_len'] = Sidcraft_RankBoost_Util::len( trim( $c ) ); } elseif ( 'robots' === $n ) { $r['robots'] = Sidcraft_RankBoost_Util::lower( $c ); } elseif ( 'viewport' === $n ) { $r['viewport'] = 1; } elseif ( 'twitter:card' === $n ) { $r['twitter_card'] = 1; }
			if ( 0 === strpos( $pr, 'og:' ) ) { $r['og']++; }
		}
		$cn = $x->query( '//link[@rel="canonical"]' )->item( 0 ); $r['canonical'] = $cn ? (string) $cn->getAttribute( 'href' ) : ''; $r['hreflang'] = $x->query( '//link[@rel="alternate"][@hreflang]' )->length;
		$html_el = $x->query( '//html' )->item( 0 ); $r['lang'] = $html_el ? (string) $html_el->getAttribute( 'lang' ) : '';
		foreach ( $x->query( '//script[@type="application/ld+json"]' ) as $s ) { $j = json_decode( trim( $s->textContent ), true ); if ( is_array( $j ) ) { array_walk_recursive( $j, function ( $v, $k ) use ( &$r ) { if ( '@type' === $k && is_string( $v ) ) { $r['schema'][ $v ] = $v; } } ); } }
		$r['schema'] = array_values( $r['schema'] );
		foreach ( $x->query( '//script|//style|//noscript|//nav|//footer|//aside|//header|//form|//svg' ) as $n ) { $n->parentNode->removeChild( $n ); }
		$root = $x->query( '//main|//article' )->item( 0 ); if ( ! $root ) { $root = $x->query( '//body' )->item( 0 ); } if ( ! $root ) { return $r; }
		$text = trim( preg_replace( '/\s+/u', ' ', $root->textContent ) ); $r['words'] = Sidcraft_RankBoost_Util::word_count( $text );
		$h1 = $x->query( './/h1', $root ); $r['h1'] = $h1->length; $r['h2'] = $x->query( './/h2', $root )->length;
		foreach ( $x->query( './/img', $root ) as $im ) { $r['imgs']++; if ( '' !== trim( (string) $im->getAttribute( 'alt' ) ) ) { $r['imgs_alt']++; } }
		foreach ( $x->query( './/a[@href]', $root ) as $a ) { $h = (string) $a->getAttribute( 'href' ); if ( preg_match( '~^(#|mailto:|tel:|javascript:)~i', $h ) ) { continue; } if ( preg_match( '#^(https?:)?//#i', $h ) ) { $hh = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( $h, PHP_URL_HOST ) ) ); if ( $hh === $host ) { $r['links_in']++; } else { $r['links_out']++; } } else { $r['links_in']++; } }
		$kw = Sidcraft_RankBoost_Util::lower( trim( $keyword ) );
		if ( '' !== $kw ) {
			$r['kw_title'] = false !== Sidcraft_RankBoost_Util::ipos( $r['title'], $kw ); $r['kw_h1'] = $h1->length && false !== Sidcraft_RankBoost_Util::ipos( (string) $h1->item( 0 )->textContent, $kw );
			$r['kw_intro'] = false !== Sidcraft_RankBoost_Util::ipos( Sidcraft_RankBoost_Util::sub( $text, 0, 600 ), $kw ); $r['kw_count'] = substr_count( Sidcraft_RankBoost_Util::lower( $text ), $kw );
		}
		return $r;
	}

	/** Fetch and measure a page. Other sites go through the safe fetcher (no private addresses); this site is read normally. */
	public static function fetch( $url, $keyword = '' ) {
		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) ); if ( '' === $url ) { return new WP_Error( 'sbs_c', __( 'That is not a web address.', 'sidcraft-search-boost-suite' ) ); }
		$ck = 'sidcraft_rankboost_cmp_' . md5( $url . '|' . $keyword ); $hit = get_transient( $ck ); if ( is_array( $hit ) ) { return $hit; }
		$own = Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( $url, PHP_URL_HOST ) ) ) === Sidcraft_RankBoost_Util::lower( preg_replace( '/^www\./', '', (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		$args = array( 'timeout' => 15, 'redirection' => 4, 'limit_response_size' => 2000000, 'user-agent' => 'Mozilla/5.0 (compatible; SidcraftSearchBoost; +' . home_url( '/' ) . ')' );
		$t0 = microtime( true ); $r = $own ? Sidcraft_RankBoost_Util::local_request( 'GET', $url, $args ) : wp_safe_remote_get( $url, $args ); $ms = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		if ( is_wp_error( $r ) ) { return new WP_Error( 'sbs_c', sprintf( /* translators: 1: address 2: error */ __( 'Could not read %1$s: %2$s', 'sidcraft-search-boost-suite' ), $url, $r->get_error_message() ) ); }
		$code = (int) wp_remote_retrieve_response_code( $r );
		if ( $own && $code >= 300 && $code < 400 ) { return new WP_Error( 'sbs_c', sprintf( /* translators: %s: address */ __( '%s redirects to another website. Type the address it ends at.', 'sidcraft-search-boost-suite' ), $url ) ); }
		$res = self::inspect_html( (string) wp_remote_retrieve_body( $r ), $url, $keyword ); $res['status'] = (int) wp_remote_retrieve_response_code( $r ); $res['ms'] = $ms; $res['https'] = 0 === strpos( $url, 'https://' ) ? 1 : 0;
		set_transient( $ck, $res, 6 * HOUR_IN_SECONDS ); return $res;
	}

	/** Gaps in plain words: what the competitor does better than "you". */
	public static function gaps( array $me, array $them ) {
		$g = array(); $who = wp_parse_url( $them['url'], PHP_URL_HOST );
		if ( $them['words'] > $me['words'] * 1.3 && $them['words'] > 300 ) { $g[] = sprintf( /* translators: 1: site 2: their words 3: your words */ __( '%1$s has more text: about %2$d words against your %3$d.', 'sidcraft-search-boost-suite' ), $who, $them['words'], $me['words'] ); }
		if ( $them['h2'] > $me['h2'] + 2 ) { $g[] = sprintf( /* translators: 1: site 2: their count 3: your count */ __( '%1$s breaks the page into more sections (%2$d subheadings against your %3$d).', 'sidcraft-search-boost-suite' ), $who, $them['h2'], $me['h2'] ); }
		$missing = array_diff( $them['schema'], $me['schema'] ); if ( $missing ) { $g[] = sprintf( /* translators: 1: site 2: types */ __( '%1$s uses structured data you do not: %2$s.', 'sidcraft-search-boost-suite' ), $who, implode( ', ', array_slice( $missing, 0, 6 ) ) ); }
		if ( $them['imgs'] > $me['imgs'] + 2 ) { $g[] = sprintf( /* translators: 1: site 2: their count 3: your count */ __( '%1$s has more pictures (%2$d against %3$d).', 'sidcraft-search-boost-suite' ), $who, $them['imgs'], $me['imgs'] ); }
		if ( $me['imgs'] > $me['imgs_alt'] ) { $g[] = sprintf( /* translators: %d: pictures without a description */ __( '%d of your pictures have no description (alt text).', 'sidcraft-search-boost-suite' ), $me['imgs'] - $me['imgs_alt'] ); }
		if ( $them['links_in'] > $me['links_in'] + 3 ) { $g[] = sprintf( /* translators: 1: site 2: their count 3: your count */ __( '%1$s links to more of its own pages from this page (%2$d against %3$d).', 'sidcraft-search-boost-suite' ), $who, $them['links_in'], $me['links_in'] ); }
		if ( ! empty( $them['ms'] ) && ! empty( $me['ms'] ) && $me['ms'] > $them['ms'] * 1.5 && $me['ms'] > 600 ) { $g[] = sprintf( /* translators: 1: your ms 2: their ms */ __( 'Your page answered in %1$d ms; theirs in %2$d ms.', 'sidcraft-search-boost-suite' ), $me['ms'], $them['ms'] ); }
		if ( $me['title_len'] > 62 || $me['title_len'] < 25 ) { $g[] = sprintf( /* translators: %d: characters */ __( 'Your title is %d characters; 30 to 60 reads best in search results.', 'sidcraft-search-boost-suite' ), $me['title_len'] ); }
		if ( 0 === $me['desc_len'] ) { $g[] = __( 'Your page has no meta description.', 'sidcraft-search-boost-suite' ); }
		if ( 1 !== $me['h1'] ) { $g[] = sprintf( /* translators: %d: number of H1 headings */ __( 'Your page has %d main headings (H1); one is best.', 'sidcraft-search-boost-suite' ), $me['h1'] ); }
		if ( $them['og'] > 0 && 0 === $me['og'] ) { $g[] = __( 'Your page has no social sharing tags.', 'sidcraft-search-boost-suite' ); }
		if ( false === $me['kw_title'] || false === $me['kw_h1'] ) { $g[] = __( 'Your main phrase is missing from the title or the main heading.', 'sidcraft-search-boost-suite' ); }
		return $g;
	}

	public static function ai_plan( array $me, array $others ) {
		if ( ! Sidcraft_RankBoost_Llm::ready() ) { return new WP_Error( 'sbs_nokey', __( 'Add an AI key in the AI Setup tab first.', 'sidcraft-search-boost-suite' ) ); }
		$keep = array( 'url', 'status', 'ms', 'title_len', 'desc_len', 'h1', 'h2', 'words', 'imgs', 'imgs_alt', 'links_in', 'links_out', 'schema', 'og', 'size_kb', 'kw_count' );
		$pick = function ( $a ) use ( $keep ) { return array_intersect_key( $a, array_flip( $keep ) ); };
		return Sidcraft_RankBoost_Llm::text( Sidcraft_RankBoost_Llm::persona(), 'Compare these measurements of MY page and competitor pages. Give a prioritized list of at most 8 concrete actions that would help MY page compete, each one sentence. Use only these numbers. Measurements: ' . Sidcraft_RankBoost_Llm::data( wp_json_encode( array( 'mine' => $pick( $me ), 'competitors' => array_map( $pick, $others ) ) ) ), array( 'max' => 700 ) );
	}

	public static function run( $mine, array $theirs, $keyword, $ai ) {
		$me = self::fetch( $mine, $keyword ); if ( is_wp_error( $me ) ) { return $me; }
		$others = array(); $gaps = array();
		foreach ( array_slice( $theirs, 0, 3 ) as $u ) { $t = self::fetch( $u, $keyword ); if ( is_wp_error( $t ) ) { $others[] = array( 'url' => $u, 'error' => $t->get_error_message() ); continue; } $others[] = $t; $gaps = array_merge( $gaps, self::gaps( $me, $t ) ); }
		$good = array_values( array_filter( $others, function ( $o ) { return empty( $o['error'] ); } ) );
		$out = array( 'me' => $me, 'others' => $others, 'gaps' => array_values( array_unique( $gaps ) ) );
		if ( $ai && $good ) { $p = self::ai_plan( $me, $good ); $out['plan'] = is_wp_error( $p ) ? array( 'error' => $p->get_error_message() ) : $p; }
		return $out;
	}

	public static function ajax() {
		check_ajax_referer( self::NONCE ); if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		// phpcs:disable WordPress.Security.NonceVerification -- checked above.
		$mine = isset( $_POST['mine'] ) ? esc_url_raw( wp_unslash( $_POST['mine'] ) ) : ''; $kw = isset( $_POST['kw'] ) ? sanitize_text_field( wp_unslash( $_POST['kw'] ) ) : '';
		$theirs = isset( $_POST['theirs'] ) ? array_filter( array_map( 'esc_url_raw', preg_split( '/\s+/', trim( sanitize_textarea_field( wp_unslash( $_POST['theirs'] ) ) ) ) ) ) : array(); $ai = ! empty( $_POST['ai'] );
		// phpcs:enable
		if ( '' === $mine || ! $theirs ) { wp_send_json_error( array( 'message' => __( 'Type your page address and at least one other address.', 'sidcraft-search-boost-suite' ) ) ); }
		$r = self::run( $mine, $theirs, $kw, $ai ); if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ) ); } wp_send_json_success( $r );
	}

	public static function render_tab() {
		wp_enqueue_script( 'sidcraft-sbs-compete', plugins_url( 'includes/assets/compete.js', SIDCRAFT_RANKBOOST_FILE ), array(), SIDCRAFT_RANKBOOST_VERSION, true );
		wp_add_inline_script( 'sidcraft-sbs-compete', 'window.sidcraftCmp=' . wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( self::NONCE ), 'home' => home_url( '/' ), 'ai' => Sidcraft_RankBoost_Llm::ready() ) ) . ';', 'before' );
		echo '<p>' . esc_html__( 'Compare one of your pages with up to three pages on other sites, side by side. It reads the public pages like a search engine would and lists the gaps in plain words.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Your page', 'sidcraft-search-boost-suite' ) . '</th><td><input type="url" id="sbs-cmp-mine" class="regular-text" placeholder="' . esc_attr( home_url( '/' ) ) . '"></td></tr><tr><th>' . esc_html__( 'Their pages (one per line, up to 3)', 'sidcraft-search-boost-suite' ) . '</th><td><textarea id="sbs-cmp-theirs" rows="3" class="large-text"></textarea></td></tr><tr><th>' . esc_html__( 'Main phrase (optional)', 'sidcraft-search-boost-suite' ) . '</th><td><input type="text" id="sbs-cmp-kw" class="regular-text"></td></tr></table>';
		echo '<p><label><input type="checkbox" id="sbs-cmp-ai"> ' . esc_html__( 'Also write an action list with AI (sends only the numbers, not the page text)', 'sidcraft-search-boost-suite' ) . '</label></p><p><button type="button" class="button button-primary" id="sbs-cmp-go">' . esc_html__( 'Compare', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-cmp-msg" aria-live="polite"></span></p><div id="sbs-cmp-out"></div>';
	}
}
