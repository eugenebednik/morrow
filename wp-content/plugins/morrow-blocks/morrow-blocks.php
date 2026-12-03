<?php
/**
 * Plugin Name:       Morrow Blocks
 * Description:       Custom blocks, a route post type, block bindings and a schedule endpoint for the Morrow demo site.
 * Version:           0.1.0
 * Requires at least: 6.8
 * Requires PHP:      8.1
 * Author:            Eugene Bednik
 * Author URI:        https://eugenebednik.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       morrow-blocks
 * Update URI:        false
 *
 * @package MorrowBlocks
 */

namespace Morrow\Blocks;

defined( 'ABSPATH' ) || exit;

const VERSION = '0.1.0';
const DIR     = __DIR__;

require_once __DIR__ . '/includes/class-schedule.php';
require_once __DIR__ . '/includes/time.php';
require_once __DIR__ . '/includes/routes.php';
require_once __DIR__ . '/includes/bindings.php';
require_once __DIR__ . '/includes/rest.php';
require_once __DIR__ . '/includes/board.php';
require_once __DIR__ . '/includes/blocks.php';
require_once __DIR__ . '/includes/media.php';
