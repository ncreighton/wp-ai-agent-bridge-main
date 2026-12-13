<?php
/**
 * Plugin bootstrap. Wires every subsystem onto WordPress hooks.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Singleton container.
 */
class Plugin {

	/**
	 * Sole instance.
	 *
	 * @var Plugin|null
	 */
	private static $instance = null;

	/**
	 * Instantiated subsystems, keyed by short name.
	 *
	 * @var array
	 */
	private $components = array();

	/**
	 * Guard against double bootstrapping.
	 *
	 * @var bool
	 */
	private $booted = false;

	/**
	 * Get the singleton.
	 *
	 * @return Plugin
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Private constructor — use instance().
	 */
	private function __construct() {}

	/**
	 * Boot the plugin.
	 *
	 * @return void
	 */
	public function boot() {
		if ( $this->booted ) {
			return;
		}

		$this->booted = true;

		load_plugin_textdomain( 'wp-ai-agent-bridge', false, dirname( WPAIAB_BASENAME ) . '/languages' );

		Activator::maybe_upgrade();

		add_action( 'wpaiab_prune_logs', array( '\WPAIAB\Logger', 'prune' ) );
		add_action( 'update_option_' . WPAIAB_OPTION, array( '\WPAIAB\Settings', 'flush' ) );

		$this->register_components();

		/**
		 * Fires once the plugin has finished wiring itself up.
		 *
		 * Register custom providers and REST controllers on this hook.
		 *
		 * @param Plugin $plugin Plugin instance.
		 */
		do_action( 'wpaiab_loaded', $this );
	}

	/**
	 * Instantiate and register every subsystem.
	 *
	 * @return void
	 */
	private function register_components() {
		$components = array(
			'rest'       => new REST\Router(),
			'privacy'    => new Privacy(),
			'shortcodes' => new Frontend\Shortcodes(),
			'blocks'     => new Blocks\Blocks(),
			'widget'     => new Frontend\Chat_Widget(),
			'assistant'  => new Features\Content_Assistant(),
			'moderation' => new Features\Comment_Moderation(),
			'seo'        => new Features\SEO(),
			'alt_text'   => new Features\Alt_Text(),
			'indexer'    => new Features\Indexer(),
		);

		if ( is_admin() ) {
			$components['admin'] = new Admin\Admin();
		}

		/**
		 * Filter the plugin's subsystems before they are registered.
		 *
		 * @param array $components Map of name => object with a register() method.
		 */
		$components = apply_filters( 'wpaiab_components', $components );

		foreach ( $components as $name => $component ) {
			if ( is_object( $component ) && method_exists( $component, 'register' ) ) {
				$component->register();
				$this->components[ $name ] = $component;
			}
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'ai-bridge', '\WPAIAB\CLI\Command' );
		}
	}

	/**
	 * Fetch a registered subsystem.
	 *
	 * @param string $name Component name.
	 * @return object|null
	 */
	public function get( $name ) {
		return isset( $this->components[ $name ] ) ? $this->components[ $name ] : null;
	}
}
