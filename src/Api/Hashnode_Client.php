<?php
/**
 * Hashnode (GraphQL API): account, blogs, posts and drafts.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Api;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Authenticates with a Personal Access Token.
 */
final class Hashnode_Client {

	public const ENDPOINT = 'https://gql-beta.hashnode.com';

	private const POST_FIELDS = '{ post { id url } }';

	/**
	 * @var string
	 */
	private $token;

	/**
	 * @param string $token Personal Access Token.
	 */
	public function __construct( string $token ) {
		$this->token = trim( $token );
	}

	/**
	 * Account of the token and its blogs.
	 *
	 * @return array{username: string, publications: array<int, array{id: string, title: string, url: string}>}|WP_Error
	 */
	public function me() {
		$data = $this->query( 'query { me { username publications(first: 50) { edges { node { id title url } } } } }' );
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$me   = is_array( $data['me'] ?? null ) ? $data['me'] : array();
		$list = array();
		foreach ( (array) ( $me['publications']['edges'] ?? array() ) as $edge ) {
			if ( empty( $edge['node']['id'] ) ) {
				continue;
			}
			$list[] = array(
				'id'    => (string) $edge['node']['id'],
				'title' => (string) ( $edge['node']['title'] ?? '' ),
				'url'   => (string) ( $edge['node']['url'] ?? '' ),
			);
		}

		return array(
			'username'     => (string) ( $me['username'] ?? '' ),
			'publications' => $list,
		);
	}

	/**
	 * @param array<string, mixed> $input PublishPostInput.
	 * @return array<string, mixed>|WP_Error Post: id, url.
	 */
	public function publish_post( array $input ) {
		return $this->mutate( 'publishPost', 'PublishPostInput', $input, 'post', self::POST_FIELDS );
	}

	/**
	 * @param array<string, mixed> $input UpdatePostInput.
	 * @return array<string, mixed>|WP_Error Post: id, url.
	 */
	public function update_post( array $input ) {
		return $this->mutate( 'updatePost', 'UpdatePostInput', $input, 'post', self::POST_FIELDS );
	}

	/**
	 * @param array<string, mixed> $input CreateDraftInput.
	 * @return array<string, mixed>|WP_Error Draft: id.
	 */
	public function create_draft( array $input ) {
		return $this->mutate( 'createDraft', 'CreateDraftInput', $input, 'draft', '{ draft { id } }' );
	}

	/**
	 * @param array<string, mixed> $input UpdateDraftInput.
	 * @return array<string, mixed>|WP_Error Draft: id.
	 */
	public function update_draft( array $input ) {
		return $this->mutate( 'updateDraft', 'UpdateDraftInput', $input, 'draft', '{ draft { id } }' );
	}

	/**
	 * @param string $draft_id Draft id.
	 * @return array<string, mixed>|WP_Error Post: id, url.
	 */
	public function publish_draft( string $draft_id ) {
		return $this->mutate( 'publishDraft', 'PublishDraftInput', array( 'draftId' => $draft_id ), 'post', self::POST_FIELDS );
	}

	/**
	 * Data of a GraphQL response, or an error with the Hashnode message, HTTP status and GraphQL code. Pure.
	 *
	 * @param array{code: int, body: string, json: array<string, mixed>|null} $response Response.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function parse( array $response ) {
		$json  = is_array( $response['json'] ) ? $response['json'] : array();
		$error = $json['errors'][0] ?? null;
		if ( is_array( $error ) ) {
			return new WP_Error(
				'forwp_social_hashnode',
				(string) ( $error['message'] ?? __( 'Hashnode refused the request.', '4wp-social' ) ),
				array(
					'status' => (int) $response['code'],
					'code'   => (string) ( $error['extensions']['code'] ?? '' ),
				)
			);
		}
		if ( $response['code'] >= 200 && $response['code'] < 300 && is_array( $json['data'] ?? null ) ) {
			return $json['data'];
		}

		return new WP_Error(
			'forwp_social_hashnode',
			Http::error_message( $response, __( 'Hashnode refused the request.', '4wp-social' ) ),
			array(
				'status' => (int) $response['code'],
				'code'   => '',
			)
		);
	}

	/**
	 * @param string               $name   Mutation.
	 * @param string               $type   Input type.
	 * @param array<string, mixed> $input  Input.
	 * @param string               $entity Payload field.
	 * @param string               $fields Selection.
	 * @return array<string, mixed>|WP_Error
	 */
	private function mutate( string $name, string $type, array $input, string $entity, string $fields ) {
		$data = $this->query(
			sprintf( 'mutation ($input: %s!) { %s(input: $input) %s }', $type, $name, $fields ),
			array( 'input' => $input )
		);
		if ( is_wp_error( $data ) ) {
			return $data;
		}

		$item = $data[ $name ][ $entity ] ?? null;
		if ( ! is_array( $item ) || empty( $item['id'] ) ) {
			return new WP_Error( 'forwp_social_hashnode', __( 'Hashnode answered without an id. Check the blog before publishing again.', '4wp-social' ) );
		}

		return $item;
	}

	/**
	 * @param string               $query     GraphQL document.
	 * @param array<string, mixed> $variables Variables.
	 * @return array<string, mixed>|WP_Error
	 */
	private function query( string $query, array $variables = array() ) {
		$payload = array( 'query' => $query );
		if ( $variables ) {
			$payload['variables'] = $variables;
		}

		$response = Http::json( 'POST', self::ENDPOINT, $payload, array( 'Authorization' => 'Bearer ' . $this->token ) );

		return is_wp_error( $response ) ? $response : self::parse( $response );
	}
}
