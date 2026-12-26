<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The scene of the tests of the transfer of a section.
 *
 * @package Otherguise
 */

use Otherguise\Books\Module as BooksModule;
use Otherguise\Books\Section\Sections;
use Otherguise\Triples\Statements;

require_once __DIR__ . '/class-otherguise-test-database-case.php';
require_once __DIR__ . '/class-otherguise-test-modes-site.php';
require_once __DIR__ . '/class-otherguise-test-section-posts.php';
require_once __DIR__ . '/class-otherguise-test-transfer-site.php';

/**
 * A site with statements in a database and a stand-in for the posts: a section 100 that holds the posts 1, 2 and 3 and a sub-section 101 that holds the post 4.
 */
abstract class Otherguise_Test_Transfer_Case extends Otherguise_Test_Database_Case {
	/**
	 * The statements.
	 *
	 * @var Statements
	 */
	protected $statements;

	/**
	 * The sections.
	 *
	 * @var Sections
	 */
	protected $sections;

	/**
	 * The site of the transfer.
	 *
	 * @var Otherguise_Test_Transfer_Site
	 */
	protected $site;

	/**
	 * The posts, for the sections.
	 *
	 * @var Otherguise_Test_Section_Posts
	 */
	protected $posts;

	/**
	 * Builds the scene.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		otherguise_test_wp_objects( array() );

		$books = new BooksModule();
		$site  = new Otherguise_Test_Modes_Site(
			$this->wpdb,
			array(),
			array(
				static function ( $registry ) use ( $books ) {
					$books->register_predicates( $registry );
					$registry->register(
						\Otherguise\Triples\Predicate\PredicateDefinition::from_array(
							array(
								'slug'          => 'media/illustrated-by',
								'label'         => 'Illustrated by',
								'subject_types' => array( 'post' ),
								'object_types'  => array( 'attachment' ),
								'qualified_by'  => array( 'modes/mode' ),
							)
						)
					);
					foreach ( array( 'books/related', 'index/mentions' ) as $slug ) {
						$registry->register(
							\Otherguise\Triples\Predicate\PredicateDefinition::from_array(
								array(
									'slug'          => $slug,
									'label'         => 'Related',
									'subject_types' => array( 'post' ),
									'object_types'  => array( 'post', 'attachment', 'term', 'user' ),
								)
							)
						);
					}
				},
			)
		);

		$this->statements = $site->statements;
		$this->posts      = new Otherguise_Test_Section_Posts();
		$this->site       = new Otherguise_Test_Transfer_Site();

		$statements     = $this->statements;
		$this->sections = new Sections(
			static function () use ( $statements ) {
				return $statements;
			},
			$this->posts
		);

		$this->post( 100, 'Pyrenees', '2026-05-01', array( 'type' => 'page' ) );
		$this->post( 101, 'Day trips', '2026-05-20', array( 'type' => 'page' ) );
		$this->post( 1, 'Day 1', '2026-05-16' );
		$this->post( 2, 'Day 2', '2026-05-17' );
		$this->post( 3, 'Day 3', '2026-05-18' );
		$this->post( 4, 'Day 4', '2026-05-19' );

		$this->sections->add( 100, array( 1, 2, 3, 101 ) );
		$this->sections->add( 101, array( 4 ) );
	}

	/**
	 * Adds a post to the two stand-ins.
	 *
	 * @param int                  $id     Id.
	 * @param string               $title  Title.
	 * @param string               $day    Date.
	 * @param array<string, mixed> $fields Other fields of the transfer site.
	 * @return void
	 */
	protected function post( $id, $title, $day, array $fields = array() ) {
		$this->posts->add( $id, $title, $day . ' 10:00:00', 'draft', $fields['type'] ?? 'post' );
		$this->site->add(
			$id,
			array_merge(
				array(
					'title'    => $title,
					'date'     => $day . ' 10:00:00',
					'date_gmt' => $day . ' 08:00:00',
				),
				$fields
			)
		);
	}

	/**
	 * Adds an attachment to the site.
	 *
	 * @param int    $id   Id.
	 * @param string $file File.
	 * @return void
	 */
	protected function attachment( $id, $file ) {
		$this->site->attachments[ $id ] = array(
			'guid'  => 'https://testing.example/wp-content/uploads/' . $file,
			'file'  => $file,
			'mime'  => 'image/jpeg',
			'title' => $file,
		);
	}

	/**
	 * Gives a stand-in of the statements service.
	 *
	 * @return callable
	 */
	protected function statements() {
		$statements = $this->statements;

		return static function () use ( $statements ) {
			return $statements;
		};
	}
}
