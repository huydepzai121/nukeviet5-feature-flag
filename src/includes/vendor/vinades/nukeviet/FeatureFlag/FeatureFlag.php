<?php

/**
 * NukeViet Content Management System
 * @version 5.x
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2009-2026 VINADES.,JSC. All rights reserved
 * @license GNU/GPL version 2 or any later version
 * @see https://github.com/nukeviet The NukeViet CMS GitHub project
 */

declare(strict_types=1);

namespace NukeViet\FeatureFlag;

use PDO;
use Throwable;

/**
 * NukeViet\FeatureFlag\FeatureFlag
 *
 * Dịch vụ feature flag dùng chung cho toàn hệ thống: đọc bộ luật từ cache/CSDL,
 * dựng ngữ cảnh người truy cập, tính biến thể và nhớ kết quả trong một request.
 *
 * @package NukeViet\FeatureFlag
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2009-2026 VINADES.,JSC. All rights reserved
 * @version 5.x
 * @access public
 */
class FeatureFlag
{
    /** Tên module dùng để lưu cache bộ luật */
    public const CACHE_MODULE = 'featureflags';

    /** Tên tệp cache bộ luật */
    public const CACHE_FILE = 'ruleset.cache';

    /** Cookie định danh khách chưa đăng nhập để chia bucket ổn định */
    public const UNIT_COOKIE = 'nv_ffid';

    /** Số ngày giữ dữ liệu thống kê */
    public const STATS_KEEP_DAYS = 180;

    /** Lý do không ghi nhận vào thống kê (flag không chạy hoặc máy tìm kiếm) */
    private const UNTRACKED_REASONS = [
        Evaluator::REASON_NOT_FOUND,
        Evaluator::REASON_GLOBAL_OFF,
        Evaluator::REASON_KILLED,
        Evaluator::REASON_BOT
    ];

    private static ?FeatureFlag $instance = null;

    private $db;
    private $cache;
    private string $tablePrefix;
    private bool $globalOff;
    private int $cacheTtl;
    private bool $tracking;

    /** @var array<string, bool> Lượt đã ghi trong request để không ghi lại */
    private array $tracked = [];

    /** @var array<string, array>|null Bộ luật đã chuẩn hóa, khóa là flag_key */
    private ?array $ruleset = null;

    /** @var array<string, array> Kết quả đã tính trong request */
    private array $memo = [];

    private ?array $context = null;

    /** @var array<int, string>|null Ghi đè của thành viên: flag_id => variant */
    private ?array $userOverrides = null;

    /** @var array<int, string>|null Ghi đè của phiên: flag_id => variant */
    private ?array $sessionOverrides = null;

    /**
     * @param mixed  $db          Đối tượng CSDL NukeViet (PDO)
     * @param mixed  $cache       Đối tượng $nv_Cache, có thể null
     * @param string $tablePrefix Tiền tố bảng, ví dụ nv5
     * @param bool   $globalOff   Tắt toàn bộ feature flag
     * @param int    $cacheTtl    Thời gian sống của cache bộ luật (giây), 0 là không hết hạn
     * @param bool   $tracking    Ghi nhận số người thấy từng biến thể
     */
    public function __construct($db, $cache, string $tablePrefix, bool $globalOff = false, int $cacheTtl = 0, bool $tracking = false)
    {
        $this->db = $db;
        $this->cache = $cache;
        $this->tablePrefix = $tablePrefix;
        $this->globalOff = $globalOff;
        $this->cacheTtl = $cacheTtl;
        $this->tracking = $tracking;
    }

    /**
     * Lấy đối tượng dùng chung, khởi tạo từ biến toàn cục của NukeViet
     *
     * @return FeatureFlag
     */
    public static function getInstance(): FeatureFlag
    {
        if (self::$instance === null) {
            global $db, $nv_Cache, $db_config, $global_config;

            self::$instance = new self(
                $db,
                $nv_Cache ?? null,
                (string) $db_config['prefix'],
                !empty($global_config['featureflags_disable_all']),
                (int) ($global_config['featureflags_cache_ttl'] ?? 0),
                !isset($global_config['featureflags_tracking']) or !empty($global_config['featureflags_tracking'])
            );
        }

        return self::$instance;
    }

