/* BXC ASSETS — biblioteca central de recursos */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const KIND_ICON = { image: 'image', photo: 'image', logo: 'image', graphic: 'palette', pdf: 'file', office: 'file', video: 'video', audio: 'play', zip: 'archive', template: 'code', download: 'download', other: 'file' };
	// Node.append() convierte null en texto "null": filtrar hijos vacíos.
	const add = ( el, ...kids ) => { kids.flat( Infinity ).forEach( ( k ) => k !== null && k !== undefined && k !== false && el.append( k ) ); return el; };
	const canEdit = () => B.can( 'bxc_assets_edit' );
	const canDelete = () => B.can( 'bxc_assets_delete' );

	/* ------------------------------------------------------------ Datos compartidos */
	const store = {
		folders: [], collections: [], categories: [], stats: null,
		async load() {
			const [ f, c, k, s ] = await Promise.all( [ api( 'assets/folders' ), api( 'assets/collections' ), api( 'assets/categories' ), api( 'assets/stats' ) ] );
			Object.assign( this, { folders: f, collections: c, categories: k, stats: s } );
			return this;
		},
		folderPath( id ) {
			const out = [];
			let cur = this.folders.find( ( x ) => x.id === id );
			while ( cur ) { out.unshift( cur ); cur = this.folders.find( ( x ) => x.id === cur.parent ); }
			return out;
		},
		folderOptions( empty = '— Raíz —' ) {
			const opts = [ { value: 0, label: empty } ];
			const walk = ( parent, depth ) => this.folders.filter( ( f ) => f.parent === parent ).forEach( ( f ) => { opts.push( { value: f.id, label: '  '.repeat( depth ) + ( depth ? '└ ' : '' ) + f.name } ); walk( f.id, depth + 1 ); } );
			walk( 0, 0 );
			return opts;
		},
	};

	function thumb( a, size ) {
		const box = h( 'div', { class: 'bxa-thumb' } );
		const src = a.thumb_url || ( a.visual && a.ext !== 'svg' ? '' : '' );
		if ( src ) box.appendChild( h( 'img', { src, alt: '', loading: 'lazy', decoding: 'async' } ) );
		else box.appendChild( h( 'div', { style: { textAlign: 'center' } }, icon( KIND_ICON[ a.kind ] || 'file', size || 36 ), h( 'div', { class: 'bxc-small bxc-mono', style: { marginTop: '4px' } }, ( a.ext || '' ).toUpperCase() ) ) );
		return box;
	}

	/* ------------------------------------------------------------ Carga de archivos */
	async function uploadFiles( files, ctx, list ) {
		const arr = Array.from( files );
		const max = store.stats ? store.stats.max_upload : 0;
		const allowed = store.stats ? store.stats.allowed_ext : null;
		const rows = [];
		let ok = 0;
		for ( const f of arr ) {
			const bar = h( 'progress', { class: 'bxc-progress', max: 1, value: 0, 'aria-label': 'Progreso ' + f.name } );
			const st = h( 'span', { class: 'bxc-small bxc-muted' } );
			const row = h( 'div', { class: 'bxa-upload-row' }, h( 'div', { class: 'bxc-truncate' }, f.name, ' ', st ), bar );
			list.appendChild( row );
			rows.push( row );
			const ext = ( f.name.split( '.' ).pop() || '' ).toLowerCase();
			if ( allowed && ! allowed.includes( ext ) ) { st.textContent = '· Tipo no permitido'; st.style.color = 'var(--bxc-critical)'; continue; }
			if ( max && f.size > max ) { st.textContent = '· Supera ' + fmt.bytes( max ); st.style.color = 'var(--bxc-critical)'; continue; }
			const fd = new FormData();
			fd.append( 'files[]', f );
			Object.entries( ctx || {} ).forEach( ( [ k, v ] ) => v !== undefined && v !== null && v !== '' && fd.append( k, v ) );
			try {
				const res = await B.upload( 'assets/upload', fd, ( p ) => { bar.value = p; } );
				bar.value = 1;
				ok += res.created.length;
				st.textContent = res.errors.length ? '· ' + res.errors[ 0 ].message : '· Listo';
				st.style.color = res.errors.length ? 'var(--bxc-critical)' : 'var(--bxc-success)';
			} catch ( e ) {
				st.textContent = '· ' + ( ( e.data && e.data.errors && e.data.errors[ 0 ] && e.data.errors[ 0 ].message ) || e.message );
				st.style.color = 'var(--bxc-critical)';
			}
		}
		if ( ok ) B.toast( ok === 1 ? '1 recurso agregado.' : ok + ' recursos agregados.', 'success' );
		setTimeout( () => rows.forEach( ( r ) => r.querySelector( 'span' ).textContent.includes( 'Listo' ) && r.remove() ), 4000 );
		return ok;
	}

	/* ------------------------------------------------------------ Biblioteca */
	B.registerView( 'assets', {
		title: 'Recursos',
		async render( ctx ) {
			const el = ctx.el;
			const state = { page: 1, search: '', kind: '', folder_id: 0, collection_id: 0, category_id: 0, client_id: '', campaign_id: '', orderby: 'date', order: 'desc', include_archived: false, status: '', view: ( () => { try { return localStorage.getItem( 'bxa-view' ) || 'grid'; } catch ( e ) { return 'grid'; } } )() };
			const selected = new Set();
			await store.load();

			const head = B.pageHead( { title: 'Recursos', subtitle: 'Biblioteca central de imágenes, documentos y archivos de la agencia.', actions: canEdit() ? [ h( 'button', { class: 'bxc-btn', type: 'button', onclick: () => { zoneWrap.hidden = ! zoneWrap.hidden; if ( ! zoneWrap.hidden ) zone.focus(); } }, icon( 'upload', 16 ), 'Subir archivos' ) ] : null } );
			const uploads = h( 'div', { class: 'bxa-uploads', 'aria-live': 'polite' } );
			const zone = B.dropzone( { onFiles: async ( files ) => { const n = await uploadFiles( files, { folder_id: state.folder_id || '', collection_id: state.collection_id || '', category_id: state.category_id || '', client_id: state.client_id, campaign_id: state.campaign_id }, uploads ); if ( n ) { await store.load(); renderSide(); load(); } } } );
			const zoneWrap = h( 'div', { class: 'bxc-card', hidden: true, style: { marginBottom: '16px' } }, zone, h( 'p', { class: 'bxc-help', style: { margin: '8px 0 0' } }, 'Se guardan en la carpeta, colección y categoría seleccionadas. Máximo por archivo: ', fmt.bytes( store.stats.max_upload ), '. Imágenes JPG/PNG/GIF/WebP quedan disponibles por URL pública para su uso en emailings y tarjetas; el resto es privado.' ), uploads );

			// Arrastrar archivos sobre la biblioteca abre la zona de carga.
			el.addEventListener( 'dragenter', ( e ) => { if ( canEdit() && e.dataTransfer && Array.from( e.dataTransfer.types ).includes( 'Files' ) ) zoneWrap.hidden = false; } );

			const side = h( 'aside', { class: 'bxa-side', 'aria-label': 'Organización' } );
			const main = h( 'div', { style: { minWidth: 0 } } );
			add( el, head, zoneWrap, h( 'div', { class: 'bxa-layout' }, side, main ) );

			/* Barra lateral: tipos, carpetas, colecciones, categorías */
			function navItem( { label, count, active, onClick, iconName, menu, depth = 0 } ) {
				return h( 'li', { class: active ? 'is-active' : '' },
					h( 'button', { class: 'bxa-nav__btn', type: 'button', onclick: onClick, style: { paddingLeft: ( 8 + depth * 14 ) + 'px' }, 'aria-current': active ? 'true' : null }, icon( iconName, 16 ), h( 'span', { class: 'bxa-nav__name' }, label ), count !== undefined ? h( 'span', { class: 'bxa-nav__count' }, String( count ) ) : null ),
					menu || null );
			}
			function termMenu( tax, t ) {
				if ( ! canEdit() ) return null;
				return B.dropdown( { ariaLabel: 'Acciones de ' + t.name, iconName: 'menu', items: [
					{ label: 'Renombrar', icon: 'edit', onClick: () => termDialog( tax, t ) },
					tax === 'folders' ? { label: 'Nueva subcarpeta', icon: 'plus', onClick: () => termDialog( tax, null, t.id ) } : null,
					tax === 'folders' ? { label: 'Mover a…', icon: 'folder', onClick: () => moveFolderDialog( t ) } : null,
					'sep',
					{ label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => {
						const msg = tax === 'folders' ? 'Los recursos y subcarpetas pasarán a la carpeta superior. No se elimina ningún archivo.' : 'Los recursos se conservan; solo se quita esta clasificación.';
						if ( ! await B.confirm( { title: 'Eliminar "' + t.name + '"', message: msg, confirmLabel: 'Eliminar', danger: true } ) ) return;
						try { await api( 'assets/' + tax + '/' + t.id, { method: 'DELETE' } ); B.toast( 'Eliminado.', 'success' ); resetFilter(); await store.load(); renderSide(); load(); } catch ( e ) { B.errorToast( e ); }
					} },
				] } );
			}
			function resetFilter() { Object.assign( state, { folder_id: 0, collection_id: 0, category_id: 0, kind: '', page: 1 } ); }
			function pick( patch ) { resetFilter(); Object.assign( state, patch ); selected.clear(); renderSide(); load(); }
			function groupHead( title, tax ) {
				return h( 'h3', null, title, canEdit() && tax ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', type: 'button', 'aria-label': 'Crear en ' + title, 'data-bxc-tooltip': 'Crear', onclick: () => termDialog( tax, null, tax === 'folders' ? state.folder_id : 0 ) }, icon( 'plus', 14 ) ) : null );
			}
			function renderSide() {
				B.clear( side );
				const s = store.stats;
				const noFilter = ! state.folder_id && ! state.collection_id && ! state.category_id && ! state.kind;
				const types = h( 'ul', { class: 'bxa-nav' },
					navItem( { label: 'Todos los recursos', count: s.active, active: noFilter && ! state.status, iconName: 'grid', onClick: () => pick( { status: '' } ) } ),
					s.kinds.filter( ( k ) => k.count ).map( ( k ) => navItem( { label: k.label, count: k.count, active: state.kind === k.kind, iconName: KIND_ICON[ k.kind ], onClick: () => pick( { kind: k.kind, status: '' } ) } ) ),
					navItem( { label: 'Archivados', count: s.archived, active: state.status === 'archived', iconName: 'archive', onClick: () => pick( { status: 'archived' } ) } )
				);
				const tree = h( 'ul', { class: 'bxa-nav' } );
				const walk = ( parent, depth ) => store.folders.filter( ( f ) => f.parent === parent ).forEach( ( f ) => { tree.appendChild( navItem( { label: f.name, count: f.count, depth, active: state.folder_id === f.id, iconName: 'folder', onClick: () => pick( { folder_id: f.id, status: '' } ), menu: termMenu( 'folders', f ) } ) ); walk( f.id, depth + 1 ); } );
				walk( 0, 0 );
				const flat = ( tax, list, key, ic ) => list.length ? h( 'ul', { class: 'bxa-nav' }, list.map( ( t ) => navItem( { label: t.name, count: t.count, active: state[ key ] === t.id, iconName: ic, onClick: () => pick( { [ key ]: t.id, status: '' } ), menu: termMenu( tax, t ) } ) ) ) : h( 'p', { class: 'bxc-small bxc-muted', style: { margin: '0 8px' } }, 'Sin elementos.' );
				add( side,
					h( 'div', { class: 'bxa-side__group' }, groupHead( 'Biblioteca' ), types ),
					h( 'div', { class: 'bxa-side__group' }, groupHead( 'Carpetas', 'folders' ), store.folders.length ? tree : h( 'p', { class: 'bxc-small bxc-muted', style: { margin: '0 8px' } }, 'Sin carpetas.' ) ),
					h( 'div', { class: 'bxa-side__group' }, groupHead( 'Colecciones', 'collections' ), flat( 'collections', store.collections, 'collection_id', 'layers' ) ),
					h( 'div', { class: 'bxa-side__group' }, groupHead( 'Categorías', 'categories' ), flat( 'categories', store.categories, 'category_id', 'tag' ) ),
					h( 'p', { class: 'bxc-small bxc-muted', style: { margin: '0 8px' } }, 'Espacio usado: ', fmt.bytes( s.bytes ) )
				);
			}
			function termDialog( tax, term, parent = 0 ) {
				const labels = { folders: 'carpeta', collections: 'colección', categories: 'categoría' };
				const name = h( 'input', { class: 'bxc-input', value: term ? term.name : '', required: true, maxlength: 100, 'aria-label': 'Nombre' } );
				const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, term ? 'Guardar' : 'Crear' );
				const where = ! term && tax === 'folders' && parent ? h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Dentro de: ' + store.folderPath( parent ).map( ( x ) => x.name ).join( ' / ' ) ) : null;
				const m = B.modal( { title: ( term ? 'Renombrar ' : 'Nueva ' ) + labels[ tax ], body: h( 'div', { class: 'bxc-stack' }, h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Nombre' ), name ), where ), actions: [ ok ] } );
				setTimeout( () => name.focus(), 30 );
				const submit = () => B.withLoading( ok, async () => {
					if ( ! name.value.trim() ) return;
					try {
						await api( 'assets/' + tax + ( term ? '/' + term.id : '' ), { method: term ? 'PUT' : 'POST', body: { name: name.value.trim(), parent } } );
						m.close(); await store.load(); renderSide();
					} catch ( e ) { B.errorToast( e ); }
				} );
				ok.onclick = submit;
				name.addEventListener( 'keydown', ( e ) => e.key === 'Enter' && submit() );
			}
			function moveFolderDialog( t ) {
				const sel = h( 'select', { class: 'bxc-select', 'aria-label': 'Carpeta destino' }, store.folderOptions().filter( ( o ) => o.value !== t.id ).map( ( o ) => h( 'option', { value: o.value, selected: o.value === t.parent || null }, o.label ) ) );
				const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Mover' );
				const m = B.modal( { title: 'Mover "' + t.name + '"', body: sel, actions: [ ok ] } );
				ok.onclick = () => B.withLoading( ok, async () => { try { await api( 'assets/folders/' + t.id, { method: 'PUT', body: { parent: Number( sel.value ) } } ); m.close(); await store.load(); renderSide(); } catch ( e ) { B.errorToast( e ); } } );
			}

			/* Barra de herramientas */
			const search = h( 'input', { class: 'bxc-input', type: 'search', placeholder: 'Buscar por nombre, etiqueta, descripción o extensión…', 'aria-label': 'Buscar recursos' } );
			search.addEventListener( 'input', B.debounce( () => { state.search = search.value; state.page = 1; load(); }, 300 ) );
			const sort = h( 'select', { class: 'bxc-select', 'aria-label': 'Ordenar' },
				[ [ 'date:desc', 'Más recientes' ], [ 'date:asc', 'Más antiguos' ], [ 'title:asc', 'Nombre A–Z' ], [ 'title:desc', 'Nombre Z–A' ], [ 'modified:desc', 'Modificados recientemente' ] ].map( ( [ v, l ] ) => h( 'option', { value: v }, l ) ) );
			sort.onchange = () => { [ state.orderby, state.order ] = sort.value.split( ':' ); state.page = 1; load(); };
			const viewBtn = ( v, ic, label ) => h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', type: 'button', 'aria-label': label, 'aria-pressed': String( state.view === v ), 'data-bxc-tooltip': label, onclick: ( ev ) => { state.view = v; try { localStorage.setItem( 'bxa-view', v ); } catch ( e ) {} toolbar.querySelectorAll( '[aria-pressed]' ).forEach( ( b ) => b.setAttribute( 'aria-pressed', String( b === ev.currentTarget ) ) ); load(); } }, icon( ic, 16 ) );
			const clientSel = h( 'select', { class: 'bxc-select', 'aria-label': 'Cliente' }, h( 'option', { value: '' }, 'Todos los clientes' ) );
			api( 'clients/lookup', { query: { limit: 100 } } ).then( ( l ) => l.forEach( ( c ) => clientSel.appendChild( h( 'option', { value: c.id }, c.name ) ) ) ).catch( () => {} );
			clientSel.onchange = () => { state.client_id = clientSel.value; state.page = 1; load(); };
			const tools = [ search, clientSel ];
			if ( B.moduleActive( 'campaigns' ) ) {
				const campSel = h( 'select', { class: 'bxc-select', 'aria-label': 'Campaña' }, h( 'option', { value: '' }, 'Todas las campañas' ) );
				api( 'campaigns/items', { query: { per_page: 100, orderby: 'title', order: 'asc' } } ).then( ( r ) => r.items.forEach( ( c ) => campSel.appendChild( h( 'option', { value: c.id }, c.name ) ) ) ).catch( () => {} );
				campSel.onchange = () => { state.campaign_id = campSel.value; state.page = 1; load(); };
				tools.push( campSel );
			}
			const toolbar = h( 'div', { class: 'bxa-toolbar' }, tools, sort, h( 'div', { class: 'bxc-btn-group', role: 'group', 'aria-label': 'Vista' }, viewBtn( 'grid', 'grid', 'Cuadrícula' ), viewBtn( 'list', 'list', 'Lista' ) ) );
			const bulkBar = h( 'div', { class: 'bxa-bulk', hidden: true } );
			const results = h( 'div', { 'aria-live': 'polite' } );
			add( main, toolbar, bulkBar, results );

			function renderBulk() {
				bulkBar.hidden = ! selected.size;
				results.classList.toggle( 'bxa-has-sel', selected.size > 0 );
				if ( ! selected.size ) return;
				const ids = Array.from( selected );
				const run = async ( body, msg ) => { try { const r = await api( 'assets/bulk', { method: 'POST', body: Object.assign( { ids }, body ) } ); B.toast( msg.replace( '%d', r.updated ), r.errors.length ? 'warning' : 'success' ); selected.clear(); await store.load(); renderSide(); load(); } catch ( e ) { B.errorToast( e ); } };
				add( B.clear( bulkBar ),
					h( 'strong', null, selected.size + ' seleccionado(s)' ),
					canEdit() ? h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => {
						const sel = h( 'select', { class: 'bxc-select', 'aria-label': 'Carpeta destino' }, store.folderOptions().map( ( o ) => h( 'option', { value: o.value }, o.label ) ) );
						const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Mover' );
						const m = B.modal( { title: 'Mover a carpeta', body: sel, actions: [ ok ] } );
						ok.onclick = () => { m.close(); run( { action: 'move', folder_id: Number( sel.value ) }, '%d recurso(s) movidos.' ); };
					} }, icon( 'folder', 14 ), 'Mover' ) : null,
					canEdit() && store.collections.length ? h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => {
						const sel = h( 'select', { class: 'bxc-select', 'aria-label': 'Colección' }, store.collections.map( ( c ) => h( 'option', { value: c.id }, c.name ) ) );
						const ok = h( 'button', { class: 'bxc-btn', type: 'button' }, 'Agregar' );
						const m = B.modal( { title: 'Agregar a colección', body: sel, actions: [ ok ] } );
						ok.onclick = () => { m.close(); run( { action: 'collect', collection_id: Number( sel.value ) }, '%d recurso(s) agregados a la colección.' ); };
					} }, icon( 'layers', 14 ), 'A colección' ) : null,
					canEdit() && state.collection_id ? h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => run( { action: 'uncollect', collection_id: state.collection_id }, '%d recurso(s) quitados de la colección.' ) }, 'Quitar de colección' ) : null,
					canEdit() ? ( state.status === 'archived'
						? h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => run( { action: 'restore' }, '%d recurso(s) restaurados.' ) }, icon( 'refresh', 14 ), 'Restaurar' )
						: h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => run( { action: 'archive' }, '%d recurso(s) archivados.' ) }, icon( 'archive', 14 ), 'Archivar' ) ) : null,
					h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => { selected.clear(); load(); } }, 'Cancelar selección' )
				);
			}

			function toggleSel( a, card ) {
				selected.has( a.id ) ? selected.delete( a.id ) : selected.add( a.id );
				if ( card ) card.classList.toggle( 'is-selected', selected.has( a.id ) );
				renderBulk();
			}

			async function load() {
				results.setAttribute( 'aria-busy', 'true' );
				try {
					const q = { page: state.page, per_page: 40, search: state.search, kind: state.kind, folder_id: state.folder_id || '', collection_id: state.collection_id || '', category_id: state.category_id || '', client_id: state.client_id, campaign_id: state.campaign_id, orderby: state.orderby, order: state.order, status: state.status };
					const data = await api( 'assets/items', { query: q } );
					B.clear( results );
					const crumbs = state.folder_id ? store.folderPath( state.folder_id ) : [];
					if ( crumbs.length ) {
						results.appendChild( h( 'nav', { class: 'bxc-small', 'aria-label': 'Ruta de carpeta', style: { marginBottom: '10px' } }, h( 'a', { href: '#', onclick: ( e ) => { e.preventDefault(); pick( {} ); } }, 'Biblioteca' ), crumbs.map( ( c ) => [ ' / ', h( 'a', { href: '#', onclick: ( e ) => { e.preventDefault(); pick( { folder_id: c.id } ); } }, c.name ) ] ) ) );
					}
					if ( ! data.items.length ) {
						results.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-empty' }, icon( 'image', 40 ), h( 'h3', null, state.search ? 'Sin resultados' : 'No hay recursos aquí' ), h( 'p', null, state.search ? 'Pruebe con otros términos o filtros.' : 'Suba archivos arrastrándolos a esta página o con el botón "Subir archivos".' ) ) ) );
						renderBulk();
						return;
					}
					if ( state.view === 'list' ) {
						const table = h( 'table', { class: 'bxc-table' }, h( 'thead', null, h( 'tr', null, h( 'th', { style: { width: '36px' } }, h( 'span', { class: 'bxc-sr-only' }, 'Seleccionar' ) ), h( 'th', null, 'Recurso' ), h( 'th', null, 'Tipo' ), h( 'th', null, 'Peso' ), h( 'th', null, 'Dimensiones' ), h( 'th', null, 'Cliente' ), h( 'th', null, 'Agregado' ) ) ),
							h( 'tbody', null, data.items.map( ( a ) => h( 'tr', { class: 'bxc-row-link', onclick: ( e ) => e.target.type !== 'checkbox' && B.navigate( 'assets/' + a.id ) },
								h( 'td', null, h( 'input', { type: 'checkbox', checked: selected.has( a.id ) || null, 'aria-label': 'Seleccionar ' + a.name, onchange: () => toggleSel( a ) } ) ),
								h( 'td', null, h( 'div', { class: 'bxc-row', style: { flexWrap: 'nowrap' } }, h( 'div', { style: { width: '44px', flex: '0 0 44px', borderRadius: '6px', overflow: 'hidden' } }, thumb( a, 20 ) ), h( 'div', { style: { minWidth: 0 } }, h( 'div', { class: 'bxc-truncate', style: { fontWeight: 600 } }, a.name ), h( 'div', { class: 'bxc-small bxc-muted bxc-mono' }, a.filename ) ) ) ),
								h( 'td', null, a.kind_label ), h( 'td', null, fmt.bytes( a.size ) ), h( 'td', null, a.width ? a.width + '×' + a.height : '—' ), h( 'td', null, a.client_name || '—' ), h( 'td', null, fmt.date( a.created_at ) )
							) ) ) );
						results.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush bxc-table-wrap' }, table ) );
					} else {
						results.appendChild( h( 'div', { class: 'bxa-grid' }, data.items.map( ( a ) => {
							const card = h( 'div', { class: 'bxa-card' + ( selected.has( a.id ) ? ' is-selected' : '' ), tabindex: 0, role: 'link', 'aria-label': a.name } );
							const chk = h( 'button', { class: 'bxa-check', type: 'button', 'aria-label': 'Seleccionar ' + a.name, 'aria-pressed': String( selected.has( a.id ) ), onclick: ( e ) => { e.stopPropagation(); toggleSel( a, card ); chk.setAttribute( 'aria-pressed', String( selected.has( a.id ) ) ); } }, icon( 'check', 14 ) );
							add( card, thumb( a ), chk, a.status === 'archived' ? h( 'span', { class: 'bxc-badge bxa-badge-arch' }, 'Archivado' ) : null,
								h( 'div', { class: 'bxa-card__body' }, h( 'div', { class: 'bxa-card__name', title: a.name }, a.name ), h( 'div', { class: 'bxa-card__meta' }, h( 'span', null, ( a.ext || '' ).toUpperCase() + ' · ' + fmt.bytes( a.size ) ), h( 'span', null, a.width ? a.width + '×' + a.height : '' ) ) ) );
							card.addEventListener( 'click', ( e ) => ( e.shiftKey || selected.size ) ? toggleSel( a, card ) : B.navigate( 'assets/' + a.id ) );
							card.addEventListener( 'keydown', ( e ) => { if ( e.key === 'Enter' ) B.navigate( 'assets/' + a.id ); if ( e.key === ' ' ) { e.preventDefault(); toggleSel( a, card ); } } );
							return card;
						} ) ) );
					}
					if ( data.total_pages > 1 ) results.appendChild( h( 'div', { class: 'bxc-card bxc-card--flush', style: { marginTop: '12px' } }, B.pagination( { page: data.page, totalPages: data.total_pages, total: data.total, onPage: ( p ) => { state.page = p; load(); main.scrollIntoView( { block: 'start' } ); } } ) ) );
					else results.appendChild( h( 'p', { class: 'bxc-small bxc-muted' }, data.total + ( data.total === 1 ? ' recurso' : ' recursos' ) ) );
					renderBulk();
				} catch ( e ) {
					B.clear( results ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
				} finally {
					results.removeAttribute( 'aria-busy' );
				}
			}
			renderSide();
			load();
		},
	} );

	/* ------------------------------------------------------------ Ficha del recurso */
	B.registerView( 'assets/:id', {
		title: 'Recurso',
		async render( ctx ) {
			const el = ctx.el;
			const [ a ] = await Promise.all( [ api( 'assets/items/' + ctx.params.id ), store.load() ] );
			ctx.setTitle( a.name );
			const reload = () => B.navigate( 'assets/' + a.id, { replace: true } );

			const actions = [ h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: a.download, download: '' }, icon( 'download', 16 ), 'Descargar' ) ];
			if ( a.shared && a.url ) actions.push( h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => B.copy( a.url, 'URL pública copiada.' ) }, icon( 'copy', 16 ), 'Copiar URL' ) );
			actions.push( ...B.renderRecordActions( 'assets', a ) );
			const more = [];
			if ( canEdit() ) {
				more.push( { label: 'Duplicar referencia', icon: 'copy', onClick: async () => { try { const r = await api( 'assets/items/' + a.id + '/duplicate', { method: 'POST' } ); B.toast( 'Referencia duplicada (mismo archivo).', 'success' ); B.navigate( 'assets/' + r.id ); } catch ( e ) { B.errorToast( e ); } } } );
				more.push( a.status === 'archived'
					? { label: 'Restaurar', icon: 'refresh', onClick: async () => { await api( 'assets/items/' + a.id, { method: 'PUT', body: { status: 'active' } } ); reload(); } }
					: { label: 'Archivar', icon: 'archive', onClick: async () => { await api( 'assets/items/' + a.id, { method: 'PUT', body: { status: 'archived' } } ); B.toast( 'Recurso archivado.', 'success' ); reload(); } } );
			}
			if ( canDelete() ) {
				more.push( 'sep', { label: 'Eliminar', icon: 'trash', danger: true, onClick: () => deleteAsset( a ) } );
			}
			if ( more.length ) actions.push( B.dropdown( { iconName: 'menu', ariaLabel: 'Más acciones', items: more, btnClass: 'bxc-btn bxc-btn--secondary bxc-btn--icon' } ) );
			const folderCrumbs = a.folder_id ? store.folderPath( a.folder_id ).map( ( f ) => ( { label: f.name, route: 'assets' } ) ) : [];
			el.appendChild( B.pageHead( { title: a.name, subtitle: a.kind_label + ' · ' + ( a.ext || '' ).toUpperCase() + ' · ' + fmt.bytes( a.size ) + ( a.status === 'archived' ? ' · Archivado' : '' ), breadcrumb: [ { label: 'Recursos', route: 'assets' } ].concat( folderCrumbs, [ { label: a.name } ] ), actions } ) );

			// Vista previa: nunca se carga el original en galerías; aquí sí, por ser la ficha.
			const prev = h( 'div', { class: 'bxa-preview' } );
			if ( a.visual && a.ext !== 'svg' ) prev.appendChild( h( 'img', { src: a.url || a.thumb_url, alt: a.name } ) );
			else if ( a.ext === 'svg' ) prev.appendChild( h( 'img', { src: a.url, alt: a.name, style: { maxHeight: '50vh' } } ) );
			else if ( a.kind === 'video' ) prev.appendChild( h( 'video', { src: a.url, controls: true, preload: 'metadata' } ) );
			else if ( a.kind === 'audio' ) prev.appendChild( h( 'audio', { src: a.url, controls: true, preload: 'none' } ) );
			else if ( a.kind === 'pdf' ) prev.appendChild( h( 'iframe', { src: a.url, title: 'Vista previa PDF', sandbox: '' } ) );
			else prev.appendChild( h( 'div', { class: 'bxc-empty' }, icon( KIND_ICON[ a.kind ] || 'file', 48 ), h( 'p', null, 'Vista previa no disponible para este formato.' ) ) );

			const info = h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Información' ) ),
				h( 'dl', { class: 'bxc-dl' },
					h( 'dt', null, 'Archivo' ), h( 'dd', { class: 'bxc-mono' }, a.filename || '—' ),
					h( 'dt', null, 'Tipo MIME' ), h( 'dd', { class: 'bxc-mono' }, a.mime ),
					h( 'dt', null, 'Peso' ), h( 'dd', null, fmt.bytes( a.size ) ),
					h( 'dt', null, 'Dimensiones' ), h( 'dd', null, a.width ? a.width + ' × ' + a.height + ' px' : '—' ),
					h( 'dt', null, 'Incorporado' ), h( 'dd', null, fmt.datetime( a.created_at ) ),
					h( 'dt', null, 'Responsable' ), h( 'dd', { 'data-owner': a.owner_id }, '—' ),
					h( 'dt', null, 'Cliente' ), h( 'dd', null, a.client_id ? h( 'a', { href: B.routeHref( 'clients/' + a.client_id ), 'data-route': 'clients/' + a.client_id }, a.client_name ) : '—' ),
					B.moduleActive( 'campaigns' ) ? [ h( 'dt', null, 'Campaña' ), h( 'dd', null, a.campaign_id ? h( 'a', { href: B.routeHref( 'campaigns/' + a.campaign_id ), 'data-route': 'campaigns/' + a.campaign_id }, a.campaign_name ) : '—' ) ] : null,
					h( 'dt', null, 'Acceso' ), h( 'dd', null, a.shared ? h( 'span', { class: 'bxc-badge bxc-badge--info' }, 'URL pública' ) : h( 'span', { class: 'bxc-badge' }, 'Privado (requiere sesión)' ) )
				) );
			B.team().then( ( t ) => { const u = t.find( ( x ) => x.id === a.owner_id ); const dd = info.querySelector( '[data-owner]' ); if ( dd && u ) dd.textContent = u.name; } ).catch( () => {} );
			el.appendChild( h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } }, h( 'div', { class: 'bxc-card' }, prev ), info ) );

			el.appendChild( B.tabs( [
				{ id: 'edit', label: 'Datos y organización', icon: 'edit', render: ( p ) => p.appendChild( canEdit() ? editForm( a, reload ) : h( 'p', { class: 'bxc-muted' }, 'Solo lectura.' ) ) },
				{ id: 'usage', label: 'Dónde se usa', icon: 'link', render: ( p ) => renderUsage( p, a ) },
				{ id: 'history', label: 'Historial', icon: 'clock', render: ( p ) => p.appendChild( B.historyList( 'assets', a.id ) ) },
			] ) );
			el.lastChild.style.marginTop = '20px';
		},
	} );

	function editForm( a, after ) {
		const err = h( 'div' );
		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, 'Guardar cambios' );
		const colSel = h( 'select', { class: 'bxc-select', name: 'collection_ids', multiple: true, size: Math.min( 6, Math.max( 3, store.collections.length ) ) }, store.collections.map( ( c ) => h( 'option', { value: c.id, selected: a.collection_ids.includes( c.id ) || null }, c.name ) ) );
		const kinds = { image: 'Imagen', photo: 'Fotografía', logo: 'Logotipo', pdf: 'Documento PDF', office: 'Documento Office', video: 'Video', audio: 'Audio', zip: 'Archivo ZIP', graphic: 'Archivo gráfico', template: 'Plantilla', download: 'Recurso descargable', other: 'Otro' };
		const f = h( 'form', { class: 'bxc-card bxc-stack', novalidate: true }, err,
			h( 'div', { class: 'bxc-form-grid' },
				B.field( { label: 'Nombre', name: 'name', value: a.name, required: true } ),
				B.field( { label: 'Tipo de recurso', name: 'kind', type: 'select', value: a.kind, options: Object.entries( kinds ).map( ( [ value, label ] ) => ( { value, label } ) ) } ),
				B.field( { label: 'Descripción', name: 'description', type: 'textarea', value: a.description, span: true } ),
				B.field( { label: 'Carpeta', name: 'folder_id', type: 'select', value: a.folder_id, options: store.folderOptions() } ),
				B.field( { label: 'Categoría', name: 'category_id', type: 'select', value: a.category_id, options: [ { value: 0, label: '— Sin categoría —' } ].concat( store.categories.map( ( c ) => ( { value: c.id, label: c.name } ) ) ) } ),
				h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Colecciones' ), store.collections.length ? colSel : h( 'span', { class: 'bxc-help' }, 'Cree colecciones desde la biblioteca.' ), h( 'span', { class: 'bxc-help' }, 'Ctrl/Cmd + clic para seleccionar varias.' ) ),
				B.field( { label: 'Etiquetas', name: 'tags', value: a.tags.join( ', ' ), help: 'Separadas por coma.' } ),
				B.clientPicker( { value: a.client_id } ),
				B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: a.campaign_id, label: 'Campaña', emptyLabel: '— Sin campaña —' } ),
				B.field( { label: 'Proyecto', name: 'project', value: a.project } ),
				B.userPicker( { name: 'owner_id', value: a.owner_id } ),
				B.field( { label: 'Disponible por URL pública', name: 'shared', type: 'checkbox', value: a.shared, help: a.ext === 'svg' ? 'Los SVG no pueden publicarse por seguridad.' : 'Necesario para usar la imagen en emailings o tarjetas. Cualquiera con la URL podrá verla.', attrs: a.ext === 'svg' ? { disabled: true } : {} } )
			),
			h( 'div', { class: 'bxc-form-actions' }, save ) );
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			const d = B.formData( f );
			const body = { name: d.name, kind: d.kind, description: d.description, folder_id: Number( d.folder_id ) || 0, category_id: Number( d.category_id ) || 0, collection_ids: ( d.collection_ids || [] ).map( Number ), tags: d.tags, client_id: Number( d.client_id ) || 0, project: d.project, owner_id: Number( d.owner_id ) || 0, shared: !! d.shared };
			if ( d.campaign_id !== undefined ) body.campaign_id = Number( d.campaign_id ) || 0;
			B.withLoading( save, async () => {
				try { await api( 'assets/items/' + a.id, { method: 'PUT', body } ); B.toast( 'Recurso actualizado.', 'success' ); after(); }
				catch ( x ) { B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) ); }
			} );
		} );
		return f;
	}

	async function renderUsage( p, a ) {
		p.appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
		try {
			const u = await api( 'assets/items/' + a.id + '/usage' );
			B.clear( p );
			const card = h( 'div', { class: 'bxc-card' } );
			if ( ! u.usage.length ) card.appendChild( h( 'p', { class: 'bxc-muted', style: { margin: 0 } }, 'Este recurso no se utiliza en ninguna aplicación.' ) );
			else card.appendChild( h( 'table', { class: 'bxc-table' }, h( 'thead', null, h( 'tr', null, h( 'th', null, 'Aplicación' ), h( 'th', null, 'Registro' ), h( 'th', null, 'Desde' ) ) ), h( 'tbody', null, u.usage.map( ( x ) => h( 'tr', null, h( 'td', null, x.module_name ), h( 'td', null, x.route ? h( 'a', { href: B.routeHref( x.route ), 'data-route': x.route }, x.title ) : x.title ), h( 'td', null, fmt.date( x.created_at ) ) ) ) ) ) );
			if ( u.references.length ) add( card, h( 'hr', { class: 'bxc-divider' } ), h( 'div', { class: 'bxc-label' }, 'Otras referencias al mismo archivo' ), h( 'ul', null, u.references.map( ( r ) => h( 'li', null, h( 'a', { href: B.routeHref( r.route ), 'data-route': r.route }, r.name ) ) ) ) );
			p.appendChild( card );
		} catch ( e ) { B.clear( p ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, e.message ) ); }
	}

	async function deleteAsset( a ) {
		if ( ! await B.confirm( { title: 'Eliminar "' + a.name + '"', message: 'Se eliminará el recurso de la biblioteca. Si no hay otras referencias, también el archivo físico.', confirmLabel: 'Eliminar', danger: true } ) ) return;
		try {
			await api( 'assets/items/' + a.id, { method: 'DELETE' } );
		} catch ( e ) {
			if ( e.code !== 'bxc_asset_in_use' ) { B.errorToast( e ); return; }
			const list = ( e.data && e.data.data && e.data.data.usage ) || [];
			const body = h( 'div', { class: 'bxc-stack' }, h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), e.message ), h( 'ul', { style: { margin: 0 } }, list.slice( 0, 10 ).map( ( x ) => h( 'li', null, x.module_name + ': ' + x.title ) ) ) );
			const ok = await new Promise( ( res ) => {
				const yes = h( 'button', { class: 'bxc-btn bxc-btn--danger', type: 'button' }, 'Eliminar de todas formas' );
				const m = B.modal( { title: 'El recurso está en uso', body, actions: [ yes ], onClose: () => res( false ) } );
				yes.onclick = () => { res( true ); m.close(); };
			} );
			if ( ! ok ) return;
			try { await api( 'assets/items/' + a.id, { method: 'DELETE', query: { force: 1 } } ); } catch ( x ) { B.errorToast( x ); return; }
		}
		B.toast( 'Recurso eliminado.', 'success' );
		B.navigate( 'assets' );
	}

	/* ------------------------------------------------------------ Selector para otros módulos */
	B.setAssetPicker( ( opts = {} ) => new Promise( ( resolve ) => {
		let done = false;
		const st = { page: 1, search: '', kind: opts.kind || '' };
		const grid = h( 'div', { class: 'bxa-grid' } );
		const pager = h( 'div' );
		const search = h( 'input', { class: 'bxc-input', type: 'search', placeholder: 'Buscar recurso…', 'aria-label': 'Buscar recurso' } );
		const uploads = h( 'div', { class: 'bxa-uploads' } );
		const finish = ( a ) => {
			done = true;
			m.close();
			resolve( a ? { asset_id: a.id, id: a.id, name: a.name, url: a.url, thumb_url: a.thumb_url, width: a.width, height: a.height, mime: a.mime, ext: a.ext, shared: a.shared } : null );
		};
		async function choose( a ) {
			if ( opts.requirePublic && ! a.shared ) {
				if ( ! canEdit() ) { B.toast( 'El recurso es privado. Solicite que se publique.', 'warning' ); return; }
				if ( ! await B.confirm( { title: 'Publicar recurso', message: 'Para usarlo aquí, el archivo debe estar disponible por URL pública. ¿Publicarlo?', confirmLabel: 'Publicar' } ) ) return;
				try { a = await api( 'assets/items/' + a.id, { method: 'PUT', body: { shared: true } } ); } catch ( e ) { B.errorToast( e ); return; }
			}
			finish( a );
		}
		async function load() {
			try {
				const r = await api( 'assets/items', { query: { page: st.page, per_page: 24, search: st.search, kind: st.kind } } );
				B.clear( grid );
				if ( ! r.items.length ) grid.appendChild( h( 'p', { class: 'bxc-muted' }, 'Sin recursos. Suba uno con el botón superior.' ) );
				r.items.forEach( ( a ) => {
					const card = h( 'div', { class: 'bxa-card', tabindex: 0, role: 'button', 'aria-label': 'Elegir ' + a.name }, thumb( a, 28 ), h( 'div', { class: 'bxa-card__body' }, h( 'div', { class: 'bxa-card__name' }, a.name ), h( 'div', { class: 'bxa-card__meta' }, h( 'span', null, a.width ? a.width + '×' + a.height : ( a.ext || '' ).toUpperCase() ), a.shared ? icon( 'link', 12 ) : null ) ) );
					card.onclick = () => choose( a );
					card.onkeydown = ( e ) => e.key === 'Enter' && choose( a );
					grid.appendChild( card );
				} );
				B.clear( pager );
				if ( r.total_pages > 1 ) pager.appendChild( B.pagination( { page: r.page, totalPages: r.total_pages, total: r.total, onPage: ( p ) => { st.page = p; load(); } } ) );
			} catch ( e ) { B.errorToast( e ); }
		}
		search.addEventListener( 'input', B.debounce( () => { st.search = search.value; st.page = 1; load(); }, 300 ) );
		const tools = h( 'div', { class: 'bxa-toolbar' }, search );
		if ( canEdit() ) {
			const up = B.dropzone( { label: 'Subir', onFiles: async ( files ) => { if ( ! store.stats ) await store.load().catch( () => {} ); const n = await uploadFiles( files, { client_id: opts.clientId || '', campaign_id: opts.campaignId || '', shared: opts.requirePublic ? 1 : '' }, uploads ); if ( n ) { st.page = 1; st.search = ''; search.value = ''; load(); } } } );
			up.style.padding = '8px 14px';
			up.style.display = 'flex';
			up.style.gap = '8px';
			up.style.alignItems = 'center';
			up.querySelector( 'div' ).style.marginTop = '0';
			tools.appendChild( up );
		}
		const m = B.modal( { title: opts.title || 'Seleccionar recurso', size: 'lg', body: h( 'div', { class: 'bxa-picker' }, tools, uploads, grid, pager ), onClose: () => { if ( ! done ) resolve( null ); } } );
		load();
	} ) );

}( window.BXC ) );
