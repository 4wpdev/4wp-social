<?php
/**
 * Dailymotion API v2: token, channels, video upload, create and status (ADR 0023).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Server-to-server calls with a private API key (client_credentials). Redirects are not followed.
 */
final class Dailymotion_Client {

	public const TOKEN_URL = 'https://oauth2.dailymotion.com/v2/token';
	public const API_BASE  = 'https://api.dailymotion.com/v2/';
	public const SCOPES    = 'account.read video.manage';

	/**
	 * Private API key.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * API secret.
	 *
	 * @var string
	 */
	private $secret;

	/**
	 * Access token of this request (lives 30 minutes, never stored).
	 *
	 * @var string
	 */
	private $token = '';

	/**
	 * Client for one key.
	 *
	 * @param string $key    Private API key.
	 * @param string $secret API secret.
	 */
	public function __construct( string $key, string $secret ) {
		$this->key    = $key;
		$this->secret = $secret;
	}

	/**
	 * Channels (profiles) the key can manage.
	 *
	 * @return array<int, array{id: string, name: string}>|WP_Error
	 */
	public function profiles() {
		$json = $this->api( 'GET', 'me' );
		if ( is_wp_error( $json ) ) {
			return $json;
		}

		$out = array();
		foreach ( (array) ( $json['profiles'] ?? array() ) as $profile ) {
			if ( is_array( $profile ) && '' !== (string) ( $profile['profile_id'] ?? '' ) ) {
				$out[] = array(
					'id'   => (string) $profile['profile_id'],
					'name' => (string) ( $profile['name'] ?? '' ),
				);
			}
		}

		return $out ? $out : new WP_Error( 'forwp_social_dailymotion', __( 'Dailymotion returned no channel for this API key.', '4wp-social' ) );
	}

	/**
	 * Send the file to an upload server.
	 *
	 * @param string $path Local path.
	 * @return string|WP_Error URL of the uploaded file for create_video().
	 */
	public function upload( string $path ) {
		$session = $this->api( 'POST', 'files/upload_sessions' );
		if ( is_wp_error( $session ) ) {
			return $session;
		}
		$url = (string) ( $session['upload_url'] ?? '' );
		if ( ! self::is_own_url( $url ) ) {
			return new WP_Error( 'forwp_social_dailymotion', __( 'Dailymotion returned no upload address.', '4wp-social' ) );
		}

		$form = Mastodon_Client::multipart( array(), array( 'file' => $path ) );
		if ( is_wp_error( $form ) ) {
			return $form;
		}
		$json = self::expect(
			Http::request(
				'POST',
				$url,
				array(
					'headers'     => array( 'Content-Type' => 'multipart/form-data; boundary=' . $form['boundary'] ),
					'body'        => $form['body'],
					'timeout'     => 600,
					'redirection' => 0,
				)
			),
			__( 'Dailymotion upload failed.', '4wp-social' )
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$file = (string) ( $json['url'] ?? '' );

		return '' !== $file ? $file : new WP_Error( 'forwp_social_dailymotion', __( 'Dailymotion returned no file URL.', '4wp-social' ) );
	}

	/**
	 * Create and publish the video.
	 *
	 * @param string               $profile_id Channel.
	 * @param array<string, mixed> $video      Fields of POST /profiles/{id}/videos.
	 * @return string|WP_Error Video ID.
	 */
	public function create_video( string $profile_id, array $video ) {
		$json = $this->api( 'POST', 'profiles/' . rawurlencode( $profile_id ) . '/videos', $video );
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$id = (string) ( $json['video_id'] ?? '' );

		return '' !== $id ? $id : new WP_Error( 'forwp_social_dailymotion', __( 'Dailymotion returned no video ID.', '4wp-social' ), array( 'status' => 200 ) );
	}

	/**
	 * Encoding status and URL of a video.
	 *
	 * @param string $id Video ID.
	 * @return array{status: string, url: string}|WP_Error
	 */
	public function video( string $id ) {
		$json = $this->api( 'GET', 'videos/' . rawurlencode( $id ) . '?fields=video_url,processing.encoding_status' );
		if ( is_wp_error( $json ) ) {
			return $json;
		}

		return array(
			'status' => (string) ( $json['processing']['encoding_status'] ?? '' ),
			'url'    => (string) ( $json['video_url'] ?? '' ),
		);
	}

	/**
	 * Whether a URL is HTTPS on dailymotion.com. Pure.
	 *
	 * @param string $url URL.
	 */
	public static function is_own_url( string $url ): bool {
		return 1 === preg_match( '~^https://(?:[a-z0-9-]+\.)+dailymotion\.com(?::443)?/~i', $url );
	}

	/**
	 * API call with the access token.
	 *
	 * @param string                    $method  Method.
	 * @param string                    $path    Path after /v2/.
	 * @param array<string, mixed>|null $payload JSON body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function api( string $method, string $path, ?array $payload = null ) {
		$token = $this->token();
		if ( is_wp_error( $token ) ) {
			return $token;
		}

		$args = array(
			'headers'     => array(
				'Authorization' => 'Bearer ' . $token,
				'Accept'        => 'application/json',
			),
			'timeout'     => 60,
			'redirection' => 0,
		);
		if ( null !== $payload ) {
			$args['headers']['Content-Type'] = 'application/json';
			$args['body']                    = (string) wp_json_encode( $payload );
		}

		return self::expect( Http::request( $method, self::API_BASE . $path, $args ), __( 'Dailymotion request failed.', '4wp-social' ) );
	}

	/**
	 * Access token, requested once per client.
	 *
	 * @return string|WP_Error
	 */
	private function token() {
		if ( '' !== $this->token ) {
			return $this->token;
		}

		$json = self::expect(
			Http::request(
				'POST',
				self::TOKEN_URL,
				array(
					'headers'     => array( 'Accept' => 'application/json' ),
					'body'        => array(
						'grant_type'    => 'client_credentials',
						'client_id'     => $this->key,
						'client_secret' => $this->secret,
						'scope'         => self::SCOPES,
					),
					'redirection' => 0,
				)
			),
			__( 'Dailymotion did not accept the API key.', '4wp-social' )
		);
		if ( is_wp_error( $json ) ) {
			return $json;
		}
		$this->token = (string) ( $json['access_token'] ?? '' );

		return '' !== $this->token ? $this->token : new WP_Error( 'forwp_social_dailymotion', __( 'Dailymotion returned no access token.', '4wp-social' ) );
	}

	/**
	 * JSON of a 2xx response, else an error with the HTTP status in its data.
	 *
	 * @param array<string, mixed>|WP_Error $res      Response.
	 * @param string                        $fallback Fallback text.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function expect( $res, string $fallback ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( $res['code'] < 200 || $res['code'] >= 300 ) {
			return new WP_Error( 'forwp_social_dailymotion', Http::error_message( $res, $fallback ), array( 'status' => $res['code'] ) );
		}

		return is_array( $res['json'] ) ? $res['json'] : array();
	}
}
