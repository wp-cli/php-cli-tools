<?php

use cli\Colors;
use cli\Table;
use cli\table\Ascii;
use cli\Shell;
use WP_CLI\Tests\TestCase;

/**
 * Tests for cli\Table
 */
class Test_Table extends TestCase {

	public function test_column_value_too_long_ascii(): void {

		$constraint_width = 80;

		$table = new cli\Table;
		$renderer = new cli\table\Ascii;
		$renderer->setConstraintWidth( $constraint_width );
		$table->setRenderer( $renderer );
		$table->setHeaders( array( 'Field', 'Value' ) );
		$table->addRow( array( 'description', 'The 2012 theme for WordPress is a fully responsive theme that looks great on any device. Features include a front page template with its own widgets, an optional display font, styling for post formats on both index and single views, and an optional no-sidebar page template. Make it yours with a custom menu, header image, and background.' ) );
		$table->addRow( array( 'author', '<a href="http://wordpress.org/" title="Visit author homepage">the WordPress team</a>' ) );

		$out = $table->getDisplayLines();
		$this->assertCount( 12, $out );
		$this->assertEquals( $constraint_width, strlen( $out[0] ) );
		$this->assertEquals( $constraint_width, strlen( $out[1] ) );
		$this->assertEquals( $constraint_width, strlen( $out[2] ) );
		$this->assertEquals( $constraint_width, strlen( $out[3] ) );
		$this->assertEquals( $constraint_width, strlen( $out[4] ) );
		$this->assertEquals( $constraint_width, strlen( $out[5] ) );
		$this->assertEquals( $constraint_width, strlen( $out[6] ) );
		$this->assertEquals( $constraint_width, strlen( $out[7] ) );
		$this->assertEquals( $constraint_width, strlen( $out[8] ) );
		$this->assertEquals( $constraint_width, strlen( $out[9] ) );
		$this->assertEquals( $constraint_width, strlen( $out[10] ) );
		$this->assertEquals( $constraint_width, strlen( $out[11] ) );

		$constraint_width = 81;

		$renderer = new cli\table\Ascii;
		$renderer->setConstraintWidth( $constraint_width );
		$table->setRenderer( $renderer );

		$out = $table->getDisplayLines();
		for ( $i = 0; $i < count( $out ); $i++ ) {
			$this->assertEquals( $constraint_width, strlen( $out[ $i ] ) );
		}
	}

	public function test_display_lines_keep_row_order_with_many_rows(): void {
		$table    = new cli\Table();
		$renderer = new cli\table\Ascii();
		$renderer->setConstraintWidth( 80 );
		$table->setRenderer( $renderer );
		$table->setHeaders( array( 'ID', 'Value' ) );

		$rows = 5000;
		for ( $i = 1; $i <= $rows; $i++ ) {
			// Every 100th row contains a line break and renders as two lines.
			$table->addRow( array( (string) $i, 0 === $i % 100 ? "first\nsecond" : 'value' ) );
		}

		$out = $table->getDisplayLines();

		// Border, header, border, one line per row plus one extra line per multi-line row, border.
		$this->assertCount( 3 + $rows + $rows / 100 + 1, $out );
		$this->assertSame( '| 1    | value        |', $out[3] );
		$this->assertSame( '| 100  | first        |', $out[102] );
		$this->assertSame( '|      | second       |', $out[103] );
		$this->assertSame( '| 101  | value        |', $out[104] );
		$this->assertSame( '| 5000 | first        |', $out[ count( $out ) - 3 ] );
		$this->assertSame( '|      | second       |', $out[ count( $out ) - 2 ] );
		$this->assertSame( $out[0], $out[ count( $out ) - 1 ] );
	}

	public function test_column_value_too_long_with_multibytes(): void {

		$constraint_width = 80;

		$table = new cli\Table;
		$renderer = new cli\table\Ascii;
		$renderer->setConstraintWidth( $constraint_width );
		$table->setRenderer( $renderer );
		$table->setHeaders( array( 'Field', 'Value' ) );
		$table->addRow( array( '1この文章はダミーです。文字の大きさ、量、字間、行間等を確認するために入れています。2この文章はダミーです。文字の大きさ、量、字間、行間等を確認するために入れています。', 'こんにちは' ) );
		$table->addRow( array( 'Lorem Ipsum is simply dummy text of the printing and typesetting industry.', 'Hello' ) );

		$out = $table->getDisplayLines();
		for ( $i = 0; $i < count( $out ); $i++ ) {
			$this->assertSame( $constraint_width, \cli\strwidth( $out[$i] ) );
		}

		$constraint_width = 81;

		$renderer = new cli\table\Ascii;
		$renderer->setConstraintWidth( $constraint_width );
		$table->setRenderer( $renderer );

		$out = $table->getDisplayLines();
		for ( $i = 0; $i < count( $out ); $i++ ) {
			$this->assertSame( $constraint_width, \cli\strwidth( $out[$i] ) );
		}
	}

