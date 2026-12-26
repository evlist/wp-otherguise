<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Tests of the transfer of the index of some posts (slice 237c).
 *
 * @package Otherguise
 */

use Otherguise\Index\Mentions;
use Otherguise\Index\Module as IndexModule;
use Otherguise\Index\Observations;
use Otherguise\Index\Transfer\IndexTransfer;
use Otherguise\Triples\Entity\Literal;
use Otherguise\Triples\Entity\Ref;

require_once __DIR__ . '/support/class-otherguise-test-database-case.php';
require_once __DIR__ . '/support/class-otherguise-test-modes-site.php';
require_once __DIR__ . '/support/class-otherguise-test-memory-topics.php';
require_once __DIR__ . '/support/class-otherguise-test-memory-kinds.php';
require_once __DIR__ . '/support/class-otherguise-test-memory-designations.php';

/**
 * Two sites that share the statements of a database; each has its own memory stores of topics and motifs (the target's ids are shifted by dummies).
 *
 * @covers \Otherguise\Index\Transfer\IndexTransfer
 * @covers \Otherguise\Index\Transfer\TopicsWriter
 */
class IndexTransferDbTest extends Otherguise_Test_Database_Case {
	/**
	 * The statements.
	 *
	 * @var \Otherguise\Triples\Statements
	 */
	private $statements;

	/**
	 * The source topics.
	 *
	 * @var Otherguise_Test_Memory_Topics
	 */
	private $topics;

	/**
	 * The source motifs.
	 *
	 * @var Otherguise_Test_Memory_Designations
	 */
	private $designations;

	/**
	 * The target topics.
	 *
	 * @var Otherguise_Test_Memory_Topics
	 */
	private $target_topics;

	/**
	 * The target motifs.
	 *
	 * @var Otherguise_Test_Memory_Designations
	 */
	private $target_designations;

	/**
	 * Builds the two sites.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();

		Otherguise_Test_Memory_Kinds::install();
		otherguise_test_wp_objects( array( new WP_Post( 1 ), new WP_Post( 2 ), new WP_Post( 11 ), new WP_Post( 12 ) ) );

		$module = new IndexModule();
		$site   = new Otherguise_Test_Modes_Site(
			$this->wpdb,
			array(),
			array(
				static function ( $registry ) use ( $module ) {
					$module->register_predicates( $registry );
				},
			)
		);

		$this->statements          = $site->statements;
		$this->topics              = new Otherguise_Test_Memory_Topics();
		$this->designations        = new Otherguise_Test_Memory_Designations();
		$this->target_topics       = new Otherguise_Test_Memory_Topics();
		$this->target_designations = new Otherguise_Test_Memory_Designations();

		for ( $i = 0; $i < 30; $i++ ) {
			$this->target_topics->create( 'Dummy ' . $i, 'any', 0, 'approved', array( 'dummy:' . $i ) );
			$this->target_designations->create( 'dummy|' . $i, 'post/link', array() );
		}
	}

	/**
	 * The service on a site.
	 *
	 * @param bool $target The target site (otherwise the source).
	 * @return IndexTransfer
	 */
	private function service( $target ) {
		$statements = $this->statements;
		$topics     = $target ? $this->target_topics : $this->topics;
		$motifs     = $target ? $this->target_designations : $this->designations;

		return new IndexTransfer(
			static function () use ( $statements ) {
				return $statements;
			},
			$topics,
			$motifs,
			new Observations(
				static function () use ( $statements ) {
					return $statements;
				}
			)
		);
	}

	/**
	 * Fills the source: France > Albepierre, a motif assigned to it by hand, observed and mentioned by the posts 1 and 2.
	 *
	 * @return void
	 */
	private function source() {
		$france = $this->topics->create( 'France', 'country', 0, 'approved', array( 'wikidata:Q142', 'label:france' ) );
		$place  = $this->topics->create( 'Albepierre', 'commune', $france, 'approved', array( 'label:france/albepierre' ) );

		$this->topics->pin( $place, 'label:france/albepierre' );
		$this->topics->set_enrich_state( $place, array( 'state' => 'done' ) );
		$this->topics->set_kind( $place, 'commune', true );

		$motif = $this->designations->create( 'post/link|albepierre', 'post/link', array( 'label' => 'Albepierre' ) );

		$this->designations->set_state(
			$motif,
			'assigned',
			array(
				'topic' => $place,
				'why' => 'link',
			)
		);

		$observations = new Observations( fn() => $this->statements );

		$observations->assign( $motif, $place, Observations::HAND );

		foreach ( array( 1, 2 ) as $post ) {
			$seen = $this->statements->triple( Ref::post( $post ), Observations::OBSERVES, Ref::term( $motif ) );

			$this->statements->triple( $seen->as_entity(), 'index/source', new Literal( 'string', 'post/link' ) );
			$this->statements->triple( $seen->as_entity(), 'index/strength', new Literal( 'string', 'main' ) );
			$this->statements->triple( $seen->as_entity(), 'index/via', new Literal( 'string', 'post/link|v' . $post ) );
		}

		$mention = $this->statements->triple( Ref::post( 1 ), Mentions::MENTIONS, Ref::term( $place ) );

		$this->statements->triple( $mention->as_entity(), 'index/source', new Literal( 'string', 'post/link' ) );
		$this->statements->triple( $mention->as_entity(), 'index/strength', new Literal( 'string', 'main' ) );
	}

