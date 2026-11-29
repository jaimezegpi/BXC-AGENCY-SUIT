/* BXC Core — Vista: Configuración, acceso de usuarios y estado de módulos */
( function ( B ) {
	const { h, icon, api } = B;
	B.registerView( 'settings', {
		title: 'Configuración',
		render( ctx ) {
			const el = ctx.el;
			el.appendChild( B.pageHead( { title: 'Configuración', subtitle: 'Ajustes globales de la suite.' } ) );
			const tabs = h( 'div', { class: 'bxc-tabs', role: 'tablist' } );
			const holder = h( 'div' );
			const defs = [ [ 'general', 'General', general ], [ 'access', 'Acceso de usuarios', access ], [ 'modules', 'Módulos', modules ] ];
			const btns = defs.map( ( [ id, label, fn ] ) => h( 'button', { class: 'bxc-tab', role: 'tab', 'data-id': id, onclick: () => select( id ) }, label ) );
			tabs.append( ...btns );
			el.append( tabs, holder );
			function select( id ) {
				btns.forEach( ( b ) => b.setAttribute( 'aria-selected', String( b.dataset.id === id ) ) );
				B.clear( holder ).appendChild( h( 'div', { class: 'bxc-loading-block' }, h( 'div', { class: 'bxc-spinner' } ) ) );
				Promise.resolve( defs.find( ( d ) => d[ 0 ] === id )[ 2 ]() ).then( ( node ) => B.clear( holder ).appendChild( node ) ).catch( ( e ) => B.clear( holder ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) ) );
			}

			async function general() {
				const s = await api( 'settings' );
				const save = h( 'button', { class: 'bxc-btn', type: 'submit' }, 'Guardar' );
				const num = ( name, label, help ) => B.field( { label, name, type: 'number', value: s[ name ], help, attrs: { min: 1 } } );
				const form = h( 'form', { class: 'bxc-card bxc-stack' },
					h( 'h2', { class: 'bxc-h3' }, 'Identidad' ),
					h( 'div', { class: 'bxc-form-grid' }, B.field( { label: 'Nombre de la suite', name: 'brand_name', value: s.brand_name } ), B.field( { label: 'Ruta del Front-End', name: 'base_slug', value: s.base_slug, help: 'Ej.: bxc-agency → ' + location.origin + '/bxc-agency' } ) ),
					h( 'hr', { class: 'bxc-divider' } ),
					h( 'h2', { class: 'bxc-h3' }, 'Rendimiento' ),
					h( 'div', { class: 'bxc-form-grid' }, num( 'per_page', 'Elementos por página', 'Paginación desde servidor' ), num( 'max_per_page', 'Máximo por página', 'Límite duro (≤ 200)' ), num( 'summary_cache_seconds', 'Caché de resúmenes (s)' ), num( 'rate_limit_per_minute', 'Solicitudes API por minuto y usuario' ) ),
					h( 'hr', { class: 'bxc-divider' } ),
					h( 'h2', { class: 'bxc-h3' }, 'Retención de datos' ),
					h( 'div', { class: 'bxc-form-grid' }, num( 'audit_retention_days', 'Auditoría (días)' ), num( 'log_retention_days', 'Errores técnicos (días)' ), num( 'notification_retention', 'Notificaciones leídas (días)' ), num( 'notification_group_mins', 'Agrupar alertas repetidas (min)' ) ),
					h( 'hr', { class: 'bxc-divider' } ),
					h( 'h2', { class: 'bxc-h3' }, 'Desinstalación' ),
					B.field( { label: 'Eliminar todos los datos de la suite al desinstalar el Core', name: 'delete_data_on_uninstall', type: 'checkbox', value: s.delete_data_on_uninstall, help: 'Desactivar el plugin nunca elimina datos. Esta opción solo actúa al borrar el plugin desde WordPress.' } ),
					h( 'div', { class: 'bxc-form-actions' }, save )
				);
				form.addEventListener( 'submit', ( e ) => {
					e.preventDefault();
					B.withLoading( save, async () => {
						try {
							const r = await api( 'settings', { method: 'PUT', body: B.formData( form ) } );
							B.toast( 'Configuración guardada.', 'success' );
							if ( r.base_slug !== s.base_slug ) window.location.href = location.origin + '/' + r.base_slug + '/settings';
						} catch ( err ) { B.errorToast( err ); }
					} );
				} );
				return form;
			}

			function access() {
				return h( 'div', { class: 'bxc-stack' },
					h( 'div', { class: 'bxc-alert' }, icon( 'info' ), 'Solo administradores y usuarios con rol Developer pueden recibir acceso. El acceso se controla por capacidad (bxc_access_suite), no por nombre de rol.' ),
					B.dataList( {
						endpoint: 'access/users', searchPlaceholder: 'Buscar usuario…',
						columns: [
							{ key: 'name', label: 'Usuario', render: ( u ) => h( 'div', null, h( 'strong', null, u.name ), h( 'div', { class: 'bxc-small bxc-muted' }, u.email ) ) },
							{ key: 'roles', label: 'Rol', render: ( u ) => u.roles.join( ', ' ) },
							{ key: 'access', label: 'Acceso', render: ( u ) => B.statusBadge( u.access ? 'active' : 'archived', { active: [ 'success', 'Autorizado' ], archived: [ '', 'Sin acceso' ] } ) },
							{ key: 'a', label: '', render: ( u, list ) => u.id === B.boot.user.id ? h( 'span', { class: 'bxc-small bxc-muted' }, 'Usted' ) : h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: async () => {
								try { await api( 'access/users/' + u.id, { method: 'PUT', body: { access: ! u.access } } ); B.toast( 'Acceso actualizado.', 'success' ); list.reload(); } catch ( e ) { B.errorToast( e ); }
							} }, u.access ? 'Revocar' : 'Autorizar' ) },
						],
					} )
				);
			}

			async function modules() {
				const r = await api( 'modules' );
				const rows = r.modules.map( ( m ) => h( 'tr', null, h( 'td', null, h( 'strong', null, m.name ), h( 'div', { class: 'bxc-small bxc-muted' }, m.id ) ), h( 'td', null, m.version ), h( 'td', null, m.requires_core ), h( 'td', null, B.statusBadge( m.status === 'active' ? 'ok' : 'warning', { ok: [ 'success', 'Activo' ], warning: [ 'warning', 'Incompatible' ] } ), m.status_message ? h( 'div', { class: 'bxc-small bxc-muted' }, m.status_message ) : null ), h( 'td', { class: 'bxc-small' }, m.capabilities.join( ', ' ) ) ) );
				return h( 'div', { class: 'bxc-stack' },
					h( 'div', { class: 'bxc-card' }, h( 'dl', { class: 'bxc-dl' }, h( 'dt', null, 'Versión del Core' ), h( 'dd', null, r.core_version ), h( 'dt', null, 'Módulos registrados' ), h( 'dd', null, String( r.modules.length ) ) ) ),
					r.errors.length ? h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), h( 'div', null, h( 'strong', null, 'Errores de inicialización' ), h( 'ul', null, r.errors.map( ( e ) => h( 'li', null, e.id + ': ' + e.error ) ) ) ) ) : null,
					h( 'div', { class: 'bxc-card bxc-card--flush' }, r.modules.length ? h( 'div', { class: 'bxc-table-wrap' }, h( 'table', { class: 'bxc-table' }, h( 'thead', null, h( 'tr', null, [ 'Módulo', 'Versión', 'Requiere Core', 'Estado', 'Capacidades' ].map( ( t ) => h( 'th', null, t ) ) ) ), h( 'tbody', null, rows ) ) ) : h( 'div', { class: 'bxc-empty' }, icon( 'grid', 40 ), h( 'h3', null, 'Sin módulos' ), h( 'p', null, 'Active aplicaciones BXC Agency para verlas aquí.' ) ) )
				);
			}
			select( 'general' );
		},
	} );
}( window.BXC ) );
