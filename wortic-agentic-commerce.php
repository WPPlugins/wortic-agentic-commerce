<?php
/**
 * Plugin Name:       Wortic Agentic Commerce
 * Plugin URI:        https://watp.wortic.com/docs
 * Description:       Lets AI shopping agents find your products and pay for orders in USDC (x402), with every deal recorded and signed on WATP. Includes a wallet panel to check balance, receive, transfer and pay.
 * Version:           1.0.1
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            Wortic
 * Author URI:        https://wortic.com.br/
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       wortic-agentic-commerce
 * Domain Path:       /languages
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 *
 * @package Wortic\AgenticCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'WORTIC_AC_VERSION', '1.0.1' );
define( 'WORTIC_AC_FILE', __FILE__ );
define( 'WORTIC_AC_DIR', plugin_dir_path( __FILE__ ) );
define( 'WORTIC_AC_URL', plugin_dir_url( __FILE__ ) );

require_once WORTIC_AC_DIR . 'includes/core/class-canonical.php';
require_once WORTIC_AC_DIR . 'includes/core/interface-http.php';
require_once WORTIC_AC_DIR . 'includes/core/class-watp-client.php';
require_once WORTIC_AC_DIR . 'includes/core/class-x402.php';
require_once WORTIC_AC_DIR . 'includes/core/class-fx.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-wp-http.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-settings.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-ledger.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-catalog.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-checkout.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-agent-api.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-wallet.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-admin.php';
require_once WORTIC_AC_DIR . 'includes/wp/class-plugin.php';

register_activation_hook( __FILE__, array( 'Wortic\\AgenticCommerce\\Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'Wortic\\AgenticCommerce\\Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'Wortic\\AgenticCommerce\\Plugin', 'boot' ) );

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', __FILE__, true );
		}
	}
);
