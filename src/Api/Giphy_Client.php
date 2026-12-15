<?php
/**
 * GIPHY API: upload a GIF, read a GIF, check the key.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The key goes as the api_key parameter (GIPHY has no header auth).
 */
final class Giphy_Client {

	public const UPLOAD_URL = 'https://upload.giphy.com/v1/gifs';
	public const API_URL    = 'https://api.giphy.com/v1';

	/**
	 * GIPHY accepts animated GIFs or video files up to 100 MB.
	 */
	public const MAX_BYTES = 104857600;

	/**
	 * Client for one key.
	 *
	 * @param string $api_key  API key.
	 * @param string $username GIPHY channel username (approved apps only; '' = none).
	 */
	public function __construct( private string $api_key, private string $username = '' ) {}

	/**
	 * Check the key with one read request.
	 *
	 * @return array<string, mixed>|WP_Error GIPHY meta object.
	 */
	public function check_key() {
		$response = Http::request(
			'GET',
			add_query_arg(
				array(
					'api_key' => $this->api_key,
					'limit'   => 1,
				),
				self::API_URL . '/gifs/trending'
			)
		);

		return self::meta_or_error( $response, __( 'GIPHY did not accept the API key.', '4wp-social' ) );
	}

	/**
	 * Upload a local file.
	 *
	 * @param string             $path       File path.
	 * @param array<int, string> $tags       Tags.
	 * @param string             $source_url Source page (source_post_url).
	 * @return array<string, mixed>|WP_Error Decoded response.
	 */
	public function upload( string $path, array $tags, string $source_url ) {
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'forwp_social_giphy_file', __( 'The GIF file is not readable.', '4wp-social' ) );
		}
		$size = (int) filesize( $path );
		if ( $size > self::MAX_BYTES ) {
			return new WP_Error( 'forwp_social_giphy_file', __( 'GIPHY accepts files up to 100 MB.', '4wp-social' ) );
		}

		$data = Http::read_chunk( $path, 0, $size );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$fields = array_filter(
			array(
				'api_key'         => $this->api_key,
				'username'        => $this->username,
				'tags'            => implode( ',', $tags ),
				'source_post_url' => $source_url,
			),
			static fn( string $value ): bool => '' !== $value
		);

		$boundary = 'forwp' . wp_generate_password( 24, false );
		$response = Http::request(
			'POST',
			self::UPLOAD_URL,
			array(
				'timeout' => 120,
				'headers' => array( 'Content-Type' => 'multipart/form-data; boundary=' . $boundary ),
				'body'    => self::multipart( $boundary, $fields, 'file', basename( $path ), self::mime( $path ), $data ),
			)
		);

		$meta = self::meta_or_error( $response, __( 'GIPHY did not accept the upload.', '4wp-social' ) );

		return is_wp_error( $meta ) ? $meta : (array) $response['json'];
	}

	/**
	 * GIF object by id.
	 *
	 * @param string $id GIF id.
	 * @return array<string, mixed>|WP_Error
	 */
	public function gif( string $id ) {
		$response = Http::request( 'GET', add_query_arg( 'api_key', $this->api_key, self::API_URL . '/gifs/' . rawurlencode( $id ) ) );
		$meta     = self::meta_or_error( $response, __( 'The GIF was not found on GIPHY.', '4wp-social' ) );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}

		return is_array( $response['json']['data'] ?? null ) ? $response['json']['data'] : array();
	}

	/**
	 * Body of a multipart/form-data request.
	 *
	 * @param string                $boundary Boundary.
	 * @param array<string, string> $fields   Text fields.
	 * @param string                $name     File field name.
	 * @param string                $filename File name.
	 * @param string                $mime     File type.
	 * @param string                $bytes    File contents.
	 */
	public static function multipart( string $boundary, array $fields, string $name, string $filename, string $mime, string $bytes ): string {
		$body = '';
		foreach ( $fields as $key => $value ) {
			$body .= '--' . $boundary . "\r\n" . 'Content-Disposition: form-data; name="' . $key . '"' . "\r\n\r\n" . $value . "\r\n";
		}
		$body .= '--' . $boundary . "\r\n" . 'Content-Disposition: form-data; name="' . $name . '"; filename="' . str_replace( '"', '', $filename ) . '"' . "\r\n";
		$body .= 'Content-Type: ' . $mime . "\r\n\r\n" . $bytes . "\r\n";

		return $body . '--' . $boundary . "--\r\n";
	}

	/**
	 * File type by extension.
	 *
	 * @param string $path File path.
	 */
	public static function mime( string $path ): string {
		$types = array(
			'gif'  => 'image/gif',
			'mp4'  => 'video/mp4',
			'mov'  => 'video/quicktime',
			'webm' => 'video/webm',
		);

		return $types[ strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ] ?? 'application/octet-stream';
	}

	/**
	 * GIPHY meta object, or an error with its message and HTTP status.
	 *
	 * @param array<string, mixed>|WP_Error $response Http::request result.
	 * @param string                        $fallback Fallback text.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function meta_or_error( $response, string $fallback ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		$meta   = is_array( $response['json']['meta'] ?? null ) ? $response['json']['meta'] : array();
		$status = (int) ( $meta['status'] ?? $response['code'] );
		if ( $response['code'] >= 200 && $response['code'] < 300 && $status >= 200 && $status < 300 ) {
			return $meta;
		}

		$message = (string) ( $meta['msg'] ?? ( $response['json']['message'] ?? '' ) );

		return new WP_Error(
			'forwp_social_giphy',
			'' !== $message ? sprintf( '%s (HTTP %d)', $message, $response['code'] ) : sprintf( '%s (HTTP %d)', $fallback, $response['code'] ),
			array( 'status' => (int) $response['code'] )
		);
	}
}
