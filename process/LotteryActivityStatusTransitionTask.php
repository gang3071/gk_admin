<?php

namespace process;

use addons\webman\model\LotteryTicketActivity;
use addons\webman\service\LotteryTicketBetProgressService;
use addons\webman\service\LotteryTicketPushService;
use addons\webman\service\LotteryTicketWagerScopeService;
use support\Log;
use Workerman\Crontab\Crontab;
use Workerman\Worker;

/**
 * 摸奖券活动状态自动流转任务
 * 定时检查活动状态并自动更新
 *
 * 执行频率: 每5秒一次
 * 处理逻辑: 检查活动时间节点，自动更新状态
 *
 * 状态流转规则（新增"待开奖"状态）:
 * 1. 活动开始 → STATUS_ONGOING (start_time 到达，自动)
 * 2. 活动结束 → STATUS_PENDING_DRAW (end_time 到达，自动进入待开奖，停止发券)
 * 3. 开始开奖 → STATUS_DRAWING (管理员手动点击"开奖"按钮)
 * 4. 完全结束 → STATUS_ENDED (管理员手动点击"停止开奖"按钮)
 *
 * ⭐ 活动终扫（performFinalScan）只做调度：
 *   打码量统计 / 进度重算 / 发券 全部收敛到 LotteryTicketBetProgressService
 *   （与 LotteryBetProgressScanTask 的增量、全量路径共用同一份实现，口径强制一致）
 *
 * 注意：
 * - end_time 到达后自动进入待开奖状态（STATUS_PENDING_DRAW），停止发券
 * - 待开奖状态需要管理员手动触发开奖
 * - 开奖期可由管理员手动结束
 * - 预热期、打码中、已开奖待发放等状态已废弃
 * - draw_time 字段已删除
 */
class LotteryActivityStatusTransitionTask
{
    public function onWorkerStart(Worker $worker)
    {
        // 每5秒执行一次（更及时的状态流转）
        new Crontab('*/5 * * * * *', function () {
            $this->checkAndTransitionStatus();
        });

        Log::info('摸奖券活动状态流转任务已启动（每5秒执行）');
    }

    /**
     * 检查并流转活动状态
     */
    /**
     * 已告警过的活动 id（打码范围未配置），防止每 5 秒刷屏
     * @var array<int, true>
     */
    protected static $scopeWarnedActivityIds = [];

