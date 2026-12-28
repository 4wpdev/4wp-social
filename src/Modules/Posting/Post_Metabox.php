<?php
/**
 * "4WP Social" box in the post editor: choose media and publish by button.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * Classic meta box (works in the block editor too). The button calls REST forwp-social/v1/jobs.
 */
final class Post_Metabox {

	private const NONCE = 'forwp_social_metabox';

	/**
	 * @return void
	 */
	public static function boot(): void {
		add_action( 'add_meta_boxes', array( self::class, 'register' ), 10, 2 );
		add_action( 'add_meta_boxes', array( self::class, 'register_articles' ), 10, 2 );
		add_action( 'add_meta_boxes', array( self::class, 'register_manual' ), 10, 2 );
		add_action( 'save_post', array( self::class, 'save' ) );
		add_action( 'admin_enqueue_scripts', array( self::class, 'enqueue' ) );
	}

	/**
	 * Post types with the box.
	 *
	 * @return array<int, string>
	 */
	public static function post_types(): array {
		/**
		 * Filter post types that get the 4WP Social box.
		 * Pages by default (hub pages carry a desktop video); the Video module adds its post type.
		 *
		 * @param array<int, string> $types Post types.
		 */
		$types = apply_filters( 'forwp_social_post_types', array( 'page' ) );

		return is_array( $types ) ? array_values( array_map( 'strval', $types ) ) : array();
	}

	/**
	 * Media box: the listed post types, plus any post type when the post has a meta.json package.
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post.
	 */
	public static function has_media_box( string $post_type, $post ): bool {
		if ( in_array( $post_type, self::post_types(), true ) ) {
			return true;
		}

		return $post instanceof WP_Post && ( new Package_Reader() )->is_package_post( (int) $post->ID );
	}

	/**
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post.
	 * @return void
	 */
	public static function register( $post_type = '', $post = null ): void {
		if ( ! current_user_can( 'publish_posts' ) || '' === (string) $post_type || ! self::has_media_box( (string) $post_type, $post ) ) {
			return;
		}

		add_meta_box( 'forwp-social', __( '4WP Social Media', '4wp-social' ), array( self::class, 'render' ), (string) $post_type, 'side' );
	}

	/**
	 * Text articles: any post type, only when the post has a meta.json package.
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post.
	 * @return void
	 */
	public static function register_articles( $post_type, $post ): void {
		if ( ! $post instanceof WP_Post || ! current_user_can( 'publish_posts' ) || ! ( new Package_Reader() )->is_package_post( (int) $post->ID ) ) {
			return;
		}
		if ( empty( self::adapters( true ) ) ) {
			return;
		}

		add_meta_box( 'forwp-social-articles', __( '4WP Social Articles', '4wp-social' ), array( self::class, 'render_articles' ), (string) $post_type, 'side' );
	}

	/**
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_articles( WP_Post $post ): void {
		$published = ( new Posting_Service() )->published_map( (int) $post->ID );
		$jobs      = new Job_Repository();
		$snapshot  = Package_Importer::snapshot( (int) $post->ID );
		$adapters  = self::adapters( true );
		$blocked   = self::blocked( (int) $post->ID, $adapters );

		include FORWP_SOCIAL_PATH . 'views/post-article-metabox.php';
	}

	/**
	 * Manual platforms of the post, from the local index.
	 *
	 * @param int $post_id Post id.
	 * @return array<string, array<string, string>>
	 */
	private static function manual_entries( int $post_id ): array {
		return array_filter(
			Status_Index::get( $post_id ),
			static fn( array $entry ): bool => Status_Index::MODE_MANUAL === ( $entry['mode'] ?? '' )
		);
	}

	/**
	 * Manual platforms: any post type, only when the post has some.
	 *
	 * @param string $post_type Post type.
	 * @param mixed  $post      Post.
	 * @return void
	 */
	public static function register_manual( $post_type, $post ): void {
		if ( ! $post instanceof WP_Post || ! current_user_can( 'edit_post', $post->ID ) || ! self::manual_entries( (int) $post->ID ) ) {
			return;
		}

		add_meta_box( 'forwp-social-manual', __( '4WP Social Manual', '4wp-social' ), array( self::class, 'render_manual' ), (string) $post_type, 'side' );
	}

