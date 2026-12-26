<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The transfer of a section, on WordPress.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * The site of the transfer of a section on WordPress (slice 236). It was never tried on a real site: the revisions, the guid given at the creation and the
 * terms are the points to watch on the first rehearsal.
 */
final class WordPressTransferSite implements TransferSite {
	public const SOURCE_GUID = '_otherguise_source_guid';
	/**
	 * The filter of Media Helper that registers a file of the uploads (a hook of another plugin, so it is not ours to prefix).
	 */
	public const MEDIA_HELPER_FILTER = 'wp_media_helper_register_file';

	public const IMPORT_UID  = '_otherguise_import_uid';

	/**
	 * The attachments by file, loaded once (slice 237h).
	 *
	 * @var LookupCache|null
	 */
	private $file_table = null;

	/**
	 * The attachments by guid, loaded once.
	 *
	 * @var LookupCache|null
	 */
	private $guid_table = null;

	/**
	 * The posts found by guid (only the ones that were found: a post may be created later).
	 *
	 * @var array<string, int>
	 */
	private $found = array();

	/**
	 * The meta that a post is given and that are never moved.
	 */
	private const INTERNAL = array( '_thumbnail_id', '_edit_lock', '_edit_last', '_wp_old_slug', '_wp_trash_meta_status', '_wp_trash_meta_time', self::SOURCE_GUID, self::IMPORT_UID );

	/**
	 * The meta keys that are moved.
	 *
	 * @return string[]
	 */
	public static function allowed_meta() {
		$keys = apply_filters( 'books_transfer_meta', array( 'books_merge_limit', '_wp_page_template', '_books_project', '_books_profile', 'wp_media_helper_date', 'byline' ) );

		return is_array( $keys ) ? array_values( array_filter( $keys, 'is_string' ) ) : array();
	}

	/**
	 * Reads a post.
	 *
	 * @param int $id Post.
	 * @return array<string, mixed>|null
	 */
	public function read( $id ) {
		$post = get_post( (int) $id );

		if ( ! $post instanceof \WP_Post ) {
			return null;
		}

		$allowed = self::allowed_meta();
		$meta    = array();
		$left    = array();

		foreach ( array_keys( (array) get_post_meta( $post->ID ) ) as $key ) {
			if ( in_array( $key, $allowed, true ) ) {
				$meta[ $key ] = get_post_meta( $post->ID, $key, true );
			} elseif ( ! in_array( $key, self::INTERNAL, true ) ) {
				$left[] = (string) $key;
			}
		}

		$terms = array();

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$found = wp_get_object_terms( $post->ID, $taxonomy );

			foreach ( is_array( $found ) ? $found : array() as $term ) {
				$terms[ $taxonomy ][ (string) $term->slug ] = (string) $term->name;
			}
		}

