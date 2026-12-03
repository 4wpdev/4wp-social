<?php
/**
 * Queue tab: health of the worker and every open job with the reason it waits.
 *
 * @package ForWP\Social
 */

use ForWP\Social\Admin\Admin_Menu;
use ForWP\Social\Modules\Posting\Queue;
use ForWP\Social\Modules\Posting\Queue_Inspector;

defined( 'ABSPATH' ) || exit;

$forwp_social_snap   = Queue_Inspector::snapshot();
$forwp_social_labels = Queue_Inspector::labels();
$forwp_social_beat   = $forwp_social_snap['heartbeat'];
$forwp_social_fmt    = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
$forwp_social_tone   = array(
	Queue_Inspector::STATE_NEXT        => 'forwp-social-badge--on',
	Queue_Inspector::STATE_POLLING     => 'forwp-social-badge--info',
	Queue_Inspector::STATE_SCHEDULED   => 'forwp-social-badge--info',
	Queue_Inspector::STATE_UNPUBLISHED => 'forwp-social-badge--warn',
	Queue_Inspector::STATE_APPROVAL    => 'forwp-social-badge--warn',
	Queue_Inspector::STATE_STUCK       => 'forwp-social-badge--error',
	Queue_Inspector::STATE_PAUSED      => 'forwp-social-badge--warn',
);
?>
<section class="forwp-social-qstatus" aria-labelledby="forwp-social-qstatus-title">
	<header class="forwp-social-qstatus__head">
		<h2 id="forwp-social-qstatus-title" class="forwp-social-qstatus__title"><?php esc_html_e( 'Who is in the queue now', '4wp-social' ); ?></h2>
		<a class="button" href="<?php echo esc_url( Admin_Menu::queue_log_url() ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'Open queue log', '4wp-social' ); ?></a>
	</header>

	<dl class="forwp-social-qstatus__health">
		<div>
			<dt><?php esc_html_e( 'Worker last run', '4wp-social' ); ?></dt>
			<dd>
				<?php if ( ! empty( $forwp_social_beat['at'] ) ) : ?>
					<span class="forwp-social-badge <?php echo esc_attr( $forwp_social_snap['cron_ok'] ? 'forwp-social-badge--on' : 'forwp-social-badge--error' ); ?>">
						<?php
						/* translators: %s: time ago. */
						echo esc_html( sprintf( __( '%s ago', '4wp-social' ), human_time_diff( (int) $forwp_social_beat['at'], $forwp_social_snap['now'] ) ) );
						?>
					</span>
					<?php if ( ! $forwp_social_snap['cron_ok'] ) : ?>
						<?php esc_html_e( 'Cron is silent: check the server cron (wp cron event run --due-now).', '4wp-social' ); ?>
					<?php endif; ?>
				<?php else : ?>
					<?php esc_html_e( 'No record yet (appears after the first run of this version).', '4wp-social' ); ?>
				<?php endif; ?>
			</dd>
		</div>
		<div>
			<dt><?php esc_html_e( 'Next run', '4wp-social' ); ?></dt>
			<dd><?php echo $forwp_social_snap['next_run'] ? esc_html( wp_date( $forwp_social_fmt, $forwp_social_snap['next_run'] ) ) : '<span class="forwp-social-badge forwp-social-badge--error">' . esc_html__( 'not scheduled', '4wp-social' ) . '</span>'; ?></dd>
		</div>
		<div>
			<dt><?php esc_html_e( 'Auto-publishing', '4wp-social' ); ?></dt>
			<dd><?php echo $forwp_social_snap['auto_publish'] ? esc_html__( 'on', '4wp-social' ) : esc_html__( 'off (only "Run now")', '4wp-social' ); ?></dd>
		</div>
		<div>
			<dt><?php esc_html_e( 'Approval in 4WP Planner', '4wp-social' ); ?></dt>
			<dd><?php echo $forwp_social_snap['approval_required'] ? esc_html__( 'required', '4wp-social' ) : esc_html__( 'not required', '4wp-social' ); ?></dd>
		</div>
		<div>
			<dt><?php esc_html_e( 'Per run', '4wp-social' ); ?></dt>
			<dd>
				<?php
				/* translators: %d: jobs per run. */
				echo esc_html( sprintf( __( '%d uploads; waiting jobs are passed over', '4wp-social' ), Queue::BATCH ) );
				?>
			</dd>
		</div>
	</dl>

	<?php if ( ! $forwp_social_snap['jobs'] ) : ?>
		<p class="forwp-social-qstatus__empty"><?php esc_html_e( 'The queue is empty.', '4wp-social' ); ?></p>
	<?php else : ?>
		<p class="forwp-social-qstatus__counts">
			<?php foreach ( $forwp_social_snap['counts'] as $forwp_social_state => $forwp_social_n ) : ?>
				<?php if ( $forwp_social_n ) : ?>
					<span class="forwp-social-badge <?php echo esc_attr( $forwp_social_tone[ $forwp_social_state ] ); ?>"><?php echo esc_html( $forwp_social_labels[ $forwp_social_state ] . ': ' . $forwp_social_n ); ?></span>
				<?php endif; ?>
			<?php endforeach; ?>
		</p>
		<table class="widefat striped forwp-social-qstatus__table">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Job', '4wp-social' ); ?></th>
					<th><?php esc_html_e( 'Post', '4wp-social' ); ?></th>
					<th><?php esc_html_e( 'Network', '4wp-social' ); ?></th>
					<th><?php esc_html_e( 'State', '4wp-social' ); ?></th>
					<th><?php esc_html_e( 'Why it waits', '4wp-social' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php foreach ( $forwp_social_snap['jobs'] as $forwp_social_row ) : ?>
					<tr>
						<td><a href="#forwp-social-job-<?php echo (int) $forwp_social_row['id']; ?>">#<?php echo (int) $forwp_social_row['id']; ?></a></td>
						<td><a href="<?php echo esc_url( (string) get_edit_post_link( $forwp_social_row['post_id'] ) ); ?>"><?php echo esc_html( '' !== $forwp_social_row['title'] ? $forwp_social_row['title'] : '#' . $forwp_social_row['post_id'] ); ?></a></td>
						<td><?php echo esc_html( $forwp_social_row['platform'] ); ?></td>
						<td>
							<span class="forwp-social-badge <?php echo esc_attr( $forwp_social_tone[ $forwp_social_row['state'] ] ); ?>">
								<?php echo esc_html( $forwp_social_labels[ $forwp_social_row['state'] ] . ( $forwp_social_row['position'] ? ' #' . $forwp_social_row['position'] : '' ) ); ?>
							</span>
						</td>
						<td>
							<?php echo esc_html( $forwp_social_row['reason'] ); ?>
							<?php if ( '' !== $forwp_social_row['message'] ) : ?>
								<br><small class="forwp-social-qstatus__msg"><?php echo esc_html( $forwp_social_row['message'] ); ?></small>
							<?php endif; ?>
						</td>
					</tr>
				<?php endforeach; ?>
			</tbody>
		</table>
	<?php endif; ?>
</section>
