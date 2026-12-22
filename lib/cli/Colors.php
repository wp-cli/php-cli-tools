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

namespace cli;

/**
 * Change the color of text.
 *
 * Reference: http://graphcomp.com/info/specs/ansi_col.html#colors
 */
class Colors {
	/** @var array<string, array<string, int>> */
	static protected $_colors = array(
		'color' => array(
			'black'   => 30,
			'red'	 => 31,
			'green'   => 32,
			'yellow'  => 33,
			'blue'	=> 34,
			'magenta' => 35,
			'cyan'	=> 36,
			'white'   => 37
		),
		'style' => array(
			'bright'	 => 1,
			'dim'		=> 2,
			'underline' => 4,
			'blink'	  => 5,
			'reverse'	=> 7,
			'hidden'	 => 8
		),
		'background' => array(
			'black'   => 40,
			'red'	 => 41,
			'green'   => 42,
			'yellow'  => 43,
			'blue'	=> 44,
			'magenta' => 45,
			'cyan'	=> 46,
			'white'   => 47
		)
	);
	/** @var bool|null */
	static protected $_enabled = null;

	/** @var array<string, array<string, string>> */
	static protected $_string_cache = array();

	/** @var array<string, string>|null */
	static protected $_colorize_map = null;

	/** @var array<string, string>|null */
	static protected $_decolorize_tokens_map = null;

	/**
	 * Enable colorized output.
	 *
	 * @param bool $force Force enable.
	 * @return void
	 */
	static public function enable($force = true) {
		self::$_enabled = $force === true ? true : null;
	}

	/**
	 * Disable colorized output.
	 *
	 * @param bool $force Force disable.
	 * @return void
	 */
	static public function disable($force = true) {
		self::$_enabled = $force === true ? false : null;
	}

	/**
	 * Check if we should colorize output based on local flags and shell type.
	 *
	 * Only check the shell type if `Colors::$_enabled` is null and `$colored` is null.
	 *
	 * @param bool|null $colored Force enable or disable the colorized output.
	 * @return bool
	 */
	static public function shouldColorize($colored = null) {
		return self::$_enabled === true ||
			(self::$_enabled !== false &&
				($colored === true ||
					($colored !== false && Streams::isTty())));
	}

	/**
	 * Set the color.
	 *
	 * @param string|array<string, string|int>  $color  The name of the color or style to set, or an array of options.
	 * @return string
	 */
	static public function color($color) {
		if (!is_array($color)) {
			$color = compact('color');
		}

		$color += array('color' => null, 'style' => null, 'background' => null);

		if ($color['color'] == 'reset') {
			return "\033[0m";
		}

		$colors = array();
		foreach (array('color', 'style', 'background') as $type) {
			$code = $color[$type];
			if (isset($code) && isset(self::$_colors[$type][$code])) {
				$colors[] = self::$_colors[$type][$code];
			}
		}

		if (empty($colors)) {
			$colors[] = 0;
		}

		return "\033[" . join(';', $colors) . "m";
	}

	/**
	 * Get cached token-to-ANSI translation map for `strtr()`.
	 *
	 * @return array<string, string>
	 */
	static protected function getColorizeMap() {
		if ( null === self::$_colorize_map ) {
			$map = array( '%%' => '%' );
			foreach ( self::getColors() as $key => $value ) {
				$map[ $key ] = self::color( $value );
			}
			self::$_colorize_map = $map;
		}
		return self::$_colorize_map;
	}

	/**
	 * Get cached token-stripping translation map for `strtr()`.
	 *
	 * @return array<string, string>
	 */
	static protected function getDecolorizeTokensMap() {
		if ( null === self::$_decolorize_tokens_map ) {
			$map = array( '%%' => '%' );
			foreach ( array_keys( self::getColors() ) as $key ) {
				$map[ $key ] = '';
			}
			self::$_decolorize_tokens_map = $map;
		}
		return self::$_decolorize_tokens_map;
	}

