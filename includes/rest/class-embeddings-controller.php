<?php
/**
 * POST /wp-json/ai-bridge/v1/embeddings
 * POST /wp-json/ai-bridge/v1/embeddings/search
 * POST /wp-json/ai-bridge/v1/embeddings/index
 *
 * @package WPAIAB
 */

namespace WPAIAB\REST;

use WPAIAB\Client;
use WPAIAB\Embeddings_Store;

defined( 'ABSPATH' ) || exit;

/**
 * Embedding and semantic search endpoints.
 */
class Embeddings_Controller extends Base_Controller {

	/**
	 * Route base.
	 *
	 * @var string
	 */
	protected $rest_base = 'embeddings';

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
					'args'                => array(
						'input'    => array(
							'required'    => true,
							'description' => __( 'A string, or an array of strings, to embed.', 'wp-ai-agent-bridge' ),
						),
						'provider' => array(
							'type'     => 'string',
							'required' => false,
						),
						'model'    => array(
							'type'     => 'string',
							'required' => false,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/search',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'search' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'query'     => array(
							'type'              => 'string',
							'required'          => true,
							'sanitize_callback' => 'sanitize_text_field',
						),
						'limit'     => array(
							'type'    => 'integer',
							'default' => 5,
							'minimum' => 1,
							'maximum' => 50,
						),
						'min_score' => array(
							'type'    => 'number',
							'default' => 0,
							'minimum' => -1,
							'maximum' => 1,
						),
					),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/index',
			array(
				array(
					'methods'             => \WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'index_post' ),
					'permission_callback' => array( $this, 'check_permission' ),
					'args'                => array(
						'post_id' => array(
							'type'     => 'integer',
							'required' => true,
						),
					),
				),
			)
		);
	}

	/**
	 * Return raw vectors.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function handle( $request ) {
		$input = $request->get_param( 'input' );
		$texts = is_array( $input ) ? $input : array( $input );
		$texts = array_values( array_filter( array_map( 'strval', $texts ), 'strlen' ) );

		if ( empty( $texts ) ) {
			return new \WP_Error(
				'wpaiab_missing_input',
				__( '`input` must contain at least one non-empty string.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$args = array( 'route' => 'rest:embeddings' );

		foreach ( array( 'provider', 'model' ) as $key ) {
			$value = $request->get_param( $key );

			if ( $value ) {
				$args[ $key ] = $value;
			}
		}

		$result = Client::embed( $texts, $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return $this->respond(
			array(
				'model'      => $result['model'],
				'dimensions' => $result['dimensions'],
				'vectors'    => $result['vectors'],
			)
		);
	}

	/**
	 * Semantic search across indexed posts.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function search( $request ) {
		$results = Embeddings_Store::search(
			$request->get_param( 'query' ),
			array(
				'limit'     => (int) $request->get_param( 'limit' ),
				'min_score' => (float) $request->get_param( 'min_score' ),
				'route'     => 'rest:embeddings:search',
			)
		);

		if ( is_wp_error( $results ) ) {
			return $results;
		}

		// Hide anything the caller is not allowed to read.
		$results = array_values(
			array_filter(
				$results,
				static function ( $result ) {
					$post = get_post( $result['post_id'] );

					if ( ! $post ) {
						return false;
					}

					return 'publish' === $post->post_status || current_user_can( 'read_post', $post->ID );
				}
			)
		);

		return $this->respond( array( 'results' => $results ) );
	}

	/**
	 * Index one post.
	 *
	 * @param \WP_REST_Request $request Request object.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function index_post( $request ) {
		$post_id = (int) $request->get_param( 'post_id' );

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return new \WP_Error(
				'wpaiab_forbidden_post',
				__( 'You do not have permission to index this post.', 'wp-ai-agent-bridge' ),
				array( 'status' => 403 )
			);
		}

		$stored = Embeddings_Store::index_post( $post_id );

		if ( is_wp_error( $stored ) ) {
			return $stored;
		}

		return $this->respond(
			array(
				'post_id' => $post_id,
				'chunks'  => $stored,
			)
		);
	}
}
