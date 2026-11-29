<?php
namespace BXC\Core\Contracts;

defined( 'ABSPATH' ) || exit;

interface RelationsContract {
	public function relate( string $source_module, int $source_id, string $target_module, int $target_id, string $type = 'related' ): int|\WP_Error;
	public function unrelate( int $relation_id ): bool;
	/** @return array{0:array<int,array<string,mixed>>,1:int} */
	public function for_record( string $module, int $id, ?string $other_module = null, int $limit = 20, int $offset = 0 ): array;
	public function delete_for_record( string $module, int $id ): int;
	/** @return array<string,int> módulo => total */
	public function count_by_module( string $module, int $id ): array;
}
