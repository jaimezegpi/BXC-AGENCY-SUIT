<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/** Construye la instantánea (datos congelados) de un informe para un usuario. */
final class Builder {
	/** Definición congelable a partir de un registro (o de datos sin guardar, para vista previa). */
	public static function definition( array $rec ): array {
		return array(
			'report_id'   => (int) ( $rec['id'] ?? 0 ),
			'title'       => (string) ( $rec['title'] ?? '' ),
			'subtitle'    => (string) ( $rec['subtitle'] ?? '' ),
			'report_type' => isset( Module::TYPES[ $rec['report_type'] ?? '' ] ) ? $rec['report_type'] : 'custom',
			'template'    => isset( Templates::DESIGNS[ $rec['template'] ?? '' ] ) ? $rec['template'] : 'executive',
			'period'      => Period::sanitize( $rec['period'] ?? array() ),
			'sections'    => Sections::sanitize( $rec['sections'] ?? array() ),
			'branding'    => Sections::sanitize_branding( $rec['branding'] ?? array() ),
			'client_id'   => (int) ( $rec['client_id'] ?? 0 ),
			'campaign_id' => (int) ( $rec['campaign_id'] ?? 0 ),
		);
	}

	/** Volumen estimado (para decidir generación en segundo plano). */
	public static function weight( array $def ): int {
		$p    = Period::resolve( $def['period'], $def['campaign_id'] );
		$data = count( array_filter( $def['sections'], static fn( $s ) => 'data' === $s['type'] && empty( $s['hidden'] ) ) );
		$imgs = count( array_filter( $def['sections'], static fn( $s ) => 'image' === $s['type'] && empty( $s['hidden'] ) ) );
		return $data * max( 1, (int) ceil( $p['days'] / 31 ) ) + 2 * $imgs;
	}

	/** @return array{0:array,1:array} instantánea e imágenes (data-URI por asset_id) */
	public static function snapshot( array $def, int $user_id, ?int $version = null, bool $preview = false ): array {
		$campaign = null;
		$client   = $def['client_id'];
		if ( $def['campaign_id'] && bxc_core()->modules()->is_active( 'campaigns' ) ) {
			$c = \BXC\Campaigns\Module::type()->get( $def['campaign_id'] );
			if ( $c ) {
				$campaign = array( 'id' => (int) $c['id'], 'name' => $c['name'] );
				$client   = $client ?: (int) $c['client_id'];
			}
		}
		$cl     = $client ? bxc_core_service( 'clients' )->get( $client ) : null;
		$period = Period::resolve( $def['period'], $def['campaign_id'] );
		$ctx    = array(
			'client_id'   => $cl ? $client : 0,
			'campaign_id' => $campaign ? $campaign['id'] : 0,
			'from'        => $period['from'],
			'to'          => $period['to'],
			'prev_from'   => $period['prev_from'],
			'prev_to'     => $period['prev_to'],
			'days'        => $period['days'],
			'compare'     => (bool) $period['compare'],
			'user_id'     => $user_id,
		);
		$cache  = array();
		$images = array();
		$asof   = null;
		$secs   = array();
		foreach ( $def['sections'] as $s ) {
			if ( 'data' === $s['type'] && empty( $s['hidden'] ) ) {
				$cache[ $s['source'] ] ??= Sources::fetch( $s['source'], $ctx );
				$s['result']            = $cache[ $s['source'] ];
				if ( 'unavailable' !== $s['result']['status'] && ! empty( $s['result']['as_of'] ) && ( null === $asof || $s['result']['as_of'] < $asof ) ) {
					$asof = $s['result']['as_of'];
				}
			}
			if ( 'image' === $s['type'] && empty( $s['hidden'] ) && $s['asset_id'] && ! isset( $images[ $s['asset_id'] ] ) ) {
				$images[ $s['asset_id'] ] = Images::from_asset( $s['asset_id'], $user_id );
			}
			$secs[] = $s;
		}
		$branding         = $def['branding'];
		$branding['logo'] = Images::logo( $branding, $cl ? $client : 0, $user_id );
		if ( '' === $branding['agency_name'] ) {
			$branding['agency_name'] = (string) get_bloginfo( 'name' );
		}
		$u    = get_userdata( $user_id );
		$snap = array(
			'schema'       => 1,
			'preview'      => $preview,
			'report'       => array(
				'id'         => $def['report_id'],
				'title'      => $def['title'] ?: 'Informe',
				'subtitle'   => $def['subtitle'],
				'type'       => $def['report_type'],
				'type_label' => Module::TYPES[ $def['report_type'] ] ?? '',
				'template'   => $def['template'],
			),
			'design'       => Templates::design( $def['template'], $def['branding'] ),
			'branding'     => $branding,
			'client'       => $cl ? array( 'id' => $client, 'name' => $cl['trade_name'] ) : null,
			'campaign'     => $campaign,
			'period'       => $period,
			'generated_at' => gmdate( 'c' ),
			'generated_by' => $u ? $u->display_name : '',
			'version'      => $version,
			'data_as_of'   => $asof,
			'sections'     => $secs,
		);
		return array( $snap, $images );
	}

	/** Instantánea sin imágenes para guardar en base de datos (las imágenes ya están en HTML/PDF). */
	public static function storable( array $snap ): array {
		$snap['branding']['logo'] = ! empty( $snap['branding']['logo'] );
		return $snap;
	}
}
