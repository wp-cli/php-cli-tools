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

abstract class Memoize {
	/** @var array<string, mixed> */
	protected $_memoCache = array();

	/**
	 * Magic getter to retrieve memoized properties.
	 *
	 * @param string $name Property name.
	 * @return mixed
	 */
	public function __get($name) {
		if (array_key_exists($name, $this->_memoCache)) {
			return $this->_memoCache[$name];
		}

		// Hide probable private methods
		if (0 == strncmp($name, '_', 1)) {
			return ($this->_memoCache[$name] = null);
		}

		if (!method_exists($this, $name)) {
			return ($this->_memoCache[$name] = null);
		}

		($this->_memoCache[$name] = $this->$name());
		return $this->_memoCache[$name];
	}

	/**
	 * Unmemoize a property or all properties.
	 *
	 * @param string|bool $name Property name to unmemoize, or true to unmemoize all.
	 * @return void
	 */
	protected function _unmemo($name) {
		if ($name === true) {
			$this->_memoCache = array();
		} elseif (is_string($name)) {
			unset($this->_memoCache[$name]);
		}
	}
}
