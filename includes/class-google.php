<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Small encryption helper for the keys saved on this screen (a Google service-account file, API keys). Uses the salts in wp-config.php. */
class Sidcraft_RankBoost_Secret {
	private static function key() { return hash_hmac( 'sha256', 'sidcraft-rankboost-secret-v1', wp_salt( 'auth' ) . wp_salt( 'secure_auth' ), true ); }
	public static function enc( $plain ) {
		$plain = (string) $plain; if ( '' === $plain || 0 === strpos( $plain, 'sbs1:' ) ) { return $plain; }
		if ( function_exists( 'sodium_crypto_secretbox' ) ) { $n = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ); return 'sbs1:' . base64_encode( $n . sodium_crypto_secretbox( $plain, $n, self::key() ) ); }
		if ( function_exists( 'openssl_encrypt' ) ) { $iv = random_bytes( 12 ); $tag = ''; $ct = openssl_encrypt( $plain, 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, $iv, $tag ); if ( false !== $ct ) { return 'sbs2:' . base64_encode( $iv . $tag . $ct ); } }
		return $plain;
	}
	public static function dec( $v ) {
		$v = (string) $v; $raw = false;
		if ( 0 === strpos( $v, 'sbs1:' ) && function_exists( 'sodium_crypto_secretbox_open' ) ) { $raw = base64_decode( substr( $v, 5 ), true ); if ( false === $raw || strlen( $raw ) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ) { return ''; } $p = sodium_crypto_secretbox_open( substr( $raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), substr( $raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ), self::key() ); return false === $p ? '' : $p; }
		if ( 0 === strpos( $v, 'sbs2:' ) && function_exists( 'openssl_decrypt' ) ) { $raw = base64_decode( substr( $v, 5 ), true ); if ( false === $raw || strlen( $raw ) <= 28 ) { return ''; } $p = openssl_decrypt( substr( $raw, 28 ), 'aes-256-gcm', self::key(), OPENSSL_RAW_DATA, substr( $raw, 0, 12 ), substr( $raw, 12, 16 ) ); return false === $p ? '' : $p; }
		return ( 0 === strpos( $v, 'sbs1:' ) || 0 === strpos( $v, 'sbs2:' ) ) ? '' : $v;
	}
}

/** Settings and the Google connection (a service account: no sign-in screen, nothing leaves your server except the API calls). */
class Sidcraft_RankBoost_Google {
	const OPTION = 'sidcraft_rankboost_google';
	const SCOPE  = 'https://www.googleapis.com/auth/webmasters.readonly https://www.googleapis.com/auth/analytics.readonly';

