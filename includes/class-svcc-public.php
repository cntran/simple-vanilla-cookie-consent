<?php
/**
 * Frontend: banner output, script enqueue, inline config, shortcode.
 *
 * @package SimpleVanillaCookieConsent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SVCC_Public
 */
class SVCC_Public {

	// Scripts collected during this request; written to DB on shutdown.
	private static $pending_scripts = array();

	public function init() {
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
		add_action( 'wp_footer',          array( $this, 'render_banner' ) );
		add_shortcode( 'svcc_cookie_preferences', array( $this, 'render_preferences_shortcode' ) );
		add_shortcode( 'svcc_do_not_sell',        array( $this, 'render_do_not_sell_shortcode' ) );

		// Collector runs first (priority 5) to capture the original src.
		// Blocker runs after (priority 10) to rewrite blocked handles.
		add_filter( 'script_loader_tag', array( $this, 'collect_script' ),      5,  3 );
		add_filter( 'script_loader_tag', array( $this, 'maybe_block_script' ), 10,  3 );
		add_action( 'shutdown',          array( $this, 'persist_collected_scripts' ) );

		// Priority 0 — before WordPress's own wp_print_head_scripts (priority 1),
		// so this runs before any enqueued script, including GTM/gtag.js.
		// Both hooked at the same priority, in this order, so the tag snippet
		// always prints immediately after the default consent signal regardless
		// of where (or whether) it appears in the theme.
		add_action( 'wp_head', array( $this, 'print_gcm_default_snippet' ), 0 );
		add_action( 'wp_head', array( $this, 'print_gcm_tag_snippet' ),     0 );
	}

	// -------------------------------------------------------------------------
	// Script collection
	// -------------------------------------------------------------------------

	public function collect_script( $tag, $handle, $src ) {
		if ( is_admin() || empty( $src ) ) {
			return $tag;
		}
		self::$pending_scripts[ $handle ] = array(
			'src'  => $src,
			'page' => isset( $_SERVER['REQUEST_URI'] )
				? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_URI'] ) )
				: '/',
		);
		return $tag;
	}

	public function persist_collected_scripts() {
		if ( empty( self::$pending_scripts ) ) {
			return;
		}
		$stored  = get_option( 'svcc_collected_scripts', array() );
		$changed = false;

		foreach ( self::$pending_scripts as $handle => $data ) {
			$src  = $data['src'];
			$page = $data['page'];

			if ( ! isset( $stored[ $handle ] ) ) {
				$stored[ $handle ] = array(
					'handle'     => $handle,
					'src'        => $src,
					'inline'     => $this->get_inline_for_handle( $handle ),
					'pages'      => array( $page ),
					'first_seen' => time(),
					'last_seen'  => time(),
				);
				$changed = true;
			} else {
				$stored[ $handle ]['last_seen'] = time();
				if ( $stored[ $handle ]['src'] !== $src ) {
					$stored[ $handle ]['src'] = $src;
					$changed = true;
				}
				if ( ! in_array( $page, $stored[ $handle ]['pages'], true ) ) {
					$stored[ $handle ]['pages'][] = $page;
					if ( count( $stored[ $handle ]['pages'] ) > 10 ) {
						$stored[ $handle ]['pages'] = array_slice( $stored[ $handle ]['pages'], -10 );
					}
					$changed = true;
				}
			}
		}

		if ( $changed ) {
			update_option( 'svcc_collected_scripts', $stored, false );
		}
	}

	private function get_inline_for_handle( $handle ) {
		global $wp_scripts;
		if ( ! isset( $wp_scripts->registered[ $handle ] ) ) {
			return '';
		}
		$dep    = $wp_scripts->registered[ $handle ];
		$after  = isset( $dep->extra['after'] )  ? (array) $dep->extra['after']  : array();
		$before = isset( $dep->extra['before'] ) ? (array) $dep->extra['before'] : array();
		$parts  = array_filter( array_merge( $before, $after ) );
		return mb_substr( implode( "\n", $parts ), 0, 500 );
	}

	// -------------------------------------------------------------------------
	// Script blocking (auto-applied via saved classifications)
	// -------------------------------------------------------------------------

	public function maybe_block_script( $tag, $handle, $src ) {
		$blocks = get_option( 'svcc_script_blocks', array() );
		if ( empty( $blocks[ $handle ] ) ) {
			return $tag;
		}
		$category = esc_attr( $blocks[ $handle ] );
		// Remove any existing type attribute, then add ours.
		$tag = preg_replace( '/\s+type=["\'][^"\']*["\']/', '', $tag );
		$tag = preg_replace( '/(<script\b)/i', '$1 type="text/plain" data-svcc-category="' . $category . '"', $tag, 1 );
		// Move src → data-src so the browser skips the network request.
		$tag = preg_replace( '/\bsrc=/', 'data-src=', $tag, 1 );
		return $tag;
	}

