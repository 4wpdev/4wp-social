<?php
/**
 * Front-end toolbar for administrators: what the current page brings and where it was posted.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Toolbar;

use ForWP\Social\Contracts\Analytics_Daily_Interface;
use ForWP\Social\Modules\Analytics\Analytics;
use ForWP\Social\Modules\Analytics\Metrics_Store;
use ForWP\Social\Modules\Analytics\Sources\Google_Analytics_Source;
use ForWP\Social\Modules\Posting\Calendar;
use ForWP\Social\Modules\Posting\Job_Repository;
use ForWP\Social\Modules\Posting\Platform_Icons;
use ForWP\Social\Modules\Posting\Platform_Registry;
use ForWP\Social\Modules\Posting\Status_Column;
use ForWP\Social\Modules\Posting\Status_Index;

defined( 'ABSPATH' ) || exit;

/**
 * The page prints only its context (home / archive / single); sections come by REST when the toolbar opens.
 */
final class Toolbar {

	public const CAP = 'manage_options';

	public const HOME    = 'home';
	public const ARCHIVE = 'archive';
	public const SINGLE  = 'single';

	private const PRESET = '28d';

	/**
	 * Hook the assets.
	 */
	public static function boot(): void {
		add_action( 'wp_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Assets and context, administrators only.
	 */
	public static function enqueue(): void {
		/**
		 * Show the toolbar on this page.
		 *
		 * @param bool $show Show.
		 */
		if ( ! current_user_can( self::CAP ) || is_customize_preview() || is_embed() || ! apply_filters( 'forwp_social_toolbar_show', true ) ) {
			return;
		}

		$css = FORWP_SOCIAL_PATH . 'assets/toolbar.css';
		$js  = FORWP_SOCIAL_PATH . 'assets/toolbar.js';
		wp_enqueue_style( 'forwp-social-toolbar', FORWP_SOCIAL_URL . 'assets/toolbar.css', array(), is_readable( $css ) ? (string) filemtime( $css ) : FORWP_SOCIAL_VERSION );
		wp_enqueue_script( 'forwp-social-toolbar', FORWP_SOCIAL_URL . 'assets/toolbar.js', array( 'wp-api-fetch' ), is_readable( $js ) ? (string) filemtime( $js ) : FORWP_SOCIAL_VERSION, true );
		wp_localize_script(
			'forwp-social-toolbar',
			'forwpSocialToolbar',
			array(
				'context' => self::context(),
				'i18n'    => array(
					'open'    => __( '4WP Social', '4wp-social' ),
					'close'   => __( 'Close', '4wp-social' ),
					'loading' => __( 'Loading…', '4wp-social' ),
					'error'   => __( 'Request failed.', '4wp-social' ),
				),
			)
		);
	}

	/**
	 * What the visitor is looking at.
	 *
	 * @return array{view: string, id: int, type: string}
	 */
	public static function context(): array {
		$context = array(
			'view' => self::HOME,
			'id'   => 0,
			'type' => '',
		);

		if ( is_post_type_archive() ) {
			$type            = get_query_var( 'post_type' );
			$context['view'] = self::ARCHIVE;
			$context['type'] = (string) ( is_array( $type ) ? reset( $type ) : $type );
		} elseif ( ! is_front_page() && ( is_home() || is_page( 'blog' ) ) ) {
			$context['view'] = self::ARCHIVE;
			$context['type'] = 'post';
		} elseif ( ! is_front_page() && is_singular() ) {
			$context['view'] = self::SINGLE;
			$context['id']   = (int) get_queried_object_id();
			$context['type'] = (string) get_post_type( $context['id'] );
		}

		/**
		 * Toolbar context of the current page.
		 *
		 * @param array{view: string, id: int, type: string} $context Context.
		 */
		return (array) apply_filters( 'forwp_social_toolbar_context', $context );
	}

	/**
	 * Toolbar content.
	 *
	 * @param string $view View: home, archive, single.
	 * @param int    $id   Post id (single).
	 * @param string $type Post type (archive).
	 * @return array{title: string, links: array<int, array<string, string>>, sections: array<int, array<string, mixed>>}
	 */
	public static function data( string $view, int $id, string $type ): array {
		$links = array();
		if ( self::SINGLE === $view ) {
			$object   = get_post_type_object( (string) get_post_type( $id ) );
			$title    = $object ? (string) $object->labels->singular_name : '';
			$links[]  = self::link( __( 'Edit', '4wp-social' ), (string) get_edit_post_link( $id, 'raw' ) );
			$sections = array( self::traffic( array( self::path( (string) get_permalink( $id ) ) ) ), self::platforms( $id ), self::about( $id ) );
		} elseif ( self::ARCHIVE === $view ) {
			$object   = get_post_type_object( $type );
			$title    = $object ? (string) $object->labels->name : '';
			$ids      = self::ids( $type );
			$paths    = array_map( static fn( int $post_id ): string => self::path( (string) get_permalink( $post_id ) ), $ids );
			$links[]  = self::link( __( 'All items', '4wp-social' ), admin_url( 'edit.php?post_type=' . $type ) );
			$sections = $ids ? array( self::traffic( $paths ), self::top( $paths ), self::coverage( $ids ) ) : array();
		} else {
			$title    = __( 'Site', '4wp-social' );
			$links[]  = self::link( __( 'Calendar', '4wp-social' ), admin_url( 'admin.php?page=forwp-social-calendar' ) );
			$sections = array( self::traffic( array() ), self::top( array() ), self::schedule() );
		}
		$links[] = self::link( __( 'Analytics', '4wp-social' ), admin_url( 'admin.php?page=forwp-social-analytics' ) );

		/**
		 * Toolbar sections: other plugins add their own here.
		 *
		 * Section: { title, stats: [ { label, value, delta } ] } or { title, rows: [ { label, url, value, state, icon } ] }, optional note.
		 *
		 * @param array<int, array<string, mixed>> $sections Sections.
		 * @param string                           $view     View.
		 * @param int                              $id       Post id.
		 * @param string                           $type     Post type.
		 */
		$sections = (array) apply_filters( 'forwp_social_toolbar_sections', $sections, $view, $id, $type );

		return array(
			'title'    => $title,
			'links'    => array_values( array_filter( $links, static fn( array $link ): bool => '' !== $link['url'] ) ),
			'sections' => array_values( array_filter( $sections ) ),
		);
	}

	/**
	 * Google Analytics numbers of the pages (empty = whole site) against the previous period.
	 *
	 * @param string[] $paths Page paths.
	 * @return array<string, mixed>
	 */
	private static function traffic( array $paths ): array {
		$out = array( 'title' => __( 'Google Analytics · 28 days', '4wp-social' ) );
		$ga  = self::ga();
		if ( ! $ga ) {
			return $out + array( 'note' => __( 'Google Analytics is not connected.', '4wp-social' ) );
		}

		$range = self::range();
		$prev  = Metrics_Store::previous_range( $range['start'], $range['end'] );
		$now   = $ga->period_totals( $range['start'], $range['end'], $paths );
		if ( is_wp_error( $now ) ) {
			return $out + array( 'note' => $now->get_error_message() );
		}
		$old = $ga->period_totals( $prev[0], $prev[1], $paths );
		$old = is_wp_error( $old ) ? array() : $old;

		$stats = array();
		foreach ( array(
			'screenPageViews' => __( 'Views', '4wp-social' ),
			'activeUsers'     => __( 'Users', '4wp-social' ),
			'avgEngagement'   => __( 'Avg time', '4wp-social' ),
		) as $key => $label ) {
			$delta   = Metrics_Store::delta( $now[ $key ], $old[ $key ] ?? null );
			$stats[] = array(
				'label' => $label,
				'value' => 'avgEngagement' === $key ? sprintf( '%d:%02d', intdiv( (int) round( $now[ $key ] ), 60 ), (int) round( $now[ $key ] ) % 60 ) : number_format_i18n( $now[ $key ] ),
				'delta' => null === $delta ? null : round( $delta, 1 ),
			);
		}

		return $out + array( 'stats' => $stats );
	}

	/**
	 * Top 5 pages by views.
	 *
	 * @param string[] $paths Page paths (empty = whole site).
	 * @return array<string, mixed>
	 */
	private static function top( array $paths ): array {
		$ga = self::ga();
		if ( ! $ga ) {
			return array();
		}

		$range = self::range();
		$key   = 'forwp_social_toolbar_top_' . md5( implode( '|', array( $range['start'], $range['end'], implode( ',', $paths ), (string) get_option( Metrics_Store::ITEMS_VERSION, '' ) ) ) );
		$pages = get_transient( $key );
		if ( ! is_array( $pages ) ) {
			$pages = $ga->pages( $range['start'], $range['end'], 5, $paths );
			if ( is_wp_error( $pages ) ) {
				return array();
			}
			set_transient( $key, $pages, DAY_IN_SECONDS );
		}

		return $pages ? array(
			'title' => __( 'Most viewed', '4wp-social' ),
			'rows'  => array_map(
				static fn( array $page ): array => array(
					'label' => (string) $page['title'],
					'url'   => (string) $page['url'],
					'value' => number_format_i18n( $page['views'] ),
				),
				$pages
			),
		) : array();
	}

	/**
	 * Where one post went: status, link and the platform's own views.
	 *
	 * @param int $id Post id.
	 * @return array<string, mixed>
	 */
	private static function platforms( int $id ): array {
		$registry = Platform_Registry::all( false );
		$rows     = array();
		foreach ( Status_Index::get( $id ) as $key => $entry ) {
			$key    = (string) $key;
			$status = (string) ( $entry['status'] ?? '' );
			$state  = Status_Column::status_label( $status );
			if ( '' !== (string) ( $entry['run_at'] ?? '' ) && in_array( $status, array( Status_Index::PLANNED, Job_Repository::QUEUED ), true ) ) {
				$state .= ' · ' . wp_date( get_option( 'date_format' ), (int) strtotime( (string) $entry['run_at'] ) );
			}
			$rows[] = array(
				'icon'     => Platform_Icons::render( $key ),
				'label'    => (string) ( $registry[ $key ]['label'] ?? $key ),
				'url'      => (string) ( $entry['url'] ?? '' ),
				'value'    => Job_Repository::PUBLISHED === $status ? self::platform_views( $key, (string) ( $entry['remote_id'] ?? '' ) ) : '',
				'state'    => $state,
				'status'   => $status,
				'external' => true,
			);
		}

		return array( 'title' => __( 'Platforms', '4wp-social' ) ) + ( $rows ? array( 'rows' => $rows ) : array( 'note' => __( 'Not sent to any platform yet.', '4wp-social' ) ) );
	}

	/**
	 * "1,204 views" of one published item for the period, or '' when the platform gives none.
	 *
	 * @param string $platform  Platform slug.
	 * @param string $remote_id Item id on the platform.
	 */
	private static function platform_views( string $platform, string $remote_id ): string {
		$source = Analytics::source( $platform );
		if ( '' === $remote_id || ! $source instanceof Analytics_Daily_Interface || Analytics::READY !== $source->status() ) {
			return '';
		}

		$range = self::range();
		$items = Metrics_Store::items( $platform, $source, $range['start'], $range['end'], 200 );
		if ( is_wp_error( $items ) ) {
			return '';
		}

		$column = (string) array_key_first( $source->item_columns() );
		foreach ( $items as $item ) {
			if ( (string) ( $item['id'] ?? '' ) === $remote_id ) {
				/* translators: %s: number of views. */
				return sprintf( _n( '%s view', '%s views', (int) ( $item[ $column ] ?? 0 ), '4wp-social' ), number_format_i18n( (float) ( $item[ $column ] ?? 0 ) ) );
			}
		}

		return '';
	}

	/**
	 * What the post is tied to: focus keyword, Google index status, main link, series.
	 *
	 * @param int $id Post id.
	 * @return array<string, mixed>
	 */
	private static function about( int $id ): array {
		$rows  = array();
		$focus = trim( (string) get_post_meta( $id, '_yoast_wpseo_focuskw', true ) );
		if ( '' !== $focus ) {
			$rows[] = array(
				'label' => __( 'Focus keyword', '4wp-social' ),
				'value' => $focus,
			);
		}

		// Saved by 4WP SEO Helper.
		$index = json_decode( (string) get_post_meta( $id, '_forwp_seo_gsc_index_last_status', true ), true );
		if ( is_array( $index ) && ! empty( $index['coverage'] ) ) {
			$rows[] = array(
				'label' => __( 'Google index', '4wp-social' ),
				'value' => (string) $index['coverage'],
			);
		}

		$source = (string) get_post_meta( $id, 'source_url', true );
		if ( '' !== $source ) {
			$rows[] = array(
				'label' => __( 'Source URL', '4wp-social' ),
				'value' => self::path( $source ),
				'url'   => $source,
			);
		}

		foreach ( Calendar::series_taxonomies() as $taxonomy ) {
			$terms = is_object_in_taxonomy( (string) get_post_type( $id ), $taxonomy ) ? get_the_terms( $id, $taxonomy ) : false;
			foreach ( is_array( $terms ) ? $terms : array() as $term ) {
				$link   = get_term_link( $term );
				$rows[] = array(
					'label' => __( 'Series', '4wp-social' ),
					'value' => $term->name,
					'url'   => is_wp_error( $link ) ? '' : $link,
				);
			}
		}

		return $rows ? array(
			'title' => __( 'About', '4wp-social' ),
			'rows'  => $rows,
		) : array();
	}

	/**
	 * How many posts of the list each platform has.
	 *
	 * @param int[] $ids Post ids.
	 * @return array<string, mixed>
	 */
	private static function coverage( array $ids ): array {
		update_meta_cache( 'post', $ids );
		$counts   = self::count_platforms( array_map( array( Status_Index::class, 'get' ), $ids ) );
		$registry = Platform_Registry::all( false );
		$rows     = array();
		foreach ( $counts as $key => $count ) {
			$rows[] = array(
				'icon'   => Platform_Icons::render( $key ),
				'label'  => (string) ( $registry[ $key ]['label'] ?? $key ),
				'value'  => number_format_i18n( $count['published'] ) . ' / ' . number_format_i18n( count( $ids ) ),
				/* translators: %d: number of posts. */
				'state'  => $count['failed'] ? sprintf( __( '%d failed', '4wp-social' ), $count['failed'] ) : '',
				'status' => $count['failed'] ? Job_Repository::FAILED : '',
			);
		}

		return $rows ? array(
			'title' => __( 'Published on platforms', '4wp-social' ),
			'rows'  => $rows,
		) : array();
	}

	/**
	 * Published and failed posts per platform, most published first.
	 *
	 * @param array<int, array<string, array<string, string>>> $indexes Status index of each post.
	 * @return array<string, array{published: int, failed: int}>
	 */
	public static function count_platforms( array $indexes ): array {
		$out = array();
		foreach ( $indexes as $index ) {
			foreach ( $index as $key => $entry ) {
				$out[ $key ] = $out[ $key ] ?? array(
					'published' => 0,
					'failed'    => 0,
				);
				$status      = (string) ( $entry['status'] ?? '' );
				if ( isset( $out[ $key ][ $status ] ) ) {
					++$out[ $key ][ $status ];
				}
			}
		}
		uasort( $out, static fn( array $a, array $b ): int => $b['published'] <=> $a['published'] );

		return $out;
	}

	/**
	 * Next posts of the queue.
	 *
	 * @return array<string, mixed>
	 */
	private static function schedule(): array {
		$rows = array_map(
			static fn( array $item ): array => array(
				'icon'  => Platform_Icons::render( $item['platform'] ),
				'label' => (string) $item['title'],
				'url'   => (string) $item['edit_url'],
				'value' => (string) wp_date( 'j M, H:i', (int) strtotime( $item['run_at'] ) ),
			),
			Calendar::scheduled( '', 5 )
		);

		return array( 'title' => __( 'Scheduled', '4wp-social' ) ) + ( $rows ? array( 'rows' => $rows ) : array( 'note' => __( 'Nothing is scheduled.', '4wp-social' ) ) );
	}

	/**
	 * Connected Google Analytics source, or null.
	 */
	private static function ga(): ?Google_Analytics_Source {
		$source = Analytics::source( 'analytics.google.com' );

		return $source instanceof Google_Analytics_Source && Analytics::READY === $source->status() ? $source : null;
	}

	/**
	 * Period of every number in the toolbar.
	 *
	 * @return array{preset: string, start: string, end: string}
	 */
	private static function range(): array {
		return Metrics_Store::resolve_range( self::PRESET, '', '', time() );
	}

	/**
	 * Published posts of a type.
	 *
	 * @param string $type Post type.
	 * @return int[]
	 */
	private static function ids( string $type ): array {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'   => $type,
					'post_status' => 'publish',
					'numberposts' => 500,
					'fields'      => 'ids',
				)
			)
		);
	}

	/**
	 * Path of a URL, as GA4 stores it.
	 *
	 * @param string $url URL.
	 */
	private static function path( string $url ): string {
		return (string) ( wp_parse_url( $url, PHP_URL_PATH ) ?: '/' ); // phpcs:ignore Universal.Operators.DisallowShortTernary.Found -- null, false and '' all mean the root.
	}

	/**
	 * Header link.
	 *
	 * @param string $label Label.
	 * @param string $url   URL.
	 * @return array{label: string, url: string}
	 */
	private static function link( string $label, string $url ): array {
		return array(
			'label' => $label,
			'url'   => $url,
		);
	}
}
