<?php
/**
 * World Programming Society: publish or update an article from a meta.json package file (ADR 0030).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Auth\WorldProgramming_Account;
use ForWP\Social\Contracts\Article_Adapter_Interface;
use ForWP\Social\Core\Markdown_Html;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use ForWP\Social\Modules\Posting\Posting_Service;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Synchronous. The API takes HTML, has no drafts, tags or channels. Images by https address are copied by the platform.
 */
final class WorldProgramming_Adapter implements Article_Adapter_Interface {

	public const SLUG = WorldProgramming_Account::SLUG;

	private const MAX_TITLE   = 180;
	private const MAX_SUMMARY = 1000;

	public function get_slug(): string {
		return self::SLUG;
	}

	public function get_label(): string {
		return 'World Programming';
	}

	public function is_ready(): bool {
		return WorldProgramming_Account::is_connected();
	}

	public function publish( Media_Package $package ): Publish_Result {
		if ( ! $this->is_ready() ) {
			return Publish_Result::failed( __( 'The World Programming account is not connected.', '4wp-social' ), false );
		}
		if ( 'public' !== $package->privacy() || ! empty( $package->article()['draft'] ) ) {
			return Publish_Result::failed( __( 'World Programming has no drafts or private posts: a post is public at once. Set privacy "public" to publish.', '4wp-social' ), false );
		}

		$fields = self::fields( $package );
		if ( is_wp_error( $fields ) ) {
			return Publish_Result::failed( $fields->get_error_message(), false );
		}

		$client = WorldProgramming_Account::client();
		$known  = self::known( $package->post_id() );
		// "Update the article" edits the same post; a second copy is never created.
		$response = '' === $known ? $client->create_post( $fields ) : $client->update_post( $known, $fields );
		if ( is_wp_error( $response ) ) {
			return '' !== $known && 404 === self::status( $response )
				? Publish_Result::failed( __( 'The post is no longer on World Programming. Remove its link here to publish a new one.', '4wp-social' ), false )
				: Publish_Result::failed( $response->get_error_message(), self::is_retryable( $response ) );
		}

		return Publish_Result::published( $response['slug'], $response['url'] );
	}

	public function check( string $reference, Media_Package $package ): Publish_Result {
		// publish() never returns processing.
		return Publish_Result::published( $reference, '' );
	}

	/**
	 * Request fields. Pure.
	 *
	 * @param Media_Package $package Package.
	 * @return array<string, string>|WP_Error
	 */
	public static function fields( Media_Package $package ) {
		$article  = $package->article();
		$original = (string) ( $article['canonical_url'] ?? '' );
		$body     = (string) ( $article['body'] ?? '' );
		if ( preg_match( '/\{\{(media|original)\.[^}]*\}\}/', $body, $m ) ) {
			/* translators: %s: placeholder from the text file. */
			return new WP_Error( 'forwp_social_wps', sprintf( __( 'The article text still has %s. Put the real URL there.', '4wp-social' ), $m[0] ) );
		}

		// The page of the platform is canonical to itself, so the text must link to the original.
		$html  = Markdown_Html::convert( DailyDev_Adapter::with_origin( $body, $original ) );
		$cover = (string) ( $article['main_image'] ?? '' );
		if ( 0 === strpos( $cover, 'https://' ) && false === strpos( $html, $cover ) ) {
			$html = '<p><img src="' . htmlspecialchars( $cover, ENT_COMPAT, 'UTF-8' ) . '" alt="' . htmlspecialchars( $package->title(), ENT_COMPAT, 'UTF-8' ) . "\"></p>\n" . $html;
		}

		return array_filter(
			array(
				'title'      => mb_substr( $package->title(), 0, self::MAX_TITLE ),
				'summary'    => mb_substr( $package->description(), 0, self::MAX_SUMMARY ),
				'body'       => $html,
				'source_url' => $original,
			)
		);
	}

	/**
	 * Slug of the stored copy: the id, or the last part of a linked address. Pure.
	 *
	 * @param array<string, mixed> $row Row of the published map.
	 */
	public static function slug( array $row ): string {
		$id = trim( (string) ( $row['id'] ?? '' ) );

		return basename( (string) wp_parse_url( '' !== $id ? $id : (string) ( $row['url'] ?? '' ), PHP_URL_PATH ) );
	}

	/**
	 * Only a rate limit or an announced pause: after any other failure the post may already exist.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function is_retryable( WP_Error $error ): bool {
		return in_array( self::status( $error ), array( 429, 503 ), true );
	}

	/**
	 * @param WP_Error $error Error.
	 */
	private static function status( WP_Error $error ): int {
		$data = $error->get_error_data();

		return is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
	}

	/**
	 * @param int $post_id Post id.
	 */
	private static function known( int $post_id ): string {
		$map = get_post_meta( $post_id, Posting_Service::PUBLISHED_META, true );
		$row = is_array( $map ) ? ( $map[ self::SLUG ] ?? array() ) : array();

		return self::slug( is_array( $row ) ? $row : array() );
	}
}
