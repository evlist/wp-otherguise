<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Tests of the transfer of the variants of templates with a section (slice 237i).
 *
 * @package Otherguise
 */

use Otherguise\Modes\Transfer\TransferWiring;
use Otherguise\Modes\Transfer\VariantsTransfer;
use Otherguise\Modes\Variant\Variants;
use Otherguise\Triples\Entity\EntityRef;

require_once __DIR__ . '/support/class-otherguise-test-database-case.php';
require_once __DIR__ . '/support/class-otherguise-test-fixtures.php';
require_once __DIR__ . '/support/class-otherguise-test-modes-site.php';

/**
 * Export, check and import of the declarations of the theme.
 *
 * @covers \Otherguise\Modes\Transfer\VariantsTransfer
 * @covers \Otherguise\Modes\Transfer\TransferWiring
 */
class ModesVariantsTransferDbTest extends Otherguise_Test_Database_Case {
	/**
	 * Modules wired together.
	 *
	 * @var Otherguise_Test_Modes_Site
	 */
	private $site;

	/**
	 * Variants.
	 *
	 * @var Variants
	 */
	private $variants;

	/**
	 * Slugs of the templates of the database.
	 *
	 * @var string[]
	 */
	private $custom = array();

	/**
	 * Builds the site: two templates with a print variant, a part with a print variant, a template with another variant.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		$this->site = new Otherguise_Test_Modes_Site( $this->wpdb );

		foreach ( array( 'section', 'section-print', 'section-other', 'cover', 'cover-print' ) as $slug ) {
			$this->site->template( $slug );
		}

		$this->site->template( 'item', 'wp_template_part' );
		$this->site->template( 'item-print', 'wp_template_part' );

		$this->variants = $this->site->modes->variants();
		$this->custom   = array();
	}

	/**
	 * The service on this site.
	 *
	 * @return VariantsTransfer
	 */
	private function service() {
		return new VariantsTransfer(
			$this->variants,
			static fn() => 'twentytwentyfive',
			fn( $slug ) => $this->site->modes->modes()->has( (string) $slug ),
			fn( $kind, $slug ) => in_array( $kind . '|' . $slug, $this->custom, true ),
			static fn( $id ) => 11 === (int) $id ? 'cover' : ''
		);
	}

	/**
	 * Declares the print variants of the source site.
	 *
	 * @return void
	 */
	private function declare_print() {
		$print = $this->site->modes->modes()->get( 'print' );

		$this->variants->declare( $this->variants->template( 'section' ), $print, $this->variants->template( 'section-print' ) );
		$this->variants->declare( $this->variants->template( 'cover' ), $print, $this->variants->template( 'cover-print' ) );
		$this->variants->declare( $this->variants->part( 'item' ), $print, $this->variants->part( 'item-print' ) );
	}

	/**
	 * Removes every declaration, as on a site that has none.
	 *
	 * @return void
	 */
	private function clear() {
		foreach ( $this->site->statements->match( null, 'modes/has-variant' ) as $link ) {
			$this->site->statements->delete( $link );
		}

		foreach ( $this->site->statements->match( null, 'modes/has-part-variant' ) as $link ) {
			$this->site->statements->delete( $link );
		}
	}

	/**
	 * The slug of a reference to a template, for the assertions.
	 *
	 * @param EntityRef|null $ref Reference.
	 * @return string|null
	 */
	private function slug_of( $ref ) {
		return null === $ref ? null : \Otherguise\Modes\Template\TemplateRef::slug( $ref->id() );
	}

	/**
	 * The block holds slugs, kinds and modes, no id; a template of the database is reported.
	 *
	 * @return void
	 */
	public function test_export(): void {
		$this->declare_print();

		$this->custom = array( 'template_part|item-print', 'template|cover' );

		$block = $this->service()->export( array( 'g1' => 11 ) );

		$this->assertSame( 'twentytwentyfive', $block['theme'] );
		$this->assertCount( 3, $block['variants'] );
		$this->assertContains(
			array(
				'kind'    => 'template',
				'source'  => 'section',
				'variant' => 'section-print',
				'modes'   => array( 'print' ),
			),
			$block['variants']
		);
		$this->assertCount( 2, $block['notes'], 'The templates of the database are reported (the one used by a variant and the page template).' );
		$this->assertStringContainsString( 'cover', implode( ' ', $block['notes'] ) );
	}

