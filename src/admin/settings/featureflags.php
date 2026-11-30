<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2009-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet The NukeViet CMS GitHub project
 */

if (!defined('NV_IS_FILE_SETTINGS')) {
    exit('Stop!!!');
}

use NukeViet\FeatureFlag\FeatureFlag;

$page_title = $nv_Lang->getModule('featureflags');

$ff = FeatureFlag::getInstance();
$ff_table = $ff->table();
$base_url = NV_BASE_ADMINURL . 'index.php?' . NV_LANG_VARIABLE . '=' . NV_LANG_DATA . '&' . NV_NAME_VARIABLE . '=' . $module_name . '&' . NV_OP_VARIABLE . '=' . $op;
$ff_ops = ['eq', 'neq', 'in', 'not_in', 'gte', 'lte', 'exists'];
// Màu cho từng biến thể theo thứ tự, dùng chung cho thanh tỉ lệ và biểu đồ
$ff_palette = ['#1a73e8', '#e8710a', '#12b5cb', '#9334e6', '#e52592', '#188038', '#f9ab00', '#5f6368'];

/**
 * Trả lỗi dạng JSON cho form ajax
 *
 * @param string $mess
 * @param string $input
 */
function ff_error($mess, $input = '')
{
    nv_jsonOutput([
        'status' => 'error',
        'input' => $input,
        'mess' => $mess
    ]);
}

/**
 * Đọc một flag kèm luật theo id
 *
 * @param int $id
 * @return array
 */
function ff_get_flag($id)
{
    global $db, $ff;

    $sth = $db->prepare('SELECT * FROM ' . $ff->table() . ' WHERE id = :id');
    $sth->bindValue(':id', $id, PDO::PARAM_INT);
    $sth->execute();
    $row = $sth->fetch();
    if (empty($row)) {
        return [];
    }
    $row['rules'] = [];
    $sth = $db->prepare('SELECT title, weight, conditions, rollout, status FROM ' . $ff->table('rules') . ' WHERE flag_id = :id ORDER BY weight ASC, id ASC');
    $sth->bindValue(':id', $id, PDO::PARAM_INT);
    $sth->execute();
    while ($rule = $sth->fetch()) {
        $row['rules'][] = [
            'title' => $rule['title'],
            'weight' => (int) $rule['weight'],
            'conditions' => json_decode($rule['conditions'], true) ?: [],
            'rollout' => json_decode($rule['rollout'], true) ?: [],
            'status' => (int) $rule['status']
        ];
    }

    return $row;
}

/**
 * Dữ liệu flag để xuất JSON hoặc ghi lịch sử
 *
 * @param array $row
 * @return array
 */
function ff_export_row($row)
{
    if (empty($row)) {
        return [];
    }

    return [
        'flag_key' => $row['flag_key'],
        'title' => $row['title'],
        'description' => $row['description'],
        'enabled' => (int) $row['enabled'],
        'variants' => json_decode($row['variants'], true) ?: [],
        'off_variant' => $row['off_variant'],
        'default_rollout' => json_decode($row['default_rollout'], true) ?: [],
        'salt' => $row['salt'],
        'bots_off' => (int) $row['bots_off'],
        'rules' => $row['rules'] ?? []
    ];
}

/**
 * Ghi lịch sử thay đổi, nhật ký hệ thống, gọi hook và xóa cache
 *
 * @param int    $flag_id
 * @param string $flag_key
 * @param string $action
 * @param mixed  $before
 * @param mixed  $after
 */
function ff_audit($flag_id, $flag_key, $action, $before, $after)
{
    global $db, $ff, $admin_info, $module_name;

    try {
        $sth = $db->prepare('INSERT INTO ' . $ff->table('audit') . ' (flag_id, flag_key, action, data_before, data_after, userid, add_time) VALUES (:flag_id, :flag_key, :action, :data_before, :data_after, :userid, ' . NV_CURRENTTIME . ')');
        $sth->bindValue(':flag_id', $flag_id, PDO::PARAM_INT);
        $sth->bindValue(':flag_key', $flag_key, PDO::PARAM_STR);
        $sth->bindValue(':action', $action, PDO::PARAM_STR);
        $sth->bindValue(':data_before', empty($before) ? '' : json_encode($before, NV_JSON_ENCODE), PDO::PARAM_STR);
        $sth->bindValue(':data_after', empty($after) ? '' : json_encode($after, NV_JSON_ENCODE), PDO::PARAM_STR);
        $sth->bindValue(':userid', $admin_info['userid'], PDO::PARAM_INT);
        $sth->execute();
    } catch (Throwable $e) {
        trigger_error($e->getMessage());
    }

    nv_insert_logs(NV_LANG_DATA, $module_name, 'LOG_FEATURE_FLAG_' . strtoupper($action), $flag_key, $admin_info['userid']);
    nv_apply_hook('', 'feature_flag_changed', [$flag_id, $flag_key, $action, $before, $after]);
    $ff->clearCache();
}

/**
 * Kiểm tra và chuẩn hóa danh sách biến thể dạng {"a": payload, "b": payload}
 *
 * @param string $raw
 * @return array|string Mảng hợp lệ hoặc thông báo lỗi
 */
function ff_parse_variants($raw)
{
    global $nv_Lang;

    $variants = json_decode($raw, true);
    if (!is_array($variants) or count($variants) < 2 or array_is_list($variants)) {
        return $nv_Lang->getModule('featureflags_err_variants');
    }
    foreach (array_keys($variants) as $key) {
        if (!preg_match('/^[a-zA-Z0-9\_\-]{1,50}$/', (string) $key)) {
            return $nv_Lang->getModule('featureflags_err_variant_key', $key);
        }
    }

    return $variants;
}

/**
 * Kiểm tra và chuẩn hóa phân bổ theo phần vạn
 *
 * @param mixed $rollout
 * @param array $variants
 * @return array|string
 */
function ff_check_rollout($rollout, $variants)
{
    global $nv_Lang;

    if (!is_array($rollout)) {
        return $nv_Lang->getModule('featureflags_err_rollout');
    }
    $list = FeatureFlag::normalizeRollout($rollout);
    $sum = 0;
    foreach ($list as $item) {
        if (!array_key_exists($item['variant'], $variants)) {
            return $nv_Lang->getModule('featureflags_err_rollout_variant', $item['variant']);
        }
        if ($item['weight'] < 0) {
            return $nv_Lang->getModule('featureflags_err_rollout');
        }
        $sum += $item['weight'];
    }
    if ($sum > 10000) {
        return $nv_Lang->getModule('featureflags_err_rollout_sum');
    }

    return $list;
}

