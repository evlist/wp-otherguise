<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * PHPUnit bootstrap and WordPress test stubs.
 *
 * @package Otherguise
 */

if ( ! defined( 'ABSPATH' ) ) {
    define( 'ABSPATH', __DIR__ . '/../../' );
}

if ( ! function_exists( 'esc_html' ) ) {
    /**
     * Stub of esc_html().
     *
     * @param string $text Text to escape.
     * @return string
     */
    function esc_html( $text ) {
        return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
    }
}

if ( ! defined( 'ARRAY_A' ) ) {
    define( 'ARRAY_A', 'ARRAY_A' );
}

$GLOBALS['otherguise_test_options']      = array();
$GLOBALS['otherguise_test_dbdelta']      = array();
$GLOBALS['otherguise_test_site']         = 1;
$GLOBALS['otherguise_test_sites']        = null;
$GLOBALS['otherguise_test_site_options'] = array();

/**
 * Resets the state of the WordPress stubs.
 *
 * @return void
 */
function otherguise_test_reset() {
    unset( $GLOBALS['otherguise_test_filters'], $GLOBALS['otherguise_test_parts'] );
    $GLOBALS['otherguise_test_options']      = array();
    $GLOBALS['otherguise_test_dbdelta']      = array();
    $GLOBALS['otherguise_test_site']         = 1;
    $GLOBALS['otherguise_test_sites']        = null;
    $GLOBALS['otherguise_test_site_options'] = array();
    $GLOBALS['otherguise_test_objects']      = array();
    $GLOBALS['otherguise_test_statuses']     = array();
    $GLOBALS['otherguise_test_cache']        = array();
    $GLOBALS['otherguise_test_actions']      = array();
    $GLOBALS['otherguise_test_calls']        = array();
    $GLOBALS['otherguise_test_transients']   = array();
    unset( $GLOBALS['wpdb'] );
}

/**
 * Stub of get_option(): options are kept per site.
 *
 * @param string $name          Option name.
 * @param mixed  $default_value Value when the option does not exist.
 * @return mixed
 */
function get_option( $name, $default_value = false ) {
    $site = $GLOBALS['otherguise_test_site'];

    return $GLOBALS['otherguise_test_site_options'][ $site ][ $name ] ?? $default_value;
}

/**
 * Stub of update_option().
 *
 * @param string $name  Option name.
 * @param mixed  $value Value.
 * @return bool
 */
function update_option( $name, $value ) {
    $GLOBALS['otherguise_test_site_options'][ $GLOBALS['otherguise_test_site'] ][ $name ] = $value;

    return true;
}

/**
 * Stub of delete_option().
 *
 * @param string $name Option name.
 * @return bool
 */
function delete_option( $name ) {
    unset( $GLOBALS['otherguise_test_site_options'][ $GLOBALS['otherguise_test_site'] ][ $name ] );

    return true;
}

/**
 * Stub of dbDelta(): records the statement and, when a database object is available, creates the table if it does not exist.
 *
 * The real dbDelta compares the table with the statement and alters it; this stub cannot check that.
 *
 * @param string $sql CREATE TABLE statement.
 * @return array
 */
function dbDelta( $sql ) {
    $GLOBALS['otherguise_test_dbdelta'][] = $sql;

    if ( isset( $GLOBALS['wpdb'] ) ) {
        $GLOBALS['wpdb']->query( preg_replace( '/^CREATE TABLE /', 'CREATE TABLE IF NOT EXISTS ', $sql ) );
    }

    return array();
}

/**
 * Stub of is_multisite().
 *
 * @return bool
 */
function is_multisite() {
    return null !== $GLOBALS['otherguise_test_sites'];
}

/**
 * Stub of get_sites().
 *
 * @return int[]
 */
function get_sites() {
    return $GLOBALS['otherguise_test_sites'];
}

/**
 * Stub of switch_to_blog(): changes the current site and the prefix of the database object.
 *
 * @param int $site_id Site id.
 * @return bool
 */
function switch_to_blog( $site_id ) {
    $GLOBALS['otherguise_test_site'] = $site_id;

    if ( isset( $GLOBALS['wpdb'] ) ) {
        $GLOBALS['wpdb']->prefix = 'wp_' . $site_id . '_';
    }

    return true;
}

/**
 * Stub of restore_current_blog().
 *
 * @return bool
 */
