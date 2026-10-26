jQuery(function ($) {
    'use strict';
    if (!$('#vo-schedule-admin').length) return;
    let rows = [];
    let mapping = {};
    let token = '';
    let generation = 0;
    const labels = { created: 'Добавить', updated: 'Обновить', unchanged: 'Без изменений', removed: 'Удалить' };
    const fieldLabels = Object.assign({ subject_id: 'Предмет' }, voSchedule.columns);
    const $file = $('#vo-schedule-file');
    const $year = $('#vo-schedule-year');
    const $mode = $('#vo-schedule-mode');
    const $previewBtn = $('#vo-schedule-preview-btn');
    const $saveBtn = $('#vo-schedule-save-btn');
    function message(text, error) {
        $('#vo-schedule-message').text(text).toggleClass('notice notice-error', !!error);
    }
    function invalidate() {
        token = '';
        $('#vo-schedule-preview').prop('hidden', true);
        $saveBtn.prop('disabled', true);
        const year = Number($year.val());
        $('#vo-schedule-year-label').text(year >= 2001 && year <= 2200 ? `${year - 1}/${year}` : '');
    }
    function busy(value) {
        $file.add($year).add($mode).add('#vo-schedule-bindings select').prop('disabled', value);
        $previewBtn.prop('disabled', value || !rows.length);
        $saveBtn.prop('disabled', value || !token);
    }
    function request(action, data) {
        return $.ajax({
            url: voSchedule.ajaxUrl, method: 'POST', dataType: 'json',
            data: Object.assign({ action, nonce: voSchedule.nonce }, data)
        }).then(result => {
            if (!result || !result.success) throw new Error(result && result.data && result.data.message || 'Не удалось выполнить запрос.');
            return result.data;
        });
    }
    function errorText(error) {
        return error.message || error.responseJSON && error.responseJSON.data && error.responseJSON.data.message || 'Ошибка связи с сервером. Повторите запрос.';
    }
    const $appealsYear = $('#vo-schedule-appeals-year');
    const $showAppeals = $('#vo-schedule-show-appeals');
    const $appealsSave = $('#vo-schedule-appeals-save');
    const $appealsMessage = $('#vo-schedule-appeals-message');
    const appealsYears = Object.assign({}, voSchedule.appealsYears);
    $appealsYear.on('change', function () {
        $showAppeals.prop('checked', [true, 1, '1'].includes(appealsYears[this.value]));
        $appealsMessage.text('');
    });
    $showAppeals.on('change', function () { $appealsMessage.text('Нажмите «Сохранить показ апелляций», чтобы применить настройку.'); });
    $appealsSave.on('click', async function () {
        $appealsYear.add($showAppeals).add($appealsSave).prop('disabled', true);
        $appealsMessage.text('Сохранение настройки…');
        try {
            const result = await request('vo_data_schedule_appeals', { year: $appealsYear.val(), visible: $showAppeals.prop('checked') ? '1' : '0' });
            appealsYears[result.year] = result.visible ? 1 : 0;
            $appealsMessage.text(`Апелляции за ${result.year - 1}/${result.year} учебный год ${result.visible ? 'показаны' : 'скрыты'}.`);
        } catch (error) { $appealsMessage.text(errorText(error)); }
        finally { $appealsYear.add($showAppeals).add($appealsSave).prop('disabled', false); }
    });
    $year.add($mode).on('input change', function () { invalidate(); message('Параметры изменены. Постройте предпросмотр заново.'); });
    $file.on('change', async function () {
        const current = ++generation;
        invalidate(); rows = []; mapping = {};
        $('#vo-schedule-bindings').empty().prop('hidden', true);
        $previewBtn.prop('disabled', true);
        const file = this.files[0];
        if (!file) { message('Выберите заполненный файл Excel.'); return; }
        if (!/\.(xlsx|xls)$/i.test(file.name) || file.size > 5 * 1024 * 1024) {
            message('Выберите файл .xlsx или .xls размером до 5 МБ.', true); return;
        }
        message('Чтение Excel…');
        try {
            const data = await file.arrayBuffer();
            if (current !== generation) return;
            const workbook = XLSX.read(data, { type: 'array', cellDates: false });
            rows = voScheduleParser.parse(workbook, XLSX);
            message(`Прочитано событий: ${rows.length}. Нажмите «Проверить и показать изменения».`);
            $previewBtn.prop('disabled', false);
        } catch (error) { if (current === generation) message(errorText(error), true); }
    });
    function renderBindings(bindings) {
        const $container = $('#vo-schedule-bindings').empty().prop('hidden', false);
        $('<h2>').text('Сопоставление предметов').appendTo($container);
        $('<p>').text('Проверьте названия. Новые предметы будут созданы при импорте. После изменения выбора постройте предпросмотр заново.').appendTo($container);
        Object.entries(bindings).forEach(([key, binding], i) => {
            const $line = $('<p>').appendTo($container);
            const id = `vo-schedule-binding-${i}`;
            $('<label>').attr('for', id).text(key + ': ').appendTo($line);
            const $select = $('<select>').attr('id', id).appendTo($line);
            $('<option>').val('0').text(`Создать предмет «${binding.create_name}»`).appendTo($select);
            voSchedule.subjects.forEach(subject => $('<option>').val(String(subject.id)).text(subject.subject_name).appendTo($select));
            $select.val(String(binding.id));
            $select.on('change', function () {
                mapping[key] = Number(this.value);
                invalidate(); message('Сопоставление изменено. Постройте предпросмотр заново.');
            });
        });
    }
    function eventRow(event, change) {
        const $tr = $('<tr>');
        $('<td>').text(labels[change]).appendTo($tr);
        const $subject = $('<td>').appendTo($tr);
        $('<strong>').text(event.subject_name).appendTo($subject);
        $('<div>').text(event.event_key).appendTo($subject);
        const $event = $('<td>').appendTo($tr);
        $('<div>').text((voSchedule.types[event.event_type] || event.event_type) + (event.title ? ': ' + event.title : '')).appendTo($event);
        if (event.profile) $('<div>').text('Профиль: ' + event.profile).appendTo($event);
        if (event.class_grades) $('<div>').text('Классы: ' + event.class_grades).appendTo($event);
        const $when = $('<td>').appendTo($tr);
        $('<div>').text([event.date_start, event.date_end && event.date_end !== event.date_start ? '— ' + event.date_end : '', event.time_start].filter(Boolean).join(' ')).appendTo($when);
        const $place = $('<td>').appendTo($tr);
        [event.venue, event.address, event.registration_time ? 'Регистрация: ' + event.registration_time : ''].filter(Boolean).forEach(text => $('<div>').text(text).appendTo($place));
        const $details = $('<td>').css({ whiteSpace: 'pre-line', maxWidth: '350px', overflowWrap: 'anywhere' }).appendTo($tr);
        [event.notes, event.url].filter(Boolean).forEach(text => $('<div>').text(text).appendTo($details));
        if (event.previous && event.changed_fields.length) {
            const $changes = $('<details>').appendTo($details);
            $('<summary>').text('Что изменится').appendTo($changes);
            event.changed_fields.forEach(field => {
                const previous = field === 'subject_id' ? event.previous.subject_name : event.previous[field];
                const next = field === 'subject_id' ? event.subject_name : event[field];
                $('<p>').text(`${fieldLabels[field] || field}: ${previous || '(пусто)'} → ${next || '(пусто)'}`).appendTo($changes);
            });
        }
        return $tr;
    }
    $previewBtn.on('click', async function () {
        invalidate(); busy(true); message('Проверка данных и изменений…');
        try {
            const result = await request('vo_data_schedule_preview', { data: JSON.stringify({ rows, year: Number($year.val()), mode: $mode.val(), mapping }) });
            const plan = result.plan;
            voSchedule.subjects = result.subjects;
            token = result.token;
            renderBindings(plan.bindings);
            // Retain all confirmed bindings, including the automatic ones.
            Object.entries(plan.bindings).forEach(([key, binding]) => { mapping[key] = binding.id; });
            $('#vo-schedule-counts').text(`Добавить: ${plan.counts.created}. Обновить: ${plan.counts.updated}. Без изменений: ${plan.counts.unchanged}. Удалить: ${plan.counts.removed}.`);
            const $tbody = $('#vo-schedule-preview-rows').empty();
            plan.rows.forEach(event => eventRow(event, event.change).appendTo($tbody));
            plan.removed.forEach(event => eventRow(event, 'removed').appendTo($tbody));
            $('#vo-schedule-replace-notice').prop('hidden', !plan.counts.removed);
            $('#vo-schedule-preview').prop('hidden', false);
            message('Данные проверены. Просмотрите изменения и сопоставление предметов.');
        } catch (error) { message(errorText(error), true); }
        finally { busy(false); }
    });
    $saveBtn.on('click', async function () {
        if (!token) return;
        busy(true); message('Сохранение расписания…');
        try {
            const result = await request('vo_data_schedule_save', { token });
            const counts = result.counts;
            mapping = {};
            $('#vo-schedule-bindings').empty().prop('hidden', true);
            invalidate();
            message(`${result.message}\nДобавлено: ${counts.created}. Обновлено: ${counts.updated}. Без изменений: ${counts.unchanged}. Удалено: ${counts.removed}.`);
        } catch (error) { invalidate(); message(errorText(error), true); }
        finally { busy(false); }
    });
    invalidate();
});
