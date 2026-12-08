<?php
/**
 * Tumblr OAuth2 (ADR 0012).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\Http;
use ForWP\Social\Api\Tumblr_Client;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Code → access token (short, ~42 min in the docs example) + refresh token (with offline_access).
 * A refresh returns a new refresh token; it is stored every time.
 */
final class Tumblr_OAuth_Provider implements OAuth_Provider_Interface {

	public const SLUG = 'tumblr.com';

	private const AUTH_URL = 'https://www.tumblr.com/oauth2/authorize';

	private const TOKEN_URL = Tumblr_Client::API_URL . 'oauth2/token';

	private const SCOPES = array( 'basic', 'write', 'offline_access' );

	/**
	 * Lifetime used when Tumblr returns no expires_in.
	 */
	private const DEFAULT_TTL = 40 * MINUTE_IN_SECONDS;

	/**
	 * Platform key.
	 */
	public function get_slug(): string {
		return self::SLUG;
	}

	/**
	 * Human label.
	 */
	public function get_label(): string {
		return 'Tumblr';
	}

	/**
	 * Labels of the app credentials and extra fields.
	 */
	public function get_credential_labels(): array {
		return array(
			'client_id'     => __( 'OAuth consumer key', '4wp-social' ),
			'client_secret' => __( 'Secret key', '4wp-social' ),
			'console_url'   => 'https://www.tumblr.com/oauth/apps',
			'extra_fields'  => array(
				'blog' => array(
					'label' => __( 'Blog (name or URL)', '4wp-social' ),
					'type'  => 'text',
					'help'  => __( 'Posts go to this blog of the connected account, e.g. myblog or myblog.tumblr.com. Empty: the primary blog.', '4wp-social' ),
				),
			),
		);
	}

	/**
	 * Steps to register the Tumblr app.
	 */
	public function get_setup_guide(): array {
		return array(
			'console_url'           => 'https://www.tumblr.com/oauth/apps',
			'console_label'         => __( 'Open Tumblr applications', '4wp-social' ),
			'account_hint'          => __( 'Sign in with the Tumblr account that owns the blog the posts should appear on.', '4wp-social' ),
			'steps'                 => array(
				__( 'Tumblr → <strong>Register application</strong>: name, website, description, contact email.', '4wp-social' ),
				__( 'Paste the Redirect URI above into <strong>OAuth2 redirect URLs</strong> (and <strong>Default callback URL</strong>) → <strong>Save</strong>. Without an OAuth2 redirect URL Tumblr does not offer OAuth2.', '4wp-social' ),
				__( 'Copy the <strong>OAuth consumer key</strong> and <strong>Secret key</strong> of the app into step 2.', '4wp-social' ),
				__( 'Optional: in step 2 enter the blog name if the posts should not go to the primary blog.', '4wp-social' ),
			),
			'notes'                 => array(
				__( 'A post is the text, a link card to the material and the cover / featured image (uploaded, so a local site works too). Tags come from the package.', '4wp-social' ),
				__( 'Tumblr allows 250 posts and 250 images a day per account; over the limit the job is retried later.', '4wp-social' ),
				__( 'The access token lives under an hour and is renewed with the refresh token when a post is sent. If Tumblr rejects the refresh token, Reconnect.', '4wp-social' ),
			),
			'public_https_required' => true,
			'loopback_allowed'      => false,
			'query_allowed'         => true,
		);
	}

	/**
	 * OAuth2 authorize URL.
	 *
	 * @param string $client_id    Consumer key.
	 * @param string $redirect_uri Redirect URI.
	 * @param string $state        CSRF state.
	 */
	public function get_auth_url( string $client_id, string $redirect_uri, string $state ): string {
		$params = array(
			'client_id'     => $client_id,
			'response_type' => 'code',
			'scope'         => implode( ' ', OAuth_Controller::scopes( self::SLUG, self::SCOPES ) ),
			'state'         => $state,
			'redirect_uri'  => $redirect_uri,
		);

		return self::AUTH_URL . '?' . http_build_query( $params, '', '&', PHP_QUERY_RFC3986 );
	}

	/**
	 * Exchange the authorization code for tokens.
	 *
	 * @param array  $credentials  App credentials.
	 * @param string $code         Authorization code.
	 * @param string $redirect_uri Redirect URI.
	 */
	public function exchange_code( array $credentials, string $code, string $redirect_uri ) {
		return self::token(
			array(
				'grant_type'    => 'authorization_code',
				'code'          => $code,
				'client_id'     => $credentials['client_id'],
				'client_secret' => $credentials['client_secret'],
				'redirect_uri'  => $redirect_uri,
			)
		);
	}

