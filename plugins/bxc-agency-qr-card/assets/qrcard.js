/* BXC QR-CARD — tarjetas digitales */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const DESIGNS = { classic: 'Clásico', modern: 'Moderno', minimal: 'Minimalista', dark: 'Oscuro' };
	const NETWORKS = { linkedin: 'LinkedIn', instagram: 'Instagram', facebook: 'Facebook', x: 'X', tiktok: 'TikTok', youtube: 'YouTube', github: 'GitHub', whatsapp: 'WhatsApp', other: 'Otro' };
	const VSTATES = { valid: [ 'success', 'QR validado' ], warning: [ 'warning', 'Con advertencias' ], invalid: [ 'critical', 'QR no legible' ] };
	const canEdit = () => B.can( 'bxc_qrcard_edit' );
	const dl = ( id, q ) => B.restUrl( 'qrcard/items/' + id + '/download', q );

	/** Tarjeta con el mismo marcado que la página pública (card.css). */
	function cardEl( c, qrNode ) {
		const role = [ c.job_title, c.company ].filter( Boolean ).join( ' · ' );
		const addr = [ c.street, c.city, c.region, c.postal_code, c.country ].filter( Boolean ).join( ', ' );
		const initials = ( ( c.first_name || '' ).charAt( 0 ) + ( c.last_name || '' ).charAt( 0 ) ).toUpperCase();
		const li = ( k, v, href ) => v ? h( 'li', null, h( 'span', null, k ), href ? h( 'a', { href, tabindex: -1 }, v ) : h( 'span', null, v ) ) : null;
		const el = h( 'article', { class: 'bxk-card bxk-card--' + ( c.design || 'classic' ) },
			h( 'header', { class: 'bxk-card__band' }, c.logo_url ? h( 'img', { class: 'bxk-card__logo', src: c.logo_url, alt: '' } ) : null ),
			h( 'div', { class: 'bxk-card__id' },
				c.photo_url ? h( 'img', { class: 'bxk-card__photo', src: c.photo_url, alt: '' } ) : h( 'span', { class: 'bxk-card__photo bxk-card__initials', 'aria-hidden': 'true' }, initials || '?' ),
				h( 'h1', { class: 'bxk-card__name' }, [ c.first_name, c.last_name ].filter( Boolean ).join( ' ' ) || 'Nombre Apellido' ),
				role ? h( 'p', { class: 'bxk-card__role' }, role ) : null ),
			h( 'nav', { class: 'bxk-card__actions' },
				c.mobile || c.phone ? h( 'span', { class: 'bxk-act' }, 'Llamar' ) : null,
				c.email ? h( 'span', { class: 'bxk-act' }, 'Correo' ) : null,
				c.website ? h( 'span', { class: 'bxk-act' }, 'Sitio web' ) : null ),
			h( 'ul', { class: 'bxk-card__list' }, li( 'Móvil', c.mobile ), li( 'Teléfono', c.phone ), li( 'Correo', c.email ), li( 'Web', ( c.website || '' ).replace( /^https?:\/\/(www\.)?/, '' ).replace( /\/$/, '' ) ), li( 'Dirección', addr ) ),
			( c.socials || [] ).length ? h( 'div', { class: 'bxk-card__social' }, c.socials.map( ( s ) => h( 'span', { class: 'bxk-social' }, NETWORKS[ s.network ] || s.network ) ) ) : null,
			c.about ? h( 'p', { class: 'bxk-card__about', style: { whiteSpace: 'pre-wrap' } }, c.about ) : null,
			h( 'div', { class: 'bxk-card__qr' }, qrNode || h( 'div', { style: { width: '196px', height: '196px' } } ), h( 'small', null, 'Escanee para guardar el contacto (funciona sin conexión)' ) ),
			h( 'div', { class: 'bxk-card__cta' }, h( 'span', { class: 'bxk-btn bxk-btn--primary' }, 'Agregar a contactos' ) ) );
		el.style.setProperty( '--bxk-accent', c.accent || '#2563eb' );
		return el;
	}

	B.registerView( 'qrcard', {
		title: 'Tarjetas QR',
		render( ctx ) {
			ctx.el.appendChild( B.pageHead( { title: 'Tarjetas QR', subtitle: 'Tarjetas de presentación digitales: el QR guarda el contacto en la agenda, incluso sin conexión.', actions: canEdit() ? [ h( 'a', { class: 'bxc-btn', href: B.routeHref( 'qrcard/new' ), 'data-route': 'qrcard/new' }, icon( 'plus', 16 ), 'Nueva tarjeta' ) ] : null } ) );
			ctx.el.appendChild( B.dataList( {
				endpoint: 'qrcard/items', searchPlaceholder: 'Buscar por nombre, empresa o correo…',
				filters: [ { name: 'design', label: 'Todo diseño', options: Object.entries( DESIGNS ).map( ( [ value, label ] ) => ( { value, label } ) ) }, { name: 'status', label: 'Activas', options: [ { value: 'archived', label: 'Archivadas' } ] } ],
				columns: [
					{ key: 'avatar', label: '', render: ( c ) => c.photo_url ? h( 'img', { class: 'bxk-avatar', src: c.photo_url, alt: '' } ) : h( 'span', { class: 'bxk-avatar bxk-avatar--ph', style: { background: c.accent || '#2563eb' } }, ( c.first_name.charAt( 0 ) + ( c.last_name || '' ).charAt( 0 ) ).toUpperCase() ) },
					{ key: 'title', label: 'Nombre', sortable: true, render: ( c ) => h( 'div', null, h( 'a', { href: B.routeHref( c.route ), 'data-route': c.route, style: { fontWeight: 600 } }, c.name ), h( 'div', { class: 'bxc-small bxc-muted' }, [ c.job_title, c.company ].filter( Boolean ).join( ' · ' ) || '—' ) ) },
					{ key: 'email', label: 'Correo', render: ( c ) => c.email || '—' },
					{ key: 'design', label: 'Diseño', render: ( c ) => c.design_label },
					{ key: 'validation', label: 'QR', render: ( c ) => B.statusBadge( ( c.validation && c.validation.state ) || 'invalid', VSTATES ) },
					{ key: 'public', label: 'Pública', render: ( c ) => c.public ? h( 'span', { class: 'bxc-badge bxc-badge--success' }, 'Sí' ) : h( 'span', { class: 'bxc-muted' }, 'No' ) },
				],
				onRow: ( c ) => B.navigate( c.route ),
				empty: { icon: 'user', title: 'Sin tarjetas', text: 'Cree una tarjeta digital con sus datos de contacto y compártala con un código QR.' },
			} ) );
		},
	} );

	function imagePicker( label, state, key ) {
		const box = h( 'div', { class: 'bxk-imgpick' } );
		const file = h( 'input', { type: 'file', accept: 'image/png,image/jpeg,image/webp,image/gif', hidden: true } );
		function render() {
			B.clear( box );
			box.append( state[ key + '_url' ] ? h( 'img', { src: state[ key + '_url' ], alt: '' } ) : h( 'span', { class: 'bxk-imgpick__ph' }, icon( key === 'photo' ? 'user' : 'image', 22 ) ) );
			const btns = h( 'div', { class: 'bxc-row', style: { gap: '6px', flexWrap: 'wrap' } } );
			if ( B.moduleActive( 'assets' ) ) btns.append( h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: async () => {
				const a = await B.pickAsset( { kind: 'visual', title: label } );
				if ( ! a ) return;
				if ( a.mime === 'image/svg+xml' ) { B.toast( 'Use una imagen PNG, JPG o WebP.', 'warning' ); return; }
				state[ key + '_asset_id' ] = a.asset_id; state[ key + '_media_id' ] = 0; state[ key + '_url' ] = a.thumb_url || a.url;
				render(); state.onChange();
			} }, icon( 'image', 14 ), 'Recursos' ) );
			btns.append( file, h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => file.click() }, icon( 'upload', 14 ), 'Subir' ) );
			if ( state[ key + '_url' ] ) btns.append( h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => { state[ key + '_asset_id' ] = 0; state[ key + '_media_id' ] = 0; state[ key + '_url' ] = ''; render(); state.onChange(); } }, 'Quitar' ) );
			box.append( h( 'div', { class: 'bxc-stack', style: { gap: '4px' } }, h( 'span', { class: 'bxc-label' }, label ), btns ) );
		}
		file.onchange = async () => {
			if ( ! file.files[ 0 ] ) return;
			const fd = new FormData();
			fd.append( 'file', file.files[ 0 ] );
			try {
				const r = await api( 'qrcard/image', { method: 'POST', body: fd } );
				state[ key + '_media_id' ] = r.media_id; state[ key + '_asset_id' ] = 0; state[ key + '_url' ] = r.thumb_url || r.url;
				render(); state.onChange();
			} catch ( e ) { B.errorToast( e ); }
			file.value = '';
		};
		render();
		return box;
	}

	function socialsEditor( list, onChange ) {
		const wrap = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		function render() {
			B.clear( wrap );
			list.forEach( ( s, i ) => {
				const net = h( 'select', { class: 'bxc-select', 'aria-label': 'Red social' }, Object.entries( NETWORKS ).map( ( [ v, l ] ) => h( 'option', { value: v, selected: v === s.network }, l ) ) );
				const url = h( 'input', { class: 'bxc-input', type: 'text', value: s.url || '', placeholder: s.network === 'whatsapp' ? '+56 9 1234 5678' : 'https://…', 'aria-label': 'Enlace' } );
				net.onchange = () => { s.network = net.value; onChange(); };
				url.oninput = () => { s.url = url.value; onChange(); };
				wrap.append( h( 'div', { class: 'bxk-social-row' }, net, url, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Quitar', onclick: () => { list.splice( i, 1 ); render(); onChange(); } }, icon( 'x', 14 ) ) ) );
			} );
			if ( list.length < 10 ) wrap.append( h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', style: { alignSelf: 'flex-start' }, onclick: () => { list.push( { network: 'linkedin', url: '' } ); render(); } }, icon( 'plus', 14 ), 'Agregar red social' ) );
		}
		render();
		return wrap;
	}

	async function form( ctx, c ) {
		const isNew = ! c;
		c = c || { first_name: '', last_name: '', job_title: '', company: '', phone: '', mobile: '', email: '', website: '', street: '', city: '', region: '', postal_code: '', country: '', socials: [], about: '', design: 'classic', accent: '#2563eb', qr_style: {}, qr_ecc: 'M', client_id: 0, campaign_id: 0, tags: [], notes: '' };
		const st = { photo_asset_id: c.photo_asset_id || 0, photo_media_id: c.photo_media_id || 0, photo_url: c.photo_url || '', logo_asset_id: c.logo_asset_id || 0, logo_media_id: c.logo_media_id || 0, logo_url: c.logo_url || '', onChange: () => refresh() };
		const socials = ( c.socials || [] ).map( ( s ) => Object.assign( {}, s ) );
		const qs = Object.assign( { fg: '#111827', bg: '#ffffff', module: 'square', eye_frame: 'square', eye_ball: 'square' }, c.qr_style || {} );
		const err = h( 'div' );
		const F = ( label, name, extra = {} ) => B.field( Object.assign( { label, name, value: c[ name ] }, extra ) );
		const fields = h( 'div', { class: 'bxc-stack' },
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Identidad' ) ),
				h( 'div', { class: 'bxc-form-grid' }, F( 'Nombre', 'first_name', { required: true } ), F( 'Apellido', 'last_name' ), F( 'Cargo', 'job_title' ), F( 'Empresa', 'company' ) ),
				h( 'div', { class: 'bxk-imgs' }, imagePicker( 'Fotografía', st, 'photo' ), imagePicker( 'Logotipo', st, 'logo' ) ) ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Contacto' ) ),
				h( 'div', { class: 'bxc-form-grid' }, F( 'Móvil', 'mobile', { type: 'tel', placeholder: '+56 9 1234 5678' } ), F( 'Teléfono', 'phone', { type: 'tel' } ), F( 'Correo electrónico', 'email', { type: 'email' } ), F( 'Sitio web', 'website', { type: 'url', placeholder: 'https://' } ),
					F( 'Dirección', 'street', { span: true } ), F( 'Ciudad', 'city' ), F( 'Región', 'region' ), F( 'Código postal', 'postal_code' ), F( 'País', 'country' ) ) ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Redes sociales e información adicional' ) ),
				socialsEditor( socials, () => refresh() ),
				h( 'div', { style: { marginTop: '12px' } }, F( 'Información adicional', 'about', { type: 'textarea', help: 'Se muestra en la página pública y se incluye en el archivo VCF. Máximo 600 caracteres.' } ) ) ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Diseño' ) ),
				h( 'div', { class: 'bxc-form-grid' },
					B.field( { label: 'Diseño de tarjeta', name: 'design', type: 'select', value: c.design, options: Object.entries( DESIGNS ).map( ( [ value, label ] ) => ( { value, label } ) ) } ),
					B.field( { label: 'Color de acento', name: 'accent', type: 'color', value: c.accent } ),
					B.field( { label: 'Módulos del QR', name: 'qr_module', type: 'select', value: qs.module, options: [ { value: 'square', label: 'Cuadrados' }, { value: 'rounded', label: 'Redondeados' }, { value: 'dots', label: 'Puntos' }, { value: 'classy', label: 'Clásico redondeado' } ] } ),
					B.field( { label: 'Esquinas del QR', name: 'qr_eye', type: 'select', value: qs.eye_frame, options: [ { value: 'square', label: 'Cuadradas' }, { value: 'rounded', label: 'Redondeadas' }, { value: 'circle', label: 'Circulares' } ] } ),
					B.field( { label: 'Color del QR', name: 'qr_fg', type: 'color', value: qs.fg } ),
					B.field( { label: 'Corrección de errores', name: 'qr_ecc', type: 'select', value: c.qr_ecc, options: [ { value: 'L', label: 'L · 7 % (código más simple)' }, { value: 'M', label: 'M · 15 %' }, { value: 'Q', label: 'Q · 25 %' }, { value: 'H', label: 'H · 30 %' } ] } ) ) ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Organización' ) ),
				h( 'div', { class: 'bxc-form-grid' }, B.clientPicker( { value: c.client_id } ), B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: c.campaign_id, label: 'Campaña (opcional)', emptyLabel: '— Sin campaña —' } ),
					B.field( { label: 'Etiquetas', name: 'tags', value: ( c.tags || [] ).join( ', ' ), help: 'Separadas por coma.' } ),
					B.field( { label: 'Notas internas', name: 'notes', type: 'textarea', value: c.notes, span: true, help: 'No se publican.' } ) ) ) );

		function body() {
			const d = B.formData( fields );
			return {
				first_name: d.first_name, last_name: d.last_name, job_title: d.job_title, company: d.company, mobile: d.mobile, phone: d.phone, email: d.email, website: d.website,
				street: d.street, city: d.city, region: d.region, postal_code: d.postal_code, country: d.country, about: d.about,
				socials: socials.filter( ( s ) => s.url ), design: d.design, accent: d.accent,
				qr_style: Object.assign( {}, qs, { module: d.qr_module, eye_frame: d.qr_eye, eye_ball: d.qr_eye === 'circle' ? 'circle' : d.qr_eye, fg: d.qr_fg } ), qr_ecc: d.qr_ecc,
				photo_asset_id: st.photo_asset_id, photo_media_id: st.photo_media_id, logo_asset_id: st.logo_asset_id, logo_media_id: st.logo_media_id,
				client_id: Number( d.client_id ) || 0, campaign_id: d.campaign_id !== undefined ? Number( d.campaign_id ) || 0 : c.campaign_id, tags: d.tags, notes: d.notes,
			};
		}

		const preview = h( 'div', { class: 'bxk-preview' } );
		const pinfo = h( 'div', { class: 'bxc-small', style: { marginTop: '10px' } } );
		let qrNode = null;
		let seq = 0;
		const renderCard = () => { const b = body(); B.clear( preview ).append( cardEl( Object.assign( {}, b, { photo_url: st.photo_url, logo_url: st.logo_url } ), qrNode ) ); };
		const loadQr = B.debounce( async () => {
			const my = ++seq;
			try {
				const r = await api( 'qrcard/preview', { method: 'POST', body: body() } );
				if ( my !== seq ) return;
				qrNode = h( 'div' );
				qrNode.innerHTML = r.svg; // SVG generado por el servidor.
				qrNode = qrNode.firstElementChild;
				B.clear( pinfo ).append( B.statusBadge( r.validation.state, VSTATES ), ' ', h( 'span', { class: 'bxc-muted' }, 'QR versión ' + r.validation.version + ' · ' + r.validation.modules + '×' + r.validation.modules + ' · ' + r.vcard.length + ' caracteres de vCard' ) );
				( r.validation.messages || [] ).forEach( ( m ) => pinfo.append( h( 'div', { class: 'bxc-muted' }, m ) ) );
			} catch ( e ) {
				if ( my !== seq ) return;
				qrNode = null;
				B.clear( pinfo ).append( h( 'span', { class: 'bxc-text-critical' }, e.message ) );
			}
			renderCard();
		}, 400 );
		const refresh = () => { renderCard(); loadQr(); };

		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, isNew ? 'Crear tarjeta' : 'Guardar cambios' );
		const f = h( 'form', { class: 'bxc-stack', novalidate: true }, err,
			h( 'div', { class: 'bxk-editor' }, fields, h( 'div', { class: 'bxk-side' }, h( 'div', { class: 'bxc-card' }, h( 'h2', { class: 'bxc-h3', style: { marginTop: 0 } }, 'Vista previa' ), preview, pinfo ) ) ),
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( isNew ? 'qrcard' : 'qrcard/' + c.id ), 'data-route': isNew ? 'qrcard' : 'qrcard/' + c.id }, 'Cancelar' ), save ) );
		f.addEventListener( 'input', ( e ) => { if ( e.target.name !== 'notes' && e.target.name !== 'tags' ) refresh(); } );
		f.addEventListener( 'change', () => refresh() );
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			B.withLoading( save, async () => {
				try {
					const r = await api( isNew ? 'qrcard/items' : 'qrcard/items/' + c.id, { method: isNew ? 'POST' : 'PUT', body: body() } );
					B.toast( 'Tarjeta guardada.', 'success' );
					B.navigate( r.route );
				} catch ( x ) { B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) ); err.scrollIntoView( { block: 'center' } ); }
			} );
		} );
		refresh();
		return f;
	}

	B.registerView( 'qrcard/new', { title: 'Nueva tarjeta', async render( ctx ) {
		ctx.el.append( B.pageHead( { title: 'Nueva tarjeta digital', breadcrumb: [ { label: 'Tarjetas QR', route: 'qrcard' }, { label: 'Nueva' } ] } ), await form( ctx, null ) );
	} } );
	B.registerView( 'qrcard/:id/edit', { title: 'Editar tarjeta', async render( ctx ) {
		const c = await api( 'qrcard/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + c.name, breadcrumb: [ { label: 'Tarjetas QR', route: 'qrcard' }, { label: c.name, route: c.route }, { label: 'Editar' } ] } ), await form( ctx, c ) );
	} } );

	B.registerView( 'qrcard/:id', { title: 'Tarjeta', async render( ctx ) {
		const el = ctx.el;
		let c = await api( 'qrcard/items/' + ctx.params.id );
		ctx.setTitle( c.name );
		const actions = [];
		if ( canEdit() ) actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'qrcard/' + c.id + '/edit' ), 'data-route': 'qrcard/' + c.id + '/edit' }, icon( 'edit', 16 ), 'Editar' ) );
		actions.push( ...B.renderRecordActions( 'qrcard', c ) );
		const more = [];
		if ( canEdit() ) {
			more.push( { label: 'Duplicar', icon: 'copy', onClick: async () => { try { const r = await api( 'qrcard/items/' + c.id + '/duplicate', { method: 'POST' } ); B.navigate( r.route ); } catch ( e ) { B.errorToast( e ); } } } );
			more.push( c.status === 'archived' ? { label: 'Restaurar', icon: 'refresh', onClick: async () => { await api( 'qrcard/items/' + c.id, { method: 'PUT', body: { status: 'active' } } ); B.navigate( c.route, { replace: true } ); } } : { label: 'Archivar', icon: 'archive', onClick: async () => { await api( 'qrcard/items/' + c.id, { method: 'PUT', body: { status: 'archived' } } ); B.navigate( c.route, { replace: true } ); } } );
		}
		if ( B.can( 'bxc_qrcard_delete' ) ) more.push( 'sep', { label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( ! await B.confirm( { title: 'Eliminar tarjeta', message: '"' + c.name + '" y su página pública se eliminarán definitivamente.', confirmLabel: 'Eliminar', danger: true } ) ) return; try { await api( 'qrcard/items/' + c.id, { method: 'DELETE' } ); B.navigate( 'qrcard' ); } catch ( e ) { B.errorToast( e ); } } } );
		if ( more.length ) actions.push( B.dropdown( { iconName: 'menu', ariaLabel: 'Más acciones', items: more, btnClass: 'bxc-btn bxc-btn--secondary bxc-btn--icon' } ) );
		el.appendChild( B.pageHead( { title: c.name, subtitle: [ c.job_title, c.company, c.status === 'archived' ? 'Archivada' : '' ].filter( Boolean ).join( ' · ' ), breadcrumb: [ { label: 'Tarjetas QR', route: 'qrcard' }, { label: c.name } ], actions } ) );

		const qrImg = h( 'img', { src: dl( c.id, { format: 'svg', v: c.updated_at } ), alt: 'Código QR con la vCard de ' + c.name } );
		const card = h( 'div', { class: 'bxk-preview' }, cardEl( c, qrImg ) );
		const v = c.validation || {};
		const share = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		const renderShare = ( rec ) => {
			B.clear( share );
			if ( ! rec.public_url ) return;
			const u = encodeURIComponent( rec.public_url );
			share.append( h( 'span', { class: 'bxc-label' }, 'Compartir' ), h( 'div', { class: 'bxc-btn-group', style: { flexWrap: 'wrap' } },
				h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => B.copy( rec.public_url ) }, icon( 'copy', 14 ), 'Copiar enlace' ),
				h( 'a', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', href: 'https://wa.me/?text=' + u, target: '_blank', rel: 'noopener noreferrer' }, 'WhatsApp' ),
				h( 'a', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', href: 'mailto:?subject=' + encodeURIComponent( c.name ) + '&body=' + u }, icon( 'mail', 14 ), 'Correo' ),
				h( 'a', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', href: 'https://www.linkedin.com/sharing/share-offsite/?url=' + u, target: '_blank', rel: 'noopener noreferrer' }, 'LinkedIn' ) ) );
		};
		renderShare( c );
		const side = h( 'div', { class: 'bxc-stack' },
			h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Descargas' ),
				h( 'div', { class: 'bxc-btn-group', style: { flexWrap: 'wrap' } },
					h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: dl( c.id, { format: 'svg', download: 1 } ) }, icon( 'download', 16 ), 'QR SVG' ),
					h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: dl( c.id, { format: 'png', download: 1 } ) }, icon( 'download', 16 ), 'QR PNG' ),
					h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: dl( c.id, { format: 'vcf' } ) }, icon( 'user', 16 ), 'VCF' ),
					h( 'a', { class: 'bxc-btn', href: B.restUrl( 'qrcard/items/' + c.id + '/zip' ) }, icon( 'download', 16 ), 'ZIP completo' ) ),
				h( 'div', { class: 'bxc-row', style: { gap: '8px', flexWrap: 'wrap' } }, B.statusBadge( v.state || 'invalid', VSTATES ), v.decoded ? h( 'span', { class: 'bxc-small' }, icon( 'check', 14 ), ' Lectura verificada' ) : null, h( 'span', { class: 'bxc-small bxc-muted' }, 'Versión ' + ( v.version || '—' ) + ' · corrección ' + c.qr_ecc ) ),
				( v.messages || [] ).filter( ( m ) => ! /coincide/.test( m ) ).length ? h( 'ul', { class: 'bxc-small', style: { margin: 0, paddingLeft: '18px' } }, v.messages.filter( ( m ) => ! /coincide/.test( m ) ).map( ( m ) => h( 'li', null, m ) ) ) : null,
				h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'El QR contiene la vCard completa: el teléfono ofrece guardar el contacto sin conexión. La foto se incluye solo en el archivo VCF.' ) ),
			canEdit() ? h( 'div', { class: 'bxc-card bxc-stack' }, B.publicLinkPanel( { base: 'qrcard', record: c, label: 'Página pública de presentación', onChange: ( rec ) => { c = rec; renderShare( rec ); } } ), share ) : null,
			h( 'div', { class: 'bxc-card' }, h( 'dl', { class: 'bxc-dl' },
				h( 'dt', null, 'Diseño' ), h( 'dd', null, c.design_label ),
				h( 'dt', null, 'Cliente' ), h( 'dd', null, c.client_name || '—' ),
				h( 'dt', null, 'Campaña' ), h( 'dd', null, c.campaign_name || '—' ),
				h( 'dt', null, 'Etiquetas' ), h( 'dd', null, c.tags.length ? c.tags.join( ', ' ) : '—' ),
				h( 'dt', null, 'Creada' ), h( 'dd', null, fmt.datetime( c.created_at ) ) ),
			c.notes ? [ h( 'hr', { class: 'bxc-divider' } ), h( 'p', { style: { whiteSpace: 'pre-wrap', margin: 0 } }, c.notes ) ] : null ) );
		el.appendChild( h( 'div', { class: 'bxk-detail' }, card, side ) );
		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Historial' ) ) );
		el.appendChild( B.historyList( 'qrcard', c.id ) );
	} } );
}( window.BXC ) );
