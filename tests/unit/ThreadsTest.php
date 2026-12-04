<?php
/**
 * Threads adapter pure logic.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapters\Threads_Adapter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Posting\Adapters\Threads_Adapter
 */
class ThreadsTest extends TestCase {

	public function test_short_text_is_kept(): void {
		$package = new Media_Package( array( 'description' => "Нова стаття\n\nhttps://4wp.dev/a/" ) );

		$this->assertSame( "Нова стаття\n\nhttps://4wp.dev/a/", Threads_Adapter::text( $package ) );
	}

	public function test_title_when_description_is_empty(): void {
		$package = new Media_Package( array( 'title' => 'Title only' ) );

		$this->assertSame( 'Title only', Threads_Adapter::text( $package ) );
	}

	public function test_long_text_is_cut_and_keeps_the_trailing_link(): void {
		$url     = 'https://4wp.dev/blog/long-post/';
		$package = new Media_Package( array( 'description' => str_repeat( 'Слово ', 200 ) . "\n\n" . $url ) );
		$text    = Threads_Adapter::text( $package );

		$this->assertLessThanOrEqual( Threads_Adapter::TEXT_MAX, Threads_Adapter::length( $text ) );
		$this->assertStringEndsWith( "…\n\n" . $url, $text );
	}

	public function test_long_text_without_link_is_cut(): void {
		$package = new Media_Package( array( 'description' => str_repeat( 'a', 700 ) ) );
		$text    = Threads_Adapter::text( $package );

		$this->assertSame( Threads_Adapter::TEXT_MAX, mb_strlen( $text ) );
		$this->assertStringEndsWith( '…', $text );
	}

	public function test_emoji_count_as_utf8_bytes(): void {
		$this->assertSame( 4, Threads_Adapter::length( 'abcd' ) );
		$this->assertSame( 5, Threads_Adapter::length( 'a😀' ) );
		$this->assertSame( 4, Threads_Adapter::length( 'Слов' ) );

		$package = new Media_Package( array( 'description' => str_repeat( '😀', 200 ) ) );
		$this->assertLessThanOrEqual( Threads_Adapter::TEXT_MAX, Threads_Adapter::length( Threads_Adapter::text( $package ) ) );
	}

	public function test_last_url_strips_trailing_punctuation(): void {
		$this->assertSame( 'https://4wp.dev/b/', Threads_Adapter::last_url( 'See https://4wp.dev/a/ and https://4wp.dev/b/.' ) );
		$this->assertSame( '', Threads_Adapter::last_url( 'No links here' ) );
	}

	public function test_video_url_only_for_readable_mp4_or_mov(): void {
		$this->assertSame( '', Threads_Adapter::video_url( '' ) );
		$this->assertSame( '', Threads_Adapter::video_url( __FILE__ ) );
		$this->assertSame( '', Threads_Adapter::video_url( '/no/such/file.mp4' ) );
	}
}
