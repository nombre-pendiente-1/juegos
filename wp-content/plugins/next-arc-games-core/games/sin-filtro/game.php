<?php
namespace NextArc\SinFiltro;

use function NextArc\{table, ensure, written, votes, close_round};

defined('ABSPATH') || exit;

function answers(int $round): array {
    global $wpdb;
    $table = table('actions');
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT player_id,payload FROM $table WHERE round_id=%d AND action_key='answer'", $round
    ));
    $answers = [];
    foreach ($rows as $row) {
        $entry = json_decode($row->payload, true);
        $answers[$entry['key']] = ['author' => (int) $row->player_id, 'text' => $entry['text']];
    }
    // Random keys give all clients the same shuffle without exposing submission order.
    ksort($answers, SORT_STRING);
    return $answers;
}

function begin_vote(object $room, object $round, int $at, bool $persist): void {
    global $wpdb;
    if (count(answers((int) $round->id)) < 2) {
        if ($persist) {
            close_round($room, $round, $at, 'skipped');
        }
        $room->state = 'results';
        return;
    }
    $room->state = 'voting';
    $round->deadline = $at + json_decode($room->snapshot, true)['voting'] * 1000;
    if ($persist) {
        written($wpdb->update(table('rounds'), ['deadline' => $round->deadline], ['id' => $round->id]));
    }
}

// Anchor voting to the original deadline, even when every phone was asleep.
function advance_clock(object $room, object $round, int $now, bool $persist): bool {
    $changed = false;
    if ($room->state === 'answering' && $now >= $round->deadline) {
        begin_vote($room, $round, (int) $round->deadline, $persist);
        $changed = true;
    }
    if ($room->state === 'voting' && $now >= $round->deadline) {
        if ($persist) {
            close_round($room, $round, (int) $round->deadline, 'timeout');
        }
        if ($changed) {
            $room->revision++;
        }
        $room->state = 'results';
        $changed = true;
    }
    return $changed;
}

function play(string $action, object $room, ?object $round, int $me, array $args, int $now): void {
    global $wpdb;
    ensure($me && $round && in_array($me, json_decode($round->eligible_ids, true), true), 'No participas en esta pregunta.', 403);
    $id = (int) $round->id;
    $entries = answers($id);
    $eligible = count(json_decode($round->eligible_ids, true));
    if ($action === 'answer') {
        $text = plain($args['text'] ?? null, 150, 'Tu respuesta');
        foreach ($entries as $entry) {
            if ($entry['author'] === $me) {
                ensure($entry['text'] === $text, 'Ya enviaste tu respuesta.');
                return;
            }
        }
        ensure($room->state === 'answering' && $now < $round->deadline, 'El tiempo para responder terminó.');
        $payload = wp_json_encode(['key' => bin2hex(random_bytes(16)), 'text' => $text]);
        $last = count($entries) + 1 === $eligible;
    } else {
        $payload = $args['option_id'] ?? null;
        ensure($room->state === 'voting' || $room->state === 'results', 'No hay votación abierta.');
        ensure(is_string($payload) && isset($entries[$payload]), 'Respuesta no válida.', 400);
        ensure($entries[$payload]['author'] !== $me, 'No puedes votar por tu respuesta.', 403);
        $ballots = votes($id);
        if (isset($ballots[$me])) {
            ensure($ballots[$me] === $payload, 'Ya votaste.');
            return;
        }
        ensure($room->state === 'voting' && $now < $round->deadline, 'La votación terminó.');
        $last = count($ballots) + 1 === $eligible;
    }
    written($wpdb->insert(table('actions'), [
        'round_id' => $id, 'player_id' => $me, 'action_key' => $action,
        'payload' => $payload, 'created_at' => $now,
    ]));
    if ($last) {
        if ($action === 'answer') {
            begin_vote($room, $round, $now, true);
        } else {
            close_round($room, $round, $now, 'all');
        }
    }
}

// Aggregate the current run in one query. Votes refer to opaque keys, never to names.
function scores(object $room, array $doc): array {
    global $wpdb;
    $actions = table('actions');
    $rounds = table('rounds');
    $rows = $wpdb->get_results($wpdb->prepare(
        "SELECT a.round_id,a.player_id,a.action_key,a.payload FROM $actions a
        JOIN $rounds r ON r.id=a.round_id WHERE r.room_id=%d AND r.run_no=%d",
        $room->id, $room->run_no
    ));
    $entries = $counts = [];
    foreach ($rows as $row) {
        if ($row->action_key === 'answer') {
            $a = json_decode($row->payload, true);
            $entries[$a['key']] = ['id' => (int) $row->player_id, 'text' => $a['text']];
        } else {
            $counts[$row->payload] = ($counts[$row->payload] ?? 0) + 1;
        }
    }
    $points = $doc['carry'];
    $best = $doc['best'] ?? [];
    $max = $best[0]['votes'] ?? 0;
    foreach ($counts as $key => $n) {
        $entry = $entries[$key];
        $id = $entry['id'];
        $points[$id] = ($points[$id] ?? 0) + $n * 100;
        if ($n >= $max) {
            if ($n > $max) {
                $best = [];
                $max = $n;
            }
            $best[] = $entry + ['votes' => $n];
        }
    }
    return [$points, $best];
}

function restart(object $room, array $doc, array $args): array {
    $next = snapshot($args);
    if (($args['keep'] ?? false) === true) {
        [$next['carry'], $next['best']] = scores($room, $doc);
    }
    return $next;
}

function project(object $room, ?object $round, array $doc, array $names, int $me): array {
    $out = ['label' => $doc['label'], 'mode' => $doc['mode'], 'voting' => $doc['voting']];
    if (!$round) {
        return $out;
    }
    $state = $room->state;
    if ($state === 'results' || $state === 'finished') {
        [$scores, $best] = scores($room, $doc);
        $ranking = [];
        foreach ($names as $id => $alias) {
            $ranking[] = ['alias' => $alias, 'points' => $scores[$id] ?? 0];
        }
        usort($ranking, static fn($a, $b) => $b['points'] <=> $a['points']);
        $out['ranking'] = $ranking;
        if ($state === 'finished') {
            $out['best'] = array_map(static fn($entry) => [
                'author' => $names[$entry['id']], 'text' => $entry['text'], 'votes' => $entry['votes'],
            ], $best);
            return $out;
        }
    }
    $out['prompt'] = $doc['questions'][$room->round_no - 1]['text'];
    $entries = answers((int) $round->id);
    if ($state === 'answering') {
        return $out + ['count' => count($entries), 'sent' => in_array($me, array_column($entries, 'author'), true)];
    }
    $ballots = votes((int) $round->id);
    $out['entries'] = [];
    if ($state === 'voting') {
        $out['voted'] = isset($ballots[$me]);
        foreach ($entries as $key => $entry) {
            $out['entries'][] = ['key' => $key, 'text' => $entry['text'], 'own' => $entry['author'] === $me];
        }
        return $out;
    }
    $counts = array_count_values($ballots);
    $max = $counts ? max($counts) : 0;
    $out['revealed'] = (bool) $round->revealed;
    foreach ($entries as $key => $entry) {
        $n = $counts[$key] ?? 0;
        $result = ['text' => $entry['text'], 'author' => $names[$entry['author']],
            'votes' => $n, 'points' => $n * 100, 'winner' => $n > 0 && $n === $max];
        if ($out['revealed']) {
            $result['voters'] = array_values(array_intersect_key($names, array_flip(array_keys($ballots, $key, true))));
        }
        $out['entries'][] = $result;
    }
    return $out;
}
