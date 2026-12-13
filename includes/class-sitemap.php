<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Improves the sitemap WordPress already builds: last-modified dates, no noindex URLs, and friendly aliases. */
class Sidcraft_RankBoost_Sitemap {

	public static function init() {
		if ( ! Sidcraft_RankBoost_Settings::on( 'sitemap' ) ) { add_action( 'init', function () { wp_clear_scheduled_hook( self::CRON ); } ); return; }
		// Never override WordPress or another plugin's decision to switch sitemaps off
		// (for example when Settings > Reading > "Discourage search engines" is on).
		if ( self::own() ) {
			// Our own /sitemap.xml replaces the WordPress one, so search engines are given a single sitemap.
			add_filter( 'wp_sitemaps_enabled', '__return_false' );
			add_action( 'template_redirect', array( __CLASS__, 'serve' ), 0 );
			add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 20, 2 );
			foreach ( array( 'transition_post_status', 'deleted_post', 'created_term', 'edited_term', 'delete_term', 'update_option_' . Sidcraft_RankBoost_Settings::OPTION ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'bump' ) );
			}
			add_action( self::CRON, array( 'Sidcraft_RankBoost_IndexNow', 'cron_send' ) );
			add_action( self::WRITE, array( __CLASS__, 'write_files' ) );
			add_action( 'init', array( __CLASS__, 'plan_send' ) ); // not earlier: scheduling reads the cron schedules, which other plugins translate.
			foreach ( array( 'added_post_meta', 'updated_post_meta', 'deleted_post_meta' ) as $hook ) {
				add_action( $hook, array( __CLASS__, 'meta_changed' ), 10, 3 );
			}
			return;
		}
		add_filter( 'wp_sitemaps_posts_entry', array( __CLASS__, 'entry' ), 10, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'query' ), 10, 2 );
		add_filter( 'wp_sitemaps_add_provider', array( __CLASS__, 'provider' ), 10, 2 );
		add_filter( 'wp_sitemaps_taxonomies', array( __CLASS__, 'taxonomies' ) );
		add_filter( 'wp_sitemaps_taxonomies_query_args', array( __CLASS__, 'term_query' ) );
		add_action( 'template_redirect', array( __CLASS__, 'aliases' ), 1 );
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 20, 2 );
	}

	public static function entry( $entry, $post ) {
		$entry['lastmod'] = get_post_modified_time( 'c', true, $post );
		return $entry;
	}

	/** Pages not marked noindex. The block editor stores an unticked box as an empty value, so "has no value stored" is not enough. */
	private static function indexable() {
		return array( 'relation' => 'OR', array( 'key' => '_sidcraft_rankboost_noindex', 'compare' => 'NOT EXISTS' ), array( 'key' => '_sidcraft_rankboost_noindex', 'value' => '1', 'compare' => '!=' ) );
	}

	public static function query( $args, $type ) {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- hides noindex pages from the sitemap.
		$args['meta_query']   = isset( $args['meta_query'] ) ? $args['meta_query'] : array();
		$args['meta_query'][] = self::indexable();
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
		return $args;
	}

	public static function provider( $provider, $name ) {
		// Hide the "users" sitemap on single-author sites: those pages are thin and redirected.
		if ( 'users' === $name && Sidcraft_RankBoost_Settings::on( 'redirect_author' ) && (int) count_users()['total_users'] <= 1 ) { return false; }
		return $provider;
	}

	public static function taxonomies( $taxes ) {
		unset( $taxes['post_format'] );
		return $taxes;
	}

	public static function term_query( $args ) {
		$args['hide_empty'] = true;
		return $args;
	}

	/** True when Sidcraft builds the sitemap itself (no other SEO plugin, option on, site is public). */
	public static function own() {
		return Sidcraft_RankBoost_Settings::on( 'sitemap' ) && Sidcraft_RankBoost_Settings::on( 'sitemap_own' ) && ! Sidcraft_RankBoost_Util::other_seo_plugin() && (bool) get_option( 'blog_public' );
	}

	/** The sitemap address to give search engines. */
	public static function index_url() {
		if ( self::own() ) { return self::file_url( 'index' ); }
		return self::core_index_url();
	}

	/** The URL WordPress itself uses for the sitemap index, so subdirectory and plain-permalink installs work. */
	public static function core_index_url() {
		if ( function_exists( 'wp_sitemaps_enabled' ) && ! wp_sitemaps_enabled() ) { return ''; }
		$url = function_exists( 'get_sitemap_url' ) ? get_sitemap_url( 'index' ) : '';
		return $url ? $url : '';
	}

	public static function aliases() {
		$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		$rel  = '/' . ltrim( substr( (string) $path, strlen( $home ) ), '/' );
		if ( in_array( $rel, array( '/sitemap.xml', '/sitemap_index.xml', '/sitemap-index.xml' ), true ) ) {
			$index = self::index_url();
			if ( $index ) {
				wp_safe_redirect( $index, 301 );
				exit;
			}
		}
	}

	public static function robots( $output, $public ) {
		if ( ! $public ) { return $output; }
		$index = self::index_url();
		if ( $index && false === stripos( $output, 'Sitemap:' ) ) {
			$output .= "\nSitemap: " . $index . "\n";
		}
		return $output;
	}

	/* ---------- own sitemap generator ---------- */

	const CRON  = 'sidcraft_rankboost_sitemap_send';
	const WRITE = 'sidcraft_rankboost_sitemap_write';
	const MARK  = '<!-- Sidcraft Search Boost Suite sitemap -->';
	const PER_FILE = 1000; // URLs per child sitemap (the limit is 50,000; smaller files load fast).

	/** Address of the index ("index") or of a child file such as "p-page-1". */
	public static function file_url( $name ) {
		if ( get_option( 'permalink_structure' ) || self::file_mode() ) {
			return home_url( '/' . ( 'index' === $name ? 'sitemap.xml' : 'sitemap-' . $name . '.xml' ) );
		}
		return add_query_arg( 'sidcraft_sitemap', $name, home_url( '/' ) );
	}

	private static function x( $s ) { return htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' ); }

	public static function bump() {
		update_option( 'sidcraft_rankboost_sm_ver', (string) microtime( true ), false );
		if ( self::file_mode() && ! wp_next_scheduled( self::WRITE ) ) { wp_schedule_single_event( time() + 30, self::WRITE ); }
	}

	/** Keep the weekly "tell the search engines" event in line with the setting. */
	public static function plan_send() {
		if ( Sidcraft_RankBoost_Settings::on( 'sitemap_autosend' ) ) {
			if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 10 * MINUTE_IN_SECONDS, 'weekly', self::CRON ); }
		} else {
			wp_clear_scheduled_hook( self::CRON );
		}
	}

	public static function file_mode() { return self::own() && Sidcraft_RankBoost_Settings::on( 'sitemap_file' ); }

	public static function meta_changed( $meta_id, $post_id, $key ) {
		if ( '_sidcraft_rankboost_noindex' === $key ) { self::bump(); }
	}

	public static function post_types() {
		$types = array_diff( Sidcraft_RankBoost_Util::post_types(), array( 'attachment' ) );
		$types = array_filter( $types, function ( $t ) { return ! Sidcraft_RankBoost_Templates::flag( 'post:' . $t, 'nosite' ); } );
		return array_values( (array) apply_filters( 'sidcraft_rankboost_sitemap_post_types', $types ) );
	}

	public static function tax_names() {
		$tx = get_taxonomies( array( 'public' => true ), 'names' );
		unset( $tx['post_format'] );
		$tx = array_filter( $tx, function ( $t ) { return ! Sidcraft_RankBoost_Templates::flag( 'tax:' . $t, 'nosite' ); } );
		return array_values( (array) apply_filters( 'sidcraft_rankboost_sitemap_taxonomies', array_values( $tx ) ) );
	}

	private static function post_args( $type ) {
		// phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- keeps noindex pages out of the sitemap.
		return array(
			'post_type' => $type, 'post_status' => 'publish', 'has_password' => false, 'orderby' => 'ID', 'order' => 'ASC',
			'ignore_sticky_posts' => true, 'update_post_term_cache' => false, 'lazy_load_term_meta' => false,
			'meta_query' => array( self::indexable() ),
			'post__not_in' => Sidcraft_RankBoost_Store::private_page_ids(), // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a handful of store pages.
		);
		// phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query
	}

	private static function thin( $tax ) { return 'post_tag' === $tax && Sidcraft_RankBoost_Settings::on( 'noindex_thin_tags' ); }

	public static function thin_clause( $clauses ) { $clauses['where'] .= ' AND tt.count >= 2'; return $clauses; }

	/** How many child files a post type or taxonomy needs. */
	private static function pages( $kind, $name ) {
		if ( 'p' === $kind ) {
			$q = new WP_Query( array_merge( self::post_args( $name ), array( 'posts_per_page' => 1, 'fields' => 'ids', 'update_post_meta_cache' => false ) ) );
			$n = (int) $q->found_posts;
		} else {
			if ( self::thin( $name ) ) { add_filter( 'terms_clauses', array( __CLASS__, 'thin_clause' ) ); }
			$n = (int) wp_count_terms( array( 'taxonomy' => $name, 'hide_empty' => true ) );
			remove_filter( 'terms_clauses', array( __CLASS__, 'thin_clause' ) );
		}
		return (int) ceil( $n / self::PER_FILE );
	}

	/** Every child file as array of [ kind, name, number ]. */
	public static function files() {
		$out   = array();
		$types = self::post_types();
		foreach ( $types as $i => $t ) {
			if ( ! post_type_exists( $t ) ) { continue; }
			$n = self::pages( 'p', $t );
			if ( 0 === $i && 0 === $n ) { $n = 1; } // keeps the home page listed on a brand-new site.
			for ( $k = 1; $k <= $n; $k++ ) { $out[] = array( 'p', $t, $k ); }
		}
		foreach ( self::tax_names() as $t ) {
			if ( ! taxonomy_exists( $t ) ) { continue; }
			$n = self::pages( 't', $t );
			for ( $k = 1; $k <= $n; $k++ ) { $out[] = array( 't', $t, $k ); }
		}
		if ( Sidcraft_RankBoost_Files::on( 'news_on' ) && self::news_ids() ) { $out[] = array( 'n', 'news', 1 ); }
		if ( Sidcraft_RankBoost_Files::on( 'video_on' ) ) { $v = (int) ceil( count( self::video_ids() ) / self::PER_FILE ); for ( $k = 1; $k <= $v; $k++ ) { $out[] = array( 'v', 'video', $k ); } }
		return $out;
	}

	/** Articles of the last two days for the Google News sitemap (newest first). */
	public static function news_ids() {
		$types = array_filter( array_map( 'trim', explode( ',', (string) Sidcraft_RankBoost_Files::get( 'news_types' ) ) ), 'post_type_exists' );
		if ( ! $types ) { return array(); }
		$q = new WP_Query( array_merge( self::post_args( $types ), array( 'posts_per_page' => 1000, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC', 'update_post_meta_cache' => false, 'date_query' => array( array( 'after' => '2 days ago', 'inclusive' => true ) ) ) ) );
		return array_map( 'intval', $q->posts );
	}

	/** Pages that contain a video (YouTube, Vimeo or a video file), found once per sitemap build. */
	public static function video_ids() {
		static $cache = null; if ( null !== $cache && ! defined( 'SIDCRAFT_RANKBOOST_TESTING' ) ) { return $cache; }
		global $wpdb; $types = self::post_types(); if ( ! $types ) { return $cache = array(); }
		$in = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$sql = "SELECT ID FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_password = '' AND post_type IN ($in) AND (post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s OR post_content LIKE %s) ORDER BY ID ASC LIMIT 5000";
		$ids = $wpdb->get_col( $wpdb->prepare( $sql, array_merge( $types, array( '%youtu%', '%vimeo.com%', '%<video%', '%wp:video%' ) ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- placeholders built from our own list of post types.
		$out = array();
		foreach ( (array) $ids as $id ) {
			if ( '1' === (string) get_post_meta( $id, '_sidcraft_rankboost_noindex', true ) ) { continue; }
			$p = get_post( $id ); if ( $p && Sidcraft_RankBoost_SchemaBuilder::find_videos( $p ) ) { $out[] = (int) $id; }
		}
		return $cache = $out;
	}

	/** Entries of one child file: array of [ loc, lastmod, images[] ]. */
	public static function entries( $kind, $name, $num ) {
		$rows = array();
		if ( 'n' === $kind ) {
			$lang = strtolower( substr( get_bloginfo( 'language' ), 0, 2 ) ); $pub = Sidcraft_RankBoost_Files::get( 'news_name' ) ?: Sidcraft_RankBoost_Meta::site_name();
			foreach ( self::news_ids() as $id ) {
				$p = get_post( $id ); $loc = $p ? get_permalink( $p ) : ''; if ( ! $loc ) { continue; }
				$x = '<news:news><news:publication><news:name>' . self::x( $pub ) . '</news:name><news:language>' . self::x( $lang ) . '</news:language></news:publication><news:publication_date>' . self::x( get_post_time( 'c', true, $p ) ) . '</news:publication_date><news:title>' . self::x( wp_strip_all_tags( get_the_title( $p ) ) ) . '</news:title></news:news>';
				$rows[ $loc ] = array( $loc, get_post_modified_time( 'c', true, $p ), array(), $x );
			}
			return array_values( $rows );
		}
		if ( 'v' === $kind ) {
			$ids = array_slice( self::video_ids(), ( $num - 1 ) * self::PER_FILE, self::PER_FILE );
			foreach ( $ids as $id ) {
				$p = get_post( $id ); $loc = $p ? get_permalink( $p ) : ''; if ( ! $loc ) { continue; }
				$img = Sidcraft_RankBoost_Util::post_image( $p ); $desc = Sidcraft_RankBoost_Util::truncate( Sidcraft_RankBoost_Meta::description_for_post( $p ), 2000 ); $x = '';
				foreach ( Sidcraft_RankBoost_SchemaBuilder::find_videos( $p ) as $v ) {
					$thumb = $v['thumb'] ?: ( $img['url'] ?? '' ); if ( '' === $thumb ) { continue; }
					$x .= '<video:video><video:thumbnail_loc>' . self::x( $thumb ) . '</video:thumbnail_loc><video:title>' . self::x( wp_strip_all_tags( get_the_title( $p ) ) ) . '</video:title><video:description>' . self::x( $desc ?: get_the_title( $p ) ) . '</video:description>' . ( $v['embed'] ? '<video:player_loc>' . self::x( $v['embed'] ) . '</video:player_loc>' : '' ) . ( $v['content'] && ! $v['embed'] ? '<video:content_loc>' . self::x( $v['content'] ) . '</video:content_loc>' : '' ) . '<video:publication_date>' . self::x( get_post_time( 'c', true, $p ) ) . '</video:publication_date></video:video>';
				}
				if ( '' !== $x ) { $rows[ $loc ] = array( $loc, get_post_modified_time( 'c', true, $p ), array(), $x ); }
			}
			return array_values( $rows );
		}
		if ( 'p' === $kind ) {
			$images = Sidcraft_RankBoost_Settings::on( 'sitemap_images' ); $all_img = Sidcraft_RankBoost_Files::on( 'images_all' );
			$q = new WP_Query( array_merge( self::post_args( $name ), Sidcraft_RankBoost_Multilang::sitemap_query_args(), array( 'posts_per_page' => self::PER_FILE, 'paged' => $num, 'no_found_rows' => true, 'update_post_meta_cache' => $images ) ) );
			if ( $images ) { $ids = array_filter( array_map( 'get_post_thumbnail_id', $q->posts ) ); if ( $ids ) { _prime_post_caches( $ids, false, true ); } }
			foreach ( $q->posts as $p ) {
				$loc = get_permalink( $p );
				if ( ! $loc ) { continue; }
				$img = array();
				if ( $images && has_post_thumbnail( $p ) ) { $u = wp_get_attachment_url( get_post_thumbnail_id( $p ) ); if ( $u ) { $img[] = $u; } }
				if ( $all_img && '' !== $p->post_content && preg_match_all( '#<img[^>]+src=["\']([^"\']+\.(?:jpe?g|png|gif|webp|avif))(?:\?[^"\']*)?["\']#i', $p->post_content, $im ) ) {
					foreach ( $im[1] as $u ) { $u = 0 === strpos( $u, '//' ) ? 'https:' . $u : ( 0 === strpos( $u, '/' ) ? home_url( $u ) : $u ); if ( 0 === strpos( $u, 'http' ) && ! in_array( $u, $img, true ) && count( $img ) < 10 ) { $img[] = $u; } }
				}
				$rows[ $loc ] = array( $loc, get_post_modified_time( 'c', true, $p ), $img, Sidcraft_RankBoost_Multilang::sitemap_links( $p->ID ) );
			}
			$types = self::post_types();
			if ( 1 === (int) $num && $types && $types[0] === $name ) {
				$home = home_url( '/' );
				if ( ! isset( $rows[ $home ] ) ) {
					$latest = get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'numberposts' => 1, 'orderby' => 'modified', 'order' => 'DESC', 'fields' => 'ids', 'no_found_rows' => true ) );
					$rows   = array( $home => array( $home, $latest ? get_post_modified_time( 'c', true, $latest[0] ) : '', array() ) ) + $rows;
				}
			}
		} else {
			if ( self::thin( $name ) ) { add_filter( 'terms_clauses', array( __CLASS__, 'thin_clause' ) ); }
			$terms = get_terms( array( 'taxonomy' => $name, 'hide_empty' => true, 'number' => self::PER_FILE, 'offset' => ( $num - 1 ) * self::PER_FILE, 'orderby' => 'term_id', 'order' => 'ASC' ) );
			remove_filter( 'terms_clauses', array( __CLASS__, 'thin_clause' ) );
			if ( is_wp_error( $terms ) ) { return array(); }
			foreach ( $terms as $t ) {
				$loc = get_term_link( $t );
				if ( is_string( $loc ) ) { $rows[ $loc ] = array( $loc, '', array() ); }
			}
		}
		return array_values( $rows );
	}

	/** XML for "index" or a child name such as "p-page-1"; cached until something changes. */
	public static function xml( $name ) {
		$key = 'sidcraft_rb_sm_' . md5( get_option( 'sidcraft_rankboost_sm_ver', '0' ) . '|' . $name . '|' . ( get_option( 'permalink_structure' ) ? 1 : 0 ) . ( self::file_mode() ? 'f' : '' ) . '|' . home_url() );
		$hit = get_transient( $key );
		if ( is_string( $hit ) && '' !== $hit ) { return $hit; }
		$x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . self::MARK . "\n";
		if ( 'index' === $name ) {
			$x .= '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
			foreach ( self::files() as $f ) { $x .= '<sitemap><loc>' . self::x( self::file_url( $f[0] . '-' . $f[1] . '-' . $f[2] ) ) . "</loc></sitemap>\n"; }
			$x .= '</sitemapindex>' . "\n";
		} else {
			if ( ! preg_match( '/^([ptnv])-([a-z0-9_-]+)-(\d+)$/', $name, $m ) ) { return ''; }
			$ok = 'p' === $m[1] ? in_array( $m[2], self::post_types(), true ) : ( 't' === $m[1] ? in_array( $m[2], self::tax_names(), true ) : ( 'n' === $m[1] ? ( 'news' === $m[2] && Sidcraft_RankBoost_Files::on( 'news_on' ) ) : ( 'video' === $m[2] && Sidcraft_RankBoost_Files::on( 'video_on' ) ) ) );
			if ( ! $ok || (int) $m[3] < 1 ) { return ''; }
			$rows = self::entries( $m[1], $m[2], (int) $m[3] );
			if ( ! $rows && (int) $m[3] > 1 ) { return ''; }
			$x .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
			foreach ( $rows as $r ) {
				$x .= '<url><loc>' . self::x( $r[0] ) . '</loc>' . ( $r[1] ? '<lastmod>' . self::x( $r[1] ) . '</lastmod>' : '' );
				foreach ( $r[2] as $img ) { $x .= '<image:image><image:loc>' . self::x( $img ) . '</image:loc></image:image>'; }
				if ( ! empty( $r[3] ) ) { $x .= $r[3]; }
				$x .= "</url>\n";
			}
			$x .= '</urlset>' . "\n";
		}
		set_transient( $key, $x, 12 * HOUR_IN_SECONDS );
		return $x;
	}

	/** Answers /sitemap.xml and /sitemap-<name>.xml (or ?sidcraft_sitemap=<name>) with the XML and nothing else. */
	public static function serve() {
		$name = '';
		if ( isset( $_GET['sidcraft_sitemap'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification -- public read-only address.
			$name = sanitize_text_field( wp_unslash( $_GET['sidcraft_sitemap'] ) ); // phpcs:ignore WordPress.Security.NonceVerification
		} else {
			$path = isset( $_SERVER['REQUEST_URI'] ) ? wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
			$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
			$rel  = '/' . ltrim( substr( (string) $path, strlen( $home ) ), '/' );
			if ( '/sitemap.xml' === $rel ) { $name = 'index'; }
			elseif ( preg_match( '#^/sitemap-([ptnv]-[a-z0-9_-]+-\d+)\.xml$#', $rel, $m ) ) { $name = $m[1]; }
			elseif ( in_array( $rel, array( '/sitemap_index.xml', '/sitemap-index.xml', '/wp-sitemap.xml' ), true ) ) { wp_safe_redirect( self::file_url( 'index' ), 301 ); exit; }
		}
		if ( '' === $name ) { return; }
		$xml = self::xml( $name );
		if ( '' === $xml ) { return; } // not ours: WordPress shows its normal 404.
		$etag = '"' . md5( $xml ) . '"';
		header( 'Content-Type: application/xml; charset=UTF-8' );
		header( 'X-Robots-Tag: noindex, follow' );
		header( 'Cache-Control: public, max-age=3600' );
		header( 'ETag: ' . $etag );
		if ( isset( $_SERVER['HTTP_IF_NONE_MATCH'] ) && trim( sanitize_text_field( wp_unslash( $_SERVER['HTTP_IF_NONE_MATCH'] ) ) ) === $etag ) { status_header( 304 ); exit; }
		status_header( 200 );
		echo $xml; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML built with every value escaped.
		exit;
	}

	/**
	 * Writes real sitemap.xml and sitemap-*.xml files into the site folder.
	 * Returns array( 'files' => n ) or WP_Error. Never overwrites a file that is not ours.
	 */
	public static function write_files() {
		if ( ! self::file_mode() ) { return new WP_Error( 'off', __( 'Writing sitemap files is switched off.', 'sidcraft-search-boost-suite' ) ); }
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method( array(), get_home_path() ) ) { return new WP_Error( 'fs', __( 'The site folder is not writable from WordPress here. The sitemap is still served automatically at the same address.', 'sidcraft-search-boost-suite' ) ); }
		WP_Filesystem();
		global $wp_filesystem;
		$dir  = trailingslashit( get_home_path() );
		$jobs = array( 'sitemap.xml' => 'index' );
		foreach ( self::files() as $f ) { $n = $f[0] . '-' . $f[1] . '-' . $f[2]; $jobs[ 'sitemap-' . $n . '.xml' ] = $n; }
		foreach ( $jobs as $file => $name ) {
			$path = $dir . $file;
			if ( $wp_filesystem->exists( $path ) && false === strpos( (string) $wp_filesystem->get_contents( $path ), self::MARK ) ) {
				/* translators: %s: file name */
				return new WP_Error( 'foreign', sprintf( __( 'A file named %s already exists in your site folder and was not created by this plugin, so it was left alone. Delete or rename it, then try again.', 'sidcraft-search-boost-suite' ), $file ) );
			}
		}
		foreach ( $jobs as $file => $name ) {
			$xml = self::xml( $name );
			if ( '' === $xml || ! $wp_filesystem->put_contents( $dir . $file, $xml, 0644 ) ) { return new WP_Error( 'write', __( 'Could not write the sitemap file. Check that the site folder is writable.', 'sidcraft-search-boost-suite' ) ); }
		}
		$old = get_option( 'sidcraft_rankboost_sm_written', array() );
		foreach ( array_diff( is_array( $old ) ? $old : array(), array_keys( $jobs ) ) as $gone ) { // child files that no longer exist
			$p = $dir . basename( $gone );
			if ( 0 === strpos( basename( $gone ), 'sitemap-' ) && $wp_filesystem->exists( $p ) && false !== strpos( (string) $wp_filesystem->get_contents( $p ), self::MARK ) ) { $wp_filesystem->delete( $p ); }
		}
		update_option( 'sidcraft_rankboost_sm_written', array_keys( $jobs ), false );
		return array( 'files' => count( $jobs ) );
	}

	/** Removes the files this plugin wrote (used when the plugin is deactivated). */
	public static function delete_files() {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		if ( 'direct' !== get_filesystem_method( array(), get_home_path() ) ) { return; }
		WP_Filesystem();
		global $wp_filesystem;
		$old = get_option( 'sidcraft_rankboost_sm_written', array() );
		foreach ( is_array( $old ) ? $old : array() as $file ) {
			$p = trailingslashit( get_home_path() ) . basename( $file );
			if ( $wp_filesystem->exists( $p ) && false !== strpos( (string) $wp_filesystem->get_contents( $p ), self::MARK ) ) { $wp_filesystem->delete( $p ); }
		}
		delete_option( 'sidcraft_rankboost_sm_written' );
	}

	/** Rebuild, write the files and tell the search engines. Returns the message to show. */
	public static function generate_now() {
		self::bump();
		$sm = self::stats();
		self::xml( 'index' );
		/* translators: %d: number of addresses */
		$msg = sprintf( _n( 'Sitemap generated: %d address.', 'Sitemap generated: %d addresses.', $sm['urls'], 'sidcraft-search-boost-suite' ), $sm['urls'] );
		if ( self::file_mode() ) {
			$w = self::write_files();
			/* translators: %d: number of files */
			$msg .= ' ' . ( is_wp_error( $w ) ? $w->get_error_message() : sprintf( _n( '%d file written to your site folder (sitemap.xml).', '%d files written to your site folder (sitemap.xml and its parts).', $w['files'], 'sidcraft-search-boost-suite' ), $w['files'] ) );
		}
		// Page addresses go to IndexNow only when the owner switched IndexNow and the whole-sitemap sending on.
		if ( ! Sidcraft_RankBoost_Settings::on( 'indexnow' ) || ! Sidcraft_RankBoost_Settings::on( 'sitemap_autosend' ) ) {
			return $msg . ' ' . __( 'Nothing was sent to IndexNow (it is off). For Google, add the sitemap address once in Search Console.', 'sidcraft-search-boost-suite' );
		}
		$sent = Sidcraft_RankBoost_IndexNow::submit_all();
		if ( is_wp_error( $sent ) ) { $msg .= ' ' . $sent->get_error_message(); }
		else { $msg .= ' ' . __( 'Bing, Yandex and the other IndexNow search engines were told. For Google, add the sitemap address once in Search Console.', 'sidcraft-search-boost-suite' ); }
		return $msg;
	}

	/** All sitemap URLs (for the submit button). */
	public static function all_urls( $max = 50000 ) {
		$urls = array();
		foreach ( self::files() as $f ) {
			foreach ( self::entries( $f[0], $f[1], $f[2] ) as $r ) { $urls[ $r[0] ] = true; if ( count( $urls ) >= $max ) { break 2; } }
		}
		return array_keys( $urls );
	}

	/** Totals shown on the Overview tab. */
	public static function stats() {
		$files = self::files();
		$urls  = 0;
		foreach ( $files as $f ) { $urls += count( self::entries( $f[0], $f[1], $f[2] ) ); }
		return array( 'files' => count( $files ), 'urls' => $urls );
	}
}
