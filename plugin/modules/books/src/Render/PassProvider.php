<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The answer of Otherguise to the filter `othergate_allow_anonymous`.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Render;

defined( 'ABSPATH' ) || exit;

/**
 * Lets the rendering server through the plugin Othergate (slice 238): at the stage `gate` a valid token is enough, at the stage `page` the post shown must
 * also be the one of the token. For any other request it returns **the value it received**, never `false`, so that another provider can say yes. Without
 * Othergate the filter is never applied.
 */
final class PassProvider {
	/**
	 * Checks the token.
	 *
	 * @var PassToken
	 */
	private $token;

	/**
	 * Gives the token of the address, an empty string for none.
	 *
	 * @var callable
	 */
	private $presented;

	/**
	 * Gives the id of the post that the main query shows.
	 *
	 * @var callable
	 */
	private $queried;

	/**
	 * Builds the provider.
	 *
	 * @param PassToken|null $token     Defaults to the token of the site.
	 * @param callable|null  $presented Defaults to a read of `books_pass` in the query string.
	 * @param callable|null  $queried   Defaults to `get_queried_object_id`.
	 */
	public function __construct( ?PassToken $token = null, $presented = null, $queried = null ) {
		$this->token     = $token ?? new PassToken();
		$this->presented = $presented ?? static function () {
			$value = filter_input( INPUT_GET, PassToken::ARGUMENT, FILTER_UNSAFE_RAW );

			return is_string( $value ) ? $value : '';
		};
		$this->queried   = $queried ?? 'get_queried_object_id';
	}

	/**
	 * The token for the address of the rendering server: empty unless the plugin Othergate is there (without it nothing asks for a pass, and the token
	 * would only show in the logs).
	 *
	 * @param int $post_id Post.
	 * @return string
	 */
	public static function token_for( $post_id ) {
		return class_exists( '\\Othergate\\Guard', false ) ? ( new PassToken() )->token( (int) $post_id ) : '';
	}

	/**
	 * Adds the filter. At the latest on `plugins_loaded`: the gate of Othergate runs on `init`, priority 0.
	 *
	 * @param callable $add_action Adds an action or a filter.
	 * @return void
	 */
	public static function register( $add_action ) {
		$add_action( 'othergate_allow_anonymous', array( new self(), 'answer' ), 10, 2 );
	}

	/**
	 * Answers the filter `othergate_allow_anonymous`.
	 *
	 * @param mixed  $allowed What the earlier providers answered.
	 * @param string $stage   `gate` or `page`.
	 * @return mixed
	 */
	public function answer( $allowed, $stage = '' ) {
		$presented = (string) ( $this->presented )();

		if ( '' === $presented || ! in_array( $stage, array( 'gate', 'page' ), true ) ) {
			return $allowed;
		}

		$post = $this->token->post_of( $presented );

		if ( $post <= 0 ) {
			return $allowed;
		}

		if ( 'page' === $stage && (int) ( $this->queried )() !== $post ) {
			return $allowed;
		}

		return true;
	}
}
