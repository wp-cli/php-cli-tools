<?php

use PHPUnit\Framework\Attributes\DataProvider;
use WP_CLI\Tests\TestCase;

/**
 * Class Test_Arguments
 * @todo add more tests to increase coverage
 *
 * @backupGlobals enabled
 */
class Test_Arguments extends TestCase
{
    /**
     * Array of expected settings
     * @var array<string, mixed>
     */
    protected $settings = array();

    /**
     * Array of flags
     * @var array<string, array<string, mixed>>
     */
    protected $flags = array();

    /**
     * Array of expected options
     * @var array<string, array<string, mixed>>
     */
    protected $options = array();

    /**
     * Clear the $_SERVER['argv'] array
     */
    public static function clearArgv(): void
    {
        $_SERVER['argv'] = array();
        $_SERVER['argc'] = 0;
    }

    /**
     * Add one or more element(s) at the end of the $_SERVER['argv'] array
     *
     * @param  string|array<string> $args value(s) to add to the argv array
     */
    public static function pushToArgv($args): void
    {
        if (is_string($args)) {
            $args = explode(' ', $args);
        }

        $argv = is_array($_SERVER['argv']) ? $_SERVER['argv'] : array();
        foreach ($args as $arg) {
            $argv[] = $arg;
        }

        $_SERVER['argv'] = $argv;
        $_SERVER['argc'] = count($argv);
    }

    /**
     * Set up valid flags and options
     */
    public function set_up(): void
    {
        self::clearArgv();
        self::pushToArgv('my_script.php');

        $this->flags = array(
            'flag1' => array(
                'aliases' => 'f',
                'description' => 'Test flag 1'
            ),
            'flag2' => array(
                'description' => 'Test flag 2'
            )
        );

        $this->options = array(
            'option1' => array(
                'aliases' => 'o',
                'description' => 'Test option 1'
            ),
            'option2' => array(
                'aliases' => array('x', 'y'),
                'description' => 'Test option 2 with default',
                'default' => 'some default value'
            )
        );

        $this->settings = array(
            'strict' => true,
            'flags' => $this->flags,
            'options' => $this->options
        );

	    set_error_handler(
	      static function ( $errno, $errstr ) {
		      throw new \Exception( $errstr, $errno );
	      },
	      E_ALL
	    );
    }

    /**
     * Tear down fixtures
     */
    public function tear_down(): void
    {
        $this->flags = array();
        $this->options = array();
        $this->settings = array();
        self::clearArgv();
	    restore_error_handler();
    }

    /**
     * Test adding a flag, getting a flag and getting all flags
     */
    public function testAddFlags(): void
    {
        $args = new cli\Arguments($this->settings);

        $expectedFlags = $this->flags;
        $expectedFlags['flag1']['default'] = false;
        $expectedFlags['flag1']['stackable'] = false;
        $expectedFlags['flag2']['default'] = false;
        $expectedFlags['flag2']['stackable'] = false;
        $expectedFlags['flag2']['aliases'] = array();

        $this->assertSame($expectedFlags, $args->getFlags());

        $this->assertSame($expectedFlags['flag1'], $args->getFlag('flag1'));
        $this->assertSame($expectedFlags['flag1'], $args->getFlag('f'));

        $expectedFlag1Argument = new cli\arguments\Argument('-f');
        $this->assertSame($expectedFlags['flag1'], $args->getFlag($expectedFlag1Argument));
    }

    /**
     * Test adding a option, getting a option and getting all options
     */
    public function testAddOptions(): void
    {
        $args = new cli\Arguments($this->settings);

        $expectedOptions = $this->options;
        $expectedOptions['option1']['default'] = null;

        $this->assertSame($expectedOptions, $args->getOptions());

        $this->assertSame($expectedOptions['option1'], $args->getOption('option1'));
        $this->assertSame($expectedOptions['option1'], $args->getOption('o'));

        $expectedOption1Argument = new cli\arguments\Argument('-o');
        $this->assertSame($expectedOptions['option1'], $args->getOption($expectedOption1Argument));
    }

    /**
     * Data provider with valid args and options
     *
     * @return array<array{array<string>, array<string, string|bool>}> set of args and expected parsed values
     */
    public static function settingsWithValidOptions()
    {
        return array(
            array(
                array('-o', 'option_value', '-f'),
                array('option1' => 'option_value', 'flag1' => true)
            ),
            array(
                array('--option1', 'option_value', '--flag1'),
                array('option1' => 'option_value', 'flag1' => true)
            ),
            array(
                array('-f', '--option1', 'option_value'),
                array('flag1' => true, 'option1' => 'option_value')
            )
        );
    }

