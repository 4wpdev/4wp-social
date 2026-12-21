<?php
/**
 * GIF post type and series taxonomy: a registry of GIFs that live inside materials.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

defined( 'ABSPATH' ) || exit;

/**
 * A GIF is never a page of its own: no single view, no archive, no term pages.
 * It is listed on one page (block forwp-social/gif-board) and linked to its materials.
 */
final class Gif_Types {

	public const POST_TYPE = 'gif';

	public const TAXONOMY = 'gif-series';

	/**
	 * Package folder + file name: finds the same GIF on the next import.
	 */
	public const KEY_META = '_forwp_gif_key';

	/**
	 * File size in the package at the last import: skips the download when unchanged.
	 */
	public const SIZE_META = '_forwp_gif_size';

	/**
	 * Platform key => {status, id, url, posted_at, via}.
	 */
	public const PLATFORMS_META = '_forwp_gif_platforms';

	/**
	 * 1 = GIF of the day. One GIF at a time; none = the site picks a random one.
	 */
	public const DAY_META = 'gif_of_day';

	/**
	 * Meta key => [type, description]. Registered with show_in_rest.
	 */
	private const META = array(
		'gif_file_id'  => array( 'integer', 'The GIF file (Media Library attachment).' ),
		'source_file'  => array( 'string', 'File name in the material package.' ),
		'gif_label'    => array( 'string', 'Short link text for the material (card on the GIF page).' ),
		'gif_simple'   => array( 'string', 'The simple reading of the GIF.' ),
		'gif_serious'  => array( 'string', 'The serious reading of the GIF.' ),
		self::DAY_META => array( 'integer', 'GIF of the day (1 = yes).' ),
	);

	/**
	 * Register everything (Gif_Module::boot on init).
	 *
	 * @return void
	 */
	public static function register(): void {
		self::register_taxonomy();
		self::register_post_type();
		register_taxonomy_for_object_type( 'post_tag', self::POST_TYPE );
		self::register_meta();
	}

	/**
	 * Register the GIF post type.
	 *
	 * @return void
	 */
	private static function register_post_type(): void {
		register_post_type(
			self::POST_TYPE,
			array(
				'labels'              => array(
					'name'               => __( 'GIFs', '4wp-social' ),
					'singular_name'      => __( 'GIF', '4wp-social' ),
					'menu_name'          => __( 'GIFs', '4wp-social' ),
					'all_items'          => __( 'All GIFs', '4wp-social' ),
					'add_new'            => __( 'Add GIF', '4wp-social' ),
					'add_new_item'       => __( 'Add GIF', '4wp-social' ),
					'edit_item'          => __( 'Edit GIF', '4wp-social' ),
					'new_item'           => __( 'New GIF', '4wp-social' ),
					'search_items'       => __( 'Search GIFs', '4wp-social' ),
					'not_found'          => __( 'No GIFs found', '4wp-social' ),
					'not_found_in_trash' => __( 'No GIFs found in Trash', '4wp-social' ),
				),
				// No single page: a GIF is too thin to stand alone. It lives in its materials and on the GIF page.
				'public'              => false,
				'publicly_queryable'  => false,
				'exclude_from_search' => true,
				'show_ui'             => true,
				'show_in_menu'        => true,
				'show_in_rest'        => true,
				'has_archive'         => false,
				'rewrite'             => false,
				'query_var'           => false,
				'menu_icon'           => 'dashicons-format-image',
				'supports'            => array( 'title', 'thumbnail', 'custom-fields', 'page-attributes' ),
				'taxonomies'          => array( self::TAXONOMY ),
				'map_meta_cap'        => true,
			)
		);
	}

