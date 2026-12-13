<?php
/**
 * Prompt templates shared by the REST routes, editor tools and CLI.
 *
 * Every template is filterable so sites can tune voice and house style
 * without forking the plugin.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Prompt library.
 */
class Prompts {

	/**
	 * Content generation tasks and their system prompts.
	 *
	 * @return array Map of task slug => array{ label, system }.
	 */
	public static function tasks() {
		$tasks = array(
			'summarize'        => array(
				'label'  => __( 'Summarize', 'wp-ai-agent-bridge' ),
				'system' => 'You summarize web content. Produce a faithful, self-contained summary. Do not add facts that are not in the source. Return plain prose with no preamble.',
			),
			'outline'          => array(
				'label'  => __( 'Outline', 'wp-ai-agent-bridge' ),
				'system' => 'You produce article outlines. Return a nested Markdown list of headings and sub-points only, with no commentary.',
			),
			'rewrite'          => array(
				'label'  => __( 'Rewrite', 'wp-ai-agent-bridge' ),
				'system' => 'You rewrite text for clarity and flow while preserving the original meaning, facts and approximate length. Return only the rewritten text.',
			),
			'expand'           => array(
				'label'  => __( 'Expand', 'wp-ai-agent-bridge' ),
				'system' => 'You expand draft text into fuller prose, keeping the author\'s voice and adding no invented facts. Return only the expanded text.',
			),
			'shorten'          => array(
				'label'  => __( 'Shorten', 'wp-ai-agent-bridge' ),
				'system' => 'You tighten text, cutting redundancy while keeping every substantive point. Return only the shortened text.',
			),
			'proofread'        => array(
				'label'  => __( 'Proofread', 'wp-ai-agent-bridge' ),
				'system' => 'You correct spelling, grammar and punctuation. Change nothing else — not word choice, not structure. Return only the corrected text.',
			),
			'titles'           => array(
				'label'  => __( 'Suggest titles', 'wp-ai-agent-bridge' ),
				'system' => 'You write article titles. Return exactly five candidates as a plain numbered list, each under 60 characters, with no commentary.',
			),
			'excerpt'          => array(
				'label'  => __( 'Write excerpt', 'wp-ai-agent-bridge' ),
				'system' => 'You write article excerpts. Return a single paragraph of at most 55 words that entices a reader without clickbait. No preamble.',
			),
			'meta_description' => array(
				'label'  => __( 'Meta description', 'wp-ai-agent-bridge' ),
				'system' => 'You write SEO meta descriptions. Return one sentence of 140-155 characters that describes the page accurately and reads naturally. Output the description only.',
			),
			'keywords'         => array(
				'label'  => __( 'Extract keywords', 'wp-ai-agent-bridge' ),
				'system' => 'You extract search keywords. Return between five and ten comma-separated terms, ordered by relevance, and nothing else.',
			),
			'translate'        => array(
				'label'  => __( 'Translate', 'wp-ai-agent-bridge' ),
				'system' => 'You are a professional translator. Preserve meaning, tone, formatting and any HTML markup exactly. Return only the translation.',
			),
			'alt_text'         => array(
				'label'  => __( 'Alt text', 'wp-ai-agent-bridge' ),
				'system' => 'You write image alt text for screen reader users. Describe what is visible in at most 125 characters. Do not begin with "image of" or "picture of". Return the description only.',
			),
			'tone'             => array(
				'label'  => __( 'Adjust tone', 'wp-ai-agent-bridge' ),
				'system' => 'You adjust the tone of text as instructed while preserving all facts and structure. Return only the adjusted text.',
			),
		);

		/**
		 * Filter the available content generation tasks.
		 *
		 * @param array $tasks Map of task slug => array{ label, system }.
		 */
		return apply_filters( 'wpaiab_content_tasks', $tasks );
	}

