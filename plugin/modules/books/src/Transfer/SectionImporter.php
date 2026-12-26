<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Reads a section document into a site.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

use Otherguise\Triples\Entity\Literal;
use Otherguise\Triples\Entity\Ref;

defined( 'ABSPATH' ) || exit;

/**
 * The import of a section (slice 236b), and its dry run (`check`, `import --dry-run`: the same walk without any write).
 *
 * - A post is tied to the post of this site that has the same guid (`TransferSite::find`); there is none: it is created (status of the file, or `--status`);
 *   there is one: its content is replaced (the site keeps the old one as a revision) and **its status stays**. A target post that was modified after the
 *   `synced_at` of the file is reported (it is not a reason to stop).
 * - Every id is remapped by guid: the parents, the thumbnails, the attachment ids inside the blocks and the objects of the relations. The attachments are
 *   references: one that this site does not have is reported and its id is left as it is.
 * - The posts are written parents first. Running it twice changes nothing the second time (the posts are the same, the relations are found again).
 * - The import uid is the uid of the file: `unimport` finds what a file created.
 */
final class SectionImporter {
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
	 * Builds the importer.
	 *
	 * @param callable     $statements Gives the `Statements` service.
	 * @param TransferSite $site       The site.
	 */
	public function __construct( $statements, TransferSite $site ) {
		$this->statements = $statements;
		$this->site       = $site;
	}

	/**
	 * What is wrong with a document, or '' when it can be read.
	 *
	 * @param mixed $document The decoded file.
	 * @return string
	 */
	public static function problem( $document ) {
		if ( ! is_array( $document ) || SectionExporter::FORMAT !== ( $document['format'] ?? '' ) ) {
			return 'This is not a section file (format "' . SectionExporter::FORMAT . '").';
		}

		if ( SectionExporter::VERSION !== ( $document['version'] ?? 0 ) ) {
			return 'This file has the version ' . (string) ( $document['version'] ?? '?' ) . ' of the format; this plugin reads the version ' . SectionExporter::VERSION . '.';
		}

		if ( ! is_array( $document['posts'] ?? null ) || array() === $document['posts'] || '' === (string) ( $document['uid'] ?? '' ) ) {
			return 'The file holds no post or no uid.';
		}

		foreach ( $document['posts'] as $post ) {
			if ( ! is_array( $post ) || '' === (string) ( $post['guid'] ?? '' ) ) {
				return 'A post of the file has no guid.';
			}
		}

		return '';
	}

