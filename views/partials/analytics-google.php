<?php
/**
 * Google Analytics panel: metric cards that switch the chart, top pages, traffic channels and sources.
 *
 * @package ForWP\Social
 *
 * @var ForWP\Social\Contracts\Analytics_Source_Interface $forwp_social_source Source.
 * @var string                                            $forwp_social_status Source status.
 * @var array<string, mixed>                              $forwp_social_data   Snapshot data.
 * @var array{preset: string, start: string, end: string} $forwp_social_range  Period.
 */

use ForWP\Social\Modules\Analytics\Analytics;
use ForWP\Social\Modules\Analytics\Metrics_Store;
use ForWP\Social\Modules\Analytics\Sources\Google_Analytics_Source;

defined( 'ABSPATH' ) || exit;

if ( ! $forwp_social_source instanceof Google_Analytics_Source || Analytics::READY !== $forwp_social_status ) {
	return;
}

if ( ! empty( $forwp_social_data['metrics_error'] ) ) {
	echo '<div class="notice notice-error inline"><p>' . esc_html( (string) $forwp_social_data['metrics_error'] ) . '</p></div>';
}

$forwp_social_ga_start = $forwp_social_range['start'];
$forwp_social_ga_end   = $forwp_social_range['end'];
$forwp_social_ga_prev  = Metrics_Store::previous_range( $forwp_social_ga_start, $forwp_social_ga_end );
$forwp_social_ga_cards = array(
	'activeUsers'     => array( __( 'Users', '4wp-social' ), 'num' ),
	'sessions'        => array( __( 'Sessions', '4wp-social' ), 'num' ),
	'screenPageViews' => array( __( 'Page views', '4wp-social' ), 'num' ),
	'newUsers'        => array( __( 'New users', '4wp-social' ), 'num' ),
	'avgEngagement'   => array( __( 'Avg engagement time', '4wp-social' ), 'time' ),
	'engagementRate'  => array( __( 'Engagement rate', '4wp-social' ), 'percent' ),
);

$forwp_social_ga_fmt = static function ( $value, string $format ): string {
	if ( null === $value ) {
		return '—';
	}
	if ( 'time' === $format ) {
		$sec = (int) round( (float) $value );
		return sprintf( '%d:%02d', intdiv( $sec, 60 ), $sec % 60 );
	}
	return 'percent' === $format ? number_format_i18n( (float) $value, 1 ) . '%' : number_format_i18n( (float) $value );
};

$forwp_social_ga_total = $forwp_social_source->period_totals( $forwp_social_ga_start, $forwp_social_ga_end );
$forwp_social_ga_old   = $forwp_social_source->period_totals( $forwp_social_ga_prev[0], $forwp_social_ga_prev[1] );
$forwp_social_ga_error = is_wp_error( $forwp_social_ga_total ) ? $forwp_social_ga_total->get_error_message() : '';
$forwp_social_ga_total = is_wp_error( $forwp_social_ga_total ) ? array() : $forwp_social_ga_total;
$forwp_social_ga_old   = is_wp_error( $forwp_social_ga_old ) ? array() : $forwp_social_ga_old;
$forwp_social_ga_items = Metrics_Store::items( $forwp_social_source->slug(), $forwp_social_source, $forwp_social_ga_start, $forwp_social_ga_end, 200 );
$forwp_social_traffic  = $forwp_social_source->traffic( $forwp_social_ga_start, $forwp_social_ga_end );
$forwp_social_ga_views = max( 1.0, (float) ( $forwp_social_ga_total['screenPageViews'] ?? 0 ) );
$forwp_social_ga_sess  = max( 1.0, (float) ( $forwp_social_ga_total['sessions'] ?? 0 ) );
?>
<?php if ( '' !== $forwp_social_ga_error ) : ?>
	<div class="notice notice-error inline"><p><?php echo esc_html( $forwp_social_ga_error ); ?></p></div>
