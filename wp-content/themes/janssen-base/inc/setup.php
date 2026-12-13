<?php
/**
 * Theme setup.
 *
 * @package JanssenBase
 */

declare(strict_types=1);

namespace Janssen\Base;

defined('ABSPATH') || exit;

/**
 * Configure theme-supported WordPress features.
 */
function setup(): void
{
    load_theme_textdomain('janssen-base', get_template_directory() . '/languages');

    add_theme_support('automatic-feed-links');
    add_theme_support('editor-styles');
    add_theme_support('post-thumbnails');
    add_theme_support('responsive-embeds');
    add_theme_support('title-tag');
    add_theme_support('wp-block-styles');

    add_editor_style('assets/css/foundation.css');
}
add_action('after_setup_theme', __NAMESPACE__ . '\\setup');
