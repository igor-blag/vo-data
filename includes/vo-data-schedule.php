<?php
// Расписание хранится независимо от результатов и статуса этапа.
if (!defined('ABSPATH')) exit;

function vo_data_schedule_types() {
    return [
        'main' => 'Основной тур', 'theory' => 'Теоретический тур',
        'practice' => 'Практический тур', 'project' => 'Защита проектов',
        'checking' => 'Проверка работ', 'preliminary' => 'Предварительные результаты',
        'review' => 'Показ работ', 'appeal' => 'Апелляция',
        'review_appeal' => 'Показ работ и апелляция',
        'final' => 'Утверждение итогов', 'info' => 'Информация',
    ];
}

function vo_data_schedule_columns() {
    return [
        'event_key' => 'Код события', 'subject' => 'Предмет', 'profile' => 'Профиль',
        'class_grades' => 'Классы', 'event_type' => 'Событие', 'title' => 'Название',
        'date_start' => 'Дата начала', 'date_end' => 'Дата окончания',
        'time_start' => 'Время начала', 'registration_time' => 'Регистрация',
        'venue' => 'Площадка', 'address' => 'Адрес', 'notes' => 'Примечание', 'url' => 'Ссылка',
    ];
}

function vo_data_schedule_appeals_visible($year) {
    $years = get_option('vo_data_schedule_appeals', []);
    return is_array($years) && isset($years[$year]) && in_array($years[$year], [true, 1, '1'], true);
}

/** Publication is independent of spreadsheet imports and defaults to hidden. */
function vo_data_schedule_set_appeals_visibility($year, $visible) {
    if (!is_int($year) || $year < 2001 || $year > 2200 || !is_bool($visible)) {
        return new WP_Error('schedule_visibility', 'Неверный учебный год или значение настройки.');
    }
    $years = get_option('vo_data_schedule_appeals', []);
    if (!is_array($years)) $years = [];
    $previous = $years;
    if ($visible) $years[$year] = 1;
    else unset($years[$year]);
    if ($previous !== $years) {
        if (update_option('vo_data_schedule_appeals', $years, false) === false) {
            return new WP_Error('schedule_visibility', 'Не удалось сохранить показ апелляций. Повторите запрос.');
        }
        update_option('vo_data_cache_version', (int) get_option('vo_data_cache_version', 1) + 1);
    }
    return true;
}

function vo_data_create_schedule_table() {
    global $wpdb;
    require_once ABSPATH . 'wp-admin/includes/upgrade.php';
    $collate = $wpdb->get_charset_collate();
    dbDelta("CREATE TABLE {$wpdb->prefix}vo_schedule (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        academic_year SMALLINT UNSIGNED NOT NULL,
        event_key VARCHAR(64) NOT NULL,
        subject_id BIGINT(20) UNSIGNED NOT NULL,
        profile VARCHAR(150) NOT NULL DEFAULT '',
        class_grades VARCHAR(40) NOT NULL DEFAULT '',
        event_type VARCHAR(40) NOT NULL,
        title VARCHAR(255) NOT NULL DEFAULT '',
        date_start DATE DEFAULT NULL,
        date_end DATE DEFAULT NULL,
        time_start VARCHAR(5) NOT NULL DEFAULT '',
        registration_time VARCHAR(5) NOT NULL DEFAULT '',
        venue VARCHAR(255) NOT NULL DEFAULT '',
        address TEXT,
        notes TEXT,
        url TEXT,
        updated_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        UNIQUE KEY year_event (academic_year, event_key),
        KEY subject_year (subject_id, academic_year)
    ) $collate;");
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . 'vo_schedule')))) {
        update_option('vo_data_schedule_schema_version', '1');
    }
}

add_action('plugins_loaded', 'vo_data_maybe_upgrade_schedule', 6);
function vo_data_maybe_upgrade_schedule() {
    if (get_option('vo_data_schedule_schema_version') !== '1') {
        vo_data_create_schedule_table();
    }
}

function vo_data_schedule_normalize_name($name) {
    return str_replace('ё', 'е', mb_strtolower(preg_replace('/\s+/u', ' ', trim($name))));
}

function vo_data_enqueue_schedule_style() {
    wp_enqueue_style('vo-data-schedule', plugins_url('css/vo-data-schedule.css', dirname(__DIR__) . '/vo-data.php'), [], VO_DATA_VERSION);
}

add_action('wp_enqueue_scripts', function() {
    global $post;
    if ($post && (has_shortcode($post->post_content, 'vo_results') || has_shortcode($post->post_content, 'vo_schedule'))) {
        vo_data_enqueue_schedule_style();
    }
});

