/*
 * BXC Agency STATS — biblioteca de interfaz (panel de métricas, eventos, embudos, leads, informes y envíos).
 *
 * window.BXCStatsUI.mount( B, opts ) registra las vistas en el framework BXC del Core (o su copia en
 * assets/app en modo independiente). STATS la monta con sus rutas locales («stats/…»); DATA-VIEWER la monta
 * en modo remoto («dataviewer/:site/stats/…») para ver, en solo lectura, el STATS de los sitios conectados.
 *
 * opts: {
 *   pattern: prefijo de registro de vistas (por defecto «stats»),
 *   remote:  true = solo lectura (sin ajustes, edición, envíos ni cambios en leads),
 *   bind( params ) → { route, api }: prefijos de ruta y de API para la vista que se va a pintar,
 *   crumbs( title, meta ) → migas de pan adicionales (modo remoto).
 * }
 * Este archivo se distribuye también dentro de DATA-VIEWER (copia sincronizada; ver tools/sync-stats-ui.sh).
 */
( function () {
	'use strict';
	if ( window.BXCStatsUI ) return;
	window.BXCStatsUI = { version: '2.2.0', mount };

function mount( B, opts ) {
	if ( ! B ) return;
	const o = Object.assign( { pattern: 'stats', remote: false, bind: null, crumbs: null }, opts || {} );
	const { h, icon, api, fmt } = B;
	let RB = 'stats', AB = 'stats';
	const R = ( s ) => RB + ( s ? '/' + s : '' );
	const A = ( s ) => AB + ( s ? '/' + s : '' );
	const METAS = {};
	let META = null;
	const meta = async () => ( META = METAS[ AB ] = METAS[ AB ] || await api( A( 'meta' ) ) );
	/** Registro de vista: fija los prefijos (sitio) antes de pintar. */
	function view( suffix, def ) {
		B.registerView( o.pattern + ( suffix ? '/' + suffix : '' ), Object.assign( {}, def, { render( ctx ) {
			const b = o.bind ? o.bind( ctx.params || {} ) : null;
			RB = b ? b.route : 'stats';
			AB = b ? b.api : 'stats';
			META = METAS[ AB ] || null;
			return def.render( ctx );
		} } ) );
	}
	const SVG = 'http://www.w3.org/2000/svg';

	/* ------------------------------------------------------------------ Formato */
	const num = ( v ) => ( v === null || v === undefined ? '—' : Number( v ).toLocaleString() );
	const dec = ( v, d = 1 ) => ( v === null || v === undefined ? '—' : Number( v ).toLocaleString( undefined, { minimumFractionDigits: d, maximumFractionDigits: d } ) );
	const pct = ( v ) => ( v === null || v === undefined ? '—' : dec( v, 1 ) + ' %' );
	const secs = ( v ) => { if ( v === null || v === undefined ) return '—'; const s = Math.round( v ); return s >= 60 ? Math.floor( s / 60 ) + ' min ' + ( s % 60 ) + ' s' : s + ' s'; };
	const money = ( v ) => ( v === null || v === undefined ? '—' : ( META ? META.currency + ' ' : '' ) + Number( v ).toLocaleString( undefined, { maximumFractionDigits: META && META.currency === 'CLP' ? 0 : 2 } ) );
	const FMT = { int: num, float: ( v ) => dec( v, 1 ), pct, seconds: secs, money, text: ( v ) => ( v === '' || v === null || v === undefined ? '—' : String( v ) ) };
	const KPIS = [
		[ 'sessions', 'Sesiones', 'int' ], [ 'visitors', 'Visitantes', 'int' ], [ 'pageviews', 'Páginas vistas', 'int' ], [ 'pps', 'Páginas / sesión', 'float' ],
		[ 'avg_engaged', 'Interacción media', 'seconds' ], [ 'bounce_rate', 'Rebote', 'pct', true ], [ 'events', 'Eventos', 'int' ], [ 'conversions', 'Conversiones', 'int' ],
		[ 'conv_rate', 'Tasa de conversión', 'pct' ], [ 'value', 'Valor', 'money' ],
	];

	/* ------------------------------------------------------------------ Estado (período y segmento en la URL) */
	const FKEYS = [ 'channel', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'referrer', 'device', 'browser', 'os', 'country', 'lang', 'entry', 'path', 'event', 'converted', 'new_returning' ];
	const FLABEL = { channel: 'Canal', utm_source: 'Fuente', utm_medium: 'Medio', utm_campaign: 'Campaña', utm_term: 'Término', utm_content: 'Contenido', referrer: 'Referencia', device: 'Dispositivo', browser: 'Navegador', os: 'Sistema', country: 'País', lang: 'Idioma', entry: 'Página de entrada', path: 'Página vista (* = prefijo)', event: 'Evento', converted: 'Con conversión', new_returning: 'Nuevos / recurrentes' };
	const DIM2FILTER = { channel: 'channel', campaign: 'utm_campaign', term: 'utm_term', content: 'utm_content', referrer: 'referrer', device: 'device', browser: 'browser', os: 'os', country: 'country', lang: 'lang', entry: 'entry', page: 'path', event: 'event', new_returning: 'new_returning' };
	function state() {
		const q = Object.fromEntries( new URLSearchParams( location.search ) );
		let saved = {};
		try { saved = JSON.parse( sessionStorage.getItem( 'bxc_stats_period' ) || '{}' ); } catch ( e ) { saved = {}; }
		const st = { preset: q.preset || saved.preset || 'last_30', from: q.from || saved.from || '', to: q.to || saved.to || '', compare: q.compare || saved.compare || 'previous', filters: {} };
		FKEYS.forEach( ( k ) => { if ( q[ k ] ) st.filters[ k ] = q[ k ]; } );
		return st;
	}
	function query( st, extra = {} ) {
		return Object.assign( { preset: st.preset, from: st.preset === 'custom' ? st.from : '', to: st.preset === 'custom' ? st.to : '', compare: st.compare }, st.filters, extra );
	}
	function go( route, st ) {
		try { sessionStorage.setItem( 'bxc_stats_period', JSON.stringify( { preset: st.preset, from: st.from, to: st.to, compare: st.compare } ) ); } catch ( e ) {}
		const qs = new URLSearchParams( Object.entries( query( st ) ).filter( ( [ , v ] ) => v !== '' && v !== undefined && v !== null ) ).toString();
		B.navigate( route + ( qs ? '?' + qs : '' ), { replace: true } );
	}
	const withFilter = ( route, st, k, v ) => { const n = JSON.parse( JSON.stringify( st ) ); n.filters[ k ] = v; go( route, n ); };

	/* ------------------------------------------------------------------ Navegación del módulo */
	const TABS = [
		[ '', 'Resumen', 'home' ], [ 'acquisition', 'Adquisición', 'megaphone' ], [ 'behavior', 'Comportamiento', 'layers' ], [ 'audience', 'Audiencia', 'users' ],
		[ 'events', 'Eventos', 'flag' ], [ 'funnels', 'Embudos', 'filter' ], [ 'realtime', 'Tiempo real', 'activity' ], [ 'explore', 'Registros', 'list' ],
		[ 'leads', 'Leads', 'user', 'leads' ], [ 'reports', 'Informes', 'report' ], [ 'schedules', 'Envíos', 'mail', 'schedules' ], [ 'settings', 'Ajustes', 'settings', 'edit' ],
		[ 'activity', 'Actividad', 'shield', 'edit', 'standalone' ],
	];
	function subnav( route ) {
		return h( 'nav', { class: 'bxc-st-tabs', 'aria-label': 'Secciones de estadísticas' }, TABS.filter( ( t ) => ( ! t[ 3 ] || ( META && ( t[ 3 ] === 'schedules' ? META.caps.reports || o.remote : META.caps[ t[ 3 ] ] ) ) ) && ( t[ 4 ] !== 'standalone' || ( META && ! META.core && ! o.remote ) ) ).map( ( [ suf, l, ic ] ) => {
			const r = R( suf );
			const qs = B.qs ? B.qs() : location.search; // Sin los parámetros de enrutado del escritorio (page, r).
			return h( 'a', { class: 'bxc-st-tab', href: B.routeHref( r + qs ), 'data-route': r + qs, 'aria-current': r === route ? 'page' : null }, icon( ic, 15 ), l );
		} ) );
	}

	/** Barra de período, comparación, segmento y exportación. */
	function toolbar( route, st, { exportable = true, compare = true, period = true } = {} ) {
		const wrap = h( 'div', { class: 'bxc-st-toolbar bxc-card' } );
		if ( period ) {
			const sel = h( 'select', { class: 'bxc-select', 'aria-label': 'Período' }, META.presets.map( ( p ) => h( 'option', { value: p.value, selected: p.value === st.preset }, p.label ) ) );
			const from = h( 'input', { class: 'bxc-input', type: 'date', value: st.from, 'aria-label': 'Desde', hidden: st.preset !== 'custom' } );
			const to = h( 'input', { class: 'bxc-input', type: 'date', value: st.to, 'aria-label': 'Hasta', hidden: st.preset !== 'custom' } );
			sel.addEventListener( 'change', () => {
				const custom = sel.value === 'custom';
				from.hidden = to.hidden = ! custom;
				if ( ! custom ) go( route, Object.assign( {}, st, { preset: sel.value } ) );
			} );
			const apply = () => from.value && to.value && go( route, Object.assign( {}, st, { preset: 'custom', from: from.value, to: to.value } ) );
			from.addEventListener( 'change', apply );
			to.addEventListener( 'change', apply );
			wrap.append( h( 'div', { class: 'bxc-st-toolbar__group' }, icon( 'calendar', 16 ), sel, from, to ) );
			if ( compare ) {
				const cmp = h( 'select', { class: 'bxc-select', 'aria-label': 'Comparación' }, META.compare.map( ( p ) => h( 'option', { value: p.value, selected: p.value === st.compare }, p.label ) ) );
				cmp.addEventListener( 'change', () => go( route, Object.assign( {}, st, { compare: cmp.value } ) ) );
				wrap.append( cmp );
			}
		}
		const chips = h( 'div', { class: 'bxc-st-chips' } );
		Object.entries( st.filters ).forEach( ( [ k, v ] ) => {
			const label = k === 'channel' ? ( META.channels.find( ( c ) => c.value === v ) || { label: v } ).label : k === 'event' ? ( META.events.find( ( c ) => c.value === v ) || { label: v } ).label : k === 'converted' ? 'sí' : v;
			chips.append( h( 'span', { class: 'bxc-st-chip' }, h( 'span', { class: 'bxc-muted' }, FLABEL[ k ] + ':' ), ' ', label, h( 'button', { type: 'button', class: 'bxc-st-chip__x', 'aria-label': 'Quitar filtro ' + FLABEL[ k ], onclick: () => { const n = JSON.parse( JSON.stringify( st ) ); delete n.filters[ k ]; go( route, n ); } }, icon( 'x', 12 ) ) ) );
		} );
		const addBtn = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => filterModal( route, st ) }, icon( 'filter', 15 ), 'Segmentar' );
		wrap.append( h( 'div', { class: 'bxc-st-toolbar__group bxc-grow' }, chips, addBtn ) );
		if ( exportable && META.caps.export ) {
			const dl = ( format ) => { window.location.href = B.restUrl( A( 'export' ), query( st, { dataset: 'report', format } ) ); };
			wrap.append( B.dropdown( { label: 'Exportar', iconName: 'download', items: [
				{ label: 'Informe completo · CSV', icon: 'file', onClick: () => dl( 'csv' ) },
				META.xlsx ? { label: 'Informe completo · Excel', icon: 'file', onClick: () => dl( 'xlsx' ) } : null,
				META.pdf ? { label: 'Informe completo · PDF', icon: 'report', onClick: () => dl( 'pdf' ) } : null,
			] } ) );
		}
		return wrap;
	}

	function filterModal( route, st ) {
		const key = h( 'select', { class: 'bxc-select', name: 'k' }, FKEYS.map( ( k ) => h( 'option', { value: k }, FLABEL[ k ] ) ) );
		const valWrap = h( 'div' );
		const renderVal = () => {
			B.clear( valWrap );
			const k = key.value;
			if ( k === 'channel' ) valWrap.append( h( 'select', { class: 'bxc-select', name: 'v' }, META.channels.map( ( c ) => h( 'option', { value: c.value }, c.label ) ) ) );
			else if ( k === 'device' ) valWrap.append( h( 'select', { class: 'bxc-select', name: 'v' }, META.devices.map( ( c ) => h( 'option', { value: c.value }, c.label ) ) ) );
			else if ( k === 'event' ) valWrap.append( h( 'select', { class: 'bxc-select', name: 'v' }, META.events.map( ( c ) => h( 'option', { value: c.value }, c.label ) ) ) );
			else if ( k === 'converted' ) valWrap.append( h( 'input', { type: 'hidden', name: 'v', value: '1' } ), h( 'p', { class: 'bxc-muted' }, 'Solo sesiones con al menos una conversión.' ) );
			else if ( k === 'new_returning' ) valWrap.append( h( 'select', { class: 'bxc-select', name: 'v' }, h( 'option', { value: 'new' }, 'Nuevos' ), h( 'option', { value: 'returning' }, 'Recurrentes' ) ) );
			else valWrap.append( h( 'input', { class: 'bxc-input', name: 'v', placeholder: k === 'path' ? '/servicios/*' : 'Valor exacto' } ) );
		};
		key.addEventListener( 'change', renderVal );
		renderVal();
		const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Aplicar' );
		const m = B.modal( { title: 'Segmentar datos', body: h( 'div', { class: 'bxc-stack' }, h( 'div', { class: 'bxc-field' }, h( 'label', { class: 'bxc-label' }, 'Dimensión' ), key ), h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Valor' ), valWrap ) ), actions: [ ok ] } );
		ok.addEventListener( 'click', () => {
			const v = valWrap.querySelector( '[name="v"]' );
			if ( ! v || ! v.value ) return B.toast( 'Indique un valor.', 'warning' );
			m.close();
			withFilter( route, st, key.value, v.value );
		} );
	}

	/* ------------------------------------------------------------------ Componentes */
	function kpiTile( k, ov ) {
		const [ key, label, f, inverse ] = k;
		const v = ov.current[ key ];
		const d = ov.delta ? ov.delta[ key ] : null;
		const good = d === null || d === undefined ? null : ( d >= 0 ) !== !! inverse;
		return h( 'div', { class: 'bxc-card bxc-st-kpi' },
			h( 'div', { class: 'bxc-stat__label' }, label ),
			h( 'div', { class: 'bxc-stat__value' }, FMT[ f ]( v ) ),
			d === null || d === undefined ? h( 'div', { class: 'bxc-st-delta bxc-muted' }, ov.previous ? 'Sin datos previos' : ' ' ) : h( 'div', { class: 'bxc-st-delta ' + ( good ? 'is-up' : 'is-down' ) }, ( d > 0 ? '▲ +' : d < 0 ? '▼ ' : '' ) + dec( d, 1 ) + ' %', h( 'span', { class: 'bxc-muted' }, ' vs ' + FMT[ f ]( ov.previous ? ov.previous[ key ] : null ) ) )
		);
	}

	/** Gráfico de evolución con comparación (línea discontinua) y tooltip. */
	function trendChart( points, prev, metric, { height = 220 } = {} ) {
		const w = 1000, padL = 44, padB = 22, top = 10;
		if ( ! points.length ) return h( 'div', { class: 'bxc-empty' }, 'Sin datos' );
		const vals = points.map( ( p ) => p[ metric ] || 0 ).concat( ( prev || [] ).map( ( p ) => p[ metric ] || 0 ) );
		const max = Math.max( 1, ...vals ) * 1.1;
		const x = ( i ) => padL + ( w - padL - 6 ) * ( points.length === 1 ? 0.5 : i / ( points.length - 1 ) );
		const y = ( v ) => top + ( height - top - padB ) * ( 1 - v / max );
		const el = ( tag, a ) => { const e = document.createElementNS( SVG, tag ); Object.entries( a ).forEach( ( [ k, v ] ) => e.setAttribute( k, v ) ); return e; };
		const s = el( 'svg', { viewBox: `0 0 ${ w } ${ height }`, class: 'bxc-st-chart', role: 'img', 'aria-label': 'Evolución' } );
		for ( let i = 0; i <= 4; i++ ) {
			const yy = top + ( height - top - padB ) * i / 4;
			s.appendChild( el( 'line', { x1: padL, x2: w, y1: yy, y2: yy, class: 'bxc-chart-grid' } ) );
			const t = el( 'text', { x: padL - 6, y: yy + 4, class: 'bxc-chart-label', 'text-anchor': 'end' } );
			t.textContent = Math.round( max * ( 4 - i ) / 4 ).toLocaleString();
			s.appendChild( t );
		}
		const path = ( arr ) => arr.map( ( p, i ) => ( i ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ',' + y( p[ metric ] || 0 ).toFixed( 1 ) ).join( '' );
		if ( prev && prev.length ) s.appendChild( el( 'path', { d: path( prev.slice( 0, points.length ) ), class: 'bxc-st-line bxc-st-line--prev' } ) );
		const d = path( points );
		s.appendChild( el( 'path', { d: d + `L${ x( points.length - 1 ) },${ height - padB }L${ x( 0 ) },${ height - padB }Z`, class: 'bxc-st-area' } ) );
		s.appendChild( el( 'path', { d, class: 'bxc-st-line' } ) );
		[ 0, Math.floor( ( points.length - 1 ) / 2 ), points.length - 1 ].filter( ( v, i, a ) => a.indexOf( v ) === i ).forEach( ( i ) => {
			const t = el( 'text', { x: x( i ), y: height - 6, class: 'bxc-chart-label', 'text-anchor': i === 0 ? 'start' : i === points.length - 1 ? 'end' : 'middle' } );
			t.textContent = points[ i ].x.length > 10 ? points[ i ].x.slice( 5 ) : fmt.date( points[ i ].x + 'T12:00:00Z' );
			s.appendChild( t );
		} );
		if ( points.length <= 400 ) {
			points.forEach( ( p, i ) => {
				const c = el( 'circle', { cx: x( i ), cy: y( p[ metric ] || 0 ), r: points.length > 60 ? 2 : 3.5, class: 'bxc-st-pt' } );
				const tt = el( 'title', {} );
				tt.textContent = p.x + ' · ' + num( p[ metric ] ) + ( prev && prev[ i ] ? ' (anterior: ' + num( prev[ i ][ metric ] ) + ')' : '' );
				c.appendChild( tt );
				s.appendChild( c );
			} );
		}
		return h( 'div', { class: 'bxc-st-chartwrap' }, s );
	}

	function card( title, body, actions ) {
		return h( 'section', { class: 'bxc-card bxc-st-card' }, h( 'div', { class: 'bxc-card__head bxc-between' }, h( 'h2', { class: 'bxc-h3' }, title ), actions || null ), body );
	}
	const loading = () => h( 'div', { class: 'bxc-stack', style: { padding: '8px 0' } }, [ 1, 2, 3, 4 ].map( () => h( 'div', { class: 'bxc-skeleton', style: { height: '16px' } } ) ) );
	const note = ( t ) => ( t ? h( 'p', { class: 'bxc-help bxc-st-note' }, icon( 'info', 14 ), ' ', t ) : null );

	/** Tarjeta de desglose: tabla compacta con barra de proporción; clic = segmentar. */
	function breakdownCard( route, st, { title, dim, metric = 'sessions', limit = 8, columns, bars = false } ) {
		const body = h( 'div', null, loading() );
		const all = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => breakdownModal( route, st, title, dim, columns ) }, 'Ver todo' );
		const c = card( title, body, all );
		api( A( 'breakdown' ), { query: query( st, { dim, per_page: limit, orderby: metric } ) } ).then( ( res ) => {
			B.clear( body );
			if ( ! res.items.length ) {
				body.append( h( 'div', { class: 'bxc-empty bxc-st-empty' }, h( 'p', null, res.note || 'Sin datos en el período.' ) ) );
				return;
			}
			const total = res.items.reduce( ( a, r ) => a + ( r[ metric ] || 0 ), 0 ) || 1;
			const max = Math.max( 1, ...res.items.map( ( r ) => r[ metric ] || 0 ) );
			if ( bars ) {
				body.append( B.barsChart( res.items.map( ( r ) => ( { label: r.label, value: r[ metric ] } ) ) ) );
			} else {
				const cols = columns || [ [ metric, metric === 'pageviews' ? 'Vistas' : metric === 'events' ? 'Total' : 'Sesiones', 'int' ], [ 'conv_rate', 'Conv.', 'pct' ] ];
				const filterKey = DIM2FILTER[ dim ];
				body.append( h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table bxc-st-table' },
					h( 'thead', null, h( 'tr', null, h( 'th', null, res.label ), cols.map( ( cl ) => h( 'th', { class: 'is-num' }, cl[ 1 ] ) ) ) ),
					h( 'tbody', null, res.items.map( ( r ) => h( 'tr', { class: filterKey ? 'is-clickable' : null, title: filterKey ? 'Segmentar por este valor' : null, onclick: filterKey ? () => withFilter( route, st, filterKey, r.k === '(directo)' ? '(directo)' : r.k ) : null },
						h( 'td', null, h( 'div', { class: 'bxc-st-rowbar', style: { '--w': ( ( r[ metric ] || 0 ) / max * 100 ) + '%' } }, h( 'span', { class: 'bxc-truncate', title: r.title || r.k }, r.label || r.k ), r.title && r.title !== r.k ? h( 'span', { class: 'bxc-muted bxc-small bxc-truncate' }, r.title ) : null ) ),
						cols.map( ( cl ) => h( 'td', { class: 'is-num' }, FMT[ cl[ 2 ] ]( r[ cl[ 0 ] ] ), cl[ 0 ] === metric ? h( 'span', { class: 'bxc-muted bxc-small' }, ' ' + dec( ( r[ metric ] || 0 ) / total * 100, 0 ) + '%' ) : null ) )
					) ) )
				) ) );
			}
			if ( res.note ) body.append( note( res.note ) );
		} ).catch( ( e ) => { B.clear( body ).append( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, e.message ) ); } );
		return c;
	}

	function breakdownModal( route, st, title, dim, columns ) {
		const cols = [ { key: 'label', label: 'Valor', render: ( r ) => h( 'span', { title: r.k }, r.label ) } ].concat(
			( columns && columns.length > 2 ? columns : [ [ 'sessions', 'Sesiones', 'int' ], [ 'visitors', 'Visitantes', 'int' ], [ 'pageviews', 'Páginas vistas', 'int' ], [ 'bounce_rate', 'Rebote', 'pct' ], [ 'avg_engaged', 'Interacción', 'seconds' ], [ 'conversions', 'Conversiones', 'int' ], [ 'conv_rate', 'Conv. %', 'pct' ] ] ).map( ( c ) => ( { key: c[ 0 ], label: c[ 1 ], num: true, sortable: true, render: ( r ) => FMT[ c[ 2 ] ]( r[ c[ 0 ] ] ) } ) )
		);
		const list = B.dataList( { endpoint: A( 'breakdown' ), query: query( st, { dim } ), columns: cols, search: false, perPage: 25, onRow: DIM2FILTER[ dim ] ? ( r ) => { m.close(); withFilter( route, st, DIM2FILTER[ dim ], r.k ); } : null } );
		const exp = META.caps.export ? h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.restUrl( A( 'export' ), query( st, { dataset: 'breakdown', dim, format: META.xlsx ? 'xlsx' : 'csv' } ) ) }, icon( 'download', 16 ), 'Exportar' ) : null;
		const m = B.modal( { title, body: list, size: 'lg', actions: exp ? [ exp ] : [] } );
	}

	const crumbs = ( title, extra ) => ( o.crumbs ? o.crumbs( title, META, extra ) : extra );
	function head( ctx, route, title, subtitle, actions ) {
		ctx.el.append( B.pageHead( { title, subtitle, actions, breadcrumb: crumbs( title ) } ), subnav( route ) );
	}

	/* ------------------------------------------------------------------ Vistas: Resumen */
	view( '', { title: 'Estadísticas', async render( ctx ) {
		await meta();
		const st = state();
		head( ctx, R( '' ), 'Estadísticas', META.tracking ? null : 'La medición está desactivada en Ajustes.' );
		ctx.el.append( toolbar( R( '' ), st ) );
		const kpis = h( 'div', { class: 'bxc-st-kpis' }, KPIS.map( () => h( 'div', { class: 'bxc-card bxc-st-kpi' }, h( 'div', { class: 'bxc-skeleton', style: { height: '48px' } } ) ) ) );
		const metricSel = h( 'select', { class: 'bxc-select bxc-select--sm', 'aria-label': 'Métrica del gráfico' }, [ [ 'sessions', 'Sesiones' ], [ 'visitors', 'Visitantes' ], [ 'pageviews', 'Páginas vistas' ], [ 'conversions', 'Conversiones' ], [ 'events', 'Eventos' ] ].map( ( [ v, l ] ) => h( 'option', { value: v }, l ) ) );
		const chartBox = h( 'div', null, loading() );
		const live = h( 'span', { class: 'bxc-st-live' }, h( 'span', { class: 'bxc-st-live__dot' } ), '…' );
		const notes = h( 'div' );
		ctx.el.append( kpis, notes, card( 'Evolución', chartBox, h( 'div', { class: 'bxc-btn-group' }, live, metricSel ) ) );
		const grid = h( 'div', { class: 'bxc-grid-2 bxc-st-grid' },
			breakdownCard( R( '' ), st, { title: 'Canales', dim: 'channel' } ),
			breakdownCard( R( '' ), st, { title: 'Páginas más vistas', dim: 'page', metric: 'pageviews', columns: [ [ 'pageviews', 'Vistas', 'int' ], [ 'avg_page_engaged', 'Interacción', 'seconds' ] ] } ),
			breakdownCard( R( '' ), st, { title: 'Campañas', dim: 'campaign' } ),
			breakdownCard( R( '' ), st, { title: 'Fuente / medio', dim: 'source_medium' } ),
			breakdownCard( R( '' ), st, { title: 'Eventos', dim: 'event', metric: 'events', columns: [ [ 'events', 'Total', 'int' ], [ 'conversions', 'Conv.', 'int' ] ] } ),
			breakdownCard( R( '' ), st, { title: 'Dispositivos', dim: 'device', bars: true } )
		);
		ctx.el.append( grid );
		const q = query( st );
		const [ ov, ts ] = await Promise.all( [ api( A( 'overview' ), { query: q } ), api( A( 'timeseries' ), { query: Object.assign( {}, q, { interval: st.preset === 'today' || st.preset === 'yesterday' ? 'hour' : 'day' } ) } ) ] );
		B.clear( kpis ).append( ...KPIS.map( ( k ) => kpiTile( k, ov ) ) );
		if ( ov.leads !== null && ov.leads !== undefined ) {
			// Sin acceso a leads (sitio que no los comparte o usuario sin permiso) solo se muestra el conteo.
			kpis.append( META.caps.leads
				? h( 'a', { class: 'bxc-card bxc-st-kpi bxc-card--interactive', href: B.routeHref( R( 'leads' ) ), 'data-route': R( 'leads' ) }, h( 'div', { class: 'bxc-stat__label' }, 'Leads' ), h( 'div', { class: 'bxc-stat__value' }, num( ov.leads ) ), h( 'div', { class: 'bxc-st-delta bxc-muted' }, 'Ver leads →' ) )
				: h( 'div', { class: 'bxc-card bxc-st-kpi' }, h( 'div', { class: 'bxc-stat__label' }, 'Leads' ), h( 'div', { class: 'bxc-stat__value' }, num( ov.leads ) ), h( 'div', { class: 'bxc-st-delta bxc-muted' }, o.remote ? 'El sitio no comparte el detalle' : 'Sin permiso para ver el detalle' ) ) );
		}
		( ov.notes || [] ).forEach( ( n ) => notes.append( note( n ) ) );
		let prev = null;
		if ( ov.previous && ts.interval !== 'hour' ) {
			prev = ( await api( A( 'timeseries' ), { query: Object.assign( {}, q, { preset: 'custom', from: ov.period.prev_from, to: ov.period.prev_to, compare: 'none' } ) } ).catch( () => ( { points: [] } ) ) ).points;
		}
		const draw = () => B.clear( chartBox ).append( trendChart( ts.points, prev, metricSel.value ), h( 'div', { class: 'bxc-st-legend' }, h( 'span', { class: 'bxc-st-legend__cur' }, ov.period.label ), prev ? h( 'span', { class: 'bxc-st-legend__prev' }, 'Comparación' ) : null ) );
		metricSel.addEventListener( 'change', draw );
		draw();
		const tick = () => api( A( 'realtime' ) ).then( ( r ) => { live.lastChild.textContent = ' ' + r.active + ' activos ahora'; } ).catch( () => {} );
		tick();
		const t = setInterval( tick, 30000 );
		ctx.onCleanup( () => clearInterval( t ) );
	} } );

	/* ------------------------------------------------------------------ Adquisición, comportamiento y audiencia */
	function dimsView( route, title, subtitle, cards, extra ) {
		return { title, async render( ctx ) {
			await meta();
			const st = state();
			head( ctx, route, title, subtitle );
			ctx.el.append( toolbar( route, st ) );
			if ( extra ) ctx.el.append( await extra( st, route ) );
			ctx.el.append( h( 'div', { class: 'bxc-grid-2 bxc-st-grid' }, cards.map( ( c ) => breakdownCard( route, st, c ) ) ) );
		} };
	}
	const CONVCOLS = [ [ 'sessions', 'Sesiones', 'int' ], [ 'bounce_rate', 'Rebote', 'pct' ], [ 'conversions', 'Conv.', 'int' ], [ 'conv_rate', 'Conv. %', 'pct' ] ];
	view( 'acquisition', dimsView( R( 'acquisition' ), 'Adquisición', 'De dónde llegan las visitas y qué convierte.', [
		{ title: 'Canales', dim: 'channel', limit: 12, columns: CONVCOLS },
		{ title: 'Fuente / medio', dim: 'source_medium', limit: 12, columns: CONVCOLS },
		{ title: 'Campañas (utm_campaign)', dim: 'campaign', limit: 12, columns: CONVCOLS },
		{ title: 'Sitios de referencia', dim: 'referrer', limit: 12, columns: CONVCOLS },
		{ title: 'Términos (utm_term)', dim: 'term', limit: 10, columns: CONVCOLS },
		{ title: 'Contenidos (utm_content)', dim: 'content', limit: 10, columns: CONVCOLS },
		{ title: 'Identificadores de clic de anuncios', dim: 'click_id', limit: 10, columns: CONVCOLS },
		{ title: 'Páginas de entrada', dim: 'entry', limit: 12, columns: CONVCOLS },
	] ) );

	async function heatmapCard( st ) {
		const r = await api( A( 'heatmap' ), { query: query( st ) } );
		if ( ! r.cells.length ) return card( 'Sesiones por día y hora', note( r.note ) );
		const grid = h( 'div', { class: 'bxc-st-heat', role: 'img', 'aria-label': 'Mapa de calor de sesiones por día de la semana y hora' },
			h( 'span' ), Array.from( { length: 24 }, ( _, i ) => h( 'span', { class: 'bxc-st-heat__h' }, i % 3 ? '' : String( i ) ) ),
			r.cells.map( ( row, d ) => [ h( 'span', { class: 'bxc-st-heat__d' }, r.days[ d ].slice( 0, 3 ) ), row.map( ( n, hr ) => h( 'span', { class: 'bxc-st-heat__c', style: { '--a': r.max ? ( 0.08 + 0.92 * n / r.max ).toFixed( 2 ) : 0 }, title: r.days[ d ] + ' ' + String( hr ).padStart( 2, '0' ) + ':00 · ' + n + ' sesiones' } ) ) ] )
		);
		return card( 'Sesiones por día y hora', grid );
	}
	view( 'behavior', dimsView( R( 'behavior' ), 'Comportamiento', 'Qué páginas se ven, por dónde se entra y se sale, y cuándo.', [
		{ title: 'Páginas más vistas', dim: 'page', metric: 'pageviews', limit: 15, columns: [ [ 'pageviews', 'Vistas', 'int' ], [ 'sessions', 'Sesiones', 'int' ], [ 'avg_page_engaged', 'Interacción', 'seconds' ] ] },
		{ title: 'Páginas de entrada', dim: 'entry', limit: 15, columns: CONVCOLS },
		{ title: 'Páginas de salida', dim: 'exit', limit: 15, columns: [ [ 'sessions', 'Salidas', 'int' ] ] },
		{ title: 'Nuevos y recurrentes', dim: 'new_returning', bars: true },
		{ title: 'Sesiones por hora', dim: 'hour', limit: 24, bars: true },
		{ title: 'Sesiones por día de la semana', dim: 'weekday', limit: 7, bars: true },
	], heatmapCard ) );
	view( 'audience', dimsView( R( 'audience' ), 'Audiencia', 'Dispositivos, tecnología, ubicación e idioma.', [
		{ title: 'Dispositivos', dim: 'device', columns: CONVCOLS },
		{ title: 'Países', dim: 'country', limit: 15, columns: CONVCOLS },
		{ title: 'Navegadores', dim: 'browser', limit: 10, columns: CONVCOLS },
		{ title: 'Sistemas operativos', dim: 'os', limit: 10, columns: CONVCOLS },
		{ title: 'Idiomas', dim: 'lang', limit: 10, columns: CONVCOLS },
	] ) );

	/* ------------------------------------------------------------------ Eventos */
	function eventForm( rec ) {
		rec = rec || { trigger: 'click', match_type: 'starts', label_from: 'text', once: 'none', conversion: false, value: 0, threshold: 0, status: 'active' };
		const cat = META.catalog;
		const f = h( 'form', { class: 'bxc-form-grid', onsubmit: ( e ) => e.preventDefault() },
			B.field( { label: 'Nombre', name: 'name', value: rec.name || '', required: true, placeholder: 'Clic en «Cotizar»' } ),
			B.field( { label: 'Clave', name: 'key', value: rec.key || '', help: 'a-z, 0-9 y _. Se usa en informes y en bxcStats.track().', placeholder: 'cotizar_click' } ),
			B.field( { label: 'Disparador', name: 'trigger', type: 'select', value: rec.trigger, options: cat.triggers } ),
			B.field( { label: 'Estado', name: 'status', type: 'select', value: rec.status, options: [ { value: 'active', label: 'Activo' }, { value: 'paused', label: 'En pausa' } ] } ),
			h( 'div', { class: 'bxc-span-2', 'data-need': 'selector' }, B.field( { label: 'Selector CSS', name: 'selector', value: rec.selector || '', placeholder: '#btn-cotizar, .cta-whatsapp, a[href*="agenda"]', help: 'Se aplica al elemento o a cualquiera de sus ancestros.' } ) ),
			h( 'div', { 'data-need': 'match' }, B.field( { label: 'Condición de URL', name: 'match_type', type: 'select', value: rec.match_type, options: cat.match } ) ),
			h( 'div', { 'data-need': 'match' }, B.field( { label: 'Ruta o patrón', name: 'match_value', value: rec.match_value || '', placeholder: '/gracias' } ) ),
			h( 'div', { 'data-need': 'threshold' }, B.field( { label: 'Umbral', name: 'threshold', type: 'number', value: rec.threshold || '', help: 'Scroll: porcentaje (1-100). Tiempo: segundos con la pestaña visible.' } ) ),
			h( 'div', { class: 'bxc-span-2', 'data-need': 'hook' }, B.field( { label: 'Hook de WordPress', name: 'hook', value: rec.hook || '', placeholder: 'user_register, woocommerce_thankyou, comment_post', help: 'Se registra una vez por petición, atribuido a la sesión del visitante.' } ) ),
			h( 'div', { class: 'bxc-span-2', 'data-need': 'js' }, h( 'div', { class: 'bxc-alert' }, icon( 'code' ), h( 'code', { class: 'bxc-mono' }, "bxcStats.track('" + ( rec.key || 'clave' ) + "', { label: 'opcional', value: 0 });" ) ) ),
			B.field( { label: 'Etiqueta', name: 'label_from', type: 'select', value: rec.label_from, options: cat.label } ),
			B.field( { label: 'Atributo para la etiqueta', name: 'label_attr', value: rec.label_attr || '', placeholder: 'data-plan' } ),
			B.field( { label: 'Valor fijo', name: 'value', type: 'number', value: rec.value || 0, attrs: { step: 'any' }, help: 'Valor económico por evento (p. ej. lead = 15000).' } ),
			B.field( { label: 'Atributo con el valor', name: 'value_attr', value: rec.value_attr || '', placeholder: 'data-precio' } ),
			B.field( { label: 'Frecuencia', name: 'once', type: 'select', value: rec.once, options: cat.once } ),
			B.field( { label: 'Categoría', name: 'category', value: rec.category || '', placeholder: 'contacto' } ),
			B.field( { label: 'Contar como conversión', name: 'conversion', type: 'checkbox', value: rec.conversion, span: true, help: 'Las conversiones alimentan la tasa de conversión, los canales, las campañas y los embudos.' } ),
			B.field( { label: 'Solo en estas rutas (una por línea, $ = exacta)', name: 'only_paths', type: 'textarea', value: rec.only_paths || '', span: true, placeholder: '/servicios/\n/contacto$' } ),
			B.field( { label: 'Notas', name: 'notes', type: 'textarea', value: rec.notes || '', span: true } )
		);
		const sync = () => {
			const t = f.querySelector( '[name="trigger"]' ).value;
			const need = ( cat.triggers.find( ( x ) => x.value === t ) || {} ).needs;
			f.querySelectorAll( '[data-need]' ).forEach( ( el ) => { el.hidden = el.dataset.need !== need && ! ( el.dataset.need === 'js' && t === 'js' ); } );
		};
		f.querySelector( '[name="trigger"]' ).addEventListener( 'change', sync );
		sync();
		return f;
	}
	function recordModal( { title, form, endpoint, id, onSaved, extra } ) {
		const save = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Guardar' );
		const m = B.modal( { title, body: h( 'div', { class: 'bxc-stack' }, form, extra || null ), size: 'lg', actions: [ save ] } );
		save.addEventListener( 'click', () => B.withLoading( save, async () => {
			const data = form.collect ? form.collect() : B.formData( form );
			try {
				const res = await api( endpoint + ( id ? '/' + id : '' ), { method: id ? 'PUT' : 'POST', body: data } );
				B.toast( 'Guardado.', 'success' );
				m.close();
				if ( onSaved ) onSaved( res );
			} catch ( e ) {
				const field = e.data && e.data.data && e.data.data.field;
				const el = field && form.querySelector( '[data-error-for="' + field + '"]' );
				if ( el ) { el.textContent = e.message; el.hidden = false; }
				B.errorToast( e );
			}
		} ) );
		return m;
	}
	view( 'events', { title: 'Eventos', async render( ctx ) {
		await meta();
		const st = state();
		const route = R( 'events' );
		let list;
		const add = META.caps.edit ? h( 'button', { class: 'bxc-btn', type: 'button', onclick: () => recordModal( { title: 'Nuevo evento', form: eventForm(), endpoint: A( 'events/items' ), onSaved: () => list.reload() } ) }, icon( 'plus', 16 ), 'Nuevo evento' ) : null;
		head( ctx, route, 'Eventos y conversiones', 'Eventos automáticos y propios. Marque los importantes como conversión.', add ? [ add ] : null );
		ctx.el.append( toolbar( route, st ) );
		const body = h( 'div' );
		ctx.el.append( h( 'div', { class: 'bxc-grid-2 bxc-st-grid' },
			breakdownCard( route, st, { title: 'Eventos del período', dim: 'event', metric: 'events', limit: 15, columns: [ [ 'events', 'Total', 'int' ], [ 'sessions', 'Sesiones', 'int' ], [ 'conversions', 'Conv.', 'int' ], [ 'value', 'Valor', 'money' ] ] } ),
			st.filters.event ? breakdownCard( route, st, { title: 'Etiquetas de «' + ( META.events.find( ( e ) => e.value === st.filters.event ) || { label: st.filters.event } ).label + '»', dim: 'event_label', metric: 'events', limit: 15, columns: [ [ 'events', 'Total', 'int' ], [ 'value', 'Valor', 'money' ] ] } ) : card( 'Etiquetas', h( 'p', { class: 'bxc-muted' }, 'Haga clic en un evento para ver sus etiquetas (texto del botón, archivo, destino…).' ) )
		), body );
		list = B.dataList( {
			endpoint: A( 'events/items' ),
			searchPlaceholder: 'Buscar eventos configurados…',
			filters: [ { name: 'status', label: 'Estado', options: [ { value: 'active', label: 'Activos' }, { value: 'paused', label: 'En pausa' } ] } ],
			columns: [
				{ key: 'name', label: 'Evento', render: ( r ) => h( 'div', null, h( 'strong', null, r.name ), h( 'div', { class: 'bxc-small bxc-muted bxc-mono' }, r.key ) ) },
				{ key: 'trigger_label', label: 'Disparador', render: ( r ) => h( 'div', null, r.trigger_label, h( 'div', { class: 'bxc-small bxc-muted bxc-truncate' }, r.selector || r.match_value || r.hook || ( r.threshold ? String( r.threshold ) : '' ) ) ) },
				{ key: 'conversion', label: 'Conversión', render: ( r ) => r.conversion ? B.statusBadge( 'success', { success: [ 'success', 'Sí' ] } ) : '—' },
				{ key: 'status', label: 'Estado', render: ( r ) => B.statusBadge( r.status ) },
				{ key: 'actions', label: '', render: ( r ) => META.caps.edit ? B.dropdown( { items: [
					{ label: 'Editar', icon: 'edit', onClick: () => recordModal( { title: 'Editar evento', form: eventForm( r ), endpoint: A( 'events/items' ), id: r.id, onSaved: () => list.reload() } ) },
					{ label: 'Ver datos', icon: 'activity', onClick: () => withFilter( route, st, 'event', r.key ) },
					{ label: r.status === 'active' ? 'Pausar' : 'Activar', icon: 'clock', onClick: () => api( A( 'events/items/' ) + r.id, { method: 'PUT', body: { status: r.status === 'active' ? 'paused' : 'active' } } ).then( () => list.reload() ).catch( B.errorToast ) },
					'sep',
					{ label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( await B.confirm( { title: 'Eliminar evento', message: 'Los datos ya registrados se conservan con su clave.', danger: true, confirmLabel: 'Eliminar' } ) ) api( A( 'events/items/' ) + r.id, { method: 'DELETE' } ).then( () => list.reload() ).catch( B.errorToast ); } },
				] } ) : null },
			],
			empty: { icon: 'flag', title: 'Sin eventos propios', text: 'Los eventos automáticos (clics externos, descargas, contacto, scroll, formularios, búsquedas y 404) ya se registran. Cree eventos para botones, páginas de agradecimiento o acciones de servidor.' },
		} );
		body.append( card( 'Eventos configurados', list ), card( 'Eventos automáticos', h( 'div', { class: 'bxc-st-reserved' }, META.catalog.reserved.map( ( r ) => h( 'span', { class: 'bxc-badge' }, r.label, h( 'code', { class: 'bxc-mono bxc-small' }, ' ' + r.value ) ) ) ) ) );
	} } );

	/* ------------------------------------------------------------------ Embudos */
	function funnelForm( rec ) {
		rec = rec || { name: '', steps: [ { type: 'pageview', match: 'equals', value: '/' }, { type: 'event', match: 'equals', value: 'lead' } ] };
		const steps = h( 'div', { class: 'bxc-stack' } );
		const addStep = ( s ) => {
			const row = h( 'div', { class: 'bxc-st-step' },
				h( 'span', { class: 'bxc-st-step__n' } ),
				h( 'select', { class: 'bxc-select', 'data-k': 'type', 'aria-label': 'Tipo' }, h( 'option', { value: 'pageview', selected: s.type === 'pageview' }, 'Página vista' ), h( 'option', { value: 'event', selected: s.type === 'event' }, 'Evento' ) ),
				h( 'select', { class: 'bxc-select', 'data-k': 'match', 'aria-label': 'Condición' }, [ [ 'equals', 'Es' ], [ 'starts', 'Empieza por' ], [ 'contains', 'Contiene' ] ].map( ( [ v, l ] ) => h( 'option', { value: v, selected: s.match === v }, l ) ) ),
				h( 'input', { class: 'bxc-input', 'data-k': 'value', value: s.value || '', placeholder: '/contacto o clave del evento', list: 'bxc-st-evkeys', 'aria-label': 'Valor' } ),
				h( 'input', { class: 'bxc-input', 'data-k': 'label', value: s.label || '', placeholder: 'Nombre del paso (opcional)', 'aria-label': 'Nombre del paso' } ),
				h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Quitar paso', onclick: () => { row.remove(); renum(); } }, icon( 'x', 16 ) )
			);
			steps.append( row );
			renum();
		};
		const renum = () => steps.querySelectorAll( '.bxc-st-step__n' ).forEach( ( n, i ) => { n.textContent = String( i + 1 ); } );
		( rec.steps || [] ).forEach( addStep );
		const form = h( 'div', { class: 'bxc-stack' },
			h( 'datalist', { id: 'bxc-st-evkeys' }, META.events.map( ( e ) => h( 'option', { value: e.value }, e.label ) ) ),
			B.field( { label: 'Nombre', name: 'name', value: rec.name, required: true, placeholder: 'Visita → Formulario → Lead' } ),
			h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Pasos (en orden, dentro de la misma sesión)' ), steps, h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => addStep( { type: 'pageview', match: 'equals', value: '' } ) }, icon( 'plus', 14 ), 'Añadir paso' ) )
		);
		form.collect = () => ( {
			name: form.querySelector( '[name="name"]' ).value,
			steps: Array.from( steps.children ).map( ( r ) => ( { type: r.querySelector( '[data-k="type"]' ).value, match: r.querySelector( '[data-k="match"]' ).value, value: r.querySelector( '[data-k="value"]' ).value, label: r.querySelector( '[data-k="label"]' ).value } ) ),
		} );
		return form;
	}
	view( 'funnels', { title: 'Embudos', async render( ctx ) {
		await meta();
		let list;
		const add = META.caps.edit ? h( 'button', { class: 'bxc-btn', type: 'button', onclick: () => recordModal( { title: 'Nuevo embudo', form: funnelForm(), endpoint: A( 'funnels/items' ), onSaved: () => list.reload() } ) }, icon( 'plus', 16 ), 'Nuevo embudo' ) : null;
		head( ctx, R( 'funnels' ), 'Embudos de conversión', 'Pasos que recorren las sesiones hasta convertir, con abandono por paso.', add ? [ add ] : null );
		list = B.dataList( {
			endpoint: A( 'funnels/items' ),
			onRow: ( r ) => B.navigate( R( 'funnels/' ) + r.id + ( B.qs ? B.qs() : location.search ) ),
			columns: [
				{ key: 'name', label: 'Embudo', render: ( r ) => h( 'strong', null, r.name ) },
				{ key: 'steps', label: 'Pasos', render: ( r ) => h( 'span', { class: 'bxc-small' }, ( r.steps || [] ).map( ( s ) => s.label || s.value ).join( ' → ' ) ) },
				{ key: 'a', label: '', render: ( r ) => META.caps.edit ? B.dropdown( { items: [
					{ label: 'Editar', icon: 'edit', onClick: () => recordModal( { title: 'Editar embudo', form: funnelForm( r ), endpoint: A( 'funnels/items' ), id: r.id, onSaved: () => list.reload() } ) },
					{ label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( await B.confirm( { title: 'Eliminar embudo', danger: true, confirmLabel: 'Eliminar' } ) ) api( A( 'funnels/items/' ) + r.id, { method: 'DELETE' } ).then( () => list.reload() ).catch( B.errorToast ); } },
				] } ) : null },
			],
			empty: { icon: 'filter', title: 'Sin embudos', text: 'Ejemplo: Inicio → Página de servicio → Contacto → Lead.' },
		} );
		ctx.el.append( list );
	} } );
	view( 'funnels/:id', { title: 'Embudo', async render( ctx ) {
		await meta();
		const st = state();
		const route = R( 'funnels/' ) + ctx.params.id;
		const res = await api( A( 'funnels/items/' ) + ctx.params.id + '/result', { query: query( st ) } );
		ctx.setTitle( res.funnel.name );
		ctx.el.append( B.pageHead( { title: res.funnel.name, breadcrumb: crumbs( res.funnel.name, [ { label: 'Embudos', route: R( 'funnels' ) }, { label: res.funnel.name } ] ), subtitle: 'Conversión total: ' + pct( res.conversion ) } ), subnav( R( 'funnels' ) ), toolbar( route, st, { exportable: false, compare: false } ) );
		if ( res.note ) ctx.el.append( note( res.note ) );
		const max = Math.max( 1, ...res.steps.map( ( s ) => s.sessions ) );
		ctx.el.append( card( 'Pasos', h( 'div', { class: 'bxc-st-funnel' }, res.steps.map( ( s ) => h( 'div', { class: 'bxc-st-funnel__step' },
			h( 'div', { class: 'bxc-st-funnel__head' }, h( 'strong', null, s.index + '. ' + s.label ), h( 'span', { class: 'bxc-muted bxc-small' }, s.type === 'event' ? 'Evento' : 'Página' ) ),
			h( 'div', { class: 'bxc-st-funnel__bar', style: { '--w': ( s.sessions / max * 100 ) + '%' } }, h( 'span', null, num( s.sessions ) + ' sesiones' ) ),
			h( 'div', { class: 'bxc-small bxc-muted' }, s.index > 1 ? pct( s.rate_prev ) + ' del paso anterior · ' + num( s.dropoff ) + ' abandonos · ' + pct( s.rate_total ) + ' del inicio' : 'Inicio del embudo' )
		) ) ) ) );
	} } );

	/* ------------------------------------------------------------------ Tiempo real */
	view( 'realtime', { title: 'Tiempo real', async render( ctx ) {
		await meta();
		head( ctx, R( 'realtime' ), 'Tiempo real', 'Sesiones activas en los últimos 5 minutos; páginas y eventos de los últimos 30. Se actualiza cada 15 s.' );
		const box = h( 'div', null, loading() );
		ctx.el.append( box );
		const draw = async () => {
			const r = await api( A( 'realtime' ) );
			B.clear( box ).append(
				h( 'div', { class: 'bxc-st-kpis' },
					h( 'div', { class: 'bxc-card bxc-st-kpi bxc-st-kpi--hero' }, h( 'div', { class: 'bxc-stat__label' }, h( 'span', { class: 'bxc-st-live__dot' } ), ' Activos ahora' ), h( 'div', { class: 'bxc-stat__value bxc-st-big' }, num( r.active ) ) ),
					h( 'div', { class: 'bxc-card bxc-st-kpi bxc-st-span3' }, h( 'div', { class: 'bxc-stat__label' }, 'Páginas vistas por minuto' ), B.lineChart( [ { label: 'Vistas', points: r.series.map( ( p ) => ( { x: p.x, y: p.y } ) ) } ], { height: 90 } ) )
				),
				h( 'div', { class: 'bxc-grid-2 bxc-st-grid' },
					card( 'Páginas (30 min)', r.pages.length ? h( 'table', { class: 'bxc-table' }, h( 'tbody', null, r.pages.map( ( p ) => h( 'tr', null, h( 'td', null, h( 'div', { class: 'bxc-truncate' }, p.title || p.path ), h( 'div', { class: 'bxc-small bxc-muted' }, p.path ) ), h( 'td', { class: 'is-num' }, num( p.views ) ) ) ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin actividad.' ) ),
					card( 'Canales activos', r.channels.length ? B.barsChart( r.channels.map( ( c ) => ( { label: c.label, value: c.n } ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin actividad.' ) ),
					card( 'Últimos eventos', r.events.length ? h( 'ul', { class: 'bxc-st-feed' }, r.events.map( ( e ) => h( 'li', null, e.conversion ? B.statusBadge( 'success', { success: [ 'success', 'Conversión' ] } ) : null, h( 'strong', null, ' ' + e.name ), e.label ? h( 'span', { class: 'bxc-muted' }, ' · ' + e.label ) : null, h( 'div', { class: 'bxc-small bxc-muted' }, fmt.datetime( e.at ) + ' · ' + e.path + ( e.channel ? ' · ' + e.channel : '' ) + ( e.campaign ? ' · ' + e.campaign : '' ) ) ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin eventos recientes.' ) )
				)
			);
		};
		await draw();
		const t = setInterval( () => document.visibilityState === 'visible' && draw().catch( () => {} ), 15000 );
		ctx.onCleanup( () => clearInterval( t ) );
	} } );

	/* ------------------------------------------------------------------ Registros (explorador) */
	view( 'explore', { title: 'Registros', async render( ctx ) {
		await meta();
		const st = state();
		const type = ( ctx.query.type || '' );
		const typeSel = h( 'select', { class: 'bxc-select', 'aria-label': 'Tipo de registro' }, [ [ '', 'Todo' ], [ 'pageview', 'Páginas vistas' ], [ 'event', 'Eventos' ], [ 'conversion', 'Conversiones' ] ].map( ( [ v, l ] ) => h( 'option', { value: v, selected: v === type }, l ) ) );
		typeSel.addEventListener( 'change', () => {
			const qs = new URLSearchParams( Object.entries( query( st, { type: typeSel.value } ) ).filter( ( [ , v ] ) => v !== '' && v !== undefined && v !== null ) ).toString();
			B.navigate( R( 'explore' ) + ( qs ? '?' + qs : '' ), { replace: true } );
		} );
		const exp = META.caps.export ? B.dropdown( { label: 'Exportar', iconName: 'download', items: [ { label: 'CSV', onClick: () => { window.location.href = B.restUrl( A( 'export' ), query( st, { dataset: 'explore', type, format: 'csv' } ) ); } }, META.xlsx ? { label: 'Excel', onClick: () => { window.location.href = B.restUrl( A( 'export' ), query( st, { dataset: 'explore', type, format: 'xlsx' } ) ); } } : null ] } ) : null;
		head( ctx, R( 'explore' ), 'Registros', 'Cada página vista y evento con su atribución (sin datos personales).', exp ? [ exp ] : null );
		ctx.el.append( toolbar( R( 'explore' ), st, { exportable: false, compare: false } ) );
		ctx.el.append( B.dataList( {
			endpoint: A( 'explore' ), search: false, perPage: 50, query: query( st, { type } ), toolbarExtra: typeSel,
			columns: [
				{ key: 'at', label: 'Fecha', render: ( r ) => h( 'span', { class: 'bxc-small' }, fmt.datetime( r.at ) ) },
				{ key: 'event_name', label: 'Tipo', render: ( r ) => h( 'span', null, r.conversion ? B.statusBadge( 'success', { success: [ 'success', 'Conv.' ] } ) : null, ' ', r.event_name, r.label ? h( 'div', { class: 'bxc-small bxc-muted bxc-truncate' }, r.label ) : null ) },
				{ key: 'path', label: 'Página', render: ( r ) => h( 'div', { class: 'bxc-truncate', title: r.title }, r.path ) },
				{ key: 'channel', label: 'Canal / campaña', render: ( r ) => h( 'div', null, r.channel || '—', r.campaign ? h( 'div', { class: 'bxc-small bxc-muted' }, r.source + ' / ' + r.medium + ' / ' + r.campaign ) : ( r.source ? h( 'div', { class: 'bxc-small bxc-muted' }, r.source ) : null ) ) },
				{ key: 'device', label: 'Dispositivo', render: ( r ) => h( 'span', { class: 'bxc-small' }, [ r.device, r.browser, r.country ].filter( Boolean ).join( ' · ' ) ) },
				{ key: 'value', label: 'Valor', num: true, render: ( r ) => r.value ? money( r.value ) : '—' },
				{ key: 'session', label: 'Sesión', render: ( r ) => h( 'code', { class: 'bxc-mono bxc-small' }, r.session ) },
			],
			empty: { icon: 'list', title: 'Sin registros', text: 'No hay registros para el período y segmento.' },
		} ) );
	} } );

	/* ------------------------------------------------------------------ Leads */
	function leadModal( id, reload ) {
		api( A( 'leads/' ) + id ).then( ( l ) => {
			const status = h( 'select', { class: 'bxc-select', 'aria-label': 'Estado', disabled: o.remote }, META.lead_statuses.map( ( s ) => h( 'option', { value: s.value, selected: s.value === l.status }, s.label ) ) );
			status.addEventListener( 'change', () => api( A( 'leads/' ) + id, { method: 'PUT', body: { status: status.value } } ).then( () => { B.toast( 'Estado actualizado.', 'success' ); reload(); } ).catch( B.errorToast ) );
			const row = ( k, v ) => ( v ? [ h( 'dt', null, k ), h( 'dd', null, v ) ] : null );
			let m = null;
			const del = h( 'button', { class: 'bxc-btn bxc-btn--danger', type: 'button', onclick: async () => {
				if ( ! await B.confirm( { title: 'Eliminar lead', message: 'Se eliminan sus datos personales. No se puede deshacer.', danger: true, confirmLabel: 'Eliminar' } ) ) return;
				try { await api( A( 'leads/' ) + id, { method: 'DELETE' } ); if ( m ) m.close(); reload(); } catch ( e ) { B.errorToast( e ); }
			} }, icon( 'trash', 16 ), 'Eliminar' );
			m = B.modal( { title: l.name || l.email || 'Lead #' + l.id, size: 'lg', body: h( 'div', { class: 'bxc-stack' },
				h( 'dl', { class: 'bxc-dl' }, row( 'Nombre', l.name ), row( 'Correo', l.email ? h( 'a', { href: 'mailto:' + l.email }, l.email ) : '' ), row( 'Teléfono', l.phone ? h( 'a', { href: 'tel:' + l.phone.replace( /\s+/g, '' ) }, l.phone ) : '' ), row( 'Formulario', l.form_title + ' · ' + l.source_label ), row( 'Fecha', fmt.datetime( l.created_at ) ), row( 'Página', l.page ), row( 'Canal', l.channel_label ), row( 'Referencia', l.referrer ), row( 'Campaña', [ l.utm_source, l.utm_medium, l.utm_campaign ].filter( Boolean ).join( ' / ' ) ), row( 'Término / contenido', [ l.utm_term, l.utm_content ].filter( Boolean ).join( ' / ' ) ), row( 'Clic de anuncio', l.click_id ), Object.entries( l.fields || {} ).map( ( [ k, v ] ) => row( k, v ) ) ),
				h( 'div', { class: 'bxc-field' }, h( 'label', { class: 'bxc-label' }, 'Estado' ), status )
			), actions: o.remote ? [] : [ del ] } );
		} ).catch( B.errorToast );
	}
	view( 'leads', { title: 'Leads', async render( ctx ) {
		await meta();
		if ( ! META.caps.leads ) { ctx.el.append( B.pageHead( { title: 'Leads' } ), h( 'div', { class: 'bxc-alert bxc-alert--warning' }, 'No tiene permiso para ver leads.' ) ); return; }
		const st = state();
		const p = await api( A( 'overview' ), { query: Object.assign( query( st ), { compare: 'none' } ) } );
		const lq = { from: p.period.from, to: p.period.to, utm_campaign: st.filters.utm_campaign || '', channel: st.filters.channel || '' };
		const exp = META.caps.export ? B.dropdown( { label: 'Exportar', iconName: 'download', items: [ { label: 'CSV', onClick: () => { window.location.href = B.restUrl( A( 'leads/export' ), Object.assign( {}, lq, { format: 'csv' } ) ); } }, META.xlsx ? { label: 'Excel', onClick: () => { window.location.href = B.restUrl( A( 'leads/export' ), Object.assign( {}, lq, { format: 'xlsx' } ) ); } } : null ] } ) : null;
		head( ctx, R( 'leads' ), 'Leads', o.remote ? 'Envíos de formularios del sitio conectado (solo lectura). Cada consulta queda registrada en la auditoría de ambos sitios.' : 'Envíos de formularios con atribución. Datos personales cifrados; cada consulta queda registrada en auditoría.', exp ? [ exp ] : null );
		ctx.el.append( toolbar( R( 'leads' ), st, { exportable: false, compare: false } ) );
		if ( ! META.leads ) ctx.el.append( h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), 'La captura de leads está desactivada. Actívela en Ajustes (se registran igualmente las conversiones, sin datos personales).' ) );
		let list;
		list = B.dataList( {
			endpoint: A( 'leads' ), query: lq, searchPlaceholder: 'Correo exacto, formulario o campaña…',
			filters: [ { name: 'status', label: 'Estado', options: META.lead_statuses } ],
			onRow: ( r ) => leadModal( r.id, () => list.reload() ),
			columns: [
				{ key: 'created_at', label: 'Fecha', render: ( r ) => h( 'span', { class: 'bxc-small' }, fmt.datetime( r.created_at ) ) },
				{ key: 'name', label: 'Contacto', render: ( r ) => h( 'div', null, h( 'strong', null, r.name || '—' ), h( 'div', { class: 'bxc-small bxc-muted' }, [ r.email, r.phone ].filter( Boolean ).join( ' · ' ) ) ) },
				{ key: 'form_title', label: 'Formulario', render: ( r ) => h( 'div', null, r.form_title || r.form_ref, h( 'div', { class: 'bxc-small bxc-muted' }, r.page ) ) },
				{ key: 'channel', label: 'Origen', render: ( r ) => h( 'div', null, r.channel_label, r.utm_campaign ? h( 'div', { class: 'bxc-small bxc-muted' }, r.utm_source + ' / ' + r.utm_campaign ) : null ) },
				{ key: 'status', label: 'Estado', render: ( r ) => B.statusBadge( r.status, { new: [ 'info', 'Nuevo' ], contacted: [ 'warning', 'Contactado' ], qualified: [ 'primary', 'Calificado' ], won: [ 'success', 'Ganado' ], lost: [ '', 'Perdido' ], spam: [ 'critical', 'Spam' ] } ) },
			],
			empty: { icon: 'user', title: 'Sin leads en el período', text: 'Los formularios de Contact Form 7, WPForms, Gravity, Elementor, Ninja, Fluent y los pedidos de WooCommerce se registran automáticamente.' },
		} );
		ctx.el.append( list );
	} } );

	/* ------------------------------------------------------------------ Informes */
	function sectionsPicker( selected ) {
		const sel = new Set( selected || META.default_sections );
		const box = h( 'div', { class: 'bxc-st-sections' }, META.sections.map( ( s ) => h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', value: s.value, checked: sel.has( s.value ) } ), s.label ) ) );
		box.value = () => Array.from( box.querySelectorAll( 'input:checked' ) ).map( ( i ) => i.value );
		return box;
	}
	view( 'reports', { title: 'Informes', async render( ctx ) {
		await meta();
		const st = state();
		head( ctx, R( 'reports' ), 'Informes', 'Elija las secciones, revise la vista previa y descárguelo o prográmelo por correo.' );
		ctx.el.append( toolbar( R( 'reports' ), st, { exportable: false } ) );
		const picker = sectionsPicker();
		const frame = h( 'iframe', { class: 'bxc-st-preview', title: 'Vista previa del informe', sandbox: '' } );
		const refresh = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, icon( 'refresh', 16 ), 'Actualizar vista previa' );
		const load = async () => {
			const res = await fetch( B.restUrl( A( 'report/html' ), query( st, { sections: picker.value().join( ',' ) } ) ), { credentials: 'same-origin' } );
			frame.srcdoc = await res.text();
		};
		refresh.addEventListener( 'click', () => B.withLoading( refresh, load ) );
		const dl = ( format ) => { window.location.href = B.restUrl( A( 'export' ), query( st, { dataset: 'report', format, sections: picker.value().join( ',' ) } ) ); };
		const actions = h( 'div', { class: 'bxc-stack' }, refresh,
			META.caps.export ? h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => dl( 'csv' ) }, icon( 'download', 16 ), 'Descargar CSV' ) : null,
			META.caps.export && META.xlsx ? h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => dl( 'xlsx' ) }, icon( 'download', 16 ), 'Descargar Excel' ) : null,
			META.caps.export && META.pdf ? h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => dl( 'pdf' ) }, icon( 'report', 16 ), 'Descargar PDF' ) : null,
			META.caps.reports ? h( 'button', { class: 'bxc-btn', type: 'button', onclick: () => scheduleModal( { name: 'Informe de estadísticas', sections: picker.value(), filters: st.filters, frequency: 'weekly', weekday: 1, monthday: 1, hour: 8, preset: 'auto', compare: st.compare, formats: [ 'xlsx' ], rows: 10, skip_empty: true, status: 'active', recipients: '' }, null, () => B.navigate( R( 'schedules' ) ) ) }, icon( 'mail', 16 ), 'Programar envío por correo' ) : null,
			META.pdf || o.remote ? null : note( META.core ? 'Active BXC REPORTS para PDF y para incluir estos datos en sus informes de cliente (fuentes «STATS»).' : 'El PDF y los informes por cliente requieren BXC Agency Suite (Core + REPORTS). Excel y CSV funcionan sin ella.' )
		);
		ctx.el.append( h( 'div', { class: 'bxc-st-report' }, card( 'Secciones', h( 'div', { class: 'bxc-stack' }, picker, actions ) ), card( 'Vista previa', frame ) ) );
		load().catch( B.errorToast );
	} } );

	/* ------------------------------------------------------------------ Envíos programados */
	function scheduleForm( rec ) {
		const days = [ 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo' ].map( ( l, i ) => ( { value: i + 1, label: l } ) );
		const picker = sectionsPicker( rec.sections && rec.sections.length ? rec.sections : null );
		const fmts = h( 'div', { class: 'bxc-row' }, META.formats.map( ( f ) => h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', value: f.value, checked: ( rec.formats || [] ).includes( f.value ), disabled: ( f.value === 'pdf' && ! META.pdf ) || ( f.value === 'xlsx' && ! META.xlsx ) } ), f.label ) ) );
		const flt = rec.filters || {};
		const form = h( 'form', { class: 'bxc-form-grid', onsubmit: ( e ) => e.preventDefault() },
			B.field( { label: 'Nombre', name: 'name', value: rec.name || '', required: true } ),
			B.field( { label: 'Estado', name: 'status', type: 'select', value: rec.status || 'active', options: [ { value: 'active', label: 'Activo' }, { value: 'paused', label: 'En pausa' } ] } ),
			B.field( { label: 'Frecuencia', name: 'frequency', type: 'select', value: rec.frequency || 'weekly', options: META.frequency } ),
			h( 'div', { 'data-f': 'weekly' }, B.field( { label: 'Día de la semana', name: 'weekday', type: 'select', value: rec.weekday || 1, options: days } ) ),
			h( 'div', { 'data-f': 'monthly quarterly' }, B.field( { label: 'Día del mes (1-28)', name: 'monthday', type: 'number', value: rec.monthday || 1, attrs: { min: 1, max: 28 } } ) ),
			B.field( { label: 'Hora (zona del sitio)', name: 'hour', type: 'select', value: rec.hour === undefined ? 8 : rec.hour, options: Array.from( { length: 24 }, ( _, i ) => ( { value: i, label: String( i ).padStart( 2, '0' ) + ':00' } ) ) } ),
			B.field( { label: 'Período del informe', name: 'preset', type: 'select', value: rec.preset || 'auto', options: [ { value: 'auto', label: 'Según frecuencia (ayer, semana, mes o trimestre anterior)' } ].concat( META.presets.filter( ( p ) => p.value !== 'custom' ) ) } ),
			B.field( { label: 'Comparación', name: 'compare', type: 'select', value: rec.compare || 'previous', options: META.compare } ),
			B.field( { label: 'Destinatarios', name: 'recipients', type: 'textarea', value: rec.recipients || '', required: true, span: true, placeholder: 'cliente@empresa.cl, equipo@agencia.cl', help: 'Cada destinatario recibe su propio correo (no ven las otras direcciones).' } ),
			B.field( { label: 'Asunto', name: 'subject', value: rec.subject || '', span: true, placeholder: '[{marca}] {nombre} — {periodo}', help: 'Variables: {marca} {nombre} {sitio} {periodo} {desde} {hasta}.' } ),
			B.field( { label: 'Introducción', name: 'intro', type: 'textarea', value: rec.intro || '', span: true } ),
			h( 'div', { class: 'bxc-field bxc-span-2' }, h( 'span', { class: 'bxc-label' }, 'Secciones' ), picker ),
			h( 'div', { class: 'bxc-field bxc-span-2' }, h( 'span', { class: 'bxc-label' }, 'Adjuntos (además del informe en el cuerpo del correo)' ), fmts ),
			META.reports.length ? B.field( { label: 'Adjuntar también un informe de REPORTS (PDF)', name: 'report_id', type: 'select', value: rec.report_id || 0, span: true, options: [ { value: 0, label: '— Ninguno —' } ].concat( META.reports ) } ) : null,
			B.field( { label: 'Filas por tabla', name: 'rows', type: 'number', value: rec.rows || 10, attrs: { min: 3, max: 50 } } ),
			B.field( { label: 'No enviar si no hubo visitas', name: 'skip_empty', type: 'checkbox', value: rec.skip_empty !== false } ),
			h( 'div', { class: 'bxc-span-2' }, h( 'span', { class: 'bxc-label' }, 'Segmento (opcional)' ) ),
			B.field( { label: 'utm_campaign', name: 'f_utm_campaign', value: flt.utm_campaign || '' } ),
			B.field( { label: 'utm_source', name: 'f_utm_source', value: flt.utm_source || '' } ),
			B.field( { label: 'Canal', name: 'f_channel', type: 'select', value: flt.channel || '', options: [ { value: '', label: 'Todos' } ].concat( META.channels ) } ),
			B.field( { label: 'Página vista (* = prefijo)', name: 'f_path', value: flt.path || '' } ),
			META.core ? B.clientPicker( { value: rec.client_id || 0, label: 'Cliente (informe para)' } ) : null
		);
		const sync = () => {
			const f = form.querySelector( '[name="frequency"]' ).value;
			form.querySelectorAll( '[data-f]' ).forEach( ( el ) => { el.hidden = ! el.dataset.f.split( ' ' ).includes( f ); } );
		};
		form.querySelector( '[name="frequency"]' ).addEventListener( 'change', sync );
		sync();
		form.collect = () => {
			const d = B.formData( form );
			const filters = {};
			[ 'utm_campaign', 'utm_source', 'channel', 'path' ].forEach( ( k ) => { if ( d[ 'f_' + k ] ) filters[ k ] = d[ 'f_' + k ]; delete d[ 'f_' + k ]; } );
			Object.keys( flt ).forEach( ( k ) => { if ( ! [ 'utm_campaign', 'utm_source', 'channel', 'path' ].includes( k ) ) filters[ k ] = flt[ k ]; } );
			d.filters = filters;
			d.sections = picker.value();
			d.formats = Array.from( fmts.querySelectorAll( 'input:checked' ) ).map( ( i ) => i.value );
			d.client_id = d.client_id || 0;
			return d;
		};
		return form;
	}
	function scheduleModal( rec, id, onSaved ) {
		return recordModal( { title: id ? 'Editar envío programado' : 'Nuevo envío programado', form: scheduleForm( rec ), endpoint: A( 'schedules/items' ), id, onSaved } );
	}
	async function previewModal( r ) {
		const fr = h( 'iframe', { class: 'bxc-st-preview', sandbox: '', title: 'Vista previa' } );
		B.modal( { title: 'Vista previa · ' + r.name, size: 'lg', body: fr } );
		const res = await fetch( B.restUrl( A( 'schedules/items/' ) + r.id + '/preview' ), { credentials: 'same-origin' } );
		fr.srcdoc = await res.text();
	}
	function deliveriesModal( r ) {
		B.modal( { title: 'Historial de envíos · ' + r.name, size: 'lg', body: B.dataList( { endpoint: A( 'schedules/items/' ) + r.id + '/deliveries', search: false, perPage: 15, columns: [
			{ key: 'created_at', label: 'Fecha', render: ( d ) => fmt.datetime( d.created_at ) },
			{ key: 'status', label: 'Resultado', render: ( d ) => B.statusBadge( d.status, { sent: [ 'success', 'Enviado' ], partial: [ 'warning', 'Parcial' ], failed: [ 'critical', 'Fallido' ], skipped: [ '', 'Omitido' ] } ) },
			{ key: 'trigger_type', label: 'Origen', render: ( d ) => ( { cron: 'Programado', manual: 'Manual', test: 'Prueba' } )[ d.trigger_type ] || d.trigger_type },
			{ key: 'period_from', label: 'Período', render: ( d ) => d.period_from ? d.period_from + ' → ' + d.period_to : '—' },
			{ key: 'recipients', label: 'Destinatarios', render: ( d ) => h( 'span', { class: 'bxc-small bxc-truncate', title: d.recipients }, d.recipients ) },
			{ key: 'error', label: 'Detalle', render: ( d ) => h( 'span', { class: 'bxc-small' }, [ d.attachments, d.error ].filter( Boolean ).join( ' · ' ) || '—' ) },
		], empty: { icon: 'mail', title: 'Aún no hay envíos' } } ) } );
	}
	view( 'schedules', { title: 'Envíos programados', async render( ctx ) {
		await meta();
		let list;
		const add = o.remote || ! META.caps.reports ? null : h( 'button', { class: 'bxc-btn', type: 'button', onclick: () => scheduleModal( { formats: [ 'xlsx' ], skip_empty: true, rows: 10, preset: 'auto', compare: 'previous', frequency: 'weekly', weekday: 1, hour: 8 }, null, () => list.reload() ) }, icon( 'plus', 16 ), 'Nuevo envío' );
		head( ctx, R( 'schedules' ), 'Envíos programados', o.remote ? 'Informes automáticos que el sitio conectado envía por correo (solo lectura).' : 'Informes automáticos por correo con adjuntos CSV/Excel/PDF.', add ? [ add ] : null );
		if ( ! o.remote ) ctx.el.append( note( 'Los correos salen por wp_mail(): configure un SMTP en el sitio para una entrega fiable. Las ejecuciones dependen del Scheduler del Core (WP-Cron o cron real con WP-CLI).' ) );
		list = B.dataList( {
			endpoint: A( 'schedules/items' ),
			filters: [ { name: 'status', label: 'Estado', options: [ { value: 'active', label: 'Activos' }, { value: 'paused', label: 'En pausa' } ] } ],
			columns: [
				{ key: 'name', label: 'Envío', render: ( r ) => h( 'div', null, h( 'strong', null, r.name ), h( 'div', { class: 'bxc-small bxc-muted' }, r.when_label ) ) },
				{ key: 'recipients', label: 'Destinatarios', render: ( r ) => h( 'span', { class: 'bxc-small', title: r.recipients }, r.recipients_count + ' destinatario' + ( r.recipients_count === 1 ? '' : 's' ) ) },
				{ key: 'next_run_at', label: 'Próximo envío', render: ( r ) => r.next_run_at ? fmt.datetime( r.next_run_at ) : '—' },
				{ key: 'last', label: 'Último', render: ( r ) => r.last ? h( 'span', null, B.statusBadge( r.last.status, { sent: [ 'success', 'Enviado' ], partial: [ 'warning', 'Parcial' ], failed: [ 'critical', 'Fallido' ], skipped: [ '', 'Omitido' ] } ), h( 'div', { class: 'bxc-small bxc-muted' }, fmt.datetime( r.last.at ) ) ) : '—' },
				{ key: 'status', label: 'Estado', render: ( r ) => B.statusBadge( r.status ) },
				{ key: 'a', label: '', render: ( r ) => B.dropdown( { items: o.remote ? [
					{ label: 'Vista previa', icon: 'eye', onClick: () => previewModal( r ) },
					{ label: 'Historial', icon: 'clock', onClick: () => deliveriesModal( r ) },
				] : [
					{ label: 'Editar', icon: 'edit', onClick: () => scheduleModal( r, r.id, () => list.reload() ) },
					{ label: 'Vista previa', icon: 'eye', onClick: () => previewModal( r ) },
					{ label: 'Enviar prueba a mi correo…', icon: 'mail', onClick: async () => { const em = window.prompt( 'Correo para la prueba:', '' ); if ( em ) api( A( 'schedules/items/' ) + r.id + '/send', { method: 'POST', body: { test_email: em } } ).then( ( x ) => B.toast( x.status === 'sent' ? 'Prueba enviada.' : 'No se pudo enviar: ' + ( x.error || x.status ), x.status === 'sent' ? 'success' : 'critical' ) ).catch( B.errorToast ); } },
					{ label: 'Enviar ahora a los destinatarios', icon: 'play', onClick: async () => { if ( await B.confirm( { title: 'Enviar ahora', message: 'Se enviará el informe a ' + r.recipients_count + ' destinatario(s).', confirmLabel: 'Enviar' } ) ) api( A( 'schedules/items/' ) + r.id + '/send', { method: 'POST' } ).then( ( x ) => { B.toast( x.status === 'sent' ? 'Informe enviado.' : 'Resultado: ' + x.status + ( x.error ? ' — ' + x.error : '' ), x.status === 'sent' ? 'success' : 'warning' ); list.reload(); } ).catch( B.errorToast ); } },
					{ label: 'Historial', icon: 'clock', onClick: () => deliveriesModal( r ) },
					{ label: 'Duplicar', icon: 'copy', onClick: () => api( A( 'schedules/items/' ) + r.id + '/duplicate', { method: 'POST' } ).then( () => list.reload() ).catch( B.errorToast ) },
					'sep',
					{ label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( await B.confirm( { title: 'Eliminar envío programado', danger: true, confirmLabel: 'Eliminar' } ) ) api( A( 'schedules/items/' ) + r.id, { method: 'DELETE' } ).then( () => list.reload() ).catch( B.errorToast ); } },
				] } ) },
			],
			empty: { icon: 'mail', title: 'Sin envíos programados', text: 'Ejemplo: cada lunes a las 08:00, la semana anterior a cliente@empresa.cl con Excel adjunto.' },
		} );
		ctx.el.append( list );
	} } );

	/* ------------------------------------------------------------------ Conexión con DATA-VIEWER (solo en el sitio medido) */
	async function remoteCard() {
		const body = h( 'div', { class: 'bxc-stack' } );
		const draw = ( s, key ) => {
			B.clear( body );
			const enabled = h( 'input', { type: 'checkbox', checked: s.enabled, disabled: ! s.has_key } );
			const leads = h( 'input', { type: 'checkbox', checked: s.leads } );
			const ips = h( 'input', { class: 'bxc-input', value: s.allowed_ips, placeholder: '203.0.113.10, 198.51.100.7', 'aria-label': 'IP autorizadas' } );
			const save = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, icon( 'check', 16 ), 'Guardar' );
			save.addEventListener( 'click', () => B.withLoading( save, async () => {
				try { draw( await api( A( 'remote' ), { method: 'PUT', body: { enabled: enabled.checked, leads: leads.checked, allowed_ips: ips.value } } ) ); B.toast( 'Conexión actualizada.', 'success' ); } catch ( e ) { B.errorToast( e ); }
			} ) );
			const gen = h( 'button', { class: 'bxc-btn', type: 'button' }, icon( 'shield', 16 ), s.has_key ? 'Rotar clave' : 'Generar clave' );
			gen.addEventListener( 'click', async () => {
				if ( s.has_key && ! await B.confirm( { title: 'Rotar clave', message: 'La clave actual deja de funcionar de inmediato: deberá pegar la nueva en DATA-VIEWER.', confirmLabel: 'Rotar' } ) ) return;
				B.withLoading( gen, async () => { try { const r = await api( A( 'remote/key' ), { method: 'POST' } ); draw( r, r.key ); } catch ( e ) { B.errorToast( e ); } } );
			} );
			const revoke = s.has_key ? h( 'button', { class: 'bxc-btn bxc-btn--ghost', type: 'button' }, icon( 'trash', 16 ), 'Revocar' ) : null;
			if ( revoke ) revoke.addEventListener( 'click', async () => {
				if ( ! await B.confirm( { title: 'Revocar clave', message: 'DATA-VIEWER dejará de ver los datos de este sitio.', danger: true, confirmLabel: 'Revocar' } ) ) return;
				try { draw( await api( A( 'remote/key' ), { method: 'DELETE' } ) ); } catch ( e ) { B.errorToast( e ); }
			} );
			const copy = ( v ) => h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => { try { navigator.clipboard.writeText( v ); B.toast( 'Copiado.', 'success' ); } catch ( e ) {} } }, icon( 'copy', 14 ), 'Copiar' );
			body.append( ...[
				h( 'p', { class: 'bxc-muted' }, 'Permite que BXC DATA-VIEWER (en el sitio de la agencia) vea, en solo lectura, todo lo que mide STATS en este sitio. Las consultas van firmadas y se ejecutan con los permisos del usuario que genera la clave.' ),
				s.https ? null : h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), 'El sitio no usa HTTPS: la conexión remota se rechazará.' ),
				h( 'dl', { class: 'bxc-dl' },
					h( 'dt', null, 'URL del sitio' ), h( 'dd', null, h( 'code', { class: 'bxc-mono' }, s.url ), ' ', copy( s.url ) ),
					h( 'dt', null, 'UID del sitio' ), h( 'dd', null, h( 'code', { class: 'bxc-mono' }, s.uid ), ' ', copy( s.uid ) ),
					h( 'dt', null, 'Clave' ), h( 'dd', null, s.has_key ? h( 'span', null, h( 'code', { class: 'bxc-mono' }, 'bxcst_' + s.kid + '_…' ), h( 'span', { class: 'bxc-muted bxc-small' }, ' · ' + ( s.user ? 'usuario ' + s.user + ' · ' : '' ) + ( s.created_at ? fmt.datetime( s.created_at ) : '' ) ) ) : h( 'span', { class: 'bxc-muted' }, 'Sin clave' ) ),
					h( 'dt', null, 'Último acceso' ), h( 'dd', null, s.last_at ? fmt.datetime( s.last_at ) + ' · ' + s.last_ip : '—' )
				),
				key ? h( 'div', { class: 'bxc-alert bxc-alert--success' }, h( 'div', { class: 'bxc-stack' }, h( 'strong', null, 'Copie la clave ahora: no se volverá a mostrar.' ), h( 'code', { class: 'bxc-mono', style: { wordBreak: 'break-all' } }, key ), copy( key ) ) ) : null,
				h( 'label', { class: 'bxc-check' }, enabled, 'Conexión activa' ),
				h( 'label', { class: 'bxc-check' }, leads, 'Compartir leads (nombre, correo y teléfono) con DATA-VIEWER' ),
				h( 'div', { class: 'bxc-field' }, h( 'label', { class: 'bxc-label' }, 'IP autorizadas (opcional, separadas por coma)' ), ips ),
				h( 'div', { class: 'bxc-row' }, gen, save, revoke )
			].filter( Boolean ) );
		};
		try { draw( await api( A( 'remote' ) ) ); } catch ( e ) { body.append( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, e.message ) ); }
		return card( 'Conexión con DATA-VIEWER', body );
	}

	/* ------------------------------------------------------------------ Ajustes */
	if ( ! o.remote ) view( 'settings', { title: 'Ajustes de estadísticas', async render( ctx ) {
		await meta();
		head( ctx, R( 'settings' ), 'Ajustes', 'Medición, privacidad, eventos automáticos, leads y retención.' );
		const s = await api( A( 'settings' ) );
		const chk = ( name, label, help ) => B.field( { label, name, type: 'checkbox', value: !! s[ name ], help, span: true } );
		const group = ( key, labels ) => h( 'div', { class: 'bxc-st-checks bxc-span-2', 'data-group': key }, Object.entries( labels ).map( ( [ k, l ] ) => h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', value: k, checked: !! ( s[ key ] || {} )[ k ] } ), l, key === 'lead_sources' && ( s.detected_forms || [] ).includes( k ) ? h( 'span', { class: 'bxc-badge bxc-badge--success' }, 'detectado' ) : null ) ) );
		const form = h( 'form', { class: 'bxc-stack', onsubmit: ( e ) => e.preventDefault() },
			card( 'Medición', h( 'div', { class: 'bxc-form-grid' },
				chk( 'tracking', 'Medición activa', 'Inserta el script ligero (≈ 6 KB, defer) en todas las páginas públicas.' ),
				B.field( { label: 'Identificación de visitantes', name: 'identity', type: 'select', value: s.identity, options: [ { value: 'cookieless', label: 'Sin cookies (hash diario, máxima privacidad)' }, { value: 'first_party', label: 'Identificador propio en el navegador (nuevos vs recurrentes)' } ], help: 'El identificador propio usa localStorage: puede requerir consentimiento según su legislación.' } ),
				B.field( { label: 'Consentimiento', name: 'consent', type: 'select', value: s.consent, options: [ { value: 'none', label: 'No requerido' }, { value: 'wp_consent_api', label: 'WP Consent API (plugins de cookies compatibles)' }, { value: 'require', label: 'Esperar bxcStats.consent(true)' } ] } ),
				chk( 'respect_dnt', 'Respetar Do Not Track / Global Privacy Control' ),
				chk( 'exclude_logged_in', 'Excluir usuarios conectados' ),
				chk( 'fill_utm_fields', 'Rellenar campos utm_* y gclid de los formularios (como BXC-Stats 1.x)', 'Inputs con name, id o class utm_source, utm_medium, utm_campaign, utm_term, utm_content, utm_origin, gclid.' ),
				B.field( { label: 'Tiempo de sesión (minutos de inactividad)', name: 'session_timeout', type: 'number', value: s.session_timeout, attrs: { min: 5, max: 240 } } ),
				B.field( { label: 'Moneda de los valores', name: 'currency', value: s.currency, attrs: { maxlength: 3 } } ),
				B.field( { label: 'IP excluidas (una por línea; prefijo terminado en . o CIDR)', name: 'exclude_ips', type: 'textarea', value: s.exclude_ips } ),
				B.field( { label: 'Rutas excluidas (prefijos)', name: 'exclude_paths', type: 'textarea', value: s.exclude_paths } ),
				B.field( { label: 'Dominios adicionales propios (no cuentan como referencia)', name: 'allowed_hosts', type: 'textarea', value: s.allowed_hosts, placeholder: 'tienda.midominio.cl' } ),
				B.field( { label: 'Cabecera de país del CDN (opcional)', name: 'country_header', value: s.country_header, placeholder: 'CF_IPCOUNTRY', help: 'Detecta automáticamente Cloudflare, CloudFront y Fastly.' } ),
				META.core ? h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Cliente dueño de este sitio' ), B.clientPicker( { name: 'client_id', value: s.client_id, label: 'Para informes de REPORTS por cliente' } ) ) : null
			) ),
			card( 'Eventos automáticos', h( 'div', { class: 'bxc-stack' }, group( 'auto', s.auto_labels ), B.field( { label: 'Extensiones de descarga', name: 'download_ext', value: s.download_ext } ) ) ),
			card( 'Leads (datos personales)', h( 'div', { class: 'bxc-form-grid' },
				chk( 'leads', 'Guardar leads con nombre, correo y teléfono (cifrados)', 'Sin activar, los formularios se registran solo como conversión «lead», sin datos personales.' ),
				h( 'div', { class: 'bxc-span-2' }, h( 'span', { class: 'bxc-label' }, 'Plugins de formularios y comercio' ), group( 'lead_sources', s.lead_labels ) ),
				B.field( { label: 'Campos de nombre', name: 'lead_name_fields', type: 'textarea', value: s.lead_name_fields, span: true } ),
				B.field( { label: 'Campos de correo', name: 'lead_email_fields', type: 'textarea', value: s.lead_email_fields } ),
				B.field( { label: 'Campos de teléfono', name: 'lead_phone_fields', type: 'textarea', value: s.lead_phone_fields } ),
				chk( 'lead_extra', 'Guardar también los demás campos (nunca contraseñas, tarjetas, RUT/DNI ni similares)' ),
				B.field( { label: 'Conservar leads (días)', name: 'lead_retention_days', type: 'number', value: s.lead_retention_days, attrs: { min: 7, max: 1825 } } )
			) ),
			card( 'Retención y alertas', h( 'div', { class: 'bxc-form-grid' },
				B.field( { label: 'Detalle de visitas y eventos (días)', name: 'raw_retention_days', type: 'number', value: s.raw_retention_days, attrs: { min: 30, max: 1100 }, help: 'Permite filtros, embudos y registros. Después se conservan agregados diarios.' } ),
				B.field( { label: 'Agregados diarios (días)', name: 'daily_retention_days', type: 'number', value: s.daily_retention_days, attrs: { min: 90, max: 3650 } } ),
				chk( 'anomaly_alerts', META.core ? 'Avisar de picos o caídas de tráfico (notificación de la suite)' : 'Avisar de picos o caídas de tráfico (las caídas, también por correo a los administradores)' ),
				B.field( { label: 'Umbral de variación (%)', name: 'anomaly_threshold', type: 'number', value: s.anomaly_threshold, attrs: { min: 10, max: 500 } } ),
				B.field( { label: 'Mínimo de sesiones diarias para alertar', name: 'anomaly_min_sessions', type: 'number', value: s.anomaly_min_sessions, attrs: { min: 1 } } ),
				B.field( { label: 'Máximo de destinatarios por envío', name: 'max_recipients', type: 'number', value: s.max_recipients, attrs: { min: 1, max: 50 } } )
			) )
		);
		const save = h( 'button', { class: 'bxc-btn', type: 'button' }, icon( 'check', 16 ), 'Guardar ajustes' );
		save.addEventListener( 'click', () => B.withLoading( save, async () => {
			const d = B.formData( form );
			[ 'auto', 'lead_sources' ].forEach( ( g ) => {
				d[ g ] = {};
				form.querySelectorAll( '[data-group="' + g + '"] input' ).forEach( ( i ) => { d[ g ][ i.value ] = i.checked; } );
			} );
			try {
				await api( A( 'settings' ), { method: 'PUT', body: d } );
				META = METAS[ AB ] = null;
				B.toast( 'Ajustes guardados.', 'success' );
			} catch ( e ) { B.errorToast( e ); }
		} ) );
		ctx.el.append( form, h( 'div', { class: 'bxc-form-actions' }, save ) );

		// Importación desde BXC-Stats 1.x.
		const mig = s.legacy || {};
		if ( mig.available ) {
			const withLeads = h( 'input', { type: 'checkbox' } );
			const start = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', disabled: mig.status === 'running' }, icon( 'upload', 16 ), mig.status === 'done' ? 'Volver a importar lo nuevo' : 'Importar' );
			const info = h( 'p', null, num( mig.rows ) + ' registros (' + num( mig.forms ) + ' formularios) en la tabla de BXC-Stats 1.x. Estado: ' + ( { idle: 'sin importar', running: 'importando… (' + num( mig.imported ) + ')', done: 'importado (' + num( mig.imported ) + ' registros, ' + num( mig.leads ) + ' leads)' }[ mig.status ] || mig.status ) + '.' );
			start.addEventListener( 'click', () => B.withLoading( start, async () => {
				try { await api( A( 'migration' ), { method: 'POST', body: { with_leads: withLeads.checked } } ); B.toast( 'Importación iniciada en segundo plano.', 'success' ); start.disabled = true; } catch ( e ) { B.errorToast( e ); }
			} ) );
			ctx.el.append( card( 'Importar datos de BXC-Stats 1.x', h( 'div', { class: 'bxc-stack' }, info, mig.legacy_active ? h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), 'BXC-Stats 1.x sigue activo: desactívelo para no duplicar mediciones.' ) : null, h( 'label', { class: 'bxc-check' }, withLeads, 'Importar también nombre, correo y teléfono de los formularios (se cifran)' ), start ) ) );
		}
		ctx.el.append( await remoteCard() );
		ctx.el.append( card( 'Integración para desarrolladores', h( 'div', { class: 'bxc-stack bxc-small' },
			h( 'p', null, 'Navegador: ', h( 'code', { class: 'bxc-mono' }, "bxcStats.track('clave', { label: 'texto', value: 100 })" ) ),
			h( 'p', null, 'PHP: ', h( 'code', { class: 'bxc-mono' }, "do_action( 'bxc_stats_track', 'clave', [ 'label' => 'texto', 'value' => 100 ] );" ) ),
			META.core ? h( 'p', null, 'Otros módulos: ', h( 'code', { class: 'bxc-mono' }, "bxc_core_service( 'stats.query' )->overview( [ 'preset' => 'last_30' ] )" ) ) : h( 'p', null, 'Otros plugins: ', h( 'code', { class: 'bxc-mono' }, "( new \\BXC\\Stats\\Api() )->overview( [ 'preset' => 'last_30' ] )" ) ),
			h( 'p', null, 'Eventos (hooks bxc_event_*): stats.conversion, stats.lead.created, stats.report.sent, stats.report.failed, stats.anomaly.' )
		) ) );
		ctx.el.append( card( 'Funcionamiento', h( 'div', { class: 'bxc-stack bxc-small' },
			h( 'p', null, META.core ? 'Integrado en BXC Agency Suite: permisos, notificaciones, auditoría, clientes y REPORTS de la suite, y conexión con DATA-VIEWER.' : 'Modo independiente: funciona sin BXC Agency Core. Al activar el Core (1.5.0 o superior) STATS se integra en la suite sin perder datos.' ),
			h( 'p', null, 'Tareas en segundo plano (agregados diarios, envíos programados, limpieza, alertas): ' + ( { action_scheduler: 'Action Scheduler de la suite.', system: 'cron del sistema (DISABLE_WP_CRON activo).', wp_cron: 'WP-Cron, que se ejecuta con las visitas. Para envíos puntuales en sitios con poco tráfico, configure un cron real del sistema que llame a wp-cron.php.' }[ META.cron ] || '' ) )
		) ) );
	} } );

	/* ------------------------------------------------------------------ Vista: Actividad (modo independiente; con el Core se usa su auditoría) */
	if ( ! o.remote ) view( 'activity', { title: 'Actividad', async render( ctx ) {
		await meta();
		head( ctx, R( 'activity' ), 'Actividad', 'Consultas y exportaciones de leads, cambios de ajustes, envíos, avisos y errores (últimas 300 entradas).' );
		const KIND = { audit: [ 'info', 'Auditoría' ], notice: [ 'warning', 'Aviso' ], error: [ 'critical', 'Error' ] };
		ctx.el.append( card( 'Registro', B.dataList( {
			endpoint: A( 'activity' ),
			search: false,
			filters: [ { name: 'kind', label: 'Tipo', options: [ { value: 'audit', label: 'Auditoría' }, { value: 'notice', label: 'Avisos' }, { value: 'error', label: 'Errores' } ] } ],
			columns: [
				{ key: 'at', label: 'Fecha', render: ( r ) => h( 'span', { class: 'bxc-small' }, B.fmt.datetime( r.at ) ) },
				{ key: 'kind', label: 'Tipo', render: ( r ) => B.statusBadge( r.kind, KIND ) },
				{ key: 'message', label: 'Detalle', render: ( r ) => h( 'div', null, r.message, r.detail ? h( 'div', { class: 'bxc-small bxc-muted' }, r.detail ) : null ) },
				{ key: 'user_name', label: 'Usuario' },
			],
			empty: { icon: 'shield', title: 'Sin actividad registrada', text: 'Aquí aparecerán las acciones sobre leads, ajustes y envíos.' },
		} ) ) );
	} } );

}
}() );