	/**
	 * Colorize a string using helpful string formatters. If the `Streams::$out` points to a TTY coloring will be enabled,
	 * otherwise disabled. You can control this check with the `$colored` parameter.
	 *
	 * @param string   $string
	 * @param boolean  $colored  Force enable or disable the colorized output. If left as `null` the TTY will control coloring.
	 * @return string
	 */
	static public function colorize($string, $colored = null) {
		$passed = $string;

		if (!self::shouldColorize($colored)) {
			return self::decolorize( $passed, 2 /*keep_encodings*/ );
		}

		$md5 = md5($passed);
		if (isset(self::$_string_cache[$md5]['colorized'])) {
			return self::$_string_cache[$md5]['colorized'];
		}

		if ( false !== strpos( $string, '%' ) ) {
			$string = strtr( $string, self::getColorizeMap() );
		}

		self::cacheString($passed, $string);

		return $string;
	}

	/**
	 * Remove color information from a string.
	 *
	 * @param string $string A string with color information.
	 * @param int    $keep   Optional. If the 1 bit is set, color tokens (eg "%n") won't be stripped. If the 2 bit is set, color encodings (ANSI escapes) won't be stripped. Default 0.
	 * @return string A string with color information removed.
	 */
	static public function decolorize( $string, $keep = 0 ) {
		$string = (string) $string;

		if ( ! ( $keep & 1 ) && false !== strpos( $string, '%' ) ) {
			// Get rid of color tokens if they exist
			$string = strtr( $string, self::getDecolorizeTokensMap() );
		}

		if ( ! ( $keep & 2 ) && false !== strpos( $string, "\x1b[" ) ) {
			// Remove ANSI color/style escape sequences if they exist
			$stripped = preg_replace( '/\x1b\[[0-9;:]*m/', '', $string );
			if ( null !== $stripped ) {
				$string = $stripped;
			}
		}

		return $string;
	}

	/**
	 * Cache the original, colorized, and decolorized versions of a string.
	 *
	 * @param string $passed The original string before colorization.
	 * @param string $colorized The string after running through self::colorize.
	 * @param string $deprecated Optional. Not used. Default null.
	 * @return void
	 */
	static public function cacheString( $passed, $colorized, $deprecated = null ) {
		self::$_string_cache[md5($passed)] = array(
			'passed'      => $passed,
			'colorized'   => $colorized,
			'decolorized' => self::decolorize($passed), // Not very useful but keep for BC.
		);
	}

	/**
	 * Return the length of the string without color codes.
	 *
	 * @param string  $string  the string to measure
	 * @return int
	 */
	static public function length($string) {
		return safe_strlen( self::decolorize( $string ) );
	}

	/**
	 * Return the width (length in characters) of the string without color codes if enabled.
	 *
	 * @param string      $string        The string to measure.
	 * @param bool        $pre_colorized Optional. Set if the string is pre-colorized. Default false.
	 * @param string|bool $encoding      Optional. The encoding of the string. Default false.
	 * @return int
	 */
	static public function width( $string, $pre_colorized = false, $encoding = false ) {
		return strwidth( $pre_colorized || self::shouldColorize() ? self::decolorize( $string, $pre_colorized ? 1 /*keep_tokens*/ : 0 ) : $string, $encoding );
	}

	/**
	 * Pad the string to a certain display length.
	 *
	 * @param string      $string        The string to pad.
	 * @param int         $length        The display length.
	 * @param bool        $pre_colorized Optional. Set if the string is pre-colorized. Default false.
	 * @param string|bool $encoding      Optional. The encoding of the string. Default false.
	 * @param int         $pad_type      Optional. Can be STR_PAD_RIGHT, STR_PAD_LEFT, or STR_PAD_BOTH. If pad_type is not specified it is assumed to be STR_PAD_RIGHT.
	 * @return string
	 */
	static public function pad( $string, $length, $pre_colorized = false, $encoding = false, $pad_type = STR_PAD_RIGHT ) {
		$string = (string) $string;

		$real_length = self::width( $string, $pre_colorized, $encoding );
		$diff = strlen( $string ) - $real_length;
		$length += $diff;

		return str_pad( $string, $length, ' ', $pad_type );
	}

