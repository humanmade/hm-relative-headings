<?php
/**
 * Re-levels the headings in post content so they sit below the post title.
 *
 * @package   hm-relative-headings
 * @license   GPL-2.0-or-later
 *
 * Plugin Name:  HM Relative Headings
 * Description:  Re-levels the headings in post content so they sit below the post title.
 * Version:      0.1.0
 * Author:       Human Made
 * Author URI:   https://humanmade.com/
 * License:      GPL-2.0-or-later
 * License URI:  https://www.gnu.org/licenses/gpl-2.0.html
 * Requires at least: 6.5
 * Requires PHP: 8.2
 */

defined( 'ABSPATH' ) || exit;

require_once __DIR__ . '/inc/class-heading-processor.php';
require_once __DIR__ . '/inc/namespace.php';

HM\Relative_Headings\bootstrap();
