/**
 * Simple Vanilla Cookie Consent — Frontend
 *
 * Consent is stored in localStorage as JSON.
 * PHP cannot read localStorage on the server, so all script loading happens
 * here in the browser after the page loads.
 *
 * Flow:
 *  1. Read saved consent from localStorage.
 *  2. If valid consent exists for the current version → load approved scripts silently.
 *  3. If no valid consent → show the banner.
 *  4. When user acts → save consent, load approved scripts, hide banner.
 */

( function () {
	'use strict';

	var config       = ( typeof SVCC_Config !== 'undefined' ) ? SVCC_Config : {};
	var STORAGE_KEY  = ( config.storageKey || 'svcc_consent' );
	var version      = ( config.version  || '1' );
	var text         = ( config.text     || {} );
	var snippets     = ( config.snippets || {} );
	var registered   = ( config.registeredScripts || [] );

	// Track which handles have been loaded to prevent duplicates.
	var loadedHandles = {};

	// Chronological record of every script this session has actually injected,
	// used by the admin-only debug panel to prove a tag fired (see logActivation).
	var activationLog = [];

	// The element that triggered the preferences panel; focus returns here on close.
	var prefsOpener = null;

	// -------------------------------------------------------------------------
	// Public API
	// -------------------------------------------------------------------------

	window.SVCC = {
		openPreferences:    openPreferences,
		getConsent:         getConsent,
		hasValidConsent:    hasValidConsent,
		saveConsent:        saveConsent,
		doNotSell:          openDoNotSell,
		optOutOfSale:       optOutOfSale,
		getActivationLog:   function () { return activationLog.slice(); },
	};

	// -------------------------------------------------------------------------
	// Init
	// -------------------------------------------------------------------------

	document.addEventListener( 'DOMContentLoaded', init );

	function init() {
		populateStaticText();

		if ( config.debugEnabled ) {
			initDebugPanel();
		}

		if ( hasValidConsent() ) {
			var consent = getConsent();
			loadApprovedScripts( consent );
		} else {
			showBanner();
		}

		bindBannerEvents();
		bindPreferencesEvents();
	}

	// -------------------------------------------------------------------------
	// Text population
	// -------------------------------------------------------------------------

	function populateStaticText() {
		// Banner message
		setTextById( 'svcc-banner-message', text.bannerMessage || '' );

		// Button labels
		setTextById( 'svcc-btn-accept-all', text.acceptAll || 'Accept All' );
		setTextById( 'svcc-btn-reject',     text.reject     || 'Reject Non-Essential' );
		setTextById( 'svcc-btn-customize',  text.customize  || 'Customize' );
		setTextById( 'svcc-btn-save-prefs', text.savePrefs  || 'Save Preferences' );

		// Preferences panel title
		setTextById( 'svcc-prefs-title', text.prefsTitle || 'Cookie Preferences' );

		// Category names and descriptions
		var categories = text.categories  || {};
		var catDescs   = text.categoryDesc || {};

		var nameEls = document.querySelectorAll( '[data-cat]' );
		nameEls.forEach( function ( el ) {
			var cat = el.getAttribute( 'data-cat' );
			el.textContent = categories[ cat ] || cat;
		} );

		var descEls = document.querySelectorAll( '[data-cat-desc]' );
		descEls.forEach( function ( el ) {
			var cat = el.getAttribute( 'data-cat-desc' );
			el.textContent = catDescs[ cat ] || '';
		} );

		// Global Privacy Control note under the Do Not Sell toggle
		setTextById( 'svcc-dns-gpc-note', text.doNotSellGpcNote || '' );

		// Privacy policy link
		var privacyLink = document.getElementById( 'svcc-privacy-link' );
		if ( privacyLink && config.privacyPolicyUrl ) {
			privacyLink.href = config.privacyPolicyUrl;
			privacyLink.removeAttribute( 'hidden' );
		}

		// Banner position class
		var banner = document.getElementById( 'svcc-banner' );
		if ( banner && config.position ) {
			banner.classList.add( 'svcc-banner--' + config.position );
		}
	}

	function setTextById( id, text ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.textContent = text;
		}
	}

	// -------------------------------------------------------------------------
	// Consent read / write
	// -------------------------------------------------------------------------

	function getConsent() {
		try {
			var raw = localStorage.getItem( STORAGE_KEY );
			if ( raw ) {
				return JSON.parse( raw );
			}
		} catch ( e ) {}
		return null;
	}

	function saveConsent( categories, action ) {
		// Global Privacy Control is a browser-sent opt-out-of-sale/sharing signal
		// (CPRA), and the Do Not Sell toggle is the manual equivalent. Either one
		// overrides Analytics/Marketing regardless of which button was clicked —
		// Preferences isn't a "sale" category, so it's left alone.
		var gpc    = navigator.globalPrivacyControl === true;
		var optOut = gpc || !! categories.doNotSell;

		// Carry the same id forward across re-saves (Customize → Save, a later
		// Do Not Sell toggle, etc.) so the server-side audit log can tell these
		// apart from a different visitor's first-ever decision, without this
		// plugin ever assigning or tracking an actual identity.
		var previous = getConsent();
		var id       = ( previous && previous.id ) ? previous.id : generateConsentId();

		var consent = {
			id:          id,
			necessary:   true,
			analytics:   optOut ? false : !! categories.analytics,
			marketing:   optOut ? false : !! categories.marketing,
			preferences: !! categories.preferences,
			doNotSell:   optOut,
			timestamp:   Date.now(),
			version:     version,
		};
		try {
			localStorage.setItem( STORAGE_KEY, JSON.stringify( consent ) );
		} catch ( e ) {}

		updateGoogleConsentMode( consent );
		logToAuditServer( consent, action || 'update' );

		return consent;
	}

	/**
	 * A random-enough client-side id, not tied to any real identity — purely
	 * so repeat consent decisions from the same browser can be grouped
	 * together in the server-side audit log (see logToAuditServer below).
	 */
	function generateConsentId() {
		return 'c' + Date.now().toString( 36 ) + Math.random().toString( 36 ).slice( 2, 10 );
	}

	/**
	 * Post a one-way, fire-and-forget copy of this decision to the server-side
	 * consent audit log (see SVCC_Audit_Log), if enabled. This is purely a
	 * record for later proof of consent — it has no bearing on what loads for
	 * this visitor, which is still decided entirely by the localStorage write
	 * above. A failure here (offline, ad blocker, etc.) never affects consent.
	 *
	 * @param {Object} consent
	 * @param {string} action
	 */
	function logToAuditServer( consent, action ) {
		if ( ! config.auditEnabled || ! config.auditRestUrl ) {
			return;
		}
		try {
			fetch( config.auditRestUrl, {
				method:  'POST',
				headers: { 'Content-Type': 'application/json' },
				keepalive: true, // lets this finish even if the click also navigates/unloads the page
				body: JSON.stringify( {
					consent_id:  consent.id,
					action:      action,
					analytics:   consent.analytics,
					marketing:   consent.marketing,
					preferences: consent.preferences,
					doNotSell:   consent.doNotSell,
					version:     consent.version,
					pageUrl:     window.location.href,
				} ),
			} ).catch( function () {} ); // offline/blocked — nothing to recover, consent is already saved locally
		} catch ( e ) {}
	}

	/**
	 * Map this plugin's categories onto Google Consent Mode v2 signals and
	 * push a gtag('consent','update', ...) call, if the site has Google
	 * Consent Mode enabled. This does NOT load or block any Google tag —
	 * that's a separate, independent concern (see Enqueued Scripts). It
	 * only updates the signal a Google tag reads once it does load.
	 *
	 * Mapping: analytics → analytics_storage. marketing → ad_storage,
	 * ad_user_data, ad_personalization (the three "sale/sharing"-adjacent
	 * signals — most sites don't have finer-grained categories than
	 * "marketing" to split these across).
	 *
	 * @param {Object} consent
	 */
	function updateGoogleConsentMode( consent ) {
		if ( ! config.gcmEnabled || typeof window.gtag !== 'function' ) {
			return;
		}
		window.gtag( 'consent', 'update', {
			ad_storage:         consent.marketing ? 'granted' : 'denied',
			ad_user_data:       consent.marketing ? 'granted' : 'denied',
			ad_personalization: consent.marketing ? 'granted' : 'denied',
			analytics_storage:  consent.analytics ? 'granted' : 'denied',
		} );
	}

	function hasValidConsent() {
		var consent = getConsent();
		return !! ( consent && consent.version === version );
	}

	// -------------------------------------------------------------------------
	// Banner show / hide
	// -------------------------------------------------------------------------

	function showBanner() {
		var banner = document.getElementById( 'svcc-banner' );
		if ( ! banner ) {
			return;
		}
		banner.removeAttribute( 'hidden' );
		banner.setAttribute( 'aria-hidden', 'false' );
		// Defer focus to avoid page-load jank
		setTimeout( function () {
			var firstBtn = banner.querySelector( 'button' );
			if ( firstBtn ) {
				firstBtn.focus();
			}
		}, 100 );
	}

	function hideBanner() {
		var banner = document.getElementById( 'svcc-banner' );
		if ( banner ) {
			banner.setAttribute( 'hidden', '' );
			banner.setAttribute( 'aria-hidden', 'true' );
		}
	}

	// -------------------------------------------------------------------------
	// Preferences panel
	// -------------------------------------------------------------------------

	/**
	 * Open the preferences panel.
	 *
	 * @param {Element|null} triggerEl  The element that triggered the open
	 *                                  (used to restore focus on close).
	 */
	function openPreferences( triggerEl ) {
		var overlay = document.getElementById( 'svcc-overlay' );
		var panel   = document.getElementById( 'svcc-preferences' );
		if ( ! overlay || ! panel ) {
			return;
		}

		// Remember where to return focus when the panel closes.
		prefsOpener = triggerEl || document.activeElement || null;

		// Populate toggles with the user's currently saved choices — do not reset.
		var consent = getConsent();
		syncTogglesToConsent( consent );

		overlay.removeAttribute( 'hidden' );
		overlay.setAttribute( 'aria-hidden', 'false' );
		panel.focus();

		document.addEventListener( 'keydown', trapFocus );
		document.addEventListener( 'keydown', onEscapeClose );
	}

	function closePreferences() {
		var overlay = document.getElementById( 'svcc-overlay' );
		if ( overlay ) {
			overlay.setAttribute( 'hidden', '' );
			overlay.setAttribute( 'aria-hidden', 'true' );
		}
		document.removeEventListener( 'keydown', trapFocus );
		document.removeEventListener( 'keydown', onEscapeClose );

		// Return focus to whatever opened the panel (shortcode button, footer link,
		// banner Customize button, or JS call site). Fall back to the banner button.
		if ( prefsOpener && typeof prefsOpener.focus === 'function' && document.body.contains( prefsOpener ) ) {
			prefsOpener.focus();
		} else {
			var fallback = document.getElementById( 'svcc-btn-customize' );
			if ( fallback ) {
				fallback.focus();
			}
		}
		prefsOpener = null;
	}

	function syncTogglesToConsent( consent ) {
		var categories = [ 'analytics', 'marketing', 'preferences' ];
		categories.forEach( function ( cat ) {
			var toggle = document.querySelector( '.svcc-toggle__input[data-category="' + cat + '"]' );
			if ( toggle ) {
				toggle.checked = !! ( consent && consent[ cat ] );
			}
		} );

		var gpc      = navigator.globalPrivacyControl === true;
		var dnsOptOut = gpc || !! ( consent && consent.doNotSell );
		var dnsToggle = document.getElementById( 'svcc-toggle-do-not-sell' );
		if ( dnsToggle ) {
			dnsToggle.checked  = dnsOptOut;
			dnsToggle.disabled = gpc; // a browser-sent signal isn't something this UI can override
		}
		var gpcNote = document.getElementById( 'svcc-dns-gpc-note' );
		if ( gpcNote ) {
			gpcNote.hidden = ! gpc;
		}

		applyDoNotSellOverride( dnsOptOut );
	}

	/**
	 * Reflect the Do Not Sell toggle's state onto Analytics/Marketing:
	 * when opted out, force both off and disable them so the panel can't
	 * show a contradictory state (Do Not Sell on, Marketing also on).
	 *
	 * @param {boolean} optOut
	 */
	function applyDoNotSellOverride( optOut ) {
		[ 'analytics', 'marketing' ].forEach( function ( cat ) {
			var toggle = document.querySelector( '.svcc-toggle__input[data-category="' + cat + '"]' );
			if ( ! toggle ) {
				return;
			}
			toggle.disabled = optOut;
			if ( optOut ) {
				toggle.checked = false;
			}
		} );
	}

	function onEscapeClose( e ) {
		if ( e.key === 'Escape' || e.key === 'Esc' ) {
			closePreferences();
		}
	}

	function trapFocus( e ) {
		if ( e.key !== 'Tab' ) {
			return;
		}
		var panel = document.getElementById( 'svcc-preferences' );
		if ( ! panel ) {
			return;
		}
		var focusable = panel.querySelectorAll(
			'button:not(:disabled), [href], input:not(:disabled), select, textarea, [tabindex]:not([tabindex="-1"])'
		);
		var first = focusable[0];
		var last  = focusable[ focusable.length - 1 ];

		if ( e.shiftKey ) {
			if ( document.activeElement === first ) {
				e.preventDefault();
				last.focus();
			}
		} else {
			if ( document.activeElement === last ) {
				e.preventDefault();
				first.focus();
			}
		}
	}

	// -------------------------------------------------------------------------
	// Do Not Sell / Share
	// -------------------------------------------------------------------------

	/**
	 * Open the preferences panel and land the visitor directly on the Do Not
	 * Sell toggle. This is what window.SVCC.doNotSell() calls, and what the
	 * [svcc_do_not_sell] shortcode button triggers — a visible UI action so
	 * the visitor can see exactly what's being changed before it's saved.
	 *
	 * @param {Element|null} triggerEl  The element that was clicked/called
	 *                                  this (used to restore focus on close).
	 */
	function openDoNotSell( triggerEl ) {
		openPreferences( triggerEl );
		var dnsToggle = document.getElementById( 'svcc-toggle-do-not-sell' );
		if ( dnsToggle ) {
			dnsToggle.focus();
			if ( typeof dnsToggle.scrollIntoView === 'function' ) {
				dnsToggle.scrollIntoView( { block: 'center' } );
			}
		}
	}

	/**
	 * Immediately opt out of Analytics and Marketing with no UI step —
	 * for advanced/programmatic use (window.SVCC.optOutOfSale()) where a
	 * silent action is wanted instead of opening the panel. Preferences
	 * (chat widgets, embeds, etc.) is left at whatever the visitor already
	 * has, since it isn't a "sale" of data under CCPA/CPRA.
	 *
	 * @param {Element|null} triggerEl  Optional element for a brief inline
	 *                                  text confirmation (e.g. a button).
	 */
	function optOutOfSale( triggerEl ) {
		var previous = getConsent();
		var consent  = saveConsent( {
			analytics:   false,
			marketing:   false,
			preferences: !! ( previous && previous.preferences ),
			doNotSell:   true,
		}, 'opt_out_of_sale' );

		hideBanner();
		dispatchConsentEvent( consent );

		if ( triggerEl ) {
			var original = triggerEl.textContent;
			triggerEl.textContent = 'Opted Out ✓';
			setTimeout( function () {
				triggerEl.textContent = original;
			}, 2500 );
		}

		maybeReloadOnDowngrade( previous, consent );
	}

	/**
	 * Reload the page if this consent change actually revoked something
	 * that was previously granted. A script already injected into the page
	 * (e.g. GA still firing on route changes) can't be un-injected — the
	 * only clean way to stop it from continuing is a fresh page load.
	 * Skipped when there was no prior consent, since nothing could have
	 * been loaded yet in that case.
	 *
	 * @param {Object|null} previous  Consent read before this change.
	 * @param {Object}      next      Consent just saved.
	 */
	function maybeReloadOnDowngrade( previous, next ) {
		if ( ! previous ) {
			return;
		}
		var categories = [ 'analytics', 'marketing', 'preferences' ];
		var isDowngrade = categories.some( function ( cat ) {
			return previous[ cat ] && ! next[ cat ];
		} );
		if ( isDowngrade ) {
			window.location.reload();
		}
	}

	// -------------------------------------------------------------------------
	// Event bindings
	// -------------------------------------------------------------------------

	function bindBannerEvents() {
		on( 'svcc-btn-accept-all', 'click', function () {
			var consent = saveConsent( { analytics: true, marketing: true, preferences: true }, 'accept_all' );
			hideBanner();
			loadApprovedScripts( consent );
			dispatchConsentEvent( consent );
		} );

		on( 'svcc-btn-reject', 'click', function () {
			var consent = saveConsent( { analytics: false, marketing: false, preferences: false }, 'reject' );
			hideBanner();
			dispatchConsentEvent( consent );
		} );

		on( 'svcc-btn-customize', 'click', function ( e ) {
			openPreferences( e.currentTarget );
		} );
	}

	function bindPreferencesEvents() {
		// Delegate clicks on any .svcc-open-prefs-btn / .svcc-do-not-sell-btn
		// in the page (shortcode buttons, footer links, custom theme buttons).
		document.addEventListener( 'click', function ( e ) {
			var prefsBtn = e.target.closest( '.svcc-open-prefs-btn' );
			if ( prefsBtn ) {
				openPreferences( prefsBtn );
				return;
			}
			// The Do Not Sell link opens the panel and lands the visitor
			// directly on its toggle, rather than acting immediately — so
			// it's clear exactly what's being changed before it's saved.
			var dnsBtn = e.target.closest( '.svcc-do-not-sell-btn' );
			if ( dnsBtn ) {
				openDoNotSell( dnsBtn );
			}
		} );

		on( 'svcc-btn-close-prefs', 'click', closePreferences );

		var dnsToggleEl = document.getElementById( 'svcc-toggle-do-not-sell' );
		if ( dnsToggleEl ) {
			dnsToggleEl.addEventListener( 'change', function () {
				applyDoNotSellOverride( dnsToggleEl.checked );
			} );
		}

		on( 'svcc-btn-save-prefs', 'click', function () {
			var previous = getConsent();
			var consent  = saveConsent( readToggles(), 'save_preferences' );
			closePreferences();
			hideBanner();
			loadApprovedScripts( consent );
			dispatchConsentEvent( consent );
			maybeReloadOnDowngrade( previous, consent );
		} );

		// Close on overlay click (not panel click)
		var overlay = document.getElementById( 'svcc-overlay' );
		if ( overlay ) {
			overlay.addEventListener( 'click', function ( e ) {
				if ( e.target === overlay ) {
					closePreferences();
				}
			} );
		}
	}

	function readToggles() {
		var result = {};
		var toggles = document.querySelectorAll( '.svcc-toggle__input[data-category]' );
		toggles.forEach( function ( toggle ) {
			result[ toggle.getAttribute( 'data-category' ) ] = toggle.checked;
		} );
		var dnsToggle = document.getElementById( 'svcc-toggle-do-not-sell' );
		if ( dnsToggle ) {
			result.doNotSell = dnsToggle.checked;
		}
		return result;
	}

	// -------------------------------------------------------------------------
	// Script loading
	// -------------------------------------------------------------------------

	/**
	 * Record that a script actually fired this pageview. Feeds the admin-only
	 * debug panel so "did it fire" doesn't require reading view-source (which
	 * only ever shows the original server HTML, never scripts injected by JS).
	 */
	function logActivation( entry ) {
		entry.time = new Date().toLocaleTimeString();
		activationLog.push( entry );
		if ( window.SVCCDebugPanel ) {
			window.SVCCDebugPanel.render();
		}
	}

	/**
	 * Load all approved scripts based on current consent.
	 * Safe to call multiple times — duplicate handles are skipped.
	 */
	function loadApprovedScripts( consent ) {
		if ( ! consent ) {
			return;
		}
		var categories = [ 'analytics', 'marketing', 'preferences' ];
		categories.forEach( function ( cat ) {
			if ( ! consent[ cat ] ) {
				return;
			}

			// 1. Admin-configured snippets
			if ( snippets[ cat ] ) {
				var handle = '__snippet_' + cat;
				if ( ! loadedHandles[ handle ] ) {
					loadedHandles[ handle ] = true;
					parseAndInjectSnippet( snippets[ cat ], cat );
				}
			}

			// 2. Developer-registered scripts (from PHP filter)
			registered.forEach( function ( script ) {
				if ( script.category !== cat ) {
					return;
				}
				var handle = script.handle || ( script.src || script.inline );
				if ( ! handle || loadedHandles[ handle ] ) {
					return;
				}
				loadedHandles[ handle ] = true;

				if ( script.src ) {
					injectExternalScript( script.src, function () {
						if ( script.inline ) {
							runInlineScript( script.inline );
						}
					} );
					logActivation( { category: cat, source: 'registered', handle: script.handle, src: script.src } );
				} else if ( script.inline ) {
					runInlineScript( script.inline );
					logActivation( { category: cat, source: 'registered', handle: script.handle, src: null } );
				}
			} );

			// 3. Manually blocked scripts in DOM (type="text/plain" data-svcc-category)
			activateBlockedScripts( cat );
		} );
	}

	/**
	 * Parse an HTML snippet containing <script> tags and inject them.
	 * This is the method used for admin-configured snippets.
	 *
	 * We cannot simply set innerHTML because scripts don't execute that way.
	 * Instead, we extract each <script> element and re-create it.
	 */
	function parseAndInjectSnippet( html, category ) {
		if ( ! html || ! html.trim() ) {
			return;
		}
		var temp = document.createElement( 'template' );
		// template.content is a DocumentFragment; innerHTML doesn't execute scripts
		temp.innerHTML = html;

		// Collect and clone script elements
		var scripts = temp.content.querySelectorAll( 'script' );
		var scriptArray = [];
		scripts.forEach( function ( s ) {
			scriptArray.push( s );
		} );

		// Inject sequentially to preserve execution order
		injectScriptSequentially( scriptArray, 0, category );
	}

	function injectScriptSequentially( scripts, index, category ) {
		if ( index >= scripts.length ) {
			return;
		}
		var orig      = scripts[ index ];
		var newScript = document.createElement( 'script' );

		// Copy attributes (excluding type so it executes)
		var attrs = orig.attributes;
		for ( var i = 0; i < attrs.length; i++ ) {
			var attr = attrs[ i ];
			if ( attr.name !== 'type' ) {
				newScript.setAttribute( attr.name, attr.value );
			}
		}

		var src = orig.getAttribute( 'src' );
		if ( src ) {
			newScript.src = src;
			newScript.onload = function () {
				injectScriptSequentially( scripts, index + 1, category );
			};
			newScript.onerror = function () {
				injectScriptSequentially( scripts, index + 1, category );
			};
			document.head.appendChild( newScript );
			logActivation( { category: category, source: 'snippet', handle: null, src: src } );
		} else {
			newScript.textContent = orig.textContent;
			document.head.appendChild( newScript );
			logActivation( { category: category, source: 'snippet', handle: null, src: null } );
			injectScriptSequentially( scripts, index + 1, category );
		}
	}

	/**
	 * Inject an external script tag and call onload when done.
	 */
	function injectExternalScript( src, onload ) {
		var script  = document.createElement( 'script' );
		script.src  = src;
		script.async = true;
		if ( onload ) {
			script.onload = onload;
		}
		document.head.appendChild( script );
	}

	/**
	 * Execute an inline JS string by creating a script element.
	 */
	function runInlineScript( code ) {
		var script       = document.createElement( 'script' );
		script.textContent = code;
		document.head.appendChild( script );
	}

	/**
	 * Find all manually blocked scripts for a category and activate them.
	 *
	 * Blocked scripts look like:
	 *   <script type="text/plain" data-svcc-category="analytics" data-src="..."></script>
	 *   <script type="text/plain" data-svcc-category="analytics">/* code *\/</script>
	 */
	function activateBlockedScripts( category ) {
		var selector = 'script[type="text/plain"][data-svcc-category="' + category + '"]';
		var blocked  = document.querySelectorAll( selector );

		blocked.forEach( function ( orig ) {
			// Skip already activated
			if ( orig.getAttribute( 'data-svcc-activated' ) ) {
				return;
			}
			orig.setAttribute( 'data-svcc-activated', 'true' );

			var newScript = document.createElement( 'script' );
			var dataSrc   = orig.getAttribute( 'data-src' );

			if ( dataSrc ) {
				newScript.src   = dataSrc;
				newScript.async = true;
			} else {
				newScript.textContent = orig.textContent;
			}

			// Copy safe attributes (skip type, data-svcc-*, data-src)
			var attrs = orig.attributes;
			for ( var i = 0; i < attrs.length; i++ ) {
				var attr = attrs[ i ];
				var name = attr.name;
				if ( name !== 'type' && name !== 'data-svcc-category' && name !== 'data-src' && name !== 'data-svcc-activated' ) {
					newScript.setAttribute( name, attr.value );
				}
			}

			orig.parentNode.insertBefore( newScript, orig.nextSibling );
			logActivation( { category: category, source: 'blocked-script', handle: null, src: dataSrc || null } );
		} );
	}

	// -------------------------------------------------------------------------
	// Consent change event
	// -------------------------------------------------------------------------

	function dispatchConsentEvent( consent ) {
		try {
			window.dispatchEvent( new CustomEvent( 'svccConsentUpdated', { detail: consent } ) );
		} catch ( e ) {
			// IE11 fallback
			var event = document.createEvent( 'CustomEvent' );
			event.initCustomEvent( 'svccConsentUpdated', true, true, consent );
			window.dispatchEvent( event );
		}
	}

	// -------------------------------------------------------------------------
	// Utilities
	// -------------------------------------------------------------------------

	function on( id, event, handler ) {
		var el = document.getElementById( id );
		if ( el ) {
			el.addEventListener( event, handler );
		}
	}

	function escapeHtml( value ) {
		var div = document.createElement( 'div' );
		div.textContent = String( value );
		return div.innerHTML;
	}

	// -------------------------------------------------------------------------
	// Debug panel (admin-only)
	//
	// View-source only ever shows the HTML WordPress originally sent — it can
	// never show scripts this plugin injects afterward with JS, which is by
	// design every consent-gated tag. This panel answers "is it really firing"
	// on the live page instead, without needing DevTools. Only ever rendered
	// when config.debugEnabled (current_user_can('manage_options') server-side).
	// -------------------------------------------------------------------------

	function debugRow( label, text, status ) {
		return '<tr><td>' + escapeHtml( label ) + '</td><td class="svcc-debug-status--' + status + '">' + escapeHtml( text ) + '</td></tr>';
	}

	/**
	 * Find the most recent gtag('consent', ...) call in window.dataLayer, if any.
	 * Used to show what Consent Mode actually told Google's tag, not just what
	 * this plugin intended to tell it.
	 */
	function getLastConsentPush() {
		var dl = window.dataLayer;
		if ( ! dl || ! dl.length ) {
			return null;
		}
		for ( var i = dl.length - 1; i >= 0; i-- ) {
			var entry = dl[ i ];
			if ( entry && entry[ 0 ] === 'consent' ) {
				try {
					return "gtag('consent', '" + entry[ 1 ] + "', " + JSON.stringify( entry[ 2 ] ) + ')';
				} catch ( e ) {
					return "gtag('consent', '" + entry[ 1 ] + "', ...)";
				}
			}
		}
		return null;
	}

	function renderDebugPanel( panel ) {
		var consent = getConsent();
		var html    = '';

		html += '<h4>Consent State' + ( consent ? ' (v' + escapeHtml( consent.version ) + ')' : '' ) + '</h4>';
		if ( ! consent ) {
			html += '<p class="svcc-debug-empty">No consent recorded yet — banner not answered on this browser.</p>';
		} else {
			html += '<table><tbody>';
			[ 'necessary', 'analytics', 'marketing', 'preferences' ].forEach( function ( cat ) {
				html += debugRow( cat, consent[ cat ] ? 'Granted' : 'Denied', consent[ cat ] ? 'yes' : 'no' );
			} );
			if ( consent.doNotSell ) {
				html += debugRow( 'doNotSell', 'Active', 'yes' );
			}
			html += '</tbody></table>';
		}

		html += '<h4>Google Consent Mode v2</h4>';
		html += '<table><tbody>' + debugRow( 'Enabled', config.gcmEnabled ? 'Yes' : 'No', config.gcmEnabled ? 'yes' : 'no' ) + '</tbody></table>';
		if ( config.gcmEnabled ) {
			var lastPush = getLastConsentPush();
			html += lastPush
				? '<p><code>' + escapeHtml( lastPush ) + '</code></p>'
				: '<p class="svcc-debug-empty">No gtag(\'consent\', ...) call seen in dataLayer yet.</p>';
		}

		html += '<h4>Consent Audit Log (server-side)</h4>';
		html += '<table><tbody>' + debugRow( 'Enabled', config.auditEnabled ? 'Yes' : 'No', config.auditEnabled ? 'yes' : 'no' ) + '</tbody></table>';
		if ( config.auditEnabled && consent ) {
			html += '<p class="svcc-debug-empty">Consent ID <code>' + escapeHtml( consent.id || '(none yet — re-save to generate one)' ) + '</code> posted to <code>' + escapeHtml( config.auditRestUrl || '' ) + '</code> on every save. View recorded entries under Cookie Consent → Audit Log in wp-admin.</p>';
		}

		html += '<h4>Auto-Blocked Scripts in DOM</h4>';
		var blocked = document.querySelectorAll( 'script[data-svcc-category]' );
		if ( ! blocked.length ) {
			html += '<p class="svcc-debug-empty">None on this page.</p>';
		} else {
			html += '<table><tbody>';
			blocked.forEach( function ( el ) {
				var cat   = el.getAttribute( 'data-svcc-category' );
				var fired = !! el.getAttribute( 'data-svcc-activated' );
				var label = el.getAttribute( 'data-src' ) || '(inline script)';
				html += debugRow( cat + ': ' + label, fired ? 'Fired' : 'Waiting for consent', fired ? 'yes' : 'pending' );
			} );
			html += '</tbody></table>';
		}

		html += '<h4>Activation Log (' + activationLog.length + ')</h4>';
		if ( ! activationLog.length ) {
			html += '<p class="svcc-debug-empty">Nothing has fired yet this pageview.</p>';
		} else {
			html += '<table><tbody>';
			activationLog.slice().reverse().forEach( function ( entry ) {
				var label = entry.src || entry.handle || '(inline)';
				html += '<tr><td>' + escapeHtml( entry.time ) + '</td><td>' + escapeHtml( entry.category + ' · ' + label ) + '</td></tr>';
			} );
			html += '</tbody></table>';
		}

		panel.innerHTML = html;
	}

	function initDebugPanel() {
		var toggle = document.createElement( 'button' );
		toggle.type = 'button';
		toggle.className = 'svcc-debug-toggle';
		toggle.textContent = 'SVCC Debug';

		var panel = document.createElement( 'div' );
		panel.className = 'svcc-debug-panel';
		panel.setAttribute( 'hidden', '' );

		toggle.addEventListener( 'click', function () {
			if ( panel.hasAttribute( 'hidden' ) ) {
				panel.removeAttribute( 'hidden' );
				renderDebugPanel( panel );
			} else {
				panel.setAttribute( 'hidden', '' );
			}
		} );

		document.body.appendChild( toggle );
		document.body.appendChild( panel );

		window.SVCCDebugPanel = {
			render: function () {
				if ( ! panel.hasAttribute( 'hidden' ) ) {
					renderDebugPanel( panel );
				}
			},
		};

		window.addEventListener( 'svccConsentUpdated', function () {
			window.SVCCDebugPanel.render();
		} );
	}

} )();