	// -------------------------------------------------------------------------
	// Google Consent Mode v2
	// -------------------------------------------------------------------------

	/**
	 * Print the Consent Mode v2 bootstrap: the gtag() shim, the 'default'
	 * signal (denied baseline), and — for a returning visitor with valid
	 * stored consent — an immediate 'update' reflecting it. Runs standalone,
	 * independent of svcc-public.js (which loads in the footer, far too
	 * late for this), since Consent Mode requires the default signal to
	 * exist before GTM/gtag.js itself loads.
	 *
	 * This does NOT block or load any Google tag itself — that's still
	 * controlled the normal way (Enqueued Scripts classification, or left
	 * unclassified to load immediately). This only emits the signals that
	 * tag reads once it does load, wherever it's placed in the page.
	 */
	public function print_gcm_default_snippet() {
		if ( ! $this->is_enabled() || ! get_option( 'svcc_gcm_enabled', '0' ) ) {
			return;
		}
		$version     = get_option( 'svcc_consent_version', '1' );
		$storage_key = SVCC_STORAGE_KEY;
		?>
<script id="svcc-gcm-default">
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('consent', 'default', {
	'ad_storage': 'denied',
	'ad_user_data': 'denied',
	'ad_personalization': 'denied',
	'analytics_storage': 'denied',
	'wait_for_update': 500
});
(function () {
	try {
		var raw = localStorage.getItem( '<?php echo esc_js( $storage_key ); ?>' );
		if ( ! raw ) { return; }
		var c = JSON.parse( raw );
		if ( ! c || c.version !== '<?php echo esc_js( $version ); ?>' ) { return; }
		gtag('consent', 'update', {
			'ad_storage': c.marketing ? 'granted' : 'denied',
			'ad_user_data': c.marketing ? 'granted' : 'denied',
			'ad_personalization': c.marketing ? 'granted' : 'denied',
			'analytics_storage': c.analytics ? 'granted' : 'denied'
		});
	} catch ( e ) {}
})();
</script>
		<?php
	}

	/**
	 * Print the admin-configured GTM/gtag container snippet unconditionally,
	 * immediately after the Consent Mode default signal above. Only runs while
	 * Consent Mode is enabled — otherwise the same snippet is gated behind a
	 * consent category via build_config_js() instead, so admins can flip
	 * Consent Mode on/off without ever touching theme templates.
	 */
	public function print_gcm_tag_snippet() {
		if ( ! $this->is_enabled() || ! get_option( 'svcc_gcm_enabled', '0' ) ) {
			return;
		}
		$snippet = get_option( 'svcc_gcm_tag_snippet', '' );
		if ( empty( $snippet ) ) {
			return;
		}
		// Already stripped to <script> tags only by sanitize_script_snippet() on save.
		echo $snippet;
	}

	// -------------------------------------------------------------------------
	// Asset enqueue
	// -------------------------------------------------------------------------

	public function enqueue_assets() {
		if ( ! $this->is_enabled() ) {
			return;
		}

		wp_enqueue_style(
			'svcc-public',
			SVCC_PLUGIN_URL . 'assets/css/svcc-public.css',
			array(),
			SVCC_VERSION
		);

		wp_enqueue_script(
			'svcc-public',
			SVCC_PLUGIN_URL . 'assets/js/svcc-public.js',
			array(),
			SVCC_VERSION,
			true  // load in footer
		);

		wp_add_inline_script( 'svcc-public', $this->build_config_js(), 'before' );
	}

