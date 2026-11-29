<?php
namespace BXC\Core\Contracts;

defined( 'ABSPATH' ) || exit;

interface MediaContract {
	/** @param array<string,mixed> $meta module, client_id, title, visibility (private|public), filename */
	public function store_file( string $source_path, array $meta ): int|\WP_Error;
	/** @param array<string,mixed> $meta */
	public function store_contents( string $contents, string $filename, array $meta ): int|\WP_Error;
	public function get( int $id ): ?array;
	public function url( int $id, string $variant = 'original' ): string;
	public function delete( int $id ): bool;
	/** @return array{0:array<int,array<string,mixed>>,1:int} */
	public function query( array $filters, int $limit, int $offset ): array;
}
