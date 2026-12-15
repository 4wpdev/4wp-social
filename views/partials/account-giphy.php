<?php
/**
 * Accounts tab: GIPHY (API key from developers.giphy.com, optional channel username).
 *
 * @package ForWP\Social
 *
 * @var string $notice
 * @var string $error
 * @var string $notice_platform
 */

use ForWP\Social\Admin\Admin_Menu;
use ForWP\Social\Auth\Credentials_Store;
use ForWP\Social\Auth\Giphy_Account;
use ForWP\Social\Auth\OAuth_Controller;

defined( 'ABSPATH' ) || exit;

$forwp_social_giphy       = Giphy_Account::details();
$forwp_social_giphy_on    = Giphy_Account::is_connected();
$forwp_social_giphy_saved = '' !== Credentials_Store::get( Giphy_Account::SLUG )['client_secret'];
$forwp_social_giphy_cur   = $forwp_social_giphy_on ? 3 : 1;
$forwp_social_giphy_state = static function ( int $step ) use ( $forwp_social_giphy_cur ): string {
	if ( $step < $forwp_social_giphy_cur ) {
		return 'is-done';
	}
	return $step === $forwp_social_giphy_cur ? 'is-current' : '';
};
?>
<details class="forwp-social-platform forwp-social-account-item" name="forwp-social-accounts" id="forwp-social-giphy-com" <?php echo Giphy_Account::SLUG === $notice_platform ? 'open' : ''; ?>>
	<summary class="forwp-social-platform__row">
		<span class="dashicons dashicons-format-image" aria-hidden="true"></span>
		<span class="forwp-social-platform__name">
			<strong>GIPHY</strong>
			<?php if ( $forwp_social_giphy_on && '' !== $forwp_social_giphy['username'] ) : ?>
				<span class="forwp-social-muted"><?php echo esc_html( $forwp_social_giphy['username'] ); ?></span>
			<?php endif; ?>
		</span>
		<?php if ( $forwp_social_giphy_on ) : ?>
			<span class="forwp-social-badge forwp-social-badge--on"><?php esc_html_e( 'Connected', '4wp-social' ); ?></span>
		<?php else : ?>
			<span class="forwp-social-badge"><?php esc_html_e( 'Not set up', '4wp-social' ); ?></span>
		<?php endif; ?>
		<span class="forwp-social-account-item__chevron dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
	</summary>
	<div class="forwp-social-account-item__body">

	<?php if ( ! $forwp_social_giphy_on ) : ?>
		<?php /* Step 1 — create an API key. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_giphy_state( 1 ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 1 < $forwp_social_giphy_cur ? '&#10003;' : '1'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Create an API key', '4wp-social' ); ?></h4>
			<p class="forwp-social-muted"><?php esc_html_e( 'In GIPHY Developers choose Create an API Key → API (not SDK), platform Web. A beta key uploads up to 10 GIFs a day and cannot name a channel; apply for a production key in the dashboard to lift both limits.', '4wp-social' ); ?></p>
			<a class="button" href="https://developers.giphy.com/dashboard/" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'GIPHY Developers', '4wp-social' ); ?> <span class="dashicons dashicons-external" style="vertical-align:text-bottom;font-size:16px" aria-hidden="true"></span>
			</a>
		</div>
	</div>
	<?php endif; ?>

	<?php /* Step 2 — connect. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_giphy_state( 2 ) ); ?>" id="<?php echo esc_attr( OAuth_Controller::connect_anchor( Giphy_Account::SLUG ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 2 < $forwp_social_giphy_cur ? '&#10003;' : '2'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Connect the key', '4wp-social' ); ?></h4>

			<?php if ( Giphy_Account::SLUG === $notice_platform ) : ?>
				<?php if ( '' !== $error ) : ?>
					<div class="forwp-social-callout forwp-social-callout--error" role="alert"><p><strong><?php esc_html_e( 'Connection failed:', '4wp-social' ); ?></strong> <?php echo esc_html( $error ); ?></p></div>
				<?php elseif ( isset( Admin_Menu::notices()[ $notice ] ) ) : ?>
					<div class="forwp-social-callout forwp-social-callout--ok" role="status"><p>&#10003; <?php echo esc_html( Admin_Menu::notices()[ $notice ] ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $forwp_social_giphy_on ) : ?>
				<div class="forwp-social-callout forwp-social-callout--ok">
					<div class="forwp-social-account">
						<dl>
							<dt><?php esc_html_e( 'Channel', '4wp-social' ); ?></dt>
							<dd><strong><?php echo esc_html( '' !== $forwp_social_giphy['username'] ? $forwp_social_giphy['username'] : __( 'none (beta key)', '4wp-social' ) ); ?></strong></dd>
							<?php if ( '' !== $forwp_social_giphy['connected_at'] ) : ?>
								<dt><?php esc_html_e( 'Connected', '4wp-social' ); ?></dt>
								<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $forwp_social_giphy['connected_at'] ) ) ); ?></dd>
							<?php endif; ?>
						</dl>
					</div>
				</div>
				<div class="forwp-social-actions">
					<a class="button" href="<?php echo esc_url( Giphy_Account::action_url( Giphy_Account::TEST_ACTION ) ); ?>"><?php esc_html_e( 'Test connection', '4wp-social' ); ?></a>
					<a class="button-link-delete" href="<?php echo esc_url( Giphy_Account::action_url( Giphy_Account::DISCONNECT_ACTION ) ); ?>"><?php esc_html_e( 'Disconnect', '4wp-social' ); ?></a>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( Giphy_Account::CONNECT_ACTION ); ?>" />
					<?php wp_nonce_field( Giphy_Account::CONNECT_ACTION ); ?>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-giphy-key"><?php esc_html_e( 'API key', '4wp-social' ); ?></label>
						<input type="password" id="forwp-social-giphy-key" name="api_key" value="" autocomplete="new-password" placeholder="<?php echo $forwp_social_giphy_saved ? esc_attr__( '•••••••• saved', '4wp-social' ) : ''; ?>" />
					</div>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-giphy-user"><?php esc_html_e( 'Channel username (production key only)', '4wp-social' ); ?></label>
						<input type="text" id="forwp-social-giphy-user" name="username" value="<?php echo esc_attr( $forwp_social_giphy['username'] ); ?>" />
					</div>
					<?php submit_button( __( 'Connect GIPHY', '4wp-social' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="forwp-social-field__help"><?php esc_html_e( 'The key is checked with GIPHY before it is saved, and stored encrypted.', '4wp-social' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	</div>
</details>
