<?php
/**
 * Tumblr adapter and OAuth pure logic.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Auth\Tumblr_OAuth_Provider;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapters\Tumblr_Adapter;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Posting\Adapters\Tumblr_Adapter
 * @covers \ForWP\Social\Auth\Tumblr_OAuth_Provider
 */
class TumblrTest extends TestCase {

	public function test_post_is_text_then_link_card_and_trailing_link_leaves_the_text(): void {
		$package = new Media_Package(
			array(
				'title'       => 'Title',
				'description' => "Нова стаття про WP-CLI\n\nhttps://4wp.dev/a/",
				'tags'        => array( '#WordPress', 'wp-cli', 'wordpress' ),
			)
		);
		$post    = Tumblr_Adapter::build_post( $package, 'https://4wp.dev/a/', array() );

		$this->assertSame( 'published', $post['state'] );
		$this->assertSame( 'Нова стаття про WP-CLI', $post['content'][0]['text'] );
		$this->assertSame(
			array(
				'type' => 'link',
				'url'  => 'https://4wp.dev/a/',
			),
			$post['content'][1]
		);
		$this->assertSame( 'WordPress,wp-cli', $post['tags'] );
		$this->assertSame( 'https://4wp.dev/a/', $post['source_url'] );
	}

	public function test_image_block_sits_between_text_and_link(): void {
		$package = new Media_Package( array( 'title' => 'Cover title' ) );
		$media   = array(
			'type'       => 'image/png',
			'identifier' => 'cover',
		);
		$post    = Tumblr_Adapter::build_post( $package, 'https://4wp.dev/b/', $media );

		$this->assertSame( array( 'text', 'image', 'link' ), array_column( $post['content'], 'type' ) );
		$this->assertSame( array( $media ), $post['content'][1]['media'] );
		$this->assertSame( 'Cover title', $post['content'][1]['alt_text'] );
	}

	public function test_link_falls_back_to_last_url_of_the_text_and_private_package_stays_private(): void {
		$package = new Media_Package(
			array(
				'description' => 'Read https://4wp.dev/c/',
				'privacy'     => 'unlisted',
			)
		);
		$post    = Tumblr_Adapter::build_post( $package, '', array() );

		$this->assertSame( 'private', $post['state'] );
		$this->assertSame( 'Read', $post['content'][0]['text'] );
		$this->assertSame( 'https://4wp.dev/c/', $post['content'][1]['url'] );
		$this->assertArrayNotHasKey( 'tags', $post );
	}

	public function test_long_text_is_cut_to_the_block_limit(): void {
		$text = Tumblr_Adapter::text( str_repeat( 'я', 5000 ), '' );

		$this->assertSame( Tumblr_Adapter::TEXT_MAX, mb_strlen( $text ) );
		$this->assertStringEndsWith( '…', $text );
	}

	public function test_blog_key_accepts_name_url_hostname_and_uuid(): void {
		$this->assertSame( 'myblog', Tumblr_OAuth_Provider::blog_key( 'https://MyBlog.tumblr.com/' ) );
		$this->assertSame( 'myblog', Tumblr_OAuth_Provider::blog_key( 'myblog.tumblr.com' ) );
		$this->assertSame( 'myblog', Tumblr_OAuth_Provider::blog_key( 'https://www.tumblr.com/myblog' ) );
		$this->assertSame( 'blog.example.com', Tumblr_OAuth_Provider::blog_key( 'https://blog.example.com/post/1' ) );
		$this->assertSame( 't:abc', Tumblr_OAuth_Provider::blog_key( 't:ABC' ) );
		$this->assertSame( '', Tumblr_OAuth_Provider::blog_key( '  ' ) );
	}

	public function test_pick_blog_primary_by_default_or_the_named_one(): void {
		$blogs = array(
			array(
				'name' => 'side',
				'url'  => 'https://side.tumblr.com/',
			),
			array(
				'name'    => 'main',
				'url'     => 'https://main.tumblr.com/',
				'primary' => true,
			),
		);

		$this->assertSame( 'main', Tumblr_OAuth_Provider::pick_blog( $blogs, '' )['name'] );
		$this->assertSame( 'side', Tumblr_OAuth_Provider::pick_blog( $blogs, 'https://side.tumblr.com' )['name'] );
		$this->assertSame( array( 'name' => 'other' ), Tumblr_OAuth_Provider::pick_blog( $blogs, 'other' ) );
	}

	public function test_normalize_keeps_refresh_token_and_expiry(): void {
		$tokens = Tumblr_OAuth_Provider::normalize(
			array(
				'access_token'  => 'a',
				'refresh_token' => 'r',
				'expires_in'    => 2520,
				'scope'         => 'write offline_access',
			)
		);

		$this->assertSame( 'r', $tokens['refresh_token'] );
		$this->assertEqualsWithDelta( time() + 2520, $tokens['expires_at'], 2 );
		$this->assertSame( 'a', Tumblr_OAuth_Provider::normalize( array( 'access_token' => 'a', 'expires_in' => 60 ) )['refresh_token'] );
	}
}
