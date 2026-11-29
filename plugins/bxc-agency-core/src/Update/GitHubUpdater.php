<?php
namespace BXC\Core\Update;

defined( 'ABSPATH' ) || exit;

/**
 * Actualizaciones de plugins desde GitHub Releases, integradas en el actualizador nativo de WordPress
 * (Escritorio > Actualizaciones, pantalla de plugins y actualizaciones automáticas).
 *
 * Convención de publicación (la aplica .github/workflows/release.yml):
 * - Etiqueta `{slug}-v{versión}`, p. ej. `bxc-agency-core-v1.4.0`.
 * - Adjunto `{slug}-{versión}.zip` con la carpeta `{slug}/` en la raíz.
 * - En el cuerpo, opcional: `<!-- bxc-meta {"requires":"6.4","requires_php":"8.1","tested":"6.8"} -->`.
 *
 * Solo atiende plugins cuya cabecera `Update URI` es `https://github.com/{repo}`.
 * Repositorio privado: constante `BXC_GITHUB_TOKEN` (token de solo lectura de contenidos) en wp-config.php.
 *
 * Este archivo se copia en DATA-LINK (`BXC\DataLink\Updater`); build.sh comprueba que ambas copias coinciden.
 */
final class GitHubUpdater {
	public const DEFAULT_REPO = 'jaimezegpi/bxc-agency-suit';
	private const CACHE_TTL  = 6 * HOUR_IN_SECONDS;
	private const ERROR_TTL  = 15 * MINUTE_IN_SECONDS;
	private const API        = 'https://api.github.com';

	/** @var callable(string $plugin_file):bool */
	private $accepts;
	private string $repo;

	/**
	 * @param callable $accepts Recibe el archivo del plugin (`carpeta/archivo.php`) y decide si esta instancia lo gestiona.
	 */
	public function __construct( callable $accepts, ?string $repo = null ) {
		$this->accepts = $accepts;
		$repo          = $repo ?? ( defined( 'BXC_UPDATER_REPO' ) ? (string) BXC_UPDATER_REPO : self::DEFAULT_REPO );
		$this->repo    = (string) apply_filters( 'bxc_updater_repo', trim( $repo, " /\t\n" ) );
	}

	public function boot(): void {
		add_filter( 'update_plugins_github.com', array( $this, 'filter_update' ), 10, 3 );
		add_filter( 'plugins_api', array( $this, 'filter_info' ), 20, 3 );
		add_filter( 'upgrader_pre_download', array( $this, 'pre_download' ), 10, 2 );
		add_filter( 'upgrader_source_selection', array( $this, 'fix_source_dir' ), 10, 4 );
		add_filter( 'auto_update_plugin', array( $this, 'filter_auto_update' ), 10, 2 );
		add_action( 'upgrader_process_complete', array( $this, 'flush' ), 10, 0 );
		add_action( 'load-update-core.php', array( $this, 'maybe_flush_on_force_check' ) );
	}

	public function repo(): string {
		return $this->repo;
	}

	public function update_uri(): string {
		return 'https://github.com/' . $this->repo;
	}

	/** ¿Esta instancia gestiona el plugin? Requiere la Update URI del repositorio y la aceptación del dueño. */
	public function manages( string $plugin_file, array $plugin_data ): bool {
		$uri = isset( $plugin_data['UpdateURI'] ) ? untrailingslashit( strtolower( (string) $plugin_data['UpdateURI'] ) ) : '';
		return $uri === strtolower( $this->update_uri() ) && (bool) call_user_func( $this->accepts, $plugin_file );
	}

	/**
	 * Filtro `update_plugins_github.com`. Devuelve los datos de la última versión publicada o deja pasar $update.
	 *
	 * @param array|false $update
	 */
	public function filter_update( $update, $plugin_data, $plugin_file ) {
		if ( false !== $update || ! is_array( $plugin_data ) || ! $this->manages( (string) $plugin_file, $plugin_data ) ) {
			return $update;
		}
		$slug    = dirname( (string) $plugin_file );
		$release = $this->latest( $slug );
		if ( null === $release ) {
			// Sin versiones publicadas: se informa la versión instalada para que WordPress muestre el interruptor de actualizaciones automáticas.
			return array(
				'id'      => $this->update_uri(),
				'slug'    => $slug,
				'plugin'  => $plugin_file,
				'version' => (string) ( $plugin_data['Version'] ?? '' ),
				'url'     => $this->update_uri(),
				'package' => '',
			);
		}
		return array(
			'id'           => $this->update_uri(),
			'slug'         => $slug,
			'plugin'       => $plugin_file,
			'version'      => $release['version'],
			'new_version'  => $release['version'],
			'url'          => $release['url'],
			'package'      => $release['package'],
			'tested'       => $this->tested( $release['meta']['tested'] ?? '' ),
			'requires'     => $release['meta']['requires'] ?? ( $plugin_data['RequiresWP'] ?? '' ),
			'requires_php' => $release['meta']['requires_php'] ?? ( $plugin_data['RequiresPHP'] ?? '' ),
		);
	}

