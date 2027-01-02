<?php
/**
 * World Programming account: API token with the Posts permission (no OAuth app needed).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\WorldProgramming_Client;

defined( 'ABSPATH' ) || exit;

/**
 * The token is stored encrypted like an app secret, and checked with World Programming before it is saved.
 */
final class WorldProgramming_Account {

	public const SLUG = 'worldprogramming.org';

	public const CONNECT_ACTION    = 'forwp_social_wps_connect';
	public const DISCONNECT_ACTION = 'forwp_social_wps_disconnect';
	public const TEST_ACTION       = 'forwp_social_wps_test';

	/**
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
		return '' !== self::token() && '' !== self::details()['connected_at'];
	}

	/**
	 * Stored account (no secrets). The API does not tell the name of the account.
	 *
	 * @return array{connected_at: string}
	 */
	public static function details(): array {
		return array(
			'connected_at' => (string) ( ( new Token_Store( self::SLUG ) )->get()['connected_at'] ?? '' ),
		);
	}

	/**
	 * Client for publishing.
	 */
	public static function client(): WorldProgramming_Client {
		return new WorldProgramming_Client( self::token() );
	}

	/**
	 * admin-post: verify the token, then save it.
	 *
	 * @return void
	 */
	public static function handle_connect(): void {
		check_admin_referer( self::CONNECT_ACTION );
		self::require_admin();

		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		if ( '' === $token ) {
			$token = self::token();
		}

		$posts = ( new WorldProgramming_Client( $token ) )->count_posts();
		if ( is_wp_error( $posts ) ) {
			self::fail( $posts->get_error_message() );
		}

		Credentials_Store::save( self::SLUG, '', $token );
		self::remember();
		self::redirect( array( 'forwp_social_notice' => 'connected' ) );
	}

	/**
	 * admin-post: check the saved token.
	 *
	 * @return void
	 */
	public static function handle_test(): void {
		check_admin_referer( self::TEST_ACTION );
		self::require_admin();

		$posts = self::client()->count_posts();
		if ( is_wp_error( $posts ) ) {
			self::fail( $posts->get_error_message() );
		}

		self::remember();
		self::redirect( array( 'forwp_social_notice' => 'tested' ) );
	}

	/**
	 * admin-post: forget the token and account.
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

	private static function token(): string {
		return Credentials_Store::get( self::SLUG )['client_secret'];
	}

	/**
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
	 * @param string $message Error text.
	 * @return void
	 */
	private static function fail( string $message ): void {
		self::redirect( array( 'forwp_social_error' => rawurlencode( $message ) ) );
	}

	/**
	 * @param array<string, string> $args Query args.
	 * @return void
	 */
	private static function redirect( array $args ): void {
		wp_safe_redirect( OAuth_Controller::instance()->accounts_url( $args, self::SLUG ) );
		exit;
	}

	/**
	 * @return void
	 */
	private static function require_admin(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to change 4WP Social settings.', '4wp-social' ) );
		}
	}
}
