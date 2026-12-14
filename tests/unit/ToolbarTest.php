<?php
/**
 * Toolbar: platform counts of a list.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Modules\Toolbar\Toolbar;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Toolbar\Toolbar
 */
class ToolbarTest extends TestCase {

	public function test_counts_published_and_failed_per_platform(): void {
		$counts = Toolbar::count_platforms(
			array(
				array( 'tiktok.com' => array( 'status' => 'failed' ), 'youtube.com' => array( 'status' => 'published' ) ),
				array( 'youtube.com' => array( 'status' => 'published' ), 'x.com' => array( 'status' => 'planned' ) ),
				array(),
			)
		);

		$this->assertSame( 'youtube.com', array_key_first( $counts ) );
		$this->assertSame( array( 'published' => 2, 'failed' => 0 ), $counts['youtube.com'] );
		$this->assertSame( array( 'published' => 0, 'failed' => 1 ), $counts['tiktok.com'] );
		$this->assertSame( array( 'published' => 0, 'failed' => 0 ), $counts['x.com'] );
	}
}
