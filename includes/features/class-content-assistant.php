<?php
/**
 * Editor-side content assistant.
 *
 * Adds a block editor sidebar panel and a classic editor meta box that call
 * the /content endpoint against the post being edited.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Features;

use WPAIAB\Permissions;
use WPAIAB\Prompts;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Content assistant integration.
 */
class Content_Assistant {

	/**
	 * Hook the feature.
	 *
	 * @return void
	 */
	public function register() {
		add_filter( 'wpaiab_content_tasks', array( $this, 'filter_tasks' ) );

		if ( ! Settings::get( 'enable_content_assistant', true ) ) {
			return;
		}

		add_action( 'enqueue_block_editor_assets', array( $this, 'enqueue_editor_assets' ) );
		add_action( 'add_meta_boxes', array( $this, 'add_meta_box' ) );
		add_action( 'init', array( $this, 'register_meta' ) );
	}

	/**
	 * Remove tasks whose feature has been switched off.
	 *
	 * @param array $tasks Task library.
	 * @return array
	 */
	public function filter_tasks( $tasks ) {
		if ( ! Settings::get( 'enable_translation', true ) ) {
			unset( $tasks['translate'] );
		}

		if ( ! Settings::get( 'enable_seo', true ) ) {
			unset( $tasks['meta_description'], $tasks['keywords'] );
		}

		if ( ! Settings::get( 'enable_alt_text', true ) ) {
			unset( $tasks['alt_text'] );
		}

		return $tasks;
	}

	/**
	 * Register post meta so the block editor can read and write it.
	 *
	 * @return void
	 */
	public function register_meta() {
		$auth = static function () {
			return current_user_can( 'edit_posts' );
		};

		foreach ( array( '_wpaiab_meta_description', '_wpaiab_keywords' ) as $key ) {
			register_post_meta(
				'',
				$key,
				array(
					'show_in_rest'      => true,
					'single'            => true,
					'type'              => 'string',
					'sanitize_callback' => 'sanitize_text_field',
					'auth_callback'     => $auth,
				)
			);
		}
	}

	/**
	 * Enqueue the block editor sidebar plugin.
	 *
	 * @return void
	 */
	public function enqueue_editor_assets() {
		if ( ! Permissions::can_use( 'content_assistant' ) ) {
			return;
		}

		wp_enqueue_script(
			'wpaiab-editor',
			WPAIAB_URL . 'assets/js/editor.js',
			array( 'wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'wp-api-fetch', 'wp-notices', 'wp-blocks' ),
			WPAIAB_VERSION,
			true
		);

		wp_enqueue_style(
			'wpaiab-editor',
			WPAIAB_URL . 'assets/css/editor.css',
			array(),
			WPAIAB_VERSION
		);

		wp_localize_script( 'wpaiab-editor', 'wpaiabEditor', $this->script_data() );
	}

	/**
	 * Data shared with the editor scripts.
	 *
	 * @return array
	 */
	private function script_data() {
		$tasks = array();

		foreach ( Prompts::tasks() as $slug => $task ) {
			$tasks[] = array(
				'slug'  => $slug,
				'label' => $task['label'],
			);
		}

		return array(
			'restUrl'   => esc_url_raw( rest_url( WPAIAB_REST_NAMESPACE ) ),
			'nonce'     => wp_create_nonce( 'wp_rest' ),
			'tasks'     => $tasks,
			'languages' => self::languages(),
			'seo'       => (bool) Settings::get( 'enable_seo', true ),
		);
	}

	/**
	 * Target languages offered by the translation helper.
	 *
	 * @return string[]
	 */
	public static function languages() {
		/**
		 * Filter the translation target languages.
		 *
		 * @param string[] $languages Language names sent verbatim to the model.
		 */
		return apply_filters(
			'wpaiab_translation_languages',
			array(
				'Arabic',
				'Chinese (Simplified)',
				'Dutch',
				'English',
				'French',
				'German',
				'Hindi',
				'Italian',
				'Japanese',
				'Korean',
				'Polish',
				'Portuguese (Brazil)',
				'Russian',
				'Spanish',
				'Swedish',
				'Turkish',
			)
		);
	}

	/**
	 * Add the classic editor meta box.
	 *
	 * @return void
	 */
	public function add_meta_box() {
		if ( ! Permissions::can_use( 'content_assistant' ) ) {
			return;
		}

		$screens = get_post_types( array( 'show_ui' => true ) );

		foreach ( $screens as $screen ) {
			// The block editor gets the sidebar plugin instead.
			if ( use_block_editor_for_post_type( $screen ) ) {
				continue;
			}

			add_meta_box(
				'wpaiab-assistant',
				__( 'AI Assistant', 'wp-ai-agent-bridge' ),
				array( $this, 'render_meta_box' ),
				$screen,
				'side',
				'default'
			);
		}
	}

	/**
	 * Render the classic editor meta box.
	 *
	 * @param \WP_Post $post Current post.
	 * @return void
	 */
	public function render_meta_box( $post ) {
		wp_enqueue_script(
			'wpaiab-classic',
			WPAIAB_URL . 'assets/js/classic-editor.js',
			array( 'wp-api-fetch' ),
			WPAIAB_VERSION,
			true
		);

		wp_enqueue_style(
			'wpaiab-admin',
			WPAIAB_URL . 'assets/css/admin.css',
			array(),
			WPAIAB_VERSION
		);

		wp_localize_script( 'wpaiab-classic', 'wpaiabEditor', $this->script_data() );

		?>
		<div class="wpaiab-metabox" data-post-id="<?php echo esc_attr( $post->ID ); ?>">
			<p>
				<label for="wpaiab-task"><?php esc_html_e( 'Task', 'wp-ai-agent-bridge' ); ?></label>
				<select id="wpaiab-task" class="widefat">
					<?php foreach ( Prompts::tasks() as $slug => $task ) : ?>
						<option value="<?php echo esc_attr( $slug ); ?>"><?php echo esc_html( $task['label'] ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p class="wpaiab-language-row" hidden>
				<label for="wpaiab-language"><?php esc_html_e( 'Language', 'wp-ai-agent-bridge' ); ?></label>
				<select id="wpaiab-language" class="widefat">
					<?php foreach ( self::languages() as $language ) : ?>
						<option value="<?php echo esc_attr( $language ); ?>"><?php echo esc_html( $language ); ?></option>
					<?php endforeach; ?>
				</select>
			</p>
			<p>
				<button type="button" class="button button-primary" id="wpaiab-run">
					<?php esc_html_e( 'Generate', 'wp-ai-agent-bridge' ); ?>
				</button>
				<span class="spinner" id="wpaiab-spinner" style="float:none;"></span>
			</p>
			<div id="wpaiab-output" class="wpaiab-output" hidden>
				<textarea rows="8" class="widefat" readonly></textarea>
				<p>
					<button type="button" class="button" id="wpaiab-copy"><?php esc_html_e( 'Copy', 'wp-ai-agent-bridge' ); ?></button>
				</p>
			</div>
			<p class="description" id="wpaiab-error" hidden></p>
		</div>
		<?php
	}
}
