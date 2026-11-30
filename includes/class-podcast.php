<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Podcast RSS feed for Apple Podcasts, Spotify and other directories. Pick the content type (and optionally a category or tag) that holds
 * your episodes; each episode gets an audio address, length and numbers in a box in the editor. The feed is at /feed/sidcraft-podcast/.
 */
class Sidcraft_RankBoost_Podcast {
	const OPTION = 'sidcraft_rankboost_pod';
	const FEED   = 'sidcraft-podcast';
	const NONCE  = 'sidcraft_rankboost_pod_box';
	const MIME   = array( 'mp3' => 'audio/mpeg', 'm4a' => 'audio/x-m4a', 'aac' => 'audio/aac', 'ogg' => 'audio/ogg', 'oga' => 'audio/ogg', 'wav' => 'audio/wav', 'mp4' => 'video/mp4', 'm4v' => 'video/x-m4v' );

	public static function defaults() { return array( 'on' => 0, 'title' => '', 'desc' => '', 'author' => '', 'owner_email' => '', 'image' => '', 'category' => '', 'explicit' => 'false', 'lang' => '', 'type' => 'episodic', 'copyright' => '', 'post_type' => 'post', 'term' => '', 'limit' => 100 ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $o = array();
		$o['on'] = empty( $in['on'] ) ? 0 : 1;
		foreach ( array( 'title', 'author', 'category', 'copyright', 'lang' ) as $k ) { $o[ $k ] = Sidcraft_RankBoost_Util::sub( sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ), 0, 120 ); }
		$o['desc'] = Sidcraft_RankBoost_Util::sub( sanitize_textarea_field( (string) ( $in['desc'] ?? '' ) ), 0, 4000 );
		$o['owner_email'] = is_email( $in['owner_email'] ?? '' ) ? sanitize_email( $in['owner_email'] ) : '';
		$o['image'] = esc_url_raw( trim( (string) ( $in['image'] ?? '' ) ), array( 'http', 'https' ) );
		$o['explicit'] = in_array( $in['explicit'] ?? '', array( 'true', 'false' ), true ) ? $in['explicit'] : 'false';
		$o['type'] = in_array( $in['type'] ?? '', array( 'episodic', 'serial' ), true ) ? $in['type'] : 'episodic';
		$o['post_type'] = in_array( $in['post_type'] ?? '', Sidcraft_RankBoost_Util::post_types(), true ) ? $in['post_type'] : 'post';
		$o['term'] = preg_match( '/^[a-z0-9_\-]+:[A-Za-z0-9_\-]+$/', trim( (string) ( $in['term'] ?? '' ) ) ) ? trim( (string) $in['term'] ) : '';
		$o['limit'] = max( 10, min( 500, (int) ( $in['limit'] ?? 100 ) ) );
		if ( (int) $o['on'] !== (int) self::all()['on'] ) { delete_option( 'rewrite_rules' ); } // the feed address needs fresh rewrite rules.
		return $o;
	}

