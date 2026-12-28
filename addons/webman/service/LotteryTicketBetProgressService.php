<?php

namespace addons\webman\service;

use addons\webman\model\LotteryTicket;
use addons\webman\model\LotteryTicketActivity;
use addons\webman\model\LotteryTicketBetProgress;
use addons\webman\model\LotteryTicketVipConfig;
use addons\webman\model\Machine;
use addons\webman\model\Player;
use support\Db;
use support\Log;

/**
 * 摸奖券打码进度服务
 * 负责玩家打码进度追踪和自动发券
 *
 * ⭐ 重要说明（2026-12-22 收敛）：
 * 打码获券管线的三条写入路径共用本服务的同一份实现，禁止再在 Task 里各写一套：
 *   1. 增量扫描（LotteryBetProgressScanTask，每 20 秒）→ batchUpdateProgressOptimized() 累加式
 *   2. 定时补发（LotteryBetProgressScanTask，每小时）→ recalculateBetProgress() 覆盖式 + checkAndIssueTickets()
 *   3. 活动终扫（LotteryActivityStatusTransitionTask，转待开奖时）→ 同上覆盖式 + checkAndIssueTickets()
 *
 * 口径要点：
 * - 打码量统计只有一份 getPlayerBetAmounts()：机台 = player_game_log.chip_amount，在线 = play_game_record.bet
 *   （历史缺陷已修：活动终扫曾用 player_platform_game_log 覆盖式重算，与另两条路径口径不一致）
 * - 打码范围（lottery_ticket_wager_scope）过滤在 getPlayerBetAmounts() 内做，三条路径自动共用
 * - scope 为空 → 完全走存量口径（机台全量 + 在线排体育黑名单），存量进行中活动零变化
 * - 只配置了一个来源维度（如仅游戏平台）时，另一维度（机台）的打码不计入（契约基准：gk_work RedPacketWagerService::isInScope）
 *
 * ⚠️ 本服务现在主要由后台扫描任务（LotteryBetProgressScanTask）调用
 */
class LotteryTicketBetProgressService
{
    /**
     * 发券乐观锁冲突的最大重试次数
     */
    private const MAX_ISSUE_LOCK_RETRY = 3;

    /**
     * scope 服务缺失告警只打一次（避免每 20 秒刷屏）
     */
    private static bool $scopeServiceMissingLogged = false;

    /**
     * 为玩家创建进度记录
     * ⭐ 供扫描任务调用
     *
     * @param int $activityId 活动ID
     * @param int $playerId 玩家ID
     * @param LotteryTicketActivity|null $activity 活动对象（可选，批量扫描时预装载传入，避免逐玩家 find()）
     * @param array|null $vipConfigs 启用的VIP打码配置 [vip_level_id => LotteryTicketVipConfig]（可选，批量扫描时预装载传入）
     * @return LotteryTicketBetProgress|null
     */
    public static function createProgressForPlayer(
        int $activityId,
        int $playerId,
        ?LotteryTicketActivity $activity = null,
        ?array $vipConfigs = null
    ): ?LotteryTicketBetProgress
    {
        $activity = $activity ?: LotteryTicketActivity::find($activityId);
        if (!$activity || $activity->status !== LotteryTicketActivity::STATUS_ONGOING) {
            return null;
        }

        // ⚠️ 检查是否超过结束时间
        $now = date('Y-m-d H:i:s');
        if ($now >= $activity->end_time) {
            return null;  // 超过结束时间，不创建新进度
        }

        $player = Player::find($playerId);
        if (!$player) {
            return null;
        }

        // 查找该玩家VIP等级对应的配置（批量预装载时直接取，不再逐玩家查询）
        if ($vipConfigs !== null) {
            $config = $vipConfigs[$player->vip_level_id] ?? null;
        } else {
            $config = LotteryTicketVipConfig::where('activity_id', $activityId)
                ->where('vip_level_id', $player->vip_level_id)
                ->where('status', LotteryTicketVipConfig::STATUS_ENABLED)
                ->first();
        }

        if (!$config) {
            \support\Log::warning('[摸奖券] 玩家VIP等级无对应活动配置，无法创建打码进度', [
                'activity_id' => $activityId,
                'player_id' => $playerId,
                'player_vip_level_id' => $player->vip_level_id,
            ]);
            return null;
        }

        // 【P1修复】使用 firstOrCreate 防止并发重复创建
        return LotteryTicketBetProgress::firstOrCreate(
            [
                'activity_id' => $activityId,
                'player_id' => $playerId,
            ],
            [
                'department_id' => $activity->department_id,
                'vip_level_id' => $player->vip_level_id,
                'bet_amount_required' => $config->bet_amount_required,
                'ticket_count_per_cycle' => $config->ticket_count,
                'current_bet_amount' => 0,
                'cycles_completed' => 0,
                'total_tickets_issued' => 0,
                'status' => LotteryTicketBetProgress::STATUS_ACTIVE,
            ]
        );
    }

