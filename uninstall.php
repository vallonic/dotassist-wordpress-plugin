<?php
/**
 * Removes what the plugin stored when it is deleted (not when it is only deactivated).
 *
 * @package Vallonic\Assistant
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'vallonic_assistant_settings' );
delete_option( 'vallonic_assistant_identity_secret' );
