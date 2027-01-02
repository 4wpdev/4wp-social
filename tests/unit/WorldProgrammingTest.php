<?php
/**
 * World Programming adapter, response parsing and Markdown → HTML: pure logic.
 *
 * @package ForWP\Social\Tests
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Api\WorldProgramming_Client;
use ForWP\Social\Core\Markdown_Html;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Modules\Posting\Adapter_Registry;
use ForWP\Social\Modules\Posting\Adapters\WorldProgramming_Adapter;
use PHPUnit\Framework\TestCase;
use WP_Error;

/**
 * @covers \ForWP\Social\Api\WorldProgramming_Client
 * @covers \ForWP\Social\Core\Markdown_Html
 * @covers \ForWP\Social\Modules\Posting\Adapters\WorldProgramming_Adapter
 */
class WorldProgrammingTest extends TestCase {

	protected function setUp(): void {
		forwp_social_tests_reset();
		Adapter_Registry::reset();
	}

	private static function article( string $body, string $title = 'T' ): Media_Package {
		return new Media_Package(
			array(
				'title'       => $title,
				'description' => 'D',
				'privacy'     => 'public',
				'article'     => array(
					'body'          => $body,
					'canonical_url' => 'https://4wp.dev/a/',
					'main_image'    => 'https://4wp.dev/c.png',
				),
			)
		);
	}

	public function test_is_an_article_platform(): void {
		$this->assertTrue( Adapter_Registry::is_article( 'worldprogramming.org' ) );
		$this->assertFalse( Adapter_Registry::accepts_link( 'worldprogramming.org' ) );
	}

	public function test_fields_hold_html_cover_and_the_original(): void {
		$fields = WorldProgramming_Adapter::fields( self::article( 'Some **text**' ) );
		$this->assertSame( array( 'title', 'summary', 'body', 'source_url' ), array_keys( $fields ) );
		$this->assertSame( "<p><img src=\"https://4wp.dev/c.png\" alt=\"T\"></p>\n<p>Some <strong>text</strong></p>\n<p><em>Originally published on <a href=\"https://4wp.dev/a/\">4wp.dev</a>.</em></p>", $fields['body'] );
		$this->assertSame( 'https://4wp.dev/a/', $fields['source_url'] );
		$this->assertSame( 180, mb_strlen( WorldProgramming_Adapter::fields( self::article( 'a', str_repeat( 'я', 200 ) ) )['title'] ) );
		$this->assertInstanceOf( WP_Error::class, WorldProgramming_Adapter::fields( self::article( '![x]({{media.cover}})' ) ) );
	}

	public function test_slug_of_the_stored_copy(): void {
		$this->assertSame( '', WorldProgramming_Adapter::slug( array() ) );
		$this->assertSame( 'my-post-b88txl', WorldProgramming_Adapter::slug( array( 'id' => 'my-post-b88txl' ) ) );
		$this->assertSame( 'my-post-b88txl', WorldProgramming_Adapter::slug( array( 'url' => 'https://www.worldprogramming.org/posts/my-post-b88txl' ) ) );
	}

	public function test_response_with_or_without_data(): void {
		$want = array( 'slug' => 'a-1', 'url' => 'https://www.worldprogramming.org/posts/a-1' );
		$this->assertSame( $want, WorldProgramming_Client::item( array( 'slug' => 'a-1' ) ) );
		$this->assertSame( $want, WorldProgramming_Client::item( array( 'data' => array( 'slug' => 'a-1' ) ) ) );
		$this->assertSame( $want, WorldProgramming_Client::item( array(), 'a-1' ) );
		$this->assertInstanceOf( WP_Error::class, WorldProgramming_Client::item( array() ) );
	}

	public function test_errors(): void {
		$error = WorldProgramming_Client::parse( array( 'code' => 422, 'body' => '', 'json' => array( 'message' => 'Title. (and 1 more error)', 'errors' => array( 'title' => array( 'No title.' ), 'body' => array( 'No body.' ) ) ) ) );
		$this->assertSame( 'No title. No body.', $error->get_error_message() );
		$this->assertFalse( WorldProgramming_Adapter::is_retryable( $error ) );
		$this->assertTrue( WorldProgramming_Adapter::is_retryable( new WP_Error( 'x', 'x', array( 'status' => 429 ) ) ) );
		// The post may already exist.
		$this->assertFalse( WorldProgramming_Adapter::is_retryable( new WP_Error( 'x', 'x', array( 'status' => 502 ) ) ) );
	}

	/**
	 * @dataProvider markdown
	 */
	public function test_markdown( string $markdown, string $html ): void {
		$this->assertSame( $html, str_replace( "\n", '', Markdown_Html::convert( $markdown ) ) );
	}

	/**
	 * @return array<string, array{string, string}>
	 */
	public function markdown(): array {
		return array(
			'heading'       => array( '## A `b`', '<h2>A <code>b</code></h2>' ),
			'code'          => array( "```php\n\$a = '<b>' . \"**x**\";\n```", '<pre><code class="language-php">$a = \'&lt;b&gt;\' . &quot;**x**&quot;;</code></pre>' ),
			'list'          => array( "- a\n- **b**\n  - c", '<ul><li>a</li><li><strong>b</strong><ul><li>c</li></ul></li></ul>' ),
			'numbers'       => array( "3. a\n4. b", '<ol start="3"><li>a</li><li>b</li></ol>' ),
			'table'         => array( "| A | `b\\|c` |\n|---|---|\n| 1 | |", '<table><thead><tr><th>A</th><th><code>b|c</code></th></tr></thead><tbody><tr><td>1</td><td></td></tr></tbody></table>' ),
			'names'         => array( 'wp_posts and *my_key* in `wp_*`', '<p>wp_posts and <em>my_key</em> in <code>wp_*</code></p>' ),
			'link'          => array( '[**a** `b`](https://x.y/a_b_c?d=1&e=2)', '<p><a href="https://x.y/a_b_c?d=1&amp;e=2"><strong>a</strong> <code>b</code></a></p>' ),
			'address words' => array( '[https://x.y/a](https://x.y/a)', '<p><a href="https://x.y/a">https://x.y/a</a></p>' ),
			'checklist'     => array( "- [ ] a\n- [x] b", '<ul><li>☐ a</li><li>☑ b</li></ul>' ),
			'bare address'  => array( 'See https://x.y/a_b.', '<p>See <a href="https://x.y/a_b">https://x.y/a_b</a>.</p>' ),
			'script link'   => array( '[a](javascript:alert)', '<p>a</p>' ),
			'quote'         => array( "> a\n> b", '<blockquote><p>ab</p></blockquote>' ),
			'less than'     => array( 'if a < b && c > d', '<p>if a &lt; b &amp;&amp; c &gt; d</p>' ),
			'rule'          => array( "a\n\n---\n\nb", '<p>a</p><hr><p>b</p>' ),
		);
	}
}
