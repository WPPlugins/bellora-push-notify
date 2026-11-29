<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Finds the picture to use as the site's logo/favicon in notifications and in
 * the subscribe popup.
 *
 * Many themes set the favicon in their own options instead of WordPress's
 * "Site Icon" setting. WordPress then reports no icon, which used to mean the
 * plugin's bundled bell was shown instead of the site's real favicon. This
 * class looks for the favicon the site really serves.
 *
 * Order: icon typed on the Dashboard > WordPress Site Icon > favicon found in
 * the home page's <head> (or /favicon.ico) > the bundled bell.
 */
class WPPN_Site_Icon {

	const TRANSIENT = 'wppn_detected_favicon';

	/**
	 * @param bool $detect_now When true and nothing is cached yet, load the home
	 *                         page once to look for the favicon (result cached 12h).
	 *                         Front-end page loads always pass false.
	 */
	public static function url( $detect_now = false ) {
		$custom = get_option( 'wppn_default_icon', '' );
		if ( $custom ) {
			return $custom;
		}
		$site_icon = get_site_icon_url( 192 );
		if ( $site_icon ) {
			return $site_icon;
		}
		$found = get_transient( self::TRANSIENT );
		if ( false === $found && $detect_now ) {
			$found = self::detect();
		}
		if ( $found && 'none' !== $found ) {
			return $found;
		}
		return WPPN_PLUGIN_URL . 'assets/img/default-icon-192.png';
	}

	/** Which source is in use right now, for the Dashboard note. */
	public static function source() {
		if ( get_option( 'wppn_default_icon', '' ) ) {
			return 'the icon you entered above';
		}
		if ( get_site_icon_url( 192 ) ) {
			return "WordPress's Site Icon";
		}
		$found = get_transient( self::TRANSIENT );
		if ( $found && 'none' !== $found ) {
			return 'the favicon found on your home page';
		}
		return 'the plugin\'s default bell (no favicon found yet)';
	}

	public static function forget() {
		delete_transient( self::TRANSIENT );
	}

	/** Loads the home page and picks the best icon link. Caches the answer. */
	public static function detect() {
		$result = 'none';
		$resp   = wp_remote_get( home_url( '/' ), array( 'timeout' => 6, 'redirection' => 3, 'user-agent' => 'WPPushNotify/' . WPPN_VERSION ) );

		if ( ! is_wp_error( $resp ) && 200 === (int) wp_remote_retrieve_response_code( $resp ) ) {
			$html = substr( (string) wp_remote_retrieve_body( $resp ), 0, 200000 );
			if ( preg_match_all( '/<link\b[^>]*>/i', $html, $tags ) ) {
				$best       = '';
				$best_score = -1;
				foreach ( $tags[0] as $tag ) {
					if ( ! preg_match( '/\brel\s*=\s*["\']([^"\']*)["\']/i', $tag, $rel ) || ! preg_match( '/icon/i', $rel[1] ) ) {
						continue;
					}
					if ( ! preg_match( '/\bhref\s*=\s*["\']([^"\']+)["\']/i', $tag, $href ) ) {
						continue;
					}
					$score = 1;
					if ( preg_match( '/apple-touch-icon/i', $rel[1] ) ) {
						$score += 3; // usually a large PNG
					}
					if ( preg_match( '/sizes\s*=\s*["\'](\d+)x/i', $tag, $size ) ) {
						$score += min( 3, (int) ( $size[1] / 64 ) );
					}
					if ( preg_match( '/\.svg(\?|$)/i', $href[1] ) ) {
						$score -= 5; // notifications do not draw SVG
					}
					if ( $score > $best_score ) {
						$best_score = $score;
						$best       = html_entity_decode( $href[1] );
					}
				}
				if ( $best ) {
					$best = self::absolute( $best );
					if ( $best ) {
						$result = $best;
					}
				}
			}
		}

		if ( 'none' === $result ) {
			$ico  = home_url( '/favicon.ico' );
			$head = wp_remote_head( $ico, array( 'timeout' => 5, 'redirection' => 3 ) );
			if ( ! is_wp_error( $head ) && 200 === (int) wp_remote_retrieve_response_code( $head ) ) {
				$result = $ico;
			}
		}

		set_transient( self::TRANSIENT, $result, 12 * HOUR_IN_SECONDS );
		return 'none' === $result ? false : $result;
	}

	private static function absolute( $href ) {
		$href = trim( $href );
		if ( 0 === strpos( $href, 'data:' ) ) {
			return ''; // an inline picture cannot be used as a notification icon address.
		}
		if ( 0 === strpos( $href, '//' ) ) {
			$href = ( is_ssl() ? 'https:' : 'http:' ) . $href;
		} elseif ( 0 === strpos( $href, '/' ) ) {
			$href = home_url( $href );
		} elseif ( ! preg_match( '#^https?://#i', $href ) ) {
			$href = home_url( '/' . ltrim( $href, '/' ) );
		}
		$href = esc_url_raw( $href, array( 'http', 'https' ) );
		if ( $href && is_ssl() && 0 === strpos( $href, 'http://' ) ) {
			$href = 'https://' . substr( $href, 7 ); // browsers only load notification pictures over https.
		}
		return $href;
	}
}
