<?php
namespace BXC\Stats;

use BXC\Core\Frontend\Router;
use BXC\Core\Install\Settings as CoreSettings;

defined( 'ABSPATH' ) || exit;

/**
 * Informes completos del módulo: cada sección produce una tabla (columnas + filas) reutilizable en
 * la interfaz, en el correo HTML, en CSV/XLSX y en PDF (motor de BXC REPORTS cuando está activo).
 */
final class ReportBuilder {
	public const SECTIONS = array(
		'overview'    => 'Resumen e indicadores',
		'trend'       => 'Evolución diaria',
		'channels'    => 'Canales de adquisición',
		'sources'     => 'Fuente / medio',
		'campaigns'   => 'Campañas UTM',
		'referrers'   => 'Sitios de referencia',
		'pages'       => 'Páginas más vistas',
		'entry'       => 'Páginas de entrada',
		'exit'        => 'Páginas de salida',
		'devices'     => 'Dispositivos',
		'browsers'    => 'Navegadores',
		'os'          => 'Sistemas operativos',
		'countries'   => 'Países',
		'hours'       => 'Sesiones por hora',
		'weekdays'    => 'Sesiones por día de la semana',
		'events'      => 'Eventos',
		'conversions' => 'Conversiones',
		'funnels'     => 'Embudos',
		'leads'       => 'Leads por formulario',
	);
	public const DEFAULT_SECTIONS = array( 'overview', 'trend', 'channels', 'campaigns', 'pages', 'devices', 'events', 'conversions' );
	public const KPIS = array(
		'sessions'    => array( 'Sesiones', 'int' ),
		'visitors'    => array( 'Visitantes', 'int' ),
		'pageviews'   => array( 'Páginas vistas', 'int' ),
		'pps'         => array( 'Páginas / sesión', 'float' ),
		'avg_engaged' => array( 'Tiempo medio de interacción', 'seconds' ),
		'bounce_rate' => array( 'Tasa de rebote', 'pct' ),
		'events'      => array( 'Eventos', 'int' ),
		'conversions' => array( 'Conversiones', 'int' ),
		'conv_rate'   => array( 'Tasa de conversión', 'pct' ),
		'value'       => array( 'Valor de conversiones', 'money' ),
	);

	private static function session_cols( bool $conv = true ): array {
		$c = array(
			array( 'key' => 'sessions', 'label' => 'Sesiones', 'format' => 'int' ),
			array( 'key' => 'visitors', 'label' => 'Visitantes', 'format' => 'int' ),
			array( 'key' => 'pageviews', 'label' => 'Páginas vistas', 'format' => 'int' ),
			array( 'key' => 'bounce_rate', 'label' => 'Rebote %', 'format' => 'pct' ),
			array( 'key' => 'avg_engaged', 'label' => 'Interacción (s)', 'format' => 'float' ),
		);
		if ( $conv ) {
			$c[] = array( 'key' => 'conversions', 'label' => 'Conversiones', 'format' => 'int' );
			$c[] = array( 'key' => 'conv_rate', 'label' => 'Conv. %', 'format' => 'pct' );
		}
		return $c;
	}

	private static function dim_section( string $key, string $dim, array $q, int $limit, bool $conv = true ): array {
		$b    = Query::breakdown( $q, $dim, $limit );
		$cols = array_merge( array( array( 'key' => 'label', 'label' => $b['label'], 'format' => 'text' ) ), self::session_cols( $conv ) );
		return array( 'key' => $key, 'title' => self::SECTIONS[ $key ], 'columns' => $cols, 'rows' => $b['rows'], 'total' => $b['total'], 'note' => $b['note'] );
	}

	/**
	 * Construye las secciones pedidas.
	 * @param array $q Consulta normalizada (Query::normalize).
	 * @return array<int,array{key:string,title:string,columns:array,rows:array,note?:string,kpis?:array}>
	 */
	public static function build( array $q, array $sections, int $limit = 10 ): array {
		$sections = array_values( array_intersect( $sections ?: self::DEFAULT_SECTIONS, array_keys( self::SECTIONS ) ) );
		$out      = array();
		foreach ( $sections as $s ) {
			try {
				$sec = self::section( $s, $q, $limit );
			} catch ( \Throwable $e ) {
				\BXC\Core\Audit\ErrorLog::write( 'error', Module::ID, 'Sección ' . $s . ': ' . $e->getMessage() );
				$sec = array( 'key' => $s, 'title' => self::SECTIONS[ $s ], 'columns' => array(), 'rows' => array(), 'note' => 'No se pudo calcular esta sección (error registrado).' );
			}
			if ( $sec ) {
				$out[] = $sec;
			}
		}
		return $out;
	}

