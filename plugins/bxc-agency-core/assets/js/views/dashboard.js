/* BXC Core — Vista: Dashboard principal */
( function ( B ) {
	const { h, icon, api, fmt } = B;
	B.registerView( '', {
		title: 'Dashboard',
		async render( ctx ) {
			const el = ctx.el;
			el.appendChild( B.pageHead( { title: 'Hola, ' + B.boot.user.name.split( ' ' )[ 0 ], subtitle: 'Resumen general de la agencia.' } ) );
			const statsWrap = h( 'div', { class: 'bxc-grid-stats' }, Array.from( { length: 5 }, () => h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-skeleton', style: { height: '48px' } } ) ) ) );
			const appsWrap = h( 'div', { class: 'bxc-apps' } );
			const clientsWrap = h( 'div', { class: 'bxc-card' } );
			el.append(
				h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Indicadores' ) ), statsWrap,
				h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Aplicaciones' ) ), appsWrap,
				h( 'div', { class: 'bxc-section-title' }, h( 'h2', { class: 'bxc-h3' }, 'Clientes' ), h( 'a', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', href: B.routeHref( 'clients' ), 'data-route': 'clients' }, 'Ver todos' ) ), clientsWrap
			);
			let data;
			try {
				data = await api( 'dashboard' );
			} catch ( e ) {
				B.clear( statsWrap ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
				return;
			}
			B.clear( statsWrap );
			data.indicators.forEach( ( i ) => {
				const value = i.available ? fmt.number( i.value ) : 'No instalado';
				statsWrap.appendChild( h( 'div', { class: 'bxc-card' }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, i.label ), h( 'span', { class: 'bxc-stat__value' + ( i.available ? '' : ' is-na' ) + ( i.key === 'alerts_critical' && i.value ? ' bxc-text-critical' : '' ), style: i.key === 'alerts_critical' && i.value ? { color: 'var(--bxc-critical)' } : null }, value ) ) ) );
			} );
			if ( ! data.apps.length ) {
				appsWrap.appendChild( h( 'div', { class: 'bxc-card', style: { gridColumn: '1 / -1' } }, h( 'div', { class: 'bxc-empty' }, icon( 'grid', 40 ), h( 'h3', null, 'Aún no hay aplicaciones activas' ), h( 'p', null, 'Instale y active los plugins BXC Agency (EMMS, QR, URL, TASKS…). Aparecerán aquí automáticamente.' ) ) ) );
			}
			data.apps.forEach( ( a ) => {
				appsWrap.appendChild( h( 'a', { class: 'bxc-card bxc-card--interactive bxc-app-card', href: B.routeHref( a.route ), 'data-route': a.route },
					h( 'div', { class: 'bxc-row bxc-between' }, h( 'span', { class: 'bxc-app-card__icon' }, icon( a.icon, 22 ) ), B.statusBadge( a.summary.status ) ),
					h( 'div', null, h( 'h3', { class: 'bxc-h3' }, a.name ), h( 'p', { class: 'bxc-muted bxc-small', style: { margin: '4px 0 0' } }, a.description ) ),
					h( 'div', { class: 'bxc-app-card__foot' }, h( 'span', null, fmt.number( a.summary.count ) + ' elementos' ), h( 'span', null, 'Abrir', icon( 'chevron-right', 16 ) ) )
				) );
			} );
			const st = data.clients.by_status;
			clientsWrap.append(
				h( 'div', { class: 'bxc-row bxc-between', style: { marginBottom: '16px' } }, h( 'div', { class: 'bxc-stat' }, h( 'span', { class: 'bxc-stat__label' }, 'Clientes vigentes' ), h( 'span', { class: 'bxc-stat__value' }, fmt.number( data.clients.total ) ) ), B.can( 'bxc_manage_clients' ) ? h( 'a', { class: 'bxc-btn bxc-btn--sm', href: B.routeHref( 'clients/new' ), 'data-route': 'clients/new' }, icon( 'plus', 16 ), 'Nuevo cliente' ) : null ),
				B.barsChart( [ { label: 'Activos', value: st.active, color: 'var(--bxc-success)' }, { label: 'Prospectos', value: st.prospect, color: 'var(--bxc-info)' }, { label: 'En pausa', value: st.paused, color: 'var(--bxc-warning)' }, { label: 'Archivados', value: st.archived, color: 'var(--bxc-neutral)' } ] )
			);
		},
	} );
}( window.BXC ) );
