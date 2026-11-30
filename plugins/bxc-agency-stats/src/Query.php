<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Motor de métricas. Dos orígenes:
 *  - raw:   tablas de detalle (sesiones/hits) dentro del período de retención; admite todos los filtros y dimensiones.
 *  - daily: agregados diarios para períodos más antiguos que la retención de detalle (sin filtros; visitantes ≈ suma de únicos diarios).
 * Resultados en caché (2 min si el período incluye hoy; 6 h si está cerrado). Todas las consultas preparadas o con columnas de lista blanca.
 */
final class Query {
	/** dimensión => [etiqueta, tabla (s=sesiones, h=páginas, e=eventos), expresión SQL, excluir vacíos, agregada en daily] */
	public const DIMS = array(
		'channel'       => array( 'Canal', 's', 's.channel', false, true ),
		'source'        => array( 'Fuente', 's', "IF(s.utm_source <> '', s.utm_source, IF(s.referrer <> '', s.referrer, '(directo)'))", false, true ),
		'medium'        => array( 'Medio', 's', "IF(s.utm_medium <> '', s.utm_medium, IF(s.referrer <> '', 'referral', '(none)'))", false, true ),
		'source_medium' => array( 'Fuente / medio', 's', "CONCAT(IF(s.utm_source <> '', s.utm_source, IF(s.referrer <> '', s.referrer, '(directo)')), ' / ', IF(s.utm_medium <> '', s.utm_medium, IF(s.referrer <> '', 'referral', '(none)')))", false, true ),
		'campaign'      => array( 'Campaña (utm_campaign)', 's', 's.utm_campaign', true, true ),
		'term'          => array( 'Término (utm_term)', 's', 's.utm_term', true, true ),
		'content'       => array( 'Contenido (utm_content)', 's', 's.utm_content', true, true ),
		'referrer'      => array( 'Sitio de referencia', 's', 's.referrer', true, true ),
		'click_id'      => array( 'Identificador de clic', 's', 's.click_id', true, false ),
		'device'        => array( 'Dispositivo', 's', 's.device', false, true ),
		'browser'       => array( 'Navegador', 's', 's.browser', false, true ),
		'os'            => array( 'Sistema operativo', 's', 's.os', false, true ),
		'country'       => array( 'País', 's', "IF(s.country <> '', s.country, '(desconocido)')", false, true ),
		'lang'          => array( 'Idioma', 's', "IF(s.lang <> '', LOWER(SUBSTRING(s.lang, 1, 2)), '(desconocido)')", false, true ),
		'entry'         => array( 'Página de entrada', 's', 's.entry_path', false, true ),
		'exit'          => array( 'Página de salida', 's', 's.exit_path', false, true ),
		'new_returning' => array( 'Nuevos / recurrentes', 's', "IF(s.is_new = 1, 'Nuevos', 'Recurrentes')", false, false ),
		'hour'          => array( 'Hora del día', 's', 'HOUR(DATE_ADD(s.started_at, INTERVAL %OFF% SECOND))', false, false ),
		'weekday'       => array( 'Día de la semana', 's', 'WEEKDAY(DATE_ADD(s.started_at, INTERVAL %OFF% SECOND))', false, false ),
		'page'          => array( 'Página', 'h', 'h.path', false, true ),
		'event'         => array( 'Evento', 'e', 'h.event_key', false, true ),
		'event_label'   => array( 'Etiqueta del evento', 'e', 'h.label', true, false ),
	);
	public const FILTERS = array( 'channel', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'referrer', 'device', 'browser', 'os', 'country', 'lang', 'entry', 'path', 'event', 'converted', 'campaign_id', 'new_returning' );
	public const WEEKDAYS = array( 'Lunes', 'Martes', 'Miércoles', 'Jueves', 'Viernes', 'Sábado', 'Domingo' );
	public const DEVICES  = array( 'desktop' => 'Escritorio', 'mobile' => 'Móvil', 'tablet' => 'Tablet' );

	/* ------------------------------------------------------------------ Entrada */

