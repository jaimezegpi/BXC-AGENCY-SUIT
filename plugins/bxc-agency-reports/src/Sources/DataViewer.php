<?php
namespace BXC\Reports\Sources;

use BXC\DataViewer\Installer as DvI;
use BXC\DataViewer\Repository as R;
use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

/**
 * DATA-VIEWER: tráfico, fuentes, conversiones de formularios y actividad de los sitios conectados.
 * Lee la caché local sincronizada (nunca consulta el sitio remoto al generar). Nunca incluye datos personales.
 */
final class DataViewer {
	public static function datasets(): array {
		$base = array( 'module' => 'dataviewer', 'cap' => 'bxc_dataviewer_view' );
		return array(
			'dataviewer.traffic'  => $base + array(
				'label'       => 'Tráfico web',
				'description' => 'Visitantes, sesiones y páginas vistas con comparación; páginas más vistas.',
				'indicators'  => array( 'visitors' => 'Visitantes', 'sessions' => 'Sesiones', 'pageviews' => 'Páginas vistas', 'pps' => 'Páginas por sesión' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'traffic' ),
			),
			'dataviewer.sources'  => $base + array(
				'label'       => 'Fuentes de tráfico y campañas',
				'description' => 'Sitios de referencia y campañas UTM por sesiones.',
				'indicators'  => array( 'referrers' => 'Sitios de referencia', 'campaigns' => 'Campañas con tráfico', 'campaign_sessions' => 'Sesiones de campañas' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'sources' ),
			),
			'dataviewer.forms'    => $base + array(
				'label'       => 'Conversiones (formularios)',
				'description' => 'Envíos de formularios, tasa de conversión y origen. Sin datos personales.',
				'indicators'  => array( 'forms' => 'Formularios enviados', 'conversion' => 'Tasa de conversión', 'campaign_forms' => 'Con campaña UTM' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'forms' ),
			),
			'dataviewer.activity' => $base + array(
				'label'       => 'Actividad administrativa',
				'description' => 'Accesos, intentos fallidos, cambios y eventos críticos en los sitios.',
				'indicators'  => array( 'logins' => 'Accesos', 'failed' => 'Intentos fallidos', 'changes' => 'Cambios', 'critical' => 'Eventos críticos' ),
				'displays'    => array( 'kpis', 'table' ),
				'fetch'       => array( self::class, 'activity' ),
			),
		);
	}

	/** @return int[] Sitios del alcance. */
	public static function sites( array $ctx ): array {
		return S::scope_ids( \BXC\DataViewer\Module::type(), $ctx, false );
	}

