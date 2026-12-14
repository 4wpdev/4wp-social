<?php
/**
 * daily.dev: publish an article or share a video link in a squad.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Api\DailyDev_Client;
use ForWP\Social\Auth\DailyDev_Account;
use ForWP\Social\Contracts\Link_Capable_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use ForWP\Social\Modules\Posting\Posting_Service;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Synchronous. A squad post is public at once: daily.dev has no drafts and no canonical URL.
 */
final class DailyDev_Adapter implements Link_Capable_Interface {

	public const SLUG = DailyDev_Account::SLUG;

	private const MAX_TITLE      = 250;
	private const MAX_COMMENTARY = 250;
	private const MAX_CONTENT    = 20000;

	/**
	 * Marks a post that waits for the squad moderators: its id is not a post id yet.
	 */
	private const PENDING_PREFIX = 'pending:';

	public function get_slug(): string {
		return self::SLUG;
	}

	public function get_label(): string {
		return 'daily.dev';
	}

	public function is_ready(): bool {
		return DailyDev_Account::is_connected();
	}

	public function publish( Media_Package $package ): Publish_Result {
		if ( ! $this->is_ready() ) {
			return Publish_Result::failed( __( 'The daily.dev account is not connected.', '4wp-social' ), false );
		}
		if ( 'public' !== $package->privacy() || ! empty( $package->article()['draft'] ) ) {
			return Publish_Result::failed( __( 'daily.dev has no drafts or private posts: a post is public at once. Set privacy "public" to publish.', '4wp-social' ), false );
		}

		$fields = self::fields( $package );
		if ( is_wp_error( $fields ) ) {
			return Publish_Result::failed( $fields->get_error_message(), false );
		}

		$client = DailyDev_Account::client();
		$known  = self::known( $package->post_id() );
		if ( 'none' !== $known['type'] ) {
			return self::update( $client, $fields, $known );
		}

		$response = $client->create_post( DailyDev_Account::details()['squad_id'], $fields );
		if ( is_wp_error( $response ) ) {
			return self::refused( $response );
		}
		if ( 'pending' === ( $response['status'] ?? '' ) ) {
			return Publish_Result::published( self::PENDING_PREFIX . $response['id'], '', __( 'Waiting for approval by the squad moderators.', '4wp-social' ) );
		}

		return Publish_Result::published( (string) $response['id'], (string) ( $response['url'] ?? '' ) );
	}

	public function check( string $reference, Media_Package $package ): Publish_Result {
		// publish() never returns processing.
		return Publish_Result::published( $reference, '' );
	}

	/**
	 * Request fields: a link with a comment, or a written post. Pure.
	 *
	 * @param Media_Package $package Package.
	 * @return array<string, string>|WP_Error
	 */
	public static function fields( Media_Package $package ) {
		$article = $package->article();
		$link    = (string) ( $article['link'] ?? '' );
		if ( '' !== $link ) {
			return array_filter(
				array(
					'url'        => $link,
					'commentary' => self::commentary( $package->description() ),
				)
			);
		}

		$body = self::with_origin( (string) ( $article['body'] ?? '' ), (string) ( $article['canonical_url'] ?? '' ) );
		if ( preg_match( '/\{\{(media|original)\.[^}]*\}\}/', $body, $m ) ) {
			/* translators: %s: placeholder from the text file. */
			return new WP_Error( 'forwp_social_dailydev', sprintf( __( 'The article text still has %s. Put the real URL there.', '4wp-social' ), $m[0] ) );
		}
		if ( mb_strlen( $body ) > self::MAX_CONTENT ) {
			/* translators: 1: text length, 2: limit. */
			return new WP_Error( 'forwp_social_dailydev', sprintf( __( 'The article has %1$d characters, daily.dev accepts up to %2$d. Shorten it, or set "format": "link" to share a link.', '4wp-social' ), mb_strlen( $body ), self::MAX_CONTENT ) );
		}

		return array_filter(
			array(
				'title'    => mb_substr( $package->title(), 0, self::MAX_TITLE ),
				'content'  => $body,
				'imageUrl' => (string) ( $article['main_image'] ?? '' ),
			)
		);
	}

