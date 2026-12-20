=== Sidcraft Search Boost Suite ===
Contributors: ssiddiqi4
Donate link: https://paypal.me/SSiddiqi275
Tags: seo, schema, sitemap, redirects, alt text
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 3.10.5
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Hands-off SEO for pages and posts: automatic titles, descriptions, social cards, structured data, redirects and image alt text. No setup needed.

== Description ==
**Sidcraft Search Boost Suite optimises every page and post on its own, and gives you the tools of a full SEO suite when you want them.** Install it and it keeps working as you publish and edit: nothing to configure, no keywords to enter.

It is an independent plugin by Suhaib Siddiqi and is not affiliated with, endorsed by or connected to any other SEO product, service or company.

* **Automatic on every page:** titles, descriptions, canonical and robots rules, social cards, structured data, an XML sitemap you can submit, image alt text, excerpts and related links.
* **Editor sidebar:** live search-result preview, SEO and readability scores, scoring for up to five search phrases per page, ready-made fixes and schema fields, right in the block editor.
* **Search appearance:** title and description templates with %%variables%% for every post type, category, tag, author, search and 404, plus a bulk editor.
* **Import from Yoast SEO, Rank Math, All in One SEO and SEOPress:** titles, descriptions, phrases, social fields, templates and redirects.
* **Schema:** business or person, Product (WooCommerce or Sidcraft Commerce), Event, Recipe, How-to, Video, Review, FAQ, author profiles and custom JSON-LD.
* **Store SEO for WooCommerce and Sidcraft Commerce:** cart, checkout and account pages kept out of search, one clean set of product structured data with GTIN and MPN, price and stock on sharing tags, %%price%%, %%sku%%, %%brand%% and %%stock%% in title templates, and a check for products with missing details.
* **Image Optimization:** scale down large pictures (new and existing), serve WebP or AVIF copies, including for pictures moved to a CDN with Sidcraft Cloud Media Offload, lazy loading, tidy file names, and a list of heavy images (over 500 KB by default, adjustable up to 1 MB) showing where each is used, with file name and alt text editing, also for every picture on a page you choose. Pictures over that size are recompressed too, even when their pixel size is already small. Originals are never overwritten.
* **Redirects:** automatic, exact, prefix and pattern (regex), 410 gone, CSV import and export.
* **Search Console insights:** what each page ranks for, pages closest to page one, titles that earn too few clicks, a weekly email, Core Web Vitals from real visitors.
* **AI-search readiness:** llms.txt, rules for each AI crawler, answer-engine checks.
* **Self-repairing:** broken links, orphan pages, a daily audit and Autopilot with undo.
* **More:** breadcrumbs, hreflang, news, video and image sitemaps, robots.txt editor, RSS controls, speed tools, private visitor statistics, WP-CLI and REST API.

== External services ==

This plugin can send page addresses to the **IndexNow** protocol endpoint so that participating search engines (Microsoft Bing, Yandex, Seznam, Naver and others) learn about new, changed or removed pages quickly.

* **What is sent:** the public address (URL) of a page, the site's host name, and a random key that identifies the site. Nothing else: no page content, no visitor data, no personal data.
* **When:** only if you switch it on (it is off by default), when a public page or post is published, updated or removed, and only on a live public site. It is never sent from a local or private site (localhost, IP address, `.local` or `.test` domains), from a site set to "discourage search engines", or from a non-production environment.
* **Where:** `https://api.indexnow.org/indexnow`
* **Service:** IndexNow, operated with participating search engines. Documentation: https://www.indexnow.org/documentation
* **Terms and privacy:** https://www.indexnow.org/terms and the Microsoft Privacy Statement at https://privacy.microsoft.com/privacystatement

It is off until you tick "Tell Bing & other IndexNow search engines..." under **Sidcraft Search Boost Suite > Settings**, and you can turn it off again at any time. The plugin also serves a plain-text key file at `/{key}.txt` on your site, which IndexNow uses to confirm that you own the site.

**Optional broken-link check of other websites.** If you tick "Broken-link scan also checks links to other websites" (off by default), the plugin sends a lightweight HEAD or GET request to each external address that appears in your content, to see whether it still exists. Only the linked address is requested, nothing about your site or visitors is sent, and only the HTTP status is read. With the option off, only links to your own site are checked. If one of your own addresses redirects to another website, the redirect is not followed, so those requests never leave your server.

No other external services are used. No data is collected by the plugin author.

**Search Console, Analytics, Core Web Vitals and Bing (only if you connect them under Insights; all off by default).**

* **Google Search Console API and Google Analytics Data API** (`https://www.googleapis.com/` and `https://analyticsdata.googleapis.com/`, sign-in at `https://oauth2.googleapis.com/token`): once a day the plugin signs in with the service-account key you pasted and reads your own search statistics and, if you entered a property, visit counts. What is sent: the signed sign-in request and your property address. Nothing about visitors leaves your site. Terms: https://developers.google.com/terms and https://policies.google.com/privacy
* **Chrome UX Report API** (`https://chromeuxreport.googleapis.com/`), only if you tick "check Core Web Vitals" and add a key: the address of up to 40 of your pages a day is sent to Google to get real-visitor speed data. Same terms and privacy links as above.
* **Bing Webmaster API** (`https://ssl.bing.com/webmaster/api.svc/`), only if you add a key: your site address and API key are sent to Bing to read your top search phrases. Privacy: https://privacy.microsoft.com/privacystatement

