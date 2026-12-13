<?php
namespace NextArc\Poll;

defined('ABSPATH') || exit;

function snapshot(int $id): array {
    if (get_post_type($id) !== 'nag_quiz' || get_post_status($id) !== 'publish') {
        throw new \InvalidArgumentException('Elige un cuestionario publicado.');
    }
    return mix(['title' => get_the_title($id)] + parse(get_post_meta($id, '_nag_poll', true)));
}

function mix(array $doc): array {
    if ($doc['shuffleQuestions']) {
        shuffle($doc['questions']);
    }
    if ($doc['shuffleOptions']) {
        foreach ($doc['questions'] as &$q) {
            shuffle($q['options']);
        }
    }
    return $doc;
}

function question(array $doc, int $number): array {
    $q = $doc['questions'][$number - 1];
    $image = $q['imageId'] ?? 0;
    if ($image && get_post_status($image) === 'publish') {
        $q['image'] = wp_get_attachment_image_url($image, 'large');
        $q['alt'] = get_post_meta($image, '_wp_attachment_image_alt', true);
    }
    unset($q['imageId']);
    return $q;
}

function project(array $q, array $votes, array $players, bool $closed, bool $reveal, int $me, bool $host = false): array {
    $q['type'] ??= 'poll';
    $correct = $q['correctOptionId'] ?? null;
    unset($q['correctOptionId']);
    $q['count'] = count($votes);
    $q['mine'] = $votes[$me] ?? null;
    if (!$closed) {
        return $q;
    }
    if ($q['type'] === 'flash') {
        $q['correctOptionId'] = $correct;
        if ($me) {
            $q['outcome'] = outcome($q['mine'], $correct);
        }
        if ($host) {
            $q['groups'] = ['right' => [], 'wrong' => [], 'absent' => []];
            foreach ($players as $id => $alias) {
                $q['groups'][outcome($votes[$id] ?? null, $correct)][] = $alias;
            }
        }
        return $q;
    }
    $counts = array_count_values($votes);
    $max = $counts ? max($counts) : 0;
    foreach ($q['options'] as &$o) {
        $n = $counts[$o['id']] ?? 0;
        $o['votes'] = $n;
        $o['percent'] = $votes ? round(100 * $n / count($votes), 1) : 0;
        $o['winner'] = $n > 0 && $n === $max;
        if ($reveal) {
            $o['names'] = array_values(array_intersect_key($players, array_flip(array_keys($votes, $o['id'], true))));
        }
    }
    return $q;
}

function outcome(?string $vote, string $correct): string {
    return $vote === null ? 'absent' : ($vote === $correct ? 'right' : 'wrong');
}
