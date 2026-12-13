<?php
/**
 * SEO helper: stores an AI-generated meta description and keywords, and
 * outputs them when no dedicated SEO plugin is already doing so.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Features;

use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * SEO integration.
 */
class SEO {

	/**
	 * Hook the feature.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! Settings::get( 'enable_seo', true ) ) {
			return;
		}

		add_action( 'wp_head', array( $this, 'output_meta' ), 1 );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'save_post', array( $this, 'save_meta_box' ), 10, 2 );
	}

	/**
	 * Print the meta description on singular views.
	 *
	 * Skipped when Yoast, Rank Math, SEOPress or All in One SEO is active, so
	 * the page never ends up with two competing descriptions.
	 *
	 * @return void
	 */
	public function output_meta() {
		if ( ! is_singular() || $this->other_seo_plugin_active() ) {
			return;
		}

		$post_id     = get_queried_object_id();
		$description = get_post_meta( $post_id, '_wpaiab_meta_description', true );

		/**
		 * Filter the meta description before it is printed.
		 *
		 * @param string $description Stored description.
		 * @param int    $post_id     Post ID.
		 */
		$description = apply_filters( 'wpaiab_meta_description', $description, $post_id );

		if ( ! $description ) {
			return;
		}

		printf(
			'<meta name="description" content="%s" />' . "\n",
			esc_attr( wp_strip_all_tags( $description ) )
		);
	}

	/**
	 * Whether another SEO plugin owns the description tag.
	 *
	 * @return bool
	 */
	private function other_seo_plugin_active() {
		$active = defined( 'WPSEO_VERSION' )
			|| defined( 'RANK_MATH_VERSION' )
			|| defined( 'SEOPRESS_VERSION' )
			|| defined( 'AIOSEO_VERSION' );

		/**
		 * Filter whether the plugin should suppress its own meta description.
		 *
		 * @param bool $active True when another SEO plugin was detected.
		 */
		return (bool) apply_filters( 'wpaiab_defer_to_seo_plugin', $active );
	}

	/**
	 * Add the SEO meta box.
	 *
	 * @return void
	 */
	public function add_meta_box() {
		foreach ( get_post_types( array( 'public' => true ) ) as $post_type ) {
			add_meta_box(
				'wpaiab-seo',
				__( 'AI SEO', 'wp-ai-agent-bridge' ),
				array( $this, 'render_meta_box' ),
				$post_type,
				'normal',
				'default'
			);
		}
	}

	/**
	 * Render the SEO meta box.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_nonce_field( 'wpaiab_seo_meta', 'wpaiab_seo_nonce' );

		$description = (string) get_post_meta( $post->ID, '_wpaiab_meta_description', true );
		$keywords    = (string) get_post_meta( $post->ID, '_wpaiab_keywords', true );

		?>
		<p>
			<label for="wpaiab_meta_description"><strong><?php esc_html_e( 'Meta description', 'wp-ai-agent-bridge' ); ?></strong></label>
			<textarea id="wpaiab_meta_description" name="wpaiab_meta_description" rows="3" class="widefat" maxlength="320"><?php echo esc_textarea( $description ); ?></textarea>
			<span class="description"><?php esc_html_e( 'Aim for 140–155 characters. Generate one from the AI Assistant panel.', 'wp-ai-agent-bridge' ); ?></span>
		</p>
		<p>
			<label for="wpaiab_keywords"><strong><?php esc_html_e( 'Focus keywords', 'wp-ai-agent-bridge' ); ?></strong></label>
			<input type="text" id="wpaiab_keywords" name="wpaiab_keywords" class="widefat" value="<?php echo esc_attr( $keywords ); ?>" />
			<span class="description"><?php esc_html_e( 'Comma-separated.', 'wp-ai-agent-bridge' ); ?></span>
		</p>
		<?php
	}

	/**
	 * Save the SEO meta box.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @return void
	 */
	public function save_meta_box( $post_id, $post ) {
		unset( $post );

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( ! isset( $_POST['wpaiab_seo_nonce'] ) ) {
			return;
		}

		if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['wpaiab_seo_nonce'] ) ), 'wpaiab_seo_meta' ) ) {
			return;
		}

		if ( ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		if ( isset( $_POST['wpaiab_meta_description'] ) ) {
			update_post_meta(
				$post_id,
				'_wpaiab_meta_description',
				sanitize_text_field( wp_unslash( $_POST['wpaiab_meta_description'] ) )
			);
		}

		if ( isset( $_POST['wpaiab_keywords'] ) ) {
			update_post_meta(
				$post_id,
				'_wpaiab_keywords',
				sanitize_text_field( wp_unslash( $_POST['wpaiab_keywords'] ) )
			);
		}
	}
}
