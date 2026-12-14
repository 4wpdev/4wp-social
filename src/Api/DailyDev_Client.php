<?php
/**
 * daily.dev (Public API v1): profile, squads and squad posts.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticates with an API token.
 */
final class DailyDev_Client {

	public const ENDPOINT = 'https://api.daily.dev/public/v1';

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
	 * Account of the token and its squads.
	 *
	 * @return array{username: string, squads: array<int, array{id: string, name: string, handle: string, api_posting: bool}>}|WP_Error
	 */
	public function me() {
		$profile = $this->send( 'GET', '/profile/' );
		if ( is_wp_error( $profile ) ) {
			return $profile;
		}
		$squads = $this->send( 'GET', '/squads/?limit=50' );
		if ( is_wp_error( $squads ) ) {
			return $squads;
		}

		// The profile comes without the "data" wrapper, lists with it.
		$profile = is_array( $profile['data'] ?? null ) ? $profile['data'] : $profile;

		return array(
			'username' => (string) ( $profile['username'] ?? '' ),
			'squads'   => self::squads( (array) ( $squads['data'] ?? array() ) ),
		);
	}

	/**
	 * @param string                $squad  Squad id or handle.
	 * @param array<string, string> $fields url + commentary, or title + content + imageUrl.
	 * @return array<string, mixed>|WP_Error Post: id, status, url.
	 */
	public function create_post( string $squad, array $fields ) {
		return $this->item( $this->send( 'POST', '/squads/' . rawurlencode( $squad ) . '/posts', $fields ) );
	}

	/**
	 * @param string                $post_id Post id.
	 * @param array<string, string> $fields  title, content.
	 * @return array<string, mixed>|WP_Error Post: id, permalink.
	 */
	public function update_post( string $post_id, array $fields ) {
		return $this->item( $this->send( 'PATCH', '/posts/' . rawurlencode( $post_id ), $fields ) );
	}

	/**
	 * Rows of "List my squads". Pure.
	 *
	 * @param array<int, mixed> $rows Response rows.
	 * @return array<int, array{id: string, name: string, handle: string, api_posting: bool}>
	 */
	public static function squads( array $rows ): array {
		$out = array();
		foreach ( $rows as $row ) {
			$squad = is_array( $row ) && is_array( $row['squad'] ?? null ) ? $row['squad'] : array();
			if ( empty( $squad['id'] ) ) {
				continue;
			}
			$out[] = array(
				'id'          => (string) $squad['id'],
				'name'        => (string) ( $squad['name'] ?? '' ),
				'handle'      => (string) ( $squad['handle'] ?? '' ),
				'api_posting' => ! empty( $squad['features']['apiPosting'] ),
			);
		}

		return $out;
	}

	/**
	 * JSON of a successful response, or an error with the daily.dev message and HTTP status. Pure.
	 *
	 * @param array{code: int, body: string, json: array<string, mixed>|null} $response Response.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function parse( array $response ) {
		$json = is_array( $response['json'] ) ? $response['json'] : array();
		if ( $response['code'] >= 200 && $response['code'] < 300 ) {
			return $json;
		}

		// "error" is a short code, "message" is the text for people.
		$message = is_string( $json['message'] ?? null ) && '' !== $json['message']
			? $json['message']
			: Http::error_message( $response, __( 'daily.dev refused the request.', '4wp-social' ) );

		return new WP_Error( 'forwp_social_dailydev', $message, array( 'status' => (int) $response['code'] ) );
	}

	/**
	 * @param array<string, mixed>|WP_Error $response Response.
	 * @return array<string, mixed>|WP_Error
	 */
	private function item( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( empty( $response['data']['id'] ) ) {
			return new WP_Error( 'forwp_social_dailydev', __( 'daily.dev answered without an id. Check the squad before publishing again.', '4wp-social' ) );
		}

		return $response['data'];
	}

	/**
	 * @param string                $method HTTP method.
	 * @param string                $path   Path with the leading slash.
	 * @param array<string, string> $fields JSON body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function send( string $method, string $path, array $fields = array() ) {
		$headers  = array( 'Authorization' => 'Bearer ' . $this->token );
		$response = 'GET' === $method
			? Http::request( $method, self::ENDPOINT . $path, array( 'headers' => $headers ) )
			: Http::json( $method, self::ENDPOINT . $path, $fields, $headers );

		return is_wp_error( $response ) ? $response : self::parse( $response );
	}
}
