<?php
/**
 * SPDX-FileCopyrightText: 2026 Eric van der Vlist <vdv@dyomedea.com>
 * SPDX-License-Identifier: GPL-3.0-or-later
 *
 * The addresses of a site in the transfer file.
 *
 * @package Otherguise
 */

namespace Otherguise\Books\Transfer;

defined( 'ABSPATH' ) || exit;

/**
 * Replaces the addresses of a site by placeholders (`{{site}}`, `{{uploads}}`) and back (slice 236): the file holds **no absolute address of a site**. The
 * form with escaped slashes (`https:\/\/…`, as in a JSON) has its own placeholder (`{{site|json}}`).
 */
final class Placeholders {
	/**
	 * Turns the addresses of the site into placeholders.
	 *
	 * @param string                $text      Text.
	 * @param array<string, string> $addresses Name => address.
	 * @return string
	 */
	public static function encode( $text, array $addresses ) {
		foreach ( self::ordered( $addresses ) as $name => $address ) {
			$text = str_replace( array( addcslashes( $address, '/' ), $address ), array( '{{' . $name . '|json}}', '{{' . $name . '}}' ), (string) $text );
		}

		return (string) $text;
	}

	/**
	 * Turns the placeholders into the addresses of the site.
	 *
	 * @param string                $text      Text.
	 * @param array<string, string> $addresses Name => address.
	 * @return string
	 */
	public static function decode( $text, array $addresses ) {
		foreach ( $addresses as $name => $address ) {
			$text = str_replace( array( '{{' . $name . '|json}}', '{{' . $name . '}}' ), array( addcslashes( $address, '/' ), $address ), (string) $text );
		}

		return (string) $text;
	}

	/**
	 * Whether a text still holds an absolute address of one of the sites.
	 *
	 * @param string                $text      Text.
	 * @param array<string, string> $addresses Name => address.
	 * @return bool
	 */
	public static function holds( $text, array $addresses ) {
		foreach ( $addresses as $address ) {
			if ( '' !== $address && ( false !== strpos( (string) $text, $address ) || false !== strpos( (string) $text, addcslashes( $address, '/' ) ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * The longest address first (the uploads are below the site).
	 *
	 * @param array<string, string> $addresses Name => address.
	 * @return array<string, string>
	 */
	private static function ordered( array $addresses ) {
		$addresses = array_filter(
			$addresses,
			static function ( $address ) {
				return '' !== (string) $address;
			}
		);

		uasort(
			$addresses,
			static function ( $a, $b ) {
				return strlen( (string) $b ) <=> strlen( (string) $a );
			}
		);

		return $addresses;
	}
}
