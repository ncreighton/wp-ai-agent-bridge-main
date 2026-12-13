<?php
/**
 * Shared behaviour for the plugin's REST controllers.
 *
 * @package WPAIAB
 */

namespace WPAIAB\REST;

use WPAIAB\Permissions;
use WPAIAB\Rate_Limiter;

defined( 'ABSPATH' ) || exit;

/**
 * Base REST controller.
 */
abstract class Base_Controller extends \WP_REST_Controller {

	/**
	 * Route namespace.
	 *
	 * @var string
	 */
	protected $namespace = WPAIAB_REST_NAMESPACE;

	/**
	 * Register this controller's routes.
	 *
	 * @return void
	 */
	abstract public function register_routes();

	/**
	 * Default permission callback for authenticated AI routes.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return true|\WP_Error
	 */
	public function check_permission( $request ) {
		unset( $request );

		if ( ! Permissions::can_use( $this->rest_base ) ) {
			return Permissions::forbidden();
		}

		return true;
	}

	/**
	 * Wrap a payload with the rate-limit headers clients need.
	 *
	 * @param array $data   Response payload.
	 * @param int   $status HTTP status.
	 * @return \WP_REST_Response
	 */
	protected function respond( array $data, $status = 200 ) {
		$response  = new \WP_REST_Response( $data, $status );
		$remaining = Rate_Limiter::remaining();

		if ( $remaining >= 0 ) {
			$response->header( 'X-WPAIAB-RateLimit-Remaining', (string) $remaining );
		}

		return $response;
	}

	/**
	 * Sanitize callback that trims and strips tags but preserves newlines.
	 *
	 * @param mixed $value Raw value.
	 * @return string
	 */
	public static function sanitize_prompt( $value ) {
		return trim( wp_strip_all_tags( (string) $value, false ) );
	}

	/**
	 * Common argument schema for generation routes.
	 *
	 * @return array
	 */
	protected function generation_args() {
		return array(
			'provider'    => array(
				'type'        => 'string',
				'required'    => false,
				'description' => __( 'Provider slug. Defaults to the configured provider.', 'wp-ai-agent-bridge' ),
				'enum'        => array_merge( array( '' ), array_keys( \WPAIAB\Providers\Provider_Registry::all() ) ),
			),
			'model'       => array(
				'type'        => 'string',
				'required'    => false,
				'description' => __( 'Model identifier override.', 'wp-ai-agent-bridge' ),
			),
			'max_tokens'  => array(
				'type'        => 'integer',
				'required'    => false,
				'minimum'     => 1,
				'maximum'     => 32000,
				'description' => __( 'Maximum tokens in the response.', 'wp-ai-agent-bridge' ),
			),
			'temperature' => array(
				'type'        => 'number',
				'required'    => false,
				'minimum'     => 0,
				'maximum'     => 2,
				'description' => __( 'Sampling temperature.', 'wp-ai-agent-bridge' ),
			),
		);
	}

	/**
	 * Copy generation arguments out of a request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return array
	 */
	protected function collect_generation_args( $request ) {
		$args = array();

		foreach ( array( 'provider', 'model', 'max_tokens', 'temperature' ) as $key ) {
			$value = $request->get_param( $key );

			if ( null !== $value && '' !== $value ) {
				$args[ $key ] = $value;
			}
		}

		return $args;
	}
}