function restore_current_blog() {
    return switch_to_blog( 1 );
}

/**
 * Stub of WP_Post.
 */
class WP_Post {
    /**
     * Id.
     *
     * @var int
     */
    public $ID;

    /**
     * Post type.
     *
     * @var string
     */
    public $post_type;

    /**
     * Title.
     *
     * @var string
     */
    public $post_title;

    /**
     * Status.
     *
     * @var string
     */
    public $post_status = 'publish';

    /**
     * Password.
     *
     * @var string
     */
    public $post_password = '';

    /**
     * Builds a post.
     *
     * @param int    $id        Id.
     * @param string $post_type Post type.
     * @param string $title     Title.
     */
    public function __construct( $id, $post_type = 'post', $title = '' ) {
        $this->ID         = $id;
        $this->post_type  = $post_type;
        $this->post_title = $title;
    }
}

/**
 * Stub of WP_Term.
 */
class WP_Term {
    /**
     * Id.
     *
     * @var int
     */
    public $term_id;

    /**
     * Name.
     *
     * @var string
     */
    public $name;

    /**
     * Builds a term.
     *
     * @param int    $id   Id.
     * @param string $name Name.
     */
    public function __construct( $id, $name = 'term' ) {
        $this->term_id = $id;
        $this->name    = $name;
    }
}

/**
 * Stub of WP_User.
 */
class WP_User {
    /**
     * Id.
     *
     * @var int
     */
    public $ID;

    /**
     * Display name.
     *
     * @var string
     */
    public $display_name;

    /**
     * Builds a user.
     *
     * @param int    $id           Id.
     * @param string $display_name Display name.
     */
    public function __construct( $id, $display_name = 'user' ) {
        $this->ID           = $id;
        $this->display_name = $display_name;
    }
}

/**
 * Stub of WP_Block: the context a block receives.
 */
class WP_Block {
    /**
     * Context.
     *
     * @var array
     */
    public $context = array();
}

/**
 * Stub of WP_Block_Template.
 */
class WP_Block_Template {
    /**
     * Id: `theme//slug`.
     *
     * @var string
     */
    public $id = '';

    /**
     * Slug.
     *
     * @var string
     */
    public $slug = '';

    /**
     * Type: `wp_template` or `wp_template_part`.
     *
     * @var string
     */
    public $type = 'wp_template';

    /**
     * Title.
     *
     * @var string
     */
    public $title = '';

    /**
     * Builds a template.
     *
     * @param string $id    Id.
     * @param string $type  Type.
     * @param string $title Title.
     */
    public function __construct( $id, $type = 'wp_template', $title = '' ) {
        $this->id    = $id;
        $this->slug  = substr( $id, strpos( $id, '//' ) + 2 );
        $this->type  = $type;
        $this->title = $title;
    }
}

if ( ! defined( 'MINUTE_IN_SECONDS' ) ) {
    define( 'MINUTE_IN_SECONDS', 60 );
}

$GLOBALS['otherguise_test_objects'] = array();

/**
 * Declares the WordPress objects that exist in the stubs: `get_post()`, `get_term()` and `get_userdata()` find them by id.
 *
 * @param object[] $objects WP_Post, WP_Term and WP_User objects.
 * @return void
 */
function otherguise_test_wp_objects( array $objects ) {
    $GLOBALS['otherguise_test_objects'] = array();

    foreach ( $objects as $object ) {
        $id = $object->ID ?? $object->term_id;

        $GLOBALS['otherguise_test_objects'][ get_class( $object ) ][ $id ] = $object;
    }
}

/**
 * Stub of get_post().
 *
 * @param int $id Post id.
 * @return WP_Post|null
 */
function get_post( $id ) {
    return $GLOBALS['otherguise_test_objects']['WP_Post'][ $id ] ?? null;
}

/**
 * Stub of get_term().
 *
 * @param int $id Term id.
 * @return WP_Term|null
 */
function get_term( $id ) {
    return $GLOBALS['otherguise_test_objects']['WP_Term'][ $id ] ?? null;
}

/**
 * Stub of get_edit_post_link().
 *
 * @param int    $id      Post id.
 * @param string $context Context.
 * @return string
 */
function get_edit_post_link( $id, $context = 'display' ) {
    return 'post.php?post=' . $id . '&action=edit';
}

/**
 * Stub of get_edit_term_link().
 *
 * @param int $id Term id.
 * @return string
 */
