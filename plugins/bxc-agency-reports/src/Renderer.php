<?php
namespace BXC\Reports;

defined( 'ABSPATH' ) || exit;

/**
 * Convierte una instantánea (datos congelados) en HTML autónomo.
 * - Mismo HTML para PDF (dompdf) y para la versión web: maquetación con tablas, CSS en línea, sin scripts,
 *   imágenes y gráficos como data-URI. Todo texto se escapa; los textos libres pasan por wp_kses.
 * - Marca cada dato: real, ≈ estimado o «No disponible» (con motivo).
 */
final class Renderer {
	private array $s;
	private array $d;
	private string $mode;
	private array $images;
	private bool $used_estimate = false;
	private bool $used_unavailable = false;

	private function __construct( array $snap, string $mode, array $images ) {
		$this->s      = $snap;
		$this->d      = $snap['design'];
		$this->mode   = $mode;
		$this->images = $images;
	}

	public static function html( array $snap, string $mode = 'pdf', array $images = array() ): string {
		return ( new self( $snap, $mode, $images ) )->build();
	}

	private static function e( $s ): string {
		return esc_html( (string) $s );
	}

	private function build(): string {
		$body = '';
		if ( $this->s['branding']['show_cover'] ) {
			$body .= $this->cover();
		} else {
			$body .= $this->header_block();
		}
		$visible = array_values( array_filter( $this->s['sections'], static fn( $x ) => empty( $x['hidden'] ) ) );
		if ( $this->s['branding']['show_toc'] ) {
			$body .= $this->toc( $visible );
		}
		$n = 0;
		foreach ( $visible as $sec ) {
			$html = $this->section( $sec, $n );
			if ( '' !== $html ) {
				$body .= $html;
			}
		}
		$body .= $this->legend();
		$title = $this->s['report']['title'];
		return '<!DOCTYPE html><html lang="es"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>' . self::e( $title ) . '</title><style>' . $this->css() . '</style></head><body class="' . ( 'screen' === $this->mode ? 'screen' : 'pdf' ) . ' d-' . esc_attr( $this->d['density'] ) . '">'
			. ( 'pdf' === $this->mode ? $this->running() : '' )
			. '<div class="doc">' . $body . '</div>'
			. ( 'screen' === $this->mode ? $this->screen_footer() : '' )
			. '</body></html>';
	}

