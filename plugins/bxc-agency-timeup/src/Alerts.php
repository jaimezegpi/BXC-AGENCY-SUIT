<?php
namespace BXC\Timeup;

use BXC\Core\Frontend\Router;

defined( 'ABSPATH' ) || exit;

/**
 * Incidentes y alertas: un incidente por control fallido mientras dure el problema (sin alertas repetidas),
 * confirmación tras N fallos consecutivos, recordatorio configurable y aviso de recuperación.
 */
final class Alerts {
	/** Controles cuyo aviso es puntual (un cambio detectado), no un estado que se mantiene. */
	public const ONE_SHOT = array( 'html', 'unexpected' );

	/**
	 * @param array $m      Registro del monitor.
	 * @param array $result Resultado de Runner::run.
	 * @param array $streak Fallos consecutivos por control.
	 * @return array Nuevo contador de rachas.
	 */
	public static function evaluate( array $m, array $result, array $streak ): array {
		$checks = Checks::sanitize_checks( $m['checks'] ?? array() );
		$cfg    = Checks::sanitize_config( $m['config'] ?? array() );
		$alerts = Checks::sanitize_alerts( $m['alerts'] ?? array() );
		$res    = $result['results'];
		$conn   = 'fail' === ( $res['connection']['state'] ?? '' );
		foreach ( Checks::ALL as $key => $def ) {
			if ( empty( $checks[ $key ] ) || ! isset( $res[ $key ] ) ) {
				continue;
			}
			$r       = $res[ $key ];
			$failing = in_array( $r['state'], array( 'fail', 'warn' ), true );
			// El cambio de contenido (warn) es puntual; el texto requerido ausente (fail) es un estado.
			$one_shot = in_array( $key, self::ONE_SHOT, true ) || ( 'content' === $key && 'warn' === $r['state'] );
			// Con la conexión caída, "HTTP" es consecuencia directa: un solo incidente (conexión).
			if ( $conn && 'http' === $key ) {
				$failing = false;
			}
			// Con HTTP caído (5xx/sin respuesta), "Código de respuesta" duplicaría el incidente.
			if ( 'status' === $key && ( $conn || 'fail' === ( $res['http']['state'] ?? '' ) ) ) {
				$failing = false;
			}
			$streak[ $key ] = $failing ? ( (int) ( $streak[ $key ] ?? 0 ) + 1 ) : 0;
			$severity       = $alerts['severity'][ $key ] ?? $def['severity'];
			if ( 'ssl_expiry' === $key && 'fail' === $r['state'] ) {
				$severity = 'critical';
			}
			$enabled = $alerts['enabled'] && ! empty( $alerts['types'][ $key ] );
			// Un control informativo sin alerta (p. ej. cabeceras) se muestra en el informe, sin abrir incidente.
			if ( 'info' === $def['impact'] && empty( $alerts['types'][ $key ] ) && ! Repository::open_incident( (int) $m['id'], $key ) ) {
				continue;
			}

			if ( $one_shot ) {
				if ( $failing && $enabled ) {
					self::send( $m, $severity, $def['label'] . ': ' . $m['name'], $r['message'], 'timeup:' . $m['id'] . ':' . $key, $alerts );
				}
				continue;
			}
			$open      = Repository::open_incident( (int) $m['id'], $key );
			$threshold = 'down' === $def['impact'] ? $cfg['confirm_after'] : 1;
			if ( $failing && $streak[ $key ] >= $threshold ) {
				if ( ! $open ) {
					$title = $def['label'] . ' — ' . $m['name'];
					$iid   = Repository::create_incident( (int) $m['id'], $key, $severity, $title, $r['message'] );
					Repository::event( (int) $m['id'], 'incident', 'Incidente abierto: ' . $def['label'], array( 'incident_id' => $iid, 'message' => $r['message'] ), $severity );
					if ( $enabled ) {
						self::send( $m, $severity, $title, $r['message'], 'timeup:' . $m['id'] . ':' . $key, $alerts );
						Repository::update_incident( $iid, array( 'notified_at' => Repository::now(), 'notify_count' => 1 ) );
					}
					do_action( 'bxc_timeup_incident_opened', $iid, $m, $key, $severity );
					bxc_core_service( 'events' )->emit( 'monitor.down', array( 'id' => (int) $m['id'], 'incident_id' => $iid, 'check' => $key, 'severity' => $severity ) );
				} else {
					$upd = array( 'last_seen_at' => Repository::now(), 'occurrences' => (int) $open['occurrences'] + 1, 'message' => $r['message'] );
					if ( $severity !== $open['severity'] && 'critical' === $severity ) {
						$upd['severity'] = 'critical';
					}
					$repeat = (int) $alerts['repeat'];
					$last   = $open['notified_at'] ? strtotime( $open['notified_at'] . ' UTC' ) : 0;
					if ( $enabled && $repeat > 0 && ! (int) $open['acknowledged_by'] && ( time() - $last ) >= $repeat * MINUTE_IN_SECONDS ) {
						$mins = (int) round( ( time() - strtotime( $open['started_at'] . ' UTC' ) ) / 60 );
						self::send( $m, $upd['severity'] ?? $open['severity'], 'Persiste: ' . $open['title'], sprintf( '%s (hace %s).', $r['message'], self::duration( $mins ) ), 'timeup:' . $m['id'] . ':' . $key . ':r', $alerts );
						$upd['notified_at']  = Repository::now();
						$upd['notify_count'] = (int) $open['notify_count'] + 1;
					}
					Repository::update_incident( (int) $open['id'], $upd );
				}
			} elseif ( $open && 'ok' === $r['state'] ) {
				Repository::update_incident( (int) $open['id'], array( 'status' => 'resolved', 'resolved_at' => Repository::now() ) );
				$mins = (int) round( ( time() - strtotime( $open['started_at'] . ' UTC' ) ) / 60 );
				Repository::event( (int) $m['id'], 'recovered', 'Normalizado: ' . $def['label'], array( 'incident_id' => (int) $open['id'], 'duration_min' => $mins ), 'info' );
				if ( $alerts['recovery'] && (int) $open['notify_count'] > 0 ) {
					self::send( $m, 'success', 'Recuperado: ' . $open['title'], sprintf( 'El control "%s" volvió a la normalidad tras %s.', $def['label'], self::duration( $mins ) ), 'timeup:' . $m['id'] . ':' . $key . ':ok', $alerts );
				}
				bxc_core_service( 'events' )->emit( 'monitor.recovered', array( 'id' => (int) $m['id'], 'incident_id' => (int) $open['id'], 'check' => $key ) );
			}
		}
		return $streak;
	}

