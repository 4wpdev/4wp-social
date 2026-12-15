<?php
/**
 * GIPHY: upload body, response parsing, file and tag rules.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Api\Giphy_Client;
use ForWP\Social\Modules\Posting\Adapters\Giphy_Adapter;
use PHPUnit\Framework\TestCase;
use WP_Error;

final class GiphyTest extends TestCase {

	public function test_multipart_has_fields_and_file(): void {
		$body = Giphy_Client::multipart( 'B', array( 'api_key' => 'k', 'tags' => 'sdlc,wordpress' ), 'file', 'a.gif', 'image/gif', 'GIF89a' );

		$this->assertStringContainsString( "--B\r\nContent-Disposition: form-data; name=\"api_key\"\r\n\r\nk\r\n", $body );
		$this->assertStringContainsString( "name=\"tags\"\r\n\r\nsdlc,wordpress\r\n", $body );
		$this->assertStringContainsString( "name=\"file\"; filename=\"a.gif\"\r\nContent-Type: image/gif\r\n\r\nGIF89a\r\n", $body );
		$this->assertStringEndsWith( "--B--\r\n", $body );
	}

	public function test_mime_and_accepted_files(): void {
		$this->assertSame( 'image/gif', Giphy_Client::mime( '/x/a.GIF' ) );
		$this->assertSame( 'video/mp4', Giphy_Client::mime( 'a.mp4' ) );
		$this->assertTrue( Giphy_Adapter::is_gif_file( '/x/sdlc.gif' ) );
		$this->assertFalse( Giphy_Adapter::is_gif_file( '/x/cover.png' ) );
		$this->assertFalse( Giphy_Adapter::is_gif_file( '' ) );
	}

	public function test_meta_error_uses_giphy_message(): void {
		$error = Giphy_Client::meta_or_error(
			array( 'code' => 401, 'headers' => array(), 'body' => '', 'json' => array( 'meta' => array( 'status' => 401, 'msg' => 'Unauthorized' ) ) ),
			'fallback'
		);
		$this->assertInstanceOf( WP_Error::class, $error );
		$this->assertSame( 'Unauthorized (HTTP 401)', $error->get_error_message() );
		$this->assertFalse( Giphy_Adapter::is_retryable( $error ) );

		$ok = Giphy_Client::meta_or_error( array( 'code' => 200, 'headers' => array(), 'body' => '', 'json' => array( 'meta' => array( 'status' => 200, 'msg' => 'OK' ) ) ), 'x' );
		$this->assertSame( 'OK', $ok['msg'] );
	}

	public function test_id_url_and_tags(): void {
		$this->assertSame( 'abc123', Giphy_Adapter::id_from( array( 'data' => array( 'id' => 'abc123' ) ) ) );
		$this->assertSame( '', Giphy_Adapter::id_from( array( 'meta' => array() ) ) );
		$this->assertSame( 'https://giphy.com/gifs/abc123', Giphy_Adapter::gif_url( 'abc123' ) );
		$this->assertSame( array( 'SDLC', 'AI agents', 'a b' ), Giphy_Adapter::tags( array( ' SDLC ', 'AI agents', 'SDLC', '', 'a,b' ) ) );
	}
}
