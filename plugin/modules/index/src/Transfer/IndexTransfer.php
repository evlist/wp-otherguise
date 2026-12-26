<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The index of some posts, as a block of a transfer file.
 *
 * @package Otherguise
 */

namespace Otherguise\Index\Transfer;

use Otherguise\Index\Designations;
use Otherguise\Index\Mentions;
use Otherguise\Index\Observations;
use Otherguise\Index\Topics;
use Otherguise\Triples\Entity\Literal;
use Otherguise\Triples\Entity\Ref;

defined( 'ABSPATH' ) || exit;

/**
 * The index of the posts of a section, written and read as the block `index` of the transfer file of Books (slice 237c; Books asks through the filters
 * `books_transfer_blocks`, `books_transfer_import_block` and `books_transfer_restore_block` and knows nothing of this class).
 *
 * **Nothing is named by an id**: a topic is named by its keys (it is matched on the target by any of them; two keys that find two different topics are a
 * **conflict** that stops the import), a motif by its key, a post by its guid; inside the block the topics are linked by labels of the file (`t1`, `t2`...).
 * The block holds the topics (with their ancestors), the motifs, the observations and the mentions of the exported posts with all their qualifiers, and the
 * assignments of the motifs. An import writes the topics and the motifs (**never deletes one**: a topic may serve other posts) and brings the observations, the
 * mentions and the assignments of the exported posts in line with the file; what it removes is described (identities, no id) for a journal.
 */
final class IndexTransfer {
	public const VERSION = 1;

	private const OBSERVATION_QUALIFIERS = array( 'index/source', 'index/strength', 'index/via', 'index/visible' );
	private const MENTION_QUALIFIERS     = array( 'index/source', 'index/strength', 'index/role', 'index/anchor', 'index/via', 'index/visible' );

	/**
	 * Gives the `Statements` service.
	 *
	 * @var callable
	 */
	private $statements;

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
	 * The observations and assignments.
	 *
	 * @var Observations
	 */
	private $observations;

	/**
	 * Builds the service.
	 *
	 * @param callable     $statements   Gives the `Statements` service.
	 * @param Topics       $topics       The topics.
	 * @param Designations $designations The motifs.
	 * @param Observations $observations The observations.
	 */
	public function __construct( $statements, Topics $topics, Designations $designations, Observations $observations ) {
		$this->statements   = $statements;
		$this->topics       = $topics;
		$this->designations = $designations;
		$this->observations = $observations;
	}

