<?php
namespace BXC\Reports\Sources;

use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

/**
 * DATA-VIEWER 2.0: datos de los sitios con STATS conectados (del cliente del informe o de toda la agencia).
 * Consulta el STATS de cada sitio (con la caché de DATA-VIEWER) y suma los resultados. Nunca incluye datos personales.
 */
final class DataViewer {
	public static function datasets(): array {
		$base = array( 'module' => 'dataviewer', 'cap' => 'bxc_dataviewer_view' );
		return array(
			'dataviewer.traffic' => $base + array(
				'label'       => 'Tráfico web (sitios conectados)',
				'description' => 'Sesiones, visitantes y páginas vistas con comparación, evolución diaria y detalle por sitio.',
				'indicators'  => array( 'sessions' => 'Sesiones', 'visitors' => 'Visitantes', 'pageviews' => 'Páginas vistas', 'pps' => 'Páginas por sesión' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'traffic' ),
			),
			'dataviewer.sources' => $base + array(
				'label'       => 'Canales y campañas UTM (sitios conectados)',
				'description' => 'Sesiones por canal y campañas UTM con conversiones.',
				'indicators'  => array( 'channels' => 'Canales activos', 'campaigns' => 'Campañas con tráfico', 'campaign_sessions' => 'Sesiones de campañas' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'sources' ),
			),
			'dataviewer.forms'   => $base + array(
				'label'       => 'Conversiones y leads (sitios conectados)',
				'description' => 'Conversiones, tasa de conversión, valor y leads por sitio. Sin datos personales.',
				'indicators'  => array( 'conversions' => 'Conversiones', 'conv_rate' => 'Tasa de conversión', 'value' => 'Valor', 'leads' => 'Leads' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'forms' ),
			),
		);
	}

	/** @return int[] Sitios activos del alcance. */
	public static function sites( array $ctx ): array {
		return \BXC\DataViewer\Service::site_ids( (int) ( $ctx['client_id'] ?? 0 ), true );
	}

	/**
	 * Ejecuta una operación de STATS en cada sitio del alcance.
	 * @return array{0:array<int,array{name:string,data:array}>,1:string[]} resultados por sitio y notas de sitios sin datos
	 */
	private static function each( array $ctx, string $op, array $params ): array {
		$svc   = bxc_core_service( 'dataviewer.service' );
		$out   = array();
		$notes = array();
		$prev  = get_current_user_id();
		// El STATS local se consulta con los permisos de quien generó el informe (también en segundo plano).
		wp_set_current_user( (int) ( $ctx['user_id'] ?? 0 ) );
		try {
			foreach ( self::sites( $ctx ) as $id ) {
				$name = get_the_title( $id );
				$r    = $svc->fetch( $id, $op, $params );
				if ( is_wp_error( $r ) || isset( $r['error'] ) ) {
					$notes[] = sprintf( '«%s»: sin datos (%s).', $name, is_wp_error( $r ) ? $r->get_error_message() : $r['error']['message'] );
					continue;
				}
				$out[ $id ] = array( 'name' => $name, 'data' => (array) ( $r['data'] ?? array() ) );
			}
		} finally {
			wp_set_current_user( $prev );
		}
		return array( $out, $notes );
	}

	private static function q( array $ctx, array $extra = array() ): array {
		return $extra + array( 'preset' => 'custom', 'from' => $ctx['from'], 'to' => $ctx['to'], 'compare' => empty( $ctx['compare'] ) ? 'none' : 'previous' );
	}

	private static function empty_result( array $ctx, array $notes ): array {
		$n = self::sites( $ctx ) ? 'Ningún sitio conectado respondió.' : 'No hay sitios con STATS conectados ' . S::scope_label( $ctx ) . ' (DATA-VIEWER).';
		return array( 'status' => 'unavailable', 'note' => $n, 'notes' => $notes );
	}

