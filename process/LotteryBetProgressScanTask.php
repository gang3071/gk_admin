<?php

namespace process;

use addons\webman\model\LotteryTicketActivity;
use addons\webman\service\LotteryTicketBetProgressService;
use support\Cache;
use support\Log;
use Workerman\Crontab\Crontab;
use Workerman\Worker;

/**
 * 摸奖券打码进度扫描任务（性能优化版）
 *
 * 定时扫描新增的游戏记录，批量更新玩家打码进度
 *
 * ⭐ 本任务只做调度：
 * - 时间窗口计算、任务/活动级别锁、日志汇总留在这里
 * - 打码量统计 / 进度重算 / 发券 全部收敛到 LotteryTicketBetProgressService
 *   （与 LotteryActivityStatusTransitionTask 的活动终扫共用同一份实现，口径强制一致）
 *
 * 执行频率:
 * - 每 20 秒增量扫描（累加式）
 * - 每 1 小时全量重算并补发（覆盖式，纠偏真源）
 *
 * ⭐ 性能优化：
 * 1. 批量SQL更新（避免N+1问题）
 * 2. 活动级别锁（支持并发处理）
 * 3. 强制使用索引（提升查询速度）
 * 4. 分离发券逻辑（异步处理）
 * 5. 性能监控（慢查询日志）
 */
class LotteryBetProgressScanTask
{
    /**
     * 缓存键名：上次扫描时间
     */
    const CACHE_KEY_LAST_SCAN = 'lottery_bet_scan_time';

    /**
     * 缓存键名：活动扫描锁前缀
     */
    const CACHE_KEY_ACTIVITY_LOCK = 'lottery_bet_scan_activity_';

    /**
     * 缓存键名：实时扫描任务锁（防止任务并发执行）
     */
    const CACHE_KEY_TASK_LOCK = 'lottery_bet_scan_task_lock';

    /**
     * 缓存键名：全量扫描任务锁（防止任务并发执行）
     */
    const CACHE_KEY_FULL_SCAN_LOCK = 'lottery_bet_full_scan_lock';

    public function onWorkerStart(Worker $worker)
    {
        // 实时增量扫描（每20秒）- 处理新增打码量
        new Crontab('*/20 * * * * *', function () {
            $this->scanAndUpdateBetProgress();
        });

        // 全量补偿扫描（每1小时）- 重新计算所有打码量，修复遗漏数据
        new Crontab('0 */1 * * *', function () {
            $this->fullScanAndRecalculate();
        });

        Log::info('摸奖券打码进度扫描任务已启动（实时20秒 + 全量1小时双轨制）');
    }

