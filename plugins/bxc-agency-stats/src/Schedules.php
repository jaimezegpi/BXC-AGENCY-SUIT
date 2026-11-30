<?php
namespace BXC\Stats;

use BXC\Core\Frontend\Router;
use BXC\Core\Install\Settings as CoreSettings;
use BXC\Core\Records\RecordType;

defined( 'ABSPATH' ) || exit;

/**
 * Informes programados por correo (CPT bxc_stats_schedule). El despachador (cada 5 min, Scheduler del Core)
 * encola cada envío vencido; el envío construye el informe con datos del período relativo, adjunta CSV/XLSX/PDF
 * (y opcionalmente un informe de BXC REPORTS) y lo envía a cada destinatario por separado (sin exponer direcciones).
 */
final class Schedules {
	public const FREQ    = array( 'daily' => 'Diario', 'weekly' => 'Semanal', 'monthly' => 'Mensual', 'quarterly' => 'Trimestral' );
	public const DEFAULT_PERIOD = array( 'daily' => 'yesterday', 'weekly' => 'prev_week', 'monthly' => 'prev_month', 'quarterly' => 'prev_quarter' );
	public const FORMATS = array( 'csv' => 'CSV', 'xlsx' => 'Excel (XLSX)', 'pdf' => 'PDF (requiere REPORTS)' );
	private static ?RecordType $type = null;

	public static function type(): RecordType {
		if ( null === self::$type ) {
			self::$type = new RecordType(
				array(
					'module'          => Module::ID,
					'post_type'       => 'bxc_stats_schedule',
					'label'           => 'Envío programado',
					'event_prefix'    => 'stats_schedule',
					'title_field'     => 'name',
					'statuses'        => array( 'active' => 'Activo', 'paused' => 'En pausa', 'archived' => 'Archivado' ),
					'default_status'  => 'active',
					'archived_status' => 'archived',
					'search_fields'   => array( 'recipients', 'subject' ),
					'fields'          => array(
						'name'       => array( 'type' => 'string', 'required' => true, 'label' => 'Nombre', 'max' => 120 ),
						'frequency'  => array( 'type' => 'enum', 'options' => self::FREQ, 'default' => 'weekly' ),
						'weekday'    => array( 'type' => 'int', 'min' => 1, 'max' => 7, 'default' => 1 ),
						'monthday'   => array( 'type' => 'int', 'min' => 1, 'max' => 28, 'default' => 1 ),
						'hour'       => array( 'type' => 'int', 'min' => 0, 'max' => 23, 'default' => 8 ),
						'preset'     => array( 'type' => 'enum', 'options' => array( 'auto' => 'Según frecuencia' ) + Period::PRESETS, 'default' => 'auto' ),
						'compare'    => array( 'type' => 'enum', 'options' => Period::COMPARE, 'default' => 'previous' ),
						'sections'   => array( 'type' => 'json', 'sanitize' => static fn( $v ) => array_values( array_intersect( is_array( $v ) ? $v : array(), array_keys( ReportBuilder::SECTIONS ) ) ) ),
						'filters'    => array( 'type' => 'json', 'sanitize' => static fn( $v ) => array_intersect_key( Query::normalize( array( 'filters' => is_array( $v ) ? $v : array() ) )['filters'], array_flip( Query::FILTERS ) ) ),
						'recipients' => array( 'type' => 'text', 'max' => 3000 ),
						'subject'    => array( 'type' => 'string', 'max' => 200 ),
						'intro'      => array( 'type' => 'text', 'max' => 4000 ),
						'formats'    => array( 'type' => 'json', 'sanitize' => static fn( $v ) => array_values( array_intersect( is_array( $v ) ? $v : array(), array_keys( self::FORMATS ) ) ) ),
						'report_id'  => array( 'type' => 'int', 'min' => 0, 'default' => 0 ),
						'rows'       => array( 'type' => 'int', 'min' => 3, 'max' => 50, 'default' => 10 ),
						'skip_empty' => array( 'type' => 'bool', 'default' => true ),
						'tags'       => array( 'type' => 'tags' ),
					),
					'hooks'           => array(
						'validate'   => array( self::class, 'validate' ),
						'after_save' => array( self::class, 'after_save' ),
						'format'     => array( self::class, 'format' ),
					),
				)
			);
		}
		return self::$type;
	}

