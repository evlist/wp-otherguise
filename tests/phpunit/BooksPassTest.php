<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * Tests of the pass for the plugin Othergate (slice 238).
 *
 * @package Otherguise
 */

use Otherguise\Books\Merge\MergeAccess;
use Otherguise\Books\Render\PassProvider;
use Otherguise\Books\Render\PassToken;
use PHPUnit\Framework\TestCase;

/**
 * No WordPress: the time, the secret, the address and the main query are doubles.
 *
 * @covers \Otherguise\Books\Render\PassToken
 * @covers \Otherguise\Books\Render\PassProvider
 */
class BooksPassTest extends TestCase {

	/**
	 * The time of the test.
	 *
	 * @var int
	 */
	private $time = 1000000;

	/**
	 * Builds the token service.
	 *
	 * @return PassToken
	 */
	private function token() {
		return new PassToken( fn() => $this->time, static fn() => 'secret' );
	}

	/**
	 * Builds a provider for an address that carries a token and a main query that shows a post.
	 *
	 * @param string $presented The token of the address.
	 * @param int    $queried   The post shown.
	 * @return PassProvider
	 */
	private function provider( $presented, $queried ) {
		return new PassProvider( $this->token(), static fn() => $presented, static fn() => $queried );
	}

	/**
	 * A token is good for its post, for an hour.
	 *
	 * @return void
	 */
	public function test_a_token_is_valid_for_its_post_for_an_hour(): void {
		$token = $this->token()->token( 12 );

		$this->assertSame( 12, $this->token()->post_of( $token ) );
		$this->time += PassToken::LIFETIME;
		$this->assertSame( 12, $this->token()->post_of( $token ), 'Still valid at the very end.' );
		$this->time += 1;
		$this->assertSame( 0, $this->token()->post_of( $token ), 'Expired.' );
	}

	/**
	 * Forged, altered or foreign tokens are refused.
	 *
	 * @return void
	 */
	public function test_an_altered_malformed_or_foreign_token_is_refused(): void {
		$token = $this->token()->token( 12 );
		$parts = explode( '.', $token );

		$this->assertSame( 0, $this->token()->post_of( '13.' . $parts[1] . '.' . $parts[2] ), 'Another post with the same signature.' );
		$this->assertSame( 0, $this->token()->post_of( '12.' . ( (int) $parts[1] + 5 ) . '.' . $parts[2] ), 'Another expiry.' );
		$this->assertSame( 0, $this->token()->post_of( substr( $token, 0, -1 ) . '0' ) );
		$this->assertSame( 0, $this->token()->post_of( '' ) );
		$this->assertSame( 0, $this->token()->post_of( 'x.y.z' ) );
		$this->assertSame( 0, $this->token()->post_of( '0.' . $parts[1] . '.' . $parts[2] ) );

		$other = new PassToken( fn() => $this->time, static fn() => 'another secret' );
		$this->assertSame( 0, $this->token()->post_of( $other->token( 12 ) ), 'Another site.' );
	}

	/**
	 * The merge token and the pass cannot stand for one another.
	 *
	 * @return void
	 */
	public function test_the_merge_token_and_the_pass_do_not_stand_for_one_another(): void {
		$access = new MergeAccess( fn() => $this->time, static fn() => 'secret', static fn() => false, static fn() => '' );
		$merge  = $access->token( 12 );

		$this->assertSame( 0, $this->token()->post_of( '12.' . $merge ), 'A merge token made into a pass.' );

		$parts = explode( '.', $this->token()->token( 12 ) );
		$this->assertFalse( $access->valid( 12, $parts[1] . '.' . $parts[2] ), 'A pass used as a merge token.' );
	}

	/**
	 * Both stages must say yes, the second one for the right post.
	 *
	 * @return void
	 */
	public function test_both_stages_say_yes_and_the_page_must_be_the_post_of_the_token(): void {
		$token = $this->token()->token( 12 );

		$this->assertTrue( $this->provider( $token, 0 )->answer( false, 'gate' ), 'The gate knows only the address.' );
		$this->assertFalse( $this->provider( $token, 0 )->answer( false, 'page' ), 'No post shown.' );
		$this->assertFalse( $this->provider( $token, 13 )->answer( false, 'page' ), 'Another post.' );
		$this->assertTrue( $this->provider( $token, 12 )->answer( false, 'page' ) );
	}

	/**
	 * Any other request gets the value that was received, never false.
	 *
	 * @return void
	 */
	public function test_any_other_request_keeps_the_value_received(): void {
		$token = $this->token()->token( 12 );

		$this->assertTrue( $this->provider( '', 12 )->answer( true, 'gate' ), 'No token: another provider said yes.' );
		$this->assertFalse( $this->provider( '', 12 )->answer( false, 'gate' ) );
		$this->assertTrue( $this->provider( 'junk', 12 )->answer( true, 'page' ) );
		$this->assertSame( 'yes', $this->provider( $token, 12 )->answer( 'yes', 'other' ), 'An unknown stage.' );
		$this->assertSame( 'yes', $this->provider( $token, 13 )->answer( 'yes', 'page' ), 'A token for another post.' );
	}

	/**
	 * The filter is added.
	 *
	 * @return void
	 */
	public function test_the_filter_is_added_with_two_arguments(): void {
		$calls = array();
		PassProvider::register(
			static function ( ...$args ) use ( &$calls ) {
				$calls[] = $args;
			}
		);

		$this->assertSame( 'othergate_allow_anonymous', $calls[0][0] );
		$this->assertInstanceOf( PassProvider::class, $calls[0][1][0] );
		$this->assertSame( 2, $calls[0][3] );
	}

	/**
	 * Without Othergate no token is made.
	 *
	 * @return void
	 */
	public function test_without_othergate_no_token_is_made(): void {
		$this->assertSame( '', PassProvider::token_for( 12 ) );
	}
}
