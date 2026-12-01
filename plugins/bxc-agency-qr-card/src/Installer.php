<?php
namespace BXC\QrCard;

defined( 'ABSPATH' ) || exit;

final class Installer {
	public static function activate(): void {
		// Sin tablas propias: CPT bxc_qrcard; imágenes en la gestión multimedia del Core.
		update_option( 'bxc_qrcard_version', BXC_QRCARD_VERSION, false );
	}
}
