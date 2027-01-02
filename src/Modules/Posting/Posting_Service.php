<?php
/**
 * Enqueue, run and finalize publishing jobs.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

use ForWP\Social\Contracts\Media_Source_Interface;
use ForWP\Social\Core\Publish_Result;
use ForWP\Social\Core\Settings;
use ForWP\Social\Modules\Posting\Adapters\TikTok_Adapter;
use ForWP\Social\Auth\DevTo_Account;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Business logic of the Posting module (no hooks here).
 */
final class Posting_Service {

	/**
	 * Post meta: {platform: {id, url, at}}.
	 */
	public const PUBLISHED_META = '_forwp_social_published';

	public const MAX_ATTEMPTS = 3;

	/**
	 * Give up polling after this many seconds.
	 */
	private const PROCESSING_TIMEOUT = 2 * HOUR_IN_SECONDS;

	/**
	 * Seconds between status polls.
	 */
	private const POLL_INTERVAL = MINUTE_IN_SECONDS;

	/**
	 * Seconds between checks while a queued post is still a draft.
	 */
	private const WAIT_INTERVAL = 15 * MINUTE_IN_SECONDS;

	/**
	 * @var Job_Repository
	 */
	private $jobs;

	/**
	 * @var Package_Reader
	 */
	private $reader;

	/**
	 * @var Media_Source_Interface
	 */
	private $post_reader;

	/**
	 * @param Job_Repository|null         $jobs        Repository.
	 * @param Package_Reader|null         $reader      meta.json source.
	 * @param Media_Source_Interface|null $post_reader Post source.
	 */
	public function __construct( ?Job_Repository $jobs = null, ?Package_Reader $reader = null, ?Media_Source_Interface $post_reader = null ) {
		$this->jobs        = $jobs ? $jobs : new Job_Repository();
		$this->reader      = $reader ? $reader : new Package_Reader();
		$this->post_reader = $post_reader ? $post_reader : new Post_Reader();
	}

	/**
	 * Why a platform was not queued, for people.
	 *
	 * @return array<string, string>
	 */
	public static function reasons(): array {
		return array(
			'not_declared'   => __( 'meta.json has no "mode": "api" entry for this platform, and the package has no video to reuse.', '4wp-social' ),
			'no_article'     => __( 'meta.json has no "mode": "api" entry with a text file for this platform.', '4wp-social' ),
			'no_video'       => __( 'no video: this platform publishes only video.', '4wp-social' ),
			'no_adapter'     => __( 'this platform is not available.', '4wp-social' ),
			'already_posted' => __( 'already published.', '4wp-social' ),
			'in_queue'       => __( 'already in the queue.', '4wp-social' ),
		);
	}

	/**
	 * Queue platforms from the post itself (editor button, MCP). Runs on the next cron tick.
	 *
	 * @param int                  $post_id   Post id.
	 * @param array<int, string>   $platforms Platform keys.
	 * @param array<string, mixed> $options   Post_Reader::sanitize() input.
	 * @param bool                 $force     Queue again even if already posted.
	 * @param array<string, int>   $dates     Own start per platform (Unix).
	 * @param array<int, string>   $again     Platforms to queue again even if already posted.
	 * @return array<string, array{job_id: int, skipped: string}>
	 */
	public function enqueue_manual( int $post_id, array $platforms, array $options = array(), bool $force = false, array $dates = array(), array $again = array() ): array {
		$tiktok  = TikTok_Adapter::sanitize_options( (array) ( $options['tiktok'] ?? array() ) );
		$options = Post_Reader::sanitize( $options );
		$video   = $options['video_id'] || ! empty( Post_Reader::saved( $post_id )['video_id'] );
		$done    = $this->published_map( $post_id );
		$report  = array();

		foreach ( $platforms as $platform ) {
			$platform = (string) $platform;
			$reason   = '';

			if ( ! Adapter_Registry::get( $platform ) ) {
				$reason = 'no_adapter';
			} elseif ( Adapter_Registry::is_article( $platform ) ) {
				// Articles come only from a package text file.
				$reason = 'no_article';
			} elseif ( ! $video && ! Adapter_Registry::accepts_image( $platform ) ) {
				$reason = 'no_video';
			} elseif ( ! $force && ! in_array( $platform, $again, true ) && isset( $done[ $platform ] ) ) {
				$reason = 'already_posted';
			} elseif ( $this->has_active_job( $post_id, $platform ) ) {
				$reason = 'in_queue';
			}

			$report[ $platform ] = array(
				'job_id'  => '' === $reason ? $this->jobs->create( $post_id, $platform, self::not_before_publish( $post_id, $dates[ $platform ] ?? time() ), Job_Repository::SOURCE_POST, self::with_date( self::with_tiktok( $options, $platform, $tiktok ), isset( $dates[ $platform ] ) ) ) : 0,
				'skipped' => $reason,
			);
		}

		Queue::schedule();

		return $report;
	}

