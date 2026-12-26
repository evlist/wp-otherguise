<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Brings the relations of a site in line with a section file.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

use Otherguise\Triples\Entity\EntityRef;
use Otherguise\Triples\Entity\Literal;
use Otherguise\Triples\Entity\Ref;

defined( 'ABSPATH' ) || exit;

/**
 * The relations of an import (slices 236b and 237b): the relations of the file are written (idempotent); then, for the posts of the file, **the relations of the
 * exported predicates that the site has and the file has not are removed** (`scope.predicates` of the file: prefixes; a predicate outside the scope is never touched), and so are the
 * qualifiers (`scope.qualifiers`: the modes and the ranks) of a relation that the file qualifies differently. Everything removed is described (guids, not ids) so that a journal can
 * put it back (`restore()`).
 */
final class RelationSync {
	/**
	 * Gives the `Statements` service.
	 *
	 * @var callable
	 */
	private $statements;

	/**
	 * The site.
	 *
	 * @var TransferSite
	 */
	private $site;

	/**
	 * Describes the objects.
	 *
	 * @var NodeDescriber
	 */
	private $nodes;

	/**
	 * Builds the service.
	 *
	 * @param callable     $statements Gives the `Statements` service.
	 * @param TransferSite $site       The site.
	 */
	public function __construct( $statements, TransferSite $site ) {
		$this->statements = $statements;
		$this->site       = $site;
		$this->nodes      = new NodeDescriber( $site );
	}

	/**
	 * Writes the relations of the file and removes the others.
	 *
	 * @param array<string, mixed>                                   $document The file.
	 * @param array<string, int>                                     $ids      The posts of the file (guid => id; negative in a dry run for a post that does not exist yet).
	 * @param array{by_id:array<int,int>, by_guid:array<string,int>} $files     The attachments.
	 * @param bool                                                   $dry      Write nothing.
	 * @param bool                                                   $keep     Do not remove what the file does not have.
	 * @param array<string, mixed>                                   $report   The report (`relations`, `skipped_relations`, `failed_relations`, `removed`).
	 * @return void
	 */
	public function apply( array $document, array $ids, array $files, $dry, $keep, array &$report ) {
		$statements = ( $this->statements )();
		$wanted     = array();

		foreach ( (array) ( $document['relations'] ?? array() ) as $relation ) {
			$label   = (string) ( $relation['subject'] ?? '' ) . ' ' . (string) ( $relation['predicate'] ?? '' );
			$subject = (int) ( $ids[ (string) ( $relation['subject'] ?? '' ) ] ?? 0 );
			$object  = $this->node( (array) ( $relation['object'] ?? array() ), $ids, $files, $dry );

			if ( 0 === $subject || null === $object ) {
				$report['skipped_relations'][] = $label;

				continue;
			}

			++$report['relations'];

			$key = (string) $relation['predicate'] . '|' . $object->type() . '|' . $object->key();

			$wanted[ $subject ][ $key ] = $this->qualifiers( (array) ( $relation['qualifiers'] ?? array() ), $ids, $files, $dry );

			if ( $dry ) {
				continue;
			}

			try {
				$statement = $statements->triple( Ref::post( $subject ), (string) $relation['predicate'], $object );

				foreach ( (array) ( $relation['qualifiers'] ?? array() ) as $qualifier ) {
					$value = $this->node( (array) ( $qualifier['object'] ?? array() ), $ids, $files, $dry );

					if ( null === $value ) {
						continue;
					}

					if ( 'triples/position' === (string) $qualifier['predicate'] ) {
						$statements->replace( $statement, 'triples/position', $value );
					} else {
						$statements->triple( $statement, (string) $qualifier['predicate'], $value );
					}
				}
			} catch ( \Throwable $failure ) {
				$report['failed_relations'][] = $label . ': ' . $failure->getMessage();
			}
		}

		if ( ! $keep && isset( $document['scope']['predicates'] ) ) {
			$this->remove_extra( $document, $wanted, $dry, $report );
		}
	}

