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

use cli\Colors;
use cli\Shell;

/**
 * The ASCII renderer renders tables with ASCII borders.
 */
class Ascii extends Renderer {
	/**
	 * Valid wrapping modes.
	 */
	private const VALID_WRAPPING_MODES = array( 'wrap', 'word-wrap', 'truncate' );

	/**
	 * Ellipsis character(s) used for truncation.
	 */
	private const ELLIPSIS = '...';

	/**
	 * Width of the ellipsis in characters.
	 */
	private const ELLIPSIS_WIDTH = 3;

	/**
	 * @var array<string, string>
	 */
	protected $_characters = array(
		'corner'  => '+',
		'line'    => '-',
		'border'  => '|',
		'padding' => ' ',
	);

	/**
	 * @var string|null
	 */
	protected $_border = null;

	/**
	 * @var int|null
	 */
	protected $_constraintWidth = null;

	/**
	 * @var bool|array<int, bool>
	 */
	protected $_pre_colorized = false;

	/**
	 * @var string
	 */
	protected $_wrapping_mode = 'wrap'; // 'wrap', 'word-wrap', or 'truncate'

	/**
	 * Maximum number of rendered lines per cell, or null for unlimited.
	 *
	 * @var int|null
	 */
	protected $_max_cell_lines = null;

	/**
	 * Set the widths of each column in the table.
	 *
	 * @param array<int|string, int> $widths   The widths of the columns.
	 * @param bool                   $fallback Whether to use these values as fallback only.
	 * @return void
	 */
	public function setWidths( array $widths, $fallback = false ) {
		if ( $fallback ) {
			foreach ( $this->_widths as $index => $value ) {
				$widths[ $index ] = $value;
			}
		}
		$this->_widths = $widths;

		if ( is_null( $this->_constraintWidth ) ) {
			$this->_constraintWidth = (int) Shell::columns();
		}
		$col_count           = count( $widths );
		$col_borders_count   = $col_count ? ( ( $col_count - 1 ) * strlen( $this->_characters['border'] ) ) : 0;
		$table_borders_count = strlen( $this->_characters['border'] ) * 2;
		$col_padding_count   = $col_count * strlen( $this->_characters['padding'] ) * 2;
		$max_width           = $this->_constraintWidth - $col_borders_count - $table_borders_count - $col_padding_count;

		if ( $widths && $max_width > 0 && array_sum( $widths ) > $max_width ) {

			$avg           = (int) floor( $max_width / count( $widths ) );
			$resize_widths = array();
			$extra_width   = 0;
			foreach ( $widths as $width ) {
				if ( $width > $avg ) {
					$resize_widths[] = $width;
				} else {
					$extra_width = $extra_width + ( $avg - $width );
				}
			}

			if ( ! empty( $resize_widths ) && $extra_width ) {
				$avg_extra_width = (int) floor( $extra_width / count( $resize_widths ) );
				foreach ( $widths as &$width ) {
					if ( in_array( $width, $resize_widths, true ) ) {
						$width = $avg + $avg_extra_width;
						array_shift( $resize_widths );
						// Last item gets the cake
						if ( empty( $resize_widths ) ) {
							$width = 0; // Zero it so not in sum.
							$width = $max_width - array_sum( $widths );
						}
					}
				}
				unset( $width );
			}
		}

		$this->_widths = $widths;
		// Reset border cache when widths change
		$this->_border = null;
	}

	/**
	 * Set the constraint width for the table
	 *
	 * @param int $constraintWidth
	 * @return void
	 */
	public function setConstraintWidth( $constraintWidth ) {
		$this->_constraintWidth = $constraintWidth;
	}

	/**
	 * Set the wrapping mode for table cells.
	 *
	 * @param string $mode One of: 'wrap' (default - wrap at character boundaries),
	 *                     'word-wrap' (wrap at word boundaries), or 'truncate' (truncate with ellipsis).
	 * @return void
	 */
	public function setWrappingMode( $mode ) {
		if ( ! in_array( $mode, self::VALID_WRAPPING_MODES, true ) ) {
			throw new \InvalidArgumentException( "Invalid wrapping mode '$mode'. Must be one of: " . implode( ', ', self::VALID_WRAPPING_MODES ) );
		}
		$this->_wrapping_mode = $mode;
	}

