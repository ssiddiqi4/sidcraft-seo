<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Image Optimization: smaller uploads, WebP or AVIF copies, lazy loading and tidy file names.
 * Originals are never changed or deleted: a converted copy sits next to each file ("photo.jpg.webp")
 * and is used only while the option is on.
 */
class Sidcraft_RankBoost_ImageOpt {
	const OPTION  = 'sidcraft_rankboost_imageopt';
	const DONE    = '_sidcraft_rankboost_opt';
	const NONCE   = 'sidcraft_rankboost_imageopt';
	const LIMIT   = 512000; // 500 KB.
	const CDN_URL = 'https://wordpress.org/plugins/sidcraft-cloud-media-offload/';

	public static function defaults() { return array( 'resize' => 0, 'max_width' => 1920, 'format' => '', 'lazy' => 0, 'names' => 0 ); }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function sanitize( $in ) {
		$format = isset( $in['format'] ) && in_array( $in['format'], array( 'webp', 'avif' ), true ) && self::supports( $in['format'] ) ? $in['format'] : '';
		return array(
			'resize'    => empty( $in['resize'] ) ? 0 : 1,
			'max_width' => max( 1200, min( 2560, (int) ( $in['max_width'] ?? 1920 ) ) ),
			'format'    => $format,
			'lazy'      => empty( $in['lazy'] ) ? 0 : 1,
			'names'     => empty( $in['names'] ) ? 0 : 1,
		);
	}

	/** Whether this server can write the format. */
	public static function supports( $format ) { return wp_image_editor_supports( array( 'mime_type' => 'image/' . $format ) ); }

