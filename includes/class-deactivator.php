<?php
/**
 * Deactivation routine. Deliberately non-destructive — data removal only
 * happens in uninstall.php.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Runs on plugin deactivation.
 */
class Deactivator {

	/**
	 * Unschedule cron and flush caches.
	 *
	 * @return void
	 */
	public static function deactivate() {
		wp_clear_scheduled_hook( 'wpaiab_prune_logs' );
		flush_rewrite_rules();

		/**
		 * Fires after deactivation completes.
		 */
		do_action( 'wpaiab_deactivated' );
	}
}
