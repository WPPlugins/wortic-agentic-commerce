<?php
/**
 * Bootstrap.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Plugin {

	const CRON      = 'wortic_ac_announce';
	const QUERY_VAR = 'wortic_ac_well_known';

	public static function boot() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', array( __CLASS__, 'needs_woocommerce' ) );
			return;
		}
		require_once WORTIC_AC_DIR . 'includes/wp/class-gateway.php';
		add_filter( 'woocommerce_payment_gateways', array( __CLASS__, 'gateway' ) );
		add_filter( 'woocommerce_cancel_unpaid_order', array( 'Wortic\\AgenticCommerce\\Checkout', 'cancel_unpaid' ), 10, 2 );
		add_action( 'rest_api_init', array( 'Wortic\\AgenticCommerce\\Agent_Api', 'routes' ) );
		add_filter( 'rest_exposed_cors_headers', array( 'Wortic\\AgenticCommerce\\Agent_Api', 'expose_headers' ) );
		add_action( 'init', array( __CLASS__, 'rewrite' ) );
		add_filter( 'query_vars', array( __CLASS__, 'query_vars' ) );
		add_action( 'parse_request', array( __CLASS__, 'well_known' ) );
		add_action( self::CRON, array( __CLASS__, 'announce' ) );
		Admin::hooks();
	}

	public static function activate() {
		self::rewrite();
		flush_rewrite_rules();
		if ( ! wp_next_scheduled( self::CRON ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'twicedaily', self::CRON );
		}
	}

	public static function deactivate() {
		wp_clear_scheduled_hook( self::CRON );
		flush_rewrite_rules();
	}

	public static function gateway( $gateways ) {
		$gateways[] = 'Wortic\\AgenticCommerce\\Gateway';
		return $gateways;
	}

	public static function rewrite() {
		add_rewrite_rule( '^\.well-known/ucp/?$', 'index.php?' . self::QUERY_VAR . '=ucp', 'top' );
	}

	public static function query_vars( $vars ) {
		$vars[] = self::QUERY_VAR;
		return $vars;
	}

	public static function well_known( $wp ) {
		// Answered on parse_request, before the canonical redirect would add a trailing slash.
		if ( ! isset( $wp->query_vars[ self::QUERY_VAR ] ) || 'ucp' !== $wp->query_vars[ self::QUERY_VAR ] ) {
			return;
		}
		if ( 'yes' !== Settings::get( 'agents_enabled' ) ) {
			status_header( 404 );
			nocache_headers();
			wp_send_json( array( 'error' => 'not_found' ), 404 );
		}
		header( 'Access-Control-Allow-Origin: *' );
		header( 'Cache-Control: public, max-age=300' );
		wp_send_json( Agent_Api::profile(), 200 );
	}

	public static function announce() {
		$s = Settings::all();
		if ( 'yes' !== $s['announce'] || 'yes' !== $s['agents_enabled'] || '' === $s['api_key'] ) {
			return null;
		}
		$r = Settings::watp()->announce( $s['node_id'], wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ), untrailingslashit( home_url() ), 'woocommerce' );
		update_option(
			'wortic_ac_last_announce',
			array(
				'at'     => time(),
				'status' => $r['status'],
				'error'  => $r['error'],
			),
			false
		);
		return $r;
	}

	public static function needs_woocommerce() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'Wortic Agentic Commerce needs WooCommerce active. Install or activate WooCommerce to use it.', 'wortic-agentic-commerce' ) . '</p></div>';
	}
}
