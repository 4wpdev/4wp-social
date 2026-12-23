<?php
/**
 * Platforms missing from meta.json reuse the package video.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Modules\Posting\Package_Reader;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Posting\Package_Reader
 */
class PackageReaderTest extends TestCase {

	public function test_borrowed_item_takes_media_but_not_the_copy(): void {
		$snapshot = array(
			'youtube.com' => array(
				'entry'         => array( 'privacy' => 'private' ),
				'copy'          => array( 'title' => 'YouTube title #Shorts' ),
				'video_id'      => 11,
				'captions_id'   => 12,
				'captions_name' => 'clip.en.srt',
				'cover_id'      => 13,
			),
		);

		$this->assertSame(
			array(
				'video_id'      => 11,
				'captions_id'   => 12,
				'captions_name' => 'clip.en.srt',
				'cover_id'      => 13,
				'entry'         => array(),
				'copy'          => array(),
			),
			Package_Reader::borrowed_item( $snapshot )
		);
	}

	public function test_no_video_means_nothing_to_borrow(): void {
		$this->assertNull( Package_Reader::borrowed_item( array() ) );
		$this->assertNull( Package_Reader::borrowed_item( array( 'tiktok.com' => array( 'entry' => array() ) ) ) );
	}

	public function test_what_cannot_go_out_is_blocked_before_the_queue(): void {
		\ForWP\Social\Modules\Posting\Adapter_Registry::reset();
		$api     = array( 'entry' => array( 'mode' => 'api' ), 'copy' => array() );
		$article = array( 'dev.to' => $api, 'bsky.app' => $api, 'facebook.com' => $api );

		$this->assertSame( 'not_declared', Package_Reader::blocked_reason( 'threads.net', $article, 1 ) );
		$this->assertSame( '', Package_Reader::blocked_reason( 'bsky.app', $article, 1 ) );
		$this->assertSame( 'no_video', Package_Reader::blocked_reason( 'tiktok.com', array( 'tiktok.com' => $api ), 1 ) );
		$this->assertSame( 'no_article', Package_Reader::blocked_reason( 'hashnode.com', $article, 1 ) );
		$this->assertSame( '', Package_Reader::blocked_reason( 'facebook.com', $article, 1 ) );
		$this->assertSame( '', Package_Reader::blocked_reason( 'dev.to', $article, 1 ) );

		$video = array( 'youtube.com' => array( 'entry' => array( 'mode' => 'api' ), 'video_id' => 5 ) );
		$this->assertSame( '', Package_Reader::blocked_reason( 'threads.net', $video, 1 ) );
		$this->assertSame( '', Package_Reader::blocked_reason( 'bsky.app', $video, 1 ) );
	}
}
