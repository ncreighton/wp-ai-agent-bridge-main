<?php
/**
 * Activation routine: creates tables, seeds defaults, schedules cron.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin activation.
 */
class Activator {

	/**
	 * Bumped whenever the schema below changes so upgrades can re-run dbDelta.
	 */
	const DB_VERSION = '1.0.0';

	/**
	 * Create schema and defaults.
	 *
	 * @return void
	 */
	public static function activate() {
		self::create_tables();
		self::seed_settings();
		self::schedule_events();

		update_option( 'wpaiab_db_version', self::DB_VERSION );

		/**
		 * Fires after activation completes.
		 */
		do_action( 'wpaiab_activated' );
	}

	/**
	 * Re-run the schema when the stored DB version is behind.
	 *
	 * @return void
	 */
	public static function maybe_upgrade() {
		if ( get_option( 'wpaiab_db_version' ) === self::DB_VERSION ) {
			return;
		}

		self::create_tables();
		self::schedule_events();
		update_option( 'wpaiab_db_version', self::DB_VERSION );
	}

	/**
	 * Create the log and embedding tables.
	 *
	 * @return void
	 */
	private static function create_tables() {
		global $wpdb;

		require_once ABSPATH . 'wp-admin/includes/upgrade.php';

		$charset = $wpdb->get_charset_collate();
		$logs    = $wpdb->prefix . 'wpaiab_logs';
		$vectors = $wpdb->prefix . 'wpaiab_embeddings';

		dbDelta(
			"CREATE TABLE {$logs} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				created_at DATETIME NOT NULL,
				user_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				provider VARCHAR(64) NOT NULL DEFAULT '',
				model VARCHAR(128) NOT NULL DEFAULT '',
				route VARCHAR(128) NOT NULL DEFAULT '',
				status VARCHAR(32) NOT NULL DEFAULT '',
				duration_ms INT UNSIGNED NOT NULL DEFAULT 0,
				input_tokens INT UNSIGNED NOT NULL DEFAULT 0,
				output_tokens INT UNSIGNED NOT NULL DEFAULT 0,
				request LONGTEXT NULL,
				response LONGTEXT NULL,
				error TEXT NULL,
				PRIMARY KEY  (id),
				KEY created_at (created_at),
				KEY user_id (user_id),
				KEY provider (provider)
			) {$charset};"
		);

		dbDelta(
			"CREATE TABLE {$vectors} (
				id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
				object_type VARCHAR(32) NOT NULL DEFAULT 'post',
				object_id BIGINT UNSIGNED NOT NULL DEFAULT 0,
				chunk_index INT UNSIGNED NOT NULL DEFAULT 0,
				content LONGTEXT NULL,
				vector LONGTEXT NULL,
				dimensions INT UNSIGNED NOT NULL DEFAULT 0,
				model VARCHAR(128) NOT NULL DEFAULT '',
				updated_at DATETIME NOT NULL,
				PRIMARY KEY  (id),
				KEY object (object_type,object_id),
				KEY model (model)
			) {$charset};"
		);
	}

	/**
	 * Write default settings without clobbering an existing configuration.
	 *
	 * @return void
	 */
	private static function seed_settings() {
		$existing = get_option( WPAIAB_OPTION, array() );

		if ( ! is_array( $existing ) ) {
			$existing = array();
		}

		update_option( WPAIAB_OPTION, array_merge( Settings::defaults(), $existing ) );
	}

	/**
	 * Schedule the daily log pruning job.
	 *
	 * @return void
	 */
	private static function schedule_events() {
		if ( ! wp_next_scheduled( 'wpaiab_prune_logs' ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', 'wpaiab_prune_logs' );
		}
	}
}
