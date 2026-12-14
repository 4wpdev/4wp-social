<?php
/**
 * YouTube panel: metric cards that switch the chart, videos with their sources, where the views come from.
 *
 * @package ForWP\Social
 *
 * @var ForWP\Social\Contracts\Analytics_Source_Interface $forwp_social_source Source.
 * @var string                                            $forwp_social_status Source status.
 * @var array<string, mixed>                              $forwp_social_data   Snapshot data: { channel }.
 * @var array{preset: string, start: string, end: string} $forwp_social_range  Period.
 */

use ForWP\Social\Modules\Analytics\Analytics;
use ForWP\Social\Modules\Analytics\Metrics_Store;
use ForWP\Social\Modules\Analytics\Sources\YouTube_Source;
use ForWP\Social\Modules\Posting\Status_Index;

defined( 'ABSPATH' ) || exit;

if ( ! $forwp_social_source instanceof YouTube_Source || Analytics::READY !== $forwp_social_status ) {
	return;
}

$forwp_social_start = $forwp_social_range['start'];
$forwp_social_end   = $forwp_social_range['end'];
$forwp_social_prev  = Metrics_Store::previous_range( $forwp_social_start, $forwp_social_end );

// YouTube closes a day 2–3 days later: compare the same number of days, or every fresh period looks like a fall.
$forwp_social_last   = min( $forwp_social_end, (string) Metrics_Store::latest_day( $forwp_social_source->slug() ) );
$forwp_social_errors = array_filter( array( (string) ( $forwp_social_data['channel']['error'] ?? '' ), (string) ( $forwp_social_data['metrics_error'] ?? '' ) ) );
$forwp_social_now    = array();
$forwp_social_before = array();
if ( $forwp_social_last >= $forwp_social_start ) {
	$forwp_social_closed   = count( Metrics_Store::days( $forwp_social_start, $forwp_social_last ) );
	$forwp_social_prev_end = Metrics_Store::days( $forwp_social_prev[0], $forwp_social_prev[1] )[ $forwp_social_closed - 1 ];
	$forwp_social_now      = $forwp_social_source->period_totals( $forwp_social_start, $forwp_social_last );
	$forwp_social_before   = $forwp_social_source->period_totals( $forwp_social_prev[0], $forwp_social_prev_end );
	if ( is_wp_error( $forwp_social_now ) ) {
		$forwp_social_errors[] = $forwp_social_now->get_error_message();
		$forwp_social_now      = array();
	}
	$forwp_social_before = is_wp_error( $forwp_social_before ) ? array() : $forwp_social_before;
}

$forwp_social_cards = array(
	'views'                   => array( __( 'Views', '4wp-social' ), 'num', __( 'Every start of a video, also when it was swiped away at once.', '4wp-social' ) ),
	'engagedViews'            => array( __( 'Engaged views', '4wp-social' ), 'num', __( 'The viewer stayed after the first seconds.', '4wp-social' ) ),
	'averageViewPercentage'   => array( __( 'Avg viewed', '4wp-social' ), 'percent', __( 'Part of the video watched on average. Over 100% means replays.', '4wp-social' ) ),
	'estimatedMinutesWatched' => array( __( 'Minutes watched', '4wp-social' ), 'num' ),
	'likes'                   => array( __( 'Likes', '4wp-social' ), 'num' ),
	'subscribersNet'          => array( __( 'Net subscribers', '4wp-social' ), 'num' ),
);
$forwp_social_texts = array(
	'top'  => __( 'Top videos', '4wp-social' ),
	'hint' => __( 'Click a day for its top 5 videos', '4wp-social' ),
);
$forwp_social_fmt   = static function ( $value, string $format ): string {
	if ( null === $value ) {
		return '—';
	}
	if ( 'time' === $format ) {
		$sec = (int) round( (float) $value );
		return sprintf( '%d:%02d', intdiv( $sec, 60 ), $sec % 60 );
	}
	return 'percent' === $format ? number_format_i18n( (float) $value, 1 ) . '%' : number_format_i18n( (float) $value );
};

