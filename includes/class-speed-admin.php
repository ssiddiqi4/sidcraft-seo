<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** The "Speed & Database" tab: page cache and minify, database clean-up, performance and debugging. */
class Sidcraft_RankBoost_Speed_Admin {

	public static function init() {
		add_action( 'admin_post_sidcraft_rankboost_speed', array( __CLASS__, 'handle' ) );
	}

	private static function url( $sec, $args = array() ) { return add_query_arg( array_merge( array( 'page' => 'sidcraft-search-boost-suite', 'tab' => 'speed', 'sec' => $sec ), $args ), admin_url( 'admin.php' ) ); }

	private static function form_open( $do ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">'; wp_nonce_field( 'sidcraft_rankboost_speed' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_speed"><input type="hidden" name="do" value="' . esc_attr( $do ) . '">';
	}

	private static function btn( $do, $label, $class = 'button', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0"' . ( '' !== $confirm ? ' data-sidcraft-confirm="' . esc_attr( $confirm ) . '"' : '' ) . '>'; wp_nonce_field( 'sidcraft_rankboost_speed' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_speed"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	private static function days_select( $name, $val ) {
		echo '<select name="' . esc_attr( $name ) . '">';
		foreach ( Sidcraft_RankBoost_Speed::day_options() as $k => $l ) { echo '<option value="' . (int) $k . '"' . selected( (int) $val, $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select>';
	}

	private static function next_run( $hook ) {
		$t = wp_next_scheduled( $hook );
		if ( $t ) { echo '<br><span class="description">' . esc_html( sprintf( /* translators: %s: date and time */ __( 'Next run: %s', 'sidcraft-search-boost-suite' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $t ) ) ) . '</span>'; }
	}

	private static function check( $name, $label, $on, $help = '' ) {
		echo '<p><label><input type="checkbox" name="' . esc_attr( $name ) . '" value="1" ' . checked( (bool) $on, true, false ) . '> <strong>' . esc_html( $label ) . '</strong></label>' . ( '' !== $help ? '<br><span class="description" style="margin-left:24px;display:inline-block">' . esc_html( $help ) . '</span>' : '' ) . '</p>';
	}

	public static function render() {
		$sec = isset( $_GET['sec'] ) ? sanitize_key( wp_unslash( $_GET['sec'] ) ) : 'cache'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only screen switch.
		$secs = array( 'cache' => __( 'Cache & minify', 'sidcraft-search-boost-suite' ), 'database' => __( 'Database', 'sidcraft-search-boost-suite' ), 'tweaks' => __( 'Tweaks & loading', 'sidcraft-search-boost-suite' ), 'scripts' => __( 'Script manager', 'sidcraft-search-boost-suite' ), 'debug' => __( 'Performance & debug', 'sidcraft-search-boost-suite' ) );
		if ( ! isset( $secs[ $sec ] ) ) { $sec = 'cache'; }
		echo '<div style="margin:14px 0 18px;display:flex;flex-wrap:wrap;gap:8px">';
		foreach ( $secs as $k => $l ) { echo '<a class="button ' . ( $k === $sec ? 'button-primary' : 'button-secondary' ) . '" style="font-size:14px;padding:4px 18px;height:auto;line-height:2" href="' . esc_url( self::url( $k ) ) . '"' . ( $k === $sec ? ' aria-current="page"' : '' ) . '>' . esc_html( $l ) . '</a>'; }
		echo '</div>';
		call_user_func( array( __CLASS__, 'sec_' . $sec ) );
	}

	/* ------------------------------------------------------------- cache */

	private static function sec_cache() {
		$o = Sidcraft_RankBoost_Speed::all(); $d = Sidcraft_RankBoost_Cache::dir();
		list( $n, $b ) = '' === $d ? array( 0, 0 ) : Sidcraft_RankBoost_Speed::dir_stats( $d );
		$up = wp_get_upload_dir(); list( $mn, $mb ) = empty( $up['error'] ) ? Sidcraft_RankBoost_Speed::dir_stats( trailingslashit( $up['basedir'] ) . 'sidcraft-search-boost-suite/min' ) : array( 0, 0 );
		echo '<p>' . esc_html__( 'Keep a ready-made copy of every page for visitors who are not logged in, and shrink your HTML, CSS and JavaScript. All of this is off until you switch it on. It never touches your original files or content.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<div style="background:#fff;border:1px solid #c3c4c7;border-radius:6px;padding:12px 18px;margin:12px 0"><strong>' . esc_html( $o['cache'] ? __( 'Page cache is ON', 'sidcraft-search-boost-suite' ) : __( 'Page cache is off', 'sidcraft-search-boost-suite' ) ) . '</strong> · ' . esc_html( sprintf( /* translators: 1: number of pages, 2: size */ __( '%1$d pages stored (%2$s)', 'sidcraft-search-boost-suite' ), $n, size_format( $b, 1 ) ) ) . ' · ' . esc_html( sprintf( /* translators: 1: number of files, 2: size */ __( '%1$d minified files (%2$s)', 'sidcraft-search-boost-suite' ), $mn, size_format( $mb, 1 ) ) ) . '<br>';
		if ( ! Sidcraft_RankBoost_Cache::supported() ) { echo '<p style="color:#b32d2e"><strong>' . esc_html__( 'The page cache and HTML minify need WordPress 6.9 or newer. This site runs an older version, so they are switched off. Everything else on this tab still works.', 'sidcraft-search-boost-suite' ) . '</strong></p>'; }
		self::btn( 'clear_cache', __( 'Clear page cache', 'sidcraft-search-boost-suite' ), 'button button-primary' ); self::btn( 'preload', __( 'Preload now', 'sidcraft-search-boost-suite' ) ); self::btn( 'clear_min', __( 'Clear minified files', 'sidcraft-search-boost-suite' ) );
		echo '</div>';
		self::form_open( 'save_cache' );
		echo '<h2>' . esc_html__( 'Page cache', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::check( 'cache', __( 'Cache pages and posts', 'sidcraft-search-boost-suite' ), $o['cache'], __( 'Visitors who are not logged in get a saved copy of the page instead of waiting for WordPress to build it. The cache clears itself whenever you publish, edit, comment, or change a menu, widget, theme or plugin.', 'sidcraft-search-boost-suite' ) );
		echo '<p><label>' . esc_html__( 'Keep a page for', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="1" max="720" name="cache_hours" value="' . esc_attr( $o['cache_hours'] ) . '" style="width:70px"> ' . esc_html__( 'hours', 'sidcraft-search-boost-suite' ) . '</label></p>';
		echo '<p><label><strong>' . esc_html__( 'Clear the cache on a schedule', 'sidcraft-search-boost-suite' ) . '</strong> ';
		self::days_select( 'cache_days', $o['cache_days'] );
		echo '</label><br><span class="description">' . esc_html__( 'Empties the page cache automatically. 1 = every day at 12:01 AM (your site’s time zone). The cache also clears whenever you change content.', 'sidcraft-search-boost-suite' ) . '</span>';
		self::next_run( Sidcraft_RankBoost_Cache::CLEAR_HOOK );
		echo '</p>';
		self::check( 'cache_preload', __( 'Preload after clearing', 'sidcraft-search-boost-suite' ), $o['cache_preload'], __( 'Visits your newest pages in the background so the first real visitor already gets a fast page.', 'sidcraft-search-boost-suite' ) );
		echo '<p><label for="sbs-cx"><strong>' . esc_html__( 'Never cache addresses containing', 'sidcraft-search-boost-suite' ) . '</strong></label><br><textarea id="sbs-cx" name="cache_exclude" rows="3" cols="50" placeholder="/cart&#10;/checkout&#10;/my-account">' . esc_textarea( $o['cache_exclude'] ) . '</textarea><br><span class="description">' . esc_html__( 'One per line. Shopping carts, checkouts, account pages and anyone logged in or with a comment cookie are already skipped. Pages with a query string (?…) are never cached.', 'sidcraft-search-boost-suite' ) . '</span></p>';
		echo '<h2>' . esc_html__( 'Minify', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::check( 'min_html', __( 'Minify HTML', 'sidcraft-search-boost-suite' ), $o['min_html'], __( 'Removes comments and extra spaces from the page. Scripts, <pre> and text areas are left alone.', 'sidcraft-search-boost-suite' ) );
		self::check( 'min_css', __( 'Minify CSS files', 'sidcraft-search-boost-suite' ), $o['min_css'], __( 'Your theme’s and plugins’ stylesheets are served as smaller copies saved in the uploads folder. Files that are already .min are left alone.', 'sidcraft-search-boost-suite' ) );
		self::check( 'min_js', __( 'Minify JavaScript files', 'sidcraft-search-boost-suite' ), $o['min_js'], __( 'The same for scripts. If a script misbehaves, add its name below; the original is then used.', 'sidcraft-search-boost-suite' ) );
		echo '<p><label for="sbs-mx"><strong>' . esc_html__( 'Do not minify (script/style handle or part of the file address)', 'sidcraft-search-boost-suite' ) . '</strong></label><br><textarea id="sbs-mx" name="min_exclude" rows="3" cols="50" placeholder="jquery&#10;/plugins/my-slider/">' . esc_textarea( $o['min_exclude'] ) . '</textarea></p>';
		echo '<h2>' . esc_html__( 'Other speed-ups', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::check( 'no_emoji', __( 'Remove the emoji script', 'sidcraft-search-boost-suite' ), $o['no_emoji'], __( 'Saves a script and a style on every page. Emoji still show in modern browsers.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_embeds', __( 'Remove the embed script (wp-embed)', 'sidcraft-search-boost-suite' ), $o['no_embeds'], __( 'Only needed if other sites embed your posts as cards.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_dashicons', __( 'Do not load Dashicons for visitors', 'sidcraft-search-boost-suite' ), $o['no_dashicons'], __( 'The admin icon font is rarely needed on the public site. Untick if some icons disappear.', 'sidcraft-search-boost-suite' ) );
		echo '<p><label><strong>' . esc_html__( 'Heartbeat (the background check while you edit)', 'sidcraft-search-boost-suite' ) . '</strong> <select name="heartbeat">';
		foreach ( array( 'default' => __( 'WordPress default (every 15–60 s)', 'sidcraft-search-boost-suite' ), 'slow' => __( 'Every 2 minutes', 'sidcraft-search-boost-suite' ), 'off' => __( 'Off outside the editor', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $o['heartbeat'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select></label></p>';
		echo '<p><label><strong>' . esc_html__( 'Keep at most this many revisions per post', 'sidcraft-search-boost-suite' ) . '</strong> <input type="number" min="0" max="100" name="revisions_max" value="' . esc_attr( $o['revisions_max'] ) . '" style="width:70px"></label> <span class="description">' . esc_html__( '0 = WordPress default (unlimited).', 'sidcraft-search-boost-suite' ) . '</span></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		echo '<p class="description">' . esc_html__( 'Saving clears the cache and the minified files. If another caching plugin is active, use only one cache.', 'sidcraft-search-boost-suite' ) . '</p>';
	}


	/* ----------------------------------------------------- tweaks & loading */

	private static function area( $name, $label, $val, $ph = '', $help = '', $rows = 3 ) {
		echo '<p><label for="sbs-t-' . esc_attr( $name ) . '"><strong>' . esc_html( $label ) . '</strong></label><br><textarea id="sbs-t-' . esc_attr( $name ) . '" name="' . esc_attr( $name ) . '" rows="' . (int) $rows . '" cols="60" class="code" placeholder="' . esc_attr( $ph ) . '">' . esc_textarea( $val ) . '</textarea>' . ( '' !== $help ? '<br><span class="description">' . esc_html( $help ) . '</span>' : '' ) . '</p>';
	}

	private static function sec_scripts() { Sidcraft_RankBoost_ScriptManager::render(); }

	private static function sec_tweaks() {
		$o = Sidcraft_RankBoost_Tweaks::all(); $woo = class_exists( 'WooCommerce' );
		echo '<p>' . esc_html__( 'Small switches that remove things most sites never use, plus ways to load scripts later. Everything is off until you tick it. Saving clears the page cache. If something on your site looks wrong after a change, untick it again.', 'sidcraft-search-boost-suite' ) . '</p>';
		self::form_open( 'save_tweaks' );
		echo '<h2>' . esc_html__( 'Remove what you do not use', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::check( 'no_jqmigrate', __( 'Remove jQuery Migrate', 'sidcraft-search-boost-suite' ), $o['no_jqmigrate'], __( 'A compatibility script for very old plugins. Untick it if an old slider or form stops working.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_gfonts', __( 'Do not load Google Fonts', 'sidcraft-search-boost-suite' ), $o['no_gfonts'], __( 'Removes stylesheets and hints that point to fonts.googleapis.com and fonts.gstatic.com, so visitors’ browsers do not contact Google (a privacy and speed gain). Text then uses your fallback font.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_gmaps', __( 'Do not load the Google Maps API', 'sidcraft-search-boost-suite' ), $o['no_gmaps'], __( 'Only tick this if you do not show a map anywhere.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_globalstyles', __( 'Remove WordPress global styles', 'sidcraft-search-boost-suite' ), $o['no_globalstyles'], __( 'Drops the inline "global-styles" CSS. Do not tick this on a block (full-site editing) theme: it uses those styles.', 'sidcraft-search-boost-suite' ) );
		self::check( 'sep_blockstyles', __( 'Load block styles only for blocks used on the page', 'sidcraft-search-boost-suite' ), $o['sep_blockstyles'], __( 'Each block’s CSS is loaded only when that block appears, instead of one big file.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_pwmeter', __( 'Remove the password strength meter', 'sidcraft-search-boost-suite' ), $o['no_pwmeter'], __( 'Saves about 400 KB on pages that load it. Kept on account and checkout pages.', 'sidcraft-search-boost-suite' ) );
		self::check( 'blank_favicon', __( 'Blank favicon when you have none', 'sidcraft-search-boost-suite' ), $o['blank_favicon'], __( 'Stops browsers asking for a favicon.ico that does not exist (a wasted 404 request).', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_selfping', __( 'Stop self pingbacks', 'sidcraft-search-boost-suite' ), $o['no_selfping'], __( 'A post that links to another of your posts no longer pings itself.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_xmlrpc', __( 'Turn off XML-RPC', 'sidcraft-search-boost-suite' ), $o['no_xmlrpc'], __( 'Closes xmlrpc.php, a common target for password-guessing. Do not tick it if you publish through the WordPress mobile app, Jetpack or an old remote editor.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_feeds', __( 'Turn off the standard RSS feeds', 'sidcraft-search-boost-suite' ), $o['no_feeds'], __( 'Feed addresses (/feed/, comments feed, category feeds) send visitors to your home page. Your podcast feed is not touched.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_feed_links', __( 'Remove the feed links from the page head', 'sidcraft-search-boost-suite' ), $o['no_feed_links'], __( 'Keeps feeds working but stops advertising them in every page.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_rest_links', __( 'Remove the REST API links from the page head', 'sidcraft-search-boost-suite' ), $o['no_rest_links'], __( 'The API keeps working; it just is not advertised.', 'sidcraft-search-boost-suite' ) );
		self::check( 'rest_loggedout', __( 'REST API for logged-in users only', 'sidcraft-search-boost-suite' ), $o['rest_loggedout'], __( 'Visitors who are not logged in get an error from /wp-json/. Some plugins and headless sites need it public: list their route starts below.', 'sidcraft-search-boost-suite' ) );
		self::area( 'rest_allow', __( 'Still allow these REST routes for everyone (route starts)', 'sidcraft-search-boost-suite' ), $o['rest_allow'], "contact-form-7\nwc/store", __( 'One per line, for example contact-form-7 or wp/v2/posts.', 'sidcraft-search-boost-suite' ), 3 );
		self::check( 'no_comments', __( 'Turn off comments everywhere', 'sidcraft-search-boost-suite' ), $o['no_comments'], __( 'Comments and pingbacks are closed on every post type, the Comments menu and the admin-bar bubble are hidden. Existing comments are kept in the database, just not shown.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_comment_url', __( 'Remove the website field from the comment form', 'sidcraft-search-boost-suite' ), $o['no_comment_url'], __( 'Takes away the main target of comment spam links and removes the commenter link from names.', 'sidcraft-search-boost-suite' ) );
		self::check( 'no_revisions', __( 'Do not save revisions at all', 'sidcraft-search-boost-suite' ), $o['no_revisions'], __( 'Overrides the revision limit on the Cache & minify screen. You will not be able to roll a post back.', 'sidcraft-search-boost-suite' ) );
		echo '<p><label><strong>' . esc_html__( 'Autosave every', 'sidcraft-search-boost-suite' ) . '</strong> <input type="number" min="0" max="3600" step="10" name="autosave" value="' . esc_attr( (int) $o['autosave'] ) . '" style="width:80px"> ' . esc_html__( 'seconds', 'sidcraft-search-boost-suite' ) . '</label> <span class="description">' . esc_html__( '0 = WordPress default (60 seconds). Allowed 60 to 3600.', 'sidcraft-search-boost-suite' ) . '</span></p>';
		echo '<h2>' . esc_html__( 'WooCommerce', 'sidcraft-search-boost-suite' ) . '</h2>';
		if ( ! $woo ) { echo '<p class="description">' . esc_html__( 'WooCommerce is not active on this site, so these switches do nothing.', 'sidcraft-search-boost-suite' ) . '</p>'; }
		self::check( 'woo_frag', __( 'Turn off cart fragments', 'sidcraft-search-boost-suite' ), $o['woo_frag'], __( 'Stops the cart-count request that runs on every page. The mini-cart then updates only on cart and checkout pages.', 'sidcraft-search-boost-suite' ) );
		self::check( 'woo_scripts', __( 'Load WooCommerce scripts and styles only on shop pages', 'sidcraft-search-boost-suite' ), $o['woo_scripts'], __( 'Shop, product, cart, checkout and account pages keep everything; other pages stop loading it. Untick it if a product shortcode or block on a normal page loses its style.', 'sidcraft-search-boost-suite' ) );
		self::check( 'woo_widgets', __( 'Remove the WooCommerce widgets', 'sidcraft-search-boost-suite' ), $o['woo_widgets'], __( 'Tidies the Widgets screen if you never use them.', 'sidcraft-search-boost-suite' ) );
		self::check( 'woo_status', __( 'Remove the WooCommerce status box from the dashboard', 'sidcraft-search-boost-suite' ), $o['woo_status'], __( 'It runs slow queries each time the dashboard opens.', 'sidcraft-search-boost-suite' ) );
		echo '<h2>' . esc_html__( 'Load scripts later', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::check( 'defer_js', __( 'Defer JavaScript files', 'sidcraft-search-boost-suite' ), $o['defer_js'], __( 'Scripts download in the background and run after the page is read, so they stop blocking it. Test your site afterwards; use the box below for scripts that must not wait.', 'sidcraft-search-boost-suite' ) );
		self::check( 'defer_jquery', __( 'Also defer jQuery', 'sidcraft-search-boost-suite' ), $o['defer_jquery'], __( 'Only if nothing prints inline jQuery code in the page; otherwise leave unticked.', 'sidcraft-search-boost-suite' ) );
		self::area( 'defer_exclude', __( 'Do not defer (script handle or part of the file address)', 'sidcraft-search-boost-suite' ), $o['defer_exclude'], "jquery-core\n/plugins/my-slider/" );
		self::check( 'delay_js', __( 'Delay scripts until the visitor touches the page', 'sidcraft-search-boost-suite' ), $o['delay_js'], __( 'Scripts that match the list below (analytics, chat, pixels) wait for the first mouse move, key press, tap or scroll. Pages score better and load faster. Not applied to logged-in editors.', 'sidcraft-search-boost-suite' ) );
		self::area( 'delay_match', __( 'Delay a script when its address or code contains', 'sidcraft-search-boost-suite' ), $o['delay_match'], "gtag\nfbq(", __( 'One per line. Only matching scripts are delayed; everything else runs as usual.', 'sidcraft-search-boost-suite' ), 5 );
		echo '<p><label><strong>' . esc_html__( 'Run them anyway after', 'sidcraft-search-boost-suite' ) . '</strong> <input type="number" min="0" max="30" name="delay_timeout" value="' . esc_attr( (int) $o['delay_timeout'] ) . '" style="width:70px"> ' . esc_html__( 'seconds without interaction', 'sidcraft-search-boost-suite' ) . '</label> <span class="description">' . esc_html__( '0 = wait for the visitor (bots that never touch the page will not run them).', 'sidcraft-search-boost-suite' ) . '</span></p>';
		self::check( 'lazy_iframes', __( 'Lazy-load iframes (embeds, maps, videos)', 'sidcraft-search-boost-suite' ), $o['lazy_iframes'], __( 'Adds loading="lazy" to iframes in post content.', 'sidcraft-search-boost-suite' ) );
		self::check( 'lazy_video', __( 'Do not preload video files', 'sidcraft-search-boost-suite' ), $o['lazy_video'], __( 'Adds preload="none" to video tags so a video downloads only when played.', 'sidcraft-search-boost-suite' ) );
		echo '<h2>' . esc_html__( 'Resource hints and speculative loading', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::area( 'dns_prefetch', __( 'DNS prefetch (one address per line)', 'sidcraft-search-boost-suite' ), $o['dns_prefetch'], '//www.googletagmanager.com' );
		self::area( 'preconnect', __( 'Preconnect (add " crossorigin" at the end for fonts)', 'sidcraft-search-boost-suite' ), $o['preconnect'], "https://cdn.example.com\nhttps://fonts.example.com crossorigin" );
		self::area( 'preload', __( 'Preload these files (CSS, JS, fonts, images)', 'sidcraft-search-boost-suite' ), $o['preload'], "https://example.com/wp-content/themes/mine/font.woff2\nhttps://example.com/hero.webp", __( 'Full addresses, one per line. The type is taken from the file ending. Use sparingly: only files needed at the top of the page.', 'sidcraft-search-boost-suite' ) );
		echo '<p><label><strong>' . esc_html__( 'Speculative loading', 'sidcraft-search-boost-suite' ) . '</strong> <select name="spec">';
		foreach ( array( '' => __( 'WordPress default', 'sidcraft-search-boost-suite' ), 'prefetch' => __( 'Prefetch the next page', 'sidcraft-search-boost-suite' ), 'prerender' => __( 'Prerender the next page (fastest)', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $o['spec'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select> <select name="spec_eager">';
		foreach ( array( 'conservative' => __( 'on mouse-down', 'sidcraft-search-boost-suite' ), 'moderate' => __( 'on hover', 'sidcraft-search-boost-suite' ), 'eager' => __( 'as soon as links are seen', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { echo '<option value="' . esc_attr( $k ) . '"' . selected( $o['spec_eager'], $k, false ) . '>' . esc_html( $l ) . '</option>'; }
		echo '</select></label><br><span class="description">' . esc_html__( 'Needs WordPress 6.8 or newer and a Chrome-based browser. The browser opens the page a visitor is about to click before they click it.', 'sidcraft-search-boost-suite' ) . '</span></p>';
		echo '<h2>' . esc_html__( 'Login address', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<p><label><strong>' . esc_html( home_url( '/' ) ) . '</strong><input type="text" name="login_slug" value="' . esc_attr( $o['login_slug'] ) . '" placeholder="my-login" style="margin-left:4px;width:200px"></label><br><span class="description">' . esc_html__( 'Leave empty for the normal address. When set, wp-login.php shows a "not found" page to anyone not logged in, and you log in at the new address. Bookmark it before saving. If you lock yourself out, add define( \'SIDCRAFT_SBS_LOGIN_OFF\', true ); to wp-config.php, or rename this plugin’s folder over FTP.', 'sidcraft-search-boost-suite' ) . '</span></p>';
		echo '<h2>' . esc_html__( 'Your own code in the page', 'sidcraft-search-boost-suite' ) . '</h2>';
		if ( ! current_user_can( 'unfiltered_html' ) ) { echo '<p class="description">' . esc_html__( 'Your account is not allowed to edit raw code (the unfiltered_html capability), so these boxes keep what is saved.', 'sidcraft-search-boost-suite' ) . '</p>'; }
		self::area( 'code_head', __( 'In the head (before </head>)', 'sidcraft-search-boost-suite' ), $o['code_head'], '<script>…</script>', __( 'Verification tags, pixels, fonts. Not shown in the admin area.', 'sidcraft-search-boost-suite' ), 4 );
		self::area( 'code_body', __( 'After the opening <body>', 'sidcraft-search-boost-suite' ), $o['code_body'], '<noscript>…</noscript>', __( 'Needs a theme that calls wp_body_open().', 'sidcraft-search-boost-suite' ), 3 );
		self::area( 'code_footer', __( 'Before </body>', 'sidcraft-search-boost-suite' ), $o['code_footer'], '<script>…</script>', '', 4 );
		echo '<p><button class="button button-primary">' . esc_html__( 'Save', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
	}

	/* ---------------------------------------------------------- database */

	private static function sec_database() {
		global $wpdb; $o = Sidcraft_RankBoost_Speed::all(); $c = Sidcraft_RankBoost_DbClean::counts(); $items = Sidcraft_RankBoost_DbClean::items();
		self::backup_panel();
		echo '<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #2271b1;border-radius:4px;padding:6px 18px 10px;margin:0 0 18px;max-width:900px">';
		self::form_open( 'save_db' );
		echo '<h2 style="margin:10px 0">' . esc_html__( 'Database maintenance schedule', 'sidcraft-search-boost-suite' ) . '</h2><p><label><strong>' . esc_html__( 'Optimize the database', 'sidcraft-search-boost-suite' ) . '</strong> ';
		self::days_select( 'db_days', $o['db_days'] );
		echo '</label><br><span class="description">' . esc_html__( 'Cleans everything in the list below except embed caches, then compacts the tables. 1 = every day at 12:01 AM (your site’s time zone), up to every 180 days. Never = only when you press the button.', 'sidcraft-search-boost-suite' ) . '</span>';
		self::next_run( Sidcraft_RankBoost_DbClean::HOOK );
		echo '</p><p><label>' . esc_html__( 'When cleaning revisions, keep the newest', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="0" max="100" name="db_keep_rev" value="' . esc_attr( $o['db_keep_rev'] ) . '" style="width:70px"> ' . esc_html__( 'per post', 'sidcraft-search-boost-suite' ) . '</label></p><p><button class="button button-primary">' . esc_html__( 'Save schedule', 'sidcraft-search-boost-suite' ) . '</button></p></form></div>';
		echo '<p>' . esc_html__( 'Tick what you want to clean and press the button. Nothing is removed until you do. Make a backup first if your site is important.', 'sidcraft-search-boost-suite' ) . '</p>';
		self::form_open( 'db_run' );
		echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th style="width:30px"></th><th>' . esc_html__( 'Item', 'sidcraft-search-boost-suite' ) . '</th><th style="width:90px">' . esc_html__( 'Rows', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $items as $k => $it ) {
			echo '<tr><td><input type="checkbox" name="keys[]" value="' . esc_attr( $k ) . '"' . ( $c[ $k ] > 0 ? ' checked' : ' disabled' ) . '></td><td><strong>' . esc_html( $it[0] ) . '</strong><br><span class="description">' . esc_html( $it[1] ) . '</span></td><td>' . (int) $c[ $k ] . '</td></tr>';
		}
		echo '</tbody></table><p><button class="button button-primary" data-sidcraft-confirm="' . esc_attr__( 'Delete the ticked items permanently?', 'sidcraft-search-boost-suite' ) . '">' . esc_html__( 'Clean selected', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		self::leftovers_panel();
		echo '<h2>' . esc_html__( 'Tables', 'sidcraft-search-boost-suite' ) . '</h2>';
		if ( Sidcraft_RankBoost_DbClean::is_mysql() ) {
			$t = Sidcraft_RankBoost_DbClean::tables(); $tot = 0; $free = 0;
			echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th>' . esc_html__( 'Table', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Rows', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Size', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Wasted space', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( $t as $r ) { $sz = (int) $r['data'] + (int) $r['idx']; $tot += $sz; $free += (int) $r['free']; echo '<tr><td><code>' . esc_html( $r['name'] ) . '</code></td><td>' . esc_html( number_format_i18n( (int) $r['nrows'] ) ) . '</td><td>' . esc_html( size_format( $sz, 1 ) ) . '</td><td>' . esc_html( size_format( (int) $r['free'], 1 ) ) . '</td></tr>'; }
			echo '</tbody><tfoot><tr><th>' . esc_html__( 'Total', 'sidcraft-search-boost-suite' ) . '</th><th></th><th>' . esc_html( size_format( $tot, 1 ) ) . '</th><th>' . esc_html( size_format( $free, 1 ) ) . '</th></tr></tfoot></table><p>';
			self::btn( 'db_optimize', __( 'Optimize tables', 'sidcraft-search-boost-suite' ) ); echo '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Table sizes and Optimize are only shown for MySQL or MariaDB databases.', 'sidcraft-search-boost-suite' ) . '</p>';
		}
		list( $tot, $top ) = Sidcraft_RankBoost_DbClean::autoload();
		echo '<h2>' . esc_html__( 'Autoloaded options', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html( sprintf( /* translators: %s: size */ __( 'WordPress reads %s of options on every single page load. The biggest ones:', 'sidcraft-search-boost-suite' ), size_format( $tot, 1 ) ) ) . '</p>';
		echo '<table class="widefat striped" style="max-width:900px"><tbody>';
		foreach ( $top as $r ) { echo '<tr><td><code>' . esc_html( $r['name'] ) . '</code></td><td>' . esc_html( size_format( (int) $r['bytes'], 1 ) ) . '</td></tr>'; }
		echo '</tbody></table><p class="description">' . esc_html__( 'Names usually start with the plugin that owns them. If the plugin is gone, its leftover options can be removed with a tool such as WP-CLI; Search Boost Suite does not delete options for you.', 'sidcraft-search-boost-suite' ) . '</p>';
	}

	/** Backup: download the whole database as database.sql. */
	private static function backup_panel() {
		echo '<div style="background:#fff;border:1px solid #c3c4c7;border-left:4px solid #1a7f37;border-radius:4px;padding:6px 18px 12px;margin:0 0 18px;max-width:900px"><h2 style="margin:10px 0">' . esc_html__( 'Back up your database', 'sidcraft-search-boost-suite' ) . '</h2>';
		if ( ! Sidcraft_RankBoost_DbBackup::allowed() ) { echo '<p>' . esc_html__( 'Only a network super admin can download a database backup on a multisite network.', 'sidcraft-search-boost-suite' ) . '</p></div>'; return; }
		echo '<p>' . esc_html( sprintf( /* translators: %d: number of tables */ _n( 'Saves all %d table of this site (posts, pages, settings, users, orders and everything else) as one file, database.sql, that you can restore with phpMyAdmin (Import) or the mysql command.', 'Saves all %d tables of this site (posts, pages, settings, users, orders and everything else) as one file, database.sql, that you can restore with phpMyAdmin (Import) or the mysql command.', count( Sidcraft_RankBoost_DbBackup::tables() ), 'sidcraft-search-boost-suite' ), count( Sidcraft_RankBoost_DbBackup::tables() ) ) ) . '</p>';
		self::btn( 'db_backup', __( 'Download database.sql', 'sidcraft-search-boost-suite' ), 'button button-primary' );
		echo '<p class="description">' . esc_html__( 'The file is built while it downloads, in small pieces, so large databases do not run out of memory; a very large one may be cut short by your host\'s time limit, in which case use your host\'s own backup. The file contains password hashes and private data: keep it somewhere safe and never put it on a public web address.', 'sidcraft-search-boost-suite' ) . '</p></div>';
	}

	/** Tables of unknown owner, tables put aside, and clean-up by name: the tools for any plugin. */
	private static function lo_tables( $r ) {
		$row = function ( $t, $box = true ) { echo '<tr><td>' . ( $box ? '<input type="checkbox" name="lo_t[]" value="' . esc_attr( $t['name'] ) . '">' : '' ) . '</td><td><code>' . esc_html( $t['name'] ) . '</code>' . ( isset( $t['hint'] ) ? '<br><span class="description">' . esc_html__( 'Looks like a copy of a Sidcraft Search Boost Suite table under another prefix, probably from a cloned or renamed site. If that other site no longer exists, it is not needed.', 'sidcraft-search-boost-suite' ) . '</span>' : '' ) . ( isset( $t['orig'] ) ? '<br><span class="description">' . esc_html( sprintf( /* translators: %s: table name */ __( 'was %s', 'sidcraft-search-boost-suite' ), $t['orig'] ) ) . '</span>' : '' ) . '</td><td>' . esc_html( sprintf( /* translators: %s: number of rows */ __( '%s rows', 'sidcraft-search-boost-suite' ), number_format_i18n( $t['rows'] ) ) ) . '</td><td>' . esc_html( size_format( $t['bytes'], 1 ) ) . '</td></tr>'; };
		$acts = function ( array $a ) { foreach ( $a as $do => $l ) { echo '<button class="button' . ( 'lo_drop' === $do ? '' : '' ) . '" name="do" value="' . esc_attr( $do ) . '"' . ( 'lo_drop' === $do ? ' data-sidcraft-confirm="' . esc_attr__( 'Delete the ticked tables? A copy is saved first.', 'sidcraft-search-boost-suite' ) . '"' : '' ) . '>' . esc_html( $l ) . '</button> '; } };
		if ( ! empty( $r['other'] ) ) {
			echo '<h3>' . esc_html__( 'Other WordPress sites in this database', 'sidcraft-search-boost-suite' ) . '</h3><p class="description" style="max-width:900px">' . esc_html__( 'These table names start with the prefix of another WordPress install that shares this database (a copy, a staging site or an old install). They belong to that install, so they are not offered for removal here.', 'sidcraft-search-boost-suite' ) . '</p><ul>';
			foreach ( $r['other'] as $o ) { /* translators: 1: table prefix, 2: number of tables */ echo '<li><code>' . esc_html( $o['prefix'] ) . '</code> ' . esc_html( sprintf( _n( '(%d other table)', '(%d other tables)', (int) $o['tables'], 'sidcraft-search-boost-suite' ), (int) $o['tables'] ) ) . '</li>'; }
			echo '</ul>';
		}
		if ( ! empty( $r['in_use'] ) ) { echo '<p class="description">' . esc_html( sprintf( /* translators: %d: number of tables */ _n( '%d more table is in use by an installed plugin or theme and is not listed.', '%d more tables are in use by installed plugins or themes and are not listed.', (int) $r['in_use'], 'sidcraft-search-boost-suite' ), (int) $r['in_use'] ) ) . '</p>'; }
		if ( ! empty( $r['unchecked'] ) ) { echo '<p><em>' . esc_html__( 'The plugin files could not all be checked in time, so no tables of unknown owner are listed. Nothing is shown rather than risk a table that is still needed.', 'sidcraft-search-boost-suite' ) . '</em></p>'; }
		if ( ! empty( $r['unknown'] ) ) {
			echo '<h3>' . esc_html__( 'Tables of unknown owner', 'sidcraft-search-boost-suite' ) . '</h3><p class="description" style="max-width:900px">' . esc_html__( 'These do not belong to WordPress or to a plugin Search Boost Suite knows. Some may belong to a plugin that is still installed. Only tables that no installed plugin, must-use plugin or theme refers to are listed here. The safe way to deal with one: Suspend it (it is only renamed), use the site for a few days, and Restore it if anything breaks. Delete it when you are sure. Deleting saves a copy first.', 'sidcraft-search-boost-suite' ) . '</p>';
			self::form_open( 'lo_suspend' ); echo '<table class="widefat striped" style="max-width:900px"><tbody>'; foreach ( $r['unknown'] as $t ) { $row( $t ); } echo '</tbody></table><p>'; $acts( array( 'lo_suspend' => __( 'Suspend ticked (safe test)', 'sidcraft-search-boost-suite' ), 'lo_tdl' => __( 'Download ticked table', 'sidcraft-search-boost-suite' ), 'lo_drop' => __( 'Delete ticked', 'sidcraft-search-boost-suite' ) ) ); echo '</p></form>';
		}
		if ( ! empty( $r['suspended'] ) ) {
			echo '<h3>' . esc_html__( 'Suspended tables', 'sidcraft-search-boost-suite' ) . '</h3><p class="description" style="max-width:900px">' . esc_html__( 'Renamed so that nothing can use them. If the site works as before, delete them. If something broke, restore them.', 'sidcraft-search-boost-suite' ) . '</p>';
			self::form_open( 'lo_restore' ); echo '<table class="widefat striped" style="max-width:900px"><tbody>'; foreach ( $r['suspended'] as $t ) { $row( $t ); } echo '</tbody></table><p>'; $acts( array( 'lo_restore' => __( 'Restore ticked', 'sidcraft-search-boost-suite' ), 'lo_tdl' => __( 'Download ticked table', 'sidcraft-search-boost-suite' ), 'lo_drop' => __( 'Delete ticked', 'sidcraft-search-boost-suite' ) ) ); echo '</p></form>';
		}
	}

	/** Clean up any plugin by the name it uses in the database. */
	private static function lo_custom() {
		$c = Sidcraft_RankBoost_Leftovers::custom_last();
		echo '<h3>' . esc_html__( 'Clean up any plugin by name', 'sidcraft-search-boost-suite' ) . '</h3><p class="description" style="max-width:900px">' . esc_html__( 'For a plugin the scan does not know. Type the start of the names it uses in the database (look at the table names above, for example nextend2_ or smartslider), up to five, separated by spaces. You then see exactly what carries those names and choose what to remove. It refuses names that match WordPress itself or a plugin that is still installed.', 'sidcraft-search-boost-suite' ) . '</p>';
		self::form_open( 'lo_custom_scan' ); echo '<p><input type="text" name="lo_prefix" class="regular-text" maxlength="200" value="' . esc_attr( $c ? implode( ' ', $c['prefixes'] ) : '' ) . '" placeholder="nextend2_ smartslider"> <button class="button">' . esc_html__( 'Find', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		if ( ! $c ) { return; }
		if ( ! $c['tables'] && ! $c['options'] && ! $c['transients'] && ! $c['cron'] ) { echo '<p><strong>' . esc_html__( 'Nothing carries those names.', 'sidcraft-search-boost-suite' ) . '</strong></p>'; return; }
		self::form_open( 'lo_custom_clean' ); echo '<input type="hidden" name="lo_prefix" value="' . esc_attr( implode( ' ', $c['prefixes'] ) ) . '"><table class="widefat striped" style="max-width:900px"><tbody>';
		/* translators: 1: settings, 2: temporary entries, 3: scheduled tasks */
		echo '<tr><td colspan="4">' . esc_html( sprintf( __( '%1$d settings, %2$d temporary entries and %3$d scheduled tasks will be removed.', 'sidcraft-search-boost-suite' ), $c['options'], $c['transients'], count( $c['cron'] ) ) ) . ( $c['sample'] ? '<br><span class="description">' . wp_kses( '<code>' . implode( '</code>, <code>', array_map( 'esc_html', $c['sample'] ) ) . '</code>', array( 'code' => array() ) ) . '</span>' : '' ) . '</td></tr>';
		foreach ( $c['tables'] as $t ) { echo '<tr><td>' . ( empty( $t['used'] ) ? '<input type="checkbox" name="lo_t[]" value="' . esc_attr( $t['name'] ) . '">' : '' ) . '</td><td><code>' . esc_html( $t['name'] ) . '</code>' . ( empty( $t['used'] ) ? '' : '<br><span class="description">' . esc_html__( 'In use by an installed plugin or theme, so it cannot be removed here.', 'sidcraft-search-boost-suite' ) . '</span>' ) . '</td><td>' . esc_html( sprintf( /* translators: %s: number of rows */ __( '%s rows', 'sidcraft-search-boost-suite' ), number_format_i18n( $t['rows'] ) ) ) . '</td><td>' . esc_html( size_format( $t['bytes'], 1 ) ) . '</td></tr>'; }
		echo '</tbody></table><p class="description">' . esc_html__( 'Tick the tables to delete as well. Tables hold the plugin’s own data (for example sliders or orders), so they are not ticked for you.', 'sidcraft-search-boost-suite' ) . '</p><p><button class="button button-primary" data-sidcraft-confirm="' . esc_attr__( 'Remove what is listed and the ticked tables? A copy is saved first.', 'sidcraft-search-boost-suite' ) . '">' . esc_html__( 'Remove', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
	}

	/** Leftovers of deleted plugins. */
	private static function leftovers_panel() {
		$r = Sidcraft_RankBoost_Leftovers::last(); $saved = Sidcraft_RankBoost_DbBackup::saved();
		echo '<h2>' . esc_html__( 'Leftovers from deleted plugins', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<p style="max-width:900px">' . esc_html( sprintf( /* translators: %d: number of plugins */ __( 'When a plugin is deleted it often leaves settings, temporary data, scheduled tasks and sometimes whole tables behind. This scan recognises %d popular plugins and lists only those whose plugin folder is no longer on this site (a deactivated plugin that is still installed is never listed). Your posts, pages and their custom fields are never touched.', 'sidcraft-search-boost-suite' ), $r ? (int) $r['known'] : count( Sidcraft_RankBoost_Leftovers::signatures() ) ) ) . '</p>';
		self::btn( 'lo_scan', __( 'Scan the database', 'sidcraft-search-boost-suite' ), 'button button-primary' );
		if ( $r ) {
			echo '<span class="description">' . esc_html( sprintf( /* translators: %s: time ago */ __( 'Last scan: %s ago', 'sidcraft-search-boost-suite' ), human_time_diff( (int) $r['time'] ) ) ) . '</span>';
			if ( ! $r['plugins'] ) {
				echo '<p><strong>' . esc_html__( 'No leftovers from deleted plugins were found.', 'sidcraft-search-boost-suite' ) . '</strong></p>';
			} else {
				self::form_open( 'lo_clean' );
				echo '<table class="widefat striped" style="max-width:900px"><thead><tr><th style="width:30px"></th><th>' . esc_html__( 'Deleted plugin and what it left behind', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
				foreach ( $r['plugins'] as $id => $p ) {
					$bits = array();
					if ( $p['options'] ) { $bits[] = sprintf( /* translators: 1: number, 2: size */ _n( '%1$d setting (%2$s)', '%1$d settings (%2$s)', $p['options'], 'sidcraft-search-boost-suite' ), $p['options'], size_format( $p['bytes'], 1 ) ); }
					if ( $p['transients'] ) { $bits[] = sprintf( /* translators: %d: number */ _n( '%d temporary cache entry', '%d temporary cache entries', $p['transients'], 'sidcraft-search-boost-suite' ), $p['transients'] ); }
					if ( $p['cron'] ) { $bits[] = sprintf( /* translators: %d: number */ _n( '%d scheduled task', '%d scheduled tasks', $p['cron'], 'sidcraft-search-boost-suite' ), $p['cron'] ); }
					echo '<tr><td><input type="checkbox" name="lo_sig[]" value="' . esc_attr( $id ) . '" checked></td><td><strong>' . esc_html( $p['name'] ) . '</strong><br>' . esc_html( $bits ? implode( ' · ', $bits ) : __( 'Tables only', 'sidcraft-search-boost-suite' ) );
					if ( $p['sample'] ) { echo '<br><span class="description">' . wp_kses( '<code>' . implode( '</code>, <code>', array_map( 'esc_html', $p['sample'] ) ) . '</code>', array( 'code' => array() ) ) . ( $p['options'] > count( $p['sample'] ) ? ' …' : '' ) . '</span>'; }
					foreach ( $p['tables'] as $t ) {
						echo '<br><label><input type="checkbox" name="lo_tbl[]" value="' . esc_attr( $t['name'] ) . '"> ' . esc_html__( 'Also delete the table', 'sidcraft-search-boost-suite' ) . ' <code>' . esc_html( $t['name'] ) . '</code> <span class="description">(' . esc_html( sprintf( /* translators: 1: rows, 2: size */ __( '%1$s rows, %2$s: this is data the plugin stored, for example orders, entries or logs', 'sidcraft-search-boost-suite' ), number_format_i18n( $t['rows'] ), size_format( $t['bytes'], 1 ) ) ) . ')</span></label>';
					}
					echo '</td></tr>';
				}
				echo '</tbody></table><p><button class="button button-primary" data-sidcraft-confirm="' . esc_attr__( 'Remove the ticked leftovers? A copy is saved first, but tables you tick are deleted from the database.', 'sidcraft-search-boost-suite' ) . '">' . esc_html__( 'Clean up the ticked plugins', 'sidcraft-search-boost-suite' ) . '</button> <span class="description">' . esc_html__( 'Settings, temporary data and scheduled tasks are ticked. Tables are never ticked for you.', 'sidcraft-search-boost-suite' ) . '</span></p></form>';
			}
			self::lo_tables( $r );
		}
		self::lo_custom();
		if ( $saved ) {
			echo '<h3>' . esc_html__( 'Safety copies of earlier clean-ups', 'sidcraft-search-boost-suite' ) . '</h3><p class="description">' . esc_html__( 'Each clean-up saves what it removed in a private folder. To undo one, download it and import it with phpMyAdmin. Delete the copies when you no longer need them.', 'sidcraft-search-boost-suite' ) . '</p><table class="widefat striped" style="max-width:900px"><tbody>';
			foreach ( array_slice( $saved, 0, 10 ) as $f ) {
				echo '<tr><td>' . esc_html( wp_date( 'Y-m-d H:i', $f['time'] ) ) . '</td><td>' . esc_html( size_format( $f['size'], 1 ) ) . '</td><td>';
				foreach ( array( 'lo_dl' => __( 'Download', 'sidcraft-search-boost-suite' ), 'lo_del' => __( 'Delete', 'sidcraft-search-boost-suite' ) ) as $do => $label ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin-right:8px">'; wp_nonce_field( 'sidcraft_rankboost_speed' );
					echo '<input type="hidden" name="action" value="sidcraft_rankboost_speed"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><input type="hidden" name="file" value="' . esc_attr( $f['name'] ) . '"><button class="button button-small">' . esc_html( $label ) . '</button></form>';
				}
				echo '</td></tr>';
			}
			echo '</tbody></table>';
		}
	}

	/* ------------------------------------------------------------- debug */

	private static function sec_debug() {
		$o = Sidcraft_RankBoost_Speed::all(); $h = Sidcraft_RankBoost_Perf::health(); $col = array( 'ok' => '#1a7f37', 'warn' => '#bd5b00', 'bad' => '#b32d2e' );
		$bad = 0; $warn = 0; foreach ( $h as $r ) { if ( 'bad' === $r[2] ) { $bad++; } elseif ( 'warn' === $r[2] ) { $warn++; } }
		echo '<h2>' . esc_html__( 'Server and site health', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html( sprintf( /* translators: 1: number of problems, 2: number of suggestions */ __( '%1$d problems and %2$d suggestions found. Start with the red ones.', 'sidcraft-search-boost-suite' ), $bad, $warn ) ) . '</p>';
		echo '<table class="widefat striped" style="max-width:980px"><tbody>';
		foreach ( $h as $r ) { echo '<tr><td style="width:12px;color:' . esc_attr( $col[ $r[2] ] ) . '">●</td><td style="width:230px"><strong>' . esc_html( $r[0] ) . '</strong></td><td>' . esc_html( $r[1] ) . ( '' !== $r[3] ? '<br><span class="description">' . esc_html( $r[3] ) . '</span>' : '' ) . '</td></tr>'; }
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Speed test', 'sidcraft-search-boost-suite' ) . '</h2><p class="description">' . esc_html__( 'Loads your home page three times from the server itself and shows how long each took. The second visit shows the page cache at work.', 'sidcraft-search-boost-suite' ) . '</p>';
		self::btn( 'speed_test', __( 'Run speed test', 'sidcraft-search-boost-suite' ), 'button button-primary' );
		$t = get_transient( 'sidcraft_rankboost_speedtest' );
		if ( is_array( $t ) ) {
			echo '<table class="widefat striped" style="max-width:700px"><thead><tr><th></th><th>' . esc_html__( 'Time', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Size', 'sidcraft-search-boost-suite' ) . '</th><th></th></tr></thead><tbody>';
			foreach ( $t as $r ) { echo '<tr><td>' . esc_html( $r[0] ) . '</td><td>' . ( $r[1] ? esc_html( number_format_i18n( $r[1] ) . ' ms' ) : '–' ) . '</td><td>' . esc_html( $r[2] ? size_format( $r[2], 1 ) : '–' ) . '</td><td>' . esc_html( $r[3] ) . '</td></tr>'; }
			echo '</tbody></table>';
		}

		self::form_open( 'save_debug' );
		echo '<h2>' . esc_html__( 'Find slow pages', 'sidcraft-search-boost-suite' ) . '</h2>';
		self::check( 'profile', __( 'Measure every page load', 'sidcraft-search-boost-suite' ), $o['profile'], __( 'Shows load time, database queries and memory in the top admin bar (administrators only) and records pages slower than the limit below.', 'sidcraft-search-boost-suite' ) );
		echo '<p><label>' . esc_html__( 'Record pages slower than', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="200" max="60000" step="100" name="slow_ms" value="' . esc_attr( $o['slow_ms'] ) . '" style="width:90px"> ms</label> <button class="button">' . esc_html__( 'Save', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
		$sl = Sidcraft_RankBoost_Perf::slow_log();
		if ( $sl ) {
			echo '<table class="widefat striped" style="max-width:980px"><thead><tr><th>' . esc_html__( 'When', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Address', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Time', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Queries', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Memory', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			foreach ( array_slice( $sl, 0, 25 ) as $r ) { echo '<tr><td>' . esc_html( human_time_diff( (int) $r['t'] ) . ' ' . __( 'ago', 'sidcraft-search-boost-suite' ) ) . '</td><td style="word-break:break-all"><code>' . esc_html( $r['url'] ) . '</code> ' . ( 'admin' === $r['where'] ? '<em>(admin)</em>' : '' ) . '</td><td>' . esc_html( number_format_i18n( (int) $r['ms'] ) ) . ' ms</td><td>' . (int) $r['q'] . '</td><td>' . esc_html( size_format( (int) $r['mem'], 0 ) ) . '</td></tr>'; }
			echo '</tbody></table><p>'; self::btn( 'slow_clear', __( 'Clear this list', 'sidcraft-search-boost-suite' ) ); echo '</p>';
		}

		echo '<h2>' . esc_html__( 'Error log', 'sidcraft-search-boost-suite' ) . '</h2>';
		$lg = Sidcraft_RankBoost_Perf::read_log();
		if ( ! $lg['exists'] ) {
			echo '<p>' . esc_html__( 'There is no error log yet. To start recording PHP errors, add these lines to wp-config.php above the line that says “That’s all, stop editing!”, then reload this page after visiting your site:', 'sidcraft-search-boost-suite' ) . '</p><pre style="background:#f6f7f7;padding:10px;max-width:600px">define( \'WP_DEBUG\', true );' . "\n" . 'define( \'WP_DEBUG_LOG\', true );' . "\n" . 'define( \'WP_DEBUG_DISPLAY\', false );</pre><p class="description">' . esc_html__( 'Turn WP_DEBUG back off when you are done.', 'sidcraft-search-boost-suite' ) . '</p>';
		} else {
			echo '<p>' . esc_html( sprintf( /* translators: 1: file, 2: size */ __( 'Reading the end of %1$s (%2$s). Identical errors are grouped.', 'sidcraft-search-boost-suite' ), str_replace( ABSPATH, '', $lg['path'] ), size_format( $lg['size'], 1 ) ) ) . '</p>';
			if ( $lg['by'] ) { echo '<p><strong>' . esc_html__( 'Errors by source:', 'sidcraft-search-boost-suite' ) . '</strong> '; $p = array(); foreach ( $lg['by'] as $k => $v ) { $p[] = esc_html( $k ) . ' (' . (int) $v . ')'; } echo wp_kses( implode( ' · ', $p ), array() ) . '</p>'; }
			if ( $lg['groups'] ) {
				$lc = array( 'fatal' => '#b32d2e', 'warning' => '#bd5b00', 'deprecated' => '#646970', 'notice' => '#646970' );
				echo '<table class="widefat striped" style="max-width:1100px"><thead><tr><th style="width:80px">' . esc_html__( 'Level', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Message', 'sidcraft-search-boost-suite' ) . '</th><th style="width:60px">' . esc_html__( 'Times', 'sidcraft-search-boost-suite' ) . '</th><th style="width:170px">' . esc_html__( 'Last', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
				foreach ( $lg['groups'] as $g ) { echo '<tr><td style="color:' . esc_attr( $lc[ $g['lvl'] ] ) . ';font-weight:600">' . esc_html( $g['lvl'] ) . '</td><td style="word-break:break-word"><code style="font-size:12px">' . esc_html( mb_substr( $g['msg'], 0, 400 ) ) . '</code><br><span class="description">' . esc_html( $g['src'] ) . '</span></td><td>' . (int) $g['n'] . '</td><td>' . esc_html( $g['last'] ) . '</td></tr>'; }
				echo '</tbody></table>';
			} else { echo '<p>' . esc_html__( 'The log is empty. Nothing to fix.', 'sidcraft-search-boost-suite' ) . '</p>'; }
			self::btn( 'log_clear', __( 'Clear the error log', 'sidcraft-search-boost-suite' ), 'button', __( 'Empty the error log file?', 'sidcraft-search-boost-suite' ) );
		}
	}

	/* ----------------------------------------------------------- actions */

	public static function handle() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( 'sidcraft_rankboost_speed' );
		$do = isset( $_REQUEST['do'] ) ? sanitize_key( wp_unslash( $_REQUEST['do'] ) ) : '';
		$sec = 'cache'; $msg = '';
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- verified above by check_admin_referer().
		switch ( $do ) {
			case 'save_cache': Sidcraft_RankBoost_Speed::save( wp_unslash( $_POST ), 'cache' ); $msg = __( 'Saved. The cache was cleared.', 'sidcraft-search-boost-suite' ); break; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is sanitised in Speed::save().
			case 'save_tweaks': Sidcraft_RankBoost_Tweaks::save( wp_unslash( $_POST ) ); $sec = 'tweaks'; $msg = __( 'Saved. The cache was cleared.', 'sidcraft-search-boost-suite' ); break; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised key by key in save().
			case 'sm_testing': case 'sm_add': case 'sm_del': case 'sm_toggle': case 'sm_clear_seen': $sec = 'scripts'; $msg = Sidcraft_RankBoost_ScriptManager::handle( $do, wp_unslash( $_POST ) ); break; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised field by field in handle().
			case 'save_db': Sidcraft_RankBoost_Speed::save( wp_unslash( $_POST ), 'db' ); $sec = 'database'; $msg = __( 'Saved.', 'sidcraft-search-boost-suite' ); break; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			case 'save_debug': Sidcraft_RankBoost_Speed::save( wp_unslash( $_POST ), 'debug' ); $sec = 'debug'; $msg = __( 'Saved.', 'sidcraft-search-boost-suite' ); break; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
			case 'clear_cache': $n = Sidcraft_RankBoost_Cache::clear_all(); $msg = sprintf( /* translators: %d: number of files */ __( 'Page cache cleared (%d files).', 'sidcraft-search-boost-suite' ), $n ); break;
			case 'clear_everything': $n = Sidcraft_RankBoost_Cache::clear_all() + Sidcraft_RankBoost_Minify::clear(); $msg = sprintf( /* translators: %d: number of files */ __( 'Page cache and minified files cleared (%d files).', 'sidcraft-search-boost-suite' ), $n ); break;
			case 'sitemap_now': $msg = Sidcraft_RankBoost_Sitemap::generate_now(); break;
			case 'preload': wp_schedule_single_event( time() + 5, Sidcraft_RankBoost_Cache::HOOK, array( 0 ) ); $msg = __( 'Preloading has started in the background.', 'sidcraft-search-boost-suite' ); break;
			case 'clear_min': $n = Sidcraft_RankBoost_Minify::clear(); Sidcraft_RankBoost_Cache::clear_all(); $msg = sprintf( /* translators: %d: number of files */ __( 'Minified files removed (%d). They are made again when needed.', 'sidcraft-search-boost-suite' ), $n ); break;
			case 'db_run':
				$sec = 'database'; $keys = isset( $_POST['keys'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['keys'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by array_map.
				$res = Sidcraft_RankBoost_DbClean::run( $keys ); $items = Sidcraft_RankBoost_DbClean::items(); $p = array();
				foreach ( $res as $k => $n ) { $p[] = $items[ $k ][0] . ': ' . (int) $n; }
				$msg = $p ? __( 'Cleaned.', 'sidcraft-search-boost-suite' ) . ' ' . implode( ' · ', $p ) : __( 'Nothing was selected.', 'sidcraft-search-boost-suite' ); break;
			case 'db_backup': Sidcraft_RankBoost_DbBackup::download(); break; // Sends the file and exits.
			case 'lo_scan': $sec = 'database'; $r = Sidcraft_RankBoost_Leftovers::scan(); $msg = $r['plugins'] ? sprintf( /* translators: %d: number of plugins */ _n( 'Scan finished: leftovers from %d deleted plugin found.', 'Scan finished: leftovers from %d deleted plugins found.', count( $r['plugins'] ), 'sidcraft-search-boost-suite' ), count( $r['plugins'] ) ) : __( 'Scan finished: no leftovers from deleted plugins found.', 'sidcraft-search-boost-suite' ); break;
			case 'lo_clean':
				$sec = 'database';
				$ids = isset( $_POST['lo_sig'] ) ? array_map( 'sanitize_key', (array) wp_unslash( $_POST['lo_sig'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by array_map.
				$tb  = isset( $_POST['lo_tbl'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['lo_tbl'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by array_map, then checked against the fresh scan.
				$res = Sidcraft_RankBoost_Leftovers::cleanup( $ids, $tb );
				$msg = is_wp_error( $res ) ? $res->get_error_message() : sprintf( /* translators: 1: settings, 2: cache entries, 3: tasks, 4: tables */ __( 'Cleaned up: %1$d settings, %2$d temporary entries, %3$d scheduled tasks, %4$d tables. A copy of what was removed is saved under "Safety copies" below.', 'sidcraft-search-boost-suite' ), $res['options'], $res['transients'], $res['cron'], $res['tables'] ); break;
			case 'lo_suspend': case 'lo_restore': case 'lo_drop': case 'lo_tdl':
				$sec = 'database'; $tb = isset( $_POST['lo_t'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['lo_t'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by array_map, then checked against a fresh scan.
				if ( ! $tb ) { $msg = __( 'Tick at least one table.', 'sidcraft-search-boost-suite' ); break; }
				if ( 'lo_tdl' === $do ) { Sidcraft_RankBoost_Leftovers::send_table( $tb[0] ); }
				if ( 'lo_suspend' === $do ) { $n = Sidcraft_RankBoost_Leftovers::suspend( $tb ); /* translators: %d: number of tables */ $msg = sprintf( _n( '%d table suspended.', '%d tables suspended.', $n, 'sidcraft-search-boost-suite' ), $n ); break; }
				if ( 'lo_restore' === $do ) { /* translators: %d: number of tables */ $n = Sidcraft_RankBoost_Leftovers::restore( $tb ); $msg = sprintf( _n( '%d table restored.', '%d tables restored.', $n, 'sidcraft-search-boost-suite' ), $n ); break; }
				$res = Sidcraft_RankBoost_Leftovers::drop( $tb ); $msg = is_wp_error( $res ) ? $res->get_error_message() : sprintf( /* translators: %d: number of tables */ _n( '%d table deleted. A copy is saved under "Safety copies" below.', '%d tables deleted. A copy is saved under "Safety copies" below.', $res['tables'], 'sidcraft-search-boost-suite' ), $res['tables'] ); break;
			case 'lo_custom_scan':
				$sec = 'database'; list( $pf, $err ) = Sidcraft_RankBoost_Leftovers::custom_prefixes( isset( $_POST['lo_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['lo_prefix'] ) ) : '' );
				if ( $err ) { delete_transient( Sidcraft_RankBoost_Leftovers::CUSTOM ); $msg = $err; } else { Sidcraft_RankBoost_Leftovers::custom_scan( $pf ); $msg = __( 'Done. Check the list below before removing anything.', 'sidcraft-search-boost-suite' ); } break;
			case 'lo_custom_clean':
				$sec = 'database'; $tb = isset( $_POST['lo_t'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_POST['lo_t'] ) ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised by array_map, then checked against a fresh scan.
				$res = Sidcraft_RankBoost_Leftovers::custom_cleanup( isset( $_POST['lo_prefix'] ) ? sanitize_text_field( wp_unslash( $_POST['lo_prefix'] ) ) : '', $tb );
				$msg = is_wp_error( $res ) ? $res->get_error_message() : sprintf( /* translators: 1: settings, 2: cache entries, 3: tasks, 4: tables */ __( 'Cleaned up: %1$d settings, %2$d temporary entries, %3$d scheduled tasks, %4$d tables. A copy of what was removed is saved under "Safety copies" below.', 'sidcraft-search-boost-suite' ), $res['options'], $res['transients'], $res['cron'], $res['tables'] ); break;
			case 'lo_dl': $f = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : ''; Sidcraft_RankBoost_DbBackup::send_saved( $f ); break; // Sends the file and exits.
			case 'lo_del': $sec = 'database'; $f = isset( $_POST['file'] ) ? sanitize_text_field( wp_unslash( $_POST['file'] ) ) : ''; $msg = Sidcraft_RankBoost_DbBackup::delete_saved( $f ) ? __( 'Safety copy deleted.', 'sidcraft-search-boost-suite' ) : __( 'Could not delete that file.', 'sidcraft-search-boost-suite' ); break;
			case 'db_optimize': $sec = 'database'; $n = Sidcraft_RankBoost_DbClean::optimize(); $msg = sprintf( /* translators: %d: number of tables */ __( 'Optimized %d tables.', 'sidcraft-search-boost-suite' ), $n ); break;
			case 'speed_test': $sec = 'debug'; set_transient( 'sidcraft_rankboost_speedtest', Sidcraft_RankBoost_Perf::speed_test(), HOUR_IN_SECONDS ); $msg = __( 'Speed test finished.', 'sidcraft-search-boost-suite' ); break;
			case 'slow_clear': $sec = 'debug'; delete_option( Sidcraft_RankBoost_Perf::SLOW ); $msg = __( 'Cleared.', 'sidcraft-search-boost-suite' ); break;
			case 'log_clear': $sec = 'debug'; $msg = Sidcraft_RankBoost_Perf::clear_log() ? __( 'The error log was emptied.', 'sidcraft-search-boost-suite' ) : __( 'The error log could not be emptied (file permissions).', 'sidcraft-search-boost-suite' ); break;
		}
		// phpcs:enable WordPress.Security.NonceVerification.Missing
		if ( isset( $_GET['back'] ) && 'front' === sanitize_key( wp_unslash( $_GET['back'] ) ) ) { wp_safe_redirect( home_url( '/' ) ); exit; }
		if ( isset( $_GET['back'] ) && 'ref' === sanitize_key( wp_unslash( $_GET['back'] ) ) ) { // from the top admin bar: return to the page you were on, with the result.
			Sidcraft_RankBoost_Bar::remember( $msg );
			wp_safe_redirect( wp_get_referer() ? wp_get_referer() : admin_url() ); exit;
		}
		wp_safe_redirect( self::url( $sec, array( 'done' => rawurlencode( $msg ) ) ) );
		exit;
	}
}