	/** Ventana «Ver detalles» de la versión disponible. */
	public function filter_info( $result, $action, $args ) {
		if ( 'plugin_information' !== $action || ! is_object( $args ) || empty( $args->slug ) ) {
			return $result;
		}
		$slug = sanitize_key( (string) $args->slug );
		$file = $this->file_for_slug( $slug );
		if ( null === $file ) {
			return $result;
		}
		$data    = get_plugin_data( WP_PLUGIN_DIR . '/' . $file, false, false );
		$release = $this->latest( $slug ) ?? array(
			'version'   => (string) $data['Version'],
			'url'       => $this->update_uri(),
			'published' => '',
			'package'   => '',
			'notes'     => '',
			'meta'      => array(),
		);
		return (object) array(
			'name'          => $data['Name'] ?: $slug,
			'slug'          => $slug,
			'version'       => $release['version'],
			'author'        => $data['Author'] ?? '',
			'homepage'      => $release['url'],
			'requires'      => $release['meta']['requires'] ?? ( $data['RequiresWP'] ?? '' ),
			'requires_php'  => $release['meta']['requires_php'] ?? ( $data['RequiresPHP'] ?? '' ),
			'tested'        => $this->tested( $release['meta']['tested'] ?? '' ),
			'last_updated'  => $release['published'],
			'download_link' => $release['package'],
			'sections'      => array(
				'changelog' => $this->render_notes( $release['notes'] ),
			),
		);
	}

	/**
	 * Repositorio privado: la API de adjuntos exige el token y responde con una redirección a una URL firmada temporal.
	 * Se pide la redirección con el token y se descarga la URL firmada sin él (el almacenamiento rechaza credenciales extra).
	 *
	 * @return bool|string|\WP_Error Ruta del archivo temporal, o $reply si el paquete no es de este repositorio.
	 */
	public function pre_download( $reply, $package ) {
		$prefix = self::API . '/repos/' . $this->repo . '/releases/assets/';
		if ( false !== $reply || ! is_string( $package ) || 0 !== strpos( $package, $prefix ) || '' === $this->token() ) {
			return $reply;
		}
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		$response = wp_remote_get(
			$package,
			array(
				'timeout'     => 15,
				'redirection' => 0,
				'headers'     => array(
					'Authorization'        => 'Bearer ' . $this->token(),
					'Accept'               => 'application/octet-stream',
					'X-GitHub-Api-Version' => '2022-11-28',
				),
			)
		);
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$code = (int) wp_remote_retrieve_response_code( $response );
		if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
			$location = (string) wp_remote_retrieve_header( $response, 'location' );
			return '' !== $location && wp_http_validate_url( $location ) ? download_url( $location, 300 ) : new \WP_Error( 'bxc_updater_download', 'Redirección de descarga no válida.' );
		}
		if ( 200 === $code ) {
			$tmp = wp_tempnam( basename( wp_parse_url( $package, PHP_URL_PATH ) ) . '.zip' );
			if ( false === file_put_contents( $tmp, wp_remote_retrieve_body( $response ) ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions
				return new \WP_Error( 'bxc_updater_download', 'No se pudo guardar el paquete.' );
			}
			return $tmp;
		}
		return new \WP_Error( 'bxc_updater_download', sprintf( 'GitHub respondió HTTP %d al descargar el paquete (revise BXC_GITHUB_TOKEN).', $code ) );
	}

