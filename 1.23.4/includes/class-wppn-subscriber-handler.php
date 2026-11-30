<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPPN_Subscriber_Handler {

	public function __construct() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes() {
		register_rest_route( 'wppn/v1', '/subscribe', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'subscribe' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'endpoint' => array( 'required' => true ),
				'keys'     => array( 'required' => true ),
			),
		) );

		register_rest_route( 'wppn/v1', '/unsubscribe', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'unsubscribe' ),
			'permission_callback' => '__return_true',
			'args'                => array(
				'endpoint' => array( 'required' => true ),
			),
		) );
	}

	public static function classify_ua( $ua ) {
		$parsed = WPPN_Admin_Page::parse_ua( $ua );

		$device = strtolower( (string) $parsed['device'] );
		if ( ! in_array( $device, array( 'mobile', 'tablet', 'desktop' ), true ) ) {
			$device = 'unknown';
		}

		$family  = strtolower( trim( preg_replace( '/\s*[0-9]+$/', '', (string) $parsed['browser'] ) ) );
		$map     = array(
			'chrome'           => 'chrome',
			'edge'             => 'edge',
			'firefox'          => 'firefox',
			'safari'           => 'safari',
			'opera'            => 'opera',
			'samsung internet' => 'samsung',
		);
		$browser = isset( $map[ $family ] ) ? $map[ $family ] : 'other';

		return array( 'device' => $device, 'browser' => $browser );
	}

	/**
	 * Shared insert/update, used by both the REST subscribe endpoint and
	 * the admin-side CSV importer so the two stay in sync.
	 */
	public static function upsert_subscriber( $endpoint, $p256dh, $auth, $user_agent = '', $created_at = null, $ip_address = '', $page_url = '', $country = '', $tz_offset = null, $from_live_subscribe = false ) {
		global $wpdb;

		$ip_address = '';
		$country    = WPPN_Countries::is_code( $country ) ? strtoupper( $country ) : '';

		$user_agent = self::clip_user_agent( (string) $user_agent );
		$page_url   = function_exists( 'mb_substr' ) ? mb_substr( (string) $page_url, 0, 500 ) : substr( (string) $page_url, 0, 500 );
		if ( strlen( $endpoint ) > 2000 ) {
			return false;
		}

		$table = $wpdb->prefix . 'wppn_subscribers';
		$hash  = hash( 'sha256', $endpoint );
		$class = self::classify_ua( $user_agent );

		$existing_id = 0;
		if ( $from_live_subscribe ) {
			$existing_id = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE endpoint_hash = %s LIMIT 1", $hash ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		}

		$tz_val = null;
		if ( null !== $tz_offset && is_numeric( $tz_offset ) ) {
			$tz_int = (int) $tz_offset;
			if ( $tz_int >= -720 && $tz_int <= 840 ) {
				$tz_val = $tz_int;
			}
		}

		if ( null !== $tz_val ) {
			$res = $wpdb->query( $wpdb->prepare(
				"INSERT INTO {$table} (endpoint, p256dh, auth, endpoint_hash, user_agent, ip_address, page_url, country, device, browser, tz_offset, created_at)
				 VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %d, %s)
				 ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth),
				 device = IF(device = '', VALUES(device), device),
				 browser = IF(browser = '', VALUES(browser), browser),
				 country = IF(VALUES(country) = '', country, VALUES(country)),
				 page_url = IF(VALUES(page_url) = '', page_url, VALUES(page_url)),
				 tz_offset = VALUES(tz_offset)",
				$endpoint,
				$p256dh,
				$auth,
				$hash,
				$user_agent,
				$ip_address,
				$page_url,
				$country,
				$class['device'],
				$class['browser'],
				$tz_val,
				$created_at ? $created_at : current_time( 'mysql' )
			) );
		} else {
			$res = $wpdb->query( $wpdb->prepare(
				"INSERT INTO {$table} (endpoint, p256dh, auth, endpoint_hash, user_agent, ip_address, page_url, country, device, browser, created_at)
				 VALUES (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
				 ON DUPLICATE KEY UPDATE p256dh = VALUES(p256dh), auth = VALUES(auth),
				 device = IF(device = '', VALUES(device), device),
				 browser = IF(browser = '', VALUES(browser), browser),
				 country = IF(VALUES(country) = '', country, VALUES(country)),
				 page_url = IF(VALUES(page_url) = '', page_url, VALUES(page_url))",
				$endpoint,
				$p256dh,
				$auth,
				$hash,
				$user_agent,
				$ip_address,
				$page_url,
				$country,
				$class['device'],
				$class['browser'],
				$created_at ? $created_at : current_time( 'mysql' )
			) );
		}

		return $res;
	}

	public static function is_valid_key( $value, $bytes ) {
		if ( ! is_string( $value ) || ! preg_match( '/^[A-Za-z0-9_-]+={0,2}$/', $value ) ) {
			return false;
		}
		$b64 = strtr( rtrim( $value, '=' ), '-_', '+/' );
		$b64 .= str_repeat( '=', ( 4 - strlen( $b64 ) % 4 ) % 4 );
		$raw = base64_decode( $b64, true );
		return false !== $raw && strlen( $raw ) === $bytes;
	}

	private static function clip_user_agent( $ua ) {
		return function_exists( 'mb_substr' ) ? mb_substr( $ua, 0, 255 ) : substr( $ua, 0, 255 );
	}

	private function clean_page_url( $url ) {
		$url = esc_url_raw( trim( $url ), array( 'http', 'https' ) );
		if ( ! $url ) {
			return '';
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $url, 0, 500 ) : substr( $url, 0, 500 );
	}

	public function subscribe( WP_REST_Request $request ) {
		nocache_headers();

		$rate_limit_error = $this->check_rate_limit( $request );
		if ( is_wp_error( $rate_limit_error ) ) {
			return $rate_limit_error;
		}

		$endpoint_in = $request->get_param( 'endpoint' );
		$keys        = $request->get_param( 'keys' );

		if ( ! is_string( $endpoint_in ) || strlen( $endpoint_in ) > 2000 || ! is_array( $keys )
			|| empty( $keys['p256dh'] ) || empty( $keys['auth'] ) || ! is_string( $keys['p256dh'] ) || ! is_string( $keys['auth'] )
			|| strlen( $keys['p256dh'] ) > 255 || strlen( $keys['auth'] ) > 255 ) {
			return new WP_Error( 'wppn_bad_request', 'Missing or invalid subscription details.', array( 'status' => 400 ) );
		}
		if ( ! self::is_valid_key( $keys['p256dh'], 65 ) || ! self::is_valid_key( $keys['auth'], 16 ) ) {
			return new WP_Error( 'wppn_bad_request', 'Missing or invalid subscription details.', array( 'status' => 400 ) );
		}
		$endpoint = esc_url_raw( $endpoint_in, array( 'https' ) );
		if ( '' === $endpoint ) {
			return new WP_Error( 'wppn_bad_request', 'Missing or invalid subscription details.', array( 'status' => 400 ) );
		}

		if ( ! WPPN_WebPush::is_allowed_endpoint( $endpoint ) ) {
			return new WP_Error( 'wppn_bad_endpoint', 'That subscription endpoint is not a recognized push service.', array( 'status' => 400 ) );
		}

		$country = '1' === get_option( 'wppn_detect_country', '1' ) ? self::detect_country( $this->get_client_ip() ) : '';

		$page_url = '';
		$method   = get_option( 'wppn_capture_url_method', 'off' );
		if ( 'js' === $method ) {
			$posted = $request->get_param( 'pageUrl' );
			if ( is_string( $posted ) ) {
				$page_url = $posted;
			}
		} elseif ( 'referer' === $method ) {
			$page_url = (string) $request->get_header( 'referer' );
		}
		$page_url = $page_url ? $this->clean_page_url( $page_url ) : '';

		$tz_offset = $request->get_param( 'tzOffset' );

		self::upsert_subscriber(
			$endpoint,
			sanitize_text_field( $keys['p256dh'] ),
			sanitize_text_field( $keys['auth'] ),
			self::clip_user_agent( sanitize_text_field( (string) $request->get_header( 'user-agent' ) ) ),
			null,
			'',
			$page_url,
			$country,
			$tz_offset,
			true
		);

		// Topics ticked in popup design 20. Only values from the admin's own list are kept.
		$interests_in = $request->get_param( 'interests' );
		if ( is_array( $interests_in ) && $interests_in && function_exists( 'wppn_interest_options' ) ) {
			$allowed = wppn_interest_options();
			$picked  = array();
			foreach ( array_slice( $interests_in, 0, 20 ) as $slug ) {
				$slug = is_string( $slug ) ? sanitize_title( $slug ) : '';
				if ( '' !== $slug && isset( $allowed[ $slug ] ) ) {
					$picked[] = $slug;
				}
			}
			$picked = array_slice( array_values( array_unique( $picked ) ), 0, 8 );
			if ( $picked ) {
				global $wpdb;
				$wpdb->update( $wpdb->prefix . 'wppn_subscribers', array( 'interests' => implode( ',', $picked ) ), array( 'endpoint_hash' => hash( 'sha256', $endpoint ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
		}

		return rest_ensure_response( array( 'status' => 'subscribed' ) );
	}

	private function check_rate_limit( WP_REST_Request $request ) {
		$ip = $this->get_client_ip();
		if ( ! $ip ) {
			return true;
		}

		$key          = 'wppn_rl_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 32 );
		$window_secs  = (int) apply_filters( 'wppn_rate_limit_window_seconds', 600 );
		$max_requests = (int) apply_filters( 'wppn_rate_limit_max_requests', 20 );

		$count = (int) get_transient( $key );
		if ( $count >= $max_requests ) {
			return new WP_Error(
				'wppn_rate_limited',
				'Too many subscription attempts from this network. Please try again later.',
				array( 'status' => 429 )
			);
		}

		set_transient( $key, $count + 1, $window_secs );

		return true;
	}

	public static function detect_country( $ip ) {
		foreach ( array( 'HTTP_CF_IPCOUNTRY', 'HTTP_CLOUDFRONT_VIEWER_COUNTRY', 'HTTP_X_VERCEL_IP_COUNTRY', 'HTTP_X_APPENGINE_COUNTRY', 'HTTP_X_COUNTRY_CODE', 'HTTP_GEOIP_COUNTRY_CODE', 'GEOIP_COUNTRY_CODE' ) as $key ) {
			if ( ! empty( $_SERVER[ $key ] ) ) {
				$code = sanitize_text_field( wp_unslash( $_SERVER[ $key ] ) );
				if ( WPPN_Countries::is_code( $code ) ) {
					return strtoupper( $code );
				}
			}
		}
		if ( '' === $ip ) {
			return '';
		}
		if ( '1' !== get_option( 'wppn_country_lookup', '0' ) ) {
			return '';
		}
		$found = self::lookup_country( $ip );
		return null === $found ? '' : $found;
	}

	public static function lookup_country( $ip ) {
		if ( ! filter_var( $ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE ) ) {
			return '';
		}
		if ( ! apply_filters( 'wppn_country_lookup_enabled', true ) ) {
			return null;
		}
		$cache_key = 'wppn_cc_' . substr( hash_hmac( 'sha256', $ip, wp_salt( 'nonce' ) ), 0, 32 );
		$cached    = get_transient( $cache_key );
		if ( false !== $cached ) {
			return (string) $cached;
		}

		$url      = apply_filters( 'wppn_country_lookup_url', 'https://ipwho.is/' . rawurlencode( $ip ) . '?fields=success,country_code', $ip );
		$response = wp_safe_remote_get( $url, array( 'timeout' => 3, 'redirection' => 0, 'user-agent' => 'Push Notify' ) );
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$data = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $data ) ) {
			return null;
		}
		$code = ( ! empty( $data['success'] ) && ! empty( $data['country_code'] ) && WPPN_Countries::is_code( (string) $data['country_code'] ) ) ? strtoupper( $data['country_code'] ) : '';
		set_transient( $cache_key, $code, 12 * HOUR_IN_SECONDS );
		return $code;
	}

	public static function backfill_countries() {
		global $wpdb;
		$table = $wpdb->prefix . 'wppn_subscribers';
		$rows  = $wpdb->get_results( "SELECT id, ip_address FROM {$table} WHERE ip_address <> '' ORDER BY id ASC LIMIT 20" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $rows ) {
			return;
		}
		$detect = '1' === get_option( 'wppn_country_lookup', '0' );
		foreach ( $rows as $row ) {
			$code = '';
			if ( $detect ) {
				$code = self::lookup_country( $row->ip_address );
				if ( null === $code ) {
					wp_schedule_single_event( time() + HOUR_IN_SECONDS, 'wppn_backfill_countries' );
					return;
				}
			}
			$data = array( 'ip_address' => '' );
			if ( '' !== $code ) {
				$data['country'] = $code;
			}
			$wpdb->update( $table, $data, array( 'id' => (int) $row->id ) );
		}
		wp_schedule_single_event( time() + 60, 'wppn_backfill_countries' );
	}

	public static function backfill_segments() {
		global $wpdb;
		$table = $wpdb->prefix . 'wppn_subscribers';
		$rows  = $wpdb->get_results( "SELECT id, user_agent FROM {$table} WHERE device = '' ORDER BY id ASC LIMIT 500" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $rows ) {
			return;
		}
		foreach ( $rows as $row ) {
			$class = self::classify_ua( (string) $row->user_agent );
			$wpdb->update( $table, array( 'device' => $class['device'], 'browser' => $class['browser'] ), array( 'id' => (int) $row->id ) );
		}
		if ( count( $rows ) >= 500 ) {
			wp_schedule_single_event( time() + 15, 'wppn_backfill_segments' );
		}
	}

	private function get_client_ip() {
		if ( apply_filters( 'wppn_trust_x_forwarded_for', false ) && ! empty( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) {
			$parts = explode( ',', sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_FORWARDED_FOR'] ) ) );
			$ip    = trim( $parts[0] );
			if ( filter_var( $ip, FILTER_VALIDATE_IP ) ) {
				return $ip;
			}
		}
		if ( ! empty( $_SERVER['REMOTE_ADDR'] ) && filter_var( $_SERVER['REMOTE_ADDR'], FILTER_VALIDATE_IP ) ) {
			return sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) );
		}
		return '';
	}

	public function unsubscribe( WP_REST_Request $request ) {
		global $wpdb;

		nocache_headers();
		$rate_limit_error = $this->check_rate_limit( $request );
		if ( is_wp_error( $rate_limit_error ) ) {
			return $rate_limit_error;
		}

		$endpoint_in = $request->get_param( 'endpoint' );
		if ( ! is_string( $endpoint_in ) || '' === $endpoint_in || strlen( $endpoint_in ) > 2000 ) {
			return new WP_Error( 'wppn_bad_request', 'Missing or invalid endpoint.', array( 'status' => 400 ) );
		}
		$endpoint = esc_url_raw( $endpoint_in, array( 'https' ) );
		if ( '' === $endpoint ) {
			return new WP_Error( 'wppn_bad_request', 'Missing or invalid endpoint.', array( 'status' => 400 ) );
		}
		$table    = $wpdb->prefix . 'wppn_subscribers';

		$wpdb->delete( $table, array( 'endpoint_hash' => hash( 'sha256', $endpoint ) ) );

		return rest_ensure_response( array( 'status' => 'unsubscribed' ) );
	}
}
