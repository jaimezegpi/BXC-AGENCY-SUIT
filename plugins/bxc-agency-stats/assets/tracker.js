/*! BXC Agency STATS — medición ligera, sin cookies por defecto. API: bxcStats.track( key, { label, value, props } ), bxcStats.consent( true|false ). */
( function () {
	'use strict';
	var C = window.BXC_STATS;
	if ( ! C || ! C.endpoint || window.bxcStats && window.bxcStats._loaded ) return;
	var nav = window.navigator || {};
	var loc = window.location;
	if ( nav.webdriver ) return;
	if ( C.dnt && ( nav.doNotTrack === '1' || window.doNotTrack === '1' || nav.globalPrivacyControl === true ) ) return;

	/* ---------------------------------------------------------------- Almacenamiento seguro */
	function storage( kind ) {
		try { var s = window[ kind ]; s.setItem( '_bxcst', '1' ); s.removeItem( '_bxcst' ); return s; } catch ( e ) { return null; }
	}
	var ss = storage( 'sessionStorage' );
	var ls = C.identity === 'first_party' ? storage( 'localStorage' ) : null;
	var get = function ( s, k ) { try { return s ? s.getItem( k ) : null; } catch ( e ) { return null; } };
	var set = function ( s, k, v ) { try { if ( s ) s.setItem( k, v ); } catch ( e ) {} };
	function rand( n ) {
		var a = new Uint8Array( n );
		( window.crypto || window.msCrypto ).getRandomValues( a );
		return Array.prototype.map.call( a, function ( b ) { return ( '0' + b.toString( 16 ) ).slice( -2 ); } ).join( '' );
	}

	/* ---------------------------------------------------------------- Atribución y sesión */
	var UTM = [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ];
	var CIDS = [ 'gclid', 'gbraid', 'wbraid', 'msclkid', 'fbclid', 'ttclid', 'li_fat', 'twclid' ];
	var q = new URLSearchParams( loc.search );
	var urlUtm = {};
	UTM.forEach( function ( k ) { if ( q.get( k ) ) urlUtm[ k ] = q.get( k ).slice( 0, 150 ); } );
	var urlCid = '';
	CIDS.some( function ( k ) { if ( q.get( k ) ) { urlCid = k; return true; } return false; } );
	var hasCampaign = Object.keys( urlUtm ).length > 0 || urlCid;

	var now = Date.now();
	var timeout = ( C.timeout || 30 ) * 60000;
	var sid = get( ss, 'bxcst_sid' );
	var last = parseInt( get( ss, 'bxcst_last' ) || '0', 10 );
	var prevAttr = get( ss, 'bxcst_attr' );
	// Sesión nueva: primera vez, inactividad mayor al tiempo de sesión o llegada con otra campaña.
	if ( ! sid || now - last > timeout || ( hasCampaign && prevAttr !== JSON.stringify( { utm: urlUtm, cid: urlCid } ) ) ) {
		sid = rand( 16 );
		set( ss, 'bxcst_sid', sid );
		var ref = document.referrer || '';
		var refOut = ref && ref.indexOf( loc.host ) === -1 ? ref.split( '?' )[ 0 ] : '';
		set( ss, 'bxcst_attr', JSON.stringify( { utm: urlUtm, cid: urlCid } ) );
		set( ss, 'bxcst_ref', refOut );
		set( ss, 'bxcst_landing', loc.pathname );
		try { ss && Object.keys( ss ).forEach( function ( k ) { if ( k.indexOf( 'bxcst_once_' ) === 0 ) ss.removeItem( k ); } ); } catch ( e ) {}
	}
	var touch = function () { set( ss, 'bxcst_last', String( Date.now() ) ); };
	touch();
	var attr = {};
	try { attr = JSON.parse( get( ss, 'bxcst_attr' ) || '{}' ) || {}; } catch ( e ) { attr = {}; }
	var vid = null, nv = false;
	if ( ls ) {
		vid = get( ls, 'bxcst_vid' );
		if ( ! vid ) { vid = rand( 16 ); set( ls, 'bxcst_vid', vid ); nv = true; }
	}

	/* ---------------------------------------------------------------- Consentimiento */
	function consentGiven() {
		if ( C.consent === 'wp_consent_api' ) {
			if ( typeof window.wp_has_consent !== 'function' ) return true; // Sin plugin de consentimiento: sin bloqueo.
			return window.wp_has_consent( 'statistics' ) || window.wp_has_consent( 'statistics-anonymous' );
		}
		if ( C.consent === 'require' ) return window.bxcStatsConsent === true || get( ss, 'bxcst_consent' ) === '1';
		return true;
	}
	var queue = [];
	var granted = consentGiven();

	/* ---------------------------------------------------------------- Envío */
	var pv = rand( 8 );
	function payload( t, extra ) {
		var d = { t: t, sid: sid, pv: pv, url: loc.origin + loc.pathname };
		if ( vid ) { d.vid = vid; if ( nv ) d.nv = 1; }
		for ( var k in extra ) if ( Object.prototype.hasOwnProperty.call( extra, k ) ) d[ k ] = extra[ k ];
		return JSON.stringify( d );
	}
	function beacon( body ) {
		if ( ! granted ) { queue.push( body ); return; }
		touch();
		try {
			if ( nav.sendBeacon && nav.sendBeacon( C.endpoint, new Blob( [ body ], { type: 'text/plain' } ) ) ) return;
		} catch ( e ) {}
		try { fetch( C.endpoint, { method: 'POST', body: body, keepalive: true, credentials: 'omit', headers: { 'Content-Type': 'text/plain' } } ); } catch ( e ) {}
	}
	function flush() {
		granted = true;
		var items = queue.splice( 0 );
		items.forEach( beacon );
	}

	/* ---------------------------------------------------------------- Página vista */
	function sendPageview() {
		beacon( payload( 'pv', {
			ref: ( get( ss, 'bxcst_ref' ) || '' ),
			title: document.title.slice( 0, 200 ),
			utm: attr.utm || {},
			cid: attr.cid || '',
			lang: ( nav.language || '' ).slice( 0, 10 ),
			pid: ( C.page && C.page.pid ) || 0,
		} ) );
	}

	/* ---------------------------------------------------------------- Eventos */
	var firedPage = {};
	function onceOk( key, mode ) {
		if ( mode === 'page' ) { if ( firedPage[ key ] ) return false; firedPage[ key ] = 1; }
		if ( mode === 'session' ) { if ( get( ss, 'bxcst_once_' + key ) ) return false; set( ss, 'bxcst_once_' + key, '1' ); }
		return true;
	}
	function track( key, o ) {
		o = o || {};
		var ev = { k: String( key ).slice( 0, 64 ) };
		if ( o.label !== undefined && o.label !== null ) ev.l = String( o.label ).slice( 0, 190 );
		if ( o.value !== undefined && o.value !== null && o.value !== '' && ! isNaN( parseFloat( o.value ) ) ) ev.v = parseFloat( o.value );
		if ( o.props && typeof o.props === 'object' ) ev.p = o.props;
		beacon( payload( 'ev', { ev: ev } ) );
	}
	function pathOk( list ) {
		if ( ! list || ! list.length ) return true;
		var p = loc.pathname;
		return list.some( function ( r ) { return r.charAt( r.length - 1 ) === '$' ? p === r.slice( 0, -1 ) : p.indexOf( r ) === 0; } );
	}
	function matchPath( type, val ) {
		var p = loc.pathname;
		if ( type === 'equals' ) return p === val || p === val.replace( /\/$/, '' ) || p + '/' === val;
		if ( type === 'contains' ) return p.indexOf( val ) !== -1;
		if ( type === 'regex' ) { try { return new RegExp( val ).test( p + loc.search ); } catch ( e ) { return false; } }
		return p.indexOf( val ) === 0;
	}
	function labelOf( def, el ) {
		switch ( def.lf ) {
			case 'none': return '';
			case 'href': return el && el.getAttribute( 'href' ) ? el.getAttribute( 'href' ).split( '?' )[ 0 ] : '';
			case 'attr': return el && def.la ? ( el.getAttribute( def.la ) || '' ) : '';
			case 'path': return loc.pathname;
			default: return el ? ( el.innerText || el.value || el.getAttribute( 'aria-label' ) || '' ).replace( /\s+/g, ' ' ).trim().slice( 0, 100 ) : '';
		}
	}
	function fire( def, el ) {
		if ( ! pathOk( def.pp ) || ! onceOk( def.k, def.once ) ) return;
		var o = { label: labelOf( def, el ) };
		if ( def.va && el ) o.value = el.getAttribute( def.va );
		track( def.k, o );
	}
	function safeClosest( el, sel ) {
		try { return el && el.closest ? el.closest( sel ) : null; } catch ( e ) { return null; }
	}

	var events = C.events || [];
	var auto = {};
	( C.auto || [] ).forEach( function ( a ) { auto[ a ] = true; } );
	var hosts = [ loc.host.replace( /^www\./, '' ) ].concat( ( C.hosts || [] ).map( function ( h ) { return h.replace( /^https?:\/\//, '' ).replace( /^www\./, '' ).split( '/' )[ 0 ]; } ) );
	var dlRx = C.dl && C.dl.length ? new RegExp( '\\.(' + C.dl.map( function ( e ) { return e.replace( /[^a-z0-9]/gi, '' ); } ).join( '|' ) + ')$', 'i' ) : null;

	document.addEventListener( 'click', function ( e ) {
		var t = e.target;
		events.forEach( function ( d ) {
			if ( d.tr !== 'click' || ! d.sel ) return;
			var el = safeClosest( t, d.sel );
			if ( el ) fire( d, el );
		} );
		var a = safeClosest( t, 'a[href]' );
		if ( ! a ) return;
		var href = a.getAttribute( 'href' ) || '';
		if ( auto.contact && /^(tel:|mailto:|sms:)|(wa\.me|api\.whatsapp\.com|web\.whatsapp\.com)\//i.test( href ) ) {
			var kind = /^tel:/i.test( href ) ? 'tel' : /^mailto:/i.test( href ) ? 'email' : /^sms:/i.test( href ) ? 'sms' : 'whatsapp';
			track( 'contact_click', { label: kind + ':' + href.replace( /^(tel:|mailto:|sms:)/i, '' ).split( '?' )[ 0 ].slice( 0, 120 ), props: { kind: kind } } );
			return;
		}
		var u;
		try { u = new URL( href, loc.href ); } catch ( err ) { return; }
		if ( auto.downloads && dlRx && dlRx.test( u.pathname ) ) {
			track( 'file_download', { label: u.pathname.split( '/' ).pop().slice( 0, 190 ), props: { ext: ( u.pathname.split( '.' ).pop() || '' ).toLowerCase() } } );
			return;
		}
		if ( auto.outbound && /^https?:$/.test( u.protocol ) && hosts.indexOf( u.host.replace( /^www\./, '' ) ) === -1 ) {
			track( 'outbound_click', { label: ( u.host + u.pathname ).slice( 0, 190 ), props: { host: u.host.replace( /^www\./, '' ) } } );
		}
	}, true );

	/* Formularios: atribución para el servidor, relleno UTM y eventos de envío */
	function hidden( form ) {
		if ( ! form || ! form.appendChild ) return;
		var inp = form.querySelector( 'input[name="_bxc_stats"]' );
		if ( ! inp ) {
			inp = document.createElement( 'input' );
			inp.type = 'hidden';
			inp.name = '_bxc_stats';
			form.appendChild( inp );
		}
		inp.value = JSON.stringify( { sid: sid, landing: get( ss, 'bxcst_landing' ) || '', ref: get( ss, 'bxcst_ref' ) || '', utm: attr.utm || {} } );
	}
	document.addEventListener( 'submit', function ( e ) {
		var f = e.target;
		if ( ! f || f.tagName !== 'FORM' ) return;
		hidden( f );
		events.forEach( function ( d ) {
			if ( d.tr !== 'submit' || ! d.sel ) return;
			var ok = false;
			try { ok = f.matches( d.sel ) || !! f.querySelector( d.sel ); } catch ( err ) { ok = false; }
			if ( ok ) fire( d, f );
		} );
		if ( auto.forms && ! /search/i.test( f.getAttribute( 'role' ) || '' ) && ! f.querySelector( 'input[name="s"]' ) ) {
			var id = f.id || f.getAttribute( 'name' ) || ( f.getAttribute( 'action' ) || '' ).split( '?' )[ 0 ] || 'form';
			track( 'form_submit', { label: String( id ).slice( 0, 120 ) } );
		}
	}, true );
	function fillFields() {
		var forms = document.querySelectorAll( 'form' );
		Array.prototype.forEach.call( forms, hidden );
		if ( ! C.fill ) return;
		var vals = {};
		UTM.forEach( function ( k ) { vals[ k ] = ( attr.utm || {} )[ k ] || ''; } );
		vals.utm_origin = vals.utm_source;
		if ( attr.cid ) vals[ attr.cid ] = q.get( attr.cid ) || '';
		vals.gclid = vals.gclid || '';
		Object.keys( vals ).forEach( function ( k ) {
			if ( ! vals[ k ] ) return;
			var sel = 'input[name="' + k + '"],input#' + k + ',input.' + k + ',textarea[name="' + k + '"]';
			Array.prototype.forEach.call( document.querySelectorAll( sel ), function ( i ) { if ( ! i.value ) i.value = vals[ k ]; } );
		} );
	}

	/* Scroll y umbrales de tiempo */
	var marks = [ 25, 50, 75, 90 ];
	var scrollDone = {};
	var scrollDefs = events.filter( function ( d ) { return d.tr === 'scroll' && d.th; } );
	function onScroll() {
		var h = Math.max( document.documentElement.scrollHeight, document.body ? document.body.scrollHeight : 0 ) - window.innerHeight;
		var pct = h <= 0 ? 100 : Math.round( ( window.scrollY || window.pageYOffset ) / h * 100 );
		if ( auto.scroll ) {
			marks.forEach( function ( m ) {
				if ( pct >= m && ! scrollDone[ m ] ) { scrollDone[ m ] = 1; track( 'scroll_depth', { label: String( m ), value: m } ); }
			} );
		}
		scrollDefs.forEach( function ( d ) { if ( pct >= d.th && ! scrollDone[ 'd' + d.k ] ) { scrollDone[ 'd' + d.k ] = 1; fire( d, null ); } } );
	}
	var scrollT;
	window.addEventListener( 'scroll', function () { clearTimeout( scrollT ); scrollT = setTimeout( onScroll, 250 ); }, { passive: true } );

	/* Tiempo de interacción (solo con la pestaña visible) */
	var engaged = 0, visibleSince = document.visibilityState === 'visible' ? Date.now() : 0, lastSent = 0;
	function engagedNow() { return engaged + ( visibleSince ? Date.now() - visibleSince : 0 ); }
	function sendEngagement() {
		if ( ! auto.engaged ) return;
		var ms = engagedNow();
		if ( ms - lastSent < 1000 ) return;
		lastSent = ms;
		beacon( payload( 'eng', { ms: ms } ) );
	}
	var timeDefs = events.filter( function ( d ) { return d.tr === 'time' && d.th; } );
	var timeDone = {};
	setInterval( function () {
		if ( document.visibilityState !== 'visible' ) return;
		var s = engagedNow() / 1000;
		timeDefs.forEach( function ( d ) { if ( s >= d.th && ! timeDone[ d.k ] ) { timeDone[ d.k ] = 1; fire( d, null ); } } );
	}, 1000 );
	document.addEventListener( 'visibilitychange', function () {
		if ( document.visibilityState === 'hidden' ) {
			if ( visibleSince ) { engaged += Date.now() - visibleSince; visibleSince = 0; }
			sendEngagement();
		} else {
			visibleSince = Date.now();
		}
	} );
	window.addEventListener( 'pagehide', sendEngagement );

	/* Elementos visibles */
	function observeVisible() {
		var defs = events.filter( function ( d ) { return d.tr === 'visible' && d.sel; } );
		if ( ! defs.length || ! window.IntersectionObserver ) return;
		defs.forEach( function ( d ) {
			var els;
			try { els = document.querySelectorAll( d.sel ); } catch ( e ) { return; }
			if ( ! els.length ) return;
			var io = new IntersectionObserver( function ( entries ) {
				entries.forEach( function ( en ) {
					if ( en.isIntersecting ) { fire( d, en.target ); io.unobserve( en.target ); }
				} );
			}, { threshold: 0.5 } );
			Array.prototype.forEach.call( els, function ( el ) { io.observe( el ); } );
		} );
	}

	/* ---------------------------------------------------------------- Arranque */
	function pageEvents() {
		events.forEach( function ( d ) { if ( d.tr === 'pageview' && d.mv && matchPath( d.mt, d.mv ) ) fire( d, null ); } );
		if ( C.page && C.page.search && auto.search ) track( 'search', { label: C.page.search } );
		if ( C.page && C.page.nf && auto.not_found ) track( 'not_found', { label: loc.pathname } );
	}
	function start() {
		if ( document.visibilityState === 'prerender' ) {
			document.addEventListener( 'visibilitychange', function once() {
				if ( document.visibilityState !== 'prerender' ) { document.removeEventListener( 'visibilitychange', once ); start(); }
			} );
			return;
		}
		sendPageview();
		pageEvents();
	}
	function ready( fn ) { if ( document.readyState === 'loading' ) document.addEventListener( 'DOMContentLoaded', fn ); else fn(); }
	start();
	ready( function () { fillFields(); observeVisible(); } );

	/* Navegación SPA (pushState): nueva página vista */
	var push = history.pushState;
	history.pushState = function () {
		var r = push.apply( this, arguments );
		setTimeout( function () {
			sendEngagement();
			pv = rand( 8 ); engaged = 0; lastSent = 0; visibleSince = Date.now(); firedPage = {}; scrollDone = {}; timeDone = {};
			sendPageview(); pageEvents();
		}, 0 );
		return r;
	};

	/* Consentimiento posterior (WP Consent API o llamada manual) */
	document.addEventListener( 'wp_listen_for_consent_change', function ( e ) {
		var d = e && e.detail || {};
		if ( d.statistics === 'allow' || d[ 'statistics-anonymous' ] === 'allow' ) flush();
	} );

	window.bxcStats = {
		_loaded: true,
		track: track,
		consent: function ( yes ) {
			if ( yes === false ) { granted = false; queue = []; set( ss, 'bxcst_consent', '0' ); return; }
			set( ss, 'bxcst_consent', '1' );
			flush();
		},
		session: function () { return sid; },
	};
	if ( granted ) flush();
}() );
