<?php
/**
 * Local / self-hosted model provider.
 *
 * Targets any OpenAI-compatible endpoint — Ollama, LM Studio, vLLM,
 * llama.cpp's server, LocalAI, or an internal gateway.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Providers;

use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * OpenAI-compatible local endpoint.
 */
class Local_Provider extends OpenAI_Provider {

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_slug() {
		return 'local';
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_label() {
		return __( 'Local / self-hosted model', 'wp-ai-agent-bridge' );
	}

	/**
	 * A local endpoint usually needs no key, so a base URL is enough.
	 *
	 * @return bool
	 */
	public function is_configured() {
		return '' !== Settings::get( 'local_base_url', '' );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	public function get_default_model() {
		return Settings::get( 'local_model', 'llama3.1' );
	}

	/**
	 * A local text model cannot be assumed to read images.
	 *
	 * @return bool
	 */
	public function supports_vision() {
		return false;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return string
	 */
	protected function base_url() {
		/**
		 * Filter the local model base URL.
		 *
		 * @param string $base_url Configured base URL.
		 */
		return untrailingslashit( apply_filters( 'wpaiab_local_base_url', Settings::get( 'local_base_url', '' ) ) );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @return array
	 */
	protected function auth_headers() {
		$key = Settings::get( 'local_api_key', '' );

		return '' === $key ? array() : array( 'Authorization' => 'Bearer ' . $key );
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string[] $texts Input strings.
	 * @param array    $args  Options.
	 * @return array|\WP_Error
	 */
	public function embed( array $texts, array $args = array() ) {
		if ( empty( $args['model'] ) ) {
			$args['model'] = $this->get_default_model();
		}

		return parent::embed( $texts, $args );
	}
}
