<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/** Ajustes > BXC DATA-LINK (solo administradores). */
final class Admin {
	public const PAGE = 'bxc-datalink';

	public static function boot(): void {
		add_action( 'admin_menu', static fn() => add_options_page( 'BXC DATA-LINK', 'BXC DATA-LINK', 'manage_options', self::PAGE, array( self::class, 'render' ) ) );
		add_action( 'admin_post_bxc_dl_settings', array( self::class, 'save_settings' ) );
		add_action( 'admin_post_bxc_dl_key', array( self::class, 'key_action' ) );
		add_action( 'admin_enqueue_scripts', static function ( $hook ) {
			if ( 'settings_page_' . self::PAGE === $hook ) {
				wp_enqueue_style( 'bxc-datalink-admin', BXC_DATALINK_URL . 'assets/admin.css', array(), BXC_DATALINK_VERSION );
				wp_enqueue_script( 'bxc-datalink-admin', BXC_DATALINK_URL . 'assets/admin.js', array(), BXC_DATALINK_VERSION, true );
			}
		} );
	}

	private static function back( string $msg = '', string $type = 'success' ): void {
		$url = add_query_arg( array( 'page' => self::PAGE, 'bxc_msg' => rawurlencode( $msg ), 'bxc_type' => $type ), admin_url( 'options-general.php' ) );
		wp_safe_redirect( $url );
		exit;
	}

