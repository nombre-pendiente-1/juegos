<?php
/**
 * Run from the Local WP root: php wp-content/plugins/next-arc-games-core/tests/local.php QUIZ_ID [MIXED_ID]
 * Requires the published five-question demo. No WordPress account is used.
 */
namespace NextArc;

PHP_SAPI === 'cli' || exit;
define('DISABLE_WP_CRON', true);
require getcwd() . '/wp-load.php';

function verify($condition, string $label): void {
    if (!$condition) {
        throw new \Exception($label);
    }
}

global $wpdb;
verify(wp_get_environment_type() === 'local' || wp_parse_url(home_url(), PHP_URL_HOST) === 'localhost', 'Local only');
$quiz = (int) ($argv[1] ?? 0);
verify(count(Poll\snapshot($quiz)['questions']) === 5, 'Select the five-question demo.');
$table = table('rooms');
$wpdb->query('START TRANSACTION');
try {
    $code = create_room(0, $quiz);
    $room = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE code=%s", $code));
    foreach (['Luna', 'Sol'] as $alias) {
        $tokens[] = join_room($room, players($room->id), $alias);
    }
    $people = players($room->id);
    $ids = array_keys($people);
    verify(identify($people, $tokens[1]) === $ids[1] && !identify($people, 'invalid'), 'Session');
    $now = time() * 1000;
    $act = function ($action, $player = 0, $option = 'a') use ($room, $people, &$now) {
        $round = rounds($room)[0] ?? null;
        command($action, $room, $round, $people, $player, [
            'option_id' => $option, 'round_id' => (int) ($round->id ?? 0),
            'state' => $room->state, 'run_no' => (int) $room->run_no,
        ], $now);
        save_room($room, $action === 'restart');
    };
    $conflict = static function ($callback) {
        try {
            $callback();
            throw new \Exception('Expected conflict');
        } catch (\RuntimeException $e) {
            verify($e->getCode() === 409, 'Conflict');
        }
    };
    $source = isset($argv[2]) ? get_post_meta((int) $argv[2], '_nag_poll', true) : file_get_contents('docs/la-funa-demo.json');
    $demo = Poll\parse($source);
    verify(array_column($demo['questions'], 'type') === ['poll','flash','poll','flash','poll'], 'Mixed import');
    unset($demo['seconds']);
    verify(Poll\parse(wp_json_encode($demo))['seconds'] === 10, 'Default duration');
    foreach ([null, 'unknown', ['a','b']] as $invalid) {
        $bad = $demo;
        $bad['questions'][1]['correctOptionId'] = $invalid;
        try {
            Poll\parse(wp_json_encode($bad));
            throw new \Exception('Invalid flash accepted');
        } catch (\InvalidArgumentException $e) {}
    }
    $act('start');
    $conflict(fn() => join_room($room, $people, 'Extra'));
    for ($i = 1; $i <= 5; $i++) {
        $act('vote', $ids[0]);
        $act('vote', $ids[0]);
        $conflict(fn() => $act('vote', $ids[0], 'b'));
        $act('vote', $ids[1], 'b');
        $show = fn() => view($room, $people, 0, 'host', rounds($room), $now, '')['questions'][0];
        $q = $show();
        verify($room->state === 'results' && $q['count'] === 2 && $q['options'][1]['percent'] == 50 &&
            count(array_filter(array_column($q['options'], 'winner'))) === 2, 'Tie');
        verify(!isset($q['options'][0]['names']), 'Privacy');
        if ($i === 1) {
            $act('reveal');
            verify($show()['options'][0]['names'] === ['Luna'], 'Reveal');
            $current = rounds($room)[0];
            command('reveal', $room, $current, $people, 0, ['run_no'=>1, 'round_id'=>(int)$current->id,
                'state'=>'results', 'visible'=>false], $now);
            verify(!isset($show()['options'][0]['names']), 'Hide');
        }
        $act('next');
    }
    verify($room->state === 'finished' && count(rounds($room, true)) === 5, 'Summary');
    $act('restart');
    $act('start');
    $now += 20000;
    $conflict(fn() => $act('vote', $ids[0]));
    $act('finish');
    verify($show()['count'] === 0, 'Empty round');
    $act('restart');
    $demo['title'] = 'Mixed';
    $demo['seconds'] = 10;
    $room->snapshot = wp_json_encode($demo);
    $act('start');
    $act('vote', $ids[0]);
    $act('vote', $ids[1]);
    $act('next');
    $project = fn($role, $me = 0) => view($room, $people, $me, $role, rounds($room), $now, '')['questions'][0];
    $act('vote', $ids[0], 'b');
    foreach (['host', 'player'] as $role) {
        $open = $project($role, $role === 'player' ? $ids[0] : 0);
        verify($open['type'] === 'flash' && !array_intersect(['correctOptionId','outcome','groups'], array_keys($open)), 'Hidden key');
    }
    $act('vote', $ids[1], 'a');
    $flash = $project('host');
    verify($flash['correctOptionId'] === 'b' && $flash['groups'] === [
        'right'=>['Luna'], 'wrong'=>['Sol'], 'absent'=>[],
    ], 'Host groups');
    verify($project('player', $ids[0])['outcome'] === 'right' &&
        $project('player', $ids[1])['outcome'] === 'wrong' && !isset($project('player', $ids[0])['groups']), 'Player feedback');
    $conflict(fn() => $act('reveal'));
    $act('next');
    verify($project('host')['type'] === 'poll', 'Back to poll');
    $act('vote', $ids[0]);
    $act('vote', $ids[1]);
    $act('next');
    $act('vote', $ids[1]);
    $now += 10000;
    $conflict(fn() => $act('vote', $ids[0]));
    $act('finish');
    verify($project('host')['groups']['absent'] === ['Luna'] &&
        $project('player', $ids[0])['outcome'] === 'absent', 'Absent');
    $summary = view($room, $people, 0, 'host', rounds($room, true), $now, '');
    verify($summary['questions'][1]['groups'] === $flash['groups'], 'Mixed summary');
    $act('restart');
    for ($i = 3; $i <= 20; $i++) {
        join_room($room, players($room->id), 'Invitado ' . $i);
    }
    $conflict(fn() => join_room($room, players($room->id), 'Extra'));
    purge_expired_room((int) $room->id);
    verify(count(players($room->id)) === 20, 'Keep active rooms');
    $wpdb->update($table, ['expires_at' => 1], ['id' => $room->id]);
    purge_expired_room((int) $room->id);
    verify(!players($room->id) && !$wpdb->get_var($wpdb->prepare(
        'SELECT id FROM ' . table('rounds') . ' WHERE room_id=%d', $room->id
    )), 'Expired fixture');
    echo "OK · poll + flash, scoped purge, 5 rounds, sessions, duplicates, ties, privacy, reveal, timeout, restart, 20 places\n";
} finally {
    $wpdb->query('ROLLBACK');
}
