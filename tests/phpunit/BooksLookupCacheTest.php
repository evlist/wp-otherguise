<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Tests of the table that replaces one query per media (slice 237h).
 *
 * @package Otherguise
 */

use Otherguise\Books\Transfer\LookupCache;
use PHPUnit\Framework\TestCase;

/**
 * Tests of the lookup table.
 *
 * @covers \Otherguise\Books\Transfer\LookupCache
 */
class BooksLookupCacheTest extends TestCase {
	/**
	 * One load for any number of searches; the first pair for a key wins; an unknown key is 0.
	 *
	 * @return void
	 */
	public function test_one_load_many_searches(): void {
		$loads = 0;
		$cache = new LookupCache(
			static function () use ( &$loads ) {
				++$loads;

				return array(
					array( '2026/a.jpg', 9 ),
					array( '2026/a.jpg', 3 ),
					array( '2026/b.jpg', '4' ),
				);
			}
		);

		for ( $i = 0; $i < 50; $i++ ) {
			$this->assertSame( 9, $cache->get( '2026/a.jpg' ), 'The first pair wins (the newest media).' );
		}

		$this->assertSame( 4, $cache->get( '2026/b.jpg' ) );
		$this->assertSame( 0, $cache->get( 'nothing.jpg' ) );
		$this->assertSame( 1, $loads );
	}

	/**
	 * After `forget()` the table is loaded again, so a media that was registered is found.
	 *
	 * @return void
	 */
	public function test_forget_loads_again(): void {
		$rows  = array();
		$loads = 0;
		$cache = new LookupCache(
			static function () use ( &$rows, &$loads ) {
				++$loads;

				return $rows;
			}
		);

		$this->assertSame( 0, $cache->get( 'new.jpg' ) );

		$rows = array( array( 'new.jpg', 12 ) );

		$this->assertSame( 0, $cache->get( 'new.jpg' ), 'The table is not reloaded by itself.' );

		$cache->forget();

		$this->assertSame( 12, $cache->get( 'new.jpg' ) );
		$this->assertSame( 2, $loads );
	}
}
