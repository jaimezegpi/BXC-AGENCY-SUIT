/* BXC EMMS — emailings: listado, editor visual por filas y columnas, ficha. */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const STATUSES = { draft: [ '', 'Borrador' ], review: [ 'warning', 'En revisión' ], approved: [ 'info', 'Aprobado' ], scheduled: [ 'info', 'Programado' ], sent: [ 'success', 'Enviado' ], archived: [ '', 'Archivado' ] };
	const VSTATES = { valid: [ 'success', 'Validado' ], warning: [ 'warning', 'Con advertencias' ], invalid: [ 'critical', 'Con errores' ] };
	const FONTS = { arial: 'Arial', helvetica: 'Helvetica', verdana: 'Verdana', tahoma: 'Tahoma', trebuchet: 'Trebuchet MS', georgia: 'Georgia', times: 'Times New Roman', courier: 'Courier New' };
	const BLOCKS = { text: [ 'Texto', 'file' ], image: [ 'Imagen', 'image' ], button: [ 'Botón', 'external' ], divider: [ 'Separador', 'columns' ], spacer: [ 'Espacio', 'layers' ] };
	const LAYOUTS = [ [ 100 ], [ 50, 50 ], [ 33.33, 66.67 ], [ 66.67, 33.33 ], [ 33.33, 33.33, 33.34 ], [ 25, 25, 25, 25 ] ];
	const canEdit = () => B.can( 'bxc_emms_edit' );
	const uid = () => Math.random().toString( 36 ).slice( 2, 12 );
	const clone = ( o ) => JSON.parse( JSON.stringify( o ) );
	const thumb = ( e ) => B.restUrl( 'emms/items/' + e.id + '/thumbnail', { v: e.updated_at } );

	const newBlock = ( type ) => {
		const base = { id: uid(), type, padding: [ 10, 20, 10, 20 ], bg_color: '', hide_mobile: false };
		switch ( type ) {
			case 'text': return Object.assign( base, { html: '<p>Escriba aquí su texto.</p>', font: '', size: 0, color: '', align: 'left', line_height: 0, link: '', utm_content: '' } );
			case 'image': return Object.assign( base, { src: '', asset_id: 0, width: 0, height: 0, alt: '', link: '', align: 'center', fluid: true, utm_content: '' } );
			case 'button': return Object.assign( base, { text: 'Ver más', link: '', bg: '#2563eb', color: '#ffffff', radius: 6, size: 16, align: 'center', full: false, btn_padding: [ 12, 28, 12, 28 ], utm_content: '' } );
			case 'divider': return Object.assign( base, { color: '#e5e7eb', thickness: 1, width: 100, align: 'center' } );
			case 'spacer': return Object.assign( base, { padding: [ 0, 0, 0, 0 ], height: 24 } );
		}
	};
	const newRow = ( widths ) => ( { id: uid(), bg_color: '', padding: [ 0, 0, 0, 0 ], height: 0, stack_mobile: true, columns: widths.map( ( w ) => ( { id: uid(), width: w, bg_color: '', padding: [ 0, 0, 0, 0 ], valign: 'top', height: 0, blocks: [] } ) ) } );
	const SETTINGS = { width: 600, bg_color: '#f1f4f8', content_bg: '#ffffff', font: 'arial', text_color: '#1f2937', link_color: '#2563eb', font_size: 16, line_height: 1.5 };

	const TEMPLATES = {
		blank: { label: 'En blanco', text: 'Comience desde cero.', design: () => ( { settings: Object.assign( {}, SETTINGS ), rows: [ newRow( [ 100 ] ) ] } ) },
		newsletter: { label: 'Boletín', text: 'Cabecera, artículo destacado y dos columnas.', design: () => {
			const head = newRow( [ 100 ] ); head.bg_color = '#1e3a8a'; head.padding = [ 24, 24, 24, 24 ];
			head.columns[ 0 ].blocks.push( Object.assign( newBlock( 'text' ), { html: '<p><strong>Boletín mensual</strong></p>', color: '#ffffff', size: 22, align: 'center' } ) );
			const hero = newRow( [ 100 ] );
			hero.columns[ 0 ].blocks.push( Object.assign( newBlock( 'image' ), { padding: [ 0, 0, 0, 0 ], alt: 'Imagen destacada' } ), Object.assign( newBlock( 'text' ), { html: '<p><strong>Título del artículo</strong></p><p>Un párrafo breve que invite a seguir leyendo.</p>', padding: [ 24, 32, 8, 32 ] } ), Object.assign( newBlock( 'button' ), { text: 'Leer más', padding: [ 8, 32, 28, 32 ] } ) );
			const two = newRow( [ 50, 50 ] ); two.padding = [ 8, 12, 24, 12 ];
			two.columns.forEach( ( c, i ) => c.blocks.push( Object.assign( newBlock( 'image' ), { alt: 'Imagen ' + ( i + 1 ), padding: [ 8, 12, 8, 12 ] } ), Object.assign( newBlock( 'text' ), { html: '<p><strong>Noticia ' + ( i + 1 ) + '</strong></p><p>Resumen de la noticia.</p>', size: 14, padding: [ 4, 12, 8, 12 ] } ) ) );
			const foot = newRow( [ 100 ] ); foot.bg_color = '#f8fafc'; foot.padding = [ 16, 24, 16, 24 ];
			foot.columns[ 0 ].blocks.push( Object.assign( newBlock( 'text' ), { html: '<p>Recibe este correo porque está suscrito. <a href="">Darse de baja</a></p>', size: 12, color: '#64748b', align: 'center' } ) );
			return { settings: Object.assign( {}, SETTINGS ), rows: [ head, hero, two, foot ] };
		} },
		promo: { label: 'Promoción', text: 'Imagen principal, oferta y llamada a la acción.', design: () => {
			const hero = newRow( [ 100 ] );
			hero.columns[ 0 ].blocks.push( Object.assign( newBlock( 'image' ), { padding: [ 0, 0, 0, 0 ], alt: 'Promoción' } ) );
			const offer = newRow( [ 100 ] ); offer.padding = [ 24, 24, 24, 24 ];
			offer.columns[ 0 ].blocks.push( Object.assign( newBlock( 'text' ), { html: '<p><strong>-30 % en toda la tienda</strong></p>', size: 28, align: 'center', color: '#be123c' } ), Object.assign( newBlock( 'text' ), { html: '<p>Solo hasta el domingo. Use el código <strong>PROMO30</strong>.</p>', align: 'center' } ), Object.assign( newBlock( 'button' ), { text: 'Comprar ahora', bg: '#be123c', size: 18, padding: [ 16, 20, 8, 20 ] } ) );
			return { settings: Object.assign( {}, SETTINGS, { bg_color: '#fff1f2' } ), rows: [ hero, offer ] };
		} },
	};

	// Preajuste desde campañas.
	let pending = null;
	B.registerRecordAction( ( module, record ) => {
		if ( module !== 'campaigns' || ! canEdit() ) return null;
		return h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => { pending = { campaign_id: record.id, client_id: record.client_id || 0, name: 'Emailing · ' + record.name }; B.navigate( 'emms/new' ); } }, icon( 'mail', 16 ), 'Crear emailing' );
	} );

	/* ---------- Listado ---------- */
	B.registerView( 'emms', { title: 'Emailings', render( ctx ) {
		ctx.el.appendChild( B.pageHead( { title: 'Emailings', subtitle: 'Diseñe emailings compatibles con Outlook, Gmail y móviles; valide, publique y exporte.', actions: canEdit() ? [ h( 'a', { class: 'bxc-btn', href: B.routeHref( 'emms/new' ), 'data-route': 'emms/new' }, icon( 'plus', 16 ), 'Nuevo emailing' ) ] : null } ) );
		ctx.el.appendChild( B.dataList( {
			endpoint: 'emms/items', searchPlaceholder: 'Buscar por nombre, asunto o etiqueta…',
			filters: [
				{ name: 'status', label: 'Todo estado', options: Object.entries( STATUSES ).map( ( [ value, [ , label ] ] ) => ( { value, label } ) ) },
				{ name: 'validation', label: 'Toda validación', options: Object.entries( VSTATES ).map( ( [ value, [ , label ] ] ) => ( { value, label } ) ) },
			],
			columns: [
				{ key: 'thumb', label: '', render: ( e ) => h( 'img', { class: 'bxm-thumb', src: thumb( e ), alt: '', loading: 'lazy' } ) },
				{ key: 'title', label: 'Nombre', sortable: true, render: ( e ) => h( 'div', null, h( 'a', { href: B.routeHref( e.route ), 'data-route': e.route, style: { fontWeight: 600 } }, e.name ), h( 'div', { class: 'bxc-small bxc-muted bxc-truncate', style: { maxWidth: '380px' } }, e.subject || 'Sin asunto' ) ) },
				{ key: 'client_name', label: 'Cliente', render: ( e ) => e.client_name || '—' },
				{ key: 'status', label: 'Estado', render: ( e ) => B.statusBadge( e.status, STATUSES ) },
				{ key: 'validation', label: 'Validación', render: ( e ) => B.statusBadge( ( e.validation && e.validation.state ) || 'invalid', VSTATES ) },
				{ key: 'date', label: 'Modificado', sortable: true, render: ( e ) => fmt.date( e.updated_at ) },
			],
			onRow: ( e ) => B.navigate( e.route ),
			empty: { icon: 'mail', title: 'Sin emailings', text: 'Cree su primer emailing desde una plantilla.' },
		} ) );
	} } );

	/* ---------- Nuevo: plantilla ---------- */
	B.registerView( 'emms/new', { title: 'Nuevo emailing', render( ctx ) {
		const preset = pending || {};
		pending = null;
		const name = B.field( { label: 'Nombre del emailing', name: 'name', value: preset.name || '', required: true } );
		const err = h( 'div' );
		const grid = h( 'div', { class: 'bxm-templates' }, Object.entries( TEMPLATES ).map( ( [ id, t ] ) => h( 'button', { type: 'button', class: 'bxc-card bxm-template', onclick: async ( ev ) => {
			const n = name.querySelector( 'input' ).value.trim();
			if ( ! n ) { B.clear( err ).append( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), 'Indique un nombre.' ) ); name.querySelector( 'input' ).focus(); return; }
			ev.currentTarget.disabled = true;
			try {
				const r = await api( 'emms/items', { method: 'POST', body: { name: n, subject: n, client_id: preset.client_id || 0, campaign_id: preset.campaign_id || 0, design: t.design() } } );
				B.navigate( 'emms/' + r.id + '/edit' );
			} catch ( x ) { ev.currentTarget.disabled = false; B.errorToast( x ); }
		} }, h( 'span', { class: 'bxm-template__icon' }, icon( id === 'blank' ? 'plus' : id === 'newsletter' ? 'file' : 'flag', 22 ) ), h( 'strong', null, t.label ), h( 'span', { class: 'bxc-small bxc-muted' }, t.text ) ) ) );
		ctx.el.append( B.pageHead( { title: 'Nuevo emailing', breadcrumb: [ { label: 'Emailings', route: 'emms' }, { label: 'Nuevo' } ] } ), h( 'div', { class: 'bxc-card bxc-stack', style: { maxWidth: '860px' } }, err, name, h( 'span', { class: 'bxc-label' }, 'Elija una plantilla' ), grid ) );
	} } );

	/* ---------- Controles del panel de propiedades ---------- */
	function colorCtl( label, value, onChange, allowEmpty = true ) {
		const input = h( 'input', { type: 'color', class: 'bxm-color', value: value || '#ffffff', 'aria-label': label } );
		const none = allowEmpty ? h( 'input', { type: 'checkbox', checked: ! value } ) : null;
		const emit = () => onChange( none && none.checked ? '' : input.value );
		input.addEventListener( 'input', () => { if ( none ) none.checked = false; emit(); } );
		if ( none ) none.addEventListener( 'change', emit );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), h( 'div', { class: 'bxc-row', style: { gap: '8px' } }, input, none ? h( 'label', { class: 'bxc-check bxc-small' }, none, 'Sin color' ) : null ) );
	}
	function numCtl( label, value, onChange, attrs = {} ) {
		const input = h( 'input', Object.assign( { class: 'bxc-input', type: 'number', value: value, 'aria-label': label }, attrs ) );
		input.addEventListener( 'input', () => onChange( input.value === '' ? 0 : Number( input.value ) ) );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), input );
	}
	function textCtl( label, value, onChange, attrs = {} ) {
		const input = h( 'input', Object.assign( { class: 'bxc-input', type: 'text', value: value || '', 'aria-label': label }, attrs ) );
		input.addEventListener( 'input', () => onChange( input.value ) );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), input );
	}
	function selCtl( label, value, opts, onChange ) {
		const s = h( 'select', { class: 'bxc-select', 'aria-label': label }, Object.entries( opts ).map( ( [ v, l ] ) => h( 'option', { value: v, selected: String( v ) === String( value ) }, l ) ) );
		s.addEventListener( 'change', () => onChange( s.value ) );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), s );
	}
	function checkCtl( label, value, onChange ) {
		const c = h( 'input', { type: 'checkbox', checked: !! value } );
		c.addEventListener( 'change', () => onChange( c.checked ) );
		return h( 'label', { class: 'bxc-check' }, c, label );
	}
	function padCtl( label, pad, onChange ) {
		const names = [ 'Arriba', 'Derecha', 'Abajo', 'Izquierda' ];
		const v = pad.slice();
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, label ), h( 'div', { class: 'bxm-pad' }, names.map( ( n, i ) => {
			const inp = h( 'input', { class: 'bxc-input', type: 'number', min: 0, max: 120, value: v[ i ], title: n, 'aria-label': label + ' ' + n } );
			inp.addEventListener( 'input', () => { v[ i ] = Number( inp.value ) || 0; onChange( v.slice() ); } );
			return h( 'label', { class: 'bxm-pad__i' }, inp, h( 'span', null, n ) );
		} ) ) );
	}
	function alignCtl( value, onChange ) {
		const wrap = h( 'div', { class: 'bxc-btn-group', role: 'group', 'aria-label': 'Alineación' } );
		[ [ 'left', 'Izquierda' ], [ 'center', 'Centro' ], [ 'right', 'Derecha' ] ].forEach( ( [ v, l ] ) => {
			const b = h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--sm ' + ( v === value ? '' : 'bxc-btn--secondary' ), 'aria-pressed': String( v === value ) }, l );
			b.onclick = () => { wrap.querySelectorAll( 'button' ).forEach( ( x ) => { x.classList.add( 'bxc-btn--secondary' ); x.setAttribute( 'aria-pressed', 'false' ); } ); b.classList.remove( 'bxc-btn--secondary' ); b.setAttribute( 'aria-pressed', 'true' ); onChange( v ); };
			wrap.append( b );
		} );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Alineación' ), wrap );
	}
	function linkCtl( value, onChange, allowNone ) {
		const mode = value === 'none' ? 'none' : ( value ? 'custom' : 'general' );
		const opts = { general: 'Usar la URL general', custom: 'Enlace propio' };
		if ( allowNone ) opts.none = 'Sin enlace';
		const input = h( 'input', { class: 'bxc-input', type: 'text', value: mode === 'custom' ? value : '', placeholder: 'https://… · mailto:… · tel:…', 'aria-label': 'Enlace propio', hidden: mode !== 'custom' } );
		const s = h( 'select', { class: 'bxc-select', 'aria-label': 'Destino del enlace' }, Object.entries( opts ).map( ( [ v, l ] ) => h( 'option', { value: v, selected: v === mode }, l ) ) );
		s.addEventListener( 'change', () => { input.hidden = s.value !== 'custom'; onChange( s.value === 'none' ? 'none' : s.value === 'custom' ? input.value : '' ); if ( s.value === 'custom' ) input.focus(); } );
		input.addEventListener( 'input', () => onChange( input.value ) );
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Enlace' ), s, input, h( 'span', { class: 'bxc-help' }, 'Los enlaces http(s) reciben las UTM del emailing.' ) );
	}
	function richText( html, onChange ) {
		const ed = h( 'div', { class: 'bxm-rich', contenteditable: 'true', role: 'textbox', 'aria-multiline': 'true', 'aria-label': 'Contenido del texto' } );
		ed.innerHTML = html || '';
		const cmd = ( c, v ) => { ed.focus(); document.execCommand( c, false, v ); onChange( ed.innerHTML ); };
		const bar = h( 'div', { class: 'bxm-rich__bar', role: 'toolbar', 'aria-label': 'Formato' },
			h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', title: 'Negrita', onclick: () => cmd( 'bold' ) }, h( 'strong', null, 'B' ) ),
			h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', title: 'Cursiva', onclick: () => cmd( 'italic' ) }, h( 'em', null, 'I' ) ),
			h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', title: 'Subrayado', onclick: () => cmd( 'underline' ) }, h( 'u', null, 'U' ) ),
			h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', title: 'Enlace', onclick: () => { const u = window.prompt( 'Dirección del enlace (vacío = URL general del emailing):', 'https://' ); if ( u !== null ) cmd( 'createLink', u.trim() || '#' ); } }, icon( 'link', 14 ) ),
			h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', title: 'Quitar enlace', onclick: () => cmd( 'unlink' ) }, icon( 'x', 14 ) ),
			h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', title: 'Quitar formato', onclick: () => cmd( 'removeFormat' ) }, 'Tx' ) );
		ed.addEventListener( 'input', () => onChange( ed.innerHTML ) );
		ed.addEventListener( 'paste', ( e ) => { e.preventDefault(); document.execCommand( 'insertText', false, ( e.clipboardData || window.clipboardData ).getData( 'text/plain' ) ); } );
		try { document.execCommand( 'defaultParagraphSeparator', false, 'p' ); } catch ( e ) { /* opcional */ }
		return h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Contenido' ), h( 'div', { class: 'bxm-rich__wrap' }, bar, ed ), h( 'span', { class: 'bxc-help' }, 'Enlaces sin dirección usan la URL general.' ) );
	}

	/* ---------- Editor ---------- */
	B.registerView( 'emms/:id/edit', { title: 'Editor de emailing', async render( ctx ) {
		const rec = await api( 'emms/items/' + ctx.params.id );
		const doc = { name: rec.name, subject: rec.subject, preheader: rec.preheader, general_url: rec.general_url, utm: rec.utm, custom_params: rec.custom_params, inherit_campaign: rec.inherit_campaign, campaign_id: rec.campaign_id, client_id: rec.client_id, status: rec.status, send_date: rec.send_date, tags: rec.tags, notes: rec.notes, design: clone( rec.design ) };
		const D = doc.design;
		let sel = { kind: 'settings' };
		let dirty = false;
		let lastValidation = rec.validation || {};
		let device = 'desktop';
		ctx.setTitle( 'Editar: ' + rec.name );

		const find = ( id ) => {
			for ( let ri = 0; ri < D.rows.length; ri++ ) {
				const r = D.rows[ ri ];
				if ( r.id === id ) return { kind: 'row', row: r, ri };
				for ( let ci = 0; ci < r.columns.length; ci++ ) {
					const c = r.columns[ ci ];
					if ( c.id === id ) return { kind: 'col', row: r, ri, col: c, ci };
					for ( let bi = 0; bi < c.blocks.length; bi++ ) if ( c.blocks[ bi ].id === id ) return { kind: 'block', row: r, ri, col: c, ci, block: c.blocks[ bi ], bi };
				}
			}
			return null;
		};
		const reid = ( o ) => { o.id = uid(); ( o.columns || [] ).forEach( reid ); ( o.blocks || [] ).forEach( reid ); return o; };
		const move = ( arr, i, d ) => { const j = i + d; if ( j < 0 || j >= arr.length ) return; [ arr[ i ], arr[ j ] ] = [ arr[ j ], arr[ i ] ]; };

		// --- Estructura de la página del editor
		const saveBtn = h( 'button', { class: 'bxc-btn', type: 'button' }, icon( 'check', 16 ), 'Guardar' );
		const dirtyEl = h( 'span', { class: 'bxc-small bxc-muted' } );
		const vBadge = h( 'span' );
		const devBtns = h( 'div', { class: 'bxc-btn-group', role: 'group', 'aria-label': 'Vista' } );
		const frame = h( 'iframe', { class: 'bxm-frame', title: 'Vista previa del emailing', sandbox: 'allow-same-origin' } );
		const stage = h( 'div', { class: 'bxm-stage' }, h( 'div', { class: 'bxm-device', 'data-device': 'desktop' }, frame ) );
		const tree = h( 'div', { class: 'bxm-tree' } );
		const props = h( 'div', { class: 'bxm-props' } );
		const report = h( 'div', { class: 'bxm-report' } );
		[ [ 'desktop', 'Escritorio' ], [ 'mobile', 'Móvil' ] ].forEach( ( [ v, l ] ) => {
			const b = h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--sm ' + ( v === device ? '' : 'bxc-btn--secondary' ), 'aria-pressed': String( v === device ) }, icon( v === 'mobile' ? 'smartphone' : 'columns', 14 ), l );
			b.onclick = () => { device = v; devBtns.querySelectorAll( 'button' ).forEach( ( x, i ) => { const on = ( i === 0 ) === ( v === 'desktop' ); x.classList.toggle( 'bxc-btn--secondary', ! on ); x.setAttribute( 'aria-pressed', String( on ) ); } ); stage.firstChild.dataset.device = v; };
			devBtns.append( b );
		} );
		const head = h( 'div', { class: 'bxm-top' },
			h( 'div', { class: 'bxm-top__l' }, h( 'a', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', href: B.routeHref( 'emms/' + rec.id ), 'data-route': 'emms/' + rec.id, 'aria-label': 'Volver a la ficha' }, icon( 'chevron-left', 18 ) ), h( 'div', null, h( 'div', { class: 'bxm-top__title' }, rec.name ), h( 'div', { class: 'bxc-row', style: { gap: '8px' } }, vBadge, dirtyEl ) ) ),
			h( 'div', { class: 'bxm-top__r' }, devBtns, saveBtn ) );
		const left = h( 'aside', { class: 'bxm-left' },
			h( 'div', { class: 'bxm-panel' }, h( 'div', { class: 'bxm-panel__title' }, 'Agregar fila' ), h( 'div', { class: 'bxm-layouts' }, LAYOUTS.map( ( l ) => h( 'button', { type: 'button', class: 'bxm-layout', title: l.map( ( w ) => Math.round( w ) + '%' ).join( ' · ' ), 'aria-label': 'Fila de ' + l.length + ' columnas ' + l.map( ( w ) => Math.round( w ) + '%' ).join( ', ' ), onclick: () => addRow( l ) }, l.map( ( w ) => h( 'span', { style: { flex: w } } ) ) ) ) ) ),
			h( 'div', { class: 'bxm-panel' }, h( 'div', { class: 'bxm-panel__title' }, 'Agregar elemento' ), h( 'div', { class: 'bxm-palette' }, Object.entries( BLOCKS ).map( ( [ t, [ l, ic ] ] ) => h( 'button', { type: 'button', class: 'bxm-pal', onclick: () => addBlock( t ) }, icon( ic, 16 ), l ) ) ), h( 'p', { class: 'bxc-help', style: { margin: '6px 0 0' } }, 'Se agrega en la columna seleccionada.' ) ),
			h( 'div', { class: 'bxm-panel bxm-panel--grow' }, h( 'div', { class: 'bxm-panel__title' }, 'Estructura' ), tree ) );
		const right = h( 'aside', { class: 'bxm-right' }, props, report );
		ctx.el.append( h( 'div', { class: 'bxm-editor' }, head, h( 'div', { class: 'bxm-body' }, left, stage, right ) ) );

		// --- Acciones de estructura
		function changed( rerenderTree = true ) {
			dirty = true;
			dirtyEl.textContent = 'Cambios sin guardar';
			if ( rerenderTree ) renderTree();
			refresh();
		}
		function select( s ) { sel = s; renderTree(); renderProps(); markSel(); }
		function addRow( layout ) {
			const r = newRow( layout );
			const f = sel.id ? find( sel.id ) : null;
			D.rows.splice( f ? f.ri + 1 : D.rows.length, 0, r );
			select( { kind: 'col', id: r.columns[ 0 ].id } );
			changed();
		}
		function addBlock( type ) {
			const b = newBlock( type );
			let f = sel.id ? find( sel.id ) : null;
			if ( ! f ) {
				if ( ! D.rows.length ) D.rows.push( newRow( [ 100 ] ) );
				const r = D.rows[ D.rows.length - 1 ];
				f = { kind: 'col', col: r.columns[ 0 ] };
			}
			if ( f.kind === 'row' ) f.row.columns[ 0 ].blocks.push( b );
			else if ( f.kind === 'col' ) f.col.blocks.push( b );
			else f.col.blocks.splice( f.bi + 1, 0, b );
			select( { kind: 'block', id: b.id } );
			changed();
		}
		function act( id, what ) {
			const f = find( id );
			if ( ! f ) return;
			if ( f.kind === 'row' ) {
				if ( what === 'up' || what === 'down' ) move( D.rows, f.ri, what === 'up' ? -1 : 1 );
				if ( what === 'dup' ) { const c = reid( clone( f.row ) ); D.rows.splice( f.ri + 1, 0, c ); sel = { kind: 'row', id: c.id }; }
				if ( what === 'del' ) { D.rows.splice( f.ri, 1 ); sel = { kind: 'settings' }; }
			} else if ( f.kind === 'col' ) {
				const cols = f.row.columns;
				if ( what === 'up' || what === 'down' ) move( cols, f.ci, what === 'up' ? -1 : 1 );
				if ( what === 'dup' ) {
					if ( cols.length >= 4 ) { B.toast( 'Máximo 4 columnas por fila.', 'warning' ); return; }
					const c = reid( clone( f.col ) ); cols.splice( f.ci + 1, 0, c ); cols.forEach( ( x ) => { x.width = 100 / cols.length; } ); sel = { kind: 'col', id: c.id };
				}
				if ( what === 'del' ) {
					if ( cols.length === 1 ) { D.rows.splice( f.ri, 1 ); sel = { kind: 'settings' }; } else { cols.splice( f.ci, 1 ); cols.forEach( ( x ) => { x.width = 100 / cols.length; } ); sel = { kind: 'row', id: f.row.id }; }
				}
			} else {
				const bl = f.col.blocks;
				if ( what === 'up' || what === 'down' ) {
					const j = f.bi + ( what === 'up' ? -1 : 1 );
					if ( j >= 0 && j < bl.length ) move( bl, f.bi, what === 'up' ? -1 : 1 );
					else {
						// Mueve el bloque a la columna/fila adyacente.
						const flat = [];
						D.rows.forEach( ( r ) => r.columns.forEach( ( c ) => flat.push( c ) ) );
						const k = flat.indexOf( f.col ) + ( what === 'up' ? -1 : 1 );
						if ( flat[ k ] ) { bl.splice( f.bi, 1 ); if ( what === 'up' ) flat[ k ].blocks.push( f.block ); else flat[ k ].blocks.unshift( f.block ); }
					}
				}
				if ( what === 'dup' ) { const c = reid( clone( f.block ) ); bl.splice( f.bi + 1, 0, c ); sel = { kind: 'block', id: c.id }; }
				if ( what === 'del' ) { bl.splice( f.bi, 1 ); sel = { kind: 'col', id: f.col.id }; }
			}
			renderProps();
			changed();
		}
		const tools = ( id, labels ) => h( 'span', { class: 'bxm-node__tools' },
			h( 'button', { type: 'button', class: 'bxm-ic', 'aria-label': labels[ 0 ], title: labels[ 0 ], onclick: ( e ) => { e.stopPropagation(); act( id, 'up' ); } }, icon( 'chevron-up', 13 ) ),
			h( 'button', { type: 'button', class: 'bxm-ic', 'aria-label': labels[ 1 ], title: labels[ 1 ], onclick: ( e ) => { e.stopPropagation(); act( id, 'down' ); } }, icon( 'chevron-down', 13 ) ),
			h( 'button', { type: 'button', class: 'bxm-ic', 'aria-label': 'Duplicar', title: 'Duplicar', onclick: ( e ) => { e.stopPropagation(); act( id, 'dup' ); } }, icon( 'copy', 13 ) ),
			h( 'button', { type: 'button', class: 'bxm-ic bxm-ic--danger', 'aria-label': 'Eliminar', title: 'Eliminar', onclick: ( e ) => { e.stopPropagation(); act( id, 'del' ); } }, icon( 'trash', 13 ) ) );
		const label = ( b ) => {
			if ( b.type === 'text' ) { const t = ( b.html || '' ).replace( /<[^>]+>/g, ' ' ).replace( /\s+/g, ' ' ).trim(); return t.slice( 0, 28 ) || 'Texto'; }
			if ( b.type === 'image' ) return b.alt || 'Imagen';
			if ( b.type === 'button' ) return b.text;
			return BLOCKS[ b.type ][ 0 ];
		};
		function renderTree() {
			B.clear( tree );
			const node = ( id, kind, text, cls, iconName, tl ) => h( 'div', { class: 'bxm-node bxm-node--' + cls + ( sel.id === id ? ' is-sel' : '' ), role: 'button', tabindex: 0, onclick: () => select( { kind, id } ), onkeydown: ( e ) => { if ( e.key === 'Enter' ) select( { kind, id } ); } }, icon( iconName, 13 ), h( 'span', { class: 'bxm-node__t' }, text ), tools( id, tl ) );
			tree.append( h( 'div', { class: 'bxm-node bxm-node--doc' + ( sel.kind === 'settings' ? ' is-sel' : '' ), role: 'button', tabindex: 0, onclick: () => select( { kind: 'settings' } ) }, icon( 'settings', 13 ), h( 'span', { class: 'bxm-node__t' }, 'Ajustes del emailing' ) ) );
			D.rows.forEach( ( r, ri ) => {
				tree.append( node( r.id, 'row', 'Fila ' + ( ri + 1 ) + ' · ' + r.columns.map( ( c ) => Math.round( c.width ) + '%' ).join( '/' ), 'row', 'layers', [ 'Subir fila', 'Bajar fila' ] ) );
				r.columns.forEach( ( c, ci ) => {
					if ( r.columns.length > 1 ) tree.append( node( c.id, 'col', 'Columna ' + ( ci + 1 ), 'col', 'columns', [ 'Mover a la izquierda', 'Mover a la derecha' ] ) );
					c.blocks.forEach( ( b ) => tree.append( node( b.id, 'block', label( b ), r.columns.length > 1 ? 'block2' : 'block', BLOCKS[ b.type ][ 1 ], [ 'Subir', 'Bajar' ] ) ) );
					if ( ! c.blocks.length ) tree.append( h( 'div', { class: 'bxm-node bxm-node--empty' + ( r.columns.length > 1 ? ' bxm-node--block2' : ' bxm-node--block' ), role: 'button', tabindex: 0, onclick: () => select( { kind: 'col', id: c.id } ) }, 'Columna vacía · seleccione y agregue' ) );
				} );
			} );
			if ( ! D.rows.length ) tree.append( h( 'p', { class: 'bxc-help' }, 'Sin filas. Agregue una fila para comenzar.' ) );
		}

		// --- Panel de propiedades
		function section( title, ...kids ) { return h( 'div', { class: 'bxm-sec' }, h( 'div', { class: 'bxm-panel__title' }, title ), ...kids.filter( Boolean ) ); }
		function renderProps() {
			B.clear( props );
			const f = sel.id ? find( sel.id ) : null;
			if ( ! f ) {
				sel = { kind: 'settings' };
				const s = D.settings;
				const utm = B.utmEditor( { url: doc.general_url, utm: doc.utm, custom: doc.custom_params, inherit: doc.inherit_campaign, campaignId: doc.campaign_id, urlLabel: 'URL general', onChange: () => { const v = utm.getValue(); const same = v.url === doc.general_url && JSON.stringify( v.utm ) === JSON.stringify( Object.fromEntries( Object.entries( doc.utm || {} ).filter( ( [ , x ] ) => x ) ) ) && JSON.stringify( v.custom ) === JSON.stringify( doc.custom_params || [] ) && v.inherit === doc.inherit_campaign; if ( same ) return; doc.general_url = v.url; doc.utm = v.utm; doc.custom_params = v.custom; doc.inherit_campaign = v.inherit; changed( false ); } } );
				const camp = B.recordPicker( { module: 'campaigns', name: 'campaign_id', value: doc.campaign_id, label: 'Campaña', emptyLabel: '— Sin campaña —' } );
				camp.addEventListener( 'change', ( e ) => { if ( e.target.name === 'campaign_id' ) { doc.campaign_id = Number( e.target.value ) || 0; utm.setCampaign( doc.campaign_id ); changed( false ); } } );
				const client = B.clientPicker( { value: doc.client_id } );
				client.addEventListener( 'change', ( e ) => { if ( e.target.name === 'client_id' ) { doc.client_id = Number( e.target.value ) || 0; dirty = true; dirtyEl.textContent = 'Cambios sin guardar'; } } );
				props.append(
					section( 'Emailing',
						textCtl( 'Nombre', doc.name, ( v ) => { doc.name = v; changed( false ); } ),
						textCtl( 'Asunto', doc.subject, ( v ) => { doc.subject = v; changed( false ); }, { maxlength: 200 } ),
						textCtl( 'Texto de vista previa (preheader)', doc.preheader, ( v ) => { doc.preheader = v; changed( false ); }, { maxlength: 200 } ),
						selCtl( 'Estado', doc.status, Object.fromEntries( Object.entries( STATUSES ).map( ( [ k, [ , l ] ] ) => [ k, l ] ) ), ( v ) => { doc.status = v; dirty = true; dirtyEl.textContent = 'Cambios sin guardar'; } ),
						h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Fecha de envío' ), ( () => { const i = h( 'input', { class: 'bxc-input', type: 'date', value: doc.send_date || '' } ); i.onchange = () => { doc.send_date = i.value; dirty = true; dirtyEl.textContent = 'Cambios sin guardar'; }; return i; } )() ),
						client, camp ),
					section( 'URL general y UTM', h( 'p', { class: 'bxc-help', style: { marginTop: 0 } }, 'Destino por defecto de imágenes, botones y enlaces sin URL propia.' ), utm ),
					section( 'Diseño general',
						numCtl( 'Ancho (px)', s.width, ( v ) => { s.width = v; changed( false ); }, { min: 480, max: 800, step: 10 } ),
						colorCtl( 'Fondo exterior', s.bg_color, ( v ) => { s.bg_color = v || '#ffffff'; changed( false ); }, false ),
						colorCtl( 'Fondo del contenido', s.content_bg, ( v ) => { s.content_bg = v || '#ffffff'; changed( false ); }, false ),
						selCtl( 'Tipografía', s.font, FONTS, ( v ) => { s.font = v; changed( false ); } ),
						numCtl( 'Tamaño de texto (px)', s.font_size, ( v ) => { s.font_size = v; changed( false ); }, { min: 10, max: 32 } ),
						numCtl( 'Interlineado', s.line_height, ( v ) => { s.line_height = v; changed( false ); }, { min: 1, max: 3, step: 0.1 } ),
						colorCtl( 'Color de texto', s.text_color, ( v ) => { s.text_color = v || '#1f2937'; changed( false ); }, false ),
						colorCtl( 'Color de enlaces', s.link_color, ( v ) => { s.link_color = v || '#2563eb'; changed( false ); }, false ) ),
					section( 'Organización', textCtl( 'Etiquetas', ( doc.tags || [] ).join( ', ' ), ( v ) => { doc.tags = v; dirty = true; } ), h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'Notas internas' ), ( () => { const t = h( 'textarea', { class: 'bxc-textarea' } ); t.value = doc.notes || ''; t.oninput = () => { doc.notes = t.value; dirty = true; }; return t; } )() ) ) );
				return;
			}
			const up = () => changed( false );
			const del = h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxm-del', onclick: () => act( sel.id, 'del' ) }, icon( 'trash', 14 ), 'Eliminar' );
			const dup = h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', onclick: () => act( sel.id, 'dup' ) }, icon( 'copy', 14 ), 'Duplicar' );
			const headRow = ( t ) => h( 'div', { class: 'bxm-props__head' }, h( 'strong', null, t ), h( 'span', null, dup, del ) );
			if ( f.kind === 'row' ) {
				const r = f.row;
				props.append( headRow( 'Fila ' + ( f.ri + 1 ) ),
					section( 'Columnas', h( 'div', { class: 'bxm-layouts' }, LAYOUTS.map( ( l ) => h( 'button', { type: 'button', class: 'bxm-layout', 'aria-label': 'Distribuir en ' + l.map( ( w ) => Math.round( w ) + '%' ).join( ', ' ), onclick: () => {
						while ( r.columns.length < l.length ) r.columns.push( { id: uid(), width: 0, bg_color: '', padding: [ 0, 0, 0, 0 ], valign: 'top', height: 0, blocks: [] } );
						while ( r.columns.length > l.length ) { const gone = r.columns.pop(); r.columns[ r.columns.length - 1 ].blocks.push( ...gone.blocks ); }
						r.columns.forEach( ( c, i ) => { c.width = l[ i ]; } );
						changed(); renderProps();
					} }, l.map( ( w ) => h( 'span', { style: { flex: w } } ) ) ) ) ), h( 'p', { class: 'bxc-help', style: { margin: '6px 0 0' } }, 'Al reducir columnas, su contenido pasa a la anterior.' ) ),
					section( 'Fondo y espaciado', colorCtl( 'Color de fondo', r.bg_color, ( v ) => { r.bg_color = v; up(); } ), padCtl( 'Margen interior (px)', r.padding, ( v ) => { r.padding = v; up(); } ), numCtl( 'Alto mínimo (px, 0 = automático)', r.height, ( v ) => { r.height = v; up(); }, { min: 0, max: 1500 } ) ),
					section( 'Móvil', checkCtl( 'Apilar columnas en móvil', r.stack_mobile, ( v ) => { r.stack_mobile = v; up(); } ) ) );
				return;
			}
			if ( f.kind === 'col' ) {
				const c = f.col;
				const others = f.row.columns.filter( ( x ) => x !== c );
				props.append( headRow( 'Columna ' + ( f.ci + 1 ) + ' de la fila ' + ( f.ri + 1 ) ),
					section( 'Tamaño',
						f.row.columns.length > 1 ? numCtl( 'Ancho (%)', Math.round( c.width * 100 ) / 100, ( v ) => {
							v = Math.max( 5, Math.min( 95 - ( others.length - 1 ) * 5, v ) );
							const rest = others.reduce( ( a, x ) => a + x.width, 0 ) || 1;
							others.forEach( ( x ) => { x.width = Math.max( 5, x.width * ( 100 - v ) / rest ); } );
							c.width = v; changed();
						}, { min: 5, max: 95 } ) : h( 'p', { class: 'bxc-help' }, 'Columna única (100 %).' ),
						numCtl( 'Alto mínimo (px, 0 = automático)', c.height, ( v ) => { c.height = v; up(); }, { min: 0, max: 1500 } ),
						selCtl( 'Alineación vertical', c.valign, { top: 'Arriba', middle: 'Centro', bottom: 'Abajo' }, ( v ) => { c.valign = v; up(); } ) ),
					section( 'Fondo y espaciado', colorCtl( 'Color de fondo', c.bg_color, ( v ) => { c.bg_color = v; up(); } ), padCtl( 'Margen interior (px)', c.padding, ( v ) => { c.padding = v; up(); } ) ),
					section( 'Contenido', h( 'div', { class: 'bxm-palette' }, Object.entries( BLOCKS ).map( ( [ t, [ l, ic ] ] ) => h( 'button', { type: 'button', class: 'bxm-pal', onclick: () => addBlock( t ) }, icon( ic, 16 ), l ) ) ) ) );
				return;
			}
			const b = f.block;
			const common = section( 'Espaciado y fondo', padCtl( 'Margen interior (px)', b.padding, ( v ) => { b.padding = v; up(); } ), b.type !== 'spacer' ? colorCtl( 'Color de fondo', b.bg_color, ( v ) => { b.bg_color = v; up(); } ) : null, checkCtl( 'Ocultar en móvil', b.hide_mobile, ( v ) => { b.hide_mobile = v; up(); } ) );
			const utmC = textCtl( 'utm_content propio (opcional)', b.utm_content, ( v ) => { b.utm_content = v; up(); }, { placeholder: 'boton-principal' } );
			props.append( headRow( BLOCKS[ b.type ][ 0 ] ) );
			if ( b.type === 'text' ) {
				props.append( section( 'Texto', richText( b.html, ( v ) => { b.html = v; changed( false ); clearTimeout( renderTree.t ); renderTree.t = setTimeout( renderTree, 600 ); } ) ),
					section( 'Tipografía', selCtl( 'Fuente', b.font, Object.assign( { '': 'La del emailing' }, FONTS ), ( v ) => { b.font = v; up(); } ), numCtl( 'Tamaño (px, 0 = general)', b.size, ( v ) => { b.size = v; up(); }, { min: 0, max: 72 } ), numCtl( 'Interlineado (0 = general)', b.line_height, ( v ) => { b.line_height = v; up(); }, { min: 0, max: 3, step: 0.1 } ), colorCtl( 'Color', b.color, ( v ) => { b.color = v; up(); } ), alignCtl( b.align, ( v ) => { b.align = v; up(); } ) ),
					section( 'Enlace del bloque', linkCtl( b.link, ( v ) => { b.link = v === '' ? '' : v; up(); }, true ), utmC ), common );
			} else if ( b.type === 'image' ) {
				const prev = h( 'div', { class: 'bxm-imgprev' } );
				const showPrev = () => { B.clear( prev ).append( b.src ? h( 'img', { src: b.src, alt: '' } ) : h( 'span', { class: 'bxc-muted bxc-small' }, 'Sin imagen' ) ); };
				showPrev();
				const srcIn = h( 'input', { class: 'bxc-input', type: 'url', value: b.asset_id ? '' : b.src, placeholder: 'https://…/imagen.jpg', 'aria-label': 'URL de la imagen' } );
				srcIn.addEventListener( 'change', () => { b.src = srcIn.value.trim(); b.asset_id = 0; showPrev(); up(); } );
				const pick = h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--secondary bxc-btn--sm' }, icon( 'image', 14 ), B.moduleActive( 'assets' ) ? 'Elegir de Recursos' : 'Indicar URL' );
				pick.onclick = async () => {
					const a = await B.pickAsset( { kind: 'visual', requirePublic: true, title: 'Imagen del emailing' } );
					if ( ! a ) return;
					b.src = a.url; b.asset_id = a.asset_id || 0;
					if ( ! b.alt && a.name ) b.alt = a.name;
					if ( a.width && a.height ) { b.width = b.width || 0; b.height = b.width ? Math.round( a.height * b.width / a.width ) : 0; }
					srcIn.value = b.asset_id ? '' : b.src;
					showPrev(); renderProps(); changed();
				};
				props.append( section( 'Imagen', prev, h( 'div', { class: 'bxc-row', style: { gap: '6px', flexWrap: 'wrap' } }, pick, b.asset_id ? h( 'span', { class: 'bxc-badge' }, 'Desde Recursos' ) : null ), h( 'div', { class: 'bxc-field' }, h( 'span', { class: 'bxc-label' }, 'o URL de la imagen' ), srcIn ),
					textCtl( 'Texto alternativo', b.alt, ( v ) => { b.alt = v; changed(); }, { maxlength: 250 } ) ),
					section( 'Tamaño y posición', numCtl( 'Ancho (px, 0 = ancho de la columna)', b.width, ( v ) => { b.width = v; up(); }, { min: 0, max: 800 } ), numCtl( 'Alto (px, 0 = proporcional)', b.height, ( v ) => { b.height = v; up(); }, { min: 0, max: 2000 } ), alignCtl( b.align, ( v ) => { b.align = v; up(); } ), checkCtl( 'Ancho completo en móvil (responsive)', b.fluid, ( v ) => { b.fluid = v; up(); } ) ),
					section( 'Enlace', linkCtl( b.link, ( v ) => { b.link = v; up(); }, true ), utmC ), common );
			} else if ( b.type === 'button' ) {
				props.append( section( 'Botón', textCtl( 'Texto', b.text, ( v ) => { b.text = v; changed(); }, { maxlength: 80 } ), linkCtl( b.link, ( v ) => { b.link = v; up(); }, false ), utmC ),
					section( 'Estilo', colorCtl( 'Fondo', b.bg, ( v ) => { b.bg = v || '#2563eb'; up(); }, false ), colorCtl( 'Texto', b.color, ( v ) => { b.color = v || '#ffffff'; up(); }, false ), numCtl( 'Tamaño de letra (px)', b.size, ( v ) => { b.size = v; up(); }, { min: 10, max: 32 } ), numCtl( 'Radio de esquinas (px)', b.radius, ( v ) => { b.radius = v; up(); }, { min: 0, max: 40 } ), padCtl( 'Relleno del botón (px)', b.btn_padding, ( v ) => { b.btn_padding = v; up(); } ), alignCtl( b.align, ( v ) => { b.align = v; up(); } ), checkCtl( 'Ancho completo', b.full, ( v ) => { b.full = v; up(); } ) ), common );
			} else if ( b.type === 'divider' ) {
				props.append( section( 'Separador', colorCtl( 'Color', b.color, ( v ) => { b.color = v || '#e5e7eb'; up(); }, false ), numCtl( 'Grosor (px)', b.thickness, ( v ) => { b.thickness = v; up(); }, { min: 1, max: 10 } ), numCtl( 'Ancho (%)', b.width, ( v ) => { b.width = v; up(); }, { min: 10, max: 100 } ), alignCtl( b.align, ( v ) => { b.align = v; up(); } ) ), common );
			} else {
				props.append( section( 'Espacio', numCtl( 'Alto (px)', b.height, ( v ) => { b.height = v; up(); }, { min: 4, max: 300 } ) ), common );
			}
		}

		// --- Vista previa y validación
		function markSel() {
			const d = frame.contentDocument;
			if ( ! d ) return;
			d.querySelectorAll( '[data-bx-sel]' ).forEach( ( x ) => x.removeAttribute( 'data-bx-sel' ) );
			if ( sel.id ) {
				const t = d.querySelector( '[data-bx-id="' + sel.id + '"]' );
				if ( t ) { t.setAttribute( 'data-bx-sel', '' ); if ( t.scrollIntoView && ! inView( t ) ) t.scrollIntoView( { block: 'center' } ); }
			}
		}
		const inView = ( el ) => { const r = el.getBoundingClientRect(); return r.top >= 0 && r.bottom <= frame.clientHeight; };
		function renderReport( v ) {
			lastValidation = v || {};
			B.clear( vBadge ).append( B.statusBadge( lastValidation.state || 'invalid', VSTATES ) );
			B.clear( report ).append( h( 'div', { class: 'bxm-panel__title' }, 'Validación del HTML' ),
				h( 'div', { class: 'bxc-small bxc-muted' }, lastValidation.stats ? ( ( lastValidation.stats.size / 1024 ).toFixed( 1 ) + ' KB · ' + lastValidation.stats.images + ' imágenes · ' + lastValidation.stats.links + ' enlaces' ) : '' ),
				( lastValidation.errors || [] ).length ? h( 'ul', { class: 'bxm-list bxm-list--err' }, lastValidation.errors.map( ( m ) => h( 'li', null, m ) ) ) : null,
				( lastValidation.warnings || [] ).length ? h( 'ul', { class: 'bxm-list bxm-list--warn' }, lastValidation.warnings.map( ( m ) => h( 'li', null, m ) ) ) : null,
				h( 'details', null, h( 'summary', { class: 'bxc-small' }, 'Comprobaciones superadas (' + ( lastValidation.passed || [] ).length + ')' ), h( 'ul', { class: 'bxm-list bxm-list--ok' }, ( lastValidation.passed || [] ).map( ( m ) => h( 'li', null, m ) ) ) ) );
		}
		let seq = 0;
		let scrollY = 0;
		const refresh = B.debounce( async () => {
			const my = ++seq;
			try {
				const r = await api( 'emms/render', { method: 'POST', body: Object.assign( {}, doc, { design: D } ) } );
				if ( my !== seq ) return;
				scrollY = frame.contentWindow ? frame.contentWindow.scrollY : 0;
				frame.srcdoc = r.preview;
				renderReport( r.validation );
			} catch ( e ) {
				if ( my === seq ) B.clear( report ).append( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
			}
		}, 350 );
		frame.addEventListener( 'load', () => {
			const d = frame.contentDocument;
			if ( ! d ) return;
			if ( scrollY ) frame.contentWindow.scrollTo( 0, scrollY );
			d.addEventListener( 'click', ( e ) => {
				e.preventDefault();
				const t = e.target.closest( '[data-bx-id]' );
				if ( ! t ) return;
				const f = find( t.getAttribute( 'data-bx-id' ) );
				if ( f ) select( { kind: f.kind, id: t.getAttribute( 'data-bx-id' ) } );
			} );
			d.addEventListener( 'mouseover', ( e ) => { d.querySelectorAll( '[data-bx-hover]' ).forEach( ( x ) => x.removeAttribute( 'data-bx-hover' ) ); const t = e.target.closest( '[data-bx-id]' ); if ( t ) t.setAttribute( 'data-bx-hover', '' ); } );
			markSel();
		} );

		async function save() {
			await B.withLoading( saveBtn, async () => {
				try {
					const body = Object.assign( {}, doc, { design: D } );
					const r = await api( 'emms/items/' + rec.id, { method: 'PUT', body } );
					dirty = false;
					dirtyEl.textContent = 'Guardado ' + fmt.datetime( r.updated_at );
					renderReport( r.validation );
					B.toast( 'Emailing guardado.', 'success' );
				} catch ( e ) { B.errorToast( e ); }
			} );
		}
		saveBtn.onclick = save;
		const onKey = ( e ) => { if ( ( e.ctrlKey || e.metaKey ) && e.key === 's' ) { e.preventDefault(); save(); } };
		const onUnload = ( e ) => { if ( dirty ) { e.preventDefault(); e.returnValue = ''; } };
		document.addEventListener( 'keydown', onKey );
		window.addEventListener( 'beforeunload', onUnload );
		ctx.onCleanup( () => { document.removeEventListener( 'keydown', onKey ); window.removeEventListener( 'beforeunload', onUnload ); } );

		renderTree();
		renderProps();
		renderReport( lastValidation );
		refresh();
	} } );

	/* ---------- Ficha ---------- */
	B.registerView( 'emms/:id', { title: 'Emailing', async render( ctx ) {
		const el = ctx.el;
		const e = await api( 'emms/items/' + ctx.params.id );
		ctx.setTitle( e.name );
		const actions = [];
		if ( canEdit() ) actions.push( h( 'a', { class: 'bxc-btn', href: B.routeHref( 'emms/' + e.id + '/edit' ), 'data-route': 'emms/' + e.id + '/edit' }, icon( 'edit', 16 ), 'Abrir editor' ) );
		actions.push( ...B.renderRecordActions( 'emms', e ) );
		const more = [ { label: 'Descargar HTML', icon: 'download', onClick: () => { window.location.href = B.restUrl( 'emms/items/' + e.id + '/html', { download: 1 } ); } } ];
		if ( canEdit() ) {
			more.push( { label: 'Duplicar', icon: 'copy', onClick: async () => { try { const r = await api( 'emms/items/' + e.id + '/duplicate', { method: 'POST' } ); B.navigate( r.route ); } catch ( x ) { B.errorToast( x ); } } } );
			more.push( e.status === 'archived' ? { label: 'Restaurar', icon: 'refresh', onClick: async () => { await api( 'emms/items/' + e.id, { method: 'PUT', body: { status: 'draft' } } ); B.navigate( e.route, { replace: true } ); } } : { label: 'Archivar', icon: 'archive', onClick: async () => { await api( 'emms/items/' + e.id, { method: 'PUT', body: { status: 'archived' } } ); B.navigate( e.route, { replace: true } ); } } );
		}
		if ( B.can( 'bxc_emms_delete' ) ) more.push( 'sep', { label: 'Eliminar', icon: 'trash', danger: true, onClick: async () => { if ( ! await B.confirm( { title: 'Eliminar emailing', message: '"' + e.name + '" y su vista pública se eliminarán definitivamente.', confirmLabel: 'Eliminar', danger: true } ) ) return; try { await api( 'emms/items/' + e.id, { method: 'DELETE' } ); B.navigate( 'emms' ); } catch ( x ) { B.errorToast( x ); } } } );
		actions.push( B.dropdown( { iconName: 'menu', ariaLabel: 'Más acciones', items: more, btnClass: 'bxc-btn bxc-btn--secondary bxc-btn--icon' } ) );
		el.appendChild( B.pageHead( { title: e.name, subtitle: [ e.subject || 'Sin asunto', e.client_name, e.campaign_name ].filter( Boolean ).join( ' · ' ), breadcrumb: [ { label: 'Emailings', route: 'emms' }, { label: e.name } ], actions } ) );

		const frame = h( 'iframe', { class: 'bxm-frame bxm-frame--detail', title: 'Emailing: ' + e.name, sandbox: 'allow-popups allow-popups-to-escape-sandbox' } );
		api( 'emms/items/' + e.id + '/html' ).then( ( r ) => { frame.srcdoc = r.html; } ).catch( B.errorToast );
		const dev = h( 'div', { class: 'bxm-device', 'data-device': 'desktop' }, frame );
		const devBtns = h( 'div', { class: 'bxc-btn-group' }, [ [ 'desktop', 'Escritorio' ], [ 'mobile', 'Móvil' ] ].map( ( [ v, l ] ) => h( 'button', { type: 'button', class: 'bxc-btn bxc-btn--sm' + ( v === 'desktop' ? '' : ' bxc-btn--secondary' ), onclick: ( ev ) => { dev.dataset.device = v; devBtns.querySelectorAll( 'button' ).forEach( ( x ) => x.classList.add( 'bxc-btn--secondary' ) ); ev.currentTarget.classList.remove( 'bxc-btn--secondary' ); } }, l ) ) );
		const v = e.validation || {};
		const list = ( arr, cls ) => arr && arr.length ? h( 'ul', { class: 'bxm-list bxm-list--' + cls }, arr.map( ( m ) => h( 'li', null, m ) ) ) : null;
		const side = h( 'div', { class: 'bxc-stack' },
			h( 'div', { class: 'bxc-card bxc-stack' },
				h( 'div', { class: 'bxc-row bxc-between' }, h( 'h2', { class: 'bxc-h3' }, 'Estado' ), B.statusBadge( e.status, STATUSES ) ),
				h( 'dl', { class: 'bxc-dl' },
					h( 'dt', null, 'Asunto' ), h( 'dd', null, e.subject || '—' ),
					h( 'dt', null, 'Vista previa' ), h( 'dd', null, e.preheader || '—' ),
					h( 'dt', null, 'URL general' ), h( 'dd', { class: 'bxc-mono', style: { wordBreak: 'break-all' } }, e.final_url ? h( 'a', { href: e.final_url, target: '_blank', rel: 'noopener noreferrer' }, e.final_url ) : '—' ),
					h( 'dt', null, 'Fecha de envío' ), h( 'dd', null, e.send_date ? fmt.date( e.send_date ) : '—' ),
					h( 'dt', null, 'Modificado' ), h( 'dd', null, fmt.datetime( e.updated_at ) ) ),
				h( 'div', { class: 'bxc-btn-group', style: { flexWrap: 'wrap' } },
					h( 'a', { class: 'bxc-btn bxc-btn--secondary', href: B.restUrl( 'emms/items/' + e.id + '/html', { download: 1 } ) }, icon( 'code', 16 ), 'HTML' ),
					h( 'a', { class: 'bxc-btn', href: B.restUrl( 'emms/items/' + e.id + '/zip' ) }, icon( 'download', 16 ), 'ZIP' ) ) ),
			h( 'div', { class: 'bxc-card bxc-stack' }, h( 'div', { class: 'bxc-row bxc-between' }, h( 'h2', { class: 'bxc-h3' }, 'Validación' ), B.statusBadge( v.state || 'invalid', VSTATES ) ),
				v.stats ? h( 'div', { class: 'bxc-small bxc-muted' }, ( v.stats.size / 1024 ).toFixed( 1 ) + ' KB · ' + v.stats.images + ' imágenes · ' + v.stats.links + ' enlaces · ' + v.stats.tables + ' tablas' ) : null,
				list( v.errors, 'err' ), list( v.warnings, 'warn' ),
				h( 'details', null, h( 'summary', { class: 'bxc-small' }, 'Comprobaciones superadas (' + ( v.passed || [] ).length + ')' ), list( v.passed, 'ok' ) ) ),
			canEdit() ? h( 'div', { class: 'bxc-card' }, B.publicLinkPanel( { base: 'emms', record: e, label: 'URL pública de visualización' } ) ) : null );
		el.appendChild( h( 'div', { class: 'bxm-detail' }, h( 'div', { class: 'bxc-card bxc-stack' }, h( 'div', { class: 'bxc-row bxc-between' }, h( 'h2', { class: 'bxc-h3' }, 'Vista previa' ), devBtns ), h( 'div', { class: 'bxm-stage bxm-stage--detail' }, dev ) ), side ) );
		el.appendChild( h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Historial' ) ) );
		el.appendChild( B.historyList( 'emms', e.id ) );
	} } );
}( window.BXC ) );