    /**
     * Data provider with missing options
     *
     * @return array<array{array<string>, array<string, string|bool>}> set of args and expected parsed values
     */
    public static function settingsWithMissingOptions()
    {
        return array(
            array(
                array('-f', '--option1'),
                array('flag1' => true, 'option1' => 'Error should be triggered')
            ),
            array(
                array('--option1', '-f'),
                array('option1' => 'Error should be triggered', 'flag1' => true)
            )
        );
    }

    /**
     * Data provider with missing options. The default value should be populated
     *
     * @return array<array{array<string>, array<string, string|bool>}> set of args and expected parsed values
     */
    public static function settingsWithMissingOptionsWithDefault()
    {
        return array(
            array(
                array('-f', '--option2'),
                array('flag1' => true, 'option2' => 'some default value')
            ),
            array(
                array('--option2', '-f'),
                array('option2' => 'some default value', 'flag1' => true)
            )
        );
    }

    /**
     * Data provider with no options. The default values should be populated
     *
     * @return array<array{array<string>, array<string, string|bool>}> set of args and expected parsed values
     */
    public static function settingsWithNoOptionsWithDefault()
    {
        return array(
            array(
                array(),
                array('flag1' => false, 'flag2' => false, 'option2' => 'some default value')
            )
        );
    }

    /**
     * Generic private testParse method.
     *
     * @param  array<string>              $cliParams      arguments as they appear in the cli
     * @param  array<string, string|bool> $expectedValues expected values after parsing
     */
    private function _testParse($cliParams, $expectedValues): void
    {
        self::pushToArgv($cliParams);

        $args = new cli\Arguments($this->settings);
        $args->parse();

        foreach ($expectedValues as $name => $value) {
            if ($args->isFlag($name)) {
                $this->assertEquals($value, $args[$name]);
            }

            if ($args->isOption($name)) {
                $this->assertEquals($value, $args[$name]);
            }
        }
    }

    /**
     * @param  array<string>              $cliParams      arguments as they appear in the cli
     * @param  array<string, string|bool> $expectedValues expected values after parsing
     *
     * @dataProvider settingsWithValidOptions
     */
	#[DataProvider( 'settingsWithValidOptions' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
    public function testParseWithValidOptions($cliParams, $expectedValues): void
    {
        $this->_testParse($cliParams, $expectedValues);
    }

