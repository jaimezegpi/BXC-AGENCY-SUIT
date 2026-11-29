<?php
namespace BXC\Campaigns;

use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Records\RecordsController;
use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * BXC-AGENCY-CAMPAIGNS: agrupa y coordina recursos de la suite bajo una campaña.
 */
final class Module {
	public const ID = 'campaigns';
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => self::ID,
					'post_type'       => 'bxc_campaign',
					'label'           => 'Campaña',
					'female'          => true,
					'event_prefix'    => 'campaign',
					'title_field'     => 'name',
					'statuses'        => array(
						'planned'   => 'Planificada',
						'preparing' => 'En preparación',
						'active'    => 'Activa',
						'paused'    => 'Pausada',
						'finished'  => 'Finalizada',
						'archived'  => 'Archivada',
					),
					'default_status'  => 'planned',
					'search_fields'   => array( 'code', 'description', 'tags' ),
					'fields'          => array(
						'name'         => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 200 ),
						'code'         => array( 'type' => 'string', 'max' => 40 ),
						'description'  => array( 'type' => 'text' ),
						'objectives'   => array( 'type' => 'text' ),
						'start_date'   => array( 'type' => 'date' ),
						'end_date'     => array( 'type' => 'date' ),
						'budget'       => array( 'type' => 'float', 'default' => null ),
						'currency'     => array( 'type' => 'string', 'default' => 'CLP', 'max' => 3 ),
						'owner_id'     => array( 'type' => 'int', 'min' => 0 ),
						'tags'         => array( 'type' => 'tags' ),
						'notes'        => array( 'type' => 'text' ),
						'utm_defaults' => array( 'type' => 'json', 'sanitize' => array( self::class, 'sanitize_utm' ) ),
					),
					'hooks'           => array(
						'validate'         => array( self::class, 'validate' ),
						'after_save'       => array( self::class, 'after_save' ),
						'before_duplicate' => static function ( $copy ) {
							$copy['code'] = '';
							return $copy;
						},
					),
				)
			);
		}
		return self::$type;
	}

	public static function boot(): void {
		add_action( 'init', array( self::type(), 'register_post_type' ) );
		add_action( 'bxc_core_register_modules', array( self::class, 'register' ) );
		add_action( 'bxc_core_rest_init', array( self::class, 'rest' ) );
	}

	public static function register( ModuleRegistry $r ): void {
		$r->register(
			array(
				'id'            => self::ID,
				'name'          => 'Campañas',
				'version'       => BXC_CAMPAIGNS_VERSION,
				'requires_core' => BXC_CAMPAIGNS_REQUIRES_CORE,
				'description'   => 'Centro de organización de campañas: recursos, tareas, URLs y resultados.',
				'icon'          => 'megaphone',
				'route'         => 'campaigns',
				'group'         => 'marketing',
				'order'         => 50,
				'capabilities'  => array(
					'bxc_campaigns_view'   => 'Ver campañas',
					'bxc_campaigns_edit'   => 'Crear y editar campañas',
					'bxc_campaigns_delete' => 'Eliminar campañas',
				),
				'services'      => array( 'service' => array( 'factory' => static fn() => new Service( self::type() ) ) ),
				'summary'       => array( self::class, 'summary' ),
				'resolver'      => static fn( array $ids ) => self::type()->resolve( $ids, 'campaigns' ),
				'assets'        => array( 'script' => BXC_CAMPAIGNS_URL . 'assets/campaigns.js' ),
			)
		);
	}

	public static function rest(): void {
		( new RecordsController( self::type(), 'campaigns', array( 'read' => 'bxc_campaigns_view', 'edit' => 'bxc_campaigns_edit', 'delete' => 'bxc_campaigns_delete' ), 'campaigns' ) )->register();
		( new Rest() )->register();
	}

	public static function sanitize_utm( $v ): array {
		$out = array();
		foreach ( array( 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content' ) as $k ) {
			$val = is_array( $v ) && isset( $v[ $k ] ) ? \BXC\Core\Url\UrlEngine::normalize_value( (string) $v[ $k ] ) : '';
			if ( '' !== $val ) {
				$out[ $k ] = $val;
			}
		}
		return $out;
	}

	public static function validate( array $d, ?array $current ): array|\WP_Error {
		if ( $d['start_date'] && $d['end_date'] && $d['end_date'] < $d['start_date'] ) {
			return new \WP_Error( 'bxc_dates', 'La fecha de finalización no puede ser anterior al inicio.', array( 'status' => 400 ) );
		}
		if ( $d['owner_id'] && ! user_can( (int) $d['owner_id'], 'bxc_access_suite' ) ) {
			return new \WP_Error( 'bxc_owner', 'El responsable debe tener acceso a la suite.', array( 'status' => 400 ) );
		}
		$d['currency'] = strtoupper( preg_replace( '/[^A-Za-z]/', '', (string) $d['currency'] ) ) ?: 'CLP';
		if ( is_float( $d['budget'] ) && $d['budget'] < 0 ) {
			return new \WP_Error( 'bxc_budget', 'El presupuesto no puede ser negativo.', array( 'status' => 400 ) );
		}
		if ( '' === $d['code'] ) {
			$d['code'] = self::next_code();
		} else {
			$d['code'] = strtoupper( preg_replace( '/[^A-Za-z0-9\-]/', '', $d['code'] ) );
			$dupe      = get_posts( array( 'post_type' => 'bxc_campaign', 'post_status' => 'publish', 's' => $d['code'], 'fields' => 'ids', 'posts_per_page' => 5 ) );
			foreach ( $dupe as $other ) {
				if ( ( ! $current || (int) $other !== (int) $current['id'] ) && ( self::type()->get( (int) $other )['code'] ?? '' ) === $d['code'] ) {
					return new \WP_Error( 'bxc_code', 'El identificador de campaña ya existe.', array( 'status' => 400 ) );
				}
			}
		}
		// Campaña UTM por defecto: el identificador normalizado si no se definió.
		if ( empty( $d['utm_defaults']['utm_campaign'] ) && ! empty( $d['utm_defaults'] ) ) {
			$d['utm_defaults']['utm_campaign'] = \BXC\Core\Url\UrlEngine::normalize_value( $d['name'] );
		}
		return $d;
	}

	/** Identificador único: CMP-AAAA-NNNN. */
	private static function next_code(): string {
		$year = gmdate( 'Y' );
		$n    = (int) get_option( 'bxc_campaigns_seq_' . $year, 0 ) + 1;
		update_option( 'bxc_campaigns_seq_' . $year, $n, false );
		return sprintf( 'CMP-%s-%04d', $year, $n );
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		if ( ! $new && $prev && 'finished' === $rec['status'] && 'finished' !== $prev['status'] ) {
			bxc_core_service( 'events' )->emit( 'campaign.finished', array( 'id' => $id, 'client_id' => $rec['client_id'] ) );
		}
		if ( $rec['owner_id'] && ( $new || ( $prev && (int) $prev['owner_id'] !== (int) $rec['owner_id'] ) ) && (int) $rec['owner_id'] !== get_current_user_id() ) {
			bxc_core_service( 'notifications' )->notify(
				array(
					'module'   => self::ID,
					'level'    => 'info',
					'title'    => 'Responsable de campaña: ' . $rec['name'],
					'message'  => 'Se le asignó como responsable.',
					'link'     => '/' . \BXC\Core\Frontend\Router::base() . '/campaigns/' . $id,
					'user_ids' => array( (int) $rec['owner_id'] ),
				)
			);
		}
	}

	public static function summary(): array {
		$c = self::type()->counts();
		return array(
			'count'   => array_sum( $c ) - $c['archived'],
			'status'  => 'ok',
			'metrics' => array( 'campaigns_active' => $c['active'] ),
		);
	}
}
