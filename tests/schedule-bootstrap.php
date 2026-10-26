<?php
// Lightweight WordPress boundary for exercising the real importer with SQLite.
define('ABSPATH', __DIR__ . '/');
define('ARRAY_A', 'ARRAY_A');
define('VO_DATA_PLUGIN_DIR', dirname(__DIR__) . '/');
define('VO_DATA_VERSION', 'test');
define('VO_DATA_CACHE_TTL', 3600);
define('MINUTE_IN_SECONDS', 60);
class WP_Error {
    private $message;
    function __construct($code, $message) { $this->message = $message; }
    function get_error_message() { return $this->message; }
}
class ScheduleJsonResponse extends RuntimeException {
    public $payload;
    function __construct($success, $data, $status = 200) { $this->payload = compact('success', 'data', 'status'); }
}
function add_action(...$args) {}
function add_shortcode(...$args) {}
function is_wp_error($value) { return $value instanceof WP_Error; }
function sanitize_text_field($value) { return trim(preg_replace('/\s+/u', ' ', strip_tags($value))); }
function sanitize_textarea_field($value) { return trim(strip_tags($value)); }
function esc_url_raw($value, $protocols = []) { return preg_match('~^https?://~', $value) ? $value : ''; }
function esc_url($value) { return htmlspecialchars(esc_url_raw($value), ENT_QUOTES); }
function esc_html($value) { return htmlspecialchars((string) $value, ENT_QUOTES); }
function esc_attr($value) { return esc_html($value); }
function wp_json_encode($value) { return json_encode($value, JSON_UNESCAPED_UNICODE); }
function current_time($format) { return '2026-10-23 12:00:00'; }
function wp_enqueue_style($handle, ...$args) { $GLOBALS['enqueued_styles'][] = $handle; }
function wp_enqueue_script(...$args) {}
function plugins_url($path, $file) { return '/plugin/' . $path; }
function plugin_dir_path($file) { return dirname($file) . '/'; }
function shortcode_atts($defaults, $atts, $tag = '') { return array_merge($defaults, array_intersect_key($atts, $defaults)); }
function get_option($key, $default = false) { return $GLOBALS['options'][$key] ?? $default; }
function update_option($key, $value, $autoload = null) { $changed = !array_key_exists($key, $GLOBALS['options'] ?? []) || $GLOBALS['options'][$key] !== $value; $GLOBALS['options'][$key] = $value; return $changed; }
function set_transient($key, $value, $ttl) { $GLOBALS['transients'][$key] = $value; return true; }
function get_transient($key) { return $GLOBALS['transients'][$key] ?? false; }
function delete_transient($key) { unset($GLOBALS['transients'][$key]); }
function get_the_ID() { return 7; }
function selected($a, $b) { if ((string) $a === (string) $b) echo ' selected'; }
function wp_unslash($value) { return stripslashes($value); }
function get_current_user_id() { return $GLOBALS['user_id'] ?? 1; }
function current_user_can($capability) { return $GLOBALS['can_manage'] ?? true; }
function check_ajax_referer($action, $field) { if (($_POST[$field] ?? '') !== 'valid') throw new RuntimeException('invalid nonce'); }
function wp_generate_password($length, ...$args) { return bin2hex(random_bytes($length / 2)); }
function wp_send_json_success($data) { throw new ScheduleJsonResponse(true, $data); }
function wp_send_json_error($data, $status = 200) { throw new ScheduleJsonResponse(false, $data, $status); }

