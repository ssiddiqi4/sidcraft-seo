<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Site-wide files and feeds: robots.txt editor with per-AI-crawler rules (consistent with BotVanguard), llms.txt, a guarded
 * .htaccess block, RSS feed controls, and the options for the extra sitemaps (news, video, all images).
 */
class Sidcraft_RankBoost_Files {
	const OPTION = 'sidcraft_rankboost_files';
	const MARK   = 'Sidcraft Search Boost Suite';

	public static function defaults() {
		return array(
			'news_on' => 0, 'news_name' => '', 'news_types' => 'post', 'video_on' => 1, 'images_all' => 1,
			'robots_mode' => 'auto', 'robots_text' => '', 'ai' => array(),
			'llms_on' => 0, 'llms_intro' => '', 'llms_pages' => '', 'llms_posts' => 10, 'llms_file' => 0,
			'feed_credit' => 0, 'feed_thumb' => 0, 'feed_noindex' => 1, 'feed_comments_off' => 0, 'feed_archives_off' => 0, 'feed_delay' => 0,
			'ht_gzip' => 0, 'ht_cache' => 0,
		);
	}

	public static function all() { $o = get_option( self::OPTION, array() ); $o = is_array( $o ) ? $o : array(); return wp_parse_args( $o, self::defaults() ); }
	public static function get( $k ) { $a = self::all(); return $a[ $k ] ?? null; }
	public static function on( $k ) { return (bool) self::get( $k ); }

	/** AI crawlers: slug => array( user agent, label, group ). */
	public static function ai_bots() {
		return array(
			'GPTBot' => array( 'GPTBot', 'OpenAI GPTBot (training)', 'training' ), 'OAI-SearchBot' => array( 'OAI-SearchBot', 'OpenAI search (ChatGPT search)', 'search' ), 'ChatGPT-User' => array( 'ChatGPT-User', 'ChatGPT browsing for a user', 'user' ),
			'ClaudeBot' => array( 'ClaudeBot', 'Anthropic ClaudeBot (training)', 'training' ), 'Claude-SearchBot' => array( 'Claude-SearchBot', 'Anthropic search', 'search' ), 'Claude-User' => array( 'Claude-User', 'Claude browsing for a user', 'user' ), 'anthropic-ai' => array( 'anthropic-ai', 'Anthropic (older name)', 'training' ),
			'PerplexityBot' => array( 'PerplexityBot', 'Perplexity search index', 'search' ), 'Perplexity-User' => array( 'Perplexity-User', 'Perplexity browsing for a user', 'user' ),
			'Google-Extended' => array( 'Google-Extended', 'Google Gemini training', 'training' ), 'Applebot-Extended' => array( 'Applebot-Extended', 'Apple Intelligence training', 'training' ), 'Meta-ExternalAgent' => array( 'meta-externalagent', 'Meta AI training', 'training' ),
			'CCBot' => array( 'CCBot', 'Common Crawl (used to train many models)', 'training' ), 'Bytespider' => array( 'Bytespider', 'ByteDance', 'training' ), 'Amazonbot' => array( 'Amazonbot', 'Amazon', 'training' ), 'cohere-ai' => array( 'cohere-ai', 'Cohere', 'training' ), 'DuckAssistBot' => array( 'DuckAssistBot', 'DuckDuckGo AI answers', 'search' ), 'MistralAI-User' => array( 'MistralAI-User', 'Mistral browsing for a user', 'user' ), 'Diffbot' => array( 'Diffbot', 'Diffbot', 'training' ),
		);
	}