	/**
	 * Queue every api-mode platform of a post that is not posted yet.
	 *
	 * @param int                     $post_id   Post id.
	 * @param array<int, string>|null $platforms Limit to these keys (null = all api platforms).
	 * @param bool                    $force     Queue again even if already posted.
	 * @param array<string, mixed>    $options   Overrides (privacy).
	 * @param array<string, int>      $dates     Own start per platform (Unix); others start at once.
	 * @param array<int, string>      $again     Platforms to queue again even if already posted.
	 * @param bool                    $delayed   Wait for the meta.json / settings delay (automatic publishing only).
	 * @return array<string, array{job_id: int, skipped: string}>|WP_Error
	 */
	public function enqueue_post( int $post_id, ?array $platforms = null, bool $force = false, array $options = array(), array $dates = array(), array $again = array(), bool $delayed = false ) {
		$package = $this->reader->package( $post_id, true );
		if ( is_wp_error( $package ) ) {
			return $package;
		}
		if ( ! is_array( $package ) ) {
			return new WP_Error( 'forwp_social_no_package', __( 'This post has no meta.json package (or 4WP Drive is inactive).', '4wp-social' ) );
		}

		// Drive does not fire forwp_drive_document_imported on "update existing post": catch up here.
		$importer = new Package_Importer();
		if ( ! $importer->is_current( $post_id, $package ) ) {
			$imported = $importer->import( $post_id );
			if ( is_wp_error( $imported ) ) {
				return $imported;
			}
		}

		$keys     = null === $platforms ? Package_Reader::api_platforms( $package ) : $platforms;
		$due      = time() + ( $delayed ? Package_Reader::delay_seconds( $package ) : 0 );
		$done     = $this->published_map( $post_id );
		$snapshot = Package_Importer::snapshot( $post_id );
		$report   = array();

		foreach ( $keys as $platform ) {
			$entry  = $package['platforms'][ $platform ] ?? null;
			$repeat = $force || in_array( $platform, $again, true );
			// Auto-queue: the date of the platform in meta.json wins over the common delay. The button sends its own dates.
			$own    = $delayed && is_array( $entry ) ? Package_Reader::scheduled_time( $entry ) : 0;
			$run_at = self::not_before_publish( $post_id, $dates[ $platform ] ?? max( $due, $own ) );
			$reason = '';

			if ( ! Adapter_Registry::get( $platform ) ) {
				$reason = 'no_adapter';
			} elseif ( '' !== Package_Reader::blocked_reason( $platform, $snapshot, $post_id ) ) {
				$reason = Package_Reader::blocked_reason( $platform, $snapshot, $post_id );
			} elseif ( ! $repeat && ( isset( $done[ $platform ] ) || 'posted' === ( is_array( $entry ) ? ( $entry['status'] ?? '' ) : '' ) ) ) {
				$reason = 'already_posted';
			} elseif ( $this->has_active_job( $post_id, $platform ) ) {
				$reason = 'in_queue';
			}

			$job_options = array_intersect_key( Post_Reader::sanitize( $options ), array( 'privacy' => true ) );
			$job_options = self::with_tiktok( $job_options, $platform, TikTok_Adapter::sanitize_options( (array) ( $options['tiktok'] ?? array() ) ) );
			$job_options = self::with_devto_account( $job_options, $platform, (string) ( $options['devto_account'] ?? '' ) );
			$job_options = self::with_date( $job_options, isset( $dates[ $platform ] ) );
			$job_id      = '' === $reason ? $this->jobs->create( $post_id, $platform, $run_at, Job_Repository::SOURCE_PACKAGE, $job_options ) : 0;

			$report[ $platform ] = array(
				'job_id'  => $job_id,
				'skipped' => $reason,
			);
		}

		if ( ! empty( array_filter( wp_list_pluck( $report, 'job_id' ) ) ) ) {
			Queue::schedule();
		}

		return $report;
	}

