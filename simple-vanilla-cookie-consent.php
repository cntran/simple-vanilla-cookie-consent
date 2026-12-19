<?php
/**
 * Plugin Name:       Simple Vanilla Cookie Consent
 * Plugin URI:        https://www.sdbxstudio.com
 * Description:       A lightweight, dependency-free cookie consent banner with script authorization flow and admin script scan tool. Not legal advice — see README.
 * Version:           1.0.0
 * Requires at least: 5.9
 * Requires PHP:      7.4
 * Author:            Craig Tran
 * Author URI:        https://www.sdbxstudio.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       simple-vanilla-cookie-consent
 * Domain Path:       /languages
 */

defined( 'ABSPATH' ) || exit;

define( 'SVCC_VERSION',          '1.0.0' );
define( 'SVCC_PLUGIN_FILE',      __FILE__ );
define( 'SVCC_PLUGIN_DIR',       plugin_dir_path( __FILE__ ) );
define( 'SVCC_PLUGIN_URL',       plugin_dir_url( __FILE__ ) );
define( 'SVCC_PLUGIN_BASENAME',  plugin_basename( __FILE__ ) );
define( 'SVCC_STORAGE_KEY',      'svcc_consent' );

require_once SVCC_PLUGIN_DIR . 'includes/class-svcc-plugin.php';
require_once SVCC_PLUGIN_DIR . 'includes/class-svcc-admin.php';
require_once SVCC_PLUGIN_DIR . 'includes/class-svcc-public.php';
require_once SVCC_PLUGIN_DIR . 'includes/class-svcc-scanner.php';
require_once SVCC_PLUGIN_DIR . 'includes/class-svcc-audit-log.php';

register_activation_hook( __FILE__, 'svcc_activate' );
register_deactivation_hook( __FILE__, 'svcc_deactivate' );

/**
 * Set default options on first activation.
 */
function svcc_activate() {
	$defaults = array(
		// General
		'enabled'            => '1',
		'banner_message'     => 'We use cookies to improve your experience. Some cookies are necessary for the site to function. Others are used for analytics, marketing, and personalization. Please choose your preferences.',
		'privacy_policy_url' => '',
		'consent_version'    => '1',
		'banner_position'    => 'bottom',
		// Buttons
		'btn_accept_all'     => 'Accept All',
		'btn_reject'         => 'Reject Non-Essential',
		'btn_customize'      => 'Customize',
		'btn_save_prefs'     => 'Save Preferences',
		// Scripts
		'script_analytics'   => '',
		'script_marketing'   => '',
		'script_preferences' => '',
		// Google Consent Mode v2
		'gcm_enabled'        => '0',
		// Consent Audit Log (CCPA/CPRA proof-of-consent)
		'audit_log_enabled'        => '1',
		'audit_log_ip_mode'        => 'hashed',
		'audit_log_retention_days' => '0', // 0 = keep indefinitely
		// Advanced
		'reset_on_uninstall' => '0',
	);
	foreach ( $defaults as $key => $value ) {
		if ( false === get_option( 'svcc_' . $key ) ) {
			add_option( 'svcc_' . $key, $value );
		}
	}

	SVCC_Audit_Log::install_table();
}

/**
 * Clean up the daily purge cron on deactivation. The consent log table
 * itself is left in place — deactivating isn't uninstalling, and this data
 * is the kind of thing you don't want to lose by accident.
 */
function svcc_deactivate() {
	wp_clear_scheduled_hook( SVCC_Audit_Log::CRON_HOOK );
}

/**
 * Bootstrap the plugin after all plugins are loaded.
 */
function svcc_init() {
	$plugin = new SVCC_Plugin();
	$plugin->run();
}
add_action( 'plugins_loaded', 'svcc_init' );
