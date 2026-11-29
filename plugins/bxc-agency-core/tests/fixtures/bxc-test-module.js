( function ( B ) {
	B.registerView( 'testmod', { title: 'Test Module', render( ctx ) { ctx.el.append( B.pageHead( { title: 'Test Module', subtitle: 'Vista registrada por un módulo externo.' } ), B.h( 'div', { class: 'bxc-card' }, 'Funciona: el módulo usa el Design System del Core.' ) ); } } );
}( window.BXC ) );
