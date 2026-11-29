<?php
namespace BXC\Reports\Sources;

use BXC\Reports\Sources as S;

defined( 'ABSPATH' ) || exit;

/** CAMPAIGNS: ficha de la campaña y campañas del cliente. Solo lectura. */
final class Campaigns {
	public static function datasets(): array {
		return array(
			'campaigns.overview' => array(
				'module'      => 'campaigns',
				'label'       => 'Resumen de la campaña',
				'description' => 'Estado, fechas, presupuesto y recursos asociados por módulo.',
				'cap'         => 'bxc_campaigns_view',
				'needs'       => 'campaign',
				'indicators'  => array( 'status' => 'Estado', 'duration' => 'Duración', 'budget' => 'Presupuesto', 'resources' => 'Recursos asociados' ),
				'displays'    => array( 'kpis', 'table' ),
				'fetch'       => array( self::class, 'overview' ),
			),
			'campaigns.list'     => array(
				'module'      => 'campaigns',
				'label'       => 'Campañas del período',
				'description' => 'Campañas vigentes en el período (del cliente, o de toda la agencia), con estado y recursos.',
				'cap'         => 'bxc_campaigns_view',
				'indicators'  => array( 'total' => 'Campañas en el período', 'active' => 'Activas', 'finished' => 'Finalizadas' ),
				'displays'    => array( 'kpis', 'table' ),
				'fetch'       => array( self::class, 'list' ),
			),
		);
	}

	public static function overview( array $ctx ): array {
		$c = \BXC\Campaigns\Module::type()->get( (int) $ctx['campaign_id'] );
		if ( ! $c ) {
			return S::unavailable( 'La campaña ya no existe.' );
		}
		$reg    = bxc_core()->modules();
		$counts = bxc_core_service( 'relations' )->count_by_module( 'campaigns', (int) $c['id'] );
		$rows   = array();
		foreach ( $counts as $mod => $n ) {
			if ( 'clients' === $mod || 'reports' === $mod || ! $reg->is_active( $mod ) ) {
				continue;
			}
			$rows[] = array( 'module' => $reg->get( $mod )->name, 'count' => (int) $n );
		}
		usort( $rows, static fn( $a, $b ) => $b['count'] <=> $a['count'] );
		$days   = ( $c['start_date'] && $c['end_date'] ) ? (int) round( ( strtotime( $c['end_date'] ) - strtotime( $c['start_date'] ) ) / DAY_IN_SECONDS ) + 1 : null;
		$status = \BXC\Campaigns\Module::type()->statuses[ $c['status'] ] ?? $c['status'];
		$budget = is_numeric( $c['budget'] ) && (float) $c['budget'] > 0 ? (float) $c['budget'] : null;
		return array(
			'as_of' => gmdate( 'c' ),
			'kpis'  => array(
				S::kpi( 'status', 'Estado', $status, 'text' ),
				S::kpi( 'duration', 'Duración', $days, 'days', null, null === $days ? 'unavailable' : 'real', null === $days ? 'Sin fechas de inicio y fin.' : '' ),
				S::kpi( 'budget', 'Presupuesto', $budget, 'money:' . ( $c['currency'] ?: 'CLP' ), null, null === $budget ? 'unavailable' : 'real', null === $budget ? 'Sin presupuesto registrado.' : '' ),
				S::kpi( 'resources', 'Recursos asociados', array_sum( array_column( $rows, 'count' ) ) ),
			),
			'table' => array(
				'columns' => array( array( 'key' => 'module', 'label' => 'Módulo' ), array( 'key' => 'count', 'label' => 'Recursos', 'align' => 'right', 'format' => 'int' ) ),
				'rows'    => $rows,
			),
			'notes' => array_values( array_filter( array( $c['objectives'] ? 'Objetivos: ' . wp_strip_all_tags( (string) $c['objectives'] ) : '' ) ) ),
		);
	}

	public static function list( array $ctx ): array {
		$client = (int) $ctx['client_id'];
		if ( ! $client && ! empty( $ctx['campaign_id'] ) ) {
			$client = (int) ( \BXC\Campaigns\Module::type()->get( (int) $ctx['campaign_id'] )['client_id'] ?? 0 );
		}
		[ $items ] = \BXC\Campaigns\Module::type()->query( array_filter( array( 'client_id' => $client ) ) + array( 'include_archived' => true ), 200, 0 );
		$st        = \BXC\Campaigns\Module::type()->statuses;
		$rows      = array();
		$k         = array( 'total' => 0, 'active' => 0, 'finished' => 0 );
		foreach ( $items as $c ) {
			// Vigente en el período: se solapa con [from, to]; sin fechas = se incluye si no está archivada.
			$start = $c['start_date'] ?: '0000-00-00';
			$end   = $c['end_date'] ?: '9999-12-31';
			if ( $start > $ctx['to'] || $end < $ctx['from'] || ( 'archived' === $c['status'] && ! $c['start_date'] ) ) {
				continue;
			}
			++$k['total'];
			$k['active']   += 'active' === $c['status'] ? 1 : 0;
			$k['finished'] += 'finished' === $c['status'] ? 1 : 0;
			$res            = bxc_core_service( 'relations' )->count_by_module( 'campaigns', (int) $c['id'] );
			unset( $res['clients'], $res['reports'] );
			$rows[] = array( 'name' => $c['name'], 'status' => $st[ $c['status'] ] ?? $c['status'], 'start' => $c['start_date'], 'end' => $c['end_date'], 'resources' => array_sum( $res ) );
		}
		return array(
			'as_of' => gmdate( 'c' ),
			'kpis'  => array( S::kpi( 'total', 'Campañas en el período', $k['total'] ), S::kpi( 'active', 'Activas', $k['active'] ), S::kpi( 'finished', 'Finalizadas', $k['finished'] ) ),
			'table' => array(
				'columns' => array(
					array( 'key' => 'name', 'label' => 'Campaña' ),
					array( 'key' => 'status', 'label' => 'Estado' ),
					array( 'key' => 'start', 'label' => 'Inicio', 'format' => 'date' ),
					array( 'key' => 'end', 'label' => 'Fin', 'format' => 'date' ),
					array( 'key' => 'resources', 'label' => 'Recursos', 'align' => 'right', 'format' => 'int' ),
				),
				'rows'    => $rows,
			),
		);
	}
}
