<?php
namespace BXC\Reports;

use BXC\Core\Frontend\Router;

defined( 'ABSPATH' ) || exit;

/** Genera una versión: instantánea → HTML (web y PDF) → PDF → medios privados → avisos. */
final class Generator {
	public const MAX_ATTEMPTS = 2;

	public static function run( int $version_id, int $attempt = 1 ): array|\WP_Error {
		$row = Versions::raw( $version_id );
		if ( ! $row || ! in_array( $row['status'], array( 'queued', 'running' ), true ) ) {
			return new \WP_Error( 'bxc_not_found', 'Versión no encontrada o ya procesada.', array( 'status' => 404 ) );
		}
		$report = Module::type()->get( (int) $row['report_id'] );
		if ( ! $report ) {
			Versions::update( $version_id, array( 'status' => 'error', 'error' => 'El informe fue eliminado.', 'finished_at' => current_time( 'mysql', true ) ) );
			return new \WP_Error( 'bxc_not_found', 'El informe fue eliminado.', array( 'status' => 404 ) );
		}
		$user_id = (int) $row['user_id'];
		$prev    = get_current_user_id();
		$start   = microtime( true );
		Versions::update( $version_id, array( 'status' => 'running' ) );
		// Se genera con los permisos de quien lo pidió (también en segundo plano).
		wp_set_current_user( $user_id );
		try {
			$def              = json_decode( (string) $row['definition'], true ) ?: Builder::definition( $report );
			[ $snap, $images ] = Builder::snapshot( $def, $user_id, (int) $row['version'] );
			$html_pdf         = Renderer::html( $snap, 'pdf', $images );
			$html_web         = Renderer::html( $snap, 'screen', $images );
			unset( $images );
			$pdf = Pdf::render( $html_pdf, array( 'title' => $snap['report']['title'], 'author' => $snap['branding']['agency_name'] ) );
			if ( is_wp_error( $pdf ) ) {
				throw new \RuntimeException( $pdf->get_error_message() );
			}
			$base  = sanitize_file_name( sanitize_title( $snap['report']['title'] ) ?: 'informe' ) . '-v' . (int) $row['version'];
			$media = bxc_core_service( 'media' );
			$meta  = array( 'module' => Module::ID, 'client_id' => (int) ( $snap['client']['id'] ?? 0 ), 'visibility' => 'private', 'title' => $snap['report']['title'] . ' v' . (int) $row['version'] );
			$hid   = $media->store_contents( $html_web, $base . '.html', $meta );
			$pid   = $media->store_contents( $pdf['bytes'], $base . '.pdf', $meta );
			if ( is_wp_error( $hid ) || is_wp_error( $pid ) ) {
				foreach ( array( $hid, $pid ) as $m ) {
					if ( ! is_wp_error( $m ) ) {
						$media->delete( (int) $m );
					}
				}
				throw new \RuntimeException( 'No se pudieron guardar los archivos generados.' );
			}
			Versions::update(
				$version_id,
				array(
					'status'        => 'done',
					'snapshot'      => wp_json_encode( Builder::storable( $snap ) ),
					'data_as_of'    => $snap['data_as_of'] ? gmdate( 'Y-m-d H:i:s', strtotime( $snap['data_as_of'] ) ) : null,
					'html_media_id' => (int) $hid,
					'pdf_media_id'  => (int) $pid,
					'pdf_pages'     => $pdf['pages'],
					'pdf_size'      => strlen( $pdf['bytes'] ),
					'error'         => null,
					'duration_ms'   => (int) round( ( microtime( true ) - $start ) * 1000 ),
					'finished_at'   => current_time( 'mysql', true ),
				)
			);
		} catch ( \Throwable $e ) {
			wp_set_current_user( $prev );
			$retry = $attempt < self::MAX_ATTEMPTS && 'async' === $row['mode'] && ! str_starts_with( $e->getMessage(), 'No se pudo generar el PDF' );
			Versions::update( $version_id, $retry ? array( 'status' => 'queued' ) : array( 'status' => 'error', 'error' => mb_substr( $e->getMessage(), 0, 250 ), 'finished_at' => current_time( 'mysql', true ), 'duration_ms' => (int) round( ( microtime( true ) - $start ) * 1000 ) ) );
			\BXC\Core\Audit\ErrorLog::write( 'error', Module::ID, sprintf( 'Informe #%d v%d: %s', $row['report_id'], $row['version'], $e->getMessage() ) );
			if ( ! $retry ) {
				self::notify( $report, (int) $row['version'], $user_id, false, $e->getMessage() );
			}
			return new \WP_Error( 'bxc_report_failed', 'No se pudo generar el informe: ' . $e->getMessage(), array( 'status' => 500, 'retry' => $retry ) );
		}
		wp_set_current_user( $prev );
		update_post_meta( (int) $report['id'], '_bxc_status', 'ready' );
		clean_post_cache( (int) $report['id'] );
		bxc_core_service( 'summary' )->invalidate( Module::ID );
		bxc_core_service( 'audit' )->log( Module::ID, 'generated', sprintf( 'Informe generado: %s (versión %d).', $report['title'], $row['version'] ), 'bxc_report', (int) $report['id'], array( 'version' => (int) $row['version'], 'version_id' => $version_id, 'user_id' => $user_id ) );
		bxc_core_service( 'events' )->emit( 'report.generated', array( 'id' => (int) $report['id'], 'version' => (int) $row['version'], 'version_id' => $version_id, 'client_id' => (int) $report['client_id'], 'campaign_id' => (int) $report['campaign_id'], 'user_id' => $user_id ) );
		self::notify( $report, (int) $row['version'], $user_id, true );
		Versions::retention( (int) $report['id'] );
		return Versions::get( $version_id );
	}

	private static function notify( array $report, int $version, int $user_id, bool $ok, string $error = '' ): void {
		bxc_core_service( 'notifications' )->notify(
			array(
				'module'    => Module::ID,
				'level'     => $ok ? 'success' : 'warning',
				'title'     => $ok ? 'Informe listo: ' . $report['title'] : 'Error al generar informe: ' . $report['title'],
				'message'   => $ok ? sprintf( 'La versión %d está disponible para descargar.', $version ) : $error,
				'link'      => '/' . Router::base() . '/reports/' . (int) $report['id'],
				'user_ids'  => array( $user_id ),
				'group_key' => 'reports:' . (int) $report['id'],
			)
		);
	}
}
