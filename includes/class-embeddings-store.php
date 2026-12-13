<?php
/**
 * Stores embedding vectors for posts and answers similarity queries.
 *
 * Vectors are held as JSON in a MySQL table and compared in PHP. That is
 * perfectly adequate for a few thousand chunks; sites with far more content
 * should point `wpaiab_similarity_search` at a real vector database.
 *
 * @package WPAIAB
 */

namespace WPAIAB;

defined( 'ABSPATH' ) || exit;

/**
 * Embedding storage and retrieval.
 */
class Embeddings_Store {

	/**
	 * Characters per chunk when splitting a post.
	 */
	const CHUNK_SIZE = 1500;

	/**
	 * Fully qualified table name.
	 *
	 * @return string
	 */
	public static function table() {
		global $wpdb;
		return $wpdb->prefix . 'wpaiab_embeddings';
	}

	/**
	 * Index a post: chunk it, embed each chunk, replace stored vectors.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $args    Generation arguments.
	 * @return int|\WP_Error Number of chunks stored.
	 */
	public static function index_post( $post_id, array $args = array() ) {
		$post = get_post( $post_id );

		if ( ! $post ) {
			return new \WP_Error(
				'wpaiab_invalid_post',
				__( 'The requested post does not exist.', 'wp-ai-agent-bridge' ),
				array( 'status' => 404 )
			);
		}

		$text   = trim( wp_strip_all_tags( $post->post_title . "\n\n" . $post->post_content ) );
		$chunks = self::chunk( $text );

		if ( empty( $chunks ) ) {
			self::forget( 'post', $post_id );
			return 0;
		}

		$args['route'] = 'embeddings:index';
		$result        = Client::embed( $chunks, $args );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		global $wpdb;

		self::forget( 'post', $post_id );

		$stored = 0;

		foreach ( $result['vectors'] as $index => $vector ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				self::table(),
				array(
					'object_type' => 'post',
					'object_id'   => $post_id,
					'chunk_index' => $index,
					'content'     => isset( $chunks[ $index ] ) ? $chunks[ $index ] : '',
					'vector'      => wp_json_encode( $vector ),
					'dimensions'  => count( $vector ),
					'model'       => $result['model'],
					'updated_at'  => current_time( 'mysql', true ),
				)
			);

			$stored++;
		}

		/**
		 * Fires after a post has been indexed.
		 *
		 * @param int $post_id Post ID.
		 * @param int $stored  Chunks stored.
		 */
		do_action( 'wpaiab_post_indexed', $post_id, $stored );

