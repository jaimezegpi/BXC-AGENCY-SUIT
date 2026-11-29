/* BXC DATA-LINK — administración */
( function () {
	document.addEventListener( 'click', function ( e ) {
		var b = e.target.closest( '[data-copy]' );
		if ( b ) {
			var el = document.getElementById( b.getAttribute( 'data-copy' ) );
			if ( el && navigator.clipboard ) {
				navigator.clipboard.writeText( el.textContent.trim() ).then( function () { var t = b.textContent; b.textContent = 'Copiado'; setTimeout( function () { b.textContent = t; }, 1500 ); } );
			}
		}
	} );
	document.addEventListener( 'submit', function ( e ) {
		var btn = e.submitter || e.target.querySelector( '[data-confirm]' );
		if ( btn && btn.getAttribute( 'data-confirm' ) && ! window.confirm( btn.getAttribute( 'data-confirm' ) ) ) e.preventDefault();
	} );
}() );
