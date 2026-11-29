<?php
namespace BXC\Core\Dashboard;

use BXC\Core\Audit\ErrorLog;
use BXC\Core\Clients\ClientService;
use BXC\Core\Install\Schema;
use BXC\Core\Install\Settings;
use BXC\Core\Modules\ModuleRegistry;

defined( 'ABSPATH' ) || exit;

/**
 * Resúmenes del dashboard. Cada módulo aporta un callback `summary` cuyo resultado se cachea;
 * nunca se consultan todos los módulos en cada carga.
 */
final class SummaryService {
	/** Indicadores globales y módulo que los provee. */
	public const INDICATORS = array(
		'campaigns_active' => array( 'Campañas activas', 'campaigns' ),
		'tasks_pending'    => array( 'Tareas pendientes', 'tasks' ),
		'tasks_overdue'    => array( 'Tareas atrasadas', 'tasks' ),
		'emailings'        => array( 'Emailings generados', 'emms' ),
		'qr_codes'         => array( 'QR generados', 'qr' ),
		'urls'             => array( 'URLs creadas', 'url' ),
		'assets'           => array( 'Recursos disponibles', 'assets' ),
		'sites_monitored'  => array( 'Sitios monitoreados', 'timeup' ),
		'alerts_critical'  => array( 'Alertas críticas', 'core' ),
		'reports_latest'   => array( 'Informes (30 días)', 'reports' ),
	);

	public function __construct( private ModuleRegistry $modules, private ClientService $clients ) {}

	/** @return array{count:int,status:string,metrics:array<string,int|float>,generated_at:string} */
	public function module_summary( string $id ): array {
		$module = $this->modules->get( $id );
		$empty  = array( 'count' => 0, 'status' => 'unknown', 'metrics' => array(), 'generated_at' => gmdate( 'c' ) );
		if ( ! $module || ! $module->summary || ! $this->modules->is_active( $id ) ) {
			return $empty;
		}
		$key    = 'bxc_sum_' . $id;
		$cached = get_transient( $key );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		try {
			$data = (array) call_user_func( $module->summary );
			$out  = array(
				'count'        => (int) ( $data['count'] ?? 0 ),
				'status'       => in_array( $data['status'] ?? 'ok', array( 'ok', 'warning', 'error' ), true ) ? $data['status'] : 'ok',
				'metrics'      => array_map( static fn( $v ) => is_numeric( $v ) ? $v + 0 : 0, (array) ( $data['metrics'] ?? array() ) ),
				'generated_at' => gmdate( 'c' ),
			);
		} catch ( \Throwable $e ) {
			ErrorLog::write( 'error', $id, 'Error en resumen del módulo: ' . $e->getMessage() );
			$out = array_merge( $empty, array( 'status' => 'error' ) );
		}
		set_transient( $key, $out, (int) Settings::get( 'summary_cache_seconds' ) );
		return $out;
	}

	public function invalidate( string $module_id ): void {
		delete_transient( 'bxc_sum_' . sanitize_key( $module_id ) );
	}

	/** @return array<string,mixed> */
	public function dashboard( int $user_id ): array {
		$apps = array();
		foreach ( $this->modules->visible() as $m ) {
			$s      = $this->module_summary( $m->id );
			$apps[] = array_merge( $m->to_array(), array( 'summary' => $s ) );
		}
		$indicators = array();
		/** Permite a los módulos declarar indicadores adicionales: clave => [ etiqueta, id_módulo ]. No sobrescribe los del Core. */
		$defs = self::INDICATORS + (array) apply_filters( 'bxc_core_indicators', array() );
		foreach ( $defs as $key => [ $label, $provider ] ) {
			$value = null;
			if ( 'core' === $provider ) {
				$value = $this->critical_alerts( $user_id );
			} elseif ( $this->modules->is_active( $provider ) && current_user_can( $this->modules->get( $provider )->access_cap ) ) {
				$value = $this->module_summary( $provider )['metrics'][ $key ] ?? 0;
			}
			$indicators[] = array( 'key' => $key, 'label' => $label, 'module' => $provider, 'value' => $value, 'available' => null !== $value );
		}
		$counts = $this->clients->counts();
		return array(
			'apps'       => $apps,
			'indicators' => $indicators,
			'clients'    => array( 'total' => array_sum( $counts ) - $counts['archived'], 'by_status' => $counts ),
		);
	}

	private function critical_alerts( int $user_id ): int {
		global $wpdb;
		$t = Schema::table( 'notifications' );
		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE user_id = %d AND level = 'critical' AND read_at IS NULL", $user_id ) ); // phpcs:ignore
	}
}
