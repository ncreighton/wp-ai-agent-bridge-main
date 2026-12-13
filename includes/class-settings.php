<?php
/**
 * Typed access to the plugin settings array, with credential encryption
 * handled transparently on read and write.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Settings repository.
 */
class Settings {

	/**
	 * Runtime cache of the decoded option.
	 *
	 * @var array|null
	 */
	private static $cache = null;

	/**
	 * Keys whose values are encrypted at rest.
	 *
	 * @var string[]
	 */
	const SECRET_KEYS = array(
		'anthropic_api_key',
		'openai_api_key',
		'local_api_key',
	);

	/**
	 * Default configuration.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			// Provider selection.
			'default_provider'           => 'anthropic',
			'fallback_provider'          => '',

			// Anthropic.
			'anthropic_api_key'          => '',
			'anthropic_model'            => 'claude-sonnet-5',

			// OpenAI.
			'openai_api_key'             => '',
			'openai_model'               => 'gpt-4o-mini',
			'openai_embedding_model'     => 'text-embedding-3-small',

			// Local / OpenAI-compatible endpoint (Ollama, LM Studio, vLLM…).
			'local_base_url'             => 'http://localhost:11434/v1',
			'local_api_key'              => '',
			'local_model'                => 'llama3.1',

			// Generation defaults.
			'max_tokens'                 => 1024,
			'temperature'                => 0.7,
			'system_prompt'              => '',
			'request_timeout'            => 60,

			// Access control.
			'required_capability'        => 'edit_posts',
			'allow_public_chat'          => false,
			'public_chat_capability'     => '',

			// Rate limiting.
			'rate_limit_enabled'         => true,
			'rate_limit_requests'        => 30,
			'rate_limit_window'          => 3600,
			'daily_token_quota'          => 0,

			// Logging.
			'logging_enabled'            => true,
			'log_request_bodies'         => false,
			'log_retention_days'         => 30,

			// Privacy.
			'anonymize_logs'             => true,
			'strip_pii'                  => true,
			'keep_data_on_uninstall'     => false,

			// Features.
			'enable_content_assistant'   => true,
			'enable_comment_moderation'  => false,
			'comment_moderation_action'  => 'flag',
			'comment_toxicity_threshold' => 0.7,
			'enable_seo'                 => true,
			'enable_alt_text'            => true,
			'enable_translation'         => true,
			'enable_chat_widget'         => false,
			'chat_widget_greeting'       => '',
			'enable_embeddings'          => false,
		);
	}

	/**
	 * Get the full settings array with secrets decrypted.
	 *
	 * @return array
	 */
	public static function all() {
		if ( null !== self::$cache ) {
			return self::$cache;
		}

		$stored = get_option( WPAIAB_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		$settings = array_merge( self::defaults(), $stored );

		foreach ( self::SECRET_KEYS as $key ) {
			$settings[ $key ] = Encryption::decrypt( isset( $settings[ $key ] ) ? $settings[ $key ] : '' );
		}

		/**
		 * Filter the resolved plugin settings.
		 *
		 * Useful for pinning credentials to environment variables:
		 * `add_filter( 'wpaiab_settings', fn( $s ) => $s + [ 'anthropic_api_key' => getenv( 'ANTHROPIC_API_KEY' ) ] );`
		 *
		 * @param array $settings Resolved settings.
		 */
		self::$cache = apply_filters( 'wpaiab_settings', $settings );

		return self::$cache;
	}

	/**
	 * Read a single setting.
	 *
	 * @param string $key     Setting key.
	 * @param mixed  $default Value returned when the key is unset.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		$settings = self::all();

		if ( ! array_key_exists( $key, $settings ) ) {
			return $default;
		}

		return $settings[ $key ];
	}

	/**
	 * Persist a partial settings update.
	 *
	 * @param array $values Key/value pairs to merge in.
	 * @return void
	 */
	public static function update( array $values ) {
		$stored = get_option( WPAIAB_OPTION, array() );

		if ( ! is_array( $stored ) ) {
			$stored = array();
		}

		foreach ( $values as $key => $value ) {
			if ( in_array( $key, self::SECRET_KEYS, true ) ) {
				$value = Encryption::encrypt( $value );
			}

			$stored[ $key ] = $value;
		}

		update_option( WPAIAB_OPTION, $stored );
		self::flush();
	}

	/**
	 * Clear the runtime cache.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$cache = null;
	}

	/**
	 * Whether a provider has enough configuration to be usable.
	 *
	 * @param string $provider Provider slug.
	 * @return bool
	 */
	public static function is_provider_configured( $provider ) {
		switch ( $provider ) {
			case 'anthropic':
				return '' !== self::get( 'anthropic_api_key', '' );
			case 'openai':
				return '' !== self::get( 'openai_api_key', '' );
			case 'local':
				return '' !== self::get( 'local_base_url', '' );
		}

		/**
		 * Report whether a custom provider is configured.
		 *
		 * @param bool   $configured Default false.
		 * @param string $provider   Provider slug.
		 */
		return (bool) apply_filters( 'wpaiab_provider_configured', false, $provider );
	}
}
