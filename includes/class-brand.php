<?php
/**
 * The product's name and addresses, in one place.
 *
 * The name is expected to change. A rename touches this class, the header of plugin.php and
 * readme.txt, and nothing else: options, the REST route, hooks and the text domain use the
 * neutral prefix vallonic-assistant, so sites keep their settings.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Brand {

	/** The name customers see, in the admin menu and on the settings page. */
	const NAME = 'VERAssist';

	/** Where the widget and its dashboard live. A site may point elsewhere, see app_url(). */
	const APP_URL = 'https://app.verassist.ai';

	/**
	 * The global the widget reads its settings from. Set by the widget's own snippet too, so
	 * it changes only when the widget changes it.
	 */
	const CONFIG_GLOBAL = 'verassistConfig';

	/**
	 * The app the widget is loaded from: APP_URL, or VALLONIC_ASSISTANT_APP_URL from
	 * wp-config.php (a local copy of the app, the demo), or the vallonic_assistant_app_url
	 * filter. Only https, so a typo cannot load the widget over plain http.
	 */
	public static function app_url() {
		$url = defined( 'VALLONIC_ASSISTANT_APP_URL' ) ? (string) VALLONIC_ASSISTANT_APP_URL : self::APP_URL;
		$url = (string) apply_filters( 'vallonic_assistant_app_url', $url );

		if ( wp_parse_url( $url, PHP_URL_SCHEME ) !== 'https' ) {
			$url = self::APP_URL;
		}

		return untrailingslashit( esc_url_raw( $url ) );
	}

	/**
	 * Where this server itself talks to the app (Connect's code exchange): the app, unless
	 * VALLONIC_ASSISTANT_API_URL says otherwise. That constant may be plain http, for a local
	 * app reached over a Docker network; it is a developer's setting, never one on the page.
	 */
	public static function api_url() {
		if ( defined( 'VALLONIC_ASSISTANT_API_URL' ) && VALLONIC_ASSISTANT_API_URL ) {
			return untrailingslashit( esc_url_raw( (string) VALLONIC_ASSISTANT_API_URL ) );
		}

		return self::app_url();
	}
}