function get_edit_term_link( $id ) {
    return 'term.php?tag_ID=' . $id;
}

/**
 * Stub of get_edit_user_link().
 *
 * @param int $id User id.
 * @return string
 */
function get_edit_user_link( $id ) {
    return 'user-edit.php?user_id=' . $id;
}

/**
 * Stub of get_userdata().
 *
 * @param int $id User id.
 * @return WP_User|false
 */
function get_userdata( $id ) {
    return $GLOBALS['otherguise_test_objects']['WP_User'][ $id ] ?? false;
}

$GLOBALS['otherguise_test_cache']   = array();
$GLOBALS['otherguise_test_actions'] = array();

/**
 * Stub of wp_cache_get(): an array for the current process.
 *
 * @param string $key   Key.
 * @param string $group Group.
 * @return mixed
 */
function wp_cache_get( $key, $group = '' ) {
    return $GLOBALS['otherguise_test_cache'][ $group ][ $key ] ?? false;
}

/**
 * Stub of wp_cache_set().
 *
 * @param string $key   Key.
 * @param mixed  $value Value.
 * @param string $group Group.
 * @return bool
 */
function wp_cache_set( $key, $value, $group = '' ) {
    $GLOBALS['otherguise_test_cache'][ $group ][ $key ] = $value;

    return true;
}

/**
 * Stub of add_action(): records the callbacks by hook.
 *
 * @param string   $hook          Hook.
 * @param callable $callback      Callback.
 * @param int      $priority      Priority.
 * @param int      $accepted_args Number of arguments.
 * @return bool
 */
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
    $GLOBALS['otherguise_test_actions'][ $hook ][] = array( $callback, $priority, $accepted_args );

    return true;
}

$GLOBALS['otherguise_test_admin']      = true;
$GLOBALS['otherguise_test_calls']      = array();

/**
 * Records a call of a WordPress function that has no effect in the tests.
 *
 * @param string $name      Function.
 * @param array  $arguments Arguments.
 * @return void
 */
function otherguise_test_record( $name, array $arguments ) {
    $GLOBALS['otherguise_test_calls'][] = array_merge( array( $name ), $arguments );
}

/**
 * Stub of apply_filters(): returns the value unchanged, unless a test set one in `$GLOBALS['otherguise_test_filters']`.
 *
 * @param string $hook  Hook.
 * @param mixed  $value Value.
 * @return mixed
 */
function apply_filters( $hook, $value, ...$args ) {
    $set = $GLOBALS['otherguise_test_filters'][ $hook ] ?? $value;

    // A test may answer with a closure, which receives the value and the other arguments of the filter.
    return $set instanceof Closure ? $set( $value, ...$args ) : $set;
}

/**
 * Stub of is_admin().
 *
 * @return bool
 */
function is_admin() {
    return false;
}

/**
 * Stub of esc_attr().
 *
 * @param string $text Text.
 * @return string
 */
function esc_attr( $text ) {
    return htmlspecialchars( (string) $text, ENT_QUOTES, 'UTF-8' );
}

/**
 * Stub of esc_url().
 *
 * @param string $url URL.
 * @return string
 */
function esc_url( $url ) {
    return htmlspecialchars( (string) $url, ENT_QUOTES, 'UTF-8' );
}

/**
 * Stub of __().
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function __( $text, $domain = 'default' ) {
    return $text;
}

/**
 * Stub of esc_html__().
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function esc_html__( $text, $domain = 'default' ) {
    return esc_html( $text );
}

/**
 * Stub of esc_attr__().
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return string
 */
function esc_attr__( $text, $domain = 'default' ) {
    return esc_attr( $text );
}

/**
 * Stub of esc_html_e().
 *
 * @param string $text   Text.
 * @param string $domain Domain.
 * @return void
 */
function esc_html_e( $text, $domain = 'default' ) {
    echo esc_html( $text );
}

/**
 * Stub of _n().
 *
 * @param string $single Singular.
 * @param string $plural Plural.
 * @param int    $number Number.
 * @param string $domain Domain.
 * @return string
 */
function _n( $single, $plural, $number, $domain = 'default' ) {
    return 1 === (int) $number ? $single : $plural;
}

/**
 * Stub of wp_kses_post(): the tests only check what the code escapes, so it returns the HTML unchanged.
 *
 * @param string $html HTML.
 * @return string
 */
