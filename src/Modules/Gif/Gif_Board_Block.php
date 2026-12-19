<?php
/**
 * Block forwp-social/gif-board: every GIF on one page, filtered by series.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

defined( 'ABSPATH' ) || exit;

/**
 * Renders the theme's board markup (.gf-board / .gf-pin, data-gf-cat = first series slug).
 * Inner HTML of the block (notes, pins without a package yet) is kept after the GIFs.
 */
final class Gif_Board_Block {

	public const NAME = 'forwp-social/gif-board';

	/**
	 * Hook the module in.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ), 20 );
	}

	/**
	 * Register the block type.
	 *
	 * @return void
	 */
	public static function register(): void {
		if ( \WP_Block_Type_Registry::get_instance()->is_registered( self::NAME ) ) {
			return;
		}

		register_block_type(
			self::NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'GIF board', '4wp-social' ),
				'category'        => 'media',
				'render_callback' => array( self::class, 'render' ),
				'supports'        => array( 'html' => false ),
			)
		);
	}

	/**
	 * Render the board.
	 *
	 * @param array<string, mixed> $attributes Attributes.
	 * @param string               $content    Inner HTML (static pins).
	 */
	public static function render( $attributes, $content = '' ): string {
		unset( $attributes );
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
				'no_found_rows'  => true,
			)
		);

		$pins = '';
		foreach ( $ids as $id ) {
			$pins .= self::pin( (int) $id );
		}

		return '<section class="gf-board" id="gf-board" aria-label="' . esc_attr__( 'Simple and serious', '4wp-social' ) . '">' . $pins . $content . '</section>';
	}

	/**
	 * One GIF card.
	 *
	 * @param int $gif_id GIF post id.
	 */
	public static function pin( int $gif_id ): string {
		$file = (int) get_post_meta( $gif_id, 'gif_file_id', true );
		$src  = $file ? wp_get_attachment_url( $file ) : '';
		if ( ! $src ) {
			return '';
		}

		$meta     = wp_get_attachment_metadata( $file );
		$alt      = (string) get_post_meta( $file, '_wp_attachment_image_alt', true );
		$series   = wp_get_post_terms( $gif_id, Gif_Types::TAXONOMY, array( 'fields' => 'slugs' ) );
		$cat      = is_array( $series ) && $series ? (string) $series[0] : '';
		$material = Gif_Types::materials( $gif_id )[0] ?? 0;
		$url      = $material ? (string) get_permalink( $material ) : '';
		$label    = (string) get_post_meta( $gif_id, 'gif_label', true );
		$label    = '' !== $label ? $label : ( $material ? get_the_title( $material ) : '' );
		$simple   = (string) get_post_meta( $gif_id, 'gif_simple', true );
		$serious  = (string) get_post_meta( $gif_id, 'gif_serious', true );

		$img = sprintf(
			'<img src="%s"%s%s loading="lazy" decoding="async" alt="%s">',
			esc_url( $src ),
			! empty( $meta['width'] ) ? ' width="' . (int) $meta['width'] . '"' : '',
			! empty( $meta['height'] ) ? ' height="' . (int) $meta['height'] . '"' : '',
			esc_attr( $alt )
		);

		$links = '' !== $url ? sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html( $label ) ) : '';
		foreach ( Gif_Types::platforms( $gif_id ) as $key => $data ) {
			if ( empty( $data['url'] ) ) {
				continue;
			}
			$name   = Gif_Publisher::PLATFORMS[ $key ][0] ?? $key;
			$links .= sprintf( '<a href="%s" target="_blank" rel="noopener">%s</a>', esc_url( (string) $data['url'] ), esc_html( $name ) );
		}

		$body = '';
		if ( '' !== $simple ) {
			$body .= '<p class="gf-pin__simple"><b>' . esc_html__( 'Simple:', '4wp-social' ) . '</b> ' . esc_html( $simple ) . '</p>';
		}
		if ( '' !== $serious ) {
			$body .= '<p class="gf-pin__serious"><b>' . esc_html__( 'Serious:', '4wp-social' ) . '</b> ' . esc_html( $serious ) . '</p>';
		}
		if ( '' !== $links ) {
			$body .= '<p class="gf-pin__links">' . $links . '</p>';
		}

		return sprintf(
			'<article data-gf-cat="%1$s" class="gf-pin">%2$s<div class="gf-pin__body">%3$s</div></article>',
			esc_attr( $cat ),
			'' !== $url ? '<a class="gf-pin__media" href="' . esc_url( $url ) . '">' . $img . '</a>' : '<span class="gf-pin__media">' . $img . '</span>',
			$body
		);
	}
}