	/** Notificación interna (Core) y correo a los destinatarios propios del monitor. */
	private static function send( array $m, string $level, string $title, string $message, string $group, array $alerts ): void {
		$link = '/' . Router::base() . '/timeup/' . (int) $m['id'];
		if ( $alerts['internal'] ) {
			bxc_core_service( 'notifications' )->notify(
				array(
					'module'     => 'timeup',
					'level'      => $level,
					'title'      => $title,
					'message'    => $message . ' · ' . $m['url'],
					'link'       => $link,
					'group_key'  => $group,
					'user_ids'   => $alerts['users'],
					'capability' => 'bxc_timeup_view',
				)
			);
		}
		if ( '' !== $alerts['email'] ) {
			$brand = (string) \BXC\Core\Install\Settings::get( 'brand_name' );
			$body  = sprintf( "%s\n\n%s\nURL: %s\nNivel: %s\nDetalle: %s\n\n— %s TIMEUP", $title, $message, $m['url'], $level, home_url( $link ), $brand );
			wp_mail( array_map( 'trim', explode( ',', $alerts['email'] ) ), sprintf( '[%s] %s', $brand, $title ), $body );
		}
	}

	public static function duration( int $mins ): string {
		if ( $mins < 60 ) {
			return max( 1, $mins ) . ' min';
		}
		if ( $mins < 1440 ) {
			return floor( $mins / 60 ) . ' h ' . ( $mins % 60 ) . ' min';
		}
		return floor( $mins / 1440 ) . ' d ' . floor( ( $mins % 1440 ) / 60 ) . ' h';
	}
}
