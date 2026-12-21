<?php
/**
 * Mastodon REST API: account check, media upload, status create (ADR 0022).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Bearer calls to one instance. Redirects are not followed, so the token never leaves that host.
 */
final class Mastodon_Client {

	public const DEFAULT_INSTANCE = 'https://mastodon.social';

	/**
	 * Instance base URL without a trailing slash.
	 *
	 * @var string
	 */
	private $instance;

	/**
	 * Access token.
	 *
	 * @var string
	 */
	private $token;

	/**
	 * Client for one account.
	 *
	 * @param string $instance Instance base URL.
	 * @param string $token    Access token.
	 */
	public function __construct( string $instance, string $token ) {
		$this->instance = rtrim( $instance, '/' );
		$this->token    = $token;
	}

	/**
	 * Account of the token (scope "profile").
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function verify() {
		$res = $this->send( 'GET', 'api/v1/accounts/verify_credentials' );
		if ( is_wp_error( $res ) ) {
			return $res;
		}

		return '' !== (string) ( $res['json']['username'] ?? '' ) ? $res['json'] : new WP_Error( 'forwp_social_mastodon', __( 'Mastodon returned no account.', '4wp-social' ) );
	}

	/**
	 * Upload a file. Images are ready at once (200), video is processed afterwards (202).
	 *
	 * @param string $path        Local path.
	 * @param string $description Alt text.
	 * @param string $thumbnail   Local path of a video thumbnail ('' = none).
	 * @return array{id: string, ready: bool}|WP_Error
	 */
	public function upload( string $path, string $description, string $thumbnail = '' ) {
		$files = array( 'file' => $path );
		if ( '' !== $thumbnail ) {
			$files['thumbnail'] = $thumbnail;
		}
		$form = self::multipart( array( 'description' => $description ), $files );
		if ( is_wp_error( $form ) ) {
			return $form;
		}

		$res = $this->send( 'POST', 'api/v2/media', array( 'Content-Type' => 'multipart/form-data; boundary=' . $form['boundary'] ), $form['body'], 300 );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = (string) ( $res['json']['id'] ?? '' );
		if ( '' === $id ) {
			return new WP_Error( 'forwp_social_mastodon', __( 'Mastodon returned no media ID.', '4wp-social' ) );
		}

		return array(
			'id'    => $id,
			'ready' => 200 === $res['code'] && ! empty( $res['json']['url'] ),
		);
	}

	/**
	 * Whether an uploaded file is processed (206 = not yet).
	 *
	 * @param string $id Media ID.
	 * @return bool|WP_Error
	 */
	public function media_ready( string $id ) {
		$res = $this->send( 'GET', 'api/v1/media/' . rawurlencode( $id ) );

		return is_wp_error( $res ) ? $res : 200 === $res['code'] && ! empty( $res['json']['url'] );
	}

	/**
	 * Publish a status. The same key within an hour returns the first status instead of a second one.
	 *
	 * @param array<string, mixed> $status Fields: status, visibility, media_ids.
	 * @param string               $key    Idempotency key.
	 * @return array{id: string, url: string}|WP_Error
	 */
	public function create_status( array $status, string $key ) {
		$res = $this->send(
			'POST',
			'api/v1/statuses',
			array(
				'Content-Type'    => 'application/json; charset=UTF-8',
				'Idempotency-Key' => $key,
			),
			(string) wp_json_encode( $status )
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		$id = (string) ( $res['json']['id'] ?? '' );

		return '' === $id
			? new WP_Error( 'forwp_social_mastodon', __( 'Mastodon returned no post ID.', '4wp-social' ) )
			: array(
				'id'  => $id,
				'url' => (string) ( $res['json']['url'] ?? '' ),
			);
	}

	/**
	 * Build a multipart/form-data body.
	 *
	 * @param array<string, string> $fields Text fields; empty ones are skipped.
	 * @param array<string, string> $files  Field name => path.
	 * @return array{boundary: string, body: string}|WP_Error
	 */
	public static function multipart( array $fields, array $files ) {
		$boundary = 'forwp' . bin2hex( random_bytes( 16 ) );
		$body     = '';
		foreach ( $fields as $name => $value ) {
			if ( '' !== $value ) {
				$body .= '--' . $boundary . "\r\nContent-Disposition: form-data; name=\"" . $name . "\"\r\n\r\n" . $value . "\r\n";
			}
		}
		foreach ( $files as $name => $file ) {
			$data = Http::read_chunk( $file, 0, (int) filesize( $file ) );
			if ( is_wp_error( $data ) ) {
				return $data;
			}
			$type  = (string) ( wp_check_filetype( $file )['type'] ?? '' );
			$body .= '--' . $boundary . "\r\n"
				. 'Content-Disposition: form-data; name="' . $name . '"; filename="' . str_replace( '"', '', basename( $file ) ) . "\"\r\n"
				. 'Content-Type: ' . ( '' !== $type ? $type : 'application/octet-stream' ) . "\r\n\r\n"
				. $data . "\r\n";
		}

		return array(
			'boundary' => $boundary,
			'body'     => $body . '--' . $boundary . "--\r\n",
		);
	}

	/**
	 * Send a request. The error carries the HTTP status in its data.
	 *
	 * @param string                $method  Method.
	 * @param string                $path    Path on the instance.
	 * @param array<string, string> $headers Extra headers.
	 * @param string|null           $body    Raw body.
	 * @param int                   $timeout Seconds.
	 * @return array{code: int, json: array<string, mixed>}|WP_Error
	 */
	private function send( string $method, string $path, array $headers = array(), ?string $body = null, int $timeout = 60 ) {
		$args = array(
			'headers'     => array_merge( array( 'Authorization' => 'Bearer ' . $this->token ), $headers ),
			'timeout'     => $timeout,
			'redirection' => 0,
		);
		if ( null !== $body ) {
			$args['body'] = $body;
		}

		$res = Http::request( $method, $this->instance . '/' . $path, $args );
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] < 200 || $res['code'] >= 300 ) {
			return new WP_Error(
				'forwp_social_mastodon',
				Http::error_message( $res, __( 'Mastodon request failed.', '4wp-social' ) ),
				array( 'status' => $res['code'] )
			);
		}

		return array(
			'code' => $res['code'],
			'json' => is_array( $res['json'] ) ? $res['json'] : array(),
		);
	}
}
