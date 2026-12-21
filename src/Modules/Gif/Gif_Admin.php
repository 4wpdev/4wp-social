<?php
/**
 * GIF list and editor: preview, materials, platforms; push from the list.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Gif;

use WP_Post;

defined( 'ABSPATH' ) || exit;

/**
 * The list of the GIF post type is where a GIF goes to platforms (row action, bulk action).
 */
final class Gif_Admin {

	private const PUSH_ACTION = 'forwp_social_gif_push';

	private const BULK_ACTION = 'forwp_social_gif_push_giphy';

	private const NONCE = 'forwp_social_gif_platforms';

	/**
	 * Hook the module in.
	 *
	 * @return void
	 */
	public static function boot(): void {
		$type = Gif_Types::POST_TYPE;
		add_filter( "manage_{$type}_posts_columns", array( self::class, 'columns' ) );
		add_action( "manage_{$type}_posts_custom_column", array( self::class, 'column' ), 10, 2 );
		add_filter( 'post_row_actions', array( self::class, 'row_actions' ), 10, 2 );
		add_filter( "bulk_actions-edit-{$type}", array( self::class, 'bulk_actions' ) );
		add_filter( "handle_bulk_actions-edit-{$type}", array( self::class, 'handle_bulk' ), 10, 3 );
		add_action( 'admin_post_' . self::PUSH_ACTION, array( self::class, 'handle_push' ) );
		add_action( 'admin_notices', array( self::class, 'notice' ) );
		add_action( 'add_meta_boxes_' . $type, array( self::class, 'meta_boxes' ) );
		add_action( 'save_post_' . $type, array( self::class, 'save_box' ), 10, 2 );
	}

	/**
	 * List columns: preview, materials, platforms.
	 *
	 * @param array<string, string> $columns Columns.
	 * @return array<string, string>
	 */
	public static function columns( $columns ): array {
		$columns = is_array( $columns ) ? $columns : array();
		$out     = array();
		foreach ( $columns as $key => $label ) {
			if ( 'title' === $key ) {
				$out['forwp_gif_preview'] = __( 'GIF', '4wp-social' );
			}
			$out[ $key ] = $label;
			if ( 'title' === $key ) {
				$out['forwp_gif_materials'] = __( 'Materials', '4wp-social' );
				$out['forwp_gif_platforms'] = __( 'Platforms', '4wp-social' );
			}
		}

		return $out;
	}

	/**
	 * Print one list column.
	 *
	 * @param string $column  Column.
	 * @param int    $post_id Post id.
	 * @return void
	 */
	public static function column( $column, $post_id ): void {
		$post_id = (int) $post_id;
		if ( 'forwp_gif_preview' === $column ) {
			$file = (int) get_post_meta( $post_id, 'gif_file_id', true );
			if ( $file ) {
				echo wp_get_attachment_image( $file, 'thumbnail', false, array( 'style' => 'width:72px;height:auto' ) );
			}
			return;
		}
		if ( 'forwp_gif_materials' === $column ) {
			echo wp_kses_post( self::materials_html( $post_id ) );
			return;
		}
		if ( 'forwp_gif_platforms' === $column ) {
			$parts = array();
			$all   = Gif_Types::platforms( $post_id );
			foreach ( Gif_Publisher::PLATFORMS as $key => $spec ) {
				$url     = (string) ( $all[ $key ]['url'] ?? '' );
				$parts[] = '' !== $url
					? sprintf( '<a href="%s" target="_blank" rel="noopener">✓ %s</a>', esc_url( $url ), esc_html( $spec[0] ) )
					: sprintf( '<span style="color:#8a93a3">— %s</span>', esc_html( $spec[0] ) );
			}
			echo wp_kses_post( implode( '<br>', $parts ) );
		}
	}

	/**
	 * Row action: push to GIPHY.
	 *
	 * @param array<string, string> $actions Row actions.
	 * @param WP_Post               $post    Post.
	 * @return array<string, string>
	 */
	public static function row_actions( $actions, $post ): array {
		$actions = is_array( $actions ) ? $actions : array();
		if ( ! $post instanceof WP_Post || Gif_Types::POST_TYPE !== $post->post_type || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}

		$giphy = Gif_Types::platforms( $post->ID )['giphy.com']['url'] ?? '';
		if ( '' === (string) $giphy ) {
			$url                       = wp_nonce_url(
				add_query_arg(
					array(
						'action'   => self::PUSH_ACTION,
						'gif'      => $post->ID,
						'platform' => 'giphy.com',
					),
					admin_url( 'admin-post.php' )
				),
				self::PUSH_ACTION . '_' . $post->ID
			);
			$actions['forwp_gif_push'] = sprintf( '<a href="%s">%s</a>', esc_url( $url ), esc_html__( 'Push to GIPHY', '4wp-social' ) );
		}

		return $actions;
	}

	/**
	 * Bulk action: push to GIPHY.
	 *
	 * @param array<string, string> $actions Bulk actions.
	 * @return array<string, string>
	 */
	public static function bulk_actions( $actions ): array {
		$actions                      = is_array( $actions ) ? $actions : array();
		$actions[ self::BULK_ACTION ] = __( 'Push to GIPHY', '4wp-social' );

		return $actions;
	}