    /**
     * @param  array<string>              $cliParams      arguments as they appear in the cli
     * @param  array<string, string|bool> $expectedValues expected values after parsing
     * @dataProvider settingsWithMissingOptions
     */
	#[DataProvider( 'settingsWithMissingOptions' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
    public function testParseWithMissingOptions($cliParams, $expectedValues): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('no value given for --option1');
        $this->_testParse($cliParams, $expectedValues);
    }

    /**
     * @param  array<string>              $cliParams      arguments as they appear in the cli
     * @param  array<string, string|bool> $expectedValues expected values after parsing
     * @dataProvider settingsWithMissingOptionsWithDefault
     */
	#[DataProvider( 'settingsWithMissingOptionsWithDefault' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
    public function testParseWithMissingOptionsWithDefault($cliParams, $expectedValues): void
    {
        $this->_testParse($cliParams, $expectedValues);
    }

    /**
     * @param  array<string>              $cliParams      arguments as they appear in the cli
     * @param  array<string, string|bool> $expectedValues expected values after parsing
     * @dataProvider settingsWithNoOptionsWithDefault
     */
	#[DataProvider( 'settingsWithNoOptionsWithDefault' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
    public function testParseWithNoOptionsWithDefault($cliParams, $expectedValues): void {
        $this->_testParse($cliParams, $expectedValues);
    }

	public function testHelpScreenRender(): void {
		$args = new \cli\Arguments( $this->settings );
		$help = $args->getHelpScreen();

		$output = $help->render();

		// It should contain Flags and Options sections
		$this->assertStringContainsString( 'Flags', $output );
		$this->assertStringContainsString( 'Options', $output );

		// Now test with ONLY flags
		$settings = array(
			'flags' => $this->flags,
		);
		$args = new \cli\Arguments( $settings );
		$help = $args->getHelpScreen();
		$output = $help->render();

		$this->assertStringContainsString( 'Flags', $output );
		$this->assertStringNotContainsString( 'Options', $output );

		// It should NOT have leading/trailing newlines or empty sections
		$this->assertSame( trim( $output ), $output, 'Output should not have leading/trailing whitespace' );
	}

	public function testOptionWithZeroDefault(): void {
		$settings = array(
			'strict'  => true,
			'flags'   => array(
				'flag1' => array( 'aliases' => 'f' ),
			),
			'options' => array(
				'zero-int' => array(
					'description' => 'Integer zero default',
					'default'     => 0,
				),
				'zero-str' => array(
					'description' => 'String zero default',
					'default'     => '0',
				),
			),
		);

		// Omitted options receive 0 and '0' defaults.
		$args = new \cli\Arguments( $settings );
		$args->parse();
		$this->assertSame( 0, $args['zero-int'] );
		$this->assertSame( '0', $args['zero-str'] );

		// Passing options without values must fall back to 0 / '0' without triggering warnings.
		$settings['input'] = array( '--zero-int', '-f', '--zero-str' );
		$args              = new \cli\Arguments( $settings );
		$args->parse();
		$this->assertSame( 0, $args['zero-int'] );
		$this->assertSame( '0', $args['zero-str'] );
		$this->assertTrue( $args['flag1'] );
	}

	public function testHelpScreenIncludesStringAliasesZeroDefaultsAndContinuationAlignment(): void {
		// Option name "--opt" has length 5, so $max = 5, $dlen = 80 - 4 - 5 = 71.
		// A 72-character description ending with '0' puts '0' alone on the continuation line.
		$long_desc = str_repeat( 'a', 71 ) . '0';
		$args      = new \cli\Arguments(
			array(
				'flags'   => array(
					'flag1' => array(
						'aliases'     => 'f',
						'description' => 'String alias flag',
					),
					'v'     => array(
						'aliases'     => 'verbose',
						'description' => 'Long string alias flag',
					),
				),
				'options' => array(
					'opt' => array(
						'description' => $long_desc,
						'default'     => 0,
					),
				),
			)
		);

		$output = $args->getHelpScreen()->render();

		// Single-character string alias uses '-' and multi-character string alias uses '--'.
		$this->assertStringContainsString( '--flag1, -f', $output );
		$this->assertStringContainsString( '--v, --verbose', $output );

		// Zero default must be displayed.
		$this->assertStringContainsString( '[default: 0]', $output );

		// Continuation line must preserve '0' and be aligned to $max + 4 = 9 spaces.
		$this->assertStringContainsString( "\n" . str_repeat( ' ', 9 ) . '0', $output );
	}

	public function testLexerEndOnEmptyInput(): void {
		$lexer = new \cli\arguments\Lexer( array() );
		$this->assertTrue( $lexer->end() );
		$lexer->rewind();
		$this->assertFalse( $lexer->valid() );
		$this->assertTrue( $lexer->end() );
	}

	public function testMemoizeCachesNullResult(): void {
		$memo = new class() extends \cli\Memoize {
			/** @var int */
			public $calls = 0;

			/** @return null */
			public function nullableProp() {
				$this->calls++;
				return null;
			}
		};

		$this->assertNull( $memo->__get( 'nullableProp' ) );
		$this->assertNull( $memo->__get( 'nullableProp' ) );
		$this->assertSame( 1, $memo->calls );
	}

	public function testNumericFlagAndOptionAliases(): void {
		$args = new \cli\Arguments(
			array(
				'strict' => true,
				'input'  => array( '-1', '-2', '-3', '-0', '-4', '-5', 'five-val', '-6', 'six-val', '-7', 'seven-val', '-8', 'eight-val', '--10', 'ten-val' ),
			)
		);

		$args->addFlag( 'one', array( 'aliases' => array( 1 ) ) );
		$args->addFlag( 'two', array( 'aliases' => array( '2' ) ) );
		$args->addFlag( array( 'three', 3 ) );
		$args->addFlag( 'zero', array( 'aliases' => array( 0 ) ) );
		$args->addFlag( 'four', array( 'aliases' => 4 ) );

		$args->addOption( 'five', array( 'aliases' => array( 5 ) ) );
		$args->addOption( 'six', array( 'aliases' => array( '6' ) ) );
		$args->addOption( array( 'seven', 7 ) );
		$args->addOption( 'eight', array( 'aliases' => 8 ) );
		$args->addOption( 'ten', array( 'aliases' => array( 10 ) ) );

		$one = $args->getFlag( 'one' );
		$two = $args->getFlag( 'two' );
		$this->assertNotNull( $one );
		$this->assertNotNull( $two );
		$this->assertSame( array( 1 ), $one['aliases'] );
		$this->assertSame( $one, $args->getFlag( '1' ) );
		$this->assertSame( $one, $args->getFlag( 1 ) );
		$this->assertSame( $two, $args->getFlag( 2 ) );
		$this->assertSame( $two, $args->getFlag( '2' ) );
		$this->assertTrue( $args->isFlag( '3' ) );
		$this->assertTrue( $args->isFlag( 3 ) );
		$this->assertTrue( $args->isFlag( '0' ) );
		$this->assertTrue( $args->isFlag( 0 ) );
		$this->assertTrue( $args->isFlag( '4' ) );
		$this->assertTrue( $args->isFlag( 4 ) );
		$this->assertNull( $args->getFlag( '01' ) );
		$this->assertNull( $args->getFlag( 'non-numeric' ) );
		$this->assertNull( $args->getFlag( true ) );
		$this->assertNull( $args->getFlag( false ) );
		$this->assertNull( $args->getFlag( null ) );

		$five = $args->getOption( 'five' );
		$six  = $args->getOption( 'six' );
		$this->assertNotNull( $five );
		$this->assertNotNull( $six );
		$this->assertSame( array( 5 ), $five['aliases'] );
		$this->assertSame( $five, $args->getOption( '5' ) );
		$this->assertSame( $five, $args->getOption( 5 ) );
		$this->assertSame( $six, $args->getOption( 6 ) );
		$this->assertSame( $six, $args->getOption( '6' ) );
		$this->assertTrue( $args->isOption( '7' ) );
		$this->assertTrue( $args->isOption( 7 ) );
		$this->assertTrue( $args->isOption( '8' ) );
		$this->assertTrue( $args->isOption( 8 ) );
		$this->assertTrue( $args->isOption( '10' ) );
		$this->assertTrue( $args->isOption( 10 ) );
		$this->assertNull( $args->getOption( '05' ) );
		$this->assertNull( $args->getOption( true ) );
		$this->assertNull( $args->getOption( false ) );
		$this->assertNull( $args->getOption( null ) );

		$help = $args->getHelpScreen()->render();
		$this->assertStringContainsString( '--one, -1', $help );
		$this->assertStringContainsString( '--four, -4', $help );
		$this->assertStringContainsString( '--five, -5', $help );
		$this->assertStringContainsString( '--eight, -8', $help );

		$args->parse();
		$this->assertSame( array(), $args->getInvalidArguments() );
		$this->assertTrue( $args['one'] );
		$this->assertTrue( $args['two'] );
		$this->assertTrue( $args['three'] );
		$this->assertTrue( $args['zero'] );
		$this->assertTrue( $args['four'] );
		$this->assertSame( 'five-val', $args['five'] );
		$this->assertSame( 'six-val', $args['six'] );
		$this->assertSame( 'seven-val', $args['seven'] );
		$this->assertSame( 'eight-val', $args['eight'] );
		$this->assertSame( 'ten-val', $args['ten'] );
	}

	public function testBooleanFloatAndNullAliasesAreNotCoercedToStrings(): void {
		$args = new \cli\Arguments();
		$args->addFlag( 'flag', array( 'aliases' => array( true, false, 1.5, null ) ) );
		$args->addOption( 'option', array( 'aliases' => array( true, false, 1.5, null ) ) );

		foreach ( array( '1', 1, '0', 0, '1.5', '' ) as $lookup ) {
			$this->assertNull( $args->getFlag( $lookup ) );
			$this->assertNull( $args->getOption( $lookup ) );
		}

		$help = $args->getHelpScreen()->render();
		$this->assertStringContainsString( '--flag', $help );
		$this->assertStringContainsString( '--option', $help );
		$this->assertStringNotContainsString( '-1', $help );
		$this->assertStringNotContainsString( '-0', $help );
		$this->assertStringNotContainsString( '--1.5', $help );
	}
}
