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
	 * @return array<string, mixed>
	 */
	public function export( $reference, $path, $force = false ) {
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

		$result = ( new SectionExporter( $this->sections, $this->statements, $this->site ) )->export( $id );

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