	/**
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render_manual( WP_Post $post ): void {
		$entries  = self::manual_entries( (int) $post->ID );
		$registry = Platform_Registry::all( false );

		include FORWP_SOCIAL_PATH . 'views/post-manual-metabox.php';
	}

	/**
	 * Platforms the package cannot go to, with the reason. Empty for a post without an imported package:
	 * publishing imports it first and then reports.
	 *
	 * @param int                                                               $post_id  Post id.
	 * @param array<string, \ForWP\Social\Contracts\Platform_Adapter_Interface> $adapters Adapters of the box.
	 * @return array<string, string> Platform key => reason.
	 */
	private static function blocked( int $post_id, array $adapters ): array {
		if ( ! ( new Package_Reader() )->is_package_post( $post_id ) || ! get_post_meta( $post_id, Package_Importer::IMPORT_META, true ) ) {
			return array();
		}

		$out      = array();
		$snapshot = Package_Importer::snapshot( $post_id );
		foreach ( array_keys( $adapters ) as $key ) {
			$reason = Package_Reader::blocked_reason( (string) $key, $snapshot, $post_id );
			if ( '' !== $reason ) {
				$out[ $key ] = Posting_Service::reasons()[ $reason ];
			}
		}

		return $out;
	}

	/**
	 * Adapters of one box: articles or media.
	 *
	 * @param bool $articles Article adapters (true) or media adapters (false).
	 * @return array<string, \ForWP\Social\Contracts\Platform_Adapter_Interface>
	 */
	private static function adapters( bool $articles ): array {
		$out     = array();
		$enabled = Platform_Registry::all();
		foreach ( Adapter_Registry::all() as $key => $adapter ) {
			if ( isset( $enabled[ $key ] ) && Adapter_Registry::is_article( $key ) === $articles ) {
				$out[ $key ] = $adapter;
			}
		}

		return $out;
	}

