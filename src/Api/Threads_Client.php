<?php
/**
 * Threads API (graph.threads.net): container → threads_publish (ADR 0009).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Calls on behalf of the connected Threads user (user_id from the code exchange, else "me").
 */
final class Threads_Client {

	public const API_VERSION = 'v1.0';

	/**
	 * Docs use graph.threads.com; graph.threads.net is also accepted.
	 */
	public const GRAPH_URL = 'https://graph.threads.com/';

	/**
	 * @var string
	 */
	private $token;

	/**
	 * @var string
	 */
	private $user;

	/**
	 * @param string $access_token Threads user token.
	 * @param string $user_id      Threads user ID ('' = me).
	 */
	public function __construct( string $access_token, string $user_id = '' ) {
		$this->token = $access_token;
		$this->user  = '' !== $user_id ? rawurlencode( $user_id ) : 'me';
	}

	/**
	 * Create a media container.
	 *
	 * @param array<string, string> $params media_type, text, image_url, link_attachment.
	 * @return string|WP_Error Container ID.
	 */
	public function create_container( array $params ) {
		$res = $this->call( 'POST', $this->user . '/threads', array_filter( $params, static fn( $v ): bool => '' !== (string) $v ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return empty( $res['id'] ) ? new WP_Error( 'forwp_social_threads_container', __( 'Threads returned no container ID.', '4wp-social' ) ) : (string) $res['id'];
	}

	/**
	 * Container status: FINISHED, IN_PROGRESS, ERROR, EXPIRED, PUBLISHED.
	 *
	 * @param string $container_id Container ID.
	 * @return array<string, mixed>|WP_Error status, error_message.
	 */
	public function container_status( string $container_id ) {
		return $this->call( 'GET', rawurlencode( $container_id ), array( 'fields' => 'status,error_message' ) );
	}

	/**
	 * Publish a finished container.
	 *
	 * @param string $container_id Container ID.
	 * @return string|WP_Error Media ID.
	 */
	public function publish( string $container_id ) {
		$res = $this->call( 'POST', $this->user . '/threads_publish', array( 'creation_id' => $container_id ) );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return empty( $res['id'] ) ? new WP_Error( 'forwp_social_threads_publish', __( 'Threads returned no post ID.', '4wp-social' ) ) : (string) $res['id'];
	}

	/**
	 * Public URL of a post ('' when unknown).
	 *
	 * @param string $media_id Media ID.
	 */
	public function permalink( string $media_id ): string {
		$res = $this->call( 'GET', rawurlencode( $media_id ), array( 'fields' => 'permalink' ) );

		return is_wp_error( $res ) ? '' : (string) ( $res['permalink'] ?? '' );
	}

	/**
	 * Connected profile.
	 *
	 * @return array<string, mixed>|WP_Error id, username.
	 */
	public function me() {
		return $this->call( 'GET', $this->user, array( 'fields' => 'id,username' ) );
	}

	/**
	 * Graph call. The error carries the HTTP status in data['status'].
	 *
	 * @param string               $method GET|POST.
	 * @param string               $path   Path after the version.
	 * @param array<string, mixed> $params Query (GET) or form body (POST).
	 * @return array<string, mixed>|WP_Error
	 */
	private function call( string $method, string $path, array $params ) {
		$url    = self::GRAPH_URL . self::API_VERSION . '/' . ltrim( $path, '/' );
		$params = array_merge( $params, array( 'access_token' => $this->token ) );
		$args   = array();
		if ( 'GET' === $method ) {
			$url = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $params ) ), $url );
		} else {
			$args['body'] = $params;
		}

		$res = Http::request( $method, $url, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] < 200 || $res['code'] >= 300 ) {
			return new WP_Error(
				'forwp_social_threads',
				Http::error_message( $res, __( 'Threads request failed.', '4wp-social' ) ),
				array( 'status' => (int) $res['code'] )
			);
		}

		return (array) $res['json'];
	}
}
