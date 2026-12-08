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

namespace cli\progress;

use cli;
use cli\Colors;
use cli\Notify;
use cli\Progress;
use cli\Shell;
use cli\Streams;

/**
 * Displays a progress bar spanning the entire shell.
 *
 * Basic format:
 *
 *   ^MSG  PER% [=======================            ]  00:00 / 00:00$
 */
class Bar extends Progress {
	/** @var string */
	protected $_bars = '=>';
	/** @var string */
	protected $_formatMessage = '{:msg}  {:percent}% [';
	/** @var string */
	protected $_formatTiming = '] {:elapsed} / {:estimated}';
	/** @var string */
	protected $_format = '{:msg}{:bar}{:timing}';

	/**
	 * Instantiates a Progress Bar.
	 *
	 * @param string       $msg            The text to display next to the Notifier.
	 * @param int          $total          The total number of ticks we will be performing.
	 * @param int          $interval       The interval in milliseconds between updates.
	 * @param string|null  $formatMessage  Optional format string for the message portion.
	 * @param string|null  $formatTiming   Optional format string for the timing portion.
	 * @param string|null  $format         Optional format string for the overall display.
	 */
	public function __construct($msg, $total, $interval = 100, $formatMessage = null, $formatTiming = null, $format = null) {
		parent::__construct($msg, $total, $interval);

		if ($formatMessage !== null) {
			$this->_formatMessage = $formatMessage;
		}
		if ($formatTiming !== null) {
			$this->_formatTiming = $formatTiming;
		}
		if ($format !== null) {
			$this->_format = $format;
		}
	}

	/**
	 * Prints the progress bar to the screen with percent complete, elapsed time
	 * and estimated total time.
	 *
	 * @param boolean  $finish  `true` if this was called from
	 *                          `cli\Notify::finish()`, `false` otherwise.
	 * @return void
	 * @see cli\out()
	 * @see cli\Notify::formatTime()
	 * @see cli\Notify::elapsed()
	 * @see cli\Progress::estimated();
	 * @see cli\Progress::percent()
	 * @see cli\Shell::columns()
	 */
	public function display($finish = false) {
		$_percent = $this->percent();

		$percent = str_pad((string)(int)floor($_percent * 100), 3);
		$msg = $this->_message;
		$current = $this->current();
		$total = $this->total();
		$msg = Streams::render($this->_formatMessage, compact('msg', 'percent', 'current', 'total'));

		$estimated = $this->formatTime((int)$this->estimated());
		$elapsed   = str_pad($this->formatTime($this->elapsed()), strlen($estimated));
		$timing    = Streams::render($this->_formatTiming, compact('elapsed', 'estimated', 'current', 'total', 'percent'));

		$size = Shell::columns();
		// On Windows, the cursor wraps to the next line if the output fills the entire width.
		if ( Shell::is_windows() ) {
			$size -= 1;
		}
		$size -= Colors::width($msg . $timing, true);
		if ( $size < 0 ) {
			$size = 0;
		}

		$bar = str_repeat($this->_bars[0], (int)floor($_percent * $size)) . $this->_bars[1];
		// substr is needed to trim off the bar cap at 100%
		$bar = substr(str_pad($bar, $size, ' '), 0, $size);

		Streams::out($this->_format, compact('msg', 'bar', 'timing', 'current', 'total', 'percent'));
	}

	/**
	 * This method augments the base definition from cli\Notify to optionally
	 * allow passing a new message.
	 *
	 * @param int    $increment The amount to increment by.
	 * @param string $msg       The text to display next to the Notifier. (optional)
	 * @return void
	 * @see cli\Notify::tick()
	 */
	public function tick($increment = 1, $msg = null) {
		if ($msg) {
			$this->_message = $msg;
		}
		Notify::tick($increment);
	}
}
