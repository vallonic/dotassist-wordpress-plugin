<?php
/**
 * Wires the parts together.
 *
 * @package Vallonic\Assistant
 */

namespace Vallonic\Assistant;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	const TEXT_DOMAIN = 'vallonic-assistant';

	private static $booted = false;

	public static function boot() {
		if ( self::$booted ) {
			return;
		}

		self::$booted = true;

		add_action( 'init', array( __CLASS__, 'load_translations' ) );

		( new Settings() )->init();
		( new Widget() )->init();
		( new Identity() )->init();

		if ( is_admin() ) {
			( new Admin() )->init();
		}
	}

	/**
	 * The key is added before it is first saved, so it is never autoloaded on every page.
	 */
	public static function activate() {
		add_option( Settings::SECRET_OPTION, '', '', false );
	}

	public static function load_translations() {
		load_plugin_textdomain( self::TEXT_DOMAIN, false, dirname( plugin_basename( VALLONIC_ASSISTANT_FILE ) ) . '/languages' );
	}
}
