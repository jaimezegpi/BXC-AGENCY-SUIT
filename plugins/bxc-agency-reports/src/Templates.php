<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Diseños de informe (presentación) y estructuras por tipo de informe (secciones por defecto).
 * Las plantillas personalizadas (estructura + diseño + marca) se guardan en la opción bxc_reports_templates.
 */
final class Templates {
	public const OPTION  = 'bxc_reports_templates';
	public const DESIGNS = array(
		'executive'  => array( 'label' => 'Ejecutiva', 'description' => 'Sobria, para dirección: indicadores grandes y pocos detalles.', 'primary' => '#1f3a5f', 'accent' => '#2f80ed', 'density' => 'airy', 'cover' => 'band' ),
		'technical'  => array( 'label' => 'Técnica', 'description' => 'Densa, con tablas completas y datos de detalle.', 'primary' => '#263238', 'accent' => '#00897b', 'density' => 'dense', 'cover' => 'plain' ),
		'marketing'  => array( 'label' => 'Marketing', 'description' => 'Visual, con color de marca y gráficos destacados.', 'primary' => '#6a1b9a', 'accent' => '#f4511e', 'density' => 'airy', 'cover' => 'full' ),
		'monitoring' => array( 'label' => 'Monitoreo', 'description' => 'Orientada a estado de servicio: semáforos y disponibilidad.', 'primary' => '#1b5e20', 'accent' => '#2e7d32', 'density' => 'normal', 'cover' => 'band' ),
		'custom'     => array( 'label' => 'Personalizada', 'description' => 'Usa los colores de marca definidos en el informe.', 'primary' => '#1f3a5f', 'accent' => '#2f80ed', 'density' => 'normal', 'cover' => 'band' ),
	);

	/** Diseño aplicable a un informe: base del diseño + colores de marca si los hay. */
	public static function design( string $key, array $branding = array() ): array {
		$d = self::DESIGNS[ $key ] ?? self::DESIGNS['executive'];
		if ( ! empty( $branding['primary'] ) ) {
			$d['primary'] = $branding['primary'];
		}
		if ( ! empty( $branding['accent'] ) ) {
			$d['accent'] = $branding['accent'];
		}
		return $d + array( 'key' => $key );
	}

	private static function data( string $source, string $display = 'all', string $title = '' ): array {
		return array( 'type' => 'data', 'source' => $source, 'display' => $display, 'title' => $title );
	}

	/** Secciones por defecto para cada tipo de informe. */
	public static function default_sections( string $type ): array {
		$summary = array( 'type' => 'summary', 'title' => 'Resumen ejecutivo' );
		$concl   = array( 'type' => 'conclusions', 'title' => 'Conclusiones y próximos pasos', 'content' => '' );
		$map     = array(
			'executive'    => array( $summary, self::data( 'dataviewer.traffic', 'kpis' ), self::data( 'dataviewer.forms', 'kpis' ), self::data( 'timeup.availability', 'kpis' ), self::data( 'tasks.progress', 'kpis' ), self::data( 'campaigns.list', 'table' ), $concl ),
			'campaign'     => array( $summary, self::data( 'campaigns.overview' ), self::data( 'dataviewer.sources' ), self::data( 'emms.summary' ), self::data( 'qr.summary', 'kpis' ), self::data( 'url.summary' ), self::data( 'dataviewer.forms' ), self::data( 'tasks.progress', 'kpis' ), $concl ),
			'email'        => array( $summary, self::data( 'emms.summary' ), self::data( 'dataviewer.sources', 'table' ), $concl ),
			'qr'           => array( $summary, self::data( 'qr.summary' ), self::data( 'dataviewer.sources', 'table' ), $concl ),
			'traffic'      => array( $summary, self::data( 'dataviewer.traffic' ), self::data( 'dataviewer.sources' ), $concl ),
			'conversions'  => array( $summary, self::data( 'dataviewer.forms' ), self::data( 'dataviewer.sources', 'table' ), self::data( 'dataviewer.traffic', 'kpis' ), $concl ),
			'forms'        => array( $summary, self::data( 'dataviewer.forms' ), $concl ),
			'monitoring'   => array( $summary, self::data( 'timeup.availability' ), self::data( 'timeup.incidents' ), self::data( 'dataviewer.activity', 'kpis' ), $concl ),
			'availability' => array( $summary, self::data( 'timeup.availability' ), $concl ),
			'activity'     => array( $summary, self::data( 'dataviewer.activity' ), self::data( 'tasks.progress' ), $concl ),
			'custom'       => array( $summary, array( 'type' => 'text', 'title' => 'Introducción', 'content' => '' ), $concl ),
		);
		return $map[ $type ] ?? $map['custom'];
	}

