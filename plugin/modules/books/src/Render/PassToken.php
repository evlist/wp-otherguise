<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The token that lets the rendering server read one page of a site that is closed to anonymous visitors.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Render;

defined( 'ABSPATH' ) || exit;

/**
 * `<post id>.<expiry>.<hmac>` (slice 238): valid for one hour, for one post. The label of the signature is its own, so that the token of the merge
 * (`MergeAccess`) cannot stand for it, nor the other way round. It shows in the logs of the web server, hence its short life.
 */
final class PassToken {
	/**
	 * Name of the query argument that carries the token.
	 */
	public const ARGUMENT = 'books_pass';

	/**
	 * How long a token is valid, in seconds.
	 */
	public const LIFETIME = 3600;

	/**
	 * Label of the signature.
	 */
	private const LABEL = 'books-pass';

	/**
	 * Returns the time.
	 *
	 * @var callable
	 */
	private $now;

	/**
	 * Returns the secret key.
	 *
	 * @var callable
	 */
	private $secret;

	/**
	 * Builds the service.
	 *
	 * @param callable|null $now    Defaults to `time`.
	 * @param callable|null $secret Defaults to `wp_salt( 'auth' )`.
	 */
	public function __construct( $now = null, $secret = null ) {
		$this->now    = $now ?? 'time';
		$this->secret = $secret ?? static function () {
			return wp_salt( 'auth' );
		};
	}

	/**
	 * A token for a post, for an hour.
	 *
	 * @param int $post_id Post.
	 * @return string
	 */
	public function token( $post_id ) {
		$expires = (int) ( $this->now )() + self::LIFETIME;

		return (int) $post_id . '.' . $expires . '.' . $this->signature( (int) $post_id, $expires );
	}

	/**
	 * The post of a token that is well formed, signed and not expired; 0 for any other token.
	 *
	 * @param string $token The token.
	 * @return int
	 */
	public function post_of( $token ) {
		if ( 1 !== preg_match( '/^([0-9]{1,12})\.([0-9]{1,12})\.([0-9a-f]{64})$/', (string) $token, $parts ) ) {
			return 0;
		}

		$post    = (int) $parts[1];
		$expires = (int) $parts[2];

		return $post > 0 && $expires >= (int) ( $this->now )() && hash_equals( $this->signature( $post, $expires ), $parts[3] ) ? $post : 0;
	}

	/**
	 * The signature of a post and an expiry.
	 *
	 * @param int $post_id Post.
	 * @param int $expires Expiry.
	 * @return string
	 */
	private function signature( $post_id, $expires ) {
		return hash_hmac( 'sha256', self::LABEL . '|' . $post_id . '|' . $expires, (string) ( $this->secret )() );
	}
}
