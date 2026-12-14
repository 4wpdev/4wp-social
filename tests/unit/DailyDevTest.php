<?php
/**
 * daily.dev adapter, account and response parsing: pure logic.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Api\DailyDev_Client;
use ForWP\Social\Auth\DailyDev_Account;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapter_Registry;
use ForWP\Social\Modules\Posting\Adapters\DailyDev_Adapter;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * @covers \ForWP\Social\Api\DailyDev_Client
 * @covers \ForWP\Social\Auth\DailyDev_Account
 * @covers \ForWP\Social\Modules\Posting\Adapters\DailyDev_Adapter
 */
class DailyDevTest extends TestCase {

	protected function setUp(): void {
		forwp_social_tests_reset();
		Adapter_Registry::reset();
	}

	private static function article( string $body ): Media_Package {
		return new Media_Package(
			array(
				'title'   => 'T',
				'privacy' => 'public',
				'article' => array(
					'body'          => $body,
					'canonical_url' => 'https://4wp.dev/a/',
					'main_image'    => 'https://4wp.dev/c.png',
				),
			)
		);
	}

	public function test_is_an_article_platform_that_can_share_links(): void {
		$this->assertTrue( Adapter_Registry::is_article( 'daily.dev' ) );
		$this->assertTrue( Adapter_Registry::accepts_link( 'daily.dev' ) );
		$this->assertFalse( Adapter_Registry::accepts_link( 'dev.to' ) );
	}

	public function test_article_goes_in_full_with_a_link_to_the_original(): void {
		$fields = DailyDev_Adapter::fields( self::article( 'Text' ) );
		$this->assertSame( array( 'title', 'content', 'imageUrl' ), array_keys( $fields ) );
		$this->assertSame( "Text\n\n*Originally published on [4wp.dev](https://4wp.dev/a/).*", $fields['content'] );
		$this->assertSame( 'See https://4wp.dev/a/', DailyDev_Adapter::fields( self::article( 'See https://4wp.dev/a/' ) )['content'] );
	}

	public function test_long_text_and_open_placeholders_stop_publishing(): void {
		$this->assertInstanceOf( WP_Error::class, DailyDev_Adapter::fields( self::article( str_repeat( 'a', 20001 ) ) ) );
		$this->assertInstanceOf( WP_Error::class, DailyDev_Adapter::fields( self::article( '![x]({{media.cover}})' ) ) );
		$this->assertIsArray( DailyDev_Adapter::fields( self::article( '${{ secrets.TOKEN }}' ) ) );
	}

	public function test_video_goes_as_a_link_with_a_short_comment(): void {
		$fields = DailyDev_Adapter::fields(
			new Media_Package(
				array(
					'title'       => 'T',
					'description' => "What it does.\n\nhttps://4wp.dev/video/a/",
					'article'     => array( 'link' => 'https://4wp.dev/video/a/' ),
				)
			)
		);
		$this->assertSame( array( 'url' => 'https://4wp.dev/video/a/', 'commentary' => 'What it does.' ), $fields );
		$this->assertLessThanOrEqual( 250, mb_strlen( DailyDev_Adapter::commentary( str_repeat( 'слово ', 100 ) ) ) );
	}

	public function test_stored_copy_gives_the_post_id(): void {
		$this->assertSame( 'none', DailyDev_Adapter::classify( array() )['type'] );
		$this->assertSame( array( 'type' => 'post', 'id' => 'l4xaj9gms' ), DailyDev_Adapter::classify( array( 'id' => 'l4xaj9gms' ) ) );
		$this->assertSame( array( 'type' => 'post', 'id' => 'txlaevpcn' ), DailyDev_Adapter::classify( array( 'url' => 'https://daily.dev/posts/graphql-to-production-txlaevpcn' ) ) );
		$this->assertSame( array( 'type' => 'pending', 'id' => 'x1' ), DailyDev_Adapter::classify( array( 'id' => 'pending:x1' ) ) );
	}

	public function test_squad_with_api_posting_is_the_default_and_a_choice_is_kept(): void {
		$squads = DailyDev_Client::squads(
			array(
				array( 'squad' => array( 'id' => 'a', 'name' => 'A', 'handle' => 'a' ) ),
				array( 'squad' => array( 'id' => 'b', 'name' => 'B', 'handle' => 'b', 'features' => array( 'apiPosting' => true ) ) ),
				array( 'role' => 'member' ),
			)
		);
		$this->assertCount( 2, $squads );
		$this->assertSame( 'b', DailyDev_Account::pick( $squads, '' ) );
		$this->assertSame( 'a', DailyDev_Account::pick( $squads, 'a' ) );
		$this->assertSame( '', DailyDev_Account::pick( $squads, 'gone' ) );
	}

	public function test_errors_show_the_message_and_only_pauses_retry(): void {
		$error = DailyDev_Client::parse( array( 'code' => 403, 'body' => '', 'json' => array( 'error' => 'forbidden', 'message' => 'No access' ) ) );
		$this->assertSame( 'No access', $error->get_error_message() );
		$this->assertFalse( DailyDev_Adapter::is_retryable( $error ) );
		$this->assertTrue( DailyDev_Adapter::is_retryable( new WP_Error( 'x', 'x', array( 'status' => 429 ) ) ) );
		$this->assertFalse( DailyDev_Adapter::is_retryable( new WP_Error( 'x', 'x', array( 'status' => 502 ) ) ) );
	}
}
