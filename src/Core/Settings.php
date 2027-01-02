<?php
/**
 * Plugin settings (modules on/off, posting defaults).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes forwp_social_settings.
 */
final class Settings {

	public const OPTION_KEY = 'forwp_social_settings';

	/**
	 * Defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array(
			'modules'          => array(
				'share'   => false,
				'posting' => true,
				'feed'    => false,
				'video'   => true,
				'gif'     => true,
			),
			'video'            => array(
				'post_type' => 'video',
				'taxonomy'  => 'video-series',
				'slug'      => 'video',
				'json_ld'   => true,
			),
			'auto_publish'     => false,
			// Who lets a queued job start: the queue itself (auto) or 4WP Planner (planner, only while it is active).
			'approval'         => 'auto',
			'delay_minutes'    => 0,
			'manual_delay_minutes' => 1440,
			// Remind again until the platform is marked as published, 0 = once.
			'manual_repeat_hours'  => 8,
			// Off by default: needs the Telegram channel of 4WP Booking.
			'manual_notify'    => false,
			'default_privacy'  => 'public',
			// TikTok posts that go out by date. Until TikTok audits the app only SELF_ONLY is accepted.
			'tiktok_privacy'   => 'SELF_ONLY',
			'caption_language' => 'en',
			// Analytics: fetch every connected source once a day (WP-Cron). "Fetch now" stays manual.
			'analytics_daily'  => true,
		);
	}

	/**
	 * All settings merged with defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all(): array {
		$stored   = get_option( self::OPTION_KEY, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$defaults = self::defaults();

		$settings            = array_merge( $defaults, $stored );
		$settings['modules'] = array_merge(
			$defaults['modules'],
			isset( $stored['modules'] ) && is_array( $stored['modules'] ) ? $stored['modules'] : array()
		);
		$settings['video']   = array_merge(
			$defaults['video'],
			isset( $stored['video'] ) && is_array( $stored['video'] ) ? $stored['video'] : array()
		);

		return $settings;
	}

	/**
	 * One setting.
	 *
	 * @param string $key      Key.
	 * @param mixed  $fallback Fallback when missing.
	 * @return mixed
	 */
	public static function get( string $key, $fallback = null ) {
		$all = self::all();

		return array_key_exists( $key, $all ) ? $all[ $key ] : $fallback;
	}

	/**
	 * Whether a module is switched on.
	 *
	 * @param string $slug Module slug.
	 */
	public static function is_module_enabled( string $slug ): bool {
		$modules = self::all()['modules'];

		return ! empty( $modules[ $slug ] );
	}

	/**
	 * Save sanitized settings.
	 *
	 * @param array<string, mixed> $input Raw input.
	 */
	public static function save( array $input ): void {
		$current = self::all();

		$modules = array();
		foreach ( array_keys( $current['modules'] ) as $slug ) {
			$modules[ $slug ] = ! empty( $input['modules'][ $slug ] );
		}

		$privacy = sanitize_key( (string) ( $input['default_privacy'] ?? $current['default_privacy'] ) );
		if ( ! in_array( $privacy, array( 'public', 'unlisted', 'private' ), true ) ) {
			$privacy = 'public';
		}

		$approval = sanitize_key( (string) ( $input['approval'] ?? $current['approval'] ) );
		if ( ! in_array( $approval, array( 'auto', 'planner' ), true ) ) {
			$approval = 'auto';
		}

		$tiktok = strtoupper( sanitize_key( (string) ( $input['tiktok_privacy'] ?? $current['tiktok_privacy'] ) ) );
		if ( ! in_array( $tiktok, array( 'PUBLIC_TO_EVERYONE', 'MUTUAL_FOLLOW_FRIENDS', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY' ), true ) ) {
			$tiktok = 'SELF_ONLY';
		}

		$language = sanitize_key( (string) ( $input['caption_language'] ?? $current['caption_language'] ) );

		$video_in = isset( $input['video'] ) && is_array( $input['video'] ) ? $input['video'] : array();
		$video    = array( 'json_ld' => ! empty( $video_in['json_ld'] ) );
		foreach ( array( 'post_type' => 20, 'taxonomy' => 32, 'slug' => 200 ) as $key => $max ) {
			$value         = 'slug' === $key
				? sanitize_title( (string) ( $video_in[ $key ] ?? '' ) )
				: sanitize_key( (string) ( $video_in[ $key ] ?? '' ) );
			$video[ $key ] = ( '' !== $value && strlen( $value ) <= $max ) ? $value : $current['video'][ $key ];
		}

		update_option(
			self::OPTION_KEY,
			array(
				'modules'          => $modules,
				'video'            => $video,
				'auto_publish'     => ! empty( $input['auto_publish'] ),
				'approval'         => $approval,
				'delay_minutes'    => max( 0, min( 10080, (int) ( $input['delay_minutes'] ?? 0 ) ) ),
				'manual_delay_minutes' => max( 0, min( 10080, (int) ( $input['manual_delay_minutes'] ?? $current['manual_delay_minutes'] ) ) ),
				'manual_repeat_hours'  => max( 0, min( 168, (int) ( $input['manual_repeat_hours'] ?? ( $current['manual_repeat_hours'] ?? 8 ) ) ) ),
				'manual_notify'    => ! empty( $input['manual_notify'] ),
				'default_privacy'  => $privacy,
				'tiktok_privacy'   => $tiktok,
				'caption_language' => '' !== $language ? $language : 'en',
				'analytics_daily'  => ! empty( $input['analytics_daily'] ),
			),
			false
		);
	}
}