	/**
	 * The index of some posts.
	 *
	 * @param array<string, int> $posts Guid => post id.
	 * @return array<string, mixed>
	 */
	public function export( array $posts ) {
		$statements   = ( $this->statements )();
		$observations = array();
		$mentions     = array();
		$motif_ids    = array();
		$topic_ids    = array();

		foreach ( $posts as $guid => $id ) {
			foreach ( array(
				Observations::OBSERVES => self::OBSERVATION_QUALIFIERS,
				Mentions::MENTIONS     => self::MENTION_QUALIFIERS,
			) as $predicate => $qualifying ) {
				$list  = $statements->match( Ref::post( (int) $id ), $predicate );
				$about = $statements->qualifications_of( $list );

				foreach ( $list as $statement ) {
					$object = (int) $statement->object()->id();
					$row    = array(
						'post'       => (string) $guid,
						'qualifiers' => $this->literals( $about[ $statement->id() ] ?? array() ),
					);

					if ( Observations::OBSERVES === $predicate ) {
						$motif_ids[ $object ] = $object;
						$observations[]       = array_merge( $row, array( 'motif' => $object ) );
					} else {
						$topic_ids[ $object ] = $object;
						$mentions[]           = array_merge( $row, array( 'topic' => $object ) );
					}
				}
			}
		}

		$assignments = array();
		$motifs      = array();

		foreach ( $motif_ids as $motif ) {
			$found = $this->designations->get( $motif );

			if ( null === $found ) {
				continue;
			}

			$have = $this->observations->assignment( $motif );

			if ( null !== $have ) {
				$topic_ids[ $have['topic'] ] = $have['topic'];
				$assignments[]               = array(
					'motif' => $motif,
					'topic' => $have['topic'],
					'by'    => $have['by'],
				);
			}

			if ( (int) ( $found['proposal']['topic'] ?? 0 ) > 0 ) {
				$topic_ids[ (int) $found['proposal']['topic'] ] = (int) $found['proposal']['topic'];
			}

			foreach ( (array) ( $found['proposal']['ambiguity']['candidates'] ?? array() ) as $candidate ) {
				$topic_ids[ (int) $candidate ] = (int) $candidate;
			}

			$motifs[ $motif ] = $found;
		}

		$labels = array();
		$topics = array();

		foreach ( $this->with_ancestors( $topic_ids ) as $id ) {
			$labels[ $id ] = 't' . ( count( $labels ) + 1 );
		}

		foreach ( $labels as $id => $label ) {
			$topic    = (array) $this->topics->get( $id );
			$topics[] = array(
				'ref'           => $label,
				'keys'          => array_values( (array) $topic['keys'] ),
				'label'         => (string) $topic['label'],
				'kind'          => (string) $topic['kind'],
				'status'        => (string) $topic['status'],
				'parent'        => (int) $topic['parent'] > 0 ? ( $labels[ (int) $topic['parent'] ] ?? null ) : null,
				'pinned'        => array_values( array_filter( (array) $topic['keys'], fn( $key ) => $this->topics->pinned( $key ) === (int) $id ) ),
				'enrich'        => $this->topics->enrich_state( $id ),
				'kind_by_hand'  => ! empty( $topic['kind_by_hand'] ),
				'label_by_hand' => ! empty( $topic['label_by_hand'] ),
			);
		}

		$keys = static fn( $id ) => (string) $motifs[ $id ]['key'];

		return array(
			'version'     => self::VERSION,
			'topics'      => $topics,
			'motifs'      => array_values(
				array_map(
					function ( $id ) use ( $motifs, $labels ) {
						$proposal = (array) $motifs[ $id ]['proposal'];

						if ( isset( $proposal['topic'] ) ) {
							$proposal['topic'] = $labels[ (int) $proposal['topic'] ] ?? null;
						}

						if ( isset( $proposal['ambiguity']['candidates'] ) ) {
							$proposal['ambiguity']['candidates'] = array_values( array_filter( array_map( fn( $c ) => $labels[ (int) $c ] ?? null, (array) $proposal['ambiguity']['candidates'] ) ) );
						}

						return array(
							'key'        => (string) $motifs[ $id ]['key'],
							'source'     => (string) $motifs[ $id ]['source'],
							'evidence'   => (array) $motifs[ $id ]['evidence'],
							'state'      => (string) $motifs[ $id ]['state'],
							'proposal'   => $proposal,
							'enrichment' => $this->designations->enrichment( $id ),
						);
					},
					array_keys( $motifs )
				)
			),
			'observations' => array_values(
				array_filter(
					array_map(
						static fn( $row ) => isset( $motifs[ $row['motif'] ] ) ? array_merge( $row, array( 'motif' => $keys( $row['motif'] ) ) ) : null,
						$observations
					)
				)
			),
			'assignments' => array_values(
				array_filter(
					array_map(
						static fn( $row ) => isset( $motifs[ $row['motif'] ] ) ? array_merge( $row, array( 'motif' => $keys( $row['motif'] ) ) ) : null,
						array_map( fn( $row ) => array_merge( $row, array( 'topic' => $labels[ $row['topic'] ] ?? null ) ), $assignments )
					)
				)
			),
			'mentions'    => array_map( fn( $row ) => array_merge( $row, array( 'topic' => $labels[ $row['topic'] ] ?? null ) ), $mentions ),
		);
	}

	/**
	 * What the topics of a block would find on this site: the topic of each label (0 when it would be created), and the conflicts (two keys that find two topics).
	 * Nothing is written.
	 *
	 * @param array<string, mixed> $block The block.
	 * @return array{map:array<string,int>, conflicts:string[]}
	 */
	public function resolve( array $block ) {
		$map       = array();
		$conflicts = array();

		foreach ( (array) ( $block['topics'] ?? array() ) as $topic ) {
			$found = array();

			foreach ( (array) $topic['keys'] as $key ) {
				foreach ( $this->topics->with_key( (string) $key ) as $id ) {
					$found[ (int) $id ] = (string) $key;
				}
			}

			if ( count( $found ) > 1 ) {
				$conflicts[] = 'The keys of the topic "' . (string) $topic['label'] . '" find ' . count( $found ) . ' topics here (' . implode( ', ', array_map( fn( $id, $key ) => $key . ' => ' . $id, array_keys( $found ), $found ) ) . ').';
			}

			$map[ (string) $topic['ref'] ] = array() === $found ? 0 : (int) array_key_first( $found );
		}

		return array(
			'map'       => $map,
			'conflicts' => $conflicts,
		);
	}

