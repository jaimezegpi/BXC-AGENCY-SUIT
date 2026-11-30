<?php
namespace BXC\Stats;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * Embudos: pasos ordenados (página vista o evento) dentro de la misma sesión. Un paso cuenta si ocurre
 * después del anterior. Resultado: sesiones por paso, conversión entre pasos y abandono.
 */
final class Funnels {
	public const MAX_STEPS = 8;
	public const MAX_ROWS  = 200000;
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => Module::ID,
					'post_type'       => 'bxc_stats_funnel',
					'label'           => 'Embudo',
					'event_prefix'    => 'stats_funnel',
					'title_field'     => 'name',
					'statuses'        => array( 'active' => 'Activo', 'archived' => 'Archivado' ),
					'archived_status' => 'archived',
					'fields'          => array(
						'name'  => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 120 ),
						'steps' => array( 'type' => 'json', 'sanitize' => array( self::class, 'sanitize_steps' ) ),
						'notes' => array( 'type' => 'text', 'max' => 2000 ),
					),
					'hooks'           => array( 'validate' => array( self::class, 'validate' ) ),
				)
			);
		}
		return self::$type;
	}

	public static function sanitize_steps( $v ): array {
		$out = array();
		foreach ( array_slice( is_array( $v ) ? $v : array(), 0, self::MAX_STEPS ) as $s ) {
			if ( ! is_array( $s ) ) {
				continue;
			}
			$type  = in_array( $s['type'] ?? '', array( 'pageview', 'event' ), true ) ? $s['type'] : 'pageview';
			$match = in_array( $s['match'] ?? '', array( 'equals', 'starts', 'contains' ), true ) ? $s['match'] : 'equals';
			$value = mb_substr( sanitize_text_field( (string) ( $s['value'] ?? '' ) ), 0, 190 );
			if ( 'event' === $type ) {
				$value = Events::sanitize_key( $value );
			}
			if ( '' === $value ) {
				continue;
			}
			$out[] = array( 'type' => $type, 'match' => $match, 'value' => $value, 'label' => mb_substr( sanitize_text_field( (string) ( $s['label'] ?? '' ) ), 0, 80 ) );
		}
		return $out;
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		if ( count( $d['steps'] ) < 2 ) {
			return new \WP_Error( 'bxc_invalid', 'Un embudo necesita al menos 2 pasos.', array( 'status' => 400, 'field' => 'steps' ) );
		}
		return $d;
	}

	/** Calcula el embudo para una consulta normalizada (Query::normalize). */
	public static function compute( array $funnel, array $q ): array {
		global $wpdb;
		$p     = $q['period'];
		$h     = Installer::t( 'hits' );
		$steps = $funnel['steps'];
		if ( 'raw' !== Query::mode( $p['from'] ) ) {
			return array( 'steps' => array(), 'note' => 'Los embudos solo pueden calcularse dentro de la retención de detalle (' . (int) Settings::get( 'raw_retention_days' ) . ' días).' );
		}
		$scope = '';
		if ( $q['filters'] ) {
			// Restringe a sesiones del segmento.
			$scope = ' AND h.session IN (SELECT s.sid FROM ' . Installer::t( 'sessions' ) . ' s WHERE ' . Query::where( $p['from'], $p['to'], $q['filters'] ) . ')';
		}
		$prev      = null; // session => tiempo del paso anterior
		$out       = array();
		$truncated = false;
		$first     = 0;
		foreach ( $steps as $i => $st ) {
			if ( 'event' === $st['type'] ) {
				$cond = $wpdb->prepare( 'h.type = 2 AND h.event_key = %s', $st['value'] );
			} else {
				$cond = 'h.type = 1 AND ' . ( 'equals' === $st['match'] ? $wpdb->prepare( 'h.path = %s', $st['value'] ) : $wpdb->prepare( 'h.path LIKE %s', ( 'contains' === $st['match'] ? '%' : '' ) . $wpdb->esc_like( $st['value'] ) . '%' ) );
			}
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT h.session, h.created_at FROM $h h WHERE h.day BETWEEN %s AND %s AND h.session <> '' AND $cond$scope ORDER BY h.created_at LIMIT %d", $p['from'], $p['to'], self::MAX_ROWS ), ARRAY_A ); // phpcs:ignore
			if ( count( $rows ) >= self::MAX_ROWS ) {
				$truncated = true;
			}
			$reached = array();
			foreach ( $rows as $r ) {
				$sid = $r['session'];
				if ( isset( $reached[ $sid ] ) ) {
					continue;
				}
				if ( null === $prev ) {
					$reached[ $sid ] = $r['created_at'];
				} elseif ( isset( $prev[ $sid ] ) && $r['created_at'] >= $prev[ $sid ] ) {
					$reached[ $sid ] = $r['created_at'];
				}
			}
			$n = count( $reached );
			if ( 0 === $i ) {
				$first = $n;
			}
			$before = null === $prev ? $n : count( $prev );
			$out[]  = array(
				'index'      => $i + 1,
				'label'      => $st['label'] ?: ( 'event' === $st['type'] ? Events::label( $st['value'] ) : $st['value'] ),
				'type'       => $st['type'],
				'value'      => $st['value'],
				'sessions'   => $n,
				'rate_prev'  => $before > 0 ? round( $n / $before * 100, 1 ) : 0,
				'rate_total' => $first > 0 ? round( $n / $first * 100, 1 ) : 0,
				'dropoff'    => max( 0, $before - $n ),
			);
			$prev = $reached;
		}
		return array( 'steps' => $out, 'conversion' => $first > 0 ? round( end( $out )['sessions'] / $first * 100, 2 ) : 0, 'note' => $truncated ? 'Volumen muy alto: el cálculo se limitó a los primeros ' . number_format_i18n( self::MAX_ROWS ) . ' registros por paso.' : '' );
	}
}
