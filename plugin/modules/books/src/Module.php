<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Books assembled from posts: composition, table of contents, index and PDF output.
 *
 * @package Otherguise
 */

namespace Otherguise\Books;

// Before the imports: the check of Plugin Check looks for this guard in the first fifty lines of a file only.
defined( 'ABSPATH' ) || exit;

use Otherguise\Books\Admin\SettingsScreen;
use Otherguise\Books\Preview\EditorPreview;
use Otherguise\Books\Cli\MergeLogCommand;
use Otherguise\Books\Cli\PaginationCommand;
use Otherguise\Books\Cli\PdfCommand;
use Otherguise\Books\Cli\ProfileCommand;
use Otherguise\Books\Cli\ProjectCommand;
use Otherguise\Books\Cli\RendererCommand;
use Otherguise\Books\Cli\SectionCommand;
use Otherguise\Books\Transfer\SectionTransfer;
use Otherguise\Books\Cli\SizesCommand;
use Otherguise\Books\Images\PrintFallback;
use Otherguise\Books\Images\PrintSizes;
use Otherguise\Books\Images\PrintPixelRatio;
use Otherguise\Books\Images\PrintSrcset;
use Otherguise\Books\Merge\MergeAccess;
use Otherguise\Books\Block\ModeFilter;
use Otherguise\Books\Block\SectionIndexBlock;
use Otherguise\Books\Block\SectionListBlock;
use Otherguise\Books\Block\SectionMergeBlock;
use Otherguise\Books\Block\SectionTocBlock;
use Otherguise\Books\Block\UnitsQuery;
use Otherguise\Books\Merge\MergedPrint;
use Otherguise\Books\Merge\MergeLog;
use Otherguise\Books\Pdf\JobState;
use Otherguise\Books\Pdf\PdfJobs;
use Otherguise\Books\Pdf\PdfStore;
use Otherguise\Books\Pdf\WordPressPosts;
use Otherguise\Books\Project\EditScreens;
use Otherguise\Books\Project\MetaBoxes;
use Otherguise\Books\Project\PostTypes;
use Otherguise\Books\Project\PrinterProfile;
use Otherguise\Books\Project\PrintStyles;
use Otherguise\Books\Project\ProjectLinks;
use Otherguise\Books\Project\Projects;
use Otherguise\Books\Project\Reference;
use Otherguise\Books\Project\WordPressProjects;
use Otherguise\Books\Render\GotenbergClient;
use Otherguise\Books\Render\PassProvider;
use Otherguise\Books\Render\InternalHost;
use Otherguise\Books\Render\SiteAddress;
use Otherguise\Books\Rest\IndexOptionsRoute;
use Otherguise\Books\Rest\PdfRoutes;
use Otherguise\Books\Rest\SectionRoutes;
use Otherguise\Books\Section\SectionEditor;
use Otherguise\Books\Section\SectionPostsFilter;
use Otherguise\Books\Section\Sections;
use Otherguise\Books\Section\WordPressPostStore;
use Otherguise\Books\Settings\ListItems;
use Otherguise\Books\Settings\PageFormat;
use Otherguise\Books\Settings\RendererSettings;
use Otherguise\Core\DescribedModule;
use Otherguise\Core\ModuleInterface;
use Otherguise\Core\AdminMenu;
use Otherguise\Core\Modules;
use Otherguise\Triples\Predicate\PredicateDefinition;


/**
 * Entry point of the books module.
 */
final class Module implements ModuleInterface, DescribedModule {
	/**
	 * Name of the daily event that deletes the old PDF files.
	 */
	public const CLEANUP_EVENT = 'books_pdf_cleanup';

	/**
	 * Adds an action or a filter.
	 *
	 * @var callable
	 */
	private $add_action;

	/**
	 * Returns the address of a file of the editor directory of the module.
	 *
	 * @var callable
	 */
	private $editor_url;

	/**
	 * Returns the address of a file of the section directory of the editor.
	 *
	 * @var callable
	 */
	private $section_url;

