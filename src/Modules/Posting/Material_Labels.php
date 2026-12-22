<?php
/**
 * Short human labels: what the site record is and what goes to the platform.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

defined( 'ABSPATH' ) || exit;

/**
 * Labels for the extension list and the Telegram reminder.
 */
final class Material_Labels {

	/**
	 * Title as plain text: JSON, inputs and composers show entities as they are.
	 *
	 * @param int $post_id Post id.
	 */
	public static function title( int $post_id ): string {
		return html_entity_decode( wp_strip_all_tags( get_the_title( $post_id ) ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * Type of the site record: Post, Page, Course, Module, Video…
	 *
	 * @param int $post_id Post id.
	 */
	public static function record( int $post_id ): string {
		$type = get_post_type_object( (string) get_post_type( $post_id ) );

		return $type ? (string) $type->labels->singular_name : '';
	}

	/**
	 * What is sent, from the meta.json / registry format. Pure.
	 *
	 * @param string $format Format, e.g. "short-video+caption".
	 */
	public static function sent( string $format ): string {
		$format = strtolower( trim( $format ) );
		$rules  = array(
			'gif'         => __( 'GIF', '4wp-social' ),
			'article'     => __( 'Longread', '4wp-social' ),
			'short-video' => __( 'Short', '4wp-social' ),
			'shorts'      => __( 'Short', '4wp-social' ),
			'reel'        => __( 'Short', '4wp-social' ),
			'pin'         => __( 'Pin', '4wp-social' ),
			'video'       => __( 'Video', '4wp-social' ),
			'desktop'     => __( 'Video', '4wp-social' ),
			'thread'      => __( 'Thread', '4wp-social' ),
			'discussion'  => __( 'Discussion', '4wp-social' ),
		);
		if ( '' === $format ) {
			return '';
		}
		if ( 'link' === $format ) {
			return __( 'Link', '4wp-social' );
		}
		foreach ( $rules as $needle => $label ) {
			if ( false !== strpos( $format, $needle ) ) {
				return $label;
			}
		}

		return __( 'Note', '4wp-social' );
	}
}