function wp_kses_post( $html ) {
    return $html;
}

/**
 * Stub of absint().
 *
 * @param mixed $value Value.
 * @return int
 */
function absint( $value ) {
    return abs( (int) $value );
}

/**
 * Stub of delete_metadata().
 *
 * @return bool
 */
function delete_metadata() {
    otherguise_test_record( 'delete_metadata', func_get_args() );

    return true;
}

/**
 * Stub of add_submenu_page(): records the call and returns a hook suffix.
 *
 * @return string
 */
function add_submenu_page() {
    otherguise_test_record( 'add_submenu_page', func_get_args() );

    return 'otherguise_page_triples';
}

/**
 * Stub of add_options_page(): records the call and returns a hook suffix.
 *
 * @return string
 */
function add_options_page() {
    otherguise_test_record( 'add_options_page', func_get_args() );

    return 'settings_page_books';
}

/**
 * Stub of get_permalink().
 *
 * @param int $id Post.
 * @return string
 */
function get_permalink( $id ) {
    return 'https://example.test/?p=' . (int) $id;
}

/**
 * Stub of sanitize_title(): lower case, dashes.
 *
 * @param string $title Title.
 * @return string
 */
function sanitize_title( $title ) {
    return trim( (string) preg_replace( '/[^a-z0-9_-]+/', '-', strtolower( (string) $title ) ), '-' );
}

/**
 * Stub of get_block_templates(): the theme has no template part, unless a test sets `otherguise_test_parts` (slug => title).
 *
 * @param array  $query         Query.
 * @param string $template_type Type.
 * @return array
 */
function get_block_templates( $query = array(), $template_type = 'wp_template' ) {
    unset( $query, $template_type );

    $found = array();

    foreach ( (array) ( $GLOBALS['otherguise_test_parts'] ?? array() ) as $slug => $title ) {
        $found[] = (object) array(
            'slug'  => $slug,
            'title' => $title,
        );
    }

    return $found;
}

/**
 * Stub of wp_json_encode().
 *
 * @param mixed $value Value.
 * @return string|false
 */
function wp_json_encode( $value ) {
    return json_encode( $value );
}

/**
 * Stub of wp_enqueue_script(): records the call.
 *
 * @return void
 */
function wp_enqueue_script() {
    otherguise_test_record( 'wp_enqueue_script', func_get_args() );
}

/**
 * Stub of wp_enqueue_style(): records the call.
 *
 * @return void
 */
function wp_enqueue_style() {
    otherguise_test_record( 'wp_enqueue_style', func_get_args() );
}

/**
 * Stub of wp_register_style(): records the call.
 *
 * @return bool
 */
function wp_register_style() {
    otherguise_test_record( 'wp_register_style', func_get_args() );

    return true;
}

/**
 * Stub of wp_add_inline_style(): records the call.
 *
 * @return bool
 */
function wp_add_inline_style() {
    otherguise_test_record( 'wp_add_inline_style', func_get_args() );

    return true;
}

/**
 * Stub of wp_nonce_field(): prints a recognizable field.
 *
 * @return void
 */
function wp_nonce_field() {
    echo '<input type="hidden" name="nonce-stub" />';
}

/**
 * Stub of get_current_user_id().
 *
 * @return int
 */
function get_current_user_id() {
    return 1;
}

/**
 * Stub of wp_specialchars_decode().
 *
 * @param string $text  Text.
 * @param int    $quote Quote style.
 * @return string
 */
function wp_specialchars_decode( $text, $quote = ENT_NOQUOTES ) {
    return htmlspecialchars_decode( (string) $text, $quote );
}

/**
 * Stub of register_post_meta(): records the call.
 *
 * @return bool
 */
function register_post_meta() {
    otherguise_test_record( 'register_post_meta', func_get_args() );

    return true;
}

/**
 * Stub of current_user_can(): the user may.
 *
 * @return bool
 */
function current_user_can() {
    return true;
}

/**
 * Stub of add_rewrite_rule(): records the call.
 *
 * @return void
 */
function add_rewrite_rule() {
    otherguise_test_record( 'add_rewrite_rule', func_get_args() );
}

/**
 * Stub of flush_rewrite_rules(): records the call.
 *
 * @return void
 */
function flush_rewrite_rules() {
    otherguise_test_record( 'flush_rewrite_rules', func_get_args() );
}

