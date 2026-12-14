<?php
/**
 * Article platform that can also share the post as a link.
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Marker: a video post, or an entry with "format": "link", goes out as a link and needs no article text.
 */
interface Link_Capable_Interface extends Article_Adapter_Interface {
}