* **Google Indexing API** (`https://indexing.googleapis.com/`, sign-in at `https://oauth2.googleapis.com/token`), only if you tick it under Insights and choose content types (Google supports this API only for job posting and live-stream pages, not ordinary posts, pages or products): when a page of a chosen type is published, updated or unpublished, or when you press the button, its address is sent to Google with the service-account key you saved. Nothing else is sent. Terms: https://policies.google.com/terms and https://policies.google.com/privacy
* **Rank tracker** uses the Search Console API described above: the phrases you list are sent to Google to read their daily position for your site.
* **Competitor check** reads the public pages you type (from your server, with a request like a search engine's) and measures them. Only if you tick the AI box, the measurements (numbers, not page text) are sent to your chosen AI service. **URL inspection** uses the Search Console API described above and sends one of your page addresses to Google.

The service-account file and the keys are stored encrypted with the salts in your wp-config.php and are never shown again.

**AI features (Content AI, Link Genius, AI Visibility; all off until you pick a service under AI Setup: the AI connection built into WordPress 7.0+, or your own key).** You choose the service and pay it directly. Requests are made only when you press a button, or when you switch on the scheduled AI Visibility check.

* **OpenAI** (`https://api.openai.com/`), **Anthropic** (`https://api.anthropic.com/`), **Google Gemini** (`https://generativelanguage.googleapis.com/`), **Perplexity** (`https://api.perplexity.ai/`), or an OpenAI-compatible address you type in: the text you type or the page text you select (capped in length) is sent with your key to write titles, descriptions, articles, anchors and keyword variations. Bulk image descriptions send a reduced copy of each image you pick. AI Visibility sends only the questions you list, and a short passage about your brand from each answer to judge its tone. Terms and privacy are those of the service you choose: https://openai.com/policies, https://www.anthropic.com/legal, https://ai.google.dev/gemini-api/terms, https://www.perplexity.ai/hub/legal
* **Serper.dev** (`https://google.serper.dev/`) or **Brave Search API** (`https://api.search.brave.com/`), only if you add a key: the keyword you research is sent to get the current top results. Your server then reads those public pages (it sends them an ordinary page request) to measure length, headings and links. Terms: https://serper.dev/terms and https://brave.com/search/api/

Keys are stored encrypted with the salts in your wp-config.php and are never shown again. A daily request limit (default 300) stops a runaway bill. The plugin author receives nothing.

== Installation ==

1. Upload the `sidcraft-search-boost-suite` folder to `/wp-content/plugins/`, or install it from the Plugins screen.
2. Activate **Sidcraft Search Boost Suite**.
3. That is all. Open **Sidcraft Search Boost Suite** in the admin menu to see how your pages score, and press **Run audit now** to check everything straight away.
4. Open the **Help** tab for the illustrated User Guide: browse by topic or search it. The same guide is in the plugin's `docs` folder (open `docs/index.html`).

== Frequently Asked Questions ==

= What can it do, in detail? =

**Version 3 additions**

* **Editor sidebar** (block editor): search-result preview for desktop and mobile, SEO and readability scores that update as you type, main-phrase checks, Flesch reading ease, a "Fix" tab with ready-made titles and descriptions, Search Console data for the page, and schema fields.
* **Search appearance:** templates with variables such as %%title%%, %%sitename%%, %%sep%%, %%category%% for each post type, taxonomy, author, archive, search and 404; noindex and "not in sitemap" per kind; SEO fields for categories, tags and authors; a bulk editor for titles, descriptions, phrases and noindex.
* **Import wizard:** copies data from Yoast SEO, Rank Math, All in One SEO and SEOPress, with a test run that changes nothing. Nothing is deleted from the other plugin.
* **Schema builder:** Organization as a business (address, phone, hours, profiles) or a person; per page: Article types, Product, Event, Recipe, How-to, Video, Local business, Person, Review, FAQ; WooCommerce and Sidcraft Commerce products and events, and embedded videos, found automatically; author profiles; custom JSON-LD.
* **Redirects:** exact, "starts with" and pattern rules, 301/302/307/308/410/451, CSV import and export.
* **Breadcrumbs:** block, shortcode and template function, and a BreadcrumbList on every kind of page.
* **hreflang:** from Polylang or WPML, or typed per page.
* **Sitemaps:** index with page, post, custom type and taxonomy files, plus Google News, video and image data, real files in the site folder, and notification of IndexNow search engines.
* **Files:** robots.txt editor with a rule for each AI crawler (and a button that copies your BotVanguard choice), llms.txt, a guarded .htaccess block with automatic undo, RSS feed controls.
* **Search Console insights:** connect your own Google service account; see what each page ranks for, pages at positions 8 to 20, titles with a low click rate (with ready-made rewrites), GA4 visits, Bing queries, Core Web Vitals per page with the fix that belongs to each problem, and a weekly email.
* **AI-search readiness:** a score and checks for direct answers, question headings, lists, short sections, author details, freshness, sources and crawler access.
* **Autopilot:** after the daily check, missing excerpts, orphan-page links and image descriptions are fixed by themselves, with a change log and one-click undo.
* **Developers:** REST API (sidcraft-rankboost/v1) and WP-CLI commands (wp sidcraft-seo).

**Automatic on every page**
* **Titles and descriptions.** A page title kept under 60 characters (the site name is added when it fits) and a meta description written from the first real paragraph of the page. Headings and button labels are skipped, so descriptions read like sentences. A hand-written excerpt is used when you have one.
* **Canonical address and robots rules.** Search results, 404 pages, date archives, attachment pages and thin tag pages are kept out of search results.
* **Social sharing cards** for Facebook, LinkedIn and X, using the featured image, the first image in the page, or a default image.
* **Structured data (JSON-LD).** Organization, WebSite with search box, WebPage, BlogPosting, BreadcrumbList, and FAQPage whenever a page has question-style headings followed by answers.
* **Sitemap generator.** Builds its own `/sitemap.xml` (an index plus files for pages, posts, custom post types and categories/tags, with last-modified dates and featured images). Noindex, password-protected and thin pages are left out. It updates by itself, is listed in robots.txt, and the Overview tab shows how to submit it to Google Search Console and Bing Webmaster Tools, plus a button that sends every address to IndexNow.
* **Image alt text.** Written for every image that has none: new uploads, the existing media library and images inside page content. Camera-roll names such as "IMG_1234" fall back to the page title. Images you marked as decorative are left alone.
* **Excerpts.** A short excerpt for posts that have none. Excerpts you wrote are never changed.
* **Internal links.** Posts that link to no other page get a short "You may also like" list of related posts.

**Speed & Database (optional)**
A page cache, HTML/CSS/JavaScript minify, database backup (download database.sql), database clean-up (revisions, spam, expired transients, orphaned data), a scan for the leftovers of deleted plugins, and performance debugging (health checks, speed test, slow-page log, error-log reader). Every option is off until you switch it on. The cache is stored as files in the uploads folder and needs no change to wp-config.php or the server; use only one caching plugin at a time.

**Page Quality (built in)**
A 0 to 100 score for every page from measured reading (active time, scroll depth, quick exits, click-through), joined with Google Search Console clicks and impressions. Set weak pages to Draft, noindex or 301 them, with undo.

**Visitor Stats (built in)**
Private, cookie-free visitor statistics in your dashboard (Sidcraft Search Boost Suite > Visitor Stats): visitors, page views, pages per visit, bounce rate, time on page, live visitors, top pages, traffic sources, referring sites, campaigns, countries (with Cloudflare), browsers, systems, devices and broken-link (404) hits. No cookies, no stored IP addresses, nothing sent to another service, and it works with page caches. Exclude roles and your own IP addresses (with an "Add My IP Address" button), respect Do Not Track, export CSV, automatic clean-up of old data.

**Self-repairing**
* **Suggestions, without AI.** For problems that need a person (short titles, short descriptions, long sentences, missing headings, thin pages, main phrase missing from the title or first paragraph, no image) the plugin builds ready-to-use suggestions from the text, headings, categories and media already on your site. One click applies a suggested search title, description or featured image; another opens the page for editing. No AI service is used and nothing leaves your server.

* **Broken URLs tab.** Lists addresses on your site that visitors or search engines asked for but that do not exist, with how often, when, and where the visitor came from. Redirect each to the right page with one click (a likely match is suggested), redirect them all at once, or dismiss them.

* **Broken Links tab.** Scans the links inside your pages, posts and Sidcraft Page Builder layouts, lists the ones that lead nowhere (missing pages, unpublished pages, missing files) and fixes each with a click: use a new address (the closest matching page is suggested), redirect the old address, remove the link but keep its words, or ignore it. Scans repeat daily.

* **Unlinked & Archive tab.** Finds pages and posts that nothing links to (menus, widgets, other content, page-builder layouts, front page and posts page are all checked) and moves the ones you select to a hidden Archive that you can restore from at any time. Nothing is archived without your click. The scan reads the site in small steps, so it stays light on large sites.
* **One-click fixes.** The overview shows how many pages are good, need work or are poor. Click a score card to see those pages, then fix them in one click: orphan pages get a link from a related page, pages that link nowhere get a related-page list, empty excerpts are written, and very long web addresses are shortened (the old address redirects). Problems that need a person, such as thin content, are listed with plain advice.
* **Automatic redirects.** When you change a page address, a 301 redirect from the old address is created for you.
* **Broken links repaired.** A missing address that closely matches a real page (a typo, an old slug, a different ending) is redirected to that page. Everything else is logged so you can decide.
* **Daily audit.** Every page and post is scored from 0 to 100 on practical checks, with plain-language issues and a main phrase found automatically. The dashboard shows what is most worth fixing.
* **Instant notification.** New and changed pages are announced to Bing, Yandex and other IndexNow search engines (live public sites only, see "External services").

**Works with the Sidcraft Page Builder**
Text written in Sidcraft Page Builder is read and optimised like normal content. The plugin also works with the block editor, classic editor and other page builders.

**Plays well with other SEO plugins**
If Yoast SEO, Rank Math, All in One SEO, SEOPress or The SEO Framework is active, Sidcraft Search Boost Suite stops printing titles, descriptions, social cards, structured data and sitemap changes so nothing is duplicated. Auditing, redirects, alt text and IndexNow keep running.

**You stay in control**
Every automatic action has an on/off switch under **Sidcraft Search Boost Suite > Settings**. On any single page, the **Sidcraft Search Boost Suite** box on the edit screen lets you override the title, description or main phrase, or hide the page from search engines. You never have to.

**What it cannot do**
It does not write or improve your content. Short pages are flagged, not lengthened. The score and the main phrase are guidance, not a ranking guarantee. IndexNow helps Bing and similar engines; Google finds pages through the sitemap.


= What are Content AI, Link Genius and AI Visibility? =

**Content AI** (needs your own AI key): 45 writing tools; keyword and search-result research (recommended length, headings, links, pictures and shared terms from the pages that rank now, when you connect a search-results service, or a clearly labelled AI estimate when you do not); long-form articles written section by section and saved as drafts, never published; bulk SEO titles and descriptions and bulk image descriptions that you review before saving; a RankBot assistant with 140+ starter prompts; and an AI tab in the editor sidebar for titles, descriptions, main phrases, intros and FAQs.

**Link Genius:** finds words in a page that match another page's title or main phrase and adds the link in one click, with undo; shows which pages could link to a page nothing links to; keyword rules with variations (the AI can suggest them) that link while the page is shown without changing the saved text; bulk replace of one address with another. The matching runs on your server; the AI is used only when you ask for variations or a better anchor.

**AI Visibility:** asks ChatGPT, Gemini, Claude and Perplexity the questions you list, with web search on, and records whether your brand is named, where in a list, whether your site is cited, the tone, which sites are cited and which competitors are named, with a score and history. The answers come from each service's developer interface and are not identical to what one person sees in an app, so treat the score as a trend.

= Does the AI publish anything or change my pages on its own? =

No. Results are shown to you first. Articles are saved as drafts. Titles, descriptions and image descriptions are saved only for the rows you tick. Link suggestions are added only when you press the button. Automatic link rules are yours; you can switch them off with one tick.

= What did version 3.2 add? =

A More SEO tab (verification codes, link rules, robots and noindex rules, social tags, image text formats, deleted-page handling, link counts, settings export and import), a primary category, Local SEO with several locations and a KML file, a sitemap page for visitors (`[sidcraft_sitemap]`), eight more structured-data types, the Google Indexing API for job and live-stream pages, and a Rank tracker fed by Search Console.

= Can I let editors use some of the plugin without making them administrators? =

Yes. On the Roles tab, give a role one or more areas (reports, content tools, redirects and 404s, search settings, editing SEO fields). People in that role see only those tabs and can use only those buttons and forms. Administrators always have everything, and AI and Google keys, speed and database tools, migration and the Roles tab stay administrators only.

= Do I need to set anything up? =

No. All automatic features are on by default. Settings exist only if you want to switch something off.

= Will it change my content? =

It does not rewrite your text. It writes meta tags in the page head, fills in missing image alt text and empty excerpts, and adds a short related-posts list to posts that link nowhere. Each of these can be switched off.

= How is the description chosen? =

From a hand-written excerpt if there is one, otherwise from the first real paragraphs of the page. Headings, labels and shortcodes are skipped.

= Does it work with my page builder or theme? =

It works with any theme that calls `wp_head()` and the standard title support. It reads normal post content and Sidcraft Page Builder pages. For other builders that store text outside the post content, descriptions fall back to the excerpt or the title and site name.

= I already use Yoast SEO / Rank Math / another SEO plugin. =

Sidcraft Search Boost Suite detects it and stops printing titles, descriptions, social cards, structured data and sitemap changes so nothing is duplicated. Redirects, alt text, the audit and IndexNow still work.

= Does it add a sitemap? =

Yes. It creates `/sitemap.xml` itself (and turns off the duplicate WordPress sitemap) and adds it to robots.txt. Submit that address once in Google Search Console and Bing Webmaster Tools; the Overview tab has the links and a button that sends all addresses to IndexNow. To keep the WordPress sitemap instead, untick "Create our own /sitemap.xml" in Settings. If another SEO plugin provides a sitemap, this one steps aside automatically.

= Which structured data does it add? =

Organization, WebSite (with search box), WebPage, BlogPosting for posts, BreadcrumbList, and FAQPage when a page has two or more question headings with answers. It does not add product, event, recipe or review markup.

= Does it work for multilingual sites? =

Titles, descriptions and the audit work for any language. There is no translation-plugin integration (such as hreflang output) in this version.

= Will it slow my site down? =

Titles, descriptions and structured data are built per request from data WordPress has already loaded. The audit runs once a day in small batches. Redirect and 404 handling use one indexed database lookup.

= What happens if I uninstall it? =

The plugin stops. Its tables and settings are kept unless you ticked "Delete all Sidcraft Search Boost Suite data when the plugin is deleted" in Settings before deleting it.

= Why do I only see "Check" next to an address on the Broken URLs tab? =

Check, Block and Unblock work together with the free plugin **Sidcraft BotVanguard**:

* **Check** works on its own. It looks up the visitor's host name and tells you whether the address belongs to a genuine search engine crawler such as Googlebot or Bingbot, or is not one.
* **Block** and **Unblock** need Sidcraft BotVanguard to be installed and active. Sidcraft Search Boost Suite shows the buttons only when it finds that plugin, and it does the blocking through it, so the address is added to (or taken off) the BotVanguard block list. Without BotVanguard you only see Check.

To get the buttons, install and activate Sidcraft BotVanguard (Plugins > Add New > Upload Plugin, or search for it), then reload the Broken URLs tab. Nothing else needs to be set up. Older versions of the same plugin (Sidcraft Bot Shield, BotVaguard) also work.

= How does Block protect me from blocking Google by mistake? =

Before an address is blocked, Sidcraft Search Boost Suite checks whether it is a genuine search engine crawler. If it is, it is not blocked, because that would remove your pages from search results. An address on your BotVanguard "Never block these addresses" list is shown as "never blocked" and cannot be blocked from here. A blocked address stays on the list until you press Unblock, and you can manage the whole list in BotVanguard.

= Someone keeps asking for addresses like /-/-/-/-/-/-/-/-/-/-. Can I block them? =

Yes, and it is on by default. A real page address never looks like that, so Sidcraft Search Boost Suite treats a request for a path made only of slashes, dashes, dots and underscores (six or more slashes), or a site search for one, as junk. The visitor gets a plain "Forbidden" at once and the address is **blocked for good**. You can see the addresses blocked this way under Settings.

* **Permanent blocking needs Sidcraft BotVanguard.** Search Boost Suite adds the address to the BotVanguard block list, which you can edit under BotVanguard > Bots. Without BotVanguard the junk request is still refused every time, but the address cannot be blocked for good.
* **Safety:** genuine search engine crawlers (checked by reverse DNS), addresses on your BotVanguard "Never block these addresses" list, and logged-in users are never blocked.
* **More patterns:** under Settings > "Junk paths: more patterns" add words or pieces of an address, one per line (at least 4 characters). A visitor whose address or search contains one of them is treated the same way. For example `wp-content/plugins/zzz` or `/.env`.
* **Switch it off:** untick "Block for good an address that asks for a junk path" under Settings.
* **To unblock** an address by mistake, remove it from the BotVanguard block list (BotVanguard > Bots), or press Unblock next to it on the Broken URLs tab.

= Is anything sent to the author? =

No. See "External services" for the one optional request the plugin makes (IndexNow).

== Other plugins from the same author ==

* [Sidcraft Media Offload](https://wordpress.org/plugins/sidcraft-cloud-media-offload)
* [Sidcraft Page Builder](https://wordpress.org/plugins/sidcraft-page-builder)
* [Sidcraft Commerce for Sidcraft Page Builder](https://wordpress.org/plugins/sidcraft-commerce-for-sidcraft-page-builder)
* [Sidcraft Restaurant](https://wordpress.org/plugins/sidcraft-restaurant-for-sidcraft-commerce)
* [VidCellar](https://wordpress.org/plugins/vidcellar-lite)
* [Canvasly Web Studio](https://canvasly.pro)

== Screenshots ==

1. The Overview screen: average score, how many pages are good, and the issues most worth looking at.
2. Pages & Posts, with the lowest scores first and plain-language reasons.
3. Broken URLs: the addresses visitors and bots asked for that do not exist, with one-click redirect, 410 Gone, and Check / Block / Unblock for visitor addresses (Block and Unblock need Sidcraft BotVanguard).
4. Redirects & 404s: automatic and manual redirects.
5. Speed & Database, Cache & minify: page cache, cache schedule, and HTML, CSS and JavaScript minify.
6. Speed & Database, Database: download a backup, clean old revisions, spam, transients and orphaned data, find leftovers of deleted plugins, with a maintenance schedule.
7. Speed & Database, Performance & debug: server health checks and a speed test.
8. Settings: every automatic feature has an on/off switch.

== Changelog ==

= 3.10.5 =
* Review fix: the page output buffer used for "Do not load Google Fonts" and "Delay scripts" now uses WordPress's own template enhancement output buffer (WordPress 6.9 and newer) instead of opening one in the plugin. On older WordPress those two switches have no effect.

= 3.10.4 =
* Removed the boxes for adding your own code to the head, body and footer. Code saved there is no longer printed.

= 3.10.2 =
* Security and review fixes: the broken-link scan, speed test and competitor check follow a redirect from your own address only while it stays on your site. Another website is contacted by the link scan only when "check links to other websites" is on.
* Security: copies of .htaccess and llms.txt are now kept in the database (download them on the Robots, llms.txt & feeds screen), and database clean-up copies are plain .sql files with unguessable names. The plugin no longer writes any .php file; copies and stubs made by older versions are converted or removed.
* Security: "Other meta tags" keeps only name/property and content tags; http-equiv tags are dropped there and in the head, body and footer code boxes.
* Security: AI link text, AI titles and descriptions, "pages that need links" and the missing-description lists now check that you may edit each page.

= 3.10.1 =
* Plugin Check clean-up: the custom login address no longer uses a global variable to remember that the request is for it.

= 3.10.0 =
* New: Script Manager (Speed & Database). Switch off a script or stylesheet on every page, on every page except some, or only on some (path, wildcard or regex), for logged-in or logged-out visitors, on desktop or mobile. Testing mode applies rules to administrators only. "Scan scripts" in the admin bar lists what a page loads and starts a rule in one click. ?sbs_sm_off=1 shows a page with all rules off.

= 3.9.0 =
* New: "Tweaks & loading" screen under Speed & Database. Switches for removing jQuery Migrate, Google Fonts, the Google Maps API, WordPress global styles, the password strength meter, the missing-favicon request, self pingbacks, XML-RPC, the standard RSS feeds and feed links, REST API links, comments, the comment website field and revisions; an autosave interval; REST API for logged-in users only (with an allow list).
* New: WooCommerce switches: no cart fragments, scripts and styles only on shop pages, no WooCommerce widgets, no dashboard status box.
* New: defer JavaScript (with exclusions), delay analytics/chat scripts until the first visitor interaction, lazy-load iframes, no video preload.
* New: DNS prefetch, preconnect and preload lists, and speculative loading (prefetch or prerender).
* New: custom login address (wp-login.php answers "not found"; SIDCRAFT_SBS_LOGIN_OFF in wp-config.php switches it off) and your own code for the head, body and footer.

= 3.8.3 =
* Review fixes: generating the sitemap no longer sends page addresses to IndexNow unless IndexNow and "send the whole sitemap" are both switched on; the sitemap REST route now says nothing was sent when they are off.
* Review fixes: the sidebar routes (insights, AI fix, link suggestions, SEO data) now need the "Edit SEO fields" capability as well as permission to edit the post.
* Review fixes: image file names are escaped before they are put into page markup; JSON sent by the plugin's screens (bulk editor, link rules, schema templates, chat) is cleaned key by key and value by value; SCRIPT_NAME is sanitised.
* Fix: backup copies of .htaccess and llms.txt now go to a closed uploads/sidcraft-search-boost-suite/private/ folder. The "deny all" rule that older versions put one level up also blocked the minified CSS and JavaScript the plugin serves; it is removed when found.
* Plugin Check clean-up: translator comments on the progress-bar texts, the picture retry uses delete_post_meta_by_key, and the Page Quality redirect target is sanitised before it is trimmed.
* Change: the plugin no longer prints raw script and style tags. The small admin scripts and the breadcrumb style go through WordPress's own queue (wp_register_script, wp_enqueue_script, wp_add_inline_script and wp_add_inline_style).

= 3.8.2 =
* Fix: one picture that cannot be resized (for example its file is missing) used to be tried again and again, so the progress bar stopped with "the same pictures keep failing" and showed no reason. Now such a picture is set aside after one failed try, the rest carry on to the end, and a list under the button names each picture (with a link), the reason, and a Try these again button. The stop message also shows the reason and the file name.

= 3.8.1 =
* Review fixes: the Google Trends list is no longer loaded when you open the tab; it is requested only after you press Show, with a note that Google can see your server's IP address and chosen country. "Also write llms.txt as a real file" (and `wp sidcraft-seo llms`) no longer overwrites a llms.txt that this plugin did not write unless you tick "Replace it" (or pass --replace), and then keeps a private copy first. The free-text ".htaccess extra lines" box is removed; only the plugin's own gzip and browser-cache lines are written. The readme now lists Google Trends and PageSpeed Insights.

= 3.8.0 =
* New: Page Quality (Search Boost Suite > Page Quality). Every page with at least 5 measured visits gets a score from 0 to 100 (Good, Fair or Low) from real reading: active time (the clock stops after 30 seconds without a scroll, tap, key or mouse move), how far down the article was read, quick exits (under 15 seconds without going on) and click-through to another page. Robots are never counted and recent visits weigh more. The table joins each page with Google Search Console clicks, impressions and position, and can be filtered, sorted and downloaded as CSV.
* New: from that table, tick pages and set them to Draft, add noindex, 301-redirect them or move them to the Archive. Draft, noindex and 301 are logged and can be undone. Nothing is ever deleted.
* Visitor Stats: the page script now measures active time instead of plain visible time, records scroll depth and click-through, and on phones also checks in at 10, 30 and 60 seconds. Visits before this version are not used for quality scores. Clear your page cache once after updating.

= 3.7.8 =
* Image Optimization: "Convert the next batch" and "Resize the next batch" now have an "Images per batch" dropdown, from 10 to 300 in steps of 10 (20 by default). Your choice is remembered. Bigger batches get more time to finish, so a slow server may still stop early; press the button again for the rest. A red warning under each button says to run small batches unless the server has plenty of resources, because a batch that is too large can cause a 500 or 504 error. The new "Convert all" and "Resize all" buttons work through the whole library ten pictures at a time with a progress bar and a Stop button; they wait and retry when the server is slow, and stop with a message instead of showing a 500 or 504 error.

= 3.7.7 =
* Image Optimization: the list of heavy images now leaves out pictures that visitors already get as a smaller WebP or AVIF copy, says how many were left out, and shows under each picture why it is still listed (not optimized yet, recompressing did not make it smaller, or already recompressed and still over the size). PNG files rarely get smaller when recompressed; choosing WebP or AVIF in step 2 is what takes them off the list.

= 3.7.6 =
* Image Optimization: pictures between 500 KB and 1 MB are now optimized too. A new "Heavy pictures" size (300 KB, 500 KB, 750 KB or 1 MB; 500 KB by default) decides which pictures are recompressed by "Resize the next batch" even when their pixel size is already within the limit (for example a 1 MB picture of 1200 × 800), and which pictures the list at the bottom shows. Changing the size checks the pictures again. A new option, "Recompress new uploads that are larger than this automatically" (off until you switch it on), does the same to each new upload while WordPress is creating its sizes. The original file is always kept.

= 3.7.5 =
* New Image Optimization tab: resize new uploads and existing images, WebP or AVIF copies (also for images moved to a CDN with Sidcraft Cloud Media Offload), lazy loading, tidy file names, and a list of images over 500 KB showing where each is used, with file renaming and alt text editing, also picture by picture for a chosen page.
* Up to five search phrases per page: the main phrase and four others, each with its own score, in the block-editor sidebar and the editing-screen box. Extra phrases are imported from Rank Math, Yoast SEO, All in One SEO and SEOPress.
* Store SEO for WooCommerce and Sidcraft Commerce: store pages out of search results and sitemaps; filtered product lists set to noindex; GTIN and MPN fields; versions' price range and verified reviews for Sidcraft Commerce; the shop's duplicate product structured data switched off; price, stock and brand sharing tags; new title variables; a product check.
* Products no longer get an automatic excerpt (in a shop it is the visible short description).
* Fixed a PHP warning on the WooCommerce shop page.
* Fixed: pages whose SEO fields were edited in the block-editor sidebar were left out of the sitemap.
* Google Indexing API: a clearer warning that Google supports it only for job posting and live-stream pages.

= 3.7.4 =
* WordPress.org review fixes: the standalone Visitor Stats endpoint (hit.php) that started WordPress itself is removed (the REST route does the counting); the page cache and HTML minify now use WordPress's own output-buffer filter (WordPress 6.9 and newer) instead of opening a buffer; IndexNow and the weekly sitemap send are off until you switch them on, and say where they send; the error-log button no longer loads a core file; saved safety copies and .htaccess backups start with a line that makes a direct web request print nothing; restoring an archived page needs permission to publish when it was published before; a junk-path visitor is permanently blocked only after three requests in a day, never an IPv6 address; request addresses are sanitised with esc_url_raw(); the Visitor Stats table and report cache use the longer sidcraft_vs_ prefix (the old table is renamed automatically).


= 3.7.3 =
* Change: "Tables of unknown owner" now lists only tables that no installed plugin, must-use plugin or theme refers to. A table whose name (or its leading word, such as sidccofo_) appears in the code of anything installed is treated as in use and left out, and "Clean up any plugin by name" refuses to remove such a table. If the files cannot all be checked in time, no unknown tables are listed.



= 3.7.2 =
* Fix: the leftover scan now recognises the other Sidcraft plugins (Commerce, BotVanguard, VidCellar, Mail SMTP, Page Builder) and the earlier name of this plugin (Sidcraft AutoSEO). Their tables were listed as "unknown owner", which could have led to deleting the live tables of a plugin that is still in use. Installed plugins' tables are now protected, and tables of deleted ones are offered as leftovers.
* New: tables that belong to another WordPress install sharing the database (they have their own options table under another prefix) are listed for information only and are never offered for removal. Tables that look like a copy of this plugin's own under another prefix are labelled as such.




= 3.7.1 =
* Plugin Check clean-up: escaping of form field names and tab links, a note on a template data key, and the changelog shortened here (the full list is in changelog.txt).




= 3.7.0 =
* New: clean up after ANY plugin, not only the ones the scan knows. Tables of unknown owner can be suspended (renamed, as a safe test), restored, downloaded one by one, or deleted with a safety copy. "Clean up any plugin by name" finds every table, setting, temporary entry and scheduled task that starts with the names you type and removes what you choose, with a safety copy first. Names that could match WordPress, this plugin or a plugin that is still installed are refused.





= 3.6.3 =
* New: the leftover scan (Speed & Database > Database) now recognises Nextend Smart Slider 3, SEOPress, MetaSlider, Fluent Forms, WP Super Cache and Duplicator, so their tables, settings and scheduled tasks are listed and can be removed after the plugin is deleted. Smart Slider keeps its tables (nextend2_*) when it is uninstalled, which is why they stayed.





= 3.6.2 =
* Change: the second row of screens under each top tab is now a row of buttons, with the current screen highlighted, so it is easier to see.





= 3.6.1 =
* Change: the 31 tabs are now eight (Overview, Search appearance, Content, Links & redirects, Reports, Speed & Database, Settings, Help), each with a second row of links for the screens inside it. Nothing was removed, every screen keeps its address, and a top tab is hidden when a person's role gives no access to any screen inside it.
* The User Guide and its screenshots show the new layout.





Older versions are listed in changelog.txt in the plugin folder.

== Upgrade Notice ==

= 3.0.0 =
A big release: editor sidebar, templates, importers, schema builder, Search Console insights, AI-search tools and Autopilot. Everything new is optional and off or automatic-safe by default.

= 2.1.0 =
New: download a database backup (database.sql) and clean up what deleted plugins left behind, with a safety copy first.

= 2.0.7 =
New: addresses that ask for junk paths like /-/-/-/-/-/ are blocked for good (needs Sidcraft BotVanguard).

= 2.0.6 =
Small code clean-up from the WordPress.org Plugin Check. No change to how the plugin works.

= 2.0.5 =
Bring back Block / Unblock for visitor addresses now that the plugin is called Sidcraft BotVanguard.

= 2.0.4 =
Stops PHP notices in the error log on unusual page addresses.

= 2.0.3 =
Visitor Stats recovers by itself from a failed load and puts less load on the server.

= 2.0.2 =
Fixes minified scripts being blocked as insecure content on https sites. Recommended.

= 2.0.1 =
Faster Visitor Stats: page views are counted by a lightweight endpoint, so the admin stays responsive under traffic.

= 2.0.0 =
Renamed to Sidcraft Search Boost Suite. Also fixes the WordPress.org review items: indexing and sitemap settings are now respected, and sitemap links work on every permalink setup.

= 1.8.3 =
Code tidy-up only.

= 1.8.2 =
Fixes the timeout when pressing the one-click fix buttons on large sites.

= 1.8.1 =
Clears queued background scans after an update.

= 1.8.0 =
Fixes slow servers on sites with thousands of posts: the audit now checks your newest posts (500 by default) and is much lighter.

= 1.7.2 =
Makes the database schedule easier to find.

= 1.7.1 =
Code tidy-up only.

= 1.7.0 =
Adds timed database maintenance and timed cache clearing (every 1 to 180 days at 12:01 AM).

= 1.6.2 =
Code tidy-up only.

= 1.6.1 =
Makes the Speed & Database sections easier to see.

= 1.6.0 =
Adds page caching, minify, database clean-up and performance debugging. Everything new is off until you enable it.

= 1.5.4 =
Minor Plugin Check tidy-up.

= 1.5.3 =
Security hardening of output (Plugin Check).

= 1.5.2 =
Avoids a false “web shell” warning from security scanners.

= 1.5.1 =
Adds a 410 Gone option for whole folders of addresses that never existed on your site.

= 1.5.0 =
Adds manual SEO fields for every page and post.

= 1.4.9 =
Protects the Bot Shield never-block list from being blocked by mistake.

= 1.4.8 =
Fixes the Redirect (301) button on the Broken URLs tab. Update if you use 1.4.6 or 1.4.7.

= 1.4.7 =
Adds Unblock and Check buttons for addresses on the Broken URLs tab.

= 1.4.6 =
The Broken URLs tab now shows the visitor's IP address and can block it in Sidcraft Bot Shield.

= 1.4.5 =
Adds a Dismiss all button to the Broken URLs tab.

= 1.4.4 =
Random-ID addresses no longer fill the Broken URLs list.

= 1.4.3 =
Bot probes no longer fill the Broken URLs list.

= 1.4.2 =
Audit no longer times out on large sites.

= 1.4.1 =
Maintenance release.

= 1.4.0 =
Adds one-click suggestions for pages that need work.

= 1.3.0 =
Adds a Broken URLs tab.

= 1.2.0 =
Adds a Broken Links tab.

= 1.1.2 =
Colour-coded overview cards.

= 1.1.1 =
Related list is folded by default and hidden on the home page.

= 1.1.0 =
Adds one-click fixes for pages that need work.

= 1.0.0 =
First release.
