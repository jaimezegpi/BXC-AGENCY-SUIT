<?php
namespace BXC\QrCard;

defined( 'ABSPATH' ) || exit;

/** vCard 3.0 (RFC 2426): compatible con la agenda de iOS y Android al escanear. */
final class Vcard {
	public const NETWORKS = array(
		'linkedin'  => 'LinkedIn',
		'instagram' => 'Instagram',
		'facebook'  => 'Facebook',
		'x'         => 'X',
		'tiktok'    => 'TikTok',
		'youtube'   => 'YouTube',
		'github'    => 'GitHub',
		'whatsapp'  => 'WhatsApp',
		'other'     => 'Otro',
	);

	/** Escapa valores de texto (\ , ; y saltos de línea). */
	public static function esc( string $v ): string {
		$v = str_replace( array( '\\', ',', ';' ), array( '\\\\', '\\,', '\;' ), $v );
		return str_replace( array( "\r\n", "\n", "\r" ), '\\n', $v );
	}

	/** Pliega líneas a 75 octetos sin cortar caracteres multibyte. */
	public static function fold( string $line ): string {
		if ( strlen( $line ) <= 75 ) {
			return $line;
		}
		$out = '';
		$cur = '';
		foreach ( mb_str_split( $line ) as $ch ) {
			if ( strlen( $cur ) + strlen( $ch ) > ( '' === $out ? 75 : 74 ) ) {
				$out .= ( '' === $out ? '' : "\r\n " ) . $cur;
				$cur  = '';
			}
			$cur .= $ch;
		}
		return $out . "\r\n " . $cur;
	}

	/**
	 * @param array<string,mixed> $c datos de la tarjeta.
	 * @param array{data:string,type:string}|null $photo foto codificada (solo para el archivo VCF, nunca en el QR).
	 */
	public static function build( array $c, ?array $photo = null, bool $compact = false ): string {
		$e = array( self::class, 'esc' );
		$l = array( 'BEGIN:VCARD', 'VERSION:3.0' );
		$l[] = 'N:' . $e( (string) $c['last_name'] ) . ';' . $e( (string) $c['first_name'] ) . ';;;';
		$l[] = 'FN:' . $e( trim( $c['first_name'] . ' ' . $c['last_name'] ) );
		if ( '' !== $c['company'] ) {
			$l[] = 'ORG:' . $e( (string) $c['company'] );
		}
		if ( '' !== $c['job_title'] ) {
			$l[] = 'TITLE:' . $e( (string) $c['job_title'] );
		}
		if ( '' !== $c['mobile'] ) {
			$l[] = 'TEL;TYPE=CELL:' . $c['mobile'];
		}
		if ( '' !== $c['phone'] ) {
			$l[] = 'TEL;TYPE=WORK,VOICE:' . $c['phone'];
		}
		if ( '' !== $c['email'] ) {
			$l[] = 'EMAIL;TYPE=INTERNET,WORK:' . $c['email'];
		}
		if ( '' !== $c['website'] ) {
			$l[] = 'URL:' . $c['website'];
		}
		$adr = array( $c['street'], $c['city'], $c['region'], $c['postal_code'], $c['country'] );
		if ( implode( '', $adr ) !== '' ) {
			$l[] = 'ADR;TYPE=WORK:;;' . implode( ';', array_map( $e, array_map( 'strval', $adr ) ) );
		}
		foreach ( (array) $c['socials'] as $s ) {
			$l[] = 'X-SOCIALPROFILE;TYPE=' . $s['network'] . ':' . $s['url'];
			if ( ! $compact ) {
				$l[] = 'URL;TYPE=' . $s['network'] . ':' . $s['url'];
			}
		}
		if ( '' !== $c['about'] && ! $compact ) {
			$l[] = 'NOTE:' . $e( (string) $c['about'] );
		}
		if ( $photo ) {
			$l[] = 'PHOTO;ENCODING=b;TYPE=' . $photo['type'] . ':' . $photo['data'];
		}
		$l[] = 'REV:' . gmdate( 'Ymd\THis\Z' );
		$l[] = 'END:VCARD';
		if ( $compact ) {
			// En el QR: sin plegado ni REV (menos datos → código más legible).
			array_splice( $l, -2, 1 );
			return implode( "\r\n", $l );
		}
		return implode( "\r\n", array_map( array( self::class, 'fold' ), $l ) ) . "\r\n";
	}
}
