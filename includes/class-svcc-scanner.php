<?php
/**
 * Script scanner: fetches public pages and identifies scripts.
 *
 * @package SimpleVanillaCookieConsent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SVCC_Scanner
 */
class SVCC_Scanner {

	/**
	 * Known vendor patterns.
	 *
	 * Each entry maps a vendor key to:
	 *   'patterns'  => URL substrings or inline code patterns to match
	 *   'category'  => suggested consent category
	 *   'vendor'    => human-readable vendor name
	 *   'risk'      => review level
	 */
	private $vendors = array(

		// ---- Analytics / Tag Managers -------------------------------------------
		'google_tag_manager' => array(
			'patterns' => array( 'googletagmanager.com', 'gtm.js', '/gtm.js' ),
			'category' => 'analytics',
			'vendor'   => 'Google Tag Manager',
			'risk'     => 'likely non-essential',
		),
		'google_analytics_4' => array(
			'patterns' => array( 'gtag/js', 'gtag(' ),
			'category' => 'analytics',
			'vendor'   => 'Google Analytics 4 / gtag',
			'risk'     => 'likely non-essential',
		),
		'google_analytics_ua' => array(
			'patterns' => array( 'google-analytics.com/analytics.js', 'google-analytics.com/ga.js', "ga('create", "ga('send" ),
			'category' => 'analytics',
			'vendor'   => 'Google Analytics (Universal)',
			'risk'     => 'likely non-essential',
		),
		'dataLayer' => array(
			'patterns' => array( 'dataLayer' ),
			'category' => 'analytics',
			'vendor'   => 'Google Tag Manager dataLayer',
			'risk'     => 'likely non-essential',
		),
		'plausible' => array(
			'patterns' => array( 'plausible.io/js', 'cdn.plausible.io' ),
			'category' => 'analytics',
			'vendor'   => 'Plausible Analytics',
			'risk'     => 'needs review',
		),
		'fathom' => array(
			'patterns' => array( 'cdn.usefathom.com', 'usefathom.com/script.js' ),
			'category' => 'analytics',
			'vendor'   => 'Fathom Analytics',
			'risk'     => 'needs review',
		),
		'matomo' => array(
			'patterns' => array( 'matomo.js', 'piwik.js', '_paq.push' ),
			'category' => 'analytics',
			'vendor'   => 'Matomo',
			'risk'     => 'needs review',
		),
		'segment' => array(
			'patterns' => array( 'cdn.segment.com', 'segment.io', 'analytics.js', "analytics.identify(" ),
			'category' => 'analytics',
			'vendor'   => 'Segment',
			'risk'     => 'likely non-essential',
		),
		'mixpanel' => array(
			'patterns' => array( 'cdn.mxpnl.com', 'mixpanel.com/lib', 'mixpanel.init(' ),
			'category' => 'analytics',
			'vendor'   => 'Mixpanel',
			'risk'     => 'likely non-essential',
		),
		'amplitude' => array(
			'patterns' => array( 'cdn.amplitude.com', 'amplitude.getInstance' ),
			'category' => 'analytics',
			'vendor'   => 'Amplitude',
			'risk'     => 'likely non-essential',
		),

		// ---- Advertising / Marketing --------------------------------------------
		'facebook_pixel' => array(
			'patterns' => array( 'connect.facebook.net', 'fbevents.js', 'facebook.com/tr', 'fbq(' ),
			'category' => 'marketing',
			'vendor'   => 'Meta (Facebook) Pixel',
			'risk'     => 'likely non-essential',
		),
		'google_ads' => array(
			'patterns' => array( 'googleads.g.doubleclick.net', 'doubleclick.net', 'adsbygoogle.js', 'googlesyndication.com' ),
			'category' => 'marketing',
			'vendor'   => 'Google Ads / AdSense / DoubleClick',
			'risk'     => 'likely non-essential',
		),
		'bing_ads' => array(
			'patterns' => array( 'bat.bing.com', 'bat.bing' ),
			'category' => 'marketing',
			'vendor'   => 'Microsoft Advertising (Bing Ads)',
			'risk'     => 'likely non-essential',
		),
		'tiktok_pixel' => array(
			'patterns' => array( 'analytics.tiktok.com', 'tiktok.com/i18n/pixel', 'ttq.', 'ttq(' ),
			'category' => 'marketing',
			'vendor'   => 'TikTok Pixel',
			'risk'     => 'likely non-essential',
		),
		'linkedin_pixel' => array(
			'patterns' => array( 'snap.licdn.com', 'px.ads.linkedin.com', 'lintrk(' ),
			'category' => 'marketing',
			'vendor'   => 'LinkedIn Insight Tag',
			'risk'     => 'likely non-essential',
		),
		'pinterest' => array(
			'patterns' => array( 'pintrk(', 's.pinimg.com', 'pinterest.com/v3' ),
			'category' => 'marketing',
			'vendor'   => 'Pinterest Tag',
			'risk'     => 'likely non-essential',
		),
		'twitter_pixel' => array(
			'patterns' => array( 'static.ads-twitter.com', 'twq(' ),
			'category' => 'marketing',
			'vendor'   => 'X (Twitter) Pixel',
			'risk'     => 'likely non-essential',
		),
		'taboola' => array(
			'patterns' => array( 'cdn.taboola.com', '_tfa.push' ),
			'category' => 'marketing',
			'vendor'   => 'Taboola',
			'risk'     => 'likely non-essential',
		),
		'outbrain' => array(
			'patterns' => array( 'widgets.outbrain.com', 'outbrain.com' ),
			'category' => 'marketing',
			'vendor'   => 'Outbrain',
			'risk'     => 'likely non-essential',
		),
		'hubspot' => array(
			'patterns' => array( 'js.hs-scripts.com', 'js.hubspot.com', 'hs-scripts', 'hubspot' ),
			'category' => 'marketing',
			'vendor'   => 'HubSpot',
			'risk'     => 'likely non-essential',
		),

		// ---- Behavior / Session tools -------------------------------------------
		'hotjar' => array(
			'patterns' => array( 'hotjar.com', 'static.hotjar.com', '_hjSettings', 'hj(' ),
			'category' => 'analytics',
			'vendor'   => 'Hotjar',
			'risk'     => 'likely non-essential',
		),
		'clarity' => array(
			'patterns' => array( 'clarity.ms', "clarity('" ),
			'category' => 'analytics',
			'vendor'   => 'Microsoft Clarity',
			'risk'     => 'likely non-essential',
		),
		'fullstory' => array(
			'patterns' => array( 'fullstory.com', 'fs.js', "_fs_debug" ),
			'category' => 'analytics',
			'vendor'   => 'FullStory',
			'risk'     => 'likely non-essential',
		),
		'mouseflow' => array(
			'patterns' => array( 'mouseflow.com', 'mf.init(' ),
			'category' => 'analytics',
			'vendor'   => 'Mouseflow',
			'risk'     => 'likely non-essential',
		),
		'crazyegg' => array(
			'patterns' => array( 'crazyegg.com', 'dnn506yrbagrg.cloudfront.net' ),
			'category' => 'analytics',
			'vendor'   => 'Crazy Egg',
			'risk'     => 'likely non-essential',
		),
		'luckyorange' => array(
			'patterns' => array( 'luckyorange.com', 'lo.js', '__lo_cs_added' ),
			'category' => 'analytics',
			'vendor'   => 'Lucky Orange',
			'risk'     => 'likely non-essential',
		),

		// ---- Embeds / Media / Forms ---------------------------------------------
		'youtube' => array(
			'patterns' => array( 'youtube.com/iframe_api', 'youtube.com/embed', 'ytimg.com' ),
			'category' => 'preferences',
			'vendor'   => 'YouTube',
			'risk'     => 'needs review',
		),
		'vimeo' => array(
			'patterns' => array( 'player.vimeo.com', 'f.vimeocdn.com' ),
			'category' => 'preferences',
			'vendor'   => 'Vimeo',
			'risk'     => 'needs review',
		),
		'google_maps' => array(
			'patterns' => array( 'maps.googleapis.com', 'maps.gstatic.com' ),
			'category' => 'preferences',
			'vendor'   => 'Google Maps',
			'risk'     => 'needs review',
		),
		'recaptcha' => array(
			'patterns' => array( 'google.com/recaptcha', 'gstatic.com/recaptcha', 'recaptcha/api.js' ),
			'category' => 'necessary',
			'vendor'   => 'Google reCAPTCHA',
			'risk'     => 'likely site functionality',
		),
		'hcaptcha' => array(
			'patterns' => array( 'hcaptcha.com', 'js.hcaptcha.com' ),
			'category' => 'necessary',
			'vendor'   => 'hCaptcha',
			'risk'     => 'likely site functionality',
		),
		'calendly' => array(
			'patterns' => array( 'calendly.com', 'assets.calendly.com' ),
			'category' => 'preferences',
			'vendor'   => 'Calendly',
			'risk'     => 'needs review',
		),
		'typeform' => array(
			'patterns' => array( 'embed.typeform.com', 'typeform.com' ),
			'category' => 'preferences',
			'vendor'   => 'Typeform',
			'risk'     => 'needs review',
		),
		'jotform' => array(
			'patterns' => array( 'jotform.com', 'form.jotform.com' ),
			'category' => 'preferences',
			'vendor'   => 'JotForm',
			'risk'     => 'needs review',
		),

		// ---- Chat Widgets -------------------------------------------------------
		'intercom' => array(
			'patterns' => array( 'widget.intercom.io', 'intercomcdn.com', 'Intercom(' ),
			'category' => 'preferences',
			'vendor'   => 'Intercom',
			'risk'     => 'likely non-essential',
		),
		'drift' => array(
			'patterns' => array( 'js.driftt.com', 'drift.com' ),
			'category' => 'preferences',
			'vendor'   => 'Drift',
			'risk'     => 'likely non-essential',
		),
		'tawk' => array(
			'patterns' => array( 'embed.tawk.to', 'tawk.to' ),
			'category' => 'preferences',
			'vendor'   => 'Tawk.to',
			'risk'     => 'likely non-essential',
		),
		'zendesk' => array(
			'patterns' => array( 'ekr.zdassets.com', 'zdassets.com', 'zendesk.com' ),
			'category' => 'preferences',
			'vendor'   => 'Zendesk',
			'risk'     => 'likely non-essential',
		),
		'crisp' => array(
			'patterns' => array( 'client.crisp.chat', 'crisp.chat' ),
			'category' => 'preferences',
			'vendor'   => 'Crisp Chat',
			'risk'     => 'likely non-essential',
		),
	);