	/**
	 * Renew the access token.
	 *
	 * @param array  $credentials   App credentials.
	 * @param string $refresh_token Refresh token.
	 */
	public function refresh( array $credentials, string $refresh_token ) {
		return self::token(
			array(
				'grant_type'    => 'refresh_token',
				'client_id'     => $credentials['client_id'],
				'client_secret' => $credentials['client_secret'],
				'refresh_token' => $refresh_token,
			)
		);
	}

	/**
	 * Account label: the chosen blog.
	 *
	 * @param string $access_token Access token.
	 */
	public function get_account_label( string $access_token ): string {
		$user = ( new Tumblr_Client( $access_token ) )->user_info();
		if ( is_wp_error( $user ) ) {
			return '';
		}
		$blog = self::pick_blog( (array) ( $user['blogs'] ?? array() ), Credentials_Store::extra( self::SLUG, 'blog' ) );

		return '' !== (string) ( $blog['name'] ?? '' ) ? (string) $blog['name'] : (string) ( $user['name'] ?? '' );
	}

	/**
	 * The blog to post to: the one named in settings (name, hostname or URL), else the primary one.
	 * A name not among the account's blogs is returned as is: Tumblr decides.
	 *
	 * @param array<int, array<string, mixed>> $blogs  user/info blogs.
	 * @param string                           $wanted Setting value.
	 * @return array<string, mixed> name, url, uuid… ([] when none).
	 */
	public static function pick_blog( array $blogs, string $wanted ): array {
		$wanted = self::blog_key( $wanted );
		foreach ( $blogs as $blog ) {
			if ( ! is_array( $blog ) ) {
				continue;
			}
			if ( '' === $wanted ) {
				if ( ! empty( $blog['primary'] ) ) {
					return $blog;
				}
				continue;
			}
			$host = strtolower( (string) wp_parse_url( (string) ( $blog['url'] ?? '' ), PHP_URL_HOST ) );
			if ( strtolower( (string) ( $blog['name'] ?? '' ) ) === $wanted || self::blog_key( $host ) === $wanted || strtolower( (string) ( $blog['uuid'] ?? '' ) ) === $wanted ) {
				return $blog;
			}
		}
		if ( '' !== $wanted ) {
			return array( 'name' => $wanted );
		}

		return is_array( $blogs[0] ?? null ) ? $blogs[0] : array();
	}

	/**
	 * "https://Name.tumblr.com/" → "name"; a custom domain stays a hostname; "t:…" uuid is kept.
	 *
	 * @param string $value Name, URL, hostname or uuid.
	 */
	public static function blog_key( string $value ): string {
		$value = strtolower( trim( $value ) );
		if ( '' === $value || 0 === strpos( $value, 't:' ) ) {
			return $value;
		}
		$value = (string) preg_replace( '~^https?://~', '', $value );
		$value = (string) preg_replace( '~^www\.tumblr\.com/(blog/)?~', '', $value );
		$value = trim( (string) strtok( $value, '/?#' ), '@ ' );

		return (string) preg_replace( '~\.tumblr\.com$~', '', $value );
	}

	/**
	 * POST the token endpoint.
	 *
	 * @param array<string, string> $body Form fields.
	 * @return array<string, mixed>|WP_Error
	 */
	private static function token( array $body ) {
		$res = Http::request(
			'POST',
			self::TOKEN_URL,
			array(
				'headers' => array( 'User-Agent' => Tumblr_Client::user_agent() ),
				'body'    => $body,
			)
		);
		if ( is_wp_error( $res ) ) {
			return $res;
		}
		if ( 200 !== $res['code'] || empty( $res['json']['access_token'] ) ) {
			return new WP_Error( 'forwp_social_tumblr_token', Tumblr_Client::error_message( $res, __( 'Tumblr token request failed.', '4wp-social' ) ) );
		}

		return self::normalize( (array) $res['json'] );
	}

	/**
	 * Token response → stored shape. Without offline_access there is no refresh token:
	 * the access token is kept as one so the account still shows as connected until it expires.
	 *
	 * @param array<string, mixed> $json Token response.
	 * @return array<string, mixed>
	 */
	public static function normalize( array $json ): array {
		$ttl     = (int) ( $json['expires_in'] ?? 0 );
		$refresh = (string) ( $json['refresh_token'] ?? '' );

		return array(
			'access_token'  => (string) $json['access_token'],
			'refresh_token' => '' !== $refresh ? $refresh : (string) $json['access_token'],
			'expires_at'    => time() + ( $ttl > 0 ? $ttl : self::DEFAULT_TTL ),
			'scope'         => (string) ( $json['scope'] ?? implode( ' ', self::SCOPES ) ),
		);
	}
}
