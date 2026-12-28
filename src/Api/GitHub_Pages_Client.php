<?php
/**
 * GitHub REST API: one repository with a GitHub Pages site.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Writes files as one commit (Git Data API), so GitHub builds the site once per article.
 */
final class GitHub_Pages_Client {

	public const BASE = 'https://api.github.com';

	/**
	 * @var string
	 */
	private $token;

	/**
	 * @var string
	 */
	private $repo;

	/**
	 * @param string $token Fine-grained personal access token.
	 * @param string $repo  "owner/name".
	 */
	public function __construct( string $token, string $repo ) {
		$this->token = trim( $token );
		$this->repo  = trim( $repo, '/ ' );
	}

	/**
	 * @return array<string, mixed>|WP_Error
	 */
	public function repository() {
		return $this->call( 'GET', '' );
	}

	/**
	 * Pages site: html_url, source.branch, source.path. 404 = Pages is off.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function pages() {
		return $this->call( 'GET', '/pages' );
	}

	/**
	 * Last build of the site: status (queued, building, built, errored), error.message.
	 *
	 * @return array<string, mixed>|WP_Error
	 */
	public function latest_build() {
		return $this->call( 'GET', '/pages/builds/latest' );
	}

	/**
	 * Last commit of a branch and its files.
	 *
	 * @param string $branch Branch.
	 * @return array{commit: string, tree: string, files: array<string, string>}|WP_Error Files: path => blob sha.
	 */
	public function head( string $branch ) {
		$ref = $this->call( 'GET', '/git/ref/heads/' . self::encode_path( $branch ) );
		if ( is_wp_error( $ref ) ) {
			return $ref;
		}
		$commit = $this->call( 'GET', '/git/commits/' . (string) ( $ref['object']['sha'] ?? '' ) );
		if ( is_wp_error( $commit ) ) {
			return $commit;
		}
		$tree = $this->call( 'GET', '/git/trees/' . (string) ( $commit['tree']['sha'] ?? '' ) . '?recursive=1' );
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		if ( ! empty( $tree['truncated'] ) ) {
			return new WP_Error( 'forwp_social_github', __( 'The repository has too many files to list.', '4wp-social' ), array( 'status' => 400 ) );
		}

		$files = array();
		foreach ( (array) ( $tree['tree'] ?? array() ) as $row ) {
			if ( is_array( $row ) && 'blob' === ( $row['type'] ?? '' ) ) {
				$files[ (string) $row['path'] ] = (string) $row['sha'];
			}
		}

		return array(
			'commit' => (string) $ref['object']['sha'],
			'tree'   => (string) $commit['tree']['sha'],
			'files'  => $files,
		);
	}

	/**
	 * Contents of a file by its blob sha.
	 *
	 * @param string $sha Blob sha.
	 * @return string|WP_Error
	 */
	public function read_blob( string $sha ) {
		$blob = $this->call( 'GET', '/git/blobs/' . $sha );

		return is_wp_error( $blob ) ? $blob : (string) base64_decode( str_replace( "\n", '', (string) ( $blob['content'] ?? '' ) ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- GitHub API format.
	}

	/**
	 * Store contents in the repository. Nothing changes in it until a commit uses the blob.
	 *
	 * @param string $contents File contents.
	 * @return string|WP_Error Blob sha.
	 */
	public function create_blob( string $contents ) {
		$blob = $this->call(
			'POST',
			'/git/blobs',
			array(
				'content'  => base64_encode( $contents ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- GitHub API format.
				'encoding' => 'base64',
			)
		);

		return is_wp_error( $blob ) ? $blob : (string) ( $blob['sha'] ?? '' );
	}

	/**
	 * Commit files on top of head(). GitHub refuses when the branch has moved since then.
	 *
	 * @param array{commit: string, tree: string} $head    Result of head().
	 * @param string                              $branch  Branch.
	 * @param array<string, string>               $files   Path => contents.
	 * @param string                              $message Commit message.
	 * @return string|WP_Error Commit sha.
	 */
	public function commit( array $head, string $branch, array $files, string $message ) {
		$rows = array();
		foreach ( $files as $path => $contents ) {
			$sha = $this->create_blob( $contents );
			if ( is_wp_error( $sha ) ) {
				return $sha;
			}
			$rows[] = array(
				'path' => (string) $path,
				'mode' => '100644',
				'type' => 'blob',
				'sha'  => $sha,
			);
		}

		$tree = $this->call(
			'POST',
			'/git/trees',
			array(
				'base_tree' => $head['tree'],
				'tree'      => $rows,
			)
		);
		if ( is_wp_error( $tree ) ) {
			return $tree;
		}
		$commit = $this->call(
			'POST',
			'/git/commits',
			array(
				'message' => $message,
				'tree'    => (string) ( $tree['sha'] ?? '' ),
				'parents' => array( $head['commit'] ),
			)
		);
		if ( is_wp_error( $commit ) ) {
			return $commit;
		}
		$sha   = (string) ( $commit['sha'] ?? '' );
		$moved = $this->call( 'PATCH', '/git/refs/heads/' . self::encode_path( $branch ), array( 'sha' => $sha ) );

		return is_wp_error( $moved ) ? $moved : $sha;
	}

	/**
	 * Sha git gives to these contents: tells whether a file changed without downloading it. Pure.
	 *
	 * @param string $contents File contents.
	 */
	public static function blob_sha( string $contents ): string {
		return sha1( 'blob ' . strlen( $contents ) . "\0" . $contents );
	}

	/**
	 * @param string $path Path with slashes.
	 */
	private static function encode_path( string $path ): string {
		return str_replace( '%2F', '/', rawurlencode( $path ) );
	}

	/**
	 * JSON of a 2xx response, else an error carrying the HTTP status.
	 *
	 * @param string               $method HTTP method.
	 * @param string               $path   Path inside the repository.
	 * @param array<string, mixed> $body   JSON body.
	 * @return array<string, mixed>|WP_Error
	 */
	private function call( string $method, string $path, array $body = array() ) {
		$args = array(
			// The token goes to api.github.com only.
			'redirection' => 0,
			'headers'     => array(
				'Authorization'        => 'Bearer ' . $this->token,
				'Accept'               => 'application/vnd.github+json',
				'X-GitHub-Api-Version' => '2022-11-28',
				'User-Agent'           => '4wp-social',
			),
		);
		if ( $body ) {
			$args['headers']['Content-Type'] = 'application/json; charset=UTF-8';
			$args['body']                    = (string) wp_json_encode( $body );
		}

		$response = Http::request( $method, self::BASE . '/repos/' . self::encode_path( $this->repo ) . $path, $args );
		if ( is_wp_error( $response ) ) {
			return $response;
		}
		if ( $response['code'] >= 200 && $response['code'] < 300 && is_array( $response['json'] ) ) {
			return $response['json'];
		}

		$message = (string) ( $response['json']['message'] ?? '' );

		return new WP_Error(
			'forwp_social_github',
			/* translators: 1: answer of GitHub, 2: HTTP status. */
			sprintf( __( 'GitHub: %1$s (HTTP %2$d)', '4wp-social' ), '' !== $message ? $message : __( 'the request was refused', '4wp-social' ), (int) $response['code'] ),
			array(
				'status'       => (int) $response['code'],
				'rate_limited' => '0' === ( $response['headers']['x-ratelimit-remaining'] ?? '' ) || isset( $response['headers']['retry-after'] ),
			)
		);
	}
}