	public static function sanitize( $in ) {
		$in = is_array( $in ) ? $in : array(); $old = self::all(); $d = self::defaults(); $o = array();
		foreach ( array( 'news_on', 'video_on', 'images_all', 'llms_on', 'llms_file', 'feed_credit', 'feed_thumb', 'feed_noindex', 'feed_comments_off', 'feed_archives_off', 'ht_gzip', 'ht_cache' ) as $k ) { $o[ $k ] = empty( $in[ $k ] ) ? 0 : 1; }
		$o['news_name'] = sanitize_text_field( (string) ( $in['news_name'] ?? '' ) );
		$types = array_filter( array_map( 'sanitize_key', explode( ',', (string) ( $in['news_types'] ?? 'post' ) ) ), 'post_type_exists' ); $o['news_types'] = $types ? implode( ',', $types ) : 'post';
		$o['robots_mode'] = 'custom' === ( $in['robots_mode'] ?? 'auto' ) ? 'custom' : 'auto';
		$txt = trim( str_replace( "\r", '', wp_strip_all_tags( (string) ( $in['robots_text'] ?? '' ) ) ) ); $txt = substr( $txt, 0, 20000 ); $o['robots_text'] = $txt;
		if ( 'custom' === $o['robots_mode'] && preg_match( '/^User-agent:\s*\*\s*\n(?:[^\n]*\n)*?Disallow:\s*\/\s*$/mi', $txt ) && get_option( 'blog_public' ) ) {
			$o['robots_text'] = $old['robots_text']; $o['robots_mode'] = $old['robots_mode'];
			add_settings_error( 'sidcraft_rankboost_files', 'robots', __( 'Not saved: this robots.txt would block every search engine from the whole site (Disallow: /). Remove that line, or use the WordPress setting to discourage search engines.', 'sidcraft-search-boost-suite' ), 'error' );
		}
		$o['ai'] = array(); foreach ( self::ai_bots() as $k => $b ) { $m = $in['ai'][ $k ] ?? 'default'; if ( in_array( $m, array( 'allow', 'block' ), true ) ) { $o['ai'][ $k ] = $m; } }
		$o['llms_intro'] = sanitize_textarea_field( (string) ( $in['llms_intro'] ?? '' ) );
		$lp = array(); foreach ( preg_split( '/\R/', (string) ( $in['llms_pages'] ?? '' ) ) as $l ) { $l = trim( $l ); if ( '' !== $l && count( $lp ) < 40 ) { $lp[] = ctype_digit( $l ) ? $l : esc_url_raw( $l ); } } $o['llms_pages'] = implode( "\n", array_filter( $lp ) );
		$o['llms_posts'] = max( 0, min( 50, (int) ( $in['llms_posts'] ?? 10 ) ) );
		$o['feed_delay'] = max( 0, min( 1440, (int) ( $in['feed_delay'] ?? 0 ) ) );
		return $o;
	}

	public static function init() {
		add_filter( 'robots_txt', array( __CLASS__, 'robots' ), 30, 2 );
		add_action( 'template_redirect', array( __CLASS__, 'serve_llms' ), 0 );
		add_action( 'update_option_' . self::OPTION, array( __CLASS__, 'saved' ) );
		foreach ( array( 'save_post', 'deleted_post', 'wp_update_nav_menu' ) as $h ) { add_action( $h, array( __CLASS__, 'bust_llms' ) ); }
		self::feeds();
		if ( is_admin() ) { add_action( 'admin_post_sidcraft_rankboost_files', array( __CLASS__, 'action' ) ); add_action( 'admin_init', array( __CLASS__, 'migrate_storage' ) ); }
	}

	public static function saved() { delete_transient( 'sidcraft_rankboost_llms' ); if ( class_exists( 'Sidcraft_RankBoost_Sitemap' ) ) { Sidcraft_RankBoost_Sitemap::bump(); } }
	public static function bust_llms() { delete_transient( 'sidcraft_rankboost_llms' ); }

	/* ---------- robots.txt ---------- */

	public static function wp_default() { return "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n"; }

	public static function compose( $output, $public ) {
		if ( ! $public ) { return $output; }
		$s = self::all(); $out = $output;
		if ( 'custom' === $s['robots_mode'] && '' !== trim( $s['robots_text'] ) ) { $out = trim( $s['robots_text'] ) . "\n"; if ( false === stripos( $out, 'Sitemap:' ) && class_exists( 'Sidcraft_RankBoost_Sitemap' ) && ( $u = Sidcraft_RankBoost_Sitemap::index_url() ) ) { $out .= "\nSitemap: " . $u . "\n"; } }
		$rules = '';
		foreach ( self::ai_bots() as $k => $b ) {
			$m = $s['ai'][ $k ] ?? 'default'; if ( 'default' === $m ) { continue; }
			if ( preg_match( '/^User-agent:\s*' . preg_quote( $b[0], '/' ) . '\s*$/mi', $out ) ) { continue; } // the owner already wrote rules for it.
			$rules .= "User-agent: {$b[0]}\n" . ( 'block' === $m ? "Disallow: /\n" : "Allow: /\n" ) . "\n";
		}
		if ( '' !== $rules ) {
			$i = stripos( $out, 'Sitemap:' );
			$out = false === $i ? rtrim( $out ) . "\n\n" . rtrim( $rules ) . "\n" : rtrim( substr( $out, 0, $i ) ) . "\n\n" . rtrim( $rules ) . "\n\n" . substr( $out, $i );
		}
		return $out;
	}

	public static function robots( $output, $public ) { return self::compose( $output, $public ); }

	/** Copy the AI choice made in BotVanguard (allow or block AI assistants) into the robots.txt rules. */
	public static function sync_botvanguard() {
		if ( ! class_exists( 'Botvanguard_Settings' ) ) { return false; }
		$allow = ! empty( Botvanguard_Settings::get( 'allow' )['ai'] ); $s = self::all(); $s['ai'] = array();
		foreach ( self::ai_bots() as $k => $b ) { $s['ai'][ $k ] = $allow ? 'allow' : 'block'; }
		update_option( self::OPTION, $s ); return $allow ? 'allow' : 'block';
	}

	/* ---------- llms.txt ---------- */

