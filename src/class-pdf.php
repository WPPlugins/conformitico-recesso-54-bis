<?php
/**
 * Minimal, dependency-free PDF generator for the withdrawal receipt.
 *
 * Produces a single A4 page of text using the standard Helvetica font (no font
 * embedding, no third-party library). Enough for a tamper-evident receipt; not
 * a general-purpose PDF engine.
 *
 * @package Recesso_54bis
 */

namespace Conformitico\Recesso54bis;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds a one-page text PDF document.
 */
class Pdf {

	/**
	 * Escape a string for inclusion in a PDF text literal and encode it to
	 * Windows-1252 so the standard Helvetica font renders Italian accents.
	 *
	 * @param string $text UTF-8 text.
	 * @return string
	 */
	private static function text( $text ) {

		$text = (string) $text;

		if ( function_exists( 'mb_convert_encoding' ) ) {
			$text = mb_convert_encoding( $text, 'Windows-1252', 'UTF-8' );
		} else {
			$text = wp_strip_all_tags( $text );
		}

		return str_replace( array( '\\', '(', ')', "\r", "\n" ), array( '\\\\', '\\(', '\\)', ' ', ' ' ), $text );
	}

	/**
	 * Render a PDF made of a title followed by text lines.
	 *
	 * @param string             $title Document title.
	 * @param array<int, string> $lines Body lines (already localised).
	 * @return string Raw PDF bytes.
	 */
	public static function render( $title, array $lines ) {

		// Build the content stream: title, then one line per entry.
		$content = "BT\n/F1 16 Tf\n50 800 Td\n(" . self::text( $title ) . ") Tj\n/F1 11 Tf\n";
		$first   = true;

		foreach ( $lines as $line ) {
			$content .= '0 -' . ( $first ? 30 : 16 ) . " Td\n(" . self::text( $line ) . ") Tj\n";
			$first    = false;
		}

		$content .= 'ET';

		// PDF objects.
		$objects   = array();
		$objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[] = '<< /Type /Pages /Kids [3 0 R] /Count 1 >>';
		$objects[] = '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Resources << /Font << /F1 4 0 R >> >> /Contents 5 0 R >>';
		$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objects[] = '<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . "\nendstream";

		// Assemble the file, tracking byte offsets for the xref table.
		$pdf     = "%PDF-1.4\n";
		$offsets = array();

		foreach ( $objects as $i => $body ) {
			$offsets[ $i ] = strlen( $pdf );
			$pdf          .= ( $i + 1 ) . " 0 obj\n" . $body . "\nendobj\n";
		}

		$xref_pos = strlen( $pdf );
		$count    = count( $objects ) + 1;

		$pdf .= "xref\n0 " . $count . "\n0000000000 65535 f \n";

		foreach ( $offsets as $offset ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offset );
		}

		$pdf .= "trailer\n<< /Size " . $count . " /Root 1 0 R >>\nstartxref\n" . $xref_pos . "\n%%EOF";

		return $pdf;
	}
}
