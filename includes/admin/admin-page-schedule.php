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
    ]);
}

function vo_data_schedule_page_html() {
    if (!current_user_can('manage_options')) return;
    $year = vo_data_academic_year();
    $base = plugin_dir_url(dirname(__DIR__, 2) . '/vo-data.php');
    ?>
    <div class="wrap" id="vo-schedule-admin">
        <h1>Расписание районного этапа</h1>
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
