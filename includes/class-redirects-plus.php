<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Screens and form handlers for redirect schedules, redirect categories and the richer 404 monitor. */
class Sidcraft_RankBoost_RedirectsPlus {

	private static function form_open( $do, $extra = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">';
		wp_nonce_field( 'sidcraft_rankboost_action' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_action"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		foreach ( $extra as $k => $v ) { echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( (string) $v ) . '">'; }
	}

	/** The three values the add form sends after "kind": from, to, category (false = field missing, so nothing is changed). */
	public static function window_args() {
		// phpcs:disable WordPress.Security.NonceVerification -- called only from the form handler, after check_admin_referer().
		$f = isset( $_POST['active_from'] ) ? sanitize_text_field( wp_unslash( $_POST['active_from'] ) ) : false;
		$t = isset( $_POST['active_to'] ) ? sanitize_text_field( wp_unslash( $_POST['active_to'] ) ) : false;
		$c = isset( $_POST['cat'] ) ? sanitize_text_field( wp_unslash( $_POST['cat'] ) ) : false;
		// phpcs:enable
		return array( $f, $t, $c );
	}

	private static function local( $utc ) { return $utc ? get_date_from_gmt( $utc, 'Y-m-d\TH:i' ) : ''; }

	/* ---------- Redirects tab ---------- */

	public static function render_redirects() {
		global $wpdb; $cats = Sidcraft_RankBoost_Redirects::categories();
		$cur = isset( $_GET['rcat'] ) ? sanitize_text_field( wp_unslash( $_GET['rcat'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification -- display filter only.
		echo '<p>' . esc_html__( 'Redirects are created automatically when a page address changes, and near-miss broken URLs are repaired by themselves. You can also add your own, including patterns that cover many addresses, group them in categories, and give them a start and end date.', 'sidcraft-search-boost-suite' ) . '</p>';
		self::form_open( 'add_redirect' ); echo '<p>';
		echo '<select name="kind"><option value="exact">' . esc_html__( 'One address', 'sidcraft-search-boost-suite' ) . '</option><option value="prefix">' . esc_html__( 'Everything starting with…', 'sidcraft-search-boost-suite' ) . '</option><option value="regex">' . esc_html__( 'Pattern (regex)', 'sidcraft-search-boost-suite' ) . '</option></select> ';
		echo '<input type="text" name="source" placeholder="/old-address" class="regular-text"> → <input type="text" name="target" placeholder="https://example.com/new-address" class="regular-text"> ';
		echo '<select name="code"><option value="301">301 ' . esc_html__( 'permanent', 'sidcraft-search-boost-suite' ) . '</option><option value="302">302 ' . esc_html__( 'temporary', 'sidcraft-search-boost-suite' ) . '</option><option value="307">307</option><option value="308">308</option><option value="410">410 ' . esc_html__( 'gone', 'sidcraft-search-boost-suite' ) . '</option><option value="451">451</option></select></p><p>';
		echo esc_html__( 'Category', 'sidcraft-search-boost-suite' ) . ' <input type="text" name="cat" list="sbs-rcats" maxlength="40" placeholder="' . esc_attr__( 'e.g. Spring sale', 'sidcraft-search-boost-suite' ) . '"><datalist id="sbs-rcats">'; foreach ( $cats as $c ) { echo '<option value="' . esc_attr( $c ) . '">'; } echo '</datalist> ';
		echo esc_html__( 'Starts', 'sidcraft-search-boost-suite' ) . ' <input type="datetime-local" name="active_from"> ' . esc_html__( 'Ends', 'sidcraft-search-boost-suite' ) . ' <input type="datetime-local" name="active_to"> <button class="button button-primary">' . esc_html__( 'Add redirect', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'Dates use your site’s time zone. Before the start date and after the end date the redirect does nothing, so a campaign address can switch on and off by itself. Examples. Everything starting with: /blog-old/ → /blog/* (the * is replaced by the rest of the address). Pattern: ^/product/(\\d+)/ → /shop/$1/. Patterns are case-insensitive and are checked in the order they were added.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" enctype="multipart/form-data" style="display:inline-block;margin:0 10px 8px 0">'; wp_nonce_field( 'sidcraft_rankboost_action' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_action"><input type="hidden" name="do" value="csv_import"><input type="file" name="csv" accept=".csv,text/csv"> <button class="button">' . esc_html__( 'Import CSV', 'sidcraft-search-boost-suite' ) . '</button> <span class="description">source,target,code,kind,category,from,to</span></form>';
		self::form_open( 'csv_export' ); echo '<button class="button">' . esc_html__( 'Export CSV', 'sidcraft-search-boost-suite' ) . '</button></form>';
		if ( $cats ) {
			echo '<form method="get" style="margin:10px 0"><input type="hidden" name="page" value="sidcraft-search-boost-suite"><input type="hidden" name="tab" value="redirects"><select name="rcat"><option value="">' . esc_html__( 'All categories', 'sidcraft-search-boost-suite' ) . '</option>';
			foreach ( $cats as $c ) { echo '<option value="' . esc_attr( $c ) . '" ' . selected( $cur, $c, false ) . '>' . esc_html( $c ) . '</option>'; }
			echo '</select> <button class="button">' . esc_html__( 'Filter', 'sidcraft-search-boost-suite' ) . '</button></form>';
		}
		$rows = '' !== $cur ? $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE cat = %s ORDER BY id DESC LIMIT %d', Sidcraft_RankBoost_Redirects::table(), $cur, 300 ) ) : $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id DESC LIMIT %d', Sidcraft_RankBoost_Redirects::table(), 300 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- custom plugin table.
		echo '<h2>' . esc_html__( 'Redirects', 'sidcraft-search-boost-suite' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'From', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'To', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Type', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Category and dates', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Hits', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
		foreach ( $rows as $r ) {
			$st = Sidcraft_RankBoost_Redirects::window_state( $r->active_from, $r->active_to ); $kind = $r->kind ?: 'exact';
			echo '<tr><td>' . ( 'exact' === $kind ? '' : '<em>' . esc_html( $kind ) . '</em> ' ) . '<code>' . esc_html( $r->source ) . '</code></td><td>' . esc_html( '' !== $r->target ? $r->target : '—' ) . '</td><td>' . esc_html( (int) $r->code . ' · ' . ( $r->auto ? __( 'automatic', 'sidcraft-search-boost-suite' ) : __( 'manual', 'sidcraft-search-boost-suite' ) ) ) . '</td><td>';
			if ( 'active' !== $st ) { echo '<strong style="color:' . ( 'expired' === $st ? '#b32d2e' : '#996800' ) . '">' . esc_html( 'expired' === $st ? __( 'Expired', 'sidcraft-search-boost-suite' ) : __( 'Scheduled', 'sidcraft-search-boost-suite' ) ) . '</strong> '; }
			self::form_open( 'redirect_meta', array( 'id' => $r->id ) );
			echo '<input type="text" name="cat" value="' . esc_attr( $r->cat ) . '" list="sbs-rcats" size="12" maxlength="40" placeholder="' . esc_attr__( 'category', 'sidcraft-search-boost-suite' ) . '"> <input type="datetime-local" name="active_from" value="' . esc_attr( self::local( $r->active_from ) ) . '"> → <input type="datetime-local" name="active_to" value="' . esc_attr( self::local( $r->active_to ) ) . '"> <button class="button button-small">' . esc_html__( 'Save', 'sidcraft-search-boost-suite' ) . '</button></form>';
			echo '</td><td>' . (int) $r->hits . '</td><td>'; self::form_open( 'del_redirect', array( 'id' => $r->id ) ); echo '<button class="button-link">' . esc_html__( 'Delete', 'sidcraft-search-boost-suite' ) . '</button></form></td></tr>';
		}
		if ( ! $rows ) { echo '<tr><td colspan="6">' . esc_html__( 'None yet.', 'sidcraft-search-boost-suite' ) . '</td></tr>'; }
		echo '</tbody></table>';
		/* translators: %s: link to the Broken URLs tab */
		echo '<p>' . wp_kses_post( sprintf( __( 'Addresses visitors reached that do not exist are listed under %s, where you can fix them.', 'sidcraft-search-boost-suite' ), '<a href="' . esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=urls' ) ) . '">' . esc_html__( 'Broken URLs', 'sidcraft-search-boost-suite' ) . '</a>' ) ) . '</p>';
	}

	/* ---------- Broken URLs: filters, bulk actions, settings ---------- */

	/** Filters from the address bar: q (text), min (visits), who (all|humans|bots), sort (hits|recent|first). */
	public static function filters() {
		// phpcs:disable WordPress.Security.NonceVerification -- display filters and a download of the same list; the bulk actions are posted with a nonce.
		$src = $_REQUEST;
		$who = isset( $src['who'] ) ? sanitize_key( wp_unslash( $src['who'] ) ) : 'all'; $sort = isset( $src['sort'] ) ? sanitize_key( wp_unslash( $src['sort'] ) ) : 'hits';
		$f = array( 'q' => isset( $src['q'] ) ? sanitize_text_field( wp_unslash( $src['q'] ) ) : '', 'min' => isset( $src['min'] ) ? max( 0, (int) $src['min'] ) : 0, 'who' => in_array( $who, array( 'all', 'humans', 'bots' ), true ) ? $who : 'all', 'sort' => in_array( $sort, array( 'hits', 'recent', 'first' ), true ) ? $sort : 'hits' );
		// phpcs:enable
		return $f;
	}

	/** Rows of the 404 list that match the filters. */
	public static function rows404( array $f, $limit = 100 ) {
		global $wpdb; $t = Sidcraft_RankBoost_Redirects::table404();
		$like = '' !== $f['q'] ? '%' . $wpdb->esc_like( $f['q'] ) . '%' : '%';
		$lo = 'bots' === $f['who'] ? 1 : 0; $hi = 'humans' === $f['who'] ? 0 : 1; $min = (int) $f['min']; $lim = (int) $limit;
		if ( 'recent' === $f['sort'] ) { return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE path LIKE %s AND hits >= %d AND bot >= %d AND bot <= %d ORDER BY last_seen DESC LIMIT %d', $t, $like, $min, $lo, $hi, $lim ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		if ( 'first' === $f['sort'] ) { return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE path LIKE %s AND hits >= %d AND bot >= %d AND bot <= %d ORDER BY first_seen DESC LIMIT %d', $t, $like, $min, $lo, $hi, $lim ) ); } // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
		return (array) $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE path LIKE %s AND hits >= %d AND bot >= %d AND bot <= %d ORDER BY hits DESC, last_seen DESC LIMIT %d', $t, $like, $min, $lo, $hi, $lim ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- our own table.
	}

	public static function render_404_panel() {
		$f = self::filters(); $m = Sidcraft_RankBoost_Redirects::m404();
		echo '<details style="margin:10px 0"><summary><strong>' . esc_html__( 'Monitor settings', 'sidcraft-search-boost-suite' ) . '</strong></summary><form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_rm_group' ); $n = Sidcraft_RankBoost_Redirects::M404;
		echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Robots', 'sidcraft-search-boost-suite' ) . '</th><td><label><input type="checkbox" name="' . esc_attr( $n ) . '[ignore_bots]" value="1" ' . checked( ! empty( $m['ignore_bots'] ), true, false ) . '> ' . esc_html__( 'Do not list addresses asked for by search engines, crawlers and scripts', 'sidcraft-search-boost-suite' ) . '</label></td></tr>';
		echo '<tr><th>' . esc_html__( 'Never list these', 'sidcraft-search-boost-suite' ) . '</th><td><textarea name="' . esc_attr( $n ) . '[ignore_paths]" rows="3" class="regular-text" placeholder="/wp-content/*&#10;/old-shop/">' . esc_textarea( $m['ignore_paths'] ) . '</textarea><p class="description">' . esc_html__( 'One per line: the start of an address, or a pattern with * for any text.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Keep the list for', 'sidcraft-search-boost-suite' ) . '</th><td><input type="number" min="7" max="365" name="' . esc_attr( $n ) . '[days]" value="' . (int) $m['days'] . '"> ' . esc_html__( 'days, at most', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="100" max="5000" name="' . esc_attr( $n ) . '[max]" value="' . (int) $m['max'] . '"> ' . esc_html__( 'addresses', 'sidcraft-search-boost-suite' ) . '</td></tr></table>'; submit_button( __( 'Save monitor settings', 'sidcraft-search-boost-suite' ), 'secondary' ); echo '</form></details>';
		echo '<form method="get" style="margin:10px 0"><input type="hidden" name="page" value="sidcraft-search-boost-suite"><input type="hidden" name="tab" value="urls">';
		echo '<input type="search" name="q" value="' . esc_attr( $f['q'] ) . '" placeholder="' . esc_attr__( 'Search addresses', 'sidcraft-search-boost-suite' ) . '"> ' . esc_html__( 'At least', 'sidcraft-search-boost-suite' ) . ' <input type="number" name="min" min="0" value="' . (int) $f['min'] . '" style="width:5em"> ' . esc_html__( 'visits', 'sidcraft-search-boost-suite' ) . ' <select name="who">';
		foreach ( array( 'all' => __( 'Everyone', 'sidcraft-search-boost-suite' ), 'humans' => __( 'People only', 'sidcraft-search-boost-suite' ), 'bots' => __( 'Robots only', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '" ' . selected( $f['who'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select> <select name="sort">'; foreach ( array( 'hits' => __( 'Most visits', 'sidcraft-search-boost-suite' ), 'recent' => __( 'Most recent', 'sidcraft-search-boost-suite' ), 'first' => __( 'Newest problems', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '" ' . selected( $f['sort'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select> <button class="button">' . esc_html__( 'Filter', 'sidcraft-search-boost-suite' ) . '</button></form>';
		$hidden = array( 'q' => $f['q'], 'min' => $f['min'], 'who' => $f['who'], 'sort' => $f['sort'] );
		self::form_open( 'urls_bulk', $hidden ); echo '<input type="url" name="target" placeholder="' . esc_attr__( 'Send every address in this list to…', 'sidcraft-search-boost-suite' ) . '" class="regular-text"> <button class="button" name="mode" value="redirect">' . esc_html__( 'Redirect all that match', 'sidcraft-search-boost-suite' ) . '</button> <button class="button" name="mode" value="dismiss" onclick="return confirm(\'' . esc_js( __( 'Remove every address that matches the filter from the list?', 'sidcraft-search-boost-suite' ) ) . '\')">' . esc_html__( 'Dismiss all that match', 'sidcraft-search-boost-suite' ) . '</button></form> ';
		self::form_open( 'urls_csv', $hidden ); echo '<button class="button">' . esc_html__( 'Download as CSV', 'sidcraft-search-boost-suite' ) . '</button></form>';
	}

	/* ---------- form handlers (called after the nonce and permission checks) ---------- */

	public static function handle( $do ) {
		// phpcs:disable WordPress.Security.NonceVerification -- the caller ran check_admin_referer() for this request.
		global $wpdb;
		if ( 'redirect_meta' === $do ) {
			$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0; $a = self::window_args();
			return Sidcraft_RankBoost_Redirects::update_meta( $id, (string) $a[2], (string) $a[0], (string) $a[1] ) ? __( 'Saved.', 'sidcraft-search-boost-suite' ) : __( 'Could not save.', 'sidcraft-search-boost-suite' );
		}
		$f = self::filters(); $rows = self::rows404( $f, 1000 );
		if ( 'urls_csv' === $do ) {
			$cell = function ( $v ) { $v = (string) $v; if ( '' !== $v && in_array( $v[0], array( '=', '+', '-', '@' ), true ) ) { $v = "'" . $v; } return '"' . str_replace( '"', '""', $v ) . '"'; };
			nocache_headers(); header( 'Content-Type: text/csv; charset=utf-8' ); header( 'Content-Disposition: attachment; filename="broken-urls-' . gmdate( 'Y-m-d' ) . '.csv"' ); echo "path,visits,first_seen,last_seen,robot,came_from,user_agent\n"; // phpcs:ignore WordPress.Security.EscapeOutput -- fixed header row of a CSV file.
			foreach ( $rows as $r ) { echo implode( ',', array( $cell( $r->path ), (int) $r->hits, $cell( $r->first_seen ), $cell( $r->last_seen ), (int) $r->bot, $cell( $r->referrer ), $cell( $r->ua ) ) ) . "\n"; } // phpcs:ignore WordPress.Security.EscapeOutput -- CSV cells are quoted and formula-safe.
			exit;
		}
		$mode = isset( $_POST['mode'] ) ? sanitize_key( wp_unslash( $_POST['mode'] ) ) : ''; $n = 0;
		if ( 'redirect' === $mode ) {
			$target = isset( $_POST['target'] ) ? esc_url_raw( wp_unslash( $_POST['target'] ) ) : ''; if ( '' === $target ) { return __( 'Type the address to send them to.', 'sidcraft-search-boost-suite' ); }
			foreach ( $rows as $r ) { if ( Sidcraft_RankBoost_Redirects::add( $r->path, $target, 0, 301, 'exact', false, false, __( 'From broken URLs', 'sidcraft-search-boost-suite' ) ) ) { ++$n; } }
			/* translators: %d: number of redirects */
			return sprintf( _n( '%d redirect created.', '%d redirects created.', $n, 'sidcraft-search-boost-suite' ), $n );
		}
		if ( 'dismiss' === $mode ) { foreach ( $rows as $r ) { Sidcraft_RankBoost_Redirects::delete_404( $r->id ); ++$n; } /* translators: %d: number of addresses */ return sprintf( _n( 'Dismissed %d address.', 'Dismissed %d addresses.', $n, 'sidcraft-search-boost-suite' ), $n ); }
		// phpcs:enable
		return '';
	}
}