	/**
	 * Reads a block: writes it, or only says what it would write.
	 *
	 * @param array<string, mixed> $block The block.
	 * @param array<string, int>   $ids   Guid => post id on this site (negative for a post a dry run does not create).
	 * @param bool                 $dry   Write nothing.
	 * @param bool                 $keep  Do not remove the observations, mentions and assignments that the file does not have.
	 * @return array<string, mixed> The report; `ok` is false, and nothing was written, when two keys find two topics.
	 */
	public function import( array $block, array $ids, $dry, $keep ) {
		$report   = array(
			'ok'                => true,
			'conflicts'         => array(),
			'topics_created'    => array(),
			'topics_updated'    => array(),
			'motifs_created'    => array(),
			'motifs_updated'    => array(),
			'assignments'       => 0,
			'observations'      => 0,
			'mentions'          => 0,
			'failed'            => array(),
			'removed'           => array(),
		);
		$resolved = $this->resolve( $block );

		if ( array() !== $resolved['conflicts'] ) {
			$report['ok']        = false;
			$report['conflicts'] = $resolved['conflicts'];
			$report['error']     = count( $resolved['conflicts'] ) . ' topic(s) of the index contradict this site: nothing was written.';

			return $report;
		}

		$writer = new TopicsWriter( $this->topics, $this->designations );
		$topics = $writer->topics( $block, $resolved['map'], $dry, $report );
		$motifs = $writer->motifs( $block, $topics, $dry, $report );

		$this->write_assignments( $block, $motifs, $topics, $dry, $keep, $report );
		$this->write_posts( $block, $ids, $motifs, $topics, $dry, $keep, $report );

		return $report;
	}

	/**
	 * Puts back what a journal says was removed (observations, mentions, assignments). Idempotent.
	 *
	 * @param array<int, array<string, mixed>> $records The records.
	 * @param array<string, int>               $ids     Not used by the posts: they are found by guid by the caller (`post_ids`).
	 * @param bool                             $dry     Write nothing.
	 * @return array{restored:int, skipped:string[]}
	 */
	public function restore( array $records, array $ids, $dry ) {
		$statements = ( $this->statements )();
		$out        = array(
			'restored' => 0,
			'skipped'  => array(),
		);

		foreach ( $records as $record ) {
			$label = (string) ( $record['label'] ?? '' );
			$motif = isset( $record['motif'] ) ? $this->designations->find( (string) $record['motif'] ) : 0;
			$topic = isset( $record['topic'] ) ? $this->topic_by_keys( (array) ( $record['topic']['keys'] ?? array() ) ) : 0;
			$post  = isset( $record['post'] ) ? (int) ( $ids[ (string) $record['post'] ] ?? 0 ) : 0;

			try {
				if ( 'assignment' === $record['kind'] && $motif > 0 && $topic > 0 ) {
					if ( ! $dry ) {
						$this->observations->assign( $motif, $topic, (string) $record['by'] );
					}
				} elseif ( 'observation' === $record['kind'] && $motif > 0 && $post > 0 ) {
					if ( ! $dry ) {
						$this->write_qualifiers( $statements->triple( Ref::post( $post ), Observations::OBSERVES, Ref::term( $motif ) ), (array) $record['qualifiers'], array() );
					}
				} elseif ( 'mention' === $record['kind'] && $topic > 0 && $post > 0 ) {
					if ( ! $dry ) {
						$this->write_qualifiers( $statements->triple( Ref::post( $post ), Mentions::MENTIONS, Ref::term( $topic ) ), (array) $record['qualifiers'], array() );
					}
				} else {
					$out['skipped'][] = $label;

					continue;
				}

				++$out['restored'];
			} catch ( \Throwable $failure ) {
				$out['skipped'][] = $label . ': ' . $failure->getMessage();
			}
		}

		return $out;
	}

