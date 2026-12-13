<?php
namespace NextArc;

PHP_SAPI === 'cli' || exit;
define('DISABLE_WP_CRON', true);
require getcwd() . '/wp-load.php';
function check_sf($valid, string $label): void {
    if (!$valid) {
        throw new \Exception($label);
    }
}
function reject_sf(callable $fn): void {
    try {
        $fn();
    } catch (\InvalidArgumentException | \RuntimeException $e) {
        if ($e->getCode() < 500) {
            return;
        }
        throw $e;
    }
    throw new \Exception('Expected rejection');
}
global $wpdb;
check_sf(wp_get_environment_type() === 'local' || wp_parse_url(home_url(), PHP_URL_HOST) === 'localhost', 'Local only');
$backup = SinFiltro\parse_bank(file_get_contents('docs/sin-filtro-questions.json'));
$prompts = array_merge(...array_column($backup['rounds'], 'questions'));
check_sf(count($prompts) === 40 && count(array_unique($prompts)) === 40, 'Unique prompts');
check_sf(count(SinFiltro\snapshot(['mode'=>'all'])['questions']) === 40, 'All');
check_sf(count(SinFiltro\snapshot(['mode'=>'random'])['questions']) === 10, 'Random');
$wpdb->query('START TRANSACTION');
try {
    $code = create_room(0, 0, ['game'=>'sin-filtro']);
    $room = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . table('rooms') . ' WHERE code=%s', $code));
    $now = time() * 1000;
    $people = [];
    $act = function ($action, $me=0, $args=[]) use ($room, &$people, &$now) {
        $round = rounds($room)[0] ?? null;
        command($action, $room, $round, $people, $me, $args + ['round_id'=>(int)($round->id ?? 0),
            'run_no'=>(int)$room->run_no, 'state'=>$room->state], $now);
        save_room($room, $action === 'restart');
    };
    $show = fn($me=0) => view($room, players($room->id), $me, $me ? 'player' : 'host', rounds($room), $now, '');
    $clock = function ($delta) use ($room, &$now) {
        $now += $delta;
        if (SinFiltro\advance_clock($room, rounds($room)[0], $now, true)) {
            save_room($room);
        }
    };
    for ($i = 1; $i <= 10; $i++) {
        $token = join_room($room, $people, "Invitado $i");
        $people = players($room->id);
        $ids[] = identify($people, $token);
        if ($i === 2) {
            reject_sf(fn() => $act('start'));
        }
    }
    $act('start');
    foreach (['', '   ', '<script>alert(1)</script>', str_repeat('x',151)] as $text) {
        reject_sf(fn() => $act('answer', $ids[0], ['text'=>$text]));
    }
    foreach ($ids as $id) {
        $act('answer', $id, ['text'=>'Igual']);
        if ($id === $ids[0]) {
            reject_sf(fn() => $act('answer', $id, ['text'=>'Otro']));
            check_sf(!str_contains(json_encode($show()), 'Igual'), 'Early text');
        }
    }
    $s = $show();
    check_sf($s['state'] === 'voting' && count($s['entries']) === 10 && !isset($s['entries'][0]['author']), 'Anonymous voting');
    $keys = [];
    foreach ($ids as $id) {
        $keys[] = array_values(array_filter($show($id)['entries'], fn($e) => $e['own']))[0]['key'];
    }
    reject_sf(fn() => $act('vote', $ids[0], ['option_id'=>$keys[0]]));
    foreach ($ids as $i=>$id) {
        $act('vote', $id, ['option_id'=>$keys[($i + 1) % 10]]);
        if (!$i) {
            reject_sf(fn() => $act('vote', $id, ['option_id'=>$keys[2]]));
            check_sf(!isset($show()['ranking']) && !isset($show()['entries'][0]['votes']), 'Partial votes');
        }
    }
    $s = $show();
    check_sf($s['state'] === 'results' && count(array_filter(array_column($s['entries'], 'winner'))) === 10, 'Tied winners');
    check_sf(array_sum(array_column($s['ranking'],'points')) === 1000 && !isset($s['entries'][0]['voters']), 'Points');
    $act('reveal',0,['visible'=>true]);
    check_sf(count($show()['entries'][0]['voters']) === 1, 'Reveal');
    $act('reveal',0,['visible'=>false]);
    $act('next');
    $act('answer', $ids[0], ['text'=>'Solo']);
    $clock(40000);
    check_sf($room->state === 'results' && $show()['entries'][0]['points'] === 0, 'Skip');
    $act('next');
    $act('answer', $ids[0], ['text'=>'A']);
    $act('answer', $ids[1], ['text'=>'B']);
    $clock(40000);
    check_sf($room->state === 'voting' && identify(players($room->id), $token) === $ids[9], 'Reconnect');
    $act('vote',$ids[9],['option_id'=>$show()['entries'][0]['key']]);
    $clock(20000);
    check_sf($room->state === 'results' && $show()['ranking'][0]['points'] === 200, 'Non-author votes');
    for ($i=4; $i<=10; $i++) {
        $act('next');
        $clock(60000);
    }
    $act('next');
    check_sf($show()['state'] === 'finished' && count($show()['best']) === 11, 'Best ties');
    $act('restart',0,['mode'=>'round-2','keep'=>true]);
    check_sf($show()['mode'] === 'round-2' && $show()['size'] === 10, 'Same participants');
    $act('start');
    $clock(40000);
    check_sf($show()['ranking'][0]['points'] === 200, 'Carry');
    $act('finish');
    $act('restart',0,['mode'=>'round-3','keep'=>false]);
    $act('start');
    $clock(40000);
    check_sf($show()['ranking'][0]['points'] === 0, 'Reset');
    echo "OK Sin Filtro: bank, 10 participants, validation, privacy, ties, timers, carry/reset\n";
} finally {
    $wpdb->query('ROLLBACK');
}
