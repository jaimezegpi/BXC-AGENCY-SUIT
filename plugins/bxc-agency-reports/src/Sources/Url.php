<?php
namespace BXC\Reports\Sources;

use BXC\Core\Url\UrlEngine;
use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

final class Url extends Marketing {
	protected static function type(): \BXC\Core\Records\RecordType {
		return \BXC\Url\Module::type();
	}

	public static function datasets(): array {
		return array(
			'url.summary' => array(
				'module'      => 'url',
				'label'       => 'Enlaces de campaña',
				'description' => 'URLs con UTM, estado de verificación y tráfico atribuido. Clics no disponibles (sin acortador).',
				'cap'         => 'bxc_url_view',
				'indicators'  => array( 'total' => 'Enlaces', 'ok' => 'Verificados', 'errors' => 'Con error', 'clicks' => 'Clics', 'sessions' => 'Sesiones atribuidas' ),
				'displays'    => array( 'kpis', 'table' ),
				'fetch'       => array( self::class, 'fetch' ),
			),
		);
	}

	public static function fetch( array $ctx ): array {
		$recs   = array_values( array_filter( self::records( $ctx ), static fn( $u ) => 'archived' !== $u['status'] ) );
		$ok     = count( array_filter( $recs, static fn( $u ) => UrlEngine::STATE_REACHABLE === $u['check_state'] ) );
		$err    = count( array_filter( $recs, static fn( $u ) => in_array( $u['check_state'], array( UrlEngine::STATE_ERROR, UrlEngine::STATE_INVALID ), true ) ) );
		$labels = array( 'reachable' => 'Accesible', 'error' => 'Error', 'invalid' => 'No válida', 'unverifiable' => 'No verificable', 'unchecked' => 'Sin verificar' );
		$na     = 'Las URL no pasan por un acortador: los clics no se registran. Se informan las visitas con sus UTM.';
		return array(
			'status' => 'partial',
			'note'   => $na,
			'as_of'  => gmdate( 'c' ),
			'kpis'   => array(
				S::kpi( 'total', 'Enlaces', count( $recs ) ),
				S::kpi( 'ok', 'Verificados', $ok ),
				S::kpi( 'errors', 'Con error', $err, 'int', null, 'real', '', true ),
				S::kpi( 'clicks', 'Clics', null, 'int', null, 'unavailable', $na ),
				self::attributed_kpi( $recs, $ctx, 'Sesiones atribuidas' ),
			),
			'table'  => array(
				'columns' => array(
					array( 'key' => 'name', 'label' => 'Enlace' ),
					array( 'key' => 'url', 'label' => 'URL final', 'format' => 'url' ),
					array( 'key' => 'state', 'label' => 'Verificación' ),
				),
				'rows'    => array_map( static fn( $u ) => array( 'name' => $u['name'], 'url' => $u['final_url'] ?: $u['original_url'], 'state' => $labels[ $u['check_state'] ] ?? $u['check_state'], '_flag' => in_array( $u['check_state'], array( 'error', 'invalid' ), true ) ? 'critical' : '' ), array_slice( $recs, 0, 30 ) ),
			),
		);
	}
}
