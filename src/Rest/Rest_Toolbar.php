<?php
/**
 * REST: content of the front-end toolbar.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Rest;

use ForWP\Social\Modules\Toolbar\Toolbar;
use WP_Error;
use WP_REST_Request;
use WP_REST_Response;

defined( 'ABSPATH' ) || exit;

/**
 * GET /toolbar.
 */
final class Rest_Toolbar {

	/**
	 * Hook the route.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'routes' ) );
	}

	/**
	 * Register the route.
	 */
	public static function routes(): void {
		register_rest_route(
			Rest_Oauth::NAMESPACE_V1,
			'/toolbar',
			array(
				'methods'             => 'GET',
				'callback'            => array( self::class, 'show' ),
				'permission_callback' => static fn(): bool => current_user_can( Toolbar::CAP ),
				'args'                => array(
					'view' => array(
						'type'    => 'string',
						'enum'    => array( Toolbar::HOME, Toolbar::ARCHIVE, Toolbar::SINGLE ),
						'default' => Toolbar::HOME,
					),
					'id'   => array(
						'type'    => 'integer',
						'default' => 0,
					),
					'type' => array(
						'type'    => 'string',
						'default' => '',
					),
				),
			)
		);
	}

	/**
	 * Sections of one page.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function show( WP_REST_Request $request ) {
		$view = (string) $request->get_param( 'view' );
		$id   = (int) $request->get_param( 'id' );
		$type = sanitize_key( (string) $request->get_param( 'type' ) );

		if ( ( Toolbar::SINGLE === $view && ! get_post( $id ) ) || ( Toolbar::ARCHIVE === $view && ! post_type_exists( $type ) ) ) {
			return new WP_Error( 'forwp_social_toolbar', __( 'Nothing to show for this page.', '4wp-social' ), array( 'status' => 404 ) );
		}

		return new WP_REST_Response( Toolbar::data( $view, $id, $type ) );
	}
}
