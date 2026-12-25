<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The attachment ids inside the blocks of a content.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Finds and remaps the attachment ids that the blocks of a content carry (slice 236). The text is changed **in place** (only the numbers), so that nothing else
 * in the content moves. The blocks that carry an attachment: `core/image`, `core/cover`, `core/video`, `core/audio`, `core/file` (`id`), `core/media-text`
 * (`mediaId`) and `core/gallery` (`ids`); the class `wp-image-N` of an image is followed too. The filter `books_transfer_id_blocks` adds blocks
 * (name => attribute); the Books blocks carry no id.
 */
final class BlockIds {
	private const COMMENT = '/<!--\s+wp:([a-z0-9_-]+(?:\/[a-z0-9_-]+)?)\s+(\{.*?\})\s+(\/?)-->/s';

	/**
	 * The blocks that carry an attachment id: name => attribute.
	 *
	 * @return array<string, string>
	 */
	public static function blocks() {
		$blocks = array(
			'core/image'      => 'id',
			'core/cover'      => 'id',
			'core/video'      => 'id',
			'core/audio'      => 'id',
			'core/file'       => 'id',
			'core/media-text' => 'mediaId',
			'core/gallery'    => 'ids',
		);
		$extra  = function_exists( 'apply_filters' ) ? apply_filters( 'books_transfer_id_blocks', array() ) : array();

		return is_array( $extra ) ? array_merge( $blocks, array_filter( $extra, 'is_string' ) ) : $blocks;
	}

	/**
	 * The attachment ids that a content carries, in order of appearance, without repeats.
	 *
	 * @param string $content Content.
	 * @return int[]
	 */
	public static function ids( $content ) {
		$found = array();

		self::walk(
			(string) $content,
			static function ( $id ) use ( &$found ) {
				$found[] = (int) $id;

				return (int) $id;
			}
		);

		return array_values( array_unique( array_filter( $found ) ) );
	}

	/**
	 * The content with its ids replaced: `$map( id )` gives the new id, 0 for an id that cannot be mapped (it is left as it is).
	 *
	 * @param string   $content Content.
	 * @param callable $map     `fn( int $id ): int`.
	 * @return string
	 */
	public static function remap( $content, $map ) {
		return self::walk( (string) $content, $map );
	}

	/**
	 * Goes through the ids of the content, and gives back the content with each id replaced by what `$map` says.
	 *
	 * @param string   $content Content.
	 * @param callable $map     `fn( int $id ): int`.
	 * @return string
	 */
	private static function walk( $content, $map ) {
		$blocks  = self::blocks();
		$content = (string) preg_replace_callback(
			self::COMMENT,
			static function ( $match ) use ( $blocks, $map ) {
				$name      = false === strpos( $match[1], '/' ) ? 'core/' . $match[1] : $match[1];
				$attribute = $blocks[ $name ] ?? '';

				if ( '' === $attribute ) {
					return $match[0];
				}

				$json = self::attribute( $match[2], $attribute, $map );

				return str_replace( $match[2], $json, $match[0] );
			},
			$content
		);

		return (string) preg_replace_callback(
			'/\bwp-image-(\d+)\b/',
			static function ( $match ) use ( $map ) {
				$new = (int) $map( (int) $match[1] );

				return 'wp-image-' . ( $new > 0 ? $new : $match[1] );
			},
			$content
		);
	}

	/**
	 * The attributes of a block with the ids of one attribute replaced.
	 *
	 * @param string   $json      The attributes, as they are written in the comment.
	 * @param string   $attribute The attribute (`id`, `mediaId`, `ids`).
	 * @param callable $map       `fn( int $id ): int`.
	 * @return string
	 */
	private static function attribute( $json, $attribute, $map ) {
		if ( 'ids' === $attribute ) {
			return (string) preg_replace_callback(
				'/("ids"\s*:\s*\[)([^\]]*)(\])/',
				static function ( $match ) use ( $map ) {
					$list = preg_replace_callback(
						'/\d+/',
						static function ( $number ) use ( $map ) {
							$new = (int) $map( (int) $number[0] );

							return (string) ( $new > 0 ? $new : $number[0] );
						},
						$match[2]
					);

					return $match[1] . $list . $match[3];
				},
				$json
			);
		}

		return (string) preg_replace_callback(
			'/("' . preg_quote( $attribute, '/' ) . '"\s*:\s*)(\d+)/',
			static function ( $match ) use ( $map ) {
				$new = (int) $map( (int) $match[2] );

				return $match[1] . ( $new > 0 ? $new : $match[2] );
			},
			$json
		);
	}
}
