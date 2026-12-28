<?php
/**
 * Accounts tab: GitHub Pages (repository and its own access token, no developer app).
 *
 * @package ForWP\Social
 *
 * @var string $notice
 * @var string $error
 * @var string $notice_platform
 */

use ForWP\Social\Admin\Admin_Menu;
use ForWP\Social\Auth\Credentials_Store;
use ForWP\Social\Auth\GitHub_Pages_Account;
use ForWP\Social\Auth\OAuth_Controller;
use ForWP\Social\Modules\Posting\Platform_Registry;

defined( 'ABSPATH' ) || exit;

$forwp_social_ghp       = GitHub_Pages_Account::details();
$forwp_social_ghp_on    = GitHub_Pages_Account::is_connected();
$forwp_social_ghp_saved = '' !== Credentials_Store::get( GitHub_Pages_Account::SLUG )['client_secret'];
$forwp_social_ghp_row   = Platform_Registry::get( GitHub_Pages_Account::SLUG );
?>
<details class="forwp-social-platform forwp-social-account-item" name="forwp-social-accounts" id="forwp-social-github-io" <?php echo GitHub_Pages_Account::SLUG === $notice_platform ? 'open' : ''; ?>>
	<summary class="forwp-social-platform__row">
		<span class="dashicons dashicons-edit" aria-hidden="true"></span>
		<span class="forwp-social-platform__name">
			<strong>GitHub Pages</strong>
			<?php if ( $forwp_social_ghp_on ) : ?>
				<span class="forwp-social-muted"><?php echo esc_html( $forwp_social_ghp['repo'] ); ?></span>
			<?php endif; ?>
		</span>
		<?php if ( $forwp_social_ghp_on ) : ?>
			<span class="forwp-social-badge forwp-social-badge--on"><?php esc_html_e( 'Connected', '4wp-social' ); ?></span>
		<?php else : ?>
			<span class="forwp-social-badge"><?php esc_html_e( 'Not set up', '4wp-social' ); ?></span>
		<?php endif; ?>
		<span class="forwp-social-account-item__chevron dashicons dashicons-arrow-down-alt2" aria-hidden="true"></span>
	</summary>
	<div class="forwp-social-account-item__body">

	<?php if ( ! $forwp_social_ghp_on ) : ?>
		<?php /* Step 1 — create a token. */ ?>
	<div class="forwp-social-step is-current">
		<div class="forwp-social-step__num">1</div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Create an access token', '4wp-social' ); ?></h4>
			<p class="forwp-social-muted"><?php esc_html_e( 'Create a fine-grained token. Resource owner: the owner of the repository. Repository access: only this repository. Permissions: Contents: Read and write, Pages: Read-only.', '4wp-social' ); ?></p>
			<a class="button" href="https://github.com/settings/personal-access-tokens/new" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'GitHub tokens', '4wp-social' ); ?> <span class="dashicons dashicons-external" style="vertical-align:text-bottom;font-size:16px" aria-hidden="true"></span>
			</a>
		</div>
	</div>
	<?php endif; ?>

	<?php /* Step 2 — connect. */ ?>
	<div class="forwp-social-step <?php echo $forwp_social_ghp_on ? 'is-done' : ''; ?>" id="<?php echo esc_attr( OAuth_Controller::connect_anchor( GitHub_Pages_Account::SLUG ) ); ?>">
		<div class="forwp-social-step__num"><?php echo $forwp_social_ghp_on ? '&#10003;' : '2'; ?></div>
		<div class="forwp-social-step__body">
			<h4 class="forwp-social-step__title"><?php esc_html_e( 'Connect the site', '4wp-social' ); ?></h4>

			<?php if ( GitHub_Pages_Account::SLUG === $notice_platform ) : ?>
				<?php if ( '' !== $error ) : ?>
					<div class="forwp-social-callout forwp-social-callout--error" role="alert"><p><strong><?php esc_html_e( 'Connection failed:', '4wp-social' ); ?></strong> <?php echo esc_html( $error ); ?></p></div>
				<?php elseif ( isset( Admin_Menu::notices()[ $notice ] ) ) : ?>
					<div class="forwp-social-callout forwp-social-callout--ok" role="status"><p>&#10003; <?php echo esc_html( Admin_Menu::notices()[ $notice ] ); ?></p></div>
				<?php endif; ?>
			<?php endif; ?>

			<?php if ( $forwp_social_ghp_on ) : ?>
				<div class="forwp-social-callout forwp-social-callout--ok">
					<div class="forwp-social-account">
						<dl>
							<dt><?php esc_html_e( 'Repository', '4wp-social' ); ?></dt>
							<dd><strong><?php echo esc_html( $forwp_social_ghp['repo'] . ' (' . $forwp_social_ghp['branch'] . ')' ); ?></strong></dd>
							<dt><?php esc_html_e( 'Site', '4wp-social' ); ?></dt>
							<dd><a href="<?php echo esc_url( $forwp_social_ghp['url'] ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $forwp_social_ghp['url'] ); ?></a></dd>
							<?php if ( '' !== $forwp_social_ghp['connected_at'] ) : ?>
								<dt><?php esc_html_e( 'Connected', '4wp-social' ); ?></dt>
								<dd><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) strtotime( $forwp_social_ghp['connected_at'] ) ) ); ?></dd>
							<?php endif; ?>
						</dl>
					</div>
				</div>
				<?php if ( $forwp_social_ghp_row && GitHub_Pages_Account::SLUG !== ( $forwp_social_ghp_row['connector'] ?? '' ) ) : ?>
					<p class="forwp-social-field__help">
						<?php esc_html_e( 'GitHub Pages is still a manual platform in your list. Choose the GitHub Pages connector there to publish through the API.', '4wp-social' ); ?>
						<a href="<?php echo esc_url( Admin_Menu::tab_url( 'platforms' ) ); ?>"><?php esc_html_e( 'Open Platforms', '4wp-social' ); ?></a>
					</p>
				<?php endif; ?>
				<div class="forwp-social-actions">
					<a class="button" href="<?php echo esc_url( GitHub_Pages_Account::action_url( GitHub_Pages_Account::TEST_ACTION ) ); ?>"><?php esc_html_e( 'Test connection', '4wp-social' ); ?></a>
					<a class="button-link-delete" href="<?php echo esc_url( GitHub_Pages_Account::action_url( GitHub_Pages_Account::DISCONNECT_ACTION ) ); ?>"><?php esc_html_e( 'Disconnect', '4wp-social' ); ?></a>
				</div>
			<?php else : ?>
				<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
					<input type="hidden" name="action" value="<?php echo esc_attr( GitHub_Pages_Account::CONNECT_ACTION ); ?>" />
					<?php wp_nonce_field( GitHub_Pages_Account::CONNECT_ACTION ); ?>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-ghp-repo"><?php esc_html_e( 'Repository', '4wp-social' ); ?></label>
						<input type="text" id="forwp-social-ghp-repo" name="repo" value="<?php echo esc_attr( $forwp_social_ghp['repo'] ); ?>" placeholder="owner/owner.github.io" required />
					</div>
					<div class="forwp-social-field">
						<label class="forwp-social-field__label" for="forwp-social-ghp-token"><?php esc_html_e( 'Access token', '4wp-social' ); ?></label>
						<input type="password" id="forwp-social-ghp-token" name="token" value="" autocomplete="new-password" placeholder="<?php echo $forwp_social_ghp_saved ? esc_attr__( '•••••••• saved', '4wp-social' ) : ''; ?>" />
					</div>
					<?php submit_button( __( 'Connect GitHub Pages', '4wp-social' ), 'primary', 'submit', false ); ?>
				</form>
				<p class="forwp-social-field__help"><?php esc_html_e( 'GitHub Pages must be switched on in the repository. The token is checked before it is saved, and stored encrypted.', '4wp-social' ); ?></p>
			<?php endif; ?>
		</div>
	</div>
	</div>
</details>
