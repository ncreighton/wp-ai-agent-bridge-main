<?php
/**
 * Per-user (and per-IP, for anonymous traffic) request throttling plus a
 * daily token quota.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Sliding-window rate limiter backed by transients.
 */
class Rate_Limiter {

	/**
	 * Check the caller against the configured limits.
	 *
	 * @param string $route Logical route being called, for error context.
	 * @return true|\WP_Error True when allowed.
	 */
	public static function check( $route = '' ) {
		if ( ! Settings::get( 'rate_limit_enabled', true ) ) {
			return true;
		}

		/**
		 * Short-circuit the rate limiter.
		 *
		 * @param bool   $bypass False by default.
		 * @param string $route  Route being called.
		 */
		if ( apply_filters( 'wpaiab_bypass_rate_limit', false, $route ) ) {
			return true;
		}

		$limit  = self::limit_for_current_user();
		$window = max( 1, (int) Settings::get( 'rate_limit_window', HOUR_IN_SECONDS ) );

		if ( $limit < 1 ) {
			return true;
		}

		$key  = self::transient_key();
		$hits = get_transient( $key );
		$hits = is_array( $hits ) ? $hits : array();
		$now  = time();
		$hits = array_values(
			array_filter(
				$hits,
				static function ( $timestamp ) use ( $now, $window ) {
					return ( $now - $timestamp ) < $window;
				}
			)
		);

		if ( count( $hits ) >= $limit ) {
			$retry_after = $window - ( $now - min( $hits ) );

			return new \WP_Error(
				'wpaiab_rate_limited',
				sprintf(
					/* translators: 1: request limit, 2: window in seconds. */
					__( 'Rate limit exceeded: %1$d requests per %2$d seconds.', 'wp-ai-agent-bridge' ),
					$limit,
					$window
				),
				array(
					'status'      => 429,
					'retry_after' => max( 1, $retry_after ),
				)
			);
		}

		$hits[] = $now;
		set_transient( $key, $hits, $window );

		return self::check_token_quota();
	}

	/**
	 * Requests remaining in the current window.
	 *
	 * @return int
	 */
	public static function remaining() {
		if ( ! Settings::get( 'rate_limit_enabled', true ) ) {
			return -1;
		}

		$limit  = self::limit_for_current_user();
		$window = max( 1, (int) Settings::get( 'rate_limit_window', HOUR_IN_SECONDS ) );
		$hits   = get_transient( self::transient_key() );
		$hits   = is_array( $hits ) ? $hits : array();
		$now    = time();

		$hits = array_filter(
			$hits,
			static function ( $timestamp ) use ( $now, $window ) {
				return ( $now - $timestamp ) < $window;
			}
		);

		return max( 0, $limit - count( $hits ) );
	}

	/**
	 * Reset the counter for a user.
	 *
	 * @param int $user_id User ID. Defaults to the current user.
	 * @return void
	 */
	public static function reset( $user_id = 0 ) {
		$user_id = $user_id ? (int) $user_id : get_current_user_id();
		delete_transient( 'wpaiab_rl_u' . $user_id );
	}

	/**
	 * Resolve the request limit for the current user, allowing per-role
	 * overrides through a filter.
	 *
	 * @return int
	 */
	private static function limit_for_current_user() {
		$limit = (int) Settings::get( 'rate_limit_requests', 30 );

		// Administrators are generously limited by default.
		if ( current_user_can( 'manage_options' ) ) {
			$limit = $limit * 10;
		}

		/**
		 * Filter the request limit applied to the current user.
		 *
		 * @param int $limit   Requests allowed per window.
		 * @param int $user_id Current user ID (0 for anonymous).
		 */
		return (int) apply_filters( 'wpaiab_rate_limit', $limit, get_current_user_id() );
	}

	/**
	 * Enforce the rolling 24-hour token quota.
	 *
	 * @return true|\WP_Error
	 */
	private static function check_token_quota() {
		$quota = (int) Settings::get( 'daily_token_quota', 0 );

		if ( $quota < 1 ) {
			return true;
		}

		$user_id = get_current_user_id();

		if ( ! $user_id || Settings::get( 'anonymize_logs', true ) ) {
			// Without an attributable user ID the quota cannot be measured.
			return true;
		}

		$used = Logger::tokens_used( $user_id, gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) );

		if ( $used >= $quota ) {
			return new \WP_Error(
				'wpaiab_quota_exceeded',
				sprintf(
					/* translators: 1: tokens used, 2: quota. */
					__( 'Daily token quota exceeded (%1$d of %2$d used).', 'wp-ai-agent-bridge' ),
					$used,
					$quota
				),
				array( 'status' => 429 )
			);
		}

		return true;
	}

	/**
	 * Transient key for the current caller.
	 *
	 * @return string
	 */
	private static function transient_key() {
		$user_id = get_current_user_id();

		if ( $user_id ) {
			return 'wpaiab_rl_u' . $user_id;
		}

		return 'wpaiab_rl_a' . substr( md5( self::client_ip() . wp_salt() ), 0, 20 );
	}

	/**
	 * Best-effort client IP. Only used as a hashed bucket key.
	 *
	 * @return string
	 */
	private static function client_ip() {
		$ip = isset( $_SERVER['REMOTE_ADDR'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REMOTE_ADDR'] ) ) : '';

		/**
		 * Filter the client IP used for anonymous rate limiting.
		 *
		 * Sites behind a proxy should map this to the trusted forwarded header.
		 *
		 * @param string $ip Remote address.
		 */
		return (string) apply_filters( 'wpaiab_client_ip', $ip );
	}
}