	public static function save_settings(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permisos.', 'bxc-agency-datalink' ), 403 );
		}
		check_admin_referer( 'bxc_dl_settings' );
		Settings::save( wp_unslash( (array) ( $_POST['bxc'] ?? array() ) ) ); // phpcs:ignore
		Activity::log_internal( 'datalink_settings', 'Ajustes de DATA-LINK guardados' );
		self::back( 'Ajustes guardados.' );
	}

	public static function key_action(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Sin permisos.', 'bxc-agency-datalink' ), 403 );
		}
		check_admin_referer( 'bxc_dl_key' );
		$op = sanitize_key( (string) ( $_POST['op'] ?? '' ) ); // phpcs:ignore
		if ( 'generate' === $op ) {
			$kp = Keys::generate();
			// Se muestra una sola vez: transitorio de 10 min ligado al usuario, cifrado y borrado al leerlo.
			set_transient( 'bxc_dl_show_' . get_current_user_id(), Crypto::encrypt( $kp ), 10 * MINUTE_IN_SECONDS );
			self::back( 'Nueva KEYPASS generada. Cópiela ahora: no se volverá a mostrar.' );
		}
		if ( 'revoke' === $op ) {
			$n = Keys::revoke();
			self::back( sprintf( '%d credencial(es) revocada(s). Ningún visor podrá consultar este sitio hasta generar una nueva KEYPASS.', $n ), 'warning' );
		}
		self::back();
	}

	private static function field( string $name, string $label, string $html, string $help = '' ): void {
		printf( '<tr><th scope="row"><label for="bxc-%1$s">%2$s</label></th><td>%3$s%4$s</td></tr>', esc_attr( $name ), esc_html( $label ), $html, $help ? '<p class="description">' . esc_html( $help ) . '</p>' : '' ); // phpcs:ignore
	}

	public static function render(): void {
		global $wpdb;
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$s     = Settings::all();
		$shown = '';
		$t     = get_transient( 'bxc_dl_show_' . get_current_user_id() );
		if ( $t ) {
			delete_transient( 'bxc_dl_show_' . get_current_user_id() );
			$shown = Crypto::decrypt( (string) $t );
		}
		$keys  = Keys::list();
		$from  = gmdate( 'Y-m-d', strtotime( current_time( 'Y-m-d' ) . ' -29 days' ) );
		$tot   = $wpdb->get_row( $wpdb->prepare( 'SELECT COALESCE(SUM(pageviews),0) pv, COALESCE(SUM(visitors),0) v, COALESCE(SUM(sessions),0) s FROM ' . Installer::t( 'daily' ) . ' WHERE day >= %s', $from ), ARRAY_A ); // phpcs:ignore
		$forms = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t( 'forms' ) . ' WHERE created_at >= %s', $from . ' 00:00:00' ) ); // phpcs:ignore
		$acts  = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . Installer::t( 'activity' ) . ' WHERE created_at >= %s', $from . ' 00:00:00' ) ); // phpcs:ignore
		$log   = $wpdb->get_results( 'SELECT * FROM ' . Installer::t( 'log' ) . ' ORDER BY id DESC LIMIT 15', ARRAY_A ); // phpcs:ignore
		$msg   = isset( $_GET['bxc_msg'] ) ? sanitize_text_field( wp_unslash( $_GET['bxc_msg'] ) ) : ''; // phpcs:ignore
		$mtype = isset( $_GET['bxc_type'] ) && 'warning' === $_GET['bxc_type'] ? 'warning' : 'success'; // phpcs:ignore
		$st    = array( 'active' => array( 'Activa', 'ok' ), 'grace' => array( 'En periodo de gracia', 'warn' ), 'expired' => array( 'Caducada', 'off' ), 'revoked' => array( 'Revocada', 'off' ) );
		$api   = rest_url( Rest::NS . '/' );
		?>
		<div class="wrap bxc-dl">
			<h1>BXC DATA-LINK <span class="bxc-dl-ver">v<?php echo esc_html( BXC_DATALINK_VERSION ); ?></span></h1>
			<p class="bxc-dl-lead">Entrega métricas de tráfico, registros de formularios y actividad administrativa de este sitio a un BXC DATA-VIEWER autorizado. Los datos no se exponen públicamente.</p>
			<?php if ( $msg ) : ?>
				<div class="notice notice-<?php echo esc_attr( $mtype ); ?> is-dismissible"><p><?php echo esc_html( $msg ); ?></p></div>
			<?php endif; ?>
			<?php if ( ! is_ssl() && ! Auth::insecure_allowed() ) : ?>
				<div class="notice notice-error"><p><strong>Este sitio no usa HTTPS.</strong> La API de DATA-LINK solo responde por HTTPS; el visor no podrá conectarse.</p></div>
			<?php endif; ?>

			<?php if ( $shown ) : ?>
				<div class="bxc-dl-keypass" role="alert">
					<h2>KEYPASS de esta instalación</h2>
					<p>Cópiela y péguela en DATA-VIEWER junto con el identificador del sitio. <strong>No se volverá a mostrar</strong>; si la pierde, genere una nueva.</p>
					<div class="bxc-dl-copy"><code id="bxc-dl-kp"><?php echo esc_html( $shown ); ?></code><button type="button" class="button button-primary" data-copy="bxc-dl-kp">Copiar</button></div>
				</div>
			<?php endif; ?>

			<div class="bxc-dl-grid">
				<div class="bxc-dl-card">
					<h2>Conexión con DATA-VIEWER</h2>
					<table class="form-table" role="presentation">
						<tr><th scope="row">Identificador del sitio</th><td><div class="bxc-dl-copy"><code id="bxc-dl-site"><?php echo esc_html( Keys::site_id() ); ?></code><button type="button" class="button" data-copy="bxc-dl-site">Copiar</button></div></td></tr>
						<tr><th scope="row">URL del sitio</th><td><code><?php echo esc_html( home_url( '/' ) ); ?></code></td></tr>
						<tr><th scope="row">API</th><td><code><?php echo esc_html( $api ); ?></code><p class="description">Versión <?php echo esc_html( BXC_DATALINK_API ); ?>. Autenticación HMAC-SHA256 con marca de tiempo y nonce de un solo uso; la KEYPASS no viaja en las peticiones.</p></td></tr>
					</table>
					<h3>Credenciales</h3>
					<?php if ( ! $keys ) : ?>
						<p class="description">Aún no hay KEYPASS. Genere una para conectar este sitio con DATA-VIEWER.</p>
					<?php else : ?>
						<table class="widefat striped bxc-dl-table">
							<thead><tr><th>Clave</th><th>Estado</th><th>Creada</th><th>Último uso</th></tr></thead>
							<tbody>
							<?php foreach ( $keys as $k ) : ?>
								<tr>
									<td><code><?php echo esc_html( $k['kid'] ); ?></code></td>
									<td><span class="bxc-dl-pill bxc-dl-pill--<?php echo esc_attr( $st[ $k['status'] ][1] ?? 'off' ); ?>"><?php echo esc_html( $st[ $k['status'] ][0] ?? $k['status'] ); ?></span><?php echo 'grace' === $k['status'] ? '<br><small>hasta ' . esc_html( wp_date( 'j M Y H:i', $k['until'] ) ) . '</small>' : ''; ?></td>
									<td><?php echo esc_html( wp_date( 'j M Y H:i', $k['created_at'] ) ); ?></td>
									<td><?php echo $k['last_used'] ? esc_html( wp_date( 'j M Y H:i', $k['last_used'] ) ) : '—'; ?></td>
								</tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
					<div class="bxc-dl-actions">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'bxc_dl_key' ); ?>
							<input type="hidden" name="action" value="bxc_dl_key"><input type="hidden" name="op" value="generate">
							<button class="button button-primary" type="submit" <?php echo Keys::has_active() ? 'data-confirm="Se generará una nueva KEYPASS. La actual seguirá funcionando durante el periodo de gracia (' . (int) $s['grace_hours'] . ' h) y luego dejará de ser válida. ¿Continuar?"' : ''; ?>><?php echo Keys::has_active() ? 'Rotar KEYPASS' : 'Generar KEYPASS'; ?></button>
						</form>
						<?php if ( $keys ) : ?>
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
							<?php wp_nonce_field( 'bxc_dl_key' ); ?>
							<input type="hidden" name="action" value="bxc_dl_key"><input type="hidden" name="op" value="revoke">
							<button class="button bxc-dl-danger" type="submit" data-confirm="Se revocarán todas las credenciales de inmediato. DATA-VIEWER dejará de recibir datos de este sitio. ¿Continuar?">Revocar acceso</button>
						</form>
						<?php endif; ?>
					</div>
				</div>

				<div class="bxc-dl-card">
					<h2>Últimos 30 días</h2>
					<ul class="bxc-dl-stats">
						<li><strong><?php echo esc_html( number_format_i18n( (int) $tot['pv'] ) ); ?></strong><span>Páginas vistas</span></li>
						<li><strong><?php echo esc_html( number_format_i18n( (int) $tot['s'] ) ); ?></strong><span>Sesiones</span></li>
						<li><strong><?php echo esc_html( number_format_i18n( (int) $tot['v'] ) ); ?></strong><span>Visitas (visitantes/día)</span></li>
						<li><strong><?php echo esc_html( number_format_i18n( $forms ) ); ?></strong><span>Formularios</span></li>
						<li><strong><?php echo esc_html( number_format_i18n( $acts ) ); ?></strong><span>Eventos de actividad</span></li>
					</ul>
					<p class="description">Contact Form 7: <strong><?php echo Forms::active() ? 'detectado' : 'no detectado'; ?></strong>.</p>
					<h3>Registro de conexiones</h3>
					<?php if ( ! $log ) : ?>
						<p class="description">Sin conexiones registradas.</p>
					<?php else : ?>
						<table class="widefat striped bxc-dl-table">
							<thead><tr><th>Fecha</th><th>IP</th><th>Consulta</th><th>Resultado</th></tr></thead>
							<tbody>
							<?php foreach ( $log as $l ) : ?>
								<tr><td><?php echo esc_html( get_date_from_gmt( $l['created_at'], 'j M H:i:s' ) ); ?></td><td><code><?php echo esc_html( $l['ip'] ); ?></code></td><td><?php echo esc_html( str_replace( '/' . Rest::NS, '', $l['endpoint'] ) ); ?></td><td><span class="bxc-dl-pill bxc-dl-pill--<?php echo 'ok' === $l['result'] ? 'ok' : 'off'; ?>"><?php echo esc_html( 'ok' === $l['result'] ? 'Autorizada' : 'Rechazada: ' . $l['result'] ); ?></span></td></tr>
							<?php endforeach; ?>
							</tbody>
						</table>
					<?php endif; ?>
				</div>
			</div>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="bxc-dl-card">
				<?php wp_nonce_field( 'bxc_dl_settings' ); ?>
				<input type="hidden" name="action" value="bxc_dl_settings">
				<h2>Recolección y privacidad</h2>
				<table class="form-table" role="presentation">
					<?php
					$cb = static fn( string $k, string $label ) => sprintf( '<label><input type="checkbox" id="bxc-%1$s" name="bxc[%1$s]" value="1" %2$s> %3$s</label>', esc_attr( $k ), checked( ! empty( $s[ $k ] ), true, false ), esc_html( $label ) );
					self::field( 'traffic', 'Tráfico', $cb( 'traffic', 'Medir visitas, sesiones y páginas vistas (sin cookies)' ) );
					self::field( 'forms', 'Formularios', $cb( 'forms', 'Registrar envíos de Contact Form 7' ) );
					self::field( 'activity', 'Actividad', $cb( 'activity', 'Registrar actividad administrativa' ) );
					self::field( 'exclude_logged_in', 'Exclusiones', $cb( 'exclude_logged_in', 'No medir usuarios conectados' ) . '<br>' . $cb( 'respect_dnt', 'Respetar "Do Not Track" y Global Privacy Control' ) );
					self::field( 'extra_fields', 'Campos adicionales autorizados', '<input type="text" class="regular-text" id="bxc-extra_fields" name="bxc[extra_fields]" value="' . esc_attr( implode( ', ', Settings::extra_fields() ) ) . '" placeholder="your-name, your-email">', 'Nombres de campo de CF7 separados por coma (máx. 10). Solo se conservan, cifrados, en los 10 envíos más recientes. Los campos sensibles (contraseñas, tarjetas, cuentas, documentos de identidad, salud) se descartan siempre.' );
					self::field( 'allowed_ips', 'IP autorizadas (opcional)', '<input type="text" class="regular-text" id="bxc-allowed_ips" name="bxc[allowed_ips]" value="' . esc_attr( $s['allowed_ips'] ) . '">', 'Si se indican, solo esas IP podrán consultar la API (servidor de DATA-VIEWER).' );
					?>
				</table>
				<h2>Retención y seguridad</h2>
				<table class="form-table" role="presentation">
					<?php
					$num = static fn( string $k, int $min, int $max ) => sprintf( '<input type="number" class="small-text" id="bxc-%1$s" name="bxc[%1$s]" value="%2$d" min="%3$d" max="%4$d">', esc_attr( $k ), (int) $s[ $k ], $min, $max );
					self::field( 'retention_forms', 'Registros de formularios', $num( 'retention_forms', 30, 1095 ) . ' días' );
					self::field( 'retention_activity', 'Actividad administrativa', $num( 'retention_activity', 30, 730 ) . ' días' );
					self::field( 'retention_traffic', 'Métricas de tráfico (agregadas)', $num( 'retention_traffic', 90, 1095 ) . ' días' );
					self::field( 'grace_hours', 'Gracia al rotar la KEYPASS', $num( 'grace_hours', 0, 168 ) . ' horas', 'Tiempo durante el que la clave anterior sigue siendo válida para actualizar el visor.' );
					self::field( 'rate_limit', 'Límite de consultas', $num( 'rate_limit', 10, 600 ) . ' por minuto e IP' );
					?>
				</table>
				<?php submit_button( 'Guardar ajustes' ); ?>
			</form>
		</div>
		<?php
	}
}
