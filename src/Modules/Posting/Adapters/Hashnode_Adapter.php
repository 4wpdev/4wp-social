<?php
/**
 * Hashnode: publish or update an article from a meta.json package file.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Api\Hashnode_Client;
use ForWP\Social\Auth\Hashnode_Account;
use ForWP\Social\Contracts\Article_Adapter_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use ForWP\Social\Modules\Posting\Posting_Service;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Synchronous. Privacy "public" publishes; any other privacy, or "published: false" in the file, saves a Hashnode draft.
 */
final class Hashnode_Adapter implements Article_Adapter_Interface {

	public const SLUG = Hashnode_Account::SLUG;

	/**
	 * Hashnode accepts up to 15 tags.
	 */
	private const MAX_TAGS = 15;

	/**
	 * Marks a stored id as a draft: drafts and posts have separate ids and mutations.
	 */
	private const DRAFT_PREFIX = 'draft:';

	public function get_slug(): string {
		return self::SLUG;
	}

	public function get_label(): string {
		return 'Hashnode';
	}

	public function is_ready(): bool {
		return Hashnode_Account::is_connected();
	}

	public function publish( Media_Package $package ): Publish_Result {
		if ( ! $this->is_ready() ) {
			return Publish_Result::failed( __( 'The Hashnode account is not connected.', '4wp-social' ), false );
		}

		$client = Hashnode_Account::client();
		$blog   = Hashnode_Account::details()['publication_id'];
		$known  = self::known( $package->post_id() );

		if ( 'linked' === $known['type'] ) {
			return Publish_Result::failed( __( 'This post is already linked to a Hashnode article that was published by hand, so it cannot be updated. Remove the link to publish a new copy.', '4wp-social' ), false );
		}

		return self::is_public( $package )
			? $this->publish_public( $client, $package, $blog, $known )
			: $this->save_draft( $client, $package, $blog, $known );
	}

	public function check( string $reference, Media_Package $package ): Publish_Result {
		// publish() never returns processing.
		return Publish_Result::published( $reference, '' );
	}

	/**
	 * Fields shared by PublishPostInput and UpdatePostInput. Pure.
	 *
	 * @param Media_Package $package Package.
	 * @return array<string, mixed>
	 */
	public static function post_fields( Media_Package $package ): array {
		return array_merge(
			self::common_fields( $package ),
			array_filter(
				array(
					'coverImage'      => (string) ( $package->article()['main_image'] ?? '' ),
					'metaDescription' => $package->description(),
				)
			)
		);
	}

	/**
	 * Fields shared by CreateDraftInput and UpdateDraftInput. Pure.
	 *
	 * @param Media_Package $package Package.
	 * @return array<string, mixed>
	 */
	public static function draft_fields( Media_Package $package ): array {
		$fields = self::common_fields( $package );
		$cover  = (string) ( $package->article()['main_image'] ?? '' );
		if ( '' !== $cover ) {
			$fields['coverImageOptions'] = array( 'coverImageURL' => $cover );
		}
		if ( '' !== $package->description() ) {
			$fields['metaTags'] = array( 'description' => $package->description() );
		}

		return $fields;
	}

	/**
	 * Tag slugs (lowercase letters, digits, hyphens) with their names, no duplicates, first 15. Pure.
	 *
	 * @param array<int, string> $tags Tags.
	 * @return array<int, array{slug: string, name: string}>
	 */
	public static function tags( array $tags ): array {
		$clean = array();
		foreach ( $tags as $tag ) {
			$name = trim( $tag, " \t\n\r\"'#" );
			$slug = trim( (string) preg_replace( '/[^a-z0-9]+/', '-', strtolower( $name ) ), '-' );
			if ( '' !== $slug && ! isset( $clean[ $slug ] ) ) {
				$clean[ $slug ] = array(
					'slug' => $slug,
					'name' => $name,
				);
			}
		}

		return array_slice( array_values( $clean ), 0, self::MAX_TAGS );
	}

	/**
	 * What the stored row points to. A link made by hand holds a slug, not a Hashnode id. Pure.
	 *
	 * @param array<string, mixed> $row Row of the published map.
	 * @return array{type: string, id: string} Type: none | draft | post | linked.
	 */
	public static function classify( array $row ): array {
		$id   = (string) ( $row['id'] ?? '' );
		$type = 'post';
		if ( 0 === strpos( $id, self::DRAFT_PREFIX ) ) {
			$type = 'draft';
			$id   = substr( $id, strlen( self::DRAFT_PREFIX ) );
		}
		if ( preg_match( '/^[a-f0-9]{24}$/', $id ) ) {
			return array(
				'type' => $type,
				'id'   => $id,
			);
		}

		return array(
			'type' => '' === $id && empty( $row['url'] ) ? 'none' : 'linked',
			'id'   => '',
		);
	}

