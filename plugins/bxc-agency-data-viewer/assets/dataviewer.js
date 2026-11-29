/* BXC DATA-VIEWER — centro de análisis de datos de clientes */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const SVG = 'http://www.w3.org/2000/svg';
	const CONN = { pending: [ 'info', 'Sin sincronizar' ], connected: [ 'success', 'Conectado' ], error: [ 'critical', 'Error de conexión' ], revoked: [ 'warning', 'Credencial revocada' ] };
	const STATUS = { active: [ 'success', 'Activa' ], disabled: [ '', 'Desactivada' ], archived: [ '', 'Archivada' ] };
	const SEV = { info: [ 'info', 'Info' ], warning: [ 'warning', 'Advertencia' ], critical: [ 'critical', 'Crítico' ] };
	const connBadge = ( c ) => B.statusBadge( c, CONN );
	const svg = ( tag, attrs ) => { const e = document.createElementNS( SVG, tag ); Object.entries( attrs ).forEach( ( [ k, v ] ) => e.setAttribute( k, v ) ); return e; };
	const iso = ( d ) => d.toISOString().slice( 0, 10 );
	const today = () => { const d = new Date(); return iso( new Date( Date.UTC( d.getFullYear(), d.getMonth(), d.getDate() ) ) ); };
	const addDays = ( s, n ) => iso( new Date( new Date( s + 'T00:00:00Z' ).getTime() + n * 86400000 ) );
	const dshort = ( s ) => new Date( s + 'T12:00:00Z' ).toLocaleDateString( undefined, { day: 'numeric', month: 'short' } );
	const pct = ( v ) => ( v === null || v === undefined ? '—' : String( v ).replace( '.', ',' ) + ' %' );

	function ago( v ) {
		if ( ! v ) return 'nunca';
		const s = Math.round( ( Date.now() - new Date( v ).getTime() ) / 1000 );
		return s < 60 ? 'hace ' + Math.max( 1, s ) + ' s' : s < 3600 ? 'hace ' + Math.round( s / 60 ) + ' min' : s < 86400 ? 'hace ' + Math.round( s / 3600 ) + ' h' : 'hace ' + Math.round( s / 86400 ) + ' d';
	}

	/** Variación respecto al período anterior. */
	function delta( v, { inverse = false } = {} ) {
		if ( v === null || v === undefined ) return h( 'span', { class: 'bxc-dv-delta is-na', title: 'Sin datos del período anterior' }, 'sin comparación' );
		const up = v > 0, flat = v === 0;
		const good = flat ? null : ( up ? ! inverse : inverse );
		return h( 'span', { class: 'bxc-dv-delta' + ( flat ? '' : good ? ' is-good' : ' is-bad' ), title: 'Respecto al período anterior' }, flat ? '= ' : up ? '▲ ' : '▼ ', pct( Math.abs( v ) ) );
	}
	function stat( label, value, extra, tone ) {
		return h( 'div', { class: 'bxc-card bxc-dv-stat' + ( tone ? ' bxc-dv-stat--' + tone : '' ) }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, label ), h( 'span', { class: 'bxc-stat__value' }, value ), extra || null ) );
	}

	/** Líneas: series [{label, values:[], color, dashed}], etiquetas de días. */
	function lines( days, series, { height = 220 } = {} ) {
		const w = 1000, padL = 46, padB = 24, top = 12;
		const max = Math.max( 4, ...series.flatMap( ( s ) => s.values ) ) * 1.1;
		const n = Math.max( 1, days.length - 1 );
		const x = ( i ) => padL + ( w - padL - 8 ) * i / n;
		const y = ( v ) => top + ( height - top - padB ) * ( 1 - v / max );
		const s = svg( 'svg', { viewBox: `0 0 ${ w } ${ height }`, class: 'bxc-dv-chart', role: 'img', 'aria-label': series.map( ( x2 ) => x2.label + ': ' + fmt.number( x2.values.reduce( ( a, b ) => a + b, 0 ) ) ).join( '; ' ) } );
		for ( let i = 0; i <= 4; i++ ) {
			const yy = top + ( height - top - padB ) * i / 4;
			s.appendChild( svg( 'line', { x1: padL, x2: w, y1: yy, y2: yy, class: 'bxc-chart-grid' } ) );
			const t = svg( 'text', { x: padL - 8, y: yy + 4, 'text-anchor': 'end', class: 'bxc-chart-label' } );
			t.textContent = fmt.number( Math.round( max * ( 4 - i ) / 4 ) );
			s.appendChild( t );
		}
		series.forEach( ( se, si ) => {
			const d = se.values.map( ( v, i ) => ( i ? 'L' : 'M' ) + x( i ).toFixed( 1 ) + ',' + y( v ).toFixed( 1 ) ).join( '' );
			if ( ! si && ! se.dashed ) s.appendChild( svg( 'path', { d: d + `L${ x( se.values.length - 1 ) },${ height - padB }L${ x( 0 ) },${ height - padB }Z`, class: 'bxc-dv-area' } ) );
			s.appendChild( svg( 'path', { d, fill: 'none', stroke: se.color, 'stroke-width': se.dashed ? 1.5 : 2.5, 'stroke-dasharray': se.dashed ? '5 5' : 'none', 'stroke-linejoin': 'round', 'stroke-linecap': 'round' } ) );
		} );
		const step = Math.max( 1, Math.ceil( days.length / 8 ) );
		days.forEach( ( d, i ) => {
			if ( ! showLabel( i, step, days.length ) ) return;
			const t = svg( 'text', { x: x( i ), y: height - 6, 'text-anchor': i === 0 ? 'start' : i === days.length - 1 ? 'end' : 'middle', class: 'bxc-chart-label' } );
			t.textContent = dshort( d );
			s.appendChild( t );
		} );
		// Zonas de lectura por día (tooltip nativo accesible por puntero).
		days.forEach( ( d, i ) => {
			const r = svg( 'rect', { x: x( i ) - ( w - padL ) / n / 2, y: top, width: Math.max( 2, ( w - padL ) / n ), height: height - top - padB, class: 'bxc-dv-hit' } );
			const tt = svg( 'title', {} );
			tt.textContent = dshort( d ) + ' · ' + series.map( ( se ) => se.label + ': ' + fmt.number( se.values[ i ] ?? 0 ) ).join( ' · ' );
			r.appendChild( tt );
			s.appendChild( r );
		} );
		return h( 'div', null, h( 'div', { class: 'bxc-dv-legend' }, series.map( ( se ) => h( 'span', null, h( 'i', { style: { background: se.color, opacity: se.dashed ? 0.6 : 1 } } ), se.label ) ) ), s );
	}
	function columns( days, values, { height = 140, w = 1000, color = 'var(--bxc-chart-3)', label = '' } = {} ) {
		const padB = 22, top = 8;
		const max = Math.max( 1, ...values );
		const bw = ( w - 10 ) / Math.max( 1, values.length );
		const s = svg( 'svg', { viewBox: `0 0 ${ w } ${ height }`, class: 'bxc-dv-chart', role: 'img', 'aria-label': label + ': ' + fmt.number( values.reduce( ( a, b ) => a + b, 0 ) ) } );
		values.forEach( ( v, i ) => {
			const hh = ( height - top - padB ) * v / max;
			const r = svg( 'rect', { x: 5 + i * bw + bw * 0.15, y: height - padB - hh, width: Math.max( 1, bw * 0.7 ), height: Math.max( v ? 2 : 0, hh ), rx: 2, fill: color } );
			const tt = svg( 'title', {} );
			tt.textContent = dshort( days[ i ] ) + ': ' + v;
			r.appendChild( tt );
			s.appendChild( r );
		} );
		const step = Math.max( 1, Math.ceil( days.length / ( w > 700 ? 8 : 5 ) ) );
		days.forEach( ( d, i ) => {
			if ( ! showLabel( i, step, days.length ) ) return;
			const t = svg( 'text', { x: i === days.length - 1 ? w - 5 : 5 + i * bw + bw / 2, y: height - 6, 'text-anchor': i === days.length - 1 ? 'end' : 'middle', class: 'bxc-chart-label' } );
			t.textContent = dshort( d );
			s.appendChild( t );
		} );
		return s;
	}
	/** Etiqueta cada `step` días y siempre la última, sin pisar la anterior. */
	const showLabel = ( i, step, n ) => i === n - 1 || ( i % step === 0 && n - 1 - i >= step * 0.6 );
	function spark( values ) {
		const w = 120, hh = 28, max = Math.max( 1, ...values );
		const s = svg( 'svg', { viewBox: `0 0 ${ w } ${ hh }`, class: 'bxc-dv-spark', 'aria-hidden': 'true' } );
		const d = values.map( ( v, i ) => ( i ? 'L' : 'M' ) + ( w * i / Math.max( 1, values.length - 1 ) ).toFixed( 1 ) + ',' + ( hh - 2 - ( hh - 4 ) * v / max ).toFixed( 1 ) ).join( '' );
		s.appendChild( svg( 'path', { d, fill: 'none', stroke: 'var(--bxc-primary)', 'stroke-width': 2, 'stroke-linejoin': 'round' } ) );
		return s;
	}
	const bars = ( rows, key = 'k', val = 'v', empty = 'Sin datos en el período.', labelFn ) => rows.length ? B.barsChart( rows.map( ( r ) => ( { label: labelFn ? labelFn( r ) : ( r[ key ] || '(sin dato)' ), value: r[ val ] } ) ) ) : h( 'p', { class: 'bxc-muted', style: { margin: 0 } }, empty );
	const card = ( title, body, extra ) => h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h3', { class: 'bxc-h3' }, title ), extra || null ), body );

	/** Selector de período (preajustes + personalizado), sincronizado con la URL. */
	function rangePicker( ctx, onChange ) {
		const q = ctx.query;
		const state = { from: q.from || addDays( today(), -29 ), to: q.to || today() };
		const presets = [ [ 7, '7 días' ], [ 30, '30 días' ], [ 90, '90 días' ], [ 365, '12 meses' ] ];
		const days = Math.round( ( new Date( state.to ) - new Date( state.from ) ) / 86400000 ) + 1;
		const fromI = h( 'input', { class: 'bxc-input', type: 'date', value: state.from, max: today(), 'aria-label': 'Desde' } );
		const toI = h( 'input', { class: 'bxc-input', type: 'date', value: state.to, max: today(), 'aria-label': 'Hasta' } );
		const apply = () => onChange( { from: fromI.value, to: toI.value } );
		fromI.onchange = apply;
		toI.onchange = apply;
		return {
			state,
			el: h( 'div', { class: 'bxc-dv-range' },
				h( 'div', { class: 'bxc-dv-seg', role: 'group', 'aria-label': 'Período' }, presets.map( ( [ n, l ] ) => h( 'button', { type: 'button', class: state.to === today() && days === n ? 'is-active' : '', 'aria-pressed': String( state.to === today() && days === n ), onclick: () => onChange( { from: addDays( today(), -( n - 1 ) ), to: today() } ) }, l ) ) ),
				h( 'div', { class: 'bxc-dv-dates' }, fromI, h( 'span', { class: 'bxc-muted' }, '→' ), toI ) ),
		};
	}
	const go = ( route, r ) => B.navigate( route + '?from=' + r.from + '&to=' + r.to, { replace: true } );

	async function doSync( id, btn, after ) {
		return B.withLoading( btn, async () => {
			try {
				const r = await api( 'dataviewer/items/' + id + '/sync', { method: 'POST' } );
				const st = r.result.stats;
				B.toast( 'Sincronizado: ' + st.days + ' días de tráfico, ' + st.forms_new + ' formularios y ' + st.activity_new + ' eventos nuevos.', 'success' );
				if ( after ) after();
			} catch ( e ) { B.errorToast( e ); if ( after ) after(); }
		} );
	}

	/* ================================================================ Dashboard general */
	B.registerView( 'dataviewer', { title: 'Datos de clientes', async render( ctx ) {
		const el = ctx.el;
		const rp = rangePicker( ctx, ( r ) => go( 'dataviewer', r ) );
		el.appendChild( B.pageHead( { title: 'Datos de clientes', subtitle: 'Tráfico, formularios y actividad de los sitios conectados con BXC DATA-LINK.', actions: [ rp.el, B.can( 'bxc_dataviewer_edit' ) ? h( 'a', { class: 'bxc-btn', href: B.routeHref( 'dataviewer/new' ), 'data-route': 'dataviewer/new' }, icon( 'plus', 16 ), 'Conectar sitio' ) : null ] } ) );
		const body = h( 'div', null, h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
		el.appendChild( body );
		const d = await api( 'dataviewer/overview', { query: rp.state } );
		B.clear( body );
		const k = d.kpis;
		if ( ! k.sites ) {
			body.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-empty' }, icon( 'database', 40 ), h( 'h3', null, 'Ningún sitio conectado' ), h( 'p', null, 'Instale BXC DATA-LINK en el sitio del cliente, genere su KEYPASS en Ajustes > BXC DATA-LINK y conéctelo aquí.' ), B.can( 'bxc_dataviewer_edit' ) ? h( 'a', { class: 'bxc-btn', href: B.routeHref( 'dataviewer/new' ), 'data-route': 'dataviewer/new' }, icon( 'plus', 16 ), 'Conectar el primer sitio' ) : null ) ) );
			return;
		}
		body.appendChild( h( 'div', { class: 'bxc-grid-stats bxc-dv-kpis' },
			stat( 'Sitios', fmt.number( k.sites ), h( 'span', { class: 'bxc-small bxc-muted' }, k.disabled ? k.disabled + ' desactivados' : 'instalaciones registradas' ) ),
			stat( 'Conectados', fmt.number( k.connected ), h( 'span', { class: 'bxc-small bxc-muted' }, k.pending ? k.pending + ' sin sincronizar' : 'sincronizando' ), 'success' ),
			stat( 'Desconectados', fmt.number( k.disconnected ), null, k.disconnected ? 'critical' : '' ),
			stat( 'Visitas', fmt.number( k.visitors ), delta( k.visitors_delta ) ),
			stat( 'Formularios', fmt.number( k.forms ), delta( k.forms_delta ) ),
			stat( 'Campañas activas', fmt.number( k.campaigns ), h( 'span', { class: 'bxc-small bxc-muted' }, 'con visitas en el período' ) ),
			stat( 'Registros recibidos', fmt.number( k.records_total ), h( 'span', { class: 'bxc-small bxc-muted' }, 'formularios en caché' ) ),
			stat( 'Alertas', fmt.number( k.alerts ), null, k.alerts ? 'warning' : '' )
		) );
		if ( d.alerts.length ) {
			body.appendChild( h( 'div', { class: 'bxc-stack', style: { gap: '8px', margin: '16px 0' } }, d.alerts.map( ( a ) => h( 'div', { class: 'bxc-alert bxc-alert--' + ( a.level === 'critical' ? 'critical' : 'warning' ) }, icon( 'alert' ), h( 'div', null, h( 'a', { href: B.routeHref( 'dataviewer/' + a.site_id ), 'data-route': 'dataviewer/' + a.site_id, style: { fontWeight: 600 } }, a.title ), ' · ', a.message ) ) ) ) );
		}
		const days = d.daily.map( ( x ) => x.day );
		body.appendChild( h( 'div', { class: 'bxc-dv-cols', style: { marginTop: '16px' } },
			card( 'Tráfico consolidado', lines( days, [ { label: 'Sesiones', values: d.daily.map( ( x ) => x.sessions ), color: 'var(--bxc-chart-1)' }, { label: 'Visitas', values: d.daily.map( ( x ) => x.visitors ), color: 'var(--bxc-chart-2)' } ] ) ),
			card( 'Formularios por día', columns( days, d.forms_daily.map( ( x ) => x.v ), { label: 'Formularios', w: 560, height: 300 } ) )
		) );
		const table = h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '16px' } },
			h( 'div', { class: 'bxc-card__head', style: { padding: '16px 16px 0' } }, h( 'h3', { class: 'bxc-h3' }, 'Sitios' ) ),
			h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' },
				h( 'thead', null, h( 'tr', null, h( 'th', null, 'Sitio' ), h( 'th', null, 'Conexión' ), h( 'th', null, 'Última sincronización' ), h( 'th', { class: 'bxc-num' }, 'Visitas' ), h( 'th', { class: 'bxc-num' }, 'Formularios' ), h( 'th', null, 'Sesiones (14 d)' ), h( 'th', null, '' ) ) ),
				h( 'tbody', null, d.sites.map( ( s ) => {
					const sync = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', type: 'button', 'aria-label': 'Sincronizar ' + s.name, 'data-bxc-tooltip': 'Sincronizar ahora' }, icon( 'refresh', 14 ) );
					sync.onclick = () => doSync( s.id, sync, () => go( 'dataviewer', rp.state ) );
					return h( 'tr', null,
						h( 'td', null, h( 'a', { href: B.routeHref( 'dataviewer/' + s.id ), 'data-route': 'dataviewer/' + s.id, style: { fontWeight: 600 } }, s.name ), h( 'div', { class: 'bxc-small bxc-muted' }, ( s.client_name ? s.client_name + ' · ' : '' ) + s.url.replace( /^https?:\/\//, '' ) ) ),
						h( 'td', null, s.status === 'active' ? connBadge( s.connection ) : B.statusBadge( s.status, STATUS ) ),
						h( 'td', { title: s.last_sync_at ? fmt.datetime( s.last_sync_at ) : '' }, ago( s.last_sync_at ), s.stale && s.status === 'active' ? h( 'span', { class: 'bxc-badge bxc-badge--warning', style: { marginLeft: '6px' } }, 'desactualizado' ) : null ),
						h( 'td', { class: 'bxc-num' }, fmt.number( s.visitors ) ),
						h( 'td', { class: 'bxc-num' }, fmt.number( s.forms ) ),
						h( 'td', null, spark( s.spark ) ),
						h( 'td', null, B.can( 'bxc_dataviewer_edit' ) && s.status === 'active' ? sync : null ) );
				} ) ) ) ) );
		body.appendChild( table );
		body.appendChild( h( 'div', { class: 'bxc-grid-2', style: { marginTop: '16px', alignItems: 'start' } },
			card( 'Campañas con más sesiones', bars( d.campaigns, 'campaign', 'v', 'Sin campañas en el período.', ( r ) => ( r.campaign || '(sin campaña)' ) + ' · ' + [ r.source, r.medium ].filter( Boolean ).join( ' / ' ) ) ),
			card( 'Últimas sincronizaciones', d.syncs.length ? h( 'ul', { class: 'bxc-dv-list' }, d.syncs.map( ( s ) => h( 'li', null, h( 'span', { class: 'bxc-dv-dot bxc-dv-dot--' + s.status } ), h( 'div', { class: 'bxc-grow' }, h( 'a', { href: B.routeHref( 'dataviewer/' + s.site_id ), 'data-route': 'dataviewer/' + s.site_id }, s.site_name ), h( 'div', { class: 'bxc-small bxc-muted' }, s.status === 'ok' ? ( s.stats.forms_new || 0 ) + ' formularios y ' + ( s.stats.activity_new || 0 ) + ' eventos nuevos' : s.status === 'error' ? s.error : 'En curso' ) ), h( 'span', { class: 'bxc-small bxc-muted', title: fmt.datetime( s.started_at ) }, ( s.trigger === 'manual' ? 'manual · ' : '' ) + ago( s.started_at ) ) ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin sincronizaciones.' ) )
		) );
	} } );

	/* ================================================================ Alta / edición */
	async function editor( ctx, s ) {
		const isNew = ! s;
		s = s || { name: '', url: 'https://', site_uid: '', status: 'active', client_id: 0, campaign_id: 0, tags: [], notes: '' };
		const err = h( 'div' );
		const out = h( 'div' );
		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, isNew ? 'Conectar sitio' : 'Guardar cambios' );
		const test = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, icon( 'play', 16 ), 'Probar conexión' );
		const f = h( 'form', { class: 'bxc-stack', novalidate: true, autocomplete: 'off' }, err,
			h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } },
				h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Conexión' ),
					h( 'div', { class: 'bxc-form-grid bxc-form-grid--1' },
						B.field( { label: 'Nombre del sitio', name: 'name', value: s.name, required: true, placeholder: 'Ej.: Sitio corporativo' } ),
						B.field( { label: 'URL del sitio', name: 'url', type: 'url', value: s.url, required: true, help: 'Dirección pública del WordPress con DATA-LINK (HTTPS).' } ),
						B.field( { label: 'Identificador de instalación', name: 'site_uid', value: s.site_uid, required: true, placeholder: 'xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx', attrs: { spellcheck: 'false', class: 'bxc-input bxc-mono' } } ),
						B.field( { label: 'KEYPASS', name: 'keypass', type: 'password', value: '', required: isNew, placeholder: isNew ? 'bxcdl_…' : ( s.has_keypass ? 'Guardada (' + s.keypass_hint + '). Déjela vacía para mantenerla.' : 'Sin credencial: indique una nueva KEYPASS' ), help: 'Se guarda cifrada y no se vuelve a mostrar. Nunca se envía al sitio: solo se usa para firmar las consultas.', attrs: { autocomplete: 'new-password', spellcheck: 'false' } } )
					) ),
				h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Organización' ),
					h( 'div', { class: 'bxc-form-grid bxc-form-grid--1' },
						B.clientPicker( { value: s.client_id } ),
						B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: s.campaign_id, label: 'Campaña (opcional)' } ),
						B.field( { label: 'Estado', name: 'status', type: 'select', value: s.status, options: [ { value: 'active', label: 'Activa (se sincroniza cada hora)' }, { value: 'disabled', label: 'Desactivada (se conservan los datos)' }, { value: 'archived', label: 'Archivada' } ] } ),
						B.field( { label: 'Etiquetas', name: 'tags', value: ( s.tags || [] ).join( ', ' ) } ),
						B.field( { label: 'Observaciones', name: 'notes', type: 'textarea', value: s.notes } ) ),
					h( 'div', { class: 'bxc-alert bxc-alert--info' }, icon( 'info' ), h( 'div', null, h( 'strong', null, 'Dónde obtener los datos: ' ), 'en el sitio del cliente, Ajustes > BXC DATA-LINK. Copie el identificador y genere una KEYPASS (se muestra una sola vez).' ) ) ) ),
			out,
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( isNew ? 'dataviewer' : 'dataviewer/' + s.id ), 'data-route': isNew ? 'dataviewer' : 'dataviewer/' + s.id }, 'Cancelar' ), test, save ) );
		const body = () => { const d = B.formData( f ); const b = { name: d.name, url: d.url, site_uid: d.site_uid, status: d.status, client_id: d.client_id, tags: d.tags, notes: d.notes }; if ( d.campaign_id !== undefined ) b.campaign_id = d.campaign_id; if ( d.keypass ) b.keypass = d.keypass; return b; };
		test.onclick = () => B.withLoading( test, async () => {
			B.clear( out );
			try {
				const r = await api( 'dataviewer/test', { method: 'POST', body: Object.assign( body(), { id: s.id || 0 } ) } );
				const rm = r.remote;
				out.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--success' }, icon( 'check' ), h( 'div', null, h( 'strong', null, 'Conexión verificada (' + r.latency_ms + ' ms). ' ), rm.name + ' · WordPress ' + rm.wp_version + ' · DATA-LINK ' + rm.plugin_version + ' · API ' + rm.api + ' · Contact Form 7 ' + ( rm.cf7_active ? 'activo' : 'no detectado' ) + '.' ) ) );
			} catch ( e ) {
				out.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
			}
		} );
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			B.withLoading( save, async () => {
				try {
					const r = await api( isNew ? 'dataviewer/items' : 'dataviewer/items/' + s.id, { method: isNew ? 'POST' : 'PUT', body: body() } );
					B.toast( isNew ? 'Sitio conectado. Ejecutando la primera sincronización…' : 'Cambios guardados.', 'success' );
					if ( isNew ) { try { await api( 'dataviewer/items/' + r.id + '/sync', { method: 'POST' } ); } catch ( x ) { B.errorToast( x ); } }
					B.navigate( 'dataviewer/' + r.id );
				} catch ( x ) {
					B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) );
					err.scrollIntoView( { block: 'center' } );
				}
			} );
		} );
		return f;
	}
	B.registerView( 'dataviewer/new', { title: 'Conectar sitio', async render( ctx ) {
		ctx.el.append( B.pageHead( { title: 'Conectar sitio', subtitle: 'Agregue una instalación de BXC DATA-LINK.', breadcrumb: [ { label: 'Datos de clientes', route: 'dataviewer' }, { label: 'Conectar' } ] } ), await editor( ctx, null ) );
	} } );
	B.registerView( 'dataviewer/:id/edit', { title: 'Editar conexión', async render( ctx ) {
		const s = await api( 'dataviewer/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + s.name, breadcrumb: [ { label: 'Datos de clientes', route: 'dataviewer' }, { label: s.name, route: 'dataviewer/' + s.id }, { label: 'Editar' } ] } ), await editor( ctx, s ) );
	} } );

	/* ================================================================ Informe individual */
	B.registerView( 'dataviewer/:id', { title: 'Informe del sitio', async render( ctx ) {
		const el = ctx.el;
		const id = ctx.params.id;
		const route = 'dataviewer/' + id;
		const rp = rangePicker( ctx, ( r ) => go( route, r ) );
		el.appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
		const d = await api( route.replace( 'dataviewer/', 'dataviewer/items/' ) + '/report', { query: rp.state } );
		const s = d.site;
		B.clear( el );
		ctx.setTitle( s.name );
		const canEdit = B.can( 'bxc_dataviewer_edit' );
		const reload = () => go( route, rp.state );
		const actions = [ rp.el ];
		if ( canEdit && s.status === 'active' && s.has_keypass ) {
			const sb = h( 'button', { class: 'bxc-btn', type: 'button' }, icon( 'refresh', 16 ), 'Sincronizar' );
			sb.onclick = () => doSync( s.id, sb, reload );
			actions.push( sb );
		}
		const menu = [];
		if ( canEdit ) {
			menu.push( { label: 'Editar conexión', icon: 'edit', onClick: () => B.navigate( route + '/edit' ) } );
			menu.push( { label: 'Probar conexión', icon: 'play', onClick: async () => { try { const r = await api( 'dataviewer/items/' + s.id + '/test', { method: 'POST' } ); B.toast( 'Conexión correcta (' + r.latency_ms + ' ms).', 'success' ); } catch ( e ) { B.errorToast( e ); } } } );
			if ( B.moduleActive( 'tasks' ) && B.can( 'bxc_tasks_edit' ) ) menu.push( { label: 'Crear tarea de optimización', icon: 'tasks', onClick: () => taskDialog( s, d.period ) } );
			menu.push( { label: s.status === 'active' ? 'Desactivar instalación' : 'Activar instalación', icon: s.status === 'active' ? 'clock' : 'play', onClick: async () => { try { await api( 'dataviewer/items/' + s.id, { method: 'PUT', body: { status: s.status === 'active' ? 'disabled' : 'active' } } ); reload(); } catch ( e ) { B.errorToast( e ); } } } );
			if ( s.has_keypass ) menu.push( 'sep', { label: 'Revocar credencial', icon: 'shield', danger: true, onClick: async () => { if ( ! await B.confirm( { title: 'Revocar credencial', message: 'Se eliminará la KEYPASS guardada y se detendrá la sincronización. Los datos ya sincronizados se conservan. Revóquela también en el sitio (Ajustes > BXC DATA-LINK).', confirmLabel: 'Revocar', danger: true } ) ) return; try { await api( 'dataviewer/items/' + s.id + '/revoke', { method: 'POST' } ); B.toast( 'Credencial revocada.', 'success' ); reload(); } catch ( e ) { B.errorToast( e ); } } } );
		}
		actions.push( B.dropdown( { items: menu, label: 'Acciones', iconName: 'menu', btnClass: 'bxc-btn bxc-btn--secondary' } ) );
		if ( B.can( 'bxc_dataviewer_delete' ) ) actions.push( B.deleteButton( { base: 'dataviewer', id: s.id, title: s.name, after: () => B.navigate( 'dataviewer' ) } ) );
		el.appendChild( B.pageHead( { title: s.name, subtitle: s.url, breadcrumb: [ { label: 'Datos de clientes', route: 'dataviewer' }, { label: s.name } ], actions } ) );

		const rm = s.remote || {};
		el.appendChild( h( 'div', { class: 'bxc-dv-conn bxc-dv-conn--' + ( s.status === 'active' ? s.connection : 'disabled' ) },
			h( 'div', null, s.status === 'active' ? connBadge( s.connection ) : B.statusBadge( s.status, STATUS ) ),
			h( 'div', { class: 'bxc-grow bxc-small' }, s.status !== 'active' ? 'Instalación desactivada: se muestran los últimos datos sincronizados.' : s.connection === 'error' ? s.last_error : s.connection === 'revoked' ? 'Sin credencial: se muestran los últimos datos sincronizados.' : 'Datos en caché local; sincronización automática cada hora.' ),
			h( 'dl', { class: 'bxc-dv-meta' },
				h( 'dt', null, 'Última sincronización' ), h( 'dd', { title: s.last_sync_at ? fmt.datetime( s.last_sync_at ) : '' }, ago( s.last_sync_at ) ),
				rm.plugin_version ? [ h( 'dt', null, 'DATA-LINK' ), h( 'dd', null, rm.plugin_version + ' · WP ' + rm.wp_version ) ] : null,
				h( 'dt', null, 'Credencial' ), h( 'dd', { class: 'bxc-mono' }, s.has_keypass ? s.keypass_hint : '—' ) ) ) );
		if ( ! d.period.has_previous ) el.appendChild( h( 'p', { class: 'bxc-small bxc-muted', style: { margin: '8px 0 0' } }, 'Sin datos del período anterior (' + fmt.date( d.period.prev_from + 'T12:00:00Z' ) + ' – ' + fmt.date( d.period.prev_to + 'T12:00:00Z' ) + '): las comparaciones no están disponibles.' ) );

		const tr = d.traffic, fo = d.forms, ac = d.activity;
		const days = tr.daily.map( ( x ) => x.day );
		const tabs = [
			{ id: 'forms', label: 'Formularios y conversiones', icon: 'mail', render: ( p ) => {
				p.appendChild( h( 'div', { class: 'bxc-grid-stats', style: { margin: '16px 0' } },
					stat( 'Registros', fmt.number( fo.total ), delta( fo.delta ) ),
					stat( 'Período anterior', fmt.number( fo.previous ) ),
					stat( 'Conversión', pct( fo.conversion ), h( 'span', { class: 'bxc-small bxc-muted' }, 'formularios / sesiones' ) ),
					stat( 'Formularios distintos', fmt.number( fo.by_form.length ) ) ) );
				p.appendChild( card( 'Registros por día', columns( days, fo.daily.map( ( x ) => x.v ), { label: 'Registros' } ) ) );
				p.appendChild( h( 'div', { class: 'bxc-dv-three', style: { marginTop: '16px' } },
					card( 'Por campaña', bars( fo.by_campaign.map( ( r ) => ( { k: r.k || '(sin campaña)', v: r.v } ) ) ) ),
					card( 'Por referente', bars( fo.by_referrer.map( ( r ) => ( { k: r.k || '(directo)', v: r.v } ) ) ) ),
					card( 'Distribución por formulario', bars( fo.by_form ) ) ) );
				const extraKeys = [ ...new Set( fo.latest.flatMap( ( r ) => Object.keys( r.extra || {} ) ) ) ];
				p.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '16px' } },
					h( 'div', { class: 'bxc-card__head', style: { padding: '16px 16px 0' } }, h( 'h3', { class: 'bxc-h3' }, 'Últimos diez registros' ), ! fo.personal ? h( 'span', { class: 'bxc-small bxc-muted' }, 'Información adicional oculta (requiere permiso de datos personales).' ) : null ),
					fo.latest.length ? h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' },
						h( 'thead', null, h( 'tr', null, h( 'th', null, 'Fecha' ), h( 'th', null, 'Formulario' ), extraKeys.map( ( k ) => h( 'th', null, k.replace( /^your-/, '' ) ) ), h( 'th', null, 'Campaña' ), h( 'th', null, 'Referente' ), h( 'th', null, 'Página' ), h( 'th', null, 'Estado' ) ) ),
						h( 'tbody', null, fo.latest.map( ( r ) => h( 'tr', null,
							h( 'td', null, fmt.datetime( r.created_at ) ),
							h( 'td', null, r.form_title ),
							extraKeys.map( ( k ) => h( 'td', null, ( r.extra || {} )[ k ] || '—' ) ),
							h( 'td', null, r.campaign ? h( 'span', null, r.campaign, h( 'div', { class: 'bxc-small bxc-muted' }, [ r.source, r.medium ].filter( Boolean ).join( ' / ' ) ) ) : '—' ),
							h( 'td', null, r.referrer || '(directo)' ),
							h( 'td', { class: 'bxc-mono bxc-small' }, r.page || '—' ),
							h( 'td', null, r.status === 'sent' ? h( 'span', { class: 'bxc-badge bxc-badge--success' }, 'Enviado' ) : h( 'span', { class: 'bxc-badge bxc-badge--critical' }, 'Falló el envío' ) ) ) ) ) ) ) : h( 'div', { class: 'bxc-empty' }, icon( 'mail', 32 ), h( 'p', null, 'Sin registros de formularios.' ) ) ) );
			} },
			{ id: 'traffic', label: 'Tráfico', icon: 'activity', render: ( p ) => {
				p.appendChild( h( 'div', { class: 'bxc-grid-stats', style: { margin: '16px 0' } },
					stat( 'Visitas', fmt.number( tr.totals.visitors ), delta( tr.delta.visitors ) ),
					stat( 'Sesiones', fmt.number( tr.totals.sessions ), delta( tr.delta.sessions ) ),
					stat( 'Páginas vistas', fmt.number( tr.totals.pageviews ), delta( tr.delta.pageviews ) ),
					stat( 'Páginas por sesión', tr.pages_per_session === null ? '—' : String( tr.pages_per_session ).replace( '.', ',' ) ) ) );
				const series = [ { label: 'Sesiones', values: tr.daily.map( ( x ) => x.sessions ), color: 'var(--bxc-chart-1)' }, { label: 'Visitas', values: tr.daily.map( ( x ) => x.visitors ), color: 'var(--bxc-chart-2)' } ];
				if ( tr.daily_prev.length ) series.push( { label: 'Sesiones (período anterior)', values: tr.daily_prev.map( ( x ) => x.sessions ), color: 'var(--bxc-text-3)', dashed: true } );
				p.appendChild( card( 'Evolución diaria', lines( days, series ) ) );
				p.appendChild( h( 'div', { class: 'bxc-grid-2', style: { marginTop: '16px', alignItems: 'start' } },
					h( 'div', { class: 'bxc-card bxc-card--flush' }, h( 'div', { class: 'bxc-card__head', style: { padding: '16px 16px 0' } }, h( 'h3', { class: 'bxc-h3' }, 'Páginas más consultadas' ) ),
						tr.pages.length ? h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' }, h( 'thead', null, h( 'tr', null, h( 'th', null, 'Página' ), h( 'th', { class: 'bxc-num' }, 'Vistas' ), h( 'th', { class: 'bxc-num' }, '%' ) ) ),
							h( 'tbody', null, tr.pages.map( ( r ) => h( 'tr', null, h( 'td', null, r.title || r.k, h( 'div', { class: 'bxc-small bxc-muted bxc-mono' }, r.k ) ), h( 'td', { class: 'bxc-num' }, fmt.number( r.v ) ), h( 'td', { class: 'bxc-num' }, pct( tr.totals.pageviews ? Math.round( r.v / tr.totals.pageviews * 1000 ) / 10 : null ) ) ) ) ) ) ) : h( 'p', { class: 'bxc-muted', style: { padding: '0 16px' } }, 'Sin datos.' ) ),
					h( 'div', { class: 'bxc-stack' },
						card( 'Referentes (sesiones)', bars( tr.referrers ) ),
						card( 'Campañas (sesiones)', bars( tr.campaigns, 'campaign', 'v', 'Sin visitas con UTM en el período.', ( r ) => ( r.campaign || '(sin campaña)' ) + ' · ' + [ r.source, r.medium ].filter( Boolean ).join( ' / ' ) ) ) ) ) );
			} },
			{ id: 'activity', label: 'Actividad administrativa', icon: 'shield', render: ( p ) => {
				p.appendChild( h( 'div', { class: 'bxc-grid-stats', style: { margin: '16px 0' } },
					stat( 'Usuarios activos', fmt.number( ac.admins.length ) ),
					stat( 'Inicios de sesión', fmt.number( ac.logins ), ac.failed ? h( 'span', { class: 'bxc-small', style: { color: 'var(--bxc-warning)' } }, ac.failed + ' fallidos' ) : null ),
					stat( 'Modificaciones', fmt.number( ac.changes ) ),
					stat( 'Cambios críticos', fmt.number( ac.critical ), null, ac.critical ? 'warning' : '' ) ) );
				p.appendChild( h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } },
					h( 'div', { class: 'bxc-stack' },
						card( 'Usuarios con actividad', ac.admins.length ? h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' }, h( 'thead', null, h( 'tr', null, h( 'th', null, 'Usuario' ), h( 'th', null, 'Rol' ), h( 'th', { class: 'bxc-num' }, 'Eventos' ), h( 'th', null, 'Último' ) ) ), h( 'tbody', null, ac.admins.map( ( a ) => h( 'tr', null, h( 'td', null, a.user ), h( 'td', null, a.role || '—' ), h( 'td', { class: 'bxc-num' }, fmt.number( a.events ) ), h( 'td', null, ago( a.last ) ) ) ) ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin actividad.' ) ),
						card( 'Por tipo', bars( ac.by_action ) ) ),
					card( 'Actividad reciente', ac.recent.length ? h( 'ul', { class: 'bxc-dv-list' }, ac.recent.slice( 0, 15 ).map( ( a ) => h( 'li', null, h( 'span', { class: 'bxc-dv-dot bxc-dv-dot--' + a.severity } ), h( 'div', { class: 'bxc-grow' }, h( 'strong', null, a.label ), a.object_title ? ' · ' + a.object_title : '', h( 'div', { class: 'bxc-small bxc-muted' }, ( a.user || 'sistema' ) + ' · ' + fmt.datetime( a.created_at ) + ( a.details && a.details.from !== undefined ? ' · «' + a.details.from + '» → «' + a.details.to + '»' : '' ) ) ) ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin actividad en el período.' ) ) ) );
			} },
			{ id: 'sync', label: 'Sincronización', icon: 'refresh', render: ( p ) => p.appendChild( syncList( s.id ) ) },
		];
		el.appendChild( h( 'div', { style: { marginTop: '16px' } }, B.tabs( tabs, { active: ctx.query.tab || 'forms' } ) ) );
	} } );

	function syncList( id ) {
		const box = h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '16px' } } );
		let page = 1;
		const load = async () => {
			const r = await api( 'dataviewer/items/' + id + '/syncs', { query: { page, per_page: 15 } } );
			B.clear( box );
			if ( ! r.items.length ) { box.appendChild( h( 'div', { class: 'bxc-empty' }, icon( 'refresh', 32 ), h( 'p', null, 'Sin sincronizaciones todavía.' ) ) ); return; }
			box.appendChild( h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' },
				h( 'thead', null, h( 'tr', null, h( 'th', null, 'Inicio' ), h( 'th', null, 'Origen' ), h( 'th', null, 'Resultado' ), h( 'th', null, 'Detalle' ), h( 'th', { class: 'bxc-num' }, 'Duración' ) ) ),
				h( 'tbody', null, r.items.map( ( x ) => h( 'tr', null,
					h( 'td', null, fmt.datetime( x.started_at ) ),
					h( 'td', null, x.trigger === 'manual' ? 'Manual' : 'Automática' ),
					h( 'td', null, x.status === 'ok' ? h( 'span', { class: 'bxc-badge bxc-badge--success' }, 'Correcta' ) : x.status === 'error' ? h( 'span', { class: 'bxc-badge bxc-badge--critical' }, 'Error' ) : h( 'span', { class: 'bxc-badge bxc-badge--info' }, 'En curso' ) ),
					h( 'td', null, x.status === 'error' ? x.error : ( x.stats.days || 0 ) + ' días · ' + ( x.stats.forms_new || 0 ) + ' formularios · ' + ( x.stats.activity_new || 0 ) + ' eventos' ),
					h( 'td', { class: 'bxc-num' }, ( x.duration_ms / 1000 ).toFixed( 1 ) + ' s' ) ) ) ) ) ) );
			if ( r.pages > 1 ) box.appendChild( h( 'div', { style: { padding: '12px' } }, B.pagination( { page, totalPages: r.pages, total: r.total, onPage: ( p ) => { page = p; load(); } } ) ) );
		};
		load().catch( B.errorToast );
		return box;
	}

	function taskDialog( s, period ) {
		const f = h( 'div', { class: 'bxc-stack' },
			B.field( { label: 'Título', name: 'title', value: 'Optimización: ' + s.name, required: true } ),
			B.field( { label: 'Descripción', name: 'description', type: 'textarea', value: '', placeholder: 'Ej.: mejorar la conversión de la página de contacto; revisar campaña con baja respuesta.' } ),
			B.field( { label: 'Prioridad', name: 'priority', type: 'select', value: 'normal', options: [ { value: 'low', label: 'Baja' }, { value: 'normal', label: 'Normal' }, { value: 'high', label: 'Alta' }, { value: 'urgent', label: 'Urgente' } ] } ),
			B.field( { label: 'Fecha límite', name: 'due_date', type: 'date', value: '' } ) );
		const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Crear tarea' );
		const m = B.modal( { title: 'Tarea de optimización', body: f, actions: [ ok ] } );
		ok.onclick = () => B.withLoading( ok, async () => {
			const d = B.formData( f );
			try {
				const t = await api( 'dataviewer/items/' + s.id + '/task', { method: 'POST', body: Object.assign( d, { period: period.from + ' a ' + period.to } ) } );
				m.close();
				B.toast( 'Tarea creada.', 'success' );
				B.navigate( 'tasks/' + t.id );
			} catch ( e ) { B.errorToast( e ); }
		} );
	}
}( window.BXC ) );