	/**
	 * Run one due job: publish (queued) or poll (processing).
	 *
	 * @param object $job Job row.
	 * @return void
	 */
	public function run( object $job ): void {
		$job_id   = (int) $job->id;
		$platform = (string) $job->platform;
		$post_id  = (int) $job->post_id;
		$adapter  = Adapter_Registry::get( $platform );

		if ( ! $adapter ) {
			$this->fail( $job, Publish_Result::failed( __( 'No adapter is registered for this platform.', '4wp-social' ), false ) );
			return;
		}

		$polling = Job_Repository::PROCESSING === $job->status && '' !== (string) $job->reference;

		$started = (string) ( $job->started_at ?? '' );
		if ( $polling && '' !== $started && strtotime( $started . ' UTC' ) < time() - self::PROCESSING_TIMEOUT ) {
			$this->fail( $job, Publish_Result::failed( __( 'The platform did not finish processing in time.', '4wp-social' ), false ) );
			return;
		}

		// The button may be pressed on a draft or a scheduled post: the copy goes out when the original is live.
		if ( ! $polling && 'publish' !== get_post_status( $post_id ) ) {
			$this->wait_for_publish( $job_id, $post_id );
			return;
		}

		$source  = Job_Repository::SOURCE_POST === (string) ( $job->source ?? '' ) ? $this->post_reader : $this->reader;
		if ( ! $polling && $source === $this->reader ) {
			$this->refresh_snapshot( $post_id );
		}
		$package = $source->build( $post_id, $platform, ! $polling, Job_Repository::options( $job ) );
		if ( is_wp_error( $package ) ) {
			// The package itself is not enough: a retry cannot help.
			$final = in_array( $package->get_error_code(), array( 'forwp_social_not_declared', 'forwp_social_no_video', 'forwp_social_no_article' ), true );
			$this->fail( $job, Publish_Result::failed( $package->get_error_message(), ! $final ) );
			return;
		}
		$tiktok = Job_Repository::options( $job )['tiktok'] ?? array();
		if ( ! $tiktok && TikTok_Adapter::SLUG === $platform && Job_Repository::is_dated( $job ) ) {
			// Nobody was at the post box: the job goes with the defaults of the settings.
			$tiktok = TikTok_Adapter::default_choice( (string) Settings::get( 'tiktok_privacy', 'SELF_ONLY' ) );
		}
		if ( is_array( $tiktok ) && $tiktok ) {
			$package = $package->with( array( 'tiktok' => $tiktok ) );
		}
		$account = (string) ( Job_Repository::options( $job )['devto_account'] ?? '' );
		if ( '' !== $account ) {
			// The profile chosen in the editor wins over meta.json.
			$package = $package->with( array( 'entry' => array_merge( $package->entry(), array( 'account' => $account ) ) ) );
		}

		if ( ! $polling ) {
			$this->jobs->update( $job_id, array( 'started_at' => current_time( 'mysql', true ) ) );
		}

		try {
			$result = $polling ? $adapter->check( (string) $job->reference, $package ) : $adapter->publish( $package );
		} catch ( \Throwable $e ) {
			$result = Publish_Result::failed( $e->getMessage() );
		} finally {
			$package->cleanup();
		}

		if ( $result->is_published() ) {
			$this->finalize( $job, $result );
			return;
		}

		if ( $result->is_processing() ) {
			$this->jobs->update(
				$job_id,
				array(
					'status'    => Job_Repository::PROCESSING,
					'reference' => '' !== $result->reference() ? $result->reference() : (string) $job->reference,
					'message'   => $result->message(),
					'run_at'    => gmdate( 'Y-m-d H:i:s', time() + self::POLL_INTERVAL ),
				)
			);
			return;
		}

		$this->fail( $job, $result );
	}

