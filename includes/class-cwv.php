<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Core Web Vitals from real visitors (Chrome UX Report), per page, with the fix that belongs to each problem.
 * Needs a free API key from Google Cloud (Chrome UX Report API). A page that has too little traffic for its own data falls back to the whole site.
 */
class Sidcraft_RankBoost_Cwv {
	const CRON = 'sidcraft_rankboost_cwv';
	const DATA = 'sidcraft_rankboost_cwv_data';
	const DAILY = 40;

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'run' ) );
		add_action( 'init', function () { if ( Sidcraft_RankBoost_Google::all()['cwv_on'] && '' !== Sidcraft_RankBoost_Google::secret( 'crux_key' ) ) { if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 2400, 'daily', self::CRON ); } } else { wp_clear_scheduled_hook( self::CRON ); } } );
	}

	/** metric => array( good up to, poor above, label, unit ) */
	public static function limits() { return array( 'lcp' => array( 2500, 4000, 'LCP', 'ms' ), 'inp' => array( 200, 500, 'INP', 'ms' ), 'cls' => array( 0.1, 0.25, 'CLS', '' ), 'ttfb' => array( 800, 1800, 'TTFB', 'ms' ), 'fcp' => array( 1800, 3000, 'FCP', 'ms' ) ); }

	public static function grade( $m, $v ) { $l = self::limits()[ $m ] ?? null; if ( ! $l || null === $v ) { return ''; } return $v <= $l[0] ? 'good' : ( $v <= $l[1] ? 'ok' : 'poor' ); }

	public static function data() { $d = get_option( self::DATA, array() ); return is_array( $d ) ? $d : array(); }

	/** Ask Google about one address. Returns the record or null (no data), or WP_Error. */
	public static function fetch( $url, $origin = false ) {
		$k = Sidcraft_RankBoost_Google::secret( 'crux_key' ); if ( '' === $k ) { return new WP_Error( 'sbs_cwv', 'No key.' ); }
		$body = $origin ? array( 'origin' => untrailingslashit( home_url() ), 'formFactor' => 'PHONE' ) : array( 'url' => $url, 'formFactor' => 'PHONE' );
		$r = wp_remote_post( 'https://chromeuxreport.googleapis.com/v1/records:queryRecord?key=' . rawurlencode( $k ), array( 'timeout' => 15, 'headers' => array( 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
		if ( is_wp_error( $r ) ) { return $r; }
		$code = (int) wp_remote_retrieve_response_code( $r ); if ( 404 === $code ) { return null; }
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( 200 !== $code ) { return new WP_Error( 'sbs_cwv' . $code, (string) ( $j['error']['message'] ?? 'HTTP ' . $code ) ); }
		$m = (array) ( $j['record']['metrics'] ?? array() ); $map = array( 'lcp' => 'largest_contentful_paint', 'inp' => 'interaction_to_next_paint', 'cls' => 'cumulative_layout_shift', 'ttfb' => 'experimental_time_to_first_byte', 'fcp' => 'first_contentful_paint' ); $out = array( 'at' => time(), 'src' => $origin ? 'site' : 'page' );
		foreach ( $map as $k2 => $key ) { $p = $m[ $key ]['percentiles']['p75'] ?? null; $out[ $k2 ] = null === $p ? null : (float) $p; }
		return $out;
	}

	/** Check up to DAILY pages (best-known pages first), each at most once a week. */
	public static function run() {
		$d = self::data(); $n = 0; $urls = array();
		if ( Sidcraft_RankBoost_Google::connected() ) { foreach ( Sidcraft_RankBoost_Gsc::top_pages( 80 ) as $r ) { $urls[] = $r['url']; } }
		if ( count( $urls ) < 20 ) { foreach ( get_posts( array( 'numberposts' => 40, 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'orderby' => 'modified', 'fields' => 'ids', 'no_found_rows' => true ) ) as $id ) { $urls[] = get_permalink( $id ); } }
		foreach ( array_unique( $urls ) as $u ) {
			if ( $n >= self::DAILY ) { break; } $h = Sidcraft_RankBoost_Gsc::hash( $u );
			if ( isset( $d[ $h ] ) && time() - (int) $d[ $h ]['at'] < 6 * DAY_IN_SECONDS ) { continue; }
			$rec = self::fetch( $u ); $n++;
			if ( is_wp_error( $rec ) ) { if ( in_array( $rec->get_error_code(), array( 'sbs_cwv400', 'sbs_cwv403', 'sbs_cwv429' ), true ) ) { update_option( 'sidcraft_rankboost_cwv_err', $rec->get_error_message(), false ); break; } continue; }
			if ( null === $rec ) { $site = isset( $d['site'] ) && time() - (int) $d['site']['at'] < 6 * DAY_IN_SECONDS ? $d['site'] : self::fetch( '', true ); if ( is_array( $site ) ) { $d['site'] = $site; $rec = $site; } else { $rec = array( 'at' => time(), 'src' => 'none' ); } }
			$rec['u'] = $u; $d[ $h ] = $rec;
		}
		update_option( self::DATA, $d, false ); if ( $n ) { delete_option( 'sidcraft_rankboost_cwv_err' ); }
		return $n;
	}

	public static function record( $post ) { $d = self::data(); $h = Sidcraft_RankBoost_Gsc::hash( get_permalink( $post ) ); return $d[ $h ] ?? null; }

	/** One line such as "LCP 2.1 s good · INP 180 ms good · CLS 0.04 good". */
	public static function summary( $post ) {
		$r = self::record( $post ); if ( ! $r || 'none' === ( $r['src'] ?? '' ) ) { return ''; }
		$parts = array();
		foreach ( self::limits() as $m => $l ) { if ( ! isset( $r[ $m ] ) || null === $r[ $m ] || ! in_array( $m, array( 'lcp', 'inp', 'cls' ), true ) ) { continue; } $v = $r[ $m ]; $txt = 'cls' === $m ? number_format( $v, 2 ) : ( $v >= 1000 ? number_format( $v / 1000, 1 ) . ' s' : round( $v ) . ' ms' ); $parts[] = $l[2] . ' ' . $txt . ' (' . self::grade( $m, $v ) . ')'; }
		return $parts ? implode( ' · ', $parts ) . ( 'site' === ( $r['src'] ?? '' ) ? ' [' . __( 'whole site', 'sidcraft-search-boost-suite' ) . ']' : '' ) : '';
	}

	/** What to do about each poor or borderline metric, using what this plugin can do for the page. */
	public static function tips( $post, array $r ) {
		$tips = array(); $post = get_post( $post ); $speed = admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=speed' ); $cache = class_exists( 'Sidcraft_RankBoost_Speed' ) ? ! empty( Sidcraft_RankBoost_Speed::all()['cache'] ) : false;
		$g = function ( $m ) use ( $r ) { return self::grade( $m, $r[ $m ] ?? null ); };
		if ( in_array( $g( 'ttfb' ), array( 'ok', 'poor' ), true ) || in_array( $g( 'lcp' ), array( 'poor' ), true ) ) { if ( ! $cache ) { $tips[] = array( __( 'The server answers slowly. Turn on the page cache: visitors then get a saved copy of the page.', 'sidcraft-search-boost-suite' ), $speed ); } else { $tips[] = array( __( 'The page cache is on but the server is still slow: check hosting resources, PHP version and heavy plugins (Speed & Database > Debug).', 'sidcraft-search-boost-suite' ), $speed ); } }
		if ( in_array( $g( 'lcp' ), array( 'ok', 'poor' ), true ) && $post ) {
			$id = get_post_thumbnail_id( $post ); $f = $id ? get_attached_file( $id ) : ''; if ( $f && is_readable( $f ) && filesize( $f ) > 250 * 1024 ) { /* translators: %d: size in KB */ $tips[] = array( sprintf( __( 'The featured image is %d KB. Compress it or use WebP; it is usually the largest element.', 'sidcraft-search-boost-suite' ), round( filesize( $f ) / 1024 ) ), get_edit_post_link( $post ) ); }
			if ( class_exists( 'Sidcraft_RankBoost_Speed' ) && empty( Sidcraft_RankBoost_Speed::all()['min_css'] ) ) { $tips[] = array( __( 'Turn on CSS and JavaScript minify so the page can paint sooner.', 'sidcraft-search-boost-suite' ), $speed ); }
		}
		if ( in_array( $g( 'cls' ), array( 'ok', 'poor' ), true ) && $post ) { $n = 0; if ( preg_match_all( '#<img\b[^>]*>#i', (string) $post->post_content, $m ) ) { foreach ( $m[0] as $img ) { if ( ! preg_match( '/\swidth=/i', $img ) || ! preg_match( '/\sheight=/i', $img ) ) { $n++; } } } /* translators: %d: number of images */ $tips[] = array( $n ? sprintf( _n( '%d image has no width and height, so the page jumps while it loads. Set both.', '%d images have no width and height, so the page jumps while they load. Set both.', $n, 'sidcraft-search-boost-suite' ), $n ) : __( 'The layout shifts while loading. Reserve space for images, embeds, ads and web fonts.', 'sidcraft-search-boost-suite' ), $post ? get_edit_post_link( $post ) : '' ); }
		if ( in_array( $g( 'inp' ), array( 'ok', 'poor' ), true ) ) { $tips[] = array( __( 'The page reacts slowly to taps and clicks. Remove heavy scripts (chat widgets, trackers, sliders) or delay them until the visitor interacts.', 'sidcraft-search-boost-suite' ), $speed ); }
		return $tips;
	}
}
