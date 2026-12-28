<?php
/**
 * One platform of the Media and Articles editor boxes: checkbox, status, own date, link.
 *
 * @package ForWP\Social
 *
 * @var WP_Post                                                   $post
 * @var array<string, array{id: string, url: string, at: string}> $published
 * @var ForWP\Social\Modules\Posting\Job_Repository               $jobs
 * @var string                                                    $forwp_social_key
 * @var ForWP\Social\Contracts\Platform_Adapter_Interface         $forwp_social_adapter
 * @var string                                                    $forwp_social_again    Label of the repeat button, '' = no button.
 * @var string                                                    $forwp_social_blocked  Why the package cannot go there, '' = it can.
 */

use ForWP\Social\Auth\DevTo_Account;
use ForWP\Social\Modules\Posting\Job_Repository;
use ForWP\Social\Modules\Posting\Platform_Icons;
use ForWP\Social\Modules\Posting\Status_Column;
use ForWP\Social\Modules\Posting\Status_Index;
use ForWP\Social\Rest\Rest_Jobs;

defined( 'ABSPATH' ) || exit;

$forwp_social_job    = $jobs->latest( (int) $post->ID, $forwp_social_key );
$forwp_social_done   = $published[ $forwp_social_key ] ?? null;
$forwp_social_ready  = $forwp_social_adapter->is_ready();
$forwp_social_usable = $forwp_social_ready;
$forwp_social_status = $forwp_social_job ? (string) $forwp_social_job->status : '';
$forwp_social_active = in_array( $forwp_social_status, array( Job_Repository::QUEUED, Job_Repository::PROCESSING ), true );
$forwp_social_status = $forwp_social_done && ! $forwp_social_active ? Job_Repository::PUBLISHED : $forwp_social_status;
$forwp_social_queue  = Job_Repository::QUEUED === $forwp_social_status ? $forwp_social_job : null;
$forwp_social_label  = $forwp_social_adapter->get_label();
// Date in the field: the queued job, else the plan of this platform (meta.json "scheduled_for").
$forwp_social_plan = Status_Index::get( (int) $post->ID )[ $forwp_social_key ] ?? array();
$forwp_social_when = $forwp_social_queue ? Rest_Jobs::local_input( (string) $forwp_social_queue->run_at ) : '';
if ( '' === $forwp_social_when && Status_Index::PLANNED === ( $forwp_social_plan['status'] ?? '' ) && (int) strtotime( (string) ( $forwp_social_plan['run_at'] ?? '' ) ) > time() ) {
	$forwp_social_when = (string) wp_date( 'Y-m-d\TH:i', (int) strtotime( (string) $forwp_social_plan['run_at'] ) );
}
?>
<li class="forwp-social-row" data-platform="<?php echo esc_attr( $forwp_social_key ); ?>" data-usable="<?php echo $forwp_social_usable ? '1' : '0'; ?>" data-done="<?php echo $forwp_social_done ? '1' : '0'; ?>" data-blocked="<?php echo '' !== $forwp_social_blocked ? '1' : '0'; ?>">
	<label>
		<input type="checkbox" name="forwp_social_platforms[]" value="<?php echo esc_attr( $forwp_social_key ); ?>" <?php disabled( ! $forwp_social_usable || '' !== $forwp_social_blocked || $forwp_social_active || $forwp_social_done ); ?> />
		<?php echo Platform_Icons::render( $forwp_social_key ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped inside. ?>
		<span><?php echo esc_html( $forwp_social_label ); ?></span>
	</label>
	<span class="forwp-social-status" data-platform="<?php echo esc_attr( $forwp_social_key ); ?>" data-status="<?php echo esc_attr( $forwp_social_status ); ?>" title="<?php echo esc_attr( Job_Repository::FAILED === $forwp_social_status ? (string) $forwp_social_job->message : '' ); ?>">
		<?php if ( Job_Repository::PUBLISHED === $forwp_social_status && $forwp_social_done && '' !== $forwp_social_done['url'] ) : ?>
			<a href="<?php echo esc_url( $forwp_social_done['url'] ); ?>" target="_blank" rel="noopener"><?php esc_html_e( 'published', '4wp-social' ); ?></a>
		<?php elseif ( '' !== $forwp_social_status ) : ?>
			<?php echo esc_html( Status_Column::status_label( $forwp_social_status ) ); ?>
		<?php elseif ( ! $forwp_social_ready ) : ?>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=forwp-social-settings&tab=accounts' ) ); ?>"><?php esc_html_e( 'connect', '4wp-social' ); ?></a>
		<?php endif; ?>
	</span>
	<?php if ( $forwp_social_usable && '' !== $forwp_social_blocked ) : ?>
		<small class="forwp-social-note"<?php echo $forwp_social_done || $forwp_social_active ? ' hidden' : ''; ?>><?php echo esc_html( $forwp_social_blocked ); ?></small>
	<?php endif; ?>
	<?php if ( $forwp_social_usable ) : ?>
		<input type="datetime-local" class="forwp-social-when" data-platform="<?php echo esc_attr( $forwp_social_key ); ?>" data-job-id="<?php echo esc_attr( $forwp_social_queue ? (string) $forwp_social_queue->id : '' ); ?>" value="<?php echo esc_attr( $forwp_social_when ); ?>" title="<?php esc_attr_e( 'Publish date on this platform (empty: as soon as possible)', '4wp-social' ); ?>" aria-label="<?php /* translators: %s: platform name. */ echo esc_attr( sprintf( __( 'Publish date on %s', '4wp-social' ), $forwp_social_label ) ); ?>"<?php echo Job_Repository::PUBLISHED === $forwp_social_status || Job_Repository::PROCESSING === $forwp_social_status || ( '' !== $forwp_social_blocked && ! $forwp_social_active ) ? ' hidden' : ''; ?> />
		<?php if ( '' !== $forwp_social_again ) : ?>
			<button type="button" class="button-link forwp-social-again" aria-pressed="false"<?php echo Job_Repository::PUBLISHED === $forwp_social_status ? '' : ' hidden'; ?>><?php echo esc_html( $forwp_social_again ); ?></button>
		<?php endif; ?>
	<?php endif; ?>
	<?php
	$forwp_social_orgs = DevTo_Account::SLUG === $forwp_social_key && $forwp_social_usable && '' === $forwp_social_blocked ? DevTo_Account::organizations() : array();
	$forwp_social_want = DevTo_Account::SLUG === $forwp_social_key ? DevTo_Account::username( (string) ( $snapshot[ $forwp_social_key ]['entry']['account'] ?? '' ) ) : '';
	if ( $forwp_social_orgs ) :
		$forwp_social_own      = DevTo_Account::details()['account'];
		$forwp_social_accounts = array( DevTo_Account::username( $forwp_social_own ) => $forwp_social_own );
		foreach ( $forwp_social_orgs as $forwp_social_org ) {
			$forwp_social_accounts[ DevTo_Account::username( $forwp_social_org['username'] ) ] = $forwp_social_org['name'] . ' (' . $forwp_social_org['username'] . ')';
		}
		if ( '' !== $forwp_social_want && ! isset( $forwp_social_accounts[ $forwp_social_want ] ) ) {
			/* translators: %s: DEV.to username from meta.json. */
			$forwp_social_accounts[ $forwp_social_want ] = sprintf( __( '%s (not added in Accounts)', '4wp-social' ), $forwp_social_want );
		}
		?>
		<select data-field="devto_account" aria-label="<?php esc_attr_e( 'Publish on DEV.to as', '4wp-social' ); ?>" title="<?php esc_attr_e( 'Publish on DEV.to as', '4wp-social' ); ?>">
			<?php foreach ( $forwp_social_accounts as $forwp_social_value => $forwp_social_name ) : ?>
				<option value="<?php echo esc_attr( (string) $forwp_social_value ); ?>" <?php selected( $forwp_social_want, (string) $forwp_social_value ); ?>><?php echo esc_html( $forwp_social_name ); ?></option>
			<?php endforeach; ?>
		</select>
	<?php endif; ?>
	<?php if ( $forwp_social_done || $forwp_social_usable ) : ?>
		<div class="forwp-social-link" data-platform="<?php echo esc_attr( $forwp_social_key ); ?>">
			<?php if ( $forwp_social_done ) : ?>
				<?php
				// Bluesky ids are at:// URIs: the last segment (rkey) is enough to recognise the post.
				$forwp_social_rid = (string) $forwp_social_done['id'];
				$forwp_social_rid = 0 === strpos( $forwp_social_rid, 'at://' ) ? substr( $forwp_social_rid, (int) strrpos( $forwp_social_rid, '/' ) + 1 ) : $forwp_social_rid;
				?>
				<code title="<?php echo esc_attr( (string) $forwp_social_done['id'] ); ?>"><?php echo esc_html( $forwp_social_rid ); ?></code>
				<button type="button" class="button-link forwp-social-unlink"><?php esc_html_e( 'Unlink', '4wp-social' ); ?></button>
			<?php else : ?>
				<details>
					<?php /* translators: %s: platform name. */ ?>
					<summary><?php echo esc_html( sprintf( __( 'Already on %s?', '4wp-social' ), $forwp_social_label ) ); ?></summary>
					<?php if ( 'youtube.com' === $forwp_social_key ) : ?>
						<button type="button" class="button button-small forwp-social-find"><?php esc_html_e( 'Find by title', '4wp-social' ); ?></button>
						<div class="forwp-social-found"></div>
						<input type="text" class="widefat forwp-social-link-input" placeholder="<?php esc_attr_e( 'Video ID or link', '4wp-social' ); ?>" />
						<button type="button" class="button button-small forwp-social-link-save"><?php esc_html_e( 'Link', '4wp-social' ); ?></button>
					<?php else : ?>
						<input type="url" class="widefat forwp-social-link-url" placeholder="<?php esc_attr_e( 'Link to the published post', '4wp-social' ); ?>" />
						<button type="button" class="button button-small forwp-social-link-url-save"><?php esc_html_e( 'Link', '4wp-social' ); ?></button>
					<?php endif; ?>
				</details>
			<?php endif; ?>
			<div class="forwp-social-link-msg" aria-live="polite"></div>
		</div>
	<?php endif; ?>
</li>
