<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** Bulk editor: every title, description, main phrase and noindex flag in one table, saved with one click. */
class Sidcraft_RankBoost_Bulk {
	const PER = 25;

	public static function init() {
		add_filter( 'sidcraft_rankboost_tabs', function ( $t ) { $t['bulk'] = __( 'Bulk editor', 'sidcraft-search-boost-suite' ); return $t; } );
		add_action( 'sidcraft_rankboost_render_tab_bulk', array( __CLASS__, 'render' ) );
		add_action( 'wp_ajax_sidcraft_rankboost_bulk', array( __CLASS__, 'ajax' ) );
	}

	public static function save_rows( array $rows ) {
		$done = 0;
		foreach ( $rows as $r ) {
			$id = isset( $r['id'] ) ? (int) $r['id'] : 0;
			if ( ! $id || ! current_user_can( 'edit_post', $id ) ) { continue; }
			foreach ( array( 'title' => 'text', 'desc' => 'text', 'focus' => 'text', 'noindex' => 'flag' ) as $k => $type ) {
				if ( ! array_key_exists( $k, $r ) ) { continue; }
				$v = 'flag' === $type ? ( empty( $r[ $k ] ) ? '' : '1' ) : trim( sanitize_text_field( (string) $r[ $k ] ) );
				if ( '' === $v ) { delete_post_meta( $id, '_sidcraft_rankboost_' . $k ); } else { update_post_meta( $id, '_sidcraft_rankboost_' . $k, $v ); }
			}
			do_action( 'sidcraft_rankboost_manual_saved', $id );
			Sidcraft_RankBoost_Audit::store( $id );
			$done++;
		}
		if ( $done && class_exists( 'Sidcraft_RankBoost_Sitemap' ) ) { Sidcraft_RankBoost_Sitemap::bump(); }
		return $done;
	}

