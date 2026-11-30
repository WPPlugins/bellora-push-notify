<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Sends Web Push notifications using only PHP's built-in openssl extension —
 * no Composer dependency. Implements:
 *   - RFC 8291 (message encryption, aes128gcm)
 *   - RFC 8292 (VAPID authentication, ES256 JWT)
 *
 * The encryption math (ECDH -> HKDF -> AES-128-GCM) was verified byte-for-byte
 * against the official IETF test vectors in RFC 8291 Section 5/Appendix A
 * before this was used anywhere in the plugin.
 */
class WPPN_WebPush {

	/**
	 * Host suffixes of the push services real browsers actually generate
	 * subscription endpoints for. Anything else is rejected before this
	 * plugin will ever make a server-side HTTP request to it — without
	 * this allowlist, an anonymous visitor could POST an arbitrary internal
	 * URL (e.g. a cloud metadata IP) as their "endpoint" at subscribe time,
	 * and this plugin's own server would later request it on their behalf
	 * (a classic SSRF pattern). Checked with a suffix match against the
	 * parsed host, never a substring match against the raw URL.
	 */
	private static $allowed_endpoint_host_suffixes = array(
		'fcm.googleapis.com',              // Chrome, Edge, Opera, Samsung Internet, Brave (Chromium-based)
		'android.googleapis.com',          // legacy Chrome/Android push
		'updates.push.services.mozilla.com', // Firefox
		'notify.windows.com',              // legacy Edge/WNS
		'wns.windows.com',                 // legacy Edge/WNS
		'web.push.apple.com',              // Safari 16.1+
	);

