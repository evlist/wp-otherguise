<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Writes a section, its units and their relations as a document.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

use Otherguise\Books\Section\Sections;
use Otherguise\Triples\Entity\EntityRef;
use Otherguise\Triples\Entity\Literal;
use Otherguise\Triples\Entity\Ref;
use Otherguise\Triples\Statements;

defined( 'ABSPATH' ) || exit;

/**
 * The export of a section (slice 236a): the section and every unit below it, depth first and in the order of the section, the allowed meta, the terms
 * by slug, the Triples relations whose predicate is allowed (`books/`, `triples/`, the filter `books_transfer_predicates`) with their qualifiers, the attachments
 * that the posts use (references only) and the projects that have the section as their root (references only). **No id of the site appears in a
 * relation**: the posts, the attachments and the terms are named by guid, by file and by taxonomy and slug.
 */
final class SectionExporter {
	public const FORMAT  = 'otherguise-books-section';
	public const VERSION = 1;

	/**
	 * The sections.
	 *
	 * @var Sections
	 */
	private $sections;

	/**
	 * Gives the service of the statements.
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
	 * What the export found and left out, for the report.
	 *
	 * @var array<string, mixed>
	 */
	private $notes = array();

	/**
	 * Builds the exporter.
	 *
	 * @param Sections     $sections   The sections.
	 * @param callable     $statements Gives the `Statements` service.
	 * @param TransferSite $site       The site.
	 */
	public function __construct( Sections $sections, $statements, TransferSite $site ) {
		$this->sections   = $sections;
		$this->statements = $statements;
		$this->site       = $site;
	}

	/**
	 * Exports a section.
	 *
	 * @param int  $root          Id of the section.
	 * @param bool $with_projects Also export the projects that have the section as root and their profiles (as posts, with their `books/root` and `books/profile` relations).
	 * @return array{document:array<string,mixed>, report:array<string,mixed>}|null Null when the post is not a section.
	 */
	public function export( $root, $with_projects = false ) {
		$root = (int) $root;

		if ( null === $this->site->read( $root ) || ! $this->sections->is_section( $root ) ) {
			return null;
		}

		$this->notes = array(
			'meta_left' => array(),
			'skipped'   => array(),
			'unknown'   => array(),
			'absolute'  => array(),
		);

		$ids       = $this->tree( $root );
		$ids       = $with_projects ? array_values( array_unique( array_merge( $ids, $this->project_posts( $root ) ) ) ) : $ids;
		$addresses = $this->site->addresses();
		$posts     = array();
		$files     = array();

		foreach ( $ids as $id ) {
			$post    = (array) $this->site->read( $id );
			$posts[] = $this->post( $post, $addresses, $files );
		}

		$relations = $this->relations( $ids, $files );
		$root_post = (array) $this->site->read( $root );

		$document = array(
			'format'      => self::FORMAT,
			'version'     => self::VERSION,
			'uid'         => bin2hex( random_bytes( 8 ) ),
			'exported_at' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'synced_at'   => $this->site->synced_at(),
			'site'        => $this->site->label(),
			'root'        => (string) $root_post['guid'],
			'posts'       => $posts,
			'relations'   => $relations,
			'attachments' => array_values( $files ),
			'references'  => array( 'projects' => $this->projects( $root ) ),
			'with_projects' => (bool) $with_projects,
		);

		$this->notes['meta_left'] = array_values( array_unique( $this->notes['meta_left'] ) );

		return array(
			'document' => $document,
			'report'   => array_merge(
				array(
					'posts'       => count( $posts ),
					'relations'   => count( $relations ),
					'attachments' => count( $files ),
					'projects'    => count( $document['references']['projects'] ),
				),
				$this->notes
			),
		);
	}

	/**
	 * The section and its units, depth first, each post once.
	 *
	 * @param int $root The section.
	 * @return int[]
	 */
	private function tree( $root ) {
		$seen  = array();
		$stack = array( $root );

		while ( array() !== $stack ) {
			$id = (int) array_shift( $stack );

			if ( isset( $seen[ $id ] ) || null === $this->site->read( $id ) ) {
				continue;
			}

			$seen[ $id ] = $id;
			$below       = $this->sections->is_section( $id ) ? array_map( 'intval', $this->sections->order( $id ) ) : array();
			$stack       = array_merge( $below, $stack );
		}

		return array_values( $seen );
	}

	/**
	 * The description of a post for the file.
	 *
	 * @param array<string, mixed>             $post      The post.
	 * @param array<string, string>            $addresses The addresses of the site.
	 * @param array<int, array<string, mixed>> $files     The attachments found so far (by id), completed here.
	 * @return array<string, mixed>
	 */
	private function post( array $post, array $addresses, array &$files ) {
		$parent = (int) $post['parent'] > 0 ? $this->site->read( (int) $post['parent'] ) : null;
		$meta   = array();

		foreach ( (array) $post['meta'] as $key => $value ) {
			$meta[ (string) $key ] = Placeholders::encode( (string) $value, $addresses );
		}

		$content = Placeholders::encode( (string) $post['content'], $addresses );
		$excerpt = Placeholders::encode( (string) $post['excerpt'], $addresses );
		$wanted  = array_merge( BlockIds::ids( (string) $post['content'] ), BlockIds::ids( (string) $post['excerpt'] ) );

		if ( (int) $post['thumbnail'] > 0 ) {
			$wanted[] = (int) $post['thumbnail'];
		}

		foreach ( $wanted as $id ) {
			if ( ! $this->attachment( (int) $id, $files ) ) {
				$this->notes['unknown'][] = array(
					'post' => (string) $post['guid'],
					'id'   => (int) $id,
				);
			}
		}

		foreach ( array(
			'content' => $content,
			'excerpt' => $excerpt,
		) as $field => $text ) {
			if ( Placeholders::holds( $text, $addresses ) ) {
				$this->notes['absolute'][] = (string) $post['guid'] . ' ' . $field;
			}
		}

		$this->notes['meta_left'] = array_merge( $this->notes['meta_left'], array_map( 'strval', (array) ( $post['meta_left'] ?? array() ) ) );

		return array(
			'guid'         => (string) $post['guid'],
			'source_id'    => (int) $post['id'],
			'type'         => (string) $post['type'],
			'status'       => (string) $post['status'],
			'slug'         => (string) $post['slug'],
			'title'        => (string) $post['title'],
			'content'      => $content,
			'excerpt'      => $excerpt,
			'date'         => (string) $post['date'],
			'date_gmt'     => (string) $post['date_gmt'],
			'modified_gmt' => (string) $post['modified_gmt'],
			'parent'       => null === $parent ? null : (string) $parent['guid'],
			'menu_order'   => (int) $post['menu_order'],
			'meta'         => $meta,
			'terms'        => (array) $post['terms'],
			'thumbnail'    => (int) $post['thumbnail'] > 0 && isset( $files[ (int) $post['thumbnail'] ] ) ? (string) $files[ (int) $post['thumbnail'] ]['guid'] : null,
		);
	}

