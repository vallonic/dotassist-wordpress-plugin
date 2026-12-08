<?php
/**
 * Tells the Assistant who a signed-in customer is, in a token this site signs.
 *
 * WordPress and WooCommerce have no built-in way to prove the signed-in customer to another
 * service (Shopify has its app proxy, Shopware its app token), so this plugin does it:
 *
 * - On a page for a signed-in visitor, the widget's settings get the address of the route
 *   below and a REST nonce. Nothing personal is in the page itself: a caching plugin that
 *   wrongly caches a signed-in page would otherwise hand one customer's token to the next.
 * - The widget asks the route when the Assistant needs to know who it is talking to. The
 *   route answers only with the site's own login cookie plus that nonce (WordPress' REST
 *   cookie authentication), so another site cannot fetch a token on the customer's behalf.
 * - The answer is a JWT valid for 10 minutes. After Connect it is EdDSA, signed with this site's
 *   own Ed25519 key, whose public half the app got at Connect: the app cannot make one itself.
 *   With a key pasted from the dashboard instead, it is HS256 with that key.
 *
 * The app looks orders up by `sub`, the WordPress user id, which WooCommerce uses as the
 * customer id. `email` is the account's address as the customer set it; WooCommerce lets a
 * customer change it without confirming, so it is a hint, not proof of the mailbox.
 *
 * The widget asks again for later messages; the app hands that token to this site's order route
 * (Orders) as the customer's own proof when they ask for their orders.
 *
 * Without a key and a property id the route answers 404 and the page carries nothing.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

use WP_Error;
use WP_REST_Request;
use WP_REST_Response;
use WP_User;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Identity {

	const REST_NAMESPACE = 'vallonic-assistant/v1';

	const ROUTE = '/identity';

	/** Seconds a token holds: long enough for one exchange with the app, too short to reuse. */
	const TTL = 600;

	/** Changes when the claims change, so the app can tell the formats apart. */
	const TOKEN_VERSION = 1;

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	public static function enabled() {
		return Settings::property_id() !== '' && ( Settings::connection() !== null || Settings::secret() !== '' );
	}

	/**
	 * What the widget's settings get for this page: the route and a nonce, only for a
	 * signed-in visitor on a site with a key.
	 *
	 * @return array<string, mixed>
	 */
	public static function widget_config() {
		if ( ! self::enabled() || ! is_user_logged_in() ) {
			return array();
		}

		return array(
			'identity' => array(
				'url'      => rest_url( self::REST_NAMESPACE . self::ROUTE ),
				'nonce'    => wp_create_nonce( 'wp_rest' ),
				'platform' => self::platform(),
			),
		);
	}

	public function register_route() {
		register_rest_route(
			self::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'GET',
				'callback'            => array( $this, 'respond' ),
				'permission_callback' => 'is_user_logged_in',
			)
		);
	}

	public function respond( WP_REST_Request $request ) {
		if ( ! self::enabled() ) {
			return new WP_Error( 'vallonic_assistant_identity_off', 'Not available.', array( 'status' => 404 ) );
		}

		$response = new WP_REST_Response(
			array(
				'token'      => self::token_for( wp_get_current_user(), time() ),
				'expires_in' => self::TTL,
			)
		);

		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}

	/**
	 * The signed token for one user at one moment. Public for the demo's token command.
	 */
	public static function token_for( WP_User $user, $now ) {
		$claims = array(
			'v'        => self::TOKEN_VERSION,
			'iss'      => home_url( '/' ),
			'aud'      => Settings::property_id(),
			'sub'      => (string) $user->ID,
			'email'    => (string) $user->user_email,
			'platform' => self::platform(),
			'iat'      => (int) $now,
			'exp'      => (int) $now + self::TTL,
			'jti'      => wp_generate_uuid4(),
		);

		$connection = Settings::connection();

		if ( $connection !== null ) {
			return Jwt::encode_eddsa( $claims, Settings::signing_key(), $connection['site_id'] );
		}

		return Jwt::encode( $claims, Settings::secret() );
	}

	public static function platform() {
		return class_exists( 'WooCommerce' ) ? 'woocommerce' : 'wordpress';
	}
}
