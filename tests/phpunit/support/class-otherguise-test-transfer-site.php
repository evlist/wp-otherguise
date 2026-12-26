<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * A stand-in for a site, for the transfer of a section.
 *
 * @package Otherguise
 */

use Otherguise\Books\Transfer\TransferSite;

/**
 * Posts, attachments and terms kept in arrays (slice 236). The revisions are kept too, so that a test can see what an update kept.
 */
final class Otherguise_Test_Transfer_Site implements TransferSite {
	/**
	 * The posts, by id (the arrays of `TransferSite::read()`).
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $posts = array();

	/**
	 * The attachments, by id: guid, file, mime, title.
	 *
	 * @var array<int, array<string, string>>
	 */
	public $attachments = array();

	/**
	 * The terms, by id: taxonomy, slug, name.
	 *
	 * @var array<int, array<string, string>>
	 */
	public $terms = array();

	/**
	 * The terms of the posts, by post: taxonomy => term ids.
	 *
	 * @var array<int, array<string, int[]>>
	 */
	public $post_terms = array();

	/**
	 * The guid that a former import tied to a post: post => guid.
	 *
	 * @var array<int, string>
	 */
	public $source_guid = array();

	/**
	 * The import that made a post: post => uid.
	 *
	 * @var array<int, string>
	 */
	public $import_uid = array();

	/**
	 * The old contents kept at an update: post => list of contents.
	 *
	 * @var array<int, string[]>
	 */
	public $revisions = array();

	/**
	 * The posts in the trash.
	 *
	 * @var int[]
	 */
	public $trashed = array();

	/**
	 * The addresses of the site.
	 *
	 * @var array<string, string>
	 */
	public $addresses = array(
		'site'    => 'https://testing.example',
		'uploads' => 'https://testing.example/wp-content/uploads',
	);

	/**
	 * The last synchronisation.
	 *
	 * @var string
	 */
	public $synced_at = '';

	/**
	 * The next id.
	 *
	 * @var int
	 */
	public $next = 1000;

	/**
	 * The files that exist under the uploads of this site.
	 *
	 * @var string[]
	 */
	public $files = array();

	/**
	 * Whether a media plugin registers a file that is on the disk.
	 *
	 * @var bool
	 */
	public $register = true;

	/**
	 * Adds a post.
	 *
	 * @param int                  $id     Id.
	 * @param array<string, mixed> $fields What differs from the defaults.
	 * @return void
	 */
	public function add( $id, array $fields = array() ) {
		$this->posts[ $id ] = array_merge(
			array(
				'id'           => $id,
				'guid'         => 'https://testing.example/?p=' . $id,
				'type'         => 'post',
				'status'       => 'draft',
				'slug'         => 'post-' . $id,
				'title'        => 'Post ' . $id,
				'content'      => '<p>Content ' . $id . '</p>',
				'excerpt'      => '',
				'date'         => '2026-05-01 10:00:00',
				'date_gmt'     => '2026-05-01 08:00:00',
				'modified_gmt' => '2026-06-01 08:00:00',
				'parent'       => 0,
				'menu_order'   => 0,
				'meta'         => array(),
				'meta_left'    => array(),
				'terms'        => array(),
				'thumbnail'    => 0,
			),
			$fields
		);
	}

	/**
	 * Reads a post.
	 *
	 * @param int $id Post.
	 * @return array<string, mixed>|null
	 */
	public function read( $id ) {
		if ( ! isset( $this->posts[ (int) $id ] ) ) {
			return null;
		}

		$post  = $this->posts[ (int) $id ];
		$terms = array();

		foreach ( $this->post_terms[ (int) $id ] ?? array() as $taxonomy => $ids ) {
			foreach ( $ids as $term ) {
				$terms[ $taxonomy ][ $this->terms[ $term ]['slug'] ] = $this->terms[ $term ]['name'];
			}
		}

		$post['terms'] = array_merge( $post['terms'], $terms );

		return $post;
	}