	public function test_column_odd_single_width_with_double_width(): void {

		$renderer = new cli\table\Ascii;

		$strip_borders = function ( array $a ) {
			/** @var list<string> $a */
			return array_map( function ( string $v ) {
				return substr( rtrim( $v, "\r" ), 2, -2 );
			}, $a );
		};

		$renderer->setWidths( array( 10 ) );

		// 1 single-width, 6 double-width, 1 single-width, 2 double-width, 1 half-width, 2 double-width.
		$out = $renderer->row( array( '1あいうえおか2きくｶけこ' ) );
		$result = $strip_borders( explode( "\n", $out ) );

		$this->assertCount( 3, $result );
		$this->assertSame( '1あいうえ ', $result[0] ); // 1 single-width, 4 double-width, space = 10.
		$this->assertSame( 'おか2きくｶ', $result[1] ); // 2 double-width, 1 single-width, 2 double-width, 1 half-width = 10.
		$this->assertSame( 'けこ      ', $result[2] ); // 2 double-width, 8 spaces = 10.

		// Minimum width 1.

		$renderer->setWidths( array( 1 ) );

		$out = $renderer->row( array( '1あいうえおか2きくｶけこ' ) );
		$result = $strip_borders( explode( "\n", $out ) );

		$this->assertCount( 13, $result );
		// Uneven rows.
		$this->assertSame( '1', $result[0] );
		$this->assertSame( 'あ', $result[1] );

		// Zero width does no wrapping.

		$renderer->setWidths( array( 0 ) );

		$out = $renderer->row( array( '1あいうえおか2きくｶけこ' ) );
		$result = $strip_borders( explode( "\n", $out ) );

		$this->assertCount( 1, $result );
	}

	public function test_column_fullwidth_and_combining(): void {

		$constraint_width = 80;

		$table = new cli\Table;
		$renderer = new cli\table\Ascii;
		$renderer->setConstraintWidth( $constraint_width );
		$table->setRenderer( $renderer );
		$table->setHeaders( array( 'Field', 'Value' ) );
		$table->addRow( array( 'ID', '2151' ) );
		$table->addRow( array( 'post_author', '1' ) );
		$table->addRow( array( 'post_title', 'only-english-lorem-ipsum-dolor-sit-amet-consectetur-adipisicing-elit-sed-do-eiusmod-tempor-incididunt-ut-labore' ) );
		$table->addRow( array( 'post_content',
			//'ให้รู้จัก ให้หาหนทางใหม่' .
			'♫ มีอีกหลายต่อหลายคน เขาอดทนก็เพื่อรัก' . "\n" .
			'รักผลักดันให้รู้จัก ให้หาหนทางใหม่' . "\r\n" .
			'ฉันจะล้มตั้งหลายที ดีที่รักมาฉุดไว้' . "\r\n" .
			'รักสร้างสรรค์สิ่งมากมาย และหลอมละลายทุกหัวใจ' . "\r\n" .
			'จะมาร้ายดียังไง แต่ใจก็ยังต้องการ' . "\r\n" .
			'ในทุกๆ วัน โลกหมุนด้วยความรัก ♫' . "\n" .
			'ขอแสดงความยินดี งานแต่งพี่ Earn & Menn' ."\r\n" .
			'เที่ยวปายหน้าร้อน ก็เที่ยวได้เหมือนกันน่ะ' . "\r\n" .
			' ジョバンニはまっ赤になってうなずきました。けれどもいつかジョバンニの眼のなかには涙がいっぱいになりました。そうだ僕は知っていたのだ、もちろんカムパネルラも知っている。' ."\r\n" .
			'Lorem ipsum dolor sit amet, consectetur adipisicing elit, sed do eiusmod tempor incididunt ut labore' . "\n" .
			''
		) );

		$out = $table->getDisplayLines();
		for ( $i = 0; $i < count( $out ); $i++ ) {
			$this->assertSame( $constraint_width, \cli\strwidth( $out[$i] ) );
		}

		$constraint_width = 81;

		$renderer = new cli\table\Ascii;
		$renderer->setConstraintWidth( $constraint_width );
		$table->setRenderer( $renderer );

		$out = $table->getDisplayLines();
		for ( $i = 0; $i < count( $out ); $i++ ) {
			$this->assertSame( $constraint_width, \cli\strwidth( $out[$i] ) );
		}

		$constraint_width = 200;

		$renderer = new cli\table\Ascii;
		$renderer->setConstraintWidth( $constraint_width );
		$table->setRenderer( $renderer );

		$out = $table->getDisplayLines();
		for ( $i = 0; $i < count( $out ); $i++ ) {
			$this->assertSame( $constraint_width, \cli\strwidth( $out[$i] ) );
		}
	}

