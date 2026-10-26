<?php
if (!defined('ABSPATH')) exit;

function vo_data_schedule_subjects() {
    global $wpdb;
    return $wpdb->get_results("SELECT id, subject_name FROM {$wpdb->prefix}vo_subjects ORDER BY subject_name", ARRAY_A) ?: [];
}

function vo_data_schedule_revision($year) {
    // Includes subjects because a result import may add/rename one after preview.
    return hash('sha256', wp_json_encode([vo_data_get_schedule($year, 0, false), vo_data_schedule_subjects()]));
}

function vo_data_schedule_mapping_key($row) {
    return $row['subject'] . ($row['profile'] !== '' ? ' / ' . $row['profile'] : '');
}

function vo_data_schedule_build_plan($rows, $year, $mode, $mapping = []) {
    $subjects = vo_data_schedule_subjects();
    $by_id = [];
    $by_name = [];
    foreach ($subjects as $subject) {
        $by_id[(int) $subject['id']] = $subject['subject_name'];
        $by_name[vo_data_schedule_normalize_name($subject['subject_name'])][] = (int) $subject['id'];
    }
    $existing = [];
    foreach (vo_data_get_schedule($year, 0, false) as $event) $existing[$event['event_key']] = $event;
    $plan = ['year' => $year, 'mode' => $mode, 'rows' => [], 'removed' => [], 'bindings' => [], 'counts' => ['created' => 0, 'updated' => 0, 'unchanged' => 0, 'removed' => 0]];
    $pending = [];
    foreach ($rows as $row) {
        $binding = vo_data_schedule_mapping_key($row);
        // Profiles normally belong to the base subject. If a separate result
        // subject exists, match its exact name; the preview also allows an override.
        $candidates = [];
        if ($row['profile'] !== '') $candidates[] = $row['subject'] . ' (' . $row['profile'] . ')';
        $candidates[] = $row['subject'];
        $subject_id = 0;
        $create_name = $row['profile'] !== '' ? $row['subject'] . ' (' . $row['profile'] . ')' : $row['subject'];
        $subject_name = $create_name;
        if (array_key_exists($binding, $mapping)) {
            if (!is_scalar($mapping[$binding]) || !preg_match('/^\d+$/D', (string) $mapping[$binding])) {
                return new WP_Error('schedule_mapping', 'Неверное сопоставление предметов.');
            }
            $subject_id = (int) $mapping[$binding];
            if ($subject_id && !isset($by_id[$subject_id])) return new WP_Error('schedule_mapping', 'Выбранный предмет больше не существует.');
        } else {
            foreach ($candidates as $candidate) {
                $matches = $by_name[vo_data_schedule_normalize_name($candidate)] ?? [];
                if (count($matches) > 1) return new WP_Error('schedule_mapping', "Несколько предметов соответствуют «{$candidate}». Уточните названия в файле.");
                if ($matches) { $subject_id = $matches[0]; break; }
            }
        }
        if ($subject_id) $subject_name = $by_id[$subject_id];
        if (!$subject_id) {
            $matches = $by_name[vo_data_schedule_normalize_name($subject_name)] ?? [];
            if (count($matches) === 1) { $subject_id = $matches[0]; $subject_name = $by_id[$subject_id]; }
        }
        // Reuse the same canonical name for new subjects within one workbook.
        $normalized = vo_data_schedule_normalize_name($subject_name);
        if (!$subject_id) {
            if (mb_strlen($subject_name) > 255) return new WP_Error('schedule_mapping', 'Название предмета вместе с профилем не должно превышать 255 символов.');
            if (isset($pending[$normalized])) $subject_name = $pending[$normalized];
            else $pending[$normalized] = $subject_name;
        }
        $plan['bindings'][$binding] = ['id' => $subject_id, 'name' => $subject_name, 'create_name' => $create_name];
        $row['subject_id'] = $subject_id;
        $row['subject_name'] = $subject_name;
        unset($row['subject']);
        $previous = $existing[$row['event_key']] ?? null;
        $changed = [];
        if ($previous) {
            foreach (vo_data_schedule_event_data($row, $year) as $field => $value) {
                if ((string) ($previous[$field] ?? '') !== (string) $value) $changed[] = $field;
            }
        }
        $row['change'] = !$previous ? 'created' : ($changed ? 'updated' : 'unchanged');
        $row['changed_fields'] = $changed;
        $row['previous'] = $previous;
        $plan['counts'][$row['change']]++;
        $plan['rows'][] = $row;
        unset($existing[$row['event_key']]);
    }
    if ($mode === 'replace') $plan['removed'] = array_values($existing);
    $plan['counts']['removed'] = count($plan['removed']);
    return $plan;
}

function vo_data_schedule_event_data($row, $year) {
    $data = ['academic_year' => $year, 'subject_id' => $row['subject_id']];
    foreach (vo_data_schedule_columns() as $field => $label) {
        if ($field !== 'subject') $data[$field] = $row[$field];
    }
    return $data;
}