	/**
	 * Normaliza una consulta: período + comparación + filtros de lista blanca.
	 * @return array{period:array,filters:array<string,string>}
	 */
	public static function normalize( array $in ): array {
		$p = Period::resolve( (string) ( $in['preset'] ?? 'last_30' ), (string) ( $in['from'] ?? '' ), (string) ( $in['to'] ?? '' ), (string) ( $in['compare'] ?? 'previous' ), $in['today'] ?? null );
		$f = array();
		$src = isset( $in['filters'] ) && is_array( $in['filters'] ) ? $in['filters'] : $in;
		foreach ( self::FILTERS as $k ) {
			if ( isset( $src[ $k ] ) && '' !== (string) $src[ $k ] && is_scalar( $src[ $k ] ) ) {
				$f[ $k ] = mb_substr( sanitize_text_field( (string) $src[ $k ] ), 0, 190 );
			}
		}
		if ( isset( $f['converted'] ) ) {
			$f['converted'] = filter_var( $f['converted'], FILTER_VALIDATE_BOOLEAN ) ? '1' : '';
			if ( '' === $f['converted'] ) {
				unset( $f['converted'] );
			}
		}
		if ( isset( $f['campaign_id'] ) ) {
			$utms = self::campaign_utms( (int) $f['campaign_id'] );
			unset( $f['campaign_id'] );
			$f['utm_campaign_in'] = $utms ? implode( "\n", $utms ) : '__none__';
		}
		return array( 'period' => $p, 'filters' => $f );
	}

	/** utm_campaign asociados a una campaña de la suite (UTM por defecto + código). @return string[] */
	public static function campaign_utms( int $campaign_id ): array {
		if ( ! $campaign_id || ! bxc_core()->modules()->is_active( 'campaigns' ) || ! class_exists( '\\BXC\\Campaigns\\Module' ) ) {
			return array();
		}
		$c = \BXC\Campaigns\Module::type()->get( $campaign_id );
		if ( ! $c ) {
			return array();
		}
		$vals = array_filter( array( strtolower( (string) ( $c['utm_defaults']['utm_campaign'] ?? '' ) ), strtolower( (string) ( $c['code'] ?? '' ) ) ) );
		return array_values( array_unique( (array) apply_filters( 'bxc_stats_campaign_utms', $vals, $c ) ) );
	}

	/** Primer día con detalle (raw) conservado. */
	public static function raw_since(): string {
		return wp_date( 'Y-m-d', time() - ( (int) Settings::get( 'raw_retention_days' ) - 1 ) * DAY_IN_SECONDS );
	}

	public static function mode( string $from ): string {
		return $from >= self::raw_since() ? 'raw' : 'daily';
	}

	private static function offset(): int {
		return (int) wp_timezone()->getOffset( new \DateTime( 'now', wp_timezone() ) );
	}

	private static function expr( string $dim ): string {
		return str_replace( '%OFF%', (string) self::offset(), self::DIMS[ $dim ][2] );
	}

	/* ------------------------------------------------------------------ Caché */

	private static function cached( string $kind, array $key, string $to, callable $fn ) {
		$ck  = 'bxc_stats_q_' . md5( $kind . wp_json_encode( $key ) . (int) get_option( 'bxc_stats_cache_gen', 0 ) );
		$hit = wp_using_ext_object_cache() ? wp_cache_get( $ck, 'bxc_stats' ) : get_transient( $ck );
		if ( false !== $hit && ! defined( 'BXC_STATS_NOCACHE' ) ) {
			return $hit;
		}
		$val = $fn();
		$ttl = $to >= wp_date( 'Y-m-d' ) ? 2 * MINUTE_IN_SECONDS : 6 * HOUR_IN_SECONDS;
		if ( wp_using_ext_object_cache() ) {
			wp_cache_set( $ck, $val, 'bxc_stats', $ttl );
		} else {
			set_transient( $ck, $val, $ttl );
		}
		return $val;
	}

	/** Invalida todas las consultas en caché (tras importar o purgar datos). */
	public static function bust(): void {
		update_option( 'bxc_stats_cache_gen', (int) get_option( 'bxc_stats_cache_gen', 0 ) + 1, false );
	}

	/* ------------------------------------------------------------------ SQL base */

