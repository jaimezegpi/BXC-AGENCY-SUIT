<?php
namespace BXC\Emms;

defined( 'ABSPATH' ) || exit;

final class Installer {
	public static function activate(): void {
		// Sin tablas propias: CPT bxc_emailing; HTML en post_content; miniaturas en la gestión multimedia del Core.
		update_option( 'bxc_emms_version', BXC_EMMS_VERSION, false );
	}
}