$forwp_social_items = Metrics_Store::items( $forwp_social_source->slug(), $forwp_social_source, $forwp_social_start, $forwp_social_end, 200 );
$forwp_social_posts = Status_Index::posts_by_remote( $forwp_social_source->slug() );
$forwp_social_parts = $forwp_social_source->details( '', $forwp_social_start, $forwp_social_end );
$forwp_social_stats = (array) ( $forwp_social_data['channel']['items'][0]['statistics'] ?? array() );
?>
<?php foreach ( $forwp_social_errors as $forwp_social_error ) : ?>
	<div class="notice notice-error inline"><p><?php echo esc_html( $forwp_social_error ); ?></p></div>
<?php endforeach; ?>
<p class="forwp-social-muted">
	<?php
	if ( $forwp_social_stats ) {
		/* translators: 1: subscribers, 2: views, 3: videos. */
		echo esc_html( sprintf( __( 'Channel, all time: %1$s subscribers · %2$s views · %3$s videos.', '4wp-social' ), number_format_i18n( (float) ( $forwp_social_stats['subscriberCount'] ?? 0 ) ), number_format_i18n( (float) ( $forwp_social_stats['viewCount'] ?? 0 ) ), number_format_i18n( (float) ( $forwp_social_stats['videoCount'] ?? 0 ) ) ) . ' ' );
	}
	if ( $forwp_social_last < $forwp_social_start ) {
		esc_html_e( 'No days of this period are stored yet: use "Fetch data". YouTube closes a day 2–3 days later.', '4wp-social' );
	} elseif ( $forwp_social_last < $forwp_social_end ) {
		/* translators: 1: last day with data, 2: number of days. */
		echo esc_html( sprintf( __( 'Data through %1$s: YouTube closes a day 2–3 days later. The cards compare the first %2$d days of both periods.', '4wp-social' ), $forwp_social_last, $forwp_social_closed ) );
	}
	?>
