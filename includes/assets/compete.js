/* Sidcraft Search Boost Suite: competitor check screen. Plain JavaScript. */
( function () {
	'use strict';
	var C = window.sidcraftCmp; if ( ! C ) { return; }
	function $( s ) { return document.querySelector( s ); }
	function h( t, a, k ) { var e = document.createElement( t ), x; for ( x in ( a || {} ) ) { if ( 'text' === x ) { e.textContent = a[ x ]; } else { e.setAttribute( x, a[ x ] ); } } ( k || [] ).forEach( function ( c ) { if ( c ) { e.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c ); } } ); return e; }
	var rows = [ [ 'Answered with', 'status', 0 ], [ 'Answer time (ms)', 'ms', -1 ], [ 'Page size (KB)', 'size_kb', -1 ], [ 'Title length', 'title_len', 0 ], [ 'Description length', 'desc_len', 0 ], [ 'Main headings (H1)', 'h1', 0 ], [ 'Subheadings (H2)', 'h2', 1 ], [ 'Words', 'words', 1 ], [ 'Pictures', 'imgs', 1 ], [ 'Pictures with a description', 'imgs_alt', 1 ], [ 'Links to own pages', 'links_in', 1 ], [ 'Links to other sites', 'links_out', 0 ], [ 'Social sharing tags', 'og', 1 ], [ 'Structured data types', 'schema', 0 ], [ 'Language', 'lang', 0 ], [ 'Main phrase in title', 'kw_title', 0 ], [ 'Main phrase in heading', 'kw_h1', 0 ], [ 'Main phrase in opening', 'kw_intro', 0 ], [ 'Main phrase used', 'kw_count', 1 ] ];
	function cell( v ) { if ( Array.isArray( v ) ) { return v.length ? v.join( ', ' ) : '–'; } if ( true === v ) { return '✔'; } if ( false === v ) { return '✘'; } return ( null === v || undefined === v || '' === v ) ? '–' : String( v ); }
	$( '#sbs-cmp-go' ).addEventListener( 'click', function ( e ) {
		var b = e.target, m = $( '#sbs-cmp-msg' ), out = $( '#sbs-cmp-out' ); b.disabled = true; m.textContent = '…'; out.textContent = '';
		var f = new FormData(); f.append( 'action', 'sidcraft_rankboost_compete' ); f.append( '_ajax_nonce', C.nonce ); f.append( 'mine', $( '#sbs-cmp-mine' ).value || C.home ); f.append( 'theirs', $( '#sbs-cmp-theirs' ).value ); f.append( 'kw', $( '#sbs-cmp-kw' ).value ); if ( $( '#sbs-cmp-ai' ).checked ) { f.append( 'ai', '1' ); }
		fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: f } ).then( function ( r ) { return r.json(); } ).then( function ( j ) {
			if ( ! j.success ) { throw new Error( ( j.data && j.data.message ) || 'Error' ); } m.textContent = ''; var d = j.data, cols = [ d.me ].concat( d.others );
			var t = h( 'table', { 'class': 'widefat striped', style: 'max-width:1100px' } ), hd = h( 'tr', {}, [ h( 'th' ) ] ); cols.forEach( function ( c, i ) { hd.appendChild( h( 'th', { text: i ? c.url : 'Your page' } ) ); } ); t.appendChild( hd );
			rows.forEach( function ( r ) { var tr = h( 'tr', {}, [ h( 'td', { text: r[ 0 ] } ) ] ); cols.forEach( function ( c, i ) { var v = c.error ? ( 'status' === r[ 1 ] ? c.error : '–' ) : c[ r[ 1 ] ], td = h( 'td', { text: cell( v ) } ); if ( i && r[ 2 ] && typeof v === 'number' && typeof d.me[ r[ 1 ] ] === 'number' ) { var better = r[ 2 ] > 0 ? v > d.me[ r[ 1 ] ] : v < d.me[ r[ 1 ] ]; if ( better ) { td.style.fontWeight = '600'; td.style.color = '#b32d2e'; } } tr.appendChild( td ); } ); t.appendChild( tr ); } );
			out.appendChild( t ); out.appendChild( h( 'p', { 'class': 'description', text: 'Red means the other page does better than yours on that line.' } ) );
			out.appendChild( h( 'h3', { text: 'Gaps to close' } ) ); out.appendChild( d.gaps.length ? h( 'ul', { 'class': 'ul-disc' }, d.gaps.map( function ( g ) { return h( 'li', { text: g } ); } ) ) : h( 'p', { text: 'No clear gaps found. Your page holds up well against these.' } ) );
			if ( d.plan ) { out.appendChild( h( 'h3', { text: 'Action list (AI)' } ) ); out.appendChild( h( 'pre', { style: 'white-space:pre-wrap;max-width:900px;background:#fff;border:1px solid #c3c4c7;padding:8px', text: d.plan.error || d.plan } ) ); }
		} ).catch( function ( x ) { m.textContent = x.message; } ).then( function () { b.disabled = false; } );
	} );
}() );
