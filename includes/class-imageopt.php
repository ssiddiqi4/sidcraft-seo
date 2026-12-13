<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Image Optimization: smaller uploads, WebP or AVIF copies, lazy loading and tidy file names.
 * Originals are never changed or deleted: a converted copy sits next to each file ("photo.jpg.webp")
 * and is used only while the option is on. Pictures already moved to cloud storage are handled by
 * class-imageopt-cdn.php; resizing existing pictures by class-imageopt-resize.php.
 */
class Sidcraft_RankBoost_ImageOpt {
	const OPTION  = 'sidcraft_rankboost_imageopt';
	const DONE    = '_sidcraft_rankboost_opt';
	const NONCE   = 'sidcraft_rankboost_imageopt';
	const LIMIT   = 512000; // 500 KB: the default size above which a picture counts as heavy.
	const CDN_URL = 'https://wordpress.org/plugins/sidcraft-cloud-media-offload/';

	public static function defaults() { return array( 'resize' => 0, 'max_width' => 1920, 'format' => '', 'lazy' => 0, 'names' => 0, 'cdn' => 0, 'heavy_kb' => 500, 'heavy_new' => 0 ); }
	/** Size in bytes above which a picture counts as heavy: listed in the report and recompressed by the library resize. */
	public static function limit() { return max( 200, min( 1024, (int) self::all()['heavy_kb'] ) ) * 1024; }
	public static function all() { $o = get_option( self::OPTION, array() ); return wp_parse_args( is_array( $o ) ? $o : array(), self::defaults() ); }
	public static function sanitize( $in ) {
		// Saving the settings screen puts every picture back in line, so both buttons can be run again.
		if ( isset( $_POST['option_page'] ) && 'sidcraft_rankboost_imageopt_group' === $_POST['option_page'] ) { self::requeue(); } // phpcs:ignore WordPress.Security.NonceVerification -- options.php has checked the nonce.
		$format = isset( $in['format'] ) && in_array( $in['format'], array( 'webp', 'avif' ), true ) && self::supports( $in['format'] ) ? $in['format'] : '';
		return array(
			'resize'    => empty( $in['resize'] ) ? 0 : 1,
			'max_width' => max( 1200, min( 2560, (int) ( $in['max_width'] ?? 1920 ) ) ),
			'format'    => $format,
			'lazy'      => empty( $in['lazy'] ) ? 0 : 1,
			'names'     => empty( $in['names'] ) ? 0 : 1,
			'cdn'       => empty( $in['cdn'] ) ? 0 : 1,
			'heavy_kb'  => max( 200, min( 1024, (int) ( $in['heavy_kb'] ?? 500 ) ) ),
			'heavy_new' => empty( $in['heavy_new'] ) ? 0 : 1,
		);
	}

