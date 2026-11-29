<?php
namespace BXC\Campaigns;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * Servicio público de CAMPAIGNS para otros módulos: bxc_core_service( 'campaigns.service' ).
 */
final class Service {
	public function __construct( private RecordType $type ) {}

	public function get( int $id ): ?array {
		return $this->type->get( $id );
	}

	public function exists( int $id ): bool {
		return $this->type->exists( $id );
	}

	/** Parámetros UTM por defecto de la campaña (para heredar; cada módulo puede sobrescribirlos). */
	public function utm_defaults( int $id ): array {
		$c = $this->type->get( $id );
		if ( ! $c ) {
			return array();
		}
		$d = (array) $c['utm_defaults'];
		if ( empty( $d['utm_campaign'] ) ) {
			$d['utm_campaign'] = \BXC\Core\Url\UrlEngine::normalize_value( $c['name'] );
		}
		return $d;
	}

	/** Asocia un registro de otro módulo a la campaña (no duplica). */
	public function attach( int $campaign_id, string $module, int $record_id, string $type = 'related' ): int|\WP_Error {
		if ( ! $this->type->exists( $campaign_id ) ) {
			return new \WP_Error( 'bxc_not_found', 'Campaña no encontrada.', array( 'status' => 404 ) );
		}
		return bxc_core_service( 'relations' )->relate( $module, $record_id, Module::ID, $campaign_id, $type );
	}
}
