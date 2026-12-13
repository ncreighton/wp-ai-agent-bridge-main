<?php
/**
 * Keeps the embedding index in step with content changes.
 *
 * Indexing happens on a scheduled single event rather than inline, so saving
 * a post never blocks on a network round trip.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Features;

use WPAIAB\Embeddings_Store;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Embedding index maintenance.
 */
class Indexer {

	/**
	 * Hook the feature.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'wpaiab_index_post', array( $this, 'run_index' ) );

		if ( ! Settings::get( 'enable_embeddings', false ) ) {
			return;
		}

		add_action( 'save_post', array( $this, 'queue' ), 20, 3 );
		add_action( 'before_delete_post', array( $this, 'remove' ) );
		add_action( 'wp_trash_post', array( $this, 'remove' ) );
	}

	/**
	 * Queue a post for indexing after it is saved.
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 * @param bool     $update  Whether this is an update.
	 * @return void
	 */
	public function queue( $post_id, $post, $update ) {
		unset( $update );

		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) || wp_is_post_autosave( $post_id ) ) {
			return;
		}

		if ( 'publish' !== $post->post_status ) {
			$this->remove( $post_id );
			return;
		}

		if ( ! in_array( $post->post_type, self::indexable_post_types(), true ) ) {
			return;
		}

		if ( ! wp_next_scheduled( 'wpaiab_index_post', array( $post_id ) ) ) {
			wp_schedule_single_event( time() + 30, 'wpaiab_index_post', array( $post_id ) );
		}
	}

	/**
	 * Cron callback.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function run_index( $post_id ) {
		$result = Embeddings_Store::index_post( (int) $post_id );

		if ( is_wp_error( $result ) ) {
			/**
			 * Fires when background indexing fails.
			 *
			 * @param \WP_Error $result  Error object.
			 * @param int       $post_id Post ID.
			 */
			do_action( 'wpaiab_index_failed', $result, $post_id );
		}
	}

	/**
	 * Drop a post from the index.
	 *
	 * @param int $post_id Post ID.
	 * @return void
	 */
	public function remove( $post_id ) {
		Embeddings_Store::forget( 'post', (int) $post_id );
	}

	/**
	 * Post types eligible for indexing.
	 *
	 * @return string[]
	 */
	public static function indexable_post_types() {
		/**
		 * Filter which post types are added to the embedding index.
		 *
		 * @param string[] $post_types Post type slugs.
		 */
		return (array) apply_filters( 'wpaiab_indexable_post_types', array( 'post', 'page' ) );
	}
}