		return $stored;
	}

	/**
	 * Remove stored vectors for an object.
	 *
	 * @param string $object_type Object type.
	 * @param int    $object_id   Object ID.
	 * @return int Rows removed.
	 */
	public static function forget( $object_type, $object_id ) {
		global $wpdb;

		return (int) $wpdb->delete( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array(
				'object_type' => $object_type,
				'object_id'   => $object_id,
			),
			array( '%s', '%d' )
		);
	}

	/**
	 * Find the chunks most similar to a query string.
	 *
	 * @param string $query Natural language query.
	 * @param array  $args {
	 *     @type int    $limit     Results to return. Default 5.
	 *     @type float  $min_score Minimum cosine similarity. Default 0.
	 *     @type string $provider  Provider override.
	 * }
	 * @return array|\WP_Error List of `array{ post_id, title, url, excerpt, score }`.
	 */
	public static function search( $query, array $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				'limit'     => 5,
				'min_score' => 0.0,
			)
		);

		/**
		 * Replace the built-in similarity search with an external vector store.
		 *
		 * Return an array of results to bypass the SQL implementation.
		 *
		 * @param null|array $results Null to use the built-in search.
		 * @param string     $query   Query string.
		 * @param array      $args    Search arguments.
		 */
		$external = apply_filters( 'wpaiab_similarity_search', null, $query, $args );

		if ( null !== $external ) {
			return $external;
		}

		$embedded = Client::embed( array( (string) $query ), array_merge( $args, array( 'route' => 'embeddings:search' ) ) );

		if ( is_wp_error( $embedded ) ) {
			return $embedded;
		}

		if ( empty( $embedded['vectors'][0] ) ) {
			return array();
		}

		$needle = $embedded['vectors'][0];

		global $wpdb;

		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			'SELECT object_id, chunk_index, content, vector FROM ' . self::table() . " WHERE object_type = 'post'", // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
			ARRAY_A
		);

		$scored = array();

		foreach ( $rows as $row ) {
			$vector = json_decode( $row['vector'], true );

			if ( ! is_array( $vector ) || count( $vector ) !== count( $needle ) ) {
				continue;
			}

			$score = self::cosine_similarity( $needle, $vector );

			if ( $score < (float) $args['min_score'] ) {
				continue;
			}

			$post_id = (int) $row['object_id'];

			// Keep only the best-scoring chunk per post.
			if ( isset( $scored[ $post_id ] ) && $scored[ $post_id ]['score'] >= $score ) {
				continue;
			}

			$scored[ $post_id ] = array(
				'post_id' => $post_id,
				'title'   => get_the_title( $post_id ),
				'url'     => get_permalink( $post_id ),
				'excerpt' => wp_html_excerpt( $row['content'], 240, '…' ),
				'score'   => round( $score, 4 ),
			);
		}

		$scored = array_values( $scored );

		usort(
			$scored,
			static function ( $a, $b ) {
				if ( $a['score'] === $b['score'] ) {
					return 0;
				}

				return $a['score'] < $b['score'] ? 1 : -1;
			}
		);

		return array_slice( $scored, 0, max( 1, (int) $args['limit'] ) );
	}

	/**
	 * Count stored chunks.
	 *
	 * @return int
	 */
	public static function count() {
		global $wpdb;
		return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . self::table() ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Cosine similarity of two equal-length vectors.
	 *
	 * @param float[] $a First vector.
	 * @param float[] $b Second vector.
	 * @return float Between -1 and 1.
	 */
	public static function cosine_similarity( array $a, array $b ) {
		$dot   = 0.0;
		$mag_a = 0.0;
		$mag_b = 0.0;

		foreach ( $a as $i => $value ) {
			if ( ! isset( $b[ $i ] ) ) {
				continue;
			}

			$dot   += $value * $b[ $i ];
			$mag_a += $value * $value;
			$mag_b += $b[ $i ] * $b[ $i ];
		}

		if ( $mag_a <= 0 || $mag_b <= 0 ) {
			return 0.0;
		}

		return $dot / ( sqrt( $mag_a ) * sqrt( $mag_b ) );
	}

	/**
	 * Split text into chunks on paragraph boundaries.
	 *
	 * @param string $text Source text.
	 * @return string[]
	 */
	public static function chunk( $text ) {
		$text = trim( preg_replace( '/\n{3,}/', "\n\n", (string) $text ) );

		if ( '' === $text ) {
			return array();
		}

		$paragraphs = preg_split( '/\n\s*\n/', $text );
		$chunks     = array();
		$current    = '';

		foreach ( $paragraphs as $paragraph ) {
			$paragraph = trim( $paragraph );

			if ( '' === $paragraph ) {
				continue;
			}

			if ( strlen( $current ) + strlen( $paragraph ) + 2 > self::CHUNK_SIZE && '' !== $current ) {
				$chunks[] = $current;
				$current  = '';
			}

			// A single oversized paragraph is hard-split.
			if ( strlen( $paragraph ) > self::CHUNK_SIZE ) {
				foreach ( str_split( $paragraph, self::CHUNK_SIZE ) as $piece ) {
					$chunks[] = $piece;
				}
				continue;
			}

			$current .= ( '' === $current ? '' : "\n\n" ) . $paragraph;
		}

		if ( '' !== $current ) {
			$chunks[] = $current;
		}

		return $chunks;
	}
}