	public static function init() {
		add_action( 'init', function () { if ( self::all()['on'] ) { add_feed( self::FEED, array( __CLASS__, 'feed' ) ); } } );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'save' ), 10, 2 );
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'graph' ), 25, 2 );
		add_action( 'wp_head', array( __CLASS__, 'discover' ), 5 );
	}
	public static function url() { return get_feed_link( self::FEED ); }
	/** Lets podcast apps find the feed from the home page. */
	public static function discover() { if ( self::all()['on'] && is_front_page() ) { echo '<link rel="alternate" type="application/rss+xml" title="' . esc_attr( self::all()['title'] ?: get_bloginfo( 'name' ) ) . '" href="' . esc_url( self::url() ) . '" />' . "\n"; } }

	/* ---------- the episode box ---------- */

	private static function meta( $id ) { $o = array(); foreach ( array( 'audio', 'duration', 'episode', 'season', 'explicit', 'etype', 'image', 'summary' ) as $k ) { $o[ $k ] = trim( (string) get_post_meta( $id, '_sidcraft_rankboost_pod_' . $k, true ) ); } return $o; }
	public static function add_box() { $o = self::all(); if ( $o['on'] ) { add_meta_box( 'sidcraft_rankboost_pod', __( 'Podcast episode', 'sidcraft-search-boost-suite' ), array( __CLASS__, 'box' ), $o['post_type'], 'normal', 'default' ); } }
	public static function box( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE . '_n' ); $m = self::meta( $post->ID );
		$row = function ( $label, $k, $html ) { echo '<tr><th style="width:200px"><label for="sbs-pod-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>' . $html . '</td></tr>'; }; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts below.
		$in = function ( $k, $type = 'text' ) use ( $m ) { return '<input type="' . esc_attr( $type ) . '" id="sbs-pod-' . esc_attr( $k ) . '" name="sbs_pod[' . esc_attr( $k ) . ']" value="' . esc_attr( $m[ $k ] ) . '" class="regular-text">'; };
		echo '<table class="form-table" role="presentation">';
		$row( __( 'Audio file address', 'sidcraft-search-boost-suite' ), 'audio', $in( 'audio', 'url' ) . '<p class="description">' . esc_html__( 'Link to the .mp3 or .m4a file (from the media library or your host). If empty, the first audio file linked or embedded in the post is used.', 'sidcraft-search-boost-suite' ) . '</p>' );
		$row( __( 'Length (hh:mm:ss or minutes:seconds)', 'sidcraft-search-boost-suite' ), 'duration', $in( 'duration' ) ); $row( __( 'Episode number', 'sidcraft-search-boost-suite' ), 'episode', $in( 'episode', 'number' ) ); $row( __( 'Season number', 'sidcraft-search-boost-suite' ), 'season', $in( 'season', 'number' ) );
		$row( __( 'Episode type', 'sidcraft-search-boost-suite' ), 'etype', '<select id="sbs-pod-etype" name="sbs_pod[etype]">' . implode( '', array_map( function ( $k, $l ) use ( $m ) { return '<option value="' . esc_attr( $k ) . '" ' . selected( $m['etype'] ?: 'full', $k, false ) . '>' . esc_html( $l ) . '</option>'; }, array( 'full', 'trailer', 'bonus' ), array( __( 'Full episode', 'sidcraft-search-boost-suite' ), __( 'Trailer', 'sidcraft-search-boost-suite' ), __( 'Bonus', 'sidcraft-search-boost-suite' ) ) ) ) . '</select>' );
		$row( __( 'Explicit', 'sidcraft-search-boost-suite' ), 'explicit', '<select id="sbs-pod-explicit" name="sbs_pod[explicit]">' . implode( '', array_map( function ( $k, $l ) use ( $m ) { return '<option value="' . esc_attr( $k ) . '" ' . selected( $m['explicit'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }, array( '', 'true', 'false' ), array( __( 'Same as the show', 'sidcraft-search-boost-suite' ), __( 'Yes', 'sidcraft-search-boost-suite' ), __( 'No', 'sidcraft-search-boost-suite' ) ) ) ) . '</select>' );
		$row( __( 'Episode picture (optional)', 'sidcraft-search-boost-suite' ), 'image', $in( 'image', 'url' ) ); $row( __( 'Summary (optional)', 'sidcraft-search-boost-suite' ), 'summary', '<textarea id="sbs-pod-summary" name="sbs_pod[summary]" rows="3" class="large-text">' . esc_textarea( $m['summary'] ) . '</textarea>' );
		echo '</table>';
	}
	public static function save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE . '_n' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_n' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		$in = isset( $_POST['sbs_pod'] ) && is_array( $_POST['sbs_pod'] ) ? wp_unslash( $_POST['sbs_pod'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitised below.
		foreach ( array( 'audio', 'duration', 'episode', 'season', 'explicit', 'etype', 'image', 'summary' ) as $k ) {
			$v = (string) ( $in[ $k ] ?? '' );
			if ( in_array( $k, array( 'audio', 'image' ), true ) ) { $v = esc_url_raw( trim( $v ), array( 'http', 'https' ) ); }
			elseif ( 'duration' === $k ) { $v = preg_match( '/^\d{1,3}(:\d{1,2}){0,2}$/', trim( $v ) ) ? trim( $v ) : ( ctype_digit( trim( $v ) ) ? trim( $v ) : '' ); }
			elseif ( in_array( $k, array( 'episode', 'season' ), true ) ) { $v = ctype_digit( trim( $v ) ) ? (string) (int) $v : ''; }
			elseif ( 'explicit' === $k ) { $v = in_array( $v, array( 'true', 'false' ), true ) ? $v : ''; }
			elseif ( 'etype' === $k ) { $v = in_array( $v, array( 'trailer', 'bonus' ), true ) ? $v : ''; }
			else { $v = sanitize_textarea_field( $v ); }
			if ( '' === $v ) { delete_post_meta( $post_id, '_sidcraft_rankboost_pod_' . $k ); } else { update_post_meta( $post_id, '_sidcraft_rankboost_pod_' . $k, $v ); }
		}
	}

	/* ---------- episode data ---------- */

	/** The audio address of an episode: the field, or the first audio link or tag in the post. */
	public static function audio_url( $post ) {
		$m = self::meta( $post->ID ); if ( '' !== $m['audio'] ) { return $m['audio']; }
		if ( preg_match( '#<audio[^>]+src=["\']([^"\']+)#i', $post->post_content, $x ) || preg_match( '#(?:href|src)=["\']([^"\']+\.(?:mp3|m4a|aac|ogg|oga|wav)(?:\?[^"\']*)?)["\']#i', $post->post_content, $x ) ) { return esc_url_raw( $x[1] ); }
		return '';
	}
	public static function mime( $url ) { $ext = strtolower( pathinfo( (string) wp_parse_url( $url, PHP_URL_PATH ), PATHINFO_EXTENSION ) ); return self::MIME[ $ext ] ?? ''; }
	public static function length( $url ) { $id = attachment_url_to_postid( $url ); $f = $id ? get_attached_file( $id ) : ''; return ( $f && is_readable( $f ) ) ? (int) filesize( $f ) : 0; }
	/** "1:02:03", "12:30" or "750" to seconds. */
	public static function seconds( $d ) { $p = array_map( 'intval', explode( ':', (string) $d ) ); $n = count( $p ); return 3 === $n ? $p[0] * 3600 + $p[1] * 60 + $p[2] : ( 2 === $n ? $p[0] * 60 + $p[1] : ( 1 === $n ? $p[0] : 0 ) ); }
	private static function iso( $sec ) { return $sec > 0 ? 'PT' . ( intdiv( $sec, 3600 ) ? intdiv( $sec, 3600 ) . 'H' : '' ) . ( intdiv( $sec % 3600, 60 ) ? intdiv( $sec % 3600, 60 ) . 'M' : '' ) . ( $sec % 60 ? ( $sec % 60 ) . 'S' : '' ) : ''; }

	public static function episodes() {
		$o = self::all(); $args = array( 'post_type' => $o['post_type'], 'post_status' => 'publish', 'numberposts' => (int) $o['limit'], 'orderby' => 'date', 'order' => 'DESC', 'has_password' => false, 'no_found_rows' => true );
		if ( '' !== $o['term'] ) { list( $tax, $slug ) = explode( ':', $o['term'], 2 ); if ( taxonomy_exists( $tax ) ) { $args['tax_query'] = array( array( 'taxonomy' => $tax, 'field' => 'slug', 'terms' => $slug ) ); } } // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- one taxonomy filter chosen by the site owner, at most 500 episodes.
		$out = array(); foreach ( get_posts( $args ) as $p ) { if ( '' !== self::audio_url( $p ) && '' !== self::mime( self::audio_url( $p ) ) ) { $out[] = $p; } }
		return $out;
	}

	/* ---------- the feed ---------- */

	private static function x( $s ) { return esc_xml( wp_strip_all_tags( (string) $s ) ); }
	private static function cdata( $s ) { return '<![CDATA[' . str_replace( ']]>', ']]&gt;', (string) $s ) . ']]>'; }

	public static function feed() {
		$o = self::all(); $title = $o['title'] ?: get_bloginfo( 'name' ); $lang = $o['lang'] ?: get_bloginfo( 'language' ); $author = $o['author'] ?: $title; $desc = $o['desc'] ?: ( get_bloginfo( 'description' ) ?: $title );
		header( 'Content-Type: application/rss+xml; charset=' . get_option( 'blog_charset' ) ); header( 'X-Robots-Tag: noindex, follow' );
		echo '<?xml version="1.0" encoding="' . esc_attr( get_option( 'blog_charset' ) ) . '"?>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- escaped.
		echo '<rss version="2.0" xmlns:itunes="http://www.itunes.com/dtds/podcast-1.0.dtd" xmlns:content="http://purl.org/rss/1.0/modules/content/" xmlns:atom="http://www.w3.org/2005/Atom"><channel>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed text.
		$ch = '<title>' . self::x( $title ) . '</title><link>' . esc_url( home_url( '/' ) ) . '</link><atom:link href="' . esc_url( self::url() ) . '" rel="self" type="application/rss+xml"/><description>' . self::x( $desc ) . '</description><language>' . self::x( $lang ) . '</language>';
		if ( '' !== $o['copyright'] ) { $ch .= '<copyright>' . self::x( $o['copyright'] ) . '</copyright>'; }
		$ch .= '<itunes:author>' . self::x( $author ) . '</itunes:author><itunes:summary>' . self::x( $desc ) . '</itunes:summary><itunes:explicit>' . esc_xml( $o['explicit'] ) . '</itunes:explicit><itunes:type>' . esc_xml( $o['type'] ) . '</itunes:type>';
		if ( '' !== $o['owner_email'] ) { $ch .= '<itunes:owner><itunes:name>' . self::x( $author ) . '</itunes:name><itunes:email>' . esc_xml( $o['owner_email'] ) . '</itunes:email></itunes:owner>'; }
		if ( '' !== $o['image'] ) { $ch .= '<itunes:image href="' . esc_url( $o['image'] ) . '"/><image><url>' . esc_url( $o['image'] ) . '</url><title>' . self::x( $title ) . '</title><link>' . esc_url( home_url( '/' ) ) . '</link></image>'; }
		if ( '' !== $o['category'] ) { $ch .= '<itunes:category text="' . esc_attr( $o['category'] ) . '"/>'; }
		echo $ch; // phpcs:ignore WordPress.Security.EscapeOutput -- every value escaped when built above.
		foreach ( self::episodes() as $p ) {
			$m = self::meta( $p->ID ); $a = self::audio_url( $p ); $sum = $m['summary'] ?: Sidcraft_RankBoost_Meta::auto_description_plain( $p ); $img = $m['image'] ?: (string) get_the_post_thumbnail_url( $p, 'full' );
			$it = '<item><title>' . self::x( get_the_title( $p ) ) . '</title><link>' . esc_url( get_permalink( $p ) ) . '</link><guid isPermaLink="false">' . esc_xml( get_permalink( $p ) ) . '</guid><pubDate>' . esc_xml( get_post_time( 'r', true, $p ) ) . '</pubDate>';
			$full = apply_filters( 'the_content', $p->post_content ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WordPress's own filter for post text.
			$it .= '<description>' . self::cdata( wp_strip_all_tags( $sum ) ) . '</description><content:encoded>' . self::cdata( wp_kses_post( $full ) ) . '</content:encoded>';
			$it .= '<enclosure url="' . esc_url( $a ) . '" length="' . (int) self::length( $a ) . '" type="' . esc_attr( self::mime( $a ) ) . '"/><itunes:summary>' . self::x( $sum ) . '</itunes:summary>';
			if ( '' !== $m['duration'] ) { $it .= '<itunes:duration>' . (int) self::seconds( $m['duration'] ) . '</itunes:duration>'; }
			if ( '' !== $m['episode'] ) { $it .= '<itunes:episode>' . (int) $m['episode'] . '</itunes:episode>'; } if ( '' !== $m['season'] ) { $it .= '<itunes:season>' . (int) $m['season'] . '</itunes:season>'; }
			$it .= '<itunes:episodeType>' . esc_xml( $m['etype'] ?: 'full' ) . '</itunes:episodeType><itunes:explicit>' . esc_xml( $m['explicit'] ?: $o['explicit'] ) . '</itunes:explicit>';
			if ( '' !== $img ) { $it .= '<itunes:image href="' . esc_url( $img ) . '"/>'; }
			echo $it . '</item>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- every value escaped when built above.
		}
		echo '</channel></rss>';
	}

	/** PodcastEpisode structured data on episode pages. */
	public static function graph( $graph, $c ) {
		$o = self::all(); $p = $c['post'] ?? null; if ( ! $o['on'] || ! $p instanceof WP_Post || ! is_singular( $o['post_type'] ) || $p->post_type !== $o['post_type'] ) { return $graph; }
		$a = self::audio_url( $p ); if ( '' === $a || '' === self::mime( $a ) ) { return $graph; } $m = self::meta( $p->ID ); $url = $c['url'] ?? get_permalink( $p );
		$n = array( '@type' => 'PodcastEpisode', '@id' => $url . '#episode', 'name' => get_the_title( $p ), 'url' => $url, 'datePublished' => get_the_date( 'c', $p ), 'description' => Sidcraft_RankBoost_Meta::auto_description_plain( $p ), 'associatedMedia' => array( '@type' => 'AudioObject', 'contentUrl' => $a, 'encodingFormat' => self::mime( $a ) ), 'partOfSeries' => array( '@type' => 'PodcastSeries', 'name' => $o['title'] ?: get_bloginfo( 'name' ), 'url' => home_url( '/' ) ) );
		if ( '' !== $m['episode'] ) { $n['episodeNumber'] = (int) $m['episode']; } $iso = self::iso( self::seconds( $m['duration'] ) ); if ( '' !== $iso ) { $n['timeRequired'] = $iso; }
		$graph[] = $n; return $graph;
	}

	public static function render_tab() {
		$o = self::all(); $n = self::OPTION; $in = function ( $k, $type = 'text' ) use ( $o, $n ) { return '<input type="' . esc_attr( $type ) . '" class="regular-text" name="' . esc_attr( $n ) . '[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $o[ $k ] ) . '">'; };
		$row = function ( $l, $h, $d = '' ) { echo '<tr><th style="width:240px">' . esc_html( $l ) . '</th><td>' . $h . ( $d ? '<p class="description">' . esc_html( $d ) . '</p>' : '' ) . '</td></tr>'; }; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		echo '<p>' . esc_html__( 'Publish a podcast feed that Apple Podcasts, Spotify and other directories can read. Each episode is a post (or another content type) with an audio file.', 'sidcraft-search-boost-suite' ) . '</p><form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_pod_group' ); echo '<table class="form-table" role="presentation">';
		$row( __( 'Turn on', 'sidcraft-search-boost-suite' ), '<label><input type="checkbox" name="' . esc_attr( $n ) . '[on]" value="1" ' . checked( ! empty( $o['on'] ), true, false ) . '> ' . esc_html__( 'Publish the podcast feed', 'sidcraft-search-boost-suite' ) . '</label>' );
		$row( __( 'Show title', 'sidcraft-search-boost-suite' ), $in( 'title' ) ); $row( __( 'Description', 'sidcraft-search-boost-suite' ), '<textarea class="large-text" rows="3" name="' . esc_attr( $n ) . '[desc]">' . esc_textarea( $o['desc'] ) . '</textarea>' ); $row( __( 'Author', 'sidcraft-search-boost-suite' ), $in( 'author' ) ); $row( __( 'Owner email', 'sidcraft-search-boost-suite' ), $in( 'owner_email', 'email' ), __( 'Apple Podcasts uses it to confirm that the show is yours. It is visible in the feed.', 'sidcraft-search-boost-suite' ) );
		$row( __( 'Cover picture address', 'sidcraft-search-boost-suite' ), $in( 'image', 'url' ), __( 'A square image between 1400 and 3000 pixels, JPG or PNG.', 'sidcraft-search-boost-suite' ) ); $row( __( 'Category', 'sidcraft-search-boost-suite' ), $in( 'category' ), __( 'One of Apple’s categories, for example Technology or Business.', 'sidcraft-search-boost-suite' ) );
		$row( __( 'Contains adult content', 'sidcraft-search-boost-suite' ), '<select name="' . esc_attr( $n ) . '[explicit]"><option value="false" ' . selected( $o['explicit'], 'false', false ) . '>' . esc_html__( 'No', 'sidcraft-search-boost-suite' ) . '</option><option value="true" ' . selected( $o['explicit'], 'true', false ) . '>' . esc_html__( 'Yes', 'sidcraft-search-boost-suite' ) . '</option></select>' );
		$row( __( 'Show type', 'sidcraft-search-boost-suite' ), '<select name="' . esc_attr( $n ) . '[type]"><option value="episodic" ' . selected( $o['type'], 'episodic', false ) . '>' . esc_html__( 'Episodic (newest first)', 'sidcraft-search-boost-suite' ) . '</option><option value="serial" ' . selected( $o['type'], 'serial', false ) . '>' . esc_html__( 'Serial (listen in order)', 'sidcraft-search-boost-suite' ) . '</option></select>' ); $row( __( 'Language code', 'sidcraft-search-boost-suite' ), $in( 'lang' ), __( 'For example en-US. Empty uses the site language.', 'sidcraft-search-boost-suite' ) ); $row( __( 'Copyright', 'sidcraft-search-boost-suite' ), $in( 'copyright' ) );
		$sel = '<select name="' . esc_attr( $n ) . '[post_type]">'; foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { $po = get_post_type_object( $pt ); if ( $po ) { $sel .= '<option value="' . esc_attr( $pt ) . '" ' . selected( $o['post_type'], $pt, false ) . '>' . esc_html( $po->labels->name ) . '</option>'; } } $sel .= '</select>';
		$row( __( 'Episodes are', 'sidcraft-search-boost-suite' ), $sel . ' ' . esc_html__( 'only in', 'sidcraft-search-boost-suite' ) . ' ' . $in( 'term' ), __( 'Optional: taxonomy:slug, for example category:podcast. Empty = all of that content type.', 'sidcraft-search-boost-suite' ) ); $row( __( 'Most recent episodes', 'sidcraft-search-boost-suite' ), '<input type="number" min="10" max="500" name="' . esc_attr( $n ) . '[limit]" value="' . (int) $o['limit'] . '">' );
		echo '</table>'; submit_button(); echo '</form>';
		if ( $o['on'] ) { $eps = self::episodes(); echo '<p><strong>' . esc_html__( 'Feed address:', 'sidcraft-search-boost-suite' ) . '</strong> <a href="' . esc_url( self::url() ) . '" target="_blank" rel="noopener">' . esc_html( self::url() ) . '</a><br>' . esc_html( sprintf( /* translators: %d: number of episodes */ _n( '%d episode is ready (it has an audio file).', '%d episodes are ready (they have an audio file).', count( $eps ), 'sidcraft-search-boost-suite' ), count( $eps ) ) ) . '</p><p class="description">' . esc_html__( 'Submit the feed address in Apple Podcasts Connect and Spotify for Creators. File sizes are filled in for files in your media library; for files on another host the size is left at 0, which directories accept.', 'sidcraft-search-boost-suite' ) . '</p>'; }
	}
}