	/**
	 * The blocks of the sections (`books/section-merge`, `books/section-list`), once `boot()` has made them.
	 *
	 * @var array<string, SectionMergeBlock|SectionListBlock>
	 */
	private $section_blocks = array();

	/**
	 * Builds the module.
	 *
	 * @param callable|null $add_action Adds an action or a filter; defaults to WordPress `add_action`.
	 * @param callable|null $editor_url Receives a file of `modules/books/editor/preview/` and returns its address; defaults to `plugins_url()`.
	 * @param callable|null $section_url Same for a file of `modules/books/editor/section/` (slice 223).
	 */
	public function __construct( $add_action = null, $editor_url = null, $section_url = null ) {
		$this->add_action  = $add_action ?? 'add_action';
		$this->editor_url  = $editor_url ?? static function ( $file ) {
			return plugins_url( 'modules/books/editor/preview/' . $file, OTHERGUISE_PLUGIN_FILE );
		};
		$this->section_url = $section_url ?? static function ( $file ) {
			return plugins_url( 'modules/books/editor/section/' . $file, OTHERGUISE_PLUGIN_FILE );
		};
	}

	/**
	 * Returns the identifier of the module.
	 *
	 * @return string
	 */
	public function id() {
		return 'books';
	}

	/**
	 * Returns the identifiers of the modules this module needs.
	 *
	 * @return string[]
	 */
	public function dependencies() {
		return array( 'triples', 'modes' );
	}

	/**
	 * Creates what the module needs when the plugin is activated.
	 *
	 * @return void
	 */
	public function activate() {
		// Nothing to create yet.
	}

