<?php
/**
 * Ayudante de pruebas de DATA-VIEWER: se ejecuta en el sitio que tiene BXC STATS (wp eval-file … <acción>).
 * seed: respalda STATS, siembra 3 sesiones y 1 lead, genera la clave y devuelve {url, uid, key, sessions, pageviews}.
 * leads-on / leads-off / revoke / rotate / ips:<lista> / restore.
 */
defined( 'ABSPATH' ) || exit;

use BXC\Stats\Installer;
use BXC\Stats\Remote;
use BXC\Stats\Settings;
use BXC\Stats\Tracker;

global $wpdb;
$action = (string) ( $args[0] ?? 'seed' );
$tables = array( 'hits', 'sessions', 'daily', 'leads', 'nonces' );
$admin  = get_user_by( 'login', 'admin' );
wp_set_current_user( $admin->ID );
$out = array();
switch ( true ) {
	case 'seed' === $action:
		foreach ( $tables as $tb ) {
			$t = Installer::t( $tb );
			$wpdb->query( "DROP TABLE IF EXISTS {$t}_dvbak" ); // phpcs:ignore
			$wpdb->query( "CREATE TABLE {$t}_dvbak LIKE $t" ); // phpcs:ignore
			$wpdb->query( "INSERT INTO {$t}_dvbak SELECT * FROM $t" ); // phpcs:ignore
			$wpdb->query( "TRUNCATE TABLE $t" ); // phpcs:ignore
		}
		// Contadores de límite y bloqueo de pruebas anteriores.
		$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient%bxc\_stats\_r%'" ); // phpcs:ignore
		update_option( 'bxc_stats_dvbak', array( 'settings' => get_option( 'bxc_stats_settings' ), 'remote' => get_option( 'bxc_stats_remote' ) ), false );
		Settings::update( array( 'tracking' => true, 'exclude_logged_in' => false, 'identity' => 'cookieless', 'leads' => true ) );
		$ua   = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/130.0 Safari/537.36';
		$home = home_url( '/' );
		$sids = array();
		foreach ( array( array( 'Google', 'cpc', 'Verano' ), array( 'newsletter', 'email', 'Verano' ), array( '', '', '' ) ) as $i => $u ) {
			$sid    = bin2hex( random_bytes( 16 ) );
			$sids[] = $sid;
			$utm    = $u[0] ? array( 'utm' => array( 'utm_source' => $u[0], 'utm_medium' => $u[1], 'utm_campaign' => $u[2] ) ) : array();
			Tracker::accept( array( 't' => 'pv', 'sid' => $sid, 'pv' => substr( md5( uniqid( '', true ) ), 0, 16 ), 'url' => $home . 'servicios/', 'title' => 'Servicios' ) + $utm, $ua, '1.2.3.' . ( 10 + $i ) );
			Tracker::accept( array( 't' => 'pv', 'sid' => $sid, 'pv' => substr( md5( uniqid( '', true ) ), 0, 16 ), 'url' => $home . 'contacto/', 'title' => 'Contacto' ), $ua, '1.2.3.' . ( 10 + $i ) );
		}
		$_POST['_bxc_stats'] = wp_json_encode( array( 'sid' => $sids[0] ) );
		\BXC\Stats\Integrations::submission( 'cf7', 'cf7:7', 'Contacto', \BXC\Stats\Integrations::normalize( array( 'your-name' => 'Luis Prueba', 'your-email' => 'luis@example.com' ) ) );
		unset( $_POST['_bxc_stats'] );
		$key = Remote::generate( $admin->ID );
		Remote::update( array( 'leads' => false, 'allowed_ips' => '' ) );
		$r = new WP_REST_Request( 'GET', '/bxc/v1/stats/overview' );
		$r->set_query_params( array( 'preset' => 'last_30', 'compare' => 'previous' ) );
		$ov  = rest_do_request( $r )->get_data();
		$out = array( 'url' => untrailingslashit( home_url() ), 'uid' => Remote::uid(), 'key' => $key, 'sessions' => $ov['current']['sessions'], 'pageviews' => $ov['current']['pageviews'], 'conversions' => $ov['current']['conversions'] );
		break;
	case 'leads-on' === $action || 'leads-off' === $action:
		Remote::update( array( 'leads' => 'leads-on' === $action ) );
		break;
	case 'revoke' === $action:
		Remote::revoke();
		break;
	case 'rotate' === $action:
		$out = array( 'key' => Remote::generate( $admin->ID ) );
		break;
	case 0 === strpos( $action, 'ips:' ):
		Remote::update( array( 'allowed_ips' => substr( $action, 4 ) ) );
		break;
	case 'restore' === $action:
		foreach ( $tables as $tb ) {
			$t = Installer::t( $tb );
			if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $t . '_dvbak' ) ) ) {
				$wpdb->query( "TRUNCATE TABLE $t" ); // phpcs:ignore
				$wpdb->query( "INSERT INTO $t SELECT * FROM {$t}_dvbak" ); // phpcs:ignore
				$wpdb->query( "DROP TABLE {$t}_dvbak" ); // phpcs:ignore
			}
		}
		$b = get_option( 'bxc_stats_dvbak' );
		if ( is_array( $b ) ) {
			foreach ( array( 'settings' => 'bxc_stats_settings', 'remote' => 'bxc_stats_remote' ) as $k => $o ) {
				null === $b[ $k ] || false === $b[ $k ] ? delete_option( $o ) : update_option( $o, $b[ $k ], false );
			}
		}
		delete_option( 'bxc_stats_dvbak' );
		break;
}
echo 'BXCJSON' . wp_json_encode( $out + array( 'ok' => true ) ) . "\n";
