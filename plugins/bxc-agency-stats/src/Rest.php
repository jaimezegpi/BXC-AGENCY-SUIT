<?php
namespace BXC\Stats;

use BXC\Stats\Lib\RateLimiter;

defined( 'ABSPATH' ) || exit;

/**
 * API REST bxc/v1/stats/* (sesión + nonce + capacidad + rate limiting del Core). La recolección pública vive en Tracker.
 */
final class Rest {
	public function register(): void {
		$ns   = 'bxc/v1';
		$view = Host::rest_permission( 'bxc_stats_view' );
		$edit = Host::rest_permission( 'bxc_stats_edit' );
		$rep  = Host::rest_permission( 'bxc_stats_reports' );
		$lead = Host::rest_permission( 'bxc_stats_leads' );
		$exp  = Host::rest_permission( 'bxc_stats_export' );
		$id   = array( 'id' => array( 'type' => 'integer', 'required' => true, 'sanitize_callback' => 'absint' ) );
		$r    = static function ( string $path, string $methods, callable $cb, callable $perm, array $args = array() ) use ( $ns ) {
			register_rest_route( $ns, '/stats/' . $path, array( 'methods' => $methods, 'callback' => $cb, 'permission_callback' => $perm, 'args' => $args ) );
		};

		Host::register_records( Events::type(), 'stats/events', array( 'read' => 'bxc_stats_view', 'edit' => 'bxc_stats_edit', 'delete' => 'bxc_stats_edit' ), 'stats/events' );
		Host::register_records( Funnels::type(), 'stats/funnels', array( 'read' => 'bxc_stats_view', 'edit' => 'bxc_stats_edit', 'delete' => 'bxc_stats_edit' ), 'stats/funnels' );
		Host::register_records( Schedules::type(), 'stats/schedules', array( 'read' => 'bxc_stats_reports', 'edit' => 'bxc_stats_reports', 'delete' => 'bxc_stats_reports' ), 'stats/schedules' );

		$r( 'meta', 'GET', array( $this, 'meta' ), $view );
		$r( 'overview', 'GET', array( $this, 'overview' ), $view );
		$r( 'timeseries', 'GET', array( $this, 'timeseries' ), $view );
		$r( 'breakdown', 'GET', array( $this, 'breakdown' ), $view );
		$r( 'heatmap', 'GET', array( $this, 'heatmap' ), $view );
		$r( 'realtime', 'GET', array( $this, 'realtime' ), $view );
		$r( 'explore', 'GET', array( $this, 'explore' ), $view );
		$r( 'report', 'GET', array( $this, 'report' ), $view );
		$r( 'report/html', 'GET', array( $this, 'report_html' ), $view );
		$r( 'export', 'GET', array( $this, 'export' ), $exp );
		$r( 'funnels/items/(?P<id>\d+)/result', 'GET', array( $this, 'funnel' ), $view, $id );
		$r( 'schedules/items/(?P<id>\d+)/send', 'POST', array( $this, 'send' ), $rep, $id );
		$r( 'schedules/items/(?P<id>\d+)/preview', 'GET', array( $this, 'preview' ), $rep, $id );
		$r( 'schedules/items/(?P<id>\d+)/deliveries', 'GET', array( $this, 'deliveries' ), $rep, $id );
		$r( 'settings', 'GET', array( $this, 'settings' ), $edit );
		$r( 'settings', 'PUT', array( $this, 'save_settings' ), $edit );
		$r( 'migration', 'GET', array( $this, 'migration' ), $edit );
		$r( 'migration', 'POST', array( $this, 'start_migration' ), $edit );
		$r( 'remote', 'GET', array( $this, 'remote' ), $edit );
		$r( 'remote', 'PUT', array( $this, 'save_remote' ), $edit );
		$r( 'remote/key', 'POST', array( $this, 'remote_key' ), $edit );
		$r( 'remote/key', 'DELETE', array( $this, 'revoke_remote' ), $edit );
		$r( 'leads', 'GET', array( $this, 'leads' ), $lead );
		$r( 'leads/export', 'GET', array( $this, 'export_leads' ), $lead );
		$r( 'leads/(?P<id>\d+)', 'GET', array( $this, 'lead' ), $lead, $id );
		$r( 'leads/(?P<id>\d+)', 'PUT', array( $this, 'update_lead' ), $lead, $id );
		$r( 'leads/(?P<id>\d+)', 'DELETE', array( $this, 'delete_lead' ), $lead, $id );
	}

