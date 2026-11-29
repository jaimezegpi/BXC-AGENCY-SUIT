<?php
namespace BXC\Qr;

defined( 'ABSPATH' ) || exit;

final class Installer {
	public static function activate(): void {
		// Sin tablas propias: CPT bxc_qr, archivos en la gestión multimedia del Core.
		update_option( 'bxc_qr_version', BXC_QR_VERSION, false );
	}
}
