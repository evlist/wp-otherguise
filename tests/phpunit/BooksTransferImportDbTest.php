<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Tests of the import of a section (slice 236b).
 *
 * @package Otherguise
 */

use Otherguise\Books\Transfer\SectionExporter;
use Otherguise\Books\Transfer\SectionImporter;
use Otherguise\Triples\Entity\Ref;

require_once __DIR__ . '/support/class-otherguise-test-transfer-case.php';

/**
 * The import, on a second stand-in site that shares the statements of the first (its ids start at 2000).
 *
 * @covers \Otherguise\Books\Transfer\SectionImporter
 */
class BooksTransferImportDbTest extends Otherguise_Test_Transfer_Case {
	/**
	 * The site that receives the file.
	 *
	 * @var Otherguise_Test_Transfer_Site
	 */
	private $target;

	/**
	 * Builds the second site.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$objects = array();

		foreach ( range( 2001, 2012 ) as $id ) {
			$objects[] = new WP_Post( $id, 'page' );
		}

		$objects[] = new WP_Post( 100, 'page' );
		$objects[] = new WP_Post( 300, 'books_project' );
		$objects[] = new WP_Post( 301, 'books_printer' );

		otherguise_test_wp_objects( $objects );

		$this->site->addresses = array(
			'site'    => 'https://testing.example',
			'uploads' => 'https://testing.example/wp-content/uploads',
		);

		$this->target            = new Otherguise_Test_Transfer_Site();
		$this->target->next      = 2000;
		$this->target->addresses = array(
			'site'    => 'https://prod.example',
			'uploads' => 'https://prod.example/wp-content/uploads',
		);
	}

	/**
	 * The document of the section, as a file would give it back.
	 *
	 * @return array<string, mixed>
	 */
	private function document() {
		$result = ( new SectionExporter( $this->sections, $this->statements(), $this->site ) )->export( 100 );

		return json_decode( (string) wp_json_encode( $result['document'] ), true );
	}

	/**
	 * Imports a document into the target.
	 *
	 * @param array<string, mixed> $document The document.
	 * @param bool                 $dry      Dry run.
	 * @param string               $status   Status of the new posts.
	 * @return array<string, mixed>
	 */
	private function import( array $document, $dry = false, $status = '' ) {
		return ( new SectionImporter( $this->statements(), $this->target ) )->run( $document, $dry, $status );
	}

	/**
	 * Every post is created, in draft, tied to the file by its import uid.
	 *
	 * @return void
	 */
	public function test_the_posts_are_created(): void {
		$document = $this->document();
		$report   = $this->import( $document );

		$this->assertTrue( $report['ok'] );
		$this->assertCount( 6, $report['created'] );
		$this->assertCount( 6, $this->target->created_by( $document['uid'] ) );

		$id = $this->target->find( 'https://testing.example/?p=2' );

		$this->assertGreaterThan( 2000, $id );
		$this->assertSame( 'Day 2', $this->target->read( $id )['title'] );
		$this->assertSame( 'draft', $this->target->read( $id )['status'] );
	}

	/**
	 * The relations follow, on the new ids, with their positions.
	 *
	 * @return void
	 */
	public function test_the_relations_are_rebuilt_on_the_new_ids(): void {
		$this->import( $this->document() );

		$root  = $this->target->find( 'https://testing.example/?p=100' );
		$first = $this->target->find( 'https://testing.example/?p=1' );
		$found = $this->statements->objects_of( Ref::post( $root ), 'books/contains' );

		$this->assertCount( 4, $found );
		$this->assertContains( $first, array_map( static fn( $s ) => (int) $s->object()->id(), $found ) );
		$this->assertCount( 1, $this->statements->objects_of( Ref::post( $this->target->find( 'https://testing.example/?p=101' ) ), 'books/contains' ) );
	}

	/**
	 * A second run changes nothing.
	 *
	 * @return void
	 */
	public function test_it_can_be_run_twice(): void {
		$document = $this->document();

		$this->import( $document );

		$posts  = count( $this->target->posts );
		$second = $this->import( $document );

		$this->assertSame( array(), $second['created'] );
		$this->assertSame( array(), $second['updated'] );
		$this->assertCount( 6, $second['same'] );
		$this->assertCount( $posts, $this->target->posts );
		$this->assertSame( array(), $second['failed_relations'] );
		$this->assertCount( 4, $this->statements->objects_of( Ref::post( $this->target->find( 'https://testing.example/?p=100' ) ), 'books/contains' ) );
	}

