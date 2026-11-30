<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** How ready a page is to be found, understood and quoted by AI assistants and answer engines. Plain rules, no AI service. */
class Sidcraft_RankBoost_Ai {

	/** Checks for one page: array of array( id, st (good|ok|bad), msg ). */
	public static function checks( $post ) {
		$post = get_post( $post ); if ( ! $post ) { return array(); }
		$html = (string) $post->post_content; $text = Sidcraft_RankBoost_Util::post_text( $post ); $words = Sidcraft_RankBoost_Util::word_count( $text ); $out = array();
		$add = function ( $id, $st, $msg ) use ( &$out ) { $out[] = array( 'id' => $id, 'st' => $st, 'msg' => $msg ); };
		// 1. A direct answer in the first paragraph.
		$lead = Sidcraft_RankBoost_Util::lead_text( $post ); $lw = Sidcraft_RankBoost_Util::word_count( $lead ); $first = preg_split( '/(?<=[.!?])\s/u', trim( $lead ), 2 ); $fw = Sidcraft_RankBoost_Util::word_count( (string) ( $first[0] ?? '' ) );
		$add( 'answer', ( $fw >= 8 && $fw <= 40 ) ? 'good' : ( $lw >= 20 ? 'ok' : 'bad' ), ( $fw >= 8 && $fw <= 40 ) ? __( 'The page opens with a short, direct statement that an assistant can quote.', 'sidcraft-search-boost-suite' ) : __( 'Open with one clear sentence (8 to 40 words) that answers the main question of the page.', 'sidcraft-search-boost-suite' ) );
		// 2. Question headings with answers.
		$q = (int) preg_match_all( '#<h[2-6][^>]*>[^<]{6,200}\?\s*</h[2-6]>\s*<p#i', $html );
		$add( 'faq', $q >= 2 ? 'good' : ( $q === 1 ? 'ok' : ( $words > 400 ? 'bad' : 'ok' ) ), $q >= 2 ? sprintf( /* translators: %d: number of questions */ __( '%d question headings with answers (these also become FAQ structured data).', 'sidcraft-search-boost-suite' ), $q ) : __( 'Add questions people ask as headings, each followed by a short answer.', 'sidcraft-search-boost-suite' ) );
		// 3. Lists or tables.
		$struct = preg_match( '#<(ul|ol|table)\b#i', $html );
		$add( 'struct', ( $struct || $words < 300 ) ? 'good' : 'ok', $struct ? __( 'Lists or tables make the facts easy to lift out.', 'sidcraft-search-boost-suite' ) : __( 'A list or table for the key facts is easier for assistants to quote than a long paragraph.', 'sidcraft-search-boost-suite' ) );
		// 4. Sections that stay short.
		$heads = preg_match_all( '#<h[2-4][^>]*>#i', $html ); $avg = $heads ? $words / ( $heads + 1 ) : $words;
		$add( 'sections', ( $words < 300 || $avg <= 300 ) ? 'good' : ( $heads ? 'ok' : 'bad' ), ( $words < 300 || $avg <= 300 ) ? __( 'Sections are short enough to be quoted on their own.', 'sidcraft-search-boost-suite' ) : __( 'Long sections without headings are hard to quote. Break the text into sections of about 150 to 300 words.', 'sidcraft-search-boost-suite' ) );
		// 5. Who wrote it (people and entities).
		if ( 'post' === $post->post_type ) {
			$soc = (array) get_user_meta( $post->post_author, 'sidcraft_rankboost_social', true ); $bio = trim( (string) get_the_author_meta( 'description', $post->post_author ) );
			$add( 'author', ( $bio && $soc ) ? 'good' : ( ( $bio || $soc ) ? 'ok' : 'bad' ), ( $bio && $soc ) ? __( 'The author has a bio and profile links, so the article is tied to a real person.', 'sidcraft-search-boost-suite' ) : __( 'Add a bio and profile links for the author (Users > Profile). Assistants trust content that names who wrote it.', 'sidcraft-search-boost-suite' ) );
		} else {
			$b = Sidcraft_RankBoost_SchemaBuilder::site(); $has = '' !== $b['phone'] || '' !== $b['street'] || '' !== $b['same_as'];
			$add( 'entity', $has ? 'good' : 'ok', $has ? __( 'The site describes who is behind it (Schema tab).', 'sidcraft-search-boost-suite' ) : __( 'Describe the business or person behind the site (Schema tab) so assistants know who you are.', 'sidcraft-search-boost-suite' ) );
		}
		// 6. Freshness.
		$age = ( time() - strtotime( $post->post_modified_gmt . ' UTC' ) ) / DAY_IN_SECONDS;
		$add( 'fresh', $age <= 365 ? 'good' : ( $age <= 730 ? 'ok' : 'bad' ), $age <= 365 ? __( 'Updated within the last year.', 'sidcraft-search-boost-suite' ) : __( 'Not updated for over a year. Assistants prefer current information; review and update the page.', 'sidcraft-search-boost-suite' ) );
		// 7. Sources.
		$home = wp_parse_url( home_url(), PHP_URL_HOST ); $ext = 0; if ( preg_match_all( '#href=["\'](https?://[^"\']+)#i', $html, $m ) ) { foreach ( $m[1] as $u ) { if ( wp_parse_url( $u, PHP_URL_HOST ) !== $home ) { $ext++; } } }
		$add( 'cite', $ext ? 'good' : 'ok', $ext ? __( 'The page cites outside sources.', 'sidcraft-search-boost-suite' ) : __( 'Link to one or two trustworthy sources for facts and numbers. Content that cites sources is quoted more often.', 'sidcraft-search-boost-suite' ) );
		// 8. Structured data on.
		$add( 'schema', Sidcraft_RankBoost_Settings::on( 'schema' ) && ! Sidcraft_RankBoost_Util::other_seo_plugin() ? 'good' : 'ok', __( 'Structured data tells assistants what the page is (article, product, FAQ…).', 'sidcraft-search-boost-suite' ) );
		// 9. Not hidden from the assistants.
		$blocked = array(); foreach ( Sidcraft_RankBoost_Files::ai_bots() as $k => $b ) { if ( 'block' === ( Sidcraft_RankBoost_Files::get( 'ai' )[ $k ] ?? '' ) && 'training' !== $b[2] ) { $blocked[] = $b[0]; } }
		$hidden = '1' === (string) get_post_meta( $post->ID, '_sidcraft_rankboost_noindex', true );
		$add( 'open', ( $hidden || $blocked ) ? 'bad' : 'good', $hidden ? __( 'This page is set to noindex, so search and assistants will skip it.', 'sidcraft-search-boost-suite' ) : ( $blocked ? sprintf( /* translators: %s: crawler names */ __( 'robots.txt blocks AI search crawlers (%s), so this page cannot be cited by them.', 'sidcraft-search-boost-suite' ), implode( ', ', array_slice( $blocked, 0, 3 ) ) ) : __( 'AI search crawlers can reach this page.', 'sidcraft-search-boost-suite' ) ) );
		return $out;
	}

