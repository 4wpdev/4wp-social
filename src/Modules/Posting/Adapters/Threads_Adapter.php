<?php
/**
 * Threads: VIDEO, IMAGE or TEXT (with link preview) container → threads_publish (ADR 0009).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Api\Threads_Client;
use ForWP\Social\Auth\Credentials_Store;
use ForWP\Social\Auth\OAuth_Controller;
use ForWP\Social\Auth\Threads_OAuth_Provider;
use ForWP\Social\Auth\Token_Store;
use ForWP\Social\Contracts\Text_Capable_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Asynchronous: publish() creates the container and returns processing; check() publishes it once FINISHED
 * (Threads advises waiting before threads_publish; a VIDEO container stays IN_PROGRESS while Meta processes it).
 * VIDEO when the package video has a public URL, else IMAGE when the cover has one, else TEXT.
 * Threads has no private posts, so only "public" packages are published. CAROUSEL is not supported.
 */
final class Threads_Adapter implements Text_Capable_Interface {

	public const SLUG = Threads_OAuth_Provider::SLUG;

	/**
	 * Post text limit: characters, an emoji counts as its UTF-8 bytes (Threads docs).
	 */
	public const TEXT_MAX = 500;

	public function get_slug(): string {
		return self::SLUG;
	}

	public function get_label(): string {
		return 'Threads';
	}

	public function is_ready(): bool {
		return Credentials_Store::has( self::SLUG ) && OAuth_Controller::instance()->is_connected( self::SLUG );
	}

	public function publish( Media_Package $package ): Publish_Result {
		if ( 'public' !== $package->privacy() ) {
			return Publish_Result::failed( __( 'Threads posts are always public; set privacy to public to post there.', '4wp-social' ), false );
		}

		$client = self::client();
		if ( is_wp_error( $client ) ) {
			return Publish_Result::failed( $client->get_error_message(), false );
		}

		$text      = self::text( $package );
		$video_url = self::video_url( $package->video_path() );
		$image_url = '' === $video_url ? self::image_url( $package->cover_path() ) : '';
		if ( '' !== $video_url ) {
			$params = array(
				'media_type' => 'VIDEO',
				'video_url'  => $video_url,
				'text'       => $text,
			);
		} elseif ( '' !== $image_url ) {
			$params = array(
				'media_type' => 'IMAGE',
				'image_url'  => $image_url,
				'text'       => $text,
			);
		} else {
			$params = array(
				'media_type'      => 'TEXT',
				'text'            => $text,
				'link_attachment' => self::last_url( $text ),
			);
		}

		if ( '' === trim( $text ) && 'TEXT' === $params['media_type'] ) {
			return Publish_Result::failed( __( 'Nothing to post to Threads: the text is empty.', '4wp-social' ), false );
		}

		$container = $client->create_container( $params );
		if ( is_wp_error( $container ) ) {
			return self::error( $container );
		}

		return Publish_Result::processing( $container );
	}

	public function check( string $reference, Media_Package $package ): Publish_Result {
		$client = self::client();
		if ( is_wp_error( $client ) ) {
			return Publish_Result::failed( $client->get_error_message(), false );
		}

		$status = $client->container_status( $reference );
		if ( is_wp_error( $status ) ) {
			return self::error( $status );
		}

		$code = (string) ( $status['status'] ?? '' );
		$next = Instagram_Reels_Adapter::next_step( $code );
		if ( 'failed' === $next ) {
			/* translators: 1: status, 2: details. */
			return Publish_Result::failed( trim( sprintf( __( 'Threads processing %1$s. %2$s', '4wp-social' ), $code, (string) ( $status['error_message'] ?? '' ) ) ), false );
		}
		if ( 'wait' === $next && 'PUBLISHED' !== $code ) {
			return Publish_Result::processing( $reference, $code );
		}

		$media_id = $client->publish( $reference );
		if ( is_wp_error( $media_id ) ) {
			return self::error( $media_id );
		}

		$url = $client->permalink( $media_id );

		return Publish_Result::published( $media_id, '' !== $url ? $url : 'https://www.threads.com/' );
	}

	/**
	 * Text = description (or title), cut to 500 characters; a link at the end is kept.
	 * Tags are not added: Threads allows one topic per post.
	 *
	 * @param Media_Package $package Package.
	 */
	public static function text( Media_Package $package ): string {
		$text = trim( '' !== trim( $package->description() ) ? $package->description() : $package->title() );
		if ( self::length( $text ) <= self::TEXT_MAX ) {
			return $text;
		}

		$url  = self::last_url( $text );
		$tail = '';
		if ( '' !== $url && self::ends_with_url( $text, $url ) && self::length( $url ) < self::TEXT_MAX - 10 ) {
			$tail = "\n\n" . $url;
			$text = rtrim( self::cut( $text, self::length( $text ) - self::length( $url ) ) );
		}

		$room = self::TEXT_MAX - self::length( $tail ) - 1;

		return rtrim( self::cut( $text, $room ) ) . '…' . $tail;
	}