	/**
	 * Build the JS configuration object inlined before the main script.
	 */
	private function build_config_js() {
		// Collect developer-registered scripts via filter
		$registered_scripts = apply_filters( 'svcc_registered_scripts', array() );

		// Sanitize registered scripts from filter
		$safe_registered = array();
		foreach ( $registered_scripts as $script ) {
			if ( empty( $script['category'] ) || empty( $script['handle'] ) ) {
				continue;
			}
			$allowed_categories = array( 'analytics', 'marketing', 'preferences' );
			if ( ! in_array( $script['category'], $allowed_categories, true ) ) {
				continue;
			}
			$safe_registered[] = array(
				'category' => sanitize_key( $script['category'] ),
				'handle'   => sanitize_key( $script['handle'] ),
				'src'      => isset( $script['src'] ) ? esc_url_raw( $script['src'] ) : '',
				'inline'   => isset( $script['inline'] ) ? wp_strip_all_tags( $script['inline'] ) : '',
			);
		}

		// Privacy policy URL: use plugin setting or WP default
		$privacy_url = get_option( 'svcc_privacy_policy_url', '' );
		if ( empty( $privacy_url ) ) {
			$privacy_page_id = (int) get_option( 'wp_page_for_privacy_policy' );
			if ( $privacy_page_id ) {
				$privacy_url = get_permalink( $privacy_page_id );
			}
		}

		// Gated (blocked-until-consent) script snippets, keyed by category.
		$snippets = array(
			'analytics'   => get_option( 'svcc_script_analytics', '' ),
			'marketing'   => get_option( 'svcc_script_marketing', '' ),
			'preferences' => get_option( 'svcc_script_preferences', '' ),
		);

		// When Consent Mode is off, the GTM/gtag snippet configured under
		// "Tag Manager / gtag Script" isn't printed unconditionally by
		// print_gcm_tag_snippet() — fold it into its fallback category here
		// so it's still blocked-until-consent instead of never loading at all.
		if ( ! get_option( 'svcc_gcm_enabled', '0' ) ) {
			$gcm_tag_snippet  = get_option( 'svcc_gcm_tag_snippet', '' );
			$gcm_tag_category = get_option( 'svcc_gcm_tag_category', 'marketing' );
			if ( ! empty( $gcm_tag_snippet ) && isset( $snippets[ $gcm_tag_category ] ) ) {
				$snippets[ $gcm_tag_category ] = trim( $snippets[ $gcm_tag_category ] . "\n" . $gcm_tag_snippet );
			}
		}

		$config = array(
			'version'         => get_option( 'svcc_consent_version', '1' ),
			'position'        => get_option( 'svcc_banner_position', 'bottom' ),
			'privacyPolicyUrl'=> esc_url( $privacy_url ),
			'storageKey'      => SVCC_STORAGE_KEY,
			'gcmEnabled'      => (bool) get_option( 'svcc_gcm_enabled', '0' ),
			// Consent audit log — one-way, fire-and-forget copy of each
			// decision posted to this REST route; see SVCC_Audit_Log.
			'auditEnabled'    => (bool) get_option( 'svcc_audit_log_enabled', '1' ),
			'auditRestUrl'    => esc_url_raw( rest_url( 'svcc/v1/consent-log' ) ),
			// Debug panel is admin-only — never shown to ordinary visitors, since
			// it lists configured vendor scripts and live consent/activation state.
			'debugEnabled'    => current_user_can( 'manage_options' ),
			'text'            => array(
				'bannerMessage' => get_option( 'svcc_banner_message', '' ),
				'acceptAll'     => get_option( 'svcc_btn_accept_all', 'Accept All' ),
				'reject'        => get_option( 'svcc_btn_reject', 'Reject Non-Essential' ),
				'customize'     => get_option( 'svcc_btn_customize', 'Customize' ),
				'savePrefs'     => get_option( 'svcc_btn_save_prefs', 'Save Preferences' ),
				'categories'    => array(
					'necessary'   => __( 'Necessary', 'simple-vanilla-cookie-consent' ),
					'analytics'   => __( 'Analytics', 'simple-vanilla-cookie-consent' ),
					'marketing'   => __( 'Marketing', 'simple-vanilla-cookie-consent' ),
					'preferences' => __( 'Preferences', 'simple-vanilla-cookie-consent' ),
					'doNotSell'   => __( 'Do Not Sell or Share My Personal Information', 'simple-vanilla-cookie-consent' ),
				),
				'categoryDesc'  => array(
					'necessary'   => __( 'Required for core site functionality — things like security, remembering items in a cart, and balancing load across our servers. The site can\'t work properly without these, so they can\'t be turned off.', 'simple-vanilla-cookie-consent' ),
					'analytics'   => __( 'Helps us understand how visitors use the site — which pages get viewed, how long people stay, and where traffic comes from — so we can find and fix problems and improve the experience. Includes tools like Google Analytics.', 'simple-vanilla-cookie-consent' ),
					'marketing'   => __( 'Used by us and our advertising partners to build a profile of your interests based on your activity here and on other sites, and to show you ads that are more relevant to you. Includes tools like Meta Pixel and Google Ads.', 'simple-vanilla-cookie-consent' ),
					'preferences' => __( 'Remembers choices you\'ve made (like region or language) and supports extra features such as live chat widgets and embedded videos, so the site feels more tailored to you.', 'simple-vanilla-cookie-consent' ),
					'doNotSell'   => __( 'Under California and similar state privacy laws, you have the right to opt out of the sale or sharing of your personal information. Turning this on disables Analytics and Marketing above — the two categories that involve sharing data with third parties. It does not affect Necessary or Preferences, since those aren\'t considered a sale of data.', 'simple-vanilla-cookie-consent' ),
				),
				'doNotSellGpcNote' => __( 'Your browser is sending a Global Privacy Control opt-out signal, so this is already applied automatically and can\'t be switched off here.', 'simple-vanilla-cookie-consent' ),
				'prefsTitle'    => __( 'Cookie Preferences', 'simple-vanilla-cookie-consent' ),
				'prefsClose'    => __( 'Close', 'simple-vanilla-cookie-consent' ),
				'cookiePrefsBtn'=> __( 'Cookie Preferences', 'simple-vanilla-cookie-consent' ),
			),
			'snippets'        => $snippets,
			'registeredScripts' => $safe_registered,
		);

		return 'var SVCC_Config = ' . wp_json_encode( $config ) . ';';
	}

