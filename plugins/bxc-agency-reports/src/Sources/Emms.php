<?php
namespace BXC\Reports\Sources;

use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

final class Emms extends Marketing {
	protected static function type(): \BXC\Core\Records\RecordType {
		return \BXC\Emms\Module::type();
	}

	public static function datasets(): array {
		return array(
			'emms.summary' => array(
				'module'      => 'emms',
				'label'       => 'Email marketing',
				'description' => 'Emailings preparados y enviados; tráfico atribuido por UTM. Aperturas y clics no disponibles.',
				'cap'         => 'bxc_emms_view',
				'indicators'  => array( 'total' => 'Emailings', 'sent' => 'Enviados en el período', 'opens' => 'Aperturas', 'clicks' => 'Clics', 'sessions' => 'Sesiones atribuidas' ),
				'displays'    => array( 'kpis', 'table' ),
				'fetch'       => array( self::class, 'fetch' ),
			),
		);
	}

	public static function fetch( array $ctx ): array {
		$recs = array_values( array_filter( self::records( $ctx ), static fn( $e ) => 'archived' !== $e['status'] || self::in_period( $e['send_date'], $ctx ) ) );
		$sent = array_filter( $recs, static fn( $e ) => in_array( $e['status'], array( 'sent', 'scheduled' ), true ) && self::in_period( $e['send_date'], $ctx ) );
		$st   = \BXC\Emms\Module::STATUSES;
		$na   = 'La suite no envía correos: conecte la plataforma de envío para medir aperturas y clics.';
		return array(
			'status' => 'partial',
			'note'   => $na,
			'as_of'  => gmdate( 'c' ),
			'kpis'   => array(
				S::kpi( 'total', 'Emailings', count( $recs ) ),
				S::kpi( 'sent', 'Enviados en el período', count( $sent ) ),
				S::kpi( 'opens', 'Aperturas', null, 'int', null, 'unavailable', $na ),
				S::kpi( 'clicks', 'Clics', null, 'int', null, 'unavailable', $na ),
				self::attributed_kpi( $recs, $ctx, 'Sesiones atribuidas' ),
			),
			'table'  => array(
				'columns' => array(
					array( 'key' => 'name', 'label' => 'Emailing' ),
					array( 'key' => 'subject', 'label' => 'Asunto' ),
					array( 'key' => 'status', 'label' => 'Estado' ),
					array( 'key' => 'send_date', 'label' => 'Envío', 'format' => 'date' ),
				),
				'rows'    => array_map( static fn( $e ) => array( 'name' => $e['name'], 'subject' => $e['subject'], 'status' => $st[ $e['status'] ] ?? $e['status'], 'send_date' => $e['send_date'] ), array_slice( $recs, 0, 30 ) ),
			),
		);
	}
}
