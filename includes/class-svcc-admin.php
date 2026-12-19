<?php
/**
 * Admin functionality: settings page (tabbed) and script scan tool.
 *
 * @package SimpleVanillaCookieConsent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SVCC_Admin
 */
class SVCC_Admin {

	const MENU_SLUG    = 'svcc-settings';
	const OPTION_GROUP = 'svcc_options';
	const TAB_SETTINGS = 'settings';
	const TAB_SCANNER  = 'scanner';
	const TAB_AUDIT    = 'audit';

	/** @var SVCC_Audit_Log */
	protected $audit_log;

	public function __construct( SVCC_Audit_Log $audit_log = null ) {
		$this->audit_log = $audit_log ? $audit_log : new SVCC_Audit_Log();
	}

	// -------------------------------------------------------------------------
	// Bootstrap
	// -------------------------------------------------------------------------

	public function init() {
		add_action( 'admin_menu',                          array( $this, 'add_admin_menu' ) );
		add_action( 'admin_init',                          array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts',               array( $this, 'enqueue_admin_assets' ) );
		add_action( 'admin_post_svcc_run_scan',            array( $this, 'handle_run_scan' ) );
		add_action( 'admin_post_svcc_clear_scan',          array( $this, 'handle_clear_scan' ) );
		add_action( 'admin_post_svcc_export_csv',          array( $this, 'handle_export_csv' ) );
		add_action( 'admin_post_svcc_save_script_blocks',  array( $this, 'handle_save_script_blocks' ) );
		add_action( 'admin_post_svcc_clear_collected',     array( $this, 'handle_clear_collected' ) );
		add_action( 'admin_post_svcc_export_consent_log',  array( $this, 'handle_export_consent_log' ) );
		add_action( 'admin_notices',                       array( $this, 'maybe_show_duplicate_snippet_warning' ) );
		add_filter( 'plugin_action_links_' . SVCC_PLUGIN_BASENAME, array( $this, 'add_settings_link' ) );
	}

	// -------------------------------------------------------------------------
	// Menu — single entry, tabs handle sub-navigation
	// -------------------------------------------------------------------------

	public function add_admin_menu() {
		add_options_page(
			__( 'Cookie Consent', 'simple-vanilla-cookie-consent' ),
			__( 'Cookie Consent', 'simple-vanilla-cookie-consent' ),
			'manage_options',
			self::MENU_SLUG,
			array( $this, 'render_page' )
		);
	}

	public function add_settings_link( $links ) {
		$url = admin_url( 'options-general.php?page=' . self::MENU_SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'simple-vanilla-cookie-consent' ) . '</a>' );
		return $links;
	}

	private function current_tab() {
		$tab     = isset( $_GET['tab'] ) ? sanitize_key( $_GET['tab'] ) : self::TAB_SETTINGS;
		$allowed = array( self::TAB_SETTINGS, self::TAB_SCANNER, self::TAB_AUDIT );
		return in_array( $tab, $allowed, true ) ? $tab : self::TAB_SETTINGS;
	}

	private function tab_url( $tab, $extra = array() ) {
		$args = array_merge( array( 'page' => self::MENU_SLUG, 'tab' => $tab ), $extra );
		return admin_url( 'options-general.php?' . http_build_query( $args ) );
	}

	// -------------------------------------------------------------------------
	// Assets
	// -------------------------------------------------------------------------

	public function enqueue_admin_assets( $hook ) {
		if ( 'settings_page_' . self::MENU_SLUG !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'svcc-admin',
			SVCC_PLUGIN_URL . 'assets/css/svcc-admin.css',
			array(),
			SVCC_VERSION
		);
	}

	// -------------------------------------------------------------------------
	// Settings registration
	// -------------------------------------------------------------------------

	public function register_settings() {
		$fields = array(
			// General
			'svcc_enabled'            => 'absint',
			'svcc_banner_message'     => 'sanitize_textarea_field',
			'svcc_privacy_policy_url' => 'esc_url_raw',
			'svcc_consent_version'    => 'sanitize_text_field',
			'svcc_banner_position'    => array( $this, 'sanitize_position' ),
			// Buttons
			'svcc_btn_accept_all'     => 'sanitize_text_field',
			'svcc_btn_reject'         => 'sanitize_text_field',
			'svcc_btn_customize'      => 'sanitize_text_field',
			'svcc_btn_save_prefs'     => 'sanitize_text_field',
			// Scripts
			'svcc_script_analytics'   => array( $this, 'sanitize_script_snippet' ),
			'svcc_script_marketing'   => array( $this, 'sanitize_script_snippet' ),
			'svcc_script_preferences' => array( $this, 'sanitize_script_snippet' ),
			// Google Consent Mode v2
			'svcc_gcm_enabled'        => 'absint',
			'svcc_gcm_tag_snippet'    => array( $this, 'sanitize_script_snippet' ),
			'svcc_gcm_tag_category'   => array( $this, 'sanitize_category' ),
			'svcc_gateway_path'       => 'sanitize_text_field',
			// Consent Audit Log
			'svcc_audit_log_enabled'        => 'absint',
			'svcc_audit_log_ip_mode'        => array( $this, 'sanitize_ip_mode' ),
			'svcc_audit_log_retention_days' => 'absint',
			// Advanced
			'svcc_reset_on_uninstall' => 'absint',
		);

		foreach ( $fields as $option => $cb ) {
			register_setting( self::OPTION_GROUP, $option, array( 'sanitize_callback' => $cb ) );
		}

		// ---- General section ----
		add_settings_section( 'svcc_general', __( 'General Settings', 'simple-vanilla-cookie-consent' ), array( $this, 'render_section_general' ), self::MENU_SLUG );
		add_settings_field( 'svcc_enabled',            __( 'Enable Banner',      'simple-vanilla-cookie-consent' ), array( $this, 'field_enabled' ),        self::MENU_SLUG, 'svcc_general' );
		add_settings_field( 'svcc_banner_message',     __( 'Banner Message',     'simple-vanilla-cookie-consent' ), array( $this, 'field_banner_message' ), self::MENU_SLUG, 'svcc_general' );
		add_settings_field( 'svcc_privacy_policy_url', __( 'Privacy Policy URL', 'simple-vanilla-cookie-consent' ), array( $this, 'field_privacy_url' ),    self::MENU_SLUG, 'svcc_general' );
		add_settings_field( 'svcc_consent_version',    __( 'Consent Version',    'simple-vanilla-cookie-consent' ), array( $this, 'field_consent_version' ), self::MENU_SLUG, 'svcc_general' );
		add_settings_field( 'svcc_banner_position',    __( 'Banner Position',    'simple-vanilla-cookie-consent' ), array( $this, 'field_banner_position' ), self::MENU_SLUG, 'svcc_general' );

		// ---- Button labels section ----
		add_settings_section( 'svcc_buttons', __( 'Button Labels', 'simple-vanilla-cookie-consent' ), '__return_false', self::MENU_SLUG );
		add_settings_field( 'svcc_btn_accept_all', __( 'Accept All',           'simple-vanilla-cookie-consent' ), array( $this, 'field_btn_accept_all' ), self::MENU_SLUG, 'svcc_buttons' );
		add_settings_field( 'svcc_btn_reject',     __( 'Reject Non-Essential', 'simple-vanilla-cookie-consent' ), array( $this, 'field_btn_reject' ),      self::MENU_SLUG, 'svcc_buttons' );
		add_settings_field( 'svcc_btn_customize',  __( 'Customize',            'simple-vanilla-cookie-consent' ), array( $this, 'field_btn_customize' ),   self::MENU_SLUG, 'svcc_buttons' );
		add_settings_field( 'svcc_btn_save_prefs', __( 'Save Preferences',     'simple-vanilla-cookie-consent' ), array( $this, 'field_btn_save_prefs' ),  self::MENU_SLUG, 'svcc_buttons' );

		// ---- Script snippets section ----
		add_settings_section( 'svcc_scripts', __( 'Consent-Controlled Script Snippets', 'simple-vanilla-cookie-consent' ), array( $this, 'render_section_scripts' ), self::MENU_SLUG );
		add_settings_field( 'svcc_script_analytics',   __( 'Analytics Scripts',   'simple-vanilla-cookie-consent' ), array( $this, 'field_script_analytics' ),   self::MENU_SLUG, 'svcc_scripts' );
		add_settings_field( 'svcc_script_marketing',   __( 'Marketing Scripts',   'simple-vanilla-cookie-consent' ), array( $this, 'field_script_marketing' ),   self::MENU_SLUG, 'svcc_scripts' );
		add_settings_field( 'svcc_script_preferences', __( 'Preferences Scripts', 'simple-vanilla-cookie-consent' ), array( $this, 'field_script_preferences' ), self::MENU_SLUG, 'svcc_scripts' );

		// ---- Google Consent Mode v2 section ----
		add_settings_section( 'svcc_gcm', __( 'Google Consent Mode v2', 'simple-vanilla-cookie-consent' ), array( $this, 'render_section_gcm' ), self::MENU_SLUG );
		add_settings_field( 'svcc_gcm_enabled',      __( 'Enable Consent Mode',        'simple-vanilla-cookie-consent' ), array( $this, 'field_gcm_enabled' ),      self::MENU_SLUG, 'svcc_gcm' );
		add_settings_field( 'svcc_gcm_tag_snippet',  __( 'Tag Manager / gtag Script',  'simple-vanilla-cookie-consent' ), array( $this, 'field_gcm_tag_snippet' ),  self::MENU_SLUG, 'svcc_gcm' );
		add_settings_field( 'svcc_gcm_tag_category', __( 'Fallback Category',          'simple-vanilla-cookie-consent' ), array( $this, 'field_gcm_tag_category' ), self::MENU_SLUG, 'svcc_gcm' );

		// ---- Script Scanner section (detection only — not part of Consent Mode) ----
		add_settings_section( 'svcc_scanner_config', __( 'Script Scanner', 'simple-vanilla-cookie-consent' ), array( $this, 'render_section_scanner_config' ), self::MENU_SLUG );
		add_settings_field( 'svcc_gateway_path', __( 'Tag Gateway Path', 'simple-vanilla-cookie-consent' ), array( $this, 'field_gateway_path' ), self::MENU_SLUG, 'svcc_scanner_config' );

		// ---- Consent Audit Log section ----
		add_settings_section( 'svcc_audit_log', __( 'Consent Audit Log', 'simple-vanilla-cookie-consent' ), array( $this, 'render_section_audit_log' ), self::MENU_SLUG );
		add_settings_field( 'svcc_audit_log_enabled',        __( 'Enable Audit Log',    'simple-vanilla-cookie-consent' ), array( $this, 'field_audit_log_enabled' ),        self::MENU_SLUG, 'svcc_audit_log' );
		add_settings_field( 'svcc_audit_log_ip_mode',        __( 'IP Address',          'simple-vanilla-cookie-consent' ), array( $this, 'field_audit_log_ip_mode' ),        self::MENU_SLUG, 'svcc_audit_log' );
		add_settings_field( 'svcc_audit_log_retention_days', __( 'Retention (days)',    'simple-vanilla-cookie-consent' ), array( $this, 'field_audit_log_retention_days' ), self::MENU_SLUG, 'svcc_audit_log' );

		// ---- Advanced section ----
		add_settings_section( 'svcc_advanced', __( 'Advanced', 'simple-vanilla-cookie-consent' ), '__return_false', self::MENU_SLUG );
		add_settings_field( 'svcc_reset_on_uninstall', __( 'Reset on Uninstall', 'simple-vanilla-cookie-consent' ), array( $this, 'field_reset_on_uninstall' ), self::MENU_SLUG, 'svcc_advanced' );
	}

