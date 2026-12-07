<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Resizing for pictures already in the library. A smaller copy becomes the picture WordPress shows;
 * the file it replaces stays where it was.
 */
class Sidcraft_RankBoost_ImageResize {
	const CHECKED  = '_sidcraft_rankboost_sized'; // Width limit the picture was last checked against.
	const REPLACED = '_sidcraft_rankboost_oldfull'; // File names that were the full size before.

	public static function init() {
		// Before WordPress adds srcset (priority 10+) and before the offload plugin rewrites addresses (99).
		add_filter( 'the_content', array( __CLASS__, 'swap' ), 9 );
	}

	/** Resize one picture. Returns "resized", "kept" (nothing to do), "skipped" (left for later) or WP_Error. */
	public static function resize( $id, $max, $cdn ) {
		$meta = wp_get_attachment_metadata( $id );
		if ( empty( $meta['width'] ) || empty( $meta['height'] ) || max( $meta['width'], $meta['height'] ) <= $max || ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) {
			update_post_meta( $id, self::CHECKED, $max );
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
		$result = self::shrink( $id, $old, $meta, $max );
		// A file brought back only to be read goes away again; it is still in cloud storage.
		if ( true === $fetched && file_exists( $old ) ) { wp_delete_file( $old ); }
		return $result;
	}

	private static function shrink( $id, $old, array $meta, $max ) {
		$editor = wp_get_image_editor( $old );
		if ( is_wp_error( $editor ) ) { return $editor; }
		if ( method_exists( $editor, 'maybe_exif_rotate' ) ) { $editor->maybe_exif_rotate(); }
		$done = $editor->resize( $max, $max, false );
		if ( is_wp_error( $done ) ) { return $done; }
		$editor->set_quality( 82 );
		$info = pathinfo( $old );
		$name = wp_unique_filename( $info['dirname'], preg_replace( '/(-scaled|-sized-\d+)$/', '', $info['filename'] ) . '-sized-' . $max . '.' . $info['extension'] );
		$new  = trailingslashit( $info['dirname'] ) . $name;
		$save = $editor->save( $new );
		if ( is_wp_error( $save ) ) { return $save; }
		$new = $save['path'];
		clearstatcache();
		if ( filesize( $new ) >= filesize( $old ) ) { // Not worth it.
			wp_delete_file( $new );
			update_post_meta( $id, self::CHECKED, $max );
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
		update_post_meta( $id, self::CHECKED, $max );
		delete_post_meta( $id, Sidcraft_RankBoost_ImageCDN::META );
		$format = Sidcraft_RankBoost_ImageOpt::all()['format'];
		if ( '' !== $format ) { Sidcraft_RankBoost_ImageOpt::make_copy( $new, $format ); }
		// For offloaded pictures this also makes the offload plugin upload the new file.
		wp_update_attachment_metadata( $id, $meta );
		return 'resized';
	}

	/** Pictures not yet checked against this width limit. */
	public static function waiting( $max, $cdn ) {
		$ids = get_posts( array(
			'post_type' => 'attachment', 'post_status' => 'inherit', 'post_mime_type' => array( 'image/jpeg', 'image/png' ), 'posts_per_page' => -1, 'fields' => 'ids', 'no_found_rows' => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- finds pictures not yet checked; only on this screen.
			'meta_query' => array( 'relation' => 'OR', array( 'key' => self::CHECKED, 'compare' => 'NOT EXISTS' ), array( 'key' => self::CHECKED, 'value' => $max, 'compare' => '!=' ) ),
		) );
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
			$new   = wp_basename( $rel );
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
