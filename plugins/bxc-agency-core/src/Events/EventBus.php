<?php
namespace BXC\Core\Events;

defined( 'ABSPATH' ) || exit;

/**
 * Bus de eventos entre módulos sobre la API de hooks de WordPress.
 * Nombre de hook: `bxc_event_{evento}` (puntos reemplazados por guiones bajos) y el genérico `bxc_event`.
 * Lista de eventos documentados en docs/HOOKS.md.
 */
final class EventBus {
	public const DOCUMENTED = array(
		'client.created', 'client.updated', 'client.archived', 'client.deleted',
		'relation.created', 'relation.deleted',
		'media.created', 'media.deleted',
		'notification.created',
		'campaign.created', 'campaign.finished',
		'emailing.created', 'qr.created', 'url.created', 'qrcard.created',
		'monitor.down', 'monitor.recovered',
		'report.created', 'report.generated', 'task.created', 'task.completed', 'asset.created',
	);

	public static function hook_name( string $event ): string {
		return 'bxc_event_' . str_replace( array( '.', '-' ), '_', sanitize_key( str_replace( '.', '_', $event ) ) );
	}

	/** @param array<string,mixed> $payload */
	public function emit( string $event, array $payload = array() ): void {
		$payload['event']     = $event;
		$payload['timestamp'] = $payload['timestamp'] ?? gmdate( 'c' );
		do_action( self::hook_name( $event ), $payload );
		do_action( 'bxc_event', $event, $payload );
	}

	public function on( string $event, callable $listener, int $priority = 10 ): void {
		add_action( self::hook_name( $event ), $listener, $priority, 1 );
	}
}
