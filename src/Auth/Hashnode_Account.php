<?php
/**
 * Hashnode brand account: Personal Access Token and the blog to post to (no OAuth app needed).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\Hashnode_Client;

defined( 'ABSPATH' ) || exit;

/**
 * The token is stored encrypted like an app secret, and checked with Hashnode before it is saved.
 */
final class Hashnode_Account {

	public const SLUG = 'hashnode.com';

	public const CONNECT_ACTION    = 'forwp_social_hashnode_connect';
	public const DISCONNECT_ACTION = 'forwp_social_hashnode_disconnect';
	public const TEST_ACTION       = 'forwp_social_hashnode_test';
	public const BLOG_ACTION       = 'forwp_social_hashnode_blog';

	/**
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( self::class, 'handle_disconnect' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( self::class, 'handle_test' ) );
		add_action( 'admin_post_' . self::BLOG_ACTION, array( self::class, 'handle_blog' ) );
	}

	/**
	 * Whether a token was verified and a blog is chosen.
	 */
	public static function is_connected(): bool {
		$details = self::details();

		return '' !== self::token() && '' !== $details['connected_at'] && '' !== $details['publication_id'];
	}

	/**
	 * Stored account (no secrets).
	 *
	 * @return array{account: string, connected_at: string, publication_id: string, publications: array<int, array{id: string, title: string, url: string}>}
	 */
	public static function details(): array {
		$stored = ( new Token_Store( self::SLUG ) )->get();

		return array(
			'account'        => (string) ( $stored['account'] ?? '' ),
			'connected_at'   => (string) ( $stored['connected_at'] ?? '' ),
			'publication_id' => (string) ( $stored['publication_id'] ?? '' ),
			'publications'   => is_array( $stored['publications'] ?? null ) ? $stored['publications'] : array(),
		);
	}

	/**
	 * Client for publishing.
	 */
	public static function client(): Hashnode_Client {
		return new Hashnode_Client( self::token() );
	}

	/**
	 * Blog to keep: the saved one while the account still has it, the first one when none was saved. Pure.
	 *
	 * @param array<int, array{id: string, title: string, url: string}> $publications Blogs.
	 * @param string                                                    $saved        Saved blog id.
	 * @return string Empty when the saved blog is gone.
	 */
	public static function pick( array $publications, string $saved ): string {
		$ids = array_column( $publications, 'id' );
		if ( '' === $saved ) {
			return (string) ( $ids[0] ?? '' );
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

		$me = ( new Hashnode_Client( $token ) )->me();
		if ( is_wp_error( $me ) ) {
			self::fail( $me->get_error_message() );
		}
		if ( ! $me['publications'] ) {
			self::fail( __( 'This Hashnode account has no blog. Create one on Hashnode, then connect again.', '4wp-social' ) );
		}

		Credentials_Store::save( self::SLUG, $me['username'], $token );
		self::remember( $me, self::pick( $me['publications'], '' ) );
		self::redirect( array( 'forwp_social_notice' => 'connected' ) );
	}

	/**
	 * admin-post: read the account and its blogs again with the saved token.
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

		$blog = self::pick( $me['publications'], self::details()['publication_id'] );
		self::remember( $me, $blog );
		if ( '' === $blog ) {
			self::fail( __( 'The chosen blog is no longer in this account. Connect again.', '4wp-social' ) );
		}
		self::redirect( array( 'forwp_social_notice' => 'tested' ) );
	}

	/**
	 * admin-post: choose the blog.
	 *
	 * @return void
	 */
	public static function handle_blog(): void {
		check_admin_referer( self::BLOG_ACTION );
		self::require_admin();

		$wanted = isset( $_POST['publication_id'] ) ? sanitize_text_field( wp_unslash( $_POST['publication_id'] ) ) : '';
		if ( '' === $wanted || '' === self::pick( self::details()['publications'], $wanted ) ) {
			self::fail( __( 'Choose a blog from the list.', '4wp-social' ) );
		}

		$store = new Token_Store( self::SLUG );
		$store->save( array_merge( $store->get(), array( 'publication_id' => $wanted ) ) );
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
	 * @param array{username: string, publications: array<int, array<string, string>>} $me   Account.
	 * @param string                                                                   $blog Blog id.
	 */
	private static function remember( array $me, string $blog ): void {
		$store  = new Token_Store( self::SLUG );
		$stored = $store->get();
		$store->save(
			array(
				'account'        => $me['username'],
				'publications'   => $me['publications'],
				'publication_id' => $blog,
				'connected_at'   => (string) ( $stored['connected_at'] ?? gmdate( 'c' ) ),
				'tested_at'      => gmdate( 'c' ),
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