/**
 * Kiểm tra và chuẩn hóa danh sách luật
 *
 * @param mixed $rules
 * @param array $variants
 * @return array|string
 */
function ff_check_rules($rules, $variants)
{
    global $nv_Lang, $ff_ops;

    if (!is_array($rules) or !array_is_list($rules)) {
        return $nv_Lang->getModule('featureflags_err_rules');
    }
    $list = [];
    foreach ($rules as $i => $rule) {
        if (!is_array($rule)) {
            return $nv_Lang->getModule('featureflags_err_rules');
        }
        $conditions = $rule['conditions'] ?? [];
        if (!is_array($conditions) or !array_is_list($conditions)) {
            return $nv_Lang->getModule('featureflags_err_rule_cond', $i + 1);
        }
        foreach ($conditions as $cond) {
            if (!is_array($cond) or !preg_match('/^[a-z0-9\_]{1,50}$/', (string) ($cond['attr'] ?? '')) or !in_array($cond['op'] ?? 'eq', $ff_ops, true)) {
                return $nv_Lang->getModule('featureflags_err_rule_cond', $i + 1);
            }
        }
        $rollout = ff_check_rollout($rule['rollout'] ?? null, $variants);
        if (is_string($rollout)) {
            return $nv_Lang->getModule('featureflags_err_rule_rollout', $i + 1) . ' ' . $rollout;
        }
        $list[] = [
            'title' => nv_substr(trim((string) ($rule['title'] ?? '')), 0, 250),
            'weight' => count($list) + 1,
            'conditions' => array_map(function ($c) {
                return ['attr' => $c['attr'], 'op' => $c['op'] ?? 'eq', 'value' => $c['value'] ?? null];
            }, $conditions),
            'rollout' => $rollout,
            'status' => isset($rule['status']) ? (int) (bool) $rule['status'] : 1
        ];
    }

    return $list;
}

/**
 * Lưu flag (thêm mới khi $id = 0) và thay toàn bộ luật
 *
 * @param int   $id
 * @param array $data
 * @return int id của flag
 */
function ff_save_flag($id, $data)
{
    global $db, $ff, $admin_info;

    if ($id > 0) {
        $sth = $db->prepare('UPDATE ' . $ff->table() . ' SET flag_key = :flag_key, title = :title, description = :description, enabled = :enabled, variants = :variants, off_variant = :off_variant, default_rollout = :default_rollout, bots_off = :bots_off, edit_time = ' . NV_CURRENTTIME . ', edit_by = :edit_by WHERE id = :id');
        $sth->bindValue(':id', $id, PDO::PARAM_INT);
    } else {
        $sth = $db->prepare('INSERT INTO ' . $ff->table() . ' (flag_key, title, description, enabled, variants, off_variant, default_rollout, salt, bots_off, add_time, edit_time, edit_by) VALUES (:flag_key, :title, :description, :enabled, :variants, :off_variant, :default_rollout, :salt, :bots_off, ' . NV_CURRENTTIME . ', ' . NV_CURRENTTIME . ', :edit_by)');
        $sth->bindValue(':salt', !empty($data['salt']) ? $data['salt'] : nv_genpass(12), PDO::PARAM_STR);
    }
    $sth->bindValue(':flag_key', $data['flag_key'], PDO::PARAM_STR);
    $sth->bindValue(':title', $data['title'], PDO::PARAM_STR);
    $sth->bindValue(':description', $data['description'], PDO::PARAM_STR);
    $sth->bindValue(':enabled', $data['enabled'], PDO::PARAM_INT);
    $sth->bindValue(':variants', json_encode($data['variants'], NV_JSON_ENCODE), PDO::PARAM_STR);
    $sth->bindValue(':off_variant', $data['off_variant'], PDO::PARAM_STR);
    $sth->bindValue(':default_rollout', json_encode($data['default_rollout'], NV_JSON_ENCODE), PDO::PARAM_STR);
    $sth->bindValue(':bots_off', $data['bots_off'], PDO::PARAM_INT);
    $sth->bindValue(':edit_by', $admin_info['userid'], PDO::PARAM_INT);
    $sth->execute();
    if ($id == 0) {
        $id = (int) $db->lastInsertId();
    }

    $sth = $db->prepare('DELETE FROM ' . $ff->table('rules') . ' WHERE flag_id = :id');
    $sth->bindValue(':id', $id, PDO::PARAM_INT);
    $sth->execute();

    $sth = $db->prepare('INSERT INTO ' . $ff->table('rules') . ' (flag_id, title, weight, conditions, rollout, status) VALUES (:flag_id, :title, :weight, :conditions, :rollout, :status)');
    foreach ($data['rules'] as $rule) {
        $sth->bindValue(':flag_id', $id, PDO::PARAM_INT);
        $sth->bindValue(':title', $rule['title'], PDO::PARAM_STR);
        $sth->bindValue(':weight', $rule['weight'], PDO::PARAM_INT);
        $sth->bindValue(':conditions', json_encode($rule['conditions'], NV_JSON_ENCODE), PDO::PARAM_STR);
        $sth->bindValue(':rollout', json_encode($rule['rollout'], NV_JSON_ENCODE), PDO::PARAM_STR);
        $sth->bindValue(':status', $rule['status'], PDO::PARAM_INT);
        $sth->execute();
    }

    return $id;
}

/**
 * Kiểm tra dữ liệu một flag (từ form hoặc từ tệp nhập)
 *
 * @param array $in
 * @param int   $id     id hiện tại để kiểm tra trùng khóa
 * @return array ['data' => array] hoặc ['error' => string, 'input' => string]
 */
