<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Store SEO for WooCommerce and Sidcraft Commerce: product data, store pages, product markup and a product check. */
class Sidcraft_RankBoost_Store {
	const OPTION  = 'sidcraft_rankboost_store';
	const COMMERCE = 'sidccofo_product';

	/* ---------- what is installed ---------- */

	public static function has_woo() { return function_exists( 'wc_get_product' ); }
	public static function has_commerce() { return class_exists( '\\SidcraftCommerce\\Data\\Product' ); }
	public static function active() { return self::has_woo() || self::has_commerce(); }

	public static function is_product_type( $type ) {
		return ( 'product' === $type && self::has_woo() ) || ( self::COMMERCE === $type && self::has_commerce() );
	}

	public static function product_types() {
		return array_values( array_filter( array( 'product', self::COMMERCE ), array( __CLASS__, 'is_product_type' ) ) );
	}

	/* ---------- settings ---------- */

	public static function defaults() { return array( 'noindex_pages' => 1, 'noindex_filters' => 1, 'product_cards' => 1, 'one_schema' => 1 ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function on( $key ) { $a = self::all(); return ! empty( $a[ $key ] ); }
	public static function sanitize( $in ) {
		$out = array();
		foreach ( array_keys( self::defaults() ) as $k ) { $out[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		return $out;
	}

	/* ---------- product data, the same shape for both shops ---------- */

	/** A GTIN is 8, 12, 13 or 14 digits; anything else is not sent to search engines. */
	public static function clean_gtin( $v ) {
		$v = preg_replace( '/[\s\-]+/', '', (string) $v );
		return preg_match( '/^(\d{8}|\d{12,14})$/', $v ) ? $v : '';
	}

	/** Name, price, stock, codes and brand of a product, or null when the post is not a product. */
	public static function product( $post ) {
		static $cache = array();
		$post = get_post( $post );
		if ( ! $post || ! self::is_product_type( $post->post_type ) ) { return null; }
		if ( array_key_exists( $post->ID, $cache ) && ! is_admin() ) { return $cache[ $post->ID ]; }
		$d = array( 'price' => null, 'currency' => 'USD', 'availability' => 'InStock', 'sku' => '', 'brand' => '', 'gtin' => '', 'mpn' => '', 'short' => '', 'has_image' => (bool) get_post_thumbnail_id( $post ) );
		if ( 'product' === $post->post_type ) {
			$p = wc_get_product( $post->ID );
			if ( ! $p ) { return null; }
			$d['currency']     = function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : 'USD';
			$d['price']        = '' === (string) $p->get_price() ? null : (float) $p->get_price();
			$d['availability'] = 'onbackorder' === $p->get_stock_status() ? 'BackOrder' : ( $p->is_in_stock() ? 'InStock' : 'OutOfStock' );
			$d['sku']          = (string) $p->get_sku();
			$d['gtin']         = method_exists( $p, 'get_global_unique_id' ) ? (string) $p->get_global_unique_id() : '';
			$d['short']        = (string) $p->get_short_description();
			$terms = get_the_terms( $post->ID, 'product_brand' );
			$d['brand']        = is_array( $terms ) && $terms ? $terms[0]->name : '';
		} else {
			$p = \SidcraftCommerce\Data\Product::get( $post->ID );
			if ( ! $p ) { return null; }
			$d['currency']     = function_exists( '\\SidcraftCommerce\\base_currency' ) ? \SidcraftCommerce\base_currency() : 'USD';
			$d['price']        = ( $p->is_gift_card() || '' === $p->get_regular_price() ) ? null : (float) $p->get_base_price();
			$d['availability'] = $p->is_in_stock() ? 'InStock' : ( $p->allows_backorders() ? 'BackOrder' : 'OutOfStock' );
			$d['sku']          = (string) $p->get_sku();
			$d['short']        = (string) $p->get_short_description();
			$brands = $p->get_brands();
			$d['brand']        = $brands ? $brands[0]->name : '';
		}
		$own = self::clean_gtin( get_post_meta( $post->ID, '_sidcraft_rankboost_gtin', true ) );
		$d['gtin'] = '' !== $own ? $own : self::clean_gtin( $d['gtin'] );
		$d['mpn']  = (string) get_post_meta( $post->ID, '_sidcraft_rankboost_mpn', true );
		$cache[ $post->ID ] = $d;
		return $d;
	}

	/** Title and description variables: %%price%%, %%sku%%, %%brand%%, %%stock%%. */
	public static function variable( $name, $post ) {
		$d = $post ? self::product( $post ) : null;
		if ( ! $d ) { return ''; }
		if ( 'sku' === $name ) { return $d['sku']; }
		if ( 'brand' === $name ) { return $d['brand']; }
		if ( 'stock' === $name ) {
			$labels = array( 'InStock' => __( 'In stock', 'sidcraft-search-boost-suite' ), 'OutOfStock' => __( 'Out of stock', 'sidcraft-search-boost-suite' ), 'BackOrder' => __( 'On backorder', 'sidcraft-search-boost-suite' ) );
			return $labels[ $d['availability'] ];
		}
		return null === $d['price'] ? '' : $d['currency'] . ' ' . number_format_i18n( $d['price'], 2 );
	}

	/* ---------- store pages that should not be searched ---------- */

	/** Cart, checkout, account and order pages of the active shops. */
	public static function private_page_ids() {
		if ( ! self::on( 'noindex_pages' ) ) { return array(); }
		$ids = array();
		if ( self::has_woo() && function_exists( 'wc_get_page_id' ) ) {
			foreach ( array( 'cart', 'checkout', 'myaccount' ) as $k ) { $ids[] = (int) wc_get_page_id( $k ); }
		}
		if ( self::has_commerce() ) {
			$pages = (array) get_option( 'sidcraft_commerce_pages', array() );
			foreach ( array( 'cart', 'checkout', 'received', 'downloads', 'subscriptions' ) as $k ) { $ids[] = (int) ( $pages[ $k ] ?? 0 ); }
		}
		return array_values( array_unique( array_filter( $ids, function ( $i ) { return $i > 0; } ) ) );
	}

	/** Whether the address asks for a filtered product list (the same products in many combinations). */
	private static function filtered_list() {
		if ( is_admin() || is_singular() ) { return false; }
		foreach ( array_keys( $_GET ) as $k ) { // phpcs:ignore WordPress.Security.NonceVerification -- only reads which filters are in the address.
			if ( in_array( $k, array( 'min_price', 'max_price', 'rating_filter' ), true ) || 0 === strpos( (string) $k, 'filter_' ) || 0 === strpos( (string) $k, 'query_type_' ) ) { return true; }
		}
		return false;
	}

	/* ---------- hooks ---------- */

	public static function init() {
		if ( is_admin() ) {
			add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_store_group', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ), 'default' => self::defaults() ) ); } );
			add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { if ( self::active() ) { $t['store'] = __( 'Store SEO', 'sidcraft-search-boost-suite' ); } return $t; } );
			add_action( 'sidcraft_rankboost_render_tab_store', array( __CLASS__, 'render_tab' ) );
		}
		if ( Sidcraft_RankBoost_Util::other_seo_plugin() ) { return; } // the other plugin writes the tags.
		add_filter( 'sidcraft_rankboost_current', array( __CLASS__, 'current' ), 30 );
		add_action( 'wp_head', array( __CLASS__, 'product_tags' ), 3 );
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'schema' ), 30, 2 );
		add_filter( 'woocommerce_structured_data_product', array( __CLASS__, 'woo_product_markup' ), 99 );
		add_filter( 'woocommerce_structured_data_breadcrumblist', array( __CLASS__, 'woo_breadcrumb_markup' ), 99 );
		add_filter( 'sidcraft_commerce_setting', array( __CLASS__, 'commerce_setting' ), 99, 2 );
		add_filter( 'wp_sitemaps_posts_query_args', array( __CLASS__, 'sitemap_query' ), 20, 2 );
		add_action( 'update_option_' . self::OPTION, array( 'Sidcraft_RankBoost_Sitemap', 'bump' ) );
	}

	public static function sitemap_query( $args, $type ) {
		if ( 'page' === $type ) { $args['post__not_in'] = array_merge( (array) ( $args['post__not_in'] ?? array() ), self::private_page_ids() ); } // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- a handful of store pages.
		return $args;
	}

	public static function current( $c ) {
		if ( ! self::active() ) { return $c; }
		$post = $c['post'] ?? null;
		if ( $post && in_array( (int) $post->ID, self::private_page_ids(), true ) ) { $c['noindex'] = true; }
		if ( self::on( 'noindex_filters' ) && self::filtered_list() ) { $c['noindex'] = true; }
		if ( $post && self::on( 'product_cards' ) && is_singular() && self::is_product_type( $post->post_type ) ) { $c['type'] = 'product'; }
		return $c;
	}

	public static function product_tags() {
		if ( ! self::on( 'product_cards' ) || ! Sidcraft_RankBoost_Settings::on( 'social_cards' ) || ! is_singular() ) { return; }
		$d = self::product( get_queried_object_id() );
		if ( ! $d ) { return; }
		if ( null !== $d['price'] ) {
			echo '<meta property="product:price:amount" content="' . esc_attr( number_format( $d['price'], 2, '.', '' ) ) . '" />' . "\n";
			echo '<meta property="product:price:currency" content="' . esc_attr( $d['currency'] ) . '" />' . "\n";
		}
		$avail = array( 'InStock' => 'instock', 'OutOfStock' => 'oos', 'BackOrder' => 'backorder' );
		echo '<meta property="product:availability" content="' . esc_attr( $avail[ $d['availability'] ] ) . '" />' . "\n";
		if ( '' !== $d['brand'] ) { echo '<meta property="product:brand" content="' . esc_attr( $d['brand'] ) . '" />' . "\n"; }
	}

	/* ---------- structured data ---------- */

	/** Adds codes, brand, all prices of a product with versions, and verified reviews to the Product entry. */
	public static function schema( $graph, $c ) {
		$post = $c['post'] ?? null;
		if ( ! $post || ! is_singular() ) { return $graph; }
		$d = self::product( $post );
		if ( ! $d ) { return $graph; }
		foreach ( $graph as $i => $n ) {
			if ( 'Product' !== ( $n['@type'] ?? '' ) ) { continue; }
			if ( '' !== $d['gtin'] ) { $n['gtin'] = $d['gtin']; }
			if ( '' !== $d['mpn'] ) { $n['mpn'] = $d['mpn']; }
			if ( empty( $n['brand'] ) && '' !== $d['brand'] ) { $n['brand'] = array( '@type' => 'Brand', 'name' => $d['brand'] ); }
			if ( self::COMMERCE === $post->post_type ) { $n = self::commerce_extras( $n, $post, $d ); }
			$graph[ $i ] = $n;
		}
		return $graph;
	}

	private static function commerce_extras( array $n, $post, array $d ) {
		$p = \SidcraftCommerce\Data\Product::get( $post->ID );
		if ( $p && ! empty( $n['offers'] ) && class_exists( '\\SidcraftCommerce\\Data\\Variants' ) ) {
			$range = \SidcraftCommerce\Data\Variants::price_range( $p );
			if ( $range ) {
				$n['offers'] = array( '@type' => 'AggregateOffer', 'lowPrice' => number_format( (float) $range[0], 2, '.', '' ), 'highPrice' => number_format( (float) $range[1], 2, '.', '' ), 'priceCurrency' => $d['currency'], 'availability' => 'https://schema.org/' . $d['availability'], 'url' => $n['url'] );
			}
		}
		if ( ! empty( $n['aggregateRating'] ) ) {
			$reviews = array();
			foreach ( get_comments( array( 'post_id' => $post->ID, 'status' => 'approve', 'number' => 5, 'meta_key' => 'sidccofo_rating' ) ) as $r ) { // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- five reviews of one product.
				$rating = (int) get_comment_meta( $r->comment_ID, 'sidccofo_rating', true );
				if ( $rating < 1 ) { continue; }
				$reviews[] = array( '@type' => 'Review', 'author' => array( '@type' => 'Person', 'name' => $r->comment_author ), 'datePublished' => get_comment_date( 'c', $r ), 'reviewBody' => wp_strip_all_tags( $r->comment_content ), 'reviewRating' => array( '@type' => 'Rating', 'ratingValue' => min( 5, $rating ), 'bestRating' => 5, 'worstRating' => 1 ) );
			}
			if ( $reviews ) { $n['review'] = $reviews; }
		}
		return $n;
	}

	/** True when this plugin prints a Product entry for the page being shown, so the shop's own copy is not needed. */
	private static function prints_product() {
		static $busy = false, $done = null;
		if ( null !== $done ) { return $done; }
		if ( $busy || ! did_action( 'wp' ) || ! is_singular() || ! self::on( 'one_schema' ) || ! Sidcraft_RankBoost_Settings::on( 'schema' ) ) { return false; }
		$post = get_queried_object();
		if ( ! $post instanceof WP_Post || ! self::is_product_type( $post->post_type ) ) { return false; }
		$busy  = true; // building the entry reads shop settings, which comes back through commerce_setting().
		$found = false;
		foreach ( (array) apply_filters( 'sidcraft_rankboost_schema_graph', array(), Sidcraft_RankBoost_Meta::current() ) as $n ) {
			if ( 'Product' === ( $n['@type'] ?? '' ) ) { $found = true; }
		}
		$busy = false;
		$done = $found;
		return $done;
	}

	public static function woo_product_markup( $data ) { return self::prints_product() ? array() : $data; }

	public static function woo_breadcrumb_markup( $data ) {
		return self::on( 'one_schema' ) && Sidcraft_RankBoost_Settings::on( 'schema' ) ? array() : $data;
	}

	public static function commerce_setting( $value, $key ) {
		if ( 'trk_schema' !== $key || is_admin() ) { return $value; } // the shop's settings screen keeps showing the saved choice.
		return self::prints_product() ? 0 : $value;
	}

	/* ---------- product check ---------- */

	/** What a product page is missing. */
	public static function problems( $post ) {
		$d = self::product( $post );
		if ( ! $d ) { return array(); }
		$out = array();
		if ( ! $d['has_image'] ) { $out[] = __( 'no product image', 'sidcraft-search-boost-suite' ); }
		if ( null === $d['price'] ) { $out[] = __( 'no price', 'sidcraft-search-boost-suite' ); }
		if ( '' === trim( wp_strip_all_tags( $d['short'] ) ) ) { $out[] = __( 'no short description', 'sidcraft-search-boost-suite' ); }
		if ( '' === $d['sku'] && '' === $d['gtin'] ) { $out[] = __( 'no SKU or GTIN', 'sidcraft-search-boost-suite' ); }
		if ( '' === $d['brand'] ) { $out[] = __( 'no brand', 'sidcraft-search-boost-suite' ); }
		if ( Sidcraft_RankBoost_Util::word_count( Sidcraft_RankBoost_Util::post_text( $post ) . ' ' . wp_strip_all_tags( $d['short'] ) ) < 50 ) { $out[] = __( 'under 50 words of text', 'sidcraft-search-boost-suite' ); }
		return $out;
	}

	public static function render_tab() {
		$n = self::OPTION;
		echo '<h2>' . esc_html__( 'Store SEO', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<form method="post" action="options.php">';
		settings_fields( 'sidcraft_rankboost_store_group' );
		$labels = array(
			'noindex_pages'   => __( 'Keep cart, checkout, account and order pages out of search results and sitemaps', 'sidcraft-search-boost-suite' ),
			'noindex_filters' => __( 'Keep filtered product lists (price, rating and attribute filters) out of search results', 'sidcraft-search-boost-suite' ),
			'product_cards'   => __( 'Add price, stock and brand to the sharing tags of product pages', 'sidcraft-search-boost-suite' ),
			'one_schema'      => __( 'Print one set of product structured data: switch off the shop’s own copy on pages where this plugin adds it', 'sidcraft-search-boost-suite' ),
		);
		foreach ( $labels as $k => $label ) {
			echo '<p><label><input type="checkbox" name="' . esc_attr( $n . '[' . $k . ']' ) . '" value="1" ' . checked( self::on( $k ), true, false ) . '> ' . esc_html( $label ) . '</label></p>';
		}
		submit_button();
		echo '</form>';
		echo '<p class="description">' . esc_html__( 'In Search appearance, product titles and descriptions can use %%price%%, %%sku%%, %%brand%% and %%stock%%.', 'sidcraft-search-boost-suite' ) . '</p>';

		echo '<h3>' . esc_html__( 'Product check', 'sidcraft-search-boost-suite' ) . '</h3>';
		$types = self::product_types();
		$posts = $types ? get_posts( array( 'post_type' => $types, 'post_status' => 'publish', 'numberposts' => 200, 'orderby' => 'modified' ) ) : array();
		$rows  = '';
		foreach ( $posts as $post ) {
			$problems = self::problems( $post );
			if ( $problems ) { $rows .= '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $post->ID, 'raw' ) ) . '">' . esc_html( get_the_title( $post ) ) . '</a></td><td>' . esc_html( implode( ', ', $problems ) ) . '</td></tr>'; }
		}
		if ( ! $posts ) {
			echo '<p>' . esc_html__( 'No published products yet.', 'sidcraft-search-boost-suite' ) . '</p>';
		} elseif ( '' === $rows ) {
			echo '<p>' . esc_html__( 'Nothing is missing on the products checked.', 'sidcraft-search-boost-suite' ) . '</p>';
		} else {
			echo '<p>' . esc_html__( 'The 200 most recently changed products are checked.', 'sidcraft-search-boost-suite' ) . '</p><table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Product', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Missing', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rows built from escaped parts.
		}
	}
}
