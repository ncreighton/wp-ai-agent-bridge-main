<?php
/**
 * PII scrubbing and GDPR exporter/eraser registration.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Privacy helpers.
 */
class Privacy {

	/**
	 * Register the WordPress personal data exporter and eraser.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
		add_action( 'admin_init', array( $this, 'add_privacy_policy_content' ) );
	}

	/**
	 * Redact obvious PII from a string or nested array.
	 *
	 * Covers e-mail addresses, phone numbers, credit-card-shaped digits,
	 * US-style national IDs and bearer tokens. It is a safety net, not a
	 * guarantee — do not enable request-body logging on sites handling
	 * regulated data.
	 *
	 * @param mixed $value String, array or object to scrub.
	 * @return mixed Same shape as the input.
	 */
	public static function scrub( $value ) {
		if ( is_array( $value ) ) {
			return array_map( array( __CLASS__, 'scrub' ), $value );
		}

		if ( is_object( $value ) ) {
			return (object) array_map( array( __CLASS__, 'scrub' ), (array) $value );
		}

		if ( ! is_string( $value ) ) {
			return $value;
		}

		$patterns = array(
			'/[\w.+-]+@[\w-]+\.[\w.-]+/'                         => '[email]',
			'/\b(?:\d[ -]*?){13,16}\b/'                          => '[card]',
			'/\b\d{3}-\d{2}-\d{4}\b/'                            => '[national-id]',
			'/\b\+?\d[\d\s().-]{8,}\d\b/'                        => '[phone]',
			'/\b(?:sk|pk|api|key|token)[-_][A-Za-z0-9_-]{16,}/i' => '[secret]',
			'/\bBearer\s+[A-Za-z0-9._-]{16,}/i'                  => 'Bearer [secret]',
			'/\b(?:\d{1,3}\.){3}\d{1,3}\b/'                      => '[ip]',
		);

		/**
		 * Filter the PII redaction patterns.
		 *
		 * @param array $patterns Map of regex => replacement.
		 */
		$patterns = apply_filters( 'wpaiab_pii_patterns', $patterns );

		$scrubbed = preg_replace( array_keys( $patterns ), array_values( $patterns ), $value );

		return null === $scrubbed ? $value : $scrubbed;
	}

	/**
	 * Add the exporter callback.
	 *
	 * @param array $exporters Registered exporters.
	 * @return array
	 */
	public function register_exporter( $exporters ) {
		$exporters['wp-ai-agent-bridge'] = array(
			'exporter_friendly_name' => __( 'WP AI Agent Bridge', 'wp-ai-agent-bridge' ),
			'callback'               => array( $this, 'export_user_data' ),
		);

		return $exporters;
	}

	/**
	 * Add the eraser callback.
	 *
	 * @param array $erasers Registered erasers.
	 * @return array
	 */
	public function register_eraser( $erasers ) {
		$erasers['wp-ai-agent-bridge'] = array(
			'eraser_friendly_name' => __( 'WP AI Agent Bridge', 'wp-ai-agent-bridge' ),
			'callback'             => array( $this, 'erase_user_data' ),
		);

		return $erasers;
	}

	/**
	 * Export a user's AI interaction log.
	 *
	 * @param string $email_address User e-mail.
	 * @param int    $page          1-indexed page.
	 * @return array
	 */
	public function export_user_data( $email_address, $page = 1 ) {
		$user = get_user_by( 'email', $email_address );

		if ( ! $user ) {
			return array(
				'data' => array(),
				'done' => true,
			);
		}

		global $wpdb;

		$per_page = 100;
		$page     = max( 1, (int) $page );

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				'SELECT id, created_at, provider, model, route, status FROM ' . Logger::table() . ' WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d', // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
				$user->ID,
				$per_page,
				( $page - 1 ) * $per_page
			),
			ARRAY_A
		);

		$export = array();

		foreach ( $rows as $row ) {
			$export[] = array(
				'group_id'    => 'wpaiab-logs',
				'group_label' => __( 'AI requests', 'wp-ai-agent-bridge' ),
				'item_id'     => 'wpaiab-log-' . $row['id'],
				'data'        => array(
					array(
						'name'  => __( 'Date', 'wp-ai-agent-bridge' ),
						'value' => $row['created_at'],
					),
					array(
						'name'  => __( 'Provider', 'wp-ai-agent-bridge' ),
						'value' => $row['provider'],
					),
					array(
						'name'  => __( 'Model', 'wp-ai-agent-bridge' ),
						'value' => $row['model'],
					),
					array(
						'name'  => __( 'Feature', 'wp-ai-agent-bridge' ),
						'value' => $row['route'],
					),
					array(
						'name'  => __( 'Status', 'wp-ai-agent-bridge' ),
						'value' => $row['status'],
					),
				),
			);
		}

		return array(
			'data' => $export,
			'done' => count( $rows ) < $per_page,
		);
	}

	/**
	 * Erase a user's AI interaction log.
	 *
	 * @param string $email_address User e-mail.
	 * @param int    $page          1-indexed page. Unused; erasure is atomic.
	 * @return array
	 */
	public function erase_user_data( $email_address, $page = 1 ) {
		unset( $page );

		$user = get_user_by( 'email', $email_address );

		if ( ! $user ) {
			return array(
				'items_removed'  => false,
				'items_retained' => false,
				'messages'       => array(),
				'done'           => true,
			);
		}

		global $wpdb;

		$removed = $wpdb->delete( Logger::table(), array( 'user_id' => $user->ID ), array( '%d' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		Rate_Limiter::reset( $user->ID );

		return array(
			'items_removed'  => (bool) $removed,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Suggest privacy policy text in wp-admin.
	 *
	 * @return void
	 */
	public function add_privacy_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = '<p>' . __( 'This site uses WP AI Agent Bridge to send selected content to a third-party AI provider in order to generate suggestions, summaries and translations. Text you submit through AI-powered features is transmitted to the configured provider and is subject to that provider\'s privacy policy. A record of each request (timestamp, provider, model and outcome) is retained for a limited period for debugging and abuse prevention.', 'wp-ai-agent-bridge' ) . '</p>';

		wp_add_privacy_policy_content( __( 'WP AI Agent Bridge', 'wp-ai-agent-bridge' ), wp_kses_post( $content ) );
	}
}
