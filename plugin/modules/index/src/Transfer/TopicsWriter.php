<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Writes the topics and the motifs of a transfer block.
 *
 * @package Otherguise
 */

namespace Otherguise\Index\Transfer;

use Otherguise\Index\Designations;
use Otherguise\Index\Topics;

defined( 'ABSPATH' ) || exit;

/**
 * Creates or updates the topics (parents first) and the motifs of the block `index` (slice 237c). The file wins on an existing topic (label, kind, status, parent, keys,
 * the flags "by hand", pins, enrichment); nothing is ever deleted.
 */
final class TopicsWriter {
	/**
	 * The topics.
	 *
	 * @var Topics
	 */
	private $topics;

	/**
	 * The motifs.
	 *
	 * @var Designations
	 */
	private $designations;

	/**
	 * Builds the writer.
	 *
	 * @param Topics       $topics       The topics.
	 * @param Designations $designations The motifs.
	 */
	public function __construct( Topics $topics, Designations $designations ) {
		$this->topics       = $topics;
		$this->designations = $designations;
	}

	/**
	 * Creates or updates the topics of the block, parents first. Returns label => id (negative in a dry run for a topic that does not exist yet).
	 *
	 * @param array<string, mixed> $block  The block.
	 * @param array<string, int>   $map    Label => id found (0 for none).
	 * @param bool                 $dry    Write nothing.
	 * @param array<string, mixed> $report The report.
	 * @return array<string, int>
	 */
	public function topics( array $block, array $map, $dry, array &$report ) {
		$made = 0;

		foreach ( (array) $block['topics'] as $topic ) {
			$ref    = (string) $topic['ref'];
			$parent = null === ( $topic['parent'] ?? null ) ? 0 : max( 0, (int) ( $map[ (string) $topic['parent'] ] ?? 0 ) );

			if ( 0 === $map[ $ref ] ) {
				$report['topics_created'][] = (string) $topic['label'];
				$id                         = $dry ? -( ++$made ) : (int) $this->topics->create( (string) $topic['label'], (string) $topic['kind'], $parent, (string) $topic['status'], array_map( 'strval', (array) $topic['keys'] ) );

				if ( 0 === $id ) {
					$report['failed'][] = 'The topic "' . (string) $topic['label'] . '" could not be created.';
				} elseif ( $id > 0 ) {
					$this->details( $id, $topic );
				}

				$map[ $ref ] = $id;

				continue;
			}

			$id   = (int) $map[ $ref ];
			$have = (array) $this->topics->get( $id );

			if ( $this->differs( $have, $topic, $parent, $id ) ) {
				$report['topics_updated'][] = (string) $topic['label'];

				if ( ! $dry ) {
					$this->topics->add_keys( $id, array_map( 'strval', (array) $topic['keys'] ) );
					$this->topics->set_label( $id, (string) $topic['label'], ! empty( $topic['label_by_hand'] ) );
					$this->topics->set_kind( $id, (string) $topic['kind'], ! empty( $topic['kind_by_hand'] ) );
					$this->topics->set_status( $id, (string) $topic['status'] );
					$this->topics->set_parent( $id, $parent );
					$this->details( $id, $topic );
				}
			}
		}

		return $map;
	}

	/**
	 * The flags and the pins of a topic that is made or updated.
	 *
	 * @param int                  $id    Topic.
	 * @param array<string, mixed> $topic The topic of the block.
	 * @return void
	 */
	private function details( $id, array $topic ) {
		if ( ! empty( $topic['label_by_hand'] ) ) {
			$this->topics->set_label( $id, (string) $topic['label'], true );
		}

		if ( ! empty( $topic['kind_by_hand'] ) ) {
			$this->topics->set_kind( $id, (string) $topic['kind'], true );
		}

		foreach ( (array) ( $topic['pinned'] ?? array() ) as $key ) {
			$this->topics->pin( $id, (string) $key );
		}

		if ( array() !== (array) ( $topic['enrich'] ?? array() ) ) {
			$this->topics->set_enrich_state( $id, (array) $topic['enrich'] );
		}
	}

	/**
	 * Creates or updates the motifs of the block. Returns key => id (negative in a dry run).
	 *
	 * @param array<string, mixed> $block  The block.
	 * @param array<string, int>   $topics Label => topic id.
	 * @param bool                 $dry    Write nothing.
	 * @param array<string, mixed> $report The report.
	 * @return array<string, int>
	 */
	public function motifs( array $block, array $topics, $dry, array &$report ) {
		$out  = array();
		$made = 0;

		foreach ( (array) $block['motifs'] as $motif ) {
			$key      = (string) $motif['key'];
			$proposal = (array) $motif['proposal'];

			if ( isset( $proposal['topic'] ) ) {
				$proposal['topic'] = max( 0, (int) ( $topics[ (string) $proposal['topic'] ] ?? 0 ) );
			}

			if ( isset( $proposal['ambiguity']['candidates'] ) ) {
				$proposal['ambiguity']['candidates'] = array_values( array_filter( array_map( fn( $label ) => (int) ( $topics[ (string) $label ] ?? 0 ), (array) $proposal['ambiguity']['candidates'] ), fn( $id ) => $id > 0 ) );
			}

			$id = $this->designations->find( $key );

			if ( 0 === $id ) {
				$report['motifs_created'][] = $key;
				$id                         = $dry ? -( ++$made ) : (int) $this->designations->create( $key, (string) $motif['source'], (array) $motif['evidence'] );

				if ( $id > 0 ) {
					$this->designations->set_state( $id, (string) $motif['state'], $proposal );
					$this->designations->set_enrichment( $id, (array) $motif['enrichment'] );
				}
			} else {
				$have = (array) $this->designations->get( $id );

				if ( wp_json_encode( (array) $have['evidence'] ) !== wp_json_encode( (array) $motif['evidence'] ) || (string) $have['state'] !== (string) $motif['state'] || wp_json_encode( (array) $have['proposal'] ) !== wp_json_encode( $proposal ) || wp_json_encode( $this->designations->enrichment( $id ) ) !== wp_json_encode( (array) $motif['enrichment'] ) ) {
					$report['motifs_updated'][] = $key;

					if ( ! $dry ) {
						$this->designations->set_evidence( $id, (array) $motif['evidence'] );
						$this->designations->set_state( $id, (string) $motif['state'], $proposal );
						$this->designations->set_enrichment( $id, (array) $motif['enrichment'] );
					}
				}
			}

			$out[ $key ] = $id;
		}

		return $out;
	}

	/**
	 * Whether a topic of this site differs from the one of the file.
	 *
	 * @param array<string, mixed> $have   The topic of this site.
	 * @param array<string, mixed> $topic  The topic of the block.
	 * @param int                  $parent The parent on this site.
	 * @param int                  $id     The topic.
	 * @return bool
	 */
	private function differs( array $have, array $topic, $parent, $id ) {
		return (string) $have['label'] !== (string) $topic['label']
			|| (string) $have['kind'] !== (string) $topic['kind']
			|| (string) $have['status'] !== (string) $topic['status']
			|| (int) $have['parent'] !== $parent
			|| array() !== array_diff( array_map( 'strval', (array) $topic['keys'] ), array_map( 'strval', (array) $have['keys'] ) )
			|| wp_json_encode( $this->topics->enrich_state( $id ) ) !== wp_json_encode( (array) ( $topic['enrich'] ?? array() ) );
	}
}