	/**
	 * Brings the assignments of the motifs of the block in line with the file.
	 *
	 * @param array<string, mixed> $block  The block.
	 * @param array<string, int>   $motifs Key => motif id.
	 * @param array<string, int>   $topics Label => topic id.
	 * @param bool                 $dry    Write nothing.
	 * @param bool                 $keep   Keep the assignments that the file does not have.
	 * @param array<string, mixed> $report The report.
	 * @return void
	 */
	private function write_assignments( array $block, array $motifs, array $topics, $dry, $keep, array &$report ) {
		$wanted = array();

		foreach ( (array) $block['assignments'] as $row ) {
			$wanted[ (string) $row['motif'] ] = $row;
		}

		foreach ( $motifs as $key => $id ) {
			$have = $id > 0 ? $this->observations->assignment( $id ) : null;
			$row  = $wanted[ $key ] ?? null;
			$want = null === $row ? 0 : (int) ( $topics[ (string) $row['topic'] ] ?? 0 );

			if ( null !== $row && $want !== 0 && ( null === $have || (int) $have['topic'] !== $want || $have['by'] !== (string) $row['by'] ) ) {
				++$report['assignments'];

				if ( null !== $have && ! $keep ) {
					$report['removed'][] = $this->assignment_record( $key, $have );
				}

				if ( ! $dry ) {
					$this->observations->assign( $id, $want, (string) $row['by'] );
				}
			} elseif ( null === $row && null !== $have && ! $keep ) {
				$report['removed'][] = $this->assignment_record( $key, $have );

				if ( ! $dry ) {
					$this->observations->unassign( $id );
				}
			}
		}
	}

	/**
	 * What an assignment that goes away looks like in the journal.
	 *
	 * @param string                     $key  Motif key.
	 * @param array{topic:int,by:string} $have The assignment.
	 * @return array<string, mixed>
	 */
	private function assignment_record( $key, array $have ) {
		$topic = (array) $this->topics->get( (int) $have['topic'] );

		return array(
			'kind'  => 'assignment',
			'motif' => $key,
			'topic' => array( 'keys' => array_values( (array) ( $topic['keys'] ?? array() ) ) ),
			'by'    => $have['by'],
			'label' => 'assignment of ' . $key . ' to ' . (string) ( $topic['label'] ?? '?' ),
		);
	}

	/**
	 * The observations and mentions of the exported posts.
	 *
	 * @param array<string, mixed> $block  The block.
	 * @param array<string, int>   $ids    Guid => post id.
	 * @param array<string, int>   $motifs Key => motif id.
	 * @param array<string, int>   $topics Label => topic id.
	 * @param bool                 $dry    Write nothing.
	 * @param bool                 $keep   Keep what the file does not have.
	 * @param array<string, mixed> $report The report.
	 * @return void
	 */
	private function write_posts( array $block, array $ids, array $motifs, array $topics, $dry, $keep, array &$report ) {
		$statements = ( $this->statements )();
		$wanted     = array(
			Observations::OBSERVES => array(),
			Mentions::MENTIONS     => array(),
		);

		foreach ( (array) $block['observations'] as $row ) {
			$wanted[ Observations::OBSERVES ][ (string) $row['post'] ][ (int) ( $motifs[ (string) $row['motif'] ] ?? 0 ) ] = (array) $row['qualifiers'];
		}

		foreach ( (array) $block['mentions'] as $row ) {
			$wanted[ Mentions::MENTIONS ][ (string) $row['post'] ][ (int) ( $topics[ (string) $row['topic'] ] ?? 0 ) ] = (array) $row['qualifiers'];
		}

		foreach ( $ids as $guid => $post ) {
			foreach ( array(
				Observations::OBSERVES => 'observations',
				Mentions::MENTIONS     => 'mentions',
			) as $predicate => $counter ) {
				$want  = $wanted[ $predicate ][ $guid ] ?? array();
				$have  = $post > 0 ? $statements->match( Ref::post( $post ), $predicate ) : array();
				$about = $statements->qualifications_of( $have );
				$seen  = array();

				foreach ( $have as $statement ) {
					$object  = (int) $statement->object()->id();
					$seen[ $object ] = $statement;

					if ( ! isset( $want[ $object ] ) && ! $keep ) {
						$report['removed'][] = $this->statement_record( $guid, $predicate, $object, $this->literals( $about[ $statement->id() ] ?? array() ) );

						if ( ! $dry ) {
							$statements->delete( $statement );
						}
					}
				}

				foreach ( $want as $object => $qualifiers ) {
					if ( $object <= 0 ) {
						continue;
					}

					++$report[ $counter ];

					if ( $dry || $post <= 0 ) {
						continue;
					}

					try {
						$statement = $seen[ $object ] ?? $statements->triple( Ref::post( $post ), $predicate, Ref::term( $object ) );

						$this->write_qualifiers( $statement, $qualifiers, $this->literals( $statements->qualifications_of( array( $statement ) )[ $statement->id() ] ?? array() ), $statements );
					} catch ( \Throwable $failure ) {
						$report['failed'][] = $guid . ' ' . $predicate . ': ' . $failure->getMessage();
					}
				}
			}
		}
	}

