<?php
/**
 * JSON Web Tokens: EdDSA (Ed25519) after Connect, HS256 with a key pasted from the dashboard.
 *
 * Small on purpose: no dependency to ship, and a standard format the app can check with any
 * JWT library. Ed25519 is libsodium's, which PHP has built in and WordPress ships a fallback for
 * (sodium_compat).
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Jwt {

	/**
	 * Signed with a shared key, for a key pasted from the dashboard.
	 *
	 * @param array<string, mixed> $claims
	 */
	public static function encode( array $claims, $secret ) {
		$header  = self::base64url( (string) wp_json_encode( array( 'alg' => 'HS256', 'typ' => 'JWT' ) ) );
		$payload = self::base64url( (string) wp_json_encode( $claims ) );
		$signed  = $header . '.' . $payload;

		return $signed . '.' . self::base64url( hash_hmac( 'sha256', $signed, (string) $secret, true ) );
	}

	/**
	 * Signed with this site's own Ed25519 secret key (raw, 64 bytes); `kid` tells the app which
	 * connection's public key checks it.
	 *
	 * @param array<string, mixed> $claims
	 */
	public static function encode_eddsa( array $claims, $secret_key, $kid ) {
		$header  = self::base64url(
			(string) wp_json_encode(
				array(
					'alg' => 'EdDSA',
					'typ' => 'JWT',
					'kid' => (string) $kid,
				)
			)
		);
		$payload = self::base64url( (string) wp_json_encode( $claims ) );
		$signed  = $header . '.' . $payload;

		return $signed . '.' . self::base64url( sodium_crypto_sign_detached( $signed, $secret_key ) );
	}

	/**
	 * The claims of an EdDSA token this public key (raw, 32 bytes) signed and that has not
	 * expired, else null.
	 *
	 * @return array<string, mixed>|null
	 */
	public static function decode_eddsa( $token, $public_key, $now ) {
		$parts = explode( '.', (string) $token );

		if ( count( $parts ) !== 3 || strlen( (string) $public_key ) !== 32 ) {
			return null;
		}

		$header    = json_decode( (string) self::unbase64url( $parts[0] ), true );
		$signature = self::unbase64url( $parts[2] );

		if ( ! is_array( $header ) || ( $header['alg'] ?? null ) !== 'EdDSA' || ! is_string( $signature ) || strlen( $signature ) !== 64 ) {
			return null;
		}

		try {
			if ( ! sodium_crypto_sign_verify_detached( $signature, $parts[0] . '.' . $parts[1], $public_key ) ) {
				return null;
			}
		} catch ( \Exception $e ) {
			return null;
		}

		return self::unexpired( $parts[1], $now );
	}

	/**
	 * The claims of an HS256 token this key signed and that has not expired, else null. For
	 * tests and the demo; the app checks tokens on its own side.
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

		return self::unexpired( $parts[1], $now );
	}

	public static function base64url( $data ) {
		return rtrim( strtr( base64_encode( $data ), '+/', '-_' ), '=' );
	}

	public static function unbase64url( $data ) {
		return base64_decode( strtr( (string) $data, '-_', '+/' ), true );
	}

	/**
	 * @return array<string, mixed>|null
	 */
	private static function unexpired( $payload, $now ) {
		$claims = json_decode( (string) self::unbase64url( $payload ), true );

		if ( ! is_array( $claims ) || ! isset( $claims['exp'] ) || ! is_int( $claims['exp'] ) || $claims['exp'] <= (int) $now ) {
			return null;
		}

		return $claims;
	}
}
