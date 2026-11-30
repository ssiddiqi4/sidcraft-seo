/* Sidcraft Search Boost Suite: schema templates screen. Plain JavaScript. */
( function () {
	'use strict';
	var C = window.sidcraftStpl; if ( ! C ) { return; }
	function $( s, r ) { return ( r || document ).querySelector( s ); }
	function h( tag, a, kids ) { var e = document.createElement( tag ), k; for ( k in ( a || {} ) ) { if ( null === a[ k ] || undefined === a[ k ] ) { continue; } if ( 'text' === k ) { e.textContent = a[ k ]; } else if ( 0 === k.indexOf( 'on' ) ) { e.addEventListener( k.slice( 2 ), a[ k ] ); } else { e.setAttribute( k, a[ k ] ); } } ( kids || [] ).forEach( function ( c ) { if ( c ) { e.appendChild( 'string' === typeof c ? document.createTextNode( c ) : c ); } } ); return e; }
	function post( data ) { var f = new FormData(), k; f.append( 'action', 'sidcraft_rankboost_stpl' ); f.append( '_ajax_nonce', C.nonce ); for ( k in data ) { f.append( k, data[ k ] ); } return fetch( C.ajax, { method: 'POST', credentials: 'same-origin', body: f } ).then( function ( r ) { return r.text(); } ).then( function ( t ) { var j; try { j = JSON.parse( t ); } catch ( e ) { throw new Error( 'Error' ); } if ( ! j.success ) { throw new Error( ( j.data && j.data.message ) || 'Error' ); } return j.data; } ); }
	function condRow( list, c ) {
		var sel = h( 'select', { 'class': 'sbs-ck' } ); Object.keys( C.kinds ).forEach( function ( k ) { sel.appendChild( h( 'option', { value: k, text: C.kinds[ k ] } ) ); } ); sel.value = c.kind;
		var val = h( 'input', { type: 'text', 'class': 'sbs-cv regular-text', value: c.value || '', placeholder: 'value' } );
		function sync() { val.style.display = ( 'all' === sel.value || 'front' === sel.value ) ? 'none' : ''; } sel.addEventListener( 'change', sync ); sync();
		return h( 'div', { 'class': 'sbs-crow' }, [ sel, ' ', val, ' ', h( 'button', { type: 'button', 'class': 'button-link', text: 'remove', onclick: function ( e ) { e.target.parentNode.remove(); } } ) ] );
	}
	function card( t ) {
		t = t || { id: '', name: '', on: 1, json: '', include: [], exclude: [] };
		var inc = h( 'div', { 'class': 'sbs-inc' } ), exc = h( 'div', { 'class': 'sbs-exc' } );
		( t.include || [] ).forEach( function ( c ) { inc.appendChild( condRow( inc, c ) ); } ); ( t.exclude || [] ).forEach( function ( c ) { exc.appendChild( condRow( exc, c ) ); } );
		var ta = h( 'textarea', { 'class': 'large-text code sbs-json', rows: 10, spellcheck: 'false', placeholder: '{ "@type": "Organization", "name": "%%sitename%%", "url": "%%home%%" }' } ); ta.value = t.json ? JSON.stringify( JSON.parse( t.json ), null, 2 ) : '';
		return h( 'div', { 'class': 'sbs-tcard', 'data-id': t.id }, [
			h( 'p', {}, [ h( 'input', { type: 'text', 'class': 'sbs-tname regular-text', value: t.name, placeholder: 'Template name' } ), ' ', h( 'label', {}, [ h( 'input', { type: 'checkbox', 'class': 'sbs-ton', checked: t.on ? 'checked' : null } ), ' on' ] ), ' ', h( 'button', { type: 'button', 'class': 'button-link', text: 'Delete template', onclick: function ( e ) { e.target.closest( '.sbs-tcard' ).remove(); } } ) ] ),
			ta,
			h( 'p', {}, [ h( 'strong', { text: 'Show on' } ), ' (empty = every page) ', h( 'button', { type: 'button', 'class': 'button button-small', text: 'add', onclick: function () { inc.appendChild( condRow( inc, { kind: 'post_type', value: '' } ) ); } } ) ] ), inc,
			h( 'p', {}, [ h( 'strong', { text: 'Except on' } ), ' ', h( 'button', { type: 'button', 'class': 'button button-small', text: 'add', onclick: function () { exc.appendChild( condRow( exc, { kind: 'url', value: '' } ) ); } } ) ] ), exc
		] );
	}
	function collect() {
		return Array.prototype.map.call( document.querySelectorAll( '.sbs-tcard' ), function ( c ) {
			var rd = function ( box ) { return Array.prototype.map.call( box.querySelectorAll( '.sbs-crow' ), function ( r ) { return { kind: $( '.sbs-ck', r ).value, value: $( '.sbs-cv', r ).value }; } ); };
			return { id: c.getAttribute( 'data-id' ), name: $( '.sbs-tname', c ).value, on: $( '.sbs-ton', c ).checked ? 1 : 0, json: $( '.sbs-json', c ).value, include: rd( $( '.sbs-inc', c ) ), exclude: rd( $( '.sbs-exc', c ) ) };
		} );
	}
	var box = $( '#sbs-stpl' ); if ( box ) { ( C.templates || [] ).forEach( function ( t ) { box.appendChild( card( t ) ); } ); }
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest ? e.target.closest( '[data-stpl]' ) : null; if ( ! b ) { return; } var a = b.getAttribute( 'data-stpl' ), m = $( '#sbs-stpl-msg' ); e.preventDefault();
		if ( 'add' === a ) { box.appendChild( card() ); }
		if ( 'save' === a ) { m.textContent = '…'; post( { 'do': 'save', templates: JSON.stringify( collect() ) } ).then( function ( d ) { m.textContent = 'Saved (' + d.n + ').'; } ).catch( function ( x ) { m.textContent = x.message; m.style.color = '#b32d2e'; } ); }
		if ( 'preview' === a ) { var o = $( '#sbs-stpl-out' ); o.hidden = false; o.textContent = '…'; post( { 'do': 'preview', post: $( '#sbs-stpl-post' ).value } ).then( function ( d ) { o.textContent = d.nodes.length ? JSON.stringify( d.nodes, null, 2 ) : 'No template applies to this page.'; } ).catch( function ( x ) { o.textContent = x.message; } ); }
	} );
}() );
