<?php
/**
 * Answers the Assistant about an order, so it can tell a customer where their order is.
 *
 * Instead of WooCommerce's REST API on purpose: a REST API key reads every order with every
 * customer's name, address and phone number. This route answers two questions only, and never
 * with anyone's details:
 *
 * - One order, by its number together with the postcode or the e-mail address it was placed with,
 *   as WooCommerce's own order tracking form asks. An unknown number and a wrong postcode get
 *   the same empty answer.
 * - The latest orders of a signed-in customer, only with the token this site itself signed for
 *   that customer (Identity): the app's word alone lists nobody's orders.
 *
 * What comes back is the order number, its status, dates, the items and tracking. No names,
 * addresses, e-mail addresses or phone numbers.
 *
 * Only the app may ask: each request is a JWT signed with the app's Ed25519 key for this site,
 * checked with the public key from Connect, for this site, valid for a minute and used once. The
 * site's database holds nothing that can make one. And this site counts the orders it did not
 * find: after MAX_MISSES in an hour it answers nobody for the rest of that hour, so order numbers
 * cannot be guessed through it even with the app's key.
 *
 * The owner can turn it off in the settings; without WooCommerce or before Connect it is off.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

use WC_Order;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Orders {

	const ROUTE = '/orders';

	/** The most a request may be valid for; the app makes them for a minute. */
	const MAX_REQUEST_LIFETIME = 120;

	/** Seconds the clocks may differ. */
	const CLOCK_SKEW = 60;

	/** Orders not found per hour, from all conversations together, before the route stops. */
	const MAX_MISSES = 60;

	const MISSES_TRANSIENT = 'vallonic_assistant_order_misses';

	/** The most orders a signed-in customer gets back. */
	const LATEST = 5;

	/** Statuses that are not an order the customer placed. */
	const SKIPPED_STATUSES = array( 'checkout-draft', 'trash', 'auto-draft' );

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_route' ) );
	}

	public function register_route() {
		register_rest_route(
			Identity::REST_NAMESPACE,
			self::ROUTE,
			array(
				'methods'             => 'POST',
				'callback'            => array( $this, 'respond' ),
				// The signed request is the check; there is no WordPress user behind it.
				'permission_callback' => '__return_true',
			)
		);
	}

	public function respond( WP_REST_Request $request ) {
		if ( ! Settings::orders_enabled() ) {
			return new WP_Error( 'vallonic_assistant_orders_off', 'Not available.', array( 'status' => 404 ) );
		}

		$question = $this->question( $request->get_param( 'request' ), time() );

		if ( $question === null ) {
			return new WP_Error( 'vallonic_assistant_refused', 'Refused.', array( 'status' => 403 ) );
		}

		if ( $this->misses() >= self::MAX_MISSES ) {
			return $this->answer( array( 'error' => 'busy' ), 429 );
		}

		if ( $question['lookup'] === 'customer' ) {
			return $this->answer( array( 'orders' => $this->customer_orders( $question['identity'] ?? '' ) ) );
		}

		$order = $this->order(
			(string) ( $question['number'] ?? '' ),
			(string) ( $question['postcode'] ?? '' ),
			(string) ( $question['email'] ?? '' )
		);

		if ( $order === null ) {
			$this->miss();

			return $this->answer( array( 'orders' => array() ) );
		}

		return $this->answer( array( 'orders' => array( self::describe( $order ) ) ) );
	}

	/**
	 * The claims of a request the app signed for this site, valid now and not seen before, or
	 * null.
	 *
	 * @return array<string, mixed>|null
	 */
	public function question( $token, $now ) {
		$connection = Settings::connection();

		if ( $connection === null || ! is_string( $token ) || strlen( $token ) > 8192 ) {
			return null;
		}

		$claims = Jwt::decode_eddsa( $token, Jwt::unbase64url( $connection['app_public_key'] ), $now );

		if ( $claims === null
			|| ( $claims['aud'] ?? null ) !== self::host()
			|| ( $claims['sub'] ?? null ) !== Settings::property_id()
			|| ! is_int( $claims['iat'] ?? null )
			|| $claims['iat'] > $now + self::CLOCK_SKEW
			|| $claims['exp'] - $claims['iat'] > self::MAX_REQUEST_LIFETIME
			|| ! in_array( $claims['lookup'] ?? null, array( 'order', 'customer' ), true )
			|| ! is_string( $claims['jti'] ?? null ) || $claims['jti'] === '' ) {
			return null;
		}

		// Once: a request that leaked (a log, a proxy) does not work a second time.
		$seen = 'vallonic_assistant_jti_' . md5( $claims['jti'] );

		if ( get_transient( $seen ) !== false ) {
			return null;
		}

		set_transient( $seen, 1, self::MAX_REQUEST_LIFETIME + self::CLOCK_SKEW );

		return $claims;
	}

	/**
	 * The order with this number, when the postcode or the e-mail address matches it; null for
	 * an unknown number and a wrong postcode alike. The number goes through WooCommerce's own
	 * filter, so plugins that number orders their own way are followed, as in its tracking form.
	 */
	public function order( $number, $postcode, $email ) {
		$number = ltrim( trim( $number ), '#' );

		if ( $number === '' || strlen( $number ) > 64 || ( $postcode === '' && $email === '' ) ) {
			return null;
		}

		$order = wc_get_order( apply_filters( 'woocommerce_shortcode_order_tracking_order_id', $number ) );

		if ( ! $order instanceof WC_Order || in_array( $order->get_status(), self::SKIPPED_STATUSES, true )
			|| (string) $order->get_order_number() !== $number ) {
			return null;
		}

		$postcode = self::postcode( $postcode );
		$matches  = ( $postcode !== '' && in_array( $postcode, array( self::postcode( $order->get_billing_postcode() ), self::postcode( $order->get_shipping_postcode() ) ), true ) )
			|| ( $email !== '' && $order->get_billing_email() !== '' && strtolower( trim( $email ) ) === strtolower( $order->get_billing_email() ) );

		return $matches ? $order : null;
	}

	/**
	 * The latest orders of the customer in a token this site signed (Identity), for this
	 * property, still valid. None without one.
	 *
	 * @return list<array<string, mixed>>
	 */
	public function customer_orders( $identity ) {
		$connection = Settings::connection();
		$claims     = $connection === null ? null : Jwt::decode_eddsa( $identity, sodium_crypto_sign_publickey_from_secretkey( Settings::signing_key() ), time() );

		if ( $claims === null || ( $claims['aud'] ?? null ) !== Settings::property_id()
			|| ! is_int( $claims['iat'] ?? null ) || $claims['exp'] - $claims['iat'] > Identity::TTL
			|| ! ctype_digit( (string) ( $claims['sub'] ?? '' ) ) || (int) $claims['sub'] <= 0 ) {
			return array();
		}

		$orders = wc_get_orders(
			array(
				'customer_id' => (int) $claims['sub'],
				'type'        => 'shop_order',
				'limit'       => self::LATEST + 3,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);

		$described = array();

		foreach ( $orders as $order ) {
			if ( $order instanceof WC_Order && ! in_array( $order->get_status(), self::SKIPPED_STATUSES, true ) ) {
				$described[] = self::describe( $order );
			}
		}

		return array_slice( $described, 0, self::LATEST );
	}

	/**
	 * What the Assistant may know of an order: nothing about the person.
	 *
	 * @return array<string, mixed>
	 */
	public static function describe( WC_Order $order ) {
		$items = array();

		foreach ( $order->get_items() as $item ) {
			$items[] = array(
				'name'     => wp_strip_all_tags( $item->get_name() ),
				'quantity' => (int) $item->get_quantity(),
			);
		}

		$created   = $order->get_date_created();
		$completed = $order->get_date_completed();

		return array(
			'number'    => (string) $order->get_order_number(),
			'status'    => wc_get_order_status_name( $order->get_status() ),
			'created'   => $created ? $created->date_i18n( 'Y-m-d' ) : null,
			'completed' => $completed ? $completed->date_i18n( 'Y-m-d' ) : null,
			'items'     => $items,
			'tracking'  => self::tracking( $order ),
		);
	}

	/**
	 * Track and trace from WooCommerce Shipment Tracking, the common plugin for it. Another
	 * plugin's can be added with the vallonic_assistant_order_tracking filter, as a list of
	 * carrier, code and url.
	 *
	 * @return list<array{carrier: string, code: string, url: string}>
	 */
	public static function tracking( WC_Order $order ) {
		$tracking = array();
		$stored   = $order->get_meta( '_wc_shipment_tracking_items' );

		foreach ( is_array( $stored ) ? $stored : array() as $parcel ) {
			if ( ! is_array( $parcel ) || empty( $parcel['tracking_number'] ) ) {
				continue;
			}

			$tracking[] = array(
				'carrier' => (string) ( $parcel['custom_tracking_provider'] ?? '' ) !== '' ? (string) $parcel['custom_tracking_provider'] : (string) ( $parcel['tracking_provider'] ?? '' ),
				'code'    => (string) $parcel['tracking_number'],
				'url'     => esc_url_raw( (string) ( $parcel['custom_tracking_link'] ?? '' ) ),
			);
		}

		return array_values( (array) apply_filters( 'vallonic_assistant_order_tracking', $tracking, $order ) );
	}

	/**
	 * This site's host as the app stores a domain: lower case, without www. and port.
	 */
	public static function host() {
		$host = strtolower( (string) wp_parse_url( home_url( '/' ), PHP_URL_HOST ) );

		return (string) preg_replace( '/^www\./', '', $host );
	}

	private static function postcode( $value ) {
		return strtoupper( (string) preg_replace( '/[^a-z0-9]/i', '', (string) $value ) );
	}

	private function misses() {
		$misses = get_transient( self::MISSES_TRANSIENT );

		return is_array( $misses ) && ( $misses['until'] ?? 0 ) > time() ? (int) $misses['count'] : 0;
	}

	/** One more order not found, in a window of an hour from the first. */
	private function miss() {
		$misses = get_transient( self::MISSES_TRANSIENT );
		$misses = is_array( $misses ) && ( $misses['until'] ?? 0 ) > time()
			? $misses
			: array(
				'count' => 0,
				'until' => time() + HOUR_IN_SECONDS,
			);

		++$misses['count'];

		set_transient( self::MISSES_TRANSIENT, $misses, max( 1, $misses['until'] - time() ) );
	}

	private function answer( array $body, $status = 200 ) {
		$response = new WP_REST_Response( $body, $status );
		$response->header( 'Cache-Control', 'no-store, private' );

		return $response;
	}
}
