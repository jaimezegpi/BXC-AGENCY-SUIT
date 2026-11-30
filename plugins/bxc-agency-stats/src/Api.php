<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Servicio público para otros módulos: bxc_core_service( 'stats.query' ).
 *
 *   $api = bxc_core_service( 'stats.query' );
 *   $api->overview( [ 'preset' => 'last_30', 'filters' => [ 'utm_campaign' => 'verano' ] ] );
 *   $api->breakdown( [ 'preset' => 'prev_month' ], 'channel', 10 );
 *   $api->track( 'cotizacion_enviada', [ 'label' => 'Plan Pro', 'value' => 49000 ] ); // evento de servidor
 *
 * También: do_action( 'bxc_stats_track', 'clave', [ 'label' => '', 'value' => 0 ] ).
 */
final class Api {
	public function overview( array $query ): array {
		return Query::overview( Query::normalize( $query ) );
	}

	public function timeseries( array $query, string $interval = 'day' ): array {
		return Query::timeseries( Query::normalize( $query ), $interval );
	}

	public function breakdown( array $query, string $dim, int $limit = 10 ): array {
		return Query::breakdown( Query::normalize( $query ), $dim, $limit );
	}

	/** Secciones de informe (ver ReportBuilder::SECTIONS). */
	public function report( array $query, array $sections = array() ): array {
		return ReportBuilder::build( Query::normalize( $query ), $sections );
	}

	/** Evento desde el servidor, atribuido a la sesión del visitante actual cuando es posible. */
	public function track( string $key, array $opts = array() ): bool {
		return Ingest::server_event( $key, $opts );
	}

	/** Sesiones únicas por entrada (últimos N días). @return array<int,int> */
	public function post_sessions( array $post_ids, int $days = 30 ): array {
		return Query::post_sessions( $post_ids, $days );
	}
}
