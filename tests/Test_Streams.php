<?php

use cli\Colors;
use cli\Streams;
use WP_CLI\Tests\TestCase;

class Test_Streams extends TestCase {

	public function set_up(): void {
		Colors::enable( false );
		Colors::clearStringCache();
	}

	public function tear_down(): void {
		Colors::enable( false );
		Streams::setStream( 'in', STDIN );
		Streams::setStream( 'out', STDOUT );
		Streams::setStream( 'err', STDERR );
	}

	/**
	 * Create an in-memory stream pre-populated with content and rewound to start.
	 *
	 * @param string $content Initial stream content.
	 * @return resource
	 */
	private function makeMemoryStream( string $content = '' ) {
		$stream = fopen( 'php://memory', 'r+b' );
		$this->assertNotFalse( $stream );
		if ( '' !== $content ) {
			fwrite( $stream, $content );
			rewind( $stream );
		}
		return $stream;
	}

	/**
	 * Read all contents from a memory stream.
	 *
	 * @param resource $stream Stream resource.
	 * @return string
	 */
	private function readStream( $stream ): string {
		rewind( $stream );
		$contents = stream_get_contents( $stream );
		$this->assertIsString( $contents );
		return $contents;
	}

	public function test_render_line_and_err_with_empty_string_sprintf_arg(): void {
		Colors::disable( true );

		$this->assertSame( 'Value: ""', Streams::render( 'Value: "%s"', '' ) );
		$this->assertSame( '-bar', Streams::render( '%s-%s', '', 'bar' ) );
		$this->assertSame( ' x', Streams::render( '%s x', '' ) );

		// Positional sprintf placeholders must not be stripped/colorized as %0-%9 color tokens.
		$this->assertSame( ' bar', Streams::render( '%1$s %2$s', '', 'bar' ) );
		$this->assertSame( 'foo bar', Streams::render( '%1$s %2$s', 'foo', 'bar' ) );
		$this->assertSame( ' bar', Streams::render( '%G%1$s%n %2$s', '', 'bar' ) );
		$this->assertSame( 'j', Streams::render( '%10$s', 'a', 'b', 'c', 'd', 'e', 'f', 'g', 'h', 'i', 'j' ) );

		Colors::enable( true );
		$this->assertSame( ' bar', Streams::render( '%1$s %2$s', '', 'bar' ) );
		$this->assertSame( 'foo bar', Streams::render( '%1$s %2$s', 'foo', 'bar' ) );
		$this->assertSame( "\033[32;1m\033[0m bar", Streams::render( '%G%1$s%n %2$s', '', 'bar' ) );
		Colors::disable( true );

		$out = $this->makeMemoryStream();
		$err = $this->makeMemoryStream();
		Streams::setStream( 'out', $out );
		Streams::setStream( 'err', $err );

		Streams::line();
		Streams::line( '%Gx%n' );
		Streams::line( 'Value: "%s"', '' );
		$this->assertSame( "\n%Gx%n\nValue: \"\"\n", $this->readStream( $out ) );

		Streams::err();
		Streams::err( 'Error: "%s"', '' );
		$this->assertSame( "\nError: \"\"\n", $this->readStream( $err ) );
	}

	public function test_out_padded_no_double_render_and_multibyte_width(): void {
		$env_columns             = getenv( 'COLUMNS' );
		$env_shell_columns_reset = getenv( 'PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET' );

		putenv( 'PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET=1' );
		putenv( 'COLUMNS=40' );

		try {
			Colors::enable( true );

			// Escaped %% must only be unescaped once (not double-rendered).
			$out = $this->makeMemoryStream();
			Streams::setStream( 'out', $out );
			Streams::out_padded( '100%%%% done' );
			$output = $this->readStream( $out );
			$this->assertSame( str_pad( '100%% done', 40 ), $output );

			// Colorized + multibyte message must pad to exact visual display width of 40.
			$out2 = $this->makeMemoryStream();
			Streams::setStream( 'out', $out2 );
			Streams::out_padded( '%G処理中%n' );
			$output2 = $this->readStream( $out2 );
			$this->assertStringContainsString( "\033[32;1m", $output2 );
			$this->assertSame( 40, Colors::width( $output2, true ) );
		} finally {
			putenv( false === $env_columns ? 'COLUMNS' : "COLUMNS=$env_columns" );
			\cli\Shell::columns();
			putenv( false === $env_shell_columns_reset ? 'PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET' : "PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET=$env_shell_columns_reset" );
		}
	}

