<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

/**
 * Actividad administrativa. Nunca se registran contraseñas, cookies, tokens ni valores de opciones sensibles.
 */
final class Activity {
	/** Opciones relevantes: se registra el cambio y, salvo las marcadas como privadas, el valor nuevo. */
	public const OPTIONS = array(
		'blogname'             => array( 'Título del sitio', true ),
		'blogdescription'      => array( 'Descripción corta', true ),
		'siteurl'              => array( 'URL de WordPress', true ),
		'home'                 => array( 'URL del sitio', true ),
		'admin_email'          => array( 'Correo de administración', false ),
		'users_can_register'   => array( 'Registro de usuarios', true ),
		'default_role'         => array( 'Rol por defecto', true ),
		'permalink_structure'  => array( 'Estructura de enlaces permanentes', true ),
		'blog_public'          => array( 'Visibilidad en buscadores', true ),
		'WPLANG'               => array( 'Idioma', true ),
		'timezone_string'      => array( 'Zona horaria', true ),
		'show_on_front'        => array( 'Página de inicio', true ),
		'page_on_front'        => array( 'Página de inicio estática', true ),
		'default_comment_status' => array( 'Comentarios por defecto', true ),
	);
	public const ACTIONS = array(
		'login'            => 'Inicio de sesión',
		'login_failed'     => 'Inicio de sesión fallido',
		'logout'           => 'Cierre de sesión',
		'admin_access'     => 'Acceso al escritorio',
		'post_published'   => 'Contenido publicado',
		'post_updated'     => 'Contenido modificado',
		'post_trashed'     => 'Contenido enviado a la papelera',
		'post_deleted'     => 'Contenido eliminado',
		'plugin_installed' => 'Plugin instalado',
		'plugin_updated'   => 'Plugin actualizado',
		'plugin_activated' => 'Plugin activado',
		'plugin_deactivated' => 'Plugin desactivado',
		'plugin_deleted'   => 'Plugin eliminado',
		'theme_installed'  => 'Tema instalado',
		'theme_updated'    => 'Tema actualizado',
		'theme_switched'   => 'Tema cambiado',
		'core_updated'     => 'WordPress actualizado',
		'option_updated'   => 'Configuración modificada',
		'user_created'     => 'Usuario creado',
		'user_deleted'     => 'Usuario eliminado',
		'role_changed'     => 'Rol de usuario cambiado',
		'datalink_key'     => 'Credencial DATA-LINK generada',
		'datalink_revoke'  => 'Credenciales DATA-LINK revocadas',
		'datalink_settings' => 'Ajustes DATA-LINK modificados',
	);

	public static function boot(): void {
		if ( ! Settings::get( 'activity' ) ) {
			return;
		}
		add_action( 'wp_login', array( self::class, 'login' ), 10, 2 );
		add_action( 'wp_login_failed', array( self::class, 'login_failed' ) );
		add_action( 'wp_logout', array( self::class, 'logout' ) );
		add_action( 'admin_init', array( self::class, 'admin_access' ) );
		add_action( 'transition_post_status', array( self::class, 'post_status' ), 10, 3 );
		add_action( 'post_updated', array( self::class, 'post_updated' ), 10, 3 );
		add_action( 'before_delete_post', array( self::class, 'post_deleted' ) );
		add_action( 'activated_plugin', static fn( $p ) => self::log( 'plugin_activated', 'plugin', $p, self::plugin_name( $p ), array(), 'warning' ) );
		add_action( 'deactivated_plugin', static fn( $p ) => self::log( 'plugin_deactivated', 'plugin', $p, self::plugin_name( $p ), array(), 'warning' ) );
		add_action( 'deleted_plugin', static fn( $p, $ok ) => $ok ? self::log( 'plugin_deleted', 'plugin', $p, $p, array(), 'warning' ) : null, 10, 2 );
		add_action( 'upgrader_process_complete', array( self::class, 'upgrader' ), 10, 2 );
		add_action( 'switch_theme', static fn( $name ) => self::log( 'theme_switched', 'theme', get_stylesheet(), (string) $name, array(), 'warning' ) );
		add_action( 'updated_option', array( self::class, 'option' ), 10, 3 );
		add_action( 'user_register', static fn( $id ) => self::log( 'user_created', 'user', (string) $id, self::login_of( (int) $id ), array( 'roles' => self::roles_of( (int) $id ) ), 'warning' ) );
		add_action( 'delete_user', static fn( $id ) => self::log( 'user_deleted', 'user', (string) $id, self::login_of( (int) $id ), array(), 'warning' ) );
		add_action( 'set_user_role', static fn( $id, $role, $old ) => $old ? self::log( 'role_changed', 'user', (string) $id, self::login_of( (int) $id ), array( 'from' => implode( ',', (array) $old ), 'to' => $role ), 'warning' ) : null, 10, 3 );
	}

