<?php
/**
 * Dailymotion adapter, client and account pure logic.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Api\Dailymotion_Client;
use ForWP\Social\Auth\Dailymotion_Account;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapter_Registry;
use ForWP\Social\Modules\Posting\Adapters\Dailymotion_Adapter;
use ForWP\Social\Modules\Posting\Platform_Registry;
use PHPUnit\Framework\TestCase;

/**
 * @covers \ForWP\Social\Modules\Posting\Adapters\Dailymotion_Adapter
 * @covers \ForWP\Social\Auth\Dailymotion_Account
 * @covers \ForWP\Social\Api\Dailymotion_Client
 */
class DailymotionTest extends TestCase {

	private const LINK = 'https://4wp.dev/a/';

	protected function setUp(): void {
		forwp_social_tests_reset();
	}

	private static function fields( array $data ): array {
		return Dailymotion_Adapter::fields( new Media_Package( array_merge( array( 'title' => 'Title' ), $data ) ), self::LINK, 'https://upload-01.dailymotion.com/files/x' );
	}

	public function test_required_fields_and_cleaned_tags(): void {
		$fields = self::fields( array( 'description' => 'Hello', 'tags' => array( '#WordPress', 'wordpress', ' wp-cli ', '#' ), 'captions_language' => 'en-US' ) );

		$this->assertSame( 'Title', $fields['title'] );
		$this->assertSame( 'public', $fields['visibility'] );
		$this->assertFalse( $fields['is_for_kids'] );
		$this->assertTrue( $fields['can_be_stitched'] );
		$this->assertSame( 'https://upload-01.dailymotion.com/files/x', $fields['source']['file_url'] );
		$this->assertSame( 'Hello<br /><br />' . self::LINK, $fields['description'] );
		$this->assertSame( array( 'wordpress', 'wp-cli' ), $fields['tags'] );
		$this->assertSame( 'en', $fields['language'] );
	}

	public function test_only_public_is_public(): void {
		$this->assertSame( 'private', self::fields( array( 'privacy' => 'unlisted' ) )['visibility'] );
		$this->assertSame( 'private', self::fields( array( 'privacy' => 'private' ) )['visibility'] );
		$this->assertArrayNotHasKey( 'can_be_stitched', self::fields( array( 'privacy' => 'private' ) ) );
		$this->assertSame( 'private', self::fields( array( 'privacy' => '' ) )['visibility'] );
	}

	public function test_limits_keep_the_link(): void {
		$own = "Text https://4wp.dev/di/";
		$this->assertSame( $own, self::fields( array( 'description' => $own ) )['description'] );

		$this->assertSame( 'a &lt; b<br />' . self::LINK, self::fields( array( 'description' => "a < b\n" . self::LINK ) )['description'] );

		$fields = self::fields( array( 'title' => str_repeat( 'я', 300 ), 'description' => str_repeat( 'слово ', 900 ) ) );
		$this->assertSame( Dailymotion_Adapter::TITLE_MAX, mb_strlen( $fields['title'] ) );
		$this->assertLessThanOrEqual( Dailymotion_Adapter::DESCRIPTION_MAX, mb_strlen( $fields['description'] ) );
		$this->assertStringEndsWith( 'слово…<br /><br />' . self::LINK, $fields['description'] );
	}

	public function test_file_goes_only_to_dailymotion(): void {
		$this->assertTrue( Dailymotion_Client::is_own_url( 'https://upload-01.dc3.dailymotion.com/upload?uuid=1' ) );
		$this->assertFalse( Dailymotion_Client::is_own_url( 'http://upload-01.dailymotion.com/upload' ) );
		$this->assertFalse( Dailymotion_Client::is_own_url( 'https://dailymotion.com.example.org/upload' ) );
		$this->assertFalse( Dailymotion_Client::is_own_url( 'https://user@evil.org/.dailymotion.com/' ) );
		$this->assertFalse( Dailymotion_Client::is_own_url( '' ) );
	}

	public function test_channel_choice(): void {
		$one = array( array( 'id' => 'x1', 'name' => 'fourwp' ) );
		$two = array( $one[0], array( 'id' => 'x2', 'name' => 'Other' ) );

		$this->assertSame( 'x1', Dailymotion_Account::pick( $one, '' )['id'] );
		$this->assertNull( Dailymotion_Account::pick( $two, '' ) );
		$this->assertSame( 'x2', Dailymotion_Account::pick( $two, '@other' )['id'] );
		$this->assertSame( 'x2', Dailymotion_Account::pick( $two, 'x2' )['id'] );
		$this->assertNull( Dailymotion_Account::pick( $one, 'missing' ) );
	}

	public function test_platform_is_registered_and_not_ready_without_a_key(): void {
		$this->assertSame( 'dailymotion.com', Platform_Registry::defaults()['dailymotion.com']['connector'] );
		$this->assertInstanceOf( Dailymotion_Adapter::class, Adapter_Registry::connectors()['dailymotion.com'] );
		$this->assertFalse( ( new Dailymotion_Adapter() )->is_ready() );
	}
}
