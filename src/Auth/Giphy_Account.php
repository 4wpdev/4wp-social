<?php
/**
 * GIPHY account: API key from developers.giphy.com, optional channel username.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\Giphy_Client;

defined( 'ABSPATH' ) || exit;

/**
 * Credentials_Store keeps the channel username (client_id) and API key (client_secret), Token_Store keeps the check time.
 */
final class Giphy_Account {

	public const SLUG = 'giphy.com';

	public const CONNECT_ACTION    = 'forwp_social_giphy_connect';
	public const DISCONNECT_ACTION = 'forwp_social_giphy_disconnect';
	public const TEST_ACTION       = 'forwp_social_giphy_test';

	/**
	 * Register admin-post handlers.
	 *
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( self::class, 'handle_disconnect' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( self::class, 'handle_test' ) );
	}

	/**
	 * Whether an API key was verified.
	 */
	public static function is_connected(): bool {
		return '' !== self::api_key() && '' !== (string) ( ( new Token_Store( self::SLUG ) )->get()['connected_at'] ?? '' );
	}

	/**
	 * Stored account (no secrets).
	 *
	 * @return array{username: string, connected_at: string}
	 */
	public static function details(): array {
		$stored = ( new Token_Store( self::SLUG ) )->get();

		return array(
			'username'     => Credentials_Store::get( self::SLUG )['client_id'],
			'connected_at' => (string) ( $stored['connected_at'] ?? '' ),
		);
	}

	/**
	 * Client for publishing.
	 */
	public static function client(): Giphy_Client {
		return new Giphy_Client( self::api_key(), Credentials_Store::get( self::SLUG )['client_id'] );
	}

	/**
	 * Admin-post: verify the API key, then save it with the username.
	 *
	 * @return void
	 */
	public static function handle_connect(): void {
		check_admin_referer( self::CONNECT_ACTION );
		self::require_admin();

		$key      = isset( $_POST['api_key'] ) ? sanitize_text_field( wp_unslash( $_POST['api_key'] ) ) : '';
		$username = isset( $_POST['username'] ) ? sanitize_text_field( wp_unslash( $_POST['username'] ) ) : '';
		if ( '' === $key ) {
			$key = self::api_key();
		}

		$checked = ( new Giphy_Client( $key ) )->check_key();
		if ( is_wp_error( $checked ) ) {
			self::redirect( array( 'forwp_social_error' => rawurlencode( $checked->get_error_message() ) ) );
		}

		Credentials_Store::save( self::SLUG, $username, $key );
		self::remember();
		self::redirect( array( 'forwp_social_notice' => 'connected' ) );
	}

	/**
	 * Admin-post: check the saved key again.
	 *
	 * @return void
	 */
	public static function handle_test(): void {
		check_admin_referer( self::TEST_ACTION );
		self::require_admin();

		$checked = self::client()->check_key();
		if ( is_wp_error( $checked ) ) {
			self::redirect( array( 'forwp_social_error' => rawurlencode( $checked->get_error_message() ) ) );
		}

		self::remember();
		self::redirect( array( 'forwp_social_notice' => 'tested' ) );
	}

	/**
	 * Admin-post: forget the key.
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
	 * Saved API key.
	 */
	private static function api_key(): string {
		return Credentials_Store::get( self::SLUG )['client_secret'];
	}

	/**
	 * Save the check time.
	 *
	 * @return void
	 */
	private static function remember(): void {
		$store  = new Token_Store( self::SLUG );
		$stored = $store->get();
		$store->save(
			array(
				'connected_at' => (string) ( $stored['connected_at'] ?? gmdate( 'c' ) ),
				'tested_at'    => gmdate( 'c' ),
			)
		);
	}

	/**
	 * Back to the GIPHY box on Accounts.
	 *
	 * @param array<string, string> $args Query args.
	 * @return void
	 */
	private static function redirect( array $args ): void {
		wp_safe_redirect( OAuth_Controller::instance()->accounts_url( $args, self::SLUG ) );
		exit;
	}

	/**
	 * Stop non-admins.
	 *
	 * @return void
	 */
	private static function require_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change 4WP Social settings.', '4wp-social' ) );
		}
	}
}
