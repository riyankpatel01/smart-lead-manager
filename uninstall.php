<?php
/**
 * Removes the plugin's table and options when it is deleted from the Plugins screen.
 *
 * @package SmartLeadManager
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

global $wpdb;

$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}slm_leads" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
delete_option( 'slm_db_version' );
