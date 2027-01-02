<?php
/**
 * Dates from meta.json put API platforms in the queue.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Modules\Posting\Adapters\TikTok_Adapter;
use ForWP\Social\Modules\Posting\Dated_Queue;
use ForWP\Social\Modules\Posting\Package_Reader;
use ForWP\Social\Modules\Posting\Job_Repository;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Posting\Dated_Queue
 */
class DatedQueueTest extends TestCase {

	private const DAY = '2027-01-10T12:00+00:00';

	private int $at;
	private int $now;

	protected function setUp(): void {
		forwp_social_tests_reset();
		$this->at  = strtotime( self::DAY );
		$this->now = $this->at - 86400;
	}

	private function due( array $entry, array $meta, ?int $now = null ): array {
		$entry += array( 'mode' => 'api', 'status' => 'planned', 'run_at' => gmdate( 'c', $this->at ) );
		return Dated_Queue::due( array( 'dev.to' => $entry ), array( 'platforms' => array( 'dev.to' => $meta ) ), $now ?? $this->now );
	}

	private function job( array $options, string $status = 'queued' ): object {
		return (object) array( 'status' => $status, 'options' => json_encode( $options ) );
	}

	public function test_dated_api_platform_is_due(): void {
		$this->assertSame( array( 'dev.to' => array( 'run_at' => $this->at, 'planned' => $this->at ) ), $this->due( array(), array( 'mode' => 'api', 'scheduled_for' => self::DAY ) ) );
	}

	public function test_date_by_hand_is_due_without_meta_date(): void {
		$this->assertSame( array( 'dev.to' => array( 'run_at' => $this->at, 'planned' => 0 ) ), $this->due( array( 'run_at_fixed' => '1' ), array( 'mode' => 'api' ) ) );
	}

	public function test_nothing_without_own_date_or_for_people_or_done(): void {
		$dated = array( 'mode' => 'api', 'scheduled_for' => self::DAY );
		$this->assertSame( array(), $this->due( array(), array( 'mode' => 'api' ) ) );
		$this->assertSame( array(), $this->due( array( 'mode' => 'manual' ), $dated ) );
		foreach ( array( 'published', 'failed', 'cancelled', 'queued' ) as $status ) {
			$this->assertSame( array(), $this->due( array( 'status' => $status ), $dated ), $status );
		}
	}

	public function test_passed_date_never_starts(): void {
		$dated = array( 'mode' => 'api', 'scheduled_for' => self::DAY );
		$this->assertCount( 1, $this->due( array(), $dated, $this->at + 60 ) );
		$this->assertSame( array(), $this->due( array(), $dated, $this->at + 3600 ) );
	}

	public function test_platform_added_after_the_import_is_not_blocked(): void {
		$package  = array(
			'platforms' => array(
				'dev.to'     => array( 'mode' => 'api', 'file' => 'dev.to.md' ),
				'tiktok.com' => array( 'mode' => 'api', 'video' => 'a.mp4' ),
				'x.com'      => array( 'mode' => 'manual' ),
			),
		);
		$snapshot = Dated_Queue::with_declared( array( 'dev.to' => array( 'entry' => array(), 'article_text' => 'saved' ) ), $package );
		$this->assertSame( array( 'dev.to', 'tiktok.com' ), array_keys( $snapshot ) );
		$this->assertSame( 'saved', $snapshot['dev.to']['article_text'] );
		$this->assertSame( '', Package_Reader::blocked_reason( 'tiktok.com', $snapshot, 1 ) );
		$this->assertSame( '', Package_Reader::blocked_reason( 'dev.to', Dated_Queue::with_declared( array(), $package ), 1 ) );
	}

	public function test_job_follows_meta_json(): void {
		$job = $this->job( array( 'planned' => $this->at, 'dated' => 1 ) );
		$day = array( 'mode' => 'api', 'scheduled_for' => self::DAY );
		$do  = fn( $entry, $live = 1 ) => Dated_Queue::change( $job, $entry, $live, $this->now )['do'];
		$this->assertSame( '', $do( $day ) );
		$this->assertSame( 'delete', $do( null ) );
		$this->assertSame( 'delete', $do( array( 'mode' => 'api' ) ) );
		$this->assertSame( 'delete', $do( array( 'mode' => 'manual' ) + $day ) );
		$this->assertSame( 'delete', $do( array( 'status' => 'posted' ) + $day ) );
		$this->assertSame( 'delete', $do( array( 'status' => 'skipped' ) + $day ) );
		$this->assertSame( 'delete', $do( array( 'scheduled_for' => '2027-01-01' ) + $day ) );
		$moved = Dated_Queue::change( $job, array( 'mode' => 'api', 'scheduled_for' => '2027-01-12T12:00+00:00' ), 1, $this->now );
		$this->assertSame( array( 'do' => 'move', 'run_at' => $this->at + 172800, 'planned' => $this->at + 172800 ), $moved );
		$later = Dated_Queue::change( $job, array( 'mode' => 'api', 'scheduled_for' => '2027-01-12T12:00+00:00' ), $this->at + 259200, $this->now );
		$this->assertSame( $this->at + 259200, $later['run_at'] );
	}

	public function test_button_jobs_and_started_jobs_are_left_alone(): void {
		$this->assertSame( '', Dated_Queue::change( $this->job( array( 'dated' => 1 ) ), null, 1, $this->now )['do'] );
		$this->assertSame( '', Dated_Queue::change( $this->job( array( 'planned' => $this->at ), Job_Repository::PROCESSING ), null, 1, $this->now )['do'] );
	}

	public function test_tiktok_default_is_private_and_valid(): void {
		$choice = TikTok_Adapter::default_choice( 'bogus' );
		$this->assertSame( 'SELF_ONLY', $choice['privacy_level'] );
		$this->assertSame( '', TikTok_Adapter::validate_choice( $choice, array( 'privacy_level_options' => array( 'SELF_ONLY' ) ) ) );
		$this->assertSame( 'PUBLIC_TO_EVERYONE', TikTok_Adapter::default_choice( 'PUBLIC_TO_EVERYONE' )['privacy_level'] );
	}
}
