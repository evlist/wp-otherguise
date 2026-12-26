<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The filters through which the transfer of a section of Books reaches the variants of templates.
 *
 * @package Otherguise
 */

namespace Otherguise\Modes\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Answers the filters of the transfer of a section (slice 237i) for the block named `modes`: `books_transfer_blocks`, `books_transfer_import_block` and
 * `books_transfer_restore_block`. Books knows no class of this module; a site without it gets no block.
 */
final class TransferWiring {
	public const BLOCK = 'modes';

	/**
	 * Gives the transfer service.
	 *
	 * @var callable
	 */
	private $service;

	/**
	 * Builds the wiring.
	 *
	 * @param callable $service Gives the `VariantsTransfer`.
	 */
	public function __construct( $service ) {
		$this->service = $service;
	}

	/**
	 * Adds the filters.
	 *
	 * @param callable $add_action Adds an action or a filter.
	 * @param callable $service    Gives the `VariantsTransfer`.
	 * @return void
	 */
	public static function register( $add_action, $service ) {
		$wiring = new self( $service );

		$add_action( 'books_transfer_blocks', array( $wiring, 'blocks' ), 20, 2 );
		$add_action( 'books_transfer_import_block', array( $wiring, 'import' ), 10, 4 );
		$add_action( 'books_transfer_restore_block', array( $wiring, 'restore' ), 10, 4 );
	}

	/**
	 * Adds the filters, with the services of WordPress (never tried on a real site).
	 *
	 * @param callable $add_action Adds an action or a filter.
	 * @param callable $variants   Gives the `Variants`.
	 * @param callable $modes      Gives the `ModeRegistry`.
	 * @return void
	 */
	public static function on_wordpress( $add_action, $variants, $modes ) {
		self::register(
			$add_action,
			static function () use ( $variants, $modes ) {
				return new VariantsTransfer(
					$variants(),
					'get_stylesheet',
					static fn( $slug ) => $modes()->has( (string) $slug ),
					static fn( $kind, $slug ) => array() !== get_posts(
						array(
							'post_type'   => 'template_part' === $kind ? 'wp_template_part' : 'wp_template',
							'post_status' => 'any',
							'name'        => (string) $slug,
							'fields'      => 'ids',
							'numberposts' => 1,
							// Only a template of the active theme hides its file: the ones of an old theme hide nothing.
							'tax_query'   => array(
								array(
									'taxonomy' => 'wp_theme',
									'field'    => 'name',
									'terms'    => (string) get_stylesheet(),
								),
							),
						)
					),
					static fn( $id ) => (string) get_post_meta( (int) $id, '_wp_page_template', true )
				);
			}
		);
	}

	/**
	 * Adds the block to the blocks of an export.
	 *
	 * @param mixed $blocks The blocks so far.
	 * @param mixed $posts  Guid => post id of the exported posts.
	 * @return mixed
	 */
	public function blocks( $blocks, $posts = array() ) {
		if ( ! is_array( $blocks ) || ! is_array( $posts ) ) {
			return $blocks;
		}

		$blocks[ self::BLOCK ] = ( $this->service )()->export( array_map( 'intval', $posts ) );

		return $blocks;
	}

	/**
	 * Reads the block (or only checks it).
	 *
	 * @param mixed $result  What an earlier answer gave.
	 * @param mixed $name    Name of the block.
	 * @param mixed $block   The block.
	 * @param mixed $context `dry`, `keep`, `check`.
	 * @return mixed
	 */
	public function import( $result, $name = '', $block = array(), $context = array() ) {
		if ( self::BLOCK !== $name || ! is_array( $block ) || ! is_array( $context ) ) {
			return $result;
		}

		$service = ( $this->service )();

		if ( ! empty( $context['check'] ) ) {
			$conflicts = $service->resolve( $block );

			return array(
				'ok'        => array() === $conflicts,
				'conflicts' => $conflicts,
			);
		}

		return $service->import( $block, ! empty( $context['dry'] ), ! empty( $context['keep'] ) );
	}

	/**
	 * Puts back what an import removed or replaced.
	 *
	 * @param mixed $result  What an earlier answer gave.
	 * @param mixed $name    Name of the block.
	 * @param mixed $records The journal records.
	 * @param mixed $context `dry`.
	 * @return mixed
	 */
	public function restore( $result, $name = '', $records = array(), $context = array() ) {
		if ( self::BLOCK !== $name || ! is_array( $records ) || ! is_array( $context ) ) {
			return $result;
		}

		return ( $this->service )()->restore( $records, ! empty( $context['dry'] ) );
	}
}
