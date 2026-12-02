<?php
namespace BXC\Core\Modules;

use BXC\Core\Audit\ErrorLog;
use BXC\Core\Security\Capabilities;
use BXC\Core\Support\Container;

defined( 'ABSPATH' ) || exit;

/**
 * Registro explícito y descubrimiento de módulos activos.
 *
 * Los módulos se registran en el hook `bxc_core_register_modules`:
 *   add_action( 'bxc_core_register_modules', fn( $registry ) => $registry->register( [...] ) );
 */
final class ModuleRegistry {
	/** @var array<string,Module> */
	private array $modules = array();
	/** @var array<int,array{id:string,error:string}> */
	private array $errors = array();
	private bool $locked = false;

	/** Grupos de navegación del dashboard. */
	public const GROUPS = array(
		'marketing'  => 'Marketing y generación',
		'management' => 'Gestión y productividad',
		'monitoring' => 'Monitoreo y analítica',
	);

	/** Módulos retirados de la suite (1.5.0): si su plugin sigue activo, no se cargan. */
	public const RETIRED = array( 'campaigns' => 'CAMPAIGNS', 'tasks' => 'TASKS', 'assets' => 'ASSETS' );

	public function __construct( private Container $container ) {}

	/** @param array<string,mixed> $declaration */
	public function register( array $declaration ): bool {
		try {
			if ( $this->locked ) {
				throw new \LogicException( 'El registro de módulos ya está cerrado. Registre en el hook bxc_core_register_modules.' );
			}
			$module = Module::from_array( $declaration );
			if ( isset( $this->modules[ $module->id ] ) || 'core' === $module->id ) {
				throw new \LogicException( sprintf( 'Identificador de módulo duplicado: "%s".', $module->id ) );
			}
			foreach ( $this->modules as $other ) {
				if ( $other->route === $module->route ) {
					throw new \LogicException( sprintf( 'La ruta "%s" ya está usada por "%s".', $module->route, $other->id ) );
				}
			}

			if ( isset( self::RETIRED[ $module->id ] ) ) {
				$module->status         = Module::STATUS_INCOMPATIBLE;
				$module->status_message = sprintf( 'BXC %s se retiró de la suite en Core 1.5.0 y no se carga. Desactive y elimine el plugin (sus datos se conservan salvo que haya activado su borrado).', self::RETIRED[ $module->id ] );
				$this->modules[ $module->id ] = $module;
				ErrorLog::write( 'warning', $module->id, $module->status_message );
				return false;
			}
			if ( ! version_compare( BXC_CORE_VERSION, $module->requires_core, '>=' ) ) {
				$module->status         = Module::STATUS_INCOMPATIBLE;
				$module->status_message = sprintf( 'Requiere BXC Core %s o superior (instalado %s).', $module->requires_core, BXC_CORE_VERSION );
				$this->modules[ $module->id ] = $module;
				ErrorLog::write( 'warning', $module->id, $module->status_message );
				return false;
			}

			foreach ( $module->services as $service_id => $def ) {
				$service_id = $module->id . '.' . sanitize_key( (string) $service_id );
				$factory    = is_array( $def ) ? ( $def['factory'] ?? $def[0] ?? null ) : $def;
				$contract   = is_array( $def ) ? ( $def['contract'] ?? $def[1] ?? null ) : null;
				if ( ! is_callable( $factory ) ) {
					throw new \InvalidArgumentException( sprintf( 'Servicio "%s" sin fábrica válida.', $service_id ) );
				}
				$this->container->set( $service_id, $factory, $module->id, $contract );
			}

			$this->modules[ $module->id ] = $module;

			/** Se dispara cuando un módulo queda registrado correctamente. */
			do_action( 'bxc_core_module_registered', $module );
			return true;
		} catch ( \Throwable $e ) {
			$id             = isset( $declaration['id'] ) ? sanitize_key( (string) $declaration['id'] ) : 'unknown';
			$this->errors[] = array( 'id' => $id, 'error' => $e->getMessage() );
			ErrorLog::write( 'error', $id, 'Error de inicialización: ' . $e->getMessage() );
			return false;
		}
	}

	public function lock(): void {
		$this->locked = true;
		// Control de dependencias entre módulos (iterativo: una baja puede provocar otras).
		do {
			$changed = false;
			foreach ( $this->modules as $m ) {
				if ( Module::STATUS_ACTIVE !== $m->status ) {
					continue;
				}
				$missing = array_filter( $m->requires_modules, fn( $dep ) => ! $this->is_active( $dep ) );
				if ( $missing ) {
					$m->status         = Module::STATUS_MISSING_DEP;
					$m->status_message = 'Requiere el módulo activo: ' . implode( ', ', $missing ) . '.';
					ErrorLog::write( 'warning', $m->id, $m->status_message );
					$changed = true;
				}
			}
		} while ( $changed );
		// Las capacidades se conceden solo a módulos activos (compatibles y con dependencias satisfechas).
		foreach ( $this->modules as $m ) {
			if ( Module::STATUS_ACTIVE === $m->status ) {
				Capabilities::grant( array_keys( $m->capabilities ) );
			}
		}
		uasort( $this->modules, static fn( Module $a, Module $b ) => $a->order <=> $b->order );
	}

	public function get( string $id ): ?Module {
		return $this->modules[ $id ] ?? null;
	}

	public function is_active( string $id ): bool {
		return isset( $this->modules[ $id ] ) && Module::STATUS_ACTIVE === $this->modules[ $id ]->status;
	}

	/** @return array<string,Module> */
	public function all(): array {
		return $this->modules;
	}

	/** @return array<string,Module> */
	public function active(): array {
		return array_filter( $this->modules, static fn( Module $m ) => Module::STATUS_ACTIVE === $m->status );
	}

	/** @return array<string,Module> Módulos activos visibles para el usuario actual. */
	public function visible(): array {
		return array_filter( $this->active(), static fn( Module $m ) => current_user_can( $m->access_cap ) );
	}

	public function by_route( string $route ): ?Module {
		foreach ( $this->active() as $m ) {
			if ( $m->route === $route ) {
				return $m;
			}
		}
		return null;
	}

	/** @return array<int,array{id:string,error:string}> */
	public function errors(): array {
		return $this->errors;
	}
}