	private static function section( string $s, array $q, int $limit ): ?array {
		switch ( $s ) {
			case 'overview':
				$ov   = Query::overview( $q );
				$rows = array();
				foreach ( self::KPIS as $k => [ $label, $fmt ] ) {
					$rows[] = array( 'metric' => $label, 'key' => $k, 'value' => $ov['current'][ $k ] ?? 0, 'previous' => $ov['previous'][ $k ] ?? null, 'delta' => $ov['delta'][ $k ] ?? null, 'format' => $fmt );
				}
				if ( null !== $ov['leads'] ) {
					$prev   = 'none' !== $q['period']['compare'] ? Leads::count( $q['period']['prev_from'], $q['period']['prev_to'] ) : null;
					$rows[] = array( 'metric' => 'Leads', 'key' => 'leads', 'value' => $ov['leads'], 'previous' => $prev, 'delta' => $prev ? round( ( $ov['leads'] - $prev ) / $prev * 100, 1 ) : null, 'format' => 'int' );
				}
				return array(
					'key'     => $s,
					'title'   => self::SECTIONS[ $s ],
					'columns' => array( array( 'key' => 'metric', 'label' => 'Indicador', 'format' => 'text' ), array( 'key' => 'value', 'label' => 'Período', 'format' => 'auto' ), array( 'key' => 'previous', 'label' => 'Comparación', 'format' => 'auto' ), array( 'key' => 'delta', 'label' => 'Variación %', 'format' => 'delta' ) ),
					'rows'    => $rows,
					'kpis'    => $rows,
					'note'    => implode( ' ', $ov['notes'] ),
				);
			case 'trend':
				$ts = Query::timeseries( $q, $q['period']['days'] > 120 ? 'week' : 'day' );
				return array(
					'key'     => $s,
					'title'   => 'week' === $ts['interval'] ? 'Evolución semanal' : self::SECTIONS[ $s ],
					'columns' => array( array( 'key' => 'x', 'label' => 'week' === $ts['interval'] ? 'Semana' : 'Día', 'format' => 'text' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'format' => 'int' ), array( 'key' => 'visitors', 'label' => 'Visitantes', 'format' => 'int' ), array( 'key' => 'pageviews', 'label' => 'Páginas vistas', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'format' => 'int' ) ),
					'rows'    => $ts['points'],
					'chart'   => array( 'metric' => 'sessions' ),
				);
			case 'channels':
				return self::dim_section( $s, 'channel', $q, 20 );
			case 'sources':
				return self::dim_section( $s, 'source_medium', $q, $limit );
			case 'campaigns':
				$sec = self::dim_section( $s, 'campaign', $q, max( $limit, 20 ) );
				if ( Settings::get( 'leads' ) ) {
					$leads = self::leads_by_campaign( $q );
					$sec['columns'][] = array( 'key' => 'leads', 'label' => 'Leads', 'format' => 'int' );
					foreach ( $sec['rows'] as &$r ) {
						$r['leads'] = $leads[ $r['k'] ] ?? 0;
					}
				}
				if ( ! $sec['rows'] ) {
					$sec['note'] = trim( $sec['note'] . ' No hubo visitas con utm_campaign en el período.' );
				}
				return $sec;
			case 'referrers':
				return self::dim_section( $s, 'referrer', $q, $limit );
			case 'entry':
				return self::dim_section( $s, 'entry', $q, $limit );
			case 'exit':
				return self::dim_section( $s, 'exit', $q, $limit, false );
			case 'devices':
				return self::dim_section( $s, 'device', $q, 5 );
			case 'browsers':
				return self::dim_section( $s, 'browser', $q, $limit, false );
			case 'os':
				return self::dim_section( $s, 'os', $q, $limit, false );
			case 'countries':
				return self::dim_section( $s, 'country', $q, $limit );
			case 'hours':
				return self::dim_section( $s, 'hour', $q, 24, false );
			case 'weekdays':
				return self::dim_section( $s, 'weekday', $q, 7 );
			case 'pages':
				$b = Query::breakdown( $q, 'page', $limit );
				return array(
					'key'     => $s,
					'title'   => self::SECTIONS[ $s ],
					'columns' => array( array( 'key' => 'k', 'label' => 'Página', 'format' => 'text' ), array( 'key' => 'title', 'label' => 'Título', 'format' => 'text' ), array( 'key' => 'pageviews', 'label' => 'Vistas', 'format' => 'int' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'format' => 'int' ), array( 'key' => 'visitors', 'label' => 'Visitantes', 'format' => 'int' ), array( 'key' => 'avg_page_engaged', 'label' => 'Interacción media (s)', 'format' => 'float' ) ),
					'rows'    => $b['rows'],
					'note'    => $b['note'],
				);
			case 'events':
			case 'conversions':
				$b    = Query::breakdown( $q, 'event', 100 );
				$rows = 'conversions' === $s ? array_values( array_filter( $b['rows'], static fn( $r ) => $r['conversions'] > 0 ) ) : array_values( array_filter( $b['rows'], static fn( $r ) => 'scroll_depth' !== $r['k'] ) );
				return array(
					'key'     => $s,
					'title'   => self::SECTIONS[ $s ],
					'columns' => array( array( 'key' => 'label', 'label' => 'Evento', 'format' => 'text' ), array( 'key' => 'k', 'label' => 'Clave', 'format' => 'text' ), array( 'key' => 'events', 'label' => 'Total', 'format' => 'int' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'format' => 'int' ), array( 'key' => 'conversions', 'label' => 'Conversiones', 'format' => 'int' ), array( 'key' => 'value', 'label' => 'Valor', 'format' => 'money' ) ),
					'rows'    => array_slice( $rows, 0, max( $limit, 25 ) ),
					'note'    => $b['note'] ?: ( 'conversions' === $s && ! $rows ? 'Sin conversiones en el período. Marque eventos como conversión en Estadísticas → Eventos.' : '' ),
				);
			case 'funnels':
				[ $items ] = Funnels::type()->query( array(), 20, 0 );
				$rows      = array();
				foreach ( $items as $fn ) {
					$res = Funnels::compute( $fn, $q );
					foreach ( $res['steps'] as $st ) {
						$rows[] = array( 'funnel' => $fn['name'], 'step' => $st['index'] . '. ' . $st['label'], 'sessions' => $st['sessions'], 'rate_prev' => $st['rate_prev'], 'rate_total' => $st['rate_total'], 'dropoff' => $st['dropoff'] );
					}
				}
				if ( ! $items ) {
					return null;
				}
				return array(
					'key'     => $s,
					'title'   => self::SECTIONS[ $s ],
					'columns' => array( array( 'key' => 'funnel', 'label' => 'Embudo', 'format' => 'text' ), array( 'key' => 'step', 'label' => 'Paso', 'format' => 'text' ), array( 'key' => 'sessions', 'label' => 'Sesiones', 'format' => 'int' ), array( 'key' => 'rate_prev', 'label' => '% del paso anterior', 'format' => 'pct' ), array( 'key' => 'rate_total', 'label' => '% del inicio', 'format' => 'pct' ), array( 'key' => 'dropoff', 'label' => 'Abandonos', 'format' => 'int' ) ),
					'rows'    => $rows,
				);
			case 'leads':
				if ( ! Settings::get( 'leads' ) ) {
					return array( 'key' => $s, 'title' => self::SECTIONS[ $s ], 'columns' => array(), 'rows' => array(), 'note' => 'La captura de leads está desactivada.' );
				}
				$rows = array_map(
					static fn( $r ) => array( 'form' => $r['form_title'] ?: $r['form_ref'], 'source' => Settings::LEAD_SOURCES[ $r['source'] ] ?? $r['source'], 'leads' => (int) $r['leads'], 'with_campaign' => (int) $r['with_campaign'] ),
					Leads::by_form( $q['period']['from'], $q['period']['to'] )
				);
				return array(
					'key'     => $s,
					'title'   => self::SECTIONS[ $s ],
					'columns' => array( array( 'key' => 'form', 'label' => 'Formulario', 'format' => 'text' ), array( 'key' => 'source', 'label' => 'Plugin', 'format' => 'text' ), array( 'key' => 'leads', 'label' => 'Leads', 'format' => 'int' ), array( 'key' => 'with_campaign', 'label' => 'Con campaña', 'format' => 'int' ) ),
					'rows'    => $rows,
					'note'    => 'Sin datos personales: solo totales por formulario.',
				);
		}
		return null;
	}