	public static function llms_text() {
		$hit = get_transient( 'sidcraft_rankboost_llms' ); if ( is_string( $hit ) && '' !== $hit ) { return $hit; }
		$s = self::all(); $name = Sidcraft_RankBoost_Meta::site_name(); $tag = trim( wp_strip_all_tags( get_bloginfo( 'description' ) ) );
		$one = function ( $p ) { $d = Sidcraft_RankBoost_Util::truncate( Sidcraft_RankBoost_Meta::description_for_post( $p ), 160 ); return '- [' . str_replace( array( '[', ']' ), '', wp_strip_all_tags( get_the_title( $p ) ) ) . '](' . get_permalink( $p ) . ')' . ( '' !== $d ? ': ' . $d : '' ); };
		$t = '# ' . $name . "\n\n"; if ( '' !== $tag ) { $t .= '> ' . $tag . "\n\n"; }
		if ( '' !== trim( $s['llms_intro'] ) ) { $t .= trim( $s['llms_intro'] ) . "\n\n"; }
		$ids = array();
		foreach ( preg_split( '/\R/', (string) $s['llms_pages'] ) as $l ) { $l = trim( $l ); if ( '' === $l ) { continue; } $id = ctype_digit( $l ) ? (int) $l : url_to_postid( $l ); if ( $id ) { $ids[] = $id; } }
		if ( ! $ids ) { // no list given: the pages in the main menu.
			$locs = get_nav_menu_locations(); $mid = $locs ? reset( $locs ) : 0;
			if ( $mid ) { foreach ( (array) wp_get_nav_menu_items( $mid ) as $mi ) { if ( 'post_type' === $mi->type && $mi->object_id ) { $ids[] = (int) $mi->object_id; } } }
		}
		$lines = array(); foreach ( array_slice( array_unique( $ids ), 0, 25 ) as $id ) { $p = get_post( $id ); if ( $p && 'publish' === $p->post_status && '1' !== (string) get_post_meta( $id, '_sidcraft_rankboost_noindex', true ) ) { $lines[] = $one( $p ); } }
		if ( $lines ) { $t .= "## Key pages\n\n" . implode( "\n", $lines ) . "\n\n"; }
		if ( (int) $s['llms_posts'] > 0 ) {
			$posts = get_posts( array( 'numberposts' => (int) $s['llms_posts'], 'post_status' => 'publish', 'post_type' => 'post', 'no_found_rows' => true, 'orderby' => 'date', 'order' => 'DESC', 'has_password' => false ) );
			$pl = array(); foreach ( $posts as $p ) { if ( '1' !== (string) get_post_meta( $p->ID, '_sidcraft_rankboost_noindex', true ) ) { $pl[] = $one( $p ); } }
			if ( $pl ) { $t .= "## Latest articles\n\n" . implode( "\n", $pl ) . "\n\n"; }
		}
		$idx = class_exists( 'Sidcraft_RankBoost_Sitemap' ) ? Sidcraft_RankBoost_Sitemap::index_url() : ''; if ( $idx ) { $t .= "## Optional\n\n- [Sitemap](" . $idx . ")\n"; }
		set_transient( 'sidcraft_rankboost_llms', $t, 12 * HOUR_IN_SECONDS );
		return $t;
	}

	/* ---------- copies of .htaccess and llms.txt, kept in the database ---------- */

	const COPIES = 'sidcraft_rankboost_file_copies';

	public static function copies() { $c = get_option( self::COPIES, array() ); return is_array( $c ) ? $c : array(); }

	/** Keep the text of a file before it is changed (the newest five of each kind). False when it could not be saved. */
	public static function save_copy( $kind, $text, $time = 0 ) {
		$all  = self::copies();
		$all[] = array( 'id' => bin2hex( random_bytes( 8 ) ), 'kind' => $kind, 'time' => $time ? (int) $time : time(), 'text' => (string) $text );
		usort( $all, static function ( $a, $b ) { return $b['time'] <=> $a['time']; } );
		$n = array(); $keep = array();
		foreach ( $all as $c ) { $n[ $c['kind'] ] = ( $n[ $c['kind'] ] ?? 0 ) + 1; if ( $n[ $c['kind'] ] <= 5 ) { $keep[] = $c; } }
		return update_option( self::COPIES, $keep, false );
	}

