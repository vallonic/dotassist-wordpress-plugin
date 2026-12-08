<?php
/**
 * What the site owner sets: which property the widget belongs to, whether it shows, and the
 * key that signs who a signed-in customer is.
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

	/** The signing key, apart and never autoloaded: it is read only when a token is made. */
	const SECRET_OPTION = 'vallonic_assistant_identity_secret';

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
		return $option === self::SECRET_OPTION ? false : $autoload;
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
		);
	}

	/**
	 * @return array{property_id: string, enabled: bool}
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
