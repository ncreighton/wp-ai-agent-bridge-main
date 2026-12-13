<?php
/**
 * The façade every feature calls. Wraps provider dispatch with capability
 * checks, rate limiting, fallback, logging and filters.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

use WPAIAB\Providers\Provider_Registry;

defined( 'ABSPATH' ) || exit;

/**
 * High-level AI client.
 */
class Client {

	/**
	 * Send a chat request.
	 *
	 * @param array $messages List of `array{ role, content }`.
	 * @param array $args {
	 *     Optional.
	 *
	 *     @type string $provider    Provider slug. Default: configured provider.
	 *     @type string $model       Model override.
	 *     @type string $system      System prompt.
	 *     @type int    $max_tokens  Response cap.
	 *     @type float  $temperature Sampling temperature.
	 *     @type string $route       Label recorded in the log. Default 'chat'.
	 *     @type bool   $skip_rate_limit Internal use for cron/CLI.
	 * }
	 * @return array|\WP_Error
	 */
	public static function chat( array $messages, array $args = array() ) {
		$route = isset( $args['route'] ) ? $args['route'] : 'chat';

		if ( empty( $args['skip_rate_limit'] ) ) {
			$allowed = Rate_Limiter::check( $route );

			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}

		$args = self::apply_defaults( $args );

		/**
		 * Filter the messages before they are sent to a provider.
		 *
		 * @param array $messages Chat messages.
		 * @param array $args     Request arguments.
		 */
		$messages = apply_filters( 'wpaiab_pre_request_messages', $messages, $args );

		/**
		 * Short-circuit a chat request. Return a response array to bypass the
		 * provider entirely — useful for caching layers and test doubles.
		 *
		 * @param null|array|\WP_Error $pre      Null to continue.
		 * @param array                $messages Chat messages.
		 * @param array                $args     Request arguments.
		 */
		$pre = apply_filters( 'wpaiab_pre_chat', null, $messages, $args );

		if ( null !== $pre ) {
			return $pre;
		}

		$result = self::dispatch( 'chat', array( $messages, $args ), $args, $route );

		/**
		 * Filter the completed chat result.
		 *
		 * @param array|\WP_Error $result   Provider result.
		 * @param array           $messages Chat messages.
		 * @param array           $args     Request arguments.
		 */
		return apply_filters( 'wpaiab_chat_result', $result, $messages, $args );
	}