		return array(
			'id'           => (int) $post->ID,
			'guid'         => (string) $post->guid,
			'type'         => (string) $post->post_type,
			'status'       => (string) $post->post_status,
			'slug'         => (string) $post->post_name,
			'title'        => (string) $post->post_title,
			'content'      => (string) $post->post_content,
			'excerpt'      => (string) $post->post_excerpt,
			'date'         => (string) $post->post_date,
			'date_gmt'     => (string) $post->post_date_gmt,
			'modified_gmt' => (string) $post->post_modified_gmt,
			'parent'       => (int) $post->post_parent,
			'menu_order'   => (int) $post->menu_order,
			'meta'         => $meta,
			'meta_left'    => $left,
			'terms'        => $terms,
			'thumbnail'    => (int) get_post_meta( $post->ID, '_thumbnail_id', true ),
		);
	}

	/**
	 * The post that a person means: an id, or a slug.
	 *
	 * @param string $reference An id or a slug.
	 * @return int
	 */
	public function resolve( $reference ) {
		if ( ctype_digit( (string) $reference ) ) {
			return null === get_post( (int) $reference ) ? 0 : (int) $reference;
		}

		$found = get_posts(
			array(
				'name'        => sanitize_title( (string) $reference ),
				'post_type'   => 'any',
				'post_status' => 'any',
				'fields'      => 'ids',
				'numberposts' => 2,
			)
		);

		return 1 === count( $found ) ? (int) $found[0] : 0;
	}

	/**
	 * The post that stands for a guid.
	 *
	 * @param string $guid Guid of the source.
	 * @return int
	 */
	public function find( $guid ) {
		if ( isset( $this->found[ (string) $guid ] ) ) {
			return $this->found[ (string) $guid ];
		}

		$id = $this->look_for( (string) $guid );

		if ( $id > 0 ) {
			$this->found[ (string) $guid ] = $id;
		}

		return $id;
	}

	/**
	 * Looks for the post that stands for a guid (two queries).
	 *
	 * @param string $guid Guid of the source.
	 * @return int
	 */
	private function look_for( $guid ) {
		$tied = get_posts(
			array(
				'post_type'   => 'any',
				'post_status' => 'any',
				'meta_key'    => self::SOURCE_GUID,
				'meta_value'  => (string) $guid,
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);

		if ( array() !== $tied ) {
			return (int) $tied[0];
		}

		return $this->by_guid( $guid, '-' );
	}

	/**
	 * Describes an attachment.
	 *
	 * @param int $id Attachment.
	 * @return array<string, string>|null
	 */
	public function attachment( $id ) {
		$post = get_post( (int) $id );

		if ( ! $post instanceof \WP_Post || 'attachment' !== $post->post_type ) {
			return null;
		}

		return array(
			'guid'    => (string) $post->guid,
			'file'    => (string) get_post_meta( $post->ID, '_wp_attached_file', true ),
			'mime'    => (string) $post->post_mime_type,
			'title'   => (string) $post->post_title,
			'caption' => (string) $post->post_excerpt,
			'alt'     => (string) get_post_meta( $post->ID, '_wp_attachment_image_alt', true ),
			'date'    => (string) $post->post_date_gmt,
		);
	}

	/**
	 * The attachment that stands for a guid, or else for a file.
	 *
	 * @param string $guid Guid of the source.
	 * @param string $file File, relative to the uploads.
	 * @return int
	 */
	public function find_attachment( $guid, $file ) {
		// One query for every media instead of one per media (slice 237h): the first one found for a file is the newest, as `get_posts()` gave it.
		if ( '' !== (string) $file ) {
			$found = $this->attachments_by_file()->get( (string) $file );

			if ( $found > 0 ) {
				return $found;
			}
		}

		return '' === (string) $guid ? 0 : $this->attachments_by_guid()->get( (string) $guid );
	}

	/**
	 * The attachments by file, loaded once.
	 *
	 * @return LookupCache
	 */
	private function attachments_by_file() {
		if ( null === $this->file_table ) {
			$this->file_table = new LookupCache(
				static function () {
					global $wpdb;

					return $wpdb->get_results( $wpdb->prepare( "SELECT m.meta_value, p.ID FROM {$wpdb->postmeta} m INNER JOIN {$wpdb->posts} p ON p.ID = m.post_id WHERE m.meta_key = %s AND p.post_type = %s ORDER BY p.post_date DESC, p.ID DESC", '_wp_attached_file', 'attachment' ), ARRAY_N );
				}
			);
		}

		return $this->file_table;
	}

	/**
	 * The attachments by guid, loaded once (the lowest id for a guid).
	 *
	 * @return LookupCache
	 */
	private function attachments_by_guid() {
		if ( null === $this->guid_table ) {
			$this->guid_table = new LookupCache(
				static function () {
					global $wpdb;

					return $wpdb->get_results( $wpdb->prepare( "SELECT guid, ID FROM {$wpdb->posts} WHERE post_type = %s ORDER BY ID", 'attachment' ), ARRAY_N );
				}
			);
		}

		return $this->guid_table;
	}

	/**
	 * The tables are dropped when the site changes.
	 *
	 * @return void
	 */
	private function forget() {
		$this->found = array();

		foreach ( array( $this->file_table, $this->guid_table ) as $cache ) {
			if ( null !== $cache ) {
				$cache->forget();
			}
		}
	}

	/**
	 * The post of a type that has a slug and a parent.
	 *
	 * @param string $type   Post type.
	 * @param string $slug   Slug.
	 * @param int    $parent Parent.
	 * @return int
	 */
	public function find_slug( $type, $slug, $parent ) {
		$found = get_posts(
			array(
				'post_type'   => (string) $type,
				'post_status' => 'any',
				'name'        => (string) $slug,
				'fields'      => 'ids',
				'numberposts' => -1,
			)
		);

		foreach ( $found as $id ) {
			$post = get_post( (int) $id );

			if ( $post instanceof \WP_Post && (int) $post->post_parent === (int) $parent ) {
				return (int) $id;
			}
		}

		return 0;
	}

	/**
	 * Whether a file exists under the uploads directory.
	 *
	 * @param string $file File, relative to the uploads.
	 * @return bool
	 */
	public function has_file( $file ) {
		$uploads = wp_upload_dir( null, false );

		if ( '' === (string) $file || false !== strpos( (string) $file, '..' ) || ! empty( $uploads['error'] ) ) {
			return false;
		}

		return is_file( rtrim( (string) $uploads['basedir'], '/' ) . '/' . ltrim( (string) $file, '/' ) );
	}

	/**
	 * Registers a file of the uploads in the library, through the filter that a media plugin answers.
	 *
	 * @param string               $file   File, relative to the uploads.
	 * @param array<string, mixed> $fields `title`, `caption`, `alt`, `date`.
	 * @return int
	 */
	public function register_attachment( $file, array $fields ) {
		$this->forget();

		$id = (int) apply_filters( 'books_transfer_register_attachment', 0, (string) $file );
		$id = $id > 0 ? $id : (int) apply_filters( self::MEDIA_HELPER_FILTER, 0, (string) $file );

		if ( $id <= 0 || 'attachment' !== get_post_type( $id ) ) {
			return 0;
		}

		$update = array( 'ID' => $id );

		foreach ( array(
			'title'   => 'post_title',
			'caption' => 'post_excerpt',
		) as $key => $column ) {
			if ( '' !== (string) ( $fields[ $key ] ?? '' ) ) {
				$update[ $column ] = (string) $fields[ $key ];
			}
		}

		if ( '' !== (string) ( $fields['date'] ?? '' ) ) {
			$update['post_date_gmt'] = (string) $fields['date'];
			$update['post_date']     = get_date_from_gmt( (string) $fields['date'] );
		}

		if ( count( $update ) > 1 ) {
			wp_update_post( wp_slash( $update ) );
		}

		if ( '' !== (string) ( $fields['alt'] ?? '' ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', wp_slash( (string) $fields['alt'] ) );
		}

		return $id;
	}

	/**
	 * Describes a term.
	 *
	 * @param int $id Term.
	 * @return array{taxonomy:string, slug:string}|null
	 */
	public function term_info( $id ) {
		$term = get_term( (int) $id );

		return $term instanceof \WP_Term ? array(
			'taxonomy' => (string) $term->taxonomy,
			'slug'     => (string) $term->slug,
		) : null;
	}

	/**
	 * The term of a taxonomy with a slug.
	 *
	 * @param string $taxonomy Taxonomy.
	 * @param string $slug     Slug.
	 * @param bool   $create   Make it when it does not exist.
	 * @param string $name     Its name when it is made.
	 * @return int
	 */
	public function term( $taxonomy, $slug, $create, $name = '' ) {
		if ( ! taxonomy_exists( (string) $taxonomy ) ) {
			return 0;
		}

		$term = get_term_by( 'slug', (string) $slug, (string) $taxonomy );

		if ( $term instanceof \WP_Term ) {
			return (int) $term->term_id;
		}

		if ( ! $create ) {
			return 0;
		}

		$made = wp_insert_term( '' !== (string) $name ? (string) $name : (string) $slug, (string) $taxonomy, array( 'slug' => (string) $slug ) );

		return is_wp_error( $made ) ? 0 : (int) $made['term_id'];
	}

	/**
	 * Creates or updates a post; the old content of an existing post is kept as a revision first.
	 *
	 * @param int                  $id     Post to update, 0 to create.
	 * @param array<string, mixed> $fields The fields.
	 * @return int
	 */
	public function write( $id, array $fields ) {
		$this->forget();

		// The index is written by the transfer too: a module that reads the posts when they are saved is asked to leave these writes alone (slice 237g).
		do_action( 'books_transfer_writing' );

		try {
			return $this->save( $id, $fields );
		} finally {
			do_action( 'books_transfer_written' );
		}
	}

	/**
	 * Writes a post, its meta, its terms and its featured image.
	 *
	 * @param int                  $id     Post (0 to create).
	 * @param array<string, mixed> $fields The fields.
	 * @return int The id, 0 when it could not be written.
	 */
	private function save( $id, array $fields ) {
		$args = array(
			'post_type'     => (string) $fields['type'],
			'post_status'   => (string) $fields['status'],
			'post_name'     => (string) $fields['slug'],
			'post_title'    => (string) $fields['title'],
			'post_content'  => (string) $fields['content'],
			'post_excerpt'  => (string) $fields['excerpt'],
			'post_date'     => (string) $fields['date'],
			'post_date_gmt' => (string) $fields['date_gmt'],
			// Without it WordPress gives a draft the date of the update, whatever `post_date` says.
			'edit_date'     => true,
			'post_parent'   => (int) $fields['parent'],
			'menu_order'    => (int) $fields['menu_order'],
		);

		// The content is the one of a person who may write what she wants: the filters of the unprivileged are put aside while the post is written.
		$filtered = false !== has_filter( 'content_save_pre', 'wp_filter_post_kses' );

		if ( $filtered ) {
			kses_remove_filters();
		}

		if ( (int) $id > 0 ) {
			wp_save_post_revision( (int) $id );

			$args['ID'] = (int) $id;
			$written    = wp_update_post( wp_slash( $args ), true );
		} else {
			$args['guid'] = (string) $fields['guid'];
			$written      = wp_insert_post( wp_slash( $args ), true );
		}

		if ( $filtered ) {
			kses_init_filters();
		}

		if ( is_wp_error( $written ) || (int) $written <= 0 ) {
			return 0;
		}

		$this->after( (int) $written, (int) $id > 0, $fields );

		return (int) $written;
	}

	/**
	 * The meta, the terms and the featured image of a post that was written.
	 *
	 * @param int                  $id      Post.
	 * @param bool                 $updated Whether it existed.
	 * @param array<string, mixed> $fields  The fields.
	 * @return void
	 */
	private function after( $id, $updated, array $fields ) {
		update_post_meta( $id, self::SOURCE_GUID, wp_slash( (string) $fields['guid'] ) );

		if ( ! $updated && ! empty( $fields['import_uid'] ) ) {
			update_post_meta( $id, self::IMPORT_UID, wp_slash( (string) $fields['import_uid'] ) );
		}

		$allowed = self::allowed_meta();

		foreach ( (array) $fields['meta'] as $key => $value ) {
			if ( in_array( (string) $key, $allowed, true ) ) {
				update_post_meta( $id, (string) $key, wp_slash( $value ) );
			}
		}

		foreach ( (array) $fields['term_ids'] as $taxonomy => $ids ) {
			wp_set_object_terms( $id, array_map( 'intval', (array) $ids ), (string) $taxonomy );
		}

		if ( (int) $fields['thumbnail'] > 0 ) {
			update_post_meta( $id, '_thumbnail_id', (int) $fields['thumbnail'] );
		}
	}

	/**
	 * The posts that an import created.
	 *
	 * @param string $uid Uid of the import.
	 * @return int[]
	 */
	public function created_by( $uid ) {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => 'any',
					'post_status' => array( 'publish', 'draft', 'pending', 'private', 'future' ),
					'meta_key'    => self::IMPORT_UID,
					'meta_value'  => (string) $uid,
					'fields'      => 'ids',
					'numberposts' => -1,
				)
			)
		);
	}

	/**
	 * Takes a post to the trash.
	 *
	 * @param int $id Post.
	 * @return bool
	 */
	public function discard( $id ) {
		$this->forget();

		$trashed = wp_trash_post( (int) $id );

		return $trashed instanceof \WP_Post;
	}

	/**
	 * The addresses of this site.
	 *
	 * @return array<string, string>
	 */
	public function addresses() {
		$uploads = wp_get_upload_dir();

		return array(
			'site'    => untrailingslashit( home_url() ),
			'uploads' => (string) ( $uploads['baseurl'] ?? '' ),
		);
	}

	/**
	 * The last synchronisation with the source.
	 *
	 * @return string
	 */
	public function synced_at() {
		return (string) get_option( 'otherguise_site_synced_at', '' );
	}

	/**
	 * The name of the site.
	 *
	 * @return string
	 */
	public function label() {
		return (string) get_bloginfo( 'name' );
	}

	/**
	 * A post by its own guid.
	 *
	 * @param string $guid  Guid.
	 * @param string $trash `-` for the posts that are not in the trash, `+` for the attachments (status `inherit`).
	 * @return int
	 */
	private function by_guid( $guid, $trash ) {
		global $wpdb;

		if ( '+' === $trash ) {
			return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE guid = %s AND post_type = 'attachment' ORDER BY ID LIMIT 1", (string) $guid ) );
		}

		return (int) $wpdb->get_var( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE guid = %s AND post_status <> 'trash' ORDER BY ID LIMIT 1", (string) $guid ) );
	}
}
