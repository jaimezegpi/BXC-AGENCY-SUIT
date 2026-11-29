<?php
namespace BXC\DataViewer;

defined( 'ABSPATH' ) || exit;

/** Servicio `dataviewer.service`. */
final class Service {
	/** @return int[] Sitios visibles (activos y desactivados; no archivados). */
	public static function site_ids( int $client = 0, bool $only_active = false ): array {
		$mq = array( array( 'key' => '_bxc_status', 'value' => $only_active ? array( 'active' ) : array( 'active', 'disabled' ), 'compare' => 'IN' ) );
		if ( $client ) {
			$mq[] = array( 'key' => '_bxc_client_id', 'value' => $client );
		}
		return array_map( 'intval', get_posts( array( 'post_type' => 'bxc_dlsite', 'post_status' => 'any', 'fields' => 'ids', 'numberposts' => 500, 'orderby' => 'title', 'order' => 'ASC', 'meta_query' => $mq ) ) ); // phpcs:ignore
	}

	/** Encola la sincronización de los sitios activos con credencial (tarea horaria). */
	public function dispatch(): int {
		$n = 0;
		foreach ( self::site_ids( 0, true ) as $id ) {
			if ( get_post_meta( $id, '_bxc_dv_keypass', true ) ) {
				bxc_core_service( 'scheduler' )->enqueue( 'dataviewer.sync', array( 'id' => $id ) );
				++$n;
			}
		}
		return $n;
	}