	/** @return string[] Correos válidos, únicos y acotados. */
	public static function emails( string $raw ): array {
		$list = array_filter( array_map( static fn( $e ) => sanitize_email( trim( $e ) ), preg_split( '/[\s,;]+/', $raw ) ) );
		return array_slice( array_values( array_unique( array_filter( $list, 'is_email' ) ) ), 0, (int) Settings::get( 'max_recipients' ) );
	}

	public static function validate( array $d, ?array $current, array $input = array() ): array|\WP_Error {
		$emails = self::emails( (string) $d['recipients'] );
		if ( ! $emails ) {
			return new \WP_Error( 'bxc_invalid', 'Indique al menos un correo de destino válido.', array( 'status' => 400, 'field' => 'recipients' ) );
		}
		$d['recipients'] = implode( ', ', $emails );
		if ( ! $d['sections'] ) {
			$d['sections'] = ReportBuilder::DEFAULT_SECTIONS;
		}
		if ( $d['report_id'] && ( ! bxc_core()->modules()->is_active( 'reports' ) || ! \BXC\Reports\Module::type()->get( (int) $d['report_id'] ) ) ) {
			return new \WP_Error( 'bxc_invalid', 'El informe de REPORTS seleccionado no existe o el módulo no está activo.', array( 'status' => 400, 'field' => 'report_id' ) );
		}
		return $d;
	}

	public static function after_save( int $id, array $rec, bool $new, ?array $prev = null ): void {
		if ( 'active' !== $rec['status'] ) {
			delete_post_meta( $id, '_bxc_stats_next' );
			return;
		}
		$changed = $new || ! $prev || 'active' !== $prev['status'];
		foreach ( array( 'frequency', 'weekday', 'monthday', 'hour' ) as $k ) {
			$changed = $changed || ( $prev[ $k ] ?? null ) !== $rec[ $k ];
		}
		if ( $changed || ! get_post_meta( $id, '_bxc_stats_next', true ) ) {
			update_post_meta( $id, '_bxc_stats_next', self::next_run( $rec ) );
		}
	}

	public static function format( array $rec ): array {
		$next                  = (int) get_post_meta( (int) $rec['id'], '_bxc_stats_next', true );
		$last                  = json_decode( (string) get_post_meta( (int) $rec['id'], '_bxc_stats_last', true ), true );
		$rec['next_run_at']    = 'active' === $rec['status'] && $next ? gmdate( 'c', $next ) : null;
		$rec['last']           = is_array( $last ) ? $last : null;
		$rec['frequency_label'] = self::FREQ[ $rec['frequency'] ] ?? $rec['frequency'];
		$rec['when_label']     = self::when_label( $rec );
		$rec['recipients_count'] = count( self::emails( (string) $rec['recipients'] ) );
		return $rec;
	}

	public static function when_label( array $r ): string {
		$days = array( 1 => 'lunes', 'martes', 'miércoles', 'jueves', 'viernes', 'sábado', 'domingo' );
		$h    = sprintf( '%02d:00', (int) $r['hour'] );
		switch ( $r['frequency'] ) {
			case 'daily':
				return 'Cada día a las ' . $h;
			case 'weekly':
				return 'Cada ' . $days[ (int) $r['weekday'] ] . ' a las ' . $h;
			case 'quarterly':
				return 'Día ' . (int) $r['monthday'] . ' de enero, abril, julio y octubre a las ' . $h;
		}
		return 'Día ' . (int) $r['monthday'] . ' de cada mes a las ' . $h;
	}