    /**
     * 结束活动的所有进度记录
     *
     * @param int $activityId 活动ID
     * @return int 更新数量
     */
    public static function endActivityProgress(int $activityId): int
    {
        return LotteryTicketBetProgress::query()->where('activity_id', $activityId)
            ->where('status', LotteryTicketBetProgress::STATUS_ACTIVE)
            ->update(['status' => LotteryTicketBetProgress::STATUS_ENDED]);
    }

    /**
     * 批量装载活动配置（活动 + 启用的VIP打码配置）
     * ⭐ 扫描循环每轮只装载一次，避免循环内逐玩家重复 find()/查询
     *
     * @param int $activityId
     * @return array{activity: ?LotteryTicketActivity, vip_configs: array<int, LotteryTicketVipConfig>}
     */
    public static function loadActivityConfig(int $activityId): array
    {
        $activity = LotteryTicketActivity::find($activityId);

        $vipConfigs = [];
        if ($activity) {
            $vipConfigs = LotteryTicketVipConfig::where('activity_id', $activityId)
                ->where('status', LotteryTicketVipConfig::STATUS_ENABLED)
                ->get()
                ->keyBy('vip_level_id')
                ->all();
        }

        return [
            'activity' => $activity,
            'vip_configs' => $vipConfigs,
        ];
    }

