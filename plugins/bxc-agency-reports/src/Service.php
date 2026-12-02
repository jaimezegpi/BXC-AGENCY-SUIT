<?php
namespace BXC\Reports;

use BXC\Core\Security\RateLimiter;

defined( 'ABSPATH' ) || exit;

/** Servicio `reports.service`: generar, previsualizar y descargar informes. */
final class Service {
	/** Volumen a partir del cual se genera en segundo plano. */
	public static function async_threshold(): int {
		return max( 1, (int) apply_filters( 'bxc_reports_async_threshold', 24 ) );
	}

	/**
	 * @param string $mode auto | inline | async
	 * @return array{version:array,async:bool}|\WP_Error
	 */
	public function generate( int $report_id, string $mode = 'auto' ): array|\WP_Error {
		$rec = Module::type()->get( $report_id );
		if ( ! $rec ) {
			return new \WP_Error( 'bxc_not_found', 'Informe no encontrado.', array( 'status' => 404 ) );
		}
		if ( 'archived' === $rec['status'] ) {
			return new \WP_Error( 'bxc_archived', 'El informe está archivado. Restáurelo para generarlo.', array( 'status' => 409 ) );
		}
		if ( ! Pdf::available() ) {
			return new \WP_Error( 'bxc_pdf_unavailable', 'El motor PDF no está disponible en este servidor.', array( 'status' => 500 ) );
		}
		$pending = $this->pending( $report_id );
		if ( $pending ) {
			return new \WP_Error( 'bxc_busy', 'Ya hay una generación en curso para este informe.', array( 'status' => 409, 'version' => $pending ) );
		}
		if ( ! RateLimiter::hit( 'reportsgen:' . get_current_user_id(), 30 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas generaciones seguidas. Espere un minuto.', array( 'status' => 429 ) );
		}
		$def   = Builder::definition( $rec );
		$async = 'async' === $mode || ( 'auto' === $mode && Builder::weight( $def ) > self::async_threshold() );
		$per   = Period::resolve( $def['period'] );
		$vid   = Versions::create( $report_id, $def, get_current_user_id(), $async ? 'async' : 'inline', (int) $rec['client_id'], $rec['title'], $per );
		if ( is_wp_error( $vid ) ) {
			return $vid;
		}
		if ( $async ) {
			bxc_core_service( 'scheduler' )->enqueue( 'reports.generate', array( 'version_id' => $vid ) );
			return array( 'version' => Versions::get( $vid ), 'async' => true );
		}
		$r = Generator::run( $vid );
		if ( is_wp_error( $r ) ) {
			return $r;
		}
		return array( 'version' => $r, 'async' => false );
	}

	public function pending( int $report_id ): ?array {
		global $wpdb;
		Versions::reap();
		$id = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT id FROM ' . Installer::t() . " WHERE report_id = %d AND status IN ('queued','running') ORDER BY id DESC LIMIT 1", $report_id ) ); // phpcs:ignore
		return $id ? Versions::get( $id ) : null;
	}

	/** Vista previa (no se guarda): datos actuales con la definición recibida. */
	public function preview( array $input ): string|\WP_Error {
		if ( ! RateLimiter::hit( 'reportsprev:' . get_current_user_id(), 40 ) ) {
			return new \WP_Error( 'bxc_rate_limited', 'Demasiadas vistas previas seguidas. Espere un minuto.', array( 'status' => 429 ) );
		}
		$base = array();
		if ( ! empty( $input['report_id'] ) ) {
			$base = Module::type()->get( (int) $input['report_id'] );
			if ( ! $base ) {
				return new \WP_Error( 'bxc_not_found', 'Informe no encontrado.', array( 'status' => 404 ) );
			}
		}
		$rec = array_merge( (array) $base, array_intersect_key( $input, array_flip( array( 'title', 'subtitle', 'report_type', 'template', 'period', 'sections', 'branding', 'client_id' ) ) ) );
		if ( empty( $rec['sections'] ) ) {
			$rec['sections'] = Templates::default_sections( (string) ( $rec['report_type'] ?? 'executive' ) );
		}
		if ( ! empty( $rec['client_id'] ) && ! bxc_core_service( 'clients' )->exists( (int) $rec['client_id'] ) ) {
			$rec['client_id'] = 0;
		}
		$def               = Builder::definition( $rec );
		[ $snap, $images ] = Builder::snapshot( $def, get_current_user_id(), null, true );
		return Renderer::html( $snap, 'screen', $images );
	}

	/** @return array{bytes:string,mime:string,filename:string}|\WP_Error */
	public function file( int $version_id, string $kind ): array|\WP_Error {
		$r = Versions::raw( $version_id );
		if ( ! $r || 'done' !== $r['status'] ) {
			return new \WP_Error( 'bxc_not_found', 'Versión no disponible.', array( 'status' => 404 ) );
		}
		$mid  = (int) ( 'pdf' === $kind ? $r['pdf_media_id'] : $r['html_media_id'] );
		$path = $mid ? bxc_core_service( 'media' )->path( $mid ) : null;
		if ( ! $path || ! is_readable( $path ) ) {
			return new \WP_Error( 'bxc_not_found', 'El archivo de esta versión ya no existe.', array( 'status' => 404 ) );
		}
		$name = ( sanitize_title( $r['title'] ) ?: 'informe' ) . '-v' . (int) $r['version'] . '.' . ( 'pdf' === $kind ? 'pdf' : 'html' );
		return array( 'bytes' => (string) file_get_contents( $path ), 'mime' => 'pdf' === $kind ? 'application/pdf' : 'text/html; charset=utf-8', 'filename' => $name ); // phpcs:ignore
	}
}
