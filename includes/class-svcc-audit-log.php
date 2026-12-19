<?php
/**
 * Consent audit log: a timestamped, server-side record of every consent
 * decision a visitor makes, kept so the site owner can produce proof of
 * consent if a CCPA/CPRA (or CIPA-adjacent wiretap) claim ever asks for it.
 *
 * Consent itself is still decided and enforced entirely in the browser via
 * localStorage (see class-svcc-public.php and svcc-public.js) — this class
 * does not participate in that. It only receives a one-way, fire-and-forget
 * copy of each decision from the frontend and stores it server-side, where
 * the visitor's own browser can't alter or erase it after the fact.
 *
 * @package SimpleVanillaCookieConsent
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class SVCC_Audit_Log
 */
class SVCC_Audit_Log {

	const TABLE     = 'svcc_consent_log';
	const CRON_HOOK = 'svcc_purge_audit_log';

	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( self::CRON_HOOK, array( $this, 'purge_old_records' ) );

		if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time(), 'daily', self::CRON_HOOK );
		}
	}

	/**
	 * Create (or upgrade) the consent log table. Called on plugin activation.
	 * A dedicated table — rather than an option — is used because this data
	 * grows unboundedly with traffic and needs to stay queryable/exportable
	 * without ever being capped or overwritten.
	 */
	public static function install_table() {
		global $wpdb;
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$table_name      = self::table_name();
		$charset_collate = $wpdb->get_charset_collate();

		$sql = "CREATE TABLE {$table_name} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			recorded_at DATETIME NOT NULL,
			consent_id VARCHAR(64) NOT NULL DEFAULT '',
			action VARCHAR(20) NOT NULL DEFAULT '',
			analytics TINYINT(1) NOT NULL DEFAULT 0,
			marketing TINYINT(1) NOT NULL DEFAULT 0,
			preferences TINYINT(1) NOT NULL DEFAULT 0,
			do_not_sell TINYINT(1) NOT NULL DEFAULT 0,
			consent_version VARCHAR(20) NOT NULL DEFAULT '',
			page_url VARCHAR(255) NOT NULL DEFAULT '',
			ip_value VARCHAR(64) NOT NULL DEFAULT '',
			ip_mode VARCHAR(10) NOT NULL DEFAULT 'none',
			user_agent VARCHAR(255) NOT NULL DEFAULT '',
			PRIMARY KEY  (id),
			KEY consent_id (consent_id),
			KEY recorded_at (recorded_at)
		) {$charset_collate};";

		dbDelta( $sql );
	}

	public static function drop_table() {
		global $wpdb;
		$wpdb->query( 'DROP TABLE IF EXISTS ' . self::table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL -- table name only, no user input.
	}

	public static function table_name() {
		global $wpdb;
		return $wpdb->prefix . self::TABLE;
	}

	// -------------------------------------------------------------------------
	// REST capture — one-way write endpoint the frontend posts to on every
	// accept/reject/save/opt-out action (see svcc-public.js: logToServer()).
	// -------------------------------------------------------------------------

	public function register_routes() {
		register_rest_route( 'svcc/v1', '/consent-log', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'handle_log_request' ),
			// Intentionally public: visitors recording their own consent choice
			// are never logged into wp-admin, so there's no WP user/nonce to
			// check. This endpoint only ever inserts a row — same trust model
			// as a public comment or contact form, not an elevated capability.
			'permission_callback' => '__return_true',
			'args'                => array(
				'consent_id'  => array( 'required' => true ),
				'action'      => array( 'required' => true ),
				'analytics'   => array( 'required' => false ),
				'marketing'   => array( 'required' => false ),
				'preferences' => array( 'required' => false ),
				'doNotSell'   => array( 'required' => false ),
				'version'     => array( 'required' => false ),
				'pageUrl'     => array( 'required' => false ),
			),
		) );
	}

	public function handle_log_request( WP_REST_Request $request ) {
		if ( ! get_option( 'svcc_audit_log_enabled', '1' ) ) {
			return new WP_REST_Response( array( 'logged' => false ), 200 );
		}

		$allowed_actions = array( 'accept_all', 'reject', 'save_preferences', 'opt_out_of_sale', 'update' );
		$action          = sanitize_key( (string) $request->get_param( 'action' ) );
		if ( ! in_array( $action, $allowed_actions, true ) ) {
			$action = 'update';
		}

		// Client-generated id (persisted alongside the consent record in
		// localStorage) ties every log row back to one visitor's ongoing
		// consent history without this plugin ever assigning or tracking an
		// identity of its own.
		$consent_id = (string) $request->get_param( 'consent_id' );
		$consent_id = substr( preg_replace( '/[^a-zA-Z0-9\-_.]/', '', $consent_id ), 0, 64 );
		if ( '' === $consent_id ) {
			return new WP_REST_Response( array( 'logged' => false, 'error' => 'invalid consent_id' ), 400 );
		}

		$ip_mode  = get_option( 'svcc_audit_log_ip_mode', 'hashed' );
		$ip_value = $this->prepare_ip( $this->get_client_ip(), $ip_mode );

		global $wpdb;
		$wpdb->insert(
			self::table_name(),
			array(
				'recorded_at'     => current_time( 'mysql', true ), // GMT — unambiguous regardless of site timezone, important for anything meant as legal evidence.
				'consent_id'      => $consent_id,
				'action'          => $action,
				'analytics'       => $request->get_param( 'analytics' ) ? 1 : 0,
				'marketing'       => $request->get_param( 'marketing' ) ? 1 : 0,
				'preferences'     => $request->get_param( 'preferences' ) ? 1 : 0,
				'do_not_sell'     => $request->get_param( 'doNotSell' ) ? 1 : 0,
				'consent_version' => sanitize_text_field( substr( (string) $request->get_param( 'version' ), 0, 20 ) ),
				'page_url'        => sanitize_text_field( substr( (string) $request->get_param( 'pageUrl' ), 0, 255 ) ),
				'ip_value'        => $ip_value,
				'ip_mode'         => $ip_mode,
				'user_agent'      => isset( $_SERVER['HTTP_USER_AGENT'] )
					? sanitize_text_field( substr( wp_unslash( $_SERVER['HTTP_USER_AGENT'] ), 0, 255 ) )
					: '',
			),
			array( '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s' )
		);

		return new WP_REST_Response( array( 'logged' => true ), 201 );
	}

	/**
	 * REMOTE_ADDR only — deliberately. X-Forwarded-For (and similar headers)
	 * are sent by the visitor's own request and can be forged to anything
	 * unless the host's proxy is known to overwrite them, which this plugin
	 * has no way to verify. Trusting it here would let a visitor put an
	 * arbitrary IP address into a record meant to serve as legal evidence.
	 * If the site sits behind a proxy/CDN, REMOTE_ADDR will show the proxy's
	 * address rather than the visitor's — that's the safer failure mode.
	 */
	private function get_client_ip() {
		return isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
	}

	private function prepare_ip( $ip, $mode ) {
		if ( empty( $ip ) || 'none' === $mode ) {
			return '';
		}
		if ( 'hashed' === $mode ) {
			// Salted with this site's own auth salt, so the stored value is
			// unique-per-visitor and stable for correlation, but not
			// reversible back to a real IP address without that salt.
			return hash_hmac( 'sha256', $ip, wp_salt( 'auth' ) );
		}
		return $ip; // 'full'
	}

	// -------------------------------------------------------------------------
	// Admin querying
	// -------------------------------------------------------------------------

	public function get_records( $per_page = 20, $paged = 1 ) {
		global $wpdb;
		$per_page = max( 1, (int) $per_page );
		$paged    = max( 1, (int) $paged );
		$offset   = ( $paged - 1 ) * $per_page;
		$table    = self::table_name();

		return $wpdb->get_results( $wpdb->prepare(
			"SELECT * FROM {$table} ORDER BY id DESC LIMIT %d OFFSET %d", // phpcs:ignore WordPress.DB.PreparedSQL -- table name only, no user input.
			$per_page,
			$offset
		), ARRAY_A );
	}

	public function count_records() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table_name() ); // phpcs:ignore WordPress.DB.PreparedSQL -- table name only, no user input.
	}

	/**
	 * Every row recorded for one visitor's consent history (all re-saves),
	 * oldest first — useful when a specific individual's full consent trail
	 * needs to be produced, e.g. in response to a legal request.
	 */
	public function get_records_for_consent_id( $consent_id ) {
		global $wpdb;
		return $wpdb->get_results( $wpdb->prepare(
			'SELECT * FROM ' . self::table_name() . ' WHERE consent_id = %s ORDER BY id ASC', // phpcs:ignore WordPress.DB.PreparedSQL -- table name only, no user input.
			$consent_id
		), ARRAY_A );
	}

	// -------------------------------------------------------------------------
	// Retention
	// -------------------------------------------------------------------------

	/**
	 * Daily cron: delete rows older than the configured retention window.
	 * A blank/zero setting (the default) keeps every record indefinitely,
	 * since there's no fixed CCPA/CPRA retention requirement and a longer
	 * trail is generally more useful as proof of consent, not less.
	 */
	public function purge_old_records() {
		$days = (int) get_option( 'svcc_audit_log_retention_days', 0 );
		if ( $days <= 0 ) {
			return;
		}
		global $wpdb;
		$cutoff = gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) );
		$wpdb->query( $wpdb->prepare(
			'DELETE FROM ' . self::table_name() . ' WHERE recorded_at < %s', // phpcs:ignore WordPress.DB.PreparedSQL -- table name only, no user input.
			$cutoff
		) );
	}

	// -------------------------------------------------------------------------
	// CSV export — the full, unfiltered log, meant to be handed to counsel
	// or a regulator as-is if proof of consent is ever needed.
	// -------------------------------------------------------------------------

	public function stream_csv() {
		global $wpdb;
		$rows = $wpdb->get_results( 'SELECT * FROM ' . self::table_name() . ' ORDER BY id ASC', ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL -- table name only, no user input.

		$filename = 'svcc-consent-log-' . gmdate( 'Y-m-d' ) . '.csv';
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$out = fopen( 'php://output', 'w' );
		fprintf( $out, chr( 0xEF ) . chr( 0xBB ) . chr( 0xBF ) ); // BOM

		fputcsv( $out, array( 'recorded_at_gmt', 'consent_id', 'action', 'analytics', 'marketing', 'preferences', 'do_not_sell', 'consent_version', 'page_url', 'ip_value', 'ip_mode', 'user_agent' ) );

		foreach ( $rows as $row ) {
			fputcsv( $out, array(
				$row['recorded_at'],
				$row['consent_id'],
				$row['action'],
				$row['analytics'],
				$row['marketing'],
				$row['preferences'],
				$row['do_not_sell'],
				$row['consent_version'],
				$row['page_url'],
				$row['ip_value'],
				$row['ip_mode'],
				$row['user_agent'],
			) );
		}

		fclose( $out );
		exit;
	}
}
