<?php
/**
 * daily.dev brand account: API token and the squad to post to (no OAuth app needed).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\DailyDev_Client;

defined( 'ABSPATH' ) || exit;

/**
 * The token is stored encrypted like an app secret, and checked with daily.dev before it is saved.
 */
final class DailyDev_Account {

	public const SLUG = 'daily.dev';

	public const CONNECT_ACTION    = 'forwp_social_dailydev_connect';
	public const DISCONNECT_ACTION = 'forwp_social_dailydev_disconnect';
	public const TEST_ACTION       = 'forwp_social_dailydev_test';
	public const SQUAD_ACTION      = 'forwp_social_dailydev_squad';

	/**
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( self::class, 'handle_disconnect' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( self::class, 'handle_test' ) );
		add_action( 'admin_post_' . self::SQUAD_ACTION, array( self::class, 'handle_squad' ) );
	}

	/**
	 * Whether a token was verified and a squad is chosen.
	 */
	public static function is_connected(): bool {
		$details = self::details();

		return '' !== self::token() && '' !== $details['connected_at'] && '' !== $details['squad_id'];
	}

	/**
	 * Stored account (no secrets).
	 *
	 * @return array{account: string, connected_at: string, squad_id: string, squads: array<int, array{id: string, name: string, handle: string, api_posting: bool}>}
	 */
	public static function details(): array {
		$stored = ( new Token_Store( self::SLUG ) )->get();

		return array(
			'account'      => (string) ( $stored['account'] ?? '' ),
			'connected_at' => (string) ( $stored['connected_at'] ?? '' ),
			'squad_id'     => (string) ( $stored['squad_id'] ?? '' ),
			'squads'       => is_array( $stored['squads'] ?? null ) ? $stored['squads'] : array(),
		);
	}

	/**
	 * Client for publishing.
	 */
	public static function client(): DailyDev_Client {
		return new DailyDev_Client( self::token() );
	}

	/**
	 * Squad to keep: the saved one while the account still has it; when none was saved, the first with API posting, else the first. Pure.
	 *
	 * @param array<int, array{id: string, name: string, handle: string, api_posting: bool}> $squads Squads.
	 * @param string                                                                         $saved        Saved squad id.
	 * @return string Empty when the saved squad is gone.
	 */
	public static function pick( array $squads, string $saved ): string {
		$ids = array_column( $squads, 'id' );
		if ( '' === $saved ) {
			$paid = array_column( array_filter( $squads, static fn( array $squad ): bool => ! empty( $squad['api_posting'] ) ), 'id' );

			return (string) ( $paid[0] ?? $ids[0] ?? '' );
		}

		return in_array( $saved, $ids, true ) ? $saved : '';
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

		$me = ( new DailyDev_Client( $token ) )->me();
		if ( is_wp_error( $me ) ) {
			self::fail( $me->get_error_message() );
		}
		if ( ! $me['squads'] ) {
			self::fail( __( 'This daily.dev account is not in any squad. Create a squad on daily.dev, then connect again.', '4wp-social' ) );
		}

		Credentials_Store::save( self::SLUG, $me['username'], $token );
		self::remember( $me, self::pick( $me['squads'], '' ) );
		self::redirect( array( 'forwp_social_notice' => 'connected' ) );
	}

	/**
	 * admin-post: read the account and its squads again with the saved token.
	 *
	 * @return void
	 */
	public static function handle_test(): void {
		check_admin_referer( self::TEST_ACTION );
		self::require_admin();

		$me = self::client()->me();
		if ( is_wp_error( $me ) ) {
			self::fail( $me->get_error_message() );
		}

		$squad = self::pick( $me['squads'], self::details()['squad_id'] );
		self::remember( $me, $squad );
		if ( '' === $squad ) {
			self::fail( __( 'The chosen squad is no longer in this account. Connect again.', '4wp-social' ) );
		}
		self::redirect( array( 'forwp_social_notice' => 'tested' ) );
	}

	/**
	 * admin-post: choose the squad.
	 *
	 * @return void
	 */
	public static function handle_squad(): void {
		check_admin_referer( self::SQUAD_ACTION );
		self::require_admin();

		$wanted = isset( $_POST['squad_id'] ) ? sanitize_text_field( wp_unslash( $_POST['squad_id'] ) ) : '';
		if ( '' === $wanted || '' === self::pick( self::details()['squads'], $wanted ) ) {
			self::fail( __( 'Choose a squad from the list.', '4wp-social' ) );
		}

		$store = new Token_Store( self::SLUG );
		$store->save( array_merge( $store->get(), array( 'squad_id' => $wanted ) ) );
		self::redirect( array( 'forwp_social_notice' => 'saved' ) );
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
	 * @param array{username: string, squads: array<int, array<string, mixed>>} $me   Account.
	 * @param string                                                            $squad Squad id.
	 */
	private static function remember( array $me, string $squad ): void {
		$store  = new Token_Store( self::SLUG );
		$stored = $store->get();
		$store->save(
			array(
				'account'      => $me['username'],
				'squads'       => $me['squads'],
				'squad_id'     => $squad,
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