	private static function login_of( int $id ): string {
		$u = get_userdata( $id );
		return $u ? (string) $u->user_login : '#' . $id;
	}

	private static function roles_of( int $id ): string {
		$u = get_userdata( $id );
		return $u ? implode( ',', (array) $u->roles ) : '';
	}

	private static function plugin_name( string $file ): string {
		if ( ! function_exists( 'get_plugin_data' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}
		$path = WP_PLUGIN_DIR . '/' . $file;
		$d    = is_readable( $path ) ? get_plugin_data( $path, false, false ) : array();
		return (string) ( $d['Name'] ?? '' ) ?: $file;
	}

	public static function log( string $action, string $type = '', string $object_id = '', string $title = '', array $details = array(), string $severity = 'info', ?\WP_User $user = null ): int {
		global $wpdb;
		$user = $user ?? wp_get_current_user();
		$wpdb->insert(
			Installer::t( 'activity' ),
			array(
				'created_at'   => current_time( 'mysql', true ),
				'user_id'      => $user ? (int) $user->ID : 0,
				'user_login'   => $user && $user->ID ? mb_substr( (string) $user->user_login, 0, 60 ) : '',
				'role'         => $user && $user->ID ? mb_substr( implode( ',', (array) $user->roles ), 0, 60 ) : '',
				'action'       => $action,
				'severity'     => in_array( $severity, array( 'info', 'warning', 'critical' ), true ) ? $severity : 'info',
				'object_type'  => mb_substr( $type, 0, 40 ),
				'object_id'    => mb_substr( $object_id, 0, 64 ),
				'object_title' => mb_substr( wp_strip_all_tags( $title ), 0, 200 ),
				'details'      => $details ? wp_json_encode( $details ) : null,
			)
		);
		return (int) $wpdb->insert_id;
	}

	/** Eventos del propio plugin (siempre, aunque la actividad esté desactivada: auditoría de credenciales). */
	public static function log_internal( string $action, string $title, array $details = array() ): void {
		if ( get_option( Installer::OPTION ) ) {
			self::log( $action, 'datalink', '', $title, $details, 'warning' );
		}
	}

	public static function login( $login, $user ): void {
		self::log( 'login', 'user', (string) $user->ID, (string) $login, array(), user_can( $user, 'manage_options' ) ? 'warning' : 'info', $user );
	}

	public static function login_failed( $username ): void {
		// Solo el nombre de usuario intentado (recortado); jamás la contraseña.
		self::log( 'login_failed', 'user', '', mb_substr( sanitize_user( (string) $username ), 0, 60 ), array(), 'warning', new \WP_User( 0 ) );
	}

	public static function logout( $user_id = 0 ): void {
		$u = get_userdata( (int) $user_id ) ?: wp_get_current_user();
		if ( $u && $u->ID ) {
			self::log( 'logout', 'user', (string) $u->ID, (string) $u->user_login, array(), 'info', $u );
		}
	}

	/** Acceso al escritorio: una vez por usuario cada 12 h (sin AJAX). */
	public static function admin_access(): void {
		if ( wp_doing_ajax() || wp_doing_cron() || ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return;
		}
		$k = 'bxc_dl_adm_' . get_current_user_id();
		if ( get_transient( $k ) ) {
			return;
		}
		set_transient( $k, 1, 12 * HOUR_IN_SECONDS );
		self::log( 'admin_access', 'user', (string) get_current_user_id(), (string) wp_get_current_user()->user_login );
	}

	private static function trackable( \WP_Post $p ): bool {
		if ( wp_is_post_revision( $p ) || wp_is_post_autosave( $p ) || str_starts_with( $p->post_type, 'bxc_' ) ) {
			return false;
		}
		$pt = get_post_type_object( $p->post_type );
		return $pt && $pt->public && ! in_array( $p->post_type, array( 'attachment', 'nav_menu_item', 'customize_changeset', 'wp_global_styles' ), true );
	}

	public static function post_status( $new, $old, $post ): void {
		if ( ! $post instanceof \WP_Post || ! self::trackable( $post ) || $new === $old ) {
			return;
		}
		if ( 'publish' === $new ) {
			self::log( 'post_published', $post->post_type, (string) $post->ID, $post->post_title, array( 'from' => $old ) );
		} elseif ( 'trash' === $new ) {
			self::log( 'post_trashed', $post->post_type, (string) $post->ID, $post->post_title, array(), 'warning' );
		}
	}

	public static function post_updated( $id, $after, $before ): void {
		if ( ! $after instanceof \WP_Post || ! self::trackable( $after ) || 'publish' !== $after->post_status || 'publish' !== $before->post_status ) {
			return;
		}
		if ( $after->post_title === $before->post_title && $after->post_content === $before->post_content && $after->post_excerpt === $before->post_excerpt ) {
			return;
		}
		// Un mismo contenido editado varias veces en 10 min cuenta como una modificación.
		$k = 'bxc_dl_pu_' . $id;
		if ( get_transient( $k ) ) {
			return;
		}
		set_transient( $k, 1, 10 * MINUTE_IN_SECONDS );
		$fields = array();
		foreach ( array( 'post_title' => 'título', 'post_content' => 'contenido', 'post_excerpt' => 'extracto' ) as $f => $l ) {
			if ( $after->$f !== $before->$f ) {
				$fields[] = $l;
			}
		}
		self::log( 'post_updated', $after->post_type, (string) $id, $after->post_title, array( 'fields' => $fields ) );
	}

	public static function post_deleted( $id ): void {
		$p = get_post( $id );
		if ( $p && self::trackable( $p ) ) {
			self::log( 'post_deleted', $p->post_type, (string) $id, $p->post_title, array(), 'warning' );
		}
	}

	public static function upgrader( $upgrader, $extra ): void {
		$type   = (string) ( $extra['type'] ?? '' );
		$action = (string) ( $extra['action'] ?? '' );
		if ( 'core' === $type ) {
			self::log( 'core_updated', 'core', '', 'WordPress ' . get_bloginfo( 'version' ), array(), 'warning' );
			return;
		}
		if ( ! in_array( $type, array( 'plugin', 'theme' ), true ) ) {
			return;
		}
		$items = 'plugin' === $type ? (array) ( $extra['plugins'] ?? ( isset( $extra['plugin'] ) ? array( $extra['plugin'] ) : array() ) ) : (array) ( $extra['themes'] ?? ( isset( $extra['theme'] ) ? array( $extra['theme'] ) : array() ) );
		if ( 'install' === $action && ! $items && is_object( $upgrader ) && method_exists( $upgrader, 'plugin_info' ) && 'plugin' === $type ) {
			$items = array_filter( array( (string) $upgrader->plugin_info() ) );
		}
		$act = $type . ( 'install' === $action ? '_installed' : '_updated' );
		foreach ( $items ?: array( '' ) as $it ) {
			self::log( $act, $type, (string) $it, 'plugin' === $type && $it ? self::plugin_name( (string) $it ) : (string) $it, array(), 'warning' );
		}
	}

	public static function option( $name, $old, $new ): void {
		if ( ! isset( self::OPTIONS[ $name ] ) || $old === $new ) {
			return;
		}
		[ $label, $show ] = self::OPTIONS[ $name ];
		$details          = $show && is_scalar( $new ) && is_scalar( $old ) ? array( 'from' => mb_substr( (string) $old, 0, 120 ), 'to' => mb_substr( (string) $new, 0, 120 ) ) : array( 'changed' => true );
		self::log( 'option_updated', 'option', (string) $name, $label, $details, in_array( $name, array( 'siteurl', 'home', 'admin_email', 'users_can_register', 'default_role' ), true ) ? 'critical' : 'warning' );
	}

	public static function row( array $r ): array {
		return array(
			'id'           => (int) $r['id'],
			'created_at'   => mysql2date( 'c', $r['created_at'], false ),
			'user_login'   => $r['user_login'],
			'role'         => $r['role'],
			'action'       => $r['action'],
			'action_label' => self::ACTIONS[ $r['action'] ] ?? $r['action'],
			'severity'     => $r['severity'],
			'object_type'  => $r['object_type'],
			'object_id'    => $r['object_id'],
			'object_title' => $r['object_title'],
			'details'      => $r['details'] ? ( json_decode( $r['details'], true ) ?: array() ) : array(),
		);
	}
}
