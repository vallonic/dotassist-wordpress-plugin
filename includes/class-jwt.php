<?php
/**
 * A JSON Web Token signed with HS256, the only kind this plugin makes.
 *
 * Small on purpose: no dependency to ship, and a standard format the app can check with any
 * JWT library.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Jwt {

	/**
	 * @param array<string, mixed> $claims
	 */
	public static function encode( array $claims, $secret ) {
		$header  = self::base64url( (string) wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT' ) ) );
		$payload = self::base64url( (string) wp_json_encode( $claims ) );
		$signed  = $header . '.' . $payload;

		return $signed . '.' . self::base64url( hash_hmac( 'sha256', $signed, (string) $secret, true ) );
	}

	/**
	 * The claims of a token this key signed and that has not expired, else null. For tests and
	 * the demo; the app checks tokens on its own side.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function decode( $token, $secret, $now ) {
		$parts = explode( '.', (string) $token );

		if ( count( $parts ) !== 3 ) {
			return null;
		}

		$expected = self::base64url( hash_hmac( 'sha256', $parts[0] . '.' . $parts[1], (string) $secret, true ) );

		if ( ! hash_equals( $expected, $parts[2] ) ) {
			return null;
		}

		$claims = json_decode( (string) self::unbase64url( $parts[1] ), true );

		if ( ! is_array( $claims ) || ! isset( $claims['exp'] ) || (int) $claims['exp'] < (int) $now ) {
			return null;
		}

		return $claims;
	}

	private static function base64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	private static function unbase64url( $data ) {
		return base64_decode( strtr( $data, '-_', '+/' ), true );
	}
}