	/**
	 * Registers the settings screen, the preview panel of the editor (slice 219) and the PDF preview (slice 220).
	 *
	 * @return void
	 */
	public function boot() {
		$format         = new PageFormat();
		$renderer       = new RendererSettings();
		$settings       = new SettingsScreen( $format, $renderer );
		$preview        = new EditorPreview( $format, array( $this, 'preview_modes' ), $this->editor_url, null, null, null, array( $renderer, 'is_configured' ), array( $this, 'project_choices' ) );
		$jobs           = $this->jobs( $format, $renderer );
		$sizes          = new PrintSizes( $format );
		$srcset         = new PrintSrcset();
		$fallback       = new PrintFallback( $sizes );
		$ratio          = new PrintPixelRatio();
		$routes         = new PdfRoutes( $jobs );
		$sections       = $this->sections();
		$section_routes = new SectionRoutes( $sections );
		$section_editor = new SectionEditor( $this->section_url, array( new WordPressPostStore(), 'types' ) );
		$types          = new PostTypes();
		$boxes          = new MetaBoxes( array( $this, 'section_titles' ), array( new WordPressProjects(), 'profiles' ), $this->links() );
		$screens        = new EditScreens( array( $this, 'section_titles' ), array( new WordPressProjects(), 'profiles' ), $this->links() );
		$styles         = new PrintStyles( $this->projects(), array( $this, 'is_print_request' ) );
		PassProvider::register( $this->add_action );
		( $this->add_action )( 'index_section_posts', array( new SectionPostsFilter( array( $this, 'sections' ) ), 'filter' ), 10, 2 );
		( $this->add_action )( 'admin_init', array( $settings, 'register' ), 10, 0 );
		( $this->add_action )( 'admin_menu', array( $settings, 'add_menu' ), 10, 0 );
		( $this->add_action )( 'admin_menu', array( $types, 'add_menu' ), 11, 0 );
		( $this->add_action )( AdminMenu::FILTER, array( $settings, 'declare_screen' ), 10, 1 );
		( $this->add_action )( AdminMenu::FILTER, array( $types, 'declare_screens' ), 10, 1 );
		( $this->add_action )( 'option_page_capability_' . SettingsScreen::GROUP, array( $settings, 'save_capability' ), 10, 0 );
		( $this->add_action )( 'enqueue_block_editor_assets', array( $preview, 'enqueue' ), 10, 0 );
		( $this->add_action )( 'show_admin_bar', array( $preview, 'admin_bar' ), 10, 1 );
		( $this->add_action )( 'rest_api_init', array( $routes, 'register' ), 10, 0 );
		( $this->add_action )( 'rest_api_init', array( $section_routes, 'register' ), 10, 0 );
		( $this->add_action )( 'rest_api_init', array( new IndexOptionsRoute(), 'register' ), 10, 0 );
		( $this->add_action )( 'triples_register_predicates', array( $this, 'register_predicates' ), 10, 1 );
		( $this->add_action )( 'before_delete_post', array( $sections, 'forget_post' ), 9, 1 );
		( $this->add_action )( 'enqueue_block_editor_assets', array( $section_editor, 'enqueue' ), 10, 0 );
		( $this->add_action )( PdfJobs::EVENT, array( $jobs, 'run' ), 10, 5 );
		( $this->add_action )( self::CLEANUP_EVENT, array( $jobs, 'cleanup' ), 10, 0 );
		( $this->add_action )( 'admin_init', array( $this, 'schedule_cleanup' ), 10, 0 );
		( $this->add_action )( 'cli_init', array( $this, 'register_command' ), 10, 0 );
		( $this->add_action )( 'init', array( $sizes, 'register' ), 20, 0 );
		( $this->add_action )( 'wp_calculate_image_srcset', array( $srcset, 'filter' ), 20, 1 );
		( $this->add_action )( 'image_downsize', array( $fallback, 'filter' ), 100, 3 );
		( $this->add_action )( 'wp_head', array( $ratio, 'print_script' ), 0, 0 );
		$merged = new MergedPrint( $sections, new MergeAccess(), new MergeLog(), null, null, null, static fn( $key, $json ) => self::store()->write_manifest( $key, $json ), static fn( $key ) => self::store()->read_manifest( $key ) );
		$choices = array( $this, 'mode_choices' );
		( $this->add_action )( 'wp_head', array( $merged, 'head' ), 999, 0 );
		( $this->add_action )( 'wp_footer', array( $merged, 'footer' ), 1, 0 );
		( $this->add_action )( 'init', array( $this, 'register_section_blocks' ), 10, 0 );
		( $this->add_action )( 'query_loop_block_query_vars', array( new UnitsQuery( $sections ), 'filter' ), 10, 2 );
		$this->section_blocks = array(
			'section-merge' => new SectionMergeBlock( $merged, null, $choices ),
			'section-toc'   => new SectionTocBlock( $merged, null, $choices ),
			'section-index' => new SectionIndexBlock( $merged, null, $choices ),
			'section-list'  => new SectionListBlock( null, null, $choices, new ListItems() ),
		);
		( $this->add_action )( 'redirect_canonical', array( new InternalHost( $renderer ), 'filter' ), 5, 1 );
		( $this->add_action )( 'init', array( $types, 'register' ), 10, 0 );
		( $this->add_action )( 'add_meta_boxes', array( $boxes, 'add' ), 10, 0 );
		( $this->add_action )( 'save_post_' . PostTypes::PROFILE, array( $boxes, 'save_profile' ), 10, 1 );
		$this->hook_screens( $screens );
		( $this->add_action )( 'save_post_' . PostTypes::PROJECT, array( $boxes, 'save_project' ), 10, 1 );
		( $this->add_action )( 'wp_enqueue_scripts', array( $styles, 'enqueue' ), 20, 0 );
	}

	/**
	 * Registers the blocks `books/section-merge` and `books/section-list` (slice 235). Action `init`, priority 10.
	 *
	 * @return void
	 */
	public function register_section_blocks() {
		foreach ( $this->section_blocks as $directory => $block ) {
			$block->register( __DIR__ . '/../blocks/' . $directory );
		}
	}

	/**
	 * The modes the editor of the blocks of the sections offers: their slug and their label.
	 *
	 * @return array<int, array{value:string,label:string}>
	 */
	public function mode_choices() {
		$modes = Modules::get( 'modes' );

		return $modes instanceof \Otherguise\Modes\Module ? ModeFilter::choices( $modes->modes()->all() ) : array();
	}