	/**
	 * A dry run writes nothing but says what it would do.
	 *
	 * @return void
	 */
	public function test_a_dry_run_writes_nothing(): void {
		$document = $this->document();
		$report   = $this->import( $document, true );

		$this->assertTrue( $report['dry_run'] );
		$this->assertCount( 6, $report['created'] );
		$this->assertSame( 7, $report['relations'] );
		$this->assertSame( array(), $this->target->posts );
		$this->assertSame( array(), $this->target->created_by( $document['uid'] ) );
		$this->assertSame( array(), $this->statements->match( Ref::post( 2001 ) ) );
	}

	/**
	 * A post that exists keeps its status; its old content stays a revision; a later modification is reported.
	 *
	 * @return void
	 */
	public function test_an_existing_post_is_updated_and_keeps_its_status(): void {
		$document = $this->document();

		$this->import( $document );

		$id = $this->target->find( 'https://testing.example/?p=2' );

		$this->target->posts[ $id ]['status']       = 'publish';
		$this->target->posts[ $id ]['content']      = '<p>Edited on production</p>';
		$this->target->posts[ $id ]['modified_gmt'] = '2026-12-30 08:00:00';

		$document['synced_at'] = '2026-12-01T00:00:00Z';
		$report                = $this->import( $document );

		$this->assertSame( array( 'https://testing.example/?p=2' ), $report['updated'] );
		$this->assertSame( array( 'https://testing.example/?p=2' ), $report['diverged'] );
		$this->assertSame( 'publish', $this->target->read( $id )['status'] );
		$this->assertSame( '<p>Content 2</p>', $this->target->read( $id )['content'] );
		$this->assertSame( array( '<p>Edited on production</p>' ), $this->target->revisions[ $id ] );
	}

	/**
	 * The option --status applies to the posts that are created only.
	 *
	 * @return void
	 */
	public function test_the_status_option(): void {
		$this->import( $this->document(), false, 'pending' );

		$this->assertSame( 'pending', $this->target->read( $this->target->find( 'https://testing.example/?p=1' ) )['status'] );
	}

	/**
	 * The addresses come back as those of the target, and the attachment ids follow.
	 *
	 * @return void
	 */
	public function test_addresses_and_attachment_ids_follow(): void {
		$this->attachment( 7, 'a.jpg' );
		$this->attachment( 8, 'b.jpg' );
		$this->site->posts[1]['content']   = '<!-- wp:image {"id":7} --><img src="https://testing.example/wp-content/uploads/a.jpg" class="wp-image-7"/><!-- /wp:image -->'
			. '<!-- wp:image {"id":8} --><img class="wp-image-8"/><!-- /wp:image -->';
		$this->site->posts[1]['thumbnail'] = 7;
		$this->target->attachments[77]   = array(
			'guid'  => 'https://prod.example/wp-content/uploads/a.jpg',
			'file'  => 'a.jpg',
			'mime'  => 'image/jpeg',
			'title' => 'a',
		);

		$report  = ( new SectionImporter( $this->statements(), $this->target ) )->run( $this->document(), false, '', array( 'allow_missing_media' => true ) );
		$content = $this->target->read( $this->target->find( 'https://testing.example/?p=1' ) );

		$this->assertStringContainsString( '{"id":77}', $content['content'] );
		$this->assertStringContainsString( 'wp-image-77', $content['content'] );
		$this->assertStringContainsString( 'https://prod.example/wp-content/uploads/a.jpg', $content['content'] );
		$this->assertStringContainsString( '{"id":8}', $content['content'] );
		$this->assertSame( 77, $content['thumbnail'] );
		$this->assertSame( array( 'b.jpg' ), $report['missing_attachments'] );
	}

