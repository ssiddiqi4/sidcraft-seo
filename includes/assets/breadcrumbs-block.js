( function ( wp ) {
	if ( ! wp || ! wp.blocks ) { return; }
	var el = wp.element.createElement, SSR = wp.serverSideRender;
	wp.blocks.registerBlockType( 'sidcraft-search-boost/breadcrumbs', {
		title: 'Breadcrumbs', description: 'Shows the path to this page (Home › Category › Page).', category: 'widgets', icon: 'arrow-right-alt2', attributes: {}, supports: { html: false },
		edit: function () { return el( 'div', wp.blockEditor ? wp.blockEditor.useBlockProps() : {}, SSR ? el( SSR, { block: 'sidcraft-search-boost/breadcrumbs' } ) : 'Home › Category › Page' ); },
		save: function () { return null; }
	} );
}( window.wp ) );
