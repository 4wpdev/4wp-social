<?php
/**
 * Push one GIF to a GIF platform and keep the id that links it there.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

use ForWP\Social\Auth\Giphy_Account;
use ForWP\Social\Modules\Posting\Adapters\Giphy_Adapter;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * GIPHY by API (file + tags + source_post_url = the GIF's material); KLIPY and Tenor by hand (URL pasted).
 */
final class Gif_Publisher {

	/**
	 * GIF platforms: key => [label, mode, upload page for manual ones].
	 */
	public const PLATFORMS = array(
		'giphy.com' => array( 'GIPHY', 'api', '' ),
		'klipy.com' => array( 'KLIPY', 'manual', 'https://klipy.com/create' ),
		'tenor.com' => array( 'Tenor', 'manual', 'https://tenor.com/gif-maker' ),
	);

	/**
	 * Upload a GIF to an API platform.
	 *
	 * @param int    $gif_id   GIF post id.
	 * @param string $platform Platform key.
	 * @return array<string, mixed>|WP_Error Saved platform state.
	 */
	public static function push( int $gif_id, string $platform ) {
		if ( Gif_Types::POST_TYPE !== get_post_type( $gif_id ) ) {
			return new WP_Error( 'forwp_social_gif_type', __( 'Not a GIF post.', '4wp-social' ) );
		}
		if ( 'giphy.com' !== $platform ) {
			return new WP_Error( 'forwp_social_gif_manual', __( 'This platform has no upload API: upload by hand and paste the link.', '4wp-social' ) );
		}
		if ( ! Giphy_Account::is_connected() ) {
			return new WP_Error( 'forwp_social_gif_account', __( 'The GIPHY account is not connected (4WP Social → Accounts).', '4wp-social' ) );
		}

		$path = (string) get_attached_file( (int) get_post_meta( $gif_id, 'gif_file_id', true ) );
		if ( ! Giphy_Adapter::is_gif_file( $path ) || ! is_readable( $path ) ) {
			return new WP_Error( 'forwp_social_gif_file', __( 'The GIF file of this post is missing.', '4wp-social' ) );
		}

		$source = Gif_Types::source_url( $gif_id );
		if ( '' === $source ) {
			return new WP_Error( 'forwp_social_gif_material', __( 'The GIF has no material to link to.', '4wp-social' ) );
		}

		$client   = Giphy_Account::client();
		$response = $client->upload( $path, Giphy_Adapter::tags( self::tags( $gif_id ) ), $source );
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$id  = Giphy_Adapter::id_from( $response );
		$gif = '' !== $id ? $client->gif( $id ) : array();
		$url = ! is_wp_error( $gif ) && ! empty( $gif['url'] ) ? (string) $gif['url'] : Giphy_Adapter::gif_url( $id );

		return self::save(
			$gif_id,
			$platform,
			array(
				'status' => 'posted',
				'id'     => $id,
				'url'    => $url,
				'via'    => '4wp-social',
			)
		);
	}

	/**
	 * Save the link of a GIF that is already on the platform ('' clears it).
	 *
	 * @param int    $gif_id   GIF post id.
	 * @param string $platform Platform key.
	 * @param string $url      Link on the platform.
	 * @return array<string, mixed>
	 */
	public static function set_url( int $gif_id, string $platform, string $url ): array {
		$url = esc_url_raw( trim( $url ) );
		if ( '' === $url ) {
			$all = Gif_Types::platforms( $gif_id );
			unset( $all[ $platform ] );
			update_post_meta( $gif_id, Gif_Types::PLATFORMS_META, $all );

			return array();
		}

		$saved = Gif_Types::platforms( $gif_id )[ $platform ] ?? array();
		if ( is_array( $saved ) && ( $saved['url'] ?? '' ) === $url && ( $saved['id'] ?? '' ) === self::id_from_url( $platform, $url ) ) {
			return $saved;
		}

		return self::save(
			$gif_id,
			$platform,
			array(
				'status' => 'posted',
				'id'     => self::id_from_url( $platform, $url ),
				'url'    => $url,
				'via'    => 'manual',
			)
		);
	}

