<?php
/**
 * Anthropic (Claude) provider.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Providers;

use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the Anthropic Messages API.
 */
class Anthropic_Provider extends Base_Provider {

	/**
	 * Messages endpoint.
	 */
	const ENDPOINT = 'https://api.anthropic.com/v1/messages';

	/**
	 * API version header value.
	 */
	const API_VERSION = '2023-06-01';

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'anthropic';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Anthropic (Claude)', 'wp-ai-agent-bridge' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== Settings::get( 'anthropic_api_key', '' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_default_model() {
		return Settings::get( 'anthropic_model', 'claude-sonnet-5' );
	}

	/**
	 * Models selectable in the settings screen.
	 *
	 * @return array Map of model ID => label.
	 */
	public static function models() {
		return array(
			'claude-opus-5'             => __( 'Claude Opus 5 — most capable', 'wp-ai-agent-bridge' ),
			'claude-sonnet-5'           => __( 'Claude Sonnet 5 — balanced (recommended)', 'wp-ai-agent-bridge' ),
			'claude-haiku-4-5-20251001' => __( 'Claude Haiku 4.5 — fastest, lowest cost', 'wp-ai-agent-bridge' ),
		);
	}

	/**
	 * Claude models accept images.
	 *
	 * @return bool
	 */
	public function supports_vision() {
		return true;
	}

	/**
	 * Translate canonical content blocks into the Messages API shape.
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
				$blocks[] = array(
					'type'   => 'image',
					'source' => array(
						'type'       => 'base64',
						'media_type' => isset( $block['media_type'] ) ? $block['media_type'] : 'image/jpeg',
						'data'       => $block['data'],
					),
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
				__( 'No Anthropic API key has been saved.', 'wp-ai-agent-bridge' ),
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

		$model = ! empty( $args['model'] ) ? $args['model'] : $this->get_default_model();

		$body = array(
			'model'       => $model,
			'max_tokens'  => isset( $args['max_tokens'] ) ? (int) $args['max_tokens'] : (int) Settings::get( 'max_tokens', 1024 ),
			'temperature' => isset( $args['temperature'] ) ? (float) $args['temperature'] : (float) Settings::get( 'temperature', 0.7 ),
			'messages'    => $messages,
		);

		if ( ! empty( $args['system'] ) ) {
			$body['system'] = (string) $args['system'];
		}

		if ( ! empty( $args['stop_sequences'] ) ) {
			$body['stop_sequences'] = array_values( (array) $args['stop_sequences'] );
		}

		$response = $this->post(
			self::ENDPOINT,
			$body,
			array(
				'x-api-key'         => Settings::get( 'anthropic_api_key', '' ),
				'anthropic-version' => self::API_VERSION,
			),
			isset( $args['timeout'] ) ? (int) $args['timeout'] : 0
		);

		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$text = '';

		if ( ! empty( $response['content'] ) && is_array( $response['content'] ) ) {
			foreach ( $response['content'] as $block ) {
				if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
					$text .= $block['text'];
				}
			}
		}

		return array(
			'content'     => $text,
			'model'       => isset( $response['model'] ) ? $response['model'] : $model,
			'stop_reason' => isset( $response['stop_reason'] ) ? $response['stop_reason'] : '',
			'usage'       => array(
				'input_tokens'  => isset( $response['usage']['input_tokens'] ) ? (int) $response['usage']['input_tokens'] : 0,
				'output_tokens' => isset( $response['usage']['output_tokens'] ) ? (int) $response['usage']['output_tokens'] : 0,
			),
			'raw'         => $response,
		);
	}
}
