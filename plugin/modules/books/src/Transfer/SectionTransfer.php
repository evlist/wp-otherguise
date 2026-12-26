<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The transfer of a section between two sites: the commands' service.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

use Otherguise\Books\Section\Sections;

defined( 'ABSPATH' ) || exit;

/**
 * What the commands `wp otherguise books section export|check|import|unimport` use (slice 236): it reads and writes the file, and leaves the work to the exporter and the
 * importer. Each answer is an array with `ok` and, when it is not, an `error`; the commands print it.
 */
final class SectionTransfer {
	public const JOURNAL = 'otherguise-books-import-journal';

	/**
	 * The sections.
	 *
	 * @var Sections
	 */
	private $sections;

	/**
	 * Gives the service of the statements.
	 *
	 * @var callable
	 */
	private $statements;

	/**
	 * The site.
	 *
	 * @var TransferSite
	 */
	private $site;

	/**
	 * Builds the service.
	 *
	 * @param Sections     $sections   The sections.
	 * @param callable     $statements Gives the `Statements` service.
	 * @param TransferSite $site       The site.
	 */
	public function __construct( Sections $sections, $statements, TransferSite $site ) {
		$this->sections   = $sections;
		$this->statements = $statements;
		$this->site       = $site;
	}

	/**
	 * The service on WordPress.
	 *
	 * @param Sections $sections The sections (with a store that trusts the command line).
	 * @return self
	 */
	public static function on_wordpress( Sections $sections ) {
		return new self(
			$sections,
			static function () {
				return \Otherguise\Core\Modules::get( 'triples' )->statements();
			},
			new WordPressTransferSite()
		);
	}