	/**
	 * Registers the predicates of the sections. Action `triples_register_predicates`.
	 *
	 * `books/contains` relates a post to the posts it holds (ordered through `triples/position`, which is built in); `books/is-section`
	 * marks a post as a section, so that sections are found through the index of the statements and not by scanning the posts (slice 223).
	 *
	 * @param \Otherguise\Triples\Predicate\PredicateRegistry $predicates Predicates.
	 * @return void
	 */
	public function register_predicates( $predicates ) {
		$predicates->register(
			PredicateDefinition::from_array(
				array(
					'slug'          => Sections::PREDICATE,
					'label'         => __( 'Contains', 'otherguise' ),
					'inverse_label' => __( 'Part of', 'otherguise' ),
					'subject_types' => array( 'post' ),
					'object_types'  => array( 'post' ),
				)
			)
		);
		$predicates->register(
			PredicateDefinition::from_array(
				array(
					'slug'                    => Sections::MARK,
					'label'                   => __( 'Is a section', 'otherguise' ),
					'subject_types'           => array( 'post' ),
					'object_types'            => array( 'boolean' ),
					'max_objects_per_subject' => 1,
				)
			)
		);
		$predicates->register(
			PredicateDefinition::from_array(
				array(
					'slug'                    => ProjectLinks::ROOT,
					'label'                   => __( 'Root section', 'otherguise' ),
					'inverse_label'           => __( 'Root of', 'otherguise' ),
					'subject_types'           => array( 'post' ),
					'object_types'            => array( 'post' ),
					'max_objects_per_subject' => 1,
				)
			)
		);
		$predicates->register(
			PredicateDefinition::from_array(
				array(
					'slug'                    => ProjectLinks::PROFILE,
					'label'                   => __( 'Printer profile', 'otherguise' ),
					'inverse_label'           => __( 'Profile of', 'otherguise' ),
					'subject_types'           => array( 'post' ),
					'object_types'            => array( 'post' ),
					'max_objects_per_subject' => 1,
				)
			)
		);
	}

	/**
	 * The sections: the statements of the Triples module and the posts of WordPress.
	 *
	 * @param bool $trusted True for a command line, which has no logged-in user.
	 * @return Sections
	 */
	public function sections( $trusted = false ) {
		return new Sections(
			static function () {
				$triples = Modules::get( 'triples' );

				return $triples->statements();
			},
			new WordPressPostStore( $trusted ),
			array( $this, 'print_address' )
		);
	}

	/**
	 * The address of the print version of a page: the address with the first of the print modes (the filter `books_preview_frame_modes`,
	 * `print` by default). Empty without the Modes module or when that mode does not exist: there is no print version to open.
	 *
	 * @param string $address Address of the page.
	 * @return string
	 */
	public function print_address( $address ) {
		$modes = apply_filters( 'books_preview_frame_modes', array( 'print' ) );
		$slug  = is_array( $modes ) ? reset( $modes ) : false;

		if ( ! is_string( $slug ) || ! $this->mode_exists( $slug ) ) {
			return '';
		}

		return $this->page_address( (string) $address, $slug );
	}

	/**
	 * Registers the WP-CLI commands `wp otherguise books renderer`. Action `cli_init`.
	 *
	 * @return void
	 */
	public function register_command() {
		\WP_CLI::add_command( 'otherguise books sizes', new SizesCommand( new PrintSizes( new PageFormat() ) ) );
		\WP_CLI::add_command( 'otherguise books section', new SectionCommand( $this->sections( true ), null, null, null, SectionTransfer::on_wordpress( $this->sections( true ) ) ) );
		\WP_CLI::add_command( 'otherguise books merge-log', new MergeLogCommand( new MergeLog() ) );
		\WP_CLI::add_command( 'otherguise books pagination', new PaginationCommand( $this->sections( true ), null, null, null, null, null, static fn( $key ) => self::store()->read_manifest( $key ) ) );
		\WP_CLI::add_command( 'otherguise books profile', new ProfileCommand( $this->projects(), new WordPressProjects() ) );
		\WP_CLI::add_command(
			'otherguise books project',
			new ProjectCommand(
				$this->projects(),
				new WordPressProjects(),
				$this->links(),
				function ( $id ) {
					return $this->sections( true )->is_section( (int) $id );
				}
			)
		);
		PdfCommand::register( fn() => $this->jobs( new PageFormat(), new RendererSettings() ) );
		\WP_CLI::add_command(
			'otherguise books renderer',
			new RendererCommand(
				new RendererSettings(),
				static function ( $address ) {
					return ( new GotenbergClient( $address ) )->health();
				}
			)
		);
	}

