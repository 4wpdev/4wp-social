<?php
/**
 * A date is enough: API platforms with a date go to the queue on their own.
 *
 * @package ForWP\Social
 */

declare(strict_types=1);

namespace ForWP\Social\Modules\Posting;

defined( 'ABSPATH' ) || exit;

/**
 * Keeps one queued job per dated API platform of a package (ADR 0029).
 * A date that has already passed never starts anything: old plans must not go out all at once.
 */
final class Dated_Queue {

	/**
	 * Job option: the "scheduled_for" the job was made for (Unix). Jobs of the button do not have it.
	 */
	public const OPTION = 'planned';

	/**
	 * A date this fresh still counts: the post went live a moment before the sync.
	 */
	public const GRACE = HOUR_IN_SECONDS;

	/**
	 * Bring the queue in line with the dates. Runs after every refresh of the status index.
	 *
	 * @param int                                  $post_id Post id.
	 * @param array<string, array<string, string>> $index   Status index, already refreshed.
	 * @param array<string, mixed>                 $package meta.json data.
	 * @return void
	 */
	public static function sync( int $post_id, array $index, array $package ): void {
		$live = self::live_at( $post_id );
		$jobs = new Job_Repository();
		$now  = time();

		$latest = array();
		foreach ( $jobs->recent( $post_id, 100 ) as $job ) {
			$latest[ (string) $job->platform ] = $latest[ (string) $job->platform ] ?? $job;
		}

		foreach ( $latest as $platform => $job ) {
			$entry  = $package['platforms'][ $platform ] ?? null;
			$change = self::change( $job, is_array( $entry ) ? $entry : null, $live, $now );
			if ( 'delete' === $change['do'] ) {
				$jobs->delete( (int) $job->id );
			} elseif ( 'move' === $change['do'] ) {
				$jobs->update(
					(int) $job->id,
					array(
						'run_at'  => gmdate( 'Y-m-d H:i:s', $change['run_at'] ),
						'options' => (string) wp_json_encode( array_merge( Job_Repository::options( $job ), array( self::OPTION => $change['planned'] ) ) ),
					)
				);
			}
		}

		if ( ! $live ) {
			return;
		}
		$done     = ( new Posting_Service() )->published_map( $post_id );
		$snapshot = self::with_declared( Package_Importer::snapshot( $post_id ), $package );
		$queued   = false;
		foreach ( self::due( $index, $package, $now ) as $platform => $plan ) {
			$active = isset( $latest[ $platform ] ) && in_array( (string) $latest[ $platform ]->status, array( Job_Repository::QUEUED, Job_Repository::PROCESSING ), true );
			if ( $active || isset( $done[ $platform ] ) || ! Adapter_Registry::get( $platform ) || '' !== Package_Reader::blocked_reason( $platform, $snapshot, $post_id ) ) {
				continue;
			}
			$options = array( Job_Repository::DATED => 1 );
			if ( $plan['planned'] ) {
				$options[ self::OPTION ] = $plan['planned'];
			}
			$queued = $jobs->create( $post_id, $platform, $plan['run_at'], Job_Repository::SOURCE_PACKAGE, $options ) > 0 || $queued;
		}
		if ( $queued ) {
			Queue::schedule();
		}
	}

	/**
	 * Platforms added to meta.json after the last import. Their files are imported when the job runs
	 * (Posting_Service::refresh_snapshot()), so here the declared names are enough. Pure.
	 *
	 * @param array<string, array<string, mixed>> $snapshot Saved snapshot.
	 * @param array<string, mixed>                $package  meta.json data.
	 * @return array<string, array<string, mixed>>
	 */
	public static function with_declared( array $snapshot, array $package ): array {
		foreach ( (array) ( $package['platforms'] ?? array() ) as $platform => $entry ) {
			if ( ! is_array( $entry ) || 'api' !== ( $entry['mode'] ?? '' ) ) {
				continue;
			}
			$item = $snapshot[ $platform ] ?? array( 'entry' => $entry );
			foreach ( array( 'video', 'cover' ) as $key ) {
				if ( empty( $item[ $key . '_id' ] ) && ! empty( $entry[ $key ] ) ) {
					$item[ $key . '_id' ] = -1;
				}
			}
			$snapshot[ $platform ] = $item;
		}

		return $snapshot;
	}

