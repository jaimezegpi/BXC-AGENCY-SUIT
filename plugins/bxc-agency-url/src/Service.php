<?php
namespace BXC\Url;

use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/** Servicio de URL para otros módulos: bxc_core_service( 'url.service' ). */
final class Service {
	public function __construct( private RecordType $type ) {}

	public function get( int $id ): ?array {
		return $this->type->get( $id );
	}

	/** URL final de un registro (p.ej. para usarla como destino de un QR). */
	public function final_url( int $id ): string {
		$r = $this->type->get( $id );
		return $r ? (string) $r['final_url'] : '';
	}

	/** Verifica el destino y guarda el resultado en el registro. */
	public function check( int $id ): array|\WP_Error {
		$r = $this->type->get( $id );
		if ( ! $r ) {
			return new \WP_Error( 'bxc_not_found', 'URL no encontrada.', array( 'status' => 404 ) );
		}
		$res = bxc_core_service( 'utm' )->check( (string) $r['final_url'] );
		$this->type->update(
			$id,
			array(
				'check_state'   => $res['state'],
				'check_message' => mb_substr( (string) $res['message'], 0, 300 ),
				'check_hops'    => array_slice( (array) $res['hops'], 0, 6 ),
				'checked_at'    => gmdate( 'c' ),
			)
		);
		bxc_core_service( 'audit' )->log( Module::ID, 'checked', sprintf( 'Verificación: %s — %s', Module::STATES[ $res['state'] ] ?? $res['state'], $res['message'] ), 'bxc_url', $id );
		bxc_core_service( 'events' )->emit( 'url.checked', array( 'id' => $id, 'state' => $res['state'] ) );
		return $res;
	}
}
