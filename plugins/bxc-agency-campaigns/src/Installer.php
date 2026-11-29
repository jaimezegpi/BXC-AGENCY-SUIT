<?php
namespace BXC\Campaigns;

defined( 'ABSPATH' ) || exit;

final class Installer {
	public static function activate(): void {
		// Sin tablas propias: usa CPT bxc_campaign y las relaciones del Core.
		update_option( 'bxc_campaigns_version', BXC_CAMPAIGNS_VERSION, false );
	}
}
