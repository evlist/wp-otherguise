<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Tests of the commands that move a section (slice 236).
 *
 * @package Otherguise
 */

use Otherguise\Books\Cli\SectionCommand;
use Otherguise\Books\Transfer\SectionTransfer;

require_once __DIR__ . '/support/class-otherguise-test-transfer-case.php';

/**
 * `wp otherguise books section export`.
 *
 * @covers \Otherguise\Books\Cli\SectionCommand
 * @covers \Otherguise\Books\Transfer\SectionTransfer
 */
class BooksTransferCommandDbTest extends Otherguise_Test_Transfer_Case {
	/**
	 * What the command printed.
	 *
	 * @var string[]
	 */
	private $out = array();

	/**
	 * The file that a test writes.
	 *
	 * @var string
	 */
	private $file;

	/**
	 * The second site, when a test has one.
	 *
	 * @var Otherguise_Test_Transfer_Site|null
	 */
	private $target;

	/**
	 * Cleans up.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		if ( null !== $this->file && file_exists( $this->file ) ) {
			unlink( $this->file );
		}

		parent::tearDown();
	}

	/**
	 * Builds the command with a transfer on the stand-in of the site.
	 *
	 * @param bool $with Whether the command has a transfer.
	 * @return SectionCommand
	 */
	private function command( $with = true ) {
		$this->file = sys_get_temp_dir() . '/otherguise-transfer-' . bin2hex( random_bytes( 4 ) ) . '.json';
		$out        = &$this->out;

		return new SectionCommand(
			$this->sections,
			static function ( $line ) use ( &$out ) {
				$out[] = 'log: ' . $line;
			},
			static function ( $line ) use ( &$out ) {
				$out[] = 'success: ' . $line;
			},
			static function ( $line ) use ( &$out ) {
				$out[] = 'error: ' . $line;
			},
			$with ? new SectionTransfer( $this->sections, $this->statements(), $this->site ) : null
		);
	}

	/**
	 * The export writes a JSON file and says what it holds.
	 *
	 * @return void
	 */
	public function test_export_writes_the_file(): void {
		$this->site->posts[100]['slug'] = 'pyrenees';

		$this->command()->export( array( 'pyrenees' ), array( 'to' => $this->file ) );

		$document = json_decode( (string) file_get_contents( $this->file ), true );

		$this->assertSame( 'otherguise-books-section', $document['format'] );
		$this->assertCount( 6, $document['posts'] );
		$this->assertStringContainsString( 'success: 6 post(s)', implode( "\n", $this->out ) );
		$this->assertStringContainsString( 'Uid: ' . $document['uid'], implode( "\n", $this->out ) );
	}

	/**
	 * The refusals: no file, a post that is not a section, an unknown post, a file that exists.
	 *
	 * @return void
	 */
	public function test_export_refusals(): void {
		$command = $this->command();

		$command->export( array( '100' ), array() );
		$command->export( array( '1' ), array( 'to' => $this->file ) );
		$command->export( array( 'nothing' ), array( 'to' => $this->file ) );

		$this->assertStringContainsString( 'error: The option --to=<file> is needed.', $this->out[0] . '' );
		$this->assertStringContainsString( 'is not a section', $this->out[1] );
		$this->assertStringContainsString( 'There is no post "nothing"', $this->out[2] );
		$this->assertFileDoesNotExist( $this->file );

		file_put_contents( $this->file, 'old' );
		$command->export( array( '100' ), array( 'to' => $this->file ) );

		$this->assertStringContainsString( 'exists: add --force', $this->out[3] );
		$this->assertSame( 'old', file_get_contents( $this->file ), 'Nothing is replaced without --force.' );

		$command->export(
			array( '100' ),
			array(
				'to' => $this->file,
				'force' => true,
			)
		);

		$this->assertStringContainsString( 'otherguise-books-section', (string) file_get_contents( $this->file ) );
	}

	/**
	 * What is left out is said.
	 *
	 * @return void
	 */
	public function test_export_says_what_it_leaves_out(): void {
		$this->site->posts[1]['meta_left'] = array( '_yoast_x' );
		$this->site->posts[2]['content']   = '<!-- wp:image {"id":999} --><img class="wp-image-999"/><!-- /wp:image -->';

		$this->command()->export( array( '100' ), array( 'to' => $this->file ) );

		$printed = implode( "\n", $this->out );

		$this->assertStringContainsString( 'Meta left out (not on the allow-list): _yoast_x', $printed );
		$this->assertStringContainsString( 'An id that is not an attachment, in a block of https://testing.example/?p=2: 999', $printed );
	}

	/**
	 * Without a transfer the command stops.
	 *
	 * @return void
	 */
	public function test_export_without_a_transfer(): void {
		$this->command( false )->export( array( '100' ), array( 'to' => $this->file ) );

		$this->assertSame( array( 'error: The transfer of a section is not available here.' ), $this->out );
	}

