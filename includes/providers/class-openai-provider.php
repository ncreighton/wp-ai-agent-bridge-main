<?php
/**
 * OpenAI provider (chat completions + embeddings).
 *
 * @package WPAIAB
 */

namespace WPAIAB\Providers;

use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the OpenAI REST API.
 */
class OpenAI_Provider extends Base_Provider {

	/**
	 * API base URL.
	 */
	const BASE_URL = 'https://api.openai.com/v1';

	/**
	 * {@inheritDoc}
	 *
	 * @var string[]
	 */
	protected $capabilities = array( 'chat', 'embeddings' );

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'openai';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'OpenAI', 'wp-ai-agent-bridge' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== Settings::get( 'openai_api_key', '' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_default_model() {
		return Settings::get( 'openai_model', 'gpt-4o-mini' );
	}

	/**
	 * The API base URL, overridable for Azure or proxy deployments.
	 *
	 * @return string
	 */
	protected function base_url() {
		/**
		 * Filter the OpenAI API base URL.
		 *
		 * @param string $base_url Default https://api.openai.com/v1.
		 */
		return untrailingslashit( apply_filters( 'wpaiab_openai_base_url', self::BASE_URL ) );
	}

	/**
	 * Authorization headers.
	 *
	 * @return array
	 */
	protected function auth_headers() {
		return array( 'Authorization' => 'Bearer ' . Settings::get( 'openai_api_key', '' ) );
	}

	/**
	 * GPT-4o class models accept images.
	 *
	 * @return bool
	 */
	public function supports_vision() {
		return true;
	}

	/**
	 * Translate canonical content blocks into the chat completions shape.
	 *
	 * @param mixed $content String or list of canonical blocks.
	 * @return mixed
	 */
	protected function format_content( $content ) {
		if ( ! is_array( $content ) ) {
			return parent::format_content( $content );
		}

		$blocks = array();

		foreach ( $content as $block ) {
			if ( ! isset( $block['type'] ) ) {
				continue;
			}

			if ( 'text' === $block['type'] && isset( $block['text'] ) ) {
				$blocks[] = array(
					'type' => 'text',
					'text' => (string) $block['text'],
				);
				continue;
			}

			if ( 'image' === $block['type'] && ! empty( $block['data'] ) ) {
				$media_type = isset( $block['media_type'] ) ? $block['media_type'] : 'image/jpeg';

				$blocks[] = array(
					'type'      => 'image_url',
					'image_url' => array( 'url' => 'data:' . $media_type . ';base64,' . $block['data'] ),
				);
			}
		}

		return empty( $blocks ) ? '' : $blocks;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param array $messages Chat messages.
	 * @param array $args     Options.
	 * @return array|\WP_Error
	 */
	public function chat( array $messages, array $args = array() ) {
		if ( ! $this->is_configured() ) {
			return new \WP_Error(
				'wpaiab_not_configured',
				__( 'No OpenAI API key has been saved.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$messages = $this->normalize_messages( $messages );

		if ( empty( $messages ) ) {
			return new \WP_Error(
				'wpaiab_empty_messages',
				__( 'At least one message is required.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		// OpenAI takes the system prompt as the first message rather than a
		// top-level field.
		if ( ! empty( $args['system'] ) ) {
			array_unshift(
				$messages,
				array(
					'role'    => 'system',
					'content' => (string) $args['system'],
				)
			);
		}

		$model = ! empty( $args['model'] ) ? $args['model'] : $this->get_default_model();

		$body = array(
			'model'       => $model,
			'messages'    => $messages,
			'max_tokens'  => isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : (int) Settings::get( 'max_tokens', 1024 ),
			'temperature' => isset( $args['temperature'] ) ? (float) $args['temperature'] : (float) Settings::get( 'temperature', 0.7 ),
		);

		if ( ! empty( $args['stop_sequences'] ) ) {
			$body['stop'] = array_values( (array) $args['stop_sequences'] );
		}

		$response = $this->post(
			$this->base_url() . '/chat/completions',
			$body,
			$this->auth_headers(),
			isset( $args['timeout'] ) ? (int) $args['timeout'] : 0
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return array(
			'content'     => isset( $response['choices'][0]['message']['content'] ) ? (string) $response['choices'][0]['message']['content'] : '',
			'model'       => isset( $response['model'] ) ? $response['model'] : $model,
			'stop_reason' => isset( $response['choices'][0]['finish_reason'] ) ? $response['choices'][0]['finish_reason'] : '',
			'usage'       => array(
				'input_tokens'  => isset( $response['usage']['prompt_tokens'] ) ? (int) $response['usage']['prompt_tokens'] : 0,
				'output_tokens' => isset( $response['usage']['completion_tokens'] ) ? (int) $response['usage']['completion_tokens'] : 0,
			),
			'raw'         => $response,
		);
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $texts Input strings.
	 * @param array    $args  Options.
	 * @return array|\WP_Error
	 */
	public function embed( array $texts, array $args = array() ) {
		if ( ! $this->is_configured() ) {
			return new \WP_Error(
				'wpaiab_not_configured',
				__( 'No OpenAI API key has been saved.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$texts = array_values( array_filter( array_map( 'strval', $texts ), 'strlen' ) );

		if ( empty( $texts ) ) {
			return new \WP_Error(
				'wpaiab_empty_input',
				__( 'At least one input string is required.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$model = ! empty( $args['model'] ) ? $args['model'] : Settings::get( 'openai_embedding_model', 'text-embedding-3-small' );

		$response = $this->post(
			$this->base_url() . '/embeddings',
			array(
				'model' => $model,
				'input' => $texts,
			),
			$this->auth_headers(),
			isset( $args['timeout'] ) ? (int) $args['timeout'] : 0
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$vectors = array();

		if ( ! empty( $response['data'] ) && is_array( $response['data'] ) ) {
			foreach ( $response['data'] as $item ) {
				if ( isset( $item['embedding'] ) && is_array( $item['embedding'] ) ) {
					$vectors[] = array_map( 'floatval', $item['embedding'] );
				}
			}
		}

		return array(
			'vectors'    => $vectors,
			'model'      => isset( $response['model'] ) ? $response['model'] : $model,
			'dimensions' => empty( $vectors ) ? 0 : count( $vectors[0] ),
			'usage'      => array(
				'input_tokens'  => isset( $response['usage']['prompt_tokens'] ) ? (int) $response['usage']['prompt_tokens'] : 0,
				'output_tokens' => 0,
			),
		);
	}
}
