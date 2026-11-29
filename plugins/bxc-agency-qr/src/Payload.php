<?php
namespace BXC\Qr;

defined( 'ABSPATH' ) || exit;

/** Contenido codificado según el tipo (formatos reconocidos por las cámaras de iOS y Android). */
final class Payload {
	public const TYPES = array(
		'url'        => 'URL de destino',
		'url_record' => 'URL marcada existente',
		'text'       => 'Texto',
		'email'      => 'Correo electrónico',
		'phone'      => 'Teléfono',
		'sms'        => 'SMS',
		'wifi'       => 'Red Wi-Fi',
	);

	/** Normaliza el objeto payload (solo claves conocidas). */
	public static function sanitize( mixed $p ): array {
		$p   = is_array( $p ) ? $p : array();
		$out = array(
			'text'       => mb_substr( sanitize_textarea_field( (string) ( $p['text'] ?? '' ) ), 0, 1000 ),
			'email'      => sanitize_email( (string) ( $p['email'] ?? '' ) ),
			'subject'    => mb_substr( sanitize_text_field( (string) ( $p['subject'] ?? '' ) ), 0, 150 ),
			'body'       => mb_substr( sanitize_textarea_field( (string) ( $p['body'] ?? '' ) ), 0, 500 ),
			'phone'      => self::phone( (string) ( $p['phone'] ?? '' ) ),
			'message'    => mb_substr( sanitize_textarea_field( (string) ( $p['message'] ?? '' ) ), 0, 300 ),
			'ssid'       => mb_substr( sanitize_text_field( (string) ( $p['ssid'] ?? '' ) ), 0, 32 ),
			'password'   => mb_substr( (string) ( $p['password'] ?? '' ), 0, 63 ),
			'encryption' => in_array( $p['encryption'] ?? '', array( 'WPA', 'WEP', 'nopass' ), true ) ? $p['encryption'] : 'WPA',
			'hidden'     => ! empty( $p['hidden'] ) && 'false' !== $p['hidden'],
		);
		$out['password'] = preg_replace( '/[\x00-\x1F\x7F]/', '', $out['password'] );
		return $out;
	}

	public static function phone( string $v ): string {
		$v = trim( $v );
		return ( str_starts_with( $v, '+' ) ? '+' : '' ) . substr( preg_replace( '/\D+/', '', $v ), 0, 20 );
	}

	/** Escapa caracteres reservados del formato WIFI:. */
	private static function wifi_escape( string $v ): string {
		return preg_replace( '/([\\\;,:"])/', '\\\\$1', $v );
	}

	/** Cadena a codificar para tipos que no son URL. */
	public static function build( string $type, array $p ): string|\WP_Error {
		$bad = static fn( string $m ) => new \WP_Error( 'bxc_qr_payload', $m, array( 'status' => 400, 'field' => 'payload' ) );
		switch ( $type ) {
			case 'text':
				return '' !== trim( $p['text'] ) ? $p['text'] : $bad( 'Ingrese el texto del QR.' );
			case 'email':
				if ( ! is_email( $p['email'] ) ) {
					return $bad( 'Correo electrónico no válido.' );
				}
				$q = array_filter( array( 'subject' => $p['subject'], 'body' => $p['body'] ), 'strlen' );
				return 'mailto:' . $p['email'] . ( $q ? '?' . http_build_query( $q, '', '&', PHP_QUERY_RFC3986 ) : '' );
			case 'phone':
				return strlen( ltrim( $p['phone'], '+' ) ) >= 6 ? 'tel:' . $p['phone'] : $bad( 'Teléfono no válido.' );
			case 'sms':
				return strlen( ltrim( $p['phone'], '+' ) ) >= 6 ? 'SMSTO:' . $p['phone'] . ':' . $p['message'] : $bad( 'Teléfono no válido.' );
			case 'wifi':
				if ( '' === $p['ssid'] ) {
					return $bad( 'Indique el nombre de la red (SSID).' );
				}
				if ( 'nopass' !== $p['encryption'] && strlen( $p['password'] ) < ( 'WEP' === $p['encryption'] ? 5 : 8 ) ) {
					return $bad( 'La contraseña Wi-Fi es demasiado corta para el cifrado elegido.' );
				}
				return 'WIFI:T:' . $p['encryption'] . ';S:' . self::wifi_escape( $p['ssid'] ) . ';' . ( 'nopass' !== $p['encryption'] ? 'P:' . self::wifi_escape( $p['password'] ) . ';' : '' ) . ( $p['hidden'] ? 'H:true;' : '' ) . ';';
		}
		return $bad( 'Tipo de contenido no válido.' );
	}
}
