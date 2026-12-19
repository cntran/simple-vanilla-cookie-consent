<?php
/**
 * Core plugin orchestrator.
 *
 * @package SimpleVanillaCookieConsent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SVCC_Plugin
 *
 * Wires together the admin and public components.
 */
class SVCC_Plugin {

	/** @var SVCC_Admin */
	protected $admin;

	/** @var SVCC_Public */
	protected $public;

	/** @var SVCC_Audit_Log */
	protected $audit_log;

	public function __construct() {
		$this->public    = new SVCC_Public();
		$this->audit_log = new SVCC_Audit_Log();

		if ( is_admin() ) {
			$this->admin = new SVCC_Admin( $this->audit_log );
		}
	}

	public function run() {
		$this->public->init();

		// Registers the consent-log REST route — must run on every request
		// (not just admin), since that's what the frontend posts to.
		$this->audit_log->init();

		if ( is_admin() ) {
			$this->admin->init();
		}

		add_action( 'init', array( $this, 'load_textdomain' ) );
	}

	public function load_textdomain() {
		load_plugin_textdomain(
			'simple-vanilla-cookie-consent',
			false,
			dirname( SVCC_PLUGIN_BASENAME ) . '/languages'
		);
	}
}
