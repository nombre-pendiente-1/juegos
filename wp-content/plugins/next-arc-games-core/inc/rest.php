<?php
namespace NextArc;

defined('ABSPATH') || exit;

const API = 'next-arc-games/v1';

function authorize(\WP_REST_Request $req) {
    $host = $req->get_method() !== 'GET' && !in_array($req->get_url_params()['action'] ?? '', ['join', 'answer', 'vote'], true);
    if ($host && (!current_user_can('nag_host') || !wp_verify_nonce($req->get_header('X-WP-Nonce'), 'wp_rest'))) {
        return new \WP_Error('nag_host', 'Inicia sesión como anfitrión.', ['status' => 403]);
    }
    $origin = $req->get_header('origin');
    if (($origin && !is_allowed_origin($origin)) || $req->get_header('X-Next-Arc') !== '1' ||
        ($req->get_method() !== 'GET' && (!$origin || !$req->is_json_content_type()))) {
        return new \WP_Error('nag_origin', 'Solicitud no válida.', ['status' => 403]);
    }
    return true;
}

function is_allowed_origin(string $origin): bool {
    $url = wp_parse_url(home_url());
    return $origin === $url['scheme'] . '://' . $url['host'] . (isset($url['port']) ? ':' . $url['port'] : '');
}

add_action('rest_api_init', static function () {
    foreach (['' => 'POST', '/(?P<code>[0-9]{6})/(?P<action>state)' => 'GET',
        '/(?P<code>[0-9]{6})/(?P<action>join|start|answer|vote|reveal|finish|next|restart)' => 'POST'] as $suffix => $method) {
        register_rest_route(API, '/rooms' . $suffix, [
            'methods' => $method, 'permission_callback' => __NAMESPACE__ . '\\authorize',
            'callback' => __NAMESPACE__ . '\\dispatch',
        ]);
    }
});

add_filter('rest_post_dispatch', static function ($response, $server, $request) {
    if (str_starts_with($request->get_route(), '/' . API . '/')) {
        $response->header('Cache-Control', 'private, no-store, no-cache, must-revalidate, max-age=0');
        $response->header('X-LiteSpeed-Cache-Control', 'no-cache');
        if ($response->get_status() === 429) {
            $response->header('Retry-After', '60');
        }
    }
    return $response;
}, 10, 3);

function limit(string $scope, int $max): void {
    $key = 'nag_' . hash_hmac('sha256', $scope . ':' . intdiv(time(), 60) . ':' . ($_SERVER['REMOTE_ADDR'] ?? ''), wp_salt());
    $count = (int) get_transient($key);
    ensure($count < $max, 'Demasiados intentos. Espera un minuto.', 429);
    set_transient($key, $count + 1, 60);
}

function view(object $room, array $people, int $me, string $role, array $rounds, int $now, string $revision): array {
    $last = $rounds ? end($rounds) : null;
    $online = [];
    $names = [];
    foreach ($people as $id => $person) {
        $names[$id] = $person->alias;
        if ($person->seen_at >= time() - 35) {
            $online[] = $person->alias;
        }
    }
    $version = $room->revision . '.' . ($room->state === 'lobby' ? md5(wp_json_encode($online)) : '');
    $base = ['server_now' => $now, 'revision' => $version, 'deadline' => (int) ($last->deadline ?? 0)];
    if ($version === $revision) {
        return $base;
    }
    $doc = json_decode($room->snapshot, true);
    $out = $base + [
        'game' => $room->game_key, 'code' => $room->code, 'role' => $role, 'title' => $doc['title'], 'state' => $room->state,
        'size' => count($names), 'alias' => $names[$me] ?? '',
        'total' => count($doc['questions']), 'seconds' => $doc['seconds'],
        'number' => (int) $room->round_no, 'round_id' => (int) ($last->id ?? 0), 'run_no' => (int) $room->run_no,
    ];
    if ($room->state === 'lobby') {
        $out['players'] = array_values($names);
        $out['online'] = $online;
    }
    if ($room->game_key === 'sin-filtro') {
        return $out + SinFiltro\project($room, $last ?: null, $doc, $names, $me);
    }
    foreach ($rounds as $round) {
        $out['questions'][] = Poll\project(Poll\question($doc, (int) $round->position),
            votes((int) $round->id), $names, $room->state !== 'open', (bool) $round->revealed, $me, $role === 'host');
    }
    return $out;
}

