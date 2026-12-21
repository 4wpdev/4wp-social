<?php
/**
 * Mastodon adapter and account pure logic.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Auth\Mastodon_Account;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapter_Registry;
use ForWP\Social\Modules\Posting\Adapters\Mastodon_Adapter;
use ForWP\Social\Modules\Posting\Platform_Registry;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Posting\Adapters\Mastodon_Adapter
 * @covers \ForWP\Social\Auth\Mastodon_Account
 */
class MastodonTest extends TestCase {

	protected function setUp(): void {
		forwp_social_tests_reset();
	}

	private static function text( string $description, array $tags = array(), string $link = 'https://4wp.dev/a/' ): string {
		return Mastodon_Adapter::text(
			new Media_Package(
				array(
					'title'       => 'Title',
					'description' => $description,
					'tags'        => $tags,
				)
			),
			$link
		);
	}

	public function test_ready_text_is_sent_as_is(): void {
		$text = "Six cases: https://4wp.dev/di/\n\n#WordPress #PHP";

		$this->assertSame( $text, self::text( $text, array( 'other' ) ) );
	}

	public function test_link_and_package_tags_are_added_when_missing(): void {
		$this->assertSame( "Hello\n\nhttps://4wp.dev/a/\n\n#WordPress #WpCli", self::text( 'Hello', array( '#WordPress', 'wp-cli', 'wordpress', '2026' ) ) );
		$this->assertSame( "Hello\n\nhttps://4wp.dev/a/\n\n#PHP", self::text( "Hello\n\n#PHP", array( 'other' ) ) );
		$this->assertSame( "Title\n\nhttps://4wp.dev/a/", self::text( '' ) );
	}

	public function test_url_counts_as_23_characters(): void {
		$this->assertSame( 23, Mastodon_Adapter::length( 'https://4wp.dev/' . str_repeat( 'a', 300 ) ) );
		$this->assertSame( 25, Mastodon_Adapter::length( '(https://4wp.dev/a).' ) - 1 );

		$text = str_repeat( 'я', 475 ) . "\n\nhttps://4wp.dev/" . str_repeat( 'a', 300 );
		$this->assertSame( $text, self::text( $text ) );
	}

	public function test_long_text_keeps_link_and_a_hashtag(): void {
		$text = self::text( str_repeat( 'слово ', 200 ) . "\n\nhttps://4wp.dev/di/\n\n#WordPress #PHP" );

		$this->assertLessThanOrEqual( Mastodon_Adapter::TEXT_MAX, Mastodon_Adapter::length( $text ) );
		$this->assertStringEndsWith( "слово…\n\nhttps://4wp.dev/di/\n\n#WordPress", $text );
		$this->assertSame( 1, substr_count( $text, 'https://' ) );
	}

	public function test_visibility(): void {
		$this->assertSame( 'public', Mastodon_Adapter::visibility( 'public' ) );
		$this->assertSame( 'unlisted', Mastodon_Adapter::visibility( 'unlisted' ) );
		$this->assertSame( 'private', Mastodon_Adapter::visibility( 'private' ) );
		$this->assertSame( 'private', Mastodon_Adapter::visibility( '' ) );
	}

	public function test_instance(): void {
		$this->assertSame( 'https://mastodon.social', Mastodon_Account::normalize_instance( ' https://Mastodon.social/@adovgun ' ) );
		$this->assertSame( 'https://mastodon.social', Mastodon_Account::normalize_instance( 'http://mastodon.social' ) );
		$this->assertSame( '', Mastodon_Account::normalize_instance( 'localhost' ) );
		$this->assertSame( '', Mastodon_Account::normalize_instance( '127.0.0.1' ) );
		$this->assertSame( '', Mastodon_Account::normalize_instance( 'user:pass@host.com' ) );
		$this->assertSame( '', Mastodon_Account::normalize_instance( '' ) );
	}

	public function test_platform_is_registered_and_not_ready_without_a_token(): void {
		$this->assertSame( 'mastodon.social', Platform_Registry::defaults()['mastodon.social']['connector'] );
		$this->assertInstanceOf( Mastodon_Adapter::class, Adapter_Registry::connectors()['mastodon.social'] );
		$this->assertFalse( ( new Mastodon_Adapter() )->is_ready() );
	}
}