    /**
     * Gán đối tượng dùng chung (dùng cho kiểm thử) hoặc xóa bằng null
     *
     * @param FeatureFlag|null $instance
     */
    public static function setInstance(?FeatureFlag $instance): void
    {
        self::$instance = $instance;
    }

    /**
     * Tên bảng theo hậu tố
     *
     * @param string $suffix
     * @return string
     */
    public function table(string $suffix = ''): string
    {
        return $this->tablePrefix . '_feature_flags' . ($suffix !== '' ? '_' . $suffix : '');
    }

    /**
     * Kết quả tính một flag cho người truy cập hiện tại
     *
     * @param string $flagKey
     * @return array ['variant', 'payload', 'reason', 'rule_id', 'enabled']
     */
    public function evaluate(string $flagKey): array
    {
        if (isset($this->memo[$flagKey])) {
            return $this->memo[$flagKey];
        }

        $ruleset = $this->getRuleset();
        $flag = $ruleset[$flagKey] ?? null;
        $context = $this->getContext();

        $overrides = [];
        if (!empty($flag)) {
            $fid = (int) $flag['id'];
            $userOverrides = $this->getUserOverrides($context);
            $sessionOverrides = $this->getSessionOverrides($context);
            $overrides = [
                'user' => $userOverrides[$fid] ?? null,
                'session' => $sessionOverrides[$fid] ?? null
            ];
        }

        $this->memo[$flagKey] = Evaluator::evaluate($flag, $context, $overrides, $this->globalOff);
        if (!empty($flag)) {
            $this->trackExposure((int) $flag['id'], $this->memo[$flagKey], $context);
        }

        return $this->memo[$flagKey];
    }

    /**
     * Ghi nhận một sự kiện chuyển đổi (ví dụ bấm nút đăng ký) cho người truy cập hiện tại,
     * gắn với biến thể họ đang thấy. Mỗi người chỉ được đếm một lần mỗi ngày cho mỗi sự kiện.
     *
     * @param string $flagKey
     * @param string $event   Tên sự kiện: chữ thường, số, gạch dưới, gạch ngang
     * @return bool Có ghi nhận hay không
     */
    public function track(string $flagKey, string $event): bool
    {
        if (!$this->tracking or !preg_match('/^[a-z0-9\_\-]{1,50}$/', $event)) {
            return false;
        }
        $result = $this->evaluate($flagKey);
        if (in_array($result['reason'], self::UNTRACKED_REASONS, true)) {
            return false;
        }
        $flag = $this->getRuleset()[$flagKey] ?? null;
        $context = $this->getContext();
        if (empty($flag) or empty($context['unit_id'])) {
            return false;
        }

        try {
            $sth = $this->db->prepare('INSERT IGNORE INTO ' . $this->table('events') . ' (flag_id, stat_day, unit_id, event, variant, is_user, add_time) VALUES (:flag_id, :stat_day, :unit_id, :event, :variant, :is_user, :add_time)');
            $sth->bindValue(':flag_id', (int) $flag['id'], PDO::PARAM_INT);
            $sth->bindValue(':stat_day', self::statDay(), PDO::PARAM_INT);
            $sth->bindValue(':unit_id', (string) $context['unit_id'], PDO::PARAM_STR);
            $sth->bindValue(':event', $event, PDO::PARAM_STR);
            $sth->bindValue(':variant', $result['variant'], PDO::PARAM_STR);
            $sth->bindValue(':is_user', empty($context['userid']) ? 0 : 1, PDO::PARAM_INT);
            $sth->bindValue(':add_time', time(), PDO::PARAM_INT);
            $sth->execute();
        } catch (Throwable $e) {
            trigger_error('FeatureFlag: ' . $e->getMessage(), E_USER_WARNING);

            return false;
        }

        return true;
    }

    /**
     * Ngày thống kê dạng YYYYMMDD theo múi giờ của site
     *
     * @param int|null $time
     * @return int
     */
    public static function statDay(?int $time = null): int
    {
        return (int) date('Ymd', $time ?? time());
    }

