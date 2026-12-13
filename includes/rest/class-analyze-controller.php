<?php
/**
 * POST /wp-json/ai-bridge/v1/analyze
 *
 * @package WPAIAB
 */

namespace WPAIAB\REST;

use WPAIAB\Client;
use WPAIAB\Prompts;

defined( 'ABSPATH' ) || exit;

/**
 * Structured analysis endpoint. Always returns parsed JSON.
 */
class Analyze_Controller extends Base_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'analyze';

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
							'analysis' => array(
								'type'        => 'string',
								'required'    => true,
								'description' => __( 'Analysis to run: sentiment, toxicity, spam, readability, seo or entities.', 'wp-ai-agent-bridge' ),
							),
							'text'     => array(
								'type'        => 'string',
								'required'    => false,
								'description' => __( 'Text to analyse. Required unless post_id is given.', 'wp-ai-agent-bridge' ),
							),
							'post_id'  => array(
								'type'        => 'integer',
								'required'    => false,
								'description' => __( 'Analyse this post instead of raw text.', 'wp-ai-agent-bridge' ),
							),
						)
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/types',
			array(
				array(
					'methods'             => \WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_types' ),
					'permission_callback' => array( $this, 'check_permission' ),
				),
			)
		);
	}

	/**
	 * List available analyses.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response
	 */
	public function list_types( $request ) {
		unset( $request );

		$types = array();

		foreach ( Prompts::analyses() as $slug => $analysis ) {
			$types[] = array(
				'slug'  => $slug,
				'label' => $analysis['label'],
			);
		}

		return $this->respond( array( 'types' => $types ) );
	}

	/**
	 * Handle an analysis request.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( $request ) {
		$analysis = (string) $request->get_param( 'analysis' );
		$text     = trim( (string) $request->get_param( 'text' ) );
		$post_id  = (int) $request->get_param( 'post_id' );

		if ( '' === $text && $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post ) {
				return new \WP_Error(
					'wpaiab_invalid_post',
					__( 'The requested post does not exist.', 'wp-ai-agent-bridge' ),
					array( 'status' => 404 )
				);
			}

			if ( 'publish' !== $post->post_status && ! current_user_can( 'edit_post', $post->ID ) ) {
				return new \WP_Error(
					'wpaiab_forbidden_post',
					__( 'You do not have permission to analyse this post.', 'wp-ai-agent-bridge' ),
					array( 'status' => 403 )
				);
			}

			$text = trim( wp_strip_all_tags( $post->post_title . "\n\n" . $post->post_content ) );
		}

		if ( '' === $text ) {
			return new \WP_Error(
				'wpaiab_missing_text',
				__( 'Provide `text` or a readable `post_id`.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$result = self::run( $analysis, $text, $this->collect_generation_args( $request ) );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond(
			array(
				'analysis' => $analysis,
				'post_id'  => $post_id,
				'result'   => $result,
			)
		);
	}

	/**
	 * Run an analysis and return the decoded JSON.
	 *
	 * Shared with the comment moderation feature and WP-CLI.
	 *
	 * @param string $analysis Analysis slug.
	 * @param string $text     Text to analyse.
	 * @param array  $args     Generation arguments.
	 * @return array|\WP_Error
	 */
	public static function run( $analysis, $text, array $args = array() ) {
		$system = Prompts::system_for( $analysis, 'analysis' );

		if ( is_wp_error( $system ) ) {
			return $system;
		}

		$args['system'] = $system;
		$args['route']  = isset( $args['route'] ) ? $args['route'] : 'rest:analyze:' . $analysis;

		// Structured output benefits from near-deterministic sampling.
		if ( ! isset( $args['temperature'] ) ) {
			$args['temperature'] = 0.0;
		}

		$completion = Client::complete( $text, $args );

		if ( is_wp_error( $completion ) ) {
			return $completion;
		}

		return Prompts::parse_json( $completion );
	}
}
