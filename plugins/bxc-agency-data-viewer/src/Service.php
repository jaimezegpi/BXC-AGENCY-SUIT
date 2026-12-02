<?php
namespace BXC\DataViewer;

defined( 'ABSPATH' ) || exit;

/**
 * Servicio `dataviewer.service`: consultas al STATS de cada sitio conectado (con caché breve),
 * comprobación periódica de las conexiones, avisos y resumen para el panel.
 */
final class Service {
	/** Operaciones que no se guardan en caché (tiempo real, datos personales o archivos). */
	private const NO_CACHE = '#^(realtime|leads.*|export|report/html|schedules/items/\d+/preview)$#';

	/** @return int[] Sitios visibles (activos y desactivados; no archivados). */
	public static function site_ids( int $client = 0, bool $only_active = false ): array {
		$mq = array( array( 'key' => '_bxc_status', 'value' => $only_active ? array( 'active' ) : array( 'active', 'disabled' ), 'compare' => 'IN' ) );
		if ( $client ) {
			$mq[] = array( 'key' => '_bxc_client_id', 'value' => $client );
		}
		return array_map( 'intval', get_posts( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 500, 'orderby' => 'title', 'order' => 'ASC', 'meta_query' => $mq ) ) ); // phpcs:ignore
	}

	/** Datos de conexión de un sitio guardado (con la clave descifrada). */
	public static function connection( int $id ): ?array {
		$rec = Module::type()->get( $id );
		if ( ! $rec ) {
			return null;
		}
		return array(
			'id'       => $id,
			'name'     => $rec['name'],
			'status'   => $rec['status'],
			'source'   => $rec['source'] ?: 'remote',
			'url'      => (string) $rec['url'],
			'site_uid' => (string) $rec['site_uid'],
			'keypass'  => Module::keypass( $id ),
			'client_id' => (int) ( $rec['client_id'] ?? 0 ),
		);
	}

	/** Invalida la caché de un sitio (cambio de credencial, URL o comprobación manual). */
	public static function flush( int $id ): void {
		update_post_meta( $id, '_bxc_dv_gen', (int) get_post_meta( $id, '_bxc_dv_gen', true ) + 1 );
	}

	/**
	 * Consulta una operación del STATS del sitio.
	 * @return array|\WP_Error Resultado normalizado ({status, data|raw|error}) o error de conexión.
	 */
	public function fetch( int $id, string $op, array $params = array(), bool $use_cache = true ): array|\WP_Error {
		$conn = self::connection( $id );
		if ( ! $conn ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		if ( 'archived' === $conn['status'] ) {
			return new \WP_Error( 'bxc_dv_archived', 'La conexión está archivada.', array( 'status' => 409 ) );
		}
		if ( 'remote' === $conn['source'] && '' === $conn['keypass'] ) {
			return new \WP_Error( 'bxc_dv_keypass', 'La conexión no tiene clave: edítela e indique la clave generada en el STATS del sitio.', array( 'status' => 409 ) );
		}
		ksort( $params );
		/**
		 * Respuesta previa (pruebas, réplicas o fuentes alternativas): un array con la forma normalizada evita la consulta.
		 * @param array|\WP_Error|null $pre
		 */
		$pre = apply_filters( 'bxc_dataviewer_pre_fetch', null, $id, $op, $params, $conn );
		if ( is_array( $pre ) || is_wp_error( $pre ) ) {
			return $pre;
		}
		$cacheable = $use_cache && ! preg_match( self::NO_CACHE, $op ) && 'local' !== $conn['source'];
		$key       = 'bxc_dv_c_' . md5( $id . '|' . (int) get_post_meta( $id, '_bxc_dv_gen', true ) . '|' . $op . '|' . wp_json_encode( $params ) );
		if ( $cacheable ) {
			$hit = get_transient( $key );
			if ( is_array( $hit ) ) {
				return $hit;
			}
		}
		$res = Client::call( $conn, $op, $params );
		if ( is_wp_error( $res ) ) {
			self::failed( $id, $res );
			return $res;
		}
		self::succeeded( $id );
		if ( $cacheable && (int) $res['status'] < 400 ) {
			// Períodos cerrados cambian poco; los que incluyen hoy, cada pocos minutos.
			$to  = (string) ( $params['to'] ?? '' );
			$ttl = ( 'custom' === ( $params['preset'] ?? '' ) && '' !== $to && $to < wp_date( 'Y-m-d' ) ) ? HOUR_IN_SECONDS : 3 * MINUTE_IN_SECONDS;
			set_transient( $key, $res, $ttl );
		}
		return $res;
	}

	private static function succeeded( int $id ): void {
		if ( 'connected' !== get_post_meta( $id, '_bxc_dv_conn', true ) ) {
			update_post_meta( $id, '_bxc_dv_conn', 'connected' );
			bxc_core_service( 'summary' )->invalidate( Module::ID );
		}
		if ( get_post_meta( $id, '_bxc_dv_failures', true ) ) {
			update_post_meta( $id, '_bxc_dv_failures', 0 );
			delete_post_meta( $id, '_bxc_dv_last_error' );
		}
		// Solo se avisa del restablecimiento si antes se avisó del fallo.
		if ( get_post_meta( $id, '_bxc_dv_alerted', true ) ) {
			delete_post_meta( $id, '_bxc_dv_alerted' );
			self::notify( $id, 'success', 'Conexión restablecida', 'El STATS del sitio vuelve a responder.' );
		}
	}

	private static function failed( int $id, \WP_Error $e ): void {
		if ( in_array( $e->get_error_code(), array( 'bxc_dv_rate', 'bxc_dv_local' ), true ) ) {
			return;
		}
		$fails = (int) get_post_meta( $id, '_bxc_dv_failures', true ) + 1;
		update_post_meta( $id, '_bxc_dv_failures', $fails );
		update_post_meta( $id, '_bxc_dv_conn', in_array( $e->get_error_code(), array( 'bxc_dv_keypass' ), true ) ? 'revoked' : 'error' );
		update_post_meta( $id, '_bxc_dv_last_error', mb_substr( $e->get_error_message(), 0, 255 ) );
		// Aviso al tercer fallo consecutivo (o inmediato si las credenciales fueron rechazadas).
		$auth = in_array( $e->get_error_code(), array( 'bxc_dv_auth', 'bxc_dv_signature' ), true );
		if ( 3 === $fails || ( 1 === $fails && $auth ) ) {
			self::notify( $id, $auth ? 'critical' : 'warning', 'Error de conexión con STATS', $e->get_error_message() );
			update_post_meta( $id, '_bxc_dv_alerted', 1 );
		}
		bxc_core_service( 'summary' )->invalidate( Module::ID );
	}

	private static function notify( int $id, string $level, string $title, string $msg ): void {
		bxc_core_service( 'notifications' )->notify(
			array(
				'module'     => Module::ID,
				'level'      => $level,
				'title'      => $title . ': ' . get_the_title( $id ),
				'message'    => $msg,
				'link'       => '/' . \BXC\Core\Frontend\Router::base() . '/dataviewer/' . $id,
				'group_key'  => 'dataviewer:' . $id . ':' . $level,
				'capability' => 'bxc_dataviewer_view',
			)
		);
	}

	/** Comprueba la conexión y actualiza el resumen de 30 días (panel, dashboard e indicadores). */
	public function check( int $id ): array|\WP_Error {
		$t0   = microtime( true );
		$ping = $this->fetch( $id, 'ping', array(), false );
		if ( is_wp_error( $ping ) ) {
			update_post_meta( $id, '_bxc_dv_last_check', current_time( 'mysql', true ) );
			return $ping;
		}
		$latency = (int) round( ( microtime( true ) - $t0 ) * 1000 );
		update_post_meta( $id, '_bxc_dv_remote', wp_slash( wp_json_encode( $ping['data'] ?? array() ) ) );
		$q   = array( 'preset' => 'last_30', 'compare' => 'previous' );
		$ov  = $this->fetch( $id, 'overview', $q, false );
		$ts  = $this->fetch( $id, 'timeseries', $q + array( 'interval' => 'day' ), false );
		$sum = array( 'at' => gmdate( 'c' ) );
		if ( ! is_wp_error( $ov ) && isset( $ov['data']['current'] ) ) {
			$c   = $ov['data']['current'];
			$d   = (array) ( $ov['data']['delta'] ?? array() );
			$sum += array(
				'sessions'       => (int) ( $c['sessions'] ?? 0 ),
				'visitors'       => (int) ( $c['visitors'] ?? 0 ),
				'pageviews'      => (int) ( $c['pageviews'] ?? 0 ),
				'conversions'    => (int) ( $c['conversions'] ?? 0 ),
				'conv_rate'      => $c['conv_rate'] ?? null,
				'leads'          => $ov['data']['leads'] ?? null,
				'delta_sessions' => $d['sessions'] ?? null,
				'delta_conv'     => $d['conversions'] ?? null,
			);
		} elseif ( ! is_wp_error( $ov ) && isset( $ov['error'] ) ) {
			$sum['error'] = $ov['error']['message'];
		}
		if ( ! is_wp_error( $ts ) && isset( $ts['data']['points'] ) ) {
			$sum['spark'] = array_map( static fn( $p ) => (int) ( $p['sessions'] ?? 0 ), array_slice( (array) $ts['data']['points'], -30 ) );
		}
		update_post_meta( $id, '_bxc_dv_overview', wp_slash( wp_json_encode( $sum ) ) );
		update_post_meta( $id, '_bxc_dv_last_check', current_time( 'mysql', true ) );
		bxc_core_service( 'summary' )->invalidate( Module::ID );
		return array( 'ok' => true, 'latency_ms' => $latency, 'remote' => $ping['data'] ?? array(), 'overview' => $sum );
	}

	/** Tarea horaria: comprueba los sitios activos. */
	public function check_all(): int {
		$n = 0;
		foreach ( self::site_ids( 0, true ) as $id ) {
			$c = self::connection( $id );
			if ( $c && ( 'local' === $c['source'] || '' !== $c['keypass'] ) ) {
				$this->check( $id );
				++$n;
			}
		}
		return $n;
	}

	public static function cached_overview( int $id ): array {
		$v = json_decode( (string) get_post_meta( $id, '_bxc_dv_overview', true ), true );
		return is_array( $v ) ? $v : array();
	}

	/** Prueba una conexión sin guardarla. */
	public function test( array $conn ): array|\WP_Error {
		$t0   = microtime( true );
		$ping = Client::call( $conn, 'ping' );
		if ( is_wp_error( $ping ) ) {
			return $ping;
		}
		if ( isset( $ping['error'] ) ) {
			return new \WP_Error( $ping['error']['code'], $ping['error']['message'], array( 'status' => 502 ) );
		}
		return array( 'ok' => true, 'latency_ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ), 'remote' => $ping['data'] ?? array() );
	}

	/** Elimina la clave guardada. */
	public function revoke( int $id ): bool|\WP_Error {
		if ( ! Module::type()->get( $id ) ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		delete_post_meta( $id, '_bxc_dv_keypass' );
		update_post_meta( $id, '_bxc_dv_conn', 'revoked' );
		self::flush( $id );
		bxc_core_service( 'audit' )->log( Module::ID, 'credential_revoked', 'Clave eliminada del visor. Revóquela también en el STATS del sitio (Estadísticas > Ajustes).', 'bxc_dlsite', $id );
		bxc_core_service( 'summary' )->invalidate( Module::ID );
		return true;
	}

	/** Panel: sitios con su resumen de 30 días (en caché) y totales. */
	public function overview( int $client = 0 ): array {
		$sites  = array();
		$totals = array( 'sites' => 0, 'connected' => 0, 'errors' => 0, 'sessions' => 0, 'visitors' => 0, 'conversions' => 0, 'leads' => 0 );
		$alerts = array();
		foreach ( self::site_ids( $client ) as $id ) {
			$rec = Module::type()->get( $id );
			if ( ! $rec ) {
				continue;
			}
			$ov = self::cached_overview( $id );
			++$totals['sites'];
			if ( 'active' === $rec['status'] ) {
				'connected' === $rec['connection'] ? ++$totals['connected'] : null;
				if ( in_array( $rec['connection'], array( 'error', 'revoked' ), true ) || $rec['legacy'] ) {
					++$totals['errors'];
					$alerts[] = array( 'site_id' => $id, 'title' => $rec['name'], 'level' => 'error' === $rec['connection'] ? 'critical' : 'warning', 'message' => $rec['legacy'] ? 'Conexión de DATA-LINK (retirado): genere una clave en el STATS del sitio y actualice la conexión.' : ( $rec['last_error'] ?: 'Sin credencial.' ) );
				}
			}
			foreach ( array( 'sessions', 'visitors', 'conversions', 'leads' ) as $k ) {
				$totals[ $k ] += (int) ( $ov[ $k ] ?? 0 );
			}
			$sites[] = array(
				'id'            => $id,
				'name'          => $rec['name'],
				'url'           => $rec['url'],
				'source'        => $rec['source'],
				'status'        => $rec['status'],
				'connection'    => $rec['connection'],
				'legacy'        => $rec['legacy'],
				'client_name'   => ! empty( $rec['client_id'] ) ? (string) ( bxc_core_service( 'clients' )->get( (int) $rec['client_id'] )['trade_name'] ?? '' ) : '',
				'last_check_at' => $rec['last_check_at'],
				'overview'      => $ov,
			);
		}
		return array( 'version' => BXC_DATAVIEWER_VERSION, 'totals' => $totals, 'sites' => $sites, 'alerts' => $alerts, 'local_available' => Client::local_available() );
	}
}
