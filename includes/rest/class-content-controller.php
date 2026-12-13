<?php
/**
 * POST /wp-json/ai-bridge/v1/content
 * GET  /wp-json/ai-bridge/v1/content/tasks
 *
 * @package WPAIAB
 */

namespace WPAIAB\REST;

use WPAIAB\Client;
use WPAIAB\Prompts;

defined( 'ABSPATH' ) || exit;

/**
 * Content generation endpoint.
 */
class Content_Controller extends Base_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'content';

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
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array_merge(
						$this->generation_args(),
						array(
							'task'         => array(
								'type'        => 'string',
								'required'    => true,
								'description' => __( 'Generation task. See /content/tasks for the full list.', 'wp-ai-agent-bridge' ),
							),
							'text'         => array(
								'type'        => 'string',
								'required'    => false,
								'description' => __( 'Source text. Required unless post_id is given.', 'wp-ai-agent-bridge' ),
							),
							'post_id'      => array(
								'type'        => 'integer',
								'required'    => false,
								'description' => __( 'Read the source text from this post instead.', 'wp-ai-agent-bridge' ),
							),
							'language'     => array(
								'type'              => 'string',
								'required'          => false,
								'description'       => __( 'Target language, e.g. "French". Required for the translate task.', 'wp-ai-agent-bridge' ),
								'sanitize_callback' => 'sanitize_text_field',
							),
							'instructions' => array(
								'type'              => 'string',
								'required'          => false,
								'description'       => __( 'Extra author instructions appended to the system prompt.', 'wp-ai-agent-bridge' ),
								'sanitize_callback' => array( __CLASS__, 'sanitize_prompt' ),
							),
							'save'         => array(
								'type'        => 'boolean',
								'required'    => false,
								'default'     => false,
								'description' => __( 'Persist the result to the post (excerpt and meta_description tasks only).', 'wp-ai-agent-bridge' ),
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/tasks',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_tasks' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * List the available tasks.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function list_tasks( $request ) {
		unset( $request );

		$tasks = array();

		foreach ( Prompts::tasks() as $slug => $task ) {
			$tasks[] = array(
				'slug'  => $slug,
				'label' => $task['label'],
			);
		}

		return $this->respond( array( 'tasks' => $tasks ) );
	}

	/**
	 * Handle a generation request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( $request ) {
		$task    = (string) $request->get_param( 'task' );
		$post_id = (int) $request->get_param( 'post_id' );
		$text    = (string) $request->get_param( 'text' );

		if ( $post_id ) {
			$source = $this->text_from_post( $post_id );

			if ( is_wp_error( $source ) ) {
				return $source;
			}

			$text = '' !== $text ? $text : $source;
		}

		$text = trim( $text );

		if ( '' === $text ) {
			return new \WP_Error(
				'wpaiab_missing_text',
				__( 'Provide `text` or a readable `post_id`.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$language = (string) $request->get_param( 'language' );

		if ( 'translate' === $task && '' === $language ) {
			return new \WP_Error(
				'wpaiab_missing_language',
				__( 'The translate task requires a `language`.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$system = Prompts::system_for(
			$task,
			'content',
			array(
				'language'     => $language,
				'instructions' => (string) $request->get_param( 'instructions' ),
				'post_id'      => $post_id,
			)
		);

		if ( is_wp_error( $system ) ) {
			return $system;
		}

		$args           = $this->collect_generation_args( $request );
		$args['system'] = $system;
		$args['route']  = 'rest:content:' . $task;

		$result = Client::complete( $this->truncate( $text ), $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$saved = false;

		if ( $post_id && $request->get_param( 'save' ) ) {
			$saved = $this->save_result( $post_id, $task, $result );

			if ( is_wp_error( $saved ) ) {
				return $saved;
			}
		}

		/**
		 * Fires after content is generated through the REST API.
		 *
		 * @param string $result  Generated text.
		 * @param string $task    Task slug.
		 * @param int    $post_id Post ID, or 0.
		 */
		do_action( 'wpaiab_content_generated', $result, $task, $post_id );

		return $this->respond(
			array(
				'task'    => $task,
				'result'  => $result,
				'post_id' => $post_id,
				'saved'   => (bool) $saved,
			)
		);
	}

	/**
	 * Read the plain-text body of a post the user is allowed to edit.
	 *
	 * @param int $post_id Post ID.
	 * @return string|\WP_Error
	 */
	private function text_from_post( $post_id ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error(
				'wpaiab_invalid_post',
				__( 'The requested post does not exist.', 'wp-ai-agent-bridge' ),
				array( 'status' => 404 )
			);
		}

		if ( ! current_user_can( 'edit_post', $post->ID ) ) {
			return new \WP_Error(
				'wpaiab_forbidden_post',
				__( 'You do not have permission to work with this post.', 'wp-ai-agent-bridge' ),
				array( 'status' => 403 )
			);
		}

		$content = $post->post_title . "\n\n" . $post->post_content;

		return trim( wp_strip_all_tags( $content ) );
	}

	/**
	 * Persist a generated value where the task has an obvious destination.
	 *
	 * @param int    $post_id Post ID.
	 * @param string $task    Task slug.
	 * @param string $value   Generated text.
	 * @return bool|\WP_Error
	 */
	private function save_result( $post_id, $task, $value ) {
		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error(
				'wpaiab_forbidden_post',
				__( 'You do not have permission to edit this post.', 'wp-ai-agent-bridge' ),
				array( 'status' => 403 )
			);
		}

		switch ( $task ) {
			case 'excerpt':
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_excerpt' => sanitize_textarea_field( $value ),
					)
				);
				return true;

			case 'meta_description':
				update_post_meta( $post_id, '_wpaiab_meta_description', sanitize_text_field( $value ) );
				return true;

			case 'keywords':
				update_post_meta( $post_id, '_wpaiab_keywords', sanitize_text_field( $value ) );
				return true;
		}

		return new \WP_Error(
			'wpaiab_unsaveable_task',
			__( 'Only the excerpt, meta_description and keywords tasks can be saved directly.', 'wp-ai-agent-bridge' ),
			array( 'status' => 400 )
		);
	}

	/**
	 * Cap the amount of source text sent upstream.
	 *
	 * @param string $text Source text.
	 * @return string
	 */
	private function truncate( $text ) {
		/**
		 * Filter the maximum characters of source text sent to a provider.
		 *
		 * @param int $limit Character limit.
		 */
		$limit = (int) apply_filters( 'wpaiab_max_input_chars', 40000 );

		if ( strlen( $text ) <= $limit ) {
			return $text;
		}

		return substr( $text, 0, $limit ) . "\n\n[content truncated]";
	}
}
