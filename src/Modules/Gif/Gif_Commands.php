<?php
/**
 * WP-CLI: wp forwp-social gif import|list|push|sync.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

use ForWP\Social\Modules\Posting\Package_Reader;
use ForWP\Social\Modules\Posting\Status_Index;
use WP_CLI;

defined( 'ABSPATH' ) || exit;

/**
 * GIFs from material packages, and their platforms.
 */
final class Gif_Commands {

	/**
	 * Import the GIFs of material packages into the GIF post type and refresh the material's platforms from meta.json.
	 * The text of the material is not touched.
	 *
	 * ## OPTIONS
	 *
	 * [<post_id>...]
	 * : Material posts. Default: every post linked to a 4WP Drive package.
	 *
	 * ## EXAMPLES
	 *
	 *     wp forwp-social gif import 3450
	 *     wp forwp-social gif import
	 *
	 * @param array<int, string>    $args  Post ids.
	 * @param array<string, string> $assoc Options.
	 * @return void
	 */
	public function import( $args, $assoc ): void {
		unset( $assoc );
		$ids = array_map( 'absint', (array) $args );
		if ( array() === $ids ) {
			$ids = get_posts(
				array(
					'post_type'      => 'any',
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
					'meta_key'       => Package_Reader::DRIVE_PACKAGE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- CLI.
					'no_found_rows'  => true,
				)
			);
		}

		$total = 0;
		foreach ( $ids as $id ) {
			$result = ( new Gif_Importer() )->import_material( (int) $id );
			if ( is_wp_error( $result ) ) {
				if ( 'forwp_social_no_package' !== $result->get_error_code() ) {
					WP_CLI::warning( '#' . $id . ': ' . $result->get_error_message() );
				}
				continue;
			}
			if ( $result ) {
				Status_Index::sync_package( (int) $id );
				WP_CLI::log( sprintf( '#%d %s → GIF %s', $id, get_the_title( (int) $id ), implode( ', ', array_map( static fn( $g ) => '#' . $g, $result ) ) ) );
				$total += count( $result );
			}
		}

		WP_CLI::success( sprintf( '%d GIF(s) imported.', $total ) );
	}

	/**
	 * Bring GIFs and their materials in step: a platform link known on one side is copied to the other.
	 * Local data only, saved links are never replaced.
	 *
	 * ## OPTIONS
	 *
	 * [<gif_id>...]
	 * : GIF posts. Default: all.
	 *
	 * @param array<int, string>    $args  GIF post ids.
	 * @param array<string, string> $assoc Options.
	 * @return void
	 */
	public function sync( $args, $assoc ): void {
		unset( $assoc );
		$ids = array_map( 'absint', (array) $args );
		if ( array() === $ids ) {
			$ids = get_posts(
				array(
					'post_type'      => Gif_Types::POST_TYPE,
					'post_status'    => 'any',
					'posts_per_page' => -1,
					'fields'         => 'ids',
				)
			);
		}

		$total = 0;
		foreach ( $ids as $id ) {
			foreach ( Gif_Sync::gif( (int) $id ) as $line ) {
				WP_CLI::log( sprintf( '#%d %s | %s', $id, get_the_title( (int) $id ), $line ) );
				++$total;
			}
		}

		WP_CLI::success( sprintf( '%d link(s) copied.', $total ) );
	}

	/**
	 * List GIFs with materials and platforms.
	 *
	 * @subcommand list
	 *
	 * @return void
	 */
	public function list_(): void {
		$rows = array();
		foreach ( get_posts(
			array(
				'post_type'      => Gif_Types::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
			)
		) as $post ) {
			$platforms = array();
			foreach ( Gif_Types::platforms( $post->ID ) as $key => $data ) {
				$platforms[] = $key . ':' . ( $data['id'] ?? '' );
			}
			$rows[] = array(
				'ID'        => $post->ID,
				'title'     => $post->post_title,
				'series'    => implode( ',', (array) wp_get_post_terms( $post->ID, Gif_Types::TAXONOMY, array( 'fields' => 'slugs' ) ) ),
				'materials' => implode( ',', Gif_Types::materials( $post->ID ) ),
				'platforms' => implode( ' ', $platforms ),
			);
		}

		WP_CLI\Utils\format_items( 'table', $rows, array( 'ID', 'title', 'series', 'materials', 'platforms' ) );
	}

	/**
	 * Push a GIF to an API platform.
	 *
	 * ## OPTIONS
	 *
	 * <gif_id>
	 * : GIF post id.
	 *
	 * [--platform=<platform>]
	 * : Platform key.
	 * ---
	 * default: giphy.com
	 * ---
	 *
	 * @param array<int, string>    $args  Args.
	 * @param array<string, string> $assoc Options.
	 * @return void
	 */
	public function push( $args, $assoc ): void {
		$result = Gif_Publisher::push( absint( $args[0] ?? 0 ), (string) ( $assoc['platform'] ?? 'giphy.com' ) );
		if ( is_wp_error( $result ) ) {
			WP_CLI::error( $result->get_error_message() );
		}

		WP_CLI::success( (string) ( $result['url'] ?? '' ) );
	}
}