	public function test_ascii_pre_colorized_widths(): void {

		Colors::enable( true );

		$headers = array( 'package', 'version', 'result' );
		$items = array(
			array( Colors::colorize( '%ygaa/gaa-kabes%n' ), 'dev-master', Colors::colorize( "%rx%n" ) ),
			array( Colors::colorize( '%ygaa/gaa-log%n' ), '*', Colors::colorize( "%gok%n" ) ),
			array( Colors::colorize( '%ygaa/gaa-nonsense%n' ), 'v3.0.11', Colors::colorize( "%rx%n" ) ),
			array( Colors::colorize( '%ygaa/gaa-100%%new%n' ), 'v100%new', Colors::colorize( "%gok%n" ) ),
		);

		// Disable colorization, as `\WP_CLI\Formatter::show_table()` does for Ascii tables.
		Colors::disable( true );
		$this->assertFalse( Colors::shouldColorize() );

		// Account for colorization of columns 0 & 2.

		$table = new Table;
		$renderer = new Ascii;
		$table->setRenderer( $renderer );
		$table->setAsciiPreColorized( array( true, false, true ) );
		$table->setHeaders( $headers );
		$table->setRows( $items );

		$out = $table->getDisplayLines();

		// "+ 4" accommodates 3 borders and header.
		$this->assertCount( 4 + 4, $out );

		// Borders & header.
		$this->assertSame( 42, strlen( $out[0] ) );
		$this->assertSame( 42, strlen( $out[1] ) );
		$this->assertSame( 42, strlen( $out[2] ) );
		$this->assertSame( 42, strlen( $out[7] ) );

		// Data.
		$this->assertSame( 60, strlen( $out[3] ) );
		$this->assertSame( 60, strlen( $out[4] ) );
		$this->assertSame( 60, strlen( $out[5] ) );
		$this->assertSame( 60, strlen( $out[6] ) );

		// Don't account for colorization of columns 0 & 2.

		$table = new Table;
		$renderer = new Ascii;
		$table->setRenderer( $renderer );
		$table->setHeaders( $headers );
		$table->setRows( $items );

		$out = $table->getDisplayLines();

		// "+ 4" accommodates 3 borders and header.
		$this->assertCount( 4 + 4, $out );

		// Borders & header.
		$this->assertSame( 56, strlen( $out[0] ) );
		$this->assertSame( 56, strlen( $out[1] ) );
		$this->assertSame( 56, strlen( $out[2] ) );
		$this->assertSame( 56, strlen( $out[7] ) );

		// Data.
		$this->assertSame( 56, strlen( $out[3] ) );
		$this->assertSame( 56, strlen( $out[4] ) );
		$this->assertSame( 56, strlen( $out[5] ) );
		$this->assertSame( 56, strlen( $out[6] ) );
	}

	public function test_preserve_trailing_tabs(): void {
		$table    = new cli\Table();
		$renderer = new cli\table\Tabular();
		$table->setRenderer( $renderer );

		$table->setHeaders( array( 'Field', 'Type', 'Null', 'Key', 'Default', 'Extra' ) );

		// Add row with missing values at the end
		$table->addRow( array( 'date', 'date', 'NO', 'PRI', '', '' ) );
		$table->addRow( array( 'awesome_stuff', 'text', 'YES', '', '', '' ) );

		$out = $table->getDisplayLines();

		$expected = [
			"Field\tType\tNull\tKey\tDefault\tExtra",
			"date\tdate\tNO\tPRI\t\t",
			"awesome_stuff\ttext\tYES\t\t\t",
		];

		$this->assertSame( $expected, $out, 'Trailing tabs should be preserved in table output.' );
	}

	public function test_null_values_are_handled(): void {
		$headers = array( 'Field', 'Type', 'Null', 'Key', 'Default', 'Extra' );
		$rows    = array(
			// Row with a null value in the middle
			array( 'id', 'int', 'NO', 'PRI', null, 'auto_increment' ),
			// Row with a null value at the end
			array( 'name', 'varchar(255)', 'YES', '', 'NULL', null ),
		);

		// The renderer itself must cope with null values.
		$renderer = new cli\table\Tabular();
		$this->assertSame( "id\tint\tNO\tPRI\t\tauto_increment", $renderer->row( $rows[0] ) );
		$this->assertSame( "name\tvarchar(255)\tYES\t\tNULL\t", $renderer->row( $rows[1] ) );

		// And so must a table built from rows containing null values.
		$table = new cli\Table( $headers, $rows );
		$table->setRenderer( $renderer );

		$out = $table->getDisplayLines();

		$expected = [
			"Field\tType\tNull\tKey\tDefault\tExtra",
			"id\tint\tNO\tPRI\t\tauto_increment",
			"name\tvarchar(255)\tYES\t\tNULL\t",
		];
		$this->assertSame( $expected, $out, 'Null values should be safely converted to empty strings in table output.' );
	}

	public function test_default_alignment(): void {
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Ascii() );
		$table->setHeaders( array( 'Header1', 'Header2' ) );
		$table->addRow( array( 'Row1Col1', 'Row1Col2' ) );

		$out = $table->getDisplayLines();