    /**
     * Ghi nhận người truy cập đã thấy biến thể (mỗi người một lần mỗi ngày cho mỗi flag)
     *
     * @param int   $flagId
     * @param array $result
     * @param array $context
     */
    private function trackExposure(int $flagId, array $result, array $context): void
    {
        if (!$this->tracking or empty($context['unit_id']) or in_array($result['reason'], self::UNTRACKED_REASONS, true)) {
            return;
        }
        $day = self::statDay();
        $key = $flagId . ':' . $day . ':' . $context['unit_id'];
        if (isset($this->tracked[$key])) {
            return;
        }
        $this->tracked[$key] = true;

        try {
            // ON DUPLICATE cập nhật biến thể khi phân bổ đổi trong ngày, nhưng vẫn chỉ một dòng mỗi người mỗi ngày
            $sth = $this->db->prepare('INSERT INTO ' . $this->table('exposures') . ' (flag_id, stat_day, unit_id, variant, is_user, add_time) VALUES (:flag_id, :stat_day, :unit_id, :variant, :is_user, :add_time) ON DUPLICATE KEY UPDATE variant = VALUES(variant)');
            $sth->bindValue(':flag_id', $flagId, PDO::PARAM_INT);
            $sth->bindValue(':stat_day', $day, PDO::PARAM_INT);
            $sth->bindValue(':unit_id', (string) $context['unit_id'], PDO::PARAM_STR);
            $sth->bindValue(':variant', $result['variant'], PDO::PARAM_STR);
            $sth->bindValue(':is_user', empty($context['userid']) ? 0 : 1, PDO::PARAM_INT);
            $sth->bindValue(':add_time', time(), PDO::PARAM_INT);
            $sth->execute();

            // Thỉnh thoảng dọn dữ liệu cũ
            if (random_int(1, 1000) === 1) {
                $old = self::statDay(time() - self::STATS_KEEP_DAYS * 86400);
                $this->db->query('DELETE FROM ' . $this->table('exposures') . ' WHERE stat_day < ' . $old);
                $this->db->query('DELETE FROM ' . $this->table('events') . ' WHERE stat_day < ' . $old);
            }
        } catch (Throwable $e) {
            trigger_error('FeatureFlag: ' . $e->getMessage(), E_USER_WARNING);
        }
    }

    /**
     * Flag có đang bật (biến thể khác biến thể tắt) với người truy cập này không
     *
     * @param string $flagKey
     * @return bool
     */
    public function isEnabled(string $flagKey): bool
    {
        return $this->evaluate($flagKey)['enabled'];
    }

    /**
     * Biến thể của flag, chuỗi rỗng nếu flag không tồn tại
     *
     * @param string $flagKey
     * @return string
     */
    public function variant(string $flagKey): string
    {
        return $this->evaluate($flagKey)['variant'];
    }

    /**
     * Dữ liệu kèm theo biến thể (đã giải mã JSON)
     *
     * @param string $flagKey
     * @param mixed  $default
     * @return mixed
     */
    public function payload(string $flagKey, $default = null)
    {
        $payload = $this->evaluate($flagKey)['payload'];

        return $payload ?? $default;
    }

    /**
     * Gán ngữ cảnh thủ công (ví dụ khi tính cho một thành viên khác trong API hoặc test)
     *
     * @param array $context
     */
    public function setContext(array $context): void
    {
        $this->context = $context;
        $this->memo = [];
        $this->userOverrides = null;
        $this->sessionOverrides = null;
    }

    /**
     * Ngữ cảnh người truy cập hiện tại, dựng từ biến toàn cục ở lần gọi đầu
     *
     * @return array
     */
    public function getContext(): array
    {
        if ($this->context === null) {
            $this->context = $this->buildContext();
        }

        return $this->context;
    }

    /**
     * Xóa kết quả đã nhớ trong request (sau khi đổi flag trong cùng request)
     */
    public function clearMemo(): void
    {
        $this->memo = [];
        $this->ruleset = null;
        $this->userOverrides = null;
        $this->sessionOverrides = null;
    }

    /**
     * Xóa cache bộ luật, gọi sau mỗi lần thêm, sửa, xóa flag, luật hoặc ghi đè
     */
    public function clearCache(): void
    {
        if (is_object($this->cache)) {
            $this->cache->delMod(self::CACHE_MODULE);
        }
        $this->clearMemo();
    }

