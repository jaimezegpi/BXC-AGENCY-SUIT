<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/**
 * Identidad de la instalación y KEYPASS.
 * - Identificador único del sitio (UUID), público.
 * - KEYPASS = "bxcdl_<kid>_<secreto>": se muestra UNA vez; se guarda cifrada (AES-256-GCM).
 * - Rotación: la clave anterior queda en periodo de gracia; revocación: invalida todas.
 * El secreto nunca viaja en las peticiones: solo se usa para firmar (HMAC-SHA256).
 */
final class Keys {
	public const SITE_OPTION = 'bxc_dl_site_id';
	public const KEYS_OPTION = 'bxc_dl_keys';

	public static function ensure_site_id(): string {
		$id = (string) get_option( self::SITE_OPTION );
		if ( ! preg_match( '/^[0-9a-f-]{36}$/', $id ) ) {
			$id = wp_generate_uuid4();
			update_option( self::SITE_OPTION, $id, false );
		}
		return $id;
	}

	public static function site_id(): string {
		return self::ensure_site_id();
	}

	/** @return array<string,array{secret:string,created_at:int,status:string,until:int,last_used:int}> */
	private static function raw(): array {
		$v = get_option( self::KEYS_OPTION, array() );
		return is_array( $v ) ? $v : array();
	}

	private static function store( array $keys ): void {
		update_option( self::KEYS_OPTION, $keys, false );
	}

	/** Lista pública (sin secretos). */
	public static function list(): array {
		$out = array();
		foreach ( self::raw() as $kid => $k ) {
			$st    = self::effective_status( $k );
			$out[] = array( 'kid' => $kid, 'status' => $st, 'created_at' => (int) $k['created_at'], 'until' => (int) $k['until'], 'last_used' => (int) ( $k['last_used'] ?? 0 ) );
		}
		usort( $out, static fn( $a, $b ) => $b['created_at'] <=> $a['created_at'] );
		return $out;
	}

	private static function effective_status( array $k ): string {
		if ( 'grace' === $k['status'] && (int) $k['until'] <= time() ) {
			return 'expired';
		}
		return (string) $k['status'];
	}

	public static function has_active(): bool {
		foreach ( self::raw() as $k ) {
			if ( 'active' === $k['status'] ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Genera una nueva KEYPASS. Si ya había una activa, pasa a periodo de gracia (rotación).
	 * @return string KEYPASS completa (mostrar una sola vez).
	 */
	public static function generate(): string {
		$keys  = self::raw();
		$grace = (int) Settings::get( 'grace_hours' );
		foreach ( $keys as $kid => &$k ) {
			if ( 'active' === $k['status'] ) {
				$k['status'] = $grace > 0 ? 'grace' : 'revoked';
				$k['until']  = time() + $grace * HOUR_IN_SECONDS;
			}
		}
		unset( $k );
		// Se conservan solo las claves aún útiles para auditoría (máx. 5).
		$keys   = array_slice( array_filter( $keys, static fn( $k ) => 'revoked' !== $k['status'] || $k['created_at'] > time() - 30 * DAY_IN_SECONDS ), -4, null, true );
		$kid    = bin2hex( random_bytes( 4 ) );
		$secret = rtrim( strtr( base64_encode( random_bytes( 32 ) ), '+/', '-_' ), '=' );
		$keys[ $kid ] = array( 'secret' => Crypto::encrypt( $secret ), 'created_at' => time(), 'status' => 'active', 'until' => 0, 'last_used' => 0 );
		self::store( $keys );
		Activity::log_internal( 'datalink_key', 'Credencial DATA-LINK generada o rotada', array( 'kid' => $kid ) );
		return 'bxcdl_' . $kid . '_' . $secret;
	}

	/** Revoca todas las credenciales (o una concreta). */
	public static function revoke( ?string $kid = null ): int {
		$keys = self::raw();
		$n    = 0;
		foreach ( $keys as $k_id => &$k ) {
			if ( ( null === $kid || $kid === $k_id ) && 'revoked' !== $k['status'] ) {
				$k['status'] = 'revoked';
				$k['until']  = time();
				++$n;
			}
		}
		unset( $k );
		self::store( $keys );
		Activity::log_internal( 'datalink_revoke', 'Credenciales DATA-LINK revocadas', array( 'kid' => $kid ?? 'todas', 'count' => $n ) );
		return $n;
	}

	/** Secreto en claro para verificar una firma, o null si la clave no es utilizable. */
	public static function secret_for( string $kid ): ?string {
		$keys = self::raw();
		if ( ! isset( $keys[ $kid ] ) ) {
			return null;
		}
		$st = self::effective_status( $keys[ $kid ] );
		if ( ! in_array( $st, array( 'active', 'grace' ), true ) ) {
			return null;
		}
		$s = Crypto::decrypt( (string) $keys[ $kid ]['secret'] );
		return '' === $s ? null : $s;
	}

	public static function touch( string $kid ): void {
		$keys = self::raw();
		if ( isset( $keys[ $kid ] ) && time() - (int) ( $keys[ $kid ]['last_used'] ?? 0 ) > 60 ) {
			$keys[ $kid ]['last_used'] = time();
			self::store( $keys );
		}
	}

	/** @return array{kid:string,secret:string}|null */
	public static function parse( string $keypass ): ?array {
		if ( preg_match( '/^bxcdl_([0-9a-f]{8})_([A-Za-z0-9\-_]{43})$/', trim( $keypass ), $m ) ) {
			return array( 'kid' => $m[1], 'secret' => $m[2] );
		}
		return null;
	}
}