	public function test_input_with_format_reads_value_and_throws_on_eof(): void {
		$in = $this->makeMemoryStream( "42\n" );
		Streams::setStream( 'in', $in );
		$this->assertSame( '42', Streams::input( '%d' ) );

		// Stream is now at EOF; formatted input must throw ^D exception.
		$this->expectException( \Exception::class );
		$this->expectExceptionMessage( 'Caught ^D during input' );
		Streams::input( '%d' );
	}

	public function test_choose_rejects_multi_character_substring(): void {
		$out = $this->makeMemoryStream();
		Streams::setStream( 'out', $out );

		// With no default, 'yn' must be rejected and prompt again until 'y' is entered.
		$in = $this->makeMemoryStream( "yn\ny\n" );
		Streams::setStream( 'in', $in );
		$this->assertSame( 'y', Streams::choose( 'Continue', 'yn', null ) );

		// With a default, invalid multi-char 'yn' falls back to default 'n'.
		$in2 = $this->makeMemoryStream( "yn\n" );
		Streams::setStream( 'in', $in2 );
		$this->assertSame( 'n', Streams::choose( 'Continue', 'yn', 'n' ) );

		// Single multibyte character choice must be accepted.
		$in3 = $this->makeMemoryStream( "é\n" );
		Streams::setStream( 'in', $in3 );
		$this->assertSame( 'é', Streams::choose( 'Continue', 'éa', null ) );
	}

	public function test_menu_zero_default_duplicate_values_and_float_input(): void {
		$out = $this->makeMemoryStream();
		$err = $this->makeMemoryStream();
		Streams::setStream( 'out', $out );
		Streams::setStream( 'err', $err );

		// Zero default should appear in prompt and be returned on empty input.
		$in = $this->makeMemoryStream( "\n" );
		Streams::setStream( 'in', $in );
		$selected = Streams::menu( array( 'First', 'Second' ), 0, 'Pick' );
		$this->assertSame( '0', $selected );
		$this->assertStringContainsString( 'Pick [First]: ', $this->readStream( $out ) );

		// Duplicate item values must return the exact chosen key, not the first match.
		$out2 = $this->makeMemoryStream();
		Streams::setStream( 'out', $out2 );
		$in2 = $this->makeMemoryStream( "2\n" );
		Streams::setStream( 'in', $in2 );
		$selected2 = Streams::menu(
			array(
				'first'  => 'Duplicate',
				'second' => 'Duplicate',
			),
			null,
			'Pick'
		);
		$this->assertSame( 'second', $selected2 );

		// Float input like '1.5' must not trigger deprecation or select item 1; out-of-range prints error.
		$out3 = $this->makeMemoryStream();
		$err3 = $this->makeMemoryStream();
		Streams::setStream( 'out', $out3 );
		Streams::setStream( 'err', $err3 );
		$in3 = $this->makeMemoryStream( "1.5\n0\n2\n" );
		Streams::setStream( 'in', $in3 );
		$selected3 = Streams::menu( array( 'a' => 'Alpha', 'b' => 'Beta' ), null, 'Pick' );
		$this->assertSame( 'b', $selected3 );
		$this->assertStringContainsString( 'Invalid menu selection: out of range', $this->readStream( $err3 ) );

		// Leading plus sign like '+2' must select the 2nd item rather than falling back to default.
		$out4 = $this->makeMemoryStream();
		Streams::setStream( 'out', $out4 );
		$in4 = $this->makeMemoryStream( "+2\n" );
		Streams::setStream( 'in', $in4 );
		$selected4 = Streams::menu( array( 'a' => 'Alpha', 'b' => 'Beta' ), 'a', 'Pick' );
		$this->assertSame( 'b', $selected4 );
	}

	public function test_set_stream_allows_restoring_standard_streams_and_closing_early(): void {
		$custom = $this->makeMemoryStream();
		Streams::setStream( 'out', $custom );
		fclose( $custom );

		// Restoring standard streams multiple times must not fail on shutdown.
		Streams::setStream( 'out', STDOUT );
		Streams::setStream( 'out', STDOUT );
		$this->assertFalse( is_resource( $custom ) );
		$this->assertTrue( is_resource( STDOUT ) );
	}
}
