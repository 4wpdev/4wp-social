<?php
/**
 * Threads API OAuth: separate from the Meta (Facebook · Instagram) connection (ADR 0009).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\Http;
use ForWP\Social\Api\Threads_Client;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Code → short-lived token (1 hour) → long-lived token (60 days, th_exchange_token).
 * th_refresh_token works only for a token at least 24 hours old and not expired: an unused token dies after 60 days.
 * Threads issues no refresh token: the long-lived token is stored as refresh_token
 * and refresh() renews it via th_refresh_token, as Meta_OAuth_Provider does.
 */
final class Threads_OAuth_Provider implements OAuth_Provider_Interface {

	public const SLUG = 'threads.net';

	private const AUTH_URL = 'https://threads.com/oauth/authorize';

	private const SCOPES = array( 'threads_basic', 'threads_content_publish' );

	/**
	 * Lifetime used when Threads returns no expires_in.
	 */
	private const DEFAULT_TTL = 60 * DAY_IN_SECONDS;

	public function get_slug(): string {
		return self::SLUG;
	}

	public function get_label(): string {
		return 'Threads';
	}

	public function get_credential_labels(): array {
		return array(
			'client_id'     => __( 'Threads app ID', '4wp-social' ),
			'client_secret' => __( 'Threads app secret', '4wp-social' ),
			'console_url'   => 'https://developers.facebook.com/apps/',
		);
	}

	public function get_setup_guide(): array {
		return array(
			'console_url'           => 'https://developers.facebook.com/apps/',
			'console_label'         => __( 'Open Meta for Developers', '4wp-social' ),
			'account_hint'          => __( 'Sign in with the Threads account the posts should appear on.', '4wp-social' ),
			'steps'                 => array(
				__( 'Meta for Developers → <strong>Create app</strong> → use case <strong>Access the Threads API</strong>.', '4wp-social' ),
				__( '<strong>Use cases → Access the Threads API → Customize → Permissions</strong>: add <code>threads_basic</code> and <code>threads_content_publish</code>.', '4wp-social' ),
				__( '<strong>Settings</strong> of the use case: paste the Redirect URI above into <strong>Redirect Callback URLs</strong>, and also into the uninstall and delete callback fields → <strong>Save</strong>.', '4wp-social' ),
				__( '<strong>App settings → Basic</strong>: copy the <strong>Threads app ID</strong> and <strong>Threads app secret</strong> (not the Facebook App ID) into step 2.', '4wp-social' ),
				__( 'While the app is not published, add the account in <strong>App roles → Roles → Threads Testers</strong> and accept the invite in Threads → <strong>Settings → Account → Website permissions → Invites</strong>.', '4wp-social' ),
			),
			'notes'                 => array(
				__( 'Posts: text with a link preview, or the cover / featured image with the text. Threads fetches the image by URL, so the site must be public.', '4wp-social' ),
				__( 'Text over 500 characters is shortened (Threads counts an emoji by its UTF-8 bytes); the link at the end is kept.', '4wp-social' ),
				__( 'The token lives 60 days and is renewed when a post is sent. If nothing is posted for 60 days, Reconnect.', '4wp-social' ),
			),
			'public_https_required' => true,
			'loopback_allowed'      => false,
			'query_allowed'         => false,
		);
	}

	public function get_auth_url( string $client_id, string $redirect_uri, string $state ): string {
		$params = array(
			'client_id'     => $client_id,
			'redirect_uri'  => $redirect_uri,
			'scope'         => implode( ',', OAuth_Controller::scopes( self::SLUG, self::SCOPES ) ),
			'response_type' => 'code',
			'state'         => $state,
		);

		return self::AUTH_URL . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	public function exchange_code( array $credentials, string $code, string $redirect_uri ) {
		$res   = Http::request(
			'POST',
			Threads_Client::GRAPH_URL . 'oauth/access_token',
			array(
				'body' => array(
					'client_id'     => $credentials['client_id'],
					'client_secret' => $credentials['client_secret'],
					'grant_type'    => 'authorization_code',
					'redirect_uri'  => $redirect_uri,
					'code'          => $code,
				),
			)
		);
		$short = self::token_json( $res );
		if ( is_wp_error( $short ) ) {
			return $short;
		}

		$long = self::token_get(
			'access_token',
			array(
				'grant_type'    => 'th_exchange_token',
				'client_secret' => $credentials['client_secret'],
				'access_token'  => (string) $short['access_token'],
			)
		);

		$user_id = (string) ( $short['user_id'] ?? '' );

		return is_wp_error( $long ) ? self::normalize( $short, $user_id ) : self::normalize( $long, $user_id );
	}

	public function refresh( array $credentials, string $refresh_token ) {
		$res = self::token_get(
			'refresh_access_token',
			array(
				'grant_type'   => 'th_refresh_token',
				'access_token' => $refresh_token,
			)
		);

		return is_wp_error( $res ) ? $res : self::normalize( $res );
	}

	public function get_account_label( string $access_token ): string {
		$me = ( new Threads_Client( $access_token ) )->me();

		return is_wp_error( $me ) || empty( $me['username'] ) ? '' : '@' . (string) $me['username'];
	}

	/**
	 * GET a token endpoint.
	 *
	 * @param string                $path   access_token | refresh_access_token.
	 * @param array<string, string> $params Query.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function token_get( string $path, array $params ) {
		$url = add_query_arg( array_map( 'rawurlencode', $params ), Threads_Client::GRAPH_URL . $path );

		return self::token_json( Http::request( 'GET', $url, array() ) );
	}

	/**
	 * Token response → JSON or error.
	 *
	 * @param array<string, mixed>|WP_Error $res Http result.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function token_json( $res ) {
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 200 !== $res['code'] || empty( $res['json']['access_token'] ) ) {
			return new WP_Error( 'forwp_social_threads_token', Http::error_message( $res, __( 'Threads token request failed.', '4wp-social' ) ) );
		}

		return (array) $res['json'];
	}

	/**
	 * Token response → stored shape (token doubles as refresh_token).
	 * user_id comes only with the code exchange; a refresh leaves it out, so merge_tokens() keeps the stored one.
	 *
	 * @param array<string, mixed> $json    Token response.
	 * @param string               $user_id Threads user ID.
	 * @return array<string, mixed>
	 */
	private static function normalize( array $json, string $user_id = '' ): array {
		$ttl = (int) ( $json['expires_in'] ?? 0 );
		$out = array(
			'access_token'  => (string) $json['access_token'],
			'refresh_token' => (string) $json['access_token'],
			'expires_at'    => time() + ( $ttl > 0 ? $ttl : self::DEFAULT_TTL ),
			'scope'         => implode( ',', self::SCOPES ),
		);
		if ( '' !== $user_id ) {
			$out['user_id'] = $user_id;
		}

		return $out;
	}
}