	/**
	 * Get the color mapping array.
	 *
	 * @return array<string, array<string, string|int>> Array of color tokens mapped to colors and styles.
	 */
	static public function getColors() {
		return array(
			'%y' => array('color' => 'yellow'),
			'%g' => array('color' => 'green'),
			'%b' => array('color' => 'blue'),
			'%r' => array('color' => 'red'),
			'%p' => array('color' => 'magenta'),
			'%m' => array('color' => 'magenta'),
			'%c' => array('color' => 'cyan'),
			'%w' => array('color' => 'white'),
			'%k' => array('color' => 'black'),
			'%n' => array('color' => 'reset'),
			'%Y' => array('color' => 'yellow', 'style' => 'bright'),
			'%G' => array('color' => 'green', 'style' => 'bright'),
			'%B' => array('color' => 'blue', 'style' => 'bright'),
			'%R' => array('color' => 'red', 'style' => 'bright'),
			'%P' => array('color' => 'magenta', 'style' => 'bright'),
			'%M' => array('color' => 'magenta', 'style' => 'bright'),
			'%C' => array('color' => 'cyan', 'style' => 'bright'),
			'%W' => array('color' => 'white', 'style' => 'bright'),
			'%K' => array('color' => 'black', 'style' => 'bright'),
			'%N' => array('color' => 'reset', 'style' => 'bright'),
			'%3' => array('background' => 'yellow'),
			'%2' => array('background' => 'green'),
			'%4' => array('background' => 'blue'),
			'%1' => array('background' => 'red'),
			'%5' => array('background' => 'magenta'),
			'%6' => array('background' => 'cyan'),
			'%7' => array('background' => 'white'),
			'%0' => array('background' => 'black'),
			'%F' => array('style' => 'blink'),
			'%U' => array('style' => 'underline'),
			'%8' => array('style' => 'reverse'),
			'%9' => array('style' => 'bright'),
			'%_' => array('style' => 'bright')
		);
	}

	/**
	 * Get the cached string values.
	 *
	 * @return array<string, array<string, string>> The cached string values.
	 */
	static public function getStringCache() {
		return self::$_string_cache;
	}

	/**
	 * Clear the string cache.
	 *
	 * @return void
	 */
	static public function clearStringCache() {
		self::$_string_cache = array();
	}

	/**
	 * Get the ANSI reset code.
	 *
	 * @return string The ANSI reset code.
	 */
	static public function getResetCode() {
		return "\x1b[0m";
	}