	/**
	 * Set the maximum number of rendered lines per cell.
	 *
	 * Cells that wrap to more than this many lines are truncated with an ellipsis
	 * on the final rendered line, preserving UTF-8 boundaries and ANSI color codes.
	 *
	 * @param int|null $max_lines Maximum number of lines per cell (>= 1), or null for unlimited.
	 * @return void
	 */
	public function setMaxCellLines( $max_lines ) {
		if ( null !== $max_lines && $max_lines < 1 ) {
			throw new \InvalidArgumentException( "Invalid max cell lines '$max_lines'. Must be null or a positive integer." );
		}
		$this->_max_cell_lines = $max_lines;
	}

	/**
	 * Set the characters used for rendering the Ascii table.
	 *
	 * The keys `corner`, `line` and `border` are used in rendering.
	 *
	 * @param array<string, string> $characters Characters used in rendering.
	 * @return void
	 */
	public function setCharacters( array $characters ) {
		$this->_characters = array_merge( $this->_characters, $characters );
		// Reset border cache when characters change
		$this->_border = null;
	}

	/**
	 * Render a border for the top and bottom and separating the headers from the
	 * table rows.
	 *
	 * @return string  The table border.
	 */
	public function border() {
		if ( ! isset( $this->_border ) ) {
			$this->_border = $this->_characters['corner'];
			foreach ( $this->_widths as $width ) {
				$this->_border .= str_repeat( $this->_characters['line'], $width + 2 );
				$this->_border .= $this->_characters['corner'];
			}
		}

		return $this->_border;
	}

	/**
	 * Renders a row for output.
	 *
	 * @param array<int|string, mixed> $row The table row.
	 * @return string The formatted table row.
	 */
	public function row( array $row ) {

		$max_extra_rows = 0;
		$extra_rows     = array();
		$col_keys       = array_keys( $row );

		if ( count( $row ) > 0 ) {
			foreach ( $row as $col => $value ) {
				$value              = ( is_scalar( $value ) || ( is_object( $value ) && method_exists( $value, '__toString' ) ) ) ? (string) $value : '';
				$col_width          = $this->_widths[ $col ];
				$encoding           = function_exists( 'mb_detect_encoding' ) ? mb_detect_encoding( $value, null, true /*strict*/ ) : false;
				$original_val_width = Colors::width( $value, self::isPreColorized( $col ), $encoding );
				if ( $col_width && ( $original_val_width > $col_width || strpos( $value, "\n" ) !== false ) ) {
					$split_lines = preg_split( '/\r\n|\n/', $value );
					if ( false === $split_lines ) {
						$split_lines = array( $value );
					}

					$wrapped_lines = array();
					$line_limit    = null !== $this->_max_cell_lines ? $this->_max_cell_lines + 1 : null;
					$is_colorized  = self::isPreColorized( $col );
					foreach ( $split_lines as $line ) {
						$remaining = null !== $line_limit ? $line_limit - count( $wrapped_lines ) : null;
						foreach ( $this->wrapText( $line, $col_width, $encoding, $is_colorized, $remaining ) as $wrapped_line ) {
							$wrapped_lines[] = $wrapped_line;
							if ( null !== $line_limit && count( $wrapped_lines ) >= $line_limit ) {
								break 2;
							}
						}
					}

					if ( null !== $this->_max_cell_lines && count( $wrapped_lines ) > $this->_max_cell_lines ) {
						$wrapped_lines = array_slice( $wrapped_lines, 0, $this->_max_cell_lines );
						$last_index    = $this->_max_cell_lines - 1;
						$wrapped_lines[ $last_index ] = $this->appendEllipsis( $wrapped_lines[ $last_index ], $col_width, $encoding, $is_colorized );
					}

					$row[ $col ] = isset( $wrapped_lines[0] ) ? $wrapped_lines[0] : '';
					$extra_count = count( $wrapped_lines ) - 1;
					if ( $extra_count > 0 ) {
						$extra_rows[ $col ] = $wrapped_lines;
						if ( $extra_count > $max_extra_rows ) {
							$max_extra_rows = $extra_count;
						}
					}
				}
			}
		}

		$row = array_map( array( $this, 'padColumn' ), $row, $col_keys );
		array_unshift( $row, '' ); // First border
		array_push( $row, '' ); // Last border

		$lines = array( join( $this->_characters['border'], $row ) );
		for ( $i = 1; $i <= $max_extra_rows; $i++ ) {
			$row_values = array();
			foreach ( $col_keys as $col ) {
				$row_values[ $col ] = isset( $extra_rows[ $col ][ $i ] ) ? $extra_rows[ $col ][ $i ] : '';
			}

			$row_values = array_map( array( $this, 'padColumn' ), $row_values, $col_keys );
			array_unshift( $row_values, '' ); // First border
			array_push( $row_values, '' ); // Last border

			$lines[] = join( $this->_characters['border'], $row_values );
		}
		return implode( PHP_EOL, $lines );
	}

