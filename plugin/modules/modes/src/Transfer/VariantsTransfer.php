<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The variants of templates and template parts, as a block of a transfer file.
 *
 * @package Otherguise
 */

namespace Otherguise\Modes\Transfer;

use Otherguise\Modes\Template\TemplateRef;
use Otherguise\Modes\Variant\Variants;
use Otherguise\Triples\Entity\EntityRef;

defined( 'ABSPATH' ) || exit;

/**
 * The declarations "template `bar` is the `print` version of template `foo`" of the **active theme**, written and read as the block `modes` of the transfer file
 * of Books (slice 237i; Books asks through the filters `books_transfer_blocks`, `books_transfer_import_block` and `books_transfer_restore_block` and knows nothing
 * of this class). A PDF is made from the templates of a mode: a section moved without them is laid out by the wrong templates.
 *
 * - **Identity**: the slug of the template and the slug of the mode, in the theme of the file. A file made for another theme is refused (`resolve`).
 * - **Import**: the file wins. A template that has another variant in the same mode here has it **replaced** (the old declaration is journalled), a declaration
 *   of the theme that the file does not have is **removed** (journalled); `--keep-extra` keeps both, and a replacement that cannot be made is then reported.
 * - **Export** warns about a template stored in the database (`wp_template`, `wp_template_part`) that is used by a variant or by a post: it hides the file
 *   of the theme and is **not transported**.
 */
final class VariantsTransfer {
	public const VERSION = 1;

	/**
	 * The declarations.
	 *
	 * @var Variants
	 */
	private $variants;

	/**
	 * Gives the stylesheet of the active theme.
	 *
	 * @var callable
	 */
	private $stylesheet;

	/**
	 * Tells whether a mode exists here: receives its slug.
	 *
	 * @var callable
	 */
	private $mode_exists;

	/**
	 * Gives the template stored in the database for a type and a slug (`wp_template` or `wp_template_part`), true when there is one.
	 *
	 * @var callable
	 */
	private $custom;

	/**
	 * Gives the page template (a slug) of a post, an empty string for none.
	 *
	 * @var callable
	 */
	private $page_template;

	/**
	 * Builds the service.
	 *
	 * @param Variants $variants      The declarations.
	 * @param callable $stylesheet    Gives the stylesheet of the active theme.
	 * @param callable $mode_exists   Receives a slug, says whether the mode exists here.
	 * @param callable $custom        Receives the type (`template` or `template_part`) and the slug, says whether a template of the database has them.
	 * @param callable $page_template Receives a post id, gives its page template.
	 */
	public function __construct( Variants $variants, $stylesheet, $mode_exists, $custom, $page_template ) {
		$this->variants      = $variants;
		$this->stylesheet    = $stylesheet;
		$this->mode_exists   = $mode_exists;
		$this->custom        = $custom;
		$this->page_template = $page_template;
	}

	/**
	 * The declarations of the active theme.
	 *
	 * @param array<string, int> $posts Guid => post id of the exported posts (their page templates are checked).
	 * @return array<string, mixed>
	 */
	public function export( array $posts ) {
		$theme = (string) ( $this->stylesheet )();
		$rows  = array();
		$used  = array();

		foreach ( $this->current( $theme ) as $row ) {
			$rows[] = $row;

			$used[ $row['kind'] . '|' . $row['source'] ]  = true;
			$used[ $row['kind'] . '|' . $row['variant'] ] = true;
		}

		foreach ( $posts as $id ) {
			$slug = (string) ( $this->page_template )( (int) $id );

			if ( '' !== $slug && 'default' !== $slug ) {
				$used[ TemplateRef::TEMPLATE . '|' . $slug ] = true;
			}
		}

		$notes = array();

		foreach ( array_keys( $used ) as $key ) {
			list( $kind, $slug ) = explode( '|', $key, 2 );

			if ( (bool) ( $this->custom )( $kind, $slug ) ) {
				$notes[] = 'The ' . str_replace( '_', ' ', $kind ) . ' "' . $slug . '" is also stored in the database of this site: it hides the file of the theme and is not transported.';
			}
		}

		return array(
			'version'  => self::VERSION,
			'theme'    => $theme,
			'variants' => $rows,
			'notes'    => $notes,
		);
	}

