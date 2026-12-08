<?php
/**
 * VERAssist for WordPress
 *
 * Puts the Assistant on a WordPress site and, for customers who are signed in, hands the
 * Assistant a signed statement of who they are.
 *
 * The product name appears only in includes/class-brand.php, in the header below and in
 * readme.txt. Everything stored or addressed (slug, options, REST route, hooks) uses the
 * neutral prefix vallonic-assistant, so a new name changes nothing a site has stored.
 *
 * @author            Vallonic B.V.
 * @copyright         2026 Vallonic B.V.
 * @license           GPL-2.0-or-later
 *
 * @wordpress-plugin
 * Plugin Name:       VERAssist
 * Plugin URI:        https://verassist.ai
 * Description:       Puts the Assistant on your site, with recognition of signed-in customers.
 * Version:           0.1.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Author:            Vallonic B.V.
 * Author URI:        https://vallonic.com
 * Text Domain:       vallonic-assistant
 * Domain Path:       /languages
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'VALLONIC_ASSISTANT_VERSION', '0.1.0' );
define( 'VALLONIC_ASSISTANT_FILE', __FILE__ );
define( 'VALLONIC_ASSISTANT_DIR', plugin_dir_path( __FILE__ ) );

/*
 * Vallonic\Assistant\Some_Class lives in includes/class-some-class.php.
 */
spl_autoload_register(
	function ( $class ) {
		$prefix = 'Vallonic\\Assistant\\';

		if ( strncmp( $prefix, $class, strlen( $prefix ) ) !== 0 ) {
			return;
		}

		$name = substr( $class, strlen( $prefix ) );
		$file = VALLONIC_ASSISTANT_DIR . 'includes/class-' . strtolower( str_replace( '_', '-', $name ) ) . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}
);

register_activation_hook( __FILE__, array( 'Vallonic\\Assistant\\Plugin', 'activate' ) );

Vallonic\Assistant\Plugin::boot();