function dispatch(\WP_REST_Request $req) {
    global $wpdb;
    $params = $req->get_url_params();
    $action = $params['action'] ?? 'create';
    $code = $params['code'] ?? '';
    $args = $req->get_json_params() ?: [];
    $read = $action === 'state';
    $transaction = false;
    try {
        ensure(is_array($args) && strlen($req->get_body()) < 2048, 'Datos inválidos.', 400);
        if ($action === 'create') {
            limit('create', 15);
            $quiz = ($args['game'] ?? '') === 'sin-filtro' ? 0 : ($args['quiz_id'] ?? null);
            ensure(is_int($quiz), 'Cuestionario inválido.', 400);
            return new \WP_REST_Response(['code' => create_room(get_current_user_id(), $quiz, $args)], 201);
        }
        if (in_array($action, ['vote','answer'], true)) {
            limit($action, 450);
        }
        if ($action === 'join') {
            limit('join', 60);
            limit('join' . $code, 40);
        }
        $table = table('rooms');
        written($wpdb->query($read ? 'START TRANSACTION WITH CONSISTENT SNAPSHOT' : 'START TRANSACTION'));
        $transaction = true;
        $room = $wpdb->get_row($wpdb->prepare("SELECT * FROM $table WHERE code=%s", $code) . ($read ? '' : ' FOR UPDATE'));
        $now = (int) floor(microtime(true) * 1000);
        ensure($room, 'No encontramos esa sala.', 404);
        ensure($room->expires_at > time(), 'Esta sala caducó.', 410);
        $people = players((int) $room->id);
        $cookie = cookie_name($code);
        $me = identify($people, (string) ($_COOKIE[$cookie] ?? ''));
        $role = $read ? $req->get_param('role') : match ($action) {
            'join', 'answer', 'vote' => 'player', default => 'host',
        };
        $allowed = match ($role) {
            'player' => $me || $action === 'join',
            'host' => current_user_can('nag_host') && get_current_user_id() === (int) $room->host_user_id,
            default => false,
        };
        ensure($allowed, 'No tienes acceso a esta sala.', 403);
        if ($role !== 'player') {
            $me = 0;
        }
        $rounds = $room->round_no ? rounds($room, $read && $room->state === 'finished' && $room->game_key === 'poll') : [];
        $last = $rounds ? end($rounds) : null;
        $expired = false;
        if ($room->game_key === 'sin-filtro' && $last) {
            $expired = SinFiltro\advance_clock($room, $last, $now, !$read);
        } elseif ($room->state === 'open' && $now >= $last->deadline) {
            $expired = true;
            if ($read) {
                $room->state = 'results';
            } else {
                close_round($room, $last, (int) $last->deadline, 'timeout');
            }
        }
        if ($expired) {
            if ($read) {
                $room->revision++;
            } else {
                save_room($room);
                // Persist timeout even if the submitted command is stale.
                written($wpdb->query('SAVEPOINT nag_closed'));
                $closed = true;
            }
        }
        $result = ['code' => $code];
        if ($read) {
            $result = view($room, $people, $me, $role, $rounds, $now, (string) $req->get_param('revision'));
        } elseif ($action === 'join') {
            if (!$me) {
                $newToken = join_room($room, $people, $args['alias'] ?? '');
                save_room($room);
            }
        } else {
            command($action, $room, $last, $people, $me, $args, $now);
            save_room($room, $action === 'restart');
        }
        written($wpdb->query('COMMIT'));
        $transaction = false;
        if (isset($newToken)) {
            setcookie($cookie, $newToken, ['expires' => (int) $room->expires_at, 'path' => '/',
                'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
        }
        if ($read && $me && $people[$me]->seen_at < time() - 12) {
            $wpdb->update(table('players'), ['seen_at' => time()], ['id' => $me]);
        }
        return $result;
    } catch (\Throwable $e) {
        if ($transaction) {
            if (isset($closed) && $e instanceof \RuntimeException && $e->getCode() < 500 &&
                $wpdb->query('ROLLBACK TO SAVEPOINT nag_closed') !== false) {
                $wpdb->query('COMMIT');
            } else {
                $wpdb->query('ROLLBACK');
            }
        }
        if ($read && in_array($e->getCode(), [403,404], true)) {
            try {
                limit('invalid_session', 60);
            } catch (\RuntimeException $limit) {
                $e = $limit;
            }
        }
        $status = $e instanceof \InvalidArgumentException ? 400 : (int) $e->getCode();
        if (!in_array($status, [400,403,404,409,410,429,503], true)) {
            error_log('Next Arc: ' . $e->getMessage());
            $status = 500;
        }
        return new \WP_Error('nag_' . $status, $status === 500 ? 'Error interno de la sala.' : $e->getMessage(), ['status' => $status]);
    }
}
