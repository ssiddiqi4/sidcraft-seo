<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * White-label reports and client management: keep a list of clients, each with a Search Console property the same Google
 * service account can read, and e-mail them a branded report of how their site did, weekly or monthly.
 */
class Sidcraft_RankBoost_Clients {

	const WL = 'sidcraft_rankboost_wl';
	const CL = 'sidcraft_rankboost_clients';
	const CRON = 'sidcraft_rankboost_clients_cron';
	const ACTION = 'sidcraft_rankboost_clients_do';
	const MAX = 50;

	public static function wl_defaults() { return array( 'brand' => '', 'logo' => '', 'color' => '#2b4fe0', 'footer' => '', 'from_name' => '', 'from_email' => '', 'reply_to' => '', 'hide_credit' => 0 ); }
	public static function wl() { $o = get_option( self::WL, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::wl_defaults() ); }
	public static function clients() { $c = get_option( self::CL, array() ); return is_array( $c ) ? array_values( $c ) : array(); }

	public static function wl_sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $col = (string) ( $in['color'] ?? '' );
		return array( 'brand' => mb_substr( sanitize_text_field( (string) ( $in['brand'] ?? '' ) ), 0, 80 ), 'logo' => esc_url_raw( trim( (string) ( $in['logo'] ?? '' ) ) ), 'color' => preg_match( '/^#[0-9a-fA-F]{6}$/', $col ) ? $col : '#2b4fe0',
			'footer' => mb_substr( sanitize_textarea_field( (string) ( $in['footer'] ?? '' ) ), 0, 400 ), 'from_name' => mb_substr( sanitize_text_field( (string) ( $in['from_name'] ?? '' ) ), 0, 80 ),
			'from_email' => sanitize_email( (string) ( $in['from_email'] ?? '' ) ), 'reply_to' => sanitize_email( (string) ( $in['reply_to'] ?? '' ) ), 'hide_credit' => empty( $in['hide_credit'] ) ? 0 : 1 );
	}

	public static function init() {
		add_action( self::CRON, array( __CLASS__, 'cron' ) );
		add_action( 'init', function () { if ( self::clients() && Sidcraft_RankBoost_Google::account() ) { if ( ! wp_next_scheduled( self::CRON ) ) { wp_schedule_event( time() + 3 * HOUR_IN_SECONDS, 'daily', self::CRON ); } } else { wp_clear_scheduled_hook( self::CRON ); } } );
		if ( ! is_admin() ) { return; }
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['clients'] = __( 'Clients & reports', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_clients', array( __CLASS__, 'render' ) );
		add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_wl_group', self::WL, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'wl_sanitize' ), 'default' => self::wl_defaults() ) ); } );
		add_action( 'admin_post_' . self::ACTION, array( __CLASS__, 'handle' ) );
	}

	/* ---------- data ---------- */

	private static function q( $site, $start, $end, array $dims, $rows ) {
		$b = array( 'startDate' => $start, 'endDate' => $end, 'rowLimit' => $rows ); if ( $dims ) { $b['dimensions'] = $dims; }
		return Sidcraft_RankBoost_Google::api( 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode( $site ) . '/searchAnalytics/query', $b );
	}

	/** Totals for the last 28 days and the 28 before, and the top phrases and pages. Returns array or WP_Error. */
	public static function data( $site ) {
		$end = time() - 3 * DAY_IN_SECONDS; $f = function ( $t ) { return gmdate( 'Y-m-d', $t ); }; $cs = $end - 27 * DAY_IN_SECONDS; $pe = $cs - DAY_IN_SECONDS; $ps = $pe - 27 * DAY_IN_SECONDS;
		$tot = function ( $j ) { $r = $j['rows'][0] ?? array(); return array( 'clicks' => (int) round( (float) ( $r['clicks'] ?? 0 ) ), 'impr' => (int) round( (float) ( $r['impressions'] ?? 0 ) ), 'pos' => round( (float) ( $r['position'] ?? 0 ), 1 ) ); };
		$a = self::q( $site, $f( $cs ), $f( $end ), array(), 1 ); if ( is_wp_error( $a ) ) { return $a; }
		$b = self::q( $site, $f( $ps ), $f( $pe ), array(), 1 ); if ( is_wp_error( $b ) ) { return $b; }
		$qs = self::q( $site, $f( $cs ), $f( $end ), array( 'query' ), 5 ); if ( is_wp_error( $qs ) ) { return $qs; }
		$pg = self::q( $site, $f( $cs ), $f( $end ), array( 'page' ), 5 ); if ( is_wp_error( $pg ) ) { return $pg; }
		$top = function ( $j ) { $o = array(); foreach ( (array) ( $j['rows'] ?? array() ) as $r ) { $o[] = array( (string) ( $r['keys'][0] ?? '' ), (int) round( (float) ( $r['clicks'] ?? 0 ) ), (int) round( (float) ( $r['impressions'] ?? 0 ) ) ); } return $o; };
		return array( 'from' => $f( $cs ), 'to' => $f( $end ), 'now' => $tot( $a ), 'before' => $tot( $b ), 'queries' => $top( $qs ), 'pages' => $top( $pg ) );
	}

	/* ---------- the e-mail ---------- */

	public static function html( array $d, array $client, array $wl ) {
		$e = 'esc_html'; $col = esc_attr( $wl['color'] ); $brand = '' !== $wl['brand'] ? $wl['brand'] : Sidcraft_RankBoost_Meta::site_name();
		$chg = function ( $a, $b ) { if ( ! $b ) { return ''; } $p = round( ( $a - $b ) / $b * 100 ); return ' <span style="color:' . ( $p >= 0 ? '#0a7f3f' : '#b32d2e' ) . ';font-size:13px">' . ( $p >= 0 ? '+' : '' ) . (int) $p . '%</span>'; };
		$tile = function ( $label, $v, $extra = '' ) use ( $e ) { return '<td style="padding:14px;border:1px solid #e3e5e8;border-radius:8px;text-align:center"><div style="font-size:12px;color:#57606a">' . $e( $label ) . '</div><div style="font-size:24px;font-weight:700;color:#1d2327">' . $e( $v ) . $extra . '</div></td>'; };
		$list = function ( $title, $rows, $label ) use ( $e ) { if ( ! $rows ) { return ''; } $h = '<h3 style="font-size:15px;margin:22px 0 6px;color:#1d2327">' . $e( $title ) . '</h3><table width="100%" cellpadding="6" style="border-collapse:collapse;font-size:14px"><tr style="color:#57606a;text-align:left"><th>' . $e( $label ) . '</th><th>' . $e( __( 'Clicks', 'sidcraft-search-boost-suite' ) ) . '</th><th>' . $e( __( 'Impressions', 'sidcraft-search-boost-suite' ) ) . '</th></tr>'; foreach ( $rows as $r ) { $h .= '<tr style="border-top:1px solid #eceef0"><td>' . $e( mb_substr( preg_replace( '#^https?://[^/]+#', '', $r[0] ) ?: $r[0], 0, 70 ) ) . '</td><td>' . (int) $r[1] . '</td><td>' . (int) $r[2] . '</td></tr>'; } return $h . '</table>'; };
		$h = '<div style="font-family:Arial,Helvetica,sans-serif;max-width:640px;margin:0 auto;color:#1d2327"><div style="background:' . $col . ';padding:20px 24px;border-radius:10px 10px 0 0;color:#fff">';
		if ( '' !== $wl['logo'] ) { $h .= '<img src="' . esc_url( $wl['logo'] ) . '" alt="" style="max-height:40px;max-width:200px;vertical-align:middle;margin-right:12px">'; }
		$h .= '<span style="font-size:20px;font-weight:700;vertical-align:middle">' . $e( $brand ) . '</span></div><div style="border:1px solid #e3e5e8;border-top:0;padding:24px;border-radius:0 0 10px 10px">';
		/* translators: %s: client name */
		$h .= '<h2 style="margin:0 0 4px;font-size:20px">' . $e( sprintf( __( 'Search report for %s', 'sidcraft-search-boost-suite' ), $client['name'] ) ) . '</h2>';
		/* translators: 1: start date, 2: end date */
		$h .= '<p style="margin:0 0 18px;color:#57606a;font-size:14px">' . $e( sprintf( __( 'Last 28 days (%1$s to %2$s) compared with the 28 days before.', 'sidcraft-search-boost-suite' ), $d['from'], $d['to'] ) ) . '</p>';
		$h .= '<table width="100%" cellspacing="8"><tr>' . $tile( __( 'Clicks', 'sidcraft-search-boost-suite' ), number_format_i18n( $d['now']['clicks'] ), $chg( $d['now']['clicks'], $d['before']['clicks'] ) ) . $tile( __( 'Impressions', 'sidcraft-search-boost-suite' ), number_format_i18n( $d['now']['impr'] ), $chg( $d['now']['impr'], $d['before']['impr'] ) ) . $tile( __( 'Average position', 'sidcraft-search-boost-suite' ), (string) $d['now']['pos'] ) . '</tr></table>';
		$h .= $list( __( 'What people searched for', 'sidcraft-search-boost-suite' ), $d['queries'], __( 'Search', 'sidcraft-search-boost-suite' ) ) . $list( __( 'Most visited pages from search', 'sidcraft-search-boost-suite' ), $d['pages'], __( 'Page', 'sidcraft-search-boost-suite' ) );
		if ( '' !== trim( $wl['footer'] ) ) { $h .= '<p style="margin:24px 0 0;color:#57606a;font-size:13px;border-top:1px solid #eceef0;padding-top:14px">' . nl2br( $e( $wl['footer'] ) ) . '</p>'; }
		if ( empty( $wl['hide_credit'] ) ) { $h .= '<p style="margin:14px 0 0;color:#9aa1a9;font-size:12px">' . $e( __( 'Report made with Sidcraft Search Boost Suite.', 'sidcraft-search-boost-suite' ) ) . '</p>'; }
		return $h . '</div></div>';
	}

	public static function send( array $client ) {
		$d = self::data( $client['site'] ); if ( is_wp_error( $d ) ) { return $d; }
		$wl = self::wl(); $brand = '' !== $wl['brand'] ? $wl['brand'] : Sidcraft_RankBoost_Meta::site_name(); $headers = array( 'Content-Type: text/html; charset=UTF-8' );
		$fn = '' !== $wl['from_name'] ? $wl['from_name'] : $brand;
		if ( '' !== $wl['from_email'] ) { $headers[] = 'From: ' . wp_specialchars_decode( $fn, ENT_QUOTES ) . ' <' . $wl['from_email'] . '>'; } else { $name_cb = function () use ( $fn ) { return $fn; }; add_filter( 'wp_mail_from_name', $name_cb ); }
		if ( '' !== $wl['reply_to'] ) { $headers[] = 'Reply-To: ' . $wl['reply_to']; }
		/* translators: 1: brand, 2: client name */
		$ok = wp_mail( $client['email'], sprintf( __( '[%1$s] Search report for %2$s', 'sidcraft-search-boost-suite' ), $brand, $client['name'] ), self::html( $d, $client, $wl ), $headers );
		if ( isset( $name_cb ) ) { remove_filter( 'wp_mail_from_name', $name_cb ); }
		return $ok ? true : new WP_Error( 'sbs_cl', __( 'The e-mail could not be sent. Check your site’s e-mail settings.', 'sidcraft-search-boost-suite' ) );
	}

	/** Which clients are due: weekly = 7 days since the last report, monthly = 28. */
	public static function due( array $c, $now = null ) { $now = $now ?: time(); $gap = array( 'weekly' => 7, 'monthly' => 28 ); return isset( $gap[ $c['freq'] ?? '' ] ) && ( $now - (int) ( $c['last'] ?? 0 ) ) >= $gap[ $c['freq'] ] * DAY_IN_SECONDS - HOUR_IN_SECONDS; }

	public static function cron() {
		$all = self::clients(); $t = time();
		foreach ( $all as $i => $c ) { if ( time() - $t > 40 ) { break; } if ( self::due( $c ) && ! is_wp_error( self::send( $c ) ) ) { $all[ $i ]['last'] = time(); } }
		update_option( self::CL, $all, false );
	}

	/* ---------- screen ---------- */

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::ACTION ); $do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; $all = self::clients(); $m = ''; $uid = get_current_user_id();
		$id = isset( $_POST['id'] ) ? preg_replace( '/[^a-z0-9]/', '', strtolower( sanitize_text_field( wp_unslash( $_POST['id'] ) ) ) ) : '';
		if ( 'add' === $do ) {
			$name = isset( $_POST['name'] ) ? mb_substr( sanitize_text_field( wp_unslash( $_POST['name'] ) ), 0, 80 ) : ''; $email = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';
			$site = isset( $_POST['site'] ) ? trim( sanitize_text_field( wp_unslash( $_POST['site'] ) ) ) : ''; $freq = isset( $_POST['freq'] ) ? sanitize_key( wp_unslash( $_POST['freq'] ) ) : 'monthly';
			if ( '' === $name || ! is_email( $email ) || ! preg_match( '#^(sc-domain:[A-Za-z0-9.-]+|https?://\S+/)$#', $site ) ) { $m = __( 'Give a name, a valid e-mail and the Search Console property exactly as shown there (sc-domain:example.com, or the full address with https:// and a closing slash).', 'sidcraft-search-boost-suite' ); }
			elseif ( count( $all ) >= self::MAX ) { $m = __( 'The list is full.', 'sidcraft-search-boost-suite' ); }
			else { $all[] = array( 'id' => substr( strtolower( wp_generate_password( 8, false ) ), 0, 8 ), 'name' => $name, 'email' => $email, 'site' => $site, 'freq' => in_array( $freq, array( 'weekly', 'monthly', 'off' ), true ) ? $freq : 'monthly', 'last' => 0 ); update_option( self::CL, $all, false ); $m = __( 'Client added.', 'sidcraft-search-boost-suite' ); }
		} elseif ( 'delete' === $do ) { $all = array_values( array_filter( $all, function ( $c ) use ( $id ) { return $c['id'] !== $id; } ) ); update_option( self::CL, $all, false ); $m = __( 'Client removed.', 'sidcraft-search-boost-suite' ); }
		elseif ( 'send' === $do || 'preview' === $do ) {
			foreach ( $all as $i => $c ) { if ( $c['id'] !== $id ) { continue; }
				if ( 'send' === $do ) { $r = self::send( $c ); if ( is_wp_error( $r ) ) { $m = $r->get_error_message(); } else { $all[ $i ]['last'] = time(); update_option( self::CL, $all, false ); /* translators: %s: e-mail */ $m = sprintf( __( 'Report sent to %s.', 'sidcraft-search-boost-suite' ), $c['email'] ); } }
				else { $d = self::data( $c['site'] ); if ( is_wp_error( $d ) ) { $m = $d->get_error_message(); } else { set_transient( 'sidcraft_rankboost_cl_prev_' . $uid, self::html( $d, $c, self::wl() ), 600 ); } }
			}
		}
		set_transient( 'sidcraft_rankboost_cl_msg_' . $uid, $m, 120 );
		wp_safe_redirect( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=clients' ) ); exit;
	}

	private static function post_btn( $do, $id, $label, $class = 'button' ) { return '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline">' . wp_nonce_field( self::ACTION, '_wpnonce', true, false ) . '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="id" value="' . esc_attr( $id ) . '"><button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form> '; }

	public static function render() {
		$uid = get_current_user_id(); $k = 'sidcraft_rankboost_cl_msg_' . $uid; $m = get_transient( $k ); if ( $m ) { delete_transient( $k ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
		echo '<p style="max-width:860px">' . esc_html__( 'Send each client a branded report of how their site did in Google search. The report uses your own name and logo. It reads their data through the Google service account from the Insights tab, so add that account’s e-mail as a user of each client’s Search Console property first.', 'sidcraft-search-boost-suite' ) . '</p>';
		if ( ! Sidcraft_RankBoost_Google::account() ) { echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'Connect Google on the Insights tab first.', 'sidcraft-search-boost-suite' ) . '</p></div>'; }
		$w = self::wl(); $n = esc_attr( self::WL );
		echo '<h2>' . esc_html__( 'Your branding', 'sidcraft-search-boost-suite' ) . '</h2><form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_wl_group' ); echo '<table class="form-table" role="presentation"><tbody>';
		$row = function ( $label, $html ) { echo '<tr><th>' . esc_html( $label ) . '</th><td>' . $html . '</td></tr>'; }; // phpcs:ignore WordPress.Security.EscapeOutput -- built with escaping below.
		$row( __( 'Name on reports', 'sidcraft-search-boost-suite' ), '<input type="text" class="regular-text" name="' . esc_attr( $n ) . '[brand]" value="' . esc_attr( $w['brand'] ) . '" placeholder="' . esc_attr( Sidcraft_RankBoost_Meta::site_name() ) . '">' );
		$row( __( 'Logo address', 'sidcraft-search-boost-suite' ), '<input type="url" class="regular-text" name="' . esc_attr( $n ) . '[logo]" value="' . esc_attr( $w['logo'] ) . '">' );
		$row( __( 'Header colour', 'sidcraft-search-boost-suite' ), '<input type="color" name="' . esc_attr( $n ) . '[color]" value="' . esc_attr( $w['color'] ) . '">' );
		$row( __( 'Text at the end', 'sidcraft-search-boost-suite' ), '<textarea name="' . esc_attr( $n ) . '[footer]" rows="3" class="large-text" style="max-width:520px">' . esc_textarea( $w['footer'] ) . '</textarea>' );
		$row( __( 'Sender name and e-mail', 'sidcraft-search-boost-suite' ), '<input type="text" name="' . esc_attr( $n ) . '[from_name]" value="' . esc_attr( $w['from_name'] ) . '" placeholder="' . esc_attr__( 'Name', 'sidcraft-search-boost-suite' ) . '"> <input type="email" name="' . esc_attr( $n ) . '[from_email]" value="' . esc_attr( $w['from_email'] ) . '" placeholder="reports@your-agency.com"><br><span class="description">' . esc_html__( 'Leave the e-mail empty to use your site’s usual sender address.', 'sidcraft-search-boost-suite' ) . '</span>' );
		$row( __( 'Replies go to', 'sidcraft-search-boost-suite' ), '<input type="email" name="' . esc_attr( $n ) . '[reply_to]" value="' . esc_attr( $w['reply_to'] ) . '">' );
		$row( __( 'Plugin credit', 'sidcraft-search-boost-suite' ), '<label><input type="checkbox" name="' . esc_attr( $n ) . '[hide_credit]" value="1" ' . checked( ! empty( $w['hide_credit'] ), true, false ) . '> ' . esc_html__( 'Do not mention Sidcraft Search Boost Suite in the report', 'sidcraft-search-boost-suite' ) . '</label>' );
		echo '</tbody></table>'; submit_button( __( 'Save branding', 'sidcraft-search-boost-suite' ) ); echo '</form>';
		echo '<h2>' . esc_html__( 'Clients', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( self::ACTION ); echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '"><input type="hidden" name="do" value="add"><p><input type="text" name="name" placeholder="' . esc_attr__( 'Client name', 'sidcraft-search-boost-suite' ) . '"> <input type="email" name="email" placeholder="' . esc_attr__( 'Client e-mail', 'sidcraft-search-boost-suite' ) . '"> <input type="text" name="site" class="regular-text" placeholder="sc-domain:client.com"> <select name="freq"><option value="monthly">' . esc_html__( 'Every month', 'sidcraft-search-boost-suite' ) . '</option><option value="weekly">' . esc_html__( 'Every week', 'sidcraft-search-boost-suite' ) . '</option><option value="off">' . esc_html__( 'Only when I send it', 'sidcraft-search-boost-suite' ) . '</option></select> <button class="button button-primary">' . esc_html__( 'Add client', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		$cl = self::clients();
		if ( $cl ) {
			echo '<table class="widefat striped" style="max-width:1000px"><thead><tr><th>' . esc_html__( 'Client', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Search Console property', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Reports', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Last sent', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $cl as $c ) { echo '<tr><td>' . esc_html( $c['name'] ) . '<br><span class="description">' . esc_html( $c['email'] ) . '</span></td><td><code>' . esc_html( $c['site'] ) . '</code></td><td>' . esc_html( array( 'weekly' => __( 'Weekly', 'sidcraft-search-boost-suite' ), 'monthly' => __( 'Monthly', 'sidcraft-search-boost-suite' ), 'off' => __( 'Manual', 'sidcraft-search-boost-suite' ) )[ $c['freq'] ] ?? '' ) . '</td><td>' . esc_html( $c['last'] ? human_time_diff( (int) $c['last'] ) . ' ' . __( 'ago', 'sidcraft-search-boost-suite' ) : '–' ) . '</td><td>' . self::post_btn( 'preview', $c['id'], __( 'Preview', 'sidcraft-search-boost-suite' ) ) . self::post_btn( 'send', $c['id'], __( 'Send now', 'sidcraft-search-boost-suite' ), 'button button-primary' ) . self::post_btn( 'delete', $c['id'], __( 'Remove', 'sidcraft-search-boost-suite' ), 'button-link' ) . '</td></tr>'; } // phpcs:ignore WordPress.Security.EscapeOutput -- post_btn() escapes.
			echo '</tbody></table>';
		}
		$p = get_transient( 'sidcraft_rankboost_cl_prev_' . $uid );
		if ( $p ) { echo '<h2>' . esc_html__( 'Preview', 'sidcraft-search-boost-suite' ) . '</h2><iframe sandbox="" style="width:100%;max-width:700px;height:640px;border:1px solid #c3c4c7;background:#fff" srcdoc="' . esc_attr( $p ) . '" title="' . esc_attr__( 'Report preview', 'sidcraft-search-boost-suite' ) . '"></iframe>'; }
	}
}
