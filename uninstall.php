<?php
/**
 * Uninstall handler for ResidBan.
 *
 * Deletes ONLY plugin configuration options, temporary cache transients, and
 * pending scheduled notification hooks. Customer receipt attachments and
 * WooCommerce order financial metadata are intentionally preserved.
 *
 * @package SirAmirTey\ResidBan
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'resid_ban_settings' );
delete_option( 'resid_ban_recent_logs' );

delete_transient( 'resid_ban_pending_receipts_count' );

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	as_unschedule_all_actions( 'resid_ban_send_notification' );
}

if ( function_exists( 'wp_clear_scheduled_hook' ) ) {
	wp_clear_scheduled_hook( 'resid_ban_send_notification' );
}
