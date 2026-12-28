<?php
/**
 * GitHub Pages: write an article from a meta.json package file into the repository of a Jekyll site.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Modules\Posting\Adapters;

use ForWP\Social\Api\GitHub_Pages_Client;
use ForWP\Social\Api\Http;
use ForWP\Social\Auth\GitHub_Pages_Account;
use ForWP\Social\Contracts\Article_Adapter_Interface;
use ForWP\Social\Core\Media_Package;
use ForWP\Social\Core\Publish_Result;
use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * The series is the folder: "series" and "nav" of the text file give /{series}/{part}/ (ADR 0028).
 */
final class GitHub_Pages_Adapter implements Article_Adapter_Interface {

	public const SLUG = GitHub_Pages_Account::SLUG;

	public function get_slug(): string {
		return self::SLUG;
	}

	public function get_label(): string {
		return 'GitHub Pages';
	}

	public function is_ready(): bool {
		return GitHub_Pages_Account::is_connected();
	}

	public function publish( Media_Package $package ): Publish_Result {
		if ( ! $this->is_ready() ) {
			return Publish_Result::failed( __( 'GitHub Pages is not connected.', '4wp-social' ), false );
		}

		$site   = GitHub_Pages_Account::details();
		$client = GitHub_Pages_Account::client();
		$place  = self::place( $package, self::post_slug( $package ) );
		$head   = $client->head( $site['branch'] );
		if ( is_wp_error( $head ) ) {
			return in_array( self::status( $head ), array( 404, 409 ), true )
				/* translators: %s: branch name. */
				? Publish_Result::failed( sprintf( __( 'The repository has no branch "%s" yet. Push the site template first.', '4wp-social' ), $site['branch'] ), false )
				: self::error( $head );
		}

		// The file is found by its address, so a repeat or a retry updates it and never makes a copy.
		$root  = '' !== $site['root'] ? $site['root'] . '/' : '';
		$path  = self::find( array_keys( $head['files'] ), $root, $place );
		$date  = gmdate( 'Y-m-d H:i:s', time() - MINUTE_IN_SECONDS ) . ' +0000';
		$files = array();
		if ( '' !== $path ) {
			$old = $client->read_blob( $head['files'][ $path ] );
			if ( is_wp_error( $old ) ) {
				return self::error( $old );
			}
			$date = self::date_of( $old, $date );
		} else {
			$path = $root . $place['folder'] . substr( $date, 0, 10 ) . '-' . $place['file'] . '.md';
		}

		$image = '';
		$cover = $package->cover_path();
		if ( '' !== $cover && is_readable( $cover ) ) {
			$image = '/assets/covers/' . ( '' !== $place['series'] ? $place['series'] . '/' : '' ) . sanitize_file_name( basename( $cover ) );

			$files[ $root . ltrim( $image, '/' ) ] = (string) file_get_contents( $cover ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Local media file.
		}
		$files[ $path ] = self::document( $package, $place, $date, $image );

		$changed = array_filter(
			$files,
			static fn( string $contents, string $name ): bool => GitHub_Pages_Client::blob_sha( $contents ) !== ( $head['files'][ $name ] ?? '' ),
			ARRAY_FILTER_USE_BOTH
		);
		if ( $changed ) {
			$commit = $client->commit( $head, $site['branch'], $changed, 'Publish: ' . $package->title() );
			if ( is_wp_error( $commit ) ) {
				return self::error( $commit );
			}
		}

		if ( ! self::is_public( $package ) ) {
			return Publish_Result::published( $path, '', __( 'Saved in the repository, hidden on the site.', '4wp-social' ) );
		}

		return Publish_Result::processing( $path, __( 'GitHub is building the site.', '4wp-social' ) );
	}

	/**
	 * Published once the build is over and the page opens.
	 *
	 * @param string        $reference File path.
	 * @param Media_Package $package   Package.
	 */
	public function check( string $reference, Media_Package $package ): Publish_Result {
		$build  = GitHub_Pages_Account::client()->latest_build();
		$status = is_wp_error( $build ) ? '' : (string) ( $build['status'] ?? '' );
		if ( 'errored' === $status ) {
			/* translators: %s: error text of GitHub. */
			return Publish_Result::failed( sprintf( __( 'The article is in the repository, but GitHub could not build the site: %s', '4wp-social' ), (string) ( $build['error']['message'] ?? '' ) ), false );
		}

		$url = GitHub_Pages_Account::details()['url'] . self::place( $package, self::post_slug( $package ) )['permalink'];
		if ( ! in_array( $status, array( 'queued', 'building' ), true ) ) {
			$page = Http::request( 'GET', add_query_arg( 'v', (string) time(), $url ), array( 'timeout' => 15 ) );
			if ( ! is_wp_error( $page ) && 200 === $page['code'] ) {
				return Publish_Result::published( $reference, $url );
			}
		}

		return Publish_Result::processing( $reference, __( 'GitHub is building the site.', '4wp-social' ) );
	}

	/**
	 * Where the article lives. Pure.
	 *
	 * With a series: /{series}/ for part 0, /{series}/{slug or nav}/ for the others. Without: /{slug}/.
	 *
	 * @param Media_Package $package   Package.
	 * @param string        $post_slug Slug of the WordPress post, used when the file names neither "slug" nor "nav".
	 * @return array{series: string, folder: string, file: string, permalink: string}
	 */
	public static function place( Media_Package $package, string $post_slug ): array {
		$fields = self::fields( $package );
		$series = sanitize_title( (string) ( $package->article()['series'] ?? '' ) );
		$name   = sanitize_title( (string) ( $fields['slug'] ?? '' ) );
		$intro  = '' !== $series && '' === $name && '0' === (string) ( $fields['part'] ?? '' );
		if ( '' === $name && ! $intro ) {
			$nav  = '' !== $series ? sanitize_title( (string) ( $fields['nav'] ?? '' ) ) : '';
			$name = '' !== $nav ? $nav : sanitize_title( '' !== $post_slug ? $post_slug : $package->title() );
		}

		return array(
			'series'    => $series,
			'folder'    => '_posts/' . ( '' !== $series ? $series . '/' : '' ),
			'file'      => $intro ? 'index' : $name,
			'permalink' => '/' . ( '' !== $series ? $series . '/' : '' ) . ( $intro ? '' : $name . '/' ),
		);
	}

	/**
	 * File of the article that is already in the repository, whatever its date. Pure.
	 *
	 * @param array<int, string>    $paths Files of the repository.
	 * @param string                $root  Site folder with a slash, '' = the repository root.
	 * @param array<string, string> $place Result of place().
	 */
	public static function find( array $paths, string $root, array $place ): string {
		$pattern = '~^' . preg_quote( $root . $place['folder'], '~' ) . '\d{4}-\d{2}-\d{2}-' . preg_quote( $place['file'], '~' ) . '\.md$~';

		return (string) ( array_values( preg_grep( $pattern, $paths ) )[0] ?? '' );
	}

	/**
	 * Jekyll post. Pure.
	 *
	 * @param Media_Package         $package Package.
	 * @param array<string, string> $place   Result of place().
	 * @param string                $date    First publication.
	 * @param string                $image   Cover path on the site.
	 */
	public static function document( Media_Package $package, array $place, string $date, string $image ): string {
		$article = $package->article();
		$fields  = self::fields( $package );
		$part    = (string) ( $fields['part'] ?? '' );
		$matter  = array(
			'layout'        => 'post',
			'title'         => $package->title(),
			'nav'           => (string) ( $fields['nav'] ?? '' ),
			'subtitle'      => (string) ( $fields['subtitle'] ?? '' ),
			'description'   => $package->description(),
			'part'          => ctype_digit( $part ) ? (int) $part : '',
			'series'        => $place['series'],
			'series_title'  => (string) ( $article['series'] ?? '' ),
			'permalink'     => $place['permalink'],
			'canonical_url' => (string) ( $article['canonical_url'] ?? '' ),
			'image'         => $image,
			'tags'          => $package->tags(),
		);
		$lines   = array( '---', 'date: ' . $date );
		foreach ( $matter as $key => $value ) {
			if ( '' !== $value && array() !== $value ) {
				// A JSON value is a valid YAML value: quotes and colons in titles are safe.
				$lines[] = $key . ': ' . wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			}
		}
		if ( ! self::is_public( $package ) ) {
			$lines[] = 'published: false';
		}
		$lines[] = '---';

		$body = (string) ( $article['body'] ?? '' );
		if ( preg_match( '/\{[{%]/', $body ) ) {
			// Jekyll would run {{ }} and {% %} of code samples as its own tags.
			$body = "{% raw %}\n" . $body . "\n{% endraw %}";
		}

		return implode( "\n", $lines ) . "\n\n" . $body . "\n";
	}

	/**
	 * Date of a post that is already on the site: an update keeps it. Pure.
	 *
	 * @param string $document File contents.
	 * @param string $fallback Date when the file has none.
	 */
	public static function date_of( string $document, string $fallback ): string {
		return preg_match( '/\A---\R(?:(?!---\s*\R).*\R)*?date:\h*["\']?([0-9][^"\'\r\n]*)/', $document, $m ) ? trim( $m[1] ) : $fallback;
	}

	/**
	 * Limits, server errors, a branch that has just moved and a lost connection may pass: a repeat finds the same file.
	 *
	 * @param WP_Error $error Error.
	 */
	public static function is_retryable( WP_Error $error ): bool {
		$status = self::status( $error );
		$data   = $error->get_error_data();

		return 0 === $status || in_array( $status, array( 409, 422, 429 ), true ) || $status >= 500 || ( is_array( $data ) && ! empty( $data['rate_limited'] ) );
	}

	/**
	 * @param WP_Error $error Error.
	 */
	private static function error( WP_Error $error ): Publish_Result {
		return Publish_Result::failed( $error->get_error_message(), self::is_retryable( $error ) );
	}

	/**
	 * @param WP_Error $error Error.
	 */
	private static function status( WP_Error $error ): int {
		$data = $error->get_error_data();

		return is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0;
	}

	/**
	 * Front matter of the text file: slug, nav, part, subtitle.
	 *
	 * @param Media_Package $package Package.
	 * @return array<string, string>
	 */
	private static function fields( Media_Package $package ): array {
		$fields = $package->article()['fields'] ?? array();

		return is_array( $fields ) ? $fields : array();
	}

	/**
	 * @param Media_Package $package Package.
	 */
	private static function post_slug( Media_Package $package ): string {
		return (string) get_post_field( 'post_name', $package->post_id() );
	}

	/**
	 * @param Media_Package $package Package.
	 */
	private static function is_public( Media_Package $package ): bool {
		return 'public' === $package->privacy() && empty( $package->article()['draft'] );
	}
}
