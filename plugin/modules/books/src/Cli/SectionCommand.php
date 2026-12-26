<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * WP-CLI: the sections.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Cli;

use Otherguise\Books\Section\SectionException;
use Otherguise\Books\Section\Sections;
use Otherguise\Books\Transfer\SectionTransfer;

defined( 'ABSPATH' ) || exit;

/**
 * `wp otherguise books section list|show|add|remove` (slice 223): the same rules as the REST routes; a command line has no logged-in user,
 * so the posts are those of a store that does not ask the capabilities. Each command can be run twice.
 */
final class SectionCommand {
	private const PAGE = 50;
	private const CAP  = 1000;

	/**
	 * The sections.
	 *
	 * @var Sections
	 */
	private $sections;

	/**
	 * Moves a section to another site (slice 236).
	 *
	 * @var SectionTransfer|null
	 */
	private $transfer;

	/**
	 * Prints a line.
	 *
	 * @var callable
	 */
	private $log;

	/**
	 * Prints a success.
	 *
	 * @var callable
	 */
	private $success;

	/**
	 * Stops with an error.
	 *
	 * @var callable
	 */
	private $fail;

	/**
	 * Builds the command.
	 *
	 * @param Sections             $sections The sections (with a store that trusts the command line).
	 * @param callable|null        $log      Default `WP_CLI::log`.
	 * @param callable|null        $success  Default `WP_CLI::success`.
	 * @param callable|null        $fail     Default `WP_CLI::error`.
	 * @param SectionTransfer|null $transfer The transfer of a section (the commands `export`, `check`, `import`, `unimport`).
	 */
	public function __construct( Sections $sections, $log = null, $success = null, $fail = null, ?SectionTransfer $transfer = null ) {
		$this->transfer = $transfer;
		$this->sections = $sections;
		$this->log      = $log ?? array( 'WP_CLI', 'log' );
		$this->success  = $success ?? array( 'WP_CLI', 'success' );
		$this->fail     = $fail ?? array( 'WP_CLI', 'error' );
	}