	/** Diseño recomendado por tipo. */
	public static function default_design( string $type ): string {
		return array( 'monitoring' => 'monitoring', 'availability' => 'monitoring', 'activity' => 'technical', 'email' => 'marketing', 'qr' => 'marketing', 'campaign' => 'marketing' )[ $type ] ?? 'executive';
	}

	/* ------------------------------------------------------------ Plantillas personalizadas */

	public static function custom(): array {
		return (array) get_option( self::OPTION, array() );
	}

	public static function get( string $id ): ?array {
		return self::custom()[ $id ] ?? null;
	}

	public static function save( array $in, string $id = '' ): array|\WP_Error {
		$name = sanitize_text_field( (string) ( $in['name'] ?? '' ) );
		if ( '' === $name ) {
			return new \WP_Error( 'bxc_invalid', 'La plantilla necesita un nombre.', array( 'status' => 400, 'field' => 'name' ) );
		}
		$all = self::custom();
		if ( '' !== $id && ! isset( $all[ $id ] ) ) {
			return new \WP_Error( 'bxc_not_found', 'Plantilla no encontrada.', array( 'status' => 404 ) );
		}
		if ( '' === $id && count( $all ) >= 50 ) {
			return new \WP_Error( 'bxc_limit', 'Máximo 50 plantillas.', array( 'status' => 400 ) );
		}
		$id          = $id ?: 'tpl_' . strtolower( wp_generate_password( 10, false ) );
		$type        = (string) ( $in['report_type'] ?? 'custom' );
		$all[ $id ]  = array(
			'id'          => $id,
			'name'        => $name,
			'description' => sanitize_text_field( (string) ( $in['description'] ?? '' ) ),
			'report_type' => isset( Module::TYPES[ $type ] ) ? $type : 'custom',
			'design'      => isset( self::DESIGNS[ $in['design'] ?? '' ] ) ? $in['design'] : 'executive',
			'sections'    => Sections::sanitize( $in['sections'] ?? array() ),
			'branding'    => Sections::sanitize_branding( $in['branding'] ?? array() ),
			'updated_at'  => gmdate( 'c' ),
			'updated_by'  => get_current_user_id(),
		);
		update_option( self::OPTION, $all, false );
		bxc_core_service( 'audit' )->log( Module::ID, 'template_saved', 'Plantilla de informe guardada: ' . $name, 'bxc_report_template', $id );
		return $all[ $id ];
	}

	public static function delete( string $id ): bool {
		$all = self::custom();
		if ( ! isset( $all[ $id ] ) ) {
			return false;
		}
		$name = $all[ $id ]['name'];
		unset( $all[ $id ] );
		update_option( self::OPTION, $all, false );
		bxc_core_service( 'audit' )->log( Module::ID, 'template_deleted', 'Plantilla de informe eliminada: ' . $name, 'bxc_report_template', $id );
		return true;
	}

	/** Catálogo para la interfaz: diseños + estructuras por tipo + plantillas personalizadas. */
	public static function catalog(): array {
		$types = array();
		foreach ( Module::TYPES as $k => $label ) {
			$types[] = array( 'key' => $k, 'label' => $label, 'design' => self::default_design( $k ), 'sections' => Sections::sanitize( self::default_sections( $k ) ) );
		}
		$designs = array();
		foreach ( self::DESIGNS as $k => $d ) {
			$designs[] = array( 'key' => $k ) + $d;
		}
		return array( 'designs' => $designs, 'types' => $types, 'custom' => array_values( self::custom() ) );
	}
}
