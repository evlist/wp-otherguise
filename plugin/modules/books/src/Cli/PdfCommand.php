<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The command `wp otherguise books pdf`.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Cli;

use Otherguise\Books\Pdf\PdfJobs;
use Otherguise\Books\Transfer\WordPressTransferSite;

defined( 'ABSPATH' ) || exit;

/**
 * Makes the PDF of a post (a section) with the rendering server, in the process of the command, and writes it where asked (slice 237e). The same files, the
 * same cache key and the same conversion as the button of the administration; the command only does not wait for WP-Cron. Not tried on a real site or with a
 * real rendering server.
 */
final class PdfCommand {
	/**
	 * Gives the PDF jobs (called only when the command runs).
	 *
	 * @var callable
	 */
	private $jobs;

	/**
	 * Gives the post id of a reference (an id or a slug), 0 for none.
	 *
	 * @var callable
	 */
	private $resolve;

	/**
	 * Copies a file: source, destination, returns whether it worked.
	 *
	 * @var callable
	 */
	private $copy;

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
	 * @param callable      $jobs    Gives the `PdfJobs`.
	 * @param callable      $resolve Gives the post id of a reference.
	 * @param callable|null $copy    Default `copy` into an existing, writable directory.
	 * @param callable|null $log     Default `WP_CLI::log`.
	 * @param callable|null $success Default `WP_CLI::success`.
	 * @param callable|null $fail    Default `WP_CLI::error`.
	 */
	public function __construct( $jobs, $resolve, $copy = null, $log = null, $success = null, $fail = null ) {
		$this->jobs    = $jobs;
		$this->resolve = $resolve;
		$this->copy    = $copy ?? static fn( $from, $to ) => is_dir( dirname( $to ) ) && wp_is_writable( dirname( $to ) ) && copy( $from, $to );
		$this->log     = $log ?? array( 'WP_CLI', 'log' );
		$this->success = $success ?? array( 'WP_CLI', 'success' );
		$this->fail    = $fail ?? array( 'WP_CLI', 'error' );
	}

	/**
	 * Registers `wp otherguise books pdf`.
	 *
	 * @param callable $jobs Gives the `PdfJobs`.
	 * @return void
	 */
	public static function register( $jobs ) {
		\WP_CLI::add_command( 'otherguise books pdf', new self( $jobs, array( new WordPressTransferSite(), 'resolve' ) ) );
	}

	/**
	 * Makes the PDF of a post and writes it to a file.
	 *
	 * ## OPTIONS
	 *
	 * <post>
	 * : The id or the slug of the post (the section).
	 *
	 * [--mode=<slug>]
	 * : The mode of the page (default `print`).
	 *
	 * [--file=<path>]
	 * : Copy the PDF there (an existing file is replaced). Without it the PDF only stays in the cache of the plugin and its place is printed.
	 *
	 * [--project=<id>]
	 * : The book project whose rules apply (default: the first that covers the post).
	 *
	 * [--numbered]
	 * : Number the tables of contents (several passes).
	 *
	 * [--force]
	 * : Make a new conversion although the cache holds the same one.
	 *
	 * [--dry-run]
	 * : Only say whether the cache already holds this PDF (nothing is converted). The exit code is not zero when it does not.
	 *
	 * ## EXAMPLES
	 *
	 *     wp otherguise books pdf my-section --file=/tmp/my-section.pdf
	 *     wp otherguise books pdf my-section --user=eric --file=/tmp/my-section.pdf   # a section that is not published: a user is needed for its private link
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Named arguments.
	 * @return void
	 */
	public function __invoke( $args, $assoc_args ) {
		$post    = ( $this->resolve )( (string) ( $args[0] ?? '' ) );
		$mode    = (string) ( $assoc_args['mode'] ?? 'print' );
		$project = (int) ( $assoc_args['project'] ?? 0 );
		$number  = isset( $assoc_args['numbered'] );

		if ( $post <= 0 ) {
			( $this->fail )( 'No post (or several) for "' . (string) ( $args[0] ?? '' ) . '": give its id.' );
			return;
		}

		$jobs = ( $this->jobs )();

		if ( ! $jobs instanceof PdfJobs ) {
			( $this->fail )( 'The PDF cannot be made here.' );
			return;
		}

		if ( isset( $assoc_args['dry-run'] ) ) {
			$state = $jobs->status( $post, $mode, $project, $number );

			if ( $state instanceof \WP_Error ) {
				( $this->fail )( $state->get_error_message() );
				return;
			}

			( $this->log )( 'State: ' . $state['status'] . ( null !== $state['pages'] ? ', ' . $state['pages'] . ' page(s)' : '' ) );

			if ( 'done' !== $state['status'] ) {
				( $this->fail )( 'The cache does not hold this PDF: a real run would convert the page.' );
				return;
			}
		} else {
			$state = $jobs->render_now( $post, $mode, isset( $assoc_args['force'] ), $project, $number );

			if ( $state instanceof \WP_Error ) {
				( $this->fail )( $state->get_error_message() . ( 'books_pdf_link_forbidden' === $state->get_error_code() ? ' The command line has no user: run it with --user=<login> (a user who may share private links).' : '' ) );
				return;
			}

			if ( 'done' !== $state['status'] ) {
				( $this->fail )( 'The PDF was not made (' . $state['status'] . ')' . ( '' !== $state['message'] ? ': ' . $state['message'] : '.' ) );
				return;
			}

			if ( '' !== $state['message'] ) {
				( $this->log )( 'Warning: ' . $state['message'] );
			}
		}

		$found = $jobs->download( $post, $mode, $project, $number );

		if ( $found instanceof \WP_Error ) {
			( $this->fail )( $found->get_error_message() );
			return;
		}

		$to = (string) ( $assoc_args['file'] ?? '' );

		if ( '' !== $to && ! isset( $assoc_args['dry-run'] ) && ! ( $this->copy )( $found['path'], $to ) ) {
			( $this->fail )( 'The PDF could not be copied to ' . $to . '.' );
			return;
		}

		( $this->log )( 'Cache: ' . $found['path'] );
		( $this->success )(
			sprintf(
				'PDF of post %d, mode %s: %s page(s), %d bytes%s.',
				$post,
				$mode,
				null === $found['pages'] ? '?' : (string) $found['pages'],
				$found['size'],
				'' !== $to && ! isset( $assoc_args['dry-run'] ) ? ', written to ' . $to : ''
			)
		);
	}
}