function ff_validate($in, $id = 0)
{
    global $db, $ff, $nv_Lang;

    $data = [];
    $data['flag_key'] = strtolower(trim((string) ($in['flag_key'] ?? '')));
    if ($data['flag_key'] === '' and trim((string) ($in['title'] ?? '')) !== '') {
        $data['flag_key'] = ff_make_key($in['title'], $id);
    }
    if (!preg_match('/^[a-z0-9][a-z0-9\_\.\-]{1,99}$/', $data['flag_key'])) {
        return ['error' => $nv_Lang->getModule('featureflags_err_key'), 'input' => 'flag_key'];
    }
    $sth = $db->prepare('SELECT id FROM ' . $ff->table() . ' WHERE flag_key = :flag_key AND id != :id');
    $sth->bindValue(':flag_key', $data['flag_key'], PDO::PARAM_STR);
    $sth->bindValue(':id', $id, PDO::PARAM_INT);
    $sth->execute();
    if ($sth->fetchColumn()) {
        return ['error' => $nv_Lang->getModule('featureflags_err_key_exists'), 'input' => 'flag_key'];
    }

    $data['title'] = nv_substr(trim(strip_tags((string) ($in['title'] ?? ''))), 0, 250);
    if ($data['title'] === '') {
        $data['title'] = $data['flag_key'];
    }
    $data['description'] = trim(strip_tags((string) ($in['description'] ?? '')));
    $data['enabled'] = empty($in['enabled']) ? 0 : 1;
    $data['bots_off'] = empty($in['bots_off']) ? 0 : 1;
    $data['salt'] = preg_match('/^[a-zA-Z0-9]{4,32}$/', (string) ($in['salt'] ?? '')) ? $in['salt'] : '';

    $variants = is_array($in['variants'] ?? null) ? $in['variants'] : ff_parse_variants((string) ($in['variants'] ?? ''));
    if (is_string($variants)) {
        return ['error' => $variants, 'input' => 'variants'];
    }
    if (is_array($in['variants'] ?? null) and (count($variants) < 2 or array_is_list($variants))) {
        return ['error' => $nv_Lang->getModule('featureflags_err_variants'), 'input' => 'variants'];
    }
    $data['variants'] = $variants;

    $data['off_variant'] = trim((string) ($in['off_variant'] ?? ''));
    if (!array_key_exists($data['off_variant'], $variants)) {
        return ['error' => $nv_Lang->getModule('featureflags_err_off_variant'), 'input' => 'off_variant'];
    }

    $rollout = $in['default_rollout'] ?? [];
    if (is_string($rollout)) {
        $rollout = trim($rollout) === '' ? [] : json_decode($rollout, true);
    }
    $rollout = ff_check_rollout($rollout, $variants);
    if (is_string($rollout)) {
        return ['error' => $rollout, 'input' => 'default_rollout'];
    }
    $data['default_rollout'] = $rollout;

    $rules = $in['rules'] ?? [];
    if (is_string($rules)) {
        $rules = trim($rules) === '' ? [] : json_decode($rules, true);
    }
    $rules = ff_check_rules($rules, $variants);
    if (is_string($rules)) {
        return ['error' => $rules, 'input' => 'rules'];
    }
    $data['rules'] = $rules;

    return ['data' => $data];
}

/**
 * Tạo bảng thống kê nếu site cài từ bản trước chưa có, để quản trị không phải chạy SQL bằng tay
 */
function ff_ensure_stats_tables()
{
    global $db, $ff, $global_config;

    try {
        if ($db->query("SHOW TABLES LIKE " . $db->quote($ff->table('events')))->fetchColumn()) {
            return;
        }
        $db->query('CREATE TABLE IF NOT EXISTS ' . $ff->table('exposures') . " (
            flag_id int(11) unsigned NOT NULL,
            stat_day int(8) unsigned NOT NULL,
            unit_id varchar(40) NOT NULL,
            variant varchar(50) NOT NULL,
            is_user tinyint(1) unsigned NOT NULL DEFAULT '0',
            add_time int(11) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (flag_id, stat_day, unit_id),
            KEY flag_variant (flag_id, stat_day, variant)
        ) ENGINE=InnoDB");
        $db->query('CREATE TABLE IF NOT EXISTS ' . $ff->table('events') . " (
            flag_id int(11) unsigned NOT NULL,
            stat_day int(8) unsigned NOT NULL,
            unit_id varchar(40) NOT NULL,
            event varchar(50) NOT NULL,
            variant varchar(50) NOT NULL,
            is_user tinyint(1) unsigned NOT NULL DEFAULT '0',
            add_time int(11) unsigned NOT NULL DEFAULT '0',
            PRIMARY KEY (flag_id, stat_day, unit_id, event),
            KEY flag_event (flag_id, event, stat_day)
        ) ENGINE=InnoDB");
        if (!isset($global_config['featureflags_tracking'])) {
            ff_set_config('featureflags_tracking', '1');
        }
    } catch (Throwable $e) {
        trigger_error($e->getMessage());
    }
}

/**
 * Ghi một cấu hình chung của hệ thống
 *
 * @param string $name
 * @param string $value
 */
function ff_set_config($name, $value)
{
    global $db, $global_config;

    $sth = $db->prepare('INSERT INTO ' . NV_CONFIG_GLOBALTABLE . " (lang, module, config_name, config_value) VALUES ('sys', 'global', :config_name, :config_value) ON DUPLICATE KEY UPDATE config_value = VALUES(config_value)");
    $sth->bindValue(':config_name', $name, PDO::PARAM_STR);
    $sth->bindValue(':config_value', (string) $value, PDO::PARAM_STR);
    $sth->execute();
    $global_config[$name] = (string) $value;
    nv_save_file_config_global();
}

/**
 * Tạo khóa flag từ tên, ví dụ "Giao diện mới" thành giao_dien_moi, thêm số nếu trùng
 *
 * @param string $title
 * @param int    $id
 * @return string
 */
function ff_make_key($title, $id = 0)
{
    global $db, $ff;

    $base = strtolower(str_replace('-', '_', change_alias(nv_substr((string) $title, 0, 80))));
    $base = trim(preg_replace('/[^a-z0-9\_]+/', '', $base), '_');
    if (strlen($base) < 2) {
        $base = 'flag_' . ($base !== '' ? $base : date('ymdHis'));
    }
    $key = $base;
    $sth = $db->prepare('SELECT COUNT(*) FROM ' . $ff->table() . ' WHERE flag_key = :flag_key AND id != :id');
    for ($i = 2; $i < 100; ++$i) {
        $sth->bindValue(':flag_key', $key, PDO::PARAM_STR);
        $sth->bindValue(':id', $id, PDO::PARAM_INT);
        $sth->execute();
        if (!$sth->fetchColumn()) {
            break;
        }
        $key = $base . '_' . $i;
    }

    return $key;
}

/**
 * Tên hiển thị của các biến thể: lấy "label" trong dữ liệu biến thể, không có thì dùng mã biến thể
 *
 * @param array $variants
 * @return array mã => tên
 */
function ff_variant_labels($variants)
{
    $labels = [];
    foreach ($variants as $key => $payload) {
        $label = is_array($payload) ? trim((string) ($payload['label'] ?? '')) : '';
        if ($label === '' and is_array($payload) and !empty($payload['theme'])) {
            $label = (string) $payload['theme'];
        }
        $labels[(string) $key] = $label !== '' ? $label : (string) $key;
    }

    return $labels;
}

