<?php
/**
 * GIF registry: GIF entries of a package, keys, ids already known by platforms.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Tests;

use ForWP\Social\Modules\Gif\Gif_Importer;
use PHPUnit\Framework\TestCase;

final class GifTest extends TestCase {

	private function package(): array {
		return array(
			'media'     => array(
				array( 'id' => 'cover', 'file' => 'cover.png' ),
				array(
					'id'      => 'gif',
					'file'    => 'sdlc-ai-took-build.gif',
					'alt'     => 'An umbrella with seven ribs',
					'series'  => 'methodologies',
					'label'   => 'SDLC',
					'simple'  => 'an umbrella.',
					'serious' => 'SDLC.',
				),
				array( 'id' => 'gif-mp4', 'file' => 'loop.mp4' ),
				array( 'id' => 'gif-2', 'file' => 'sub/Second.GIF', 'series' => array( 'apis', ' ' ) ),
			),
			'platforms' => array(
				'giphy.com' => array( 'cover' => 'sdlc-ai-took-build.gif', 'status' => 'posted', 'id' => 'eiTw', 'url' => 'https://giphy.com/gifs/x-eiTw', 'posted_at' => '2026-12-15T22:32:18+00:00' ),
				'klipy.com' => array( 'cover' => 'sdlc-ai-took-build.gif', 'status' => 'ready', 'url' => null ),
				'x.com'     => array( 'cover' => 'cover.png', 'url' => 'https://x.com/1' ),
			),
		);
	}

	public function test_items_take_only_gif_files(): void {
		$items = Gif_Importer::items( $this->package() );

		$this->assertCount( 2, $items );
		$this->assertSame( 'sdlc-ai-took-build.gif', $items[0]['file'] );
		$this->assertSame( array( 'methodologies' ), $items[0]['series'] );
		$this->assertSame( 'SDLC', $items[0]['label'] );
		$this->assertSame( 'Second.GIF', $items[1]['file'] );
		$this->assertSame( array( 'apis' ), $items[1]['series'] );
		$this->assertSame( array(), Gif_Importer::items( array() ) );
	}

	public function test_key_is_folder_and_file(): void {
		$this->assertSame( 'Methodologies/sdlc/a.gif', Gif_Importer::key( '/Methodologies/sdlc/', 'a.gif' ) );
	}

	public function test_platform_ids_only_for_the_same_file_with_a_link(): void {
		$ids = Gif_Importer::platform_ids( $this->package(), 'sdlc-ai-took-build.gif' );

		$this->assertSame( array( 'giphy.com' ), array_keys( $ids ) );
		$this->assertSame( 'eiTw', $ids['giphy.com']['id'] );
		$this->assertSame( array(), Gif_Importer::platform_ids( $this->package(), 'Second.GIF' ) );
	}

	public function test_merge_never_drops_a_published_state(): void {
		$saved  = array( 'giphy.com' => array( 'id' => 'mine', 'url' => 'https://giphy.com/gifs/mine', 'via' => '4wp-social' ) );
		$merged = Gif_Importer::merge_platforms( $saved, array( 'giphy.com' => array( 'id' => 'other', 'url' => 'https://giphy.com/gifs/other' ) ) );
		$this->assertSame( 'mine', $merged['giphy.com']['id'] );

		$merged = Gif_Importer::merge_platforms( array(), array( 'giphy.com' => array( 'id' => 'eiTw', 'url' => 'u' ) ) );
		$this->assertSame( 'package', $merged['giphy.com']['via'] );
	}

	public function test_copy_tags_from_snapshot(): void {
		$this->assertSame( array( 'SDLC', 'AI' ), Gif_Importer::copy_tags( array( 'giphy.com' => array( 'copy' => array( 'tags' => array( 'SDLC', 'AI' ) ) ) ) ) );
		$this->assertSame( array(), Gif_Importer::copy_tags( array() ) );
	}
}