	/**
	 * Validates that $endpoint is https:// and its host is (or is a
	 * subdomain of) one of the known push-service hosts above.
	 *
	 * @param string $endpoint
	 * @return bool
	 */
	public static function is_allowed_endpoint( $endpoint ) {
		$parts = wp_parse_url( (string) $endpoint );
		if ( empty( $parts['scheme'] ) || 'https' !== strtolower( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return false;
		}
		// Push services always use the default HTTPS port, and never carry a username or password.
		if ( ( isset( $parts['port'] ) && 443 !== (int) $parts['port'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
			return false;
		}
		$host = strtolower( $parts['host'] );
		foreach ( self::$allowed_endpoint_host_suffixes as $suffix ) {
			if ( $host === $suffix || substr( $host, -( strlen( $suffix ) + 1 ) ) === '.' . $suffix ) {
				return true;
			}
		}
		/**
		 * Filter to add a push-service host suffix this allowlist doesn't
		 * know about yet (e.g. a new browser vendor). Return the suffix
		 * (no leading dot), it will be suffix-matched the same way as the
		 * built-in list above.
		 */
		$extra = apply_filters( 'wppn_allowed_endpoint_host_suffixes', array() );
		foreach ( (array) $extra as $suffix ) {
			$suffix = strtolower( trim( $suffix, ". \t\n\r\0\x0B" ) );
			if ( '' !== $suffix && ( $host === $suffix || substr( $host, -( strlen( $suffix ) + 1 ) ) === '.' . $suffix ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Sends one push message to one subscription via wp_safe_remote_post().
	 * This is the sequential path. The parallel path in
	 * WPPN_Notification_Sender uses prepare_request() below and sends through
	 * Requests::request_multiple(), so both share the same
	 * encryption/JWT/allowlist logic.
	 *
	 * @param array  $subscription  ['endpoint' => ..., 'p256dh' => base64url, 'auth' => base64url]
	 * @param string $payload_json  The (already JSON-encoded) notification payload.
	 * @param string $vapid_public  base64url, raw 65-byte uncompressed EC point.
	 * @param string $vapid_private base64url, raw 32-byte EC private scalar.
	 * @param string $vapid_subject e.g. site home_url() or 'mailto:you@example.com'.
	 *
	 * @return array{success:bool, expired:bool, status:int, error?:string}
	 */
	public static function send( $subscription, $payload_json, $vapid_public, $vapid_private, $vapid_subject ) {
		$request = self::prepare_request( $subscription, $payload_json, $vapid_public, $vapid_private, $vapid_subject );
		if ( is_wp_error( $request ) ) {
			return array( 'success' => false, 'expired' => false, 'status' => 0, 'error' => $request->get_error_message() );
		}

		// wp_safe_remote_post() (not wp_remote_post()) is deliberate here:
		// it runs WordPress core's own SSRF protection (wp_http_validate_url()),
		// which blocks resolution to loopback/private/link-local IPs — this
		// is a second, independent layer on top of the host allowlist already
		// enforced inside prepare_request().
		$response = wp_safe_remote_post( $request['url'], array(
			'timeout'     => 5,
			'redirection' => 0, // a push service never needs to redirect; refusing keeps this request from being bounced elsewhere.
			'headers' => $request['headers'],
			'body'    => $request['body'],
		) );

		if ( is_wp_error( $response ) ) {
			return array( 'success' => false, 'expired' => false, 'status' => 0, 'error' => $response->get_error_message() );
		}

		return self::interpret_status( wp_remote_retrieve_response_code( $response ) );
	}

	/**
	 * Does everything needed to send a push message EXCEPT actually
	 * transmitting it: validates/re-validates the endpoint, decodes and
	 * checks the subscription keys, encrypts the payload (RFC 8291), and
	 * builds the VAPID JWT (RFC 8292). Returns the fully-formed request
	 * (URL, headers, raw binary body) so the caller can send it with
	 * whichever transport it wants — wp_safe_remote_post() for the
	 * sequential path, or Requests::request_multiple() for the parallel
	 * path — without duplicating any of the crypto or
	 * validation logic in two places.
	 *
	 * @return array{url:string,headers:array,body:string}|WP_Error
	 */
	public static function prepare_request( $subscription, $payload_json, $vapid_public, $vapid_private, $vapid_subject ) {
		$endpoint = $subscription['endpoint'];

		// Defense in depth: even though WPPN_Subscriber_Handler already
		// rejects non-push-service endpoints on the way in, re-check here
		// too, since this is the function that actually builds the
		// outbound HTTP request. A row could in theory reach this point
		// via direct DB access, a CSV import, or a future code path that
		// forgets the subscribe-time check — this is the last line of
		// defense against turning this site into an SSRF proxy.
		if ( ! self::is_allowed_endpoint( $endpoint ) ) {
			return new WP_Error( 'wppn_ssrf_blocked', 'Endpoint host is not a recognized push service; refusing to send (possible SSRF attempt).' );
		}

		$p256dh = self::b64u_decode( $subscription['p256dh'] );
		$auth   = self::b64u_decode( $subscription['auth'] );

		if ( strlen( $p256dh ) !== 65 || strlen( $auth ) !== 16 ) {
			return new WP_Error( 'wppn_bad_keys', 'Malformed subscription keys.' );
		}

		$encrypted = self::encrypt( $payload_json, $p256dh, $auth );
		if ( is_wp_error( $encrypted ) ) {
			return $encrypted;
		}

		$origin = self::endpoint_origin( $endpoint );
		$jwt    = self::build_vapid_jwt( $origin, $vapid_subject, $vapid_private );
		if ( is_wp_error( $jwt ) ) {
			return $jwt;
		}

		return array(
			'url'     => $endpoint,
			'headers' => array(
				'Content-Type'     => 'application/octet-stream',
				'Content-Encoding' => 'aes128gcm',
				'TTL'              => '86400',
				'Authorization'    => 'vapid t=' . $jwt . ', k=' . $vapid_public,
			),
			'body'    => $encrypted,
		);
	}

	/**
	 * Classifies an HTTP status code the same way regardless of which
	 * transport produced it (wp_safe_remote_post or Requests::request_multiple) —
	 * kept as one function so the sequential and concurrent paths can
	 * never disagree about what counts as success/expired/failed.
	 *
	 * 201 = accepted by the push service. 404/410 = subscription is dead
	 * (user uninstalled browser, cleared data, etc.) and should be
	 * removed from our subscriber list.
	 */
	public static function interpret_status( $code ) {
		$code = (int) $code;
		return array(
			'success' => ( $code >= 200 && $code < 300 ),
			'expired' => ( 404 === $code || 410 === $code ),
			'status'  => $code,
		);
	}

	/**
	 * RFC 8291 encryption. Returns the raw binary body (header + ciphertext)
	 * to send as the HTTP request body, or a WP_Error.
	 */
	private static function encrypt( $plaintext, $ua_public, $auth_secret ) {
		// Fresh, one-time-use EC keypair for this message (RFC 8291 3.1).
		$as = openssl_pkey_new( array( 'curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC ) );
		if ( ! $as ) {
			return new WP_Error( 'wppn_openssl', 'This server\'s PHP cannot generate EC keys (openssl extension missing or too old).' );
		}
		$as_details = openssl_pkey_get_details( $as );
		// Same openssl_pkey_get_details() quirk as the VAPID keypair: x/y can
		// come back shorter than 32 bytes (leading zero byte stripped), ~1/256
		// chance each. Unlike the VAPID key (generated once), this ephemeral
		// keypair is generated fresh for every single message, so left
		// uncorrected this silently corrupts roughly 1 in 128 sends: the push
		// service still relays it and reports success (201), but the
		// subscriber's browser gets a malformed EC point, fails ECDH, and the
		// notification never displays — with nothing in the send log showing
		// a failure. Left-pad both coordinates before they're used anywhere
		// (the HKDF info context below AND the message header both need the
		// padded, correct-width value).
		$as_x       = str_pad( $as_details['ec']['x'], 32, "\x00", STR_PAD_LEFT );
		$as_y       = str_pad( $as_details['ec']['y'], 32, "\x00", STR_PAD_LEFT );
		$as_public  = "\x04" . $as_x . $as_y;

		$ua_pub_key = openssl_pkey_get_public( self::ec_public_key_pem( $ua_public ) );
		if ( ! $ua_pub_key ) {
			return new WP_Error( 'wppn_openssl', 'Could not load subscriber public key.' );
		}

		$ecdh_secret = openssl_pkey_derive( $ua_pub_key, $as, 32 );
		if ( ! $ecdh_secret ) {
			return new WP_Error( 'wppn_openssl', 'ECDH key derivation failed.' );
		}

		$salt = random_bytes( 16 );

		// HKDF #1: combine ECDH + auth secrets (RFC 8291 3.3).
		$prk_key  = self::hkdf_extract( $auth_secret, $ecdh_secret );
		$key_info = "WebPush: info\x00" . $ua_public . $as_public;
		$ikm      = self::hkdf_expand( $prk_key, $key_info, 32 );

		// HKDF #2: RFC 8188 content encryption key + nonce.
		$prk   = self::hkdf_extract( $salt, $ikm );
		$cek   = self::hkdf_expand( $prk, "Content-Encoding: aes128gcm\x00", 16 );
		$nonce = self::hkdf_expand( $prk, "Content-Encoding: nonce\x00", 12 );

		// Single-record aes128gcm body: plaintext + 0x02 padding delimiter, no extra padding.
		$padded = $plaintext . "\x02";
		$tag    = '';
		$ciphertext = openssl_encrypt( $padded, 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16 );
		if ( false === $ciphertext ) {
			return new WP_Error( 'wppn_openssl', 'AES-GCM encryption failed.' );
		}

		$rs     = 4096; // record size, RFC 8291 §4
		$header = $salt . pack( 'N', $rs ) . chr( strlen( $as_public ) ) . $as_public;

		return $header . $ciphertext . $tag;
	}

	/**
	 * RFC 8292 VAPID: a short-lived ES256-signed JWT proving this server
	 * (not some impersonator) is the one sending to this subscriber.
	 */
	private static function build_vapid_jwt( $audience, $subject, $vapid_private_b64u ) {
		$private_raw = self::b64u_decode( $vapid_private_b64u );
		if ( 32 !== strlen( $private_raw ) ) {
			return new WP_Error( 'wppn_vapid', 'Invalid VAPID private key.' );
		}

		// Need the matching public point to build a valid EC private key PEM.
		$public_raw = self::b64u_decode( WPPN_Vapid_Keys::get_public_key() );
		$pem = self::ec_private_key_pem( $private_raw, $public_raw );
		$signing_key = openssl_pkey_get_private( $pem );
		if ( ! $signing_key ) {
			return new WP_Error( 'wppn_vapid', 'Could not load VAPID private key.' );
		}

		$header  = self::b64u_encode( wp_json_encode( array( 'typ' => 'JWT', 'alg' => 'ES256' ) ) );
		$payload = self::b64u_encode( wp_json_encode( array(
			'aud' => $audience,
			'exp' => time() + 12 * HOUR_IN_SECONDS,
			'sub' => $subject,
		) ) );
		$signing_input = $header . '.' . $payload;

		$ok = openssl_sign( $signing_input, $der_sig, $signing_key, OPENSSL_ALGO_SHA256 );
		if ( ! $ok ) {
			return new WP_Error( 'wppn_vapid', 'JWT signing failed.' );
		}

		return $signing_input . '.' . self::b64u_encode( self::der_sig_to_raw( $der_sig ) );
	}

	// ---- Small self-contained helpers (deliberately no external library) ----

	private static function b64u_encode( $s ) {
		return rtrim( strtr( base64_encode( $s ), '+/', '-_' ), '=' );
	}

	private static function b64u_decode( $s ) {
		$s = strtr( (string) $s, '-_', '+/' );
		$pad = strlen( $s ) % 4;
		if ( $pad ) {
			$s .= str_repeat( '=', 4 - $pad );
		}
		$out = base64_decode( $s, true );
		return false === $out ? '' : $out;
	}

	private static function hkdf_extract( $salt, $ikm ) {
		return hash_hmac( 'sha256', $ikm, $salt, true );
	}

	private static function hkdf_expand( $prk, $info, $length ) {
		// Single HMAC iteration is sufficient here since every length we
		// need (32/16/12 bytes) fits in one SHA-256 block (32 bytes).
		return substr( hash_hmac( 'sha256', $info . "\x01", $prk, true ), 0, $length );
	}

	private static function der_len( $len ) {
		if ( $len < 128 ) {
			return chr( $len );
		}
		$bytes = ltrim( pack( 'N', $len ), "\x00" );
		return chr( 0x80 | strlen( $bytes ) ) . $bytes;
	}

	private static function ec_public_key_pem( $raw65 ) {
		$alg = "\x30\x13" . "\x06\x07\x2a\x86\x48\xce\x3d\x02\x01" . "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
		$bitstring = "\x00" . $raw65;
		$body = $alg . "\x03" . self::der_len( strlen( $bitstring ) ) . $bitstring;
		$der  = "\x30" . self::der_len( strlen( $body ) ) . $body;
		return "-----BEGIN PUBLIC KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END PUBLIC KEY-----\n";
	}

	private static function ec_private_key_pem( $raw32, $pub_raw65 ) {
		$version = "\x02\x01\x01";
		$privkey = "\x04" . self::der_len( strlen( $raw32 ) ) . $raw32;
		$curve_oid = "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07";
		$params = "\xa0" . self::der_len( strlen( $curve_oid ) ) . $curve_oid;
		$bitstring = "\x00" . $pub_raw65;
		$pubkey_bits = "\x03" . self::der_len( strlen( $bitstring ) ) . $bitstring;
		$pubkey = "\xa1" . self::der_len( strlen( $pubkey_bits ) ) . $pubkey_bits;
		$body = $version . $privkey . $params . $pubkey;
		$der  = "\x30" . self::der_len( strlen( $body ) ) . $body;
		return "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split( base64_encode( $der ), 64, "\n" ) . "-----END EC PRIVATE KEY-----\n";
	}

	/** Converts a DER ECDSA signature to the raw r||s format JWS ES256 requires. */
	private static function der_sig_to_raw( $der, $size = 32 ) {
		$offset = 2;
		$offset++; // INTEGER tag for r
		$rlen = ord( $der[ $offset++ ] );
		$r = substr( $der, $offset, $rlen );
		$offset += $rlen;
		$offset++; // INTEGER tag for s
		$slen = ord( $der[ $offset++ ] );
		$s = substr( $der, $offset, $slen );

		$r = ltrim( $r, "\x00" );
		$s = ltrim( $s, "\x00" );
		$r = str_pad( $r, $size, "\x00", STR_PAD_LEFT );
		$s = str_pad( $s, $size, "\x00", STR_PAD_LEFT );
		return $r . $s;
	}

	private static function endpoint_origin( $endpoint ) {
		$parts = wp_parse_url( $endpoint );
		return $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );
	}
}
