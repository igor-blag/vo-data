/* Shared by the browser importer and its Node smoke tests. */
(function (root, factory) {
    const parser = factory();
    if (typeof module === 'object' && module.exports) module.exports = parser;
    else root.voScheduleParser = parser;
}(typeof window !== 'undefined' ? window : globalThis, function () {
    'use strict';
    const columns = {
        event_key: 'Код события', subject: 'Предмет', profile: 'Профиль', class_grades: 'Классы',
        event_type: 'Событие', title: 'Название', date_start: 'Дата начала', date_end: 'Дата окончания',
        time_start: 'Время начала', registration_time: 'Регистрация', venue: 'Площадка',
        address: 'Адрес', notes: 'Примечание', url: 'Ссылка'
    };
    function date(value, XLSX, date1904) {
        if (value === '' || value == null) return '';
        if (typeof value !== 'number') return String(value).trim();
        const parts = XLSX.SSF.parse_date_code(value, { date1904: !!date1904 });
        if (!parts || parts.y < 2000 || parts.y > 2200 || parts.H || parts.M || parts.S) {
            throw new Error('В колонках дат нужны целые даты без времени. Время укажите отдельно.');
        }
        return `${parts.y}-${String(parts.m).padStart(2, '0')}-${String(parts.d).padStart(2, '0')}`;
    }
    function time(value) {
        if (value === '' || value == null) return '';
        if (typeof value !== 'number') return String(value).trim().replace(/^(\d{1,2})\.(\d{2})$/, '$1:$2');
        if (value < 0 || value >= 1) throw new Error('В колонках времени укажите время суток, например 14:00.');
        const minutes = Math.round(value * 1440);
        if (minutes >= 1440) throw new Error('Время должно быть от 00:00 до 23:59.');
        return `${String(Math.floor(minutes / 60)).padStart(2, '0')}:${String(minutes % 60).padStart(2, '0')}`;
    }
    function parse(workbook, XLSX) {
        const sheet = workbook.Sheets['Расписание'];
        if (!sheet) throw new Error('В файле нет листа «Расписание». Используйте шаблон.');
        if ((sheet['!merges'] || []).length) throw new Error('На листе «Расписание» не должно быть объединённых ячеек.');
        const extent = sheet['!ref'] ? XLSX.utils.decode_range(sheet['!ref']) : null;
        if (!extent || extent.e.r > 1000 || extent.e.c > 50) throw new Error('Лист пуст или слишком велик. Максимум 1000 строк данных и 51 колонка.');
        for (const address of Object.keys(sheet)) {
            if (address[0] !== '!' && sheet[address] && sheet[address].f) throw new Error(`Ячейка ${address}: замените формулу её значением.`);
        }
        const matrix = XLSX.utils.sheet_to_json(sheet, { header: 1, defval: '', raw: true, blankrows: true });
        const header = (matrix[0] || []).map(value => String(value).trim());
        const index = {};
        for (const [key, label] of Object.entries(columns)) {
            const positions = header.map((value, i) => value === label ? i : -1).filter(i => i >= 0);
            if (positions.length !== 1) throw new Error(`Заголовок «${label}» должен встречаться ровно один раз в первой строке.`);
            index[key] = positions[0];
        }
        const date1904 = workbook.Workbook && workbook.Workbook.WBProps && workbook.Workbook.WBProps.date1904;
        const rows = [];
        for (let i = 1; i < matrix.length; i++) {
            if (matrix[i].every(value => String(value).trim() === '')) continue;
            const row = { excel_row: i + 1 };
            try {
                for (const key of Object.keys(columns)) {
                    const value = matrix[i][index[key]] == null ? '' : matrix[i][index[key]];
                    row[key] = key.startsWith('date_') ? date(value, XLSX, date1904)
                        : ['time_start', 'registration_time'].includes(key) ? time(value) : String(value).trim();
                }
            } catch (error) { throw new Error(`Строка ${i + 1}: ${error.message}`); }
            rows.push(row);
        }
        if (!rows.length) throw new Error('Лист «Расписание» пуст. Заполните его данными из Word. Примеры находятся на отдельном листе.');
        return rows;
    }
    return { columns, date, time, parse };
}));
