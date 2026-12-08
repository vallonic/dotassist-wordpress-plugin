<?php
/**
 * What the site owner sets: which property the widget belongs to, whether it shows, whether the
 * Assistant may look up orders, and a key pasted from the dashboard for a site that cannot
 * Connect. What Connect stores (this site's own key pair, the app's public key) is not a field.
 *
 * Registered on init, not only in the admin, so a value written by WP-CLI or another plugin
 * passes the same checks as one saved on the settings page.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	const GROUP = 'vallonic_assistant';

	/** Property id and on/off, together. */
	const OPTION = 'vallonic_assistant_settings';

	/** A key pasted from the dashboard, apart and never autoloaded: read only when a token is made. */
	const SECRET_OPTION = 'vallonic_assistant_identity_secret';

	/**
	 * What Connect got from the app: the connection's id and the app's public key, which checks
	 * what the app asks this site. Nothing secret.
	 */
	const CONNECTION_OPTION = 'vallonic_assistant_connection';

	/**
	 * This site's own Ed25519 secret key from Connect, never autoloaded and never sent anywhere:
	 * it signs who a signed-in customer is. The app holds only its public half.
	 */
	const SIGNING_KEY_OPTION = 'vallonic_assistant_signing_key';

	/** The form field that clears the key; an empty key field keeps it. */
	const SECRET_REMOVE_FIELD = 'vallonic_assistant_identity_secret_remove';

	/** Shorter keys are refused: the key is all that stands between a token and a forgery. */
	const SECRET_MIN_LENGTH = 32;

	const UUID_PATTERN = '/[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}/i';

	public function init() {
		add_action( 'init', array( $this, 'register' ) );
		add_filter( 'wp_default_autoload_value', array( $this, 'keep_secret_out_of_autoload' ), 10, 2 );
	}

	/**
	 * WordPress 6.6+ decides autoload anew on every update_option without an explicit flag,
	 * which put the key back on 'auto' after it was added as 'off'. This holds for every way
	 * the key is saved: the settings page, WP-CLI, another plugin.
	 */
	public function keep_secret_out_of_autoload( $autoload, $option ) {
		return in_array( $option, array( self::SECRET_OPTION, self::SIGNING_KEY_OPTION ), true ) ? false : $autoload;
	}

	public function register() {
		register_setting(
			self::GROUP,
			self::OPTION,
			array(
				'type'              => 'object',
				'sanitize_callback' => array( $this, 'sanitize_settings' ),
				'default'           => self::defaults(),
				'show_in_rest'      => false,
			)
		);

		register_setting(
			self::GROUP,
			self::SECRET_OPTION,
			array(
				'type'              => 'string',
				'sanitize_callback' => array( $this, 'sanitize_secret' ),
				'default'           => '',
				'show_in_rest'      => false,
			)
		);
	}

	public static function defaults() {
		return array(
			'property_id' => '',
			'enabled'     => true,
			'orders'      => true,
		);
	}

	/**
	 * @return array{property_id: string, enabled: bool, orders: bool}
	 */
	public static function get() {
		$stored = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $stored ) ? $stored : array() );
	}

	public static function property_id() {
		return (string) self::get()['property_id'];
	}

	public static function secret() {
		return (string) get_option( self::SECRET_OPTION, '' );
	}

	/**
	 * The connection from Connect, or null when the site has not connected (or connected
	 * before the plugin had key pairs).
	 *
	 * @return array{site_id: string, app_public_key: string}|null
	 */
	public static function connection() {
		$stored = get_option( self::CONNECTION_OPTION, array() );

		if ( ! is_array( $stored ) || empty( $stored['site_id'] ) || empty( $stored['app_public_key'] ) || self::signing_key() === '' ) {
			return null;
		}

		return array(
			'site_id'        => (string) $stored['site_id'],
			'app_public_key' => (string) $stored['app_public_key'],
		);
	}

	/**
	 * This site's own secret key, raw (64 bytes), or '' without one.
	 */
	public static function signing_key() {
		$key = Jwt::unbase64url( (string) get_option( self::SIGNING_KEY_OPTION, '' ) );

		return is_string( $key ) && strlen( $key ) === 64 ? $key : '';
	}

	/** Whether the owner lets the Assistant look up orders, and the site can be asked. */
	public static function orders_enabled() {
		return ! empty( self::get()['orders'] ) && self::connection() !== null && class_exists( 'WooCommerce' );
	}

	/**
	 * The owner pastes the whole installation code or only the id in it; the id is the one
	 * UUID the code holds.
	 */
	public function sanitize_settings( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::get();
		$raw     = isset( $input['property_id'] ) ? trim( (string) $input['property_id'] ) : '';
		$id      = '';

		if ( $raw !== '' ) {
			if ( preg_match( self::UUID_PATTERN, $raw, $match ) ) {
				$id = strtolower( $match[0] );
			} else {
				$id = $current['property_id'];
				$this->error( 'property_id', __( 'No ID found in what you pasted. Copy the installation code from the dashboard again.', 'vallonic-assistant' ) );
			}
		}

		return array(
			'property_id' => $id,
			'enabled'     => ! empty( $input['enabled'] ),
			// Only from the form when it showed the box (WooCommerce active): saving the page
			// without it keeps the choice.
			'orders'      => empty( $input['orders_shown'] ) && ! isset( $input['orders'] ) ? (bool) $current['orders'] : ! empty( $input['orders'] ),
		);
	}

	/**
	 * An empty field keeps the key, so saving the page does not clear it; the remove box
	 * clears it. options.php has checked the form's nonce before this runs.
	 */
	public function sanitize_secret( $input ) {
		$current = self::secret();

		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified by options.php.
		if ( ! empty( $_POST[ self::SECRET_REMOVE_FIELD ] ) ) {
			return '';
		}

		$secret = trim( (string) $input );

		if ( $secret === '' ) {
			return $current;
		}

		if ( strlen( $secret ) < self::SECRET_MIN_LENGTH ) {
			$this->error( 'secret', __( 'The key must be at least 32 characters. The previous key was kept.', 'vallonic-assistant' ) );

			return $current;
		}

		return $secret;
	}

	private function error( $code, $message ) {
		if ( function_exists( 'add_settings_error' ) ) {
			add_settings_error( self::GROUP, 'vallonic_assistant_' . $code, $message );
		}
	}
}