	/** Garantiza que el paquete se descomprime en `wp-content/plugins/{slug}/`, aunque el ZIP traiga otro nombre de carpeta. */
	public function fix_source_dir( $source, $remote_source, $upgrader, $hook_extra = array() ) {
		global $wp_filesystem;
		if ( is_wp_error( $source ) || empty( $hook_extra['plugin'] ) || ! $wp_filesystem ) {
			return $source;
		}
		$file = (string) $hook_extra['plugin'];
		if ( ! $this->is_managed_file( $file ) ) {
			return $source;
		}
		$slug   = dirname( $file );
		$wanted = trailingslashit( $remote_source ) . $slug . '/';
		if ( untrailingslashit( $source ) === untrailingslashit( $wanted ) ) {
			return $source;
		}
		if ( ! $wp_filesystem->exists( trailingslashit( $source ) . basename( $file ) ) ) {
			return new \WP_Error( 'bxc_updater_package', sprintf( 'El paquete no contiene %s.', basename( $file ) ) );
		}
		return $wp_filesystem->move( $source, $wanted, true ) ? $wanted : new \WP_Error( 'bxc_updater_package', 'No se pudo preparar la carpeta del plugin.' );
	}

	/** `BXC_UPDATER_AUTO` true fuerza las actualizaciones automáticas de los plugins gestionados; false las desactiva. Sin la constante decide el usuario. */
	public function filter_auto_update( $update, $item ) {
		if ( ! defined( 'BXC_UPDATER_AUTO' ) || ! is_object( $item ) || empty( $item->plugin ) || ! $this->is_managed_file( (string) $item->plugin ) ) {
			return $update;
		}
		return (bool) BXC_UPDATER_AUTO;
	}

	public function flush(): void {
		delete_site_transient( $this->cache_key() );
	}

	public function maybe_flush_on_force_check(): void {
		if ( isset( $_GET['force-check'] ) && current_user_can( 'update_plugins' ) ) { // phpcs:ignore WordPress.Security.NonceVerification
			$this->flush();
		}
	}

	/**
	 * Última versión publicada de un plugin, o null.
	 *
	 * @return array{version:string,package:string,url:string,notes:string,published:string,meta:array}|null
	 */
	public function latest( string $slug ): ?array {
		$best = null;
		foreach ( $this->releases() as $r ) {
			if ( $r['slug'] === $slug && ( null === $best || version_compare( $r['version'], $best['version'], '>' ) ) ) {
				$best = $r;
			}
		}
		return $best;
	}

	/** Versiones publicadas en el repositorio (todas los plugins), con caché compartida de 6 h. */
	public function releases(): array {
		$key    = $this->cache_key();
		$cached = get_site_transient( $key );
		if ( is_array( $cached ) && isset( $cached['releases'] ) ) {
			return $cached['releases'];
		}
		$headers = array(
			'Accept'               => 'application/vnd.github+json',
			'X-GitHub-Api-Version' => '2022-11-28',
		);
		if ( '' !== $this->token() ) {
			$headers['Authorization'] = 'Bearer ' . $this->token();
		}
		$response = wp_remote_get(
			self::API . '/repos/' . $this->repo . '/releases?per_page=100',
			array(
				'timeout' => 10,
				'headers' => $headers,
			)
		);
		$code = is_wp_error( $response ) ? 0 : (int) wp_remote_retrieve_response_code( $response );
		$body = 200 === $code ? json_decode( (string) wp_remote_retrieve_body( $response ), true ) : null;
		if ( ! is_array( $body ) ) {
			$error = is_wp_error( $response ) ? $response->get_error_message() : 'HTTP ' . $code;
			set_site_transient( $key, array( 'releases' => array(), 'error' => $error, 'checked' => time() ), self::ERROR_TTL );
			return array();
		}
		$list = $this->parse( $body );
		set_site_transient( $key, array( 'releases' => $list, 'error' => '', 'checked' => time() ), self::CACHE_TTL );
		return $list;
	}

	/** Último error de consulta ('' si la última consulta fue correcta o no hay datos). */
	public function last_error(): string {
		$cached = get_site_transient( $this->cache_key() );
		return is_array( $cached ) && ! empty( $cached['error'] ) ? (string) $cached['error'] : '';
	}

