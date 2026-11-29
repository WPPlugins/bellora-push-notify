<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WPPN_Notification_Sender {


	public static function get_hosting_presets() {
		return array(
			'shared'    => array(
				'label'                => 'Shared Hosting (Safe Mode)',
				'description'          => '50 subscribers per batch, 5s delay between batches, up to 10 requests in flight at once per push service. The safest choice for typical shared hosting (GoDaddy, Bluehost, and similar) with limited CPU/connection quotas.',
				'batch_size'           => 50,
				'delay_seconds'        => 5,
				'concurrency_per_host' => 10,
			),
			'business'  => array(
				'label'                => 'Business / Managed Hosting (Balanced)',
				'description'          => '200 subscribers per batch, 3s delay, up to 25 requests in flight at once per push service. A reasonable default for managed WordPress hosting (Kinsta, WP Engine, SiteGround Business+, standard Cloudways droplets).',
				'batch_size'           => 200,
				'delay_seconds'        => 3,
				'concurrency_per_host' => 25,
			),
			'cloud'     => array(
				'label'                => 'Cloud Hosting (Elastic)',
				'description'          => '400 subscribers per batch, 2s delay, up to 40 requests in flight at once per push service. For elastic/auto-scaled cloud platforms with more headroom than typical managed hosting, but still sharing infrastructure with other tenants at some layer.',
				'batch_size'           => 400,
				'delay_seconds'        => 2,
				'concurrency_per_host' => 40,
			),
			'vps'       => array(
				'label'                => 'VPS (Turbo)',
				'description'          => '600 subscribers per batch, 1s delay, up to 60 requests in flight at once per push service. For a VPS you fully control (a DigitalOcean droplet, Linode, a standalone cloud instance) with CPU/RAM that isn’t shared at the application level.',
				'batch_size'           => 600,
				'delay_seconds'        => 1,
				'concurrency_per_host' => 60,
			),
			'dedicated' => array(
				'label'                => 'Dedicated Server (Maximum)',
				'description'          => '1,000 subscribers per batch, 1s delay, up to 100 requests in flight at once per push service. For a dedicated physical or high-spec server with substantial CPU, RAM, and network headroom to itself.',
				'batch_size'           => 1000,
				'delay_seconds'        => 1,
				'concurrency_per_host' => 100,
			),
		);
	}

	public static function get_active_preset() {
		$presets = self::get_hosting_presets();
				$key = get_option( 'wppn_hosting_preset', 'auto' );
				if ( 'auto' === $key ) {
					$key = self::detect_hosting_preset();
				}
				return $presets[ $key ] ?? $presets['shared'];
		return $presets['shared'];
	}

	public static function detect_hosting_preset() {
		$memory_limit = self::ini_value_to_bytes( ini_get( 'memory_limit' ) );
		$memory_mb    = ( $memory_limit < 0 ) ? PHP_INT_MAX : (int) ( $memory_limit / 1048576 );

		$max_exec      = (int) ini_get( 'max_execution_time' );
		$generous_time = ( 0 === $max_exec || $max_exec >= 120 );

		$preset = 'shared';
		if ( $memory_mb >= 256 && ( $generous_time || $max_exec >= 60 ) ) {
			$preset = 'business';
		}
		if ( $memory_mb >= 512 && $generous_time ) {
			$preset = 'cloud';
		}
		if ( $memory_mb >= 1024 && $generous_time ) {
			$preset = 'vps';
		}

		$cpu_count = self::detect_cpu_count();

		return apply_filters( 'wppn_detected_hosting_preset', $preset, $memory_mb, $max_exec, $cpu_count );
	}

	public static function detect_cpu_count() {
		static $cached = false;
		if ( false !== $cached ) {
			return $cached;
		}
		$cached = null;

		$cpuinfo = '/proc/cpuinfo';
		if ( ! @is_readable( $cpuinfo ) ) { // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			return $cached;
		}
		$contents = @file_get_contents( $cpuinfo ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		if ( is_string( $contents ) ) {
			$count = (int) preg_match_all( '/^processor\s*:/mi', $contents );
			if ( $count > 0 ) {
				$cached = $count;
			}
		}
		return $cached;
	}

	private static function ini_value_to_bytes( $value ) {
		$value = trim( (string) $value );
		if ( '' === $value ) {
			return 128 * 1048576;
		}
		if ( '-1' === $value ) {
			return -1;
		}
		$unit = strtolower( substr( $value, -1 ) );
		$num  = (float) $value;
		switch ( $unit ) {
			case 'g':
				return (int) ( $num * 1073741824 );
			case 'm':
				return (int) ( $num * 1048576 );
			case 'k':
				return (int) ( $num * 1024 );
			default:
				return (int) $num;
		}
	}

	private static $instance = null;

	public static function instance() {
		return self::$instance ? self::$instance : new self();
	}

	public function __construct() {
		if ( null === self::$instance ) {
			self::$instance = $this;
		}
		add_action( 'wppn_send_notification', array( $this, 'queue_send' ), 10, 3 );
		add_action( 'wppn_process_send_batch', array( $this, 'process_batch' ), 10, 2 );
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
		add_action( 'admin_init', array( $this, 'maybe_resume_stalled_sends' ) );
	}

	private static function clean_fields( $title, $body, $url, $icon, $image, $design ) {
		$cut = function ( $text, $max ) {
			return function_exists( 'mb_substr' ) ? mb_substr( $text, 0, $max ) : substr( $text, 0, $max );
		};
		return array(
			'title'  => $cut( wp_strip_all_tags( (string) $title ), 255 ),
			'body'   => $cut( wp_strip_all_tags( (string) $body ), 1000 ),
			'url'    => substr( (string) esc_url_raw( (string) $url, array( 'http', 'https' ) ), 0, 500 ),
			'icon'   => substr( (string) esc_url_raw( (string) $icon, array( 'http', 'https' ) ), 0, 500 ),
			'image'  => substr( (string) esc_url_raw( (string) $image, array( 'http', 'https' ) ), 0, 500 ),
			'design' => in_array( (int) $design, array( 1, 2, 3, 4 ), true ) ? (int) $design : 2,
		);
	}

	public static function recipient_total() {
		global $wpdb;
		$total = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppn_subscribers" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return $total;
	}

	public function register_routes() {
		register_rest_route( 'wppn/v1', '/click', array(
			'methods'             => 'POST',
			'callback'            => array( $this, 'track_click' ),
			'permission_callback' => array( $this, 'click_permission' ),
			'args'                => array(
				'id' => array( 'required' => true ),
				'tk' => array( 'required' => true ),
			),
		) );
	}

	/**
	 * Per-notification tracking token. Only subscribers who were actually sent the
	 * notification receive it (it travels in the encrypted push payload), so click
	 * counts cannot be inflated by guessing notification ids.
	 */
	public static function click_token( $send_id ) {
		return substr( hash_hmac( 'sha256', 'wppn-click|' . (int) $send_id, wp_salt( 'auth' ) ), 0, 24 );
	}

	public function click_permission( WP_REST_Request $request ) {
		$send_id = absint( $request->get_param( 'id' ) );
		$token   = (string) $request->get_param( 'tk' );
		if ( $send_id && '' !== $token && hash_equals( self::click_token( $send_id ), $token ) ) {
			return true;
		}
		return new WP_Error( 'wppn_bad_token', 'Invalid tracking token.', array( 'status' => 403 ) );
	}

	public function track_click( WP_REST_Request $request ) {
		global $wpdb;

		$ip_for_limit = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';
		$limit_key    = 'wppn_click_' . substr( hash_hmac( 'sha256', $ip_for_limit, wp_salt( 'nonce' ) ), 0, 32 );
		$clicks_seen  = (int) get_transient( $limit_key );
		if ( $clicks_seen >= 120 ) {
			return rest_ensure_response( array( 'status' => 'ok' ) );
		}
		set_transient( $limit_key, $clicks_seen + 1, 10 * MINUTE_IN_SECONDS );

		$send_id = absint( $request->get_param( 'id' ) );
		if ( $send_id ) {
			$updated = $wpdb->query( $wpdb->prepare(
				"UPDATE {$wpdb->prefix}wppn_sends SET clicks = clicks + 1 WHERE id = %d",
				$send_id
			) );
		}

		return rest_ensure_response( array( 'status' => 'ok' ) );
	}

	/**
	 * Entry point for sending a notification to all subscribers.
	 */
	public function queue_send( $title, $body, $url = '', $icon = '', $image = '', $design = 2 ) {
		global $wpdb;

		$total  = self::recipient_total();
		$clean  = self::clean_fields( $title, $body, $url, $icon, $image, $design );

		$wpdb->insert(
			$wpdb->prefix . 'wppn_sends',
			array(
				'title'              => $clean['title'],
				'body'               => $clean['body'],
				'url'                => $clean['url'],
				'icon'               => $clean['icon'],
				'image'              => (string) $clean['image'],
				'design'             => $clean['design'],
				'sent_count'         => 0,
				'total_count'        => $total,
				'expired_count'      => 0,
				'last_subscriber_id' => 0,
				'status'             => 'queued',
				'created_at'         => current_time( 'mysql' ),
				'updated_at'         => current_time( 'mysql' ),
			),
			array( '%s', '%s', '%s', '%s', '%s', '%d', '%d', '%d', '%d', '%d', '%s', '%s', '%s' )
		);
		$send_id = $wpdb->insert_id;

		$batch_size = self::get_active_preset()['batch_size'];
		if ( $total <= $batch_size ) {
			$this->process_batch( $send_id, 0 );
		} else {
			wp_schedule_single_event( time(), 'wppn_process_send_batch', array( $send_id, 0 ) );
		}

		return $send_id;
	}

	private function apply_live_throttle( $batch_limit, $delay, $concurrency ) {
		$level = 0;

		$limit_bytes = self::ini_value_to_bytes( ini_get( 'memory_limit' ) );
		if ( $limit_bytes > 0 ) {
			$used_ratio = memory_get_usage( true ) / $limit_bytes;
			if ( $used_ratio >= 0.85 ) {
				$level = 2;
			} elseif ( $used_ratio >= 0.65 ) {
				$level = max( $level, 1 );
			}
		}

		if ( function_exists( 'sys_getloadavg' ) ) {
			$load = @sys_getloadavg();
			if ( is_array( $load ) && isset( $load[0] ) ) {
				$cpu_count  = self::detect_cpu_count();
				$cpu_count  = $cpu_count ? $cpu_count : 2;
				$load_ratio = $load[0] / $cpu_count;
				if ( $load_ratio >= 1.5 ) {
					$level = 2;
				} elseif ( $load_ratio >= 1.0 ) {
					$level = max( $level, 1 );
				}
			}
		}

		if ( 2 === $level ) {
			return array(
				max( 10, (int) floor( $batch_limit / 4 ) ),
				max( $delay, 8 ),
				max( 5, (int) floor( $concurrency / 4 ) ),
			);
		}
		if ( 1 === $level ) {
			return array(
				max( 10, (int) floor( $batch_limit / 2 ) ),
				max( $delay, 4 ),
				max( 5, (int) floor( $concurrency / 2 ) ),
			);
		}

		return array( $batch_limit, $delay, $concurrency );
	}

	public function process_batch( $send_id, $cursor ) {
		$lock = 'wppn_lock_' . (int) $send_id;
		if ( ! add_option( $lock, time(), '', 'no' ) ) {
			if ( time() - (int) get_option( $lock, 0 ) < 120 ) {
				return;
			}
			update_option( $lock, time(), false );
		}
		try {
			$this->run_batch( $send_id, $cursor );
		} finally {
			delete_option( $lock );
		}
	}

	private function run_batch( $send_id, $cursor ) {
		global $wpdb;

		$sends_table = $wpdb->prefix . 'wppn_sends';
		$row         = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$sends_table} WHERE id = %d", $send_id ) );
		if ( ! $row ) {
			return;
		}

		$preset      = self::get_active_preset();
		$batch_size  = $preset['batch_size'];
		$concurrency = $preset['concurrency_per_host'];
		$delay       = $preset['delay_seconds'];

		$attempted_so_far = (int) $row->sent_count + (int) $row->failed_count + (int) $row->expired_count;
		$target_ceiling   = (int) $row->total_count;

		$remaining_cap = $target_ceiling - $attempted_so_far;
		if ( $remaining_cap <= 0 ) {
			$wpdb->update( $sends_table, array( 'status' => 'complete', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $send_id ) );
			return;
		}
		$batch_limit = min( $batch_size, $remaining_cap );

		list( $batch_limit, $delay, $concurrency ) = $this->apply_live_throttle( $batch_limit, $delay, $concurrency );

		$table = $wpdb->prefix . 'wppn_subscribers';

		$subscribers = $wpdb->get_results(
			$wpdb->prepare( "SELECT id, endpoint, p256dh, auth FROM {$table} WHERE id > %d ORDER BY id ASC LIMIT %d", $cursor, $batch_limit ) // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		);

		if ( empty( $subscribers ) ) {
			$wpdb->update( $sends_table, array( 'status' => 'complete', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $send_id ) );
			return;
		}

		$vapid_public  = WPPN_Vapid_Keys::get_public_key();
		$vapid_private = WPPN_Vapid_Keys::get_private_key();
		$vapid_subject = home_url();

		$title = $row->title;
		if ( 'name' === get_option( 'wppn_site_name_mode', 'domain' ) ) {
			$display_name = get_option( 'wppn_site_display_name', get_bloginfo( 'name' ) );
			if ( $display_name && 0 !== strpos( $title, $display_name ) ) {
				$title = $display_name . ': ' . $title;
			}
		}

		$base_url = $row->url ? $row->url : home_url();
		$main_url = $base_url;

		$icon_url = in_array( (int) $row->design, array( 2, 4 ), true )
			? ( $row->icon ? $row->icon : WPPN_Site_Icon::url( true ) )
			: WPPN_Site_Icon::url( true );

		$payload = wp_json_encode( array(
			'title'    => $title,
			'body'     => $row->body,
			'url'      => $main_url,
			'actions'  => array(),
			'icon'     => $icon_url,
			'image'    => in_array( (int) $row->design, array( 3, 4 ), true ) ? (string) $row->image : '',
			'id'       => (int) $send_id,
			'clickUrl' => rest_url( 'wppn/v1/click' ),
			'tk'       => self::click_token( $send_id ),
		) );

		$debug    = '1' === get_option( 'wppn_debug_mode', '0' );
		$deadline = microtime( true ) + 20;

		if ( class_exists( '\\WpOrg\\Requests\\Requests' ) || class_exists( 'Requests' ) ) {
			$results = $this->send_batch_concurrent( $subscribers, $payload, $vapid_public, $vapid_private, $vapid_subject, $concurrency, $deadline );
		} else {
			$results = array();
			foreach ( $subscribers as $sub ) {
				if ( microtime( true ) > $deadline ) {
					break;
				}
				$results[ (int) $sub->id ] = WPPN_WebPush::send(
					array( 'endpoint' => $sub->endpoint, 'p256dh' => $sub->p256dh, 'auth' => $sub->auth ),
					$payload,
					$vapid_public,
					$vapid_private,
					$vapid_subject
				);
			}
		}

		$sent              = 0;
		$failed            = 0;
		$expired           = array();
		$last_attempted_id = $cursor;

		foreach ( $subscribers as $sub ) {
			$sub_id = (int) $sub->id;
			if ( ! isset( $results[ $sub_id ] ) ) {
				break;
			}
			$result            = $results[ $sub_id ];
			$last_attempted_id = $sub_id;

			if ( $result['success'] ) {
				$sent++;
			} elseif ( $result['expired'] ) {
				$expired[] = $sub_id;
			} else {
				$failed++;
				$last_problem = array(
					'time'   => time(),
					'status' => (int) $result['status'],
					'error'  => isset( $result['error'] ) ? substr( (string) $result['error'], 0, 200 ) : '',
					'host'   => (string) wp_parse_url( (string) $sub->endpoint, PHP_URL_HOST ),
				);
				if ( $debug ) {
					error_log( sprintf(
						'[Push Notify] send failed (send_id %d, status %s): %s',
						$send_id,
						$result['status'],
						$result['error'] ?? 'unknown'
					) );
				}
			}
		}

		if ( isset( $last_problem ) ) {
			update_option( 'wppn_last_send_problem', $last_problem, false );
		} elseif ( $sent > 0 ) {
			delete_option( 'wppn_last_send_problem' );
		}

		if ( $expired ) {
			$placeholders = implode( ',', array_fill( 0, count( $expired ), '%d' ) );
			$wpdb->query( $wpdb->prepare( "DELETE FROM {$table} WHERE id IN ({$placeholders})", $expired ) );
		}

		$wpdb->query( $wpdb->prepare(
			"UPDATE {$sends_table} SET sent_count = sent_count + %d, failed_count = failed_count + %d, expired_count = expired_count + %d, last_subscriber_id = %d, updated_at = %s WHERE id = %d",
			$sent,
			$failed,
			count( $expired ),
			$last_attempted_id,
			current_time( 'mysql' ),
			$send_id
		) );

		$new_attempted_total = $attempted_so_far + $sent + $failed + count( $expired );

		if ( $new_attempted_total < $target_ceiling && $last_attempted_id > $cursor ) {
			wp_schedule_single_event( time() + $delay, 'wppn_process_send_batch', array( $send_id, $last_attempted_id ) );
		} else {
			$wpdb->update( $sends_table, array( 'status' => 'complete', 'updated_at' => current_time( 'mysql' ) ), array( 'id' => $send_id ) );
		}
	}

	/**
	 * Sends a batch in parallel through the WordPress HTTP layer
	 * (Requests::request_multiple), so WordPress transports, proxy settings and
	 * SSL certificates are used. Every URL is also checked with
	 * wp_http_validate_url(), the same SSRF check wp_safe_remote_post() uses.
	 */
	private function send_batch_concurrent( $subscribers, $payload, $vapid_public, $vapid_private, $vapid_subject, $concurrency_per_host, $deadline ) {
		$results   = array();
		$wave_size = max( 1, $concurrency_per_host * 4 );
		$requests_class = class_exists( '\\WpOrg\\Requests\\Requests' ) ? '\\WpOrg\\Requests\\Requests' : 'Requests';
		$ca_bundle = ABSPATH . WPINC . '/certificates/ca-bundle.crt';

		foreach ( array_chunk( $subscribers, $wave_size ) as $chunk ) {
			if ( microtime( true ) > $deadline ) {
				break;
			}

			$batch = array();
			foreach ( $chunk as $sub ) {
				$sub_id = (int) $sub->id;
				$req    = WPPN_WebPush::prepare_request(
					array( 'endpoint' => $sub->endpoint, 'p256dh' => $sub->p256dh, 'auth' => $sub->auth ),
					$payload,
					$vapid_public,
					$vapid_private,
					$vapid_subject
				);
				if ( is_wp_error( $req ) ) {
					$results[ $sub_id ] = array( 'success' => false, 'expired' => false, 'status' => 0, 'error' => $req->get_error_message() );
					continue;
				}
				if ( ! wp_http_validate_url( $req['url'] ) ) {
					$results[ $sub_id ] = array( 'success' => false, 'expired' => false, 'status' => 0, 'error' => 'Refused: endpoint URL failed the WordPress safe-URL check.' );
					continue;
				}
				$options = array(
					'timeout'          => 8,
					'connect_timeout'  => 4,
					'follow_redirects' => false,
				);
				if ( file_exists( $ca_bundle ) ) {
					$options['verify'] = $ca_bundle;
				}
				$batch[ $sub_id ] = array(
					'url'     => $req['url'],
					'headers' => $req['headers'],
					'data'    => $req['body'],
					'type'    => 'POST',
					'options' => $options,
				);
			}

			if ( ! $batch ) {
				continue;
			}

			try {
				$responses = call_user_func( array( $requests_class, 'request_multiple' ), $batch );
			} catch ( \Exception $e ) {
				$responses = array();
				foreach ( array_keys( $batch ) as $sub_id ) {
					$results[ $sub_id ] = array( 'success' => false, 'expired' => false, 'status' => 0, 'error' => $e->getMessage() );
				}
			}

			foreach ( $responses as $sub_id => $response ) {
				if ( is_object( $response ) && isset( $response->status_code ) ) {
					$results[ (int) $sub_id ] = WPPN_WebPush::interpret_status( $response->status_code );
				} else {
					$msg = ( is_object( $response ) && method_exists( $response, 'getMessage' ) ) ? $response->getMessage() : 'request failed';
					$results[ (int) $sub_id ] = array( 'success' => false, 'expired' => false, 'status' => 0, 'error' => $msg );
				}
			}
		}

		return $results;
	}

	public static function flatten_headers( $assoc ) {
		$out = array();
		foreach ( $assoc as $name => $value ) {
			$out[] = $name . ': ' . $value;
		}
		return $out;
	}

	public function maybe_resume_stalled_sends() {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		global $wpdb;
		$sends_table = $wpdb->prefix . 'wppn_sends';

		$stalled = $wpdb->get_results(
			"SELECT id, last_subscriber_id FROM {$sends_table}
			 WHERE status = 'queued'
			 AND COALESCE( updated_at, created_at ) < DATE_SUB( NOW(), INTERVAL 15 MINUTE )
			 LIMIT 5"
		);

		foreach ( $stalled as $row ) {
			$send_id = (int) $row->id;
			$cursor  = (int) $row->last_subscriber_id;
			if ( ! wp_next_scheduled( 'wppn_process_send_batch', array( $send_id, $cursor ) ) ) {
				wp_schedule_single_event( time(), 'wppn_process_send_batch', array( $send_id, $cursor ) );
			}
		}
	}
}
