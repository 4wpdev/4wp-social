<?php
/**
 * Analytics source that can explain one item: where its views came from.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Contracts;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Loaded on demand from the items table ("Sources").
 */
interface Analytics_Details_Interface {

	/**
	 * Breakdowns of one item.
	 *
	 * @param string $item  Item id (page path, video id).
	 * @param string $start First day (Y-m-d).
	 * @param string $end   Last day (Y-m-d).
	 * @return array<int, array{title: string, rows: array<int, array{name: string, views: float, avgEngagement: float}>}>|WP_Error
	 */
	public function details( string $item, string $start, string $end );
}