	private static function leads_by_campaign( array $q ): array {
		global $wpdb;
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT utm_campaign AS k, COUNT(*) AS n FROM ' . Installer::t( 'leads' ) . " WHERE created_at BETWEEN %s AND %s AND utm_campaign <> '' AND status <> 'spam' GROUP BY utm_campaign", get_gmt_from_date( $q['period']['from'] . ' 00:00:00' ), get_gmt_from_date( $q['period']['to'] . ' 23:59:59' ) ), ARRAY_A ); // phpcs:ignore
		return array_map( 'intval', array_column( $rows, 'n', 'k' ) );
	}

	/* ------------------------------------------------------------------ Formato */

	public static function fmt( $v, string $f ): string {
		if ( null === $v || '' === $v ) {
			return '—';
		}
		$cur = (string) Settings::get( 'currency' );
		switch ( $f ) {
			case 'int':
				return number_format_i18n( (float) $v );
			case 'float':
				return number_format_i18n( (float) $v, 1 );
			case 'pct':
				return number_format_i18n( (float) $v, 1 ) . ' %';
			case 'seconds':
				$s = (int) round( (float) $v );
				return $s >= 60 ? floor( $s / 60 ) . ' min ' . ( $s % 60 ) . ' s' : $s . ' s';
			case 'money':
				return $cur . ' ' . number_format_i18n( (float) $v, 'CLP' === $cur ? 0 : 2 );
			case 'delta':
				return ( $v > 0 ? '+' : '' ) . number_format_i18n( (float) $v, 1 ) . ' %';
		}
		return is_scalar( $v ) ? (string) $v : '';
	}