	/**
	 * Push the selected GIFs.
	 *
	 * @param string          $redirect Redirect URL.
	 * @param string          $action   Action.
	 * @param array<int, int> $ids      Post ids.
	 */
	public static function handle_bulk( $redirect, $action, $ids ): string {
		if ( self::BULK_ACTION !== $action ) {
			return (string) $redirect;
		}

		$done   = 0;
		$errors = array();
		foreach ( (array) $ids as $id ) {
			$id = (int) $id;
			if ( ! current_user_can( 'edit_post', $id ) || '' !== (string) ( Gif_Types::platforms( $id )['giphy.com']['url'] ?? '' ) ) {
				continue;
			}
			$result = Gif_Publisher::push( $id, 'giphy.com' );
			if ( is_wp_error( $result ) ) {
				$errors[] = get_the_title( $id ) . ': ' . $result->get_error_message();
				continue;
			}
			++$done;
		}

		return self::with_notice( (string) $redirect, $done, $errors );
	}

	/**
	 * Admin-post: push one GIF.
	 *
	 * @return void
	 */
	public static function handle_push(): void {
		$id       = isset( $_GET['gif'] ) ? absint( $_GET['gif'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked below.
		$platform = isset( $_GET['platform'] ) ? sanitize_text_field( wp_unslash( $_GET['platform'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Checked below.
		check_admin_referer( self::PUSH_ACTION . '_' . $id );
		if ( ! current_user_can( 'edit_post', $id ) ) {
			wp_die( esc_html__( 'You may not edit this GIF.', '4wp-social' ) );
		}

		$result   = Gif_Publisher::push( $id, $platform );
		$back     = wp_get_referer() ? wp_get_referer() : admin_url( 'edit.php?post_type=' . Gif_Types::POST_TYPE );
		$redirect = is_wp_error( $result )
			? self::with_notice( $back, 0, array( get_the_title( $id ) . ': ' . $result->get_error_message() ) )
			: self::with_notice( $back, 1, array() );

		wp_safe_redirect( $redirect );
		exit;
	}

	/**
	 * Result of a push.
	 *
	 * @return void
	 */
	public static function notice(): void {
		$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
		if ( ! $screen || Gif_Types::POST_TYPE !== $screen->post_type || ! isset( $_GET['forwp_gif_pushed'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
			return;
		}

		$done  = absint( $_GET['forwp_gif_pushed'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display only.
		$error = get_transient( 'forwp_social_gif_errors_' . get_current_user_id() );
		delete_transient( 'forwp_social_gif_errors_' . get_current_user_id() );

		if ( $done ) {
			/* translators: %d: number of GIFs. */
			printf( '<div class="notice notice-success is-dismissible"><p>%s</p></div>', esc_html( sprintf( _n( '%d GIF is on GIPHY.', '%d GIFs are on GIPHY.', $done, '4wp-social' ), $done ) ) );
		}
		if ( is_array( $error ) && $error ) {
			printf( '<div class="notice notice-error"><p>%s</p></div>', wp_kses_post( implode( '<br>', array_map( 'esc_html', $error ) ) ) );
		}
	}

	/**
	 * Editor boxes: platforms, materials.
	 *
	 * @return void
	 */
	public static function meta_boxes(): void {
		add_meta_box( 'forwp-gif-day', __( 'GIF of the day', '4wp-social' ), array( self::class, 'day_box' ), Gif_Types::POST_TYPE, 'side', 'high' );
		add_meta_box( 'forwp-gif-platforms', __( 'Platforms', '4wp-social' ), array( self::class, 'platforms_box' ), Gif_Types::POST_TYPE, 'side' );
		add_meta_box( 'forwp-gif-materials', __( 'Materials', '4wp-social' ), array( self::class, 'materials_box' ), Gif_Types::POST_TYPE, 'side' );
	}

	/**
	 * GIF of the day box: one checkbox.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function day_box( $post ): void {
		printf(
			'<label><input type="checkbox" name="forwp_gif_of_day" value="1"%s> %s</label><p class="description">%s</p>',
			checked( (int) get_post_meta( (int) $post->ID, Gif_Types::DAY_META, true ), 1, false ),
			esc_html__( 'Show as GIF of the day', '4wp-social' ),
			esc_html__( 'One GIF at a time: the previous one is cleared. If none is set, a random GIF is shown.', '4wp-social' )
		);
	}

	/**
	 * Platforms box: push button (API platforms) and the link of a GIF that is already there.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function platforms_box( $post ): void {
		wp_nonce_field( self::NONCE, self::NONCE );
		$all = Gif_Types::platforms( (int) $post->ID );
		foreach ( Gif_Publisher::PLATFORMS as $key => $spec ) {
			list( $label, $mode, $upload ) = $spec;
			$url                           = (string) ( $all[ $key ]['url'] ?? '' );
			echo '<p><strong>' . esc_html( $label ) . '</strong><br>';
			if ( 'api' === $mode ) {
				if ( '' === $url ) {
					$push = wp_nonce_url(
						add_query_arg(
							array(
								'action'   => self::PUSH_ACTION,
								'gif'      => $post->ID,
								'platform' => $key,
							),
							admin_url( 'admin-post.php' )
						),
						self::PUSH_ACTION . '_' . $post->ID
					);
					printf( '<a class="button" href="%s">%s</a><br>%s<br>', esc_url( $push ), esc_html__( 'Push', '4wp-social' ), esc_html__( 'Already there? Paste the link:', '4wp-social' ) );
				}
			}
			printf(
				'<input type="url" class="widefat" name="forwp_gif_url[%1$s]" value="%2$s" placeholder="https://"><input type="hidden" name="forwp_gif_url_was[%1$s]" value="%2$s"> <a href="%3$s" target="_blank" rel="noopener">%4$s</a>',
				esc_attr( $key ),
				esc_attr( $url ),
				esc_url( '' !== $url ? $url : ( '' !== $upload ? $upload : 'https://' . $key ) ),
				'' !== $url ? esc_html__( 'Open', '4wp-social' ) : ( '' !== $upload ? esc_html__( 'Upload page', '4wp-social' ) : esc_html( $label ) )
			);
			echo '</p>';
		}
	}

	/**
	 * Materials box: links to the materials.
	 *
	 * @param WP_Post $post Post.
	 * @return void
	 */
	public static function materials_box( $post ): void {
		$html = self::materials_html( (int) $post->ID );
		echo '' !== $html ? wp_kses_post( $html ) : esc_html__( 'No material yet: the GIF comes with its material package.', '4wp-social' );
	}

	/**
	 * Save the platform links changed in the box. A link goes to the platform of its host, whichever field it was pasted into.
	 *
	 * @param int     $post_id Post id.
	 * @param WP_Post $post    Post.
	 * @return void
	 */
	public static function save_box( $post_id, $post ): void {
		unset( $post );
		if ( ! isset( $_POST[ self::NONCE ] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST[ self::NONCE ] ) ), self::NONCE ) ) {
			return;
		}
		if ( wp_is_post_revision( (int) $post_id ) || ! current_user_can( 'edit_post', (int) $post_id ) ) {
			return;
		}

		// Only on a change: a form left open in another tab must not clear a newer choice.
		$day = isset( $_POST['forwp_gif_of_day'] );
		if ( (bool) (int) get_post_meta( (int) $post_id, Gif_Types::DAY_META, true ) !== $day ) {
			Gif_Types::set_of_day( (int) $post_id, $day );
		}

		$urls = isset( $_POST['forwp_gif_url'] ) && is_array( $_POST['forwp_gif_url'] ) ? wp_unslash( $_POST['forwp_gif_url'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Each URL goes through esc_url_raw.
		$was  = isset( $_POST['forwp_gif_url_was'] ) && is_array( $_POST['forwp_gif_url_was'] ) ? wp_unslash( $_POST['forwp_gif_url_was'] ) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Compared only.
		foreach ( array_keys( Gif_Publisher::PLATFORMS ) as $key ) {
			$url = trim( (string) ( $urls[ $key ] ?? '' ) );
			// Untouched field: a push made in another tab must not be cleared by this form.
			if ( ! array_key_exists( $key, $urls ) || trim( (string) ( $was[ $key ] ?? '' ) ) === $url ) {
				continue;
			}
			$platform = '' === $url ? $key : Gif_Publisher::platform_from_url( $url );
			if ( '' !== $platform ) {
				Gif_Publisher::set_url( (int) $post_id, $platform, $url );
			}
		}
	}

	/**
	 * Links to the materials of a GIF.
	 *
	 * @param int $gif_id GIF post id.
	 */
	private static function materials_html( int $gif_id ): string {
		$links = array();
		foreach ( Gif_Types::materials( $gif_id ) as $material ) {
			$link = get_edit_post_link( $material );
			$name = get_the_title( $material );
			$type = get_post_type_object( (string) get_post_type( $material ) );
			if ( null === $link || '' === $name ) {
				continue;
			}
			$links[] = sprintf( '<a href="%s">%s</a>%s', esc_url( $link ), esc_html( $name ), $type ? ' <span style="color:#8a93a3">· ' . esc_html( $type->labels->singular_name ) . '</span>' : '' );
		}

		return implode( '<br>', $links );
	}

	/**
	 * Back URL with the push result.
	 *
	 * @param string             $url    Back URL.
	 * @param int                $done   Pushed.
	 * @param array<int, string> $errors Errors.
	 */
	private static function with_notice( string $url, int $done, array $errors ): string {
		if ( $errors ) {
			set_transient( 'forwp_social_gif_errors_' . get_current_user_id(), $errors, MINUTE_IN_SECONDS * 5 );
		}

		return add_query_arg( 'forwp_gif_pushed', $done, remove_query_arg( array( 'forwp_gif_pushed' ), $url ) );
	}
}