	/**
	 * Reads the document: writes it, or only says what it would write.
	 *
	 * @param array<string, mixed> $document The decoded file.
	 * @param bool                 $dry      Write nothing.
	 * @param string               $status   Status of the posts that are created ('' for the status of the file).
	 * @param array<string, mixed> $options  `allow_missing_media`: go on although a file of the file is nowhere on this site.
	 * @return array<string, mixed> The report. `ok` is false (and `error` says why) when the import is refused: nothing was written then.
	 */
	public function run( array $document, $dry, $status = '', array $options = array() ) {
		$report = array(
			'ok'                  => true,
			'dry_run'             => (bool) $dry,
			'uid'                 => (string) $document['uid'],
			'created'             => array(),
			'updated'             => array(),
			'same'                => array(),
			'diverged'            => array(),
			'terms_created'       => array(),
			'missing_attachments' => array(),
			'missing_parents'     => array(),
			'unmapped_ids'        => array(),
			'relations'           => 0,
			'skipped_relations'   => array(),
			'failed_relations'    => array(),
			'absolute'            => array(),
			'missing_projects'    => array(),
			'registered'          => array(),
			'conflicts'           => array(),
			'renamed'             => array(),
		);

		if ( empty( $document['with_projects'] ) ) {
			foreach ( (array) ( $document['references']['projects'] ?? array() ) as $project ) {
				if ( 0 === $this->site->find( (string) ( $project['guid'] ?? '' ) ) ) {
					$report['missing_projects'][] = (string) ( $project['title'] ?? $project['guid'] ?? '' );
				}
			}
		}

		$addresses = array_merge( $this->site->addresses(), array() );
		$ids       = array();
		$made      = 0;

		$this->conflicts( $document['posts'], $report );

		$files = $this->files( (array) ( $document['attachments'] ?? array() ), $dry, $report );

		if ( array() !== $report['conflicts'] ) {
			return $this->refused( $report, 'The file and this site contradict each other on ' . count( $report['conflicts'] ) . ' post(s): nothing was written.' );
		}

		if ( array() !== $report['missing_attachments'] && empty( $options['allow_missing_media'] ) ) {
			return $this->refused( $report, count( $report['missing_attachments'] ) . ' file(s) of the file are nowhere on this site: the PDF would not be the same. Nothing was written (--allow-missing-media goes on anyway).' );
		}

		foreach ( $this->ordered( $document['posts'] ) as $post ) {
			$guid   = (string) $post['guid'];
			$target = $this->site->find( $guid );
			$fields = $this->fields( $post, $target, $ids, $files, $addresses, $status, $dry, $report );

			if ( $target > 0 ) {
				$state = $this->same( $this->site->read( $target ), $fields ) ? 'same' : 'updated';

				if ( 'updated' === $state && '' !== (string) ( $document['synced_at'] ?? '' ) && (string) ( $this->site->read( $target )['modified_gmt'] ?? '' ) > (string) $document['synced_at'] ) {
					$report['diverged'][] = $guid;
				}

				$report[ $state ][] = $guid;
			} else {
				$report['created'][] = $guid;
			}

			if ( $dry || ( $target > 0 && 'same' === $state ) ) {
				$ids[ $guid ] = $target > 0 ? $target : -( ++$made );

				continue;
			}

			if ( 0 === $target ) {
				$fields['import_uid'] = (string) $document['uid'];
			}

			$written = $this->site->write( $target, $fields );

			if ( $written <= 0 ) {
				$report['ok']      = false;
				$report['error']   = 'The post ' . $guid . ' could not be written.';
				$report['created'] = array_values( array_diff( $report['created'], array( $guid ) ) );

				return $report;
			}

			$ids[ $guid ] = $written;
		}

		$this->relations( (array) ( $document['relations'] ?? array() ), $ids, $files, $dry, $report );

		return $report;
	}

	/**
	 * Takes out of the site (to the trash) what an import created.
	 *
	 * @param string $uid The uid of the import (the uid of its file).
	 * @param bool   $dry Take nothing out.
	 * @return array{ok:bool, uid:string, posts:array<int,string>}
	 */
	public function undo( $uid, $dry ) {
		$posts = array();

		foreach ( $this->site->created_by( $uid ) as $id ) {
			$post = $this->site->read( (int) $id );

			if ( null === $post || 'trash' === $post['status'] ) {
				continue;
			}

			if ( $dry || $this->site->discard( (int) $id ) ) {
				$posts[ (int) $id ] = (string) $post['title'];
			}
		}

		return array(
			'ok'    => true,
			'uid'   => (string) $uid,
			'posts' => $posts,
		);
	}

	/**
	 * Marks the report as a refusal.
	 *
	 * @param array<string, mixed> $report  The report.
	 * @param string               $message Why.
	 * @return array<string, mixed>
	 */
	private function refused( array $report, $message ) {
		$report['ok']    = false;
		$report['error'] = $message;

		return $report;
	}

