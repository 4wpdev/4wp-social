<?php
/**
 * Side lists with bars: name, value, share. Shared by the Google Analytics and YouTube panels.
 *
 * @package ForWP\Social
 *
 * @var array<int, array{title: string, total: float, rows: array<int, array{name: string, value: float}>}> $forwp_social_bars Lists.
 */

defined( 'ABSPATH' ) || exit;

foreach ( $forwp_social_bars as $forwp_social_bar ) :
	?>
	<div class="forwp-social-ga__head"><h3><?php echo esc_html( $forwp_social_bar['title'] ); ?></h3></div>
	<?php if ( ! $forwp_social_bar['rows'] ) : ?>
		<p class="forwp-social-muted"><?php esc_html_e( 'No data for this period.', '4wp-social' ); ?></p>
	<?php else : ?>
		<ul class="forwp-social-ga__list">
			<?php foreach ( $forwp_social_bar['rows'] as $forwp_social_row ) : ?>
				<?php $forwp_social_share = min( 100, 100 * (float) $forwp_social_row['value'] / max( 1.0, $forwp_social_bar['total'] ) ); ?>
				<li>
					<span title="<?php echo esc_attr( $forwp_social_row['name'] ); ?>"><?php echo esc_html( $forwp_social_row['name'] ); ?></span>
					<strong><?php echo esc_html( number_format_i18n( (float) $forwp_social_row['value'] ) ); ?></strong>
					<em><?php echo esc_html( number_format_i18n( $forwp_social_share, 1 ) . '%' ); ?></em>
					<i aria-hidden="true"><b style="width:<?php echo esc_attr( (string) round( $forwp_social_share, 1 ) ); ?>%"></b></i>
				</li>
			<?php endforeach; ?>
		</ul>
	<?php endif; ?>
<?php endforeach; ?>
