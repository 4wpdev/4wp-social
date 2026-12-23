<?php
/**
 * Accounts tab: DEV.to (personal API key, no developer app).
 *
 * @package ForWP\Social
 *
 * @var string $notice
 * @var string $error
 * @var string $notice_platform
 */

use ForWP\Social\Admin\Admin_Menu;
use ForWP\Social\Auth\Credentials_Store;
use ForWP\Social\Auth\DevTo_Account;
use ForWP\Social\Auth\OAuth_Controller;

defined( 'ABSPATH' ) || exit;

$forwp_social_devto       = DevTo_Account::details();
$forwp_social_devto_on    = DevTo_Account::is_connected();
$forwp_social_devto_saved = '' !== Credentials_Store::get( DevTo_Account::SLUG )['client_secret'];
$forwp_social_devto_cur   = $forwp_social_devto_on ? 3 : 1;
$forwp_social_devto_state = static function ( int $step ) use ( $forwp_social_devto_cur ): string {
	if ( $step < $forwp_social_devto_cur ) {
		return 'is-done';
	}
	return $step === $forwp_social_devto_cur ? 'is-current' : '';
};
?>
<details class="forwp-social-platform forwp-social-account-item" name="forwp-social-accounts" id="forwp-social-dev-to" <?php echo DevTo_Account::SLUG === $notice_platform ? 'open' : ''; ?>>
	<summary class="forwp-social-platform__row">
		<span class="dashicons dashicons-edit" aria-hidden="true"></span>
		<span class="forwp-social-platform__name">
			<strong>DEV.to</strong>
			<?php if ( $forwp_social_devto_on ) : ?>
				<span class="forwp-social-muted"><?php echo esc_html( $forwp_social_devto['account'] ); ?></span>
			<?php endif; ?>
		</span>
		<?php if ( $forwp_social_devto_on ) : ?>
			<span class="forwp-social-badge forwp-social-badge--on"><?php esc_html_e( 'Connected', '4wp-social' ); ?></span>
		<?php else : ?>
			<span class="forwp-social-badge"><?php esc_html_e( 'Not set up', '4wp-social' ); ?></span>
		<?php endif; ?>
		<span class="forwp-social-account-item__chevron dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
	</summary>
	<div class="forwp-social-account-item__body">

	<?php if ( ! $forwp_social_devto_on ) : ?>
	<?php /* Step 1 — create an API key. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_devto_state( 1 ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 1 < $forwp_social_devto_cur ? '&#10003;' : '1'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Create an API key', '4wp-social' ); ?></h4>
			<p class="forwp-social-muted"><?php esc_html_e( 'DEV.to needs no developer app. In the brand account open Settings → Extensions, generate an API key named "4WP Social" and copy it.', '4wp-social' ); ?></p>
			<a class="button" href="https://dev.to/settings/extensions" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'DEV.to API keys', '4wp-social' ); ?> <span class="dashicons dashicons-external" style="vertical-align:text-bottom;font-size:16px" aria-hidden="true"></span>
			</a>
		</div>
	</div>

	<?php endif; ?>

	<?php /* Step 2 — connect. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_devto_state( 2 ) ); ?>" id="<?php echo esc_attr( OAuth_Controller::connect_anchor( DevTo_Account::SLUG ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 2 < $forwp_social_devto_cur ? '&#10003;' : '2'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Connect the account', '4wp-social' ); ?></h4>

			<?php if ( DevTo_Account::SLUG === $notice_platform ) : ?>
				<?php if ( '' !== $error ) : ?>
					<div class="forwp-social-callout forwp-social-callout--error" role="alert"><p><strong><?php esc_html_e( 'Connection failed:', '4wp-social' ); ?></strong> <?php echo esc_html( $error ); ?></p></div>
				<?php elseif ( isset( Admin_Menu::notices()[ $notice ] ) ) : ?>
					<div class="forwp-social-callout forwp-social-callout--ok" role="status"><p>&#10003; <?php echo esc_html( Admin_Menu::notices()[ $notice ] ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $forwp_social_devto_on ) : ?>
				<div class="forwp-social-callout forwp-social-callout--ok">
					<div class="forwp-social-account">
						<dl>
							<dt><?php esc_html_e( 'Account', '4wp-social' ); ?></dt>
							<dd><strong><?php echo esc_html( '' !== $forwp_social_devto['account'] ? $forwp_social_devto['account'] : __( 'connected (name not available)', '4wp-social' ) ); ?></strong></dd>
							<?php if ( '' !== $forwp_social_devto['connected_at'] ) : ?>
								<dt><?php esc_html_e( 'Connected', '4wp-social' ); ?></dt>
								<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $forwp_social_devto['connected_at'] ) ) ); ?></dd>
							<?php endif; ?>
						</dl>
					</div>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( DevTo_Account::ORGS_ACTION ); ?>" />
					<?php wp_nonce_field( DevTo_Account::ORGS_ACTION ); ?>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-devto-orgs"><?php esc_html_e( 'Organizations', '4wp-social' ); ?></label>
						<input type="text" id="forwp-social-devto-orgs" name="organizations" value="<?php echo esc_attr( implode( ', ', array_column( DevTo_Account::organizations(), 'username' ) ) ); ?>" placeholder="4wpdev" />
						<p class="forwp-social-field__help"><?php esc_html_e( 'Usernames from dev.to/{username}, separated by commas. You must be a member. Then choose the profile or an organization in the post box, or set "account" in meta.json. Without a choice articles go to the profile.', '4wp-social' ); ?></p>
					</div>
					<?php submit_button( __( 'Save organizations', '4wp-social' ), 'secondary', 'submit', false ); ?>
				</form>
				<div class="forwp-social-actions">
					<a class="button" href="<?php echo esc_url( DevTo_Account::action_url( DevTo_Account::TEST_ACTION ) ); ?>"><?php esc_html_e( 'Test connection', '4wp-social' ); ?></a>
					<a class="button-link-delete" href="<?php echo esc_url( DevTo_Account::action_url( DevTo_Account::DISCONNECT_ACTION ) ); ?>"><?php esc_html_e( 'Disconnect', '4wp-social' ); ?></a>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( DevTo_Account::CONNECT_ACTION ); ?>" />
					<?php wp_nonce_field( DevTo_Account::CONNECT_ACTION ); ?>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-devto-key"><?php esc_html_e( 'API key', '4wp-social' ); ?></label>
						<input type="password" id="forwp-social-devto-key" name="api_key" value="" autocomplete="new-password" placeholder="<?php echo $forwp_social_devto_saved ? esc_attr__( '•••••••• saved', '4wp-social' ) : ''; ?>" />
					</div>
					<?php submit_button( __( 'Connect DEV.to account', '4wp-social' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="forwp-social-field__help"><?php esc_html_e( 'The key is checked with DEV.to before it is saved, and stored encrypted.', '4wp-social' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	</div>
</details>
