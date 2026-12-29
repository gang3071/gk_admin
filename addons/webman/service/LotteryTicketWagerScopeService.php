<?php

namespace addons\webman\service;

use addons\webman\model\LotteryTicketWagerScope;

/**
 * 摸奖券活动打码范围服务
 *
 * 读取语义与 gk_work/app/service/RedPacketWagerService.php 的范围判定保持一致：
 * - 活动无任何 scope 记录 → 全部打码均计算（存量活动兜底口径）
 * - 有 department scope    → 玩家所属门店（store_admin_id）必须命中
 * - 无任何来源 scope       → 所有打码类型计入
 * - 有 machine_category    → 仅机台打码且类别命中才计入
 * - 有 game_platform       → 仅在线打码且平台命中才计入
 *
 * Redis 缓存：键 gk_work:lottery_ticket:scope:{activityId}，TTL 300s，
 * value 为按 scope_type 分组的数组。admin 侧只负责 del（保存/删除活动后清），
 * 写入方懒加载重建。
 */
class LotteryTicketWagerScopeService
{
    /** Redis 缓存键前缀 */
    public const CACHE_PREFIX = 'gk_work:lottery_ticket:scope:';

    /** Redis 缓存 TTL（秒） */
    public const CACHE_TTL = 300;

    /**
     * 构造活动打码范围的 Redis 缓存键
     */
    public static function cacheKey(int $activityId): string
    {
        return self::CACHE_PREFIX . $activityId;
    }

    /**
     * 读取活动打码范围，按 scope_type 分组
     *
     * @return array{department:int[], machine_category:int[], game_platform:int[]}
     *         无任何 scope 记录时返回空数组 []
     */
    public static function getScope(int $activityId): array
    {
        $key = self::cacheKey($activityId);

        $cached = \support\Redis::get($key);
        if ($cached !== false && $cached !== null && $cached !== '') {
            $decoded = json_decode((string)$cached, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        // 懒加载重建
        $rows = LotteryTicketWagerScope::where('activity_id', $activityId)
            ->get(['scope_type', 'ref_id']);

        if ($rows->isEmpty()) {
            \support\Redis::setex($key, self::CACHE_TTL, json_encode([]));
            return [];
        }

        $result = [
            LotteryTicketWagerScope::TYPE_DEPARTMENT       => [],
            LotteryTicketWagerScope::TYPE_MACHINE_CATEGORY => [],
            LotteryTicketWagerScope::TYPE_GAME_PLATFORM    => [],
        ];
        foreach ($rows as $row) {
            if (isset($result[$row->scope_type])) {
                $result[$row->scope_type][] = intval($row->ref_id);
            }
        }

        \support\Redis::setex($key, self::CACHE_TTL, json_encode($result));
        return $result;
    }
}
