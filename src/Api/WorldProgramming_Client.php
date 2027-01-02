<?php
/**
 * World Programming Society (worldprogramming.org): posts API.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticates with an API token that has the "Posts" permission.
 */
final class WorldProgramming_Client {

	public const ENDPOINT = 'https://www.worldprogramming.org/api/posts';

	/**
	 * Public address of a post.
	 */
	private const POST_URL = 'https://www.worldprogramming.org/posts/';

	/**
	 * @var string
	 */
	private $token;

	/**
	 * @param string $token API token.
	 */
	public function __construct( string $token ) {
		$this->token = trim( $token );
	}

	/**
	 * Posts of the account. The API has no profile request, so this is also the token check.
	 *
	 * @return int|WP_Error Number of posts.
	 */
	public function count_posts() {
		$response = $this->send( 'GET', '' );

		return is_wp_error( $response ) ? $response : (int) ( $response['meta']['total'] ?? 0 );
	}

	/**
	 * @param array<string, string> $fields title, summary, body, source_url.
	 * @return array{slug: string, url: string}|WP_Error
	 */
	public function create_post( array $fields ) {
		return self::item( $this->send( 'POST', '', $fields ) );
	}

	/**
	 * @param string                $slug   Post slug.
	 * @param array<string, string> $fields Changed fields.
	 * @return array{slug: string, url: string}|WP_Error
	 */
	public function update_post( string $slug, array $fields ) {
		return self::item( $this->send( 'PATCH', '/' . rawurlencode( $slug ), $fields ), $slug );
	}

	/**
	 * Slug and address from a response, with or without the "data" wrapper. Pure.
	 *
	 * @param array<string, mixed>|WP_Error $response Parsed response.
	 * @param string                        $slug     Slug to keep when the answer has none (update).
	 * @return array{slug: string, url: string}|WP_Error
	 */
	public static function item( $response, string $slug = '' ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		$post = is_array( $response['data'] ?? null ) ? $response['data'] : $response;
		$slug = is_string( $post['slug'] ?? null ) && '' !== $post['slug'] ? $post['slug'] : $slug;
		if ( '' === $slug ) {
			return new WP_Error( 'forwp_social_wps', __( 'World Programming answered without a slug. Check "My Posts" there before publishing again.', '4wp-social' ) );
		}
		$url = is_string( $post['url'] ?? null ) ? $post['url'] : '';

		return array(
			'slug' => $slug,
			'url'  => 0 === strpos( $url, 'https://' ) ? $url : self::POST_URL . rawurlencode( $slug ),
		);
	}

	/**
	 * JSON of a successful response, or an error with the message of the platform and the HTTP status. Pure.
	 *
	 * @param array{code: int, body: string, json: array<string, mixed>|null} $response Response.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function parse( array $response ) {
		$json = is_array( $response['json'] ) ? $response['json'] : array();
		if ( $response['code'] >= 200 && $response['code'] < 300 ) {
			return $json;
		}

		// "message" shows only the first of several field errors.
		$messages = array();
		foreach ( (array) ( $json['errors'] ?? array() ) as $field ) {
			$messages = array_merge( $messages, array_filter( (array) $field, 'is_string' ) );
		}
		if ( 401 === $response['code'] ) {
			$message = __( 'World Programming does not accept the API token. Create a new one with the Posts permission.', '4wp-social' );
		} elseif ( $messages ) {
			$message = implode( ' ', $messages );
		} elseif ( is_string( $json['message'] ?? null ) && '' !== $json['message'] ) {
			$message = $json['message'];
		} else {
			$message = Http::error_message( $response, __( 'World Programming refused the request.', '4wp-social' ) );
		}

		return new WP_Error( 'forwp_social_wps', $message, array( 'status' => (int) $response['code'] ) );
	}

	/**
	 * @param string                $method HTTP method.
	 * @param string                $path   Path after /api/posts.
	 * @param array<string, string> $fields JSON body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function send( string $method, string $path, array $fields = array() ) {
		$headers  = array(
			'Authorization' => 'Bearer ' . $this->token,
			'Accept'        => 'application/json',
		);
		$response = 'GET' === $method
			? Http::request( $method, self::ENDPOINT . $path, array( 'headers' => $headers ) )
			: Http::json( $method, self::ENDPOINT . $path, $fields, $headers );

		return is_wp_error( $response ) ? $response : self::parse( $response );
	}
}