	/**
	 * Lists the sections.
	 *
	 * ## OPTIONS
	 *
	 * [--search=<text>]
	 * : Only the sections that match.
	 *
	 * [--format=<format>]
	 * : `table` (default) or `json`.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function list( $args, $assoc_args ) {
		unset( $args );

		$format = $assoc_args['format'] ?? 'table';

		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			( $this->fail )( '--format: table or json.' );
			return;
		}

		$rows  = array();
		$page  = 1;
		$total = 0;

		do {
			$found = $this->sections->search( (string) ( $assoc_args['search'] ?? '' ), $page, self::PAGE );

			foreach ( $found['items'] as $info ) {
				$rows[] = array(
					'id'       => $info['id'],
					'title'    => $info['title'],
					'status'   => $info['status'],
					'contains' => count( $this->sections->order( $info['id'] ) ),
				);
			}

			$total += count( $found['items'] );
			++$page;
		} while ( $total < $found['total'] && array() !== $found['items'] && $page <= self::CAP / self::PAGE );

		if ( 'json' === $format ) {
			( $this->log )( (string) wp_json_encode( $rows ) );
			return;
		}

		foreach ( $rows as $row ) {
			( $this->log )( implode( "\t", $row ) );
		}
	}

	/**
	 * Shows the contents of a section, in order.
	 *
	 * ## OPTIONS
	 *
	 * <section>
	 * : Id of the section.
	 *
	 * [--format=<format>]
	 * : `table` (default) or `json`.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function show( $args, $assoc_args ) {
		$id     = $this->id( $args[0] ?? null );
		$format = $assoc_args['format'] ?? 'table';

		if ( null === $this->sections->describe( $id ) ) {
			( $this->fail )( 'This post does not exist.' );
			return;
		}

		if ( ! in_array( $format, array( 'table', 'json' ), true ) ) {
			( $this->fail )( '--format: table or json.' );
			return;
		}

		$state = $this->sections->state( $id );

		if ( 'json' === $format ) {
			( $this->log )( (string) wp_json_encode( $state ) );
			return;
		}

		foreach ( $state['contents'] as $rank => $info ) {
			( $this->log )( implode( "\t", array( $rank + 1, $info['id'], $info['date'], $info['status'], null === $info['pinned'] ? '' : 'pinned', $info['title'] ) ) );
		}
	}

	/**
	 * Adds posts to a section, by id or by selection.
	 *
	 * ## OPTIONS
	 *
	 * <section>
	 * : Id of the section.
	 *
	 * [<ids>...]
	 * : Ids of the posts (separated by spaces or commas).
	 *
	 * [--search=<text>]
	 * : Select the posts that match.
	 *
	 * [--from=<date>]
	 * : Select the posts from this date (`Y-m-d`).
	 *
	 * [--to=<date>]
	 * : Select the posts up to this date (`Y-m-d`).
	 *
	 * [--status=<statuses>]
	 * : Statuses of the selected posts, separated by commas (default `publish`).
	 *
	 * [--dry-run]
	 * : Say what would be added.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function add( $args, $assoc_args ) {
		$section = $this->id( $args[0] ?? null );
		$ids     = $this->ids( array_slice( $args, 1 ) );
		$select  = isset( $assoc_args['search'] ) || isset( $assoc_args['from'] ) || isset( $assoc_args['to'] );

		if ( array() === $ids && ! $select ) {
			( $this->fail )( 'Give ids, or --search, --from and --to.' );
			return;
		}

		try {
			if ( $select ) {
				$ids = array_merge( $ids, $this->selected( $section, $assoc_args ) );
			}

			$ids = array_values( array_unique( $ids ) );

			if ( ! empty( $assoc_args['dry-run'] ) ) {
				( $this->log )( sprintf( 'Would add %d post(s) to section %d.', count( $ids ), $section ) );
				return;
			}

			$added   = 0;
			$already = 0;
			$skipped = array();

			foreach ( array_chunk( $ids, Sections::MAX_BATCH ) as $batch ) {
				$report   = $this->sections->add( $section, $batch );
				$added   += count( $report['added'] );
				$already += count( $report['already'] );
				$skipped += $report['skipped'];
			}
		} catch ( SectionException $refusal ) {
			( $this->fail )( $refusal->getMessage() );
			return;
		}

		foreach ( $skipped as $id => $reason ) {
			( $this->log )( sprintf( 'Skipped %d: %s.', $id, $reason ) );
		}

		( $this->success )( sprintf( '%d added, %d already there, %d skipped.', $added, $already, count( $skipped ) ) );
	}

	/**
	 * Takes posts out of a section.
	 *
	 * ## OPTIONS
	 *
	 * <section>
	 * : Id of the section.
	 *
	 * <ids>...
	 * : Ids of the posts.
	 *
	 * [--dry-run]
	 * : Say what would be removed.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function remove( $args, $assoc_args ) {
		$section = $this->id( $args[0] ?? null );
		$ids     = $this->ids( array_slice( $args, 1 ) );

		if ( array() === $ids ) {
			( $this->fail )( 'Give the ids of the posts to remove.' );
			return;
		}

		$inside  = $this->sections->order( $section );
		$present = array_values( array_intersect( $ids, $inside ) );

		if ( ! empty( $assoc_args['dry-run'] ) ) {
			( $this->log )( sprintf( 'Would remove %d post(s) from section %d.', count( $present ), $section ) );
			return;
		}

		try {
			foreach ( $present as $id ) {
				$this->sections->remove( $section, $id );
			}
		} catch ( SectionException $refusal ) {
			( $this->fail )( $refusal->getMessage() );
			return;
		}

		( $this->success )( sprintf( '%d removed, %d were not in the section.', count( $present ), count( $ids ) - count( $present ) ) );
	}

	/**
	 * The ids of the posts selected by search and dates, not yet in the section (at most `CAP`).
	 *
	 * @param int   $section    Id of the section.
	 * @param array $assoc_args Named arguments.
	 * @return int[]
	 * @throws SectionException When the section is refused.
	 */
	private function selected( $section, array $assoc_args ) {
		$ids  = array();
		$page = 1;

		do {
			$found = $this->sections->candidates(
				$section,
				array(
					'search'   => (string) ( $assoc_args['search'] ?? '' ),
					'after'    => (string) ( $assoc_args['from'] ?? '' ),
					'before'   => (string) ( $assoc_args['to'] ?? '' ),
					'statuses' => array_filter( array_map( 'trim', explode( ',', (string) ( $assoc_args['status'] ?? 'publish' ) ) ) ),
					'page'     => $page,
					'per_page' => self::PAGE,
				)
			);

			foreach ( $found['items'] as $info ) {
				if ( ! $info['in_section'] ) {
					$ids[] = $info['id'];
				}
			}

			++$page;
		} while ( array() !== $found['items'] && $page <= self::CAP / self::PAGE && ( $page - 1 ) * self::PAGE < $found['total'] );

		return $ids;
	}

