<?php
/**
 * POST /wp-json/ai-bridge/v1/chat
 *
 * @package WPAIAB
 */

namespace WPAIAB\REST;

use WPAIAB\Client;
use WPAIAB\Permissions;

defined( 'ABSPATH' ) || exit;

/**
 * Conversational endpoint.
 */
class Chat_Controller extends Base_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'chat';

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
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'handle' ),
					'permission_callback' => array( $this, 'check_chat_permission' ),
					'args'                => array_merge(
						$this->generation_args(),
						array(
							'message'  => array(
								'type'              => 'string',
								'required'          => false,
								'description'       => __( 'A single user message. Use `messages` for multi-turn conversations.', 'wp-ai-agent-bridge' ),
								'sanitize_callback' => array( __CLASS__, 'sanitize_prompt' ),
							),
							'messages' => array(
								'type'        => 'array',
								'required'    => false,
								'description' => __( 'Conversation history as role/content pairs.', 'wp-ai-agent-bridge' ),
								'items'       => array(
									'type'       => 'object',
									'properties' => array(
										'role'    => array(
											'type' => 'string',
											'enum' => array( 'user', 'assistant' ),
										),
										'content' => array( 'type' => 'string' ),
									),
								),
							),
							'system'   => array(
								'type'              => 'string',
								'required'          => false,
								'description'       => __( 'System prompt for this request.', 'wp-ai-agent-bridge' ),
								'sanitize_callback' => array( __CLASS__, 'sanitize_prompt' ),
							),
							'context'  => array(
								'type'        => 'integer',
								'required'    => false,
								'description' => __( 'Post ID whose content is prepended as context.', 'wp-ai-agent-bridge' ),
							),
						)
					),
				),
				'schema' => array( $this, 'get_public_item_schema' ),
			)
		);
	}

	/**
	 * Chat may be exposed publicly, so it uses its own permission check.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return true|\WP_Error
	 */
	public function check_chat_permission( $request ) {
		unset( $request );

		if ( ! Permissions::can_use_public_chat() ) {
			return Permissions::forbidden();
		}

		return true;
	}

	/**
	 * Handle the request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( $request ) {
		$messages = $request->get_param( 'messages' );
		$message  = $request->get_param( 'message' );

		if ( empty( $messages ) && ! empty( $message ) ) {
			$messages = array(
				array(
					'role'    => 'user',
					'content' => $message,
				),
			);
		}

		if ( empty( $messages ) || ! is_array( $messages ) ) {
			return new \WP_Error(
				'wpaiab_missing_message',
				__( 'Provide either a `message` string or a `messages` array.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$args          = $this->collect_generation_args( $request );
		$args['route'] = 'rest:chat';

		$system = $request->get_param( 'system' );

		if ( $system ) {
			$args['system'] = $system;
		}

		$context_id = (int) $request->get_param( 'context' );

		if ( $context_id ) {
			$context = $this->build_post_context( $context_id );

			if ( is_wp_error( $context ) ) {
				return $context;
			}

			$args['system'] = trim( ( isset( $args['system'] ) ? $args['system'] . "\n\n" : '' ) . $context );
		}

		$result = Client::chat( $messages, $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond(
			array(
				'content'  => $result['content'],
				'model'    => $result['model'],
				'provider' => isset( $args['provider'] ) ? $args['provider'] : \WPAIAB\Settings::get( 'default_provider' ),
				'usage'    => $result['usage'],
			)
		);
	}

	/**
	 * Build a system-prompt fragment describing a post the user can read.
	 *
	 * @param int $post_id Post ID.
	 * @return string|\WP_Error
	 */
	private function build_post_context( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error(
				'wpaiab_invalid_context',
				__( 'The requested context post does not exist.', 'wp-ai-agent-bridge' ),
				array( 'status' => 404 )
			);
		}

		// Never leak drafts or private posts to a caller who cannot read them.
		if ( 'publish' !== $post->post_status && ! current_user_can( 'read_post', $post->ID ) ) {
			return new \WP_Error(
				'wpaiab_forbidden_context',
				__( 'You do not have permission to read the requested context post.', 'wp-ai-agent-bridge' ),
				array( 'status' => 403 )
			);
		}

		$content = wp_strip_all_tags( (string) $post->post_content );
		$content = wp_html_excerpt( $content, 12000, '…' );

		return sprintf(
			/* translators: 1: post title, 2: post content. */
			__( "Use the following page from this site as context when answering.\n\nTitle: %1\$s\n\nContent:\n%2\$s", 'wp-ai-agent-bridge' ),
			$post->post_title,
			$content
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array
	 */
	public function get_item_schema() {
		return array(
			'$schema'    => 'http://json-schema.org/draft-04/schema#',
			'title'      => 'wpaiab-chat',
			'type'       => 'object',
			'properties' => array(
				'content'  => array(
					'type'        => 'string',
					'description' => __( 'The assistant response.', 'wp-ai-agent-bridge' ),
					'readonly'    => true,
				),
				'model'    => array(
					'type'     => 'string',
					'readonly' => true,
				),
				'provider' => array(
					'type'     => 'string',
					'readonly' => true,
				),
				'usage'    => array(
					'type'     => 'object',
					'readonly' => true,
				),
			),
		);
	}
}
