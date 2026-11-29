/* BXC Core — Vista: Auditoría y registro de errores */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	B.registerView( 'audit', {
		title: 'Auditoría',
		render( ctx ) {
			const el = ctx.el;
			const exportBtn = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button' }, icon( 'download', 16 ), 'Exportar CSV' );
			el.appendChild( B.pageHead( { title: 'Auditoría', subtitle: 'Registro de operaciones importantes y errores técnicos.', actions: [ exportBtn ] } ) );
			const tabs = h( 'div', { class: 'bxc-tabs', role: 'tablist' } );
			const holder = h( 'div' );
			const t1 = h( 'button', { class: 'bxc-tab', role: 'tab', 'aria-selected': 'true' }, 'Operaciones' );
			const t2 = h( 'button', { class: 'bxc-tab', role: 'tab', 'aria-selected': 'false' }, 'Errores del sistema' );
			tabs.append( t1, t2 );
			el.append( tabs, holder );
			const mods = [ { value: 'core', label: 'Core' } ].concat( B.modules.map( ( m ) => ( { value: m.id, label: m.name } ) ) );
			let audit;
			function ops() {
				t1.setAttribute( 'aria-selected', 'true' ); t2.setAttribute( 'aria-selected', 'false' ); exportBtn.hidden = false;
				audit = B.dataList( {
					endpoint: 'audit', searchPlaceholder: 'Buscar en mensajes…',
					filters: [ { name: 'module', label: 'Todos los módulos', options: mods } ],
					columns: [
						{ key: 'created_at', label: 'Fecha', render: ( r ) => fmt.datetime( r.created_at ) },
						{ key: 'user', label: 'Usuario' },
						{ key: 'module', label: 'Módulo', render: ( r ) => h( 'span', { class: 'bxc-badge bxc-badge--primary' }, r.module ) },
						{ key: 'action', label: 'Acción', render: ( r ) => h( 'code', { class: 'bxc-mono' }, r.action ) },
						{ key: 'message', label: 'Detalle' },
						{ key: 'ip', label: 'IP', render: ( r ) => r.ip || '—' },
					],
					empty: { icon: 'shield', title: 'Sin registros', text: 'Las operaciones importantes se registran automáticamente.' },
				} );
				B.clear( holder ).appendChild( audit );
			}
			function logs() {
				t1.setAttribute( 'aria-selected', 'false' ); t2.setAttribute( 'aria-selected', 'true' ); exportBtn.hidden = true;
				B.clear( holder ).appendChild( B.dataList( {
					endpoint: 'logs', search: false,
					filters: [ { name: 'level', label: 'Todos los niveles', options: [ 'critical', 'error', 'warning', 'info' ].map( ( l ) => ( { value: l, label: l } ) ) } ],
					columns: [
						{ key: 'created_at', label: 'Fecha', render: ( r ) => fmt.datetime( r.created_at ) },
						{ key: 'level', label: 'Nivel', render: ( r ) => B.statusBadge( r.level === 'error' ? 'critical' : r.level ) },
						{ key: 'source', label: 'Origen' },
						{ key: 'message', label: 'Mensaje' },
					],
					empty: { icon: 'check', title: 'Sin errores registrados' },
				} ) );
			}
			exportBtn.onclick = () => B.withLoading( exportBtn, async () => {
				try { const r = await api( 'audit/export', { query: { module: audit && audit.querySelector( 'select' ) ? audit.querySelector( 'select' ).value : '' } } ); B.download( r.filename, r.content, 'text/csv;charset=utf-8' ); } catch ( e ) { B.errorToast( e ); }
			} );
			t1.onclick = ops;
			t2.onclick = logs;
			ops();
		},
	} );
}( window.BXC ) );
