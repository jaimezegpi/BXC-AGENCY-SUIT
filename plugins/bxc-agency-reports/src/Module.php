<?php
namespace BXC\Reports;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-REPORTS: definición de informes (CPT bxc_report) y registro en el Core.
 * Las versiones generadas (datos congelados + HTML + PDF) viven en la tabla bxc_report_versions.
 */
final class Module {
	public const ID       = 'reports';
	public const STATUSES = array( 'draft' => 'Borrador', 'ready' => 'Generado', 'archived' => 'Archivado' );
	public const TYPES    = array(
		'executive'    => 'Ejecutivo consolidado',
		'campaign'     => 'Campaña',
		'email'        => 'Email marketing',
		'qr'           => 'Códigos QR',
		'traffic'      => 'Tráfico',
		'conversions'  => 'Conversiones',
		'forms'        => 'Formularios',
		'monitoring'   => 'Monitoreo',
		'availability' => 'Disponibilidad',
		'activity'     => 'Actividad',
		'custom'       => 'Personalizado',
	);
	public const PRESETS  = array(
		'last_7'     => 'Últimos 7 días',
		'last_30'    => 'Últimos 30 días',
		'last_90'    => 'Últimos 90 días',
		'this_month' => 'Mes en curso',
		'prev_month' => 'Mes anterior',
		'prev_quarter' => 'Trimestre anterior',
		'this_year'  => 'Año en curso',
		'campaign'   => 'Fechas de la campaña',
		'custom'     => 'Personalizado',
	);
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_report',
					'label'           => 'Informe',
					'event_prefix'    => 'report',
					'title_field'     => 'title',
					'statuses'        => self::STATUSES,
					'default_status'  => 'draft',
					'archived_status' => 'archived',
					'search_fields'   => array( 'subtitle', 'tags' ),
					'fields'          => array(
						'title'       => array( 'type' => 'string', 'required' => true, 'label' => 'Título', 'max' => 200 ),
						'subtitle'    => array( 'type' => 'string', 'max' => 250 ),
						'report_type' => array( 'type' => 'enum', 'options' => self::TYPES, 'default' => 'executive' ),
						'template'    => array( 'type' => 'enum', 'options' => Templates::DESIGNS, 'default' => 'executive' ),
						'period'      => array( 'type' => 'json', 'sanitize' => array( Period::class, 'sanitize' ) ),
						'sections'    => array( 'type' => 'json', 'sanitize' => array( Sections::class, 'sanitize' ) ),
						'branding'    => array( 'type' => 'json', 'sanitize' => array( Sections::class, 'sanitize_branding' ) ),
						'tags'        => array( 'type' => 'tags' ),
						'notes'       => array( 'type' => 'text', 'max' => 5000 ),
					),
					'hooks'           => array(
						'validate'      => array( self::class, 'validate' ),
						'after_save'    => array( self::class, 'after_save' ),
						'format'        => array( self::class, 'format' ),
						'before_delete' => array( self::class, 'before_delete' ),
					),
				)
			);
		}
		return self::$type;
	}

	public static function boot(): void {
		add_action( 'plugins_loaded', array( Installer::class, 'maybe_upgrade' ), 15 );
		add_action( 'init', array( self::type(), 'register_post_type' ) );
		add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
		add_action( 'bxc_core_rest_init', array( self::class, 'rest' ) );
		add_action( 'bxc_core_modules_ready', array( self::class, 'jobs' ) );
		add_filter( 'bxc_records_query_' . self::ID, array( self::class, 'list_filters' ), 10, 2 );
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Informes',
				'version'       => BXC_REPORTS_VERSION,
				'requires_core' => BXC_REPORTS_REQUIRES_CORE,
				'description'   => 'Informes profesionales para clientes con datos de todos los módulos: PDF, HTML y versiones.',
				'icon'          => 'report',
				'route'         => 'reports',
				'group'         => 'monitoring',
				'order'         => 30,
				'capabilities'  => array(
					'bxc_reports_view'    => 'Ver informes y descargar versiones',
					'bxc_reports_edit'    => 'Crear, editar y generar informes',
					'bxc_reports_delete'  => 'Eliminar informes y versiones',
					'bxc_reports_publish' => 'Publicar vista previa pública de informes',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service() ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'reports' ),
				'public'        => array( PublicView::class, 'render' ),
				'assets'        => array( 'script' => BXC_REPORTS_URL . 'assets/reports.js', 'style' => BXC_REPORTS_URL . 'assets/reports.css' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'reports', array( 'read' => 'bxc_reports_view', 'edit' => 'bxc_reports_edit', 'delete' => 'bxc_reports_delete', 'publish' => 'bxc_reports_publish' ), 'reports' ) )->register();
		( new Rest() )->register();
	}

	public static function jobs(): void {
		if ( ! bxc_core()->modules()->is_active( self::ID ) ) {
			return;
		}
		$s = bxc_core_service( 'scheduler' );
		$s->register_job(
			'reports.generate',
			static function ( $args, $attempt = 1 ) {
				$r = Generator::run( (int) ( $args['version_id'] ?? 0 ), (int) $attempt );
				if ( is_wp_error( $r ) && ! empty( $r->get_error_data()['retry'] ) ) {
					throw new \RuntimeException( $r->get_error_message() );
				}
			},
			2
		);
	}

	public static function list_filters( array $f, \WP_REST_Request $r ): array {
		$t = sanitize_key( (string) $r->get_param( 'report_type' ) );
		if ( isset( self::TYPES[ $t ] ) ) {
			$f['meta'][] = array( 'key' => '_bxc_report_type', 'value' => $t );
		}
		return $f;
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		if ( empty( $d['period'] ) ) {
			$d['period'] = Period::sanitize( array() );
		}
		if ( 'campaign' === ( $d['period']['preset'] ?? '' ) && empty( $d['campaign_id'] ) ) {
			return new \WP_Error( 'bxc_invalid', 'El período "Fechas de la campaña" requiere seleccionar una campaña.', array( 'status' => 400, 'field' => 'period' ) );
		}
		if ( ! is_array( $d['sections'] ?? null ) || ! $d['sections'] ) {
			// Informe nuevo sin secciones: se parte del tipo elegido.
			$d['sections'] = Sections::sanitize( Templates::default_sections( (string) ( $d['report_type'] ?? 'executive' ) ) );
		}
		if ( empty( $d['branding'] ) ) {
			$d['branding'] = Sections::sanitize_branding( array() );
		}
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		update_post_meta( $id, '_bxc_report_type', $rec['report_type'] );
		bxc_core_service( 'summary' )->invalidate( self::ID );
	}

	public static function before_delete( int $id, array $rec, array $opts = array() ): bool {
		Versions::purge_report( $id );
		return true;
	}

	public static function format( array $rec ): array {
		$last                    = Versions::latest( (int) $rec['id'] );
		$rec['last_version']     = $last;
		$rec['versions_count']   = Versions::count( (int) $rec['id'] );
		$rec['client_name']      = $rec['client_id'] ? (string) ( bxc_core_service( 'clients' )->get( (int) $rec['client_id'] )['trade_name'] ?? '' ) : '';
		$rec['type_label']       = self::TYPES[ $rec['report_type'] ] ?? '';
		$rec['template_label']   = Templates::DESIGNS[ $rec['template'] ]['label'] ?? '';
		$rec['period_resolved']  = Period::resolve( (array) $rec['period'], (int) $rec['campaign_id'] );
		return $rec;
	}

	public static function summary(): array {
		$c = self::type()->counts();
		$n = Versions::count_since( gmdate( 'Y-m-d H:i:s', time() - 30 * DAY_IN_SECONDS ) );
		return array(
			'count'   => array_sum( $c ),
			'status'  => 'ok',
			'metrics' => array( 'reports' => array_sum( $c ) - ( $c['archived'] ?? 0 ), 'reports_latest' => $n ),
		);
	}
}
