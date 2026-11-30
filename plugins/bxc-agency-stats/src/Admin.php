<?php
namespace BXC\Stats;

use BXC\Core\Frontend\Router;

defined( 'ABSPATH' ) || exit;

/**
 * Integración mínima con el escritorio de WordPress (la interfaz completa está en el Front-End de la suite):
 * aviso de convivencia con BXC-Stats 1.x, columna «Visitas (30 d)» en entradas/páginas y widget del escritorio.
 */
final class Admin {
	private static ?array $counts = null;

	public static function boot(): void {
		add_action( 'admin_notices', array( self::class, 'notices' ) );
		add_action( 'admin_init', array( self::class, 'columns' ) );
		add_action( 'wp_dashboard_setup', array( self::class, 'widget' ) );
	}

	public static function notices(): void {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		if ( Migration::legacy_plugin_active() ) {
			printf(
				'<div class="notice notice-warning"><p><strong>BXC Agency STATS:</strong> %s <a href="%s">%s</a></p></div>',
				esc_html( 'BXC-Stats 1.x sigue activo. Desactívelo para no medir dos veces (inicia sesiones PHP en cada visita y su API sin protección). Sus datos pueden importarse desde Estadísticas → Ajustes.' ),
				esc_url( Router::url( 'stats/settings' ) ),
				esc_html( 'Ir a Ajustes' )
			);
		}
	}

	public static function columns(): void {
		if ( ! current_user_can( 'bxc_stats_view' ) ) {
			return;
		}
		foreach ( array( 'post', 'page' ) as $pt ) {
			add_filter( "manage_{$pt}_posts_columns", static fn( $c ) => $c + array( 'bxc_stats_visits' => 'Visitas (30 d)' ) );
			add_action( "manage_{$pt}_posts_custom_column", array( self::class, 'column' ), 10, 2 );
		}
	}

	public static function column( string $col, int $post_id ): void {
		if ( 'bxc_stats_visits' !== $col ) {
			return;
		}
		if ( null === self::$counts ) {
			global $wp_query;
			$ids          = $wp_query && $wp_query->posts ? wp_list_pluck( $wp_query->posts, 'ID' ) : array( $post_id );
			self::$counts = Query::post_sessions( $ids, 30 );
		}
		echo esc_html( number_format_i18n( self::$counts[ $post_id ] ?? 0 ) );
	}

	public static function widget(): void {
		if ( ! current_user_can( 'bxc_stats_view' ) ) {
			return;
		}
		wp_add_dashboard_widget(
			'bxc_stats_widget',
			'Estadísticas · últimos 7 días',
			static function () {
				$ov = Query::overview( Query::normalize( array( 'preset' => 'last_7' ) ) );
				$c  = $ov['current'];
				$d  = $ov['delta'];
				echo '<table class="widefat striped"><tbody>';
				foreach ( array( 'sessions' => 'Sesiones', 'visitors' => 'Visitantes', 'pageviews' => 'Páginas vistas', 'conversions' => 'Conversiones', 'conv_rate' => 'Tasa de conversión %' ) as $k => $l ) {
					$delta = null === $d[ $k ] ? '' : sprintf( ' <span style="color:%s">(%s%s %%)</span>', $d[ $k ] >= 0 ? '#0f9f6e' : '#d93a3a', $d[ $k ] > 0 ? '+' : '', esc_html( number_format_i18n( $d[ $k ], 1 ) ) );
					printf( '<tr><td>%s</td><td style="text-align:right"><strong>%s</strong>%s</td></tr>', esc_html( $l ), esc_html( number_format_i18n( $c[ $k ], 'conv_rate' === $k ? 2 : 0 ) ), $delta ); // phpcs:ignore -- $delta escapado arriba.
				}
				echo '</tbody></table>';
				printf( '<p><a class="button button-primary" href="%s">%s</a></p>', esc_url( Router::url( 'stats' ) ), esc_html( 'Abrir estadísticas' ) );
			}
		);
	}
}
