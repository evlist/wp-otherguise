<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Tests of the export of a section (slice 236a).
 *
 * @package Otherguise
 */

use Otherguise\Books\Transfer\SectionExporter;
use Otherguise\Triples\Entity\Literal;
use Otherguise\Triples\Entity\Ref;

require_once __DIR__ . '/support/class-otherguise-test-transfer-case.php';

/**
 * The document, its order, its references and what it leaves out.
 *
 * @covers \Otherguise\Books\Transfer\SectionExporter
 * @covers \Otherguise\Books\Transfer\Placeholders
 * @covers \Otherguise\Books\Transfer\BlockIds
 */
class BooksTransferExportDbTest extends Otherguise_Test_Transfer_Case {
	/**
	 * Exports the section 100.
	 *
	 * @return array{document:array<string,mixed>, report:array<string,mixed>}
	 */
	private function export() {
		$result = ( new SectionExporter( $this->sections, $this->statements(), $this->site ) )->export( 100 );

		$this->assertNotNull( $result );

		return $result;
	}

	/**
	 * The posts come depth first, in the order of the section, the section first.
	 *
	 * @return void
	 */
	public function test_the_posts_in_the_order_of_the_section(): void {
		$this->sections->move( 100, 3, 1 );

		$document = $this->export()['document'];

		$this->assertSame( SectionExporter::FORMAT, $document['format'] );
		$this->assertSame( 1, $document['version'] );
		$this->assertSame( array( 100, 3, 1, 2, 101, 4 ), array_column( $document['posts'], 'source_id' ) );
		$this->assertSame( 'https://testing.example/?p=100', $document['root'] );
		$this->assertSame( 'Testing', $document['site'] );
		$this->assertSame( 16, strlen( $document['uid'] ) );
	}

	/**
	 * What is not a section is not exported.
	 *
	 * @return void
	 */
	public function test_a_post_that_is_not_a_section(): void {
		$this->assertNull( ( new SectionExporter( $this->sections, $this->statements(), $this->site ) )->export( 1 ) );
		$this->assertNull( ( new SectionExporter( $this->sections, $this->statements(), $this->site ) )->export( 999 ) );
	}

	/**
	 * The relations name the posts by guid, with the positions as qualifiers, and no id of the site.
	 *
	 * @return void
	 */
	public function test_the_relations_by_guid_with_their_positions(): void {
		$this->sections->move( 100, 3, 1 );

		$relations = $this->export()['document']['relations'];
		$contains  = array_values( array_filter( $relations, static fn( $row ) => 'books/contains' === $row['predicate'] && 'https://testing.example/?p=100' === $row['subject'] ) );
		$guids     = array_column( array_column( $contains, 'object' ), 'guid' );

		$this->assertEqualsCanonicalizing( array( 'https://testing.example/?p=1', 'https://testing.example/?p=2', 'https://testing.example/?p=3', 'https://testing.example/?p=101' ), $guids );

		$moved = array_values( array_filter( $contains, static fn( $row ) => 'https://testing.example/?p=3' === $row['object']['guid'] ) );

		$this->assertSame( 'triples/position', $moved[0]['qualifiers'][0]['predicate'], 'The position is a qualifier of the statement.' );

		$marks = array_filter( $relations, static fn( $row ) => 'books/is-section' === $row['predicate'] );

		$this->assertCount( 2, $marks, 'The section and the sub-section.' );
		$this->assertSame( 'literal', reset( $marks )['object']['type'] );
	}

	/**
	 * The addresses of the site are placeholders, in the content, the excerpt and the meta; the guid stays.
	 *
	 * @return void
	 */
	public function test_no_address_of_the_site(): void {
		$this->site->posts[1]['content'] = '<p><a href="https://testing.example/day-2/">Next</a> <img src="https://testing.example/wp-content/uploads/a.jpg"></p>';
		$this->site->posts[1]['excerpt'] = 'See https://testing.example/';
		$this->site->posts[1]['meta']    = array( 'books_merge_limit' => '12' );
		$this->site->posts[2]['meta']    = array( '_wp_page_template' => 'https://testing.example/x' );

		$result = $this->export();
		$post   = $result['document']['posts'][1];

		$this->assertSame( '<p><a href="{{site}}/day-2/">Next</a> <img src="{{uploads}}/a.jpg"></p>', $post['content'] );
		$this->assertSame( 'See {{site}}/', $post['excerpt'] );
		$this->assertSame( '12', $post['meta']['books_merge_limit'] );
		$this->assertSame( '{{site}}/x', $result['document']['posts'][2]['meta']['_wp_page_template'] );
		$this->assertSame( array(), $result['report']['absolute'] );
	}

	/**
	 * An address that is left (another form of the address) is reported.
	 *
	 * @return void
	 */
	public function test_an_address_that_remains_is_reported(): void {
		$this->site->addresses['site']   = 'https://testing.example';
		$this->site->posts[1]['content'] = 'x';
		$this->site->posts[1]['excerpt'] = 'y';

		$this->assertSame( array(), $this->export()['report']['absolute'] );
		$this->assertTrue( \Otherguise\Books\Transfer\Placeholders::holds( 'a https:\/\/testing.example\/b', $this->site->addresses ) );
	}

