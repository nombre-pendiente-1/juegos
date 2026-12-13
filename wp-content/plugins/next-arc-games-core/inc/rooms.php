<?php
namespace NextArc;

defined('ABSPATH') || exit;

function ensure($ok, string $message = 'La sala cambió. Actualiza la pantalla.', int $status = 409): void {
    if (!$ok) {
        throw new \RuntimeException($message, $status);
    }
}

function written($result): void {
    ensure($result !== false, 'No se pudo guardar. Intenta otra vez.', 500);
}

function create_room(int $owner, int $quiz, array $args = []): string {
    global $wpdb;
    $game = $args['game'] ?? 'poll';
    ensure(in_array($game, ['poll', 'sin-filtro'], true), 'Juego inválido.', 400);
    $snapshot = $game === 'sin-filtro' ? SinFiltro\snapshot($args) : Poll\snapshot($quiz);
    $table = table('rooms');
    for ($i = 0; $i < 5; $i++) {
        $code = sprintf('%06d', random_int(0, 999999));
        $ok = $wpdb->insert($table, [
            'code' => $code, 'host_user_id' => $owner, 'game_key' => $game,
            'quiz_id' => $quiz, 'snapshot' => wp_json_encode($snapshot),
            'state' => 'lobby', 'expires_at' => time() + DAY_IN_SECONDS,
        ]);
        if ($ok) {
            return $code;
        }
        if (!$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE code=%s", $code))) {
            break;
        }
    }
    throw new \RuntimeException('No se pudo crear la sala.', 503);
}

function cookie_name(string $code): string {
    return 'nag_' . $code;
}

function players(int $room): array {
    global $wpdb;
    $table = table('players');
    return $wpdb->get_results($wpdb->prepare("SELECT id,alias,seen_at,token_hash FROM $table WHERE room_id=%d ORDER BY id", $room), OBJECT_K);
}

function identify(array $people, string $token): int {
    foreach ($people as $id => $person) {
        if (hash_equals($person->token_hash, hash('sha256', $token))) {
            return (int) $id;
        }
    }
    return 0;
}

function join_room(object $room, array $people, $alias): string {
    global $wpdb;
    ensure($room->state === 'lobby', 'La partida ya empezó.');
    ensure(count($people) < 20, 'La sala está llena.');
    $alias = is_string($alias) ? trim($alias) : '';
    ensure(preg_match("/^[\p{L}\p{N}][\p{L}\p{M}\p{N} ._'-]{0,23}$/uD", $alias),
        'Elige un apodo de 1 a 24 caracteres.', 400);
    $key = mb_strtolower(remove_accents($alias));
    $table = table('players');
    ensure(!$wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE room_id=%d AND alias_key=%s", $room->id, $key)),
        'Ya hay alguien con ese apodo.');
    $token = bin2hex(random_bytes(32));
    written($wpdb->insert($table, ['room_id' => $room->id, 'alias' => $alias, 'alias_key' => $key,
        'token_hash' => hash('sha256', $token), 'joined_at' => time(), 'seen_at' => time()]));
    return $token;
}

function rounds(object $room, bool $all = false): array {
    global $wpdb;
    $table = table('rounds');
    $extra = $all ? '' : $wpdb->prepare(' AND position=%d', $room->round_no);
    return $wpdb->get_results($wpdb->prepare("SELECT * FROM $table WHERE room_id=%d AND run_no=%d", $room->id, $room->run_no)
        . $extra . ' ORDER BY position');
}

function votes(int $round): array {
    global $wpdb;
    $table = table('actions');
    $rows = $wpdb->get_results($wpdb->prepare("SELECT player_id,payload FROM $table WHERE round_id=%d AND action_key='vote'", $round));
    return array_column($rows, 'payload', 'player_id');
}