	/**
	 * daily.dev has no canonical URL, so the text itself must link to the original. Pure.
	 *
	 * @param string $body Markdown.
	 * @param string $url  Original URL.
	 */
	public static function with_origin( string $body, string $url ): string {
		if ( '' === $url || false !== strpos( $body, $url ) ) {
			return $body;
		}

		/* translators: 1: site host, 2: article URL. */
		return rtrim( $body ) . "\n\n" . sprintf( __( '*Originally published on [%1$s](%2$s).*', '4wp-social' ), (string) wp_parse_url( $url, PHP_URL_HOST ), $url );
	}

	/**
	 * Words above the link: no URLs, cut at a word. Pure.
	 *
	 * @param string $text Text.
	 */
	public static function commentary( string $text ): string {
		$text = trim( (string) preg_replace( '/\s+/u', ' ', (string) preg_replace( '~https?://\S+~', '', $text ) ) );
		if ( mb_strlen( $text ) <= self::MAX_COMMENTARY ) {
			return $text;
		}
		$cut   = mb_substr( $text, 0, self::MAX_COMMENTARY - 1 );
		$space = mb_strrpos( $cut, ' ' );

		return rtrim( false === $space ? $cut : mb_substr( $cut, 0, $space ), ' ,.;:' ) . '…';
	}

	/**
	 * What the stored row points to. The id is the last part of a post address: /posts/my-title-l4xaj9gms. Pure.
	 *
	 * @param array<string, mixed> $row Row of the published map.
	 * @return array{type: string, id: string} Type: none | pending | post.
	 */
	public static function classify( array $row ): array {
		$id = (string) ( $row['id'] ?? '' );
		if ( 0 === strpos( $id, self::PENDING_PREFIX ) ) {
			return array(
				'type' => 'pending',
				'id'   => substr( $id, strlen( self::PENDING_PREFIX ) ),
			);
		}
		if ( '' === $id ) {
			$id = basename( (string) wp_parse_url( (string) ( $row['url'] ?? '' ), PHP_URL_PATH ) );
		}

		return array(
			'type' => '' === $id ? 'none' : 'post',
			'id'   => preg_match( '/-([A-Za-z0-9_-]{9})$/', $id, $m ) ? $m[1] : $id,
		);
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
	 * "Update the article" edits the same post; a second copy is never created.
	 *
	 * @param DailyDev_Client                 $client Client.
	 * @param array<string, string>           $fields Request fields.
	 * @param array{type: string, id: string} $known  Stored copy.
	 */
	private static function update( DailyDev_Client $client, array $fields, array $known ): Publish_Result {
		if ( 'pending' === $known['type'] ) {
			return Publish_Result::failed( __( 'The post still waits for the squad moderators on daily.dev. Remove its link here to send it again.', '4wp-social' ), false );
		}
		if ( isset( $fields['url'] ) ) {
			return Publish_Result::failed( __( 'A shared link cannot be changed on daily.dev. Remove its link here to share it again.', '4wp-social' ), false );
		}

		unset( $fields['imageUrl'] );
		$response = $client->update_post( $known['id'], $fields );
		if ( is_wp_error( $response ) ) {
			return 404 === self::status( $response )
				? Publish_Result::failed( __( 'The post is no longer on daily.dev. Remove its link here to publish a new one.', '4wp-social' ), false )
				: self::refused( $response );
		}

		return Publish_Result::published( (string) $response['id'], (string) ( $response['permalink'] ?? '' ) );
	}

	/**
	 * @param WP_Error $error Error.
	 */
	private static function refused( WP_Error $error ): Publish_Result {
		$message = $error->get_error_message();
		if ( 403 === self::status( $error ) ) {
			$message = rtrim( $message, '. ' ) . '. ' . __( 'Posting through the API is a paid squad feature: check the squad plan and your seat.', '4wp-social' );
		}

		return Publish_Result::failed( $message, self::is_retryable( $error ) );
	}

	/**
	 * @param WP_Error $error Error.
	 */
	private static function status( WP_Error $error ): int {
		$data = $error->get_error_data();

		return is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
	}

	/**
	 * Copy already stored on the post.
	 *
	 * @param int $post_id Post id.
	 * @return array{type: string, id: string}
	 */
	private static function known( int $post_id ): array {
		$map = get_post_meta( $post_id, Posting_Service::PUBLISHED_META, true );
		$row = is_array( $map ) ? ( $map[ self::SLUG ] ?? array() ) : array();

		return self::classify( is_array( $row ) ? $row : array() );
	}
}
