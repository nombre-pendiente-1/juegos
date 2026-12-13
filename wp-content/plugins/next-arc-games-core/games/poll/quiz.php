<?php
namespace NextArc\Poll;

defined('ABSPATH') || exit;

function check($valid, string $path): void {
    if (!$valid) {
        throw new \InvalidArgumentException("Revisa $path.");
    }
}

function label($value, string $path, int $max): string {
    check(is_string($value) && trim($value) !== '' && mb_strlen($value) <= $max &&
        wp_strip_all_tags($value) === $value && !preg_match('/[[:cntrl:]]/', $value), $path);
    return $value;
}

function item_id($id, array &$ids, string $path): string {
    check(is_string($id) && preg_match('/^[a-zA-Z0-9_-]{1,64}$/D', $id) && !isset($ids[$id]), $path);
    $ids[$id] = true;
    return $id;
}

function parse(string $json): array {
    check(strlen($json) <= 1048576, 'el tamaño (máximo 1 MiB)');
    $data = json_decode($json, true, 16);
    check(($data['version'] ?? null) === 1, 'version (1)');
    $seconds = $data['seconds'] ?? 10;
    check(is_int($seconds) && $seconds >= 5 && $seconds <= 120, 'seconds (5–120)');
    $out = ['version' => 1, 'seconds' => $seconds];
    foreach (['shuffleQuestions', 'shuffleOptions'] as $key) {
        $out[$key] = $data[$key] ?? false;
        check(is_bool($out[$key]), $key);
    }
    $items = $data['questions'] ?? null;
    check(is_array($items) && array_is_list($items) && count($items) && count($items) <= 100, 'questions (1–100)');
    $ids = [];
    foreach ($items as $i => $q) {
        $path = 'la pregunta ' . ($i + 1);
        $type = array_key_exists('type', (array) $q) ? $q['type'] : 'poll';
        check(in_array($type, ['poll', 'flash'], true), "$path, tipo");
        $question = [
            'type' => $type,
            'id' => item_id($q['id'] ?? null, $ids, "$path, id"),
            'text' => label($q['text'] ?? null, "$path, texto", 250),
        ];
        if (isset($q['imageId'])) {
            $image = $q['imageId'];
            check(is_int($image) && $image > 0 && wp_attachment_is_image($image) &&
                get_post_status($image) === 'publish' && wp_get_attachment_image_url($image, 'large'), "$path, imagen");
            $question['imageId'] = $image;
        }
        $options = $q['options'] ?? null;
        check(is_array($options) && array_is_list($options) && count($options) && count($options) <= 5, "$path, opciones (1–5)");
        $keys = [];
        foreach ($options as $j => $option) {
            $field = "$path, opción " . ($j + 1);
            $question['options'][] = [
                'id' => item_id($option['id'] ?? null, $keys, "$field, id"),
                'text' => label($option['text'] ?? null, $field, 100),
            ];
        }
        if ($type === 'flash') {
            $correct = $q['correctOptionId'] ?? null;
            check(is_string($correct) && isset($keys[$correct]), "$path, elige una única opción correcta");
            $question['correctOptionId'] = $correct;
        } else {
            check(!array_key_exists('correctOptionId', $q), "$path, una encuesta no admite respuesta correcta");
        }
        $out['questions'][] = $question;
    }
    return $out;
}

add_action('init', static function () {
    register_post_type('nag_quiz', [
        'label' => 'Cuestionarios', 'public' => false, 'show_ui' => true,
        'menu_icon' => 'dashicons-chart-bar', 'supports' => ['title'],
        'capabilities' => array_fill_keys(['edit_posts', 'edit_others_posts', 'publish_posts',
            'read_private_posts', 'delete_posts', 'create_posts', 'edit_published_posts',
            'delete_published_posts', 'delete_others_posts', 'edit_private_posts', 'delete_private_posts'], 'nag_host'),
        'map_meta_cap' => true,
    ]);
    register_post_meta('nag_quiz', '_nag_poll', ['single' => true, 'type' => 'string', 'show_in_rest' => false]);
});

function submitted(): array {
    check(current_user_can('nag_host') && wp_verify_nonce($_POST['nag_nonce'] ?? '', 'nag_edit'), 'los permisos o la sesión');
    return parse(wp_unslash((string) ($_POST['nag_doc'] ?? '')));
}

add_action('wp_ajax_nag_preview', static function () {
    try {
        wp_send_json_success(submitted());
    } catch (\InvalidArgumentException $e) {
        wp_send_json_error($e->getMessage());
    }
});

// Validate before WordPress changes either title or publication status.
add_filter('wp_insert_post_data', static function ($data, $post) {
    if ($data['post_type'] !== 'nag_quiz' || !isset($_POST['nag_doc']) || (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE)) {
        return $data;
    }
    try {
        check(current_user_can('edit_post', $post['ID']), 'los permisos');
        submitted();
    } catch (\InvalidArgumentException $e) {
        wp_die(esc_html($e->getMessage()), '', ['back_link' => true, 'response' => 400]);
    }
    return $data;
}, 10, 2);

add_action('save_post_nag_quiz', static function ($id) {
    if (isset($_POST['nag_doc']) && !(defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) && current_user_can('edit_post', $id)) {
        update_post_meta($id, '_nag_poll', wp_slash(wp_json_encode(submitted())));
    }
});

add_action('add_meta_boxes_nag_quiz', static function () {
    add_meta_box('nag_editor', 'Preguntas', static function ($post) {
        wp_enqueue_media();
        wp_enqueue_script('nag-editor', plugins_url('editor.js', __FILE__), [], filemtime(__DIR__ . '/editor.js'), true);
        wp_nonce_field('nag_edit', 'nag_nonce');
        ?>
        <textarea hidden id="nag_doc" name="nag_doc"><?php echo esc_textarea(get_post_meta($post->ID, '_nag_poll', true)); ?></textarea>
        <p><label>Importar JSON <input type="file" id="nag_import" accept=".json"></label></p>
        <div id="nag_preview" role="status"></div>
        <div id="nag_fields"></div>
        <?php
    }, 'nag_quiz', 'normal', 'high');
});
