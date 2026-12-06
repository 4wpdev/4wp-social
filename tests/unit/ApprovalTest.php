<?php
/**
 * Queue approval: the queue never waits for a missing or empty 4WP Planner.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Core\Settings;
use ForWP\Social\Modules\Posting\Job_Repository;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Posting\Job_Repository::is_approved
 * @covers \ForWP\Social\Modules\Posting\Job_Repository::approval_required
 */
class ApprovalTest extends TestCase {

	protected function setUp(): void {
		forwp_social_tests_reset();
	}

	private function job( array $options ): object {
		return (object) array(
			'status'  => Job_Repository::QUEUED,
			'options' => json_encode( $options ),
		);
	}

	public function test_auto_mode_lets_undecided_jobs_go(): void {
		$this->assertTrue( Job_Repository::is_approved( $this->job( array( 'privacy' => '' ) ) ) );
		$this->assertFalse( Job_Repository::approval_required() );
	}

	public function test_planner_hold_wins_in_auto_mode(): void {
		$this->assertFalse( Job_Repository::is_approved( $this->job( array( 'approved' => false ) ) ) );
		$this->assertTrue( Job_Repository::is_approved( $this->job( array( 'approved' => true ) ) ) );
	}

	public function test_planner_mode_without_planner_falls_back_to_auto(): void {
		update_option( Settings::OPTION_KEY, array( 'approval' => 'planner' ) );
		if ( defined( 'FWPP_VERSION' ) ) {
			$this->markTestSkipped( 'Planner constant defined in this run.' );
		}
		$this->assertFalse( Job_Repository::approval_required() );
		$this->assertTrue( Job_Repository::is_approved( $this->job( array() ) ) );
	}

	public function test_filter_can_require_approval(): void {
		add_filter( 'forwp_social_require_approval', static fn() => true );
		$this->assertFalse( Job_Repository::is_approved( $this->job( array() ) ) );
		$this->assertTrue( Job_Repository::is_approved( $this->job( array( 'approved' => true ) ) ) );
	}

	public function test_settings_keep_only_known_modes(): void {
		Settings::save( array( 'approval' => 'planner' ) );
		$this->assertSame( 'planner', Settings::get( 'approval' ) );
		Settings::save( array( 'approval' => 'bogus' ) );
		$this->assertSame( 'auto', Settings::get( 'approval' ) );
	}
}