	// -------------------------------------------------------------------------
	// Sanitizers
	// -------------------------------------------------------------------------

	public function sanitize_position( $value ) {
		$allowed = array( 'bottom', 'bottom-left', 'bottom-right' );
		return in_array( $value, $allowed, true ) ? $value : 'bottom';
	}

	public function sanitize_category( $value ) {
		$allowed = array( 'analytics', 'marketing', 'preferences' );
		return in_array( $value, $allowed, true ) ? $value : 'marketing';
	}

	public function sanitize_ip_mode( $value ) {
		$allowed = array( 'none', 'hashed', 'full' );
		return in_array( $value, $allowed, true ) ? $value : 'hashed';
	}

	// -------------------------------------------------------------------------
	// Duplicate snippet detection
	// -------------------------------------------------------------------------

	/**
	 * Scan the four script fields for the same vendor tag (by GTM/GA/Ads ID or
	 * Facebook Pixel ID) or verbatim identical content appearing in more than
	 * one field. Pasting the same tag in two places double-loads it once both
	 * fields' consent conditions are met — see field_gcm_tag_snippet().
	 *
	 * @return string[] Human-readable warning messages, empty if none found.
	 */
	private function detect_duplicate_snippets() {
		$fields = array(
			'svcc_script_analytics'   => __( 'Analytics Scripts', 'simple-vanilla-cookie-consent' ),
			'svcc_script_marketing'   => __( 'Marketing Scripts', 'simple-vanilla-cookie-consent' ),
			'svcc_script_preferences' => __( 'Preferences Scripts', 'simple-vanilla-cookie-consent' ),
			'svcc_gcm_tag_snippet'    => __( 'Tag Manager / gtag Script', 'simple-vanilla-cookie-consent' ),
		);

		// Regexes for known vendor IDs. 'capture' patterns use group 1 as the ID;
		// otherwise the whole match is used.
		$id_patterns = array(
			'/\bGTM-[A-Z0-9]+\b/i'                                => 'match',
			'/\b(?:G|AW|UA|DC)-[A-Z0-9-]+\b/i'                    => 'match',
			'/fbq\(\s*[\'"]init[\'"]\s*,\s*[\'"]([0-9]+)[\'"]/i'  => 'capture',
		);

		$ids_by_field = array(); // id => array of field labels
		$values       = array(); // label => trimmed raw value, for the verbatim check below

		foreach ( $fields as $option => $label ) {
			$value = trim( get_option( $option, '' ) );
			if ( '' === $value ) {
				continue;
			}
			$values[ $label ] = $value;

			foreach ( $id_patterns as $regex => $mode ) {
				if ( preg_match_all( $regex, $value, $matches ) ) {
					$ids = ( 'capture' === $mode ) ? $matches[1] : $matches[0];
					foreach ( $ids as $id ) {
						$id = strtoupper( $id );
						$ids_by_field[ $id ][ $label ] = true;
					}
				}
			}
		}

		$warnings = array();

		foreach ( $ids_by_field as $id => $labels ) {
			if ( count( $labels ) > 1 ) {
				$warnings[] = sprintf(
					/* translators: 1: vendor/container ID, 2: comma-separated field names */
					__( '"%1$s" appears in more than one field: %2$s. The same tag will load more than once — remove it from all but one.', 'simple-vanilla-cookie-consent' ),
					$id,
					implode( ', ', array_keys( $labels ) )
				);
			}
		}

		// Fallback for pastes with no recognized vendor ID: flag verbatim duplicates.
		$seen = array();
		foreach ( $values as $label => $value ) {
			$hash = md5( $value );
			if ( isset( $seen[ $hash ] ) ) {
				$warnings[] = sprintf(
					/* translators: 1: field name, 2: field name */
					__( '"%1$s" and "%2$s" contain identical script content. The same tag will load more than once — remove it from one.', 'simple-vanilla-cookie-consent' ),
					$seen[ $hash ],
					$label
				);
			} else {
				$seen[ $hash ] = $label;
			}
		}

		return $warnings;
	}

	public function maybe_show_duplicate_snippet_warning() {
		$screen = get_current_screen();
		if ( ! $screen || 'settings_page_' . self::MENU_SLUG !== $screen->id ) {
			return;
		}

		$warnings = $this->detect_duplicate_snippets();
		if ( empty( $warnings ) ) {
			return;
		}

		echo '<div class="notice notice-warning"><p><strong>'
			. esc_html__( 'Duplicate tag detected in your script fields:', 'simple-vanilla-cookie-consent' )
			. '</strong></p><ul style="list-style:disc;margin-left:20px;">';
		foreach ( $warnings as $warning ) {
			echo '<li>' . esc_html( $warning ) . '</li>';
		}
		echo '</ul></div>';
	}

	public function sanitize_script_snippet( $value ) {
		if ( ! current_user_can( 'manage_options' ) ) {
			return '';
		}
		if ( empty( $value ) ) {
			return '';
		}
		$value = trim( wp_unslash( $value ) );
		// Strip all HTML except <script> tags and their content
		$value = preg_replace( '/<(?!\/?script[\s>\/])[^>]*>/i', '', $value );
		return $value;
	}

	// -------------------------------------------------------------------------
	// Section descriptions
	// -------------------------------------------------------------------------

