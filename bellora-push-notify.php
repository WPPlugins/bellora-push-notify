<?php
/*
 * Bellora Push Notify
 * Copyright (c) 2024-2026 SUJIT SHOW
 *
 * This program is free software; you can redistribute it and/or modify it under
 * the terms of the GNU General Public License as published by the Free Software
 * Foundation; either version 2 of the License, or (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT ANY
 * WARRANTY; without even the implied warranty of MERCHANTABILITY or FITNESS FOR A
 * PARTICULAR PURPOSE. See the GNU General Public License for more details.
 */
/**
 * Plugin Name:       Bellora Push Notify
 * Plugin URI:        https://wppushnotify.com
 * Description:       Self-hosted web push notifications for WordPress. Subscribers and sending stay on your own server.
 * Version:           1.23.3
 * Requires at least: 6.4
 * Requires PHP:      7.4
 * Author:            SUJIT SHOW
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bellora-push-notify
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit; // No direct access.
}

// A separately installed copy of this plugin (for example a paid edition) must not load twice.
if ( defined( 'WPPN_VERSION' ) ) {
	add_action( 'admin_notices', function () {
		if ( current_user_can( 'activate_plugins' ) ) {
			echo '<div class="notice notice-error"><p>' . esc_html__( 'Bellora Push Notify cannot run because another Push Notify plugin is already active. Deactivate one of them.', 'bellora-push-notify' ) . '</p></div>';
		}
	} );
	return;
}

{
	/* -----------------------------------------------------------------------
	 * Uninstall cleanup, via the WordPress uninstall hook.
	 * -------------------------------------------------------------------- */
	register_uninstall_hook( __FILE__, 'wppn_run_uninstall_cleanup' );

	function wppn_uninstall_delete_all_data_for_site() {
		global $wpdb;

		$subscribers_table = $wpdb->prefix . 'wppn_subscribers';
		$sends_table       = $wpdb->prefix . 'wppn_sends';
		$cart_table        = $wpdb->prefix . 'wppn_cart_subscribers';
		$cs_cart_table     = $wpdb->prefix . 'wppn_cs_carts';
		$btn_clicks_table  = $wpdb->prefix . 'wppn_button_clicks';
		$rev_log_table     = $wpdb->prefix . 'wppn_revenue_log';
		$welcome_q_table   = $wpdb->prefix . 'wppn_welcome_queue';

		// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- table names only, no user input.
		$wpdb->query( "DROP TABLE IF EXISTS {$subscribers_table}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$sends_table}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$cart_table}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$cs_cart_table}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$btn_clicks_table}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$rev_log_table}" );
		$wpdb->query( "DROP TABLE IF EXISTS {$welcome_q_table}" );
		// phpcs:enable

		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
			$wpdb->esc_like( 'wppn_' ) . '%'
		) );

		$wpdb->query( $wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s",
			$wpdb->esc_like( '_transient_wppn_' ) . '%',
			$wpdb->esc_like( '_transient_timeout_wppn_' ) . '%'
		) );

		if ( is_multisite() ) {
			$wpdb->query( $wpdb->prepare(
				"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s",
				$wpdb->esc_like( 'wppn_' ) . '%'
			) );
		}
	}

	function wppn_run_uninstall_cleanup() {
		$should_delete_single_site = '1' === get_option( 'wppn_delete_on_uninstall', '0' );

		if ( is_multisite() ) {
			global $wpdb;
			$site_ids = $wpdb->get_col( "SELECT blog_id FROM {$wpdb->blogs}" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared

			foreach ( $site_ids as $site_id ) {
				switch_to_blog( (int) $site_id );
				if ( '1' === get_option( 'wppn_delete_on_uninstall', '0' ) ) {
					wppn_uninstall_delete_all_data_for_site();
				}
				restore_current_blog();
			}
		} elseif ( $should_delete_single_site ) {
			wppn_uninstall_delete_all_data_for_site();
		}
	}

	define( 'WPPN_VERSION', '1.23.3' );
	define( 'WPPN_PLUGIN_FILE', __FILE__ );
	define( 'WPPN_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
	define( 'WPPN_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

	define( 'WPPN_PRODUCT_URL', 'https://wppushnotify.com' );

	/* -----------------------------------------------------------------------
	 * Includes.
	 * -------------------------------------------------------------------- */
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-vapid-keys.php';
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-webpush.php';
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-countries.php';
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-subscriber-handler.php';
	add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), function ( $links ) {
		$custom = array(
			'wppn_settings' => '<a href="' . esc_url( admin_url( 'admin.php?page=wppn-notifications' ) ) . '">Settings</a>',
		);
		if ( class_exists( 'WPPN_Admin_Page' ) && WPPN_Admin_Page::premium_url() ) {
			$custom['wppn_premium'] = '<a href="' . esc_url( admin_url( 'admin.php?page=wppn-notifications&tab=premium' ) ) . '">Premium features</a>';
		}
		return array_merge( $custom, $links );
	} );
	add_action( 'wppn_backfill_countries', array( 'WPPN_Subscriber_Handler', 'backfill_countries' ) );
	add_action( 'wppn_backfill_segments', array( 'WPPN_Subscriber_Handler', 'backfill_segments' ) );
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-notification-sender.php';
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-site-icon.php';
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-visibility.php';
	require_once WPPN_PLUGIN_DIR . 'includes/class-wppn-admin-page.php';


	/* -----------------------------------------------------------------------
	 * DB tables: subscribers, send history and automation tables.
	 * -------------------------------------------------------------------- */
	function wppn_create_tables() {
		global $wpdb;
		$charset = $wpdb->get_charset_collate();
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$subscribers = $wpdb->prefix . 'wppn_subscribers';
		dbDelta( "CREATE TABLE {$subscribers} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			endpoint TEXT NOT NULL,
			p256dh VARCHAR(255) NOT NULL,
			auth VARCHAR(255) NOT NULL,
			endpoint_hash CHAR(64) NOT NULL,
			user_agent VARCHAR(255) DEFAULT '',
			ip_address VARCHAR(45) NOT NULL DEFAULT '',
			country CHAR(2) NOT NULL DEFAULT '',
			page_url VARCHAR(500) NOT NULL DEFAULT '',
			device VARCHAR(10) NOT NULL DEFAULT '',
			browser VARCHAR(10) NOT NULL DEFAULT '',
			tz_offset SMALLINT DEFAULT NULL,
			interests VARCHAR(120) NOT NULL DEFAULT '',
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			UNIQUE KEY endpoint_hash (endpoint_hash),
			KEY created_at (created_at),
			KEY country (country)
		) {$charset};" );

		$sends = $wpdb->prefix . 'wppn_sends';
		dbDelta( "CREATE TABLE {$sends} (
			id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			title VARCHAR(255) NOT NULL,
			body TEXT NOT NULL,
			url VARCHAR(500) DEFAULT '',
			icon VARCHAR(500) DEFAULT '',
			image VARCHAR(500) NOT NULL DEFAULT '',
			design TINYINT UNSIGNED NOT NULL DEFAULT 2,
			sent_count INT UNSIGNED NOT NULL DEFAULT 0,
			failed_count INT UNSIGNED NOT NULL DEFAULT 0,
			expired_count INT UNSIGNED NOT NULL DEFAULT 0,
			clicks INT UNSIGNED NOT NULL DEFAULT 0,
			total_count INT UNSIGNED NOT NULL DEFAULT 0,
			last_subscriber_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
			status VARCHAR(20) NOT NULL DEFAULT 'complete',
			created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
			PRIMARY KEY  (id),
			KEY status (status)
		) {$charset};" );

		update_option( 'wppn_db_version', WPPN_VERSION );
		update_option( 'wppn_db_edition', 'free' );
		update_option( 'wppn_schema_rev', 7 );

		if ( $wpdb->get_var( "SELECT 1 FROM {$subscribers} WHERE device = '' LIMIT 1" ) && ! wp_next_scheduled( 'wppn_backfill_segments' ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			wp_schedule_single_event( time() + 20, 'wppn_backfill_segments' );
		}

		if ( $wpdb->get_var( "SELECT 1 FROM {$subscribers} WHERE ip_address <> '' LIMIT 1" ) && ! wp_next_scheduled( 'wppn_backfill_countries' ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			wp_schedule_single_event( time() + 30, 'wppn_backfill_countries' );
		}
	}

	function wppn_deep_stripslashes( $value ) {
		$iterations = 0;
		while ( $iterations < 6 ) {
			$stripped = stripslashes( $value );
			if ( $stripped === $value ) {
				break;
			}
			$value = $stripped;
			$iterations++;
		}
		return $value;
	}

	function wppn_fix_legacy_slashes() {
		if ( '1' === get_option( 'wppn_slashes_fixed_1_2_4' ) ) {
			return;
		}
		$keys = array(
			'wppn_thankyou_title',
			'wppn_thankyou_body',
			'wppn_modal_title',
			'wppn_modal_body',
			'wppn_modal_allow_label',
			'wppn_modal_later_label',
			'wppn_site_display_name',
		);
		foreach ( $keys as $key ) {
			$value = get_option( $key );
			if ( is_string( $value ) && false !== strpos( $value, '\\' ) ) {
				update_option( $key, wppn_deep_stripslashes( $value ) );
			}
		}
		update_option( 'wppn_slashes_fixed_1_2_4', '1' );
	}

	add_action( 'admin_init', function () {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$text  = '<h2>' . esc_html__( 'Push notifications', 'bellora-push-notify' ) . '</h2>';
		$text .= '<p class="privacy-policy-tutorial">' . esc_html__( 'Suggested wording for visitors who subscribe to push notifications. Review it, and have it checked for your own situation.', 'bellora-push-notify' ) . '</p>';
		$text .= '<p>' . esc_html__( 'If you choose to receive push notifications, we store a technical subscription address supplied by your browser (and the push service of your browser vendor), your browser and device type, your timezone offset, the date you subscribed, and your country. We use this only to send you the notifications you asked for. You can turn notifications off at any time in your browser settings, and we will remove your subscription when it stops working.', 'bellora-push-notify' ) . '</p>';
		$text .= '<p>' . esc_html__( 'We do not store your IP address.', 'bellora-push-notify' );
		if ( '1' === get_option( 'wppn_country_lookup', '0' ) ) {
			$text .= ' ' . esc_html__( 'To find your country, your IP address is sent once to the ipwho.is service and is not kept by us.', 'bellora-push-notify' );
		}
		$text .= '</p>';
		wp_add_privacy_policy_content( 'Bellora Push Notify', wp_kses_post( $text ) );
	} );

	add_action( 'plugins_loaded', function () {
		if ( get_option( 'wppn_db_version' ) !== WPPN_VERSION || 'free' !== get_option( 'wppn_db_edition' ) || (int) get_option( 'wppn_schema_rev', 0 ) < 7 ) {
			wppn_create_tables();
		}
		wppn_fix_legacy_slashes();
		WPPN_Vapid_Keys::maybe_generate();
	}, 5 );

	function wppn_purge_common_caches() {
		if ( function_exists( 'rocket_clean_domain' ) ) {
			rocket_clean_domain();
		}
		if ( function_exists( 'w3tc_flush_all' ) ) {
			w3tc_flush_all();
		}
		if ( function_exists( 'wp_cache_clear_cache' ) ) {
			wp_cache_clear_cache();
		}
		if ( class_exists( 'LiteSpeed_Cache_API' ) && method_exists( 'LiteSpeed_Cache_API', 'purge_all' ) ) {
			LiteSpeed_Cache_API::purge_all();
		}
		do_action( 'litespeed_purge_all' );
		if ( function_exists( 'wpfc_clear_all_cache' ) ) {
			wpfc_clear_all_cache();
		}
		if ( function_exists( 'sg_cachepress_purge_cache' ) ) {
			sg_cachepress_purge_cache();
		}
		if ( function_exists( 'autoptimize_flush_pagecache' ) ) {
			autoptimize_flush_pagecache();
		}
	}

	add_filter( 'rocket_cache_reject_uri', function ( $uris ) {
		$uris[] = '/' . preg_quote( trim( get_option( 'wppn_sw_path', 'wppn-sw.js' ), '/' ), '/' ) . '$';
		$uris[] = '/wppn-manifest\.json$';
		$uris[] = '/wp-json/wppn/.*';
		return $uris;
	} );
	add_filter( 'w3tc_pgcache_reject_uri', function ( $uris ) {
		$uris[] = '/' . trim( get_option( 'wppn_sw_path', 'wppn-sw.js' ), '/' );
		$uris[] = '/wppn-manifest.json';
		return $uris;
	} );

	add_filter( 'rocket_exclude_defer_js', 'wppn_add_js_src_to_list' );
	add_filter( 'rocket_delay_js_exclusions', 'wppn_add_js_src_to_list' );
	add_filter( 'litespeed_optm_js_defer_exc', 'wppn_add_js_src_to_list' );
	add_filter( 'autoptimize_filter_js_exclude', function ( $exclude ) {
		return $exclude . ( $exclude ? ', ' : '' ) . 'bellora-push-notify/assets/js/subscribe.js';
	} );
	function wppn_add_js_src_to_list( $list ) {
		$list   = is_array( $list ) ? $list : array();
		$list[] = 'bellora-push-notify/assets/js/subscribe.js';
		return $list;
	}

	add_action( 'admin_init', function () {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$sw_path = trim( get_option( 'wppn_sw_path', 'wppn-sw.js' ), '/' );
		$rules   = get_option( 'rewrite_rules' );
		$missing = ! is_array( $rules )
			|| ! isset( $rules[ '^' . $sw_path . '$' ] )
			|| ! isset( $rules['^wppn-manifest\.json$'] );

		if ( $missing ) {
			flush_rewrite_rules( false );
			wppn_purge_common_caches();
		}
	} );

	register_activation_hook( __FILE__, function () {
		wppn_create_tables();
		WPPN_Vapid_Keys::maybe_generate();

		$sw_path = trim( get_option( 'wppn_sw_path', 'wppn-sw.js' ), '/' );
		add_rewrite_rule( '^' . preg_quote( $sw_path, '/' ) . '$', 'index.php?wppn_sw=1', 'top' );
		add_rewrite_rule( '^wppn-manifest\.json$', 'index.php?wppn_manifest=1', 'top' );
		flush_rewrite_rules();

		wppn_purge_common_caches();
	} );

	register_deactivation_hook( __FILE__, function () {
		flush_rewrite_rules();
		$scheduled = wp_next_scheduled( 'wppn_check_abandoned_carts' );
		if ( $scheduled ) {
			wp_unschedule_event( $scheduled, 'wppn_check_abandoned_carts' );
		}
		wp_clear_scheduled_hook( 'wppn_dispatch_due' );
	} );

	/* -----------------------------------------------------------------------
	 * Bootstrap runtime pieces
	 * -------------------------------------------------------------------- */
	add_action( 'plugins_loaded', function () {
		new WPPN_Subscriber_Handler();
		new WPPN_Notification_Sender();
		if ( is_admin() ) {
			new WPPN_Admin_Page();
		}
	} );

	function wppn_size_px( $value, array $legacy, $default, $min, $max ) {
		if ( isset( $legacy[ $value ] ) ) {
			return $legacy[ $value ];
		}
		$n = absint( $value );
		return ( $n >= $min && $n <= $max ) ? $n : $default;
	}

	function wppn_get_popup_style() {
		if ( '1' !== get_option( 'wppn_style_custom', '0' ) ) {
			return array();
		}
		$color = function ( $opt ) {
			return sanitize_hex_color( get_option( $opt, '' ) ) ?: '';
		};
		$px = function ( $opt, $min, $max ) {
			$n = absint( get_option( $opt, 0 ) );
			return ( $n >= $min && $n <= $max ) ? $n : 0;
		};
		return array_filter( array(
			'boxBg'      => $color( 'wppn_box_bg' ),
			'titleColor' => $color( 'wppn_title_color' ),
			'bodyColor'  => $color( 'wppn_body_color' ),
			'titleSize'  => $px( 'wppn_title_size', 12, 40 ),
			'bodySize'   => $px( 'wppn_body_size', 10, 28 ),
			'bellColor'  => $color( 'wppn_pbell_color' ),
			'bellBg'     => $color( 'wppn_pbell_bg' ),
			'bellSize'   => $px( 'wppn_pbell_size', 16, 96 ),
			'floatBg'    => $color( 'wppn_float_bg' ),
			'floatIcon'  => $color( 'wppn_float_icon' ),
		) );
	}

	/**
	 * Real subscriber count line for the popup ("Join 1,250 subscribers").
	 * Empty unless the owner turned it on AND the real count reaches the minimum they set,
	 * so a small list never shows an embarrassing number. Count is cached for an hour.
	 */
	function wppn_social_proof_text() {
		if ( '1' !== get_option( 'wppn_social_proof_enabled', '0' ) ) {
			return '';
		}
		$count = get_transient( 'wppn_subscriber_count' );
		if ( false === $count ) {
			global $wpdb;
			$count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->prefix}wppn_subscribers" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
			set_transient( 'wppn_subscriber_count', $count, HOUR_IN_SECONDS );
		}
		$min = max( 10, absint( get_option( 'wppn_social_proof_min', 100 ) ) );
		if ( (int) $count < $min ) {
			return '';
		}
		$tpl = (string) get_option( 'wppn_social_proof_text', 'Join {count} subscribers' );
		if ( '' === trim( $tpl ) ) {
			$tpl = 'Join {count} subscribers';
		}
		return sanitize_text_field( str_replace( '{count}', number_format_i18n( (int) $count ), $tpl ) );
	}

	/**
	 * Topics shown as chips in popup design 20 (Dashboard > popup text). Returns [ slug => label ].
	 */
	function wppn_interest_options() {
		$raw = (string) get_option( 'wppn_interest_options', 'Deals, News, Updates' );
		$out = array();
		foreach ( explode( ',', $raw ) as $label ) {
			$label = trim( sanitize_text_field( $label ) );
			$label = function_exists( 'mb_substr' ) ? mb_substr( $label, 0, 24 ) : substr( $label, 0, 24 );
			$slug  = sanitize_title( $label );
			if ( '' === $label || '' === $slug || isset( $out[ $slug ] ) ) {
				continue;
			}
			$out[ $slug ] = $label;
			if ( count( $out ) >= 8 ) {
				break;
			}
		}
		return $out;
	}

	/**
	 * One text per line from a textarea option; falls back to $defaults when empty.
	 * Used by the extra text of designs 23, 30 and 31.
	 */
	function wppn_lines_option( $key, $defaults, $max = 6 ) {
		$raw = (string) get_option( $key, '' );
		$out = array();
		foreach ( preg_split( '/\r\n|\r|\n/', $raw ) as $line ) {
			$line = trim( sanitize_text_field( $line ) );
			if ( '' === $line ) {
				continue;
			}
			$out[] = function_exists( 'mb_substr' ) ? mb_substr( $line, 0, 80 ) : substr( $line, 0, 80 );
			if ( count( $out ) >= $max ) {
				break;
			}
		}
		return $out ? $out : $defaults;
	}

	/**
	 * The built-in words for each popup design (title, text, Allow label, decline label).
	 * {site} becomes the site name. Edited words are saved per design in wppn_design_copy.
	 */
	function wppn_design_default_copy( $design ) {
		$all = array(
			1 => array( 't' => 'Stay updated with {site}', 'b' => 'Get notified the moment we publish something new. You can turn this off anytime.', 'a' => 'Allow', 'l' => 'Not now' ),
			2 => array( 't' => 'Never miss a new post', 'b' => 'Allow notifications and we will let you know the moment something new is published.', 'a' => 'Allow', 'l' => 'Not now' ),
		);
		$design = max( 1, min( 2, absint( $design ) ) );
		$row    = $all[ $design ];
		$site   = get_bloginfo( 'name' );
		return array(
			't' => str_replace( '{site}', $site, $row['t'] ),
			'b' => str_replace( '{site}', $site, $row['b'] ),
			'a' => $row['a'],
			'l' => $row['l'],
		);
	}

	/** The words a design will really show: its saved edits on top of its built-in words. */
	function wppn_design_copy( $design ) {
		$design = max( 1, min( 2, absint( $design ) ) );
		$out    = wppn_design_default_copy( $design );
		$saved  = get_option( 'wppn_design_copy', array() );
		if ( is_array( $saved ) && isset( $saved[ $design ] ) && is_array( $saved[ $design ] ) ) {
			foreach ( array( 't', 'b', 'a', 'l' ) as $k ) {
				if ( isset( $saved[ $design ][ $k ] ) && is_string( $saved[ $design ][ $k ] ) ) {
					$out[ $k ] = $saved[ $design ][ $k ];
				}
			}
		}
		return $out;
	}

	/** Box size settings (all optional; empty = the design's own size). */
	function wppn_box_settings() {
		$map = array(
			'w'     => array( 'wppn_box_w', 200, 1400 ),
			'wm'    => array( 'wppn_box_wm', 220, 600 ),
			'minh'  => array( 'wppn_box_minh', 1, 900 ),
			'pad'   => array( 'wppn_box_pad', 0, 80 ),
			'radius'=> array( 'wppn_box_radius', 0, 60 ),
			'btnH'  => array( 'wppn_box_btn_h', 24, 80 ),
			'btnFs' => array( 'wppn_box_btn_fs', 10, 28 ),
			'icon'  => array( 'wppn_box_icon', 16, 160 ),
			'edge'  => array( 'wppn_box_edge', 0, 80 ),
		);
		$out = array();
		foreach ( $map as $key => $def ) {
			$raw = get_option( $def[0], '' );
			if ( '' === $raw || false === $raw || ! is_numeric( $raw ) ) {
				continue;
			}
			$out[ $key ] = max( $def[1], min( $def[2], (int) $raw ) );
		}
		return $out;
	}

	/** One-time move to per-design words and the new width setting. */
	add_action( 'init', function () {
		if ( get_option( 'wppn_copy_migrated' ) ) {
			return;
		}
		update_option( 'wppn_copy_migrated', '1' );
		$cur   = max( 1, min( 2, absint( get_option( 'wppn_popup_design', 1 ) ) ) );
		$stock = array(
			't' => 'Stay updated with ' . get_bloginfo( 'name' ),
			'b' => 'Get notified the moment we publish something new. You can turn this off anytime.',
			'a' => 'Allow',
			'l' => 'Later',
		);
		$opt = array( 't' => 'wppn_modal_title', 'b' => 'wppn_modal_body', 'a' => 'wppn_modal_allow_label', 'l' => 'wppn_modal_later_label' );
		$cp  = array();
		$any = false;
		foreach ( $opt as $k => $name ) {
			$v = get_option( $name, false );
			if ( false === $v ) {
				$cp[ $k ] = wppn_design_default_copy( $cur )[ $k ];
				continue;
			}
			$cp[ $k ] = (string) $v;
			if ( (string) $v !== $stock[ $k ] ) {
				$any = true;
			}
		}
		if ( $any ) {
			update_option( 'wppn_design_copy', array( $cur => $cp ) );
		}
		$old_w = get_option( 'wppn_popup_size', false );
		if ( false !== $old_w && is_numeric( $old_w ) && 360 !== (int) $old_w && false === get_option( 'wppn_box_w', false ) ) {
			update_option( 'wppn_box_w', max( 200, min( 900, (int) $old_w ) ) );
		}
	}, 5 );

	function wppn_dx_defaults() {
		return array(
			'benefits'   => array( 'New posts as they publish', 'Order and delivery updates', 'Turn off any time' ),
			'samples'    => array( 'New post: 5 tips for faster sites', 'Weekend offer: 20% off', 'Your order has shipped' ),
			'topic_desc' => array( 'Articles as they publish', 'Deals and discounts', 'Order and shipping updates' ),
		);
	}

	function wppn_get_front_config() {
		$dx_def = wppn_dx_defaults();
		$dx_avatar = esc_url_raw( (string) get_option( 'wppn_dx_avatar', '' ), array( 'https' ) );
		$interest_list = array();
		foreach ( wppn_interest_options() as $slug => $label ) {
			$interest_list[] = array( 'value' => $slug, 'label' => $label );
		}
		$site_logo  = WPPN_Site_Icon::url( false );
		$raw_design = max( 1, min( 2, absint( get_option( 'wppn_popup_design', 1 ) ) ) );
		$design     = $raw_design;

		// Admins can open any design on the live site with ?wppn_design=NUMBER (see Dashboard > "View on my site").
		// It only changes what this one admin sees and never subscribes anybody.
		$preview_forced = false;
		if ( isset( $_GET['wppn_design'] ) && current_user_can( 'manage_options' ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			$forced = absint( wp_unslash( $_GET['wppn_design'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			if ( $forced >= 1 && $forced <= 2 ) {
				$design         = $forced;
				$preview_forced = true;
			}
		}

		return array(
			'restUrl'                  => esc_url_raw( rest_url( 'wppn/v1' ) ),
			'vapidKey'                 => WPPN_Vapid_Keys::get_public_key(),
			'siteLogo'                 => esc_url_raw( $site_logo ),
			'promptStyle'              => get_option( 'wppn_prompt_style', 'auto' ),
			'bellSize'                 => wppn_size_px( get_option( 'wppn_bell_size', 52 ), array( 'small' => 40, 'medium' => 52, 'large' => 64 ), 52, 24, 128 ),
			'bellPosition'             => get_option( 'wppn_bell_position', 'bottom-right' ),
			'popupSize'                => 360, // The old Popup width setting is gone; width is now Box size > Width (Auto = the design's own size).
			'popupDesign'              => $design,
			'previewForced'            => $preview_forced,
			'box'                      => wppn_box_settings(),
			'popupAccent'              => sanitize_hex_color( get_option( 'wppn_popup_accent', '#2563eb' ) ) ?: '#2563eb',
			'popupPosition'            => get_option( 'wppn_popup_position', 'center' ),
			'popupLogoMode'            => in_array( get_option( 'wppn_logo_mode', 'show' ), array( 'show', 'transparent', 'hide' ), true ) ? get_option( 'wppn_logo_mode', 'show' ) : 'show',
			'popupStyle'               => wppn_get_popup_style(),
			'autoPopupDelay'           => absint( get_option( 'wppn_auto_popup_delay', 5 ) ) * 1000,
			'triggerMode'              => in_array( get_option( 'wppn_trigger_mode', 'delay' ), array( 'delay', 'scroll', 'exit' ), true ) ? get_option( 'wppn_trigger_mode', 'delay' ) : 'delay',
			'triggerScroll'            => max( 10, min( 90, absint( get_option( 'wppn_trigger_scroll', 50 ) ) ) ),
			'trustLine'                => sanitize_text_field( (string) get_option( 'wppn_trust_line', '' ) ),
			'previewText'              => sanitize_text_field( (string) get_option( 'wppn_preview_text', '' ) ) ?: 'New: check out our latest update',
			'socialProof'              => wppn_social_proof_text(),
			'rewardBadge'              => sanitize_text_field( (string) get_option( 'wppn_reward_badge', '' ) ),
			'interestOptions'          => $interest_list,
			'dxBenefits'               => wppn_lines_option( 'wppn_dx_benefits', $dx_def['benefits'] ),
			'dxSamples'                => wppn_lines_option( 'wppn_dx_samples', $dx_def['samples'] ),
			'dxTopicDesc'              => wppn_lines_option( 'wppn_dx_topic_desc', $dx_def['topic_desc'], 8 ),
			'dxName'                   => sanitize_text_field( (string) get_option( 'wppn_dx_name', get_bloginfo( 'name' ) ) ),
			'dxRole'                   => sanitize_text_field( (string) get_option( 'wppn_dx_role', '' ) ),
			'dxAvatar'                 => $dx_avatar,
			'dxSlide'                  => sanitize_text_field( (string) get_option( 'wppn_dx_slide', 'Slide to allow' ) ),
			'dxGuide'                  => sanitize_text_field( (string) get_option( 'wppn_dx_guide', 'Click Allow in the box at the top left' ) ),
			'repromptEnabled'          => '1' === get_option( 'wppn_reprompt_enabled', '0' ),
			'repromptDelaySeconds'     => absint( get_option( 'wppn_reprompt_delay_seconds', 60 ) ),
			'repromptMax'              => absint( get_option( 'wppn_reprompt_max', 10 ) ),
			'showAgainDays'            => absint( get_option( 'wppn_show_again_days', 0 ) ),
			'showAfterPageViews'       => max( 1, absint( get_option( 'wppn_show_after_pageviews', 1 ) ) ),
			'captureUrl'               => get_option( 'wppn_capture_url_method', 'off' ),
			'hideDevices'              => WPPN_Visibility::hidden_devices(),
			'modalTitle'               => apply_filters( 'wppn_modal_title', wppn_design_copy( $design )['t'] ),
			'modalBody'                => apply_filters( 'wppn_modal_body', wppn_design_copy( $design )['b'] ),
			'modalAllowLabel'          => apply_filters( 'wppn_modal_allow_label', wppn_design_copy( $design )['a'] ),
			'declineUrl'               => esc_url_raw( (string) get_option( 'wppn_decline_url', '' ), array( 'http', 'https' ) ),
			'declineNewTab'            => '1' === get_option( 'wppn_decline_newtab', '0' ),
			'modalLaterLabel'          => apply_filters( 'wppn_modal_later_label', wppn_design_copy( $design )['l'] ),
			'thankyouEnabled'          => '1' === get_option( 'wppn_thankyou_enabled', '1' ),
			'thankyouTitle'            => get_option( 'wppn_thankyou_title', "You're subscribed!" ),
			'thankyouBody'             => get_option( 'wppn_thankyou_body', "Thanks for subscribing — we'll let you know when there's something new." ),
			'connectingMessage'        => get_option( 'wppn_connecting_message', 'Turning on notifications…' ),
			'permissionDeniedMessage'  => get_option( 'wppn_permission_denied_message', 'Notifications weren’t enabled. If your browser didn’t show a permission prompt, private/incognito browsing may be blocking it — try a regular window, or check your browser’s site settings.' ),
			'subscribeErrorMessage'    => get_option( 'wppn_subscribe_error_message', 'Something went wrong turning on notifications. Please try again in a moment.' ),
		);
	}

	add_action( 'wp_enqueue_scripts', function () {
		wp_enqueue_style(
			'wppn-subscribe',
			WPPN_PLUGIN_URL . 'assets/css/subscribe.css',
			array(),
			WPPN_VERSION
		);
		wp_enqueue_script(
			'wppn-subscribe',
			WPPN_PLUGIN_URL . 'assets/js/subscribe.js',
			array(),
			WPPN_VERSION,
			'header' !== get_option( 'wppn_script_location', 'footer' )
		);

		wp_localize_script( 'wppn-subscribe', 'WPPN', array_merge( wppn_get_front_config(), array(
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'swUrl'      => home_url( '/?wppn_sw=1' ),
			'swScope'    => '/',
			'hidePrompt' => ! WPPN_Visibility::show_prompt_on_this_request(),
		) ) );
	} );

	/**
	 * [wppn_subscribe_card title="" text="" button=""] - an inline "turn on alerts" card for posts and pages.
	 * It is only a placeholder; subscribe.js builds the card, so the same card also works on any
	 * non-WordPress site with <div data-wppn-inline-card></div>.
	 */
	add_shortcode( 'wppn_subscribe_card', function ( $atts ) {
		$atts = shortcode_atts( array(
			'title'  => 'Never miss a post',
			'text'   => 'Get one alert when we publish something new.',
			'button' => 'Turn on',
			'badge'  => '',
		), $atts, 'wppn_subscribe_card' );
		return '<div data-wppn-inline-card data-title="' . esc_attr( $atts['title'] ) . '" data-text="' . esc_attr( $atts['text'] ) . '" data-button="' . esc_attr( $atts['button'] ) . '" data-badge="' . esc_attr( $atts['badge'] ) . '"></div>';
	} );

	add_shortcode( 'wppn_subscribe_button', function ( $atts ) {
		$atts = shortcode_atts( array( 'text' => 'Enable Notifications' ), $atts );
		return '<button data-wppn-subscribe class="wppn-subscribe-btn">' . esc_html( $atts['text'] ) . '</button>';
	} );

	add_action( 'init', function () {
		$sw_path = trim( get_option( 'wppn_sw_path', 'wppn-sw.js' ), '/' );
		add_rewrite_rule( '^' . preg_quote( $sw_path, '/' ) . '$', 'index.php?wppn_sw=1', 'top' );
		add_rewrite_rule( '^wppn-manifest\.json$', 'index.php?wppn_manifest=1', 'top' );
		add_filter( 'query_vars', function ( $vars ) {
			$vars[] = 'wppn_sw';
			$vars[] = 'wppn_manifest';
			return $vars;
		} );
	} );

	function wppn_send_nocache_signals() {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		nocache_headers();
		header( 'X-LiteSpeed-Cache-Control: no-cache' );
	}

	add_action( 'template_redirect', function () {
		if ( get_query_var( 'wppn_sw' ) ) {
			wppn_send_nocache_signals();
			header( 'Content-Type: application/javascript; charset=utf-8' );
			header( 'Service-Worker-Allowed: /' );
			header( 'X-Content-Type-Options: nosniff' );
			readfile( WPPN_PLUGIN_DIR . 'assets/js/service-worker.js' );
			exit;
		}
		if ( get_query_var( 'wppn_manifest' ) ) {
			wppn_send_nocache_signals();
			$name     = get_bloginfo( 'name' );
			$icon_id  = get_option( 'site_icon' );
			$icon_192 = $icon_id ? wp_get_attachment_image_url( $icon_id, array( 192, 192 ) ) : '';
			$icon_512 = $icon_id ? wp_get_attachment_image_url( $icon_id, 'full' ) : '';
			if ( ! $icon_192 ) {
				$icon_192 = WPPN_PLUGIN_URL . 'assets/img/default-icon-192.png';
			}
			if ( ! $icon_512 ) {
				$icon_512 = WPPN_PLUGIN_URL . 'assets/img/default-icon-512.png';
			}

			$manifest = array(
				'name'             => $name,
				'short_name'       => wp_trim_words( $name, 3, '' ),
				'start_url'        => home_url( '/' ),
				'display'          => 'standalone',
				'background_color' => '#ffffff',
				'theme_color'      => '#2563eb',
				'icons'            => array_values( array_filter( array(
					$icon_192 ? array( 'src' => $icon_192, 'sizes' => '192x192', 'type' => 'image/png' ) : null,
					$icon_512 ? array( 'src' => $icon_512, 'sizes' => '512x512', 'type' => 'image/png' ) : null,
				) ) ),
			);

			header( 'Content-Type: application/manifest+json; charset=utf-8' );
			header( 'X-Content-Type-Options: nosniff' );
			echo wp_json_encode( $manifest );
			exit;
		}
	}, 1 );

	add_action( 'wp_head', function () {
		$icon_id  = get_option( 'site_icon' );
		$icon_url = $icon_id ? wp_get_attachment_image_url( $icon_id, array( 180, 180 ) ) : '';
		if ( ! $icon_url ) {
			$icon_url = WPPN_PLUGIN_URL . 'assets/img/default-icon-180.png';
		}
		?>
		<link rel="manifest" href="<?php echo esc_url( home_url( '/wppn-manifest.json' ) ); ?>">
		<meta name="apple-mobile-web-app-capable" content="yes">
		<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr( get_bloginfo( 'name' ) ); ?>">
		<meta name="theme-color" content="#2563eb">
		<link rel="apple-touch-icon" href="<?php echo esc_url( $icon_url ); ?>">
		<?php
	} );

	add_filter( 'redirect_canonical', function ( $redirect_url ) {
		if ( get_query_var( 'wppn_sw' ) || get_query_var( 'wppn_manifest' ) ) {
			return false;
		}
		return $redirect_url;
	} );
}
