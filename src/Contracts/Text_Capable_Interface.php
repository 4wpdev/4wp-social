<?php
/**
 * An adapter that can publish text alone, without video or image (Threads text post).
 *
 * @package ForWP\Social
 */

namespace ForWP\Social\Contracts;

defined( 'ABSPATH' ) || exit;

/**
 * Marker: Package_Reader / Post_Reader require neither a video nor a cover.
 */
interface Text_Capable_Interface extends Image_Capable_Interface {
}
