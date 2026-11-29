<?php
namespace BXC\DataLink;

defined( 'ABSPATH' ) || exit;

final class Plugin {
	public static function boot(): void {
		Installer::maybe_upgrade();
		Forms::boot();
		Activity::boot();
		add_action( 'wp_enqueue_scripts', array( Tracker::class, 'enqueue' ) );
		add_action( 'rest_api_init', array( Rest::class, 'register' ) );
		add_action( Installer::CRON, array( Installer::class, 'maintenance' ) );
		if ( is_admin() ) {
			Admin::boot();
		}
		add_filter( 'plugin_action_links_' . plugin_basename( BXC_DATALINK_FILE ), static function ( $links ) {
			array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=bxc-datalink' ) ) . '">' . esc_html__( 'Ajustes', 'bxc-agency-datalink' ) . '</a>' );
			return $links;
		} );
	}
}
