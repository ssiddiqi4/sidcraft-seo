/* Sidcraft Search Boost Suite: AI screens (Content AI, Link Genius, AI Visibility, AI Setup). Plain JavaScript, no build step. */
( function () {
	'use strict';
	var C = window.sidcraftAi;
	if ( ! C ) { return; }
	var T = C.t, ACTION = { cai: 'sidcraft_rankboost_cai', lg: 'sidcraft_rankboost_lg', vis: 'sidcraft_rankboost_vis' };

	function $( s, r ) { return ( r || document ).querySelector( s ); }
	function $$( s, r ) { return Array.prototype.slice.call( ( r || document ).querySelectorAll( s ) ); }
	function h( tag, attrs, kids ) {
		var e = document.createElement( tag ), k;
		for ( k in ( attrs || {} ) ) {
			if ( null === attrs[ k ] || undefined === attrs[ k ] ) { continue; } if ( 'text' === k ) { e.textContent = attrs[ k ]; } else if ( 0 === k.indexOf( 'on' ) ) { e.addEventListener( k.slice( 2 ), attrs[ k ] ); } else { e.setAttribute( k, attrs[ k ] ); }
		}
		( kids || [] ).forEach( function ( c ) { if ( null !== c && undefined !== c ) { e.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c ); } } );
		return e;
	}
	function clear( e ) { while ( e && e.firstChild ) { e.removeChild( e.firstChild ); } return e; }
	function post( nk, data ) {
		var f = new FormData(), k;
		f.append( 'action', ACTION[ nk ] ); f.append( '_ajax_nonce', C.n[ nk ] );
		for ( k in data ) { f.append( k, data[ k ] ); }
		return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: f } ).then( function ( r ) { return r.text(); } ).then( function ( t ) {
			var j; try { j = JSON.parse( t ); } catch ( e ) { throw new Error( T.failed ); }
			if ( ! j || ! j.success ) { throw new Error( ( j && j.data && j.data.message ) || T.failed ); }
			return j.data;
		} );
	}
	function say( from, text, bad ) {
		var m = from && from.closest ? from.closest( 'p, div' ) : null; m = m && $( '.sbs-msg', m ) ? $( '.sbs-msg', m ) : $( '.sbs-msg' );
		if ( m ) { m.textContent = text || ''; m.className = 'sbs-msg' + ( bad ? ' sbs-bad' : '' ); }
	}
	function busy( b, on ) { if ( b ) { b.disabled = !! on; } }
	function ask( q, run ) { if ( window.sidcraftConfirm ) { window.sidcraftConfirm( q, run ); } else if ( window.confirm( q ) ) { run(); } }
	function copyBtn( getText ) {
		return h( 'button', { type: 'button', 'class': 'button', text: T.copy, onclick: function ( e ) {
			var b = e.target, t = getText();
			( navigator.clipboard ? navigator.clipboard.writeText( t ) : Promise.reject() ).then( function () { b.textContent = T.copied; } ).catch( function () { var a = h( 'textarea' ); a.value = t; document.body.appendChild( a ); a.select(); try { document.execCommand( 'copy' ); b.textContent = T.copied; } catch ( x ) { /* ignore */ } document.body.removeChild( a ); } );
		} } );
	}
	function seq( list, fn, onEach ) { return list.reduce( function ( p, x, i ) { return p.then( function () { return fn( x, i ); } ).then( function () { if ( onEach ) { onEach( i + 1, list.length ); } } ); }, Promise.resolve() ); }
	function qs( name ) { var m = new RegExp( '[?&]' + name + '=([^&]*)' ).exec( location.search ); return m ? decodeURIComponent( m[ 1 ].replace( /\+/g, ' ' ) ) : ''; }

	/* ---------- Writing tools ---------- */
	function initTools() {
		var sel = $( '#sbs-tool' ); if ( ! sel ) { return; }
		Object.keys( C.groups ).forEach( function ( g ) {
			var og = h( 'optgroup', { label: C.groups[ g ] } );
			C.tools.filter( function ( t ) { return t.group === g; } ).forEach( function ( t ) { og.appendChild( h( 'option', { value: t.id, 'data-in': t.in, text: t.label } ) ); } );
			sel.appendChild( og );
		} );
		function sync() { var i = sel.options[ sel.selectedIndex ].getAttribute( 'data-in' ); $( '.sbs-f-topic' ).style.display = 'text' === i ? 'none' : ''; $( '.sbs-f-text' ).style.display = 'topic' === i ? 'none' : ''; }
		sel.addEventListener( 'change', sync ); sync();
	}
	function runTool( b ) {
		var out = $( '#sbs-out' ); busy( b, true ); say( b, T.working );
		post( 'cai', { 'do': 'tool', tool: $( '#sbs-tool' ).value, topic: $( '#sbs-topic' ).value, text: $( '#sbs-text' ).value } ).then( function ( d ) {
			say( b, '' ); out.hidden = false; clear( out );
			var ta = h( 'textarea', { rows: 14, 'class': 'large-text' } ); ta.value = d.text; out.appendChild( ta ); out.appendChild( h( 'p', {}, [ copyBtn( function () { return ta.value; } ) ] ) );
		} ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}

	/* ---------- Research ---------- */
	function chips( list ) { var d = h( 'p', { 'class': 'sbs-chips' } ); list.forEach( function ( x ) { d.appendChild( h( 'span', { 'class': 'sbs-chip', text: x } ) ); } ); return d; }
	function runResearch( b ) {
		var box = $( '#sbs-res' ); busy( b, true ); say( b, T.working ); clear( box );
		post( 'cai', { 'do': 'research', keyword: $( '#sbs-kw' ).value } ).then( function ( d ) {
			say( b, '' );
			box.appendChild( h( 'p', { 'class': 'sbs-note', text: 'live' === d.mode ? T.live : T.est } ) );
			var r = d.rec, tb = h( 'table', { 'class': 'widefat striped', style: 'max-width:560px' } );
			[ [ T.words, r.words ], [ T.sections + ' (H2)', r.h2 ], [ T.images, r.imgs ], [ T.intLinks, r.li ], [ T.extLinks, r.le ] ].forEach( function ( x ) { tb.appendChild( h( 'tr', {}, [ h( 'th', { text: x[ 0 ] } ), h( 'td', { text: String( x[ 1 ] ) } ) ] ) ); } );
			box.appendChild( tb );
			if ( d.terms.length ) { box.appendChild( h( 'h3', { text: 'Terms to cover' } ) ); box.appendChild( chips( d.terms ) ); }
			if ( d.questions.length ) { box.appendChild( h( 'h3', { text: 'Questions people ask' } ) ); box.appendChild( h( 'ul', { 'class': 'ul-disc' }, d.questions.map( function ( q ) { return h( 'li', { text: q } ); } ) ) ); }
			if ( d.headings.length ) { box.appendChild( h( 'h3', { text: 'Headings the top pages use' } ) ); box.appendChild( h( 'ul', { 'class': 'ul-disc' }, d.headings.map( function ( q ) { return h( 'li', { text: q } ); } ) ) ); }
			if ( d.pages.length ) {
				box.appendChild( h( 'h3', { text: 'Pages that rank' } ) );
				var t = h( 'table', { 'class': 'widefat striped' }, [ h( 'tr', {}, [ 'Page', T.words, 'H2', T.images, T.intLinks + ' / ' + T.extLinks ].map( function ( x ) { return h( 'th', { text: x } ); } ) ) ] );
				d.pages.forEach( function ( p ) { var a = /^https?:\/\//.test( p.url ) ? h( 'a', { href: p.url, target: '_blank', rel: 'noopener', text: p.title || p.url } ) : document.createTextNode( p.title ); t.appendChild( h( 'tr', {}, [ h( 'td', {}, [ a ] ), h( 'td', { text: String( p.words ) } ), h( 'td', { text: String( p.h2.length ) } ), h( 'td', { text: String( p.imgs ) } ), h( 'td', { text: p.li + ' / ' + p.le } ) ] ) ); } );
				box.appendChild( t );
			}
			var u = new URL( location.href ); u.searchParams.set( 'sub', 'article' ); u.searchParams.set( 'kw', d.keyword );
			box.appendChild( h( 'p', {}, [ h( 'a', { 'class': 'button button-primary', href: u.toString(), text: 'Write an article for this phrase' } ) ] ) );
		} ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}

	/* ---------- Long-form article ---------- */
	var outline = null;
	function makeOutline( b ) {
		var kw = $( '#sbs-akw' ).value, box = $( '#sbs-outline' ); busy( b, true ); say( b, T.working );
		post( 'cai', { 'do': 'outline', keyword: kw, extra: $( '#sbs-anotes' ).value } ).then( function ( d ) {
			say( b, '' ); outline = d; box.hidden = false; clear( box );
			box.appendChild( h( 'p', {}, [ h( 'label', { text: 'Title ' }, [ h( 'input', { type: 'text', id: 'sbs-atitle', 'class': 'large-text', value: d.title } ) ] ) ] ) );
			box.appendChild( h( 'p', {}, [ h( 'label', { text: 'Meta description ' }, [ h( 'input', { type: 'text', id: 'sbs-adesc', 'class': 'large-text', value: d.description } ) ] ) ] ) );
			d.sections.forEach( function ( s, i ) {
				box.appendChild( h( 'div', { 'class': 'sbs-sec' }, [ h( 'input', { type: 'text', 'class': 'large-text sbs-h2', value: s.h2 } ), h( 'textarea', { rows: 3, 'class': 'large-text sbs-pts' } ), h( 'button', { type: 'button', 'class': 'button-link', text: 'Remove', onclick: function ( e ) { e.target.parentNode.remove(); } } ) ] ) );
				$$( '.sbs-pts', box )[ i ].value = s.points.join( '\n' );
			} );
			box.appendChild( h( 'p', {}, [ h( 'button', { type: 'button', 'class': 'button button-primary', text: '2. Write the article', onclick: writeArticle } ) ] ) );
		} ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}
	function writeArticle( ev ) {
		var b = ev.target, kw = $( '#sbs-akw' ).value, title = $( '#sbs-atitle' ).value, secs = $$( '.sbs-sec', $( '#sbs-outline' ) ).map( function ( s ) { return { h2: $( '.sbs-h2', s ).value, pts: $( '.sbs-pts', s ).value }; } ).filter( function ( s ) { return s.h2.trim(); } ), html = [], prog = $( '#sbs-aprog' ), dr = clear( $( '#sbs-draft' ) );
		busy( b, true ); prog.hidden = false; prog.max = secs.length; prog.value = 0;
		seq( secs, function ( s, i ) { return post( 'cai', { 'do': 'section', keyword: kw, title: title, h2: s.h2, points: s.pts, first: 0 === i ? 1 : '' } ).then( function ( d ) { html.push( d.html ); } ); }, function ( n ) { prog.value = n; } ).then( function () {
			var ta = h( 'textarea', { rows: 18, 'class': 'large-text code' } ); ta.value = html.join( '\n\n' );
			dr.appendChild( h( 'h3', { text: 'Draft (HTML you can still edit)' } ) ); dr.appendChild( ta );
			dr.appendChild( h( 'p', {}, [ h( 'button', { type: 'button', 'class': 'button button-primary', text: 'Save as draft', onclick: function ( e ) {
				busy( e.target, true );
				post( 'cai', { 'do': 'draft', title: title, html: ta.value, desc: $( '#sbs-adesc' ).value, keyword: kw } ).then( function ( d ) { dr.appendChild( h( 'p', {}, [ T.draftSaved + ' ', h( 'a', { href: d.url, text: title } ) ] ) ); } ).catch( function ( x ) { dr.appendChild( h( 'p', { 'class': 'sbs-bad', text: x.message } ) ); } ).then( function () { busy( e.target, false ); } );
			} } ) ] ) );
		} ).catch( function ( e ) { dr.appendChild( h( 'p', { 'class': 'sbs-bad', text: e.message } ) ); } ).then( function () { busy( b, false ); prog.hidden = true; } );
	}

	/* ---------- Bulk meta and alt ---------- */
	function loadList( kind, b ) {
		var tb = clear( $( '#sbs-' + kind ) ); busy( b, true ); say( b, T.working );
		post( 'cai', { 'do': 'list_' + kind, offset: 0 } ).then( function ( d ) {
			say( b, d.rows.length ? '' : T.none );
			if ( 'meta' === kind ) { tb.appendChild( h( 'tr', {}, [ '', 'Page', 'SEO title', 'Meta description' ].map( function ( x ) { return h( 'th', { text: x } ); } ) ) ); }
			d.rows.forEach( function ( r ) {
				var cells = [ h( 'td', {}, [ h( 'input', { type: 'checkbox', 'data-id': r.id, checked: 'checked' } ) ] ) ];
				if ( 'meta' === kind ) { cells.push( h( 'td', { text: r.title } ), h( 'td', {}, [ h( 'input', { type: 'text', 'class': 'large-text sbs-t', value: r.seo_title } ) ] ), h( 'td', {}, [ h( 'textarea', { rows: 2, 'class': 'large-text sbs-d' } ) ] ) ); }
				else { cells.push( h( 'td', {}, [ r.thumb ? h( 'img', { src: r.thumb, width: 60, height: 60, alt: '', style: 'object-fit:cover' } ) : '' ] ), h( 'td', { text: r.name } ), h( 'td', {}, [ h( 'input', { type: 'text', 'class': 'large-text sbs-a', maxlength: 125 } ) ] ) ); }
				tb.appendChild( h( 'tr', { 'data-id': r.id }, cells ) );
			} );
		} ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}
	function genList( kind, b ) {
		var rows = $$( '#sbs-' + kind + ' tr[data-id]' ).filter( function ( r ) { return $( 'input[type=checkbox]', r ).checked; } ); busy( b, true );
		seq( rows, function ( r ) {
			return post( 'cai', { 'do': 'make_' + kind, id: r.getAttribute( 'data-id' ) } ).then( function ( d ) { if ( 'meta' === kind ) { $( '.sbs-t', r ).value = d.title; $( '.sbs-d', r ).value = d.desc; } else { $( '.sbs-a', r ).value = d.alt; } } ).catch( function ( e ) { r.appendChild( h( 'td', { 'class': 'sbs-bad', text: e.message } ) ); } );
		}, function ( n, t ) { say( b, n + ' / ' + t ); } ).then( function () { busy( b, false ); say( b, '' ); } );
	}
	function applyList( kind, b ) {
		var rows = $$( '#sbs-' + kind + ' tr[data-id]' ).filter( function ( r ) { return $( 'input[type=checkbox]', r ).checked; } ).map( function ( r ) { return 'meta' === kind ? { id: +r.getAttribute( 'data-id' ), title: $( '.sbs-t', r ).value, desc: $( '.sbs-d', r ).value } : { id: +r.getAttribute( 'data-id' ), alt: $( '.sbs-a', r ).value }; } ).filter( function ( x ) { return x.desc || x.alt; } );
		busy( b, true );
		post( 'cai', { 'do': 'apply_' + kind, rows: JSON.stringify( rows ) } ).then( function ( d ) { say( b, T.applied.replace( '%d', d.n ) ); } ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}

	/* ---------- RankBot ---------- */
	var chat = [];
	function initBot() {
		var g = $( '#sbs-pg' ); if ( ! g ) { return; }
		var groups = []; C.prompts.forEach( function ( p ) { if ( groups.indexOf( p.group ) < 0 ) { groups.push( p.group ); } } );
		groups.forEach( function ( x ) { g.appendChild( h( 'option', { value: x, text: x } ) ); } );
		function fill() { var p = $( '#sbs-pp' ); clear( p ); p.appendChild( h( 'option', { value: '', text: '–' } ) ); C.prompts.forEach( function ( x, i ) { if ( x.group === g.value ) { p.appendChild( h( 'option', { value: i, text: x.title } ) ); } } ); }
		g.addEventListener( 'change', fill ); fill();
		$( '#sbs-pp' ).addEventListener( 'change', function ( e ) { if ( '' !== e.target.value ) { $( '#sbs-msg' ).value = C.prompts[ +e.target.value ].prompt; $( '#sbs-msg' ).focus(); } } );
	}
	function bubble( who, text ) { var box = $( '#sbs-chat' ); box.appendChild( h( 'div', { 'class': 'sbs-bub sbs-' + who }, [ h( 'strong', { text: ( 'user' === who ? T.you : T.bot ) + ': ' } ), h( 'span', { text: text } ) ] ) ); box.scrollTop = box.scrollHeight; }
	function sendChat( b ) {
		var ta = $( '#sbs-msg' ), t = ta.value.trim(); if ( ! t ) { return; }
		chat.push( { role: 'user', content: t } ); bubble( 'user', t ); ta.value = ''; busy( b, true ); say( b, T.working );
		post( 'cai', { 'do': 'chat', messages: JSON.stringify( chat ) } ).then( function ( d ) { chat.push( { role: 'assistant', content: d.text } ); bubble( 'bot', d.text ); say( b, '' ); } ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}

	/* ---------- Link Genius ---------- */
	function hl( snippet, anchor ) {
		var i = snippet.toLowerCase().indexOf( anchor.toLowerCase() ), s = h( 'span' );
		if ( i < 0 ) { s.textContent = snippet; return s; }
		s.appendChild( document.createTextNode( snippet.slice( 0, i ) ) ); s.appendChild( h( 'mark', { text: snippet.slice( i, i + anchor.length ) } ) ); s.appendChild( document.createTextNode( snippet.slice( i + anchor.length ) ) ); return s;
	}
	function linkRow( it, srcId, url ) {
		var tr = h( 'tr' ), msg = h( 'span', { 'class': 'sbs-msg' } ), anchor = it.anchor, snip = it.snippet;
		var td = h( 'td', {}, [ hl( snip, anchor ) ] );
		var add = h( 'button', { type: 'button', 'class': 'button button-primary', text: T.insert, onclick: function () {
			busy( add, true ); post( 'lg', { 'do': 'apply', id: srcId, anchor: anchor, url: url } ).then( function () {
				msg.textContent = T.added + ' '; msg.appendChild( h( 'button', { type: 'button', 'class': 'button-link', text: T.undo, onclick: function () { post( 'lg', { 'do': 'undo', id: srcId } ).then( function () { msg.textContent = T.undone; busy( add, false ); } ).catch( function ( e ) { msg.textContent = e.message; } ); } } ) );
			} ).catch( function ( e ) { msg.textContent = e.message; msg.className = 'sbs-msg sbs-bad'; busy( add, false ); } );
		} } );
		var acts = [ add ];
		if ( it.target ) { acts.push( h( 'button', { type: 'button', 'class': 'button', text: T.betterAnchor, onclick: function ( e ) { busy( e.target, true ); post( 'lg', { 'do': 'ai_anchor', id: srcId, target: it.target } ).then( function ( d ) { anchor = d.anchor; clear( td ).appendChild( hl( d.snippet, d.anchor ) ); } ).catch( function ( x ) { msg.textContent = x.message; } ).then( function () { busy( e.target, false ); } ); } } ) ); }
		tr.appendChild( td ); if ( it.title ) { tr.appendChild( h( 'td', {}, [ it.title ] ) ); }
		tr.appendChild( h( 'td', {}, acts.concat( [ msg ] ) ) ); return tr;
	}
	function lgSuggest( b ) {
		var id = $( '#sbs-lgpost' ).value, box = clear( $( '#sbs-lgout' ) ); if ( ! id ) { say( b, T.pick, true ); return; } busy( b, true ); say( b, T.working );
		post( 'lg', { 'do': 'suggest', id: id } ).then( function ( d ) {
			say( b, d.items.length ? '' : T.none ); if ( ! d.items.length ) { return; }
			var t = h( 'table', { 'class': 'widefat striped' }, [ h( 'tr', {}, [ 'Where in the page', 'Link to', '' ].map( function ( x ) { return h( 'th', { text: x } ); } ) ) ] );
			d.items.forEach( function ( it ) { t.appendChild( linkRow( it, id, it.url ) ); } ); box.appendChild( t );
		} ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}
	function initOrphans() {
		var box = $( '#sbs-orph' ); if ( ! box ) { return; }
		if ( ! C.orphans.length ) { box.appendChild( h( 'p', {}, [ h( 'em', { text: 'No scan result yet. Run the scan on the Unlinked & Archive tab first.' } ) ] ) ); return; }
		var ul = h( 'ul', { 'class': 'ul-disc' } );
		C.orphans.forEach( function ( o ) { ul.appendChild( h( 'li', {}, [ o.title + ' ', h( 'button', { type: 'button', 'class': 'button-link', text: 'Who could link here?', onclick: function () {
			var out = clear( $( '#sbs-inb' ) ); out.appendChild( h( 'p', { text: T.working } ) );
			post( 'lg', { 'do': 'inbound', id: o.id } ).then( function ( d ) {
				clear( out ); if ( ! d.items.length ) { out.appendChild( h( 'p', { text: T.none } ) ); return; }
				out.appendChild( h( 'h3', { text: o.title } ) ); var t = h( 'table', { 'class': 'widefat striped' } );
				d.items.forEach( function ( it ) { var r = linkRow( it, it.source, it.url ); r.insertBefore( h( 'td', { text: it.title } ), r.lastChild ); t.appendChild( r ); } ); out.appendChild( t );
			} ).catch( function ( e ) { clear( out ).appendChild( h( 'p', { 'class': 'sbs-bad', text: e.message } ) ); } );
		} } ) ] ) ); } );
		box.appendChild( ul );
	}
	function ruleRow( r ) {
		r = r || { kw: '', vars: [], url: '', max: 1, nf: 0, tab: 0, on: 1 };
		var kw = h( 'input', { type: 'text', 'class': 'sbs-rk', value: r.kw, placeholder: 'keyword' } ), vars = h( 'textarea', { rows: 2, 'class': 'sbs-rv', placeholder: 'variations, separated by commas' } ), url = h( 'input', { type: 'url', 'class': 'sbs-ru', value: r.url, placeholder: 'https://…' } );
		vars.value = ( r.vars || [] ).join( ', ' );
		var ai = h( 'button', { type: 'button', 'class': 'button-link', text: 'Suggest variations (AI)', onclick: function ( e ) { if ( ! kw.value.trim() ) { return; } busy( e.target, true ); post( 'lg', { 'do': 'variations', kw: kw.value } ).then( function ( d ) { vars.value = d.items.join( ', ' ); } ).catch( function ( x ) { alert( x.message ); } ).then( function () { busy( e.target, false ); } ); } } );
		return h( 'tr', {}, [ h( 'td', {}, [ kw ] ), h( 'td', {}, [ vars, h( 'br' ), ai ] ), h( 'td', {}, [ url ] ),
			h( 'td', {}, [ h( 'input', { type: 'number', min: 1, max: 5, 'class': 'sbs-rm', value: r.max, style: 'width:4em' } ) ] ),
			h( 'td', {}, [ h( 'label', {}, [ h( 'input', { type: 'checkbox', 'class': 'sbs-rn', checked: r.nf ? 'checked' : null } ), ' nofollow' ] ), h( 'br' ), h( 'label', {}, [ h( 'input', { type: 'checkbox', 'class': 'sbs-rt', checked: r.tab ? 'checked' : null } ), ' new tab' ] ), h( 'br' ), h( 'label', {}, [ h( 'input', { type: 'checkbox', 'class': 'sbs-ro', checked: r.on ? 'checked' : null } ), ' on' ] ) ] ),
			h( 'td', {}, [ h( 'button', { type: 'button', 'class': 'button-link', text: 'Remove', onclick: function ( e ) { e.target.closest( 'tr' ).remove(); } } ) ] ) ] );
	}
	function initRules() {
		var t = $( '#sbs-rules' ); if ( ! t ) { return; }
		t.appendChild( h( 'tr', {}, [ 'Keyword', 'Variations', 'Link to', 'Max per page', 'Options', '' ].map( function ( x ) { return h( 'th', { text: x } ); } ) ) );
		( C.rules || [] ).forEach( function ( r ) { t.appendChild( ruleRow( r ) ); } );
	}
	function saveRules( b ) {
		var rules = $$( '#sbs-rules tr' ).slice( 1 ).map( function ( tr ) { return { kw: $( '.sbs-rk', tr ).value, vars: $( '.sbs-rv', tr ).value, url: $( '.sbs-ru', tr ).value, max: +$( '.sbs-rm', tr ).value, nf: $( '.sbs-rn', tr ).checked ? 1 : 0, tab: $( '.sbs-rt', tr ).checked ? 1 : 0, on: $( '.sbs-ro', tr ).checked ? 1 : 0 }; } );
		busy( b, true ); post( 'lg', { 'do': 'save_rules', rules: JSON.stringify( rules ) } ).then( function () { say( b, T.saved ); } ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}
	function bulkFind( b ) {
		var box = clear( $( '#sbs-bulk' ) ); busy( b, true ); say( b, T.working );
		post( 'lg', { 'do': 'bulk_find', old: $( '#sbs-old' ).value } ).then( function ( d ) {
			say( b, d.items.length ? '' : T.none ); if ( ! d.items.length ) { return; }
			var ul = h( 'ul', {} ); d.items.forEach( function ( it ) { ul.appendChild( h( 'li', {}, [ h( 'label', {}, [ h( 'input', { type: 'checkbox', checked: 'checked', 'data-id': it.id } ), ' ' + it.title + ' (' + it.n + ')' ] ) ] ) ); } ); box.appendChild( ul );
			box.appendChild( h( 'button', { type: 'button', 'class': 'button button-primary', text: 'Replace in ticked pages', onclick: function ( e ) {
				var ids = $$( 'input[data-id]:checked', box ).map( function ( c ) { return c.getAttribute( 'data-id' ); } ).join( ',' );
				ask( 'Replace the address in the ticked pages? Each page keeps its revision history.', function () { busy( e.target, true ); post( 'lg', { 'do': 'bulk_do', old: $( '#sbs-old' ).value, 'new': $( '#sbs-new' ).value, ids: ids } ).then( function ( r ) { say( b, T.changed.replace( '%d', r.n ) ); clear( box ); } ).catch( function ( x ) { say( b, x.message, true ); } ).then( function () { busy( e.target, false ); } ); } );
			} } ) );
		} ).catch( function ( e ) { say( b, e.message, true ); } ).then( function () { busy( b, false ); } );
	}

	/* ---------- AI Visibility ---------- */
	function visRun( b ) {
		var prog = $( '#sbs-vprog' ); busy( b, true ); say( b, T.checking );
		post( 'vis', { 'do': 'start' } ).then( function ( d ) {
			prog.hidden = false; prog.max = d.total; prog.value = 0;
			function loop() { return post( 'vis', { 'do': 'next' } ).then( function ( r ) { prog.max = r.total; prog.value = r.i; say( b, T.checking + ' ' + r.i + ' / ' + r.total ); if ( r.done ) { say( b, T.done ); setTimeout( function () { location.reload(); }, 800 ); return null; } return loop(); } ); }
			return loop();
		} ).catch( function ( e ) { say( b, e.message, true ); busy( b, false ); prog.hidden = true; } );
	}

	/* ---------- clicks ---------- */
	document.addEventListener( 'click', function ( ev ) {
		var b = ev.target.closest ? ev.target.closest( '[data-ai]' ) : null; if ( ! b ) { return; }
		var a = b.getAttribute( 'data-ai' );
		ev.preventDefault();
		switch ( a ) {
			case 'test': var out = $( '#sbs-ai-test' ); busy( b, true ); out.textContent = T.working; post( 'cai', { 'do': 'test' } ).then( function () { out.textContent = T.ok; } ).catch( function ( e ) { out.textContent = e.message; } ).then( function () { busy( b, false ); } ); break;
			case 'tool': runTool( b ); break;
			case 'research': runResearch( b ); break;
			case 'outline': makeOutline( b ); break;
			case 'meta-load': loadList( 'meta', b ); break;
			case 'meta-gen': genList( 'meta', b ); break;
			case 'meta-apply': applyList( 'meta', b ); break;
			case 'alt-load': loadList( 'alt', b ); break;
			case 'alt-gen': genList( 'alt', b ); break;
			case 'alt-apply': applyList( 'alt', b ); break;
			case 'chat': sendChat( b ); break;
			case 'chat-clear': chat = []; clear( $( '#sbs-chat' ) ); break;
			case 'lg-suggest': lgSuggest( b ); break;
			case 'lg-settings': busy( b, true ); post( 'lg', { 'do': 'save_settings', auto_on: $( '#sbs-auto' ).checked ? 1 : '', cap: $( '#sbs-cap' ).value } ).then( function () { b.textContent = T.saved; } ).catch( function ( e ) { alert( e.message ); } ).then( function () { busy( b, false ); } ); break;
			case 'rule-add': $( '#sbs-rules' ).appendChild( ruleRow() ); break;
			case 'rule-save': saveRules( b ); break;
			case 'bulk-find': bulkFind( b ); break;
			case 'vis-run': visRun( b ); break;
			case 'vis-clear': ask( T.confirmClear, function () { post( 'vis', { 'do': 'clear' } ).then( function () { location.reload(); } ); } ); break;
			case 'vis-suggest': busy( b, true ); post( 'vis', { 'do': 'suggest' } ).then( function ( d ) { var ta = $( '#sbs-vq' ); ta.value = ( ta.value.trim() ? ta.value.trim() + '\n' : '' ) + d.items.join( '\n' ); } ).catch( function ( e ) { alert( e.message ); } ).then( function () { busy( b, false ); } ); break;
			case 'vis-view':
				var v = clear( $( '#sbs-vview' ) ); post( 'vis', { 'do': 'view', id: b.getAttribute( 'data-id' ) } ).then( function ( d ) {
					v.appendChild( h( 'div', { 'class': 'sbs-out' }, [ h( 'pre', { 'class': 'sbs-pre', text: d.ans } ), h( 'strong', { text: T.sources } ), h( 'ul', { 'class': 'ul-disc' }, d.sources.map( function ( s ) { return h( 'li', {}, [ /^https?:\/\//.test( s.u ) ? h( 'a', { href: s.u, target: '_blank', rel: 'noopener', text: s.d + ( s.t ? ' – ' + s.t : '' ) } ) : s.d ] ); } ) ) ] ) );
					v.scrollIntoView( { behavior: 'smooth', block: 'nearest' } );
				} ).catch( function ( e ) { v.appendChild( h( 'p', { 'class': 'sbs-bad', text: e.message } ) ); } );
				break;
		}
	} );

	initTools(); initBot(); initOrphans(); initRules();
	var pq = qs( 'post' ); if ( pq && $( '#sbs-lgpost' ) ) { $( '#sbs-lgpost' ).value = pq; if ( $( '#sbs-lgpost' ).value === pq ) { lgSuggest( $( '[data-ai=lg-suggest]' ) ); } }
	var kwq = qs( 'kw' ); if ( kwq && $( '#sbs-akw' ) ) { $( '#sbs-akw' ).value = kwq; }
}() );
