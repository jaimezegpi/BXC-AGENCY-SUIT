<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Fuentes de datos de STATS para BXC REPORTS (filtro `bxc_reports_sources`): los informes PDF/web de la suite
 * pueden incluir tráfico, adquisición, campañas, eventos, conversiones y audiencia del sitio medido por STATS.
 * El alcance respeta cliente (cliente asignado al sitio) y campaña (utm_campaign de la campaña de la suite).
 */
final class ReportsSource {
	public static function register( array $sources ): array {
		$base = array( 'module' => Module::ID, 'cap' => 'bxc_stats_view' );
		return $sources + array(
			'stats.traffic'     => $base + array(
				'label'       => 'Tráfico del sitio (STATS)',
				'description' => 'Sesiones, visitantes, páginas vistas, interacción y rebote con evolución diaria y páginas más vistas.',
				'indicators'  => array( 'sessions' => 'Sesiones', 'visitors' => 'Visitantes', 'pageviews' => 'Páginas vistas', 'pps' => 'Páginas por sesión', 'avg_engaged' => 'Tiempo de interacción', 'bounce_rate' => 'Tasa de rebote' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'traffic' ),
			),
			'stats.acquisition' => $base + array(
				'label'       => 'Adquisición (STATS)',
				'description' => 'Canales, fuente/medio y sitios de referencia con conversiones.',
				'indicators'  => array( 'channels' => 'Canales activos', 'organic' => 'Sesiones orgánicas', 'paid' => 'Sesiones pagadas', 'social' => 'Sesiones sociales' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'acquisition' ),
			),
			'stats.campaigns'   => $base + array(
				'label'       => 'Campañas UTM (STATS)',
				'description' => 'Sesiones, conversiones y leads por campaña UTM medidos en el sitio.',
				'indicators'  => array( 'campaigns' => 'Campañas con tráfico', 'sessions' => 'Sesiones de campañas', 'conversions' => 'Conversiones de campañas', 'conv_rate' => 'Tasa de conversión' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'campaigns' ),
			),
			'stats.events'      => $base + array(
				'label'       => 'Eventos y conversiones (STATS)',
				'description' => 'Eventos configurados y automáticos, conversiones, valor y leads.',
				'indicators'  => array( 'events' => 'Eventos', 'conversions' => 'Conversiones', 'conv_rate' => 'Tasa de conversión', 'value' => 'Valor', 'leads' => 'Leads' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'events' ),
			),
			'stats.audience'    => $base + array(
				'label'       => 'Audiencia (STATS)',
				'description' => 'Dispositivos, países y navegadores.',
				'indicators'  => array( 'mobile' => '% móvil', 'countries' => 'Países', 'top_country' => 'País principal' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'audience' ),
			),
		);
	}

	/** @return array{0:?array,1:array} Consulta o resultado «no disponible». */
	private static function scope( array $ctx ): array {
		$site_client = (int) Settings::get( 'client_id' );
		$meta        = array( 'status' => 'real', 'note' => '', 'as_of' => gmdate( 'c' ) );
		if ( ! empty( $ctx['client_id'] ) && $site_client && (int) $ctx['client_id'] !== $site_client ) {
			return array( null, \BXC\Reports\Sources::unavailable( 'Este sitio está asociado a otro cliente en STATS (Ajustes → Cliente del sitio).' ) );
		}
		if ( ! empty( $ctx['client_id'] ) && ! $site_client ) {
			$meta['note'] = 'El sitio medido no tiene cliente asignado en STATS: se muestran todos sus datos.';
		}
		$f = array();
		if ( ! empty( $ctx['campaign_id'] ) ) {
			$f['campaign_id'] = (int) $ctx['campaign_id'];
		}
		$q = Query::normalize( array( 'preset' => 'custom', 'from' => $ctx['from'], 'to' => $ctx['to'], 'compare' => empty( $ctx['compare'] ) ? 'none' : 'previous', 'filters' => $f ) );
		if ( isset( $q['filters']['utm_campaign_in'] ) && '__none__' === $q['filters']['utm_campaign_in'] ) {
			return array( null, \BXC\Reports\Sources::unavailable( 'La campaña no tiene utm_campaign definido: no se puede atribuir tráfico.' ) );
		}
		return array( $q, $meta );
	}