	public static function defaults() { return array( 'sa' => '', 'gsc_site' => '', 'ga4' => '', 'crux_key' => '', 'bing_key' => '', 'digest_on' => 0, 'digest_email' => '', 'min_impr' => 50, 'cwv_on' => 0 ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }

	/** Keep encrypted values that are not re-typed; validate the service-account file. */
	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $old = self::all(); $o = array();
		$sa = trim( (string) ( $in['sa'] ?? '' ) );
		if ( ! empty( $in['sa_clear'] ) ) { $o['sa'] = ''; }
		elseif ( '' === $sa ) { $o['sa'] = $old['sa']; }
		else {
			$j = json_decode( $sa, true ); // already unslashed by the settings API: slashes in the private key must stay.
			if ( is_array( $j ) && ! empty( $j['client_email'] ) && ! empty( $j['private_key'] ) && false !== strpos( $j['private_key'], 'PRIVATE KEY' ) ) { $o['sa'] = Sidcraft_RankBoost_Secret::enc( wp_json_encode( array( 'client_email' => $j['client_email'], 'private_key' => $j['private_key'], 'token_uri' => 'https://oauth2.googleapis.com/token' ) ) ); }
			else { $o['sa'] = $old['sa']; add_settings_error( 'sidcraft_rankboost_google', 'sa', __( 'That is not a Google service-account key file (JSON with client_email and private_key). The previous one was kept.', 'sidcraft-search-boost-suite' ), 'error' ); }
		}
		$o['gsc_site'] = sanitize_text_field( (string) ( $in['gsc_site'] ?? '' ) );
		$o['ga4'] = preg_replace( '/\D/', '', (string) ( $in['ga4'] ?? '' ) );
		foreach ( array( 'crux_key', 'bing_key' ) as $k ) { $v = preg_replace( '/[^A-Za-z0-9_\-]/', '', (string) ( $in[ $k ] ?? '' ) ); $o[ $k ] = ! empty( $in[ $k . '_clear' ] ) ? '' : ( '' !== $v ? Sidcraft_RankBoost_Secret::enc( $v ) : $old[ $k ] ); }
		$o['digest_on'] = empty( $in['digest_on'] ) ? 0 : 1; $o['cwv_on'] = empty( $in['cwv_on'] ) ? 0 : 1;
		$o['digest_email'] = ( isset( $in['digest_email'] ) && is_email( $in['digest_email'] ) ) ? sanitize_email( $in['digest_email'] ) : '';
		$o['min_impr'] = max( 1, min( 100000, (int) ( $in['min_impr'] ?? 50 ) ) );
		return $o;
	}

	public static function secret( $k ) { $a = self::all(); return Sidcraft_RankBoost_Secret::dec( $a[ $k ] ?? '' ); }
	public static function account() { $j = json_decode( self::secret( 'sa' ), true ); return is_array( $j ) ? $j : null; }
	public static function connected() { return null !== self::account() && '' !== self::all()['gsc_site']; }

