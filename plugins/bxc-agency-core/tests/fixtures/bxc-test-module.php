<?php
/**
 * Plugin Name: BXC Test Module (fixture)
 * Description: Módulo de ejemplo para pruebas del registro de módulos. Sirve también como plantilla mínima de un módulo BXC.
 * Version: 0.1.0
 */

defined( 'ABSPATH' ) || exit;

add_action(
	'plugins_loaded',
	static function () {
		if ( ! function_exists( 'bxc_core_is_compatible' ) || ! bxc_core_is_compatible( '1.0.0' ) ) {
			add_action( 'admin_notices', static fn() => print '<div class="notice notice-error"><p>BXC Test Module requiere BXC Agency Core 1.0.0 o superior.</p></div>' );
			return;
		}
		add_filter( 'bxc_core_indicators', static fn( $i ) => $i + array( 'testmod_items' => array( 'Elementos de prueba', 'testmod' ) ) );
		add_action(
			'bxc_core_register_modules',
			static function ( $registry ) {
				$registry->register(
					array(
						'id'            => 'testmod',
						'name'          => 'Test Module',
						'version'       => '0.1.0',
						'requires_core' => '1.0.0',
						'description'   => 'Módulo de prueba',
						'icon'          => 'tasks',
						'route'         => 'testmod',
						'group'         => 'management',
						'capabilities'  => array( 'bxc_testmod_use' => 'Usar Test Module' ),
						'services'      => array( 'greeter' => array( 'factory' => static fn() => new ArrayObject( array( 'hi' => 'hola' ) ) ) ),
						'summary'       => static fn() => array( 'count' => 7, 'status' => 'ok', 'metrics' => array( 'testmod_items' => 3 ) ),
						'resolver'      => static fn( array $ids ) => array_combine( $ids, array_map( static fn( $i ) => array( 'title' => 'Registro de prueba #' . $i, 'route' => 'testmod', 'available' => true ), $ids ) ),
						'assets'        => array( 'script' => content_url( 'mu-plugins/bxc-test-module.js' ) ),
					)
				);
				// Dependencias (Core 1.1): una satisfecha y otra ausente.
				$registry->register( array( 'id' => 'testdep', 'name' => 'Dep OK', 'version' => '1', 'requires_core' => '1.1.0', 'requires_modules' => array( 'testmod' ), 'route' => 'testdep', 'public' => array( 'BXC_Test_Records', 'public_view' ) ) );
				$registry->register( array( 'id' => 'testorphan', 'name' => 'Dep KO', 'version' => '1', 'requires_core' => '1.1.0', 'requires_modules' => array( 'nomodule' ), 'route' => 'testorphan', 'capabilities' => array( 'bxc_orphan_use' => 'x' ) ) );
				// Duplicado: debe rechazarse.
				$registry->register( array( 'id' => 'testmod', 'name' => 'Dup', 'version' => '1', 'requires_core' => '1.0.0' ) );
				// Incompatible: requiere Core futuro.
				$registry->register( array( 'id' => 'futuremod', 'name' => 'Future', 'version' => '1', 'requires_core' => '9.0.0', 'route' => 'future', 'capabilities' => array( 'bxc_future_use' => 'x' ) ) );
			}
		);
	}
);

/** RecordType de prueba para el Core 1.1 (registros genéricos y enlaces públicos). */
final class BXC_Test_Records {
	private static ?\BXC\Core\Records\RecordType $t = null;
	public static function type(): \BXC\Core\Records\RecordType {
		return self::$t ??= new \BXC\Core\Records\RecordType(
			array(
				'module'       => 'testdep',
				'post_type'    => 'bxc_testrec',
				'label'        => 'Registro',
				'event_prefix' => 'testrec',
				'title_field'  => 'name',
				'statuses'     => array( 'draft' => 'Borrador', 'ready' => 'Listo', 'archived' => 'Archivado' ),
				'search_fields' => array( 'ref' ),
				'fields'       => array(
					'name'  => array( 'type' => 'string', 'required' => true ),
					'ref'   => array( 'type' => 'string' ),
					'qty'   => array( 'type' => 'int', 'min' => 0, 'max' => 10 ),
					'kind'  => array( 'type' => 'enum', 'options' => array( 'a', 'b' ), 'default' => 'a' ),
					'link'  => array( 'type' => 'url' ),
					'mail'  => array( 'type' => 'email' ),
					'color' => array( 'type' => 'color' ),
					'tags'  => array( 'type' => 'tags' ),
					'conf'  => array( 'type' => 'json' ),
				),
			)
		);
	}
	public static function public_view( string $token, string $variant ): bool {
		$id = self::type()->find_by_token( $token );
		if ( ! $id ) {
			return false;
		}
		echo 'PUBLIC:' . esc_html( self::type()->get( $id )['name'] ) . ':' . esc_html( $variant );
		return true;
	}
}
if ( function_exists( 'add_action' ) ) {
	add_action( 'init', static fn() => class_exists( '\\BXC\\Core\\Records\\RecordType' ) && BXC_Test_Records::type()->register_post_type() );
	add_action( 'bxc_core_rest_init', static fn() => ( new \BXC\Core\Records\RecordsController( BXC_Test_Records::type(), 'testrec', array( 'read' => 'bxc_access_suite', 'edit' => 'bxc_access_suite', 'delete' => 'bxc_access_suite' ), 'testdep' ) )->register() );
}
