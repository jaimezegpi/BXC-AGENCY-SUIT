<?php
namespace BXC\Core\Media;

use BXC\Core\Audit\AuditLogger;
use BXC\Core\Contracts\MediaContract;
use BXC\Core\Events\EventBus;
use BXC\Core\Install\Schema;
use BXC\Core\Install\Settings;
use BXC\Core\Security\Crypto;

defined( 'ABSPATH' ) || exit;

/**
 * Media Manager: archivos generados por los módulos (imágenes, ZIP, PDF, HTML…).
 * - Privados: uploads/bxc-agency/… protegidos; se sirven por /{base}/file/{id} con control de capacidad.
 * - Públicos: uploads/bxc-agency-public/… con nombre aleatorio no adivinable.
 * Las miniaturas se generan al guardar, nunca al listar.
 */
final class MediaManager implements MediaContract {
	public const MAX_IMAGE_EDGE = 2560;
	public const THUMB_EDGE     = 480;
	private const IMAGE_MIMES   = array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' );
	private const ALLOWED_EXT   = array( 'jpg', 'jpeg', 'png', 'gif', 'webp', 'svg', 'zip', 'pdf', 'html', 'htm', 'csv', 'json', 'txt', 'vcf', 'mp4', 'webm', 'mov', 'mp3', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'odt', 'ods', 'odp', 'ai', 'eps', 'psd' );

	/** Extensiones permitidas (filtrable con bxc_core_media_allowed_ext; nunca ejecutables). */
	public static function allowed_ext(): array {
		$ext = (array) apply_filters( 'bxc_core_media_allowed_ext', self::ALLOWED_EXT );
		return array_values( array_diff( array_map( 'strtolower', $ext ), array( 'php', 'phtml', 'phar', 'php3', 'php4', 'php5', 'php7', 'pht', 'exe', 'sh', 'js', 'cgi', 'pl', 'py', 'htaccess', 'shtml' ) ) );
	}

	public function __construct( private EventBus $events, private AuditLogger $audit ) {}

	private function base_dir( string $visibility ): array {
		$up   = wp_upload_dir( null, false );
		$name = 'public' === $visibility ? 'bxc-agency-public' : 'bxc-agency';
		$dir  = trailingslashit( $up['basedir'] ) . $name;
		if ( ! is_dir( $dir ) ) {
			wp_mkdir_p( $dir );
		}
		if ( 'private' === $visibility && ! file_exists( $dir . '/.htaccess' ) ) {
			file_put_contents( $dir . '/.htaccess', "Require all denied\nDeny from all\n" ); // phpcs:ignore
		}
		if ( ! file_exists( $dir . '/index.php' ) ) {
			file_put_contents( $dir . '/index.php', "<?php // Silence is golden.\n" ); // phpcs:ignore
		}
		return array( $dir, trailingslashit( $up['baseurl'] ) . $name );
	}