	public static function init() {
		$o = self::all();
		if ( $o['resize'] ) { add_filter( 'big_image_size_threshold', function () { return (int) self::all()['max_width']; }, 20 ); }
		if ( $o['names'] ) {
			add_filter( 'wp_handle_upload_prefilter', array( __CLASS__, 'tidy_upload' ) );
			add_filter( 'wp_handle_sideload_prefilter', array( __CLASS__, 'tidy_upload' ) );
		}
		if ( '' !== $o['format'] ) {
			add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_metadata' ), 20, 2 );
			add_filter( 'wp_get_attachment_image', array( __CLASS__, 'serve' ), 100 );
			add_filter( 'the_content', array( __CLASS__, 'serve' ), 100 );
		}
		if ( $o['lazy'] ) { add_filter( 'the_content', array( __CLASS__, 'lazy' ), 101 ); }
		add_action( 'delete_attachment', array( __CLASS__, 'delete_copies' ) );
		if ( is_admin() ) {
			add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_imageopt_group', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ), 'default' => self::defaults() ) ); } );
			add_action( 'admin_post_sidcraft_rankboost_imageopt', array( __CLASS__, 'convert_batch' ) );
			add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['imageopt'] = __( 'Image Optimization', 'sidcraft-search-boost-suite' ); return $t; } );
			add_action( 'sidcraft_rankboost_render_tab_imageopt', array( __CLASS__, 'render_tab' ) );
		}
	}

	/* ---------- file names ---------- */

	/** "IMG Blue_Running Shoes (2).JPG" -> "blue-running-shoes-2.jpg". Camera names take $fallback when there is one. */
	public static function tidy_name( $name, $fallback = '' ) {
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		$slug = function ( $s ) {
			$s = Sidcraft_RankBoost_Util::lower( remove_accents( (string) $s ) );
			$s = trim( (string) preg_replace( '/[^\p{L}\p{M}\p{N}]+/u', '-', $s ), '-' );
			if ( Sidcraft_RankBoost_Util::len( $s ) > 60 ) {
				$s   = Sidcraft_RankBoost_Util::sub( $s, 0, 60 );
				$cut = Sidcraft_RankBoost_Util::rpos( $s, '-' );
				if ( $cut > 20 ) { $s = Sidcraft_RankBoost_Util::sub( $s, 0, $cut ); }
			}
			return trim( $s, '-' );
		};
		$base = $slug( pathinfo( $name, PATHINFO_FILENAME ) );
		if ( '' !== $fallback && preg_match( '/^((img|dsc|dscn|pxl|mvimg|image|photo|screenshot|picture|pic|untitled|capture|scan)[\-\d]*|[\d\-]+)$/', $base ) ) {
			$from = $slug( $fallback );
			if ( '' !== $from ) { $base = $from; }
		}
		return '' === $base || '' === $ext ? $name : $base . '.' . $ext;
	}

	public static function tidy_upload( $file ) {
		if ( empty( $file['name'] ) || ! preg_match( '/\.(jpe?g|png|gif|webp|avif)$/i', $file['name'] ) ) { return $file; }
		$parent = isset( $_REQUEST['post_id'] ) ? (int) $_REQUEST['post_id'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- WordPress checks the upload itself; only reads which page it belongs to.
		$file['name'] = self::tidy_name( $file['name'], $parent && current_user_can( 'edit_post', $parent ) ? get_the_title( $parent ) : '' );
		return $file;
	}

	/* ---------- WebP / AVIF copies ---------- */

	/** Full-size file and every generated size of an attachment. */
	private static function files( $id, $meta = null ) {
		$full = get_attached_file( $id );
		if ( ! $full ) { return array(); }
		$meta  = is_array( $meta ) ? $meta : wp_get_attachment_metadata( $id );
		$files = array( $full );
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) { if ( ! empty( $s['file'] ) ) { $files[] = trailingslashit( dirname( $full ) ) . $s['file']; } }
		return array_unique( $files );
	}

	/** Make the copies for one image. A copy that is not smaller than its source is thrown away. */
	public static function convert( $id, $format, $meta = null ) {
		if ( ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) { return 0; }
		$made = 0;
		foreach ( self::files( $id, $meta ) as $file ) {
			$copy = $file . '.' . $format;
			if ( ! file_exists( $file ) || file_exists( $copy ) ) { continue; }
			$editor = wp_get_image_editor( $file );
			if ( is_wp_error( $editor ) ) { continue; }
			$editor->set_quality( 'avif' === $format ? 70 : 82 );
			$saved = $editor->save( $copy, 'image/' . $format );
			if ( is_wp_error( $saved ) || ! file_exists( $copy ) ) { continue; }
			clearstatcache( true, $copy );
			if ( ! filesize( $copy ) || filesize( $copy ) >= filesize( $file ) ) { wp_delete_file( $copy ); continue; }
			$made++;
		}
		update_post_meta( $id, self::DONE, $format );
		return $made;
	}

	public static function on_metadata( $meta, $id ) {
		self::convert( $id, self::all()['format'], $meta );
		return $meta;
	}

	public static function delete_copies( $id ) {
		foreach ( self::files( $id ) as $file ) {
			foreach ( array( 'webp', 'avif' ) as $format ) { if ( file_exists( $file . '.' . $format ) ) { wp_delete_file( $file . '.' . $format ); } }
		}
	}

	/** On the public site, point image tags at the converted copy when there is one. Images on a CDN are left as they are. */
	public static function serve( $html ) {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || false === stripos( $html, '<img' ) ) { return $html; }
		$format = self::all()['format'];
		$up     = wp_get_upload_dir();
		$base   = preg_replace( '#^https?:#', '', $up['baseurl'] );
		return preg_replace_callback( '/<img\b[^>]*>/i', function ( $m ) use ( $format, $up, $base ) {
			return preg_replace_callback( '/\s(src|srcset)=(["\'])(.*?)\2/is', function ( $a ) use ( $format, $up, $base ) {
				$value = preg_replace_callback( '#(?:https?:)?' . preg_quote( $base, '#' ) . '(/[^\s,"\'?]+\.(?:jpe?g|png))(?![\w.?])#i', function ( $u ) use ( $format, $up ) {
					$path = rawurldecode( $u[1] );
					if ( false !== strpos( $path, '..' ) || ! file_exists( $up['basedir'] . $path . '.' . $format ) ) { return $u[0]; }
					return $u[0] . '.' . $format;
				}, $a[3] );
				return ' ' . $a[1] . '=' . $a[2] . $value . $a[2];
			}, $m[0] );
		}, $html );
	}

	/** Lazy-load images WordPress did not mark. The first image of the page is left alone: it is usually what visitors see first. */
	public static function lazy( $html ) {
		if ( is_admin() || is_feed() || false === stripos( $html, '<img' ) ) { return $html; }
		$n = 0;
		return preg_replace_callback( '/<img\b[^>]*>/i', function ( $m ) use ( &$n ) {
			$n++;
			if ( 1 === $n || preg_match( '/\s(loading|fetchpriority)\s*=/i', $m[0] ) ) { return $m[0]; }
			return preg_replace( '/<img\b/i', '<img loading="lazy" decoding="async"', $m[0], 1 );
		}, $html );
	}

	/** Convert existing images for up to about 20 seconds; press again for the rest. */
	public static function convert_batch() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE );
		$format = self::all()['format'];
		$count  = 0;
		if ( '' !== $format ) {
			$start = time();
			foreach ( self::waiting( $format, 100 ) as $id ) {
				self::convert( $id, $format );
				$count++;
				if ( time() - $start >= 20 ) { break; }
			}
		}
		/* translators: 1: images processed 2: images still waiting */
		$msg = sprintf( __( '%1$d images processed, %2$d still waiting.', 'sidcraft-search-boost-suite' ), $count, '' !== $format ? count( self::waiting( $format, -1 ) ) : 0 );
		wp_safe_redirect( add_query_arg( 'done', rawurlencode( $msg ), admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=imageopt' ) ) );
		exit;
	}

	private static function waiting( $format, $limit ) {
		return get_posts( array(
			'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png' ), 'posts_per_page' => $limit, 'fields' => 'ids', 'no_found_rows' => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- finds images without a copy yet; only on this screen.
			'meta_query' => array( 'relation' => 'OR', array( 'key' => self::DONE, 'compare' => 'NOT EXISTS' ), array( 'key' => self::DONE, 'value' => $format, 'compare' => '!=' ) ),
		) );
	}

	/* ---------- screen ---------- */

	private static function cdn_active() {
		$plugins = array_merge( (array) get_option( 'active_plugins', array() ), array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		foreach ( $plugins as $p ) { if ( 0 === strpos( (string) $p, 'sidcraft-cloud-media-offload/' ) ) { return true; } }
		return false;
	}

	private static function link( $url, $text ) { return '<a href="' . esc_url( $url ) . '" target="_blank" rel="noopener noreferrer">' . esc_html( $text ) . '</a>'; }

	private static function box( $name, $checked, $label ) {
		return '<p><label><input type="checkbox" name="' . esc_attr( self::OPTION . '[' . $name . ']' ) . '" value="1" ' . checked( $checked, true, false ) . '> ' . esc_html( $label ) . '</label></p>';
	}

	public static function render_tab() {
		$o = self::all();
		echo '<h2>' . esc_html__( 'Image Optimization', 'sidcraft-search-boost-suite' ) . '</h2>';
		echo '<div style="max-width:860px">';
		echo '<p>' . esc_html__( 'Images are often the largest part of a page. Smaller files download faster, especially on phones, and a faster main image improves Largest Contentful Paint, one of Google’s Core Web Vitals. Page experience is one of the things Google looks at; helpful content still matters most.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p>' . esc_html__( 'Descriptive file names and alt text tell search engines and screen readers what a picture shows, which helps it appear in image search.', 'sidcraft-search-boost-suite' ) . '</p>';
		if ( ! current_user_can( 'manage_options' ) ) { echo '</div>'; return; }
		echo '<p class="description">' . esc_html__( 'Every option is off until you switch it on. Your original images are never overwritten or deleted.', 'sidcraft-search-boost-suite' ) . '</p>';

		echo '<form method="post" action="options.php">';
		settings_fields( 'sidcraft_rankboost_imageopt_group' );

		echo '<h3>' . esc_html__( '1. Resize before uploading', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'Scale large pictures down (for example from 5000px to 1200–1920px) and aim for files under 500 KB. To do it on your computer first, use', 'sidcraft-search-boost-suite' ) . ' ' . self::link( 'https://squoosh.app/', 'Squoosh' ) . ' ' . esc_html__( 'or', 'sidcraft-search-boost-suite' ) . ' ' . self::link( 'https://imageoptim.com/', 'ImageOptim' ) . '.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link() escapes.
		echo self::box( 'resize', ! empty( $o['resize'] ), __( 'Scale down new uploads automatically', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box() escapes.
		echo '<p><label>' . esc_html__( 'Longest side, in pixels (1200 to 2560):', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="1200" max="2560" name="' . esc_attr( self::OPTION ) . '[max_width]" value="' . (int) $o['max_width'] . '"></label></p>';

		echo '<h3>' . esc_html__( '2. Use next-gen formats', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'WebP and AVIF are usually much smaller than JPEG and PNG, and keep transparency. A copy is made next to each file and shown in its place when it is smaller. SVG logos and icons are left as they are.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p><label>' . esc_html__( 'Serve JPEG and PNG pictures as:', 'sidcraft-search-boost-suite' ) . ' <select name="' . esc_attr( self::OPTION ) . '[format]">';
		foreach ( array( '' => __( 'Original format', 'sidcraft-search-boost-suite' ), 'webp' => 'WebP', 'avif' => 'AVIF' ) as $k => $label ) {
			if ( '' !== $k && ! self::supports( $k ) ) { continue; }
			echo '<option value="' . esc_attr( $k ) . '" ' . selected( $o['format'], $k, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select></label></p>';
		if ( ! self::supports( 'avif' ) || ! self::supports( 'webp' ) ) { echo '<p class="description">' . esc_html__( 'A format missing from the list cannot be written by this server’s image library.', 'sidcraft-search-boost-suite' ) . '</p>'; }

		echo '<h3>' . esc_html__( '3. Enable lazy loading', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'Pictures further down the page load only when the visitor scrolls near them. WordPress already does this for most images; this also covers ones it misses in page content.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo self::box( 'lazy', ! empty( $o['lazy'] ), __( 'Lazy-load the remaining content images (never the first one)', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box() escapes.

		echo '<h3>' . esc_html__( '4. Serve through a CDN', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'A content delivery network sends pictures from a server near each visitor. For CDN delivery, use', 'sidcraft-search-boost-suite' ) . ' ' . self::link( self::CDN_URL, 'Sidcraft Cloud Media Offload' ) . '. <strong>' . esc_html( self::cdn_active() ? __( 'It is active on this site.', 'sidcraft-search-boost-suite' ) : __( 'It is not active on this site.', 'sidcraft-search-boost-suite' ) ) . '</strong></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link() escapes.
		echo '<p class="description">' . esc_html__( 'The WebP or AVIF copies above are used for pictures served from this site, not for pictures already moved to a CDN.', 'sidcraft-search-boost-suite' ) . '</p>';

		echo '<h3>' . esc_html__( '5. Optimize file names and alt text', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'Use short, descriptive, hyphenated names, such as blue-running-shoes.webp, and alt text that says what the picture shows.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo self::box( 'names', ! empty( $o['names'] ), __( 'Tidy the file names of new uploads (camera names such as IMG_1234 take the title of the page they are uploaded to)', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box() escapes.
		$settings = admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=settings' );
		echo '<p>' . esc_html( Sidcraft_RankBoost_Settings::on( 'auto_alt' ) ? __( 'Automatic alt text is on.', 'sidcraft-search-boost-suite' ) : __( 'Automatic alt text is off.', 'sidcraft-search-boost-suite' ) ) . ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Change it in Settings', 'sidcraft-search-boost-suite' ) . '</a></p>';
		submit_button();
		echo '</form>';

		if ( '' !== $o['format'] ) {
			$left = count( self::waiting( $o['format'], -1 ) );
			echo '<h3>' . esc_html__( 'Convert images already in the library', 'sidcraft-search-boost-suite' ) . '</h3>';
			/* translators: %d: number of images */
			echo '<p>' . esc_html( sprintf( __( '%d JPEG and PNG images have not been processed yet.', 'sidcraft-search-boost-suite' ), $left ) ) . '</p>';
			if ( $left ) {
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_rankboost_imageopt">';
				wp_nonce_field( self::NONCE );
				submit_button( __( 'Convert the next batch', 'sidcraft-search-boost-suite' ), 'secondary', 'submit', false );
				echo '</form>';
			}
		}
		self::report( $o['format'] );
		echo '</div>';
	}

	/** Images whose full-size file is over 500 KB. */
	private static function report( $format ) {
		$ids  = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), 'posts_per_page' => 500, 'fields' => 'ids', 'no_found_rows' => true ) );
		$rows = '';
		foreach ( $ids as $id ) {
			$file = get_attached_file( $id );
			if ( ! $file || ! file_exists( $file ) || filesize( $file ) <= self::LIMIT ) { continue; }
			$meta = wp_get_attachment_metadata( $id );
			$copy = '' !== $format && file_exists( $file . '.' . $format ) ? size_format( filesize( $file . '.' . $format ) ) : '–';
			$rows .= '<tr><td><a href="' . esc_url( (string) get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html( wp_basename( $file ) ) . '</a></td><td>' . esc_html( size_format( filesize( $file ) ) ) . '</td><td>' . esc_html( ! empty( $meta['width'] ) ? $meta['width'] . ' × ' . $meta['height'] : '–' ) . '</td><td>' . esc_html( $copy ) . '</td></tr>';
		}
		echo '<h3>' . esc_html__( 'Images over 500 KB', 'sidcraft-search-boost-suite' ) . '</h3>';
		if ( '' === $rows ) {
			echo '<p>' . esc_html__( 'None among the 500 most recent images stored on this site.', 'sidcraft-search-boost-suite' ) . '</p>';
			return;
		}
		echo '<p>' . esc_html__( 'Checked: the 500 most recent images stored on this site.', 'sidcraft-search-boost-suite' ) . '</p><table class="widefat striped"><thead><tr><th>' . esc_html__( 'File', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Size', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Pixels', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Converted copy', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>' . $rows . '</tbody></table>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- rows built from escaped parts.
	}
}