/** Empty date values remain NULL; no missing date or time is guessed. */
function vo_data_schedule_parse_date($value) {
    if ($value === '') return null;
    $format = preg_match('/^\d{4}-\d{2}-\d{2}$/D', $value) ? '!Y-m-d' : '!d.m.Y';
    $date = DateTimeImmutable::createFromFormat($format, $value, new DateTimeZone('UTC'));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count']))) {
        return false;
    }
    return $date->format('Y-m-d');
}

function vo_data_schedule_parse_classes($value) {
    if ($value === '') return '';
    $classes = [];
    foreach (explode(',', str_replace([';', '–', '—', ' '], [',', '-', '-', ''], $value)) as $part) {
        if (!preg_match('/^(\d{1,2})(?:-(\d{1,2}))?$/D', $part, $match)) return false;
        $start = (int) $match[1];
        $end = isset($match[2]) ? (int) $match[2] : $start;
        if ($start < 1 || $end > 11 || $end < $start) return false;
        $classes = array_merge($classes, range($start, $end));
    }
    $classes = array_unique($classes);
    sort($classes);
    return implode(',', $classes);
}

function vo_data_schedule_validate_rows($input, $year) {
    if ($year < 2001 || $year > 2200 || !is_array($input) || !$input || count($input) > 1000) {
        return new WP_Error('schedule_input', 'Выберите учебный год и загрузите от 1 до 1000 событий.');
    }
    $types = vo_data_schedule_types();
    $rows = [];
    $keys = [];
    $errors = [];
    foreach (array_values($input) as $index => $raw) {
        $line = is_array($raw) && isset($raw['excel_row']) && is_int($raw['excel_row']) && $raw['excel_row'] >= 2 && $raw['excel_row'] <= 1001 ? $raw['excel_row'] : $index + 2;
        if (!is_array($raw)) {
            $errors[] = "Строка $line: неверный формат.";
            continue;
        }
        $row = [];
        foreach (vo_data_schedule_columns() as $field => $label) {
            $value = $raw[$field] ?? '';
            if (!is_scalar($value) || is_bool($value)) {
                $errors[] = "Строка $line: неверное значение «{$label}».";
                $value = '';
            }
            $row[$field] = trim((string) $value);
            if (mb_strlen($row[$field]) > ($field === 'notes' ? 10000 : 2000)) {
                $errors[] = "Строка $line: слишком длинное поле «{$label}».";
            }
        }
        foreach (['subject', 'profile', 'title', 'venue', 'address'] as $field) $row[$field] = sanitize_text_field($row[$field]);
        $row['notes'] = sanitize_textarea_field($row['notes']);
        if (!preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_-]{0,63}$/D', $row['event_key'])) {
            $errors[] = "Строка $line: код события — от 1 до 64 латинских букв, цифр, дефисов или подчёркиваний.";
        }
        $row['event_key'] = strtolower($row['event_key']);
        if (isset($keys[$row['event_key']])) $errors[] = "Строка $line: повтор кода «{$row['event_key']}».";
        $keys[$row['event_key']] = true;
        foreach (['subject' => 255, 'profile' => 150, 'title' => 255, 'venue' => 255] as $field => $max) {
            if (mb_strlen($row[$field]) > $max) $errors[] = "Строка $line: поле «" . vo_data_schedule_columns()[$field] . "» длиннее $max символов.";
        }
        if ($row['subject'] === '') $errors[] = "Строка $line: не указан предмет.";
        $type_key = array_search($row['event_type'], $types, true);
        if ($type_key !== false) $row['event_type'] = $type_key;
        if (!isset($types[$row['event_type']])) $errors[] = "Строка $line: неизвестный тип события «{$row['event_type']}».";
        foreach (['date_start', 'date_end'] as $field) {
            $date = vo_data_schedule_parse_date($row[$field]);
            if ($date === false || ($date && ($date < ($year - 1) . '-09-01' || $date > $year . '-08-31'))) {
                $errors[] = "Строка $line: «" . vo_data_schedule_columns()[$field] . "» должна содержать дату выбранного учебного года (ДД.ММ.ГГГГ).";
            }
            $row[$field] = $date ?: null;
        }
        if ($row['date_end'] && (!$row['date_start'] || $row['date_end'] < $row['date_start'])) {
            $errors[] = "Строка $line: проверьте начало и конец периода.";
        }
        foreach (['time_start', 'registration_time'] as $field) {
            if ($row[$field] !== '' && !preg_match('/^([01]?\d|2[0-3]):[0-5]\d$/D', $row[$field])) {
                $errors[] = "Строка $line: «" . vo_data_schedule_columns()[$field] . "» — время в формате ЧЧ:ММ.";
            } elseif ($row[$field] !== '') {
                $row[$field] = str_pad($row[$field], 5, '0', STR_PAD_LEFT);
            }
        }
        $classes = vo_data_schedule_parse_classes($row['class_grades']);
        if ($classes === false) $errors[] = "Строка $line: классы задаются как 7-11 или 7,9,11.";
        $row['class_grades'] = $classes ?: '';
        if ($row['url'] !== '' && (!filter_var($row['url'], FILTER_VALIDATE_URL) || !preg_match('~^https?://~i', $row['url']))) {
            $errors[] = "Строка $line: ссылка должна начинаться с https:// или http://.";
        }
        if (!$row['date_start'] && $row['title'] === '' && $row['venue'] === '' && $row['notes'] === '' && $row['url'] === '') {
            $errors[] = "Строка $line: заполните дату, название, площадку, примечание или ссылку.";
        }
        $row['url'] = esc_url_raw($row['url'], ['http', 'https']);
        $rows[] = $row;
    }
    if ($errors) return new WP_Error('schedule_validation', implode("\n", array_slice($errors, 0, 25)));
    return $rows;
}

