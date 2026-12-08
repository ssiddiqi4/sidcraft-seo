<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Page Quality: one score per page from real, measured reading (active time, scroll depth, quick exits, click-through),
 * joined with Search Console, and safe actions (Draft, Noindex, 301, Archive) with an undo.
 */
class Sidcraft_VS_Quality {

	const MIN_VISITS = 5;     // A page needs this many measured visits before it gets a score.
	const LOG        = 'sidcraft_vs_actions';
	const NONCE      = 'sidcraft_vs_quality';
	const PER_PAGE   = 50;
	const NOINDEX    = '_sidcraft_rankboost_noindex';

	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ), 21 );
		add_action( 'admin_post_sidcraft_vs_quality_act', array( __CLASS__, 'act' ) );
		add_action( 'admin_post_sidcraft_vs_quality_undo', array( __CLASS__, 'undo' ) );
		add_action( 'admin_post_sidcraft_vs_quality_csv', array( __CLASS__, 'csv' ) );
	}

	/* ---------- the score (pure functions, no WordPress needed) ---------- */

	/**
	 * Turns one row of weighted sums into the numbers shown and a score from 0 to 100.
	 * Time on page 40 points (90 seconds or more is full marks), scroll depth 25, no quick exits 25, click-through 10 (30% or more is full).
	 * Page length is never penalised: the time is what people actually spent, not a target.
	 */
	public static function score( array $r ) {
		$w      = max( 0.0001, (float) $r['w'] );
		$visits = (int) $r['visits'];
		$act    = (float) $r['act'] / $w;
		$scroll = (float) $r['sc'] / $w;
		$quick  = (float) $r['quick'] / $w;
		$ctr    = (float) $r['clk'] / $w;
		$out    = array( 'visits' => $visits, 'time' => (int) round( $act ), 'scroll' => (int) round( $scroll ), 'quick' => (int) round( 100 * $quick ), 'ctr' => (int) round( 100 * $ctr ), 'score' => null, 'label' => 'few' );
		if ( $visits < self::MIN_VISITS ) { return $out; }
		$points = 40 * min( $act, 90 ) / 90 + 25 * min( $scroll, 100 ) / 100 + 25 * ( 1 - min( 1, $quick ) ) + 10 * min( 1, $ctr / 0.30 );
		$out['score'] = (int) round( max( 0, min( 100, $points ) ) );
		$out['label'] = ( $quick >= 0.60 || $out['score'] < 50 ) ? 'low' : ( $out['score'] >= 70 ? 'good' : 'fair' );
		return $out;
	}

	public static function labels() {
		return array(
			'good' => __( 'Good', 'sidcraft-search-boost-suite' ), 'fair' => __( 'Fair', 'sidcraft-search-boost-suite' ),
			'low'  => __( 'Low', 'sidcraft-search-boost-suite' ), 'few' => __( 'Not enough visits yet', 'sidcraft-search-boost-suite' ),
		);
	}

	/* ---------- the report ---------- */

	/** Search Console totals per address hash for the last 28 days: hash => array( clicks, impressions, position ). */
	private static function gsc_map() {
		if ( ! class_exists( 'Sidcraft_RankBoost_GSC' ) || ! Sidcraft_RankBoost_Google::connected() ) { return null; }
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT url_hash, SUM(clicks) AS c, SUM(impr) AS i, SUM(pos * impr) / NULLIF(SUM(impr), 0) AS p FROM %i WHERE period = 0 GROUP BY url_hash', Sidcraft_RankBoost_GSC::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table.
		$map  = array();
		foreach ( (array) $rows as $r ) { $map[ $r['url_hash'] ] = array( (int) $r['c'], (int) $r['i'], round( (float) $r['p'], 1 ) ); }
		return $map;
	}

	/** Every page with measured visits in the period, scored and joined with Search Console. */
	public static function report( $days ) {
		$days = in_array( (int) $days, array( 7, 28, 90 ), true ) ? (int) $days : 28;
		$to   = wp_date( 'Y-m-d' );
		$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$gsc  = self::gsc_map();
		$out  = array();
		foreach ( Sidcraft_VS_DB::engagement_by_page( $from, $to ) as $r ) {
			$row = self::score( $r );
			$row['path']  = $r['path'];
			$row['title'] = $r['title'];
			$h = $gsc ? Sidcraft_RankBoost_GSC::hash( home_url( $r['path'] ) ) : '';
			$g = $gsc && isset( $gsc[ $h ] ) ? $gsc[ $h ] : null;
			$row['gclicks'] = $g ? $g[0] : ( $gsc ? 0 : null );
			$row['gimpr']   = $g ? $g[1] : ( $gsc ? 0 : null );
			$row['gpos']    = $g ? $g[2] : null;
			$out[] = $row;
		}
		return array( 'rows' => $out, 'gsc' => null !== $gsc );
	}

	/** Filter and sort. $sort is one of score, visits, time, scroll, quick, ctr, gclicks, gimpr, path. Pages without a score always come last. */
	public static function arrange( array $rows, $status, $search, $sort, $dir ) {
		$status = in_array( $status, array( 'good', 'fair', 'low', 'few' ), true ) ? $status : '';
		$search = strtolower( trim( (string) $search ) );
		$rows   = array_values( array_filter( $rows, function ( $r ) use ( $status, $search ) {
			if ( '' !== $status && $r['label'] !== $status ) { return false; }
			return '' === $search || false !== strpos( strtolower( $r['path'] . ' ' . $r['title'] ), $search );
		} ) );
		$keys = array( 'score', 'visits', 'time', 'scroll', 'quick', 'ctr', 'gclicks', 'gimpr', 'path' );
		$sort = in_array( $sort, $keys, true ) ? $sort : 'score';
		$asc  = 'desc' !== $dir;
		usort( $rows, function ( $a, $b ) use ( $sort, $asc ) {
			$x = $a[ $sort ]; $y = $b[ $sort ];
			if ( null === $x && null === $y ) { return 0; }
			if ( null === $x ) { return 1; }
			if ( null === $y ) { return -1; }
			$c = is_string( $x ) ? strcmp( $x, $y ) : ( $x <=> $y );
			return $asc ? $c : -$c;
		} );
		return $rows;
	}

	/* ---------- what a page is on this site ---------- */

	/** The post behind an address, when it is a single published item the actions may touch. */
	private static function post_for( $path ) {
		$id = url_to_postid( home_url( $path ) );
		if ( ! $id ) { return null; }
		$p = get_post( $id );
		if ( ! $p || ! is_post_type_viewable( $p->post_type ) || ! in_array( $p->post_status, array( 'publish', 'private', 'draft', 'pending', 'future' ), true ) ) { return null; }
		return $p;
	}

	private static function redirect_of( $path ) {
		global $wpdb;
		$src = Sidcraft_RankBoost_Redirects::normalize( $path );
		return (string) $wpdb->get_var( $wpdb->prepare( "SELECT target FROM %i WHERE source = %s AND kind = 'exact'", Sidcraft_RankBoost_Redirects::table(), $src ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table.
	}

	/* ---------- actions ---------- */

	private static function log() { $l = get_option( self::LOG, array() ); return is_array( $l ) ? $l : array(); }

	private static function remember( array $entry ) {
		$l = self::log();
		array_unshift( $l, $entry + array( 'time' => time(), 'user' => get_current_user_id() ) );
		update_option( self::LOG, array_slice( $l, 0, 50 ), false );
	}

	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE );
	}

	private static function back( $msg, array $keep = array() ) {
		$args = array( 'page' => 'sidcraft-vs-quality', 'sq_msg' => rawurlencode( $msg ) );
		foreach ( array( 'days', 'status', 's', 'sort', 'dir', 'paged' ) as $k ) { if ( isset( $keep[ $k ] ) && '' !== $keep[ $k ] ) { $args[ $k ] = $keep[ $k ]; } }
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}

	/** Draft, noindex, 301 or Archive for the ticked pages. Every change except Archive is written to the log so it can be undone. */
	public static function act() {
		self::guard();
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- guard() has checked the nonce.
		$what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : '';
		$ids  = isset( $_POST['ids'] ) && is_array( $_POST['ids'] ) ? array_values( array_unique( array_filter( array_map( 'absint', wp_unslash( $_POST['ids'] ) ) ) ) ) : array();
		$to   = isset( $_POST['target'] ) ? esc_url_raw( trim( wp_unslash( $_POST['target'] ) ) ) : '';
		$keep = array();
		foreach ( array( 'days', 'status', 's', 'sort', 'dir', 'paged' ) as $k ) { $keep[ $k ] = isset( $_POST[ $k ] ) ? sanitize_text_field( wp_unslash( $_POST[ $k ] ) ) : ''; }
		// phpcs:enable
		if ( ! $ids ) { self::back( __( 'Tick at least one page first.', 'sidcraft-search-boost-suite' ), $keep ); }
		if ( ! in_array( $what, array( 'draft', 'noindex', 'redirect', 'archive' ), true ) ) { self::back( __( 'Choose an action first.', 'sidcraft-search-boost-suite' ), $keep ); }
		if ( 'redirect' === $what ) {
			if ( '' === $to ) { self::back( __( 'Type the address visitors should be sent to.', 'sidcraft-search-boost-suite' ), $keep ); }
			if ( 0 === strpos( $to, '/' ) && 0 !== strpos( $to, '//' ) ) { $to = home_url( $to ); }
			if ( ! Sidcraft_RankBoost_Settings::on( 'auto_redirects' ) ) { self::back( __( 'Redirects are switched off in Settings, so a 301 would not do anything. Switch them on first.', 'sidcraft-search-boost-suite' ), $keep ); }
		}
		$done = 0; $skipped = 0;
		if ( 'archive' === $what ) {
			$done = Sidcraft_RankBoost_Unlinked::archive( $ids );
			$skipped = count( $ids ) - $done;
		} else {
			foreach ( $ids as $id ) {
				$p = get_post( $id );
				if ( ! $p || ! current_user_can( 'edit_post', $id ) ) { $skipped++; continue; }
				if ( 'draft' === $what ) {
					if ( ! in_array( $p->post_status, array( 'publish', 'private', 'pending', 'future' ), true ) ) { $skipped++; continue; }
					$ok = wp_update_post( array( 'ID' => $id, 'post_status' => 'draft' ), true );
					if ( is_wp_error( $ok ) || ! $ok ) { $skipped++; continue; }
					self::remember( array( 'type' => 'draft', 'post' => $id, 'prev' => $p->post_status, 'title' => $p->post_title ) );
				} elseif ( 'noindex' === $what ) {
					$prev = get_post_meta( $id, self::NOINDEX, true );
					if ( '1' === (string) $prev ) { $skipped++; continue; }
					update_post_meta( $id, self::NOINDEX, '1' );
					self::remember( array( 'type' => 'noindex', 'post' => $id, 'prev' => (string) $prev, 'title' => $p->post_title ) );
				} else {
					$path = (string) wp_parse_url( get_permalink( $p ), PHP_URL_PATH );
					if ( 'publish' !== $p->post_status || ! Sidcraft_RankBoost_Redirects::add( $path, $to, 0, 301 ) ) { $skipped++; continue; }
					self::remember( array( 'type' => 'redirect', 'post' => $id, 'source' => Sidcraft_RankBoost_Redirects::normalize( $path ), 'target' => $to, 'title' => $p->post_title ) );
				}
				$done++;
			}
		}
		/* translators: 1: pages changed 2: pages skipped */
		self::back( sprintf( __( '%1$d page(s) changed, %2$d skipped (already done, not published, not allowed, or the redirect would loop).', 'sidcraft-search-boost-suite' ), $done, $skipped ), $keep );
	}

	/** Reverse one logged action. */
	public static function undo() {
		self::guard();
		$i   = isset( $_POST['i'] ) ? absint( $_POST['i'] ) : -1; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() has checked the nonce.
		$log = self::log();
		if ( ! isset( $log[ $i ] ) ) { self::back( __( 'That entry is gone.', 'sidcraft-search-boost-suite' ) ); }
		$e = $log[ $i ]; $msg = __( 'Undone.', 'sidcraft-search-boost-suite' );
		$id = (int) $e['post'];
		if ( 'draft' === $e['type'] ) {
			$p = get_post( $id );
			if ( $p && 'draft' === $p->post_status && current_user_can( 'edit_post', $id ) ) { wp_update_post( array( 'ID' => $id, 'post_status' => in_array( $e['prev'], array( 'publish', 'private', 'pending', 'future' ), true ) ? $e['prev'] : 'publish' ) ); } else { $msg = __( 'The page has changed since, so nothing was undone.', 'sidcraft-search-boost-suite' ); }
		} elseif ( 'noindex' === $e['type'] ) {
			if ( '' === (string) $e['prev'] ) { delete_post_meta( $id, self::NOINDEX ); } else { update_post_meta( $id, self::NOINDEX, $e['prev'] ); }
		} elseif ( 'redirect' === $e['type'] ) {
			global $wpdb;
			$rid = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM %i WHERE source = %s AND kind = 'exact'", Sidcraft_RankBoost_Redirects::table(), $e['source'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- the plugin's own table.
			if ( $rid ) { Sidcraft_RankBoost_Redirects::delete( $rid ); }
		}
		unset( $log[ $i ] );
		update_option( self::LOG, array_values( $log ), false );
		self::back( $msg );
	}

	/* ---------- screens ---------- */

	public static function menu() {
		add_submenu_page( 'sidcraft-search-boost-suite', __( 'Page Quality', 'sidcraft-search-boost-suite' ), __( 'Page Quality', 'sidcraft-search-boost-suite' ), 'manage_options', 'sidcraft-vs-quality', array( __CLASS__, 'page' ) );
	}

	private static function query_args() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filters on an admin screen.
		return array(
			'days'   => isset( $_GET['days'] ) ? absint( $_GET['days'] ) : 28,
			'status' => isset( $_GET['status'] ) ? sanitize_key( wp_unslash( $_GET['status'] ) ) : '',
			's'      => isset( $_GET['s'] ) ? sanitize_text_field( wp_unslash( $_GET['s'] ) ) : '',
			'sort'   => isset( $_GET['sort'] ) ? sanitize_key( wp_unslash( $_GET['sort'] ) ) : 'score',
			'dir'    => isset( $_GET['dir'] ) && 'desc' === $_GET['dir'] ? 'desc' : 'asc',
			'paged'  => isset( $_GET['paged'] ) ? max( 1, absint( $_GET['paged'] ) ) : 1,
		);
		// phpcs:enable
	}

	private static function head( $label, $key, array $q ) {
		$dir = ( $q['sort'] === $key && 'asc' === $q['dir'] ) ? 'desc' : 'asc';
		$url = add_query_arg( array_merge( $q, array( 'page' => 'sidcraft-vs-quality', 'sort' => $key, 'dir' => $dir, 'paged' => 1 ) ), admin_url( 'admin.php' ) );
		$mark = $q['sort'] === $key ? ( 'asc' === $q['dir'] ? ' ▲' : ' ▼' ) : '';
		return '<a href="' . esc_url( $url ) . '">' . esc_html( $label . $mark ) . '</a>';
	}

	public static function page() {
		if ( ! current_user_can( 'manage_options' ) ) { return; }
		$q    = self::query_args();
		$data = self::report( $q['days'] );
		$all  = $data['rows'];
		$cnt  = array( 'good' => 0, 'fair' => 0, 'low' => 0, 'few' => 0 );
		foreach ( $all as $r ) { $cnt[ $r['label'] ]++; }
		$rows  = self::arrange( $all, $q['status'], $q['s'], $q['sort'], $q['dir'] );
		$total = count( $rows );
		$pages = max( 1, (int) ceil( $total / self::PER_PAGE ) );
		$q['paged'] = min( $q['paged'], $pages );
		$slice = array_slice( $rows, ( $q['paged'] - 1 ) * self::PER_PAGE, self::PER_PAGE );
		$labels = self::labels();
		$colors = array( 'good' => '#00a32a', 'fair' => '#dba617', 'low' => '#d63638', 'few' => '#787c82' );

		echo '<div class="wrap"><h1>' . esc_html__( 'Page Quality', 'sidcraft-search-boost-suite' ) . '</h1>';
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended
		if ( isset( $_GET['sq_msg'] ) ) { echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( rawurldecode( sanitize_text_field( wp_unslash( $_GET['sq_msg'] ) ) ) ) . '</p></div>'; } // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		echo '<p style="max-width:900px">' . esc_html__( 'Which pages do real readers actually stay on? Each page gets a score from 0 to 100 from the visits measured on your site: how long people were really reading (the clock stops after 30 seconds without a scroll, tap or key), how far down they got, how many left within 15 seconds without going anywhere, and how many went on to another page. Robots are never counted. A page needs 5 measured visits to be scored; only visits made with this version of the plugin are measured.', 'sidcraft-search-boost-suite' ) . '</p>';

		echo '<p>';
		foreach ( $cnt as $k => $n ) { echo '<span style="display:inline-block;margin-right:14px"><b style="color:' . esc_attr( $colors[ $k ] ) . '">' . (int) $n . '</b> ' . esc_html( $labels[ $k ] ) . '</span>'; }
		echo '</p>';

		echo '<form method="get" style="margin:10px 0"><input type="hidden" name="page" value="sidcraft-vs-quality">';
		echo '<select name="days">';
		foreach ( array( 7 => __( 'Last 7 days', 'sidcraft-search-boost-suite' ), 28 => __( 'Last 28 days', 'sidcraft-search-boost-suite' ), 90 => __( 'Last 90 days', 'sidcraft-search-boost-suite' ) ) as $d => $l ) { echo '<option value="' . (int) $d . '"' . selected( $q['days'], $d, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select> <select name="status"><option value="">' . esc_html__( 'All qualities', 'sidcraft-search-boost-suite' ) . '</option>';
		foreach ( $labels as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $q['status'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select> <input type="search" name="s" value="' . esc_attr( $q['s'] ) . '" placeholder="' . esc_attr__( 'Search address or title', 'sidcraft-search-boost-suite' ) . '"> ';
		echo '<button class="button">' . esc_html__( 'Filter', 'sidcraft-search-boost-suite' ) . '</button> ';
		$csv = wp_nonce_url( add_query_arg( array( 'action' => 'sidcraft_vs_quality_csv', 'days' => $q['days'], 'status' => $q['status'], 's' => $q['s'], 'sort' => $q['sort'], 'dir' => $q['dir'] ), admin_url( 'admin-post.php' ) ), self::NONCE );
		echo '<a class="button" href="' . esc_url( $csv ) . '">' . esc_html__( 'Download CSV', 'sidcraft-search-boost-suite' ) . '</a></form>';

		if ( ! $data['gsc'] ) { echo '<p class="description">' . esc_html__( 'Connect Google Search Console under Insights to see clicks, impressions and position next to each score.', 'sidcraft-search-boost-suite' ) . '</p>'; }
		if ( ! $all ) { echo '<p><em>' . esc_html__( 'No measured visits yet. Pages appear here as people read them; make sure Visitor Stats is on, and clear your page cache once so cached pages load the new script.', 'sidcraft-search-boost-suite' ) . '</em></p>'; }

		if ( $slice ) {
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_vs_quality_act">';
			wp_nonce_field( self::NONCE );
			foreach ( array( 'days', 'status', 's', 'sort', 'dir', 'paged' ) as $k ) { echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $q[ $k ] ) . '">'; }
			echo '<p><select name="what"><option value="">' . esc_html__( 'With the ticked pages…', 'sidcraft-search-boost-suite' ) . '</option>';
			echo '<option value="draft">' . esc_html__( 'Set to Draft', 'sidcraft-search-boost-suite' ) . '</option><option value="noindex">' . esc_html__( 'Add noindex (keep it published, hide it from Google)', 'sidcraft-search-boost-suite' ) . '</option>';
			echo '<option value="redirect">' . esc_html__( '301 redirect to the address on the right', 'sidcraft-search-boost-suite' ) . '</option><option value="archive">' . esc_html__( 'Move to Archive', 'sidcraft-search-boost-suite' ) . '</option></select> ';
			echo '<input type="text" name="target" class="regular-text" placeholder="' . esc_attr__( 'Redirect to, for example /guides/', 'sidcraft-search-boost-suite' ) . '"> ';
			echo '<button class="button button-primary">' . esc_html__( 'Apply', 'sidcraft-search-boost-suite' ) . '</button> <span class="description">' . esc_html__( 'Nothing is ever deleted. Draft, noindex and 301 can be undone below.', 'sidcraft-search-boost-suite' ) . '</span></p>';

			echo '<table class="widefat striped" style="max-width:1300px"><thead><tr><td class="check-column"><input type="checkbox" onclick="var b=this.form.querySelectorAll(\'.sq-ck:not(:disabled)\');for(var i=0;i<b.length;i++){b[i].checked=this.checked;}"></td>';
			echo '<th>' . wp_kses( self::head( __( 'Page', 'sidcraft-search-boost-suite' ), 'path', $q ), array( 'a' => array( 'href' => array() ) ) ) . '</th>';
			foreach ( array( 'score' => __( 'Quality', 'sidcraft-search-boost-suite' ), 'visits' => __( 'Visits', 'sidcraft-search-boost-suite' ), 'time' => __( 'Active time', 'sidcraft-search-boost-suite' ), 'scroll' => __( 'Read to', 'sidcraft-search-boost-suite' ), 'quick' => __( 'Quick exits', 'sidcraft-search-boost-suite' ), 'ctr' => __( 'Went on', 'sidcraft-search-boost-suite' ), 'gclicks' => __( 'Google clicks', 'sidcraft-search-boost-suite' ), 'gimpr' => __( 'Impressions', 'sidcraft-search-boost-suite' ) ) as $k => $l ) {
				echo '<th>' . wp_kses( self::head( $l, $k, $q ), array( 'a' => array( 'href' => array() ) ) ) . '</th>';
			}
			echo '<th>' . esc_html__( 'Position', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Status', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( $slice as $r ) {
				$post = self::post_for( $r['path'] ); $redir = self::redirect_of( $r['path'] );
				$state = array();
				if ( $post && 'publish' !== $post->post_status ) { $state[] = 'draft' === $post->post_status ? __( 'Draft', 'sidcraft-search-boost-suite' ) : $post->post_status; }
				if ( $post && '1' === (string) get_post_meta( $post->ID, self::NOINDEX, true ) ) { $state[] = __( 'Noindex', 'sidcraft-search-boost-suite' ); }
				if ( '' !== $redir ) { $state[] = __( '301', 'sidcraft-search-boost-suite' ); }
				echo '<tr><th scope="row" class="check-column"><input type="checkbox" class="sq-ck" name="ids[]" value="' . (int) ( $post ? $post->ID : 0 ) . '"' . ( $post ? '' : ' disabled' ) . '></th>';
				echo '<td><a href="' . esc_url( home_url( $r['path'] ) ) . '" target="_blank" rel="noopener">' . esc_html( $r['title'] ? $r['title'] : $r['path'] ) . '</a><br><code>' . esc_html( $r['path'] ) . '</code></td>';
				echo '<td><b style="color:' . esc_attr( $colors[ $r['label'] ] ) . '">' . esc_html( null === $r['score'] ? '–' : $r['score'] ) . '</b> ' . esc_html( $labels[ $r['label'] ] ) . '</td>';
				echo '<td>' . (int) $r['visits'] . '</td><td>' . esc_html( $r['time'] ) . ' s</td><td>' . (int) $r['scroll'] . '%</td><td>' . (int) $r['quick'] . '%</td><td>' . (int) $r['ctr'] . '%</td>';
				echo '<td>' . ( null === $r['gclicks'] ? '–' : (int) $r['gclicks'] ) . '</td><td>' . ( null === $r['gimpr'] ? '–' : (int) $r['gimpr'] ) . '</td><td>' . ( null === $r['gpos'] ? '–' : esc_html( $r['gpos'] ) ) . '</td>';
				echo '<td>' . esc_html( $state ? implode( ', ', $state ) : ( $post ? __( 'Published', 'sidcraft-search-boost-suite' ) : __( 'Not a single page', 'sidcraft-search-boost-suite' ) ) ) . '</td></tr>';
			}
			echo '</tbody></table></form>';
			if ( $pages > 1 ) {
				echo '<p class="tablenav-pages">' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( array_merge( $q, array( 'page' => 'sidcraft-vs-quality', 'paged' => '%#%' ) ), admin_url( 'admin.php' ) ), 'format' => '', 'current' => $q['paged'], 'total' => $pages ) ) ) . '</p>';
			}
		} elseif ( $all ) {
			echo '<p><em>' . esc_html__( 'No page matches this filter.', 'sidcraft-search-boost-suite' ) . '</em></p>';
		}

		$log = self::log();
		if ( $log ) {
			echo '<h2>' . esc_html__( 'Recent actions', 'sidcraft-search-boost-suite' ) . '</h2><table class="widefat striped" style="max-width:900px"><tbody>';
			$names = array( 'draft' => __( 'Set to Draft', 'sidcraft-search-boost-suite' ), 'noindex' => __( 'Noindex added', 'sidcraft-search-boost-suite' ), 'redirect' => __( '301 redirect', 'sidcraft-search-boost-suite' ) );
			foreach ( array_slice( $log, 0, 15, true ) as $i => $e ) {
				echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', (int) $e['time'] ) ) . '</td><td>' . esc_html( $names[ $e['type'] ] ?? $e['type'] ) . '</td><td>' . esc_html( $e['title'] ?: '#' . $e['post'] ) . '</td><td>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_vs_quality_undo"><input type="hidden" name="i" value="' . (int) $i . '">';
				wp_nonce_field( self::NONCE );
				echo '<button class="button button-small">' . esc_html__( 'Undo', 'sidcraft-search-boost-suite' ) . '</button></form></td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</div>';
	}

	public static function csv() {
		self::guard();
		$q    = self::query_args();
		$data = self::report( $q['days'] );
		$rows = self::arrange( $data['rows'], $q['status'], $q['s'], $q['sort'], $q['dir'] );
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="page-quality-' . gmdate( 'Y-m-d' ) . '.csv"' );
		$out = fopen( 'php://output', 'w' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fputcsv( $out, array( 'path', 'title', 'quality', 'score', 'visits', 'active_seconds', 'read_to_percent', 'quick_exit_percent', 'went_on_percent', 'google_clicks', 'google_impressions', 'google_position' ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		foreach ( $rows as $r ) { fputcsv( $out, array( $r['path'], $r['title'], $r['label'], $r['score'], $r['visits'], $r['time'], $r['scroll'], $r['quick'], $r['ctr'], $r['gclicks'], $r['gimpr'], $r['gpos'] ) ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
		fclose( $out ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		exit;
	}
}