/**
 * Đoán kiểu flag để hiện form phù hợp: theme (đổi giao diện), toggle (bật/tắt), advanced (tùy chỉnh)
 *
 * @param array $variants
 * @return string
 */
function ff_detect_type($variants)
{
    $keys = array_map('strval', array_keys($variants));
    foreach ($variants as $payload) {
        if (is_array($payload) and !empty($payload['theme'])) {
            return 'theme';
        }
    }
    sort($keys);
    if ($keys === ['off', 'on']) {
        foreach ($variants as $payload) {
            if ($payload !== null and !(is_array($payload) and array_diff(array_keys($payload), ['label']) === [])) {
                return 'advanced';
            }
        }

        return 'toggle';
    }

    return 'advanced';
}

/**
 * Đổi phân bổ dạng phần vạn sang phần trăm theo biến thể
 *
 * @param array $rollout
 * @return array mã => phần trăm
 */
function ff_rollout_percent($rollout)
{
    $out = [];
    foreach (FeatureFlag::normalizeRollout(is_array($rollout) ? $rollout : []) as $item) {
        $out[$item['variant']] = ($out[$item['variant']] ?? 0) + $item['weight'] / 100;
    }

    return $out;
}

/**
 * Số người khác nhau đã thấy từng biến thể từ một ngày trở đi
 *
 * @param int      $from_day YYYYMMDD
 * @param int|null $flag_id  null là mọi flag
 * @return array [flag_id][variant] => ['people', 'guests']
 */
function ff_people_by_variant($from_day, $flag_id = null)
{
    global $db, $ff;

    $out = [];
    $sql = 'SELECT flag_id, variant, COUNT(DISTINCT unit_id) people, COUNT(DISTINCT CASE WHEN is_user = 0 THEN unit_id END) guests FROM ' . $ff->table('exposures') . ' WHERE stat_day >= ' . (int) $from_day . ($flag_id !== null ? ' AND flag_id = ' . (int) $flag_id : '') . ' GROUP BY flag_id, variant';
    try {
        $result = $db->query($sql);
        while ($row = $result->fetch()) {
            $out[(int) $row['flag_id']][$row['variant']] = ['people' => (int) $row['people'], 'guests' => (int) $row['guests']];
        }
    } catch (Throwable $e) {
        trigger_error($e->getMessage());
    }

    return $out;
}

/**
 * Tổng số người khác nhau đã thấy flag (một người có thể đổi biến thể nên không cộng từ từng biến thể)
 *
 * @param int      $from_day
 * @param int|null $flag_id
 * @return array [flag_id] => ['people', 'guests']
 */
function ff_people_total($from_day, $flag_id = null)
{
    global $db, $ff;

    $out = [];
    $sql = 'SELECT flag_id, COUNT(DISTINCT unit_id) people, COUNT(DISTINCT CASE WHEN is_user = 0 THEN unit_id END) guests FROM ' . $ff->table('exposures') . ' WHERE stat_day >= ' . (int) $from_day . ($flag_id !== null ? ' AND flag_id = ' . (int) $flag_id : '') . ' GROUP BY flag_id';
    try {
        $result = $db->query($sql);
        while ($row = $result->fetch()) {
            $out[(int) $row['flag_id']] = ['people' => (int) $row['people'], 'guests' => (int) $row['guests']];
        }
    } catch (Throwable $e) {
        trigger_error($e->getMessage());
    }

    return $out;
}

/**
 * Danh sách biến thể kèm tên, màu, số người trong một khoảng để hiện thanh tỉ lệ
 *
 * @param array $variants
 * @param array $people   [variant] => ['people', 'guests']
 * @return array
 */
function ff_variant_rows($variants, $people)
{
    global $ff_palette;

    $labels = ff_variant_labels($variants);
    $total = 0;
    foreach ($labels as $key => $label) {
        $total += $people[$key]['people'] ?? 0;
    }
    $rows = [];
    $i = 0;
    foreach ($labels as $key => $label) {
        $n = $people[$key]['people'] ?? 0;
        $rows[] = [
            'key' => $key,
            'label' => $label,
            'color' => $ff_palette[$i++ % count($ff_palette)],
            'people' => $n,
            'guests' => $people[$key]['guests'] ?? 0,
            'members' => $n - ($people[$key]['guests'] ?? 0),
            'share' => $total > 0 ? round($n * 100 / $total, 1) : 0
        ];
    }

    return $rows;
}

ff_ensure_stats_tables();

// Các trường JSON đọc không qua bộ lọc vì bộ lọc mã hóa dấu nháy, dữ liệu được json_decode và kiểm tra chặt trước khi lưu
$id = $nv_Request->get_int('id', 'get,post', -1);

// Xuất toàn bộ flag ra tệp JSON
if ($nv_Request->isset_request('export', 'get')) {
    if (!csrf_check($nv_Request->get_string('checkss', 'get'), $csrf_key)) {
        nv_redirect_location($base_url);
    }
    $flags = [];
    $result = $db->query('SELECT id FROM ' . $ff_table . ' ORDER BY flag_key ASC');
    while ($fid = $result->fetchColumn()) {
        $flags[] = ff_export_row(ff_get_flag((int) $fid));
    }
    $json = json_encode([
        'version' => 1,
        'exported_at' => gmdate('c', NV_CURRENTTIME),
        'flags' => $flags
    ], NV_JSON_ENCODE | JSON_PRETTY_PRINT);

    nv_insert_logs(NV_LANG_DATA, $module_name, 'LOG_FEATURE_FLAG_EXPORT', count($flags), $admin_info['userid']);

    nv_htmlOutput($json, 'json', [
        'Content-Disposition' => 'attachment; filename="feature-flags-' . date('Ymd-His', NV_CURRENTTIME) . '.json"'
    ]);
}

