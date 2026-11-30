<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Configuración del módulo (opción única, sin autoload). Toda entrada se sanea contra los valores por defecto.
 */
final class Settings {
	public const OPTION    = 'bxc_stats_settings';
	public const SALT      = 'bxc_stats_salt';
	public const SENSITIVE = '/pass|contrase|clave|card|tarjeta|cvv|cvc|ccv|iban|cuenta|account|rut|dni|nif|ssn|passport|pasaporte|secret|token|pin\b/i';
	public const AUTO      = array(
		'outbound'  => 'Clics en enlaces externos',
		'downloads' => 'Descargas de archivos',
		'contact'   => 'Clics en teléfono, correo y WhatsApp',
		'scroll'    => 'Profundidad de scroll (25/50/75/90 %)',
		'forms'     => 'Envío de formularios (navegador)',
		'search'    => 'Búsquedas internas',
		'not_found' => 'Páginas no encontradas (404)',
		'engaged'   => 'Tiempo de interacción por página',
	);
	public const LEAD_SOURCES = array(
		'cf7'       => 'Contact Form 7',
		'wpforms'   => 'WPForms',
		'gravity'   => 'Gravity Forms',
		'elementor' => 'Elementor Pro Forms',
		'ninja'     => 'Ninja Forms',
		'fluent'    => 'Fluent Forms',
		'woo'       => 'WooCommerce (pedidos)',
	);

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'tracking'             => true,
			'identity'             => 'cookieless',
			'consent'              => 'none',
			'respect_dnt'          => true,
			'exclude_logged_in'    => true,
			'exclude_ips'          => '',
			'exclude_paths'        => "/wp-admin\n/wp-login.php",
			'allowed_hosts'        => '',
			'auto'                 => array_fill_keys( array_keys( self::AUTO ), true ),
			'download_ext'         => 'pdf,zip,rar,7z,doc,docx,xls,xlsx,ppt,pptx,csv,txt,mp3,mp4,dwg,apk',
			'fill_utm_fields'      => true,
			'session_timeout'      => 30,
			'leads'                => false,
			'lead_sources'         => array_fill_keys( array_keys( self::LEAD_SOURCES ), true ),
			'lead_name_fields'     => 'name,nombre,nombres,your-name,nombreform,nombreyapellidos,first_name,firstname,apellido,apellidos,lastname,last_name',
			'lead_email_fields'    => 'email,your-email,e-mail,mail,correo,correoelectronico,emails,preaprobacionemail',
			'lead_phone_fields'    => 'phone,your-phone,tel,telefono,teléfono,fono,fonos,mobile,mobil,celular,whatsapp,preaprobaciontelefono',
			'lead_extra'           => false,
			'lead_retention_days'  => 395,
			'raw_retention_days'   => 395,
			'daily_retention_days' => 1100,
			'client_id'            => 0,
			'currency'             => 'CLP',
			'country_header'       => '',
			'anomaly_alerts'       => true,
			'anomaly_threshold'    => 50,
			'anomaly_min_sessions' => 30,
			'max_recipients'       => 20,
		);
	}

	/** @return array<string,mixed> */
	private static ?array $cache = null;

	public static function all(): array {
		if ( null === self::$cache ) {
			$saved = get_option( self::OPTION, array() );
			$saved = is_array( $saved ) ? $saved : array();
			$d     = self::defaults();
			$all   = array_merge( $d, $saved );
			foreach ( array( 'auto', 'lead_sources' ) as $k ) {
				$all[ $k ] = array_merge( $d[ $k ], is_array( $saved[ $k ] ?? null ) ? $saved[ $k ] : array() );
			}
			self::$cache = $all;
		}
		return self::$cache;
	}

	public static function reset(): void {
		self::$cache = null;
	}

	public static function get( string $key ): mixed {
		return self::all()[ $key ] ?? null;
	}

	public static function auto( string $key ): bool {
		return ! empty( self::get( 'auto' )[ $key ] );
	}

	/** @param array<string,mixed> $input */
	public static function update( array $input ): array {
		$d   = self::defaults();
		$cur = get_option( self::OPTION, array() );
		$cur = array_merge( $d, is_array( $cur ) ? $cur : array() );
		foreach ( $input as $k => $v ) {
			if ( ! array_key_exists( $k, $d ) ) {
				continue;
			}
			$def = $d[ $k ];
			switch ( true ) {
				case 'identity' === $k:
					$cur[ $k ] = in_array( $v, array( 'cookieless', 'first_party' ), true ) ? $v : 'cookieless';
					break;
				case 'consent' === $k:
					$cur[ $k ] = in_array( $v, array( 'none', 'wp_consent_api', 'require' ), true ) ? $v : 'none';
					break;
				case 'client_id' === $k:
					$id        = absint( $v );
					$cur[ $k ] = $id && bxc_core_service( 'clients' )->exists( $id ) ? $id : 0;
					break;
				case 'currency' === $k:
					$cur[ $k ] = strtoupper( substr( preg_replace( '/[^A-Za-z]/', '', (string) $v ), 0, 3 ) ) ?: 'CLP';
					break;
				case 'country_header' === $k:
					$cur[ $k ] = strtoupper( preg_replace( '/[^A-Za-z0-9_]/', '', (string) $v ) );
					break;
				case is_bool( $def ):
					$cur[ $k ] = (bool) filter_var( $v, FILTER_VALIDATE_BOOLEAN );
					break;
				case is_int( $def ):
					$limits    = array( 'session_timeout' => array( 5, 240 ), 'anomaly_threshold' => array( 10, 500 ), 'anomaly_min_sessions' => array( 1, 100000 ), 'max_recipients' => array( 1, 50 ), 'raw_retention_days' => array( 30, 1100 ), 'daily_retention_days' => array( 90, 3650 ), 'lead_retention_days' => array( 7, 1825 ) );
					[ $mn, $mx ] = $limits[ $k ] ?? array( 0, PHP_INT_MAX );
					$cur[ $k ] = max( $mn, min( $mx, (int) $v ) );
					break;
				case is_array( $def ):
					$v   = is_array( $v ) ? $v : array();
					$out = array();
					foreach ( $def as $key => $default ) {
						$out[ $key ] = array_key_exists( $key, $v ) ? (bool) filter_var( $v[ $key ], FILTER_VALIDATE_BOOLEAN ) : (bool) $default;
					}
					$cur[ $k ] = $out;
					break;
				case in_array( $k, array( 'exclude_ips', 'exclude_paths', 'allowed_hosts' ), true ):
					$lines     = array_slice( array_filter( array_map( static fn( $l ) => mb_substr( sanitize_text_field( $l ), 0, 190 ), preg_split( '/[\r\n,]+/', (string) $v ) ) ), 0, 200 );
					$cur[ $k ] = implode( "\n", $lines );
					break;
				default:
					$list      = array_filter( array_map( static fn( $x ) => mb_substr( sanitize_key( remove_accents( trim( $x ) ) ), 0, 60 ), explode( ',', (string) $v ) ) );
					$cur[ $k ] = implode( ',', array_unique( $list ) );
			}
		}
		// Los datos raw no pueden durar más que los agregados.
		$cur['daily_retention_days'] = max( $cur['daily_retention_days'], $cur['raw_retention_days'] );
		update_option( self::OPTION, $cur, false );
		self::reset();
		Tracker::flush_config();
		return self::all();
	}

	public static function ensure_salt(): void {
		if ( ! get_option( self::SALT ) ) {
			update_option( self::SALT, bin2hex( random_bytes( 32 ) ), false );
		}
	}

	public static function salt(): string {
		self::ensure_salt();
		return (string) get_option( self::SALT );
	}

	/** @return string[] */
	public static function lines( string $key ): array {
		return array_values( array_filter( array_map( 'trim', explode( "\n", (string) self::get( $key ) ) ) ) );
	}

	/** @return string[] */
	public static function csv( string $key ): array {
		return array_values( array_filter( array_map( static fn( $x ) => strtolower( trim( $x ) ), explode( ',', (string) self::get( $key ) ) ) ) );
	}

	/** Configuración para la interfaz (sin la sal). */
	public static function public_view(): array {
		$s                   = self::all();
		$s['client_name']    = $s['client_id'] ? (string) ( bxc_core_service( 'clients' )->get( (int) $s['client_id'] )['trade_name'] ?? '' ) : '';
		$s['auto_labels']    = self::AUTO;
		$s['lead_labels']    = self::LEAD_SOURCES;
		$s['detected_forms'] = Integrations::detected();
		$s['legacy']         = Migration::status();
		return $s;
	}
}
