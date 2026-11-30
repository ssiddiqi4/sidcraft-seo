<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/**
 * Support for other plugins, active only when they are installed:
 * - Web Stories: stories are public content, so they are in the sitemap and get article structured data like any post.
 * - bbPress: topics get discussion structured data and a forum trail in the breadcrumbs; replies (thin pages) can be kept out of search results.
 * - BuddyPress: member profiles and groups get a proper title, description and profile structured data; private and hidden groups are never indexed.
 */
class Sidcraft_RankBoost_Integrations {

	public static function init() {
		add_filter( 'sidcraft_rankboost_current', array( __CLASS__, 'context' ), 15 );
		add_filter( 'sidcraft_rankboost_schema_graph', array( __CLASS__, 'graph' ), 28, 2 );
		add_filter( 'sidcraft_rankboost_breadcrumb_items', array( __CLASS__, 'crumbs' ), 20 );
	}

	public static function bbpress() { return function_exists( 'bbp_get_topic_post_type' ) && function_exists( 'bbp_get_reply_post_type' ) && function_exists( 'bbp_get_forum_post_type' ); }
	public static function buddypress() { return function_exists( 'bp_is_user' ) && function_exists( 'bp_is_group' ); }

	/** Titles, descriptions and robots for forum and community pages. */
	public static function context( $c ) {
		$o = Sidcraft_RankBoost_Extras::all(); $site = Sidcraft_RankBoost_Meta::site_name();
		if ( self::bbpress() && is_singular( bbp_get_reply_post_type() ) && ! empty( $o['bbp_replies'] ) ) { $c['noindex'] = true; }
		if ( self::buddypress() ) {
			if ( bp_is_user() ) {
				$id = function_exists( 'bp_displayed_user_id' ) ? (int) bp_displayed_user_id() : 0; $name = function_exists( 'bp_get_displayed_user_fullname' ) ? (string) bp_get_displayed_user_fullname() : '';
				if ( $id && '' !== $name ) {
					$c['title'] = Sidcraft_RankBoost_Meta::with_suffix( $name ); $bio = (string) get_user_meta( $id, 'description', true );
					$c['desc'] = Sidcraft_RankBoost_Util::truncate( '' !== trim( $bio ) ? Sidcraft_RankBoost_Util::clean( wp_strip_all_tags( $bio ) ) : sprintf( /* translators: 1: member name 2: site name */ __( 'Profile of %1$s on %2$s.', 'sidcraft-search-boost-suite' ), $name, $site ), 158 );
					if ( function_exists( 'bp_core_get_user_domain' ) ) { $c['url'] = (string) bp_core_get_user_domain( $id ); }
					$c['type'] = 'profile'; if ( ! empty( $o['bp_members_noindex'] ) ) { $c['noindex'] = true; }
				}
			} elseif ( bp_is_group() && function_exists( 'groups_get_current_group' ) ) {
				$g = groups_get_current_group();
				if ( is_object( $g ) && ! empty( $g->name ) ) {
					$c['title'] = Sidcraft_RankBoost_Meta::with_suffix( (string) $g->name ); $c['desc'] = Sidcraft_RankBoost_Util::truncate( Sidcraft_RankBoost_Util::clean( wp_strip_all_tags( (string) ( $g->description ?? '' ) ) ) ?: sprintf( /* translators: 1: group name 2: site name */ __( '%1$s group on %2$s.', 'sidcraft-search-boost-suite' ), $g->name, $site ), 158 );
					if ( 'public' !== ( $g->status ?? 'public' ) ) { $c['noindex'] = true; } // private and hidden groups are never listed.
				}
			}
		}
		return $c;
	}

