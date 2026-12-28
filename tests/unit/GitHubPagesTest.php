<?php
/**
 * GitHub Pages adapter: address from the series, file lookup, Jekyll document.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Api\GitHub_Pages_Client;
use ForWP\Social\Auth\GitHub_Pages_Account;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapter_Registry;
use ForWP\Social\Modules\Posting\Adapters\GitHub_Pages_Adapter;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * @covers \ForWP\Social\Api\GitHub_Pages_Client
 * @covers \ForWP\Social\Auth\GitHub_Pages_Account
 * @covers \ForWP\Social\Modules\Posting\Adapters\GitHub_Pages_Adapter
 */
class GitHubPagesTest extends TestCase {

	protected function setUp(): void {
		forwp_social_tests_reset();
		Adapter_Registry::reset();
	}

	private static function package( array $fields, string $series = 'WordPress Database Course', array $data = array() ): Media_Package {
		return new Media_Package(
			array_merge(
				array(
					'title'       => 'Module 1: "Twelve" tables',
					'description' => 'D',
					'tags'        => array( 'wordpress', 'mysql' ),
					'article'     => array(
						'body'          => 'Body',
						'canonical_url' => 'https://4wp.dev/modules/m1/',
						'series'        => $series,
						'fields'        => $fields,
					),
				),
				$data
			)
		);
	}

	public function test_is_an_api_article_platform_by_default(): void {
		$this->assertTrue( Adapter_Registry::is_article( 'github.io' ) );
	}

	/**
	 * @dataProvider places
	 */
	public function test_series_is_the_folder( array $fields, string $series, string $permalink, string $file ): void {
		$place = GitHub_Pages_Adapter::place( self::package( $fields, $series ), 'post-slug' );
		$this->assertSame( $permalink, $place['permalink'] );
		$this->assertSame( $file, $place['folder'] . $place['file'] );
	}

	public static function places(): array {
		$s = 'WordPress Database Course';
		return array(
			'introduction' => array( array( 'part' => '0', 'nav' => 'Introduction' ), $s, '/wordpress-database-course/', '_posts/wordpress-database-course/index' ),
			'module'       => array( array( 'part' => '1', 'nav' => 'Module 1' ), $s, '/wordpress-database-course/module-1/', '_posts/wordpress-database-course/module-1' ),
			'own slug'     => array( array( 'part' => '1', 'nav' => 'Module 1', 'slug' => 'tables' ), $s, '/wordpress-database-course/tables/', '_posts/wordpress-database-course/tables' ),
			'series only'  => array( array(), $s, '/wordpress-database-course/post-slug/', '_posts/wordpress-database-course/post-slug' ),
			'no series'    => array( array( 'part' => '0', 'nav' => 'Module 1' ), '', '/post-slug/', '_posts/post-slug' ),
		);
	}

	public function test_finds_the_same_article_whatever_its_date(): void {
		$place = GitHub_Pages_Adapter::place( self::package( array( 'nav' => 'Module 1' ) ), '' );
		$paths = array( '_posts/wordpress-database-course/2026-12-31-module-10.md', '_posts/other/2026-12-31-module-1.md', '_posts/wordpress-database-course/2026-12-31-module-1.md' );
		$this->assertSame( $paths[2], GitHub_Pages_Adapter::find( $paths, '', $place ) );
		$this->assertSame( '', GitHub_Pages_Adapter::find( $paths, 'docs/', $place ) );
	}

	public function test_document_has_safe_front_matter_and_keeps_the_date(): void {
		$package = self::package( array( 'part' => '1', 'nav' => 'Module 1', 'subtitle' => '140 tables' ) );
		$text    = GitHub_Pages_Adapter::document( $package, GitHub_Pages_Adapter::place( $package, '' ), '2026-12-31 13:30:00 +0000', '/assets/covers/c.jpg' );
		$this->assertStringContainsString( 'title: "Module 1: \"Twelve\" tables"', $text );
		$this->assertStringContainsString( "part: 1\n", $text );
		$this->assertStringContainsString( 'series_title: "WordPress Database Course"', $text );
		$this->assertStringContainsString( 'canonical_url: "https://4wp.dev/modules/m1/"', $text );
		$this->assertStringContainsString( 'tags: ["wordpress","mysql"]', $text );
		$this->assertStringNotContainsString( 'raw', $text );
		$this->assertStringNotContainsString( 'published', $text );
		$this->assertSame( '2026-12-31 13:30:00 +0000', GitHub_Pages_Adapter::date_of( $text, 'x' ) );
		$this->assertSame( 'x', GitHub_Pages_Adapter::date_of( "---\ntitle: a\n---\ndate: 2020-01-01\n", 'x' ) );
	}

	public function test_private_is_hidden_and_liquid_in_code_is_not_run(): void {
		$package = self::package( array(), 'S', array( 'privacy' => 'private', 'article' => array( 'body' => 'Use {{ name }}' ) ) );
		$text    = GitHub_Pages_Adapter::document( $package, GitHub_Pages_Adapter::place( $package, 'p' ), 'd', '' );
		$this->assertStringContainsString( "published: false\n---", $text );
		$this->assertStringContainsString( "{% raw %}\nUse {{ name }}\n{% endraw %}", $text );
	}

	public function test_repository_name(): void {
		foreach ( array( '4wpdev/4wpdev.github.io', 'https://github.com/4wpdev/4wpdev.github.io.git', 'git@github.com:4wpdev/4wpdev.github.io.git', 'https://github.com/4wpdev/4wpdev.github.io/' ) as $input ) {
			$this->assertSame( '4wpdev/4wpdev.github.io', GitHub_Pages_Account::repo_name( $input ) );
		}
		$this->assertSame( '', GitHub_Pages_Account::repo_name( 'https://example.com/a/b' ) );
		$this->assertSame( '', GitHub_Pages_Account::repo_name( '4wpdev' ) );
	}

	public function test_blob_sha_is_the_sha_of_git(): void {
		$this->assertSame( 'ce013625030ba8dba906f756967f9e9ca394464a', GitHub_Pages_Client::blob_sha( "hello\n" ) );
	}

	public function test_what_is_retried(): void {
		$error = static fn( int $status, bool $limited = false ): WP_Error => new WP_Error( 'e', 'm', array( 'status' => $status, 'rate_limited' => $limited ) );
		$this->assertTrue( GitHub_Pages_Adapter::is_retryable( $error( 502 ) ) );
		$this->assertTrue( GitHub_Pages_Adapter::is_retryable( $error( 422 ) ) );
		$this->assertTrue( GitHub_Pages_Adapter::is_retryable( $error( 403, true ) ) );
		$this->assertFalse( GitHub_Pages_Adapter::is_retryable( $error( 403 ) ) );
		$this->assertFalse( GitHub_Pages_Adapter::is_retryable( $error( 401 ) ) );
	}
}