	/**
	 * Last http(s) URL in the text ('' when none).
	 *
	 * @param string $text Text.
	 */
	public static function last_url( string $text ): string {
		if ( ! preg_match_all( '~https?://[^\s<>"]+~u', $text, $m ) ) {
			return '';
		}

		return rtrim( (string) end( $m[0] ), '.,;:!?)' );
	}

	/**
	 * Public URL of a file in the uploads directory ('' when the file is elsewhere or not JPEG / PNG).
	 *
	 * @param string $path Local file path.
	 */
	public static function image_url( string $path ): string {
		return self::uploads_url( $path, '/\.(jpe?g|png)$/i' );
	}

	/**
	 * Public URL of a video in the uploads directory ('' when the file is elsewhere or not MP4 / MOV).
	 *
	 * @param string $path Local file path.
	 */
	public static function video_url( string $path ): string {
		return self::uploads_url( $path, '/\.(mp4|mov)$/i' );
	}

	/**
	 * Public URL of a readable file in the uploads directory whose name matches the pattern ('' otherwise).
	 *
	 * @param string $path    Local file path.
	 * @param string $pattern File name pattern.
	 */
	private static function uploads_url( string $path, string $pattern ): string {
		if ( '' === $path || ! is_readable( $path ) || ! preg_match( $pattern, $path ) ) {
			return '';
		}

		$uploads = wp_get_upload_dir();
		$base    = wp_normalize_path( (string) ( $uploads['basedir'] ?? '' ) );
		$file    = wp_normalize_path( $path );
		if ( '' === $base || 0 !== strpos( $file, trailingslashit( $base ) ) ) {
			return '';
		}

		$parts = array_map( 'rawurlencode', explode( '/', substr( $file, strlen( trailingslashit( $base ) ) ) ) );

		return trailingslashit( (string) $uploads['baseurl'] ) . implode( '/', $parts );
	}

	/**
	 * Client with a valid token.
	 *
	 * @return Threads_Client|WP_Error
	 */
	private static function client() {
		$token = OAuth_Controller::instance()->get_access_token( self::SLUG );

		if ( is_wp_error( $token ) ) {
			return $token;
		}

		return new Threads_Client( $token, (string) ( ( new Token_Store( self::SLUG ) )->get()['user_id'] ?? '' ) );
	}

	/**
	 * API error → result: retry on rate limits and server errors only.
	 *
	 * @param WP_Error $error Error.
	 */
	private static function error( WP_Error $error ): Publish_Result {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;

		return Publish_Result::failed( $error->get_error_message(), 0 === $status || 429 === $status || $status >= 500 );
	}

	/**
	 * @param string $text Text.
	 * @param string $url  URL found in it.
	 */
	private static function ends_with_url( string $text, string $url ): bool {
		$trimmed = rtrim( $text, " \t\n\r\0\x0B.,;:!?)" );

		return substr( $trimmed, -strlen( $url ) ) === $url;
	}

	/**
	 * Length as Threads counts it: 1 per character, UTF-8 bytes per emoji.
	 *
	 * @param string $text Text.
	 */
	public static function length( string $text ): int {
		$total = 0;
		foreach ( self::chars( $text ) as $char ) {
			$total += self::weight( $char );
		}

		return $total;
	}

	/**
	 * First characters of the text that fit the limit (Threads length).
	 *
	 * @param string $text  Text.
	 * @param int    $limit Threads length.
	 */
	private static function cut( string $text, int $limit ): string {
		$out   = '';
		$total = 0;
		foreach ( self::chars( $text ) as $char ) {
			$total += self::weight( $char );
			if ( $total > $limit ) {
				break;
			}
			$out .= $char;
		}

		return $out;
	}

	/**
	 * Emoji (4-byte characters, U+2600–U+27BF, U+FE0F, U+200D) weigh their UTF-8 bytes.
	 *
	 * @param string $char One character.
	 */
	private static function weight( string $char ): int {
		$bytes = strlen( $char );
		if ( 4 === $bytes || preg_match( '/^[\x{2600}-\x{27BF}\x{FE0F}\x{200D}]$/u', $char ) ) {
			return $bytes;
		}

		return 1;
	}

	/**
	 * @param string $text Text.
	 * @return array<int, string>
	 */
	private static function chars( string $text ): array {
		$chars = preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY );

		return is_array( $chars ) ? $chars : str_split( $text );
	}
}
