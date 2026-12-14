<?php
/**
 * Post editor box: text articles from the meta.json package.
 *
 * @package ForWP\Social
 *
 * @var WP_Post                                                           $post
 * @var array<string, array{id: string, url: string, at: string}>         $published
 * @var ForWP\Social\Modules\Posting\Job_Repository                       $jobs
 * @var array<string, mixed>                                              $snapshot
 * @var array<string, ForWP\Social\Contracts\Platform_Adapter_Interface>  $adapters
 * @var array<string, string>                                              $blocked Platform key => why the package cannot go there.
 */

use ForWP\Social\Modules\Posting\Package_Reader;

defined( 'ABSPATH' ) || exit;
?>
<div class="forwp-social-box" data-post-id="<?php echo esc_attr( (string) $post->ID ); ?>" data-source="package">
	<ul class="forwp-social-platforms">
		<?php
		foreach ( $adapters as $forwp_social_key => $forwp_social_adapter ) {
			$forwp_social_link = Package_Reader::is_link( $forwp_social_key, isset( $snapshot[ $forwp_social_key ] ) ? (array) ( $snapshot[ $forwp_social_key ]['entry'] ?? array() ) : null, (int) $post->ID );
			// A shared link cannot be updated.
			$forwp_social_again   = $forwp_social_link ? '' : __( 'Update the article', '4wp-social' );
			$forwp_social_blocked = $blocked[ $forwp_social_key ] ?? '';
			include FORWP_SOCIAL_PATH . 'views/partials/post-platform-row.php';
		}
		?>
	</ul>

	<p>
		<button type="button" class="button button-primary forwp-social-publish"><?php esc_html_e( 'Publish to selected', '4wp-social' ); ?></button>
	</p>
	<div class="forwp-social-result" aria-live="polite"></div>
</div>
