<?php
namespace BXC\Core\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Registro de servicios con contratos. Un servicio no puede sobrescribirse
 * salvo que su propietario lo haya marcado como reemplazable y el nuevo
 * proveedor cumpla el mismo contrato (interfaz).
 */
final class Container {
	/** @var array<string,array{factory:callable,instance:mixed,owner:string,contract:?string,replaceable:bool}> */
	private array $services = array();

	public function set( string $id, callable $factory, string $owner = 'core', ?string $contract = null, bool $replaceable = false ): void {
		if ( isset( $this->services[ $id ] ) ) {
			$current = $this->services[ $id ];
			if ( ! $current['replaceable'] || ( $current['contract'] && $current['contract'] !== $contract ) ) {
				throw new \RuntimeException( sprintf( 'El servicio "%s" ya está registrado por "%s" y no puede sobrescribirse.', $id, $current['owner'] ) );
			}
		}
		$this->services[ $id ] = array(
			'factory'     => $factory,
			'instance'    => null,
			'owner'       => $owner,
			'contract'    => $contract,
			'replaceable' => $replaceable,
		);
	}

	public function has( string $id ): bool {
		return isset( $this->services[ $id ] );
	}

	public function get( string $id ): mixed {
		if ( ! isset( $this->services[ $id ] ) ) {
			throw new \OutOfBoundsException( sprintf( 'Servicio "%s" no registrado.', $id ) );
		}
		if ( null === $this->services[ $id ]['instance'] ) {
			$instance = ( $this->services[ $id ]['factory'] )( $this );
			$contract = $this->services[ $id ]['contract'];
			if ( $contract && ! ( $instance instanceof $contract ) ) {
				throw new \UnexpectedValueException( sprintf( 'El servicio "%s" no cumple el contrato %s.', $id, $contract ) );
			}
			$this->services[ $id ]['instance'] = $instance;
		}
		return $this->services[ $id ]['instance'];
	}

	/** @return array<string,array{owner:string,contract:?string}> */
	public function describe(): array {
		$out = array();
		foreach ( $this->services as $id => $s ) {
			$out[ $id ] = array( 'owner' => $s['owner'], 'contract' => $s['contract'] );
		}
		return $out;
	}
}