	/**
	 * Constructor.
	 *
	 * @param string $gateway_path Optional site-configured first-party path
	 *                             (e.g. a Google Tag Gateway / server-side
	 *                             tagging mount point such as "/metrics/"
	 *                             or "/gtm/"). When set, any script whose src
	 *                             contains this path is treated as the
	 *                             Google Tag Manager / gtag vendor even
	 *                             though it's served from the site's own
	 *                             domain — see 'google_tag_gateway' below.
	 */
	public function __construct( $gateway_path = '' ) {
		$gateway_path = trim( (string) $gateway_path );
		if ( '' !== $gateway_path ) {
			$this->vendors['google_tag_gateway'] = array(
				'patterns' => array( $gateway_path ),
				'category' => 'analytics',
				'vendor'   => 'Google Tag Gateway (first-party gtag/GTM)',
				'risk'     => 'likely non-essential',
			);
		}
	}

	/**
	 * Return vendor name and suggested category for a script src URL, or null.
	 *
	 * @param string $src
	 * @return array|null  { vendor, category } or null if unrecognised.
	 */
	public function get_vendor_for_src( $src ) {
		$key = $this->find_vendor( $src );
		if ( $key ) {
			return array(
				'vendor'   => $this->vendors[ $key ]['vendor'],
				'category' => $this->vendors[ $key ]['category'],
			);
		}
		return null;
	}

