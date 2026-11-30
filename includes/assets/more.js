/* Sidcraft Search Boost Suite: More SEO, Google Indexing API and Rank tracker buttons. Plain JavaScript. */
( function () {
	'use strict';
	function $( s ) { return document.querySelector( s ); }
	function post( cfg, data ) {
		var f = new FormData(), k; f.append( '_ajax_nonce', cfg.nonce ); for ( k in data ) { f.append( k, data[ k ] ); }
		return fetch( cfg.ajax, { method: 'POST', credentials: 'same-origin', body: f } ).then( function ( r ) { return r.text(); } ).then( function ( t ) {
			var j; try { j = JSON.parse( t ); } catch ( e ) { throw new Error( 'Error' ); }
			if ( ! j.success ) { throw new Error( ( j.data && j.data.message ) || 'Error' ); }
			return j.data;
		} );
	}
	// Count all links.
	var lc = $( '#sbs-lc' );
	if ( lc && window.sidcraftMore ) {
		lc.addEventListener( 'click', function () {
			var c = window.sidcraftMore, m = $( '#sbs-lc-msg' ); lc.disabled = true;
			function step( reset ) { var d = { action: 'sidcraft_rankboost_lc' }; if ( reset ) { d.reset = 1; } return post( c, d ).then( function ( r ) { m.textContent = r.i + ' / ' + r.total; return r.done ? null : step( false ); } ); }
			step( true ).then( function () { m.textContent = 'Done.'; lc.disabled = false; } ).catch( function ( e ) { m.textContent = e.message; lc.disabled = false; } );
		} );
	}
	// Google Indexing API.
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-gi]' ) : null;
		if ( b && window.sidcraftGi ) {
			var m = $( '#sbs-gi-msg' ); m.textContent = '…';
			post( window.sidcraftGi, { action: 'sidcraft_rankboost_gi', urls: $( '#sbs-gi-urls' ).value, kind: b.getAttribute( 'data-gi' ) } ).then( function ( d ) { m.textContent = d.ok + ' sent' + ( d.error ? ': ' + d.error : '' ); } ).catch( function ( x ) { m.textContent = x.message; } );
			return;
		}
		var r = e.target.closest ? e.target.closest( '[data-rt]' ) : null;
		if ( r && window.sidcraftRt ) {
			var c = window.sidcraftRt, msg = $( '#sbs-rt-msg' ); r.disabled = true; msg.textContent = '…';
			post( c, { action: 'sidcraft_rankboost_rt', 'do': 'save', kw: $( '#sbs-rt-kw' ).value } ).then( function () {
				var list = $( '#sbs-rt-kw' ).value.split( /\n/ ).map( function ( x ) { return x.trim().toLowerCase(); } ).filter( Boolean ).slice( 0, 30 ), i = 0;
				function next() { if ( i >= list.length ) { msg.textContent = 'Done. Reloading…'; location.reload(); return null; } msg.textContent = ( i + 1 ) + ' / ' + list.length; return post( c, { action: 'sidcraft_rankboost_rt', 'do': 'sync', q: list[ i++ ] } ).catch( function () { /* keep going */ } ).then( next ); }
				return next();
			} ).catch( function ( x ) { msg.textContent = x.message; r.disabled = false; } );
		}
	} );

	// Search Console URL inspection.
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-ins]' ) : null; if ( ! b || ! window.sidcraftIns ) { return; }
		var c = window.sidcraftIns, m = $( '#sbs-ins-msg' ), out = $( '#sbs-ins-out' ); m.textContent = '…'; out.textContent = '';
		post( c, { action: 'sidcraft_rankboost_inspect', url: $( '#sbs-ins-url' ).value || c.home } ).then( function ( d ) {
			m.textContent = '';
			var rows = [ [ 'Index status', d.verdict_text + ( d.coverage ? ' (' + d.coverage + ')' : '' ) ], [ 'Last visit by Google', d.last_crawl || '–' ], [ 'Crawled as', d.crawled_as || '–' ], [ 'Robots.txt', d.robots || '–' ], [ 'Indexing allowed', d.indexing || '–' ], [ 'Page fetch', d.fetch || '–' ], [ 'Main address chosen by Google', d.google_canonical || '–' ], [ 'Main address you declared', d.user_canonical || '–' ], [ 'They match', null === d.canonical_match ? '–' : ( d.canonical_match ? 'Yes' : 'No: Google chose a different main address' ) ], [ 'Found in sitemaps', d.sitemaps.length ? d.sitemaps.join( ', ' ) : '–' ], [ 'Mobile', d.mobile || '–' ], [ 'Rich results', ( d.rich || '–' ) + ( d.rich_items.length ? ' (' + d.rich_items.join( ', ' ) + ')' : '' ) ] ];
			var t = document.createElement( 'table' ); t.className = 'widefat striped'; t.style.maxWidth = '900px';
			rows.forEach( function ( r ) { var tr = document.createElement( 'tr' ), th = document.createElement( 'th' ), td = document.createElement( 'td' ); th.textContent = r[ 0 ]; td.textContent = r[ 1 ]; tr.appendChild( th ); tr.appendChild( td ); t.appendChild( tr ); } );
			out.appendChild( t );
			if ( /^https:\/\/search\.google\.com\//.test( d.link ) ) { var p = document.createElement( 'p' ), a = document.createElement( 'a' ); a.href = d.link; a.target = '_blank'; a.rel = 'noopener'; a.textContent = 'Open in Search Console'; p.appendChild( a ); out.appendChild( p ); }
		} ).catch( function ( x ) { m.textContent = x.message; } );
	} );
}() );
