<?php
/**
 * Admin screens.
 *
 * @package Wortic\AgenticCommerce
 */

namespace Wortic\AgenticCommerce;

use Wortic\AgenticCommerce\Core\X402;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Admin {

	const PAGE = 'wortic-agentic-commerce';
	const CAP  = 'manage_woocommerce';

	private static $hook = '';

	public static function hooks() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'assets' ) );
		add_action( 'admin_post_wortic_ac_save', array( __CLASS__, 'save' ) );
		add_action( 'admin_post_wortic_ac_test', array( __CLASS__, 'test' ) );
		add_action( 'admin_post_wortic_ac_announce', array( __CLASS__, 'announce_now' ) );
		add_action( 'admin_post_wortic_ac_balance', array( __CLASS__, 'refresh_balance' ) );
		add_action( 'admin_post_wortic_ac_verify', array( __CLASS__, 'verify_order' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( WORTIC_AC_FILE ), array( __CLASS__, 'action_links' ) );
	}

	public static function menu() {
		self::$hook = add_menu_page(
			__( 'Wortic Agentic Commerce', 'wortic-agentic-commerce' ),
			__( 'Wortic', 'wortic-agentic-commerce' ),
			self::CAP,
			self::PAGE,
			array( __CLASS__, 'render' ),
			WORTIC_AC_URL . 'assets/img/wortic-logo-menu.png',
			56
		);
	}

	public static function action_links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Settings', 'wortic-agentic-commerce' ) . '</a>' );
		return $links;
	}

	public static function assets( $hook ) {
		wp_add_inline_style( 'admin-menu', '#adminmenu .toplevel_page_wortic-agentic-commerce .wp-menu-image img{width:20px;height:20px;opacity:1}' );
		if ( $hook !== self::$hook ) {
			return;
		}
		wp_enqueue_style( 'wortic-ac-admin', WORTIC_AC_URL . 'assets/css/admin.css', array(), WORTIC_AC_VERSION );
		wp_enqueue_script( 'wortic-ac-admin', WORTIC_AC_URL . 'assets/js/admin.js', array(), WORTIC_AC_VERSION, true );
		$net = X402::network( (string) Settings::get( 'network' ) );
		wp_localize_script(
			'wortic-ac-admin',
			'worticAc',
			array(
				'chainId'  => $net ? '0x' . dechex( $net['chain_id'] ) : '',
				'chain'    => $net ? $net['label'] : '',
				'rpc'      => $net ? $net['rpc'] : '',
				'explorer' => $net ? $net['explorer'] : '',
				'asset'    => $net ? $net['asset'] : '',
				'from'     => (string) Settings::get( 'pay_to' ),
				'text'     => array(
					'copied'     => __( 'Copied', 'wortic-agentic-commerce' ),
					'noWallet'   => __( 'No wallet in this browser. Open the link below in your wallet app to approve.', 'wortic-agentic-commerce' ),
					'badAddress' => __( 'The address must start with 0x and have 40 characters after it.', 'wortic-agentic-commerce' ),
					'badAmount'  => __( 'Type an amount above zero, with up to 6 decimals.', 'wortic-agentic-commerce' ),
					'badRequest' => __( 'This payment request could not be read. Paste an ethereum: link or an address.', 'wortic-agentic-commerce' ),
					'wrongFrom'  => __( 'The wallet in this browser is not the store wallet. Switch accounts to send from the store wallet.', 'wortic-agentic-commerce' ),
					'sent'       => __( 'Sent to the network. Transaction:', 'wortic-agentic-commerce' ),
					'refused'    => __( 'The wallet did not send:', 'wortic-agentic-commerce' ),
					'confirm'    => __( 'Confirm in your wallet:', 'wortic-agentic-commerce' ),
				),
			)
		);
	}

	public static function url( $tab = 'overview' ) {
		return add_query_arg(
			array(
				'page' => self::PAGE,
				'tab'  => $tab,
			),
			admin_url( 'admin.php' )
		);
	}

	public static function render() {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You cannot manage this store.', 'wortic-agentic-commerce' ) );
		}
		$tabs = array(
			'overview' => __( 'Overview', 'wortic-agentic-commerce' ),
			'wallet'   => __( 'Wallet', 'wortic-agentic-commerce' ),
			'agents'   => __( 'Agents', 'wortic-agentic-commerce' ),
			'settings' => __( 'Settings', 'wortic-agentic-commerce' ),
		);
		$tab  = isset( $_GET['tab'] ) ? sanitize_key( wp_unslash( $_GET['tab'] ) ) : 'overview'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only tab switch.
		if ( ! isset( $tabs[ $tab ] ) ) {
			$tab = 'overview';
		}
		echo '<div class="wrap wortic-ac">';
		echo '<header class="wortic-ac__head"><img src="' . esc_url( WORTIC_AC_URL . 'assets/img/wortic-wordmark.png' ) . '" alt="' . esc_attr__( 'Wortic', 'wortic-agentic-commerce' ) . '" width="147" height="51" />';
		echo '<div><h1>' . esc_html__( 'Agentic Commerce', 'wortic-agentic-commerce' ) . '</h1><p>' . esc_html__( 'AI agents find your products, pay in USDC and every deal gets a signed receipt.', 'wortic-agentic-commerce' ) . '</p></div></header>';
		echo '<hr class="wp-header-end" />';
		self::notice();
		echo '<nav class="nav-tab-wrapper wortic-ac__tabs">';
		foreach ( $tabs as $id => $label ) {
			echo '<a class="nav-tab' . ( $id === $tab ? ' nav-tab-active' : '' ) . '" href="' . esc_url( self::url( $id ) ) . '"' . ( $id === $tab ? ' aria-current="page"' : '' ) . '>' . esc_html( $label ) . '</a>';
		}
		echo '</nav><div class="wortic-ac__body">';
		switch ( $tab ) {
			case 'wallet':
				self::tab_wallet();
				break;
			case 'agents':
				self::tab_agents();
				break;
			case 'settings':
				self::tab_settings();
				break;
			default:
				self::tab_overview();
		}
		echo '</div></div>';
	}

	private static function tab_overview() {
		$s       = Settings::all();
		$balance = Wallet::balance();
		$paid    = Wallet::received( 100 );
		$usage   = '' !== $s['api_key'] ? self::usage() : null;
		echo '<div class="wortic-ac__stats">';
		self::stat( __( 'Wallet balance', 'wortic-agentic-commerce' ), $balance['ok'] ? $balance['amount'] . ' USDC' : '—', $balance['ok'] ? X402::network( $balance['network'] )['label'] : __( 'Add the wallet in Settings', 'wortic-agentic-commerce' ) );
		self::stat( __( 'Paid agent orders', 'wortic-agentic-commerce' ), (string) count( $paid ), __( 'last 100', 'wortic-agentic-commerce' ) );
		self::stat( __( 'WATP messages this month', 'wortic-agentic-commerce' ), $usage ? (string) $usage['used'] : '—', $usage ? ( null === $usage['limit'] ? __( 'no limit', 'wortic-agentic-commerce' ) : sprintf( /* translators: %s: plan limit. */ __( 'of %s in the plan', 'wortic-agentic-commerce' ), number_format_i18n( (int) $usage['limit'] ) ) ) : __( 'Connect your Wortic key', 'wortic-agentic-commerce' ) );
		self::stat( __( 'Open to agents', 'wortic-agentic-commerce' ), 'yes' === $s['agents_enabled'] ? __( 'Yes', 'wortic-agentic-commerce' ) : __( 'No', 'wortic-agentic-commerce' ), Settings::can_receive() ? __( 'Taking orders', 'wortic-agentic-commerce' ) : __( 'Not taking orders', 'wortic-agentic-commerce' ) );
		echo '</div>';

		$steps = array(
			array( '' !== $s['api_key'], __( 'Connect your Wortic account key', 'wortic-agentic-commerce' ), __( 'Create it at app.wortic.com/api-dados. It records each deal on WATP with a signed receipt.', 'wortic-agentic-commerce' ) ),
			array( X402::is_address( $s['pay_to'] ), __( 'Add the wallet that receives USDC', 'wortic-agentic-commerce' ), __( 'Use the same address you registered at Wortic. Only the public address is stored here.', 'wortic-agentic-commerce' ) ),
			array( 'yes' === $s['agents_enabled'], __( 'Open the store to agents', 'wortic-agentic-commerce' ), __( 'Turns on the catalog, the checkout for agents and /.well-known/ucp.', 'wortic-agentic-commerce' ) ),
			array( 'yes' === $s['announce'], __( 'List the store in the WATP registry', 'wortic-agentic-commerce' ), __( 'Agents that look for sellers on WATP find your store.', 'wortic-agentic-commerce' ) ),
		);
		echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'Get ready in four steps', 'wortic-agentic-commerce' ) . '</h2><ol class="wortic-ac__steps">';
		foreach ( $steps as $step ) {
			echo '<li class="' . ( $step[0] ? 'is-done' : 'is-todo' ) . '"><span class="wortic-ac__dot" aria-hidden="true"></span><div><strong>' . esc_html( $step[1] ) . '</strong> <span class="screen-reader-text">' . ( $step[0] ? esc_html__( '(done)', 'wortic-agentic-commerce' ) : esc_html__( '(to do)', 'wortic-agentic-commerce' ) ) . '</span><p>' . esc_html( $step[2] ) . '</p></div></li>';
		}
		echo '</ol><p><a class="button button-primary" href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Open settings', 'wortic-agentic-commerce' ) . '</a></p></section>';
		self::orders_table( Wallet::recent( 10 ), __( 'Latest agent orders', 'wortic-agentic-commerce' ) );
	}

	private static function tab_wallet() {
		$s       = Settings::all();
		$net     = X402::network( (string) $s['network'] );
		$balance = Wallet::balance();
		if ( ! $net || ! X402::is_address( $s['pay_to'] ) ) {
			echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'No wallet yet', 'wortic-agentic-commerce' ) . '</h2><p>' . esc_html__( 'Add the address that receives USDC in Settings to see the balance, receive, transfer and pay.', 'wortic-agentic-commerce' ) . '</p><p><a class="button button-primary" href="' . esc_url( self::url( 'settings' ) ) . '">' . esc_html__( 'Open settings', 'wortic-agentic-commerce' ) . '</a></p></section>';
			self::bank_card();
			return;
		}
		echo '<div class="wortic-ac__grid">';

		echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'Balance', 'wortic-agentic-commerce' ) . '</h2>';
		if ( $balance['ok'] ) {
			echo '<p class="wortic-ac__big">' . esc_html( $balance['amount'] ) . ' <span>USDC</span></p>';
		} else {
			/* translators: %s: error code. */
			echo '<p class="wortic-ac__warn">' . esc_html( sprintf( __( 'The network did not answer (%s). Try again.', 'wortic-agentic-commerce' ), $balance['error'] ) ) . '</p>';
		}
		echo '<p class="description">' . esc_html( $net['label'] ) . ( $net['test'] ? ' · ' . esc_html__( 'test network, no real money', 'wortic-agentic-commerce' ) : '' ) . '</p>';
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wortic_ac_balance" />';
		wp_nonce_field( 'wortic_ac_balance' );
		echo '<button class="button">' . esc_html__( 'Refresh', 'wortic-agentic-commerce' ) . '</button> <a class="button button-link" href="' . esc_url( $net['explorer'] . '/address/' . $s['pay_to'] ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Full history on the network', 'wortic-agentic-commerce' ) . '</a></form></section>';

		$receive = X402::eip681( $s['network'], $s['pay_to'] );
		echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'Add balance', 'wortic-agentic-commerce' ) . '</h2><p>' . esc_html__( 'Send USDC to this address, on this network only:', 'wortic-agentic-commerce' ) . '</p>';
		echo '<p class="wortic-ac__copy"><code id="wortic-ac-address">' . esc_html( $s['pay_to'] ) . '</code> <button type="button" class="button" data-wortic-copy="wortic-ac-address">' . esc_html__( 'Copy', 'wortic-agentic-commerce' ) . '</button></p>';
		echo '<p class="description">' . esc_html( $net['label'] ) . ' · USDC <code>' . esc_html( $net['asset'] ) . '</code></p>';
		echo '<p><a class="button" href="' . esc_url( $receive, array( 'ethereum' ) ) . '">' . esc_html__( 'Open in a wallet app', 'wortic-agentic-commerce' ) . '</a></p></section>';
		echo '</div>';

		echo '<div class="wortic-ac__grid">';
		self::send_form( 'transfer', __( 'Transfer', 'wortic-agentic-commerce' ), __( 'Send USDC from the store wallet to another address. You approve in your own wallet; the plugin never sees your key.', 'wortic-agentic-commerce' ) );
		self::send_form( 'pay', __( 'Pay', 'wortic-agentic-commerce' ), __( 'Paste a payment request (an ethereum: link) or an address, check the amount and approve in your wallet.', 'wortic-agentic-commerce' ) );
		echo '</div>';

		echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'Statement: received from agents', 'wortic-agentic-commerce' ) . '</h2>';
		$rows = Wallet::received( 50 );
		if ( ! $rows ) {
			echo '<p>' . esc_html__( 'No agent payments yet.', 'wortic-agentic-commerce' ) . '</p>';
		} else {
			echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Date', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Order', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'USDC', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Store total', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Paid by', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Transaction', 'wortic-agentic-commerce' ) . '</th></tr></thead><tbody>';
			foreach ( $rows as $o ) {
				$tx    = (string) $o->get_meta( '_wortic_ac_tx' );
				$on    = X402::network( (string) $o->get_meta( '_wortic_ac_network' ) );
				$payer = (string) $o->get_meta( '_wortic_ac_payer' );
				echo '<tr><td>' . esc_html( $o->get_date_paid() ? wc_format_datetime( $o->get_date_paid(), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ) . '</td>';
				echo '<td><a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a></td>';
				echo '<td>' . esc_html( X402::format_units( (string) $o->get_meta( '_wortic_ac_units' ) ) ) . '</td>';
				echo '<td>' . wp_kses_post( $o->get_formatted_order_total() ) . '</td>';
				echo '<td><code>' . esc_html( '' !== $payer ? substr( $payer, 0, 6 ) . '…' . substr( $payer, -4 ) : '—' ) . '</code></td>';
				echo '<td>' . ( $on && '' !== $tx ? '<a href="' . esc_url( $on['explorer'] . '/tx/' . $tx ) . '" target="_blank" rel="noopener noreferrer"><code>' . esc_html( substr( $tx, 0, 10 ) . '…' ) . '</code></a>' : '—' ) . '</td></tr>';
			}
			echo '</tbody></table>';
		}
		echo '</section>';
		self::bank_card();
	}

	private static function send_form( $kind, $title, $help ) {
		$id = 'wortic-ac-' . $kind;
		echo '<section class="wortic-ac__card"><h2>' . esc_html( $title ) . '</h2><p>' . esc_html( $help ) . '</p>';
		echo '<form class="wortic-ac__send" data-wortic-send="' . esc_attr( $kind ) . '" novalidate>';
		if ( 'pay' === $kind ) {
			echo '<p><label for="' . esc_attr( $id ) . '-request">' . esc_html__( 'Payment request or address', 'wortic-agentic-commerce' ) . '</label><input class="large-text code" id="' . esc_attr( $id ) . '-request" name="request" type="text" autocomplete="off" placeholder="ethereum:0x…" /></p>';
		} else {
			echo '<p><label for="' . esc_attr( $id ) . '-to">' . esc_html__( 'Send to (address)', 'wortic-agentic-commerce' ) . '</label><input class="large-text code" id="' . esc_attr( $id ) . '-to" name="to" type="text" autocomplete="off" placeholder="0x…" /></p>';
		}
		echo '<p><label for="' . esc_attr( $id ) . '-amount">' . esc_html__( 'Amount in USDC', 'wortic-agentic-commerce' ) . '</label><input class="regular-text" id="' . esc_attr( $id ) . '-amount" name="amount" type="text" inputmode="decimal" autocomplete="off" placeholder="10.00" /></p>';
		echo '<p><button type="submit" class="button button-primary">' . esc_html( 'pay' === $kind ? __( 'Review and pay', 'wortic-agentic-commerce' ) : __( 'Review and send', 'wortic-agentic-commerce' ) ) . '</button></p>';
		echo '<div class="wortic-ac__result" role="status" aria-live="polite"></div></form></section>';
	}

	private static function bank_card() {
		echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'Wortic Bank account in reais', 'wortic-agentic-commerce' ) . '</h2><p>' . esc_html__( 'Balance, statement and Pix of your account in reais are in the Wortic app, with your login.', 'wortic-agentic-commerce' ) . '</p><p><a class="button" href="' . esc_url( 'https://app.wortic.com/baas' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open Wortic Bank', 'wortic-agentic-commerce' ) . '</a></p></section>';
	}

	private static function tab_agents() {
		$s    = Settings::all();
		$last = get_option( 'wortic_ac_last_announce' );
		$ends = array(
			__( 'UCP profile', 'wortic-agentic-commerce' )          => home_url( '/.well-known/ucp' ),
			__( 'UCP profile (REST)', 'wortic-agentic-commerce' )   => rest_url( Agent_Api::NS . '/ucp/profile' ),
			__( 'Catalog search', 'wortic-agentic-commerce' )       => rest_url( Agent_Api::NS . '/ucp/catalog/search' ),
			__( 'Checkout for agents', 'wortic-agentic-commerce' )  => rest_url( Agent_Api::NS . '/ucp/checkout-sessions' ),
			__( 'Product feed (ACP)', 'wortic-agentic-commerce' )   => rest_url( Agent_Api::NS . '/acp/feed' ),
		);
		echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'Where agents find your store', 'wortic-agentic-commerce' ) . '</h2>';
		if ( 'yes' !== $s['agents_enabled'] ) {
			echo '<p class="wortic-ac__warn">' . esc_html__( 'Closed to agents. Turn it on in Settings.', 'wortic-agentic-commerce' ) . '</p>';
		}
		echo '<table class="widefat striped"><tbody>';
		$i = 0;
		foreach ( $ends as $label => $url ) {
			++$i;
			echo '<tr><th scope="row">' . esc_html( $label ) . '</th><td><code id="wortic-ac-end-' . esc_attr( (string) $i ) . '">' . esc_html( $url ) . '</code></td><td><button type="button" class="button" data-wortic-copy="wortic-ac-end-' . esc_attr( (string) $i ) . '">' . esc_html__( 'Copy', 'wortic-agentic-commerce' ) . '</button></td></tr>';
		}
		echo '</tbody></table></section>';

		echo '<section class="wortic-ac__card"><h2>' . esc_html__( 'WATP registry', 'wortic-agentic-commerce' ) . '</h2>';
		/* translators: %s: node id. */
		echo '<p>' . esc_html( sprintf( __( 'Your store is the node %s. While listed, agents that search WATP for sellers see it. The plugin repeats the listing twice a day.', 'wortic-agentic-commerce' ), $s['node_id'] ) ) . '</p>';
		if ( is_array( $last ) && ! empty( $last['at'] ) ) {
			$ok = 200 === (int) $last['status'];
			/* translators: 1: date and time, 2: result. */
			echo '<p class="' . ( $ok ? 'wortic-ac__ok' : 'wortic-ac__warn' ) . '">' . esc_html( sprintf( __( 'Last listing: %1$s (%2$s).', 'wortic-agentic-commerce' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $last['at'] ), $ok ? __( 'listed', 'wortic-agentic-commerce' ) : (string) $last['error'] ) ) . '</p>';
		}
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wortic_ac_announce" />';
		wp_nonce_field( 'wortic_ac_announce' );
		$can = 'yes' === $s['announce'] && 'yes' === $s['agents_enabled'] && '' !== $s['api_key'];
		echo '<button class="button"' . disabled( ! $can, true, false ) . '>' . esc_html__( 'List now', 'wortic-agentic-commerce' ) . '</button>';
		if ( ! $can ) {
			echo ' <span class="description">' . esc_html__( 'Needs the key, the store open to agents and the registry option on.', 'wortic-agentic-commerce' ) . '</span>';
		}
		echo '</form></section>';
		self::orders_table( Wallet::recent( 20 ), __( 'Agent orders and their signed receipts', 'wortic-agentic-commerce' ), true );
	}

	private static function tab_settings() {
		$s = Settings::all();
		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wortic-ac__card"><input type="hidden" name="action" value="wortic_ac_save" />';
		wp_nonce_field( 'wortic_ac_save' );
		echo '<h2>' . esc_html__( 'Wortic account', 'wortic-agentic-commerce' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row"><label for="wortic-ac-key">' . esc_html__( 'Account key', 'wortic-agentic-commerce' ) . '</label></th><td><input id="wortic-ac-key" name="wortic_ac[api_key]" type="password" class="regular-text code" autocomplete="off" placeholder="' . esc_attr( '' !== Settings::masked_key() ? Settings::masked_key() : 'wk_…' ) . '" />';
		echo '<p class="description">' . esc_html__( 'Created at app.wortic.com/api-dados. Leave empty to keep the current one.', 'wortic-agentic-commerce' ) . '</p>';
		if ( '' !== $s['api_key'] ) {
			echo '<label><input type="checkbox" name="wortic_ac_remove_key" value="1" /> ' . esc_html__( 'Remove the saved key', 'wortic-agentic-commerce' ) . '</label>';
		}
		echo '</td></tr>';
		self::text_row( 'node_id', __( 'Store id on WATP', 'wortic-agentic-commerce' ), $s['node_id'], __( 'Lowercase letters, numbers, dots and dashes.', 'wortic-agentic-commerce' ) );
		echo '</tbody></table>';

		echo '<h2>' . esc_html__( 'Receiving from agents', 'wortic-agentic-commerce' ) . '</h2><table class="form-table" role="presentation"><tbody>';
		echo '<tr><th scope="row">' . esc_html__( 'Open to agents', 'wortic-agentic-commerce' ) . '</th><td><input type="hidden" name="wortic_ac[agents_enabled]" value="no" /><label><input type="checkbox" name="wortic_ac[agents_enabled]" value="yes"' . checked( 'yes', $s['agents_enabled'], false ) . ' /> ' . esc_html__( 'Agents can read the catalog and buy', 'wortic-agentic-commerce' ) . '</label></td></tr>';
		echo '<tr><th scope="row"><label for="wortic-ac-network">' . esc_html__( 'Network', 'wortic-agentic-commerce' ) . '</label></th><td><select id="wortic-ac-network" name="wortic_ac[network]">';
		foreach ( X402::NETWORKS as $id => $n ) {
			echo '<option value="' . esc_attr( $id ) . '"' . selected( $id, $s['network'], false ) . '>' . esc_html( $n['label'] . ( $n['test'] ? ' · ' . __( 'test', 'wortic-agentic-commerce' ) : '' ) ) . '</option>';
		}
		echo '</select><p class="description">' . esc_html__( 'Start on Base Sepolia (test). Move to Base when the facilitator for real money is set.', 'wortic-agentic-commerce' ) . '</p></td></tr>';
		self::text_row( 'pay_to', __( 'Receiving wallet (USDC)', 'wortic-agentic-commerce' ), $s['pay_to'], __( 'Public address only (0x…). Use the one registered at Wortic.', 'wortic-agentic-commerce' ), 'code' );
		self::text_row( 'facilitator', __( 'x402 facilitator', 'wortic-agentic-commerce' ), $s['facilitator'], __( 'It checks the agent signature and settles on chain. x402.org serves only the test network.', 'wortic-agentic-commerce' ), 'code' );
		echo '<tr><th scope="row"><label for="wortic-ac-fauth">' . esc_html__( 'Facilitator authorization', 'wortic-agentic-commerce' ) . '</label></th><td><input id="wortic-ac-fauth" name="wortic_ac[facilitator_auth]" type="password" class="regular-text code" autocomplete="off" value="" placeholder="' . esc_attr( '' !== $s['facilitator_auth'] ? '••••••••' : '' ) . '" /><p class="description">' . esc_html__( 'Only if your facilitator asks for it (sent as the Authorization header). Leave empty to keep.', 'wortic-agentic-commerce' ) . '</p></td></tr>';
		self::text_row( 'human_above', __( 'Ask a person above', 'wortic-agentic-commerce' ), $s['human_above'], __( 'Orders above this total (store currency) wait for a person to pay at the order page. Empty: agents can pay any order.', 'wortic-agentic-commerce' ) );
		self::text_row( 'session_minutes', __( 'Minutes to pay', 'wortic-agentic-commerce' ), (string) $s['session_minutes'], __( 'After this, the unpaid agent order is cancelled. From 5 to 1440.', 'wortic-agentic-commerce' ) );
		echo '<tr><th scope="row">' . esc_html__( 'WATP registry', 'wortic-agentic-commerce' ) . '</th><td><input type="hidden" name="wortic_ac[announce]" value="no" /><label><input type="checkbox" name="wortic_ac[announce]" value="yes"' . checked( 'yes', $s['announce'], false ) . ' /> ' . esc_html__( 'List the store name and address in the public WATP registry', 'wortic-agentic-commerce' ) . '</label></td></tr>';
		echo '</tbody></table>';
		submit_button( __( 'Save', 'wortic-agentic-commerce' ) );
		echo '</form>';

		echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" class="wortic-ac__card"><input type="hidden" name="action" value="wortic_ac_test" />';
		wp_nonce_field( 'wortic_ac_test' );
		echo '<h2>' . esc_html__( 'Check the connection', 'wortic-agentic-commerce' ) . '</h2><p>' . esc_html__( 'Reads the plan usage with your key and the WATP node key. Nothing is recorded.', 'wortic-agentic-commerce' ) . '</p>';
		echo '<button class="button">' . esc_html__( 'Check now', 'wortic-agentic-commerce' ) . '</button></form>';
	}

	private static function text_row( $key, $label, $value, $help, $class = '' ) {
		$id = 'wortic-ac-' . str_replace( '_', '-', $key );
		echo '<tr><th scope="row"><label for="' . esc_attr( $id ) . '">' . esc_html( $label ) . '</label></th><td><input id="' . esc_attr( $id ) . '" name="wortic_ac[' . esc_attr( $key ) . ']" type="text" class="' . esc_attr( 'code' === $class ? 'large-text code' : 'regular-text' ) . '" value="' . esc_attr( $value ) . '" autocomplete="off" /><p class="description">' . esc_html( $help ) . '</p></td></tr>';
	}

	private static function orders_table( $orders, $title, $receipts = false ) {
		echo '<section class="wortic-ac__card"><h2>' . esc_html( $title ) . '</h2>';
		if ( ! $orders ) {
			echo '<p>' . esc_html__( 'No agent orders yet.', 'wortic-agentic-commerce' ) . '</p></section>';
			return;
		}
		echo '<table class="widefat striped"><thead><tr><th>' . esc_html__( 'Order', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Date', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Agent', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Total', 'wortic-agentic-commerce' ) . '</th><th>' . esc_html__( 'Status', 'wortic-agentic-commerce' ) . '</th>';
		if ( $receipts ) {
			echo '<th>' . esc_html__( 'WATP', 'wortic-agentic-commerce' ) . '</th><th></th>';
		}
		echo '</tr></thead><tbody>';
		foreach ( $orders as $o ) {
			echo '<tr><td><a href="' . esc_url( $o->get_edit_order_url() ) . '">#' . esc_html( $o->get_order_number() ) . '</a></td>';
			echo '<td>' . esc_html( $o->get_date_created() ? wc_format_datetime( $o->get_date_created(), get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) : '' ) . '</td>';
			echo '<td><code>' . esc_html( (string) $o->get_meta( '_wortic_ac_agent' ) ) . '</code></td>';
			echo '<td>' . wp_kses_post( $o->get_formatted_order_total() ) . '</td>';
			echo '<td>' . esc_html( wc_get_order_status_name( $o->get_status() ) ) . '</td>';
			if ( $receipts ) {
				$sum = Ledger::summary( $o );
				/* translators: %d: number of recorded messages. */
				echo '<td>' . esc_html( sprintf( _n( '%d message', '%d messages', count( $sum['messages'] ), 'wortic-agentic-commerce' ), count( $sum['messages'] ) ) ) . '</td><td>';
				if ( $sum['messages'] ) {
					echo '<form method="post" action="' . esc_url( admin_url( 'admin-post.php' ) ) . '"><input type="hidden" name="action" value="wortic_ac_verify" /><input type="hidden" name="order_id" value="' . esc_attr( (string) $o->get_id() ) . '" />';
					wp_nonce_field( 'wortic_ac_verify_' . $o->get_id() );
					echo '<button class="button button-small">' . esc_html__( 'Check receipts', 'wortic-agentic-commerce' ) . '</button></form>';
				}
				echo '</td>';
			}
			echo '</tr>';
		}
		echo '</tbody></table></section>';
	}

	private static function stat( $label, $value, $hint ) {
		echo '<div class="wortic-ac__stat"><span class="wortic-ac__stat-label">' . esc_html( $label ) . '</span><strong class="wortic-ac__stat-value">' . esc_html( $value ) . '</strong><span class="wortic-ac__stat-hint">' . esc_html( $hint ) . '</span></div>';
	}

	private static function usage() {
		$hit = get_transient( 'wortic_ac_usage' );
		if ( is_array( $hit ) ) {
			return $hit;
		}
		$r = Settings::watp()->usage();
		if ( 200 !== $r['status'] || ! is_array( $r['data'] ) ) {
			return null;
		}
		$out = array(
			'used'  => isset( $r['data']['used'] ) ? (int) $r['data']['used'] : 0,
			'limit' => isset( $r['data']['limit'] ) ? (int) $r['data']['limit'] : null,
		);
		set_transient( 'wortic_ac_usage', $out, 5 * MINUTE_IN_SECONDS );
		return $out;
	}

	public static function save() {
		self::guard( 'wortic_ac_save' );
		$raw = isset( $_POST['wortic_ac'] ) && is_array( $_POST['wortic_ac'] ) ? map_deep( wp_unslash( $_POST['wortic_ac'] ), 'sanitize_text_field' ) : array(); // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- nonce checked by guard() above; sanitized by map_deep and again in Settings::save.
		if ( isset( $raw['api_key'] ) && '' === $raw['api_key'] ) {
			unset( $raw['api_key'] );
		}
		if ( isset( $raw['facilitator_auth'] ) && '' === $raw['facilitator_auth'] ) {
			unset( $raw['facilitator_auth'] );
		}
		if ( ! empty( $_POST['wortic_ac_remove_key'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Missing -- nonce checked by guard() above.
			$raw['api_key'] = '';
		}
		$refused = Settings::save( $raw );
		delete_transient( 'wortic_ac_usage' );
		if ( $refused ) {
			$labels  = array(
				'api_key'         => __( 'Account key', 'wortic-agentic-commerce' ),
				'node_id'         => __( 'Store id on WATP', 'wortic-agentic-commerce' ),
				'network'         => __( 'Network', 'wortic-agentic-commerce' ),
				'pay_to'          => __( 'Receiving wallet (USDC)', 'wortic-agentic-commerce' ),
				'facilitator'     => __( 'x402 facilitator', 'wortic-agentic-commerce' ),
				'human_above'     => __( 'Ask a person above', 'wortic-agentic-commerce' ),
				'session_minutes' => __( 'Minutes to pay', 'wortic-agentic-commerce' ),
			);
			$refused = array_map(
				static function ( $k ) use ( $labels ) {
					return isset( $labels[ $k ] ) ? $labels[ $k ] : $k;
				},
				$refused
			);
			/* translators: %s: list of field names. */
			self::flash( 'error', sprintf( __( 'Saved, except these fields, which kept the old value: %s.', 'wortic-agentic-commerce' ), implode( ', ', $refused ) ) );
		} else {
			self::flash( 'success', __( 'Saved.', 'wortic-agentic-commerce' ) );
		}
		self::back( 'settings' );
	}

	public static function test() {
		self::guard( 'wortic_ac_test' );
		$watp = Settings::watp();
		$u    = $watp->usage();
		$node = Ledger::node_key();
		if ( 200 === $u['status'] ) {
			$used = isset( $u['data']['used'] ) ? (int) $u['data']['used'] : 0;
			/* translators: 1: messages used this month, 2: first characters of the node key. */
			self::flash( 'success', sprintf( __( 'Connected. %1$d WATP messages this month. Node key %2$s… loaded to check receipts.', 'wortic-agentic-commerce' ), $used, substr( $node, 0, 12 ) ) );
		} elseif ( 'missing_key' === $u['error'] ) {
			self::flash( 'error', __( 'Save your account key first.', 'wortic-agentic-commerce' ) );
		} else {
			/* translators: %s: error code. */
			self::flash( 'error', sprintf( __( 'WATP refused the key (%s). Check it at app.wortic.com/api-dados.', 'wortic-agentic-commerce' ), $u['error'] ) );
		}
		self::back( 'settings' );
	}

	public static function announce_now() {
		self::guard( 'wortic_ac_announce' );
		$r = Plugin::announce();
		if ( is_array( $r ) && 200 === $r['status'] ) {
			self::flash( 'success', __( 'Listed in the WATP registry for the next 26 hours.', 'wortic-agentic-commerce' ) );
		} else {
			/* translators: %s: error code. */
			self::flash( 'error', sprintf( __( 'The registry did not accept the listing (%s).', 'wortic-agentic-commerce' ), is_array( $r ) ? $r['error'] : 'off' ) );
		}
		self::back( 'agents' );
	}

	public static function refresh_balance() {
		self::guard( 'wortic_ac_balance' );
		$b = Wallet::balance( true );
		if ( $b['ok'] ) {
			/* translators: %s: balance. */
			self::flash( 'success', sprintf( __( 'Balance read from the network: %s USDC.', 'wortic-agentic-commerce' ), $b['amount'] ) );
		} else {
			/* translators: %s: error code. */
			self::flash( 'error', sprintf( __( 'The network did not answer (%s).', 'wortic-agentic-commerce' ), $b['error'] ) );
		}
		self::back( 'wallet' );
	}

	public static function verify_order() {
		$id = isset( $_POST['order_id'] ) ? absint( $_POST['order_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing -- the nonce of this order id is checked by guard() right below.
		self::guard( 'wortic_ac_verify_' . $id );
		$order = $id ? wc_get_order( $id ) : null;
		if ( ! $order ) {
			self::flash( 'error', __( 'Order not found.', 'wortic-agentic-commerce' ) );
			self::back( 'agents' );
		}
		$v = Ledger::verify( $order );
		$chain = null === $v['chain_valid'] ? __( 'the node did not answer', 'wortic-agentic-commerce' ) : ( $v['chain_valid'] ? __( 'chain intact', 'wortic-agentic-commerce' ) : __( 'chain broken', 'wortic-agentic-commerce' ) );
		/* translators: 1: order number, 2: valid receipts, 3: total receipts, 4: chain state. */
		$msg  = sprintf( __( 'Order #%1$s: %2$d of %3$d receipts signed by the WATP node; %4$s.', 'wortic-agentic-commerce' ), $order->get_order_number(), $v['valid'], $v['receipts'], $chain );
		self::flash( $v['valid'] === $v['receipts'] && true === $v['chain_valid'] ? 'success' : 'error', $msg );
		self::back( 'agents' );
	}

	private static function guard( $action ) {
		if ( ! current_user_can( self::CAP ) ) {
			wp_die( esc_html__( 'You cannot manage this store.', 'wortic-agentic-commerce' ), 403 );
		}
		check_admin_referer( $action );
	}

	private static function flash( $type, $message ) {
		set_transient(
			'wortic_ac_notice_' . get_current_user_id(),
			array(
				'type'    => $type,
				'message' => $message,
			),
			MINUTE_IN_SECONDS
		);
	}

	private static function notice() {
		$key = 'wortic_ac_notice_' . get_current_user_id();
		$n   = get_transient( $key );
		if ( ! is_array( $n ) ) {
			return;
		}
		delete_transient( $key );
		echo '<div class="notice notice-' . ( 'success' === $n['type'] ? 'success' : 'error' ) . ' is-dismissible"><p>' . esc_html( $n['message'] ) . '</p></div>';
	}

	private static function back( $tab ) {
		wp_safe_redirect( self::url( $tab ) );
		exit;
	}
}
