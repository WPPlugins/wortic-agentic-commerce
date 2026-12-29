<?php
/**
 * Settings.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

use Wortic\AgenticCommerce\Core\X402;
use Wortic\AgenticCommerce\Core\Watp_Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Settings {

	const OPTION = 'wortic_ac_settings';

	private static $cache = null;

	public static function defaults() {
		return array(
			'api_key'          => '',
			'node_id'          => '',
			'network'          => 'eip155:84532',
			'pay_to'           => '',
			'facilitator'      => 'https://x402.org/facilitator',
			'facilitator_auth' => '',
			'agents_enabled'   => 'no',
			'announce'         => 'no',
			'human_above'      => '',
			'session_minutes'  => 30,
		);
	}

	public static function all() {
		if ( null === self::$cache ) {
			$saved       = get_option( self::OPTION, array() );
			self::$cache = array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
			if ( '' === self::$cache['node_id'] ) {
				self::$cache['node_id'] = self::default_node_id();
			}
		}
		return self::$cache;
	}

	public static function get( $key ) {
		$all = self::all();
		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	public static function save( array $input ) {
		$current = self::all();
		$clean   = $current;
		$refused = array();

		if ( isset( $input['api_key'] ) ) {
			$key = sanitize_text_field( $input['api_key'] );
			if ( '' === $key || preg_match( '/^[\x21-\x7e]{8,256}$/', $key ) ) {
				$clean['api_key'] = $key;
			} else {
				$refused[] = 'api_key';
			}
		}
		if ( isset( $input['node_id'] ) ) {
			$node = strtolower( sanitize_text_field( $input['node_id'] ) );
			if ( preg_match( '/^[a-z0-9][a-z0-9._-]{1,119}$/', $node ) ) {
				$clean['node_id'] = $node;
			} else {
				$refused[] = 'node_id';
			}
		}
		if ( isset( $input['network'] ) ) {
			$net = sanitize_text_field( $input['network'] );
			if ( X402::network( $net ) ) {
				$clean['network'] = $net;
			} else {
				$refused[] = 'network';
			}
		}
		if ( isset( $input['pay_to'] ) ) {
			$to = sanitize_text_field( $input['pay_to'] );
			if ( '' === $to || X402::is_address( $to ) ) {
				$clean['pay_to'] = $to;
			} else {
				$refused[] = 'pay_to';
			}
		}
		if ( isset( $input['facilitator'] ) ) {
			$fac = esc_url_raw( trim( $input['facilitator'] ), array( 'https' ) );
			if ( '' !== $fac && 0 === strpos( $fac, 'https://' ) ) {
				$clean['facilitator'] = untrailingslashit( $fac );
			} else {
				$refused[] = 'facilitator';
			}
		}
		if ( isset( $input['facilitator_auth'] ) ) {
			$clean['facilitator_auth'] = sanitize_text_field( $input['facilitator_auth'] );
		}
		foreach ( array( 'agents_enabled', 'announce' ) as $flag ) {
			if ( isset( $input[ $flag ] ) ) {
				$clean[ $flag ] = 'yes' === $input[ $flag ] ? 'yes' : 'no';
			}
		}
		if ( isset( $input['human_above'] ) ) {
			$raw = str_replace( ',', '.', sanitize_text_field( $input['human_above'] ) );
			if ( '' === $raw || ( is_numeric( $raw ) && (float) $raw > 0 ) ) {
				$clean['human_above'] = '' === $raw ? '' : (string) (float) $raw;
			} else {
				$refused[] = 'human_above';
			}
		}
		if ( isset( $input['session_minutes'] ) ) {
			$min = absint( $input['session_minutes'] );
			if ( $min >= 5 && $min <= 1440 ) {
				$clean['session_minutes'] = $min;
			} else {
				$refused[] = 'session_minutes';
			}
		}
		update_option( self::OPTION, $clean, false );
		self::$cache = null;
		return $refused;
	}

	public static function can_receive() {
		$s = self::all();
		return 'yes' === $s['agents_enabled'] && X402::is_address( $s['pay_to'] ) && null !== X402::network( $s['network'] );
	}

	public static function watp() {
		return new Watp_Client( new Wp_Http(), (string) self::get( 'api_key' ) );
	}

	public static function masked_key() {
		$k = (string) self::get( 'api_key' );
		if ( strlen( $k ) < 12 ) {
			return '' === $k ? '' : str_repeat( '•', 8 );
		}
		return substr( $k, 0, 6 ) . str_repeat( '•', 8 ) . substr( $k, -4 );
	}

	private static function default_node_id() {
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		$id   = strtolower( preg_replace( '/[^A-Za-z0-9]+/', '-', (string) $host ) );
		return trim( '' !== $id ? $id : 'woocommerce-store', '-' );
	}
}
