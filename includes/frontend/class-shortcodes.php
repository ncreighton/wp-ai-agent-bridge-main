<?php
/**
 * Front-end shortcodes.
 *
 * Generated output is cached in a transient keyed by the post's modified
 * date, so a published page never triggers a paid API call per view.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Frontend;

use WPAIAB\Client;
use WPAIAB\Permissions;
use WPAIAB\Prompts;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Shortcode registration.
 */
class Shortcodes {

	/**
	 * How long generated output is cached.
	 */
	const CACHE_TTL = WEEK_IN_SECONDS;

	/**
	 * Register the shortcodes.
	 *
	 * @return void
	 */
	public function register() {
		add_shortcode( 'ai_bridge_summary', array( $this, 'summary' ) );
		add_shortcode( 'ai_bridge_chat', array( $this, 'chat' ) );
		add_shortcode( 'ai_bridge_search', array( $this, 'search' ) );
	}

	/**
	 * `[ai_bridge_summary post_id="12" task="summarize" heading="Key points"]`
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function summary( $atts ) {
		$atts = shortcode_atts(
			array(
				'post_id' => 0,
				'task'    => 'summarize',
				'heading' => '',
				'class'   => '',
			),
			$atts,
			'ai_bridge_summary'
		);

		$post_id = (int) $atts['post_id'];

		if ( ! $post_id ) {
			$post_id = get_the_ID();
		}

		$post = $post_id ? get_post( $post_id ) : null;

		if ( ! $post || 'publish' !== $post->post_status ) {
			return '';
		}

		$tasks = Prompts::tasks();
		$task  = isset( $tasks[ $atts['task'] ] ) ? $atts['task'] : 'summarize';

		$cache_key = 'wpaiab_sc_' . md5( $task . '|' . $post_id . '|' . $post->post_modified_gmt );
		$cached    = get_transient( $cache_key );

		if ( false === $cached ) {
			$system = Prompts::system_for( $task );

			if ( is_wp_error( $system ) ) {
				return '';
			}

			$result = Client::complete(
				wp_strip_all_tags( $post->post_title . "\n\n" . $post->post_content ),
				array(
					'system'          => $system,
					'route'           => 'shortcode:' . $task,
					'skip_rate_limit' => true,
				)
			);

			if ( is_wp_error( $result ) ) {
				// Fail quietly on the front end; the log records the reason.
				return '';
			}

			$cached = $result;
			set_transient( $cache_key, $cached, self::CACHE_TTL );
		}

		$classes = trim( 'wpaiab-summary ' . sanitize_html_class( $atts['class'] ) );

		$html = '<div class="' . esc_attr( $classes ) . '">';

		if ( $atts['heading'] ) {
			$html .= '<h2 class="wpaiab-summary__heading">' . esc_html( $atts['heading'] ) . '</h2>';
		}

		$html .= wpautop( esc_html( $cached ) );
		$html .= '</div>';

		return $html;
	}

	/**
	 * `[ai_bridge_chat greeting="Hi!" placeholder="Ask a question"]`
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function chat( $atts ) {
		$atts = shortcode_atts(
			array(
				'greeting'    => Settings::get( 'chat_widget_greeting', '' ),
				'placeholder' => __( 'Ask a question…', 'wp-ai-agent-bridge' ),
				'context'     => 0,
				'class'       => '',
			),
			$atts,
			'ai_bridge_chat'
		);

		if ( ! Permissions::can_use_public_chat() ) {
			return '';
		}

		Chat_Widget::enqueue_assets();

		$context = (int) $atts['context'];

		if ( ! $context && is_singular() ) {
			$context = (int) get_the_ID();
		}

		ob_start();
		Chat_Widget::render(
			array(
				'inline'      => true,
				'greeting'    => $atts['greeting'],
				'placeholder' => $atts['placeholder'],
				'context'     => $context,
				'class'       => sanitize_html_class( $atts['class'] ),
			)
		);

		return (string) ob_get_clean();
	}

	/**
	 * `[ai_bridge_search placeholder="Search" limit="5"]`
	 *
	 * @param array $atts Shortcode attributes.
	 * @return string
	 */
	public function search( $atts ) {
		$atts = shortcode_atts(
			array(
				'placeholder' => __( 'Search this site…', 'wp-ai-agent-bridge' ),
				'limit'       => 5,
				'class'       => '',
			),
			$atts,
			'ai_bridge_search'
		);

		if ( ! Settings::get( 'enable_embeddings', false ) ) {
			return '';
		}

		Chat_Widget::enqueue_assets();

		$classes = trim( 'wpaiab-search ' . sanitize_html_class( $atts['class'] ) );

		ob_start();
		?>
		<div class="<?php echo esc_attr( $classes ); ?>" data-limit="<?php echo esc_attr( (int) $atts['limit'] ); ?>">
			<form class="wpaiab-search__form" role="search">
				<label class="screen-reader-text" for="wpaiab-search-input"><?php esc_html_e( 'Search', 'wp-ai-agent-bridge' ); ?></label>
				<input type="search" id="wpaiab-search-input" class="wpaiab-search__input" placeholder="<?php echo esc_attr( $atts['placeholder'] ); ?>" />
				<button type="submit" class="wpaiab-search__submit"><?php esc_html_e( 'Search', 'wp-ai-agent-bridge' ); ?></button>
			</form>
			<div class="wpaiab-search__results" role="region" aria-live="polite"></div>
		</div>
		<?php

		return (string) ob_get_clean();
	}
}