    /**
     * 扫描并更新打码进度（增量路径，累加式）
     * ⭐ 支持多活动并发处理
     * ⭐ 任务级别锁：防止定时任务并发执行
     */
    protected function scanAndUpdateBetProgress()
    {
        // ⭐ 任务级别锁：防止上次扫描未完成时，下次扫描就开始
        $taskLockKey = self::CACHE_KEY_TASK_LOCK;

        // 检查任务锁
        if (Cache::get($taskLockKey) === 'running') {
            Log::warning('上次扫描任务尚未完成，跳过本次扫描', [
                'lock_key' => $taskLockKey,
            ]);
            return;
        }

        // 设置任务锁（60秒超时）
        Cache::set($taskLockKey, 'running', 60);

        $startTime = microtime(true);

        try {
            // 获取所有进行中的活动
            $activities = LotteryTicketActivity::query()
                ->where('status', LotteryTicketActivity::STATUS_ONGOING)
                ->get();

            if ($activities->isEmpty()) {
                return;
            }

            // 获取上次扫描时间
            $lastScanTime = Cache::get(self::CACHE_KEY_LAST_SCAN);
            if (!$lastScanTime) {
                // 首次执行，扫描最近5分钟的数据
                $lastScanTime = date('Y-m-d H:i:s', strtotime('-5 minutes'));
            }

            $currentTime = date('Y-m-d H:i:s');
            $totalPlayersUpdated = 0;
            $totalTicketsIssued = 0;
            $processedActivities = 0;

            // ⭐ 并发处理多个活动（活动级别锁）
            foreach ($activities as $activity) {
                $lockKey = self::CACHE_KEY_ACTIVITY_LOCK . $activity->id;

                // 检查活动是否正在处理
                if (Cache::get($lockKey) === 'running') {
                    Log::debug('活动正在处理中，跳过', ['activity_id' => $activity->id]);
                    continue;
                }

                // 活动级别锁（5分钟超时）
                Cache::set($lockKey, 'running', 300);

                try {
                    // 确保只处理活动期间的数据
                    $scanStart = max($lastScanTime, $activity->start_time);
                    $scanEnd = min($currentTime, $activity->end_time);

                    if ($scanStart >= $scanEnd) {
                        Log::info('[摸奖券] 活动时间窗口无效，跳过扫描', [
                            'activity_id' => $activity->id,
                            'scan_start' => $scanStart,
                            'scan_end' => $scanEnd,
                            'activity_end_time' => $activity->end_time,
                            'last_scan_time' => $lastScanTime,
                        ]);
                        continue;
                    }

                    // ⭐ 批量查询并聚合玩家打码量（统一口径 + 打码范围过滤，三条路径共用服务实现）
                    $playerBetAmounts = LotteryTicketBetProgressService::getPlayerBetAmounts(
                        $activity->id,
                        $activity->department_id,
                        $scanStart,
                        $scanEnd
                    );

                    if (empty($playerBetAmounts)) {
                        Log::debug('[摸奖券] 时间窗口内无打码数据', [
                            'activity_id' => $activity->id,
                            'department_id' => $activity->department_id,
                            'scan_range' => [$scanStart, $scanEnd],
                        ]);
                        continue;
                    }

                    // ⭐ 批量更新打码进度（累加式）+ 发券检查（乐观锁防重复发券）
                    $result = LotteryTicketBetProgressService::batchUpdateProgressOptimized($activity->id, $playerBetAmounts);
                    $totalPlayersUpdated += $result['players_count'];
                    $totalTicketsIssued += $result['tickets_issued'];
                    $processedActivities++;

                    Log::info('摸奖券打码进度扫描 - 活动处理完成', [
                        'activity_id' => $activity->id,
                        'activity_name' => $activity->name,
                        'players_updated' => $result['players_count'],
                        'tickets_issued' => $result['tickets_issued'],
                        'time_range' => [$scanStart, $scanEnd],
                    ]);

                } catch (\Exception $e) {
                    Log::error('活动处理失败', [
                        'activity_id' => $activity->id,
                        'error' => $e->getMessage(),
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                    ]);
                } finally {
                    // 释放活动锁
                    Cache::delete($lockKey);
                }
            }

            // 更新扫描时间
            Cache::set(self::CACHE_KEY_LAST_SCAN, $currentTime, 86400);

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            Log::info('摸奖券打码进度扫描完成', [
                'activities_total' => $activities->count(),
                'activities_processed' => $processedActivities,
                'players_updated' => $totalPlayersUpdated,
                'tickets_issued' => $totalTicketsIssued,
                'duration_ms' => $duration,
                'time_range' => [$lastScanTime, $currentTime],
            ]);

            // 慢任务警告
            $maxDuration = config('lottery_ticket.performance.max_scan_duration', 30) * 1000;
            if ($duration > $maxDuration) {
                Log::warning('摸奖券扫描任务执行时间过长', [
                    'duration_ms' => $duration,
                    'threshold_ms' => $maxDuration,
                ]);
            }

        } catch (\Exception $e) {
            Log::error('摸奖券打码进度扫描失败', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            // ⭐ 释放任务锁（无论成功或失败都要释放）
            Cache::delete($taskLockKey);
        }
    }

    /**
     * 全量扫描并重新计算（每1小时执行）
     *
     * ⚠️ 重要说明：
     * - 使用覆盖方式更新打码量，而不是累加
     * - 从活动开始时间重新统计所有打码量
     * - 自动修复实时扫描可能遗漏的数据
     * - 确保 current_bet_amount 始终准确
     * - ⭐ 任务级别锁：防止全量扫描并发执行
     *
     * 工作原理：
     * 1. 查询活动从开始到现在的所有打码记录（与增量/终扫同一份 getPlayerBetAmounts 口径）
     * 2. 重新计算每个玩家的总打码量
     * 3. 直接设置 current_bet_amount = 计算值（覆盖，不累加）
     * 4. 无论实时扫描是否失败，都能确保数据最终一致
     */
    protected function fullScanAndRecalculate()
    {
        // ⭐ 全量扫描任务锁：防止并发执行
        $fullScanLockKey = self::CACHE_KEY_FULL_SCAN_LOCK;

        // 检查全量扫描锁
        if (Cache::get($fullScanLockKey) === 'running') {
            Log::warning('上次全量扫描尚未完成，跳过本次扫描', [
                'lock_key' => $fullScanLockKey,
            ]);
            return;
        }

        // 设置全量扫描锁（30分钟超时）
        Cache::set($fullScanLockKey, 'running', 1800);

        Log::info('========== 开始全量扫描并重新计算打码进度 ==========');

        $startTime = microtime(true);

        try {
            // 获取所有进行中的活动
            $activities = LotteryTicketActivity::query()
                ->where('status', LotteryTicketActivity::STATUS_ONGOING)
                ->get();

            if ($activities->isEmpty()) {
                Log::info('暂无进行中的活动，跳过全量扫描');
                return;
            }

            $currentTime = date('Y-m-d H:i:s');
            $totalRecalculated = 0;
            $totalActivities = $activities->count();
            $processedActivities = 0;
            $failedActivities = 0;

            Log::info('全量扫描开始', [
                'total_activities' => $totalActivities,
                'scan_time' => $currentTime,
            ]);

            foreach ($activities as $activity) {
                try {
                    $activityStartTime = microtime(true);

                    // ⭐ 关键：从活动开始到当前时间，重新统计所有打码量
                    $scanStart = $activity->start_time;
                    $scanEnd = min($currentTime, $activity->end_time);

                    if ($scanStart >= $scanEnd) {
                        Log::debug('活动时间窗口无效，跳过', [
                            'activity_id' => $activity->id,
                            'start' => $scanStart,
                            'end' => $scanEnd,
                        ]);
                        continue;
                    }

                    // 查询整个活动期间的所有打码量（统一口径 + 打码范围过滤）
                    $playerBetAmounts = LotteryTicketBetProgressService::getPlayerBetAmounts(
                        $activity->id,
                        $activity->department_id,
                        $scanStart,
                        $scanEnd
                    );

                    if (empty($playerBetAmounts)) {
                        Log::debug('活动暂无打码数据', [
                            'activity_id' => $activity->id,
                            'activity_name' => $activity->name,
                        ]);
                        $processedActivities++;
                        continue;
                    }

                    // Step 1: ✅ 使用覆盖方式重新计算（核心方法，纠偏真源）
                    $recalculated = LotteryTicketBetProgressService::recalculateBetProgress($activity->id, $playerBetAmounts);
                    $totalRecalculated += $recalculated;

                    // Step 2: ⭐ 补发差额券（乐观锁防重复发券）
                    $ticketsIssued = LotteryTicketBetProgressService::checkAndIssueTickets(
                        $activity->id,
                        array_keys($playerBetAmounts),
                        'full_scan'
                    );

                    $processedActivities++;

                    $activityDuration = round((microtime(true) - $activityStartTime) * 1000, 2);

                    Log::info('活动全量重算完成', [
                        'activity_id' => $activity->id,
                        'activity_name' => $activity->name,
                        'time_range' => [$scanStart, $scanEnd],
                        'players_recalculated' => $recalculated,
                        'tickets_issued' => $ticketsIssued,
                        'duration_ms' => $activityDuration,
                    ]);

                } catch (\Exception $e) {
                    $failedActivities++;
                    Log::error('活动全量重算失败', [
                        'activity_id' => $activity->id,
                        'activity_name' => $activity->name ?? 'Unknown',
                        'error' => $e->getMessage(),
                        'file' => $e->getFile(),
                        'line' => $e->getLine(),
                    ]);
                }
            }

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            Log::info('========== 全量扫描完成 ==========', [
                'total_activities' => $totalActivities,
                'processed_activities' => $processedActivities,
                'failed_activities' => $failedActivities,
                'total_players_recalculated' => $totalRecalculated,
                'duration_ms' => $duration,
            ]);

            // 慢任务警告
            $maxDuration = config('lottery_ticket.performance.max_full_scan_duration', 60) * 1000;
            if ($duration > $maxDuration) {
                Log::warning('全量扫描执行时间过长', [
                    'duration_ms' => $duration,
                    'threshold_ms' => $maxDuration,
                    'suggestion' => '考虑优化数据库索引或调整扫描策略',
                ]);
            }

        } catch (\Exception $e) {
            Log::error('全量扫描失败', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);
        } finally {
            // ⭐ 释放全量扫描锁（无论成功或失败都要释放）
            Cache::delete($fullScanLockKey);
        }
    }
}
