<?php

namespace cli;

class Streams {

	/** @var resource */
	protected static $out = STDOUT;
	/** @var resource */
	protected static $in = STDIN;
	/** @var resource */
	protected static $err = STDERR;

	/**
	 * Call a method on this class.
	 *
	 * @param string $func The method name.
	 * @param array<int, mixed> $args The arguments.
	 * @return mixed
	 */
	static function _call( $func, $args ) {
		$method = array( __CLASS__, $func );
		assert( is_callable( $method ) );
		return call_user_func_array( $method, $args );
	}

	/**
	 * Check if the stream is a TTY.
	 *
	 * @return bool
	 */
	public static function isTty() {
		if ( function_exists( 'stream_isatty' ) ) {
			return stream_isatty( static::$out );
		} else {
			return ( function_exists( 'posix_isatty' ) && posix_isatty( static::$out ) );
		}
	}

	/**
	 * Handles rendering strings. If extra scalar arguments are given after the `$msg`
	 * the string will be rendered with `sprintf`. If the second argument is an `array`
	 * then each key in the array will be the placeholder name. Placeholders are of the
	 * format {:key}.
	 *
	 * @param string  $msg  The message to render.
	 * @param mixed   ...$args Either scalar arguments or a single array argument.
	 * @return string  The rendered string.
	 */
	public static function render( $msg, ...$args ) {
		// No string replacement is needed
		if ( empty( $args ) ) {
			return Colors::shouldColorize() ? Colors::colorize( $msg ) : $msg;
		}

		// If the first argument is not an array just pass to sprintf
		if ( ! is_array( $args[0] ) ) {
			// Protect sprintf positional placeholders (e.g. %1$s, %2$d) from color token matching (%0-%9)
			$positional_placeholders = array();
			if ( false !== strpos( $msg, '$' ) ) {
				$sentinel = "\x00CLI_SPRINTF_POS_";
				while ( false !== strpos( $msg, $sentinel ) ) {
					$sentinel .= '_';
				}
				$msg = (string) preg_replace_callback(
					'/(%%)|(%[1-9][0-9]*\$)/',
					static function ( $matches ) use ( &$positional_placeholders, $sentinel ) {
						if ( ! isset( $matches[2] ) ) {
							return $matches[0];
						}
						$token                             = $sentinel . count( $positional_placeholders ) . "\x00";
						$positional_placeholders[ $token ] = $matches[2];
						return $token;
					},
					$msg
				);
			}

			// Normalize color tokens before sprintf: colorize or strip them so no raw %tokens reach sprintf
			if ( Colors::shouldColorize() ) {
				$msg = Colors::colorize( $msg );
			} else {
				$msg = Colors::decolorize( $msg );
			}

			if ( ! empty( $positional_placeholders ) ) {
				$msg = strtr( $msg, $positional_placeholders );
			}

			// Escape percent characters for sprintf
			$msg = (string) preg_replace( '/(%([^\w]|$))/', '%$1', $msg );

			$sprintf_args = array_merge( array( $msg ), $args );
			/** @var string $rendered */
			$rendered = call_user_func_array( 'sprintf', $sprintf_args );
			return $rendered;
		}

		// Here we do named replacement so formatting strings are more understandable
		foreach ( $args[0] as $key => $value ) {
			$msg = str_replace( '{:' . $key . '}', is_scalar( $value ) ? (string) $value : '', $msg );
		}
		return Colors::shouldColorize() ? Colors::colorize( $msg ) : $msg;
	}

	/**
	 * Shortcut for printing to `STDOUT`. The message and parameters are passed
	 * through `sprintf` before output.
	 *
	 * @param string  $msg  The message to output in `printf` format.
	 * @param mixed   ...$args Either scalar arguments or a single array argument.
	 * @return void
	 * @see \cli\render()
	 */
	public static function out( $msg, ...$args ) {
		$rendered = self::_call( 'render', func_get_args() );
		fwrite( static::$out, is_scalar( $rendered ) ? (string) $rendered : '' );
	}