	/**
	 * Truncate a rendered line if needed so an ellipsis fits within the column width.
	 *
	 * Preserves UTF-8 character boundaries, East Asian double-width characters,
	 * and ANSI color escape sequences.
	 *
	 * @param string      $line            The line to append an ellipsis to.
	 * @param int         $width           The column width.
	 * @param string|bool $encoding        The text encoding.
	 * @param bool        $is_precolorized Whether the text is pre-colorized.
	 * @return string The truncated line with ellipsis (when width permits).
	 */
	protected function appendEllipsis( $line, $width, $encoding, $is_precolorized ) {
		if ( $width <= self::ELLIPSIS_WIDTH ) {
			if ( $is_precolorized ) {
				$wrapped = Colors::wrapPreColorized( $line, $width, $encoding );
				return isset( $wrapped[0] ) ? $wrapped[0] : '';
			}
			return (string) \cli\safe_substr( $line, 0, $width, true /*is_width*/, $encoding );
		}

		$max_content_width = $width - self::ELLIPSIS_WIDTH;
		$line_width        = Colors::width( $line, $is_precolorized, $encoding );
		if ( $line_width <= $max_content_width ) {
			return $line . self::ELLIPSIS;
		}

		if ( $is_precolorized ) {
			$wrapped   = Colors::wrapPreColorized( $line, $max_content_width, $encoding );
			$truncated = isset( $wrapped[0] ) ? $wrapped[0] : '';
			return $truncated . self::ELLIPSIS;
		}

		$truncated = (string) \cli\safe_substr( $line, 0, $max_content_width, true /*is_width*/, $encoding );
		return $truncated . self::ELLIPSIS;
	}

	/**
	 * Get the alignment for a column.
	 *
	 * @param int|string $column Column index.
	 * @return int Alignment constant (STR_PAD_LEFT, STR_PAD_RIGHT, or STR_PAD_BOTH).
	 */
	private function getColumnAlignment( $column ) {
		$column_name = isset( $this->_headers[ $column ] ) ? $this->_headers[ $column ] : '';
		if ( $column_name !== '' && array_key_exists( $column_name, $this->_alignments ) ) {
			return $this->_alignments[ $column_name ];
		}
		return Column::ALIGN_LEFT;
	}

	/**
	 * Pad a column value.
	 *
	 * @param string     $content The column content.
	 * @param int|string $column  The column index.
	 * @return string The padded column.
	 */
	private function padColumn( $content, $column ) {
		$content = (string) $content;
		if ( '' === $content ) {
			return $this->_characters['padding'] . str_repeat( ' ', max( 0, $this->_widths[ $column ] ) ) . $this->_characters['padding'];
		}
		$alignment = $this->getColumnAlignment( $column );
		$content   = str_replace( "\t", '    ', $content );
		return $this->_characters['padding'] . Colors::pad( $content, $this->_widths[ $column ], $this->isPreColorized( $column ), false, $alignment ) . $this->_characters['padding'];
	}

	/**
	 * Set whether items are pre-colorized.
	 *
	 * @param bool|array<int, bool> $pre_colorized A boolean to set all columns in the table as pre-colorized, or an array of booleans keyed by column index (number) to set individual columns as pre-colorized.
	 * @return void
	 */
	public function setPreColorized( $pre_colorized ) {
		$this->_pre_colorized = $pre_colorized;
	}

	/**
	 * Wrap text based on the configured wrapping mode.
	 *
	 * @param string      $text            The text to wrap.
	 * @param int         $width           The maximum width.
	 * @param string|bool $encoding        The text encoding.
	 * @param bool        $is_precolorized Whether the text is pre-colorized.
	 * @param int|null    $max_lines       Optional. Stop wrapping once this many lines are produced.
	 * @return array<int, string> Array of wrapped lines.
	 */
	protected function wrapText( $text, $width, $encoding, $is_precolorized, $max_lines = null ) {
		if ( ! $width ) {
			return array( $text );
		}

		$text_width = Colors::width( $text, $is_precolorized, $encoding );

		// If text fits, no wrapping needed
		if ( $text_width <= $width ) {
			return array( $text );
		}

		// Handle truncate mode
		if ( 'truncate' === $this->_wrapping_mode ) {
			return array( $this->appendEllipsis( $text, $width, $encoding, $is_precolorized ) );
		}

		// Handle word-wrap mode
		if ( 'word-wrap' === $this->_wrapping_mode ) {
			return $this->wordWrap( $text, $width, $encoding, $is_precolorized );
		}

		// Default: character-boundary wrapping
		if ( $is_precolorized ) {
			return Colors::wrapPreColorized( $text, $width, $encoding );
		}

		return $this->wrapPlainText( $text, $width, $encoding, $max_lines );
	}