	/** WHERE sobre sesiones (alias s) para un rango y filtros. */
	public static function where( string $from, string $to, array $f ): string {
		global $wpdb;
		$h = Installer::t( 'hits' );
		$w = array( $wpdb->prepare( 's.day BETWEEN %s AND %s', $from, $to ) );
		$cols = array( 'channel' => 's.channel', 'utm_source' => 's.utm_source', 'utm_medium' => 's.utm_medium', 'utm_campaign' => 's.utm_campaign', 'utm_term' => 's.utm_term', 'utm_content' => 's.utm_content', 'referrer' => 's.referrer', 'device' => 's.device', 'browser' => 's.browser', 'os' => 's.os', 'country' => 's.country', 'lang' => 's.lang', 'entry' => 's.entry_path' );
		foreach ( $cols as $k => $col ) {
			if ( isset( $f[ $k ] ) ) {
				$w[] = 'lang' === $k ? $wpdb->prepare( "LOWER(SUBSTRING($col, 1, 2)) = %s", strtolower( substr( $f[ $k ], 0, 2 ) ) ) : $wpdb->prepare( "$col = %s", '(directo)' === $f[ $k ] ? '' : $f[ $k ] ); // phpcs:ignore
			}
		}
		if ( isset( $f['utm_campaign_in'] ) ) {
			$vals = array_filter( explode( "\n", $f['utm_campaign_in'] ) );
			$w[]  = 's.utm_campaign IN (' . implode( ',', array_map( static fn( $v ) => $wpdb->prepare( '%s', $v ), $vals ) ) . ')';
		}
		if ( isset( $f['new_returning'] ) ) {
			$w[] = 'Nuevos' === $f['new_returning'] || 'new' === $f['new_returning'] ? 's.is_new = 1' : 's.is_new = 0';
		}
		if ( ! empty( $f['converted'] ) ) {
			$w[] = 's.conversions > 0';
		}
		if ( isset( $f['path'] ) ) {
			$p   = $f['path'];
			$cmp = str_ends_with( $p, '*' ) ? $wpdb->prepare( 'path LIKE %s', $wpdb->esc_like( rtrim( $p, '*' ) ) . '%' ) : $wpdb->prepare( 'path = %s', $p );
			$w[] = $wpdb->prepare( "s.sid IN (SELECT session FROM $h WHERE day BETWEEN %s AND %s AND type = 1 AND ", $from, $to ) . $cmp . ')'; // phpcs:ignore
		}
		if ( isset( $f['event'] ) ) {
			$w[] = $wpdb->prepare( "s.sid IN (SELECT session FROM $h WHERE day BETWEEN %s AND %s AND type = 2 AND event_key = %s)", $from, $to, $f['event'] ); // phpcs:ignore
		}
		return implode( ' AND ', $w );
	}

	private const SESSION_METRICS = "COUNT(*) AS sessions, COUNT(DISTINCT s.visitor) AS visitors, COALESCE(SUM(s.pageviews),0) AS pageviews, COALESCE(SUM(s.events),0) AS events, COALESCE(SUM(s.conversions),0) AS conversions, COALESCE(SUM(s.conversions > 0),0) AS converted, COALESCE(SUM(s.value),0) AS value, COALESCE(SUM(s.engaged_ms),0) AS engaged_ms, COALESCE(SUM(s.pageviews <= 1 AND s.conversions = 0 AND s.engaged_ms < 10000),0) AS bounces, COALESCE(SUM(s.is_new),0) AS new_visitors";
	private const DAILY_METRICS   = 'COALESCE(SUM(pageviews),0) AS pageviews, COALESCE(SUM(sessions),0) AS sessions, COALESCE(SUM(visitors),0) AS visitors, COALESCE(SUM(events),0) AS events, COALESCE(SUM(conversions),0) AS conversions, COALESCE(SUM(converted),0) AS converted, COALESCE(SUM(value),0) AS value, COALESCE(SUM(engaged_ms),0) AS engaged_ms, COALESCE(SUM(bounces),0) AS bounces, 0 AS new_visitors';

	/** Métricas derivadas a partir de sumas. */
	public static function derive( array $r ): array {
		$n  = static fn( $k ) => (float) ( $r[ $k ] ?? 0 );
		$s  = $n( 'sessions' );
		$out = array(
			'sessions'     => (int) $s,
			'visitors'     => (int) $n( 'visitors' ),
			'pageviews'    => (int) $n( 'pageviews' ),
			'events'       => (int) $n( 'events' ),
			'conversions'  => (int) $n( 'conversions' ),
			'converted'    => (int) $n( 'converted' ),
			'value'        => round( $n( 'value' ), 2 ),
			'new_visitors' => (int) $n( 'new_visitors' ),
			'pps'          => $s > 0 ? round( $n( 'pageviews' ) / $s, 2 ) : 0,
			'bounce_rate'  => $s > 0 ? round( $n( 'bounces' ) / $s * 100, 1 ) : 0,
			'engaged_rate' => $s > 0 ? round( ( $s - $n( 'bounces' ) ) / $s * 100, 1 ) : 0,
			'conv_rate'    => $s > 0 ? round( $n( 'converted' ) / $s * 100, 2 ) : 0,
			'avg_engaged'  => $s > 0 ? round( $n( 'engaged_ms' ) / $s / 1000, 1 ) : 0,
		);
		foreach ( array( 'k', 'title', 'avg_page_engaged' ) as $extra ) {
			if ( isset( $r[ $extra ] ) ) {
				$out[ $extra ] = $r[ $extra ];
			}
		}
		return $out;
	}

	public static function rolled_until(): string {
		return (string) get_option( 'bxc_stats_rolled', '0000-00-00' );
	}