	/**
	 * Pads `$msg` to the width of the shell before passing to `cli\out`.
	 *
	 * @param string  $msg  The message to pad and pass on.
	 * @param mixed   ...$args Either scalar arguments or a single array argument.
	 * @return void
	 * @see cli\out()
	 */
	public static function out_padded( $msg, ...$args ) {
		$rendered = self::_call( 'render', func_get_args() );
		$msg      = is_scalar( $rendered ) ? (string) $rendered : '';
		fwrite( static::$out, Colors::pad( $msg, \cli\Shell::columns(), true ) );
	}

	/**
	 * Prints a message to `STDOUT` with a newline appended. See `\cli\out` for
	 * more documentation.
	 *
	 * @param string $msg     The message to print.
	 * @param mixed  ...$args Either scalar arguments or a single array argument.
	 * @return void
	 * @see cli\out()
	 */
	public static function line( $msg = '', ...$args ) {
		$call_args    = func_get_args();
		$call_args[0] = ( isset( $call_args[0] ) && is_scalar( $call_args[0] ) ? (string) $call_args[0] : '' ) . "\n";

		self::_call( 'out', $call_args );
	}

	/**
	 * Shortcut for printing to `STDERR`. The message and parameters are passed
	 * through `sprintf` before output.
	 *
	 * @param string  $msg  The message to output in `printf` format. With no string,
	 *                      a newline is printed.
	 * @param mixed   ...$args Either scalar arguments or a single array argument.
	 * @return void
	 */
	public static function err( $msg = '', ...$args ) {
		$call_args    = func_get_args();
		$call_args[0] = ( isset( $call_args[0] ) && is_scalar( $call_args[0] ) ? (string) $call_args[0] : '' ) . "\n";
		$rendered     = self::_call( 'render', $call_args );
		fwrite( static::$err, is_scalar( $rendered ) ? (string) $rendered : '' );
	}

	/**
	 * Takes input from `STDIN` in the given format. If an end of transmission
	 * character is sent (^D), an exception is thrown.
	 *
	 * @param string  $format  A valid input format. See `fscanf` for documentation.
	 *                         If none is given, all input up to the first newline
	 *                         is accepted.
	 * @param boolean $hide    If true will hide what the user types in.
	 * @return string  The input with whitespace trimmed.
	 * @throws \Exception  Thrown if ctrl-D (EOT) is sent as input.
	 */
	public static function input( $format = null, $hide = false ) {
		if ( $hide ) {
			Shell::hide();
		}

		if ( $format ) {
			$result = fscanf( static::$in, $format . "\n", $line );
			if ( false === $result ) {
				$line = false;
			}
		} else {
			$line = fgets( static::$in );
		}

		if ( $hide ) {
			Shell::hide( false );
			echo "\n";
		}

		if ( $line === false ) {
			throw new \Exception( 'Caught ^D during input' );
		}

		return trim( (string) $line );
	}

	/**
	 * Displays an input prompt. If no default value is provided the prompt will
	 * continue displaying until input is received.
	 *
	 * @param string      $question The question to ask the user.
	 * @param bool|string $default  A default value if the user provides no input.
	 * @param string      $marker   A string to append to the question and default value
	 *                              on display.
	 * @param boolean     $hide     Optionally hides what the user types in.
	 * @return string  The users input.
	 * @see cli\input()
	 */
	public static function prompt( $question, $default = false, $marker = ': ', $hide = false ) {
		if ( $default && strpos( $question, '[' ) === false ) {
			$question .= ' [' . $default . ']';
		}

		while ( true ) {
			self::out( $question . $marker );
			$line = self::input( null, $hide );

			if ( trim( $line ) !== '' ) {
				return $line;
			}
			if ( $default !== false ) {
				return (string) $default;
			}
		}
	}

