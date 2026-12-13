<?php
/**
 * AI-assisted comment moderation.
 *
 * Scores incoming comments for spam and toxicity and either flags them for
 * review or rejects them outright, depending on configuration.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Features;

use WPAIAB\REST\Analyze_Controller;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Comment moderation integration.
 */
class Comment_Moderation {

	/**
	 * Scores computed during moderation, awaiting a comment ID to attach to.
	 *
	 * @var array|null
	 */
	private $pending_scores = null;

	/**
	 * Hook the feature.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! Settings::get( 'enable_comment_moderation', false ) ) {
			return;
		}

		add_filter( 'pre_comment_approved', array( $this, 'moderate' ), 20, 2 );
		add_action( 'comment_post', array( $this, 'store_scores' ), 10, 1 );
		add_filter( 'manage_edit-comments_columns', array( $this, 'add_column' ) );
		add_action( 'manage_comments_custom_column', array( $this, 'render_column' ), 10, 2 );
	}

	/**
	 * Score a comment before WordPress decides its status.
	 *
	 * @param int|string|\WP_Error $approved    Current approval decision.
	 * @param array                $commentdata Comment data.
	 * @return int|string|\WP_Error
	 */
	public function moderate( $approved, $commentdata ) {
		// Never second-guess an explicit rejection or an error.
		if ( is_wp_error( $approved ) || 'spam' === $approved || 'trash' === $approved ) {
			return $approved;
		}

		$content = isset( $commentdata['comment_content'] ) ? trim( (string) $commentdata['comment_content'] ) : '';

		if ( '' === $content ) {
			return $approved;
		}

		$scores = $this->score( $content );

		if ( is_wp_error( $scores ) ) {
			// A moderation outage must not block legitimate comments.
			return $approved;
		}

		$this->pending_scores = $scores;

		$threshold = (float) Settings::get( 'comment_toxicity_threshold', 0.7 );
		$worst     = max( $scores['toxicity'], $scores['spam'] );

		/**
		 * Filter the moderation decision for a comment.
		 *
		 * @param int|string $approved    Current decision.
		 * @param array      $scores      Toxicity and spam scores.
		 * @param array      $commentdata Comment data.
		 */
		$approved = apply_filters( 'wpaiab_comment_moderation_decision', $approved, $scores, $commentdata );

		if ( $worst < $threshold ) {
			return $approved;
		}

		$action = Settings::get( 'comment_moderation_action', 'flag' );

		if ( 'spam' === $action ) {
			return 'spam';
		}

		if ( 'reject' === $action ) {
			return new \WP_Error(
				'wpaiab_comment_rejected',
				__( 'Your comment could not be accepted. Please rephrase it and try again.', 'wp-ai-agent-bridge' ),
				403
			);
		}

		// Default: hold for manual review.
		return 0;
	}

	/**
	 * Persist the scores once the comment has an ID.
	 *
	 * @param int $comment_id Comment ID.
	 * @return void
	 */
	public function store_scores( $comment_id ) {
		if ( ! $this->pending_scores ) {
			return;
		}

		update_comment_meta( $comment_id, '_wpaiab_toxicity', $this->pending_scores['toxicity'] );
		update_comment_meta( $comment_id, '_wpaiab_spam', $this->pending_scores['spam'] );

		if ( ! empty( $this->pending_scores['rationale'] ) ) {
			update_comment_meta( $comment_id, '_wpaiab_rationale', $this->pending_scores['rationale'] );
		}

		$this->pending_scores = null;
	}

	/**
	 * Run the toxicity and spam analyses.
	 *
	 * @param string $content Comment text.
	 * @return array|\WP_Error `array{ toxicity, spam, rationale }`.
	 */
	private function score( $content ) {
		$args = array(
			'route'           => 'moderation',
			'skip_rate_limit' => true,
			'max_tokens'      => 300,
		);

		$toxicity = Analyze_Controller::run( 'toxicity', $content, $args );

		if ( is_wp_error( $toxicity ) ) {
			return $toxicity;
		}

		$spam = Analyze_Controller::run( 'spam', $content, $args );

		if ( is_wp_error( $spam ) ) {
			return $spam;
		}

		return array(
			'toxicity'  => isset( $toxicity['score'] ) ? (float) $toxicity['score'] : 0.0,
			'spam'      => isset( $spam['score'] ) ? (float) $spam['score'] : 0.0,
			'rationale' => isset( $toxicity['rationale'] ) ? (string) $toxicity['rationale'] : '',
		);
	}

	/**
	 * Add the score column to the comments list table.
	 *
	 * @param array $columns Existing columns.
	 * @return array
	 */
	public function add_column( $columns ) {
		$columns['wpaiab_score'] = __( 'AI score', 'wp-ai-agent-bridge' );
		return $columns;
	}

	/**
	 * Render the score column.
	 *
	 * @param string $column     Column name.
	 * @param int    $comment_id Comment ID.
	 * @return void
	 */
	public function render_column( $column, $comment_id ) {
		if ( 'wpaiab_score' !== $column ) {
			return;
		}

		$toxicity = get_comment_meta( $comment_id, '_wpaiab_toxicity', true );
		$spam     = get_comment_meta( $comment_id, '_wpaiab_spam', true );

		if ( '' === $toxicity && '' === $spam ) {
			echo '<span aria-hidden="true">—</span><span class="screen-reader-text">' . esc_html__( 'Not scored', 'wp-ai-agent-bridge' ) . '</span>';
			return;
		}

		printf(
			'<span title="%1$s">%2$s %3$s<br>%4$s %5$s</span>',
			esc_attr( (string) get_comment_meta( $comment_id, '_wpaiab_rationale', true ) ),
			esc_html__( 'Toxicity:', 'wp-ai-agent-bridge' ),
			esc_html( number_format_i18n( (float) $toxicity, 2 ) ),
			esc_html__( 'Spam:', 'wp-ai-agent-bridge' ),
			esc_html( number_format_i18n( (float) $spam, 2 ) )
		);
	}
}