	/**
	 * Run a scan over the provided URLs.
	 *
	 * @param string[] $urls
	 * @return array
	 */
	public function scan( array $urls ) {
		$results = array();

		foreach ( $urls as $url ) {
			$page_results = $this->scan_url( $url );
			$results      = array_merge( $results, $page_results );
		}

		return $results;
	}

	/**
	 * Fetch one URL and parse its scripts.
	 *
	 * @param string $url
	 * @return array
	 */
	private function scan_url( $url ) {
		$url = esc_url_raw( $url );
		if ( empty( $url ) ) {
			return array();
		}

		$response = wp_remote_get( $url, array(
			'timeout'    => 8,
			'user-agent' => 'WordPress/' . get_bloginfo( 'version' ) . '; SVCC Script Scanner',
			'sslverify'  => true,
		) );

		if ( is_wp_error( $response ) || wp_remote_retrieve_response_code( $response ) !== 200 ) {
			return array( array(
				'page_url'           => $url,
				'script_url'         => '',
				'inline_preview'     => '',
				'source_type'        => 'error',
				'detected_vendor'    => '',
				'suggested_category' => 'unknown',
				'review_level'       => 'needs review',
				'current_status'     => 'unknown',
				'suggested_action'   => is_wp_error( $response )
					? 'URL unreachable: ' . $response->get_error_message()
					: 'URL returned HTTP ' . wp_remote_retrieve_response_code( $response ),
			) );
		}

		$html    = wp_remote_retrieve_body( $response );
		$scripts = $this->extract_scripts( $html );
		$items   = array();

		foreach ( $scripts as $script ) {
			$item = $this->classify_script( $script, $url );
			if ( null !== $item ) {
				$items[] = $item;
			}
		}

		return $items;
	}

