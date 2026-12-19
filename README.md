# Simple Vanilla Cookie Consent

A lightweight, dependency-free WordPress cookie consent plugin. No React, no npm, no jQuery, no external libraries. Just clean vanilla PHP and JavaScript.

**Live demo:** [cntran.github.io/simple-vanilla-cookie-consent/demo/](https://cntran.github.io/simple-vanilla-cookie-consent/demo/) runs the plugin's real banner, CSS and JavaScript on a static page.

> **Legal Disclaimer:** This plugin does not provide legal advice. The site owner is solely responsible for determining which scripts require consent under applicable law (GDPR, CCPA/CPRA, CIPA, ePrivacy Directive, and any other regulations). This plugin cannot guarantee legal compliance by itself. Consult qualified legal counsel to determine your obligations.

---

## What This Plugin Does

- Displays a consent banner with **Accept All**, **Reject Non-Essential**, and **Customize** options.
- Stores consent preferences in `localStorage` (first-party, no server data).
- Loads analytics, marketing, and preferences scripts **only after the matching consent category is granted**.
- Provides an admin UI to paste script snippets per consent category.
- Provides a PHP filter (`svcc_registered_scripts`) for developers to register scripts.
- Activates manually blocked scripts (`type="text/plain" data-svcc-category="..."`) after consent.
- Provides a shortcode and JS function to reopen the preferences panel.
- Includes an admin **Script Scan** tool to identify scripts already loading on public pages.

## What This Plugin Does NOT Do

- **Does not automatically block all existing third-party scripts.** Scripts already injected by your theme, analytics plugins, tag managers, page builders, or header/footer plugins will continue to load unless you remove or convert them.
- Does not guarantee legal compliance.
- Does not geo-target consent requirements.
- Does not manage cookies server-side.
- Does not delete third-party cookies already set.
- Does not make external API calls.
- Does not track visitors or send data anywhere.
- Does not require a build process, Composer, npm, or any external framework.

---

## Important: This Plugin Does Not Automatically Block Existing Scripts

**Read this section carefully before assuming your site is consent-compliant.**

Tracking scripts may already be loading on your site from multiple sources:

- Your theme's `header.php` or Customizer fields
- Analytics plugins (Site Kit, MonsterInsights, Analytify, etc.)
- SEO plugins (Yoast, RankMath) with tracking features
- Page builders (Elementor, Divi, Beaver Builder) with embedded widgets
- Header/footer injection plugins (Insert Headers and Footers, WPCode, etc.)
- Tag managers (Google Tag Manager itself may be injecting tags without consent)
- Embed blocks (YouTube, Google Maps, Calendly, etc.)
- WooCommerce conversion tracking

This plugin **cannot intercept** those scripts. Attempting to do so automatically is brittle, breaks themes, creates false confidence, and can cause unreliable behavior.

### To bring a script under consent control, you have three options:

**Option A — Remove and re-add through this plugin**
Remove the tracking script from its current location (theme setting, plugin option, header injection plugin), then paste it into the appropriate script field on the Settings > Cookie Consent page.

**Option B — Register via the developer API**
Use the `svcc_registered_scripts` filter in your theme's `functions.php` or a custom plugin.

**Option C — Convert in-place to a blocked script**
Change the existing `<script>` tag in your template to `type="text/plain"` and add `data-svcc-category`. This plugin's JS will activate it after consent.

### Testing checklist before going live

1. Open your site in a fresh incognito/private browser window.
2. Open DevTools → Network tab.
3. Filter by JS, Fetch/XHR, and Other tabs.
4. **Do not click anything on the banner yet.**
5. Confirm that no requests to Google Analytics, GTM, Meta Pixel, Hotjar, advertising domains, or other non-essential third parties fire on page load.
6. Accept all cookies, then verify that analytics/marketing scripts load.
7. Reject cookies, reload, and verify non-essential scripts do not load.

---

## Installation

1. Upload the `simple-vanilla-cookie-consent` folder to `/wp-content/plugins/`.
2. Activate the plugin in **Plugins → Installed Plugins**.
3. Go to **Settings → Cookie Consent** to configure.
4. Audit your site for existing tracking scripts and remove or convert them (see above).
5. Test in a private browser window.

---

## Settings

**Settings → Cookie Consent**

| Setting | Description |
|---|---|
| Enable Banner | Show or hide the consent banner globally. |
| Banner Message | The text shown in the banner. |
| Privacy Policy URL | Link to your privacy policy. Defaults to the WordPress Privacy Policy page if set. |
| Consent Version | Increment this to force all visitors to re-consent (e.g., after a policy change). |
| Banner Position | Bottom (full width), Bottom Left, or Bottom Right. |
| Button Labels | Customize all four button labels. |
| Analytics Scripts | Paste analytics script snippets here (e.g., Google Analytics). |
| Marketing Scripts | Paste marketing/advertising script snippets (e.g., Meta Pixel). |
| Preferences Scripts | Paste personalization/preference scripts (e.g., chat widgets). |
| Reset on Uninstall | When checked, all plugin data is removed on uninstall. |

---

## How Consent Categories Work

| Category | Default | Notes |
|---|---|---|
| **Necessary** | Always ON | Cannot be disabled by the user. For essential site functionality. |
| **Analytics** | OFF | Requires consent. Loads only after granted. |
| **Marketing** | OFF | Requires consent. Loads only after granted. |
| **Preferences** | OFF | Requires consent. Loads only after granted. |

Consent is stored in `localStorage` under the key `svcc_consent` as JSON:

```json
{
  "necessary": true,
  "analytics": true,
  "marketing": false,
  "preferences": true,
  "timestamp": 1720000000000,
  "version": "1"
}
```

When the **Consent Version** in settings changes, the banner reappears and visitors are asked to re-consent.

---

## Adding Google Analytics (GA4)

### Method A: Admin script field (recommended for most users)

1. Remove Google Analytics from wherever it currently loads (plugin, theme, GTM).
2. Go to **Settings → Cookie Consent → Analytics Scripts**.
3. Paste your GA4 snippet:

```html
<script async src="https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX"></script>
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-XXXXXXXXXX');
</script>
```

4. Save. GA4 will now load only after Analytics consent is granted.

### Method B: Developer filter

```php
add_filter( 'svcc_registered_scripts', function( $scripts ) {
    $scripts[] = array(
        'category' => 'analytics',
        'handle'   => 'ga4',
        'src'      => 'https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX',
        'inline'   => 'window.dataLayer=window.dataLayer||[];function gtag(){dataLayer.push(arguments);}gtag("js",new Date());gtag("config","G-XXXXXXXXXX");',
    );
    return $scripts;
} );
```

### Method C: Manually blocked script in theme template

```html
<script type="text/plain" data-svcc-category="analytics"
        async data-src="https://www.googletagmanager.com/gtag/js?id=G-XXXXXXXXXX"></script>
<script type="text/plain" data-svcc-category="analytics">
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-XXXXXXXXXX');
</script>
```

---

## Adding Meta (Facebook) Pixel

### Method A: Admin script field

1. Remove the pixel from wherever it currently loads.
2. Go to **Settings → Cookie Consent → Marketing Scripts**.
3. Paste your Meta Pixel base code:

```html
<script>
  !function(f,b,e,v,n,t,s)
  {if(f.fbq)return;n=f.fbq=function(){n.callMethod?
  n.callMethod.apply(n,arguments):n.queue.push(arguments)};
  if(!f._fbq)f._fbq=n;n.push=n;n.loaded=!0;n.version='2.0';
  n.queue=[];t=b.createElement(e);t.async=!0;
  t.src=v;s=b.getElementsByTagName(e)[0];
  s.parentNode.insertBefore(t,s)}(window, document,'script',
  'https://connect.facebook.net/en_US/fbevents.js');
  fbq('init', 'YOUR_PIXEL_ID');
  fbq('track', 'PageView');
</script>
```

4. Save. The pixel loads only after Marketing consent is granted.

---

## Using Manually Blocked Scripts

If you cannot or do not want to move a script to the plugin's settings fields, you can convert existing `<script>` tags in your theme templates to consent-controlled scripts:

**Before:**
```html
<script src="https://www.googletagmanager.com/gtag/js?id=G-XXXXXXX" async></script>
```

**After:**
```html
<script type="text/plain" data-svcc-category="analytics"
        data-src="https://www.googletagmanager.com/gtag/js?id=G-XXXXXXX" async></script>
```

For inline scripts:

**Before:**
```html
<script>
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-XXXXXXX');
</script>
```

**After:**
```html
<script type="text/plain" data-svcc-category="analytics">
  window.dataLayer = window.dataLayer || [];
  function gtag(){dataLayer.push(arguments);}
  gtag('js', new Date());
  gtag('config', 'G-XXXXXXX');
</script>
```

The plugin's JS will find these `type="text/plain"` scripts and activate them after the visitor grants the matching consent category.

---

## Developer API

Register consent-controlled scripts from your `functions.php` or a custom plugin using the `svcc_registered_scripts` filter:

```php
add_filter( 'svcc_registered_scripts', function( $scripts ) {
    $scripts[] = array(
        'category' => 'analytics',        // Required: analytics | marketing | preferences
        'handle'   => 'my-analytics',     // Required: unique string for dedup
        'src'      => 'https://example.com/analytics.js',  // Optional: external script URL
        'inline'   => 'window.myInit && window.myInit();', // Optional: inline JS to run after src loads
    );
    return $scripts;
} );
```

**Notes:**
- Since PHP cannot read `localStorage`, registered scripts are passed to the frontend via an inline JS config object and loaded by the browser after consent is read.
- If both `src` and `inline` are provided, `inline` runs after the external script loads.
- The `handle` must be unique — duplicate handles are silently skipped.
- Necessary scripts should not be registered through this filter; enqueue them normally with `wp_enqueue_script()`.

**Listening for consent changes:**

```js
window.addEventListener( 'svccConsentUpdated', function( event ) {
    var consent = event.detail;
    // consent = { necessary, analytics, marketing, preferences, timestamp, version }
} );
```

---

## Cookie Preferences Shortcode

Add a "Cookie Preferences" button anywhere on your site:

```
[svcc_cookie_preferences]
```

With custom label:

```
[svcc_cookie_preferences text="Manage Cookies"]
```

This renders a button that opens the preferences panel so visitors can update their consent choices.

You can also trigger the panel from JavaScript:

```js
window.SVCC.openPreferences();
```

---

## Script Scan and Report

**Settings → Script Scan**

The Script Scan tool fetches selected public pages and inspects their HTML for `<script>` tags. It classifies each script and suggests actions.

### What it detects

- External `<script src="...">` tags
- Inline `<script>` blocks
- Scripts already converted to `type="text/plain"` (already consent-controlled)
- Known vendors: Google Analytics, GTM, Meta Pixel, Hotjar, Clarity, LinkedIn, TikTok, Pinterest, HubSpot, Intercom, Drift, YouTube, Google Maps, and many more

### What it does NOT detect

- Cookies set by PHP or server-side code
- Scripts injected by tag managers at runtime (only the GTM loader script is visible, not what GTM fires)
- Scripts inside iframes
- Image pixel trackers (e.g., `<img src="...fbtr...">`)
- Network requests from third-party scripts that load additional resources
- Scripts on password-protected or logged-in-only pages

### How to use it

1. Go to **Settings → Script Scan**.
2. Select pages to scan (homepage, privacy policy, recent posts) and/or enter additional URLs.
3. Click **Run Scan**.
4. Review the results table.
5. For scripts marked **"loads immediately"** with a risk level of **"likely non-essential"**: remove from current source and re-add through this plugin, or convert to `type="text/plain"`.
6. Use **Export CSV** to share the report or work through it systematically.
7. Use **Clear Results** to remove stored scan data.

### What the scan cannot guarantee

The scan is a helper tool, not a compliance audit. Scripts found as "loads immediately" may need to be removed, converted, or routed through the plugin. Some tracking may occur through iframes, image pixels, tag managers, plugins, or server-side systems that this scan cannot detect. Always verify with your browser's Network tab.

---

## Consent Change Behavior

When a visitor **grants** consent:
- The plugin loads newly approved scripts immediately.
- Scripts already loaded (from a previous session) are not duplicated.

When a visitor **withdraws** consent:
- The plugin stops loading future non-essential scripts after the page reloads.
- **Third-party cookies already set are not automatically deleted.** Most require vendor-specific deletion logic (e.g., calling `gtag('consent', 'update', {...})` for Google). Implement this in your theme's JS if required by law.
- A `svccConsentUpdated` event is dispatched so you can react programmatically.

---

## Limitations

- This plugin manages consent **in the browser**. It cannot prevent server-side tracking, HTTP log analysis, or backend analytics.
- `localStorage` is domain-scoped. Subdomains on different origins each maintain separate consent records.
- The plugin does not implement Google Consent Mode v2 or IAB TCF by default. If you require these, additional configuration is needed.
- Scripts loaded before this plugin's JS runs (e.g., very fast page loads on slow connections) may execute before consent is checked if placed earlier in the `<head>`. This plugin loads its JS in the footer with `defer`-like placement.

---

## FAQ

**Will this plugin automatically block Google Analytics?**
No. If Google Analytics is currently installed through a plugin, the theme, or GTM, it will continue to load. You must remove it from that source and re-add it through this plugin.

**Does this plugin make my site GDPR compliant?**
No. Compliance depends on many factors beyond a consent banner: lawful basis for processing, data subject rights, vendor DPAs, and more. Consult legal counsel.

**Where is consent data stored?**
In the visitor's browser `localStorage` only. No consent data is stored on your server or transmitted anywhere.

**What happens if a visitor clears their browser data?**
The consent record is lost and the banner reappears on their next visit.

**Can I customize the banner appearance?**
Yes. Override the `.svcc-` CSS classes in your theme stylesheet. All class names are prefixed with `svcc-` to avoid conflicts.

---

## License

GPL-2.0-or-later. See https://www.gnu.org/licenses/gpl-2.0.html