	/**
	 * A command on a second site (its ids start at 2000), with the file of the first.
	 *
	 * @return SectionCommand
	 */
	private function target_command() {
		$objects = array();

		foreach ( range( 2001, 2012 ) as $id ) {
			$objects[] = new WP_Post( $id, 'page' );
		}

		otherguise_test_wp_objects( $objects );

		$target       = new Otherguise_Test_Transfer_Site();
		$target->next = 2000;
		$out          = &$this->out;

		$this->target = $target;

		return new SectionCommand(
			$this->sections,
			static function ( $line ) use ( &$out ) {
				$out[] = 'log: ' . $line;
			},
			static function ( $line ) use ( &$out ) {
				$out[] = 'success: ' . $line;
			},
			static function ( $line ) use ( &$out ) {
				$out[] = 'error: ' . $line;
			},
			new SectionTransfer( $this->sections, $this->statements(), $target )
		);
	}

	/**
	 * The check says what the import would do and writes nothing; the import does it and can be repeated.
	 *
	 * @return void
	 */
	public function test_check_and_import(): void {
		$this->command()->export( array( '100' ), array( 'to' => $this->file ) );

		$this->out = array();
		$command   = $this->target_command();

		$command->check( array( $this->file ), array() );

		$this->assertStringContainsString( '[dry run, nothing written] 6 post(s) to create, 0 to update, 0 unchanged; 7 relation(s).', implode( "\n", $this->out ) );
		$this->assertSame( array(), $this->target->posts );

		$this->out = array();

		$command->import( array( $this->file ), array( 'status' => 'pending' ) );

		$this->assertStringContainsString( 'success: 6 post(s) to create', implode( "\n", $this->out ) );
		$this->assertCount( 6, $this->target->posts );

		$this->out = array();

		$command->import( array( $this->file ), array() );

		$this->assertStringContainsString( 'success: 0 post(s) to create, 0 to update, 6 unchanged', implode( "\n", $this->out ) );
		$this->assertCount( 6, $this->target->posts );
	}

	/**
	 * A missing file, a file that is not a section file and a wrong status are refused.
	 *
	 * @return void
	 */
	public function test_import_refusals(): void {
		$command = $this->target_command();

		$command->check( array( '/nowhere/file.json' ), array() );

		$this->file = sys_get_temp_dir() . '/otherguise-transfer-bad.json';
		file_put_contents( $this->file, '{"format":"other"}' );

		$command->import( array( $this->file ), array() );
		$command->import( array( $this->file ), array( 'status' => 'bogus' ) );

		$this->assertStringContainsString( 'error: The file "/nowhere/file.json" cannot be read.', $this->out[0] );
		$this->assertStringContainsString( 'error: This is not a section file', $this->out[1] );
		$this->assertStringContainsString( 'error: --status', $this->out[2] );
	}

	/**
	 * `unimport` takes a file or an uid, shows what it would do, and refuses anything else.
	 *
	 * @return void
	 */
	public function test_unimport_command(): void {
		$this->command()->export( array( '100' ), array( 'to' => $this->file ) );

		$command = $this->target_command();

		$command->import( array( $this->file ), array() );

		$this->out = array();

		$command->unimport( array( $this->file ), array( 'dry-run' => true ) );

		$this->assertStringContainsString( '[dry run, nothing changed] 6 post(s)', implode( "\n", $this->out ) );
		$this->assertSame( array(), $this->target->trashed );

		$this->out = array();

		$command->unimport( array( $this->file ), array() );

		$this->assertStringContainsString( 'success: 6 post(s) of the import', implode( "\n", $this->out ) );
		$this->assertCount( 6, $this->target->trashed );

		$this->out = array();

		$command->unimport( array( 'nonsense' ), array() );

		$this->assertStringContainsString( 'error: A file written by export', $this->out[0] );
	}

	/**
	 * An import that removes relations writes a journal, and `restore-relations` puts them back.
	 *
	 * @return void
	 */
	public function test_journal_and_restore_relations(): void {
		$this->command()->export( array( '100' ), array( 'to' => $this->file ) );

		$command = $this->target_command();

		$command->import( array( $this->file ), array() );

		$root = $this->target->find( 'https://testing.example/?p=100' );
		$out  = $this->statements->objects_of( \Otherguise\Triples\Entity\Ref::post( $root ), 'books/contains' )[0];

		$this->statements->delete( $out );
		$this->statements->triple( \Otherguise\Triples\Entity\Ref::post( $root ), 'books/related', \Otherguise\Triples\Entity\Ref::post( 2001 ) );

		$journal   = $this->file . '.journal.json';
		$this->out = array();

		$command->import( array( $this->file ), array( 'journal' => $journal ) );

		$this->assertFileExists( $journal );
		$this->assertStringContainsString( 'Removed: ', implode( "\n", $this->out ) );

		$this->out = array();

		$command->restore_relations( array( $journal ), array() );

		$this->assertStringContainsString( 'success: 1 relation(s) put back.', implode( "\n", $this->out ) );

		unlink( $journal );
	}
}
