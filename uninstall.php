<?php
/**
 * Runs when the plugin is uninstalled via the WordPress admin.
 *
 * Only removes data when the "Reset on Uninstall" setting is enabled,
 * so accidental uninstalls don't destroy configuration.
 */

// Called by WordPress uninstall mechanism — ensure it is not accessed directly.
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$reset = get_option( 'svcc_reset_on_uninstall', '0' );

if ( '1' === (string) $reset ) {
	$options = array(
		// General
		'svcc_enabled',
		'svcc_banner_message',
		'svcc_privacy_policy_url',
		'svcc_consent_version',
		'svcc_banner_position',
		// Buttons
		'svcc_btn_accept_all',
		'svcc_btn_reject',
		'svcc_btn_customize',
		'svcc_btn_save_prefs',
		// Scripts
		'svcc_script_analytics',
		'svcc_script_marketing',
		'svcc_script_preferences',
		// Google Consent Mode v2 / Tag Gateway
		'svcc_gcm_enabled',
		'svcc_gcm_tag_snippet',
		'svcc_gcm_tag_category',
		'svcc_gateway_path',
		// Consent Audit Log
		'svcc_audit_log_enabled',
		'svcc_audit_log_ip_mode',
		'svcc_audit_log_retention_days',
		// Advanced / scan
		'svcc_reset_on_uninstall',
		'svcc_scan_data',
		'svcc_collected_scripts',
		'svcc_script_blocks',
	);

	// SVCC_PLUGIN_DIR isn't defined here — WordPress runs uninstall.php
	// standalone, without loading the main plugin bootstrap file.
	require_once plugin_dir_path( __FILE__ ) . 'includes/class-svcc-audit-log.php';

	foreach ( $options as $option ) {
		delete_option( $option );
	}
	SVCC_Audit_Log::drop_table();
	wp_clear_scheduled_hook( SVCC_Audit_Log::CRON_HOOK );

	// Multisite support
	if ( is_multisite() ) {
		$sites = get_sites( array( 'number' => 0 ) );
		foreach ( $sites as $site ) {
			switch_to_blog( $site->blog_id );
			foreach ( $options as $option ) {
				delete_option( $option );
			}
			SVCC_Audit_Log::drop_table();
			wp_clear_scheduled_hook( SVCC_Audit_Log::CRON_HOOK );
			restore_current_blog();
		}
	}
}
