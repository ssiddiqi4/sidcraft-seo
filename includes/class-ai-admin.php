<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

/** The four AI screens (AI Setup, Content AI, Link Genius, AI Visibility). The dynamic parts are built by assets/ai.js. */
class Sidcraft_RankBoost_AiAdmin {

	public static function init() {
		foreach ( array( 'aisetup', 'contentai', 'linkgenius', 'aivis' ) as $k ) {
			add_filter( 'sidcraft_rankboost_tabs', function ( $t ) use ( $k ) { $l = array( 'aisetup' => __( 'AI Setup', 'sidcraft-search-boost-suite' ), 'contentai' => __( 'Content AI', 'sidcraft-search-boost-suite' ), 'linkgenius' => __( 'Link Genius', 'sidcraft-search-boost-suite' ), 'aivis' => __( 'AI Visibility', 'sidcraft-search-boost-suite' ) ); $t[ $k ] = $l[ $k ]; return $t; } ); // translated when shown, not while plugins load.
			add_action( 'sidcraft_rankboost_render_tab_' . $k, array( __CLASS__, 'render_' . $k ) );
		}
		add_action( 'admin_init', function () {
			register_setting( 'sidcraft_rankboost_llm_group', Sidcraft_RankBoost_Llm::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Llm', 'sanitize' ), 'default' => Sidcraft_RankBoost_Llm::defaults() ) );
			register_setting( 'sidcraft_rankboost_vis_group', Sidcraft_RankBoost_Visibility::OPTION, array( 'type' => 'array', 'sanitize_callback' => array( 'Sidcraft_RankBoost_Visibility', 'sanitize' ), 'default' => Sidcraft_RankBoost_Visibility::defaults() ) );
		} );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	public static function assets( $hook ) {
		if ( false === strpos( (string) $hook, 'sidcraft-search-boost-suite' ) ) { return; }
		$tab = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! in_array( $tab, array( 'aisetup', 'contentai', 'linkgenius', 'aivis' ), true ) ) { return; }
		wp_enqueue_script( 'sidcraft-sbs-ai', plugins_url( 'includes/assets/ai.js', SIDCRAFT_RANKBOOST_FILE ), array(), SIDCRAFT_RANKBOOST_VERSION, true );
		wp_enqueue_style( 'sidcraft-sbs-ai', plugins_url( 'includes/assets/ai.css', SIDCRAFT_RANKBOOST_FILE ), array(), SIDCRAFT_RANKBOOST_VERSION );
		$tools = array(); foreach ( Sidcraft_RankBoost_AiLibrary::tools() as $id => $t ) { $tools[] = array( 'id' => $id, 'group' => $t['group'], 'label' => $t['label'], 'in' => $t['in'] ); }
		$orph = array(); $u = Sidcraft_RankBoost_Unlinked::result(); foreach ( array_slice( (array) ( $u['ids'] ?? array() ), 0, 50 ) as $id ) { if ( get_post( $id ) ) { $orph[] = array( 'id' => (int) $id, 'title' => get_the_title( $id ) ); } }
		wp_add_inline_script( 'sidcraft-sbs-ai', 'window.sidcraftAi=' . wp_json_encode( array(
			'ajax' => admin_url( 'admin-ajax.php' ), 'n' => array( 'cai' => wp_create_nonce( Sidcraft_RankBoost_ContentAI::NONCE ), 'lg' => wp_create_nonce( Sidcraft_RankBoost_LinkGenius::NONCE ), 'vis' => wp_create_nonce( Sidcraft_RankBoost_Visibility::NONCE ) ),
			'tools' => $tools, 'groups' => Sidcraft_RankBoost_AiLibrary::tool_groups(), 'prompts' => Sidcraft_RankBoost_AiLibrary::prompts(), 'orphans' => $orph, 'rules' => Sidcraft_RankBoost_LinkGenius::rules(), 'ready' => Sidcraft_RankBoost_Llm::ready(),
			't' => array(
				'working' => __( 'Working…', 'sidcraft-search-boost-suite' ), 'copy' => __( 'Copy', 'sidcraft-search-boost-suite' ), 'copied' => __( 'Copied', 'sidcraft-search-boost-suite' ), 'failed' => __( 'Something went wrong.', 'sidcraft-search-boost-suite' ),
				'insert' => __( 'Add link', 'sidcraft-search-boost-suite' ), 'undo' => __( 'Undo', 'sidcraft-search-boost-suite' ), 'betterAnchor' => __( 'Better anchor (AI)', 'sidcraft-search-boost-suite' ), 'none' => __( 'Nothing found.', 'sidcraft-search-boost-suite' ),
				'added' => __( 'Link added.', 'sidcraft-search-boost-suite' ), 'undone' => __( 'Undone.', 'sidcraft-search-boost-suite' ), 'saved' => __( 'Saved.', 'sidcraft-search-boost-suite' ), 'generate' => __( 'Generate', 'sidcraft-search-boost-suite' ), 'apply' => __( 'Apply selected', 'sidcraft-search-boost-suite' ), 'applied' => /* translators: %d: number of items saved */ __( 'Saved: %d', 'sidcraft-search-boost-suite' ),
				'words' => __( 'words', 'sidcraft-search-boost-suite' ), 'sections' => __( 'sections', 'sidcraft-search-boost-suite' ), 'images' => __( 'images', 'sidcraft-search-boost-suite' ), 'intLinks' => __( 'internal links', 'sidcraft-search-boost-suite' ), 'extLinks' => __( 'outside links', 'sidcraft-search-boost-suite' ),
				'live' => __( 'Measured on the pages that rank right now.', 'sidcraft-search-boost-suite' ), 'est' => __( 'Estimated by the AI. No search service is connected, so these numbers are not measured from the live results.', 'sidcraft-search-boost-suite' ),
				'you' => __( 'You', 'sidcraft-search-boost-suite' ), 'send' => __( 'Send', 'sidcraft-search-boost-suite' ), 'bot' => __( 'RankBot', 'sidcraft-search-boost-suite' ), 'draftSaved' => __( 'Draft saved. Open it to review and edit:', 'sidcraft-search-boost-suite' ),
				'confirmClear' => __( 'Delete all saved AI Visibility results?', 'sidcraft-search-boost-suite' ), 'checking' => __( 'Asking…', 'sidcraft-search-boost-suite' ), 'done' => __( 'Finished. Reloading…', 'sidcraft-search-boost-suite' ), 'view' => __( 'View answer', 'sidcraft-search-boost-suite' ), 'sources' => __( 'Sources', 'sidcraft-search-boost-suite' ),
				'pages' => __( 'pages', 'sidcraft-search-boost-suite' ), 'changed' => /* translators: %d: number of places changed */ __( 'Changed places: %d', 'sidcraft-search-boost-suite' ), 'ok' => __( 'Connected. The AI service answered.', 'sidcraft-search-boost-suite' ), 'pick' => __( 'Pick a page first.', 'sidcraft-search-boost-suite' ),
			),
		) ) . ';', 'before' );
	}

	private static function need_key() {
		if ( Sidcraft_RankBoost_Llm::ready() ) { return; }
		printf( '<div class="notice notice-warning inline"><p>%s <a href="%s">%s</a></p></div>', esc_html__( 'These tools need an AI key (yours, from OpenAI, Anthropic, Google or Perplexity). Nothing is sent anywhere until you add one.', 'sidcraft-search-boost-suite' ), esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=aisetup' ) ), esc_html__( 'Open AI Setup', 'sidcraft-search-boost-suite' ) );
	}

	private static function sub_nav( array $subs, $base ) {
		$cur = isset( $_GET['sub'] ) ? sanitize_key( wp_unslash( $_GET['sub'] ) ) : key( $subs ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display only.
		if ( ! isset( $subs[ $cur ] ) ) { $cur = key( $subs ); }
		echo '<ul class="subsubsub">'; $i = 0;
		foreach ( $subs as $k => $l ) { printf( '%s<li><a href="%s" class="%s">%s</a></li>', $i++ ? ' | ' : '', esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=' . $base . '&sub=' . $k ) ), $k === $cur ? 'current' : '', esc_html( $l ) ); }
		echo '</ul><br class="clear">'; return $cur;
	}

	/* ---------- AI Setup ---------- */

	public static function render_aisetup() {
		$a = Sidcraft_RankBoost_Llm::all(); $prov = Sidcraft_RankBoost_Llm::providers();
		echo '<p>' . esc_html__( 'Bring your own key. Your key is encrypted on this site and sent only to the service you chose, only when you press a button (or when you switch on the scheduled AI Visibility check). The service bills you directly; this plugin adds no fee.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_llm_group' ); $o = Sidcraft_RankBoost_Llm::OPTION;
		echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Service for writing', 'sidcraft-search-boost-suite' ) . '</th><td><select name="' . esc_attr( $o ) . '[provider]">';
		foreach ( $prov as $k => $p ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $a['provider'], $k, false ), esc_html( $p[0] ) ); }
		echo '</select><p class="description">' . esc_html__( 'Used by Content AI and Link Genius. AI Visibility uses every service you tick on its own screen.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>';
		foreach ( $prov as $k => $p ) {
			if ( 'wp' === $k ) { echo '<tr><th>' . esc_html( $p[0] ) . '</th><td>' . ( Sidcraft_RankBoost_Llm::wp_available() ? '<strong>' . esc_html__( 'Available on this site.', 'sidcraft-search-boost-suite' ) . '</strong> ' : '<em>' . esc_html__( 'Not available here (needs WordPress 7.0 or newer with an AI service connected under Settings).', 'sidcraft-search-boost-suite' ) . '</em> ' ) . esc_html__( 'Uses the service the site owner connected for all of WordPress, so no key is stored by this plugin. Good first choice. It cannot describe pictures, and AI Visibility needs the services below.', 'sidcraft-search-boost-suite' ) . '</td></tr>'; continue; }
			$set = '' !== Sidcraft_RankBoost_Secret::dec( $a[ 'key_' . $k ] );
			echo '<tr><th>' . esc_html( $p[0] ) . '</th><td>';
			printf( '<input type="password" autocomplete="new-password" class="regular-text" name="%s[key_%s]" placeholder="%s" value=""> ', esc_attr( $o ), esc_attr( $k ), esc_attr( $set ? __( 'Saved. Type a new key to replace it.', 'sidcraft-search-boost-suite' ) : __( 'Paste the API key', 'sidcraft-search-boost-suite' ) ) );
			if ( $set ) { printf( '<label><input type="checkbox" name="%s[key_%s_clear]" value="1"> %s</label> ', esc_attr( $o ), esc_attr( $k ), esc_html__( 'Remove key', 'sidcraft-search-boost-suite' ) ); }
			printf( '<br>%s <input type="text" class="regular-text" name="%s[models][%s]" value="%s" placeholder="%s">', esc_html__( 'Model', 'sidcraft-search-boost-suite' ), esc_attr( $o ), esc_attr( $k ), esc_attr( (string) ( $a['models'][ $k ] ?? '' ) ), esc_attr( (string) $p[1] ) );
			if ( 'custom' === $k ) { printf( '<br>%s <input type="url" class="regular-text" name="%s[custom_base]" value="%s" placeholder="https://api.example.com/v1">', esc_html__( 'Address', 'sidcraft-search-boost-suite' ), esc_attr( $o ), esc_attr( $a['custom_base'] ) ); }
			echo '</td></tr>';
		}
		echo '<tr><th>' . esc_html__( 'Daily request limit', 'sidcraft-search-boost-suite' ) . '</th><td><input type="number" min="0" max="100000" name="' . esc_attr( $o ) . '[daily_cap]" value="' . esc_attr( (string) $a['daily_cap'] ) . '"> ' . sprintf( /* translators: %d: requests used today */ esc_html__( 'requests per day (0 = no limit). Used today: %d.', 'sidcraft-search-boost-suite' ), (int) Sidcraft_RankBoost_Llm::used_today() ) . '</td></tr>';
		echo '<tr><th>' . esc_html__( 'About your site', 'sidcraft-search-boost-suite' ) . '</th><td><textarea name="' . esc_attr( $o ) . '[about]" rows="3" class="large-text" maxlength="600" placeholder="' . esc_attr__( 'One or two sentences: what you offer, who for, where. The AI uses this so its writing fits your business.', 'sidcraft-search-boost-suite' ) . '">' . esc_textarea( $a['about'] ) . '</textarea></td></tr>';
		echo '<tr><th>' . esc_html__( 'Live search results (optional)', 'sidcraft-search-boost-suite' ) . '</th><td><select name="' . esc_attr( $o ) . '[serp]">';
		foreach ( array( 'none' => __( 'None (AI estimate only)', 'sidcraft-search-boost-suite' ), 'serper' => 'Serper.dev (Google results)', 'brave' => 'Brave Search API' ) as $k => $l ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $a['serp'], $k, false ), esc_html( $l ) ); }
		echo '</select> <input type="password" autocomplete="new-password" name="' . esc_attr( $o ) . '[key_serp]" class="regular-text" placeholder="' . esc_attr( '' !== Sidcraft_RankBoost_Secret::dec( $a['key_serp'] ) ? __( 'Saved. Type a new key to replace it.', 'sidcraft-search-boost-suite' ) : __( 'Search service key', 'sidcraft-search-boost-suite' ) ) . '"> ' . esc_html__( 'Country', 'sidcraft-search-boost-suite' ) . ' <input type="text" size="3" maxlength="2" name="' . esc_attr( $o ) . '[country]" value="' . esc_attr( $a['country'] ) . '">';
		echo '<p class="description">' . esc_html__( 'Content AI research reads the pages that currently rank for your keyword. That needs a search-results service. Without one, the AI gives a clearly labelled estimate instead.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>';
		echo '</table>'; submit_button();
		echo '</form><p><button type="button" class="button" data-ai="test">' . esc_html__( 'Test the connection', 'sidcraft-search-boost-suite' ) . '</button> <span id="sbs-ai-test" aria-live="polite"></span></p>';
		echo '<h3>' . esc_html__( 'What is sent where', 'sidcraft-search-boost-suite' ) . '</h3><ul class="ul-disc"><li>' . esc_html__( 'Content AI and Link Genius: the text you type or the page you select goes to the AI service you chose, when you press a button.', 'sidcraft-search-boost-suite' ) . '</li><li>' . esc_html__( 'Bulk image descriptions send a reduced copy of each image you ask about.', 'sidcraft-search-boost-suite' ) . '</li><li>' . esc_html__( 'AI Visibility sends your questions (not your page text) to each service you tick.', 'sidcraft-search-boost-suite' ) . '</li><li>' . esc_html__( 'Research reads public pages that rank for your keyword, from your server.', 'sidcraft-search-boost-suite' ) . '</li></ul>';
	}

	/* ---------- Content AI ---------- */

	public static function render_contentai() {
		self::need_key();
		$cur = self::sub_nav( array( 'tools' => __( 'Writing tools', 'sidcraft-search-boost-suite' ), 'research' => __( 'Keyword & search-result research', 'sidcraft-search-boost-suite' ), 'article' => __( 'Long-form article', 'sidcraft-search-boost-suite' ), 'meta' => __( 'Bulk titles & descriptions', 'sidcraft-search-boost-suite' ), 'alt' => __( 'Bulk image descriptions', 'sidcraft-search-boost-suite' ), 'bot' => __( 'RankBot assistant', 'sidcraft-search-boost-suite' ) ), 'contentai' );
		echo '<div class="sbs-ai" data-panel="' . esc_attr( $cur ) . '">';
		switch ( $cur ) {
			case 'tools':
				echo '<p>' . esc_html( sprintf( /* translators: %d: number of tools */ __( '%d ready-made writing tools. Pick one, type the topic, and copy the result. In the block editor, the Search Boost sidebar can also write titles, descriptions and intros for the page you are editing.', 'sidcraft-search-boost-suite' ), count( Sidcraft_RankBoost_AiLibrary::tools() ) ) ) . '</p>';
				echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Tool', 'sidcraft-search-boost-suite' ) . '</th><td><select id="sbs-tool"></select></td></tr><tr class="sbs-f-topic"><th>' . esc_html__( 'Topic', 'sidcraft-search-boost-suite' ) . '</th><td><input type="text" id="sbs-topic" class="large-text" maxlength="300"></td></tr><tr class="sbs-f-text"><th>' . esc_html__( 'Text', 'sidcraft-search-boost-suite' ) . '</th><td><textarea id="sbs-text" rows="6" class="large-text" maxlength="8000"></textarea></td></tr></table>';
				echo '<p><button type="button" class="button button-primary" data-ai="tool">' . esc_html__( 'Write', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p><div id="sbs-out" class="sbs-out" hidden></div>';
				break;
			case 'research':
				echo '<p>' . esc_html__( 'Type the phrase you want to rank for. You get the recommended length, headings, links and pictures, the words and questions the top pages share, and an outline you can send to the article writer.', 'sidcraft-search-boost-suite' ) . '</p>';
				echo '<p><input type="text" id="sbs-kw" class="regular-text" maxlength="120" placeholder="' . esc_attr__( 'for example: best running shoes for flat feet', 'sidcraft-search-boost-suite' ) . '"> <button type="button" class="button button-primary" data-ai="research">' . esc_html__( 'Research', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p><div id="sbs-res"></div>';
				break;
			case 'article':
				echo '<p>' . esc_html__( 'Step 1: the AI proposes an outline you can edit. Step 2: it writes each section. The result is saved as a draft, never published. Read it, fix the facts, and add your own examples before you publish.', 'sidcraft-search-boost-suite' ) . '</p>';
				echo '<table class="form-table" role="presentation"><tr><th>' . esc_html__( 'Main phrase', 'sidcraft-search-boost-suite' ) . '</th><td><input type="text" id="sbs-akw" class="regular-text" maxlength="120"></td></tr><tr><th>' . esc_html__( 'Notes (optional)', 'sidcraft-search-boost-suite' ) . '</th><td><textarea id="sbs-anotes" rows="3" class="large-text" maxlength="1000" placeholder="' . esc_attr__( 'Facts, offers, local details, the angle you want. The AI will not invent these.', 'sidcraft-search-boost-suite' ) . '"></textarea></td></tr></table>';
				echo '<p><button type="button" class="button button-primary" data-ai="outline">' . esc_html__( '1. Create outline', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p><div id="sbs-outline" hidden></div><progress id="sbs-aprog" hidden></progress><div id="sbs-draft"></div>';
				break;
			case 'meta':
				echo '<p>' . esc_html__( 'Pages with no custom meta description. Generate a title and description for each, edit anything you like, then save the ones you tick.', 'sidcraft-search-boost-suite' ) . '</p>';
				echo '<p><button type="button" class="button" data-ai="meta-load">' . esc_html__( 'Load pages', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button button-primary" data-ai="meta-gen">' . esc_html__( 'Generate for ticked pages', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button" data-ai="meta-apply">' . esc_html__( 'Apply ticked', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p><table class="widefat striped" id="sbs-meta"></table>';
				break;
			case 'alt':
				echo '<p>' . esc_html__( 'Pictures in your media library with no description (alt text). The AI looks at each picture you tick and proposes one sentence. Review, edit, and save.', 'sidcraft-search-boost-suite' ) . '</p>';
				echo '<p><button type="button" class="button" data-ai="alt-load">' . esc_html__( 'Load pictures', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button button-primary" data-ai="alt-gen">' . esc_html__( 'Describe ticked pictures', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button" data-ai="alt-apply">' . esc_html__( 'Apply ticked', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p><table class="widefat striped" id="sbs-alt"></table>';
				break;
			default:
				echo '<p>' . esc_html( sprintf( /* translators: %d: number of prompts */ __( 'A marketing and SEO assistant with %d starter prompts. Pick one, fill in the [brackets], and send. It does not see the live web or your analytics unless you paste them.', 'sidcraft-search-boost-suite' ), count( Sidcraft_RankBoost_AiLibrary::prompts() ) ) ) . '</p>';
				echo '<p><select id="sbs-pg"></select> <select id="sbs-pp"></select></p><div id="sbs-chat" class="sbs-chat" aria-live="polite"></div><p><textarea id="sbs-msg" rows="4" class="large-text" maxlength="4000"></textarea></p><p><button type="button" class="button button-primary" data-ai="chat">' . esc_html__( 'Send', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button" data-ai="chat-clear">' . esc_html__( 'New conversation', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p>';
		}
		echo '</div>';
	}

	/* ---------- Link Genius ---------- */

	public static function render_linkgenius() {
		$s = Sidcraft_RankBoost_LinkGenius::settings(); $posts = get_posts( array( 'post_type' => Sidcraft_RankBoost_Util::post_types(), 'post_status' => 'publish', 'numberposts' => 300, 'orderby' => 'modified', 'no_found_rows' => true ) );
		echo '<div class="sbs-ai" data-panel="lg">';
		echo '<p>' . esc_html__( 'Internal links that help visitors and search engines find your pages. Matching is done on your own server; the AI is used only when you ask it for keyword variations or a better anchor.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<h2>' . esc_html__( '1. Link suggestions for a page', 'sidcraft-search-boost-suite' ) . '</h2><p><select id="sbs-lgpost"><option value="">' . esc_html__( 'Pick a page…', 'sidcraft-search-boost-suite' ) . '</option>';
		foreach ( $posts as $p ) { printf( '<option value="%d">%s</option>', (int) $p->ID, esc_html( get_the_title( $p ) ) ); }
		echo '</select> <button type="button" class="button button-primary" data-ai="lg-suggest">' . esc_html__( 'Find link opportunities', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p><div id="sbs-lgout"></div>';
		echo '<h2>' . esc_html__( '2. Pages that need links', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'Pages that nothing links to (from the scan on the Unlinked & Archive tab). Pick one to see which pages already mention it and could link to it.', 'sidcraft-search-boost-suite' ) . '</p><div id="sbs-orph"></div><div id="sbs-inb"></div>';
		echo '<h2>' . esc_html__( '3. Automatic links', 'sidcraft-search-boost-suite' ) . '</h2><p>' . esc_html__( 'Keyword rules. When a page shows a keyword (or one of its variations), it is linked to the address you set, up to the limits below. The saved text of your pages is not changed, so you can switch this off at any time.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<p><label><input type="checkbox" id="sbs-auto" ' . checked( ! empty( $s['auto_on'] ), true, false ) . '> ' . esc_html__( 'Add automatic links to pages', 'sidcraft-search-boost-suite' ) . '</label> &nbsp; ' . esc_html__( 'Most links on one page:', 'sidcraft-search-boost-suite' ) . ' <input type="number" id="sbs-cap" min="1" max="30" value="' . esc_attr( (string) (int) $s['cap'] ) . '" style="width:4em"> <button type="button" class="button" data-ai="lg-settings">' . esc_html__( 'Save', 'sidcraft-search-boost-suite' ) . '</button></p>';
		echo '<table class="widefat striped" id="sbs-rules"></table><p><button type="button" class="button" data-ai="rule-add">' . esc_html__( 'Add a rule', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button button-primary" data-ai="rule-save">' . esc_html__( 'Save rules', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p>';
		echo '<h2>' . esc_html__( '4. Broken links and bulk address update', 'sidcraft-search-boost-suite' ) . '</h2>';
		printf( '<p>%s <a href="%s">%s</a></p>', esc_html( sprintf( /* translators: %d: number of broken links */ _n( '%d broken link is waiting on the Broken Links tab.', '%d broken links are waiting on the Broken Links tab.', (int) Sidcraft_RankBoost_Links::count(), 'sidcraft-search-boost-suite' ), (int) Sidcraft_RankBoost_Links::count() ) ), esc_url( admin_url( 'admin.php?page=sidcraft-search-boost-suite&tab=links' ) ), esc_html__( 'Open Broken Links', 'sidcraft-search-boost-suite' ) );
		echo '<p><input type="text" id="sbs-old" class="regular-text" placeholder="' . esc_attr__( 'Old address', 'sidcraft-search-boost-suite' ) . '"> &rarr; <input type="text" id="sbs-new" class="regular-text" placeholder="' . esc_attr__( 'New address', 'sidcraft-search-boost-suite' ) . '"> <button type="button" class="button" data-ai="bulk-find">' . esc_html__( 'Find', 'sidcraft-search-boost-suite' ) . '</button> <span class="sbs-msg" aria-live="polite"></span></p><div id="sbs-bulk"></div>';
		echo '</div>';
	}

	/* ---------- AI Visibility ---------- */

	public static function render_aivis() {
		$o = Sidcraft_RankBoost_Visibility::all(); $name = Sidcraft_RankBoost_Visibility::OPTION; $runs = Sidcraft_RankBoost_Visibility::runs( 12 ); $plan = get_option( Sidcraft_RankBoost_Visibility::PLAN );
		echo '<div class="sbs-ai" data-panel="vis"><p>' . esc_html__( 'Does ChatGPT, Gemini, Claude or Perplexity name your brand when people ask about your field? This sends your questions to the services you tick, with web search on, and records whether you are named, where, whether your site is cited, and what is said.', 'sidcraft-search-boost-suite' ) . '</p>';
		echo '<div class="notice notice-info inline"><p>' . esc_html__( 'Honest limits: these are answers from each service\'s developer interface with web search. They are not identical to what one person sees in the ChatGPT or Gemini app, and answers change from run to run. Use the score as a trend measured the same way each time.', 'sidcraft-search-boost-suite' ) . '</p></div>';
		if ( $runs && null !== $runs[0]['score'] ) {
			$l = $runs[0]; $prev = $runs[1]['score'] ?? null; $d = ( null !== $prev ) ? $l['score'] - $prev : null;
			echo '<div class="sbs-score"><div class="sbs-big">' . esc_html( (string) $l['score'] ) . '<small>/100</small></div><div><strong>' . esc_html__( 'AI Visibility Score', 'sidcraft-search-boost-suite' ) . '</strong><br>' . esc_html( sprintf( /* translators: 1: percent named, 2: percent cited, 3: answers */ __( 'Named in %1$d%% of answers, your site cited in %2$d%%. %3$d answers in the last run.', 'sidcraft-search-boost-suite' ), round( $l['mention'] * 100 ), round( $l['cite'] * 100 ), $l['n'] ) ) . ( null !== $d ? '<br>' . esc_html( ( $d >= 0 ? '+' : '' ) . $d . ' ' . __( 'since the run before', 'sidcraft-search-boost-suite' ) ) : '' ) . '<br><small>' . esc_html__( 'Score = 50% named + 25% cited + 15% tone + 10% position in lists.', 'sidcraft-search-boost-suite' ) . '</small></div></div>';
			self::vis_report( $runs );
		} else { echo '<p><em>' . esc_html__( 'No results yet. Set up your questions below and run the first check.', 'sidcraft-search-boost-suite' ) . '</em></p>'; }
		echo '<h2>' . esc_html__( 'Run a check', 'sidcraft-search-boost-suite' ) . '</h2><p><button type="button" class="button button-primary" data-ai="vis-run">' . esc_html__( 'Run the check now', 'sidcraft-search-boost-suite' ) . '</button> <button type="button" class="button" data-ai="vis-clear">' . esc_html__( 'Delete saved results', 'sidcraft-search-boost-suite' ) . '</button> <progress id="sbs-vprog" hidden></progress> <span class="sbs-msg" aria-live="polite">' . ( is_array( $plan ) ? esc_html( sprintf( /* translators: 1: done 2: total */ __( 'A run is in progress in the background (%1$d of %2$d).', 'sidcraft-search-boost-suite' ), (int) $plan['i'], count( $plan['items'] ) ) ) : '' ) . '</span></p>';
		echo '<h2>' . esc_html__( 'Settings', 'sidcraft-search-boost-suite' ) . '</h2><form method="post" action="options.php">'; settings_fields( 'sidcraft_rankboost_vis_group' ); echo '<table class="form-table" role="presentation">';
		echo '<tr><th>' . esc_html__( 'Your brand names', 'sidcraft-search-boost-suite' ) . '</th><td><textarea name="' . esc_attr( $name ) . '[brand]" rows="3" class="regular-text">' . esc_textarea( $o['brand'] ) . '</textarea><p class="description">' . esc_html__( 'One per line: your business name and any other way people write it.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Your website address', 'sidcraft-search-boost-suite' ) . '</th><td><input type="text" class="regular-text" name="' . esc_attr( $name ) . '[domain]" value="' . esc_attr( $o['domain'] ) . '"></td></tr>';
		echo '<tr><th>' . esc_html__( 'Competitors', 'sidcraft-search-boost-suite' ) . '</th><td><textarea name="' . esc_attr( $name ) . '[comps]" rows="4" class="regular-text" placeholder="Acme | acme.com">' . esc_textarea( $o['comps'] ) . '</textarea><p class="description">' . esc_html__( 'One per line: name | website. Up to 8.', 'sidcraft-search-boost-suite' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Questions to ask', 'sidcraft-search-boost-suite' ) . '</th><td><textarea id="sbs-vq" name="' . esc_attr( $name ) . '[prompts]" rows="8" class="large-text" placeholder="' . esc_attr__( 'What is the best … in [city]?', 'sidcraft-search-boost-suite' ) . '">' . esc_textarea( $o['prompts'] ) . '</textarea><p class="description">' . esc_html( sprintf( /* translators: %d: maximum questions */ __( 'One per line, up to %d. Write them the way a customer would. Mostly questions without your brand name, so you can see whether you come up on your own.', 'sidcraft-search-boost-suite' ), Sidcraft_RankBoost_Visibility::MAXQ ) ) . '</p><button type="button" class="button" data-ai="vis-suggest">' . esc_html__( 'Suggest questions (AI)', 'sidcraft-search-boost-suite' ) . '</button></td></tr>';
		echo '<tr><th>' . esc_html__( 'AI services to ask', 'sidcraft-search-boost-suite' ) . '</th><td>';
		foreach ( Sidcraft_RankBoost_Visibility::engines() as $k => $l ) { $has = Sidcraft_RankBoost_Llm::has_key( $k ); printf( '<label style="display:block"><input type="checkbox" name="%s[engines][]" value="%s" %s %s> %s%s</label>', esc_attr( $name ), esc_attr( $k ), checked( in_array( $k, (array) $o['engines'], true ), true, false ), disabled( ! $has, true, false ), esc_html( $l ), $has ? '' : ' <em>(' . esc_html__( 'add a key in AI Setup', 'sidcraft-search-boost-suite' ) . ')</em>' ); }
		echo '<p class="description">' . esc_html__( 'Each question is asked once per service per run. 10 questions on 3 services = 30 requests (and the same number of small tone checks).', 'sidcraft-search-boost-suite' ) . '</p></td></tr>';
		echo '<tr><th>' . esc_html__( 'Automatic check', 'sidcraft-search-boost-suite' ) . '</th><td><select name="' . esc_attr( $name ) . '[freq]">';
		foreach ( array( 'off' => __( 'Off (only when I press the button)', 'sidcraft-search-boost-suite' ), 'weekly' => __( 'Every week', 'sidcraft-search-boost-suite' ), 'monthly' => __( 'Every month', 'sidcraft-search-boost-suite' ) ) as $k => $l ) { printf( '<option value="%s"%s>%s</option>', esc_attr( $k ), selected( $o['freq'], $k, false ), esc_html( $l ) ); }
		echo '</select></td></tr></table>'; submit_button(); echo '</form></div>';
	}

	private static function vis_report( array $runs ) {
		$run = $runs[0]['run']; $rows = Sidcraft_RankBoost_Visibility::run_rows( $run ); $eng = Sidcraft_RankBoost_Visibility::engines();
		// Trend.
		$pts = array_reverse( array_filter( wp_list_pluck( $runs, 'score' ), function ( $v ) { return null !== $v; } ) );
		if ( count( $pts ) > 1 ) { $w = 18; $h = 60; echo '<h3>' . esc_html__( 'Trend', 'sidcraft-search-boost-suite' ) . '</h3><svg role="img" aria-label="' . esc_attr__( 'Score over the last runs', 'sidcraft-search-boost-suite' ) . '" width="' . (int) ( count( $pts ) * $w ) . '" height="' . (int) $h . '">'; foreach ( array_values( $pts ) as $i => $v ) { $bh = max( 1, (int) round( $v / 100 * ( $h - 4 ) ) ); printf( '<rect x="%d" y="%d" width="%d" height="%d" fill="#2271b1"><title>%d</title></rect>', (int) ( $i * $w + 2 ), (int) ( $h - $bh ), (int) ( $w - 4 ), (int) $bh, (int) $v ); } echo '</svg>'; }
		// By service.
		echo '<h3>' . esc_html__( 'By AI service (last run)', 'sidcraft-search-boost-suite' ) . '</h3><table class="widefat striped" style="max-width:720px"><thead><tr><th>' . esc_html__( 'Service', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Score', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Named', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Cited', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Answers', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
		foreach ( $runs[0]['eng'] as $k => $s ) { printf( '<tr><td>%s</td><td>%s</td><td>%d%%</td><td>%d%%</td><td>%d</td></tr>', esc_html( $eng[ $k ] ?? $k ), esc_html( null === $s['score'] ? '–' : (string) $s['score'] ), (int) round( $s['mention'] * 100 ), (int) round( $s['cite'] * 100 ), (int) $s['n'] ); }
		echo '</tbody></table>';
		// Competitors.
		$sh = Sidcraft_RankBoost_Visibility::share( $rows );
		if ( $sh['comps'] ) {
			echo '<h3>' . esc_html__( 'You against competitors (last run)', 'sidcraft-search-boost-suite' ) . '</h3><table class="widefat striped" style="max-width:720px"><thead><tr><th></th><th>' . esc_html__( 'Answers naming them', 'sidcraft-search-boost-suite' ) . '</th><th>' . esc_html__( 'Answers citing their site', 'sidcraft-search-boost-suite' ) . '</th></tr></thead><tbody>';
			printf( '<tr><td><strong>%s</strong></td><td><strong>%d / %d</strong></td><td><strong>%d</strong></td></tr>', esc_html__( 'You', 'sidcraft-search-boost-suite' ), (int) $sh['brand'], (int) $sh['n'], (int) count( array_filter( $rows, function ( $r ) { return (int) $r['cited'] === 1; } ) ) );
			foreach ( $sh['comps'] as $n => $c ) { printf( '<tr><td>%s</td><td>%d / %d</td><td>%d</td></tr>', esc_html( $n ), (int) $c['m'], (int) $sh['n'], (int) $c['c'] ); }
			echo '</tbody></table>'; if ( null !== $sh['sov'] ) { echo '<p>' . esc_html( sprintf( /* translators: %d: percent */ __( 'Share of voice (your mentions out of all mentions of you and the competitors you listed): %d%%', 'sidcraft-search-boost-suite' ), round( $sh['sov'] * 100 ) ) ) . '</p>'; }
		}
		// Sources.
		$src = Sidcraft_RankBoost_Visibility::top_sources( $rows, 10 );
		if ( $src ) { echo '<h3>' . esc_html__( 'Sites the AI cited most (last run)', 'sidcraft-search-boost-suite' ) . '</h3><p>'; $i = 0; foreach ( $src as $d => $n ) { echo ( $i++ ? ' · ' : '' ) . esc_html( $d ) . ' (' . (int) $n . ')'; } echo '</p><p class="description">' . esc_html__( 'Getting listed, reviewed or mentioned on these sites is the most direct way to appear in AI answers.', 'sidcraft-search-boost-suite' ) . '</p>'; }
		// Question matrix.
		$by = array(); foreach ( $rows as $r ) { $by[ $r['prompt'] ][ $r['engine'] ] = $r; }
		echo '<h3>' . esc_html__( 'Question by question (last run)', 'sidcraft-search-boost-suite' ) . '</h3><table class="widefat striped"><thead><tr><th>' . esc_html__( 'Question', 'sidcraft-search-boost-suite' ) . '</th>';
		foreach ( array_keys( $runs[0]['eng'] ) as $k ) { echo '<th>' . esc_html( $eng[ $k ] ?? $k ) . '</th>'; }
		echo '</tr></thead><tbody>';
		foreach ( $by as $q => $cells ) {
			echo '<tr><td>' . esc_html( $q ) . '</td>';
			foreach ( array_keys( $runs[0]['eng'] ) as $k ) {
				$r = $cells[ $k ] ?? null; if ( ! $r ) { echo '<td>–</td>'; continue; }
				if ( ! (int) $r['ok'] ) { echo '<td title="' . esc_attr( $r['err'] ) . '">⚠</td>'; continue; }
				$tag = (int) $r['mentioned'] ? ( '✔' . ( null !== $r['rnk'] ? ' #' . (int) $r['rnk'] : '' ) . ( (int) $r['cited'] ? ' 🔗' : '' ) . ( null !== $r['sent'] ? ( (int) $r['sent'] > 0 ? ' 🙂' : ( (int) $r['sent'] < 0 ? ' 🙁' : '' ) ) : '' ) ) : '✘';
				printf( '<td><a href="#" data-ai="vis-view" data-id="%d">%s</a></td>', (int) $r['id'], esc_html( $tag ) );
			}
			echo '</tr>';
		}
		echo '</tbody></table><p class="description">✔ named · #n position in a list · 🔗 your site cited · 🙂/🙁 tone · ✘ not named · ⚠ the request failed (hover for the reason)</p><div id="sbs-vview"></div>';
		// Gaps.
		$gaps = array(); foreach ( $by as $q => $cells ) { $named = false; $who = array(); foreach ( $cells as $r ) { if ( (int) $r['ok'] && (int) $r['mentioned'] ) { $named = true; } foreach ( (array) json_decode( (string) $r['comps'], true ) as $c ) { $who[ $c['n'] ] = 1; } } if ( ! $named ) { $gaps[ $q ] = array_keys( $who ); } }
		if ( $gaps ) { echo '<h3>' . esc_html__( 'Gaps: questions where you were not named', 'sidcraft-search-boost-suite' ) . '</h3><ul class="ul-disc">'; foreach ( array_slice( $gaps, 0, 12, true ) as $q => $who ) { echo '<li>' . esc_html( $q ) . ( $who ? ' — ' . esc_html( sprintf( /* translators: %s: competitor names */ __( 'named instead: %s', 'sidcraft-search-boost-suite' ), implode( ', ', $who ) ) ) : '' ) . '</li>'; } echo '</ul>'; }
	}
}