	/**
	 * GIF platform of a link by its host ('' when it is not a GIF platform).
	 *
	 * @param string $url Link.
	 */
	public static function platform_from_url( string $url ): string {
		$host = strtolower( (string) wp_parse_url( trim( $url ), PHP_URL_HOST ) );
		foreach ( array_keys( self::PLATFORMS ) as $key ) {
			if ( $host === $key || str_ends_with( $host, '.' . $key ) ) {
				return $key;
			}
		}

		return '';
	}

	/**
	 * Platform id from a link: the last "-" part of a GIPHY URL, the whole slug of a KLIPY or Tenor URL.
	 *
	 * @param string $platform Platform key.
	 * @param string $url      Link.
	 */
	public static function id_from_url( string $platform, string $url ): string {
		$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );
		if ( '' === $path ) {
			return '';
		}
		$last = basename( $path );
		if ( 'giphy.com' !== $platform ) {
			return $last;
		}
		$parts = explode( '-', $last );

		return (string) end( $parts );
	}

	/**
	 * Tags for an upload: the GIF's tags, its series, 4wp.dev.
	 *
	 * @param int $gif_id GIF post id.
	 * @return array<int, string>
	 */
	public static function tags( int $gif_id ): array {
		$tags = array();
		foreach ( array( 'post_tag', Gif_Types::TAXONOMY ) as $taxonomy ) {
			$names = wp_get_post_terms( $gif_id, $taxonomy, array( 'fields' => 'names' ) );
			if ( is_array( $names ) ) {
				$tags = array_merge( $tags, $names );
			}
		}
		$tags[] = '4wp.dev';

		return array_values( array_unique( $tags ) );
	}

	/**
	 * GIFs linked to a material, with their platform ids: for cross-posting the material.
	 *
	 * @param int $material_id Material post id.
	 * @return array<int, array{id: int, file_id: int, platforms: array<string, array<string, mixed>>}>
	 */
	public static function for_material( int $material_id ): array {
		$ids = get_posts(
			array(
				'post_type'      => Gif_Types::POST_TYPE,
				'post_status'    => 'publish',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'orderby'        => array(
					'menu_order' => 'ASC',
					'date'       => 'DESC',
				),
				'meta_query'     => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Few GIF posts.
					array(
						'key'     => 'material_ids',
						'value'   => 'i:' . $material_id . ';',
						'compare' => 'LIKE',
					),
				),
				'no_found_rows'  => true,
			)
		);

		$gifs = array();
		foreach ( $ids as $id ) {
			if ( ! in_array( $material_id, Gif_Types::materials( (int) $id ), true ) ) {
				continue;
			}
			$gifs[] = array(
				'id'        => (int) $id,
				'file_id'   => (int) get_post_meta( (int) $id, 'gif_file_id', true ),
				'platforms' => Gif_Types::platforms( (int) $id ),
			);
		}

		return $gifs;
	}

	/**
	 * Save the state of one platform.
	 *
	 * @param int                  $gif_id   GIF post id.
	 * @param string               $platform Platform key.
	 * @param array<string, mixed> $data     New state.
	 * @return array<string, mixed>
	 */
	private static function save( int $gif_id, string $platform, array $data ): array {
		$all              = Gif_Types::platforms( $gif_id );
		$data             = array_merge( array( 'posted_at' => gmdate( 'c' ) ), $data );
		$all[ $platform ] = $data;
		update_post_meta( $gif_id, Gif_Types::PLATFORMS_META, $all );

		/**
		 * Fires after a GIF got (or changed) its place on a platform.
		 *
		 * @param int                  $gif_id   GIF post id.
		 * @param string               $platform Platform key.
		 * @param array<string, mixed> $data     {status, id, url, posted_at, via}.
		 */
		do_action( 'forwp_social_gif_platform_saved', $gif_id, $platform, $data );

		return $data;
	}
}