/**
 * Stub of wp_safe_redirect(): records the call.
 *
 * @return bool
 */
function wp_safe_redirect() {
    otherguise_test_record( 'wp_safe_redirect', func_get_args() );

    return true;
}

/**
 * Stub of register_block_type(): records the call.
 *
 * @return void
 */
function register_block_type() {
    otherguise_test_record( 'register_block_type', func_get_args() );
}

/**
 * Stub of register_block_template(): records the call.
 *
 * @return void
 */
function register_block_template() {
    otherguise_test_record( 'register_block_template', func_get_args() );
}

/**
 * Stub of register_post_type(): records the call.
 *
 * @return void
 */
function register_post_type() {
    otherguise_test_record( 'register_post_type', func_get_args() );
}

/**
 * Stub of remove_meta_box(): records the call.
 *
 * @return void
 */
function remove_meta_box() {
    otherguise_test_record( 'remove_meta_box', func_get_args() );
}

/**
 * Stub of get_delete_post_link(): the address that moves a post to the trash.
 *
 * @param int $id Post.
 * @return string
 */
function get_delete_post_link( $id = 0 ) {
    return 'https://example.test/wp-admin/post.php?post=' . (int) $id . '&action=trash';
}

/**
 * Stub of add_meta_box(): records the call.
 *
 * @return void
 */
function add_meta_box() {
    otherguise_test_record( 'add_meta_box', func_get_args() );
}

/**
 * Stub of get_posts(): the posts a test put in `$GLOBALS['otherguise_test_posts']`, by default none.
 *
 * @return array
 */
function get_posts() {
    return $GLOBALS['otherguise_test_posts'] ?? array();
}

/**
 * Stub of wp_delete_post(): records the call.
 *
 * @return bool
 */
function wp_delete_post() {
    otherguise_test_record( 'wp_delete_post', func_get_args() );

    return true;
}

/**
 * Stub of get_post_meta(): the values a test put in `$GLOBALS['otherguise_test_meta'][ $post_id ][ $key ]`.
 *
 * @param int    $post_id Post.
 * @param string $key     Key.
 * @return mixed
 */
function get_post_meta( $post_id, $key = '' ) {
    return $GLOBALS['otherguise_test_meta'][ $post_id ][ $key ] ?? '';
}

/**
 * Stub of update_post_meta().
 *
 * @param int    $post_id Post.
 * @param string $key     Key.
 * @param mixed  $value   Value.
 * @return bool
 */
function update_post_meta( $post_id, $key, $value ) {
    $GLOBALS['otherguise_test_meta'][ $post_id ][ $key ] = $value;

    return true;
}

/**
 * Stub of get_num_queries().
 *
 * @return int
 */
function get_num_queries() {
    return 0;
}

/**
 * Stub of add_filter(): records the call.
 *
 * @return bool
 */
function add_filter() {
    otherguise_test_record( 'add_filter', func_get_args() );

    return true;
}

/**
 * Stub of wp_add_inline_script(): records the call.
 *
 * @return void
 */
function wp_add_inline_script() {
    otherguise_test_record( 'wp_add_inline_script', func_get_args() );
}

/**
 * Stub of wp_print_inline_script_tag(): prints the tag like WordPress does.
 *
 * @param string $javascript Text of the script.
 * @return void
 */
function wp_print_inline_script_tag( $javascript ) {
    echo '<script>' . $javascript . "</script>\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- test double.
}

/**
 * Stub of home_url().
 *
 * @param string $path Path.
 * @return string
 */
function home_url( $path = '' ) {
    return 'https://example.test' . $path;
}

/**
 * Stub of add_query_arg() for an array of arguments.
 *
 * @param array  $args Arguments.
 * @param string $url  Address.
 * @return string
 */
function add_query_arg( $args, $url ) {
    return $url . ( false === strpos( $url, '?' ) ? '?' : '&' ) . http_build_query( $args );
}

/**
 * Stub of delete_post_meta_by_key(): records the call.
 *
 * @param string $key Key.
 * @return void
 */
function delete_post_meta_by_key( $key ) {
    otherguise_test_record( 'delete_post_meta_by_key', array( $key ) );
}

/**
 * Stub of add_screen_option().
 *
 * @return void
 */
function add_screen_option() {
    otherguise_test_record( 'add_screen_option', func_get_args() );
}

