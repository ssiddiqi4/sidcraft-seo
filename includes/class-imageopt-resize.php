<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Resizing for pictures already in the library. A smaller copy becomes the picture WordPress shows;
 * the file it replaces stays where it was.
 */
class Sidcraft_RankBoost_ImageResize {
	const CHECKED  = '_sidcraft_rankboost_sized'; // Width limit the picture was last checked against.
	const FAILED   = '_sidcraft_rankboost_sizefail'; // "width limit|reason" when the last attempt on this picture failed.
	const REPLACED = '_sidcraft_rankboost_oldfull'; // File names that were the full size before.

	/** What a picture was checked against: the pixel limit and the heavy-picture size, so changing either checks it again. */
	public static function key( $max ) { return (int) $max . ':' . (int) Sidcraft_RankBoost_ImageOpt::limit(); }

	/** Whether the full-size file is larger than the heavy-picture size. For a file no longer on this site the size WordPress recorded is used. */
	private static function heavy( $id, array $meta ) {
		$file = get_attached_file( $id, true );
		$size = $file && file_exists( $file ) ? (int) filesize( $file ) : (int) ( $meta['filesize'] ?? 0 );
		return $size > Sidcraft_RankBoost_ImageOpt::limit();
	}

	/** New upload: recompress a heavy picture while WordPress is still generating its sizes. The upload is kept as the original. */
	public static function on_upload( $meta, $id ) {
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) || ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) { return $meta; }
		$old = get_attached_file( $id, true );
		$max = (int) Sidcraft_RankBoost_ImageOpt::all()['max_width'];
		if ( ! $old || ! file_exists( $old ) || ! self::heavy( $id, $meta ) ) { return $meta; }
		$key = self::key( $max );
		// Recompress only: scaling large pictures down stays with "Scale down new uploads" and WordPress's own -scaled copy.
		self::shrink( $id, $old, $meta, $max, $key, true, false );
		return $meta;
	}

	public static function init() {
		if ( ! empty( Sidcraft_RankBoost_ImageOpt::all()['heavy_new'] ) ) { add_filter( 'wp_generate_attachment_metadata', array( __CLASS__, 'on_upload' ), 15, 2 ); }
		// Before WordPress adds srcset (priority 10+) and before the offload plugin rewrites addresses (99).
		add_filter( 'the_content', array( __CLASS__, 'swap' ), 9 );
	}

	/** Resize one picture and remember a failure, so one broken file cannot hold up the rest. Returns "resized", "kept", "skipped" or WP_Error. */
	public static function resize( $id, $max, $cdn ) {
		$res = self::resize_one( $id, $max, $cdn );
		if ( is_wp_error( $res ) ) {
			update_post_meta( $id, self::FAILED, self::key( $max ) . '|' . $res->get_error_message() );
		} else {
			delete_post_meta( $id, self::FAILED );
		}
		return $res;
	}

	/** Pictures whose last attempt failed at the current width limit: id => reason. */
	public static function failed( $max ) {
		global $wpdb;
		$key  = self::key( $max );
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value LIKE %s", self::FAILED, $wpdb->esc_like( $key . '|' ) . '%' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- a small lookup on the settings screen.
		$out  = array();
		foreach ( (array) $rows as $r ) {
			if ( get_post( (int) $r->post_id ) ) { $out[ (int) $r->post_id ] = substr( $r->meta_value, strlen( $key ) + 1 ); }
		}
		return $out;
	}

	/** Forget the failures so those pictures are tried again. */
	public static function retry_failed() {
		global $wpdb;
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => self::FAILED ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/** Resize one picture. Returns "resized", "kept" (nothing to do), "skipped" (left for later) or WP_Error. */
	private static function resize_one( $id, $max, $cdn ) {
		$meta = wp_get_attachment_metadata( $id );
		$key  = self::key( $max );
		if ( empty( $meta['width'] ) || empty( $meta['height'] ) || ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) {
			update_post_meta( $id, self::CHECKED, $key );
			return 'kept';
		}
		// Too many pixels: scale down. Within the pixel limit but a heavy file: recompress at the same size.
		$recompress = max( $meta['width'], $meta['height'] ) <= $max;
		if ( $recompress && ! self::heavy( $id, $meta ) ) {
			update_post_meta( $id, self::CHECKED, $key );
			return 'kept';
		}
		$items = Sidcraft_RankBoost_ImageCDN::items( $id );
		if ( $items && ! $cdn ) { return 'skipped'; }
		$old     = get_attached_file( $id, true );
		$rel     = (string) get_post_meta( $id, '_wp_attached_file', true );
		$fetched = false;
		if ( $old && ! file_exists( $old ) && isset( $items[ $rel ] ) ) {
			$fetched = Sidcraft_RankBoost_ImageCDN::fetch( $items[ $rel ] );
			if ( is_wp_error( $fetched ) ) { return $fetched; }
		}
		if ( ! $old || ! file_exists( $old ) ) { return new WP_Error( 'sidcraft_resize', __( 'A picture file is missing.', 'sidcraft-search-boost-suite' ) ); }
		$result = self::shrink( $id, $old, $meta, $max, $key, $recompress, true );
		// A file brought back only to be read goes away again; it is still in cloud storage.
		if ( true === $fetched && file_exists( $old ) ) { wp_delete_file( $old ); }
		return $result;
	}

	private static function shrink( $id, $old, array &$meta, $max, $key, $recompress = false, $save_meta = true ) {
		$editor = wp_get_image_editor( $old );
		if ( is_wp_error( $editor ) ) { return $editor; }
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) { $editor->maybe_exif_rotate(); }
		if ( ! $recompress ) {
			$done = $editor->resize( $max, $max, false );
			if ( is_wp_error( $done ) ) { return $done; }
		}
		$editor->set_quality( 82 );
		$info = pathinfo( $old );
		$name = wp_unique_filename( $info['dirname'], preg_replace( '/(-scaled|-sized-\d+|-opt)$/', '', $info['filename'] ) . ( $recompress ? '-opt' : '-sized-' . $max ) . '.' . $info['extension'] );
		$new  = trailingslashit( $info['dirname'] ) . $name;
		$save = $editor->save( $new );
		if ( is_wp_error( $save ) ) { return $save; }
		$new = $save['path'];
		clearstatcache();
		if ( filesize( $new ) >= filesize( $old ) ) { // Not worth it.
			wp_delete_file( $new );
			update_post_meta( $id, self::CHECKED, $key );
			return 'kept';
		}

		// Keep the replaced file on record, so deleting the picture from the library removes it too.
		if ( empty( $meta['original_image'] ) ) {
			$meta['original_image'] = wp_basename( $old );
		} else {
			$backup = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
			$backup = is_array( $backup ) ? $backup : array();
			$backup[ 'sbs-full-' . $meta['width'] ] = array( 'file' => wp_basename( $old ), 'width' => $meta['width'], 'height' => $meta['height'] );
			update_post_meta( $id, '_wp_attachment_backup_sizes', $backup );
		}
		$replaced   = (array) get_post_meta( $id, self::REPLACED, true );
		$replaced[] = wp_basename( $old );
		update_post_meta( $id, self::REPLACED, array_values( array_unique( array_filter( $replaced ) ) ) );

		$meta['width']    = $save['width'];
		$meta['height']   = $save['height'];
		$meta['filesize'] = filesize( $new );
		$meta['file']     = _wp_relative_upload_path( $new );
		update_attached_file( $id, $new );
		update_post_meta( $id, self::CHECKED, $key );
		delete_post_meta( $id, Sidcraft_RankBoost_ImageCDN::META );
		$format = Sidcraft_RankBoost_ImageOpt::all()['format'];
		if ( '' !== $format ) { Sidcraft_RankBoost_ImageOpt::make_copy( $new, $format ); }
		// For offloaded pictures this also makes the offload plugin upload the new file. A new upload is saved by WordPress itself right after the filter returns.
		if ( $save_meta ) { wp_update_attachment_metadata( $id, $meta ); }
		return 'resized';
	}

	/** Pictures not yet checked against this width limit. */
	public static function waiting( $max, $cdn ) {
		$ids = get_posts( array(
			'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png' ), 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true, 'cache_results' => false, 'update_post_meta_cache' => false, 'update_post_term_cache' => false,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- finds pictures not yet checked; only on this screen.
			'meta_query' => array( 'relation' => 'OR', array( 'key' => self::CHECKED, 'compare' => 'NOT EXISTS' ), array( 'key' => self::CHECKED, 'value' => self::key( $max ), 'compare' => '!=' ) ),
		) );
		$bad = self::failed( $max );
		if ( $bad ) { $ids = array_values( array_diff( $ids, array_keys( $bad ) ) ); }
		if ( $cdn || ! Sidcraft_RankBoost_ImageCDN::available() ) { return $ids; }
		SidCM_DB::prime( $ids );
		return array_values( array_filter( $ids, function ( $id ) { return ! Sidcraft_RankBoost_ImageCDN::items( $id ); } ) );
	}

	/** Page content that still points at a replaced full-size file gets the resized one. */
	public static function swap( $html ) {
		if ( is_admin() || false === strpos( $html, 'wp-image-' ) ) { return $html; }
		return preg_replace_callback( '/<img\b[^>]*\bwp-image-(\d+)\b[^>]*>/i', function ( $m ) {
			$id       = (int) $m[1];
			$replaced = get_post_meta( $id, self::REPLACED, true );
			if ( ! is_array( $replaced ) || ! $replaced ) { return $m[0]; }
			$tag   = $m[0];
			$rel   = (string) get_post_meta( $id, '_wp_attached_file', true );
			$new   = esc_attr( wp_basename( $rel ) ); // The name is put into markup, so it is escaped here.
			$items = Sidcraft_RankBoost_ImageCDN::items( $id );
			$dir   = '.' === dirname( $rel ) ? '' : dirname( $rel ) . '/';
			foreach ( $replaced as $old ) {
				if ( isset( $items[ $dir . $old ] ) ) {
					if ( ! isset( $items[ $rel ] ) ) { continue; } // The new file is not in cloud storage (yet).
					if ( '' !== $items[ $dir . $old ]['public_url'] ) {
						$tag = str_replace( array( $items[ $dir . $old ]['public_url'], esc_url( $items[ $dir . $old ]['public_url'] ) ), esc_url( SidCM_Delivery::item_final_url( $items[ $rel ] ) ), $tag );
					}
				}
				$tag = preg_replace( '#/' . preg_quote( $old, '#' ) . '(?=["\'\s?,])#', '/' . $new, $tag );
			}
			return $tag;
		}, $html );
	}
}
