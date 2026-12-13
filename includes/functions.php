<?php
/**
 * Public procedural API.
 *
 * These wrappers are the supported surface for theme and plugin authors —
 * the classes behind them may change between minor versions.
 *
 * @package WPAIAB
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wpaiab_chat' ) ) {
	/**
	 * Run a multi-turn chat request.
	 *
	 * @param array $messages List of `array{ role: 'user'|'assistant', content: string }`.
	 * @param array $args     Optional provider, model, system, max_tokens, temperature.
	 * @return array|WP_Error `array{ content, model, usage, raw }`.
	 */
	function wpaiab_chat( array $messages, array $args = array() ) {
		return \WPAIAB\Client::chat( $messages, $args );
	}
}

if ( ! function_exists( 'wpaiab_complete' ) ) {
	/**
	 * Run a single-turn prompt and get the text back.
	 *
	 * @param string $prompt Prompt text.
	 * @param array  $args   Optional provider, model, system, max_tokens, temperature.
	 * @return string|WP_Error
	 */
	function wpaiab_complete( $prompt, array $args = array() ) {
		return \WPAIAB\Client::complete( $prompt, $args );
	}
}

if ( ! function_exists( 'wpaiab_embed' ) ) {
	/**
	 * Create embedding vectors.
	 *
	 * @param string|string[] $texts One or more input strings.
	 * @param array           $args  Optional provider, model.
	 * @return array|WP_Error `array{ vectors, model, dimensions }`.
	 */
	function wpaiab_embed( $texts, array $args = array() ) {
		return \WPAIAB\Client::embed( (array) $texts, $args );
	}
}

if ( ! function_exists( 'wpaiab_is_configured' ) ) {
	/**
	 * Whether at least one provider is ready to use.
	 *
	 * @param string $capability Optional: `chat` or `embeddings`.
	 * @return bool
	 */
	function wpaiab_is_configured( $capability = 'chat' ) {
		return ! empty( \WPAIAB\Providers\Provider_Registry::configured( $capability ) );
	}
}

if ( ! function_exists( 'wpaiab_can_use' ) ) {
	/**
	 * Whether the current user may invoke AI features.
	 *
	 * @param string $context Optional feature context.
	 * @return bool
	 */
	function wpaiab_can_use( $context = '' ) {
		return \WPAIAB\Permissions::can_use( $context );
	}
}

if ( ! function_exists( 'wpaiab_get_setting' ) ) {
	/**
	 * Read a plugin setting.
	 *
	 * API keys are returned decrypted — never echo the result.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Fallback value.
	 * @return mixed
	 */
	function wpaiab_get_setting( $key, $default = null ) {
		return \WPAIAB\Settings::get( $key, $default );
	}
}