	/**
	 * Wrap a pre-colorized string at a specific width, preserving color codes.
	 *
	 * This function wraps text that contains ANSI color codes, ensuring that:
	 * 1. Color codes are never split in the middle
	 * 2. Active colors are properly terminated and restored across line breaks
	 * 3. The wrapped segments maintain the correct display width
	 *
	 * Note: This implementation tracks only the most recent ANSI code and does not
	 * support layered formatting (e.g., bold + color). When multiple formatting
	 * codes are applied, only the last one will be preserved across line breaks.
	 *
	 * @param string      $string   The string to wrap (with ANSI codes).
	 * @param int         $width    The maximum display width per line.
	 * @param string|bool $encoding Optional. The encoding of the string. Default false.
	 * @return array<int, string> Array of wrapped string segments.
	 */
	static public function wrapPreColorized( $string, $width, $encoding = false ) {
		if ( $width <= 0 ) {
			return array( $string );
		}

		$wrapped = array();
		$current_line = '';
		$current_width = 0;
		$active_color = '';

		// Pattern to match ANSI escape sequences
		$ansi_pattern = '/(\x1b\[[0-9;:]*m)/';

		// Split the string into parts: ANSI codes and text
		$parts = preg_split( $ansi_pattern, $string, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );

		if ( false === $parts ) {
			$parts = array( $string );
		}

		$is_utf8_compatible = ( ! $encoding || 'UTF-8' === $encoding || 'ASCII' === $encoding );

		foreach ( $parts as $part ) {
			// Check if this part is an ANSI code
			if ( 0 === strncmp( $part, "\x1b[", 2 ) && preg_match( '/^\x1b\[[0-9;:]*m$/', $part ) ) {
				// It's an ANSI code, add it to current line without counting width
				$current_line .= $part;

				// Track the active color - check for reset codes consistently
				if ( "\x1b[0m" === $part || "\x1b[m" === $part ) {
					// Reset code (ESC[0m or ESC[m)
					$active_color = '';
				} else {
					// Non-reset color/formatting code
					$active_color = $part;
				}
			} elseif ( $is_utf8_compatible && 0 === preg_match( '/[^\x20-\x7e]/', $part ) ) {
				// Fast path for printable ASCII text: slice directly in O(N).
				$part_len = strlen( $part );
				$offset   = 0;

				while ( $offset < $part_len ) {
					$remaining_width = $width - $current_width;
					if ( $remaining_width <= 0 ) {
						if ( '' !== $active_color ) {
							$current_line .= self::getResetCode();
						}
						$wrapped[]       = $current_line;
						$current_line    = $active_color;
						$current_width   = 0;
						$remaining_width = $width;
					}

					$chunk          = substr( $part, $offset, $remaining_width );
					$chunk_len      = strlen( $chunk );
					$current_line  .= $chunk;
					$current_width += $chunk_len;
					$offset        += $chunk_len;
				}
			} else {
				// Split UTF-8 text into grapheme clusters once to avoid O(N^2) safe_substr calls.
				// Prefer ICU grapheme_extract() when available so boundaries match strwidth()/safe_substr().
				$chars = false;
				if ( ! $encoding || 'UTF-8' === $encoding ) {
					if ( function_exists( 'grapheme_extract' ) && function_exists( 'grapheme_strlen' ) && is_int( grapheme_strlen( $part ) ) ) {
						$chars       = array();
						$byte_offset = 0;
						$part_bytes  = strlen( $part );
						while ( $byte_offset < $part_bytes ) {
							$next = $byte_offset;
							$char = grapheme_extract( $part, 1, GRAPHEME_EXTR_COUNT, $byte_offset, $next );
							if ( false === $char || '' === $char || $next <= $byte_offset ) {
								$chars = false;
								break;
							}
							$chars[] = $char;
							/** @var int $next */
							$byte_offset = $next;
						}
					} elseif ( \cli\can_use_pcre_x() ) {
						$chars = preg_split( '/(\X)/u', $part, -1, PREG_SPLIT_DELIM_CAPTURE | PREG_SPLIT_NO_EMPTY );
						if ( preg_last_error() ) {
							$chars = false;
						}
					}
				}

				if ( false !== $chars ) {
					foreach ( $chars as $char ) {
						$char_width = ( 1 === strlen( $char ) && $char >= "\x20" && $char <= "\x7e" ) ? 1 : \cli\strwidth( $char, $encoding );

						// Check if adding this character would exceed the width
						if ( $current_width + $char_width > $width && $current_width > 0 ) {
							if ( '' !== $active_color ) {
								$current_line .= self::getResetCode();
							}
							$wrapped[]     = $current_line;
							$current_line  = $active_color;
							$current_width = 0;
						}

						$current_line  .= $char;
						$current_width += $char_width;
					}
				} else {
					// Fallback for legacy non-UTF-8 encodings.
					$text_length = \cli\safe_strlen( $part, $encoding );
					$offset      = 0;

					while ( $offset < $text_length ) {
						$char = \cli\safe_substr( $part, $offset, 1, false, $encoding );
						assert( is_string( $char ) );
						$char_width = \cli\strwidth( $char, $encoding );

						if ( $current_width + $char_width > $width && $current_width > 0 ) {
							if ( '' !== $active_color ) {
								$current_line .= self::getResetCode();
							}
							$wrapped[]     = $current_line;
							$current_line  = $active_color;
							$current_width = 0;
						}

						$current_line  .= $char;
						$current_width += $char_width;
						$offset++;
					}
				}
			}
		}

		// Add the last line if there's any displayable content
		if ( $current_width > 0 ) {
			$wrapped[] = $current_line;
		}

		return $wrapped;
	}
}