    /**
     * 获取玩家打码量聚合数据（三条打码获券路径共用的唯一实现）
     *
     * ⭐ 口径（20 秒增量 / 每小时全量 / 活动终扫必须完全一致）：
     * - 机台：player_game_log.chip_amount
     * - 在线：play_game_record.bet（settlement_status = 1），JOIN game_platform
     * - 打码范围（scope）为空 → 完全走存量口径（机台全量 + 在线排体育黑名单）
     * - 打码范围非空 → 按维度精确过滤：
     *     department        → player.store_admin_id IN (...)（门店筛选既定口径，不用 player_game_log.store_agent_id）
     *     machine_category  → machine.cate_id IN (...)
     *     game_platform     → gp.id IN (...)（替代平台黑名单）
     * - ⭐ 来源维度口径（契约对齐 gk_work RedPacketWagerService::isInScope，:486-531）：
     *     machine_category / game_platform 皆未配置 → 所有打码类型计入（存量口径）
     *     只配置了其中一个来源维度 → **另一维度的打码不计入**（不是全量）：
     *     例：只选了 GK/GW 游戏平台 → 机台打码不计入门槛；只选了机台类别 → 在线打码不计入
     * - ⚠️ created_at >= ? AND created_at < ? 区间谓词必须保留：
     *   play_game_record 按 created_at 月分区，缺了会扫全部分区
     *
     * @param int $activityId 活动ID（用于读取打码范围）
     * @param int $departmentId 部门ID
     * @param string $startTime 开始时间（含）
     * @param string $endTime 结束时间（不含）
     * @return array [player_id => total_bet_amount]
     */
    public static function getPlayerBetAmounts(int $activityId, int $departmentId, string $startTime, string $endTime): array
    {
        $queryStartTime = microtime(true);
        $playerBetAmounts = [];

        // 获取配置
        $config = config('lottery_ticket.bet_calculation', [
            'include_machine_game' => true,
            'include_online_game' => true,
        ]);

        // ⭐ 打码范围（scope），为空的维度不加过滤（= 存量口径）
        $scope = self::getWagerScope($activityId);
        $storeScope = $scope['department'];
        $machineCateScope = $scope['machine_category'];
        $platformScope = $scope['game_platform'];

        // ⭐ 来源维度口径（契约对齐 gk_work RedPacketWagerService::isInScope）：配置了任一来源维度时，
        //    未配置的另一来源维度打码**不计入**（而非全量兜底）；
        //    两个来源维度都没配置 → 存量口径（全部计入）
        $hasMachineScope = !empty($machineCateScope);
        $hasGameScope    = !empty($platformScope);
        $allSourcesUnscoped = !$hasMachineScope && !$hasGameScope;

        $playerTable = (new Player())->getTable();
        $machineTable = (new Machine())->getTable();

        // 1. 统计机台游戏打码量（⭐ 只配置了游戏平台范围时，机台打码不计入）
        if ($config['include_machine_game'] && ($allSourcesUnscoped || $hasMachineScope)) {
            $machineStart = microtime(true);

            $machineSql = "SELECT pgl.player_id, SUM(pgl.chip_amount) AS total_chip
                FROM player_game_log pgl";

            // ⭐ scope：机台类别 → machine.cate_id；参与门店 → player.store_admin_id
            if (!empty($machineCateScope)) {
                $machineSql .= " INNER JOIN {$machineTable} m ON pgl.machine_id = m.id";
            }
            if (!empty($storeScope)) {
                $machineSql .= " INNER JOIN {$playerTable} p ON pgl.player_id = p.id";
            }

            $machineSql .= " WHERE pgl.department_id = ?
                  AND pgl.created_at >= ?
                  AND pgl.created_at < ?
                  AND pgl.chip_amount > 0";

            $machineParams = [$departmentId, $startTime, $endTime];

            if (!empty($machineCateScope)) {
                $machineSql .= " AND m.cate_id IN (" . implode(',', array_fill(0, count($machineCateScope), '?')) . ")";
                $machineParams = array_merge($machineParams, $machineCateScope);
            }
            if (!empty($storeScope)) {
                $machineSql .= " AND p.store_admin_id IN (" . implode(',', array_fill(0, count($storeScope), '?')) . ")";
                $machineParams = array_merge($machineParams, $storeScope);
            }

            $machineSql .= " GROUP BY pgl.player_id";

            $machineResults = Db::select($machineSql, $machineParams);

            foreach ($machineResults as $row) {
                $playerBetAmounts[$row->player_id] = floatval($row->total_chip);
            }

            $machineDuration = (microtime(true) - $machineStart) * 1000;
            self::logSlowQuery('机台游戏打码统计', $machineDuration);
        }

        // 2. 统计在线游戏打码量（电子游戏 + 真人游戏，排除体育平台 / 或按 scope 平台白名单）
        //    （⭐ 只配置了机台类别范围时，在线打码不计入）
        if ($config['include_online_game'] && ($allSourcesUnscoped || $hasGameScope)) {
            $onlineStart = microtime(true);

            // ✅ 业务规则（2026-09-06更新）：
            //    - 电子游戏（BTG, RSG, JDB 等）✅ 计入打码量
            //    - 真人游戏（WM, DG, SA 等）✅ 计入打码量（新增）
            //    - 体育投注（KYS, OB, SPS 等）❌ 不计入打码量
            // ✅ 2026-12-22：配置了 game_platform 范围时改为 gp.id IN (...) 精确过滤；
            //    未配置范围时保留原黑名单行为
            $onlineSql = "SELECT pgr.player_id, SUM(pgr.bet) AS total_bet
                FROM play_game_record pgr
                INNER JOIN game_platform gp ON pgr.platform_id = gp.id";

            if (!empty($storeScope)) {
                $onlineSql .= " INNER JOIN {$playerTable} p ON pgr.player_id = p.id";
            }

            $onlineSql .= " WHERE pgr.department_id = ?
                  AND pgr.created_at >= ?
                  AND pgr.created_at < ?
                  AND pgr.bet > 0
                  AND pgr.settlement_status = 1";

            $onlineParams = [$departmentId, $startTime, $endTime];

            if (!empty($platformScope)) {
                // scope 精确白名单（按 game_platform.id）
                $onlineSql .= " AND gp.id IN (" . implode(',', array_fill(0, count($platformScope), '?')) . ")";
                $onlineParams = array_merge($onlineParams, $platformScope);
            } else {
                // 存量口径：只排体育平台（2026-09-06 起真人计入摸奖券）
                $excludedPlatforms = config('platform_filter.lottery_excluded_platforms', [
                    // 默认值（防止配置文件不存在）- 只排除体育平台
                    'KYS', 'OB', 'SPS', 'SPS_DY'
                ]);

                if (!empty($excludedPlatforms)) {
                    $placeholders = implode(',', array_fill(0, count($excludedPlatforms), '?'));
                    $onlineSql .= " AND gp.code NOT IN ({$placeholders})";
                    $onlineParams = array_merge($onlineParams, array_values($excludedPlatforms));
                }
            }

            if (!empty($storeScope)) {
                $onlineSql .= " AND p.store_admin_id IN (" . implode(',', array_fill(0, count($storeScope), '?')) . ")";
                $onlineParams = array_merge($onlineParams, $storeScope);
            }

            $onlineSql .= " GROUP BY pgr.player_id";

            $onlineResults = Db::select($onlineSql, $onlineParams);

            foreach ($onlineResults as $row) {
                $playerId = $row->player_id;
                $betAmount = floatval($row->total_bet);

                if (isset($playerBetAmounts[$playerId])) {
                    $playerBetAmounts[$playerId] += $betAmount;
                } else {
                    $playerBetAmounts[$playerId] = $betAmount;
                }
            }

            $onlineDuration = (microtime(true) - $onlineStart) * 1000;
            self::logSlowQuery('在线游戏打码统计', $onlineDuration);
        }

        $totalDuration = (microtime(true) - $queryStartTime) * 1000;

        Log::debug('[摸奖券] 打码量统计完成', [
            'activity_id' => $activityId,
            'department_id' => $departmentId,
            'time_range' => [$startTime, $endTime],
            'player_count' => count($playerBetAmounts),
            'duration_ms' => round($totalDuration, 2),
        ]);

        return $playerBetAmounts;
    }

