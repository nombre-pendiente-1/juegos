<?php
namespace NextArc\SinFiltro;

defined('ABSPATH') || exit;

const BANK = 'nag_sin_filtro_bank';

function plain($text, int $max, string $field): string {
    if (!is_string($text) || !preg_match('/[\p{L}\p{N}\p{P}\p{S}]/u', $text) ||
        mb_strlen($text) > $max || wp_strip_all_tags($text) !== $text || preg_match('/[[:cntrl:]]/', $text)) {
        throw new \InvalidArgumentException("$field requiere texto sin etiquetas de hasta $max caracteres.");
    }
    return trim($text);
}

function parse_bank(string $json): array {
    $bank = json_decode($json, true, 8);
    $rounds = $bank['rounds'] ?? null;
    if (strlen($json) > 1048576 || ($bank['version'] ?? null) !== 1 || !is_array($rounds)
        || !array_is_list($rounds) || !$rounds || count($rounds) > 50) {
        throw new \InvalidArgumentException('Usa un JSON versión 1 con 1–50 rondas y máximo 1 MiB.');
    }
    $out = ['version' => 1, 'rounds' => []];
    $seen = [];
    foreach ($rounds as $round) {
        $title = plain($round['title'] ?? null, 60, 'El título');
        $items = $round['questions'] ?? null;
        if (!is_array($items) || !array_is_list($items) || !$items || count($items) > 100) {
            throw new \InvalidArgumentException("$title debe tener entre 1 y 100 preguntas.");
        }
        $questions = [];
        foreach ($items as $item) {
            $text = plain($item, 300, "Cada pregunta de $title");
            $key = mb_strtolower($text);
            if (isset($seen[$key])) {
                throw new \InvalidArgumentException("Pregunta repetida en $title: $text");
            }
            $seen[$key] = true;
            $questions[] = $text;
        }
        $out['rounds'][] = compact('title', 'questions');
    }
    return $out;
}

function bank(): array {
    $saved = get_option(BANK);
    if ($saved === false) {
        $saved = parse_bank(file_get_contents(__DIR__ . '/questions.json'));
        add_option(BANK, $saved, '', false);
    }
    return $saved;
}

function modes(array $bank): array {
    $modes = [];
    $total = 0;
    foreach ($bank['rounds'] as $i => $round) {
        $count = count($round['questions']);
        $total += $count;
        $modes['round-' . ($i + 1)] = $round['title'] . " · $count";
    }
    $modes['random'] = 'Aleatoria · ' . min(10, $total);
    $modes['all'] = "Completa · $total";
    return $modes;
}

function snapshot(array $args): array {
    $bank = bank();
    $mode = $args['mode'] ?? 'round-1';
    $seconds = $args['seconds'] ?? 40;
    $voting = $args['voting'] ?? 20;
    $choices = modes($bank);
    if (!is_string($mode) || !isset($choices[$mode]) || !is_int($seconds) || !is_int($voting)
        || min($seconds, $voting) < 5 || max($seconds, $voting) > 180) {
        throw new \InvalidArgumentException('Elige una ronda y tiempos enteros de 5 a 180 segundos.');
    }
    $questions = [];
    foreach ($bank['rounds'] as $i => $r) {
        if ($mode === 'round-' . ($i + 1) || in_array($mode, ['random', 'all'], true)) {
            foreach ($r['questions'] as $j => $prompt) {
                $questions[] = ['id' => "$i-$j", 'text' => $prompt];
            }
        }
    }
    if ($mode === 'random') {
        shuffle($questions);
        $questions = array_slice($questions, 0, 10);
    }
    return compact('mode', 'questions', 'seconds', 'voting') +
        ['title' => 'Sin Filtro', 'label' => $choices[$mode], 'carry' => []];
}

add_action('admin_menu', static function () {
    add_submenu_page('edit.php?post_type=nag_quiz', 'Sin Filtro', 'Sin Filtro', 'nag_host', 'nag-sin-filtro', __NAMESPACE__ . '\\editor');
});

function editor(): void {
    if (!current_user_can('nag_host')) {
        wp_die('Acceso denegado.');
    }
    $bank = bank();
    if (isset($_POST['nag_bank'])) {
        check_admin_referer('nag_save_bank');
        try {
            $new = parse_bank(wp_unslash((string) $_POST['nag_bank']));
            if ($new !== $bank && !update_option(BANK, $new, false)) {
                throw new \RuntimeException('No se pudo guardar el banco.');
            }
            $bank = $new;
            echo '<div class="notice notice-success"><p>Banco actualizado para las próximas partidas.</p></div>';
        } catch (\Exception $e) {
            echo '<div class="notice notice-error"><p>' . esc_html($e->getMessage()) . '</p></div>';
        }
    }
    wp_enqueue_script('nag-bank', plugins_url('editor.js', __FILE__), [], filemtime(__DIR__ . '/editor.js'), true);
    ?>
    <div class="wrap">
        <h1>Sin Filtro · Banco de preguntas</h1>
        <p>Una pregunta por línea. Corta y pega líneas para cambiar su orden o pasarlas a otra ronda. Guarda para aplicar los cambios.</p>
        <form method="post" id="nag-bank-form">
            <?php wp_nonce_field('nag_save_bank'); ?>
            <textarea hidden name="nag_bank" id="nag-bank"><?php echo esc_textarea(wp_json_encode($bank)); ?></textarea>
            <label>Importar JSON <input type="file" id="nag-import" accept=".json"></label>
            <button type="button" class="button" id="nag-export">Exportar JSON</button>
            <p role="alert" id="nag-bank-message"></p>
            <div id="nag-rounds"></div>
            <button type="button" class="button" id="nag-add">Añadir ronda</button>
            <?php submit_button('Guardar banco'); ?>
        </form>
    </div>
    <?php
}
