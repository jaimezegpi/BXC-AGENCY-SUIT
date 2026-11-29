<?php
namespace BXC\Core;

use BXC\Core\Admin\AdminPage;
use BXC\Core\Audit\AuditLogger;
use BXC\Core\Clients\ClientService;
use BXC\Core\Contracts\ClientsContract;
use BXC\Core\Contracts\MediaContract;
use BXC\Core\Contracts\NotificationsContract;
use BXC\Core\Contracts\RelationsContract;
use BXC\Core\Contracts\UrlContract;
use BXC\Core\Dashboard\SummaryService;
use BXC\Core\Events\EventBus;
use BXC\Core\Frontend\Router;
use BXC\Core\Install\Installer;
use BXC\Core\Media\MediaManager;
use BXC\Core\Modules\ModuleRegistry;
use BXC\Core\Notifications\NotificationCenter;
use BXC\Core\Relations\RelationService;
use BXC\Core\Rest\RestApi;
use BXC\Core\Scheduler\Scheduler;
use BXC\Core\Support\Container;
use BXC\Core\Url\UrlEngine;

defined( 'ABSPATH' ) || exit;

/**
 * Punto de entrada del Core. Pequeño: solo compone servicios compartidos.
 */
final class Plugin {
	private static ?Plugin $instance = null;
	private Container $container;

	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public static function boot(): void {
		$self = self::instance();
		if ( did_action( 'bxc_core_loaded' ) ) {
			return;
		}
		Installer::maybe_upgrade();
		$self->register_services();

		$self->container->get( 'scheduler' )->boot();
		$self->container->get( 'updater' )->boot();
		add_action( 'init', array( ClientService::class, 'register_post_type' ), 5 );
		( new Router( $self->container ) )->boot();
		( new RestApi( $self->container ) )->boot();
		if ( is_admin() ) {
			( new AdminPage( $self->container ) )->boot();
		}

		/**
		 * El Core está disponible. Los módulos deben comprobar `bxc_core_is_compatible()` tras este hook.
		 */
		do_action( 'bxc_core_loaded', $self );

		// Registro de módulos: después de que todos los plugins hayan cargado.
		add_action( 'plugins_loaded', array( $self, 'register_modules' ), 20 );
	}

	public function register_modules(): void {
		$registry = $this->container->get( 'modules' );
		/** Los módulos se registran aquí: add_action( 'bxc_core_register_modules', fn( $r ) => $r->register( [...] ) ). */
		do_action( 'bxc_core_register_modules', $registry );
		$registry->lock();
		do_action( 'bxc_core_modules_ready', $registry );
	}

	private function register_services(): void {
		$c = new Container();
		$c->set( 'events', static fn() => new EventBus() );
		$c->set( 'audit', static fn() => new AuditLogger() );
		$c->set( 'modules', static fn( Container $c ) => new ModuleRegistry( $c ) );
		$c->set( 'scheduler', static fn() => new Scheduler() );
		$c->set( 'relations', static fn( Container $c ) => new RelationService( $c->get( 'modules' ), $c->get( 'events' ) ), 'core', RelationsContract::class );
		$c->set( 'clients', static fn( Container $c ) => new ClientService( $c->get( 'relations' ), $c->get( 'events' ), $c->get( 'audit' ) ), 'core', ClientsContract::class );
		$c->set( 'utm', static fn() => new UrlEngine(), 'core', UrlContract::class );
		$c->set( 'http', static fn() => new \BXC\Core\Url\SafeHttp() );
		$c->set( 'media', static fn( Container $c ) => new MediaManager( $c->get( 'events' ), $c->get( 'audit' ) ), 'core', MediaContract::class );
		$c->set( 'notifications', static fn( Container $c ) => new NotificationCenter( $c->get( 'events' ) ), 'core', NotificationsContract::class );
		$c->set( 'summary', static fn( Container $c ) => new SummaryService( $c->get( 'modules' ), $c->get( 'clients' ) ) );
		// Actualizaciones desde GitHub para el Core y los módulos BXC. DATA-LINK activo trae su propio actualizador.
		$c->set(
			'updater',
			static fn() => new \BXC\Core\Update\GitHubUpdater(
				static fn( string $file ): bool => 0 === strpos( $file, 'bxc-agency-' ) && ! ( 'bxc-agency-datalink/bxc-agency-datalink.php' === $file && defined( 'BXC_DATALINK_VERSION' ) )
			)
		);
		$this->container = $c;
	}

	public function container(): Container {
		return $this->container;
	}

	/** Atajo tipado. */
	public function modules(): ModuleRegistry {
		return $this->container->get( 'modules' );
	}
}