	/** Próxima ejecución (marca de tiempo UTC) en la zona horaria del sitio. */
	public static function next_run( array $r, ?int $after = null ): int {
		$tz    = wp_timezone();
		$now   = ( new \DateTimeImmutable( '@' . ( $after ?? time() ) ) )->setTimezone( $tz );
		$h     = (int) $r['hour'];
		$cand  = $now->setTime( $h, 0 );
		switch ( $r['frequency'] ) {
			case 'daily':
				if ( $cand <= $now ) {
					$cand = $cand->modify( '+1 day' );
				}
				break;
			case 'weekly':
				$wd   = (int) $r['weekday'];
				$diff = ( $wd - (int) $cand->format( 'N' ) + 7 ) % 7;
				$cand = $cand->modify( "+$diff days" );
				if ( $cand <= $now ) {
					$cand = $cand->modify( '+7 days' );
				}
				break;
			case 'quarterly':
				$md = (int) $r['monthday'];
				$y  = (int) $now->format( 'Y' );
				$m  = (int) $now->format( 'n' );
				$qm = intdiv( $m - 1, 3 ) * 3 + 1;
				$cand = $now->setDate( $y, $qm, $md )->setTime( $h, 0 );
				while ( $cand <= $now ) {
					$cand = $cand->modify( '+3 months' );
				}
				break;
			default:
				$md   = (int) $r['monthday'];
				$cand = $now->setDate( (int) $now->format( 'Y' ), (int) $now->format( 'n' ), $md )->setTime( $h, 0 );
				if ( $cand <= $now ) {
					$cand = $cand->modify( '+1 month' );
				}
		}
		return $cand->getTimestamp();
	}

	/** Despachador: encola envíos vencidos y fija la siguiente ejecución antes de enviar (nunca envía dos veces). */
	public static function dispatch(): int {
		$ids = get_posts(
			array(
				'post_type'   => 'bxc_stats_schedule',
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => 50,
				'meta_query'  => array( array( 'key' => '_bxc_stats_next', 'value' => time(), 'compare' => '<=', 'type' => 'NUMERIC' ) ), // phpcs:ignore
			)
		);
		$n = 0;
		foreach ( $ids as $id ) {
			$rec = self::type()->get( (int) $id );
			if ( ! $rec || 'active' !== $rec['status'] ) {
				delete_post_meta( (int) $id, '_bxc_stats_next' );
				continue;
			}
			update_post_meta( (int) $id, '_bxc_stats_next', self::next_run( $rec ) );
			bxc_core_service( 'scheduler' )->enqueue( 'stats.send', array( 'id' => (int) $id ) );
			++$n;
		}
		return $n;
	}

	/** Consulta normalizada a partir de la programación. */
	public static function query_for( array $rec ): array {
		$preset = 'auto' === $rec['preset'] ? self::DEFAULT_PERIOD[ $rec['frequency'] ] ?? 'last_7' : $rec['preset'];
		$f      = (array) $rec['filters'];
		if ( ! empty( $rec['campaign_id'] ) ) {
			$f['campaign_id'] = (int) $rec['campaign_id'];
		}
		return Query::normalize( array( 'preset' => $preset, 'compare' => $rec['compare'], 'filters' => $f ) );
	}