	/**
	 * Reads an id.
	 *
	 * @param mixed $value Value.
	 * @return int
	 */
	private function id( $value ) {
		if ( ! is_string( $value ) || ! ctype_digit( $value ) || (int) $value <= 0 ) {
			( $this->fail )( 'The section is the id of a post.' );

			return 0;
		}

		return (int) $value;
	}

	/**
	 * Reads ids given separated by spaces or commas.
	 *
	 * @param array $values Arguments.
	 * @return int[]
	 */
	private function ids( array $values ) {
		$ids = array();

		foreach ( $values as $value ) {
			foreach ( explode( ',', (string) $value ) as $part ) {
				$part = trim( $part );

				if ( '' !== $part && ctype_digit( $part ) && (int) $part > 0 ) {
					$ids[ (int) $part ] = (int) $part;
				}
			}
		}

		return array_values( $ids );
	}

	/**
	 * Writes a section, its units and their relations to a file, to move them to another site (slice 236).
	 *
	 * ## OPTIONS
	 *
	 * <section>
	 * : Id or slug of the section.
	 *
	 * --to=<file>
	 * : The file to write (JSON).
	 *
	 * [--force]
	 * : Replace the file when it exists.
	 *
	 * [--with-projects]
	 * : Also export the book projects whose root is the section, and their printer profiles (by default only references).
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function export( $args, $assoc_args ) {
		if ( null === $this->transfer ) {
			( $this->fail )( 'The transfer of a section is not available here.' );
			return;
		}

		$done = $this->transfer->export( (string) ( $args[0] ?? '' ), (string) ( $assoc_args['to'] ?? '' ), isset( $assoc_args['force'] ), isset( $assoc_args['with-projects'] ) );

		if ( ! $done['ok'] ) {
			( $this->fail )( $done['error'] );
			return;
		}

		( $this->log )( 'Uid: ' . $done['uid'] );

		foreach ( array(
			'meta_left'   => 'Meta left out (not on the allow-list)',
			'skipped'     => 'Relations left out (no name without an id of this site)',
			'absolute'    => 'Absolute addresses of this site still in the text',
			'block_notes' => 'To check',
		) as $key => $label ) {
			if ( array() !== $done[ $key ] ) {
				( $this->log )( $label . ': ' . implode( ', ', array_map( 'strval', $done[ $key ] ) ) );
			}
		}

		foreach ( $done['unknown'] as $lost ) {
			( $this->log )( 'An id that is not an attachment, in a block of ' . $lost['post'] . ': ' . $lost['id'] );
		}

		( $this->success )( sprintf( '%d post(s), %d relation(s), %d attachment(s), %d project reference(s) written to %s.', $done['posts'], $done['relations'], $done['attachments'], $done['projects'], $done['file'] ) );
	}

	/**
	 * Says what a section file would do on this site, and writes nothing.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The file written by `export`.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function check( $args, $assoc_args ) {
		unset( $assoc_args );

		$this->walk( (string) ( $args[0] ?? '' ), true, '' );
	}

	/**
	 * Imports a section file: the posts (parents first), their meta and terms, the relations. Can be run twice.
	 *
	 * ## OPTIONS
	 *
	 * <file>
	 * : The file written by `export`.
	 *
	 * [--status=<status>]
	 * : Status of the posts that are created (default: the status of the file). A post that exists keeps its status.
	 *
	 * [--dry-run]
	 * : Say what would be done, write nothing. The exit code is not zero when the real import would be refused.
	 *
	 * [--keep-extra]
	 * : Do not remove the relations (media, structure) that this site has for the posts of the file and the file has not. By default they are removed and written to a journal.
	 *
	 * [--journal=<file>]
	 * : Where to write what is removed (default: next to the file). `restore-relations` puts it back.
	 *
	 * [--allow-missing-media]
	 * : Go on although a media file of the file is nowhere on this site (the import is refused otherwise: the PDF would not be the same).
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function import( $args, $assoc_args ) {
		$this->walk( (string) ( $args[0] ?? '' ), isset( $assoc_args['dry-run'] ), (string) ( $assoc_args['status'] ?? '' ), isset( $assoc_args['allow-missing-media'] ), isset( $assoc_args['keep-extra'] ), (string) ( $assoc_args['journal'] ?? '' ) );
	}

	/**
	 * Runs a check or an import and prints its report.
	 *
	 * @param string $file   The file.
	 * @param bool   $dry    Write nothing.
	 * @param string $status Status of the new posts.
	 * @param bool   $allow  Go on although a media file is missing.
	 * @param bool   $keep   Keep the extra relations.
	 * @param string $journal The journal file.
	 * @return void
	 */
	private function walk( $file, $dry, $status, $allow = false, $keep = false, $journal = '' ) {
		if ( null === $this->transfer ) {
			( $this->fail )( 'The transfer of a section is not available here.' );
			return;
		}

		$done = $this->transfer->import(
			$file,
			$dry,
			$status,
			array(
				'allow_missing_media' => $allow,
				'keep_extra'          => $keep,
				'journal'             => $journal,
			)
		);

		if ( isset( $done['uid'] ) ) {
			( $this->log )( 'Uid: ' . $done['uid'] );
		}

		foreach ( array(
			'conflicts'           => 'The file and this site contradict each other',
			'renamed'             => 'Posts that the guid finds under another slug',
			'registered'          => 'Media files registered in the library',
			'diverged'            => 'Modified on this site after the last synchronisation (their content is replaced, the old one stays a revision)',
			'missing_attachments' => 'Media files that exist nowhere on this site (nothing is copied)',
			'missing_parents'     => 'Posts whose parent is not found',
			'unmapped_ids'        => 'Ids in blocks that match no attachment of the file',
			'terms_created'       => 'Terms ' . ( $dry ? 'to create' : 'created' ),
			'skipped_relations'   => 'Relations left out (an end is missing)',
			'failed_relations'    => 'Relations that failed',
			'absolute'            => 'Absolute addresses still in the text',
			'blocks_unread'       => 'Blocks of the file that nothing here can read (not written)',
			'missing_projects'    => 'Projects of the section that this site does not have (export with --with-projects to move them)',
		) as $key => $label ) {
			if ( array() !== ( $done[ $key ] ?? array() ) ) {
				( $this->log )( $label . ': ' . implode( '; ', array_map( 'strval', $done[ $key ] ) ) );
			}
		}

		foreach ( (array) ( $done['blocks'] ?? array() ) as $name => $block ) {
			if ( isset( $block['declared'] ) ) {
				( $this->log )( sprintf( 'Block %s: %d variant(s) to declare (%d replaced), %d already the same', $name, (int) $block['declared'], (int) $block['replaced'], (int) $block['same'] ) );

				foreach ( (array) ( $block['failed'] ?? array() ) as $failure ) {
					( $this->log )( 'Block ' . $name . ' failed: ' . $failure );
				}

				continue;
			}

			( $this->log )(
				sprintf(
					'Block %s: %d topic(s) to create, %d to update, %d motif(s) to create, %d to update, %d observation(s), %d mention(s), %d assignment(s) changed',
					$name,
					count( (array) ( $block['topics_created'] ?? array() ) ),
					count( (array) ( $block['topics_updated'] ?? array() ) ),
					count( (array) ( $block['motifs_created'] ?? array() ) ),
					count( (array) ( $block['motifs_updated'] ?? array() ) ),
					(int) ( $block['observations'] ?? 0 ),
					(int) ( $block['mentions'] ?? 0 ),
					(int) ( $block['assignments'] ?? 0 )
				)
			);

			foreach ( (array) ( $block['failed'] ?? array() ) as $failure ) {
				( $this->log )( 'Block ' . $name . ' failed: ' . $failure );
			}
		}

		foreach ( (array) ( $done['block_removed'] ?? array() ) as $name => $records ) {
			foreach ( $records as $record ) {
				( $this->log )( ( $dry ? 'Would remove: ' : 'Removed: ' ) . $name . ': ' . $record['label'] );
			}
		}

		foreach ( (array) ( $done['removed'] ?? array() ) as $record ) {
			( $this->log )( ( $dry ? 'Would remove: ' : 'Removed: ' ) . $record['label'] );
		}

		if ( isset( $done['journal'] ) ) {
			( $this->log )( 'Journal of the removals (wp otherguise books section restore-relations): ' . $done['journal'] );
		}

		if ( isset( $done['journal_error'] ) ) {
			( $this->log )( $done['journal_error'] );
		}

		if ( ! $done['ok'] ) {
			( $this->fail )( $done['error'] );
			return;
		}

		( $this->success )(
			sprintf(
				'%s%d post(s) to create, %d to update, %d unchanged; %d relation(s).',
				$dry ? '[dry run, nothing written] ' : '',
				count( $done['created'] ),
				count( $done['updated'] ),
				count( $done['same'] ),
				$done['relations']
			)
		);
	}