// Các thao tác POST đều kiểm tra checkss
if ($nv_Request->get_title('ffaction', 'post', '') != '') {
    if (!csrf_check($nv_Request->get_string('checkss', 'post'), $csrf_key)) {
        ff_error($nv_Lang->getGlobal('error_checkss'));
    }
    $ffaction = $nv_Request->get_title('ffaction', 'post', '');

    // Cấu hình chung
    if ($ffaction == 'settings') {
        $config = [
            'featureflags_disable_all' => (string) ($nv_Request->get_int('featureflags_disable_all', 'post', 0) ? 1 : 0),
            'featureflags_tracking' => (string) ($nv_Request->get_int('featureflags_tracking', 'post', 0) ? 1 : 0),
            'featureflags_cache_ttl' => (string) max(0, $nv_Request->get_int('featureflags_cache_ttl', 'post', 0))
        ];
        if ($nv_Request->isset_request('featureflags_theme_flag', 'post')) {
            $theme_flag = $nv_Request->get_title('featureflags_theme_flag', 'post', '');
            if ($theme_flag !== '' and !preg_match('/^[a-z0-9][a-z0-9\_\.\-]{1,99}$/', $theme_flag)) {
                ff_error($nv_Lang->getModule('featureflags_err_key'), 'featureflags_theme_flag');
            }
            $config['featureflags_theme_flag'] = $theme_flag;
        }
        foreach ($config as $config_name => $config_value) {
            ff_set_config($config_name, $config_value);
        }
        nv_insert_logs(NV_LANG_DATA, $module_name, 'LOG_FEATURE_FLAG_SETTINGS', json_encode($config, NV_JSON_ENCODE), $admin_info['userid']);
        $ff->clearCache();

        nv_jsonOutput([
            'status' => 'OK',
            'mess' => $nv_Lang->getGlobal('save_success'),
            'refresh' => 1
        ]);
    }

    // Thêm, sửa flag
    if ($ffaction == 'save') {
        $before = [];
        if ($id > 0) {
            $before = ff_get_flag($id);
            if (empty($before)) {
                ff_error($nv_Lang->getModule('featureflags_err_not_found'));
            }
        }
        if (trim($nv_Request->get_title('title', 'post', '')) === '') {
            ff_error($nv_Lang->getModule('featureflags_err_title'), 'title');
        }
        $check = ff_validate([
            'flag_key' => $nv_Request->get_title('flag_key', 'post', ''),
            'title' => $nv_Request->get_title('title', 'post', ''),
            'description' => $nv_Request->get_textarea('description', '', ''),
            'enabled' => $nv_Request->get_int('enabled', 'post', 0),
            'bots_off' => $nv_Request->get_int('bots_off', 'post', 0),
            'variants' => $nv_Request->get_string('variants', 'post', '', false, false),
            'off_variant' => $nv_Request->get_title('off_variant', 'post', ''),
            'default_rollout' => $nv_Request->get_string('default_rollout', 'post', '', false, false),
            'rules' => $nv_Request->get_string('rules', 'post', '', false, false),
            'salt' => $before['salt'] ?? ''
        ], max(0, $id));
        if (isset($check['error'])) {
            ff_error($check['error'], $check['input']);
        }

        try {
            $db->beginTransaction();
            $new_id = ff_save_flag(max(0, $id), $check['data']);
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            trigger_error($e->getMessage());
            ff_error($nv_Lang->getModule('featureflags_err_save'));
        }
        ff_audit($new_id, $check['data']['flag_key'], $id > 0 ? 'edit' : 'add', ff_export_row($before), ff_export_row(ff_get_flag($new_id)));

        // Flag dùng để chọn giao diện cho toàn site
        $current_theme_flag = (string) ($global_config['featureflags_theme_flag'] ?? '');
        $was_theme_flag = $current_theme_flag !== '' && ($current_theme_flag === $check['data']['flag_key'] or $current_theme_flag === ($before['flag_key'] ?? null));
        if ($nv_Request->get_int('use_theme', 'post', 0)) {
            if ($current_theme_flag !== $check['data']['flag_key']) {
                ff_set_config('featureflags_theme_flag', $check['data']['flag_key']);
            }
        } elseif ($was_theme_flag) {
            ff_set_config('featureflags_theme_flag', '');
        }

        nv_jsonOutput([
            'status' => 'OK',
            'mess' => $nv_Lang->getGlobal('save_success'),
            'redirect' => $base_url . '&id=' . $new_id
        ]);
    }

    $flag = $id > 0 ? ff_get_flag($id) : [];
    if (in_array($ffaction, ['toggle', 'delete', 'add_override', 'del_override'], true) and empty($flag)) {
        ff_error($nv_Lang->getModule('featureflags_err_not_found'));
    }

    // Bật tắt nhanh (kill switch)
    if ($ffaction == 'toggle') {
        $enabled = empty($flag['enabled']) ? 1 : 0;
        $sth = $db->prepare('UPDATE ' . $ff_table . ' SET enabled = :enabled, edit_time = ' . NV_CURRENTTIME . ', edit_by = :edit_by WHERE id = :id');
        $sth->bindValue(':enabled', $enabled, PDO::PARAM_INT);
        $sth->bindValue(':edit_by', $admin_info['userid'], PDO::PARAM_INT);
        $sth->bindValue(':id', $id, PDO::PARAM_INT);
        $sth->execute();
        ff_audit($id, $flag['flag_key'], $enabled ? 'enable' : 'disable', ['enabled' => (int) $flag['enabled']], ['enabled' => $enabled]);

        nv_jsonOutput([
            'status' => 'OK',
            'mess' => $nv_Lang->getGlobal('save_success'),
            'refresh' => 1
        ]);
    }

    // Xóa flag
    if ($ffaction == 'delete') {
        if (($global_config['featureflags_theme_flag'] ?? '') === $flag['flag_key']) {
            ff_set_config('featureflags_theme_flag', '');
        }
        foreach (['', 'rules', 'overrides', 'exposures', 'events'] as $suffix) {
            $sth = $db->prepare('DELETE FROM ' . $ff->table($suffix) . ' WHERE ' . ($suffix == '' ? 'id' : 'flag_id') . ' = :id');
            $sth->bindValue(':id', $id, PDO::PARAM_INT);
            $sth->execute();
        }
        ff_audit($id, $flag['flag_key'], 'delete', ff_export_row($flag), []);

        nv_jsonOutput([
            'status' => 'OK',
            'mess' => $nv_Lang->getModule('featureflags_deleted'),
            'redirect' => $base_url
        ]);
    }

    // Gán cứng biến thể cho một thành viên hoặc một phiên
    if ($ffaction == 'add_override') {
        $subject_type = $nv_Request->get_title('subject_type', 'post', 'user') == 'session' ? 'session' : 'user';
        $subject = $nv_Request->get_title('subject', 'post', '');
        $variant = $nv_Request->get_title('variant', 'post', '');
        $variants = json_decode($flag['variants'], true) ?: [];
        if (!array_key_exists($variant, $variants)) {
            ff_error($nv_Lang->getModule('featureflags_err_rollout_variant', $variant), 'variant');
        }
        if ($subject_type == 'user') {
            $sth = $db->prepare('SELECT userid, username FROM ' . NV_USERS_GLOBALTABLE . ' WHERE ' . (preg_match('/^[0-9]+$/', $subject) ? 'userid = :subject' : 'username = :subject'));
            $sth->bindValue(':subject', $subject, PDO::PARAM_STR);
            $sth->execute();
            $user = $sth->fetch();
            if (empty($user)) {
                ff_error($nv_Lang->getModule('featureflags_err_user'), 'subject');
            }
            $subject_id = (string) $user['userid'];
            $note = $user['username'];
        } else {
            if (!preg_match('/^[a-f0-9]{16,32}$/', $subject)) {
                ff_error($nv_Lang->getModule('featureflags_err_session'), 'subject');
            }
            $subject_id = $subject;
            $note = '';
        }
        $sth = $db->prepare('DELETE FROM ' . $ff->table('overrides') . ' WHERE flag_id = :flag_id AND subject_type = :subject_type AND subject_id = :subject_id');
        $sth->bindValue(':flag_id', $id, PDO::PARAM_INT);
        $sth->bindValue(':subject_type', $subject_type, PDO::PARAM_STR);
        $sth->bindValue(':subject_id', $subject_id, PDO::PARAM_STR);
        $sth->execute();
        $sth = $db->prepare('INSERT INTO ' . $ff->table('overrides') . ' (flag_id, subject_type, subject_id, variant, note, add_time, add_by) VALUES (:flag_id, :subject_type, :subject_id, :variant, :note, ' . NV_CURRENTTIME . ', :add_by)');
        $sth->bindValue(':flag_id', $id, PDO::PARAM_INT);
        $sth->bindValue(':subject_type', $subject_type, PDO::PARAM_STR);
        $sth->bindValue(':subject_id', $subject_id, PDO::PARAM_STR);
        $sth->bindValue(':variant', $variant, PDO::PARAM_STR);
        $sth->bindValue(':note', $note, PDO::PARAM_STR);
        $sth->bindValue(':add_by', $admin_info['userid'], PDO::PARAM_INT);
        $sth->execute();
        ff_audit($id, $flag['flag_key'], 'override_add', [], ['subject_type' => $subject_type, 'subject_id' => $subject_id, 'variant' => $variant]);

        nv_jsonOutput([
            'status' => 'OK',
            'mess' => $nv_Lang->getGlobal('save_success'),
            'refresh' => 1
        ]);
    }

    // Xóa một ghi đè
    if ($ffaction == 'del_override') {
        $oid = $nv_Request->get_int('oid', 'post', 0);
        $sth = $db->prepare('SELECT * FROM ' . $ff->table('overrides') . ' WHERE id = :oid AND flag_id = :flag_id');
        $sth->bindValue(':oid', $oid, PDO::PARAM_INT);
        $sth->bindValue(':flag_id', $id, PDO::PARAM_INT);
        $sth->execute();
        $override = $sth->fetch();
        if (!empty($override)) {
            $sth = $db->prepare('DELETE FROM ' . $ff->table('overrides') . ' WHERE id = :oid');
            $sth->bindValue(':oid', $oid, PDO::PARAM_INT);
            $sth->execute();
            ff_audit($id, $flag['flag_key'], 'override_del', ['subject_type' => $override['subject_type'], 'subject_id' => $override['subject_id'], 'variant' => $override['variant']], []);
        }

        nv_jsonOutput([
            'status' => 'OK',
            'mess' => $nv_Lang->getModule('featureflags_deleted'),
            'refresh' => 1
        ]);
    }

    // Nhập flag từ JSON đã xuất (local lên production)
    if ($ffaction == 'import') {
        $raw = $nv_Request->get_string('import_json', 'post', '', false, false);
        $data = json_decode($raw, true);
        if (!is_array($data) or !isset($data['flags']) or !is_array($data['flags'])) {
            ff_error($nv_Lang->getModule('featureflags_err_import'), 'import_json');
        }
        $checked = [];
        foreach ($data['flags'] as $item) {
            if (!is_array($item)) {
                ff_error($nv_Lang->getModule('featureflags_err_import'), 'import_json');
            }
            $sth = $db->prepare('SELECT id FROM ' . $ff_table . ' WHERE flag_key = :flag_key');
            $sth->bindValue(':flag_key', strtolower(trim((string) ($item['flag_key'] ?? ''))), PDO::PARAM_STR);
            $sth->execute();
            $exists_id = (int) $sth->fetchColumn();
            $check = ff_validate($item, $exists_id);
            if (isset($check['error'])) {
                ff_error(($item['flag_key'] ?? '?') . ': ' . $check['error'], 'import_json');
            }
            $checked[] = [$exists_id, $check['data']];
        }

        $count = 0;
        try {
            $db->beginTransaction();
            $done = [];
            foreach ($checked as [$exists_id, $item]) {
                $before = $exists_id > 0 ? ff_export_row(ff_get_flag($exists_id)) : [];
                $new_id = ff_save_flag($exists_id, $item);
                $done[] = [$new_id, $item['flag_key'], $exists_id > 0 ? 'import_update' : 'import_add', $before];
                ++$count;
            }
            $db->commit();
        } catch (Throwable $e) {
            $db->rollBack();
            trigger_error($e->getMessage());
            ff_error($nv_Lang->getModule('featureflags_err_save'));
        }
        foreach ($done as [$new_id, $key, $action, $before]) {
            ff_audit($new_id, $key, $action, $before, ff_export_row(ff_get_flag($new_id)));
        }

        nv_jsonOutput([
            'status' => 'OK',
            'mess' => $nv_Lang->getModule('featureflags_imported', $count),
            'refresh' => 1
        ]);
    }

    ff_error($nv_Lang->getModule('featureflags_err_request'));
}

