/* BXC Core — Vista: Constructor UTM asistido (URL & UTM Engine) */
( function ( B ) {
	const { h, icon, api } = B;
	const KEYS = [ [ 'utm_source', 'Fuente (utm_source)', 'google, newsletter, qr…', true ], [ 'utm_medium', 'Medio (utm_medium)', 'cpc, email, social…', true ], [ 'utm_campaign', 'Campaña (utm_campaign)', 'lanzamiento_verano_2026', true ], [ 'utm_term', 'Término (utm_term)', 'palabra clave', false ], [ 'utm_content', 'Contenido (utm_content)', 'banner_a, boton_cta', false ] ];

	B.registerView( 'utm', {
		title: 'Constructor UTM',
		async render( ctx ) {
			const el = ctx.el;
			el.appendChild( B.pageHead( { title: 'Constructor UTM', subtitle: 'Servicio central de construcción y validación de URLs marcadas.' } ) );
			const presets = await api( 'utm/presets' ).catch( () => [] );
			const url = B.field( { label: 'URL de destino', name: 'url', type: 'url', required: true, placeholder: 'https://sitio.com/landing', span: true } );
			const inputs = {};
			const fields = KEYS.map( ( [ k, l, p, rec ] ) => {
				const f = B.field( { label: l, name: k, placeholder: p, help: rec ? 'Recomendado' : '' } );
				inputs[ k ] = f.querySelector( 'input' );
				return f;
			} );
			const normalize = B.field( { label: 'Normalizar valores (minúsculas, sin acentos, espacios → _)', name: 'normalize', type: 'checkbox', value: true, span: true } );
			const customWrap = h( 'div', { class: 'bxc-stack', style: { gap: '6px' } } );
			const addCustom = () => {
				const row = h( 'div', { class: 'bxc-row', style: { flexWrap: 'nowrap' } }, h( 'input', { class: 'bxc-input', placeholder: 'parámetro', 'data-c': 'key', 'aria-label': 'Nombre del parámetro' } ), h( 'input', { class: 'bxc-input', placeholder: 'valor', 'data-c': 'value', 'aria-label': 'Valor del parámetro' } ), h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--icon', type: 'button', 'aria-label': 'Quitar', onclick: () => { row.remove(); build(); } }, icon( 'x', 16 ) ) );
				row.addEventListener( 'input', debounced );
				customWrap.appendChild( row );
			};
			const presetBar = h( 'div', { class: 'bxc-row' }, h( 'span', { class: 'bxc-label' }, 'Plantillas:' ), presets.map( ( p ) => h( 'button', { class: 'bxc-btn bxc-btn--secondary bxc-btn--sm', type: 'button', onclick: () => { inputs.utm_source.value = p.utm_source; inputs.utm_medium.value = p.utm_medium; build(); } }, p.label ) ) );

			const out = h( 'input', { class: 'bxc-input', readonly: true, 'aria-label': 'URL resultante', placeholder: 'La URL resultante aparecerá aquí' } );
			const msgs = h( 'div', { class: 'bxc-stack', style: { gap: '8px' } } );
			const checkRes = h( 'div' );
			const copyBtn = h( 'button', { class: 'bxc-btn', type: 'button', disabled: true, onclick: () => B.copy( out.value ) }, icon( 'copy', 16 ), 'Copiar' );
			const checkBtn = h( 'button', { class: 'bxc-btn bxc-btn--secondary', type: 'button', disabled: true }, icon( 'activity', 16 ), 'Probar destino' );

			const form = h( 'form', { class: 'bxc-card bxc-stack', onsubmit: ( e ) => e.preventDefault() },
				presetBar,
				h( 'div', { class: 'bxc-form-grid' }, url, fields, normalize, h( 'div', { class: 'bxc-field bxc-span-2' }, h( 'span', { class: 'bxc-label' }, 'Parámetros personalizados' ), customWrap, h( 'button', { class: 'bxc-btn bxc-btn--ghost bxc-btn--sm', type: 'button', style: { alignSelf: 'flex-start' }, onclick: addCustom }, icon( 'plus', 14 ), 'Agregar parámetro' ) ) )
			);
			const result = h( 'div', { class: 'bxc-card bxc-stack' }, h( 'h2', { class: 'bxc-h3' }, 'Vista previa' ), h( 'div', { class: 'bxc-copy-field' }, out, copyBtn ), msgs, h( 'div', { class: 'bxc-row' }, checkBtn ), checkRes,
				h( 'p', { class: 'bxc-help', style: { margin: 0 } }, 'La prueba de destino comprueba que el servidor responde. Una respuesta correcta no garantiza el funcionamiento comercial de la página. Las direcciones internas o privadas se bloquean por seguridad.' ) );
			el.appendChild( h( 'div', { class: 'bxc-grid-2', style: { alignItems: 'start' } }, form, result ) );

			let seq = 0;
			async function build() {
				const id = ++seq;
				const d = B.formData( form );
				B.clear( checkRes );
				if ( ! d.url.trim() ) {
					out.value = '';
					copyBtn.disabled = checkBtn.disabled = true;
					B.clear( msgs );
					return;
				}
				const custom = [ ...customWrap.children ].map( ( r ) => ( { key: r.querySelector( '[data-c=key]' ).value, value: r.querySelector( '[data-c=value]' ).value } ) );
				try {
					const r = await api( 'utm/build', { method: 'POST', body: Object.assign( {}, d, { custom } ) } );
					if ( id !== seq ) return;
					out.value = r.url;
					copyBtn.disabled = checkBtn.disabled = false;
					B.clear( msgs );
					if ( r.warnings.length ) msgs.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--warning' }, icon( 'alert' ), h( 'ul', { style: { margin: 0 } }, r.warnings.map( ( w ) => h( 'li', null, w ) ) ) ) );
					else msgs.appendChild( h( 'div', { class: 'bxc-alert bxc-alert--success' }, icon( 'check' ), 'Sintaxis válida.' ) );
				} catch ( e ) {
					if ( id !== seq ) return;
					out.value = '';
					copyBtn.disabled = checkBtn.disabled = true;
					B.clear( msgs ).appendChild( h( 'div', { class: 'bxc-alert bxc-alert--critical' }, icon( 'alert' ), e.message ) );
				}
			}
			const debounced = B.debounce( build, 300 );
			form.addEventListener( 'input', debounced );
			form.addEventListener( 'change', debounced );
			checkBtn.addEventListener( 'click', () => B.withLoading( checkBtn, async () => {
				try {
					const r = await api( 'utm/check', { method: 'POST', body: { url: out.value } } );
					B.clear( checkRes ).appendChild( h( 'div', { class: 'bxc-stack', style: { gap: '8px' } },
						h( 'div', { class: 'bxc-row' }, B.statusBadge( r.state, { error: [ 'critical', 'Destino con error' ] } ), h( 'span', { class: 'bxc-small' }, r.message ) ),
						r.hops.length ? h( 'div', { class: 'bxc-small bxc-muted' }, r.hops.map( ( hp ) => h( 'div', { class: 'bxc-mono' }, hp.status + ' → ' + hp.url ) ), h( 'div', null, r.duration_ms + ' ms' ) ) : null
					) );
				} catch ( e ) {
					B.errorToast( e );
				}
			} ) );
		},
	} );
}( window.BXC ) );