	/**
	 * What would stop the import: another theme, a mode that does not exist here. Nothing is written.
	 *
	 * @param array<string, mixed> $block The block.
	 * @return string[] The conflicts.
	 */
	public function resolve( array $block ) {
		$conflicts = array();
		$theme     = (string) ( $this->stylesheet )();

		if ( '' !== (string) ( $block['theme'] ?? '' ) && (string) $block['theme'] !== $theme ) {
			$conflicts[] = 'The variants are those of the theme "' . (string) $block['theme'] . '", the active theme is "' . $theme . '".';
		}

		foreach ( (array) ( $block['variants'] ?? array() ) as $row ) {
			foreach ( (array) $row['modes'] as $mode ) {
				if ( ! (bool) ( $this->mode_exists )( (string) $mode ) ) {
					$conflicts[ 'mode ' . $mode ] = 'The mode "' . $mode . '" does not exist on this site.';
				}
			}
		}

		return array_values( $conflicts );
	}

	/**
	 * Reads a block: brings the declarations of the theme in line with the file.
	 *
	 * @param array<string, mixed> $block The block.
	 * @param bool                 $dry   Write nothing.
	 * @param bool                 $keep  Keep what the file does not have (and do not replace).
	 * @return array<string, mixed> The report; `removed` is what a journal records.
	 */
	public function import( array $block, $dry, $keep ) {
		$report = array(
			'ok'       => true,
			'declared' => 0,
			'same'     => 0,
			'replaced' => 0,
			'failed'   => array(),
			'removed'  => array(),
		);
		$found  = $this->resolve( $block );

		if ( array() !== $found ) {
			$report['ok']        = false;
			$report['conflicts'] = $found;
			$report['error']     = count( $found ) . ' contradiction(s) in the variants: nothing was written.';

			return $report;
		}

		$theme = (string) ( $this->stylesheet )();
		$have  = array();
		$want  = array();

		foreach ( $this->current( $theme ) as $row ) {
			foreach ( $row['modes'] as $mode ) {
				$have[ $this->key( $row['kind'], $row['source'], $mode ) ] = $row;
			}
		}

		foreach ( (array) ( $block['variants'] ?? array() ) as $row ) {
			foreach ( (array) $row['modes'] as $mode ) {
				$want[ $this->key( (string) $row['kind'], (string) $row['source'], (string) $mode ) ] = array(
					'kind'    => (string) $row['kind'],
					'source'  => (string) $row['source'],
					'variant' => (string) $row['variant'],
					'mode'    => (string) $mode,
				);
			}
		}

		foreach ( $want as $key => $one ) {
			$now = $have[ $key ]['variant'] ?? null;

			if ( $now === $one['variant'] ) {
				++$report['same'];

				continue;
			}

			if ( null !== $now ) {
				if ( $keep ) {
					$report['failed'][] = $one['source'] . ' has the variant ' . $now . ' in the mode ' . $one['mode'] . ' here, the file says ' . $one['variant'] . ': kept (--keep-extra).';

					continue;
				}

				$report['removed'][] = $this->record( $one['kind'], $one['source'], $now, $one['mode'] );
				++$report['replaced'];
			}

			++$report['declared'];

			if ( ! $dry ) {
				$this->apply( $theme, $one['kind'], $one['source'], $one['mode'], $now, $one['variant'], $report );
			}
		}

		foreach ( $have as $key => $row ) {
			if ( isset( $want[ $key ] ) || $keep ) {
				continue;
			}

			list( , , $mode ) = explode( '|', $key, 3 );

			$report['removed'][] = $this->record( $row['kind'], $row['source'], $row['variant'], $mode );

			if ( ! $dry ) {
				$this->apply( $theme, $row['kind'], $row['source'], $mode, $row['variant'], null, $report );
			}
		}

		return $report;
	}

