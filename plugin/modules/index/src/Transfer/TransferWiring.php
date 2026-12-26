<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The filters through which the transfer of a section of Books reaches the index.
 *
 * @package Otherguise
 */

namespace Otherguise\Index\Transfer;

use Otherguise\Index\Designations;
use Otherguise\Index\Observations;
use Otherguise\Index\Reading;
use Otherguise\Index\Topics;

defined( 'ABSPATH' ) || exit;

/**
 * Answers the filters of the transfer of a section (slice 237c) for the block named `index`; Books knows no class of this module and a site without it
 * gets no block. The filters: `books_transfer_blocks` (the blocks of an export), `books_transfer_import_block` (read a block, or only check it) and
 * `books_transfer_restore_block` (put back what an import removed).
 */
final class TransferWiring {
	public const BLOCK = 'index';

	/**
	 * Gives the transfer service.
	 *
	 * @var callable
	 */
	private $service;

	/**
	 * Builds the wiring.
	 *
	 * @param callable $service Gives the `IndexTransfer`.
	 */
	public function __construct( $service ) {
		$this->service = $service;
	}

	/**
	 * Adds the filters.
	 *
	 * @param callable $add_action   Adds an action or a filter.
	 * @param callable $topics       Gives the topics.
	 * @param callable $designations Gives the motifs.
	 * @param callable $observations Gives the observations.
	 * @param callable $statements   Gives the statements.
	 * @return void
	 */
	public static function register( $add_action, $topics, $designations, $observations, $statements ) {
		$wiring = new self(
			static function () use ( $topics, $designations, $observations, $statements ) {
				$topics       = $topics();
				$designations = $designations();
				$observations = $observations();

				return $topics instanceof Topics && $designations instanceof Designations && $observations instanceof Observations
					? new IndexTransfer( $statements, $topics, $designations, $observations )
					: null;
			}
		);

		// While a post of the file is written the reading of saved posts is paused (slice 237g).
		$add_action( 'books_transfer_writing', array( Reading::class, 'pause' ), 10, 0 );
		$add_action( 'books_transfer_written', array( Reading::class, 'resume' ), 10, 0 );
		$add_action( 'books_transfer_blocks', array( $wiring, 'blocks' ), 10, 2 );
		$add_action( 'books_transfer_import_block', array( $wiring, 'import' ), 10, 4 );
		$add_action( 'books_transfer_restore_block', array( $wiring, 'restore' ), 10, 4 );
	}

	/**
	 * Adds the block of the index to the blocks of an export.
	 *
	 * @param mixed $blocks The blocks so far.
	 * @param mixed $posts  Guid => post id of the exported posts.
	 * @return mixed
	 */
	public function blocks( $blocks, $posts = array() ) {
		$service = ( $this->service )();

		if ( null === $service || ! is_array( $blocks ) || ! is_array( $posts ) ) {
			return $blocks;
		}

		$blocks[ self::BLOCK ] = $service->export( array_map( 'intval', $posts ) );

		return $blocks;
	}

	/**
	 * Reads a block of the index (or only checks it).
	 *
	 * @param mixed $result  What an earlier answer gave.
	 * @param mixed $name    Name of the block.
	 * @param mixed $block   The block.
	 * @param mixed $context `ids` (guid => post id), `dry`, `keep`, `check`.
	 * @return mixed
	 */
	public function import( $result, $name = '', $block = array(), $context = array() ) {
		$service = ( $this->service )();

		if ( self::BLOCK !== $name || null === $service || ! is_array( $block ) || ! is_array( $context ) ) {
			return $result;
		}

		if ( ! empty( $context['check'] ) ) {
			$found = $service->resolve( $block );

			return array(
				'ok'        => array() === $found['conflicts'],
				'conflicts' => $found['conflicts'],
				'error'     => array() === $found['conflicts'] ? '' : count( $found['conflicts'] ) . ' topic(s) of the index contradict this site: nothing was written.',
			);
		}

		return $service->import( $block, array_map( 'intval', (array) ( $context['ids'] ?? array() ) ), ! empty( $context['dry'] ), ! empty( $context['keep'] ) );
	}

	/**
	 * Puts back what an import of the index removed.
	 *
	 * @param mixed $result  What an earlier answer gave.
	 * @param mixed $name    Name of the block.
	 * @param mixed $records The journal records.
	 * @param mixed $context `ids` (guid => post id), `dry`.
	 * @return mixed
	 */
	public function restore( $result, $name = '', $records = array(), $context = array() ) {
		$service = ( $this->service )();

		if ( self::BLOCK !== $name || null === $service || ! is_array( $records ) || ! is_array( $context ) ) {
			return $result;
		}

		return $service->restore( $records, array_map( 'intval', (array) ( $context['ids'] ?? array() ) ), ! empty( $context['dry'] ) );
	}
}