	public static function subject( array $rec, array $period ): string {
		$tpl = (string) $rec['subject'] ?: '[{marca}] {nombre} — {periodo}';
		return strtr(
			$tpl,
			array(
				'{marca}'   => (string) CoreSettings::get( 'brand_name' ),
				'{nombre}'  => $rec['name'],
				'{sitio}'   => wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ),
				'{periodo}' => $period['label'],
				'{desde}'   => $period['from'],
				'{hasta}'   => $period['to'],
			)
		);
	}

	/** HTML del informe (también para la vista previa). @return array{html:string,sections:array,q:array} */
	public static function render( array $rec ): array {
		$q        = self::query_for( $rec );
		$sections = ReportBuilder::build( $q, (array) $rec['sections'], (int) $rec['rows'] );
		$client   = $rec['client_id'] ? (string) ( bxc_core_service( 'clients' )->get( (int) $rec['client_id'] )['trade_name'] ?? '' ) : '';
		$html     = ReportBuilder::html(
			$sections,
			array(
				'title'         => $rec['name'],
				'intro'         => $rec['intro'],
				'period'        => $q['period'],
				'client'        => $client,
				'filters_label' => ReportBuilder::filters_label( $q['filters'] ),
				'footer'        => 'Recibe este correo porque está en la lista de destinatarios de «' . $rec['name'] . '».',
			)
		);
		return array( 'html' => $html, 'sections' => $sections, 'q' => $q );
	}

	/**
	 * Envía una programación.
	 * @param string[]|null $override Destinatarios alternativos (envío de prueba).
	 * @return array{status:string,delivery_id:int,error?:string}|\WP_Error
	 */
	public static function send( int $id, string $trigger = 'cron', ?array $override = null ): array|\WP_Error {
		$rec = self::type()->get( $id );
		if ( ! $rec ) {
			return new \WP_Error( 'bxc_not_found', 'Envío programado no encontrado.', array( 'status' => 404 ) );
		}
		$prev_user = get_current_user_id();
		if ( 'cron' === $trigger && ! $prev_user && $rec['author'] ) {
			// Los datos de REPORTS se generan con los permisos del autor de la programación.
			wp_set_current_user( (int) $rec['author'] );
		}
		$to    = $override ?? self::emails( (string) $rec['recipients'] );
		$files = array();
		$names = array();
		$error = '';
		try {
			$r = self::render( $rec );
			$q = $r['q'];
			$ov = $r['sections'][0]['kpis'] ?? null;
			$sessions = null;
			foreach ( (array) $ov as $k ) {
				if ( 'sessions' === $k['key'] ) {
					$sessions = (int) $k['value'];
				}
			}
			if ( 'cron' === $trigger && $rec['skip_empty'] && 0 === ( $sessions ?? Query::overview( $q )['current']['sessions'] ) ) {
				return self::log( $rec, $trigger, 'skipped', $to, '', $q['period'], array(), 'Sin sesiones en el período: envío omitido.' );
			}
			$slug  = sanitize_title( $rec['name'] ) ?: 'estadisticas';
			$base  = $slug . '-' . $q['period']['from'] . '_' . $q['period']['to'];
			$sheet = ReportBuilder::sheets( $r['sections'] );
			$add   = static function ( string $name, string $bytes ) use ( &$files, &$names ) {
				$dir  = trailingslashit( get_temp_dir() ) . 'bxc-stats-' . wp_generate_password( 12, false );
				wp_mkdir_p( $dir );
				$path = $dir . '/' . sanitize_file_name( $name );
				file_put_contents( $path, $bytes ); // phpcs:ignore
				$files[] = $path;
				$names[] = $name;
			};
			foreach ( (array) $rec['formats'] as $fmt ) {
				if ( 'csv' === $fmt ) {
					$add( $base . '.csv', Export::csv( $sheet ) );
				} elseif ( 'xlsx' === $fmt ) {
					$x = Export::xlsx( $sheet );
					if ( ! is_wp_error( $x ) ) {
						$add( $base . '.xlsx', $x );
					}
				} elseif ( 'pdf' === $fmt ) {
					$pdf = ReportBuilder::pdf( $r['html'], $rec['name'] );
					if ( ! is_wp_error( $pdf ) ) {
						$add( $base . '.pdf', $pdf );
					} else {
						$error .= $pdf->get_error_message() . ' ';
					}
				}
			}
			if ( $rec['report_id'] && bxc_core()->modules()->is_active( 'reports' ) ) {
				$gen = bxc_core_service( 'reports.service' )->generate( (int) $rec['report_id'], 'inline' );
				if ( ! is_wp_error( $gen ) && ! empty( $gen['version']['id'] ) ) {
					$file = bxc_core_service( 'reports.service' )->file( (int) $gen['version']['id'], 'pdf' );
					if ( ! is_wp_error( $file ) ) {
						$add( $file['filename'], $file['bytes'] );
					}
				} elseif ( is_wp_error( $gen ) ) {
					$error .= 'Informe REPORTS: ' . $gen->get_error_message() . ' ';
				}
			}
			$subject = self::subject( $rec, $q['period'] );
			$sent    = 0;
			$fail    = array();
			$catch   = static function ( \WP_Error $e ) use ( &$fail ) {
				$fail[] = $e->get_error_message();
			};
			add_action( 'wp_mail_failed', $catch );
			$from_name = (string) CoreSettings::get( 'email_from_name' ) ?: (string) CoreSettings::get( 'brand_name' );
			$fn_filter = static fn() => $from_name;
			add_filter( 'wp_mail_from_name', $fn_filter );
			foreach ( $to as $email ) {
				if ( wp_mail( $email, $subject, $r['html'], array( 'Content-Type: text/html; charset=UTF-8' ), $files ) ) {
					++$sent;
				}
			}
			remove_filter( 'wp_mail_from_name', $fn_filter );
			remove_action( 'wp_mail_failed', $catch );
			$status = $sent === count( $to ) && $sent > 0 ? 'sent' : ( $sent ? 'partial' : 'failed' );
			if ( $fail ) {
				$error .= implode( ' | ', array_unique( $fail ) );
			}
			return self::log( $rec, $trigger, $status, $to, $subject, $q['period'], $names, trim( $error ) );
		} catch ( \Throwable $e ) {
			return self::log( $rec, $trigger, 'failed', $to, '', null, $names, $e->getMessage() );
		} finally {
			foreach ( $files as $f ) {
				wp_delete_file( $f );
				@rmdir( dirname( $f ) ); // phpcs:ignore
			}
			if ( get_current_user_id() !== $prev_user ) {
				wp_set_current_user( $prev_user );
			}
		}
	}

	private static function log( array $rec, string $trigger, string $status, array $to, string $subject, ?array $period, array $names, string $error ): array {
		global $wpdb;
		$wpdb->insert(
			Installer::t( 'deliveries' ),
			array(
				'schedule_id'  => (int) $rec['id'],
				'created_at'   => Ingest::now(),
				'status'       => $status,
				'trigger_type' => $trigger,
				'user_id'      => get_current_user_id(),
				'recipients'   => implode( ', ', $to ),
				'subject'      => mb_substr( $subject, 0, 255 ),
				'period_from'  => $period['from'] ?? null,
				'period_to'    => $period['to'] ?? null,
				'attachments'  => mb_substr( implode( ', ', $names ), 0, 255 ),
				'error'        => '' === $error ? null : mb_substr( $error, 0, 2000 ),
			)
		);
		$did = (int) $wpdb->insert_id;
		update_post_meta( (int) $rec['id'], '_bxc_stats_last', wp_json_encode( array( 'at' => gmdate( 'c' ), 'status' => $status, 'trigger' => $trigger, 'error' => $error ) ) );
		$ok = in_array( $status, array( 'sent', 'skipped' ), true );
		bxc_core_service( 'events' )->emit( $ok ? 'stats.report.sent' : 'stats.report.failed', array( 'id' => (int) $rec['id'], 'delivery_id' => $did, 'status' => $status, 'recipients' => count( $to ), 'trigger' => $trigger ) );
		bxc_core_service( 'audit' )->log( Module::ID, 'report_' . $status, sprintf( 'Envío «%s»: %s (%d destinatarios)', $rec['name'], $status, count( $to ) ), 'bxc_stats_schedule', (int) $rec['id'] );
		if ( ! $ok ) {
			bxc_core_service( 'notifications' )->notify(
				array(
					'module'    => Module::ID,
					'level'     => 'partial' === $status ? 'warning' : 'critical',
					'title'     => 'Falló el envío programado «' . $rec['name'] . '»',
					'message'   => $error ?: 'Revise la configuración de correo del sitio (SMTP).',
					'link'      => '/' . Router::base() . '/stats/schedules',
					'group_key' => 'stats:schedule:' . (int) $rec['id'],
					'user_ids'  => array_filter( array( (int) $rec['author'] ) ),
					'capability' => 'bxc_stats_reports',
				)
			);
		}
		return array( 'status' => $status, 'delivery_id' => $did, 'error' => $error );
	}

	public static function deliveries( int $schedule_id, int $limit, int $offset ): array {
		global $wpdb;
		$t     = Installer::t( 'deliveries' );
		$total = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM $t WHERE schedule_id = %d", $schedule_id ) ); // phpcs:ignore
		$rows  = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM $t WHERE schedule_id = %d ORDER BY id DESC LIMIT %d OFFSET %d", $schedule_id, $limit, $offset ), ARRAY_A ); // phpcs:ignore
		foreach ( $rows as &$r ) {
			$r['id']         = (int) $r['id'];
			$r['created_at'] = mysql_to_rfc3339( $r['created_at'] );
		}
		return array( $rows, $total );
	}
}
