<?php
/**
 * Mastodon brand account: instance and access token of the account's own application (no OAuth flow).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\Mastodon_Client;

defined( 'ABSPATH' ) || exit;

/**
 * The token is stored encrypted like an app secret, and checked with the instance before it is saved.
 */
final class Mastodon_Account {

	public const SLUG = 'mastodon.social';

	public const CONNECT_ACTION    = 'forwp_social_mastodon_connect';
	public const DISCONNECT_ACTION = 'forwp_social_mastodon_disconnect';
	public const TEST_ACTION       = 'forwp_social_mastodon_test';

	/**
	 * Register the admin-post handlers.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( self::class, 'handle_disconnect' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( self::class, 'handle_test' ) );
	}

	/**
	 * Whether a token was verified.
	 */
	public static function is_connected(): bool {
		return Credentials_Store::has( self::SLUG ) && '' !== self::details()['connected_at'];
	}

	/**
	 * Stored account (no secrets).
	 *
	 * @return array{account: string, url: string, connected_at: string}
	 */
	public static function details(): array {
		$stored = ( new Token_Store( self::SLUG ) )->get();

		return array(
			'account'      => (string) ( $stored['account'] ?? '' ),
			'url'          => (string) ( $stored['url'] ?? '' ),
			'connected_at' => (string) ( $stored['connected_at'] ?? '' ),
		);
	}

	/**
	 * Saved instance URL, or the default one.
	 */
	public static function instance_url(): string {
		$saved = Credentials_Store::get( self::SLUG )['client_id'];

		return '' !== $saved ? $saved : Mastodon_Client::DEFAULT_INSTANCE;
	}

	/**
	 * Client for publishing.
	 */
	public static function client(): Mastodon_Client {
		return new Mastodon_Client( self::instance_url(), Credentials_Store::get( self::SLUG )['client_secret'] );
	}

	/**
	 * "Mastodon.social", "https://mastodon.social/@name" → "https://mastodon.social" ('' = not a host). Pure.
	 *
	 * @param string $value Form value.
	 */
	public static function normalize_instance( string $value ): string {
		$value = strtolower( (string) preg_replace( '~^https?://~i', '', trim( $value ) ) );
		$host  = (string) strtok( $value, '/' );

		return preg_match( '/^(?:[a-z0-9](?:[a-z0-9-]*[a-z0-9])?\.)+[a-z][a-z0-9-]*[a-z0-9]$/', $host ) ? 'https://' . $host : '';
	}

	/**
	 * Handle admin-post: verify the token, then save it.
	 *
	 * @return void
	 */
	public static function handle_connect(): void {
		check_admin_referer( self::CONNECT_ACTION );
		self::require_admin();

		$instance = self::normalize_instance( isset( $_POST['instance'] ) ? sanitize_text_field( wp_unslash( $_POST['instance'] ) ) : '' );
		$token    = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		if ( '' === $instance ) {
			self::fail( __( 'Enter the Mastodon server, e.g. mastodon.social.', '4wp-social' ) );
		}
		// The saved token belongs to the saved server only.
		if ( '' === $token && self::instance_url() === $instance ) {
			$token = Credentials_Store::get( self::SLUG )['client_secret'];
		}
		if ( '' === $token ) {
			self::fail( __( 'Enter the access token.', '4wp-social' ) );
		}

		$me = ( new Mastodon_Client( $instance, $token ) )->verify();
		if ( is_wp_error( $me ) ) {
			self::fail( $me->get_error_message() );
		}

		Credentials_Store::save( self::SLUG, $instance, $token );
		self::remember( $me, $instance );
		self::redirect( array( 'forwp_social_notice' => 'connected' ) );
	}

	/**
	 * Handle admin-post: check the saved token again.
	 *
	 * @return void
	 */
	public static function handle_test(): void {
		check_admin_referer( self::TEST_ACTION );
		self::require_admin();

		$me = self::client()->verify();
		if ( is_wp_error( $me ) ) {
			self::fail( $me->get_error_message() );
		}

		self::remember( $me, self::instance_url() );
		self::redirect( array( 'forwp_social_notice' => 'tested' ) );
	}

	/**
	 * Handle admin-post: forget the token and account.
	 *
	 * @return void
	 */
	public static function handle_disconnect(): void {
		check_admin_referer( self::DISCONNECT_ACTION );
		self::require_admin();

		$all = Crypto::read_option( Credentials_Store::OPTION_KEY );
		unset( $all[ self::SLUG ] );
		Crypto::save_option( Credentials_Store::OPTION_KEY, $all );
		( new Token_Store( self::SLUG ) )->delete();

		self::redirect( array( 'forwp_social_notice' => 'disconnected' ) );
	}

	/**
	 * Nonce URL for test / disconnect.
	 *
	 * @param string $action TEST_ACTION | DISCONNECT_ACTION.
	 */
	public static function action_url( string $action ): string {
		return wp_nonce_url( add_query_arg( 'action', $action, admin_url( 'admin-post.php' ) ), $action );
	}

	/**
	 * Save the account shown in the settings.
	 *
	 * @param array<string, mixed> $me       Account from the API.
	 * @param string               $instance Instance URL.
	 */
	private static function remember( array $me, string $instance ): void {
		$store  = new Token_Store( self::SLUG );
		$stored = $store->get();
		$store->save(
			array(
				'account'      => '@' . $me['username'] . '@' . substr( $instance, strlen( 'https://' ) ),
				'url'          => (string) ( $me['url'] ?? '' ),
				'connected_at' => (string) ( $stored['connected_at'] ?? gmdate( 'c' ) ),
				'tested_at'    => gmdate( 'c' ),
			)
		);
	}

	/**
	 * Back to the Accounts tab with an error.
	 *
	 * @param string $message Error text.
	 * @return void
	 */
	private static function fail( string $message ): void {
		self::redirect( array( 'forwp_social_error' => rawurlencode( $message ) ) );
	}

	/**
	 * Back to the Accounts tab.
	 *
	 * @param array<string, string> $args Query args.
	 * @return void
	 */
	private static function redirect( array $args ): void {
		wp_safe_redirect( OAuth_Controller::instance()->accounts_url( $args, self::SLUG ) );
		exit;
	}

	/**
	 * Stop users who cannot manage the settings.
	 *
	 * @return void
	 */
	private static function require_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change 4WP Social settings.', '4wp-social' ) );
		}
	}
}