	public static function ajax() {
		check_ajax_referer( 'sidcraft_rankboost_bulk' );
		if ( ! current_user_can( 'edit_posts' ) ) { wp_send_json_error( array( 'message' => 'Not allowed.' ), 403 ); }
		$rows = json_decode( isset( $_POST['rows'] ) ? (string) wp_unslash( $_POST['rows'] ) : '', true ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- every field is cleaned in save_rows().
		wp_send_json_success( array( 'saved' => is_array( $rows ) ? self::save_rows( array_slice( $rows, 0, 200 ) ) : 0 ) );
	}

	public static function render() {
		$pt = isset( $_GET['pt'] ) ? sanitize_key( wp_unslash( $_GET['pt'] ) ) : 'post'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only filter.
		$q  = isset( $_GET['q'] ) ? sanitize_text_field( wp_unslash( $_GET['q'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$pg = max( 1, isset( $_GET['paged'] ) ? (int) $_GET['paged'] : 1 ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$types = Sidcraft_RankBoost_Util::post_types(); if ( ! in_array( $pt, $types, true ) ) { $pt = $types ? $types[0] : 'post'; }
		$query = new WP_Query( array( 'post_type' => $pt, 'post_status' => array( 'publish', 'draft', 'future', 'pending', 'private' ), 'posts_per_page' => self::PER, 'paged' => $pg, 's' => $q, 'orderby' => 'modified', 'order' => 'DESC', 'no_found_rows' => false ) );
		$base = admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=bulk' );
		echo '<p style="max-width:820px">' . esc_html__( 'Edit the SEO title, description, main phrase and noindex flag of many pages at once. A grey placeholder is what is used automatically; type to replace it, empty a box to go back to automatic. Changes are saved when you press Save.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="get" style="margin:8px 0"><input type="hidden" name="page" value="sidcraft-search-boost-suite"><input type="hidden" name="tab" value="bulk"><select name="pt">';
		foreach ( $types as $t ) { $o = get_post_type_object( $t ); echo '<option value="' . esc_attr( $t ) . '" ' . selected( $pt, $t, false ) . '>' . esc_html( $o ? $o->labels->name : $t ) . '</option>'; }
		echo '</select> <input type="search" name="q" value="' . esc_attr( $q ) . '" placeholder="' . esc_attr__( 'Search', 'sidcraft-search-boost-suite' ) . '"> <button class="button">' . esc_html__( 'Filter', 'sidcraft-search-boost-suite' ) . '</button></form>';
		echo '<table class="widefat striped" style="max-width:1300px" id="sbs-bulk"><thead><tr><th>' . esc_html__( 'Page', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'SEO title', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Meta description', 'sidcraft-search-boost-suite' ) . '</th><th style="width:140px">' . esc_html__( 'Main phrase', 'sidcraft-search-boost-suite' ) . '</th><th style="width:60px">' . esc_html__( 'Noindex', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $query->posts as $p ) {
			$id = (int) $p->ID; $can = current_user_can( 'edit_post', $id ); $d = $can ? '' : ' disabled';
			echo '<tr data-id="' . esc_attr( $id ) . '"><td style="max-width:220px"><a href="' . esc_url( get_edit_post_link( $id ) ) . '">' . esc_html( get_the_title( $p ) ?: '(no title)' ) . '</a><br><span class="description">' . esc_html( $p->post_status ) . '</span></td>';
			echo '<td><input type="text" class="widefat" data-k="title" value="' . esc_attr( Sidcraft_RankBoost_Meta::override( $id, 'title' ) ) . '" placeholder="' . esc_attr( Sidcraft_RankBoost_Meta::auto_title( $p ) ) . '"' . $d . '><span class="description sbs-c"></span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $d is a fixed string.
			echo '<td><textarea rows="2" class="widefat" data-k="desc" placeholder="' . esc_attr( Sidcraft_RankBoost_Meta::auto_description( $p ) ) . '"' . $d . '>' . esc_textarea( Sidcraft_RankBoost_Meta::override( $id, 'desc' ) ) . '</textarea><span class="description sbs-c"></span></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td><input type="text" class="widefat" data-k="focus" value="' . esc_attr( Sidcraft_RankBoost_Meta::override( $id, 'focus' ) ) . '" placeholder="' . esc_attr( Sidcraft_RankBoost_Meta::focus_for_post( $id ) ) . '"' . $d . '></td>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
			echo '<td><input type="checkbox" data-k="noindex" ' . checked( '' !== Sidcraft_RankBoost_Meta::override( $id, 'noindex' ), true, false ) . $d . '></td></tr>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		}
		if ( ! $query->posts ) { echo '<tr><td colspan="5">' . esc_html__( 'Nothing found.', 'sidcraft-search-boost-suite' ) . '</td></tr>'; }
		echo '</tbody></table>';
		$pages = (int) $query->max_num_pages;
		if ( $pages > 1 ) { echo '<p>' . wp_kses_post( paginate_links( array( 'base' => add_query_arg( 'paged', '%#%', $base . '&pt=' . $pt . '&q=' . rawurlencode( $q ) ), 'format' => '', 'current' => $pg, 'total' => $pages ) ) ) . '</p>'; }
		echo '<p><button type="button" class="button button-primary" id="sbs-bulk-save" disabled>' . esc_html__( 'Save changes', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-bulk-msg" class="description"></span></p>';
		$cfg = wp_json_encode( array( 'ajax' => admin_url( 'admin-ajax.php' ), 'nonce' => wp_create_nonce( 'sidcraft_rankboost_bulk' ), 'saved' => __( 'Saved', 'sidcraft-search-boost-suite' ), 'chars' => __( 'characters', 'sidcraft-search-boost-suite' ) ) );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- $cfg is wp_json_encode() output; the rest is a fixed script.
		Sidcraft_RankBoost_Util::inline_js( 'bulk', '(function(){var C=' . $cfg . ',T=document.getElementById("sbs-bulk"),B=document.getElementById("sbs-bulk-save"),M=document.getElementById("sbs-bulk-msg"),dirty={};function cnt(el){var s=el.parentNode.querySelector(".sbs-c");if(s&&el.dataset.k!=="focus")s.textContent=" "+el.value.length+" "+C.chars}' .
			'T.querySelectorAll("[data-k]").forEach(function(el){cnt(el);var ev=el.type==="checkbox"?"change":"input";el.addEventListener(ev,function(){var tr=el.closest("tr"),id=tr.dataset.id;dirty[id]=dirty[id]||{id:+id};dirty[id][el.dataset.k]=el.type==="checkbox"?(el.checked?1:0):el.value;cnt(el);tr.style.outline="2px solid #2271b1";B.disabled=false})});' .
			'B.addEventListener("click",function(){var rows=Object.keys(dirty).map(function(k){return dirty[k]});if(!rows.length)return;B.disabled=true;var p=new URLSearchParams();p.set("action","sidcraft_rankboost_bulk");p.set("_ajax_nonce",C.nonce);p.set("rows",JSON.stringify(rows));fetch(C.ajax,{method:"POST",credentials:"same-origin",body:p}).then(function(r){return r.json()}).then(function(j){if(j.success){M.textContent=C.saved+": "+j.data.saved;dirty={};T.querySelectorAll("tr").forEach(function(t){t.style.outline=""})}else{M.textContent="Error";B.disabled=false}}).catch(function(){M.textContent="Error";B.disabled=false})});})();' );
	}
}
