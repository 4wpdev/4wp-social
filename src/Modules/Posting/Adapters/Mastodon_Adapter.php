<?php
/**
 * Mastodon: one status — text with link and hashtags + video or cover image (ADR 0022).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Auth\Mastodon_Account;
use ForWP\Social\Contracts\Text_Capable_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Text and images are published at once. A video is processed by the server first:
 * publish() returns processing with the media ID, check() publishes the status when the video is ready.
 */
final class Mastodon_Adapter implements Text_Capable_Interface {

	public const SLUG = Mastodon_Account::SLUG;

	/**
	 * Status limit, characters; every URL counts as URL_LENGTH (mastodon.social, /api/v2/instance).
	 */
	public const TEXT_MAX   = 500;
	public const URL_LENGTH = 23;

	/**
	 * Hashtags taken from the package when the text has none.
	 */
	private const TAGS_MAX = 5;

	/**
	 * Alt text limit that fits older servers too.
	 */
	private const ALT_MAX = 1500;

	/**
	 * File limits of mastodon.social, bytes.
	 */
	private const IMAGE_MAX_BYTES = 16777216;
	private const VIDEO_MAX_BYTES = 103809024;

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
		return 'Mastodon';
	}

	/**
	 * Whether a Mastodon account is connected.
	 */
	public function is_ready(): bool {
		return Mastodon_Account::is_connected();
	}

	/**
	 * Upload the media, then publish the status.
	 *
	 * @param Media_Package $package Package to publish.
	 */
	public function publish( Media_Package $package ): Publish_Result {
		$image = self::file( $package->cover_path(), '/\.(jpe?g|png|gif|webp)$/i', self::IMAGE_MAX_BYTES );
		$video = '';
		if ( $package->has_video() ) {
			$video = self::file( $package->video_path(), '/\.(mp4|mov|webm)$/i', self::VIDEO_MAX_BYTES );
			if ( '' === $video ) {
				return Publish_Result::failed( __( 'Mastodon takes MP4, MOV or WebM video up to 99 MB.', '4wp-social' ), false );
			}
		}

		$path = '' !== $video ? $video : $image;
		if ( '' === $path ) {
			return self::create( $package, '' );
		}

		$client = Mastodon_Account::client();
		$alt    = mb_substr( $package->title(), 0, self::ALT_MAX );
		$media  = $client->upload( $path, $alt, '' !== $video ? $image : '' );
		// A video without sound is a "gifv" for Mastodon and takes no thumbnail (422): send it without one.
		if ( '' !== $video && '' !== $image && is_wp_error( $media ) && 422 === (int) ( $media->get_error_data()['status'] ?? 0 ) ) {
			$media = $client->upload( $path, $alt );
		}
		if ( is_wp_error( $media ) ) {
			return self::error( $media );
		}

		return $media['ready'] ? self::create( $package, $media['id'] ) : Publish_Result::processing( $media['id'] );
	}

	/**
	 * Publish the status once the uploaded media is processed.
	 *
	 * @param string        $reference Media ID.
	 * @param Media_Package $package   Package (metadata only).
	 */
	public function check( string $reference, Media_Package $package ): Publish_Result {
		$ready = Mastodon_Account::client()->media_ready( $reference );
		if ( is_wp_error( $ready ) ) {
			return self::error( $ready );
		}

		return $ready ? self::create( $package, $reference ) : Publish_Result::processing( $reference );
	}

	/**
	 * Create the status.
	 *
	 * @param Media_Package $package  Package.
	 * @param string        $media_id Uploaded media ('' = none).
	 */
	private static function create( Media_Package $package, string $media_id ): Publish_Result {
		$status = array(
			'status'     => self::text( $package, (string) get_permalink( $package->post_id() ) ),
			'visibility' => self::visibility( $package->privacy() ),
		);
		// Without the media ID: a retry uploads the file again but must not post twice.
		$key = hash( 'sha256', $package->post_id() . '|' . $status['visibility'] . '|' . $status['status'] );
		if ( '' !== $media_id ) {
			$status['media_ids'] = array( $media_id );
		}

		$post = Mastodon_Account::client()->create_status( $status, $key );

		return is_wp_error( $post ) ? self::error( $post ) : Publish_Result::published( $post['id'], $post['url'] );
	}

	/**
	 * Status text within the limit: the text is shortened, the link and hashtags stay. Pure.
	 *
	 * @param Media_Package $package Package.
	 * @param string        $link    Material URL, added when the text has no URL.
	 */
	public static function text( Media_Package $package, string $link ): string {
		$body = trim( '' !== trim( $package->description() ) ? $package->description() : $package->title() );
		$tags = array();
		if ( preg_match( '/(?:^|\n)[ \t]*((?:#[\p{L}\p{N}_]+[ \t]*)+)$/u', $body, $m ) ) {
			$tags = (array) preg_split( '/[ \t]+/', trim( $m[1] ) );
			$body = rtrim( substr( $body, 0, -strlen( $m[0] ) ) );
		} elseif ( ! preg_match( '/(?:^|\s)#\p{L}/u', $body ) ) {
			$tags = self::hashtags( $package->tags() );
		}

		$own = Threads_Adapter::last_url( $body );
		if ( '' === $own && '' !== $link ) {
			$body = trim( $body . "\n\n" . $link );
			$own  = $link;
		}

		// Hashtags give way first, down to one; then the text.
		while ( isset( $tags[1] ) && self::length( self::join( $body, $tags ) ) > self::TEXT_MAX ) {
			array_pop( $tags );
		}
		$text = self::join( $body, $tags );
		if ( self::length( $text ) <= self::TEXT_MAX ) {
			return $text;
		}

		$tail    = self::join( $own, $tags );
		$trimmed = rtrim( $body, " \t\n\r.,;:!?)" );
		if ( '' !== $own && substr( $trimmed, -strlen( $own ) ) === $own ) {
			$body = rtrim( substr( $trimmed, 0, -strlen( $own ) ) );
		}
		$room = self::TEXT_MAX - self::length( $tail ) - 3;
		// Plain characters are cut, so a URL left in the middle can only make the result shorter.
		$body = rtrim( mb_substr( $body, 0, max( 0, $room ) ) );
		// No half of a word or URL at the end.
		$body = (string) preg_replace( '/\s\S*$/u', '', $body );

		return trim( $body . "…\n\n" . $tail );
	}

	/**
	 * Length as Mastodon counts it: every URL is 23 characters.
	 *
	 * @param string $text Text.
	 */
	public static function length( string $text ): int {
		return mb_strlen( (string) preg_replace( '~https?://[^\s<>"]*[^\s<>".,;:!?)]~u', str_repeat( 'x', self::URL_LENGTH ), $text ) );
	}

	/**
	 * Package tags → hashtags: "wp-cli" → "#WpCli", "WordPress" → "#WordPress".
	 *
	 * @param array<int, string> $tags Tags.
	 * @return array<int, string>
	 */
	public static function hashtags( array $tags ): array {
		$out = array();
		foreach ( $tags as $tag ) {
			$words = (array) preg_split( '/[^\p{L}\p{N}_]+/u', (string) $tag, -1, PREG_SPLIT_NO_EMPTY );
			$name  = implode( '', count( $words ) > 1 ? array_map( static fn( $word ): string => mb_strtoupper( mb_substr( (string) $word, 0, 1 ) ) . mb_substr( (string) $word, 1 ), $words ) : $words );
			// Mastodon does not link digits-only hashtags.
			if ( preg_match( '/\p{L}/u', $name ) && ! isset( $out[ mb_strtolower( $name ) ] ) ) {
				$out[ mb_strtolower( $name ) ] = '#' . $name;
			}
		}

		return array_slice( array_values( $out ), 0, self::TAGS_MAX );
	}

	/**
	 * Package privacy → visibility; anything not public or unlisted is for followers only.
	 *
	 * @param string $privacy Package privacy.
	 */
	public static function visibility( string $privacy ): string {
		return in_array( $privacy, array( 'public', 'unlisted' ), true ) ? $privacy : 'private';
	}

	/**
	 * Text and a last line of hashtags.
	 *
	 * @param string             $text Text.
	 * @param array<int, string> $tags Hashtags.
	 */
	private static function join( string $text, array $tags ): string {
		return trim( $text . "\n\n" . implode( ' ', $tags ) );
	}

	/**
	 * Readable file of a supported type within the size limit ('' otherwise).
	 *
	 * @param string $path    Local path.
	 * @param string $pattern File name pattern.
	 * @param int    $max     Bytes.
	 */
	private static function file( string $path, string $pattern, int $max ): string {
		return '' !== $path && is_readable( $path ) && preg_match( $pattern, $path ) && (int) filesize( $path ) <= $max ? $path : '';
	}

	/**
	 * API error → result: retry on network errors, 429 and 5xx.
	 *
	 * @param WP_Error $error Error.
	 */
	private static function error( WP_Error $error ): Publish_Result {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;

		return Publish_Result::failed( $error->get_error_message(), 0 === $status || 429 === $status || $status >= 500 );
	}
}