	private function css(): string {
		$p   = $this->d['primary'];
		$a   = $this->d['accent'];
		$pad = 'dense' === $this->d['density'] ? '4px 6px' : '6px 8px';
		return "
@page { margin: 22mm 16mm 20mm 16mm; }
* { box-sizing: border-box; }
body { font-family: 'DejaVu Sans', Arial, sans-serif; font-size: 10pt; color: #1f2933; line-height: 1.45; margin: 0; }
body.screen { background: #eef1f4; padding: 24px 12px; font-size: 15px; }
body.screen .doc { max-width: 860px; margin: 0 auto; background: #fff; padding: 40px 48px; box-shadow: 0 1px 4px rgba(0,0,0,.12); }
@media (max-width: 640px) { body.screen .doc { padding: 20px 16px; } body.screen .kpis td { display: block; width: auto !important; } }
h1, h2, h3, h4 { color: $p; margin: 0 0 6px; line-height: 1.25; }
h2 { page-break-after: avoid; font-size: 15pt; padding-bottom: 4px; border-bottom: 2px solid $a; margin-top: 4px; }
h3 { page-break-after: avoid; font-size: 11.5pt; margin-top: 10px; }
p { margin: 0 0 8px; }
a { color: $a; }
.muted { color: #6b7785; }
.small { font-size: 8.5pt; }
.section { margin: 0 0 18px; page-break-inside: auto; }
.keep { page-break-inside: avoid; }
.pb { page-break-after: always; height: 0; }
.cover { page-break-after: always; }
.cover-band { background: $p; color: #fff; padding: 28px 28px 24px; margin: 0 0 22px; }
.cover-band h1 { color: #fff; font-size: 24pt; margin: 0 0 6px; }
.cover-band .sub { color: #fff; font-size: 12pt; opacity: .9; }
.cover-full { background: $p; color: #fff; padding: 60px 32px 40px; min-height: 200mm; }
.cover-full h1 { color: #fff; font-size: 28pt; }
.cover-full .sub, .cover-full .muted { color: #fff; }
.cover-plain h1 { font-size: 22pt; }
.cover .logo { max-height: 60px; max-width: 220px; margin-bottom: 18px; }
.cover-meta { width: 100%; border-collapse: collapse; margin-top: 14px; }
.cover-meta td { padding: 6px 0; border-bottom: 1px solid #e3e7eb; vertical-align: top; }
.cover-meta td.k { width: 34%; color: #6b7785; }
.cover-full .cover-meta td { border-color: rgba(255,255,255,.3); }
.cover-full .cover-meta td.k { color: #fff; opacity: .8; }
.badge { display: inline-block; padding: 1px 7px; border-radius: 9px; font-size: 8pt; background: #eef1f4; color: #4a5560; }
.badge.conf { background: #fdecea; color: #a12a1f; }
.hdr { width: 100%; border-collapse: collapse; margin-bottom: 16px; border-bottom: 3px solid $p; }
.hdr td { padding: 0 0 8px; vertical-align: bottom; }
.kpis { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 0 -6px 6px; table-layout: fixed; }
.kpis td { border: 1px solid #e3e7eb; border-top: 3px solid $a; padding: 8px 10px; vertical-align: top; background: #fafbfc; }
.kpis td.na { border-top-color: #c3cad1; background: #f5f6f7; }
.kpis td.est { border-top-style: dashed; }
.kpi-l { font-size: 8.5pt; color: #6b7785; }
.kpi-v { font-size: 15pt; font-weight: bold; color: #1f2933; margin: 2px 0; line-height: 1.2; }
.d-airy .kpi-v { font-size: 17pt; }
.kpis td.na .kpi-v { font-size: 10.5pt; color: #7b8794; font-weight: normal; }
.kpi-d { font-size: 8.5pt; font-weight: bold; }
.good { color: #1e7d32; } .bad { color: #b3261e; } .neutral { color: #6b7785; }
.kpi-n { font-size: 7.5pt; color: #7b8794; margin-top: 2px; }
.chart { margin: 6px 0 10px; text-align: center; }
.chart img { width: 100%; max-width: 680px; height: auto; }
.chart-t { font-size: 9pt; color: #4a5560; font-weight: bold; text-align: left; margin-bottom: 2px; }
table.data { width: 100%; border-collapse: collapse; margin: 4px 0 10px; font-size: 9pt; }
table.data th { text-align: left; background: $p; color: #fff; padding: $pad; font-weight: bold; }
table.data td { padding: $pad; border-bottom: 1px solid #e3e7eb; vertical-align: top; word-wrap: break-word; }
table.data tr:nth-child(even) td { background: #f8f9fa; }
table.data .r { text-align: right; white-space: nowrap; }
table.data tr.f-critical td { color: #b3261e; }
table.data tr.f-warning td { color: #8a5a00; }
td.url { font-size: 8pt; word-break: break-all; }
.note { border-left: 3px solid #c3cad1; background: #f5f6f7; padding: 6px 10px; margin: 4px 0 10px; font-size: 9pt; color: #4a5560; }
.note.partial { border-left-color: #f2994a; background: #fef6ee; }
.note.na { border-left-color: #c3cad1; }
.summary li { margin-bottom: 4px; }
.summary ul { margin: 0 0 8px 18px; padding: 0; }
.rich ul, .rich ol { margin: 0 0 8px 18px; padding: 0; }
.rich blockquote { margin: 0 0 8px; padding-left: 10px; border-left: 3px solid $a; color: #4a5560; }
.img { text-align: center; margin: 6px 0 10px; }
.img img { max-width: 100%; max-height: 180mm; }
.caption { font-size: 8.5pt; color: #6b7785; margin-top: 4px; }
.toc { width: 100%; border-collapse: collapse; margin-bottom: 18px; }
.toc td { padding: 4px 0; border-bottom: 1px dotted #c3cad1; }
.legend { margin-top: 18px; padding-top: 8px; border-top: 1px solid #e3e7eb; font-size: 8pt; color: #6b7785; }
.run-h { position: fixed; top: -14mm; left: 0; right: 0; font-size: 8pt; color: #7b8794; border-bottom: 1px solid #e3e7eb; padding-bottom: 3px; }
.run-f { position: fixed; bottom: -12mm; left: 0; right: 0; font-size: 7.5pt; color: #7b8794; }
.sfoot { max-width: 860px; margin: 12px auto 0; font-size: 12px; color: #6b7785; text-align: center; }
";
	}

	/* ------------------------------------------------------------------ Bloques */

	private function meta_rows(): array {
		$r   = array();
		$per = $this->s['period'];
		if ( ! empty( $this->s['client']['name'] ) ) {
			$r['Cliente'] = $this->s['client']['name'];
		}
		if ( ! empty( $this->s['campaign']['name'] ) ) {
			$r['Campaña'] = $this->s['campaign']['name'];
		}
		$r['Período'] = $per['label'];
		if ( $per['compare'] ) {
			$r['Comparado con'] = Format::value( $per['prev_from'], 'date' ) . ' – ' . Format::value( $per['prev_to'], 'date' );
		}
		$r['Tipo de informe']         = $this->s['report']['type_label'];
		$r['Datos actualizados al']   = $this->s['data_as_of'] ? Format::value( $this->s['data_as_of'], 'datetime' ) : 'Sin datos sincronizados';
		$r['Generado']                = Format::value( $this->s['generated_at'], 'datetime' ) . ( $this->s['generated_by'] ? ' por ' . $this->s['generated_by'] : '' );
		if ( $this->s['version'] ) {
			$r['Versión'] = (string) $this->s['version'];
		}
		return $r;
	}

	private function logo(): string {
		$src = $this->s['branding']['logo'] ?? '';
		return $src ? '<img class="logo" src="' . esc_attr( $src ) . '" alt="Logotipo">' : '';
	}

	private function cover(): string {
		$style = $this->d['cover'];
		$b     = $this->s['branding'];
		$rows  = '';
		foreach ( $this->meta_rows() as $k => $v ) {
			$rows .= '<tr><td class="k">' . self::e( $k ) . '</td><td>' . self::e( $v ) . '</td></tr>';
		}
		$head  = $this->logo();
		$head .= '<h1>' . self::e( $this->s['report']['title'] ) . '</h1>';
		if ( $this->s['report']['subtitle'] ) {
			$head .= '<div class="sub">' . self::e( $this->s['report']['subtitle'] ) . '</div>';
		}
		$agency = $b['agency_name'] ? '<p class="muted" style="margin-top:18px">' . self::e( $b['agency_name'] ) . '</p>' : '';
		$conf   = $b['confidential'] ? '<p><span class="badge conf">Confidencial</span></p>' : '';
		if ( 'full' === $style ) {
			return '<div class="cover cover-full">' . $head . '<table class="cover-meta">' . $rows . '</table>' . $conf . $agency . '</div>';
		}
		if ( 'plain' === $style ) {
			return '<div class="cover cover-plain">' . $head . '<table class="cover-meta">' . $rows . '</table>' . $conf . $agency . '</div>';
		}
		return '<div class="cover"><div class="cover-band">' . $head . '</div><table class="cover-meta">' . $rows . '</table>' . $conf . $agency . '</div>';
	}

	private function header_block(): string {
		$meta = $this->meta_rows();
		$line = self::e( $meta['Período'] ) . ( isset( $meta['Cliente'] ) ? ' · ' . self::e( $meta['Cliente'] ) : '' ) . ( isset( $meta['Campaña'] ) ? ' · ' . self::e( $meta['Campaña'] ) : '' );
		return '<table class="hdr"><tr><td><h1>' . self::e( $this->s['report']['title'] ) . '</h1><div class="muted">' . $line . '</div><div class="muted small">Datos actualizados al ' . self::e( $meta['Datos actualizados al'] ) . '</div></td><td style="text-align:right">' . $this->logo() . '</td></tr></table>';
	}

	private function toc( array $secs ): string {
		$rows = '';
		$n    = 0;
		foreach ( $secs as $s ) {
			if ( 'pagebreak' === $s['type'] ) {
				continue;
			}
			++$n;
			$rows .= '<tr><td>' . $n . '. ' . self::e( $this->title_of( $s ) ) . '</td></tr>';
		}
		return '<div class="section keep"><h2>Contenido</h2><table class="toc">' . $rows . '</table></div>';
	}

	private function title_of( array $s ): string {
		if ( '' !== $s['title'] ) {
			return $s['title'];
		}
		return match ( $s['type'] ) {
			'data'        => (string) ( $s['result']['label'] ?? $s['source'] ),
			'summary'     => 'Resumen ejecutivo',
			'conclusions' => 'Conclusiones',
			'text'        => 'Notas',
			'image'       => 'Imagen',
			default       => '',
		};
	}

	private function running(): string {
		$b    = $this->s['branding'];
		$left = self::e( $this->s['report']['title'] ) . ( ! empty( $this->s['client']['name'] ) ? ' · ' . self::e( $this->s['client']['name'] ) : '' );
		$foot = $b['footer'] ?: ( $b['agency_name'] ?: '' );
		return '<div class="run-h">' . $left . ( $b['confidential'] ? ' · Confidencial' : '' ) . '</div><div class="run-f">' . self::e( $foot ) . '</div>';
	}

	private function screen_footer(): string {
		$b = $this->s['branding'];
		return '<div class="sfoot">' . self::e( $b['footer'] ?: $b['agency_name'] ) . '</div>';
	}

	private function section( array $s, int &$n ): string {
		switch ( $s['type'] ) {
			case 'pagebreak':
				return 'pdf' === $this->mode ? '<div class="pb"></div>' : '<hr style="border:0;border-top:1px dashed #c3cad1;margin:24px 0">';
			case 'summary':
				return $this->wrap( $s, $this->summary( $s ), $n );
			case 'text':
			case 'conclusions':
				if ( '' === trim( wp_strip_all_tags( (string) $s['content'] ) ) ) {
					return 'screen' === $this->mode && ! empty( $this->s['preview'] ) ? $this->wrap( $s, '<p class="muted">(Sección vacía: escriba el texto en el editor. No aparece en el informe final.)</p>', $n ) : '';
				}
				return $this->wrap( $s, '<div class="rich">' . Sections::kses( (string) $s['content'] ) . '</div>', $n );
			case 'image':
				$src = $this->images[ (int) $s['asset_id'] ] ?? '';
				if ( ! $src ) {
					return $this->wrap( $s, '<div class="note na">Imagen no disponible (recurso eliminado, sin permiso o formato no compatible).</div>', $n );
				}
				return $this->wrap( $s, '<div class="img keep"><img src="' . esc_attr( $src ) . '" alt="' . esc_attr( $s['caption'] ?: $s['title'] ) . '">' . ( $s['caption'] ? '<div class="caption">' . self::e( $s['caption'] ) . '</div>' : '' ) . '</div>', $n );
			case 'data':
				return $this->wrap( $s, $this->data( $s ), $n );
		}
		return '';
	}

	private function wrap( array $s, string $inner, int &$n ): string {
		++$n;
		return '<div class="section"><h2>' . self::e( $this->title_of( $s ) ) . '</h2>' . $inner . '</div>';
	}

	/* ------------------------------------------------------------------ Datos */

	private function data( array $s ): string {
		$r   = $s['result'] ?? array( 'status' => 'unavailable', 'note' => 'Sin datos.' );
		$out = '';
		if ( 'unavailable' === $r['status'] ) {
			$this->used_unavailable = true;
			return '<div class="note na"><strong>No disponible.</strong> ' . self::e( $r['note'] ) . '</div>';
		}
		$disp = $s['display'];
		if ( in_array( $disp, array( 'all', 'kpis' ), true ) && $r['kpis'] ) {
			$k = $r['kpis'];
			if ( $s['indicators'] ) {
				$k = array_values( array_filter( $k, static fn( $x ) => in_array( $x['key'], $s['indicators'], true ) ) );
			}
			$out .= $this->kpis( $k );
		}
		if ( in_array( $disp, array( 'all', 'chart' ), true ) ) {
			foreach ( array( 'chart', 'chart2' ) as $ck ) {
				if ( ! empty( $r[ $ck ] ) ) {
					$svg = Charts::render( $r[ $ck ], $this->d['accent'] );
					if ( $svg ) {
						$out .= '<div class="chart keep">' . ( ! empty( $r[ $ck ]['title'] ) ? '<div class="chart-t">' . self::e( $r[ $ck ]['title'] ) . '</div>' : '' ) . '<img src="' . Charts::data_uri( $svg ) . '" alt="' . esc_attr( $r[ $ck ]['title'] ?? 'Gráfico' ) . '"></div>';
					}
				}
			}
		}
		if ( in_array( $disp, array( 'all', 'table' ), true ) && ! empty( $r['table'] ) ) {
			$out .= $this->table( $r['table'] );
		}
		if ( 'partial' === $r['status'] && $r['note'] ) {
			$out .= '<div class="note partial">' . self::e( $r['note'] ) . '</div>';
		}
		foreach ( (array) $r['notes'] as $note ) {
			$out .= '<div class="note">' . self::e( $note ) . '</div>';
		}
		if ( ! empty( $s['comment'] ) ) {
			$out .= '<div class="rich">' . Sections::kses( $s['comment'] ) . '</div>';
		}
		if ( ! empty( $r['as_of'] ) && 'technical' === $this->d['key'] ) {
			$out .= '<p class="muted small">Fuente: ' . self::e( $r['source'] ) . ' · datos al ' . self::e( Format::value( $r['as_of'], 'datetime' ) ) . '</p>';
		}
		return '' === $out ? '<p class="muted">Sin datos para mostrar en el período.</p>' : $out;
	}

	private function kpis( array $kpis ): string {
		if ( ! $kpis ) {
			return '';
		}
		$per  = 'dense' === $this->d['density'] ? 5 : 4;
		$rows = array_chunk( $kpis, $per );
		$out  = '';
		foreach ( $rows as $row ) {
			$out .= '<table class="kpis keep"><tr>';
			$w    = round( 100 / $per, 2 );
			foreach ( $row as $k ) {
				$cls = '';
				if ( 'unavailable' === $k['status'] ) {
					$cls                    = 'na';
					$this->used_unavailable = true;
					$val                    = 'No disponible';
				} else {
					$val = Format::value( $k['value'], $k['format'] );
					if ( 'estimate' === $k['status'] ) {
						$cls                 = 'est';
						$val                 = '≈ ' . $val;
						$this->used_estimate = true;
					}
				}
				$dl   = Format::delta( 'unavailable' === $k['status'] ? null : $k['delta'], (bool) $k['inverse'], (string) ( $k['delta_unit'] ?? '%' ) );
				$dcls = null === $dl['good'] ? 'neutral' : ( $dl['good'] ? 'good' : 'bad' );
				$out .= '<td class="' . $cls . '" style="width:' . $w . '%"><div class="kpi-l">' . self::e( $k['label'] ) . '</div><div class="kpi-v">' . self::e( $val ) . '</div>'
					. ( $dl['text'] ? '<div class="kpi-d ' . $dcls . '">' . self::e( $dl['text'] ) . ' <span class="neutral" style="font-weight:normal">vs. anterior</span></div>' : '' )
					. ( $k['note'] ? '<div class="kpi-n">' . self::e( $k['note'] ) . '</div>' : '' )
					. '</td>';
			}
			for ( $i = count( $row ); $i < $per && count( $rows ) > 1; $i++ ) {
				$out .= '<td style="width:' . $w . '%;border:0;background:none"></td>';
			}
			$out .= '</tr></table>';
		}
		return $out;
	}

	private function table( array $t ): string {
		if ( empty( $t['rows'] ) ) {
			return ( ! empty( $t['title'] ) ? '<h3>' . self::e( $t['title'] ) . '</h3>' : '' ) . '<p class="muted">Sin registros en el período.</p>';
		}
		$out = ! empty( $t['title'] ) ? '<h3>' . self::e( $t['title'] ) . '</h3>' : '';
		$out .= '<table class="data"><thead><tr>';
		foreach ( $t['columns'] as $c ) {
			$out .= '<th' . ( 'right' === ( $c['align'] ?? '' ) ? ' class="r"' : '' ) . '>' . self::e( $c['label'] ) . '</th>';
		}
		$out .= '</tr></thead><tbody>';
		foreach ( array_slice( $t['rows'], 0, 200 ) as $row ) {
			$flag = (string) ( $row['_flag'] ?? '' );
			$out .= '<tr' . ( $flag ? ' class="f-' . esc_attr( $flag ) . '"' : '' ) . '>';
			foreach ( $t['columns'] as $c ) {
				$f    = (string) ( $c['format'] ?? 'text' );
				$v    = $row[ $c['key'] ] ?? null;
				$cls  = 'right' === ( $c['align'] ?? '' ) ? 'r' : ( 'url' === $f ? 'url' : '' );
				$out .= '<td' . ( $cls ? ' class="' . $cls . '"' : '' ) . '>' . self::e( 'text' === $f || 'url' === $f ? ( null === $v || '' === $v ? '—' : $v ) : Format::value( $v, $f ) ) . '</td>';
			}
			$out .= '</tr>';
		}
		$out .= '</tbody></table>';
		if ( count( $t['rows'] ) > 200 ) {
			$out .= '<p class="muted small">Se muestran 200 de ' . Format::n( count( $t['rows'] ) ) . ' filas.</p>';
		}
		return $out;
	}

	/* ------------------------------------------------------------------ Resumen automático */

	private function summary( array $s ): string {
		$items = Summary::build( $this->s['sections'] );
		if ( ! $items['highlights'] && ! $items['alerts'] && ! $items['missing'] ) {
			return '<p class="muted">No hay datos suficientes en el período para un resumen.</p>';
		}
		$out = '<div class="summary">';
		$out .= '<p>' . self::e( Summary::intro( $this->s ) ) . '</p>';
		if ( $items['highlights'] ) {
			$out .= '<h3>Indicadores principales</h3><ul>';
			foreach ( $items['highlights'] as $h ) {
				$out .= '<li>' . self::e( $h ) . '</li>';
			}
			$out .= '</ul>';
		}
		if ( $items['alerts'] ) {
			$out .= '<h3>Puntos de atención</h3><ul>';
			foreach ( $items['alerts'] as $h ) {
				$out .= '<li class="bad">' . self::e( $h ) . '</li>';
			}
			$out .= '</ul>';
		}
		if ( $items['missing'] ) {
			$this->used_unavailable = true;
			$out .= '<p class="muted small">Sin datos disponibles para: ' . self::e( implode( ', ', $items['missing'] ) ) . '.</p>';
		}
		return $out . '</div>';
	}

	private function legend(): string {
		$parts = array( 'Los valores sin marca son datos reales medidos por la suite en el período indicado.' );
		if ( $this->used_estimate ) {
			$parts[] = '≈ indica un valor estimado (cálculo aproximado; ver nota del indicador).';
		}
		if ( $this->used_unavailable ) {
			$parts[] = '«No disponible» indica que el dato no se mide o no existe para el alcance: nunca se reemplaza por valores inventados.';
		}
		$parts[] = 'Datos actualizados al ' . ( $this->s['data_as_of'] ? Format::value( $this->s['data_as_of'], 'datetime' ) : '—' ) . '.';
		return '<div class="legend">' . self::e( implode( ' ', $parts ) ) . '</div>';
	}
}
