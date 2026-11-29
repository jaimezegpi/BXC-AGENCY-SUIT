<?php
namespace BXC\Core\Contracts;

defined( 'ABSPATH' ) || exit;

interface ClientsContract {
	/** @param array<string,mixed> $data */
	public function create( array $data ): int|\WP_Error;
	/** @param array<string,mixed> $data */
	public function update( int $id, array $data ): int|\WP_Error;
	public function get( int $id ): ?array;
	public function exists( int $id ): bool;
	public function archive( int $id ): bool|\WP_Error;
	public function delete( int $id ): bool|\WP_Error;
	/** @return array{0:array<int,array<string,mixed>>,1:int} */
	public function query( array $filters, int $limit, int $offset ): array;
	/** @return array<int,array{id:int,name:string}> */
	public function lookup( string $search = '', int $limit = 20 ): array;
}
