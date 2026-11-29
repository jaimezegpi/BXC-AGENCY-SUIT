<?php
namespace BXC\Url;

defined( 'ABSPATH' ) || exit;

final class Installer {
	public static function activate(): void {
		// Sin tablas propias: CPT bxc_url + URL & UTM Engine del Core.
		update_option( 'bxc_url_version', BXC_URL_VERSION, false );
	}
}
