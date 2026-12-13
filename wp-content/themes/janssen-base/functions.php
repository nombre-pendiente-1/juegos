<?php
/**
 * Janssen Base bootstrap.
 *
 * @package JanssenBase
 */

declare(strict_types=1);

namespace Janssen\Base;

defined('ABSPATH') || exit;

const VERSION = '0.1.2';

require_once __DIR__ . '/inc/setup.php';
require_once __DIR__ . '/inc/assets.php';
require_once __DIR__ . '/inc/blocks.php';
require_once __DIR__ . '/inc/gallery.php';
require_once __DIR__ . '/inc/updates.php';