	public static function graph( $graph, $c ) {
		$o = Sidcraft_RankBoost_Extras::all(); $url = (string) ( $c['url'] ?? '' );
		if ( ! empty( $c['post'] ) && 'web-story' === $c['post']->post_type && is_singular( 'web-story' ) ) {
			$has = false; foreach ( $graph as $n ) { if ( in_array( $n['@type'] ?? '', array( 'Article', 'BlogPosting', 'NewsArticle' ), true ) ) { $has = true; } }
			if ( ! $has ) {
				$p = $c['post']; $u = get_userdata( $p->post_author ); $home = home_url( '/' );
				$a = array( '@type' => 'Article', '@id' => $url . '#article', 'isPartOf' => array( '@id' => $url . '#webpage' ), 'mainEntityOfPage' => array( '@id' => $url . '#webpage' ), 'headline' => Sidcraft_RankBoost_Util::truncate( get_the_title( $p ), 110 ), 'datePublished' => get_the_date( 'c', $p ), 'dateModified' => get_the_modified_date( 'c', $p ), 'publisher' => array( '@id' => $home . '#organization' ) );
				if ( $u ) { $a['author'] = array( '@type' => 'Person', 'name' => $u->display_name, 'url' => get_author_posts_url( $u->ID ) ); }
				if ( ! empty( $c['image']['url'] ) ) { $a['image'] = array( $c['image']['url'] ); }
				$graph[] = $a;
			}
		}
		if ( self::bbpress() && is_singular( bbp_get_topic_post_type() ) && ! empty( $c['post'] ) ) {
			$p = $c['post']; $u = get_userdata( $p->post_author ); $replies = function_exists( 'bbp_get_topic_reply_count' ) ? (int) bbp_get_topic_reply_count( $p->ID, true ) : 0;
			$n = array( '@type' => 'DiscussionForumPosting', '@id' => $url . '#topic', 'headline' => Sidcraft_RankBoost_Util::truncate( get_the_title( $p ), 110 ), 'url' => $url, 'datePublished' => get_the_date( 'c', $p ), 'dateModified' => get_the_modified_date( 'c', $p ), 'text' => Sidcraft_RankBoost_Util::truncate( Sidcraft_RankBoost_Util::post_text( $p ), 400 ), 'commentCount' => $replies );
			if ( $u ) { $n['author'] = array( '@type' => 'Person', 'name' => $u->display_name ); }
			$graph[] = $n;
		}
		if ( self::buddypress() && bp_is_user() && ! empty( $o['bp_member_schema'] ) && function_exists( 'bp_displayed_user_id' ) ) {
			$id = (int) bp_displayed_user_id(); $name = function_exists( 'bp_get_displayed_user_fullname' ) ? (string) bp_get_displayed_user_fullname() : '';
			if ( $id && '' !== $name && empty( $o['bp_members_noindex'] ) ) {
				$img = function_exists( 'bp_core_fetch_avatar' ) ? (string) bp_core_fetch_avatar( array( 'item_id' => $id, 'html' => false, 'type' => 'full' ) ) : '';
				$person = array_filter( array( '@type' => 'Person', '@id' => $url . '#person', 'name' => $name, 'url' => $url, 'image' => $img ) );
				$graph[] = $person; $graph[] = array( '@type' => 'ProfilePage', '@id' => $url . '#profilepage', 'url' => $url, 'mainEntity' => array( '@id' => $url . '#person' ) );
			}
		}
		return $graph;
	}

	/** Forum trail for topics and replies. */
	public static function crumbs( $items ) {
		if ( ! self::bbpress() || ! is_singular() ) { return $items; }
		$p = get_queried_object(); if ( ! $p instanceof WP_Post || ! in_array( $p->post_type, array( bbp_get_topic_post_type(), bbp_get_reply_post_type() ), true ) ) { return $items; }
		$forum = (int) $p->post_parent; if ( bbp_get_reply_post_type() === $p->post_type ) { $topic = get_post( $p->post_parent ); $forum = $topic ? (int) $topic->post_parent : 0; }
		$trail = array(); foreach ( array_reverse( get_post_ancestors( $forum ) ) as $a ) { $trail[] = array( get_the_title( $a ), get_permalink( $a ) ); }
		if ( $forum ) { $trail[] = array( get_the_title( $forum ), get_permalink( $forum ) ); }
		if ( bbp_get_reply_post_type() === $p->post_type && ! empty( $topic ) ) { $trail[] = array( get_the_title( $topic ), get_permalink( $topic ) ); }
		if ( ! $trail || ! $items ) { return $items; }
		$last = array_pop( $items ); foreach ( $trail as $t ) { $items[] = $t; } $items[] = $last; return $items;
	}
}
