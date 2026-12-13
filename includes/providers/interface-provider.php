<?php
/**
 * Contract every AI provider must satisfy.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Providers;

defined( 'ABSPATH' ) || exit;

/**
 * AI provider contract.
 */
interface Provider {

	/**
	 * Machine-readable provider slug, e.g. `anthropic`.
	 *
	 * @return string
	 */
	public function get_slug();

	/**
	 * Human-readable provider name.
	 *
	 * @return string
	 */
	public function get_label();

	/**
	 * Whether the provider has the credentials it needs.
	 *
	 * @return bool
	 */
	public function is_configured();

	/**
	 * The model used when the caller does not name one.
	 *
	 * @return string
	 */
	public function get_default_model();

	/**
	 * Whether the provider supports a capability: `chat` or `embeddings`.
	 *
	 * @param string $capability Capability slug.
	 * @return bool
	 */
	public function supports( $capability );

	/**
	 * Run a chat completion.
	 *
	 * @param array $messages List of `array{ role: string, content: string }`.
	 * @param array $args     Optional model, system, max_tokens, temperature, timeout.
	 * @return array|\WP_Error `array{ content, model, usage, raw }` on success.
	 */
	public function chat( array $messages, array $args = array() );

	/**
	 * Create embedding vectors.
	 *
	 * @param string[] $texts Input strings.
	 * @param array    $args  Optional model, timeout.
	 * @return array|\WP_Error `array{ vectors, model, dimensions }` on success.
	 */
	public function embed( array $texts, array $args = array() );
}
