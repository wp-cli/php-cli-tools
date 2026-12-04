<?php

use cli\Colors;
use cli\Streams;
use cli\Table;
use cli\table\Ascii;
use WP_CLI\Tests\TestCase;

/**
 * Class Test_Table_Ascii
 *
 * Acceptance tests for ASCII table drawing.
 * It will redirect STDOUT to temporary file and check that output matches with expected
 */
class Test_Table_Ascii extends TestCase {
	/**
	 * @var string Path to temporary file, where STDOUT output will be redirected during tests
	 */
	private $_mockFile;
	/**
	 * @var \cli\Table Instance
	 */
	private $_instance;

	/**
	 * Creates instance and redirects STDOUT to temporary file
	 */
	public function set_up() {
		$this->_mockFile = tempnam(sys_get_temp_dir(), 'temp');
		$resource = fopen($this->_mockFile, 'wb');
		$this->assertNotFalse($resource);
		Streams::setStream('out', $resource);

		$this->_instance = new Table();
		$this->_instance->setRenderer(new Ascii());
	}

	/**
	 * Cleans temporary file
	 */
	public function tear_down() {
		if (file_exists($this->_mockFile)) {
			unlink($this->_mockFile);
		}
	}

	/**
	 * Draw simple One column table
	 */
	public function testDrawOneColumnTable(): void {
		$headers = array('Test Header');
		$rows = array(
			array('x'),
		);
		$output = <<<'OUT'
+-------------+
| Test Header |
+-------------+
| x           |
+-------------+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Draw simple One column table with colored string
	 * Output should look like:
	 * +-------------+
	 * | Test Header |
	 * +-------------+
	 * | x           |
	 * +-------------+
	 *
	 * where `x` character has green color.
	 * At the same time it checks that `green` defined in `cli\Colors` really looks as `green`.
	 */
	public function testDrawOneColumnColoredTable(): void {
		Colors::enable( true );
		$headers = array('Test Header');
		$rows = array(
			array(Colors::colorize('%Gx%n', true)),
		);
		// green `x`
		$x = "\x1B\x5B\x33\x32\x3B\x31\x6Dx\x1B\x5B\x30\x6D";
		$output = <<<OUT
+-------------+
| Test Header |
+-------------+
| $x           |
+-------------+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Check it works with colors disabled.
	 */
	public function testDrawOneColumnColorDisabledTable(): void {
		Colors::disable( true );
		$this->assertFalse( Colors::shouldColorize() );
		$headers = array('Test Header');
		$rows = array(
			array('%Gx%n'),
		);
		$output = <<<OUT
+-------------+
| Test Header |
+-------------+
| %Gx%n       |
+-------------+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Test that colorized text wraps correctly while maintaining color codes.
	 */
	public function testWrappedColorizedText(): void {
		Colors::enable( true );
		$headers = array('Column 1', 'Column 2');
		$green_code = "\x1b\x5b\x33\x32\x3b\x31\x6d"; // Green + bright
		$reset_code = "\x1b\x5b\x30\x6d"; // Reset
		
		// Create a long colorized string that will wrap
		$long_text = Colors::colorize('%GThis is a long green text%n', true);
		
		$rows = array(
			array('Short', $long_text),
		);
		
		// Expected output with wrapped text maintaining colors
		// The color codes are preserved across wrapped lines
		$output = <<<OUT
+------------+--------------+
| Column 1   | Column 2     |
+------------+--------------+
| Short      | {$green_code}This is a lo{$reset_code} |
|            | {$green_code}ng green tex{$reset_code} |
|            | {$green_code}t{$reset_code}            |
+------------+--------------+

OUT;
		
		$this->_instance->setHeaders($headers);
		$this->_instance->setRows($rows);
		$renderer = new Ascii([10, 12]);
		$renderer->setConstraintWidth(30);
		$this->_instance->setRenderer($renderer);
		$this->_instance->setAsciiPreColorized(true);
		$this->_instance->display();
		$this->assertOutFileEqualsWith($output);
	}

	/**
	 * Test word-wrapping mode keeps words together.
	 */
	public function testWordWrappingMode(): void {
		$headers = array('name', 'status');
		$rows = array(
			array('all-in-one-wp-migration-multisite-extension', 'inactive'),
		);
		
		// With word-wrap, the hyphenated words should wrap at hyphens
		$output = <<<'OUT'
+----------------------+----------+
| name                 | status   |
+----------------------+----------+
| all-in-one-wp-       | inactive |
| migration-multisite- |          |
| extension            |          |
+----------------------+----------+

OUT;
		
		$this->_instance->setHeaders($headers);
		$this->_instance->setRows($rows);
		$renderer = new Ascii([20, 8]);
		$renderer->setConstraintWidth(36);
		$this->_instance->setRenderer($renderer);
		$this->_instance->setWrappingMode('word-wrap');
		$this->_instance->display();
		$this->assertOutFileEqualsWith($output);
	}

	/**
	 * Test truncate mode with ellipsis.
	 */
	public function testTruncateMode(): void {
		$headers = array('name', 'status');
		$rows = array(
			array('all-in-one-wp-migration-multisite-extension', 'inactive'),
			array('short', 'active'),
		);
		
		// With truncate, long names should be truncated with ellipsis
		$output = <<<'OUT'
+----------------------+----------+
| name                 | status   |
+----------------------+----------+
| all-in-one-wp-mig... | inactive |
| short                | active   |
+----------------------+----------+

OUT;
		
		$this->_instance->setHeaders($headers);
		$this->_instance->setRows($rows);
		$renderer = new Ascii([20, 8]);
		$renderer->setConstraintWidth(36);
		$this->_instance->setRenderer($renderer);
		$this->_instance->setWrappingMode('truncate');
		$this->_instance->display();
		$this->assertOutFileEqualsWith($output);
	}

	/**
	 * Test that wrapping mode setter validates input.
	 */
	public function testWrappingModeValidation(): void {
		$this->expectException(\InvalidArgumentException::class);
		$this->expectExceptionMessage("Invalid wrapping mode 'invalid'");
		
		$renderer = new Ascii();
		$renderer->setWrappingMode('invalid');
	}

	/**
	 * Checks that spacing and borders are handled correctly in table
	 */
	public function testSpacingInTable(): void {
		$headers = array('A', '    ', 'C', '');
		$rows = array(
			array('     ', 'B1', '', 'D1'),
			array('A2', '', ' C2', ''),
		);
		$output = <<<'OUT'
+-------+------+-----+----+
| A     |      | C   |    |
+-------+------+-----+----+
|       | B1   |     | D1 |
| A2    |      |  C2 |    |
+-------+------+-----+----+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Test correct table indentation and border positions for multibyte strings
	 */
	public function testTableWithMultibyteStrings(): void {
		$headers = array('German', 'French', 'Russian', 'Chinese');
		$rows = array(
			array('Schätzen', 'Apprécier', 'Оценить', '欣賞'),
		);
		$output = <<<'OUT'
+----------+-----------+---------+---------+
| German   | French    | Russian | Chinese |
+----------+-----------+---------+---------+
| Schätzen | Apprécier | Оценить | 欣賞    |
+----------+-----------+---------+---------+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Test that % gets escaped correctly.
	 */
	public function testTableWithPercentCharacters(): void {
		$headers = array( 'Heading', 'Heading2', 'Heading3' );
		$rows = array(
			array( '% at start', 'at end %', 'in % middle' )
		);
		$output = <<<'OUT'
+------------+----------+-------------+
| Heading    | Heading2 | Heading3    |
+------------+----------+-------------+
| % at start | at end % | in % middle |
+------------+----------+-------------+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Test that a % is appropriately padded in the table
	 */
	public function testTablePaddingWithPercentCharacters(): void {
		$headers = array( 'ID', 'post_title', 'post_name' );
		$rows = array(
			array(
				'3',
				'10%',
				''
			),
			array(
				'1',
				'Hello world!',
				'hello-world'
			),
		);
		$output = <<<'OUT'
+----+--------------+-------------+
| ID | post_title   | post_name   |
+----+--------------+-------------+
| 3  | 10%          |             |
| 1  | Hello world! | hello-world |
+----+--------------+-------------+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Draw wide multiplication Table.
	 * Example with many columns, many rows
	 */
	public function testDrawMultiplicationTable(): void {
		$maxFactor = 16;
		$headers = array_map('strval', array_merge(array('x'), range(1, $maxFactor)));
		$rows = array();
		for ($i = 1; $i <= $maxFactor; ++$i) {
			$rows[] = array_map('strval', array_merge(array($i), range($i, $i * $maxFactor, $i)));
		}

		$output = <<<'OUT'
+----+----+----+----+----+----+----+-----+-----+-----+-----+-----+-----+-----+-----+-----+-----+
| x  | 1  | 2  | 3  | 4  | 5  | 6  | 7   | 8   | 9   | 10  | 11  | 12  | 13  | 14  | 15  | 16  |
+----+----+----+----+----+----+----+-----+-----+-----+-----+-----+-----+-----+-----+-----+-----+
| 1  | 1  | 2  | 3  | 4  | 5  | 6  | 7   | 8   | 9   | 10  | 11  | 12  | 13  | 14  | 15  | 16  |
| 2  | 2  | 4  | 6  | 8  | 10 | 12 | 14  | 16  | 18  | 20  | 22  | 24  | 26  | 28  | 30  | 32  |
| 3  | 3  | 6  | 9  | 12 | 15 | 18 | 21  | 24  | 27  | 30  | 33  | 36  | 39  | 42  | 45  | 48  |
| 4  | 4  | 8  | 12 | 16 | 20 | 24 | 28  | 32  | 36  | 40  | 44  | 48  | 52  | 56  | 60  | 64  |
| 5  | 5  | 10 | 15 | 20 | 25 | 30 | 35  | 40  | 45  | 50  | 55  | 60  | 65  | 70  | 75  | 80  |
| 6  | 6  | 12 | 18 | 24 | 30 | 36 | 42  | 48  | 54  | 60  | 66  | 72  | 78  | 84  | 90  | 96  |
| 7  | 7  | 14 | 21 | 28 | 35 | 42 | 49  | 56  | 63  | 70  | 77  | 84  | 91  | 98  | 105 | 112 |
| 8  | 8  | 16 | 24 | 32 | 40 | 48 | 56  | 64  | 72  | 80  | 88  | 96  | 104 | 112 | 120 | 128 |
| 9  | 9  | 18 | 27 | 36 | 45 | 54 | 63  | 72  | 81  | 90  | 99  | 108 | 117 | 126 | 135 | 144 |
| 10 | 10 | 20 | 30 | 40 | 50 | 60 | 70  | 80  | 90  | 100 | 110 | 120 | 130 | 140 | 150 | 160 |
| 11 | 11 | 22 | 33 | 44 | 55 | 66 | 77  | 88  | 99  | 110 | 121 | 132 | 143 | 154 | 165 | 176 |
| 12 | 12 | 24 | 36 | 48 | 60 | 72 | 84  | 96  | 108 | 120 | 132 | 144 | 156 | 168 | 180 | 192 |
| 13 | 13 | 26 | 39 | 52 | 65 | 78 | 91  | 104 | 117 | 130 | 143 | 156 | 169 | 182 | 195 | 208 |
| 14 | 14 | 28 | 42 | 56 | 70 | 84 | 98  | 112 | 126 | 140 | 154 | 168 | 182 | 196 | 210 | 224 |
| 15 | 15 | 30 | 45 | 60 | 75 | 90 | 105 | 120 | 135 | 150 | 165 | 180 | 195 | 210 | 225 | 240 |
| 16 | 16 | 32 | 48 | 64 | 80 | 96 | 112 | 128 | 144 | 160 | 176 | 192 | 208 | 224 | 240 | 256 |
+----+----+----+----+----+----+----+-----+-----+-----+-----+-----+-----+-----+-----+-----+-----+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Draw a table with headers but no data
	 */
	public function testDrawWithHeadersNoData(): void {
		$headers = array('header 1', 'header 2');
		$rows = array();
		$output = <<<'OUT'
+----------+----------+
| header 1 | header 2 |
+----------+----------+

OUT;
		$this->assertInOutEquals(array($headers, $rows), $output);
	}

	/**
	 * Verifies that Input and Output equals,
	 * Sugar method for fast access from tests
	 *
	 * @param array{array<int, string>, array<int, array<int, string>>} $input First element is header array, second element is rows array
	 * @param string $output Expected output
	 */
	private function assertInOutEquals(array $input, $output): void {
		$this->_instance->setHeaders($input[0]);
		$this->_instance->setRows($input[1]);
		$this->_instance->display();
		$this->assertOutFileEqualsWith($output);
	}

	/**
	 * Checks that contents of input string and temporary file match
	 *
	 * @param string $expected Expected output
	 */
	private function assertOutFileEqualsWith($expected): void {
		$actual = file_get_contents($this->_mockFile);
		$this->assertIsString($actual);
		$actual = str_replace("\r\n", "\n", $actual);
		$expected = str_replace("\r\n", "\n", $expected);
		$this->assertEquals($expected, $actual);
	}
}
