<?php
/**
 * Activity log screen.
 *
 * @package WPAIAB
 */

namespace WPAIAB\Admin;

use WPAIAB\Logger;
use WPAIAB\Settings;

defined( 'ABSPATH' ) || exit;

/**
 * Renders recent AI requests.
 */
class Logs_Page {

	/**
	 * Rows per page.
	 */
	const PER_PAGE = 50;

	/**
	 * Hook the screen.
	 *
	 * @return void
	 */
	public function register() {
		add_action( 'admin_post_wpaiab_clear_logs', array( $this, 'handle_clear' ) );
	}

	/**
	 * Empty the log table.
	 *
	 * @return void
	 */
	public function handle_clear() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to clear the log.', 'wp-ai-agent-bridge' ) );
		}

		check_admin_referer( 'wpaiab_clear_logs' );

		Logger::clear();

		wp_safe_redirect( add_query_arg( 'cleared', '1', admin_url( 'admin.php?page=wpaiab-logs' ) ) );
		exit;
	}

	/**
	 * Render the screen.
	 *
	 * @return void
	 */
	public function render() {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You do not have permission to view this page.', 'wp-ai-agent-bridge' ) );
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only list filters.
		$page    = isset( $_GET['paged'] ) ? max( 1, (int) $_GET['paged'] ) : 1;
		$status  = isset( $_GET['status'] ) ? sanitize_text_field( wp_unslash( $_GET['status'] ) ) : '';
		$cleared = isset( $_GET['cleared'] );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		$rows = Logger::recent(
			array(
				'limit'  => self::PER_PAGE,
				'offset' => ( $page - 1 ) * self::PER_PAGE,
				'status' => in_array( $status, array( 'success', 'error' ), true ) ? $status : '',
			)
		);

		?>
		<div class="wrap wpaiab-logs">
			<h1><?php esc_html_e( 'AI Bridge activity log', 'wp-ai-agent-bridge' ); ?></h1>

			<?php if ( $cleared ) : ?>
				<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Activity log cleared.', 'wp-ai-agent-bridge' ); ?></p></div>
			<?php endif; ?>

			<?php if ( ! Settings::get( 'logging_enabled', true ) ) : ?>
				<div class="notice notice-warning inline">
					<p><?php esc_html_e( 'Logging is currently disabled, so no new entries are being recorded.', 'wp-ai-agent-bridge' ); ?></p>
				</div>
			<?php endif; ?>

			<ul class="subsubsub">
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=wpaiab-logs' ) ); ?>" class="<?php echo '' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'All', 'wp-ai-agent-bridge' ); ?></a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=wpaiab-logs&status=success' ) ); ?>" class="<?php echo 'success' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'Successful', 'wp-ai-agent-bridge' ); ?></a> |</li>
				<li><a href="<?php echo esc_url( admin_url( 'admin.php?page=wpaiab-logs&status=error' ) ); ?>" class="<?php echo 'error' === $status ? 'current' : ''; ?>"><?php esc_html_e( 'Failed', 'wp-ai-agent-bridge' ); ?></a></li>
			</ul>

			<table class="widefat striped">
				<thead>
					<tr>
						<th scope="col"><?php esc_html_e( 'When', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'User', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Provider', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Model', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Feature', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Tokens', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Time', 'wp-ai-agent-bridge' ); ?></th>
						<th scope="col"><?php esc_html_e( 'Result', 'wp-ai-agent-bridge' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $rows ) ) : ?>
						<tr><td colspan="8"><?php esc_html_e( 'No activity recorded yet.', 'wp-ai-agent-bridge' ); ?></td></tr>
					<?php endif; ?>

					<?php foreach ( $rows as $row ) : ?>
						<tr>
							<td><?php echo esc_html( get_date_from_gmt( $row['created_at'], get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ); ?></td>
							<td>
								<?php
								if ( (int) $row['user_id'] ) {
									$user = get_userdata( (int) $row['user_id'] );
									echo esc_html( $user ? $user->display_name : (string) $row['user_id'] );
								} else {
									echo '<span aria-hidden="true">—</span>';
								}
								?>
							</td>
							<td><?php echo esc_html( $row['provider'] ); ?></td>
							<td><?php echo esc_html( $row['model'] ); ?></td>
							<td><?php echo esc_html( $row['route'] ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row['input_tokens'] + (int) $row['output_tokens'] ) ); ?></td>
							<td><?php echo esc_html( number_format_i18n( (int) $row['duration_ms'] ) . ' ms' ); ?></td>
							<td>
								<?php if ( 'error' === $row['status'] ) : ?>
									<span class="wpaiab-badge wpaiab-badge--error"><?php esc_html_e( 'Error', 'wp-ai-agent-bridge' ); ?></span>
									<span class="wpaiab-log-error"><?php echo esc_html( (string) $row['error'] ); ?></span>
								<?php else : ?>
									<span class="wpaiab-badge wpaiab-badge--ok"><?php esc_html_e( 'OK', 'wp-ai-agent-bridge' ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>

			<div class="tablenav bottom">
				<div class="tablenav-pages">
					<?php if ( $page > 1 ) : ?>
						<a class="button" href="<?php echo esc_url( add_query_arg( array( 'paged' => $page - 1 ) ) ); ?>"><?php esc_html_e( '« Previous', 'wp-ai-agent-bridge' ); ?></a>
					<?php endif; ?>
					<?php if ( count( $rows ) === self::PER_PAGE ) : ?>
						<a class="button" href="<?php echo esc_url( add_query_arg( array( 'paged' => $page + 1 ) ) ); ?>"><?php esc_html_e( 'Next »', 'wp-ai-agent-bridge' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<form action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" method="post" class="wpaiab-clear-logs">
				<input type="hidden" name="action" value="wpaiab_clear_logs" />
				<?php wp_nonce_field( 'wpaiab_clear_logs' ); ?>
				<?php submit_button( __( 'Clear activity log', 'wp-ai-agent-bridge' ), 'delete', 'submit', false ); ?>
			</form>
		</div>
		<?php
	}
}
