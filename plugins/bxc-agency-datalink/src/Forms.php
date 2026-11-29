<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/**
 * Contact Form 7 mediante sus hooks oficiales, sin alterar el envío:
 * - wpcf7_form_hidden_fields: añade el campo oculto _bxc_dl (atribución completada por el navegador).
 * - wpcf7_mail_sent / wpcf7_mail_failed: registra el resultado (solo lectura de WPCF7_Submission).
 * Minimización: se guardan metadatos (formulario, página, referente, UTM, estado). Los campos adicionales
 * solo si están autorizados, nunca sensibles, cifrados, y solo en los 10 registros más recientes.
 */
final class Forms {
	public const EXTRA_KEEP = 10;

	public static function boot(): void {
		add_filter( 'wpcf7_form_hidden_fields', array( self::class, 'hidden' ) );
		add_action( 'wpcf7_mail_sent', array( self::class, 'sent' ), 20 );
		add_action( 'wpcf7_mail_failed', array( self::class, 'failed' ), 20 );
	}

	public static function active(): bool {
		return defined( 'WPCF7_VERSION' ) || class_exists( 'WPCF7_ContactForm' );
	}

	public static function hidden( $fields ): array {
		$fields             = is_array( $fields ) ? $fields : array();
		$fields['_bxc_dl'] = '';
		return $fields;
	}

	public static function sent( $form ): void {
		self::capture( $form, 'sent' );
	}

	public static function failed( $form ): void {
		self::capture( $form, 'failed' );
	}

	/** Nunca interrumpe a CF7: cualquier error se descarta silenciosamente. */
	public static function capture( $form, string $status ): int {
		try {
			if ( ! Settings::get( 'forms' ) || ! is_object( $form ) || ! method_exists( $form, 'id' ) ) {
				return 0;
			}
			$sub    = class_exists( 'WPCF7_Submission' ) ? \WPCF7_Submission::get_instance() : null;
			$posted = $sub && method_exists( $sub, 'get_posted_data' ) ? (array) $sub->get_posted_data() : array();
			$url    = $sub && method_exists( $sub, 'get_meta' ) ? (string) $sub->get_meta( 'url' ) : '';
			$attr   = json_decode( wp_unslash( (string) ( $_POST['_bxc_dl'] ?? ( $posted['_bxc_dl'] ?? '' ) ) ), true ); // phpcs:ignore
			$attr   = is_array( $attr ) ? $attr : array();
			return self::store(
				array(
					'form_id'    => (int) $form->id(),
					'form_title' => method_exists( $form, 'title' ) ? (string) $form->title() : '',
					'status'     => $status,
					'page'       => $url,
					'referrer'   => (string) ( $attr['ref'] ?? '' ),
					'utm'        => (array) ( $attr['utm'] ?? array() ),
					'posted'     => $posted,
				)
			);
		} catch ( \Throwable $e ) {
			return 0;
		}
	}

	/** Campos autorizados, sin sensibles, recortados. */
	public static function extra( array $posted ): array {
		$out = array();
		foreach ( Settings::extra_fields() as $f ) {
			if ( preg_match( Settings::SENSITIVE, $f ) || ! array_key_exists( $f, $posted ) ) {
				continue;
			}
			$v = $posted[ $f ];
			$v = is_array( $v ) ? implode( ', ', array_map( 'strval', $v ) ) : (string) $v;
			$out[ $f ] = mb_substr( sanitize_textarea_field( $v ), 0, 500 );
		}
		return $out;
	}

	public static function store( array $d ): int {
		global $wpdb;
		$utm   = Tracker::utm( $d['utm'] ?? array() );
		$extra = self::extra( (array) ( $d['posted'] ?? array() ) );
		$page  = (string) ( $d['page'] ?? '' );
		$wpdb->insert(
			Installer::t( 'forms' ),
			array(
				'created_at'   => $d['created_at'] ?? current_time( 'mysql', true ),
				'form_id'      => (int) $d['form_id'],
				'form_title'   => mb_substr( sanitize_text_field( (string) $d['form_title'] ), 0, 200 ),
				'status'       => in_array( $d['status'], array( 'sent', 'failed' ), true ) ? $d['status'] : 'sent',
				'page'         => '' === $page ? '' : Tracker::clean_path( $page ),
				'referrer'     => Tracker::host( (string) ( $d['referrer'] ?? '' ) ),
				'utm_source'   => $utm['utm_source'],
				'utm_medium'   => $utm['utm_medium'],
				'utm_campaign' => $utm['utm_campaign'],
				'utm_term'     => $utm['utm_term'],
				'utm_content'  => $utm['utm_content'],
				'extra'        => $extra ? Crypto::encrypt( (string) wp_json_encode( $extra ) ) : null,
			)
		);
		$id = (int) $wpdb->insert_id;
		self::trim_extra();
		return $id;
	}

	/** Solo los 10 registros más recientes conservan información adicional. */
	public static function trim_extra(): void {
		global $wpdb;
		$t   = Installer::t( 'forms' );
		$min = (int) $wpdb->get_var( $wpdb->prepare( "SELECT MIN(id) FROM (SELECT id FROM $t ORDER BY id DESC LIMIT %d) x", self::EXTRA_KEEP ) ); // phpcs:ignore
		if ( $min ) {
			$wpdb->query( $wpdb->prepare( "UPDATE $t SET extra = NULL WHERE id < %d AND extra IS NOT NULL", $min ) ); // phpcs:ignore
		}
	}

	public static function row( array $r, bool $with_extra ): array {
		$out = array(
			'id'         => (int) $r['id'],
			'created_at' => mysql2date( 'c', $r['created_at'], false ),
			'form_id'    => (int) $r['form_id'],
			'form_title' => $r['form_title'],
			'status'     => $r['status'],
			'page'       => $r['page'],
			'referrer'   => $r['referrer'],
			'utm'        => array_filter( array( 'utm_source' => $r['utm_source'], 'utm_medium' => $r['utm_medium'], 'utm_campaign' => $r['utm_campaign'], 'utm_term' => $r['utm_term'], 'utm_content' => $r['utm_content'] ) ),
		);
		if ( $with_extra && ! empty( $r['extra'] ) ) {
			$out['extra'] = json_decode( Crypto::decrypt( (string) $r['extra'] ), true ) ?: array();
		}
		return $out;
	}
}