/**
 * Stub of register_setting().
 *
 * @return void
 */
function register_setting() {
    otherguise_test_record( 'register_setting', func_get_args() );
}

/**
 * Stub of settings_fields(): prints a marker.
 *
 * @param string $group Group.
 * @return void
 */
function settings_fields( $group ) {
    echo '<input type="hidden" name="option_page" value="' . esc_attr( $group ) . '" />';
}

/**
 * Stub of settings_errors(): records the call (the notices of the Settings API are not simulated).
 *
 * @return void
 */
function settings_errors() {
    otherguise_test_record( 'settings_errors', func_get_args() );
}

/**
 * Stub of admin_url(): an address of the administration.
 *
 * @param string $path Path.
 * @return string
 */
function admin_url( $path = '' ) {
    return 'https://example.test/wp-admin/' . $path;
}

/**
 * Stub of wp_strip_all_tags().
 *
 * @param string $text Text.
 * @return string
 */
function wp_strip_all_tags( $text ) {
    return trim( strip_tags( (string) $text ) );
}

/**
 * Stub of add_menu_page(): records the call and returns a hook suffix.
 *
 * @return string
 */
function add_menu_page() {
    otherguise_test_record( 'add_menu_page', func_get_args() );

    return 'toplevel_page_otherguise';
}

/**
 * Stub of WP_List_Table: the part of the API the statements table uses, with a plain display().
 */
class WP_List_Table {
    /**
     * Items.
     *
     * @var array
     */
    public $items = array();

    /**
     * Column headers.
     *
     * @var array
     */
    public $_column_headers = array();

    /**
     * Pagination arguments.
     *
     * @var array
     */
    public $pagination = array();

    /**
     * Builds the table.
     *
     * @param array $args Arguments.
     */
    public function __construct( $args = array() ) {
        unset( $args );
    }

    /**
     * Stub of set_pagination_args().
     *
     * @param array $args Arguments.
     * @return void
     */
    protected function set_pagination_args( $args ) {
        $this->pagination = $args;
    }

    /**
     * Stub of row_actions().
     *
     * @param array $actions Actions.
     * @return string
     */
    protected function row_actions( $actions ) {
        return '<div class="row-actions">' . implode( ' | ', $actions ) . '</div>';
    }

    /**
     * Prints the table.
     *
     * @return void
     */
    public function display() {
        $columns = $this->get_columns();

        echo '<table class="wp-list-table"><thead><tr>';

        foreach ( $columns as $title ) {
            echo '<th>' . $title . '</th>';
        }

        echo '</tr></thead><tbody>';

        if ( array() === $this->items ) {
            echo '<tr><td colspan="' . count( $columns ) . '">';
            $this->no_items();
            echo '</td></tr>';
        }

        foreach ( $this->items as $item ) {
            echo '<tr>';

            foreach ( array_keys( $columns ) as $name ) {
                echo '<td>' . $this->{'column_' . $name}( $item ) . '</td>';
            }

            echo '</tr>';
        }

        echo '</tbody></table>';
    }
}

require_once dirname( __DIR__, 2 ) . '/plugin/includes/Core/Autoloader.php';

\Otherguise\Core\Autoloader::register( dirname( __DIR__, 2 ) . '/plugin/' );

if ( ! function_exists( 'size_format' ) ) {
    /**
     * Stub of size_format().
     *
     * @param int $bytes Bytes.
     * @return string
     */
    function size_format( $bytes ) {
        return $bytes . ' B';
    }
}

if ( ! class_exists( 'WP_Error' ) ) {
    /**
     * Minimal stand-in for WP_Error.
     */
    class WP_Error {
        /**
         * Code.
         *
         * @var string
         */
        private $code;

        /**
         * Message.
         *
         * @var string
         */
        private $message;

        /**
         * Data.
         *
         * @var mixed
         */
        private $data;

        /**
         * Builds the error.
         *
         * @param string $code    Code.
         * @param string $message Message.
         * @param mixed  $data    Data.
         */
        public function __construct( $code = '', $message = '', $data = '' ) {
            $this->code    = $code;
            $this->message = $message;
            $this->data    = $data;
        }

        /**
         * Returns the code.
         *
         * @return string
         */
        public function get_error_code() {
            return $this->code;
        }

        /**
         * Returns the message.
         *
         * @return string
         */
        public function get_error_message() {
            return $this->message;
        }

        /**
         * Returns the data.
         *
         * @return mixed
         */
        public function get_error_data() {
            return $this->data;
        }
    }
}

