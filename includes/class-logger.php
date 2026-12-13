<?php
/**
 * Request/response logging with PII scrubbing and retention pruning.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Writes AI interactions to a dedicated table.
 */
class Logger {

	/**
	 * Fully qualified log table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wpaiab_logs';
	}

	/**
	 * Record an interaction.
	 *
	 * @param array $entry {
	 *     @type string $provider      Provider slug.
	 *     @type string $model         Model identifier.
	 *     @type string $route         Logical route or feature name.
	 *     @type string $status        'success' or 'error'.
	 *     @type int    $duration_ms   Wall clock duration.
	 *     @type int    $input_tokens  Prompt tokens.
	 *     @type int    $output_tokens Completion tokens.
	 *     @type mixed  $request       Request payload.
	 *     @type mixed  $response      Response payload.
	 *     @type string $error         Error message, if any.
	 * }
	 * @return int|false Insert ID, or false when logging is disabled.
	 */
	public static function log( array $entry ) {
		if ( ! Settings::get( 'logging_enabled', true ) ) {
			return false;
		}

		global $wpdb;

		$user_id = get_current_user_id();

		if ( Settings::get( 'anonymize_logs', true ) ) {
			$user_id = 0;
		}

		$request  = null;
		$response = null;

		if ( Settings::get( 'log_request_bodies', false ) ) {
			$request  = self::encode( isset( $entry['request'] ) ? $entry['request'] : null );
			$response = self::encode( isset( $entry['response'] ) ? $entry['response'] : null );
		}

		$row = array(
			'created_at'    => current_time( 'mysql', true ),
			'user_id'       => $user_id,
			'provider'      => isset( $entry['provider'] ) ? substr( (string) $entry['provider'], 0, 64 ) : '',
			'model'         => isset( $entry['model'] ) ? substr( (string) $entry['model'], 0, 128 ) : '',
			'route'         => isset( $entry['route'] ) ? substr( (string) $entry['route'], 0, 128 ) : '',
			'status'        => isset( $entry['status'] ) ? substr( (string) $entry['status'], 0, 32 ) : '',
			'duration_ms'   => isset( $entry['duration_ms'] ) ? (int) $entry['duration_ms'] : 0,
			'input_tokens'  => isset( $entry['input_tokens'] ) ? (int) $entry['input_tokens'] : 0,
			'output_tokens' => isset( $entry['output_tokens'] ) ? (int) $entry['output_tokens'] : 0,
			'request'       => $request,
			'response'      => $response,
			'error'         => isset( $entry['error'] ) ? substr( (string) $entry['error'], 0, 1000 ) : null,
		);

		/**
		 * Filter a log row immediately before it is written.
		 *
		 * Return an empty array to skip the write entirely.
		 *
		 * @param array $row Row to insert.
		 */
		$row = apply_filters( 'wpaiab_log_entry', $row );

		if ( empty( $row ) ) {
			return false;
		}

		$wpdb->insert( self::table(), $row ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		return $wpdb->insert_id;
	}

	/**
	 * Fetch recent log rows.
	 *
	 * @param array $args {
	 *     @type int    $limit    Rows to return. Default 50.
	 *     @type int    $offset   Rows to skip. Default 0.
	 *     @type string $status   Filter by status.
	 *     @type string $provider Filter by provider.
	 * }
	 * @return array
	 */
	public static function recent( array $args = array() ) {
		global $wpdb;

		$args = wp_parse_args(
			$args,
			array(
				'limit'    => 50,
				'offset'   => 0,
				'status'   => '',
				'provider' => '',
			)
		);

		$where  = 'WHERE 1=1';
		$params = array();

		if ( $args['status'] ) {
			$where   .= ' AND status = %s';
			$params[] = $args['status'];
		}

		if ( $args['provider'] ) {
			$where   .= ' AND provider = %s';
			$params[] = $args['provider'];
		}

		$params[] = (int) $args['limit'];
		$params[] = (int) $args['offset'];

		$sql = 'SELECT * FROM ' . self::table() . " {$where} ORDER BY id DESC LIMIT %d OFFSET %d";

		return $wpdb->get_results( $wpdb->prepare( $sql, $params ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Aggregate token usage for a user over a period.
	 *
	 * @param int    $user_id User ID.
	 * @param string $since   MySQL UTC datetime lower bound.
	 * @return int Total tokens.
	 */
	public static function tokens_used( $user_id, $since ) {
		global $wpdb;

		$total = $wpdb->get_var( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT SUM(input_tokens + output_tokens) FROM ' . self::table() . ' WHERE user_id = %d AND created_at >= %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$user_id,
				$since
			)
		);

		return (int) $total;
	}

	/**
	 * Delete every log row.
	 *
	 * @return int Rows removed.
	 */
	public static function clear() {
		global $wpdb;
		return (int) $wpdb->query( 'DELETE FROM ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Cron callback: drop rows older than the retention window.
	 *
	 * @return int Rows removed.
	 */
	public static function prune() {
		$days = (int) Settings::get( 'log_retention_days', 30 );

		if ( $days < 1 ) {
			return 0;
		}

		global $wpdb;

		return (int) $wpdb->query( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'DELETE FROM ' . self::table() . ' WHERE created_at < %s', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				gmdate( 'Y-m-d H:i:s', time() - ( $days * DAY_IN_SECONDS ) )
			)
		);
	}

	/**
	 * JSON-encode a payload, scrubbing PII first when configured to.
	 *
	 * @param mixed $payload Arbitrary payload.
	 * @return string|null
	 */
	private static function encode( $payload ) {
		if ( null === $payload ) {
			return null;
		}

		if ( Settings::get( 'strip_pii', true ) ) {
			$payload = Privacy::scrub( $payload );
		}

		$json = wp_json_encode( $payload );

		// Guard against unbounded rows.
		if ( is_string( $json ) && strlen( $json ) > 65535 ) {
			$json = substr( $json, 0, 65500 ) . '…[truncated]';
		}

		return $json;
	}
}