	/**
	 * Extract all script elements from an HTML string.
	 *
	 * Tries DOMDocument first; falls back to regex.
	 *
	 * @param string $html
	 * @return array  Each item has: type ('external'|'inline'|'blocked'), src, content, blocked_category
	 */
	private function extract_scripts( $html ) {
		if ( class_exists( 'DOMDocument' ) ) {
			return $this->extract_with_dom( $html );
		}
		return $this->extract_with_regex( $html );
	}

	private function extract_with_dom( $html ) {
		$scripts = array();
		$doc     = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( mb_convert_encoding( $html, 'HTML-ENTITIES', 'UTF-8' ) );
		libxml_clear_errors();

		$nodes = $doc->getElementsByTagName( 'script' );
		foreach ( $nodes as $node ) {
			/** @var DOMElement $node */
			$src      = $node->getAttribute( 'src' );
			$type     = strtolower( $node->getAttribute( 'type' ) );
			$category = $node->getAttribute( 'data-svcc-category' );
			$data_src = $node->getAttribute( 'data-src' );
			$content  = trim( $node->textContent );

			if ( $type === 'text/plain' && $category ) {
				// Already manually blocked
				$scripts[] = array(
					'type'             => 'blocked',
					'src'              => $data_src ?: $src,
					'content'          => $content,
					'blocked_category' => $category,
				);
			} elseif ( $src ) {
				$scripts[] = array(
					'type'             => 'external',
					'src'              => $src,
					'content'          => '',
					'blocked_category' => '',
				);
			} else {
				$scripts[] = array(
					'type'             => 'inline',
					'src'              => '',
					'content'          => $content,
					'blocked_category' => '',
				);
			}
		}

		return $scripts;
	}

	private function extract_with_regex( $html ) {
		$scripts = array();
		// Match <script ...> ... </script>
		preg_match_all(
			'/<script([^>]*)>(.*?)<\/script>/is',
			$html,
			$matches,
			PREG_SET_ORDER
		);

		foreach ( $matches as $match ) {
			$attrs_raw = $match[1];
			$content   = trim( $match[2] );

			$src = '';
			if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']*)["\']/', $attrs_raw, $m ) ) {
				$src = $m[1];
			}
			$type = '';
			if ( preg_match( '/\btype\s*=\s*["\']([^"\']*)["\']/', $attrs_raw, $m ) ) {
				$type = strtolower( $m[1] );
			}
			$category = '';
			if ( preg_match( '/\bdata-svcc-category\s*=\s*["\']([^"\']*)["\']/', $attrs_raw, $m ) ) {
				$category = $m[1];
			}
			$data_src = '';
			if ( preg_match( '/\bdata-src\s*=\s*["\']([^"\']*)["\']/', $attrs_raw, $m ) ) {
				$data_src = $m[1];
			}

