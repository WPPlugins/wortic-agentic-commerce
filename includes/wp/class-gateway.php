<?php
/**
 * Payment method of agent orders. Never offered on the shop checkout.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Gateway extends \WC_Payment_Gateway {
	public function __construct() {
		$this->id                 = Checkout::GATEWAY;
		$this->method_title       = __( 'Wortic: USDC paid by AI agents (x402)', 'wortic-agentic-commerce' );
		$this->method_description = __( 'AI agents pay agent orders in USDC through x402. It does not show on the shop checkout. Settings are in the Wortic menu.', 'wortic-agentic-commerce' );
		$this->title              = __( 'USDC paid by an AI agent (x402)', 'wortic-agentic-commerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products' );
		$this->init_form_fields();
		$this->init_settings();
		$this->enabled = Settings::can_receive() ? 'yes' : 'no';
	}

	public function init_form_fields() {
		$this->form_fields = array();
	}

	public function admin_options() {
		echo '<h2>' . esc_html( $this->method_title ) . '</h2>';
		echo '<p>' . esc_html( $this->method_description ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( admin_url( 'admin.php?page=wortic-agentic-commerce&tab=settings' ) ) . '">' . esc_html__( 'Open Wortic settings', 'wortic-agentic-commerce' ) . '</a></p>';
	}

	public function is_available() {
		return false;
	}
}
