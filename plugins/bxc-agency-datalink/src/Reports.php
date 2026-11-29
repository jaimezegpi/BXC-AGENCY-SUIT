<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/** Consultas de datos para la API firmada. */
final class Reports {
	public const MAX_DAYS = 400;

	/** @return array{0:string,1:string}|\WP_Error */
	public static function range( ?string $from, ?string $to ): array|\WP_Error {
		$to   = $to ?: current_time( 'Y-m-d' );
		$from = $from ?: gmdate( 'Y-m-d', strtotime( $to . ' -29 days' ) );
		foreach ( array( $from, $to ) as $d ) {
			if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $d ) || ! strtotime( $d ) ) {
				return new \WP_Error( 'bxc_dl_range', 'Fechas no válidas (AAAA-MM-DD).', array( 'status' => 400 ) );
			}
		}
		if ( $from > $to || ( strtotime( $to ) - strtotime( $from ) ) / DAY_IN_SECONDS > self::MAX_DAYS ) {
			return new \WP_Error( 'bxc_dl_range', 'Rango no válido (máximo ' . self::MAX_DAYS . ' días).', array( 'status' => 400 ) );
		}
		return array( $from, $to );
	}

	public static function ping(): array {
		global $wpdb;
		return array(
			'site_id'        => Keys::site_id(),
			'name'           => get_bloginfo( 'name' ),
			'home'           => home_url( '/' ),
			'wp_version'     => get_bloginfo( 'version' ),
			'php_version'    => PHP_VERSION,
			'plugin_version' => BXC_DATALINK_VERSION,
			'api'            => BXC_DATALINK_API,
			'timezone'       => wp_timezone_string(),
			'today'          => current_time( 'Y-m-d' ),
			'server_time'    => gmdate( 'c' ),
			'collect'        => array( 'traffic' => (bool) Settings::get( 'traffic' ), 'forms' => (bool) Settings::get( 'forms' ), 'activity' => (bool) Settings::get( 'activity' ) ),
			'cf7_active'     => Forms::active(),
			'retention'      => array( 'forms' => (int) Settings::get( 'retention_forms' ), 'activity' => (int) Settings::get( 'retention_activity' ), 'traffic' => (int) Settings::get( 'retention_traffic' ) ),
			'counts'         => array(
				'forms'    => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'forms' ) ), // phpcs:ignore
				'activity' => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'activity' ) ), // phpcs:ignore
				'days'     => (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . Installer::t( 'daily' ) ), // phpcs:ignore
			),
		);
	}

	/** Tráfico diario detallado (para caché del visor). Páginas: top 50 por día. */
	public static function traffic( string $from, string $to ): array {
		global $wpdb;
		$daily = $wpdb->get_results( $wpdb->prepare( 'SELECT day, pageviews, visitors, sessions FROM ' . Installer::t( 'daily' ) . ' WHERE day BETWEEN %s AND %s ORDER BY day', $from, $to ), ARRAY_A ); // phpcs:ignore
		// Top 50 por día (compatible con MySQL 5.7: sin funciones de ventana).
		$pages = array();
		$count = array();
		foreach ( (array) $wpdb->get_results( $wpdb->prepare( 'SELECT day, path, title, views FROM ' . Installer::t( 'pages' ) . ' WHERE day BETWEEN %s AND %s ORDER BY day, views DESC, path', $from, $to ), ARRAY_A ) as $p ) { // phpcs:ignore
			$count[ $p['day'] ] = ( $count[ $p['day'] ] ?? 0 ) + 1;
			if ( $count[ $p['day'] ] <= 50 ) {
				$pages[] = $p;
			}
		}
		$refs  = $wpdb->get_results( $wpdb->prepare( 'SELECT day, host, sessions FROM ' . Installer::t( 'referrers' ) . ' WHERE day BETWEEN %s AND %s ORDER BY day, sessions DESC', $from, $to ), ARRAY_A ); // phpcs:ignore
		$camps = $wpdb->get_results( $wpdb->prepare( 'SELECT day, source, medium, campaign, sessions FROM ' . Installer::t( 'campaigns' ) . ' WHERE day BETWEEN %s AND %s ORDER BY day, sessions DESC', $from, $to ), ARRAY_A ); // phpcs:ignore
		$int   = static fn( array $rows, array $keys ) => array_map( static function ( $r ) use ( $keys ) { foreach ( $keys as $k ) { $r[ $k ] = (int) $r[ $k ]; } return $r; }, $rows ?: array() );
		return array(
			'from'      => $from,
			'to'        => $to,
			'daily'     => $int( $daily, array( 'pageviews', 'visitors', 'sessions' ) ),
			'pages'     => $int( $pages, array( 'views' ) ),
			'referrers' => $int( $refs, array( 'sessions' ) ),
			'campaigns' => $int( $camps, array( 'sessions' ) ),
		);
	}

	/** Registros incrementales por id (detección de duplicados en el visor). */
	public static function forms( int $since_id, int $limit ): array {
		global $wpdb;
		$t      = Installer::t( 'forms' );
		$limit  = max( 1, min( 500, $limit ) );
		$rows   = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE id > %d ORDER BY id ASC LIMIT %d", $since_id, $limit ), ARRAY_A ); // phpcs:ignore
		$latest = array_map( 'intval', $wpdb->get_col( $wpdb->prepare( "SELECT id FROM $t ORDER BY id DESC LIMIT %d", Forms::EXTRA_KEEP ) ) ); // phpcs:ignore
		$items  = array_map( static fn( $r ) => Forms::row( $r, in_array( (int) $r['id'], $latest, true ) ), $rows ?: array() );
		$extra  = array();
		// Los 10 más recientes siempre con su información adicional (aunque ya se hubieran sincronizado).
		foreach ( $latest ? $wpdb->get_results( "SELECT * FROM $t WHERE id IN (" . implode( ',', $latest ) . ')', ARRAY_A ) : array() as $r ) { // phpcs:ignore
			$extra[] = Forms::row( $r, true );
		}
		return array(
			'items'     => $items,
			'latest'    => $extra,
			'has_more'  => count( $items ) === $limit,
			'last_id'   => $items ? end( $items )['id'] : $since_id,
			'total'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $t" ), // phpcs:ignore
		);
	}

	public static function activity( int $since_id, int $limit ): array {
		global $wpdb;
		$t     = Installer::t( 'activity' );
		$limit = max( 1, min( 500, $limit ) );
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE id > %d ORDER BY id ASC LIMIT %d", $since_id, $limit ), ARRAY_A ); // phpcs:ignore
		$items = array_map( array( Activity::class, 'row' ), $rows ?: array() );
		return array( 'items' => $items, 'has_more' => count( $items ) === $limit, 'last_id' => $items ? end( $items )['id'] : $since_id );
	}

	/** Informe agregado del período (consulta directa de terceros autorizados). */
	public static function report( string $from, string $to ): array {
		global $wpdb;
		$tr = self::traffic( $from, $to );
		$sum = static fn( array $rows, string $k ) => array_sum( array_column( $rows, $k ) );
		$top = static function ( array $rows, string $key, string $val, int $n = 10 ) {
			$acc = array();
			foreach ( $rows as $r ) {
				$acc[ $r[ $key ] ] = ( $acc[ $r[ $key ] ] ?? 0 ) + (int) $r[ $val ];
			}
			arsort( $acc );
			return array_map( static fn( $k, $v ) => array( 'key' => (string) $k, 'value' => $v ), array_keys( array_slice( $acc, 0, $n, true ) ), array_slice( $acc, 0, $n, true ) );
		};
		$f  = Installer::t( 'forms' );
		$fa = $wpdb->prepare( 'created_at BETWEEN %s AND %s', $from . ' 00:00:00', $to . ' 23:59:59' );
		$q  = static fn( string $col ) => $wpdb->get_results( "SELECT $col AS k, COUNT(*) AS v FROM $f WHERE $fa GROUP BY $col ORDER BY v DESC LIMIT 20", ARRAY_A ); // phpcs:ignore
		$a  = Installer::t( 'activity' );
		$aa = $wpdb->prepare( 'created_at BETWEEN %s AND %s', $from . ' 00:00:00', $to . ' 23:59:59' );
		return array(
			'from'     => $from,
			'to'       => $to,
			'traffic'  => array(
				'pageviews' => $sum( $tr['daily'], 'pageviews' ),
				'visitors'  => $sum( $tr['daily'], 'visitors' ),
				'sessions'  => $sum( $tr['daily'], 'sessions' ),
				'daily'     => $tr['daily'],
				'pages'     => $top( $tr['pages'], 'path', 'views' ),
				'referrers' => $top( $tr['referrers'], 'host', 'sessions' ),
				'campaigns' => $top( $tr['campaigns'], 'campaign', 'sessions' ),
			),
			'forms'    => array(
				'total'       => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $f WHERE $fa" ), // phpcs:ignore
				'by_form'     => $q( 'form_title' ),
				'by_campaign' => $q( 'utm_campaign' ),
				'by_referrer' => $q( 'referrer' ),
				'by_day'      => $wpdb->get_results( "SELECT DATE(created_at) AS k, COUNT(*) AS v FROM $f WHERE $fa GROUP BY DATE(created_at) ORDER BY k", ARRAY_A ), // phpcs:ignore
				'latest'      => self::forms( 0, 1 )['latest'],
			),
			'activity' => array(
				'logins'      => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $a WHERE $aa AND action = 'login'" ), // phpcs:ignore
				'admins'      => $wpdb->get_col( "SELECT DISTINCT user_login FROM $a WHERE $aa AND user_login <> '' ORDER BY user_login" ), // phpcs:ignore
				'changes'     => (int) $wpdb->get_var( "SELECT COUNT(*) FROM $a WHERE $aa AND action NOT IN ('login','logout','admin_access','login_failed')" ), // phpcs:ignore
				'recent'      => array_map( array( Activity::class, 'row' ), $wpdb->get_results( "SELECT * FROM $a WHERE $aa ORDER BY id DESC LIMIT 20", ARRAY_A ) ?: array() ), // phpcs:ignore
			),
		);
	}
}
