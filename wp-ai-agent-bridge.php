<?php
/**
 * Plugin Name:       WP AI Agent Bridge
 * Plugin URI:        https://github.com/ncreighton/wp-ai-agent-bridge-main
 * Description:       A bridge between WordPress and AI agents. Provides a provider-agnostic AI layer, REST endpoints, editor tooling, blocks, shortcodes and WP-CLI commands.
 * Version:           1.0.0
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            ncreighton
 * Author URI:        https://github.com/ncreighton
 * License:           MIT
 * License URI:       https://opensource.org/licenses/MIT
 * Text Domain:       wp-ai-agent-bridge
 * Domain Path:       /languages
 *
 * @package WPAIAB
 */

defined( 'ABSPATH' ) || exit;

define( 'WPAIAB_VERSION', '1.0.0' );
define( 'WPAIAB_FILE', __FILE__ );
define( 'WPAIAB_DIR', plugin_dir_path( __FILE__ ) );
define( 'WPAIAB_URL', plugin_dir_url( __FILE__ ) );
define( 'WPAIAB_BASENAME', plugin_basename( __FILE__ ) );

/**
 * Option key holding the plugin settings array.
 */
define( 'WPAIAB_OPTION', 'wpaiab_settings' );

/**
 * REST namespace. Endpoints live under /wp-json/ai-bridge/v1/.
 */
define( 'WPAIAB_REST_NAMESPACE', 'ai-bridge/v1' );

require_once WPAIAB_DIR . 'includes/class-autoloader.php';
\WPAIAB\Autoloader::register();

require_once WPAIAB_DIR . 'includes/functions.php';

register_activation_hook( __FILE__, array( '\WPAIAB\Activator', 'activate' ) );
register_deactivation_hook( __FILE__, array( '\WPAIAB\Deactivator', 'deactivate' ) );

/**
 * Boot the plugin once all other plugins have loaded, so integrations can
 * hook `wpaiab_loaded` and register their own providers.
 */
add_action(
	'plugins_loaded',
	static function () {
		\WPAIAB\Plugin::instance()->boot();
	},
	5
);
