<?php
/**
 * Plugin Name: Next Arc Games Core
 * Version: 0.1.0
 * Author: Next Arc
 * Requires PHP: 8.1
 * Text Domain: next-arc-games-core
 */
declare(strict_types=1);

namespace NextArc;

defined('ABSPATH') || exit;

require_once __DIR__ . '/inc/install.php';
register_activation_hook(__FILE__, __NAMESPACE__ . '\\install');
register_deactivation_hook(__FILE__, static function () {
    wp_clear_scheduled_hook('nag_cleanup');
});
add_action('plugins_loaded', static function () {
    if (get_option('nag_schema') !== '1') {
        install();
    }
});
require_once __DIR__ . '/games/poll/quiz.php';
require_once __DIR__ . '/games/poll/game.php';
require_once __DIR__ . '/inc/rooms.php';
require_once __DIR__ . '/inc/rest.php';
require_once __DIR__ . '/inc/client.php';
require_once __DIR__ . '/games/sin-filtro/bank.php';
require_once __DIR__ . '/games/sin-filtro/game.php';
