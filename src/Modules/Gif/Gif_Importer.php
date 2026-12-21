<?php
/**
 * GIFs of a material package → GIF posts linked to the material.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

use ForWP\Social\Modules\Posting\Package_Importer;
use ForWP\Social\Modules\Posting\Package_Reader;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Every "media" entry of meta.json with a .gif file becomes (or updates) one GIF post.
 * Optional fields of the entry: title, alt, label, series (string or list), simple, serious.
 * A platform entry whose "cover" is the same file gives the GIF its id and URL there (already published).
 */
final class Gif_Importer {

	/**
	 * Hook forwp_social_package_imported( $post_id, $snapshot, $errors ).
	 *
	 * @param int                  $post_id  Material post id.
	 * @param array<string, mixed> $snapshot Platforms snapshot.
	 * @return void
	 */
	public static function on_package_imported( $post_id, $snapshot = array() ): void {
		$post_id = (int) $post_id;
		if ( Gif_Types::POST_TYPE === get_post_type( $post_id ) ) {
			return;
		}

		( new self() )->import_material( $post_id, is_array( $snapshot ) ? $snapshot : array() );
	}

	/**
	 * Import the GIFs of one material.
	 *
	 * @param int                  $material_id Material post id.
	 * @param array<string, mixed> $snapshot    Platforms snapshot (tags of giphy.com), optional.
	 * @return array<int, int>|WP_Error GIF post ids.
	 */
	public function import_material( int $material_id, array $snapshot = array() ) {
		$package = ( new Package_Reader() )->package( $material_id, true );
		if ( is_wp_error( $package ) ) {
			return $package;
		}
		if ( ! is_array( $package ) ) {
			return new WP_Error( 'forwp_social_no_package', __( 'This post has no meta.json package (or 4WP Drive is inactive).', '4wp-social' ) );
		}

		$items = self::items( $package );
		if ( array() === $items ) {
			return array();
		}

		$files  = apply_filters( 'forwp_drive_package_files', null, $material_id );
		$files  = is_array( $files ) ? $files : array();
		$link   = get_post_meta( $material_id, Package_Reader::DRIVE_PACKAGE_META, true );
		$folder = is_array( $link ) && ! empty( $link['path'] ) ? (string) $link['path'] : 'post-' . $material_id;
		$tags   = self::copy_tags( $snapshot );
		$ids    = array();

		foreach ( $items as $item ) {
			$gif_id = $this->import_item( $material_id, $folder, $item, $package, $files, $tags );
			if ( is_wp_error( $gif_id ) ) {
				return $gif_id;
			}
			$ids[] = $gif_id;
		}

		// After all of them: with several GIFs the link goes to the one named in "cover".
		foreach ( $ids as $gif_id ) {
			Gif_Sync::gif( (int) $gif_id );
		}

		return $ids;
	}

	/**
	 * GIF entries of meta.json "media".
	 *
	 * @param array<string, mixed> $package meta.json data.
	 * @return array<int, array{file: string, title: string, alt: string, label: string, series: array<int, string>, simple: string, serious: string}>
	 */
	public static function items( array $package ): array {
		$items = array();
		foreach ( (array) ( $package['media'] ?? array() ) as $entry ) {
			if ( ! is_array( $entry ) ) {
				continue;
			}
			$file = basename( str_replace( '\\', '/', (string) ( $entry['file'] ?? '' ) ) );
			if ( '' === $file || 'gif' !== strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) {
				continue;
			}

			$series = $entry['series'] ?? array();
			$series = is_array( $series ) ? $series : array( $series );

			$items[] = array(
				'file'    => $file,
				'title'   => trim( (string) ( $entry['title'] ?? '' ) ),
				'alt'     => trim( (string) ( $entry['alt'] ?? '' ) ),
				'label'   => trim( (string) ( $entry['label'] ?? '' ) ),
				'series'  => array_values( array_filter( array_map( 'trim', array_map( 'strval', $series ) ) ) ),
				'simple'  => trim( (string) ( $entry['simple'] ?? '' ) ),
				'serious' => trim( (string) ( $entry['serious'] ?? '' ) ),
			);
		}

		return $items;
	}

	/**
	 * Stable key of a GIF: package folder + file name.
	 *
	 * @param string $folder Package folder in the hub.
	 * @param string $file   File name.
	 */
	public static function key( string $folder, string $file ): string {
		return trim( str_replace( '\\', '/', $folder ), '/' ) . '/' . basename( $file );
	}

	/**
	 * What platforms of meta.json already know about this file (cover = the GIF).
	 *
	 * @param array<string, mixed> $package meta.json data.
	 * @param string               $file    GIF file name.
	 * @return array<string, array<string, string>>
	 */
	public static function platform_ids( array $package, string $file ): array {
		$found = array();
		foreach ( (array) ( $package['platforms'] ?? array() ) as $platform => $entry ) {
			if ( ! is_array( $entry ) || basename( (string) ( $entry['cover'] ?? '' ) ) !== $file ) {
				continue;
			}

			$data = array(
				'status'    => (string) ( $entry['status'] ?? '' ),
				'id'        => (string) ( $entry['id'] ?? '' ),
				'url'       => (string) ( $entry['url'] ?? '' ),
				'posted_at' => (string) ( $entry['posted_at'] ?? '' ),
			);
			if ( '' === $data['url'] && '' === $data['id'] ) {
				continue;
			}
			if ( '' === $data['id'] ) {
				$data['id'] = Gif_Publisher::id_from_url( (string) $platform, $data['url'] );
			}
			$found[ (string) $platform ] = $data;
		}

		return $found;
	}

