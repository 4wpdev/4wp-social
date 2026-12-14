<?php
/**
 * Metric cards that switch the chart, with the previous period. Shared by the Google Analytics and YouTube panels.
 *
 * @package ForWP\Social
 *
 * @var ForWP\Social\Contracts\Analytics_Source_Interface $forwp_social_source Source.
 * @var array{preset: string, start: string, end: string} $forwp_social_range  Period.
 * @var array<string, array<int, string>>                 $forwp_social_cards  Metric => [ label, format, hint ]; the first one is shown on the chart.
 * @var array<string, float>                              $forwp_social_now    Totals of the period.
 * @var array<string, float>                              $forwp_social_before Totals of the previous period.
 * @var array{top: string, hint: string}                  $forwp_social_texts  Heading of the day's top list and the chart hint.
 * @var callable                                          $forwp_social_fmt    Value formatter ( value, format ).
 */

use ForWP\Social\Modules\Analytics\Metrics_Store;

defined( 'ABSPATH' ) || exit;

$forwp_social_prev = Metrics_Store::previous_range( $forwp_social_range['start'], $forwp_social_range['end'] );

// A day without a row: zero inside the stored history, a gap outside it. A metric added later has gaps too.
$forwp_social_series = static function ( array $rows, array $days, string $metric ): array {
	$first = (string) array_key_first( $rows );
	$last  = (string) array_key_last( $rows );
	return array_map(
		static function ( string $day ) use ( $rows, $metric, $first, $last ) {
			if ( ! $rows || $day < $first || $day > $last ) {
				return null;
			}
			return isset( $rows[ $day ] ) ? ( $rows[ $day ][ $metric ] ?? null ) : 0.0;
		},
		$days
	);
};

$forwp_social_rows_now = Metrics_Store::rows( $forwp_social_source->slug(), $forwp_social_range['start'], $forwp_social_range['end'] );
$forwp_social_rows_old = Metrics_Store::rows( $forwp_social_source->slug(), $forwp_social_prev[0], $forwp_social_prev[1] );
$forwp_social_json     = array(
	'source'   => $forwp_social_source->slug(),
	'top'      => $forwp_social_texts['top'],
	'days'     => Metrics_Store::days( $forwp_social_range['start'], $forwp_social_range['end'] ),
	'prevDays' => Metrics_Store::days( $forwp_social_prev[0], $forwp_social_prev[1] ),
	'metrics'  => array(),
);
foreach ( $forwp_social_cards as $forwp_social_key => $forwp_social_card ) {
	$forwp_social_json['metrics'][ $forwp_social_key ] = array(
		'label'  => $forwp_social_card[0],
		'format' => $forwp_social_card[1],
		'cur'    => $forwp_social_series( $forwp_social_rows_now, $forwp_social_json['days'], $forwp_social_key ),
		'prev'   => $forwp_social_series( $forwp_social_rows_old, $forwp_social_json['prevDays'], $forwp_social_key ),
	);
}
?>
<script type="application/json" class="forwp-social-ga__data"><?php echo wp_json_encode( $forwp_social_json, JSON_HEX_TAG | JSON_HEX_AMP ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON with < > & escaped. ?></script>
<div class="forwp-social-ga__cards">
	<?php foreach ( $forwp_social_cards as $forwp_social_key => $forwp_social_card ) : ?>
		<?php $forwp_social_delta = Metrics_Store::delta( $forwp_social_now[ $forwp_social_key ] ?? null, $forwp_social_before[ $forwp_social_key ] ?? null ); ?>
		<button type="button" class="forwp-social-ga__card" data-metric="<?php echo esc_attr( $forwp_social_key ); ?>" title="<?php echo esc_attr( $forwp_social_card[2] ?? '' ); ?>" aria-pressed="<?php echo array_key_first( $forwp_social_cards ) === $forwp_social_key ? 'true' : 'false'; ?>">
			<span><?php echo esc_html( $forwp_social_card[0] ); ?></span>
			<strong><?php echo esc_html( $forwp_social_fmt( $forwp_social_now[ $forwp_social_key ] ?? null, $forwp_social_card[1] ) ); ?></strong>
			<small>
				<?php if ( null !== $forwp_social_delta ) : ?>
					<em class="forwp-social-an__delta <?php echo $forwp_social_delta >= 0 ? 'is-up' : 'is-down'; ?>"><?php echo esc_html( ( $forwp_social_delta >= 0 ? '▲ ' : '▼ ' ) . number_format_i18n( abs( $forwp_social_delta ), 1 ) . '%' ); ?></em>
					<?php
					/* translators: %s: value in the previous period. */
					echo esc_html( sprintf( __( 'from %s', '4wp-social' ), $forwp_social_fmt( $forwp_social_before[ $forwp_social_key ], $forwp_social_card[1] ) ) );
					?>
				<?php else : ?>
					—
				<?php endif; ?>
			</small>
		</button>
	<?php endforeach; ?>
</div>
<div class="forwp-social-ga__plot">
	<div class="forwp-social-ga__legend">
		<span><?php echo esc_html( $forwp_social_range['start'] . ' → ' . $forwp_social_range['end'] ); ?></span>
		<span class="is-prev"><?php echo esc_html( $forwp_social_prev[0] . ' → ' . $forwp_social_prev[1] ); ?></span>
		<em><?php echo esc_html( $forwp_social_texts['hint'] ); ?></em>
	</div>
	<div class="forwp-social-ga__canvas">
		<div class="forwp-social-ga__chart" tabindex="0"></div>
		<div class="forwp-social-an__tip" hidden></div>
	</div>
</div>
<div class="forwp-social-an__top" hidden></div>