	/**
	 * Older versions kept copies as .php files in the uploads folder. Move their text into the database and delete them,
	 * along with the other .php files this plugin once put there.
	 */
	public static function migrate_storage() {
		if ( '1' === get_option( 'sidcraft_rankboost_storage', '' ) ) { return; }
		$up = wp_get_upload_dir();
		if ( ! empty( $up['error'] ) ) { return; }
		$base = trailingslashit( $up['basedir'] ) . 'sidcraft-search-boost-suite/';
		$done = true;
		foreach ( array( $base, $base . 'private/' ) as $dir ) {
			foreach ( (array) glob( $dir . '*.bak.php' ) as $f ) {
				if ( ! preg_match( '/^(htaccess|llms)-(\d{8}-\d{6})\.bak\.php$/', basename( $f ), $m ) ) { continue; }
				$text = (string) preg_replace( '/^<\?php exit; \?>\R/', '', (string) file_get_contents( $f ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own copy.
				$d    = DateTime::createFromFormat( 'Ymd-His', $m[2], new DateTimeZone( 'UTC' ) );
				if ( self::save_copy( $m[1], $text, $d ? $d->getTimestamp() : 0 ) ) { wp_delete_file( $f ); } else { $done = false; }
			}
		}
		// The "deny all" file of older versions also blocked the public minified files.
		if ( is_file( $base . '.htaccess' ) && "Deny from all\n" === (string) file_get_contents( $base . '.htaccess' ) ) { wp_delete_file( $base . '.htaccess' ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own two-line file.
		foreach ( array( $base, $base . 'private/', $base . 'backups/', trailingslashit( $up['basedir'] ) . 'sidcraft-social/' ) as $dir ) {
			if ( is_file( $dir . 'index.php' ) ) { wp_delete_file( $dir . 'index.php' ); Sidcraft_RankBoost_Util::index_file( $dir ); }
		}
		if ( is_dir( $base . 'private' ) && ! (array) glob( $base . 'private/*.bak.php' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
			global $wp_filesystem;
			if ( $wp_filesystem ) { $wp_filesystem->delete( $base . 'private', true ); }
		}
		if ( ! Sidcraft_RankBoost_DbBackup::convert_old_copies() ) { $done = false; }
		if ( $done ) { update_option( 'sidcraft_rankboost_storage', '1', true ); }
	}

	const LLMS_MARK = '<!-- written by sidcraft-search-boost-suite -->';

	public static function llms_path() { require_once ABSPATH . 'wp-admin/includes/file.php'; return trailingslashit( get_home_path() ) . 'llms.txt'; }

	/**
	 * Write llms.txt as a real file in the site folder. A file that this plugin did not write is never touched unless the owner
	 * has explicitly asked to replace it, and then a copy is kept first. Returns array( written (bool), message ).
	 */
	public static function write_llms_file( $replace = false ) {
		$f = self::llms_path();
		delete_transient( 'sidcraft_rankboost_llms' );
		if ( file_exists( $f ) ) {
			$cur = (string) file_get_contents( $f ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our own check of a local file.
			if ( false === strpos( $cur, self::LLMS_MARK ) ) {
				if ( ! $replace ) { return array( false, __( 'A file named llms.txt already exists in the site folder and was not written by this plugin, so it was left alone. Tick “Replace it” if you want it replaced; a copy is kept first.', 'sidcraft-search-boost-suite' ) ); }
				if ( ! self::save_copy( 'llms', $cur ) ) { return array( false, __( 'The existing llms.txt could not be copied first, so it was left alone.', 'sidcraft-search-boost-suite' ) ); }
			}
		} elseif ( ! wp_is_writable( dirname( $f ) ) ) {
			return array( false, __( 'The site folder is not writable. llms.txt is still served automatically.', 'sidcraft-search-boost-suite' ) );
		}
		if ( false === file_put_contents( $f, rtrim( self::llms_text() ) . "\n\n" . self::LLMS_MARK . "\n" ) ) { return array( false, __( 'The site folder is not writable. llms.txt is still served automatically.', 'sidcraft-search-boost-suite' ) ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- a public text file in the site folder, written only on request.
		return array( true, __( 'llms.txt written to the site folder.', 'sidcraft-search-boost-suite' ) );
	}

	public static function serve_llms() {
		if ( ! self::on( 'llms_on' ) ) { return; }
		$path = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ), PHP_URL_PATH ) : '';
		$home = rtrim( (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH ), '/' );
		if ( substr( $path, strlen( $home ) ) !== '/llms.txt' ) { return; }
		status_header( 200 ); header( 'Content-Type: text/plain; charset=utf-8' ); header( 'X-Robots-Tag: noindex' ); header( 'Cache-Control: public, max-age=3600' );
		echo self::llms_text(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text file.
		exit;
	}

	/* ---------- .htaccess (only our own marked block, with an automatic undo) ---------- */

	public static function ht_path() { require_once ABSPATH . 'wp-admin/includes/file.php'; return trailingslashit( get_home_path() ) . '.htaccess'; }
	public static function ht_supported() { global $is_apache, $is_litespeed; return ( ! empty( $is_apache ) || ! empty( $is_litespeed ) ) && wp_is_writable( self::ht_path() ); }

	public static function ht_lines() {
		$s = self::all(); $l = array();
		if ( $s['ht_gzip'] ) { $l = array_merge( $l, array( '<IfModule mod_deflate.c>', 'AddOutputFilterByType DEFLATE text/html text/plain text/css text/xml application/javascript application/json application/xml image/svg+xml', '</IfModule>' ) ); }
		if ( $s['ht_cache'] ) { $l = array_merge( $l, array( '<IfModule mod_expires.c>', 'ExpiresActive On', 'ExpiresByType image/jpeg "access plus 1 year"', 'ExpiresByType image/png "access plus 1 year"', 'ExpiresByType image/webp "access plus 1 year"', 'ExpiresByType image/avif "access plus 1 year"', 'ExpiresByType image/svg+xml "access plus 1 month"', 'ExpiresByType text/css "access plus 1 month"', 'ExpiresByType application/javascript "access plus 1 month"', 'ExpiresByType font/woff2 "access plus 1 year"', '</IfModule>' ) ); }
		return $l;
	}

	/** Write the block, test that the site still answers, undo it if not. Returns '' or an error text. */
	public static function ht_apply( $remove = false ) {
		if ( ! self::ht_supported() ) { return __( 'This server does not use .htaccess or the file cannot be written.', 'sidcraft-search-boost-suite' ); }
		require_once ABSPATH . 'wp-admin/includes/misc.php';
		$file = self::ht_path(); $before = (string) file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- our backup of a local file.
		if ( ! self::save_copy( 'htaccess', $before ) ) { return __( 'A copy of .htaccess could not be saved first, so nothing was changed.', 'sidcraft-search-boost-suite' ); }
		$lines = $remove ? array() : self::ht_lines();
		if ( ! insert_with_markers( $file, self::MARK, $lines ) ) { return __( 'The .htaccess file could not be written.', 'sidcraft-search-boost-suite' ); }
		if ( $lines ) {
			$r = wp_remote_get( add_query_arg( 'sbs_ht', time(), home_url( '/' ) ), array( 'timeout' => 10, 'redirection' => 0, 'sslverify' => false, 'headers' => array( 'Cache-Control' => 'no-cache' ) ) );
			$ok = ! is_wp_error( $r ) && (int) wp_remote_retrieve_response_code( $r ) > 0 && (int) wp_remote_retrieve_response_code( $r ) < 500;
			if ( ! apply_filters( 'sidcraft_rankboost_ht_check', $ok ) ) { file_put_contents( $file, $before ); return __( 'The site stopped answering with these lines, so the previous .htaccess was put back. Nothing was changed.', 'sidcraft-search-boost-suite' ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
		return '';
	}

	/* ---------- RSS feeds ---------- */

	private static function feeds() {
		$s = self::all();
		if ( $s['feed_credit'] || $s['feed_thumb'] ) { add_filter( 'the_content_feed', array( __CLASS__, 'feed_content' ), 20 ); add_filter( 'the_excerpt_rss', array( __CLASS__, 'feed_content' ), 20 ); }
		if ( $s['feed_noindex'] ) { add_action( 'template_redirect', function () { if ( is_feed() && ! headers_sent() ) { header( 'X-Robots-Tag: noindex, follow', true ); } }, 1 ); }
		if ( $s['feed_comments_off'] || $s['feed_archives_off'] ) { add_action( 'template_redirect', array( __CLASS__, 'feed_redirect' ), 0 ); remove_action( 'wp_head', 'feed_links_extra', 3 ); }
		if ( (int) $s['feed_delay'] > 0 ) { add_filter( 'posts_where', array( __CLASS__, 'feed_delay' ), 10, 2 ); }
	}

	public static function feed_content( $c ) {
		$s = self::all(); $p = get_post(); if ( ! $p ) { return $c; }
		if ( $s['feed_thumb'] && has_post_thumbnail( $p ) && false === strpos( $c, '<img' ) ) { $c = '<p>' . get_the_post_thumbnail( $p, 'large' ) . '</p>' . $c; }
		if ( $s['feed_credit'] ) { /* translators: 1: link to the post 2: link to the site */ $c .= '<p>' . sprintf( __( 'The post %1$s appeared first on %2$s.', 'sidcraft-search-boost-suite' ), '<a href="' . esc_url( get_permalink( $p ) ) . '">' . esc_html( get_the_title( $p ) ) . '</a>', '<a href="' . esc_url( home_url( '/' ) ) . '">' . esc_html( Sidcraft_RankBoost_Meta::site_name() ) . '</a>' ) . '</p>'; }
		return $c;
	}

	public static function feed_redirect() {
		if ( ! is_feed() ) { return; }
		$s = self::all(); $to = '';
		if ( $s['feed_comments_off'] && is_comment_feed() ) { $to = is_singular() ? get_permalink( get_queried_object_id() ) : home_url( '/' ); }
		elseif ( $s['feed_archives_off'] && ( is_category() || is_tag() || is_tax() ) ) { $to = (string) get_term_link( get_queried_object() ); }
		elseif ( $s['feed_archives_off'] && is_author() ) { $to = get_author_posts_url( get_queried_object_id() ); }
		elseif ( $s['feed_archives_off'] && ( is_search() || is_post_type_archive() ) ) { $to = home_url( '/' ); }
		if ( '' !== $to && ! is_wp_error( $to ) ) { wp_safe_redirect( $to, 301 ); exit; }
	}

	public static function feed_delay( $where, $q ) {
		if ( ! $q->is_feed() || ! $q->is_main_query() ) { return $where; }
		global $wpdb; return $where . $wpdb->prepare( " AND {$wpdb->posts}.post_date_gmt <= %s", gmdate( 'Y-m-d H:i:s', time() - (int) self::get( 'feed_delay' ) * MINUTE_IN_SECONDS ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name from $wpdb.
	}

	/* ---------- screen ---------- */

	public static function action() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( 'Not allowed.', 403 ); }
		check_admin_referer( 'sidcraft_rankboost_files' );
		$do = isset( $_POST['do'] ) ? sanitize_key( wp_unslash( $_POST['do'] ) ) : ''; $msg = '';
		switch ( $do ) {
			case 'copy_get':
				$id = isset( $_POST['copy'] ) ? sanitize_key( wp_unslash( $_POST['copy'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked above.
				foreach ( self::copies() as $c ) {
					if ( $c['id'] !== $id ) { continue; }
					nocache_headers();
					header( 'Content-Type: text/plain; charset=utf-8' );
					header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $c['kind'] . '-' . gmdate( 'Ymd-His', (int) $c['time'] ) . '.txt' ) . '"' );
					header( 'X-Content-Type-Options: nosniff' );
					echo $c['text']; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a plain-text download.
					exit;
				}
				$msg = __( 'That copy no longer exists.', 'sidcraft-search-boost-suite' );
				break;
			case 'ht_apply': $e = self::ht_apply( false ); $msg = '' === $e ? __( '.htaccess updated and checked: the site still answers.', 'sidcraft-search-boost-suite' ) : $e; break;
			case 'ht_remove': $e = self::ht_apply( true ); $msg = '' === $e ? __( 'The Search Boost Suite lines were removed from .htaccess.', 'sidcraft-search-boost-suite' ) : $e; break;
			case 'sync_bv': $r = self::sync_botvanguard(); $msg = $r ? ( 'allow' === $r ? __( 'AI crawlers are set to “allowed”, like in BotVanguard.', 'sidcraft-search-boost-suite' ) : __( 'AI crawlers are set to “blocked”, like in BotVanguard.', 'sidcraft-search-boost-suite' ) ) : __( 'BotVanguard is not active.', 'sidcraft-search-boost-suite' ); break;
			case 'llms_file':
				$r = self::write_llms_file( ! empty( $_POST['replace'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce was checked above.
				$msg = $r[1];
				break;
		}
		set_transient( 'sidcraft_rankboost_files_msg', $msg, 60 );
		wp_safe_redirect( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=files' ) ); exit;
	}

	private static function btn( $do, $label, $class = 'button', $confirm = '' ) {
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0"' . ( '' !== $confirm ? ' onsubmit="return confirm(' . esc_attr( wp_json_encode( $confirm ) ) . ')"' : '' ) . '>';
		wp_nonce_field( 'sidcraft_rankboost_files' ); echo '<input type="hidden" name="action" value="sidcraft_rankboost_files"><input type="hidden" name="do" value="' . esc_attr( $do ) . '"><button class="' . esc_attr( $class ) . '">' . esc_html( $label ) . '</button></form>';
	}

	public static function render_tab() {
		$m = get_transient( 'sidcraft_rankboost_files_msg' ); if ( $m ) { delete_transient( 'sidcraft_rankboost_files_msg' ); echo '<div class="notice notice-info is-dismissible"><p>' . esc_html( $m ) . '</p></div>'; }
		settings_errors( 'sidcraft_rankboost_files' );
		$s = self::all(); $n = esc_attr( self::OPTION ); $chk = function ( $k, $l ) use ( $s, $n ) { return '<label style="display:block;margin:3px 0"><input type="checkbox" name="' . $n . '[' . esc_attr( $k ) . ']" value="1" ' . checked( ! empty( $s[ $k ] ), true, false ) . '> ' . esc_html( $l ) . '</label>'; }; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $n escaped above.
		$kses = array( 'label' => array( 'style' => array() ), 'input' => array( 'type' => array(), 'name' => array(), 'value' => array(), 'checked' => array() ) );
		$ai = Sidcraft_RankBoost_Ai::report();
		echo '<h2>' . esc_html__( 'AI-search readiness', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html( sprintf( /* translators: 1: percent 2: number of pages */ __( 'Average %1$d%% over the newest %2$d pages. The checks look at a direct opening answer, question headings, lists, short sections, author details, freshness, sources and whether AI crawlers can reach the page. Open a page in the editor sidebar (Fix tab) to see its checks.', 'sidcraft-search-boost-suite' ), $ai['avg'], $ai['n'] ) ) . '</p>';
		if ( $ai['worst'] ) { echo '<p class="description">' . esc_html__( 'Pages that most need work:', 'sidcraft-search-boost-suite' ) . ' '; $l = array(); foreach ( $ai['worst'] as $w ) { $l[] = '<a href="' . esc_url( get_edit_post_link( $w[0] ) ) . '">' . esc_html( get_the_title( $w[0] ) ) . '</a> (' . (int) $w[1] . '%)'; } echo wp_kses( implode( ' · ', $l ), array( 'a' => array( 'href' => array() ) ) ) . '</p>'; }
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_files_group' );
		echo '<h2>' . esc_html__( 'Extra sitemaps', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo wp_kses( $chk( 'images_all', __( 'Image sitemap: list the images in each page (not only the featured image)', 'sidcraft-search-boost-suite' ) ) . $chk( 'video_on', __( 'Video sitemap: pages with YouTube, Vimeo or video files', 'sidcraft-search-boost-suite' ) ) . $chk( 'news_on', __( 'Google News sitemap: articles from the last two days', 'sidcraft-search-boost-suite' ) ), $kses );
		echo '<p>' . esc_html__( 'News publication name', 'sidcraft-search-boost-suite' ) . ' <input type="text" class="regular-text" name="' . $n . '[news_name]" value="' . esc_attr( $s['news_name'] ) . '" placeholder="' . esc_attr( Sidcraft_RankBoost_Meta::site_name() ) . '"> ' . esc_html__( 'Post types', 'sidcraft-search-boost-suite' ) . ' <input type="text" name="' . $n . '[news_types]" value="' . esc_attr( $s['news_types'] ) . '" size="14"></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h2>' . esc_html__( 'robots.txt', 'sidcraft-search-boost-suite' ) . '</h2>';
		$real = file_exists( trailingslashit( ABSPATH ) . 'robots.txt' ); if ( $real ) { echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'A real robots.txt file exists in your site folder, so the server shows that file and the settings below have no effect until it is removed.', 'sidcraft-search-boost-suite' ) . '</p></div>'; }
		echo '<p><label><input type="radio" name="' . $n . '[robots_mode]" value="auto" ' . checked( $s['robots_mode'], 'auto', false ) . '> ' . esc_html__( 'Automatic (WordPress default plus the sitemap line)', 'sidcraft-search-boost-suite' ) . '</label><br><label><input type="radio" name="' . $n . '[robots_mode]" value="custom" ' . checked( $s['robots_mode'], 'custom', false ) . '> ' . esc_html__( 'My own text', 'sidcraft-search-boost-suite' ) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><textarea name="' . $n . '[robots_text]" rows="8" class="large-text code" placeholder="' . esc_attr( self::wp_default() ) . '">' . esc_textarea( $s['robots_text'] ) . '</textarea></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p><strong>' . esc_html__( 'AI crawlers', 'sidcraft-search-boost-suite' ) . '</strong> <span class="description">' . esc_html__( 'Default = no rule. A robots.txt rule is a request that well-behaved crawlers follow; BotVanguard enforces it for the rest.', 'sidcraft-search-boost-suite' ) . '</span></p><table class="widefat striped" style="max-width:760px"><tbody>';
		foreach ( self::ai_bots() as $k => $b ) { $v = $s['ai'][ $k ] ?? 'default'; echo '<tr><td>' . esc_html( $b[1] ) . ' <code>' . esc_html( $b[0] ) . '</code></td><td style="width:260px"><label><input type="radio" name="' . $n . '[ai][' . esc_attr( $k ) . ']" value="default" ' . checked( $v, 'default', false ) . '> ' . esc_html__( 'Default', 'sidcraft-search-boost-suite' ) . '</label> <label><input type="radio" name="' . $n . '[ai][' . esc_attr( $k ) . ']" value="allow" ' . checked( $v, 'allow', false ) . '> ' . esc_html__( 'Allow', 'sidcraft-search-boost-suite' ) . '</label> <label><input type="radio" name="' . $n . '[ai][' . esc_attr( $k ) . ']" value="block" ' . checked( $v, 'block', false ) . '> ' . esc_html__( 'Block', 'sidcraft-search-boost-suite' ) . '</label></td></tr>'; } // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '</tbody></table>';
		echo '<p><strong>' . esc_html__( 'Result (what visitors get)', 'sidcraft-search-boost-suite' ) . '</strong> · <a href="' . esc_url( home_url( '/robots.txt' ) ) . '" target="_blank" rel="noopener">robots.txt</a></p><pre style="max-width:760px;max-height:220px;overflow:auto;background:#f6f7f7;padding:8px">' . esc_html( self::compose( self::wp_default(), (bool) get_option( 'blog_public' ) ) ) . '</pre>';
		echo '<h2>llms.txt</h2><p style="max-width:820px">' . esc_html__( 'A plain-text summary of your site for AI assistants: who you are, your key pages and your latest articles. It is served at /llms.txt and refreshed when you publish.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo wp_kses( $chk( 'llms_on', __( 'Serve /llms.txt', 'sidcraft-search-boost-suite' ) ), $kses );
		echo '<p>' . esc_html__( 'About the site (a few sentences)', 'sidcraft-search-boost-suite' ) . '<br><textarea name="' . $n . '[llms_intro]" rows="3" class="large-text">' . esc_textarea( $s['llms_intro'] ) . '</textarea></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<p>' . esc_html__( 'Key pages (one address or page ID per line; empty = the pages in your main menu)', 'sidcraft-search-boost-suite' ) . '<br><textarea name="' . $n . '[llms_pages]" rows="3" class="large-text code">' . esc_textarea( $s['llms_pages'] ) . '</textarea> ' . esc_html__( 'Latest articles listed', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="0" max="50" class="small-text" name="' . $n . '[llms_posts]" value="' . (int) $s['llms_posts'] . '"></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h2>' . esc_html__( 'RSS feeds', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo wp_kses( $chk( 'feed_credit', __( 'Add “The post … appeared first on …” to every feed item (links back to you when your content is copied)', 'sidcraft-search-boost-suite' ) ) . $chk( 'feed_thumb', __( 'Add the featured image to feed items', 'sidcraft-search-boost-suite' ) ) . $chk( 'feed_noindex', __( 'Ask search engines not to index feeds', 'sidcraft-search-boost-suite' ) ) . $chk( 'feed_comments_off', __( 'Turn off comment feeds (redirect to the page)', 'sidcraft-search-boost-suite' ) ) . $chk( 'feed_archives_off', __( 'Turn off category, tag, author and search feeds', 'sidcraft-search-boost-suite' ) ), $kses );
		echo '<p>' . esc_html__( 'Hold new posts back from the feed for', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="0" max="1440" class="small-text" name="' . $n . '[feed_delay]" value="' . (int) $s['feed_delay'] . '"> ' . esc_html__( 'minutes (scrapers then copy later than you publish)', 'sidcraft-search-boost-suite' ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		echo '<h2>.htaccess</h2>';
		if ( ! self::ht_supported() ) { echo '<p class="description">' . esc_html__( 'Not available: this server does not use Apache .htaccess files, or the file is not writable.', 'sidcraft-search-boost-suite' ) . '</p>'; }
		else {
			echo '<p style="max-width:820px">' . esc_html__( 'Only the lines between the Search Boost Suite markers are ever touched. After a change the plugin loads your home page; if the server stops answering, the old file is put back at once. A copy of the file is also kept before every change.', 'sidcraft-search-boost-suite' ) . '</p>';
			echo wp_kses( $chk( 'ht_gzip', __( 'Compress text files (gzip / deflate)', 'sidcraft-search-boost-suite' ) ) . $chk( 'ht_cache', __( 'Let browsers keep images, CSS, JavaScript and fonts for a long time', 'sidcraft-search-boost-suite' ) ), $kses );
		}
		submit_button();
		echo '</form>';
		if ( self::ht_supported() ) { self::btn( 'ht_apply', __( 'Write the saved choices to .htaccess now', 'sidcraft-search-boost-suite' ), 'button' ); self::btn( 'ht_remove', __( 'Remove the Search Boost Suite lines', 'sidcraft-search-boost-suite' ), 'button', __( 'Remove the lines from .htaccess?', 'sidcraft-search-boost-suite' ) ); }
		if ( class_exists( 'Botvanguard_Settings' ) ) { self::btn( 'sync_bv', __( 'Match AI crawlers to BotVanguard', 'sidcraft-search-boost-suite' ) ); }
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:10px">';
		wp_nonce_field( 'sidcraft_rankboost_files' );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_files"><input type="hidden" name="do" value="llms_file">';
		echo '<label style="display:block;margin-bottom:6px"><input type="checkbox" name="replace" value="1"> ' . esc_html__( 'Replace an existing llms.txt that this plugin did not write (a copy is kept first)', 'sidcraft-search-boost-suite' ) . '</label>';
		echo '<button class="button">' . esc_html__( 'Also write llms.txt as a real file', 'sidcraft-search-boost-suite' ) . '</button></form>';
		$copies = self::copies();
		if ( $copies ) {
			echo '<h2>' . esc_html__( 'Saved copies of .htaccess and llms.txt', 'sidcraft-search-boost-suite' ) . '</h2><p>';
			foreach ( $copies as $c ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="display:inline-block;margin:0 8px 8px 0">';
				wp_nonce_field( 'sidcraft_rankboost_files' );
				echo '<input type="hidden" name="action" value="sidcraft_rankboost_files"><input type="hidden" name="do" value="copy_get"><input type="hidden" name="copy" value="' . esc_attr( $c['id'] ) . '">';
				echo '<button class="button">' . esc_html( ( 'llms' === $c['kind'] ? 'llms.txt' : '.htaccess' ) . ' · ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $c['time'] ) ) . '</button></form>';
			}
			echo '</p>';
		}
	}
}