	/**
	 * Terms and meta come with the post; terms that are missing are made, and only counted by a dry run.
	 *
	 * @return void
	 */
	public function test_terms_and_meta(): void {
		$tag = $this->site->term( 'post_tag', 'pyrenees', true, 'Pyrenees' );

		$this->site->post_terms[1] = array( 'post_tag' => array( $tag ) );
		$this->site->posts[1]['meta'] = array( 'books_merge_limit' => '12' );

		$dry = $this->import( $this->document(), true );

		$this->assertSame( array( 'post_tag/pyrenees' ), $dry['terms_created'] );
		$this->assertSame( 0, $this->target->term( 'post_tag', 'pyrenees', false ) );

		$this->import( $this->document() );

		$id   = $this->target->find( 'https://testing.example/?p=1' );
		$read = $this->target->read( $id );

		$this->assertGreaterThan( 0, $this->target->term( 'post_tag', 'pyrenees', false ) );
		$this->assertSame( array( 'pyrenees' => 'Pyrenees' ), $read['terms']['post_tag'] );
		$this->assertSame( array( 'books_merge_limit' => '12' ), $read['meta'] );
	}

	/**
	 * A parent that is in the file is created first, whatever the order of the file.
	 *
	 * @return void
	 */
	public function test_parents_come_first(): void {
		$this->site->posts[3]['parent'] = 2;

		$document          = $this->document();
		$document['posts'] = array_reverse( $document['posts'] );

		$this->import( $document );

		$three = $this->target->read( $this->target->find( 'https://testing.example/?p=3' ) );

		$this->assertSame( $this->target->find( 'https://testing.example/?p=2' ), $three['parent'] );
	}

	/**
	 * A file that is not a section file, or comes from a later format, is refused.
	 *
	 * @return void
	 */
	public function test_problems_with_a_file(): void {
		$this->assertNotSame( '', SectionImporter::problem( 'text' ) );
		$this->assertNotSame( '', SectionImporter::problem( array( 'format' => 'other' ) ) );
		$this->assertStringContainsString( 'version 2', SectionImporter::problem( array_merge( $this->document(), array( 'version' => 2 ) ) ) );
		$this->assertSame( '', SectionImporter::problem( $this->document() ) );
	}

	/**
	 * The projects of the section are only reported when they are not exported, and moved with --with-projects.
	 *
	 * @return void
	 */
	public function test_projects(): void {
		$this->post( 300, 'The book', '2026-04-01', array( 'type' => 'books_project' ) );
		$this->post( 301, 'A5 profile', '2026-04-01', array( 'type' => 'books_printer' ) );
		$this->statements->triple( Ref::post( 300 ), 'books/root', Ref::post( 100 ) );
		$this->statements->triple( Ref::post( 300 ), 'books/profile', Ref::post( 301 ) );

		$without = $this->import( $this->document() );

		$this->assertSame( array( 'The book' ), $without['missing_projects'] );
		$this->assertSame( 0, $this->target->find( 'https://testing.example/?p=300' ) );

		$result   = ( new SectionExporter( $this->sections, $this->statements(), $this->site ) )->export( 100, true );
		$document = json_decode( (string) wp_json_encode( $result['document'] ), true );
		$with     = $this->import( $document );

		$project = $this->target->find( 'https://testing.example/?p=300' );
		$profile = $this->target->find( 'https://testing.example/?p=301' );

		$this->assertSame( array(), $with['missing_projects'] );
		$this->assertSame( 'books_project', $this->target->read( $project )['type'] );
		$this->assertSame(
			array( $this->target->find( 'https://testing.example/?p=100' ) ),
			array_map( static fn( $s ) => (int) $s->object()->id(), $this->statements->objects_of( Ref::post( $project ), 'books/root' ) )
		);
		$this->assertSame(
			array( $profile ),
			array_map( static fn( $s ) => (int) $s->object()->id(), $this->statements->objects_of( Ref::post( $project ), 'books/profile' ) )
		);
	}

	/**
	 * The undo takes out what the file created, shows it first with a dry run, and can be repeated.
	 *
	 * @return void
	 */
	public function test_unimport(): void {
		$document = $this->document();
		$importer = new SectionImporter( $this->statements(), $this->target );

		$this->import( $document );

		$existing = $this->target->find( 'https://testing.example/?p=2' );

		unset( $this->target->import_uid[ $existing ] );

		$dry = $importer->undo( $document['uid'], true );

		$this->assertCount( 5, $dry['posts'] );
		$this->assertSame( array(), $this->target->trashed );

		$done = $importer->undo( $document['uid'], false );

		$this->assertCount( 5, $done['posts'] );
		$this->assertCount( 5, $this->target->trashed );
		$this->assertNotContains( $existing, $this->target->trashed );
		$this->assertSame( array(), $importer->undo( $document['uid'], false )['posts'] );
	}

