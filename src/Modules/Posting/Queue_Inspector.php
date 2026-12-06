<?php
/**
 * What is in the publishing queue and why each job waits: for the Queue tab panel, the log button and WP-CLI.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

defined( 'ABSPATH' ) || exit;

/**
 * Read-only view of the queue state.
 */
final class Queue_Inspector {

	public const STATE_NEXT        = 'next';
	public const STATE_POLLING     = 'polling';
	public const STATE_SCHEDULED   = 'scheduled';
	public const STATE_UNPUBLISHED = 'unpublished';
	public const STATE_APPROVAL    = 'approval';
	public const STATE_STUCK       = 'stuck';
	public const STATE_PAUSED      = 'paused';

	/**
	 * Worker silent for longer than this (seconds) = cron is not running.
	 */
	private const CRON_SILENT = 5 * MINUTE_IN_SECONDS;

	/**
	 * Queue health and every open job (queued / processing) with the reason it waits.
	 *
	 * @return array{
	 *   now: int,
	 *   environment: string,
	 *   auto_publish: bool,
	 *   approval_required: bool,
	 *   cron_disabled: bool,
	 *   next_run: int,
	 *   heartbeat: array<string, int>,
	 *   cron_ok: bool,
	 *   counts: array<string, int>,
	 *   jobs: array<int, array<string, mixed>>,
	 *   log: array<int, array<string, mixed>>
	 * }
	 */
	public static function snapshot(): array {
		$now       = time();
		$heartbeat = get_option( Queue::HEARTBEAT, array() );
		$heartbeat = is_array( $heartbeat ) ? $heartbeat : array();
		$log       = get_option( Queue::LOG, array() );
		$auto      = Queue::auto_publish();

		$jobs   = array();
		$counts = array_fill_keys(
			array( self::STATE_NEXT, self::STATE_POLLING, self::STATE_SCHEDULED, self::STATE_UNPUBLISHED, self::STATE_APPROVAL, self::STATE_STUCK, self::STATE_PAUSED ),
			0
		);
		$next   = 0;
		foreach ( ( new Job_Repository() )->open() as $job ) {
			$row = self::describe( $job, $now, $auto );
			if ( self::STATE_NEXT === $row['state'] ) {
				// Only BATCH jobs go out per run; the rest of the ready ones follow in later runs.
				++$next;
				$row['position'] = $next;
			}
			++$counts[ $row['state'] ];
			$jobs[] = $row;
		}

		$last = (int) ( $heartbeat['at'] ?? 0 );

		return array(
			'now'               => $now,
			'environment'       => wp_get_environment_type(),
			'auto_publish'      => $auto,
			'approval_required' => Job_Repository::approval_required(),
			'cron_disabled'     => defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON,
			'next_run'          => (int) wp_next_scheduled( Queue::HOOK ),
			'heartbeat'         => $heartbeat,
			'cron_ok'           => $last > 0 && $last > $now - self::CRON_SILENT,
			'counts'            => $counts,
			'jobs'              => $jobs,
			'log'               => is_array( $log ) ? $log : array(),
		);
	}

	/**
	 * One open job: who it is and why it waits.
	 *
	 * @param object $job  Job row.
	 * @param int    $now  Unix now.
	 * @param bool   $auto Auto-publishing on.
	 * @return array<string, mixed>
	 */
	private static function describe( object $job, int $now, bool $auto ): array {
		$post_id = (int) $job->post_id;
		$status  = (string) get_post_status( $post_id );
		$run_at  = strtotime( (string) $job->run_at . ' UTC' );
		$polling = Job_Repository::PROCESSING === (string) $job->status && '' !== (string) $job->reference;
		$fmt     = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );

		if ( Posting_Service::is_stale( $job ) ) {
			$state  = self::STATE_STUCK;
			$reason = __( 'Stuck in processing for over 2 hours. The next queue run marks it failed; then use Retry.', '4wp-social' );
		} elseif ( Job_Repository::QUEUED === (string) $job->status && ! Job_Repository::is_approved( $job ) ) {
			$state  = self::STATE_APPROVAL;
			$reason = array_key_exists( 'approved', Job_Repository::options( $job ) )
				? __( 'Held in 4WP Planner. The queue passes it over until it is approved again ("Run now" sends it at once).', '4wp-social' )
				: __( 'Waiting for approval in 4WP Planner (approval mode "Planner"). The queue passes it over until it is approved ("Run now" sends it at once).', '4wp-social' );
		} elseif ( ! $polling && 'future' === $status ) {
			$state = self::STATE_SCHEDULED;
			/* translators: %s: publish date. */
			$reason = sprintf( __( 'Post is scheduled: goes out after it is published (%s).', '4wp-social' ), (string) get_the_date( $fmt, $post_id ) );
		} elseif ( ! $polling && 'publish' !== $status ) {
			$state = self::STATE_UNPUBLISHED;
			/* translators: %s: post status. */
			$reason = sprintf( __( 'Post is not published (status "%s"): goes out after it is published.', '4wp-social' ), '' !== $status ? $status : 'deleted' );
		} elseif ( ! $auto ) {
			$state  = self::STATE_PAUSED;
			$reason = __( 'Auto-publishing is off on this site: only "Run now" sends it.', '4wp-social' );
		} elseif ( $run_at > $now ) {
			$state = $polling ? self::STATE_POLLING : self::STATE_SCHEDULED;
			/* translators: %s: date and time. */
			$reason = sprintf( $polling ? __( 'Processing on the platform; next check at %s.', '4wp-social' ) : __( 'Runs at %s.', '4wp-social' ), wp_date( $fmt, $run_at ) );
		} elseif ( $polling ) {
			$state  = self::STATE_POLLING;
			$reason = __( 'Processing on the platform; checked on the next queue run.', '4wp-social' );
		} else {
			$state  = self::STATE_NEXT;
			$reason = __( 'Ready: goes out on one of the next queue runs.', '4wp-social' );
		}