    /**
     * Bộ luật đã chuẩn hóa của mọi flag, khóa là flag_key
     *
     * @return array<string, array>
     */
    public function getRuleset(): array
    {
        if ($this->ruleset !== null) {
            return $this->ruleset;
        }

        if (is_object($this->cache)) {
            $cached = $this->cache->getItem(self::CACHE_MODULE, self::CACHE_FILE, '', $this->cacheTtl);
            if ($cached !== false and $cached !== '') {
                $data = json_decode($cached, true);
                if (is_array($data)) {
                    return $this->ruleset = $data;
                }
            }
        }

        $this->ruleset = $this->loadRuleset();
        if (is_object($this->cache)) {
            $this->cache->setItem(self::CACHE_MODULE, self::CACHE_FILE, json_encode($this->ruleset, NV_JSON_ENCODE), '', $this->cacheTtl);
        }

        return $this->ruleset;
    }

    /**
     * Đọc bộ luật từ CSDL
     *
     * @return array<string, array>
     */
    public function loadRuleset(): array
    {
        $ruleset = [];
        $byId = [];

        try {
            $result = $this->db->query('SELECT * FROM ' . $this->table() . ' ORDER BY id ASC');
            while ($row = $result->fetch()) {
                $flag = self::normalizeFlag($row);
                $ruleset[$flag['flag_key']] = $flag;
                $byId[$flag['id']] = $flag['flag_key'];
            }
            $result->closeCursor();

            if (!empty($byId)) {
                $result = $this->db->query('SELECT * FROM ' . $this->table('rules') . ' WHERE status = 1 ORDER BY flag_id ASC, weight ASC, id ASC');
                while ($row = $result->fetch()) {
                    if (isset($byId[$row['flag_id']])) {
                        $ruleset[$byId[$row['flag_id']]]['rules'][] = self::normalizeRule($row);
                    }
                }
                $result->closeCursor();
            }
        } catch (Throwable $e) {
            trigger_error($e->getMessage(), E_USER_WARNING);
        }

        return $ruleset;
    }

    /**
     * Chuẩn hóa một dòng flag từ CSDL
     *
     * @param array $row
     * @return array
     */
    public static function normalizeFlag(array $row): array
    {
        $variants = json_decode((string) ($row['variants'] ?? ''), true);
        if (!is_array($variants) or empty($variants)) {
            $variants = ['off' => null, 'on' => null];
        }
        $rollout = json_decode((string) ($row['default_rollout'] ?? ''), true);

        return [
            'id' => (int) $row['id'],
            'flag_key' => (string) $row['flag_key'],
            'enabled' => (int) $row['enabled'],
            'variants' => $variants,
            'off_variant' => (string) $row['off_variant'],
            'default_rollout' => is_array($rollout) ? self::normalizeRollout($rollout) : [],
            'salt' => (string) $row['salt'],
            'bots_off' => (int) $row['bots_off'],
            'rules' => []
        ];
    }

    /**
     * Chuẩn hóa một dòng luật từ CSDL
     *
     * @param array $row
     * @return array
     */
    public static function normalizeRule(array $row): array
    {
        $conditions = json_decode((string) $row['conditions'], true);
        $rollout = json_decode((string) $row['rollout'], true);

        return [
            'id' => (int) $row['id'],
            'conditions' => is_array($conditions) ? array_values($conditions) : [],
            'rollout' => is_array($rollout) ? self::normalizeRollout($rollout) : []
        ];
    }

    /**
     * Đưa phân bổ về dạng [['variant' => 'a', 'weight' => 5000], ...]
     *
     * @param array $rollout
     * @return array
     */
    public static function normalizeRollout(array $rollout): array
    {
        $list = [];
        foreach ($rollout as $key => $item) {
            if (is_array($item) and isset($item['variant'])) {
                $list[] = ['variant' => (string) $item['variant'], 'weight' => (int) ($item['weight'] ?? 0)];
            } elseif (is_string($key) and is_numeric($item)) {
                // Cho phép viết gọn {"a": 5000, "b": 5000}
                $list[] = ['variant' => $key, 'weight' => (int) $item];
            }
        }

        return $list;
    }

