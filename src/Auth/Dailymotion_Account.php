<?php
/**
 * Dailymotion channel: private API key and secret from Dailymotion Studio (no OAuth redirect).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\Dailymotion_Client;

defined( 'ABSPATH' ) || exit;

/**
 * The secret is stored encrypted, and the key is checked with Dailymotion before it is saved.
 */
final class Dailymotion_Account {

	public const SLUG = 'dailymotion.com';

	public const CONNECT_ACTION    = 'forwp_social_dailymotion_connect';
	public const DISCONNECT_ACTION = 'forwp_social_dailymotion_disconnect';
	public const TEST_ACTION       = 'forwp_social_dailymotion_test';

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
	 * Whether a key was verified and a channel chosen.
	 */
	public static function is_connected(): bool {
		return Credentials_Store::has( self::SLUG ) && '' !== self::details()['profile_id'];
	}

	/**
	 * Stored account (no secrets).
	 *
	 * @return array{account: string, profile_id: string, url: string, connected_at: string}
	 */
	public static function details(): array {
		$stored = ( new Token_Store( self::SLUG ) )->get();

		return array(
			'account'      => (string) ( $stored['account'] ?? '' ),
			'profile_id'   => (string) ( $stored['profile_id'] ?? '' ),
			'url'          => (string) ( $stored['url'] ?? '' ),
			'connected_at' => (string) ( $stored['connected_at'] ?? '' ),
		);
	}

	/**
	 * Client for publishing.
	 */
	public static function client(): Dailymotion_Client {
		$creds = Credentials_Store::get( self::SLUG );

		return new Dailymotion_Client( $creds['client_id'], $creds['client_secret'] );
	}

	/**
	 * Channel to publish to: the named one, or the only one. Pure.
	 *
	 * @param array<int, array{id: string, name: string}> $profiles Channels of the key.
	 * @param string                                      $name     Channel name or ID ('' = not given).
	 * @return array{id: string, name: string}|null
	 */
	public static function pick( array $profiles, string $name ): ?array {
		$name = strtolower( ltrim( trim( $name ), '@' ) );
		if ( '' === $name ) {
			return 1 === count( $profiles ) ? $profiles[0] : null;
		}
		foreach ( $profiles as $profile ) {
			if ( strtolower( $profile['name'] ) === $name || strtolower( $profile['id'] ) === $name ) {
				return $profile;
			}
		}

		return null;
	}

	/**
	 * Handle admin-post: verify the key, then save it.
	 *
	 * @return void
	 */
	public static function handle_connect(): void {
		check_admin_referer( self::CONNECT_ACTION );
		self::require_admin();

		$key     = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		$secret  = isset( $_POST['api_secret'] ) ? sanitize_text_field( wp_unslash( $_POST['api_secret'] ) ) : '';
		$channel = isset( $_POST['channel'] ) ? sanitize_text_field( wp_unslash( $_POST['channel'] ) ) : '';
		if ( '' === $key || '' === $secret ) {
			self::fail( __( 'Enter the API key and the API secret.', '4wp-social' ) );
		}

		$profile = self::find_profile( new Dailymotion_Client( $key, $secret ), $channel );
		Credentials_Store::save( self::SLUG, $key, $secret );
		self::remember( $profile );
		self::redirect( array( 'forwp_social_notice' => 'connected' ) );
	}

	/**
	 * Handle admin-post: check the saved key again.
	 *
	 * @return void
	 */
	public static function handle_test(): void {
		check_admin_referer( self::TEST_ACTION );
		self::require_admin();

		self::remember( self::find_profile( self::client(), self::details()['profile_id'] ) );
		self::redirect( array( 'forwp_social_notice' => 'tested' ) );
	}

	/**
	 * Channel of the key, or back to the tab with an error.
	 *
	 * @param Dailymotion_Client $client Client.
	 * @param string             $name   Channel name or ID.
	 * @return array{id: string, name: string}
	 */
	private static function find_profile( Dailymotion_Client $client, string $name ): array {
		$profiles = $client->profiles();
		if ( is_wp_error( $profiles ) ) {
			self::fail( $profiles->get_error_message() );
		}
		$profile = self::pick( $profiles, $name );
		if ( null === $profile ) {
			/* translators: %s: channel names. */
			self::fail( sprintf( __( 'Enter one of the channels of this key: %s', '4wp-social' ), implode( ', ', array_column( $profiles, 'name' ) ) ) );
		}

		return $profile;
	}

	/**
	 * Handle admin-post: forget the key and channel.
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
	 * Save the channel used for publishing.
	 *
	 * @param array{id: string, name: string} $profile Channel.
	 */
	private static function remember( array $profile ): void {
		$store  = new Token_Store( self::SLUG );
		$stored = $store->get();
		$store->save(
			array(
				'account'      => '' !== $profile['name'] ? $profile['name'] : $profile['id'],
				'profile_id'   => $profile['id'],
				'url'          => '' !== $profile['name'] ? 'https://www.dailymotion.com/' . rawurlencode( $profile['name'] ) : '',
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
