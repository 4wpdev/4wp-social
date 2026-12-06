<?php
/**
 * WP-Cron worker for the publishing queue.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

defined( 'ABSPATH' ) || exit;

/**
 * Runs due jobs every minute while the queue is not empty.
 */
final class Queue {

	public const HOOK = 'forwp_social_process_queue';

	private const SCHEDULE = 'forwp_social_minute';

	private const LOCK = 'forwp_social_queue_lock';

	/**
	 * Jobs per run: uploads are slow, keep a run well under max_execution_time.
	 */
	public const BATCH = 2;

	/**
	 * Due rows read per run: jobs that wait (approval, publish date) are passed over, not counted against BATCH.
	 */
	private const SCAN = 500;

	/**
	 * Option: last worker run (time + counts), written every run.
	 */
	public const HEARTBEAT = 'forwp_social_queue_heartbeat';

	/**
	 * Option: worker runs that did something (ran, closed stuck jobs), newest first.
	 */
	public const LOG = 'forwp_social_queue_log';

	private const LOG_SIZE = 50;

	/**
	 * Register the 1-minute interval. Called from Plugin::boot so activation can schedule it.
	 *
	 * @return void
	 */
	public static function register_interval(): void {
		add_filter( 'cron_schedules', array( self::class, 'add_interval' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- Queue poll.
	}

	/**
	 * Attach the worker (Posting module enabled).
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( self::HOOK, array( self::class, 'run' ) );
		self::schedule();
	}

	/**
	 * @param array<string, array<string, int|string>> $schedules Schedules.
	 * @return array<string, array<string, int|string>>
	 */
	public static function add_interval( array $schedules ): array {
		if ( ! isset( $schedules[ self::SCHEDULE ] ) ) {
			$schedules[ self::SCHEDULE ] = array(
				'interval' => MINUTE_IN_SECONDS,
				'display'  => __( 'Every minute (4WP Social queue)', '4wp-social' ),
			);
		}

		return $schedules;
	}

	/**
	 * (Re)schedule the worker.
	 *
	 * @return void
	 */
	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::HOOK ) ) {
			wp_schedule_event( time(), self::SCHEDULE, self::HOOK );
		}
	}

	/**
	 * Plugin deactivation.
	 *
	 * @return void
	 */
	public static function deactivate(): void {
		wp_clear_scheduled_hook( self::HOOK );
	}

	/**
	 * Cron callback.
	 *
	 * @return void
	 */
	public static function run( int $job_id = 0 ): void {
		// Off production nothing goes out on its own: only "Run now" / "Check now" on one job.
		if ( 0 === $job_id && ! self::auto_publish() ) {
			return;
		}
		if ( get_transient( self::LOCK ) ) {
			return;
		}
		set_transient( self::LOCK, 1, 10 * MINUTE_IN_SECONDS );

		try {
			if ( function_exists( 'set_time_limit' ) ) {
				set_time_limit( 0 ); // phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged -- Large uploads.
			}

			$service = new Posting_Service();
			$repo    = new Job_Repository();
			if ( $job_id > 0 ) {
				$job = $repo->find( $job_id );
				if ( $job && in_array( (string) $job->status, array( Job_Repository::QUEUED, Job_Repository::PROCESSING ), true ) ) {
					$service->run( $job );
				}
				return;
			}

			$ran     = array();
			$expired = array();
			$waiting = 0;
			foreach ( $repo->due( self::SCAN ) as $job ) {
				// A job stuck in "processing" is closed first: it must not hold a place in the queue.
				if ( $service->expire_stale( $job ) ) {
					$expired[] = (int) $job->id;
					continue;
				}
				// Approval decides whether a job starts. A job already on the platform (processing) is always checked.
				if ( Job_Repository::QUEUED === (string) $job->status && ! Job_Repository::is_approved( $job ) ) {
					++$waiting; // Held or waiting in 4WP Planner; the next job gets its turn.
					continue;
				}
				$service->run( $job );
				$ran[] = (int) $job->id;
				if ( count( $ran ) >= self::BATCH ) {
					break;
				}
			}
			self::record( $ran, $expired, $waiting );
		} finally {
			delete_transient( self::LOCK );
		}
	}

	/**
	 * Remember this run: heartbeat always, a log line only when something happened.
	 *
	 * @param array<int, int> $ran     Job ids sent.
	 * @param array<int, int> $expired Job ids closed as stuck.
	 * @param int             $waiting Due jobs passed over (not approved).
	 */
	private static function record( array $ran, array $expired, int $waiting ): void {
		$now = time();
		update_option(
			self::HEARTBEAT,
			array(
				'at'      => $now,
				'ran'     => count( $ran ),
				'expired' => count( $expired ),
				'waiting' => $waiting,
			),
			false
		);
		if ( ! $ran && ! $expired ) {
			return;
		}
		$repo  = new Job_Repository();
		$lines = array();
		foreach ( $ran as $id ) {
			$job     = $repo->find( $id );
			$lines[] = array(
				'job'      => $id,
				'action'   => 'run',
				'platform' => $job ? (string) $job->platform : '',
				'post_id'  => $job ? (int) $job->post_id : 0,
				'status'   => $job ? (string) $job->status : '',
				'message'  => $job ? wp_strip_all_tags( (string) $job->message ) : '',
			);
		}
		foreach ( $expired as $id ) {
			$job     = $repo->find( $id );
			$lines[] = array(
				'job'      => $id,
				'action'   => 'expired',
				'platform' => $job ? (string) $job->platform : '',
				'post_id'  => $job ? (int) $job->post_id : 0,
				'status'   => $job ? (string) $job->status : '',
				'message'  => '',
			);
		}
		$log = get_option( self::LOG, array() );
		$log = is_array( $log ) ? $log : array();
		array_unshift(
			$log,
			array(
				'at'      => $now,
				'waiting' => $waiting,
				'jobs'    => $lines,
			)
		);
		update_option( self::LOG, array_slice( $log, 0, self::LOG_SIZE ), false );
	}

	/**
	 * Whether the queue publishes on its own: production only (filter forwp_social_auto_publish overrides).
	 */
	public static function auto_publish(): bool {
		/**
		 * Let the queue publish without a manual run.
		 *
		 * @param bool $auto True on production.
		 */
		return (bool) apply_filters( 'forwp_social_auto_publish', 'production' === wp_get_environment_type() );
	}
}