	/** Totales del rango en sumas (sin derivar). */
	private static function sums( string $from, string $to, array $f, string $mode ): array {
		global $wpdb;
		$s = Installer::t( 'sessions' );
		if ( 'raw' === $mode ) {
			return (array) $wpdb->get_row( 'SELECT ' . self::SESSION_METRICS . " FROM $s s WHERE " . self::where( $from, $to, $f ), ARRAY_A ); // phpcs:ignore
		}
		$rolled = min( $to, self::rolled_until() );
		$a      = $from <= $rolled ? (array) $wpdb->get_row( $wpdb->prepare( 'SELECT ' . self::DAILY_METRICS . ' FROM ' . Installer::t( 'daily' ) . " WHERE dim = 'total' AND day BETWEEN %s AND %s", $from, $rolled ), ARRAY_A ) : array(); // phpcs:ignore
		$start  = $from > $rolled ? $from : gmdate( 'Y-m-d', strtotime( $rolled . ' 12:00 UTC +1 day' ) );
		$b      = $start <= $to ? (array) $wpdb->get_row( 'SELECT ' . self::SESSION_METRICS . " FROM $s s WHERE " . self::where( $start, $to, array() ), ARRAY_A ) : array(); // phpcs:ignore
		$out    = array();
		foreach ( array_unique( array_merge( array_keys( $a ), array_keys( $b ) ) ) as $k ) {
			$out[ $k ] = (float) ( $a[ $k ] ?? 0 ) + (float) ( $b[ $k ] ?? 0 );
		}
		return $out;
	}

	/* ------------------------------------------------------------------ API */

	/** Indicadores del período con variación respecto a la comparación. */
	public static function overview( array $q ): array {
		$p = $q['period'];
		$f = $q['filters'];
		return self::cached(
			'ov',
			$q,
			$p['to'],
			static function () use ( $p, $f ) {
				$mode  = self::mode( $p['from'] );
				$notes = array();
				if ( 'daily' === $mode && $f ) {
					$notes[] = 'El período empieza antes de la retención de detalle (' . self::raw_since() . '): los filtros no se aplican a los datos agregados.';
					$f       = array();
				}
				$cur  = self::derive( self::sums( $p['from'], $p['to'], $f, $mode ) );
				$prev = null;
				if ( 'none' !== $p['compare'] ) {
					$pm   = self::mode( $p['prev_from'] );
					$prev = self::derive( self::sums( $p['prev_from'], $p['prev_to'], 'daily' === $pm ? array() : $f, $pm ) );
				}
				$delta = array();
				foreach ( $cur as $k => $v ) {
					$pv          = $prev[ $k ] ?? null;
					$delta[ $k ] = is_numeric( $v ) && is_numeric( $pv ) && $pv > 0 ? round( ( $v - $pv ) / $pv * 100, 1 ) : null;
				}
				if ( 'cookieless' === Settings::get( 'identity' ) || 'daily' === $mode ) {
					$notes[] = 'Visitantes: únicos diarios (sin cookies). La misma persona en días distintos cuenta más de una vez.';
				}
				return array( 'period' => $p, 'mode' => $mode, 'current' => $cur, 'previous' => $prev, 'delta' => $delta, 'leads' => Settings::get( 'leads' ) ? Leads::count( $p['from'], $p['to'] ) : null, 'notes' => $notes );
			}
		);
	}