	/**
	 * Exports a section to a file.
	 *
	 * @param string $reference An id or a slug.
	 * @param string $path      The file to write.
	 * @param bool   $force     Replace a file that exists.
	 * @param bool   $with_projects Also export the projects of the section and their profiles.
	 * @return array<string, mixed>
	 */
	public function export( $reference, $path, $force = false, $with_projects = false ) {
		$id = $this->site->resolve( (string) $reference );

		if ( $id <= 0 ) {
			return $this->refusal( 'There is no post "' . $reference . '".' );
		}

		if ( '' === (string) $path ) {
			return $this->refusal( 'The option --to=<file> is needed.' );
		}

		if ( file_exists( $path ) && ! $force ) {
			return $this->refusal( $path . ' exists: add --force to replace it.' );
		}

		$result = ( new SectionExporter( $this->sections, $this->statements, $this->site ) )->export( $id, (bool) $with_projects );

		if ( null === $result ) {
			return $this->refusal( 'The post ' . $id . ' is not a section.' );
		}

		$json = wp_json_encode( $result['document'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( ! is_string( $json ) || false === file_put_contents( $path, $json . "\n" ) ) {
			return $this->refusal( 'The file ' . $path . ' cannot be written.' );
		}

		return array_merge(
			array(
				'ok'   => true,
				'file' => $path,
				'uid'  => $result['document']['uid'],
			),
			$result['report']
		);
	}

	/**
	 * Takes out of the site what an import created: the posts that carry its uid go to the trash (a post that the import only updated is not touched: its
	 * previous content is a revision). The relations are left (the trash can be emptied back).
	 *
	 * @param string $what A file written by `export`, or the uid of an import.
	 * @param bool   $dry  Take nothing out.
	 * @return array<string, mixed>
	 */
	public function unimport( $what, $dry = false ) {
		$uid = (string) $what;

		if ( is_file( $uid ) ) {
			$document = json_decode( (string) file_get_contents( $uid ), true );
			$problem  = SectionImporter::problem( $document );

			if ( '' !== $problem ) {
				return $this->refusal( $problem );
			}

			$uid = (string) $document['uid'];
		}

		if ( 1 !== preg_match( '/^[0-9a-f]{16}$/', $uid ) ) {
			return $this->refusal( 'A file written by export, or the uid of an import (16 hexadecimal characters), is needed.' );
		}

		return ( new SectionImporter( $this->statements, $this->site ) )->undo( $uid, (bool) $dry );
	}

	/**
	 * Says what a file would do on this site, and writes nothing.
	 *
	 * @param string $path The file.
	 * @return array<string, mixed>
	 */
	public function check( $path ) {
		return $this->read_file( (string) $path, true, '', array() );
	}

	/**
	 * Imports a file: its posts, their meta, terms and relations.
	 *
	 * @param string               $path   The file.
	 * @param bool                 $dry    Write nothing.
	 * @param string               $status Status of the posts that are created ('' for the status of the file).
	 * @param array<string, mixed> $options `allow_missing_media`, `keep_extra`, `journal` (file).
	 * @return array<string, mixed>
	 */
	public function import( $path, $dry = false, $status = '', array $options = array() ) {
		if ( '' !== $status && ! in_array( $status, array( 'draft', 'pending', 'private', 'publish', 'future' ), true ) ) {
			return $this->refusal( '--status: draft, pending, private, publish or future.' );
		}

		return $this->read_file( (string) $path, (bool) $dry, $status, $options );
	}

	/**
	 * Reads the file and walks it.
	 *
	 * @param string               $path   The file.
	 * @param bool                 $dry    Write nothing.
	 * @param string               $status Status of the posts that are created.
	 * @param array<string, mixed> $options `allow_missing_media`, `keep_extra`, `journal` (file).
	 * @return array<string, mixed>
	 */
	private function read_file( $path, $dry, $status, array $options ) {
		if ( '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $this->refusal( 'The file "' . $path . '" cannot be read.' );
		}

		$document = json_decode( (string) file_get_contents( $path ), true );
		$problem  = SectionImporter::problem( $document );

		if ( '' !== $problem ) {
			return $this->refusal( $problem );
		}

		$report = ( new SectionImporter( $this->statements, $this->site ) )->run( $document, $dry, $status, $options );

		$blocks_removed = array_filter( (array) ( $report['block_removed'] ?? array() ) );

		if ( $report['ok'] && ! $dry && ( array() !== $report['removed'] || array() !== $blocks_removed ) ) {
			$journal = '' !== (string) ( $options['journal'] ?? '' ) ? (string) $options['journal'] : $path . '.journal-' . gmdate( 'Ymd\THis' ) . '.json';
			$json    = wp_json_encode(
				array(
					'format'  => self::JOURNAL,
					'version' => 1,
					'uid'     => (string) $document['uid'],
					'removed' => $report['removed'],
					'blocks'  => $blocks_removed,
				),
				JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			);

			if ( ! is_string( $json ) || false === file_put_contents( $journal, $json . "\n" ) ) {
				$report['journal_error'] = 'The journal ' . $journal . ' cannot be written: the relations are removed and cannot be put back from it.';
			} else {
				$report['journal'] = $journal;
			}
		}

		return $report;
	}

	/**
	 * Puts back the relations that a journal says an import removed.
	 *
	 * @param string $path The journal.
	 * @param bool   $dry  Write nothing.
	 * @return array<string, mixed>
	 */
	public function restore_relations( $path, $dry = false ) {
		if ( '' === (string) $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $this->refusal( 'The journal "' . $path . '" cannot be read.' );
		}

		$journal = json_decode( (string) file_get_contents( $path ), true );

		if ( ! is_array( $journal ) || self::JOURNAL !== ( $journal['format'] ?? '' ) || 1 !== ( $journal['version'] ?? 0 ) ) {
			return $this->refusal( 'This is not a journal of an import (format "' . self::JOURNAL . '").' );
		}

		$done = ( new RelationSync( $this->statements, $this->site ) )->restore( $journal, (bool) $dry );

		foreach ( (array) ( $journal['blocks'] ?? array() ) as $name => $records ) {
			$ids = array();

			foreach ( (array) $records as $record ) {
				$guid = (string) ( $record['post'] ?? '' );

				if ( '' !== $guid ) {
					$ids[ $guid ] = $this->site->find( $guid );
				}
			}

			$answer = apply_filters(
				'books_transfer_restore_block',
				null,
				(string) $name,
				(array) $records,
				array(
					'ids' => $ids,
					'dry' => (bool) $dry,
				)
			);

			if ( ! is_array( $answer ) ) {
				$done['skipped'][] = 'block ' . $name . ': nobody answers for it on this site';

				continue;
			}

			$done['restored'] += (int) $answer['restored'];
			$done['skipped']   = array_merge( $done['skipped'], (array) $answer['skipped'] );
		}

		return array_merge( array( 'ok' => true ), $done );
	}

	/**
	 * A refusal.
	 *
	 * @param string $message What is wrong.
	 * @return array{ok:bool, error:string}
	 */
	private function refusal( $message ) {
		return array(
			'ok'    => false,
			'error' => $message,
		);
	}
}