/** $public=false is only used by the administrator's preview. */
function vo_data_get_schedule($year, $subject_id = 0, $public = true) {
    global $wpdb;
    $where = 'e.academic_year = %d';
    $params = [(int) $year];
    if ($subject_id) { $where .= ' AND e.subject_id = %d'; $params[] = (int) $subject_id; }
    if ($public) {
        $where .= ' AND (cs.is_published IS NULL OR cs.is_published = 1)';
        if (!vo_data_schedule_appeals_visible($year)) {
            $where .= " AND e.event_type NOT IN ('appeal', 'review_appeal')";
        }
    }
    return $wpdb->get_results($wpdb->prepare(
        "SELECT e.*, s.subject_name FROM {$wpdb->prefix}vo_schedule e
         JOIN {$wpdb->prefix}vo_subjects s ON s.id = e.subject_id
         LEFT JOIN {$wpdb->prefix}vo_competition_status cs ON cs.subject_id = e.subject_id AND cs.academic_year = e.academic_year
         WHERE $where ORDER BY s.subject_name, e.date_start IS NULL, e.date_start, e.time_start, e.event_key", $params
    ), ARRAY_A) ?: [];
}

function vo_data_schedule_date_label($event) {
    if (empty($event['date_start'])) return '';
    $start = DateTimeImmutable::createFromFormat('!Y-m-d', $event['date_start']);
    if (!$start) return '';
    $label = $start->format('d.m.Y');
    if (!empty($event['date_end']) && $event['date_end'] !== $event['date_start']) {
        $end = DateTimeImmutable::createFromFormat('!Y-m-d', $event['date_end']);
        if ($end) $label .= ' — ' . $end->format('d.m.Y');
    }
    return $label;
}

function vo_data_render_schedule_events($events, $heading = 'Районный этап: расписание и информация') {
    if (!$events) return '';
    vo_data_enqueue_schedule_style();
    $types = vo_data_schedule_types();
    ob_start();
    include VO_DATA_PLUGIN_DIR . 'templates/schedule-display.php';
    return ob_get_clean();
}

add_shortcode('vo_schedule', 'vo_data_schedule_shortcode');
function vo_data_schedule_shortcode($atts = []) {
    $atts = shortcode_atts(['year' => '', 'subject' => ''], $atts, 'vo_schedule');
    $year = vo_data_resolve_academic_year($atts);
    $events = vo_data_get_schedule($year);
    if ($atts['subject'] !== '') {
        $name = vo_data_schedule_normalize_name(sanitize_text_field($atts['subject']));
        $events = array_values(array_filter($events, function($event) use ($name) {
            return vo_data_schedule_normalize_name($event['subject_name']) === $name;
        }));
    }
    if (!$events) return '<p>Расписание за ' . esc_html(($year - 1) . '/' . $year) . ' учебный год пока не опубликовано.</p>';
    $groups = [];
    foreach ($events as $event) $groups[$event['subject_name']][] = $event;
    $html = '<div class="vo-schedule-overview"><h2>Расписание районного этапа</h2><p>' . esc_html(($year - 1) . '/' . $year) . ' учебный год</p>';
    foreach ($groups as $subject => $group) $html .= vo_data_render_schedule_events($group, $subject);
    return $html . '</div>';
}

require_once __DIR__ . '/vo-data-schedule-import.php';
