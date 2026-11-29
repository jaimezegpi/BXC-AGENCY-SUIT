/* BXC QR — generador de códigos QR */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const TYPES = { url: 'URL de destino', url_record: 'URL marcada existente', text: 'Texto', email: 'Correo electrónico', phone: 'Teléfono', sms: 'SMS', wifi: 'Red Wi-Fi' };
	const VSTATES = { valid: [ 'success', 'Validado' ], warning: [ 'warning', 'Con advertencias' ], invalid: [ 'critical', 'No legible' ] };
	const vBadge = ( s ) => B.statusBadge( s || 'invalid', VSTATES );
	const canEdit = () => B.can( 'bxc_qr_edit' );
	const add = ( el, ...kids ) => { kids.filter( ( k ) => k !== null && k !== undefined && k !== false ).forEach( ( k ) => el.append( k ) ); return el; };
	const imgUrl = ( id, q = {} ) => B.restUrl( 'qr/items/' + id + '/image', q );

	const DEFAULT_STYLE = { fg: '#111827', bg: '#ffffff', transparent: false, gradient: 'none', gradient_to: '#2563eb', gradient_angle: 45, module: 'square', eye_frame: 'square', eye_ball: 'square', eye_color: '', logo_asset_id: 0, logo_media_id: 0, logo_size: 0.2, margin: 4 };
	const PRESETS = [
		{ id: 'classic', label: 'Clásico', style: {} },
		{ id: 'colors', label: 'Colores', style: { fg: '#1d4ed8', eye_color: '#0f172a' } },
		{ id: 'gradient', label: 'Degradado', style: { fg: '#1e3a8a', gradient: 'linear', gradient_to: '#7c3aed', gradient_angle: 45 } },
		{ id: 'corners', label: 'Esquinas', style: { eye_frame: 'rounded', eye_ball: 'circle' } },
		{ id: 'modules', label: 'Módulos', style: { module: 'rounded', eye_frame: 'rounded', eye_ball: 'rounded' } },
		{ id: 'dots', label: 'Puntos', style: { module: 'dots', eye_frame: 'circle', eye_ball: 'circle' } },
	];

	// Preajuste para "Generar QR" desde otros módulos.
	let pending = null;
	B.registerRecordAction( ( module, record ) => {
		if ( ! canEdit() || ! [ 'url', 'campaigns' ].includes( module ) ) return null;
		return h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => {
			pending = module === 'url'
				? { name: 'QR · ' + record.name, content_type: 'url_record', url_id: record.id, client_id: record.client_id || 0, campaign_id: record.campaign_id || 0 }
				: { name: 'QR · ' + record.name, campaign_id: record.id, client_id: record.client_id || 0 };
			B.navigate( 'qr/new' );
		} }, icon( 'qr', 16 ), 'Generar QR' );
	} );

	B.registerView( 'qr', {
		title: 'Códigos QR',
		render( ctx ) {
			ctx.el.appendChild( B.pageHead( { title: 'Códigos QR', subtitle: 'Códigos QR con estilo propio, validados automáticamente y listos para imprimir o compartir.', actions: canEdit() ? [ h( 'a', { class: 'bxc-btn', href: B.routeHref( 'qr/new' ), 'data-route': 'qr/new' }, icon( 'plus', 16 ), 'Nuevo QR' ) ] : null } ) );
			ctx.el.appendChild( B.dataList( {
				endpoint: 'qr/items', searchPlaceholder: 'Buscar por nombre, destino o etiqueta…',
				filters: [
					{ name: 'validation', label: 'Toda validación', options: Object.entries( VSTATES ).map( ( [ value, [ , label ] ] ) => ( { value, label } ) ) },
					{ name: 'content_type', label: 'Todo contenido', options: Object.entries( TYPES ).map( ( [ value, label ] ) => ( { value, label } ) ) },
					{ name: 'status', label: 'Activos', options: [ { value: 'archived', label: 'Archivados' } ] },
				],
				columns: [
					{ key: 'thumb', label: '', render: ( q ) => h( 'img', { class: 'bxq-thumb', src: imgUrl( q.id, { size: 160, v: q.updated_at } ), alt: '', loading: 'lazy', width: 48, height: 48 } ) },
					{ key: 'title', label: 'Nombre', sortable: true, render: ( q ) => h( 'div', { style: { minWidth: 0 } }, h( 'a', { href: B.routeHref( q.route ), 'data-route': q.route, style: { fontWeight: 600 } }, q.name ), h( 'div', { class: 'bxc-small bxc-muted bxc-truncate', style: { maxWidth: '420px' } }, q.final_url || q.content_label ) ) },
					{ key: 'client_name', label: 'Cliente', render: ( q ) => q.client_name || '—' },
					{ key: 'validation', label: 'Validación', render: ( q ) => vBadge( q.validation && q.validation.state ) },
					{ key: 'date', label: 'Creado', sortable: true, render: ( q ) => fmt.date( q.created_at ) },
				],
				onRow: ( q ) => B.navigate( q.route ),
				empty: { icon: 'qr', title: 'Sin códigos QR', text: 'Cree un código QR para una URL, texto, contacto o red Wi-Fi.' },
			} ) );
		},
	} );

	function colorField( label, name, value, allowEmpty ) {
		const input = h( 'input', { type: 'color', class: 'bxq-color', name, value: value || '#111827', 'aria-label': label } );
		const wrap = h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ) );
		const row = h( 'div', { class: 'bxc-row', style: { gap: '8px' } }, input, h( 'code', { class: 'bxc-small' }, value || ( allowEmpty ? 'igual' : '' ) ) );
		input.addEventListener( 'input', () => { row.querySelector( 'code' ).textContent = input.value; input.dataset.set = '1'; } );
		if ( allowEmpty ) {
			input.dataset.set = value ? '1' : '';
			row.append( h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => { input.dataset.set = ''; row.querySelector( 'code' ).textContent = 'igual'; input.dispatchEvent( new Event( 'change', { bubbles: true } ) ); } }, 'Igual al color' ) );
		}
		wrap.append( row );
		wrap.read = () => ( allowEmpty && ! input.dataset.set ? '' : input.value );
		wrap.write = ( v ) => { input.value = v || '#111827'; input.dataset.set = v ? '1' : ''; row.querySelector( 'code' ).textContent = v || ( allowEmpty ? 'igual' : '' ); };
		return wrap;
	}
	const sel = ( label, name, value, opts ) => B.field( { label, name, type: 'select', value, options: Object.entries( opts ).map( ( [ v, l ] ) => ( { value: v, label: l } ) ) } );

	async function form( ctx, q ) {
		const isNew = ! q;
		q = q || Object.assign( { name: '', content_type: 'url', destination: '', utm: {}, custom_params: [], inherit_campaign: true, url_id: 0, payload: {}, style: Object.assign( {}, DEFAULT_STYLE ), size: 1024, ecc: 'M', export_format: 'both', client_id: 0, campaign_id: 0, tags: [], notes: '' }, pending || {} );
		pending = null;
		const style = Object.assign( {}, DEFAULT_STYLE, q.style || {} );
		let logoInfo = style.logo_media_id ? { label: 'Logotipo actual' } : null;
		const pay = Object.assign( { text: '', email: '', subject: '', body: '', phone: '', message: '', ssid: '', password: '', encryption: 'WPA', hidden: false }, q.payload || {} );
		const err = h( 'div' );

		// --- Datos generales
		const campPicker = B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: q.campaign_id, label: 'Campaña (opcional)', emptyLabel: '— Sin campaña —' } );
		const meta = h( 'div', { class: 'bxc-form-grid' },
			B.field( { label: 'Nombre', name: 'name', value: q.name, required: true, span: true } ),
			B.clientPicker( { value: q.client_id } ), campPicker,
			B.field( { label: 'Etiquetas', name: 'tags', value: ( q.tags || [] ).join( ', ' ), help: 'Separadas por coma.' } ),
			B.field( { label: 'Notas', name: 'notes', type: 'textarea', value: q.notes, span: true } ) );

		// --- Contenido
		const typeOpts = Object.assign( {}, TYPES );
		if ( ! B.moduleActive( 'url' ) ) delete typeOpts.url_record;
		const typeSel = sel( 'Tipo de contenido', 'content_type', q.content_type, typeOpts );
		const utm = B.utmEditor( { url: q.destination, utm: q.utm, custom: q.custom_params, inherit: q.inherit_campaign, campaignId: q.campaign_id, urlLabel: 'URL de destino' } );
		const urlPick = B.moduleActive( 'url' ) ? B.recordPicker( { module: 'url', name: 'url_id', value: q.url_id, label: 'URL marcada', emptyLabel: '— Seleccione —' } ) : null;
		const pf = ( label, name, type = 'text', extra = {} ) => B.field( Object.assign( { label, name, type, value: pay[ name ] }, extra ) );
		const panels = {
			url: h( 'div', null, utm ),
			url_record: h( 'div', { class: 'bxc-stack' }, urlPick, h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'El QR codifica la URL resultante de la URL marcada, con sus parámetros UTM.' ) ),
			text: h( 'div', null, pf( 'Texto', 'text', 'textarea', { help: 'Máximo 1.000 caracteres.' } ) ),
			email: h( 'div', { class: 'bxc-form-grid' }, pf( 'Correo', 'email', 'email' ), pf( 'Asunto', 'subject' ), pf( 'Mensaje', 'body', 'textarea', { span: true } ) ),
			phone: h( 'div', { class: 'bxc-form-grid' }, pf( 'Teléfono', 'phone', 'tel', { placeholder: '+56 9 1234 5678' } ) ),
			sms: h( 'div', { class: 'bxc-form-grid' }, pf( 'Teléfono', 'phone', 'tel', { placeholder: '+56 9 1234 5678' } ), pf( 'Mensaje', 'message', 'textarea', { span: true } ) ),
			wifi: h( 'div', { class: 'bxc-form-grid' }, pf( 'Nombre de la red (SSID)', 'ssid' ), pf( 'Contraseña', 'password', 'text', { attrs: { autocomplete: 'off' } } ), sel( 'Cifrado', 'encryption', pay.encryption, { WPA: 'WPA/WPA2/WPA3', WEP: 'WEP', nopass: 'Sin contraseña' } ), pf( 'Red oculta', 'hidden', 'checkbox' ) ),
		};
		const content = h( 'div', { class: 'bxc-stack' }, typeSel, ...Object.values( panels ) );
		const showPanel = () => { const t = typeSel.querySelector( 'select' ).value; Object.entries( panels ).forEach( ( [ k, el ] ) => { el.hidden = k !== t; } ); };
		showPanel();

		// --- Estilo
		const fg = colorField( 'Color', 'fg', style.fg );
		const bg = colorField( 'Fondo', 'bg', style.bg );
		const gto = colorField( 'Color final del degradado', 'gradient_to', style.gradient_to );
		const eyeC = colorField( 'Color de esquinas', 'eye_color', style.eye_color, true );
		const presets = h( 'div', { class: 'bxq-presets', role: 'group', 'aria-label': 'Estilos predefinidos' }, PRESETS.map( ( p ) => h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', onclick: () => applyStyle( Object.assign( {}, DEFAULT_STYLE, p.style, { logo_asset_id: cur().logo_asset_id, logo_media_id: cur().logo_media_id, logo_size: cur().logo_size } ) ) }, p.label ) ) );
		const logoBox = h( 'div', { class: 'bxc-row', style: { gap: '8px', flexWrap: 'wrap' } } );
		const logoSize = h( 'input', { type: 'range', min: '0.1', max: '0.25', step: '0.01', name: 'logo_size', value: style.logo_size, 'aria-label': 'Tamaño del logotipo' } );
		const styleBox = h( 'div', { class: 'bxc-stack' },
			presets,
			h( 'div', { class: 'bxc-form-grid' },
				fg, bg,
				B.field( { label: 'Fondo transparente', name: 'transparent', type: 'checkbox', value: style.transparent } ),
				sel( 'Degradado', 'gradient', style.gradient, { none: 'Sin degradado', linear: 'Lineal', radial: 'Radial' } ),
				gto,
				B.field( { label: 'Ángulo del degradado', name: 'gradient_angle', type: 'number', value: style.gradient_angle, attrs: { min: 0, max: 360, step: 15 } } ),
				sel( 'Módulos', 'module', style.module, { square: 'Cuadrados', rounded: 'Redondeados', dots: 'Puntos', classy: 'Clásico redondeado' } ),
				sel( 'Marco de esquinas', 'eye_frame', style.eye_frame, { square: 'Cuadrado', rounded: 'Redondeado', circle: 'Circular' } ),
				sel( 'Centro de esquinas', 'eye_ball', style.eye_ball, { square: 'Cuadrado', rounded: 'Redondeado', circle: 'Circular' } ),
				eyeC,
				B.field( { label: 'Margen (módulos)', name: 'margin', type: 'number', value: style.margin, attrs: { min: 4, max: 10 }, help: 'Zona de silencio. Mínimo 4.' } ) ),
			h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Logotipo central' ), logoBox, h( 'span', { class: 'bxc-help' }, 'PNG, JPG, WebP o GIF. Con logotipo se usa corrección H y se verifica la lectura.' ) ) );
		function renderLogo() {
			B.clear( logoBox );
			if ( logoInfo ) {
				add( logoBox, h( 'span', { class: 'bxc-badge' }, icon( 'image', 12 ), ' ', logoInfo.label ), h( 'label', { class: 'bxc-small bxc-row', style: { gap: '6px' } }, 'Tamaño', logoSize ),
					h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: () => { style.logo_asset_id = 0; style.logo_media_id = 0; logoInfo = null; renderLogo(); refresh(); } }, icon( 'x', 14 ), 'Quitar' ) );
			} else {
				const file = h( 'input', { type: 'file', accept: 'image/png,image/jpeg,image/webp,image/gif', hidden: true } );
				file.onchange = async () => {
					if ( ! file.files[ 0 ] ) return;
					const fd = new FormData();
					fd.append( 'file', file.files[ 0 ] );
					try {
						const r = await api( 'qr/logo', { method: 'POST', body: fd } );
						style.logo_media_id = r.media_id; style.logo_asset_id = 0; logoInfo = { label: r.title };
						renderLogo(); refresh();
					} catch ( e ) { B.errorToast( e ); }
				};
				if ( B.moduleActive( 'assets' ) ) {
					logoBox.append( h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: async () => {
						const a = await B.pickAsset( { kind: 'visual', title: 'Seleccionar logotipo' } );
						if ( ! a ) return;
						if ( a.mime === 'image/svg+xml' ) { B.toast( 'Use un logotipo PNG, JPG o WebP (los SVG no se incrustan en el PNG).', 'warning' ); return; }
						style.logo_asset_id = a.asset_id; style.logo_media_id = 0; logoInfo = { label: a.name || 'Recurso' };
						renderLogo(); refresh();
					} }, icon( 'image', 14 ), 'Elegir de Recursos' ) );
				}
				logoBox.append( file, h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => file.click() }, icon( 'upload', 14 ), 'Subir imagen' ) );
			}
		}
		renderLogo();

		// --- Salida
		const output = h( 'div', { class: 'bxc-form-grid' },
			sel( 'Corrección de errores', 'ecc', q.ecc, { L: 'L · 7 %', M: 'M · 15 %', Q: 'Q · 25 %', H: 'H · 30 %' } ),
			sel( 'Tamaño PNG', 'size', String( q.size ), { 512: '512 px', 1024: '1024 px', 1500: '1500 px', 2048: '2048 px' } ),
			sel( 'Formato de exportación', 'export_format', q.export_format, { both: 'SVG y PNG', svg: 'SVG', png: 'PNG' } ) );

		function cur() {
			const d = B.formData( styleBox );
			return Object.assign( {}, style, { fg: fg.read(), bg: bg.read(), gradient_to: gto.read(), eye_color: eyeC.read(), transparent: !! d.transparent, gradient: d.gradient, gradient_angle: Number( d.gradient_angle ) || 0, module: d.module, eye_frame: d.eye_frame, eye_ball: d.eye_ball, margin: Number( d.margin ) || 4, logo_size: Number( logoSize.value ) } );
		}
		function applyStyle( s ) {
			Object.assign( style, s );
			fg.write( s.fg ); bg.write( s.bg ); gto.write( s.gradient_to ); eyeC.write( s.eye_color );
			const set = ( n, v ) => { const el = styleBox.querySelector( '[name="' + n + '"]' ); if ( el ) { if ( el.type === 'checkbox' ) el.checked = !! v; else el.value = v; } };
			[ 'transparent', 'gradient', 'gradient_angle', 'module', 'eye_frame', 'eye_ball', 'margin' ].forEach( ( n ) => set( n, s[ n ] ) );
			syncGradient(); refresh();
		}
		function syncGradient() {
			const g = styleBox.querySelector( '[name="gradient"]' ).value;
			gto.hidden = g === 'none';
			styleBox.querySelector( '[name="gradient_angle"]' ).closest( '.bxc-field' ).hidden = g !== 'linear';
		}
		syncGradient();

		function body() {
			const d = B.formData( meta );
			const ct = typeSel.querySelector( 'select' ).value;
			const v = utm.getValue();
			const p = B.formData( panels[ ct ] || h( 'div' ) );
			const o = B.formData( output );
			return {
				name: d.name, client_id: Number( d.client_id ) || 0, campaign_id: d.campaign_id !== undefined ? Number( d.campaign_id ) || 0 : q.campaign_id, tags: d.tags, notes: d.notes,
				content_type: ct, destination: v.url, utm: v.utm, custom_params: v.custom, inherit_campaign: v.inherit,
				url_id: ct === 'url_record' ? Number( p.url_id ) || 0 : 0,
				payload: Object.assign( {}, pay, ct === 'url' || ct === 'url_record' ? {} : p ),
				style: cur(), ecc: o.ecc, size: Number( o.size ), export_format: o.export_format,
			};
		}

		// --- Vista previa en vivo
		const pv = h( 'div', { class: 'bxq-preview', 'aria-live': 'polite' } );
		const pvInfo = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		let seq = 0;
		async function refreshNow() {
			const my = ++seq;
			const b = body();
			try {
				const r = await api( 'qr/preview', { method: 'POST', body: b } );
				if ( my !== seq ) return;
				pv.innerHTML = r.svg; // SVG generado por el servidor (sin contenido de usuario).
				pv.classList.toggle( 'is-transparent', !! b.style.transparent );
				B.clear( pvInfo );
				const msgs = ( r.validation.messages || [] ).concat( r.warnings || [] );
				add( pvInfo,
					h( 'div', { class: 'bxc-row', style: { gap: '8px', flexWrap: 'wrap' } }, vBadge( r.validation.state ), h( 'span', { class: 'bxc-small bxc-muted' }, 'Versión ' + r.validation.version + ' · ' + r.validation.modules + '×' + r.validation.modules + ' · corrección ' + r.ecc + ' · contraste ' + r.validation.contrast + ':1' ) ),
					msgs.length ? h( 'ul', { class: 'bxc-small', style: { margin: 0, paddingLeft: '18px' } }, msgs.map( ( m ) => h( 'li', null, m ) ) ) : null,
					h( 'div', { class: 'bxc-small bxc-muted bxc-mono', style: { wordBreak: 'break-all' } }, b.content_type === 'wifi' ? 'Red Wi-Fi: ' + b.payload.ssid : r.data ),
					h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Al guardar se verifica la lectura decodificando la imagen generada.' ) );
			} catch ( e ) {
				if ( my !== seq ) return;
				B.clear( pv ).append( h( 'div', { class: 'bxq-preview__empty' }, icon( 'qr', 32 ), h( 'span', null, e.message ) ) );
				B.clear( pvInfo );
			}
		}
		const refresh = B.debounce ? B.debounce( refreshNow, 350 ) : refreshNow;

		const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, isNew ? 'Crear QR' : 'Guardar cambios' );
		const left = h( 'div', { class: 'bxc-stack' },
			h( 'div', { class: 'bxc-card' }, meta ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Contenido' ) ), content ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Estilo' ) ), styleBox ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Salida' ) ), output ) );
		const right = h( 'div', { class: 'bxq-side' }, h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Vista previa' ), pv, pvInfo ) );
		const f = h( 'form', { class: 'bxc-stack', novalidate: true }, err, h( 'div', { class: 'bxq-editor' }, left, right ),
			h( 'div', { class: 'bxc-form-actions' }, h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( isNew ? 'qr' : 'qr/' + q.id ), 'data-route': isNew ? 'qr' : 'qr/' + q.id }, 'Cancelar' ), save ) );

		f.addEventListener( 'input', ( e ) => { if ( ! meta.contains( e.target ) ) refresh(); } );
		f.addEventListener( 'change', ( e ) => {
			if ( e.target.name === 'content_type' ) showPanel();
			if ( e.target.name === 'gradient' ) syncGradient();
			if ( e.target.name === 'campaign_id' ) utm.setCampaign( e.target.value );
			refresh();
		} );
		f.addEventListener( 'submit', ( e ) => {
			e.preventDefault();
			B.withLoading( save, async () => {
				try {
					const r = await api( isNew ? 'qr/items' : 'qr/items/' + q.id, { method: isNew ? 'POST' : 'PUT', body: body() } );
					B.toast( r.validation && r.validation.state === 'invalid' ? 'QR guardado, pero no superó la validación.' : 'QR guardado y validado.', r.validation && r.validation.state === 'invalid' ? 'warning' : 'success' );
					B.navigate( r.route );
				} catch ( x ) { B.clear( err ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), x.message ) ); err.scrollIntoView( { block: 'center' } ); }
			} );
		} );
		refreshNow();
		return f;
	}

	B.registerView( 'qr/new', { title: 'Nuevo QR', async render( ctx ) {
		ctx.el.append( B.pageHead( { title: 'Nuevo código QR', breadcrumb: [ { label: 'Códigos QR', route: 'qr' }, { label: 'Nuevo' } ] } ), await form( ctx, null ) );
	} } );
	B.registerView( 'qr/:id/edit', { title: 'Editar QR', async render( ctx ) {
		const q = await api( 'qr/items/' + ctx.params.id );
		ctx.el.append( B.pageHead( { title: 'Editar: ' + q.name, breadcrumb: [ { label: 'Códigos QR', route: 'qr' }, { label: q.name, route: q.route }, { label: 'Editar' } ] } ), await form( ctx, q ) );
	} } );

	B.registerView( 'qr/:id', { title: 'Código QR', async render( ctx ) {
		const el = ctx.el;
		let q = await api( 'qr/items/' + ctx.params.id );
		ctx.setTitle( q.name );
		const actions = [];
		if ( canEdit() ) actions.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.routeHref( 'qr/' + q.id + '/edit' ), 'data-route': 'qr/' + q.id + '/edit' }, icon( 'edit', 16 ), 'Editar' ) );
		actions.push( ...B.renderRecordActions( 'qr', q ) );
		const more = [];
		if ( canEdit() ) {
			more.push( { label: 'Duplicar', icon: 'copy', onClick: async () => { try { const r = await api( 'qr/items/' + q.id + '/duplicate', { method: 'POST' } ); B.toast( 'QR duplicado.', 'success' ); B.navigate( r.route ); } catch ( e ) { B.errorToast( e ); } } } );
			more.push( q.status === 'archived' ? { label: 'Restaurar', icon: 'refresh', onClick: async () => { await api( 'qr/items/' + q.id, { method: 'PUT', body: { status: 'active' } } ); B.navigate( q.route, { replace: true } ); } } : { label: 'Archivar', icon: 'archive', onClick: async () => { await api( 'qr/items/' + q.id, { method: 'PUT', body: { status: 'archived' } } ); B.navigate( q.route, { replace: true } ); } } );
		}
		if ( B.can( 'bxc_qr_delete' ) ) more.push( 'sep', { label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( ! await B.confirm( { title: 'Eliminar código QR', message: '"' + q.name + '" se eliminará definitivamente. Los códigos ya impresos seguirán apuntando a su destino.', confirmLabel: 'Eliminar', danger: true } ) ) return; try { await api( 'qr/items/' + q.id, { method: 'DELETE' } ); B.navigate( 'qr' ); } catch ( e ) { B.errorToast( e ); } } } );
		if ( more.length ) actions.push( B.dropdown( { iconName: 'menu', ariaLabel: 'Más acciones', items: more, btnClass: 'bxc-btn bxc-btn--secondary bxc-btn--icon' } ) );
		el.appendChild( B.pageHead( { title: q.name, subtitle: [ q.content_label, q.client_name, q.campaign_name, q.status === 'archived' ? 'Archivado' : '' ].filter( Boolean ).join( ' · ' ), breadcrumb: [ { label: 'Códigos QR', route: 'qr' }, { label: q.name } ], actions } ) );

		const img = h( 'img', { class: 'bxq-big', src: imgUrl( q.id, { v: q.updated_at } ), alt: 'Código QR ' + q.name } );
		const fmtBtns = [];
		if ( q.export_format !== 'png' ) fmtBtns.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: imgUrl( q.id, { download: 1 } ) }, icon( 'download', 16 ), 'SVG' ) );
		if ( q.export_format !== 'svg' ) fmtBtns.push( h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: imgUrl( q.id, { format: 'png', download: 1 } ) }, icon( 'download', 16 ), 'PNG ' + q.size + ' px' ) );
		fmtBtns.push( h( 'a', { class: 'bxc-btn', href: B.restUrl( 'qr/items/' + q.id + '/zip' ) }, icon( 'download', 16 ), 'ZIP completo' ) );
		const vBox = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
		const renderV = () => {
			const v = q.validation || {};
			B.clear( vBox );
			add( vBox,
				h( 'div', { class: 'bxc-row bxc-between' }, h( 'div', { class: 'bxc-row', style: { gap: '8px' } }, vBadge( v.state ), v.decoded ? h( 'span', { class: 'bxc-small' }, icon( 'check', 14 ), ' Lectura verificada' ) : null ), v.checked_at ? h( 'span', { class: 'bxc-small bxc-muted' }, fmt.datetime( v.checked_at ) ) : null ),
				( v.messages || [] ).length ? h( 'ul', { class: 'bxc-small', style: { margin: 0, paddingLeft: '18px' } }, v.messages.map( ( m ) => h( 'li', null, m ) ) ) : null,
				h( 'div', { class: 'bxc-small bxc-muted' }, 'Versión ' + ( v.version || '—' ) + ' · ' + ( v.modules || 0 ) + '×' + ( v.modules || 0 ) + ' módulos · corrección ' + q.ecc + ' · contraste ' + ( v.contrast || '—' ) + ':1' ) );
		};
		renderV();
		const reval = h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', disabled: ! canEdit() || null }, icon( 'refresh', 14 ), 'Revalidar' );
		reval.onclick = () => B.withLoading( reval, async () => { try { q = await api( 'qr/items/' + q.id + '/validate', { method: 'POST' } ); renderV(); B.toast( 'Validación actualizada.', 'success' ); } catch ( e ) { B.errorToast( e ); } } );

		const left = h( 'div', { class: 'bxc-card bxc-stack', style: { alignItems: 'center' } }, h( 'div', { class: 'bxq-preview bxq-preview--big' + ( q.style.transparent ? ' is-transparent' : '' ) }, img ), h( 'div', { class: 'bxc-btn-group', style: { flexWrap: 'wrap', justifyContent: 'center' } }, fmtBtns ) );
		const info = h( 'div', { class: 'bxc-stack' },
			h( 'div', { class: 'bxc-card bxc-stack' }, h( 'div', { class: 'bxc-row bxc-between' }, h( 'h2', { class: 'bxc-h3' }, 'Validación' ), reval ), vBox ),
			h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-card__head' }, h( 'h2', { class: 'bxc-h3' }, 'Contenido' ) ),
				h( 'dl', { class: 'bxc-dl' },
					h( 'dt', null, 'Tipo' ), h( 'dd', null, q.content_label ),
					q.final_url ? [ h( 'dt', null, 'URL de destino' ), h( 'dd', { class: 'bxc-mono', style: { wordBreak: 'break-all' } }, h( 'a', { href: q.final_url, target: '_blank', rel: 'noopener noreferrer' }, q.final_url ) ) ] : [ h( 'dt', null, 'Contenido' ), h( 'dd', { class: 'bxc-mono', style: { wordBreak: 'break-all' } }, q.content_type === 'wifi' ? 'Red «' + q.payload.ssid + '»' : q.data ) ],
					q.url_id && B.moduleActive( 'url' ) ? [ h( 'dt', null, 'URL marcada' ), h( 'dd', null, h( 'a', { href: B.routeHref( 'url/' + q.url_id ), 'data-route': 'url/' + q.url_id }, 'Ver URL marcada' ) ) ] : null,
					h( 'dt', null, 'Tamaño PNG' ), h( 'dd', null, q.size + ' px' ),
					h( 'dt', null, 'Exportación' ), h( 'dd', null, { both: 'SVG y PNG', svg: 'SVG', png: 'PNG' }[ q.export_format ] ),
					h( 'dt', null, 'Etiquetas' ), h( 'dd', null, q.tags.length ? q.tags.join( ', ' ) : '—' ),
					h( 'dt', null, 'Creado' ), h( 'dd', null, fmt.datetime( q.created_at ) ) ),
				q.notes ? [ h( 'hr', { class: 'bxc-divider' } ), h( 'p', { style: { whiteSpace: 'pre-wrap', margin: 0 } }, q.notes ) ] : null ),
			canEdit() ? h( 'div', { class: 'bxc-card' }, B.publicLinkPanel( { base: 'qr', record: q, label: 'Vista previa pública' } ) ) : null );
		el.appendChild( h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } }, left, info ) );
		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Historial' ) ) );
		el.appendChild( B.historyList( 'qr', q.id ) );
	} } );
}( window.BXC ) );
