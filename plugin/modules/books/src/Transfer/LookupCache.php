<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * A table that is loaded once and then searched in memory.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Stands for a search that the database would do once per media (slice 237h): the loader gives every pair `key => id` in one query, the first pair found for a
 * key wins, and `get()` then costs nothing. `forget()` drops the table, for when the site changed (a media was registered).
 */
final class LookupCache {
	/**
	 * Gives the pairs, in the order in which the first one wins.
	 *
	 * @var callable
	 */
	private $loader;

	/**
	 * The table, null until it is needed.
	 *
	 * @var array<string, int>|null
	 */
	private $table = null;

	/**
	 * Builds the cache.
	 *
	 * @param callable $loader Gives a list of `array( key, id )`.
	 */
	public function __construct( $loader ) {
		$this->loader = $loader;
	}

	/**
	 * The id for a key, 0 for none.
	 *
	 * @param string $key Key.
	 * @return int
	 */
	public function get( $key ) {
		if ( null === $this->table ) {
			$this->table = array();

			foreach ( (array) ( $this->loader )() as $pair ) {
				$name = (string) $pair[0];

				if ( ! isset( $this->table[ $name ] ) ) {
					$this->table[ $name ] = (int) $pair[1];
				}
			}
		}

		return $this->table[ (string) $key ] ?? 0;
	}

	/**
	 * Drops the table: it is loaded again at the next search.
	 *
	 * @return void
	 */
	public function forget() {
		$this->table = null;
	}
}
