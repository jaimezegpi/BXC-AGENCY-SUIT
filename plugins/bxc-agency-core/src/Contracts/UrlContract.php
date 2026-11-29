<?php
namespace BXC\Core\Contracts;

defined( 'ABSPATH' ) || exit;

interface UrlContract {
	/** @param array<string,mixed> $params @return array{url:string,warnings:string[]}|\WP_Error */
	public function build( string $destination, array $params ): array|\WP_Error;
	/** @return array{valid:bool,errors:string[],warnings:string[],normalized:string} */
	public function validate( string $url ): array;
	/** @return array<string,mixed> */
	public function check( string $url ): array;
}
