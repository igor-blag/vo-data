<?php
require __DIR__ . '/schedule-bootstrap.php';
$checks = 0;
function check($condition, $label) { global $checks; $checks++; if (!$condition) throw new RuntimeException("FAIL: $label"); }
function input_row($overrides = []) { return array_merge(array_fill_keys(array_keys(vo_data_schedule_columns()), ''), ['event_key' => 'math-main', 'subject' => 'Математика', 'event_type' => 'Основной тур', 'date_start' => '14.11.2026', 'time_start' => '11:00', 'venue' => 'Школа № 000'], $overrides); }
function valid_rows($input, $year = 2027) { $rows = vo_data_schedule_validate_rows($input, $year); if (is_wp_error($rows)) throw new RuntimeException($rows->get_error_message()); return $rows; }
function save_rows($input, $year = 2027, $mode = 'update', $mapping = []) {
    $plan = vo_data_schedule_build_plan(valid_rows($input, $year), $year, $mode, $mapping);
    if (is_wp_error($plan)) throw new RuntimeException($plan->get_error_message());
    $result = vo_data_schedule_save_plan($plan, vo_data_schedule_revision($year));
    if (is_wp_error($result)) throw new RuntimeException($result->get_error_message());
    return $result;
}
function endpoint($callback, $data) { $_POST = $data; try { $callback(); } catch (ScheduleJsonResponse $response) { return $response->payload; } throw new RuntimeException('Missing response'); }