/**
 * Stub of wp_parse_url().
 *
 * @param string $url URL.
 * @return array|false
 */
function wp_parse_url( $url, $component = -1 ) {
    return parse_url( $url, $component );
}

$GLOBALS['otherguise_test_transients'] = array();

/**
 * Stub of get_transient().
 *
 * @param string $name Name.
 * @return mixed
 */
function get_transient( $name ) {
    return $GLOBALS['otherguise_test_transients'][ $name ] ?? false;
}

/**
 * Stub of set_transient().
 *
 * @param string $name  Name.
 * @param mixed  $value Value.
 * @return bool
 */
function set_transient( $name, $value ) {
    $GLOBALS['otherguise_test_transients'][ $name ] = $value;

    return true;
}

/**
 * Stub of delete_transient().
 *
 * @param string $name Name.
 * @return bool
 */
function delete_transient( $name ) {
    unset( $GLOBALS['otherguise_test_transients'][ $name ] );

    return true;
}

/**
 * Stub of register_rest_route(): records the call.
 *
 * @return bool
 */
function register_rest_route() {
    otherguise_test_record( 'register_rest_route', func_get_args() );

    return true;
}

/**
 * Stub of add_settings_error(): records the call.
 *
 * @return void
 */
function add_settings_error() {
    otherguise_test_record( 'add_settings_error', func_get_args() );
}

/**
 * Stub of wp_next_scheduled(): nothing is scheduled.
 *
 * @return bool
 */
function wp_next_scheduled() {
    return false;
}

/**
 * Stub of wp_schedule_event(): records the call.
 *
 * @return bool
 */
function wp_schedule_event() {
    otherguise_test_record( 'wp_schedule_event', func_get_args() );

    return true;
}

/**
 * Stub of wp_clear_scheduled_hook(): records the call.
 *
 * @return int
 */
function wp_clear_scheduled_hook() {
    otherguise_test_record( 'wp_clear_scheduled_hook', func_get_args() );

    return 0;
}

/**
 * Stub of esc_html__ already exists; sanitize_text_field() keeps the text as it is, trimmed.
 *
 * @param string $text Text.
 * @return string
 */
function sanitize_text_field( $text ) {
    return trim( (string) $text );
}

/**
 * Stub of wp_upload_dir(): a directory of the tests.
 *
 * @return array
 */
function wp_upload_dir() {
    return array( 'basedir' => $GLOBALS['otherguise_test_uploads'] ?? sys_get_temp_dir() . '/otherguise-uploads-test' );
}

/**
 * Stub of wp_delete_file().
 *
 * @param string $file File.
 * @return void
 */
function wp_delete_file( $file ) {
    if ( is_file( $file ) ) {
        unlink( $file );
    }
}

/**
 * Stub of wp_mkdir_p().
 *
 * @param string $directory Directory.
 * @return bool
 */
function wp_mkdir_p( $directory ) {
    return is_dir( $directory ) || mkdir( $directory, 0777, true );
}

/**
 * Stub of wp_schedule_single_event(): records the call.
 *
 * @return bool
 */
function wp_schedule_single_event() {
    otherguise_test_record( 'wp_schedule_single_event', func_get_args() );

    return true;
}

/**
 * Stub of spawn_cron(): records the call.
 *
 * @return void
 */
function spawn_cron() {
    otherguise_test_record( 'spawn_cron', func_get_args() );
}

if ( ! class_exists( 'WP_CLI' ) ) {
	/**
	 * Stand-in for WP_CLI: records the commands that are added.
	 */
	class WP_CLI {
		/**
		 * Commands added: name and object.
		 *
		 * @var array
		 */
		public static $commands = array();

		/**
		 * Records a command.
		 *
		 * @param string $name    Name.
		 * @param object $command Command.
		 * @return void
		 */
		public static function add_command( $name, $command ) {
			self::$commands[ $name ] = $command;
		}
	}
}

/**
 * Stub of WP_Filesystem(): offers a file system object that removes a directory.
 *
 * @return bool
 */
function WP_Filesystem() {
    $GLOBALS['wp_filesystem'] = new class() {
        /**
         * Removes a directory.
         *
         * @param string $directory Directory.
         * @return bool
         */
        public function rmdir( $directory ) {
            return rmdir( $directory );
        }
    };

    return true;
}

