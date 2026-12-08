<?php
/**
 * Tumblr API v2: user info, NPF post create, post lookup (ADR 0012).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Bearer OAuth2 calls. Tumblr requires the same User-Agent on every request.
 */
final class Tumblr_Client {

	public const API_URL = 'https://api.tumblr.com/v2/';

	/**
	 * OAuth2 access token.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Client for one access token.
	 *
	 * @param string $access_token OAuth2 access token.
	 */
	public function __construct( string $access_token ) {
		$this->token = $access_token;
	}

	/**
	 * Same User-Agent for every request (Tumblr API requirement).
	 */
	public static function user_agent(): string {
		return '4WP-Social/' . ( defined( 'FORWP_SOCIAL_VERSION' ) ? FORWP_SOCIAL_VERSION : '1' ) . ' (WordPress)';
	}

	/**
	 * Connected user: name and blogs (name, url, title, primary, type, uuid when given).
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function user_info() {
		$res = $this->call( 'GET', 'user/info', array() );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return is_array( $res['user'] ?? null ) ? $res['user'] : new WP_Error( 'forwp_social_tumblr', __( 'Tumblr returned no user.', '4wp-social' ) );
	}

	/**
	 * Create an NPF post. Files go as multipart parts named by the media "identifier".
	 *
	 * @param string                $blog  Blog identifier (name, hostname or uuid).
	 * @param array<string, mixed>  $post  NPF body: content, tags, state, source_url.
	 * @param array<string, string> $files identifier => local file path.
	 * @return string|WP_Error Post ID.
	 */
	public function create_post( string $blog, array $post, array $files = array() ) {
		$path = 'blog/' . rawurlencode( $blog ) . '/posts';
		if ( $files ) {
			$body = self::multipart( $post, $files );
			if ( is_wp_error( $body ) ) {
				return $body;
			}
			$res = $this->send( 'POST', $path, array( 'Content-Type' => 'multipart/form-data; boundary=' . $body['boundary'] ), $body['body'] );
		} else {
			$res = $this->send( 'POST', $path, array( 'Content-Type' => 'application/json; charset=UTF-8' ), (string) wp_json_encode( $post ) );
		}
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		$id = (string) ( $res['id_string'] ?? $res['id'] ?? '' );

		return '' === $id ? new WP_Error( 'forwp_social_tumblr', __( 'Tumblr returned no post ID.', '4wp-social' ) ) : $id;
	}

	/**
	 * Public URL of a post ('' when unknown).
	 *
	 * @param string $blog    Blog identifier.
	 * @param string $post_id Post ID.
	 */
	public function post_url( string $blog, string $post_id ): string {
		$res = $this->call( 'GET', 'blog/' . rawurlencode( $blog ) . '/posts', array( 'id' => $post_id ) );
		if ( is_wp_error( $res ) ) {
			return '';
		}
		$post = is_array( $res['posts'][0] ?? null ) ? $res['posts'][0] : array();

		return (string) ( $post['post_url'] ?? '' );
	}

	/**
	 * Build a multipart/form-data body: a "json" part with the post, then one part per file.
	 *
	 * @param array<string, mixed>  $post  NPF body.
	 * @param array<string, string> $files identifier => path.
	 * @return array{boundary: string, body: string}|WP_Error
	 */
	public static function multipart( array $post, array $files ) {
		$boundary = 'forwp' . md5( (string) wp_rand() . microtime() );
		$body     = '--' . $boundary . "\r\n"
			. "Content-Disposition: form-data; name=\"json\"\r\n"
			. "Content-Type: application/json\r\n\r\n"
			. (string) wp_json_encode( $post ) . "\r\n";

		foreach ( $files as $identifier => $file ) {
			$data = Http::read_chunk( $file, 0, (int) filesize( $file ) );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$type  = (string) ( wp_check_filetype( $file )['type'] ?? '' );
			$body .= '--' . $boundary . "\r\n"
				. 'Content-Disposition: form-data; name="' . $identifier . '"; filename="' . basename( $file ) . "\"\r\n"
				. 'Content-Type: ' . ( '' !== $type ? $type : 'application/octet-stream' ) . "\r\n\r\n"
				. $data . "\r\n";
		}

		return array(
			'boundary' => $boundary,
			'body'     => $body . '--' . $boundary . "--\r\n",
		);
	}

	/**
	 * Error text from a Tumblr body: errors[0].detail / title, meta.msg, then OAuth error_description.
	 *
	 * @param array{code: int, body: string, json: array<string, mixed>|null} $res      Response.
	 * @param string                                                          $fallback Fallback.
	 */
	public static function error_message( array $res, string $fallback ): string {
		$json  = is_array( $res['json'] ) ? $res['json'] : array();
		$first = is_array( $json['errors'][0] ?? null ) ? $json['errors'][0] : array();
		$text  = trim( (string) ( $first['detail'] ?? $first['title'] ?? '' ) );
		if ( '' !== $text ) {
			$code = (int) ( $first['code'] ?? 0 );

			return $code > 0 ? sprintf( '%s (%d)', $text, $code ) : $text;
		}
		if ( ! empty( $json['meta']['msg'] ) && 2 !== intdiv( (int) $res['code'], 100 ) ) {
			return sprintf( '%s (HTTP %d)', (string) $json['meta']['msg'], (int) $res['code'] );
		}

		return Http::error_message( $res, $fallback );
	}

	/**
	 * GET with query or POST with a form body; returns "response".
	 *
	 * @param string               $method GET|POST.
	 * @param string               $path   Path after /v2/.
	 * @param array<string, mixed> $params Query.
	 * @return array<string, mixed>|WP_Error
	 */
	private function call( string $method, string $path, array $params ) {
		if ( $params ) {
			$path = add_query_arg( array_map( 'rawurlencode', array_map( 'strval', $params ) ), $path );
		}

		return $this->send( $method, $path, array(), null );
	}

	/**
	 * Send a request. The error carries the HTTP status and Tumblr error code in its data.
	 *
	 * @param string                $method  Method.
	 * @param string                $path    Path after /v2/.
	 * @param array<string, string> $headers Extra headers.
	 * @param string|null           $body    Raw body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function send( string $method, string $path, array $headers, ?string $body ) {
		$args = array(
			'headers' => array_merge(
				array(
					'Authorization' => 'Bearer ' . $this->token,
					'User-Agent'    => self::user_agent(),
				),
				$headers
			),
			'timeout' => 60,
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$res = Http::request( $method, self::API_URL . ltrim( $path, '/' ), $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] < 200 || $res['code'] >= 300 ) {
			$json = is_array( $res['json'] ) ? $res['json'] : array();

			return new WP_Error(
				'forwp_social_tumblr',
				self::error_message( $res, __( 'Tumblr request failed.', '4wp-social' ) ),
				array(
					'status' => (int) $res['code'],
					'code'   => (int) ( $json['errors'][0]['code'] ?? 0 ),
				)
			);
		}

		return is_array( $res['json']['response'] ?? null ) ? $res['json']['response'] : array();
	}
}
