<?php
/**
 * Tumblr: one NPF post — text + link card to the material + cover image (ADR 0012).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Api\Tumblr_Client;
use ForWP\Social\Auth\Credentials_Store;
use ForWP\Social\Auth\OAuth_Controller;
use ForWP\Social\Auth\Tumblr_OAuth_Provider;
use ForWP\Social\Contracts\Text_Capable_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Synchronous: the post is created in one request. The cover is uploaded (multipart), so the site need not be public.
 * Video is not posted yet (separate ADR).
 */
final class Tumblr_Adapter implements Text_Capable_Interface {

	public const SLUG = Tumblr_OAuth_Provider::SLUG;

	/**
	 * Text block limit, characters (NPF spec).
	 */
	public const TEXT_MAX = 4096;

	/**
	 * Largest cover sent (legacy photo limit in the Tumblr docs; NPF states none).
	 */
	private const IMAGE_MAX_BYTES = 10485760;

	/**
	 * Tumblr error codes worth a retry: daily media / post limits.
	 */
	private const RETRY_CODES = array( 8004, 8023 );

	/**
	 * Platform key.
	 */
	public function get_slug(): string {
		return self::SLUG;
	}

	/**
	 * Human label.
	 */
	public function get_label(): string {
		return 'Tumblr';
	}

	/**
	 * Whether a Tumblr account is connected.
	 */
	public function is_ready(): bool {
		return Credentials_Store::has( self::SLUG ) && OAuth_Controller::instance()->is_connected( self::SLUG );
	}

	/**
	 * Create the post on the chosen blog.
	 *
	 * @param Media_Package $package Package to publish.
	 */
	public function publish( Media_Package $package ): Publish_Result {
		$token = OAuth_Controller::instance()->get_access_token( self::SLUG );
		if ( is_wp_error( $token ) ) {
			return Publish_Result::failed( $token->get_error_message(), false );
		}
		$client = new Tumblr_Client( $token );

		$user = $client->user_info();
		if ( is_wp_error( $user ) ) {
			return self::error( $user );
		}
		$blog = Tumblr_OAuth_Provider::pick_blog( (array) ( $user['blogs'] ?? array() ), Credentials_Store::extra( self::SLUG, 'blog' ) );
		$id   = (string) ( $blog['uuid'] ?? '' );
		$id   = '' !== $id ? $id : (string) ( $blog['name'] ?? '' );
		if ( '' === $id ) {
			return Publish_Result::failed( __( 'The connected Tumblr account has no blog.', '4wp-social' ), false );
		}

		$link  = (string) get_permalink( $package->post_id() );
		$image = self::image_path( $package->cover_path() );
		$post  = self::build_post( $package, $link, '' !== $image ? self::image_media( $image ) : array() );
		if ( array() === $post['content'] ) {
			return Publish_Result::failed( __( 'Nothing to post to Tumblr: no text, link or image.', '4wp-social' ), false );
		}

		$post_id = $client->create_post( $id, $post, '' !== $image ? array( 'cover' => $image ) : array() );
		if ( is_wp_error( $post_id ) ) {
			return self::error( $post_id );
		}

		$url = $client->post_url( $id, $post_id );
		if ( '' === $url ) {
			$base = (string) ( $blog['url'] ?? '' );
			$url  = '' !== $base ? trailingslashit( $base ) . 'post/' . $post_id : 'https://www.tumblr.com/' . rawurlencode( (string) ( $blog['name'] ?? $id ) );
		}

		return Publish_Result::published( $post_id, $url );
	}

	/**
	 * Nothing is asynchronous: a stored reference is already the post ID.
	 *
	 * @param string        $reference Post ID.
	 * @param Media_Package $package   Package.
	 */
	public function check( string $reference, Media_Package $package ): Publish_Result {
		return Publish_Result::published( $reference, '' );
	}