	/**
	 * The post that a reference means: an id or a slug.
	 *
	 * @param string $reference Id or slug.
	 * @return int
	 */
	public function resolve( $reference ) {
		if ( ctype_digit( (string) $reference ) ) {
			return isset( $this->posts[ (int) $reference ] ) ? (int) $reference : 0;
		}

		foreach ( $this->posts as $id => $post ) {
			if ( $post['slug'] === $reference ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * The post of a guid.
	 *
	 * @param string $guid Guid of the source.
	 * @return int
	 */
	public function find( $guid ) {
		foreach ( $this->source_guid as $id => $tied ) {
			if ( $tied === $guid && isset( $this->posts[ $id ] ) && ! in_array( $id, $this->trashed, true ) ) {
				return (int) $id;
			}
		}

		foreach ( $this->posts as $id => $post ) {
			if ( $post['guid'] === $guid && ! in_array( $id, $this->trashed, true ) ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Describes an attachment.
	 *
	 * @param int $id Attachment.
	 * @return array<string, string>|null
	 */
	public function attachment( $id ) {
		return $this->attachments[ (int) $id ] ?? null;
	}

	/**
	 * The attachment of a guid or a file.
	 *
	 * @param string $guid Guid.
	 * @param string $file File.
	 * @return int
	 */
	public function find_attachment( $guid, $file ) {
		foreach ( $this->attachments as $id => $info ) {
			if ( '' !== $file && $info['file'] === $file ) {
				return (int) $id;
			}
		}

		foreach ( $this->attachments as $id => $info ) {
			if ( '' !== $guid && $info['guid'] === $guid ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * The post of a slug.
	 *
	 * @param string $type   Type.
	 * @param string $slug   Slug.
	 * @param int    $parent Parent.
	 * @return int
	 */
	public function find_slug( $type, $slug, $parent ) {
		foreach ( $this->posts as $id => $post ) {
			if ( $post['type'] === $type && $post['slug'] === $slug && (int) $post['parent'] === (int) $parent && ! in_array( $id, $this->trashed, true ) ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Whether a file exists on the disk (the files of the test).
	 *
	 * @param string $file File.
	 * @return bool
	 */
	public function has_file( $file ) {
		return in_array( $file, $this->files, true );
	}

	/**
	 * Registers a file that is on the disk.
	 *
	 * @param string               $file   File.
	 * @param array<string, mixed> $fields Fields.
	 * @return int
	 */
	public function register_attachment( $file, array $fields ) {
		if ( ! $this->register || ! $this->has_file( $file ) ) {
			return 0;
		}

		$id                       = ++$this->next;
		$this->attachments[ $id ] = array_merge(
			array(
				'guid' => 'https://prod.example/wp-content/uploads/' . $file,
				'file' => $file,
				'mime' => 'image/jpeg',
			),
			$fields
		);

		return $id;
	}

	/**
	 * Describes a term.
	 *
	 * @param int $id Term.
	 * @return array{taxonomy:string, slug:string}|null
	 */
	public function term_info( $id ) {
		return isset( $this->terms[ (int) $id ] ) ? array(
			'taxonomy' => $this->terms[ (int) $id ]['taxonomy'],
			'slug'     => $this->terms[ (int) $id ]['slug'],
		) : null;
	}

	/**
	 * The term of a slug, made when asked.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @param bool   $create   Make it.
	 * @param string $name     Name.
	 * @return int
	 */
	public function term( $taxonomy, $slug, $create, $name = '' ) {
		foreach ( $this->terms as $id => $term ) {
			if ( $term['taxonomy'] === $taxonomy && $term['slug'] === $slug ) {
				return (int) $id;
			}
		}

		if ( ! $create ) {
			return 0;
		}

		$id                 = ++$this->next;
		$this->terms[ $id ] = array(
			'taxonomy' => $taxonomy,
			'slug'     => $slug,
			'name'     => '' !== $name ? $name : $slug,
		);

		return $id;
	}

	/**
	 * Creates or updates a post.
	 *
	 * @param int                  $id     Post, 0 to create.
	 * @param array<string, mixed> $fields Fields.
	 * @return int
	 */
	public function write( $id, array $fields ) {
		if ( $id > 0 ) {
			if ( $this->posts[ $id ]['content'] !== $fields['content'] ) {
				$this->revisions[ $id ][] = $this->posts[ $id ]['content'];
			}
		} else {
			$id = ++$this->next;
			$this->add( $id, array( 'guid' => $fields['guid'] ) );

			if ( ! empty( $fields['import_uid'] ) ) {
				$this->import_uid[ $id ] = $fields['import_uid'];
			}
		}

		foreach ( array( 'type', 'status', 'slug', 'title', 'content', 'excerpt', 'date', 'date_gmt', 'parent', 'menu_order', 'thumbnail' ) as $key ) {
			$this->posts[ $id ][ $key ] = $fields[ $key ];
		}

		$this->posts[ $id ]['meta']         = $fields['meta'];
		$this->posts[ $id ]['modified_gmt'] = '2026-12-20 12:00:00';
		$this->post_terms[ $id ]            = $fields['term_ids'];
		$this->source_guid[ $id ]           = $fields['guid'];

		return $id;
	}

	/**
	 * The posts that an import made.
	 *
	 * @param string $uid Uid.
	 * @return int[]
	 */
	public function created_by( $uid ) {
		return array_values( array_diff( array_keys( array_filter( $this->import_uid, static fn( $mine ) => $mine === $uid ) ), $this->trashed ) );
	}

	/**
	 * Takes a post out.
	 *
	 * @param int $id Post.
	 * @return bool
	 */
	public function discard( $id ) {
		$this->trashed[] = (int) $id;

		return true;
	}

	/**
	 * The addresses.
	 *
	 * @return array<string, string>
	 */
	public function addresses() {
		return $this->addresses;
	}

	/**
	 * The last synchronisation.
	 *
	 * @return string
	 */
	public function synced_at() {
		return $this->synced_at;
	}

	/**
	 * The label.
	 *
	 * @return string
	 */
	public function label() {
		return 'Testing';
	}
}
