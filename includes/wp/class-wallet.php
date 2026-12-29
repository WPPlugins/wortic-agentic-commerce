<?php
/**
 * Wallet balance and agent payments.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

use Wortic\AgenticCommerce\Core\X402;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Wallet {
	public static function balance( $fresh = false ) {
		$s   = Settings::all();
		$out = array(
			'ok'      => false,
			'units'   => '0',
			'amount'  => '0.00',
			'network' => (string) $s['network'],
			'address' => (string) $s['pay_to'],
			'error'   => '',
		);
		$net = X402::network( $out['network'] );
		if ( ! $net || ! X402::is_address( $out['address'] ) ) {
			$out['error'] = 'no_wallet';
			return $out;
		}
		$key = 'wortic_ac_bal_' . md5( $out['network'] . $out['address'] );
		$hit = $fresh ? false : get_transient( $key );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$http = new Wp_Http();
		$r    = $http->request( 'POST', $net['rpc'], array( 'content-type' => 'application/json' ), X402::balance_call( $out['network'], $out['address'] ), 10 );
		$data = 200 === $r['status'] ? json_decode( $r['body'], true ) : null;
		if ( is_array( $data ) && isset( $data['result'] ) && is_string( $data['result'] ) ) {
			$out['ok']     = true;
			$out['units']  = X402::hex_to_dec( $data['result'] );
			$out['amount'] = X402::format_units( $out['units'] );
			set_transient( $key, $out, MINUTE_IN_SECONDS );
		} else {
			$out['error'] = '' !== $r['error'] ? $r['error'] : 'rpc_' . $r['status'];
		}
		return $out;
	}

	public static function received( $limit = 20 ) {
		return wc_get_orders(
			array(
				'limit'          => max( 1, min( 100, (int) $limit ) ),
				'created_via'    => Checkout::CREATED_VIA,
				'payment_method' => Checkout::GATEWAY,
				'status'         => wc_get_is_paid_statuses(),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);
	}

	public static function recent( $limit = 10 ) {
		return wc_get_orders(
			array(
				'limit'       => max( 1, min( 100, (int) $limit ) ),
				'created_via' => Checkout::CREATED_VIA,
				'orderby'     => 'date',
				'order'       => 'DESC',
			)
		);
	}
}