	// -------------------------------------------------------------------------
	// Banner HTML
	// -------------------------------------------------------------------------

	public function render_banner() {
		if ( ! $this->is_enabled() ) {
			return;
		}
		// All text is pulled from config in JS; PHP outputs only the structural HTML.
		?>
		<div id="svcc-banner" class="svcc-banner" role="region" aria-label="<?php esc_attr_e( 'Cookie Consent', 'simple-vanilla-cookie-consent' ); ?>" aria-hidden="true" hidden>
			<div class="svcc-banner__inner">
				<div class="svcc-banner__content">
					<p class="svcc-banner__message" id="svcc-banner-message"></p>
					<a id="svcc-privacy-link" class="svcc-banner__privacy-link" href="#" target="_blank" rel="noopener noreferrer" hidden><?php esc_html_e( 'Privacy Policy', 'simple-vanilla-cookie-consent' ); ?></a>
				</div>
				<div class="svcc-banner__actions">
					<button type="button" id="svcc-btn-accept-all" class="svcc-btn svcc-btn--primary"></button>
					<button type="button" id="svcc-btn-reject" class="svcc-btn svcc-btn--secondary"></button>
					<button type="button" id="svcc-btn-customize" class="svcc-btn svcc-btn--ghost"></button>
				</div>
			</div>
		</div>

		<div id="svcc-overlay" class="svcc-overlay" aria-hidden="true" hidden>
			<div id="svcc-preferences" class="svcc-preferences" role="dialog" aria-modal="true" aria-labelledby="svcc-prefs-title" tabindex="-1">
				<div class="svcc-preferences__header">
					<h2 id="svcc-prefs-title" class="svcc-preferences__title"></h2>
					<button type="button" id="svcc-btn-close-prefs" class="svcc-btn-icon" aria-label="<?php esc_attr_e( 'Close preferences', 'simple-vanilla-cookie-consent' ); ?>">
						<svg width="20" height="20" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" focusable="false">
							<path d="M14.95 5.05a.75.75 0 0 0-1.06 0L10 8.94 6.11 5.05a.75.75 0 1 0-1.06 1.06L8.94 10l-3.89 3.89a.75.75 0 1 0 1.06 1.06L10 11.06l3.89 3.89a.75.75 0 1 0 1.06-1.06L11.06 10l3.89-3.89a.75.75 0 0 0 0-1.06z"/>
						</svg>
					</button>
				</div>

				<div class="svcc-preferences__body">
					<!-- Necessary (always on) -->
					<div class="svcc-category">
						<div class="svcc-category__header">
							<span class="svcc-category__name" data-cat="necessary"></span>
							<span class="svcc-toggle svcc-toggle--always-on" aria-label="<?php esc_attr_e( 'Always enabled', 'simple-vanilla-cookie-consent' ); ?>">
								<?php esc_html_e( 'Always On', 'simple-vanilla-cookie-consent' ); ?>
							</span>
						</div>
						<p class="svcc-category__desc" data-cat-desc="necessary"></p>
					</div>

					<!-- Analytics -->
					<div class="svcc-category">
						<div class="svcc-category__header">
							<label class="svcc-category__name" for="svcc-toggle-analytics" data-cat="analytics"></label>
							<label class="svcc-toggle" for="svcc-toggle-analytics">
								<input type="checkbox" id="svcc-toggle-analytics" class="svcc-toggle__input" data-category="analytics">
								<span class="svcc-toggle__slider" aria-hidden="true"></span>
								<span class="svcc-sr-only"><?php esc_html_e( 'Enable Analytics cookies', 'simple-vanilla-cookie-consent' ); ?></span>
							</label>
						</div>
						<p class="svcc-category__desc" data-cat-desc="analytics"></p>
					</div>

					<!-- Marketing -->
					<div class="svcc-category">
						<div class="svcc-category__header">
							<label class="svcc-category__name" for="svcc-toggle-marketing" data-cat="marketing"></label>
							<label class="svcc-toggle" for="svcc-toggle-marketing">
								<input type="checkbox" id="svcc-toggle-marketing" class="svcc-toggle__input" data-category="marketing">
								<span class="svcc-toggle__slider" aria-hidden="true"></span>
								<span class="svcc-sr-only"><?php esc_html_e( 'Enable Marketing cookies', 'simple-vanilla-cookie-consent' ); ?></span>
							</label>
						</div>
						<p class="svcc-category__desc" data-cat-desc="marketing"></p>
					</div>

					<!-- Preferences -->
					<div class="svcc-category">
						<div class="svcc-category__header">
							<label class="svcc-category__name" for="svcc-toggle-preferences" data-cat="preferences"></label>
							<label class="svcc-toggle" for="svcc-toggle-preferences">
								<input type="checkbox" id="svcc-toggle-preferences" class="svcc-toggle__input" data-category="preferences">
								<span class="svcc-toggle__slider" aria-hidden="true"></span>
								<span class="svcc-sr-only"><?php esc_html_e( 'Enable Preferences cookies', 'simple-vanilla-cookie-consent' ); ?></span>
							</label>
						</div>
						<p class="svcc-category__desc" data-cat-desc="preferences"></p>
					</div>

					<!-- Do Not Sell or Share (CCPA/CPRA) -->
					<div class="svcc-category svcc-category--do-not-sell">
						<div class="svcc-category__header">
							<label class="svcc-category__name" for="svcc-toggle-do-not-sell" data-cat="doNotSell"></label>
							<label class="svcc-toggle" for="svcc-toggle-do-not-sell">
								<input type="checkbox" id="svcc-toggle-do-not-sell" class="svcc-toggle__input">
								<span class="svcc-toggle__slider" aria-hidden="true"></span>
								<span class="svcc-sr-only"><?php esc_html_e( 'Do not sell or share my personal information', 'simple-vanilla-cookie-consent' ); ?></span>
							</label>
						</div>
						<p class="svcc-category__desc" data-cat-desc="doNotSell"></p>
						<p class="svcc-category__gpc-note" id="svcc-dns-gpc-note" hidden></p>
					</div>
				</div>

				<div class="svcc-preferences__footer">
					<button type="button" id="svcc-btn-save-prefs" class="svcc-btn svcc-btn--primary svcc-btn--full"></button>
				</div>
			</div>
		</div>
		<?php
	}

