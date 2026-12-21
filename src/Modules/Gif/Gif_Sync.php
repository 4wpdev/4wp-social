<?php
/**
 * Keeps a GIF post and its materials in step: a link known on one side appears on the other.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

use ForWP\Social\Core\Publish_Result;
use ForWP\Social\Modules\Posting\Job_Repository;
use ForWP\Social\Modules\Posting\Package_Reader;
use ForWP\Social\Modules\Posting\Remote_Link;
use ForWP\Social\Modules\Posting\Status_Index;

defined( 'ABSPATH' ) || exit;

/**
 * Material marked as published (extension, editor, queue) → GIF. GIF pushed or its link pasted → materials.
 */
final class Gif_Sync {

	/**
	 * Listen on both sides.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'forwp_social_published', array( self::class, 'on_material_published' ), 20, 3 );
		add_action( 'forwp_social_gif_platform_saved', array( self::class, 'on_gif_saved' ), 10, 3 );
	}

	/**
	 * Hook forwp_social_published( $post_id, $platform, $result ). The new link wins over the saved one.
	 *
	 * @param int    $post_id  Material post id.
	 * @param string $platform Platform key.
	 * @param mixed  $result   Publish_Result.
	 * @return void
	 */
	public static function on_material_published( $post_id, $platform, $result = null ): void {
		$platform = (string) $platform;
		$url      = $result instanceof Publish_Result ? $result->remote_url() : '';
		if ( ! self::is_gif_link( $platform, $url ) ) {
			return;
		}
		$gif_id = self::gif_of( (int) $post_id, $platform );
		if ( $gif_id ) {
			Gif_Publisher::set_url( $gif_id, $platform, $url );
		}
	}

	/**
	 * Hook forwp_social_gif_platform_saved( $gif_id, $platform, $data ).
	 *
	 * @param int                  $gif_id   GIF post id.
	 * @param string               $platform Platform key.
	 * @param array<string, mixed> $data     Platform state.
	 * @return void
	 */
	public static function on_gif_saved( $gif_id, $platform, $data ): void {
		self::to_materials( (int) $gif_id, (string) $platform, is_array( $data ) ? $data : array() );
	}

	/**
	 * Both directions for one GIF. Fills gaps only: a link that is already saved stays.
	 *
	 * @param int $gif_id GIF post id.
	 * @return array<int, string> What changed.
	 */
	public static function gif( int $gif_id ): array {
		$log = array();
		foreach ( array_keys( Gif_Publisher::PLATFORMS ) as $platform ) {
			$state = Gif_Types::platforms( $gif_id )[ $platform ] ?? array();
			if ( ! self::is_gif_link( $platform, (string) ( $state['url'] ?? '' ) ) ) {
				foreach ( Gif_Types::materials( $gif_id ) as $material ) {
					$known = Status_Index::get( $material )[ $platform ] ?? array();
					$url   = (string) ( $known['url'] ?? '' );
					if ( Job_Repository::PUBLISHED === ( $known['status'] ?? '' ) && self::is_gif_link( $platform, $url ) && self::gif_of( $material, $platform ) === $gif_id ) {
						$state = Gif_Publisher::set_url( $gif_id, $platform, $url );
						$log[] = sprintf( '%s: #%d → GIF', $platform, $material );
						break;
					}
				}
			}
			foreach ( self::to_materials( $gif_id, $platform, $state ) as $material ) {
				$log[] = sprintf( '%s: GIF → #%d', $platform, $material );
			}
		}

		return $log;
	}

	/**
	 * Mark the materials of a GIF as published on the platform. Published ones are not touched.
	 *
	 * @param int                  $gif_id   GIF post id.
	 * @param string               $platform Platform key.
	 * @param array<string, mixed> $state    Platform state of the GIF.
	 * @return array<int, int> Changed materials.
	 */
	private static function to_materials( int $gif_id, string $platform, array $state ): array {
		$url = (string) ( $state['url'] ?? '' );
		if ( ! self::is_gif_link( $platform, $url ) ) {
			return array();
		}

		$id      = (string) ( $state['id'] ?? '' );
		$changed = array();
		foreach ( Gif_Types::materials( $gif_id ) as $material ) {
			$known = Status_Index::get( $material )[ $platform ] ?? array();
			if ( Job_Repository::PUBLISHED === ( $known['status'] ?? '' ) || self::gif_of( $material, $platform ) !== $gif_id ) {
				continue;
			}
			Remote_Link::link( $material, $platform, '' !== $id ? $id : Gif_Publisher::id_from_url( $platform, $url ), $url, 'manual' );
			$changed[] = $material;
		}

		return $changed;
	}

	/**
	 * The GIF a material sends to a platform: its only GIF, else the one named in "cover" of meta.json.
	 *
	 * @param int    $material_id Material post id.
	 * @param string $platform    Platform key.
	 * @return int 0 when there is none or it is not clear which one.
	 */
	private static function gif_of( int $material_id, string $platform ): int {
		if ( ! isset( Gif_Publisher::PLATFORMS[ $platform ] ) ) {
			return 0;
		}
		$gifs = Gif_Publisher::for_material( $material_id );
		if ( count( $gifs ) < 2 ) {
			return (int) ( $gifs[0]['id'] ?? 0 );
		}

		$package = ( new Package_Reader() )->package( $material_id );
		$cover   = is_array( $package ) ? basename( (string) ( $package['platforms'][ $platform ]['cover'] ?? '' ) ) : '';
		foreach ( $gifs as $gif ) {
			if ( '' !== $cover && get_post_meta( $gif['id'], 'source_file', true ) === $cover ) {
				return (int) $gif['id'];
			}
		}

		return 0;
	}

	/**
	 * Whether a link is a GIF page of the platform, not a profile (tenor.com/users/name) or the home page.
	 *
	 * @param string $platform Platform key.
	 * @param string $url      Link.
	 */
	public static function is_gif_link( string $platform, string $url ): bool {
		if ( '' === $url || Gif_Publisher::platform_from_url( $url ) !== $platform ) {
			return false;
		}
		$parts = array_values( array_filter( explode( '/', (string) wp_parse_url( $url, PHP_URL_PATH ) ), 'strlen' ) );

		return count( $parts ) > 1 && ! array_intersect( array( 'users', 'user', 'channel' ), $parts );
	}
}