function vo_data_schedule_save_plan($plan, $revision) {
    global $wpdb;
    if (!hash_equals(vo_data_schedule_revision($plan['year']), $revision)) {
        return new WP_Error('schedule_stale', 'Данные изменились после предпросмотра. Постройте предпросмотр заново.');
    }
    if ($wpdb->query('START TRANSACTION') === false) return new WP_Error('schedule_db', 'Не удалось начать сохранение.');
    try {
        $new_subjects = [];
        foreach ($plan['rows'] as $row) {
            if (!$row['subject_id']) {
                $name = $row['subject_name'];
                if (!isset($new_subjects[$name])) {
                    if ($wpdb->insert($wpdb->prefix . 'vo_subjects', ['subject_name' => $name]) === false) throw new RuntimeException('Не удалось создать предмет. Повторите предпросмотр.');
                    $new_subjects[$name] = (int) $wpdb->insert_id;
                }
                $row['subject_id'] = $new_subjects[$name];
            }
            if ($row['change'] === 'unchanged') continue;
            $data = vo_data_schedule_event_data($row, $plan['year']);
            $data['updated_at'] = current_time('mysql');
            if ($row['previous']) {
                $ok = $wpdb->update($wpdb->prefix . 'vo_schedule', $data, ['id' => $row['previous']['id']]);
            } else {
                $ok = $wpdb->insert($wpdb->prefix . 'vo_schedule', $data);
            }
            if ($ok === false) throw new RuntimeException('Не удалось сохранить событие «' . $row['event_key'] . '».');
        }
        foreach ($plan['removed'] as $row) {
            if ($wpdb->delete($wpdb->prefix . 'vo_schedule', ['id' => $row['id'], 'academic_year' => $plan['year']]) === false) throw new RuntimeException('Не удалось заменить расписание.');
        }
        if ($wpdb->query('COMMIT') === false) throw new RuntimeException('Не удалось завершить сохранение.');
    } catch (Throwable $e) {
        $wpdb->query('ROLLBACK');
        return new WP_Error('schedule_db', $e->getMessage());
    }
    update_option('vo_data_cache_version', (int) get_option('vo_data_cache_version', 1) + 1);
    return $plan['counts'];
}

function vo_data_schedule_check_access() {
    check_ajax_referer('vo_data_schedule_nonce', 'nonce');
    if (!current_user_can('manage_options')) wp_send_json_error(['message' => 'Недостаточно прав.'], 403);
}

add_action('wp_ajax_vo_data_schedule_appeals', 'vo_data_schedule_ajax_appeals');
function vo_data_schedule_ajax_appeals() {
    vo_data_schedule_check_access();
    $year = $_POST['year'] ?? '';
    $visible = $_POST['visible'] ?? '';
    if (!is_scalar($year) || !preg_match('/^\d{4}$/D', (string) $year) || !in_array($visible, ['0', '1'], true)) {
        wp_send_json_error(['message' => 'Выберите учебный год и состояние показа апелляций.']);
    }
    $year = (int) $year;
    $result = vo_data_schedule_set_appeals_visibility($year, $visible === '1');
    if (is_wp_error($result)) wp_send_json_error(['message' => $result->get_error_message()]);
    wp_send_json_success(['year' => $year, 'visible' => vo_data_schedule_appeals_visible($year)]);
}

add_action('wp_ajax_vo_data_schedule_preview', 'vo_data_schedule_ajax_preview');
function vo_data_schedule_ajax_preview() {
    vo_data_schedule_check_access();
    $json = isset($_POST['data']) && is_string($_POST['data']) ? wp_unslash($_POST['data']) : '';
    if (strlen($json) > 2 * 1024 * 1024) wp_send_json_error(['message' => 'Слишком много данных. Максимум 1000 событий.']);
    $payload = json_decode($json, true);
    if (!is_array($payload)) wp_send_json_error(['message' => 'Не удалось прочитать данные.']);
    $year = isset($payload['year']) && is_scalar($payload['year']) ? (int) $payload['year'] : 0;
    $mode = ($payload['mode'] ?? '') === 'replace' ? 'replace' : 'update';
    $rows = vo_data_schedule_validate_rows($payload['rows'] ?? [], $year);
    if (is_wp_error($rows)) wp_send_json_error(['message' => $rows->get_error_message()]);
    $mapping = $payload['mapping'] ?? [];
    if (!is_array($mapping)) wp_send_json_error(['message' => 'Неверное сопоставление предметов.']);
    $revision = vo_data_schedule_revision($year);
    $plan = vo_data_schedule_build_plan($rows, $year, $mode, $mapping);
    if (is_wp_error($plan)) wp_send_json_error(['message' => $plan->get_error_message()]);
    $token = wp_generate_password(32, false, false);
    $key = 'vo_schedule_' . get_current_user_id() . '_' . $token;
    // Only the server's validated preview is accepted by the save endpoint.
    set_transient($key, ['plan' => $plan, 'revision' => $revision], 20 * MINUTE_IN_SECONDS);
    wp_send_json_success(['token' => $token, 'plan' => $plan, 'subjects' => vo_data_schedule_subjects()]);
}

add_action('wp_ajax_vo_data_schedule_save', 'vo_data_schedule_ajax_save');
function vo_data_schedule_ajax_save() {
    vo_data_schedule_check_access();
    $token = isset($_POST['token']) && is_string($_POST['token']) ? wp_unslash($_POST['token']) : '';
    if (!preg_match('/^[a-zA-Z0-9]{32}$/D', $token)) wp_send_json_error(['message' => 'Сначала постройте предпросмотр.']);
    $key = 'vo_schedule_' . get_current_user_id() . '_' . $token;
    $preview = get_transient($key);
    if (!$preview) wp_send_json_error(['message' => 'Предпросмотр устарел. Постройте его заново.']);
    $result = vo_data_schedule_save_plan($preview['plan'], $preview['revision']);
    delete_transient($key);
    if (is_wp_error($result)) wp_send_json_error(['message' => $result->get_error_message()]);
    wp_send_json_success(['message' => 'Расписание сохранено.', 'counts' => $result]);
}