	/**
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function render( WP_Post $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );

		$saved      = Post_Reader::saved( (int) $post->ID );
		$service    = new Posting_Service();
		$published  = $service->published_map( (int) $post->ID );
		$jobs       = new Job_Repository();
		$is_package = ( new Package_Reader() )->is_package_post( (int) $post->ID );
		$adapters   = self::adapters( false );
		$blocked    = self::blocked( (int) $post->ID, $adapters );

		include FORWP_SOCIAL_PATH . 'views/post-metabox.php';
	}

	/**
	 * Save media choices.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function save( $post_id ): void {
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || ! current_user_can( 'edit_post', $post_id ) ) {
			return;
		}

		$raw = isset( $_POST['forwp_social'] ) && is_array( $_POST['forwp_social'] ) ? map_deep( wp_unslash( $_POST['forwp_social'] ), 'sanitize_textarea_field' ) : array();
		update_post_meta( (int) $post_id, Post_Reader::META, Post_Reader::sanitize( $raw ) );
	}

	/**
	 * @param string $hook_suffix Screen hook.
	 * @return void
	 */
	public static function enqueue( string $hook_suffix ): void {
		if ( ! in_array( $hook_suffix, array( 'post.php', 'post-new.php' ), true ) ) {
			return;
		}
		$screen = get_current_screen();
		if ( ! $screen ) {
			return;
		}

		$post      = get_post();
		$media_box = self::has_media_box( (string) $screen->post_type, $post );
		if ( ! $media_box && ! ( $post && ( ( new Package_Reader() )->is_package_post( (int) $post->ID ) || self::manual_entries( (int) $post->ID ) ) ) ) {
			return;
		}

		if ( $media_box ) {
			wp_enqueue_media();
		}
		$css = FORWP_SOCIAL_PATH . 'assets/admin.css';
		$js  = FORWP_SOCIAL_PATH . 'assets/post-metabox.js';
		wp_enqueue_style( 'forwp-social-admin', FORWP_SOCIAL_URL . 'assets/admin.css', array(), is_readable( $css ) ? (string) filemtime( $css ) : FORWP_SOCIAL_VERSION );
		wp_enqueue_script( 'forwp-social-metabox', FORWP_SOCIAL_URL . 'assets/post-metabox.js', array( 'wp-api-fetch', 'jquery' ), is_readable( $js ) ? (string) filemtime( $js ) : FORWP_SOCIAL_VERSION, true );
		$states = array( Job_Repository::QUEUED, Job_Repository::PROCESSING, Job_Repository::PUBLISHED, Job_Repository::FAILED, Status_Index::PLANNED, Status_Index::MANUAL_PENDING, Status_Index::CANCELLED );
		wp_localize_script(
			'forwp-social-metabox',
			'forwpSocialMetabox',
			array(
				'i18n'   => array(
					'choose'      => __( 'Choose file', '4wp-social' ),
					'pick'        => __( 'Select at least one platform.', '4wp-social' ),
					'queued'      => __( 'Queued. Status updates every minute.', '4wp-social' ),
					'scheduleBtn' => __( 'Schedule selected', '4wp-social' ),
					'working'     => __( 'Publishing…', '4wp-social' ),
					'statuses'    => array_combine( $states, array_map( array( Status_Column::class, 'status_label' ), $states ) ),
					'skipped'     => __( 'Skipped', '4wp-social' ),
					'reasons'     => Posting_Service::reasons(),
					'failed'      => __( 'Request failed.', '4wp-social' ),
					'saveNote'    => __( 'Unsaved post: media choices are sent with the request.', '4wp-social' ),
					'linked'      => __( 'Linked:', '4wp-social' ),
					'unlinked'    => __( 'Unlinked. Reload the page to link again.', '4wp-social' ),
					'notFound'    => __( 'Nothing found by title. Paste the video ID or link below.', '4wp-social' ),
					'markedDone'  => __( 'published', '4wp-social' ),
					'notifySent'  => __( 'Reminder sent.', '4wp-social' ),
					'dateSaved'   => __( 'Date saved.', '4wp-social' ),
					'cancel'      => __( 'Cancel', '4wp-social' ),
					'restore'     => __( 'Restore', '4wp-social' ),
					'cancelled'   => __( 'Cancelled: no more reminders.', '4wp-social' ),
					'restored'    => __( 'Restored.', '4wp-social' ),
				),
				'tiktok' => array(
					'privacy'      => array(
						'PUBLIC_TO_EVERYONE'    => __( 'Everyone', '4wp-social' ),
						'MUTUAL_FOLLOW_FRIENDS' => __( 'Friends', '4wp-social' ),
						'FOLLOWER_OF_CREATOR'   => __( 'Followers', '4wp-social' ),
						'SELF_ONLY'             => __( 'Only me', '4wp-social' ),
					),
					'loading'      => __( 'Loading the TikTok account…', '4wp-social' ),
					'disabledHint' => __( 'Turned off in the TikTok account settings.', '4wp-social' ),
					'privateBrand' => __( 'Branded content visibility cannot be set to private.', '4wp-social' ),
					'needPrivacy'  => __( 'TikTok: choose who can view the video.', '4wp-social' ),
					'needBrand'    => __( 'TikTok: you need to indicate if your content promotes yourself, a third party, or both.', '4wp-social' ),
					/* translators: %d: maximum video length in seconds. */
					'tooLong'      => __( 'TikTok: the video is longer than this account may post (%d s).', '4wp-social' ),
					'noVideo'      => __( 'No video preview: choose a video first.', '4wp-social' ),
					'labelOrganic' => __( "Your photo/video will be labeled as 'Promotional content'.", '4wp-social' ),
					'labelPaid'    => __( "Your photo/video will be labeled as 'Paid partnership'.", '4wp-social' ),
					/* translators: %s: link "Music Usage Confirmation". */
					'consent'      => __( "By posting, you agree to TikTok's %s.", '4wp-social' ),
					/* translators: 1: link "Branded Content Policy", 2: link "Music Usage Confirmation". */
					'consentBrand' => __( "By posting, you agree to TikTok's %1\$s and %2\$s.", '4wp-social' ),
					'music'        => __( 'Music Usage Confirmation', '4wp-social' ),
					'musicUrl'     => 'https://www.tiktok.com/legal/page/global/music-usage-confirmation/en',
					'bcPolicy'     => __( 'Branded Content Policy', '4wp-social' ),
					'bcPolicyUrl'  => 'https://www.tiktok.com/legal/page/global/bc-policy/en',
				),
			)
		);

		if ( $screen->is_block_editor() ) {
			self::enqueue_sidebar();
		}
	}

	/**
	 * Block editor: show the boxes in their own sidebar. The classic editor keeps them as meta boxes.
	 *
	 * @return void
	 */
	private static function enqueue_sidebar(): void {
		$js = FORWP_SOCIAL_PATH . 'assets/editor-sidebar.js';
		wp_enqueue_script( 'forwp-social-sidebar', FORWP_SOCIAL_URL . 'assets/editor-sidebar.js', array( 'forwp-social-metabox', 'wp-plugins', 'wp-editor', 'wp-element', 'wp-components' ), is_readable( $js ) ? (string) filemtime( $js ) : FORWP_SOCIAL_VERSION, true );
		wp_localize_script(
			'forwp-social-sidebar',
			'forwpSocialSidebar',
			array(
				'title' => __( '4WP Social', '4wp-social' ),
				'boxes' => array(
					array(
						'id'    => 'forwp-social',
						'title' => __( 'Media Platforms', '4wp-social' ),
					),
					array(
						'id'    => 'forwp-social-articles',
						'title' => __( 'Articles', '4wp-social' ),
					),
					array(
						'id'    => 'forwp-social-manual',
						'title' => __( 'Manual', '4wp-social' ),
					),
				),
			)
		);
	}
}