	/**
	 * NPF body. Pure.
	 *
	 * @param Media_Package        $package Package.
	 * @param string               $link    Material URL ('' = last URL of the text).
	 * @param array<string, mixed> $media   Image media object ([] = no image).
	 * @return array{content: array<int, array<string, mixed>>, state: string, tags?: string, source_url?: string}
	 */
	public static function build_post( Media_Package $package, string $link, array $media ): array {
		$text = trim( '' !== trim( $package->description() ) ? $package->description() : $package->title() );
		$link = '' !== $link ? $link : Threads_Adapter::last_url( $text );
		$text = self::text( $text, $link );

		$content = array();
		if ( '' !== $text ) {
			$content[] = array(
				'type' => 'text',
				'text' => $text,
			);
		}
		if ( $media ) {
			$content[] = array(
				'type'     => 'image',
				'media'    => array( $media ),
				'alt_text' => mb_substr( $package->title(), 0, self::TEXT_MAX ),
			);
		}
		if ( '' !== $link ) {
			$content[] = array(
				'type' => 'link',
				'url'  => $link,
			);
		}

		$post = array(
			'content' => $content,
			'state'   => 'public' === $package->privacy() ? 'published' : 'private',
		);
		$tags = self::tags( $package->tags() );
		if ( '' !== $tags ) {
			$post['tags'] = $tags;
		}
		if ( '' !== $link ) {
			$post['source_url'] = $link;
		}

		return $post;
	}

	/**
	 * Text without the trailing link (it becomes the link card), cut to the block limit.
	 *
	 * @param string $text Text.
	 * @param string $link Link shown as a card.
	 */
	public static function text( string $text, string $link ): string {
		$text = trim( $text );
		if ( '' !== $link ) {
			$trimmed = rtrim( $text, " \t\n\r\0\x0B.,;:!?)" );
			if ( substr( $trimmed, -strlen( $link ) ) === $link ) {
				$text = rtrim( substr( $trimmed, 0, -strlen( $link ) ) );
			}
		}
		if ( mb_strlen( $text ) > self::TEXT_MAX ) {
			$text = rtrim( mb_substr( $text, 0, self::TEXT_MAX - 1 ) ) . '…';
		}

		return $text;
	}

	/**
	 * Package tags → Tumblr "tags" (comma separated, no #, no commas inside).
	 *
	 * @param array<int, string> $tags Tags.
	 */
	public static function tags( array $tags ): string {
		$out = array();
		foreach ( $tags as $tag ) {
			$tag = trim( str_replace( ',', ' ', ltrim( trim( (string) $tag ), '#' ) ) );
			if ( '' !== $tag && ! isset( $out[ strtolower( $tag ) ] ) ) {
				$out[ strtolower( $tag ) ] = $tag;
			}
		}

		return implode( ',', array_values( $out ) );
	}

	/**
	 * Readable JPEG / PNG / GIF cover within the size limit ('' otherwise).
	 *
	 * @param string $path Local path.
	 */
	public static function image_path( string $path ): string {
		if ( '' === $path || ! is_readable( $path ) || ! preg_match( '/\.(jpe?g|png|gif)$/i', $path ) ) {
			return '';
		}

		return (int) filesize( $path ) <= self::IMAGE_MAX_BYTES ? $path : '';
	}

	/**
	 * NPF media object for an uploaded file.
	 *
	 * @param string $path Local path.
	 * @return array<string, mixed>
	 */
	private static function image_media( string $path ): array {
		$size  = function_exists( 'getimagesize' ) ? @getimagesize( $path ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Unreadable image falls back to no size.
		$media = array(
			'type'       => (string) ( wp_check_filetype( $path )['type'] ?? 'image/jpeg' ),
			'identifier' => 'cover',
		);
		if ( is_array( $size ) ) {
			$media['width']  = (int) $size[0];
			$media['height'] = (int) $size[1];
		}

		return $media;
	}

	/**
	 * API error → result: retry on network errors, 429, 5xx and daily limits.
	 *
	 * @param WP_Error $error Error.
	 */
	private static function error( WP_Error $error ): Publish_Result {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
		$code   = is_array( $data ) ? (int) ( $data['code'] ?? 0 ) : 0;

		return Publish_Result::failed(
			$error->get_error_message(),
			0 === $status || 429 === $status || $status >= 500 || in_array( $code, self::RETRY_CODES, true )
		);
	}
}
