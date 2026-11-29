/* BXC DATA-LINK — medición ligera sin cookies. */
( function () {
	var C = window.BXC_DL;
	if ( ! C || ! C.endpoint ) return;
	var nav = window.navigator || {};
	if ( C.dnt && ( nav.doNotTrack === '1' || window.doNotTrack === '1' || nav.globalPrivacyControl === true ) ) return;
	if ( nav.webdriver ) return;
	var store;
	try { store = window.sessionStorage; store.setItem( '_bxcdl_t', '1' ); store.removeItem( '_bxcdl_t' ); } catch ( e ) { store = null; }
	var get = function ( k ) { try { return store ? store.getItem( k ) : null; } catch ( e ) { return null; } };
	var set = function ( k, v ) { try { if ( store ) store.setItem( k, v ); } catch ( e ) {} };

	var sid = get( 'bxcdl_sid' );
	if ( ! sid ) {
		var a = new Uint8Array( 16 );
		( window.crypto || window.msCrypto ).getRandomValues( a );
		sid = Array.prototype.map.call( a, function ( b ) { return ( '0' + b.toString( 16 ) ).slice( -2 ); } ).join( '' );
		set( 'bxcdl_sid', sid );
	}
	// Atribución de la sesión: UTM y referente de la página de entrada.
	var keys = [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ];
	var q = new URLSearchParams( window.location.search );
	var utm = {};
	var hasUtm = keys.some( function ( k ) { return q.get( k ); } );
	if ( hasUtm ) {
		keys.forEach( function ( k ) { if ( q.get( k ) ) utm[ k ] = q.get( k ).slice( 0, 150 ); } );
		set( 'bxcdl_utm', JSON.stringify( utm ) );
	} else {
		try { utm = JSON.parse( get( 'bxcdl_utm' ) || '{}' ); } catch ( e ) { utm = {}; }
	}
	var ref = document.referrer || '';
	if ( ! get( 'bxcdl_ref' ) ) {
		set( 'bxcdl_ref', ref && ref.indexOf( window.location.host ) === -1 ? ref.split( '?' )[ 0 ] : '-' );
		set( 'bxcdl_landing', window.location.pathname );
	}
	var data = JSON.stringify( { url: window.location.origin + window.location.pathname, ref: ref.split( '?' )[ 0 ], title: document.title.slice( 0, 200 ), sid: sid, utm: utm } );
	var send = function () {
		if ( nav.sendBeacon && nav.sendBeacon( C.endpoint, new Blob( [ data ], { type: 'text/plain' } ) ) ) return;
		try { fetch( C.endpoint, { method: 'POST', body: data, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } } ); } catch ( e ) {}
	};
	if ( ! C.traffic ) {
		// Solo atribución de formularios.
	} else if ( document.visibilityState === 'prerender' ) {
		document.addEventListener( 'visibilitychange', function once() { if ( document.visibilityState !== 'prerender' ) { document.removeEventListener( 'visibilitychange', once ); send(); } } );
	} else {
		send();
	}
	// Contact Form 7: completa el campo oculto de atribución (UTM, referente, página de entrada).
	if ( C.forms ) {
		var fill = function () {
			var r = get( 'bxcdl_ref' );
			var v = JSON.stringify( { utm: utm, ref: r && r !== '-' ? r : '', landing: get( 'bxcdl_landing' ) || '' } );
			Array.prototype.forEach.call( document.querySelectorAll( 'input[name="_bxc_dl"]' ), function ( i ) { i.value = v; } );
		};
		if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', fill ); else fill();
	}
}() );