/**
 * Stub of sanitize_key().
 *
 * @param string $key Key.
 * @return string
 */
function sanitize_key( $key ) {
    return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
}

/**
 * Stub of wp_unslash().
 *
 * @param mixed $value Value.
 * @return mixed
 */
function wp_unslash( $value ) {
    return $value;
}

/**
 * Stub of wp_die(): throws, so that a test sees that the request stopped.
 *
 * @param string $message Message.
 * @throws RuntimeException Always.
 */
function wp_die( $message = '' ) {
    throw new RuntimeException( 'wp_die: ' . $message );
}

/**
 * Stub of checked().
 *
 * @param mixed $value   Value.
 * @param mixed $current Current.
 * @param bool  $display Whether to print.
 * @return string
 */
function checked( $value, $current = true, $display = true ) {
    $html = (string) $value === (string) $current ? ' checked="checked"' : '';

    if ( $display ) {
        echo $html;
    }

    return $html;
}

/**
 * Stub of selected().
 *
 * @param mixed $value   Value.
 * @param mixed $current Current.
 * @param bool  $display Whether to print.
 * @return string
 */
function selected( $value, $current = true, $display = true ) {
    $html = (string) $value === (string) $current ? ' selected="selected"' : '';

    if ( $display ) {
        echo $html;
    }

    return $html;
}

/**
 * Stub of paginate_links().
 *
 * @param array $args Arguments.
 * @return string
 */
function paginate_links( $args = array() ) {
    return 'pages:' . (int) ( $args['total'] ?? 0 );
}

/**
 * Stub of is_wp_error().
 *
 * @param mixed $thing Value.
 * @return bool
 */
function is_wp_error( $thing ) {
    return $thing instanceof WP_Error;
}

/**
 * Stub of wp_slash(): what `update_post_meta()` expects of a string with backslashes.
 *
 * @param mixed $value Value.
 * @return mixed
 */
function wp_slash( $value ) {
    return is_string( $value ) ? addslashes( $value ) : $value;
}

/**
 * Stub of wp_remote_retrieve_response_code(): the response is an array with `response.code`.
 *
 * @param array $response Response.
 * @return int|string
 */
function wp_remote_retrieve_response_code( $response ) {
    return $response['response']['code'] ?? '';
}

/**
 * Stub of wp_remote_retrieve_header().
 *
 * @param array  $response Response.
 * @param string $header   Header, lower case.
 * @return string
 */
function wp_remote_retrieve_header( $response, $header ) {
    return (string) ( $response['headers'][ $header ] ?? '' );
}

/**
 * Stub of wp_remote_retrieve_body().
 *
 * @param array $response Response.
 * @return string
 */
function wp_remote_retrieve_body( $response ) {
    return (string) ( $response['body'] ?? '' );
}

/**
 * Stub of get_post_status(): `$GLOBALS['otherguise_test_statuses']` by id, `publish` otherwise.
 *
 * @param int $id Post.
 * @return string|false
 */
function get_post_status( $id ) {
    return $GLOBALS['otherguise_test_statuses'][ $id ] ?? 'publish';
}

/**
 * Stub of get_post_type(): the type of the `WP_Post` of the stubs, `post` otherwise.
 *
 * @param int $id Post.
 * @return string|false
 */
function get_post_type( $id ) {
    $post = get_post( $id );

    return null === $post ? 'post' : $post->post_type;
}

/**
 * Stub of wp_cache_delete().
 *
 * @return bool
 */
function wp_cache_delete() {
    return true;
}

/**
 * Stub of sanitize_html_class().
 *
 * @param string $classname Class.
 * @return string
 */
function sanitize_html_class( $classname ) {
    return preg_replace( '/[^A-Za-z0-9_-]/', '', (string) $classname );
}

/**
 * Stub of get_the_title(): the title of the `WP_Post` of the stubs, an empty string when there is none.
 *
 * @param int $id Post.
 * @return string
 */
function get_the_title( $id = 0 ) {
    $post = get_post( $id );

    return null === $post ? '' : (string) $post->post_title;
}

/**
 * Stub of wp_is_writable().
 *
 * @param string $path Path.
 * @return bool
 */
function wp_is_writable( $path ) {
    return is_writable( $path );
}
