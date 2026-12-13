<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Structured data beyond the automatic basics: a site-wide business or person, per-page schema types (Article, Product, Event, Recipe,
 * HowTo, Video, LocalBusiness, Person, Review, FAQ), WooCommerce and Sidcraft Commerce products and events, embedded videos found automatically, author profiles,
 * and a custom JSON-LD box. Everything joins the same @graph the plugin already prints, and only complete data is printed.
 */
class Sidcraft_RankBoost_SchemaBuilder {
	const SITE = 'sidcraft_rankboost_biz';
	const META = '_sidcraft_rankboost_schema';
	const LD   = '_sidcraft_rankboost_jsonld';

	public static function init() {
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'extend' ), 20, 2 );
		add_action( 'init', array( __CLASS__, 'register_meta' ) );
		add_action( 'add_meta_boxes', array( __CLASS__, 'add_box' ) );
		add_action( 'save_post', array( __CLASS__, 'on_save' ), 8, 2 );
	}

	/* ---------- site-wide settings ---------- */

	public static function site_defaults() {
		return array( 'kind' => 'Organization', 'name' => '', 'logo' => '', 'image' => '', 'phone' => '', 'email' => '', 'street' => '', 'city' => '', 'region' => '', 'postal' => '', 'country' => '', 'lat' => '', 'lon' => '', 'price_range' => '', 'hours' => '', 'same_as' => '', 'job_title' => '', 'auto_video' => 1, 'auto_product' => 1 );
	}

	public static function site() { $o = get_option( self::SITE, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::site_defaults() ); }

	public static function business_kinds() {
		return array( 'Organization' => 'Organization', 'Person' => 'Person (personal site)', 'LocalBusiness' => 'Local business', 'Restaurant' => 'Restaurant', 'Store' => 'Store', 'ProfessionalService' => 'Professional service', 'LegalService' => 'Legal service', 'Dentist' => 'Dentist', 'Physician' => 'Doctor / clinic', 'RealEstateAgent' => 'Real estate agent', 'AutoRepair' => 'Auto repair', 'HealthAndBeautyBusiness' => 'Health and beauty', 'HomeAndConstructionBusiness' => 'Home and construction', 'FinancialService' => 'Financial service', 'TravelAgency' => 'Travel agency', 'Hotel' => 'Hotel', 'EducationalOrganization' => 'Educational organization', 'NGO' => 'Non-profit', 'Pharmacy' => 'Pharmacy', 'MedicalClinic' => 'Medical clinic', 'MovieTheater' => 'Cinema', 'PerformingArtsTheater' => 'Theater / performing arts', 'EntertainmentBusiness' => 'Entertainment, film festival or events', 'PlaceOfWorship' => 'Place of worship', 'Church' => 'Church', 'Mosque' => 'Mosque', 'Synagogue' => 'Synagogue', 'HinduTemple' => 'Hindu temple', 'BuddhistTemple' => 'Buddhist temple', 'NewsMediaOrganization' => 'News / media company', 'Corporation' => 'Corporation' );
	}

	public static function sanitize_site( $in ) {
		$in = is_array( $in ) ? $in : array(); $d = self::site_defaults(); $o = array();
		foreach ( $d as $k => $def ) {
			if ( 'kind' === $k ) { $o[ $k ] = isset( self::business_kinds()[ $in[ $k ] ?? '' ] ) ? $in[ $k ] : 'Organization'; }
			elseif ( in_array( $k, array( 'auto_video', 'auto_product' ), true ) ) { $o[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
			elseif ( in_array( $k, array( 'logo', 'image' ), true ) ) { $o[ $k ] = esc_url_raw( (string) ( $in[ $k ] ?? '' ) ); }
			elseif ( in_array( $k, array( 'hours', 'same_as' ), true ) ) {
				$lines = array(); foreach ( preg_split( '/\R/', (string) ( $in[ $k ] ?? '' ) ) as $l ) { $l = 'same_as' === $k ? self::valid_url( $l ) : trim( sanitize_text_field( $l ) ); if ( '' !== $l && count( $lines ) < 30 ) { $lines[] = $l; } }
				$o[ $k ] = implode( "\n", $lines );
			}
			elseif ( in_array( $k, array( 'lat', 'lon' ), true ) ) { $v = trim( (string) ( $in[ $k ] ?? '' ) ); $o[ $k ] = is_numeric( $v ) ? (string) (float) $v : ''; }
			else { $o[ $k ] = sanitize_text_field( (string) ( $in[ $k ] ?? '' ) ); }
		}
		return $o;
	}

	/** A web address with a real host name (a dot), or ''. */
	private static function valid_url( $u ) {
		$u = esc_url_raw( trim( (string) $u ) ); $h = (string) wp_parse_url( $u, PHP_URL_HOST );
		return ( '' !== $u && false !== filter_var( $u, FILTER_VALIDATE_URL ) && false !== strpos( $h, '.' ) ) ? $u : '';
	}

	/** "Mo-Fr 09:00-17:00" lines to OpeningHoursSpecification. */
	public static function hours( $text ) {
		$days = array( 'mo' => 'Monday', 'tu' => 'Tuesday', 'we' => 'Wednesday', 'th' => 'Thursday', 'fr' => 'Friday', 'sa' => 'Saturday', 'su' => 'Sunday' ); $keys = array_keys( $days ); $out = array();
		foreach ( preg_split( '/\R/', (string) $text ) as $l ) {
			if ( ! preg_match( '/^\s*([A-Za-z]{2})(?:\s*[-–]\s*([A-Za-z]{2}))?\s+(\d{1,2}:\d{2})\s*[-–]\s*(\d{1,2}:\d{2})\s*$/', $l, $m ) ) { continue; }
			$a = array_search( strtolower( $m[1] ), $keys, true ); $b = '' !== $m[2] ? array_search( strtolower( $m[2] ), $keys, true ) : $a;
			if ( false === $a || false === $b ) { continue; }
			$list = array(); for ( $i = $a; ; $i = ( $i + 1 ) % 7 ) { $list[] = $days[ $keys[ $i ] ]; if ( $i === $b || count( $list ) >= 7 ) { break; } }
			$out[] = array( '@type' => 'OpeningHoursSpecification', 'dayOfWeek' => $list, 'opens' => $m[3], 'closes' => $m[4] );
		}
		return $out;
	}

	public static function address( array $f ) {
		$a = array_filter( array( 'streetAddress' => $f['street'] ?? '', 'addressLocality' => $f['city'] ?? '', 'addressRegion' => $f['region'] ?? '', 'postalCode' => $f['postal'] ?? '', 'addressCountry' => $f['country'] ?? '' ) );
		return $a ? array_merge( array( '@type' => 'PostalAddress' ), $a ) : null;
	}

	/** Update the Organization node with the business or person described under Schema. */
	private static function apply_site( array $graph ) {
		$s = self::site(); $home = home_url( '/' );
		foreach ( $graph as $i => $n ) {
			if ( ( $n['@id'] ?? '' ) !== $home . '#organization' ) { continue; }
			if ( '' !== $s['name'] ) { $n['name'] = $s['name']; }
			if ( 'Person' === $s['kind'] ) { $n['@type'] = array( 'Organization', 'Person' ); if ( '' !== $s['job_title'] ) { $n['jobTitle'] = $s['job_title']; } }
			elseif ( 'Organization' !== $s['kind'] ) { $n['@type'] = $s['kind']; }
			if ( '' !== $s['logo'] ) { $n['logo'] = array( '@type' => 'ImageObject', 'url' => $s['logo'] ); }
			if ( '' !== $s['image'] ) { $n['image'] = $s['image']; }
			if ( '' !== $s['phone'] ) { $n['telephone'] = $s['phone']; }
			if ( '' !== $s['email'] ) { $n['email'] = $s['email']; }
			$ad = self::address( $s ); if ( $ad ) { $n['address'] = $ad; }
			if ( '' !== $s['lat'] && '' !== $s['lon'] ) { $n['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $s['lat'], 'longitude' => (float) $s['lon'] ); }
			if ( '' !== $s['price_range'] ) { $n['priceRange'] = $s['price_range']; }
			$h = self::hours( $s['hours'] ); if ( $h ) { $n['openingHoursSpecification'] = $h; }
			$same = array_values( array_filter( preg_split( '/\R/', (string) $s['same_as'] ) ) ); if ( $same ) { $n['sameAs'] = $same; }
			$graph[ $i ] = $n;
		}
		return $graph;
	}

	/* ---------- per-page types ---------- */

	public static function types() {
		$yn = array( 'InStock' => 'In stock', 'OutOfStock' => 'Out of stock', 'PreOrder' => 'Pre-order', 'SoldOut' => 'Sold out', 'BackOrder' => 'Back order' );
		return array(
			'auto' => array( 'label' => __( 'Automatic', 'sidcraft-search-boost-suite' ), 'fields' => array() ),
			'none' => array( 'label' => __( 'No extra schema', 'sidcraft-search-boost-suite' ), 'fields' => array() ),
			'Article' => array( 'label' => __( 'Article', 'sidcraft-search-boost-suite' ), 'fields' => array( 'subtype' => array( 'Article type', 'select', array( 'Article' => 'Article', 'BlogPosting' => 'Blog post', 'NewsArticle' => 'News article', 'TechArticle' => 'Technical article' ) ) ) ),
			'Product' => array( 'label' => __( 'Product', 'sidcraft-search-boost-suite' ), 'fields' => array(
				'name' => array( 'Product name', 'text' ), 'description' => array( 'Description', 'textarea' ), 'image' => array( 'Image URL', 'url' ), 'sku' => array( 'SKU', 'text' ), 'brand' => array( 'Brand', 'text' ), 'gtin' => array( 'GTIN / barcode', 'text' ),
				'price' => array( 'Price', 'text' ), 'currency' => array( 'Currency (USD, EUR…)', 'text' ), 'availability' => array( 'Availability', 'select', $yn ),
				'rating_value' => array( 'Average rating (1-5)', 'text' ), 'rating_count' => array( 'Number of ratings', 'text' ), 'review_author' => array( 'Featured review: author', 'text' ), 'review_rating' => array( 'Featured review: rating', 'text' ), 'review_text' => array( 'Featured review: text', 'textarea' ),
			) ),
			'Event' => array( 'label' => __( 'Event', 'sidcraft-search-boost-suite' ), 'fields' => array(
				'name' => array( 'Event name', 'text' ), 'description' => array( 'Description', 'textarea' ), 'start' => array( 'Starts (2026-12-31T19:00)', 'text' ), 'end' => array( 'Ends', 'text' ), 'mode' => array( 'Where', 'select', array( 'offline' => 'In person', 'online' => 'Online', 'mixed' => 'Both' ) ),
				'status' => array( 'Status', 'select', array( 'EventScheduled' => 'Scheduled', 'EventCancelled' => 'Cancelled', 'EventPostponed' => 'Postponed', 'EventMovedOnline' => 'Moved online' ) ),
				'place' => array( 'Venue name', 'text' ), 'address' => array( 'Venue address', 'text' ), 'online_url' => array( 'Online address', 'url' ), 'image' => array( 'Image URL', 'url' ), 'performer' => array( 'Performer / organiser', 'text' ),
				'price' => array( 'Ticket price', 'text' ), 'currency' => array( 'Currency', 'text' ), 'ticket_url' => array( 'Ticket link', 'url' ),
			) ),
			'Recipe' => array( 'label' => __( 'Recipe', 'sidcraft-search-boost-suite' ), 'fields' => array(
				'name' => array( 'Recipe name', 'text' ), 'description' => array( 'Description', 'textarea' ), 'image' => array( 'Image URL', 'url' ), 'ingredients' => array( 'Ingredients (one per line)', 'textarea' ), 'steps' => array( 'Steps (one per line)', 'textarea' ),
				'prep' => array( 'Preparation time (minutes)', 'text' ), 'cook' => array( 'Cooking time (minutes)', 'text' ), 'yield' => array( 'Servings', 'text' ), 'calories' => array( 'Calories per serving', 'text' ), 'cuisine' => array( 'Cuisine', 'text' ), 'category' => array( 'Meal type', 'text' ),
				'rating_value' => array( 'Average rating (1-5)', 'text' ), 'rating_count' => array( 'Number of ratings', 'text' ),
			) ),
			'HowTo' => array( 'label' => __( 'How-to guide', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Title', 'text' ), 'description' => array( 'Description', 'textarea' ), 'steps' => array( 'Steps, one per line ("Name | what to do")', 'textarea' ), 'total_time' => array( 'Total time (minutes)', 'text' ), 'supplies' => array( 'Supplies (one per line)', 'textarea' ), 'tools' => array( 'Tools (one per line)', 'textarea' ), 'image' => array( 'Image URL', 'url' ) ) ),
			'VideoObject' => array( 'label' => __( 'Video', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Video title', 'text' ), 'description' => array( 'Description', 'textarea' ), 'url' => array( 'Video file or embed address', 'url' ), 'thumbnail' => array( 'Thumbnail URL', 'url' ), 'duration' => array( 'Length (minutes, or mm:ss)', 'text' ), 'upload_date' => array( 'Upload date (2026-12-31)', 'text' ) ) ),
			'LocalBusiness' => array( 'label' => __( 'Local business (this page)', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Business name', 'text' ), 'kind' => array( 'Type', 'select', self::business_kinds() ), 'phone' => array( 'Phone', 'text' ), 'street' => array( 'Street', 'text' ), 'city' => array( 'City', 'text' ), 'region' => array( 'Region / state', 'text' ), 'postal' => array( 'Postal code', 'text' ), 'country' => array( 'Country code (US, GB…)', 'text' ), 'lat' => array( 'Latitude', 'text' ), 'lon' => array( 'Longitude', 'text' ), 'price_range' => array( 'Price range ($$)', 'text' ), 'hours' => array( 'Opening hours, one per line (Mo-Fr 09:00-17:00)', 'textarea' ), 'image' => array( 'Image URL', 'url' ) ) ),
			'Person' => array( 'label' => __( 'Person (profile page)', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Name', 'text' ), 'job_title' => array( 'Job title', 'text' ), 'image' => array( 'Photo URL', 'url' ), 'same_as' => array( 'Profiles (one address per line)', 'textarea' ), 'description' => array( 'Short bio', 'textarea' ) ) ),
			'Review' => array( 'label' => __( 'Review', 'sidcraft-search-boost-suite' ), 'fields' => array( 'item_name' => array( 'What is reviewed', 'text' ), 'item_type' => array( 'Kind of thing', 'select', array( 'Product' => 'Product', 'Book' => 'Book', 'Movie' => 'Movie', 'SoftwareApplication' => 'App / software', 'Course' => 'Course', 'Restaurant' => 'Restaurant', 'Thing' => 'Other' ) ), 'rating' => array( 'Rating (1-5)', 'text' ), 'author' => array( 'Reviewer', 'text' ), 'body' => array( 'Review text', 'textarea' ), 'image' => array( 'Image URL', 'url' ) ) ),
			'JobPosting' => array( 'label' => __( 'Job posting', 'sidcraft-search-boost-suite' ), 'fields' => array(
				'title' => array( 'Job title', 'text' ), 'description' => array( 'Description', 'textarea' ), 'date_posted' => array( 'Date posted (2026-12-01)', 'text' ), 'valid_through' => array( 'Apply by (2026-12-31)', 'text' ),
				'employment' => array( 'Employment type', 'select', array( 'FULL_TIME' => 'Full time', 'PART_TIME' => 'Part time', 'CONTRACTOR' => 'Contractor', 'TEMPORARY' => 'Temporary', 'INTERN' => 'Intern', 'VOLUNTEER' => 'Volunteer', 'PER_DIEM' => 'Per diem', 'OTHER' => 'Other' ) ),
				'company' => array( 'Hiring company', 'text' ), 'company_url' => array( 'Company website', 'url' ), 'company_logo' => array( 'Company logo URL', 'url' ),
				'street' => array( 'Street address', 'text' ), 'city' => array( 'City', 'text' ), 'region' => array( 'State / region', 'text' ), 'postal' => array( 'Postal code', 'text' ), 'country' => array( 'Country code (US, GB…)', 'text' ),
				'remote' => array( 'Remote work', 'select', array( '' => 'On site', 'TELECOMMUTE' => 'Fully remote' ) ),
				'salary_min' => array( 'Salary from', 'text' ), 'salary_max' => array( 'Salary to', 'text' ), 'currency' => array( 'Currency', 'text' ), 'salary_unit' => array( 'Paid per', 'select', array( 'YEAR' => 'Year', 'MONTH' => 'Month', 'WEEK' => 'Week', 'DAY' => 'Day', 'HOUR' => 'Hour' ) ),
			) ),
			'Course' => array( 'label' => __( 'Course', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Course name', 'text' ), 'description' => array( 'Description', 'textarea' ), 'provider' => array( 'Provider (school or company)', 'text' ), 'provider_url' => array( 'Provider website', 'url' ) ) ),
			'Book' => array( 'label' => __( 'Book', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Title', 'text' ), 'author' => array( 'Author', 'text' ), 'isbn' => array( 'ISBN', 'text' ), 'image' => array( 'Cover image URL', 'url' ), 'rating_value' => array( 'Average rating (1-5)', 'text' ), 'rating_count' => array( 'Number of ratings', 'text' ) ) ),
			'Movie' => array( 'label' => __( 'Movie', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Title', 'text' ), 'description' => array( 'Description', 'textarea' ), 'image' => array( 'Poster URL', 'url' ), 'director' => array( 'Director', 'text' ), 'date_created' => array( 'Release year or date', 'text' ), 'rating_value' => array( 'Average rating (1-5)', 'text' ), 'rating_count' => array( 'Number of ratings', 'text' ) ) ),
			'SoftwareApplication' => array( 'label' => __( 'Software app', 'sidcraft-search-boost-suite' ), 'fields' => array(
				'name' => array( 'App name', 'text' ), 'description' => array( 'Description', 'textarea' ), 'os' => array( 'Operating system (Android, iOS, Windows…)', 'text' ), 'category' => array( 'Category', 'select', array( 'BusinessApplication' => 'Business', 'GameApplication' => 'Game', 'MobileApplication' => 'Mobile', 'DesignApplication' => 'Design', 'EducationalApplication' => 'Education', 'MultimediaApplication' => 'Multimedia', 'UtilitiesApplication' => 'Utilities', 'WebApplication' => 'Web' ) ),
				'price' => array( 'Price (0 for free)', 'text' ), 'currency' => array( 'Currency', 'text' ), 'rating_value' => array( 'Average rating (1-5)', 'text' ), 'rating_count' => array( 'Number of ratings', 'text' ),
			) ),
			'Service' => array( 'label' => __( 'Service', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Service name', 'text' ), 'description' => array( 'Description', 'textarea' ), 'service_type' => array( 'Type of service', 'text' ), 'provider' => array( 'Provider', 'text' ), 'area' => array( 'Area served', 'text' ), 'price' => array( 'Price from', 'text' ), 'currency' => array( 'Currency', 'text' ), 'image' => array( 'Image URL', 'url' ) ) ),
			'Dataset' => array( 'label' => __( 'Dataset', 'sidcraft-search-boost-suite' ), 'fields' => array( 'name' => array( 'Dataset name', 'text' ), 'description' => array( 'Description (50+ characters)', 'textarea' ), 'creator' => array( 'Creator', 'text' ), 'license' => array( 'License address', 'url' ), 'download_url' => array( 'Download address', 'url' ), 'format' => array( 'File format (CSV, JSON…)', 'text' ) ) ),
			'ClaimReview' => array( 'label' => __( 'Fact check', 'sidcraft-search-boost-suite' ), 'fields' => array( 'claim' => array( 'Claim being checked', 'textarea' ), 'claimant' => array( 'Who made the claim', 'text' ), 'rating_text' => array( 'Verdict (True, False, Misleading…)', 'text' ), 'rating_value' => array( 'Verdict score (1 = false … 5 = true)', 'text' ), 'author' => array( 'Fact-checker name', 'text' ) ) ),
			'FAQPage' => array( 'label' => __( 'FAQ (typed here)', 'sidcraft-search-boost-suite' ), 'fields' => array( 'items' => array( 'Questions, one per line ("Question? | Answer")', 'textarea' ) ) ),
		);
	}

	public static function get_config( $post_id ) {
		$j = json_decode( (string) get_post_meta( $post_id, self::META, true ), true );
		$j = is_array( $j ) ? $j : array();
		return array( 'type' => isset( self::types()[ $j['type'] ?? '' ] ) ? $j['type'] : 'auto', 'f' => is_array( $j['f'] ?? null ) ? $j['f'] : array() );
	}

	/** Clean a posted configuration: only known types and fields, plain text, valid URLs. */
	public static function clean_config( $raw ) {
		$j = is_array( $raw ) ? $raw : json_decode( (string) $raw, true ); $t = self::types();
		if ( ! is_array( $j ) || ! isset( $t[ $j['type'] ?? '' ] ) || in_array( $j['type'], array( 'auto' ), true ) ) { return ''; }
		$f = array();
		foreach ( $t[ $j['type'] ]['fields'] as $k => $def ) {
			$v = $j['f'][ $k ] ?? ''; if ( is_array( $v ) ) { continue; }
			$v = 'url' === $def[1] ? esc_url_raw( trim( (string) $v ) ) : ( 'textarea' === $def[1] ? implode( "\n", array_map( 'sanitize_text_field', preg_split( '/\R/', (string) $v ) ) ) : sanitize_text_field( (string) $v ) );
			if ( 'select' === $def[1] && ! isset( $def[2][ $v ] ) ) { $v = ''; }
			if ( '' !== trim( $v ) ) { $f[ $k ] = trim( $v ); }
		}
		return wp_json_encode( array( 'type' => $j['type'], 'f' => $f ) );
	}

	/** Custom JSON-LD: a valid object or list, never code. Returns the cleaned JSON or ''. */
	public static function clean_jsonld( $raw ) {
		$raw = trim( (string) $raw ); if ( '' === $raw ) { return ''; }
		$j = json_decode( $raw, true );
		if ( ! is_array( $j ) || JSON_ERROR_NONE !== json_last_error() || strlen( $raw ) > 60000 ) { return ''; }
		array_walk_recursive( $j, function ( &$v ) { if ( is_string( $v ) ) { $v = wp_strip_all_tags( $v ); } } );
		return wp_json_encode( $j, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
	}

	/* ---------- node builders ---------- */

	private static function iso_minutes( $v ) { $v = trim( (string) $v ); if ( '' === $v ) { return ''; } if ( 0 === stripos( $v, 'PT' ) ) { return strtoupper( $v ); } if ( preg_match( '/^(\d+):(\d{2})$/', $v, $m ) ) { return 'PT' . (int) $m[1] . 'M' . (int) $m[2] . 'S'; } return is_numeric( $v ) ? 'PT' . (int) $v . 'M' : ''; }
	private static function lines( $t ) { return array_values( array_filter( array_map( 'trim', preg_split( '/\R/', (string) $t ) ) ) ); }
	private static function rating( array $f, $pre = '' ) {
		$v = $f[ $pre . 'rating_value' ] ?? ''; $c = $f[ $pre . 'rating_count' ] ?? ''; if ( ! is_numeric( $v ) || ! is_numeric( $c ) || (float) $v < 1 || (float) $v > 5 || (int) $c < 1 ) { return null; }
		return array( '@type' => 'AggregateRating', 'ratingValue' => (float) $v, 'ratingCount' => (int) $c, 'bestRating' => 5, 'worstRating' => 1 );
	}
	private static function image_for( array $f, array $c ) { return ! empty( $f['image'] ) ? $f['image'] : ( ! empty( $c['image']['url'] ) ? $c['image']['url'] : '' ); }

	/** Build the node for a configured type, or null when required data is missing. */
	public static function build( $type, array $f, $post, array $c ) {
		$url = $c['url']; $name = $f['name'] ?? wp_strip_all_tags( $c['title'] ); $home = home_url( '/' );
		$n = null;
		switch ( $type ) {
			case 'Product':
				$name = $f['name'] ?? get_the_title( $post );
				$n = array( '@type' => 'Product', '@id' => $url . '#product', 'name' => $name, 'url' => $url, 'description' => $f['description'] ?? $c['desc'] );
				$img = self::image_for( $f, $c ); if ( $img ) { $n['image'] = array( $img ); }
				foreach ( array( 'sku' => 'sku', 'gtin' => 'gtin' ) as $k => $p ) { if ( ! empty( $f[ $k ] ) ) { $n[ $p ] = $f[ $k ]; } }
				if ( ! empty( $f['brand'] ) ) { $n['brand'] = array( '@type' => 'Brand', 'name' => $f['brand'] ); }
				if ( isset( $f['price'] ) && is_numeric( $f['price'] ) ) { $n['offers'] = array( '@type' => 'Offer', 'price' => (string) $f['price'], 'priceCurrency' => strtoupper( $f['currency'] ?? 'USD' ), 'availability' => 'https://schema.org/' . ( $f['availability'] ?? 'InStock' ), 'url' => $url ); }
				$ar = self::rating( $f ); if ( $ar ) { $n['aggregateRating'] = $ar; }
				if ( ! empty( $f['review_author'] ) && isset( $f['review_rating'] ) && is_numeric( $f['review_rating'] ) ) { $n['review'] = array( '@type' => 'Review', 'author' => array( '@type' => 'Person', 'name' => $f['review_author'] ), 'reviewRating' => array( '@type' => 'Rating', 'ratingValue' => (float) $f['review_rating'], 'bestRating' => 5 ), 'reviewBody' => $f['review_text'] ?? '' ); }
				if ( empty( $n['offers'] ) && empty( $n['aggregateRating'] ) && empty( $n['review'] ) ) { return null; } // Google needs a price, a rating or a review.
				break;
			case 'Event':
				if ( empty( $f['name'] ) || empty( $f['start'] ) ) { return null; }
				$online = in_array( $f['mode'] ?? 'offline', array( 'online', 'mixed' ), true );
				$n = array( '@type' => 'Event', '@id' => $url . '#event', 'name' => $f['name'], 'startDate' => $f['start'], 'eventStatus' => 'https://schema.org/' . ( $f['status'] ?? 'EventScheduled' ), 'eventAttendanceMode' => 'https://schema.org/' . ( 'online' === ( $f['mode'] ?? '' ) ? 'OnlineEventAttendanceMode' : ( 'mixed' === ( $f['mode'] ?? '' ) ? 'MixedEventAttendanceMode' : 'OfflineEventAttendanceMode' ) ), 'description' => $f['description'] ?? $c['desc'], 'url' => $url );
				if ( ! empty( $f['end'] ) ) { $n['endDate'] = $f['end']; }
				$loc = array();
				if ( ! empty( $f['place'] ) ) { $loc[] = array_filter( array( '@type' => 'Place', 'name' => $f['place'], 'address' => $f['address'] ?? '' ) ); }
				if ( $online && ! empty( $f['online_url'] ) ) { $loc[] = array( '@type' => 'VirtualLocation', 'url' => $f['online_url'] ); }
				if ( ! $loc ) { return null; } $n['location'] = 1 === count( $loc ) ? $loc[0] : $loc;
				$img = self::image_for( $f, $c ); if ( $img ) { $n['image'] = array( $img ); }
				if ( ! empty( $f['performer'] ) ) { $n['organizer'] = array( '@type' => 'Organization', 'name' => $f['performer'] ); }
				if ( isset( $f['price'] ) && is_numeric( $f['price'] ) ) { $n['offers'] = array( '@type' => 'Offer', 'price' => (string) $f['price'], 'priceCurrency' => strtoupper( $f['currency'] ?? 'USD' ), 'url' => $f['ticket_url'] ?? $url, 'availability' => 'https://schema.org/InStock' ); }
				break;
			case 'Recipe':
				$ing = self::lines( $f['ingredients'] ?? '' ); $steps = self::lines( $f['steps'] ?? '' ); $img = self::image_for( $f, $c );
				if ( empty( $f['name'] ) || ! $ing || ! $steps || '' === $img ) { return null; }
				$n = array( '@type' => 'Recipe', '@id' => $url . '#recipe', 'name' => $f['name'], 'image' => array( $img ), 'description' => $f['description'] ?? $c['desc'], 'recipeIngredient' => $ing, 'recipeInstructions' => array_map( function ( $s ) { return array( '@type' => 'HowToStep', 'text' => $s ); }, $steps ) );
				$pm = self::iso_minutes( $f['prep'] ?? '' ); $cm = self::iso_minutes( $f['cook'] ?? '' ); if ( $pm ) { $n['prepTime'] = $pm; } if ( $cm ) { $n['cookTime'] = $cm; }
				if ( ! empty( $f['yield'] ) ) { $n['recipeYield'] = $f['yield']; } if ( ! empty( $f['cuisine'] ) ) { $n['recipeCuisine'] = $f['cuisine']; } if ( ! empty( $f['category'] ) ) { $n['recipeCategory'] = $f['category']; }
				if ( ! empty( $f['calories'] ) ) { $n['nutrition'] = array( '@type' => 'NutritionInformation', 'calories' => $f['calories'] . ' calories' ); }
				$ar = self::rating( $f ); if ( $ar ) { $n['aggregateRating'] = $ar; }
				$a = $post ? get_userdata( $post->post_author ) : null; if ( $a ) { $n['author'] = array( '@type' => 'Person', 'name' => $a->display_name ); }
				break;
			case 'HowTo':
				$steps = self::lines( $f['steps'] ?? '' ); if ( empty( $f['name'] ) || ! $steps ) { return null; }
				$n = array( '@type' => 'HowTo', '@id' => $url . '#howto', 'name' => $f['name'], 'description' => $f['description'] ?? $c['desc'], 'step' => array() );
				foreach ( $steps as $i => $s ) { $p = array_map( 'trim', explode( '|', $s, 2 ) ); $n['step'][] = array( '@type' => 'HowToStep', 'position' => $i + 1, 'name' => $p[0], 'text' => $p[1] ?? $p[0] ); }
				$tm = self::iso_minutes( $f['total_time'] ?? '' ); if ( $tm ) { $n['totalTime'] = $tm; }
				foreach ( array( 'supplies' => array( 'supply', 'HowToSupply' ), 'tools' => array( 'tool', 'HowToTool' ) ) as $k => $d ) { $l = self::lines( $f[ $k ] ?? '' ); if ( $l ) { $n[ $d[0] ] = array_map( function ( $x ) use ( $d ) { return array( '@type' => $d[1], 'name' => $x ); }, $l ); } }
				$img = self::image_for( $f, $c ); if ( $img ) { $n['image'] = $img; }
				break;
			case 'VideoObject':
				$thumb = $f['thumbnail'] ?? self::image_for( array(), $c ); $date = $f['upload_date'] ?? ( $post ? get_the_date( 'c', $post ) : '' );
				if ( empty( $f['url'] ) || '' === (string) $thumb ) { return null; }
				$n = array( '@type' => 'VideoObject', '@id' => $url . '#video', 'name' => $f['name'] ?? $name, 'description' => $f['description'] ?? $c['desc'], 'thumbnailUrl' => array( $thumb ), 'uploadDate' => $date, 'contentUrl' => $f['url'] );
				$d = self::iso_minutes( $f['duration'] ?? '' ); if ( $d ) { $n['duration'] = $d; }
				break;
			case 'LocalBusiness':
				if ( empty( $f['name'] ) ) { return null; }
				$n = array( '@type' => isset( self::business_kinds()[ $f['kind'] ?? '' ] ) && 'Person' !== $f['kind'] ? $f['kind'] : 'LocalBusiness', '@id' => $url . '#localbusiness', 'name' => $f['name'], 'url' => $url );
				if ( ! empty( $f['phone'] ) ) { $n['telephone'] = $f['phone']; } $ad = self::address( $f ); if ( $ad ) { $n['address'] = $ad; }
				if ( isset( $f['lat'], $f['lon'] ) && is_numeric( $f['lat'] ) && is_numeric( $f['lon'] ) ) { $n['geo'] = array( '@type' => 'GeoCoordinates', 'latitude' => (float) $f['lat'], 'longitude' => (float) $f['lon'] ); }
				if ( ! empty( $f['price_range'] ) ) { $n['priceRange'] = $f['price_range']; } $h = self::hours( $f['hours'] ?? '' ); if ( $h ) { $n['openingHoursSpecification'] = $h; }
				$img = self::image_for( $f, $c ); if ( $img ) { $n['image'] = $img; }
				break;
			case 'Person':
				if ( empty( $f['name'] ) ) { return null; }
				$n = array( '@type' => 'Person', '@id' => $url . '#person', 'name' => $f['name'], 'url' => $url );
				if ( ! empty( $f['job_title'] ) ) { $n['jobTitle'] = $f['job_title']; } if ( ! empty( $f['image'] ) ) { $n['image'] = $f['image']; } if ( ! empty( $f['description'] ) ) { $n['description'] = $f['description']; }
				$same = self::lines( $f['same_as'] ?? '' ); if ( $same ) { $n['sameAs'] = $same; }
				break;
			case 'Review':
				if ( empty( $f['item_name'] ) || ! isset( $f['rating'] ) || ! is_numeric( $f['rating'] ) || empty( $f['author'] ) ) { return null; }
				$n = array( '@type' => 'Review', '@id' => $url . '#review', 'itemReviewed' => array( '@type' => $f['item_type'] ?? 'Thing', 'name' => $f['item_name'] ), 'reviewRating' => array( '@type' => 'Rating', 'ratingValue' => (float) $f['rating'], 'bestRating' => 5, 'worstRating' => 1 ), 'author' => array( '@type' => 'Person', 'name' => $f['author'] ), 'reviewBody' => $f['body'] ?? '', 'datePublished' => $post ? get_the_date( 'c', $post ) : '' );
				if ( ! empty( $f['image'] ) ) { $n['itemReviewed']['image'] = $f['image']; }
				break;
			case 'JobPosting':
				if ( empty( $f['title'] ) || empty( $f['description'] ) || empty( $f['date_posted'] ) || empty( $f['company'] ) ) { return null; }
				$remote = ! empty( $f['remote'] ); if ( ! $remote && empty( $f['city'] ) && empty( $f['street'] ) ) { return null; }
				$n = array( '@type' => 'JobPosting', '@id' => $url . '#job', 'title' => $f['title'], 'description' => $f['description'], 'datePosted' => $f['date_posted'], 'hiringOrganization' => array_filter( array( '@type' => 'Organization', 'name' => $f['company'], 'sameAs' => $f['company_url'] ?? '', 'logo' => $f['company_logo'] ?? '' ) ) );
				if ( ! empty( $f['valid_through'] ) ) { $n['validThrough'] = $f['valid_through']; }
				if ( ! empty( $f['employment'] ) ) { $n['employmentType'] = $f['employment']; }
				if ( $remote ) { $n['jobLocationType'] = 'TELECOMMUTE'; if ( ! empty( $f['country'] ) ) { $n['applicantLocationRequirements'] = array( '@type' => 'Country', 'name' => strtoupper( $f['country'] ) ); } }
				if ( ! empty( $f['city'] ) || ! empty( $f['street'] ) ) { $n['jobLocation'] = array( '@type' => 'Place', 'address' => array_filter( array( '@type' => 'PostalAddress', 'streetAddress' => $f['street'] ?? '', 'addressLocality' => $f['city'] ?? '', 'addressRegion' => $f['region'] ?? '', 'postalCode' => $f['postal'] ?? '', 'addressCountry' => strtoupper( $f['country'] ?? '' ) ) ) ); }
				if ( isset( $f['salary_min'] ) && is_numeric( $f['salary_min'] ) ) { $v = array( '@type' => 'QuantitativeValue', 'unitText' => $f['salary_unit'] ?? 'YEAR' ); if ( isset( $f['salary_max'] ) && is_numeric( $f['salary_max'] ) ) { $v['minValue'] = (float) $f['salary_min']; $v['maxValue'] = (float) $f['salary_max']; } else { $v['value'] = (float) $f['salary_min']; } $n['baseSalary'] = array( '@type' => 'MonetaryAmount', 'currency' => strtoupper( $f['currency'] ?? 'USD' ), 'value' => $v ); }
				break;
			case 'Course':
				if ( empty( $f['name'] ) || empty( $f['description'] ) || empty( $f['provider'] ) ) { return null; }
				$n = array( '@type' => 'Course', '@id' => $url . '#course', 'name' => $f['name'], 'description' => $f['description'], 'provider' => array_filter( array( '@type' => 'Organization', 'name' => $f['provider'], 'sameAs' => $f['provider_url'] ?? '' ) ) );
				break;
			case 'Book':
				if ( empty( $f['name'] ) || empty( $f['author'] ) ) { return null; }
				$n = array( '@type' => 'Book', '@id' => $url . '#book', 'name' => $f['name'], 'author' => array( '@type' => 'Person', 'name' => $f['author'] ) );
				if ( ! empty( $f['isbn'] ) ) { $n['isbn'] = $f['isbn']; } $img = self::image_for( $f, $c ); if ( $img ) { $n['image'] = $img; } $ar = self::rating( $f ); if ( $ar ) { $n['aggregateRating'] = $ar; }
				break;
			case 'Movie':
				if ( empty( $f['name'] ) || empty( $f['image'] ) ) { return null; }
				$n = array( '@type' => 'Movie', '@id' => $url . '#movie', 'name' => $f['name'], 'image' => $f['image'] );
				if ( ! empty( $f['description'] ) ) { $n['description'] = $f['description']; } if ( ! empty( $f['director'] ) ) { $n['director'] = array( '@type' => 'Person', 'name' => $f['director'] ); } if ( ! empty( $f['date_created'] ) ) { $n['dateCreated'] = $f['date_created']; } $ar = self::rating( $f ); if ( $ar ) { $n['aggregateRating'] = $ar; }
				break;
			case 'SoftwareApplication':
				if ( empty( $f['name'] ) ) { return null; }
				$n = array( '@type' => 'SoftwareApplication', '@id' => $url . '#app', 'name' => $f['name'], 'url' => $url );
				foreach ( array( 'description' => 'description', 'os' => 'operatingSystem', 'category' => 'applicationCategory' ) as $k => $pp ) { if ( ! empty( $f[ $k ] ) ) { $n[ $pp ] = $f[ $k ]; } }
				if ( isset( $f['price'] ) && is_numeric( $f['price'] ) ) { $n['offers'] = array( '@type' => 'Offer', 'price' => (string) $f['price'], 'priceCurrency' => strtoupper( $f['currency'] ?? 'USD' ) ); }
				$ar = self::rating( $f ); if ( $ar ) { $n['aggregateRating'] = $ar; }
				if ( empty( $n['offers'] ) && empty( $n['aggregateRating'] ) ) { return null; } // Google needs a price or a rating.
				break;
			case 'Service':
				if ( empty( $f['name'] ) ) { return null; }
				$n = array( '@type' => 'Service', '@id' => $url . '#service', 'name' => $f['name'], 'url' => $url );
				foreach ( array( 'description' => 'description', 'service_type' => 'serviceType', 'area' => 'areaServed' ) as $k => $pp ) { if ( ! empty( $f[ $k ] ) ) { $n[ $pp ] = $f[ $k ]; } }
				if ( ! empty( $f['provider'] ) ) { $n['provider'] = array( '@type' => 'Organization', 'name' => $f['provider'] ); } $img = self::image_for( $f, $c ); if ( $img ) { $n['image'] = $img; }
				if ( isset( $f['price'] ) && is_numeric( $f['price'] ) ) { $n['offers'] = array( '@type' => 'Offer', 'price' => (string) $f['price'], 'priceCurrency' => strtoupper( $f['currency'] ?? 'USD' ) ); }
				break;
			case 'Dataset':
				if ( empty( $f['name'] ) || empty( $f['description'] ) ) { return null; }
				$n = array( '@type' => 'Dataset', '@id' => $url . '#dataset', 'name' => $f['name'], 'description' => $f['description'], 'url' => $url );
				if ( ! empty( $f['creator'] ) ) { $n['creator'] = array( '@type' => 'Organization', 'name' => $f['creator'] ); } if ( ! empty( $f['license'] ) ) { $n['license'] = $f['license']; }
				if ( ! empty( $f['download_url'] ) ) { $n['distribution'] = array( '@type' => 'DataDownload', 'contentUrl' => $f['download_url'], 'encodingFormat' => $f['format'] ?? '' ); }
				break;
			case 'ClaimReview':
				if ( empty( $f['claim'] ) || empty( $f['rating_text'] ) ) { return null; }
				$n = array( '@type' => 'ClaimReview', '@id' => $url . '#claim', 'url' => $url, 'claimReviewed' => $f['claim'], 'reviewRating' => array_filter( array( '@type' => 'Rating', 'alternateName' => $f['rating_text'], 'ratingValue' => isset( $f['rating_value'] ) && is_numeric( $f['rating_value'] ) ? (string) $f['rating_value'] : '', 'bestRating' => '5', 'worstRating' => '1' ) ), 'author' => array( '@type' => 'Organization', 'name' => ! empty( $f['author'] ) ? $f['author'] : Sidcraft_RankBoost_Meta::site_name() ) );
				if ( ! empty( $f['claimant'] ) ) { $n['itemReviewed'] = array( '@type' => 'Claim', 'author' => array( '@type' => 'Organization', 'name' => $f['claimant'] ) ); }
				break;
			case 'FAQPage':
				$qa = array();
				foreach ( self::lines( $f['items'] ?? '' ) as $l ) { $p = array_map( 'trim', explode( '|', $l, 2 ) ); if ( 2 === count( $p ) && '' !== $p[0] && '' !== $p[1] ) { $qa[] = array( '@type' => 'Question', 'name' => $p[0], 'acceptedAnswer' => array( '@type' => 'Answer', 'text' => $p[1] ) ); } }
				if ( ! $qa ) { return null; }
				$n = array( '@type' => 'FAQPage', '@id' => $url . '#faq', 'mainEntity' => $qa );
				break;
		}
		if ( $n && 'Person' !== $type && 'FAQPage' !== $type ) { $n['mainEntityOfPage'] = array( '@id' => $url . '#webpage' ); }
		return $n;
	}

	/* ---------- shop products, events and video, found automatically ---------- */

	private static function woo_product( $post, array $c ) {
		if ( ! function_exists( 'wc_get_product' ) || 'product' !== $post->post_type ) { return null; }
		$p = wc_get_product( $post->ID ); if ( ! $p ) { return null; }
		$url = $c['url']; $cur = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
		$n = array( '@type' => 'Product', '@id' => $url . '#product', 'name' => $p->get_name(), 'url' => $url, 'description' => $c['desc'], 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ) );
		if ( $p->get_sku() ) { $n['sku'] = $p->get_sku(); }
		$img = $p->get_image_id() ? wp_get_attachment_url( $p->get_image_id() ) : ''; if ( $img ) { $n['image'] = array( $img ); }
		$brands = get_the_terms( $post->ID, 'product_brand' ); if ( is_array( $brands ) && $brands ) { $n['brand'] = array( '@type' => 'Brand', 'name' => $brands[0]->name ); }
		$avail = $p->is_in_stock() ? 'InStock' : ( 'onbackorder' === $p->get_stock_status() ? 'BackOrder' : 'OutOfStock' );
		if ( $p->is_type( 'variable' ) && method_exists( $p, 'get_variation_price' ) ) {
			$lo = (float) $p->get_variation_price( 'min' ); $hi = (float) $p->get_variation_price( 'max' );
			$n['offers'] = $lo === $hi ? array( '@type' => 'Offer', 'price' => (string) $lo, 'priceCurrency' => $cur, 'availability' => 'https://schema.org/' . $avail, 'url' => $url ) : array( '@type' => 'AggregateOffer', 'lowPrice' => (string) $lo, 'highPrice' => (string) $hi, 'priceCurrency' => $cur, 'availability' => 'https://schema.org/' . $avail, 'url' => $url );
		} elseif ( '' !== (string) $p->get_price() ) {
			$off = array( '@type' => 'Offer', 'price' => (string) $p->get_price(), 'priceCurrency' => $cur, 'availability' => 'https://schema.org/' . $avail, 'url' => $url );
			$to = $p->get_date_on_sale_to(); if ( $to && $p->is_on_sale() ) { $off['priceValidUntil'] = $to->date( 'Y-m-d' ); }
			$n['offers'] = $off;
		}
		if ( $p->get_review_count() > 0 && (float) $p->get_average_rating() > 0 ) {
			$n['aggregateRating'] = array( '@type' => 'AggregateRating', 'ratingValue' => (float) $p->get_average_rating(), 'reviewCount' => (int) $p->get_review_count(), 'bestRating' => 5, 'worstRating' => 1 );
			$cm = get_comments( array( 'post_id' => $post->ID, 'status' => 'approve', 'type' => 'review', 'number' => 5 ) ); $rev = array();
			foreach ( $cm as $r ) { $rt = (float) get_comment_meta( $r->comment_ID, 'rating', true ); if ( $rt > 0 ) { $rev[] = array( '@type' => 'Review', 'author' => array( '@type' => 'Person', 'name' => $r->comment_author ), 'datePublished' => get_comment_date( 'c', $r ), 'reviewBody' => wp_strip_all_tags( $r->comment_content ), 'reviewRating' => array( '@type' => 'Rating', 'ratingValue' => $rt, 'bestRating' => 5 ) ); } }
			if ( $rev ) { $n['review'] = $rev; }
		}
		return empty( $n['offers'] ) && empty( $n['aggregateRating'] ) ? null : $n;
	}

	/** A Sidcraft Commerce product (store currency; price rules and discounts are not part of the structured data). */
	private static function commerce_product( $post, array $c ) {
		if ( ! class_exists( '\\SidcraftCommerce\\Data\\Product' ) || 'sidccofo_product' !== $post->post_type ) { return null; }
		$p = \SidcraftCommerce\Data\Product::get( $post->ID ); if ( ! $p ) { return null; }
		$url = $c['url']; $cur = function_exists( '\\SidcraftCommerce\\base_currency' ) ? \SidcraftCommerce\base_currency() : 'USD';
		$n = array( '@type' => 'Product', '@id' => $url . '#product', 'name' => $p->get_name(), 'url' => $url, 'description' => $c['desc'], 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ) );
		if ( $p->get_sku() ) { $n['sku'] = $p->get_sku(); }
		if ( ! empty( $c['image']['url'] ) ) { $n['image'] = array( $c['image']['url'] ); }
		$b = $p->get_brands(); if ( $b ) { $n['brand'] = array( '@type' => 'Brand', 'name' => $b[0]->name ); }
		$price = (float) $p->get_base_price();
		if ( $price > 0 && ! $p->is_gift_card() ) {
			$avail = $p->is_in_stock() ? 'InStock' : ( $p->allows_backorders() ? 'BackOrder' : 'OutOfStock' );
			$n['offers'] = array( '@type' => 'Offer', 'price' => number_format( $price, 2, '.', '' ), 'priceCurrency' => $cur, 'availability' => 'https://schema.org/' . $avail, 'url' => $url );
		}
		if ( $p->get_review_count() > 0 && $p->get_average_rating() >= 1 ) { $n['aggregateRating'] = array( '@type' => 'AggregateRating', 'ratingValue' => round( $p->get_average_rating(), 2 ), 'reviewCount' => $p->get_review_count(), 'bestRating' => 5, 'worstRating' => 1 ); }
		return empty( $n['offers'] ) && empty( $n['aggregateRating'] ) ? null : $n;
	}

	/** A Sidcraft Commerce event with its ticket prices. */
	private static function commerce_event( $post, array $c ) {
		if ( ! class_exists( '\\SidcraftCommerce\\Events\\Event' ) || 'sidccofo_event' !== $post->post_type ) { return null; }
		$e = \SidcraftCommerce\Events\Event::get( $post->ID ); if ( ! $e || ! $e->get_start() ) { return null; }
		$url = $c['url']; $online = $e->is_online();
		$n = array( '@type' => 'Event', '@id' => $url . '#event', 'name' => $e->get_name(), 'startDate' => wp_date( 'c', $e->get_start() ), 'endDate' => wp_date( 'c', $e->get_end() ), 'eventStatus' => 'https://schema.org/EventScheduled', 'eventAttendanceMode' => 'https://schema.org/' . ( $online ? 'OnlineEventAttendanceMode' : 'OfflineEventAttendanceMode' ), 'description' => $c['desc'], 'url' => $url, 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ) );
		if ( $online ) { $n['location'] = array( '@type' => 'VirtualLocation', 'url' => $url ); }
		elseif ( '' !== trim( (string) $e->get_venue() ) || '' !== trim( (string) $e->get_address() ) ) { $n['location'] = array_filter( array( '@type' => 'Place', 'name' => (string) $e->get_venue(), 'address' => (string) $e->get_address() ) ); }
		else { return null; }
		if ( ! empty( $c['image']['url'] ) ) { $n['image'] = array( $c['image']['url'] ); }
		if ( '' !== trim( (string) $e->get_organizer() ) ) { $n['organizer'] = array( '@type' => 'Organization', 'name' => (string) $e->get_organizer() ); }
		$cur = function_exists( '\\SidcraftCommerce\\base_currency' ) ? \SidcraftCommerce\base_currency() : 'USD'; $prices = array();
		foreach ( $e->get_ticket_types() as $t ) { if ( isset( $t['price'] ) && is_numeric( $t['price'] ) ) { $prices[] = (float) $t['price']; } }
		if ( $prices ) {
			$av = 'https://schema.org/' . ( $e->is_sold_out() ? 'SoldOut' : 'InStock' ); $lo = min( $prices ); $hi = max( $prices );
			$n['offers'] = $lo === $hi ? array( '@type' => 'Offer', 'price' => number_format( $lo, 2, '.', '' ), 'priceCurrency' => $cur, 'availability' => $av, 'url' => $url ) : array( '@type' => 'AggregateOffer', 'lowPrice' => number_format( $lo, 2, '.', '' ), 'highPrice' => number_format( $hi, 2, '.', '' ), 'priceCurrency' => $cur, 'availability' => $av, 'url' => $url );
		}
		return $n;
	}

	/** YouTube, Vimeo and <video> found in the content. */
	public static function find_videos( $post ) {
		$html = (string) $post->post_content; $out = array();
		if ( preg_match_all( '#(?:youtube(?:-nocookie)?\.com/(?:embed/|watch\?v=)|youtu\.be/)([A-Za-z0-9_-]{11})#', $html, $m ) ) { foreach ( array_unique( $m[1] ) as $id ) { $out[] = array( 'embed' => 'https://www.youtube.com/embed/' . $id, 'thumb' => 'https://i.ytimg.com/vi/' . $id . '/hqdefault.jpg', 'content' => 'https://www.youtube.com/watch?v=' . $id ); } }
		if ( preg_match_all( '#vimeo\.com/(?:video/)?(\d{6,12})#', $html, $m2 ) ) { foreach ( array_unique( $m2[1] ) as $id ) { $out[] = array( 'embed' => 'https://player.vimeo.com/video/' . $id, 'thumb' => '', 'content' => 'https://vimeo.com/' . $id ); } }
		if ( preg_match_all( '#<video[^>]*\ssrc=["\']([^"\']+)["\']#i', $html, $m3 ) ) { foreach ( array_unique( $m3[1] ) as $src ) { $out[] = array( 'embed' => '', 'thumb' => '', 'content' => $src ); } }
		return array_slice( $out, 0, 3 );
	}

	/* ---------- graph ---------- */

	public static function extend( array $graph, array $c ) {
		$graph = self::apply_site( $graph ); $s = self::site(); $home = home_url( '/' );
		// Author profile: a Person with the profiles from the user page, used by articles and the author archive.
		if ( is_author() && ( $u = get_queried_object() ) instanceof WP_User ) {
			$graph[] = self::person_node( $u, $c['url'] . '#person' );
			$graph[] = array( '@type' => 'ProfilePage', '@id' => $c['url'] . '#profilepage', 'url' => $c['url'], 'mainEntity' => array( '@id' => $c['url'] . '#person' ), 'isPartOf' => array( '@id' => $home . '#website' ) );
		}
		if ( ! is_singular() || empty( $c['post'] ) ) { return $graph; }
		$post = $c['post']; $cfg = self::get_config( $post->ID ); $type = $cfg['type'];
		foreach ( $graph as $i => $n ) { if ( ( $n['@type'] ?? '' ) === 'BlogPosting' && ! empty( $n['author'] ) && is_array( $n['author'] ) ) { $graph[ $i ]['author'] = self::person_node( get_userdata( $post->post_author ), $home . '#/schema/person/' . (int) $post->post_author ); } }
		if ( 'none' === $type ) { return array_values( array_filter( $graph, function ( $n ) { return ! in_array( $n['@type'] ?? '', array( 'FAQPage' ), true ); } ) ); }
		if ( 'auto' === $type ) {
			if ( $s['auto_product'] ) { foreach ( array( self::woo_product( $post, $c ), self::commerce_product( $post, $c ), self::commerce_event( $post, $c ) ) as $x ) { if ( $x ) { $graph[] = $x; } } }
			if ( $s['auto_video'] ) { foreach ( self::find_videos( $post ) as $v ) { $graph[] = array_filter( array( '@type' => 'VideoObject', '@id' => $c['url'] . '#video-' . substr( md5( $v['content'] ), 0, 6 ), 'name' => wp_strip_all_tags( $c['title'] ), 'description' => $c['desc'], 'thumbnailUrl' => array_filter( array( $v['thumb'] ?: ( $c['image']['url'] ?? '' ) ) ), 'uploadDate' => get_the_date( 'c', $post ), 'embedUrl' => $v['embed'], 'contentUrl' => $v['content'], 'mainEntityOfPage' => array( '@id' => $c['url'] . '#webpage' ) ) ); } }
		} elseif ( 'Article' === $type ) {
			$sub = $cfg['f']['subtype'] ?? 'Article'; $found = false;
			foreach ( $graph as $i => $n ) { if ( ( $n['@type'] ?? '' ) === 'BlogPosting' ) { $graph[ $i ]['@type'] = $sub; $found = true; } }
			if ( ! $found ) { $graph[] = array( '@type' => $sub, '@id' => $c['url'] . '#article', 'isPartOf' => array( '@id' => $c['url'] . '#webpage' ), 'mainEntityOfPage' => array( '@id' => $c['url'] . '#webpage' ), 'headline' => Sidcraft_RankBoost_Util::truncate( get_the_title( $post ), 110 ), 'datePublished' => get_the_date( 'c', $post ), 'dateModified' => get_the_modified_date( 'c', $post ), 'publisher' => array( '@id' => $home . '#organization' ), 'author' => self::person_node( get_userdata( $post->post_author ), $home . '#/schema/person/' . (int) $post->post_author ), 'image' => array_filter( array( $c['image']['url'] ?? '' ) ) ); }
		} else {
			$n = self::build( $type, $cfg['f'], $post, $c );
			if ( $n ) { $graph[] = $n; if ( 'FAQPage' === $type ) { $graph = array_values( array_filter( $graph, function ( $x ) use ( $n ) { return ! ( ( $x['@type'] ?? '' ) === 'FAQPage' && ( $x['@id'] ?? '' ) !== $n['@id'] ); } ) ); } }
		}
		$ld = self::clean_jsonld( (string) get_post_meta( $post->ID, self::LD, true ) );
		if ( '' !== $ld ) {
			$j = json_decode( $ld, true );
			if ( is_array( $j ) ) {
				$nodes = isset( $j['@graph'] ) ? (array) $j['@graph'] : ( isset( $j['@type'] ) ? array( $j ) : $j );
				foreach ( $nodes as $x ) { if ( is_array( $x ) && ! empty( $x['@type'] ) ) { unset( $x['@context'] ); $graph[] = $x; } }
			}
		}
		return $graph;
	}

	private static function person_node( $u, $id ) {
		if ( ! $u instanceof WP_User ) { return array( '@type' => 'Person', '@id' => $id, 'name' => '' ); }
		$soc = (array) get_user_meta( $u->ID, 'sidcraft_rankboost_social', true );
		$n = array( '@type' => 'Person', '@id' => $id, 'name' => $u->display_name, 'url' => get_author_posts_url( $u->ID ) );
		if ( ! empty( $soc['jobtitle'] ) ) { $n['jobTitle'] = $soc['jobtitle']; }
		$same = array(); foreach ( $soc as $k => $v ) { if ( 'jobtitle' !== $k && '' !== $v ) { $same[] = $v; } }
		if ( $same ) { $n['sameAs'] = array_values( array_unique( $same ) ); }
		$bio = trim( wp_strip_all_tags( (string) get_the_author_meta( 'description', $u->ID ) ) ); if ( '' !== $bio ) { $n['description'] = Sidcraft_RankBoost_Util::truncate( $bio, 300 ); }
		$av = get_avatar_url( $u->ID, array( 'size' => 256 ) ); if ( $av ) { $n['image'] = array( '@type' => 'ImageObject', 'url' => $av ); }
		return $n;
	}

	/* ---------- storage: REST-visible meta and the classic box ---------- */

	public static function register_meta() {
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) {
			foreach ( array( 'title', 'desc', 'focus', 'extra', 'canonical', 'noindex', 'nofollow', 'og_title', 'og_desc', 'og_image', 'no_related' ) as $k ) {
				register_post_meta( $pt, '_sidcraft_rankboost_' . $k, array( 'single' => true, 'type' => 'string', 'show_in_rest' => true, 'default' => '', 'auth_callback' => function ( $allowed, $meta_key, $post_id ) { return current_user_can( 'edit_post', $post_id ); }, 'sanitize_callback' => in_array( $k, array( 'canonical', 'og_image' ), true ) ? 'esc_url_raw' : 'sanitize_text_field' ) );
			}
			register_post_meta( $pt, Sidcraft_RankBoost_Multilang::META, array( 'single' => true, 'type' => 'string', 'show_in_rest' => true, 'default' => '', 'auth_callback' => function ( $a, $k, $id ) { return current_user_can( 'edit_post', $id ); }, 'sanitize_callback' => 'sanitize_textarea_field' ) );
			register_post_meta( $pt, self::META, array( 'single' => true, 'type' => 'string', 'show_in_rest' => true, 'default' => '', 'auth_callback' => function ( $a, $k, $id ) { return current_user_can( 'edit_post', $id ); }, 'sanitize_callback' => array( __CLASS__, 'clean_config' ) ) );
			register_post_meta( $pt, self::LD, array( 'single' => true, 'type' => 'string', 'show_in_rest' => true, 'default' => '', 'auth_callback' => function ( $a, $k, $id ) { return current_user_can( 'unfiltered_html' ) || current_user_can( 'edit_post', $id ); }, 'sanitize_callback' => array( __CLASS__, 'clean_jsonld' ) ) );
		}
	}

	public static function add_box() {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( $screen && method_exists( $screen, 'is_block_editor' ) && $screen->is_block_editor() ) { return; } // the block editor has the sidebar.
		foreach ( Sidcraft_RankBoost_Util::post_types() as $pt ) { add_meta_box( 'sidcraft-search-boost-suite-schema', 'Sidcraft Schema', array( __CLASS__, 'box' ), $pt, 'normal', 'default' ); }
	}

	public static function box( $post ) {
		wp_nonce_field( 'sidcraft_rankboost_schema_' . $post->ID, 'sidcraft_rankboost_schema_n' );
		$cfg = self::get_config( $post->ID ); $types = self::types();
		echo '<p><label><strong>' . esc_html__( 'Schema type', 'sidcraft-search-boost-suite' ) . '</strong> <select name="sbs_schema_type" id="sbs-schema-type">';
		foreach ( $types as $k => $t ) { echo '<option value="' . esc_attr( $k ) . '" ' . selected( $cfg['type'], $k, false ) . '>' . esc_html( $t['label'] ) . '</option>'; }
		echo '</select></label></p>';
		foreach ( $types as $k => $t ) {
			if ( ! $t['fields'] ) { continue; }
			echo '<div class="sbs-schema-fields" data-type="' . esc_attr( $k ) . '" style="display:' . ( $cfg['type'] === $k ? 'block' : 'none' ) . '"><table class="form-table" role="presentation"><tbody>';
			foreach ( $t['fields'] as $fk => $def ) {
				$name = 'sbs_schema_f[' . $k . '][' . $fk . ']'; $v = (string) ( $cfg['type'] === $k ? ( $cfg['f'][ $fk ] ?? '' ) : '' );
				echo '<tr><th style="width:200px"><label>' . esc_html( $def[0] ) . '</label></th><td>';
				if ( 'select' === $def[1] ) { echo '<select name="' . esc_attr( $name ) . '">'; foreach ( $def[2] as $ov => $ol ) { echo '<option value="' . esc_attr( $ov ) . '" ' . selected( $v, $ov, false ) . '>' . esc_html( $ol ) . '</option>'; } echo '</select>'; }
				elseif ( 'textarea' === $def[1] ) { echo '<textarea name="' . esc_attr( $name ) . '" rows="4" class="large-text">' . esc_textarea( $v ) . '</textarea>'; }
				else { echo '<input type="' . ( 'url' === $def[1] ? 'url' : 'text' ) . '" name="' . esc_attr( $name ) . '" value="' . esc_attr( $v ) . '" class="large-text">'; }
				echo '</td></tr>';
			}
			echo '</tbody></table></div>';
		}
		echo '<p><strong>' . esc_html__( 'Custom JSON-LD (advanced)', 'sidcraft-search-boost-suite' ) . '</strong><br><textarea name="sbs_jsonld" rows="5" class="large-text code" placeholder=\'{"@type":"Service","name":"…"}\'>' . esc_textarea( (string) get_post_meta( $post->ID, self::LD, true ) ) . '</textarea><br><span class="description">' . esc_html__( 'A valid JSON object (or a list). It is added to the page’s structured data. Invalid JSON is ignored.', 'sidcraft-search-boost-suite' ) . '</span></p>';
		echo '<p class="description">' . esc_html__( 'Test the result with Google’s Rich Results Test. Only complete data is printed.', 'sidcraft-search-boost-suite' ) . '</p>';
		Sidcraft_RankBoost_Util::inline_js( 'schemabuilder', '(function(){var s=document.getElementById("sbs-schema-type");if(!s)return;function u(){document.querySelectorAll(".sbs-schema-fields").forEach(function(d){d.style.display=d.dataset.type===s.value?"block":"none"})}s.addEventListener("change",u)})();' );
	}

	public static function on_save( $post_id, $post ) {
		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) || ! isset( $_POST['sidcraft_rankboost_schema_n'] ) ) { return; }
		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['sidcraft_rankboost_schema_n'] ) ), 'sidcraft_rankboost_schema_' . $post_id ) || ! current_user_can( 'edit_post', $post_id ) ) { return; }
		$type = isset( $_POST['sbs_schema_type'] ) ? sanitize_key( wp_unslash( $_POST['sbs_schema_type'] ) ) : 'auto'; $types = self::types();
		$type = isset( $types[ $type ] ) ? $type : ( isset( $types[ $_POST['sbs_schema_type'] ?? '' ] ) ? $_POST['sbs_schema_type'] : 'auto' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- checked against the list of types.
		$f = isset( $_POST['sbs_schema_f'][ $type ] ) && is_array( $_POST['sbs_schema_f'][ $type ] ) ? wp_unslash( $_POST['sbs_schema_f'][ $type ] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- every field cleaned in clean_config().
		$j = self::clean_config( array( 'type' => $type, 'f' => $f ) ); if ( '' === $j ) { delete_post_meta( $post_id, self::META ); } else { update_post_meta( $post_id, self::META, wp_slash( $j ) ); }
		$ld = self::clean_jsonld( isset( $_POST['sbs_jsonld'] ) ? wp_unslash( $_POST['sbs_jsonld'] ) : '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- parsed and cleaned in clean_jsonld().
		if ( '' === $ld ) { delete_post_meta( $post_id, self::LD ); } else { update_post_meta( $post_id, self::LD, wp_slash( $ld ) ); }
	}

	/* ---------- site-wide screen ---------- */

	public static function render_tab() {
		$s = self::site(); $n = esc_attr( self::SITE );
		echo '<p style="max-width:860px">' . esc_html__( 'Tell search engines who is behind this site. A business gets its address, phone, hours and profiles added to the Organization data on every page, which is what Google uses for the knowledge panel and local results. Per-page types (Product, Event, Recipe, How-to, Video, Review, FAQ) are chosen on each page.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_biz_group' );
		echo '<table class="form-table" role="presentation"><tbody>';
		$row = function ( $label, $html, $help = '' ) { echo '<tr><th style="width:220px"><label>' . esc_html( $label ) . '</label></th><td>' . $html . ( '' !== $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ) . '</td></tr>'; }; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts below.
		$in = function ( $k, $type = 'text' ) use ( $s, $n ) { return '<input type="' . esc_attr( $type ) . '" class="regular-text" name="' . $n . '[' . esc_attr( $k ) . ']" value="' . esc_attr( $s[ $k ] ) . '">'; }; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $n escaped above.
		$sel = '<select name="' . $n . '[kind]">'; foreach ( self::business_kinds() as $k => $l ) { $sel .= '<option value="' . esc_attr( $k ) . '" ' . selected( $s['kind'], $k, false ) . '>' . esc_html( $l ) . '</option>'; } $sel .= '</select>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$row( __( 'This site is', 'sidcraft-search-boost-suite' ), $sel );
		$row( __( 'Name (if different from the site name)', 'sidcraft-search-boost-suite' ), $in( 'name' ) ); $row( __( 'Logo address', 'sidcraft-search-boost-suite' ), $in( 'logo', 'url' ) ); $row( __( 'Photo of the business or person', 'sidcraft-search-boost-suite' ), $in( 'image', 'url' ) );
		$row( __( 'Job title (personal site)', 'sidcraft-search-boost-suite' ), $in( 'job_title' ) ); $row( __( 'Phone', 'sidcraft-search-boost-suite' ), $in( 'phone' ) ); $row( __( 'Email', 'sidcraft-search-boost-suite' ), $in( 'email', 'email' ) );
		$row( __( 'Street', 'sidcraft-search-boost-suite' ), $in( 'street' ) ); $row( __( 'City', 'sidcraft-search-boost-suite' ), $in( 'city' ) ); $row( __( 'Region / state', 'sidcraft-search-boost-suite' ), $in( 'region' ) ); $row( __( 'Postal code', 'sidcraft-search-boost-suite' ), $in( 'postal' ) ); $row( __( 'Country code', 'sidcraft-search-boost-suite' ), $in( 'country' ), __( 'Two letters, for example US or GB.', 'sidcraft-search-boost-suite' ) );
		$row( __( 'Latitude / longitude', 'sidcraft-search-boost-suite' ), $in( 'lat' ) . ' ' . $in( 'lon' ) ); $row( __( 'Price range', 'sidcraft-search-boost-suite' ), $in( 'price_range' ), __( 'For example $$.', 'sidcraft-search-boost-suite' ) );
		$row( __( 'Opening hours', 'sidcraft-search-boost-suite' ), '<textarea class="large-text" rows="4" name="' . $n . '[hours]" placeholder="Mo-Fr 09:00-17:00&#10;Sa 10:00-14:00">' . esc_textarea( $s['hours'] ) . '</textarea>', __( 'One line per day or range: Mo-Fr 09:00-17:00.', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$row( __( 'Social and other profiles', 'sidcraft-search-boost-suite' ), '<textarea class="large-text" rows="4" name="' . $n . '[same_as]" placeholder="https://www.linkedin.com/company/…">' . esc_textarea( $s['same_as'] ) . '</textarea>', __( 'One address per line (LinkedIn, Facebook, X, YouTube, Wikipedia…).', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		$row( __( 'Automatic extras', 'sidcraft-search-boost-suite' ), '<label style="display:block"><input type="checkbox" name="' . $n . '[auto_product]" value="1" ' . checked( ! empty( $s['auto_product'] ), true, false ) . '> ' . wp_kses( sprintf( /* translators: 1: link to Sidcraft Commerce, 2: WooCommerce */ __( 'Shop products and events (%1$s or %2$s): price, stock, ratings, dates and tickets', 'sidcraft-search-boost-suite' ), '<a href="https://wordpress.org/plugins/sidcraft-commerce-for-sidcraft-page-builder/" target="_blank" rel="noopener">Sidcraft Commerce</a>', 'WooCommerce' ), array( 'a' => array( 'href' => array(), 'target' => array(), 'rel' => array() ) ) ) . '</label><label style="display:block"><input type="checkbox" name="' . $n . '[auto_video]" value="1" ' . checked( ! empty( $s['auto_video'] ), true, false ) . '> ' . esc_html__( 'Videos found in pages (YouTube, Vimeo, video files)', 'sidcraft-search-boost-suite' ) . '</label>' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</tbody></table>'; submit_button(); echo '</form>';
	}
}
