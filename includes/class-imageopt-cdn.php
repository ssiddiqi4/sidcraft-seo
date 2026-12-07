<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * WebP or AVIF copies for pictures that Sidcraft Cloud Media Offload has moved to cloud storage.
 * Each copy is uploaded next to its picture and listed in the offload plugin's own file table,
 * so that plugin serves, restores and deletes the copy together with the picture.
 */
class Sidcraft_RankBoost_ImageCDN {
	const META = '_sidcraft_rankboost_opt_cdn';

	/** Whether the offload plugin is loaded with the parts used here. */
	public static function available() {
		return class_exists( 'SidCM_DB' ) && class_exists( 'SidCM_Offloader' ) && class_exists( 'SidCM_Delivery' ) && class_exists( 'SidCM_Providers' ) && class_exists( 'SidCM_Settings' );
	}

	public static function items( $id ) { return self::available() ? (array) SidCM_DB::get_items( $id ) : array(); }

	/** Bring one file back from cloud storage when it is no longer on this site. Returns true when it was fetched. */
	public static function fetch( array $item ) {
		$abs = SidCM_Offloader::abs_path( $item['rel_path'] );
		if ( file_exists( $abs ) ) { return false; }
		$provider = SidCM_Providers::get( $item['provider'] );
		if ( ! $provider || ! $provider->is_connected() || ! $provider->can_download() ) { return new WP_Error( 'sidcraft_cdn', __( 'The storage account holding the picture is not connected.', 'sidcraft-search-boost-suite' ) ); }
		wp_mkdir_p( dirname( $abs ) );
		$res = $provider->download_to( $item['remote_id'], $abs );
		if ( is_wp_error( $res ) ) { return $res; }
		return file_exists( $abs ) ? true : new WP_Error( 'sidcraft_cdn', __( 'The picture could not be downloaded from cloud storage.', 'sidcraft-search-boost-suite' ) );
	}

	/** Make and upload the missing copies of one offloaded picture. Returns true or WP_Error. */
	public static function sync( $id, $format ) {
		if ( ! in_array( get_post_mime_type( $id ), array( 'image/jpeg', 'image/png' ), true ) ) { return true; }
		$items = self::items( $id );
		$error = null;
		foreach ( $items as $rel => $item ) {
			$size = (string) $item['size_name'];
			if ( ! preg_match( '/\.(jpe?g|png)$/i', $rel ) || 0 === strpos( $size, 'backup-' ) || isset( $items[ $rel . '.' . $format ] ) ) { continue; }
			$provider = SidCM_Providers::get( $item['provider'] );
			if ( ! $provider || ! $provider->is_connected() ) { $error = new WP_Error( 'sidcraft_cdn', __( 'The storage account holding the picture is not connected.', 'sidcraft-search-boost-suite' ) ); continue; }
			$abs     = SidCM_Offloader::abs_path( $rel );
			$copy    = $abs . '.' . $format;
			$fetched = false;
			if ( ! file_exists( $copy ) ) {
				$fetched = self::fetch( $item );
				if ( is_wp_error( $fetched ) ) { $error = $fetched; continue; }
				Sidcraft_RankBoost_ImageOpt::make_copy( $abs, $format );
			}
			if ( file_exists( $copy ) ) { // Absent when it would not have been smaller.
				$res = $provider->upload( $copy, SidCM_Offloader::remote_path( $rel . '.' . $format ), 'image/' . $format, 'replace' );
				if ( is_wp_error( $res ) ) {
					$error = $res;
				} else {
					$public = '';
					if ( 'public' === SidCM_Settings::get( 'delivery' ) && $provider->supports_public_links() && ! SidCM_Offloader::instance()->is_protected( $id ) ) {
						$link   = $provider->get_public_url( $res['id'], 'image/' . $format );
						$public = is_wp_error( $link ) ? '' : $link;
					}
					SidCM_DB::insert_item( array(
						'attachment_id' => $id, 'rel_path' => $rel . '.' . $format, 'size_name' => 'sbs-' . $format, 'provider' => $provider->slug(),
						'remote_id' => $res['id'], 'remote_path' => $res['path'], 'public_url' => $public, 'filesize' => (int) $res['size'], 'local_removed' => (int) $item['local_removed'],
					) );
					if ( (int) $item['local_removed'] ) { wp_delete_file( $copy ); }
				}
			}
			if ( true === $fetched ) { wp_delete_file( $abs ); }
		}
		if ( $error ) { return $error; }
		update_post_meta( $id, self::META, $format );
		return true;
	}

	/** Offloaded JPEG and PNG pictures that have not had their copies uploaded. */
	public static function waiting( $format ) {
		if ( ! self::available() ) { return array(); }
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- joins the offload plugin's own table; only on this screen.
		return array_map( 'intval', (array) $wpdb->get_col( $wpdb->prepare(
			"SELECT DISTINCT p.ID FROM {$wpdb->posts} p INNER JOIN %i i ON i.attachment_id = p.ID LEFT JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = %s WHERE p.post_type = 'attachment' AND p.post_mime_type IN ('image/jpeg','image/png') AND ( m.meta_value IS NULL OR m.meta_value <> %s ) ORDER BY p.ID DESC",
			SidCM_DB::items_table(), self::META, $format
		) ) );
	}

	/**
	 * For the picture addresses on a page that belong to offloaded files: address => address of the
	 * uploaded copy, or the address itself when there is no copy. Other addresses are left out.
	 */
	public static function map( array $urls, $format ) {
		if ( ! self::available() || ! $urls ) { return array(); }
		$rels  = array();
		$other = array();
		foreach ( $urls as $url ) {
			$rel = SidCM_Delivery::rel_from_upload_url( $url );
			if ( ! $rel ) { $rel = SidCM_Delivery::rel_from_endpoint( $url ); }
			if ( $rel ) { $rels[ $url ] = $rel; } else { $other[] = $url; }
		}
		if ( $other && 'public' === SidCM_Settings::get( 'delivery' ) ) { // Direct cloud or CDN links.
			global $wpdb;
			foreach ( array_chunk( $other, 100 ) as $chunk ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- one placeholder per address.
				$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT rel_path, public_url FROM %i WHERE public_url IN (' . implode( ',', array_fill( 0, count( $chunk ), '%s' ) ) . ')', array_merge( array( SidCM_DB::items_table() ), $chunk ) ), ARRAY_A );
				foreach ( (array) $rows as $row ) { $rels[ $row['public_url'] ] = $row['rel_path']; }
			}
		}
		if ( ! $rels ) { return array(); }
		$wanted = array();
		foreach ( $rels as $rel ) { $wanted[] = $rel; $wanted[] = $rel . '.' . $format; }
		$items = SidCM_DB::get_items_by_rels( $wanted );
		$out   = array();
		foreach ( $rels as $url => $rel ) {
			if ( ! isset( $items[ $rel ] ) ) { continue; }
			$copy        = $rel . '.' . $format;
			$out[ $url ] = isset( $items[ $copy ] ) ? SidCM_Delivery::item_final_url( $items[ $copy ] ) : $url;
		}
		return $out;
	}
}
