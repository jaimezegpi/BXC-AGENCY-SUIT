<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Formularios y comercio en el servidor, mediante los hooks oficiales de cada plugin (solo lectura, nunca alteran el envío).
 * Cada envío correcto registra el evento de conversión `lead` (o `purchase`) con la atribución de la sesión y,
 * si la captura de leads está activa, guarda los datos personales cifrados (Leads).
 * Cualquier error se registra y se descarta: nunca interrumpe al formulario.
 */
final class Integrations {
	public static function boot(): void {
		$on = Settings::get( 'lead_sources' );
		if ( ! empty( $on['cf7'] ) ) {
			add_action( 'wpcf7_mail_sent', array( self::class, 'cf7' ), 20 );
		}
		if ( ! empty( $on['wpforms'] ) ) {
			add_action( 'wpforms_process_complete', array( self::class, 'wpforms' ), 20, 4 );
		}
		if ( ! empty( $on['gravity'] ) ) {
			add_action( 'gform_after_submission', array( self::class, 'gravity' ), 20, 2 );
		}
		if ( ! empty( $on['elementor'] ) ) {
			add_action( 'elementor_pro/forms/new_record', array( self::class, 'elementor' ), 20, 2 );
		}
		if ( ! empty( $on['ninja'] ) ) {
			add_action( 'ninja_forms_after_submission', array( self::class, 'ninja' ), 20 );
		}
		if ( ! empty( $on['fluent'] ) ) {
			add_action( 'fluentform/submission_inserted', array( self::class, 'fluent' ), 20, 3 );
		}
		if ( ! empty( $on['woo'] ) ) {
			add_action( 'woocommerce_checkout_order_processed', array( self::class, 'woo' ), 20, 1 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( self::class, 'woo' ), 20, 1 );
		}
	}

	/** Plugins de formularios detectados en el sitio (para la pantalla de ajustes). @return string[] */
	public static function detected(): array {
		$map = array(
			'cf7'       => defined( 'WPCF7_VERSION' ),
			'wpforms'   => function_exists( 'wpforms' ),
			'gravity'   => class_exists( 'GFForms' ),
			'elementor' => defined( 'ELEMENTOR_PRO_VERSION' ),
			'ninja'     => class_exists( 'Ninja_Forms' ),
			'fluent'    => defined( 'FLUENTFORM' ) || defined( 'FLUENTFORM_VERSION' ),
			'woo'       => class_exists( 'WooCommerce' ),
		);
		return array_keys( array_filter( $map ) );
	}

	/**
	 * Punto común: evento de conversión + lead.
	 * @param array<string,string> $fields nombre normalizado => valor
	 */
	public static function submission( string $source, string $ref, string $title, array $fields, array $extra = array() ): int {
		try {
			$title = mb_substr( sanitize_text_field( $title ), 0, 190 );
			Ingest::server_event(
				$extra['event'] ?? 'lead',
				array(
					'label' => $title ?: $ref,
					'value' => $extra['value'] ?? null,
					'props' => array( 'form' => $ref, 'source' => $source ),
				)
			);
			if ( ! Settings::get( 'leads' ) ) {
				return 0;
			}
			return Leads::store( $source, $ref, $title, $fields );
		} catch ( \Throwable $e ) {
			\BXC\Core\Audit\ErrorLog::write( 'error', Module::ID, sprintf( 'Integración %s: %s', $source, $e->getMessage() ) );
			return 0;
		}
	}

	/** Normaliza un mapa de campos (claves sin acentos ni símbolos, valores de texto acotados). */
	public static function normalize( array $raw ): array {
		$out = array();
		foreach ( $raw as $k => $v ) {
			$k = sanitize_key( str_replace( ' ', '_', remove_accents( (string) $k ) ) );
			if ( '' === $k || '_' === $k[0] || preg_match( '/recaptcha|captcha|turnstile|honeypot|nonce|^wpcf7|^_wp|referer/i', $k ) ) {
				continue;
			}
			if ( is_array( $v ) ) {
				$v = implode( ', ', array_map( static fn( $x ) => is_scalar( $x ) ? (string) $x : '', $v ) );
			}
			if ( ! is_scalar( $v ) ) {
				continue;
			}
			$v = trim( sanitize_textarea_field( (string) $v ) );
			if ( '' !== $v ) {
				$out[ $k ] = mb_substr( $v, 0, 1000 );
			}
		}
		return $out;
	}

	public static function cf7( $form ): void {
		if ( ! is_object( $form ) || ! method_exists( $form, 'id' ) ) {
			return;
		}
		$sub    = class_exists( 'WPCF7_Submission' ) ? \WPCF7_Submission::get_instance() : null;
		$posted = $sub && method_exists( $sub, 'get_posted_data' ) ? (array) $sub->get_posted_data() : array();
		self::submission( 'cf7', 'cf7:' . (int) $form->id(), method_exists( $form, 'title' ) ? (string) $form->title() : '', self::normalize( $posted ) );
	}