			if ( $type === 'text/plain' && $category ) {
				$scripts[] = array(
					'type'             => 'blocked',
					'src'              => $data_src ?: $src,
					'content'          => $content,
					'blocked_category' => $category,
				);
			} elseif ( $src ) {
				$scripts[] = array(
					'type'             => 'external',
					'src'              => $src,
					'content'          => '',
					'blocked_category' => '',
				);
			} elseif ( $content ) {
				$scripts[] = array(
					'type'             => 'inline',
					'src'              => '',
					'content'          => $content,
					'blocked_category' => '',
				);
			}
		}

		// Also capture self-closing external scripts: <script src="..." />
		preg_match_all( '/<script([^>]+)\/>/i', $html, $self_closing, PREG_SET_ORDER );
		foreach ( $self_closing as $match ) {
			$attrs_raw = $match[1];
			if ( preg_match( '/\bsrc\s*=\s*["\']([^"\']*)["\']/', $attrs_raw, $m ) ) {
				$scripts[] = array(
					'type'             => 'external',
					'src'              => $m[1],
					'content'          => '',
					'blocked_category' => '',
				);
			}
		}

		return $scripts;
	}

	/**
	 * Classify a single extracted script.
	 *
	 * Returns null for scripts this scan intentionally ignores — local
	 * WordPress core / theme / bundled-plugin asset files that are never
	 * tracking, analytics, or social scripts. The scan is scoped to
	 * third-party plugin scripts and embeds, analytics, ad pixels, chat
	 * widgets, session-replay tools, and inline scripts.
	 *
	 * @param array  $script
	 * @param string $page_url
	 * @return array|null
	 */
	private function classify_script( array $script, $page_url ) {
		$site_host  = wp_parse_url( home_url(), PHP_URL_HOST );
		$is_blocked = ( $script['type'] === 'blocked' );

		// Already manually consent-controlled
		if ( $is_blocked ) {
			return array(
				'page_url'           => $page_url,
				'script_url'         => $script['src'],
				'inline_preview'     => $script['content'] ? $this->inline_preview( $script['content'] ) : '',
				'source_type'        => 'manually blocked script',
				'detected_vendor'    => $this->detect_vendor( $script['src'] . ' ' . $script['content'] ),
				'suggested_category' => $script['blocked_category'],
				'review_level'       => 'already consent-controlled',
				'current_status'     => 'manually blocked',
				'suggested_action'   => 'No action needed — already consent-controlled via data-svcc-category.',
			);
		}

		// Determine if local WordPress asset
		$src_to_check  = $script['src'];
		$text_to_check = $src_to_check . ' ' . $script['content'];
		$is_local      = false;

		if ( $src_to_check ) {
			$src_host = wp_parse_url( $src_to_check, PHP_URL_HOST );
			// Relative URLs or same-host URLs are local
			if ( ! $src_host || $src_host === $site_host ) {
				$is_local = true;
			}
			// WordPress core paths
			if ( strpos( $src_to_check, '/wp-includes/' ) !== false || strpos( $src_to_check, '/wp-content/' ) !== false ) {
				$is_local = true;
			}
		} elseif ( $script['type'] === 'inline' ) {
			// Inline scripts from WP core / blocks
			if ( preg_match( '/wpEmojiSettings|wp_settings_data|Block_bindings|block-editor|wc_|woocommerce/i', $script['content'] ) ) {
				$is_local = true;
			}
		}

		// Match against vendor patterns
		$detected_vendor    = '';
		$suggested_category = 'unknown';
		$risk_level         = 'needs review';
		$matched_vendor_key = $this->find_vendor( $text_to_check );

		if ( $matched_vendor_key ) {
			$vendor             = $this->vendors[ $matched_vendor_key ];
			$detected_vendor    = $vendor['vendor'];
			$suggested_category = $vendor['category'];
			$risk_level         = $vendor['risk'];
		} elseif ( $is_local ) {
			// Local WordPress core / theme / bundled-plugin asset with no
			// recognised tracking pattern — out of scope for this scan.
			return null;
		} elseif ( 'inline' === $script['type'] && ! $this->has_tracking_signal( $script['content'] ) ) {
			// Generic inline JS/jQuery (menu toggles, sliders, form UI, etc.)
			// with no external request, cookie, or storage access — nothing
			// here to gate behind consent.
			return null;
		}

		// A matched vendor pattern (e.g. the configured Tag Gateway path)
		// always wins over the same-host heuristic — a first-party-served
		// Google tag is still a Google tag, not a local WP asset.
		$is_local_asset = $is_local && ! $matched_vendor_key;

		// Source type
		if ( $is_local_asset && $script['type'] === 'external' ) {
			$source_type = 'local WordPress asset';
		} elseif ( $script['type'] === 'external' ) {
			$source_type = 'external script';
		} else {
			$source_type = 'inline script';
		}

		// Status and action
		$current_status   = 'loads immediately';
		$suggested_action = $this->suggest_action( $risk_level, $is_local_asset, $source_type );

		return array(
			'page_url'           => $page_url,
			'script_url'         => $script['src'],
			'inline_preview'     => $script['content'] ? $this->inline_preview( $script['content'] ) : '',
			'source_type'        => $source_type,
			'detected_vendor'    => $detected_vendor ?: ( $is_local ? 'WordPress / Theme / Plugin' : '—' ),
			'suggested_category' => $suggested_category,
			'review_level'       => $risk_level,
			'current_status'     => $current_status,
			'suggested_action'   => $suggested_action,
		);
	}

	/**
	 * Find the first matching vendor key for a text fragment.
	 *
	 * @param string $text
	 * @return string|null
	 */
	private function find_vendor( $text ) {
		foreach ( $this->vendors as $key => $vendor ) {
			foreach ( $vendor['patterns'] as $pattern ) {
				if ( stripos( $text, $pattern ) !== false ) {
					return $key;
				}
			}
		}
		return null;
	}

	/**
	 * Heuristic check for whether an inline script that matched no known
	 * vendor still looks worth a human's attention — i.e. it talks to a
	 * URL, or reads/writes cookies or browser storage. Plain DOM/UI code
	 * (toggles, tabs, sliders, form validation) does neither and is safe
	 * to leave out of scan results entirely.
	 *
	 * @param string $content
	 * @return bool
	 */
	private function has_tracking_signal( $content ) {
		return (bool) preg_match(
			'/https?:\/\/|document\.cookie|localStorage\.|sessionStorage\.|XMLHttpRequest|fetch\s*\(|sendBeacon/i',
			$content
		);
	}

	/**
	 * Return a safe, shortened preview of inline script content.
	 *
	 * @param string $content
	 * @return string
	 */
	private function inline_preview( $content ) {
		// Collapse whitespace
		$preview = preg_replace( '/\s+/', ' ', $content );
		$preview = trim( $preview );
		if ( strlen( $preview ) > 160 ) {
			$preview = substr( $preview, 0, 157 ) . '...';
		}
		return $preview;
	}

	/**
	 * Detect vendor name from raw text (for blocked scripts).
	 *
	 * @param string $text
	 * @return string
	 */
	private function detect_vendor( $text ) {
		$key = $this->find_vendor( $text );
		if ( $key ) {
			return $this->vendors[ $key ]['vendor'];
		}
		return '—';
	}

	/**
	 * Compose a suggested action string.
	 *
	 * @param string $risk_level
	 * @param bool   $is_local
	 * @param string $source_type
	 * @return string
	 */
	private function suggest_action( $risk_level, $is_local, $source_type ) {
		if ( $is_local || $risk_level === 'likely site functionality' ) {
			return 'Keep — likely required for site functionality. Verify manually if unsure.';
		}
		if ( $risk_level === 'likely non-essential' ) {
			if ( $source_type === 'external script' ) {
				return 'Remove from current location and add through this plugin\'s consent-controlled script fields, OR convert to type="text/plain" with data-svcc-category.';
			}
			return 'Review and convert to type="text/plain" with data-svcc-category, or remove from current source and paste into this plugin\'s script field.';
		}
		if ( $risk_level === 'needs review' ) {
			return 'Review manually — determine whether consent is required, then convert or keep as necessary.';
		}
		return 'Review manually.';
	}
}