	/**
	 * Puts back what an import removed or replaced. Idempotent: a declaration that exists is left alone.
	 *
	 * @param array<int, array<string, mixed>> $records The records.
	 * @param bool                             $dry     Write nothing.
	 * @return array{restored:int, skipped:string[]}
	 */
	public function restore( array $records, $dry ) {
		$theme = (string) ( $this->stylesheet )();
		$out   = array(
			'restored' => 0,
			'skipped'  => array(),
		);

		foreach ( $records as $record ) {
			$ref = $this->ref( $theme, (string) $record['kind'], (string) $record['source'] );
			$now = $this->variants->variant_of( $ref, new EntityRef( 'mode', (string) $record['mode'] ) );

			if ( null !== $now && TemplateRef::slug( $now->id() ) === (string) $record['variant'] ) {
				continue;
			}

			if ( null !== $now ) {
				$out['skipped'][] = (string) $record['label'] . ': another variant is declared now.';

				continue;
			}

			try {
				if ( ! $dry ) {
					$this->variants->declare( $ref, new EntityRef( 'mode', (string) $record['mode'] ), $this->ref( $theme, (string) $record['kind'], (string) $record['variant'] ) );
				}

				++$out['restored'];
			} catch ( \Throwable $failure ) {
				$out['skipped'][] = (string) $record['label'] . ': ' . $failure->getMessage();
			}
		}

		return $out;
	}

	/**
	 * The declarations of a theme, with the slugs of the templates and of the modes.
	 *
	 * @param string $theme Stylesheet.
	 * @return array<int, array{kind:string, source:string, variant:string, modes:string[]}>
	 */
	private function current( $theme ) {
		$rows = array();

		foreach ( array( TemplateRef::TEMPLATE, TemplateRef::PART ) as $kind ) {
			foreach ( $this->variants->relations( $kind ) as $relation ) {
				if ( TemplateRef::theme( $relation['source']->id() ) !== $theme ) {
					continue;
				}

				$modes = array_map( 'strval', $relation['modes'] );

				sort( $modes );

				$rows[] = array(
					'kind'    => $kind,
					'source'  => TemplateRef::slug( $relation['source']->id() ),
					'variant' => TemplateRef::slug( $relation['variant']->id() ),
					'modes'   => $modes,
				);
			}
		}

		return $rows;
	}

	/**
	 * Declares a variant (replacing the one there is) or withdraws one.
	 *
	 * @param string               $theme   Stylesheet.
	 * @param string               $kind    `template` or `template_part`.
	 * @param string               $source  Slug.
	 * @param string               $mode    Slug of the mode.
	 * @param string|null          $old     The variant to withdraw, null for none.
	 * @param string|null          $new     The variant to declare, null for none.
	 * @param array<string, mixed> $report  The report.
	 * @return void
	 */
	private function apply( $theme, $kind, $source, $mode, $old, $new, array &$report ) {
		$mode_ref = new EntityRef( 'mode', $mode );

		try {
			if ( null !== $old ) {
				$this->variants->withdraw( $this->ref( $theme, $kind, $source ), $mode_ref, $this->ref( $theme, $kind, $old ) );
			}

			if ( null !== $new ) {
				$this->variants->declare( $this->ref( $theme, $kind, $source ), $mode_ref, $this->ref( $theme, $kind, $new ) );
			}
		} catch ( \Throwable $failure ) {
			$report['failed'][] = $source . ' (' . $mode . '): ' . $failure->getMessage();
		}
	}

	/**
	 * The reference to a template or to a part.
	 *
	 * @param string $theme Stylesheet.
	 * @param string $kind  `template` or `template_part`.
	 * @param string $slug  Slug.
	 * @return EntityRef
	 */
	private function ref( $theme, $kind, $slug ) {
		return TemplateRef::PART === $kind ? TemplateRef::part( $slug, $theme ) : TemplateRef::template( $slug, $theme );
	}

	/**
	 * The key of a declaration: kind, source, mode.
	 *
	 * @param string $kind   Kind.
	 * @param string $source Slug.
	 * @param string $mode   Mode.
	 * @return string
	 */
	private function key( $kind, $source, $mode ) {
		return $kind . '|' . $source . '|' . $mode;
	}

	/**
	 * What a journal keeps of a declaration that goes away.
	 *
	 * @param string $kind    Kind.
	 * @param string $source  Slug.
	 * @param string $variant Slug.
	 * @param string $mode    Mode.
	 * @return array<string, string>
	 */
	private function record( $kind, $source, $variant, $mode ) {
		return array(
			'kind'    => $kind,
			'source'  => $source,
			'variant' => $variant,
			'mode'    => $mode,
			'label'   => 'variant ' . $variant . ' of ' . $source . ' in the mode ' . $mode,
		);
	}
}
