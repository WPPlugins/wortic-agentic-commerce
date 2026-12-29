<?php
/**
 * Agent checkout sessions backed by regular orders.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

use Wortic\AgenticCommerce\Core\Fx;
use Wortic\AgenticCommerce\Core\X402;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Checkout {

	const UCP_VERSION = '2026-08-25';
	const GATEWAY     = 'wortic_x402';
	const CREATED_VIA = 'wortic_agent';
	const MAX_LINES   = 50;
	const MAX_QTY     = 999;

	public static function create( array $body ) {
		if ( ! Settings::can_receive() ) {
			return self::error( 503, 'agents_closed', __( 'This store is not taking agent orders right now.', 'wortic-agentic-commerce' ) );
		}
		$lines = isset( $body['line_items'] ) && is_array( $body['line_items'] ) ? array_values( $body['line_items'] ) : array();
		if ( ! $lines || count( $lines ) > self::MAX_LINES ) {
			return self::error( 400, 'invalid_line_items', __( 'Send line_items: 1 to 50 items, each with item.id and quantity.', 'wortic-agentic-commerce' ) );
		}

		$picked = array();
		foreach ( $lines as $i => $line ) {
			$id  = '';
			$qty = 1;
			if ( is_array( $line ) ) {
				$id  = isset( $line['item']['id'] ) ? (string) $line['item']['id'] : ( isset( $line['id'] ) ? (string) $line['id'] : '' );
				$qty = isset( $line['quantity'] ) ? (int) $line['quantity'] : 1;
			}
			$product = '' !== $id ? Catalog::find( sanitize_text_field( $id ) ) : null;
			$path    = '$.line_items[' . $i . ']';
			if ( ! $product ) {
				return self::error( 400, 'not_found', __( 'Product not found or not for sale.', 'wortic-agentic-commerce' ), $path );
			}
			if ( $product->is_type( 'variable' ) ) {
				return self::error( 400, 'variant_required', __( 'This product has variants: send the variant id from the catalog.', 'wortic-agentic-commerce' ), $path );
			}
			if ( $qty < 1 || $qty > self::MAX_QTY ) {
				return self::error( 400, 'invalid_quantity', __( 'Quantity must be between 1 and 999.', 'wortic-agentic-commerce' ), $path );
			}
			if ( ! $product->is_purchasable() || ! $product->is_in_stock() || ! $product->has_enough_stock( $qty ) ) {
				return self::error( 409, 'out_of_stock', __( 'Not enough stock for this item.', 'wortic-agentic-commerce' ), $path );
			}
			$picked[] = array( $product, $qty );
		}

		$address = self::address( isset( $body['fulfillment']['address'] ) && is_array( $body['fulfillment']['address'] ) ? $body['fulfillment']['address'] : array() );
		$ship    = false;
		foreach ( $picked as $p ) {
			$ship = $ship || $p[0]->needs_shipping();
		}
		$rates = array();
		if ( $ship ) {
			if ( '' === $address['country'] ) {
				return self::error( 400, 'fulfillment_address_required', __( 'These items ship: send fulfillment.address with country, region, locality, postal_code and street_address.', 'wortic-agentic-commerce' ), '$.fulfillment.address' );
			}
			$rates = self::shipping_rates( $picked, $address );
			if ( ! $rates ) {
				return self::error( 409, 'no_shipping', __( 'The store does not ship to this address.', 'wortic-agentic-commerce' ), '$.fulfillment.address' );
			}
		}

		$currency = get_woocommerce_currency();
		// The rate is frozen in the order so the price does not move while the agent pays.
		$fx       = self::rate( $currency );
		if ( ! $fx ) {
			return self::error( 503, 'no_rate', __( 'USDC payment needs the store currency in USD or BRL, and the exchange rate is not available now.', 'wortic-agentic-commerce' ) );
		}

		$order = wc_create_order(
			array(
				'status'      => 'pending',
				'created_via' => self::CREATED_VIA,
			)
		);
		if ( is_wp_error( $order ) ) {
			return self::error( 500, 'order_failed', __( 'The order could not be created.', 'wortic-agentic-commerce' ) );
		}
		foreach ( $picked as $p ) {
			$order->add_product( $p[0], $p[1] );
		}
		$buyer = isset( $body['buyer'] ) && is_array( $body['buyer'] ) ? $body['buyer'] : array();
		if ( isset( $buyer['email'] ) && is_email( $buyer['email'] ) ) {
			$order->set_billing_email( sanitize_email( $buyer['email'] ) );
		}
		if ( ! empty( $buyer['full_name'] ) ) {
			$name = explode( ' ', sanitize_text_field( $buyer['full_name'] ), 2 );
			$order->set_billing_first_name( $name[0] );
			$order->set_billing_last_name( isset( $name[1] ) ? $name[1] : '' );
		}
		if ( '' !== $address['country'] ) {
			$order->set_address( self::wc_address( $address ), 'billing' );
			$order->set_address( self::wc_address( $address ), 'shipping' );
		}
		if ( $rates ) {
			$want   = isset( $body['fulfillment']['option_id'] ) ? sanitize_text_field( (string) $body['fulfillment']['option_id'] ) : '';
			$chosen = isset( $rates[ $want ] ) ? $rates[ $want ] : reset( $rates );
			$item   = new \WC_Order_Item_Shipping();
			$item->set_props(
				array(
					'method_title' => $chosen->get_label(),
					'method_id'    => $chosen->get_method_id(),
					'instance_id'  => $chosen->get_instance_id(),
					'total'        => wc_format_decimal( $chosen->get_cost() ),
					'taxes'        => array( 'total' => $chosen->get_taxes() ),
				)
			);
			$order->add_item( $item );
			$order->update_meta_data( '_wortic_ac_shipping_options', self::options_out( $rates ) );
		}
		$order->set_payment_method( self::GATEWAY );
		$order->set_payment_method_title( __( 'USDC paid by an AI agent (x402)', 'wortic-agentic-commerce' ) );
		$order->calculate_totals( true );

		$s       = Settings::all();
		$session = 'wac_' . wp_generate_password( 32, false, false );
		$units   = X402::to_units( (float) $order->get_total() * $fx['usd_per_unit'] );
		$expires = time() + 60 * (int) $s['session_minutes'];
		$agent   = isset( $body['agent'] ) && is_array( $body['agent'] ) ? $body['agent'] : array();
		$agent_id  = isset( $agent['id'] ) ? strtolower( preg_replace( '/[^A-Za-z0-9._-]/', '', (string) $agent['id'] ) ) : '';
		$agent_url = isset( $agent['url'] ) ? esc_url_raw( (string) $agent['url'], array( 'https' ) ) : '';
		$escalate  = '' !== $s['human_above'] && (float) $order->get_total() > (float) $s['human_above'];

		$order->update_meta_data( '_wortic_ac_session', $session );
		$order->update_meta_data( '_wortic_ac_units', $units );
		$order->update_meta_data( '_wortic_ac_network', $s['network'] );
		$order->update_meta_data( '_wortic_ac_pay_to', $s['pay_to'] );
		$order->update_meta_data( '_wortic_ac_rate', $fx['rate'] );
		$order->update_meta_data( '_wortic_ac_rate_source', $fx['source'] );
		$order->update_meta_data( '_wortic_ac_rate_date', $fx['date'] );
		$order->update_meta_data( '_wortic_ac_expires', $expires );
		$order->update_meta_data( '_wortic_ac_agent', '' !== $agent_id ? substr( $agent_id, 0, 120 ) : 'agent' );
		$order->update_meta_data( '_wortic_ac_escalate', $escalate ? 'yes' : 'no' );
		$order->add_order_note(
			sprintf(
				/* translators: 1: agent id, 2: USDC amount, 3: network name. */
				__( 'Order opened by AI agent %1$s. Price: %2$s USDC on %3$s.', 'wortic-agentic-commerce' ),
				'' !== $agent_id ? $agent_id : 'agent',
				X402::format_units( $units ),
				X402::network( $s['network'] )['label']
			)
		);
		$order->save();

		$deal = self::deal_payload( $order, '' !== $agent_url ? $agent_url : self::session_url( $session ) );
		Ledger::record( $order, 'HASH_INTEREST', $deal, '' !== $agent_id ? $agent_id : 'agent' );
		$proposal            = $deal;
		$proposal['payment'] = self::payment_terms( $order );
		Ledger::record( $order, 'HASH_PROPOSAL', $proposal, (string) $s['node_id'] );
		if ( $escalate ) {
			$wait           = $deal;
			$wait['reason'] = 'above_owner_limit';
			Ledger::record( $order, 'HASH_WAITING_HUMAN', $wait, (string) $s['node_id'] );
		}
		return array(
			'status'  => 201,
			'data'    => self::render( $order ),
			'headers' => array(),
		);
	}

	public static function get( $session ) {
		$order = self::find( $session );
		if ( ! $order ) {
			return self::error( 404, 'not_found', __( 'Checkout session not found.', 'wortic-agentic-commerce' ) );
		}
		self::expire_if_late( $order );
		return array(
			'status'  => 200,
			'data'    => self::render( $order ),
			'headers' => array(),
		);
	}

	public static function complete( $session, $signature, $resource ) {
		$order = self::find( $session );
		if ( ! $order ) {
			return self::error( 404, 'not_found', __( 'Checkout session not found.', 'wortic-agentic-commerce' ) );
		}
		if ( $order->is_paid() ) {
			return array(
				'status'  => 200,
				'data'    => self::render( $order ),
				'headers' => array(),
			);
		}
		if ( self::expire_if_late( $order ) || ! $order->has_status( 'pending' ) ) {
			return self::error( 409, 'session_closed', __( 'This session is closed. Open a new one.', 'wortic-agentic-commerce' ), '', $order );
		}
		if ( 'yes' === $order->get_meta( '_wortic_ac_escalate' ) ) {
			return self::error( 409, 'requires_escalation', __( 'This order is above the store limit for agents: a person must finish it at continue_url.', 'wortic-agentic-commerce' ), '', $order );
		}
		$req = self::requirements( $order );
		if ( ! $req ) {
			return self::error( 503, 'agents_closed', __( 'The store payment settings changed. Open a new session.', 'wortic-agentic-commerce' ) );
		}
		/* translators: %s: order number. */
		$what    = sprintf( __( 'Order %s', 'wortic-agentic-commerce' ), $order->get_order_number() );
		$needed  = X402::payment_required( $resource, $what, $req );
		$headers = array( 'PAYMENT-REQUIRED' => X402::header_value( $needed ) );
		if ( '' === $signature ) {
			return self::payment_error( $order, $needed, $headers, 'payment_required', __( 'Pay with x402: sign the transfer in PAYMENT-REQUIRED and send it in PAYMENT-SIGNATURE.', 'wortic-agentic-commerce' ) );
		}
		$payload = X402::read_signature( $signature );
		if ( ! $payload ) {
			return self::payment_error( $order, $needed, $headers, 'invalid_payload', __( 'PAYMENT-SIGNATURE is not a base64 x402 v2 payment.', 'wortic-agentic-commerce' ) );
		}
		$bad = X402::mismatch( $payload, $req, time() );
		if ( '' !== $bad ) {
			return self::payment_error( $order, $needed, $headers, $bad, __( 'The signed payment does not match this order (network, token, receiver, amount or time).', 'wortic-agentic-commerce' ) );
		}

		// One settlement per order, even when the agent retries in parallel.
		$lock = 'wortic_ac_lock_' . $order->get_id();
		if ( ! add_option( $lock, time(), '', false ) ) {
			$since = (int) get_option( $lock );
			if ( time() - $since < 120 ) {
				return self::error( 409, 'in_progress', __( 'This payment is already being processed. Read the session again in a few seconds.', 'wortic-agentic-commerce' ) );
			}
			update_option( $lock, time(), false );
		}
		$s    = Settings::all();
		$http = new Wp_Http();
		$body = X402::facilitator_body( $payload, $req );
		$ver  = X402::facilitator( $http, $s['facilitator'], 'verify', $body, $s['facilitator_auth'] );
		if ( null === $ver ) {
			delete_option( $lock );
			return self::error( 503, 'facilitator_unavailable', __( 'The payment facilitator did not answer. Try again in a minute.', 'wortic-agentic-commerce' ) );
		}
		if ( empty( $ver['isValid'] ) ) {
			delete_option( $lock );
			$reason = isset( $ver['invalidReason'] ) ? sanitize_key( (string) $ver['invalidReason'] ) : 'payment_invalid';
			$order->add_order_note(
				/* translators: %s: reason code from the facilitator. */
				sprintf( __( 'Agent payment refused by the facilitator: %s.', 'wortic-agentic-commerce' ), $reason )
			);
			$headers['PAYMENT-RESPONSE'] = X402::header_value(
				array(
					'success'     => false,
					'errorReason' => $reason,
					'transaction' => '',
					'network'     => $req['network'],
				)
			);
			return self::payment_error( $order, $needed, $headers, $reason, __( 'The facilitator refused the payment.', 'wortic-agentic-commerce' ) );
		}
		$set = X402::facilitator( $http, $s['facilitator'], 'settle', $body, $s['facilitator_auth'] );
		if ( null === $set ) {
			delete_option( $lock );
			return self::error( 503, 'facilitator_unavailable', __( 'The payment facilitator did not answer. Try again in a minute.', 'wortic-agentic-commerce' ) );
		}
		$headers['PAYMENT-RESPONSE'] = X402::header_value( $set );
		$tx                          = isset( $set['transaction'] ) ? (string) $set['transaction'] : '';
		if ( empty( $set['success'] ) || ! preg_match( '/^0x[0-9a-fA-F]{64}$/', $tx ) ) {
			delete_option( $lock );
			return self::payment_error( $order, $needed, $headers, 'settlement_failed', __( 'The payment was valid but could not be settled on chain.', 'wortic-agentic-commerce' ) );
		}
		$payer = isset( $set['payer'] ) && X402::is_address( $set['payer'] ) ? (string) $set['payer'] : '';
		$net   = X402::network( $req['network'] );
		$order->update_meta_data( '_wortic_ac_tx', $tx );
		$order->update_meta_data( '_wortic_ac_payer', $payer );
		$order->payment_complete( $tx );
		$order->add_order_note(
			sprintf(
				/* translators: 1: USDC amount, 2: network, 3: transaction link. */
				__( 'Paid by the agent: %1$s USDC on %2$s. Transaction: %3$s', 'wortic-agentic-commerce' ),
				X402::format_units( $req['amount'] ),
				$net['label'],
				$net['explorer'] . '/tx/' . $tx
			)
		);
		$deal                       = self::deal_payload( $order, self::session_url( $session ) );
		$deal['payment']            = self::payment_terms( $order );
		$deal['payment']['tx']      = $tx;
		$deal['payment']['payer']   = $payer;
		$deal['payment']['receipt'] = $net['explorer'] . '/tx/' . $tx;
		$deal['order_id']           = (string) $order->get_order_number();
		Ledger::record( $order, 'HASH_CONCLUDED', $deal, (string) $s['node_id'] );
		delete_option( $lock );
		return array(
			'status'  => 200,
			'data'    => self::render( wc_get_order( $order->get_id() ) ),
			'headers' => $headers,
		);
	}

	public static function cancel( $session ) {
		$order = self::find( $session );
		if ( ! $order ) {
			return self::error( 404, 'not_found', __( 'Checkout session not found.', 'wortic-agentic-commerce' ) );
		}
		if ( $order->has_status( 'pending' ) ) {
			$order->update_status( 'cancelled', __( 'Cancelled by the AI agent.', 'wortic-agentic-commerce' ) );
			Ledger::record( $order, 'HASH_CANCELLED', array( 'reason' => 'buyer_cancelled' ), (string) $order->get_meta( '_wortic_ac_agent' ) );
		}
		return array(
			'status'  => 200,
			'data'    => self::render( wc_get_order( $order->get_id() ) ),
			'headers' => array(),
		);
	}

	public static function render( \WC_Order $order ) {
		$currency = $order->get_currency();
		$lines    = array();
		foreach ( $order->get_items() as $item_id => $item ) {
			$qty     = max( 1, (int) $item->get_quantity() );
			$product = $item->get_product();
			$lines[] = array(
				'id'       => (string) $item_id,
				'item'     => array(
					'id'    => (string) ( $item->get_variation_id() ? $item->get_variation_id() : $item->get_product_id() ),
					'title' => wp_strip_all_tags( $item->get_name() ),
					'price' => Catalog::minor( (float) $item->get_subtotal() / $qty ),
					'url'   => $product ? $product->get_permalink() : '',
				),
				'quantity' => $qty,
				'totals'   => array(
					array(
						'type'   => 'subtotal',
						'amount' => Catalog::minor( $item->get_subtotal() ),
					),
					array(
						'type'   => 'total',
						'amount' => Catalog::minor( (float) $item->get_total() + (float) $item->get_total_tax() ),
					),
				),
			);
		}
		$totals = array(
			array(
				'type'   => 'subtotal',
				'amount' => Catalog::minor( $order->get_subtotal() ),
			),
		);
		if ( (float) $order->get_discount_total() > 0 ) {
			$totals[] = array(
				'type'   => 'discount',
				'amount' => -Catalog::minor( $order->get_discount_total() ),
			);
		}
		if ( $order->get_items( 'shipping' ) ) {
			$totals[] = array(
				'type'   => 'fulfillment',
				'amount' => Catalog::minor( (float) $order->get_shipping_total() + (float) $order->get_shipping_tax() ),
			);
		}
		if ( (float) $order->get_total_tax() > 0 ) {
			$totals[] = array(
				'type'   => 'tax',
				'amount' => Catalog::minor( $order->get_total_tax() ),
			);
		}
		$totals[] = array(
			'type'   => 'total',
			'amount' => Catalog::minor( $order->get_total() ),
		);

		$out = array(
			'ucp'          => array(
				'version'      => self::UCP_VERSION,
				'status'       => 'success',
				'capabilities' => array( 'dev.ucp.shopping.checkout' => array( array( 'version' => self::UCP_VERSION ) ) ),
			),
			'id'           => (string) $order->get_meta( '_wortic_ac_session' ),
			'status'       => self::status( $order ),
			'currency'     => $currency,
			'line_items'   => $lines,
			'totals'       => $totals,
			'payment'      => array( 'handlers' => self::handlers( $order ) ),
			'continue_url' => $order->get_checkout_payment_url(),
			'expires_at'   => gmdate( 'Y-m-d\TH:i:s\Z', (int) $order->get_meta( '_wortic_ac_expires' ) ),
			'links'        => self::links(),
			'watp'         => Ledger::summary( $order ),
		);
		$options = $order->get_meta( '_wortic_ac_shipping_options' );
		if ( is_array( $options ) && $options ) {
			$shipping           = $order->get_items( 'shipping' );
			$first              = reset( $shipping );
			$out['fulfillment'] = array(
				'options'  => $options,
				'selected' => $first ? $first->get_method_id() . ':' . $first->get_instance_id() : '',
			);
		}
		if ( $order->is_paid() ) {
			$out['order'] = array(
				'id'            => (string) $order->get_order_number(),
				'status'        => $order->get_status(),
				'permalink_url' => $order->get_view_order_url(),
				'payment'       => array(
					'transaction' => (string) $order->get_meta( '_wortic_ac_tx' ),
					'payer'       => (string) $order->get_meta( '_wortic_ac_payer' ),
				),
			);
		}
		return $out;
	}

	public static function find( $session ) {
		if ( ! preg_match( '/^wac_[A-Za-z0-9]{32}$/', (string) $session ) ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'limit'       => 1,
				'status'      => array_keys( wc_get_order_statuses() ),
				'created_via' => self::CREATED_VIA,
				'meta_query'  => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one indexed lookup per agent call.
					array(
						'key'   => '_wortic_ac_session',
						'value' => $session,
					),
				),
			)
		);
		return $orders ? $orders[0] : null;
	}

	public static function requirements( \WC_Order $order ) {
		$minutes = (int) Settings::get( 'session_minutes' );
		return X402::requirements(
			(string) $order->get_meta( '_wortic_ac_network' ),
			(string) $order->get_meta( '_wortic_ac_units' ),
			(string) $order->get_meta( '_wortic_ac_pay_to' ),
			max( 60, min( 3600, 60 * $minutes ) )
		);
	}

	public static function cancel_unpaid( $cancel, $order ) {
		return $cancel || ( $order instanceof \WC_Order && self::CREATED_VIA === $order->get_created_via() );
	}

	private static function expire_if_late( \WC_Order $order ) {
		$exp = (int) $order->get_meta( '_wortic_ac_expires' );
		if ( $order->has_status( 'pending' ) && $exp > 0 && time() > $exp ) {
			$order->update_status( 'cancelled', __( 'Agent session expired without payment.', 'wortic-agentic-commerce' ) );
			Ledger::record( $order, 'HASH_CANCELLED', array( 'reason' => 'expired' ), (string) Settings::get( 'node_id' ) );
			return true;
		}
		return false;
	}

	private static function status( \WC_Order $order ) {
		if ( $order->is_paid() ) {
			return 'completed';
		}
		if ( ! $order->has_status( 'pending' ) ) {
			return 'canceled';
		}
		return 'yes' === $order->get_meta( '_wortic_ac_escalate' ) ? 'requires_escalation' : 'ready_for_complete';
	}

	private static function handlers( \WC_Order $order ) {
		$req = self::requirements( $order );
		$out = array();
		if ( $req ) {
			$out[] = array(
				'id'      => 'com.wortic.x402',
				'name'    => 'x402',
				'spec'    => 'https://www.x402.org/',
				'config'  => $req,
				'display' => array(
					'amount'        => X402::format_units( $req['amount'] ),
					'token'         => 'USDC',
					'network'       => X402::network( $req['network'] )['label'],
					'exchange_rate' => array(
						'source' => (string) $order->get_meta( '_wortic_ac_rate_source' ),
						'date'   => (string) $order->get_meta( '_wortic_ac_rate_date' ),
						'rate'   => (float) $order->get_meta( '_wortic_ac_rate' ),
					),
				),
			);
		}
		$out[] = array(
			'id'           => 'com.wortic.human',
			'name'         => 'store_checkout',
			'continue_url' => $order->get_checkout_payment_url(),
		);
		return $out;
	}

	private static function links() {
		$links = array();
		$terms = wc_terms_and_conditions_page_id();
		if ( $terms ) {
			$links[] = array(
				'type' => 'terms_of_service',
				'url'  => get_permalink( $terms ),
			);
		}
		$privacy = get_privacy_policy_url();
		if ( $privacy ) {
			$links[] = array(
				'type' => 'privacy_policy',
				'url'  => $privacy,
			);
		}
		return $links;
	}

	private static function deal_payload( \WC_Order $order, $buyer_url ) {
		$lines = array();
		foreach ( $order->get_items() as $item ) {
			$product = $item->get_product();
			$qty     = max( 1, (int) $item->get_quantity() );
			$lines[] = array(
				'sku'        => $product && '' !== $product->get_sku() ? $product->get_sku() : (string) $item->get_product_id(),
				'item'       => wp_strip_all_tags( $item->get_name() ),
				'qty'        => $qty,
				'unit_price' => (float) wc_format_decimal( (float) $item->get_subtotal() / $qty, wc_get_price_decimals() ),
			);
		}
		return array(
			/* translators: %d: number of items. */
			'item'       => sprintf( _n( 'Order with %d item', 'Order with %d items', count( $lines ), 'wortic-agentic-commerce' ), count( $lines ) ),
			'sku'        => 'order-' . $order->get_id(),
			'qty'        => 1,
			'unit_price' => (float) wc_format_decimal( $order->get_total(), wc_get_price_decimals() ),
			'currency'   => $order->get_currency(),
			'buyer_url'  => $buyer_url,
			'store'      => (string) Settings::get( 'node_id' ),
			'lines'      => $lines,
		);
	}

	private static function payment_terms( \WC_Order $order ) {
		$net = X402::network( (string) $order->get_meta( '_wortic_ac_network' ) );
		return array(
			'method'     => 'x402',
			'network'    => (string) $order->get_meta( '_wortic_ac_network' ),
			'asset'      => $net ? $net['asset'] : '',
			'amount'     => (string) $order->get_meta( '_wortic_ac_units' ),
			'pay_to'     => (string) $order->get_meta( '_wortic_ac_pay_to' ),
			'expires_at' => gmdate( 'Y-m-d\TH:i:s\Z', (int) $order->get_meta( '_wortic_ac_expires' ) ),
		);
	}

	public static function session_url( $session ) {
		return rest_url( 'wortic/v1/ucp/checkout-sessions/' . $session );
	}

	private static function rate( $currency ) {
		$key = 'wortic_ac_fx_' . strtolower( $currency );
		$fx  = get_transient( $key );
		if ( is_array( $fx ) && isset( $fx['usd_per_unit'] ) ) {
			return $fx;
		}
		$fx = Fx::usd_rate( new Wp_Http(), $currency, time() );
		if ( $fx ) {
			set_transient( $key, $fx, 30 * MINUTE_IN_SECONDS );
		}
		return $fx;
	}

	private static function address( array $a ) {
		$get = static function ( $k ) use ( $a ) {
			return isset( $a[ $k ] ) && is_scalar( $a[ $k ] ) ? sanitize_text_field( (string) $a[ $k ] ) : '';
		};
		$country = strtoupper( $get( 'country' ) ? $get( 'country' ) : $get( 'address_country' ) );
		return array(
			'country'  => preg_match( '/^[A-Z]{2}$/', $country ) ? $country : '',
			'state'    => strtoupper( $get( 'region' ) ? $get( 'region' ) : $get( 'address_region' ) ),
			'city'     => $get( 'locality' ) ? $get( 'locality' ) : $get( 'address_locality' ),
			'postcode' => $get( 'postal_code' ),
			'address'  => $get( 'street_address' ),
			'address2' => $get( 'extended_address' ),
		);
	}

	private static function wc_address( array $a ) {
		return array(
			'country'   => $a['country'],
			'state'     => $a['state'],
			'city'      => $a['city'],
			'postcode'  => $a['postcode'],
			'address_1' => $a['address'],
			'address_2' => $a['address2'],
		);
	}

	private static function shipping_rates( array $picked, array $address ) {
		if ( function_exists( 'wc_load_cart' ) && null === WC()->cart ) {
			wc_load_cart(); // Some shipping methods (free shipping minimum) read the cart subtotal.
		}
		$contents = array();
		$total    = 0.0;
		foreach ( $picked as $i => $p ) {
			$line              = (float) wc_get_price_excluding_tax( $p[0] ) * $p[1];
			$total            += $line;
			$contents[ 'l' . $i ] = array(
				'key'               => 'l' . $i,
				'product_id'        => $p[0]->get_parent_id() ? $p[0]->get_parent_id() : $p[0]->get_id(),
				'variation_id'      => $p[0]->get_parent_id() ? $p[0]->get_id() : 0,
				'variation'         => array(),
				'quantity'          => $p[1],
				'data'              => $p[0],
				'line_total'        => $line,
				'line_tax'          => 0,
				'line_subtotal'     => $line,
				'line_subtotal_tax' => 0,
			);
		}
		$package = array(
			'contents'        => $contents,
			'contents_cost'   => $total,
			'applied_coupons' => array(),
			'user'            => array( 'ID' => 0 ),
			'cart_subtotal'   => $total,
			'destination'     => array(
				'country'   => $address['country'],
				'state'     => $address['state'],
				'postcode'  => $address['postcode'],
				'city'      => $address['city'],
				'address'   => $address['address'],
				'address_1' => $address['address'],
				'address_2' => $address['address2'],
			),
		);
		$calc  = WC()->shipping()->calculate_shipping_for_package( $package );
		$rates = array();
		foreach ( isset( $calc['rates'] ) ? $calc['rates'] : array() as $rate ) {
			$rates[ $rate->get_method_id() . ':' . $rate->get_instance_id() ] = $rate;
		}
		uasort(
			$rates,
			static function ( $a, $b ) {
				return (float) $a->get_cost() <=> (float) $b->get_cost();
			}
		);
		return $rates;
	}

	private static function options_out( array $rates ) {
		$out = array();
		foreach ( $rates as $id => $rate ) {
			$out[] = array(
				'id'     => (string) $id,
				'title'  => wp_strip_all_tags( $rate->get_label() ),
				'amount' => Catalog::minor( (float) $rate->get_cost() + array_sum( (array) $rate->get_taxes() ) ),
			);
		}
		return $out;
	}

	private static function payment_error( \WC_Order $order, array $needed, array $headers, $code, $message ) {
		$needed['error']  = $code;
		$data             = self::render( $order );
		$data['x402']     = $needed;
		$data['messages'] = array(
			array(
				'type'     => 'error',
				'code'     => $code,
				'content'  => $message,
				'severity' => 'recoverable',
			),
		);
		$headers['PAYMENT-REQUIRED'] = X402::header_value( $needed );
		return array(
			'status'  => 402,
			'data'    => $data,
			'headers' => $headers,
		);
	}

	public static function error( $status, $code, $message, $path = '', $order = null ) {
		$msg = array(
			'type'     => 'error',
			'code'     => $code,
			'content'  => $message,
			'severity' => $status >= 500 || 404 === $status ? 'unrecoverable' : 'recoverable',
		);
		if ( '' !== $path ) {
			$msg['path'] = $path;
		}
		$data = $order instanceof \WC_Order ? self::render( $order ) : array(
			'ucp' => array(
				'version' => self::UCP_VERSION,
				'status'  => 'error',
			),
		);
		$data['messages'] = array( $msg );
		return array(
			'status'  => (int) $status,
			'data'    => $data,
			'headers' => array(),
		);
	}
}