<?php endif; ?>
<div class="forwp-social-ga">
	<?php
	$forwp_social_cards  = $forwp_social_ga_cards;
	$forwp_social_now    = $forwp_social_ga_total;
	$forwp_social_before = $forwp_social_ga_old;
	$forwp_social_fmt    = $forwp_social_ga_fmt;
	$forwp_social_texts  = array(
		'top'  => __( 'Top pages', '4wp-social' ),
		'hint' => __( 'Click a day for its top 5 pages', '4wp-social' ),
	);
	require FORWP_SOCIAL_PATH . 'views/partials/analytics-cards.php';
	?>

	<div class="forwp-social-ga__cols">
		<section>
			<div class="forwp-social-ga__head">
				<h3><?php esc_html_e( 'Pages', '4wp-social' ); ?></h3>
				<?php if ( ! is_wp_error( $forwp_social_ga_items ) && $forwp_social_ga_items ) : ?>
					<input type="search" class="forwp-social-ga__search" placeholder="<?php esc_attr_e( 'Title or path', '4wp-social' ); ?>" aria-label="<?php esc_attr_e( 'Search pages', '4wp-social' ); ?>" />
				<?php endif; ?>
			</div>
			<?php if ( is_wp_error( $forwp_social_ga_items ) ) : ?>
				<p class="forwp-social-muted"><?php echo esc_html( $forwp_social_ga_items->get_error_message() ); ?></p>
			<?php elseif ( ! $forwp_social_ga_items ) : ?>
				<p class="forwp-social-muted"><?php esc_html_e( 'No data for this period.', '4wp-social' ); ?></p>
			<?php else : ?>
				<table class="widefat striped forwp-social-an__table" data-sortable>
					<thead>
						<tr>
							<th data-sort="text"><button type="button"><?php esc_html_e( 'Page', '4wp-social' ); ?></button></th>
							<th class="num is-sorted" data-sort="num" aria-sort="descending"><button type="button"><?php esc_html_e( 'Views', '4wp-social' ); ?></button></th>
							<th class="num" data-sort="num"><button type="button"><?php esc_html_e( '% of views', '4wp-social' ); ?></button></th>
							<th class="num" data-sort="num"><button type="button"><?php esc_html_e( 'Users', '4wp-social' ); ?></button></th>
							<th class="num" data-sort="num"><button type="button"><?php esc_html_e( 'Avg time', '4wp-social' ); ?></button></th>
						</tr>
					</thead>
					<tbody class="forwp-social-an__rows">
						<?php foreach ( $forwp_social_ga_items as $forwp_social_v ) : ?>
							<tr>
								<td data-v="<?php echo esc_attr( mb_strtolower( $forwp_social_v['title'] . ' ' . $forwp_social_v['id'] ) ); ?>">
									<div class="forwp-social-ga__page">
										<a href="<?php echo esc_url( (string) $forwp_social_v['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( (string) $forwp_social_v['title'] ); ?></a>
										<span><?php echo esc_html( (string) $forwp_social_v['id'] ); ?> · <button type="button" class="button-link forwp-social-ga__who" data-item="<?php echo esc_attr( (string) $forwp_social_v['id'] ); ?>" aria-expanded="false"><?php esc_html_e( 'Sources', '4wp-social' ); ?></button></span>
									</div>
								</td>
								<td class="num" data-v="<?php echo esc_attr( (string) $forwp_social_v['views'] ); ?>"><strong><?php echo esc_html( number_format_i18n( $forwp_social_v['views'] ) ); ?></strong></td>
								<td class="num" data-v="<?php echo esc_attr( (string) $forwp_social_v['views'] ); ?>"><?php echo esc_html( number_format_i18n( 100 * $forwp_social_v['views'] / $forwp_social_ga_views, 1 ) . '%' ); ?></td>
								<td class="num" data-v="<?php echo esc_attr( (string) $forwp_social_v['users'] ); ?>"><?php echo esc_html( number_format_i18n( $forwp_social_v['users'] ) ); ?></td>
								<td class="num" data-v="<?php echo esc_attr( (string) $forwp_social_v['avgEngagement'] ); ?>"><?php echo esc_html( $forwp_social_ga_fmt( $forwp_social_v['avgEngagement'], 'time' ) ); ?></td>
							</tr>
						<?php endforeach; ?>
					</tbody>
				</table>
				<button type="button" class="button forwp-social-ga__more" hidden></button>
			<?php endif; ?>
		</section>
		<aside>
			<?php if ( is_wp_error( $forwp_social_traffic ) ) : ?>
				<p class="forwp-social-muted"><?php echo esc_html( $forwp_social_traffic->get_error_message() ); ?></p>
			<?php else : ?>
				<?php
				$forwp_social_bars = array();
				foreach ( array(
					'channels' => __( 'Channels, sessions', '4wp-social' ),
					'sources'  => __( 'Sources, sessions', '4wp-social' ),
				) as $forwp_social_part => $forwp_social_title ) {
					$forwp_social_bars[] = array(
						'title' => $forwp_social_title,
						'total' => $forwp_social_ga_sess,
						'rows'  => array_map(
							static fn( array $row ): array => array(
								'name'  => (string) $row['name'],
								'value' => (float) $row['sessions'],
							),
							(array) ( $forwp_social_traffic[ $forwp_social_part ] ?? array() )
						),
					);
				}
				require FORWP_SOCIAL_PATH . 'views/partials/analytics-bars.php';
				?>
			<?php endif; ?>
		</aside>
	</div>
</div>
