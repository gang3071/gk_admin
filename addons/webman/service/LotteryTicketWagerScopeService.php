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

    /**
     * 判定某笔打码是否落在范围内
     *
     * 语义严格对齐 gk_work/app/service/RedPacketWagerService.php:486-531：
     *  - $scope 为空                    → true（全部计入）
     *  - 有 department                  → $storeAdminId 必须在 $scope['department']
     *  - 无任何来源 scope（两个来源都空） → true
     *  - 有 machine_category            → 仅 $statType==='machine' 且 $machineCateId 命中
     *  - 有 game_platform               → 仅 $statType==='game'   且 $platformId 命中
     *
     * @param array  $scope         getScope() 的返回值（分组后的 ref_id 数组）
     * @param string $statType      'machine' | 'game'
     * @param int    $machineCateId 机台类别 ID（machine_category.id），无则 0
     * @param int    $platformId    游戏平台 ID（game_platform.id），无则 0
     * @param int    $storeAdminId  玩家所属门店 ID（player.store_admin_id）
     */
    public static function isInScope(array $scope, string $statType, int $machineCateId, int $platformId, int $storeAdminId): bool
    {
        // 无 scope 配置 → 全部计入
        if (empty($scope)) {
            return true;
        }

        // department scope：过滤玩家所属门店
        if (!empty($scope['department'])) {
            if (!in_array($storeAdminId, $scope['department'], true)) {
                return false;
            }
        }

        // 未设定任何来源 scope → 所有打码类型计入（UI 说明：不选 = 全部来源）
        $hasMachineScope = !empty($scope['machine_category']);
        $hasGameScope    = !empty($scope['game_platform']);
        if (!$hasMachineScope && !$hasGameScope) {
            return true;
        }

        if ($statType === 'machine') {
            if (!$hasMachineScope) {
                return false; // 只设定了游戏 scope，机台打码不计入
            }
            return $machineCateId !== 0 && in_array($machineCateId, $scope['machine_category'], true);
        }

        if ($statType === 'game') {
            if (!$hasGameScope) {
                return false; // 只设定了机台 scope，游戏打码不计入
            }
            return $platformId !== 0 && in_array($platformId, $scope['game_platform'], true);
        }

        return false;
    }
}
