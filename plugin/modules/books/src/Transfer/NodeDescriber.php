<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Names the objects of the relations without an id of the site.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

use Otherguise\Triples\Entity\EntityRef;
use Otherguise\Triples\Entity\Literal;

defined( 'ABSPATH' ) || exit;

/**
 * The description of the object of a statement for a file (slice 236, 237): a post by its guid, an attachment by its guid (and its file in the list of the attachments),
 * a term by taxonomy and slug, a mode by its slug, a literal by datatype and value. Used by the export and by the journal of what an import removed.
 */
final class NodeDescriber {
	/**
	 * The site.
	 *
	 * @var TransferSite
	 */
	private $site;

	/**
	 * Builds the describer.
	 *
	 * @param TransferSite $site The site.
	 */
	public function __construct( TransferSite $site ) {
		$this->site = $site;
	}

	/**
	 * Notes an attachment (a reference, never a copy of the file).
	 *
	 * @param int                              $id    Attachment.
	 * @param array<int, array<string, mixed>> $files The attachments found so far.
	 * @return bool False when it is not an attachment.
	 */
	public function attachment( $id, array &$files ) {
		if ( isset( $files[ $id ] ) ) {
			return true;
		}

		$info = $this->site->attachment( $id );

		if ( null === $info ) {
			return false;
		}

		$files[ $id ] = array_merge( array( 'source_id' => $id ), $info );

		return true;
	}

	/**
	 * The description of the object of a statement, or null when it cannot be named without an id of this site.
	 *
	 * @param mixed                            $node  The object (an entity or a literal).
	 * @param array<int, array<string, mixed>> $files The attachments found so far.
	 * @return array<string, string>|null
	 */
	public function describe( $node, array &$files ) {
		if ( $node instanceof Literal ) {
			return array(
				'type'     => 'literal',
				'datatype' => $node->type(),
				'value'    => $node->key(),
			);
		}

		if ( ! $node instanceof EntityRef ) {
			return null;
		}

		$id = (int) $node->id();

		if ( 'post' === $node->type() ) {
			$post = $this->site->read( $id );

			return null === $post ? null : array(
				'type' => 'post',
				'guid' => (string) $post['guid'],
			);
		}

		if ( 'attachment' === $node->type() && $this->attachment( $id, $files ) ) {
			return array(
				'type' => 'attachment',
				'guid' => (string) $files[ $id ]['guid'],
			);
		}

		if ( 'mode' === $node->type() ) {
			return array(
				'type' => 'mode',
				'slug' => (string) $node->id(),
			);
		}

		if ( 'term' === $node->type() ) {
			$term = $this->site->term_info( $id );

			return null === $term ? null : array(
				'type'     => 'term',
				'taxonomy' => $term['taxonomy'],
				'slug'     => $term['slug'],
			);
		}

		return null;
	}
}
