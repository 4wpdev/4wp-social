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
	 * Nobody has published yet: remind again.
	 */
	public const REPEAT_HOOK = 'forwp_social_manual_repeat';

	/**
	 * @return void
	 */
	public static function boot(): void {
		// After 4WP Drive (10) has written original.url and Drive_Bridge (20) has queued the API platforms.
		add_action( 'transition_post_status', array( self::class, 'on_status' ), 30, 3 );
		add_action( self::HOOK, array( self::class, 'due' ) );
		add_action( self::PLAN_HOOK, array( self::class, 'plan_due' ), 10, 3 );
		add_action( self::REPEAT_HOOK, array( self::class, 'repeat' ) );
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
		if ( ! self::may_remind() ) {
			return;
		}
		// Platforms with a later date of their own get their own reminder on that date.
		$platforms = self::waiting( Status_Index::get( $post_id ), time() );
		if ( $platforms ) {
			self::remind( $post_id, $platforms );
		}
	}

	/**
	 * Automatic reminder: send it and plan the next one. A failed message is repeated on the same schedule.
	 *
	 * @param int                $post_id   Post id.
	 * @param array<int, string> $platforms Platforms that wait for a person.
	 * @return void
	 */
	private static function remind( int $post_id, array $platforms ): void {
		self::remember( $post_id, array( 'remind' => '1' ), $platforms );
		self::notify( $post_id, $platforms );

		$hours = (int) Settings::get( 'manual_repeat_hours', 8 );
		if ( $hours > 0 && ! wp_next_scheduled( self::REPEAT_HOOK, array( $post_id ) ) ) {
			wp_schedule_single_event( time() + $hours * HOUR_IN_SECONDS, self::REPEAT_HOOK, array( $post_id ) );
		}
	}

	/**
	 * Cron: remind again about platforms already reminded and still not published. Stops when none is left.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function repeat( $post_id ): void {
		$post_id = (int) $post_id;
		if ( ! self::may_remind() || 'publish' !== get_post_status( $post_id ) || (int) Settings::get( 'manual_repeat_hours', 8 ) < 1 ) {
			return;
		}
		Status_Index::sync_package( $post_id );
		$platforms = self::waiting( self::reminded( Status_Index::get( $post_id ) ), time() );
		if ( $platforms ) {
			self::remind( $post_id, $platforms );
		}
	}

	/**
	 * Entries with a reminder already sent. Pure.
	 *
	 * @param array<string, array<string, string>> $index Status index.
	 * @return array<string, array<string, string>>
	 */
	public static function reminded( array $index ): array {
		return array_filter( $index, static fn( array $entry ): bool => '1' === (string) ( $entry['remind'] ?? '' ) );
	}

	/**
	 * Automatic reminders: switched on, and never from a local copy of the production database.
	 */
	private static function may_remind(): bool {
		return (bool) Settings::get( 'manual_notify', false )
			&& (bool) apply_filters( 'forwp_social_auto_remind', 'production' === wp_get_environment_type() );
	}

	/**
	 * Manual platforms to do now: not published, without a date in the future. Pure.
	 *
	 * @param array<string, array<string, string>> $index Status index.
	 * @param int                                  $now   Unix time.
	 * @return array<int, string>
	 */
	public static function waiting( array $index, int $now ): array {
		$out = array();
		foreach ( $index as $platform => $entry ) {
			if ( Status_Index::MODE_MANUAL === ( $entry['mode'] ?? '' )
				&& in_array( $entry['status'] ?? '', array( Status_Index::PLANNED, Status_Index::MANUAL_PENDING ), true )
				&& (int) strtotime( (string) ( $entry['run_at'] ?? '' ) ) <= $now ) {
				$out[] = (string) $platform;
			}
		}

		return $out;
	}

	/**
	 * Dates of manual platforms that came from meta.json: one event per date, so one message for all of them.
	 *
	 * @param int                                  $post_id Post id.
	 * @param array<string, array<string, string>> $index   Status index.
	 * @return void
	 */
	public static function schedule_reminders( int $post_id, array $index ): void {
		foreach ( self::package_dates( $index, time() ) as $time ) {
			$args = array( $post_id, '', $time );
			if ( ! wp_next_scheduled( self::PLAN_HOOK, $args ) ) {
				wp_schedule_single_event( $time, self::PLAN_HOOK, $args );
			}
		}
	}

	/**
	 * Future dates of manual platforms not set by hand. Pure.
	 *
	 * @param array<string, array<string, string>> $index Status index.
	 * @param int                                  $now   Unix time.
	 * @return array<int, int>
	 */
	public static function package_dates( array $index, int $now ): array {
		$out = array();
		foreach ( $index as $entry ) {
			$time = (int) strtotime( (string) ( $entry['run_at'] ?? '' ) );
			if ( $time > $now && Status_Index::MODE_MANUAL === ( $entry['mode'] ?? '' ) && Status_Index::PLANNED === ( $entry['status'] ?? '' ) && '1' !== (string) ( $entry['run_at_fixed'] ?? '' ) ) {
				$out[ $time ] = $time;
			}
		}

		return array_values( $out );
	}

	/**
	 * Cron: the date of a platform has come (set by hand: one platform; from meta.json: all platforms of that date).
	 *
	 * @param int    $post_id  Post id.
	 * @param string $platform Platform key, '' = every platform with this date.
	 * @param int    $time     Date the event was made for (Unix).
	 * @return void
	 */
	public static function plan_due( $post_id, $platform = '', $time = 0 ): void {
		$post_id  = (int) $post_id;
		$platform = (string) $platform;
		Status_Index::sync_package( $post_id );

		if ( ! self::may_remind() || 'publish' !== get_post_status( $post_id ) ) {
			return;
		}
		$due = array();
		foreach ( Status_Index::get( $post_id ) as $key => $entry ) {
			$mine = '' === $platform ? '1' !== (string) ( $entry['run_at_fixed'] ?? '' ) : $platform === $key;
			if ( $mine && self::is_due( $entry, (int) $time ) ) {
				$due[] = (string) $key;
			}
		}
		if ( $due ) {
			self::remind( $post_id, $due );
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
	 * @param int                $post_id   Post id.
	 * @param array<int, string> $platforms Only these platforms, empty = every manual platform not published yet.
	 * @return true|WP_Error
	 */
	public static function notify( int $post_id, array $platforms = array() ) {
		$post = get_post( $post_id );
		if ( ! $post instanceof WP_Post ) {
			return new WP_Error( 'forwp_social_no_post', __( 'Post not found.', '4wp-social' ), array( 'status' => 404 ) );
		}
		if ( ! class_exists( Telegram_Channel::class ) ) {
			$error = new WP_Error( 'forwp_social_telegram', __( 'Telegram channel is not available.', '4wp-social' ), array( 'status' => 502 ) );
			self::remember( $post_id, array( 'notify_error' => $error->get_error_message() ), $platforms );
			return $error;
		}

		$result = ( new Telegram_Channel() )->send_html( self::message( $post, $platforms ) );
		if ( is_wp_error( $result ) ) {
			self::remember( $post_id, array( 'notify_error' => $result->get_error_message() ), $platforms );
			return $result;
		}

		self::remember(
			$post_id,
			array(
				'notified_at'  => gmdate( 'c' ),
				'notify_error' => '',
			),
			$platforms
		);

		return true;
	}

	/**
	 * Keep the reminder result on the manual platforms of the post.
	 *
	 * @param int                   $post_id   Post id.
	 * @param array<string, string> $fields    Fields.
	 * @param array<int, string>    $platforms Only these platforms, empty = all.
	 * @return void
	 */
	private static function remember( int $post_id, array $fields, array $platforms = array() ): void {
		$index = Status_Index::get( $post_id );
		foreach ( $index as $key => $entry ) {
			if ( Status_Index::MODE_MANUAL === ( $entry['mode'] ?? '' ) && ( ! $platforms || in_array( (string) $key, $platforms, true ) ) ) {
				$index[ $key ] = array_merge( $entry, $fields );
			}
		}
		update_post_meta( $post_id, Status_Index::META, $index );
	}

	/**
	 * Telegram HTML: the post and the manual platforms still to be done.
	 *
	 * @param WP_Post            $post Post.
	 * @param array<int, string> $only Only these platforms, empty = all.
	 */
	private static function message( WP_Post $post, array $only = array() ): string {
		$index = Status_Index::get( (int) $post->ID );
		$lines = array(
			'<b>' . esc_html__( 'Share this material', '4wp-social' ) . '</b>',
			'<a href="' . esc_attr( (string) get_permalink( $post ) ) . '">' . esc_html( Material_Labels::title( (int) $post->ID ) ) . '</a>',
			'',
		);

		foreach ( Platform_Registry::all() as $key => $platform ) {
			$entry = $index[ $key ] ?? null;
			if ( ! is_array( $entry ) || Status_Index::MODE_MANUAL !== ( $entry['mode'] ?? '' ) || ( $only && ! in_array( (string) $key, $only, true ) ) || in_array( $entry['status'] ?? '', array( Job_Repository::PUBLISHED, Status_Index::CANCELLED ), true ) ) {
				continue;
			}
			$link = '' !== (string) ( $entry['url'] ?? '' ) ? (string) $entry['url'] : (string) $platform['url'];
			if ( '' === $link ) {
				continue;
			}
			$sent    = Material_Labels::sent( (string) ( $entry['format'] ?? $platform['format'] ) );
			$lines[] = '<a href="' . esc_attr( $link ) . '">' . esc_html( (string) $platform['label'] ) . '</a>' . ( '' !== $sent ? ' — ' . esc_html( $sent ) : '' );
		}

		// get_edit_post_link() is empty in cron: nobody is logged in.
		$lines[] = '';
		$lines[] = '<a href="' . esc_attr( admin_url( 'post.php?post=' . (int) $post->ID . '&action=edit#forwp-social-manual' ) ) . '">' . esc_html__( 'Mark as published or cancel', '4wp-social' ) . '</a>';

		return implode( "\n", $lines );
	}
}