	/**
	 * Presents a user with a multiple choice question, useful for 'yes/no' type
	 * questions (which this public static function defaults too).
	 *
	 * @param string  $question  The question to ask the user.
	 * @param string  $choice    A string of characters allowed as a response. Case is ignored.
	 * @param string|null $default   The default choice. NULL if a default is not allowed.
	 * @return string  The users choice.
	 * @see cli\prompt()
	 */
	public static function choose( $question, $choice = 'yn', $default = 'n' ) {
		if ( ! is_string( $choice ) ) {
			$choice = join( '', $choice );
		}

		// Make every choice character lowercase except the default
		if ( null !== $default ) {
			$choice = str_ireplace( $default, strtoupper( $default ), strtolower( $choice ) );
		} else {
			$choice = strtolower( $choice );
		}
		// Separate each choice with a forward-slash
		$choices = trim( join( '/', str_split( $choice ) ), '/' );

		while ( true ) {
			$line = self::prompt( sprintf( '%s? [%s]', $question, $choices ), $default ?? false, '' );

			if ( 1 === safe_strlen( $line ) && stripos( $choice, $line ) !== false ) {
				return strtolower( $line );
			}
			if ( ! empty( $default ) ) {
				return strtolower( $default );
			}
		}
	}

	/**
	 * Displays an array of strings as a menu where a user can enter a number to
	 * choose an option. The array must be a single dimension with either strings
	 * or objects with a `__toString()` method.
	 *
	 * @param array<int|string, mixed> $items   The list of items the user can choose from.
	 * @param int|string|null          $default The index of the default item.
	 * @param string                   $title   The message displayed to the user when prompted.
	 * @return string  The index of the chosen item.
	 * @see cli\line()
	 * @see cli\input()
	 * @see cli\err()
	 */
	public static function menu( $items, $default = null, $title = 'Choose an item' ) {
		$map  = array_values( $items );
		$keys = array_keys( $items );

		if ( null !== $default && '' !== $default && strpos( $title, '[' ) === false && isset( $items[ $default ] ) ) {
			$default_item = $items[ $default ];
			$default_str  = '';
			if ( is_scalar( $default_item ) ) {
				$default_str = (string) $default_item;
			} elseif ( is_object( $default_item ) && method_exists( $default_item, '__toString' ) ) {
				$default_str = (string) $default_item;
			}
			$title .= ' [' . $default_str . ']';
		}

		foreach ( $map as $idx => $item ) {
			$item_str = '';
			if ( is_scalar( $item ) ) {
				$item_str = (string) $item;
			} elseif ( is_object( $item ) && method_exists( $item, '__toString' ) ) {
				$item_str = (string) $item;
			}
			self::line( '  %d. %s', $idx + 1, $item_str );
		}
		self::line();

		while ( true ) {
			fwrite( static::$out, sprintf( '%s: ', $title ) );
			$line = self::input();

			if ( preg_match( '/^[+-]?\d+$/', $line ) ) {
				$idx = (int) $line - 1;
				if ( isset( $map[ $idx ] ) ) {
					return (string) $keys[ $idx ];
				}

				self::err( 'Invalid menu selection: out of range' );
			} elseif ( isset( $default ) ) {
				return (string) $default;
			}
		}
	}

	/**
	 * Sets one of the streams (input, output, or error) to a `stream` type resource.
	 *
	 * Valid $whichStream values are:
	 *    - 'in'   (default: STDIN)
	 *    - 'out'  (default: STDOUT)
	 *    - 'err'  (default: STDERR)
	 *
	 * Any custom streams will be closed for you on shutdown, so please don't close stream
	 * resources used with this method.
	 *
	 * @param string    $whichStream  The stream property to update
	 * @param resource  $stream       The new stream resource to use
	 * @return void
	 * @throws \Exception Thrown if $stream is not a resource of the 'stream' type.
	 */
	public static function setStream( $whichStream, $stream ) {
		if ( ! is_resource( $stream ) || get_resource_type( $stream ) !== 'stream' ) {
			throw new \Exception( 'Invalid resource type!' );
		}
		if ( property_exists( __CLASS__, $whichStream ) ) {
			static::${$whichStream} = $stream;
		}
		if ( STDIN !== $stream && STDOUT !== $stream && STDERR !== $stream ) {
			register_shutdown_function(
				function () use ( $stream ) {
					if ( is_resource( $stream ) ) {
						fclose( $stream );
					}
				}
			);
		}
	}
}