	/**
	 * Builds the PDF jobs: the posts and the modes come from WordPress and the Modes module, the server from the settings.
	 *
	 * @param PageFormat       $format   Format of the page.
	 * @param RendererSettings $renderer Settings of the server.
	 * @return PdfJobs
	 */
	public function jobs( PageFormat $format, RendererSettings $renderer ) {
		$posts = new WordPressPosts( null, null, array( $this, 'page_address' ) );

		return new PdfJobs(
			$renderer,
			$format,
			self::store(),
			new JobState(),
			array( $posts, 'info' ),
			array( $this, 'mode_exists' ),
			array( $posts, 'address' ),
			static function ( $address ) {
				return new GotenbergClient( $address );
			},
			static function ( $post_id, $mode, $key, $project = 0, $numbered = false ) {
				wp_schedule_single_event( time(), PdfJobs::EVENT, array( (int) $post_id, (string) $mode, (string) $key, (int) $project, (bool) $numbered ) );
				spawn_cron();
			},
			null,
			static function ( $address ) use ( $renderer ) {
				return SiteAddress::rewrite( (string) $address, home_url(), (string) $renderer->get()[ RendererSettings::SITE ] );
			},
			function ( $post_id, $project = 0 ) {
				$found = $this->projects()->for_post( (int) $post_id, (int) $project );

				return null === $found ? null : array(
					'project' => $found['project']['id'],
					'format'  => PrinterProfile::format( $found['profile'] ),
					'css'     => $found['css'],
					'scale'   => $found['scale'],
				);
			},
			static function ( $post_id ) {
				return ( new MergeAccess() )->token( (int) $post_id );
			},
			static function ( $event, array $fields ) {
				( new MergeLog() )->write( $event, $fields );
			},
			static fn( $post_id, $mode, $project ) => self::page_map( (int) $post_id, (string) $mode, (int) $project ),
			static function ( $post_id, $mode, $project, array $map ) {
				self::keep_page_map( (int) $post_id, (string) $mode, (int) $project, $map );
			},
			array( PassProvider::class, 'token_for' )
		);
	}

	/**
	 * Hooks the lists and the edit screens of the two types (slice 234): no quick edit, no status, the columns of what they are, no box of the
	 * other plugins, a box "Save" and no draft.
	 *
	 * @param EditScreens $screens The screens.
	 * @return void
	 */
	private function hook_screens( EditScreens $screens ) {
		( $this->add_action )( 'post_row_actions', array( $screens, 'row_actions' ), 10, 2 );
		( $this->add_action )( 'wp_insert_post_data', array( $screens, 'publish' ), 10, 1 );
		( $this->add_action )( 'post_updated_messages', array( $screens, 'messages' ), 10, 1 );

		foreach ( array( PostTypes::PROFILE, PostTypes::PROJECT ) as $type ) {
			( $this->add_action )( 'bulk_actions-edit-' . $type, array( $screens, 'bulk_actions' ), 10, 1 );
			( $this->add_action )( 'views_edit-' . $type, array( $screens, 'views' ), 10, 1 );
			( $this->add_action )( 'add_meta_boxes_' . $type, array( $screens, 'boxes' ), 999, 1 );
		}

		( $this->add_action )( 'manage_' . PostTypes::PROFILE . '_posts_columns', array( $screens, 'profile_columns' ), 999, 1 );
		( $this->add_action )( 'manage_' . PostTypes::PROJECT . '_posts_columns', array( $screens, 'project_columns' ), 999, 1 );
		( $this->add_action )( 'manage_' . PostTypes::PROFILE . '_posts_custom_column', array( $screens, 'profile_column' ), 10, 2 );
		( $this->add_action )( 'manage_' . PostTypes::PROJECT . '_posts_custom_column', array( $screens, 'project_column' ), 10, 2 );
	}

