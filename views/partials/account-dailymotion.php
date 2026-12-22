<?php
/**
 * Accounts tab: Dailymotion (private API key and secret).
 *
 * @package ForWP\Social
 *
 * @var string $notice
 * @var string $error
 * @var string $notice_platform
 */

use ForWP\Social\Admin\Admin_Menu;
use ForWP\Social\Auth\Dailymotion_Account;
use ForWP\Social\Auth\OAuth_Controller;
use ForWP\Social\Modules\Posting\Platform_Registry;

defined( 'ABSPATH' ) || exit;

$forwp_social_dailymotion       = Dailymotion_Account::details();
$forwp_social_dailymotion_on    = Dailymotion_Account::is_connected();
$forwp_social_dailymotion_row   = Platform_Registry::get( Dailymotion_Account::SLUG );
$forwp_social_dailymotion_cur   = $forwp_social_dailymotion_on ? 3 : 1;
$forwp_social_dailymotion_state = static function ( int $step ) use ( $forwp_social_dailymotion_cur ): string {
	if ( $step < $forwp_social_dailymotion_cur ) {
		return 'is-done';
	}
	return $step === $forwp_social_dailymotion_cur ? 'is-current' : '';
};
?>
<details class="forwp-social-platform forwp-social-account-item" name="forwp-social-accounts" id="forwp-social-dailymotion-com" <?php echo Dailymotion_Account::SLUG === $notice_platform ? 'open' : ''; ?>>
	<summary class="forwp-social-platform__row">
		<span class="dashicons dashicons-video-alt3" aria-hidden="true"></span>
		<span class="forwp-social-platform__name">
			<strong>Dailymotion</strong>
			<?php if ( $forwp_social_dailymotion_on ) : ?>
				<span class="forwp-social-muted"><?php echo esc_html( $forwp_social_dailymotion['account'] ); ?></span>
			<?php endif; ?>
		</span>
		<?php if ( $forwp_social_dailymotion_on ) : ?>
			<span class="forwp-social-badge forwp-social-badge--on"><?php esc_html_e( 'Connected', '4wp-social' ); ?></span>
		<?php else : ?>
			<span class="forwp-social-badge"><?php esc_html_e( 'Not set up', '4wp-social' ); ?></span>
		<?php endif; ?>
		<span class="forwp-social-account-item__chevron dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
	</summary>
	<div class="forwp-social-account-item__body">

	<?php if ( ! $forwp_social_dailymotion_on ) : ?>
		<?php /* Step 1 — create a key. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_dailymotion_state( 1 ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 1 < $forwp_social_dailymotion_cur ? '&#10003;' : '1'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Create a private API key', '4wp-social' ); ?></h4>
			<p class="forwp-social-muted"><?php esc_html_e( 'In Dailymotion Studio open Settings → Account → API keys → Create API key and choose Private API key. Allow access to the account (read) and full video management, click Create and copy the key and the secret: the secret is shown only once.', '4wp-social' ); ?></p>
			<a class="button" href="https://www.dailymotion.com/partner/" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Open Dailymotion Studio', '4wp-social' ); ?> <span class="dashicons dashicons-external" style="vertical-align:text-bottom;font-size:16px" aria-hidden="true"></span>
			</a>
		</div>
	</div>

	<?php endif; ?>

	<?php /* Step 2 — connect. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_dailymotion_state( 2 ) ); ?>" id="<?php echo esc_attr( OAuth_Controller::connect_anchor( Dailymotion_Account::SLUG ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 2 < $forwp_social_dailymotion_cur ? '&#10003;' : '2'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Connect the channel', '4wp-social' ); ?></h4>

			<?php if ( Dailymotion_Account::SLUG === $notice_platform ) : ?>
				<?php if ( '' !== $error ) : ?>
					<div class="forwp-social-callout forwp-social-callout--error" role="alert"><p><strong><?php esc_html_e( 'Connection failed:', '4wp-social' ); ?></strong> <?php echo esc_html( $error ); ?></p></div>
				<?php elseif ( isset( Admin_Menu::notices()[ $notice ] ) ) : ?>
					<div class="forwp-social-callout forwp-social-callout--ok" role="status"><p>&#10003; <?php echo esc_html( Admin_Menu::notices()[ $notice ] ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $forwp_social_dailymotion_on ) : ?>
				<div class="forwp-social-callout forwp-social-callout--ok">
					<div class="forwp-social-account">
						<dl>
							<dt><?php esc_html_e( 'Channel', '4wp-social' ); ?></dt>
							<dd><strong><?php echo esc_html( '' !== $forwp_social_dailymotion['account'] ? $forwp_social_dailymotion['account'] : __( 'connected (name not available)', '4wp-social' ) ); ?></strong></dd>
							<?php if ( '' !== $forwp_social_dailymotion['connected_at'] ) : ?>
								<dt><?php esc_html_e( 'Connected', '4wp-social' ); ?></dt>
								<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $forwp_social_dailymotion['connected_at'] ) ) ); ?></dd>
							<?php endif; ?>
						</dl>
					</div>
				</div>
				<?php if ( $forwp_social_dailymotion_row && Dailymotion_Account::SLUG !== ( $forwp_social_dailymotion_row['connector'] ?? '' ) ) : ?>
					<p class="forwp-social-field__help">
						<?php esc_html_e( 'Dailymotion is still a manual platform in your list. Choose the Dailymotion connector there to publish through the API.', '4wp-social' ); ?>
						<a href="<?php echo esc_url( Admin_Menu::tab_url( 'platforms' ) ); ?>"><?php esc_html_e( 'Open Platforms', '4wp-social' ); ?></a>
					</p>
				<?php endif; ?>
				<div class="forwp-social-actions">
					<a class="button" href="<?php echo esc_url( Dailymotion_Account::action_url( Dailymotion_Account::TEST_ACTION ) ); ?>"><?php esc_html_e( 'Test connection', '4wp-social' ); ?></a>
					<a class="button-link-delete" href="<?php echo esc_url( Dailymotion_Account::action_url( Dailymotion_Account::DISCONNECT_ACTION ) ); ?>"><?php esc_html_e( 'Disconnect', '4wp-social' ); ?></a>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( Dailymotion_Account::CONNECT_ACTION ); ?>" />
					<?php wp_nonce_field( Dailymotion_Account::CONNECT_ACTION ); ?>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-dailymotion-key"><?php esc_html_e( 'API key', '4wp-social' ); ?></label>
						<input type="text" id="forwp-social-dailymotion-key" name="api_key" value="" autocomplete="off" required />
					</div>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-dailymotion-secret"><?php esc_html_e( 'API secret', '4wp-social' ); ?></label>
						<input type="password" id="forwp-social-dailymotion-secret" name="api_secret" value="" autocomplete="new-password" required />
					</div>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-dailymotion-channel"><?php esc_html_e( 'Channel name (only if the key has several channels)', '4wp-social' ); ?></label>
						<input type="text" id="forwp-social-dailymotion-channel" name="channel" value="" autocomplete="off" />
					</div>
					<?php submit_button( __( 'Connect Dailymotion channel', '4wp-social' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="forwp-social-field__help"><?php esc_html_e( 'The key is checked with Dailymotion before it is saved, and stored encrypted.', '4wp-social' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	</div>
</details>
