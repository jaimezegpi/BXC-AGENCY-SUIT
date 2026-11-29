/* BXC Core — Vistas: Client Manager */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const STATUS = [ { value: 'active', label: 'Activo' }, { value: 'prospect', label: 'Prospecto' }, { value: 'paused', label: 'En pausa' }, { value: 'archived', label: 'Archivado' } ];
	const moduleName = ( id ) => ( { clients: 'Clientes', media: 'Archivos' }[ id ] || ( B.modules.find( ( m ) => m.id === id ) || {} ).name || id );

	B.registerView( 'clients', {
		title: 'Clientes',
		render( ctx ) {
			const canEdit = B.can( 'bxc_manage_clients' );
			ctx.el.appendChild( B.pageHead( { title: 'Clientes', subtitle: 'Directorio central compartido por todas las aplicaciones.', actions: canEdit ? [ h( 'a', { class: 'bxc-btn', href: B.routeHref( 'clients/new' ), 'data-route': 'clients/new' }, icon( 'plus', 16 ), 'Nuevo cliente' ) ] : null } ) );
			ctx.el.appendChild( B.dataList( {
				endpoint: 'clients',
				searchPlaceholder: 'Buscar por nombre, razón social, RUT, correo o web…',
				filters: [ { name: 'status', label: 'Todos los estados', options: STATUS } ],
				orderby: 'title', order: 'asc',
				columns: [
					{ key: 'title', label: 'Cliente', sortable: true, render: ( c ) => h( 'div', null, h( 'a', { href: B.routeHref( 'clients/' + c.id ), 'data-route': 'clients/' + c.id, style: { fontWeight: 600 } }, c.trade_name ), c.legal_name ? h( 'div', { class: 'bxc-small bxc-muted' }, c.legal_name ) : null ) },
					{ key: 'status', label: 'Estado', render: ( c ) => B.statusBadge( c.status ) },
					{ key: 'emails', label: 'Correo', render: ( c ) => c.emails[ 0 ] || ( c.contacts[ 0 ] && c.contacts[ 0 ].email ) || '—' },
					{ key: 'websites', label: 'Sitios', render: ( c ) => c.websites.length ? c.websites[ 0 ].replace( /^https?:\/\//, '' ) + ( c.websites.length > 1 ? ' +' + ( c.websites.length - 1 ) : '' ) : '—' },
					{ key: 'date', label: 'Creado', sortable: true, render: ( c ) => fmt.date( c.created_at ) },
				],
				onRow: ( c ) => B.navigate( 'clients/' + c.id ),
				empty: { icon: 'users', title: 'Sin clientes', text: 'Cree el primer cliente para asociarle campañas, recursos y trabajos.' },
			} ) );
		},
	} );

	function listEditor( label, values, placeholder, type = 'text' ) {
		const wrap = h( 'div', { class: 'bxc-stack', style: { gap: '6px' } } );
		const add = ( v = '' ) => {
			const input = h( 'input', { class: 'bxc-input', type, value: v, placeholder, 'data-list': '1' } );
			const row = h( 'div', { class: 'bxc-row', style: { flexWrap: 'nowrap' } }, input, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Quitar', onclick: () => row.remove() }, icon( 'x', 16 ) ) );
			wrap.appendChild( row );
		};
		( values.length ? values : [ '' ] ).forEach( add );
		const field = h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), wrap, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', style: { alignSelf: 'flex-start' }, onclick: () => add() }, icon( 'plus', 14 ), 'Agregar' ) );
		field.values = () => [ ...wrap.querySelectorAll( 'input' ) ].map( ( i ) => i.value.trim() ).filter( Boolean );
		return field;
	}
	function contactsEditor( contacts ) {
		const wrap = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		const add = ( c = {} ) => {
			const row = h( 'div', { class: 'bxc-form-grid', style: { gridTemplateColumns: 'repeat(auto-fit,minmax(140px,1fr)) auto', alignItems: 'end' } },
				h( 'input', { class: 'bxc-input', placeholder: 'Nombre', value: c.name || '', 'data-k': 'name', 'aria-label': 'Nombre contacto' } ),
				h( 'input', { class: 'bxc-input', placeholder: 'Cargo', value: c.role || '', 'data-k': 'role', 'aria-label': 'Cargo' } ),
				h( 'input', { class: 'bxc-input', type: 'email', placeholder: 'Correo', value: c.email || '', 'data-k': 'email', 'aria-label': 'Correo contacto' } ),
				h( 'input', { class: 'bxc-input', placeholder: 'Teléfono', value: c.phone || '', 'data-k': 'phone', 'aria-label': 'Teléfono contacto' } ),
				h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Quitar contacto', onclick: () => row.remove() }, icon( 'x', 16 ) )
			);
			wrap.appendChild( row );
		};
		( contacts.length ? contacts : [ {} ] ).forEach( add );
		const field = h( 'div', { class: 'bxc-field bxc-span-2' }, h( 'span', { class: 'bxc-label' }, 'Contactos' ), wrap, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', style: { alignSelf: 'flex-start' }, onclick: () => add() }, icon( 'plus', 14 ), 'Agregar contacto' ) );
		field.values = () => [ ...wrap.children ].map( ( r ) => Object.fromEntries( [ ...r.querySelectorAll( 'input' ) ].map( ( i ) => [ i.dataset.k, i.value.trim() ] ) ) ).filter( ( c ) => c.name || c.email );
		return field;
	}

	function clientForm( ctx, client ) {
		const c = client || { trade_name: '', legal_name: '', tax_id: '', status: 'active', notes: '', emails: [], phones: [], websites: [], contacts: [] };
		const emails = listEditor( 'Correos electrónicos', c.emails, 'correo@empresa.com', 'email' );
		const phones = listEditor( 'Teléfonos', c.phones, '+56 9 1234 5678', 'tel' );
		const webs = listEditor( 'Sitios web', c.websites, 'https://empresa.com', 'url' );
		const contacts = contactsEditor( c.contacts );
		const errorBox = h( 'div', { hidden: true } );
		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, client ? 'Guardar cambios' : 'Crear cliente' );
		const form = h( 'form', { class: 'bxc-card bxc-stack', novalidate: true },
			errorBox,
			h( 'div', { class: 'bxc-form-grid' },
				B.field( { label: 'Nombre comercial', name: 'trade_name', value: c.trade_name, required: true } ),
				B.field( { label: 'Razón social', name: 'legal_name', value: c.legal_name } ),
				B.field( { label: 'RUT / ID fiscal', name: 'tax_id', value: c.tax_id } ),
				B.field( { label: 'Estado', name: 'status', type: 'select', value: c.status, options: STATUS } ),
				emails, phones, webs, contacts,
				B.field( { label: 'Observaciones', name: 'notes', type: 'textarea', value: c.notes, span: true } )
			),
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( client ? 'clients/' + client.id : 'clients' ), 'data-route': client ? 'clients/' + client.id : 'clients' }, 'Cancelar' ), save )
		);
		form.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const d = B.formData( form );
			const body = { trade_name: d.trade_name, legal_name: d.legal_name, tax_id: d.tax_id, status: d.status, notes: d.notes, emails: emails.values(), phones: phones.values(), websites: webs.values(), contacts: contacts.values() };
			if ( ! body.trade_name.trim() ) {
				errorBox.hidden = false;
				B.clear( errorBox ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), 'El nombre comercial es obligatorio.' ) );
				form.querySelector( '[name=trade_name]' ).setAttribute( 'aria-invalid', 'true' );
				return;
			}
			B.withLoading( save, async () => {
				try {
					const r = await api( client ? 'clients/' + client.id : 'clients', { method: client ? 'PUT' : 'POST', body } );
					B.toast( client ? 'Cliente actualizado.' : 'Cliente creado.', 'success' );
					B.navigate( 'clients/' + r.id );
				} catch ( err ) {
					errorBox.hidden = false;
					B.clear( errorBox ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), err.message ) );
				}
			} );
		} );
		return form;
	}

	B.registerView( 'clients/new', {
		title: 'Nuevo cliente',
		render( ctx ) {
			ctx.el.append( B.pageHead( { title: 'Nuevo cliente', breadcrumb: [ { label: 'Clientes', route: 'clients' }, { label: 'Nuevo' } ] } ), clientForm( ctx, null ) );
		},
	} );

	B.registerView( 'clients/:id/edit', {
		title: 'Editar cliente',
		async render( ctx ) {
			const c = await api( 'clients/' + ctx.params.id );
			ctx.el.append( B.pageHead( { title: 'Editar: ' + c.trade_name, breadcrumb: [ { label: 'Clientes', route: 'clients' }, { label: c.trade_name, route: 'clients/' + c.id }, { label: 'Editar' } ] } ), clientForm( ctx, c ) );
		},
	} );

	B.registerView( 'clients/:id', {
		title: 'Cliente',
		async render( ctx ) {
			const el = ctx.el;
			el.appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
			let c;
			try {
				c = await api( 'clients/' + ctx.params.id );
			} catch ( e ) {
				B.clear( el ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
				return;
			}
			B.clear( el );
			ctx.setTitle( c.trade_name );
			const actions = [];
			if ( B.can( 'bxc_manage_clients' ) ) {
				actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'clients/' + c.id + '/edit' ), 'data-route': 'clients/' + c.id + '/edit' }, icon( 'edit', 16 ), 'Editar' ) );
				if ( c.status !== 'archived' ) {
					actions.push( h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: async () => {
						if ( ! await B.confirm( { title: 'Archivar cliente', message: 'El cliente dejará de aparecer en los listados activos. Sus recursos se conservan.', confirmLabel: 'Archivar' } ) ) return;
						try { await api( 'clients/' + c.id + '/archive', { method: 'POST' } ); B.toast( 'Cliente archivado.', 'success' ); B.navigate( 'clients/' + c.id, { replace: true } ); } catch ( e ) { B.errorToast( e ); }
					} }, icon( 'archive', 16 ), 'Archivar' ) );
				}
			}
			if ( B.can( 'bxc_delete_clients' ) ) {
				actions.push( h( 'button', { class: 'bxc-btn bxc-btn--danger', type: 'button', onclick: async () => {
					const v = await B.confirm( { title: 'Eliminar definitivamente', message: 'Se eliminará el cliente y sus relaciones. Los recursos de cada aplicación se conservan pero quedarán sin cliente. Esta acción no se puede deshacer.', confirmLabel: 'Eliminar', danger: true, requireText: 'ELIMINAR' } );
					if ( ! v ) return;
					try { await api( 'clients/' + c.id, { method: 'DELETE', query: { confirm: v } } ); B.toast( 'Cliente eliminado.', 'success' ); B.navigate( 'clients' ); } catch ( e ) { B.errorToast( e ); }
				} }, icon( 'trash', 16 ), 'Eliminar' ) );
			}
			el.appendChild( B.pageHead( { title: c.trade_name, subtitle: c.legal_name || null, breadcrumb: [ { label: 'Clientes', route: 'clients' }, { label: c.trade_name } ], actions } ) );

			const list = ( arr, mk ) => arr.length ? h( 'div', { class: 'bxc-stack', style: { gap: '2px' } }, arr.map( mk ) ) : '—';
			const info = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Ficha' ), B.statusBadge( c.status ) ),
				h( 'dl', { class: 'bxc-dl' },
					h( 'dt', null, 'RUT / ID fiscal' ), h( 'dd', null, c.tax_id || '—' ),
					h( 'dt', null, 'Correos' ), h( 'dd', null, list( c.emails, ( e ) => h( 'a', { href: 'mailto:' + e }, e ) ) ),
					h( 'dt', null, 'Teléfonos' ), h( 'dd', null, list( c.phones, ( p ) => h( 'a', { href: 'tel:' + p.replace( /\s/g, '' ) }, p ) ) ),
					h( 'dt', null, 'Sitios web' ), h( 'dd', null, list( c.websites, ( w ) => h( 'a', { href: w, target: '_blank', rel: 'noopener noreferrer' }, w.replace( /^https?:\/\//, '' ), ' ', icon( 'external', 12 ) ) ) ),
					h( 'dt', null, 'Creado' ), h( 'dd', null, fmt.datetime( c.created_at ) ),
					h( 'dt', null, 'Actualizado' ), h( 'dd', null, fmt.datetime( c.updated_at ) )
				),
				c.notes ? [ h( 'hr', { class: 'bxc-divider' } ), h( 'div', { class: 'bxc-label' }, 'Observaciones' ), h( 'p', { style: { whiteSpace: 'pre-wrap', margin: '6px 0 0' } }, c.notes ) ] : null
			);
			const contacts = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Contactos' ) ),
				c.contacts.length ? h( 'div', { class: 'bxc-stack' }, c.contacts.map( ( p ) => h( 'div', null, h( 'strong', null, p.name || p.email ), p.role ? h( 'span', { class: 'bxc-muted' }, ' · ' + p.role ) : null, h( 'div', { class: 'bxc-small bxc-muted' }, [ p.email, p.phone ].filter( Boolean ).join( ' · ' ) ) ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin contactos registrados.' )
			);
			el.appendChild( h( 'div', { class: 'bxc-grid-2' }, info, contacts ) );

			// Recursos asociados (relaciones con módulos).
			const counts = c.resource_counts || {};
			const mods = Object.keys( counts );
			el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Recursos asociados' ) ) );
			const tabs = h( 'div', { class: 'bxc-tabs', role: 'tablist' } );
			const holder = h( 'div' );
			const show = ( mod ) => {
				tabs.querySelectorAll( '.bxc-tab' ).forEach( ( t ) => t.setAttribute( 'aria-selected', String( t.dataset.mod === ( mod || '' ) ) ) );
				B.clear( holder ).appendChild( B.dataList( {
					endpoint: 'clients/' + c.id + '/resources', query: { module: mod || '' }, search: false,
					columns: [
						{ key: 'module', label: 'Aplicación', render: ( r ) => h( 'span', { class: 'bxc-badge bxc-badge--primary' }, moduleName( r.module ) ) },
						{ key: 'record', label: 'Recurso', render: ( r ) => r.record.route ? h( 'a', { href: B.routeHref( r.record.route ), 'data-route': r.record.route }, r.record.title ) : ( r.record.url ? h( 'a', { href: r.record.url, target: '_blank', rel: 'noopener' }, r.record.title ) : h( 'span', { class: r.record.available === false ? 'bxc-muted' : '' }, r.record.title ) ) },
						{ key: 'relation_type', label: 'Relación' },
						{ key: 'created_at', label: 'Asociado', render: ( r ) => fmt.date( r.created_at ) },
					],
					empty: { icon: 'link', title: 'Sin recursos asociados', text: 'Las campañas, emailings, QR, URLs, tareas, activos e informes vinculados a este cliente aparecerán aquí.' },
				} ) );
			};
			tabs.appendChild( h( 'button', { class: 'bxc-tab', role: 'tab', 'data-mod': '', onclick: () => show( '' ) }, 'Todos' ) );
			mods.forEach( ( m ) => tabs.appendChild( h( 'button', { class: 'bxc-tab', role: 'tab', 'data-mod': m, onclick: () => show( m ) }, moduleName( m ) + ' (' + counts[ m ] + ')' ) ) );
			el.append( tabs, holder );
			show( '' );
		},
	} );
}( window.BXC ) );