	/**
	 * The featured image and the images of the blocks are references to attachments; an id that is not one is reported.
	 *
	 * @return void
	 */
	public function test_the_attachments_are_references(): void {
		$this->attachment( 200, '2026/05/a.jpg' );
		$this->attachment( 201, '2026/05/b.jpg' );

		$this->site->posts[1]['thumbnail'] = 200;
		$this->site->posts[2]['content']   = '<!-- wp:image {"id":201,"sizeSlug":"large"} --><figure class="wp-block-image"><img class="wp-image-201"/></figure><!-- /wp:image --><!-- wp:image {"id":999} --><figure><img class="wp-image-999"/></figure><!-- /wp:image -->';

		$result   = $this->export();
		$document = $result['document'];

		$this->assertSame( array( 200, 201 ), array_column( $document['attachments'], 'source_id' ) );
		$this->assertSame( '2026/05/a.jpg', $document['attachments'][0]['file'] );
		$this->assertSame( 'https://testing.example/wp-content/uploads/2026/05/a.jpg', $document['posts'][1]['thumbnail'] );
		$this->assertSame(
			array(
				array(
					'post' => 'https://testing.example/?p=2',
					'id' => 999,
				),
			),
			$result['report']['unknown']
		);
		$this->assertSame( 2, $result['report']['attachments'] );
	}

	/**
	 * The terms are by taxonomy and slug (with the name, for a term that is missing on the target); the other meta are listed, not exported.
	 *
	 * @return void
	 */
	public function test_terms_and_the_meta_that_are_left(): void {
		$this->site->terms[7]            = array(
			'taxonomy' => 'category',
			'slug'     => 'pyrenees',
			'name'     => 'Pyrénées',
		);
		$this->site->post_terms[1]       = array( 'category' => array( 7 ) );
		$this->site->posts[2]['meta_left'] = array( '_yoast_x', 'access_token' );

		$result = $this->export();

		$this->assertSame( array( 'category' => array( 'pyrenees' => 'Pyrénées' ) ), $result['document']['posts'][1]['terms'] );
		$this->assertSame( array( '_yoast_x', 'access_token' ), $result['report']['meta_left'] );
	}

	/**
	 * A relation to a term or an attachment is by slug or by guid; one that cannot be named without an id (a user) is reported.
	 *
	 * @return void
	 */
	public function test_other_relations(): void {
		$this->attachment( 200, 'a.jpg' );
		$this->site->terms[7] = array(
			'taxonomy' => 'category',
			'slug'     => 'pyrenees',
			'name'     => 'Pyrénées',
		);

		otherguise_test_wp_objects( array( new WP_Post( 1 ), new WP_Post( 200, 'attachment' ), new WP_Term( 7 ), new WP_User( 3 ) ) );

		$this->statements->triple( Ref::post( 1 ), 'books/related', Ref::attachment( 200 ) );
		$this->statements->triple( Ref::post( 1 ), 'books/related', Ref::term( 7 ) );
		$this->statements->triple( Ref::post( 1 ), 'books/related', Ref::user( 3 ) );
		$this->statements->triple( Ref::post( 1 ), 'index/mentions', Ref::term( 7 ) );

		$result    = $this->export();
		$relations = array_values( array_filter( $result['document']['relations'], static fn( $row ) => 'https://testing.example/?p=1' === $row['subject'] ) );
		$types     = array_column( array_column( $relations, 'object' ), 'type' );

		$this->assertContains( 'attachment', $types );
		$this->assertContains( 'term', $types );
		$this->assertCount( 1, $result['report']['skipped'], 'The user.' );
		$this->assertStringContainsString( 'books/related', $result['report']['skipped'][0] );
		$this->assertNotContains( 'index/mentions', array_column( $result['document']['relations'], 'predicate' ), 'The index is derived data: it is not moved.' );
	}

	/**
	 * A project whose root is the section is a reference (guid and title), with its profile.
	 *
	 * @return void
	 */
	public function test_the_projects_are_references(): void {
		$this->post( 300, 'The book', '2026-04-01', array( 'type' => 'books_project' ) );
		$this->post( 301, 'A5 profile', '2026-04-01', array( 'type' => 'books_printer' ) );

		$this->statements->triple( Ref::post( 300 ), 'books/root', Ref::post( 100 ) );
		$this->statements->triple( Ref::post( 300 ), 'books/profile', Ref::post( 301 ) );

		$result = $this->export();

		$this->assertSame(
			array(
				array(
					'guid'    => 'https://testing.example/?p=300',
					'title'   => 'The book',
					'profile' => array(
						'guid'  => 'https://testing.example/?p=301',
						'title' => 'A5 profile',
					),
				),
			),
			$result['document']['references']['projects']
		);
		$this->assertNotContains( 'https://testing.example/?p=300', array_column( $result['document']['posts'], 'guid' ), 'Not exported without --with-projects.' );
	}

	/**
	 * The document is made of text that a JSON file holds, and holds no secret key.
	 *
	 * @return void
	 */
	public function test_the_document_is_json(): void {
		$json = json_encode( $this->export()['document'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		$this->assertNotFalse( $json );
		$this->assertSame( $this->export()['document']['posts'][0]['guid'], json_decode( $json, true )['posts'][0]['guid'] );
		$this->assertStringNotContainsString( 'password', $json );
	}
}
