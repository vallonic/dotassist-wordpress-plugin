<?php
/**
 * "Connect": the admin is sent to the dashboard, picks the property there, and comes back with
 * a one-time code. This server trades the code with the app for the property ID and the key,
 * so nothing has to be pasted and the key never passes through the browser.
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

		$result = $this->exchange( $code );

		if ( $result === null ) {
			$this->done( 'error', __( 'Connecting did not work. Try again, or paste the installation code instead.', 'vallonic-assistant' ) );
		}

		update_option(
			Settings::OPTION,
			array(
				'property_id' => $result['property_id'],
				'enabled'     => true,
			)
		);
		update_option( Settings::SECRET_OPTION, $result['identity_secret'] );

		$this->done( 'connected', '' );
	}

	/**
	 * @return array{property_id: string, identity_secret: string}|null
	 */
	private function exchange( $code ) {
		$response = wp_remote_post(
			Brand::api_url() . '/api/wordpress/connect/exchange',
			array(
				'timeout' => 15,
				'headers' => array( 'Accept' => 'application/json' ),
				'body'    => array(
					'code' => $code,
					'site' => home_url( '/' ),
				),
			)
		);

		if ( is_wp_error( $response ) || (int) wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return null;
		}

		$data = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( ! is_array( $data )
			|| ! isset( $data['property_id'], $data['identity_secret'] )
			|| ! preg_match( Settings::UUID_PATTERN, (string) $data['property_id'] )
			|| strlen( (string) $data['identity_secret'] ) < Settings::SECRET_MIN_LENGTH ) {
			return null;
		}

		return array(
			'property_id'     => strtolower( (string) $data['property_id'] ),
			'identity_secret' => (string) $data['identity_secret'],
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
