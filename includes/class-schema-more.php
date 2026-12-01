<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * More structured data: Easy Digital Downloads products, bbPress question-and-answer pages, FAQ data from page-builder elements,
 * import of structured data from any web page, and a checker for the structured data of a page.
 */
class Sidcraft_RankBoost_SchemaMore {

	const ACTION = 'sidcraft_rankboost_schemamore';

	public static function init() {
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'graph' ), 15, 2 );
		if ( ! is_admin() ) { return; }
		add_action( 'sidcraft_rankboost_render_tab_schematpl', array( __CLASS__, 'render_import' ), 30 );
		add_action( 'sidcraft_rankboost_render_tab_schema', array( __CLASS__, 'render_check' ), 30 );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	private static function has_type( array $graph, $type ) { foreach ( $graph as $n ) { if ( is_array( $n ) && in_array( $type, (array) ( $n['@type'] ?? array() ), true ) ) { return true; } } return false; }

	public static function graph( $graph, $c ) {
		if ( ! is_singular() || empty( $c['post'] ) ) { return $graph; }
		$post = $c['post']; $url = $c['url']; $home = home_url( '/' );
		if ( 'download' === $post->post_type && Sidcraft_RankBoost_Advanced::opt( 'edd_schema' ) && ! self::has_type( $graph, 'Product' ) ) {
			$n = self::edd_product( $post, $url, $c ); if ( $n ) { $graph[] = $n; }
		}
		if ( 'topic' === $post->post_type && Sidcraft_RankBoost_Advanced::opt( 'bbp_qa' ) && ! self::has_type( $graph, 'QAPage' ) ) {
			$n = self::qa_page( $post, $url, $home ); if ( $n ) { $graph[] = $n; }
		}
		if ( Sidcraft_RankBoost_Advanced::opt( 'builder_faq' ) && ! self::has_type( $graph, 'FAQPage' ) ) {
			$qa = self::builder_pairs( $post->ID ); if ( $qa ) { $graph[] = self::faq_node( $qa ); }
		}
		return $graph;
	}

	/* ---------- Easy Digital Downloads ---------- */

	public static function edd_product( $post, $url, $c ) {
		if ( ! function_exists( 'edd_get_download_price' ) ) { return null; }
		$cur = function_exists( 'edd_get_currency' ) ? (string) edd_get_currency() : 'USD'; $price = (float) edd_get_download_price( $post->ID );
		$p = array( '@type' => 'Product', '@id' => $url . '#product', 'name' => wp_strip_all_tags( get_the_title( $post ) ), 'url' => $url, 'description' => (string) ( $c['desc'] ?? '' ) );
		if ( ! empty( $c['image']['url'] ) ) { $p['image'] = array( $c['image']['url'] ); }
		$offer = array( '@type' => 'Offer', 'url' => $url, 'priceCurrency' => $cur, 'price' => number_format( $price, 2, '.', '' ), 'availability' => 'https://schema.org/InStock' );
		if ( function_exists( 'edd_has_variable_prices' ) && edd_has_variable_prices( $post->ID ) && function_exists( 'edd_get_variable_prices' ) ) {
			$am = array(); foreach ( (array) edd_get_variable_prices( $post->ID ) as $v ) { if ( isset( $v['amount'] ) ) { $am[] = (float) $v['amount']; } }
			if ( $am ) { $offer = array( '@type' => 'AggregateOffer', 'priceCurrency' => $cur, 'lowPrice' => number_format( min( $am ), 2, '.', '' ), 'highPrice' => number_format( max( $am ), 2, '.', '' ), 'offerCount' => count( $am ), 'availability' => 'https://schema.org/InStock' ); }
		}
		$p['offers'] = $offer;
		return $p;
	}

	/* ---------- bbPress ---------- */

	/** A QAPage for a forum topic: the topic is the question and its replies are the suggested answers. */
	public static function qa_page( $post, $url, $home ) {
		$replies = get_posts( array( 'post_type' => 'reply', 'post_parent' => $post->ID, 'post_status' => 'publish', 'posts_per_page' => 10, 'orderby' => 'date', 'order' => 'ASC', 'no_found_rows' => true ) );
		if ( ! $replies ) { return null; }
		$text = function ( $p ) { return Sidcraft_RankBoost_Util::truncate( Sidcraft_RankBoost_Util::clean( wp_strip_all_tags( strip_shortcodes( $p->post_content ) ) ), 700 ); };
		$who = function ( $p ) { $u = get_userdata( (int) $p->post_author ); return array( '@type' => 'Person', 'name' => $u ? $u->display_name : __( 'Guest', 'sidcraft-search-boost-suite' ) ); };
		$ans = array(); foreach ( $replies as $r ) { $t = $text( $r ); if ( Sidcraft_RankBoost_Util::len( $t ) < 2 ) { continue; } $ans[] = array( '@type' => 'Answer', 'text' => $t, 'dateCreated' => get_the_date( 'c', $r ), 'url' => get_permalink( $r ), 'author' => $who( $r ), 'upvoteCount' => 0 ); }
		if ( ! $ans ) { return null; }
		$q = array( '@type' => 'Question', 'name' => wp_strip_all_tags( get_the_title( $post ) ), 'text' => $text( $post ) ?: wp_strip_all_tags( get_the_title( $post ) ), 'answerCount' => count( $ans ), 'upvoteCount' => 0, 'dateCreated' => get_the_date( 'c', $post ), 'author' => $who( $post ), 'suggestedAnswer' => $ans );
		return array( '@type' => 'QAPage', '@id' => $url . '#qapage', 'url' => $url, 'name' => wp_strip_all_tags( get_the_title( $post ) ), 'isPartOf' => array( '@id' => $home . '#website' ), 'mainEntity' => $q );
	}

	/* ---------- page builders ---------- */

	/** Walk builder data and collect question and answer pairs from FAQ, accordion and toggle style items. */
	public static function find_pairs( $node, array &$out, $depth = 0 ) {
		if ( ! is_array( $node ) || $depth > 40 || count( $out ) >= 50 ) { return; }
		$q = isset( $node['question'] ) ? $node['question'] : ( $node['tab_title'] ?? ( $node['faq_question'] ?? null ) ); $a = isset( $node['answer'] ) ? $node['answer'] : ( $node['tab_content'] ?? ( $node['faq_answer'] ?? null ) );
		if ( is_string( $q ) && is_string( $a ) ) {
			$qq = Sidcraft_RankBoost_Util::clean( wp_strip_all_tags( $q ) ); $aa = Sidcraft_RankBoost_Util::clean( wp_strip_all_tags( $a ) );
			if ( Sidcraft_RankBoost_Util::len( $qq ) >= 5 && Sidcraft_RankBoost_Util::len( $aa ) >= 10 ) { $out[] = array( $qq, Sidcraft_RankBoost_Util::truncate( $aa, 600 ) ); }
		}
		foreach ( $node as $v ) { if ( is_array( $v ) ) { self::find_pairs( $v, $out, $depth + 1 ); } }
	}

	public static function builder_pairs( $post_id ) {
		$out = array();
		foreach ( array( '_sidsyn_document_data', '_elementor_data' ) as $k ) {
			$d = get_post_meta( $post_id, $k, true );
			if ( is_string( $d ) && '' !== $d ) { $j = json_decode( $d, true ); if ( is_array( $j ) ) { self::find_pairs( $j, $out ); } }
		}
		$seen = array(); $res = array(); foreach ( $out as $p ) { $key = Sidcraft_RankBoost_Util::lower( $p[0] ); if ( ! isset( $seen[ $key ] ) ) { $seen[ $key ] = 1; $res[] = $p; } }
		return $res;
	}

	public static function faq_node( array $pairs ) {
		$qa = array(); foreach ( $pairs as $p ) { $qa[] = array( '@type' => 'Question', 'name' => $p[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $p[1] ) ); }
		return array( '@type' => 'FAQPage', 'mainEntity' => $qa );
	}

	/* ---------- reading structured data from a page ---------- */

	/** The structured-data objects found in some HTML (JSON-LD blocks), flattened to a list of nodes that have an @type. */
	public static function extract( $html ) {
		$nodes = array();
		if ( preg_match_all( '#<script[^>]+type\s*=\s*["\']application/ld\+json["\'][^>]*>(.*?)</script>#is', (string) $html, $m ) ) {
			foreach ( $m[1] as $raw ) {
				$j = json_decode( trim( html_entity_decode( $raw ) ), true ); if ( ! is_array( $j ) ) { continue; }
				$list = isset( $j['@graph'] ) ? (array) $j['@graph'] : ( isset( $j['@type'] ) ? array( $j ) : $j );
				foreach ( $list as $n ) { if ( is_array( $n ) && ! empty( $n['@type'] ) ) { unset( $n['@context'] ); $nodes[] = $n; } if ( count( $nodes ) >= 40 ) { break 2; } }
			}
		}
		return $nodes;
	}

	private static function fetch( $url ) {
		$url = esc_url_raw( trim( (string) $url ), array( 'http', 'https' ) ); if ( '' === $url ) { return new WP_Error( 'sbs_sm', __( 'Type a full web address starting with http:// or https://.', 'sidcraft-search-boost-suite' ) ); }
		$r = wp_safe_remote_get( $url, array( 'timeout' => 15, 'redirection' => 3, 'limit_response_size' => 2 * MB_IN_BYTES, 'headers' => array( 'Accept' => 'text/html' ) ) );
		if ( is_wp_error( $r ) ) { return $r; }
		if ( 200 !== (int) wp_remote_retrieve_response_code( $r ) ) { /* translators: %d: HTTP status */ return new WP_Error( 'sbs_sm', sprintf( __( 'That page answered with status %d.', 'sidcraft-search-boost-suite' ), (int) wp_remote_retrieve_response_code( $r ) ) ); }
		return (string) wp_remote_retrieve_body( $r );
	}

	/* ---------- checking ---------- */

	/** What each kind of data needs (errors) and should have (warnings), by Google's guidance for rich results. */
	public static function rules() {
		return array(
			'Article' => array( array( 'headline' ), array( 'image', 'datePublished', 'author' ) ), 'BlogPosting' => array( array( 'headline' ), array( 'image', 'datePublished', 'author' ) ), 'NewsArticle' => array( array( 'headline' ), array( 'image', 'datePublished', 'author' ) ),
			'Product' => array( array( 'name' ), array( 'image', 'description', 'offers' ) ), 'Offer' => array( array( 'price', 'priceCurrency' ), array( 'availability' ) ),
			'Recipe' => array( array( 'name', 'image' ), array( 'recipeIngredient', 'recipeInstructions', 'author' ) ), 'Event' => array( array( 'name', 'startDate', 'location' ), array( 'image', 'description', 'offers' ) ),
			'FAQPage' => array( array( 'mainEntity' ), array() ), 'QAPage' => array( array( 'mainEntity' ), array() ), 'Question' => array( array( 'name' ), array( 'acceptedAnswer', 'suggestedAnswer' ) ),
			'LocalBusiness' => array( array( 'name', 'address' ), array( 'telephone', 'openingHours', 'image' ) ), 'Organization' => array( array( 'name' ), array( 'url', 'logo' ) ), 'BreadcrumbList' => array( array( 'itemListElement' ), array() ),
			'VideoObject' => array( array( 'name', 'thumbnailUrl', 'uploadDate' ), array( 'description' ) ), 'JobPosting' => array( array( 'title', 'description', 'datePosted', 'hiringOrganization' ), array( 'jobLocation', 'validThrough' ) ),
			'HowTo' => array( array( 'name', 'step' ), array( 'image' ) ), 'WebSite' => array( array( 'url' ), array( 'name' ) ), 'Person' => array( array( 'name' ), array() ),
		);
	}

	/** One result per node: type, errors (missing required), warnings (missing recommended). Offers inside products are checked too. */
	public static function check_nodes( array $nodes ) {
		$rules = self::rules(); $res = array();
		$one = function ( $n ) use ( &$one, &$res, $rules ) {
			foreach ( (array) $n['@type'] as $t ) {
				if ( ! isset( $rules[ $t ] ) ) { $res[] = array( 'type' => (string) $t, 'errors' => array(), 'warnings' => array(), 'known' => false ); continue; }
				$err = array(); $warn = array(); foreach ( $rules[ $t ][0] as $p ) { if ( empty( $n[ $p ] ) ) { $err[] = $p; } } foreach ( $rules[ $t ][1] as $p ) { if ( empty( $n[ $p ] ) ) { $warn[] = $p; } }
				if ( 'Product' === $t && empty( $n['offers'] ) && empty( $n['review'] ) && empty( $n['aggregateRating'] ) ) { $err[] = 'offers, review or aggregateRating'; }
				$res[] = array( 'type' => (string) $t, 'errors' => $err, 'warnings' => $warn, 'known' => true );
			}
			foreach ( array( 'offers', 'mainEntity', 'acceptedAnswer' ) as $k ) { if ( isset( $n[ $k ] ) && is_array( $n[ $k ] ) ) { $kids = isset( $n[ $k ]['@type'] ) ? array( $n[ $k ] ) : $n[ $k ]; foreach ( $kids as $kid ) { if ( is_array( $kid ) && ! empty( $kid['@type'] ) && 'offers' === $k ) { $one( $kid ); } } } }
		};
		foreach ( $nodes as $n ) { if ( is_array( $n ) && ! empty( $n['@type'] ) ) { $one( $n ); } }
		return $res;
	}

	/* ---------- screens ---------- */

	private static function msg() { $k = 'sidcraft_rankboost_sm_' . get_current_user_id(); $m = get_transient( $k ); if ( $m ) { delete_transient( $k ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; } }

	public static function render_check() {
		self::msg();
		echo '<h2>' . esc_html__( 'Check a page’s structured data', 'sidcraft-search-boost-suite' ) . '</h2><p class="description" style="max-width:860px">' . esc_html__( 'Reads the structured data of a page and lists what is missing for the types Google shows as rich results. Google offers no public service to run its Rich Results Test from here, so the buttons below open Google’s own test for the same page.', 'sidcraft-search-boost-suite' ) . '</p>';
		$u = isset( $_GET['check_url'] ) ? esc_url_raw( wp_unslash( $_GET['check_url'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '"><input type="hidden" name="page" value="sidcraft-search-boost-suite"><input type="hidden" name="tab" value="schema"><input type="url" name="check_url" class="regular-text" style="min-width:380px" value="' . esc_attr( $u ) . '" placeholder="' . esc_attr( home_url( '/' ) ) . '"> <button class="button">' . esc_html__( 'Check', 'sidcraft-search-boost-suite' ) . '</button></form>';
		if ( '' === $u ) { return; }
		echo '<p><a class="button" target="_blank" rel="noopener" href="' . esc_url( 'https://search.google.com/test/rich-results?url=' . rawurlencode( $u ) ) . '">' . esc_html__( 'Open Google Rich Results Test', 'sidcraft-search-boost-suite' ) . '</a> <a class="button" target="_blank" rel="noopener" href="' . esc_url( 'https://validator.schema.org/#url=' . rawurlencode( $u ) ) . '">' . esc_html__( 'Open Schema Markup Validator', 'sidcraft-search-boost-suite' ) . '</a></p>';
		$h = self::fetch( $u ); if ( is_wp_error( $h ) ) { echo '<div class="notice notice-error inline"><p>' . esc_html( $h->get_error_message() ) . '</p></div>'; return; }
		$nodes = self::extract( $h ); if ( ! $nodes ) { echo '<p><strong>' . esc_html__( 'No structured data (JSON-LD) found on that page.', 'sidcraft-search-boost-suite' ) . '</strong></p>'; return; }
		$res = self::check_nodes( $nodes ); $bad = 0; foreach ( $res as $r ) { $bad += count( $r['errors'] ); }
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Type', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Missing (needed)', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Missing (recommended)', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $res as $r ) { echo '<tr><td>' . esc_html( $r['type'] ) . ( $r['known'] ? '' : ' <span class="description">' . esc_html__( '(not checked)', 'sidcraft-search-boost-suite' ) . '</span>' ) . '</td><td style="color:#b32d2e">' . esc_html( $r['errors'] ? implode( ', ', $r['errors'] ) : '' ) . ( $r['known'] && ! $r['errors'] ? '<span style="color:#00a32a">✓</span>' : '' ) . '</td><td>' . esc_html( implode( ', ', $r['warnings'] ) ) . '</td></tr>'; }
		echo '</tbody></table>';
	}

	public static function render_import() {
		self::msg();
		echo '<h2>' . esc_html__( 'Import structured data from a web page', 'sidcraft-search-boost-suite' ) . '</h2><p class="description" style="max-width:860px">' . esc_html__( 'Found a page whose structured data you like? Read it here and add it as a template. The template is added switched off and with no pages chosen, so nothing changes until you edit the values and turn it on.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( self::ACTION ); echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="read"><input type="url" name="url" class="regular-text" style="min-width:380px" placeholder="https://example.com/some-page/"> <button class="button">' . esc_html__( 'Read it', 'sidcraft-search-boost-suite' ) . '</button></form>';
		$f = get_transient( 'sidcraft_rankboost_sm_found_' . get_current_user_id() ); if ( ! is_array( $f ) ) { return; }
		if ( empty( $f['nodes'] ) ) { echo '<p><strong>' . esc_html__( 'No structured data found on that page.', 'sidcraft-search-boost-suite' ) . '</strong></p>'; return; }
		echo '<table class="widefat striped" style="max-width:900px;margin-top:10px"><thead><tr><th>' . esc_html__( 'Type', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Start of the data', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $f['nodes'] as $i => $n ) {
			echo '<tr><td>' . esc_html( implode( ', ', (array) $n['@type'] ) ) . '</td><td><code>' . esc_html( mb_substr( (string) wp_json_encode( $n, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 0, 160 ) ) . '…</code></td><td>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( self::ACTION ); echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="add"><input type="hidden" name="i" value="' . (int) $i . '"><button class="button">' . esc_html__( 'Add as template', 'sidcraft-search-boost-suite' ) . '</button></form></td></tr>';
		}
		echo '</tbody></table><p class="description">' . esc_html( sprintf( /* translators: %s: address */ __( 'From %s', 'sidcraft-search-boost-suite' ), $f['url'] ) ) . '</p>';
	}

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::ACTION ); $do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; $uid = get_current_user_id(); $m = '';
		if ( 'read' === $do ) {
			$u = isset( $_POST['url'] ) ? esc_url_raw( wp_unslash( $_POST['url'] ), array( 'http', 'https' ) ) : ''; $h = self::fetch( $u );
			if ( is_wp_error( $h ) ) { $m = $h->get_error_message(); } else { set_transient( 'sidcraft_rankboost_sm_found_' . $uid, array( 'url' => $u, 'nodes' => self::extract( $h ) ), HOUR_IN_SECONDS ); }
		} elseif ( 'add' === $do ) {
			$f = get_transient( 'sidcraft_rankboost_sm_found_' . $uid ); $i = isset( $_POST['i'] ) ? (int) $_POST['i'] : -1;
			if ( is_array( $f ) && isset( $f['nodes'][ $i ] ) ) {
				$all = Sidcraft_RankBoost_SchemaTpl::all(); $n = $f['nodes'][ $i ];
				// phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_exclude -- "exclude" is a key of this plugin's own template data, not a query parameter.
				$all[] = array( 'name' => mb_substr( implode( ' + ', (array) $n['@type'] ) . ' (from ' . (string) wp_parse_url( $f['url'], PHP_URL_HOST ) . ')', 0, 80 ), 'on' => 0, 'json' => (string) wp_json_encode( array( $n ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ), 'include' => array(), 'exclude' => array() );
				list( $out, $problems ) = Sidcraft_RankBoost_SchemaTpl::sanitize( $all ); update_option( Sidcraft_RankBoost_SchemaTpl::OPTION, $out, false );
				$m = $problems ? implode( ' ', $problems ) : __( 'Added as a template, switched off. Open it below, replace the example values with variables, choose the pages and turn it on.', 'sidcraft-search-boost-suite' );
			} else { $m = __( 'Read the page again first.', 'sidcraft-search-boost-suite' ); }
		}
		set_transient( 'sidcraft_rankboost_sm_' . $uid, $m, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=schematpl' ) ); exit;
	}
}