	/** Sesiones de campañas que coinciden con pares (utm_source, utm_campaign); fuente vacía = cualquier fuente. */
	public static function attributed( array $sites, array $pairs, string $from, string $to ): int {
		global $wpdb;
		if ( ! $sites || ! $pairs ) {
			return 0;
		}
		$or = array();
		foreach ( $pairs as [ $src, $camp ] ) {
			$or[] = '' === $src ? $wpdb->prepare( 'LOWER(campaign) = %s', strtolower( $camp ) ) : $wpdb->prepare( '(LOWER(source) = %s AND LOWER(campaign) = %s)', strtolower( $src ), strtolower( $camp ) );
		}
		return (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COALESCE(SUM(sessions),0) FROM ' . DvI::t( 'campaigns' ) . ' WHERE site_id IN (' . implode( ',', array_map( 'intval', $sites ) ) . ') AND day BETWEEN %s AND %s AND (' . implode( ' OR ', $or ) . ')', $from, $to ) ); // phpcs:ignore
	}

	/** Estado común: sin sitios / sin sincronizar / sincronización desactualizada. */
	private static function base( array $ctx ): array {
		$ids = self::sites( $ctx );
		if ( ! $ids ) {
			return array( null, S::unavailable( 'No hay sitios conectados ' . S::scope_label( $ctx ) . '.' ) );
		}
		$as_of = null;
		$stale = array();
		foreach ( $ids as $id ) {
			$m = \BXC\DataViewer\Module::type()->get( $id );
			if ( $m['last_sync_at'] && ( null === $as_of || $m['last_sync_at'] < $as_of ) ) {
				$as_of = $m['last_sync_at'];
			}
			if ( ! $m['last_sync_at'] || $m['stale'] ) {
				$stale[] = $m['name'];
			}
		}
		if ( null === $as_of ) {
			return array( null, S::unavailable( 'Los sitios aún no han sincronizado datos.' ) );
		}
		$meta = array( 'as_of' => $as_of, 'status' => $stale ? 'partial' : 'real', 'note' => $stale ? 'Datos posiblemente incompletos: sin sincronización reciente en ' . implode( ', ', $stale ) . '.' : '' );
		return array( $ids, $meta );
	}

	private static function seq( array $days, array $rows, string $key, string $col ): array {
		$map = array_column( $rows, $col, $key );
		return array_map( static fn( $d ) => (int) ( $map[ $d ] ?? 0 ), $days );
	}

	public static function traffic( array $ctx ): array {
		[ $ids, $meta ] = self::base( $ctx );
		if ( ! $ids ) {
			return $meta;
		}
		$cur   = R::traffic_totals( $ids, $ctx['from'], $ctx['to'] );
		$prev  = $ctx['compare'] ? R::traffic_totals( $ids, $ctx['prev_from'], $ctx['prev_to'] ) : null;
		$has_p = $prev && $prev['days'] > 0;
		$d     = static fn( $k ) => $has_p ? S::delta( $cur[ $k ], $prev[ $k ] ) : null;
		$daily = R::traffic_daily( $ids, $ctx['from'], $ctx['to'] );
		$days  = array_column( $daily, 'day' );
		$pps   = $cur['sessions'] ? round( $cur['pageviews'] / $cur['sessions'], 2 ) : null;
		$ppsp  = $has_p && $prev['sessions'] ? round( $prev['pageviews'] / $prev['sessions'], 2 ) : null;
		$series = array( array( 'name' => 'Sesiones', 'values' => array_column( $daily, 'sessions' ) ), array( 'name' => 'Visitantes', 'values' => array_column( $daily, 'visitors' ) ) );
		if ( $has_p ) {
			$pd       = R::traffic_daily( $ids, $ctx['prev_from'], $ctx['prev_to'] );
			$series[] = array( 'name' => 'Sesiones (período anterior)', 'values' => array_slice( array_pad( array_column( $pd, 'sessions' ), count( $days ), 0 ), 0, count( $days ) ), 'dashed' => true );
		}
		$pages = R::top( 'pages', 'path', 'views', $ids, $ctx['from'], $ctx['to'], 15, ', MAX(title) AS title' );
		return $meta + array(
			'kpis'  => array(
				S::kpi( 'visitors', 'Visitantes', $cur['visitors'], 'int', $d( 'visitors' ), 'estimate', 'Visitantes únicos por día sumados (aproximación).' ),
				S::kpi( 'sessions', 'Sesiones', $cur['sessions'], 'int', $d( 'sessions' ) ),
				S::kpi( 'pageviews', 'Páginas vistas', $cur['pageviews'], 'int', $d( 'pageviews' ) ),
				S::kpi( 'pps', 'Páginas por sesión', $pps, 'float', S::delta( $pps, $ppsp ), null === $pps ? 'unavailable' : 'real' ),
			),
			'chart' => array( 'type' => 'line', 'title' => 'Evolución diaria', 'labels' => $days, 'series' => $series ),
			'table' => array(
				'title'   => 'Páginas más vistas',
				'columns' => array( array( 'key' => 'title', 'label' => 'Página' ), array( 'key' => 'path', 'label' => 'Ruta' ), array( 'key' => 'views', 'label' => 'Vistas', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => array_map( static fn( $p ) => array( 'title' => (string) ( $p['title'] ?: $p['k'] ), 'path' => $p['k'], 'views' => $p['v'] ), $pages ),
			),
		);
	}

	public static function sources( array $ctx ): array {
		[ $ids, $meta ] = self::base( $ctx );
		if ( ! $ids ) {
			return $meta;
		}
		$refs  = R::top( 'referrers', 'host', 'sessions', $ids, $ctx['from'], $ctx['to'], 10 );
		$camps = R::campaigns( $ids, $ctx['from'], $ctx['to'], 15 );
		$cs    = array_sum( array_column( $camps, 'v' ) );
		$rows  = array();
		foreach ( $camps as $c ) {
			$rows[] = array( 'campaign' => $c['campaign'] ?: '(sin campaña)', 'source' => $c['source'], 'medium' => $c['medium'], 'sessions' => $c['v'] );
		}
		return $meta + array(
			'kpis'   => array(
				S::kpi( 'referrers', 'Sitios de referencia', count( $refs ) ),
				S::kpi( 'campaigns', 'Campañas con tráfico', R::count_campaigns( $ids, $ctx['from'], $ctx['to'] ) ),
				S::kpi( 'campaign_sessions', 'Sesiones de campañas', $cs ),
			),
			'chart'  => $refs ? array( 'type' => 'bars', 'title' => 'Principales sitios de referencia (sesiones)', 'labels' => array_column( $refs, 'k' ), 'series' => array( array( 'name' => 'Sesiones', 'values' => array_column( $refs, 'v' ) ) ) ) : null,
			'table'  => array(
				'title'   => 'Campañas UTM',
				'columns' => array( array( 'key' => 'campaign', 'label' => 'Campaña' ), array( 'key' => 'source', 'label' => 'Fuente' ), array( 'key' => 'medium', 'label' => 'Medio' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => $rows,
			),
		);
	}

	public static function forms( array $ctx ): array {
		[ $ids, $meta ] = self::base( $ctx );
		if ( ! $ids ) {
			return $meta;
		}
		$fc    = R::forms_count( $ids, $ctx['from'], $ctx['to'] );
		$fp    = $ctx['compare'] ? R::forms_count( $ids, $ctx['prev_from'], $ctx['prev_to'] ) : null;
		$tt    = R::traffic_totals( $ids, $ctx['from'], $ctx['to'] );
		$conv  = $tt['sessions'] ? round( $fc / $tt['sessions'] * 100, 2 ) : null;
		$daily = R::forms_daily( $ids, $ctx['from'], $ctx['to'] );
		$byc   = R::forms_by( 'utm_campaign', $ids, $ctx['from'], $ctx['to'] );
		$camp  = array_sum( array_map( static fn( $r ) => '' === $r['k'] ? 0 : $r['v'], $byc ) );
		$byf   = R::forms_by( 'form_title', $ids, $ctx['from'], $ctx['to'] );
		$rows  = array();
		foreach ( $byf as $r ) {
			$rows[] = array( 'dim' => 'Formulario', 'k' => $r['k'] ?: '(sin título)', 'v' => $r['v'] );
		}
		foreach ( $byc as $r ) {
			$rows[] = array( 'dim' => 'Campaña', 'k' => $r['k'] ?: '(sin campaña)', 'v' => $r['v'] );
		}
		return $meta + array(
			'kpis'  => array(
				S::kpi( 'forms', 'Formularios enviados', $fc, 'int', null === $fp ? null : S::delta( $fc, $fp ) ),
				S::kpi( 'conversion', 'Tasa de conversión', $conv, 'pct2', null, null === $conv ? 'unavailable' : 'estimate', 'Envíos / sesiones del período.' ),
				S::kpi( 'campaign_forms', 'Con campaña UTM', $camp ),
			),
			'chart' => array( 'type' => 'columns', 'title' => 'Envíos por día', 'labels' => array_column( $daily, 'day' ), 'series' => array( array( 'name' => 'Envíos', 'values' => array_column( $daily, 'v' ) ) ) ),
			'table' => array(
				'title'   => 'Envíos por formulario y por campaña',
				'columns' => array( array( 'key' => 'dim', 'label' => 'Dimensión' ), array( 'key' => 'k', 'label' => 'Valor' ), array( 'key' => 'v', 'label' => 'Envíos', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => $rows,
			),
		);
	}

	public static function activity( array $ctx ): array {
		[ $ids, $meta ] = self::base( $ctx );
		if ( ! $ids ) {
			return $meta;
		}
		$a = R::activity( $ids, $ctx['from'], $ctx['to'] );
		return $meta + array(
			'kpis'  => array(
				S::kpi( 'logins', 'Accesos', $a['logins'] ),
				S::kpi( 'failed', 'Intentos fallidos', $a['failed'], 'int', null, 'real', '', true ),
				S::kpi( 'changes', 'Cambios', $a['changes'] ),
				S::kpi( 'critical', 'Eventos críticos', $a['critical'], 'int', null, 'real', '', true ),
			),
			'table' => array(
				'title'   => 'Acciones registradas',
				'columns' => array( array( 'key' => 'k', 'label' => 'Acción' ), array( 'key' => 'v', 'label' => 'Eventos', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => $a['by_action'],
			),
		);
	}
}
