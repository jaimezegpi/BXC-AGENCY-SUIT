/* BXC TIMEUP — panel de comando, monitores, informes e incidentes */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const SVG = 'http://www.w3.org/2000/svg';
	const STATE = { pending: [ 'info', 'Pendiente' ], up: [ 'success', 'Operativo' ], degraded: [ 'warning', 'Con problemas' ], down: [ 'critical', 'Caído' ], paused: [ '', 'En pausa' ] };
	const SEV = { info: [ 'info', 'Info' ], warning: [ 'warning', 'Advertencia' ], critical: [ 'critical', 'Crítico' ] };
	const RES = { ok: [ 'success', 'Correcto', 'check' ], warn: [ 'warning', 'Aviso', 'alert' ], fail: [ 'critical', 'Fallo', 'x' ], skip: [ '', 'No aplica', 'info' ] };
	const badge = ( s ) => B.statusBadge( s, STATE );
	const sevBadge = ( s ) => B.statusBadge( s, SEV );
	const ms = ( v ) => ( v === null || v === undefined ? '—' : fmt.number( v ) + ' ms' );
	const pct = ( v ) => ( v === null || v === undefined ? '—' : String( v ).replace( '.', ',' ) + ' %' );
	let META = null;
	const meta = async () => ( META = META || await api( 'timeup/meta' ) );

	function ago( iso ) {
		if ( ! iso ) return '—';
		const s = Math.round( ( Date.now() - new Date( iso ).getTime() ) / 1000 );
		const abs = Math.abs( s );
		const txt = abs < 60 ? abs + ' s' : abs < 3600 ? Math.round( abs / 60 ) + ' min' : abs < 86400 ? Math.round( abs / 3600 ) + ' h' : Math.round( abs / 86400 ) + ' d';
		return s >= 0 ? 'hace ' + txt : 'en ' + txt;
	}
	function dur( s ) {
		const m = Math.max( 1, Math.round( s / 60 ) );
		return m < 60 ? m + ' min' : m < 1440 ? Math.floor( m / 60 ) + ' h ' + ( m % 60 ) + ' min' : Math.floor( m / 1440 ) + ' d ' + Math.floor( ( m % 1440 ) / 60 ) + ' h';
	}
	const dot = ( state ) => h( 'span', { class: 'bxc-tu-dot bxc-tu-dot--' + state, 'aria-hidden': 'true' } );
	const svg = ( tag, attrs ) => { const e = document.createElementNS( SVG, tag ); Object.entries( attrs ).forEach( ( [ k, v ] ) => e.setAttribute( k, v ) ); return e; };

	/** Barras de estado de las últimas inspecciones (más antigua a la izquierda). */
	function strip( states, n = 30 ) {
		const arr = ( states || [] ).slice( -n );
		const pad = Array( Math.max( 0, n - arr.length ) ).fill( 'none' );
		return h( 'div', { class: 'bxc-tu-strip', role: 'img', 'aria-label': 'Últimas inspecciones: ' + arr.filter( ( s ) => s === 'up' ).length + ' de ' + arr.length + ' operativas' }, pad.concat( arr ).map( ( s ) => h( 'span', { class: 'bxc-tu-strip__b bxc-tu-strip__b--' + s } ) ) );
	}

	/** Tiempo de respuesta con marcas de estado. points: [{t, ms, state}] */
	function responseChart( points, { height = 260, day = false, w = 1000 } = {} ) {
		const padL = 44, padB = 22, top = 10;
		const vals = points.map( ( p ) => p.ms ).filter( ( v ) => v !== null && v !== undefined );
		if ( ! points.length ) return h( 'div', { class: 'bxc-empty' }, icon( 'activity', 32 ), h( 'p', null, 'Aún no hay inspecciones en este período.' ) );
		const max = Math.max( 100, ...vals ) * 1.1;
		const x = ( i ) => padL + ( w - padL - 6 ) * ( points.length === 1 ? 0.5 : i / ( points.length - 1 ) );
		const y = ( v ) => top + ( height - top - padB ) * ( 1 - v / max );
		const s = svg( 'svg', { viewBox: `0 0 ${ w } ${ height }`, role: 'img', class: 'bxc-tu-chart', 'aria-label': 'Tiempo de respuesta: media ' + ( vals.length ? Math.round( vals.reduce( ( a, b ) => a + b, 0 ) / vals.length ) : 0 ) + ' ms' } );
		for ( let i = 0; i <= 4; i++ ) {
			const yy = top + ( height - top - padB ) * i / 4;
			s.appendChild( svg( 'line', { x1: padL, x2: w, y1: yy, y2: yy, class: 'bxc-chart-grid' } ) );
			const t = svg( 'text', { x: padL - 6, y: yy + 4, class: 'bxc-chart-label', 'text-anchor': 'end' } );
			t.textContent = Math.round( max * ( 4 - i ) / 4 );
			s.appendChild( t );
		}
		// Franjas de caída / degradación.
		points.forEach( ( p, i ) => {
			const st = p.state || ( p.availability !== undefined && p.availability !== null && p.availability < 99 ? ( p.availability < 95 ? 'down' : 'degraded' ) : 'up' );
			if ( st === 'down' || st === 'degraded' ) {
				const bw = Math.max( 3, ( w - padL ) / Math.max( 1, points.length ) );
				s.appendChild( svg( 'rect', { x: x( i ) - bw / 2, y: top, width: bw, height: height - top - padB, class: 'bxc-tu-band bxc-tu-band--' + st } ) );
			}
		} );
		let d = '', area = '', started = false, first = 0, last = 0;
		points.forEach( ( p, i ) => {
			if ( p.ms === null || p.ms === undefined ) { started = false; return; }
			d += ( started ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ',' + y( p.ms ).toFixed( 1 );
			if ( ! area ) first = i;
			area += ( area ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ',' + y( p.ms ).toFixed( 1 );
			last = i;
			started = true;
		} );
		if ( area ) s.appendChild( svg( 'path', { d: area + `L${ x( last ) },${ height - padB }L${ x( first ) },${ height - padB }Z`, class: 'bxc-tu-area' } ) );
		s.appendChild( svg( 'path', { d, class: 'bxc-tu-line' } ) );
		// Etiquetas de eje X (inicio, medio, fin).
		[ 0, Math.floor( ( points.length - 1 ) / 2 ), points.length - 1 ].filter( ( v, i, a ) => a.indexOf( v ) === i ).forEach( ( i ) => {
			const t = svg( 'text', { x: x( i ), y: height - 6, class: 'bxc-chart-label', 'text-anchor': i === 0 ? 'start' : i === points.length - 1 ? 'end' : 'middle' } );
			const dt = new Date( day ? points[ i ].t + 'T12:00:00' : points[ i ].t );
			t.textContent = day ? dt.toLocaleDateString( undefined, { day: 'numeric', month: 'short' } ) : dt.toLocaleString( undefined, { day: 'numeric', month: 'short', hour: '2-digit', minute: '2-digit' } );
			s.appendChild( t );
		} );
		// Puntos interactivos (tooltip nativo).
		if ( points.length <= 400 ) {
			points.forEach( ( p, i ) => {
				if ( p.ms === null || p.ms === undefined ) return;
				const c = svg( 'circle', { cx: x( i ), cy: y( p.ms ), r: 3, class: 'bxc-tu-pt bxc-tu-pt--' + ( p.state || 'up' ) } );
				const tt = svg( 'title', {} );
				tt.textContent = ( day ? fmt.date( p.t + 'T12:00:00Z' ) : fmt.datetime( p.t ) ) + ' · ' + p.ms + ' ms' + ( p.availability !== undefined ? ' · ' + pct( p.availability ) : '' );
				c.appendChild( tt );
				s.appendChild( c );
			} );
		}
		return h( 'div', { class: 'bxc-tu-chartwrap' }, s );
	}

	/** Barras diarias de disponibilidad. rows: [{day, availability, checks}] */
	function availabilityBars( rows, days = 30 ) {
		const map = Object.fromEntries( rows.map( ( r ) => [ r.day, r ] ) );
		const out = [];
		for ( let i = days - 1; i >= 0; i-- ) {
			const d = new Date( Date.now() - i * 86400000 ).toISOString().slice( 0, 10 );
			const r = map[ d ];
			const a = r ? r.availability : null;
			const cls = a === null ? 'none' : a >= 99.5 ? 'up' : a >= 95 ? 'degraded' : 'down';
			out.push( h( 'span', { class: 'bxc-tu-day bxc-tu-day--' + cls, title: fmt.date( d + 'T12:00:00Z' ) + ': ' + ( a === null ? 'sin datos' : pct( a ) + ' · ' + r.checks + ' inspecciones' ) } ) );
		}
		return h( 'div', { class: 'bxc-tu-days', role: 'img', 'aria-label': 'Disponibilidad diaria de los últimos ' + days + ' días' }, out );
	}

	function kpi( label, value, { tone = '', sub = '', iconName = '' } = {} ) {
		return h( 'div', { class: 'bxc-tu-kpi' + ( tone ? ' bxc-tu-kpi--' + tone : '' ) },
			h( 'div', { class: 'bxc-tu-kpi__label' }, iconName ? icon( iconName, 14 ) : null, label ),
			h( 'div', { class: 'bxc-tu-kpi__value' }, value ),
			sub ? h( 'div', { class: 'bxc-tu-kpi__sub' }, sub ) : null );
	}

	async function runNow( id, btn, after ) {
		return B.withLoading( btn, async () => {
			try {
				const r = await api( 'timeup/items/' + id + '/run', { method: 'POST' } );
				const st = r.result.state;
				B.toast( 'Inspección completada: ' + STATE[ st ][ 1 ] + ' · ' + r.result.message, st === 'up' ? 'success' : st === 'down' ? 'critical' : 'warning' );
				if ( after ) after( r );
			} catch ( e ) { B.errorToast( e ); }
		} );
	}

	/* ================================================================ Panel de comando */
	B.registerView( 'timeup', {
		title: 'Monitoreo',
		async render( ctx ) {
			const el = ctx.el;
			const root = h( 'div', { class: 'bxc-scope-dark bxc-tu-command' } );
			const filters = { state: '', q: '' };
			let data = null, timer = null;
			el.appendChild( root );
			root.appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );

			async function load( quiet ) {
				try {
					data = await api( 'timeup/overview' );
					draw();
				} catch ( e ) { if ( ! quiet ) B.errorToast( e ); }
			}
			function draw() {
				const k = data.kpis;
				B.clear( root );
				const actions = [
					h( 'span', { class: 'bxc-tu-live', 'aria-live': 'polite' }, h( 'span', { class: 'bxc-tu-live__dot' } ), 'En vivo · ', fmt.datetime( data.generated_at ) ),
					h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'timeup/incidents' ), 'data-route': 'timeup/incidents' }, icon( 'flag', 16 ), 'Incidentes', k.open_incidents ? h( 'span', { class: 'bxc-badge bxc-badge--critical' }, String( k.open_incidents ) ) : null ),
					B.can( 'bxc_timeup_edit' ) ? h( 'a', { class: 'bxc-btn', href: B.routeHref( 'timeup/new' ), 'data-route': 'timeup/new' }, icon( 'plus', 16 ), 'Nuevo monitor' ) : null,
				];
				root.appendChild( h( 'div', { class: 'bxc-tu-head' },
					h( 'div', null, h( 'div', { class: 'bxc-tu-eyebrow' }, icon( 'activity', 14 ), 'TIMEUP · Centro de monitoreo' ), h( 'h1', { class: 'bxc-tu-title' }, 'Estado de sus sitios' ) ),
					h( 'div', { class: 'bxc-row' }, actions ) ) );

				const overall = k.down ? 'down' : k.degraded ? 'degraded' : k.monitored ? 'up' : 'pending';
				root.appendChild( h( 'div', { class: 'bxc-tu-kpis' },
					h( 'div', { class: 'bxc-tu-kpi bxc-tu-kpi--hero bxc-tu-kpi--' + overall },
						h( 'div', { class: 'bxc-tu-pulse bxc-tu-pulse--' + overall }, dot( overall ) ),
						h( 'div', null, h( 'div', { class: 'bxc-tu-kpi__label' }, 'Estado general' ), h( 'div', { class: 'bxc-tu-kpi__value' }, overall === 'up' ? 'Todo operativo' : overall === 'pending' ? 'Sin monitores' : k.down ? k.down + ' caído' + ( k.down > 1 ? 's' : '' ) : k.degraded + ' con problemas' ),
							h( 'div', { class: 'bxc-tu-kpi__sub' }, k.up + ' de ' + k.monitored + ' operativos' + ( k.pending ? ' · ' + k.pending + ' pendientes' : '' ) ) ) ),
					kpi( 'Sitios monitoreados', fmt.number( k.monitored ), { iconName: 'activity', sub: k.paused ? k.paused + ' en pausa' : '' } ),
					kpi( 'Con incidencias', fmt.number( k.problems ), { tone: k.problems ? 'warning' : '', iconName: 'alert' } ),
					kpi( 'Alertas críticas', fmt.number( k.critical_alerts ), { tone: k.critical_alerts ? 'critical' : '', iconName: 'bell' } ),
					kpi( 'Respuesta media 24 h', ms( k.avg_ms_24h ), { iconName: 'clock' } ),
					kpi( 'Disponibilidad 30 d', pct( k.availability_30d ), { tone: k.availability_30d !== null && k.availability_30d < 99 ? 'warning' : 'success', iconName: 'shield' } )
				) );

				// Filtros + rejilla de monitores.
				const search = h( 'input', { class: 'bxc-input', type: 'search', placeholder: 'Buscar sitio o URL…', value: filters.q, 'aria-label': 'Buscar monitor' } );
				const chips = h( 'div', { class: 'bxc-tu-chips', role: 'group', 'aria-label': 'Filtrar por estado' } );
				const grid = h( 'div', { class: 'bxc-tu-grid' } );
				const counts = { '': data.monitors.length };
				data.monitors.forEach( ( m ) => ( counts[ m.state ] = ( counts[ m.state ] || 0 ) + 1 ) );
				[ [ '', 'Todos' ], [ 'down', 'Caídos' ], [ 'degraded', 'Con problemas' ], [ 'up', 'Operativos' ], [ 'paused', 'En pausa' ] ].forEach( ( [ v, l ] ) => {
					chips.appendChild( h( 'button', { class: 'bxc-tu-chip' + ( filters.state === v ? ' is-active' : '' ), type: 'button', 'aria-pressed': String( filters.state === v ), onclick: () => { filters.state = v; draw(); } }, v ? dot( v ) : null, l, h( 'span', { class: 'bxc-tu-chip__n' }, String( counts[ v ] || 0 ) ) ) );
				} );
				const fill = () => {
					B.clear( grid );
					const q = filters.q.toLowerCase();
					const order = { down: 0, degraded: 1, pending: 2, up: 3, paused: 4 };
					const list = data.monitors.filter( ( m ) => ( ! filters.state || m.state === filters.state ) && ( ! q || ( m.name + ' ' + m.url + ' ' + m.client_name ).toLowerCase().includes( q ) ) ).sort( ( a, b ) => order[ a.state ] - order[ b.state ] || a.name.localeCompare( b.name ) );
					if ( ! list.length ) {
						grid.appendChild( h( 'div', { class: 'bxc-tu-empty' }, icon( 'activity', 36 ), h( 'h3', null, data.monitors.length ? 'Ningún monitor coincide con el filtro' : 'Aún no hay monitores' ), data.monitors.length ? null : h( 'p', null, 'Agregue la URL de un sitio para empezar a vigilar su disponibilidad, tiempos, SSL y contenido.' ), ! data.monitors.length && B.can( 'bxc_timeup_edit' ) ? h( 'a', { class: 'bxc-btn', href: B.routeHref( 'timeup/new' ), 'data-route': 'timeup/new' }, icon( 'plus', 16 ), 'Crear el primer monitor' ) : null ) );
						return;
					}
					list.forEach( ( m ) => grid.appendChild( tile( m ) ) );
				};
				search.addEventListener( 'input', B.debounce( () => { filters.q = search.value; fill(); }, 200 ) );
				root.appendChild( h( 'div', { class: 'bxc-tu-toolbar' }, chips, h( 'div', { class: 'bxc-input-icon', style: { minWidth: '220px' } }, icon( 'search', 16 ), search ) ) );
				root.appendChild( grid );
				fill();

				// Columna inferior: evolución, actividad, próximas, incidentes.
				const evo = data.evolution;
				const evoPoints = evo.map( ( r ) => ( { t: r.day, ms: r.avg_ms, availability: r.availability } ) );
				root.appendChild( h( 'div', { class: 'bxc-tu-cols' },
					h( 'section', { class: 'bxc-tu-panel bxc-tu-span2' }, h( 'div', { class: 'bxc-tu-panel__head' }, h( 'h2', null, 'Evolución (30 días)' ), h( 'span', { class: 'bxc-tu-muted' }, 'Respuesta media diaria · franjas: días con caídas' ) ), responseChart( evoPoints, { day: true, height: 220, w: 1200 } ), availabilityBars( evo, 30 ) ),
					h( 'section', { class: 'bxc-tu-panel' }, h( 'div', { class: 'bxc-tu-panel__head' }, h( 'h2', null, 'Incidentes abiertos' ), h( 'a', { href: B.routeHref( 'timeup/incidents' ), 'data-route': 'timeup/incidents', class: 'bxc-tu-link' }, 'Ver todos' ) ),
						data.incidents.length ? h( 'ul', { class: 'bxc-tu-feed' }, data.incidents.map( ( i ) => h( 'li', null, h( 'span', { class: 'bxc-tu-sev bxc-tu-sev--' + i.severity } ), h( 'div', null, h( 'a', { href: B.routeHref( 'timeup/' + i.monitor_id ), 'data-route': 'timeup/' + i.monitor_id }, i.title ), h( 'div', { class: 'bxc-tu-muted' }, i.message ), h( 'div', { class: 'bxc-tu-muted' }, 'Desde ' + fmt.datetime( i.started_at ) + ' · ' + dur( i.duration_s ) ) ) ) ) ) : h( 'p', { class: 'bxc-tu-muted' }, 'Sin incidentes abiertos.' ) ),
					h( 'section', { class: 'bxc-tu-panel' }, h( 'div', { class: 'bxc-tu-panel__head' }, h( 'h2', null, 'Últimas inspecciones' ) ),
						data.latest.length ? h( 'ul', { class: 'bxc-tu-feed bxc-tu-feed--compact' }, data.latest.map( ( c ) => h( 'li', null, dot( c.state ), h( 'div', { class: 'bxc-grow' }, h( 'a', { href: B.routeHref( 'timeup/' + c.monitor_id ), 'data-route': 'timeup/' + c.monitor_id }, c.monitor_name ), h( 'div', { class: 'bxc-tu-muted' }, ( c.status_code ? 'HTTP ' + c.status_code + ' · ' : '' ) + ms( c.response_ms ) + ( c.manual ? ' · manual' : '' ) ) ), h( 'time', { class: 'bxc-tu-muted', datetime: c.checked_at, title: fmt.datetime( c.checked_at ) }, ago( c.checked_at ) ) ) ) ) : h( 'p', { class: 'bxc-tu-muted' }, 'Sin actividad.' ) ),
					h( 'section', { class: 'bxc-tu-panel' }, h( 'div', { class: 'bxc-tu-panel__head' }, h( 'h2', null, 'Próximas inspecciones' ) ),
						data.upcoming.length ? h( 'ul', { class: 'bxc-tu-feed bxc-tu-feed--compact' }, data.upcoming.map( ( u ) => h( 'li', null, icon( 'clock', 14 ), h( 'div', { class: 'bxc-grow' }, h( 'a', { href: B.routeHref( 'timeup/' + u.id ), 'data-route': 'timeup/' + u.id }, u.name ), h( 'div', { class: 'bxc-tu-muted' }, u.frequency ) ), h( 'time', { class: 'bxc-tu-muted', datetime: u.next_check_at }, new Date( u.next_check_at ) <= new Date() ? 'en cola' : ago( u.next_check_at ) ) ) ) ) : h( 'p', { class: 'bxc-tu-muted' }, 'No hay monitores activos.' ) )
				) );
			}
			function tile( m ) {
				const route = 'timeup/' + m.id;
				const run = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', type: 'button', 'aria-label': 'Inspeccionar ahora: ' + m.name, 'data-bxc-tooltip': 'Inspeccionar ahora' }, icon( 'refresh', 14 ) );
				run.onclick = ( e ) => { e.stopPropagation(); e.preventDefault(); runNow( m.id, run, () => load( true ) ); };
				return h( 'a', { class: 'bxc-tu-tile bxc-tu-tile--' + m.state, href: B.routeHref( route ), 'data-route': route },
					h( 'div', { class: 'bxc-tu-tile__top' }, dot( m.state ), h( 'div', { class: 'bxc-tu-tile__name' }, m.name, h( 'div', { class: 'bxc-tu-tile__url' }, m.url.replace( /^https?:\/\//, '' ) ) ), B.can( 'bxc_timeup_edit' ) && m.status === 'active' ? run : null ),
					h( 'div', { class: 'bxc-tu-tile__msg' }, m.status !== 'active' ? 'Monitor en pausa.' : m.last ? m.last.message : 'Esperando la primera inspección…' ),
					strip( m.recent ),
					h( 'div', { class: 'bxc-tu-tile__stats' },
						h( 'span', null, h( 'b', null, pct( m.availability ) ), ' 30 d' ),
						h( 'span', null, h( 'b', null, ms( m.last ? m.last.response_ms : null ) ) ),
						m.last && m.last.ssl_days !== null && m.last.ssl_days !== undefined ? h( 'span', { class: m.last.ssl_days < 15 ? 'bxc-tu-warn' : '' }, icon( 'shield', 12 ), ' ', m.last.ssl_days + ' d' ) : null,
						h( 'span', { class: 'bxc-tu-muted', title: m.last_check_at ? fmt.datetime( m.last_check_at ) : '' }, ago( m.last_check_at ) ) ),
					m.open_incidents ? h( 'div', { class: 'bxc-tu-tile__inc' }, icon( 'flag', 12 ), m.open_incidents + ' incidente' + ( m.open_incidents > 1 ? 's' : '' ) + ' abierto' + ( m.open_incidents > 1 ? 's' : '' ) ) : null,
					m.client_name ? h( 'div', { class: 'bxc-tu-muted bxc-small' }, m.client_name ) : null );
			}
			await load();
			timer = setInterval( () => { if ( ! document.hidden ) load( true ); }, 30000 );
			ctx.onCleanup( () => clearInterval( timer ) );
		},
	} );

	/* ================================================================ Editor */
	const GROUPS = [
		[ 'Disponibilidad', [ 'http', 'status', 'response_time', 'connection', 'redirects' ] ],
		[ 'Seguridad y certificados', [ 'ssl', 'ssl_expiry', 'headers', 'patterns' ] ],
		[ 'DNS y dominio', [ 'dns', 'domain' ] ],
		[ 'Contenido', [ 'content', 'html', 'unexpected' ] ],
	];
	async function editor( ctx, m ) {
		const M = await meta();
		const isNew = ! m;
		m = m || { name: '', url: '', status: 'active', frequency: '15m', checks: M.defaults.checks, config: M.defaults.config, alerts: M.defaults.alerts, tags: [], notes: '', client_id: 0, campaign_id: 0 };
		const defs = Object.fromEntries( M.checks.map( ( c ) => [ c.key, c ] ) );
		const err = h( 'div' );
		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, isNew ? 'Crear monitor' : 'Guardar cambios' );
		const test = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, icon( 'play', 16 ), 'Probar ahora' );
		const testOut = h( 'div' );
		const cfg = m.config, al = m.alerts;
		const sevOpts = M.severities.map( ( s ) => ( { value: s, label: SEV[ s ][ 1 ] } ) );
		const checkRow = ( key ) => {
			const d = defs[ key ];
			const locked = key === 'connection';
			return h( 'tr', null,
				h( 'td', null, h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', name: 'checks.' + key, checked: !! m.checks[ key ], disabled: locked } ), d.label ), locked ? h( 'div', { class: 'bxc-help' }, 'Siempre activo.' ) : null ),
				h( 'td', null, h( 'span', { class: 'bxc-badge' + ( d.impact === 'down' ? ' bxc-badge--critical' : d.impact === 'degraded' ? ' bxc-badge--warning' : '' ) }, d.impact === 'down' ? 'Caída' : d.impact === 'degraded' ? 'Degradación' : 'Informativo' ) ),
				h( 'td', null, h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', name: 'alerts.types.' + key, checked: !! al.types[ key ] } ), h( 'span', { class: 'bxc-sr-only' }, 'Alertar: ' + d.label ) ) ),
				h( 'td', null, h( 'select', { class: 'bxc-select bxc-select--sm', name: 'alerts.severity.' + key, 'aria-label': 'Severidad: ' + d.label }, sevOpts.map( ( o ) => h( 'option', { value: o.value, selected: o.value === al.severity[ key ] }, o.label ) ) ) ) );
		};
		const f = h( 'form', { class: 'bxc-stack', novalidate: true }, err,
			h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Sitio' ),
				h( 'div', { class: 'bxc-form-grid' },
					B.field( { label: 'Nombre', name: 'name', value: m.name, required: true, placeholder: 'Ej.: Sitio corporativo' } ),
					B.field( { label: 'URL', name: 'url', value: m.url, required: true, type: 'url', placeholder: 'https://www.ejemplo.com/', help: 'Página o enlace a vigilar (http/https). Las direcciones internas o privadas no se admiten.' } ),
					B.field( { label: 'Frecuencia', name: 'frequency', type: 'select', value: m.frequency, options: M.frequencies } ),
					B.field( { label: 'Estado', name: 'status', type: 'select', value: m.status, options: [ { value: 'active', label: 'Activo' }, { value: 'paused', label: 'En pausa' }, { value: 'archived', label: 'Archivado' } ] } ),
					B.clientPicker( { value: m.client_id } ),
					B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: m.campaign_id, label: 'Campaña (opcional)' } ),
					B.field( { label: 'Etiquetas', name: 'tags', value: ( m.tags || [] ).join( ', ' ), help: 'Separadas por coma.' } ),
					B.field( { label: 'Observaciones', name: 'notes', type: 'textarea', value: m.notes, span: true } ) ) ),
			h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Controles y alertas' ),
				h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Marque los controles a ejecutar en cada inspección y, por cada uno, si genera alerta y con qué severidad. Los controles de impacto "Caída" marcan el sitio como caído; los de "Degradación", con problemas.' ),
				h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table bxc-tu-checks' },
					h( 'thead', null, h( 'tr', null, h( 'th', null, 'Control' ), h( 'th', null, 'Impacto' ), h( 'th', null, 'Alertar' ), h( 'th', null, 'Severidad' ) ) ),
					GROUPS.map( ( [ g, keys ] ) => h( 'tbody', null, h( 'tr', { class: 'bxc-tu-group' }, h( 'th', { colspan: 4 }, g ) ), keys.map( checkRow ) ) ) ) ) ),
			h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Parámetros' ),
				h( 'div', { class: 'bxc-form-grid' },
					B.field( { label: 'Códigos HTTP esperados', name: 'config.expected_status', value: cfg.expected_status, help: 'Rangos o códigos separados por coma. Ej.: 200-299,301' } ),
					B.field( { label: 'Tiempo de respuesta máximo (ms)', name: 'config.max_response_ms', type: 'number', value: cfg.max_response_ms, attrs: { min: 100, max: 60000 } } ),
					B.field( { label: 'Tiempo de espera (s)', name: 'config.timeout', type: 'number', value: cfg.timeout, attrs: { min: 2, max: 30 } } ),
					B.field( { label: 'Confirmar caída tras N fallos', name: 'config.confirm_after', type: 'number', value: cfg.confirm_after, attrs: { min: 1, max: 10 }, help: 'Evita falsas alarmas por fallos puntuales.' } ),
					B.field( { label: 'Avisar SSL con (días)', name: 'config.ssl_warn_days', type: 'number', value: cfg.ssl_warn_days, attrs: { min: 1, max: 120 } } ),
					B.field( { label: 'Avisar dominio con (días)', name: 'config.domain_warn_days', type: 'number', value: cfg.domain_warn_days, attrs: { min: 1, max: 365 } } ),
					B.field( { label: 'Redirecciones máximas', name: 'config.max_redirects', type: 'number', value: cfg.max_redirects, attrs: { min: 0, max: 10 } } ),
					B.field( { label: 'URL final esperada (opcional)', name: 'config.expected_final', value: cfg.expected_final, help: 'Destino tras las redirecciones.' } ),
					B.field( { label: 'Texto que debe aparecer', name: 'config.keyword', value: cfg.keyword } ),
					B.field( { label: 'Texto que no debe aparecer', name: 'config.keyword_absent', value: cfg.keyword_absent, help: 'Ej.: "Error de base de datos".' } ),
					B.field( { label: 'Umbral de cambio de contenido (%)', name: 'config.content_threshold', type: 'number', value: cfg.content_threshold, attrs: { min: 0, max: 100, step: 0.5 } } ),
					B.field( { label: 'Ignorar en comparación (regex)', name: 'config.ignore_pattern', value: cfg.ignore_pattern, help: 'Partes dinámicas: fechas, contadores. Ej.: \\d{2}:\\d{2}' } ) ) ),
			h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Notificaciones' ),
				h( 'div', { class: 'bxc-form-grid' },
					B.field( { label: 'Alertas activas', name: 'alerts.enabled', type: 'checkbox', value: al.enabled } ),
					B.field( { label: 'Notificación interna en la suite', name: 'alerts.internal', type: 'checkbox', value: al.internal } ),
					B.field( { label: 'Aviso de recuperación', name: 'alerts.recovery', type: 'checkbox', value: al.recovery } ),
					B.field( { label: 'Recordatorio mientras persista', name: 'alerts.repeat', type: 'select', value: String( al.repeat ), options: [ [ 0, 'Nunca' ], [ 15, 'Cada 15 min' ], [ 30, 'Cada 30 min' ], [ 60, 'Cada hora' ], [ 180, 'Cada 3 h' ], [ 360, 'Cada 6 h' ], [ 720, 'Cada 12 h' ], [ 1440, 'Cada día' ] ].map( ( [ v, l ] ) => ( { value: String( v ), label: l } ) ) } ),
					B.field( { label: 'Correos adicionales', name: 'alerts.email', value: al.email, span: true, help: 'Hasta 5, separados por coma. Las notificaciones internas llegan a quienes pueden ver el monitoreo.' } ) ) ),
			testOut,
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( isNew ? 'timeup' : 'timeup/' + m.id ), 'data-route': isNew ? 'timeup' : 'timeup/' + m.id }, 'Cancelar' ), test, save )
		);
		const body = () => {
			const d = B.formData( f );
			const out = { name: d.name, url: d.url, frequency: d.frequency, status: d.status, client_id: d.client_id, tags: d.tags, notes: d.notes, checks: {}, config: {}, alerts: { types: {}, severity: {} } };
			if ( d.campaign_id !== undefined ) out.campaign_id = d.campaign_id;
			Object.entries( d ).forEach( ( [ k, v ] ) => {
				const p = k.split( '.' );
				if ( p[ 0 ] === 'checks' ) out.checks[ p[ 1 ] ] = v;
				else if ( p[ 0 ] === 'config' ) out.config[ p[ 1 ] ] = v;
				else if ( p[ 0 ] === 'alerts' && p.length === 3 ) out.alerts[ p[ 1 ] ][ p[ 2 ] ] = v;
				else if ( p[ 0 ] === 'alerts' ) out.alerts[ p[ 1 ] ] = v;
			} );
			out.checks.connection = true;
			return out;
		};
		test.onclick = () => B.withLoading( test, async () => {
			B.clear( testOut );
			try {
				const r = await api( 'timeup/preview', { method: 'POST', body: body() } );
				testOut.appendChild( h( 'div', { class: 'bxc-card bxc-stack' }, h( 'div', { class: 'bxc-row bxc-between' }, h( 'h2', { class: 'bxc-h3' }, 'Resultado de la prueba' ), badge( r.state ) ), h( 'p', { style: { margin: 0 } }, r.message ), resultsTable( r.results, defs ) ) );
			} catch ( e ) {
				testOut.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
			}
		} );
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			B.withLoading( save, async () => {
				try {
					const r = await api( isNew ? 'timeup/items' : 'timeup/items/' + m.id, { method: isNew ? 'POST' : 'PUT', body: body() } );
					B.toast( 'Monitor guardado.' + ( isNew ? ' La primera inspección se ejecuta en menos de un minuto.' : '' ), 'success' );
					B.navigate( 'timeup/' + r.id );
				} catch ( x ) {
					B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) );
					err.scrollIntoView( { block: 'center' } );
				}
			} );
		} );
		return f;
	}
	B.registerView( 'timeup/new', { title: 'Nuevo monitor', async render( ctx ) {
		ctx.el.append( B.pageHead( { title: 'Nuevo monitor', breadcrumb: [ { label: 'Monitoreo', route: 'timeup' }, { label: 'Nuevo' } ] } ), await editor( ctx, null ) );
	} } );
	B.registerView( 'timeup/:id/edit', { title: 'Editar monitor', async render( ctx ) {
		const m = await api( 'timeup/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + m.name, breadcrumb: [ { label: 'Monitoreo', route: 'timeup' }, { label: m.name, route: 'timeup/' + m.id }, { label: 'Editar' } ] } ), await editor( ctx, m ) );
	} } );

	function resultsTable( results, defs ) {
		return h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table bxc-tu-results' },
			h( 'thead', null, h( 'tr', null, h( 'th', null, 'Control' ), h( 'th', null, 'Resultado' ), h( 'th', null, 'Detalle' ) ) ),
			h( 'tbody', null, Object.entries( results || {} ).map( ( [ k, r ] ) => h( 'tr', { class: 'bxc-tu-res--' + r.state },
				h( 'td', null, ( defs[ k ] || {} ).label || k ),
				h( 'td', null, h( 'span', { class: 'bxc-badge' + ( RES[ r.state ][ 0 ] ? ' bxc-badge--' + RES[ r.state ][ 0 ] : '' ) }, icon( RES[ r.state ][ 2 ], 12 ), RES[ r.state ][ 1 ] ) ),
				h( 'td', null, r.message, extra( k, r.data ) ) ) ) ) ) );
	}
	function extra( k, d ) {
		if ( ! d ) return null;
		if ( k === 'redirects' && d.hops && d.hops.length > 1 ) return h( 'ol', { class: 'bxc-tu-hops' }, d.hops.map( ( x ) => h( 'li', { class: 'bxc-mono' }, x.status + ' ' + x.url ) ) );
		if ( k === 'headers' && d.missing && d.missing.length ) return h( 'div', { class: 'bxc-tu-muted bxc-small' }, 'Puntuación: ' + d.score + ' / 100' );
		if ( k === 'content' && d.added && ( d.added.length || d.removed.length ) ) return h( 'div', { class: 'bxc-tu-diff' }, d.removed.map( ( x ) => h( 'div', { class: 'bxc-tu-diff__del' }, '− ' + x ) ), d.added.map( ( x ) => h( 'div', { class: 'bxc-tu-diff__add' }, '+ ' + x ) ) );
		if ( k === 'patterns' && d.found && d.found.length ) return h( 'ul', { class: 'bxc-small' }, d.found.map( ( x ) => h( 'li', null, x.label, x.sample ? h( 'code', { class: 'bxc-tu-code' }, x.sample ) : null ) ) );
		return null;
	}

	/* ================================================================ Detalle e informe */
	B.registerView( 'timeup/:id', { title: 'Monitor', async render( ctx ) {
		const el = ctx.el;
		const id = ctx.params.id;
		let days = Number( ctx.query.days ) || 7;
		el.appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
		const M = await meta();
		const defs = Object.fromEntries( M.checks.map( ( c ) => [ c.key, c ] ) );
		const reload = () => B.navigate( 'timeup/' + id + ( days !== 7 ? '?days=' + days : '' ), { replace: true } );
		const d = await api( 'timeup/items/' + id + '/report', { query: { days } } );
		const m = d.monitor;
		B.clear( el );
		ctx.setTitle( m.name );
		const canEdit = B.can( 'bxc_timeup_edit' );
		const actions = [];
		if ( canEdit ) {
			const run = h( 'button', { class: 'bxc-btn', type: 'button' }, icon( 'refresh', 16 ), 'Inspeccionar ahora' );
			run.onclick = () => runNow( m.id, run, reload );
			actions.push( run );
			actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'timeup/' + m.id + '/edit' ), 'data-route': 'timeup/' + m.id + '/edit' }, icon( 'edit', 16 ), 'Editar' ) );
		}
		actions.push( ...B.renderRecordActions( 'timeup', m ) );
		const menu = [];
		if ( canEdit ) {
			menu.push( { label: m.status === 'active' ? 'Pausar monitor' : 'Reanudar monitor', icon: m.status === 'active' ? 'clock' : 'play', onClick: async () => { try { await api( 'timeup/items/' + m.id, { method: 'PUT', body: { status: m.status === 'active' ? 'paused' : 'active' } } ); B.toast( m.status === 'active' ? 'Monitor en pausa.' : 'Monitor reanudado.', 'success' ); reload(); } catch ( e ) { B.errorToast( e ); } } } );
			menu.push( { label: 'Aceptar contenido actual como referencia', icon: 'check', onClick: async () => { if ( ! await B.confirm( { title: 'Reiniciar referencia', message: 'La próxima inspección tomará el contenido actual como base para detectar cambios.', confirmLabel: 'Reiniciar' } ) ) return; try { await api( 'timeup/items/' + m.id + '/baseline', { method: 'DELETE' } ); B.toast( 'Referencia reiniciada.', 'success' ); } catch ( e ) { B.errorToast( e ); } } } );
		}
		menu.push( { label: 'Abrir sitio', icon: 'external', onClick: () => window.open( m.url, '_blank', 'noopener' ) } );
		actions.push( B.dropdown( { items: menu } ) );
		if ( B.can( 'bxc_timeup_delete' ) ) actions.push( B.deleteButton( { base: 'timeup', id: m.id, title: m.name, after: () => B.navigate( 'timeup' ) } ) );
		el.appendChild( B.pageHead( { title: m.name, subtitle: m.url, breadcrumb: [ { label: 'Monitoreo', route: 'timeup' }, { label: m.name } ], actions } ) );

		// Cabecera de estado
		const last = d.last;
		el.appendChild( h( 'div', { class: 'bxc-tu-status bxc-tu-status--' + m.state },
			h( 'div', { class: 'bxc-tu-pulse bxc-tu-pulse--' + m.state }, dot( m.state ) ),
			h( 'div', { class: 'bxc-grow' }, h( 'div', { class: 'bxc-tu-status__state' }, STATE[ m.state ][ 1 ] ), h( 'div', null, m.status !== 'active' ? 'El monitor está en pausa: no se ejecutan inspecciones programadas.' : last ? last.message : 'Esperando la primera inspección.' ) ),
			h( 'dl', { class: 'bxc-tu-status__meta' },
				h( 'dt', null, 'Última' ), h( 'dd', { title: fmt.datetime( m.last_check_at ) }, ago( m.last_check_at ) ),
				h( 'dt', null, 'Próxima' ), h( 'dd', null, m.next_check_at ? ( new Date( m.next_check_at ) <= new Date() ? 'en cola' : ago( m.next_check_at ) ) : '—' ),
				h( 'dt', null, 'Frecuencia' ), h( 'dd', null, m.frequency_label ) ) ) );

		// Indicadores por período
		const P = d.periods;
		el.appendChild( h( 'div', { class: 'bxc-grid-stats', style: { margin: '16px 0' } },
			[ [ 1, '24 h' ], [ 7, '7 días' ], [ 30, '30 días' ], [ 90, '90 días' ] ].map( ( [ k, l ] ) => h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, 'Disponibilidad ' + l ), h( 'span', { class: 'bxc-stat__value', style: P[ k ].availability !== null && P[ k ].availability < 99 ? { color: 'var(--bxc-warning)' } : null }, pct( P[ k ].availability ) ), h( 'span', { class: 'bxc-small bxc-muted' }, ms( P[ k ].avg_ms ) + ' de media · ' + fmt.number( P[ k ].checks ) + ' inspecciones' ) ) ) ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, 'Certificado SSL' ), d.ssl && d.ssl.days_left !== undefined && d.ssl.days_left !== null ? [ h( 'span', { class: 'bxc-stat__value', style: d.ssl.days_left < m.config.ssl_warn_days ? { color: 'var(--bxc-warning)' } : null }, d.ssl.days_left + ' días' ), h( 'span', { class: 'bxc-small bxc-muted' }, 'Vence ' + fmt.date( d.ssl.valid_to_iso ) ) ] : h( 'span', { class: 'bxc-muted' }, m.url.startsWith( 'https' ) ? 'Sin datos' : 'No aplica (HTTP)' ) ) )
		) );

		// Gráfico
		const range = h( 'div', { class: 'bxc-tu-chips', role: 'group', 'aria-label': 'Período' }, [ [ 1, '24 h' ], [ 7, '7 d' ], [ 30, '30 d' ], [ 90, '90 d' ] ].map( ( [ v, l ] ) => h( 'button', { class: 'bxc-tu-chip' + ( v === days ? ' is-active' : '' ), 'aria-pressed': String( v === days ), type: 'button', onclick: () => { days = v; reload(); } }, l ) ) );
		const pts = d.series.points;
		el.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Tiempo de respuesta' ), range ),
			responseChart( pts, { day: d.series.granularity === 'day' } ),
			h( 'div', { class: 'bxc-section-title', style: { marginTop: '12px' } }, h( 'span', { class: 'bxc-label' }, 'Disponibilidad diaria' ) ),
			availabilityBars( d.daily, Math.max( 30, days ) > 90 ? 90 : Math.max( 30, days ) ) ) );

		// Último resultado + incidentes
		const incList = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		const drawInc = ( items ) => {
			B.clear( incList );
			if ( ! items.length ) { incList.appendChild( h( 'p', { class: 'bxc-muted', style: { margin: 0 } }, 'Sin incidentes registrados.' ) ); return; }
			items.forEach( ( i ) => incList.appendChild( incidentRow( i, () => reload(), false ) ) );
		};
		drawInc( d.incidents );
		el.appendChild( h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start', marginTop: '16px' } },
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Última inspección' ), last ? h( 'span', { class: 'bxc-small bxc-muted' }, fmt.datetime( last.checked_at ) + ( last.manual ? ' · manual' : '' ) ) : null ),
				last ? resultsTable( last.results, defs ) : h( 'p', { class: 'bxc-muted' }, 'Sin inspecciones todavía.' ) ),
			h( 'div', { class: 'bxc-stack' },
				h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Incidentes' ) ), incList ),
				h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Cambios detectados' ) ),
					d.changes.length ? h( 'ul', { class: 'bxc-tu-events' }, d.changes.map( ( e ) => h( 'li', null, h( 'span', { class: 'bxc-tu-sev bxc-tu-sev--' + e.severity } ), h( 'div', null, h( 'strong', null, e.title ), changeDetail( e ), h( 'div', { class: 'bxc-small bxc-muted' }, fmt.datetime( e.created_at ) ) ) ) ) ) : h( 'p', { class: 'bxc-muted', style: { margin: 0 } }, 'Sin cambios de contenido o código registrados.' ) ),
				d.ssl && d.ssl.subject ? h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Certificado' ) ),
					h( 'dl', { class: 'bxc-dl' }, h( 'dt', null, 'Emitido para' ), h( 'dd', null, d.ssl.subject ), h( 'dt', null, 'Emisor' ), h( 'dd', null, d.ssl.issuer || '—' ), h( 'dt', null, 'Válido' ), h( 'dd', null, fmt.date( d.ssl.valid_from ) + ' → ' + fmt.date( d.ssl.valid_to_iso ) ), h( 'dt', null, 'Nombres' ), h( 'dd', { class: 'bxc-small' }, ( d.ssl.names || [] ).slice( 0, 8 ).join( ', ' ) ) ) ) : null ) ) );

		// Historial
		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Historial' ) ) );
		el.appendChild( B.tabs( [
			{ id: 'checks', label: 'Inspecciones', icon: 'list', render: ( p ) => p.appendChild( checksList( m.id, defs, '' ) ) },
			{ id: 'errors', label: 'Errores (' + d.errors.total + ')', icon: 'alert', render: ( p ) => p.appendChild( checksList( m.id, defs, 'problems' ) ) },
			{ id: 'events', label: 'Eventos', icon: 'activity', render: ( p ) => p.appendChild( eventsList( m.id ) ) },
			{ id: 'changes', label: 'Cambios de configuración', icon: 'edit', render: ( p ) => p.appendChild( B.historyList( 'timeup', m.id ) ) },
		] ) );
	} } );

	function changeDetail( e ) {
		const x = e.data || {};
		if ( x.added || x.removed ) return h( 'div', { class: 'bxc-tu-diff' }, ( x.removed || [] ).map( ( t ) => h( 'div', { class: 'bxc-tu-diff__del' }, '− ' + t ) ), ( x.added || [] ).map( ( t ) => h( 'div', { class: 'bxc-tu-diff__add' }, '+ ' + t ) ) );
		if ( x.items ) return h( 'ul', { class: 'bxc-small', style: { margin: '4px 0' } }, x.items.map( ( t ) => h( 'li', null, t ) ) );
		return null;
	}

	function checksList( id, defs, state ) {
		const box = h( 'div', { class: 'bxc-card bxc-card--flush' } );
		let page = 1;
		const load = async () => {
			B.clear( box ).appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
			const r = await api( 'timeup/items/' + id + '/checks', { query: { page, per_page: 20, state } } );
			B.clear( box );
			if ( ! r.items.length ) { box.appendChild( h( 'div', { class: 'bxc-empty' }, icon( state ? 'check' : 'activity', 32 ), h( 'p', null, state ? 'Sin errores en el período retenido (90 días).' : 'Sin inspecciones todavía.' ) ) ); return; }
			box.appendChild( h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' },
				h( 'thead', null, h( 'tr', null, h( 'th', null, 'Fecha' ), h( 'th', null, 'Estado' ), h( 'th', null, 'HTTP' ), h( 'th', null, 'Respuesta' ), h( 'th', null, 'Detalle' ), h( 'th', null, '' ) ) ),
				h( 'tbody', null, r.items.map( ( c ) => h( 'tr', null,
					h( 'td', null, fmt.datetime( c.checked_at ), c.manual ? h( 'span', { class: 'bxc-badge', style: { marginLeft: '6px' } }, 'manual' ) : null ),
					h( 'td', null, badge( c.state ) ),
					h( 'td', { class: 'bxc-mono' }, c.status_code || '—' ),
					h( 'td', null, ms( c.status_code ? c.response_ms : null ) ),
					h( 'td', null, c.message, c.failed.length ? h( 'div', { class: 'bxc-small bxc-muted' }, c.failed.map( ( k ) => ( defs[ k ] || {} ).label || k ).join( ' · ' ) ) : null ),
					h( 'td', null, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: async () => { try { const full = await api( 'timeup/checks/' + c.id ); B.modal( { title: 'Inspección · ' + fmt.datetime( full.checked_at ), size: 'lg', body: resultsTable( full.results, defs ) } ); } catch ( e ) { B.errorToast( e ); } } }, 'Ver' ) ) ) ) ) ) ) );
			if ( r.pages > 1 ) box.appendChild( h( 'div', { style: { padding: '12px' } }, B.pagination( { page, totalPages: r.pages, total: r.total, onPage: ( p ) => { page = p; load(); } } ) ) );
		};
		load().catch( B.errorToast );
		return box;
	}

	function eventsList( id ) {
		const box = h( 'div', { class: 'bxc-card' } );
		let page = 1;
		const load = async () => {
			const r = await api( 'timeup/items/' + id + '/events', { query: { page, per_page: 25 } } );
			B.clear( box );
			if ( ! r.items.length ) { box.appendChild( h( 'p', { class: 'bxc-muted', style: { margin: 0 } }, 'Sin eventos.' ) ); return; }
			box.appendChild( h( 'ul', { class: 'bxc-tu-events' }, r.items.map( ( e ) => h( 'li', null, h( 'span', { class: 'bxc-tu-sev bxc-tu-sev--' + ( e.kind === 'recovered' ? 'success' : e.severity ) } ), h( 'div', null, h( 'strong', null, e.title ), e.data && e.data.message ? h( 'div', { class: 'bxc-small' }, e.data.message ) : null, h( 'div', { class: 'bxc-small bxc-muted' }, fmt.datetime( e.created_at ) ) ) ) ) ) );
			if ( r.pages > 1 ) box.appendChild( B.pagination( { page, totalPages: r.pages, total: r.total, onPage: ( p ) => { page = p; load(); } } ) );
		};
		load().catch( B.errorToast );
		return box;
	}

	function incidentRow( i, after, showMonitor ) {
		const canEdit = B.can( 'bxc_timeup_edit' );
		const act = async ( action, btn ) => B.withLoading( btn, async () => {
			try {
				const r = await api( 'timeup/incidents/' + i.id + '/' + action, { method: 'POST' } );
				B.toast( action === 'task' ? 'Tarea de revisión creada.' : action === 'ack' ? 'Incidente reconocido: no se enviarán recordatorios.' : 'Incidente cerrado.', 'success' );
				if ( action === 'task' && r.task_id ) B.navigate( 'tasks/' + r.task_id ); else after();
			} catch ( e ) { B.errorToast( e ); }
		} );
		const btn = ( label, action, ic ) => { const b = h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button' }, icon( ic, 14 ), label ); b.onclick = () => act( action, b ); return b; };
		const open = i.status === 'open';
		return h( 'div', { class: 'bxc-tu-inc bxc-tu-inc--' + ( open ? i.severity : 'resolved' ) },
			h( 'div', { class: 'bxc-row bxc-between', style: { flexWrap: 'nowrap', alignItems: 'flex-start' } },
				h( 'div', null,
					h( 'div', { class: 'bxc-row', style: { gap: '6px' } }, sevBadge( i.severity ), open ? h( 'span', { class: 'bxc-badge bxc-badge--critical' }, 'Abierto' ) : h( 'span', { class: 'bxc-badge bxc-badge--success' }, 'Resuelto' ), i.acknowledged && open ? h( 'span', { class: 'bxc-badge' }, 'Reconocido' ) : null ),
					h( 'div', { style: { fontWeight: 600, marginTop: '4px' } }, showMonitor ? h( 'a', { href: B.routeHref( 'timeup/' + i.monitor_id ), 'data-route': 'timeup/' + i.monitor_id }, i.monitor_name ) : null, showMonitor ? ' · ' : null, i.check_label ),
					h( 'div', { class: 'bxc-small' }, i.message ),
					h( 'div', { class: 'bxc-small bxc-muted' }, fmt.datetime( i.started_at ) + ( i.resolved_at ? ' → ' + fmt.datetime( i.resolved_at ) : '' ) + ' · ' + dur( i.duration_s ) + ' · ' + i.occurrences + ( i.occurrences === 1 ? ' detección' : ' detecciones' ) + ( i.notify_count ? ' · ' + i.notify_count + ( i.notify_count === 1 ? ' aviso' : ' avisos' ) : '' ) ) ),
				i.task_id ? h( 'a', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', href: B.routeHref( 'tasks/' + i.task_id ), 'data-route': 'tasks/' + i.task_id }, icon( 'tasks', 14 ), 'Tarea' ) : null ),
			canEdit && ( open || ( ! i.task_id && META && META.tasks ) ) ? h( 'div', { class: 'bxc-row', style: { gap: '6px', marginTop: '8px' } },
				open && ! i.acknowledged ? btn( 'Reconocer', 'ack', 'eye' ) : null,
				open ? btn( 'Cerrar', 'resolve', 'check' ) : null,
				! i.task_id && META && META.tasks && B.can( 'bxc_tasks_edit' ) ? btn( 'Crear tarea', 'task', 'tasks' ) : null ) : null );
	}

	/* ================================================================ Incidentes */
	B.registerView( 'timeup/incidents', { title: 'Incidentes', async render( ctx ) {
		await meta();
		const el = ctx.el;
		el.appendChild( B.pageHead( { title: 'Incidentes', subtitle: 'Problemas detectados por el monitoreo. Un incidente se abre al confirmar el fallo y se cierra solo al recuperarse.', breadcrumb: [ { label: 'Monitoreo', route: 'timeup' }, { label: 'Incidentes' } ] } ) );
		const f = { status: ctx.query.status || 'open', severity: '' };
		let page = 1;
		const list = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		const sel = ( name, opts ) => { const s = h( 'select', { class: 'bxc-select', 'aria-label': name }, opts.map( ( [ v, l ] ) => h( 'option', { value: v, selected: f[ name ] === v }, l ) ) ); s.onchange = () => { f[ name ] = s.value; page = 1; load(); }; return s; };
		el.appendChild( h( 'div', { class: 'bxc-toolbar bxc-card', style: { marginBottom: '12px' } }, sel( 'status', [ [ 'open', 'Abiertos' ], [ 'resolved', 'Resueltos' ], [ '', 'Todos' ] ] ), sel( 'severity', [ [ '', 'Todas las severidades' ], [ 'critical', 'Crítico' ], [ 'warning', 'Advertencia' ], [ 'info', 'Info' ] ] ) ) );
		el.appendChild( list );
		async function load() {
			B.clear( list ).appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
			const r = await api( 'timeup/incidents', { query: { status: f.status, severity: f.severity, page, per_page: 20 } } );
			B.clear( list );
			if ( ! r.items.length ) { list.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-empty' }, icon( 'check', 36 ), h( 'h3', null, f.status === 'open' ? 'No hay incidentes abiertos' : 'Sin incidentes' ) ) ) ); return; }
			r.items.forEach( ( i ) => list.appendChild( incidentRow( i, load, true ) ) );
			if ( r.pages > 1 ) list.appendChild( B.pagination( { page, totalPages: r.pages, total: r.total, onPage: ( p ) => { page = p; load(); } } ) );
		}
		await load();
	} } );
}( window.BXC ) );
