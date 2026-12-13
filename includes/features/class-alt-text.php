<?php
/**
 * Generates alt text for image attachments using a vision-capable model.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Features;

use WPAIAB\Client;
use WPAIAB\Permissions;
use WPAIAB\Prompts;
use WPAIAB\Providers\Provider_Registry;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Alt text generation.
 */
class Alt_Text {

	/**
	 * Largest image, in bytes, that will be sent to a provider.
	 */
	const MAX_BYTES = 4194304;

	/**
	 * Hook the feature.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! Settings::get( 'enable_alt_text', true ) ) {
			return;
		}

		add_action( 'wp_ajax_wpaiab_generate_alt_text', array( $this, 'ajax_generate' ) );
		add_filter( 'attachment_fields_to_edit', array( $this, 'add_button' ), 10, 2 );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue' ) );
	}

	/**
	 * Enqueue the media library script.
	 *
	 * @param string $hook Current admin page.
	 * @return void
	 */
	public function enqueue( $hook ) {
		if ( ! in_array( $hook, array( 'upload.php', 'post.php', 'post-new.php' ), true ) ) {
			return;
		}

		if ( ! Permissions::can_use( 'alt_text' ) ) {
			return;
		}

		wp_enqueue_script(
			'wpaiab-alt-text',
			WPAIAB_URL . 'assets/js/alt-text.js',
			array(),
			WPAIAB_VERSION,
			true
		);

		wp_enqueue_style(
			'wpaiab-admin',
			WPAIAB_URL . 'assets/css/admin.css',
			array(),
			WPAIAB_VERSION
		);

		wp_localize_script(
			'wpaiab-alt-text',
			'wpaiabAltText',
			array(
				'ajaxUrl'    => admin_url( 'admin-ajax.php' ),
				'nonce'      => wp_create_nonce( 'wpaiab_alt_text' ),
				'buttonText' => __( 'Generate with AI', 'wp-ai-agent-bridge' ),
				'working'    => __( 'Generating…', 'wp-ai-agent-bridge' ),
			)
		);
	}

	/**
	 * Add the generate button to the attachment details panel.
	 *
	 * @param array    $fields     Attachment fields.
	 * @param \WP_Post $attachment Attachment post.
	 * @return array
	 */
	public function add_button( $fields, $attachment ) {
		if ( ! Permissions::can_use( 'alt_text' ) || ! wp_attachment_is_image( $attachment->ID ) ) {
			return $fields;
		}

		$fields['wpaiab_alt_text'] = array(
			'label' => __( 'AI alt text', 'wp-ai-agent-bridge' ),
			'input' => 'html',
			'html'  => sprintf(
				'<button type="button" class="button wpaiab-generate-alt" data-attachment="%1$d">%2$s</button> <span class="wpaiab-alt-status" role="status"></span>',
				(int) $attachment->ID,
				esc_html__( 'Generate with AI', 'wp-ai-agent-bridge' )
			),
		);

		return $fields;
	}

	/**
	 * AJAX handler.
	 *
	 * @return void
	 */
	public function ajax_generate() {
		check_ajax_referer( 'wpaiab_alt_text', 'nonce' );

		$attachment_id = isset( $_POST['attachment_id'] ) ? (int) $_POST['attachment_id'] : 0;

		if ( ! $attachment_id || ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to edit this attachment.', 'wp-ai-agent-bridge' ) ), 403 );
		}

		$alt = self::generate( $attachment_id );

		if ( is_wp_error( $alt ) ) {
			wp_send_json_error( array( 'message' => $alt->get_error_message() ), 400 );
		}

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );

		wp_send_json_success( array( 'alt' => $alt ) );
	}

	/**
	 * Generate alt text for an attachment.
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $args          Generation arguments.
	 * @return string|\WP_Error
	 */
	public static function generate( $attachment_id, array $args = array() ) {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return new \WP_Error(
				'wpaiab_not_an_image',
				__( 'That attachment is not an image.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$provider = Provider_Registry::get( isset( $args['provider'] ) ? $args['provider'] : '' );

		if ( is_wp_error( $provider ) ) {
			return $provider;
		}

		// supports_vision() lives on the base class, not the interface, so a
		// third-party provider may not implement it.
		if ( ! method_exists( $provider, 'supports_vision' ) || ! $provider->supports_vision() ) {
			return new \WP_Error(
				'wpaiab_no_vision',
				sprintf(
					/* translators: %s: provider label. */
					__( '%s cannot read images. Switch to a vision-capable provider to generate alt text.', 'wp-ai-agent-bridge' ),
					$provider->get_label()
				),
				array( 'status' => 400 )
			);
		}

		$image = self::read_image( $attachment_id );

		if ( is_wp_error( $image ) ) {
			return $image;
		}

		$system = Prompts::system_for( 'alt_text' );

		if ( is_wp_error( $system ) ) {
			return $system;
		}

		$caption = get_the_title( $attachment_id );
		$hint    = $caption ? sprintf( 'The file is titled "%s"; use it only if it genuinely describes the image.', $caption ) : '';

		$result = Client::chat(
			array(
				array(
					'role'    => 'user',
					'content' => array(
						array(
							'type'       => 'image',
							'media_type' => $image['media_type'],
							'data'       => $image['data'],
						),
						array(
							'type' => 'text',
							'text' => trim( 'Write alt text for this image. ' . $hint ),
						),
					),
				),
			),
			array_merge(
				array(
					'system'     => $system,
					'max_tokens' => 150,
					'route'      => 'alt_text',
				),
				$args
			)
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		$alt = sanitize_text_field( trim( $result['content'], " \t\n\r\0\x0B\"'" ) );

		/**
		 * Filter generated alt text before it is saved.
		 *
		 * @param string $alt           Generated alt text.
		 * @param int    $attachment_id Attachment ID.
		 */
		return apply_filters( 'wpaiab_generated_alt_text', $alt, $attachment_id );
	}

	/**
	 * Read an attachment from disk as base64, preferring a smaller size.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return array|\WP_Error `array{ media_type, data }`.
	 */
	private static function read_image( $attachment_id ) {
		// Prefer a resized copy so a 12 MB original is never uploaded.
		$source = image_get_intermediate_size( $attachment_id, 'large' );
		$path   = '';

		if ( $source && ! empty( $source['path'] ) ) {
			$uploads = wp_get_upload_dir();
			$path    = trailingslashit( $uploads['basedir'] ) . $source['path'];
		}

		if ( ! $path || ! file_exists( $path ) ) {
			$path = get_attached_file( $attachment_id );
		}

		if ( ! $path || ! file_exists( $path ) ) {
			return new \WP_Error(
				'wpaiab_missing_file',
				__( 'The image file could not be found on disk.', 'wp-ai-agent-bridge' ),
				array( 'status' => 404 )
			);
		}

		if ( filesize( $path ) > self::MAX_BYTES ) {
			return new \WP_Error(
				'wpaiab_image_too_large',
				__( 'The image is too large to send to the AI provider.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$media_type = get_post_mime_type( $attachment_id );

		if ( ! in_array( $media_type, array( 'image/jpeg', 'image/png', 'image/gif', 'image/webp' ), true ) ) {
			return new \WP_Error(
				'wpaiab_unsupported_image',
				__( 'Only JPEG, PNG, GIF and WebP images are supported.', 'wp-ai-agent-bridge' ),
				array( 'status' => 400 )
			);
		}

		$contents = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		if ( false === $contents ) {
			return new \WP_Error(
				'wpaiab_unreadable_file',
				__( 'The image file could not be read.', 'wp-ai-agent-bridge' ),
				array( 'status' => 500 )
			);
		}

		return array(
			'media_type' => $media_type,
			'data'       => base64_encode( $contents ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		);
	}
}