	/** Forget what has been processed, for one picture or all of them. Existing copies are not made again. */
	public static function requeue( $id = 0 ) {
		foreach ( array( self::DONE, Sidcraft_RankBoost_ImageCDN::META, Sidcraft_RankBoost_ImageResize::CHECKED ) as $key ) {
			if ( $id ) { delete_post_meta( $id, $key ); } else { delete_post_meta_by_key( $key ); }
		}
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
		if ( '' !== $o['format'] && $o['cdn'] ) { add_action( 'sidcm_offloaded', array( __CLASS__, 'on_offloaded' ), 10, 2 ); }
		Sidcraft_RankBoost_ImageResize::init();
		add_action( 'delete_attachment', array( __CLASS__, 'delete_copies' ) );
		Sidcraft_RankBoost_ImageRename::init();
		if ( is_admin() ) {
			add_action( 'admin_init', function () { register_setting( 'sidcraft_rankboost_imageopt_group', self::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( __CLASS__, 'sanitize' ), 'default' => self::defaults() ) ); } );
			add_action( 'admin_post_sidcraft_rankboost_imageopt', array( __CLASS__, 'convert_batch' ) );
			add_action( 'admin_post_sidcraft_rankboost_imageresize', array( __CLASS__, 'resize_batch' ) );
			add_action( 'admin_post_sidcraft_rankboost_imageresize_retry', array( __CLASS__, 'resize_retry' ) );
			add_action( 'wp_ajax_sidcraft_rankboost_imagestep', array( __CLASS__, 'ajax_step' ) );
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

	/** Make the copy of one file. A copy that is not smaller than its source is thrown away. */
	public static function make_copy( $file, $format ) {
		$copy = $file . '.' . $format;
		if ( ! file_exists( $file ) || file_exists( $copy ) ) { return false; }
		$editor = wp_get_image_editor( $file );
		if ( is_wp_error( $editor ) ) { return false; }
		$editor->set_quality( 'avif' === $format ? 70 : 82 );
		$saved = $editor->save( $copy, 'image/' . $format );
		if ( is_wp_error( $saved ) || ! file_exists( $copy ) ) { return false; }
		clearstatcache( true, $copy );
		if ( ! filesize( $copy ) || filesize( $copy ) >= filesize( $file ) ) { wp_delete_file( $copy ); return false; }
		return true;
	}

	/** Make the copies for one image stored on this site. */
	public static function convert( $id, $format, $meta = null ) {
		if ( ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) { return 0; }
		$made = 0;
		foreach ( self::files( $id, $meta ) as $file ) { $made += self::make_copy( $file, $format ) ? 1 : 0; }
		update_post_meta( $id, self::DONE, $format );
		return $made;
	}

	/** Cloud Media Offload has just uploaded an image: upload its copies too. */
	public static function on_offloaded( $id, $result ) {
		if ( true === $result ) { Sidcraft_RankBoost_ImageCDN::sync( (int) $id, self::all()['format'] ); }
	}

	public static function on_metadata( $meta, $id ) {
		self::convert( $id, self::all()['format'], $meta );
		return $meta;
	}

	public static function delete_copies( $id ) {
		$files = self::files( $id );
		if ( ! $files ) { return; }
		// Copies of files the picture used before it was resized or edited go as well.
		$meta  = wp_get_attachment_metadata( $id );
		$names = (array) get_post_meta( $id, Sidcraft_RankBoost_ImageResize::REPLACED, true );
		$names[] = $meta['original_image'] ?? '';
		foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $size ) { $names[] = $size['file'] ?? ''; }
		foreach ( array_filter( $names ) as $name ) { $files[] = trailingslashit( dirname( $files[0] ) ) . wp_basename( $name ); }
		foreach ( array_unique( $files ) as $file ) {
			foreach ( array( 'webp', 'avif' ) as $format ) { if ( file_exists( $file . '.' . $format ) ) { wp_delete_file( $file . '.' . $format ); } }
		}
	}

	/** On the public site, point image tags at the converted copy when there is one. */
	public static function serve( $html ) {
		if ( is_admin() || is_feed() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || false === stripos( $html, '<img' ) ) { return $html; }
		$o      = self::all();
		$format = $o['format'];
		$up     = wp_get_upload_dir();
		$base   = preg_replace( '#^https?:#', '', $up['baseurl'] );
		$cloud  = $o['cdn'] ? self::cloud_map( $html, $format ) : array();
		return preg_replace_callback( '/<img\b[^>]*>/i', function ( $m ) use ( $format, $up, $base, $cloud ) {
			return preg_replace_callback( '/\s(src|srcset)=(["\'])(.*?)\2/is', function ( $a ) use ( $format, $up, $base, $cloud ) {
				$value = $a[3];
				$done  = array(); // Addresses of offloaded files, which the local rule below must leave alone.
				if ( $cloud ) {
					$value = preg_replace_callback( '/(^|,\s*)([^\s,]+)/', function ( $u ) use ( $cloud, &$done ) {
						$url = html_entity_decode( $u[2], ENT_QUOTES, 'UTF-8' );
						if ( ! isset( $cloud[ $url ] ) ) { return $u[0]; }
						$new    = esc_url( $cloud[ $url ] );
						$done[] = $new;
						return $u[1] . $new;
					}, $value );
				}
				$value = preg_replace_callback( '#(?:https?:)?' . preg_quote( $base, '#' ) . '(/[^\s,"\'?]+\.(?:jpe?g|png))(?![\w.?])#i', function ( $u ) use ( $format, $up, &$done ) {
					if ( in_array( $u[0], $done, true ) ) { return $u[0]; }
					$path = rawurldecode( $u[1] );
					if ( false !== strpos( $path, '..' ) || ! file_exists( $up['basedir'] . $path . '.' . $format ) ) { return $u[0]; }
					return $u[0] . '.' . $format;
				}, $value );
				return ' ' . $a[1] . '=' . $a[2] . $value . $a[2];
			}, $m[0] );
		}, $html );
	}