	private static function kpi( string $key, string $label, array $ov, string $fmt = 'int', bool $inverse = false, string $note = '' ): array {
		$map = array( 'float' => 'float', 'pct' => 'pct', 'seconds' => 'int', 'money' => 'money', 'int' => 'int' );
		return \BXC\Reports\Sources::kpi( $key, $label, $ov['current'][ $key ] ?? 0, $map[ $fmt ] ?? 'int', $ov['delta'][ $key ] ?? null, 'visitors' === $key && 'cookieless' === Settings::get( 'identity' ) ? 'estimate' : 'real', $note, $inverse );
	}

	public static function traffic( array $ctx ): array {
		[ $q, $meta ] = self::scope( $ctx );
		if ( ! $q ) {
			return $meta;
		}
		$ov    = Query::overview( $q );
		$ts    = Query::timeseries( $q, $q['period']['days'] > 120 ? 'week' : 'day' );
		$pages = Query::breakdown( $q, 'page', 15 );
		return $meta + array(
			'kpis'  => array(
				self::kpi( 'sessions', 'Sesiones', $ov ),
				self::kpi( 'visitors', 'Visitantes', $ov, 'int', false, 'cookieless' === Settings::get( 'identity' ) ? 'Únicos diarios sumados (medición sin cookies).' : '' ),
				self::kpi( 'pageviews', 'Páginas vistas', $ov ),
				self::kpi( 'pps', 'Páginas por sesión', $ov, 'float' ),
				self::kpi( 'avg_engaged', 'Interacción media (s)', $ov, 'float' ),
				self::kpi( 'bounce_rate', 'Tasa de rebote', $ov, 'pct', true ),
			),
			'chart' => array( 'type' => 'line', 'title' => 'Evolución', 'labels' => array_column( $ts['points'], 'x' ), 'series' => array( array( 'name' => 'Sesiones', 'values' => array_column( $ts['points'], 'sessions' ) ), array( 'name' => 'Páginas vistas', 'values' => array_column( $ts['points'], 'pageviews' ) ) ) ),
			'table' => array(
				'title'   => 'Páginas más vistas',
				'columns' => array( array( 'key' => 'title', 'label' => 'Página' ), array( 'key' => 'k', 'label' => 'Ruta' ), array( 'key' => 'pageviews', 'label' => 'Vistas', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => array_map( static fn( $r ) => $r + array( 'title' => $r['title'] ?? $r['k'] ), $pages['rows'] ),
			),
			'notes' => $ov['notes'],
		);
	}

	public static function acquisition( array $ctx ): array {
		[ $q, $meta ] = self::scope( $ctx );
		if ( ! $q ) {
			return $meta;
		}
		$ch  = Query::breakdown( $q, 'channel', 20 );
		$sm  = Query::breakdown( $q, 'source_medium', 15 );
		$by  = array_column( $ch['rows'], 'sessions', 'k' );
		return $meta + array(
			'kpis'  => array(
				\BXC\Reports\Sources::kpi( 'channels', 'Canales activos', count( $ch['rows'] ) ),
				\BXC\Reports\Sources::kpi( 'organic', 'Sesiones orgánicas', (int) ( $by['organic'] ?? 0 ) ),
				\BXC\Reports\Sources::kpi( 'paid', 'Sesiones pagadas', (int) ( $by['paid'] ?? 0 ) + (int) ( $by['paid_social'] ?? 0 ) ),
				\BXC\Reports\Sources::kpi( 'social', 'Sesiones sociales', (int) ( $by['social'] ?? 0 ) ),
			),
			'chart' => $ch['rows'] ? array( 'type' => 'bars', 'title' => 'Sesiones por canal', 'labels' => array_column( $ch['rows'], 'label' ), 'series' => array( array( 'name' => 'Sesiones', 'values' => array_column( $ch['rows'], 'sessions' ) ) ) ) : null,
			'table' => array(
				'title'   => 'Fuente / medio',
				'columns' => array( array( 'key' => 'label', 'label' => 'Fuente / medio' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conv_rate', 'label' => 'Conv. %', 'align' => 'right', 'format' => 'pct' ) ),
				'rows'    => $sm['rows'],
			),
		);
	}

	public static function campaigns( array $ctx ): array {
		[ $q, $meta ] = self::scope( $ctx );
		if ( ! $q ) {
			return $meta;
		}
		$b    = Query::breakdown( $q, 'campaign', 30 );
		$s    = array_sum( array_column( $b['rows'], 'sessions' ) );
		$c    = array_sum( array_column( $b['rows'], 'converted' ) );
		return $meta + array(
			'kpis'  => array(
				\BXC\Reports\Sources::kpi( 'campaigns', 'Campañas con tráfico', $b['total'] ),
				\BXC\Reports\Sources::kpi( 'sessions', 'Sesiones de campañas', $s ),
				\BXC\Reports\Sources::kpi( 'conversions', 'Conversiones de campañas', array_sum( array_column( $b['rows'], 'conversions' ) ) ),
				\BXC\Reports\Sources::kpi( 'conv_rate', 'Tasa de conversión', $s ? round( $c / $s * 100, 2 ) : null, 'pct', null, $s ? 'real' : 'unavailable' ),
			),
			'chart' => $b['rows'] ? array( 'type' => 'bars', 'title' => 'Sesiones por campaña', 'labels' => array_column( array_slice( $b['rows'], 0, 10 ), 'k' ), 'series' => array( array( 'name' => 'Sesiones', 'values' => array_column( array_slice( $b['rows'], 0, 10 ), 'sessions' ) ) ) ) : null,
			'table' => array(
				'title'   => 'Campañas UTM',
				'columns' => array( array( 'key' => 'k', 'label' => 'Campaña' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'pageviews', 'label' => 'Páginas vistas', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conv_rate', 'label' => 'Conv. %', 'align' => 'right', 'format' => 'pct' ) ),
				'rows'    => $b['rows'],
			),
		);
	}

	public static function events( array $ctx ): array {
		[ $q, $meta ] = self::scope( $ctx );
		if ( ! $q ) {
			return $meta;
		}
		$ov   = Query::overview( $q );
		$b    = Query::breakdown( $q, 'event', 30 );
		$rows = array_values( array_filter( $b['rows'], static fn( $r ) => 'scroll_depth' !== $r['k'] ) );
		$kpis = array(
			self::kpi( 'events', 'Eventos', $ov ),
			self::kpi( 'conversions', 'Conversiones', $ov ),
			self::kpi( 'conv_rate', 'Tasa de conversión', $ov, 'pct' ),
			self::kpi( 'value', 'Valor', $ov, 'money' ),
		);
		$kpis[] = null === $ov['leads'] ? \BXC\Reports\Sources::kpi( 'leads', 'Leads', null, 'int', null, 'unavailable', 'Captura de leads desactivada.' ) : \BXC\Reports\Sources::kpi( 'leads', 'Leads', $ov['leads'] );
		return $meta + array(
			'kpis'  => $kpis,
			'chart' => $rows ? array( 'type' => 'bars', 'title' => 'Eventos', 'labels' => array_column( array_slice( $rows, 0, 10 ), 'label' ), 'series' => array( array( 'name' => 'Total', 'values' => array_column( array_slice( $rows, 0, 10 ), 'events' ) ) ) ) : null,
			'table' => array(
				'title'   => 'Eventos y conversiones',
				'columns' => array( array( 'key' => 'label', 'label' => 'Evento' ), array( 'key' => 'events', 'label' => 'Total', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => $rows,
			),
		);
	}

	public static function audience( array $ctx ): array {
		[ $q, $meta ] = self::scope( $ctx );
		if ( ! $q ) {
			return $meta;
		}
		$dev  = Query::breakdown( $q, 'device', 5 );
		$geo  = Query::breakdown( $q, 'country', 15 );
		$tot  = max( 1, array_sum( array_column( $dev['rows'], 'sessions' ) ) );
		$mob  = 0;
		foreach ( $dev['rows'] as $r ) {
			if ( 'mobile' === $r['k'] ) {
				$mob = $r['sessions'];
			}
		}
		return $meta + array(
			'kpis'  => array(
				\BXC\Reports\Sources::kpi( 'mobile', '% móvil', round( $mob / $tot * 100, 1 ), 'pct' ),
				\BXC\Reports\Sources::kpi( 'countries', 'Países', $geo['total'] ),
				\BXC\Reports\Sources::kpi( 'top_country', 'País principal', $geo['rows'][0]['label'] ?? '—', 'text' ),
			),
			'chart' => $dev['rows'] ? array( 'type' => 'bars', 'title' => 'Sesiones por dispositivo', 'labels' => array_column( $dev['rows'], 'label' ), 'series' => array( array( 'name' => 'Sesiones', 'values' => array_column( $dev['rows'], 'sessions' ) ) ) ) : null,
			'table' => array(
				'title'   => 'Países',
				'columns' => array( array( 'key' => 'label', 'label' => 'País' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'align' => 'right', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => $geo['rows'],
			),
			'notes' => array( 'País: requiere un CDN o proxy que informe el país (Cloudflare, CloudFront…).' ),
		);
	}
}
