=== Simple Vanilla Cookie Consent ===
Contributors:      craigtran
Tags:              cookie consent, GDPR, privacy, analytics, cookie banner
Requires at least: 5.9
Tested up to:      6.7
Requires PHP:      7.4
Stable tag:        1.0.0
License:           GPL-2.0-or-later
License URI:       https://www.gnu.org/licenses/gpl-2.0.html

A lightweight, dependency-free cookie consent banner with script authorization flow and an admin script scan tool. Not legal advice.

== Description ==

Simple Vanilla Cookie Consent provides the simplest possible consent flow for WordPress sites — a banner, a preferences panel, and a way to load scripts only after the user consents.

**Key features:**

* Consent banner with Accept All, Reject Non-Essential, and Customize options
* Granular per-category preferences panel (Analytics, Marketing, Preferences)
* Consent stored in localStorage — no server data, no database writes per visitor
* Admin settings to paste analytics, marketing, and preferences scripts
* Developer filter (`svcc_registered_scripts`) to register scripts from themes/plugins
* Activates manually blocked `type="text/plain"` scripts after consent
* Shortcode `[svcc_cookie_preferences]` to let visitors reopen their preferences
* Admin Script Scan tool to identify scripts loading outside the consent flow
* CSV export of scan results
* No React, no jQuery, no npm, no external dependencies
* Translation-ready

**What this plugin does NOT do:**

* Does not automatically block scripts already injected by your theme, plugins, or tag managers
* Does not guarantee legal compliance (GDPR, CCPA, etc.)
* Does not geo-target consent requirements
* Does not delete third-party cookies already set
* Does not make external network requests (except the admin-only Script Scan, which fetches your own public pages)
* Does not collect, store, or transmit personal data

> **Legal notice:** This plugin does not provide legal advice. You are responsible for determining your legal obligations and confirming which scripts require consent under applicable law. Consult qualified legal counsel.

== Important: This Plugin Does Not Automatically Block Existing Scripts ==

Scripts already loading through your theme, analytics plugins, tag managers, header/footer injection tools, or page builders will continue to load before consent unless you remove or convert them.

To bring a script under consent control:

1. **Remove and re-add** — Remove the script from its current location and paste it into the plugin's consent-controlled script fields.
2. **Developer API** — Register scripts using the `svcc_registered_scripts` filter.
3. **Convert in-place** — Change `<script>` to `<script type="text/plain" data-svcc-category="analytics">` in your theme template.

Always verify behavior in a fresh incognito/private browser window using the Network tab before declaring the site consent-compliant.

== Installation ==

1. Upload the `simple-vanilla-cookie-consent` folder to `/wp-content/plugins/`.
2. Activate the plugin in **Plugins → Installed Plugins**.
3. Go to **Settings → Cookie Consent** to configure.
4. Audit existing scripts and remove or convert non-essential ones.
5. Test in a private/incognito browser window.

== Frequently Asked Questions ==

= Will this automatically block Google Analytics? =
No. If Google Analytics is installed through another plugin, your theme, or GTM, it continues to load. Remove it from that source first, then add it through this plugin.

= Where is consent stored? =
In the visitor's browser `localStorage` only. Nothing is stored on your server.

= Can I customize the banner appearance? =
Yes — override the `.svcc-` CSS classes in your theme stylesheet.

= What happens when the consent version changes? =
When you increment the Consent Version in settings, the banner reappears for all visitors until they re-consent.

= Does this support Google Consent Mode v2? =
Not out of the box. You can implement GCM v2 signaling in the Analytics Scripts field or via the developer filter by calling `gtag('consent', 'default', {...})` and updating on consent change via the `svccConsentUpdated` event.

= Is this plugin multisite compatible? =
Each site in a multisite network maintains its own plugin settings. Uninstall cleanup supports multisite.

== Screenshots ==

1. Frontend consent banner — bottom position
2. Preferences panel with category toggles
3. Admin settings page
4. Script Scan results table

== Changelog ==

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 1.0.0 =
Initial release.
