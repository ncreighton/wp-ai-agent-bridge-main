<?php
/**
 * Registers every REST controller under the `ai-bridge/v1` namespace.
 *
 * @package WPAIAB
 */

namespace WPAIAB\REST;

defined( 'ABSPATH' ) || exit;

/**
 * REST route bootstrap.
 */
class Router {

	/**
	 * Hook route registration.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Instantiate and register the controllers.
	 *
	 * @return void
	 */
	public function register_routes() {
		$controllers = array(
			new Chat_Controller(),
			new Content_Controller(),
			new Analyze_Controller(),
			new Embeddings_Controller(),
			new Status_Controller(),
		);

		/**
		 * Filter the REST controllers registered by the plugin.
		 *
		 * Each entry must extend WPAIAB\REST\Base_Controller.
		 *
		 * @param Base_Controller[] $controllers Controller instances.
		 */
		$controllers = apply_filters( 'wpaiab_rest_controllers', $controllers );

		foreach ( $controllers as $controller ) {
			if ( $controller instanceof Base_Controller ) {
				$controller->register_routes();
			}
		}

		/**
		 * Fires after the plugin's REST routes are registered.
		 *
		 * @param string $namespace REST namespace.
		 */
		do_action( 'wpaiab_rest_routes_registered', WPAIAB_REST_NAMESPACE );
	}
}
