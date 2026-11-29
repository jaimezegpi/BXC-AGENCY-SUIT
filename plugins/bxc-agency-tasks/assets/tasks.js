/* BXC TASKS — vistas */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const add = ( el, ...kids ) => { kids.flat( Infinity ).forEach( ( k ) => k !== null && k !== undefined && k !== false && el.append( k ) ); return el; };
	const ST = { pending: 'Pendiente', in_progress: 'En proceso', review: 'En revisión', approved: 'Aprobada', rejected: 'Rechazada', done: 'Finalizada', archived: 'Archivada' };
	const STMAP = { pending: [ '', 'Pendiente' ], in_progress: [ 'primary', 'En proceso' ], review: [ 'info', 'En revisión' ], approved: [ 'success', 'Aprobada' ], rejected: [ 'critical', 'Rechazada' ], done: [ 'success', 'Finalizada' ], archived: [ '', 'Archivada' ] };
	const PR = { low: 'Baja', normal: 'Normal', high: 'Alta', urgent: 'Urgente' };
	const CLOSED = [ 'approved', 'done', 'archived', 'rejected' ];
	const badge = ( s ) => B.statusBadge( s, STMAP );
	const canEdit = () => B.can( 'bxc_tasks_edit' );
	const prioDot = ( p ) => h( 'span', { class: 'bxt-prio bxt-prio--' + p, title: 'Prioridad ' + PR[ p ], 'aria-label': 'Prioridad ' + PR[ p ] } );
	const dateTxt = ( d ) => ( d ? fmt.date( d + 'T12:00:00' ) : '' );
	const pad = ( n ) => String( n ).padStart( 2, '0' );
	const ymd = ( d ) => d.getFullYear() + '-' + pad( d.getMonth() + 1 ) + '-' + pad( d.getDate() );
	const store = ( k, v ) => { try { if ( v === undefined ) return localStorage.getItem( 'bxt-' + k ); localStorage.setItem( 'bxt-' + k, v ); } catch ( e ) { return null; } return null; };

	let teamMap = {};
	const loadTeam = () => B.team().then( ( t ) => { teamMap = Object.fromEntries( t.map( ( u ) => [ u.id, u ] ) ); return t; } ).catch( () => [] );
	function avatar( uid ) {
		const u = teamMap[ uid ];
		if ( ! u ) return null;
		const initials = u.name.split( /\s+/ ).map( ( x ) => x[ 0 ] ).join( '' ).slice( 0, 2 ).toUpperCase();
		const el = h( 'span', { class: 'bxt-av', title: u.name }, initials );
		if ( u.avatar && ! /gravatar\.com/.test( u.avatar ) ) { const img = h( 'img', { src: u.avatar, alt: '', loading: 'lazy' } ); img.onerror = () => img.remove(); el.appendChild( img ); }
		return el;
	}
	const people = ( t ) => h( 'span', { class: 'bxt-avatars' }, [ t.owner_id ].concat( t.collaborators.filter( ( c ) => c !== t.owner_id ) ).filter( Boolean ).slice( 0, 4 ).map( avatar ) );
	function dueEl( t ) {
		if ( ! t.due_date ) return null;
		return h( 'span', { class: t.overdue ? 'bxt-overdue' : ( t.due_soon ? 'bxt-soon' : '' ), title: t.overdue ? 'Atrasada' : 'Vencimiento' }, icon( 'calendar', 12 ), dateTxt( t.due_date ) );
	}

	/* ------------------------------------------------------------ Formulario (crear/editar) */
	async function taskDialog( { task = null, preset = {}, onSaved } = {} ) {
		await loadTeam();
		const t = Object.assign( { title: '', description: '', status: 'pending', priority: 'normal', owner_id: B.boot.user.id, collaborators: [], start_date: '', due_date: '', client_id: 0, campaign_id: 0, project: '', tags: [], parent_id: 0, origin_module: '', origin_id: 0 }, task || {}, task ? {} : preset );
		const err = h( 'div' );
		const save = h( 'button', { class: 'bxc-btn', type: 'button' }, task ? 'Guardar cambios' : 'Crear tarea' );
		const origin = t.origin_module && t.origin_id ? h( 'div', { class: 'bxc-alert bxc-alert--info bxc-span-2' }, icon( 'link' ), 'Vinculada a: ', h( 'strong', null, ( preset.origin_label || t.origin_module + ' #' + t.origin_id ) ) ) : null;
		const form = add( h( 'form', { class: 'bxc-stack', novalidate: true } ), err, add( h( 'div', { class: 'bxc-form-grid' } ),
			origin,
			B.field( { label: 'Nombre', name: 'title', value: t.title, required: true, span: true } ),
			B.field( { label: 'Descripción', name: 'description', type: 'textarea', value: t.description, span: true } ),
			B.field( { label: 'Estado', name: 'status', type: 'select', value: t.status, options: Object.entries( ST ).map( ( [ value, label ] ) => ( { value, label } ) ) } ),
			B.field( { label: 'Prioridad', name: 'priority', type: 'select', value: t.priority, options: Object.entries( PR ).map( ( [ value, label ] ) => ( { value, label } ) ) } ),
			B.userPicker( { name: 'owner_id', value: t.owner_id, label: 'Responsable' } ),
			B.userPicker( { name: 'collaborators', value: t.collaborators, label: 'Colaboradores', multiple: true } ),
			B.field( { label: 'Inicio', name: 'start_date', type: 'date', value: t.start_date || '' } ),
			B.field( { label: 'Vencimiento', name: 'due_date', type: 'date', value: t.due_date || '' } ),
			B.clientPicker( { value: t.client_id } ),
			B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: t.campaign_id, label: 'Campaña', emptyLabel: '— Sin campaña —' } ),
			B.field( { label: 'Proyecto', name: 'project', value: t.project } ),
			B.field( { label: 'Etiquetas', name: 'tags', value: ( t.tags || [] ).join( ', ' ), help: 'Separadas por coma.' } )
		) );
		const m = B.modal( { title: task ? 'Editar tarea' : ( t.parent_id ? 'Nueva subtarea' : 'Nueva tarea' ), size: 'lg', body: form, actions: [ save ] } );
		setTimeout( () => form.querySelector( '[name=title]' ).focus(), 30 );
		save.onclick = () => B.withLoading( save, async () => {
			const d = B.formData( form );
			const body = { title: d.title, description: d.description, status: d.status, priority: d.priority, owner_id: Number( d.owner_id ) || 0, collaborators: ( d.collaborators || [] ).map( Number ), start_date: d.start_date, due_date: d.due_date, client_id: Number( d.client_id ) || 0, project: d.project, tags: d.tags };
			if ( d.campaign_id !== undefined ) body.campaign_id = Number( d.campaign_id ) || 0;
			if ( ! task ) Object.assign( body, { parent_id: t.parent_id || 0, origin_module: t.origin_module || '', origin_id: t.origin_id || 0 } );
			try {
				const r = await api( task ? 'tasks/items/' + task.id : 'tasks/items', { method: task ? 'PUT' : 'POST', body } );
				m.close();
				B.toast( task ? 'Tarea actualizada.' : 'Tarea creada.', 'success' );
				if ( onSaved ) onSaved( r );
			} catch ( x ) {
				B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) );
			}
		} );
	}
	B.taskDialog = taskDialog;

	// Acción "Crear tarea" en registros de otros módulos (conserva origen; no duplica datos).
	B.registerRecordAction( ( module, record ) => {
		if ( module === 'tasks' || ! canEdit() ) return null;
		return h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => taskDialog( {
			preset: {
				origin_module: module, origin_id: record.id, origin_label: ( B.modules.find( ( x ) => x.id === module ) || { name: module } ).name + ': ' + ( record.name || record.title || record.trade_name || '#' + record.id ),
				client_id: module === 'clients' ? record.id : ( record.client_id || 0 ),
				campaign_id: module === 'campaigns' ? record.id : ( record.campaign_id || 0 ),
				title: '',
			},
			onSaved: ( r ) => B.navigate( 'tasks/' + r.id ),
		} ) }, icon( 'tasks', 16 ), 'Crear tarea' );
	} );

	/* ------------------------------------------------------------ Vista principal */
	B.registerView( 'tasks', {
		title: 'Tareas',
		async render( ctx ) {
			const el = ctx.el;
			await loadTeam();
			const st = { view: store( 'view' ) || 'kanban', search: '', mine: store( 'mine' ) === '1', owner_id: '', client_id: '', campaign_id: '', priority: '', overdue: false, group: store( 'group' ) || 'status', listGroup: 'none', page: 1 };
			const head = B.pageHead( { title: 'Tareas', subtitle: 'Trabajo interno de la agencia, conectado con clientes, campañas y aplicaciones.', actions: canEdit() ? [ h( 'button', { class: 'bxc-btn', type: 'button', onclick: () => taskDialog( { preset: { client_id: Number( st.client_id ) || 0, campaign_id: Number( st.campaign_id ) || 0 }, onSaved: () => refresh() } ) }, icon( 'plus', 16 ), 'Nueva tarea' ) ] : null } );
			const chips = h( 'div', { class: 'bxt-chips', role: 'group', 'aria-label': 'Indicadores' } );
			const bar = h( 'div', { class: 'bxt-bar' } );
			const body = h( 'div' );
			add( el, head, chips, bar );

			const views = [ [ 'kanban', 'Kanban', 'columns' ], [ 'list', 'Lista', 'list' ], [ 'calendar', 'Calendario', 'calendar' ], [ 'timeline', 'Cronograma', 'clock' ] ];
			const tabsBar = h( 'div', { class: 'bxc-tabs', role: 'tablist' }, views.map( ( [ id, label, ic ] ) => h( 'button', { class: 'bxc-tab', type: 'button', role: 'tab', 'aria-selected': String( st.view === id ), onclick: ( e ) => { st.view = id; store( 'view', id ); tabsBar.querySelectorAll( '[role=tab]' ).forEach( ( b ) => b.setAttribute( 'aria-selected', String( b === e.currentTarget ) ) ); buildBar(); refresh(); } }, icon( ic, 16 ), label ) ) );
			add( el, tabsBar, bar, body );

			const q = () => ( { search: st.search, mine: st.mine ? 1 : '', owner_id: st.owner_id, client_id: st.client_id, campaign_id: st.campaign_id, priority: st.priority, overdue: st.overdue ? 1 : '' } );

			async function loadChips() {
				try {
					const s = await api( 'tasks/stats', { query: { mine: st.mine ? 1 : '', client_id: st.client_id, campaign_id: st.campaign_id } } );
					const chip = ( label, val, cls, onClick, pressed ) => h( 'button', { class: 'bxt-chip ' + ( cls || '' ), type: 'button', 'aria-pressed': onClick ? String( !! pressed ) : null, onclick: onClick || null }, h( 'strong', null, fmt.number( val ) ), label );
					B.clear( chips ).append(
						chip( 'pendientes', s.pending ),
						chip( 'atrasadas', s.overdue, s.overdue ? 'bxt-chip--critical' : '', () => { st.overdue = ! st.overdue; refresh(); }, st.overdue ),
						chip( 'vencen hoy', s.due_today ),
						chip( 'en revisión', s.review ),
						chip( 'finalizadas', s.done )
					);
				} catch ( e ) { /* indicadores opcionales */ }
			}

			// Listas de filtros: se cargan una vez por vista (no en cada cambio de pestaña).
			const lookups = {
				clients: api( 'clients/lookup', { query: { limit: 100 } } ).catch( () => [] ),
				campaigns: B.moduleActive( 'campaigns' ) ? api( 'campaigns/items', { query: { per_page: 100, orderby: 'title', order: 'asc' } } ).catch( () => ( { items: [] } ) ) : Promise.resolve( { items: [] } ),
			};
			function buildBar() {
				B.clear( bar );
				const search = h( 'input', { class: 'bxc-input', type: 'search', placeholder: 'Buscar tareas…', 'aria-label': 'Buscar tareas', value: st.search } );
				search.addEventListener( 'input', B.debounce( () => { st.search = search.value; st.page = 1; refresh(); }, 300 ) );
				const sel = ( label, opts, key, onch ) => { const s = h( 'select', { class: 'bxc-select', 'aria-label': label }, opts.map( ( [ v, l ] ) => h( 'option', { value: v, selected: String( st[ key ] ) === String( v ) || null }, l ) ) ); s.onchange = () => { st[ key ] = s.value; st.page = 1; if ( onch ) onch( s.value ); refresh(); }; return s; };
				const mine = h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', checked: st.mine || null, onchange: ( e ) => { st.mine = e.target.checked; store( 'mine', st.mine ? '1' : '0' ); refresh(); } } ), 'Mis tareas' );
				const owners = [ [ '', 'Todos los responsables' ] ].concat( Object.values( teamMap ).map( ( u ) => [ u.id, u.name ] ) );
				const clientSel = sel( 'Cliente', [ [ '', 'Todos los clientes' ] ], 'client_id' );
				lookups.clients.then( ( l ) => l.forEach( ( c ) => clientSel.appendChild( h( 'option', { value: c.id, selected: String( st.client_id ) === String( c.id ) || null }, c.name ) ) ) );
				add( bar, search, mine, sel( 'Responsable', owners, 'owner_id' ), clientSel );
				if ( B.moduleActive( 'campaigns' ) ) {
					const cs = sel( 'Campaña', [ [ '', 'Todas las campañas' ] ], 'campaign_id' );
					lookups.campaigns.then( ( r ) => r.items.forEach( ( c ) => cs.appendChild( h( 'option', { value: c.id, selected: String( st.campaign_id ) === String( c.id ) || null }, c.name ) ) ) ).catch( () => {} );
					bar.appendChild( cs );
				}
				bar.appendChild( sel( 'Prioridad', [ [ '', 'Toda prioridad' ] ].concat( Object.entries( PR ) ), 'priority' ) );
				if ( st.view === 'kanban' ) bar.appendChild( sel( 'Agrupar', [ [ 'status', 'Columnas por estado' ], [ 'owner', 'Columnas por responsable' ] ], 'group', ( v ) => store( 'group', v ) ) );
				if ( st.view === 'list' ) bar.appendChild( sel( 'Agrupar', [ [ 'none', 'Sin agrupar' ], [ 'owner', 'Por responsable' ], [ 'client', 'Por cliente' ], [ 'campaign', 'Por campaña' ], [ 'status', 'Por estado' ] ], 'listGroup' ) );
			}

			async function refresh() {
				loadChips();
				body.setAttribute( 'aria-busy', 'true' );
				try {
					if ( st.view === 'kanban' ) await renderKanban();
					else if ( st.view === 'list' ) await renderList();
					else if ( st.view === 'calendar' ) renderCalendar();
					else renderTimeline();
				} catch ( e ) {
					B.clear( body ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
				}
				body.removeAttribute( 'aria-busy' );
			}

			/* Kanban con arrastrar y soltar (y teclado: menú "Mover a") */
			async function renderKanban() {
				const data = await api( 'tasks/board', { query: Object.assign( q(), { group: st.group } ) } );
				B.clear( body );
				const board = h( 'div', { class: 'bxc-kanban', role: 'list' } );
				let dragId = null;
				data.columns.forEach( ( col ) => {
					const list = h( 'div', { class: 'bxt-col__list', 'data-key': col.key } );
					const colEl = h( 'section', { class: 'bxc-kanban__col', role: 'listitem', 'aria-label': col.label }, h( 'div', { class: 'bxc-kanban__head' }, h( 'span', null, col.label ), h( 'span', { class: 'bxc-badge' }, String( col.total ) ) ), list );
					col.items.forEach( ( t ) => list.appendChild( card( t, data.group ) ) );
					if ( col.total > col.items.length ) list.appendChild( h( 'p', { class: 'bxc-small bxc-muted' }, '+' + ( col.total - col.items.length ) + ' más (use la lista)' ) );
					if ( canEdit() ) {
						list.addEventListener( 'dragover', ( e ) => {
							e.preventDefault();
							colEl.classList.add( 'is-over' );
							const after = [ ...list.querySelectorAll( '.bxc-kanban__card:not(.is-dragging)' ) ].find( ( c ) => e.clientY < c.getBoundingClientRect().top + c.offsetHeight / 2 );
							const dragging = board.querySelector( '.is-dragging' );
							if ( dragging ) after ? list.insertBefore( dragging, after ) : list.appendChild( dragging );
						} );
						list.addEventListener( 'dragleave', ( e ) => { if ( ! colEl.contains( e.relatedTarget ) ) colEl.classList.remove( 'is-over' ); } );
						list.addEventListener( 'drop', async ( e ) => {
							e.preventDefault();
							colEl.classList.remove( 'is-over' );
							if ( ! dragId ) return;
							const order = [ ...list.querySelectorAll( '.bxc-kanban__card' ) ].map( ( c ) => Number( c.dataset.id ) );
							try {
								if ( data.group === 'owner' ) await api( 'tasks/items/' + dragId, { method: 'PUT', body: { owner_id: Number( col.key ) } } );
								else await api( 'tasks/items/' + dragId + '/move', { method: 'POST', body: { status: col.key, order } } );
							} catch ( x ) { B.errorToast( x ); }
							dragId = null;
							refresh();
						} );
					}
					board.appendChild( colEl );
				} );
				function card( t, group ) {
					const c = h( 'article', { class: 'bxc-kanban__card', draggable: canEdit() ? 'true' : null, 'data-id': t.id, tabindex: 0, 'aria-label': t.title } );
					const moveMenu = canEdit() ? B.dropdown( { ariaLabel: 'Acciones de ' + t.title, iconName: 'menu', items: ( group === 'owner' ? [] : Object.entries( ST ).filter( ( [ k ] ) => k !== t.status && k !== 'archived' ).map( ( [ k, l ] ) => ( { label: 'Mover a ' + l, onClick: async () => { try { await api( 'tasks/items/' + t.id + '/move', { method: 'POST', body: { status: k } } ); refresh(); } catch ( x ) { B.errorToast( x ); } } } ) ) ).concat( [ 'sep', { label: 'Editar', icon: 'edit', onClick: async () => taskDialog( { task: await api( 'tasks/items/' + t.id ), onSaved: refresh } ) } ] ) } ) : null;
					add( c,
						h( 'div', { class: 'bxt-card__foot' }, h( 'a', { class: 'bxt-card__title', href: B.routeHref( t.route ), 'data-route': t.route }, t.title ), moveMenu ),
						add( h( 'div', { class: 'bxt-card__meta' } ), prioDot( t.priority ), dueEl( t ), t.client_name ? h( 'span', null, icon( 'users', 12 ), t.client_name ) : null, t.subtasks_total ? h( 'span', { title: 'Subtareas' }, icon( 'check', 12 ), t.subtasks_done + '/' + t.subtasks_total ) : null, t.comments_count ? h( 'span', { title: 'Comentarios' }, icon( 'message', 12 ), t.comments_count ) : null, t.blocked_by ? h( 'span', { class: 'bxt-overdue', title: 'Bloqueada por dependencias' }, icon( 'git', 12 ), 'Bloqueada' ) : null, group === 'owner' ? badge( t.status ) : null ),
						t.progress && ! CLOSED.includes( t.status ) ? h( 'div', { class: 'bxt-progress', title: 'Avance ' + t.progress + '%' }, h( 'span', { style: { width: t.progress + '%' } } ) ) : null,
						h( 'div', { class: 'bxt-card__foot' }, h( 'span', { class: 'bxc-small bxc-muted' }, t.campaign_name || t.project || '' ), people( t ) )
					);
					c.addEventListener( 'dragstart', ( e ) => { dragId = t.id; c.classList.add( 'is-dragging' ); e.dataTransfer.effectAllowed = 'move'; e.dataTransfer.setData( 'text/plain', String( t.id ) ); } );
					c.addEventListener( 'dragend', () => c.classList.remove( 'is-dragging' ) );
					c.addEventListener( 'keydown', ( e ) => { if ( e.key === 'Enter' && e.target === c ) B.navigate( t.route ); } );
					return c;
				}
				body.appendChild( board );
			}

			/* Lista con selección, acciones masivas y agrupación */
			async function renderList() {
				const data = await api( 'tasks/items', { query: Object.assign( q(), { page: st.page, per_page: 50, orderby: 'due', parent_id: -1 } ) } );
				B.clear( body );
				const selected = new Set();
				const bulk = h( 'div', { class: 'bxt-bar', hidden: true } );
				const renderBulk = () => {
					bulk.hidden = ! selected.size;
					if ( ! selected.size ) return;
					const ids = [ ...selected ];
					const run = async ( b ) => { try { const r = await api( 'tasks/bulk', { method: 'POST', body: Object.assign( { ids }, b ) } ); B.toast( r.updated + ' tarea(s) actualizadas.' + ( r.errors.length ? ' ' + r.errors.length + ' con error: ' + r.errors[ 0 ].message : '' ), r.errors.length ? 'warning' : 'success' ); refresh(); } catch ( e ) { B.errorToast( e ); } };
					const stSel = h( 'select', { class: 'bxc-select', 'aria-label': 'Cambiar estado' }, h( 'option', { value: '' }, 'Cambiar estado…' ), Object.entries( ST ).map( ( [ k, l ] ) => h( 'option', { value: k }, l ) ) );
					stSel.onchange = () => stSel.value && run( { action: 'status', status: stSel.value } );
					const ow = h( 'select', { class: 'bxc-select', 'aria-label': 'Reasignar' }, h( 'option', { value: '' }, 'Reasignar a…' ), Object.values( teamMap ).map( ( u ) => h( 'option', { value: u.id }, u.name ) ) );
					ow.onchange = () => ow.value && run( { action: 'assign', owner_id: Number( ow.value ) } );
					B.clear( bulk ).append( h( 'strong', null, selected.size + ' seleccionada(s)' ), stSel, ow, h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => run( { action: 'archive' } ) }, icon( 'archive', 14 ), 'Archivar' ) );
				};
				if ( canEdit() ) body.appendChild( bulk );
				if ( ! data.items.length ) {
					body.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-empty' }, icon( 'tasks', 40 ), h( 'h3', null, 'Sin tareas' ), h( 'p', null, 'No hay tareas con estos filtros.' ) ) ) );
					return;
				}
				const groupKey = { owner: ( t ) => ( teamMap[ t.owner_id ] || { name: 'Sin responsable' } ).name, client: ( t ) => t.client_name || 'Sin cliente', campaign: ( t ) => t.campaign_name || 'Sin campaña', status: ( t ) => ST[ t.status ], none: () => '' }[ st.listGroup ];
				const groups = {};
				data.items.forEach( ( t ) => ( groups[ groupKey( t ) ] = groups[ groupKey( t ) ] || [] ).push( t ) );
				Object.entries( groups ).forEach( ( [ g, items ] ) => {
					if ( g ) body.appendChild( h( 'div', { class: 'bxt-group-title' }, g, h( 'span', { class: 'bxc-badge' }, String( items.length ) ) ) );
					body.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush bxc-table-wrap' }, h( 'table', { class: 'bxc-table' },
						h( 'thead', null, h( 'tr', null, canEdit() ? h( 'th', { style: { width: '36px' } }, h( 'span', { class: 'bxc-sr-only' }, 'Seleccionar' ) ) : null, h( 'th', null, 'Tarea' ), h( 'th', null, 'Estado' ), h( 'th', null, 'Responsable' ), h( 'th', null, 'Vence' ), h( 'th', null, 'Cliente / campaña' ), h( 'th', null, 'Avance' ) ) ),
						h( 'tbody', null, items.map( ( t ) => h( 'tr', { class: 'bxc-row-link', onclick: ( e ) => ! [ 'INPUT', 'A' ].includes( e.target.tagName ) && B.navigate( t.route ) },
							canEdit() ? h( 'td', null, h( 'input', { type: 'checkbox', 'aria-label': 'Seleccionar ' + t.title, onchange: ( e ) => { e.target.checked ? selected.add( t.id ) : selected.delete( t.id ); renderBulk(); } } ) ) : null,
							h( 'td', null, h( 'div', { class: 'bxc-row', style: { flexWrap: 'nowrap', gap: '8px' } }, prioDot( t.priority ), h( 'div', { style: { minWidth: 0 } }, h( 'a', { href: B.routeHref( t.route ), 'data-route': t.route, style: { fontWeight: 600 } }, t.parent_id ? '↳ ' + t.title : t.title ), t.blocked_by ? h( 'div', { class: 'bxc-small bxt-overdue' }, 'Bloqueada por ' + t.blocked_by + ' dependencia(s)' ) : null ) ) ),
							h( 'td', null, badge( t.status ) ),
							h( 'td', null, teamMap[ t.owner_id ] ? teamMap[ t.owner_id ].name : '—' ),
							h( 'td', null, dueEl( t ) || '—' ),
							h( 'td', { class: 'bxc-small' }, [ t.client_name, t.campaign_name ].filter( Boolean ).join( ' · ' ) || '—' ),
							h( 'td', { style: { width: '110px' } }, h( 'div', { class: 'bxt-progress', title: t.progress + '%' }, h( 'span', { style: { width: t.progress + '%' } } ) ) )
						) ) )
					) ) );
				} );
				if ( data.total_pages > 1 ) body.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '12px' } }, B.pagination( { page: data.page, totalPages: data.total_pages, total: data.total, onPage: ( p ) => { st.page = p; refresh(); } } ) ) );
			}

			/* Calendario por vencimiento */
			function renderCalendar() {
				B.clear( body ).appendChild( B.calendar( { load: async ( y, m0 ) => {
					const from = ymd( new Date( y, m0, 1 ) ), to = ymd( new Date( y, m0 + 1, 0 ) );
					const r = await api( 'tasks/range', { query: Object.assign( q(), { from, to } ) } );
					return r.items.filter( ( t ) => t.due_date ).map( ( t ) => ( { date: t.due_date, title: t.title, route: t.route, color: t.overdue ? 'var(--bxc-critical)' : ( CLOSED.includes( t.status ) ? 'var(--bxc-success)' : 'var(--bxc-primary)' ) } ) );
				} } ) );
			}

			/* Cronograma (Gantt mensual) */
			function renderTimeline() {
				let base = new Date();
				base = new Date( base.getFullYear(), base.getMonth(), 1 );
				const wrap = h( 'div', { class: 'bxc-stack' } );
				const title = h( 'strong', { class: 'bxc-h3' } );
				const grid = h( 'div', { class: 'bxt-gantt' } );
				const nav = ( d ) => { base = new Date( base.getFullYear(), base.getMonth() + d, 1 ); draw(); };
				add( wrap, h( 'div', { class: 'bxc-row bxc-between' }, title, h( 'div', { class: 'bxc-btn-group' }, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Mes anterior', onclick: () => nav( -1 ) }, icon( 'chevron-left' ) ), h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => { base = new Date( new Date().getFullYear(), new Date().getMonth(), 1 ); draw(); } }, 'Hoy' ), h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Mes siguiente', onclick: () => nav( 1 ) }, icon( 'chevron-right' ) ) ) ), grid );
				B.clear( body ).appendChild( wrap );
				async function draw() {
					const days = new Date( base.getFullYear(), base.getMonth() + 1, 0 ).getDate();
					const from = ymd( base ), to = ymd( new Date( base.getFullYear(), base.getMonth(), days ) );
					title.textContent = base.toLocaleDateString( undefined, { month: 'long', year: 'numeric' } );
					let r;
					try { r = await api( 'tasks/range', { query: Object.assign( q(), { from, to } ) } ); } catch ( e ) { B.errorToast( e ); return; }
					const g = h( 'div', { class: 'bxt-gantt__grid', style: { gridTemplateColumns: '240px repeat(' + days + ', minmax(26px, 1fr))' } } );
					const today = ymd( new Date() );
					g.appendChild( h( 'div', { class: 'bxt-gantt__name', style: { fontWeight: 600 } }, 'Tarea' ) );
					for ( let d = 1; d <= days; d++ ) {
						const dt = new Date( base.getFullYear(), base.getMonth(), d );
						g.appendChild( h( 'div', { class: 'bxt-gantt__day' + ( [ 0, 6 ].includes( dt.getDay() ) ? ' is-weekend' : '' ) + ( ymd( dt ) === today ? ' is-today' : '' ) }, String( d ) ) );
					}
					if ( ! r.items.length ) g.appendChild( h( 'div', { style: { gridColumn: '1 / -1', padding: '24px', textAlign: 'center' }, class: 'bxc-muted' }, 'Sin tareas con fechas en este mes.' ) );
					r.items.forEach( ( t ) => {
						const s = ( t.start_date || t.due_date ) < from ? from : ( t.start_date || t.due_date );
						const e = ( t.due_date || t.start_date ) > to ? to : ( t.due_date || t.start_date );
						const c0 = Number( s.slice( 8, 10 ) ), c1 = Number( e.slice( 8, 10 ) );
						g.appendChild( h( 'div', { class: 'bxt-gantt__name' }, h( 'a', { href: B.routeHref( t.route ), 'data-route': t.route, title: t.title }, ( t.parent_id ? '↳ ' : '' ) + t.title ) ) );
						const track = h( 'div', { class: 'bxt-gantt__track', style: { gridColumn: '2 / span ' + days } } );
						track.appendChild( h( 'a', { class: 'bxt-gantt__bar' + ( CLOSED.includes( t.status ) ? ' is-done' : '' ) + ( t.overdue ? ' is-overdue' : '' ), href: B.routeHref( t.route ), 'data-route': t.route, title: t.title + ' · ' + ST[ t.status ] + ( t.due_date ? ' · vence ' + dateTxt( t.due_date ) : '' ), style: { left: ( ( c0 - 1 ) / days * 100 ) + '%', width: ( ( c1 - c0 + 1 ) / days * 100 ) + '%' } }, h( 'i', { style: { width: t.progress + '%' } } ), h( 'span', { style: { position: 'relative' } }, t.title ) ) );
						g.appendChild( track );
					} );
					B.clear( grid ).appendChild( g );
					if ( r.truncated ) grid.appendChild( h( 'p', { class: 'bxc-small bxc-muted', style: { padding: '8px' } }, 'Se muestran 500 tareas; use filtros para acotar.' ) );
				}
				draw();
			}

			buildBar();
			refresh();
		},
	} );

	/* ------------------------------------------------------------ Ficha de tarea */
	B.registerView( 'tasks/:id', {
		title: 'Tarea',
		async render( ctx ) {
			const el = ctx.el;
			await loadTeam();
			const t = await api( 'tasks/items/' + ctx.params.id );
			ctx.setTitle( t.title );
			const reload = () => B.navigate( 'tasks/' + t.id, { replace: true } );
			const actions = [];
			if ( canEdit() ) {
				actions.push( h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => taskDialog( { task: t, onSaved: reload } ) }, icon( 'edit', 16 ), 'Editar' ) );
				const more = [
					{ label: 'Duplicar', icon: 'copy', onClick: async () => { try { const r = await api( 'tasks/items/' + t.id + '/duplicate', { method: 'POST' } ); B.toast( 'Tarea duplicada.', 'success' ); B.navigate( 'tasks/' + r.id ); } catch ( e ) { B.errorToast( e ); } } },
					t.status !== 'archived' ? { label: 'Archivar', icon: 'archive', onClick: async () => { try { await api( 'tasks/items/' + t.id, { method: 'PUT', body: { status: 'archived' } } ); reload(); } catch ( e ) { B.errorToast( e ); } } } : null,
				];
				if ( B.can( 'bxc_tasks_delete' ) ) more.push( 'sep', { label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => {
					if ( ! await B.confirm( { title: 'Eliminar tarea', message: 'Se eliminarán la tarea' + ( t.subtasks.length ? ', sus ' + t.subtasks.length + ' subtareas' : '' ) + ', comentarios y dependencias. No se puede deshacer.', confirmLabel: 'Eliminar', danger: true } ) ) return;
					try { await api( 'tasks/items/' + t.id, { method: 'DELETE' } ); B.toast( 'Tarea eliminada.', 'success' ); B.navigate( 'tasks' ); } catch ( e ) { B.errorToast( e ); }
				} } );
				actions.push( B.dropdown( { iconName: 'menu', ariaLabel: 'Más acciones', items: more, btnClass: 'bxc-btn bxc-btn--secondary bxc-btn--icon' } ) );
			}
			const crumbs = [ { label: 'Tareas', route: 'tasks' } ].concat( t.parent ? [ { label: t.parent.title, route: t.parent.route } ] : [], [ { label: t.title } ] );
			el.appendChild( B.pageHead( { title: t.title, breadcrumb: crumbs, actions } ) );

			// Estado rápido
			const statusSel = h( 'select', { class: 'bxc-select', 'aria-label': 'Estado', disabled: ! canEdit() || null, style: { width: 'auto' } }, Object.entries( ST ).map( ( [ k, l ] ) => h( 'option', { value: k, selected: k === t.status || null }, l ) ) );
			statusSel.onchange = async () => { try { await api( 'tasks/items/' + t.id, { method: 'PUT', body: { status: statusSel.value } } ); B.toast( 'Estado actualizado.', 'success' ); reload(); } catch ( e ) { B.errorToast( e ); statusSel.value = t.status; } };

			const main = h( 'div', { class: 'bxc-stack' } );
			const side = h( 'div', { class: 'bxc-stack' } );
			el.appendChild( h( 'div', { class: 'bxt-detail' }, main, side ) );

			if ( t.blocked_by && ! CLOSED.includes( t.status ) ) main.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'git' ), 'Bloqueada: ' + t.blocked_by + ' dependencia(s) sin completar. No podrá finalizarse hasta que se completen.' ) );
			if ( t.overdue ) main.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), 'Tarea atrasada: venció el ' + dateTxt( t.due_date ) + '.' ) );
			main.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Descripción' ) ), t.description ? h( 'div', { class: 'bxt-desc' }, t.description.replace( /<[^>]+>/g, '' ) ) : h( 'p', { class: 'bxc-muted', style: { margin: 0 } }, 'Sin descripción.' ) ) );

			// Subtareas
			const subCard = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Subtareas', t.subtasks.length ? ' (' + t.subtasks.filter( ( s ) => [ 'done', 'approved' ].includes( s.status ) ).length + '/' + t.subtasks.length + ')' : '' ), canEdit() && ! t.parent_id ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => taskDialog( { preset: { parent_id: t.id, client_id: t.client_id, campaign_id: t.campaign_id, owner_id: t.owner_id }, onSaved: reload } ) }, icon( 'plus', 14 ), 'Agregar' ) : null ) );
			if ( t.parent_id ) subCard.appendChild( h( 'p', { class: 'bxc-muted bxc-small', style: { margin: 0 } }, 'Esta es una subtarea de ', h( 'a', { href: B.routeHref( t.parent.route ), 'data-route': t.parent.route }, t.parent.title ), '.' ) );
			else if ( ! t.subtasks.length ) subCard.appendChild( h( 'p', { class: 'bxc-muted bxc-small', style: { margin: 0 } }, 'Sin subtareas.' ) );
			t.subtasks.forEach( ( s ) => {
				const done = [ 'done', 'approved' ].includes( s.status );
				const chk = h( 'input', { type: 'checkbox', checked: done || null, disabled: ! canEdit() || null, 'aria-label': 'Completar ' + s.title } );
				chk.onchange = async () => { try { await api( 'tasks/items/' + s.id, { method: 'PUT', body: { status: chk.checked ? 'done' : 'pending' } } ); reload(); } catch ( e ) { B.errorToast( e ); chk.checked = done; } };
				subCard.appendChild( h( 'div', { class: 'bxt-sub' + ( done ? ' is-done' : '' ) }, chk, h( 'a', { href: B.routeHref( s.route ), 'data-route': s.route }, s.title ), dueEl( s ), avatar( s.owner_id ) ) );
			} );
			main.appendChild( subCard );

			// Dependencias
			const depCard = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Dependencias' ), canEdit() ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => depDialog( t, reload ) }, icon( 'plus', 14 ), 'Agregar' ) : null ) );
			const depRow = ( d, removable ) => h( 'div', { class: 'bxt-sub' + ( [ 'done', 'approved' ].includes( d.status ) ? ' is-done' : '' ) }, icon( [ 'done', 'approved' ].includes( d.status ) ? 'check' : 'clock', 14 ), h( 'a', { href: B.routeHref( d.route ), 'data-route': d.route }, d.title ), badge( d.status ), removable && canEdit() ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Quitar dependencia', onclick: async () => { await api( 'tasks/items/' + t.id + '/dependencies/' + d.id, { method: 'DELETE' } ); reload(); } }, icon( 'x', 14 ) ) : null );
			depCard.appendChild( h( 'div', { class: 'bxc-label' }, 'Depende de' ) );
			t.dependencies.length ? t.dependencies.forEach( ( d ) => depCard.appendChild( depRow( d, true ) ) ) : depCard.appendChild( h( 'p', { class: 'bxc-muted bxc-small', style: { margin: '4px 0 8px' } }, 'Ninguna.' ) );
			if ( t.blocking.length ) {
				depCard.appendChild( h( 'div', { class: 'bxc-label', style: { marginTop: '10px' } }, 'Bloquea a' ) );
				t.blocking.forEach( ( d ) => depCard.appendChild( depRow( d, false ) ) );
			}
			main.appendChild( depCard );

			// Comentarios y avances
			main.appendChild( comments( t ) );

			main.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Historial' ) ), h( 'div', { 'data-hist': 1 } ) ) );
			main.lastChild.querySelector( '[data-hist]' ).appendChild( historyList( t.id ) );

			// Panel lateral
			const dl = h( 'dl', { class: 'bxc-dl', style: { gridTemplateColumns: '110px 1fr' } } );
			const row = ( k, v ) => add( dl, h( 'dt', null, k ), h( 'dd', null, v || '—' ) );
			row( 'Estado', statusSel );
			row( 'Prioridad', h( 'span', { class: 'bxc-row', style: { gap: '6px' } }, prioDot( t.priority ), PR[ t.priority ] ) );
			row( 'Responsable', teamMap[ t.owner_id ] ? h( 'span', { class: 'bxc-row', style: { gap: '6px', flexWrap: 'nowrap' } }, avatar( t.owner_id ), teamMap[ t.owner_id ].name ) : '' );
			row( 'Colaboradores', t.collaborators.length ? h( 'div', { class: 'bxc-stack', style: { gap: '4px' } }, t.collaborators.map( ( u ) => h( 'span', null, ( teamMap[ u ] || { name: '#' + u } ).name ) ) ) : '' );
			row( 'Inicio', dateTxt( t.start_date ) );
			row( 'Vencimiento', dueEl( t ) );
			row( 'Cliente', t.client_id ? h( 'a', { href: B.routeHref( 'clients/' + t.client_id ), 'data-route': 'clients/' + t.client_id }, t.client_name ) : '' );
			if ( B.moduleActive( 'campaigns' ) || t.campaign_id ) row( 'Campaña', t.campaign_id ? h( 'a', { href: B.routeHref( 'campaigns/' + t.campaign_id ), 'data-route': 'campaigns/' + t.campaign_id }, t.campaign_name ) : '' );
			row( 'Proyecto', t.project );
			row( 'Origen', t.origin ? ( t.origin.route && t.origin.available ? h( 'a', { href: B.routeHref( t.origin.route ), 'data-route': t.origin.route }, t.origin.module_name + ': ' + t.origin.title ) : h( 'span', { class: 'bxc-muted' }, t.origin.module_name + ': ' + t.origin.title + ( t.origin.available ? '' : ' (no disponible)' ) ) ) : '' );
			row( 'Etiquetas', t.tags.length ? h( 'div', { class: 'bxc-row', style: { gap: '4px' } }, t.tags.map( ( x ) => h( 'span', { class: 'bxc-badge' }, x ) ) ) : '' );
			row( 'Creada', fmt.datetime( t.created_at ) + ( teamMap[ t.created_by ] ? ' · ' + teamMap[ t.created_by ].name : '' ) );
			if ( t.completed_at ) row( 'Completada', fmt.datetime( t.completed_at ) );
			side.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-row bxc-between', style: { marginBottom: '10px' } }, h( 'span', { class: 'bxc-label' }, 'Avance' ), h( 'strong', null, t.progress + '%' ) ), h( 'div', { class: 'bxt-progress' }, h( 'span', { style: { width: t.progress + '%' } } ) ), h( 'hr', { class: 'bxc-divider' } ), dl ) );
			side.appendChild( attachments( t, reload ) );
		},
	} );

	function historyList( id ) {
		const box = h( 'div' );
		api( 'tasks/items/' + id + '/history', { query: { per_page: 30 } } ).then( ( r ) => {
			box.appendChild( r.items.length ? B.timeline( r.items.map( ( x ) => ( { date: x.created_at, title: x.message + ' · ' + x.user, type: x.action === 'status_changed' ? 'milestone' : 'change' } ) ) ) : h( 'p', { class: 'bxc-muted' }, 'Sin cambios.' ) );
		} ).catch( B.errorToast );
		return box;
	}

	async function depDialog( t, after ) {
		const search = h( 'input', { class: 'bxc-input', type: 'search', placeholder: 'Buscar tarea…', 'aria-label': 'Buscar tarea' } );
		const list = h( 'div', { class: 'bxc-stack', style: { gap: '4px', maxHeight: '50vh', overflow: 'auto' } } );
		const m = B.modal( { title: 'Agregar dependencia', body: h( 'div', { class: 'bxc-stack' }, h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Esta tarea no podrá finalizarse hasta que la seleccionada esté finalizada o aprobada.' ), search, list ) } );
		const load = async () => {
			const r = await api( 'tasks/items', { query: { search: search.value, per_page: 20, parent_id: -1 } } );
			B.clear( list );
			r.items.filter( ( x ) => x.id !== t.id && ! t.dependencies.some( ( d ) => d.id === x.id ) ).forEach( ( x ) => list.appendChild( h( 'button', { class: 'bxc-btn bxc-btn--ghost', type: 'button', style: { justifyContent: 'flex-start' }, onclick: async () => { try { await api( 'tasks/items/' + t.id + '/dependencies', { method: 'POST', body: { depends_on: x.id } } ); m.close(); after(); } catch ( e ) { B.errorToast( e ); } } }, badge( x.status ), ' ', x.title ) ) );
			if ( ! list.children.length ) list.appendChild( h( 'p', { class: 'bxc-muted' }, 'Sin resultados.' ) );
		};
		search.addEventListener( 'input', B.debounce( load, 300 ) );
		load();
	}

	function attachments( t, reload ) {
		const card = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Archivos' ) ) );
		if ( ! t.attachments.length ) card.appendChild( h( 'p', { class: 'bxc-muted bxc-small', style: { margin: 0 } }, 'Sin archivos adjuntos.' ) );
		t.attachments.forEach( ( a ) => card.appendChild( h( 'div', { class: 'bxt-sub' }, icon( 'paperclip', 14 ), a.route ? h( 'a', { href: B.routeHref( a.route ), 'data-route': a.route }, a.name ) : h( 'a', { href: a.url, download: '' }, a.name ), h( 'span', { class: 'bxc-small bxc-muted' }, fmt.bytes( a.size ) ), canEdit() ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon bxc-btn--sm', type: 'button', 'aria-label': 'Quitar ' + a.name, onclick: async () => { if ( a.type === 'media' && ! await B.confirm( { title: 'Quitar archivo', message: 'El archivo se eliminará.', confirmLabel: 'Quitar', danger: true } ) ) return; await api( 'tasks/items/' + t.id + '/attachments/' + a.type + '/' + a.id, { method: 'DELETE' } ); reload(); } }, icon( 'x', 14 ) ) : null ) ) );
		if ( canEdit() ) {
			const btns = h( 'div', { class: 'bxc-btn-group', style: { marginTop: '10px' } } );
			if ( B.moduleActive( 'assets' ) ) btns.appendChild( h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: async () => { const a = await B.pickAsset( { title: 'Adjuntar desde Recursos', clientId: t.client_id, campaignId: t.campaign_id } ); if ( a && a.asset_id ) { try { await api( 'tasks/items/' + t.id + '/attachments', { method: 'POST', body: { asset_id: a.asset_id } } ); reload(); } catch ( e ) { B.errorToast( e ); } } } }, icon( 'image', 14 ), 'Desde Recursos' ) );
			const input = h( 'input', { type: 'file', hidden: true } );
			input.onchange = async () => { if ( ! input.files.length ) return; const fd = new FormData(); fd.append( 'file', input.files[ 0 ] ); try { await B.upload( 'tasks/items/' + t.id + '/attachments', fd ); B.toast( 'Archivo adjuntado.', 'success' ); reload(); } catch ( e ) { B.errorToast( e ); } };
			btns.append( h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => input.click() }, icon( 'upload', 14 ), 'Subir archivo' ), input );
			card.appendChild( btns );
		}
		return card;
	}

	function comments( t ) {
		const card = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Comentarios y avances' ) ) );
		const list = h( 'div' );
		const me = B.boot.user.id;
		const render = ( items ) => {
			B.clear( list );
			if ( ! items.length ) list.appendChild( h( 'p', { class: 'bxc-muted bxc-small', style: { margin: 0 } }, 'Sin comentarios todavía.' ) );
			items.forEach( ( c ) => {
				const bodyEl = h( 'div', { class: 'bxt-comment__body' }, c.body );
				const tools = [];
				if ( c.user_id === me && c.kind === 'comment' ) tools.push( { label: 'Editar', icon: 'edit', onClick: () => {
					const ta = h( 'textarea', { class: 'bxc-textarea', 'aria-label': 'Editar comentario' } );
					ta.value = c.body;
					const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Guardar' );
					const m = B.modal( { title: 'Editar comentario', body: ta, actions: [ ok ] } );
					ok.onclick = async () => { try { render( await api( 'tasks/comments/' + c.id, { method: 'PUT', body: { body: ta.value } } ) ); m.close(); } catch ( e ) { B.errorToast( e ); } };
				} } );
				if ( c.user_id === me || B.can( 'bxc_tasks_delete' ) ) tools.push( { label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( await B.confirm( { title: 'Eliminar comentario', confirmLabel: 'Eliminar', danger: true } ) ) render( await api( 'tasks/comments/' + c.id, { method: 'DELETE' } ) ); } } );
				list.appendChild( h( 'div', { class: 'bxt-comment' + ( c.kind === 'progress' ? ' bxt-comment--progress' : '' ) },
					avatar( c.user_id ) || h( 'span', { class: 'bxt-av' }, c.user.slice( 0, 1 ) ),
					h( 'div', null,
						h( 'div', { class: 'bxc-row bxc-between', style: { flexWrap: 'nowrap' } }, h( 'div', { class: 'bxc-small' }, h( 'strong', null, c.user ), ' · ', h( 'span', { class: 'bxc-muted' }, fmt.datetime( c.created_at ) + ( c.edited ? ' (editado)' : '' ) ), c.kind === 'progress' ? h( 'span', { class: 'bxc-badge bxc-badge--success', style: { marginLeft: '6px' } }, 'Avance ' + c.progress + '%' ) : null ), tools.length ? B.dropdown( { items: tools, ariaLabel: 'Acciones del comentario' } ) : null ),
						c.body ? bodyEl : null )
				) );
			} );
		};
		const ta = h( 'textarea', { class: 'bxc-textarea', rows: 3, placeholder: 'Escriba un comentario… (use @usuario para mencionar)', 'aria-label': 'Nuevo comentario' } );
		const send = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Comentar' );
		const prog = h( 'input', { class: 'bxc-input', type: 'number', min: 0, max: 100, step: 5, value: t.progress, style: { width: '90px' }, 'aria-label': 'Porcentaje de avance' } );
		const sendProg = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, 'Registrar avance' );
		send.onclick = () => B.withLoading( send, async () => { try { render( await api( 'tasks/items/' + t.id + '/comments', { method: 'POST', body: { body: ta.value } } ) ); ta.value = ''; } catch ( e ) { B.errorToast( e ); } } );
		sendProg.onclick = () => B.withLoading( sendProg, async () => { try { await api( 'tasks/items/' + t.id + '/comments', { method: 'POST', body: { body: ta.value, kind: 'progress', progress: Number( prog.value ) } } ); B.navigate( 'tasks/' + t.id, { replace: true } ); } catch ( e ) { B.errorToast( e ); } } );
		add( card, list, h( 'hr', { class: 'bxc-divider' } ), h( 'div', { class: 'bxc-stack' }, ta, h( 'div', { class: 'bxc-row bxc-between' }, h( 'div', { class: 'bxc-row', style: { gap: '8px' } }, prog, h( 'span', { class: 'bxc-small bxc-muted' }, '%' ), sendProg ), send ) ) );
		render( [] );
		api( 'tasks/items/' + t.id + '/comments' ).then( render ).catch( B.errorToast );
		return card;
	}
}( window.BXC ) );