	/**
	 * Wrap non-colorized text at character boundaries in linear time.
	 *
	 * @param string      $text      The text to wrap.
	 * @param int         $width     The maximum display width per line.
	 * @param string|bool $encoding  The text encoding.
	 * @param int|null    $max_lines Optional. Stop wrapping once this many lines are produced.
	 * @return array<int, string> Array of wrapped lines.
	 */
	protected function wrapPlainText( $text, $width, $encoding, $max_lines = null ) {
		if ( $width < 1 || '' === $text ) {
			return array( $text );
		}

		$is_utf8_compatible = ( ! $encoding || 'UTF-8' === $encoding || 'ASCII' === $encoding );

		// Fast path for printable ASCII strings.
		if ( $is_utf8_compatible && 0 === preg_match( '/[^\x20-\x7e]/', $text ) ) {
			if ( null !== $max_lines && $max_lines > 0 ) {
				$text = substr( $text, 0, $width * $max_lines );
			}
			return str_split( $text, $width );
		}

		// UTF-8 with ICU: extract chunks by byte offset without re-scanning the remaining string.
		if ( ( ! $encoding || 'UTF-8' === $encoding ) && \cli\can_use_icu() && function_exists( 'grapheme_extract' ) && is_int( grapheme_strlen( $text ) ) ) {
			$eaw_regex = \cli\get_unicode_regexs( 'eaw' );
			assert( is_string( $eaw_regex ) );

			$wrapped_lines = array();
			$byte_offset   = 0;
			$text_bytes    = strlen( $text );

			while ( $byte_offset < $text_bytes && ( null === $max_lines || count( $wrapped_lines ) < $max_lines ) ) {
				$next  = $byte_offset;
				$chunk = grapheme_extract( $text, $width, GRAPHEME_EXTR_COUNT, $byte_offset, $next );
				if ( false === $chunk || '' === $chunk || $next <= $byte_offset ) {
					break;
				}
				if ( preg_match( $eaw_regex, $chunk ) ) {
					$chunk       = \cli\_safe_substr_eaw( $chunk, $width );
					$chunk_bytes = strlen( $chunk );
					if ( 0 === $chunk_bytes ) {
						break;
					}
					$wrapped_lines[] = $chunk;
					$byte_offset    += $chunk_bytes;
				} else {
					$wrapped_lines[] = $chunk;
					/** @var int $next */
					$byte_offset = $next;
				}
			}

			return $wrapped_lines;
		}

		// UTF-8 with PCRE \X: split into grapheme clusters once in O(N).
		if ( ( ! $encoding || 'UTF-8' === $encoding ) && \cli\can_use_pcre_x() ) {
			if ( false !== preg_match_all( '/\X/u', $text, $matches ) && ! preg_last_error() ) {
				$eaw_regex = \cli\get_unicode_regexs( 'eaw' );
				assert( is_string( $eaw_regex ) );

				$wrapped_lines = array();
				$current_line  = '';
				$current_width = 0;

				foreach ( $matches[0] as $char ) {
					$char_width = preg_match( $eaw_regex, $char ) ? 2 : 1;
					if ( $current_width + $char_width > $width && $current_width > 0 ) {
						$wrapped_lines[] = $current_line;
						if ( null !== $max_lines && count( $wrapped_lines ) >= $max_lines ) {
							return $wrapped_lines;
						}
						$current_line  = '';
						$current_width = 0;
					}
					$current_line  .= $char;
					$current_width += $char_width;
				}

				if ( '' !== $current_line ) {
					$wrapped_lines[] = $current_line;
				}

				return $wrapped_lines;
			}
		}

		// Legacy encodings fallback using mb_substr with advancing character offset.
		if ( function_exists( 'mb_substr' ) && ( $encoding || function_exists( 'mb_detect_encoding' ) ) ) {
			$mb_encoding   = $encoding ? $encoding : mb_detect_encoding( $text, null, true /*strict*/ );
			$char_len      = is_string( $mb_encoding ) ? mb_strlen( $text, $mb_encoding ) : mb_strlen( $text );
			$wrapped_lines = array();
			for ( $offset = 0; $offset < $char_len && ( null === $max_lines || count( $wrapped_lines ) < $max_lines ); $offset += $width ) {
				$wrapped_lines[] = is_string( $mb_encoding )
					? mb_substr( $text, $offset, $width, $mb_encoding )
					: mb_substr( $text, $offset, $width );
			}
			return $wrapped_lines;
		}

		if ( null !== $max_lines && $max_lines > 0 ) {
			$text = substr( $text, 0, $width * $max_lines );
		}
		return str_split( $text, $width );
	}

