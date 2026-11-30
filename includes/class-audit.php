<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Scores every page and post (0-100) on practical SEO checks, on save and once a day, and repairs what can be repaired. */
class Sidcraft_RankBoost_Audit {

	const CRON = 'sidcraft_rankboost_daily_audit';

	public static function schedule() {
		if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 300, 'daily', self::CRON ); }
	}

	public static function unschedule() { wp_clear_scheduled_hook( self::CRON ); wp_clear_scheduled_hook( 'sidcraft_rankboost_audit_more' ); }

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'daily' ) );
		add_action( 'sidcraft_rankboost_audit_more', array( __CLASS__, 'batch_event' ) );
		add_action( 'wp_ajax_sidcraft_rankboost_audit', array( __CLASS__, 'ajax_step' ) );
		add_action( 'wp_ajax_sidcraft_rankboost_fix', array( 'Sidcraft_RankBoost_Fixer', 'ajax' ) );
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 30, 2 );
		add_action( 'init', array( __CLASS__, 'schedule' ) );
		add_action( 'init', array( __CLASS__, 'after_update' ), 5 );
		add_action( 'save_post', function () { delete_transient( 'sidcraft_rankboost_slugs' ); } );
	}

	/** After an update, drop queued background scans from the old version so they cannot pile up. */
	public static function after_update() {
		if ( get_option( 'sidcraft_rankboost_ver' ) === SIDCRAFT_RANKBOOST_VERSION ) { return; }
		wp_clear_scheduled_hook( 'sidcraft_rankboost_audit_more' );
		wp_clear_scheduled_hook( Sidcraft_RankBoost_Links::EVENT );
		delete_transient( 'sidcraft_rankboost_resume' ); delete_transient( 'sidcraft_rankboost_scope' );
		update_option( 'sidcraft_rankboost_ver', SIDCRAFT_RANKBOOST_VERSION, false );
	}

	/* ---------- the checks ---------- */

	/**
	 * @return array{score:int,issues:array<int,array{id:string,sev:string,msg:string}>,focus:string}
	 */
	public static function analyze( $post ) {
		$post   = get_post( $post );
		$text   = Sidcraft_RankBoost_Util::post_text( $post );
		$words  = Sidcraft_RankBoost_Util::word_count( $text );
		$title  = Sidcraft_RankBoost_Meta::title_for_post( $post );
		$desc   = Sidcraft_RankBoost_Meta::description_for_post( $post );
		$focus  = Sidcraft_RankBoost_Meta::focus_for_post( $post->ID );
		$score  = 0;
		$issues = array();
		$add    = function ( $id, $sev, $msg ) use ( &$issues ) { $issues[] = array( 'id' => $id, 'sev' => $sev, 'msg' => $msg ); };

		// 1. Title (10)
		$tl = Sidcraft_RankBoost_Util::len( $title );
		if ( $tl >= 25 && $tl <= 60 ) { $score += 10; }
		elseif ( $tl > 0 ) { $score += 5; $add( 'title', 'low', $tl < 25 ? __( 'Title is short (under 25 characters).', 'sidcraft-search-boost-suite' ) : __( 'Title is long and will be cut off in search results.', 'sidcraft-search-boost-suite' ) ); }
		else { $add( 'title', 'high', __( 'No title.', 'sidcraft-search-boost-suite' ) ); }

		// 2. Description (10)
		$dl = Sidcraft_RankBoost_Util::len( $desc );
		if ( $dl >= 70 && $dl <= 160 ) { $score += 10; }
		elseif ( $dl >= 40 ) { $score += 6; $add( 'desc', 'low', __( 'Description is short; the page has little text to summarise.', 'sidcraft-search-boost-suite' ) ); }
		else { $add( 'desc', 'medium', __( 'Not enough text to write a useful description.', 'sidcraft-search-boost-suite' ) ); }

		// 3. Content length (15)
		if ( $words >= 300 ) { $score += 15; }
		elseif ( $words >= 150 ) { $score += 9; $add( 'thin', 'low', sprintf( /* translators: %d: number of words on the page. */ __( 'Short page (%d words). 300+ words ranks more easily.', 'sidcraft-search-boost-suite' ), $words ) ); }
		else { $add( 'thin', 'medium', sprintf( /* translators: %d: number of words on the page. */ __( 'Thin content (%d words).', 'sidcraft-search-boost-suite' ), $words ) ); }

		// 4. Headings (10)
		$heads = Sidcraft_RankBoost_Util::headings( $post );
		$h1    = count( array_filter( $heads, function ( $h ) { return 1 === $h[0]; } ) );
		$h2    = count( array_filter( $heads, function ( $h ) { return 2 === $h[0]; } ) );
		if ( $h1 > 1 ) { $add( 'h1', 'medium', __( 'More than one H1 heading in the content.', 'sidcraft-search-boost-suite' ) ); $score += 4; }
		elseif ( $words > 600 && $h2 < 2 ) { $add( 'h2', 'low', __( 'Long page without section headings (H2).', 'sidcraft-search-boost-suite' ) ); $score += 6; }
		else { $score += 10; }

		// 5. Image alt text (10) - automatic alt text counts as handled.
		$imgs = Sidcraft_RankBoost_Util::post_images( $post );
		if ( ! $imgs ) { $score += 5; $add( 'noimg', 'low', __( 'No images on the page.', 'sidcraft-search-boost-suite' ) ); }
		else { $score += 10; }

		// 6. Internal links (10)
		$home  = wp_parse_url( home_url(), PHP_URL_HOST );
		$src   = $post->post_content . ' ' . (string) get_post_meta( $post->ID, '_sidsyn_document_data', true );
		$links = 0;
		$cands = array();
		if ( preg_match_all( '#href=\\\\?["\']([^"\'\\\\]+)#i', $src, $m ) ) { $cands = array_merge( $cands, $m[1] ); }
		// Page-builder data keeps links in "url"/"link" fields instead of href attributes.
		if ( preg_match_all( '#"(?:url|link|href)"\s*:\s*"([^"]+)"#i', $src, $m2 ) ) { $cands = array_merge( $cands, array_map( 'stripslashes', $m2[1] ) ); }
		foreach ( $cands as $href ) {
			$href = trim( $href );
			if ( '' === $href || '#' === $href[0] || 0 === strpos( $href, 'mailto:' ) || 0 === strpos( $href, 'tel:' ) || preg_match( '#\.(?:jpe?g|png|gif|webp|svg|avif)(\?.*)?$#i', $href ) ) { continue; }
			$h = wp_parse_url( $href, PHP_URL_HOST );
			if ( ! $h || $h === $home || 'www.' . $home === $h || $h === 'www.' . $home ) { $links++; }
		}
		if ( $links >= 1 || ( 'post' === $post->post_type && Sidcraft_RankBoost_Settings::on( 'related_links' ) ) || ( 'post' !== $post->post_type && Sidcraft_RankBoost_Settings::on( 'related_pages' ) ) ) { $score += 10; } else { $add( 'links', 'low', __( 'No links to other pages on this site.', 'sidcraft-search-boost-suite' ) ); }

		// 7. Focus keyword (10)
		if ( '' !== $focus ) {
			$q        = function ( $t ) { return str_replace( array( '’', '‘', '“', '”' ), array( "'", "'", '"', '"' ), (string) $t ); };
			$in_title = false !== Sidcraft_RankBoost_Util::ipos( $q( Sidcraft_RankBoost_Util::clean( get_the_title( $post ) ) ), $q( $focus ) );
			$first    = Sidcraft_RankBoost_Util::sub( Sidcraft_RankBoost_Util::lower( $q( $text ) ), 0, 600 );
			$in_text  = false !== Sidcraft_RankBoost_Util::pos( $first, $q( $focus ) );
			$score   += ( $in_title ? 5 : 0 ) + ( $in_text ? 5 : 0 );
			if ( ! $in_title ) { $add( 'kw_title', 'low', sprintf( /* translators: %s: main phrase of the page. */ __( 'Main phrase “%s” is not in the title.', 'sidcraft-search-boost-suite' ), $focus ) ); }
			if ( ! $in_text && $words >= 100 ) { $add( 'kw_intro', 'low', sprintf( /* translators: %s: main phrase of the page. */ __( 'Main phrase “%s” is not in the first paragraph.', 'sidcraft-search-boost-suite' ), $focus ) ); }
		} else { $score += 5; }

		// 8. Slug (5)
		$slug = (string) $post->post_name;
		if ( strlen( $slug ) <= 75 && ! preg_match( '/[A-Z_]/', $slug ) ) { $score += 5; }
		else { $add( 'slug', 'low', __( 'Web address (slug) is very long or has capitals/underscores.', 'sidcraft-search-boost-suite' ) ); }

		// 9. Social image (5)
		if ( has_post_thumbnail( $post ) || $imgs ) { $score += 5; } else { $add( 'social', 'low', __( 'No image: social shares will show a plain card.', 'sidcraft-search-boost-suite' ) ); }

		// 10. Readability (5)
		$avg = Sidcraft_RankBoost_Util::avg_sentence_words( $text );
		if ( $words < 80 || $avg <= 25 ) { $score += 5; } else { $add( 'read', 'low', sprintf( /* translators: %d: average words per sentence. */ __( 'Sentences average %d words; shorter is easier to read.', 'sidcraft-search-boost-suite' ), round( $avg ) ) ); $score += 2; }

		// 11. Indexable (5)
		if ( Sidcraft_RankBoost_Meta::override( $post->ID, 'noindex' ) ) { $add( 'noindex', 'high', __( 'Hidden from search engines (noindex).', 'sidcraft-search-boost-suite' ) ); } else { $score += 5; }

		// 12. Inbound links (5)
		$inbound = self::inbound( $post );
		if ( $inbound > 0 || is_front_page() ) { $score += 5; } else { $add( 'orphan', 'medium', __( 'No other page or menu links here (orphan page).', 'sidcraft-search-boost-suite' ) ); }

		return array( 'score' => max( 0, min( 100, $score ) ), 'issues' => $issues, 'focus' => $focus );
	}

	/** How many menu items and other published pages link to this post. Capped for speed. */
	public static function inbound( $post ) {
		global $wpdb;
		$path = rtrim( (string) wp_parse_url( get_permalink( $post ), PHP_URL_PATH ), '/' );
		if ( '' === $path ) { return 1; }
		$like = '%' . $wpdb->esc_like( $path ) . '%';
		$n = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only count; result is cached by the daily audit.
			"SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'publish' AND ID <> %d AND post_type NOT IN ('revision','attachment','nav_menu_item') AND post_content LIKE %s LIMIT 1",
			$post->ID, $like
		) );
		if ( $n ) { return $n; }
		$n = (int) $wpdb->get_var( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only count; result is cached by the daily audit.
			"SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE post_id <> %d AND meta_key IN ('_sidsyn_document_data','_menu_item_url') AND meta_value LIKE %s",
			$post->ID, $like
		) );
		if ( $n ) { return $n; }
		// Links listed on a related page by the one-click fix.
		$n = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s", Sidcraft_RankBoost_Fixer::EXTRA, '%,' . (int) $post->ID . ',%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only count.
		if ( $n ) { return $n; }
		// Menu items that point at the post itself.
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_menu_item_object_id' AND meta_value = %s", (string) $post->ID ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- read-only count.
	}

	/* ---------- running ---------- */

	public static function store( $post ) {
		$post = get_post( $post );
		$r    = self::analyze( $post );
		update_post_meta( $post->ID, '_sidcraft_rankboost_score', $r['score'] );
		update_post_meta( $post->ID, '_sidcraft_rankboost_issues', wp_slash( wp_json_encode( $r['issues'] ) ) );
		update_post_meta( $post->ID, '_sidcraft_rankboost_checked', time() );
		if ( '' === Sidcraft_RankBoost_Meta::override( $post->ID, 'focus' ) && '' !== $r['focus'] ) { update_post_meta( $post->ID, '_sidcraft_rankboost_focus_auto', $r['focus'] ); }
		return $r;
	}

	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || 'publish' !== $post->post_status ) { return; }
		if ( ! in_array( $post->post_type, Sidcraft_RankBoost_Util::post_types(), true ) ) { return; }
		self::store( $post );
	}

	/** IDs the audit covers: every page plus the newest posts, up to the "Posts to check" limit. null = every post. */
	public static function scope_ids() {
		$limit = (int) Sidcraft_RankBoost_Settings::get( 'audit_limit' );
		if ( $limit <= 0 ) { return null; }
		$ids = get_transient( 'sidcraft_rankboost_scope' );
		if ( is_array( $ids ) && ( $ids['limit'] ?? 0 ) === $limit ) { return $ids['ids']; }
		$out = array();
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) {
			$n = is_post_type_hierarchical( $pt ) ? 2000 : $limit;
			$out = array_merge( $out, get_posts( array( 'post_type' => $pt, 'post_status' => 'publish', 'posts_per_page' => $n, 'fields' => 'ids', 'orderby' => 'date', 'order' => 'DESC', 'no_found_rows' => true ) ) );
		}
		$out = array_values( array_unique( array_map( 'intval', $out ) ) );
		set_transient( 'sidcraft_rankboost_scope', array( 'limit' => $limit, 'ids' => $out ), 15 * MINUTE_IN_SECONDS );
		return $out;
	}

	/** True while the server is already busy: background work waits. */
	public static function busy() {
		if ( ! function_exists( 'sys_getloadavg' ) ) { return false; }
		$l = sys_getloadavg();
		return is_array( $l ) && isset( $l[0] ) && (float) $l[0] > 4.0;
	}

	/** Posts in scope that were not checked in the last day (newest first). */
	private static function waiting( $limit = 0 ) {
		global $wpdb;
		$scope = self::scope_ids();
		if ( null === $scope ) {
			$q = new WP_Query( array(
				'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'posts_per_page' => $limit > 0 ? $limit : 1, 'fields' => 'ids', 'orderby' => 'ID', 'order' => 'ASC',
				'meta_query' => // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- needed to find unaudited posts.
				 array( 'relation' => 'OR', array( 'key' => '_sidcraft_rankboost_checked', 'compare' => 'NOT EXISTS' ), array( 'key' => '_sidcraft_rankboost_checked', 'value' => time() - DAY_IN_SECONDS, 'compare' => '<', 'type' => 'NUMERIC' ) ),
			) );
			return array( array_map( 'intval', $q->posts ), (int) $q->found_posts );
		}
		if ( ! $scope ) { return array( array(), 0 ); }
		$fresh = array();
		foreach ( array_chunk( $scope, 1000 ) as $chunk ) {
			$in = implode( ',', array_map( 'intval', $chunk ) );
			$fresh = array_merge( $fresh, $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value > %d AND post_id IN ($in)", '_sidcraft_rankboost_checked', time() - DAY_IN_SECONDS ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- integers only.
		}
		$todo = array_values( array_diff( $scope, array_map( 'intval', $fresh ) ) );
		return array( $limit > 0 ? array_slice( $todo, 0, $limit ) : array(), count( $todo ) );
	}

	/** Audit up to $limit posts that have not been checked yet or changed since. Returns how many are still waiting. */
	public static function batch( $limit = 40, $budget = 20 ) {
		$start = microtime( true );
		list( $ids, ) = self::waiting( (int) $limit );
		foreach ( $ids as $id ) {
			self::store( $id );
			if ( ( microtime( true ) - $start ) > $budget ) { break; }
		}
		return self::pending();
	}

	/** Forget every audit mark so all pages are checked again. */
	public static function reset_marks() {
		global $wpdb;
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_sidcraft_rankboost_checked' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- re-check everything, not only what is older than a day.
	}

	/** Published pages and posts that are audited. */
	public static function total() {
		$scope = self::scope_ids();
		if ( null !== $scope ) { return count( $scope ); }
		$n = 0;
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { $c = wp_count_posts( $pt ); $n += isset( $c->publish ) ? (int) $c->publish : 0; }
		return $n;
	}

	/**
	 * One small step of a full audit, called again and again from the admin screen so no single request runs long
	 * (long requests hit the web server's time limit on slower hosting).
	 */
	public static function ajax_step() {
		check_ajax_referer( 'sidcraft_rankboost_audit' );
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( 'forbidden', 403 ); }
		if ( ! empty( $_POST['reset'] ) ) { self::reset_marks(); delete_transient( 'sidcraft_rankboost_resume' ); }
		$left = self::batch( 4, 6 );
		if ( $left <= 0 ) {
			self::summary( true );
			update_option( 'sidcraft_rankboost_last_run', time(), false );
			delete_transient( 'sidcraft_rankboost_resume' );
		}
		wp_send_json_success( array( 'left' => $left, 'total' => self::total(), 'done' => $left <= 0 ) );
	}

	public static function pending() {
		list( , $n ) = self::waiting( 0 );
		return (int) $n;
	}

	public static function daily() {
		if ( ! Sidcraft_RankBoost_Settings::on( 'daily_audit' ) ) { return; }
		if ( self::busy() ) { wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, self::CRON ); return; }
		if ( Sidcraft_RankBoost_Settings::on( 'auto_alt' ) ) { Sidcraft_RankBoost_Images::fix_library( 100 ); }
		Sidcraft_RankBoost_Redirects::prune();
		delete_transient( 'sidcraft_rankboost_slugs' );
		self::more( self::batch( 10, 10 ) );
		update_option( 'sidcraft_rankboost_last_run', time(), false );
		do_action( 'sidcraft_rankboost_after_daily' );
	}

	public static function batch_event() {
		if ( self::busy() ) { wp_schedule_single_event( time() + 10 * MINUTE_IN_SECONDS, 'sidcraft_rankboost_audit_more' ); return; }
		if ( get_transient( 'sidcraft_rankboost_audit_lock' ) ) { return; }
		set_transient( 'sidcraft_rankboost_audit_lock', 1, 2 * MINUTE_IN_SECONDS );
		self::more( self::batch( 10, 8 ) );
		delete_transient( 'sidcraft_rankboost_audit_lock' );
	}

	/** After a batch: plan the next one a few minutes on, and refresh the dashboard numbers only now and then. */
	private static function more( $left ) {
		if ( $left > 0 ) {
			if ( ! wp_next_scheduled( 'sidcraft_rankboost_audit_more' ) ) { wp_schedule_single_event( time() + 5 * MINUTE_IN_SECONDS, 'sidcraft_rankboost_audit_more' ); }
			if ( ! get_transient( 'sidcraft_rankboost_summary_lock' ) ) { set_transient( 'sidcraft_rankboost_summary_lock', 1, 30 * MINUTE_IN_SECONDS ); self::summary( true ); }
			return;
		}
		self::summary( true );
	}

	/** Site-wide numbers for the dashboard. */
	public static function summary( $refresh = false ) {
		$s = get_transient( 'sidcraft_rankboost_summary' );
		if ( ! $refresh && is_array( $s ) ) { return $s; }
		global $wpdb;
		$types = Sidcraft_RankBoost_Util::post_types();
		$in    = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$scope = self::scope_ids(); $only = null === $scope ? '' : ( $scope ? ' AND p.ID IN (' . implode( ',', array_map( 'intval', $scope ) ) . ')' : ' AND 1 = 0' );
		$rows  = $wpdb->get_results( $wpdb->prepare( // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- one %s per post type; summary is cached in a transient.
			"SELECT p.ID, CAST(s.meta_value AS UNSIGNED) AS score, i.meta_value AS issues FROM {$wpdb->posts} p
			 JOIN {$wpdb->postmeta} s ON s.post_id = p.ID AND s.meta_key = '_sidcraft_rankboost_score'
			 LEFT JOIN {$wpdb->postmeta} i ON i.post_id = p.ID AND i.meta_key = '_sidcraft_rankboost_issues'
			 WHERE p.post_status = 'publish' AND p.post_type IN ($in){$only}", $types ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.DirectDatabaseQuery -- one %s per post type, built above.
		$total = count( $rows ); $sum = 0; $good = 0; $ok = 0; $bad = 0; $by = array();
		foreach ( $rows as $r ) {
			$sc = (int) $r['score']; $sum += $sc;
			if ( $sc >= 80 ) { $good++; } elseif ( $sc >= 60 ) { $ok++; } else { $bad++; }
			$list = json_decode( (string) $r['issues'], true );
			foreach ( (array) $list as $is ) { $by[ $is['id'] ] = array( 'msg' => $is['msg'], 'n' => ( isset( $by[ $is['id'] ] ) ? $by[ $is['id'] ]['n'] : 0 ) + 1, 'sev' => $is['sev'] ); }
		}
		uasort( $by, function ( $a, $b ) { return $b['n'] <=> $a['n']; } );
		$s = array( 'total' => $total, 'avg' => $total ? (int) round( $sum / $total ) : 0, 'good' => $good, 'ok' => $ok, 'bad' => $bad, 'top' => array_slice( $by, 0, 8, true ), 'time' => time() );
		set_transient( 'sidcraft_rankboost_summary', $s, 12 * HOUR_IN_SECONDS );
		return $s;
	}
}
