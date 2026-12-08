<?php
/**
 * "Post platforms" block: where the current post went, for its editors only.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

use WP_Block;

defined( 'ABSPATH' ) || exit;

/**
 * Platform icon, status and link (when the platform returned one) from the status index.
 * Visitors get nothing: the block renders only for users who can edit the post.
 */
final class Platforms_Block {

	public const NAME = 'forwp-social/post-platforms';

	/**
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'init', array( self::class, 'register' ) );
	}

	/**
	 * @return void
	 */
	public static function register(): void {
		$css = FORWP_SOCIAL_PATH . 'assets/post-platforms.css';
		$js  = FORWP_SOCIAL_PATH . 'assets/post-platforms-block.js';

		wp_register_style(
			'forwp-social-post-platforms',
			FORWP_SOCIAL_URL . 'assets/post-platforms.css',
			array(),
			is_readable( $css ) ? (string) filemtime( $css ) : FORWP_SOCIAL_VERSION
		);

		wp_register_script(
			'forwp-social-post-platforms-editor',
			FORWP_SOCIAL_URL . 'assets/post-platforms-block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-i18n' ),
			is_readable( $js ) ? (string) filemtime( $js ) : FORWP_SOCIAL_VERSION,
			true
		);

		register_block_type(
			self::NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Post platforms', '4wp-social' ),
				'description'     => __( 'Where this post was published (YouTube, TikTok…) and the status per platform. Shown only to users who can edit the post.', '4wp-social' ),
				'category'        => 'widgets',
				'icon'            => 'share',
				'uses_context'    => array( 'postId', 'postType' ),
				'supports'        => array(
					'html'    => false,
					'spacing' => array( 'margin' => true ),
				),
				'style_handles'   => array( 'forwp-social-post-platforms' ),
				'editor_script'   => 'forwp-social-post-platforms-editor',
				'render_callback' => array( self::class, 'render' ),
			)
		);
	}

	/**
	 * @param array<string, mixed> $attributes Block attributes.
	 * @param string               $content    Inner content.
	 * @param WP_Block|null        $block      Block instance.
	 */
	public static function render( $attributes = array(), $content = '', $block = null ): string {
		unset( $attributes, $content );
		$post_id = $block instanceof WP_Block && ! empty( $block->context['postId'] ) ? (int) $block->context['postId'] : (int) get_the_ID();
		if ( $post_id <= 0 || ! current_user_can( 'edit_post', $post_id ) ) {
			return '';
		}

		return self::html( $post_id );
	}

	/**
	 * Markup for one post; empty index → a short note, so a missing status is visible too.
	 */
	public static function html( int $post_id ): string {
		$index    = Status_Index::get( $post_id );
		$registry = Platform_Registry::all( false );

		$items = '';
		foreach ( $index as $key => $entry ) {
			$key    = (string) $key;
			$entry  = is_array( $entry ) ? $entry : array();
			$label  = (string) ( $registry[ $key ]['label'] ?? $key );
			$status = (string) ( $entry['status'] ?? '' );
			$url    = (string) ( $entry['url'] ?? '' );
			$state  = Status_Column::status_label( $status );

			if ( '' !== (string) ( $entry['run_at'] ?? '' ) && in_array( $status, array( Status_Index::PLANNED, Job_Repository::QUEUED ), true ) ) {
				$state .= ' · ' . wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( (string) $entry['run_at'] ) );
			}

			$inner = Platform_Icons::render( $key )
				. '<span class="forwp-social-platforms__name">' . esc_html( $label ) . '</span>'
				. '<span class="forwp-social-platforms__state">' . esc_html( $state ) . '</span>';

			$items .= '' !== $url
				? '<li class="forwp-social-platforms__item is-' . esc_attr( sanitize_html_class( $status ) ) . '"><a href="' . esc_url( $url ) . '" target="_blank" rel="noopener">' . $inner . '</a></li>'
				: '<li class="forwp-social-platforms__item is-' . esc_attr( sanitize_html_class( $status ) ) . '"><span>' . $inner . '</span></li>';
		}

		$body = '' !== $items
			? '<ul class="forwp-social-platforms__list">' . $items . '</ul>'
			: '<p class="forwp-social-platforms__empty">' . esc_html__( 'Not sent to any platform yet.', '4wp-social' ) . '</p>';

		$edit = get_edit_post_link( $post_id );

		return '<aside class="forwp-social-platforms" aria-label="' . esc_attr__( 'Publishing status', '4wp-social' ) . '">'
			. '<p class="forwp-social-platforms__head"><span>' . esc_html__( 'Platforms · visible to editors only', '4wp-social' ) . '</span>'
			. ( $edit ? '<a href="' . esc_url( $edit ) . '">' . esc_html__( 'Edit', '4wp-social' ) . '</a>' : '' )
			. '</p>' . $body . '</aside>';
	}
}
