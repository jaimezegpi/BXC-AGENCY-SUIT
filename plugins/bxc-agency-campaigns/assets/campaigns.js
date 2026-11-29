/* BXC CAMPAIGNS — vistas */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const ST = { planned: 'Planificada', preparing: 'En preparación', active: 'Activa', paused: 'Pausada', finished: 'Finalizada', archived: 'Archivada' };
	const STMAP = { planned: [ 'info', 'Planificada' ], preparing: [ 'primary', 'En preparación' ], active: [ 'success', 'Activa' ], paused: [ 'warning', 'Pausada' ], finished: [ '', 'Finalizada' ], archived: [ '', 'Archivada' ] };
	const badge = ( s ) => B.statusBadge( s, STMAP );
	const opts = Object.entries( ST ).map( ( [ value, label ] ) => ( { value, label } ) );
	const UTM = [ 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ];

	// Acción para otros módulos: asociar el registro a una campaña.
	B.registerRecordAction( ( module, record ) => {
		if ( module === 'campaigns' || ! B.can( 'bxc_campaigns_edit' ) ) return null;
		return h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => attachDialog( module, record.id ) }, icon( 'megaphone', 16 ), 'Asociar a campaña' );
	} );
	function attachDialog( module, recordId ) {
		const picker = B.recordPicker( { module: 'campaigns', name: 'campaign', label: 'Campaña', emptyLabel: '— Seleccione —' } );
		const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Asociar' );
		const m = B.modal( { title: 'Asociar a campaña', body: picker, actions: [ ok ] } );
		ok.onclick = () => B.withLoading( ok, async () => {
			const cid = picker.querySelector( 'select' ).value;
			if ( ! cid ) return;
			try {
				await api( 'campaigns/items/' + cid + '/links', { method: 'POST', body: { module, record_id: recordId } } );
				B.toast( 'Asociado a la campaña.', 'success' );
				m.close();
			} catch ( e ) { B.errorToast( e ); }
		} );
	}

	B.registerView( 'campaigns', {
		title: 'Campañas',
		render( ctx ) {
			ctx.el.appendChild( B.pageHead( { title: 'Campañas', subtitle: 'Organice recursos, tareas y resultados por campaña.', actions: B.can( 'bxc_campaigns_edit' ) ? [ h( 'a', { class: 'bxc-btn', href: B.routeHref( 'campaigns/new' ), 'data-route': 'campaigns/new' }, icon( 'plus', 16 ), 'Nueva campaña' ) ] : null } ) );
			ctx.el.appendChild( B.dataList( {
				endpoint: 'campaigns/items', searchPlaceholder: 'Buscar por nombre, identificador o etiqueta…',
				filters: [ { name: 'status', label: 'Todos los estados', options: opts } ],
				columns: [
					{ key: 'title', label: 'Campaña', sortable: true, render: ( c ) => h( 'div', null, h( 'a', { href: B.routeHref( c.route ), 'data-route': c.route, style: { fontWeight: 600 } }, c.name ), h( 'div', { class: 'bxc-small bxc-muted bxc-mono' }, c.code ) ) },
					{ key: 'client_name', label: 'Cliente', render: ( c ) => c.client_name || '—' },
					{ key: 'status', label: 'Estado', render: ( c ) => badge( c.status ) },
					{ key: 'dates', label: 'Período', render: ( c ) => ( c.start_date ? fmt.date( c.start_date + 'T12:00:00Z' ) : '—' ) + ' → ' + ( c.end_date ? fmt.date( c.end_date + 'T12:00:00Z' ) : '—' ) },
					{ key: 'date', label: 'Creada', sortable: true, render: ( c ) => fmt.date( c.created_at ) },
				],
				onRow: ( c ) => B.navigate( c.route ),
				empty: { icon: 'megaphone', title: 'Sin campañas', text: 'Cree una campaña para agrupar emailings, QR, URLs, recursos y tareas.' },
			} ) );
		},
	} );

	async function form( ctx, c ) {
		c = c || { name: '', code: '', description: '', objectives: '', start_date: '', end_date: '', budget: '', currency: 'CLP', owner_id: 0, tags: [], notes: '', status: 'planned', client_id: 0, utm_defaults: {} };
		const err = h( 'div' );
		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, c.id ? 'Guardar cambios' : 'Crear campaña' );
		const f = h( 'form', { class: 'bxc-card bxc-stack', novalidate: true }, err,
			h( 'div', { class: 'bxc-form-grid' },
				B.field( { label: 'Nombre', name: 'name', value: c.name, required: true } ),
				B.field( { label: 'Identificador', name: 'code', value: c.code, placeholder: 'Automático (CMP-AAAA-NNNN)', help: 'Único. Se usa como referencia en todos los módulos.' } ),
				B.clientPicker( { value: c.client_id } ),
				B.field( { label: 'Estado', name: 'status', type: 'select', value: c.status, options: opts } ),
				B.field( { label: 'Fecha de inicio', name: 'start_date', type: 'date', value: c.start_date } ),
				B.field( { label: 'Fecha de finalización', name: 'end_date', type: 'date', value: c.end_date } ),
				B.userPicker( { name: 'owner_id', value: c.owner_id } ),
				h( 'div', { class: 'bxc-row', style: { alignItems: 'flex-end', flexWrap: 'nowrap' } }, B.field( { label: 'Presupuesto (opcional)', name: 'budget', type: 'number', value: c.budget ?? '', attrs: { min: 0, step: 'any' } } ), B.field( { label: 'Moneda', name: 'currency', value: c.currency, attrs: { maxlength: 3, style: 'width:90px' } } ) ),
				B.field( { label: 'Descripción', name: 'description', type: 'textarea', value: c.description, span: true } ),
				B.field( { label: 'Objetivos', name: 'objectives', type: 'textarea', value: c.objectives, span: true, help: 'Uno por línea.' } ),
				B.field( { label: 'Etiquetas', name: 'tags', value: ( c.tags || [] ).join( ', ' ), help: 'Separadas por coma.', span: true } ),
				B.field( { label: 'Observaciones', name: 'notes', type: 'textarea', value: c.notes, span: true } )
			),
			h( 'hr', { class: 'bxc-divider' } ),
			h( 'h2', { class: 'bxc-h3' }, 'Configuración UTM predeterminada (opcional)' ),
			h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Los módulos que generen URLs podrán heredar estos parámetros y sobrescribirlos individualmente. Los enlaces existentes no se modifican automáticamente.' ),
			h( 'div', { class: 'bxc-form-grid' }, UTM.map( ( k ) => B.field( { label: k, name: 'utm.' + k, value: ( c.utm_defaults || {} )[ k ] || '' } ) ) ),
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( c.id ? 'campaigns/' + c.id : 'campaigns' ), 'data-route': c.id ? 'campaigns/' + c.id : 'campaigns' }, 'Cancelar' ), save )
		);
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const d = B.formData( f );
			const body = { name: d.name, code: d.code, client_id: d.client_id, status: d.status, start_date: d.start_date, end_date: d.end_date, owner_id: d.owner_id, budget: d.budget === '' ? null : d.budget, currency: d.currency, description: d.description, objectives: d.objectives, tags: d.tags, notes: d.notes, utm_defaults: {} };
			UTM.forEach( ( k ) => { if ( d[ 'utm.' + k ] ) body.utm_defaults[ k ] = d[ 'utm.' + k ]; } );
			B.withLoading( save, async () => {
				try {
					const r = await api( c.id ? 'campaigns/items/' + c.id : 'campaigns/items', { method: c.id ? 'PUT' : 'POST', body } );
					B.toast( 'Campaña guardada.', 'success' );
					B.navigate( r.route );
				} catch ( x ) {
					B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) );
				}
			} );
		} );
		return f;
	}

	B.registerView( 'campaigns/new', { title: 'Nueva campaña', async render( ctx ) {
		ctx.el.append( B.pageHead( { title: 'Nueva campaña', breadcrumb: [ { label: 'Campañas', route: 'campaigns' }, { label: 'Nueva' } ] } ), await form( ctx, null ) );
	} } );
	B.registerView( 'campaigns/:id/edit', { title: 'Editar campaña', async render( ctx ) {
		const c = await api( 'campaigns/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + c.name, breadcrumb: [ { label: 'Campañas', route: 'campaigns' }, { label: c.name, route: c.route }, { label: 'Editar' } ] } ), await form( ctx, c ) );
	} } );

	B.registerView( 'campaigns/:id', { title: 'Campaña', async render( ctx ) {
		const el = ctx.el;
		el.appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
		const d = await api( 'campaigns/items/' + ctx.params.id + '/dashboard' );
		const c = d.campaign;
		B.clear( el );
		ctx.setTitle( c.name );
		const actions = [];
		if ( B.can( 'bxc_campaigns_edit' ) ) {
			actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'campaigns/' + c.id + '/edit' ), 'data-route': 'campaigns/' + c.id + '/edit' }, icon( 'edit', 16 ), 'Editar' ) );
			actions.push( h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: async () => { try { const r = await api( 'campaigns/items/' + c.id + '/duplicate', { method: 'POST' } ); B.toast( 'Campaña duplicada.', 'success' ); B.navigate( r.route ); } catch ( e ) { B.errorToast( e ); } } }, icon( 'copy', 16 ), 'Duplicar' ) );
		}
		actions.push( ...B.renderRecordActions( 'campaigns', c ) );
		if ( B.can( 'bxc_campaigns_delete' ) ) actions.push( B.deleteButton( { base: 'campaigns', id: c.id, title: c.name, after: () => B.navigate( 'campaigns' ) } ) );
		el.appendChild( B.pageHead( { title: c.name, subtitle: c.code + ( c.client_name ? ' · ' + c.client_name : '' ), breadcrumb: [ { label: 'Campañas', route: 'campaigns' }, { label: c.name } ], actions } ) );

		// Indicadores rápidos
		const t = d.tasks;
		const stat = ( label, value, color ) => h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, label ), h( 'span', { class: 'bxc-stat__value', style: color ? { color } : null }, value ) ) );
		const totalRes = d.groups.reduce( ( a, g ) => a + ( g.module === 'tasks' ? 0 : g.total ), 0 );
		el.appendChild( h( 'div', { class: 'bxc-grid-stats', style: { marginBottom: '16px' } },
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, 'Estado' ), badge( c.status ) ) ),
			stat( 'Recursos asociados', fmt.number( totalRes ) ),
			t ? stat( 'Tareas pendientes', fmt.number( t.pending ) ) : h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, 'Tareas' ), h( 'span', { class: 'bxc-muted bxc-small' }, B.moduleActive( 'tasks' ) ? 'Sin acceso' : 'TASKS no instalado' ) ) ),
			t ? stat( 'Tareas atrasadas', fmt.number( t.overdue ), t.overdue ? 'var(--bxc-critical)' : null ) : null,
			c.budget !== null && c.budget !== '' ? stat( 'Presupuesto', Number( c.budget ).toLocaleString() + ' ' + c.currency ) : null
		) );

		const info = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Datos generales' ) ),
			h( 'dl', { class: 'bxc-dl' },
				h( 'dt', null, 'Cliente' ), h( 'dd', null, c.client_id ? h( 'a', { href: B.routeHref( 'clients/' + c.client_id ), 'data-route': 'clients/' + c.client_id }, c.client_name ) : '—' ),
				h( 'dt', null, 'Período' ), h( 'dd', null, ( c.start_date ? fmt.date( c.start_date + 'T12:00:00Z' ) : '—' ) + ' → ' + ( c.end_date ? fmt.date( c.end_date + 'T12:00:00Z' ) : '—' ) ),
				h( 'dt', null, 'Responsable' ), h( 'dd', null, c.owner_name || '—' ),
				h( 'dt', null, 'Etiquetas' ), h( 'dd', null, c.tags.length ? h( 'div', { class: 'bxc-row', style: { gap: '4px' } }, c.tags.map( ( x ) => h( 'span', { class: 'bxc-badge' }, x ) ) ) : '—' ),
				h( 'dt', null, 'UTM por defecto' ), h( 'dd', null, Object.keys( d.utm ).length ? h( 'div', { class: 'bxc-mono' }, Object.entries( d.utm ).map( ( [ k, v ] ) => h( 'div', null, k + '=' + v ) ) ) : '—' )
			),
			c.description ? [ h( 'hr', { class: 'bxc-divider' } ), h( 'p', { style: { whiteSpace: 'pre-wrap', margin: 0 } }, c.description ) ] : null
		);
		const objectives = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Objetivos' ) ),
			c.objectives ? h( 'ul', { style: { margin: 0, paddingLeft: '18px' } }, c.objectives.split( /\n+/ ).filter( Boolean ).map( ( o ) => h( 'li', null, o ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin objetivos definidos.' ),
			c.notes ? [ h( 'hr', { class: 'bxc-divider' } ), h( 'div', { class: 'bxc-label' }, 'Observaciones' ), h( 'p', { style: { whiteSpace: 'pre-wrap', margin: '4px 0 0' } }, c.notes ) ] : null
		);
		el.appendChild( h( 'div', { class: 'bxc-grid-2' }, info, objectives ) );

		// Recursos por módulo
		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Recursos de la campaña' ), B.can( 'bxc_campaigns_edit' ) ? h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => linkDialog( c, d.groups ) }, icon( 'plus', 14 ), 'Asociar existente' ) : null ) );
		if ( ! d.groups.length ) {
			el.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-empty' }, icon( 'grid', 36 ), h( 'h3', null, 'No hay aplicaciones activas para asociar' ), h( 'p', null, 'Active EMMS, QR, URL, ASSETS o TASKS para gestionar sus registros desde la campaña.' ) ) ) );
		}
		el.appendChild( h( 'div', { class: 'bxc-grid-2' }, d.groups.map( ( g ) => h( 'div', { class: 'bxc-card' },
			h( 'div', { class: 'bxc-card__head' }, h( 'div', { class: 'bxc-row' }, icon( g.icon ), h( 'h3', { class: 'bxc-h3' }, g.name ) ), h( 'span', { class: 'bxc-badge bxc-badge--primary' }, String( g.total ) ) ),
			g.items.length ? h( 'div', { class: 'bxc-stack', style: { gap: '6px' } }, g.items.map( ( it ) => h( 'div', { class: 'bxc-row bxc-between', style: { flexWrap: 'nowrap' } },
				it.record.route && g.can_view ? h( 'a', { href: B.routeHref( it.record.route ), 'data-route': it.record.route }, it.record.title ) : h( 'span', null, it.record.title ),
				B.can( 'bxc_campaigns_edit' ) ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', type: 'button', 'aria-label': 'Quitar de la campaña', 'data-bxc-tooltip': 'Quitar', onclick: async () => { if ( ! await B.confirm( { title: 'Quitar de la campaña', message: 'Se elimina la asociación; el registro no se borra.', confirmLabel: 'Quitar' } ) ) return; try { await api( 'campaigns/items/' + c.id + '/links/' + it.id, { method: 'DELETE' } ); B.navigate( 'campaigns/' + c.id, { replace: true } ); } catch ( e ) { B.errorToast( e ); } } }, icon( 'x', 14 ) ) : null
			) ), g.total > g.items.length ? h( 'span', { class: 'bxc-small bxc-muted' }, '+' + ( g.total - g.items.length ) + ' más' ) : null ) : h( 'p', { class: 'bxc-muted bxc-small', style: { margin: 0 } }, 'Sin registros asociados.' )
		) ) ) );

		// Calendario + seguimiento
		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Calendario y seguimiento' ) ) );
		const startDate = c.start_date ? new Date( c.start_date + 'T12:00:00' ) : new Date();
		const cal = B.calendar( { start: startDate, load: async () => {
			const ev = [];
			if ( c.start_date ) ev.push( { date: c.start_date, end: c.end_date || c.start_date, title: c.name, color: 'var(--bxc-chart-4)' } );
			d.timeline.filter( ( x ) => x.type === 'task' ).forEach( ( x ) => ev.push( { date: x.date, title: x.title.replace( 'Vence tarea: ', '' ), route: x.route, color: 'var(--bxc-chart-3)' } ) );
			return ev;
		} } );
		el.appendChild( h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } }, cal, h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h3', { class: 'bxc-h3' }, 'Actividad' ) ), B.timeline( d.timeline ) ) ) );

		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Historial de cambios' ) ) );
		el.appendChild( B.historyList( 'campaigns', c.id ) );
	} } );

	function linkDialog( c, groups ) {
		const mods = groups.filter( ( g ) => g.can_view && g.module !== 'tasks' );
		if ( ! mods.length ) { B.toast( 'No hay módulos disponibles para asociar.', 'warning' ); return; }
		const holder = h( 'div' );
		const sel = h( 'select', { class: 'bxc-select', 'aria-label': 'Aplicación' }, mods.map( ( g ) => h( 'option', { value: g.module }, g.name ) ) );
		const renderPicker = () => B.clear( holder ).appendChild( B.recordPicker( { module: sel.value, name: 'record', label: 'Registro', emptyLabel: '— Seleccione —' } ) );
		sel.onchange = renderPicker;
		renderPicker();
		const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Asociar' );
		const m = B.modal( { title: 'Asociar registro existente', body: h( 'div', { class: 'bxc-stack' }, h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Aplicación' ), sel ), holder ), actions: [ ok ] } );
		ok.onclick = () => B.withLoading( ok, async () => {
			const rid = holder.querySelector( 'select' ) ? holder.querySelector( 'select' ).value : '';
			if ( ! rid ) return;
			try { await api( 'campaigns/items/' + c.id + '/links', { method: 'POST', body: { module: sel.value, record_id: rid } } ); m.close(); B.toast( 'Registro asociado.', 'success' ); B.navigate( 'campaigns/' + c.id, { replace: true } ); } catch ( e ) { B.errorToast( e ); }
		} );
	}
}( window.BXC ) );
