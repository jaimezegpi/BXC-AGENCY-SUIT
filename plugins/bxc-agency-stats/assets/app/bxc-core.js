/* Copia del framework Front-End de BXC Agency Core 1.3.0, usada por STATS en modo independiente (sin el Core).
   Cambios respecto al original, activos solo con BOOT.embed (panel dentro del escritorio de WordPress): sin barra lateral
   ni superior propias, rutas en ?page=…&r=…, modales y avisos dentro del contenedor, sin tocar <html> ni <body>. */
/*!
 * BXC Agency — Core JS v1.0.0
 * Framework de interfaz compartido: API, router, componentes (modal, toast, listas paginadas,
 * formularios, selector de clientes, gráficos) y shell. Sin dependencias externas.
 * Los módulos registran vistas con BXC.registerView( 'ruta', { title, render( ctx ) } ).
 */
( function () {
	'use strict';

	const bootEl = document.getElementById( 'bxc-boot' );
	const BOOT = bootEl ? JSON.parse( bootEl.textContent ) : {};
	const views = [];
	/** Contenedor de modales y avisos: dentro del panel incrustado (estilos aislados) o el body. */
	const portal = () => ( BOOT.embed && document.getElementById( 'bxc-stats-root' ) ) || document.body;
	const listeners = {};
	let currentCleanup = null;

	/* ------------------------------------------------------------------ Utilidades DOM */
	function h( tag, attrs, ...children ) {
		const el = document.createElement( tag );
		if ( attrs ) {
			for ( const [ k, v ] of Object.entries( attrs ) ) {
				if ( v === null || v === undefined || v === false ) continue;
				if ( k === 'class' ) el.className = v;
				else if ( k === 'style' && typeof v === 'object' ) Object.assign( el.style, v );
				else if ( k.startsWith( 'on' ) && typeof v === 'function' ) el.addEventListener( k.slice( 2 ).toLowerCase(), v );
				else if ( k === 'dataset' ) Object.assign( el.dataset, v );
				else if ( k === 'value' ) el.value = v;
				else if ( k === 'checked' || k === 'disabled' || k === 'selected' ) el[ k ] = !! v;
				else el.setAttribute( k, v === true ? '' : String( v ) );
			}
		}
		append( el, children );
		return el;
	}
	function append( el, children ) {
		for ( const c of children.flat( Infinity ) ) {
			if ( c === null || c === undefined || c === false ) continue;
			el.appendChild( c instanceof Node ? c : document.createTextNode( String( c ) ) );
		}
		return el;
	}
	function clear( el ) {
		while ( el.firstChild ) el.removeChild( el.firstChild );
		return el;
	}
	const SVG_NS = 'http://www.w3.org/2000/svg';
	function icon( name, size = 18 ) {
		const svg = document.createElementNS( SVG_NS, 'svg' );
		svg.setAttribute( 'class', 'bxc-icon' );
		svg.setAttribute( 'width', size );
		svg.setAttribute( 'height', size );
		svg.setAttribute( 'viewBox', '0 0 24 24' );
		svg.setAttribute( 'fill', 'none' );
		svg.setAttribute( 'stroke', 'currentColor' );
		svg.setAttribute( 'stroke-width', '1.8' );
		svg.setAttribute( 'stroke-linecap', 'round' );
		svg.setAttribute( 'stroke-linejoin', 'round' );
		svg.setAttribute( 'aria-hidden', 'true' );
		// Los iconos provienen del servidor (lista blanca kses), no de entrada de usuario.
		svg.innerHTML = ( BOOT.icons || {} )[ name ] || ( BOOT.icons || {} ).grid || '';
		return svg;
	}
	function debounce( fn, ms = 300 ) {
		let t;
		return ( ...a ) => {
			clearTimeout( t );
			t = setTimeout( () => fn( ...a ), ms );
		};
	}
	const fmt = {
		date( v ) {
			if ( ! v ) return '—';
			const d = new Date( /Z|[+-]\d\d:?\d\d$/.test( v ) ? v : String( v ).replace( ' ', 'T' ) + 'Z' );
			return isNaN( d ) ? v : d.toLocaleDateString( undefined, { year: 'numeric', month: 'short', day: 'numeric' } );
		},
		datetime( v ) {
			if ( ! v ) return '—';
			const d = new Date( /Z|[+-]\d\d:?\d\d$/.test( v ) ? v : String( v ).replace( ' ', 'T' ) + 'Z' );
			return isNaN( d ) ? v : d.toLocaleString( undefined, { dateStyle: 'medium', timeStyle: 'short' } );
		},
		number( v ) {
			return v === null || v === undefined ? '—' : Number( v ).toLocaleString();
		},
		bytes( b ) {
			if ( ! b ) return '0 B';
			const u = [ 'B', 'KB', 'MB', 'GB' ];
			const i = Math.min( u.length - 1, Math.floor( Math.log( b ) / Math.log( 1024 ) ) );
			return ( b / Math.pow( 1024, i ) ).toFixed( i ? 1 : 0 ) + ' ' + u[ i ];
		},
	};

	/* ------------------------------------------------------------------ API */
	class ApiError extends Error {
		constructor( message, status, code, data ) {
			super( message );
			this.status = status;
			this.code = code;
			this.data = data;
		}
	}
	/** URL REST autenticada por nonce (enlaces de descarga e imágenes). */
	function restUrl( path, query = {} ) {
		const url = new URL( BOOT.rest + path.replace( /^\//, '' ), window.location.origin );
		for ( const [ k, v ] of Object.entries( query ) ) {
			if ( v !== '' && v !== null && v !== undefined ) url.searchParams.set( k, v );
		}
		url.searchParams.set( '_wpnonce', BOOT.nonce );
		return url.toString();
	}

	async function api( path, opts = {} ) {
		const base = path.startsWith( 'http' ) ? '' : ( opts.root ? BOOT.restRoot : BOOT.rest );
		const url = new URL( base + path.replace( /^\//, '' ), window.location.origin );
		if ( opts.query ) {
			for ( const [ k, v ] of Object.entries( opts.query ) ) {
				if ( v !== '' && v !== null && v !== undefined && v !== false ) url.searchParams.set( k, v );
			}
		}
		const init = { method: opts.method || 'GET', credentials: 'same-origin', headers: { 'X-WP-Nonce': BOOT.nonce, Accept: 'application/json' } };
		if ( opts.body instanceof FormData ) {
			init.body = opts.body;
		} else if ( opts.body !== undefined ) {
			init.headers[ 'Content-Type' ] = 'application/json';
			init.body = JSON.stringify( opts.body );
		}
		let res;
		try {
			res = await fetch( url.toString(), init );
		} catch ( e ) {
			throw new ApiError( 'No se pudo conectar con el servidor.', 0, 'network' );
		}
		const text = await res.text();
		let data = null;
		try {
			data = text ? JSON.parse( text ) : null;
		} catch ( e ) {
			data = null;
		}
		if ( ! res.ok ) {
			let msg = ( data && data.message ) || 'Error inesperado (' + res.status + ').';
			if ( res.status === 403 && data && data.code === 'rest_cookie_invalid_nonce' ) msg = 'La sesión expiró. Recargue la página.';
			throw new ApiError( msg, res.status, data && data.code, data );
		}
		if ( opts.withHeaders ) return { data, headers: res.headers };
		return data;
	}

	/** Subida multipart con progreso (XHR). onProgress(0..1). */
	function upload( path, formData, onProgress ) {
		return new Promise( ( resolve, reject ) => {
			const xhr = new XMLHttpRequest();
			xhr.open( 'POST', BOOT.rest + path.replace( /^\//, '' ) );
			xhr.withCredentials = true;
			xhr.setRequestHeader( 'X-WP-Nonce', BOOT.nonce );
			xhr.setRequestHeader( 'Accept', 'application/json' );
			if ( onProgress ) xhr.upload.onprogress = ( e ) => e.lengthComputable && onProgress( e.loaded / e.total );
			xhr.onerror = () => reject( new ApiError( 'No se pudo conectar con el servidor.', 0, 'network' ) );
			xhr.onload = () => {
				let data = null;
				try { data = JSON.parse( xhr.responseText ); } catch ( e ) { data = null; }
				if ( xhr.status >= 200 && xhr.status < 300 ) resolve( data );
				else reject( new ApiError( ( data && data.message ) || 'Error al subir (' + xhr.status + ').', xhr.status, data && data.code, data ) );
			};
			xhr.send( formData );
		} );
	}

	/** Zona de arrastrar y soltar + selector de archivos. onFiles(FileList). */
	function dropzone( { onFiles, multiple = true, accept = '', label = 'Arrastre archivos aquí o haga clic para seleccionar' } ) {
		const input = h( 'input', { type: 'file', multiple: multiple || null, accept: accept || null, hidden: true } );
		const zone = h( 'div', { class: 'bxc-dropzone', role: 'button', tabindex: 0, 'aria-label': label }, icon( 'upload', 28 ), h( 'div', { style: { marginTop: '8px' } }, label ), input );
		const pick = () => input.click();
		zone.addEventListener( 'click', ( e ) => e.target !== input && pick() );
		zone.addEventListener( 'keydown', ( e ) => ( e.key === 'Enter' || e.key === ' ' ) && ( e.preventDefault(), pick() ) );
		input.addEventListener( 'change', () => { if ( input.files.length ) onFiles( input.files ); input.value = ''; } );
		[ 'dragenter', 'dragover' ].forEach( ( ev ) => zone.addEventListener( ev, ( e ) => { e.preventDefault(); zone.classList.add( 'is-over' ); } ) );
		[ 'dragleave', 'drop' ].forEach( ( ev ) => zone.addEventListener( ev, ( e ) => { e.preventDefault(); zone.classList.remove( 'is-over' ); } ) );
		zone.addEventListener( 'drop', ( e ) => e.dataTransfer.files.length && onFiles( e.dataTransfer.files ) );
		zone.pick = pick;
		return zone;
	}

	/** Menú desplegable. items: [{label, icon, onClick, danger, href}] | 'sep'. */
	function dropdown( { label = '', iconName = 'menu', ariaLabel = 'Más acciones', items = [], btnClass = 'bxc-btn bxc-btn--ghost bxc-btn--sm' + ( label ? '' : ' bxc-btn--icon' ) } ) {
		const menu = h( 'div', { class: 'bxc-menu', hidden: true, role: 'menu', style: { right: 0, top: 'calc(100% + 4px)', zIndex: 30 } } );
		items.filter( Boolean ).forEach( ( it ) => {
			if ( it === 'sep' ) { menu.appendChild( h( 'div', { class: 'bxc-menu__sep' } ) ); return; }
			const el = h( it.href ? 'a' : 'button', { class: 'bxc-menu__item' + ( it.danger ? ' bxc-menu__item--danger' : '' ), type: it.href ? null : 'button', href: it.href || null, role: 'menuitem' }, it.icon ? icon( it.icon, 16 ) : null, it.label );
			el.addEventListener( 'click', ( e ) => { e.stopPropagation(); menu.hidden = true; if ( it.onClick ) it.onClick( e ); } );
			menu.appendChild( el );
		} );
		const btn = h( 'button', { class: btnClass, type: 'button', 'aria-haspopup': 'menu', 'aria-expanded': 'false', 'aria-label': label ? null : ariaLabel }, iconName ? icon( iconName, 16 ) : null, label || null );
		const close = () => { menu.hidden = true; btn.setAttribute( 'aria-expanded', 'false' ); document.removeEventListener( 'click', close ); };
		btn.addEventListener( 'click', ( e ) => {
			e.stopPropagation();
			const open = menu.hidden;
			document.querySelectorAll( '.bxc-dropdown .bxc-menu' ).forEach( ( m ) => { m.hidden = true; } );
			menu.hidden = ! open;
			btn.setAttribute( 'aria-expanded', String( open ) );
			if ( open ) document.addEventListener( 'click', close );
		} );
		return h( 'div', { class: 'bxc-dropdown', style: { position: 'relative', display: 'inline-flex' } }, btn, menu );
	}

	/** Pestañas accesibles. tabs: [{id, label, render(el)}]. */
	function tabs( list, { active, onChange } = {} ) {
		const bar = h( 'div', { class: 'bxc-tabs', role: 'tablist' } );
		const panel = h( 'div', { role: 'tabpanel' } );
		const btns = {};
		function select( id ) {
			Object.entries( btns ).forEach( ( [ k, b ] ) => b.setAttribute( 'aria-selected', String( k === id ) ) );
			clear( panel );
			const t = list.find( ( x ) => x.id === id );
			if ( t ) t.render( panel );
			if ( onChange ) onChange( id );
		}
		list.forEach( ( t ) => {
			btns[ t.id ] = h( 'button', { class: 'bxc-tab', type: 'button', role: 'tab', onclick: () => select( t.id ) }, t.icon ? icon( t.icon, 16 ) : null, t.label );
			bar.appendChild( btns[ t.id ] );
		} );
		const root = h( 'div', null, bar, panel );
		root.select = select;
		select( active || ( list[ 0 ] && list[ 0 ].id ) );
		return root;
	}

	/* ------------------------------------------------------------------ Eventos */
	function on( evt, fn ) {
		( listeners[ evt ] = listeners[ evt ] || [] ).push( fn );
		return () => ( listeners[ evt ] = listeners[ evt ].filter( ( f ) => f !== fn ) );
	}
	function emit( evt, payload ) {
		( listeners[ evt ] || [] ).forEach( ( fn ) => {
			try {
				fn( payload );
			} catch ( e ) {
				console.error( e ); // eslint-disable-line no-console
			}
		} );
	}

	/* ------------------------------------------------------------------ Toasts */
	let toastWrap;
	function toast( message, level = 'info', ms = 4500 ) {
		if ( ! toastWrap ) {
			toastWrap = h( 'div', { class: 'bxc-toasts', role: 'status', 'aria-live': 'polite' } );
			portal().appendChild( toastWrap );
		}
		const ic = { success: 'check', warning: 'alert', critical: 'alert', info: 'info' }[ level ] || 'info';
		const t = h( 'div', { class: 'bxc-toast bxc-toast--' + level }, icon( ic, 18 ), h( 'div', null, message ) );
		toastWrap.appendChild( t );
		setTimeout( () => t.remove(), ms );
	}
	function errorToast( e ) {
		toast( e && e.message ? e.message : 'Ocurrió un error.', 'critical', 6000 );
	}

	/* ------------------------------------------------------------------ Modales */
	function modal( { title, body, actions = [], size = '', onClose } ) {
		const prev = document.activeElement;
		const closeBtn = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', 'aria-label': 'Cerrar', type: 'button' }, icon( 'x' ) );
		const foot = actions.length ? h( 'div', { class: 'bxc-modal__foot' }, actions ) : null;
		const titleId = 'bxc-m-' + Math.random().toString( 36 ).slice( 2 );
		const box = h( 'div', { class: 'bxc-modal ' + ( size ? 'bxc-modal--' + size : '' ), role: 'dialog', 'aria-modal': 'true', 'aria-labelledby': titleId },
			h( 'div', { class: 'bxc-modal__head' }, h( 'h2', { class: 'bxc-h3', id: titleId }, title ), closeBtn ),
			h( 'div', { class: 'bxc-modal__body' }, body ),
			foot
		);
		const overlay = h( 'div', { class: 'bxc-overlay' }, box );
		function close() {
			overlay.remove();
			document.removeEventListener( 'keydown', onKey );
			if ( prev && prev.focus ) prev.focus();
			if ( onClose ) onClose();
		}
		function onKey( e ) {
			if ( e.key === 'Escape' ) close();
			if ( e.key === 'Tab' ) {
				const f = box.querySelectorAll( 'button,[href],input,select,textarea,[tabindex]:not([tabindex="-1"])' );
				if ( ! f.length ) return;
				const first = f[ 0 ], last = f[ f.length - 1 ];
				if ( e.shiftKey && document.activeElement === first ) { e.preventDefault(); last.focus(); }
				else if ( ! e.shiftKey && document.activeElement === last ) { e.preventDefault(); first.focus(); }
			}
		}
		closeBtn.addEventListener( 'click', close );
		overlay.addEventListener( 'mousedown', ( e ) => e.target === overlay && close() );
		document.addEventListener( 'keydown', onKey );
		portal().appendChild( overlay );
		const focusable = box.querySelector( 'input,select,textarea' ) || closeBtn;
		setTimeout( () => focusable.focus(), 20 );
		return { close, el: box };
	}

	/** Confirmación. requireText obliga a escribir un texto (operaciones destructivas). */
	function confirmDialog( { title = '¿Confirmar?', message = '', confirmLabel = 'Confirmar', danger = false, requireText = '' } ) {
		return new Promise( ( resolve ) => {
			let done = false;
			const input = requireText ? h( 'input', { class: 'bxc-input', 'aria-label': 'Confirmación', placeholder: requireText } ) : null;
			const ok = h( 'button', { class: 'bxc-btn ' + ( danger ? 'bxc-btn--danger' : '' ), type: 'button', disabled: !! requireText }, confirmLabel );
			const cancel = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, 'Cancelar' );
			if ( input ) input.addEventListener( 'input', () => ( ok.disabled = input.value !== requireText ) );
			const m = modal( {
				title,
				body: h( 'div', { class: 'bxc-stack' }, h( 'p', { style: { margin: 0 } }, message ), requireText ? h( 'div', { class: 'bxc-field' }, h( 'label', { class: 'bxc-label' }, 'Escriba ', h( 'strong', null, requireText ), ' para confirmar' ), input ) : null ),
				actions: [ cancel, ok ],
				onClose: () => ! done && resolve( false ),
			} );
			cancel.addEventListener( 'click', () => m.close() );
			ok.addEventListener( 'click', () => {
				done = true;
				m.close();
				resolve( requireText ? input.value : true );
			} );
		} );
	}

	/* ------------------------------------------------------------------ Formularios */
	function field( { label, name, type = 'text', value = '', required = false, help = '', options = null, placeholder = '', attrs = {}, span = false } ) {
		const id = 'f-' + name + '-' + Math.random().toString( 36 ).slice( 2, 7 );
		let control;
		if ( type === 'select' ) {
			control = h( 'select', Object.assign( { class: 'bxc-select', id, name, required }, attrs ), ( options || [] ).map( ( o ) => h( 'option', { value: o.value, selected: String( o.value ) === String( value ) }, o.label ) ) );
		} else if ( type === 'textarea' ) {
			control = h( 'textarea', Object.assign( { class: 'bxc-textarea', id, name, required, placeholder }, attrs ) );
			control.value = value || '';
		} else if ( type === 'checkbox' ) {
			control = h( 'input', Object.assign( { type: 'checkbox', id, name, checked: !! value }, attrs ) );
			return h( 'div', { class: 'bxc-field' + ( span ? ' bxc-span-2' : '' ) }, h( 'label', { class: 'bxc-check', for: id }, control, label ), help ? h( 'span', { class: 'bxc-help' }, help ) : null );
		} else {
			control = h( 'input', Object.assign( { class: 'bxc-input', id, name, type, value, required, placeholder }, attrs ) );
		}
		return h( 'div', { class: 'bxc-field' + ( span ? ' bxc-span-2' : '' ) },
			h( 'label', { class: 'bxc-label', for: id }, label, required ? h( 'span', { class: 'bxc-req', 'aria-hidden': 'true' }, ' *' ) : null ),
			control,
			help ? h( 'span', { class: 'bxc-help' }, help ) : null,
			h( 'span', { class: 'bxc-error-text', 'data-error-for': name, hidden: true } )
		);
	}
	function formData( form ) {
		const out = {};
		for ( const el of ( form.elements || form.querySelectorAll( "input, select, textarea" ) ) ) {
			if ( ! el.name ) continue;
			if ( el.type === 'checkbox' ) out[ el.name ] = el.checked;
			else if ( el.multiple ) out[ el.name ] = Array.from( el.selectedOptions ).map( ( o ) => o.value );
			else out[ el.name ] = el.value;
		}
		return out;
	}
	async function withLoading( btn, fn ) {
		btn.classList.add( 'is-loading' );
		btn.disabled = true;
		try {
			return await fn();
		} finally {
			btn.classList.remove( 'is-loading' );
			btn.disabled = false;
		}
	}
	async function copy( text ) {
		try {
			await navigator.clipboard.writeText( text );
			toast( 'Copiado al portapapeles.', 'success', 2000 );
		} catch ( e ) {
			const ta = h( 'textarea', { style: { position: 'fixed', opacity: 0 } } );
			ta.value = text;
			portal().appendChild( ta );
			ta.select();
			document.execCommand( 'copy' );
			ta.remove();
			toast( 'Copiado al portapapeles.', 'success', 2000 );
		}
	}
	function download( filename, content, mime = 'text/plain' ) {
		const blob = new Blob( [ content ], { type: mime } );
		const a = h( 'a', { href: URL.createObjectURL( blob ), download: filename } );
		portal().appendChild( a );
		a.click();
		setTimeout( () => {
			URL.revokeObjectURL( a.href );
			a.remove();
		}, 100 );
	}

	/** Selector de cliente con búsqueda en servidor (Client Manager compartido). */
	function clientPicker( { name = 'client_id', value = 0, label = 'Cliente', required = false, allowEmpty = true } ) {
		const select = h( 'select', { class: 'bxc-select', name, required } );
		const search = h( 'input', { class: 'bxc-input', type: 'search', placeholder: 'Buscar cliente…', 'aria-label': 'Buscar cliente' } );
		async function load( q ) {
			try {
				const list = await api( 'clients/lookup', { query: { search: q, limit: 30 } } );
				const cur = select.value || String( value || '' );
				clear( select );
				if ( allowEmpty ) select.appendChild( h( 'option', { value: '' }, '— Sin cliente —' ) );
				list.forEach( ( c ) => select.appendChild( h( 'option', { value: c.id, selected: String( c.id ) === cur }, c.name ) ) );
				if ( value && ! list.some( ( c ) => String( c.id ) === String( value ) ) && ! q ) {
					const c = await api( 'clients/' + value ).catch( () => null );
					if ( c ) select.appendChild( h( 'option', { value: c.id, selected: true }, c.trade_name ) );
				}
			} catch ( e ) {
				errorToast( e );
			}
		}
		search.addEventListener( 'input', debounce( () => load( search.value ), 300 ) );
		load( '' );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), h( 'div', { class: 'bxc-stack', style: { gap: '6px' } }, search, select ) );
	}

	/** Equipo con acceso a la suite (cacheado por sesión de página). */
	let teamCache = null;
	function team() {
		if ( ! teamCache ) teamCache = api( 'team' ).catch( ( e ) => { teamCache = null; throw e; } );
		return teamCache;
	}
	/** Selector de usuario del equipo. multiple=true devuelve un <select multiple>. */
	function userPicker( { name = 'owner_id', value = 0, label = 'Responsable', emptyLabel = '— Sin asignar —', multiple = false } ) {
		const select = h( 'select', { class: 'bxc-select', name, multiple: multiple || null, size: multiple ? 5 : null } );
		const vals = ( Array.isArray( value ) ? value : [ value ] ).map( String );
		team().then( ( list ) => {
			if ( ! multiple ) select.appendChild( h( 'option', { value: 0 }, emptyLabel ) );
			list.forEach( ( u ) => select.appendChild( h( 'option', { value: u.id, selected: vals.includes( String( u.id ) ) || null }, u.name ) ) );
		} ).catch( errorToast );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), select );
	}

	/* ------------------------------------------------------------------ Paginador */
	function pagination( { page, totalPages, total, onPage } ) {
		const pages = [];
		const add = ( p ) => pages.push( h( 'button', { class: 'bxc-page', type: 'button', 'aria-current': p === page ? 'page' : null, onclick: () => onPage( p ) }, p ) );
		const win = 2;
		for ( let p = 1; p <= totalPages; p++ ) {
			if ( p === 1 || p === totalPages || Math.abs( p - page ) <= win ) add( p );
			else if ( pages.length && pages[ pages.length - 1 ].textContent !== '…' ) pages.push( h( 'span', { class: 'bxc-muted' }, '…' ) );
		}
		return h( 'nav', { class: 'bxc-pagination', 'aria-label': 'Paginación' },
			h( 'span', null, fmt.number( total ) + ' resultado' + ( total === 1 ? '' : 's' ) ),
			h( 'div', { class: 'bxc-pagination__pages' },
				h( 'button', { class: 'bxc-page', type: 'button', disabled: page <= 1, 'aria-label': 'Anterior', onclick: () => onPage( page - 1 ) }, icon( 'chevron-left', 16 ) ),
				pages,
				h( 'button', { class: 'bxc-page', type: 'button', disabled: page >= totalPages, 'aria-label': 'Siguiente', onclick: () => onPage( page + 1 ) }, icon( 'chevron-right', 16 ) )
			)
		);
	}

	/**
	 * Lista/galería con paginación, búsqueda, filtros y orden desde servidor.
	 * opts: endpoint, columns [{key,label,render,sortable,num}], tile(item) para vista galería,
	 * filters [{name,label,options}], view 'table'|'grid', empty {title,text}, perPage, query (fijos), onRow(item)
	 */
	function dataList( opts ) {
		const state = { page: 1, search: '', orderby: opts.orderby || '', order: opts.order || '', filters: {}, view: opts.view || ( opts.tile && ! opts.columns ? 'grid' : 'table' ) };
		const body = h( 'div' );
		const toolbar = h( 'div', { class: 'bxc-toolbar' } );
		const root = h( 'div', { class: 'bxc-card bxc-card--flush' }, toolbar, body );
		let reqId = 0;

		if ( opts.search !== false ) {
			const s = h( 'input', { class: 'bxc-input', type: 'search', placeholder: opts.searchPlaceholder || 'Buscar…', 'aria-label': 'Buscar' } );
			s.addEventListener( 'input', debounce( () => { state.search = s.value; state.page = 1; load(); }, 350 ) );
			toolbar.appendChild( h( 'div', { class: 'bxc-input-icon bxc-grow' }, icon( 'search', 16 ), s ) );
		}
		( opts.filters || [] ).forEach( ( f ) => {
			const sel = h( 'select', { class: 'bxc-select', 'aria-label': f.label }, h( 'option', { value: '' }, f.label ), f.options.map( ( o ) => h( 'option', { value: o.value }, o.label ) ) );
			sel.addEventListener( 'change', () => { state.filters[ f.name ] = sel.value; state.page = 1; load(); } );
			toolbar.appendChild( sel );
		} );
		if ( opts.columns && opts.tile ) {
			const tbl = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Vista tabla', 'data-bxc-tooltip': 'Tabla' }, icon( 'menu' ) );
			const grd = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Vista galería', 'data-bxc-tooltip': 'Galería' }, icon( 'grid' ) );
			tbl.onclick = () => { state.view = 'table'; render( last ); };
			grd.onclick = () => { state.view = 'grid'; render( last ); };
			toolbar.appendChild( h( 'div', { class: 'bxc-btn-group' }, tbl, grd ) );
		}
		if ( opts.toolbarExtra ) toolbar.appendChild( opts.toolbarExtra );
		if ( ! toolbar.children.length ) toolbar.remove();

		let last = null;
		function skeleton() {
			clear( body ).appendChild( h( 'div', { style: { padding: '16px' }, class: 'bxc-stack' }, [ 1, 2, 3, 4, 5 ].map( () => h( 'div', { class: 'bxc-skeleton', style: { height: '18px' } } ) ) ) );
		}
		async function load() {
			const id = ++reqId;
			skeleton();
			try {
				const q = Object.assign( {}, opts.query || {}, state.filters, { page: state.page, per_page: opts.perPage || BOOT.perPage, search: state.search, orderby: state.orderby, order: state.order } );
				const data = await api( opts.endpoint, { query: q } );
				if ( id !== reqId ) return;
				last = data;
				render( data );
				if ( opts.onLoad ) opts.onLoad( data );
			} catch ( e ) {
				if ( id !== reqId ) return;
				clear( body ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical', style: { margin: '16px' } }, icon( 'alert' ), e.message ) );
			}
		}
		function render( data ) {
			clear( body );
			if ( ! data || ! data.items.length ) {
				const e = opts.empty || {};
				body.appendChild( h( 'div', { class: 'bxc-empty' }, icon( e.icon || 'folder', 40 ), h( 'h3', null, e.title || 'Sin resultados' ), h( 'p', null, state.search ? 'No hay coincidencias para la búsqueda.' : ( e.text || '' ) ), e.action || null ) );
				return;
			}
			if ( state.view === 'grid' && opts.tile ) {
				body.appendChild( h( 'div', { class: 'bxc-gallery' }, data.items.map( ( it ) => opts.tile( it, api$ ) ) ) );
			} else {
				const head = h( 'tr', null, opts.columns.map( ( c ) => {
					if ( ! c.sortable ) return h( 'th', { class: c.num ? 'is-num' : null, scope: 'col' }, c.label );
					const active = state.orderby === c.key;
					const btn = h( 'button', { type: 'button', onclick: () => { state.order = active && state.order === 'asc' ? 'desc' : 'asc'; state.orderby = c.key; state.page = 1; load(); } }, c.label, active ? ( state.order === 'asc' ? ' ↑' : ' ↓' ) : '' );
					return h( 'th', { scope: 'col', 'aria-sort': active ? ( state.order === 'asc' ? 'ascending' : 'descending' ) : null }, btn );
				} ) );
				const rows = data.items.map( ( it ) => {
					const tr = h( 'tr', null, opts.columns.map( ( c ) => h( 'td', { class: c.num ? 'is-num' : null }, c.render ? c.render( it, api$ ) : ( it[ c.key ] ?? '—' ) ) ) );
					if ( opts.onRow ) {
						tr.style.cursor = 'pointer';
						tr.addEventListener( 'click', ( e ) => ! e.target.closest( 'button,a,input,select' ) && opts.onRow( it ) );
					}
					return tr;
				} );
				body.appendChild( h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' }, h( 'thead', null, head ), h( 'tbody', null, rows ) ) ) );
			}
			if ( data.total_pages > 1 || data.total > 0 ) {
				body.appendChild( pagination( { page: data.page, totalPages: data.total_pages, total: data.total, onPage: ( p ) => { state.page = p; load(); root.scrollIntoView( { block: 'start', behavior: 'smooth' } ); } } ) );
			}
		}
		const api$ = { reload: load, state };
		load();
		root.reload = load;
		return root;
	}

	/* ------------------------------------------------------------------ Gráficos (SVG ligero) */
	const chartColors = [ 1, 2, 3, 4, 5, 6 ].map( ( i ) => `var(--bxc-chart-${ i })` );
	function barsChart( items ) {
		const max = Math.max( 1, ...items.map( ( i ) => i.value ) );
		return h( 'div', { class: 'bxc-bars' }, items.map( ( it, idx ) => h( 'div', { class: 'bxc-bar' },
			h( 'span', { class: 'bxc-muted' }, it.label ),
			h( 'div', { class: 'bxc-bar__track' }, h( 'div', { class: 'bxc-bar__fill', style: { width: ( it.value / max * 100 ) + '%', background: it.color || chartColors[ idx % 6 ] } } ) ),
			h( 'strong', { class: 'bxc-small' }, fmt.number( it.value ) )
		) ) );
	}
	/** Gráfico de líneas: series [{label, points:[{x,y}]}], cargado bajo demanda. */
	function lineChart( series, { height = 180 } = {} ) {
		const w = 600, pad = 28;
		const all = series.flatMap( ( s ) => s.points );
		const maxY = Math.max( 1, ...all.map( ( p ) => p.y ) );
		const n = Math.max( 1, ...series.map( ( s ) => s.points.length ) ) - 1 || 1;
		const svg = document.createElementNS( SVG_NS, 'svg' );
		svg.setAttribute( 'viewBox', `0 0 ${ w } ${ height }` );
		svg.setAttribute( 'role', 'img' );
		for ( let i = 0; i <= 4; i++ ) {
			const y = pad / 2 + ( height - pad ) * i / 4;
			const l = document.createElementNS( SVG_NS, 'line' );
			Object.entries( { x1: pad, x2: w, y1: y, y2: y, class: 'bxc-chart-grid' } ).forEach( ( [ k, v ] ) => l.setAttribute( k, v ) );
			svg.appendChild( l );
			const t = document.createElementNS( SVG_NS, 'text' );
			Object.entries( { x: 0, y: y + 4, class: 'bxc-chart-label' } ).forEach( ( [ k, v ] ) => t.setAttribute( k, v ) );
			t.textContent = Math.round( maxY * ( 4 - i ) / 4 );
			svg.appendChild( t );
		}
		series.forEach( ( s, si ) => {
			const d = s.points.map( ( p, i ) => `${ i ? 'L' : 'M' }${ pad + ( w - pad ) * i / n },${ pad / 2 + ( height - pad ) * ( 1 - p.y / maxY ) }` ).join( ' ' );
			const path = document.createElementNS( SVG_NS, 'path' );
			path.setAttribute( 'd', d );
			path.setAttribute( 'fill', 'none' );
			path.setAttribute( 'stroke', s.color || chartColors[ si % 6 ] );
			path.setAttribute( 'stroke-width', '2.5' );
			path.setAttribute( 'stroke-linejoin', 'round' );
			svg.appendChild( path );
		} );
		svg.setAttribute( 'aria-label', series.map( ( s ) => s.label ).join( ', ' ) );
		return h( 'div', { class: 'bxc-chart' }, svg );
	}

	/* ------------------------------------------------------------------ Estado y badges */
	function statusBadge( status, map ) {
		const m = Object.assign( {
			active: [ 'success', 'Activo' ], ok: [ 'success', 'Operativo' ], prospect: [ 'info', 'Prospecto' ], paused: [ 'warning', 'En pausa' ], archived: [ '', 'Archivado' ],
			warning: [ 'warning', 'Advertencia' ], error: [ 'critical', 'Error' ], critical: [ 'critical', 'Crítico' ], info: [ 'info', 'Info' ], success: [ 'success', 'Correcto' ], unknown: [ '', 'Sin datos' ],
			reachable: [ 'success', 'Accesible' ], invalid: [ 'critical', 'No válida' ], unverifiable: [ 'warning', 'No verificable' ],
		}, map || {} );
		const [ cls, label ] = m[ status ] || [ '', status ];
		return h( 'span', { class: 'bxc-badge' + ( cls ? ' bxc-badge--' + cls : '' ) }, h( 'span', { class: 'bxc-dot' } ), label );
	}

	/* ------------------------------------------------------------------ Tema */
	function resolveTheme( pref ) {
		return pref === 'dark' || ( pref !== 'light' && window.matchMedia( '(prefers-color-scheme: dark)' ).matches ) ? 'dark' : 'light';
	}
	function applyTheme( pref ) {
		if ( BOOT.embed ) return; // Incrustado en el escritorio: siempre claro y sin tocar <html>.
		document.documentElement.setAttribute( 'data-theme', pref );
		document.documentElement.setAttribute( 'data-resolved-theme', resolveTheme( pref ) );
	}
	window.matchMedia( '(prefers-color-scheme: dark)' ).addEventListener( 'change', () => applyTheme( BOOT.user.theme ) );

	/* ------------------------------------------------------------------ Router */
	function registerView( pattern, def ) {
		const keys = [];
		const rx = new RegExp( '^' + pattern.replace( /\/?:(\w+)/g, ( _, k ) => { keys.push( k ); return '/([^/]+)'; } ) + '$' );
		views.push( { pattern, rx, keys, def } );
		views.sort( ( a, b ) => b.pattern.length - a.pattern.length );
	}
	function match( route ) {
		for ( const v of views ) {
			const m = route.match( v.rx );
			if ( m ) {
				const params = {};
				v.keys.forEach( ( k, i ) => ( params[ k ] = decodeURIComponent( m[ i + 1 ] ) ) );
				return { view: v, params };
			}
		}
		return null;
	}
	/** Parámetros de la URL actual sin los de enrutado (page, r), con «?» delante o vacío. */
	function qs() {
		const p = new URLSearchParams( location.search );
		if ( BOOT.routing === 'query' ) { p.delete( 'page' ); p.delete( 'r' ); }
		const s = p.toString();
		return s ? '?' + s : '';
	}
	function routeHref( route ) {
		if ( BOOT.routing === 'query' ) {
			const [ path, q = '' ] = String( route || '' ).replace( /^\/+/, '' ).split( '?' );
			const p = new URLSearchParams( q );
			p.delete( 'page' ); p.delete( 'r' );
			const s = p.toString();
			return BOOT.pageUrl + ( path ? '&r=' + encodeURIComponent( path ).replace( /%2F/g, '/' ) : '' ) + ( s ? '&' + s : '' );
		}
		return BOOT.base + '/' + String( route || '' ).replace( /^\//, '' );
	}
	function navigate( route, { replace = false } = {} ) {
		const url = routeHref( route );
		if ( replace ) history.replaceState( {}, '', url );
		else history.pushState( {}, '', url );
		renderRoute();
	}
	function currentRoute() {
		if ( BOOT.routing === 'query' ) return ( new URLSearchParams( location.search ).get( 'r' ) || BOOT.home || '' ).replace( /^\/+|\/+$/g, '' );
		const path = decodeURI( window.location.pathname ).replace( /\/+$/, '' );
		return path.startsWith( BOOT.base ) ? path.slice( BOOT.base.length ).replace( /^\/+/, '' ) : '';
	}

	/* ------------------------------------------------------------------ Shell */
	const shell = {};
	function avatar() {
		const initials = String( BOOT.user.name || '?' ).split( /\s+/ ).map( ( w ) => w[ 0 ] ).join( '' ).slice( 0, 2 ).toUpperCase();
		const fb = h( 'span', { class: 'bxc-avatar-fallback', 'aria-hidden': 'true' }, initials );
		if ( ! BOOT.user.avatar ) return fb;
		const img = h( 'img', { src: BOOT.user.avatar, alt: '', width: 30, height: 30 } );
		img.addEventListener( 'error', () => img.replaceWith( fb ) );
		return img;
	}
	function buildShell() {
		const app = document.getElementById( 'bxc-app' );
		clear( app );
		app.removeAttribute( 'aria-busy' );

		if ( BOOT.embed ) {
			// Dentro del escritorio de WordPress: su menú y su barra son la navegación; solo el contenido.
			shell.title = h( 'span', { hidden: true } );
			shell.nav = h( 'nav', { hidden: true } );
			shell.main = h( 'main', { class: 'bxc-main', id: 'bxc-main', tabindex: '-1' } );
			shell.app = app;
			app.appendChild( shell.main );
			document.addEventListener( 'click', ( e ) => {
				const a = e.target.closest( '#bxc-stats-root a[data-route]' );
				if ( ! a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 ) return;
				e.preventDefault();
				navigate( a.getAttribute( 'data-route' ) );
			} );
			window.addEventListener( 'popstate', renderRoute );
			return;
		}

		const nav = h( 'nav', { class: 'bxc-nav', 'aria-label': 'Navegación principal' },
			BOOT.dashboard === false ? null : h( 'a', { class: 'bxc-nav__link', href: routeHref( '' ), 'data-route': '' }, icon( 'home' ), 'Dashboard' ),
			BOOT.nav.map( ( g ) => h( 'div', { class: 'bxc-nav__group' },
				h( 'div', { class: 'bxc-nav__title' }, g.label ),
				g.items.length ? g.items.map( ( it ) => h( 'a', { class: 'bxc-nav__link', href: routeHref( it.route ), 'data-route': it.route }, icon( it.icon ), it.label, it.route === 'notifications' ? ( shell.navBadge = h( 'span', { class: 'bxc-badge bxc-badge--critical', hidden: ! BOOT.unread }, String( BOOT.unread || '' ) ) ) : null ) ) : h( 'div', { class: 'bxc-nav__empty' }, 'Sin aplicaciones activas' )
			) )
		);
		const sidebar = h( 'aside', { class: 'bxc-sidebar', id: 'bxc-sidebar' },
			h( 'a', { class: 'bxc-brand', href: routeHref( '' ) }, h( 'span', { class: 'bxc-brand__mark', 'aria-hidden': 'true' }, 'BXC' ), BOOT.brand ),
			nav,
			h( 'div', { class: 'bxc-sidebar__foot' }, ( BOOT.footer || ( 'Core v' + BOOT.version ) ) )
		);

		const themeBtn = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Cambiar tema', 'data-bxc-tooltip': 'Tema' } );
		const setThemeIcon = () => { clear( themeBtn ).appendChild( icon( resolveTheme( BOOT.user.theme ) === 'dark' ? 'sun' : 'moon' ) ); };
		setThemeIcon();
		themeBtn.addEventListener( 'click', async () => {
			const next = resolveTheme( BOOT.user.theme ) === 'dark' ? 'light' : 'dark';
			BOOT.user.theme = next;
			applyTheme( next );
			setThemeIcon();
			api( 'me/preferences', { method: 'PUT', body: { theme: next } } ).catch( () => {} );
		} );

		shell.bellCount = h( 'span', { class: 'bxc-bell__count', hidden: ! BOOT.unread }, String( BOOT.unread || '' ) );
		const bell = h( 'a', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-bell', href: routeHref( 'notifications' ), 'aria-label': 'Notificaciones', 'data-route': 'notifications' }, icon( 'bell' ), shell.bellCount );

		const menu = h( 'div', { class: 'bxc-menu', hidden: true, role: 'menu' },
			h( 'div', { class: 'bxc-small bxc-muted', style: { padding: '6px 10px' } }, BOOT.user.name ),
			h( 'div', { class: 'bxc-menu__sep' } ),
			h( 'a', { class: 'bxc-menu__item', href: routeHref( 'notifications' ), 'data-route': 'notifications', role: 'menuitem' }, icon( 'bell', 16 ), 'Preferencias de notificación' ),
			BOOT.adminUrl ? h( 'a', { class: 'bxc-menu__item', href: BOOT.adminUrl, role: 'menuitem' }, icon( 'external', 16 ), 'Escritorio WordPress' ) : null,
			h( 'div', { class: 'bxc-menu__sep' } ),
			h( 'a', { class: 'bxc-menu__item bxc-menu__item--danger', href: BOOT.logout, role: 'menuitem' }, icon( 'logout', 16 ), 'Cerrar sesión' )
		);
		const userBtn = h( 'button', { class: 'bxc-user__btn', type: 'button', 'aria-haspopup': 'menu', 'aria-expanded': 'false' }, avatar(), h( 'span', { class: 'bxc-user__name' }, BOOT.user.name ) );
		userBtn.addEventListener( 'click', ( e ) => {
			e.stopPropagation();
			menu.hidden = ! menu.hidden;
			userBtn.setAttribute( 'aria-expanded', String( ! menu.hidden ) );
		} );
		document.addEventListener( 'click', () => { menu.hidden = true; userBtn.setAttribute( 'aria-expanded', 'false' ); } );

		const menuBtn = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-topbar__menu', type: 'button', 'aria-label': 'Abrir menú', 'aria-controls': 'bxc-sidebar' }, icon( 'menu' ) );
		menuBtn.addEventListener( 'click', () => app.classList.toggle( 'is-nav-open' ) );

		shell.title = h( 'div', { class: 'bxc-topbar__title' } );
		shell.main = h( 'main', { class: 'bxc-main', id: 'bxc-main', tabindex: '-1' } );
		const scrim = h( 'div', { class: 'bxc-scrim', onclick: () => app.classList.remove( 'is-nav-open' ) } );

		append( app, [ sidebar, scrim, h( 'div', { class: 'bxc-main-wrap' }, h( 'header', { class: 'bxc-topbar' }, menuBtn, shell.title, themeBtn, bell, h( 'div', { class: 'bxc-user' }, userBtn, menu ) ), shell.main ) ] );
		shell.app = app;
		shell.nav = sidebar;

		// Navegación SPA para enlaces internos.
		document.addEventListener( 'click', ( e ) => {
			const a = e.target.closest( 'a[data-route]' );
			if ( ! a || e.ctrlKey || e.metaKey || e.shiftKey || e.button !== 0 ) return;
			e.preventDefault();
			app.classList.remove( 'is-nav-open' );
			navigate( a.getAttribute( 'data-route' ) );
		} );
		window.addEventListener( 'popstate', renderRoute );
	}

	function setUnread( n ) {
		BOOT.unread = n;
		[ shell.bellCount, shell.navBadge ].forEach( ( el ) => {
			if ( ! el ) return;
			el.textContent = n > 99 ? '99+' : String( n );
			el.hidden = ! n;
		} );
	}
	// Sondeo ligero de notificaciones (solo con pestaña visible).
	setInterval( () => {
		if ( BOOT.embed || document.visibilityState !== 'visible' ) return;
		api( 'notifications', { query: { per_page: 1, unread: 1 }, withHeaders: true } ).then( ( r ) => setUnread( parseInt( r.headers.get( 'X-BXC-Unread' ) || '0', 10 ) ) ).catch( () => {} );
	}, 60000 );

	function pageHead( { title, subtitle, actions, breadcrumb } ) {
		return h( 'div', { class: 'bxc-page-head' },
			h( 'div', null,
				breadcrumb ? h( 'div', { class: 'bxc-breadcrumb' }, breadcrumb.map( ( b, i ) => [ i ? h( 'span', null, '/' ) : null, b.route !== undefined ? h( 'a', { href: routeHref( b.route ), 'data-route': b.route }, b.label ) : h( 'span', null, b.label ) ] ) ) : null,
				h( 'h1', { class: 'bxc-h1' }, title ),
				subtitle ? h( 'p', null, subtitle ) : null
			),
			actions ? h( 'div', { class: 'bxc-btn-group' }, actions ) : null
		);
	}

	function renderRoute() {
		const route = currentRoute();
		if ( typeof currentCleanup === 'function' ) {
			try { currentCleanup(); } catch ( e ) {}
		}
		currentCleanup = null;
		const found = match( route );
		clear( shell.main );
		shell.nav.querySelectorAll( '.bxc-nav__link' ).forEach( ( a ) => {
			const r = a.getAttribute( 'data-route' );
			a.toggleAttribute( 'aria-current', r === route || ( r && route.startsWith( r + '/' ) ) );
			if ( a.hasAttribute( 'aria-current' ) ) a.setAttribute( 'aria-current', 'page' );
		} );
		if ( ! found ) {
			shell.title.textContent = 'No encontrado';
			shell.main.appendChild( h( 'div', { class: 'bxc-empty' }, icon( 'alert', 40 ), h( 'h3', null, 'Página no encontrada' ), h( 'p', null, 'La aplicación no existe o no tiene acceso.' ), h( 'a', { class: 'bxc-btn', href: routeHref( '' ), 'data-route': '' }, 'Volver al dashboard' ) ) );
			return;
		}
		const def = found.view.def;
		const setTitle = ( t ) => {
			shell.title.textContent = t;
			document.title = BOOT.embed ? t + ' ‹ ' + BOOT.brand + ' — WordPress' : t + ' · ' + BOOT.brand;
		};
		setTitle( typeof def.title === 'function' ? def.title( found.params ) : ( def.title || BOOT.brand ) );
		const ctx = { el: shell.main, params: found.params, query: Object.fromEntries( new URLSearchParams( location.search ) ), route, setTitle, onCleanup: ( fn ) => ( currentCleanup = fn ) };
		try {
			const r = def.render( ctx );
			if ( r && r.catch ) r.catch( ( e ) => { errorToast( e ); } );
		} catch ( e ) {
			console.error( e ); // eslint-disable-line no-console
			shell.main.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), 'Error al cargar la vista: ' + e.message ) );
		}
		shell.main.focus( { preventScroll: true } );
		window.scrollTo( 0, 0 );
		emit( 'route', { route, params: found.params } );
	}

	function can( cap ) {
		return ( BOOT.user.caps || [] ).includes( cap );
	}


	/* ------------------------------------------------------------------ Integración entre módulos */
	function moduleActive( id ) {
		return ( BOOT.modules || [] ).some( ( m ) => m.id === id );
	}

	/** Selector genérico de registros de un módulo (p. ej. campañas) usando /{base}/items. */
	function recordPicker( { module, base, name, value = 0, label, emptyLabel = '— Ninguno —', titleKey = 'name' } ) {
		if ( ! moduleActive( module ) ) {
			return h( 'input', { type: 'hidden', name, value: value || '' } );
		}
		const select = h( 'select', { class: 'bxc-select', name } );
		const search = h( 'input', { class: 'bxc-input', type: 'search', placeholder: 'Buscar…', 'aria-label': 'Buscar ' + label } );
		async function load( q ) {
			try {
				const res = await api( ( base || module ) + '/items', { query: { search: q, per_page: 30, orderby: 'title', order: 'asc' } } );
				const cur = select.value || String( value || '' );
				clear( select ).appendChild( h( 'option', { value: '' }, emptyLabel ) );
				res.items.forEach( ( it ) => select.appendChild( h( 'option', { value: it.id, selected: String( it.id ) === cur }, it[ titleKey ] ) ) );
				if ( value && ! q && ! res.items.some( ( it ) => String( it.id ) === String( value ) ) ) {
					const it = await api( ( base || module ) + '/items/' + value ).catch( () => null );
					if ( it ) select.appendChild( h( 'option', { value: it.id, selected: true }, it[ titleKey ] ) );
				}
			} catch ( e ) {
				errorToast( e );
			}
		}
		search.addEventListener( 'input', debounce( () => load( search.value ), 300 ) );
		load( '' );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), h( 'div', { class: 'bxc-stack', style: { gap: '6px' } }, search, select ) );
	}

	/** Acciones que otros módulos aportan a la ficha de un registro (p. ej. "Crear tarea"). */
	const recordActions = [];
	function registerRecordAction( fn ) {
		recordActions.push( fn );
	}
	function renderRecordActions( module, record ) {
		return recordActions.map( ( fn ) => {
			try {
				return fn( module, record );
			} catch ( e ) {
				return null;
			}
		} ).filter( Boolean );
	}

	/** Selector de recurso: lo provee ASSETS si está activo; si no, pide una URL. Devuelve {url, asset_id, alt}. */
	let assetPickerImpl = null;
	function setAssetPicker( fn ) {
		assetPickerImpl = fn;
	}
	function pickAsset( opts = {} ) {
		if ( assetPickerImpl ) return assetPickerImpl( opts );
		return new Promise( ( resolve ) => {
			const input = h( 'input', { class: 'bxc-input', type: 'url', placeholder: 'https://…' } );
			const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Usar URL' );
			const m = modal( { title: 'Seleccionar recurso', body: h( 'div', { class: 'bxc-stack' }, h( 'p', { class: 'bxc-muted', style: { margin: 0 } }, 'Active BXC ASSETS para elegir desde la biblioteca. Mientras tanto, indique una URL pública.' ), input ), actions: [ ok ], onClose: () => resolve( null ) } );
			ok.onclick = () => {
				const u = input.value.trim();
				m.close();
				resolve( u ? { url: u, asset_id: 0 } : null );
			};
		} );
	}

	/** Panel de enlace público (generar, copiar, rotar, revocar). */
	function publicLinkPanel( { base, record, onChange, label = 'Enlace público' } ) {
		const wrap = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		function render( rec ) {
			clear( wrap );
			wrap.appendChild( h( 'div', { class: 'bxc-label' }, label ) );
			if ( rec.public_url ) {
				const input = h( 'input', { class: 'bxc-input', readonly: true, value: rec.public_url, 'aria-label': label } );
				wrap.append(
					h( 'div', { class: 'bxc-copy-field' }, input, h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--icon', type: 'button', 'aria-label': 'Copiar', onclick: () => copy( rec.public_url ) }, icon( 'copy', 16 ) ), h( 'a', { class: 'bxc-btn bxc-btn--secondary bxc-btn--icon', href: rec.public_url, target: '_blank', rel: 'noopener', 'aria-label': 'Abrir' }, icon( 'external', 16 ) ) ),
					h( 'div', { class: 'bxc-btn-group' },
						h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => act( 'POST', '¿Generar un enlace nuevo? El enlace actual dejará de funcionar.' ) }, icon( 'refresh', 14 ), 'Regenerar' ),
						h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => act( 'DELETE', '¿Revocar el enlace público? Dejará de funcionar inmediatamente.' ) }, icon( 'x', 14 ), 'Revocar' )
					)
				);
			} else {
				wrap.append( h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Sin enlace público. Se genera con un identificador aleatorio y revocable.' ), h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', style: { alignSelf: 'flex-start' }, onclick: () => act( 'POST' ) }, icon( 'link', 14 ), 'Generar enlace público' ) );
			}
		}
		async function act( method, question ) {
			if ( question && ! await confirmDialog( { title: label, message: question, confirmLabel: 'Continuar', danger: method === 'DELETE' } ) ) return;
			try {
				const rec = await api( base + '/items/' + record.id + '/public', { method } );
				record = rec;
				render( rec );
				if ( onChange ) onChange( rec );
			} catch ( e ) {
				errorToast( e );
			}
		}
		render( record );
		return wrap;
	}

	/** Historial de modificaciones de un registro. */
	function historyList( base, id ) {
		return dataList( {
			endpoint: base + '/items/' + id + '/history', search: false, perPage: 10,
			columns: [
				{ key: 'created_at', label: 'Fecha', render: ( r ) => fmt.datetime( r.created_at ) },
				{ key: 'user', label: 'Usuario' },
				{ key: 'message', label: 'Cambio' },
			],
			empty: { icon: 'shield', title: 'Sin historial' },
		} );
	}

	/** Botón estándar de eliminar registro con confirmación. */
	function deleteButton( { base, id, title, after, danger = true } ) {
		return h( 'button', { class: 'bxc-btn bxc-btn--danger', type: 'button', onclick: async () => {
			if ( ! await confirmDialog( { title: 'Eliminar', message: '¿Eliminar "' + title + '" definitivamente? Se eliminarán sus relaciones. Esta acción no se puede deshacer.', confirmLabel: 'Eliminar', danger } ) ) return;
			try {
				await api( base + '/items/' + id, { method: 'DELETE' } );
				toast( 'Eliminado.', 'success' );
				if ( after ) after();
			} catch ( e ) {
				errorToast( e );
			}
		} }, icon( 'trash', 16 ), 'Eliminar' );
	}


	/** Calendario mensual. load(year, month0) → Promise<[{date:'YYYY-MM-DD', end?:'YYYY-MM-DD', title, color, route}]> */
	function calendar( { load, start = new Date() } ) {
		let y = start.getFullYear(), m = start.getMonth();
		const title = h( 'strong', { class: 'bxc-h3' } );
		const grid = h( 'div', { class: 'bxc-cal' } );
		const prev = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Mes anterior' }, icon( 'chevron-left' ) );
		const next = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Mes siguiente' }, icon( 'chevron-right' ) );
		const today = h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button' }, 'Hoy' );
		const root = h( 'div', { class: 'bxc-card bxc-stack' }, h( 'div', { class: 'bxc-row bxc-between' }, title, h( 'div', { class: 'bxc-btn-group' }, prev, today, next ) ), grid );
		const pad = ( n ) => String( n ).padStart( 2, '0' );
		async function render() {
			title.textContent = new Date( y, m, 1 ).toLocaleDateString( undefined, { month: 'long', year: 'numeric' } );
			clear( grid );
			[ 'Lun', 'Mar', 'Mié', 'Jue', 'Vie', 'Sáb', 'Dom' ].forEach( ( d ) => grid.appendChild( h( 'div', { class: 'bxc-cal__dow' }, d ) ) );
			let events = [];
			try { events = await load( y, m ); } catch ( e ) { errorToast( e ); }
			const first = ( new Date( y, m, 1 ).getDay() + 6 ) % 7;
			const days = new Date( y, m + 1, 0 ).getDate();
			const todayStr = new Date().toISOString().slice( 0, 10 );
			for ( let i = 0; i < first; i++ ) grid.appendChild( h( 'div', { class: 'bxc-cal__day is-empty' } ) );
			for ( let d = 1; d <= days; d++ ) {
				const ds = `${ y }-${ pad( m + 1 ) }-${ pad( d ) }`;
				const evs = events.filter( ( e ) => ( e.end ? ( ds >= e.date.slice( 0, 10 ) && ds <= e.end.slice( 0, 10 ) ) : e.date.slice( 0, 10 ) === ds ) );
				grid.appendChild( h( 'div', { class: 'bxc-cal__day' + ( ds === todayStr ? ' is-today' : '' ) },
					h( 'span', { class: 'bxc-cal__num' }, d ),
					evs.slice( 0, 4 ).map( ( e ) => e.route ? h( 'a', { class: 'bxc-cal__ev', href: routeHref( e.route ), 'data-route': e.route, style: { borderLeftColor: e.color || 'var(--bxc-primary)' }, title: e.title }, e.title ) : h( 'span', { class: 'bxc-cal__ev', style: { borderLeftColor: e.color || 'var(--bxc-primary)' }, title: e.title }, e.title ) ),
					evs.length > 4 ? h( 'span', { class: 'bxc-small bxc-muted' }, '+' + ( evs.length - 4 ) ) : null
				) );
			}
		}
		prev.onclick = () => { m--; if ( m < 0 ) { m = 11; y--; } render(); };
		next.onclick = () => { m++; if ( m > 11 ) { m = 0; y++; } render(); };
		today.onclick = () => { const t = new Date(); y = t.getFullYear(); m = t.getMonth(); render(); };
		render();
		root.reload = render;
		return root;
	}

	/**
	 * Editor UTM reutilizable (URL, QR, EMMS…): campos UTM, parámetros personalizados, herencia de campaña
	 * y vista previa en vivo vía /utm/compose.
	 * opts: { url, utm, custom, inherit, campaignId, showUrl=true, urlLabel, onChange(state) }
	 * Devuelve un elemento con .getValue() → { url, utm, custom, inherit } y .setCampaign(id).
	 */
	function utmEditor( opts = {} ) {
		const KEYS = [ [ 'utm_source', 'Fuente', 'newsletter, qr, google' ], [ 'utm_medium', 'Medio', 'email, print, cpc' ], [ 'utm_campaign', 'Campaña', 'lanzamiento_verano' ], [ 'utm_term', 'Término', '' ], [ 'utm_content', 'Contenido', 'banner_a' ] ];
		const state = { url: opts.url || '', utm: Object.assign( {}, opts.utm || {} ), custom: ( opts.custom || [] ).slice(), inherit: opts.inherit !== false, campaignId: opts.campaignId || 0 };
		const urlIn = h( 'input', { class: 'bxc-input', type: 'url', value: state.url, placeholder: 'https://sitio.com/landing', 'aria-label': opts.urlLabel || 'URL de destino' } );
		const inputs = {};
		const grid = h( 'div', { class: 'bxc-form-grid' } );
		KEYS.forEach( ( [ k, l, ph ] ) => {
			inputs[ k ] = h( 'input', { class: 'bxc-input', value: state.utm[ k ] || '', placeholder: ph, 'aria-label': l + ' (' + k + ')' } );
			grid.appendChild( h( 'div', { class: 'bxc-field' }, h( 'label', { class: 'bxc-label' }, l, ' ', h( 'span', { class: 'bxc-muted bxc-mono', style: { fontWeight: 400 } }, k ) ), inputs[ k ] ) );
		} );
		const inheritChk = h( 'input', { type: 'checkbox', checked: state.inherit || null } );
		const inheritRow = h( 'label', { class: 'bxc-check', hidden: ! moduleActive( 'campaigns' ) }, inheritChk, 'Heredar UTM de la campaña (los campos propios tienen prioridad)' );
		const customWrap = h( 'div', { class: 'bxc-stack', style: { gap: '6px' } } );
		const addCustom = ( row = { key: '', value: '' } ) => {
			const r = h( 'div', { class: 'bxc-row', style: { flexWrap: 'nowrap' } }, h( 'input', { class: 'bxc-input', placeholder: 'parámetro', value: row.key, 'data-c': 'key', 'aria-label': 'Nombre del parámetro' } ), h( 'input', { class: 'bxc-input', placeholder: 'valor', value: row.value, 'data-c': 'value', 'aria-label': 'Valor' } ), h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Quitar parámetro', onclick: () => { r.remove(); changed(); } }, icon( 'x', 16 ) ) );
			customWrap.appendChild( r );
		};
		state.custom.forEach( addCustom );
		const out = h( 'input', { class: 'bxc-input bxc-mono', readonly: true, 'aria-label': 'URL resultante', placeholder: 'La URL resultante aparecerá aquí' } );
		const copyBtn = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', disabled: true, onclick: () => copy( out.value ) }, icon( 'copy', 16 ), 'Copiar' );
		const msgs = h( 'div', { class: 'bxc-stack', style: { gap: '6px' } } );
		const root = h( 'div', { class: 'bxc-stack' },
			opts.showUrl === false ? null : h( 'div', { class: 'bxc-field' }, h( 'label', { class: 'bxc-label' }, opts.urlLabel || 'URL de destino', h( 'span', { class: 'bxc-req' }, ' *' ) ), urlIn ),
			inheritRow, grid,
			h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Parámetros personalizados' ), customWrap, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', style: { alignSelf: 'flex-start' }, onclick: () => addCustom() }, icon( 'plus', 14 ), 'Agregar parámetro' ) ),
			h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'URL resultante' ), h( 'div', { class: 'bxc-copy-field' }, out, copyBtn ) ), msgs );
		function read() {
			state.url = urlIn.value.trim();
			KEYS.forEach( ( [ k ] ) => { state.utm[ k ] = inputs[ k ].value.trim(); } );
			state.inherit = inheritChk.checked;
			state.custom = [ ...customWrap.children ].map( ( r ) => ( { key: r.querySelector( '[data-c=key]' ).value.trim(), value: r.querySelector( '[data-c=value]' ).value.trim() } ) ).filter( ( x ) => x.key && x.value );
		}
		let seq = 0;
		async function preview() {
			const id = ++seq;
			read();
			if ( ! state.url ) { out.value = ''; copyBtn.disabled = true; clear( msgs ); return; }
			try {
				const r = await api( 'utm/compose', { method: 'POST', body: { url: state.url, utm: state.utm, custom: state.custom, campaign_id: state.campaignId, inherit: state.inherit } } );
				if ( id !== seq ) return;
				out.value = r.url;
				copyBtn.disabled = false;
				KEYS.forEach( ( [ k ] ) => { inputs[ k ].placeholder = r.inherited[ k ] ? 'Heredado: ' + r.inherited[ k ] : ( KEYS.find( ( x ) => x[ 0 ] === k )[ 2 ] ); } );
				clear( msgs );
				if ( r.warnings.length ) msgs.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), h( 'ul', { style: { margin: 0, paddingLeft: '18px' } }, r.warnings.map( ( w ) => h( 'li', null, w ) ) ) ) );
				else msgs.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--success' }, icon( 'check' ), 'URL válida.' ) );
				state.final = r.url;
			} catch ( e ) {
				if ( id !== seq ) return;
				out.value = '';
				copyBtn.disabled = true;
				state.final = '';
				clear( msgs ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
			}
			if ( opts.onChange ) opts.onChange( Object.assign( {}, state ) );
		}
		const changed = debounce( preview, 300 );
		root.addEventListener( 'input', changed );
		root.addEventListener( 'change', changed );
		root.getValue = () => { read(); return { url: state.url, utm: Object.fromEntries( Object.entries( state.utm ).filter( ( [ , v ] ) => v ) ), custom: state.custom, inherit: state.inherit }; };
		root.setCampaign = ( id ) => { state.campaignId = Number( id ) || 0; preview(); };
		root.setUrl = ( u ) => { urlIn.value = u || ''; preview(); };
		preview();
		return root;
	}

	/** Línea de tiempo vertical: items [{date, title, type, route, future}] */
	function timeline( items ) {
		if ( ! items.length ) return h( 'p', { class: 'bxc-muted' }, 'Sin actividad registrada.' );
		const colors = { milestone: 'var(--bxc-chart-4)', change: 'var(--bxc-neutral)', resource: 'var(--bxc-chart-2)', task: 'var(--bxc-chart-3)', result: 'var(--bxc-success)' };
		return h( 'ol', { class: 'bxc-timeline' }, items.map( ( it ) => h( 'li', { class: 'bxc-timeline__item' + ( it.future ? ' is-future' : '' ) },
			h( 'span', { class: 'bxc-timeline__dot', style: { background: colors[ it.type ] || 'var(--bxc-primary)' } } ),
			h( 'div', null, h( 'div', { class: 'bxc-small bxc-muted' }, it.date.length > 10 ? fmt.datetime( it.date ) : fmt.date( it.date + 'T12:00:00Z' ) ), it.route ? h( 'a', { href: routeHref( it.route ), 'data-route': it.route }, it.title ) : h( 'span', null, it.title ) )
		) ) );
	}

	/* ------------------------------------------------------------------ API pública */
	window.BXC = {
		boot: BOOT, h, append, clear, icon, debounce, fmt, api, ApiError, on, emit, toast, errorToast, modal, confirm: confirmDialog,
		field, formData, withLoading, copy, download, restUrl, clientPicker, team, userPicker, upload, dropzone, dropdown, tabs, pagination, dataList, barsChart, lineChart, statusBadge,
		registerView, navigate, routeHref, qs, pageHead, setUnread, can, applyTheme,
		calendar, timeline, utmEditor, moduleActive, recordPicker, registerRecordAction, renderRecordActions, setAssetPicker, pickAsset, publicLinkPanel, historyList, deleteButton,
		modules: BOOT.modules || [],
	};

	document.addEventListener( 'DOMContentLoaded', () => {
		applyTheme( BOOT.user.theme );
		buildShell();
		renderRoute();
	} );
}() );