	/**
	 * Takes out of the site what an import created (to the trash). Can be run twice.
	 *
	 * ## OPTIONS
	 *
	 * <file|uid>
	 * : The file written by `export`, or the uid that `import` printed.
	 *
	 * [--dry-run]
	 * : Say what would be taken out.
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function unimport( $args, $assoc_args ) {
		if ( null === $this->transfer ) {
			( $this->fail )( 'The transfer of a section is not available here.' );
			return;
		}

		$dry  = isset( $assoc_args['dry-run'] );
		$done = $this->transfer->unimport( (string) ( $args[0] ?? '' ), $dry );

		if ( ! $done['ok'] ) {
			( $this->fail )( $done['error'] );
			return;
		}

		foreach ( $done['posts'] as $id => $title ) {
			( $this->log )( ( $dry ? 'Would trash ' : 'Trashed ' ) . $id . ' ' . $title );
		}

		( $this->success )( sprintf( '%s%d post(s) of the import %s %s.', $dry ? '[dry run, nothing changed] ' : '', count( $done['posts'] ), $done['uid'], $dry ? 'to take out' : 'taken out' ) );
	}

	/**
	 * Puts back the relations that a journal of an import says were removed. Can be run twice.
	 *
	 * ## OPTIONS
	 *
	 * <journal>
	 * : The journal that `import` wrote.
	 *
	 * [--dry-run]
	 * : Say what would be put back.
	 *
	 * @subcommand restore-relations
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function restore_relations( $args, $assoc_args ) {
		if ( null === $this->transfer ) {
			( $this->fail )( 'The transfer of a section is not available here.' );
			return;
		}

		$dry  = isset( $assoc_args['dry-run'] );
		$done = $this->transfer->restore_relations( (string) ( $args[0] ?? '' ), $dry );

		if ( ! $done['ok'] ) {
			( $this->fail )( $done['error'] );
			return;
		}

		foreach ( $done['skipped'] as $label ) {
			( $this->log )( 'Left out (an end is missing here): ' . $label );
		}

		( $this->success )( sprintf( '%s%d relation(s) %s.', $dry ? '[dry run, nothing written] ' : '', $done['restored'], $dry ? 'to put back' : 'put back' ) );
	}
}
