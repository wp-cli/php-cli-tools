<?php

use cli\Colors;
use WP_CLI\Tests\TestCase;
use PHPUnit\Framework\Attributes\DataProvider;

class Test_Colors extends TestCase {

	/**
	 * @dataProvider dataColors
	 *
	 * @param string                    $str   Color token, e.g. `%k`.
	 * @param array<string, string|int> $color Color definition for the token.
	 */
	#[DataProvider( 'dataColors' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function testColors( $str, $color ): void {
		// Colors enabled.
		Colors::enable( true );

		$colored = Colors::color( $color );
		$this->assertSame( Colors::colorize( $str ), Colors::color( $color ) );
		if ( in_array( 'reset', $color, true ) ) {
			$this->assertTrue( false !== strpos( $colored, '[0m' ) );
		} else {
			$this->assertTrue( false === strpos( $colored, '[0m' ) );
		}
	}

	/**
	 * @return array<array{string, array<string, string|int>}>
	 */
	public static function dataColors() {
		$ret = array();
		foreach ( Colors::getColors() as $str => $color ) {
			$ret[] = array( $str, $color );
		}
		return $ret;
	}
}
