<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** The Insights tab: connection settings, what the site ranks for, striking-distance pages, low-click titles, Core Web Vitals. */
class Sidcraft_RankBoost_Insights {

	public static function init() {
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['insights'] = __( 'Insights', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_insights', array( __CLASS__, 'render' ) );
		add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_google_group', Sidcraft_RankBoost_Google::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Google', 'sanitize' ), 'default' => Sidcraft_RankBoost_Google::defaults() ) ); } );
		add_action( 'admin_post_sidcraft_rankboost_insights', array( __CLASS__, 'action' ) );
	}

	public static function action() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.', 403 ); }
		check_admin_referer( 'sidcraft_rankboost_insights' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; $msg = '';
		if ( 'sync' === $do ) {
			delete_transient( 'sidcraft_rankboost_gtoken' ); $r = Sidcraft_RankBoost_Gsc::sync();
			/* translators: 1: pages 2: rows */
			$msg = is_wp_error( $r ) ? $r->get_error_message() : sprintf( __( 'Search Console data loaded: %1$d pages, %2$d page and phrase combinations.', 'sidcraft-search-boost-suite' ), $r['pages'], $r['rows'] );
		} elseif ( 'cwv' === $do ) { $n = Sidcraft_RankBoost_Cwv::run(); $msg = sprintf( /* translators: %d: number of pages */ _n( '%d page checked.', '%d pages checked.', $n, 'sidcraft-search-boost-suite' ), $n ); }
		elseif ( 'digest' === $do ) { $o = Sidcraft_RankBoost_Google::all(); $to = '' !== $o['digest_email'] ? $o['digest_email'] : get_option( 'admin_email' ); $msg = wp_mail( $to, '[' . Sidcraft_RankBoost_Meta::site_name() . '] ' . __( 'Your weekly search report', 'sidcraft-search-boost-suite' ), Sidcraft_RankBoost_Gsc::digest_text() ) ? sprintf( /* translators: %s: email */ __( 'Report sent to %s.', 'sidcraft-search-boost-suite' ), $to ) : __( 'The email could not be sent.', 'sidcraft-search-boost-suite' ); }
		elseif ( 'apply' === $do ) {
			$id = isset( $_POST['post'] ) ? (int) $_POST['post'] : 0; $what = isset( $_POST['what'] ) ? sanitize_key( wp_unslash( $_POST['what'] ) ) : ''; $val = isset( $_POST['value'] ) ? sanitize_text_field( wp_unslash( $_POST['value'] ) ) : '';
			$msg = Sidcraft_RankBoost_Suggest::apply( $id, $what, $val ) ? __( 'Saved. The page now uses it.', 'sidcraft-search-boost-suite' ) : __( 'Could not save.', 'sidcraft-search-boost-suite' );
		}
		set_transient( 'sidcraft_rankboost_insights_msg', $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=insights' ) ); exit;
	}

	private static function btn( $do, $label, $class = 'button', array $extra = array() ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 6px 6px 0">'; wp_nonce_field( 'sidcraft_rankboost_insights' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_insights"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
		foreach ( $extra as $k => $v ) { echo '<input type="hidden" name="' . esc_attr( $k ) . '" value="' . esc_attr( $v ) . '">'; }
		echo '<button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function post_link( $url ) { $id = url_to_postid( $url ); return $id ? array( $id, get_the_title( $id ) ) : array( 0, '' ); }

	public static function render() {
		$m = get_transient( 'sidcraft_rankboost_insights_msg' ); if ( $m ) { delete_transient( 'sidcraft_rankboost_insights_msg' ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
		settings_errors( 'sidcraft_rankboost_google' );
		$o = Sidcraft_RankBoost_Google::all(); $n = esc_attr( Sidcraft_RankBoost_Google::OPTION ); $acct = Sidcraft_RankBoost_Google::account(); $conn = Sidcraft_RankBoost_Google::connected();
		$last = Sidcraft_RankBoost_Gsc::last(); $err = (string) get_option( 'sidcraft_rankboost_gsc_err', '' );
		echo '<p style="max-width:860px">' . esc_html__( 'See what your pages really rank for, which ones are closest to page one, and which titles lose clicks. The data comes from your own Google Search Console and is read once a day by a read-only service account. Nothing is sent to anyone else.', 'sidcraft-search-boost-suite' ) . '</p>';
		if ( $conn && $last ) {
			$t = Sidcraft_RankBoost_Gsc::totals( 0 ); $p = Sidcraft_RankBoost_Gsc::totals( 1 ); $d = function ( $a, $b ) { return $b ? sprintf( ' (%s%d%%)', $a >= $b ? '+' : '', round( ( $a - $b ) / $b * 100 ) ) : ''; };
			echo '<div style="display:flex;gap:12px;flex-wrap:wrap;margin:10px 0">';
			foreach ( array( array( __( 'Clicks', 'sidcraft-search-boost-suite' ), number_format_i18n( $t['clicks'] ) . $d( $t['clicks'], $p['clicks'] ) ), array( __( 'Impressions', 'sidcraft-search-boost-suite' ), number_format_i18n( $t['impr'] ) . $d( $t['impr'], $p['impr'] ) ), array( __( 'Average position', 'sidcraft-search-boost-suite' ), number_format_i18n( $t['pos'], 1 ) ), array( __( 'Click rate', 'sidcraft-search-boost-suite' ), number_format_i18n( $t['ctr'], 1 ) . '%' ) ) as $c ) { echo '<div style="background:#fff;border:1px solid #dcdcde;border-radius:6px;padding:10px 16px;min-width:140px"><div class="description">' . esc_html( $c[0] ) . '</div><div style="font-size:20px;font-weight:600">' . esc_html( $c[1] ) . '</div></div>'; }
			echo '</div><p class="description">' . esc_html( sprintf( /* translators: 1: time ago 2: start date 3: end date */ __( 'Updated %1$s ago · %2$s to %3$s (Google reports with a few days delay).', 'sidcraft-search-boost-suite' ), human_time_diff( (int) $last['time'] ), $last['from'], $last['to'] ) ) . '</p>';
		}
		if ( '' !== $err ) { echo '<div class="notice notice-error inline"><p>' . esc_html( $err ) . '</p></div>'; }
		if ( $conn ) { self::btn( 'sync', __( 'Load the data now', 'sidcraft-search-boost-suite' ), 'button button-primary' ); self::btn( 'digest', __( 'Email me the weekly report now', 'sidcraft-search-boost-suite' ) ); }

		if ( $conn && $last ) {
			$st = Sidcraft_RankBoost_Gsc::striking( 20 );
			echo '<h2>' . esc_html__( 'Closest to page one', 'sidcraft-search-boost-suite' ) . '</h2><p class="description">' . esc_html__( 'Positions 8 to 20 with many impressions. A better title, description or opening paragraph for that phrase often moves them up.', 'sidcraft-search-boost-suite' ) . '</p>';
			echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Phrase', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Page', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Position', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Impressions', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'What to do', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( $st as $r ) {
				$pp = self::post_link( $r['url'] ); echo '<tr><td><strong>' . esc_html( $r['q'] ) . '</strong></td><td>' . ( $pp[0] ? '<a href="' . esc_url( get_edit_post_link( $pp[0] ) ) . '">' . esc_html( $pp[1] ) . '</a>' : esc_html( $r['url'] ) ) . '</td><td>' . esc_html( number_format_i18n( $r['pos'], 1 ) ) . '</td><td>' . (int) $r['impr'] . '</td><td>';
				if ( $pp[0] ) { $tl = Sidcraft_RankBoost_Util::lower( Sidcraft_RankBoost_Meta::title_for_post( $pp[0] ) ); $ql = Sidcraft_RankBoost_Util::lower( $r['q'] ); if ( false === strpos( $tl, $ql ) ) { echo esc_html__( 'The phrase is not in the title. ', 'sidcraft-search-boost-suite' ); } foreach ( Sidcraft_RankBoost_Gsc::ideas( $pp[0], $r['q'] ) as $i ) { echo '<div style="margin:3px 0"><span class="description">' . esc_html( 'title' === $i['apply'] ? __( 'Title:', 'sidcraft-search-boost-suite' ) : __( 'Description:', 'sidcraft-search-boost-suite' ) ) . '</span> ' . esc_html( $i['value'] ) . ' '; self::btn( 'apply', __( 'Use', 'sidcraft-search-boost-suite' ), 'button button-small', array( 'post' => $pp[0], 'what' => $i['apply'], 'value' => $i['value'] ) ); echo '</div>'; } }
				echo '</td></tr>';
			}
			if ( ! $st ) { echo '<tr><td colspan="5">' . esc_html__( 'Nothing in that range yet.', 'sidcraft-search-boost-suite' ) . '</td></tr>'; }
			echo '</tbody></table>';
			$lc = Sidcraft_RankBoost_Gsc::low_ctr( 12 );
			echo '<h2>' . esc_html__( 'Titles that earn too few clicks', 'sidcraft-search-boost-suite' ) . '</h2><p class="description">' . esc_html__( 'These pages show up often but get far fewer clicks than their position usually brings. Try a clearer title.', 'sidcraft-search-boost-suite' ) . '</p>';
			echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Page', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Position', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Click rate', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Normal', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Ideas', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( $lc as $r ) {
				$pp = self::post_link( $r['url'] ); $q = ''; foreach ( Sidcraft_RankBoost_Gsc::top_queries( 1 ) as $x ) { $q = $x['q']; }
				global $wpdb; $tq = $wpdb->get_var( $wpdb->prepare( "SELECT q FROM %i WHERE period = 0 AND url_hash = %s AND q <> '' ORDER BY impr DESC LIMIT 1", Sidcraft_RankBoost_Gsc::table(), $r['url_hash'] ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				echo '<tr><td>' . ( $pp[0] ? '<a href="' . esc_url( get_edit_post_link( $pp[0] ) ) . '">' . esc_html( $pp[1] ) . '</a>' : esc_html( $r['url'] ) ) . '</td><td>' . esc_html( number_format_i18n( $r['pos'], 1 ) ) . '</td><td>' . esc_html( number_format_i18n( $r['ctr'], 1 ) ) . '%</td><td>' . esc_html( number_format_i18n( $r['expected'], 1 ) ) . '%</td><td>';
				if ( $pp[0] && $tq ) { foreach ( array_filter( Sidcraft_RankBoost_Gsc::ideas( $pp[0], $tq ), function ( $i ) { return 'title' === $i['apply']; } ) as $i ) { echo '<div style="margin:3px 0">' . esc_html( $i['value'] ) . ' '; self::btn( 'apply', __( 'Use', 'sidcraft-search-boost-suite' ), 'button button-small', array( 'post' => $pp[0], 'what' => 'title', 'value' => $i['value'] ) ); echo '</div>'; } }
				echo '</td></tr>';
			}
			if ( ! $lc ) { echo '<tr><td colspan="5">' . esc_html__( 'None found. Your titles earn about what their positions should.', 'sidcraft-search-boost-suite' ) . '</td></tr>'; }
			echo '</tbody></table>';
			echo '<div style="display:flex;gap:30px;flex-wrap:wrap;max-width:1100px"><div style="flex:1;min-width:360px"><h2>' . esc_html__( 'Top pages', 'sidcraft-search-boost-suite' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Page', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Clicks', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Pos.', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( Sidcraft_RankBoost_Gsc::top_pages( 12 ) as $r ) { echo '<tr><td style="word-break:break-all">' . esc_html( wp_parse_url( $r['url'], PHP_URL_PATH ) ?: $r['url'] ) . '</td><td>' . (int) $r['clicks'] . '</td><td>' . esc_html( number_format_i18n( $r['pos'], 1 ) ) . '</td></tr>'; }
			echo '</tbody></table></div><div style="flex:1;min-width:360px"><h2>' . esc_html__( 'Top phrases', 'sidcraft-search-boost-suite' ) . '</h2><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Phrase', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Clicks', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Pos.', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( Sidcraft_RankBoost_Gsc::top_queries( 12 ) as $r ) { echo '<tr><td>' . esc_html( $r['q'] ) . '</td><td>' . (int) $r['clicks'] . '</td><td>' . esc_html( number_format_i18n( $r['pos'], 1 ) ) . '</td></tr>'; }
			echo '</tbody></table></div></div>';
			$bq = get_option( 'sidcraft_rankboost_bing', array() ); if ( is_array( $bq ) && $bq ) { echo '<h2>' . esc_html__( 'Bing: top phrases', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html( implode( ' · ', array_map( function ( $r ) { return $r['query'] . ' (' . $r['clicks'] . ')'; }, array_slice( $bq, 0, 12 ) ) ) ) . '</p>'; }
		}

		// Core Web Vitals
		$cd = Sidcraft_RankBoost_Cwv::data();
		if ( $o['cwv_on'] && '' !== Sidcraft_RankBoost_Google::secret( 'crux_key' ) ) {
			echo '<h2>' . esc_html__( 'Core Web Vitals (real visitors)', 'sidcraft-search-boost-suite' ) . '</h2>'; self::btn( 'cwv', __( 'Check pages now', 'sidcraft-search-boost-suite' ) );
			$cerr = (string) get_option( 'sidcraft_rankboost_cwv_err', '' ); if ( '' !== $cerr ) { echo '<div class="notice notice-error inline"><p>' . esc_html( $cerr ) . '</p></div>'; }
			$rows = array_filter( $cd, function ( $r, $k ) { return 'site' !== $k && ! empty( $r['u'] ) && 'none' !== ( $r['src'] ?? '' ); }, ARRAY_FILTER_USE_BOTH );
			if ( ! $rows ) { echo '<p>' . esc_html__( 'No data yet. Pages need enough real visits for Google to publish numbers.', 'sidcraft-search-boost-suite' ) . '</p>'; }
			else {
				uasort( $rows, function ( $a, $b ) { $s = function ( $r ) { $x = 0; foreach ( array( 'lcp', 'inp', 'cls' ) as $m ) { $g = Sidcraft_RankBoost_Cwv::grade( $m, $r[ $m ] ?? null ); $x += 'poor' === $g ? 2 : ( 'ok' === $g ? 1 : 0 ); } return $x; }; return $s( $b ) <=> $s( $a ); } );
				echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th>' . esc_html__( 'Page', 'sidcraft-search-boost-suite' ) . '</th><th>LCP</th><th>INP</th><th>CLS</th><th>' . esc_html__( 'What to do', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
				$col = array( 'good' => '#1a7f37', 'ok' => '#d97706', 'poor' => '#cf222e', '' => '#646970' );
				foreach ( array_slice( $rows, 0, 25 ) as $r ) {
					$cell = function ( $m ) use ( $r, $col ) { $v = $r[ $m ] ?? null; if ( null === $v ) { return '—'; } $g = Sidcraft_RankBoost_Cwv::grade( $m, $v ); $t = 'cls' === $m ? number_format( $v, 2 ) : ( $v >= 1000 ? number_format( $v / 1000, 1 ) . ' s' : round( $v ) . ' ms' ); return '<span style="color:' . esc_attr( $col[ $g ] ) . ';font-weight:600">' . esc_html( $t ) . '</span>'; };
					$pid = url_to_postid( $r['u'] ); $tips = $pid ? Sidcraft_RankBoost_Cwv::tips( $pid, $r ) : array();
					echo '<tr><td style="word-break:break-all">' . esc_html( wp_parse_url( $r['u'], PHP_URL_PATH ) ?: $r['u'] ) . '</td><td>' . $cell( 'lcp' ) . '</td><td>' . $cell( 'inp' ) . '</td><td>' . $cell( 'cls' ) . '</td><td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in $cell.
					foreach ( array_slice( $tips, 0, 3 ) as $tp ) { echo '<div style="margin:2px 0">' . ( ! empty( $tp[1] ) ? '<a href="' . esc_url( $tp[1] ) . '">' : '' ) . esc_html( $tp[0] ) . ( ! empty( $tp[1] ) ? '</a>' : '' ) . '</div>'; }
					echo '</td></tr>';
				}
				echo '</tbody></table>';
			}
		}

		echo '<h2>' . esc_html__( 'Connection', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<ol style="max-width:860px"><li>' . esc_html__( 'In Google Cloud (console.cloud.google.com) create a project, turn on “Google Search Console API” (and “Google Analytics Data API” if you want visit numbers).', 'sidcraft-search-boost-suite' ) . '</li><li>' . esc_html__( 'Create a service account, add a key of type JSON and download the file.', 'sidcraft-search-boost-suite' ) . '</li><li>' . esc_html__( 'In Search Console > Settings > Users and permissions, add the service account’s email address (it ends in iam.gserviceaccount.com) as a user. Do the same in Google Analytics > Admin > Property access if you use it.', 'sidcraft-search-boost-suite' ) . '</li><li>' . esc_html__( 'Paste the file’s contents below. It is stored encrypted and is never shown again.', 'sidcraft-search-boost-suite' ) . '</li></ol>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_google_group' );
		echo '<table class="form-table" role="presentation"><tbody>';
		echo '<tr><th>' . esc_html__( 'Service-account key (JSON)', 'sidcraft-search-boost-suite' ) . '</th><td><textarea name="' . $n . '[sa]" rows="4" class="large-text code" autocomplete="off" placeholder="' . esc_attr( $acct ? sprintf( /* translators: %s: email */ __( 'Saved for %s. Paste a new file to replace it.', 'sidcraft-search-boost-suite' ), $acct['client_email'] ) : '{ "type": "service_account", … }' ) . '"></textarea>' . ( $acct ? ' <label><input type="checkbox" name="' . $n . '[sa_clear]" value="1"> ' . esc_html__( 'remove', 'sidcraft-search-boost-suite' ) . '</label>' : '' ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $n escaped above.
		echo '<tr><th>' . esc_html__( 'Search Console property', 'sidcraft-search-boost-suite' ) . '</th><td><input type="text" class="regular-text" name="' . $n . '[gsc_site]" value="' . esc_attr( $o['gsc_site'] ) . '" placeholder="' . esc_attr( 'sc-domain:' . wp_parse_url( home_url(), PHP_URL_HOST ) ) . '"><p class="description">' . esc_html__( 'Exactly as shown in Search Console: sc-domain:example.com for a domain property, or the full address with https:// and a closing slash.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th>' . esc_html__( 'Google Analytics 4 property ID', 'sidcraft-search-boost-suite' ) . '</th><td><input type="text" class="regular-text" name="' . $n . '[ga4]" value="' . esc_attr( $o['ga4'] ) . '" placeholder="123456789"> <span class="description">' . esc_html__( 'optional', 'sidcraft-search-boost-suite' ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th>' . esc_html__( 'Chrome UX Report API key', 'sidcraft-search-boost-suite' ) . '</th><td><input type="password" autocomplete="new-password" class="regular-text code" name="' . $n . '[crux_key]" placeholder="' . esc_attr( '' !== $o['crux_key'] ? __( 'saved (leave blank to keep)', 'sidcraft-search-boost-suite' ) : '' ) . '"> <label><input type="checkbox" name="' . $n . '[cwv_on]" value="1" ' . checked( ! empty( $o['cwv_on'] ), true, false ) . '> ' . esc_html__( 'check Core Web Vitals', 'sidcraft-search-boost-suite' ) . '</label><p class="description">' . esc_html__( 'A free API key from Google Cloud with “Chrome UX Report API” turned on. Page addresses are sent to Google.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th>' . esc_html__( 'Bing Webmaster API key', 'sidcraft-search-boost-suite' ) . '</th><td><input type="password" autocomplete="new-password" class="regular-text code" name="' . $n . '[bing_key]" placeholder="' . esc_attr( '' !== $o['bing_key'] ? __( 'saved (leave blank to keep)', 'sidcraft-search-boost-suite' ) : '' ) . '"> <span class="description">' . esc_html__( 'optional', 'sidcraft-search-boost-suite' ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th>' . esc_html__( 'Weekly report', 'sidcraft-search-boost-suite' ) . '</th><td><label><input type="checkbox" name="' . $n . '[digest_on]" value="1" ' . checked( ! empty( $o['digest_on'] ), true, false ) . '> ' . esc_html__( 'Email a weekly summary', 'sidcraft-search-boost-suite' ) . '</label> <input type="email" class="regular-text" name="' . $n . '[digest_email]" value="' . esc_attr( $o['digest_email'] ) . '" placeholder="' . esc_attr( get_option( 'admin_email' ) ) . '"></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<tr><th>' . esc_html__( 'Minimum impressions', 'sidcraft-search-boost-suite' ) . '</th><td><input type="number" class="small-text" min="1" name="' . $n . '[min_impr]" value="' . (int) $o['min_impr'] . '"> <span class="description">' . esc_html__( 'for the “closest to page one” and click-rate lists', 'sidcraft-search-boost-suite' ) . '</span></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</tbody></table>'; submit_button( __( 'Save connection', 'sidcraft-search-boost-suite' ) ); echo '</form>';
		Sidcraft_RankBoost_GIndex::render();
		Sidcraft_RankBoost_RankTracker::render();
		Sidcraft_RankBoost_Tools::render_winlose();
		Sidcraft_RankBoost_Inspect::render();
	}
}