	public function sync( int $id, string $trigger = 'manual' ): array|\WP_Error {
		$m = Module::type()->get( $id );
		if ( ! $m ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		if ( 'active' !== $m['status'] ) {
			return new \WP_Error( 'bxc_disabled', 'La instalación está desactivada.', array( 'status' => 409 ) );
		}
		if ( ! $m['has_keypass'] ) {
			return new \WP_Error( 'bxc_dv_keypass', 'La instalación no tiene credencial (fue revocada). Indique una nueva KEYPASS.', array( 'status' => 409 ) );
		}
		return Sync::run( $id, $trigger );
	}

	/** Prueba una conexión (guardada o no) sin almacenar datos. */
	public function test( array $conn, int $id = 0 ): array|\WP_Error {
		$t0   = microtime( true );
		$ping = Client::get( $conn, 'ping' );
		if ( is_wp_error( $ping ) ) {
			if ( $id ) {
				update_post_meta( $id, '_bxc_dv_conn', 'error' );
				update_post_meta( $id, '_bxc_dv_last_error', $ping->get_error_message() );
			}
			return $ping;
		}
		if ( ! hash_equals( strtolower( (string) $conn['site_uid'] ), (string) ( $ping['site_id'] ?? '' ) ) ) {
			return new \WP_Error( 'bxc_dv_site', 'El identificador devuelto no coincide con el configurado.', array( 'status' => 400 ) );
		}
		if ( $id ) {
			update_post_meta( $id, '_bxc_dv_remote', wp_slash( wp_json_encode( $ping ) ) );
			if ( 'connected' !== get_post_meta( $id, '_bxc_dv_conn', true ) && get_post_meta( $id, '_bxc_dv_last_sync', true ) ) {
				update_post_meta( $id, '_bxc_dv_conn', 'connected' );
			}
			delete_post_meta( $id, '_bxc_dv_last_error' );
		}
		return array( 'ok' => true, 'latency_ms' => (int) round( ( microtime( true ) - $t0 ) * 1000 ), 'remote' => array_intersect_key( $ping, array_flip( array( 'name', 'home', 'wp_version', 'plugin_version', 'api', 'timezone', 'collect', 'cf7_active', 'counts', 'server_time' ) ) ) );
	}

	/** Revoca localmente: elimina la credencial cifrada. Los datos sincronizados se conservan. */
	public function revoke( int $id ): bool|\WP_Error {
		if ( ! Module::type()->get( $id ) ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		delete_post_meta( $id, '_bxc_dv_keypass' );
		update_post_meta( $id, '_bxc_dv_conn', 'revoked' );
		bxc_core_service( 'audit' )->log( Module::ID, 'credential_revoked', 'Credencial eliminada del visor. Revoque también la KEYPASS en el sitio (Ajustes > BXC DATA-LINK).', 'bxc_dlsite', $id );
		bxc_core_service( 'summary' )->invalidate( Module::ID );
		return true;
	}

	/** @return array{0:string,1:string,2:string,3:string} [from, to, prev_from, prev_to] */
	public static function period( ?string $from, ?string $to, int $default_days = 30 ): array {
		$ok   = static fn( $d ) => is_string( $d ) && preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', $d, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] );
		$to   = $ok( $to ) ? $to : wp_date( 'Y-m-d' );
		$from = $ok( $from ) ? $from : gmdate( 'Y-m-d', strtotime( $to . ' -' . ( $default_days - 1 ) . ' days' ) );
		if ( $from > $to ) {
			[ $from, $to ] = array( $to, $from );
		}
		if ( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS > 730 ) {
			$from = gmdate( 'Y-m-d', strtotime( $to . ' -730 days' ) );
		}
		$len = (int) round( ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS ) + 1;
		$pto = gmdate( 'Y-m-d', strtotime( $from . ' -1 day' ) );
		return array( $from, $to, gmdate( 'Y-m-d', strtotime( $pto . ' -' . ( $len - 1 ) . ' days' ) ), $pto );
	}

	private static function delta( int|float $cur, int|float $prev ): ?float {
		return $prev > 0 ? round( ( $cur - $prev ) / $prev * 100, 1 ) : null;
	}

	/** Dashboard general (solo caché local). */
	public function overview( ?string $from = null, ?string $to = null, int $client = 0 ): array {
		[ $from, $to, $pf, $pt ] = self::period( $from, $to );
		$ids   = self::site_ids( $client );
		$sites = array();
		$k     = array( 'total' => count( $ids ), 'connected' => 0, 'disconnected' => 0, 'pending' => 0, 'disabled' => 0 );
		foreach ( $ids as $id ) {
			$m  = Module::type()->get( $id );
			$tt = Repository::traffic_totals( array( $id ), $from, $to );
			if ( 'disabled' === $m['status'] ) {
				++$k['disabled'];
			} elseif ( 'connected' === $m['connection'] ) {
				++$k['connected'];
			} elseif ( 'pending' === $m['connection'] ) {
				++$k['pending'];
			} else {
				++$k['disconnected'];
			}
			$sites[] = array(
				'id'           => $id,
				'name'         => $m['name'],
				'url'          => $m['url'],
				'client_id'    => $m['client_id'],
				'client_name'  => $m['client_id'] ? (string) ( bxc_core_service( 'clients' )->get( $m['client_id'] )['trade_name'] ?? '' ) : '',
				'status'       => $m['status'],
				'connection'   => $m['connection'],
				'last_sync_at' => $m['last_sync_at'],
				'last_error'   => $m['last_error'],
				'stale'        => $m['stale'],
				'visitors'     => $tt['visitors'],
				'sessions'     => $tt['sessions'],
				'pageviews'    => $tt['pageviews'],
				'forms'        => Repository::forms_count( array( $id ), $from, $to ),
				'spark'        => array_column( Repository::traffic_daily( array( $id ), gmdate( 'Y-m-d', strtotime( $to . ' -13 days' ) ), $to ), 'sessions' ),
			);
		}
		$cur  = Repository::traffic_totals( $ids, $from, $to );
		$prev = Repository::traffic_totals( $ids, $pf, $pt );
		$fc   = Repository::forms_count( $ids, $from, $to );
		$fp   = Repository::forms_count( $ids, $pf, $pt );
		$alerts = array();
		foreach ( $sites as $s ) {
			if ( 'active' !== $s['status'] ) {
				continue;
			}
			if ( in_array( $s['connection'], array( 'error', 'revoked' ), true ) ) {
				$alerts[] = array( 'site_id' => $s['id'], 'level' => 'revoked' === $s['connection'] ? 'critical' : 'warning', 'title' => $s['name'], 'message' => 'revoked' === $s['connection'] ? 'Credencial revocada: no se sincroniza.' : ( $s['last_error'] ?: 'Error de conexión.' ) );
			} elseif ( $s['stale'] && 'connected' === $s['connection'] ) {
				$alerts[] = array( 'site_id' => $s['id'], 'level' => 'warning', 'title' => $s['name'], 'message' => 'Sin sincronizar hace más de 3 horas.' );
			}
		}
		return array(
			'period'    => array( 'from' => $from, 'to' => $to, 'prev_from' => $pf, 'prev_to' => $pt ),
			'kpis'      => array(
				'sites'          => $k['total'],
				'connected'      => $k['connected'],
				'disconnected'   => $k['disconnected'],
				'pending'        => $k['pending'],
				'disabled'       => $k['disabled'],
				'records_total'  => Repository::forms_total( $ids ),
				'visitors'       => $cur['visitors'],
				'visitors_delta' => self::delta( $cur['visitors'], $prev['visitors'] ),
				'sessions'       => $cur['sessions'],
				'pageviews'      => $cur['pageviews'],
				'campaigns'      => Repository::count_campaigns( $ids, $from, $to ),
				'forms'          => $fc,
				'forms_delta'    => self::delta( $fc, $fp ),
				'alerts'         => count( $alerts ),
			),
			'daily'     => Repository::traffic_daily( $ids, $from, $to ),
			'forms_daily' => Repository::forms_daily( $ids, $from, $to ),
			'sites'     => $sites,
			'alerts'    => $alerts,
			'syncs'     => array_map( static fn( $s ) => $s + array( 'site_name' => get_the_title( $s['site_id'] ) ), Repository::latest_syncs( $ids, 10 ) ),
			'campaigns' => Repository::campaigns( $ids, $from, $to, 8 ),
		);
	}

	/** Informe individual: formularios, tráfico y actividad, con comparación al período anterior. */
	public function report( int $id, ?string $from, ?string $to ): array|\WP_Error {
		$m = Module::type()->get( $id );
		if ( ! $m ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		[ $from, $to, $pf, $pt ] = self::period( $from, $to );
		$ids  = array( $id );
		$cur  = Repository::traffic_totals( $ids, $from, $to );
		$prev = Repository::traffic_totals( $ids, $pf, $pt );
		$fc   = Repository::forms_count( $ids, $from, $to );
		$fp   = Repository::forms_count( $ids, $pf, $pt );
		$personal = current_user_can( 'bxc_dataviewer_personal' );
		return array(
			'site'     => $m,
			'period'   => array( 'from' => $from, 'to' => $to, 'prev_from' => $pf, 'prev_to' => $pt, 'has_previous' => $prev['days'] > 0 ),
			'traffic'  => array(
				'totals'    => $cur,
				'previous'  => $prev,
				'delta'     => array( 'visitors' => self::delta( $cur['visitors'], $prev['visitors'] ), 'sessions' => self::delta( $cur['sessions'], $prev['sessions'] ), 'pageviews' => self::delta( $cur['pageviews'], $prev['pageviews'] ) ),
				'pages_per_session' => $cur['sessions'] ? round( $cur['pageviews'] / $cur['sessions'], 2 ) : null,
				'daily'     => Repository::traffic_daily( $ids, $from, $to ),
				'daily_prev' => $prev['days'] ? Repository::traffic_daily( $ids, $pf, $pt ) : array(),
				'pages'     => Repository::top( 'pages', 'path', 'views', $ids, $from, $to, 15, ', MAX(title) AS title' ),
				'referrers' => Repository::top( 'referrers', 'host', 'sessions', $ids, $from, $to, 10 ),
				'campaigns' => Repository::campaigns( $ids, $from, $to, 10 ),
			),
			'forms'    => array(
				'total'       => $fc,
				'previous'    => $fp,
				'delta'       => self::delta( $fc, $fp ),
				'conversion'  => $cur['sessions'] ? round( $fc / $cur['sessions'] * 100, 2 ) : null,
				'by_campaign' => Repository::forms_by( 'utm_campaign', $ids, $from, $to ),
				'by_referrer' => Repository::forms_by( 'referrer', $ids, $from, $to ),
				'by_form'     => Repository::forms_by( 'form_title', $ids, $from, $to ),
				'daily'       => Repository::forms_daily( $ids, $from, $to ),
				'latest'      => Repository::forms_latest( $ids, $personal ),
				'personal'    => $personal,
			),
			'activity' => Repository::activity( $ids, $from, $to ),
		);
	}

	/** Tarea de optimización en TASKS a partir del informe. */
	public function create_task( int $id, array $in ): array|\WP_Error {
		if ( ! bxc_core()->modules()->is_active( 'tasks' ) ) {
			return new \WP_Error( 'bxc_tasks_off', 'El módulo de tareas no está activo.', array( 'status' => 400 ) );
		}
		$m = Module::type()->get( $id );
		if ( ! $m ) {
			return new \WP_Error( 'bxc_not_found', 'Sitio no encontrado.', array( 'status' => 404 ) );
		}
		$title = trim( sanitize_text_field( (string) ( $in['title'] ?? '' ) ) ) ?: 'Optimización: ' . $m['name'];
		$tid   = bxc_core_service( 'tasks.service' )->create(
			array(
				'title'         => $title,
				'description'   => sanitize_textarea_field( (string) ( $in['description'] ?? '' ) ) . "\n\nSitio: " . $m['url'] . ( ! empty( $in['period'] ) ? "\nPeríodo analizado: " . sanitize_text_field( (string) $in['period'] ) : '' ),
				'priority'      => in_array( $in['priority'] ?? '', array( 'low', 'normal', 'high', 'urgent' ), true ) ? $in['priority'] : 'normal',
				'owner_id'      => absint( $in['owner_id'] ?? 0 ) ?: get_current_user_id(),
				'due_date'      => $in['due_date'] ?? null,
				'client_id'     => (int) $m['client_id'],
				'campaign_id'   => (int) $m['campaign_id'],
				'origin_module' => Module::ID,
				'origin_id'     => $id,
				'tags'          => array( 'data-viewer', 'optimización' ),
			)
		);
		if ( is_wp_error( $tid ) ) {
			return $tid;
		}
		return bxc_core_service( 'tasks.service' )->get( (int) $tid );
	}
}