	/**
	 * What a post of the file contradicts on this site, before anything is written. The guid says which post is meant; the slug and the id of the source are the checks:
	 * a guid this site does not know whose slug another post holds, or a guid that finds a post while another post holds the slug, is a **doubt**, and a doubt stops the import.
	 * A post that the guid finds under another slug is only reported (`renamed`).
	 *
	 * @param array<int, array<string, mixed>> $posts  The posts of the file.
	 * @param array<string, mixed>             $report The report.
	 * @return void
	 */
	private function conflicts( array $posts, array &$report ) {
		foreach ( $posts as $post ) {
			$guid   = (string) $post['guid'];
			$slug   = (string) ( $post['slug'] ?? '' );
			$found  = $this->site->find( $guid );
			$parent = null === ( $post['parent'] ?? null ) ? 0 : $this->site->find( (string) $post['parent'] );
			$holder = '' === $slug ? 0 : $this->site->find_slug( (string) $post['type'], $slug, $parent );

			if ( $found > 0 && $holder > 0 && $holder !== $found ) {
				$report['conflicts'][] = $guid . ' (' . $slug . '): the guid is the post ' . $found . ' but the slug is held by the post ' . $holder;
			} elseif ( 0 === $found && $holder > 0 ) {
				$report['conflicts'][] = $guid . ' (' . $slug . '): the guid is unknown here but the slug is held by the post ' . $holder . ' (the file says id ' . (int) ( $post['source_id'] ?? 0 ) . ')';
			} elseif ( $found > 0 && '' !== $slug && (string) ( $this->site->read( $found )['slug'] ?? '' ) !== $slug ) {
				$report['renamed'][] = $guid . ' ' . (string) $this->site->read( $found )['slug'] . ' -> ' . $slug;
			}
		}
	}

	/**
	 * The attachments of the file, as `source id => target id` and `guid => target id` (0 when this site has none). A file is looked for by its path under the uploads first
	 * (a guid holds the address of a site); a file that is on the disk but not in the library is registered (a dry run only says it would be); a file that is nowhere is missing.
	 *
	 * @param array<int, mixed>    $attachments The attachments of the file.
	 * @param bool                 $dry         Register nothing.
	 * @param array<string, mixed> $report      The report.
	 * @return array{by_id:array<int,int>, by_guid:array<string,int>}
	 */
	private function files( array $attachments, $dry, array &$report ) {
		$found = array(
			'by_id'   => array(),
			'by_guid' => array(),
		);

		foreach ( $attachments as $file ) {
			$path = (string) ( $file['file'] ?? '' );
			$id   = $this->site->find_attachment( (string) ( $file['guid'] ?? '' ), $path );

			if ( 0 === $id && '' !== $path && $this->site->has_file( $path ) ) {
				$id = $dry ? -1 : $this->site->register_attachment( $path, (array) $file );

				if ( 0 !== $id ) {
					$report['registered'][] = $path;
				}
			}

			$found['by_id'][ (int) ( $file['source_id'] ?? 0 ) ]  = max( 0, $id );
			$found['by_guid'][ (string) ( $file['guid'] ?? '' ) ] = max( 0, $id );

			if ( 0 === $id ) {
				$report['missing_attachments'][] = '' !== $path ? $path : (string) ( $file['guid'] ?? '' );
			}
		}

		return $found;
	}

	/**
	 * The posts, parents first (a parent that is not in the file does not count).
	 *
	 * @param array<int, array<string, mixed>> $posts The posts of the file.
	 * @return array<int, array<string, mixed>>
	 */
	private function ordered( array $posts ) {
		$by_guid = array();

		foreach ( $posts as $post ) {
			$by_guid[ (string) $post['guid'] ] = $post;
		}

		$out  = array();
		$done = array();
		$walk = function ( $guid, $depth ) use ( &$walk, &$out, &$done, $by_guid ) {
			if ( isset( $done[ $guid ] ) || ! isset( $by_guid[ $guid ] ) || $depth > count( $by_guid ) ) {
				return;
			}

			$parent = (string) ( $by_guid[ $guid ]['parent'] ?? '' );

			if ( '' !== $parent ) {
				$walk( $parent, $depth + 1 );
			}

			if ( ! isset( $done[ $guid ] ) ) {
				$done[ $guid ] = true;
				$out[]         = $by_guid[ $guid ];
			}
		};

		foreach ( array_keys( $by_guid ) as $guid ) {
			$walk( $guid, 0 );
		}

		return $out;
	}

