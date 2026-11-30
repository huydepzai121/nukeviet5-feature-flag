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

/**
 * NukeViet\FeatureFlag\Evaluator
 *
 * Bộ tính toán thuần: nhận flag, luật, ghi đè và ngữ cảnh, trả về biến thể.
 * Không đọc CSDL, cache hay biến toàn cục nên dễ kiểm thử.
 *
 * @package NukeViet\FeatureFlag
 * @author VINADES.,JSC <contact@vinades.vn>
 * @copyright (C) 2009-2026 VINADES.,JSC. All rights reserved
 * @version 5.x
 * @access public
 */
class Evaluator
{
    /** Tổng số bucket, phần trăm tính theo phần vạn (100% = 10000) */
    public const BUCKETS = 10000;

    public const REASON_NOT_FOUND = 'not_found';
    public const REASON_GLOBAL_OFF = 'global_off';
    public const REASON_KILLED = 'killed';
    public const REASON_BOT = 'bot';
    public const REASON_USER_OVERRIDE = 'user_override';
    public const REASON_SESSION_OVERRIDE = 'session_override';
    public const REASON_RULE = 'rule';
    public const REASON_DEFAULT = 'default';
    public const REASON_ROLLOUT_OFF = 'rollout_off';

    /**
     * Tính biến thể của một flag cho ngữ cảnh hiện tại
     *
     * @param array|null $flag      Dữ liệu flag đã chuẩn hóa (xem Repository::normalizeFlag)
     * @param array      $context   Ngữ cảnh: unit_id, userid, groups, country, lang, is_mobile, is_bot, idsite...
     * @param array      $overrides Ghi đè dạng ['user' => 'variant'|null, 'session' => 'variant'|null]
     * @param bool       $globalOff Tắt toàn bộ feature flag (kill switch tổng)
     * @return array ['variant' => string, 'payload' => mixed, 'reason' => string, 'rule_id' => int, 'enabled' => bool]
     */
    public static function evaluate(?array $flag, array $context, array $overrides = [], bool $globalOff = false): array
    {
        if (empty($flag)) {
            return self::result('', null, self::REASON_NOT_FOUND, 0, false);
        }

        $off = (string) $flag['off_variant'];

        if ($globalOff) {
            return self::pick($flag, $off, self::REASON_GLOBAL_OFF);
        }
        if (empty($flag['enabled'])) {
            return self::pick($flag, $off, self::REASON_KILLED);
        }

        // Ghi đè của thành viên và của phiên luôn thắng luật
        if (!empty($overrides['user']) and isset($flag['variants'][$overrides['user']])) {
            return self::pick($flag, (string) $overrides['user'], self::REASON_USER_OVERRIDE);
        }
        if (!empty($overrides['session']) and isset($flag['variants'][$overrides['session']])) {
            return self::pick($flag, (string) $overrides['session'], self::REASON_SESSION_OVERRIDE);
        }

        // Máy tìm kiếm mặc định nhận biến thể tắt để không index giao diện đang thử
        if (!empty($context['is_bot']) and !empty($flag['bots_off'])) {
            return self::pick($flag, $off, self::REASON_BOT);
        }

        $bucket = self::bucket((string) $flag['flag_key'], (string) $flag['salt'], (string) ($context['unit_id'] ?? ''));

        foreach ($flag['rules'] as $rule) {
            if (self::matchAll($rule['conditions'], $context)) {
                $variant = self::fromRollout($rule['rollout'], $bucket);
                if ($variant === null) {
                    return self::pick($flag, $off, self::REASON_ROLLOUT_OFF, (int) $rule['id']);
                }

                return self::pick($flag, $variant, self::REASON_RULE, (int) $rule['id']);
            }
        }

        $variant = self::fromRollout($flag['default_rollout'], $bucket);
        if ($variant === null) {
            return self::pick($flag, $off, self::REASON_ROLLOUT_OFF);
        }

        return self::pick($flag, $variant, self::REASON_DEFAULT);
    }

    /**
     * Số bucket ổn định trong khoảng 0..9999 cho một đơn vị (thành viên hoặc khách)
     *
     * @param string $flagKey
     * @param string $salt
     * @param string $unitId
     * @return int
     */
    public static function bucket(string $flagKey, string $salt, string $unitId): int
    {
        return (int) (hexdec(substr(md5($flagKey . ':' . $salt . ':' . $unitId), 0, 7)) % self::BUCKETS);
    }

    /**
     * Chọn biến thể theo phân bổ phần vạn, trả về null nếu bucket rơi ra ngoài tổng
     *
     * @param array $rollout Dạng [['variant' => 'a', 'weight' => 5000], ...]
     * @param int   $bucket
     * @return string|null
     */
    public static function fromRollout(array $rollout, int $bucket): ?string
    {
        $sum = 0;
        foreach ($rollout as $item) {
            $sum += max(0, (int) ($item['weight'] ?? 0));
            if ($bucket < $sum) {
                return (string) $item['variant'];
            }
        }

        return null;
    }

    /**
     * Kiểm tra mọi điều kiện của luật (phép AND), luật không có điều kiện luôn khớp
     *
     * @param array $conditions
     * @param array $context
     * @return bool
     */
    public static function matchAll(array $conditions, array $context): bool
    {
        foreach ($conditions as $cond) {
            if (!self::match($cond, $context)) {
                return false;
            }
        }

        return true;
    }

    /**
     * Kiểm tra một điều kiện dạng ['attr' => 'groups', 'op' => 'in', 'value' => [10, 11]]
     *
     * @param array $cond
     * @param array $context
     * @return bool
     */
    public static function match(array $cond, array $context): bool
    {
        $attr = (string) ($cond['attr'] ?? '');
        $op = (string) ($cond['op'] ?? 'eq');
        $expected = $cond['value'] ?? null;
        $actual = $context[$attr] ?? null;

        if ($op === 'exists') {
            return $actual !== null and $actual !== '' and $actual !== [];
        }

        $actualList = is_array($actual) ? array_map('strval', $actual) : [(string) $actual];
        $expectedList = is_array($expected) ? array_map('strval', $expected) : [(string) $expected];

        switch ($op) {
            case 'eq':
                return !is_array($actual) and (string) $actual === (string) $expected;
            case 'neq':
                return is_array($actual) or (string) $actual !== (string) $expected;
            case 'in':
                return array_intersect($actualList, $expectedList) !== [];
            case 'not_in':
                return array_intersect($actualList, $expectedList) === [];
            case 'gte':
                return is_numeric($actual) and is_numeric($expected) and $actual >= $expected;
            case 'lte':
                return is_numeric($actual) and is_numeric($expected) and $actual <= $expected;
            default:
                return false;
        }
    }

    /**
     * @param array  $flag
     * @param string $variant
     * @param string $reason
     * @param int    $ruleId
     * @return array
     */
    private static function pick(array $flag, string $variant, string $reason, int $ruleId = 0): array
    {
        $payload = $flag['variants'][$variant] ?? null;

        return self::result($variant, $payload, $reason, $ruleId, $variant !== (string) $flag['off_variant']);
    }

    /**
     * @param string $variant
     * @param mixed  $payload
     * @param string $reason
     * @param int    $ruleId
     * @param bool   $enabled
     * @return array
     */
    private static function result(string $variant, $payload, string $reason, int $ruleId, bool $enabled): array
    {
        return [
            'variant' => $variant,
            'payload' => $payload,
            'reason' => $reason,
            'rule_id' => $ruleId,
            'enabled' => $enabled
        ];
    }
}
