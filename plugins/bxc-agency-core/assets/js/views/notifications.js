/* BXC Core — Vista: Centro de notificaciones */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	const LEVELS = [ { value: 'critical', label: 'Crítico' }, { value: 'warning', label: 'Advertencia' }, { value: 'success', label: 'Satisfactorio' }, { value: 'info', label: 'Informativo' } ];
	B.registerView( 'notifications', {
		title: 'Notificaciones',
		render( ctx ) {
			const el = ctx.el;
			let list;
			const readAll = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', onclick: () => B.withLoading( readAll, async () => {
				try { await api( 'notifications/read-all', { method: 'POST' } ); B.setUnread( 0 ); list.reload(); } catch ( e ) { B.errorToast( e ); }
			} ) }, icon( 'check', 16 ), 'Marcar todas como leídas' );
			el.appendChild( B.pageHead( { title: 'Notificaciones', subtitle: 'Alertas e información de todas las aplicaciones.', actions: [ readAll ] } ) );
			const tabs = h( 'div', { class: 'bxc-tabs', role: 'tablist' } );
			const holder = h( 'div' );
			const t1 = h( 'button', { class: 'bxc-tab', role: 'tab', 'aria-selected': 'true' }, 'Bandeja' );
			const t2 = h( 'button', { class: 'bxc-tab', role: 'tab', 'aria-selected': 'false' }, 'Preferencias' );
			tabs.append( t1, t2 );
			el.append( tabs, holder );

			function inbox() {
				t1.setAttribute( 'aria-selected', 'true' );
				t2.setAttribute( 'aria-selected', 'false' );
				list = B.dataList( {
					endpoint: 'notifications', search: false,
					filters: [ { name: 'level', label: 'Todos los niveles', options: LEVELS }, { name: 'unread', label: 'Leídas y no leídas', options: [ { value: '1', label: 'Solo no leídas' } ] } ],
					columns: [
						{ key: 'level', label: 'Nivel', render: ( n ) => B.statusBadge( n.level ) },
						{ key: 'title', label: 'Notificación', render: ( n ) => h( 'div', { style: { fontWeight: n.read_at ? 400 : 600 } }, n.title, n.occurrences > 1 ? h( 'span', { class: 'bxc-badge', style: { marginLeft: '6px' } }, '×' + n.occurrences ) : null, n.message ? h( 'div', { class: 'bxc-small bxc-muted', style: { fontWeight: 400 } }, n.message ) : null ) },
						{ key: 'module', label: 'Origen', render: ( n ) => n.module === 'core' ? 'Core' : ( B.modules.find( ( m ) => m.id === n.module ) || {} ).name || n.module },
						{ key: 'updated_at', label: 'Fecha', render: ( n ) => fmt.datetime( n.updated_at ) },
						{ key: 'a', label: '', render: ( n ) => h( 'div', { class: 'bxc-btn-group' },
							n.link ? h( 'a', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', href: n.link, 'data-route': n.link.startsWith( '/' ) ? n.link.replace( B.boot.base, '' ).replace( /^\//, '' ) : null }, 'Ver' ) : null,
							n.read_at ? null : h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', onclick: async () => { try { const r = await api( 'notifications/' + n.id + '/read', { method: 'POST' } ); B.setUnread( r.unread ); list.reload(); } catch ( e ) { B.errorToast( e ); } } }, 'Marcar leída' ) ) },
					],
					empty: { icon: 'bell', title: 'Sin notificaciones', text: 'Aquí verá las alertas de monitoreo, tareas y demás aplicaciones.' },
				} );
				B.clear( holder ).appendChild( list );
			}
			async function prefs() {
				t1.setAttribute( 'aria-selected', 'false' );
				t2.setAttribute( 'aria-selected', 'true' );
				B.clear( holder ).appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
				const p = await api( 'notifications/preferences' );
				const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, 'Guardar preferencias' );
				const form = h( 'form', { class: 'bxc-card bxc-stack', style: { maxWidth: '640px' } },
					h( 'h2', { class: 'bxc-h3' }, 'Enviar por correo' ),
					h( 'div', { class: 'bxc-stack', style: { gap: '8px' } }, LEVELS.map( ( l ) => h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', name: 'email_' + l.value, checked: p.email_levels.includes( l.value ) } ), l.label ) ) ),
					h( 'hr', { class: 'bxc-divider' } ),
					h( 'h2', { class: 'bxc-h3' }, 'Silenciar aplicaciones' ),
					h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'Las alertas críticas se entregan siempre.' ),
					B.modules.length ? h( 'div', { class: 'bxc-stack', style: { gap: '8px' } }, B.modules.map( ( m ) => h( 'label', { class: 'bxc-check' }, h( 'input', { type: 'checkbox', name: 'mute_' + m.id, checked: p.muted_modules.includes( m.id ) } ), m.name ) ) ) : h( 'p', { class: 'bxc-muted' }, 'No hay aplicaciones activas.' ),
					h( 'div', { class: 'bxc-form-actions' }, save )
				);
				form.addEventListener( 'submit', ( e ) => {
					e.preventDefault();
					const d = B.formData( form );
					const body = { email_levels: LEVELS.filter( ( l ) => d[ 'email_' + l.value ] ).map( ( l ) => l.value ), muted_modules: B.modules.filter( ( m ) => d[ 'mute_' + m.id ] ).map( ( m ) => m.id ) };
					B.withLoading( save, async () => { try { await api( 'notifications/preferences', { method: 'PUT', body } ); B.toast( 'Preferencias guardadas.', 'success' ); } catch ( err ) { B.errorToast( err ); } } );
				} );
				B.clear( holder ).appendChild( form );
			}
			t1.onclick = inbox;
			t2.onclick = () => prefs().catch( B.errorToast );
			inbox();
		},
	} );
}( window.BXC ) );