	private static function q( \WP_REST_Request $r ): array {
		$in            = $r->get_params();
		$in['filters'] = array_intersect_key( $in, array_flip( Query::FILTERS ) );
		return Query::normalize( $in );
	}

	private static function page( \WP_REST_Request $r, int $max = 100 ): array {
		$per  = min( $max, max( 1, (int) ( $r->get_param( 'per_page' ) ?: 25 ) ) );
		$page = max( 1, (int) ( $r->get_param( 'page' ) ?: 1 ) );
		return array( $per, ( $page - 1 ) * $per, $page );
	}

	private static function paged( array $items, int $total, int $per, int $page, array $extra = array() ): \WP_REST_Response {
		return new \WP_REST_Response( array( 'items' => $items, 'total' => $total, 'page' => $page, 'per_page' => $per, 'total_pages' => (int) max( 1, ceil( $total / $per ) ) ) + $extra );
	}

	private static function opts( array $map ): array {
		return array_map( static fn( $k, $v ) => array( 'value' => $k, 'label' => is_array( $v ) ? $v[0] : $v ), array_keys( $map ), $map );
	}

	public function meta(): \WP_REST_Response {
		$dims = array();
		foreach ( Query::DIMS as $k => $d ) {
			$dims[] = array( 'value' => $k, 'label' => $d[0] );
		}
		$events = array();
		foreach ( Events::all_active( true ) as $e ) {
			$events[] = array( 'value' => $e['key'], 'label' => $e['name'] );
		}
		foreach ( Events::RESERVED as $k => $v ) {
			$events[] = array( 'value' => $k, 'label' => $v );
		}
		$reports = array();
		if ( Host::module_active( 'reports' ) && current_user_can( 'bxc_reports_view' ) ) {
			[ $items ] = \BXC\Reports\Module::type()->query( array(), 100, 0 );
			$reports   = array_map( static fn( $i ) => array( 'value' => $i['id'], 'label' => $i['title'] ?? ( $i['name'] ?? '#' . $i['id'] ) ), $items );
		}
		return new \WP_REST_Response(
			array(
				'presets'   => self::opts( Period::PRESETS ),
				'compare'   => self::opts( Period::COMPARE ),
				'dims'      => $dims,
				'filters'   => Query::FILTERS,
				'channels'  => self::opts( Classify::CHANNELS ),
				'devices'   => self::opts( Query::DEVICES ),
				'sections'  => self::opts( ReportBuilder::SECTIONS ),
				'default_sections' => ReportBuilder::DEFAULT_SECTIONS,
				'frequency' => self::opts( Schedules::FREQ ),
				'formats'   => self::opts( Schedules::FORMATS ),
				'events'    => $events,
				'catalog'   => Events::catalog(),
				'lead_statuses' => self::opts( Leads::STATUSES ),
				'reports'   => $reports,
				'pdf'       => Host::module_active( 'reports' ),
				'xlsx'      => Export::xlsx_available(),
				'raw_since' => Query::raw_since(),
				'identity'  => Settings::get( 'identity' ),
				'leads'     => (bool) Settings::get( 'leads' ),
				'tracking'  => (bool) Settings::get( 'tracking' ),
				'currency'  => Settings::get( 'currency' ),
				'core'      => Host::core(), // false: modo independiente (sin clientes ni REPORTS de la suite).
				'cron'      => Host::core() ? 'action_scheduler' : ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ? 'system' : 'wp_cron' ),
				'caps'      => array(
					'edit'    => current_user_can( 'bxc_stats_edit' ),
					'reports' => current_user_can( 'bxc_stats_reports' ),
					'leads'   => current_user_can( 'bxc_stats_leads' ),
					'export'  => current_user_can( 'bxc_stats_export' ),
				),
			)
		);
	}

	public function overview( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( Query::overview( self::q( $r ) ) );
	}

	public function timeseries( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( Query::timeseries( self::q( $r ), sanitize_key( (string) $r->get_param( 'interval' ) ) ?: 'day' ) );
	}

	public function breakdown( \WP_REST_Request $r ): \WP_REST_Response {
		[ $per, $off, $page ] = self::page( $r, 500 );
		$b = Query::breakdown( self::q( $r ), sanitize_key( (string) $r->get_param( 'dim' ) ), $per, $off, sanitize_key( (string) $r->get_param( 'orderby' ) ) );
		return self::paged( $b['rows'], $b['total'], $per, $page, array( 'label' => $b['label'], 'note' => $b['note'], 'mode' => $b['mode'], 'dim' => $b['dim'] ) );
	}

	public function heatmap( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( Query::heatmap( self::q( $r ) ) );
	}

	public function realtime(): \WP_REST_Response {
		return new \WP_REST_Response( Query::realtime() );
	}

	public function explore( \WP_REST_Request $r ): \WP_REST_Response {
		[ $per, $off, $page ] = self::page( $r, 200 );
		[ $items, $total ]    = Query::explore( self::q( $r ), sanitize_key( (string) $r->get_param( 'type' ) ), $per, $off );
		return self::paged( $items, $total, $per, $page );
	}

	private static function sections( \WP_REST_Request $r ): array {
		$s = $r->get_param( 'sections' );
		$s = is_array( $s ) ? $s : array_filter( explode( ',', (string) $s ) );
		return array_map( 'sanitize_key', $s );
	}

	public function report( \WP_REST_Request $r ): \WP_REST_Response {
		$q = self::q( $r );
		return new \WP_REST_Response( array( 'period' => $q['period'], 'filters_label' => ReportBuilder::filters_label( $q['filters'] ), 'sections' => ReportBuilder::build( $q, self::sections( $r ), min( 50, max( 3, (int) ( $r->get_param( 'rows' ) ?: 10 ) ) ) ) ) );
	}

	public function report_html( \WP_REST_Request $r ): \WP_REST_Response {
		$q    = self::q( $r );
		$html = ReportBuilder::html( ReportBuilder::build( $q, self::sections( $r ), 10 ), array( 'title' => 'Informe de estadísticas', 'period' => $q['period'], 'filters_label' => ReportBuilder::filters_label( $q['filters'] ) ) );
		return Host::raw( $html, 'text/html; charset=utf-8', '', true );
	}

	/** Exportación: dataset = report | breakdown | explore; format = csv | xlsx | pdf. */
	public function export( \WP_REST_Request $r ) {
		if ( ! RateLimiter::hit( 'statsexp:' . get_current_user_id(), 20 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas exportaciones seguidas. Espere un minuto.', array( 'status' => 429 ) );
		}
		$q       = self::q( $r );
		$dataset = sanitize_key( (string) $r->get_param( 'dataset' ) ) ?: 'report';
		$format  = sanitize_key( (string) $r->get_param( 'format' ) ) ?: 'csv';
		$name    = 'estadisticas-' . $q['period']['from'] . '_' . $q['period']['to'];
		$html    = '';
		switch ( $dataset ) {
			case 'explore':
				[ $rows ] = Query::explore( $q, sanitize_key( (string) $r->get_param( 'type' ) ), 50000, 0 );
				$cols     = array();
				foreach ( array( 'at' => 'Fecha (UTC)', 'event_name' => 'Tipo', 'event' => 'Clave', 'path' => 'Página', 'title' => 'Título', 'label' => 'Etiqueta', 'value' => 'Valor', 'conversion' => 'Conversión', 'engaged_s' => 'Interacción (s)', 'channel' => 'Canal', 'source' => 'Fuente', 'medium' => 'Medio', 'campaign' => 'Campaña', 'term' => 'Término', 'content' => 'Contenido', 'device' => 'Dispositivo', 'browser' => 'Navegador', 'os' => 'Sistema', 'country' => 'País', 'entry' => 'Entrada', 'session' => 'Sesión' ) as $k => $l ) {
					$cols[] = array( 'key' => $k, 'label' => $l, 'format' => in_array( $k, array( 'value', 'engaged_s' ), true ) ? 'float' : 'text' );
				}
				$sheets = array( array( 'title' => 'Registros', 'columns' => $cols, 'rows' => $rows ) );
				$name  .= '-registros';
				break;
			case 'breakdown':
				$dim    = sanitize_key( (string) $r->get_param( 'dim' ) );
				$b      = Query::breakdown( $q, $dim, 500 );
				$cols   = array( array( 'key' => 'label', 'label' => $b['label'], 'format' => 'text' ) );
				foreach ( array( 'sessions' => 'Sesiones', 'visitors' => 'Visitantes', 'pageviews' => 'Páginas vistas', 'events' => 'Eventos', 'conversions' => 'Conversiones', 'conv_rate' => 'Conv. %', 'bounce_rate' => 'Rebote %', 'avg_engaged' => 'Interacción (s)', 'value' => 'Valor' ) as $k => $l ) {
					$cols[] = array( 'key' => $k, 'label' => $l, 'format' => 'float' );
				}
				$sheets = array( array( 'title' => $b['label'], 'columns' => $cols, 'rows' => $b['rows'] ) );
				$name  .= '-' . $dim;
				break;
			default:
				$sections = ReportBuilder::build( $q, self::sections( $r ) ?: array_keys( ReportBuilder::SECTIONS ), min( 100, max( 5, (int) ( $r->get_param( 'rows' ) ?: 25 ) ) ) );
				$sheets   = ReportBuilder::sheets( $sections );
				$html     = 'pdf' === $format ? ReportBuilder::html( $sections, array( 'title' => 'Informe de estadísticas', 'period' => $q['period'], 'filters_label' => ReportBuilder::filters_label( $q['filters'] ) ) ) : '';
		}
		Host::audit( Module::ID, 'exported', sprintf( 'Exportación %s (%s) %s', $dataset, $format, $q['period']['label'] ) );
		if ( 'xlsx' === $format ) {
			$bytes = Export::xlsx( $sheets );
			return is_wp_error( $bytes ) ? $bytes : Host::raw( $bytes, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $name . '.xlsx' );
		}
		if ( 'pdf' === $format ) {
			if ( '' === $html ) {
				return new \WP_Error( 'bxc_invalid', 'El PDF solo está disponible para el informe completo.', array( 'status' => 400 ) );
			}
			$pdf = ReportBuilder::pdf( $html, 'Informe de estadísticas' );
			return is_wp_error( $pdf ) ? $pdf : Host::raw( $pdf, 'application/pdf', $name . '.pdf' );
		}
		return Host::raw( Export::csv( $sheets ), 'text/csv; charset=utf-8', $name . '.csv' );
	}

	public function funnel( \WP_REST_Request $r ) {
		$f = Funnels::type()->get( (int) $r['id'] );
		if ( ! $f ) {
			return new \WP_Error( 'bxc_not_found', 'Embudo no encontrado.', array( 'status' => 404 ) );
		}
		return new \WP_REST_Response( array( 'funnel' => $f ) + Funnels::compute( $f, self::q( $r ) ) );
	}

	public function send( \WP_REST_Request $r ) {
		if ( ! RateLimiter::hit( 'statssend:' . get_current_user_id(), 6 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiados envíos manuales. Espere un minuto.', array( 'status' => 429 ) );
		}
		$raw      = trim( (string) $r->get_param( 'test_email' ) );
		$test     = sanitize_email( $raw );
		$override = null;
		if ( '' !== $raw ) {
			if ( ! is_email( $test ) ) {
				return new \WP_Error( 'bxc_invalid', 'Correo de prueba no válido.', array( 'status' => 400, 'field' => 'test_email' ) );
			}
			$override = array( $test );
		}
		$res = Schedules::send( (int) $r['id'], $test ? 'test' : 'manual', $override );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	public function preview( \WP_REST_Request $r ) {
		$rec = Schedules::type()->get( (int) $r['id'] );
		if ( ! $rec ) {
			return new \WP_Error( 'bxc_not_found', 'Envío programado no encontrado.', array( 'status' => 404 ) );
		}
		return Host::raw( Schedules::render( $rec )['html'], 'text/html; charset=utf-8', '', true );
	}

	public function deliveries( \WP_REST_Request $r ): \WP_REST_Response {
		[ $per, $off, $page ] = self::page( $r );
		[ $items, $total ]    = Schedules::deliveries( (int) $r['id'], $per, $off );
		return self::paged( $items, $total, $per, $page );
	}

	public function settings(): \WP_REST_Response {
		return new \WP_REST_Response( Settings::public_view() );
	}

	public function save_settings( \WP_REST_Request $r ): \WP_REST_Response {
		$before = Settings::all();
		$in     = (array) ( $r->get_json_params() ?: $r->get_params() );
		Settings::update( $in );
		$after   = Settings::all();
		$changed = array();
		foreach ( $after as $k => $v ) {
			if ( ( $before[ $k ] ?? null ) != $v ) { // phpcs:ignore -- comparación laxa intencional.
				$changed[] = $k;
			}
		}
		if ( $changed ) {
			Host::audit( Module::ID, 'settings_updated', 'Ajustes de STATS: ' . implode( ', ', array_slice( $changed, 0, 12 ) ), '', 0, array( 'fields' => $changed ) );
			if ( in_array( 'leads', $changed, true ) ) {
				Host::audit( Module::ID, $after['leads'] ? 'leads_enabled' : 'leads_disabled', $after['leads'] ? 'Captura de leads con datos personales activada.' : 'Captura de leads desactivada.' );
			}
			Host::invalidate_summary();
			Query::bust();
		}
		return new \WP_REST_Response( Settings::public_view() );
	}

	/* ------------------------------------------------------------------ Conexión con DATA-VIEWER */

	public function remote(): \WP_REST_Response {
		return new \WP_REST_Response( Remote::status() );
	}

	public function save_remote( \WP_REST_Request $r ): \WP_REST_Response {
		return new \WP_REST_Response( Remote::update( array_intersect_key( (array) $r->get_json_params(), array_flip( array( 'enabled', 'leads', 'allowed_ips' ) ) ) ) );
	}

	/** Genera o rota la clave: se devuelve una sola vez. */
	public function remote_key(): \WP_REST_Response {
		$key = Remote::generate( get_current_user_id() );
		return new \WP_REST_Response( array( 'key' => $key ) + Remote::status() );
	}

	public function revoke_remote(): \WP_REST_Response {
		Remote::revoke();
		return new \WP_REST_Response( Remote::status() );
	}

	public function migration(): \WP_REST_Response {
		return new \WP_REST_Response( Migration::status() );
	}

	public function start_migration( \WP_REST_Request $r ) {
		$with_leads = (bool) filter_var( $r->get_param( 'with_leads' ), FILTER_VALIDATE_BOOLEAN );
		if ( $with_leads && ! current_user_can( 'bxc_stats_leads' ) ) {
			return new \WP_Error( 'bxc_forbidden', 'Importar leads requiere el permiso de acceso a leads.', array( 'status' => 403 ) );
		}
		$res = Migration::start( $with_leads );
		return is_wp_error( $res ) ? $res : new \WP_REST_Response( $res );
	}

	private static function lead_filters( \WP_REST_Request $r ): array {
		$f = array();
		foreach ( array( 'from', 'to', 'utm_campaign', 'utm_source', 'utm_medium', 'channel', 'source', 'form_ref', 'status', 'search' ) as $k ) {
			$v = $r->get_param( $k );
			if ( is_scalar( $v ) && '' !== (string) $v ) {
				$f[ $k ] = sanitize_text_field( (string) $v );
			}
		}
		foreach ( array( 'from', 'to' ) as $k ) {
			if ( isset( $f[ $k ] ) && ! Period::valid_date( $f[ $k ] ) ) {
				unset( $f[ $k ] );
			}
		}
		return $f;
	}

	public function leads( \WP_REST_Request $r ): \WP_REST_Response {
		[ $per, $off, $page ] = self::page( $r );
		// El listado muestra los datos de contacto: quien tiene el permiso los ve y la consulta queda auditada.
		[ $items, $total ] = Leads::query( self::lead_filters( $r ), $per, $off, true );
		if ( $items ) {
			Host::audit( Module::ID, 'leads_viewed', sprintf( 'Consulta de leads (%d registros, página %d)', count( $items ), $page ) );
		}
		return self::paged( $items, $total, $per, $page );
	}

	public function lead( \WP_REST_Request $r ) {
		$l = Leads::get( (int) $r['id'] );
		if ( ! $l ) {
			return new \WP_Error( 'bxc_not_found', 'Lead no encontrado.', array( 'status' => 404 ) );
		}
		Host::audit( Module::ID, 'lead_viewed', 'Lead #' . $l['id'] . ' consultado', 'bxc_stats_lead', $l['id'] );
		return new \WP_REST_Response( $l );
	}

	public function update_lead( \WP_REST_Request $r ) {
		if ( ! Leads::get( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Lead no encontrado.', array( 'status' => 404 ) );
		}
		$status = sanitize_key( (string) $r->get_param( 'status' ) );
		if ( ! Leads::set_status( (int) $r['id'], $status ) ) {
			return new \WP_Error( 'bxc_invalid', 'Estado no válido.', array( 'status' => 400, 'field' => 'status' ) );
		}
		Host::audit( Module::ID, 'lead_status', 'Lead #' . (int) $r['id'] . ': ' . Leads::STATUSES[ $status ], 'bxc_stats_lead', (int) $r['id'] );
		Host::emit( 'stats.lead.updated', array( 'id' => (int) $r['id'], 'status' => $status ) );
		return new \WP_REST_Response( Leads::get( (int) $r['id'] ) );
	}

	public function delete_lead( \WP_REST_Request $r ) {
		if ( ! Leads::delete( (int) $r['id'] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Lead no encontrado.', array( 'status' => 404 ) );
		}
		Host::audit( Module::ID, 'lead_deleted', 'Lead #' . (int) $r['id'] . ' eliminado', 'bxc_stats_lead', (int) $r['id'] );
		return new \WP_REST_Response( array( 'deleted' => true ) );
	}

	public function export_leads( \WP_REST_Request $r ) {
		if ( ! current_user_can( 'bxc_stats_export' ) ) {
			return new \WP_Error( 'bxc_forbidden', 'Exportar leads requiere también el permiso de exportación.', array( 'status' => 403 ) );
		}
		if ( ! RateLimiter::hit( 'statsleadexp:' . get_current_user_id(), 5 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas exportaciones seguidas. Espere un minuto.', array( 'status' => 429 ) );
		}
		[ $items ] = Leads::query( self::lead_filters( $r ), 20000, 0, true );
		$cols      = array();
		foreach ( array( 'created_at' => 'Fecha (UTC)', 'name' => 'Nombre', 'email' => 'Correo', 'phone' => 'Teléfono', 'form_title' => 'Formulario', 'source_label' => 'Plugin', 'page' => 'Página', 'channel_label' => 'Canal', 'referrer' => 'Referencia', 'utm_source' => 'utm_source', 'utm_medium' => 'utm_medium', 'utm_campaign' => 'utm_campaign', 'utm_term' => 'utm_term', 'utm_content' => 'utm_content', 'click_id' => 'Clic', 'status_label' => 'Estado', 'fields' => 'Otros campos' ) as $k => $l ) {
			$cols[] = array( 'key' => $k, 'label' => $l, 'format' => 'text' );
		}
		$sheets = array( array( 'title' => 'Leads', 'columns' => $cols, 'rows' => $items ) );
		$format = sanitize_key( (string) $r->get_param( 'format' ) );
		Host::audit( Module::ID, 'leads_exported', sprintf( 'Exportación de %d leads (%s)', count( $items ), $format ?: 'csv' ) );
		$name = 'leads-' . wp_date( 'Y-m-d' );
		if ( 'xlsx' === $format ) {
			$bytes = Export::xlsx( $sheets );
			return is_wp_error( $bytes ) ? $bytes : Host::raw( $bytes, 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', $name . '.xlsx' );
		}
		return Host::raw( Export::csv( $sheets ), 'text/csv; charset=utf-8', $name . '.csv' );
	}
}