	/**
	 * A site that has none gets them all; a second import changes nothing; a dry run writes nothing.
	 *
	 * @return void
	 */
	public function test_import_declares_and_is_idempotent(): void {
		$this->declare_print();

		$block = $this->service()->export( array() );

		$this->clear();

		$dry = $this->service()->import( $block, true, false );

		$this->assertSame( 3, $dry['declared'] );
		$this->assertSame( array(), $this->site->statements->match( null, 'modes/has-variant' ) );

		$done = $this->service()->import( $block, false, false );

		$this->assertTrue( $done['ok'] );
		$this->assertSame( 3, $done['declared'] );
		$this->assertCount( 2, $this->site->statements->match( null, 'modes/has-variant' ) );
		$this->assertCount( 1, $this->site->statements->match( null, 'modes/has-part-variant' ) );

		$again = $this->service()->import( $block, false, false );

		$this->assertSame( 0, $again['declared'] );
		$this->assertSame( 3, $again['same'] );
		$this->assertSame( array(), $again['removed'] );
	}

	/**
	 * Another variant in the same mode is replaced and journalled, the extra declarations of the theme are removed; `keep` leaves both; restore puts them back.
	 *
	 * @return void
	 */
	public function test_replacement_removal_and_restore(): void {
		$this->declare_print();

		$block = $this->service()->export( array() );

		$this->clear();

		$print = $this->site->modes->modes()->get( 'print' );

		$this->variants->declare( $this->variants->template( 'section' ), $print, $this->variants->template( 'section-other' ) );

		$this->variants->declare( $this->variants->template( 'cover-print' ), $print, $this->variants->template( 'cover' ) );

		$kept = $this->service()->import( $block, false, true );

		$this->assertSame( array(), $kept['removed'] );
		$this->assertCount( 1, $kept['failed'], 'A variant that cannot be replaced is reported.' );
		$this->assertSame( 'section-other', $this->slug_of( $this->variants->variant_of( $this->variants->template( 'section' ), $print ) ) );

		$report = $this->service()->import( $block, false, false );

		$this->assertSame( 1, $report['replaced'] );
		$this->assertCount( 2, $report['removed'], 'The replaced one and the extra one.' );
		$this->assertSame( 'section-print', $this->slug_of( $this->variants->variant_of( $this->variants->template( 'section' ), $print ) ) );
		$this->assertNull( $this->variants->variant_of( $this->variants->template( 'cover-print' ), $print ) );

		$back = $this->service()->restore( $report['removed'], false );

		$this->assertSame( 1, $back['restored'], 'The extra declaration comes back; the replaced one cannot (another variant is declared).' );
		$this->assertCount( 1, $back['skipped'] );
		$this->assertNotNull( $this->variants->variant_of( $this->variants->template( 'cover-print' ), $print ) );
	}

	/**
	 * Another theme, or a mode that does not exist here, stops the import before anything is written.
	 *
	 * @return void
	 */
	public function test_contradictions_stop_the_import(): void {
		$block          = array(
			'version'  => 1,
			'theme'    => 'other-theme',
			'variants' => array(
				array(
					'kind'    => 'template',
					'source'  => 'section',
					'variant' => 'section-print',
					'modes'   => array( 'nowhere' ),
				),
			),
		);
		$report         = $this->service()->import( $block, false, false );

		$this->assertFalse( $report['ok'] );
		$this->assertCount( 2, $report['conflicts'] );
		$this->assertSame( array(), $this->site->statements->match( null, 'modes/has-variant' ) );
	}

	/**
	 * The filters answer for the block `modes` only.
	 *
	 * @return void
	 */
	public function test_the_filters(): void {
		$wiring = new TransferWiring( fn() => $this->service() );

		$this->declare_print();

		$blocks = $wiring->blocks( array( 'index' => array() ), array( 'g1' => 11 ) );

		$this->assertArrayHasKey( 'modes', $blocks );
		$this->assertArrayHasKey( 'index', $blocks );
		$this->assertSame( 'kept', $wiring->import( 'kept', 'index', array(), array() ), 'Another block is left to its own module.' );
		$this->assertTrue( $wiring->import( null, 'modes', $blocks['modes'], array( 'check' => true ) )['ok'] );
		$this->assertSame( 'kept', $wiring->restore( 'kept', 'index', array(), array() ) );
	}
}
