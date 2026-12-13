<?php
/**
 * Provider registry.
 *
 * Third-party code can register additional providers:
 *
 *     add_filter( 'wpaiab_providers', function ( $providers ) {
 *         $providers['my-gateway'] = new My_Gateway_Provider();
 *         return $providers;
 *     } );
 *
 * @package WPAIAB
 */

namespace WPAIAB\Providers;

use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Resolves provider slugs to instances.
 */
class Provider_Registry {

	/**
	 * Cached instances keyed by slug.
	 *
	 * @var Provider[]|null
	 */
	private static $providers = null;

	/**
	 * All registered providers.
	 *
	 * @return Provider[] Keyed by slug.
	 */
	public static function all() {
		if ( null !== self::$providers ) {
			return self::$providers;
		}

		$providers = array(
			'anthropic' => new Anthropic_Provider(),
			'openai'    => new OpenAI_Provider(),
			'local'     => new Local_Provider(),
		);

		/**
		 * Filter the registered AI providers.
		 *
		 * @param Provider[] $providers Map of slug => provider instance.
		 */
		$providers = apply_filters( 'wpaiab_providers', $providers );

		self::$providers = array_filter(
			$providers,
			static function ( $provider ) {
				return $provider instanceof Provider;
			}
		);

		return self::$providers;
	}

	/**
	 * Get one provider by slug.
	 *
	 * @param string $slug Provider slug. Empty for the configured default.
	 * @return Provider|\WP_Error
	 */
	public static function get( $slug = '' ) {
		if ( '' === $slug || null === $slug ) {
			$slug = Settings::get( 'default_provider', 'anthropic' );
		}

		$providers = self::all();

		if ( ! isset( $providers[ $slug ] ) ) {
			return new \WP_Error(
				'wpaiab_unknown_provider',
				sprintf(
					/* translators: %s: provider slug. */
					__( 'Unknown AI provider "%s".', 'wp-ai-agent-bridge' ),
					$slug
				),
				array( 'status' => 400 )
			);
		}

		return $providers[ $slug ];
	}

	/**
	 * Providers that are ready to use.
	 *
	 * @param string $capability Optional capability filter.
	 * @return Provider[]
	 */
	public static function configured( $capability = '' ) {
		return array_filter(
			self::all(),
			static function ( $provider ) use ( $capability ) {
				if ( ! $provider->is_configured() ) {
					return false;
				}

				return '' === $capability || $provider->supports( $capability );
			}
		);
	}

	/**
	 * Slug => label map, for settings dropdowns.
	 *
	 * @return array
	 */
	public static function choices() {
		$choices = array();

		foreach ( self::all() as $slug => $provider ) {
			$choices[ $slug ] = $provider->get_label();
		}

		return $choices;
	}

	/**
	 * Drop the cached instances. Used by tests and after settings changes.
	 *
	 * @return void
	 */
	public static function flush() {
		self::$providers = null;
	}
}