	// -------------------------------------------------------------------------
	// Shortcode
	// -------------------------------------------------------------------------

	public function render_preferences_shortcode( $atts ) {
		if ( ! $this->is_enabled() ) {
			return '';
		}
		$atts = shortcode_atts( array(
			'text' => __( 'Cookie Preferences', 'simple-vanilla-cookie-consent' ),
		), $atts, 'svcc_cookie_preferences' );

		// No inline onclick — JS delegates on document for .svcc-open-prefs-btn
		return '<button type="button" class="svcc-open-prefs-btn">'
			. esc_html( $atts['text'] )
			. '</button>';
	}

	/**
	 * "Do Not Sell or Share My Personal Information" shortcode.
	 *
	 * Immediately opts the visitor out of Analytics and Marketing (the two
	 * categories that map to third-party sale/sharing of data — ad pixels
	 * and analytics platforms), without requiring the full preferences
	 * panel. Preferences (chat widgets, embeds) are left as the visitor
	 * currently has them, since that category isn't a "sale" of data.
	 */
	public function render_do_not_sell_shortcode( $atts ) {
		if ( ! $this->is_enabled() ) {
			return '';
		}
		$atts = shortcode_atts( array(
			'text' => __( 'Do Not Sell or Share My Personal Information', 'simple-vanilla-cookie-consent' ),
		), $atts, 'svcc_do_not_sell' );

		// No inline onclick — JS delegates on document for .svcc-do-not-sell-btn
		return '<button type="button" class="svcc-do-not-sell-btn">'
			. esc_html( $atts['text'] )
			. '</button>';
	}

	// -------------------------------------------------------------------------
	// Helpers
	// -------------------------------------------------------------------------

	private function is_enabled() {
		// Never show on admin pages
		if ( is_admin() ) {
			return false;
		}
		return (bool) get_option( 'svcc_enabled', '1' );
	}
}
