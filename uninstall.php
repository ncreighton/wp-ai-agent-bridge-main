<?php
/**
 * Removes every trace of the plugin when it is deleted from wp-admin.
 *
 * Honours the "Keep data on uninstall" setting so operators can remove and
 * reinstall the plugin without losing their configuration.
 *
 * @package WPAIAB
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$wpaiab_settings = get_option( 'wpaiab_settings', array() );

if ( ! empty( $wpaiab_settings['keep_data_on_uninstall'] ) ) {
	return;
}

global $wpdb;

delete_option( 'wpaiab_settings' );
delete_option( 'wpaiab_db_version' );
delete_site_option( 'wpaiab_settings' );

// Drop the log and embedding tables.
foreach ( array( 'wpaiab_logs', 'wpaiab_embeddings' ) as $wpaiab_table ) {
	$wpdb->query( 'DROP TABLE IF EXISTS ' . $wpdb->prefix . $wpaiab_table ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
}

// Post meta written by the SEO / alt-text / assistant features.
$wpdb->query( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE '\_wpaiab\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Per-user preferences and rate-limit counters.
$wpdb->query( "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE 'wpaiab\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
$wpdb->query( "DELETE FROM {$wpdb->options} WHERE option_name LIKE '\_transient\_wpaiab\_%' OR option_name LIKE '\_transient\_timeout\_wpaiab\_%'" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

// Scheduled maintenance.
wp_clear_scheduled_hook( 'wpaiab_prune_logs' );
