<?php
/**
 * Theme assets.
 *
 * @package JanssenBase
 */

declare(strict_types=1);

namespace Janssen\Base;

defined('ABSPATH') || exit;

/**
 * Enqueue the intentionally small global stylesheet.
 */
function enqueue_assets(): void
{
    $relative_path = 'assets/css/foundation.css';
    $absolute_path = get_theme_file_path($relative_path);
    $version = is_readable($absolute_path) ? (string) filemtime($absolute_path) : VERSION;

    wp_enqueue_style(
        'janssen-base-foundation',
        get_theme_file_uri($relative_path),
        [],
        $version
    );
}
add_action('wp_enqueue_scripts', __NAMESPACE__ . '\\enqueue_assets');
