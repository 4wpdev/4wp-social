<?php
/**
 * GIPHY: upload the package GIF ("cover" of the giphy.com entry) with tags and a link to the post.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Auth\Giphy_Account;
use ForWP\Social\Contracts\Image_Capable_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Synchronous. GIPHY has no title or description field: only tags and source_post_url.
 */
final class Giphy_Adapter implements Image_Capable_Interface {

	public const SLUG = Giphy_Account::SLUG;

	/**
	 * Files GIPHY takes: animated GIF or video.
	 */
	public const EXTENSIONS = array( 'gif', 'mp4', 'mov', 'webm' );

	/**
	 * Platform key.
	 */
	public function get_slug(): string {
		return self::SLUG;
	}

	/**
	 * Label.
	 */
	public function get_label(): string {
		return 'GIPHY';
	}

	/**
	 * Whether a key is connected.
	 */
	public function is_ready(): bool {
		return Giphy_Account::is_connected();
	}

	/**
	 * Upload the GIF.
	 *
	 * @param Media_Package $package Package.
	 */
	public function publish( Media_Package $package ): Publish_Result {
		if ( ! $this->is_ready() ) {
			return Publish_Result::failed( __( 'The GIPHY account is not connected.', '4wp-social' ), false );
		}

		$path = $package->cover_path();
		if ( ! self::is_gif_file( $path ) ) {
			return Publish_Result::failed( __( 'Set the GIF file as "cover" of the giphy.com entry in meta.json (GIF, MP4, MOV or WebM).', '4wp-social' ), false );
		}

		$client   = Giphy_Account::client();
		$response = $client->upload( $path, self::tags( $package->tags() ), (string) get_permalink( $package->post_id() ) );
		if ( is_wp_error( $response ) ) {
			return Publish_Result::failed( $response->get_error_message(), self::is_retryable( $response ) );
		}

		$id = self::id_from( $response );
		if ( '' === $id ) {
			return Publish_Result::published( '', '' );
		}

		$gif = $client->gif( $id );

		return Publish_Result::published( $id, ! is_wp_error( $gif ) && ! empty( $gif['url'] ) ? (string) $gif['url'] : self::gif_url( $id ) );
	}

	/**
	 * Nothing to poll: the upload is synchronous.
	 *
	 * @param string        $reference GIF id.
	 * @param Media_Package $package   Package.
	 */
	public function check( string $reference, Media_Package $package ): Publish_Result {
		// publish() never returns processing.
		return Publish_Result::published( $reference, self::gif_url( $reference ) );
	}

	/**
	 * New GIF id from the upload response (data.id).
	 *
	 * @param array<string, mixed> $response Response.
	 */
	public static function id_from( array $response ): string {
		$data = $response['data'] ?? null;

		return is_array( $data ) ? (string) ( $data['id'] ?? '' ) : '';
	}

	/**
	 * Public page of a GIF (GIPHY redirects the id to the full slug).
	 *
	 * @param string $id GIF id.
	 */
	public static function gif_url( string $id ): string {
		return '' !== $id ? 'https://giphy.com/gifs/' . rawurlencode( $id ) : '';
	}

	/**
	 * Whether the file is something GIPHY takes.
	 *
	 * @param string $path File path.
	 */
	public static function is_gif_file( string $path ): bool {
		return '' !== $path && in_array( strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ), self::EXTENSIONS, true );
	}

	/**
	 * Trimmed, no commas, no duplicates.
	 *
	 * @param array<int, string> $tags Tags.
	 * @return array<int, string>
	 */
	public static function tags( array $tags ): array {
		$clean = array();
		foreach ( $tags as $tag ) {
			$clean[] = trim( str_replace( ',', ' ', (string) $tag ) );
		}

		return array_values( array_unique( array_filter( $clean ) ) );
	}

	/**
	 * Rate limits and server errors may pass. A lost connection is not retried: the GIF may already exist.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function is_retryable( WP_Error $error ): bool {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;

		return 429 === $status || $status >= 500;
	}
}
