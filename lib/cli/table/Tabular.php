<?php
/**
 * PHP Command Line Tools
 *
 * This source file is subject to the MIT license that is bundled
 * with this package in the file LICENSE.
 *
 * @author    James Logsdon <dwarf@girsbrain.org>
 * @copyright 2010 James Logsdom (http://girsbrain.org)
 * @license   http://www.opensource.org/licenses/mit-license.php The MIT License
 */

namespace cli\table;

/**
 * The tabular renderer is used for displaying data in a tabular format.
 */
class Tabular extends Renderer {
	/**
	 * The tabular renderer doesn't align the columns, so it doesn't need their widths.
	 *
	 * @return bool
	 */
	public function needsWidths() {
		return false;
	}

	/**
	 * Renders a row for output.
	 *
	 * @param array<int|string, mixed> $row The table row.
	 * @return string The formatted table row.
	 */
	public function row( array $row ) {
		/** @var array<int, array<int|string, string>> $rows */
		$rows       = array();
		$first_row  = array();
		$extra_rows = array();

		foreach ( $row as $col => $value ) {
			$value       = ( isset( $value ) && ( is_scalar( $value ) || ( is_object( $value ) && method_exists( $value, '__toString' ) ) ) ) ? (string) $value : '';
			$value       = str_replace( "\t", '    ', $value );
			$split_lines = preg_split( '/\r\n|\n/', $value );
			if ( false === $split_lines ) {
				$split_lines = array( $value );
			}
			// Keep anything before the first line break on the original line
			$first_row[ $col ] = (string) array_shift( $split_lines );

			if ( ! empty( $split_lines ) ) {
				$extra_rows[ $col ] = $split_lines;
			}
		}

		$rows[] = $first_row;

		if ( ! empty( $extra_rows ) ) {
			$empty_row = array_fill_keys( array_keys( $first_row ), '' );
			foreach ( $extra_rows as $extra_col => $extra_lines ) {
				foreach ( $extra_lines as $i => $line ) {
					if ( ! isset( $rows[ $i + 1 ] ) ) {
						$rows[ $i + 1 ] = $empty_row;
					}
					$rows[ $i + 1 ][ $extra_col ] = $line;
				}
			}
		}

		$lines = array();
		foreach ( $rows as $r ) {
			$lines[] = implode( "\t", $r );
		}
		return implode( PHP_EOL, $lines );
	}
}
