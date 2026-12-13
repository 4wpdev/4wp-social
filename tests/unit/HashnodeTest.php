<?php
/**
 * Hashnode adapter, account and response parsing: pure logic.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Api\Hashnode_Client;
use ForWP\Social\Auth\Hashnode_Account;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapter_Registry;
use ForWP\Social\Modules\Posting\Adapters\Hashnode_Adapter;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * @covers \ForWP\Social\Api\Hashnode_Client
 * @covers \ForWP\Social\Auth\Hashnode_Account
 * @covers \ForWP\Social\Modules\Posting\Adapters\Hashnode_Adapter
 */
class HashnodeTest extends TestCase {

	private const ID = '6a603fb103e2cb323e7851f6';

	protected function setUp(): void {
		forwp_social_tests_reset();
		Adapter_Registry::reset();
	}

	private static function package(): Media_Package {
		return new Media_Package(
			array(
				'title'       => 'T',
				'description' => 'D',
				'privacy'     => 'public',
				'tags'        => array( 'WP' ),
				'article'     => array(
					'body'          => 'B',
					'canonical_url' => 'https://4wp.dev/a/',
					'main_image'    => 'https://4wp.dev/c.png',
				),
			)
		);
	}

	public function test_is_an_api_article_platform_by_default(): void {
		$this->assertTrue( Adapter_Registry::is_article( 'hashnode.com' ) );
	}

	public function test_post_and_draft_use_their_own_cover_and_description_fields(): void {
		$post = Hashnode_Adapter::post_fields( self::package() );
		$this->assertSame( 'B', $post['contentMarkdown'] );
		$this->assertSame( 'https://4wp.dev/a/', $post['originalArticleURL'] );
		$this->assertSame( 'https://4wp.dev/c.png', $post['coverImage'] );
		$this->assertSame( 'D', $post['metaDescription'] );

		$draft = Hashnode_Adapter::draft_fields( self::package() );
		$this->assertSame( array( 'coverImageURL' => 'https://4wp.dev/c.png' ), $draft['coverImageOptions'] );
		$this->assertSame( array( 'description' => 'D' ), $draft['metaTags'] );
		$this->assertArrayNotHasKey( 'coverImage', $draft );
		$this->assertArrayNotHasKey( 'metaDescription', $draft );
	}

	public function test_tags_become_unique_slugs_up_to_fifteen(): void {
		$tags = Hashnode_Adapter::tags( array( 'Web Development', 'web-development', '"PHP"', 'Плагін' ) );
		$this->assertSame( array( 'web-development', 'php' ), array_column( $tags, 'slug' ) );
		$this->assertSame( 'Web Development', $tags[0]['name'] );
		$this->assertCount( 15, Hashnode_Adapter::tags( array_map( 'strval', range( 1, 20 ) ) ) );
	}

	public function test_stored_copy_is_a_post_a_draft_or_a_manual_link(): void {
		$this->assertSame( array( 'type' => 'none', 'id' => '' ), Hashnode_Adapter::classify( array() ) );
		$this->assertSame( array( 'type' => 'post', 'id' => self::ID ), Hashnode_Adapter::classify( array( 'id' => self::ID ) ) );
		$this->assertSame( array( 'type' => 'draft', 'id' => self::ID ), Hashnode_Adapter::classify( array( 'id' => 'draft:' . self::ID ) ) );
		$this->assertSame( 'linked', Hashnode_Adapter::classify( array( 'id' => 'my-article' ) )['type'] );
		$this->assertSame( 'linked', Hashnode_Adapter::classify( array( 'url' => 'https://x.hashnode.dev/a' ) )['type'] );
	}

	public function test_blog_choice_is_kept_and_never_switched_silently(): void {
		$blogs = array(
			array( 'id' => 'a', 'title' => 'A', 'url' => '' ),
			array( 'id' => 'b', 'title' => 'B', 'url' => '' ),
		);
		$this->assertSame( 'a', Hashnode_Account::pick( $blogs, '' ) );
		$this->assertSame( 'b', Hashnode_Account::pick( $blogs, 'b' ) );
		$this->assertSame( '', Hashnode_Account::pick( $blogs, 'gone' ) );
	}

	public function test_graphql_errors_in_a_200_response_are_errors(): void {
		$denied = Hashnode_Client::parse(
			array(
				'code' => 200,
				'body' => '',
				'json' => array(
					'errors' => array( array( 'message' => 'No access', 'extensions' => array( 'code' => 'FORBIDDEN' ) ) ),
					'data'   => null,
				),
			)
		);
		$this->assertInstanceOf( WP_Error::class, $denied );
		$this->assertSame( 'No access', $denied->get_error_message() );
		$this->assertFalse( Hashnode_Adapter::is_retryable( $denied ) );

		$ok = Hashnode_Client::parse( array( 'code' => 200, 'body' => '', 'json' => array( 'data' => array( 'me' => array() ) ) ) );
		$this->assertSame( array( 'me' => array() ), $ok );
	}

	public function test_only_rate_limit_and_server_errors_retry(): void {
		$this->assertTrue( Hashnode_Adapter::is_retryable( new WP_Error( 'x', 'x', array( 'status' => 429 ) ) ) );
		$this->assertTrue( Hashnode_Adapter::is_retryable( new WP_Error( 'x', 'x', array( 'status' => 503 ) ) ) );
		$this->assertTrue( Hashnode_Adapter::is_retryable( new WP_Error( 'x', 'x', array( 'status' => 200, 'code' => 'INTERNAL_SERVER_ERROR' ) ) ) );
		$this->assertFalse( Hashnode_Adapter::is_retryable( new WP_Error( 'http_request_failed', 'timeout' ) ) );
	}
}