	/** Tabla exportable (valores sin formato) para CSV/XLSX. */
	public static function sheets( array $sections ): array {
		$out = array();
		foreach ( $sections as $sec ) {
			if ( ! $sec['columns'] ) {
				continue;
			}
			$out[] = array( 'title' => $sec['title'], 'columns' => $sec['columns'], 'rows' => $sec['rows'] );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ HTML (correo y PDF) */

	/**
	 * HTML autocontenido con estilos en línea (compatible con clientes de correo y dompdf: tablas, sin flex/grid).
	 * @param array $meta {title, intro, period, filters_label, client}
	 */
	public static function html( array $sections, array $meta ): string {
		$e     = static fn( $s ) => esc_html( (string) $s );
		$brand = (string) CoreSettings::get( 'brand_name' );
		$p     = $meta['period'];
		$cmp   = 'none' === $p['compare'] ? '' : ( 'year' === $p['compare'] ? 'Comparado con el mismo período del año anterior' : 'Comparado con ' . Period::label( $p['prev_from'], $p['prev_to'] ) );
		$c1    = '#3563f2';
		$html  = '<!doctype html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width"><title>' . $e( $meta['title'] ) . '</title></head>';
		$html .= '<body style="margin:0;padding:0;background:#f5f7fb;font-family:Segoe UI,Helvetica,Arial,sans-serif;color:#0f172a;font-size:14px;">';
		$html .= '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f5f7fb;"><tr><td align="center" style="padding:24px 12px;">';
		$html .= '<table role="presentation" width="680" cellpadding="0" cellspacing="0" style="max-width:680px;width:100%;background:#ffffff;border:1px solid #dfe4ee;border-radius:10px;">';
		$html .= '<tr><td style="padding:22px 26px;background:' . $c1 . ';border-radius:10px 10px 0 0;color:#fff;"><div style="font-size:12px;opacity:.85;text-transform:uppercase;letter-spacing:.06em;">' . $e( $brand ) . ' · Estadísticas</div>';
		$html .= '<div style="font-size:22px;font-weight:700;margin-top:4px;">' . $e( $meta['title'] ) . '</div>';
		$html .= '<div style="font-size:13px;margin-top:6px;opacity:.9;">' . $e( $p['label'] ) . ( $cmp ? ' · ' . $e( $cmp ) : '' ) . '</div>';
		if ( ! empty( $meta['client'] ) ) {
			$html .= '<div style="font-size:13px;margin-top:2px;opacity:.9;">Cliente: ' . $e( $meta['client'] ) . '</div>';
		}
		if ( ! empty( $meta['filters_label'] ) ) {
			$html .= '<div style="font-size:12px;margin-top:2px;opacity:.85;">Segmento: ' . $e( $meta['filters_label'] ) . '</div>';
		}
		$html .= '</td></tr>';
		if ( ! empty( $meta['intro'] ) ) {
			$html .= '<tr><td style="padding:18px 26px 0;color:#475069;line-height:1.55;">' . wp_kses( wpautop( $meta['intro'] ), array( 'p' => array(), 'br' => array(), 'strong' => array(), 'em' => array(), 'a' => array( 'href' => array() ) ) ) . '</td></tr>';
		}
		foreach ( $sections as $sec ) {
			$html .= '<tr><td style="padding:20px 26px 4px;"><div style="font-size:16px;font-weight:700;margin:0 0 10px;">' . $e( $sec['title'] ) . '</div>';
			if ( 'overview' === $sec['key'] && ! empty( $sec['kpis'] ) ) {
				$html .= self::kpi_grid( $sec['kpis'] );
			} elseif ( ! empty( $sec['chart'] ) && $sec['rows'] ) {
				$html .= self::bars( $sec['rows'], $sec['chart']['metric'] );
				$html .= self::table( $sec, 14 );
			} elseif ( $sec['rows'] ) {
				$html .= self::table( $sec, 0 );
			} else {
				$html .= '<div style="color:#6b7489;font-size:13px;">Sin datos en el período.</div>';
			}
			if ( ! empty( $sec['note'] ) ) {
				$html .= '<div style="color:#6b7489;font-size:12px;margin-top:6px;">' . $e( $sec['note'] ) . '</div>';
			}
			$html .= '</td></tr>';
		}
		$link  = Router::url( 'stats' );
		$html .= '<tr><td style="padding:22px 26px;border-top:1px solid #dfe4ee;color:#6b7489;font-size:12px;line-height:1.5;">Ver el panel completo: <a href="' . esc_url( $link ) . '" style="color:' . $c1 . ';">' . $e( $link ) . '</a><br>Generado el ' . $e( wp_date( 'j/m/Y H:i' ) ) . ' por ' . $e( $brand ) . ' STATS. Medición propia sin cookies de terceros: las cifras pueden diferir de otras herramientas.';
		if ( ! empty( $meta['footer'] ) ) {
			$html .= '<br>' . $e( $meta['footer'] );
		}
		$html .= '</td></tr></table></td></tr></table></body></html>';
		return $html;
	}

	private static function kpi_grid( array $kpis ): string {
		$cells = '';
		foreach ( array_values( $kpis ) as $i => $k ) {
			if ( $i && 0 === $i % 3 ) {
				$cells .= '</tr><tr>';
			}
			$d     = $k['delta'];
			$inv   = 'bounce_rate' === $k['key'];
			$color = null === $d ? '#6b7489' : ( ( $d >= 0 ) !== $inv ? '#0f9f6e' : '#d93a3a' );
			$cells .= '<td width="33%" style="padding:6px;vertical-align:top;"><div style="border:1px solid #dfe4ee;border-radius:8px;padding:10px 12px;"><div style="font-size:12px;color:#6b7489;">' . esc_html( $k['metric'] ) . '</div><div style="font-size:20px;font-weight:700;margin-top:2px;">' . esc_html( self::fmt( $k['value'], $k['format'] ) ) . '</div>';
			$cells .= '<div style="font-size:12px;color:' . $color . ';margin-top:2px;">' . ( null === $d ? '&nbsp;' : esc_html( self::fmt( $d, 'delta' ) ) . ' <span style="color:#6b7489;">vs ' . esc_html( self::fmt( $k['previous'], $k['format'] ) ) . '</span>' ) . '</div></div></td>';
		}
		return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>' . $cells . '</tr></table>';
	}

	/** Gráfico de barras en HTML puro (se ve en cualquier cliente de correo y en PDF). */
	private static function bars( array $rows, string $metric ): string {
		$max = max( 1, ...array_map( static fn( $r ) => (float) ( $r[ $metric ] ?? 0 ), $rows ) );
		$n   = count( $rows );
		$w   = $n ? floor( 100 / $n * 100 ) / 100 : 100;
		$out = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="height:110px;margin-bottom:6px;"><tr>';
		foreach ( $rows as $r ) {
			$h    = (int) round( ( (float) ( $r[ $metric ] ?? 0 ) ) / $max * 100 );
			$out .= '<td width="' . $w . '%" style="vertical-align:bottom;padding:0 1px;" title="' . esc_attr( $r['x'] . ': ' . ( $r[ $metric ] ?? 0 ) ) . '"><div style="background:#3563f2;height:' . max( 1, $h ) . 'px;border-radius:2px 2px 0 0;font-size:0;line-height:0;">&nbsp;</div></td>';
		}
		$out .= '</tr></table>';
		$first = $rows[0]['x'] ?? '';
		$last  = $rows[ $n - 1 ]['x'] ?? '';
		return $out . '<table role="presentation" width="100%"><tr><td style="font-size:11px;color:#6b7489;">' . esc_html( $first ) . '</td><td align="right" style="font-size:11px;color:#6b7489;">' . esc_html( $last ) . '</td></tr></table>';
	}

	private static function table( array $sec, int $last_n ): string {
		$rows = $last_n ? array_slice( $sec['rows'], -$last_n ) : $sec['rows'];
		$html = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-collapse:collapse;font-size:12.5px;"><tr>';
		foreach ( $sec['columns'] as $i => $c ) {
			$num   = 'text' !== $c['format'];
			$html .= '<th align="' . ( $num && $i ? 'right' : 'left' ) . '" style="padding:6px 8px;border-bottom:2px solid #dfe4ee;color:#475069;font-weight:600;">' . esc_html( $c['label'] ) . '</th>';
		}
		$html .= '</tr>';
		foreach ( $rows as $ri => $r ) {
			$html .= '<tr style="background:' . ( $ri % 2 ? '#f8fafc' : '#ffffff' ) . ';">';
			foreach ( $sec['columns'] as $i => $c ) {
				$v = $r[ $c['key'] ] ?? '';
				$f = 'auto' === $c['format'] ? ( $r['format'] ?? 'int' ) : $c['format'];
				$t = 'text' === $f ? mb_strimwidth( (string) $v, 0, 70, '…' ) : self::fmt( $v, $f );
				if ( 'delta' === $f && null !== $v && '' !== $v ) {
					$good = ( $v >= 0 ) !== ( 'bounce_rate' === ( $r['key'] ?? '' ) );
					$t    = '<span style="color:' . ( $good ? '#0f9f6e' : '#d93a3a' ) . ';">' . esc_html( $t ) . '</span>';
				} else {
					$t = esc_html( $t );
				}
				$html .= '<td align="' . ( 'text' !== $f && $i ? 'right' : 'left' ) . '" style="padding:5px 8px;border-bottom:1px solid #eef1f6;">' . $t . '</td>';
			}
			$html .= '</tr>';
		}
		return $html . '</table>';
	}

	/** Descripción legible de un segmento. */
	public static function filters_label( array $f ): string {
		$names = array( 'channel' => 'Canal', 'utm_source' => 'Fuente', 'utm_medium' => 'Medio', 'utm_campaign' => 'Campaña', 'utm_term' => 'Término', 'utm_content' => 'Contenido', 'referrer' => 'Referencia', 'device' => 'Dispositivo', 'browser' => 'Navegador', 'os' => 'Sistema', 'country' => 'País', 'lang' => 'Idioma', 'entry' => 'Entrada', 'path' => 'Página', 'event' => 'Evento', 'converted' => 'Con conversión', 'new_returning' => 'Visitantes', 'utm_campaign_in' => 'Campaña de la suite' );
		$parts = array();
		foreach ( $f as $k => $v ) {
			$val     = 'channel' === $k ? ( Classify::CHANNELS[ $v ] ?? $v ) : ( 'utm_campaign_in' === $k ? str_replace( "\n", ', ', $v ) : ( 'event' === $k ? Events::label( $v ) : $v ) );
			$parts[] = ( $names[ $k ] ?? $k ) . ': ' . ( 'converted' === $k ? 'sí' : $val );
		}
		return implode( ' · ', $parts );
	}

	/** PDF con el motor de BXC REPORTS (dompdf) si está activo y disponible. */
	public static function pdf( string $html, string $title ): string|\WP_Error {
		if ( ! bxc_core()->modules()->is_active( 'reports' ) || ! class_exists( '\\BXC\\Reports\\Pdf' ) || ! \BXC\Reports\Pdf::available() ) {
			return new \WP_Error( 'bxc_pdf_unavailable', 'El PDF requiere el módulo BXC REPORTS activo (motor dompdf).', array( 'status' => 409 ) );
		}
		$r = \BXC\Reports\Pdf::render( $html, array( 'title' => $title, 'author' => (string) CoreSettings::get( 'brand_name' ) ) );
		return is_wp_error( $r ) ? $r : $r['bytes'];
	}
}
