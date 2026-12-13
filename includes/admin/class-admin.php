<?php
/**
 * Admin menu, assets and notices.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Admin;

use WPAIAB\Permissions;
use WPAIAB\Providers\Provider_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * wp-admin integration.
 */
class Admin {

	/**
	 * Settings screen.
	 *
	 * @var Settings_Page
	 */
	private $settings_page;

	/**
	 * Logs screen.
	 *
	 * @var Logs_Page
	 */
	private $logs_page;

	/**
	 * Build the screens.
	 */
	public function __construct() {
		$this->settings_page = new Settings_Page();
		$this->logs_page     = new Logs_Page();
	}

	/**
	 * Hook the admin integration.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
		add_action( 'admin_notices', array( $this, 'configuration_notice' ) );
		add_filter( 'plugin_action_links_' . WPAIAB_BASENAME, array( $this, 'action_links' ) );

		$this->settings_page->register();
		$this->logs_page->register();
	}

	/**
	 * Add the top-level menu and sub-pages.
	 *
	 * @return void
	 */
	public function add_menu() {
		add_menu_page(
			__( 'AI Bridge', 'wp-ai-agent-bridge' ),
			__( 'AI Bridge', 'wp-ai-agent-bridge' ),
			'manage_options',
			'wpaiab',
			array( $this->settings_page, 'render' ),
			'dashicons-superhero-alt',
			76
		);

		add_submenu_page(
			'wpaiab',
			__( 'Settings', 'wp-ai-agent-bridge' ),
			__( 'Settings', 'wp-ai-agent-bridge' ),
			'manage_options',
			'wpaiab',
			array( $this->settings_page, 'render' )
		);

		add_submenu_page(
			'wpaiab',
			__( 'Activity log', 'wp-ai-agent-bridge' ),
			__( 'Activity log', 'wp-ai-agent-bridge' ),
			'manage_options',
			'wpaiab-logs',
			array( $this->logs_page, 'render' )
		);
	}

	/**
	 * Add a Settings link on the plugins screen.
	 *
	 * @param array $links Existing action links.
	 * @return array
	 */
	public function action_links( $links ) {
		array_unshift(
			$links,
			sprintf(
				'<a href="%s">%s</a>',
				esc_url( admin_url( 'admin.php?page=wpaiab' ) ),
				esc_html__( 'Settings', 'wp-ai-agent-bridge' )
			)
		);

		return $links;
	}

	/**
	 * Enqueue admin assets on the plugin's screens.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( false === strpos( $hook, 'wpaiab' ) ) {
			return;
		}

		wp_enqueue_style(
			'wpaiab-admin',
			WPAIAB_URL . 'assets/css/admin.css',
			array(),
			WPAIAB_VERSION
		);

		wp_enqueue_script(
			'wpaiab-admin',
			WPAIAB_URL . 'assets/js/admin.js',
			array(),
			WPAIAB_VERSION,
			true
		);

		wp_localize_script(
			'wpaiab-admin',
			'wpaiabAdmin',
			array(
				'restUrl' => esc_url_raw( rest_url( WPAIAB_REST_NAMESPACE ) ),
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'testing' => __( 'Testing…', 'wp-ai-agent-bridge' ),
					'success' => __( 'Connection successful.', 'wp-ai-agent-bridge' ),
					'failure' => __( 'Connection failed:', 'wp-ai-agent-bridge' ),
				),
			)
		);
	}

	/**
	 * Nudge administrators to add credentials.
	 *
	 * @return void
	 */
	public function configuration_notice() {
		if ( ! Permissions::can_manage() ) {
			return;
		}

		$screen = get_current_screen();

		if ( $screen && false !== strpos( (string) $screen->id, 'wpaiab' ) ) {
			return;
		}

		if ( ! empty( Provider_Registry::configured() ) ) {
			return;
		}

		printf(
			'<div class="notice notice-warning is-dismissible"><p>%s</p></div>',
			wp_kses_post(
				sprintf(
					/* translators: %s: settings page URL. */
					__( 'WP AI Agent Bridge has no AI provider configured yet. <a href="%s">Add an API key</a> to start using it.', 'wp-ai-agent-bridge' ),
					esc_url( admin_url( 'admin.php?page=wpaiab' ) )
				)
			)
		);
	}
}
