<?php
/**
 * Optional horizontal presentation for the native Gallery block.
 *
 * @package JanssenBase
 */

declare(strict_types=1);

namespace Janssen\Base;

defined('ABSPATH') || exit;

/** Register the style in the editor without changing native lightbox settings. */
function register_gallery_carousel(): void
{
    $relative_path = 'assets/css/carousel.css';
    $path = get_template_directory() . '/' . $relative_path;

    register_block_style('core/gallery', [
        'name' => 'janssen-carousel',
        'label' => __('Carousel', 'janssen-base'),
    ]);

    wp_enqueue_block_style('core/gallery', [
        'handle' => 'janssen-base-carousel',
        'src' => get_template_directory_uri() . '/' . $relative_path,
        'path' => $path,
        'ver' => (string) filemtime($path),
    ]);

    wp_register_script(
        'janssen-base-carousel',
        get_template_directory_uri() . '/assets/js/carousel.js',
        [],
        (string) filemtime(get_template_directory() . '/assets/js/carousel.js'),
        ['in_footer' => true, 'strategy' => 'defer']
    );
}
add_action('init', __NAMESPACE__ . '\\register_gallery_carousel');

/** WordPress 6.6 skips the editor hook when loading separate core block styles. */
function enqueue_carousel_editor_style(): void
{
    if (!is_admin()) {
        return;
    }

    wp_enqueue_style(
        'janssen-base-carousel',
        get_template_directory_uri() . '/assets/css/carousel.css',
        [],
        (string) filemtime(get_template_directory() . '/assets/css/carousel.css')
    );
}
add_action('enqueue_block_assets', __NAMESPACE__ . '\\enqueue_carousel_editor_style');

/**
 * Add controls only to explicitly opted-in, nested-image galleries.
 * Native attributes, image links, captions and lightbox directives survive.
 *
 * @param string $content Rendered gallery.
 * @param array  $block   Parsed block.
 */
function render_gallery_carousel(string $content, array $block): string
{
    $classes = preg_split('/\s+/', (string) ($block['attrs']['className'] ?? '')) ?: [];
    if (!in_array('is-style-janssen-carousel', $classes, true)
        || is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) {
        return $content;
    }

    $html = new \WP_HTML_Tag_Processor($content);
    if (!$html->next_tag(['tag_name' => 'FIGURE', 'class_name' => 'wp-block-gallery'])
        || !$html->has_class('has-nested-images')) {
        return $content;
    }

    $existing_id = $html->get_attribute('id');
    $id = is_string($existing_id) && $existing_id !== '' ? $existing_id : wp_unique_id('janssen-carousel-');
    $alignment = '';
    foreach (['alignwide', 'alignfull', 'alignleft', 'alignright', 'aligncenter'] as $class) {
        if ($html->has_class($class)) {
            $alignment = ' ' . $class;
            $html->remove_class($class);
            break;
        }
    }
    $html->set_attribute('id', $id);
    $html->set_attribute('data-jb-carousel-track', '');
    if ($html->get_attribute('tabindex') === null) {
        $html->set_attribute('tabindex', '0');
    }
    if ($html->get_attribute('aria-label') === null && $html->get_attribute('aria-labelledby') === null) {
        $html->set_attribute('aria-label', __('Image gallery', 'janssen-base'));
    }
    if ($html->get_attribute('role') === null) {
        $html->set_attribute('role', 'group');
    }
    if ($html->get_attribute('aria-roledescription') === null) {
        $html->set_attribute('aria-roledescription', __('carousel', 'janssen-base'));
    }

    while ($html->next_tag(['tag_name' => 'FIGURE', 'class_name' => 'wp-block-image'])) {
        $html->set_attribute('data-jb-carousel-item', '');
    }

    wp_enqueue_script('janssen-base-carousel');
    $controls = sprintf(
        '<div class="jb-carousel__controls" data-jb-carousel-controls hidden>'
        . '<button type="button" data-jb-carousel-previous aria-controls="%1$s" aria-label="%2$s"><span aria-hidden="true">←</span></button>'
        . '<span data-jb-carousel-count aria-hidden="true"></span>'
        . '<button type="button" data-jb-carousel-next aria-controls="%1$s" aria-label="%3$s"><span aria-hidden="true">→</span></button>'
        . '</div><span class="screen-reader-text" data-jb-carousel-status aria-live="polite" aria-atomic="true"></span>',
        esc_attr($id),
        esc_attr__('Previous image', 'janssen-base'),
        esc_attr__('Next image', 'janssen-base')
    );

    return '<div class="jb-carousel' . $alignment . '" data-jb-carousel>'
        . $html->get_updated_html() . $controls . '</div>';
}
add_filter('render_block_core/gallery', __NAMESPACE__ . '\\render_gallery_carousel', 20, 2);
