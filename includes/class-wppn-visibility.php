<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Decides where the automatic popup and the floating bell may appear.
 * Settings live on the Visibility tab. The subscribe script itself always
 * loads, so the [wppn_subscribe_button] shortcode keeps working everywhere.
 */
class WPPN_Visibility {

	/** Devices the prompt is hidden on: any of 'mobile', 'desktop'. */
	public static function hidden_devices() {
		$devices = get_option( 'wppn_hide_devices', array() );
		if ( ! is_array( $devices ) ) {
			return array();
		}
		return array_values( array_intersect( $devices, array( 'mobile', 'desktop' ) ) );
	}

	/** One URL pattern per line. Returns a clean array. */
	public static function hidden_patterns() {
		$raw   = (string) get_option( 'wppn_hide_on_urls', '' );
		$lines = preg_split( '/\r\n|\r|\n/', $raw );
		$out   = array();
		foreach ( (array) $lines as $line ) {
			$line = trim( $line );
			if ( '' !== $line ) {
				$out[] = $line;
			}
		}
		return $out;
	}

	/**
	 * Does a request path match a pattern? A pattern may be a full URL or a
	 * path, and "*" matches any run of characters ("/shop/*" hides the whole shop).
	 */
	public static function path_matches( $path, $pattern ) {
		$pattern = trim( $pattern );
		if ( preg_match( '#^https?://#i', $pattern ) ) {
			$parsed  = wp_parse_url( $pattern );
			$pattern = isset( $parsed['path'] ) ? $parsed['path'] : '/';
		}
		$path    = '/' . ltrim( $path, '/' );
		$pattern = '/' . ltrim( $pattern, '/' );
		// A trailing slash never decides a match.
		$path_n    = untrailingslashit( $path ) ?: '/';
		$pattern_n = untrailingslashit( $pattern ) ?: '/';
		$pattern_n = preg_replace( '/\*+/', '*', $pattern_n ); // runs of * mean the same as one, and many of them can make the match very slow.
		$regex     = '#^' . str_replace( '\*', '.*?', preg_quote( $pattern_n, '#' ) ) . '$#i';
		return (bool) preg_match( $regex, $path_n );
	}

	/** True when the popup/bell may be shown on the page being served right now. */
	public static function show_prompt_on_this_request() {
		if ( '1' === get_option( 'wppn_hide_logged_in', '0' ) && is_user_logged_in() ) {
			return false;
		}

		$request = isset( $_SERVER['REQUEST_URI'] ) ? wp_unslash( $_SERVER['REQUEST_URI'] ) : '/'; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only used for matching, never output.
		$path    = (string) wp_parse_url( $request, PHP_URL_PATH );
		$home    = (string) wp_parse_url( home_url( '/' ), PHP_URL_PATH );
		if ( '/' !== $home && 0 === strpos( $path, $home ) ) {
			$path = '/' . ltrim( substr( $path, strlen( $home ) ), '/' ); // sites installed in a sub-folder.
		}

		foreach ( self::hidden_patterns() as $pattern ) {
			if ( self::path_matches( $path, $pattern ) ) {
				return false;
			}
		}

		if ( '1' === get_option( 'wppn_hide_on_home', '0' ) && ( is_front_page() || is_home() ) ) {
			return false;
		}

		return true;
	}
}
