<?php
/**
 * Shared HTTP plumbing for providers.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Providers;

use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Base class handling requests, retries and error normalisation.
 */
abstract class Base_Provider implements Provider {

	/**
	 * Capabilities this provider offers.
	 *
	 * @var string[]
	 */
	protected $capabilities = array( 'chat' );

	/**
	 * {@inheritDoc}
	 *
	 * @param string $capability Capability slug.
	 * @return bool
	 */
	public function supports( $capability ) {
		return in_array( $capability, $this->capabilities, true );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $texts Input strings.
	 * @param array    $args  Options.
	 * @return array|\WP_Error
	 */
	public function embed( array $texts, array $args = array() ) {
		unset( $texts, $args );

		return new \WP_Error(
			'wpaiab_unsupported',
			sprintf(
				/* translators: %s: provider name. */
				__( '%s does not support embeddings.', 'wp-ai-agent-bridge' ),
				$this->get_label()
			),
			array( 'status' => 501 )
		);
	}

	/**
	 * POST JSON to an endpoint and decode the response.
	 *
	 * Retries once on a 429 or 5xx, honouring `Retry-After` when present.
	 *
	 * @param string $url     Absolute endpoint URL.
	 * @param array  $body    Request body, JSON-encoded by this method.
	 * @param array  $headers Additional request headers.
	 * @param int    $timeout Request timeout in seconds.
	 * @return array|\WP_Error Decoded response body.
	 */
	protected function post( $url, array $body, array $headers = array(), $timeout = 0 ) {
		$timeout = $timeout > 0 ? (int) $timeout : (int) Settings::get( 'request_timeout', 60 );

		$args = array(
			'timeout'     => $timeout,
			'headers'     => array_merge(
				array(
					'Content-Type' => 'application/json',
					'Accept'       => 'application/json',
					'User-Agent'   => 'WP-AI-Agent-Bridge/' . WPAIAB_VERSION . '; ' . home_url( '/' ),
				),
				$headers
			),
			'body'        => wp_json_encode( $body ),
			'data_format' => 'body',
		);

		/**
		 * Filter the outgoing HTTP request arguments.
		 *
		 * @param array  $args     wp_remote_post arguments.
		 * @param string $url      Endpoint URL.
		 * @param string $provider Provider slug.
		 */
		$args = apply_filters( 'wpaiab_http_request_args', $args, $url, $this->get_slug() );

		$attempts = 0;
		$code     = 0;

		do {
			$attempts++;
			$response = wp_remote_post( $url, $args );

			if ( is_wp_error( $response ) ) {
				// Network-level failure: one retry, then give up.
				if ( $attempts < 2 ) {
					continue;
				}

				return new \WP_Error(
					'wpaiab_http_error',
					$response->get_error_message(),
					array( 'status' => 502 )
				);
			}

			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( ( 429 === $code || $code >= 500 ) && $attempts < 2 ) {
				$retry_after = (int) wp_remote_retrieve_header( $response, 'retry-after' );
				// Cap the wait so a PHP request never hangs on an upstream stall.
				usleep( min( max( $retry_after, 1 ), 3 ) * 1000000 );
				continue;
			}

			break;
		} while ( $attempts < 2 );

		$raw     = wp_remote_retrieve_body( $response );
		$decoded = json_decode( $raw, true );

		if ( $code < 200 || $code >= 300 ) {
			return new \WP_Error(
				'wpaiab_provider_error',
				$this->extract_error_message( $decoded, $raw, $code ),
				array(
					'status'   => 502,
					'provider' => $this->get_slug(),
					'code'     => $code,
				)
			);
		}

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error(
				'wpaiab_invalid_response',
				__( 'The AI provider returned a response that could not be parsed.', 'wp-ai-agent-bridge' ),
				array( 'status' => 502 )
			);
		}

		return $decoded;
	}

	/**
	 * Pull a useful message out of an error payload.
	 *
	 * @param mixed  $decoded Decoded body, if any.
	 * @param string $raw     Raw body.
	 * @param int    $code    HTTP status.
	 * @return string
	 */
	protected function extract_error_message( $decoded, $raw, $code ) {
		if ( is_array( $decoded ) ) {
			if ( isset( $decoded['error']['message'] ) ) {
				return (string) $decoded['error']['message'];
			}

			if ( isset( $decoded['error'] ) && is_string( $decoded['error'] ) ) {
				return $decoded['error'];
			}

			if ( isset( $decoded['message'] ) && is_string( $decoded['message'] ) ) {
				return $decoded['message'];
			}
		}

		if ( 401 === $code || 403 === $code ) {
			return __( 'The AI provider rejected the API key. Check the credentials in Settings.', 'wp-ai-agent-bridge' );
		}

		if ( 429 === $code ) {
			return __( 'The AI provider is rate limiting this site. Try again shortly.', 'wp-ai-agent-bridge' );
		}

		return sprintf(
			/* translators: 1: HTTP status code, 2: response excerpt. */
			__( 'AI provider request failed (HTTP %1$d): %2$s', 'wp-ai-agent-bridge' ),
			$code,
			substr( wp_strip_all_tags( (string) $raw ), 0, 200 )
		);
	}

	/**
	 * Normalise a message list into role/content pairs.
	 *
	 * `content` is either a plain string, or a list of canonical blocks:
	 * `array{ type: 'text', text: string }` and
	 * `array{ type: 'image', media_type: string, data: string }` where `data`
	 * is base64. Providers translate the canonical blocks into their own
	 * wire format in {@see format_content()}.
	 *
	 * @param array $messages Raw messages.
	 * @return array
	 */
	protected function normalize_messages( array $messages ) {
		$normalized = array();

		foreach ( $messages as $message ) {
			if ( ! is_array( $message ) || empty( $message['content'] ) ) {
				continue;
			}

			$role = isset( $message['role'] ) ? $message['role'] : 'user';

			if ( ! in_array( $role, array( 'user', 'assistant' ), true ) ) {
				$role = 'user';
			}

			$normalized[] = array(
				'role'    => $role,
				'content' => $this->format_content( $message['content'] ),
			);
		}

		return $normalized;
	}

	/**
	 * Convert canonical content into the provider's wire format.
	 *
	 * The default implementation flattens everything to text, which is the
	 * right behaviour for a provider without vision support.
	 *
	 * @param mixed $content String or list of canonical blocks.
	 * @return mixed
	 */
	protected function format_content( $content ) {
		if ( is_string( $content ) ) {
			return $content;
		}

		if ( ! is_array( $content ) ) {
			return wp_json_encode( $content );
		}

		$text = '';

		foreach ( $content as $block ) {
			if ( isset( $block['type'], $block['text'] ) && 'text' === $block['type'] ) {
				$text .= ( '' === $text ? '' : "\n" ) . $block['text'];
			}
		}

		return $text;
	}

	/**
	 * Whether this provider can accept image blocks.
	 *
	 * @return bool
	 */
	public function supports_vision() {
		return false;
	}
}