	/**
	 * Register the series taxonomy.
	 *
	 * @return void
	 */
	private static function register_taxonomy(): void {
		register_taxonomy(
			self::TAXONOMY,
			array( self::POST_TYPE ),
			array(
				'labels'             => array(
					'name'          => __( 'GIF series', '4wp-social' ),
					'singular_name' => __( 'GIF series', '4wp-social' ),
					'search_items'  => __( 'Search series', '4wp-social' ),
					'all_items'     => __( 'All series', '4wp-social' ),
					'edit_item'     => __( 'Edit series', '4wp-social' ),
					'update_item'   => __( 'Update series', '4wp-social' ),
					'add_new_item'  => __( 'Add series', '4wp-social' ),
					'new_item_name' => __( 'New series name', '4wp-social' ),
					'menu_name'     => __( 'Series', '4wp-social' ),
				),
				// The filter chips of the GIF page, not pages of their own.
				'hierarchical'       => true,
				'public'             => false,
				'publicly_queryable' => false,
				'show_ui'            => true,
				'show_admin_column'  => true,
				'show_in_rest'       => true,
				'rewrite'            => false,
				'query_var'          => false,
			)
		);
	}

	/**
	 * Register GIF meta for REST.
	 *
	 * @return void
	 */
	private static function register_meta(): void {
		foreach ( self::META as $key => $spec ) {
			list( $type, $description ) = $spec;

			register_post_meta(
				self::POST_TYPE,
				$key,
				array(
					'type'              => $type,
					'description'       => $description,
					'single'            => true,
					'default'           => 'integer' === $type ? 0 : '',
					'show_in_rest'      => true,
					'sanitize_callback' => 'integer' === $type ? 'absint' : 'sanitize_text_field',
					'auth_callback'     => array( self::class, 'can_edit' ),
				)
			);
		}

		register_post_meta(
			self::POST_TYPE,
			'material_ids',
			array(
				'type'          => 'array',
				'description'   => 'Posts, pages, courses the GIF belongs to (from their packages).',
				'single'        => true,
				'default'       => array(),
				'show_in_rest'  => array(
					'schema' => array(
						'type'  => 'array',
						'items' => array( 'type' => 'integer' ),
					),
				),
				'auth_callback' => array( self::class, 'can_edit' ),
			)
		);
	}

	/**
	 * Meta auth: the user may edit the GIF.
	 *
	 * @param bool   $allowed  Allowed.
	 * @param string $meta_key Meta key.
	 * @param int    $post_id  Post id.
	 */
	public static function can_edit( $allowed, $meta_key, $post_id ): bool {
		unset( $allowed, $meta_key );

		return current_user_can( 'edit_post', (int) $post_id );
	}

	/**
	 * Make a GIF the GIF of the day (the previous one is cleared), or clear it.
	 *
	 * @param int  $gif_id GIF post id.
	 * @param bool $on     On or off.
	 * @return void
	 */
	public static function set_of_day( int $gif_id, bool $on ): void {
		if ( ! $on ) {
			delete_post_meta( $gif_id, self::DAY_META );
			return;
		}

		$ids = get_posts(
			array(
				'post_type'      => self::POST_TYPE,
				'post_status'    => 'any',
				'posts_per_page' => -1,
				'fields'         => 'ids',
				'meta_key'       => self::DAY_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Admin save of a small registry.
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			if ( (int) $id !== $gif_id ) {
				delete_post_meta( (int) $id, self::DAY_META );
			}
		}
		update_post_meta( $gif_id, self::DAY_META, 1 );
	}

	/**
	 * Material post ids of a GIF.
	 *
	 * @param int $gif_id GIF post id.
	 * @return array<int, int>
	 */
	public static function materials( int $gif_id ): array {
		$ids = get_post_meta( $gif_id, 'material_ids', true );

		return is_array( $ids ) ? array_values( array_filter( array_map( 'absint', $ids ) ) ) : array();
	}

	/**
	 * Platform statuses of a GIF.
	 *
	 * @param int $gif_id GIF post id.
	 * @return array<string, array<string, mixed>>
	 */
	public static function platforms( int $gif_id ): array {
		$data = get_post_meta( $gif_id, self::PLATFORMS_META, true );

		return is_array( $data ) ? $data : array();
	}

	/**
	 * The page the GIF points to: its first material.
	 *
	 * @param int $gif_id GIF post id.
	 */
	public static function source_url( int $gif_id ): string {
		foreach ( self::materials( $gif_id ) as $material ) {
			$url = get_permalink( $material );
			if ( is_string( $url ) && '' !== $url ) {
				return $url;
			}
		}

		return '';
	}
}