	public function render_section_general() {
		echo '<p class="svcc-admin-notice svcc-warning">'
			. esc_html__( 'This plugin only controls scripts added through this plugin, registered through its developer API, or manually converted to consent-controlled scripts. Existing tracking scripts added elsewhere by your theme, plugins, page builder, tag manager, or header/footer tools may still load before consent unless you remove or convert them.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function render_section_scripts() {
		echo '<p>'
			. esc_html__( 'Paste script snippets below. They will be injected into the page only after the user grants the matching consent category.', 'simple-vanilla-cookie-consent' )
			. '</p>';
		echo '<p class="svcc-admin-notice svcc-warning">'
			. esc_html__( 'Warning: Only paste scripts from trusted vendors. These snippets are stored in the database and executed in visitor browsers after consent.', 'simple-vanilla-cookie-consent' )
			. '</p>';
		if ( get_option( 'svcc_gcm_enabled', '0' ) ) {
			echo '<p class="svcc-admin-notice svcc-warning">'
				. esc_html__( 'Google Consent Mode v2 is enabled below. Do NOT paste your GTM/gtag snippet here — anything pasted in these fields doesn\'t exist on the page at all until consent is granted, which defeats Consent Mode the same way blocking it would. Add your Google tag through your theme or a normal script-loading method instead, so it loads on every page unconditionally.', 'simple-vanilla-cookie-consent' )
				. '</p>';
		} else {
			echo '<p class="svcc-admin-notice svcc-info">'
				. esc_html__( 'Planning to use Google Consent Mode v2 for your GTM/gtag script — now or later? Paste it into the "Tag Manager / gtag Script" field in the section below instead of here. That field adapts automatically if you turn Consent Mode on or off later, so the snippet never needs to move. Use the fields above only for a script you\'ll always want blocked outright until consent (the normal case for most other vendors — Meta Pixel, chat widgets, etc.).', 'simple-vanilla-cookie-consent' )
				. '</p>';
		}
	}

	public function render_section_gcm() {
		echo '<p>'
			. esc_html__( 'This is a separate, optional integration alongside the blocking above — not a replacement for it. Turn this on only if your GTM container or gtag setup is built for Google Consent Mode v2 (i.e. it expects to load on every page and govern itself via consent signals, rather than being blocked outright).', 'simple-vanilla-cookie-consent' )
			. '</p>';
		echo '<p>'
			. esc_html__( 'When enabled, this plugin emits gtag(\'consent\', \'default\', ...) as early as possible on every page load (denied baseline for ad_storage, ad_user_data, ad_personalization, and analytics_storage), then gtag(\'consent\', \'update\', ...) whenever the visitor makes a choice — Analytics maps to analytics_storage, Marketing maps to the three ad_* signals.', 'simple-vanilla-cookie-consent' )
			. '</p>';

		echo '<div class="svcc-admin-notice svcc-info">';
		echo '<p style="margin-top:0;"><strong>' . esc_html__( 'Where do I put my GTM container / gtag.js snippet itself?', 'simple-vanilla-cookie-consent' ) . '</strong> '
			. esc_html__( 'This plugin only emits the consent signals above — it never loads a Google tag for you. Pick whichever of the two paths below matches your site:', 'simple-vanilla-cookie-consent' )
			. '</p>';
		echo '<p><strong>' . esc_html__( 'A — Your theme, a header/footer plugin, or Site Kit already adds it.', 'simple-vanilla-cookie-consent' ) . '</strong><br>'
			. esc_html__( 'Nothing to paste here. Leave the "Tag Manager / gtag Script" field below empty, and go to the Script Scan tab → Enqueued Scripts: find the handle for your GTM/GA script and set its dropdown to "— skip —" (not Analytics/Marketing), then save. That keeps it loading on every page unconditionally, which is what lets the signals above actually govern it.', 'simple-vanilla-cookie-consent' )
			. '</p>';
		echo '<p style="margin-bottom:0;"><strong>' . esc_html__( 'B — You have no other place to add it (no theme access, no header/footer plugin).', 'simple-vanilla-cookie-consent' ) . '</strong><br>'
			. esc_html__( 'Paste the full GTM container snippet or gtag.js loader into the "Tag Manager / gtag Script" field directly below. This plugin will print it on every page for you.', 'simple-vanilla-cookie-consent' )
			. '</p>';
		echo '</div>';

		echo '<p class="svcc-admin-notice svcc-warning">'
			. esc_html__( 'Whichever path you use, never also classify that same script as Analytics or Marketing in the Enqueued Scripts section — that blocks it from loading at all, and Consent Mode never engages for it.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function render_section_scanner_config() {
		echo '<p>'
			. esc_html__( 'This setting is unrelated to Consent Mode above and has no effect on whether any script loads, blocks, or governs itself via consent signals — it only changes what the Script Scan tab is able to recognize. Almost every site can leave it blank.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function render_section_audit_log() {
		echo '<p>'
			. esc_html__( 'Consent itself is always decided and enforced in the visitor\'s own browser (localStorage) — nothing here changes that. This is a separate, additional copy: every time a visitor accepts, rejects, or changes their choice, a timestamped record is also saved to this site\'s database, so it survives even if the visitor clears their browser. Its only purpose is to let you produce proof of consent later — for example under CCPA/CPRA — if a visitor or regulator ever asks what someone agreed to and when.', 'simple-vanilla-cookie-consent' )
			. '</p>';
		echo '<p class="svcc-admin-notice svcc-info">'
			. esc_html__( 'View the recorded log, and export it as CSV, on the Audit Log tab above.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	// -------------------------------------------------------------------------
	// Field callbacks — General
	// -------------------------------------------------------------------------

	public function field_enabled() {
		$val = get_option( 'svcc_enabled', '1' );
		echo '<input type="checkbox" name="svcc_enabled" id="svcc_enabled" value="1"' . checked( '1', $val, false ) . '>';
		echo ' <label for="svcc_enabled">' . esc_html__( 'Show cookie consent banner on the frontend', 'simple-vanilla-cookie-consent' ) . '</label>';
	}

	public function field_banner_message() {
		$val = get_option( 'svcc_banner_message', '' );
		echo '<textarea name="svcc_banner_message" id="svcc_banner_message" rows="4" class="large-text">' . esc_textarea( $val ) . '</textarea>';
	}

	public function field_privacy_url() {
		$val        = get_option( 'svcc_privacy_policy_url', '' );
		$privacy_id = (int) get_option( 'wp_page_for_privacy_policy' );
		echo '<input type="url" name="svcc_privacy_policy_url" id="svcc_privacy_policy_url" value="' . esc_attr( $val ) . '" class="regular-text">';
		if ( $privacy_id ) {
			$wp_url = get_permalink( $privacy_id );
			echo '<p class="description">'
				. sprintf(
					/* translators: %s: privacy policy URL */
					esc_html__( 'Leave blank to use your WordPress Privacy Policy page: %s', 'simple-vanilla-cookie-consent' ),
					'<a href="' . esc_url( $wp_url ) . '" target="_blank">' . esc_html( $wp_url ) . '</a>'
				)
				. '</p>';
		} else {
			echo '<p class="description">' . esc_html__( 'Enter the URL of your Privacy Policy page.', 'simple-vanilla-cookie-consent' ) . '</p>';
		}
	}

	public function field_consent_version() {
		$val = get_option( 'svcc_consent_version', '1' );
		echo '<input type="text" name="svcc_consent_version" id="svcc_consent_version" value="' . esc_attr( $val ) . '" class="small-text">';
		echo '<p class="description">'
			. esc_html__( 'To ask all visitors for consent again, update the Consent Version field. For example, change 1 to 2.', 'simple-vanilla-cookie-consent' )
			. '</p>';
		echo '<p class="description">'
			. esc_html__( 'Changing this value immediately invalidates all previously saved consent records. The banner will reappear for every visitor on their next page load.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function field_banner_position() {
		$val     = get_option( 'svcc_banner_position', 'bottom' );
		$options = array(
			'bottom'       => __( 'Bottom (full width)', 'simple-vanilla-cookie-consent' ),
			'bottom-left'  => __( 'Bottom Left',         'simple-vanilla-cookie-consent' ),
			'bottom-right' => __( 'Bottom Right',        'simple-vanilla-cookie-consent' ),
		);
		echo '<select name="svcc_banner_position" id="svcc_banner_position">';
		foreach ( $options as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $val, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
	}

	// -------------------------------------------------------------------------
	// Field callbacks — Buttons
	// -------------------------------------------------------------------------

	public function field_btn_accept_all() {
		$this->text_field( 'svcc_btn_accept_all', 'Accept All' );
	}

	public function field_btn_reject() {
		$this->text_field( 'svcc_btn_reject', 'Reject Non-Essential' );
	}

	public function field_btn_customize() {
		$this->text_field( 'svcc_btn_customize', 'Customize' );
	}

	public function field_btn_save_prefs() {
		$this->text_field( 'svcc_btn_save_prefs', 'Save Preferences' );
	}

	// -------------------------------------------------------------------------
	// Field callbacks — Scripts
	// -------------------------------------------------------------------------

	public function field_script_analytics() {
		$val = get_option( 'svcc_script_analytics', '' );
		echo '<textarea name="svcc_script_analytics" rows="8" class="large-text code">' . esc_textarea( $val ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Loads only after Analytics consent. E.g. Google Analytics, Plausible.', 'simple-vanilla-cookie-consent' ) . '</p>';
	}

	public function field_script_marketing() {
		$val = get_option( 'svcc_script_marketing', '' );
		echo '<textarea name="svcc_script_marketing" rows="8" class="large-text code">' . esc_textarea( $val ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Loads only after Marketing consent. E.g. Meta Pixel, Google Ads.', 'simple-vanilla-cookie-consent' ) . '</p>';
	}

	public function field_script_preferences() {
		$val = get_option( 'svcc_script_preferences', '' );
		echo '<textarea name="svcc_script_preferences" rows="8" class="large-text code">' . esc_textarea( $val ) . '</textarea>';
		echo '<p class="description">' . esc_html__( 'Loads only after Preferences consent. E.g. chat widgets, video embeds.', 'simple-vanilla-cookie-consent' ) . '</p>';
	}

	// -------------------------------------------------------------------------
	// Field callbacks — Google Consent Mode v2
	// -------------------------------------------------------------------------

	public function field_gcm_enabled() {
		$val = get_option( 'svcc_gcm_enabled', '0' );
		echo '<input type="checkbox" name="svcc_gcm_enabled" id="svcc_gcm_enabled" value="1"' . checked( '1', $val, false ) . '>';
		echo ' <label for="svcc_gcm_enabled">' . esc_html__( 'Emit Google Consent Mode v2 signals (gtag consent default/update)', 'simple-vanilla-cookie-consent' ) . '</label>';
	}

	public function field_gcm_tag_snippet() {
		$val = get_option( 'svcc_gcm_tag_snippet', '' );
		echo '<textarea name="svcc_gcm_tag_snippet" id="svcc_gcm_tag_snippet" rows="8" class="large-text code">' . esc_textarea( $val ) . '</textarea>';
		echo '<p class="description">'
			. esc_html__( 'Path B only (see the box above) — leave this empty if your GTM/gtag script already loads some other way (theme, header/footer plugin, Site Kit). While "Enable Consent Mode" above is checked, this prints unconditionally on every page load, immediately after the default consent signal. While it is unchecked, this snippet is instead gated behind the Fallback Category below, exactly like the Script Snippets fields above.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function field_gcm_tag_category() {
		$val     = get_option( 'svcc_gcm_tag_category', 'marketing' );
		$options = array(
			'analytics'   => __( 'Analytics', 'simple-vanilla-cookie-consent' ),
			'marketing'   => __( 'Marketing', 'simple-vanilla-cookie-consent' ),
			'preferences' => __( 'Preferences', 'simple-vanilla-cookie-consent' ),
		);
		echo '<select name="svcc_gcm_tag_category" id="svcc_gcm_tag_category">';
		foreach ( $options as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $val, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">'
			. esc_html__( 'Only used while Consent Mode is disabled: which consent category must be granted before the script above loads.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function field_gateway_path() {
		$val = get_option( 'svcc_gateway_path', '' );
		echo '<input type="text" name="svcc_gateway_path" id="svcc_gateway_path" value="' . esc_attr( $val ) . '" class="regular-text" placeholder="/metrics/">';

		echo '<p class="description"><strong>' . esc_html__( 'Why it\'s optional:', 'simple-vanilla-cookie-consent' ) . '</strong> '
			. esc_html__( 'Most sites load their GTM/gtag script straight from Google\'s own domain (googletagmanager.com), which the Script Scanner already recognizes automatically. This field exists only for the small minority of sites using Google Tag Gateway, or a similar server-side tagging proxy, that re-serves that same script from the site\'s own domain instead. If that doesn\'t describe your setup, leave this blank — it has no effect on Consent Mode, blocking, or anything else the plugin does.', 'simple-vanilla-cookie-consent' )
			. '</p>';

		echo '<p class="description"><strong>' . esc_html__( 'Why it\'s necessary when it applies:', 'simple-vanilla-cookie-consent' ) . '</strong> '
			. esc_html__( 'The scanner tells a Google tag apart from your own site\'s code by its domain. Tag Gateway removes that clue by serving the exact same script from your own domain — so to the scanner it now looks identical to a harmless local WordPress/theme file, and gets silently left out of the Script Scan results instead of being flagged for review. Filling in this field gives the scanner that clue back.', 'simple-vanilla-cookie-consent' )
			. '</p>';

		echo '<p class="description"><strong>' . esc_html__( 'How to tell if you need it:', 'simple-vanilla-cookie-consent' ) . '</strong> '
			. esc_html__( 'View your site\'s page source and find the gtag.js or gtm.js <script> tag. If its src points to googletagmanager.com, you don\'t need this — leave it blank. If it instead points to your own domain, copy the path between your domain and the file name (e.g. src="https://example.com/metrics/gtag/js?id=..." → enter "/metrics/" below).', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function field_audit_log_enabled() {
		$val = get_option( 'svcc_audit_log_enabled', '1' );
		echo '<input type="checkbox" name="svcc_audit_log_enabled" id="svcc_audit_log_enabled" value="1"' . checked( '1', $val, false ) . '>';
		echo ' <label for="svcc_audit_log_enabled">' . esc_html__( 'Save a timestamped copy of every consent decision to this site\'s database', 'simple-vanilla-cookie-consent' ) . '</label>';
		echo '<p class="description">' . esc_html__( 'Turning this off does not delete records already saved — it only stops new ones from being added.', 'simple-vanilla-cookie-consent' ) . '</p>';
	}

	public function field_audit_log_ip_mode() {
		$val     = get_option( 'svcc_audit_log_ip_mode', 'hashed' );
		$options = array(
			'hashed' => __( 'Hashed (recommended) — store a one-way hash, enough to tell visitors apart but not reversible to a real IP address', 'simple-vanilla-cookie-consent' ),
			'full'   => __( 'Full — store the real IP address as-is', 'simple-vanilla-cookie-consent' ),
			'none'   => __( 'Don\'t store it at all', 'simple-vanilla-cookie-consent' ),
		);
		echo '<select name="svcc_audit_log_ip_mode" id="svcc_audit_log_ip_mode">';
		foreach ( $options as $key => $label ) {
			echo '<option value="' . esc_attr( $key ) . '"' . selected( $val, $key, false ) . '>' . esc_html( $label ) . '</option>';
		}
		echo '</select>';
		echo '<p class="description">'
			. esc_html__( 'An IP address is itself personal information under CCPA/CPRA. Storing it in "Full" mode strengthens a proof-of-consent record (it ties a decision to a specific visitor) but means this log should be covered by your privacy policy and handled like any other personal data you hold. "Hashed" is a middle ground: still useful to show distinct visitors made distinct choices, without keeping a reversible IP address on file.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	public function field_audit_log_retention_days() {
		$val = get_option( 'svcc_audit_log_retention_days', '0' );
		echo '<input type="number" min="0" step="1" name="svcc_audit_log_retention_days" id="svcc_audit_log_retention_days" value="' . esc_attr( $val ) . '" class="small-text">';
		echo '<p class="description">'
			. esc_html__( '0 = keep every record indefinitely (recommended for proof-of-consent purposes — there\'s no fixed CCPA/CPRA retention limit, and an older record is still valid evidence). Enter a number of days to automatically delete records older than that, if you\'d rather not keep them that long.', 'simple-vanilla-cookie-consent' )
			. '</p>';
	}

	// -------------------------------------------------------------------------
	// Field callbacks — Advanced
	// -------------------------------------------------------------------------

	public function field_reset_on_uninstall() {
		$val = get_option( 'svcc_reset_on_uninstall', '0' );
		echo '<input type="checkbox" name="svcc_reset_on_uninstall" id="svcc_reset_on_uninstall" value="1"' . checked( '1', $val, false ) . '>';
		echo ' <label for="svcc_reset_on_uninstall">' . esc_html__( 'Delete all plugin settings and scan data when the plugin is uninstalled', 'simple-vanilla-cookie-consent' ) . '</label>';
	}

	// -------------------------------------------------------------------------
	// Page render — tabbed layout
	// -------------------------------------------------------------------------

	public function render_page() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}

		$current_tab = $this->current_tab();
		$tabs        = array(
			self::TAB_SETTINGS => __( 'Settings', 'simple-vanilla-cookie-consent' ),
			self::TAB_SCANNER  => __( 'Script Scan', 'simple-vanilla-cookie-consent' ),
			self::TAB_AUDIT    => __( 'Audit Log', 'simple-vanilla-cookie-consent' ),
		);

		if ( isset( $_GET['svcc_scanned'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Scan complete. Uncovered scripts are shown below.', 'simple-vanilla-cookie-consent' ) . '</p></div>';
		}
		if ( isset( $_GET['svcc_cleared'] ) ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Scan results cleared.', 'simple-vanilla-cookie-consent' ) . '</p></div>';
		}
		if ( isset( $_GET['svcc_blocks_saved'] ) ) {
			echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__( 'Script classifications saved. The plugin is now auto-blocking the selected scripts.', 'simple-vanilla-cookie-consent' ) . '</p></div>';
		}
		if ( isset( $_GET['svcc_cleared_collected'] ) ) {
			echo '<div class="notice notice-info is-dismissible"><p>' . esc_html__( 'Collected script data cleared. Visit pages on your site to re-populate.', 'simple-vanilla-cookie-consent' ) . '</p></div>';
		}
		?>
		<div class="wrap svcc-admin-wrap">
			<h1><?php esc_html_e( 'Cookie Consent', 'simple-vanilla-cookie-consent' ); ?></h1>

			<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e( 'Plugin sections', 'simple-vanilla-cookie-consent' ); ?>">
				<?php foreach ( $tabs as $tab => $label ) : ?>
					<a href="<?php echo esc_url( $this->tab_url( $tab ) ); ?>"
					   class="nav-tab<?php echo $current_tab === $tab ? ' nav-tab-active' : ''; ?>">
						<?php echo esc_html( $label ); ?>
					</a>
				<?php endforeach; ?>
			</nav>

			<?php if ( self::TAB_SETTINGS === $current_tab ) : ?>
				<?php $this->render_settings_tab(); ?>
			<?php elseif ( self::TAB_AUDIT === $current_tab ) : ?>
				<?php $this->render_audit_tab(); ?>
			<?php else : ?>
				<?php $this->render_scanner_tab(); ?>
			<?php endif; ?>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Settings tab
	// -------------------------------------------------------------------------

	private function render_settings_tab() {
		?>
		<div class="svcc-tab-panel">
			<p>
				<?php
				echo wp_kses(
					__( '<strong>This plugin does not provide legal advice.</strong> You are responsible for determining which scripts require consent under applicable law (GDPR, CCPA, ePrivacy, etc.).', 'simple-vanilla-cookie-consent' ),
					array( 'strong' => array() )
				);
				?>
			</p>

			<form method="post" action="options.php">
				<?php
				settings_fields( self::OPTION_GROUP );
				do_settings_sections( self::MENU_SLUG );
				submit_button();
				?>
			</form>

			<hr>
			<h2><?php esc_html_e( 'Developer API', 'simple-vanilla-cookie-consent' ); ?></h2>

			<h3><?php esc_html_e( 'Styling the Banner', 'simple-vanilla-cookie-consent' ); ?></h3>
			<p>
				<?php esc_html_e( 'The banner uses CSS custom properties with neutral defaults. Override any of them in your theme\'s stylesheet — no plugin files need to change.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<pre class="svcc-code-block">/* In your theme's style.css or Additional CSS */
:root {
  --svcc-banner-bg:            #1a1a1a;   /* banner background */
  --svcc-banner-text:          #f5f5f5;   /* banner text */
  --svcc-btn-primary-bg:       #e63946;   /* Accept All button */
  --svcc-btn-primary-text:     #ffffff;
  --svcc-btn-secondary-text:   #e5e5e5;   /* Reject button */
  --svcc-btn-secondary-border: #555555;
  --svcc-panel-bg:             #ffffff;   /* preferences panel */
  --svcc-panel-text:           #1a1a1a;
  --svcc-toggle-active:        #e63946;   /* toggle on-colour */
  --svcc-link-color:           #a0c4ff;   /* privacy policy link */
  --svcc-font-family:          'Inter', sans-serif;
}</pre>
			<p>
				<?php
				echo wp_kses(
					__( 'All elements also carry BEM-style class names (<code>.svcc-banner</code>, <code>.svcc-btn--primary</code>, <code>.svcc-preferences</code>, etc.) — see the comment block at the top of <code>assets/css/svcc-public.css</code> for the full reference.', 'simple-vanilla-cookie-consent' ),
					array( 'code' => array() )
				);
				?>
			</p>

			<h3><?php esc_html_e( 'Registered Scripts Filter', 'simple-vanilla-cookie-consent' ); ?></h3>
			<p><?php esc_html_e( 'Register consent-controlled scripts using the svcc_registered_scripts filter:', 'simple-vanilla-cookie-consent' ); ?></p>
			<pre class="svcc-code-block">add_filter( 'svcc_registered_scripts', function( $scripts ) {
    $scripts[] = array(
        'category' => 'analytics',           // analytics | marketing | preferences
        'handle'   => 'my-analytics',        // unique handle for deduplication
        'src'      => 'https://example.com/analytics.js',
        'inline'   => 'window.myInit &amp;&amp; window.myInit();',
    );
    return $scripts;
} );</pre>

			<h2><?php esc_html_e( 'Manually Blocked Scripts', 'simple-vanilla-cookie-consent' ); ?></h2>
			<p><?php esc_html_e( 'Convert existing script tags in your theme templates to consent-controlled scripts:', 'simple-vanilla-cookie-consent' ); ?></p>
			<pre class="svcc-code-block">&lt;script type="text/plain" data-svcc-category="analytics"
        data-src="https://www.googletagmanager.com/gtag/js?id=G-XXXXXXX"&gt;&lt;/script&gt;
&lt;script type="text/plain" data-svcc-category="analytics"&gt;
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-XXXXXXX');
&lt;/script&gt;</pre>

			<h2><?php esc_html_e( 'Cookie Preferences Shortcode', 'simple-vanilla-cookie-consent' ); ?></h2>
			<pre class="svcc-code-block">[svcc_cookie_preferences]</pre>
			<p><?php esc_html_e( 'Or trigger from JavaScript:', 'simple-vanilla-cookie-consent' ); ?></p>
			<pre class="svcc-code-block">window.SVCC.openPreferences();</pre>

			<h2><?php esc_html_e( 'Do Not Sell Shortcode', 'simple-vanilla-cookie-consent' ); ?></h2>
			<p>
				<?php esc_html_e( 'For CCPA/CPRA compliance. Opens the preferences panel and focuses a dedicated "Do Not Sell or Share My Personal Information" toggle there, so the visitor can see exactly what\'s changing before it\'s saved. Turning it on disables Analytics and Marketing (the categories that map to third-party sale/sharing of data). Preferences is left untouched, since it isn\'t a "sale" category.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<pre class="svcc-code-block">[svcc_do_not_sell]</pre>
			<p><?php esc_html_e( 'Or trigger from JavaScript (same behavior — opens the panel and focuses the toggle):', 'simple-vanilla-cookie-consent' ); ?></p>
			<pre class="svcc-code-block">window.SVCC.doNotSell();</pre>
			<p class="description">
				<?php esc_html_e( 'For a silent, immediate opt-out with no panel shown — e.g. for your own custom integrations — call window.SVCC.optOutOfSale() instead.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'The Global Privacy Control browser signal (navigator.globalPrivacyControl) is also honored automatically — Analytics and Marketing are forced off for any visitor sending it, regardless of which banner button they click.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<p class="svcc-admin-notice svcc-warning">
				<?php esc_html_e( 'Whether you\'re legally required to show this link depends on your traffic and business size under CCPA/CPRA and similar state laws — this plugin doesn\'t determine that for you. Check with whoever handles compliance for this site before assuming it applies (or doesn\'t).', 'simple-vanilla-cookie-consent' ); ?>
			</p>

			<h2><?php esc_html_e( 'Reload After Consent Downgrade', 'simple-vanilla-cookie-consent' ); ?></h2>
			<p>
				<?php esc_html_e( 'If a visitor revokes a previously granted category (via the preferences panel or the Do Not Sell link), the page reloads automatically. A script already running on the page — e.g. an analytics tag still firing on route changes — can\'t be un-injected; a fresh load is the only clean way to stop it. No reload happens on a first-time decision or when only granting more, since nothing was loaded yet in that case.', 'simple-vanilla-cookie-consent' ); ?>
			</p>

			<h2><?php esc_html_e( 'Google Consent Mode v2', 'simple-vanilla-cookie-consent' ); ?></h2>
			<p>
				<?php esc_html_e( 'Optional, off by default (Settings tab). This is a separate mechanism from the blocking above: instead of preventing your Google tag from loading until consent, it lets the tag load immediately on every page and governs it via gtag consent signals instead — which is what Google\'s own Consent Mode v2 expects.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<p><?php esc_html_e( 'Mapping used:', 'simple-vanilla-cookie-consent' ); ?></p>
			<pre class="svcc-code-block">analytics  -> analytics_storage
marketing  -> ad_storage, ad_user_data, ad_personalization</pre>
			<p>
				<?php esc_html_e( 'To use it: enable the setting, and make sure your GTM/gtag script is NOT classified under Analytics/Marketing in the Enqueued Scripts section — leave it unclassified ("— skip —") so it keeps loading on every page as usual. This plugin only emits the consent signals; your Google tag (and Consent Mode-aware Google products reading those signals) does the rest.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'You can mix both approaches: use Consent Mode for your Google tag, and keep the normal blocking (Enqueued Scripts / manual markup) for every other third-party script.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Page selector helper (used inside the scanner tab form)
	// -------------------------------------------------------------------------

	/**
	 * Render a compact <select multiple> of all published site content grouped by type.
	 * Post IDs are the option values; handle_run_scan() resolves them to permalinks.
	 */
	private function render_page_selector() {
		$type_objects = get_post_types( array( 'public' => true, 'show_ui' => true ), 'objects' );
		unset( $type_objects['attachment'] );

		$groups = array();
		foreach ( $type_objects as $type ) {
			$posts = get_posts( array(
				'post_type'      => $type->name,
				'post_status'    => 'publish',
				'posts_per_page' => 50,
				'orderby'        => 'title',
				'order'          => 'ASC',
			) );
			if ( ! empty( $posts ) ) {
				$groups[ $type->label ] = $posts;
			}
		}

		if ( empty( $groups ) ) {
			echo '<p class="description">' . esc_html__( 'No published content found.', 'simple-vanilla-cookie-consent' ) . '</p>';
			return;
		}

		$site_url = home_url();
		?>
		<div class="svcc-page-select-wrap">
			<div class="svcc-page-select-controls">
				<button type="button" class="button" id="svcc-select-all-pages"><?php esc_html_e( 'Select All', 'simple-vanilla-cookie-consent' ); ?></button>
				<button type="button" class="button" id="svcc-clear-pages"><?php esc_html_e( 'Clear', 'simple-vanilla-cookie-consent' ); ?></button>
			</div>
			<select name="svcc_scan_pages[]" id="svcc_scan_pages" multiple size="10" class="svcc-page-select">
				<?php foreach ( $groups as $group_label => $posts ) : ?>
				<optgroup label="<?php echo esc_attr( $group_label . ' (' . count( $posts ) . ')' ); ?>">
					<?php foreach ( $posts as $post ) :
						$permalink = get_permalink( $post->ID );
						$rel       = str_replace( $site_url, '', $permalink ) ?: $permalink;
					?>
					<option value="<?php echo esc_attr( $post->ID ); ?>">
						<?php echo esc_html( ( get_the_title( $post ) ?: '#' . $post->ID ) . '  —  ' . $rel ); ?>
					</option>
					<?php endforeach; ?>
				</optgroup>
				<?php endforeach; ?>
			</select>
			<p class="description">
				<?php esc_html_e( 'Hold Ctrl (Windows) or Cmd (Mac) to pick multiple pages. Hold Shift to select a range.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
		</div>
		<script>
		(function () {
			var sel = document.getElementById( 'svcc_scan_pages' );
			document.getElementById( 'svcc-select-all-pages' ).addEventListener( 'click', function () {
				Array.prototype.forEach.call( sel.options, function ( o ) { o.selected = true; } );
			} );
			document.getElementById( 'svcc-clear-pages' ).addEventListener( 'click', function () {
				Array.prototype.forEach.call( sel.options, function ( o ) { o.selected = false; } );
			} );
		}());
		</script>
		<?php
	}

	// -------------------------------------------------------------------------
	// Auto-blocked scripts summary panel
	// -------------------------------------------------------------------------

	/**
	 * Render a standalone summary of scripts the plugin is currently
	 * auto-blocking (i.e. present in svcc_script_blocks), separate from the
	 * full classification table below it.
	 *
	 * @param array        $collected svcc_collected_scripts option value.
	 * @param array        $blocks    svcc_script_blocks option value (handle => category).
	 * @param SVCC_Scanner $scanner
	 */
	private function render_auto_blocked_panel( array $collected, array $blocks, SVCC_Scanner $scanner ) {
		if ( empty( $blocks ) ) {
			echo '<p class="description">' . esc_html__( 'No scripts are currently auto-blocked. Assign a category in the table below and save to start blocking a script.', 'simple-vanilla-cookie-consent' ) . '</p>';
			return;
		}
		?>
		<div class="svcc-auto-blocked-panel">
			<h3 style="margin-bottom:4px;">
				<?php printf(
					/* translators: %d: number of scripts being blocked */
					esc_html( _n( 'Currently Auto-Blocking %d Script', 'Currently Auto-Blocking %d Scripts', count( $blocks ), 'simple-vanilla-cookie-consent' ) ),
					count( $blocks )
				); ?>
			</h3>
			<p class="description">
				<?php esc_html_e( 'These scripts are rewritten to type="text/plain" on every page load and only activated after the visitor grants the matching consent category. Changing a dropdown to "— skip —" in the table below and saving removes the block.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<div class="svcc-table-wrapper">
				<table class="wp-list-table widefat fixed striped svcc-results-table">
					<thead>
						<tr>
							<th><?php esc_html_e( 'Handle', 'simple-vanilla-cookie-consent' ); ?></th>
							<th><?php esc_html_e( 'Script URL', 'simple-vanilla-cookie-consent' ); ?></th>
							<th><?php esc_html_e( 'Vendor', 'simple-vanilla-cookie-consent' ); ?></th>
							<th><?php esc_html_e( 'Blocked Category', 'simple-vanilla-cookie-consent' ); ?></th>
						</tr>
					</thead>
					<tbody>
						<?php foreach ( $blocks as $handle => $category ) :
							$data        = isset( $collected[ $handle ] ) ? $collected[ $handle ] : null;
							$src         = $data['src'] ?? '';
							$vendor_info = $src ? $scanner->get_vendor_for_src( $src ) : null;
							$vendor_name = $vendor_info ? $vendor_info['vendor'] : '—';
						?>
						<tr>
							<td><code class="svcc-handle-code"><?php echo esc_html( $handle ); ?></code></td>
							<td class="svcc-cell-script">
								<?php if ( $src ) : ?>
									<code><?php echo esc_html( $this->shorten_url( $src ) ); ?></code>
								<?php else : ?>
									<em class="svcc-inline-note"><?php esc_html_e( '(no longer collected)', 'simple-vanilla-cookie-consent' ); ?></em>
								<?php endif; ?>
							</td>
							<td><?php echo esc_html( $vendor_name ); ?></td>
							<td><span class="svcc-tag svcc-cat-<?php echo esc_attr( $category ); ?>"><?php echo esc_html( $category ); ?></span></td>
						</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Audit Log tab
	// -------------------------------------------------------------------------

	private function render_audit_tab() {
		$per_page = 20;
		$paged    = isset( $_GET['svcc_log_page'] ) ? max( 1, absint( $_GET['svcc_log_page'] ) ) : 1;
		$total    = $this->audit_log->count_records();
		$records  = $this->audit_log->get_records( $per_page, $paged );
		$pages    = max( 1, (int) ceil( $total / $per_page ) );
		?>
		<div class="svcc-tab-panel">
			<p>
				<?php
				echo wp_kses(
					__( 'A timestamped, server-side copy of every consent decision visitors have made — kept for proof of consent (e.g. under CCPA/CPRA) even after a visitor clears their browser. Configure what\'s recorded on the <strong>Settings</strong> tab, under "Consent Audit Log".', 'simple-vanilla-cookie-consent' ),
					array( 'strong' => array() )
				);
				?>
			</p>

			<?php if ( ! get_option( 'svcc_audit_log_enabled', '1' ) ) : ?>
				<p class="svcc-admin-notice svcc-warning">
					<?php esc_html_e( 'The audit log is currently disabled — no new records are being saved. Existing records below are still kept and can still be exported.', 'simple-vanilla-cookie-consent' ); ?>
				</p>
			<?php endif; ?>

			<div class="svcc-scan-header">
				<h3 style="margin:0;">
					<?php
					printf(
						/* translators: %d: number of recorded consent decisions */
						esc_html( _n( '%d Recorded Decision', '%d Recorded Decisions', $total, 'simple-vanilla-cookie-consent' ) ),
						$total
					);
					?>
				</h3>
				<div class="svcc-scan-actions">
					<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
						<input type="hidden" name="action" value="svcc_export_consent_log">
						<?php wp_nonce_field( 'svcc_export_consent_log', 'svcc_audit_csv_nonce' ); ?>
						<?php submit_button( __( 'Export Full Log as CSV', 'simple-vanilla-cookie-consent' ), 'secondary', 'svcc_export_audit_submit', false ); ?>
					</form>
				</div>
			</div>

			<?php if ( empty( $records ) ) : ?>
				<p class="description"><?php esc_html_e( 'No consent decisions have been recorded yet.', 'simple-vanilla-cookie-consent' ); ?></p>
			<?php else : ?>
				<div class="svcc-table-wrapper">
					<table class="wp-list-table widefat fixed striped svcc-results-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Recorded (GMT)', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Action', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Analytics', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Marketing', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Preferences', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Do Not Sell', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Version', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Page', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Consent ID', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'IP', 'simple-vanilla-cookie-consent' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $records as $row ) : ?>
								<tr>
									<td><?php echo esc_html( $row['recorded_at'] ); ?></td>
									<td><?php echo esc_html( $row['action'] ); ?></td>
									<td><?php echo $this->render_bool_pill( $row['analytics'] ); ?></td>
									<td><?php echo $this->render_bool_pill( $row['marketing'] ); ?></td>
									<td><?php echo $this->render_bool_pill( $row['preferences'] ); ?></td>
									<td><?php echo $this->render_bool_pill( $row['do_not_sell'] ); ?></td>
									<td><?php echo esc_html( $row['consent_version'] ); ?></td>
									<td class="svcc-cell-page"><code><?php echo esc_html( $this->shorten_url( $row['page_url'] ) ); ?></code></td>
									<td><code class="svcc-handle-code"><?php echo esc_html( $row['consent_id'] ); ?></code></td>
									<td>
										<?php if ( 'none' === $row['ip_mode'] || '' === $row['ip_value'] ) : ?>
											<em class="svcc-inline-note"><?php esc_html_e( 'not stored', 'simple-vanilla-cookie-consent' ); ?></em>
										<?php else : ?>
											<code class="svcc-handle-code" title="<?php echo esc_attr( 'hashed' === $row['ip_mode'] ? __( 'One-way hash — not reversible to a real IP address', 'simple-vanilla-cookie-consent' ) : __( 'Stored as the real IP address', 'simple-vanilla-cookie-consent' ) ); ?>">
												<?php echo esc_html( 'hashed' === $row['ip_mode'] ? substr( $row['ip_value'], 0, 12 ) . '…' : $row['ip_value'] ); ?>
											</code>
										<?php endif; ?>
									</td>
								</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

				<?php if ( $pages > 1 ) : ?>
					<p class="svcc-audit-pagination">
						<?php for ( $p = 1; $p <= $pages; $p++ ) : ?>
							<?php if ( $p === $paged ) : ?>
								<strong><?php echo esc_html( $p ); ?></strong>
							<?php else : ?>
								<a href="<?php echo esc_url( $this->tab_url( self::TAB_AUDIT, array( 'svcc_log_page' => $p ) ) ); ?>"><?php echo esc_html( $p ); ?></a>
							<?php endif; ?>
							<?php if ( $p < $pages ) : ?> | <?php endif; ?>
						<?php endfor; ?>
					</p>
				<?php endif; ?>
			<?php endif; ?>
		</div>
		<?php
	}

	private function render_bool_pill( $value ) {
		if ( $value ) {
			return '<span class="svcc-tag svcc-cat-necessary">' . esc_html__( 'Granted', 'simple-vanilla-cookie-consent' ) . '</span>';
		}
		return '<span class="svcc-tag svcc-cat-unknown">' . esc_html__( 'Denied', 'simple-vanilla-cookie-consent' ) . '</span>';
	}

	public function handle_export_consent_log() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'simple-vanilla-cookie-consent' ) );
		}
		check_admin_referer( 'svcc_export_consent_log', 'svcc_audit_csv_nonce' );
		$this->audit_log->stream_csv();
	}

	// -------------------------------------------------------------------------
	// Scanner tab
	// -------------------------------------------------------------------------

	private function render_scanner_tab() {
		$collected    = get_option( 'svcc_collected_scripts', array() );
		$blocks       = get_option( 'svcc_script_blocks', array() );
		$scan_data    = get_option( 'svcc_scan_data', array() );
		$last_scanned = isset( $scan_data['timestamp'] ) ? $scan_data['timestamp'] : 0;
		$results      = isset( $scan_data['results'] ) ? $scan_data['results'] : array();
		$scanned_urls = isset( $scan_data['scanned_urls'] ) ? $scan_data['scanned_urls'] : array();
		$scanner      = new SVCC_Scanner( get_option( 'svcc_gateway_path', '' ) );

		// Local WordPress core / theme / bundled-plugin assets are never
		// trackers — exclude them from the classification table entirely.
		$trackable_collected = array_filter( $collected, function ( $data ) {
			return ! $this->src_is_local( $data['src'] ?? '' );
		} );
		?>
		<div class="svcc-tab-panel">

			<!-- ============================================================
			     Section 1 — Enqueued Scripts (script_loader_tag collector)
			     ============================================================ -->
			<h2><?php esc_html_e( 'Enqueued Scripts', 'simple-vanilla-cookie-consent' ); ?></h2>
			<p class="svcc-admin-notice svcc-info">
				<?php esc_html_e( 'Scripts collected automatically from WordPress\'s script queue as pages are visited. Assign a category and save — the plugin rewrites matching script tags on every page load via script_loader_tag, no file edits required.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<?php if ( get_option( 'svcc_gcm_enabled', '0' ) ) : ?>
			<p class="svcc-admin-notice svcc-warning">
				<?php esc_html_e( 'Google Consent Mode v2 is enabled (Settings tab). Leave your GTM/gtag script classified as "— skip —" below — if you assign it Analytics or Marketing here, it will be blocked from loading entirely and Consent Mode will never engage for it.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<?php endif; ?>

			<?php if ( empty( $trackable_collected ) ) : ?>
				<?php if ( empty( $collected ) ) : ?>
					<p><?php esc_html_e( 'No scripts collected yet. Visit a few pages on your site while logged in (or wait for real visitor traffic) — the plugin captures every enqueued script automatically.', 'simple-vanilla-cookie-consent' ); ?></p>
				<?php else : ?>
					<p><?php esc_html_e( 'Only local WordPress core, theme, and bundled-plugin scripts have been collected so far — no third-party scripts detected yet.', 'simple-vanilla-cookie-consent' ); ?></p>
				<?php endif; ?>

			<?php else : ?>

				<?php $this->render_auto_blocked_panel( $collected, $blocks, $scanner ); ?>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="svcc_save_script_blocks">
					<?php wp_nonce_field( 'svcc_save_script_blocks', 'svcc_blocks_nonce' ); ?>

					<div class="svcc-table-wrapper">
						<table class="wp-list-table widefat fixed striped svcc-results-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Handle', 'simple-vanilla-cookie-consent' ); ?></th>
									<th><?php esc_html_e( 'Script URL', 'simple-vanilla-cookie-consent' ); ?></th>
									<th><?php esc_html_e( 'Inline Content', 'simple-vanilla-cookie-consent' ); ?></th>
									<th><?php esc_html_e( 'Vendor', 'simple-vanilla-cookie-consent' ); ?></th>
									<th><?php esc_html_e( 'Pages Seen', 'simple-vanilla-cookie-consent' ); ?></th>
									<th><?php esc_html_e( 'Category / Block', 'simple-vanilla-cookie-consent' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php foreach ( $trackable_collected as $handle => $data ) :
									$is_blocked      = isset( $blocks[ $handle ] );
									$current_cat     = $is_blocked ? $blocks[ $handle ] : '';
									$vendor_info     = $scanner->get_vendor_for_src( $data['src'] );
									$vendor_name     = $vendor_info ? $vendor_info['vendor'] : '—';
									$suggested_cat   = $vendor_info ? $vendor_info['category'] : '';
									$display_cat     = $current_cat ?: $suggested_cat;
								?>
								<tr>
									<td><code class="svcc-handle-code"><?php echo esc_html( $handle ); ?></code></td>
									<td class="svcc-cell-script">
										<code><?php echo esc_html( $this->shorten_url( $data['src'] ) ); ?></code>
									</td>
									<td>
										<?php if ( ! empty( $data['inline'] ) ) : ?>
											<code class="svcc-inline-preview"><?php echo esc_html( mb_substr( $data['inline'], 0, 80 ) ); ?>…</code>
										<?php else : ?>
											<em class="svcc-inline-note">—</em>
										<?php endif; ?>
									</td>
									<td><?php echo esc_html( $vendor_name ); ?></td>
									<td>
										<?php foreach ( array_slice( $data['pages'], 0, 3 ) as $page ) : ?>
											<div class="svcc-page-url"><?php echo esc_html( $page ); ?></div>
										<?php endforeach; ?>
										<?php if ( count( $data['pages'] ) > 3 ) : ?>
											<em class="svcc-inline-note">+<?php echo esc_html( count( $data['pages'] ) - 3 ); ?> <?php esc_html_e( 'more', 'simple-vanilla-cookie-consent' ); ?></em>
										<?php endif; ?>
									</td>
									<td class="svcc-classify-cell">
										<select name="svcc_blocks[<?php echo esc_attr( $handle ); ?>]" class="svcc-classify-select">
											<option value=""><?php esc_html_e( '— skip —', 'simple-vanilla-cookie-consent' ); ?></option>
											<option value="analytics"   <?php selected( $display_cat, 'analytics' ); ?>><?php esc_html_e( 'Analytics',   'simple-vanilla-cookie-consent' ); ?></option>
											<option value="marketing"   <?php selected( $display_cat, 'marketing' ); ?>><?php esc_html_e( 'Marketing',   'simple-vanilla-cookie-consent' ); ?></option>
											<option value="preferences" <?php selected( $display_cat, 'preferences' ); ?>><?php esc_html_e( 'Preferences', 'simple-vanilla-cookie-consent' ); ?></option>
										</select>
										<?php if ( $is_blocked ) : ?>
											<span class="svcc-tag svcc-status-consent-controlled" style="margin-top:4px;display:inline-block;"><?php esc_html_e( 'Auto-blocking', 'simple-vanilla-cookie-consent' ); ?></span>
										<?php elseif ( $suggested_cat ) : ?>
											<em class="svcc-inline-note"><?php printf( esc_html__( 'Suggested: %s', 'simple-vanilla-cookie-consent' ), esc_html( $suggested_cat ) ); ?></em>
										<?php endif; ?>
									</td>
								</tr>
								<?php endforeach; ?>
							</tbody>
						</table>
					</div>

					<?php submit_button( __( 'Save Classifications', 'simple-vanilla-cookie-consent' ), 'primary', 'svcc_save_blocks_submit' ); ?>
				</form>

				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="margin-top:4px;">
					<input type="hidden" name="action" value="svcc_clear_collected">
					<?php wp_nonce_field( 'svcc_clear_collected', 'svcc_cc_nonce' ); ?>
					<?php submit_button( __( 'Clear Collected Data', 'simple-vanilla-cookie-consent' ), 'secondary', 'svcc_clear_collected_submit', false ); ?>
				</form>
				<p class="description" style="margin-top:4px;">
					<?php esc_html_e( 'Clears the collected script list. Block rules are kept. Scripts are re-collected on the next page visit.', 'simple-vanilla-cookie-consent' ); ?>
				</p>

			<?php endif; ?>

			<hr style="margin: 32px 0;">

			<!-- ============================================================
			     Section 2 — Uncovered Scripts (HTTP scanner)
			     ============================================================ -->
			<h2><?php esc_html_e( 'Uncovered Scripts', 'simple-vanilla-cookie-consent' ); ?></h2>
			<p class="svcc-admin-notice svcc-warning">
				<?php esc_html_e( 'Scripts found in page HTML that are not managed through WordPress\'s script queue. Auto-blocking is not available for these — they require manual markup in your theme or plugin files.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<p class="description">
				<?php esc_html_e( 'This scan is scoped to third-party plugin scripts and embeds, analytics, ad pixels, chat widgets, and session-replay tools. Local WordPress core, theme, and bundled-plugin asset files are excluded automatically, and so is generic inline JavaScript (menu toggles, sliders, form UI) that never talks to a URL or reads/writes cookies or browser storage — only inline code with a real external-communication signal is shown.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<?php if ( ! empty( $collected ) ) : ?>
			<p class="description">
				<?php esc_html_e( 'Scripts already covered by the Enqueued Scripts section above are excluded from these results.', 'simple-vanilla-cookie-consent' ); ?>
			</p>
			<?php endif; ?>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
				<input type="hidden" name="action" value="svcc_run_scan">
				<?php wp_nonce_field( 'svcc_run_scan', 'svcc_scan_nonce' ); ?>

				<table class="form-table" role="presentation">
					<tr>
						<th scope="row"><?php esc_html_e( 'Common Pages', 'simple-vanilla-cookie-consent' ); ?></th>
						<td>
							<label>
								<input type="checkbox" name="svcc_scan_homepage" value="1" checked>
								<?php esc_html_e( 'Homepage', 'simple-vanilla-cookie-consent' ); ?>
								<span class="svcc-page-url"><?php echo esc_html( trailingslashit( home_url() ) ); ?></span>
							</label>
							<?php
							$privacy_page_id = (int) get_option( 'wp_page_for_privacy_policy' );
							if ( $privacy_page_id ) :
								$privacy_url = get_permalink( $privacy_page_id );
							?>
							<br>
							<label>
								<input type="checkbox" name="svcc_scan_privacy" value="1" checked>
								<?php esc_html_e( 'Privacy Policy', 'simple-vanilla-cookie-consent' ); ?>
								<span class="svcc-page-url"><?php echo esc_html( $privacy_url ); ?></span>
							</label>
							<?php endif; ?>
						</td>
					</tr>
					<tr>
						<th scope="row"><?php esc_html_e( 'Site Content', 'simple-vanilla-cookie-consent' ); ?></th>
						<td><?php $this->render_page_selector(); ?></td>
					</tr>
					<tr>
						<th scope="row">
							<label for="svcc_scan_urls"><?php esc_html_e( 'Additional URLs', 'simple-vanilla-cookie-consent' ); ?></label>
						</th>
						<td>
							<textarea name="svcc_scan_urls" id="svcc_scan_urls" rows="4" class="large-text" placeholder="https://example.com/landing-page&#10;https://example.com/shop"></textarea>
							<p class="description"><?php esc_html_e( 'One URL per line.', 'simple-vanilla-cookie-consent' ); ?></p>
						</td>
					</tr>
				</table>

				<p class="svcc-scan-limit-note">
					<?php printf(
						esc_html__( 'Maximum %d URLs per scan.', 'simple-vanilla-cookie-consent' ),
						25
					); ?>
				</p>

				<?php submit_button( __( 'Run Scan', 'simple-vanilla-cookie-consent' ), 'primary', 'svcc_run_scan_submit' ); ?>
			</form>

			<?php if ( ! empty( $results ) ) : ?>
				<div class="svcc-scan-header">
					<h3 style="margin:0;"><?php esc_html_e( 'Scan Results', 'simple-vanilla-cookie-consent' ); ?></h3>
					<p>
						<strong><?php esc_html_e( 'Last scanned:', 'simple-vanilla-cookie-consent' ); ?></strong>
						<?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last_scanned ) ); ?>
						&nbsp;|&nbsp;
						<strong><?php esc_html_e( 'Pages:', 'simple-vanilla-cookie-consent' ); ?></strong>
						<?php echo esc_html( count( $scanned_urls ) ); ?>
					</p>
					<div class="svcc-scan-actions">
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
							<input type="hidden" name="action" value="svcc_export_csv">
							<?php wp_nonce_field( 'svcc_export_csv', 'svcc_csv_nonce' ); ?>
							<?php submit_button( __( 'Export CSV', 'simple-vanilla-cookie-consent' ), 'secondary', 'svcc_export_csv_submit', false ); ?>
						</form>
						&nbsp;
						<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" style="display:inline;">
							<input type="hidden" name="action" value="svcc_clear_scan">
							<?php wp_nonce_field( 'svcc_clear_scan', 'svcc_clear_nonce' ); ?>
							<?php submit_button( __( 'Clear Results', 'simple-vanilla-cookie-consent' ), 'secondary', 'svcc_clear_submit', false ); ?>
						</form>
					</div>
				</div>

				<p class="description">
					<?php esc_html_e( '"Script Source" shows where each script comes from: an external file loaded via its URL, or — for scripts written directly into the page with no src attribute — a short preview of that inline JavaScript code.', 'simple-vanilla-cookie-consent' ); ?>
				</p>

				<div class="svcc-table-wrapper">
					<table class="wp-list-table widefat fixed striped svcc-results-table">
						<thead>
							<tr>
								<th><?php esc_html_e( 'Page', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Script Source', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Vendor', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Suggested Category', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Status', 'simple-vanilla-cookie-consent' ); ?></th>
								<th><?php esc_html_e( 'Manual Markup', 'simple-vanilla-cookie-consent' ); ?></th>
							</tr>
						</thead>
						<tbody>
							<?php foreach ( $results as $idx => $item ) :
								$script_url      = $item['script_url'] ?? '';
								$is_inline       = empty( $script_url );
								$suggested_cat   = $item['suggested_category'] ?? '';
								$already_blocked = in_array( $item['current_status'] ?? '', array( 'manually blocked', 'consent controlled' ), true );
							?>
							<tr>
								<td class="svcc-cell-page">
									<a href="<?php echo esc_url( $item['page_url'] ?? '' ); ?>" target="_blank" rel="noopener">
										<?php echo esc_html( $this->shorten_url( $item['page_url'] ?? '' ) ); ?>
									</a>
								</td>
								<td class="svcc-cell-script">
									<?php if ( ! empty( $script_url ) ) : ?>
										<span class="svcc-source-kind"><?php esc_html_e( 'External file:', 'simple-vanilla-cookie-consent' ); ?></span>
										<code><?php echo esc_html( $this->shorten_url( $script_url ) ); ?></code>
									<?php elseif ( ! empty( $item['inline_preview'] ) ) : ?>
										<span class="svcc-source-kind"><?php esc_html_e( 'Inline code (first 160 chars):', 'simple-vanilla-cookie-consent' ); ?></span>
										<code class="svcc-inline-preview"><?php echo esc_html( $item['inline_preview'] ); ?></code>
									<?php endif; ?>
								</td>
								<td><?php echo esc_html( $item['detected_vendor'] ?? '—' ); ?></td>
								<td>
									<span class="svcc-tag svcc-cat-<?php echo esc_attr( $suggested_cat ); ?>">
										<?php echo esc_html( $suggested_cat ?: 'unknown' ); ?>
									</span>
								</td>
								<td>
									<span class="svcc-tag svcc-status-<?php echo esc_attr( str_replace( ' ', '-', $item['current_status'] ?? '' ) ); ?>">
										<?php echo esc_html( $item['current_status'] ?? '' ); ?>
									</span>
								</td>
								<td class="svcc-classify-cell">
									<?php if ( $already_blocked ) : ?>
										<em class="svcc-inline-note"><?php esc_html_e( 'Developer markup applied ✓', 'simple-vanilla-cookie-consent' ); ?></em>
									<?php else : ?>
										<select class="svcc-classify-select"
										        data-row="<?php echo esc_attr( $idx ); ?>"
										        data-script-url="<?php echo esc_attr( $script_url ); ?>"
										        data-is-inline="<?php echo $is_inline ? '1' : '0'; ?>">
											<option value=""><?php esc_html_e( '— assign category —', 'simple-vanilla-cookie-consent' ); ?></option>
											<option value="analytics"   <?php selected( $suggested_cat, 'analytics' ); ?>><?php esc_html_e( 'Analytics',   'simple-vanilla-cookie-consent' ); ?></option>
											<option value="marketing"   <?php selected( $suggested_cat, 'marketing' ); ?>><?php esc_html_e( 'Marketing',   'simple-vanilla-cookie-consent' ); ?></option>
											<option value="preferences" <?php selected( $suggested_cat, 'preferences' ); ?>><?php esc_html_e( 'Preferences', 'simple-vanilla-cookie-consent' ); ?></option>
										</select>
										<div class="svcc-snippet-cell" id="svcc-snippet-<?php echo esc_attr( $idx ); ?>" hidden></div>
									<?php endif; ?>
								</td>
							</tr>
							<?php endforeach; ?>
						</tbody>
					</table>
				</div>

			<?php elseif ( $last_scanned ) : ?>
				<p><?php esc_html_e( 'No uncovered scripts found in the last scan — all detected scripts are managed through the Enqueued Scripts section above, or the pages contained no unrecognised scripts.', 'simple-vanilla-cookie-consent' ); ?></p>
			<?php endif; ?>

			<?php if ( ! empty( $results ) ) : ?>
			<script>
			(function () {
				var copyLabel = '<?php echo esc_js( __( 'Copy', 'simple-vanilla-cookie-consent' ) ); ?>';
				var copiedLabel = '<?php echo esc_js( __( 'Copied!', 'simple-vanilla-cookie-consent' ) ); ?>';
				var inlinePlaceholder = '<?php echo esc_js( __( '/* paste the full inline script content here */', 'simple-vanilla-cookie-consent' ) ); ?>';

				function escHtml( s ) {
					return s.replace( /&/g, '&amp;' ).replace( /</g, '&lt;' ).replace( />/g, '&gt;' ).replace( /"/g, '&quot;' );
				}
				function buildSnippet( category, scriptUrl, isInline ) {
					if ( isInline ) {
						return '<script type="text/plain" data-svcc-category="' + category + '">\n  ' + inlinePlaceholder + '\n<\/script>';
					}
					return '<script type="text/plain" data-svcc-category="' + category + '"\n        data-src="' + scriptUrl + '"><\/script>';
				}
				function copyToClipboard( text, btn ) {
					if ( navigator.clipboard && navigator.clipboard.writeText ) {
						navigator.clipboard.writeText( text );
					} else {
						var ta = document.createElement( 'textarea' );
						ta.value = text; ta.style.position = 'fixed'; ta.style.opacity = '0';
						document.body.appendChild( ta ); ta.select(); document.execCommand( 'copy' );
						document.body.removeChild( ta );
					}
					btn.textContent = copiedLabel;
					setTimeout( function () { btn.textContent = copyLabel; }, 2000 );
				}
				document.querySelectorAll( '.svcc-classify-select' ).forEach( function ( sel ) {
					sel.addEventListener( 'change', function () {
						var idx = this.dataset.row;
						var cell = document.getElementById( 'svcc-snippet-' + idx );
						var category = this.value;
						var scriptUrl = this.dataset.scriptUrl;
						var isInline = this.dataset.isInline === '1';
						if ( ! category ) { cell.hidden = true; cell.innerHTML = ''; return; }
						var raw = buildSnippet( category, scriptUrl, isInline );
						var btn = document.createElement( 'button' );
						btn.type = 'button'; btn.className = 'button svcc-copy-btn'; btn.textContent = copyLabel;
						btn.addEventListener( 'click', function () { copyToClipboard( raw, btn ); } );
						var pre = document.createElement( 'pre' );
						pre.className = 'svcc-snippet-code'; pre.innerHTML = escHtml( raw );
						cell.innerHTML = ''; cell.appendChild( pre ); cell.appendChild( btn );
						if ( isInline ) {
							var note = document.createElement( 'p' );
							note.className = 'description';
							note.textContent = '<?php echo esc_js( __( 'Find the original <script> tag in your theme file and add these two attributes. Replace the placeholder comment with the real script content.', 'simple-vanilla-cookie-consent' ) ); ?>';
							cell.appendChild( note );
						}
						cell.hidden = false;
					} );
				} );
			}());
			</script>
			<?php endif; ?>

		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Scan action handlers
	// -------------------------------------------------------------------------

	public function handle_save_script_blocks() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'simple-vanilla-cookie-consent' ) );
		}
		check_admin_referer( 'svcc_save_script_blocks', 'svcc_blocks_nonce' );

		$new_blocks = array();
		$allowed    = array( 'analytics', 'marketing', 'preferences' );

		if ( ! empty( $_POST['svcc_blocks'] ) && is_array( $_POST['svcc_blocks'] ) ) {
			foreach ( $_POST['svcc_blocks'] as $handle => $category ) {
				// Preserve the handle exactly as WordPress registered it — sanitize_key()
				// lowercases and strips dots/colons/slashes, which mangles common script
				// handles (e.g. "chart.umd.min") and breaks the lookup used to preset
				// this dropdown on the next page load.
				$handle   = sanitize_text_field( wp_unslash( $handle ) );
				$category = sanitize_key( $category );
				if ( $handle && in_array( $category, $allowed, true ) ) {
					$new_blocks[ $handle ] = $category;
				}
			}
		}

		update_option( 'svcc_script_blocks', $new_blocks );
		wp_safe_redirect( $this->tab_url( self::TAB_SCANNER, array( 'svcc_blocks_saved' => '1' ) ) );
		exit;
	}

	public function handle_clear_collected() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'simple-vanilla-cookie-consent' ) );
		}
		check_admin_referer( 'svcc_clear_collected', 'svcc_cc_nonce' );
		delete_option( 'svcc_collected_scripts' );
		wp_safe_redirect( $this->tab_url( self::TAB_SCANNER, array( 'svcc_cleared_collected' => '1' ) ) );
		exit;
	}

	public function handle_run_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'simple-vanilla-cookie-consent' ) );
		}
		check_admin_referer( 'svcc_run_scan', 'svcc_scan_nonce' );

		$urls = array();

		if ( ! empty( $_POST['svcc_scan_homepage'] ) ) {
			$urls[] = home_url( '/' );
		}

		if ( ! empty( $_POST['svcc_scan_privacy'] ) ) {
			$privacy_id = (int) get_option( 'wp_page_for_privacy_policy' );
			if ( $privacy_id ) {
				$url = get_permalink( $privacy_id );
				if ( $url ) {
					$urls[] = $url;
				}
			}
		}

		// Individual pages/posts selected from the site content list.
		if ( ! empty( $_POST['svcc_scan_pages'] ) && is_array( $_POST['svcc_scan_pages'] ) ) {
			foreach ( $_POST['svcc_scan_pages'] as $raw_id ) {
				$post_id = absint( $raw_id );
				if ( ! $post_id ) {
					continue;
				}
				// Verify the post exists, is published, and belongs to a viewable type.
				$post = get_post( $post_id );
				if ( $post && 'publish' === $post->post_status && is_post_type_viewable( $post->post_type ) ) {
					$permalink = get_permalink( $post_id );
					if ( $permalink ) {
						$urls[] = $permalink;
					}
				}
			}
		}

		// Manually entered additional URLs.
		if ( ! empty( $_POST['svcc_scan_urls'] ) ) {
			$raw_lines = explode( "\n", sanitize_textarea_field( wp_unslash( $_POST['svcc_scan_urls'] ) ) );
			foreach ( $raw_lines as $line ) {
				$line = esc_url_raw( trim( $line ) );
				if ( $line ) {
					$urls[] = $line;
				}
			}
		}

		$urls    = array_values( array_unique( array_slice( $urls, 0, 25 ) ) );
		$scanner = new SVCC_Scanner( get_option( 'svcc_gateway_path', '' ) );
		$results = $scanner->scan( $urls );

		// Remove scripts already managed via the script_loader_tag collector.
		$collected_srcs = $this->get_collected_srcs();
		if ( ! empty( $collected_srcs ) ) {
			$results = array_values( array_filter( $results, function ( $item ) use ( $collected_srcs ) {
				if ( empty( $item['script_url'] ) ) {
					return true; // always keep inline scripts (can't match by src)
				}
				return ! in_array( $this->normalize_src( $item['script_url'] ), $collected_srcs, true );
			} ) );
		}

		update_option( 'svcc_scan_data', array(
			'timestamp'    => time(),
			'scanned_urls' => $urls,
			'results'      => $results,
		) );

		wp_safe_redirect( $this->tab_url( self::TAB_SCANNER, array( 'svcc_scanned' => '1' ) ) );
		exit;
	}

	public function handle_clear_scan() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'simple-vanilla-cookie-consent' ) );
		}
		check_admin_referer( 'svcc_clear_scan', 'svcc_clear_nonce' );
		delete_option( 'svcc_scan_data' );
		wp_safe_redirect( $this->tab_url( self::TAB_SCANNER, array( 'svcc_cleared' => '1' ) ) );
		exit;
	}

	public function handle_export_csv() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'simple-vanilla-cookie-consent' ) );
		}
		check_admin_referer( 'svcc_export_csv', 'svcc_csv_nonce' );

		$results  = get_option( 'svcc_scan_data', array() );
		$results  = isset( $results['results'] ) ? $results['results'] : array();
		$filename = 'svcc-script-scan-' . gmdate( 'Y-m-d' ) . '.csv';

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$out = fopen( 'php://output', 'w' );
		fprintf( $out, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) ); // BOM

		fputcsv( $out, array( 'page_url', 'script_url', 'inline_preview', 'source_type', 'detected_vendor', 'suggested_category', 'review_level', 'current_status', 'suggested_action' ) );

		foreach ( $results as $item ) {
			fputcsv( $out, array(
				$item['page_url']            ?? '',
				$item['script_url']          ?? '',
				$item['inline_preview']      ?? '',
				$item['source_type']         ?? '',
				$item['detected_vendor']     ?? '',
				$item['suggested_category']  ?? '',
				$item['review_level']        ?? '',
				$item['current_status']      ?? '',
				$item['suggested_action']    ?? '',
			) );
		}

		fclose( $out );
		exit;
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	/**
	 * Strip scheme and query string from a URL, returning host+path for comparison.
	 */
	private function normalize_src( $url ) {
		$parsed = wp_parse_url( $url );
		return strtolower( ( $parsed['host'] ?? '' ) . ( $parsed['path'] ?? '' ) );
	}

	/**
	 * Return an array of normalized src strings from the collector data.
	 */
	private function get_collected_srcs() {
		$collected = get_option( 'svcc_collected_scripts', array() );
		$srcs      = array();
		foreach ( $collected as $data ) {
			if ( ! empty( $data['src'] ) ) {
				$srcs[] = $this->normalize_src( $data['src'] );
			}
		}
		return $srcs;
	}

	/**
	 * Return true if a src URL points to this WordPress installation.
	 *
	 * The configured Tag Gateway path (svcc_gateway_path) always overrides
	 * this — a Google tag served first-party through that path is still a
	 * Google tag, not a local WP asset, even though it shares the site's
	 * own host.
	 */
	private function src_is_local( $src ) {
		if ( empty( $src ) ) {
			return false;
		}
		$gateway_path = trim( (string) get_option( 'svcc_gateway_path', '' ) );
		if ( '' !== $gateway_path && false !== strpos( $src, $gateway_path ) ) {
			return false;
		}
		$site_host = wp_parse_url( home_url(), PHP_URL_HOST );
		$src_host  = wp_parse_url( $src, PHP_URL_HOST );
		if ( ! $src_host ) {
			return true; // relative URL
		}
		if ( $src_host === $site_host ) {
			return true;
		}
		if ( strpos( $src, '/wp-includes/' ) !== false || strpos( $src, '/wp-content/' ) !== false ) {
			return true;
		}
		return false;
	}

	private function text_field( $option, $default = '' ) {
		$val = get_option( $option, $default );
		echo '<input type="text" name="' . esc_attr( $option ) . '" value="' . esc_attr( $val ) . '" class="regular-text">';
	}

	private function shorten_url( $url, $max = 60 ) {
		return strlen( $url ) <= $max ? $url : substr( $url, 0, $max ) . '…';
	}
}