    /**
     * Dựng ngữ cảnh từ biến toàn cục của NukeViet, cho phép plugin bổ sung qua hook feature_flag_context
     *
     * @return array
     */
    private function buildContext(): array
    {
        global $user_info, $admin_info, $client_info, $global_config, $module_name;

        $userid = 0;
        $groups = [5];
        if (defined('NV_IS_ADMIN') and !empty($admin_info['userid'])) {
            $userid = (int) $admin_info['userid'];
            $groups = array_map('intval', (array) ($admin_info['in_groups'] ?? []));
        } elseif (defined('NV_IS_USER') and !empty($user_info['userid'])) {
            $userid = (int) $user_info['userid'];
            $groups = array_map('intval', (array) ($user_info['in_groups'] ?? []));
        }
        if ($userid > 0) {
            $groups[] = 4;
        }
        $groups[] = 6;

        $context = [
            'unit_id' => $userid > 0 ? 'u' . $userid : $this->guestUnitId(),
            'session_id' => $this->guestUnitId(false),
            'userid' => $userid,
            'groups' => array_values(array_unique($groups)),
            'country' => (string) ($client_info['country'] ?? ''),
            'is_mobile' => !empty($client_info['is_mobile']) ? 1 : 0,
            'is_bot' => !empty($client_info['is_bot']) ? 1 : 0,
            'lang' => defined('NV_LANG_DATA') ? NV_LANG_DATA : '',
            'idsite' => (int) ($global_config['idsite'] ?? 0),
            'module' => (string) ($module_name ?? '')
        ];

        if (function_exists('nv_apply_hook')) {
            $hooked = nv_apply_hook('', 'feature_flag_context', [$context], $context);
            if (is_array($hooked)) {
                $context = $hooked;
            }
        }

        return $context;
    }

    /**
     * Mã định danh khách lưu trong cookie, tạo mới khi chưa có
     *
     * @param bool $create Tạo cookie nếu chưa có
     * @return string
     */
    private function guestUnitId(bool $create = true): string
    {
        global $nv_Request;

        if (!is_object($nv_Request)) {
            return '';
        }

        $id = (string) $nv_Request->get_title(self::UNIT_COOKIE, 'cookie', '');
        if (!preg_match('/^[a-f0-9]{16,32}$/', $id)) {
            if (!$create) {
                return '';
            }
            $id = bin2hex(random_bytes(8));
            $nv_Request->set_Cookie(self::UNIT_COOKIE, $id, 31536000);
        }

        return 'g' . $id;
    }

    /**
     * Ghi đè của thành viên hiện tại cho mọi flag
     *
     * @param array $context
     * @return array<int, string>
     */
    private function getUserOverrides(array $context): array
    {
        if ($this->userOverrides === null) {
            $this->userOverrides = empty($context['userid']) ? [] : $this->loadOverrides('user', (string) $context['userid']);
        }

        return $this->userOverrides;
    }

    /**
     * Ghi đè của phiên (cookie khách) hiện tại cho mọi flag
     *
     * @param array $context
     * @return array<int, string>
     */
    private function getSessionOverrides(array $context): array
    {
        if ($this->sessionOverrides === null) {
            $sid = substr((string) ($context['session_id'] ?? ''), 1);
            $this->sessionOverrides = $sid === '' ? [] : $this->loadOverrides('session', $sid);
        }

        return $this->sessionOverrides;
    }

    /**
     * Đọc ghi đè theo loại và định danh
     *
     * @param string $type
     * @param string $subjectId
     * @return array<int, string>
     */
    private function loadOverrides(string $type, string $subjectId): array
    {
        $list = [];

        try {
            $sth = $this->db->prepare('SELECT flag_id, variant FROM ' . $this->table('overrides') . ' WHERE subject_type = :subject_type AND subject_id = :subject_id');
            $sth->bindValue(':subject_type', $type, PDO::PARAM_STR);
            $sth->bindValue(':subject_id', $subjectId, PDO::PARAM_STR);
            $sth->execute();
            while ($row = $sth->fetch()) {
                $list[(int) $row['flag_id']] = (string) $row['variant'];
            }
        } catch (Throwable $e) {
            trigger_error($e->getMessage(), E_USER_WARNING);
        }

        return $list;
    }
}
