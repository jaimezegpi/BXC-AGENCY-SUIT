<?php
namespace BXC\Reports\Sources;

use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

final class Qr extends Marketing {
	protected static function type(): \BXC\Core\Records\RecordType {
		return \BXC\Qr\Module::type();
	}

	public static function datasets(): array {
		return array(
			'qr.summary' => array(
				'module'      => 'qr',
				'label'       => 'Códigos QR',
				'description' => 'Códigos generados por tipo y tráfico atribuido por UTM. Escaneos no disponibles (QR estáticos).',
				'cap'         => 'bxc_qr_view',
				'indicators'  => array( 'total' => 'Códigos QR', 'new' => 'Creados en el período', 'scans' => 'Escaneos', 'sessions' => 'Sesiones atribuidas' ),
				'displays'    => array( 'kpis', 'chart', 'table' ),
				'fetch'       => array( self::class, 'fetch' ),
			),
		);
	}

	public static function fetch( array $ctx ): array {
		$recs  = array_values( array_filter( self::records( $ctx ), static fn( $q ) => 'archived' !== $q['status'] ) );
		$new   = array_filter( $recs, static fn( $q ) => self::in_period( substr( (string) $q['created_at'], 0, 10 ), $ctx ) );
		$by    = array();
		foreach ( $recs as $q ) {
			$l        = $q['content_label'] ?? $q['content_type'];
			$by[ $l ] = ( $by[ $l ] ?? 0 ) + 1;
		}
		arsort( $by );
		$na = 'Los QR son estáticos (sin redirección): los escaneos no se registran. Se informan las visitas con sus UTM.';
		return array(
			'status' => 'partial',
			'note'   => $na,
			'as_of'  => gmdate( 'c' ),
			'kpis'   => array(
				S::kpi( 'total', 'Códigos QR', count( $recs ) ),
				S::kpi( 'new', 'Creados en el período', count( $new ) ),
				S::kpi( 'scans', 'Escaneos', null, 'int', null, 'unavailable', $na ),
				self::attributed_kpi( $recs, $ctx, 'Sesiones atribuidas' ),
			),
			'chart'  => $by ? array( 'type' => 'bars', 'title' => 'Códigos por tipo de contenido', 'labels' => array_keys( $by ), 'series' => array( array( 'name' => 'Códigos', 'values' => array_values( $by ) ) ) ) : null,
			'table'  => array(
				'columns' => array(
					array( 'key' => 'name', 'label' => 'Código' ),
					array( 'key' => 'type', 'label' => 'Tipo' ),
					array( 'key' => 'destination', 'label' => 'Destino', 'format' => 'url' ),
				),
				'rows'    => array_map( static fn( $q ) => array( 'name' => $q['name'], 'type' => $q['content_label'] ?? $q['content_type'], 'destination' => (string) ( $q['final_url'] ?: $q['destination'] ) ), array_slice( $recs, 0, 30 ) ),
			),
		);
	}
}
