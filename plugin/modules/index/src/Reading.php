<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * A pause of the reading of the posts that are saved.
 *
 * @package Otherguise
 */

namespace Otherguise\Index;

defined( 'ABSPATH' ) || exit;

/**
 * While a transfer of a section writes posts (slice 237g), the posts that are saved are **not** read again: the index comes from the file, and a reading
 * would rewrite the evidence, the kinds and the keys that were just imported. A counter, so that pauses can nest. Set by the actions `books_transfer_writing`
 * and `books_transfer_written` of Books (which knows nothing of this class).
 */
final class Reading {
	/**
	 * Number of pauses in progress.
	 *
	 * @var int
	 */
	private static $paused = 0;

	/**
	 * Starts a pause.
	 *
	 * @return void
	 */
	public static function pause() {
		++self::$paused;
	}

	/**
	 * Ends a pause.
	 *
	 * @return void
	 */
	public static function resume() {
		self::$paused = max( 0, self::$paused - 1 );
	}

	/**
	 * Whether the reading is paused.
	 *
	 * @return bool
	 */
	public static function paused() {
		return self::$paused > 0;
	}
}
