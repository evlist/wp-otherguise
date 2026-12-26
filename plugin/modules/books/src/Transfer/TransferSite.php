<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * What the transfer of a section needs from a site.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * The site, seen by the transfer of a section (slice 236): the posts, their meta and their terms, the attachments and the addresses. WordPress implements it
 * (`WordPressTransferSite`); the tests use a stand-in, so that the transfer is tried without a site.
 *
 * A post is described by an array: `id`, `guid`, `type`, `status`, `slug`, `title`, `content`, `excerpt`, `date`, `date_gmt`, `modified_gmt`, `parent` (an id), `menu_order`,
 * `meta` (key => string, only the allowed keys), `meta_left` (the other keys, for the report), `terms` (taxonomy => slug => name) and `thumbnail` (an attachment id, 0 for none).
 */
interface TransferSite {
	/**
	 * Reads a post, or null when there is none.
	 *
	 * @param int $id Post.
	 * @return array<string, mixed>|null
	 */
	public function read( $id );

	/**
	 * The post that a person means: an id, or else a slug (of a post or a page). 0 for none.
	 *
	 * @param string $reference An id or a slug.
	 * @return int
	 */
	public function resolve( $reference );

	/**
	 * The post of this site that stands for a guid: the one that a former import tied to it, then the one that has this guid. 0 for none.
	 *
	 * @param string $guid Guid of the source.
	 * @return int
	 */
	public function find( $guid );

	/**
	 * Describes an attachment: `guid`, `file` (relative to the uploads), `mime`, `title`, `caption`, `alt`, `date`; null when it is not one.
	 *
	 * @param int $id Attachment.
	 * @return array<string, string>|null
	 */
	public function attachment( $id );

	/**
	 * The attachment of this site that stands for a file (relative to the uploads: the first thing looked at, a guid holds the address of a site), or else for a guid. 0 for none.
	 *
	 * @param string $guid Guid of the source.
	 * @param string $file File, relative to the uploads.
	 * @return int
	 */
	public function find_attachment( $guid, $file );

	/**
	 * The post of a type that has a slug (and the same parent), whatever its guid. 0 for none.
	 *
	 * @param string $type   Post type.
	 * @param string $slug   Slug.
	 * @param int    $parent Parent (0 for none).
	 * @return int
	 */
	public function find_slug( $type, $slug, $parent );

	/**
	 * Whether a file exists under the uploads directory (a path relative to it).
	 *
	 * @param string $file File.
	 * @return bool
	 */
	public function has_file( $file );

	/**
	 * Registers a file that exists in the uploads directory but not in the library (through the filter `books_transfer_register_attachment`, which a media plugin answers) and gives it
	 * the title, caption, alternative text and date of the file. 0 when nothing registers it.
	 *
	 * @param string               $file   File, relative to the uploads.
	 * @param array<string, mixed> $fields `title`, `caption`, `alt`, `date`.
	 * @return int
	 */
	public function register_attachment( $file, array $fields );

	/**
	 * Describes a term: `taxonomy` and `slug`; null when there is none.
	 *
	 * @param int $id Term.
	 * @return array{taxonomy:string, slug:string}|null
	 */
	public function term_info( $id );

	/**
	 * The term of a taxonomy with a slug: 0 for none, or it is made when asked.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @param bool   $create   Make it when it does not exist.
	 * @param string $name     Its name, when it is made (the slug by default).
	 * @return int
	 */
	public function term( $taxonomy, $slug, $create, $name = '' );

	/**
	 * Creates or updates a post. The previous content of an existing post is kept as a revision first. Returns the id, 0 when it failed.
	 *
	 * @param int                  $id     Post to update, 0 to create.
	 * @param array<string, mixed> $fields The fields of the post (`read()`, ids already those of this site), and `import_uid` when it is created by an import.
	 * @return int
	 */
	public function write( $id, array $fields );

	/**
	 * The posts that an import created (its uid).
	 *
	 * @param string $uid Uid of the import.
	 * @return int[]
	 */
	public function created_by( $uid );

	/**
	 * Takes a post out (to the trash).
	 *
	 * @param int $id Post.
	 * @return bool
	 */
	public function discard( $id );

	/**
	 * The addresses that the file never holds: placeholder name => address of this site (`site`, `uploads`).
	 *
	 * @return array<string, string>
	 */
	public function addresses();

	/**
	 * The moment of the last synchronisation of this site with its source (`otherguise_site_synced_at`), '' for none.
	 *
	 * @return string
	 */
	public function synced_at();

	/**
	 * A label of the site (its name), for the file.
	 *
	 * @return string
	 */
	public function label();
}