	/** Serie temporal por día, semana, mes u hora. */
	public static function timeseries( array $q, string $interval = 'day' ): array {
		$p = $q['period'];
		$f = $q['filters'];
		$interval = in_array( $interval, array( 'hour', 'day', 'week', 'month' ), true ) ? $interval : 'day';
		if ( 'hour' === $interval && $p['days'] > 3 ) {
			$interval = 'day';
		}
		return self::cached(
			'ts' . $interval,
			$q,
			$p['to'],
			static function () use ( $p, $f, $interval ) {
				global $wpdb;
				$mode = self::mode( $p['from'] );
				$rows = array();
				if ( 'raw' === $mode || 'hour' === $interval ) {
					$bucket = array(
						'hour'  => "DATE_FORMAT(DATE_ADD(s.started_at, INTERVAL " . self::offset() . " SECOND), '%Y-%m-%d %H:00')",
						'day'   => 's.day',
						'week'  => "DATE_FORMAT(DATE_SUB(s.day, INTERVAL WEEKDAY(s.day) DAY), '%Y-%m-%d')",
						'month' => "DATE_FORMAT(s.day, '%Y-%m-01')",
					)[ $interval ];
					$res = $wpdb->get_results( "SELECT $bucket AS k, " . self::SESSION_METRICS . ' FROM ' . Installer::t( 'sessions' ) . ' s WHERE ' . self::where( $p['from'], $p['to'], 'raw' === $mode ? $f : array() ) . ' GROUP BY k ORDER BY k', ARRAY_A ); // phpcs:ignore
					foreach ( $res as $r ) {
						$rows[ $r['k'] ] = $r;
					}
				} else {
					$by_day = array();
					foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT day AS k, ' . self::DAILY_METRICS . ' FROM ' . Installer::t( 'daily' ) . " WHERE dim = 'total' AND day BETWEEN %s AND %s GROUP BY day", $p['from'], $p['to'] ), ARRAY_A ) as $r ) { // phpcs:ignore
						$by_day[ $r['k'] ] = $r;
					}
					$rolled = self::rolled_until();
					if ( $p['to'] > $rolled ) {
						$start = max( $p['from'], gmdate( 'Y-m-d', strtotime( $rolled . ' 12:00 UTC +1 day' ) ) );
						foreach ( $wpdb->get_results( 'SELECT s.day AS k, ' . self::SESSION_METRICS . ' FROM ' . Installer::t( 'sessions' ) . ' s WHERE ' . self::where( $start, $p['to'], array() ) . ' GROUP BY s.day', ARRAY_A ) as $r ) { // phpcs:ignore
							$by_day[ $r['k'] ] = $r;
						}
					}
					foreach ( $by_day as $d => $r ) {
						$k = 'day' === $interval ? $d : ( 'week' === $interval ? gmdate( 'Y-m-d', strtotime( $d . ' 12:00 UTC -' . ( (int) gmdate( 'N', strtotime( $d . ' 12:00 UTC' ) ) - 1 ) . ' days' ) ) : substr( $d, 0, 8 ) . '01' );
						foreach ( $r as $m => $v ) {
							if ( 'k' !== $m ) {
								$rows[ $k ][ $m ] = ( $rows[ $k ][ $m ] ?? 0 ) + (float) $v;
							}
						}
					}
				}
				// Rellena huecos para que el gráfico sea continuo.
				$keys = array();
				if ( 'hour' === $interval ) {
					foreach ( Period::days( $p['from'], $p['to'] ) as $d ) {
						for ( $hh = 0; $hh < 24; $hh++ ) {
							$keys[] = sprintf( '%s %02d:00', $d, $hh );
						}
					}
				} else {
					foreach ( Period::days( $p['from'], $p['to'] ) as $d ) {
						$keys[] = 'day' === $interval ? $d : ( 'week' === $interval ? gmdate( 'Y-m-d', strtotime( $d . ' 12:00 UTC -' . ( (int) gmdate( 'N', strtotime( $d . ' 12:00 UTC' ) ) - 1 ) . ' days' ) ) : substr( $d, 0, 8 ) . '01' );
					}
					$keys = array_values( array_unique( $keys ) );
				}
				$out = array();
				foreach ( $keys as $k ) {
					$out[] = array( 'x' => $k ) + self::derive( $rows[ $k ] ?? array() );
				}
				return array( 'interval' => $interval, 'mode' => $mode, 'points' => $out );
			}
		);
	}

	/**
	 * Desglose por dimensión con métricas, orden y paginación.
	 * @return array{dim:string,label:string,rows:array,total:int,mode:string,note:string}
	 */
	public static function breakdown( array $q, string $dim, int $limit = 10, int $offset = 0, string $orderby = '' ): array {
		if ( ! isset( self::DIMS[ $dim ] ) ) {
			return array( 'dim' => $dim, 'label' => $dim, 'rows' => array(), 'total' => 0, 'mode' => 'raw', 'note' => 'Dimensión desconocida.' );
		}
		$limit  = max( 1, min( 500, $limit ) );
		$offset = max( 0, $offset );
		$p      = $q['period'];
		$f      = $q['filters'];
		return self::cached(
			'bd' . $dim . $limit . '.' . $offset . $orderby,
			$q,
			$p['to'],
			static function () use ( $p, $f, $dim, $limit, $offset, $orderby ) {
				$mode = self::mode( $p['from'] );
				$note = '';
				if ( 'daily' === $mode ) {
					if ( ! self::DIMS[ $dim ][4] ) {
						return array( 'dim' => $dim, 'label' => self::DIMS[ $dim ][0], 'rows' => array(), 'total' => 0, 'mode' => $mode, 'note' => 'Esta dimensión solo está disponible para los últimos ' . (int) Settings::get( 'raw_retention_days' ) . ' días.' );
					}
					if ( $f ) {
						$note = 'Filtros no aplicados: el período incluye datos agregados anteriores a ' . self::raw_since() . '.';
					}
					$rows = self::merge_daily( $dim, $p['from'], $p['to'] );
				} else {
					$rows = self::raw_rows( $dim, $p['from'], $p['to'], $f );
				}
				$order = in_array( $orderby, array( 'sessions', 'visitors', 'pageviews', 'events', 'conversions', 'converted', 'value', 'conv_rate', 'bounce_rate', 'avg_engaged' ), true ) ? $orderby : ( in_array( self::DIMS[ $dim ][1], array( 'h' ), true ) ? 'pageviews' : ( 'e' === self::DIMS[ $dim ][1] ? 'events' : 'sessions' ) );
				$rows  = array_map( array( self::class, 'derive' ), $rows );
				if ( in_array( $dim, array( 'hour', 'weekday' ), true ) ) {
					usort( $rows, static fn( $a, $b ) => (int) $a['k'] <=> (int) $b['k'] );
				} else {
					usort( $rows, static fn( $a, $b ) => $b[ $order ] <=> $a[ $order ] ?: strcmp( (string) $a['k'], (string) $b['k'] ) );
				}
				$total = count( $rows );
				$rows  = array_slice( $rows, $offset, $limit );
				foreach ( $rows as &$r ) {
					$r['label'] = self::label( $dim, (string) $r['k'] );
				}
				return array( 'dim' => $dim, 'label' => self::DIMS[ $dim ][0], 'rows' => $rows, 'total' => $total, 'mode' => $mode, 'note' => $note );
			}
		);
	}

	/** Etiqueta legible de un valor de dimensión. */
	public static function label( string $dim, string $k ): string {
		switch ( $dim ) {
			case 'channel':
				return Classify::CHANNELS[ $k ] ?? $k;
			case 'device':
				return self::DEVICES[ $k ] ?? ( $k ?: '(desconocido)' );
			case 'event':
				return Events::label( $k );
			case 'weekday':
				return self::WEEKDAYS[ (int) $k ] ?? $k;
			case 'hour':
				return sprintf( '%02d:00', (int) $k );
		}
		return '' === $k ? '(sin valor)' : $k;
	}

	/** Filas raw agrupadas (sin límite SQL más allá de 5000 para ordenar en PHP con métricas derivadas). */
	private static function raw_rows( string $dim, string $from, string $to, array $f ): array {
		global $wpdb;
		[ , $tbl, , $skip_empty ] = self::DIMS[ $dim ];
		$expr = self::expr( $dim );
		$s    = Installer::t( 'sessions' );
		$h    = Installer::t( 'hits' );
		if ( 's' === $tbl ) {
			$extra = $skip_empty ? " AND $expr <> ''" : '';
			return $wpdb->get_results( "SELECT $expr AS k, " . self::SESSION_METRICS . " FROM $s s WHERE " . self::where( $from, $to, $f ) . "$extra GROUP BY k LIMIT 5000", ARRAY_A ) ?: array(); // phpcs:ignore
		}
		$join  = $f ? " INNER JOIN $s s ON s.sid = h.session AND " . self::where( $from, $to, $f ) : '';
		$range = $wpdb->prepare( 'h.day BETWEEN %s AND %s', $from, $to );
		if ( 'h' === $tbl ) {
			return $wpdb->get_results( "SELECT h.path AS k, MAX(h.title) AS title, COUNT(*) AS pageviews, COUNT(DISTINCT h.session) AS sessions, COUNT(DISTINCT h.visitor) AS visitors, COALESCE(SUM(h.engaged_ms),0) AS engaged_ms, ROUND(AVG(NULLIF(h.engaged_ms,0))/1000,1) AS avg_page_engaged FROM $h h$join WHERE $range AND h.type = 1 GROUP BY h.path LIMIT 5000", ARRAY_A ) ?: array(); // phpcs:ignore
		}
		$extra = $skip_empty ? " AND $expr <> ''" : '';
		$ev    = isset( $f['event'] ) && 'event_label' === $dim ? $wpdb->prepare( ' AND h.event_key = %s', $f['event'] ) : '';
		return $wpdb->get_results( "SELECT $expr AS k, COUNT(*) AS events, COUNT(DISTINCT h.session) AS sessions, COUNT(DISTINCT h.visitor) AS visitors, COALESCE(SUM(h.conversion),0) AS conversions, COUNT(DISTINCT IF(h.conversion = 1, h.session, NULL)) AS converted, COALESCE(SUM(h.value),0) AS value FROM $h h$join WHERE $range AND h.type = 2$ev$extra GROUP BY k LIMIT 5000", ARRAY_A ) ?: array(); // phpcs:ignore
	}

	/** Agregados diarios + detalle de los días aún no consolidados. */
	private static function merge_daily( string $dim, string $from, string $to ): array {
		global $wpdb;
		$rolled = min( $to, self::rolled_until() );
		$rows   = array();
		if ( $from <= $rolled ) {
			foreach ( $wpdb->get_results( $wpdb->prepare( 'SELECT dkey AS k, ' . self::DAILY_METRICS . ' FROM ' . Installer::t( 'daily' ) . ' WHERE dim = %s AND day BETWEEN %s AND %s GROUP BY dhash, dkey LIMIT 5000', $dim, $from, $rolled ), ARRAY_A ) as $r ) { // phpcs:ignore
				$rows[ $r['k'] ] = $r;
			}
		}
		$start = $from > $rolled ? $from : gmdate( 'Y-m-d', strtotime( $rolled . ' 12:00 UTC +1 day' ) );
		if ( $start <= $to ) {
			foreach ( self::raw_rows( $dim, $start, $to, array() ) as $r ) {
				foreach ( $r as $m => $v ) {
					if ( 'k' === $m || 'title' === $m ) {
						$rows[ $r['k'] ][ $m ] = $v;
					} else {
						$rows[ $r['k'] ][ $m ] = ( (float) ( $rows[ $r['k'] ][ $m ] ?? 0 ) ) + (float) $v;
					}
				}
			}
		}
		return array_values( $rows );
	}

	/** Mapa de calor día de la semana × hora (sesiones). */
	public static function heatmap( array $q ): array {
		$p = $q['period'];
		$f = $q['filters'];
		return self::cached(
			'hm',
			$q,
			$p['to'],
			static function () use ( $p, $f ) {
				global $wpdb;
				if ( 'daily' === self::mode( $p['from'] ) ) {
					return array( 'cells' => array(), 'max' => 0, 'note' => 'Disponible solo dentro de la retención de detalle.' );
				}
				$off   = self::offset();
				$res   = $wpdb->get_results( "SELECT WEEKDAY(DATE_ADD(s.started_at, INTERVAL $off SECOND)) AS wd, HOUR(DATE_ADD(s.started_at, INTERVAL $off SECOND)) AS hr, COUNT(*) AS n FROM " . Installer::t( 'sessions' ) . ' s WHERE ' . self::where( $p['from'], $p['to'], $f ) . ' GROUP BY wd, hr', ARRAY_A ); // phpcs:ignore
				$cells = array_fill( 0, 7, array_fill( 0, 24, 0 ) );
				$max   = 0;
				foreach ( $res as $r ) {
					$cells[ (int) $r['wd'] ][ (int) $r['hr'] ] = (int) $r['n'];
					$max = max( $max, (int) $r['n'] );
				}
				return array( 'cells' => $cells, 'max' => $max, 'days' => self::WEEKDAYS, 'note' => '' );
			}
		);
	}

	/** Tiempo real: sesiones activas (5 min), páginas y eventos recientes. Sin caché. */
	public static function realtime(): array {
		global $wpdb;
		$s      = Installer::t( 'sessions' );
		$h      = Installer::t( 'hits' );
		$m5     = gmdate( 'Y-m-d H:i:s', time() - 5 * MINUTE_IN_SECONDS );
		$m30    = gmdate( 'Y-m-d H:i:s', time() - 30 * MINUTE_IN_SECONDS );
		$active = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $s WHERE last_at >= %s", $m5 ) ); // phpcs:ignore
		$pages  = $wpdb->get_results( $wpdb->prepare( "SELECT path, MAX(title) AS title, COUNT(*) AS views FROM $h WHERE created_at >= %s AND type = 1 GROUP BY path ORDER BY views DESC LIMIT 10", $m30 ), ARRAY_A ); // phpcs:ignore
		$chan   = $wpdb->get_results( $wpdb->prepare( "SELECT channel AS k, COUNT(*) AS n FROM $s WHERE last_at >= %s GROUP BY channel ORDER BY n DESC", $m30 ), ARRAY_A ); // phpcs:ignore
		$events = $wpdb->get_results( $wpdb->prepare( "SELECT h.created_at, h.event_key, h.label, h.path, h.conversion, s.channel, s.utm_campaign FROM $h h LEFT JOIN $s s ON s.sid = h.session WHERE h.created_at >= %s AND h.type = 2 ORDER BY h.id DESC LIMIT 15", $m30 ), ARRAY_A ); // phpcs:ignore
		$minute = $wpdb->get_results( $wpdb->prepare( "SELECT DATE_FORMAT(created_at, '%%Y-%%m-%%d %%H:%%i') AS m, COUNT(*) AS n FROM $h WHERE created_at >= %s AND type = 1 GROUP BY m", $m30 ), ARRAY_A ); // phpcs:ignore
		$by_min = array_column( $minute, 'n', 'm' );
		$series = array();
		for ( $i = 29; $i >= 0; $i-- ) {
			$k        = gmdate( 'Y-m-d H:i', time() - $i * MINUTE_IN_SECONDS );
			$series[] = array( 'x' => $k, 'y' => (int) ( $by_min[ $k ] ?? 0 ) );
		}
		return array(
			'active'   => $active,
			'pages'    => $pages,
			'channels' => array_map( static fn( $c ) => array( 'k' => $c['k'], 'label' => Classify::CHANNELS[ $c['k'] ] ?? $c['k'], 'n' => (int) $c['n'] ), $chan ),
			'events'   => array_map( static fn( $e ) => array( 'at' => mysql_to_rfc3339( $e['created_at'] ), 'key' => $e['event_key'], 'name' => Events::label( $e['event_key'] ), 'label' => $e['label'], 'path' => $e['path'], 'conversion' => (bool) $e['conversion'], 'channel' => Classify::CHANNELS[ $e['channel'] ?? '' ] ?? '', 'campaign' => (string) $e['utm_campaign'] ), $events ),
			'series'   => $series,
		);
	}

	/**
	 * Explorador de registros (sucesor del listado/filtro de BXC-Stats 1.x).
	 * @return array{0:array,1:int}
	 */
	public static function explore( array $q, string $type, int $limit, int $offset ): array {
		global $wpdb;
		$p  = $q['period'];
		$s  = Installer::t( 'sessions' );
		$h  = Installer::t( 'hits' );
		$tw = 'pageview' === $type ? ' AND h.type = 1' : ( 'event' === $type ? ' AND h.type = 2' : ( 'conversion' === $type ? ' AND h.conversion = 1' : '' ) );
		$where = $wpdb->prepare( 'h.day BETWEEN %s AND %s', $p['from'], $p['to'] ) . $tw;
		$join  = " LEFT JOIN $s s ON s.sid = h.session";
		if ( $q['filters'] ) {
			$join = " INNER JOIN $s s ON s.sid = h.session AND " . self::where( max( self::raw_since(), gmdate( 'Y-m-d', strtotime( $p['from'] . ' 12:00 UTC -1 day' ) ) ), $p['to'], $q['filters'] );
		}
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM $h h$join WHERE $where" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT h.id, h.created_at, h.type, h.event_key, h.path, h.title, h.label, h.value, h.conversion, h.engaged_ms, s.channel, s.utm_source, s.utm_medium, s.utm_campaign, s.utm_term, s.utm_content, s.referrer, s.device, s.browser, s.os, s.country, s.entry_path, SUBSTRING(h.session, 1, 8) AS session FROM $h h$join WHERE $where ORDER BY h.id DESC LIMIT %d OFFSET %d", $limit, $offset ), ARRAY_A ); // phpcs:ignore
		$out   = array();
		foreach ( $rows as $r ) {
			$out[] = array(
				'id'         => (int) $r['id'],
				'at'         => mysql_to_rfc3339( $r['created_at'] ),
				'type'       => 1 === (int) $r['type'] ? 'pageview' : 'event',
				'event'      => $r['event_key'],
				'event_name' => $r['event_key'] ? Events::label( $r['event_key'] ) : 'Página vista',
				'path'       => $r['path'],
				'title'      => $r['title'],
				'label'      => $r['label'],
				'value'      => (float) $r['value'],
				'conversion' => (bool) $r['conversion'],
				'engaged_s'  => round( (int) $r['engaged_ms'] / 1000, 1 ),
				'channel'    => Classify::CHANNELS[ $r['channel'] ?? '' ] ?? (string) $r['channel'],
				'source'     => (string) ( $r['utm_source'] ?: $r['referrer'] ),
				'medium'     => (string) $r['utm_medium'],
				'campaign'   => (string) $r['utm_campaign'],
				'term'       => (string) $r['utm_term'],
				'content'    => (string) $r['utm_content'],
				'device'     => self::DEVICES[ $r['device'] ?? '' ] ?? (string) $r['device'],
				'browser'    => (string) $r['browser'],
				'os'         => (string) $r['os'],
				'country'    => (string) $r['country'],
				'entry'      => (string) $r['entry_path'],
				'session'    => (string) $r['session'],
			);
		}
		return array( $out, $total );
	}

	/** Visitas únicas por entrada (columna en el listado de páginas del escritorio, como en 1.x). */
	public static function post_sessions( array $post_ids, int $days = 30 ): array {
		global $wpdb;
		$ids = array_filter( array_map( 'absint', $post_ids ) );
		if ( ! $ids ) {
			return array();
		}
		$from = wp_date( 'Y-m-d', time() - ( $days - 1 ) * DAY_IN_SECONDS );
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT post_id, COUNT(DISTINCT session) AS n FROM ' . Installer::t( 'hits' ) . ' WHERE day >= %s AND type = 1 AND post_id IN (' . implode( ',', $ids ) . ') GROUP BY post_id', $from ), ARRAY_A ); // phpcs:ignore
		return array_map( 'intval', array_column( $rows, 'n', 'post_id' ) );
	}
}