	/**
	 * Convenience wrapper for a single-turn prompt.
	 *
	 * @param string $prompt User prompt.
	 * @param array  $args   See chat().
	 * @return string|\WP_Error Completion text.
	 */
	public static function complete( $prompt, array $args = array() ) {
		$result = self::chat(
			array(
				array(
					'role'    => 'user',
					'content' => (string) $prompt,
				),
			),
			$args
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		return isset( $result['content'] ) ? $result['content'] : '';
	}

	/**
	 * Create embeddings.
	 *
	 * @param string[] $texts Input strings.
	 * @param array    $args  See chat(). Provider must support `embeddings`.
	 * @return array|\WP_Error
	 */
	public static function embed( array $texts, array $args = array() ) {
		$route = isset( $args['route'] ) ? $args['route'] : 'embeddings';

		if ( empty( $args['skip_rate_limit'] ) ) {
			$allowed = Rate_Limiter::check( $route );

			if ( is_wp_error( $allowed ) ) {
				return $allowed;
			}
		}

		// The default chat provider may not support embeddings, so unless the
		// caller named one explicitly, pick a provider that actually can.
		$explicit = ! empty( $args['provider'] );

		$args = self::apply_defaults( $args );

		if ( ! $explicit ) {
			$capable = Provider_Registry::configured( 'embeddings' );

			if ( empty( $capable ) ) {
				return new \WP_Error(
					'wpaiab_no_embedding_provider',
					__( 'No configured provider supports embeddings. Add an OpenAI key or a local embedding endpoint.', 'wp-ai-agent-bridge' ),
					array( 'status' => 400 )
				);
			}

			$default          = Settings::get( 'default_provider', '' );
			$args['provider'] = isset( $capable[ $default ] ) ? $default : key( $capable );
		}

		return self::dispatch( 'embed', array( $texts, $args ), $args, $route );
	}

	/**
	 * Merge global defaults into per-request arguments.
	 *
	 * @param array $args Request arguments.
	 * @return array
	 */
	private static function apply_defaults( array $args ) {
		$defaults = array(
			'provider'    => Settings::get( 'default_provider', 'anthropic' ),
			'max_tokens'  => (int) Settings::get( 'max_tokens', 1024 ),
			'temperature' => (float) Settings::get( 'temperature', 0.7 ),
			'timeout'     => (int) Settings::get( 'request_timeout', 60 ),
		);

		$args = wp_parse_args( $args, $defaults );

		$global_system = trim( (string) Settings::get( 'system_prompt', '' ) );

		if ( '' !== $global_system ) {
			$args['system'] = empty( $args['system'] )
				? $global_system
				: $global_system . "\n\n" . $args['system'];
		}

		/**
		 * Filter the resolved request arguments.
		 *
		 * @param array $args Request arguments.
		 */
		return apply_filters( 'wpaiab_request_args', $args );
	}

	/**
	 * Call a provider method, log it, and fall back on failure.
	 *
	 * @param string $method Provider method: `chat` or `embed`.
	 * @param array  $params Positional arguments for the method.
	 * @param array  $args   Resolved request arguments.
	 * @param string $route  Log route label.
	 * @return array|\WP_Error
	 */
	private static function dispatch( $method, array $params, array $args, $route ) {
		$result = self::call_provider( $args['provider'], $method, $params, $args, $route );

		if ( ! is_wp_error( $result ) ) {
			return $result;
		}

		$fallback = Settings::get( 'fallback_provider', '' );

		if ( ! $fallback || $fallback === $args['provider'] ) {
			return $result;
		}

		// Configuration and validation errors will fail the same way on the
		// fallback, so only retry on transport/provider failures.
		if ( ! in_array( $result->get_error_code(), array( 'wpaiab_http_error', 'wpaiab_provider_error', 'wpaiab_invalid_response' ), true ) ) {
			return $result;
		}

		$fallback_result = self::call_provider( $fallback, $method, $params, $args, $route . ':fallback' );

		return is_wp_error( $fallback_result ) ? $result : $fallback_result;
	}

	/**
	 * Execute a single provider call with timing and logging.
	 *
	 * @param string $slug   Provider slug.
	 * @param string $method Provider method.
	 * @param array  $params Positional arguments.
	 * @param array  $args   Resolved request arguments.
	 * @param string $route  Log route label.
	 * @return array|\WP_Error
	 */
	private static function call_provider( $slug, $method, array $params, array $args, $route ) {
		$provider = Provider_Registry::get( $slug );

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		$capability = 'embed' === $method ? 'embeddings' : 'chat';

		if ( ! $provider->supports( $capability ) ) {
			return new \WP_Error(
				'wpaiab_unsupported',
				sprintf(
					/* translators: 1: provider label, 2: capability. */
					__( '%1$s does not support %2$s.', 'wp-ai-agent-bridge' ),
					$provider->get_label(),
					$capability
				),
				array( 'status' => 400 )
			);
		}

		$started = microtime( true );
		$result  = call_user_func_array( array( $provider, $method ), $params );
		$elapsed = (int) round( ( microtime( true ) - $started ) * 1000 );

		$entry = array(
			'provider'    => $provider->get_slug(),
			'model'       => isset( $args['model'] ) ? $args['model'] : $provider->get_default_model(),
			'route'       => $route,
			'duration_ms' => $elapsed,
			'request'     => $params[0],
		);

		if ( is_wp_error( $result ) ) {
			$entry['status'] = 'error';
			$entry['error']  = $result->get_error_message();

			Logger::log( $entry );

			/**
			 * Fires when a provider call fails.
			 *
			 * @param \WP_Error $result Error object.
			 * @param array     $entry  Log entry.
			 */
			do_action( 'wpaiab_request_failed', $result, $entry );

			return $result;
		}

		$entry['status']        = 'success';
		$entry['model']         = isset( $result['model'] ) ? $result['model'] : $entry['model'];
		$entry['input_tokens']  = isset( $result['usage']['input_tokens'] ) ? (int) $result['usage']['input_tokens'] : 0;
		$entry['output_tokens'] = isset( $result['usage']['output_tokens'] ) ? (int) $result['usage']['output_tokens'] : 0;
		$entry['response']      = isset( $result['content'] ) ? $result['content'] : '[vectors]';

		Logger::log( $entry );

		/**
		 * Fires after a successful provider call.
		 *
		 * @param array $result Provider result.
		 * @param array $entry  Log entry.
		 */
		do_action( 'wpaiab_request_completed', $result, $entry );

		return $result;
	}
}
