<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Where a picture is used, and changing its file name and alt text there.
 * Renaming moves every file of the picture, rewrites its address in the database and adds redirects
 * from the old addresses.
 */
class Sidcraft_RankBoost_ImageRename {
	const NONCE = 'sidcraft_rankboost_imagerename';

	public static function init() {
		if ( is_admin() ) { add_action( 'admin_post_sidcraft_rankboost_imagerename', array( __CLASS__, 'submit' ) ); }
	}

	/* ---------- files of a picture ---------- */

	/** Every file name that belongs to the picture (all in one folder). */
	private static function names( $id ) {
		$meta  = wp_get_attachment_metadata( $id );
		$names = array( wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ) );
		if ( ! empty( $meta['original_image'] ) ) { $names[] = $meta['original_image']; }
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $s ) { $names[] = $s['file'] ?? ''; }
		foreach ( (array) get_post_meta( $id, '_wp_attachment_backup_sizes', true ) as $s ) { $names[] = $s['file'] ?? ''; }
		foreach ( (array) get_post_meta( $id, Sidcraft_RankBoost_ImageResize::REPLACED, true ) as $n ) { $names[] = $n; }
		return array_values( array_unique( array_filter( array_map( 'wp_basename', array_filter( $names, 'is_string' ) ) ) ) );
	}

	/** The part of the file names that the owner chooses: "photo" for photo-scaled.jpg and photo-300x200.jpg. */
	public static function stem( $id ) {
		$meta = wp_get_attachment_metadata( $id );
		$base = ! empty( $meta['original_image'] ) ? $meta['original_image'] : (string) get_post_meta( $id, '_wp_attached_file', true );
		return preg_replace( '/-(scaled|sized-\d+)$/', '', pathinfo( wp_basename( $base ), PATHINFO_FILENAME ) );
	}

	private static function folder( $id ) {
		$dir = dirname( (string) get_post_meta( $id, '_wp_attached_file', true ) );
		return '.' === $dir ? '' : trailingslashit( $dir );
	}

	/** Why the file cannot be renamed, or an empty string. */
	public static function blocked( $id ) {
		$rel = (string) get_post_meta( $id, '_wp_attached_file', true );
		if ( '' === $rel || path_is_absolute( $rel ) ) { return __( 'This file is stored outside the uploads folder.', 'sidcraft-search-boost-suite' ); }
		if ( Sidcraft_RankBoost_ImageCDN::items( $id ) ) { return __( 'This picture is in cloud storage. Bring it back with Cloud Media Offload to rename it.', 'sidcraft-search-boost-suite' ); }
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- one lookup before renaming.
		if ( (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s", $rel ) ) > 1 ) { return __( 'Another library entry uses the same file.', 'sidcraft-search-boost-suite' ); }
		return '';
	}

	/* ---------- where it is used ---------- */

	/** Matches an address of the picture, also written with escaped slashes (as page builders store it). */
	private static function pattern( $id, array $names ) {
		$up    = wp_get_upload_dir();
		$path  = trim( (string) wp_parse_url( $up['baseurl'], PHP_URL_PATH ), '/' ) . '/' . self::folder( $id );
		$parts = array_map( function ( $p ) { return preg_quote( $p, '#' ); }, explode( '/', trim( $path, '/' ) ) );
		$any   = array();
		foreach ( $names as $n ) { $any[] = preg_quote( $n, '#' ); if ( rawurlencode( $n ) !== $n ) { $any[] = preg_quote( rawurlencode( $n ), '#' ); } }
		return '#(' . implode( '\\\\*/', $parts ) . '\\\\*/)(' . implode( '|', $any ) . ')(?![\w-])#';
	}

	/** Posts and pages that show the picture: ID => how. */
	public static function used_on( $id ) {
		global $wpdb;
		$names = self::names( $id );
		if ( ! $names ) { return array(); }
		$re    = self::pattern( $id, $names );
		$stem  = '%' . $wpdb->esc_like( self::stem( $id ) ) . '%';
		$class = '/wp-image-' . (int) $id . '(?!\d)/';
		$found = array();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- searches content for one file; only on this screen.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment') AND post_status NOT IN ('trash','auto-draft') AND (post_content LIKE %s OR post_excerpt LIKE %s OR post_content LIKE %s) LIMIT 200", $stem, $stem, '%' . $wpdb->esc_like( 'wp-image-' . (int) $id ) . '%' ) );
		foreach ( (array) $rows as $r ) {
			if ( preg_match( $re, $r->post_content . ' ' . $r->post_excerpt ) || preg_match( $class, $r->post_content ) ) { $found[ (int) $r->ID ] = __( 'in the content', 'sidcraft-search-boost-suite' ); }
		}
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT m.post_id, m.meta_key, m.meta_value FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE p.post_type NOT IN ('revision','attachment') AND p.post_status NOT IN ('trash','auto-draft') AND ((m.meta_key = '_thumbnail_id' AND m.meta_value = %s) OR (m.meta_key = '_product_image_gallery' AND m.meta_value <> '') OR m.meta_value LIKE %s) LIMIT 1000", (string) $id, $stem ) );
		foreach ( (array) $rows as $r ) {
			$pid = (int) $r->post_id;
			if ( isset( $found[ $pid ] ) ) { continue; }
			if ( '_thumbnail_id' === $r->meta_key ) { $found[ $pid ] = __( 'featured image', 'sidcraft-search-boost-suite' ); }
			elseif ( '_product_image_gallery' === $r->meta_key ) { if ( in_array( (int) $id, array_map( 'intval', explode( ',', $r->meta_value ) ), true ) ) { $found[ $pid ] = __( 'product gallery', 'sidcraft-search-boost-suite' ); } }
			elseif ( preg_match( $re, $r->meta_value ) ) { $found[ $pid ] = '_sidsyn_document_data' === $r->meta_key ? __( 'page builder', 'sidcraft-search-boost-suite' ) : __( 'page settings', 'sidcraft-search-boost-suite' ); }
		}
		// phpcs:enable
		return $found;
	}

	/* ---------- alt text ---------- */

	/** Save the alt text on the picture and, when asked, wherever pages already show it (or on page $only alone). Returns the number of pages changed. */
	public static function set_alt( $id, $alt, $on_pages, $only = 0 ) {
		update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( $alt ) );
		if ( ! $on_pages || '' === $alt ) { return 0; }
		global $wpdb;
		$re      = self::pattern( $id, self::names( $id ) );
		$class   = '/wp-image-' . (int) $id . '(?!\d)/';
		$changed = 0;
		foreach ( $only ? array( $only ) : array_keys( self::used_on( $id ) ) as $pid ) {
			$post = get_post( $pid );
			$did  = false;
			$new  = preg_replace_callback( '/<img\b[^>]*>/i', function ( $m ) use ( $re, $class, $alt ) {
				if ( ! preg_match( $class, $m[0] ) && ! preg_match( $re, $m[0] ) ) { return $m[0]; }
				$attr = 'alt="' . esc_attr( $alt ) . '"';
				if ( preg_match( '/\salt\s*=\s*(["\']).*?\1/is', $m[0] ) ) { return preg_replace_callback( '/\salt\s*=\s*(["\']).*?\1/is', function () use ( $attr ) { return ' ' . $attr; }, $m[0], 1 ); }
				return preg_replace_callback( '/<img\b/i', function ( $t ) use ( $attr ) { return $t[0] . ' ' . $attr; }, $m[0], 1 );
			}, $post->post_content );
			if ( null !== $new && $new !== $post->post_content ) {
				$wpdb->update( $wpdb->posts, array( 'post_content' => $new ), array( 'ID' => $pid ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- changes only the alt attribute.
				$did = true;
			}
			// Sidcraft Page Builder keeps its own copy of each picture's alt text.
			$data = json_decode( (string) get_post_meta( $pid, '_sidsyn_document_data', true ) );
			if ( $data && self::builder_alt( $data, (int) $id, $re, $alt ) ) {
				update_post_meta( $pid, '_sidsyn_document_data', wp_slash( wp_json_encode( $data ) ) );
				$did = true;
			}
			if ( $did ) { clean_post_cache( $pid ); $changed++; }
		}
		return $changed;
	}

	private static function builder_alt( $node, $id, $re, $alt ) {
		$did = false;
		if ( is_object( $node ) && property_exists( $node, 'alt' ) ) {
			$mine = isset( $node->image_id ) && (int) $node->image_id === $id;
			foreach ( array( 'url', 'src' ) as $k ) { if ( isset( $node->$k ) && is_string( $node->$k ) && preg_match( $re, $node->$k ) ) { $mine = true; } }
			if ( $mine && $node->alt !== $alt ) { $node->alt = $alt; $did = true; }
		}
		if ( is_object( $node ) || is_array( $node ) ) {
			foreach ( $node as $child ) { if ( ( is_object( $child ) || is_array( $child ) ) && self::builder_alt( $child, $id, $re, $alt ) ) { $did = true; } }
		}
		return $did;
	}

	/* ---------- renaming ---------- */

	private static function replace( $value, $re, array $map ) {
		if ( is_string( $value ) ) {
			$new = preg_replace_callback( $re, function ( $m ) use ( $map ) { return $m[1] . ( $map[ $m[2] ] ?? $m[2] ); }, $value );
			return null === $new ? $value : $new;
		}
		if ( is_array( $value ) ) { foreach ( $value as $k => $v ) { $value[ $k ] = self::replace( $v, $re, $map ); } }
		elseif ( $value instanceof stdClass ) { foreach ( get_object_vars( $value ) as $k => $v ) { $value->$k = self::replace( $v, $re, $map ); } }
		return $value;
	}

	/** Rename every file of the picture to a new stem. Returns the number of database entries updated, or WP_Error. */
	public static function rename( $id, $wanted ) {
		$why = self::blocked( $id );
		if ( '' !== $why ) { return new WP_Error( 'sidcraft_rename', $why ); }
		$ext  = pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_EXTENSION );
		$new  = pathinfo( Sidcraft_RankBoost_ImageOpt::tidy_name( sanitize_file_name( $wanted . '.' . $ext ) ), PATHINFO_FILENAME );
		$new  = preg_replace( '/(-(scaled|sized-\d+|\d+x\d+))+$/', '', $new ); // Endings WordPress gives its own files.
		$stem = self::stem( $id );
		if ( '' === $new ) { return new WP_Error( 'sidcraft_rename', __( 'Type a file name using letters or numbers.', 'sidcraft-search-boost-suite' ) ); }
		if ( $new === $stem ) { return 0; }

		$up    = wp_get_upload_dir();
		$dir   = trailingslashit( $up['basedir'] ) . self::folder( $id );
		$map   = array(); // Old name => new name.
		$moves = array(); // Old path => new path.
		foreach ( self::names( $id ) as $name ) {
			if ( 0 !== strpos( $name, $stem ) ) { continue; }
			$target = $new . substr( $name, strlen( $stem ) );
			foreach ( array( '', '.webp', '.avif' ) as $copy ) {
				if ( ! file_exists( $dir . $name . $copy ) ) { continue; }
				if ( file_exists( $dir . $target . $copy ) && 0 !== strcasecmp( $name, $target ) ) { return new WP_Error( 'sidcraft_rename', __( 'A file with that name already exists in the same folder. Choose another name.', 'sidcraft-search-boost-suite' ) ); }
				$moves[ $dir . $name . $copy ] = $dir . $target . $copy;
			}
			$map[ $name ] = $target;
			if ( rawurlencode( $name ) !== $name ) { $map[ rawurlencode( $name ) ] = rawurlencode( $target ); }
		}
		if ( ! $moves ) { return new WP_Error( 'sidcraft_rename', __( 'The picture file was not found on this site.', 'sidcraft-search-boost-suite' ) ); }
		$re = self::pattern( $id, self::names( $id ) );

		$done = array();
		foreach ( $moves as $from => $to ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- a move within the uploads folder.
			if ( ! rename( $from, $to ) ) {
				foreach ( $done as $f => $t ) { rename( $t, $f ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- put them back.
				return new WP_Error( 'sidcraft_rename', __( 'A file could not be renamed. Nothing was changed.', 'sidcraft-search-boost-suite' ) );
			}
			$done[ $from ] = $to;
		}

		// The library's own records hold bare file names.
		$swap = function ( $n ) use ( $map ) { return $map[ $n ] ?? $n; };
		$meta = wp_get_attachment_metadata( $id );
		$rel  = self::folder( $id ) . $swap( wp_basename( (string) get_post_meta( $id, '_wp_attached_file', true ) ) );
		if ( ! empty( $meta['file'] ) ) { $meta['file'] = $rel; }
		if ( ! empty( $meta['original_image'] ) ) { $meta['original_image'] = $swap( $meta['original_image'] ); }
		foreach ( (array) ( $meta['sizes'] ?? array() ) as $k => $s ) { $meta['sizes'][ $k ]['file'] = $swap( $s['file'] ); }
		$backup = get_post_meta( $id, '_wp_attachment_backup_sizes', true );
		if ( is_array( $backup ) ) {
			foreach ( $backup as $k => $s ) { $backup[ $k ]['file'] = $swap( $s['file'] ); }
			update_post_meta( $id, '_wp_attachment_backup_sizes', $backup );
		}
		$old = get_post_meta( $id, Sidcraft_RankBoost_ImageResize::REPLACED, true );
		if ( is_array( $old ) ) { update_post_meta( $id, Sidcraft_RankBoost_ImageResize::REPLACED, array_map( $swap, $old ) ); }
		update_post_meta( $id, '_wp_attached_file', wp_slash( $rel ) );
		wp_update_attachment_metadata( $id, $meta );

		$count = self::rewrite_database( $id, $stem, $re, $map );

		// Links from other sites and search engines keep working.
		$folder_url = trailingslashit( $up['baseurl'] ) . self::folder( $id );
		foreach ( $map as $from => $to ) {
			if ( false === strpos( $from, '%' ) ) { Sidcraft_RankBoost_Redirects::add( $folder_url . $from, $folder_url . $to, 1, 301, 'exact', false, false, __( 'Renamed images', 'sidcraft-search-boost-suite' ) ); }
		}
		clean_post_cache( $id );
		Sidcraft_RankBoost_Cache::clear_all();
		return $count;
	}

	private static function rewrite_database( $id, $stem, $re, array $map ) {
		global $wpdb;
		$like  = '%' . $wpdb->esc_like( $stem ) . '%';
		$count = 0;
		// phpcs:disable WordPress.DB.DirectDatabaseQuery -- search and replace of one file's address.
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( "SELECT ID, post_content, post_excerpt FROM {$wpdb->posts} WHERE post_type NOT IN ('revision','attachment') AND (post_content LIKE %s OR post_excerpt LIKE %s)", $like, $like ) ) as $r ) {
			$content = self::replace( $r->post_content, $re, $map );
			$excerpt = self::replace( $r->post_excerpt, $re, $map );
			if ( $content === $r->post_content && $excerpt === $r->post_excerpt ) { continue; }
			$wpdb->update( $wpdb->posts, array( 'post_content' => $content, 'post_excerpt' => $excerpt ), array( 'ID' => $r->ID ) );
			clean_post_cache( (int) $r->ID );
			$count++;
		}
		foreach ( array( 'post' => $wpdb->postmeta, 'term' => $wpdb->termmeta ) as $type => $table ) {
			$column = $type . '_id';
			foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT meta_id, %i AS object_id, meta_key FROM %i WHERE meta_value LIKE %s', $column, $table, $like ) ) as $r ) {
				$row = get_metadata_by_mid( $type, $r->meta_id );
				if ( ! $row || ( 'post' === $type && (int) $r->object_id === (int) $id ) ) { continue; }
				$value = is_object( $row->meta_value ) ? clone $row->meta_value : $row->meta_value;
				$value = self::replace( $value, $re, $map );
				if ( $value == $row->meta_value ) { continue; } // phpcs:ignore Universal.Operators.StrictComparisons -- compares objects by content.
				update_metadata_by_mid( $type, $r->meta_id, $value ); // Unlike update_post_meta(), this does not unslash.
				$count++;
			}
		}
		// Widgets, theme settings and the like.
		foreach ( (array) $wpdb->get_col( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_value LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s", $like, '%' . $wpdb->esc_like( '_transient' ) . '%', $wpdb->esc_like( 'sidcraft_rankboost_redirect' ) . '%' ) ) as $name ) {
			$was = get_option( $name );
			$now = self::replace( is_object( $was ) ? clone $was : $was, $re, $map );
			if ( $now != $was && update_option( $name, $now ) ) { $count++; } // phpcs:ignore Universal.Operators.StrictComparisons -- compares objects by content.
		}
		// phpcs:enable
		return $count;
	}

	/* ---------- screen ---------- */

	/** "Used on" cell. */
	public static function used_cell( $id ) {
		$used = self::used_on( $id );
		if ( ! $used ) { return esc_html__( 'Not found on any page', 'sidcraft-search-boost-suite' ); }
		$out = array();
		foreach ( array_slice( $used, 0, 5, true ) as $pid => $how ) {
			$title = get_the_title( $pid );
			$edit  = (string) get_edit_post_link( $pid, 'raw' );
			$view  = is_post_type_viewable( (string) get_post_type( $pid ) ) ? ' · <a href="' . esc_url( (string) get_permalink( $pid ) ) . '" target="_blank" rel="noopener">' . esc_html__( 'view', 'sidcraft-search-boost-suite' ) . '</a>' : '';
			$view .= ' · <a href="' . esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=imageopt&imgpost=' . (int) $pid ) ) . '#sbs-page-pictures">' . esc_html__( 'edit its pictures', 'sidcraft-search-boost-suite' ) . '</a>';
			$out[] = '<a href="' . esc_url( $edit ) . '">' . esc_html( '' !== $title ? $title : '#' . $pid ) . '</a> <span class="description">(' . esc_html( $how ) . ')</span>' . $view;
		}
		if ( count( $used ) > 5 ) {
			/* translators: %d: number of pages */
			$out[] = esc_html( sprintf( __( 'and %d more', 'sidcraft-search-boost-suite' ), count( $used ) - 5 ) );
		}
		return implode( '<br>', $out );
	}

	/** The name and alt text form, folded away until opened. */
	public static function form( $id, $paged ) {
		$why = self::blocked( $id );
		$ext = pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_EXTENSION );
		$h   = '<details><summary class="button button-small">' . esc_html__( 'Edit name and alt text', 'sidcraft-search-boost-suite' ) . '</summary>';
		$h  .= '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" style="margin-top:8px;min-width:260px">' . wp_nonce_field( self::NONCE, '_wpnonce', true, false );
		$h  .= '<input type="hidden" name="action" value="sidcraft_rankboost_imagerename"><input type="hidden" name="id" value="' . (int) $id . '"><input type="hidden" name="imgpage" value="' . (int) $paged . '">';
		if ( '' === $why ) {
			$h .= '<p><label>' . esc_html__( 'File name', 'sidcraft-search-boost-suite' ) . '<br><input type="text" name="name" class="regular-text" style="width:80%" value="' . esc_attr( self::stem( $id ) ) . '"> <span class="description">.' . esc_html( $ext ) . '</span></label></p>';
		} else {
			$h .= '<p class="description">' . esc_html( $why ) . '</p>';
		}
		$h .= '<p><label>' . esc_html__( 'Alt text', 'sidcraft-search-boost-suite' ) . '<br><input type="text" name="alt" class="regular-text" style="width:100%" value="' . esc_attr( (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) ) . '"></label></p>';
		$h .= '<p><label><input type="checkbox" name="on_pages" value="1" checked> ' . esc_html__( 'Also use this alt text where pages already show the picture', 'sidcraft-search-boost-suite' ) . '</label></p>';
		return $h . '<p><button class="button button-primary">' . esc_html__( 'Save', 'sidcraft-search-boost-suite' ) . '</button></p></form></details>';
	}

	/* ---------- the pictures on one page ---------- */

	/** Library pictures a page shows: ID => the alt text it shows now. "other" counts pictures not in the library. */
	public static function pictures_on( $post, &$other = 0 ) {
		$post = get_post( $post );
		$ids  = array();
		$urls = array();
		$text = $post->post_content . ' ' . str_replace( '\\/', '/', (string) get_post_meta( $post->ID, '_sidsyn_document_data', true ) );
		if ( preg_match_all( '/wp-image-(\d+)/', $text, $m ) ) { $ids = $m[1]; }
		if ( preg_match_all( '/"image_id"\s*:\s*"?(\d+)/', $text, $m ) ) { $ids = array_merge( $ids, $m[1] ); }
		if ( preg_match_all( '#(?:https?:)?//[^\s"\'<>()\\\\,]+\.(?:jpe?g|png|gif|webp|avif)#i', $text, $m ) ) { $urls = array_unique( $m[0] ); }
		$ids[] = get_post_thumbnail_id( $post );
		$ids   = array_merge( $ids, explode( ',', (string) get_post_meta( $post->ID, '_product_image_gallery', true ) ) );
		foreach ( $urls as $url ) {
			$id = self::id_from_url( $url );
			if ( $id ) { $ids[] = $id; } else { $other++; }
		}
		$out = array();
		foreach ( array_unique( array_filter( array_map( 'intval', $ids ) ) ) as $id ) {
			if ( ! wp_attachment_is_image( $id ) ) { continue; }
			$out[ $id ] = self::alt_on( $post, $id );
		}
		return $out;
	}

	/** The library picture behind an address, including the address of one of its smaller sizes. */
	private static function id_from_url( $url ) {
		global $wpdb;
		$up   = wp_get_upload_dir();
		$base = preg_replace( '#^https?:#', '', trailingslashit( $up['baseurl'] ) );
		$url  = preg_replace( '#^https?:#', '', $url );
		if ( 0 !== strpos( $url, $base ) ) { return (int) attachment_url_to_postid( $url ); } // For example a cloud storage address.
		$rel   = rawurldecode( substr( $url, strlen( $base ) ) );
		$plain = preg_replace( '/-\d+x\d+(?=\.\w+$)/', '', $rel );
		foreach ( array_unique( array( $rel, $plain, preg_replace( '/(?=\.\w+$)/', '-scaled', $plain ) ) ) as $try ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- looks up one file; only on this screen.
			$id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value = %s LIMIT 1", $try ) );
			if ( $id ) { return $id; }
		}
		// Resized, edited and original files are only named in the picture's details.
		$folder = '.' === dirname( $rel ) ? '' : dirname( $rel ) . '/';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery -- looks up one file; only on this screen.
		$rows = $wpdb->get_col( $wpdb->prepare( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attachment_metadata' AND meta_value LIKE %s LIMIT 20", '%' . $wpdb->esc_like( '"' . wp_basename( $rel ) . '"' ) . '%' ) );
		foreach ( $rows as $id ) { if ( self::folder( $id ) === $folder ) { return (int) $id; } }
		return 0;
	}

	private static function alt_on( $post, $id ) {
		$re = self::pattern( $id, self::names( $id ) );
		if ( preg_match_all( '/<img\b[^>]*>/i', $post->post_content, $m ) ) {
			foreach ( $m[0] as $tag ) {
				if ( ( preg_match( '/wp-image-' . (int) $id . '(?!\d)/', $tag ) || preg_match( $re, $tag ) ) && preg_match( '/\salt\s*=\s*(["\'])(.*?)\1/is', $tag, $a ) && '' !== $a[2] ) {
					return html_entity_decode( $a[2], ENT_QUOTES, 'UTF-8' );
				}
			}
		}
		return (string) get_post_meta( $id, '_wp_attachment_image_alt', true );
	}

	/** Page picker, and one name and alt text field for each picture on the chosen page. */
	public static function page_editor() {
		$chosen = isset( $_GET['imgpost'] ) ? (int) $_GET['imgpost'] : 0; // phpcs:ignore WordPress.Security.NonceVerification -- display only.
		$types  = array_diff( get_post_types( array( 'public' => true ) ), array( 'attachment' ) );
		$posts  = get_posts( array( 'post_type' => array_values( $types ), 'post_status' => array( 'publish', 'draft', 'pending', 'future', 'private' ), 'posts_per_page' => 500, 'orderby' => 'modified' ) );
		if ( $chosen && get_post( $chosen ) && ! in_array( $chosen, wp_list_pluck( $posts, 'ID' ), true ) ) { $posts[] = get_post( $chosen ); }
		echo '<h3 id="sbs-page-pictures">' . esc_html__( 'Edit the pictures on a page', 'sidcraft-search-boost-suite' ) . '</h3>';
		echo '<p>' . esc_html__( 'Choose a page, post or product to give each of its pictures its own file name and alt text.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="get" action="' . esc_url( admin_url( 'admin.php' ) ) . '#sbs-page-pictures"><input type="hidden" name="page" value="sidcraft-search-boost-suite"><input type="hidden" name="tab" value="imageopt"><select name="imgpost" style="max-width:420px"><option value="0">' . esc_html__( 'Choose…', 'sidcraft-search-boost-suite' ) . '</option>';
		foreach ( $posts as $p ) {
			$type = get_post_type_object( $p->post_type );
			echo '<option value="' . (int) $p->ID . '" ' . selected( $chosen, $p->ID, false ) . '>' . esc_html( ( '' !== $p->post_title ? $p->post_title : '#' . $p->ID ) . ' (' . ( $type ? $type->labels->singular_name : $p->post_type ) . ')' ) . '</option>';
		}
		echo '</select> <button class="button">' . esc_html__( 'Show pictures', 'sidcraft-search-boost-suite' ) . '</button></form>';
		if ( ! $chosen || ! get_post( $chosen ) ) { return; }
		$other    = 0;
		$pictures = self::pictures_on( $chosen, $other );
		if ( ! $pictures ) {
			echo '<p>' . esc_html__( 'No pictures from the media library were found on it.', 'sidcraft-search-boost-suite' ) . '</p>';
			return;
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '">';
		wp_nonce_field( self::NONCE );
		echo '<input type="hidden" name="action" value="sidcraft_rankboost_imagerename"><input type="hidden" name="imgpost" value="' . (int) $chosen . '">';
		echo '<table class="widefat striped" style="margin-top:10px"><thead><tr><th style="width:80px">' . esc_html__( 'Picture', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'File name', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Alt text', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $pictures as $id => $alt ) {
			$n    = 'rows[' . (int) $id . ']';
			$why  = self::blocked( $id );
			$ext  = pathinfo( (string) get_post_meta( $id, '_wp_attached_file', true ), PATHINFO_EXTENSION );
			$stem = self::stem( $id );
			echo '<tr><td>' . wp_get_attachment_image( $id, array( 60, 60 ) ) . '</td><td>';
			if ( '' === $why ) {
				echo '<input type="hidden" name="' . esc_attr( $n ) . '[old_name]" value="' . esc_attr( $stem ) . '"><input type="text" name="' . esc_attr( $n ) . '[name]" value="' . esc_attr( $stem ) . '" style="width:85%"> <span class="description">.' . esc_html( $ext ) . '</span>';
			} else {
				echo esc_html( $stem . '.' . $ext ) . '<br><span class="description">' . esc_html( $why ) . '</span>';
			}
			echo '</td><td><input type="hidden" name="' . esc_attr( $n ) . '[old_alt]" value="' . esc_attr( $alt ) . '"><input type="text" name="' . esc_attr( $n ) . '[alt]" value="' . esc_attr( $alt ) . '" style="width:100%"></td></tr>';
		}
		echo '</tbody></table>';
		if ( $other ) {
			/* translators: %d: number of pictures */
			echo '<p class="description">' . esc_html( sprintf( __( 'Pictures on this page that are not in the media library, and so cannot be edited here: %d.', 'sidcraft-search-boost-suite' ), $other ) ) . '</p>';
		}
		echo '<p><label><input type="checkbox" name="on_pages" value="1" checked> ' . esc_html__( 'Also use changed alt text wherever else these pictures are shown', 'sidcraft-search-boost-suite' ) . '</label></p>';
		echo '<p><button class="button button-primary">' . esc_html__( 'Save these pictures', 'sidcraft-search-boost-suite' ) . '</button></p></form>';
	}

	/* ---------- saving ---------- */

	/** Apply a new name and/or alt text to one picture. Returns the messages. */
	private static function change( $id, $name, $alt, $on_pages, $only ) {
		$msg = array();
		if ( null !== $name && '' !== $name && $name !== self::stem( $id ) ) {
			$res = self::rename( $id, $name );
			if ( is_wp_error( $res ) ) {
				$msg[] = $res->get_error_message();
			} else {
				/* translators: 1: new file name 2: number of places updated */
				$msg[] = sprintf( __( 'Renamed to %1$s. Places updated: %2$d.', 'sidcraft-search-boost-suite' ), wp_basename( (string) get_attached_file( $id ) ), $res );
				if ( ! Sidcraft_RankBoost_Settings::on( 'auto_redirects' ) ) { $msg[] = __( 'Redirects are switched off in Settings, so links to the old address will not be forwarded.', 'sidcraft-search-boost-suite' ); }
			}
		}
		if ( null !== $alt ) {
			$pages = self::set_alt( $id, $alt, $on_pages, $only );
			if ( $pages ) { Sidcraft_RankBoost_Cache::clear_all(); }
			/* translators: %d: number of pages */
			$msg[] = sprintf( __( 'Alt text saved. Pages updated: %d.', 'sidcraft-search-boost-suite' ), $pages );
		}
		Sidcraft_RankBoost_ImageOpt::requeue( $id );
		return $msg;
	}

	public static function submit() {
		if ( ! current_user_can( 'manage_options' ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
		check_admin_referer( self::NONCE );
		$on_pages = ! empty( $_POST['on_pages'] );
		$args     = array( 'page' => 'sidcraft-search-boost-suite', 'tab' => 'imageopt' );
		$msg      = array();
		if ( isset( $_POST['rows'] ) && is_array( $_POST['rows'] ) ) { // The pictures of one page.
			$post = isset( $_POST['imgpost'] ) ? (int) $_POST['imgpost'] : 0;
			foreach ( wp_unslash( $_POST['rows'] ) as $id => $row ) { // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each value is sanitized below.
				$id = (int) $id;
				if ( ! wp_attachment_is_image( $id ) || ! is_array( $row ) ) { continue; }
				$v    = array_map( 'sanitize_text_field', array_filter( $row, 'is_string' ) );
				$name = isset( $v['name'], $v['old_name'] ) && $v['name'] !== $v['old_name'] ? $v['name'] : null;
				$alt  = isset( $v['alt'], $v['old_alt'] ) && $v['alt'] !== $v['old_alt'] ? $v['alt'] : null;
				if ( null === $name && null === $alt ) { continue; }
				$msg = array_merge( $msg, self::change( $id, $name, $alt, true, $on_pages ? 0 : $post ) );
			}
			$args['imgpost'] = $post;
		} else {
			$id = isset( $_POST['id'] ) ? (int) $_POST['id'] : 0;
			if ( ! wp_attachment_is_image( $id ) ) { wp_die( esc_html__( 'Not allowed.', 'sidcraft-search-boost-suite' ), 403 ); }
			$name = isset( $_POST['name'] ) ? sanitize_text_field( wp_unslash( $_POST['name'] ) ) : null;
			$alt  = isset( $_POST['alt'] ) ? sanitize_text_field( wp_unslash( $_POST['alt'] ) ) : '';
			$alt  = $alt !== (string) get_post_meta( $id, '_wp_attachment_image_alt', true ) || ( $on_pages && '' !== $alt ) ? $alt : null;
			$msg  = self::change( $id, $name, $alt, $on_pages, 0 );
			$args['imgpage'] = isset( $_POST['imgpage'] ) ? (int) $_POST['imgpage'] : 1;
		}
		$args['done'] = rawurlencode( $msg ? implode( ' ', $msg ) : __( 'Nothing to change.', 'sidcraft-search-boost-suite' ) );
		wp_safe_redirect( add_query_arg( $args, admin_url( 'admin.php' ) ) );
		exit;
	}
}
