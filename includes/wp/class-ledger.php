<?php
/**
 * WATP trail of each agent order, stored in order meta.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

use Wortic\AgenticCommerce\Core\Watp_Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Ledger {

	const META_NEG      = '_wortic_ac_watp_negotiation';
	const META_HEAD     = '_wortic_ac_watp_head';
	const META_RECEIPTS = '_wortic_ac_watp_receipts';

	public static function record( \WC_Order $order, $type, array $payload, $sender ) {
		if ( '' === (string) Settings::get( 'api_key' ) ) {
			return null;
		}
		$first = 'HASH_INTEREST' === $type;
		$neg   = (string) $order->get_meta( self::META_NEG );
		$head  = (string) $order->get_meta( self::META_HEAD );
		if ( ! $first && ( '' === $neg || '' === $head ) ) {
			return null;
		}
		$env = Watp_Client::envelope( $type, $payload, $sender, $first ? null : $neg, $first ? null : $head );
		$r   = Settings::watp()->record( $env );
		$ok  = in_array( $r['status'], array( 200, 201 ), true ) && is_array( $r['data'] ) && ! empty( $r['data']['accepted'] );
		// The sale goes on when WATP is down; the gap is left as an order note.
		if ( ! $ok ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: WATP message type, 2: error code. */
					__( 'WATP did not record %1$s (%2$s). The sale goes on; the trail of this order is incomplete.', 'wortic-agentic-commerce' ),
					$type,
					'' !== $r['error'] ? $r['error'] : 'http_' . $r['status']
				)
			);
			return null;
		}
		$entry = array(
			'type'      => $type,
			'id'        => $env['id'],
			'hash'      => $env['hash'],
			'sequence'  => isset( $r['data']['sequence'] ) ? (int) $r['data']['sequence'] : 0,
			'signature' => isset( $r['data']['receipt']['signature'] ) ? (string) $r['data']['receipt']['signature'] : '',
			'at'        => $env['timestamp'],
		);
		if ( $first ) {
			$order->update_meta_data( self::META_NEG, isset( $r['data']['negotiation_id'] ) ? (string) $r['data']['negotiation_id'] : $env['hash'] );
		}
		$receipts   = $order->get_meta( self::META_RECEIPTS );
		$receipts   = is_array( $receipts ) ? $receipts : array();
		$receipts[] = $entry;
		$order->update_meta_data( self::META_HEAD, $env['hash'] );
		$order->update_meta_data( self::META_RECEIPTS, $receipts );
		$order->save();
		return $entry;
	}

	public static function summary( \WC_Order $order ) {
		$receipts = $order->get_meta( self::META_RECEIPTS );
		return array(
			'node'           => 'watp.wortic.com',
			'negotiation_id' => (string) $order->get_meta( self::META_NEG ),
			'head'           => (string) $order->get_meta( self::META_HEAD ),
			'messages'       => is_array( $receipts ) ? array_values( $receipts ) : array(),
			'verify'         => 'https://watp.wortic.com/api/v1/node',
		);
	}

	public static function verify( \WC_Order $order ) {
		$out      = array(
			'receipts'    => 0,
			'valid'       => 0,
			'chain_valid' => null,
			'error'       => '',
		);
		$receipts = $order->get_meta( self::META_RECEIPTS );
		$receipts = is_array( $receipts ) ? $receipts : array();
		$key      = self::node_key();
		foreach ( $receipts as $entry ) {
			++$out['receipts'];
			if ( '' !== $key && Watp_Client::receipt_valid( $entry['hash'], $entry['signature'], $key ) ) {
				++$out['valid'];
			}
		}
		$neg = (string) $order->get_meta( self::META_NEG );
		if ( '' !== $neg ) {
			$r = Settings::watp()->negotiation( $neg );
			if ( 200 === $r['status'] && is_array( $r['data'] ) ) {
				$out['chain_valid'] = ! empty( $r['data']['chain_valid'] );
			} else {
				$out['error'] = $r['error'];
			}
		}
		return $out;
	}

	public static function node_key() {
		$key = get_transient( 'wortic_ac_watp_node_key' );
		if ( is_string( $key ) && preg_match( '/^[0-9a-f]{64}$/', $key ) ) {
			return $key;
		}
		$r = Settings::watp()->node();
		if ( 200 === $r['status'] && isset( $r['data']['public_key_hex'] ) && preg_match( '/^[0-9a-f]{64}$/', $r['data']['public_key_hex'] ) ) {
			set_transient( 'wortic_ac_watp_node_key', $r['data']['public_key_hex'], DAY_IN_SECONDS );
			return $r['data']['public_key_hex'];
		}
		return '';
	}
}
