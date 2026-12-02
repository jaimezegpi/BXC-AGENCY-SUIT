<?php
namespace BXC\Core\Modules;

defined( 'ABSPATH' ) || exit;

/**
 * Declaración inmutable de un módulo de la suite.
 */
final class Module {
	public const STATUS_ACTIVE       = 'active';
	public const STATUS_INCOMPATIBLE = 'incompatible';
	public const STATUS_ERROR        = 'error';
	public const STATUS_MISSING_DEP  = 'missing_dependency';

	public string $status = self::STATUS_ACTIVE;
	public string $status_message = '';

	/**
	 * @param array<string,string>   $capabilities cap => etiqueta
	 * @param array<string,array>    $services     id => [factory callable, contract ?string]
	 * @param array<string,string>   $assets       script, style, lib, lib_style (URLs), version
	 */
	public function __construct(
		public readonly string $id,
		public readonly string $name,
		public readonly string $version,
		public readonly string $requires_core,
		public readonly string $description,
		public readonly string $icon,
		public readonly string $route,
		public readonly string $group,
		public readonly array $capabilities,
		public readonly array $services,
		public readonly array $assets,
		public readonly int $order,
		/** @var callable|null */
		public readonly mixed $summary,
		/** @var callable|null */
		public readonly mixed $resolver,
		public readonly string $access_cap,
		/** @var string[] Módulos requeridos (ids). */
		public readonly array $requires_modules = array(),
		/** @var callable|null Atiende /{base}/p/{id}/{token}[/{variant}]: fn( string $token, string $variant ): bool */
		public readonly mixed $public = null,
	) {}

	/** @param array<string,mixed> $a */
	public static function from_array( array $a ): self {
		$id = sanitize_key( (string) ( $a['id'] ?? '' ) );
		if ( '' === $id ) {
			throw new \InvalidArgumentException( 'El módulo debe declarar un identificador.' );
		}
		foreach ( array( 'name', 'version', 'requires_core' ) as $required ) {
			if ( empty( $a[ $required ] ) ) {
				throw new \InvalidArgumentException( sprintf( 'El módulo "%s" debe declarar "%s".', $id, $required ) );
			}
		}
		$caps = array();
		foreach ( (array) ( $a['capabilities'] ?? array() ) as $cap => $label ) {
			$cap = sanitize_key( (string) $cap );
			if ( 0 !== strpos( $cap, 'bxc_' ) ) {
				throw new \InvalidArgumentException( sprintf( 'La capacidad "%s" del módulo "%s" debe comenzar por "bxc_".', $cap, $id ) );
			}
			$caps[ $cap ] = (string) $label;
		}
		$access_cap = isset( $a['access_cap'] ) ? sanitize_key( (string) $a['access_cap'] ) : ( array_key_first( $caps ) ?? 'bxc_access_suite' );

		return new self(
			$id,
			(string) $a['name'],
			(string) $a['version'],
			(string) $a['requires_core'],
			(string) ( $a['description'] ?? '' ),
			sanitize_key( (string) ( $a['icon'] ?? 'grid' ) ),
			sanitize_title( (string) ( $a['route'] ?? $id ) ),
			sanitize_key( (string) ( $a['group'] ?? 'marketing' ) ),
			$caps,
			(array) ( $a['services'] ?? array() ),
			array_map( 'strval', (array) ( $a['assets'] ?? array() ) ),
			(int) ( $a['order'] ?? 50 ),
			isset( $a['summary'] ) && is_callable( $a['summary'] ) ? $a['summary'] : null,
			isset( $a['resolver'] ) && is_callable( $a['resolver'] ) ? $a['resolver'] : null,
			$access_cap,
			array_values( array_map( 'sanitize_key', (array) ( $a['requires_modules'] ?? array() ) ) ),
			isset( $a['public'] ) && is_callable( $a['public'] ) ? $a['public'] : null,
		);
	}

	/** @return array<string,mixed> Representación pública (sin callables). */
	public function to_array(): array {
		return array(
			'id'            => $this->id,
			'name'          => $this->name,
			'version'       => $this->version,
			'requires_core' => $this->requires_core,
			'description'   => $this->description,
			'icon'          => $this->icon,
			'route'         => $this->route,
			'group'         => $this->group,
			'capabilities'  => array_keys( $this->capabilities ),
			'services'      => array_keys( $this->services ),
			'requires_modules' => $this->requires_modules,
			'status'        => $this->status,
			'status_message'=> $this->status_message,
			'order'         => $this->order,
		);
	}
}
