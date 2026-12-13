<?php
declare(strict_types=1);

namespace NextArc\Theme;

defined('ABSPATH') || exit;

/** Only compare file contents when two MP3s have the same size. */
function audio_tracks(string $category): array {
    $path = '/assets/audio/' . $category . '/';
    $dir = get_stylesheet_directory() . $path;
    $groups = [];
    foreach (is_dir($dir) ? (scandir($dir) ?: []) : [] as $name) {
        if ($name[0] === '.' || strtolower(pathinfo($name, PATHINFO_EXTENSION)) !== 'mp3') {
            continue;
        }
        $file = $dir . $name;
        if (is_file($file) && is_readable($file) && filesize($file) > 0) {
            $groups[filesize($file)][] = $name;
        }
    }
    $tracks = [];
    foreach ($groups as $names) {
        $seen = [];
        foreach ($names as $name) {
            if (count($names) > 1) {
                $hash = hash_file('sha256', $dir . $name);
                if (isset($seen[$hash])) {
                    continue;
                }
                $seen[$hash] = true;
            }
            $tracks[] = get_stylesheet_directory_uri() . $path . rawurlencode($name);
        }
    }
    return $tracks;
}

add_filter('show_admin_bar', static fn($show) => is_front_page() ? false : $show);
add_action('wp_enqueue_scripts', static function () {
    if (!is_front_page() || !shortcode_exists('next_arc_games')) {
        return;
    }
    $base = get_stylesheet_directory_uri() . '/assets/';
    wp_enqueue_style('nag-ui', $base . 'game.css', ['janssen-base-foundation'], filemtime(__DIR__ . '/assets/game.css'));
    wp_enqueue_script('nag-invite', $base . 'invite.js', [], filemtime(__DIR__ . '/assets/invite.js'), true);
    wp_enqueue_script('nag-sin-filtro', $base . 'sin-filtro.js', [], filemtime(__DIR__ . '/assets/sin-filtro.js'), true);
    $dependencies = ['nag-client', 'nag-invite', 'nag-sin-filtro'];
    if (current_user_can('nag_host')) {
        wp_enqueue_script('nag-audio', $base . 'audio-manager.js', ['nag-client'], filemtime(__DIR__ . '/assets/audio-manager.js'), true);
        wp_add_inline_script('nag-audio', 'window.nagTracks=' . wp_json_encode([
            'lobby' => audio_tracks('lobby'),
            'general' => audio_tracks('general'),
            'victory' => audio_tracks('victory'),
        ], JSON_HEX_TAG) . ';', 'before');
        $dependencies[] = 'nag-audio';
    }
    wp_enqueue_script('nag-ui', $base . 'game.js', $dependencies, filemtime(__DIR__ . '/assets/game.js'), true);
}, 20);