	public static function score( $post ) { $c = self::checks( $post ); if ( ! $c ) { return 0; } $s = 0; foreach ( $c as $x ) { $s += 'good' === $x['st'] ? 1 : ( 'ok' === $x['st'] ? 0.5 : 0 ); } return (int) round( $s / count( $c ) * 100 ); }

	/** Site report: average score and the pages that most need work (looks at the newest 150 pages and posts). */
	public static function report() {
		$hit = get_transient( 'sidcraft_rankboost_ai_report' ); if ( is_array( $hit ) ) { return $hit; }
		$ids = get_posts( array( 'post_type' => array( 'page', 'post' ), 'post_status' => 'publish', 'numberposts' => 150, 'fields' => 'ids', 'no_found_rows' => true, 'orderby' => 'modified' ) );
		$rows = array(); $sum = 0; foreach ( $ids as $id ) { $s = self::score( $id ); $sum += $s; $rows[] = array( $id, $s ); }
		usort( $rows, function ( $a, $b ) { return $a[1] <=> $b[1]; } );
		$r = array( 'avg' => $rows ? (int) round( $sum / count( $rows ) ) : 0, 'n' => count( $rows ), 'worst' => array_slice( $rows, 0, 10 ) );
		set_transient( 'sidcraft_rankboost_ai_report', $r, 6 * HOUR_IN_SECONDS ); return $r;
	}
}
