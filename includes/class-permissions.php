<?php
/**
 * Capability checks shared by REST routes, AJAX handlers and CLI.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Access control.
 */
class Permissions {

	/**
	 * Can the current user invoke AI features?
	 *
	 * @param string $context Feature context, passed to the filter.
	 * @return bool
	 */
	public static function can_use( $context = '' ) {
		$capability = Settings::get( 'required_capability', 'edit_posts' );
		$allowed    = $capability ? current_user_can( $capability ) : is_user_logged_in();

		/**
		 * Filter whether the current user may use an AI feature.
		 *
		 * @param bool   $allowed    Result of the capability check.
		 * @param string $context    Feature context.
		 * @param string $capability Configured capability.
		 */
		return (bool) apply_filters( 'wpaiab_user_can_use', $allowed, $context, $capability );
	}

	/**
	 * Can the current user change plugin settings?
	 *
	 * @return bool
	 */
	public static function can_manage() {
		/**
		 * Filter whether the current user may manage plugin settings.
		 *
		 * @param bool $allowed Defaults to manage_options.
		 */
		return (bool) apply_filters( 'wpaiab_user_can_manage', current_user_can( 'manage_options' ) );
	}

	/**
	 * Access check for the public-facing chat endpoint.
	 *
	 * @return bool
	 */
	public static function can_use_public_chat() {
		if ( self::can_use( 'chat' ) ) {
			return true;
		}

		if ( ! Settings::get( 'allow_public_chat', false ) ) {
			return false;
		}

		$capability = Settings::get( 'public_chat_capability', '' );

		if ( $capability ) {
			return current_user_can( $capability );
		}

		/**
		 * Filter whether an anonymous visitor may use the chat endpoint.
		 *
		 * Public chat is disabled by default; enabling it exposes billable
		 * API calls to unauthenticated traffic, so keep the rate limiter on.
		 *
		 * @param bool $allowed True when public chat is enabled.
		 */
		return (bool) apply_filters( 'wpaiab_allow_public_chat', true );
	}

	/**
	 * Build a WP_Error for a rejected request.
	 *
	 * @param string $message Optional message override.
	 * @return \WP_Error
	 */
	public static function forbidden( $message = '' ) {
		return new \WP_Error(
			'wpaiab_forbidden',
			$message ? $message : __( 'You do not have permission to use this AI feature.', 'wp-ai-agent-bridge' ),
			array( 'status' => is_user_logged_in() ? 403 : 401 )
		);
	}
}