	public function store_contents( string $contents, string $filename, array $meta ): int|\WP_Error {
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$tmp = wp_tempnam( $filename );
		if ( ! $tmp || false === file_put_contents( $tmp, $contents ) ) { // phpcs:ignore
			return new \WP_Error( 'bxc_media_tmp', 'No se pudo escribir el archivo temporal.' );
		}
		$meta['filename'] = $filename;
		$id               = $this->store_file( $tmp, $meta, true );
		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}
		return $id;
	}

	public function store_file( string $source_path, array $meta, bool $move = false ): int|\WP_Error {
		global $wpdb;
		if ( ! is_readable( $source_path ) ) {
			return new \WP_Error( 'bxc_media_source', 'Archivo de origen no disponible.' );
		}
		$module     = sanitize_key( (string) ( $meta['module'] ?? '' ) );
		$visibility = 'public' === ( $meta['visibility'] ?? 'private' ) ? 'public' : 'private';
		$filename   = sanitize_file_name( (string) ( $meta['filename'] ?? basename( $source_path ) ) );
		$ext        = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( '' === $module ) {
			return new \WP_Error( 'bxc_media_module', 'Debe indicar el módulo propietario.' );
		}
		if ( ! in_array( $ext, self::allowed_ext(), true ) ) {
			return new \WP_Error( 'bxc_media_type', 'Tipo de archivo no permitido.' );
		}
		// SVG/HTML públicos se sirven desde el mismo dominio: solo se permiten si los generó el propio sistema.
		if ( 'public' === $visibility && in_array( $ext, array( 'svg', 'html', 'htm' ), true ) && empty( $meta['trusted_generated'] ) ) {
			$visibility = 'private';
		}
		$mime = $this->detect_mime( $source_path, $ext );
		if ( in_array( $ext, array( 'jpg', 'jpeg', 'png', 'gif', 'webp' ), true ) && ! in_array( $mime, self::IMAGE_MIMES, true ) ) {
			return new \WP_Error( 'bxc_media_mismatch', 'El contenido no coincide con la extensión de imagen.' );
		}

		[ $base ] = $this->base_dir( $visibility );
		$rel_dir  = $module . '/' . gmdate( 'Y/m' );
		wp_mkdir_p( $base . '/' . $rel_dir );
		$stem     = sanitize_title( pathinfo( $filename, PATHINFO_FILENAME ) ) ?: 'archivo';
		$stored   = $rel_dir . '/' . substr( $stem, 0, 60 ) . '-' . strtolower( Crypto::token( 9 ) ) . '.' . $ext;
		$dest     = $base . '/' . $stored;

		$ok = $move ? @rename( $source_path, $dest ) || @copy( $source_path, $dest ) : @copy( $source_path, $dest ); // phpcs:ignore
		if ( ! $ok ) {
			return new \WP_Error( 'bxc_media_write', 'No se pudo guardar el archivo.' );
		}
		// rename() conserva los permisos del temporal de PHP (0600): el servidor web respondería 403.
		self::fix_perms( $dest );

		$width = $height = 0;
		$thumb = '';
		if ( in_array( $mime, self::IMAGE_MIMES, true ) ) {
			[ $width, $height, $thumb ] = $this->process_image( $dest, $base, $stored );
		}
		$wpdb->insert(
			Schema::table( 'media' ),
			array(
				'module'     => $module,
				'client_id'  => absint( $meta['client_id'] ?? 0 ),
				'title'      => sanitize_text_field( (string) ( $meta['title'] ?? $filename ) ),
				'visibility' => $visibility,
				'file_path'  => $stored,
				'thumb_path' => $thumb,
				'mime'       => $mime,
				'size'       => (int) filesize( $dest ),
				'width'      => $width,
				'height'     => $height,
				'created_at' => current_time( 'mysql', true ),
				'created_by' => get_current_user_id(),
			)
		);
		$id = (int) $wpdb->insert_id;
		$this->events->emit( 'media.created', array( 'media_id' => $id, 'module' => $module ) );
		return $id;
	}

	private function detect_mime( string $path, string $ext ): string {
		$finfo = function_exists( 'finfo_open' ) ? finfo_open( FILEINFO_MIME_TYPE ) : false;
		$mime  = $finfo ? (string) finfo_file( $finfo, $path ) : '';
		if ( $finfo ) {
			finfo_close( $finfo );
		}
		if ( 'svg' === $ext ) {
			return 'image/svg+xml';
		}
		return $mime ?: ( wp_check_filetype( 'x.' . $ext )['type'] ?: 'application/octet-stream' );
	}

	/** Optimiza (redimensiona y recomprime) y genera miniatura. @return array{0:int,1:int,2:string} */
	private function process_image( string $dest, string $base, string $stored ): array {
		$editor = wp_get_image_editor( $dest );
		if ( is_wp_error( $editor ) ) {
			$size = @getimagesize( $dest ); // phpcs:ignore
			return array( (int) ( $size[0] ?? 0 ), (int) ( $size[1] ?? 0 ), '' );
		}
		$size = $editor->get_size();
		if ( $size['width'] > self::MAX_IMAGE_EDGE || $size['height'] > self::MAX_IMAGE_EDGE ) {
			$editor->resize( self::MAX_IMAGE_EDGE, self::MAX_IMAGE_EDGE, false );
			$editor->set_quality( 82 );
			$editor->save( $dest );
			self::fix_perms( $dest );
			$size = $editor->get_size();
		}
		$thumb_rel = preg_replace( '/\.(\w+)$/', '-thumb.$1', $stored );
		$thumb     = wp_get_image_editor( $dest );
		if ( ! is_wp_error( $thumb ) ) {
			$thumb->resize( self::THUMB_EDGE, self::THUMB_EDGE, false );
			$thumb->set_quality( 78 );
			$saved = $thumb->save( $base . '/' . $thumb_rel );
			if ( is_wp_error( $saved ) ) {
				$thumb_rel = '';
			} else {
				self::fix_perms( $base . '/' . $thumb_rel );
			}
		} else {
			$thumb_rel = '';
		}
		return array( (int) $size['width'], (int) $size['height'], (string) $thumb_rel );
	}

	public function get( int $id ): ?array {
		global $wpdb;
		$t   = Schema::table( 'media' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		return $row ? $this->format( $row ) : null;
	}

	private function format( array $r ): array {
		$r['id']        = (int) $r['id'];
		$r['client_id'] = (int) $r['client_id'];
		$r['size']      = (int) $r['size'];
		$r['url']       = $this->url_for( $r, 'original' );
		$r['thumb_url'] = $r['thumb_path'] ? $this->url_for( $r, 'thumb' ) : '';
		$r['download']  = $this->url_for( $r, 'download' );
		unset( $r['file_path'], $r['thumb_path'] );
		return $r;
	}

	private function url_for( array $r, string $variant ): string {
		if ( 'public' === $r['visibility'] && 'download' !== $variant ) {
			[ , $url ] = $this->base_dir( 'public' );
			return $url . '/' . ( 'thumb' === $variant && $r['thumb_path'] ? $r['thumb_path'] : $r['file_path'] );
		}
		return home_url( '/' . Settings::get( 'base_slug' ) . '/file/' . (int) $r['id'] . '/' . $variant );
	}

	public function url( int $id, string $variant = 'original' ): string {
		global $wpdb;
		$t   = Schema::table( 'media' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		return $row ? $this->url_for( $row, $variant ) : '';
	}

	/** Ruta absoluta del archivo (uso interno: descargas, ZIP). */
	public function path( int $id, string $variant = 'original' ): ?string {
		global $wpdb;
		$t   = Schema::table( 'media' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT visibility, file_path, thumb_path FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return null;
		}
		[ $base ] = $this->base_dir( $row['visibility'] );
		$rel      = 'thumb' === $variant && $row['thumb_path'] ? $row['thumb_path'] : $row['file_path'];
		$path     = realpath( $base . '/' . $rel );
		return $path && str_starts_with( $path, realpath( $base ) ) ? $path : null;
	}

	/**
	 * Cambia la visibilidad moviendo original y miniatura entre directorios.
	 * SVG/HTML no pueden hacerse públicos (riesgo XSS) salvo generados por el sistema.
	 */
	public function set_visibility( int $id, string $visibility, bool $trusted_generated = false ): bool|\WP_Error {
		global $wpdb;
		$t   = Schema::table( 'media' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ), ARRAY_A ); // phpcs:ignore
		if ( ! $row ) {
			return new \WP_Error( 'bxc_not_found', 'Archivo no encontrado.', array( 'status' => 404 ) );
		}
		$visibility = 'public' === $visibility ? 'public' : 'private';
		if ( $row['visibility'] === $visibility ) {
			return true;
		}
		$ext = strtolower( pathinfo( $row['file_path'], PATHINFO_EXTENSION ) );
		if ( 'public' === $visibility && in_array( $ext, array( 'svg', 'html', 'htm' ), true ) && ! $trusted_generated ) {
			return new \WP_Error( 'bxc_media_unsafe', 'Este tipo de archivo no puede publicarse por seguridad.', array( 'status' => 400 ) );
		}
		[ $from ] = $this->base_dir( $row['visibility'] );
		[ $to ]   = $this->base_dir( $visibility );
		foreach ( array_filter( array( $row['file_path'], $row['thumb_path'] ) ) as $rel ) {
			wp_mkdir_p( dirname( $to . '/' . $rel ) );
			if ( file_exists( $from . '/' . $rel ) && ! @rename( $from . '/' . $rel, $to . '/' . $rel ) ) { // phpcs:ignore
				return new \WP_Error( 'bxc_media_write', 'No se pudo mover el archivo.' );
			}
			self::fix_perms( $to . '/' . $rel );
		}
		$wpdb->update( $t, array( 'visibility' => $visibility ), array( 'id' => $id ) );
		return true;
	}

	/** Permisos de archivo como los de WordPress (los de la carpeta sin ejecución), siempre legibles por el servidor web. */
	private static function fix_perms( string $file ): void {
		if ( ! file_exists( $file ) ) {
			return;
		}
		$stat  = @stat( dirname( $file ) ); // phpcs:ignore
		$perms = ( $stat ? ( $stat['mode'] & 0000666 ) : 0644 ) | 0444;
		@chmod( $file, $perms ); // phpcs:ignore
	}

	/** Repara permisos de los archivos públicos ya guardados (subidos con 0600 antes de 1.3.1). @return int archivos revisados */
	public static function repair_public_permissions(): int {
		$up  = wp_upload_dir( null, false );
		$dir = trailingslashit( $up['basedir'] ) . 'bxc-agency-public';
		if ( ! is_dir( $dir ) ) {
			return 0;
		}
		$n  = 0;
		$it = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $dir, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $it as $f ) {
			if ( $f->isDir() ) {
				@chmod( $f->getPathname(), ( $f->getPerms() & 0777 ) | 0555 ); // phpcs:ignore
				continue;
			}
			self::fix_perms( $f->getPathname() );
			++$n;
		}
		return $n;
	}

	public function rename( int $id, string $title ): bool {
		global $wpdb;
		return false !== $wpdb->update( Schema::table( 'media' ), array( 'title' => sanitize_text_field( $title ) ), array( 'id' => $id ) );
	}

	public function delete( int $id ): bool {
		global $wpdb;
		$item = $this->get( $id );
		if ( ! $item ) {
			return false;
		}
		foreach ( array( 'original', 'thumb' ) as $v ) {
			$p = $this->path( $id, $v );
			if ( $p && file_exists( $p ) ) {
				wp_delete_file( $p );
			}
		}
		$wpdb->delete( Schema::table( 'media' ), array( 'id' => $id ), array( '%d' ) );
		$this->audit->log( 'core', 'media_deleted', sprintf( 'Archivo eliminado: %s', $item['title'] ), 'media', $id );
		$this->events->emit( 'media.deleted', array( 'media_id' => $id, 'module' => $item['module'] ) );
		return true;
	}

	public function query( array $f, int $limit, int $offset ): array {
		global $wpdb;
		$t     = Schema::table( 'media' );
		$where = array( '1=1' );
		$args  = array();
		if ( ! empty( $f['module'] ) ) {
			$where[] = 'module = %s';
			$args[]  = (string) $f['module'];
		}
		if ( ! empty( $f['modules'] ) ) {
			$mods    = array_map( 'sanitize_key', (array) $f['modules'] );
			$where[] = 'module IN (' . implode( ',', array_fill( 0, count( $mods ), '%s' ) ) . ')';
			$args    = array_merge( $args, $mods );
		}
		if ( ! empty( $f['client_id'] ) ) {
			$where[] = 'client_id = %d';
			$args[]  = (int) $f['client_id'];
		}
		if ( ! empty( $f['type'] ) ) {
			$where[] = 'mime LIKE %s';
			$args[]  = $wpdb->esc_like( (string) $f['type'] ) . '%';
		}
		if ( ! empty( $f['search'] ) ) {
			$where[] = 'title LIKE %s';
			$args[]  = '%' . $wpdb->esc_like( (string) $f['search'] ) . '%';
		}
		$w     = implode( ' AND ', $where );
		$total = (int) $wpdb->get_var( $args ? $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE $w", $args ) : "SELECT COUNT(*) FROM $t WHERE $w" ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE $w ORDER BY id DESC LIMIT %d OFFSET %d", array_merge( $args, array( $limit, $offset ) ) ), ARRAY_A ); // phpcs:ignore
		return array( array_map( array( $this, 'format' ), $rows ?: array() ), $total );
	}

	/** Sirve un archivo privado tras comprobar permisos (llamado por el Router). */
	public function serve( int $id, string $variant ): void {
		$item = $this->get( $id );
		$path = $item ? $this->path( $id, 'thumb' === $variant ? 'thumb' : 'original' ) : null;
		if ( ! $item || ! $path || ! is_readable( $path ) ) {
			status_header( 404 );
			exit;
		}
		$inline_ok = in_array( $item['mime'], self::IMAGE_MIMES, true ) || in_array( $item['mime'], array( 'application/pdf', 'video/mp4', 'video/webm' ), true );
		$name      = sanitize_file_name( $item['title'] ?: basename( $path ) );
		if ( ! str_contains( $name, '.' ) ) {
			$name .= '.' . pathinfo( $path, PATHINFO_EXTENSION );
		}
		nocache_headers();
		header( 'Content-Type: ' . ( $inline_ok ? $item['mime'] : 'application/octet-stream' ) );
		header( 'Content-Length: ' . filesize( $path ) );
		header( 'X-Content-Type-Options: nosniff' );
		header( "Content-Security-Policy: default-src 'none'; img-src 'self'; style-src 'unsafe-inline'; sandbox" );
		header( sprintf( 'Content-Disposition: %s; filename="%s"', ( $inline_ok && 'download' !== $variant ) ? 'inline' : 'attachment', $name ) );
		readfile( $path ); // phpcs:ignore
		exit;
	}
}
