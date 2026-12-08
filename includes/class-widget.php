<?php
/**
 * Loads the widget on the front of the site, as the installation code from the dashboard
 * does: the app's native.js for this property, async, with the widget's settings set first.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Widget {

	const HANDLE = 'vallonic-assistant-widget';

	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	public static function script_url() {
		return Brand::app_url() . '/widget/' . rawurlencode( Settings::property_id() ) . '/native.js';
	}

	public function enqueue() {
		$settings = Settings::get();

		if ( ! $settings['enabled'] || $settings['property_id'] === '' ) {
			return;
		}

		/*
		 * No version: the app decides how long native.js is cached, a ?ver= would only get in
		 * the way of its own updates.
		 */
		wp_enqueue_script(
			self::HANDLE,
			self::script_url(),
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion
			array(
				'strategy'  => 'async',
				'in_footer' => false,
			)
		);

		/*
		 * Merged into what the page may already have set, as the installation code does. Only
		 * a "before" script: an "after" one would make WordPress drop the async loading.
		 */
		$config = (array) apply_filters( 'vallonic_assistant_widget_config', Identity::widget_config() );
		$global = Brand::CONFIG_GLOBAL;

		$script = sprintf(
			'window.%1$s = Object.assign(window.%1$s || {}, %2$s);',
			$global,
			wp_json_encode( (object) $config )
		);

		/*
		 * The widget asks every site the same way: verassistConfig.identity.getToken() returns
		 * a promise of a token, or null. Here it calls this site's own route with the nonce;
		 * a site built by hand writes its own (see the identity demo repo).
		 */
		if ( isset( $config['identity']['url'] ) ) {
			$script .= sprintf(
				'(function(i){i.getToken=function(){return fetch(i.url,{credentials:"same-origin",headers:{"X-WP-Nonce":i.nonce}})'
				. '.then(function(r){return r.ok?r.json():null}).then(function(d){return d&&d.token||null})'
				. '["catch"](function(){return null})}})(window.%s.identity);',
				$global
			);
		}

		wp_add_inline_script( self::HANDLE, $script, 'before' );
	}
}