	/**
	 * The fields to write for a post of the file.
	 *
	 * @param array<string, mixed>                                   $post      The post of the file.
	 * @param int                                                    $target    The post of this site (0 when it is new).
	 * @param array<string, int>                                     $ids       The posts met so far (guid => id).
	 * @param array{by_id:array<int,int>, by_guid:array<string,int>} $files     The attachments.
	 * @param array<string, string>                                  $addresses The addresses of this site.
	 * @param string                                                 $status    Status wanted for a new post.
	 * @param bool                                                   $dry       Nothing is written.
	 * @param array<string, mixed>                                   $report    The report.
	 * @return array<string, mixed>
	 */
	private function fields( array $post, $target, array $ids, array $files, array $addresses, $status, $dry, array &$report ) {
		$guid   = (string) $post['guid'];
		$map    = static function ( $id ) use ( $files ) {
			return (int) ( $files['by_id'][ (int) $id ] ?? 0 );
		};
		$text   = array();
		$parent = 0;

		foreach ( array( 'content', 'excerpt' ) as $field ) {
			$decoded = Placeholders::decode( (string) $post[ $field ], $addresses );

			foreach ( BlockIds::ids( $decoded ) as $id ) {
				if ( ! isset( $files['by_id'][ $id ] ) ) {
					$report['unmapped_ids'][] = $guid . ' ' . $id;
				}
			}

			$text[ $field ] = BlockIds::remap( $decoded, $map );

			if ( Placeholders::holds( (string) $post[ $field ], $addresses ) ) {
				$report['absolute'][] = $guid . ' ' . $field;
			}
		}

		if ( null !== ( $post['parent'] ?? null ) ) {
			$parent = (int) ( $ids[ (string) $post['parent'] ] ?? $this->site->find( (string) $post['parent'] ) );

			if ( 0 === $parent ) {
				$report['missing_parents'][] = $guid;
			}
		}

		$meta = array();

		foreach ( (array) ( $post['meta'] ?? array() ) as $key => $value ) {
			$meta[ (string) $key ] = Placeholders::decode( (string) $value, $addresses );
		}

		$thumbnail = null === ( $post['thumbnail'] ?? null ) ? 0 : (int) ( $files['by_guid'][ (string) $post['thumbnail'] ] ?? 0 );

		return array(
			'guid'       => $guid,
			'type'       => (string) $post['type'],
			'status'     => $target > 0 ? (string) $this->site->read( $target )['status'] : ( '' !== $status ? $status : (string) $post['status'] ),
			'slug'       => (string) $post['slug'],
			'title'      => (string) $post['title'],
			'content'    => $text['content'],
			'excerpt'    => $text['excerpt'],
			'date'       => (string) $post['date'],
			'date_gmt'   => (string) $post['date_gmt'],
			'parent'     => max( 0, $parent ),
			'menu_order' => (int) ( $post['menu_order'] ?? 0 ),
			'meta'       => $meta,
			'thumbnail'  => $thumbnail,
			'terms'      => (array) ( $post['terms'] ?? array() ),
			'term_ids'   => $this->terms( (array) ( $post['terms'] ?? array() ), $dry, $report ),
		);
	}

	/**
	 * The terms of a post, found or made (taxonomy => ids). A dry run makes nothing and only counts.
	 *
	 * @param array<string, array<string, string>> $terms  Taxonomy => slug => name.
	 * @param bool                                 $dry    Nothing is made.
	 * @param array<string, mixed>                 $report The report.
	 * @return array<string, int[]>
	 */
	private function terms( array $terms, $dry, array &$report ) {
		$ids = array();

		foreach ( $terms as $taxonomy => $list ) {
			foreach ( (array) $list as $slug => $name ) {
				$id = $this->site->term( (string) $taxonomy, (string) $slug, false );

				if ( 0 === $id ) {
					$report['terms_created'][ $taxonomy . '/' . $slug ] = $taxonomy . '/' . $slug;

					$id = $dry ? 0 : $this->site->term( (string) $taxonomy, (string) $slug, true, (string) $name );
				}

				if ( $id > 0 ) {
					$ids[ (string) $taxonomy ][] = $id;
				}
			}
		}

		$report['terms_created'] = array_values( $report['terms_created'] );

		return $ids;
	}

