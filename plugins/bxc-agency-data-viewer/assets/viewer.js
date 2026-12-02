/* BXC DATA-VIEWER 2.0 — sitios con BXC STATS conectados. Las estadísticas de cada sitio usan la interfaz de STATS (assets/stats-ui.js) en solo lectura. */
( function ( B ) {
	'use strict';
	if ( ! B ) return;
	const { h, icon, api, fmt } = B;
	const SVG = 'http://www.w3.org/2000/svg';
	const CONN = { pending: [ 'info', 'Sin comprobar' ], connected: [ 'success', 'Conectado' ], error: [ 'critical', 'Error de conexión' ], revoked: [ 'warning', 'Sin credencial' ] };
	const STATUS = { active: [ 'success', 'Activa' ], disabled: [ '', 'Desactivada' ], archived: [ '', 'Archivada' ] };
	const SOURCES = [ { value: 'remote', label: 'Sitio remoto (clave de STATS)' }, { value: 'local', label: 'Este sitio (STATS local)' } ];
	const connBadge = ( c ) => B.statusBadge( c, CONN );
	const num = ( v ) => ( v === null || v === undefined ? '—' : fmt.number( v ) );
	const pct = ( v ) => ( v === null || v === undefined ? '—' : String( Math.round( v * 10 ) / 10 ).replace( '.', ',' ) + ' %' );
	const statsRoute = ( id ) => 'dataviewer/' + id + '/stats';

	function ago( v ) {
		if ( ! v ) return 'nunca';
		const s = Math.round( ( Date.now() - new Date( v ).getTime() ) / 1000 );
		return s < 60 ? 'hace ' + Math.max( 1, s ) + ' s' : s < 3600 ? 'hace ' + Math.round( s / 60 ) + ' min' : s < 86400 ? 'hace ' + Math.round( s / 3600 ) + ' h' : 'hace ' + Math.round( s / 86400 ) + ' d';
	}
	function delta( v, { inverse = false } = {} ) {
		if ( v === null || v === undefined ) return h( 'span', { class: 'bxc-dv-delta is-na', title: 'Sin datos del período anterior' }, 'sin comparación' );
		const up = v > 0, flat = v === 0;
		const good = flat ? null : ( up ? ! inverse : inverse );
		return h( 'span', { class: 'bxc-dv-delta' + ( flat ? '' : good ? ' is-good' : ' is-bad' ), title: 'Respecto a los 30 días anteriores' }, flat ? '= ' : up ? '▲ ' : '▼ ', pct( Math.abs( v ) ) );
	}
	function stat( label, value, extra, tone ) {
		return h( 'div', { class: 'bxc-card bxc-dv-stat' + ( tone ? ' bxc-dv-stat--' + tone : '' ) }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, label ), h( 'span', { class: 'bxc-stat__value' }, value ), extra || null ) );
	}
	function spark( values ) {
		values = values && values.length ? values : [ 0 ];
		const w = 120, hh = 28, max = Math.max( 1, ...values );
		const s = document.createElementNS( SVG, 'svg' );
		s.setAttribute( 'viewBox', `0 0 ${ w } ${ hh }` );
		s.setAttribute( 'class', 'bxc-dv-spark' );
		s.setAttribute( 'aria-hidden', 'true' );
		const p = document.createElementNS( SVG, 'path' );
		p.setAttribute( 'd', values.map( ( v, i ) => ( i ? 'L' : 'M' ) + ( w * i / Math.max( 1, values.length - 1 ) ).toFixed( 1 ) + ',' + ( hh - 2 - ( hh - 4 ) * v / max ).toFixed( 1 ) ).join( '' ) );
		p.setAttribute( 'fill', 'none' );
		p.setAttribute( 'stroke', 'var(--bxc-primary)' );
		p.setAttribute( 'stroke-width', '2' );
		p.setAttribute( 'stroke-linejoin', 'round' );
		s.appendChild( p );
		return s;
	}
	async function doCheck( id, btn, after ) {
		return B.withLoading( btn, async () => {
			try {
				const r = await api( 'dataviewer/items/' + id + '/check', { method: 'POST' } );
				B.toast( 'Conexión correcta (' + r.result.latency_ms + ' ms). Resumen actualizado.', 'success' );
			} catch ( e ) { B.errorToast( e ); }
			if ( after ) after();
		} );
	}
	const statsLink = ( id, label = 'Ver estadísticas', cls = 'bxc-btn bxc-btn--secondary bxc-btn--sm' ) => h( 'a', { class: cls, href: B.routeHref( statsRoute( id ) ), 'data-route': statsRoute( id ) }, icon( 'activity', 15 ), label );

	/* ================================================================ Panel */
	B.registerView( 'dataviewer', { title: 'Datos de clientes', async render( ctx ) {
		const el = ctx.el;
		const canEdit = B.can( 'bxc_dataviewer_edit' );
		el.appendChild( B.pageHead( { title: 'Datos de clientes', subtitle: 'Estadísticas de los sitios con BXC STATS conectados (últimos 30 días; se actualiza cada hora).', actions: canEdit ? [ h( 'a', { class: 'bxc-btn', href: B.routeHref( 'dataviewer/new' ), 'data-route': 'dataviewer/new' }, icon( 'plus', 16 ), 'Conectar sitio' ) ] : null } ) );
		const body = h( 'div', null, h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
		el.appendChild( body );
		const d = await api( 'dataviewer/overview' );
		B.clear( body );
		// Respuesta sin el formato de 2.x: el servidor ejecuta código PHP anterior (caché de PHP/OPcache, caché de
		// página o archivos de 1.x que no se reemplazaron). Se explica en vez de fallar.
		if ( ! d || typeof d !== 'object' || ! d.totals || ! Array.isArray( d.sites ) ) {
			body.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), h( 'div', null,
				h( 'strong', null, 'El servidor respondió con datos de una versión anterior de DATA-VIEWER.' ),
				h( 'p', { style: { margin: '6px 0 0' } }, 'La interfaz es la 2.x, pero el PHP que responde no lo es. Vacíe la caché de PHP (OPcache) o la del plugin de caché del hosting y recargue. Si subió los archivos por FTP, reinstale el ZIP desde Plugins > Añadir nuevo > Subir plugin.' ) ) ) );
			return;
		}
		const t = d.totals;
		if ( ! t.sites ) {
			body.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-empty' }, icon( 'database', 40 ), h( 'h3', null, 'Ningún sitio conectado' ),
				h( 'p', null, 'Instale BXC STATS en el sitio del cliente, abra Estadísticas > Ajustes > Conexión con DATA-VIEWER, genere una clave y conéctelo aquí con la URL, el UID y la clave.' ),
				canEdit ? h( 'a', { class: 'bxc-btn', href: B.routeHref( 'dataviewer/new' ), 'data-route': 'dataviewer/new' }, icon( 'plus', 16 ), 'Conectar el primer sitio' ) : null ) ) );
			return;
		}
		body.appendChild( h( 'div', { class: 'bxc-grid-stats bxc-dv-kpis' },
			stat( 'Sitios', num( t.sites ), h( 'span', { class: 'bxc-small bxc-muted' }, num( t.connected ) + ' conectados' ) ),
			stat( 'Con incidencias', num( t.errors ), null, t.errors ? 'critical' : 'success' ),
			stat( 'Sesiones', num( t.sessions ), h( 'span', { class: 'bxc-small bxc-muted' }, 'suma de los sitios' ) ),
			stat( 'Visitantes', num( t.visitors ) ),
			stat( 'Conversiones', num( t.conversions ) ),
			stat( 'Leads', num( t.leads ), h( 'span', { class: 'bxc-small bxc-muted' }, 'de los sitios que los comparten' ) )
		) );
		if ( d.alerts.length ) {
			body.appendChild( h( 'div', { class: 'bxc-stack', style: { gap: '8px', margin: '16px 0' } }, d.alerts.map( ( a ) => h( 'div', { class: 'bxc-alert bxc-alert--' + ( a.level === 'critical' ? 'critical' : 'warning' ) }, icon( 'alert' ), h( 'div', null, h( 'a', { href: B.routeHref( 'dataviewer/' + a.site_id ), 'data-route': 'dataviewer/' + a.site_id, style: { fontWeight: 600 } }, a.title ), ' · ', a.message ) ) ) ) );
		}
		body.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '16px' } },
			h( 'div', { class: 'bxc-card__head', style: { padding: '16px 16px 0' } }, h( 'h3', { class: 'bxc-h3' }, 'Sitios' ) ),
			h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' },
				h( 'thead', null, h( 'tr', null, h( 'th', null, 'Sitio' ), h( 'th', null, 'Conexión' ), h( 'th', { class: 'bxc-num' }, 'Sesiones' ), h( 'th', { class: 'bxc-num' }, 'Conversiones' ), h( 'th', { class: 'bxc-num' }, 'Conv. %' ), h( 'th', null, 'Sesiones (30 d)' ), h( 'th', null, '' ) ) ),
				h( 'tbody', null, d.sites.map( ( s ) => {
					const o = s.overview || {};
					const chk = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', type: 'button', 'aria-label': 'Comprobar ' + s.name, 'data-bxc-tooltip': 'Comprobar y actualizar' }, icon( 'refresh', 14 ) );
					chk.onclick = () => doCheck( s.id, chk, () => B.navigate( 'dataviewer', { replace: true } ) );
					return h( 'tr', null,
						h( 'td', null, h( 'a', { href: B.routeHref( 'dataviewer/' + s.id ), 'data-route': 'dataviewer/' + s.id, style: { fontWeight: 600 } }, s.name ), h( 'div', { class: 'bxc-small bxc-muted' }, ( s.client_name ? s.client_name + ' · ' : '' ) + ( s.source === 'local' ? 'este sitio' : String( s.url ).replace( /^https?:\/\//, '' ) ) ) ),
						h( 'td', null, s.status === 'active' ? connBadge( s.legacy ? 'revoked' : s.connection ) : B.statusBadge( s.status, STATUS ), h( 'div', { class: 'bxc-small bxc-muted', title: s.last_check_at ? fmt.datetime( s.last_check_at ) : '' }, 'comprobado ' + ago( s.last_check_at ) ) ),
						h( 'td', { class: 'bxc-num' }, num( o.sessions ), h( 'div', null, delta( o.delta_sessions ) ) ),
						h( 'td', { class: 'bxc-num' }, num( o.conversions ) ),
						h( 'td', { class: 'bxc-num' }, pct( o.conv_rate ) ),
						h( 'td', null, spark( o.spark ) ),
						h( 'td', null, h( 'div', { class: 'bxc-row', style: { flexWrap: 'nowrap', justifyContent: 'flex-end' } }, s.status === 'active' && ! s.legacy ? statsLink( s.id, 'Estadísticas' ) : null, canEdit && s.status === 'active' && ! s.legacy ? chk : null ) ) );
				} ) ) ) ) ) );
	} } );

	/* ================================================================ Alta / edición */
	async function editor( s ) {
		const isNew = ! s;
		s = s || { name: '', source: 'remote', url: 'https://', site_uid: '', status: 'active', client_id: 0, tags: [], notes: '' };
		if ( s.legacy ) s = Object.assign( {}, s, { site_uid: '' } );
		const err = h( 'div' );
		const out = h( 'div' );
		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, isNew ? 'Conectar sitio' : 'Guardar cambios' );
		const test = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, icon( 'play', 16 ), 'Probar conexión' );
		const remoteBox = h( 'div', { class: 'bxc-form-grid bxc-form-grid--1' },
			B.field( { label: 'URL del sitio', name: 'url', type: 'url', value: s.source === 'local' ? 'https://' : s.url, help: 'Dirección pública del WordPress con BXC STATS 2.2 o superior (HTTPS).' } ),
			B.field( { label: 'UID del sitio', name: 'site_uid', value: s.site_uid === 'local' ? '' : s.site_uid, placeholder: 'st-xxxxxxxxxxxxxxxx', attrs: { spellcheck: 'false', class: 'bxc-input bxc-mono' } } ),
			B.field( { label: 'Clave de conexión', name: 'keypass', type: 'password', value: '', placeholder: isNew || ! s.has_keypass ? 'bxcst_…' : 'Guardada (' + s.keypass_hint + '). Déjela vacía para mantenerla.', help: 'Se guarda cifrada y no se vuelve a mostrar. Nunca se envía al sitio: solo firma las consultas.', attrs: { autocomplete: 'new-password', spellcheck: 'false' } } ),
			h( 'div', { class: 'bxc-alert bxc-alert--info' }, icon( 'info' ), h( 'div', null, h( 'strong', null, 'Dónde obtener los datos: ' ), 'en el sitio del cliente, Estadísticas > Ajustes > Conexión con DATA-VIEWER. Copie la URL y el UID y genere una clave (se muestra una sola vez). Para ver leads, active allí «Compartir leads».' ) )
		);
		const localBox = h( 'div', { class: 'bxc-alert bxc-alert--info' }, icon( 'info' ), 'Usa el STATS activo en este mismo sitio, con los permisos de STATS de cada usuario. No necesita clave.' );
		const f = h( 'form', { class: 'bxc-stack', novalidate: true, autocomplete: 'off' }, err,
			s.legacy ? h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), 'Esta conexión era de DATA-LINK, que se retiró de la suite. Indique el UID y la clave del STATS del sitio.' ) : null,
			h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } },
				h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Conexión' ),
					h( 'div', { class: 'bxc-form-grid bxc-form-grid--1' },
						B.field( { label: 'Nombre del sitio', name: 'name', value: s.name, required: true, placeholder: 'Ej.: Sitio corporativo' } ),
						B.field( { label: 'Origen de los datos', name: 'source', type: 'select', value: s.source || 'remote', options: SOURCES } ) ),
					remoteBox, localBox ),
				h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Organización' ),
					h( 'div', { class: 'bxc-form-grid bxc-form-grid--1' },
						B.clientPicker( { value: s.client_id } ),
						B.field( { label: 'Estado', name: 'status', type: 'select', value: s.status, options: [ { value: 'active', label: 'Activa (se comprueba cada hora)' }, { value: 'disabled', label: 'Desactivada' }, { value: 'archived', label: 'Archivada' } ] } ),
						B.field( { label: 'Etiquetas', name: 'tags', value: ( s.tags || [] ).join( ', ' ) } ),
						B.field( { label: 'Observaciones', name: 'notes', type: 'textarea', value: s.notes } ) ) ) ),
			out,
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( isNew ? 'dataviewer' : 'dataviewer/' + s.id ), 'data-route': isNew ? 'dataviewer' : 'dataviewer/' + s.id }, 'Cancelar' ), test, save ) );
		const srcSel = f.querySelector( '[name="source"]' );
		const sync = () => { remoteBox.hidden = srcSel.value !== 'remote'; localBox.hidden = srcSel.value !== 'local'; };
		srcSel.addEventListener( 'change', sync );
		sync();
		const body = () => {
			const d = B.formData( f );
			const b = { name: d.name, source: d.source, status: d.status, client_id: d.client_id, tags: d.tags, notes: d.notes };
			if ( d.source === 'remote' ) { b.url = d.url; b.site_uid = d.site_uid; if ( d.keypass ) b.keypass = d.keypass; }
			return b;
		};
		test.onclick = () => B.withLoading( test, async () => {
			B.clear( out );
			try {
				const r = await api( 'dataviewer/test', { method: 'POST', body: Object.assign( body(), { id: s.id || 0 } ) } );
				const rm = r.remote || {};
				out.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--success' }, icon( 'check' ), h( 'div', null, h( 'strong', null, 'Conexión verificada (' + r.latency_ms + ' ms). ' ), [ rm.name, 'STATS ' + rm.version, rm.core ? 'con BXC Agency Core' : 'modo independiente', rm.leads ? 'comparte leads' : 'no comparte leads', rm.tracking ? null : 'medición desactivada' ].filter( Boolean ).join( ' · ' ) + '.' ) ) );
			} catch ( e ) {
				out.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
			}
		} );
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			B.withLoading( save, async () => {
				try {
					const r = await api( isNew ? 'dataviewer/items' : 'dataviewer/items/' + s.id, { method: isNew ? 'POST' : 'PUT', body: body() } );
					try { await api( 'dataviewer/items/' + r.id + '/check', { method: 'POST' } ); } catch ( x ) { B.errorToast( x ); }
					B.toast( isNew ? 'Sitio conectado.' : 'Cambios guardados.', 'success' );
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
		ctx.el.append( B.pageHead( { title: 'Conectar sitio', subtitle: 'Agregue un sitio con BXC STATS.', breadcrumb: [ { label: 'Datos de clientes', route: 'dataviewer' }, { label: 'Conectar' } ] } ), await editor( null ) );
	} } );
	B.registerView( 'dataviewer/:id/edit', { title: 'Editar conexión', async render( ctx ) {
		const s = await api( 'dataviewer/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + s.name, breadcrumb: [ { label: 'Datos de clientes', route: 'dataviewer' }, { label: s.name, route: 'dataviewer/' + s.id }, { label: 'Editar' } ] } ), await editor( s ) );
	} } );

	/* ================================================================ Ficha de la conexión */
	B.registerView( 'dataviewer/:id', { title: 'Sitio conectado', async render( ctx ) {
		const el = ctx.el;
		const id = ctx.params.id;
		const route = 'dataviewer/' + id;
		const s = await api( 'dataviewer/items/' + id );
		ctx.setTitle( s.name );
		const canEdit = B.can( 'bxc_dataviewer_edit' );
		const reload = () => B.navigate( route, { replace: true } );
		const usable = s.status === 'active' && ! s.legacy && s.has_keypass;
		const actions = [];
		if ( usable ) actions.push( statsLink( s.id, 'Abrir estadísticas', 'bxc-btn' ) );
		const menu = [];
		if ( canEdit ) {
			menu.push( { label: 'Editar conexión', icon: 'edit', onClick: () => B.navigate( route + '/edit' ) } );
			if ( usable ) menu.push( { label: 'Comprobar y actualizar', icon: 'refresh', onClick: async () => { try { const r = await api( 'dataviewer/items/' + s.id + '/check', { method: 'POST' } ); B.toast( 'Conexión correcta (' + r.result.latency_ms + ' ms).', 'success' ); reload(); } catch ( e ) { B.errorToast( e ); reload(); } } } );
			menu.push( { label: s.status === 'active' ? 'Desactivar' : 'Activar', icon: s.status === 'active' ? 'clock' : 'play', onClick: async () => { try { await api( 'dataviewer/items/' + s.id, { method: 'PUT', body: { status: s.status === 'active' ? 'disabled' : 'active' } } ); reload(); } catch ( e ) { B.errorToast( e ); } } } );
			if ( s.source === 'remote' && s.keypass_hint ) menu.push( 'sep', { label: 'Eliminar clave guardada', icon: 'shield', danger: true, onClick: async () => { if ( ! await B.confirm( { title: 'Eliminar clave', message: 'DATA-VIEWER dejará de consultar el sitio. Revoque también la clave en el STATS del sitio (Estadísticas > Ajustes > Conexión con DATA-VIEWER).', confirmLabel: 'Eliminar clave', danger: true } ) ) return; try { await api( 'dataviewer/items/' + s.id + '/revoke', { method: 'POST' } ); B.toast( 'Clave eliminada.', 'success' ); reload(); } catch ( e ) { B.errorToast( e ); } } } );
		}
		if ( menu.length ) actions.push( B.dropdown( { items: menu, label: 'Acciones', iconName: 'menu', btnClass: 'bxc-btn bxc-btn--secondary' } ) );
		if ( B.can( 'bxc_dataviewer_delete' ) ) actions.push( B.deleteButton( { base: 'dataviewer', id: s.id, title: s.name, after: () => B.navigate( 'dataviewer' ) } ) );
		el.appendChild( B.pageHead( { title: s.name, subtitle: s.source === 'local' ? 'STATS de este sitio' : s.url, breadcrumb: [ { label: 'Datos de clientes', route: 'dataviewer' }, { label: s.name } ], actions } ) );

		const rm = s.remote || {};
		const conn = s.legacy ? 'revoked' : s.connection;
		el.appendChild( h( 'div', { class: 'bxc-dv-conn bxc-dv-conn--' + ( s.status === 'active' ? conn : 'disabled' ) },
			h( 'div', null, s.status === 'active' ? connBadge( conn ) : B.statusBadge( s.status, STATUS ) ),
			h( 'div', { class: 'bxc-grow bxc-small' }, s.legacy ? 'Conexión de DATA-LINK (retirado de la suite): edítela e indique el UID y la clave del STATS del sitio.' : s.status !== 'active' ? 'Conexión desactivada.' : conn === 'error' ? s.last_error : conn === 'revoked' ? 'Sin clave: edite la conexión e indique la clave generada en el STATS del sitio.' : 'Datos en vivo desde el STATS del sitio (caché de pocos minutos).' ),
			h( 'dl', { class: 'bxc-dv-meta' },
				h( 'dt', null, 'Última comprobación' ), h( 'dd', { title: s.last_check_at ? fmt.datetime( s.last_check_at ) : '' }, ago( s.last_check_at ) ),
				rm.version ? [ h( 'dt', null, 'STATS' ), h( 'dd', null, rm.version + ( rm.core ? ' · suite' : ' · independiente' ) ) ] : null,
				rm.version ? [ h( 'dt', null, 'Leads' ), h( 'dd', null, rm.leads ? 'compartidos' : 'no compartidos' ) ] : null,
				s.source === 'remote' ? [ h( 'dt', null, 'Clave' ), h( 'dd', { class: 'bxc-mono' }, s.keypass_hint || '—' ) ] : null ) ) );

		if ( ! usable ) return;
		const box = h( 'div', { style: { marginTop: '16px' } }, h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
		el.appendChild( box );
		try {
			const q = { preset: 'last_30', compare: 'previous' };
			const ov = await api( 'dataviewer/items/' + id + '/stats/overview', { query: q } );
			const c = ov.current, dl = ov.delta || {};
			B.clear( box ).append(
				h( 'h2', { class: 'bxc-h3', style: { margin: '0 0 8px' } }, 'Últimos 30 días' ),
				h( 'div', { class: 'bxc-grid-stats bxc-dv-kpis' },
					stat( 'Sesiones', num( c.sessions ), delta( dl.sessions ) ),
					stat( 'Visitantes', num( c.visitors ), delta( dl.visitors ) ),
					stat( 'Páginas vistas', num( c.pageviews ), delta( dl.pageviews ) ),
					stat( 'Conversiones', num( c.conversions ), delta( dl.conversions ) ),
					stat( 'Tasa de conversión', pct( c.conv_rate ), delta( dl.conv_rate ) ),
					stat( 'Rebote', pct( c.bounce_rate ), delta( dl.bounce_rate, { inverse: true } ) ),
					stat( 'Eventos', num( c.events ), delta( dl.events ) ),
					ov.leads !== null && ov.leads !== undefined ? stat( 'Leads', num( ov.leads ) ) : stat( 'Valor', num( c.value ) )
				),
				h( 'div', { class: 'bxc-row', style: { marginTop: '12px' } }, statsLink( s.id, 'Ver todas las estadísticas', 'bxc-btn' ) )
			);
		} catch ( e ) {
			B.clear( box ).append( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
		}
	} } );

	/* ================================================================ Estadísticas del sitio (interfaz de STATS, solo lectura) */
	if ( window.BXCStatsUI ) {
		window.BXCStatsUI.mount( B, {
			pattern: 'dataviewer/:site/stats',
			remote: true,
			bind: ( p ) => ( { route: 'dataviewer/' + p.site + '/stats', api: 'dataviewer/items/' + p.site + '/stats' } ),
			crumbs: ( title, meta, extra ) => [ { label: 'Datos de clientes', route: 'dataviewer' }, meta ? { label: meta.site_name, route: 'dataviewer/' + meta.site_id } : null ].filter( Boolean ).concat( extra || [ { label: title } ] ),
		} );
	}
}( window.BXC ) );
