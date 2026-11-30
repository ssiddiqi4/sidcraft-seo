<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Local SEO for more than one place: a Locations content type (address, phone, hours, position), a LocalBusiness structured-data
 * block for each, a KML file for map services (/locations.kml), and shortcodes to show contact details and a list of locations.
 * Off until you switch it on.
 */
class Sidcraft_RankBoost_Locations {
	const OPTION = 'sidcraft_rankboost_loc';
	const CPT    = 'sidcraft_location';
	const NONCE  = 'sidcraft_rankboost_loc';

	public static function fields() {
		return array( 'kind' => 'Type', 'phone' => 'Phone', 'email' => 'Email', 'street' => 'Street address', 'city' => 'City', 'region' => 'State / region', 'postal' => 'Postal code', 'country' => 'Country code (US, GB…)', 'lat' => 'Latitude', 'lon' => 'Longitude', 'price_range' => 'Price range ($, $$, $$$)', 'hours' => 'Opening hours (Mo-Fr 09:00-17:00, one per line)' );
	}
	public static function defaults() { return array( 'on' => 0 ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function sanitize( $in ) { return array( 'on' => empty( $in['on'] ) ? 0 : 1 ); }
	public static function enabled() { return (bool) self::all()['on']; }

	public static function init() {
		add_shortcode( 'sidcraft_contact', array( __CLASS__, 'contact' ) );
		add_shortcode( 'sidcraft_locations', array( __CLASS__, 'listing' ) );
		if ( ! self::enabled() ) { return; }
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'add_meta_boxes_' . self::CPT, array( __CLASS__, 'add_box' ) );
		add_action( 'save_post_' . self::CPT, array( __CLASS__, 'save' ), 10, 1 );
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'graph' ), 20, 2 );
		add_filter( 'query_vars', function ( $v ) { $v[] = 'sbs_kml'; return $v; } );
		add_action( 'template_redirect', array( __CLASS__, 'kml' ), 1 );
	}

	public static function register() {
		register_post_type( self::CPT, array( 'labels' => array( 'name' => __( 'Locations', 'sidcraft-search-boost-suite' ), 'singular_name' => __( 'Location', 'sidcraft-search-boost-suite' ), 'add_new_item' => __( 'Add location', 'sidcraft-search-boost-suite' ), 'edit_item' => __( 'Edit location', 'sidcraft-search-boost-suite' ) ), 'public' => true, 'has_archive' => false, 'menu_icon' => 'dashicons-location', 'show_in_rest' => true, 'supports' => array( 'title', 'editor', 'thumbnail', 'excerpt' ), 'rewrite' => array( 'slug' => 'locations' ) ) );
		add_rewrite_rule( '^locations\.kml$', 'index.php?sbs_kml=1', 'top' );
		if ( get_option( 'sidcraft_rankboost_loc_flushed' ) !== SIDCRAFT_RANKBOOST_VERSION ) { flush_rewrite_rules( false ); update_option( 'sidcraft_rankboost_loc_flushed', SIDCRAFT_RANKBOOST_VERSION, false ); }
	}

	public static function get( $post_id ) { $o = array(); foreach ( array_keys( self::fields() ) as $k ) { $o[ $k ] = trim( (string) get_post_meta( $post_id, '_sidcraft_rankboost_loc_' . $k, true ) ); } if ( '' === $o['kind'] ) { $o['kind'] = 'LocalBusiness'; } return $o; }

	public static function add_box() { add_meta_box( 'sidcraft_rankboost_loc', __( 'Location details', 'sidcraft-search-boost-suite' ), array( __CLASS__, 'box' ), self::CPT, 'normal', 'high' ); }
	public static function box( $post ) {
		wp_nonce_field( self::NONCE, self::NONCE . '_n' ); $v = self::get( $post->ID ); echo '<table class="form-table" role="presentation">';
		foreach ( self::fields() as $k => $label ) {
			echo '<tr><th><label for="sbs-loc-' . esc_attr( $k ) . '">' . esc_html( $label ) . '</label></th><td>';
			if ( 'kind' === $k ) { echo '<select id="sbs-loc-kind" name="sbs_loc[kind]">'; foreach ( Sidcraft_RankBoost_SchemaBuilder::business_kinds() as $kk => $l ) { if ( 'Organization' === $kk || 'Person' === $kk ) { continue; } echo '<option value="' . esc_attr( $kk ) . '" ' . selected( $v['kind'], $kk, false ) . '>' . esc_html( $l ) . '</option>'; } echo '</select>'; }
			elseif ( 'hours' === $k ) { echo '<textarea id="sbs-loc-hours" name="sbs_loc[hours]" rows="4" class="large-text">' . esc_textarea( $v[ $k ] ) . '</textarea>'; }
			else { echo '<input type="text" id="sbs-loc-' . esc_attr( $k ) . '" class="regular-text" name="sbs_loc[' . esc_attr( $k ) . ']" value="' . esc_attr( $v[ $k ] ) . '">'; }
			echo '</td></tr>';
		}
		echo '</table><p class="description">' . esc_html__( 'The title is the place name. Latitude and longitude put it on map services (the KML file) and in structured data.', 'sidcraft-search-boost-suite' ) . '</p>';
	}
	public static function save( $post_id ) {
		if ( wp_is_post_revision( $post_id ) || ! isset( $_POST[ self::NONCE . '_n' ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE . '_n' ] ) ), self::NONCE ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		$in = isset( $_POST['sbs_loc'] ) && is_array( $_POST['sbs_loc'] ) ? wp_unslash( $_POST['sbs_loc'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitised below.
		foreach ( self::fields() as $k => $l ) {
			$v = (string) ( $in[ $k ] ?? '' );
			if ( 'hours' === $k ) { $v = implode( "\n", array_map( 'sanitize_text_field', preg_split( '/\R/', $v ) ) ); } elseif ( 'email' === $k ) { $v = sanitize_email( $v ); } elseif ( in_array( $k, array( 'lat', 'lon' ), true ) ) { $v = is_numeric( $v ) ? (string) (float) $v : ''; } elseif ( 'country' === $k ) { $v = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', $v ), 0, 2 ) ); } elseif ( 'kind' === $k ) { $v = isset( Sidcraft_RankBoost_SchemaBuilder::business_kinds()[ $v ] ) ? $v : 'LocalBusiness'; } else { $v = sanitize_text_field( $v ); }
			if ( '' === $v ) { delete_post_meta( $post_id, '_sidcraft_rankboost_loc_' . $k ); } else { update_post_meta( $post_id, '_sidcraft_rankboost_loc_' . $k, $v ); }
		}
	}

	/** A LocalBusiness node for one location. */
	public static function node( $post, $url = '' ) {
		$f = self::get( $post->ID ); $url = $url ?: get_permalink( $post );
		$n = array( '@type' => $f['kind'], '@id' => $url . '#location', 'name' => get_the_title( $post ), 'url' => $url );
		foreach ( array( 'phone' => 'telephone', 'email' => 'email', 'price_range' => 'priceRange' ) as $k => $p ) { if ( '' !== $f[ $k ] ) { $n[ $p ] = $f[ $k ]; } }
		$ad = Sidcraft_RankBoost_SchemaBuilder::address( $f ); if ( $ad ) { $n['address'] = $ad; }
		if ( is_numeric( $f['lat'] ) && is_numeric( $f['lon'] ) ) { $n['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $f['lat'], 'longitude' => (float) $f['lon'] ); }
		$h = Sidcraft_RankBoost_SchemaBuilder::hours( $f['hours'] ); if ( $h ) { $n['openingHoursSpecification'] = $h; }
		$img = get_the_post_thumbnail_url( $post, 'large' ); if ( $img ) { $n['image'] = $img; }
		return $n;
	}
	public static function graph( $graph, $c ) {
		$p = $c['post'] ?? null; if ( ! $p instanceof WP_Post || self::CPT !== $p->post_type || ! is_singular( self::CPT ) ) { return $graph; }
		$graph[] = self::node( $p, $c['url'] ?? '' ); return $graph;
	}

	public static function all_posts() { return get_posts( array( 'post_type' => self::CPT, 'post_status' => 'publish', 'numberposts' => 500, 'orderby' => 'title', 'order' => 'ASC', 'no_found_rows' => true ) ); }

	/** /locations.kml */
	public static function kml() {
		if ( ! get_query_var( 'sbs_kml' ) ) { return; }
		$x = '<?xml version="1.0" encoding="UTF-8"?>' . "\n" . '<kml xmlns="http://www.opengis.net/kml/2.2"><Document><name>' . esc_html( Sidcraft_RankBoost_Meta::site_name() ) . '</name>';
		foreach ( self::all_posts() as $p ) {
			$f = self::get( $p->ID ); if ( ! is_numeric( $f['lat'] ) || ! is_numeric( $f['lon'] ) ) { continue; }
			$addr = implode( ', ', array_filter( array( $f['street'], $f['city'], $f['region'], $f['postal'], $f['country'] ) ) );
			$x .= '<Placemark><name>' . esc_html( get_the_title( $p ) ) . '</name><description>' . esc_html( trim( $addr . ( '' !== $f['phone'] ? ' · ' . $f['phone'] : '' ) ) ) . '</description><atom:link xmlns:atom="http://www.w3.org/2005/Atom" href="' . esc_url( get_permalink( $p ) ) . '"/><Point><coordinates>' . (float) $f['lon'] . ',' . (float) $f['lat'] . ',0</coordinates></Point></Placemark>';
		}
		$x .= '</Document></kml>';
		status_header( 200 ); header( 'Content-Type: application/vnd.google-earth.kml+xml; charset=utf-8' ); header( 'X-Robots-Tag: noindex' ); echo $x; exit; // phpcs:ignore WordPress.Security.EscapeOutput -- every value escaped above.
	}

	/** Address block as HTML. */
	private static function block( array $f, $name, $url, array $show ) {
		$out = '<div class="sidcraft-contact">';
		if ( $name ) { $out .= '<strong>' . ( $url ? '<a href="' . esc_url( $url ) . '">' . esc_html( $name ) . '</a>' : esc_html( $name ) ) . '</strong><br>'; }
		$addr = array_filter( array( $f['street'], trim( $f['city'] . ( '' !== $f['region'] ? ', ' . $f['region'] : '' ) . ' ' . $f['postal'] ), $f['country'] ) );
		if ( in_array( 'address', $show, true ) && $addr ) { $out .= '<span class="adr">' . esc_html( implode( ', ', $addr ) ) . '</span><br>'; }
		if ( in_array( 'phone', $show, true ) && '' !== $f['phone'] ) { $out .= '<a href="tel:' . esc_attr( preg_replace( '/[^0-9+]/', '', $f['phone'] ) ) . '">' . esc_html( $f['phone'] ) . '</a><br>'; }
		if ( in_array( 'email', $show, true ) && '' !== $f['email'] && is_email( $f['email'] ) ) { $out .= '<a href="mailto:' . esc_attr( antispambot( $f['email'] ) ) . '">' . esc_html( antispambot( $f['email'] ) ) . '</a><br>'; }
		if ( in_array( 'hours', $show, true ) && '' !== $f['hours'] ) { $out .= '<span class="hours">' . nl2br( esc_html( $f['hours'] ) ) . '</span><br>'; }
		if ( in_array( 'directions', $show, true ) && $addr ) { $out .= '<a href="' . esc_url( 'https://www.google.com/maps/search/?api=1&query=' . rawurlencode( ( is_numeric( $f['lat'] ) && is_numeric( $f['lon'] ) ) ? $f['lat'] . ',' . $f['lon'] : implode( ', ', $addr ) ) ) . '" rel="noopener">' . esc_html__( 'Get directions', 'sidcraft-search-boost-suite' ) . '</a>'; }
		return $out . '</div>';
	}

	/** [sidcraft_contact show="address,phone,email,hours,directions"] : the business details from the Schema tab. */
	public static function contact( $atts ) {
		$a = shortcode_atts( array( 'show' => 'address,phone,email,hours,directions' ), $atts, 'sidcraft_contact' ); $s = Sidcraft_RankBoost_SchemaBuilder::site();
		$f = array(); foreach ( array( 'street', 'city', 'region', 'postal', 'country', 'phone', 'email', 'hours', 'lat', 'lon' ) as $k ) { $f[ $k ] = (string) $s[ $k ]; }
		return self::block( $f, '' !== $s['name'] ? $s['name'] : Sidcraft_RankBoost_Meta::site_name(), '', array_map( 'trim', explode( ',', (string) $a['show'] ) ) );
	}

	/** [sidcraft_locations show="address,phone,directions"] */
	public static function listing( $atts ) {
		if ( ! self::enabled() ) { return ''; }
		$a = shortcode_atts( array( 'show' => 'address,phone,hours,directions' ), $atts, 'sidcraft_locations' ); $show = array_map( 'trim', explode( ',', (string) $a['show'] ) ); $out = '<div class="sidcraft-locations">';
		foreach ( self::all_posts() as $p ) { $out .= '<div class="sidcraft-location">' . self::block( self::get( $p->ID ), get_the_title( $p ), get_permalink( $p ), $show ) . '</div>'; }
		return $out . '</div>';
	}

	/* ---------- screen ---------- */
	public static function render_tab() {
		$o = self::all();
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_loc_group' );
		echo '<p>' . esc_html__( 'For a business with more than one place. Each location gets its own page with structured data (LocalBusiness), and all of them are listed in a KML file for map services.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p><label><input type="checkbox" name="' . esc_attr( self::OPTION ) . '[on]" value="1" ' . checked( ! empty( $o['on'] ), true, false ) . '> ' . esc_html__( 'Turn on Locations', 'sidcraft-search-boost-suite' ) . '</label></p>'; submit_button(); echo '</form>';
		echo '<h3>' . esc_html__( 'Shortcodes (work with or without Locations)', 'sidcraft-search-boost-suite' ) . '</h3><ul class="ul-disc"><li><code>[sidcraft_contact]</code> ' . esc_html__( 'shows the business address, phone, email and hours from the Schema tab. Choose parts with show="address,phone,email,hours,directions".', 'sidcraft-search-boost-suite' ) . '</li><li><code>[sidcraft_locations]</code> ' . esc_html__( 'lists all your locations.', 'sidcraft-search-boost-suite' ) . '</li><li><code>[sidcraft_sitemap]</code> ' . esc_html__( 'a sitemap page for visitors. Options: types="page,post" dates="yes" taxonomies="category".', 'sidcraft-search-boost-suite' ) . '</li></ul>';
		if ( self::enabled() ) { printf( '<p><a class="button" href="%s">%s</a> <a href="%s" target="_blank" rel="noopener">%s</a></p>', esc_url( admin_url( 'edit.php?post_type=' . self::CPT ) ), esc_html__( 'Manage locations', 'sidcraft-search-boost-suite' ), esc_url( home_url( '/locations.kml' ) ), esc_html__( 'View the KML file', 'sidcraft-search-boost-suite' ) ); }
	}
}
