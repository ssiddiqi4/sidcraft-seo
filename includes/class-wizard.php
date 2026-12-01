<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** A five-step setup wizard: what the site is, contact details, profiles and verification, search and AI-crawler choices, then a first audit. */
class Sidcraft_RankBoost_Wizard {
	const OPTION = 'sidcraft_rankboost_wizard';
	const NONCE  = 'sidcraft_rankboost_wizard';
	const STEPS  = 5;

	public static function state() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), array( 'type' => '', 'done' => 0, 'dismissed' => 0 ) ); }
	public static function types() { return array( 'blog' => __( 'A blog or news site', 'sidcraft-search-boost-suite' ), 'business' => __( 'A local business or service', 'sidcraft-search-boost-suite' ), 'shop' => __( 'An online shop', 'sidcraft-search-boost-suite' ), 'personal' => __( 'A personal or portfolio site', 'sidcraft-search-boost-suite' ), 'charity' => __( 'A charity or non-profit', 'sidcraft-search-boost-suite' ), 'health' => __( 'Health: doctor, dental, pharmacy or clinic', 'sidcraft-search-boost-suite' ), 'showbiz' => __( 'Showbiz: film festival, cinema or theater', 'sidcraft-search-boost-suite' ), 'religion' => __( 'Religion: church, mosque, temple or other place of worship', 'sidcraft-search-boost-suite' ), 'realestate' => __( 'Real estate', 'sidcraft-search-boost-suite' ), 'other' => __( 'Something else', 'sidcraft-search-boost-suite' ) ); }


	/** The structured-data kind a site type starts with. */
	public static function default_kind( $type ) {
		$m = array( 'business' => 'LocalBusiness', 'personal' => 'Person', 'blog' => 'Organization', 'shop' => 'Organization', 'other' => 'Organization', 'charity' => 'NGO', 'health' => 'Physician', 'showbiz' => 'MovieTheater', 'religion' => 'PlaceOfWorship', 'realestate' => 'RealEstateAgent' );
		return $m[ $type ] ?? 'Organization';
	}

	/** More exact kinds offered on the contact step for the types that cover several kinds of place. */
	public static function refine( $type ) {
		$k = Sidcraft_RankBoost_SchemaBuilder::business_kinds();
		$groups = array(
			'health'   => array( 'Physician', 'Dentist', 'Pharmacy', 'MedicalClinic' ),
			'showbiz'  => array( 'MovieTheater', 'PerformingArtsTheater', 'EntertainmentBusiness' ),
			'religion' => array( 'PlaceOfWorship', 'Church', 'Mosque', 'Synagogue', 'HinduTemple', 'BuddhistTemple' ),
		);
		$o = array(); foreach ( $groups[ $type ] ?? array() as $x ) { if ( isset( $k[ $x ] ) ) { $o[ $x ] = $k[ $x ]; } }
		return $o;
	}

	public static function init() {
		add_action( 'admin_post_sidcraft_rankboost_wizard', array( __CLASS__, 'save' ) );
		add_action( 'admin_notices', array( __CLASS__, 'notice' ) );
	}

	public static function notice() {
		$st = self::state(); if ( $st['done'] || $st['dismissed'] || ! current_user_can( 'manage_options' ) ) { return; }
		$page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; $tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( 'sidcraft-search-boost-suite' !== $page || 'overview' !== $tab ) { return; }
		echo '<div class="notice notice-info"><p><strong>' . esc_html__( 'New here?', 'sidcraft-search-boost-suite' ) . '</strong> ' . esc_html__( 'The setup wizard asks a few questions and sets everything up for your kind of site. It takes about two minutes.', 'sidcraft-search-boost-suite' ) . ' <a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=setup&step=1' ) ) . '">' . esc_html__( 'Start the wizard', 'sidcraft-search-boost-suite' ) . '</a> <a href="' . esc_url( wp_nonce_url( admin_url( 'admin-post.php?action=sidcraft_rankboost_wizard&skip=1' ), self::NONCE ) ) . '">' . esc_html__( 'Not now', 'sidcraft-search-boost-suite' ) . '</a></p></div>';
	}

	private static function next_step( $step, $type ) { $n = $step + 1; if ( 2 === $n && 'blog' === $type ) { $n = 3; } if ( 2 === $n && 'other' === $type ) { $n = 3; } return $n; }

	/** Apply one step's answers to the plugin's real settings (through each setting's own cleaning). */
	public static function apply( $step, array $in ) {
		$st = self::state();
		if ( 1 === $step ) {
			$type = isset( self::types()[ $in['type'] ?? '' ] ) ? $in['type'] : 'other'; $st['type'] = $type;
			$site = Sidcraft_RankBoost_SchemaBuilder::site(); $site['name'] = sanitize_text_field( (string) ( $in['name'] ?? '' ) ) ?: $site['name'];
			$site['kind'] = self::default_kind( $type );
			if ( 'shop' === $type ) { $site['auto_product'] = 1; }
			update_option( Sidcraft_RankBoost_SchemaBuilder::SITE, Sidcraft_RankBoost_SchemaBuilder::sanitize_site( $site ) );
			$s = Sidcraft_RankBoost_Settings::all(); if ( 'blog' === $type ) { $s['related_links'] = 1; $s['auto_excerpt'] = 1; } update_option( Sidcraft_RankBoost_Settings::OPTION, Sidcraft_RankBoost_Settings::sanitize( $s ) );
		} elseif ( 2 === $step ) {
			$site = Sidcraft_RankBoost_SchemaBuilder::site();
			if ( isset( $in['kind'] ) && isset( self::refine( $st['type'] )[ $in['kind'] ] ) ) { $site['kind'] = $in['kind']; }
			foreach ( array( 'phone', 'email', 'street', 'city', 'region', 'postal', 'country', 'hours', 'price_range' ) as $k ) { if ( isset( $in[ $k ] ) ) { $site[ $k ] = (string) $in[ $k ]; } }
			update_option( Sidcraft_RankBoost_SchemaBuilder::SITE, Sidcraft_RankBoost_SchemaBuilder::sanitize_site( $site ) );
		} elseif ( 3 === $step ) {
			$site = Sidcraft_RankBoost_SchemaBuilder::site(); if ( isset( $in['same_as'] ) ) { $site['same_as'] = (string) $in['same_as']; } update_option( Sidcraft_RankBoost_SchemaBuilder::SITE, Sidcraft_RankBoost_SchemaBuilder::sanitize_site( $site ) );
			$x = Sidcraft_RankBoost_Extras::all(); foreach ( array( 'v_google', 'v_bing' ) as $k ) { if ( isset( $in[ $k ] ) && '' !== trim( (string) $in[ $k ] ) ) { $x[ $k ] = (string) $in[ $k ]; } } update_option( Sidcraft_RankBoost_Extras::OPTION, Sidcraft_RankBoost_Extras::sanitize( $x ) );
		} elseif ( 4 === $step ) {
			$s = Sidcraft_RankBoost_Settings::all(); foreach ( array( 'sitemap_own', 'indexnow', 'auto_alt', 'auto_redirects', 'schema', 'social_cards' ) as $k ) { $s[ $k ] = empty( $in[ $k ] ) ? 0 : 1; } update_option( Sidcraft_RankBoost_Settings::OPTION, Sidcraft_RankBoost_Settings::sanitize( $s ) );
			$pol = $in['ai_policy'] ?? 'default';
			if ( in_array( $pol, array( 'search_only', 'allow_all', 'block_all' ), true ) ) {
				$f = Sidcraft_RankBoost_Files::all(); $f['ai'] = array();
				foreach ( Sidcraft_RankBoost_Files::ai_bots() as $k => $b ) { $f['ai'][ $k ] = 'allow_all' === $pol ? 'allow' : ( 'block_all' === $pol ? 'block' : ( 'training' === $b[2] ? 'block' : 'allow' ) ); }
				update_option( Sidcraft_RankBoost_Files::OPTION, Sidcraft_RankBoost_Files::sanitize( $f ) );
			}
			$st['done'] = 1;
		}
		update_option( self::OPTION, $st, false ); return $st;
	}

	public static function save() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE ); $base = admin_url( 'admin.php?page=sidcraft-search-boost-suite' );
		if ( ! empty( $_REQUEST['skip'] ) ) { $st = self::state(); $st['dismissed'] = 1; update_option( self::OPTION, $st, false ); wp_safe_redirect( $base ); exit; }
		$step = isset( $_POST['step'] ) ? max( 1, min( self::STEPS, (int) $_POST['step'] ) ) : 1;
		$in = isset( $_POST['w'] ) && is_array( $_POST['w'] ) ? wp_unslash( $_POST['w'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every value goes through the setting's own sanitiser in apply().
		$st = self::apply( $step, $in ); $next = self::next_step( $step, $st['type'] );
		wp_safe_redirect( $base . '&tab=setup&step=' . min( $next, self::STEPS ) ); exit;
	}

	public static function render_tab() {
		$step = isset( $_GET['step'] ) ? max( 1, min( self::STEPS, (int) $_GET['step'] ) ) : 1; $st = self::state(); $site = Sidcraft_RankBoost_SchemaBuilder::site(); $x = Sidcraft_RankBoost_Extras::all(); $s = Sidcraft_RankBoost_Settings::all(); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		echo '<div style="max-width:760px"><p><strong>' . esc_html( sprintf( /* translators: 1: step 2: total */ __( 'Step %1$d of %2$d', 'sidcraft-search-boost-suite' ), $step, self::STEPS ) ) . '</strong></p><progress max="' . (int) self::STEPS . '" value="' . (int) $step . '" style="width:100%"></progress>';
		if ( self::STEPS === $step ) {
			echo '<h2>' . esc_html__( 'All set', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'Your choices are saved. Next, check every page once so you can see what to improve first.', 'sidcraft-search-boost-suite' ) . '</p><p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite' ) ) . '">' . esc_html__( 'Open the overview and run the audit', 'sidcraft-search-boost-suite' ) . '</a> <a class="button" href="' . esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=settings' ) ) . '">' . esc_html__( 'More settings', 'sidcraft-search-boost-suite' ) . '</a></p></div>'; return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_rankboost_wizard"><input type="hidden" name="step" value="' . (int) $step . '">'; wp_nonce_field( self::NONCE );
		$f = function ( $k, $v, $type = 'text', $ph = '' ) { return '<input type="' . esc_attr( $type ) . '" class="regular-text" name="w[' . esc_attr( $k ) . ']" value="' . esc_attr( (string) $v ) . '" placeholder="' . esc_attr( $ph ) . '">'; };
		$row = function ( $l, $h ) { echo '<tr><th style="width:200px">' . esc_html( $l ) . '</th><td>' . $h . '</td></tr>'; }; // phpcs:ignore WordPress.Security.EscapeOutput -- built from escaped parts.
		if ( 1 === $step ) {
			echo '<h2>' . esc_html__( 'What kind of site is this?', 'sidcraft-search-boost-suite' ) . '</h2><p>';
			foreach ( self::types() as $k => $l ) { echo '<label style="display:block;margin:6px 0"><input type="radio" name="w[type]" value="' . esc_attr( $k ) . '" ' . checked( $st['type'] ?: 'blog', $k, false ) . '> ' . esc_html( $l ) . '</label>'; }
			echo '</p><table class="form-table" role="presentation">'; $row( __( 'Name of the business, person or site', 'sidcraft-search-boost-suite' ), $f( 'name', $site['name'] ?: Sidcraft_RankBoost_Meta::site_name() ) ); echo '</table>';
		} elseif ( 2 === $step ) {
			echo '<h2>' . esc_html__( 'How can people reach you?', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'This becomes your business information for search engines and the [sidcraft_contact] shortcode. Leave out anything you do not want public.', 'sidcraft-search-boost-suite' ) . '</p><table class="form-table" role="presentation">';
			$ref = self::refine( $st['type'] );
			if ( $ref ) { $sel = '<select name="w[kind]">'; foreach ( $ref as $k => $l ) { $sel .= '<option value="' . esc_attr( $k ) . '" ' . selected( $site['kind'], $k, false ) . '>' . esc_html( $l ) . '</option>'; } $row( __( 'What exactly?', 'sidcraft-search-boost-suite' ), $sel . '</select>' ); }
			foreach ( array( 'phone' => __( 'Phone', 'sidcraft-search-boost-suite' ), 'email' => __( 'Email', 'sidcraft-search-boost-suite' ), 'street' => __( 'Street address', 'sidcraft-search-boost-suite' ), 'city' => __( 'City', 'sidcraft-search-boost-suite' ), 'region' => __( 'State / region', 'sidcraft-search-boost-suite' ), 'postal' => __( 'Postal code', 'sidcraft-search-boost-suite' ), 'country' => __( 'Country code (US, GB…)', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { $row( $l, $f( $k, $site[ $k ] ) ); }
			$row( __( 'Opening hours', 'sidcraft-search-boost-suite' ), '<textarea name="w[hours]" rows="3" class="large-text" placeholder="Mo-Fr 09:00-17:00">' . esc_textarea( $site['hours'] ) . '</textarea>' ); echo '</table>';
		} elseif ( 3 === $step ) {
			echo '<h2>' . esc_html__( 'Profiles and verification', 'sidcraft-search-boost-suite' ) . '</h2><table class="form-table" role="presentation">';
			$row( __( 'Your profiles (one address per line)', 'sidcraft-search-boost-suite' ), '<textarea name="w[same_as]" rows="4" class="large-text" placeholder="https://www.facebook.com/…&#10;https://www.linkedin.com/…">' . esc_textarea( $site['same_as'] ) . '</textarea>' );
			$row( __( 'Google Search Console code', 'sidcraft-search-boost-suite' ), $f( 'v_google', $x['v_google'] ) ); $row( __( 'Bing Webmaster code', 'sidcraft-search-boost-suite' ), $f( 'v_bing', $x['v_bing'] ) ); echo '</table><p class="description">' . esc_html__( 'You can paste the whole tag; only the code is kept. Both are optional and can be added later.', 'sidcraft-search-boost-suite' ) . '</p>';
		} elseif ( 4 === $step ) {
			echo '<h2>' . esc_html__( 'Search engines and AI assistants', 'sidcraft-search-boost-suite' ) . '</h2><p>';
			foreach ( array( 'sitemap_own' => __( 'Create a sitemap for search engines', 'sidcraft-search-boost-suite' ), 'indexnow' => __( 'Tell Bing and other IndexNow search engines about new and changed pages (sends page addresses to api.indexnow.org)', 'sidcraft-search-boost-suite' ), 'schema' => __( 'Add structured data', 'sidcraft-search-boost-suite' ), 'social_cards' => __( 'Add social sharing cards', 'sidcraft-search-boost-suite' ), 'auto_alt' => __( 'Describe pictures automatically', 'sidcraft-search-boost-suite' ), 'auto_redirects' => __( 'Redirect old addresses when a page address changes', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<label style="display:block;margin:5px 0"><input type="checkbox" name="w[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $s[ $k ] ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }
			echo '</p><h3>' . esc_html__( 'AI crawlers', 'sidcraft-search-boost-suite' ) . '</h3>';
			foreach ( array( 'default' => __( 'Leave as it is', 'sidcraft-search-boost-suite' ), 'search_only' => __( 'Let AI assistants find and quote my pages, but block crawlers that collect text for training (recommended)', 'sidcraft-search-boost-suite' ), 'allow_all' => __( 'Allow every AI crawler', 'sidcraft-search-boost-suite' ), 'block_all' => __( 'Block every AI crawler (assistants will not cite the site)', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<label style="display:block;margin:5px 0"><input type="radio" name="w[ai_policy]" value="' . esc_attr( $k ) . '" ' . checked( 'search_only', $k, false ) . '> ' . esc_html( $l ) . '</label>'; }
		}
		echo '<p style="margin-top:18px">'; if ( $step > 1 ) { echo '<a class="button" href="' . esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=setup&step=' . ( $step - 1 ) ) ) . '">' . esc_html__( 'Back', 'sidcraft-search-boost-suite' ) . '</a> '; } echo '<button class="button button-primary">' . esc_html( 4 === $step ? __( 'Save and finish', 'sidcraft-search-boost-suite' ) : __( 'Save and continue', 'sidcraft-search-boost-suite' ) ) . '</button></p></form></div>';
	}
}
