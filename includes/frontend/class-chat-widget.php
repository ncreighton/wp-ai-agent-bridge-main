<?php
/**
 * Floating front-end chat widget.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Frontend;

use WPAIAB\Permissions;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Chat widget rendering and asset loading.
 */
class Chat_Widget {

	/**
	 * Hook the widget.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'maybe_enqueue' ) );
		add_action( 'wp_footer', array( $this, 'render_floating' ) );
	}

	/**
	 * Enqueue assets when the floating widget is switched on.
	 *
	 * @return void
	 */
	public static function maybe_enqueue() {
		if ( ! Settings::get( 'enable_chat_widget', false ) ) {
			return;
		}

		self::enqueue_assets();
	}

	/**
	 * Register and enqueue the SDK, widget script and styles.
	 *
	 * Safe to call more than once.
	 *
	 * @return void
	 */
	public static function enqueue_assets() {
		if ( wp_script_is( 'wpaiab-widget', 'enqueued' ) ) {
			return;
		}

		wp_enqueue_script(
			'wpaiab-sdk',
			WPAIAB_URL . 'assets/js/sdk.js',
			array(),
			WPAIAB_VERSION,
			true
		);

		wp_enqueue_script(
			'wpaiab-widget',
			WPAIAB_URL . 'assets/js/chat-widget.js',
			array( 'wpaiab-sdk' ),
			WPAIAB_VERSION,
			true
		);

		wp_enqueue_style(
			'wpaiab-widget',
			WPAIAB_URL . 'assets/css/chat-widget.css',
			array(),
			WPAIAB_VERSION
		);

		wp_localize_script(
			'wpaiab-sdk',
			'wpaiabConfig',
			array(
				'restUrl' => esc_url_raw( rest_url( WPAIAB_REST_NAMESPACE ) ),
				// A logged-out visitor gets a nonce too; the REST cookie check
				// tolerates it and permissions are still enforced server side.
				'nonce'   => wp_create_nonce( 'wp_rest' ),
				'i18n'    => array(
					'send'      => __( 'Send', 'wp-ai-agent-bridge' ),
					'thinking'  => __( 'Thinking…', 'wp-ai-agent-bridge' ),
					'error'     => __( 'Something went wrong. Please try again.', 'wp-ai-agent-bridge' ),
					'you'       => __( 'You', 'wp-ai-agent-bridge' ),
					'assistant' => __( 'Assistant', 'wp-ai-agent-bridge' ),
					'noResults' => __( 'No matching content found.', 'wp-ai-agent-bridge' ),
				),
			)
		);
	}

	/**
	 * Render the floating launcher in the footer.
	 *
	 * @return void
	 */
	public function render_floating() {
		if ( ! Settings::get( 'enable_chat_widget', false ) || ! Permissions::can_use_public_chat() ) {
			return;
		}

		self::render(
			array(
				'inline'   => false,
				'greeting' => Settings::get( 'chat_widget_greeting', '' ),
				'context'  => is_singular() ? (int) get_the_ID() : 0,
			)
		);
	}

	/**
	 * Output the widget markup.
	 *
	 * @param array $args {
	 *     @type bool   $inline      Render inline rather than as a launcher.
	 *     @type string $greeting    Opening assistant message.
	 *     @type string $placeholder Input placeholder.
	 *     @type int    $context     Post ID used as context.
	 *     @type string $class       Extra CSS class.
	 * }
	 * @return void
	 */
	public static function render( array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'inline'      => false,
				'greeting'    => '',
				'placeholder' => __( 'Ask a question…', 'wp-ai-agent-bridge' ),
				'context'     => 0,
				'class'       => '',
			)
		);

		$classes  = 'wpaiab-chat';
		$classes .= $args['inline'] ? ' wpaiab-chat--inline' : ' wpaiab-chat--floating';

		if ( $args['class'] ) {
			$classes .= ' ' . $args['class'];
		}

		$id = 'wpaiab-chat-' . wp_unique_id();

		?>
		<div
			class="<?php echo esc_attr( $classes ); ?>"
			id="<?php echo esc_attr( $id ); ?>"
			data-context="<?php echo esc_attr( (int) $args['context'] ); ?>"
			<?php echo $args['inline'] ? '' : 'hidden'; ?>
		>
			<?php if ( ! $args['inline'] ) : ?>
				<div class="wpaiab-chat__header">
					<span class="wpaiab-chat__title"><?php esc_html_e( 'Ask AI', 'wp-ai-agent-bridge' ); ?></span>
					<button type="button" class="wpaiab-chat__close" aria-label="<?php esc_attr_e( 'Close chat', 'wp-ai-agent-bridge' ); ?>">&times;</button>
				</div>
			<?php endif; ?>

			<div class="wpaiab-chat__log" role="log" aria-live="polite">
				<?php if ( $args['greeting'] ) : ?>
					<div class="wpaiab-chat__message wpaiab-chat__message--assistant">
						<?php echo esc_html( $args['greeting'] ); ?>
					</div>
				<?php endif; ?>
			</div>

			<form class="wpaiab-chat__form">
				<label class="screen-reader-text" for="<?php echo esc_attr( $id ); ?>-input">
					<?php esc_html_e( 'Your message', 'wp-ai-agent-bridge' ); ?>
				</label>
				<input
					type="text"
					id="<?php echo esc_attr( $id ); ?>-input"
					class="wpaiab-chat__input"
					placeholder="<?php echo esc_attr( $args['placeholder'] ); ?>"
					autocomplete="off"
				/>
				<button type="submit" class="wpaiab-chat__send"><?php esc_html_e( 'Send', 'wp-ai-agent-bridge' ); ?></button>
			</form>
		</div>

		<?php if ( ! $args['inline'] ) : ?>
			<button
				type="button"
				class="wpaiab-chat-launcher"
				aria-expanded="false"
				aria-controls="<?php echo esc_attr( $id ); ?>"
			>
				<?php esc_html_e( 'Ask AI', 'wp-ai-agent-bridge' ); ?>
			</button>
		<?php endif; ?>
		<?php
	}
}