	/**
	 * API platforms that wait for their own date: by hand or from meta.json. Pure.
	 *
	 * @param array<string, array<string, string>> $index   Status index.
	 * @param array<string, mixed>                 $package meta.json data.
	 * @param int                                  $now     Unix time.
	 * @return array<string, array{run_at: int, planned: int}> planned = 0 for a date set by hand.
	 */
	public static function due( array $index, array $package, int $now ): array {
		$out = array();
		foreach ( $index as $platform => $entry ) {
			if ( Status_Index::MODE_API !== ( $entry['mode'] ?? '' ) || Status_Index::PLANNED !== ( $entry['status'] ?? '' ) ) {
				continue;
			}
			$fixed    = '1' === (string) ( $entry['run_at_fixed'] ?? '' );
			$declared = $package['platforms'][ $platform ] ?? null;
			$planned  = is_array( $declared ) ? Package_Reader::scheduled_time( $declared ) : 0;
			$run_at   = (int) strtotime( (string) ( $entry['run_at'] ?? '' ) );
			if ( is_array( $declared ) && ( $fixed || $planned ) && $run_at > $now - self::GRACE ) {
				$out[ (string) $platform ] = array(
					'run_at'  => $run_at,
					'planned' => $fixed ? 0 : $planned,
				);
			}
		}

		return $out;
	}

	/**
	 * What a changed meta.json means for a job made here. A job moved by hand stays where it is
	 * until the date in meta.json changes. Pure.
	 *
	 * @param object                    $job   Latest job of the platform.
	 * @param array<string, mixed>|null $entry meta.json entry, null when the platform left the package.
	 * @param int                       $live  Date of the post (Unix), 0 = draft.
	 * @param int                       $now   Unix time.
	 * @return array{do: string, run_at: int, planned: int} do: '' | move | delete.
	 */
	public static function change( object $job, ?array $entry, int $live, int $now ): array {
		$out = array(
			'do'      => '',
			'run_at'  => 0,
			'planned' => 0,
		);
		$was = (int) ( Job_Repository::options( $job )[ self::OPTION ] ?? 0 );
		if ( ! $was || Job_Repository::QUEUED !== (string) $job->status ) {
			return $out;
		}

		$planned = null === $entry ? 0 : Package_Reader::scheduled_time( $entry );
		$off     = null === $entry || 'api' !== ( $entry['mode'] ?? '' ) || in_array( $entry['status'] ?? '', array( 'posted', 'skipped' ), true );
		if ( $off || ! $planned ) {
			$out['do'] = 'delete';
		} elseif ( $planned !== $was ) {
			$run_at = max( $planned, $live );
			$out    = array(
				'do'      => $run_at > $now - self::GRACE ? 'move' : 'delete',
				'run_at'  => $run_at,
				'planned' => $planned,
			);
		}

		return $out;
	}

	/**
	 * Whether the job was made from a date of meta.json.
	 *
	 * @param object $job Job row.
	 */
	public static function is_planned( object $job ): bool {
		return ! empty( Job_Repository::options( $job )[ self::OPTION ] );
	}

	/**
	 * Date of a published or scheduled post, 0 for the rest: a draft starts nothing.
	 *
	 * @param int $post_id Post id.
	 */
	private static function live_at( int $post_id ): int {
		return in_array( get_post_status( $post_id ), array( 'publish', 'future' ), true ) ? (int) get_post_time( 'U', true, $post_id ) : 0;
	}
}
