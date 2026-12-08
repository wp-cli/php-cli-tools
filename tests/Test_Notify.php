<?php

use cli\Colors;
use cli\notify\Dots;
use cli\notify\Spinner;
use cli\progress\Bar;
use cli\Streams;
use WP_CLI\Tests\TestCase;

class Test_Notify extends TestCase {

	/** @var string */
	private $_mock_file = '';

	public function set_up(): void {
		$mock_file = tempnam( sys_get_temp_dir(), 'temp' );
		$this->assertNotFalse( $mock_file );
		$this->_mock_file = $mock_file;
		$resource         = fopen( $this->_mock_file, 'wb' );
		$this->assertNotFalse( $resource );
		Streams::setStream( 'out', $resource );
		Colors::enable( false );
		Colors::clearStringCache();
	}

	public function tear_down(): void {
		Colors::enable( false );
		if ( '' !== $this->_mock_file && file_exists( $this->_mock_file ) ) {
			unlink( $this->_mock_file );
		}
	}

	public function test_dots_display_does_not_corrupt_speed_iteration(): void {
		$dots = new class( 'Working', 3, 0 ) extends Dots {
			public function setTimingForTest( int $start, float $tick, int $current ): void {
				$this->_start   = $start;
				$this->_tick    = $tick;
				$this->_current = $current;
			}

			public function getSpeedIteration(): int {
				return $this->_iteration;
			}
		};

		// Simulate 100 ticks over 2 seconds, calling display() multiple times first.
		$dots->setTimingForTest( time() - 2, microtime( true ) - 2.0, 100 );
		$dots->display();
		$dots->display();
		$dots->display();

		// speed() should have incremented $_iteration only once, not once per display() frame.
		$this->assertSame( 1, $dots->getSpeedIteration() );
		$this->assertGreaterThan( 30, $dots->speed() );
	}

	public function test_spinner_display_does_not_corrupt_speed_iteration(): void {
		$spinner = new class( 'Spinning', 0 ) extends Spinner {
			public function setTimingForTest( int $start, float $tick, int $current ): void {
				$this->_start   = $start;
				$this->_tick    = $tick;
				$this->_current = $current;
			}

			public function getSpeedIteration(): int {
				return $this->_iteration;
			}
		};

		$spinner->setTimingForTest( time() - 2, microtime( true ) - 2.0, 100 );
		$spinner->display();
		$spinner->display();
		$spinner->display();
		$spinner->display();

		$this->assertSame( 1, $spinner->getSpeedIteration() );
		$this->assertGreaterThan( 30, $spinner->speed() );
	}

	public function test_notify_reset_clears_tick_iteration_and_speed(): void {
		$dots = new class( 'Working', 3, 0 ) extends Dots {
			public function seedState(): void {
				$this->_start             = time() - 2;
				$this->_tick              = microtime( true ) - 2.0;
				$this->_current           = 50;
				$this->_iteration         = 5;
				$this->_speed             = 25.0;
				$this->_display_iteration = 2;
			}

			/**
			 * @return array{tick: float|int|null, iteration: int, speed: float|int, display_iteration: int}
			 */
			public function inspectState(): array {
				return array(
					'tick'              => $this->_tick,
					'iteration'         => $this->_iteration,
					'speed'             => $this->_speed,
					'display_iteration' => $this->_display_iteration,
				);
			}
		};

		$dots->seedState();
		$dots->reset();

		$this->assertSame(
			array(
				'tick'              => null,
				'iteration'         => 0,
				'speed'             => 0,
				'display_iteration' => 0,
			),
			$dots->inspectState()
		);
		$this->assertSame( 0, $dots->speed() );
	}

	public function test_progress_reset_accepts_zero_and_validates_negative(): void {
		$bar = new Bar( 'Test', 10 );
		$bar->increment( 5 );

		$bar->reset( 0 );
		$this->assertSame( '0', $bar->total() );
		$this->assertSame( '0', $bar->current() );
		$this->assertEquals( 1, $bar->percent() );

		$this->expectException( \InvalidArgumentException::class );
		$bar->reset( -1 );
	}

	public function test_format_time_accepts_float_without_deprecation(): void {
		$bar = new Bar( 'Test', 10 );
		$this->assertSame( '02:05', $bar->formatTime( 125.7 ) );
		$this->assertSame( '00:00', $bar->formatTime( 0 ) );
	}

	public function test_bar_display_width_with_multibyte_and_colored_messages(): void {
		$env_columns             = getenv( 'COLUMNS' );
		$env_is_windows          = getenv( 'WP_CLI_TEST_IS_WINDOWS' );
		$env_shell_columns_reset = getenv( 'PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET' );

		putenv( 'PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET=1' );
		putenv( 'COLUMNS=60' );
		putenv( 'WP_CLI_TEST_IS_WINDOWS=0' );

		try {
			// Multibyte double-width CJK message ("処理中" = 9 bytes, 6 display columns).
			$bar = new Bar( '処理中', 10 );
			$bar->increment( 5 );
			$bar->display();

			$output = file_get_contents( $this->_mock_file );
			$this->assertIsString( $output );
			$this->assertSame( 60, Colors::width( $output, true ) );

			// Colorized message ("%GLoading%n" = 18 bytes with ANSI codes, 7 display columns).
			$resource = fopen( $this->_mock_file, 'wb' );
			$this->assertNotFalse( $resource );
			Streams::setStream( 'out', $resource );
			Colors::enable( true );

			$bar_colored = new Bar( '%GLoading%n', 10 );
			$bar_colored->increment( 5 );
			$bar_colored->display();

			$colored_output = file_get_contents( $this->_mock_file );
			$this->assertIsString( $colored_output );
			$this->assertStringContainsString( "\033[32;1m", $colored_output );
			$this->assertSame( 60, Colors::width( $colored_output, true ) );
		} finally {
			putenv( false === $env_columns ? 'COLUMNS' : "COLUMNS=$env_columns" );
			if ( false === $env_is_windows ) {
				putenv( 'WP_CLI_TEST_IS_WINDOWS' );
			} else {
				putenv( "WP_CLI_TEST_IS_WINDOWS=$env_is_windows" );
			}
			\cli\Shell::columns();
			putenv( false === $env_shell_columns_reset ? 'PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET' : "PHP_CLI_TOOLS_TEST_SHELL_COLUMNS_RESET=$env_shell_columns_reset" );
		}
	}
}