</p>
<div class="forwp-social-ga">
	<?php require FORWP_SOCIAL_PATH . 'views/partials/analytics-cards.php'; ?>

	<div class="forwp-social-ga__cols">
		<section>
			<div class="forwp-social-ga__head">
				<h3><?php esc_html_e( 'Videos', '4wp-social' ); ?></h3>
				<?php if ( ! is_wp_error( $forwp_social_items ) && $forwp_social_items ) : ?>
					<input type="search" class="forwp-social-ga__search" placeholder="<?php esc_attr_e( 'Title', '4wp-social' ); ?>" aria-label="<?php esc_attr_e( 'Search videos', '4wp-social' ); ?>" />
				<?php endif; ?>
			</div>
			<?php if ( is_wp_error( $forwp_social_items ) ) : ?>
				<p class="forwp-social-muted"><?php echo esc_html( $forwp_social_items->get_error_message() ); ?></p>
			<?php elseif ( ! $forwp_social_items ) : ?>
				<p class="forwp-social-muted"><?php esc_html_e( 'No data for this period.', '4wp-social' ); ?></p>
			<?php else : ?>
				<table class="widefat striped forwp-social-an__table" data-sortable>
					<thead>
						<tr>
							<th data-sort="text"><button type="button"><?php esc_html_e( 'Video', '4wp-social' ); ?></button></th>
							<th data-sort="num"><button type="button"><?php esc_html_e( 'Published', '4wp-social' ); ?></button></th>
							<th class="num is-sorted" data-sort="num" aria-sort="descending"><button type="button"><?php esc_html_e( 'Views', '4wp-social' ); ?></button></th>
							<th class="num" data-sort="num" title="<?php esc_attr_e( 'Engaged views / views: who stayed after the first seconds.', '4wp-social' ); ?>"><button type="button"><?php esc_html_e( 'Stayed', '4wp-social' ); ?></button></th>
							<th class="num" data-sort="num"><button type="button"><?php esc_html_e( 'Viewed', '4wp-social' ); ?></button></th>
							<th class="num" data-sort="num"><button type="button"><?php esc_html_e( 'Likes', '4wp-social' ); ?></button></th>
							<th class="num" data-sort="num"><button type="button"><?php esc_html_e( 'Subs', '4wp-social' ); ?></button></th>
						</tr>
					</thead>
					<tbody class="forwp-social-an__rows">
						<?php foreach ( $forwp_social_items as $forwp_social_v ) : ?>
							<?php
							$forwp_social_title  = '' !== (string) ( $forwp_social_v['title'] ?? '' ) ? (string) $forwp_social_v['title'] : (string) $forwp_social_v['id'];
							$forwp_social_pub    = ! empty( $forwp_social_v['published_at'] ) ? (int) strtotime( (string) $forwp_social_v['published_at'] ) : 0;
							$forwp_social_stayed = $forwp_social_v['views'] > 0 ? 100 * $forwp_social_v['engagedViews'] / $forwp_social_v['views'] : null;
							$forwp_social_watch  = $forwp_social_v['views'] > 0 ? $forwp_social_v['averageViewPercentage'] : null;
							$forwp_social_pid    = $forwp_social_posts[ (string) $forwp_social_v['id'] ] ?? 0;
							?>
							<tr>
								<td data-v="<?php echo esc_attr( mb_strtolower( $forwp_social_title ) ); ?>">
									<div class="forwp-social-ga__video">
										<span class="forwp-social-an__thumb">
											<?php if ( ! empty( $forwp_social_v['thumbnail'] ) ) : ?>
												<img src="<?php echo esc_url( (string) $forwp_social_v['thumbnail'] ); ?>" alt="" loading="lazy" width="64" height="36" />
											<?php endif; ?>
											<?php if ( ! empty( $forwp_social_v['duration'] ) ) : ?>
												<em><?php echo esc_html( $forwp_social_fmt( $forwp_social_v['duration'], 'time' ) ); ?></em>
											<?php endif; ?>
										</span>
										<div class="forwp-social-ga__page">
											<a href="<?php echo esc_url( (string) $forwp_social_v['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $forwp_social_title ); ?></a>
											<span>
												<button type="button" class="button-link forwp-social-ga__who" data-item="<?php echo esc_attr( (string) $forwp_social_v['id'] ); ?>" aria-expanded="false"><?php esc_html_e( 'Sources', '4wp-social' ); ?></button>
												<?php if ( $forwp_social_pid ) : ?>
													· <a href="<?php echo esc_url( (string) get_permalink( $forwp_social_pid ) ); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e( 'On the site', '4wp-social' ); ?></a>
												<?php endif; ?>
											</span>
										</div>
									</div>
								</td>
								<td class="forwp-social-ga__date" data-v="<?php echo esc_attr( (string) $forwp_social_pub ); ?>"><?php echo esc_html( $forwp_social_pub ? wp_date( 'j M Y', $forwp_social_pub ) : '—' ); ?></td>
								<td class="num" data-v="<?php echo esc_attr( (string) $forwp_social_v['views'] ); ?>"><strong><?php echo esc_html( number_format_i18n( $forwp_social_v['views'] ) ); ?></strong></td>
								<td class="num" data-v="<?php echo esc_attr( (string) ( $forwp_social_stayed ?? -1 ) ); ?>"><?php echo esc_html( null === $forwp_social_stayed ? '—' : number_format_i18n( $forwp_social_stayed ) . '%' ); ?></td>
								<td class="num" data-v="<?php echo esc_attr( (string) ( $forwp_social_watch ?? -1 ) ); ?>"><?php echo esc_html( null === $forwp_social_watch ? '—' : number_format_i18n( $forwp_social_watch ) . '%' ); ?></td>
								<td class="num" data-v="<?php echo esc_attr( (string) $forwp_social_v['likes'] ); ?>"><?php echo esc_html( number_format_i18n( $forwp_social_v['likes'] ) ); ?></td>
								<td class="num" data-v="<?php echo esc_attr( (string) $forwp_social_v['subscribersGained'] ); ?>"><?php echo esc_html( number_format_i18n( $forwp_social_v['subscribersGained'] ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<button type="button" class="button forwp-social-ga__more" hidden></button>
			<?php endif; ?>
		</section>
		<aside>
			<?php
			if ( is_wp_error( $forwp_social_parts ) ) {
				echo '<p class="forwp-social-muted">' . esc_html( $forwp_social_parts->get_error_message() ) . '</p>';
			} else {
				$forwp_social_bars = array_map(
					static function ( array $part ): array {
						$rows = array_map(
							static fn( array $row ): array => array(
								'name'  => $row['name'],
								'value' => $row['views'],
							),
							$part['rows']
						);
						return array(
							'title' => $part['title'],
							'total' => (float) array_sum( array_column( $rows, 'value' ) ),
							'rows'  => $rows,
						);
					},
					$forwp_social_parts
				);
				require FORWP_SOCIAL_PATH . 'views/partials/analytics-bars.php';
			}
			?>
		</aside>
	</div>
</div>
