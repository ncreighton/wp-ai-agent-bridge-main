<?php
/**
 * Settings screen, built on the WordPress Settings API.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Admin;

use WPAIAB\Encryption;
use WPAIAB\Providers\Anthropic_Provider;
use WPAIAB\Providers\Provider_Registry;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders and saves the plugin settings.
 */
class Settings_Page {

	/**
	 * Option group name.
	 */
	const GROUP = 'wpaiab_settings_group';

	/**
	 * Hook the screen.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_init', array( $this, 'register_settings' ) );
	}

	/**
	 * Register the option, sections and fields.
	 *
	 * @return void
	 */
	public function register_settings() {
		register_setting(
			self::GROUP,
			WPAIAB_OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Settings::defaults(),
			)
		);

		$this->add_section( 'providers', __( 'AI providers', 'wp-ai-agent-bridge' ), __( 'Credentials are encrypted before they are written to the database.', 'wp-ai-agent-bridge' ) );
		$this->add_section( 'generation', __( 'Generation defaults', 'wp-ai-agent-bridge' ), '' );
		$this->add_section( 'access', __( 'Access and rate limits', 'wp-ai-agent-bridge' ), '' );
		$this->add_section( 'features', __( 'Features', 'wp-ai-agent-bridge' ), '' );
		$this->add_section( 'privacy', __( 'Logging and privacy', 'wp-ai-agent-bridge' ), '' );

		$this->add_field(
			'default_provider',
			__( 'Default provider', 'wp-ai-agent-bridge' ),
			'providers',
			'select',
			array( 'choices' => Provider_Registry::choices() )
		);

		$this->add_field(
			'fallback_provider',
			__( 'Fallback provider', 'wp-ai-agent-bridge' ),
			'providers',
			'select',
			array(
				'choices'     => array( '' => __( '— none —', 'wp-ai-agent-bridge' ) ) + Provider_Registry::choices(),
				'description' => __( 'Used only when the default provider fails to respond.', 'wp-ai-agent-bridge' ),
			)
		);

		$this->add_field( 'anthropic_api_key', __( 'Anthropic API key', 'wp-ai-agent-bridge' ), 'providers', 'secret' );
		$this->add_field(
			'anthropic_model',
			__( 'Claude model', 'wp-ai-agent-bridge' ),
			'providers',
			'select',
			array( 'choices' => Anthropic_Provider::models() )
		);

		$this->add_field( 'openai_api_key', __( 'OpenAI API key', 'wp-ai-agent-bridge' ), 'providers', 'secret' );
		$this->add_field( 'openai_model', __( 'OpenAI model', 'wp-ai-agent-bridge' ), 'providers', 'text' );
		$this->add_field( 'openai_embedding_model', __( 'OpenAI embedding model', 'wp-ai-agent-bridge' ), 'providers', 'text' );

