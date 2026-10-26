<?php
if (!defined('ABSPATH')) exit;

function vo_data_enqueue_schedule_scripts() {
    $base = plugin_dir_url(dirname(__DIR__, 2) . '/vo-data.php');
    wp_enqueue_script('sheetjs', $base . 'js/xlsx.full.min.js', [], '0.18.5', true);
    wp_enqueue_script('vo-data-schedule-parser', $base . 'js/vo-data-schedule-parser.js', ['sheetjs'], VO_DATA_VERSION, true);
    wp_enqueue_script('vo-data-schedule-admin', $base . 'js/vo-data-schedule-admin.js', ['jquery', 'vo-data-schedule-parser'], VO_DATA_VERSION, true);
    wp_localize_script('vo-data-schedule-admin', 'voSchedule', [
        'ajaxUrl' => admin_url('admin-ajax.php'), 'nonce' => wp_create_nonce('vo_data_schedule_nonce'),
        'columns' => vo_data_schedule_columns(), 'types' => vo_data_schedule_types(),
        'subjects' => vo_data_schedule_subjects(),
        'appealsYears' => get_option('vo_data_schedule_appeals', []),
    ]);
}

function vo_data_schedule_page_html() {
    if (!current_user_can('manage_options')) return;
    global $wpdb;
    $year = vo_data_academic_year();
    $visibility_years = array_map('intval', $wpdb->get_col("SELECT DISTINCT academic_year FROM {$wpdb->prefix}vo_schedule") ?: []);
    $stored_visibility = get_option('vo_data_schedule_appeals', []);
    $visibility_years = array_unique(array_merge([$year], $visibility_years, is_array($stored_visibility) ? array_map('intval', array_keys($stored_visibility)) : []));
    $visibility_years = array_filter($visibility_years, function($value) { return $value >= 2001 && $value <= 2200; });
    rsort($visibility_years);
    $base = plugin_dir_url(dirname(__DIR__, 2) . '/vo-data.php');
    ?>
    <div class="wrap" id="vo-schedule-admin">
        <h1>Расписание районного этапа</h1>
        <section class="card" style="max-width:800px;margin-bottom:24px;">
            <h2>Публикация апелляций</h2>
            <p><label for="vo-schedule-appeals-year">Учебный год</label>
                <select id="vo-schedule-appeals-year">
                    <?php foreach ($visibility_years as $visibility_year) : ?>
                        <option value="<?php echo esc_attr($visibility_year); ?>" <?php selected($year, $visibility_year); ?>><?php echo esc_html(($visibility_year - 1) . '/' . $visibility_year); ?></option>
                    <?php endforeach; ?>
                </select></p>
            <p><label><input type="checkbox" id="vo-schedule-show-appeals" <?php if (vo_data_schedule_appeals_visible($year)) echo 'checked'; ?>> Показывать апелляции</label></p>
            <p class="description">По умолчанию события «Апелляция» и «Показ работ и апелляция» скрыты под результатами и в общем графике. Отдельный «Показ работ» остаётся видимым. Сведения сохраняются в базе и доступны в предпросмотре импорта.</p>
            <p><button type="button" class="button button-primary" id="vo-schedule-appeals-save">Сохранить показ апелляций</button></p>
            <p id="vo-schedule-appeals-message" role="status" aria-live="polite"></p>
        </section>
        <p>Одна строка Excel — одно событие. Один файл может содержать все предметы, туры и сроки.</p>
        <p><a class="button" href="<?php echo esc_url($base . 'assets/vo-schedule-template.xlsx'); ?>" download>Скачать шаблон Excel</a>
            <a class="button" href="<?php echo esc_url($base . 'docs/schedule-import-ai.md'); ?>" download>Инструкция для ИИ: Word → Excel</a></p>
        <p>Заполняйте лист <strong>«Расписание»</strong>, сохраняя заголовки и коды событий при повторной загрузке. Листы с примерами и инструкцией не импортируются.</p>
        <table class="form-table" role="presentation">
            <tr><th><label for="vo-schedule-year">Учебный год</label></th><td><input id="vo-schedule-year" type="number" min="2001" max="2200" value="<?php echo esc_attr($year); ?>"> <span id="vo-schedule-year-label"></span><p class="description">Укажите год окончания: например, 2027 для 2026/2027.</p></td></tr>
            <tr><th><label for="vo-schedule-file">Файл Excel</label></th><td><input id="vo-schedule-file" type="file" accept=".xlsx,.xls"><p class="description">До 5 МБ, максимум 1000 событий. Даты и время — местные, без пересчёта часового пояса.</p></td></tr>
            <tr><th><label for="vo-schedule-mode">Повторный импорт</label></th><td><select id="vo-schedule-mode"><option value="update">Добавить и обновить события по коду</option><option value="replace">Полностью заменить расписание выбранного года</option></select><p class="description">В обычном режиме отсутствующие в файле события сохраняются. Пустое поле в существующем событии очищает его значение.</p></td></tr>
        </table>
        <p><button type="button" class="button button-primary" id="vo-schedule-preview-btn" disabled>Проверить и показать изменения</button></p>
        <div id="vo-schedule-message" role="status" aria-live="polite" style="white-space:pre-line"></div>
        <div id="vo-schedule-bindings" hidden></div>
        <div id="vo-schedule-preview" hidden>
            <h2>Изменения перед импортом</h2>
            <p id="vo-schedule-counts"></p>
            <p id="vo-schedule-replace-notice" class="notice notice-warning" hidden style="padding:12px">Будут удалены перечисленные ниже события выбранного года. Проверьте список перед импортом.</p>
            <div style="overflow-x:auto"><table class="widefat striped"><thead><tr><th>Изменение</th><th>Код / предмет</th><th>Событие</th><th>Дата / время</th><th>Место / регистрация</th><th>Дополнительные сведения</th></tr></thead><tbody id="vo-schedule-preview-rows"></tbody></table></div>
            <p><button type="button" class="button button-primary" id="vo-schedule-save-btn">Импортировать и опубликовать</button></p>
        </div>
        <hr>
        <h2>Общее расписание на странице сайта</h2>
        <p>Разместите шорткод <code>[vo_schedule]</code> на странице графика. Для определённого года: <code>[vo_schedule year="2027"]</code>.</p>
        <p>Под списками участников расписание появится автоматически. При выборе класса показываются общие события и события этого класса. Снятые с публикации предметы скрыты и в общем графике.</p>
        <details><summary>Названия предметов в плагине</summary><ul>
            <?php foreach (vo_data_schedule_subjects() as $subject) : ?><li><?php echo esc_html($subject['subject_name']); ?></li><?php endforeach; ?>
        </ul><p>Новое название создаст предмет при импорте. В предпросмотре можно сопоставить его с существующим. Страницы предметов создаются обычным импортом результатов.</p></details>
    </div>
    <?php
}
