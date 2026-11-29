/* BXC Core — Vista: Archivos generados (Media Manager) */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const modName = ( id ) => id === 'core' ? 'Core' : ( B.modules.find( ( m ) => m.id === id ) || {} ).name || id;
	B.registerView( 'media', {
		title: 'Archivos',
		render( ctx ) {
			ctx.el.appendChild( B.pageHead( { title: 'Archivos', subtitle: 'Archivos generados por las aplicaciones: imágenes, ZIP, PDF y más.' } ) );
			const thumb = ( m ) => m.thumb_url ? h( 'img', { src: m.thumb_url, alt: '', loading: 'lazy', decoding: 'async' } ) : icon( m.mime.startsWith( 'image' ) ? 'image' : 'folder', 36 );
			const actions = ( m, list ) => [
				h( 'a', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', href: m.download, 'aria-label': 'Descargar', 'data-bxc-tooltip': 'Descargar' }, icon( 'download', 16 ) ),
				B.can( 'bxc_manage_media' ) ? h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm bxc-btn--icon', type: 'button', 'aria-label': 'Eliminar', 'data-bxc-tooltip': 'Eliminar', onclick: async () => {
					if ( ! await B.confirm( { title: 'Eliminar archivo', message: '¿Eliminar "' + m.title + '"? Esta acción no se puede deshacer.', confirmLabel: 'Eliminar', danger: true } ) ) return;
					try { await api( 'media/' + m.id, { method: 'DELETE' } ); B.toast( 'Archivo eliminado.', 'success' ); list.reload(); } catch ( e ) { B.errorToast( e ); }
				} }, icon( 'trash', 16 ) ) : null,
			];
			ctx.el.appendChild( B.dataList( {
				endpoint: 'media',
				view: 'grid',
				filters: [
					{ name: 'module', label: 'Todas las aplicaciones', options: [ { value: 'core', label: 'Core' } ].concat( B.modules.map( ( m ) => ( { value: m.id, label: m.name } ) ) ) },
					{ name: 'type', label: 'Todos los tipos', options: [ { value: 'image', label: 'Imágenes' }, { value: 'application/zip', label: 'ZIP' }, { value: 'application/pdf', label: 'PDF' }, { value: 'text', label: 'Texto/HTML' } ] },
				],
				tile: ( m, list ) => h( 'div', { class: 'bxc-tile' }, h( 'div', { class: 'bxc-tile__thumb' }, thumb( m ) ), h( 'div', { class: 'bxc-tile__body' }, h( 'div', { class: 'bxc-tile__title', title: m.title }, m.title ), h( 'div', { class: 'bxc-tile__meta' }, modName( m.module ) + ' · ' + fmt.bytes( m.size ) + ' · ' + fmt.date( m.created_at ) ) ), h( 'div', { class: 'bxc-tile__actions' }, actions( m, list ) ) ),
				columns: [
					{ key: 'title', label: 'Archivo', render: ( m ) => h( 'div', { class: 'bxc-row', style: { flexWrap: 'nowrap' } }, h( 'div', { class: 'bxc-tile__thumb', style: { width: '48px', aspectRatio: '1', borderRadius: '6px' } }, thumb( m ) ), m.title ) },
					{ key: 'module', label: 'Aplicación', render: ( m ) => modName( m.module ) },
					{ key: 'size', label: 'Tamaño', num: true, render: ( m ) => fmt.bytes( m.size ) },
					{ key: 'created_at', label: 'Fecha', render: ( m ) => fmt.date( m.created_at ) },
					{ key: 'a', label: '', render: ( m, list ) => h( 'div', { class: 'bxc-btn-group' }, actions( m, list ) ) },
				],
				empty: { icon: 'image', title: 'Sin archivos', text: 'Los archivos que generen las aplicaciones aparecerán aquí.' },
			} ) );
		},
	} );
}( window.BXC ) );
