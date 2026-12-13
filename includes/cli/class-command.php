<?php
/**
 * WP-CLI commands: `wp ai-bridge <subcommand>`.
 *
 * @package WPAIAB
 */

namespace WPAIAB\CLI;

use WPAIAB\Client;
use WPAIAB\Embeddings_Store;
use WPAIAB\Features\Alt_Text;
use WPAIAB\Features\Indexer;
use WPAIAB\Logger;
use WPAIAB\Prompts;
use WPAIAB\Providers\Provider_Registry;
use WPAIAB\REST\Analyze_Controller;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Manage the AI bridge from the command line.
 */
class Command {

	/**
	 * Show provider and feature configuration.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge status
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function status( $args, $assoc_args ) {
		unset( $args, $assoc_args );

		$rows = array();

		foreach ( Provider_Registry::all() as $slug => $provider ) {
			$rows[] = array(
				'provider'     => $slug,
				'label'        => $provider->get_label(),
				'configured'   => $provider->is_configured() ? 'yes' : 'no',
				'default'      => $slug === Settings::get( 'default_provider' ) ? 'yes' : '',
				'model'        => $provider->get_default_model(),
				'capabilities' => implode( ',', array_filter( array( 'chat', 'embeddings' ), array( $provider, 'supports' ) ) ),
			);
		}

		\WP_CLI\Utils\format_items( 'table', $rows, array( 'provider', 'label', 'configured', 'default', 'model', 'capabilities' ) );

		\WP_CLI::line( '' );
		\WP_CLI::line( sprintf( 'Indexed chunks: %d', Embeddings_Store::count() ) );
	}

	/**
	 * Send a test prompt to verify credentials.
	 *
	 * ## OPTIONS
	 *
	 * [--provider=<provider>]
	 * : Provider slug. Defaults to the configured provider.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge test --provider=anthropic
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function test( $args, $assoc_args ) {
		unset( $args );

		$provider = isset( $assoc_args['provider'] ) ? $assoc_args['provider'] : Settings::get( 'default_provider' );

		\WP_CLI::log( sprintf( 'Testing %s…', $provider ) );

		$result = Client::complete(
			'Reply with the single word: ok',
			array(
				'provider'        => $provider,
				'max_tokens'      => 16,
				'temperature'     => 0,
				'route'           => 'cli:test',
				'skip_rate_limit' => true,
			)
		);

		$this->bail_on_error( $result );

		\WP_CLI::success( sprintf( 'Connected. Response: %s', trim( $result ) ) );
	}

	/**
	 * Send a one-off prompt.
	 *
	 * ## OPTIONS
	 *
	 * <prompt>
	 * : The prompt text.
	 *
	 * [--provider=<provider>]
	 * : Provider slug.
	 *
	 * [--model=<model>]
	 * : Model override.
	 *
	 * [--system=<system>]
	 * : System prompt.
	 *
	 * [--max-tokens=<n>]
	 * : Response cap.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge chat "Write a tagline for a bakery"
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function chat( $args, $assoc_args ) {
		$prompt = isset( $args[0] ) ? $args[0] : '';

		if ( '' === trim( $prompt ) ) {
			\WP_CLI::error( 'A prompt is required.' );
		}

		$result = Client::complete( $prompt, $this->generation_args( $assoc_args, 'cli:chat' ) );

		$this->bail_on_error( $result );

		\WP_CLI::line( $result );
	}

	/**
	 * Run a content task against a post or a string.
	 *
	 * ## OPTIONS
	 *
	 * <task>
	 * : Task slug, e.g. summarize, titles, excerpt, meta_description, translate.
	 *
	 * [--post=<id>]
	 * : Read the source text from this post.
	 *
	 * [--text=<text>]
	 * : Use this literal text instead.
	 *
	 * [--language=<language>]
	 * : Target language for the translate task.
	 *
	 * [--save]
	 * : Persist the result (excerpt, meta_description and keywords only).
	 *
	 * [--provider=<provider>]
	 * : Provider slug.
	 *
	 * [--model=<model>]
	 * : Model override.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge generate meta_description --post=42 --save
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function generate( $args, $assoc_args ) {
		$task    = isset( $args[0] ) ? $args[0] : '';
		$text    = isset( $assoc_args['text'] ) ? $assoc_args['text'] : '';
		$post_id = isset( $assoc_args['post'] ) ? (int) $assoc_args['post'] : 0;

		if ( $post_id ) {
			$post = get_post( $post_id );

			if ( ! $post ) {
				\WP_CLI::error( sprintf( 'Post %d not found.', $post_id ) );
			}

			$text = wp_strip_all_tags( $post->post_title . "\n\n" . $post->post_content );
		}

		if ( '' === trim( $text ) ) {
			\WP_CLI::error( 'Provide --post or --text.' );
		}

		$system = Prompts::system_for(
			$task,
			'content',
			array( 'language' => isset( $assoc_args['language'] ) ? $assoc_args['language'] : '' )
		);

		$this->bail_on_error( $system );

		$generation_args           = $this->generation_args( $assoc_args, 'cli:generate:' . $task );
		$generation_args['system'] = $system;

		$result = Client::complete( $text, $generation_args );

		$this->bail_on_error( $result );

		\WP_CLI::line( $result );

		if ( ! isset( $assoc_args['save'] ) || ! $post_id ) {
			return;
		}

		switch ( $task ) {
			case 'excerpt':
				wp_update_post(
					array(
						'ID'           => $post_id,
						'post_excerpt' => sanitize_textarea_field( $result ),
					)
				);
				\WP_CLI::success( 'Excerpt saved.' );
				break;

			case 'meta_description':
				update_post_meta( $post_id, '_wpaiab_meta_description', sanitize_text_field( $result ) );
				\WP_CLI::success( 'Meta description saved.' );
				break;

			case 'keywords':
				update_post_meta( $post_id, '_wpaiab_keywords', sanitize_text_field( $result ) );
				\WP_CLI::success( 'Keywords saved.' );
				break;

			default:
				\WP_CLI::warning( 'This task cannot be saved automatically.' );
		}
	}

	/**
	 * Run a structured analysis.
	 *
	 * ## OPTIONS
	 *
	 * <analysis>
	 * : Analysis slug: sentiment, toxicity, spam, readability, seo or entities.
	 *
	 * [--post=<id>]
	 * : Analyse this post.
	 *
	 * [--text=<text>]
	 * : Analyse this literal text.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge analyze seo --post=42
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function analyze( $args, $assoc_args ) {
		$analysis = isset( $args[0] ) ? $args[0] : '';
		$text     = isset( $assoc_args['text'] ) ? $assoc_args['text'] : '';

		if ( isset( $assoc_args['post'] ) ) {
			$post = get_post( (int) $assoc_args['post'] );

			if ( ! $post ) {
				\WP_CLI::error( sprintf( 'Post %d not found.', (int) $assoc_args['post'] ) );
			}

			$text = wp_strip_all_tags( $post->post_title . "\n\n" . $post->post_content );
		}

		if ( '' === trim( $text ) ) {
			\WP_CLI::error( 'Provide --post or --text.' );
		}

		$result = Analyze_Controller::run( $analysis, $text, $this->generation_args( $assoc_args, 'cli:analyze:' . $analysis ) );

		$this->bail_on_error( $result );

		\WP_CLI::line( wp_json_encode( $result, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES ) );
	}

	/**
	 * Build or refresh the embedding index.
	 *
	 * ## OPTIONS
	 *
	 * [--post=<id>]
	 * : Index a single post.
	 *
	 * [--all]
	 * : Index every published post of the indexable post types.
	 *
	 * [--post-type=<types>]
	 * : Comma-separated post types to index with --all.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge index --all
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function index( $args, $assoc_args ) {
		unset( $args );

		if ( isset( $assoc_args['post'] ) ) {
			$stored = Embeddings_Store::index_post( (int) $assoc_args['post'] );

			$this->bail_on_error( $stored );

			\WP_CLI::success( sprintf( 'Indexed post %d (%d chunks).', (int) $assoc_args['post'], $stored ) );
			return;
		}

		if ( ! isset( $assoc_args['all'] ) ) {
			\WP_CLI::error( 'Pass --post=<id> or --all.' );
		}

		$post_types = isset( $assoc_args['post-type'] )
			? array_map( 'trim', explode( ',', $assoc_args['post-type'] ) )
			: Indexer::indexable_post_types();

		$post_ids = get_posts(
			array(
				'post_type'      => $post_types,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
			)
		);

		if ( empty( $post_ids ) ) {
			\WP_CLI::warning( 'No published posts found.' );
			return;
		}

		$progress = \WP_CLI\Utils\make_progress_bar( 'Indexing', count( $post_ids ) );
		$failed   = 0;
		$chunks   = 0;

		foreach ( $post_ids as $post_id ) {
			$stored = Embeddings_Store::index_post( $post_id );

			if ( is_wp_error( $stored ) ) {
				$failed++;
				\WP_CLI::debug( sprintf( 'Post %d failed: %s', $post_id, $stored->get_error_message() ) );
			} else {
				$chunks += $stored;
			}

			$progress->tick();
		}

		$progress->finish();

		if ( $failed ) {
			\WP_CLI::warning( sprintf( '%d post(s) failed. Re-run with --debug for details.', $failed ) );
		}

		\WP_CLI::success( sprintf( 'Indexed %d post(s), %d chunk(s).', count( $post_ids ) - $failed, $chunks ) );
	}

	/**
	 * Search the embedding index.
	 *
	 * ## OPTIONS
	 *
	 * <query>
	 * : The search query.
	 *
	 * [--limit=<n>]
	 * : Results to return. Default: 5.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge search "how do I reset my password"
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function search( $args, $assoc_args ) {
		$query = isset( $args[0] ) ? $args[0] : '';

		if ( '' === trim( $query ) ) {
			\WP_CLI::error( 'A query is required.' );
		}

		$results = Embeddings_Store::search(
			$query,
			array( 'limit' => isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 5 )
		);

		$this->bail_on_error( $results );

		if ( empty( $results ) ) {
			\WP_CLI::warning( 'No matches. Has the index been built?' );
			return;
		}

		\WP_CLI\Utils\format_items( 'table', $results, array( 'score', 'post_id', 'title', 'url' ) );
	}

	/**
	 * Generate alt text for image attachments.
	 *
	 * ## OPTIONS
	 *
	 * [--attachment=<id>]
	 * : A single attachment ID.
	 *
	 * [--missing]
	 * : Process every image attachment with no alt text.
	 *
	 * [--dry-run]
	 * : Print the generated text without saving it.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge alt-text --missing --dry-run
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 *
	 * @subcommand alt-text
	 */
	public function alt_text( $args, $assoc_args ) {
		unset( $args );

		$dry_run = isset( $assoc_args['dry-run'] );

		if ( isset( $assoc_args['attachment'] ) ) {
			$ids = array( (int) $assoc_args['attachment'] );
		} elseif ( isset( $assoc_args['missing'] ) ) {
			$ids = get_posts(
				array(
					'post_type'      => 'attachment',
					'post_mime_type' => 'image',
					'post_status'    => 'inherit',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
						'relation' => 'OR',
						array(
							'key'     => '_wp_attachment_image_alt',
							'compare' => 'NOT EXISTS',
						),
						array(
							'key'     => '_wp_attachment_image_alt',
							'value'   => '',
							'compare' => '=',
						),
					),
				)
			);
		} else {
			\WP_CLI::error( 'Pass --attachment=<id> or --missing.' );
			return;
		}