$tpl = new \NukeViet\Template\NVSmarty();
$tpl->setTemplateDir(get_module_tpl_dir('featureflags.tpl'));
$tpl->registerPlugin('modifier', 'nv_number_format', 'nv_number_format');
$tpl->registerPlugin('modifier', 'count', 'count');
$tpl->assign('LANG', $nv_Lang);
$tpl->assign('MODULE_NAME', $module_name);
$tpl->assign('OP', $op);
$tpl->assign('BASE_URL', $base_url);
$tpl->assign('CHECKSS', csrf_create($csrf_key));

$theme_flag = (string) ($global_config['featureflags_theme_flag'] ?? '');
$day_today = FeatureFlag::statDay();
$day_7 = FeatureFlag::statDay(NV_CURRENTTIME - 6 * 86400);
$day_30 = FeatureFlag::statDay(NV_CURRENTTIME - 29 * 86400);

if ($id > 0 and $nv_Request->isset_request('stats', 'get')) {
    // Trang kết quả của một flag
    $flag = ff_get_flag($id);
    if (empty($flag)) {
        nv_redirect_location($base_url);
    }
    $variants = json_decode($flag['variants'], true) ?: [];
    $labels = ff_variant_labels($variants);
    $p_today = ff_people_by_variant($day_today, $id)[$id] ?? [];
    $p_7 = ff_people_by_variant($day_7, $id)[$id] ?? [];
    $p_30 = ff_people_by_variant($day_30, $id)[$id] ?? [];

    $rows = ff_variant_rows($variants, $p_7);
    foreach ($rows as &$row) {
        $row['today'] = $p_today[$row['key']]['people'] ?? 0;
        $row['month'] = $p_30[$row['key']]['people'] ?? 0;
        $row['month_guests'] = $p_30[$row['key']]['guests'] ?? 0;
    }
    unset($row);

    // Số người mỗi ngày theo biến thể trong 30 ngày
    $days = [];
    for ($t = NV_CURRENTTIME - 29 * 86400; $t <= NV_CURRENTTIME; $t += 86400) {
        $days[FeatureFlag::statDay($t)] = date('d/m', $t);
    }
    $daily = [];
    $sth = $db->prepare('SELECT stat_day, variant, COUNT(*) num FROM ' . $ff->table('exposures') . ' WHERE flag_id = :id AND stat_day >= :day GROUP BY stat_day, variant');
    $sth->bindValue(':id', $id, PDO::PARAM_INT);
    $sth->bindValue(':day', $day_30, PDO::PARAM_INT);
    $sth->execute();
    while ($r = $sth->fetch()) {
        $daily[$r['variant']][(int) $r['stat_day']] = (int) $r['num'];
    }
    $chart = ['categories' => array_values($days), 'series' => [], 'colors' => []];
    foreach ($rows as $row) {
        $data = [];
        foreach (array_keys($days) as $d) {
            $data[] = $daily[$row['key']][$d] ?? 0;
        }
        $chart['series'][] = ['name' => $row['label'], 'data' => $data];
        $chart['colors'][] = $row['color'];
    }

    // Sự kiện chuyển đổi trong 30 ngày, tỉ lệ = số người làm sự kiện / số người thấy biến thể
    $events = [];
    $sth = $db->prepare('SELECT event, variant, COUNT(DISTINCT unit_id) num FROM ' . $ff->table('events') . ' WHERE flag_id = :id AND stat_day >= :day GROUP BY event, variant ORDER BY event');
    $sth->bindValue(':id', $id, PDO::PARAM_INT);
    $sth->bindValue(':day', $day_30, PDO::PARAM_INT);
    $sth->execute();
    while ($r = $sth->fetch()) {
        $events[$r['event']][$r['variant']] = (int) $r['num'];
    }
    $event_rows = [];
    foreach ($events as $event => $by_variant) {
        $cells = [];
        $best = null;
        foreach ($rows as $row) {
            $n = $by_variant[$row['key']] ?? 0;
            $rate = $row['month'] > 0 ? round($n * 100 / $row['month'], 1) : 0;
            $cells[] = ['num' => $n, 'rate' => $rate];
            if ($rate > 0 and ($best === null or $rate > $cells[$best]['rate'])) {
                $best = count($cells) - 1;
            }
        }
        if ($best !== null) {
            $cells[$best]['best'] = true;
        }
        $event_rows[] = ['event' => $event, 'cells' => $cells];
    }

    $total_7 = ff_people_total($day_7, $id)[$id] ?? ['people' => 0, 'guests' => 0];
    $total_30 = ff_people_total($day_30, $id)[$id] ?? ['people' => 0, 'guests' => 0];
    $total_today = ff_people_total($day_today, $id)[$id] ?? ['people' => 0, 'guests' => 0];

    $page_title = $nv_Lang->getModule('featureflags_stats_of', $flag['title']);
    $tpl->assign('ID', $id);
    $tpl->assign('FLAG', $flag);
    $tpl->assign('ROWS', $rows);
    $tpl->assign('TOTAL', ['today' => $total_today, 'week' => $total_7, 'month' => $total_30]);
    $tpl->assign('CHART', json_encode($chart, NV_JSON_ENCODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    $tpl->assign('EVENTS', $event_rows);
    $tpl->assign('TRACKING', !isset($global_config['featureflags_tracking']) or !empty($global_config['featureflags_tracking']));
    $tpl->assign('IS_THEME_FLAG', $theme_flag !== '' and $theme_flag === $flag['flag_key']);
    $tpl->assign('OFF_LABEL', $labels[$flag['off_variant']] ?? $flag['off_variant']);
    $contents = $tpl->fetch('featureflags-stats.tpl');
} elseif ($id >= 0) {
    // Trang thêm, sửa một flag
    $groups = [];
    foreach (nv_groups_list() as $gid => $gtitle) {
        if (!in_array((int) $gid, [4, 5, 6], true)) {
            $groups[] = ['id' => (int) $gid, 'title' => strip_tags((string) $gtitle)];
        }
    }
    $langs = [];
    foreach ($global_config['allow_sitelangs'] as $lang_i) {
        $langs[] = ['code' => $lang_i, 'name' => $language_array[$lang_i]['name'] ?? $lang_i];
    }
    // Giao diện đã thiết lập trong Quản lý giao diện
    $themes = [];
    $result = $db->query('SELECT DISTINCT theme FROM ' . NV_PREFIXLANG . '_modthemes WHERE func_id = 0 ORDER BY theme');
    while ($theme = $result->fetchColumn()) {
        if (!preg_match($global_config['check_theme'], $theme) or !is_file(NV_ROOTDIR . '/themes/' . $theme . '/config.ini')) {
            continue;
        }
        $name = $theme;
        $xml = @simplexml_load_file(NV_ROOTDIR . '/themes/' . $theme . '/config.ini');
        if ($xml !== false and !empty($xml->info->name)) {
            $name = (string) $xml->info->name;
        }
        $themes[] = [
            'value' => $theme,
            'name' => $name . ($theme == $global_config['site_theme'] ? ' (' . $nv_Lang->getModule('featureflags_theme_current') . ')' : ''),
            'current' => $theme == $global_config['site_theme']
        ];
    }

    $overrides = [];
    $audits = [];
    if ($id > 0) {
        $flag = ff_get_flag($id);
        if (empty($flag)) {
            nv_redirect_location($base_url);
        }
        $export = ff_export_row($flag);
        $page_title = $nv_Lang->getModule('featureflags_edit', $flag['title']);
        $labels = ff_variant_labels($export['variants']);

        $sth = $db->prepare('SELECT * FROM ' . $ff->table('overrides') . ' WHERE flag_id = :id ORDER BY subject_type ASC, id DESC');
        $sth->bindValue(':id', $id, PDO::PARAM_INT);
        $sth->execute();
        while ($row = $sth->fetch()) {
            $row['label'] = $labels[$row['variant']] ?? $row['variant'];
            $overrides[] = $row;
        }

        $sth = $db->prepare('SELECT a.*, u.username FROM ' . $ff->table('audit') . ' a LEFT JOIN ' . NV_USERS_GLOBALTABLE . ' u ON a.userid = u.userid WHERE a.flag_id = :id ORDER BY a.id DESC LIMIT 30');
        $sth->bindValue(':id', $id, PDO::PARAM_INT);
        $sth->execute();
        while ($row = $sth->fetch()) {
            $row['time'] = nv_datetime_format($row['add_time']);
            $row['action_text'] = $nv_Lang->existsModule('featureflags_act_' . $row['action']) ? $nv_Lang->getModule('featureflags_act_' . $row['action']) : $row['action'];
            $audits[] = $row;
        }
        $tpl->assign('VARIANT_LABELS', $labels);
    } else {
        $page_title = $nv_Lang->getModule('featureflags_add');
        $export = [
            'flag_key' => '',
            'title' => '',
            'description' => '',
            'enabled' => 0,
            'bots_off' => 1,
            'variants' => [],
            'off_variant' => '',
            'default_rollout' => [],
            'rules' => []
        ];
        $tpl->assign('VARIANT_LABELS', []);
    }

    // Dữ liệu cho form dựng bằng JS, mọi giá trị đều được JS escape khi hiển thị
    $form_variants = [];
    foreach ($export['variants'] as $key => $payload) {
        $extra = is_array($payload) ? array_diff_key($payload, ['label' => 1, 'theme' => 1]) : $payload;
        $form_variants[] = [
            'key' => (string) $key,
            'label' => is_array($payload) ? (string) ($payload['label'] ?? '') : '',
            'theme' => is_array($payload) ? (string) ($payload['theme'] ?? '') : '',
            'extra' => ($extra === null or $extra === []) ? '' : json_encode($extra, NV_JSON_ENCODE | JSON_PRETTY_PRINT)
        ];
    }
    $form_rules = [];
    foreach ($export['rules'] as $rule) {
        $form_rules[] = [
            'title' => $rule['title'],
            'status' => (int) $rule['status'],
            'conditions' => $rule['conditions'],
            'split' => ff_rollout_percent($rule['rollout'])
        ];
    }
    $ffdata = [
        'id' => $id,
        'flag_key' => $export['flag_key'],
        'type' => $id > 0 ? ff_detect_type($export['variants']) : 'theme',
        'variants' => $form_variants,
        'off_variant' => $export['off_variant'],
        'split' => ff_rollout_percent($export['default_rollout']),
        'rules' => $form_rules,
        'options' => ['themes' => $themes, 'groups' => $groups, 'langs' => $langs],
        'lang' => []
    ];
    foreach ([
        'toggle_off_label', 'toggle_on_label', 'new_theme_a', 'new_theme_b', 'new_variant', 'variant_label', 'variant_theme',
        'theme_pick', 'variant_default', 'variant_remove', 'variant_extra', 'variant_extra_des', 'split_over', 'split_rest',
        'split_total', 'segment_if', 'segment_and', 'cond_raw', 'f_audience', 'f_device', 'f_lang', 'f_country', 'op_is',
        'op_not', 'v_country_ph', 'v_guest', 'v_member', 'v_group', 'v_mobile', 'v_desktop', 'cond_remove', 'segment',
        'segment_off', 'segment_remove', 'cond_add', 'segment_then', 'type_change_confirm', 'err_title', 'err_min_variants',
        'err_label', 'err_label_dup', 'err_theme', 'err_extra', 'err_split', 'err_cond'
    ] as $js_key) {
        $ffdata['lang'][$js_key] = $nv_Lang->getModule('featureflags_' . $js_key);
    }

    $tpl->assign('ID', $id);
    $tpl->assign('FORM', $export);
    $tpl->assign('USE_THEME', $id > 0 ? ($theme_flag !== '' and $theme_flag === $export['flag_key']) : ($theme_flag === ''));
    $tpl->assign('FFDATA', json_encode($ffdata, NV_JSON_ENCODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT));
    $tpl->assign('OVERRIDES', $overrides);
    $tpl->assign('AUDITS', $audits);
    $contents = $tpl->fetch('featureflags-form.tpl');
} else {
    // Danh sách flag dạng thẻ
    $p_7 = ff_people_by_variant($day_7);
    $totals = ff_people_total($day_7);
    $flags = [];
    $result = $db->query('SELECT f.*, (SELECT COUNT(*) FROM ' . $ff->table('rules') . ' r WHERE r.flag_id = f.id) num_rules, (SELECT COUNT(*) FROM ' . $ff->table('overrides') . ' o WHERE o.flag_id = f.id) num_overrides FROM ' . $ff_table . ' f ORDER BY f.enabled DESC, f.edit_time DESC');
    while ($row = $result->fetch()) {
        $fid = (int) $row['id'];
        $variants = json_decode($row['variants'], true) ?: [];
        $labels = ff_variant_labels($variants);
        $row['edit_time'] = nv_datetime_format($row['edit_time']);
        $row['variant_rows'] = ff_variant_rows($variants, $p_7[$fid] ?? []);
        $row['people'] = $totals[$fid]['people'] ?? 0;
        $row['guests'] = $totals[$fid]['guests'] ?? 0;
        $row['off_label'] = $labels[$row['off_variant']] ?? $row['off_variant'];
        $row['is_theme_flag'] = ($theme_flag !== '' and $theme_flag === $row['flag_key']);
        $row['type'] = ff_detect_type($variants);
        $flags[] = $row;
    }
    $tpl->assign('FLAGS', $flags);
    $tpl->assign('CONFIG', [
        'featureflags_disable_all' => (int) ($global_config['featureflags_disable_all'] ?? 0),
        'featureflags_tracking' => (int) ($global_config['featureflags_tracking'] ?? 1),
        'featureflags_cache_ttl' => (int) ($global_config['featureflags_cache_ttl'] ?? 0)
    ]);
    $tpl->assign('EXPORT_URL', $base_url . '&export=1&checkss=' . csrf_create($csrf_key));
    $contents = $tpl->fetch('featureflags.tpl');
}

include NV_ROOTDIR . '/includes/header.php';
echo nv_admin_theme($contents);
include NV_ROOTDIR . '/includes/footer.php';
