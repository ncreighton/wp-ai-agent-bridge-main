<?php
/**
 * GET  /wp-json/ai-bridge/v1/status
 * POST /wp-json/ai-bridge/v1/status/test
 *
 * @package WPAIAB
 */

namespace WPAIAB\REST;

use WPAIAB\Client;
use WPAIAB\Embeddings_Store;
use WPAIAB\Encryption;
use WPAIAB\Permissions;
use WPAIAB\Providers\Provider_Registry;
use WPAIAB\Rate_Limiter;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Health and configuration reporting.
 */
class Status_Controller extends Base_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'status';

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base,
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'handle' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/test',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'test' ),
					'permission_callback' => array( $this, 'check_manage_permission' ),
					'args'                => array(
						'provider' => array(
							'type'     => 'string',
							'required' => false,
						),
					),
				),
			)
		);
	}

	/**
	 * Only administrators may fire test requests, which cost money.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return true|\WP_Error
	 */
	public function check_manage_permission( $request ) {
		unset( $request );

		if ( ! Permissions::can_manage() ) {
			return Permissions::forbidden( __( 'Only administrators can run provider tests.', 'wp-ai-agent-bridge' ) );
		}

		return true;
	}

	/**
	 * Report configuration state. Never returns credentials.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function handle( $request ) {
		unset( $request );

		$providers = array();

		foreach ( Provider_Registry::all() as $slug => $provider ) {
			$providers[ $slug ] = array(
				'label'         => $provider->get_label(),
				'configured'    => $provider->is_configured(),
				'default_model' => $provider->get_default_model(),
				'capabilities'  => array_values(
					array_filter(
						array( 'chat', 'embeddings' ),
						array( $provider, 'supports' )
					)
				),
			);
		}

		$data = array(
			'version'           => WPAIAB_VERSION,
			'default_provider'  => Settings::get( 'default_provider' ),
			'fallback_provider' => Settings::get( 'fallback_provider' ),
			'providers'         => $providers,
			'encryption'        => Encryption::is_available(),
			'rate_limit'        => array(
				'enabled'   => (bool) Settings::get( 'rate_limit_enabled' ),
				'limit'     => (int) Settings::get( 'rate_limit_requests' ),
				'window'    => (int) Settings::get( 'rate_limit_window' ),
				'remaining' => Rate_Limiter::remaining(),
			),
			'features'          => array(
				'content_assistant'  => (bool) Settings::get( 'enable_content_assistant' ),
				'comment_moderation' => (bool) Settings::get( 'enable_comment_moderation' ),
				'seo'                => (bool) Settings::get( 'enable_seo' ),
				'alt_text'           => (bool) Settings::get( 'enable_alt_text' ),
				'translation'        => (bool) Settings::get( 'enable_translation' ),
				'chat_widget'        => (bool) Settings::get( 'enable_chat_widget' ),
				'embeddings'         => (bool) Settings::get( 'enable_embeddings' ),
			),
			'indexed_chunks'    => Settings::get( 'enable_embeddings' ) ? Embeddings_Store::count() : 0,
		);

		return $this->respond( $data );
	}

	/**
	 * Send a trivial prompt to verify credentials end to end.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function test( $request ) {
		$provider = (string) $request->get_param( 'provider' );

		$started = microtime( true );

		$result = Client::complete(
			'Reply with the single word: ok',
			array(
				'provider'        => $provider ? $provider : Settings::get( 'default_provider' ),
				'max_tokens'      => 16,
				'temperature'     => 0,
				'route'           => 'status:test',
				'skip_rate_limit' => true,
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond(
			array(
				'ok'          => true,
				'reply'       => trim( $result ),
				'duration_ms' => (int) round( ( microtime( true ) - $started ) * 1000 ),
			)
		);
	}
}
