<?php
/**
 * Dailymotion: upload the video, create it on the channel, wait for encoding (ADR 0023).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Auth\Dailymotion_Account;
use ForWP\Social\Contracts\Platform_Adapter_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Video only. publish() returns processing with the video ID, check() waits until Dailymotion has encoded it.
 */
final class Dailymotion_Adapter implements Platform_Adapter_Interface {

	public const SLUG = Dailymotion_Account::SLUG;

	/**
	 * API limits, characters.
	 */
	public const TITLE_MAX       = 255;
	public const DESCRIPTION_MAX = 3000;

	private const TAGS_MAX = 10;

	/**
	 * Own limit: the file is sent from memory (Dailymotion itself takes up to 4 GB).
	 */
	private const VIDEO_MAX_BYTES = 104857600;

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
		return 'Dailymotion';
	}

	/**
	 * Whether a channel is connected.
	 */
	public function is_ready(): bool {
		return Dailymotion_Account::is_connected();
	}

	/**
	 * Upload the file and create the video.
	 *
	 * @param Media_Package $package Package to publish.
	 */
	public function publish( Media_Package $package ): Publish_Result {
		if ( ! $package->has_video() ) {
			return Publish_Result::failed( __( 'No video file to upload.', '4wp-social' ), false );
		}
		if ( (int) filesize( $package->video_path() ) > self::VIDEO_MAX_BYTES ) {
			return Publish_Result::failed( __( 'The video is larger than 100 MB: upload it to Dailymotion by hand.', '4wp-social' ), false );
		}

		$client = Dailymotion_Account::client();
		$file   = $client->upload( $package->video_path() );
		if ( is_wp_error( $file ) ) {
			return self::error( $file );
		}

		$id = $client->create_video(
			Dailymotion_Account::details()['profile_id'],
			self::fields( $package, (string) get_permalink( $package->post_id() ), $file )
		);
		if ( is_wp_error( $id ) ) {
			// After a network error or 5xx the video may already exist: a retry could publish it twice.
			return Publish_Result::failed( $id->get_error_message(), 429 === self::status( $id ) );
		}

		return Publish_Result::processing( $id );
	}

	/**
	 * Published once the video is encoded.
	 *
	 * @param string        $reference Video ID.
	 * @param Media_Package $package   Package (metadata only).
	 */
	public function check( string $reference, Media_Package $package ): Publish_Result {
		$video = Dailymotion_Account::client()->video( $reference );
		if ( is_wp_error( $video ) ) {
			return self::error( $video );
		}
		if ( 'error' === $video['status'] ) {
			return Publish_Result::failed( __( 'Dailymotion could not encode the video.', '4wp-social' ), false );
		}
		if ( 'encoded' !== $video['status'] ) {
			return Publish_Result::processing( $reference );
		}

		return Publish_Result::published( $reference, '' !== $video['url'] ? $video['url'] : 'https://www.dailymotion.com/video/' . rawurlencode( $reference ) );
	}

	/**
	 * Request body of the new video. Pure.
	 *
	 * @param Media_Package $package  Package.
	 * @param string        $link     Material URL, added when the text has no URL.
	 * @param string        $file_url Uploaded file.
	 * @return array<string, mixed>
	 */
	public static function fields( Media_Package $package, string $link, string $file_url ): array {
		$fields = array(
			'title'       => mb_substr( trim( $package->title() ), 0, self::TITLE_MAX ),
			'visibility'  => 'public' === $package->privacy() ? 'public' : 'private',
			'is_for_kids' => false,
			'source'      => array( 'file_url' => $file_url ),
		);

		// Content reuse is off by default for API uploads, and only a public video can allow it.
		if ( 'public' === $fields['visibility'] ) {
			$fields['can_be_stitched'] = true;
		}

		$description = self::description( $package->description(), $link );
		if ( '' !== $description ) {
			$fields['description'] = $description;
		}
		$language = strtolower( substr( $package->captions_language(), 0, 2 ) );
		if ( preg_match( '/^[a-z]{2}$/', $language ) ) {
			$fields['language'] = $language;
		}
		$tags = array();
		foreach ( $package->tags() as $tag ) {
			$tag = trim( ltrim( trim( $tag ), '#' ) );
			if ( '' !== $tag ) {
				$tags[ mb_strtolower( $tag ) ] = $tag;
			}
		}
		if ( $tags ) {
			$fields['tags'] = array_slice( array_values( $tags ), 0, self::TAGS_MAX );
		}

		return $fields;
	}

	/**
	 * Description within the limit, always with a link. Dailymotion takes HTML: line breaks become <br />. Pure.
	 *
	 * @param string $text Text.
	 * @param string $link Material URL.
	 */
	private static function description( string $text, string $link ): string {
		$text = trim( str_replace( "\r\n", "\n", $text ) );
		$tail = '' !== $link && ! preg_match( '~https?://~i', $text ) ? "\n\n" . $link : '';
		$html = self::html( trim( $text . $tail ) );
		if ( mb_strlen( $html ) <= self::DESCRIPTION_MAX ) {
			return $html;
		}

		// The cut may drop the link from the end of the text: put the material URL back.
		$tail = '…' . ( '' !== $link ? "\n\n" . $link : '' );
		do {
			$over = mb_strlen( self::html( $text . $tail ) ) - self::DESCRIPTION_MAX;
			$text = rtrim( (string) preg_replace( '/\s\S*$/u', '', mb_substr( $text, 0, max( 0, mb_strlen( $text ) - max( 1, (int) ceil( $over / 6 ) ) ) ) ) );
		} while ( '' !== $text && mb_strlen( self::html( $text . $tail ) ) > self::DESCRIPTION_MAX );

		return self::html( $text . $tail );
	}

	/**
	 * Plain text → HTML with line breaks. Pure.
	 *
	 * @param string $text Text.
	 */
	private static function html( string $text ): string {
		return str_replace( "\n", '<br />', htmlspecialchars( $text, ENT_NOQUOTES, 'UTF-8' ) );
	}

	/**
	 * API error → result: retry on network errors, 429 and 5xx.
	 *
	 * @param WP_Error $error Error.
	 */
	private static function error( WP_Error $error ): Publish_Result {
		$status = self::status( $error );

		return Publish_Result::failed( $error->get_error_message(), 0 === $status || 429 === $status || $status >= 500 );
	}

	/**
	 * HTTP status of an error (0 = no answer).
	 *
	 * @param WP_Error $error Error.
	 */
	private static function status( WP_Error $error ): int {
		$data = $error->get_error_data();

		return is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
	}
}
