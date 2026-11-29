<?php
namespace BXC\Core\Install;

defined( 'ABSPATH' ) || exit;

/**
 * Configuración global del Core (opción única, autoload desactivado).
 */
final class Settings {
	public const OPTION = 'bxc_core_settings';

	/** @return array<string,mixed> */
	public static function defaults(): array {
		return array(
			'brand_name'              => 'BXC Agency',
			'base_slug'               => 'bxc-agency',
			'per_page'                => 20,
			'max_per_page'            => 100,
			'audit_retention_days'    => 365,
			'log_retention_days'      => 90,
			'notification_retention'  => 90,
			'rate_limit_per_minute'   => 300,
			'summary_cache_seconds'   => 300,
			'notification_group_mins' => 60,
			'email_from_name'         => '',
			'delete_data_on_uninstall'=> false,
		);
	}

	/** @return array<string,mixed> */
	public static function all(): array {
		$saved = get_option( self::OPTION, array() );
		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	public static function get( string $key ): mixed {
		$all = self::all();
		return $all[ $key ] ?? null;
	}

	/** @param array<string,mixed> $input */
	public static function update( array $input ): array {
		$d   = self::defaults();
		$cur = self::all();
		foreach ( $input as $k => $v ) {
			if ( ! array_key_exists( $k, $d ) ) {
				continue;
			}
			if ( is_bool( $d[ $k ] ) ) {
				$cur[ $k ] = (bool) $v;
			} elseif ( is_int( $d[ $k ] ) ) {
				$cur[ $k ] = max( 1, min( 3650, absint( $v ) ) );
			} elseif ( 'base_slug' === $k ) {
				$slug      = sanitize_title( (string) $v );
				$cur[ $k ] = '' !== $slug ? $slug : $d[ $k ];
			} else {
				$cur[ $k ] = sanitize_text_field( (string) $v );
			}
		}
		$cur['max_per_page'] = min( 200, $cur['max_per_page'] );
		$cur['per_page']     = min( $cur['max_per_page'], $cur['per_page'] );
		update_option( self::OPTION, $cur, false );
		return $cur;
	}
}
