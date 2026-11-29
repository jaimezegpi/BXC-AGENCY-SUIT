<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Registro de fuentes de datos para informes.
 *
 * Cada módulo aporta conjuntos de datos (datasets) por el filtro `bxc_reports_sources`:
 *   'modulo.clave' => [
 *     'module' => 'timeup', 'label' => 'Disponibilidad', 'cap' => 'bxc_timeup_view',
 *     'indicators' => [ 'uptime' => 'Disponibilidad', … ], 'displays' => [ 'kpis', 'chart', 'table' ],
 *     'fetch' => callable( array $ctx ): array,   // ver Sources::result()
 *   ]
 * Contexto: client_id, campaign_id, from, to, prev_from, prev_to, days, compare, user_id.
 * REPORTS incluye adaptadores para los módulos de la suite (src/Sources/*); son de solo lectura.
 * Todo valor indica su naturaleza: real (medido), estimate (estimado) o unavailable (no disponible).
 */
final class Sources {
	private static ?array $cache = null;

	/** @return array<string,array> */
	public static function all(): array {
		if ( null === self::$cache ) {
			$builtin = array_merge(
				Sources\Campaigns::datasets(),
				Sources\Tasks::datasets(),
				Sources\Emms::datasets(),
				Sources\Qr::datasets(),
				Sources\Url::datasets(),
				Sources\Timeup::datasets(),
				Sources\DataViewer::datasets()
			);
			$all = (array) apply_filters( 'bxc_reports_sources', $builtin );
			foreach ( $all as $k => $d ) {
				if ( ! preg_match( '/^[a-z0-9_]+\.[a-z0-9_]+$/', (string) $k ) || ! is_array( $d ) || empty( $d['module'] ) || ! is_callable( $d['fetch'] ?? null ) ) {
					unset( $all[ $k ] );
				}
			}
			self::$cache = $all;
		}
		return self::$cache;
	}

	public static function reset(): void {
		self::$cache = null;
	}

	public static function get( string $key ): ?array {
		return self::all()[ $key ] ?? null;
	}

	/** Catálogo para la interfaz (sin callables), indicando disponibilidad para el usuario actual. */
	public static function catalog(): array {
		$out = array();
		foreach ( self::all() as $k => $d ) {
			$active = bxc_core()->modules()->is_active( $d['module'] );
			$out[]  = array(
				'key'         => $k,
				'module'      => $d['module'],
				'module_name' => $active ? bxc_core()->modules()->get( $d['module'] )->name : $d['module'],
				'label'       => (string) $d['label'],
				'description' => (string) ( $d['description'] ?? '' ),
				'indicators'  => (array) ( $d['indicators'] ?? array() ),
				'displays'    => array_values( array_intersect( (array) ( $d['displays'] ?? array( 'kpis' ) ), array( 'kpis', 'chart', 'table' ) ) ),
				'needs'       => (string) ( $d['needs'] ?? '' ),
				'available'   => $active && current_user_can( (string) ( $d['cap'] ?? 'bxc_reports_view' ) ),
				'reason'      => ! $active ? 'Módulo no activo' : ( current_user_can( (string) ( $d['cap'] ?? 'bxc_reports_view' ) ) ? '' : 'Sin permiso para este módulo' ),
			);
		}
		return $out;
	}

	/**
	 * Ejecuta un dataset con controles: módulo activo, permiso del usuario, requisitos (cliente/campaña), errores aislados.
	 */
	public static function fetch( string $key, array $ctx ): array {
		$d = self::get( $key );
		if ( ! $d ) {
			return self::unavailable( 'Fuente de datos desconocida.', $key );
		}
		if ( ! bxc_core()->modules()->is_active( $d['module'] ) ) {
			return self::unavailable( 'El módulo de origen no está activo.', $key, $d );
		}
		if ( ! empty( $d['cap'] ) && ! user_can( (int) $ctx['user_id'], (string) $d['cap'] ) ) {
			return self::unavailable( 'El usuario que generó el informe no tiene permiso para ver estos datos.', $key, $d );
		}
		if ( 'campaign' === ( $d['needs'] ?? '' ) && empty( $ctx['campaign_id'] ) ) {
			return self::unavailable( 'Seleccione una campaña para esta sección.', $key, $d );
		}
		if ( 'client' === ( $d['needs'] ?? '' ) && empty( $ctx['client_id'] ) && empty( $ctx['campaign_id'] ) ) {
			return self::unavailable( 'Seleccione un cliente o una campaña para esta sección.', $key, $d );
		}
		try {
			$r = (array) call_user_func( $d['fetch'], $ctx );
		} catch ( \Throwable $e ) {
			\BXC\Core\Audit\ErrorLog::write( 'error', 'reports', sprintf( 'Fuente %s: %s', $key, $e->getMessage() ) );
			return self::unavailable( 'No se pudieron obtener los datos (error interno registrado).', $key, $d );
		}
		$r['source'] = $key;
		$r['module'] = $d['module'];
		$r['label']  = ( $r['label'] ?? '' ) ?: $d['label'];
		return self::normalize( $r );
	}

	/* ------------------------------------------------------------------ Constructores de resultados */

	public static function unavailable( string $note, string $key = '', ?array $d = null ): array {
		return self::normalize( array( 'status' => 'unavailable', 'note' => $note, 'source' => $key, 'module' => $d['module'] ?? '', 'label' => $d['label'] ?? '' ) );
	}

	/**
	 * Indicador. $format: int|float|pct|ms|minutes|text|money. $status: real|estimate|unavailable.
	 * $delta: variación porcentual respecto al período anterior (null = sin comparación).
	 */
	public static function kpi( string $key, string $label, $value, string $format = 'int', ?float $delta = null, string $status = 'real', string $note = '', bool $inverse = false ): array {
		return array(
			'key'     => $key,
			'label'   => $label,
			'value'   => 'unavailable' === $status ? null : $value,
			'format'  => $format,
			'delta'   => $delta,
			'inverse' => $inverse,
			'status'  => $status,
			'note'    => $note,
		);
	}

	public static function delta( $cur, $prev ): ?float {
		return is_numeric( $cur ) && is_numeric( $prev ) && $prev > 0 ? round( ( $cur - $prev ) / $prev * 100, 1 ) : null;
	}

	/** Serie diaria completa (rellena días sin datos con 0). */
	public static function days( string $from, string $to ): array {
		$out = array();
		for ( $t = strtotime( $from . ' 12:00:00 UTC' ), $e = strtotime( $to . ' 12:00:00 UTC' ); $t <= $e; $t += DAY_IN_SECONDS ) {
			$out[] = gmdate( 'Y-m-d', $t );
		}
		return $out;
	}

	public static function normalize( array $r ): array {
		$r += array( 'status' => 'real', 'note' => '', 'as_of' => null, 'kpis' => array(), 'chart' => null, 'table' => null, 'notes' => array() );
		if ( ! in_array( $r['status'], array( 'real', 'partial', 'unavailable' ), true ) ) {
			$r['status'] = 'real';
		}
		$r['kpis'] = array_values( array_filter( (array) $r['kpis'], 'is_array' ) );
		return $r;
	}

	/** Registros de un módulo para el alcance del informe: campaña (si tiene registros) o cliente. @return int[] */
	public static function scope_ids( \BXC\Core\Records\RecordType $type, array $ctx, bool $include_archived = false ): array {
		$base = array( 'include_archived' => $include_archived );
		if ( ! empty( $ctx['campaign_id'] ) ) {
			[ $items ] = $type->query( $base + array( 'campaign_id' => (int) $ctx['campaign_id'] ), 500, 0 );
			if ( $items || empty( $ctx['client_id'] ) ) {
				return array_map( static fn( $i ) => (int) $i['id'], $items );
			}
		}
		if ( ! empty( $ctx['client_id'] ) ) {
			[ $items ] = $type->query( $base + array( 'client_id' => (int) $ctx['client_id'] ), 500, 0 );
			return array_map( static fn( $i ) => (int) $i['id'], $items );
		}
		[ $items ] = $type->query( $base, 500, 0 );
		return array_map( static fn( $i ) => (int) $i['id'], $items );
	}

	/** Etiqueta de alcance para notas ("de la campaña X" / "del cliente Y" / "de toda la agencia"). */
	public static function scope_label( array $ctx ): string {
		if ( ! empty( $ctx['campaign_id'] ) && bxc_core()->modules()->is_active( 'campaigns' ) ) {
			$c = \BXC\Campaigns\Module::type()->get( (int) $ctx['campaign_id'] );
			if ( $c ) {
				return 'de la campaña «' . $c['name'] . '»';
			}
		}
		if ( ! empty( $ctx['client_id'] ) ) {
			$c = bxc_core_service( 'clients' )->get( (int) $ctx['client_id'] );
			if ( $c ) {
				return 'del cliente «' . $c['trade_name'] . '»';
			}
		}
		return 'de toda la agencia';
	}
}