	/**
	 * A guid that this site does not know, whose slug another post holds, is a doubt: nothing is written.
	 *
	 * @return void
	 */
	public function test_a_slug_held_by_another_post_stops_the_import(): void {
		$this->target->add(
			2500,
			array(
				'guid' => 'https://prod.example/?p=2500',
				'slug' => 'post-2',
			)
		);

		$report = $this->import( $this->document() );

		$this->assertFalse( $report['ok'] );
		$this->assertCount( 1, $report['conflicts'] );
		$this->assertStringContainsString( 'post-2', $report['conflicts'][0] );
		$this->assertSame( array( 2500 ), array_keys( $this->target->posts ) );
	}

	/**
	 * A guid found under another slug is reported and the post is updated; a post whose slug another post holds is a doubt.
	 *
	 * @return void
	 */
	public function test_a_renamed_post_is_reported(): void {
		$document = $this->document();

		$this->import( $document );

		$id = $this->target->find( 'https://testing.example/?p=2' );

		$this->target->posts[ $id ]['slug'] = 'old-slug';

		$report = $this->import( $document );

		$this->assertTrue( $report['ok'] );
		$this->assertCount( 1, $report['renamed'] );
		$this->assertSame( 'post-2', $this->target->read( $id )['slug'] );

		$this->target->add(
			2600,
			array(
				'guid' => 'https://prod.example/?p=2600',
				'slug' => 'old-slug',
			)
		);
		$this->target->posts[ $id ]['slug'] = 'x';

		$this->target->add(
			2601,
			array(
				'guid' => 'https://prod.example/?p=2601',
				'slug' => 'post-2',
			)
		);

		$this->assertFalse( $this->import( $document )['ok'] );
	}

	/**
	 * A media that exists in the uploads but not in the library is registered; one that is nowhere refuses the import, unless it is allowed.
	 *
	 * @return void
	 */
	public function test_media_registered_or_missing(): void {
		$this->attachment( 7, 'a.jpg' );
		$this->attachment( 8, 'b.jpg' );
		$this->site->attachments[7]['caption'] = 'A caption';
		$this->site->posts[1]['content']       = '<!-- wp:image {"id":7} --><img class="wp-image-7"/><!-- /wp:image --><!-- wp:image {"id":8} --><img class="wp-image-8"/><!-- /wp:image -->';

		$document = $this->document();

		$this->target->files = array( 'a.jpg' );

		$dry = $this->import( $document, true );

		$this->assertFalse( $dry['ok'] );
		$this->assertSame( array( 'a.jpg' ), $dry['registered'] );
		$this->assertSame( array( 'b.jpg' ), $dry['missing_attachments'] );
		$this->assertSame( array(), $this->target->attachments );

		$refused = $this->import( $document );

		$this->assertFalse( $refused['ok'] );
		$this->assertSame( array(), $this->target->posts );

		$report = ( new SectionImporter( $this->statements(), $this->target ) )->run( $document, false, '', array( 'allow_missing_media' => true ) );
		$new    = $this->target->find_attachment( '', 'a.jpg' );

		$this->assertTrue( $report['ok'] );
		$this->assertGreaterThan( 0, $new );
		$this->assertSame( 'A caption', $this->target->attachments[ $new ]['caption'] );
		$this->assertStringContainsString( '{"id":' . $new . '}', $this->target->read( $this->target->find( 'https://testing.example/?p=1' ) )['content'] );
	}

	/**
	 * A file is found by its path before its guid.
	 *
	 * @return void
	 */
	public function test_a_media_is_found_by_its_path_first(): void {
		$this->target->attachments[90] = array(
			'guid' => 'https://prod.example/other',
			'file' => 'a.jpg',
			'mime' => 'image/jpeg',
			'title' => '',
		);
		$this->target->attachments[91] = array(
			'guid' => 'https://testing.example/wp-content/uploads/a.jpg',
			'file' => 'elsewhere.jpg',
			'mime' => 'image/jpeg',
			'title' => '',
		);

		$this->assertSame( 90, $this->target->find_attachment( 'https://testing.example/wp-content/uploads/a.jpg', 'a.jpg' ) );
	}
}
