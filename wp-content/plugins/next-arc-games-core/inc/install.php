<?php
namespace NextArc;

defined('ABSPATH') || exit;

function table(string $name): string {
    global $wpdb;
    return $wpdb->prefix . 'nag_' . $name;
}

function install(): void {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $tables = [
        'rooms' => "code char(6) NOT NULL,
host_user_id bigint unsigned NOT NULL,
game_key varchar(32) NOT NULL,
quiz_id bigint unsigned NOT NULL,
snapshot longtext NOT NULL,
state varchar(16) NOT NULL,
run_no int unsigned NOT NULL DEFAULT 1,
round_no int unsigned NOT NULL DEFAULT 0,
revision bigint unsigned NOT NULL DEFAULT 1,
expires_at bigint unsigned NOT NULL,
UNIQUE KEY code (code),
KEY expires_at (expires_at)",
        'players' => "room_id bigint unsigned NOT NULL,
alias varchar(80) NOT NULL,
alias_key varchar(80) NOT NULL,
token_hash char(64) NOT NULL,
joined_at bigint unsigned NOT NULL,
seen_at bigint unsigned NOT NULL,
UNIQUE KEY nickname (room_id,alias_key),
UNIQUE KEY session_hash (room_id,token_hash)",
        'rounds' => "room_id bigint unsigned NOT NULL,
run_no int unsigned NOT NULL,
position int unsigned NOT NULL,
question_id varchar(64) NOT NULL,
option_order text NOT NULL,
eligible_ids text NOT NULL,
opened_at bigint unsigned NOT NULL,
deadline bigint unsigned NOT NULL,
closed_at bigint unsigned DEFAULT NULL,
reason varchar(16) DEFAULT NULL,
revealed tinyint NOT NULL DEFAULT 0,
UNIQUE KEY sequence_no (room_id,run_no,position)",
        'actions' => "round_id bigint unsigned NOT NULL,
player_id bigint unsigned NOT NULL,
action_key varchar(32) NOT NULL,
payload text NOT NULL,
created_at bigint unsigned NOT NULL,
UNIQUE KEY once_only (round_id,player_id,action_key)"
    ];
    foreach ($tables as $name => $columns) {
        $table = table($name);
        dbDelta("CREATE TABLE $table (
id bigint unsigned NOT NULL AUTO_INCREMENT,
$columns,
PRIMARY KEY  (id)
) ENGINE=InnoDB {$wpdb->get_charset_collate()};");
        if ($wpdb->last_error) {
            wp_die('No fue posible preparar las tablas de Next Arc Games.');
        }
    }
    get_role('administrator')->add_cap('nag_host');
    if (!wp_next_scheduled('nag_cleanup')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'nag_cleanup');
    }
    update_option('nag_schema', '1');
}

add_action('nag_cleanup', static function () {
    global $wpdb;
    $rooms = table('rooms');
    $ids = $wpdb->get_col($wpdb->prepare("SELECT id FROM $rooms WHERE expires_at <= %d LIMIT 100", time()));
    foreach ($ids as $id) {
        purge_expired_room((int) $id);
    }
});

function purge_expired_room(int $id): void {
    global $wpdb;
    $rooms = table('rooms');
    $players = table('players');
    $rounds = table('rounds');
    $actions = table('actions');
    $wpdb->query($wpdb->prepare("DELETE r,p,q,a FROM $rooms r
            LEFT JOIN $players p ON p.room_id=r.id
            LEFT JOIN $rounds q ON q.room_id=r.id
            LEFT JOIN $actions a ON a.round_id=q.id
            WHERE r.id=%d AND r.expires_at<=%d", $id, time()));
}