	/**
	 * Puts back what a journal says an import removed. Idempotent.
	 *
	 * @param array<string, mixed> $journal The journal.
	 * @param bool                 $dry     Write nothing.
	 * @return array{restored:int, skipped:string[]}
	 */
	public function restore( array $journal, $dry ) {
		$statements = ( $this->statements )();
		$out        = array(
			'restored' => 0,
			'skipped'  => array(),
		);

		foreach ( (array) ( $journal['removed'] ?? array() ) as $record ) {
			$subject = $this->site->find( (string) ( $record['subject'] ?? '' ) );
			$object  = $this->node( (array) ( $record['object'] ?? array() ), array(), array(), false );
			$label   = (string) ( $record['label'] ?? '' );

			if ( 0 === $subject || null === $object ) {
				$out['skipped'][] = $label;

				continue;
			}

			++$out['restored'];

			if ( $dry ) {
				continue;
			}

			try {
				$statement = $statements->triple( Ref::post( $subject ), (string) $record['predicate'], $object );

				foreach ( (array) ( $record['qualifiers'] ?? array() ) as $qualifier ) {
					$value = $this->node( (array) ( $qualifier['object'] ?? array() ), array(), array(), false );

					if ( null === $value ) {
						continue;
					}

					if ( 'triples/position' === (string) $qualifier['predicate'] ) {
						$statements->replace( $statement, 'triples/position', $value );
					} else {
						$statements->triple( $statement, (string) $qualifier['predicate'], $value );
					}
				}
			} catch ( \Throwable $failure ) {
				$out['skipped'][] = $label . ': ' . $failure->getMessage();
				--$out['restored'];
			}
		}

		return $out;
	}

	/**
	 * Removes the relations of the posts that the file has not, and the qualifiers that it does not have.
	 *
	 * @param array<string, mixed>             $document The file.
	 * @param array<int, array<string, array>> $wanted   What the file says: subject id => "predicate|type|key" => qualifier keys.
	 * @param bool                             $dry      Remove nothing.
	 * @param array<string, mixed>             $report   The report.
	 * @return void
	 */
	private function remove_extra( array $document, array $wanted, $dry, array &$report ) {
		$statements = ( $this->statements )();
		$prefixes   = array_map( 'strval', (array) $document['scope']['predicates'] );
		$qualifying = array_map( 'strval', (array) ( $document['scope']['qualifiers'] ?? array() ) );

		foreach ( (array) $document['posts'] as $post ) {
			$subject = $this->site->find( (string) $post['guid'] );

			if ( $subject <= 0 ) {
				continue;
			}

			$list = array_values(
				array_filter(
					$statements->match( Ref::post( $subject ) ),
					fn( $statement ) => $this->in_scope( (string) $statement->predicate(), $prefixes )
				)
			);
			$about = $statements->qualifications_of( $list );

			foreach ( $list as $statement ) {
				$key = (string) $statement->predicate() . '|' . $statement->object()->type() . '|' . $statement->object()->key();

				if ( ! isset( $wanted[ $subject ][ $key ] ) ) {
					$report['removed'][] = $this->record( $post, $statement, $about[ $statement->id() ] ?? array(), $qualifying );

					if ( ! $dry ) {
						$statements->delete( $statement );
					}

					continue;
				}

				foreach ( $about[ $statement->id() ] ?? array() as $predicate => $found ) {
					foreach ( $found as $qualifier ) {
						$qkey = $predicate . '|' . $qualifier->object()->type() . '|' . $qualifier->object()->key();

						if ( in_array( (string) $predicate, $qualifying, true ) && ! isset( $wanted[ $subject ][ $key ][ $qkey ] ) ) {
							$report['removed'][] = $this->record( $post, $statement, array( $predicate => array( $qualifier ) ), $qualifying, true );

							if ( ! $dry ) {
								$statements->delete( $qualifier );
							}
						}
					}
				}
			}
		}
	}