	/**
	 * The block, as a file would give it back.
	 *
	 * @return array<string, mixed>
	 */
	private function block() {
		return json_decode(
			(string) wp_json_encode(
				$this->service( false )->export(
					array(
						'g1' => 1,
						'g2' => 2,
					)
				)
			),
			true
		);
	}

	/**
	 * The block names no id of the source.
	 *
	 * @return void
	 */
	public function test_the_block_holds_identities_not_ids(): void {
		$this->source();

		$block = $this->block();

		$this->assertCount( 2, $block['topics'] );
		$this->assertSame( 't1', $block['topics'][0]['ref'], 'Parents first.' );
		$this->assertSame( 't1', $block['topics'][1]['parent'] );
		$this->assertSame( 'post/link|albepierre', $block['motifs'][0]['key'] );
		$this->assertCount( 2, $block['observations'] );
		$this->assertCount( 1, $block['mentions'] );
		$this->assertSame( 'hand', $block['assignments'][0]['by'] );
		$this->assertSame( array( 'label:france/albepierre' ), $block['topics'][1]['pinned'] );
		$this->assertNotContains( 101, array_column( $block['topics'], 'id' ) );
	}

	/**
	 * The index is rebuilt on the target: topics with their parent, motif, assignment, observations and mentions with their qualifiers.
	 *
	 * @return void
	 */
	public function test_the_import_rebuilds_the_index(): void {
		$this->source();

		$report = $this->service( true )->import(
			$this->block(),
			array(
				'g1' => 11,
				'g2' => 12,
			),
			false,
			false
		);

		$this->assertTrue( $report['ok'] );
		$this->assertSame( array( 'France', 'Albepierre' ), $report['topics_created'] );
		$this->assertSame( array( 'post/link|albepierre' ), $report['motifs_created'] );

		$place = $this->target_topics->with_key( 'label:france/albepierre' )[0];
		$this->assertSame( $this->target_topics->with_key( 'wikidata:Q142' )[0], $this->target_topics->get( $place )['parent'] );
		$this->assertTrue( $this->target_topics->get( $place )['kind_by_hand'] );
		$this->assertSame( $place, $this->target_topics->pinned( 'label:france/albepierre' ) );
		$this->assertSame( array( 'state' => 'done' ), $this->target_topics->enrich_state( $place ) );

		$motif      = $this->target_designations->find( 'post/link|albepierre' );
		$assignment = ( new Observations( fn() => $this->statements ) )->assignment( $motif );

		$this->assertSame(
			array(
				'topic' => $place,
				'by' => 'hand',
			),
			$assignment
		);

		$seen = $this->statements->match( Ref::post( 12 ), Observations::OBSERVES );

		$this->assertCount( 1, $seen );
		$this->assertSame( (string) $motif, (string) $seen[0]->object()->id() );

		$qualifiers = $this->statements->qualifications_of( $seen );

		$this->assertSame( 'post/link|v2', $qualifiers[ $seen[0]->id() ]['index/via'][0]->object()->key() );
		$this->assertCount( 1, $this->statements->match( Ref::post( 11 ), Mentions::MENTIONS ) );
	}

	/**
	 * A second import changes nothing, and a dry run writes nothing.
	 *
	 * @return void
	 */
	public function test_it_can_be_run_twice_and_dry(): void {
		$this->source();

		$block = $this->block();
		$ids   = array(
			'g1' => 11,
			'g2' => 12,
		);
		$dry   = $this->service( true )->import( $block, $ids, true, false );

		$this->assertSame( array(), $this->target_topics->with_key( 'wikidata:Q142' ) );
		$this->assertCount( 2, $dry['topics_created'] );
		$this->assertSame( array(), $this->statements->match( Ref::post( 11 ), Observations::OBSERVES ) );

		$this->service( true )->import( $block, $ids, false, false );

		$again = $this->service( true )->import( $block, $ids, false, false );

		$this->assertSame( array(), $again['topics_created'] );
		$this->assertSame( array(), $again['topics_updated'] );
		$this->assertSame( array(), $again['motifs_created'] );
		$this->assertSame( array(), $again['removed'] );
		$this->assertSame( array(), $again['failed'] );
		$this->assertCount( 1, $this->statements->match( Ref::post( 12 ), Observations::OBSERVES ) );
	}