class ScheduleTestDatabase {
    public $prefix = 'wp_';
    public $insert_id;
    public $pdo;
    public $fail_key = '';
    function __construct() { $this->pdo = new PDO('sqlite::memory:'); $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); }
    function prepare($sql, ...$args) {
        if (isset($args[0]) && is_array($args[0])) $args = $args[0];
        $i = 0;
        return preg_replace_callback('/%[ds]/', function($match) use (&$i, $args) {
            $value = $args[$i++];
            return $match[0] === '%d' ? (string) (int) $value : $this->pdo->quote((string) $value);
        }, $sql);
    }
    function query($sql) {
        try { return $this->pdo->exec($sql === 'START TRANSACTION' ? 'BEGIN' : $sql); }
        catch (PDOException $error) { return false; }
    }
    function get_results($sql, $format = null) { return $this->pdo->query($sql)->fetchAll($format === ARRAY_A ? PDO::FETCH_ASSOC : PDO::FETCH_OBJ); }
    function get_var($sql) { return $this->pdo->query($sql)->fetchColumn(); }
    function get_row($sql) { return $this->pdo->query($sql)->fetch(PDO::FETCH_OBJ) ?: null; }
    function get_col($sql) { return $this->pdo->query($sql)->fetchAll(PDO::FETCH_COLUMN); }
    function insert($table, $data) {
        if ($table === 'wp_vo_schedule' && $this->fail_key && $data['event_key'] === $this->fail_key) return false;
        try {
            $stmt = $this->pdo->prepare('INSERT INTO ' . $table . ' (' . implode(',', array_keys($data)) . ') VALUES (' . implode(',', array_fill(0, count($data), '?')) . ')');
            $stmt->execute(array_values($data));
            $this->insert_id = (int) $this->pdo->lastInsertId();
            return $stmt->rowCount();
        } catch (PDOException $error) { return false; }
    }
    function update($table, $data, $where) {
        $stmt = $this->pdo->prepare('UPDATE ' . $table . ' SET ' . implode(',', array_map(function($field) { return "$field = ?"; }, array_keys($data))) . ' WHERE ' . implode(' AND ', array_map(function($field) { return "$field = ?"; }, array_keys($where))));
        $stmt->execute(array_merge(array_values($data), array_values($where)));
        return $stmt->rowCount();
    }
    function delete($table, $where) {
        $stmt = $this->pdo->prepare('DELETE FROM ' . $table . ' WHERE ' . implode(' AND ', array_map(function($field) { return "$field = ?"; }, array_keys($where))));
        $stmt->execute(array_values($where));
        return $stmt->rowCount();
    }
}
$wpdb = new ScheduleTestDatabase();
$wpdb->pdo->exec("CREATE TABLE wp_vo_subjects (id INTEGER PRIMARY KEY, subject_name TEXT UNIQUE);
CREATE TABLE wp_vo_schedule (id INTEGER PRIMARY KEY,academic_year INTEGER,event_key TEXT,subject_id INTEGER,profile TEXT,class_grades TEXT,event_type TEXT,title TEXT,date_start TEXT,date_end TEXT,time_start TEXT,registration_time TEXT,venue TEXT,address TEXT,notes TEXT,url TEXT,updated_at TEXT,UNIQUE(academic_year,event_key));
CREATE TABLE wp_vo_competition_status (subject_id INTEGER,academic_year INTEGER,current_stage_id INTEGER,is_published INTEGER);
CREATE TABLE wp_vo_stage_types (id INTEGER,slug TEXT);
CREATE TABLE wp_vo_results (id INTEGER,participant_id INTEGER,subject_id INTEGER,academic_year INTEGER,class_grade INTEGER,school_level_score TEXT,score TEXT,status TEXT,is_regional_qualifier INTEGER);
CREATE TABLE wp_vo_schools (id INTEGER,short_name TEXT);
CREATE TABLE wp_vo_participants (id INTEGER,last_name TEXT,first_name TEXT,patronymic TEXT,school_id INTEGER,graduation_year INTEGER);
INSERT INTO wp_vo_subjects VALUES (1,'Математика'),(2,'Физическая культура'),(3,'Информатика (Робототехника)');
INSERT INTO wp_vo_stage_types VALUES (1,'school_stage');
INSERT INTO wp_vo_competition_status VALUES (1,2027,1,1);
INSERT INTO wp_vo_schools VALUES (1,'Школа');
INSERT INTO wp_vo_participants VALUES (1,'Иванов','Иван','Иванович',1,2029);
INSERT INTO wp_vo_results VALUES (1,1,1,2027,9,'25','','Участник',0);");
require VO_DATA_PLUGIN_DIR . 'includes/vo-data-helpers.php';
require VO_DATA_PLUGIN_DIR . 'includes/vo-data-schedule.php';
require VO_DATA_PLUGIN_DIR . 'includes/vo-data-shortcode.php';
