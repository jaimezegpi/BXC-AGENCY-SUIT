<?php
namespace BXC\Assets;

defined( 'ABSPATH' ) || exit;

final class Installer {
	public static function activate(): void {
		// Sin tablas propias: CPT bxc_asset + taxonomías + Media Manager y relaciones del Core.
		update_option( 'bxc_assets_version', BXC_ASSETS_VERSION, false );
	}
}