	private static function b64( $s ) { return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' ); }

	/** The signed request for a Google access token (RS256 JWT). Returned for testing as well as used by token(). */
	public static function assertion( array $acct, $now = null, $scope = null ) {
		$now = $now ?: time(); $scope = $scope ?: self::SCOPE;
		$h = self::b64( wp_json_encode( array( 'alg' => 'RS256', 'typ' => 'JWT' ) ) );
		$c = self::b64( wp_json_encode( array( 'iss' => $acct['client_email'], 'scope' => $scope, 'aud' => $acct['token_uri'] ?? 'https://oauth2.googleapis.com/token', 'iat' => $now, 'exp' => $now + 3600 ) ) );
		$sig = ''; if ( ! openssl_sign( $h . '.' . $c, $sig, $acct['private_key'], OPENSSL_ALGO_SHA256 ) ) { return ''; }
		return $h . '.' . $c . '.' . self::b64( $sig );
	}

	public static function token( $scope = null ) {
		$tk = 'sidcraft_rankboost_gtoken' . ( $scope && self::SCOPE !== $scope ? '_' . md5( $scope ) : '' );
		$t = get_transient( $tk ); if ( is_string( $t ) && '' !== $t ) { return $t; }
		$a = self::account(); if ( ! $a ) { return new WP_Error( 'sbs_g', __( 'No Google key saved.', 'sidcraft-search-boost-suite' ) ); }
		$as = self::assertion( $a, null, $scope ); if ( '' === $as ) { return new WP_Error( 'sbs_g', __( 'The private key in the file could not be used.', 'sidcraft-search-boost-suite' ) ); }
		$r = wp_remote_post( $a['token_uri'] ?? 'https://oauth2.googleapis.com/token', array( 'timeout' => 15, 'body' => array( 'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $as ) ) );
		if ( is_wp_error( $r ) ) { return $r; }
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( empty( $j['access_token'] ) ) { return new WP_Error( 'sbs_g', sprintf( /* translators: %s: Google's message */ __( 'Google refused the key: %s', 'sidcraft-search-boost-suite' ), (string) ( $j['error_description'] ?? $j['error'] ?? 'HTTP ' . wp_remote_retrieve_response_code( $r ) ) ) ); }
		set_transient( $tk, $j['access_token'], max( 60, (int) ( $j['expires_in'] ?? 3600 ) - 120 ) );
		return $j['access_token'];
	}

	/** POST JSON to a Google API with the access token. Returns the decoded array or WP_Error. */
	public static function api( $url, array $body, $scope = null ) {
		$t = self::token( $scope ); if ( is_wp_error( $t ) ) { return $t; }
		$r = wp_remote_post( $url, array( 'timeout' => 40, 'headers' => array( 'Authorization' => 'Bearer ' . $t, 'Content-Type' => 'application/json' ), 'body' => wp_json_encode( $body ) ) );
		if ( is_wp_error( $r ) ) { return $r; }
		$code = (int) wp_remote_retrieve_response_code( $r ); $j = json_decode( (string) wp_remote_retrieve_body( $r ), true );
		if ( $code >= 400 ) { return new WP_Error( 'sbs_g' . $code, (string) ( $j['error']['message'] ?? 'HTTP ' . $code ) ); }
		return is_array( $j ) ? $j : array();
	}

	/** GA4: sessions and engagement per page path for the last 28 days. Returns path => array( sessions, engagement ). */
	public static function ga4_pages() {
		$id = self::all()['ga4']; if ( '' === $id ) { return array(); }
		$j = self::api( 'https://analyticsdata.googleapis.com/v1beta/properties/' . rawurlencode( $id ) . ':runReport', array( 'dateRanges' => array( array( 'startDate' => '28daysAgo', 'endDate' => 'yesterday' ) ), 'dimensions' => array( array( 'name' => 'pagePath' ) ), 'metrics' => array( array( 'name' => 'sessions' ), array( 'name' => 'engagementRate' ) ), 'limit' => 2000 ) );
		if ( is_wp_error( $j ) ) { return $j; }
		$out = array(); foreach ( (array) ( $j['rows'] ?? array() ) as $r ) { $out[ (string) $r['dimensionValues'][0]['value'] ] = array( (int) $r['metricValues'][0]['value'], (float) $r['metricValues'][1]['value'] ); }
		return $out;
	}
}

/** Bing Webmaster Tools: the site's top search queries (needs the API key from Bing Webmaster Tools > Settings > API access). */
class Sidcraft_RankBoost_Bing {
	public static function queries() {
		$k = Sidcraft_RankBoost_Google::secret( 'bing_key' ); if ( '' === $k ) { return array(); }
		$r = wp_remote_get( 'https://ssl.bing.com/webmaster/api.svc/json/GetQueryStats?apikey=' . rawurlencode( $k ) . '&siteUrl=' . rawurlencode( home_url( '/' ) ), array( 'timeout' => 20 ) );
		if ( is_wp_error( $r ) ) { return $r; }
		$j = json_decode( (string) wp_remote_retrieve_body( $r ), true ); if ( ! is_array( $j ) || ! isset( $j['d'] ) ) { return new WP_Error( 'sbs_bing', __( 'Bing did not return query data. Check the API key and that the site is verified in Bing Webmaster Tools.', 'sidcraft-search-boost-suite' ) ); }
		$agg = array(); foreach ( (array) $j['d'] as $row ) { $q = (string) ( $row['Query'] ?? '' ); if ( '' === $q ) { continue; } $agg[ $q ] = array( 'query' => $q, 'clicks' => ( $agg[ $q ]['clicks'] ?? 0 ) + (int) ( $row['Clicks'] ?? 0 ), 'impressions' => ( $agg[ $q ]['impressions'] ?? 0 ) + (int) ( $row['Impressions'] ?? 0 ), 'position' => (float) ( $row['AvgImpressionPosition'] ?? 0 ) ); }
		uasort( $agg, function ( $a, $b ) { return $b['impressions'] <=> $a['impressions']; } );
		return array_slice( array_values( $agg ), 0, 25 );
	}
}