	/**
	 * Wrap text at word boundaries.
	 *
	 * @param string      $text      The text to wrap.
	 * @param int         $width     The maximum width.
	 * @param string|bool $encoding  The text encoding.
	 * @param bool        $is_precolorized Whether the text is pre-colorized.
	 * @return array<int, string> Array of wrapped lines.
	 */
	protected function wordWrap( $text, $width, $encoding, $is_precolorized ) {
		$wrapped_lines      = array();
		$current_line       = '';
		$current_line_width = 0;
		$active_color       = '';

		// Split by spaces and hyphens while keeping the delimiters
		$words = preg_split( '/(\s+|-)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
		if ( false === $words ) {
			$words = array( $text );
		}

		foreach ( $words as $word ) {
			$word_width = Colors::width( $word, $is_precolorized, $encoding );

			// If this word alone exceeds the width, we need to split it
			if ( $word_width > $width ) {
				// Flush current line if not empty
				if ( $current_line !== '' ) {
					if ( $is_precolorized && '' !== $active_color ) {
						$current_line .= Colors::getResetCode();
					}
					$wrapped_lines[]    = $current_line;
					$current_line       = '';
					$current_line_width = 0;
				}

				$chunks = $is_precolorized
					? Colors::wrapPreColorized( $active_color . $word, $width, $encoding )
					: $this->wrapPlainText( $word, $width, $encoding );
				foreach ( $chunks as $chunk ) {
					$wrapped_lines[] = $chunk;
				}
				if ( $is_precolorized ) {
					$active_color = self::trackActiveAnsiColor( $word, $active_color );
				}
				continue;
			}

			// Check if adding this word would exceed the width
			if ( $current_line !== '' && $current_line_width + $word_width > $width ) {
				// Start a new line
				if ( $is_precolorized && '' !== $active_color ) {
					$current_line .= Colors::getResetCode();
				}
				$wrapped_lines[]    = $current_line;
				$current_line       = ( $is_precolorized ? $active_color : '' ) . $word;
				$current_line_width = $word_width;
			} else {
				// Add to current line
				$current_line       .= $word;
				$current_line_width += $word_width;
			}

			if ( $is_precolorized ) {
				$active_color = self::trackActiveAnsiColor( $word, $active_color );
			}
		}

		// Add any remaining content
		if ( $current_line !== '' ) {
			$wrapped_lines[] = $current_line;
		}

		return $wrapped_lines ?: array( '' );
	}

	/**
	 * Track cumulative active ANSI SGR sequences after processing a text segment.
	 *
	 * @param string $segment      Text segment to scan for ANSI codes.
	 * @param string $active_color Currently active ANSI sequences, or empty string.
	 * @return string Updated active ANSI sequences.
	 */
	private static function trackActiveAnsiColor( $segment, $active_color ) {
		if ( false === strpos( $segment, "\x1b[" ) ) {
			return $active_color;
		}

		if ( preg_match_all( '/\x1b\[[0-9;:]*m/', $segment, $matches ) ) {
			foreach ( $matches[0] as $code ) {
				if ( "\x1b[0m" === $code || "\x1b[m" === $code ) {
					$active_color = '';
				} elseif ( 0 === strncmp( $code, "\x1b[0;", 4 ) || 0 === strncmp( $code, "\x1b[0:", 4 ) ) {
					$active_color = $code;
				} else {
					$active_color .= $code;
				}
			}
		}

		return $active_color;
	}

	/**
	 * Is a column pre-colorized?
	 *
	 * @param int|string $column Column index to check.
	 * @return bool True if whole table is marked as pre-colorized, or if the individual column is pre-colorized; else false.
	 */
	public function isPreColorized( $column ) {
		if ( is_bool( $this->_pre_colorized ) ) {
			return $this->_pre_colorized;
		}
		if ( is_array( $this->_pre_colorized ) && isset( $this->_pre_colorized[ $column ] ) ) {
			return $this->_pre_colorized[ $column ];
		}
		return false;
	}
}
