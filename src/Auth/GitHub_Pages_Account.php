<?php
/**
 * GitHub Pages site: repository and its own access token (no OAuth app needed).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Auth;

use ForWP\Social\Api\GitHub_Pages_Client;
use ForWP\Social\Modules\Posting\Platform_Registry;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Independent of the GitHub settings of 4WP Drive: Drive reads content from any source, this token only writes the site.
 */
final class GitHub_Pages_Account {

	public const SLUG = 'github.io';

	public const CONNECT_ACTION    = 'forwp_social_github_pages_connect';
	public const DISCONNECT_ACTION = 'forwp_social_github_pages_disconnect';
	public const TEST_ACTION       = 'forwp_social_github_pages_test';

	/**
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'admin_post_' . self::CONNECT_ACTION, array( self::class, 'handle_connect' ) );
		add_action( 'admin_post_' . self::DISCONNECT_ACTION, array( self::class, 'handle_disconnect' ) );
		add_action( 'admin_post_' . self::TEST_ACTION, array( self::class, 'handle_test' ) );
	}

	/**
	 * Whether the repository and the token were verified.
	 */
	public static function is_connected(): bool {
		$details = self::details();

		return '' !== self::token() && '' !== $details['repo'] && '' !== $details['url'];
	}

	/**
	 * Stored site (no secrets).
	 *
	 * @return array{repo: string, branch: string, root: string, url: string, connected_at: string}
	 */
	public static function details(): array {
		$stored = ( new Token_Store( self::SLUG ) )->get();

		return array(
			'repo'         => (string) ( $stored['repo'] ?? '' ),
			'branch'       => (string) ( $stored['branch'] ?? 'main' ),
			'root'         => (string) ( $stored['root'] ?? '' ),
			'url'          => (string) ( $stored['url'] ?? '' ),
			'connected_at' => (string) ( $stored['connected_at'] ?? '' ),
		);
	}

	/**
	 * Client for publishing.
	 */
	public static function client(): GitHub_Pages_Client {
		return new GitHub_Pages_Client( self::token(), self::details()['repo'] );
	}

	/**
	 * "owner/name" from a repository link or name. Pure.
	 *
	 * @param string $input What the person entered.
	 * @return string Empty when it is not a GitHub repository.
	 */
	public static function repo_name( string $input ): string {
		$input = (string) preg_replace( '~^(?:https?://(?:www\.)?github\.com/|git@github\.com:)~i', '', trim( $input ) );

		return preg_match( '~^([A-Za-z0-9-]+/[A-Za-z0-9._-]+?)(?:\.git)?/?$~', $input, $m ) ? $m[1] : '';
	}

	/**
	 * Read the site and check that the token may write.
	 *
	 * @param GitHub_Pages_Client $client Client.
	 * @return array{branch: string, root: string, url: string}|WP_Error
	 */
	public static function inspect( GitHub_Pages_Client $client ) {
		$repository = $client->repository();
		if ( is_wp_error( $repository ) ) {
			return $repository;
		}
		$pages = $client->pages();
		if ( is_wp_error( $pages ) ) {
			$data = $pages->get_error_data();
			return 404 === (int) ( is_array( $data ) ? $data['status'] ?? 0 : 0 )
				? new WP_Error( 'forwp_social_github', __( 'GitHub Pages is off in this repository. Open its Settings → Pages, choose the branch, save, then connect again.', '4wp-social' ) )
				/* translators: %s: error text of GitHub. */
				: new WP_Error( 'forwp_social_github', sprintf( __( 'The token cannot read the Pages settings: it needs Pages: Read-only. %s', '4wp-social' ), $pages->get_error_message() ) );
		}
		// An unused blob: checks the write permission without changing the repository.
		$blob = $client->create_blob( "4WP Social\n" );
		if ( is_wp_error( $blob ) ) {
			/* translators: %s: error text of GitHub. */
			return new WP_Error( 'forwp_social_github', sprintf( __( 'The token cannot write to the repository: it needs Contents: Read and write. %s', '4wp-social' ), $blob->get_error_message() ) );
		}

		$source = is_array( $pages['source'] ?? null ) ? $pages['source'] : array();

		return array(
			'branch' => (string) ( $source['branch'] ?? ( $repository['default_branch'] ?? 'main' ) ),
			'root'   => trim( (string) ( $source['path'] ?? '' ), '/' ),
			'url'    => untrailingslashit( (string) ( $pages['html_url'] ?? '' ) ),
		);
	}

	/**
	 * admin-post: verify the repository and the token, then save them.
	 *
	 * @return void
	 */
	public static function handle_connect(): void {
		check_admin_referer( self::CONNECT_ACTION );
		self::require_admin();

		$repo  = self::repo_name( isset( $_POST['repo'] ) ? sanitize_text_field( wp_unslash( $_POST['repo'] ) ) : '' );
		$token = isset( $_POST['token'] ) ? sanitize_text_field( wp_unslash( $_POST['token'] ) ) : '';
		if ( '' === $repo ) {
			self::fail( __( 'Enter the repository as owner/name or as its GitHub link.', '4wp-social' ) );
		}
		if ( '' === $token ) {
			$token = self::token();
		}

		$site = self::inspect( new GitHub_Pages_Client( $token, $repo ) );
		if ( is_wp_error( $site ) ) {
			self::fail( $site->get_error_message() );
		}

		Credentials_Store::save( self::SLUG, $repo, $token );
		self::remember( $repo, $site );
		// The platform was manual before this connector: bind it, unless the person chose something else.
		$row = Platform_Registry::get( self::SLUG );
		if ( $row && '' === (string) ( $row['connector'] ?? '' ) ) {
			Platform_Registry::update( self::SLUG, array( 'connector' => self::SLUG ) );
		}
		self::redirect( array( 'forwp_social_notice' => 'connected' ) );
	}

	/**
	 * admin-post: check the saved token and read the Pages settings again.
	 *
	 * @return void
	 */
	public static function handle_test(): void {
		check_admin_referer( self::TEST_ACTION );
		self::require_admin();

		$site = self::inspect( self::client() );
		if ( is_wp_error( $site ) ) {
			self::fail( $site->get_error_message() );
		}
		self::remember( self::details()['repo'], $site );
		self::redirect( array( 'forwp_social_notice' => 'tested' ) );
	}

	/**
	 * admin-post: forget the token and the site.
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
	 * @param string                                           $repo Repository.
	 * @param array{branch: string, root: string, url: string} $site Result of inspect().
	 */
	private static function remember( string $repo, array $site ): void {
		$store  = new Token_Store( self::SLUG );
		$stored = $store->get();
		$store->save(
			array_merge(
				$site,
				array(
					'repo'         => $repo,
					'connected_at' => (string) ( $stored['connected_at'] ?? gmdate( 'c' ) ),
					'tested_at'    => gmdate( 'c' ),
				)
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