    /**
     * 批量更新打码进度（增量路径，累加式）
     * ⭐ 使用批量SQL替代逐个更新，避免N+1问题
     *
     * @param int $activityId 活动ID
     * @param array $playerBetAmounts 本次窗口新增打码量 [player_id => chip_amount]
     * @return array ['players_count' => int, 'tickets_issued' => int]
     */
    public static function batchUpdateProgressOptimized(int $activityId, array $playerBetAmounts): array
    {
        if (empty($playerBetAmounts)) {
            return ['players_count' => 0, 'tickets_issued' => 0];
        }

        $startTime = microtime(true);
        $playersCount = 0;
        $ticketsIssued = 0;

        try {
            // 1. 批量获取所有玩家的进度记录（一次查询）
            $playerIds = array_keys($playerBetAmounts);
            $progressRecords = LotteryTicketBetProgress::query()
                ->where('activity_id', $activityId)
                ->whereIn('player_id', $playerIds)
                ->where('status', LotteryTicketBetProgress::STATUS_ACTIVE)
                ->get()
                ->keyBy('player_id');

            // 2. 分类处理：已有进度 vs 需要创建进度
            $playersToUpdate = [];
            $playersToCreate = [];

            foreach ($playerBetAmounts as $playerId => $chipAmount) {
                if (isset($progressRecords[$playerId])) {
                    $playersToUpdate[$playerId] = $chipAmount;
                } else {
                    $playersToCreate[$playerId] = $chipAmount;
                }
            }

            // 3. 批量更新已有进度（一条SQL）
            if (!empty($playersToUpdate)) {
                $updateCount = self::batchUpdateBetAmount($activityId, $playersToUpdate, $progressRecords);
                $playersCount += $updateCount;
            }

            // 4. 创建新进度（批量）
            if (!empty($playersToCreate)) {
                $createCount = self::batchCreateProgress($activityId, $playersToCreate);
                $playersCount += $createCount;
            }

            // 5. 检查并发达标玩家发券（批量）
            if ($playersCount > 0) {
                $ticketsIssued = self::checkAndIssueTickets($activityId, array_keys($playerBetAmounts), 'incremental');
            } else {
                Log::warning('[摸奖券] 有打码数据但无有效进度记录，跳过发券检查', [
                    'activity_id' => $activityId,
                    'bet_players_count' => count($playerBetAmounts),
                    'to_update_count' => count($playersToUpdate),
                    'to_create_count' => count($playersToCreate),
                    'hint' => '请检查活动VIP配置是否涵盖所有玩家VIP等级',
                ]);
            }

            // 6. 推送打码进度更新（只推送有变化的玩家，进度变化≥5%才推送）
            if ($playersCount > 0) {
                self::pushProgressUpdates($activityId, array_keys($playerBetAmounts), $playerBetAmounts);
            }

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            Log::debug('[摸奖券] 批量更新打码进度完成', [
                'activity_id' => $activityId,
                'players_updated' => $playersCount,
                'tickets_issued' => $ticketsIssued,
                'duration_ms' => $duration,
            ]);

        } catch (\Exception $e) {
            Log::error('[摸奖券] 批量更新打码进度失败', [
                'activity_id' => $activityId,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }

        return [
            'players_count' => $playersCount,
            'tickets_issued' => $ticketsIssued,
        ];
    }

    /**
     * 重新计算打码进度（覆盖方式）
     *
     * ⚠️ 关键区别：
     * - batchUpdateBetAmount(): 累加方式 (current_bet_amount += chip_amount)
     * - recalculateBetProgress(): 覆盖方式 (current_bet_amount = total_bet_amount)
     *
     * 使用场景（纠偏真源）：
     * - 每小时全量扫描、活动终扫时使用此方法
     * - 直接设置为从活动开始到现在的总打码量
     * - 自动修复所有历史遗漏的数据
     *
     * @param int $activityId 活动ID
     * @param array $playerBetAmounts 玩家总打码量（从活动开始累计）[player_id => total_bet_amount]
     * @return int 重新计算的玩家数
     */
    public static function recalculateBetProgress(int $activityId, array $playerBetAmounts): int
    {
        if (empty($playerBetAmounts)) {
            return 0;
        }

        $recalculated = 0;

        try {
            // 分批处理（每次最多500个，避免SQL过长）
            $chunks = array_chunk($playerBetAmounts, 500, true);

            foreach ($chunks as $chunk) {
                $whenCases = [];
                $playerIdsArray = [];

                foreach ($chunk as $playerId => $totalBetAmount) {
                    // ⚠️ 安全处理：类型转换 + 精度控制
                    $safePlayerId = (int)$playerId;
                    $safeTotalBet = round((float)$totalBetAmount, 2);

                    // ✅ 关键：直接设置为总打码量（覆盖）
                    $whenCases[] = "WHEN {$safePlayerId} THEN {$safeTotalBet}";
                    $playerIdsArray[] = $safePlayerId;
                }

                if (empty($whenCases)) {
                    continue;
                }

                $playerIdsStr = implode(',', $playerIdsArray);
                $caseSql = implode(' ', $whenCases);

                // ⭐ 核心SQL：直接设置为计算值，而不是累加
                // 对比：
                //   增量更新：current_bet_amount = current_bet_amount + ?
                //   全量覆盖：current_bet_amount = CASE player_id ... END
                $sql = "
                    UPDATE lottery_ticket_bet_progress
                    SET current_bet_amount = CASE player_id {$caseSql} END,
                        updated_at = NOW()
                    WHERE activity_id = ?
                      AND player_id IN ({$playerIdsStr})
                      AND status = " . LotteryTicketBetProgress::STATUS_ACTIVE . "
                ";

                $affected = Db::update($sql, [$activityId]);
                $recalculated += $affected;

                Log::debug('[摸奖券] 批次重算完成', [
                    'activity_id' => $activityId,
                    'batch_size' => count($chunk),
                    'affected_rows' => $affected,
                ]);
            }

            // 处理新玩家（数据库中还没有记录的）
            // 查询所有已有记录的玩家
            $existingPlayerIds = LotteryTicketBetProgress::query()
                ->where('activity_id', $activityId)
                ->whereIn('player_id', array_keys($playerBetAmounts))
                ->pluck('player_id')
                ->toArray();

            // 找出新玩家
            $newPlayerIds = array_diff(array_keys($playerBetAmounts), $existingPlayerIds);

            if (!empty($newPlayerIds)) {
                $newPlayersCreated = 0;

                // ⭐ 每轮只装载一次活动/VIP配置（T6）
                $configBundle = self::loadActivityConfig($activityId);

                foreach ($newPlayerIds as $playerId) {
                    try {
                        // 创建新的打码进度记录
                        $progress = self::createProgressForPlayer(
                            $activityId,
                            $playerId,
                            $configBundle['activity'],
                            $configBundle['vip_configs']
                        );

                        if ($progress) {
                            // 设置初始打码量
                            $progress->current_bet_amount = round($playerBetAmounts[$playerId], 2);
                            $progress->save();
                            $newPlayersCreated++;
                        }
                    } catch (\Exception $e) {
                        Log::warning('[摸奖券] 创建新玩家进度失败', [
                            'activity_id' => $activityId,
                            'player_id' => $playerId,
                            'error' => $e->getMessage(),
                        ]);
                    }
                }

                $recalculated += $newPlayersCreated;

                Log::info('[摸奖券] 新玩家进度创建完成', [
                    'activity_id' => $activityId,
                    'new_players' => $newPlayersCreated,
                ]);
            }

            Log::debug('[摸奖券] 重新计算打码进度完成', [
                'activity_id' => $activityId,
                'total_recalculated' => $recalculated,
            ]);

        } catch (\Exception $e) {
            Log::error('[摸奖券] 重新计算打码进度失败', [
                'activity_id' => $activityId,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }

        return $recalculated;
    }

    /**
     * 检查并发券（批量处理）—— 三条打码获券路径共用的唯一实现
     *
     * ⭐ 关键说明：
     * - 查询「已达标且周期数未发满」的进度行，逐个发放摸奖券
     * - 发券 + 进度推进在同一事务，进度推进带乐观锁（AND cycles_completed = ?）
     * - 乐观锁冲突（并发下其他进程已发券）→ 回滚本次发券 → 重读进度行重算 → 重试
     *   （增量路径原先无乐观锁，并发下会重复发券，已补齐）
     * - 来源统一为 SOURCE_BETTING（打码获得）
     *
     * @param int $activityId 活动ID
     * @param array $playerIds 玩家ID列表
     * @param string $scene 调用场景（incremental / full_scan / final_scan），仅用于日志区分
     * @return int 发放的券数
     */
    public static function checkAndIssueTickets(int $activityId, array $playerIds, string $scene = 'scan'): int
    {
        if (empty($playerIds)) {
            return 0;
        }

        $totalIssued = 0;

        try {
            // 安全处理：类型转换
            $safePlayerIds = array_values(array_filter(array_map('intval', $playerIds), function ($id) {
                return $id > 0;
            }));

            if (empty($safePlayerIds)) {
                return 0;
            }

            $playerIdsStr = implode(',', $safePlayerIds);

            // 查询所有达标的玩家（打码量已达标且未发完券）
            $readyPlayers = Db::select("
                SELECT id, player_id, current_bet_amount, bet_amount_required,
                       cycles_completed, ticket_count_per_cycle
                FROM lottery_ticket_bet_progress
                WHERE activity_id = ?
                  AND player_id IN ({$playerIdsStr})
                  AND status = " . LotteryTicketBetProgress::STATUS_ACTIVE . "
                  AND current_bet_amount >= bet_amount_required
                  AND FLOOR(current_bet_amount / bet_amount_required) > cycles_completed
            ", [$activityId]);

            if (empty($readyPlayers)) {
                Log::debug('[摸奖券] 无达标玩家需要发券', [
                    'activity_id' => $activityId,
                    'scene' => $scene,
                    'checked_players' => count($safePlayerIds),
                ]);
                return 0;
            }

            $issueService = new LotteryTicketIssueService();

            // ⭐ 活动信息每轮只查一次（推送文案用），避免逐玩家 find()
            $activity = LotteryTicketActivity::find($activityId);

            Log::info('[摸奖券] 开始发券', [
                'activity_id' => $activityId,
                'scene' => $scene,
                'ready_players_count' => count($readyPlayers),
            ]);

            // 逐个处理达标玩家（发券需要锁定，无法完全批量）
            foreach ($readyPlayers as $progress) {
                $totalIssued += self::issueTicketsWithLock($issueService, $activity, $activityId, $progress, $scene);
            }

            if ($totalIssued > 0) {
                Log::info('[摸奖券] 发券完成', [
                    'activity_id' => $activityId,
                    'scene' => $scene,
                    'total_tickets_issued' => $totalIssued,
                    'ready_players' => count($readyPlayers),
                ]);
            }

        } catch (\Exception $e) {
            Log::error('[摸奖券] 检查并发券失败', [
                'activity_id' => $activityId,
                'scene' => $scene,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }

        return $totalIssued;
    }

    /**
     * 推送打码进度更新（智能推送，避免频繁打扰）
     *
     * @param int $activityId 活动ID
     * @param array $playerIds 玩家ID列表
     * @param array $playerBetAmounts 本次新增打码量 [player_id => chip_amount]
     */
    public static function pushProgressUpdates(int $activityId, array $playerIds, array $playerBetAmounts): void
    {
        try {
            // 获取活动信息
            $activity = LotteryTicketActivity::find($activityId);
            if (!$activity) {
                return;
            }

            // 批量获取最新进度
            $progressRecords = LotteryTicketBetProgress::query()
                ->where('activity_id', $activityId)
                ->whereIn('player_id', $playerIds)
                ->where('status', LotteryTicketBetProgress::STATUS_ACTIVE)
                ->get();

            $pushedCount = 0;

            foreach ($progressRecords as $progress) {
                try {
                    // 计算本次新增的打码量
                    $chipAmount = $playerBetAmounts[$progress->player_id] ?? 0;
                    if ($chipAmount <= 0) {
                        continue;
                    }

                    // 计算旧的周期内打码量（取余数）
                    $oldAmount = $progress->current_bet_amount - $chipAmount;
                    $oldCycleAmount = fmod($oldAmount, $progress->bet_amount_required);

                    // 计算新的周期内打码量（取余数）
                    $newCycleAmount = fmod($progress->current_bet_amount, $progress->bet_amount_required);

                    // 判断是否跨周期（已发券，上面已经推送过了）
                    if ($newCycleAmount < $oldCycleAmount) {
                        continue; // 跨周期的情况已经在发券时推送过了
                    }

                    // 同一周期内，计算真实进度变化
                    $oldPercent = ($oldCycleAmount / $progress->bet_amount_required) * 100;
                    $newPercent = ($newCycleAmount / $progress->bet_amount_required) * 100;
                    $percentChange = abs($newPercent - $oldPercent);

                    // ⭐ 智能推送策略：
                    // 1. 单次打码 ≥ 10元，或
                    // 2. 进度变化 ≥ 5%
                    $shouldPush = (
                        $chipAmount >= 10 ||   // 单次打码超过10元
                        $percentChange >= 5    // 进度变化≥5%
                    );

                    if ($shouldPush) {
                        LotteryTicketPushService::pushBetProgressUpdate(
                            $progress->player_id,
                            $activityId,
                            $progress->current_bet_amount,
                            $progress->bet_amount_required,
                            $progress->progress_percent,
                            $progress->remaining_bet_amount
                        );
                        $pushedCount++;
                    }

                } catch (\Exception $e) {
                    Log::warning('[摸奖券] 推送进度更新失败', [
                        'player_id' => $progress->player_id,
                        'error' => $e->getMessage(),
                    ]);
                }
            }

            if ($pushedCount > 0) {
                Log::debug('[摸奖券] 打码进度推送完成', [
                    'activity_id' => $activityId,
                    'pushed_count' => $pushedCount,
                ]);
            }

        } catch (\Exception $e) {
            Log::error('[摸奖券] 批量推送进度失败', [
                'activity_id' => $activityId,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 单个进度行的发券 + 乐观锁推进周期数（冲突重读重试）
     *
     * @param LotteryTicketIssueService $issueService
     * @param LotteryTicketActivity|null $activity 活动对象（推送文案用，允许为空）
     * @param int $activityId
     * @param object $progress 进度行（stdClass）
     * @param string $scene 调用场景（仅用于日志）
     * @return int 本玩家实际发放的券数
     */
    private static function issueTicketsWithLock(
        LotteryTicketIssueService $issueService,
        ?LotteryTicketActivity $activity,
        int $activityId,
        object $progress,
        string $scene
    ): int {
        $attempts = 0;

        while (true) {
            $attempts++;

            // 计算应发券数
            $newCycles = floor($progress->current_bet_amount / $progress->bet_amount_required);
            $cyclesToIssue = $newCycles - $progress->cycles_completed;

            if ($cyclesToIssue <= 0) {
                return 0;
            }

            $ticketsToIssue = $cyclesToIssue * $progress->ticket_count_per_cycle;

            try {
                // ⭐ 发券 + 进度推进放在同一事务
                Db::beginTransaction();
                try {
                    // 批量发券（来源：打码获得）
                    $result = $issueService->issueTicketsBatch(
                        $activityId,
                        (int)$progress->player_id,
                        (int)$ticketsToIssue,
                        LotteryTicket::SOURCE_BETTING
                    );

                    $issuedCount = $result['count'];

                    // ⭐ 乐观锁：只有周期数仍是我们读到的值时才推进，防止并发重复发券
                    $affected = Db::update("
                        UPDATE lottery_ticket_bet_progress
                        SET cycles_completed = ?,
                            total_tickets_issued = total_tickets_issued + ?,
                            last_issued_at = NOW(),
                            updated_at = NOW()
                        WHERE id = ?
                          AND cycles_completed = ?
                    ", [$newCycles, $issuedCount, $progress->id, $progress->cycles_completed]);

                    if ($affected === 0) {
                        // 乐观锁冲突：其他进程已推进周期数 → 回滚本次发券，重读进度行后重试
                        Db::rollBack();

                        Log::warning('[摸奖券] 发券乐观锁冲突：其他进程已发券，重读进度后重试', [
                            'activity_id' => $activityId,
                            'scene' => $scene,
                            'progress_id' => $progress->id,
                            'player_id' => $progress->player_id,
                            'attempt' => $attempts,
                        ]);

                        $fresh = self::findProgressRow((int)$progress->id);
                        if (!$fresh) {
                            return 0;
                        }
                        $progress = $fresh;

                        if ($attempts >= self::MAX_ISSUE_LOCK_RETRY) {
                            Log::warning('[摸奖券] 发券乐观锁冲突重试达上限，放弃本轮（下轮扫描会补发）', [
                                'activity_id' => $activityId,
                                'scene' => $scene,
                                'progress_id' => $progress->id,
                                'player_id' => $progress->player_id,
                                'max_retry' => self::MAX_ISSUE_LOCK_RETRY,
                            ]);
                            return 0;
                        }

                        continue;
                    }

                    Db::commit();

                    Log::info('[摸奖券] 发券成功', [
                        'activity_id' => $activityId,
                        'scene' => $scene,
                        'player_id' => $progress->player_id,
                        'tickets_issued' => $issuedCount,
                        'new_cycles' => $newCycles,
                    ]);

                    // ⭐ 推送发券通知和打码进度更新（推送失败不影响发券结果）
                    try {
                        if ($activity) {
                            // 推送发券通知（弹窗）
                            $message = sprintf('您在活動「%s」中獲得了 %d 張摸獎券！', $activity->name, $issuedCount);
                            LotteryTicketPushService::pushPlayerTicketsUpdate($progress->player_id, $message);

                            // 重新获取最新进度数据用于推送
                            $updatedProgress = LotteryTicketBetProgress::find($progress->id);
                            if ($updatedProgress) {
                                // 推送打码进度更新（静默）
                                LotteryTicketPushService::pushBetProgressUpdate(
                                    $progress->player_id,
                                    $activityId,
                                    $updatedProgress->current_bet_amount,
                                    $updatedProgress->bet_amount_required,
                                    $updatedProgress->progress_percent,
                                    $updatedProgress->remaining_bet_amount
                                );
                            }
                        }
                    } catch (\Exception $e) {
                        Log::warning('[摸奖券] 发券推送失败', [
                            'player_id' => $progress->player_id,
                            'error' => $e->getMessage(),
                        ]);
                    }

                    return $issuedCount;

                } catch (\Exception $e) {
                    Db::rollBack();
                    throw $e;
                }

            } catch (\Exception $e) {
                Log::error('[摸奖券] 发券失败', [
                    'activity_id' => $activityId,
                    'scene' => $scene,
                    'progress_id' => $progress->id,
                    'player_id' => $progress->player_id,
                    'error' => $e->getMessage(),
                ]);
                return 0;
            }
        }
    }

    /**
     * 重读进度行（乐观锁冲突后重算用）
     *
     * @param int $progressId
     * @return object|null stdClass
     */
    private static function findProgressRow(int $progressId): ?object
    {
        return Db::selectOne("
            SELECT id, player_id, current_bet_amount, bet_amount_required,
                   cycles_completed, ticket_count_per_cycle
            FROM lottery_ticket_bet_progress
            WHERE id = ?
        ", [$progressId]);
    }

    /**
     * 批量更新打码金额（使用CASE WHEN，累加式）
     * ⭐ 一条SQL更新所有玩家
     *
     * @param int $activityId
     * @param array $playersToUpdate [player_id => chip_amount]
     * @param \Illuminate\Support\Collection $progressRecords
     * @return int 更新的玩家数
     */
    private static function batchUpdateBetAmount(int $activityId, array $playersToUpdate, $progressRecords): int
    {
        if (empty($playersToUpdate)) {
            return 0;
        }

        // 分批处理（每次最多500个）
        $chunks = array_chunk($playersToUpdate, 500, true);
        $totalUpdated = 0;

        foreach ($chunks as $chunk) {
            $whenCases = [];
            $playerIdsArray = [];

            foreach ($chunk as $playerId => $chipAmount) {
                $progress = $progressRecords[$playerId];
                $newAmount = $progress->current_bet_amount + $chipAmount;

                $whenCases[] = "WHEN {$playerId} THEN {$newAmount}";
                $playerIdsArray[] = $playerId;
            }

            if (empty($whenCases)) {
                continue;
            }

            $playerIdsStr = implode(',', $playerIdsArray);
            $caseSql = implode(' ', $whenCases);

            // ⭐ 批量更新SQL
            $sql = "
                UPDATE lottery_ticket_bet_progress
                SET current_bet_amount = CASE player_id {$caseSql} END,
                    updated_at = NOW()
                WHERE activity_id = ?
                  AND player_id IN ({$playerIdsStr})
                  AND status = 1
            ";

            $affected = Db::update($sql, [$activityId]);
            $totalUpdated += $affected;
        }

        return $totalUpdated;
    }

    /**
     * 批量创建打码进度
     *
     * @param int $activityId
     * @param array $playersToCreate [player_id => chip_amount]
     * @return int 创建的玩家数
     */
    private static function batchCreateProgress(int $activityId, array $playersToCreate): int
    {
        $createCount = 0;

        // ⭐ 每轮只装载一次活动/VIP配置（T6），避免逐玩家重复 find()/查询
        $configBundle = self::loadActivityConfig($activityId);

        // 逐个创建（需要按玩家VIP等级匹配配置）
        foreach ($playersToCreate as $playerId => $chipAmount) {
            try {
                $progress = self::createProgressForPlayer(
                    $activityId,
                    $playerId,
                    $configBundle['activity'],
                    $configBundle['vip_configs']
                );

                if ($progress) {
                    // 更新初始打码量
                    $progress->current_bet_amount = $chipAmount;
                    $progress->save();
                    $createCount++;
                } else {
                    // 玩家没有匹配的VIP配置，或活动已结束
                    $player = Player::find($playerId);
                    Log::warning('[摸奖券] 玩家无法创建打码进度，跳过发券', [
                        'activity_id' => $activityId,
                        'player_id' => $playerId,
                        'player_vip_level_id' => $player ? $player->vip_level_id : null,
                        'chip_amount' => $chipAmount,
                        'reason' => '无匹配VIP配置或活动已结束',
                    ]);
                }
            } catch (\Exception $e) {
                Log::warning('[摸奖券] 创建打码进度失败', [
                    'activity_id' => $activityId,
                    'player_id' => $playerId,
                    'error' => $e->getMessage(),
                ]);
            }
        }

        return $createCount;
    }

    /**
     * 读取活动打码范围（scope）
     *
     * ⭐ LotteryTicketWagerScopeService::getScope() 由打码范围功能提供：
     *   返回 ['department' => int[], 'machine_category' => int[], 'game_platform' => int[]]
     *
     * ⚠️ 兼容策略（关键）：scope 为空（含服务不存在/读取失败）→ 完全走存量口径，
     *   保证存量进行中活动零变化；scope 非空 → 按 scope 精确过滤。
     *
     * @param int $activityId
     * @return array{department: int[], machine_category: int[], game_platform: int[]}
     */
    private static function getWagerScope(int $activityId): array
    {
        $empty = ['department' => [], 'machine_category' => [], 'game_platform' => []];

        if (!class_exists(LotteryTicketWagerScopeService::class)) {
            if (!self::$scopeServiceMissingLogged) {
                self::$scopeServiceMissingLogged = true;
                Log::error('[摸奖券] LotteryTicketWagerScopeService 不存在，打码范围过滤未生效（按无范围/存量口径统计）', [
                    'activity_id' => $activityId,
                ]);
            }
            return $empty;
        }

        try {
            $scope = LotteryTicketWagerScopeService::getScope($activityId);
        } catch (\Throwable $e) {
            Log::warning('[摸奖券] 读取打码范围失败，本次按无范围/存量口径统计', [
                'activity_id' => $activityId,
                'error' => $e->getMessage(),
            ]);
            return $empty;
        }

        if (!is_array($scope)) {
            return $empty;
        }

        return [
            'department' => self::normalizeScopeIds($scope['department'] ?? []),
            'machine_category' => self::normalizeScopeIds($scope['machine_category'] ?? []),
            'game_platform' => self::normalizeScopeIds($scope['game_platform'] ?? []),
        ];
    }

    /**
     * scope ref_id 列表归一化（去重、去非正整数）
     *
     * @param mixed $ids
     * @return int[]
     */
    private static function normalizeScopeIds($ids): array
    {
        if (!is_array($ids)) {
            return [];
        }

        $result = [];
        foreach ($ids as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $result[$id] = $id;
            }
        }

        return array_values($result);
    }

    /**
     * 记录慢查询日志
     *
     * @param string $queryName 查询名称
     * @param float $duration 执行时间（毫秒）
     */
    private static function logSlowQuery(string $queryName, float $duration): void
    {
        $logSlowQueries = config('lottery_ticket.performance.log_slow_queries', true);
        $threshold = config('lottery_ticket.performance.slow_query_threshold', 1000);

        if ($logSlowQueries && $duration > $threshold) {
            Log::warning('[摸奖券] 打码统计慢查询', [
                'query' => $queryName,
                'duration_ms' => round($duration, 2),
                'threshold_ms' => $threshold,
            ]);
        }
    }
}