		if ( empty( $ids ) ) {
			\WP_CLI::success( 'Nothing to do.' );
			return;
		}

		$done   = 0;
		$failed = 0;

		foreach ( $ids as $attachment_id ) {
			$alt = Alt_Text::generate( $attachment_id );

			if ( is_wp_error( $alt ) ) {
				$failed++;
				\WP_CLI::warning( sprintf( '#%d: %s', $attachment_id, $alt->get_error_message() ) );
				continue;
			}

			\WP_CLI::line( sprintf( '#%d: %s', $attachment_id, $alt ) );

			if ( ! $dry_run ) {
				update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
			}

			$done++;
		}

		\WP_CLI::success(
			$dry_run
				? sprintf( 'Generated %d description(s); nothing saved (--dry-run).', $done )
				: sprintf( 'Saved alt text for %d image(s). %d failed.', $done, $failed )
		);
	}

	/**
	 * Show or prune the activity log.
	 *
	 * ## OPTIONS
	 *
	 * [--limit=<n>]
	 * : Rows to show. Default: 20.
	 *
	 * [--status=<status>]
	 * : Filter by success or error.
	 *
	 * [--prune]
	 * : Delete rows older than the configured retention window.
	 *
	 * ## EXAMPLES
	 *
	 *     wp ai-bridge logs --status=error
	 *
	 * @param array $args       Positional arguments.
	 * @param array $assoc_args Flags.
	 * @return void
	 */
	public function logs( $args, $assoc_args ) {
		unset( $args );

		if ( isset( $assoc_args['prune'] ) ) {
			$removed = Logger::prune();
			\WP_CLI::success( sprintf( 'Removed %d log row(s).', $removed ) );
			return;
		}

		$rows = Logger::recent(
			array(
				'limit'  => isset( $assoc_args['limit'] ) ? (int) $assoc_args['limit'] : 20,
				'status' => isset( $assoc_args['status'] ) ? $assoc_args['status'] : '',
			)
		);

		if ( empty( $rows ) ) {
			\WP_CLI::warning( 'No log entries.' );
			return;
		}

		\WP_CLI\Utils\format_items(
			'table',
			$rows,
			array( 'created_at', 'provider', 'model', 'route', 'status', 'duration_ms', 'input_tokens', 'output_tokens' )
		);
	}

	/**
	 * Build generation arguments from CLI flags.
	 *
	 * @param array  $assoc_args Flags.
	 * @param string $route      Log route label.
	 * @return array
	 */
	private function generation_args( array $assoc_args, $route ) {
		$args = array(
			'route'           => $route,
			'skip_rate_limit' => true,
		);

		if ( isset( $assoc_args['provider'] ) ) {
			$args['provider'] = $assoc_args['provider'];
		}

		if ( isset( $assoc_args['model'] ) ) {
			$args['model'] = $assoc_args['model'];
		}

		if ( isset( $assoc_args['system'] ) ) {
			$args['system'] = $assoc_args['system'];
		}

		if ( isset( $assoc_args['max-tokens'] ) ) {
			$args['max_tokens'] = (int) $assoc_args['max-tokens'];
		}

		return $args;
	}

	/**
	 * Abort with a readable message when a call returned WP_Error.
	 *
	 * @param mixed $result Value to inspect.
	 * @return void
	 */
	private function bail_on_error( $result ) {
		if ( is_wp_error( $result ) ) {
			\WP_CLI::error( $result->get_error_message() );
		}
	}
}
