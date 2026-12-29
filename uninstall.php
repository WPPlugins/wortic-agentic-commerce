<?php
/**
 * Removes the settings. Orders stay.
 *
 * @package Wortic\AgenticCommerce
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

delete_option( 'wortic_ac_settings' );
delete_option( 'wortic_ac_last_announce' );
delete_transient( 'wortic_ac_watp_node_key' );
delete_transient( 'wortic_ac_usage' );
delete_transient( 'wortic_ac_fx_brl' );
delete_transient( 'wortic_ac_fx_usd' );
wp_clear_scheduled_hook( 'wortic_ac_announce' );