	/**
	 * Rate limits and server errors may pass. A refusal (no access, bad input) or a lost connection is not retried:
	 * after a lost connection the article may already exist.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function is_retryable( WP_Error $error ): bool {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;

		return 429 === $status || $status >= 500 || 'INTERNAL_SERVER_ERROR' === self::code( $error );
	}

	/**
	 * @param Hashnode_Client                 $client  Client.
	 * @param Media_Package                   $package Package.
	 * @param string                          $blog    Blog id.
	 * @param array{type: string, id: string} $known   Stored copy.
	 */
	private function publish_public( Hashnode_Client $client, Media_Package $package, string $blog, array $known ): Publish_Result {
		$fields = self::post_fields( $package );

		if ( 'draft' === $known['type'] ) {
			$response = $client->update_draft( array_merge( self::draft_fields( $package ), array( 'draftId' => $known['id'] ) ) );
			$response = is_wp_error( $response ) ? $response : $client->publish_draft( $known['id'] );
			if ( is_wp_error( $response ) && 'NOT_FOUND' === self::code( $response ) ) {
				return self::draft_gone();
			}
		} elseif ( 'post' === $known['type'] ) {
			// "Publish again" updates the article instead of duplicating it.
			$response = $client->update_post( array_merge( $fields, array( 'id' => $known['id'] ) ) );
			if ( is_wp_error( $response ) && 'NOT_FOUND' === self::code( $response ) ) {
				$response = $client->publish_post( array_merge( $fields, array( 'publicationId' => $blog ) ) );
			}
		} else {
			$response = $client->publish_post( array_merge( $fields, array( 'publicationId' => $blog ) ) );
		}

		if ( is_wp_error( $response ) ) {
			return Publish_Result::failed( $response->get_error_message(), self::is_retryable( $response ) );
		}

		return Publish_Result::published( (string) $response['id'], (string) ( $response['url'] ?? '' ) );
	}

	/**
	 * @param Hashnode_Client                 $client  Client.
	 * @param Media_Package                   $package Package.
	 * @param string                          $blog    Blog id.
	 * @param array{type: string, id: string} $known   Stored copy.
	 */
	private function save_draft( Hashnode_Client $client, Media_Package $package, string $blog, array $known ): Publish_Result {
		if ( 'post' === $known['type'] ) {
			return Publish_Result::failed( __( 'The article is already public on Hashnode and cannot be turned back into a draft from here.', '4wp-social' ), false );
		}

		$fields   = self::draft_fields( $package );
		$response = 'draft' === $known['type']
			? $client->update_draft( array_merge( $fields, array( 'draftId' => $known['id'] ) ) )
			: $client->create_draft( array_merge( $fields, array( 'publicationId' => $blog ) ) );

		if ( is_wp_error( $response ) ) {
			return 'draft' === $known['type'] && 'NOT_FOUND' === self::code( $response )
				? self::draft_gone()
				: Publish_Result::failed( $response->get_error_message(), self::is_retryable( $response ) );
		}

		return Publish_Result::published( self::DRAFT_PREFIX . $response['id'], '', __( 'Saved as a draft on Hashnode.', '4wp-social' ) );
	}

	/**
	 * A draft disappears once it is published on Hashnode: creating a new one could duplicate the article.
	 */
	private static function draft_gone(): Publish_Result {
		return Publish_Result::failed( __( 'The draft is no longer on Hashnode: it was published or deleted there. Remove the link of this post to publish a new copy.', '4wp-social' ), false );
	}

	/**
	 * @param Media_Package $package Package.
	 * @return array<string, mixed>
	 */
	private static function common_fields( Media_Package $package ): array {
		$article = $package->article();

		return array_merge(
			array(
				'title'           => $package->title(),
				'contentMarkdown' => (string) ( $article['body'] ?? '' ),
				'tags'            => self::tags( $package->tags() ),
			),
			array_filter( array( 'originalArticleURL' => (string) ( $article['canonical_url'] ?? '' ) ) )
		);
	}

	/**
	 * @param Media_Package $package Package.
	 */
	private static function is_public( Media_Package $package ): bool {
		return 'public' === $package->privacy() && empty( $package->article()['draft'] );
	}

	/**
	 * GraphQL error code.
	 *
	 * @param WP_Error $error Error.
	 */
	private static function code( WP_Error $error ): string {
		$data = $error->get_error_data();

		return is_array( $data ) ? (string) ( $data['code'] ?? '' ) : '';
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