		$this->add_field(
			'local_base_url',
			__( 'Local endpoint URL', 'wp-ai-agent-bridge' ),
			'providers',
			'url',
			array( 'description' => __( 'Any OpenAI-compatible endpoint, e.g. http://localhost:11434/v1', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field( 'local_api_key', __( 'Local endpoint key', 'wp-ai-agent-bridge' ), 'providers', 'secret' );
		$this->add_field( 'local_model', __( 'Local model', 'wp-ai-agent-bridge' ), 'providers', 'text' );

		$this->add_field(
			'system_prompt',
			__( 'Global system prompt', 'wp-ai-agent-bridge' ),
			'generation',
			'textarea',
			array( 'description' => __( 'Prepended to every request. Use it to describe your site, audience and house style.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field(
			'max_tokens',
			__( 'Max response tokens', 'wp-ai-agent-bridge' ),
			'generation',
			'number',
			array(
				'min' => 1,
				'max' => 32000,
			)
		);
		$this->add_field(
			'temperature',
			__( 'Temperature', 'wp-ai-agent-bridge' ),
			'generation',
			'number',
			array(
				'min'  => 0,
				'max'  => 2,
				'step' => '0.1',
			)
		);
		$this->add_field(
			'request_timeout',
			__( 'Request timeout (seconds)', 'wp-ai-agent-bridge' ),
			'generation',
			'number',
			array(
				'min' => 5,
				'max' => 300,
			)
		);

		$this->add_field(
			'required_capability',
			__( 'Required capability', 'wp-ai-agent-bridge' ),
			'access',
			'text',
			array( 'description' => __( 'WordPress capability a user needs to invoke AI features. Default: edit_posts.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field(
			'allow_public_chat',
			__( 'Allow public chat', 'wp-ai-agent-bridge' ),
			'access',
			'checkbox',
			array( 'description' => __( 'Lets logged-out visitors use the chat endpoint. This exposes billable API calls to anonymous traffic — keep rate limiting enabled.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field( 'rate_limit_enabled', __( 'Enable rate limiting', 'wp-ai-agent-bridge' ), 'access', 'checkbox' );
		$this->add_field( 'rate_limit_requests', __( 'Requests per window', 'wp-ai-agent-bridge' ), 'access', 'number', array( 'min' => 0 ) );
		$this->add_field( 'rate_limit_window', __( 'Window (seconds)', 'wp-ai-agent-bridge' ), 'access', 'number', array( 'min' => 1 ) );
		$this->add_field(
			'daily_token_quota',
			__( 'Daily token quota per user', 'wp-ai-agent-bridge' ),
			'access',
			'number',
			array(
				'min'         => 0,
				'description' => __( '0 disables the quota. Requires log anonymisation to be off, since quotas are counted per user.', 'wp-ai-agent-bridge' ),
			)
		);

		$this->add_field( 'enable_content_assistant', __( 'Editor content assistant', 'wp-ai-agent-bridge' ), 'features', 'checkbox' );
		$this->add_field( 'enable_seo', __( 'SEO helper', 'wp-ai-agent-bridge' ), 'features', 'checkbox' );
		$this->add_field( 'enable_alt_text', __( 'Image alt text', 'wp-ai-agent-bridge' ), 'features', 'checkbox' );
		$this->add_field( 'enable_translation', __( 'Translation helper', 'wp-ai-agent-bridge' ), 'features', 'checkbox' );
		$this->add_field(
			'enable_embeddings',
			__( 'Embeddings and semantic search', 'wp-ai-agent-bridge' ),
			'features',
			'checkbox',
			array( 'description' => __( 'Indexes published posts in the background. Requires a provider that supports embeddings.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field( 'enable_chat_widget', __( 'Front-end chat widget', 'wp-ai-agent-bridge' ), 'features', 'checkbox' );
		$this->add_field( 'chat_widget_greeting', __( 'Chat greeting', 'wp-ai-agent-bridge' ), 'features', 'text' );
		$this->add_field(
			'enable_comment_moderation',
			__( 'AI comment moderation', 'wp-ai-agent-bridge' ),
			'features',
			'checkbox',
			array( 'description' => __( 'Scores every incoming comment. This costs an API call per comment.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field(
			'comment_moderation_action',
			__( 'Moderation action', 'wp-ai-agent-bridge' ),
			'features',
			'select',
			array(
				'choices' => array(
					'flag'   => __( 'Hold for review', 'wp-ai-agent-bridge' ),
					'spam'   => __( 'Mark as spam', 'wp-ai-agent-bridge' ),
					'reject' => __( 'Reject outright', 'wp-ai-agent-bridge' ),
				),
			)
		);
		$this->add_field(
			'comment_toxicity_threshold',
			__( 'Moderation threshold', 'wp-ai-agent-bridge' ),
			'features',
			'number',
			array(
				'min'         => 0,
				'max'         => 1,
				'step'        => '0.05',
				'description' => __( 'Comments scoring at or above this value are acted on. Lower is stricter.', 'wp-ai-agent-bridge' ),
			)
		);

		$this->add_field( 'logging_enabled', __( 'Log AI requests', 'wp-ai-agent-bridge' ), 'privacy', 'checkbox' );
		$this->add_field(
			'log_request_bodies',
			__( 'Log prompt and response bodies', 'wp-ai-agent-bridge' ),
			'privacy',
			'checkbox',
			array( 'description' => __( 'Useful for debugging, but stores user-submitted text in your database. Leave off on sites handling personal data.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field( 'log_retention_days', __( 'Log retention (days)', 'wp-ai-agent-bridge' ), 'privacy', 'number', array( 'min' => 0 ) );
		$this->add_field(
			'anonymize_logs',
			__( 'Anonymise logs', 'wp-ai-agent-bridge' ),
			'privacy',
			'checkbox',
			array( 'description' => __( 'Records requests without a user ID. Disables per-user token quotas.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field(
			'strip_pii',
			__( 'Redact personal data in logs', 'wp-ai-agent-bridge' ),
			'privacy',
			'checkbox',
			array( 'description' => __( 'Masks e-mail addresses, phone numbers, IPs and token-shaped strings before writing a log row.', 'wp-ai-agent-bridge' ) )
		);
		$this->add_field(
			'keep_data_on_uninstall',
			__( 'Keep data on uninstall', 'wp-ai-agent-bridge' ),
			'privacy',
			'checkbox',
			array( 'description' => __( 'Leaves settings, logs and the embedding index in place when the plugin is deleted.', 'wp-ai-agent-bridge' ) )
		);
	}

	/**
	 * Register a settings section.
	 *
	 * @param string $id          Section ID suffix.
	 * @param string $title       Section title.
	 * @param string $description Optional description.
	 * @return void
	 */
	private function add_section( $id, $title, $description = '' ) {
		add_settings_section(
			'wpaiab_' . $id,
			$title,
			static function () use ( $description ) {
				if ( $description ) {
					echo '<p class="description">' . esc_html( $description ) . '</p>';
				}
			},
			'wpaiab'
		);
	}

	/**
	 * Register a settings field.
	 *
	 * @param string $key     Setting key.
	 * @param string $label   Field label.
	 * @param string $section Section ID suffix.
	 * @param string $type    Field type.
	 * @param array  $args    Extra field arguments.
	 * @return void
	 */
	private function add_field( $key, $label, $section, $type = 'text', array $args = array() ) {
		add_settings_field(
			'wpaiab_' . $key,
			$label,
			array( $this, 'render_field' ),
			'wpaiab',
			'wpaiab_' . $section,
			array_merge(
				array(
					'key'       => $key,
					'type'      => $type,
					'label_for' => 'wpaiab_' . $key,
				),
				$args
			)
		);
	}

	/**
	 * Render one settings field.
	 *
	 * @param array $args Field arguments.
	 * @return void
	 */
	public function render_field( $args ) {
		$key   = $args['key'];
		$id    = 'wpaiab_' . $key;
		$name  = WPAIAB_OPTION . '[' . $key . ']';
		$value = Settings::get( $key );

		switch ( $args['type'] ) {
			case 'secret':
				printf(
					'<input type="password" id="%1$s" name="%2$s" value="" class="regular-text" autocomplete="new-password" placeholder="%3$s" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( $value ? Encryption::mask( $value ) : __( 'Not set', 'wp-ai-agent-bridge' ) )
				);

				if ( $value ) {
					printf(
						'<label class="wpaiab-clear"><input type="checkbox" name="%1$s" value="1" /> %2$s</label>',
						esc_attr( WPAIAB_OPTION . '[clear_' . $key . ']' ),
						esc_html__( 'Remove this key', 'wp-ai-agent-bridge' )
					);
				}

				echo '<p class="description">' . esc_html__( 'Leave blank to keep the saved key.', 'wp-ai-agent-bridge' ) . '</p>';
				break;

			case 'checkbox':
				printf(
					'<label><input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s /> %4$s</label>',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( (bool) $value, true, false ),
					esc_html__( 'Enabled', 'wp-ai-agent-bridge' )
				);
				break;

			case 'select':
				printf( '<select id="%1$s" name="%2$s">', esc_attr( $id ), esc_attr( $name ) );

				foreach ( $args['choices'] as $choice_value => $choice_label ) {
					printf(
						'<option value="%1$s" %2$s>%3$s</option>',
						esc_attr( $choice_value ),
						selected( (string) $value, (string) $choice_value, false ),
						esc_html( $choice_label )
					);
				}

				echo '</select>';
				break;

			case 'textarea':
				printf(
					'<textarea id="%1$s" name="%2$s" rows="5" class="large-text code">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( (string) $value )
				);
				break;

			case 'number':
				printf(
					'<input type="number" id="%1$s" name="%2$s" value="%3$s" class="small-text" %4$s %5$s %6$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value ),
					isset( $args['min'] ) ? 'min="' . esc_attr( (string) $args['min'] ) . '"' : '',
					isset( $args['max'] ) ? 'max="' . esc_attr( (string) $args['max'] ) . '"' : '',
					isset( $args['step'] ) ? 'step="' . esc_attr( (string) $args['step'] ) . '"' : ''
				);
				break;

			case 'url':
				printf(
					'<input type="url" id="%1$s" name="%2$s" value="%3$s" class="regular-text" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
				break;

			default:
				printf(
					'<input type="text" id="%1$s" name="%2$s" value="%3$s" class="regular-text" />',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_attr( (string) $value )
				);
		}

		if ( ! empty( $args['description'] ) && 'secret' !== $args['type'] ) {
			echo '<p class="description">' . esc_html( $args['description'] ) . '</p>';
		}
	}

	/**
	 * Sanitize the submitted settings.
	 *
	 * @param mixed $input Raw submission.
	 * @return array
	 */
	public function sanitize( $input ) {
		$existing = get_option( WPAIAB_OPTION, array() );
		$existing = is_array( $existing ) ? $existing : array();
		$defaults = Settings::defaults();
		$clean    = array_merge( $defaults, $existing );

		if ( ! is_array( $input ) ) {
			return $clean;
		}

		foreach ( $defaults as $key => $default ) {
			if ( in_array( $key, Settings::SECRET_KEYS, true ) ) {
				continue;
			}

			if ( is_bool( $default ) ) {
				// An unchecked box is simply absent from the POST body.
				$clean[ $key ] = ! empty( $input[ $key ] );
				continue;
			}

			if ( ! array_key_exists( $key, $input ) ) {
				continue;
			}

			$value = $input[ $key ];

			if ( is_int( $default ) ) {
				$clean[ $key ] = (int) $value;
			} elseif ( is_float( $default ) ) {
				$clean[ $key ] = (float) $value;
			} elseif ( 'system_prompt' === $key ) {
				$clean[ $key ] = sanitize_textarea_field( $value );
			} elseif ( 'local_base_url' === $key ) {
				$clean[ $key ] = esc_url_raw( trim( (string) $value ) );
			} else {
				$clean[ $key ] = sanitize_text_field( $value );
			}
		}

		// Secrets: blank means "keep", the clear checkbox means "delete".
		foreach ( Settings::SECRET_KEYS as $key ) {
			if ( ! empty( $input[ 'clear_' . $key ] ) ) {
				$clean[ $key ] = '';
				continue;
			}

			$submitted = isset( $input[ $key ] ) ? trim( (string) $input[ $key ] ) : '';

			if ( '' === $submitted ) {
				$clean[ $key ] = isset( $existing[ $key ] ) ? $existing[ $key ] : '';
				continue;
			}

			$clean[ $key ] = Encryption::encrypt( $submitted );
		}

		$clean['temperature']                = max( 0, min( 2, (float) $clean['temperature'] ) );
		$clean['max_tokens']                 = max( 1, min( 32000, (int) $clean['max_tokens'] ) );
		$clean['comment_toxicity_threshold'] = max( 0, min( 1, (float) $clean['comment_toxicity_threshold'] ) );

		Settings::flush();

		/**
		 * Filter the sanitized settings before they are saved.
		 *
		 * @param array $clean Sanitized settings, with secrets already encrypted.
		 * @param array $input Raw submission.
		 */
		return apply_filters( 'wpaiab_sanitize_settings', $clean, $input );
	}

	/**
	 * Render the settings screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to manage these settings.', 'wp-ai-agent-bridge' ) );
		}

		?>
		<div class="wrap wpaiab-settings">
			<h1><?php echo esc_html( get_admin_page_title() ); ?></h1>

			<?php $this->render_status_panel(); ?>

			<form action="options.php" method="post">
				<?php
				settings_fields( self::GROUP );
				do_settings_sections( 'wpaiab' );
				submit_button();
				?>
			</form>
		</div>
		<?php
	}

	/**
	 * Render the provider status panel with connection test buttons.
	 *
	 * @return void
	 */
	private function render_status_panel() {
		?>
		<div class="wpaiab-status card">
			<h2><?php esc_html_e( 'Provider status', 'wp-ai-agent-bridge' ); ?></h2>

			<?php if ( ! Encryption::is_available() ) : ?>
				<div class="notice notice-error inline">
					<p><?php esc_html_e( 'OpenSSL is not available on this server, so API keys cannot be encrypted at rest. Install the PHP OpenSSL extension before saving credentials.', 'wp-ai-agent-bridge' ); ?></p>
				</div>
			<?php endif; ?>

			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'Provider', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Status', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Capabilities', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Test', 'wp-ai-agent-bridge' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( Provider_Registry::all() as $slug => $provider ) : ?>
						<tr>
							<td><?php echo esc_html( $provider->get_label() ); ?></td>
							<td>
								<?php if ( $provider->is_configured() ) : ?>
									<span class="wpaiab-badge wpaiab-badge--ok"><?php esc_html_e( 'Configured', 'wp-ai-agent-bridge' ); ?></span>
								<?php else : ?>
									<span class="wpaiab-badge"><?php esc_html_e( 'Not configured', 'wp-ai-agent-bridge' ); ?></span>
								<?php endif; ?>
							</td>
							<td>
								<?php
								$capabilities = array();

								foreach ( array( 'chat', 'embeddings' ) as $capability ) {
									if ( $provider->supports( $capability ) ) {
										$capabilities[] = $capability;
									}
								}

								echo esc_html( implode( ', ', $capabilities ) );
								?>
							</td>
							<td>
								<button
									type="button"
									class="button wpaiab-test-provider"
									data-provider="<?php echo esc_attr( $slug ); ?>"
									<?php disabled( ! $provider->is_configured() ); ?>
								>
									<?php esc_html_e( 'Test connection', 'wp-ai-agent-bridge' ); ?>
								</button>
								<span class="wpaiab-test-result" role="status"></span>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
		</div>
		<?php
	}
}