		// By default, columns should be left-aligned.
		$this->assertStringContainsString( '| Header1  | Header2  |', $out[1] );
		$this->assertStringContainsString( '| Row1Col1 | Row1Col2 |', $out[3] );
	}

	public function test_right_alignment(): void {
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Ascii() );
		$table->setHeaders( array( 'Name', 'Size' ) );
		$table->setAlignments( array( 'Name' => \cli\table\Column::ALIGN_RIGHT, 'Size' => \cli\table\Column::ALIGN_RIGHT ) );
		$table->addRow( array( 'file.txt', '1024 B' ) );

		$out = $table->getDisplayLines();

		// Headers should be right-aligned in their columns
		$this->assertStringContainsString( '|     Name |   Size |', $out[1] );
		// Data should be right-aligned
		$this->assertStringContainsString( '| file.txt | 1024 B |', $out[3] );
	}

	public function test_center_alignment(): void {
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Ascii() );
		$table->setHeaders( array( 'A', 'B' ) );
		$table->setAlignments( array( 'A' => \cli\table\Column::ALIGN_CENTER, 'B' => \cli\table\Column::ALIGN_CENTER ) );
		$table->addRow( array( 'test', 'data' ) );

		$out = $table->getDisplayLines();

		// Headers should be center-aligned
		$this->assertStringContainsString( '|  A   |  B   |', $out[1] );
		// Data should be center-aligned
		$this->assertStringContainsString( '| test | data |', $out[3] );
	}

	public function test_mixed_alignments(): void {
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Ascii() );
		$table->setHeaders( array( 'Name', 'Count', 'Status' ) );
		$table->setAlignments( array(
			'Name'   => \cli\table\Column::ALIGN_LEFT,
			'Count'  => \cli\table\Column::ALIGN_RIGHT,
			'Status' => \cli\table\Column::ALIGN_CENTER,
		) );
		$table->addRow( array( 'Item', '42', 'OK' ) );

		$out = $table->getDisplayLines();

		// Headers line should show all three with proper alignment
		$this->assertStringContainsString( '| Name | Count | Status |', $out[1] );
		// Data line: Name left, Count right, Status center
		$this->assertStringContainsString( '| Item |    42 |   OK   |', $out[3] );
	}

	public function test_invalid_alignment_value(): void {
		$this->expectException( \InvalidArgumentException::class );
		$table = new cli\Table();
		$table->setHeaders( array( 'Header1' ) );
		$table->setAlignments( array( 'Header1' => 99 ) );
	}

	public function test_invalid_alignment_column(): void {
		$this->expectException( \InvalidArgumentException::class );
		$table = new cli\Table();
		$table->setHeaders( array( 'Header1' ) );
		$table->setAlignments( array( 'NonExistent' => \cli\table\Column::ALIGN_LEFT ) );
	}

	public function test_alignment_before_headers(): void {
		// Test that alignments can be set before headers without throwing an error
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Ascii() );
		$table->setAlignments( array( 'Name' => \cli\table\Column::ALIGN_RIGHT ) );
		$table->setHeaders( array( 'Name' ) );
		$table->addRow( array( 'LongName' ) );

		$out = $table->getDisplayLines();

		// Should be right-aligned - "Name" is 4 chars, "LongName" is 8 chars, so column width is 8
		$this->assertStringContainsString( '|     Name |', $out[1] );
		$this->assertStringContainsString( '| LongName |', $out[3] );
	}

	public function test_resetRows(): void {
		$table = new cli\Table();
		$table->setHeaders( array( 'Name', 'Age' ) );
		$table->addRow( array( 'Alice', '30' ) );
		$table->addRow( array( 'Bob', '25' ) );

		$this->assertSame( 2, $table->countRows() );

		$table->resetRows();

		$this->assertSame( 0, $table->countRows() );

		// Headers should still be intact
		$out = $table->getDisplayLines();
		$this->assertGreaterThan( 0, count( $out ) );
	}

	public function test_shortcut_constructor_tabular(): void {
		$headers = array(
			array( 'Name' => 'Alice', 'Age' => '30' ),
			array( 'Name' => 'Bob', 'Age' => '25' ),
		);

		$table = new cli\Table( $headers );
		$table->setRenderer( new cli\table\Tabular() );

		$out = $table->getDisplayLines();

		$expected = [
			"Name\tAge",
			"Alice\t30",
			"Bob\t25",
		];

		$this->assertSame( $expected, $out );
	}

	public function test_shortcut_constructor_normalization(): void {
		$headers = array(
			array( 'Name' => 'Alice', 'Age' => '30' ),
			array( 'Age' => '25', 'Name' => 'Bob' ), // Different order
			array( 'Name' => 'Charlie' ), // Missing Age
		);

		$table = new cli\Table( $headers );
		$table->setRenderer( new cli\table\Tabular() );

		$out = $table->getDisplayLines();

		$expected = [
			"Name\tAge",
			"Alice\t30",
			"Bob\t25", // Order should be normalized to match headers!
			"Charlie\t", // Missing value should be empty string
		];

		$this->assertSame( $expected, $out );
	}

	public function test_displayRow_ascii(): void {
		$mockFile = tempnam( sys_get_temp_dir(), 'temp' );
		$resource = fopen( $mockFile, 'wb' );
		$this->assertNotFalse( $resource );

		try {
			\cli\Streams::setStream( 'out', $resource );

			$table    = new cli\Table();
			$renderer = new cli\table\Ascii();
			$table->setRenderer( $renderer );
			$table->setHeaders( array( 'Name', 'Age' ) );

			// Display a single row
			$table->displayRow( array( 'Alice', '30' ) );

			$output = file_get_contents( $mockFile );
			$this->assertIsString( $output );

			// Should contain the row data
			$this->assertStringContainsString( 'Alice', $output );
			$this->assertStringContainsString( '30', $output );

			// Should contain borders
			$this->assertStringContainsString( '|', $output );
			$this->assertStringContainsString( '+', $output );
		} finally {
			if ( $mockFile && file_exists( $mockFile ) ) {
				unlink( $mockFile );
			}
		}
	}

	public function test_displayRow_tabular(): void {
		$mockFile = tempnam( sys_get_temp_dir(), 'temp' );
		$resource = fopen( $mockFile, 'wb' );
		$this->assertNotFalse( $resource );

		try {
			\cli\Streams::setStream( 'out', $resource );

			$table    = new cli\Table();
			$renderer = new cli\table\Tabular();
			$table->setRenderer( $renderer );
			$table->setHeaders( array( 'Name', 'Age' ) );

			// Display a single row
			$table->displayRow( array( 'Alice', '30' ) );

			$output = file_get_contents( $mockFile );
			$this->assertIsString( $output );

			// Should contain the row data with tabs
			$this->assertStringContainsString( 'Alice', $output );
			$this->assertStringContainsString( '30', $output );
		} finally {
			if ( $mockFile && file_exists( $mockFile ) ) {
				unlink( $mockFile );
			}
		}
	}

	public function test_renderers_declare_whether_they_need_widths(): void {
		$this->assertTrue( ( new cli\table\Ascii() )->needsWidths() );
		$this->assertFalse( ( new cli\table\Tabular() )->needsWidths() );
	}

	/**
	 * @return array<string, array{0: \cli\table\Renderer}>
	 */
	public static function data_renderers() {
		return [
			'ascii'   => [ new cli\table\Ascii() ],
			'tabular' => [ new cli\table\Tabular() ],
		];
	}

	/**
	 * @dataProvider data_renderers
	 *
	 * @param \cli\table\Renderer $renderer Renderer to use for the table.
	 */
	#[\PHPUnit\Framework\Attributes\DataProvider( 'data_renderers' )] // phpcs:ignore PHPCompatibility.Attributes.NewAttributes.PHPUnitAttributeFound
	public function test_display_lines_from_rows_match_display_lines( $renderer ): void {
		$rows = [
			[ 'first', "multi\nline" ],
			[ 'second', '' ],
			[ 'third', 'a very long value' ],
		];

		foreach ( [ 'with footers' => true, 'without footers' => false ] as $case => $with_footers ) {
			foreach ( [ 0, 1, 3 ] as $count ) {
				// One row is already in the table, the others are passed as an iterator.
				$build = function () use ( $renderer, $with_footers, $count, $rows ) {
					$table = new cli\Table();
					$table->setRenderer( clone $renderer );
					$table->setHeaders( [ 'Name', 'Value' ] );
					if ( $with_footers ) {
						$table->setFooters( [ 'Total', (string) $count ] );
					}
					if ( $count > 0 ) {
						$table->addRow( $rows[0] );
					}
					return $table;
				};

				$expected_table = $build();
				for ( $i = 1; $i < $count; $i++ ) {
					$expected_table->addRow( $rows[ $i ] );
				}

				$lines = iterator_to_array(
					$build()->getDisplayLinesFromRows( new ArrayIterator( array_slice( $rows, 1, max( 0, $count - 1 ) ) ) ),
					false
				);

				$this->assertSame( $expected_table->getDisplayLines(), $lines, "$case, $count rows" );
			}
		}
	}

	public function test_display_lines_from_rows_are_yielded_as_rows_are_read_with_tabular_renderer(): void {
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Tabular() );
		$table->setHeaders( [ 'Name' ] );

		$log  = [];
		$rows = ( function () use ( &$log ) {
			foreach ( [ 'a', 'b' ] as $name ) {
				$log[] = "read $name";
				yield [ $name ];
			}
		} )();

		foreach ( $table->getDisplayLinesFromRows( $rows ) as $line ) {
			$log[] = "line $line";
		}

		$this->assertSame( [ 'line Name', 'read a', 'line a', 'read b', 'line b' ], $log );
	}

	public function test_display_lines_from_rows_are_aligned_with_ascii_renderer(): void {
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Ascii() );
		$table->setHeaders( [ 'Name' ] );

		$lines = iterator_to_array( $table->getDisplayLinesFromRows( new ArrayIterator( [ [ 'a' ], [ 'longer' ] ] ) ), false );

		// The first row is padded to the width of the second one.
		$this->assertSame( '| a      |', $lines[3] );
	}

	public function test_display_rows_writes_the_display_lines(): void {
		$mock_file = tempnam( sys_get_temp_dir(), 'temp' );
		$resource  = fopen( $mock_file, 'wb' );
		$this->assertNotFalse( $resource );

		try {
			\cli\Streams::setStream( 'out', $resource );

			$table = new cli\Table();
			$table->setRenderer( new cli\table\Tabular() );
			$table->setHeaders( [ 'Name', 'Age' ] );
			$table->displayRows( new ArrayIterator( [ [ 'Alice', '30' ], [ 'Bob', '25' ] ] ) );

			$this->assertSame( "Name\tAge\nAlice\t30\nBob\t25\n", file_get_contents( $mock_file ) );
		} finally {
			\cli\Streams::setStream( 'out', STDOUT );
			if ( $mock_file && file_exists( $mock_file ) ) {
				unlink( $mock_file );
			}
		}
	}

	public function test_tabular_multiline_values_in_all_columns(): void {
		$renderer = new cli\table\Tabular();

		// Multi-line value in the first column only.
		$this->assertSame(
			"line1\tsingle" . PHP_EOL . "line2\t",
			$renderer->row( array( "line1\nline2", 'single' ) )
		);

		// Multi-line values in multiple columns with different line counts.
		$this->assertSame(
			"a1\tb1\tc1" . PHP_EOL . "a2\tb2\t" . PHP_EOL . "a3\t\t",
			$renderer->row( array( "a1\na2\na3", "b1\r\nb2", 'c1' ) )
		);

		// Empty row.
		$this->assertSame( '', $renderer->row( array() ) );
	}

	public function test_shortcut_constructor_ascii_with_multiline_values(): void {
		$rows = array(
			array( 'Name' => 'Alice', 'Bio' => "Line 1\nLine 2" ),
			array( 'Name' => 'Bob', 'Bio' => 'Single' ),
		);

		$table = new cli\Table( $rows );
		$table->setRenderer( new cli\table\Ascii() );

		$out = $table->getDisplayLines();

		$this->assertSame( '+-------+---------------+', $out[0] );
		$this->assertSame( '| Name  | Bio           |', $out[1] );
		$this->assertSame( '+-------+---------------+', $out[2] );
		$this->assertSame( '| Alice | Line 1        |', $out[3] );
		$this->assertSame( '|       | Line 2        |', $out[4] );
		$this->assertSame( '| Bob   | Single        |', $out[5] );
		$this->assertSame( '+-------+---------------+', $out[6] );
	}

	public function test_ascii_wrapping_preserves_trailing_zero(): void {
		$renderer = new cli\table\Ascii();
		$renderer->setWidths( array( 5 ) );

		// Character-boundary wrapping.
		$out   = $renderer->row( array( '123450' ) );
		$lines = explode( PHP_EOL, $out );
		$this->assertCount( 2, $lines );
		$this->assertSame( '| 12345 |', $lines[0] );
		$this->assertSame( '| 0     |', $lines[1] );

		// Word-wrap mode splitting a long word ending in '0'.
		$renderer->setWrappingMode( 'word-wrap' );
		$out   = $renderer->row( array( '123450' ) );
		$lines = explode( PHP_EOL, $out );
		$this->assertCount( 2, $lines );
		$this->assertSame( '| 12345 |', $lines[0] );
		$this->assertSame( '| 0     |', $lines[1] );
	}

	public function test_ascii_wrapping_zero_width_chunk_terminates(): void {
		Colors::enable( true );
		try {
			$renderer = new cli\table\Ascii();
			$renderer->setWidths( array( 2 ) );

			// Leading color token has 0 display width when Colors are enabled.
			$out   = $renderer->row( array( '%ghello' ) );
			$lines = explode( PHP_EOL, $out );
			$this->assertNotEmpty( $lines );

			// Leading standalone combining mark has 0 display width.
			$renderer->setWidths( array( 1 ) );
			$out   = $renderer->row( array( "\xCC\x81ab" ) );
			$lines = explode( PHP_EOL, $out );
			$this->assertCount( 3, $lines );
		} finally {
			Colors::enable( false );
		}
	}

	public function test_ascii_word_wrap_pre_colorized_long_word(): void {
		Colors::enable( true );
		try {
			$green = "\033[32;1m";
			$reset = "\033[0m";

			$renderer = new cli\table\Ascii();
			$renderer->setPreColorized( true );
			$renderer->setWrappingMode( 'word-wrap' );
			$renderer->setWidths( array( 5 ) );

			$out   = $renderer->row( array( Colors::colorize( '%Gabcdefghij%n', true ) ) );
			$lines = explode( PHP_EOL, $out );
			$this->assertSame(
				array(
					"| {$green}abcde{$reset} |",
					"| {$green}fghij{$reset} |",
				),
				$lines
			);
		} finally {
			Colors::enable( false );
		}
	}

	public function test_ascii_set_characters_resets_border_cache(): void {
		$renderer = new cli\table\Ascii( array( 4 ) );
		$this->assertSame( '+------+', $renderer->border() );

		$renderer->setCharacters(
			array(
				'corner' => '*',
				'line'   => '=',
			)
		);
		$this->assertSame( '*======*', $renderer->border() );
	}

	public function test_displayRow_respects_alignments(): void {
		$mock_file = tempnam( sys_get_temp_dir(), 'temp' );
		$resource  = fopen( $mock_file, 'wb' );
		$this->assertNotFalse( $resource );

		try {
			\cli\Streams::setStream( 'out', $resource );

			$table = new cli\Table();
			$table->setRenderer( new cli\table\Ascii() );
			$table->setHeaders( array( 'Name', 'Count' ) );
			$table->setAlignments( array( 'Count' => \cli\table\Column::ALIGN_RIGHT ) );
			$table->displayRow( array( 'Item', '7' ) );

			$output = file_get_contents( $mock_file );
			$this->assertIsString( $output );
			$this->assertStringContainsString( '| Item |     7 |', $output );
		} finally {
			if ( $mock_file && file_exists( $mock_file ) ) {
				unlink( $mock_file );
			}
		}
	}

	public function test_sort_handles_missing_column_keys(): void {
		$table = new cli\Table();
		$table->setRenderer( new cli\table\Tabular() );
		$table->setHeaders( array( 'First', 'Second' ) );
		$table->addRow( array( 'b', 'z' ) );
		$table->addRow( array( 'a' ) );
		$table->addRow( array( 'c', 'm' ) );

		$table->sort( 1 );
		$out = $table->getDisplayLines();

		$this->assertSame( "First\tSecond", $out[0] );
		$this->assertSame( 'a', $out[1] );
		$this->assertSame( "c\tm", $out[2] );
		$this->assertSame( "b\tz", $out[3] );
	}

	public function test_ascii_wraps_large_cells_without_data_loss(): void {
		$renderer = new cli\table\Ascii();
		$renderer->setConstraintWidth( 80 );

		// Large ASCII value.
		$table = new cli\Table();
		$table->setRenderer( $renderer );
		$table->setHeaders( array( 'Key', 'Value' ) );
		$large_ascii = str_repeat( '0123456789', 1000 ); // 10,000 bytes.
		$table->addRow( array( 'ascii', $large_ascii ) );

		$out = $table->getDisplayLines();
		// Reconstruct the Value column from rendered lines (excluding 3 header/border lines and final border).
		$reconstructed = '';
		for ( $i = 3; $i < count( $out ) - 1; $i++ ) {
			$this->assertSame( 80, strlen( $out[ $i ] ) );
			$parts          = explode( '|', $out[ $i ] );
			$reconstructed .= trim( $parts[2] );
		}
		$this->assertSame( $large_ascii, $reconstructed );

		// Large UTF-8 with multibyte & double-width CJK characters.
		$renderer_utf8 = new cli\table\Ascii();
		$renderer_utf8->setConstraintWidth( 80 );
		$table_utf8 = new cli\Table();
		$table_utf8->setRenderer( $renderer_utf8 );
		$table_utf8->setHeaders( array( 'Key', 'Value' ) );
		$large_utf8 = str_repeat( 'üあ', 2000 );
		$table_utf8->addRow( array( 'utf8', $large_utf8 ) );

		$out_utf8           = $table_utf8->getDisplayLines();
		$reconstructed_utf8 = '';
		for ( $i = 3; $i < count( $out_utf8 ) - 1; $i++ ) {
			$this->assertSame( 80, \cli\strwidth( $out_utf8[ $i ] ) );
			$parts               = explode( '|', $out_utf8[ $i ] );
			$reconstructed_utf8 .= trim( $parts[2] );
		}
		$this->assertSame( $large_utf8, $reconstructed_utf8 );

		// Many explicit newlines in a single cell.
		$renderer_nl = new cli\table\Ascii();
		$renderer_nl->setConstraintWidth( 80 );
		$table_nl = new cli\Table();
		$table_nl->setRenderer( $renderer_nl );
		$table_nl->setHeaders( array( 'Key', 'Value' ) );
		$many_lines = implode( "\n", array_fill( 0, 2000, 'line' ) );
		$table_nl->addRow( array( 'nl', $many_lines ) );

		$out_nl = $table_nl->getDisplayLines();
		// 3 header/border lines + 2000 content lines + 1 bottom border.
		$this->assertCount( 2004, $out_nl );
		$this->assertSame( 80, strlen( $out_nl[3] ) );
		$this->assertStringStartsWith( '| nl  | line ', $out_nl[3] );
		$this->assertSame( 80, strlen( $out_nl[2002] ) );
		$this->assertStringStartsWith( '|     | line ', $out_nl[2002] );
	}

	public function test_ascii_word_wrap_splits_large_unbroken_word(): void {
		$renderer = new cli\table\Ascii();
		$renderer->setConstraintWidth( 40 );
		$renderer->setWrappingMode( 'word-wrap' );

		$table = new cli\Table();
		$table->setRenderer( $renderer );
		$table->setHeaders( array( 'Key', 'Value' ) );
		$long_word = str_repeat( 'abcdefghij', 500 );
		$table->addRow( array( 'k', 'prefix ' . $long_word . ' suffix' ) );

		$out = $table->getDisplayLines();
		$this->assertStringContainsString( '| k   | prefix', $out[3] );
		$this->assertStringContainsString( 'suffix', $out[ count( $out ) - 2 ] );
		for ( $i = 0; $i < count( $out ); $i++ ) {
			$this->assertSame( 40, strlen( $out[ $i ] ) );
		}
	}

	public function test_ascii_max_cell_lines_truncates_with_ellipsis(): void {
		$renderer = new cli\table\Ascii();
		$renderer->setConstraintWidth( 30 );
		$renderer->setMaxCellLines( 2 );

		$table = new cli\Table();
		$table->setRenderer( $renderer );
		$table->setHeaders( array( 'Key', 'Value' ) );
		$table->addRow( array( 'short', 'ok' ) );
		$table->addRow( array( 'long', str_repeat( 'abcdefghij', 20 ) ) );

		$out = $table->getDisplayLines();
		// 3 header/border + 1 short row + 2 capped lines for long row + 1 bottom border = 7.
		$this->assertCount( 7, $out );
		foreach ( $out as $line ) {
			$this->assertSame( 30, strlen( $line ) );
		}
		$this->assertStringContainsString( 'ok', $out[3] );
		$this->assertStringNotContainsString( '...', $out[3] );
		$this->assertStringNotContainsString( '...', $out[4] );
		$this->assertStringContainsString( '... |', $out[5] );

		// Resetting to null restores unlimited lines.
		$renderer->setMaxCellLines( null );
		$out_unlimited = $table->getDisplayLines();
		$this->assertGreaterThan( 7, count( $out_unlimited ) );
	}

	public function test_ascii_max_cell_lines_handles_newlines_utf8_and_narrow_width(): void {
		// Explicit newlines where the last kept line is shorter than the column width.
		$renderer = new cli\table\Ascii();
		$renderer->setWidths( array( 10 ) );
		$renderer->setMaxCellLines( 2 );
		$lines = explode( PHP_EOL, $renderer->row( array( "one\ntwo\nthree\nfour" ) ) );
		$this->assertSame(
			array(
				'| one        |',
				'| two...     |',
			),
			$lines
		);

		// UTF-8 double-width CJK characters keep exact display width and valid UTF-8.
		$renderer_cjk = new cli\table\Ascii();
		$renderer_cjk->setWidths( array( 10 ) );
		$renderer_cjk->setMaxCellLines( 2 );
		$lines_cjk = explode( PHP_EOL, $renderer_cjk->row( array( 'あいうえおかきくけこさしすせそ' ) ) );
		$this->assertCount( 2, $lines_cjk );
		$this->assertSame( '| あいうえお |', $lines_cjk[0] );
		// Max content width is 10 - 3 = 7 -> 3 double-width chars (width 6) + '...' (width 3) + 1 space = 10.
		$this->assertSame( '| かきく...  |', $lines_cjk[1] );
		$this->assertSame( 14, \cli\strwidth( $lines_cjk[1] ) );

		// Column width <= 3 truncates without ellipsis.
		$renderer_narrow = new cli\table\Ascii();
		$renderer_narrow->setWidths( array( 3 ) );
		$renderer_narrow->setMaxCellLines( 1 );
		$lines_narrow = explode( PHP_EOL, $renderer_narrow->row( array( 'abcdef' ) ) );
		$this->assertSame( array( '| abc |' ), $lines_narrow );
	}

	public function test_ascii_max_cell_lines_preserves_pre_colorized_ansi_codes(): void {
		Colors::enable( true );
		try {
			$green = Colors::color( 'green' );
			$reset = Colors::getResetCode();

			$renderer = new cli\table\Ascii();
			$renderer->setWidths( array( 8 ) );
			$renderer->setPreColorized( true );
			$renderer->setMaxCellLines( 2 );

			$out   = $renderer->row( array( Colors::colorize( '%gabcdefghijklmnopqrstuvwxyz%n', true ) ) );
			$lines = explode( PHP_EOL, $out );
			$this->assertSame(
				array(
					"| {$green}abcdefgh{$reset} |",
					"| {$green}ijklm{$reset}... |",
				),
				$lines
			);
		} finally {
			Colors::enable( false );
		}
	}

	public function test_table_set_max_cell_lines_applies_only_to_ascii_not_tabular(): void {
		$value = str_repeat( 'x', 500 );

		// Ascii renderer truncates.
		$ascii_table = new cli\Table();
		$ascii       = new cli\table\Ascii();
		$ascii->setConstraintWidth( 40 );
		$ascii_table->setRenderer( $ascii );
		$ascii_table->setMaxCellLines( 2 );
		$ascii_table->setHeaders( array( 'Key', 'Value' ) );
		$ascii_table->addRow( array( 'k', $value ) );
		$ascii_out = $ascii_table->getDisplayLines();
		$this->assertCount( 6, $ascii_out ); // 3 header/border + 2 lines + 1 bottom border.

		// Tabular (piped) renderer ignores setMaxCellLines and preserves full value.
		$tabular_table = new cli\Table();
		$tabular_table->setRenderer( new cli\table\Tabular() );
		$tabular_table->setMaxCellLines( 2 );
		$tabular_table->setHeaders( array( 'Key', 'Value' ) );
		$tabular_table->addRow( array( 'k', $value ) );
		$tabular_out = $tabular_table->getDisplayLines();
		$this->assertSame( "k\t{$value}", $tabular_out[1] );
	}

	public function test_ascii_max_cell_lines_rejects_non_positive_values(): void {
		$renderer = new cli\table\Ascii();
		$this->expectException( \InvalidArgumentException::class );
		$renderer->setMaxCellLines( 0 );
	}

	public function test_ascii_truncate_mode_preserves_pre_colorized_ansi_codes(): void {
		Colors::enable( true );
		try {
			$green = Colors::color( 'green' );
			$reset = Colors::getResetCode();

			$renderer = new cli\table\Ascii();
			$renderer->setWidths( array( 8 ) );
			$renderer->setPreColorized( true );
			$renderer->setWrappingMode( 'truncate' );

			$out = $renderer->row( array( Colors::colorize( '%gabcdefghijkl%n', true ) ) );
			$this->assertSame( "| {$green}abcde{$reset}... |", $out );

			// Narrow width (<= 3) truncates without ellipsis and still resets color.
			$renderer_narrow = new cli\table\Ascii();
			$renderer_narrow->setWidths( array( 3 ) );
			$renderer_narrow->setPreColorized( true );
			$renderer_narrow->setWrappingMode( 'truncate' );

			$out_narrow = $renderer_narrow->row( array( Colors::colorize( '%gabcdef%n', true ) ) );
			$this->assertSame( "| {$green}abc{$reset} |", $out_narrow );
		} finally {
			Colors::enable( false );
		}
	}

	public function test_ascii_word_wrap_preserves_pre_colorized_ansi_codes(): void {
		Colors::enable( true );
		try {
			$green = Colors::color( 'green' );
			$reset = Colors::getResetCode();

			$renderer = new cli\table\Ascii();
			$renderer->setWidths( array( 8 ) );
			$renderer->setPreColorized( true );
			$renderer->setWrappingMode( 'word-wrap' );

			// Multi-word colored text resets at line end and restores color on continuation lines.
			$out   = $renderer->row( array( Colors::colorize( '%ghello world%n', true ) ) );
			$lines = explode( PHP_EOL, $out );
			$this->assertSame(
				array(
					"| {$green}hello {$reset}   |",
					"| {$green}world{$reset}    |",
				),
				$lines
			);

			// Long unbroken word after an active color preserves color on every split chunk.
			$out_long   = $renderer->row( array( Colors::colorize( '%ghi abcdefghijkl%n', true ) ) );
			$lines_long = explode( PHP_EOL, $out_long );
			$this->assertSame(
				array(
					"| {$green}hi {$reset}      |",
					"| {$green}abcdefgh{$reset} |",
					"| {$green}ijkl{$reset}     |",
				),
				$lines_long
			);

			// Cumulative attributes (background + foreground) are both restored across line breaks.
			$yellow_bg    = Colors::color( array( 'background' => 'yellow' ) );
			$out_layered  = $renderer->row( array( Colors::colorize( '%3%ghello world%n', true ) ) );
			$lines_layered = explode( PHP_EOL, $out_layered );
			$this->assertSame(
				array(
					"| {$yellow_bg}{$green}hello {$reset}   |",
					"| {$yellow_bg}{$green}world{$reset}    |",
				),
				$lines_layered
			);
		} finally {
			Colors::enable( false );
		}
	}
}