	/** Suma de indicadores de overview (actual y anterior) de varios sitios. */
	private static function totals( array $res, array $keys ): array {
		$cur  = array_fill_keys( $keys, 0 );
		$prev = array_fill_keys( $keys, 0 );
		$has  = false;
		foreach ( $res as $r ) {
			foreach ( $keys as $k ) {
				$cur[ $k ] += (float) ( $r['data']['current'][ $k ] ?? 0 );
				if ( ! empty( $r['data']['previous'] ) ) {
					$has         = true;
					$prev[ $k ] += (float) ( $r['data']['previous'][ $k ] ?? 0 );
				}
			}
		}
		return array( $cur, $has ? $prev : null );
	}

	public static function traffic( array $ctx ): array {
		[ $ov, $notes ] = self::each( $ctx, 'overview', self::q( $ctx ) );
		if ( ! $ov ) {
			return self::empty_result( $ctx, $notes );
		}
		[ $c, $p ] = self::totals( $ov, array( 'sessions', 'visitors', 'pageviews' ) );
		$pps       = $c['sessions'] ? round( $c['pageviews'] / $c['sessions'], 2 ) : null;
		$ppsp      = $p && $p['sessions'] ? round( $p['pageviews'] / $p['sessions'], 2 ) : null;
		[ $ts ]    = self::each( $ctx, 'timeseries', self::q( $ctx, array( 'compare' => 'none', 'interval' => 'day' ) ) );
		$days      = S::days( $ctx['from'], $ctx['to'] );
		$ses       = array_fill_keys( $days, 0 );
		$vis       = array_fill_keys( $days, 0 );
		foreach ( $ts as $r ) {
			foreach ( (array) ( $r['data']['points'] ?? array() ) as $pt ) {
				$d = substr( (string) ( $pt['x'] ?? '' ), 0, 10 );
				if ( isset( $ses[ $d ] ) ) {
					$ses[ $d ] += (int) ( $pt['sessions'] ?? 0 );
					$vis[ $d ] += (int) ( $pt['visitors'] ?? 0 );
				}
			}
		}
		$rows = array();
		foreach ( $ov as $r ) {
			$cur    = (array) ( $r['data']['current'] ?? array() );
			$rows[] = array( 'site' => $r['name'], 'sessions' => (int) ( $cur['sessions'] ?? 0 ), 'visitors' => (int) ( $cur['visitors'] ?? 0 ), 'pageviews' => (int) ( $cur['pageviews'] ?? 0 ), 'conversions' => (int) ( $cur['conversions'] ?? 0 ) );
		}
		usort( $rows, static fn( $a, $b ) => $b['sessions'] <=> $a['sessions'] );
		return array(
			'status' => $notes ? 'partial' : 'real',
			'as_of'  => gmdate( 'c' ),
			'notes'  => $notes,
			'kpis'   => array(
				S::kpi( 'sessions', 'Sesiones', (int) $c['sessions'], 'int', $p ? S::delta( $c['sessions'], $p['sessions'] ) : null ),
				S::kpi( 'visitors', 'Visitantes', (int) $c['visitors'], 'int', $p ? S::delta( $c['visitors'], $p['visitors'] ) : null, 'estimate', 'Suma de visitantes únicos de cada sitio.' ),
				S::kpi( 'pageviews', 'Páginas vistas', (int) $c['pageviews'], 'int', $p ? S::delta( $c['pageviews'], $p['pageviews'] ) : null ),
				S::kpi( 'pps', 'Páginas por sesión', $pps, 'float', null !== $pps && null !== $ppsp ? S::delta( $pps, $ppsp ) : null ),
			),
			'chart'  => array( 'type' => 'line', 'title' => 'Evolución diaria', 'labels' => $days, 'series' => array( array( 'name' => 'Sesiones', 'values' => array_values( $ses ) ), array( 'name' => 'Visitantes', 'values' => array_values( $vis ) ) ) ),
			'table'  => array(
				'title'   => 'Por sitio',
				'columns' => array( array( 'key' => 'site', 'label' => 'Sitio' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'visitors', 'label' => 'Visitantes', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'pageviews', 'label' => 'Páginas vistas', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => $rows,
			),
		);
	}

	/**
	 * Sesiones con los UTM de las piezas (EMMS, QR, URL) en los sitios conectados.
	 * @param int[]                      $sites
	 * @param array<int,array{0:string,1:string}> $pairs [utm_source, utm_campaign]
	 */
	public static function attributed( array $sites, array $pairs, string $from, string $to, int $user_id = 0 ): int {
		if ( ! $sites || ! $pairs ) {
			return 0;
		}
		$svc  = bxc_core_service( 'dataviewer.service' );
		$prev = get_current_user_id();
		$sum  = 0;
		wp_set_current_user( $user_id ?: $prev );
		try {
			foreach ( $sites as $id ) {
				// Por campaña y fuente (si la pieza la tiene): una consulta por fuente distinta.
				$by_src = array();
				foreach ( $pairs as [ $src, $camp ] ) {
					$by_src[ strtolower( $src ) ][] = strtolower( $camp );
				}
				foreach ( $by_src as $src => $camps ) {
					$q = array( 'preset' => 'custom', 'from' => $from, 'to' => $to, 'compare' => 'none', 'dim' => 'campaign', 'per_page' => 500 );
					if ( '' !== $src ) {
						$q['utm_source'] = $src;
					}
					$r = $svc->fetch( (int) $id, 'breakdown', $q );
					if ( is_wp_error( $r ) || isset( $r['error'] ) ) {
						continue;
					}
					foreach ( (array) ( $r['data']['items'] ?? array() ) as $it ) {
						if ( in_array( strtolower( (string) ( $it['k'] ?? '' ) ), $camps, true ) ) {
							$sum += (int) ( $it['sessions'] ?? 0 );
						}
					}
				}
			}
		} finally {
			wp_set_current_user( $prev );
		}
		return $sum;
	}

	/** Suma un desglose de varios sitios por clave. */
	private static function merge_breakdown( array $res ): array {
		$m = array();
		foreach ( $res as $r ) {
			foreach ( (array) ( $r['data']['items'] ?? array() ) as $it ) {
				$k = (string) ( $it['k'] ?? '' );
				if ( ! isset( $m[ $k ] ) ) {
					$m[ $k ] = array( 'k' => $k, 'label' => (string) ( $it['label'] ?? $k ), 'sessions' => 0, 'conversions' => 0 );
				}
				$m[ $k ]['sessions']    += (int) ( $it['sessions'] ?? 0 );
				$m[ $k ]['conversions'] += (int) ( $it['conversions'] ?? 0 );
			}
		}
		$m = array_values( $m );
		usort( $m, static fn( $a, $b ) => $b['sessions'] <=> $a['sessions'] );
		return $m;
	}

	public static function sources( array $ctx ): array {
		$q              = self::q( $ctx, array( 'compare' => 'none', 'per_page' => 50, 'orderby' => 'sessions' ) );
		[ $ch, $notes ] = self::each( $ctx, 'breakdown', $q + array( 'dim' => 'channel' ) );
		if ( ! $ch ) {
			return self::empty_result( $ctx, $notes );
		}
		[ $ca ]   = self::each( $ctx, 'breakdown', $q + array( 'dim' => 'campaign' ) );
		$channels = self::merge_breakdown( $ch );
		$camps    = array_values( array_filter( self::merge_breakdown( $ca ), static fn( $r ) => '' !== $r['k'] && '(none)' !== $r['k'] ) );
		$top      = array_slice( $channels, 0, 10 );
		return array(
			'status' => $notes ? 'partial' : 'real',
			'as_of'  => gmdate( 'c' ),
			'notes'  => $notes,
			'kpis'   => array(
				S::kpi( 'channels', 'Canales activos', count( array_filter( $channels, static fn( $r ) => $r['sessions'] > 0 ) ) ),
				S::kpi( 'campaigns', 'Campañas con tráfico', count( $camps ) ),
				S::kpi( 'campaign_sessions', 'Sesiones de campañas', array_sum( array_column( $camps, 'sessions' ) ) ),
			),
			'chart'  => $top ? array( 'type' => 'bars', 'title' => 'Sesiones por canal', 'labels' => array_column( $top, 'label' ), 'series' => array( array( 'name' => 'Sesiones', 'values' => array_column( $top, 'sessions' ) ) ) ) : null,
			'table'  => array(
				'title'   => 'Campañas UTM',
				'columns' => array( array( 'key' => 'label', 'label' => 'Campaña' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => array_slice( $camps, 0, 25 ),
			),
		);
	}

	public static function forms( array $ctx ): array {
		[ $ov, $notes ] = self::each( $ctx, 'overview', self::q( $ctx ) );
		if ( ! $ov ) {
			return self::empty_result( $ctx, $notes );
		}
		[ $c, $p ] = self::totals( $ov, array( 'sessions', 'conversions', 'value' ) );
		$rate      = $c['sessions'] ? round( $c['conversions'] / $c['sessions'] * 100, 2 ) : null;
		$prate     = $p && $p['sessions'] ? round( $p['conversions'] / $p['sessions'] * 100, 2 ) : null;
		$leads     = null;
		$rows      = array();
		foreach ( $ov as $r ) {
			$cur = (array) ( $r['data']['current'] ?? array() );
			$l   = $r['data']['leads'] ?? null;
			if ( null !== $l ) {
				$leads = (int) $leads + (int) $l;
			}
			$rows[] = array( 'site' => $r['name'], 'conversions' => (int) ( $cur['conversions'] ?? 0 ), 'conv_rate' => $cur['conv_rate'] ?? null, 'value' => (float) ( $cur['value'] ?? 0 ), 'leads' => null === $l ? '—' : (int) $l );
		}
		usort( $rows, static fn( $a, $b ) => $b['conversions'] <=> $a['conversions'] );
		return array(
			'status' => $notes ? 'partial' : 'real',
			'as_of'  => gmdate( 'c' ),
			'notes'  => $notes,
			'kpis'   => array(
				S::kpi( 'conversions', 'Conversiones', (int) $c['conversions'], 'int', $p ? S::delta( $c['conversions'], $p['conversions'] ) : null ),
				S::kpi( 'conv_rate', 'Tasa de conversión', $rate, 'pct', null !== $rate && null !== $prate ? S::delta( $rate, $prate ) : null ),
				S::kpi( 'value', 'Valor', round( $c['value'], 2 ), 'money', $p ? S::delta( $c['value'], $p['value'] ) : null ),
				null === $leads ? S::kpi( 'leads', 'Leads', null, 'int', null, 'unavailable', 'Los sitios no comparten leads con DATA-VIEWER.' ) : S::kpi( 'leads', 'Leads', $leads ),
			),
			'chart'  => $rows ? array( 'type' => 'bars', 'title' => 'Conversiones por sitio', 'labels' => array_column( array_slice( $rows, 0, 10 ), 'site' ), 'series' => array( array( 'name' => 'Conversiones', 'values' => array_column( array_slice( $rows, 0, 10 ), 'conversions' ) ) ) ) : null,
			'table'  => array(
				'title'   => 'Por sitio',
				'columns' => array( array( 'key' => 'site', 'label' => 'Sitio' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conv_rate', 'label' => 'Tasa', 'align' => 'right', 'format' => 'pct' ), array( 'key' => 'value', 'label' => 'Valor', 'align' => 'right', 'format' => 'money' ), array( 'key' => 'leads', 'label' => 'Leads', 'align' => 'right' ) ),
				'rows'    => $rows,
			),
		);
	}
}