function open_round(object $room, array $people, array $doc, int $now): void {
    global $wpdb;
    ensure($people, 'Espera a que entre alguien.');
    $free = $room->game_key === 'sin-filtro';
    ensure(!$free || count($people) >= 3, 'Se necesitan al menos tres jugadores.');
    $q = $doc['questions'][$room->round_no++];
    written($wpdb->insert(table('rounds'), [
        'room_id' => $room->id, 'run_no' => $room->run_no, 'position' => $room->round_no,
        'question_id' => $q['id'], 'option_order' => wp_json_encode(array_column($q['options'] ?? [], 'id')),
        'eligible_ids' => wp_json_encode(array_keys($people)), 'opened_at' => $now,
        'deadline' => $now + $doc['seconds'] * 1000,
    ]));
    $room->state = $free ? 'answering' : 'open';
}

function close_round(object $room, object $round, int $now, string $reason): void {
    global $wpdb;
    written($wpdb->update(table('rounds'), ['closed_at' => $now, 'reason' => $reason], ['id' => $round->id]));
    $room->state = 'results';
}

function command(string $action, object $room, ?object $round, array $people, int $me, array $args, int $now): void {
    global $wpdb;
    $doc = json_decode($room->snapshot, true);
    $state = $room->state;
    $rid = (int) ($round->id ?? 0);
    ensure(($args['round_id'] ?? null) === $rid && ($args['run_no'] ?? null) === (int) $room->run_no);
    $free = $room->game_key === 'sin-filtro';
    if ($free && in_array($action, ['answer', 'vote'], true)) {
        SinFiltro\play($action, $room, $round, $me, $args, $now);
        return;
    }
    ensure($action !== 'answer', 'La sala no admite respuestas libres.', 400);
    if ($action === 'vote') {
        ensure($round && $me && in_array($me, json_decode($round->eligible_ids, true), true), 'No participas en esta ronda.', 403);
        $choice = $args['option_id'] ?? null;
        ensure(in_array($choice, json_decode($round->option_order, true), true), 'Opción inválida.', 400);
        $votes = votes($rid);
        if (isset($votes[$me])) {
            ensure($votes[$me] === $choice, 'Ya votaste.');
            return;
        }
        ensure($state === 'open' && $now < $round->deadline, 'La votación terminó.');
        written($wpdb->insert(table('actions'), ['round_id' => $rid, 'player_id' => $me,
            'action_key' => 'vote', 'payload' => $choice, 'created_at' => $now]));
        if (count($votes) + 1 === count($people)) {
            close_round($room, $round, $now, 'all');
        }
        return;
    }
    ensure(($args['state'] ?? null) === $state);
    switch ($action) {
        case 'start':
            ensure($state === 'lobby');
            open_round($room, $people, $doc, $now);
            break;
        case 'next':
            ensure($state === 'results');
            if ($room->round_no == count($doc['questions'])) {
                $room->state = 'finished';
            } else {
                open_round($room, $people, $doc, $now);
            }
            break;
        case 'reveal':
            ensure($state === 'results');
            ensure($free || ($doc['questions'][$room->round_no - 1]['type'] ?? 'poll') === 'poll');
            $visible = $args['visible'] ?? true;
            ensure(is_bool($visible), 'Visibilidad inválida.', 400);
            written($wpdb->update(table('rounds'), ['revealed' => (int) $visible], ['id' => $rid]));
            break;
        case 'finish':
            ensure(in_array($state, ['open', 'results'], true));
            if ($state === 'open') {
                close_round($room, $round, $now, 'manual');
            }
            $room->state = 'finished';
            break;
        case 'restart':
            ensure($state === 'finished');
            $next = $free ? SinFiltro\restart($room, $doc, $args) : Poll\mix($doc);
            $room->state = 'lobby';
            $room->run_no++;
            $room->round_no = 0;
            $room->snapshot = wp_json_encode($next);
            break;
        default:
            ensure(false);
    }
}

function save_room(object $room, bool $update_snapshot = false): void {
    global $wpdb;
    $room->revision++;
    $data = [
        'state' => $room->state, 'run_no' => $room->run_no, 'round_no' => $room->round_no,
        'revision' => $room->revision,
    ];
    if ($update_snapshot) {
        $data['snapshot'] = $room->snapshot;
    }
    written($wpdb->update(table('rooms'), $data, ['id' => $room->id]));
}