	/**
	 * Analysis tasks and their system prompts. Each returns JSON.
	 *
	 * @return array Map of task slug => array{ label, system }.
	 */
	public static function analyses() {
		$analyses = array(
			'sentiment'   => array(
				'label'  => __( 'Sentiment', 'wp-ai-agent-bridge' ),
				'system' => 'Classify the sentiment of the text. Respond with JSON only: {"label":"positive|neutral|negative","score":0.0,"rationale":"one sentence"}. score is confidence between 0 and 1.',
			),
			'toxicity'    => array(
				'label'  => __( 'Toxicity', 'wp-ai-agent-bridge' ),
				'system' => 'Rate the text for abuse, harassment, hate and threats. Respond with JSON only: {"score":0.0,"categories":["..."],"rationale":"one sentence"}. score is 0 (benign) to 1 (severe).',
			),
			'spam'        => array(
				'label'  => __( 'Spam', 'wp-ai-agent-bridge' ),
				'system' => 'Decide whether the text is unsolicited commercial spam, link spam or a scam. Respond with JSON only: {"score":0.0,"is_spam":false,"rationale":"one sentence"}. score is 0 (legitimate) to 1 (certain spam).',
			),
			'readability' => array(
				'label'  => __( 'Readability', 'wp-ai-agent-bridge' ),
				'system' => 'Assess reading difficulty. Respond with JSON only: {"grade_level":0,"score":0.0,"issues":["..."],"suggestions":["..."]}. score is 0 (impenetrable) to 1 (very easy).',
			),
			'seo'         => array(
				'label'  => __( 'SEO review', 'wp-ai-agent-bridge' ),
				'system' => 'Review the page content for on-page SEO. Respond with JSON only: {"score":0.0,"strengths":["..."],"issues":["..."],"suggestions":["..."],"keywords":["..."]}. score is 0 to 1.',
			),
			'entities'    => array(
				'label'  => __( 'Entities', 'wp-ai-agent-bridge' ),
				'system' => 'Extract named entities. Respond with JSON only: {"people":["..."],"organizations":["..."],"places":["..."],"products":["..."],"other":["..."]}.',
			),
		);

		/**
		 * Filter the available analysis tasks.
		 *
		 * @param array $analyses Map of task slug => array{ label, system }.
		 */
		return apply_filters( 'wpaiab_analysis_tasks', $analyses );
	}

	/**
	 * Resolve the system prompt for a task, applying per-task filters.
	 *
	 * @param string $task    Task slug.
	 * @param string $type    'content' or 'analysis'.
	 * @param array  $context Extra values available to filters.
	 * @return string|\WP_Error
	 */
	public static function system_for( $task, $type = 'content', array $context = array() ) {
		$library = 'analysis' === $type ? self::analyses() : self::tasks();

		if ( ! isset( $library[ $task ] ) ) {
			return new \WP_Error(
				'wpaiab_unknown_task',
				sprintf(
					/* translators: %s: task slug. */
					__( 'Unknown task "%s".', 'wp-ai-agent-bridge' ),
					$task
				),
				array( 'status' => 400 )
			);
		}

		$system = $library[ $task ]['system'];

		if ( ! empty( $context['language'] ) ) {
			$system .= ' Write the output in ' . $context['language'] . '.';
		}

		if ( ! empty( $context['instructions'] ) ) {
			$system .= ' Additional instructions from the author: ' . $context['instructions'];
		}

		/**
		 * Filter the system prompt used for a task.
		 *
		 * @param string $system  System prompt.
		 * @param string $task    Task slug.
		 * @param string $type    'content' or 'analysis'.
		 * @param array  $context Request context.
		 */
		return (string) apply_filters( 'wpaiab_system_prompt', $system, $task, $type, $context );
	}

	/**
	 * Parse a JSON object out of a model response, tolerating code fences
	 * and surrounding prose.
	 *
	 * @param string $text Raw completion text.
	 * @return array|\WP_Error
	 */
	public static function parse_json( $text ) {
		$text = trim( (string) $text );

		// Strip ```json fences.
		$text = preg_replace( '/^```(?:json)?\s*|\s*```$/m', '', $text );

		$decoded = json_decode( $text, true );

		if ( is_array( $decoded ) ) {
			return $decoded;
		}

		// Fall back to the first balanced-looking object in the response.
		if ( preg_match( '/\{.*\}/s', $text, $matches ) ) {
			$decoded = json_decode( $matches[0], true );

			if ( is_array( $decoded ) ) {
				return $decoded;
			}
		}

		return new \WP_Error(
			'wpaiab_unparsable_analysis',
			__( 'The model did not return valid JSON. Try again, or lower the temperature.', 'wp-ai-agent-bridge' ),
			array(
				'status' => 502,
				'raw'    => substr( $text, 0, 500 ),
			)
		);
	}
}