		return array(
			'id'       => (int) $job->id,
			'post_id'  => $post_id,
			'title'    => (string) get_the_title( $post_id ),
			'platform' => (string) $job->platform,
			'status'   => (string) $job->status,
			'attempts' => (int) $job->attempts,
			'run_at'   => $run_at ? $run_at : 0,
			'state'    => $state,
			'reason'   => $reason,
			'message'  => wp_strip_all_tags( (string) $job->message ),
			'position' => 0,
		);
	}

	/**
	 * Plain-text report: copy it, send it, or read it over SSH (wp forwp-social queue).
	 *
	 * @param array<string, mixed>|null $snap Snapshot (built when null).
	 */
	public static function text( ?array $snap = null ): string {
		$snap = $snap ?? self::snapshot();
		$fmt  = 'Y-m-d H:i:s';
		$beat = $snap['heartbeat'];
		$out  = array();

		$out[] = '4WP Social queue — ' . wp_date( $fmt, $snap['now'] ) . ' (' . wp_timezone_string() . ')';
		$out[] = str_repeat( '=', 60 );
		$out[] = 'Environment:        ' . $snap['environment'];
		$out[] = 'Auto-publishing:    ' . ( $snap['auto_publish'] ? 'on' : 'OFF (only "Run now")' );
		$out[] = 'Planner approval:   ' . ( $snap['approval_required'] ? 'required' : 'not required' );
		$out[] = 'WP-Cron:            ' . ( $snap['cron_disabled'] ? 'DISABLE_WP_CRON (server cron must call wp cron event run --due-now)' : 'on page loads' );
		$out[] = 'Worker next run:    ' . ( $snap['next_run'] ? wp_date( $fmt, $snap['next_run'] ) : 'NOT SCHEDULED' );
		$out[] = 'Worker last run:    ' . ( ! empty( $beat['at'] )
			? wp_date( $fmt, (int) $beat['at'] ) . sprintf( ' — sent %d, closed stuck %d, waiting for approval %d', (int) $beat['ran'], (int) $beat['expired'], (int) $beat['waiting'] ) . ( $snap['cron_ok'] ? '' : '  << CRON SILENT' )
			: 'no record yet' );
		$out[] = '';

		$labels = self::labels();
		$out[]  = 'Open jobs: ' . count( $snap['jobs'] );
		foreach ( $snap['counts'] as $state => $n ) {
			if ( $n ) {
				$out[] = sprintf( '  %-28s %d', $labels[ $state ], $n );
			}
		}
		$out[] = '';

		foreach ( $snap['jobs'] as $job ) {
			$out[] = sprintf(
				'#%d  %-14s %-11s run_at %s  post %d "%s"',
				$job['id'],
				$job['platform'],
				$job['status'],
				$job['run_at'] ? wp_date( $fmt, $job['run_at'] ) : '-',
				$job['post_id'],
				$job['title']
			);
			$out[] = '      ' . strtoupper( $labels[ $job['state'] ] ) . ( $job['position'] ? ' #' . $job['position'] : '' ) . ': ' . $job['reason'];
			if ( '' !== $job['message'] ) {
				$out[] = '      last message: ' . $job['message'];
			}
		}

		$out[] = '';
		$out[] = 'Recent worker runs (newest first):';
		if ( ! $snap['log'] ) {
			$out[] = '  none recorded yet';
		}
		foreach ( array_slice( $snap['log'], 0, 20 ) as $entry ) {
			$out[] = '  ' . wp_date( $fmt, (int) $entry['at'] ) . sprintf( '  (waiting for approval: %d)', (int) $entry['waiting'] );
			foreach ( (array) $entry['jobs'] as $line ) {
				$out[] = sprintf( '    %-7s #%d %s post %d → %s %s', $line['action'], $line['job'], $line['platform'], $line['post_id'], $line['status'], $line['message'] );
			}
		}

		return implode( "\n", $out ) . "\n";
	}

	/**
	 * Short state names.
	 *
	 * @return array<string, string>
	 */
	public static function labels(): array {
		return array(
			self::STATE_NEXT        => __( 'Ready to send', '4wp-social' ),
			self::STATE_POLLING     => __( 'Processing on platform', '4wp-social' ),
			self::STATE_SCHEDULED   => __( 'Scheduled', '4wp-social' ),
			self::STATE_UNPUBLISHED => __( 'Post not published', '4wp-social' ),
			self::STATE_APPROVAL    => __( 'Waiting for approval', '4wp-social' ),
			self::STATE_STUCK       => __( 'Stuck', '4wp-social' ),
			self::STATE_PAUSED      => __( 'Auto-publishing off', '4wp-social' ),
		);
	}
}
