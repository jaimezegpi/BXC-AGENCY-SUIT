/* BXC URL — URLs marcadas */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const STATES = { unchecked: [ '', 'Sin verificar' ], reachable: [ 'success', 'Destino accesible' ], error: [ 'critical', 'Destino con error' ], unverifiable: [ 'warning', 'No verificable' ], invalid: [ 'critical', 'URL no válida' ] };
	const stateBadge = ( s ) => B.statusBadge( s, STATES );
	const canEdit = () => B.can( 'bxc_url_edit' );

	B.registerView( 'url', {
		title: 'URLs marcadas',
		render( ctx ) {
			ctx.el.appendChild( B.pageHead( { title: 'URLs marcadas', subtitle: 'URLs con parámetros UTM y personalizados, verificadas y trazables.', actions: canEdit() ? [ h( 'a', { class: 'bxc-btn', href: B.routeHref( 'url/new' ), 'data-route': 'url/new' }, icon( 'plus', 16 ), 'Nueva URL' ) ] : null } ) );
			ctx.el.appendChild( B.dataList( {
				endpoint: 'url/items', searchPlaceholder: 'Buscar por nombre, URL o etiqueta…',
				filters: [ { name: 'check_state', label: 'Toda verificación', options: Object.entries( STATES ).map( ( [ value, [ , label ] ] ) => ( { value, label } ) ) }, { name: 'status', label: 'Activas', options: [ { value: 'archived', label: 'Archivadas' } ] } ],
				columns: [
					{ key: 'title', label: 'Nombre', sortable: true, render: ( u ) => h( 'div', { style: { minWidth: 0 } }, h( 'a', { href: B.routeHref( u.route ), 'data-route': u.route, style: { fontWeight: 600 } }, u.name ), h( 'div', { class: 'bxc-small bxc-muted bxc-mono bxc-truncate', style: { maxWidth: '460px' }, title: u.final_url }, u.final_url ) ) },
					{ key: 'client_name', label: 'Cliente', render: ( u ) => u.client_name || '—' },
					{ key: 'check_state', label: 'Verificación', render: ( u ) => stateBadge( u.check_state ) },
					{ key: 'date', label: 'Creada', sortable: true, render: ( u ) => fmt.date( u.created_at ) },
					{ key: 'actions', label: '', render: ( u ) => h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Copiar URL de ' + u.name, 'data-bxc-tooltip': 'Copiar', onclick: ( e ) => { e.stopPropagation(); B.copy( u.final_url ); } }, icon( 'copy', 14 ) ) },
				],
				onRow: ( u ) => B.navigate( u.route ),
				empty: { icon: 'link', title: 'Sin URLs marcadas', text: 'Cree una URL con parámetros UTM para medir el origen del tráfico.' },
			} ) );
		},
	} );

	async function form( ctx, u ) {
		u = u || { name: '', original_url: '', utm: {}, custom_params: [], inherit_campaign: true, client_id: 0, campaign_id: 0, tags: [], notes: '' };
		const err = h( 'div' );
		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, u.id ? 'Guardar cambios' : 'Crear URL' );
		const editor = B.utmEditor( { url: u.original_url, utm: u.utm, custom: u.custom_params, inherit: u.inherit_campaign, campaignId: u.campaign_id, urlLabel: 'URL original' } );
		const campPicker = B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: u.campaign_id, label: 'Campaña (opcional)', emptyLabel: '— Sin campaña —' } );
		campPicker.addEventListener( 'change', ( e ) => { if ( e.target.name === 'campaign_id' ) editor.setCampaign( e.target.value ); } );
		const meta = h( 'div', { class: 'bxc-form-grid' },
			B.field( { label: 'Nombre', name: 'name', value: u.name, required: true, span: true } ),
			B.clientPicker( { value: u.client_id } ),
			campPicker,
			B.field( { label: 'Etiquetas', name: 'tags', value: ( u.tags || [] ).join( ', ' ), help: 'Separadas por coma.' } ),
			B.field( { label: 'Notas', name: 'notes', type: 'textarea', value: u.notes, span: true } ) );
		const f = h( 'form', { class: 'bxc-stack', novalidate: true }, err,
			h( 'div', { class: 'bxc-card' }, meta ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Constructor de parámetros' ) ), editor ),
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( u.id ? 'url/' + u.id : 'url' ), 'data-route': u.id ? 'url/' + u.id : 'url' }, 'Cancelar' ), save ) );
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const d = B.formData( meta );
			const v = editor.getValue();
			const body = { name: d.name, client_id: Number( d.client_id ) || 0, tags: d.tags, notes: d.notes, original_url: v.url, utm: v.utm, custom_params: v.custom, inherit_campaign: v.inherit };
			if ( d.campaign_id !== undefined ) body.campaign_id = Number( d.campaign_id ) || 0;
			B.withLoading( save, async () => {
				try {
					const r = await api( u.id ? 'url/items/' + u.id : 'url/items', { method: u.id ? 'PUT' : 'POST', body } );
					B.toast( 'URL guardada.', 'success' );
					B.navigate( r.route );
				} catch ( x ) { B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) ); err.scrollIntoView( { block: 'center' } ); }
			} );
		} );
		return f;
	}
	B.registerView( 'url/new', { title: 'Nueva URL', async render( ctx ) {
		ctx.el.append( B.pageHead( { title: 'Nueva URL marcada', breadcrumb: [ { label: 'URLs marcadas', route: 'url' }, { label: 'Nueva' } ] } ), await form( ctx, null ) );
	} } );
	B.registerView( 'url/:id/edit', { title: 'Editar URL', async render( ctx ) {
		const u = await api( 'url/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + u.name, breadcrumb: [ { label: 'URLs marcadas', route: 'url' }, { label: u.name, route: u.route }, { label: 'Editar' } ] } ), await form( ctx, u ) );
	} } );

	B.registerView( 'url/:id', { title: 'URL', async render( ctx ) {
		const el = ctx.el;
		let u = await api( 'url/items/' + ctx.params.id );
		ctx.setTitle( u.name );
		const actions = [ h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: u.final_url, target: '_blank', rel: 'noopener noreferrer' }, icon( 'external', 16 ), 'Abrir destino' ) ];
		if ( canEdit() ) {
			actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'url/' + u.id + '/edit' ), 'data-route': 'url/' + u.id + '/edit' }, icon( 'edit', 16 ), 'Editar' ) );
		}
		actions.push( ...B.renderRecordActions( 'url', u ) );
		const more = [];
		if ( canEdit() ) {
			more.push( { label: 'Duplicar', icon: 'copy', onClick: async () => { try { const r = await api( 'url/items/' + u.id + '/duplicate', { method: 'POST' } ); B.toast( 'URL duplicada.', 'success' ); B.navigate( r.route ); } catch ( e ) { B.errorToast( e ); } } } );
			more.push( u.status === 'archived' ? { label: 'Restaurar', icon: 'refresh', onClick: async () => { await api( 'url/items/' + u.id, { method: 'PUT', body: { status: 'active' } } ); B.navigate( u.route, { replace: true } ); } } : { label: 'Archivar', icon: 'archive', onClick: async () => { await api( 'url/items/' + u.id, { method: 'PUT', body: { status: 'archived' } } ); B.navigate( u.route, { replace: true } ); } } );
		}
		if ( B.can( 'bxc_url_delete' ) ) more.push( 'sep', { label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( ! await B.confirm( { title: 'Eliminar URL', message: '"' + u.name + '" se eliminará definitivamente.', confirmLabel: 'Eliminar', danger: true } ) ) return; try { await api( 'url/items/' + u.id, { method: 'DELETE' } ); B.navigate( 'url' ); } catch ( e ) { B.errorToast( e ); } } } );
		if ( more.length ) actions.push( B.dropdown( { iconName: 'menu', ariaLabel: 'Más acciones', items: more, btnClass: 'bxc-btn bxc-btn--secondary bxc-btn--icon' } ) );
		el.appendChild( B.pageHead( { title: u.name, subtitle: ( u.client_name || 'Sin cliente' ) + ( u.campaign_name ? ' · ' + u.campaign_name : '' ) + ( u.status === 'archived' ? ' · Archivada' : '' ), breadcrumb: [ { label: 'URLs marcadas', route: 'url' }, { label: u.name } ], actions } ) );

		const out = h( 'input', { class: 'bxc-input bxc-mono', readonly: true, value: u.final_url, 'aria-label': 'URL resultante' } );
		const checkBox = h( 'div' );
		const renderCheck = () => {
			B.clear( checkBox ).append(
				h( 'div', { class: 'bxc-row' }, stateBadge( u.check_state ), u.check_message ? h( 'span', { class: 'bxc-small' }, u.check_message ) : h( 'span', { class: 'bxc-small bxc-muted' }, 'Aún no se ha verificado el destino.' ), u.checked_at ? h( 'span', { class: 'bxc-small bxc-muted' }, '· ' + fmt.datetime( u.checked_at ) ) : '' ),
				( u.check_hops || [] ).length ? h( 'div', { class: 'bxc-small bxc-muted', style: { marginTop: '6px' } }, u.check_hops.map( ( hp ) => h( 'div', { class: 'bxc-mono bxc-truncate' }, hp.status + ' → ' + hp.url ) ) ) : ''
			);
		};
		renderCheck();
		const checkBtn = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', disabled: ! canEdit() || null }, icon( 'activity', 16 ), 'Verificar conectividad' );
		checkBtn.onclick = () => B.withLoading( checkBtn, async () => { try { const r = await api( 'url/items/' + u.id + '/check', { method: 'POST' } ); u = r.record; renderCheck(); } catch ( e ) { B.errorToast( e ); } } );
		const main = h( 'div', { class: 'bxc-card bxc-stack' },
			h( 'h2', { class: 'bxc-h3' }, 'URL resultante' ),
			h( 'div', { class: 'bxc-copy-field' }, out, h( 'button', { class: 'bxc-btn', type: 'button', onclick: () => B.copy( u.final_url ) }, icon( 'copy', 16 ), 'Copiar' ) ),
			( u.warnings || [] ).length ? h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), h( 'ul', { style: { margin: 0, paddingLeft: '18px' } }, u.warnings.map( ( w ) => h( 'li', null, w ) ) ) ) : h( 'div', { class: 'bxc-alert bxc-alert--success' }, icon( 'check' ), 'URL válida.' ),
			h( 'hr', { class: 'bxc-divider' } ),
			h( 'div', { class: 'bxc-row bxc-between' }, h( 'h3', { class: 'bxc-h3' }, 'Verificación del destino' ), checkBtn ),
			checkBox,
			h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Comprueba que el servidor responde (sin descargar el contenido). Direcciones internas o privadas se bloquean por seguridad.' ) );
		// Parámetros efectivos (incluye los heredados de la campaña), tomados de la URL resultante.
		let params = [];
		try {
			const orig = new URL( u.original_url ).searchParams;
			params = [ ...new URL( u.final_url ).searchParams.entries() ].filter( ( [ k ] ) => ! orig.has( k ) );
		} catch ( e ) { params = Object.entries( u.utm || {} ); }
		const own = u.utm || {};
		const info = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Parámetros' ) ),
			h( 'dl', { class: 'bxc-dl' },
				h( 'dt', null, 'URL original' ), h( 'dd', { class: 'bxc-mono' }, u.original_url ),
				params.map( ( [ k, v ] ) => [ h( 'dt', { class: 'bxc-mono' }, k ), h( 'dd', { class: 'bxc-mono' }, v, k.startsWith( 'utm_' ) && ! own[ k ] ? h( 'span', { class: 'bxc-badge', style: { marginLeft: '8px' } }, 'de campaña' ) : null ) ] ),
				h( 'dt', null, 'Herencia de campaña' ), h( 'dd', null, u.campaign_id ? ( u.inherit_campaign ? 'Sí' : 'No' ) : '—' ),
				h( 'dt', null, 'Etiquetas' ), h( 'dd', null, u.tags.length ? u.tags.join( ', ' ) : '—' ),
				h( 'dt', null, 'Creada' ), h( 'dd', null, fmt.datetime( u.created_at ) )
			),
			u.notes ? [ h( 'hr', { class: 'bxc-divider' } ), h( 'p', { style: { whiteSpace: 'pre-wrap', margin: 0 } }, u.notes ) ] : null );
		el.appendChild( h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } }, main, info ) );
		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Historial' ) ) );
		el.appendChild( B.historyList( 'url', u.id ) );
	} } );
}( window.BXC ) );
