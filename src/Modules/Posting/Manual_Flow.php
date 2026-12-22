<?php
/**
 * Manual platforms: they wait for a person from the date set by hand; after the delay a Telegram reminder is sent.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

use ForWP\Booking\Channels\Telegram_Channel;
use ForWP\Social\Core\Settings;
use WP_Error;
use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * One-shot cron after the original goes live, same mechanism as scheduled posts.
 */
final class Manual_Flow {

	public const HOOK = 'forwp_social_manual_due';

	/**
	 * A date set by hand has come: the platform starts waiting for a person.
	 */
	public const PLAN_HOOK = 'forwp_social_plan_due';

	/**
	 * @return void
	 */
	public static function boot(): void {
		// After 4WP Drive (10) has written original.url and Drive_Bridge (20) has queued the API platforms.
		add_action( 'transition_post_status', array( self::class, 'on_status' ), 30, 3 );
		add_action( self::HOOK, array( self::class, 'due' ) );
		add_action( self::PLAN_HOOK, array( self::class, 'plan_due' ), 10, 3 );
	}

	/**
	 * @param string  $new_status New status.
	 * @param string  $old_status Old status.
	 * @param WP_Post $post       Post.
	 * @return void
	 */
	public static function on_status( $new_status, $old_status, $post ): void {
		if ( ! $post instanceof WP_Post || ! ( new Package_Reader() )->is_package_post( (int) $post->ID ) ) {
			return;
		}

		$args = array( (int) $post->ID );
		$next = wp_next_scheduled( self::HOOK, $args );

		if ( 'publish' !== $new_status ) {
			if ( $next ) {
				wp_unschedule_event( $next, self::HOOK, $args );
			}
			return;
		}
		if ( 'publish' === $old_status || $next ) {
			return;
		}

		Status_Index::sync_package( (int) $post->ID );

		$package = ( new Package_Reader() )->package( (int) $post->ID );
		$delay   = Package_Reader::delay_seconds( is_array( $package ) ? $package : array(), (int) Settings::get( 'manual_delay_minutes', 1440 ) * MINUTE_IN_SECONDS );
		wp_schedule_single_event( time() + max( 1, $delay ), self::HOOK, $args );
	}

	/**
	 * Cron: the delay has passed.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function due( $post_id ): void {
		$post_id = (int) $post_id;
		if ( 'publish' !== get_post_status( $post_id ) ) {
			return;
		}

		Status_Index::sync_package( $post_id );
		if ( Settings::get( 'manual_notify', false ) ) {
			self::notify( $post_id );
		}
	}

	/**
	 * Cron: the date set by hand for one platform has come.
	 *
	 * @param int    $post_id  Post id.
	 * @param string $platform Platform key.
	 * @param int    $time     Date the event was made for (Unix).
	 * @return void
	 */
	public static function plan_due( $post_id, $platform = '', $time = 0 ): void {
		$post_id  = (int) $post_id;
		$platform = (string) $platform;
		Status_Index::sync_package( $post_id );

		if ( ! Settings::get( 'manual_notify', false ) || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		if ( self::is_due( Status_Index::get( $post_id )[ $platform ] ?? array(), (int) $time ) ) {
			self::notify( $post_id, $platform );
		}
	}

	/**
	 * The platform still waits for a person, and the date was not moved after the event was scheduled. Pure.
	 *
	 * @param array<string, string> $entry Index entry.
	 * @param int                   $time  Date of the event (Unix).
	 */
	public static function is_due( array $entry, int $time ): bool {
		return Status_Index::MANUAL_PENDING === ( $entry['status'] ?? '' )
			&& (int) strtotime( (string) ( $entry['run_at'] ?? '' ) ) === $time;
	}

	/**
	 * Send the Telegram list now.
	 *
	 * @param int    $post_id  Post id.
	 * @param string $platform Only this platform, '' = every manual platform not published yet.
	 * @return true|WP_Error
	 */
	public static function notify( int $post_id, string $platform = '' ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'forwp_social_no_post', __( 'Post not found.', '4wp-social' ), array( 'status' => 404 ) );
		}
		if ( ! class_exists( Telegram_Channel::class ) ) {
			$error = new WP_Error( 'forwp_social_telegram', __( 'Telegram channel is not available.', '4wp-social' ), array( 'status' => 502 ) );
			self::remember( $post_id, array( 'notify_error' => $error->get_error_message() ), $platform );
			return $error;
		}

		$result = ( new Telegram_Channel() )->send_html( self::message( $post, $platform ) );
		if ( is_wp_error( $result ) ) {
			self::remember( $post_id, array( 'notify_error' => $result->get_error_message() ), $platform );
			return $result;
		}

		self::remember(
			$post_id,
			array(
				'notified_at'  => gmdate( 'c' ),
				'notify_error' => '',
			),
			$platform
		);

		return true;
	}

	/**
	 * Keep the reminder result on the manual platforms of the post.
	 *
	 * @param int                   $post_id  Post id.
	 * @param array<string, string> $fields   Fields.
	 * @param string                $platform Only this platform, '' = all.
	 * @return void
	 */
	private static function remember( int $post_id, array $fields, string $platform = '' ): void {
		$index = Status_Index::get( $post_id );
		foreach ( $index as $key => $entry ) {
			if ( Status_Index::MODE_MANUAL === ( $entry['mode'] ?? '' ) && ( '' === $platform || $platform === $key ) ) {
				$index[ $key ] = array_merge( $entry, $fields );
			}
		}
		update_post_meta( $post_id, Status_Index::META, $index );
	}

	/**
	 * Telegram HTML: the post and the manual platforms still to be done.
	 *
	 * @param WP_Post $post Post.
	 * @param string  $only Only this platform, '' = all.
	 */
	private static function message( WP_Post $post, string $only = '' ): string {
		$index = Status_Index::get( (int) $post->ID );
		$lines = array(
			'<b>' . esc_html__( 'Share this material', '4wp-social' ) . '</b>',
			'<a href="' . esc_attr( (string) get_permalink( $post ) ) . '">' . esc_html( Material_Labels::title( (int) $post->ID ) ) . '</a>',
			'',
		);

		foreach ( Platform_Registry::all() as $key => $platform ) {
			$entry = $index[ $key ] ?? null;
			if ( ! is_array( $entry ) || Status_Index::MODE_MANUAL !== ( $entry['mode'] ?? '' ) || ( '' !== $only && $only !== $key ) || Job_Repository::PUBLISHED === ( $entry['status'] ?? '' ) ) {
				continue;
			}
			$link = '' !== (string) ( $entry['url'] ?? '' ) ? (string) $entry['url'] : (string) $platform['url'];
			if ( '' === $link ) {
				continue;
			}
			$sent    = Material_Labels::sent( (string) ( $entry['format'] ?? $platform['format'] ) );
			$lines[] = '<a href="' . esc_attr( $link ) . '">' . esc_html( (string) $platform['label'] ) . '</a>' . ( '' !== $sent ? ' — ' . esc_html( $sent ) : '' );
		}

		return implode( "\n", $lines );
	}
}
