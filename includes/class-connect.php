<?php
/**
 * "Connect": the admin is sent to the dashboard, picks the property there, and comes back with
 * a one-time code. This server trades the code with the app, server to server: it sends the
 * public half of a key pair it makes for itself, and gets the property ID, the connection's id
 * and the app's public key. Nothing secret travels, and neither side holds a key that lets it
 * act as the other: this site signs who its customers are, the app signs what it asks about an
 * order.
 *
 * The state ties the code to the admin who started it here: a code that arrives without the
 * state this admin was given is ignored. The app gives the key only to a site on one of the
 * property's own domains.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Connect {

	const ACTION = 'vallonic_assistant_connect';

	const CODE_PARAM = 'vallonic_assistant_code';

	/** How long a started Connect may take before its state is forgotten. */
	const STATE_TTL = 900;

	public function init() {
		add_action( 'admin_post_' . self::ACTION, array( $this, 'start' ) );
		add_action( 'admin_init', array( $this, 'finish' ) );
	}

	/**
	 * The address of the button: a nonce-protected admin-post action, so a link from elsewhere
	 * cannot start it.
	 */
	public static function start_url() {
		return wp_nonce_url( admin_url( 'admin-post.php?action=' . self::ACTION ), self::ACTION );
	}

	public function start() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do that.', 'vallonic-assistant' ), '', array( 'response' => 403 ) );
		}

		check_admin_referer( self::ACTION );

		$state = wp_generate_password( 32, false, false );
		set_transient( self::state_key(), $state, self::STATE_TTL );

		$url = Brand::app_url() . '/app/connect-wordpress?' . http_build_query(
			array(
				'site'   => home_url( '/' ),
				'return' => Admin::page_url(),
				'state'  => $state,
			)
		);

		// phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- the app is another host by design.
		wp_redirect( $url );
		exit;
	}

	/**
	 * Back from the dashboard with a code: on the settings page, for an admin, with the state
	 * this admin was given. Then the address is cleaned, so a reload does not try again.
	 */
	public function finish() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- the state is the check.
		if ( ! isset( $_GET['page'], $_GET[ self::CODE_PARAM ], $_GET['state'] ) || $_GET['page'] !== Admin::PAGE ) {
			return;
		}

		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$code  = sanitize_text_field( wp_unslash( $_GET[ self::CODE_PARAM ] ) );
		$state = sanitize_text_field( wp_unslash( $_GET['state'] ) );
		// phpcs:enable

		$expected = get_transient( self::state_key() );
		delete_transient( self::state_key() );

		if ( ! is_string( $expected ) || $expected === '' || ! hash_equals( $expected, $state ) ) {
			$this->done( 'error', __( 'Connecting did not work: the link was not started here, or it took too long. Try again.', 'vallonic-assistant' ) );
		}

		$pair   = sodium_crypto_sign_keypair();
		$result = $this->exchange( $code, sodium_crypto_sign_publickey( $pair ) );

		if ( $result === null ) {
			$this->done( 'error', __( 'Connecting did not work. Try again, or paste the installation code instead.', 'vallonic-assistant' ) );
		}

		update_option(
			Settings::OPTION,
			array_merge(
				Settings::get(),
				array(
					'property_id' => $result['property_id'],
					'enabled'     => true,
				)
			)
		);
		update_option( Settings::SIGNING_KEY_OPTION, Jwt::base64url( sodium_crypto_sign_secretkey( $pair ) ), false );
		update_option(
			Settings::CONNECTION_OPTION,
			array(
				'site_id'        => $result['site_id'],
				'app_public_key' => $result['app_public_key'],
			)
		);
		// A pasted key is not needed after Connect.
		delete_option( Settings::SECRET_OPTION );

		$this->done( 'connected', '' );
	}

	/**
	 * @return array{property_id: string, site_id: string, app_public_key: string}|null
	 */
	private function exchange( $code, $public_key ) {
		$response = wp_remote_post(
			Brand::api_url() . '/api/wordpress/connect/exchange',
			array(
				'timeout' => 15,
				'headers' => array( 'Accept' => 'application/json' ),
				'body'    => array(
					'code'       => $code,
					'site'       => home_url( '/' ),
					'public_key' => Jwt::base64url( $public_key ),
					'platform'   => Identity::platform(),
				),
			)
		);

		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data )
			|| ! isset( $data['property_id'], $data['site_id'], $data['app_public_key'] )
			|| ! preg_match( Settings::UUID_PATTERN, (string) $data['property_id'] )
			|| ! preg_match( Settings::UUID_PATTERN, (string) $data['site_id'] )
			|| strlen( (string) Jwt::unbase64url( (string) $data['app_public_key'] ) ) !== 32 ) {
			return null;
		}

		return array(
			'property_id'    => strtolower( (string) $data['property_id'] ),
			'site_id'        => strtolower( (string) $data['site_id'] ),
			'app_public_key' => (string) $data['app_public_key'],
		);
	}

	/**
	 * Back to the settings page without the code in the address, with the outcome.
	 */
	private function done( $outcome, $message ) {
		if ( $message !== '' ) {
			set_transient( self::notice_key(), $message, 60 );
		}

		wp_safe_redirect( add_query_arg( 'vallonic_assistant_connect', $outcome, Admin::page_url() ) );
		exit;
	}

	/**
	 * A message left by finish() for the next page, once.
	 */
	public static function pull_notice() {
		$message = get_transient( self::notice_key() );
		delete_transient( self::notice_key() );

		return is_string( $message ) ? $message : '';
	}

	private static function state_key() {
		return 'vallonic_assistant_connect_state_' . get_current_user_id();
	}

	private static function notice_key() {
		return 'vallonic_assistant_connect_notice_' . get_current_user_id();
	}
}
