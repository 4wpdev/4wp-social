<?php
/**
 * GIF contour: GIFs come inside material packages, live as one registry, go to GIF platforms.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

use ForWP\Social\Contracts\Module_Interface;

defined( 'ABSPATH' ) || exit;

/**
 * GIF CPT + series taxonomy, import from packages, push to GIPHY / KLIPY / Tenor, the GIF page block.
 */
final class Gif_Module implements Module_Interface {

	public const SLUG = 'gif';

	/**
	 * Module slug.
	 */
	public function get_slug(): string {
		return self::SLUG;
	}

	/**
	 * Module label.
	 */
	public function get_label(): string {
		return __( 'GIF', '4wp-social' );
	}

	/**
	 * Module description.
	 */
	public function get_description(): string {
		return __( 'A GIF registry: GIFs from material packages, linked to their materials, pushed to GIF platforms. No page per GIF.', '4wp-social' );
	}

	/**
	 * The module works.
	 */
	public function is_implemented(): bool {
		return true;
	}

	/**
	 * Hook the module in.
	 */
	public function boot(): void {
		Gif_Types::register();
		Gif_Board_Block::boot();
		Gif_Sync::boot();

		// After Package_Importer (it fires this action at the end of a Drive import).
		add_action( 'forwp_social_package_imported', array( Gif_Importer::class, 'on_package_imported' ), 20, 2 );

		/**
		 * GIFs of a material with their platform ids, for cross-posting the material.
		 *
		 * @param array<int, array<string, mixed>> $gifs        Default [].
		 * @param int                              $material_id Material post id.
		 */
		add_filter(
			'forwp_social_material_gifs',
			static function ( $gifs, $material_id ) {
				unset( $gifs );

				return Gif_Publisher::for_material( (int) $material_id );
			},
			10,
			2
		);

		if ( is_admin() ) {
			Gif_Admin::boot();
		}

		if ( defined( 'WP_CLI' ) && WP_CLI ) {
			\WP_CLI::add_command( 'forwp-social gif', Gif_Commands::class );
		}
	}
}