	public static function wpforms( $fields, $entry, $form_data, $entry_id = 0 ): void {
		$map = array();
		foreach ( (array) $fields as $f ) {
			if ( is_array( $f ) && isset( $f['name'] ) ) {
				$map[ $f['name'] ] = $f['value'] ?? '';
				if ( ! empty( $f['type'] ) && in_array( $f['type'], array( 'email', 'phone', 'name' ), true ) ) {
					$map[ $f['type'] ] = $f['value'] ?? '';
				}
			}
		}
		self::submission( 'wpforms', 'wpforms:' . (int) ( $form_data['id'] ?? 0 ), (string) ( $form_data['settings']['form_title'] ?? '' ), self::normalize( $map ) );
	}

	public static function gravity( $entry, $form ): void {
		$map = array();
		foreach ( (array) ( $form['fields'] ?? array() ) as $field ) {
			$label = is_object( $field ) ? (string) ( $field->adminLabel ?: $field->label ) : ''; // phpcs:ignore WordPress.NamingConventions
			$type  = is_object( $field ) ? (string) $field->type : '';
			$id    = is_object( $field ) ? (string) $field->id : '';
			if ( '' === $id ) {
				continue;
			}
			$val = '';
			if ( is_array( $field->inputs ?? null ) && $field->inputs ) {
				$parts = array();
				foreach ( $field->inputs as $in ) {
					$parts[] = (string) ( $entry[ (string) $in['id'] ] ?? '' );
				}
				$val = trim( implode( ' ', array_filter( $parts ) ) );
			} else {
				$val = (string) ( $entry[ $id ] ?? '' );
			}
			$map[ $label ?: 'field_' . $id ] = $val;
			if ( in_array( $type, array( 'email', 'phone', 'name' ), true ) ) {
				$map[ $type ] = $val;
			}
		}
		self::submission( 'gravity', 'gravity:' . (int) ( $form['id'] ?? 0 ), (string) ( $form['title'] ?? '' ), self::normalize( $map ) );
	}

	public static function elementor( $record, $handler = null ): void {
		if ( ! is_object( $record ) || ! method_exists( $record, 'get' ) ) {
			return;
		}
		$map = array();
		foreach ( (array) $record->get( 'fields' ) as $id => $f ) {
			$map[ $id ] = $f['value'] ?? '';
			if ( ! empty( $f['type'] ) && in_array( $f['type'], array( 'email', 'tel' ), true ) ) {
				$map[ 'tel' === $f['type'] ? 'phone' : 'email' ] = $f['value'] ?? '';
			}
		}
		$name = method_exists( $record, 'get_form_settings' ) ? (string) $record->get_form_settings( 'form_name' ) : '';
		$fid  = method_exists( $record, 'get_form_settings' ) ? (string) $record->get_form_settings( 'id' ) : '';
		self::submission( 'elementor', 'elementor:' . sanitize_key( $fid ), $name, self::normalize( $map ) );
	}

	public static function ninja( $data ): void {
		$map = array();
		foreach ( (array) ( $data['fields'] ?? array() ) as $f ) {
			$map[ $f['key'] ?? ( $f['label'] ?? '' ) ] = $f['value'] ?? '';
		}
		self::submission( 'ninja', 'ninja:' . (int) ( $data['form_id'] ?? 0 ), (string) ( $data['settings']['title'] ?? '' ), self::normalize( $map ) );
	}

	public static function fluent( $entry_id, $form_data, $form ): void {
		$map = array();
		foreach ( (array) $form_data as $k => $v ) {
			if ( 'names' === $k && is_array( $v ) ) {
				$map['name'] = trim( implode( ' ', array_filter( array_map( 'strval', $v ) ) ) );
				continue;
			}
			$map[ $k ] = $v;
		}
		self::submission( 'fluent', 'fluent:' . (int) ( is_object( $form ) ? $form->id : 0 ), is_object( $form ) ? (string) $form->title : '', self::normalize( $map ) );
	}

	/** Compra: evento `purchase` (valor = total) y atribución guardada en el pedido. */
	public static function woo( $order ): void {
		$order = is_object( $order ) ? $order : ( function_exists( 'wc_get_order' ) ? wc_get_order( (int) $order ) : null );
		if ( ! $order || ! method_exists( $order, 'get_id' ) || $order->get_meta( '_bxc_stats_tracked' ) ) {
			return;
		}
		$order->update_meta_data( '_bxc_stats_tracked', 1 );
		$row = Ingest::current_session();
		if ( $row ) {
			$order->update_meta_data( '_bxc_stats_attribution', wp_json_encode( array_intersect_key( $row, array_flip( array( 'channel', 'referrer', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_term', 'utm_content', 'entry_path', 'device' ) ) ) ) );
		}
		$order->save();
		$fields = array(
			'name'  => trim( $order->get_billing_first_name() . ' ' . $order->get_billing_last_name() ),
			'email' => (string) $order->get_billing_email(),
			'phone' => (string) $order->get_billing_phone(),
			'order' => (string) $order->get_order_number(),
			'total' => (string) $order->get_total(),
		);
		self::submission( 'woo', 'woo:checkout', 'Pedido #' . $order->get_order_number(), $fields, array( 'event' => 'purchase', 'value' => (float) $order->get_total() ) );
	}
}