	/** Convierte la respuesta de la API en entradas válidas: publicadas, estables, con etiqueta y adjunto según la convención. */
	public function parse( array $body ): array {
		$out = array();
		foreach ( $body as $rel ) {
			if ( ! is_array( $rel ) || ! empty( $rel['draft'] ) || ! empty( $rel['prerelease'] ) ) {
				continue;
			}
			if ( ! preg_match( '/^(bxc-[a-z0-9-]+)-v(\d+\.\d+\.\d+(?:[.-][0-9A-Za-z.-]+)?)$/', (string) ( $rel['tag_name'] ?? '' ), $m ) ) {
				continue;
			}
			list( , $slug, $version ) = $m;
			$asset = null;
			foreach ( (array) ( $rel['assets'] ?? array() ) as $a ) {
				if ( is_array( $a ) && ( $a['name'] ?? '' ) === $slug . '-' . $version . '.zip' ) {
					$asset = $a;
					break;
				}
			}
			if ( null === $asset ) {
				continue;
			}
			// Con token se descarga por la API (válido también en repositorios privados); sin token, por el enlace público.
			$package = '' !== $this->token() ? (string) ( $asset['url'] ?? '' ) : (string) ( $asset['browser_download_url'] ?? '' );
			if ( '' === $package ) {
				continue;
			}
			$notes = (string) ( $rel['body'] ?? '' );
			$meta  = array();
			if ( preg_match( '/<!--\s*bxc-meta\s+(\{.*?\})\s*-->/s', $notes, $mm ) ) {
				$decoded = json_decode( $mm[1], true );
				if ( is_array( $decoded ) ) {
					foreach ( array( 'requires', 'requires_php', 'tested' ) as $k ) {
						if ( isset( $decoded[ $k ] ) && is_scalar( $decoded[ $k ] ) ) {
							$meta[ $k ] = (string) $decoded[ $k ];
						}
					}
				}
				$notes = trim( str_replace( $mm[0], '', $notes ) );
			}
			$out[] = array(
				'slug'      => $slug,
				'version'   => $version,
				'package'   => $package,
				'url'       => (string) ( $rel['html_url'] ?? $this->update_uri() ),
				'notes'     => $notes,
				'published' => (string) ( $rel['published_at'] ?? '' ),
				'meta'      => $meta,
			);
		}
		return $out;
	}

	/** «Tested up to: 6.8» cubre 6.8.x, como en wordpress.org; sin esto WordPress muestra «Compatibilidad desconocida» con 6.8.3. */
	private function tested( string $tested ): string {
		$wp = (string) get_bloginfo( 'version' );
		if ( preg_match( '/^\d+\.\d+$/', $tested ) && 0 === strpos( $wp . '.', $tested . '.' ) ) {
			return preg_replace( '/-.*$/', '', $wp );
		}
		return $tested;
	}

	private function token(): string {
		$token = defined( 'BXC_GITHUB_TOKEN' ) ? (string) BXC_GITHUB_TOKEN : '';
		return trim( (string) apply_filters( 'bxc_updater_token', $token, $this->repo ) );
	}

	private function cache_key(): string {
		return 'bxc_gh_rel_' . substr( md5( $this->repo . '|' . ( '' !== $this->token() ? 't' : 'p' ) ), 0, 12 );
	}

	private function is_managed_file( string $file ): bool {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$all = get_plugins();
		return isset( $all[ $file ] ) && $this->manages( $file, $all[ $file ] );
	}

	private function file_for_slug( string $slug ): ?string {
		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		foreach ( get_plugins() as $file => $data ) {
			if ( dirname( $file ) === $slug && $this->manages( $file, $data ) ) {
				return $file;
			}
		}
		return null;
	}

	private function render_notes( string $notes ): string {
		if ( '' === $notes ) {
			return '<p>' . esc_html( 'Sin notas de versión.' ) . '</p>';
		}
		$html = '';
		$list = false;
		foreach ( preg_split( '/\r?\n/', $notes ) as $line ) {
			$line = trim( $line );
			$item = preg_match( '/^[-*]\s+(.*)$/', $line, $m );
			if ( $list && ! $item ) {
				$html .= '</ul>';
				$list  = false;
			}
			if ( '' === $line ) {
				continue;
			}
			$text = preg_replace( array( '/\*\*(.+?)\*\*/', '/`(.+?)`/' ), array( '<strong>$1</strong>', '<code>$1</code>' ), esc_html( $item ? $m[1] : ltrim( $line, '# ' ) ) );
			if ( $item ) {
				$html .= ( $list ? '' : '<ul>' ) . '<li>' . $text . '</li>';
				$list  = true;
			} elseif ( 0 === strpos( $line, '#' ) ) {
				$html .= '<h4>' . $text . '</h4>';
			} else {
				$html .= '<p>' . $text . '</p>';
			}
		}
		return $html . ( $list ? '</ul>' : '' );
	}
}