	/**
	 * A dated job may be older than the last edit of the package: take the current texts and files.
	 * When the hub does not answer, the saved snapshot is used as before.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	private function refresh_snapshot( int $post_id ): void {
		$package  = $this->reader->package( $post_id, true );
		$importer = new Package_Importer();
		// Without the file list an import could replace good texts with empty ones.
		$files = is_array( $package ) ? apply_filters( 'forwp_drive_package_files', null, $post_id ) : null;
		if ( is_array( $package ) && is_array( $files ) && ! $importer->is_current( $post_id, $package ) ) {
			$importer->import( $post_id );
		}
	}

	/**
	 * Keep the job queued until the post is published (scheduled: its date; draft: check again later).
	 *
	 * @param int $job_id  Job id.
	 * @param int $post_id Post id.
	 * @return void
	 */
	private function wait_for_publish( int $job_id, int $post_id ): void {
		$future = 'future' === get_post_status( $post_id ) ? (int) get_post_time( 'U', true, $post_id ) : 0;
		$run_at = max( $future, time() + self::WAIT_INTERVAL );

		$this->jobs->update(
			$job_id,
			array(
				'message' => $future
					/* translators: %s: publish date. */
					? sprintf( __( 'Waiting for the post to be published (%s).', '4wp-social' ), wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $future ) )
					: __( 'Waiting for the post to be published.', '4wp-social' ),
				'run_at'  => gmdate( 'Y-m-d H:i:s', $run_at ),
			)
		);
	}

	/**
	 * Mark published, remember the id on the post and in meta.json.
	 *
	 * @param object         $job    Job row.
	 * @param Publish_Result $result Result.
	 * @return void
	 */
	private function finalize( object $job, Publish_Result $result ): void {
		$post_id   = (int) $job->post_id;
		$platform  = (string) $job->platform;
		$posted_at = gmdate( 'c' );
		$message   = $result->message();

		$map              = $this->published_map( $post_id );
		$map[ $platform ] = array(
			'id'  => $result->remote_id(),
			'url' => $result->remote_url(),
			'at'  => $posted_at,
		);
		update_post_meta( $post_id, self::PUBLISHED_META, $map );

		$synced = apply_filters(
			'forwp_drive_update_package',
			null,
			$post_id,
			array(
				'platforms' => array(
					$platform => array(
						'status'    => 'posted',
						'url'       => $result->remote_url(),
						'id'        => $result->remote_id(),
						'posted_at' => $posted_at,
						'via'       => '4wp-social',
					),
				),
			)
		);
		if ( is_wp_error( $synced ) ) {
			$message = trim( $message . ' meta.json: ' . $synced->get_error_message() );
		}

		$this->jobs->update(
			(int) $job->id,
			array(
				'status'     => Job_Repository::PUBLISHED,
				'remote_id'  => $result->remote_id(),
				'remote_url' => $result->remote_url(),
				'message'    => $message,
			)
		);

		/**
		 * Fires after a post was published on a platform.
		 *
		 * @param int            $post_id  Post id.
		 * @param string         $platform Platform key.
		 * @param Publish_Result $result   Result.
		 */
		do_action( 'forwp_social_published', $post_id, $platform, $result );
	}

	/**
	 * A job left in "processing" longer than the timeout (counted from its start).
	 *
	 * @param object $job Job row.
	 */
	public static function is_stale( object $job ): bool {
		if ( Job_Repository::PROCESSING !== (string) $job->status ) {
			return false;
		}
		$started = (string) ( $job->started_at ?? '' );
		$since   = '' !== $started ? $started : (string) $job->updated_at;

		return strtotime( $since . ' UTC' ) < time() - self::PROCESSING_TIMEOUT;
	}

	/**
	 * Close a job stuck in "processing" (upload interrupted, platform never answered), so it no longer holds the queue.
	 *
	 * @param object $job Job row.
	 * @return bool True when the job was closed.
	 */
	public function expire_stale( object $job ): bool {
		if ( ! self::is_stale( $job ) ) {
			return false;
		}
		$this->fail( $job, Publish_Result::failed( __( 'Stuck in processing for over 2 hours: the upload was interrupted or the platform did not answer. Check the network, then use Retry.', '4wp-social' ), false ) );

		return true;
	}

	/**
	 * Retry with backoff or give up.
	 *
	 * @param object         $job    Job row.
	 * @param Publish_Result $result Failed result.
	 * @return void
	 */
	private function fail( object $job, Publish_Result $result ): void {
		$attempts = (int) $job->attempts + 1;
		$polling  = Job_Repository::PROCESSING === $job->status && '' !== (string) $job->reference;

		if ( $result->is_retryable() && $attempts < self::MAX_ATTEMPTS ) {
			$this->jobs->update(
				(int) $job->id,
				array(
					'status'   => $polling ? Job_Repository::PROCESSING : Job_Repository::QUEUED,
					'attempts' => $attempts,
					'message'  => $result->message(),
					'run_at'   => gmdate( 'Y-m-d H:i:s', time() + 5 * MINUTE_IN_SECONDS * $attempts ),
				)
			);
			return;
		}

		$this->jobs->update(
			(int) $job->id,
			array(
				'status'   => Job_Repository::FAILED,
				'attempts' => $attempts,
				'message'  => $result->message(),
			)
		);

		/**
		 * Fires when a job gives up (hook for 4WP Notifications).
		 *
		 * @param int    $post_id  Post id.
		 * @param string $platform Platform key.
		 * @param string $message  Error text.
		 */
		do_action( 'forwp_social_failed', (int) $job->post_id, (string) $job->platform, $result->message() );
	}

	/**
	 * @param int $post_id Post id.
	 * @return array<string, array{id: string, url: string, at: string}>
	 */
	public function published_map( int $post_id ): array {
		$map = get_post_meta( $post_id, self::PUBLISHED_META, true );

		return is_array( $map ) ? $map : array();
	}

	/**
	 * A scheduled post: the job starts at its publish time, so the calendar shows the real day.
	 *
	 * @param int $post_id Post id.
	 * @param int $run_at  Wanted start (Unix).
	 */
	public static function not_before_publish( int $post_id, int $run_at ): int {
		if ( 'future' !== get_post_status( $post_id ) ) {
			return $run_at;
		}

		return max( $run_at, (int) get_post_time( 'U', true, $post_id ) );
	}

	/**
	 * @param int    $post_id  Post id.
	 * @param string $platform Platform key.
	 */
	private function has_active_job( int $post_id, string $platform ): bool {
		$latest = $this->jobs->latest( $post_id, $platform );

		return $latest && in_array( $latest->status, array( Job_Repository::QUEUED, Job_Repository::PROCESSING ), true );
	}

	/**
	 * Mark a job whose date the author chose.
	 *
	 * @param array<string, mixed> $options Job options.
	 * @param bool                 $dated   Own date.
	 * @return array<string, mixed>
	 */
	private static function with_date( array $options, bool $dated ): array {
		return $dated ? array_merge( $options, array( Job_Repository::DATED => 1 ) ) : $options;
	}

	/**
	 * Add the DEV.to profile or organization chosen in the editor to a DEV.to job.
	 *
	 * @param array<string, mixed> $options  Job options.
	 * @param string               $platform Platform key.
	 * @param string               $account  Username.
	 * @return array<string, mixed>
	 */
	private static function with_devto_account( array $options, string $platform, string $account ): array {
		$account = DevTo_Account::username( $account );
		if ( DevTo_Account::SLUG === $platform && '' !== $account ) {
			$options['devto_account'] = $account;
		}

		return $options;
	}

	/**
	 * Add the author's TikTok choices to a TikTok job.
	 *
	 * @param array<string, mixed> $options  Job options.
	 * @param string               $platform Platform key.
	 * @param array<string, mixed> $tiktok   TikTok_Adapter::sanitize_options() result.
	 * @return array<string, mixed>
	 */
	private static function with_tiktok( array $options, string $platform, array $tiktok ): array {
		if ( TikTok_Adapter::SLUG === $platform && $tiktok ) {
			$options['tiktok'] = $tiktok;
		}

		return $options;
	}
}