	/**
	 * Whether a post of this site already is what the file says (the status is not compared).
	 *
	 * @param array<string, mixed>|null $now    The post of this site.
	 * @param array<string, mixed>      $fields The fields to write.
	 * @return bool
	 */
	private function same( $now, array $fields ) {
		if ( null === $now ) {
			return false;
		}

		foreach ( array( 'type', 'slug', 'title', 'content', 'excerpt', 'date', 'date_gmt', 'parent', 'menu_order', 'thumbnail' ) as $key ) {
			if ( (string) $now[ $key ] !== (string) $fields[ $key ] ) {
				return false;
			}
		}

		$meta = (array) $now['meta'];

		ksort( $meta );
		ksort( $fields['meta'] );

		$wanted = array();

		foreach ( $fields['terms'] as $taxonomy => $list ) {
			$wanted[ $taxonomy ] = array_map( 'strval', array_keys( (array) $list ) );
			sort( $wanted[ $taxonomy ] );
		}

		$have = array();

		foreach ( (array) $now['terms'] as $taxonomy => $list ) {
			$have[ $taxonomy ] = array_map( 'strval', array_keys( (array) $list ) );
			sort( $have[ $taxonomy ] );
		}

		ksort( $wanted );
		ksort( $have );

		return $meta === $fields['meta'] && $have === $wanted;
	}

	/**
	 * Writes the relations (a dry run only checks that both ends are found).
	 *
	 * @param array<int, array<string, mixed>>                       $relations The relations of the file.
	 * @param array<string, int>                                     $ids       The posts of the file (guid => id).
	 * @param array{by_id:array<int,int>, by_guid:array<string,int>} $files     The attachments.
	 * @param bool                                                   $dry       Nothing is written.
	 * @param array<string, mixed>                                   $report    The report.
	 * @return void
	 */
	private function relations( array $relations, array $ids, array $files, $dry, array &$report ) {
		$statements = ( $this->statements )();

		foreach ( $relations as $relation ) {
			$label   = (string) ( $relation['subject'] ?? '' ) . ' ' . (string) ( $relation['predicate'] ?? '' );
			$subject = (int) ( $ids[ (string) ( $relation['subject'] ?? '' ) ] ?? 0 );
			$object  = $this->node( (array) ( $relation['object'] ?? array() ), $ids, $files, $dry );

			if ( 0 === $subject || null === $object ) {
				$report['skipped_relations'][] = $label;

				continue;
			}

			++$report['relations'];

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
	}

	/**
	 * The object of a relation on this site, or null when this site has not got what it names.
	 *
	 * @param array<string, mixed>                                   $node  The object, as the file describes it.
	 * @param array<string, int>                                     $ids   The posts of the file (guid => id).
	 * @param array{by_id:array<int,int>, by_guid:array<string,int>} $files The attachments.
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

		if ( 'post' === $type ) {
			$id = (int) ( $ids[ (string) ( $node['guid'] ?? '' ) ] ?? $this->site->find( (string) ( $node['guid'] ?? '' ) ) );

			return 0 === $id ? null : Ref::post( $id );
		}

		if ( 'attachment' === $type ) {
			$id = (int) ( $files['by_guid'][ (string) ( $node['guid'] ?? '' ) ] ?? 0 );

			return $id > 0 ? Ref::attachment( $id ) : null;
		}

		if ( 'term' === $type ) {
			$id = $this->site->term( (string) ( $node['taxonomy'] ?? '' ), (string) ( $node['slug'] ?? '' ), ! $dry );

			return $id > 0 || $dry ? Ref::term( max( 1, $id ) ) : null;
		}

		return null;
	}
}