	/**
	 * What a removal looks like in the journal: described without an id of the site.
	 *
	 * @param array<string, mixed> $post       The post of the file (its guid names the subject).
	 * @param object               $statement  The statement that is removed.
	 * @param array<string, array> $qualifiers Its qualifiers, by predicate.
	 * @param string[]             $scope      The qualifier predicates that are described.
	 * @param bool                 $only_extra The record is a qualifier that goes away, the relation stays.
	 * @return array<string, mixed>
	 */
	private function record( array $post, $statement, array $qualifiers, array $scope, $only_extra = false ) {
		$files  = array();
		$object = $this->nodes->describe( $statement->object(), $files );
		$out    = array(
			'subject'    => (string) $post['guid'],
			'predicate'  => (string) $statement->predicate(),
			'object'     => $object,
			'qualifiers' => array(),
			'qualifier_only' => $only_extra,
			'label'      => (string) ( $post['slug'] ?? $post['guid'] ) . ' ' . $statement->predicate() . ' ' . $statement->object()->key() . ( $only_extra ? ' (a qualifier)' : '' ),
		);

		if ( is_array( $object ) && 'attachment' === $object['type'] ) {
			$out['object']['file'] = (string) ( $files[ (int) $statement->object()->id() ]['file'] ?? '' );
		}

		foreach ( $qualifiers as $predicate => $found ) {
			foreach ( $found as $qualifier ) {
				$value = $this->nodes->describe( $qualifier->object(), $files );

				if ( null !== $value && ( $only_extra || in_array( (string) $predicate, $scope, true ) ) ) {
					$out['qualifiers'][] = array(
						'predicate' => (string) $predicate,
						'object'    => $value,
					);
				}
			}
		}

		return $out;
	}

	/**
	 * Whether a predicate starts with one of the prefixes.
	 *
	 * @param string   $predicate Predicate.
	 * @param string[] $prefixes  Prefixes.
	 * @return bool
	 */
	private function in_scope( $predicate, array $prefixes ) {
		foreach ( $prefixes as $prefix ) {
			if ( '' !== $prefix && 0 === strpos( $predicate, $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The qualifiers of a relation of the file, by key (for the comparison).
	 *
	 * @param array<int, array<string, mixed>>                       $qualifiers The qualifiers of the file.
	 * @param array<string, int>                                     $ids        The posts.
	 * @param array{by_id:array<int,int>, by_guid:array<string,int>} $files      The attachments.
	 * @param bool                                                   $dry        Nothing is made.
	 * @return array<string, bool>
	 */
	private function qualifiers( array $qualifiers, array $ids, array $files, $dry ) {
		$keys = array();

		foreach ( $qualifiers as $qualifier ) {
			$value = $this->node( (array) ( $qualifier['object'] ?? array() ), $ids, $files, $dry );

			if ( null !== $value ) {
				$keys[ (string) $qualifier['predicate'] . '|' . $value->type() . '|' . $value->key() ] = true;
			}
		}

		return $keys;
	}

	/**
	 * The object of a relation on this site, or null when this site has not got what it names.
	 *
	 * @param array<string, mixed>                                   $node  The object, as the file describes it.
	 * @param array<string, int>                                     $ids   The posts of the file (guid => id).
	 * @param array{by_id:array<int,int>, by_guid:array<string,int>} $files The attachments (empty: the site is asked).
	 * @param bool                                                   $dry   Nothing is made.
	 * @return mixed
	 */
	private function node( array $node, array $ids, array $files, $dry ) {
		$type = (string) ( $node['type'] ?? '' );

		if ( 'literal' === $type ) {
			try {
				return new Literal( (string) $node['datatype'], (string) $node['value'] );
			} catch ( \Throwable $failure ) {
				return null;
			}
		}

		if ( 'mode' === $type ) {
			try {
				return new EntityRef( 'mode', (string) ( $node['slug'] ?? '' ) );
			} catch ( \Throwable $failure ) {
				return null;
			}
		}

		if ( 'post' === $type ) {
			$id = (int) ( $ids[ (string) ( $node['guid'] ?? '' ) ] ?? $this->site->find( (string) ( $node['guid'] ?? '' ) ) );

			return 0 === $id ? null : Ref::post( $id );
		}

		if ( 'attachment' === $type ) {
			$guid = (string) ( $node['guid'] ?? '' );
			$id   = (int) ( $files['by_guid'][ $guid ] ?? $this->site->find_attachment( $guid, (string) ( $node['file'] ?? '' ) ) );

			return $id > 0 ? Ref::attachment( $id ) : null;
		}

		if ( 'term' === $type ) {
			$id = $this->site->term( (string) ( $node['taxonomy'] ?? '' ), (string) ( $node['slug'] ?? '' ), ! $dry );

			return $id > 0 || $dry ? Ref::term( max( 1, $id ) ) : null;
		}

		return null;
	}
}
