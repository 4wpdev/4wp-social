<?php
/**
 * Accounts tab: Hashnode (Personal Access Token and blog, no developer app).
 *
 * @package ForWP\Social
 *
 * @var string $notice
 * @var string $error
 * @var string $notice_platform
 */

use ForWP\Social\Admin\Admin_Menu;
use ForWP\Social\Auth\Credentials_Store;
use ForWP\Social\Auth\Hashnode_Account;
use ForWP\Social\Auth\OAuth_Controller;
use ForWP\Social\Modules\Posting\Platform_Registry;

defined( 'ABSPATH' ) || exit;

$forwp_social_hashnode       = Hashnode_Account::details();
$forwp_social_hashnode_on    = Hashnode_Account::is_connected();
$forwp_social_hashnode_saved = '' !== Credentials_Store::get( Hashnode_Account::SLUG )['client_secret'];
$forwp_social_hashnode_row   = Platform_Registry::get( Hashnode_Account::SLUG );
$forwp_social_hashnode_cur   = $forwp_social_hashnode_on ? 3 : 1;
$forwp_social_hashnode_state = static function ( int $step ) use ( $forwp_social_hashnode_cur ): string {
	if ( $step < $forwp_social_hashnode_cur ) {
		return 'is-done';
	}
	return $step === $forwp_social_hashnode_cur ? 'is-current' : '';
};
?>
<details class="forwp-social-platform forwp-social-account-item" name="forwp-social-accounts" id="forwp-social-hashnode-com" <?php echo Hashnode_Account::SLUG === $notice_platform ? 'open' : ''; ?>>
	<summary class="forwp-social-platform__row">
		<span class="dashicons dashicons-edit" aria-hidden="true"></span>
		<span class="forwp-social-platform__name">
			<strong>Hashnode</strong>
			<?php if ( $forwp_social_hashnode_on ) : ?>
				<span class="forwp-social-muted"><?php echo esc_html( $forwp_social_hashnode['account'] ); ?></span>
			<?php endif; ?>
		</span>
		<?php if ( $forwp_social_hashnode_on ) : ?>
			<span class="forwp-social-badge forwp-social-badge--on"><?php esc_html_e( 'Connected', '4wp-social' ); ?></span>
		<?php else : ?>
			<span class="forwp-social-badge"><?php esc_html_e( 'Not set up', '4wp-social' ); ?></span>
		<?php endif; ?>
		<span class="forwp-social-account-item__chevron dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
	</summary>
	<div class="forwp-social-account-item__body">

	<?php if ( ! $forwp_social_hashnode_on ) : ?>
	<?php /* Step 1 — create a token. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_hashnode_state( 1 ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 1 < $forwp_social_hashnode_cur ? '&#10003;' : '1'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Create an access token', '4wp-social' ); ?></h4>
			<p class="forwp-social-muted"><?php esc_html_e( 'Hashnode needs no developer app. In the brand account open Account Settings → Developer, create a Personal Access Token and copy it.', '4wp-social' ); ?></p>
			<a class="button" href="https://hashnode.com/settings/developer" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'Hashnode tokens', '4wp-social' ); ?> <span class="dashicons dashicons-external" style="vertical-align:text-bottom;font-size:16px" aria-hidden="true"></span>
			</a>
		</div>
	</div>

	<?php endif; ?>

	<?php /* Step 2 — connect. */ ?>
	<div class="forwp-social-step <?php echo esc_attr( $forwp_social_hashnode_state( 2 ) ); ?>" id="<?php echo esc_attr( OAuth_Controller::connect_anchor( Hashnode_Account::SLUG ) ); ?>">
		<div class="forwp-social-step__num"><?php echo 2 < $forwp_social_hashnode_cur ? '&#10003;' : '2'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Connect the account', '4wp-social' ); ?></h4>

			<?php if ( Hashnode_Account::SLUG === $notice_platform ) : ?>
				<?php if ( '' !== $error ) : ?>
					<div class="forwp-social-callout forwp-social-callout--error" role="alert"><p><strong><?php esc_html_e( 'Connection failed:', '4wp-social' ); ?></strong> <?php echo esc_html( $error ); ?></p></div>
				<?php elseif ( isset( Admin_Menu::notices()[ $notice ] ) ) : ?>
					<div class="forwp-social-callout forwp-social-callout--ok" role="status"><p>&#10003; <?php echo esc_html( Admin_Menu::notices()[ $notice ] ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $forwp_social_hashnode_on ) : ?>
				<div class="forwp-social-callout forwp-social-callout--ok">
					<div class="forwp-social-account">
						<dl>
							<dt><?php esc_html_e( 'Account', '4wp-social' ); ?></dt>
							<dd><strong><?php echo esc_html( '' !== $forwp_social_hashnode['account'] ? $forwp_social_hashnode['account'] : __( 'connected (name not available)', '4wp-social' ) ); ?></strong></dd>
							<?php if ( '' !== $forwp_social_hashnode['connected_at'] ) : ?>
								<dt><?php esc_html_e( 'Connected', '4wp-social' ); ?></dt>
								<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $forwp_social_hashnode['connected_at'] ) ) ); ?></dd>
							<?php endif; ?>
						</dl>
					</div>
				</div>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( Hashnode_Account::BLOG_ACTION ); ?>" />
					<?php wp_nonce_field( Hashnode_Account::BLOG_ACTION ); ?>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-hashnode-blog"><?php esc_html_e( 'Blog to post to', '4wp-social' ); ?></label>
						<select id="forwp-social-hashnode-blog" name="publication_id">
							<?php foreach ( $forwp_social_hashnode['publications'] as $forwp_social_hashnode_blog ) : ?>
								<option value="<?php echo esc_attr( $forwp_social_hashnode_blog['id'] ); ?>" <?php selected( $forwp_social_hashnode['publication_id'], $forwp_social_hashnode_blog['id'] ); ?>><?php echo esc_html( trim( $forwp_social_hashnode_blog['title'] . ' — ' . $forwp_social_hashnode_blog['url'], ' —' ) ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
					<?php submit_button( __( 'Save blog', '4wp-social' ), 'secondary', 'submit', false ); ?>
				</form>
				<?php if ( $forwp_social_hashnode_row && Hashnode_Account::SLUG !== ( $forwp_social_hashnode_row['connector'] ?? '' ) ) : ?>
					<p class="forwp-social-field__help">
						<?php esc_html_e( 'Hashnode is still a manual platform in your list. Choose the Hashnode connector there to publish through the API.', '4wp-social' ); ?>
						<a href="<?php echo esc_url( Admin_Menu::tab_url( 'platforms' ) ); ?>"><?php esc_html_e( 'Open Platforms', '4wp-social' ); ?></a>
					</p>
				<?php endif; ?>
				<div class="forwp-social-actions">
					<a class="button" href="<?php echo esc_url( Hashnode_Account::action_url( Hashnode_Account::TEST_ACTION ) ); ?>"><?php esc_html_e( 'Test connection', '4wp-social' ); ?></a>
					<a class="button-link-delete" href="<?php echo esc_url( Hashnode_Account::action_url( Hashnode_Account::DISCONNECT_ACTION ) ); ?>"><?php esc_html_e( 'Disconnect', '4wp-social' ); ?></a>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( Hashnode_Account::CONNECT_ACTION ); ?>" />
					<?php wp_nonce_field( Hashnode_Account::CONNECT_ACTION ); ?>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-hashnode-token"><?php esc_html_e( 'Personal Access Token', '4wp-social' ); ?></label>
						<input type="password" id="forwp-social-hashnode-token" name="token" value="" autocomplete="new-password" placeholder="<?php echo $forwp_social_hashnode_saved ? esc_attr__( '•••••••• saved', '4wp-social' ) : ''; ?>" />
					</div>
					<?php submit_button( __( 'Connect Hashnode account', '4wp-social' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="forwp-social-field__help"><?php esc_html_e( 'The token is checked with Hashnode before it is saved, and stored encrypted.', '4wp-social' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	</div>
</details>
