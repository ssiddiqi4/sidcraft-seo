<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Migration wizard: brings titles, descriptions, main phrases, canonical and robots flags, social fields, category / tag / author
 * settings, site-wide title templates and redirects over from Yoast SEO, Rank Math, All in One SEO and SEOPress.
 * Nothing is deleted from the other plugin. Imported text has its %%variables%% resolved, so it reads exactly as it did.
 */
class Sidcraft_RankBoost_Migrate {
	const PER = 100;

	public static function init() {
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['migrate'] = __( 'Import from other plugins', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_migrate', array( __CLASS__, 'render' ) );
		add_action( 'wp_ajax_sidcraft_rankboost_migrate', array( __CLASS__, 'ajax' ) );
	}

	public static function sources() { return array( 'yoast' => 'Yoast SEO', 'rankmath' => 'Rank Math', 'aioseo' => 'All in One SEO', 'seopress' => 'SEOPress' ); }

	private static function table_exists( $name ) { global $wpdb; $t = $wpdb->prefix . $name; return $t === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- checks for another plugin's table.

	private static function meta_keys( $src ) {
		switch ( $src ) {
			case 'yoast':    return array( '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_canonical', '_yoast_wpseo_meta-robots-noindex', '_yoast_wpseo_opengraph-title', '_yoast_wpseo_opengraph-description', '_yoast_wpseo_opengraph-image' );
			case 'rankmath': return array( 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url', 'rank_math_robots', 'rank_math_facebook_title', 'rank_math_facebook_description', 'rank_math_facebook_image' );
			case 'seopress': return array( '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical', '_seopress_robots_index', '_seopress_social_fb_title', '_seopress_social_fb_desc', '_seopress_social_fb_img' );
		}
		return array();
	}

	/** What is there to import, per plugin. */
	public static function detect() {
		global $wpdb; $out = array();
		foreach ( self::sources() as $src => $name ) {
			$c = array( 'posts' => 0, 'terms' => 0, 'users' => 0, 'redirects' => 0, 'settings' => 0 );
			if ( 'aioseo' === $src ) {
				if ( self::table_exists( 'aioseo_posts' ) ) { $c['posts'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE (title <> '' AND title IS NOT NULL) OR (description <> '' AND description IS NOT NULL) OR (canonical_url <> '' AND canonical_url IS NOT NULL) OR keyphrases LIKE %s", $wpdb->prefix . 'aioseo_posts', '%keyphrase%' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( self::table_exists( 'aioseo_terms' ) ) { $c['terms'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE (title <> '' AND title IS NOT NULL) OR (description <> '' AND description IS NOT NULL)", $wpdb->prefix . 'aioseo_terms' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( self::table_exists( 'aioseo_redirects' ) ) { $c['redirects'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . 'aioseo_redirects' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			} else {
				$keys = self::meta_keys( $src ); $in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
				$c['posts'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- placeholders built from our own key list.
				if ( 'yoast' === $src ) {
					$tm = get_option( 'wpseo_taxonomy_meta', array() ); foreach ( is_array( $tm ) ? $tm : array() as $tax => $terms ) { $c['terms'] += is_array( $terms ) ? count( $terms ) : 0; }
					$c['users'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT user_id) FROM {$wpdb->usermeta} WHERE meta_key IN (%s, %s) AND meta_value <> ''", 'wpseo_title', 'wpseo_metadesc' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$rd = get_option( 'wpseo-premium-redirects-base', array() ); $c['redirects'] = is_array( $rd ) ? count( $rd ) : 0;
					$c['settings'] = is_array( get_option( 'wpseo_titles' ) ) ? 1 : 0;
				} elseif ( 'rankmath' === $src ) {
					$c['terms'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key IN (%s, %s) AND meta_value <> ''", 'rank_math_title', 'rank_math_description' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					if ( self::table_exists( 'rank_math_redirections' ) ) { $c['redirects'] = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $wpdb->prefix . 'rank_math_redirections' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$c['settings'] = is_array( get_option( 'rank-math-options-titles' ) ) ? 1 : 0;
				} elseif ( 'seopress' === $src ) {
					$c['terms'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT term_id) FROM {$wpdb->termmeta} WHERE meta_key IN (%s, %s) AND meta_value <> ''", '_seopress_titles_title', '_seopress_titles_desc' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$c['redirects'] = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft')", 'seopress_404' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				}
			}
			$c['total'] = array_sum( $c );
			$out[ $src ] = $c;
		}
		return $out;
	}

	/* ---------- variables ---------- */

	/** Turn another plugin's variables into ours (%%name%%). Anything unknown is dropped. */
	public static function convert( $src, $s ) {
		$s = (string) $s;
		$maps = array(
			'yoast'    => array( 'primary_category' => 'category', 'excerpt_only' => 'excerpt', 'post_title' => 'title', 'sitename' => 'sitename' ),
			'rankmath' => array( 'seo_title' => 'title', 'seo_description' => 'excerpt', 'primary_category' => 'category', 'post_author' => 'name', 'term' => 'term_title', 'term_description' => 'term_description', 'sitetitle' => 'sitename', 'site_title' => 'sitename', 'org_name' => 'sitename' ),
			'seopress' => array( 'post_title' => 'title', 'sitetitle' => 'sitename', 'post_excerpt' => 'excerpt', 'post_category' => 'category', 'post_tag' => 'tag', 'post_author' => 'name', 'tagline' => 'sitedesc', 'post_date' => 'date', 'post_modified_date' => 'modified', 'target_keyword' => 'focuskw', 'term_title' => 'term_title', '_category_title' => 'term_title', '_category_description' => 'term_description', 'archive_title' => 'title', 'author_name' => 'name', 'wc_single_price' => '' ),
		);
		if ( 'aioseo' === $src ) {
			$m = array( '#post_title' => 'title', '#site_title' => 'sitename', '#tagline' => 'sitedesc', '#separator_sa' => 'sep', '#post_excerpt_only' => 'excerpt', '#post_excerpt' => 'excerpt', '#category_title' => 'category', '#author_name' => 'name', '#author_first_name' => 'name', '#current_year' => 'currentyear', '#taxonomy_title' => 'term_title', '#taxonomy_description' => 'term_description', '#post_date' => 'date', '#page_number' => 'page', '#archive_title' => 'title', '#search_term' => 'searchphrase', '#post_id' => 'id', '#parent_title' => 'parent_title', '#permalink' => '' );
			$s = preg_replace_callback( '/#[a-z_]+/', function ( $x ) use ( $m ) { $k = $x[0]; return ( isset( $m[ $k ] ) && '' !== $m[ $k ] ) ? '%%' . $m[ $k ] . '%%' : ''; }, $s );
			return $s;
		}
		if ( 'rankmath' === $src ) { $s = preg_replace( '/%([a-z_]+)(?:\([^)]*\))?%/i', '%%$1%%', $s ); }
		$map = $maps[ $src ] ?? array();
		$s = preg_replace_callback( '/%%([a-z_]+)(?:\([^)]*\))?%%/i', function ( $x ) use ( $map ) {
			$k = strtolower( $x[1] ); $k = isset( $map[ $k ] ) ? $map[ $k ] : $k;
			return array_key_exists( $k, Sidcraft_RankBoost_Templates::variables() ) ? '%%' . $k . '%%' : '';
		}, $s );
		return $s;
	}

	/** Resolve imported text for a post, term or author so the stored value is plain text. */
	private static function resolve( $src, $text, array $ctx ) {
		$text = trim( (string) $text ); if ( '' === $text ) { return ''; }
		if ( false === strpos( $text, '%' ) && false === strpos( $text, '#' ) ) { return $text; }
		return Sidcraft_RankBoost_Templates::render( self::convert( $src, $text ), $ctx );
	}

	/* ---------- posts ---------- */

	private static function read_post( $src, $id ) {
		$g = function ( $k ) use ( $id ) { return trim( (string) get_post_meta( $id, $k, true ) ); };
		$o = array( 'title' => '', 'desc' => '', 'focus' => '', 'canonical' => '', 'noindex' => false, 'nofollow' => false, 'og_title' => '', 'og_desc' => '', 'og_image' => '' );
		switch ( $src ) {
			case 'yoast':
				$o = array( 'title' => $g( '_yoast_wpseo_title' ), 'desc' => $g( '_yoast_wpseo_metadesc' ), 'focus' => $g( '_yoast_wpseo_focuskw' ), 'extra' => implode( ',', array_column( (array) json_decode( $g( '_yoast_wpseo_focuskeywords' ), true ), 'keyword' ) ), 'canonical' => $g( '_yoast_wpseo_canonical' ), 'noindex' => '1' === $g( '_yoast_wpseo_meta-robots-noindex' ), 'nofollow' => '1' === $g( '_yoast_wpseo_meta-robots-nofollow' ), 'og_title' => $g( '_yoast_wpseo_opengraph-title' ), 'og_desc' => $g( '_yoast_wpseo_opengraph-description' ), 'og_image' => $g( '_yoast_wpseo_opengraph-image' ) );
				break;
			case 'rankmath':
				$rb = get_post_meta( $id, 'rank_math_robots', true ); $rb = is_array( $rb ) ? $rb : array();
				$kw = explode( ',', $g( 'rank_math_focus_keyword' ) );
				$o = array( 'title' => $g( 'rank_math_title' ), 'desc' => $g( 'rank_math_description' ), 'focus' => trim( $kw[0] ), 'extra' => implode( ',', array_slice( $kw, 1 ) ), 'canonical' => $g( 'rank_math_canonical_url' ), 'noindex' => in_array( 'noindex', $rb, true ), 'nofollow' => in_array( 'nofollow', $rb, true ), 'og_title' => $g( 'rank_math_facebook_title' ), 'og_desc' => $g( 'rank_math_facebook_description' ), 'og_image' => $g( 'rank_math_facebook_image' ) );
				break;
			case 'seopress':
				$kw = explode( ',', $g( '_seopress_analysis_target_kw' ) );
				$o = array( 'title' => $g( '_seopress_titles_title' ), 'desc' => $g( '_seopress_titles_desc' ), 'focus' => trim( $kw[0] ), 'extra' => implode( ',', array_slice( $kw, 1 ) ), 'canonical' => $g( '_seopress_robots_canonical' ), 'noindex' => 'yes' === $g( '_seopress_robots_index' ), 'nofollow' => 'yes' === $g( '_seopress_robots_follow' ), 'og_title' => $g( '_seopress_social_fb_title' ), 'og_desc' => $g( '_seopress_social_fb_desc' ), 'og_image' => $g( '_seopress_social_fb_img' ) );
				break;
			case 'aioseo':
				global $wpdb;
				$r = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE post_id = %d', $wpdb->prefix . 'aioseo_posts', $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( $r ) {
					$kp = json_decode( (string) ( $r['keyphrases'] ?? '' ), true ); $own = empty( $r['robots_default'] );
					$o = array( 'title' => trim( (string) $r['title'] ), 'desc' => trim( (string) $r['description'] ), 'focus' => trim( (string) ( $kp['focus']['keyphrase'] ?? '' ) ), 'extra' => implode( ',', array_column( (array) ( $kp['additional'] ?? array() ), 'keyphrase' ) ), 'canonical' => trim( (string) $r['canonical_url'] ), 'noindex' => $own && ! empty( $r['robots_noindex'] ), 'nofollow' => $own && ! empty( $r['robots_nofollow'] ), 'og_title' => trim( (string) $r['og_title'] ), 'og_desc' => trim( (string) $r['og_description'] ), 'og_image' => trim( (string) ( $r['og_image_custom_url'] ?? '' ) ) );
				}
				break;
		}
		return $o;
	}

	private static function post_ids( $src, $after, $limit ) {
		global $wpdb;
		if ( 'aioseo' === $src ) {
			if ( ! self::table_exists( 'aioseo_posts' ) ) { return array(); }
			return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( 'SELECT post_id FROM %i WHERE post_id > %d ORDER BY post_id ASC LIMIT %d', $wpdb->prefix . 'aioseo_posts', $after, $limit ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		$keys = self::meta_keys( $src ); $in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> '' AND post_id > %d ORDER BY post_id ASC LIMIT %d", array_merge( $keys, array( $after, $limit ) ) ) ) ); // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- placeholders from our own key list.
	}

	private static function stage_posts( $src, $cursor, $overwrite, $dry ) {
		$ids = self::post_ids( $src, (int) $cursor, self::PER ); $imp = 0; $skip = 0; $last = (int) $cursor;
		foreach ( $ids as $id ) {
			$last = $id; $post = get_post( $id );
			if ( ! $post || 'revision' === $post->post_type || ! in_array( $post->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { $skip++; continue; }
			$d = self::read_post( $src, $id ); $ctx = array( 'post' => $post ); $changed = 0;
			foreach ( array( 'title', 'desc', 'focus', 'og_title', 'og_desc' ) as $k ) {
				$v = 'focus' === $k ? $d[ $k ] : self::resolve( $src, $d[ $k ], $ctx );
				if ( '' === $v ) { continue; }
				if ( ! $overwrite && '' !== Sidcraft_RankBoost_Meta::override( $id, $k ) ) { continue; }
				if ( ! $dry ) { update_post_meta( $id, '_sidcraft_rankboost_' . $k, sanitize_text_field( $v ) ); } $changed++;
			}
			$extra = implode( ', ', Sidcraft_RankBoost_Phrases::parse( $d['extra'] ?? '', $d['focus'] ) );
			if ( '' !== $extra && ( $overwrite || '' === (string) get_post_meta( $id, Sidcraft_RankBoost_Phrases::META, true ) ) ) {
				if ( ! $dry ) { update_post_meta( $id, Sidcraft_RankBoost_Phrases::META, sanitize_text_field( $extra ) ); } $changed++;
			}
			foreach ( array( 'canonical' => 'url', 'og_image' => 'url' ) as $k => $t ) {
				$v = esc_url_raw( $d[ $k ] ); if ( '' === $v ) { continue; }
				if ( 'canonical' === $k && untrailingslashit( $v ) === untrailingslashit( (string) get_permalink( $id ) ) ) { continue; } // same as the page's own address: nothing to keep.
				if ( ! $overwrite && '' !== Sidcraft_RankBoost_Meta::override( $id, $k ) ) { continue; }
				if ( ! $dry ) { update_post_meta( $id, '_sidcraft_rankboost_' . $k, $v ); } $changed++;
			}
			foreach ( array( 'noindex', 'nofollow' ) as $k ) {
				if ( empty( $d[ $k ] ) ) { continue; }
				if ( ! $dry ) { update_post_meta( $id, '_sidcraft_rankboost_' . $k, '1' ); } $changed++;
			}
			$changed ? $imp++ : $skip++;
		}
		return array( 'done' => count( $ids ) < self::PER, 'cursor' => $last, 'imported' => $imp, 'skipped' => $skip );
	}

	/* ---------- terms and authors ---------- */

	private static function put_term( $term_id, array $v, $overwrite, $dry ) {
		$n = 0;
		foreach ( $v as $k => $val ) {
			$val = trim( (string) $val ); if ( '' === $val ) { continue; }
			if ( ! $overwrite && '' !== trim( (string) get_term_meta( $term_id, '_sidcraft_rankboost_' . $k, true ) ) ) { continue; }
			if ( ! $dry ) { update_term_meta( $term_id, '_sidcraft_rankboost_' . $k, in_array( $k, array( 'canonical', 'og_image' ), true ) ? esc_url_raw( $val ) : ( 'noindex' === $k ? '1' : sanitize_text_field( $val ) ) ); } $n++;
		}
		return $n;
	}

	private static function stage_terms( $src, $overwrite, $dry ) {
		global $wpdb; $imp = 0; $skip = 0;
		$each = array();
		if ( 'yoast' === $src ) {
			$tm = get_option( 'wpseo_taxonomy_meta', array() );
			foreach ( is_array( $tm ) ? $tm : array() as $tax => $terms ) { foreach ( (array) $terms as $tid => $m ) { $each[] = array( (int) $tid, array( 'title' => $m['wpseo_title'] ?? '', 'desc' => $m['wpseo_desc'] ?? '', 'canonical' => $m['wpseo_canonical'] ?? '', 'og_image' => $m['wpseo_opengraph-image'] ?? '', 'noindex' => ( 'noindex' === ( $m['wpseo_noindex'] ?? '' ) ) ? '1' : '' ) ); } }
		} elseif ( 'rankmath' === $src ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN (%s, %s, %s) AND meta_value <> ''", 'rank_math_title', 'rank_math_description', 'rank_math_robots' ) ) as $tid ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$rb = get_term_meta( $tid, 'rank_math_robots', true ); $rb = is_array( $rb ) ? $rb : array();
				$each[] = array( (int) $tid, array( 'title' => get_term_meta( $tid, 'rank_math_title', true ), 'desc' => get_term_meta( $tid, 'rank_math_description', true ), 'canonical' => get_term_meta( $tid, 'rank_math_canonical_url', true ), 'noindex' => in_array( 'noindex', $rb, true ) ? '1' : '' ) );
			}
		} elseif ( 'seopress' === $src ) {
			foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT term_id FROM {$wpdb->termmeta} WHERE meta_key IN (%s, %s) AND meta_value <> ''", '_seopress_titles_title', '_seopress_titles_desc' ) ) as $tid ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$each[] = array( (int) $tid, array( 'title' => get_term_meta( $tid, '_seopress_titles_title', true ), 'desc' => get_term_meta( $tid, '_seopress_titles_desc', true ), 'canonical' => get_term_meta( $tid, '_seopress_robots_canonical', true ), 'noindex' => 'yes' === get_term_meta( $tid, '_seopress_robots_index', true ) ? '1' : '' ) );
			}
		} elseif ( 'aioseo' === $src && self::table_exists( 'aioseo_terms' ) ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $wpdb->prefix . 'aioseo_terms' ), ARRAY_A ) as $r ) { $each[] = array( (int) $r['term_id'], array( 'title' => $r['title'] ?? '', 'desc' => $r['description'] ?? '', 'canonical' => $r['canonical_url'] ?? '', 'noindex' => ( empty( $r['robots_default'] ) && ! empty( $r['robots_noindex'] ) ) ? '1' : '' ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		}
		foreach ( $each as $e ) {
			$term = get_term( $e[0] ); if ( ! $term || is_wp_error( $term ) ) { $skip++; continue; }
			$v = $e[1]; foreach ( array( 'title', 'desc' ) as $k ) { $v[ $k ] = self::resolve( $src, $v[ $k ], array( 'term' => $term ) ); }
			self::put_term( $term->term_id, $v, $overwrite, $dry ) ? $imp++ : $skip++;
		}
		return array( 'done' => true, 'cursor' => 0, 'imported' => $imp, 'skipped' => $skip );
	}

	private static function stage_users( $src, $overwrite, $dry ) {
		global $wpdb; $imp = 0; $skip = 0;
		if ( 'yoast' !== $src ) { return array( 'done' => true, 'cursor' => 0, 'imported' => 0, 'skipped' => 0 ); }
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT user_id FROM {$wpdb->usermeta} WHERE meta_key IN (%s, %s, %s, %s, %s, %s, %s) AND meta_value <> ''", 'wpseo_title', 'wpseo_metadesc', 'wpseo_noindex_author', 'twitter', 'facebook', 'linkedin', 'instagram' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		foreach ( (array) $ids as $uid ) {
			$uid = (int) $uid; $u = get_userdata( $uid ); if ( ! $u ) { $skip++; continue; }
			$n = 0;
			foreach ( array( 'title' => 'wpseo_title', 'desc' => 'wpseo_metadesc' ) as $k => $mk ) {
				$v = self::resolve( 'yoast', (string) get_user_meta( $uid, $mk, true ), array( 'user' => $u ) ); if ( '' === $v ) { continue; }
				if ( ! $overwrite && '' !== (string) get_user_meta( $uid, '_sidcraft_rankboost_' . $k, true ) ) { continue; }
				if ( ! $dry ) { update_user_meta( $uid, '_sidcraft_rankboost_' . $k, sanitize_text_field( $v ) ); } $n++;
			}
			if ( 'on' === get_user_meta( $uid, 'wpseo_noindex_author', true ) ) { if ( ! $dry ) { update_user_meta( $uid, '_sidcraft_rankboost_noindex', '1' ); } $n++; }
			$soc = (array) get_user_meta( $uid, 'sidcraft_rankboost_social', true );
			foreach ( array( 'twitter', 'facebook', 'linkedin', 'instagram' ) as $k ) {
				$v = trim( (string) get_user_meta( $uid, $k, true ) ); if ( '' === $v || ! empty( $soc[ $k ] ) ) { continue; }
				if ( 'twitter' === $k && 0 !== strpos( $v, 'http' ) ) { $v = 'https://x.com/' . ltrim( $v, '@' ); }
				$v = esc_url_raw( $v ); if ( '' !== $v ) { $soc[ $k ] = $v; $n++; }
			}
			if ( $n && ! $dry ) { update_user_meta( $uid, 'sidcraft_rankboost_social', array_filter( $soc ) ); }
			$n ? $imp++ : $skip++;
		}
		return array( 'done' => true, 'cursor' => 0, 'imported' => $imp, 'skipped' => $skip );
	}

	/* ---------- site-wide templates and separator ---------- */

	private static function yoast_sep( $key ) {
		$m = array( 'sc-dash' => '-', 'sc-ndash' => '–', 'sc-mdash' => '—', 'sc-colon' => ':', 'sc-middot' => '·', 'sc-bull' => '•', 'sc-star' => '*', 'sc-smstar' => '⋆', 'sc-pipe' => '|', 'sc-tilde' => '~', 'sc-laquo' => '«', 'sc-raquo' => '»', 'sc-lt' => '<', 'sc-gt' => '>' );
		return $m[ $key ] ?? '';
	}

	private static function stage_settings( $src, $overwrite, $dry ) {
		$tpl = Sidcraft_RankBoost_Templates::all(); $n = 0;
		$put = function ( $field, $ctx, $val ) use ( &$tpl, &$n, $overwrite, $src ) {
			$val = trim( preg_replace( '/\s+/', ' ', self::convert( $src, (string) $val ) ) ); if ( '' === $val ) { return; }
			if ( ! $overwrite && ! empty( $tpl[ $field ][ $ctx ] ) ) { return; }
			$tpl[ $field ][ $ctx ] = substr( $val, 0, 300 ); $n++;
		};
		$flag = function ( $ctx, $yes ) use ( &$tpl, &$n ) { if ( $yes ) { $tpl['noindex'][ $ctx ] = 1; $n++; } };
		$sep = '';
		if ( 'yoast' === $src ) {
			$t = get_option( 'wpseo_titles', array() ); if ( ! is_array( $t ) ) { return array( 'done' => true, 'cursor' => 0, 'imported' => 0, 'skipped' => 0 ); }
			$sep = self::yoast_sep( (string) ( $t['separator'] ?? '' ) );
			foreach ( Sidcraft_RankBoost_Templates::contexts() as $ctx => $c ) {
				if ( 0 === strpos( $ctx, 'post:' ) ) { $pt = substr( $ctx, 5 ); $put( 'title', $ctx, $t[ 'title-' . $pt ] ?? '' ); $put( 'desc', $ctx, $t[ 'metadesc-' . $pt ] ?? '' ); $flag( $ctx, ! empty( $t[ 'noindex-' . $pt ] ) ); }
				elseif ( 0 === strpos( $ctx, 'tax:' ) ) { $tx = substr( $ctx, 4 ); $put( 'title', $ctx, $t[ 'title-tax-' . $tx ] ?? '' ); $put( 'desc', $ctx, $t[ 'metadesc-tax-' . $tx ] ?? '' ); $flag( $ctx, ! empty( $t[ 'noindex-tax-' . $tx ] ) ); }
				elseif ( 0 === strpos( $ctx, 'archive:' ) ) { $pt = substr( $ctx, 8 ); $put( 'title', $ctx, $t[ 'title-ptarchive-' . $pt ] ?? '' ); $put( 'desc', $ctx, $t[ 'metadesc-ptarchive-' . $pt ] ?? '' ); $flag( $ctx, ! empty( $t[ 'noindex-ptarchive-' . $pt ] ) ); }
			}
			$put( 'title', 'author', $t['title-author-wpseo'] ?? '' ); $put( 'desc', 'author', $t['metadesc-author-wpseo'] ?? '' ); $flag( 'author', ! empty( $t['noindex-author-wpseo'] ) );
			$put( 'title', 'search', $t['title-search-wpseo'] ?? '' ); $put( 'title', '404', $t['title-404-wpseo'] ?? '' );
			$put( 'title', 'date', $t['title-archive-wpseo'] ?? '' ); $put( 'title', 'home', $t['title-home-wpseo'] ?? '' ); $put( 'desc', 'home', $t['metadesc-home-wpseo'] ?? '' );
		} elseif ( 'rankmath' === $src ) {
			$t = get_option( 'rank-math-options-titles', array() ); if ( ! is_array( $t ) ) { return array( 'done' => true, 'cursor' => 0, 'imported' => 0, 'skipped' => 0 ); }
			$sep = (string) ( $t['title_separator'] ?? '' );
			foreach ( Sidcraft_RankBoost_Templates::contexts() as $ctx => $c ) {
				if ( 0 === strpos( $ctx, 'post:' ) ) { $pt = substr( $ctx, 5 ); $put( 'title', $ctx, $t[ "pt_{$pt}_title" ] ?? '' ); $put( 'desc', $ctx, $t[ "pt_{$pt}_description" ] ?? '' ); $flag( $ctx, in_array( 'noindex', (array) ( $t[ "pt_{$pt}_robots" ] ?? array() ), true ) ); }
				elseif ( 0 === strpos( $ctx, 'tax:' ) ) { $tx = substr( $ctx, 4 ); $put( 'title', $ctx, $t[ "tax_{$tx}_title" ] ?? '' ); $put( 'desc', $ctx, $t[ "tax_{$tx}_description" ] ?? '' ); $flag( $ctx, in_array( 'noindex', (array) ( $t[ "tax_{$tx}_robots" ] ?? array() ), true ) ); }
			}
			$put( 'title', 'author', $t['author_archive_title'] ?? '' ); $put( 'desc', 'author', $t['author_archive_description'] ?? '' ); $flag( 'author', in_array( 'noindex', (array) ( $t['author_robots'] ?? array() ), true ) );
			$put( 'title', 'search', $t['search_title'] ?? '' ); $put( 'title', '404', $t['404_title'] ?? '' ); $put( 'title', 'date', $t['date_archive_title'] ?? '' ); $put( 'title', 'home', $t['homepage_title'] ?? '' ); $put( 'desc', 'home', $t['homepage_description'] ?? '' );
		} else { return array( 'done' => true, 'cursor' => 0, 'imported' => 0, 'skipped' => 0 ); }
		if ( ! $dry ) {
			update_option( Sidcraft_RankBoost_Templates::OPTION, Sidcraft_RankBoost_Templates::sanitize( $tpl ) );
			if ( '' !== $sep && ( $overwrite || '' === trim( (string) Sidcraft_RankBoost_Settings::get( 'title_sep' ) ) || '|' === Sidcraft_RankBoost_Settings::get( 'title_sep' ) ) ) { $s = Sidcraft_RankBoost_Settings::all(); $s['title_sep'] = sanitize_text_field( $sep ); update_option( Sidcraft_RankBoost_Settings::OPTION, $s ); $n++; }
		}
		return array( 'done' => true, 'cursor' => 0, 'imported' => $n, 'skipped' => 0 );
	}

	/* ---------- redirects ---------- */

	private static function stage_redirects( $src, $dry ) {
		global $wpdb; $imp = 0; $skip = 0; $rows = array(); // each: source, target, code, kind
		if ( 'yoast' === $src ) {
			foreach ( (array) get_option( 'wpseo-premium-redirects-base', array() ) as $k => $r ) {
				if ( ! is_array( $r ) ) { continue; }
				$rows[] = array( (string) ( $r['origin'] ?? $k ), (string) ( $r['url'] ?? '' ), (int) ( $r['type'] ?? 301 ), 'regex' === ( $r['format'] ?? 'plain' ) ? 'regex' : 'exact' );
			}
		} elseif ( 'rankmath' === $src && self::table_exists( 'rank_math_redirections' ) ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT sources, url_to, header_code, status FROM %i', $wpdb->prefix . 'rank_math_redirections' ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( 'active' !== ( $r['status'] ?? 'active' ) ) { continue; }
				foreach ( (array) maybe_unserialize( $r['sources'] ) as $s ) {
					$p = (string) ( $s['pattern'] ?? '' ); $cmp = (string) ( $s['comparison'] ?? 'exact' ); $kind = 'exact';
					if ( 'start' === $cmp ) { $kind = 'prefix'; } elseif ( 'regex' === $cmp ) { $kind = 'regex'; } elseif ( 'contains' === $cmp ) { $kind = 'regex'; $p = '^.*' . preg_quote( $p, '~' ) . '.*$'; } elseif ( 'end' === $cmp ) { $kind = 'regex'; $p = '^.*' . preg_quote( $p, '~' ) . '$'; }
					if ( 'exact' === $kind || 'prefix' === $kind ) { $p = '/' . ltrim( $p, '/' ); }
					$rows[] = array( $p, (string) $r['url_to'], (int) $r['header_code'], $kind );
				}
			}
		} elseif ( 'aioseo' === $src && self::table_exists( 'aioseo_redirects' ) ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i', $wpdb->prefix . 'aioseo_redirects' ), ARRAY_A ) as $r ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( isset( $r['enabled'] ) && ! (int) $r['enabled'] ) { continue; }
				$tg = $r['target_url'] ?? ''; $tg = is_string( $tg ) && 0 === strpos( $tg, '{' ) ? (string) ( json_decode( $tg, true )['url'] ?? '' ) : (string) $tg;
				$rows[] = array( (string) ( $r['source_url'] ?? '' ), $tg, (int) ( $r['type'] ?? 301 ), ! empty( $r['regex'] ) ? 'regex' : 'exact' );
			}
		} elseif ( 'seopress' === $src ) {
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_title FROM {$wpdb->posts} WHERE post_type = %s AND post_status IN ('publish','draft')", 'seopress_404' ), ARRAY_A ) as $p ) { // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				if ( 'yes' !== get_post_meta( $p['ID'], '_seopress_redirections_enabled', true ) && '' !== get_post_meta( $p['ID'], '_seopress_redirections_enabled', true ) ) { continue; }
				$rows[] = array( (string) $p['post_title'], (string) get_post_meta( $p['ID'], '_seopress_redirections_value', true ), (int) ( get_post_meta( $p['ID'], '_seopress_redirections_type', true ) ?: 301 ), 'yes' === get_post_meta( $p['ID'], '_seopress_redirections_enabled_regex', true ) ? 'regex' : 'exact' );
			}
		}
		foreach ( $rows as $r ) {
			list( $s, $t, $c, $k ) = $r; $s = trim( $s ); $t = trim( $t );
			if ( 'exact' === $k && 0 === strpos( $s, 'http' ) ) { $s = (string) wp_parse_url( $s, PHP_URL_PATH ); }
			if ( '' !== $t && 0 === strpos( $t, '/' ) && 'regex' !== $k ) { $t = home_url( $t ); }
			if ( $dry ) { ( '' !== $s && ( '' !== $t || in_array( $c, array( 410, 451 ), true ) ) ) ? $imp++ : $skip++; continue; }
			Sidcraft_RankBoost_Redirects::add( $s, $t, 0, $c, $k ) ? $imp++ : $skip++;
		}
		return array( 'done' => true, 'cursor' => 0, 'imported' => $imp, 'skipped' => $skip );
	}

	/* ---------- driver ---------- */

	/** Run one step of one stage. Returns array( done, cursor, imported, skipped ). */
	public static function step( $src, $stage, $cursor = 0, $overwrite = false, $dry = false ) {
		if ( ! isset( self::sources()[ $src ] ) ) { return new WP_Error( 'src', 'Unknown source.' ); }
		switch ( $stage ) {
			case 'posts':     $r = self::stage_posts( $src, $cursor, $overwrite, $dry ); break;
			case 'terms':     $r = self::stage_terms( $src, $overwrite, $dry ); break;
			case 'users':     $r = self::stage_users( $src, $overwrite, $dry ); break;
			case 'settings':  $r = self::stage_settings( $src, $overwrite, $dry ); break;
			case 'redirects': $r = self::stage_redirects( $src, $dry ); break;
			default: return new WP_Error( 'stage', 'Unknown stage.' );
		}
		if ( ! $dry && 'posts' === $stage && $r['imported'] ) { Sidcraft_RankBoost_Sitemap::bump(); }
		return $r;
	}

	public static function ajax() {
		check_ajax_referer( 'sidcraft_rankboost_migrate' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 ); }
		$r = self::step( isset( $_POST['src'] ) ? sanitize_key( wp_unslash( $_POST['src'] ) ) : '', isset( $_POST['stage'] ) ? sanitize_key( wp_unslash( $_POST['stage'] ) ) : '', isset( $_POST['cursor'] ) ? (int) $_POST['cursor'] : 0, ! empty( $_POST['overwrite'] ), ! empty( $_POST['dry'] ) );
		if ( is_wp_error( $r ) ) { wp_send_json_error( array( 'message' => $r->get_error_message() ) ); }
		wp_send_json_success( $r );
	}

	public static function render() {
		$found = self::detect(); $names = self::sources();
		echo '<p style="max-width:860px">' . esc_html__( 'Bring your SEO work over from another plugin. Titles, descriptions, main phrases, canonical addresses, noindex flags, social fields, category, tag and author settings, title templates and redirects are copied. Nothing is deleted from the other plugin, so you can run a test first and switch back at any time. Data of a plugin you already deleted is still in the database and is found too.', 'sidcraft-search-boost-suite' ) . '</p>';
		$any = false;
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Plugin', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Pages', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Categories / tags', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Authors', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Redirects', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Title templates', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $found as $src => $c ) {
			if ( ! $c['total'] ) { continue; } $any = true;
			echo '<tr><td><strong>' . esc_html( $names[ $src ] ) . '</strong></td><td>' . (int) $c['posts'] . '</td><td>' . (int) $c['terms'] . '</td><td>' . (int) $c['users'] . '</td><td>' . (int) $c['redirects'] . '</td><td>' . ( $c['settings'] ? esc_html__( 'yes', 'sidcraft-search-boost-suite' ) : '—' ) . '</td><td><button type="button" class="button sbs-mig" data-src="' . esc_attr( $src ) . '" data-dry="1">' . esc_html__( 'Test (changes nothing)', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button button-primary sbs-mig" data-src="' . esc_attr( $src ) . '">' . esc_html__( 'Import', 'sidcraft-search-boost-suite' ) . '</button></td></tr>';
		}
		if ( ! $any ) { echo '<tr><td colspan="7">' . esc_html__( 'No data from Yoast SEO, Rank Math, All in One SEO or SEOPress was found in this site’s database.', 'sidcraft-search-boost-suite' ) . '</td></tr>'; }
		echo '</tbody></table>';
		if ( $any ) {
			echo '<p><label><input type="checkbox" id="sbs-mig-over"> ' . esc_html__( 'Replace values I have already set here (otherwise existing values are kept)', 'sidcraft-search-boost-suite' ) . '</label></p>';
			echo '<pre id="sbs-mig-log" style="max-width:900px;min-height:60px;background:#f6f7f7;padding:10px;white-space:pre-wrap"></pre>';
			$cfg = wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'sidcraft_rankboost_migrate' ), 'stages' => array( 'settings' => __( 'Title templates', 'sidcraft-search-boost-suite' ), 'posts' => __( 'Pages and posts', 'sidcraft-search-boost-suite' ), 'terms' => __( 'Categories and tags', 'sidcraft-search-boost-suite' ), 'users' => __( 'Authors', 'sidcraft-search-boost-suite' ), 'redirects' => __( 'Redirects', 'sidcraft-search-boost-suite' ) ), 'would' => __( 'would be imported', 'sidcraft-search-boost-suite' ), 'did' => __( 'imported', 'sidcraft-search-boost-suite' ), 'skip' => __( 'skipped', 'sidcraft-search-boost-suite' ), 'fin' => __( 'Finished.', 'sidcraft-search-boost-suite' ) ) );
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cfg is wp_json_encode() output; the rest is a fixed script.
			Sidcraft_RankBoost_Util::inline_js( 'migrate', '(function(){var C=' . $cfg . ',L=document.getElementById("sbs-mig-log"),btns=document.querySelectorAll(".sbs-mig"),run=false;function log(t){L.textContent+=t+"\n"}function post(d){var p=new URLSearchParams();p.set("action","sidcraft_rankboost_migrate");p.set("_ajax_nonce",C.nonce);for(var k in d)p.set(k,d[k]);return fetch(C.ajax,{method:"POST",credentials:"same-origin",body:p}).then(function(r){return r.json()})}' .
				'async function go(src,dry){if(run)return;run=true;btns.forEach(function(b){b.disabled=true});L.textContent="";var over=document.getElementById("sbs-mig-over").checked?1:0;try{for(var st in C.stages){var cur=0,imp=0,sk=0;for(;;){var j=await post({src:src,stage:st,cursor:cur,overwrite:over,dry:dry?1:0});if(!j.success)throw new Error(j.data&&j.data.message||"error");imp+=j.data.imported;sk+=j.data.skipped;cur=j.data.cursor;if(j.data.done)break}log(C.stages[st]+": "+imp+" "+(dry?C.would:C.did)+", "+sk+" "+C.skip)}log(C.fin)}catch(e){log("Error: "+e.message)}run=false;btns.forEach(function(b){b.disabled=false})}' .
				'btns.forEach(function(b){b.addEventListener("click",function(){go(b.dataset.src,!!b.dataset.dry)})});})();' );
		}
	}
}