	/**
	 * What an observation or a mention that goes away looks like in the journal.
	 *
	 * @param string                           $guid       Post.
	 * @param string                           $predicate  `index/observes` or `index/mentions`.
	 * @param int                              $object     Motif or topic (a term id).
	 * @param array<int, array<string,string>> $qualifiers Its qualifiers.
	 * @return array<string, mixed>
	 */
	private function statement_record( $guid, $predicate, $object, array $qualifiers ) {
		if ( Observations::OBSERVES === $predicate ) {
			$motif = (array) $this->designations->get( $object );

			return array(
				'kind'       => 'observation',
				'post'       => $guid,
				'motif'      => (string) ( $motif['key'] ?? '' ),
				'qualifiers' => $qualifiers,
				'label'      => 'observation of ' . (string) ( $motif['key'] ?? '?' ) . ' in ' . $guid,
			);
		}

		$topic = (array) $this->topics->get( $object );

		return array(
			'kind'       => 'mention',
			'post'       => $guid,
			'topic'      => array( 'keys' => array_values( (array) ( $topic['keys'] ?? array() ) ) ),
			'qualifiers' => $qualifiers,
			'label'      => 'mention of ' . (string) ( $topic['label'] ?? '?' ) . ' in ' . $guid,
		);
	}

	/**
	 * Gives a statement exactly these qualifiers: adds the missing ones and removes the others.
	 *
	 * @param object                           $statement The statement.
	 * @param array<int, array<string,string>> $wanted    The qualifiers (predicate, datatype, value).
	 * @param array<int, array<string,string>> $have      The ones it has.
	 * @param object|null                      $statements The service (null: only add).
	 * @return void
	 */
	private function write_qualifiers( $statement, array $wanted, array $have, $statements = null ) {
		$service = $statements ?? ( $this->statements )();
		$keys    = array();

		foreach ( $wanted as $qualifier ) {
			$keys[ $qualifier['predicate'] . '|' . $qualifier['datatype'] . '|' . $qualifier['value'] ] = true;

			$service->triple( $statement->as_entity(), (string) $qualifier['predicate'], new Literal( (string) $qualifier['datatype'], (string) $qualifier['value'] ) );
		}

		if ( null !== $statements ) {
			foreach ( $have as $qualifier ) {
				if ( ! isset( $keys[ $qualifier['predicate'] . '|' . $qualifier['datatype'] . '|' . $qualifier['value'] ] ) ) {
					$service->remove( $statement->as_entity(), (string) $qualifier['predicate'], new Literal( (string) $qualifier['datatype'], (string) $qualifier['value'] ) );
				}
			}
		}
	}

	/**
	 * The literal qualifiers of a statement, as rows.
	 *
	 * @param array<string, array> $about Qualifier statements by predicate.
	 * @return array<int, array<string, string>>
	 */
	private function literals( array $about ) {
		$rows = array();

		foreach ( $about as $predicate => $found ) {
			foreach ( $found as $statement ) {
				if ( $statement->object() instanceof Literal ) {
					$rows[] = array(
						'predicate' => (string) $predicate,
						'datatype'  => (string) $statement->object()->type(),
						'value'     => (string) $statement->object()->key(),
					);
				}
			}
		}

		usort( $rows, static fn( $a, $b ) => strcmp( $a['predicate'] . $a['value'], $b['predicate'] . $b['value'] ) );

		return $rows;
	}

	/**
	 * The topics and all their ancestors, parents first.
	 *
	 * @param int[] $ids Topics.
	 * @return int[]
	 */
	private function with_ancestors( array $ids ) {
		$out   = array();
		$visit = function ( $id, $depth ) use ( &$visit, &$out ) {
			$topic = $this->topics->get( (int) $id );

			if ( null === $topic || isset( $out[ (int) $id ] ) || $depth > 50 ) {
				return;
			}

			if ( (int) $topic['parent'] > 0 ) {
				$visit( (int) $topic['parent'], $depth + 1 );
			}

			$out[ (int) $id ] = (int) $id;
		};

		foreach ( $ids as $id ) {
			$visit( $id, 0 );
		}

		return array_values( $out );
	}

	/**
	 * The topic that one of the keys finds, 0 for none.
	 *
	 * @param string[] $keys Keys.
	 * @return int
	 */
	private function topic_by_keys( array $keys ) {
		foreach ( $keys as $key ) {
			$found = $this->topics->with_key( (string) $key );

			if ( array() !== $found ) {
				return (int) $found[0];
			}
		}

		return 0;
	}
}