	/**
	 * Merge: what the package knows fills empty fields, a published state is never lost.
	 *
	 * @param array<string, array<string, mixed>>  $current Saved platforms.
	 * @param array<string, array<string, string>> $known   From the package.
	 * @return array<string, array<string, mixed>>
	 */
	public static function merge_platforms( array $current, array $known ): array {
		foreach ( $known as $platform => $data ) {
			$saved = is_array( $current[ $platform ] ?? null ) ? $current[ $platform ] : array();
			if ( '' !== (string) ( $saved['url'] ?? '' ) || '' !== (string) ( $saved['id'] ?? '' ) ) {
				continue;
			}
			$current[ $platform ] = array_merge( $saved, $data, array( 'via' => 'package' ) );
		}

		return $current;
	}

	/**
	 * Tags from the giphy.com copy file of the package, if any.
	 *
	 * @param array<string, mixed> $snapshot Platforms snapshot.
	 * @return array<int, string>
	 */
	public static function copy_tags( array $snapshot ): array {
		$tags = $snapshot['giphy.com']['copy']['tags'] ?? array();

		return is_array( $tags ) ? array_values( array_filter( array_map( 'strval', $tags ) ) ) : array();
	}

	/**
	 * GIF post by key.
	 *
	 * @param string $key Key.
	 */
	public static function find( string $key ): int {
		$ids = get_posts(
			array(
				'post_type'      => Gif_Types::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => 1,
				'fields'         => 'ids',
				'meta_key'       => Gif_Types::KEY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- One row per GIF.
				'meta_value'     => $key, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- One row per GIF.
				'no_found_rows'  => true,
			)
		);

		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Create or update one GIF post.
	 *
	 * @param int                  $material_id Material post id.
	 * @param string               $folder      Package folder.
	 * @param array<string, mixed> $item        GIF entry.
	 * @param array<string, mixed> $package     meta.json data.
	 * @param array<string, int>   $files       Package file sizes.
	 * @param array<int, string>   $tags        Tags from the giphy.com copy.
	 * @return int|WP_Error
	 */
	private function import_item( int $material_id, string $folder, array $item, array $package, array $files, array $tags ) {
		$file   = (string) $item['file'];
		$key    = self::key( $folder, $file );
		$gif_id = self::find( $key );
		$title  = '' !== $item['title'] ? $item['title'] : ( '' !== $item['alt'] ? wp_trim_words( $item['alt'], 10, '…' ) : pathinfo( $file, PATHINFO_FILENAME ) );

		if ( ! $gif_id ) {
			$gif_id = wp_insert_post(
				array(
					'post_type'   => Gif_Types::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => $title,
					'post_name'   => sanitize_title( pathinfo( $file, PATHINFO_FILENAME ) ),
				),
				true
			);
			if ( is_wp_error( $gif_id ) ) {
				return $gif_id;
			}
			update_post_meta( $gif_id, Gif_Types::KEY_META, $key );
		} elseif ( '' !== $item['title'] ) {
			wp_update_post(
				array(
					'ID'         => $gif_id,
					'post_title' => $title,
				)
			);
		}

		// The file: downloaded once, again only when its size in the package changed.
		$size     = isset( $files[ $file ] ) ? (int) $files[ $file ] : -1;
		$file_id  = (int) get_post_meta( $gif_id, 'gif_file_id', true );
		$is_fresh = $file_id && get_post( $file_id ) && ( -1 === $size || (int) get_post_meta( $gif_id, Gif_Types::SIZE_META, true ) === $size );
		if ( ! $is_fresh ) {
			$bytes = apply_filters( 'forwp_drive_package_file', null, $material_id, $file );
			if ( is_wp_error( $bytes ) ) {
				return $bytes;
			}
			if ( ! is_string( $bytes ) || '' === $bytes ) {
				/* translators: %s: file name. */
				return new WP_Error( 'forwp_social_missing_file', sprintf( __( 'Package file "%s" was not found.', '4wp-social' ), $file ) );
			}

			$file_id = Package_Importer::sideload( $bytes, $file, $gif_id );
			if ( is_wp_error( $file_id ) ) {
				return $file_id;
			}
			update_post_meta( $gif_id, 'gif_file_id', $file_id );
			update_post_meta( $gif_id, Gif_Types::SIZE_META, strlen( $bytes ) );
		}

		set_post_thumbnail( $gif_id, $file_id );
		if ( '' !== $item['alt'] ) {
			update_post_meta( $file_id, '_wp_attachment_image_alt', $item['alt'] );
		}

		update_post_meta( $gif_id, 'source_file', $file );
		foreach ( array(
			'label'   => 'gif_label',
			'simple'  => 'gif_simple',
			'serious' => 'gif_serious',
		) as $field => $meta ) {
			if ( '' !== $item[ $field ] ) {
				update_post_meta( $gif_id, $meta, $item[ $field ] );
			}
		}

		$materials = Gif_Types::materials( $gif_id );
		if ( ! in_array( $material_id, $materials, true ) ) {
			$materials[] = $material_id;
			update_post_meta( $gif_id, 'material_ids', $materials );
		}

		if ( array() !== $item['series'] ) {
			wp_set_object_terms( $gif_id, $item['series'], Gif_Types::TAXONOMY );
		}
		if ( array() !== $tags && empty( wp_get_post_terms( $gif_id, 'post_tag', array( 'fields' => 'ids' ) ) ) ) {
			wp_set_post_tags( $gif_id, $tags );
		}

		update_post_meta(
			$gif_id,
			Gif_Types::PLATFORMS_META,
			self::merge_platforms( Gif_Types::platforms( $gif_id ), self::platform_ids( $package, $file ) )
		);

		return (int) $gif_id;
	}
}