	private static function cloud_map( $html, $format ) {
		$urls = array();
		if ( preg_match_all( '/<img\b[^>]*>/i', $html, $imgs ) ) {
			foreach ( $imgs[0] as $img ) {
				if ( ! preg_match_all( '/\s(?:src|srcset)=(["\'])(.*?)\1/is', $img, $attrs ) ) { continue; }
				foreach ( $attrs[2] as $value ) {
					if ( preg_match_all( '/(?:^|,\s*)([^\s,]+)/', $value, $m ) ) { foreach ( $m[1] as $u ) { $urls[ html_entity_decode( $u, ENT_QUOTES, 'UTF-8' ) ] = true; } }
				}
			}
		}
		return Sidcraft_RankBoost_ImageCDN::map( array_keys( $urls ), $format );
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

	/** Images still to be converted: those on this site, plus offloaded ones when that option is on. */
	private static function to_convert( array $o ) {
		$ids = self::waiting( $o['format'], -1 );
		return $o['cdn'] ? array_values( array_unique( array_merge( $ids, Sidcraft_RankBoost_ImageCDN::waiting( $o['format'] ) ) ) ) : $ids;
	}

	private static function guard() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE );
	}

	private static function back( $msg ) {
		wp_safe_redirect( add_query_arg( 'done', rawurlencode( $msg ), admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=imageopt' ) ) );
		exit;
	}

	const BATCH_OPT = 'sidcraft_rankboost_imageopt_batch';

	/** Batch size picked on the screen: 10 to 300 in steps of 10 (default 20), remembered for next time. */
	private static function batch_size( $save = false ) {
		if ( $save && isset( $_POST['batch'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- guard() checked the nonce.
			$n = max( 10, min( 300, 10 * (int) round( absint( wp_unslash( $_POST['batch'] ) ) / 10 ) ) ); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- absint() cleans it.
			update_option( self::BATCH_OPT, $n, false );
			return $n;
		}
		$n = (int) get_option( self::BATCH_OPT, 20 );
		return $n >= 10 && $n <= 300 ? $n : 20;
	}

	const STEP = 10; // Pictures per request in the progress-bar runner, small enough for a modest server.

	/** One small step of the progress-bar runner: handles up to 10 pictures and reports how many are left. */
	public static function ajax_step() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_send_json_error( array( 'message' => __( 'Not allowed.', 'sidcraft-search-boost-suite' ) ), 403 ); }
		check_ajax_referer( self::NONCE, 'nonce' );
		if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( 60 ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- ten pictures need a little time.
		$kind  = isset( $_POST['kind'] ) && 'resize' === $_POST['kind'] ? 'resize' : 'convert'; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked above; compared with a fixed word.
		$o     = self::all();
		$done  = 0;
		$error = '';
		if ( 'resize' === $kind ) {
			$ids = array_slice( Sidcraft_RankBoost_ImageResize::waiting( $o['max_width'], $o['cdn'] ), 0, self::STEP );
			foreach ( $ids as $id ) {
				$res = Sidcraft_RankBoost_ImageResize::resize( $id, $o['max_width'], $o['cdn'] );
				if ( is_wp_error( $res ) ) { $error = self::picture_name( $id ) . ': ' . $res->get_error_message(); } else { $done++; }
			}
			$left = count( Sidcraft_RankBoost_ImageResize::waiting( $o['max_width'], $o['cdn'] ) );
		} else {
			if ( '' === $o['format'] ) { wp_send_json_error( array( 'message' => __( 'Choose WebP or AVIF in step 2 and save first.', 'sidcraft-search-boost-suite' ) ) ); }
			foreach ( array_slice( self::to_convert( $o ), 0, self::STEP ) as $id ) {
				if ( $o['cdn'] && Sidcraft_RankBoost_ImageCDN::items( $id ) ) {
					$res = Sidcraft_RankBoost_ImageCDN::sync( $id, $o['format'] );
					if ( is_wp_error( $res ) ) { $error = $res->get_error_message(); } else { $done++; update_post_meta( $id, self::DONE, $o['format'] ); }
				} else {
					self::convert( $id, $o['format'] );
					$done++;
					if ( get_post_meta( $id, self::DONE, true ) !== $o['format'] ) { $error = __( 'The result for a picture could not be saved in the database, so it will come back as waiting.', 'sidcraft-search-boost-suite' ); }
				}
			}
			$left = count( self::to_convert( $o ) );
		}
		wp_send_json_success( array( 'done' => $done, 'left' => $left, 'error' => $error ) );
	}

	/** "photo.jpg (ID 123)" for messages. */
	private static function picture_name( $id ) {
		$f = get_post_meta( $id, '_wp_attached_file', true );
		return ( $f ? wp_basename( $f ) : get_the_title( $id ) ) . ' (ID ' . (int) $id . ')';
	}

	/** Lists pictures that could not be resized, with the reason and a link to each, and a button to try them again. */
	private static function failed_list( $max ) {
		$bad = Sidcraft_RankBoost_ImageResize::failed( $max );
		if ( ! $bad ) { return; }
		echo '<div class="notice notice-warning inline" style="max-width:860px"><p><strong>' . esc_html( sprintf( /* translators: %d: number of pictures */ _n( '%d picture could not be resized and was set aside:', '%d pictures could not be resized and were set aside:', count( $bad ), 'sidcraft-search-boost-suite' ), count( $bad ) ) ) . '</strong></p><ul style="list-style:disc;margin-left:20px">';
		foreach ( array_slice( $bad, 0, 50, true ) as $id => $why ) {
			echo '<li><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( self::picture_name( $id ) ) . '</a>: ' . esc_html( $why ) . '</li>';
		}
		echo '</ul><form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_rankboost_imageresize_retry">';
		wp_nonce_field( self::NONCE );
		submit_button( __( 'Try these again', 'sidcraft-search-boost-suite' ), 'secondary', 'submit', false );
		echo '</form></div>';
	}

	public static function resize_retry() {
		self::guard();
		Sidcraft_RankBoost_ImageResize::retry_failed();
		self::back( __( 'The set-aside pictures will be tried again.', 'sidcraft-search-boost-suite' ) );
	}

	/** Progress bar that works through the library ten pictures at a time. */
	private static function runner( $kind, $label, $left ) {
		$id = 'sidcraft-run-' . $kind;
		echo '<div id="' . esc_attr( $id ) . '" class="sidcraft-run" data-kind="' . esc_attr( $kind ) . '" data-left="' . (int) $left . '" style="margin:10px 0;max-width:860px">';
		echo '<button type="button" class="button button-primary sidcraft-run-go">' . esc_html( $label ) . '</button> ';
		echo '<button type="button" class="button sidcraft-run-stop" style="display:none">' . esc_html__( 'Stop', 'sidcraft-search-boost-suite' ) . '</button>';
		echo '<div class="sidcraft-run-bar" style="display:none;margin-top:8px;height:18px;background:#dcdcde;border-radius:3px;overflow:hidden"><div style="height:100%;width:0;background:#2271b1;transition:width .3s"></div></div>';
		echo '<p class="sidcraft-run-msg" aria-live="polite" style="margin:6px 0 0"></p></div>';
		self::runner_script();
	}

	private static function runner_script() {
		static $once = false;
		if ( $once ) { return; }
		$once = true;
		$cfg  = wp_json_encode( array(
			'url'   => admin_url( 'admin-ajax.php' ),
			'nonce' => wp_create_nonce( self::NONCE ),
			'step'  => self::STEP,
			't'     => array(
				/* translators: 1: pictures done, 2: total, 3: pictures left */
				'running' => __( 'Working: %1$d of %2$d done (%3$d left)…', 'sidcraft-search-boost-suite' ),
				'finished' => __( 'Finished. Nothing is waiting. Reloading the page to show the result…', 'sidcraft-search-boost-suite' ),
				/* translators: %d: pictures still waiting */
				'stopped'  => __( 'Stopped. %d still waiting; press the button to continue.', 'sidcraft-search-boost-suite' ),
				/* translators: %d: pictures left */
				'stuck'    => __( 'Stopped: the same pictures keep failing (%d left).', 'sidcraft-search-boost-suite' ),
				/* translators: %s: HTTP error code */
				'server'   => __( 'The server did not answer (error %s). Waiting a little, then trying again…', 'sidcraft-search-boost-suite' ),
				'giveup'   => __( 'Stopped after repeated server errors. Wait a minute and press the button to continue.', 'sidcraft-search-boost-suite' ),
			),
		) );
		$js = <<<'JS'
		(function(){
			var C = __CFG__;
			function f(t){ var a = Array.prototype.slice.call(arguments,1), i = 0; return t.replace(/%(\d\$)?[ds]/g, function(){ return a[i++]; }); }
			document.querySelectorAll('.sidcraft-run').forEach(function(box){
				var go = box.querySelector('.sidcraft-run-go'), stop = box.querySelector('.sidcraft-run-stop'),
					bar = box.querySelector('.sidcraft-run-bar'), fill = bar.firstChild, msg = box.querySelector('.sidcraft-run-msg'),
					kind = box.getAttribute('data-kind'), halt = false;
				function ui(on){ go.style.display = on ? 'none' : ''; stop.style.display = on ? '' : 'none'; bar.style.display = 'block'; }
				stop.addEventListener('click', function(){ halt = true; stop.disabled = true; });
				go.addEventListener('click', function(){
					var total = parseInt(box.getAttribute('data-left'), 10) || 0, left = total, fails = 0, same = 0, last = -1, lasterr = '';
					halt = false; stop.disabled = false; ui(true);
					function end(text){ ui(false); msg.textContent = text; go.disabled = left === 0; }
					function next(){
						if (halt) { return end(f(C.t.stopped, left)); }
						var fd = new FormData();
						fd.append('action', 'sidcraft_rankboost_imagestep'); fd.append('nonce', C.nonce); fd.append('kind', kind);
						fetch(C.url, { method: 'POST', credentials: 'same-origin', body: fd }).then(function(r){
							if (!r.ok) { throw { code: r.status }; }
							return r.json();
						}).then(function(j){
							if (!j || !j.success) { throw { code: 0, text: j && j.data && j.data.message }; }
							fails = 0; left = j.data.left; if (j.data.error) { lasterr = j.data.error; }
							var d = Math.max(0, total - left); fill.style.width = (total ? Math.min(100, d * 100 / total) : 100) + '%';
							msg.textContent = f(C.t.running, d, total, left) + (j.data.error ? ' ' + j.data.error : '');
							if (left === 0) { fill.style.width = '100%'; end(C.t.finished); setTimeout(function(){ location.reload(); }, 1500); return; }
							same = (left === last) ? same + 1 : 0; last = left;
							if (same >= 3) { return end(f(C.t.stuck, left) + (lasterr ? ' ' + lasterr : '')); }
							setTimeout(next, 800);
						}).catch(function(e){
							if (e && e.text) { return end(e.text); }
							fails++;
							if (fails >= 5) { return end(C.t.giveup); }
							msg.textContent = f(C.t.server, (e && e.code) || 'network');
							setTimeout(next, 3000 * fails);
						});
					}
					next();
				});
			});
		})();
JS;
		Sidcraft_RankBoost_Util::inline_js( 'runner', str_replace( '__CFG__', $cfg, $js ) );
	}

	/** Red warning shown under each batch button. */
	private static function batch_warning() {
		echo '<p style="color:#d63638;font-weight:600;max-width:860px;margin-top:10px">' . esc_html__( 'WARNING: Run small batches unless your server has plenty of resources. A batch that is too large can make your server give a 500 or 504 error. If that happens, choose a smaller number.', 'sidcraft-search-boost-suite' ) . '</p>';
	}

	/** Dropdown of batch sizes, 10 to 300. */
	private static function batch_picker() {
		$cur = self::batch_size();
		echo '<label for="sidcraft-batch">' . esc_html__( 'Images per batch:', 'sidcraft-search-boost-suite' ) . '</label> <select name="batch" id="sidcraft-batch">';
		for ( $n = 10; $n <= 300; $n += 10 ) { echo '<option value="' . (int) $n . '"' . selected( $cur, $n, false ) . '>' . (int) $n . '</option>'; }
		echo '</select> ';
	}

	/** Convert existing images, one batch of the chosen size; press again for the rest. */
	public static function convert_batch() {
		self::guard();
		$size  = self::batch_size( true );
		$limit = 20 + (int) ( $size * 1.2 );
		if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( $limit + 30 ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- larger batches need more time.
		$o     = self::all();
		$count = 0;
		$error = '';
		if ( '' !== $o['format'] ) {
			$start = time();
			foreach ( array_slice( self::to_convert( $o ), 0, $size ) as $id ) {
				if ( $o['cdn'] && Sidcraft_RankBoost_ImageCDN::items( $id ) ) {
					$res = Sidcraft_RankBoost_ImageCDN::sync( $id, $o['format'] );
					if ( is_wp_error( $res ) ) { $error = $res->get_error_message(); } else { $count++; update_post_meta( $id, self::DONE, $o['format'] ); }
				} else {
					self::convert( $id, $o['format'] );
					$count++;
				}
				if ( time() - $start >= $limit ) { break; }
			}
		}
		/* translators: 1: images processed 2: images still waiting */
		$msg = sprintf( __( '%1$d images processed, %2$d still waiting.', 'sidcraft-search-boost-suite' ), $count, '' !== $o['format'] ? count( self::to_convert( $o ) ) : 0 );
		self::back( '' === $error ? $msg : $msg . ' ' . $error );
	}

	/** Resize existing images, one batch of the chosen size; press again for the rest. */
	public static function resize_batch() {
		self::guard();
		$size    = self::batch_size( true );
		$limit   = 20 + (int) ( $size * 1.2 );
		if ( function_exists( 'set_time_limit' ) ) { @set_time_limit( $limit + 30 ); } // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, Squiz.PHP.DiscouragedFunctions.Discouraged -- larger batches need more time.
		$o       = self::all();
		$resized = 0;
		$done    = 0;
		$error   = '';
		$start   = time();
		foreach ( Sidcraft_RankBoost_ImageResize::waiting( $o['max_width'], $o['cdn'] ) as $id ) {
			$res = Sidcraft_RankBoost_ImageResize::resize( $id, $o['max_width'], $o['cdn'] );
			if ( is_wp_error( $res ) ) { $error = self::picture_name( $id ) . ': ' . $res->get_error_message(); }
			if ( 'resized' === $res ) { $resized++; }
			if ( ++$done >= $size || time() - $start >= $limit ) { break; }
		}
		/* translators: 1: images resized 2: images still to check */
		$msg = sprintf( __( '%1$d images resized, %2$d still to check.', 'sidcraft-search-boost-suite' ), $resized, count( Sidcraft_RankBoost_ImageResize::waiting( $o['max_width'], $o['cdn'] ) ) );
		self::back( '' === $error ? $msg : $msg . ' ' . $error );
	}

	private static function waiting( $format, $limit ) {
		return get_posts( array(
			'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png' ), 'posts_per_page' => $limit, 'fields' => 'ids', 'no_found_rows' => true, 'cache_results' => false, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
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
		echo '<p class="description">' . esc_html__( 'Every option is off until you switch it on. Your original images are never overwritten or deleted; renaming a picture further down moves it to the new name.', 'sidcraft-search-boost-suite' ) . '</p>';

		echo '<form method="post" action="options.php">';
		settings_fields( 'sidcraft_rankboost_imageopt_group' );

		echo '<h3>' . esc_html__( '1. Resize before uploading', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'Scale large pictures down (for example from 5000px to 1200–1920px) and aim for files under about 500 KB. To do it on your computer first, use', 'sidcraft-search-boost-suite' ) . ' ' . self::link( 'https://squoosh.app/', 'Squoosh' ) . ' ' . esc_html__( 'or', 'sidcraft-search-boost-suite' ) . ' ' . self::link( 'https://imageoptim.com/', 'ImageOptim' ) . '.</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- link() escapes.
		echo self::box( 'resize', ! empty( $o['resize'] ), __( 'Scale down new uploads automatically', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box() escapes.
		echo '<p><label>' . esc_html__( 'Longest side, in pixels (1200 to 2560):', 'sidcraft-search-boost-suite' ) . ' <input type="number" min="1200" max="2560" name="' . esc_attr( self::OPTION ) . '[max_width]" value="' . (int) $o['max_width'] . '"></label></p>';

		echo '<p><label>' . esc_html__( 'Heavy pictures: recompress files larger than', 'sidcraft-search-boost-suite' ) . ' <select name="' . esc_attr( self::OPTION ) . '[heavy_kb]">';
		foreach ( array( 300, 500, 750, 1024 ) as $kb ) { echo '<option value="' . (int) $kb . '" ' . selected( (int) $o['heavy_kb'], $kb, false ) . '>' . esc_html( size_format( $kb * 1024 ) ) . '</option>'; }
		echo '</select></label></p>';
		echo self::box( 'heavy_new', ! empty( $o['heavy_new'] ), __( 'Recompress new uploads that are larger than this automatically (the file you upload is kept as the original)', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box() escapes.
		echo '<p class="description">' . esc_html__( 'Pictures already in the library are resized with the button further down, using the pixel limit above. A picture whose file is larger than the size chosen here is also recompressed when its pixels are already within the limit, for example a 1 MB picture of 1200 × 800. The same size decides which pictures the list at the bottom shows. For PNG files the biggest saving usually comes from WebP or AVIF in step 2.', 'sidcraft-search-boost-suite' ) . '</p>';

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
		echo self::box( 'cdn', ! empty( $o['cdn'] ), __( 'Also optimize pictures already moved to a CDN with Sidcraft Cloud Media Offload (WebP or AVIF copies, and resizing)', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box() escapes.
		echo '<p class="description">' . esc_html__( 'Pictures that are no longer on this site are downloaded for processing and the new files are uploaded to your storage. Your storage provider may charge for that traffic and space.', 'sidcraft-search-boost-suite' ) . '</p>';

		echo '<h3>' . esc_html__( '5. Optimize file names and alt text', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'Use short, descriptive, hyphenated names, such as blue-running-shoes.webp, and alt text that says what the picture shows.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo self::box( 'names', ! empty( $o['names'] ), __( 'Tidy the file names of new uploads (camera names such as IMG_1234 take the title of the page they are uploaded to)', 'sidcraft-search-boost-suite' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- box() escapes.
		$settings = admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=settings' );
		echo '<p>' . esc_html( Sidcraft_RankBoost_Settings::on( 'auto_alt' ) ? __( 'Automatic alt text is on.', 'sidcraft-search-boost-suite' ) : __( 'Automatic alt text is off.', 'sidcraft-search-boost-suite' ) ) . ' <a href="' . esc_url( $settings ) . '">' . esc_html__( 'Change it in Settings', 'sidcraft-search-boost-suite' ) . '</a></p>';
		submit_button();
		echo '</form>';

		if ( '' !== $o['format'] ) {
			$left = count( self::to_convert( $o ) );
			echo '<h3>' . esc_html__( 'Convert images already in the library', 'sidcraft-search-boost-suite' ) . '</h3>';
			/* translators: %d: number of images */
			echo '<p>' . esc_html( sprintf( __( '%d JPEG and PNG images have not been processed yet.', 'sidcraft-search-boost-suite' ), $left ) ) . '</p>';
			if ( $left ) {
				self::runner( 'convert', __( 'Convert all, 10 at a time (progress bar)', 'sidcraft-search-boost-suite' ), $left );
				echo '<p class="description">' . esc_html__( 'Or run one batch of your own size:', 'sidcraft-search-boost-suite' ) . '</p>';
				echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_rankboost_imageopt">';
				wp_nonce_field( self::NONCE );
				self::batch_picker();
				submit_button( __( 'Convert the next batch', 'sidcraft-search-boost-suite' ), 'secondary', 'submit', false );
				self::batch_warning();
				echo '</form>';
			}
		}
		$sizing = count( Sidcraft_RankBoost_ImageResize::waiting( $o['max_width'], $o['cdn'] ) );
		echo '<h3>' . esc_html__( 'Resize images already in the library', 'sidcraft-search-boost-suite' ) . '</h3>';
		/* translators: 1: number of images 2: width limit in pixels 3: file size limit, for example 500 KB */
		echo '<p>' . esc_html( sprintf( __( '%1$d JPEG and PNG images have not been checked against the %2$d pixel limit and the %3$s size limit above. Larger ones get a smaller copy that is shown instead; the original file is kept, so this uses more storage, not less.', 'sidcraft-search-boost-suite' ), $sizing, $o['max_width'], size_format( self::limit() ) ) ) . '</p>';
		self::failed_list( $o['max_width'] );
		if ( $sizing ) {
			self::runner( 'resize', __( 'Resize all, 10 at a time (progress bar)', 'sidcraft-search-boost-suite' ), $sizing );
			echo '<p class="description">' . esc_html__( 'Or run one batch of your own size:', 'sidcraft-search-boost-suite' ) . '</p>';
			echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="sidcraft_rankboost_imageresize">';
			wp_nonce_field( self::NONCE );
			self::batch_picker();
			submit_button( __( 'Resize the next batch', 'sidcraft-search-boost-suite' ), 'secondary', 'submit', false );
			self::batch_warning();
			echo '</form>';
		}
		echo '</div>';
		Sidcraft_RankBoost_ImageRename::page_editor();
		self::report( $o['format'] );
	}

	/**
	 * Which pictures still need attention: the full-size file is over the heavy-picture size and visitors do not already
	 * get a smaller WebP or AVIF copy. Returns the listed ones (id => file) and how many were left out for that reason.
	 */
	public static function heavy_list( array $ids, $format ) {
		$big    = array();
		$served = 0;
		$limit  = self::limit();
		foreach ( $ids as $id ) {
			$file = get_attached_file( $id );
			if ( ! $file || ! file_exists( $file ) || filesize( $file ) <= $limit ) { continue; }
			$copy = '' !== $format ? $file . '.' . $format : '';
			if ( '' !== $copy && file_exists( $copy ) && filesize( $copy ) <= $limit ) { $served++; continue; }
			$big[ $id ] = $file;
		}
		return array( 'big' => $big, 'served' => $served );
	}

	/** One line on why a heavy picture is still listed. */
	public static function why_listed( $id, $format ) {
		$checked = (string) get_post_meta( $id, Sidcraft_RankBoost_ImageResize::CHECKED, true ) === Sidcraft_RankBoost_ImageResize::key( (int) self::all()['max_width'] );
		if ( $checked && get_post_meta( $id, Sidcraft_RankBoost_ImageResize::REPLACED, true ) ) {
			return '' === $format ? __( 'Already recompressed, still over this size. Choose WebP or AVIF in step 2.', 'sidcraft-search-boost-suite' ) : __( 'Already recompressed, still over this size. Press “Convert the next batch” for a smaller copy.', 'sidcraft-search-boost-suite' );
		}
		if ( '' === $format ) {
			return $checked ? __( 'Recompressing did not make it smaller. Choose WebP or AVIF in step 2.', 'sidcraft-search-boost-suite' ) : __( 'Not optimized yet.', 'sidcraft-search-boost-suite' );
		}
		return $checked ? __( 'No smaller copy yet. Press “Convert the next batch”.', 'sidcraft-search-boost-suite' ) : __( 'Not optimized yet.', 'sidcraft-search-boost-suite' );
	}

	/** Images whose full-size file is over the heavy-picture size (500 KB by default), 20 to a page, with where each is used. */
	private static function report( $format ) {
		$ids = get_posts( array( 'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp', 'image/avif' ), 'posts_per_page' => 500, 'fields' => 'ids', 'no_found_rows' => true ) );
		$sel    = self::heavy_list( $ids, $format );
		$big    = $sel['big'];
		$served = $sel['served'];
		$size   = size_format( self::limit() );
		/* translators: %s: file size, for example 500 KB */
		echo '<h3>' . esc_html( sprintf( __( 'Images over %s', 'sidcraft-search-boost-suite' ), $size ) ) . '</h3>';
		if ( $served ) {
			/* translators: 1: number of pictures 2: WebP or AVIF */
			echo '<p>' . esc_html( sprintf( _n( '%1$d more picture is over this size but visitors get a smaller %2$s copy of it, so it is not listed.', '%1$d more pictures are over this size but visitors get a smaller %2$s copy of them, so they are not listed.', $served, 'sidcraft-search-boost-suite' ), $served, strtoupper( $format ) ) ) . '</p>';
		}
		if ( ! $big ) {
			echo '<p>' . esc_html__( 'None among the 500 most recent images stored on this site need attention.', 'sidcraft-search-boost-suite' ) . '</p>';
			return;
		}
		$pages = (int) ceil( count( $big ) / 20 );
		$paged = isset( $_GET['imgpage'] ) ? max( 1, min( $pages, (int) $_GET['imgpage'] ) ) : 1; // phpcs:ignore WordPress.Security.NonceVerification -- display only.
		/* translators: %d: number of images */
		echo '<p>' . esc_html( sprintf( __( '%d found among the 500 most recent images stored on this site.', 'sidcraft-search-boost-suite' ), count( $big ) ) ) . ' ' . esc_html__( 'Renaming a picture updates its address on your pages and redirects the old address. Back up your site before renaming many pictures.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'File', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Size', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Pixels', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Converted copy', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Used on', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Name and alt text', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( array_slice( $big, ( $paged - 1 ) * 20, 20, true ) as $id => $file ) {
			$meta = wp_get_attachment_metadata( $id );
			$copy = '' !== $format && file_exists( $file . '.' . $format ) ? size_format( filesize( $file . '.' . $format ) ) : '–';
			if ( '–' === $copy ) { $copy .= '<br><small>' . esc_html( self::why_listed( $id, $format ) ) . '</small>'; }
			echo '<tr><td style="word-break:break-all"><a href="' . esc_url( (string) get_edit_post_link( $id, 'raw' ) ) . '">' . esc_html( wp_basename( $file ) ) . '</a></td><td>' . esc_html( size_format( filesize( $file ) ) ) . '</td><td>' . esc_html( ! empty( $meta['width'] ) ? $meta['width'] . ' × ' . $meta['height'] : '–' ) . '</td><td>' . ( '–' === substr( $copy, 0, 3 ) ? $copy : esc_html( $copy ) ) . '</td><td>' . Sidcraft_RankBoost_ImageRename::used_cell( $id ) . '</td><td>' . Sidcraft_RankBoost_ImageRename::form( $id, $paged ) . '</td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- both cells escape their parts.
		}
		echo '</tbody></table>';
		if ( $pages > 1 ) {
			echo '<div class="tablenav"><div class="tablenav-pages">' . wp_kses_post( (string) paginate_links( array( 'base' => add_query_arg( 'imgpage', '%#%', admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=imageopt' ) ), 'format' => '', 'total' => $pages, 'current' => $paged ) ) ) . '</div></div>';
		}
		echo '<p style="max-width:860px"><strong>' . esc_html__( 'What does “–” under “Converted copy” mean?', 'sidcraft-search-boost-suite' ) . '</strong> ' . esc_html__( 'That picture has no WebP or AVIF copy yet. To make the copies, choose WebP under “2. Use next-gen formats”, save, then press “Convert the next batch”. Press it again until no images are waiting.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p class="description" style="max-width:860px">' . esc_html__( 'The dash stays for a GIF, WebP or AVIF file, which is not converted, and for a picture whose copy would not have been smaller.', 'sidcraft-search-boost-suite' ) . '</p>';
	}
}
