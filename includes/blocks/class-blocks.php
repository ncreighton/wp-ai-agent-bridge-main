<?php
/**
 * Gutenberg blocks.
 *
 * All three blocks are dynamic and reuse the shortcode renderers, so markup
 * stays identical whichever route the author takes.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Blocks;

use WPAIAB\Frontend\Shortcodes;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Block registration.
 */
class Blocks {

	/**
	 * Hook block registration.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'init', array( $this, 'register_blocks' ) );
		add_filter( 'block_categories_all', array( $this, 'register_category' ), 10, 1 );
	}

	/**
	 * Add an "AI" block category.
	 *
	 * @param array $categories Existing categories.
	 * @return array
	 */
	public function register_category( $categories ) {
		array_unshift(
			$categories,
			array(
				'slug'  => 'wpaiab',
				'title' => __( 'AI', 'wp-ai-agent-bridge' ),
				'icon'  => null,
			)
		);

		return $categories;
	}

	/**
	 * Register the editor script and the blocks themselves.
	 *
	 * @return void
	 */
	public function register_blocks() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'wpaiab-blocks',
			WPAIAB_URL . 'assets/js/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			WPAIAB_VERSION,
			true
		);

		wp_register_style(
			'wpaiab-blocks',
			WPAIAB_URL . 'assets/css/blocks.css',
			array(),
			WPAIAB_VERSION
		);

		wp_localize_script(
			'wpaiab-blocks',
			'wpaiabBlocks',
			array(
				'embeddingsEnabled' => (bool) Settings::get( 'enable_embeddings', false ),
				'chatEnabled'       => (bool) Settings::get( 'enable_chat_widget', false ),
			)
		);

		register_block_type(
			'wp-ai-agent-bridge/summary',
			array(
				'api_version'     => 2,
				'editor_script'   => 'wpaiab-blocks',
				'style'           => 'wpaiab-blocks',
				'category'        => 'wpaiab',
				'render_callback' => array( $this, 'render_summary' ),
				'attributes'      => array(
					'task'    => array(
						'type'    => 'string',
						'default' => 'summarize',
					),
					'heading' => array(
						'type'    => 'string',
						'default' => '',
					),
					'postId'  => array(
						'type'    => 'number',
						'default' => 0,
					),
				),
			)
		);

		register_block_type(
			'wp-ai-agent-bridge/chat',
			array(
				'api_version'     => 2,
				'editor_script'   => 'wpaiab-blocks',
				'style'           => 'wpaiab-blocks',
				'category'        => 'wpaiab',
				'render_callback' => array( $this, 'render_chat' ),
				'attributes'      => array(
					'greeting'    => array(
						'type'    => 'string',
						'default' => '',
					),
					'placeholder' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);

		register_block_type(
			'wp-ai-agent-bridge/search',
			array(
				'api_version'     => 2,
				'editor_script'   => 'wpaiab-blocks',
				'style'           => 'wpaiab-blocks',
				'category'        => 'wpaiab',
				'render_callback' => array( $this, 'render_search' ),
				'attributes'      => array(
					'placeholder' => array(
						'type'    => 'string',
						'default' => '',
					),
					'limit'       => array(
						'type'    => 'number',
						'default' => 5,
					),
				),
			)
		);
	}

	/**
	 * Render the summary block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_summary( $attributes ) {
		$shortcodes = new Shortcodes();

		return $shortcodes->summary(
			array(
				'task'    => isset( $attributes['task'] ) ? $attributes['task'] : 'summarize',
				'heading' => isset( $attributes['heading'] ) ? $attributes['heading'] : '',
				'post_id' => isset( $attributes['postId'] ) ? (int) $attributes['postId'] : 0,
			)
		);
	}

	/**
	 * Render the chat block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_chat( $attributes ) {
		$shortcodes = new Shortcodes();
		$atts       = array();

		if ( ! empty( $attributes['greeting'] ) ) {
			$atts['greeting'] = $attributes['greeting'];
		}

		if ( ! empty( $attributes['placeholder'] ) ) {
			$atts['placeholder'] = $attributes['placeholder'];
		}

		return $shortcodes->chat( $atts );
	}

	/**
	 * Render the semantic search block.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render_search( $attributes ) {
		$shortcodes = new Shortcodes();
		$atts       = array( 'limit' => isset( $attributes['limit'] ) ? (int) $attributes['limit'] : 5 );

		if ( ! empty( $attributes['placeholder'] ) ) {
			$atts['placeholder'] = $attributes['placeholder'];
		}

		return $shortcodes->search( $atts );
	}
}