	/**
	 * Two keys of one topic that find two topics here stop the import before anything is written.
	 *
	 * @return void
	 */
	public function test_a_conflict_of_keys_stops_the_import(): void {
		$this->source();

		$this->target_topics->create( 'Some France', 'country', 0, 'approved', array( 'wikidata:Q142' ) );
		$this->target_topics->create( 'Other France', 'country', 0, 'approved', array( 'label:france' ) );

		$report = $this->service( true )->import(
			$this->block(),
			array(
				'g1' => 11,
				'g2' => 12,
			),
			false,
			false
		);

		$this->assertFalse( $report['ok'] );
		$this->assertCount( 1, $report['conflicts'] );
		$this->assertSame( 0, $this->target_designations->find( 'post/link|albepierre' ) );
	}

	/**
	 * A motif that exists with another evidence (a reading made one) gets the evidence of the file (slice 237g).
	 *
	 * @return void
	 */
	public function test_an_existing_motif_gets_the_evidence_of_the_file(): void {
		$this->source();

		$id = $this->target_designations->create(
			'post/link|albepierre',
			'post/link',
			array(
				'kind'   => 'any',
				'levels' => array( 'x' ),
			)
		);

		$report = $this->service( true )->import(
			$this->block(),
			array(
				'g1' => 11,
				'g2' => 12,
			),
			false,
			false
		);

		$this->assertSame( array( 'post/link|albepierre' ), $report['motifs_updated'] );
		$this->assertSame( array( 'label' => 'Albepierre' ), $this->target_designations->get( $id )['evidence'] );
	}

	/**
	 * A topic that exists is updated to what the file says.
	 *
	 * @return void
	 */
	public function test_an_existing_topic_is_updated(): void {
		$this->source();

		$france = $this->target_topics->create( 'Frankreich', 'country', 0, 'ambiguous', array( 'wikidata:Q142' ) );
		$report = $this->service( true )->import(
			$this->block(),
			array(
				'g1' => 11,
				'g2' => 12,
			),
			false,
			false
		);

		$this->assertSame( array( 'France' ), $report['topics_updated'] );
		$this->assertSame( 'France', $this->target_topics->get( $france )['label'] );
		$this->assertSame( 'approved', $this->target_topics->get( $france )['status'] );
		$this->assertContains( 'label:france', $this->target_topics->get( $france )['keys'] );
	}

	/**
	 * What the target has for the posts and the file has not is removed, journalled, and can be put back; --keep keeps it.
	 *
	 * @return void
	 */
	public function test_extra_index_state_is_removed_and_restored(): void {
		$this->source();

		$block = $this->block();
		$ids   = array(
			'g1' => 11,
			'g2' => 12,
		);

		$this->service( true )->import( $block, $ids, false, false );

		$extra_topic = $this->target_topics->create( 'Extra', 'any', 0, 'approved', array( 'label:extra' ) );
		$extra_motif = $this->target_designations->create( 'post/link|extra', 'post/link', array() );
		$seen        = $this->statements->triple( Ref::post( 11 ), Observations::OBSERVES, Ref::term( $extra_motif ) );

		$this->statements->triple( $seen->as_entity(), 'index/source', new Literal( 'string', 'post/link' ) );
		$this->statements->triple( Ref::post( 11 ), Mentions::MENTIONS, Ref::term( $extra_topic ) );

		$kept = $this->service( true )->import( $block, $ids, false, true );

		$this->assertSame( array(), $kept['removed'] );
		$this->assertCount( 2, $this->statements->match( Ref::post( 11 ), Observations::OBSERVES ) );

		$dry = $this->service( true )->import( $block, $ids, true, false );

		$this->assertCount( 2, $dry['removed'] );
		$this->assertCount( 2, $this->statements->match( Ref::post( 11 ), Observations::OBSERVES ) );

		$report = $this->service( true )->import( $block, $ids, false, false );

		$this->assertCount( 2, $report['removed'] );
		$this->assertCount( 1, $this->statements->match( Ref::post( 11 ), Observations::OBSERVES ) );
		$this->assertCount( 1, $this->statements->match( Ref::post( 11 ), Mentions::MENTIONS ) );

		$back = $this->service( true )->restore( $report['removed'], $ids, false );

		$this->assertSame( 2, $back['restored'] );
		$this->assertCount( 2, $this->statements->match( Ref::post( 11 ), Observations::OBSERVES ) );
		$this->assertCount( 2, $this->statements->match( Ref::post( 11 ), Mentions::MENTIONS ) );
	}

	/**
	 * While the transfer writes a post, the saved posts are not read again; pauses nest (slice 237g).
	 *
	 * @return void
	 */
	public function test_the_reading_is_paused_while_the_transfer_writes(): void {
		$this->assertFalse( \Otherguise\Index\Reading::paused() );

		\Otherguise\Index\Reading::pause();
		\Otherguise\Index\Reading::pause();
		\Otherguise\Index\Reading::resume();

		$this->assertTrue( \Otherguise\Index\Reading::paused() );

		\Otherguise\Index\Reading::resume();
		\Otherguise\Index\Reading::resume();

		$this->assertFalse( \Otherguise\Index\Reading::paused() );
	}
}