	/**
	 * The book projects (slice 230): the posts of WordPress, their relations in the statements, the sections of Books.
	 *
	 * @return Projects
	 */
	public function projects() {
		$posts = new WordPressProjects();

		return new Projects(
			array( $posts, 'projects' ),
			array( $posts, 'profile_meta' ),
			$this->links(),
			array( $this->reference(), 'usable' )
		);
	}

	/**
	 * The page the templates of the theme are composed for (slice 230): what the theme declares in `settings.custom.otherguise.reference` of
	 * its `theme.json`, else the global page format of the settings.
	 *
	 * @return Reference
	 */
	public function reference() {
		return new Reference(
			static function () {
				return function_exists( 'wp_get_global_settings' ) ? wp_get_global_settings( array( 'custom', 'otherguise', 'reference' ) ) : null;
			},
			static function () {
				return ( new PageFormat() )->get();
			}
		);
	}

	/**
	 * The relations of the book projects (slice 230): their root section and their profile, and the projects of a section.
	 *
	 * @return ProjectLinks
	 */
	public function links() {
		return new ProjectLinks(
			static function () {
				$triples = Modules::get( 'triples' );

				return $triples->statements();
			},
			function ( $post_id ) {
				return $this->sections( true )->ancestors( (int) $post_id );
			}
		);
	}

	/**
	 * The book projects that cover a post, for the choice of the preview panel: `id`, `title` and `page` (the format of the profile).
	 *
	 * @param int $post_id The post.
	 * @return array<int, array{id:int, title:string, page:array<string,float>}>
	 */
	public function project_choices( $post_id ) {
		$choices = array();

		foreach ( $this->projects()->covering( (int) $post_id ) as $id => $found ) {
			$choices[] = array(
				'id'    => (int) $id,
				'title' => '' !== $found['project']['title'] ? $found['project']['title'] : '#' . $id,
				'page'  => PrinterProfile::format( $found['profile'] ),
			);
		}

		return $choices;
	}

	/**
	 * The titles of the sections a project can be rooted in (id => title): the sections that exist.
	 *
	 * @return array<int, string>
	 */
	public function section_titles() {
		$titles = array();

		foreach ( $this->sections( true )->marked() as $id ) {
			$titles[ (int) $id ] = (string) get_the_title( (int) $id );
		}

		return $titles;
	}

	/**
	 * Tells whether the page is in the first print mode (the filter `books_preview_frame_modes`, `print` by default) of the Modes module.
	 *
	 * @return bool
	 */
	public function is_print_request() {
		$modes = Modules::get( 'modes' );

		if ( ! $modes instanceof \Otherguise\Modes\Module ) {
			return false;
		}

		$frames = apply_filters( 'books_preview_frame_modes', array( 'print' ) );

		return is_array( $frames ) && in_array( $modes->active()->mode()->slug(), $frames, true );
	}

	/**
	 * Name of the custom field of a section that keeps the map of the pages of its last numbered PDF, by mode and project (slice 228).
	 */
	public const PAGE_MAP = '_books_page_map';

	/**
	 * The map of the pages that the last numbered PDF of a book had (the seed of the next one: a small change of the book then costs one pass). It
	 * is kept with the section, without end, since it saves a pass each time.
	 *
	 * @param int    $post_id Section.
	 * @param string $mode    Slug of the mode.
	 * @param int    $project Book project.
	 * @return array<string, int> Empty when there is none.
	 */
	public static function page_map( $post_id, $mode, $project ) {
		$all = get_post_meta( $post_id, self::PAGE_MAP, true );
		$map = is_array( $all ) ? ( $all[ $mode . '|' . $project ] ?? array() ) : array();

		return is_array( $map ) ? array_map( 'intval', $map ) : array();
	}