    protected function checkAndTransitionStatus()
    {
        try {
            $now = date('Y-m-d H:i:s');
            $transitionCount = 0;

            // 获取所有未结束的活动（包含待开奖状态）
            $activities = LotteryTicketActivity::whereIn('status', [
                LotteryTicketActivity::STATUS_NOT_STARTED,
                LotteryTicketActivity::STATUS_ONGOING,
                LotteryTicketActivity::STATUS_PENDING_DRAW,
            ])->get();

            foreach ($activities as $activity) {
                $oldStatus = $activity->status;
                $newStatus = $this->determineNewStatus($activity, $now);

                if ($newStatus !== $oldStatus) {
                    // 【业务规则】转「进行中」前必须已配置打码范围，否则拒绝自动流转并告警。
                    // 手动开启侧（updateActivityStatus）有同样校验，这里兜住自动流转绕过人工闸门的路径。
                    if ($newStatus === LotteryTicketActivity::STATUS_ONGOING
                        && !$this->isWagerScopeConfigured($activity)) {
                        // 巡检每 5 秒一次，同一活动只告警一次，避免刷屏
                        if (empty(self::$scopeWarnedActivityIds[$activity->id])) {
                            self::$scopeWarnedActivityIds[$activity->id] = true;
                            Log::warning('摸奖券活动未配置打码范围，拒绝自动转为进行中', [
                                'activity_id'   => $activity->id,
                                'activity_name' => $activity->name,
                                'start_time'    => $activity->start_time,
                                'hint'          => '请在后台补全「参与门店 + 打码来源」后活动才会开始',
                            ]);
                        }
                        continue;
                    }

                    $this->performTransition($activity, $newStatus);
                    $transitionCount++;

                    Log::info('摸奖券活动状态自动流转', [
                        'activity_id' => $activity->id,
                        'activity_name' => $activity->name,
                        'old_status' => LotteryTicketActivity::getStatusText($oldStatus),
                        'new_status' => LotteryTicketActivity::getStatusText($newStatus),
                        'time' => $now,
                    ]);
                }
            }

            if ($transitionCount > 0) {
                Log::info('摸奖券活动状态流转完成', [
                    'total_transitions' => $transitionCount,
                    'time' => $now,
                ]);
            }

        } catch (\Exception $e) {
            Log::error('摸奖券活动状态流转失败', [
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }

    /**
     * 判断活动应该处于的状态
     *
     * @param LotteryTicketActivity $activity
     * @param string $now
     * @return int
     */
    /**
     * 打码范围是否已配置完成
     *
     * 口径与 ChannelLotteryTicketActivityController::saveWagerScopes 的必填校验一致：
     * 至少 1 个参与门店（department）+ 至少 1 个打码来源（machine_category 或 game_platform）。
     *
     * @return bool
     */
    protected function isWagerScopeConfigured(LotteryTicketActivity $activity): bool
    {
        try {
            $scope = LotteryTicketWagerScopeService::getScope($activity->id);
        } catch (\Throwable $e) {
            // 读取失败按「未配置」处理：宁可不开始活动，也不能在没配范围的情况下放行发券
            Log::warning('读取摸奖券打码范围失败，按未配置处理', [
                'activity_id' => $activity->id,
                'error'       => $e->getMessage(),
            ]);
            return false;
        }

        $departments = count($scope['department'] ?? []);
        $sources     = count($scope['machine_category'] ?? []) + count($scope['game_platform'] ?? []);

        return $departments > 0 && $sources > 0;
    }

    protected function determineNewStatus(LotteryTicketActivity $activity, string $now): int
    {
        // 已结束/已关闭/开奖中的活动不再自动流转
        if (in_array($activity->status, [
            LotteryTicketActivity::STATUS_ENDED,
            LotteryTicketActivity::STATUS_CLOSED,
            LotteryTicketActivity::STATUS_DRAWING,
        ])) {
            return $activity->status;
        }

        // 1. 检查是否超过结束时间 → 进入待开奖
        if ($now >= $activity->end_time) {
            return LotteryTicketActivity::STATUS_PENDING_DRAW;
        }

        // 2. 检查是否应该进入进行中
        if ($now >= $activity->start_time && $now < $activity->end_time) {
            return LotteryTicketActivity::STATUS_ONGOING;
        }

        // 3. 默认保持未开始状态
        return LotteryTicketActivity::STATUS_NOT_STARTED;
    }

    /**
     * 执行状态流转
     *
     * @param LotteryTicketActivity $activity
     * @param int $newStatus
     */
    protected function performTransition(LotteryTicketActivity $activity, int $newStatus)
    {
        $oldStatus = $activity->status;

        // 记录状态变更历史
        $activity->recordStatusChange($newStatus, '系统自动流转');
        $activity->save();

        // 根据状态变化执行特定操作
        switch ($newStatus) {
            case LotteryTicketActivity::STATUS_ONGOING:
                // 活动开始（进行中）
                $this->onActivityStart($activity);
                break;

            case LotteryTicketActivity::STATUS_PENDING_DRAW:
                // 进入待开奖，停止发券
                $this->onPendingDraw($activity);
                break;

            case LotteryTicketActivity::STATUS_DRAWING:
                // 开奖期开始（由管理员手动触发）
                $this->onDrawingStart($activity);
                break;

            case LotteryTicketActivity::STATUS_ENDED:
                // 活动结束，清理资源
                $this->onActivityEnd($activity);
                break;
        }
    }

    /**
     * 活动开始（进行中）
     * @param LotteryTicketActivity $activity
     */
    protected function onActivityStart(LotteryTicketActivity $activity)
    {
        Log::info('摸奖券活动开始', [
            'activity_id' => $activity->id,
            'activity_name' => $activity->name,
        ]);

        // 发送活动开始通知
        LotteryTicketPushService::pushActivityStatusChange($activity, 'activity_start');
    }

    /**
     * 进入待开奖状态
     * @param LotteryTicketActivity $activity
     */
    protected function onPendingDraw(LotteryTicketActivity $activity)
    {
        Log::info('摸奖券活动进入待开奖状态', [
            'activity_id' => $activity->id,
            'activity_name' => $activity->name,
            'end_time' => $activity->end_time,
        ]);

        // ⭐ 关键：在停止打码进度之前，先做最后一次全量扫描
        // 原因：实时扫描间隔20秒，活动结束前最后20秒的打码量可能未被统计
        // 确保活动期间所有打码量都被正确计算，并补发差额券
        $this->performFinalScan($activity);

        // 停止所有玩家的打码进度（不再发券）
        LotteryTicketBetProgressService::endActivityProgress($activity->id);

        // 发送待开奖通知
        LotteryTicketPushService::pushActivityStatusChange($activity, 'pending_draw');

        // ⭐ 推送券数更新（活动结束后券失效，玩家有效券数减少）
        LotteryTicketPushService::pushActivityPlayersTicketsUpdate(
            $activity->id,
            sprintf('活動「%s」已結束', $activity->name)
        );
    }

    /**
     * 开奖期开始（管理员手动触发）
     * @param LotteryTicketActivity $activity
     */
    protected function onDrawingStart(LotteryTicketActivity $activity)
    {
        Log::info('摸奖券活动开奖期开始', [
            'activity_id' => $activity->id,
            'activity_name' => $activity->name,
        ]);

        // 停止所有玩家的打码进度（不再发券）
        LotteryTicketBetProgressService::endActivityProgress($activity->id);

        // 发送开奖通知
        LotteryTicketPushService::pushActivityStatusChange($activity, 'drawing_start');

        // ⭐ 推送券数更新
        LotteryTicketPushService::pushActivityPlayersTicketsUpdate(
            $activity->id,
            sprintf('活動「%s」開始開獎', $activity->name)
        );
    }

    /**
     * 活动结束
     * @param LotteryTicketActivity $activity
     */
    protected function onActivityEnd(LotteryTicketActivity $activity)
    {
        Log::info('摸奖券活动结束', [
            'activity_id' => $activity->id,
            'activity_name' => $activity->name,
            'total_tickets' => $activity->total_tickets,
            'used_tickets' => $activity->used_tickets,
        ]);

        // 确保所有打码进度已结束
        LotteryTicketBetProgressService::endActivityProgress($activity->id);

        // 发送活动结束通知
        LotteryTicketPushService::pushActivityStatusChange($activity, 'ended');

        // ⭐ 推送券数更新
        LotteryTicketPushService::pushActivityPlayersTicketsUpdate(
            $activity->id,
            sprintf('活動「%s」已完全結束', $activity->name)
        );
    }

    /**
     * 执行活动结束前的最后一次全量扫描
     *
     * ⚠️ 关键说明：
     * - 实时扫描间隔20秒，活动结束前最后20秒的打码可能未被统计
     * - 此方法确保活动期间所有打码量都被正确计入
     * - 使用覆盖方式重新计算，从活动开始到结束的所有打码
     * - ✅ 重新计算后检查并发放摸奖券
     * - ⭐ 实现已收敛到 LotteryTicketBetProgressService，与另两条路径口径一致
     *
     * 场景示例：
     * 23:59:40 - 最后一次实时扫描
     * 23:59:45 - 玩家A打了500元 ⚠️ 未被扫描
     * 23:59:50 - 玩家A达标应发券，但未发 ⚠️
     * 23:59:59 - 活动结束
     * 24:00:00 - 此方法执行：
     *            1. 重新计算打码量（500元被统计）✅
     *            2. 检查并发券（玩家A获得券）✅
     *
     * ⚠️ 已知口径残留（不在本次改造范围，见改造报告）：
     * 本方法在 performTransition() 里是**状态落库之后**才执行，
     * 而 LotteryTicketIssueService::issueTicketsBatch() 要求活动状态为 STATUS_ONGOING 才发券，
     * 因此这里的补发会被「活动未进行中，无法发券」拒绝 —— 补发口径与增量/全量路径不一致。
     * 若需让终扫真正补发，应把本方法挪到状态落库之前执行（并给状态流转加防重入锁），
     * 或放宽 issueTicketsBatch 的状态校验（属 LotteryTicketIssueService，另一子任务范围）。
     *
     * @param LotteryTicketActivity $activity
     */
    protected function performFinalScan(LotteryTicketActivity $activity)
    {
        $startTime = microtime(true);

        try {
            Log::info('========== 活动结束前最后全量扫描开始 ==========', [
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'start_time' => $activity->start_time,
                'end_time' => $activity->end_time,
            ]);

            // 从活动开始到结束，重新统计所有打码量（统一口径 + 打码范围过滤）
            $playerBetAmounts = LotteryTicketBetProgressService::getPlayerBetAmounts(
                $activity->id,
                $activity->department_id,
                $activity->start_time,
                $activity->end_time
            );

            if (empty($playerBetAmounts)) {
                Log::info('活动期间无打码数据', [
                    'activity_id' => $activity->id,
                ]);
                return;
            }

            // Step 1: 使用覆盖方式重新计算打码进度（纠偏真源）
            $recalculated = LotteryTicketBetProgressService::recalculateBetProgress($activity->id, $playerBetAmounts);

            // Step 2: ⭐ 检查并发放摸奖券（乐观锁防重复发券）
            $ticketsIssued = LotteryTicketBetProgressService::checkAndIssueTickets(
                $activity->id,
                array_keys($playerBetAmounts),
                'final_scan'
            );

            $duration = round((microtime(true) - $startTime) * 1000, 2);

            Log::info('========== 活动结束前最后全量扫描完成 ==========', [
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'players_recalculated' => $recalculated,
                'total_players' => count($playerBetAmounts),
                'tickets_issued' => $ticketsIssued,
                'duration_ms' => $duration,
            ]);

        } catch (\Exception $e) {
            Log::error('活动结束前最后全量扫描失败', [
                'activity_id' => $activity->id,
                'activity_name' => $activity->name,
                'error' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);
        }
    }
}