	/**
	 * Notes an attachment (a reference, never a copy of the file).
	 *
	 * @param int                              $id    Attachment.
	 * @param array<int, array<string, mixed>> $files The attachments found so far.
	 * @return bool False when it is not an attachment.
	 */
	private function attachment( $id, array &$files ) {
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
	 * The relations whose subject is one of the posts and whose predicate is allowed, with their qualifiers.
	 *
	 * @param int[]                            $ids   The posts.
	 * @param array<int, array<string, mixed>> $files The attachments found so far.
	 * @return array<int, array<string, mixed>>
	 */
	private function relations( array $ids, array &$files ) {
		$statements = ( $this->statements )();
		$out        = array();

		foreach ( $ids as $id ) {
			$post = (array) $this->site->read( $id );
			$list = array_values(
				array_filter(
					$statements->match( Ref::post( $id ) ),
					fn( $statement ) => $this->allowed( (string) $statement->predicate() )
				)
			);
			$about = $statements->qualifications_of( $list );

			foreach ( $list as $statement ) {
				$object = $this->node( $statement->object(), $files );

				if ( null === $object ) {
					$this->notes['skipped'][] = (string) $post['guid'] . ' ' . $statement->predicate() . ' ' . $statement->object()->key();

					continue;
				}

				$qualifiers = array();

				foreach ( $about[ $statement->id() ] ?? array() as $predicate => $found ) {
					foreach ( $found as $qualifier ) {
						$value = $this->node( $qualifier->object(), $files );

						if ( null !== $value ) {
							$qualifiers[] = array(
								'predicate' => (string) $predicate,
								'object'    => $value,
							);
						}
					}
				}

				$out[] = array(
					'subject'    => (string) $post['guid'],
					'predicate'  => (string) $statement->predicate(),
					'object'     => $object,
					'qualifiers' => $qualifiers,
				);
			}
		}

		return $out;
	}

	/**
	 * Whether a predicate is exported.
	 *
	 * @param string $predicate Predicate.
	 * @return bool
	 */
	private function allowed( $predicate ) {
		$prefixes = apply_filters( 'books_transfer_predicates', array( 'books/', 'triples/' ) );

		foreach ( is_array( $prefixes ) ? $prefixes : array() as $prefix ) {
			if ( 0 === strpos( $predicate, (string) $prefix ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The description of the object of a statement, or null when it cannot be named without an id of this site.
	 *
	 * @param mixed                            $node  The object (an entity or a literal).
	 * @param array<int, array<string, mixed>> $files The attachments found so far.
	 * @return array<string, string>|null
	 */
	private function node( $node, array &$files ) {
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

	/**
	 * The projects that have the section as their root and their profiles, as posts.
	 *
	 * @param int $root The section.
	 * @return int[]
	 */
	private function project_posts( $root ) {
		$statements = ( $this->statements )();
		$out        = array();

		foreach ( $statements->subjects_of( Ref::post( $root ), 'books/root' ) as $statement ) {
			$project = (int) $statement->subject()->id();

			if ( null === $this->site->read( $project ) ) {
				continue;
			}

			$out[] = $project;

			foreach ( $statements->objects_of( Ref::post( $project ), 'books/profile' ) as $link ) {
				if ( null !== $this->site->read( (int) $link->object()->id() ) ) {
					$out[] = (int) $link->object()->id();
				}
			}
		}

		return $out;
	}

	/**
	 * The projects that have the section as their root, and their profile: references (guid and title), nothing is exported of them here.
	 *
	 * @param int $root The section.
	 * @return array<int, array<string, mixed>>
	 */
	private function projects( $root ) {
		$statements = ( $this->statements )();
		$out        = array();

		foreach ( $statements->subjects_of( Ref::post( $root ), 'books/root' ) as $statement ) {
			$project = $this->site->read( (int) $statement->subject()->id() );

			if ( null === $project ) {
				continue;
			}

			$profile = null;

			foreach ( $statements->objects_of( Ref::post( (int) $project['id'] ), 'books/profile' ) as $link ) {
				$found = $this->site->read( (int) $link->object()->id() );

				if ( null !== $found ) {
					$profile = array(
						'guid'  => (string) $found['guid'],
						'title' => (string) $found['title'],
					);
				}
			}

			$out[] = array(
				'guid'    => (string) $project['guid'],
				'title'   => (string) $project['title'],
				'profile' => $profile,
			);
		}

		return $out;
	}
}
