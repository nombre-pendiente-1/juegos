<?php
namespace NextArc;

defined('ABSPATH') || exit;

add_action('template_redirect', static function () {
    if (!is_front_page()) {
        return;
    }
    if (!defined('DONOTCACHEPAGE')) {
        define('DONOTCACHEPAGE', true);
    }
    nocache_headers();
    header('X-LiteSpeed-Cache-Control: no-cache');
    header('Referrer-Policy: same-origin');
    do_action('litespeed_control_set_nocache', 'Next Arc Games');
});

add_action('wp_enqueue_scripts', static function () {
    if (!is_front_page()) {
        return;
    }
    $file = dirname(__DIR__) . '/assets/client.js';
    wp_register_script('nag-client', plugins_url('assets/client.js', dirname(__DIR__) . '/next-arc-games-core.php'), [], filemtime($file), true);
    $host = current_user_can('nag_host');
    $config = [
        'api' => rest_url(API . '/rooms'),
        'home' => home_url('/'),
        'login' => wp_login_url(home_url('/#crear')),
        'host' => $host,
        'sfLogin' => wp_login_url(home_url('/#sin-filtro')),
        'nonce' => $host ? wp_create_nonce('wp_rest') : '',
        'quizzes' => [],
    ];
    if ($host) {
        foreach (get_posts(['post_type' => 'nag_quiz', 'post_status' => 'publish', 'numberposts' => -1]) as $quiz) {
            if (get_post_meta($quiz->ID, '_nag_poll', true)) {
                $config['quizzes'][] = ['id' => $quiz->ID, 'title' => $quiz->post_title];
            }
        }
        $config['modes'] = SinFiltro\modes(SinFiltro\bank());
        $config['bank'] = admin_url('edit.php?post_type=nag_quiz&page=nag-sin-filtro');
        $config['editor'] = admin_url('edit.php?post_type=nag_quiz');
    }
    wp_add_inline_script('nag-client', 'window.nagConfig=' . wp_json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . ';', 'before');
});

add_shortcode('next_arc_games', static function () {
    $view = locate_template('game.php');
    if (!$view) {
        return 'La vista de juego no está disponible.';
    }
    ob_start();
    require $view;
    return ob_get_clean();
});
