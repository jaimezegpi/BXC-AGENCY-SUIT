<?php
namespace BXC\Core\Contracts;

defined( 'ABSPATH' ) || exit;

interface NotificationsContract {
	/** @param array<string,mixed> $n module, level, title, message, link, group_key, user_ids|capability @return int Notificaciones creadas o agrupadas. */
	public function notify( array $n ): int;
	/** @return array{0:array<int,array<string,mixed>>,1:int} */
	public function for_user( int $user_id, array $filters, int $limit, int $offset ): array;
	public function unread_count( int $user_id ): int;
	public function mark_read( int $id, int $user_id ): bool;
	public function mark_all_read( int $user_id ): int;
}
