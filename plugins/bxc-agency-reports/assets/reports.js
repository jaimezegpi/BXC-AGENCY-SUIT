/* BXC REPORTS — informes profesionales para clientes */
( function ( B ) {
	const { h, icon, api, fmt, clear } = B;
	const canEdit = () => B.can( 'bxc_reports_edit' );
	const canDelete = () => B.can( 'bxc_reports_delete' );
	const STATUS = { draft: [ '', 'Borrador' ], ready: [ 'success', 'Generado' ], archived: [ '', 'Archivado' ] };
	const VSTATUS = { queued: [ 'info', 'En cola' ], running: [ 'info', 'Generando…' ], done: [ 'success', 'Lista' ], error: [ 'critical', 'Error' ] };
	const SEC_ICON = { summary: 'list', data: 'activity', text: 'file', image: 'image', conclusions: 'flag', pagebreak: 'columns' };
	let META = null;
	const meta = async () => ( META = META || await api( 'reports/meta' ) );
	const size = ( b ) => ( b > 1048576 ? ( b / 1048576 ).toFixed( 1 ) + ' MB' : Math.max( 1, Math.round( b / 1024 ) ) + ' KB' );
	const uid = () => Math.random().toString( 36 ).slice( 2, 10 );
	const card = ( title, ...body ) => h( 'div', { class: 'bxc-card' }, title ? h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, title ) ) : null, ...body );
	const alertBox = ( el, msg, kind = 'critical' ) => { clear( el ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--' + kind }, icon( 'alert' ), msg ) ); };

	/** Vista previa: POST que devuelve HTML (no JSON); se muestra en un iframe aislado sin scripts. */
	async function fetchPreview( body ) {
		const res = await fetch( B.boot.rest + 'reports/preview', { method: 'POST', credentials: 'same-origin', headers: { 'X-WP-Nonce': B.boot.nonce, 'Content-Type': 'application/json' }, body: JSON.stringify( body ) } );
		const text = await res.text();
		if ( ! res.ok ) {
			let msg = 'No se pudo generar la vista previa (' + res.status + ').';
			try { msg = JSON.parse( text ).message || msg; } catch ( e ) { /* HTML */ }
			throw new Error( msg );
		}
		return text;
	}
	const frame = ( attrs = {} ) => h( 'iframe', Object.assign( { class: 'bxc-rp-frame', sandbox: '', title: 'Vista previa del informe', referrerpolicy: 'no-referrer' }, attrs ) );

	/* ================================================================ Listado */
	B.registerView( 'reports', {
		title: 'Informes',
		async render( ctx ) {
			const m = await meta();
			const actions = [ h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'reports/templates' ), 'data-route': 'reports/templates' }, icon( 'layers', 16 ), 'Plantillas' ) ];
			if ( canEdit() ) actions.push( h( 'a', { class: 'bxc-btn', href: B.routeHref( 'reports/new' ), 'data-route': 'reports/new' }, icon( 'plus', 16 ), 'Nuevo informe' ) );
			ctx.el.appendChild( B.pageHead( { title: 'Informes', subtitle: 'Informes para clientes con datos reales de todos los módulos: PDF, versión web y historial de versiones.', actions } ) );
			if ( ! m.pdf_available ) ctx.el.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--warning', style: { marginBottom: '16px' } }, icon( 'alert' ), 'El servidor no tiene las extensiones necesarias para generar PDF (mbstring y DOM). Solo estará disponible la vista previa.' ) );
			ctx.el.appendChild( B.dataList( {
				endpoint: 'reports/items', searchPlaceholder: 'Buscar informe…',
				filters: [
					{ name: 'report_type', label: 'Todos los tipos', options: m.types.map( ( t ) => ( { value: t.key, label: t.label } ) ) },
					{ name: 'status', label: 'No archivados', options: Object.entries( m.statuses ).map( ( [ value, label ] ) => ( { value, label } ) ) },
				],
				columns: [
					{ key: 'title', label: 'Informe', sortable: true, render: ( r ) => h( 'div', null, h( 'a', { href: B.routeHref( r.route ), 'data-route': r.route, style: { fontWeight: 600 } }, r.title ), h( 'div', { class: 'bxc-small bxc-muted' }, r.type_label + ' · ' + r.template_label ) ) },
					{ key: 'client_name', label: 'Cliente', render: ( r ) => r.client_name || '—' },
					{ key: 'period', label: 'Período', render: ( r ) => h( 'span', { class: 'bxc-small' }, r.period_resolved ? r.period_resolved.label : '—' ) },
					{ key: 'last', label: 'Última versión', render: ( r ) => r.last_version ? h( 'div', null, B.statusBadge( r.last_version.status, VSTATUS ), h( 'div', { class: 'bxc-small bxc-muted' }, 'v' + r.last_version.version + ' · ' + fmt.datetime( r.last_version.created_at ) ) ) : h( 'span', { class: 'bxc-muted bxc-small' }, 'Sin generar' ) },
					{ key: 'status', label: 'Estado', render: ( r ) => B.statusBadge( r.status, STATUS ) },
					{ key: 'actions', label: '', render: ( r ) => r.last_version && r.last_version.has_pdf ? h( 'a', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', href: B.restUrl( 'reports/versions/' + r.last_version.id + '/pdf' ), 'aria-label': 'Descargar PDF de ' + r.title, 'data-bxc-tooltip': 'Descargar PDF', onclick: ( e ) => e.stopPropagation() }, icon( 'download', 14 ) ) : null },
				],
				onRow: ( r ) => B.navigate( r.route ),
				empty: { icon: 'report', title: 'Sin informes', text: 'Cree un informe a partir de un tipo predefinido o de una plantilla.' },
			} ) );
		},
	} );

	/* ================================================================ Constructor */
	function sourceLabel( m, key ) {
		const s = m.sources.find( ( x ) => x.key === key );
		return s ? s.module_name + ' · ' + s.label : key;
	}

	function sectionEditor( m, s, onChange ) {
		const body = h( 'div', { class: 'bxc-rp-sec__body' } );
		const set = ( k, v ) => { s[ k ] = v; onChange(); };
		const titleIn = h( 'input', { class: 'bxc-input', value: s.title || '', placeholder: 'Título (opcional: se usa el nombre por defecto)', 'aria-label': 'Título de la sección', oninput: ( e ) => set( 'title', e.target.value ) } );
		if ( s.type !== 'pagebreak' ) body.appendChild( h( 'label', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Título' ), titleIn ) );
		if ( s.type === 'data' ) {
			const src = m.sources.find( ( x ) => x.key === s.source ) || { indicators: {}, displays: [ 'kpis' ] };
			const groups = {};
			m.sources.forEach( ( x ) => ( groups[ x.module_name ] = groups[ x.module_name ] || [] ).push( x ) );
			const sel = h( 'select', { class: 'bxc-select', 'aria-label': 'Fuente de datos', onchange: ( e ) => { s.source = e.target.value; s.indicators = []; onChange( true ); } },
				Object.entries( groups ).map( ( [ g, list ] ) => h( 'optgroup', { label: g }, list.map( ( x ) => h( 'option', { value: x.key, selected: x.key === s.source, disabled: ! x.available }, x.label + ( x.available ? '' : ' (' + x.reason + ')' ) ) ) ) ) );
			const disp = h( 'select', { class: 'bxc-select', 'aria-label': 'Mostrar', onchange: ( e ) => set( 'display', e.target.value ) },
				[ 'all' ].concat( src.displays ).map( ( d ) => h( 'option', { value: d, selected: d === s.display }, m.displays[ d ] ) ) );
			body.appendChild( h( 'div', { class: 'bxc-rp-2' },
				h( 'label', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Fuente de datos' ), sel, src.description ? h( 'span', { class: 'bxc-help' }, src.description ) : null ),
				h( 'label', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Mostrar' ), disp ) ) );
			const inds = Object.entries( src.indicators || {} );
			if ( inds.length ) {
				const chosen = new Set( s.indicators || [] );
				body.appendChild( h( 'fieldset', { class: 'bxc-rp-inds' }, h( 'legend', { class: 'bxc-label' }, 'Indicadores (ninguno marcado = todos)' ),
					inds.map( ( [ k, label ] ) => h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', checked: chosen.has( k ), onchange: ( e ) => { e.target.checked ? chosen.add( k ) : chosen.delete( k ); set( 'indicators', [ ...chosen ] ); } } ), label ) ) ) );
			}
			body.appendChild( h( 'label', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Comentario del analista (opcional)' ), h( 'textarea', { class: 'bxc-textarea', rows: 2, oninput: ( e ) => set( 'comment', e.target.value ) }, s.comment || '' ) ) );
		} else if ( s.type === 'text' || s.type === 'conclusions' ) {
			body.appendChild( h( 'label', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Texto' ), h( 'textarea', { class: 'bxc-textarea', rows: 6, oninput: ( e ) => set( 'content', e.target.value ) }, s.content || '' ), h( 'span', { class: 'bxc-help' }, 'Admite párrafos y formato básico (<p>, <strong>, <em>, <ul>, <li>, <h3>, enlaces). Una sección vacía no aparece en el informe.' ) ) );
		} else if ( s.type === 'image' ) {
			const name = h( 'span', { class: 'bxc-small bxc-muted' }, s.asset_id ? 'Recurso #' + s.asset_id : 'Sin imagen' );
			body.appendChild( h( 'div', { class: 'bxc-row' },
				h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', disabled: ! m.can.assets, onclick: async () => { const a = await B.pickAsset( { kind: '' } ); if ( a ) { s.asset_id = a.asset_id || a.id; name.textContent = a.name; onChange(); } } }, icon( 'image', 14 ), 'Elegir de recursos' ), name ) );
			if ( ! m.can.assets ) body.appendChild( h( 'p', { class: 'bxc-help' }, 'Requiere el módulo de recursos (ASSETS) y permiso para verlo.' ) );
			body.appendChild( h( 'label', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Pie de imagen' ), h( 'input', { class: 'bxc-input', value: s.caption || '', oninput: ( e ) => set( 'caption', e.target.value ) } ) ) );
		} else if ( s.type === 'summary' ) {
			body.appendChild( h( 'p', { class: 'bxc-help' }, 'Se redacta automáticamente con los indicadores principales y los puntos de atención de las demás secciones. Nunca inventa valores.' ) );
		}
		return body;
	}

	function sectionsBuilder( m, state, onChange ) {
		const list = h( 'ol', { class: 'bxc-rp-secs' } );
		const open = new Set();
		function move( i, d ) {
			const j = i + d;
			if ( j < 0 || j >= state.sections.length ) return;
			[ state.sections[ i ], state.sections[ j ] ] = [ state.sections[ j ], state.sections[ i ] ];
			draw(); onChange();
		}
		function draw() {
			clear( list );
			state.sections.forEach( ( s, i ) => {
				s.id = s.id || uid();
				const isOpen = open.has( s.id );
				const src = s.type === 'data' ? m.sources.find( ( x ) => x.key === s.source ) : null;
				const label = s.title || ( src ? src.label : ( s.type === 'data' ? s.source : m.section_types[ s.type ] ) );
				const sub = src ? src.module_name : m.section_types[ s.type ];
				const head = h( 'div', { class: 'bxc-rp-sec__head' },
					h( 'button', { class: 'bxc-rp-sec__toggle', type: 'button', 'aria-expanded': String( isOpen ), onclick: () => { isOpen ? open.delete( s.id ) : open.add( s.id ); draw(); } },
						icon( SEC_ICON[ s.type ] || 'file', 16 ), h( 'span', { class: 'bxc-rp-sec__title' }, label ), h( 'span', { class: 'bxc-small bxc-muted bxc-rp-sec__sub' }, sub ) ),
					h( 'div', { class: 'bxc-rp-sec__tools' },
						h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Subir', disabled: ! i, onclick: () => move( i, -1 ) }, icon( 'chevron-up', 14 ) ),
						h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Bajar', disabled: i === state.sections.length - 1, onclick: () => move( i, 1 ) }, icon( 'chevron-down', 14 ) ),
						h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': s.hidden ? 'Mostrar sección' : 'Ocultar sección', 'data-bxc-tooltip': s.hidden ? 'Mostrar' : 'Ocultar', onclick: () => { s.hidden = ! s.hidden; draw(); onChange(); } }, icon( s.hidden ? 'eye' : 'x', 14 ) ),
						h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Quitar sección', 'data-bxc-tooltip': 'Quitar', onclick: () => { state.sections.splice( i, 1 ); draw(); onChange(); } }, icon( 'trash', 14 ) ) ) );
				list.appendChild( h( 'li', { class: 'bxc-rp-sec' + ( s.hidden ? ' is-hidden' : '' ) }, head, isOpen ? sectionEditor( m, s, ( redraw ) => { if ( redraw ) draw(); onChange(); } ) : null ) );
			} );
			if ( ! state.sections.length ) list.appendChild( h( 'li', { class: 'bxc-muted bxc-small' }, 'Sin secciones. Agregue al menos una.' ) );
		}
		const add = B.dropdown( { label: 'Agregar sección', iconName: 'plus', btnClass: 'bxc-btn bxc-btn--secondary bxc-btn--sm', items: Object.entries( m.section_types ).map( ( [ type, label ] ) => ( { label, icon: SEC_ICON[ type ], onClick: () => {
			const s = { id: uid(), type, title: '' };
			if ( type === 'data' ) Object.assign( s, { source: ( m.sources.find( ( x ) => x.available ) || m.sources[ 0 ] ).key, display: 'all', indicators: [] } );
			state.sections.push( s ); open.add( s.id ); draw(); onChange();
		} } ) ) } );
		draw();
		const root = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } }, list, h( 'div', null, add ) );
		root.redraw = draw;
		return root;
	}

	async function builder( ctx, rec ) {
		const m = await meta();
		const isNew = ! rec;
		const state = rec ? JSON.parse( JSON.stringify( rec ) ) : { title: '', subtitle: '', report_type: 'executive', template: 'executive', client_id: 0, campaign_id: 0, period: { preset: 'last_30', compare: true }, sections: [], branding: { show_cover: true }, notes: '' };
		const fromTpl = ctx.query.template ? m.custom.find( ( t ) => t.id === ctx.query.template ) : null;
		if ( isNew && fromTpl ) Object.assign( state, { report_type: fromTpl.report_type, template: fromTpl.design, sections: fromTpl.sections, branding: fromTpl.branding } );
		if ( isNew && ! fromTpl ) state.sections = JSON.parse( JSON.stringify( m.types.find( ( t ) => t.key === state.report_type ).sections ) );
		state.branding = Object.assign( { show_cover: true }, state.branding || {} );
		let touched = ! isNew || !! fromTpl;
		const err = h( 'div' );
		const pv = frame();
		const pvState = h( 'span', { class: 'bxc-small bxc-muted' } );
		let timer = null;
		let seq = 0;
		async function refresh() {
			const my = ++seq;
			pvState.textContent = 'Actualizando…';
			try {
				const html = await fetchPreview( Object.assign( {}, payload(), { report_id: state.id || 0 } ) );
				if ( my !== seq ) return;
				pv.srcdoc = html;
				pvState.textContent = 'Datos actuales · ' + new Date().toLocaleTimeString();
			} catch ( e ) { if ( my === seq ) pvState.textContent = e.message; }
		}
		const changed = () => { clearTimeout( timer ); timer = setTimeout( refresh, 900 ); };

		const typeSel = B.field( { label: 'Tipo de informe', name: 'report_type', type: 'select', value: state.report_type, options: m.types.map( ( t ) => ( { value: t.key, label: t.label } ) ) } );
		const designSel = B.field( { label: 'Diseño', name: 'template', type: 'select', value: state.template, options: m.designs.map( ( d ) => ( { value: d.key, label: d.label + ' — ' + d.description } ) ) } );
		const secs = sectionsBuilder( m, state, () => { touched = true; changed(); } );
		typeSel.querySelector( 'select' ).addEventListener( 'change', async ( e ) => {
			const t = m.types.find( ( x ) => x.key === e.target.value );
			state.report_type = t.key;
			if ( ! touched || await B.confirm( { title: 'Cambiar estructura', message: '¿Reemplazar las secciones actuales por las del tipo «' + t.label + '»?', confirmLabel: 'Reemplazar' } ) ) {
				state.sections = JSON.parse( JSON.stringify( t.sections ) );
				state.template = t.design;
				designSel.querySelector( 'select' ).value = t.design;
				secs.redraw();
				touched = false;
			}
			changed();
		} );
		const presetSel = B.field( { label: 'Período', name: 'preset', type: 'select', value: state.period.preset, options: Object.entries( m.presets ).map( ( [ value, label ] ) => ( { value, label } ) ) } );
		const from = B.field( { label: 'Desde', name: 'from', type: 'date', value: state.period.from || '' } );
		const to = B.field( { label: 'Hasta', name: 'to', type: 'date', value: state.period.to || '' } );
		const dates = h( 'div', { class: 'bxc-rp-2' }, from, to );
		const syncDates = () => { dates.hidden = presetSel.querySelector( 'select' ).value !== 'custom'; };
		syncDates();
		presetSel.addEventListener( 'change', syncDates );
		const compare = h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', name: 'compare', checked: state.period.compare !== false } ), 'Comparar con el período anterior de igual duración' );
		const general = h( 'div', { class: 'bxc-form-grid' },
			B.field( { label: 'Título', name: 'title', value: state.title, required: true, span: true, placeholder: 'Ej.: Informe mensual de resultados — Noviembre' } ),
			B.field( { label: 'Subtítulo', name: 'subtitle', value: state.subtitle, span: true } ),
			typeSel, designSel,
			B.clientPicker( { value: state.client_id } ),
			B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: state.campaign_id, label: 'Campaña (opcional)', emptyLabel: '— Sin campaña —' } ),
			presetSel, h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, ' ' ), compare ),
			h( 'div', { style: { gridColumn: '1 / -1' } }, dates ) );
		general.addEventListener( 'change', changed );
		general.addEventListener( 'input', ( e ) => e.target.name === 'title' || e.target.name === 'subtitle' ? changed() : null );

		const b = state.branding;
		const logoName = h( 'span', { class: 'bxc-small bxc-muted' }, b.logo_asset_id ? 'Recurso #' + b.logo_asset_id : 'Automático: logotipo del cliente en Recursos' );
		const brand = h( 'div', { class: 'bxc-form-grid' },
			B.field( { label: 'Color principal', name: 'primary', type: 'color', value: b.primary || '#1f3a5f', help: 'Se aplica con el diseño «Personalizada» o si lo cambia.' } ),
			B.field( { label: 'Color de acento', name: 'accent', type: 'color', value: b.accent || '#2f80ed' } ),
			B.field( { label: 'Nombre de la agencia', name: 'agency_name', value: b.agency_name || '', placeholder: 'Por defecto: nombre del sitio' } ),
			B.field( { label: 'Pie de página', name: 'footer', value: b.footer || '' } ),
			h( 'div', { class: 'bxc-field', style: { gridColumn: '1 / -1' } }, h( 'span', { class: 'bxc-label' }, 'Logotipo' ), h( 'div', { class: 'bxc-row' },
				h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', disabled: ! m.can.assets, onclick: async () => { const a = await B.pickAsset( { kind: 'logo' } ); if ( a ) { b.logo_asset_id = a.asset_id || a.id; logoName.textContent = a.name; changed(); } } }, icon( 'image', 14 ), 'Elegir' ),
				h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => { b.logo_asset_id = 0; logoName.textContent = 'Automático: logotipo del cliente en Recursos'; changed(); } }, 'Automático' ), logoName ) ),
			h( 'div', { class: 'bxc-row', style: { gridColumn: '1 / -1' } },
				[ [ 'show_cover', 'Portada' ], [ 'show_toc', 'Índice' ], [ 'confidential', 'Marcar como confidencial' ] ].map( ( [ k, l ] ) => h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', name: k, checked: !! b[ k ] } ), l ) ) ) );
		let colorTouched = { primary: !! b.primary, accent: !! b.accent };
		brand.addEventListener( 'input', ( e ) => { if ( e.target.type === 'color' ) colorTouched[ e.target.name ] = true; } );
		brand.addEventListener( 'change', changed );

		function payload() {
			const g = B.formData( general );
			const br = B.formData( brand );
			state.title = g.title; state.subtitle = g.subtitle; state.report_type = g.report_type; state.template = g.template;
			state.client_id = Number( g.client_id ) || 0;
			if ( g.campaign_id !== undefined ) state.campaign_id = Number( g.campaign_id ) || 0;
			state.period = { preset: g.preset, from: g.from || '', to: g.to || '', compare: !! general.querySelector( '[name=compare]' ).checked };
			Object.assign( b, { agency_name: br.agency_name, footer: br.footer, primary: colorTouched.primary ? br.primary : '', accent: colorTouched.accent ? br.accent : '' } );
			[ 'show_cover', 'show_toc', 'confidential' ].forEach( ( k ) => ( b[ k ] = !! brand.querySelector( '[name=' + k + ']' ).checked ) );
			return { title: state.title, subtitle: state.subtitle, report_type: state.report_type, template: state.template, client_id: state.client_id, campaign_id: state.campaign_id, period: state.period, sections: state.sections, branding: b, notes: state.notes || '' };
		}

		const save = h( 'button', { class: 'bxc-btn', type: 'button' }, isNew ? 'Crear informe' : 'Guardar cambios' );
		const saveGen = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, icon( 'file', 16 ), 'Guardar y generar PDF' );
		async function doSave( gen ) {
			const body = payload();
			if ( ! body.title.trim() ) { alertBox( err, 'El título es obligatorio.' ); err.scrollIntoView( { block: 'center' } ); return; }
			try {
				const r = await api( state.id ? 'reports/items/' + state.id : 'reports/items', { method: state.id ? 'PUT' : 'POST', body } );
				B.toast( 'Informe guardado.', 'success' );
				if ( gen ) await generate( r.id );
				B.navigate( r.route );
			} catch ( x ) { alertBox( err, x.message ); err.scrollIntoView( { block: 'center' } ); }
		}
		save.addEventListener( 'click', () => B.withLoading( save, () => doSave( false ) ) );
		saveGen.addEventListener( 'click', () => B.withLoading( saveGen, () => doSave( true ) ) );

		const left = h( 'div', { class: 'bxc-stack' }, err,
			card( 'Datos generales', general ),
			card( 'Estructura del informe', h( 'p', { class: 'bxc-help', style: { marginTop: 0 } }, 'La portada es automática. Despliegue una sección para configurarla; el orden es el del informe.' ), secs ),
			card( 'Marca y presentación', brand ),
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( state.id ? 'reports/' + state.id : 'reports' ), 'data-route': state.id ? 'reports/' + state.id : 'reports' }, 'Cancelar' ), m.pdf_available ? saveGen : null, save ) );
		const right = h( 'div', { class: 'bxc-rp-pv' }, h( 'div', { class: 'bxc-card bxc-card--flush' },
			h( 'div', { class: 'bxc-card__head', style: { padding: '12px 16px', margin: 0 } }, h( 'h2', { class: 'bxc-h3' }, 'Vista previa' ), h( 'div', { class: 'bxc-row' }, pvState, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Actualizar vista previa', onclick: refresh }, icon( 'refresh', 14 ) ) ) ),
			pv ) );
		refresh();
		return h( 'div', { class: 'bxc-rp-builder' }, left, right );
	}

	B.registerView( 'reports/new', { title: 'Nuevo informe', async render( ctx ) {
		ctx.el.append( B.pageHead( { title: 'Nuevo informe', breadcrumb: [ { label: 'Informes', route: 'reports' }, { label: 'Nuevo' } ] } ), await builder( ctx, null ) );
	} } );
	B.registerView( 'reports/:id/edit', { title: 'Editar informe', async render( ctx ) {
		const r = await api( 'reports/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + r.title, breadcrumb: [ { label: 'Informes', route: 'reports' }, { label: r.title, route: r.route }, { label: 'Editar' } ] } ), await builder( ctx, r ) );
	} } );

	/* ================================================================ Generación */
	async function generate( id, mode = 'auto' ) {
		const r = await api( 'reports/items/' + id + '/generate', { method: 'POST', body: { mode } } );
		if ( r.async ) B.toast( 'Generación en segundo plano. Recibirá una notificación al terminar.', 'info' );
		else B.toast( 'Versión ' + r.version.version + ' generada (' + r.version.pdf_pages + ' páginas).', 'success' );
		return r;
	}

	function versionsTable( rep, onUpdate ) {
		const box = h( 'div' );
		let page = 1;
		let poll = null;
		async function load() {
			clearTimeout( poll );
			if ( ! box.isConnected && page !== 0 && box.dataset.loaded ) return;
			box.dataset.loaded = '1';
			let r;
			try { r = await api( 'reports/items/' + rep.id + '/versions', { query: { page, per_page: 10 } } ); } catch ( e ) { alertBox( box, e.message ); return; }
			clear( box );
			if ( r.pending ) {
				box.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--info', style: { margin: '16px' } }, icon( 'clock' ), 'Generando la versión ' + r.pending.version + '… La lista se actualiza sola.' ) );
				poll = setTimeout( () => { load(); if ( onUpdate ) onUpdate(); }, 4000 );
			}
			if ( ! r.items.length ) { box.appendChild( h( 'div', { class: 'bxc-empty' }, icon( 'file', 32 ), h( 'p', null, 'Aún no hay versiones. Use «Generar» para crear la primera.' ) ) ); return; }
			box.appendChild( h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' },
				h( 'thead', null, h( 'tr', null, [ 'Versión', 'Generada', 'Período', 'Datos al', 'Estado', 'PDF', 'Por', '' ].map( ( t ) => h( 'th', null, t ) ) ) ),
				h( 'tbody', null, r.items.map( ( v ) => h( 'tr', null,
					h( 'td', null, h( 'strong', null, 'v' + v.version ) ),
					h( 'td', null, fmt.datetime( v.created_at ), v.mode === 'async' ? h( 'div', { class: 'bxc-small bxc-muted' }, 'En segundo plano' ) : null ),
					h( 'td', { class: 'bxc-small' }, fmt.date( v.period_from ) + ' – ' + fmt.date( v.period_to ) ),
					h( 'td', { class: 'bxc-small' }, v.data_as_of ? fmt.datetime( v.data_as_of ) : '—' ),
					h( 'td', null, B.statusBadge( v.status, VSTATUS ), v.error ? h( 'div', { class: 'bxc-small', style: { color: 'var(--bxc-critical)' } }, v.error ) : null ),
					h( 'td', { class: 'bxc-small' }, v.has_pdf ? v.pdf_pages + ' pág. · ' + size( v.pdf_size ) : '—' ),
					h( 'td', { class: 'bxc-small' }, v.user_name || '—' ),
					h( 'td', null, h( 'div', { class: 'bxc-row', style: { gap: '4px', flexWrap: 'nowrap' } },
						v.has_pdf ? h( 'a', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', href: B.restUrl( 'reports/versions/' + v.id + '/pdf' ) }, icon( 'download', 14 ), 'PDF' ) : null,
						v.has_html ? h( 'a', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', href: B.restUrl( 'reports/versions/' + v.id + '/html' ), target: '_blank', rel: 'noopener' }, icon( 'external', 14 ), 'Web' ) : null,
						canDelete() && [ 'done', 'error' ].includes( v.status ) ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Eliminar versión ' + v.version, onclick: async () => {
							if ( ! await B.confirm( { title: 'Eliminar versión', message: '¿Eliminar la versión ' + v.version + ' y sus archivos? No se puede deshacer.', confirmLabel: 'Eliminar', danger: true } ) ) return;
							try { await api( 'reports/versions/' + v.id, { method: 'DELETE' } ); B.toast( 'Versión eliminada.', 'success' ); load(); } catch ( e ) { B.errorToast( e ); }
						} }, icon( 'trash', 14 ) ) : null ) ) ) ) ) ) ) );
			if ( r.pages > 1 ) box.appendChild( h( 'div', { style: { padding: '12px 16px' } }, B.pagination( { page: r.page, totalPages: r.pages, total: r.total, onPage: ( p ) => { page = p; load(); } } ) ) );
		}
		load();
		box.reload = load;
		return box;
	}

	/* ================================================================ Detalle */
	B.registerView( 'reports/:id', { title: 'Informe', async render( ctx ) {
		const el = ctx.el;
		const m = await meta();
		const rep = await api( 'reports/items/' + ctx.params.id );
		ctx.setTitle( rep.title );
		let versions = null;
		const genBtn = h( 'button', { class: 'bxc-btn', type: 'button', disabled: ! m.pdf_available }, icon( 'file', 16 ), 'Generar' );
		genBtn.addEventListener( 'click', () => B.withLoading( genBtn, async () => { try { await generate( rep.id ); versions && versions.reload(); } catch ( e ) { B.errorToast( e ); if ( versions ) versions.reload(); } } ) );
		const actions = [];
		const last = rep.last_version && rep.last_version.has_pdf ? rep.last_version : null;
		if ( last ) actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.restUrl( 'reports/versions/' + last.id + '/pdf' ) }, icon( 'download', 16 ), 'Último PDF' ) );
		if ( canEdit() ) actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'reports/' + rep.id + '/edit' ), 'data-route': 'reports/' + rep.id + '/edit' }, icon( 'edit', 16 ), 'Editar' ), genBtn );
		actions.push( ...B.renderRecordActions( 'reports', rep ) );
		const more = [];
		if ( canEdit() ) {
			more.push( { label: 'Generar en segundo plano', icon: 'clock', onClick: async () => { try { await generate( rep.id, 'async' ); versions && versions.reload(); } catch ( e ) { B.errorToast( e ); } } } );
			more.push( { label: 'Duplicar', icon: 'copy', onClick: async () => { try { const r = await api( 'reports/items/' + rep.id + '/duplicate', { method: 'POST' } ); B.toast( 'Informe duplicado.', 'success' ); B.navigate( r.route ); } catch ( e ) { B.errorToast( e ); } } } );
			more.push( { label: 'Guardar como plantilla', icon: 'layers', onClick: () => saveTemplate( rep ) } );
		}
		// «Crear tarea» lo aporta TASKS como acción de registro; aquí se ofrece la variante con el contexto del informe.
		if ( m.can.tasks && canEdit() ) more.push( { label: 'Tarea de seguimiento con resumen del informe', icon: 'tasks', onClick: () => taskDialog( rep ) } );
		if ( canEdit() && rep.status !== 'archived' ) more.push( { label: 'Archivar', icon: 'archive', onClick: async () => { try { await api( 'reports/items/' + rep.id, { method: 'PUT', body: { status: 'archived' } } ); B.toast( 'Informe archivado.', 'success' ); B.navigate( 'reports' ); } catch ( e ) { B.errorToast( e ); } } } );
		if ( canDelete() ) more.push( 'sep', { label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => {
			if ( ! await B.confirm( { title: 'Eliminar informe', message: '¿Eliminar «' + rep.title + '» y todas sus versiones (PDF y HTML)? No se puede deshacer.', confirmLabel: 'Eliminar', danger: true } ) ) return;
			try { await api( 'reports/items/' + rep.id, { method: 'DELETE' } ); B.toast( 'Informe eliminado.', 'success' ); B.navigate( 'reports' ); } catch ( e ) { B.errorToast( e ); }
		} } );
		if ( more.length ) actions.push( B.dropdown( { items: more } ) );
		el.appendChild( B.pageHead( { title: rep.title, subtitle: [ rep.type_label, rep.template_label, rep.client_name ].filter( Boolean ).join( ' · ' ), breadcrumb: [ { label: 'Informes', route: 'reports' }, { label: rep.title } ], actions } ) );
		const pr = rep.period_resolved;
		el.appendChild( h( 'div', { class: 'bxc-grid-stats' },
			stat( 'Período', pr.label, pr.compare ? 'Compara con ' + fmt.date( pr.prev_from ) + ' – ' + fmt.date( pr.prev_to ) : 'Sin comparación' ),
			stat( 'Secciones', String( rep.sections.filter( ( s ) => ! s.hidden ).length ), rep.sections.filter( ( s ) => s.type === 'data' && ! s.hidden ).length + ' con datos de módulos' ),
			stat( 'Versiones', String( rep.versions_count ), 'Se conservan las últimas ' + m.keep_versions ),
			stat( 'Última generación', last ? fmt.datetime( last.created_at ) : '—', last ? 'v' + last.version + ' · ' + last.pdf_pages + ' páginas' : 'Sin generar' ) ) );
		const tabs = [
			{ id: 'versions', label: 'Versiones', icon: 'file', render: ( p ) => { versions = versionsTable( rep ); p.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '16px' } }, versions ) ); } },
			{ id: 'view', label: 'Última versión', icon: 'eye', render: ( p ) => p.appendChild( last ? h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '16px' } }, frame( { src: B.restUrl( 'reports/versions/' + last.id + '/html' ), style: { height: '78vh' } } ) ) : h( 'div', { class: 'bxc-empty' }, icon( 'eye', 32 ), h( 'p', null, 'Genere el informe para ver la versión final.' ) ) ) },
			{ id: 'preview', label: 'Vista previa con datos actuales', icon: 'refresh', render: async ( p ) => {
				const f = frame( { style: { height: '78vh' } } );
				p.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '16px' } }, f ) );
				if ( ! canEdit() ) { f.srcdoc = '<p style="font-family:sans-serif;padding:16px">Requiere permiso de edición.</p>'; return; }
				try { f.srcdoc = await fetchPreview( { report_id: rep.id } ); } catch ( e ) { B.errorToast( e ); }
			} },
		];
		if ( B.can( 'bxc_reports_publish' ) ) tabs.push( { id: 'public', label: 'Enlace para el cliente', icon: 'link', render: ( p ) => p.appendChild( h( 'div', { class: 'bxc-card', style: { marginTop: '16px' } },
			h( 'p', { class: 'bxc-help', style: { marginTop: 0 } }, 'El enlace muestra siempre la última versión generada (no datos en vivo). Agregue /pdf al final para el PDF. Puede revocarlo en cualquier momento.' ),
			B.publicLinkPanel( { base: 'reports', record: rep, label: 'Enlace público del informe' } ) ) ) } );
		tabs.push( { id: 'history', label: 'Historial', icon: 'clock', render: ( p ) => p.appendChild( h( 'div', { style: { marginTop: '16px' } }, B.historyList( 'reports', rep.id ) ) ) } );
		el.appendChild( h( 'div', { style: { marginTop: '16px' } }, B.tabs( tabs, { active: ctx.query.tab || 'versions' } ) ) );
	} } );

	function stat( label, value, sub ) {
		return h( 'div', { class: 'bxc-card bxc-stat' }, h( 'div', { class: 'bxc-stat__label' }, label ), h( 'div', { class: 'bxc-stat__value bxc-rp-statv' }, value ), sub ? h( 'div', { class: 'bxc-small bxc-muted' }, sub ) : null );
	}

	function saveTemplate( rep ) {
		const name = h( 'input', { class: 'bxc-input', value: rep.title, 'aria-label': 'Nombre de la plantilla' } );
		const desc = h( 'input', { class: 'bxc-input', placeholder: 'Descripción (opcional)', 'aria-label': 'Descripción' } );
		const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Guardar plantilla' );
		const md = B.modal( { title: 'Guardar como plantilla', body: h( 'div', { class: 'bxc-stack' }, h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Guarda estructura, diseño y marca (sin cliente ni período) para reutilizarla.' ), name, desc ), actions: [ ok ] } );
		ok.addEventListener( 'click', () => B.withLoading( ok, async () => {
			try { await api( 'reports/items/' + rep.id + '/template', { method: 'POST', body: { name: name.value, description: desc.value } } ); META = null; B.toast( 'Plantilla guardada.', 'success' ); md.close(); } catch ( e ) { B.errorToast( e ); }
		} ) );
	}

	function taskDialog( rep ) {
		const title = h( 'input', { class: 'bxc-input', value: 'Seguimiento de informe: ' + rep.title, 'aria-label': 'Título de la tarea' } );
		const due = h( 'input', { class: 'bxc-input', type: 'date', 'aria-label': 'Vencimiento' } );
		const desc = h( 'textarea', { class: 'bxc-textarea', rows: 3, placeholder: 'Acciones a realizar a partir del informe…', 'aria-label': 'Descripción' } );
		const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Crear tarea' );
		const md = B.modal( { title: 'Crear tarea de seguimiento', body: h( 'div', { class: 'bxc-stack' }, title, h( 'label', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Vencimiento' ), due ), desc, h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'La tarea queda vinculada al informe, al cliente y a la campaña.' ) ), actions: [ ok ] } );
		ok.addEventListener( 'click', () => B.withLoading( ok, async () => {
			try { const r = await api( 'reports/items/' + rep.id + '/task', { method: 'POST', body: { title: title.value, due_date: due.value, description: desc.value } } ); md.close(); B.toast( 'Tarea creada.', 'success' ); B.navigate( r.route ); } catch ( e ) { B.errorToast( e ); }
		} ) );
	}

	/* ================================================================ Plantillas */
	B.registerView( 'reports/templates', { title: 'Plantillas de informe', async render( ctx ) {
		META = null;
		const m = await meta();
		ctx.el.appendChild( B.pageHead( { title: 'Plantillas', subtitle: 'Diseños disponibles, estructuras por tipo y plantillas guardadas por la agencia.', breadcrumb: [ { label: 'Informes', route: 'reports' }, { label: 'Plantillas' } ] } ) );
		ctx.el.appendChild( card( 'Diseños', h( 'div', { class: 'bxc-rp-designs' }, m.designs.map( ( d ) => h( 'div', { class: 'bxc-rp-design' },
			h( 'div', { class: 'bxc-rp-swatch', style: { background: d.primary } }, h( 'span', { style: { background: d.accent } } ) ),
			h( 'strong', null, d.label ), h( 'div', { class: 'bxc-small bxc-muted' }, d.description ) ) ) ) ) );
		const custom = h( 'div' );
		const draw = () => {
			clear( custom );
			if ( ! m.custom.length ) { custom.appendChild( h( 'p', { class: 'bxc-muted' }, 'Aún no hay plantillas propias. Desde un informe use «Guardar como plantilla».' ) ); return; }
			custom.appendChild( h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' }, h( 'thead', null, h( 'tr', null, [ 'Plantilla', 'Tipo', 'Diseño', 'Secciones', 'Actualizada', '' ].map( ( t ) => h( 'th', null, t ) ) ) ),
				h( 'tbody', null, m.custom.map( ( t ) => h( 'tr', null,
					h( 'td', null, h( 'strong', null, t.name ), t.description ? h( 'div', { class: 'bxc-small bxc-muted' }, t.description ) : null ),
					h( 'td', null, ( m.types.find( ( x ) => x.key === t.report_type ) || {} ).label || t.report_type ),
					h( 'td', null, ( m.designs.find( ( x ) => x.key === t.design ) || {} ).label || t.design ),
					h( 'td', null, String( t.sections.length ) ),
					h( 'td', { class: 'bxc-small' }, fmt.datetime( t.updated_at ) ),
					h( 'td', null, h( 'div', { class: 'bxc-row', style: { gap: '4px', flexWrap: 'nowrap' } },
						canEdit() ? h( 'a', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', href: B.routeHref( 'reports/new?template=' + t.id ), 'data-route': 'reports/new?template=' + t.id }, icon( 'plus', 14 ), 'Usar' ) : null,
						canEdit() ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Eliminar plantilla ' + t.name, onclick: async () => {
							if ( ! await B.confirm( { title: 'Eliminar plantilla', message: '¿Eliminar la plantilla «' + t.name + '»? Los informes creados con ella no cambian.', confirmLabel: 'Eliminar', danger: true } ) ) return;
							try { await api( 'reports/templates/' + t.id, { method: 'DELETE' } ); m.custom = m.custom.filter( ( x ) => x.id !== t.id ); META = null; draw(); B.toast( 'Plantilla eliminada.', 'success' ); } catch ( e ) { B.errorToast( e ); }
						} }, icon( 'trash', 14 ) ) : null ) ) ) ) ) ) ) );
		};
		draw();
		ctx.el.appendChild( h( 'div', { style: { marginTop: '16px' } }, card( 'Plantillas de la agencia', custom ) ) );
		ctx.el.appendChild( h( 'div', { style: { marginTop: '16px' } }, card( 'Estructura por tipo de informe', h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' }, h( 'thead', null, h( 'tr', null, h( 'th', null, 'Tipo' ), h( 'th', null, 'Diseño sugerido' ), h( 'th', null, 'Secciones' ) ) ),
			h( 'tbody', null, m.types.map( ( t ) => h( 'tr', null, h( 'td', null, h( 'strong', null, t.label ) ), h( 'td', null, ( m.designs.find( ( x ) => x.key === t.design ) || {} ).label ), h( 'td', { class: 'bxc-small' }, t.sections.map( ( s ) => s.type === 'data' ? sourceLabel( m, s.source ) : ( s.title || m.section_types[ s.type ] ) ).join( ' · ' ) ) ) ) ) ) ) ) ) );
	} } );

	/* ================================================================ Integración: panel de campaña */
	B.registerRecordAction( ( module, record ) => {
		if ( module !== 'campaigns' || ! B.can( 'bxc_reports_edit' ) || ! record || ! record.id ) return null;
		return h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: async () => {
			try {
				const r = await api( 'reports/items', { method: 'POST', body: { title: 'Informe de campaña: ' + ( record.name || record.title ), report_type: 'campaign', template: 'marketing', campaign_id: record.id, client_id: record.client_id || 0, period: { preset: record.start_date ? 'campaign' : 'last_30', compare: true } } } );
				B.toast( 'Informe de campaña creado.', 'success' );
				B.navigate( r.route + '/edit' );
			} catch ( e ) { B.errorToast( e ); }
		} }, icon( 'report', 16 ), 'Crear informe' );
	} );
}( window.BXC ) );
