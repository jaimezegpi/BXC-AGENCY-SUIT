<?php
namespace BXC\Stats;

defined( 'ABSPATH' ) || exit;

/**
 * Exportación sin dependencias: CSV (UTF-8 con BOM, separador configurable) y XLSX (Office Open XML mínimo con
 * varias hojas, mediante ZipArchive). Reemplaza PHPExcel/PHPMailer incluidos en BXC-Stats 1.x.
 * Protección contra inyección de fórmulas en hojas de cálculo (=, +, -, @ al inicio).
 */
final class Export {
	public static function safe( $v ): string {
		$v = (string) $v;
		return '' !== $v && in_array( $v[0], array( '=', '+', '-', '@', "\t", "\r" ), true ) && ! is_numeric( $v ) ? "'" . $v : $v;
	}

	/**
	 * @param array<int,array{title:string,columns:array,rows:array}> $sheets
	 */
	public static function csv( array $sheets, string $sep = ';' ): string {
		$fh = fopen( 'php://temp', 'w+' );
		fwrite( $fh, "\xEF\xBB\xBF" );
		foreach ( $sheets as $i => $sh ) {
			if ( count( $sheets ) > 1 ) {
				if ( $i ) {
					fputcsv( $fh, array(), $sep );
				}
				fputcsv( $fh, array( $sh['title'] ), $sep );
			}
			fputcsv( $fh, array_map( static fn( $c ) => $c['label'], $sh['columns'] ), $sep );
			foreach ( $sh['rows'] as $r ) {
				fputcsv( $fh, array_map( static fn( $c ) => self::safe( self::cell( $r, $c ) ), $sh['columns'] ), $sep );
			}
		}
		rewind( $fh );
		$out = (string) stream_get_contents( $fh );
		fclose( $fh );
		return $out;
	}

	private static function cell( array $r, array $c ) {
		$v = $r[ $c['key'] ] ?? '';
		if ( is_bool( $v ) ) {
			return $v ? 'Sí' : 'No';
		}
		if ( is_array( $v ) ) {
			return implode( ', ', array_map( static fn( $k, $x ) => is_int( $k ) ? (string) $x : $k . ': ' . ( is_scalar( $x ) ? $x : '' ), array_keys( $v ), $v ) );
		}
		return $v;
	}

	public static function xlsx_available(): bool {
		return class_exists( 'ZipArchive' );
	}

	/** @return string|\WP_Error Bytes del XLSX. */
	public static function xlsx( array $sheets ): string|\WP_Error {
		if ( ! self::xlsx_available() ) {
			return new \WP_Error( 'bxc_xlsx_unavailable', 'El servidor no tiene ZipArchive: use CSV.', array( 'status' => 500 ) );
		}
		if ( ! function_exists( 'wp_tempnam' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php'; // No se carga en REST ni en WP-Cron.
		}
		$tmp = wp_tempnam( 'bxc-stats-xlsx' );
		$zip = new \ZipArchive();
		if ( true !== $zip->open( $tmp, \ZipArchive::OVERWRITE | \ZipArchive::CREATE ) ) {
			return new \WP_Error( 'bxc_xlsx_failed', 'No se pudo crear el archivo XLSX.', array( 'status' => 500 ) );
		}
		$x     = static fn( $s ) => htmlspecialchars( (string) $s, ENT_XML1 | ENT_QUOTES, 'UTF-8' );
		$names = array();
		$used  = array();
		foreach ( $sheets as $i => $sh ) {
			$n = mb_substr( preg_replace( '/[\[\]\*\?\/\\\\:]/', ' ', (string) $sh['title'] ) ?: 'Hoja ' . ( $i + 1 ), 0, 28 );
			while ( isset( $used[ mb_strtolower( $n ) ] ) ) {
				$n = mb_substr( $n, 0, 25 ) . ' ' . ( $i + 1 );
			}
			$used[ mb_strtolower( $n ) ] = 1;
			$names[]                     = $n;
		}
		$ct = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>';
		$wb   = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets>';
		$rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">';
		foreach ( $sheets as $i => $sh ) {
			$n     = $i + 1;
			$ct   .= '<Override PartName="/xl/worksheets/sheet' . $n . '.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>';
			$wb   .= '<sheet name="' . $x( $names[ $i ] ) . '" sheetId="' . $n . '" r:id="rId' . $n . '"/>';
			$rels .= '<Relationship Id="rId' . $n . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet' . $n . '.xml"/>';
			$xml   = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetViews><sheetView workbookViewId="0"><pane ySplit="1" topLeftCell="A2" activePane="bottomLeft" state="frozen"/></sheetView></sheetViews><sheetData>';
			$xml  .= '<row r="1">';
			foreach ( array_values( $sh['columns'] ) as $ci => $c ) {
				$xml .= '<c r="' . self::col( $ci ) . '1" t="inlineStr" s="1"><is><t>' . $x( $c['label'] ) . '</t></is></c>';
			}
			$xml .= '</row>';
			foreach ( array_values( $sh['rows'] ) as $ri => $r ) {
				$rn   = $ri + 2;
				$xml .= '<row r="' . $rn . '">';
				foreach ( array_values( $sh['columns'] ) as $ci => $c ) {
					$v   = self::cell( $r, $c );
					$ref = self::col( $ci ) . $rn;
					if ( ( is_int( $v ) || is_float( $v ) ) && 'text' !== ( $c['format'] ?? '' ) ) {
						$xml .= '<c r="' . $ref . '"><v>' . ( is_float( $v ) ? rtrim( rtrim( sprintf( '%.4F', $v ), '0' ), '.' ) : $v ) . '</v></c>';
					} else {
						$xml .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">' . $x( self::safe( $v ) ) . '</t></is></c>';
					}
				}
				$xml .= '</row>';
			}
			$xml .= '</sheetData></worksheet>';
			$zip->addFromString( 'xl/worksheets/sheet' . $n . '.xml', $xml );
		}
		$ct   .= '</Types>';
		$wb   .= '</sheets></workbook>';
		$rels .= '<Relationship Id="rId' . ( count( $sheets ) + 1 ) . '" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/></Relationships>';
		$zip->addFromString( '[Content_Types].xml', $ct );
		$zip->addFromString( '_rels/.rels', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>' );
		$zip->addFromString( 'xl/workbook.xml', $wb );
		$zip->addFromString( 'xl/_rels/workbook.xml.rels', $rels );
		$zip->addFromString( 'xl/styles.xml', '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="2"><xf/><xf fontId="1" applyFont="1"/></cellXfs></styleSheet>' );
		$zip->close();
		$bytes = (string) file_get_contents( $tmp ); // phpcs:ignore
		wp_delete_file( $tmp );
		return $bytes;
	}

	private static function col( int $i ): string {
		$s = '';
		for ( $i++; $i > 0; $i = intdiv( $i - 1, 26 ) ) {
			$s = chr( 65 + ( $i - 1 ) % 26 ) . $s;
		}
		return $s;
	}
}
