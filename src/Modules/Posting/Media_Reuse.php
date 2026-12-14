<?php
/**
 * One file = one attachment: a repeated import takes the file that is already in the Media Library.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

defined( 'ABSPATH' ) || exit;

/**
 * Compares contents, not names: an updated file with the same name is imported as a new one.
 * 4WP Drive and 4WP Social share the hash meta, so they find each other's files.
 */
final class Media_Reuse {

	/**
	 * MD5 of the imported bytes.
	 */
	public const HASH_META = '_forwp_file_md5';

	/**
	 * Attachment with the same contents, 0 when there is none.
	 * An image is taken only from the same post: alt text and caption belong to the attachment.
	 *
	 * @param string $bytes   File contents.
	 * @param string $name    File name.
	 * @param int    $post_id Post that needs the file.
	 */
	public static function find( string $bytes, string $name, int $post_id ): int {
		global $wpdb;

		$md5  = md5( $bytes );
		$stem = (string) strtok( sanitize_file_name( $name ), '.' );

		// Files imported before the hash existed are found by name.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Import only.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE ( meta_key = %s AND meta_value = %s ) OR ( meta_key = '_wp_attached_file' AND meta_value LIKE %s ) ORDER BY post_id ASC",
				self::HASH_META,
				$md5,
				'%' . $wpdb->esc_like( $stem ) . '%'
			)
		);

		foreach ( array_map( 'intval', (array) $ids ) as $id ) {
			$post = get_post( $id );
			if ( ! $post || 'attachment' !== $post->post_type || 'trash' === $post->post_status ) {
				continue;
			}
			if ( 0 === strpos( (string) $post->post_mime_type, 'image/' ) && (int) $post->post_parent !== $post_id ) {
				continue;
			}

			$path = self::path( $id );
			if ( '' !== $path && filesize( $path ) === strlen( $bytes ) && md5_file( $path ) === $md5 ) {
				self::remember( $id, $bytes );
				return $id;
			}
		}

		return 0;
	}

	/**
	 * Keep the hash of a new attachment.
	 *
	 * @param int    $attachment_id Attachment id.
	 * @param string $bytes         File contents.
	 * @return void
	 */
	public static function remember( int $attachment_id, string $bytes ): void {
		update_post_meta( $attachment_id, self::HASH_META, md5( $bytes ) );
	}

	/**
	 * Uploaded file (the original of a scaled image), '' when it is not on the disk.
	 *
	 * @param int $attachment_id Attachment id.
	 */
	private static function path( int $attachment_id ): string {
		$original = wp_get_original_image_path( $attachment_id );
		$path     = $original ? $original : get_attached_file( $attachment_id );

		return is_string( $path ) && is_readable( $path ) ? $path : '';
	}
}