check(vo_data_schedule_parse_date('29.02.2028') === '2028-02-29', 'leap date');
check(vo_data_schedule_parse_date('29.02.2026') === false, 'invalid leap date');
check(vo_data_schedule_parse_classes('7-9; 11') === '7,8,9,11', 'class ranges');
foreach (['0', '12', '9-7', '7,,9', '7 класс'] as $classes) check(vo_data_schedule_parse_classes($classes) === false, 'bad classes ' . $classes);
foreach ([['date_start'=>'31.11.2026'],['date_start'=>'14.11.2025'],['date_end'=>'13.11.2026'],['time_start'=>'24:00'],['registration_time'=>'13:99'],['url'=>'javascript:alert(1)'],['event_key'=>'bad key'],['event_type'=>'Тур 17'],['subject'=>'<b></b>'],['subject'=>[]]] as $bad) {
    check(is_wp_error(vo_data_schedule_validate_rows([input_row($bad)], 2027)), 'invalid row ' . json_encode($bad));
}
check(is_wp_error(vo_data_schedule_validate_rows([input_row(),input_row(['event_key'=>'MATH-MAIN'])],2027)), 'case insensitive duplicate codes');
check(strpos(vo_data_schedule_validate_rows([input_row(['excel_row'=>17,'time_start'=>'bad'])],2027)->get_error_message(),'Строка 17:')!==false, 'Excel source row reported');
$raw = [input_row(['class_grades'=>'7-11','registration_time'=>'10:30','notes'=>"Документ и ручка\nНе опаздывать"]),input_row(['event_key'=>'pe-practice','subject'=>'Физическая культура','event_type'=>'Практический тур','date_start'=>'26.11.2026','date_end'=>'27.11.2026']),input_row(['event_key'=>'astro-info','subject'=>'Астрономия','event_type'=>'Информация','date_start'=>'','time_start'=>'','venue'=>'','notes'=>'Срок уточняется'])];
$rows = valid_rows($raw);
$plan = vo_data_schedule_build_plan($rows,2027,'update');
check($plan['counts']['created'] === 3, 'preview insert count');
check(count(vo_data_get_schedule(2027)) === 0, 'preview does not write');
check(vo_data_schedule_save_plan($plan,vo_data_schedule_revision(2027))['created'] === 3, 'save plan');
check(count(vo_data_get_schedule(2027)) === 3, 'all subjects loaded');
check((int)$wpdb->get_var('SELECT COUNT(*) FROM wp_vo_competition_status') === 1, 'schedule import does not change result stage');
check(save_rows($raw)['unchanged'] === 3, 'repeat import is idempotent including new subjects');
$changed = input_row(['date_start'=>'15.11.2026','venue'=>'','notes'=>'Новое место уточняется']);
check(save_rows([$changed])['updated'] === 1, 'rescheduled event updated');
check(count(vo_data_get_schedule(2027)) === 3, 'partial import preserves other events');
$event = vo_data_get_schedule(2027,1)[0];
check($event['venue'] === '' && $event['date_start'] === '2026-11-15', 'empty cell clears value');
$stale_plan = vo_data_schedule_build_plan(valid_rows([$changed]),2027,'update');
$revision = vo_data_schedule_revision(2027);
save_rows([input_row(['notes'=>'Concurrent change'])]);
check(is_wp_error(vo_data_schedule_save_plan($stale_plan,$revision)), 'stale preview rejected');
save_rows([input_row(['event_key'=>'archive','date_start'=>'14.11.2025'])],2026);
$replace = vo_data_schedule_build_plan(valid_rows([input_row()]),2027,'replace');
check($replace['counts']['removed'] === 2, 'replacement lists all missing events');
check(!is_wp_error(vo_data_schedule_save_plan($replace,vo_data_schedule_revision(2027))), 'replace saved');
check(count(vo_data_get_schedule(2027)) === 1 && count(vo_data_get_schedule(2026)) === 1, 'replacement isolated to year');
$alias = valid_rows([input_row(['subject'=>'Математика (олимпиада)'])]);
$alias_plan = vo_data_schedule_build_plan($alias,2027,'update',['Математика (олимпиада)'=>1]);
check($alias_plan['rows'][0]['subject_id'] === 1, 'explicit subject binding');
$profile = vo_data_schedule_build_plan(valid_rows([input_row(['event_key'=>'robot','subject'=>'Информатика','profile'=>'Робототехника'])]),2027,'update');
check($profile['rows'][0]['subject_id'] === 3, 'separate profile subject matched');
$new_profiles = vo_data_schedule_build_plan(valid_rows([input_row(['event_key'=>'it-ai','subject'=>'Информатика','profile'=>'Искусственный интеллект']),input_row(['event_key'=>'it-sec','subject'=>'Информатика','profile'=>'Информационная безопасность'])]),2027,'update');
check($new_profiles['rows'][0]['subject_name'] === 'Информатика (Искусственный интеллект)' && $new_profiles['rows'][1]['subject_name'] === 'Информатика (Информационная безопасность)', 'new profiles have distinct subjects before results import');
check($new_profiles['bindings']['Информатика / Искусственный интеллект']['create_name'] === 'Информатика (Искусственный интеллект)', 'preview labels new profile subject');
$wpdb->fail_key = 'fail-db';
$failure = vo_data_schedule_build_plan(valid_rows([input_row(['event_key'=>'rollback','subject'=>'Новый предмет']), input_row(['event_key'=>'fail-db'])]),2027,'update');
check(is_wp_error(vo_data_schedule_save_plan($failure,vo_data_schedule_revision(2027))), 'database failure reported');
check((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_vo_subjects WHERE subject_name='Новый предмет'") === 0, 'new subjects rolled back');
check((int)$wpdb->get_var("SELECT COUNT(*) FROM wp_vo_schedule WHERE event_key='rollback'") === 0, 'events rolled back');
$wpdb->fail_key = '';
$wpdb->query('UPDATE wp_vo_competition_status SET is_published=0 WHERE subject_id=1');
check(count(vo_data_get_schedule(2027)) === 0, 'hidden subject excluded from public schedule');
check(count(vo_data_get_schedule(2027,0,false)) === 1, 'admin sees hidden schedule');
check(strpos(vo_data_render_results_shortcode(['subject'=>'Математика','year'=>2027]),'vo-schedule-event') === false, 'hidden result page conceals schedule');
$wpdb->query('UPDATE wp_vo_competition_status SET is_published=1 WHERE subject_id=1');
update_option('vo_data_cache_version',99);
save_rows([input_row(['notes'=>'<script>alert(1)</script>Полезная информация'])]);
$html = vo_data_render_results_shortcode(['subject'=>'Математика','year'=>2027]);
check(strpos($html,'vo-passing-scores') < strpos($html,'vo-schedule-event'), 'schedule follows passing scores');
check(strpos($html,'<script>') === false && strpos($html,'Полезная информация') !== false, 'notes escaped');
check(strpos($html,'Начало регистрации') === false, 'empty optional fields omitted');
$GLOBALS['enqueued_styles'] = [];
vo_data_render_results_shortcode(['subject'=>'Математика','year'=>2027]);
check(in_array('vo-data-schedule',$GLOBALS['enqueued_styles']), 'CSS enqueued on cached result');
save_rows([input_row(['event_key'=>'class7','class_grades'=>'7','notes'=>'ONLY-SEVEN']),input_row(['event_key'=>'class9','class_grades'=>'9','notes'=>'ONLY-NINE'])]);
$_GET = ['class'=>9,'school_id'=>999];
$html = vo_data_render_results_shortcode(['subject'=>'Математика','year'=>2027]);
check(strpos($html,'ONLY-NINE')!==false && strpos($html,'ONLY-SEVEN')===false, 'class applies to schedule even with no matching participants');
$_GET = [];
check(strpos(vo_data_schedule_shortcode(['year'=>2026]),'2025/2026')!==false, 'archive shortcode');
check(substr_count(vo_data_schedule_shortcode(['year'=>2027,'subject'=>'Физика']),'vo-schedule-event')===0, 'subject shortcode exact filter');
$can_manage = false;
$response = endpoint('vo_data_schedule_ajax_preview',['nonce'=>'valid']);
check(!$response['success'] && $response['status']===403, 'admin capability required');
$can_manage = true;
try { endpoint('vo_data_schedule_ajax_preview',['nonce'=>'bad']); check(false,'nonce'); } catch (RuntimeException $e) { check($e->getMessage()==='invalid nonce','nonce required'); }
$response = endpoint('vo_data_schedule_ajax_preview',['nonce'=>'valid','data'=>addslashes(wp_json_encode(['year'=>2027,'rows'=>[input_row()]]))]);
check($response['success'], 'AJAX preview');
$token = $response['data']['token'];
$user_id = 2;
check(!endpoint('vo_data_schedule_ajax_save',['nonce'=>'valid','token'=>$token])['success'], 'token bound to user');
$user_id = 1;
check(endpoint('vo_data_schedule_ajax_save',['nonce'=>'valid','token'=>$token])['success'], 'AJAX save validated server preview');
check(!endpoint('vo_data_schedule_ajax_save',['nonce'=>'valid','token'=>$token])['success'], 'token cannot be replayed');
// Appeals publication is opt-in per year and enforced in public data, not CSS.
save_rows([input_row(['event_key'=>'math-appeal','event_type'=>'Апелляция','notes'=>'APPEAL-DETAILS']),input_row(['event_key'=>'math-combined','event_type'=>'Показ работ и апелляция','notes'=>'COMBINED-DETAILS']),input_row(['event_key'=>'math-review','event_type'=>'Показ работ','notes'=>'REVIEW-DETAILS'])]);
save_rows([input_row(['event_key'=>'archive-appeal','event_type'=>'Апелляция','date_start'=>'14.11.2025'])],2026);
check(!vo_data_schedule_appeals_visible(2027), 'appeals hidden by default');
$public = vo_data_get_schedule(2027,1);
check(!array_intersect(['appeal','review_appeal'],array_column($public,'event_type')), 'public query excludes appeal and combined event');
check(in_array('review',array_column($public,'event_type')), 'standalone review remains visible');
check(count(array_intersect(['appeal','review_appeal'],array_column(vo_data_get_schedule(2027,1,false),'event_type')))===2, 'admin preview retains appeal events');
$hidden_html = vo_data_render_results_shortcode(['subject'=>'Математика','year'=>2027]);
check(strpos($hidden_html,'APPEAL-DETAILS')===false && strpos($hidden_html,'COMBINED-DETAILS')===false && strpos($hidden_html,'REVIEW-DETAILS')!==false, 'cached results omit hidden event content');
check(strpos(vo_data_schedule_shortcode(['year'=>2027]),'APPEAL-DETAILS')===false, 'overview omits hidden appeals');
$cache_before = vo_data_cache_version();
$response = endpoint('vo_data_schedule_ajax_appeals',['nonce'=>'valid','year'=>'2027','visible'=>'1']);
check($response['success'] && $response['data']['visible'], 'checkbox enables appeals');
check(vo_data_cache_version()>$cache_before, 'visibility change invalidates result cache');
check(!vo_data_schedule_appeals_visible(2026), 'other year remains hidden');
$visible_html = vo_data_render_results_shortcode(['subject'=>'Математика','year'=>2027]);
check(strpos($visible_html,'APPEAL-DETAILS')!==false && strpos($visible_html,'COMBINED-DETAILS')!==false, 'cache refresh reveals appeals');
check(strpos(vo_data_schedule_shortcode(['year'=>2027]),'COMBINED-DETAILS')!==false, 'overview uses same setting');
save_rows([input_row()]);
check(vo_data_schedule_appeals_visible(2027), 'repeat import retains checkbox');
$can_manage = false;
check(endpoint('vo_data_schedule_ajax_appeals',['nonce'=>'valid','year'=>'2027','visible'=>'0'])['status']===403, 'visibility requires admin capability');
$can_manage = true;
try { endpoint('vo_data_schedule_ajax_appeals',['nonce'=>'bad','year'=>'2027','visible'=>'0']); check(false,'visibility nonce'); } catch (RuntimeException $e) { check($e->getMessage()==='invalid nonce','visibility nonce required'); }
foreach ([['year'=>'1999','visible'=>'1'],['year'=>'2027','visible'=>'yes'],['year'=>[],'visible'=>'1']] as $invalid) {
    check(!endpoint('vo_data_schedule_ajax_appeals',array_merge(['nonce'=>'valid'],$invalid))['success'], 'invalid visibility request rejected');
}
check(vo_data_schedule_appeals_visible(2027), 'invalid requests leave setting unchanged');
$count_before = count(vo_data_get_schedule(2027,0,false));
$response = endpoint('vo_data_schedule_ajax_appeals',['nonce'=>'valid','year'=>'2027','visible'=>'0']);
check($response['success'] && !$response['data']['visible'], 'checkbox hides appeals again');
check(strpos(vo_data_render_results_shortcode(['subject'=>'Математика','year'=>2027]),'APPEAL-DETAILS')===false, 'disabling replaces previously visible cached HTML');
check(count(vo_data_get_schedule(2027,0,false))===$count_before, 'hiding does not delete events');
vo_data_schedule_set_appeals_visibility(2026,true);
save_rows([input_row(['event_key'=>'archive','date_start'=>'14.11.2025'])],2026,'replace');
check(vo_data_schedule_appeals_visible(2026) && !vo_data_schedule_appeals_visible(2027), 'full replacement retains independent year settings');

echo "PASS: $checks schedule integration checks\n";