	/**
	 * Keeps the map of the pages of a numbered PDF.
	 *
	 * @param int                $post_id Section.
	 * @param string             $mode    Slug of the mode.
	 * @param int                $project Book project.
	 * @param array<string, int> $map     The pages.
	 * @return void
	 */
	public static function keep_page_map( $post_id, $mode, $project, array $map ) {
		$all = get_post_meta( $post_id, self::PAGE_MAP, true );
		$all = is_array( $all ) ? $all : array();

		$all[ $mode . '|' . $project ] = $map;

		update_post_meta( $post_id, self::PAGE_MAP, $all );
	}

	/**
	 * The store of the PDF files: the directory `books-pdf` of the uploads.
	 *
	 * @return PdfStore
	 */
	public static function store() {
		$uploads = wp_upload_dir( null, false );

		return new PdfStore( rtrim( (string) ( $uploads['basedir'] ?? '' ), '/' ) . '/books-pdf' );
	}

	/**
	 * Tells whether a mode exists, for the PDF routes.
	 *
	 * @param string $slug Slug of the mode.
	 * @return bool
	 */
	public function mode_exists( $slug ) {
		return in_array( $slug, array_column( $this->preview_modes(), 'value' ), true );
	}

	/**
	 * The address of a page in a mode: the one the Modes module builds (nothing is added for the default mode), else the permalink with
	 * `?mode=`.
	 *
	 * @param string $permalink Permalink.
	 * @param string $slug      Slug of the mode.
	 * @return string
	 */
	public function page_address( $permalink, $slug ) {
		$modes = Modules::get( 'modes' );

		if ( $modes instanceof \Otherguise\Modes\Module && $modes->modes()->has( $slug ) ) {
			return \Otherguise\Modes\Link\ModeUrl::build( $permalink, $modes->modes()->get( $slug ), $modes->modes() );
		}

		return ( new WordPressPosts() )->default_address( $permalink, $slug );
	}

	/**
	 * Schedules the daily cleanup of the PDF files when it is not. Action `admin_init`.
	 *
	 * @return void
	 */
	public function schedule_cleanup() {
		if ( ! wp_next_scheduled( self::CLEANUP_EVENT ) ) {
			wp_schedule_event( time() + 3600, 'daily', self::CLEANUP_EVENT );
		}
	}

	/**
	 * Returns the modes the preview panel offers: `value` (slug) and `label`. Empty when the Modes module is not there.
	 *
	 * @return array<int, array{value:string,label:string}>
	 */
	public function preview_modes() {
		$modes = Modules::get( 'modes' );

		if ( ! $modes instanceof \Otherguise\Modes\Module ) {
			return array();
		}

		$choices = array();

		foreach ( $modes->modes()->all() as $mode ) {
			$choices[] = array(
				'value' => $mode->slug(),
				'label' => $mode->label(),
			);
		}

		return $choices;
	}

	/**
	 * Removes the data owned by the module.
	 *
	 * @return void
	 */
	public function uninstall() {
		delete_option( PageFormat::OPTION );
		delete_option( RendererSettings::OPTION );
		delete_option( MergeLog::OPTION );
		delete_option( ListItems::OPTION );
		delete_post_meta_by_key( self::PAGE_MAP );
		( new WordPressProjects() )->delete_all();
		wp_clear_scheduled_hook( self::CLEANUP_EVENT );
		wp_clear_scheduled_hook( PdfJobs::EVENT );
		self::store()->remove_all();
	}

	/**
	 * The name of the module, for the switches of the overview.
	 *
	 * @return string
	 */
	public function title() {
		return __( 'Books', 'otherguise' );
	}

	/**
	 * What the module does, for the switches of the overview.
	 *
	 * @return string
	 */
	public function description() {
		return __( 'Books assembled from posts: sections, merged print pages, PDFs with their table of contents.', 'otherguise' );
	}
}
