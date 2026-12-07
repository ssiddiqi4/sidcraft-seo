/* Sidcraft Search Boost Suite: block editor sidebar. Plain JavaScript, no build step. */
( function ( wp ) {
	'use strict';
	if ( ! wp || ! wp.plugins || ! wp.element || ! window.sidcraftSbs ) { return; }
	var C = window.sidcraftSbs, el = wp.element.createElement, __ = wp.i18n.__, sprintf = wp.i18n.sprintf;
	var useState = wp.element.useState, useEffect = wp.element.useEffect, useMemo = wp.element.useMemo, useRef = wp.element.useRef;
	var useSelect = wp.data.useSelect, comp = wp.components;
	var PluginSidebar = ( wp.editor && wp.editor.PluginSidebar ) || ( wp.editPost && wp.editPost.PluginSidebar );
	var MoreItem = ( wp.editor && wp.editor.PluginSidebarMoreMenuItem ) || ( wp.editPost && wp.editPost.PluginSidebarMoreMenuItem );
	if ( ! PluginSidebar ) { return; }
	var P = '_sidcraft_rankboost_';

	/* ---------- text helpers ---------- */
	function norm( s ) { return String( s || '' ).toLowerCase().replace( /[’‘]/g, "'" ).replace( /[“”]/g, '"' ).replace( /\s+/g, ' ' ).trim(); }
	function wordsOf( t ) { var m = String( t || '' ).match( /[\p{L}\p{N}'’-]+/gu ); return m || []; }
	function sentencesOf( t ) { return String( t || '' ).replace( /\s+/g, ' ' ).split( /(?<=[.!?])\s+(?=[\p{Lu}\p{N}"'(])/u ).map( function ( s ) { return s.trim(); } ).filter( function ( s ) { return wordsOf( s ).length > 0; } ); }
	function syllables( w ) { w = w.toLowerCase().replace( /[^a-z]/g, '' ); if ( w.length <= 3 ) { return w.length ? 1 : 0; } w = w.replace( /(?:[^laeiouy]es|ed|[^laeiouy]e)$/, '' ).replace( /^y/, '' ); var m = w.match( /[aeiouy]{1,2}/g ); return m ? m.length : 1; }
	var TRANSITIONS = [ 'however', 'therefore', 'because', 'but', 'so', 'also', 'moreover', 'furthermore', 'for example', 'for instance', 'in addition', 'as a result', 'meanwhile', 'finally', 'first', 'second', 'third', 'next', 'then', 'although', 'while', 'since', 'instead', 'otherwise', 'in conclusion', 'on the other hand', 'in fact', 'for this reason', 'thus', 'hence', 'similarly', 'consequently', 'afterwards', 'before', 'after', 'still', 'yet', 'besides', 'overall', 'in contrast' ];
	function hasTransition( s ) { var n = ' ' + norm( s ).replace( /[^\p{L}\s']/gu, ' ' ) + ' '; for ( var i = 0; i < TRANSITIONS.length; i++ ) { if ( n.indexOf( ' ' + TRANSITIONS[ i ] + ' ' ) !== -1 ) { return true; } } return false; }
	function isPassive( s ) { return /\b(am|is|are|was|were|be|been|being)\s+(\w+\s+)?(\w+ed|\w+en|built|made|done|given|taken|seen|known|shown|found|held|kept|left|lost|paid|put|read|run|said|sent|set|sold|told|thought|won|written)\b/i.test( s ); }
	function parse( html ) {
		var d = new DOMParser().parseFromString( '<div id="r">' + String( html || '' ).replace( /<!--[\s\S]*?-->/g, '' ) + '</div>', 'text/html' ), root = d.getElementById( 'r' );
		var paras = [], heads = [], imgs = [], links = [], text = '';
		root.querySelectorAll( 'p, li, blockquote' ).forEach( function ( n ) { var t = n.textContent.trim(); if ( t ) { paras.push( t ); } } );
		root.querySelectorAll( 'h1,h2,h3,h4,h5,h6' ).forEach( function ( n ) { heads.push( { l: +n.tagName[ 1 ], t: n.textContent.trim() } ); } );
		root.querySelectorAll( 'img' ).forEach( function ( n ) { imgs.push( { alt: n.getAttribute( 'alt' ) || '' } ); } );
		root.querySelectorAll( 'a[href]' ).forEach( function ( n ) { links.push( n.getAttribute( 'href' ) ); } );
		text = Array.prototype.map.call( root.querySelectorAll( 'p, li, h1,h2,h3,h4,h5,h6, blockquote' ), function ( n ) { return n.textContent.trim(); } ).join( '\n' );
		var pText = Array.prototype.map.call( root.querySelectorAll( 'p' ), function ( n ) { return n.textContent.trim(); } ).filter( Boolean );
		return { text: text, paras: pText.length ? pText : paras, heads: heads, imgs: imgs, links: links, root: root };
	}
	var cv = document.createElement( 'canvas' ).getContext( '2d' );
	function px( s, font ) { cv.font = font; return cv.measureText( s ).width; }
	function clip( s, max, font ) { if ( px( s, font ) <= max ) { return s; } var lo = 0, hi = s.length; while ( lo < hi ) { var mid = Math.ceil( ( lo + hi ) / 2 ); if ( px( s.slice( 0, mid ) + '…', font ) <= max ) { lo = mid; } else { hi = mid - 1; } } return s.slice( 0, lo ).trim() + '…'; }

	/* ---------- other phrases: the same seven checks as class-phrases.php ---------- */
	function otherPhrases( list, main ) {
		var out = [], m = norm( main ).trim();
		String( list || '' ).split( /[,\n]+/ ).forEach( function ( p ) { p = norm( p ).replace( /\s+/g, ' ' ).trim(); if ( p && p !== m && out.indexOf( p ) < 0 ) { out.push( p ); } } );
		return out.slice( 0, 4 );
	}
	function scorePhrase( kw, d ) {
		var c = parse( d.content ), slug = norm( d.slug ).replace( /-/g, ' ' ), missing = [];
		var places = [
			[ __( 'SEO title', 'sidcraft-search-boost-suite' ), norm( d.seoTitle || d.autoTitle || d.postTitle ).indexOf( kw ) > -1 ],
			[ __( 'meta description', 'sidcraft-search-boost-suite' ), norm( d.seoDesc || d.autoDesc ).indexOf( kw ) > -1 ],
			[ __( 'web address', 'sidcraft-search-boost-suite' ), kw.split( ' ' ).every( function ( w ) { return slug.indexOf( w ) > -1; } ) ],
			[ __( 'first paragraph', 'sidcraft-search-boost-suite' ), norm( c.paras[ 0 ] || '' ).indexOf( kw ) > -1 ],
			[ __( 'a subheading', 'sidcraft-search-boost-suite' ), c.heads.some( function ( h ) { return h.l > 1 && norm( h.t ).indexOf( kw ) > -1; } ) ],
			[ __( 'the text', 'sidcraft-search-boost-suite' ), norm( c.text ).indexOf( kw ) > -1 ],
			[ __( 'an image description', 'sidcraft-search-boost-suite' ), c.imgs.some( function ( i ) { return norm( i.alt ).indexOf( kw ) > -1; } ) ]
		];
		places.forEach( function ( x ) { if ( ! x[ 1 ] ) { missing.push( x[ 0 ] ); } } );
		return { phrase: kw, score: Math.round( ( places.length - missing.length ) / places.length * 100 ), missing: missing };
	}

	/* ---------- analysis ---------- */
	function analyze( d ) {
		var kw = norm( d.focus ), seo = [], read = [], c = parse( d.content ), words = wordsOf( c.text ), wc = words.length;
		function add( list, id, st, msg ) { list.push( { id: id, st: st, msg: msg } ); }
		var title = d.seoTitle || d.autoTitle || d.postTitle, desc = d.seoDesc || d.autoDesc;
		var tl = title.length, dl = desc.length, tpx = px( title, '20px Arial' ), dpx = px( desc, '14px Arial' );
		if ( kw ) {
			var intro = norm( c.paras[ 0 ] || '' ), slug = norm( d.slug ).replace( /-/g, ' ' ), tn = norm( title ), dn = norm( desc );
			add( seo, 'kw_title', tn.indexOf( kw ) === 0 ? 'good' : ( tn.indexOf( kw ) > -1 ? 'ok' : 'bad' ), tn.indexOf( kw ) === 0 ? __( 'The main phrase is at the start of the SEO title.', 'sidcraft-search-boost-suite' ) : ( tn.indexOf( kw ) > -1 ? __( 'The main phrase is in the SEO title; moving it to the start works better.', 'sidcraft-search-boost-suite' ) : __( 'The main phrase is not in the SEO title.', 'sidcraft-search-boost-suite' ) ) );
			add( seo, 'kw_desc', dn.indexOf( kw ) > -1 ? 'good' : 'bad', dn.indexOf( kw ) > -1 ? __( 'The main phrase is in the meta description.', 'sidcraft-search-boost-suite' ) : __( 'The main phrase is not in the meta description.', 'sidcraft-search-boost-suite' ) );
			add( seo, 'kw_slug', slug.indexOf( kw.split( ' ' )[ 0 ] ) > -1 && kw.split( ' ' ).every( function ( w ) { return slug.indexOf( w ) > -1; } ) ? 'good' : 'ok', __( 'The words of the main phrase in the web address.', 'sidcraft-search-boost-suite' ) );
			add( seo, 'kw_intro', intro.indexOf( kw ) > -1 ? 'good' : 'bad', intro.indexOf( kw ) > -1 ? __( 'The main phrase is in the first paragraph.', 'sidcraft-search-boost-suite' ) : __( 'The main phrase is not in the first paragraph.', 'sidcraft-search-boost-suite' ) );
			var hh = c.heads.filter( function ( h ) { return h.l > 1 && norm( h.t ).indexOf( kw ) > -1; } ).length;
			add( seo, 'kw_head', hh ? 'good' : ( c.heads.length ? 'ok' : 'bad' ), hh ? __( 'The main phrase is in a subheading.', 'sidcraft-search-boost-suite' ) : __( 'The main phrase is not in any subheading.', 'sidcraft-search-boost-suite' ) );
			var cnt = 0, nt = norm( c.text ), at = 0; while ( ( at = nt.indexOf( kw, at ) ) > -1 ) { cnt++; at += kw.length; }
			var dens = wc ? cnt * kw.split( ' ' ).length / wc * 100 : 0;
			add( seo, 'kw_dens', ( dens >= 0.5 && dens <= 2.5 ) ? 'good' : ( cnt > 0 ? 'ok' : 'bad' ), sprintf( /* translators: 1: percent 2: times */ __( 'Main phrase density %1$s%% (%2$d times). Aim for 0.5–2.5%%.', 'sidcraft-search-boost-suite' ), dens.toFixed( 1 ), cnt ) );
			var ak = c.imgs.some( function ( i ) { return norm( i.alt ).indexOf( kw ) > -1; } );
			add( seo, 'kw_alt', ak ? 'good' : ( c.imgs.length ? 'ok' : 'bad' ), ak ? __( 'An image description contains the main phrase.', 'sidcraft-search-boost-suite' ) : __( 'No image description contains the main phrase.', 'sidcraft-search-boost-suite' ) );
		} else { add( seo, 'kw', 'bad', __( 'No main phrase set. Type the words people would search for.', 'sidcraft-search-boost-suite' ) ); }
		add( seo, 'title_len', ( tpx >= 300 && tpx <= 580 ) ? 'good' : ( tl > 0 ? 'ok' : 'bad' ), sprintf( /* translators: 1: characters */ __( 'SEO title: %1$d characters. Best between 30 and 60.', 'sidcraft-search-boost-suite' ), tl ) );
		add( seo, 'desc_len', ( dl >= 110 && dpx <= 960 ) ? 'good' : ( dl > 0 ? 'ok' : 'bad' ), sprintf( __( 'Meta description: %1$d characters. Best between 110 and 158.', 'sidcraft-search-boost-suite' ), dl ) );
		add( seo, 'len', wc >= 300 ? 'good' : ( wc >= 150 ? 'ok' : 'bad' ), sprintf( __( '%1$d words. 300 or more ranks more easily.', 'sidcraft-search-boost-suite' ), wc ) );
		var home = location.hostname, internal = c.links.filter( function ( h ) { return h && ( h.charAt( 0 ) === '/' || h.indexOf( home ) > -1 ) && h.charAt( 0 ) !== '#'; } ).length, ext = c.links.filter( function ( h ) { return /^https?:\/\//i.test( h ) && h.indexOf( home ) < 0; } ).length;
		add( seo, 'int', internal ? 'good' : 'bad', internal ? sprintf( __( '%1$d links to other pages on this site.', 'sidcraft-search-boost-suite' ), internal ) : __( 'No links to other pages on this site.', 'sidcraft-search-boost-suite' ) );
		add( seo, 'ext', ext ? 'good' : 'ok', ext ? __( 'Links to other websites found.', 'sidcraft-search-boost-suite' ) : __( 'No links to other websites. One good source can help.', 'sidcraft-search-boost-suite' ) );
		add( seo, 'img', c.imgs.length ? 'good' : 'ok', c.imgs.length ? __( 'The page has images.', 'sidcraft-search-boost-suite' ) : __( 'No images on the page.', 'sidcraft-search-boost-suite' ) );
		var h1s = c.heads.filter( function ( h ) { return h.l === 1; } ).length; add( seo, 'h1', h1s > 1 ? 'bad' : 'good', h1s > 1 ? __( 'More than one H1 heading in the text.', 'sidcraft-search-boost-suite' ) : __( 'Heading structure is fine.', 'sidcraft-search-boost-suite' ) );
		/* readability */
		var sents = sentencesOf( c.text ), en = C.isEnglish;
		if ( wc < 50 ) { add( read, 'few', 'ok', __( 'Write at least 50 words to get a readability check.', 'sidcraft-search-boost-suite' ) ); }
		else {
			var longS = sents.filter( function ( s ) { return wordsOf( s ).length > 20; } ).length, pl = sents.length ? longS / sents.length * 100 : 0;
			add( read, 'sent', pl <= 25 ? 'good' : ( pl <= 35 ? 'ok' : 'bad' ), sprintf( __( '%1$d%% of the sentences are longer than 20 words. Keep it under 25%%.', 'sidcraft-search-boost-suite' ), Math.round( pl ) ) );
			var lp = c.paras.filter( function ( p ) { return wordsOf( p ).length > 150; } ).length; add( read, 'para', lp ? 'bad' : 'good', lp ? sprintf( __( '%1$d paragraphs are longer than 150 words.', 'sidcraft-search-boost-suite' ), lp ) : __( 'Paragraph length is fine.', 'sidcraft-search-boost-suite' ) );
			var stretch = 0, cur = 0; Array.prototype.forEach.call( c.root.querySelectorAll( 'h2,h3,h4,p,li' ), function ( n ) { if ( /^H/.test( n.tagName ) ) { cur = 0; } else { cur += wordsOf( n.textContent ).length; stretch = Math.max( stretch, cur ); } } );
			add( read, 'subh', ( wc <= 300 || stretch <= 300 ) ? 'good' : ( c.heads.length ? 'ok' : 'bad' ), ( wc <= 300 || stretch <= 300 ) ? __( 'Subheadings break up the text well.', 'sidcraft-search-boost-suite' ) : __( 'Some stretches of more than 300 words have no subheading.', 'sidcraft-search-boost-suite' ) );
			var same = 0, run = 1; for ( var i = 1; i < sents.length; i++ ) { if ( wordsOf( sents[ i ] )[ 0 ] && wordsOf( sents[ i ] )[ 0 ].toLowerCase() === ( wordsOf( sents[ i - 1 ] )[ 0 ] || '' ).toLowerCase() ) { run++; if ( run >= 3 ) { same++; } } else { run = 1; } }
			add( read, 'start', same ? 'ok' : 'good', same ? __( 'Three or more sentences in a row start with the same word.', 'sidcraft-search-boost-suite' ) : __( 'Sentence beginnings are varied.', 'sidcraft-search-boost-suite' ) );
			if ( en ) {
				var pas = sents.filter( isPassive ).length, pp = sents.length ? pas / sents.length * 100 : 0; add( read, 'pass', pp <= 10 ? 'good' : ( pp <= 15 ? 'ok' : 'bad' ), sprintf( __( '%1$d%% passive sentences. Aim for under 10%%.', 'sidcraft-search-boost-suite' ), Math.round( pp ) ) );
				var tr = sents.filter( hasTransition ).length, tp = sents.length ? tr / sents.length * 100 : 0; add( read, 'trans', tp >= 30 ? 'good' : ( tp >= 20 ? 'ok' : 'bad' ), sprintf( __( '%1$d%% of the sentences use a transition word (however, because, for example…). Aim for 30%% or more.', 'sidcraft-search-boost-suite' ), Math.round( tp ) ) );
				var sy = words.reduce( function ( a, w ) { return a + syllables( w ); }, 0 ), fl = 206.835 - 1.015 * ( words.length / Math.max( 1, sents.length ) ) - 84.6 * ( sy / Math.max( 1, words.length ) );
				add( read, 'flesch', fl >= 60 ? 'good' : ( fl >= 50 ? 'ok' : 'bad' ), sprintf( __( 'Flesch reading ease: %1$d. 60 or more is easy to read.', 'sidcraft-search-boost-suite' ), Math.round( fl ) ) );
			} else { add( read, 'lang', 'ok', __( 'Passive voice, transition words and Flesch score are checked for English only.', 'sidcraft-search-boost-suite' ) ); }
		}
		function score( l ) { if ( ! l.length ) { return 0; } return Math.round( l.reduce( function ( a, x ) { return a + ( x.st === 'good' ? 1 : x.st === 'ok' ? 0.5 : 0 ); }, 0 ) / l.length * 100 ); }
		return { seo: seo, read: read, seoScore: score( seo ), readScore: score( read ), words: wc, titlePx: tpx, descPx: dpx };
	}
	function tone( s ) { return s >= 80 ? '#1a7f37' : ( s >= 55 ? '#d97706' : '#cf222e' ); }
	function dot( st ) { return el( 'span', { style: { display: 'inline-block', width: 10, height: 10, borderRadius: '50%', marginRight: 8, flex: '0 0 10px', background: st === 'good' ? '#1a7f37' : ( st === 'ok' ? '#d97706' : '#cf222e' ) } } ); }
	function Ring( p ) { var s = p.score, r = 18, ci = 2 * Math.PI * r; return el( 'svg', { width: 48, height: 48, viewBox: '0 0 48 48', style: { flex: '0 0 48px' } }, el( 'circle', { cx: 24, cy: 24, r: r, fill: 'none', stroke: '#e0e0e0', strokeWidth: 5 } ), el( 'circle', { cx: 24, cy: 24, r: r, fill: 'none', stroke: tone( s ), strokeWidth: 5, strokeDasharray: ci, strokeDashoffset: ci * ( 1 - s / 100 ), transform: 'rotate(-90 24 24)', strokeLinecap: 'round' } ), el( 'text', { x: 24, y: 28, textAnchor: 'middle', fontSize: 13, fontWeight: 600, fill: '#1e1e1e' }, String( s ) ) ); }
	function Checks( p ) { return el( 'ul', { style: { margin: 0, padding: 0, listStyle: 'none' } }, p.items.map( function ( i ) { return el( 'li', { key: i.id, style: { display: 'flex', alignItems: 'flex-start', margin: '0 0 8px', fontSize: 12, lineHeight: 1.45 } }, dot( i.st ), el( 'span', null, i.msg ) ); } ) ); }

	/* ---------- previews ---------- */
	function Serp( p ) {
		var mobile = p.mobile, tf = '20px Arial', df = '14px Arial', tw = mobile ? 640 : 580, dw = mobile ? 1000 : 960;
		var url = C.home.replace( /^https?:\/\//, '' ).replace( /\/$/, '' ) + ' › ' + ( p.slug || '' ).replace( /-/g, ' ' );
		return el( 'div', { style: { border: '1px solid #dcdcde', borderRadius: 8, padding: '12px 14px', background: '#fff', fontFamily: 'Arial, sans-serif', maxWidth: 360 } },
			el( 'div', { style: { display: 'flex', alignItems: 'center', marginBottom: 4 } }, C.favicon ? el( 'img', { src: C.favicon, width: 18, height: 18, style: { borderRadius: '50%', marginRight: 8 }, alt: '' } ) : null, el( 'div', null, el( 'div', { style: { fontSize: 12, color: '#202124' } }, C.siteName ), el( 'div', { style: { fontSize: 11, color: '#4d5156', whiteSpace: 'nowrap', overflow: 'hidden', textOverflow: 'ellipsis', maxWidth: 280 } }, url ) ) ),
			el( 'div', { style: { fontSize: 18, lineHeight: 1.3, color: '#1a0dab', margin: '2px 0 3px', wordBreak: 'break-word' } }, clip( p.title, tw * ( mobile ? 1.9 : 1 ), tf ) ),
			el( 'div', { style: { fontSize: 13, lineHeight: 1.5, color: '#4d5156', wordBreak: 'break-word' } }, clip( p.desc, dw * ( mobile ? 1.6 : 1 ), df ) ) );
	}
	function Social( p ) {
		return el( 'div', { style: { border: '1px solid #dcdcde', borderRadius: 6, overflow: 'hidden', background: '#f0f2f5', maxWidth: 360 } },
			p.image ? el( 'img', { src: p.image, alt: '', style: { width: '100%', display: 'block', maxHeight: 190, objectFit: 'cover' } } ) : el( 'div', { style: { padding: 24, textAlign: 'center', color: '#757575', fontSize: 12 } }, __( 'No image yet', 'sidcraft-search-boost-suite' ) ),
			el( 'div', { style: { padding: '8px 12px' } }, el( 'div', { style: { fontSize: 11, color: '#65676b', textTransform: 'uppercase' } }, C.home.replace( /^https?:\/\//, '' ).replace( /\/$/, '' ) ), el( 'div', { style: { fontWeight: 600, fontSize: 14, color: '#050505' } }, p.title ), el( 'div', { style: { fontSize: 12, color: '#65676b' } }, clip( p.desc, 330, '12px Arial' ) ) ) );
	}

	/* ---------- schema fields ---------- */
	function SchemaPanel( p ) {
		var cfg = {}; try { cfg = JSON.parse( p.meta[ P + 'schema' ] || '{}' ) || {}; } catch ( e ) { cfg = {}; }
		var type = cfg.type || 'auto', f = cfg.f || {}, def = C.schemaTypes[ type ] || { fields: {} };
		function save( t, fields ) { p.set( P + 'schema', t === 'auto' ? '' : JSON.stringify( { type: t, f: fields } ) ); }
		var opts = Object.keys( C.schemaTypes ).map( function ( k ) { return { label: C.schemaTypes[ k ].label, value: k }; } );
		var kids = [ el( comp.SelectControl, { key: 't', label: __( 'Schema type', 'sidcraft-search-boost-suite' ), value: type, options: opts, onChange: function ( v ) { save( v, {} ); } } ) ];
		Object.keys( def.fields || {} ).forEach( function ( k ) {
			var d = def.fields[ k ], common = { key: k, label: d[ 0 ], value: f[ k ] || '', onChange: function ( v ) { var n = Object.assign( {}, f ); n[ k ] = v; save( type, n ); } };
			if ( d[ 1 ] === 'select' ) { common.options = Object.keys( d[ 2 ] ).map( function ( o ) { return { label: d[ 2 ][ o ], value: o }; } ); kids.push( el( comp.SelectControl, common ) ); }
			else if ( d[ 1 ] === 'textarea' ) { common.rows = 4; kids.push( el( comp.TextareaControl, common ) ); }
			else { kids.push( el( comp.TextControl, common ) ); }
		} );
		kids.push( el( comp.TextareaControl, { key: 'ld', label: __( 'Custom JSON-LD (advanced)', 'sidcraft-search-boost-suite' ), help: __( 'A valid JSON object. Invalid JSON is ignored.', 'sidcraft-search-boost-suite' ), value: p.meta[ P + 'jsonld' ] || '', rows: 4, onChange: function ( v ) { p.set( P + 'jsonld', v ); } } ) );
		return el( comp.PanelBody, { title: __( 'Structured data (schema)', 'sidcraft-search-boost-suite' ), initialOpen: false }, kids );
	}

	/* ---------- insights (Search Console) ---------- */
	function Insights( p ) {
		var st = useState( null ), data = st[ 0 ], setData = st[ 1 ];
		useEffect( function () { if ( ! p.id ) { return; } wp.apiFetch( { path: '/sidcraft-rankboost/v1/post/' + p.id + '/insights' } ).then( setData ).catch( function () { setData( { connected: false } ); } ); }, [ p.id ] );
		if ( ! data ) { return el( comp.Spinner ); }
		if ( ! data.connected ) { return el( 'p', { style: { fontSize: 12 } }, data.message || __( 'Connect Google Search Console under Search Boost Suite > Insights to see what this page ranks for.', 'sidcraft-search-boost-suite' ) ); }
		var q = data.queries || [];
		return el( 'div', null,
			el( 'p', { style: { fontSize: 12, margin: '0 0 8px' } }, sprintf( __( 'Last 28 days: %1$d clicks, %2$d impressions, average position %3$s.', 'sidcraft-search-boost-suite' ), data.clicks || 0, data.impressions || 0, ( data.position || 0 ).toFixed ? ( data.position || 0 ).toFixed( 1 ) : data.position ) ),
			data.suggested_focus ? el( 'p', { style: { fontSize: 12 } }, __( 'Suggested main phrase:', 'sidcraft-search-boost-suite' ) + ' ', el( comp.Button, { variant: 'link', onClick: function () { p.set( P + 'focus', data.suggested_focus ); } }, data.suggested_focus ) ) : null,
			q.length ? el( 'table', { style: { width: '100%', fontSize: 11, borderCollapse: 'collapse' } }, el( 'thead', null, el( 'tr', null, [ __( 'Search', 'sidcraft-search-boost-suite' ), __( 'Clicks', 'sidcraft-search-boost-suite' ), __( 'Impr.', 'sidcraft-search-boost-suite' ), __( 'Pos.', 'sidcraft-search-boost-suite' ) ].map( function ( h ) { return el( 'th', { key: h, style: { textAlign: 'left', padding: '2px 4px' } }, h ); } ) ) ), el( 'tbody', null, q.slice( 0, 12 ).map( function ( r ) { return el( 'tr', { key: r.query }, el( 'td', { style: { padding: '2px 4px' } }, r.query ), el( 'td', { style: { padding: '2px 4px' } }, r.clicks ), el( 'td', { style: { padding: '2px 4px' } }, r.impressions ), el( 'td', { style: { padding: '2px 4px' } }, Number( r.position ).toFixed( 1 ) ) ); } ) ) ) : el( 'p', { style: { fontSize: 12 } }, __( 'No search data for this page yet.', 'sidcraft-search-boost-suite' ) ),
			data.vitals ? el( 'p', { style: { fontSize: 12, marginTop: 8 } }, el( 'strong', null, __( 'Core Web Vitals (real users): ', 'sidcraft-search-boost-suite' ) ), data.vitals ) : null );
	}

	/* ---------- the sidebar ---------- */

	/* ---------- AI helpers (titles, descriptions, link ideas) ---------- */
	function AiPanel( p ) {
		var st = useState( { what: '', list: null, err: '', busy: false } ), s = st[ 0 ], setS = st[ 1 ];
		var ls = useState( null ), links = ls[ 0 ], setLinks = ls[ 1 ];
		function run( what ) {
			setS( { what: what, list: null, err: '', busy: true } );
			wp.apiFetch( { path: '/sidcraft-rankboost/v1/post/' + p.id + '/ai-fix', method: 'POST', data: { what: what } } ).then( function ( r ) { setS( { what: what, list: r.options || [], err: '', busy: false } ); } ).catch( function ( e ) { setS( { what: what, list: null, err: ( e && e.message ) || __( 'Something went wrong.', 'sidcraft-search-boost-suite' ), busy: false } ); } );
		}
		function pick( text ) {
			if ( s.what === 'title' ) { p.set( P + 'title', text ); } else if ( s.what === 'desc' ) { p.set( P + 'desc', text ); } else if ( s.what === 'focus' ) { p.set( P + 'focus', text ); } else if ( navigator.clipboard ) { navigator.clipboard.writeText( text ); }
		}
		if ( ! C.aiReady ) { return el( 'p', { style: { fontSize: 12 } }, __( 'Add an AI key to use these helpers: ', 'sidcraft-search-boost-suite' ), el( 'a', { href: C.aiSetup }, __( 'AI Setup', 'sidcraft-search-boost-suite' ) ) ); }
		var btns = [ [ 'title', __( 'SEO titles', 'sidcraft-search-boost-suite' ) ], [ 'desc', __( 'Descriptions', 'sidcraft-search-boost-suite' ) ], [ 'focus', __( 'Main phrase', 'sidcraft-search-boost-suite' ) ], [ 'intro', __( 'Intro', 'sidcraft-search-boost-suite' ) ], [ 'faq', __( 'FAQ', 'sidcraft-search-boost-suite' ) ] ];
		return el( 'div', null,
			el( 'p', { style: { fontSize: 12, margin: '0 0 8px' } }, __( 'Uses the saved version of the page. Click a result to use it (titles, descriptions and phrases fill the fields above; intro and FAQ are copied).', 'sidcraft-search-boost-suite' ) ),
			el( 'div', { style: { display: 'flex', flexWrap: 'wrap', gap: 4, marginBottom: 8 } }, btns.map( function ( b ) { return el( comp.Button, { key: b[ 0 ], size: 'small', variant: s.what === b[ 0 ] ? 'primary' : 'secondary', disabled: s.busy, onClick: function () { run( b[ 0 ] ); } }, b[ 1 ] ); } ) ),
			s.busy ? el( comp.Spinner ) : null, s.err ? el( 'p', { style: { color: '#b32d2e', fontSize: 12 } }, s.err ) : null,
			( s.list || [] ).map( function ( t, i ) { return el( 'button', { key: i, type: 'button', className: 'components-button is-tertiary', style: { display: 'block', textAlign: 'left', height: 'auto', whiteSpace: 'normal', padding: '6px 4px', fontSize: 12 }, onClick: function () { pick( t ); } }, t ); } ),
			el( 'hr' ),
			el( comp.Button, { size: 'small', variant: 'secondary', onClick: function () { wp.apiFetch( { path: '/sidcraft-rankboost/v1/post/' + p.id + '/links' } ).then( function ( r ) { setLinks( r.items || [] ); } ).catch( function () { setLinks( [] ); } ); } }, __( 'Find internal link ideas', 'sidcraft-search-boost-suite' ) ),
			links ? ( links.length ? el( 'ul', { style: { fontSize: 12, paddingLeft: 16 } }, links.map( function ( l ) { return el( 'li', { key: l.target }, '“' + l.anchor + '” → ' + l.title ); } ) ) : el( 'p', { style: { fontSize: 12 } }, __( 'Nothing found.', 'sidcraft-search-boost-suite' ) ) ) : null,
			links && links.length ? el( 'p', { style: { fontSize: 12 } }, el( 'a', { href: C.lgUrl + '&post=' + p.id }, __( 'Add them in Link Genius', 'sidcraft-search-boost-suite' ) ) ) : null );
	}

	function Sidebar() {
		var sel = useSelect( function ( s ) {
			var ed = s( 'core/editor' );
			return { id: ed.getCurrentPostId(), type: ed.getCurrentPostType(), title: ed.getEditedPostAttribute( 'title' ) || '', content: ed.getEditedPostContent(), slug: ed.getEditedPostAttribute( 'slug' ) || '', excerpt: ed.getEditedPostAttribute( 'excerpt' ) || '', media: ed.getEditedPostAttribute( 'featured_media' ), link: ed.getPermalink && ed.getPermalink() };
		}, [] );
		var ep = wp.coreData.useEntityProp( 'postType', sel.type, 'meta' ), meta = ep[ 0 ] || {}, setMeta = ep[ 1 ];
		function set( k, v ) { var o = {}; o[ k ] = v; setMeta( Object.assign( {}, meta, o ) ); }
		var media = useSelect( function ( s ) { return sel.media ? s( 'core' ).getMedia( sel.media ) : null; }, [ sel.media ] );
		var tabS = useState( 'seo' ), tab = tabS[ 0 ], setTab = tabS[ 1 ], mobS = useState( false ), mobile = mobS[ 0 ], setMobile = mobS[ 1 ];
		var auditS = useState( null ), audit = auditS[ 0 ], setAudit = auditS[ 1 ];
		var debS = useState( null ), deb = debS[ 0 ], setDeb = debS[ 1 ];
		useEffect( function () { var t = setTimeout( function () { setDeb( { content: sel.content, title: sel.title } ); }, 700 ); return function () { clearTimeout( t ); }; }, [ sel.content, sel.title ] );
		var saving = useSelect( function ( s ) { return s( 'core/editor' ).isSavingPost() || s( 'core/editor' ).isAutosavingPost(); }, [] ), wasSaving = useRef( false );
		useEffect( function () { if ( ! sel.id ) { return; } if ( wasSaving.current && ! saving || audit === null ) { wp.apiFetch( { path: '/sidcraft-rankboost/v1/post/' + sel.id + '/audit' } ).then( setAudit ).catch( function () { setAudit( { error: true } ); } ); } wasSaving.current = saving; }, [ saving, sel.id ] );
		var auto = ( audit && audit.auto ) || {};
		var data = { content: ( deb && deb.content ) || sel.content, postTitle: sel.title, seoTitle: meta[ P + 'title' ] || '', seoDesc: meta[ P + 'desc' ] || '', autoTitle: auto.title || ( sel.title + ' ' + C.sep + ' ' + C.siteName ), autoDesc: auto.desc || sel.excerpt || '', focus: meta[ P + 'focus' ] || auto.focus || '', slug: sel.slug };
		var res = useMemo( function () { return analyze( data ); }, [ data.content, data.seoTitle, data.seoDesc, data.autoTitle, data.autoDesc, data.focus, data.slug, data.postTitle ] );
		var title = data.seoTitle || data.autoTitle, desc = data.seoDesc || data.autoDesc, img = meta[ P + 'og_image' ] || ( media && media.source_url ) || ( audit && audit.auto && audit.auto.image ) || '';
		var overall = Math.round( ( res.seoScore * 2 + res.readScore ) / 3 );
		var tabs = [ [ 'seo', __( 'SEO', 'sidcraft-search-boost-suite' ) ], [ 'read', __( 'Readability', 'sidcraft-search-boost-suite' ) ], [ 'social', __( 'Social', 'sidcraft-search-boost-suite' ) ], [ 'fix', __( 'Fix', 'sidcraft-search-boost-suite' ) ], [ 'ai', __( 'AI', 'sidcraft-search-boost-suite' ) ], [ 'insights', __( 'Insights', 'sidcraft-search-boost-suite' ) ] ];
		var body;
		if ( tab === 'seo' ) {
			body = el( 'div', null,
				el( comp.TextControl, { label: __( 'Main phrase', 'sidcraft-search-boost-suite' ), value: meta[ P + 'focus' ] || '', placeholder: auto.focus || '', onChange: function ( v ) { set( P + 'focus', v ); } } ),
				el( comp.TextControl, { label: __( 'Other phrases', 'sidcraft-search-boost-suite' ), help: __( 'Up to four more, separated by commas.', 'sidcraft-search-boost-suite' ), value: meta[ P + 'extra' ] || '', onChange: function ( v ) { set( P + 'extra', v ); } } ),
				otherPhrases( meta[ P + 'extra' ], data.focus ).length ? el( 'ul', { style: { fontSize: 12, margin: '0 0 10px' } }, ( data.focus ? [ norm( data.focus ).trim() ] : [] ).concat( otherPhrases( meta[ P + 'extra' ], data.focus ) ).map( function ( p ) {
					var r = scorePhrase( p, data );
					return el( 'li', { key: p, style: { marginBottom: 4 } }, el( 'strong', null, r.score + ' ' ), r.phrase, r.missing.length ? el( 'div', { style: { color: '#646970' } }, __( 'Not found in:', 'sidcraft-search-boost-suite' ) + ' ' + r.missing.join( ', ' ) ) : null );
				} ) ) : null,
				el( 'div', { style: { display: 'flex', gap: 6, margin: '4px 0 8px' } }, [ false, true ].map( function ( m ) { return el( comp.Button, { key: String( m ), variant: mobile === m ? 'primary' : 'secondary', size: 'small', onClick: function () { setMobile( m ); } }, m ? __( 'Mobile', 'sidcraft-search-boost-suite' ) : __( 'Desktop', 'sidcraft-search-boost-suite' ) ); } ) ),
				el( Serp, { title: title, desc: desc, slug: sel.slug, mobile: mobile } ),
				el( 'div', { style: { height: 10 } } ),
				el( comp.TextControl, { label: __( 'SEO title', 'sidcraft-search-boost-suite' ), value: meta[ P + 'title' ] || '', placeholder: data.autoTitle, onChange: function ( v ) { set( P + 'title', v ); }, help: Math.round( res.titlePx ) + ' px (about 580 fits)' } ),
				el( comp.TextareaControl, { label: __( 'Meta description', 'sidcraft-search-boost-suite' ), value: meta[ P + 'desc' ] || '', placeholder: data.autoDesc, rows: 3, onChange: function ( v ) { set( P + 'desc', v ); } } ),
				el( 'div', { style: { height: 6 } } ), el( Checks, { items: res.seo } ),
				el( comp.PanelBody, { title: __( 'Advanced', 'sidcraft-search-boost-suite' ), initialOpen: false },
					el( comp.TextControl, { label: __( 'Canonical address', 'sidcraft-search-boost-suite' ), type: 'url', value: meta[ P + 'canonical' ] || '', placeholder: sel.link || '', onChange: function ( v ) { set( P + 'canonical', v ); } } ),
					el( comp.ToggleControl, { label: __( 'Keep out of search results (noindex)', 'sidcraft-search-boost-suite' ), checked: !! meta[ P + 'noindex' ], onChange: function ( v ) { set( P + 'noindex', v ? '1' : '' ); } } ),
					el( comp.TextareaControl, { label: __( 'Translations (hreflang)', 'sidcraft-search-boost-suite' ), help: __( 'One per line: fr-FR | https://example.com/fr/page. Not needed with Polylang or WPML.', 'sidcraft-search-boost-suite' ), rows: 3, value: meta[ '_sidcraft_rankboost_hreflang' ] || '', onChange: function ( v ) { set( '_sidcraft_rankboost_hreflang', v ); } } ),
					el( comp.ToggleControl, { label: __( 'Do not add a “You may also like” list to this page', 'sidcraft-search-boost-suite' ), checked: !! meta[ P + 'no_related' ], onChange: function ( v ) { set( P + 'no_related', v ? '1' : '' ); } } ),
					el( comp.ToggleControl, { label: __( 'Do not follow links on this page (nofollow)', 'sidcraft-search-boost-suite' ), checked: !! meta[ P + 'nofollow' ], onChange: function ( v ) { set( P + 'nofollow', v ? '1' : '' ); } } ),
					C.lockOn ? el( comp.ToggleControl, { label: __( 'Keep the modified date when I update this page', 'sidcraft-search-boost-suite' ), checked: !! meta[ P + 'lock_modified' ], onChange: function ( v ) { set( P + 'lock_modified', v ? '1' : '' ); } } ) : null ),
				el( SchemaPanel, { meta: meta, set: set } ) );
		} else if ( tab === 'read' ) { body = el( 'div', null, el( Checks, { items: res.read } ) ); }
		else if ( tab === 'social' ) {
			body = el( 'div', null, el( Social, { title: meta[ P + 'og_title' ] || title, desc: meta[ P + 'og_desc' ] || desc, image: img } ), el( 'div', { style: { height: 10 } } ),
				el( comp.TextControl, { label: __( 'Social title', 'sidcraft-search-boost-suite' ), value: meta[ P + 'og_title' ] || '', placeholder: title, onChange: function ( v ) { set( P + 'og_title', v ); } } ),
				el( comp.TextareaControl, { label: __( 'Social description', 'sidcraft-search-boost-suite' ), value: meta[ P + 'og_desc' ] || '', placeholder: desc, rows: 3, onChange: function ( v ) { set( P + 'og_desc', v ); } } ),
				el( comp.TextControl, { label: __( 'Social image address', 'sidcraft-search-boost-suite' ), type: 'url', value: meta[ P + 'og_image' ] || '', onChange: function ( v ) { set( P + 'og_image', v ); } } ) );
		} else if ( tab === 'fix' ) {
			var iss = ( audit && audit.issues ) || [], sug = ( audit && audit.suggestions ) || {};
			body = ! audit ? el( comp.Spinner ) : el( 'div', null, el( 'p', { style: { fontSize: 12, margin: '0 0 10px' } }, sprintf( __( 'Search Boost score (saved page): %1$d.', 'sidcraft-search-boost-suite' ), audit.score || 0 ) ),
				iss.length ? iss.map( function ( i ) { var list = sug[ i.id ] || []; return el( 'div', { key: i.id, style: { margin: '0 0 12px', paddingBottom: 8, borderBottom: '1px solid #eee' } }, el( 'div', { style: { fontSize: 12, fontWeight: 600 } }, i.msg ),
					list.slice( 0, 3 ).map( function ( s, n ) { return el( 'div', { key: n, style: { fontSize: 12, margin: '4px 0', display: 'flex', gap: 6, alignItems: 'flex-start' } }, el( 'span', { style: { flex: 1 } }, s.text ), ( s.apply === 'title' || s.apply === 'desc' ) ? el( comp.Button, { size: 'small', variant: 'secondary', onClick: function () { set( P + s.apply, s.value ); } }, __( 'Use', 'sidcraft-search-boost-suite' ) ) : null ); } ) ); } ) : el( 'p', { style: { fontSize: 12 } }, __( 'Nothing to fix.', 'sidcraft-search-boost-suite' ) ),
				audit.ai && audit.ai.length ? el( 'div', null, el( 'h4', { style: { margin: '10px 0 6px' } }, __( 'AI and answer-engine readiness', 'sidcraft-search-boost-suite' ) ), el( Checks, { items: audit.ai } ) ) : null );
		} else if ( tab === 'ai' ) { body = el( AiPanel, { id: sel.id, set: set } ); }
		else { body = el( Insights, { id: sel.id, set: set } ); }
		var header = el( 'div', { style: { display: 'flex', alignItems: 'center', gap: 12, marginBottom: 10 } }, el( Ring, { score: overall } ), el( 'div', { style: { fontSize: 12, lineHeight: 1.5 } }, el( 'div', null, __( 'SEO', 'sidcraft-search-boost-suite' ) + ': ', el( 'strong', { style: { color: tone( res.seoScore ) } }, res.seoScore ) ), el( 'div', null, __( 'Readability', 'sidcraft-search-boost-suite' ) + ': ', el( 'strong', { style: { color: tone( res.readScore ) } }, res.readScore ) ), el( 'div', null, res.words + ' ' + __( 'words', 'sidcraft-search-boost-suite' ) ) ) );
		var nav = el( 'div', { style: { display: 'flex', flexWrap: 'wrap', gap: 4, marginBottom: 12 } }, tabs.map( function ( t ) { return el( comp.Button, { key: t[ 0 ], size: 'small', variant: tab === t[ 0 ] ? 'primary' : 'tertiary', onClick: function () { setTab( t[ 0 ] ); } }, t[ 1 ] ); } ) );
		return el( 'div', { style: { padding: 16 } }, header, nav, body );
	}

	var icon = el( 'svg', { width: 20, height: 20, viewBox: '0 0 24 24' }, el( 'path', { d: 'M3 17l5-6 4 4 7-9 2 1.5-9 11.5-4-4-3.5 4.5z', fill: 'currentColor' } ) );
	function Plugin() {
		return el( wp.element.Fragment, null,
			MoreItem ? el( MoreItem, { target: 'sidcraft-sbs', icon: icon }, 'Search Boost Suite' ) : null,
			el( PluginSidebar, { name: 'sidcraft-sbs', title: 'Search Boost Suite', icon: icon }, el( Sidebar ) ) );
	}
	wp.plugins.registerPlugin( 'sidcraft-sbs', { render: Plugin, icon: icon } );
}( window.wp ) );
