<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\grid\SummaryGrid;
use addons\webman\model\AdminUser;
use addons\webman\model\GameType;
use addons\webman\model\Player;
use Carbon\Carbon;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\PlayerLotteryRecord;
use addons\webman\model\PlayerWithdrawRecord;
use addons\webman\model\StoreAgentShiftHandoverRecord;
use addons\webman\model\TicketRecord;
use addons\webman\model\StoreShiftDeviceDetail;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\collapse\Collapse;
use ExAdmin\ui\component\grid\grid\Editable;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\statistic\Statistic;
use ExAdmin\ui\component\layout\layout\Layout;
use ExAdmin\ui\component\layout\Row;
use ExAdmin\ui\component\navigation\Pagination;
use ExAdmin\ui\support\Request;

/**
 * 渠道后台 - 店家分润报表
 * @group channel
 */
class ChannelStoreProfitReportController
{
    /**
     * 班次时间范围定义
     * 早班: 08:00-16:00
     * 中班: 16:00-00:00
     * 晚班: 00:00-08:00
     */
    private const SHIFT_RANGES = [
        'morning' => ['start' => 8, 'end' => 16],
        'afternoon' => ['start' => 16, 'end' => 24],
        'night' => ['start' => 0, 'end' => 8],
    ];

    /**
     * 金额列（列表列与当前页汇总条共用，保证汇总口径与列表列一致）
     */
    private const AMOUNT_COLUMNS = [
        'open_score_amount', 'withdraw_amount',
        'incoming_ticket_amount', 'ticket_redeem_amount', 'ticket_open_score_amount',
        'counter_ticket_amount', 'counter_redeem_amount',
        'storage_ticket_purchase', 'storage_recharge',
        'redeem_amount', 'redeem_machine_amount', 'ticket_unredeemed_amount', 'experience_coupon_amount',
        'welfare_coupon_amount',
        'electronic_lottery_amount', 'slot_lottery_amount', 'steel_ball_lottery_amount',
        'activity_total', 'lottery_ticket_reward_amount', 'red_packet_reward_amount', 'spin_reward_amount',
        'electronic_game_bet_amount', 'machine_bet_amount',
        'total_income', 'total_expense',
    ];

    /**
     * 店家分润报表列表
     * @group channel
     * @auth true
     */
    public function index(): Grid
    {
        /** @var AdminUser $admin */
        $admin = Admin::user();

        // 获取筛选参数
        $exAdminFilter = Request::input('ex_admin_filter', []);
        $createdAtStart = $exAdminFilter['created_at_start'] ?? null;
        $createdAtEnd = $exAdminFilter['created_at_end'] ?? null;
        $dateType = $exAdminFilter['date_type'] ?? null;
        $selectedStoreId = $exAdminFilter['store_id'] ?? null;
        $selectedAgentId = $exAdminFilter['agent_id'] ?? null;
        $remarkKeyword = $exAdminFilter['remark'] ?? null;
        $selectedShift = $exAdminFilter['shift'] ?? null;

        // ========== 第1步：查询店家和代理信息（1条SQL，JOIN代理表） ==========
        $storesQuery = AdminUser::query()
            ->select(['id', 'nickname', 'username', 'parent_admin_id', 'agent_commission', 'channel_commission', 'remark'])
            ->where('department_id', $admin->department_id)
            ->where('type', AdminUser::TYPE_STORE)
            ->where('status', 1)
            ->orderBy('id', 'desc');

        if (!empty($selectedAgentId)) {
            $storesQuery->where('parent_admin_id', $selectedAgentId);
        }
        if (!empty($selectedStoreId)) {
            $storesQuery->where('id', $selectedStoreId);
        }
        if (!empty($remarkKeyword)) {
            $storesQuery->where('remark', 'like', '%' . $remarkKeyword . '%');
        }

        $stores = $storesQuery->get();
        $storeIds = $stores->pluck('id')->toArray();

        if (empty($storeIds)) {
            return $this->buildEmptyGrid();
        }

        // ========== 第2步：批量查询代理信息（1条SQL） ==========
        $agentIds = $stores->pluck('parent_admin_id')->filter()->unique()->values()->toArray();
        $agents = AdminUser::query()
            ->whereIn('id', $agentIds)
            ->get(['id', 'nickname', 'username'])
            ->keyBy('id');

        // ========== 第3步：批量查询所有玩家，按店家分组（1条SQL） ==========
        $allPlayers = Player::query()
            ->whereIn('store_admin_id', $storeIds)
            ->where('is_promoter', 0)
            ->get(['id', 'store_admin_id']);

        // 按 store_admin_id 分组
        $playersByStore = $allPlayers->groupBy('store_admin_id');
        $allPlayerIds = $allPlayers->pluck('id')->toArray();

        // 构建店家 -> 玩家ID映射
        $playerIdsByStore = [];
        foreach ($playersByStore as $storeId => $players) {
            $playerIdsByStore[$storeId] = $players->pluck('id')->toArray();
        }

        // ========== 第4步：构建时间筛选条件 ==========
        $shiftDateRange = $this->getShiftDateRange($selectedShift);

        // ========== 第5步：批量查询开分/洗分/投钞数据（1条SQL） ==========
        $deliveryDataByStore = $this->batchQueryDeliveryData($playerIdsByStore, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // ========== 第6步：批量查询票务数据（1条SQL） ==========
        $ticketDataByStore = $this->batchQueryTicketData($storeIds, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // ========== 第7步：批量查询核销数据（1条SQL） ==========
        $redeemDataByStore = $this->batchQueryRedeemData($storeIds, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // 已拆分/已合并的洗分票：原票已被新票替代，需从“未核销”中剔除
        $splitMergedByStore = $this->batchQuerySplitMergedData($storeIds, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // ========== 第8步：批量查询拉彩数据（1条SQL） ==========
        $lotteryDataByStore = $this->batchQueryLotteryData($playerIdsByStore, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // ========== 第9步：批量查询打码量数据（1条SQL） ==========
        $betDataByStore = $this->batchQueryBetData($storeIds, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // ========== 第10步：组装报表数据 ==========
        $reportData = [];
        foreach ($stores as $store) {
            $storeId = $store->id;
            $playerIds = $playerIdsByStore[$storeId] ?? [];
            $deviceCount = count($playerIds);

            // 代理信息
            $agent = $agents->get($store->parent_admin_id);
            $agentName = $agent ? ($agent->nickname ?: $agent->username) : '-';

            // 开分/洗分/投钞
            $deliveryData = $deliveryDataByStore[$storeId] ?? null;
            $rechargeAmount = floatval($deliveryData->recharge_amount ?? 0);
            $openScoreAmount = floatval($deliveryData->open_score_amount ?? 0);
            $withdrawAmount = floatval($deliveryData->withdraw_amount ?? 0);
            $ticketRedeemAmount = floatval($deliveryData->ticket_redeem_amount ?? 0);
            $machinePutPoint = floatval($deliveryData->machine_put_point ?? 0);
            $storageRecharge = floatval($deliveryData->storage_recharge ?? 0);
            $activityTotal = floatval($deliveryData->activity_total ?? 0);
            $lotteryTicketRewardAmount = floatval($deliveryData->lottery_ticket_reward_amount ?? 0);
            $redPacketRewardAmount = floatval($deliveryData->red_packet_reward_amount ?? 0);
            $spinRewardAmount = floatval($deliveryData->spin_reward_amount ?? 0);

            // 票务数据
            $ticketData = $ticketDataByStore[$storeId] ?? null;
            $ticketOpenScoreAmount = floatval($ticketData->ticket_open_score_amount ?? 0);
            $counterTicketAmount = floatval($ticketData->counter_ticket_amount ?? 0);
            $storageTicketPurchase = floatval($ticketData->storage_ticket_purchase ?? 0);
            $experienceCouponAmount = floatval($ticketData->experience_coupon_amount ?? 0);
            $welfareCouponAmount = floatval($ticketData->welfare_coupon_amount ?? 0);

            // 核销数据
            $redeemData = $redeemDataByStore[$storeId] ?? null;
            $counterRedeemAmount = floatval($redeemData->counter_redeem_amount ?? 0);
            $ticketOpenScoreUsedAmount = floatval($redeemData->ticket_open_score_used_amount ?? 0);
            $redeemAmount = floatval($redeemData->redeem_amount ?? 0);
            $redeemMachineAmount = floatval($redeemData->redeem_machine_amount ?? 0);

            // 入票 = 开票机台使用 + 核销机台使用
            $incomingTicketAmount = bcadd($ticketOpenScoreUsedAmount, $redeemMachineAmount, 2);
            // 未核销 = 出卷 - 后台核销 - 机台核销 + 柜台核销 - 已拆分/已合并
            $totalRedeem = bcadd($redeemAmount, $redeemMachineAmount, 2);
            $splitMergedAmount = floatval($splitMergedByStore[$storeId] ?? 0);
            $ticketUnredeemedAmount = bcsub(
                bcadd(bcsub($ticketRedeemAmount, $totalRedeem, 2), $counterRedeemAmount, 2),
                $splitMergedAmount,
                2
            );

            // 拉彩数据（拆分为電子/斯洛/鋼珠彩金）
            $lotteryData = $lotteryDataByStore[$storeId] ?? null;
            $electronicLotteryAmount = floatval($lotteryData->electronic_lottery_amount ?? 0);
            $slotLotteryAmount = floatval($lotteryData->slot_lottery_amount ?? 0);
            $steelBallLotteryAmount = floatval($lotteryData->steel_ball_lottery_amount ?? 0);

            // 打码量数据
            $betData = $betDataByStore[$storeId] ?? null;
            $electronicGameBetAmount = floatval($betData->electronic_game_bet_amount ?? 0);
            $machineBetAmount = floatval($betData->machine_bet_amount ?? 0);

            // 从开分中扣除福利券和体验券
            $ticketAmount = bcadd($experienceCouponAmount, $welfareCouponAmount, 2);
            $rechargeAmount = bcsub($rechargeAmount, $ticketAmount, 2);

            // 计算小计 = (开分 + 投钞) - 洗分
            $totalIn = bcadd($rechargeAmount, $machinePutPoint, 2);
            $subtotal = bcsub($totalIn, $withdrawAmount, 2);

            // 总收入 = 开分 + 开票
            $totalIncome = bcadd($openScoreAmount, $ticketOpenScoreAmount, 2);
            // 总支出 = 洗分 + 核销金额
            $totalExpense = bcadd($withdrawAmount, $redeemAmount, 2);
            // 总利润 = 总收入 - 总支出
            $totalProfit = bcsub($totalIncome, $totalExpense, 2);

            // 分润计算
            $agentCommission = floatval($store->agent_commission ?? 0);
            $agentProfit = bcmul($totalProfit, bcdiv($agentCommission, 100, 4), 2);
            $channelCommission = floatval($store->channel_commission ?? 0);
            $channelProfit = bcmul($totalProfit, bcdiv($channelCommission, 100, 4), 2);

            $reportData[] = [
                'id' => $store->id,
                'store_name' => $store->nickname,
                'store_username' => $store->username,
                'agent_name' => $agentName,
                'device_count' => $deviceCount,
                'agent_commission' => $agentCommission,
                'channel_commission' => $channelCommission,
                'remark' => $store->remark ?? '',
                'recharge_amount' => $rechargeAmount,
                'open_score_amount' => $openScoreAmount,
                'withdraw_amount' => $withdrawAmount,
                'machine_put_point' => $machinePutPoint,
                'electronic_lottery_amount' => $electronicLotteryAmount,
                'slot_lottery_amount' => $slotLotteryAmount,
                'steel_ball_lottery_amount' => $steelBallLotteryAmount,
                'activity_total' => $activityTotal,
                'lottery_ticket_reward_amount' => $lotteryTicketRewardAmount,
                'red_packet_reward_amount' => $redPacketRewardAmount,
                'spin_reward_amount' => $spinRewardAmount,
                'electronic_game_bet_amount' => $electronicGameBetAmount,
                'machine_bet_amount' => $machineBetAmount,
                'incoming_ticket_amount' => $incomingTicketAmount,
                'ticket_redeem_amount' => $ticketRedeemAmount,
                'ticket_open_score_amount' => $ticketOpenScoreAmount,
                'counter_ticket_amount' => $counterTicketAmount,
                'storage_ticket_purchase' => $storageTicketPurchase,
                'counter_redeem_amount' => $counterRedeemAmount,
                'storage_recharge' => $storageRecharge,
                'redeem_amount' => $redeemAmount,
                'redeem_machine_amount' => $redeemMachineAmount,
                'ticket_unredeemed_amount' => $ticketUnredeemedAmount,
                'experience_coupon_amount' => $experienceCouponAmount,
                'welfare_coupon_amount' => $welfareCouponAmount,
                'subtotal' => $subtotal,
                'agent_profit' => $agentProfit,
                'channel_profit' => $channelProfit,
                'total_income' => $totalIncome,
                'total_expense' => $totalExpense,
                'total_profit' => $totalProfit,
            ];
        }

        // 计算统计数据
        $totalStats = [
            'total_machine_put' => 0,
            'total_electronic_lottery' => 0,
            'total_slot_lottery' => 0,
            'total_steel_ball_lottery' => 0,
            'total_activity' => 0,
            'total_lottery_ticket_reward' => 0,
            'total_red_packet_reward' => 0,
            'total_spin_reward' => 0,
            'total_agent_profit' => 0,
            'total_channel_profit' => 0,
            'total_income' => 0,
            'total_expense' => 0,
            'total_profit' => 0,
        ];

        foreach ($reportData as $item) {
            $totalStats['total_machine_put'] = bcadd($totalStats['total_machine_put'], $item['machine_put_point'], 2);
            $totalStats['total_electronic_lottery'] = bcadd($totalStats['total_electronic_lottery'], $item['electronic_lottery_amount'], 2);
            $totalStats['total_slot_lottery'] = bcadd($totalStats['total_slot_lottery'], $item['slot_lottery_amount'], 2);
            $totalStats['total_steel_ball_lottery'] = bcadd($totalStats['total_steel_ball_lottery'], $item['steel_ball_lottery_amount'], 2);
            $totalStats['total_activity'] = bcadd($totalStats['total_activity'] ?? 0, $item['activity_total'], 2);
            $totalStats['total_lottery_ticket_reward'] = bcadd($totalStats['total_lottery_ticket_reward'], $item['lottery_ticket_reward_amount'], 2);
            $totalStats['total_red_packet_reward'] = bcadd($totalStats['total_red_packet_reward'], $item['red_packet_reward_amount'], 2);
            $totalStats['total_spin_reward'] = bcadd($totalStats['total_spin_reward'], $item['spin_reward_amount'], 2);
            $totalStats['total_agent_profit'] = bcadd($totalStats['total_agent_profit'], $item['agent_profit'], 2);
            $totalStats['total_channel_profit'] = bcadd($totalStats['total_channel_profit'], $item['channel_profit'], 2);
            $totalStats['total_income'] = bcadd($totalStats['total_income'], $item['total_income'], 2);
            $totalStats['total_expense'] = bcadd($totalStats['total_expense'], $item['total_expense'], 2);
            $totalStats['total_profit'] = bcadd($totalStats['total_profit'], $item['total_profit'], 2);
        }

        // 获取选项列表（懒加载，仅在需要时查询）
        $storeOptions = $this->getStoreOptions($admin->department_id);
        $agentOptions = $this->getAgentOptions($admin->department_id);

        return SummaryGrid::create($reportData, function (SummaryGrid $grid) use ($exAdminFilter, $reportData, $storeOptions, $agentOptions, $totalStats) {
            $grid->title(admin_trans('channel_store_profit.title'));
            $grid->autoHeight();
            $grid->bordered(true);

            // 统计卡片
            $this->buildStatisticCards($grid, $totalStats);

            // 列定义
            $this->buildGridColumns($grid);

            // 列表内汇总行（每页最后一行）
            $this->buildPageSummary($grid, $reportData);

            // 筛选器
            $this->buildGridFilter($grid, $storeOptions, $agentOptions);

            // 处理列表编辑更新
            $grid->updateing(function ($ids, $data) {
                if (isset($ids[0]) && isset($data['remark'])) {
                    if (AdminUser::query()->where('id', $ids[0])->update(['remark' => $data['remark']])) {
                        return message_success(admin_trans('channel_store_profit.message.update_success'));
                    }
                }
            });

            $grid->hideAction();
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->hideAdd();
            $grid->expandFilter();
            $grid->attr('is_mongo', true);
            $grid->attr('is_mongo_total', count($reportData));
            $grid->attr('mongo_model', $reportData);
        });
    }

    // ========== 批量查询方法 ==========

    /**
     * 批量查询开分/洗分/投钞数据
     * @param array $playerIdsByStore [storeId => [playerId, ...]]
     * @param string|null $selectedShift
     * @param string|null $dateType
     * @param string|null $createdAtStart
     * @param string|null $createdAtEnd
     * @param array|null $shiftDateRange
     * @return array [storeId => stdClass]
     */
    private function batchQueryDeliveryData(array $playerIdsByStore, ?string $selectedShift, ?string $dateType, ?string $createdAtStart, ?string $createdAtEnd, ?array $shiftDateRange): array
    {
        // 合并所有玩家ID
        $allPlayerIds = [];
        foreach ($playerIdsByStore as $playerIds) {
            $allPlayerIds = array_merge($allPlayerIds, $playerIds);
        }

        if (empty($allPlayerIds)) {
            return [];
        }

        $query = PlayerDeliveryRecord::query()
            ->whereIn('player_id', $allPlayerIds);

        // 应用时间筛选
        $this->applyTimeFilter($query, 'created_at', $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // 批量查询并按 player_id 分组
        $deliveryData = $query->selectRaw("
            player_id,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_RECHARGE . " THEN `amount` ELSE 0 END) AS recharge_amount,
            SUM(CASE WHEN (`type` = " . PlayerDeliveryRecord::TYPE_RECHARGE . " AND `source` = 'artificial_recharge') OR (`type` = " . PlayerDeliveryRecord::TYPE_MACHINE . " AND `source` = 'storage_recharge') THEN `amount` ELSE 0 END) AS open_score_amount,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " AND `source` = 'channel_withdrawal' THEN `amount` ELSE 0 END) AS withdraw_amount,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " AND `source` = 'ticket_redeem' THEN `amount` ELSE 0 END) AS ticket_redeem_amount,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_MACHINE . " THEN `amount` ELSE 0 END) AS machine_put_point,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_MACHINE . " AND `source` = 'storage_recharge' THEN `amount` ELSE 0 END) AS storage_recharge,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS . " THEN `amount` ELSE 0 END) AS activity_total,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD . " THEN `amount` ELSE 0 END) AS lottery_ticket_reward_amount,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD . " THEN `amount` ELSE 0 END) AS red_packet_reward_amount,
            SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_SPIN_REWARD . " THEN `amount` ELSE 0 END) AS spin_reward_amount
        ")->groupBy('player_id')->get();

        // 构建 playerId -> data 映射
        $dataByPlayer = $deliveryData->keyBy('player_id');

        // 按店家聚合
        $result = [];
        foreach ($playerIdsByStore as $storeId => $playerIds) {
            $storeData = (object)[
                'recharge_amount' => 0,
                'open_score_amount' => 0,
                'withdraw_amount' => 0,
                'ticket_redeem_amount' => 0,
                'machine_put_point' => 0,
                'storage_recharge' => 0,
                'activity_total' => 0,
                'lottery_ticket_reward_amount' => 0,
                'red_packet_reward_amount' => 0,
                'spin_reward_amount' => 0,
            ];

            foreach ($playerIds as $playerId) {
                $playerData = $dataByPlayer->get($playerId);
                if ($playerData) {
                    $storeData->recharge_amount += floatval($playerData->recharge_amount);
                    $storeData->open_score_amount += floatval($playerData->open_score_amount);
                    $storeData->withdraw_amount += floatval($playerData->withdraw_amount);
                    $storeData->ticket_redeem_amount += floatval($playerData->ticket_redeem_amount);
                    $storeData->machine_put_point += floatval($playerData->machine_put_point);
                    $storeData->storage_recharge += floatval($playerData->storage_recharge);
                    $storeData->activity_total += floatval($playerData->activity_total);
                    $storeData->lottery_ticket_reward_amount += floatval($playerData->lottery_ticket_reward_amount);
                    $storeData->red_packet_reward_amount += floatval($playerData->red_packet_reward_amount);
                    $storeData->spin_reward_amount += floatval($playerData->spin_reward_amount);
                }
            }

            $result[$storeId] = $storeData;
        }

        return $result;
    }

    /**
     * 批量查询票务数据
     * @param array $storeIds
     * @param string|null $selectedShift
     * @param string|null $dateType
     * @param string|null $createdAtStart
     * @param string|null $createdAtEnd
     * @param array|null $shiftDateRange
     * @return array [storeId => stdClass]
     */
    private function batchQueryTicketData(array $storeIds, ?string $selectedShift, ?string $dateType, ?string $createdAtStart, ?string $createdAtEnd, ?array $shiftDateRange): array
    {
        $query = TicketRecord::query()
            ->whereIn('store_admin_id', $storeIds);

        // 应用时间筛选
        $this->applyTimeFilter($query, 'created_at', $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        $validStatuses = implode(',', [
            TicketRecord::STATUS_NORMAL,
            TicketRecord::STATUS_BACKEND_USED,
            TicketRecord::STATUS_MACHINE_USED,
        ]);

        $ticketData = $query->selectRaw("
            CAST(store_admin_id AS UNSIGNED) as store_admin_id,
            SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_RECHARGE . " AND `status` IN ({$validStatuses}) AND ((`player_id` > 0) OR ((`player_id` = 0 OR `player_id` IS NULL) AND (`source_type` IS NULL OR `source_type` = '" . TicketRecord::SOURCE_TYPE_PURCHASE . "'))) THEN `score` ELSE 0 END) AS ticket_open_score_amount,
            SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_RECHARGE . " AND `status` IN ({$validStatuses}) AND (`player_id` = 0 OR `player_id` IS NULL) AND (`source_type` IS NULL OR `source_type` = '" . TicketRecord::SOURCE_TYPE_PURCHASE . "') THEN `score` ELSE 0 END) AS counter_ticket_amount,
            SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_RECHARGE . " AND `status` IN ({$validStatuses}) AND `source_type` = '" . TicketRecord::SOURCE_TYPE_PURCHASE . "' THEN `score` ELSE 0 END) AS storage_ticket_purchase,
            SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_EXPERIENCE . " AND `status` != " . TicketRecord::STATUS_DISABLED . " THEN `score` ELSE 0 END) AS experience_coupon_amount,
            SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_WELFARE . " AND `status` != " . TicketRecord::STATUS_DISABLED . " THEN `score` ELSE 0 END) AS welfare_coupon_amount
        ")->groupBy('store_admin_id')->get();

        // 确保键是整数类型
        $result = [];
        foreach ($ticketData as $item) {
            $result[(int)$item->store_admin_id] = $item;
        }
        return $result;
    }

    /**
     * 批量查询核销数据
     * @param array $storeIds
     * @param string|null $selectedShift
     * @param string|null $dateType
     * @param string|null $createdAtStart
     * @param string|null $createdAtEnd
     * @param array|null $shiftDateRange
     * @return array [storeId => stdClass]
     */
    private function batchQueryRedeemData(array $storeIds, ?string $selectedShift, ?string $dateType, ?string $createdAtStart, ?string $createdAtEnd, ?array $shiftDateRange): array
    {
        $query = TicketRecord::query()
            ->whereIn('store_admin_id', $storeIds);

        // 核销使用 scanned_at 字段
        $this->applyTimeFilter($query, 'scanned_at', $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        $redeemData = $query->selectRaw("
            CAST(store_admin_id AS UNSIGNED) as store_admin_id,
            SUM(CASE WHEN (`ticket_type` = " . TicketRecord::TYPE_RECHARGE . " AND `status` = " . TicketRecord::STATUS_BACKEND_USED . ") OR (`ticket_type` = " . TicketRecord::TYPE_WITHDRAW . " AND `status` = " . TicketRecord::STATUS_BACKEND_USED . " AND (`player_id` = 0 OR `player_id` IS NULL)) THEN `score` ELSE 0 END) AS counter_redeem_amount,
            SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_RECHARGE . " AND `status` = " . TicketRecord::STATUS_MACHINE_USED . " THEN `score` ELSE 0 END) AS ticket_open_score_used_amount,
            SUM(CASE WHEN `status` = " . TicketRecord::STATUS_BACKEND_USED . " THEN `score` ELSE 0 END) AS redeem_amount,
            SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_WITHDRAW . " AND `status` = " . TicketRecord::STATUS_MACHINE_USED . " THEN `score` ELSE 0 END) AS redeem_machine_amount
        ")->groupBy('store_admin_id')->get();

        // 确保键是整数类型
        $result = [];
        foreach ($redeemData as $item) {
            $result[(int)$item->store_admin_id] = $item;
        }
        return $result;
    }

    /**
     * 批量查询已拆分/已合并的洗分票金额
     *
     * 原票被新票替代后不再算作未核销，需从残差中剔除。
     * 这类票的 scanned_at 恒为空，只能按 created_at 归属时间，
     * 因此不能并入 batchQueryRedeemData（那条整条按 scanned_at 过滤）。
     *
     * @param array $storeIds
     * @param string|null $selectedShift
     * @param string|null $dateType
     * @param string|null $createdAtStart
     * @param string|null $createdAtEnd
     * @param array|null $shiftDateRange
     * @return array [storeId => float]
     */
    private function batchQuerySplitMergedData(array $storeIds, ?string $selectedShift, ?string $dateType, ?string $createdAtStart, ?string $createdAtEnd, ?array $shiftDateRange): array
    {
        if (empty($storeIds)) {
            return [];
        }

        $query = TicketRecord::query()
            ->whereIn('store_admin_id', $storeIds)
            ->where('ticket_type', TicketRecord::TYPE_WITHDRAW)
            ->whereIn('status', [
                TicketRecord::STATUS_SPLIT,
                TicketRecord::STATUS_MERGED,
            ]);

        $this->applyTimeFilter($query, 'created_at', $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        $rows = $query->selectRaw('CAST(store_admin_id AS UNSIGNED) as store_admin_id, SUM(score) as total_score')
            ->groupBy('store_admin_id')
            ->get();

        // 确保键是整数类型
        $result = [];
        foreach ($rows as $row) {
            $result[(int)$row->store_admin_id] = (float)$row->total_score;
        }
        return $result;
    }

    /**
     * 批量查询拉彩数据
     * @param array $playerIdsByStore
     * @param string|null $selectedShift
     * @param string|null $dateType
     * @param string|null $createdAtStart
     * @param string|null $createdAtEnd
     * @param array|null $shiftDateRange
     * @return array [storeId => stdClass]
     */
    private function batchQueryLotteryData(array $playerIdsByStore, ?string $selectedShift, ?string $dateType, ?string $createdAtStart, ?string $createdAtEnd, ?array $shiftDateRange): array
    {
        $allPlayerIds = [];
        foreach ($playerIdsByStore as $playerIds) {
            $allPlayerIds = array_merge($allPlayerIds, $playerIds);
        }

        if (empty($allPlayerIds)) {
            return [];
        }

        $query = PlayerLotteryRecord::query()
            ->whereIn('player_id', $allPlayerIds)
            ->where('status', PlayerLotteryRecord::STATUS_COMPLETE);

        $this->applyTimeFilter($query, 'created_at', $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // 彩金拆分口径与客户端「彩金领取列表」一致：
        // 電子彩金 = source 为电子游戏/手动发放；斯洛/鋼珠彩金 = game_type 为对应实体机台类型
        $lotteryData = $query->selectRaw("
            player_id,
            SUM(CASE WHEN `source` IN (" . PlayerLotteryRecord::SOURCE_GAME . ", " . PlayerLotteryRecord::SOURCE_MANUAL . ") THEN `amount` ELSE 0 END) AS electronic_lottery_amount,
            SUM(CASE WHEN `game_type` = " . GameType::TYPE_SLOT . " THEN `amount` ELSE 0 END) AS slot_lottery_amount,
            SUM(CASE WHEN `game_type` = " . GameType::TYPE_STEEL_BALL . " THEN `amount` ELSE 0 END) AS steel_ball_lottery_amount
        ")->groupBy('player_id')->get();

        $dataByPlayer = $lotteryData->keyBy('player_id');

        // 按店家聚合
        $result = [];
        foreach ($playerIdsByStore as $storeId => $playerIds) {
            $electronicLotteryAmount = 0;
            $slotLotteryAmount = 0;
            $steelBallLotteryAmount = 0;
            foreach ($playerIds as $playerId) {
                $playerData = $dataByPlayer->get($playerId);
                if ($playerData) {
                    $electronicLotteryAmount += floatval($playerData->electronic_lottery_amount);
                    $slotLotteryAmount += floatval($playerData->slot_lottery_amount);
                    $steelBallLotteryAmount += floatval($playerData->steel_ball_lottery_amount);
                }
            }
            $result[$storeId] = (object)[
                'electronic_lottery_amount' => $electronicLotteryAmount,
                'slot_lottery_amount' => $slotLotteryAmount,
                'steel_ball_lottery_amount' => $steelBallLotteryAmount,
            ];
        }

        return $result;
    }

    /**
     * 批量查询打码量数据
     * @param array $storeIds
     * @param string|null $selectedShift
     * @param string|null $dateType
     * @param string|null $createdAtStart
     * @param string|null $createdAtEnd
     * @param array|null $shiftDateRange
     * @return array [storeId => stdClass]
     */
    private function batchQueryBetData(array $storeIds, ?string $selectedShift, ?string $dateType, ?string $createdAtStart, ?string $createdAtEnd, ?array $shiftDateRange): array
    {
        $shiftTable = (new StoreAgentShiftHandoverRecord())->getTable();

        $query = StoreShiftDeviceDetail::query()
            ->join($shiftTable, 'store_shift_device_detail.shift_record_id', '=', $shiftTable . '.id')
            ->where($shiftTable . '.bind_admin_user_id', $storeId = reset($storeIds) ?: 0); // Dummy condition

        // 重置查询条件，重新构建
        $query = StoreShiftDeviceDetail::query()
            ->join($shiftTable, 'store_shift_device_detail.shift_record_id', '=', $shiftTable . '.id')
            ->whereIn($shiftTable . '.bind_admin_user_id', $storeIds);

        // 打码量使用交班记录的 start_time/end_time
        if (!empty($selectedShift) && $shiftDateRange) {
            // 班次优先：使用交班时间范围
            $query->where($shiftTable . '.end_time', '>', $shiftDateRange['start'])
                  ->where($shiftTable . '.start_time', '<', $shiftDateRange['end']);
        } elseif (!empty($dateType)) {
            $query->where(getDateWhere8am($dateType, $shiftTable . '.start_time'));
        } else {
            if (!empty($createdAtStart)) {
                $query->where($shiftTable . '.end_time', '>', $createdAtStart);
            }
            if (!empty($createdAtEnd)) {
                $query->where($shiftTable . '.start_time', '<', $createdAtEnd);
            }
        }

        $betData = $query->selectRaw("
            CAST({$shiftTable}.bind_admin_user_id AS UNSIGNED) as store_admin_id,
            SUM(store_shift_device_detail.electronic_game_bet_amount) as electronic_game_bet_amount,
            SUM(store_shift_device_detail.machine_bet_amount) as machine_bet_amount
        ")->groupBy($shiftTable . '.bind_admin_user_id')->get();

        // 确保键是整数类型
        $result = [];
        foreach ($betData as $item) {
            $result[(int)$item->store_admin_id] = $item;
        }
        return $result;
    }

    // ========== 筛选条件方法 ==========

    /**
     * 获取班次日期范围
     * @param string|null $shift
     * @return array|null ['start' => Carbon, 'end' => Carbon]
     */
    private function getShiftDateRange(?string $shift): ?array
    {
        if (empty($shift) || !isset(self::SHIFT_RANGES[$shift])) {
            return null;
        }

        $range = self::SHIFT_RANGES[$shift];
        $startHour = $range['start'];
        $endHour = $range['end'];

        $now = Carbon::now();
        $today8am = Carbon::today()->setTime(8, 0, 0);

        if ($now->gte($today8am)) {
            $baseDate = Carbon::today();
        } else {
            $baseDate = Carbon::yesterday();
        }

        if ($shift === 'night') {
            $shiftStart = $baseDate->copy()->addDay()->setTime($startHour, 0, 0);
            $shiftEnd = $baseDate->copy()->addDay()->setTime($endHour, 0, 0);
        } else {
            $shiftStart = $baseDate->copy()->setTime($startHour, 0, 0);
            $shiftEnd = $shift === 'afternoon'
                ? $baseDate->copy()->addDay()->setTime(0, 0, 0)
                : $baseDate->copy()->setTime($endHour, 0, 0);
        }

        return ['start' => $shiftStart, 'end' => $shiftEnd];
    }

    /**
     * 应用时间筛选条件（统一方法，消除重复代码）
     * @param \Illuminate\Database\Eloquent\Builder $query
     * @param string $column 时间字段名
     * @param string|null $selectedShift
     * @param string|null $dateType
     * @param string|null $createdAtStart
     * @param string|null $createdAtEnd
     * @param array|null $shiftDateRange
     */
    private function applyTimeFilter($query, string $column, ?string $selectedShift, ?string $dateType, ?string $createdAtStart, ?string $createdAtEnd, ?array $shiftDateRange): void
    {
        if (!empty($selectedShift) && $shiftDateRange) {
            // 班次优先
            $query->where($column, '>', $shiftDateRange['start']->toDateTimeString())
                  ->where($column, '<=', $shiftDateRange['end']->toDateTimeString());
        } elseif (!empty($dateType)) {
            $query->where(getDateWhere8am($dateType, $column));
        } else {
            if (!empty($createdAtStart)) {
                $query->where($column, '>', $createdAtStart);
            }
            if (!empty($createdAtEnd)) {
                $query->where($column, '<=', $createdAtEnd);
            }
        }
    }

    // ========== UI 构建方法 ==========

    /**
     * 构建空数据 Grid
     * @return Grid
     */
    private function buildEmptyGrid(): Grid
    {
        return Grid::create([], function (Grid $grid) {
            $grid->title(admin_trans('channel_store_profit.title'));
            $grid->autoHeight();
            $grid->bordered(true);
            $grid->hideAction();
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->hideAdd();
        });
    }

    /**
     * 构建统计卡片
     * @param Grid $grid
     * @param array $totalStats
     */
    private function buildStatisticCards(Grid $grid, array $totalStats): void
    {
        $exAdminFilter = Request::input('ex_admin_filter', []);

        $layout = Layout::create();
        $layout->row(function (Row $row) use ($exAdminFilter) {
            $row->gutter([10, 0]);
            $row->column(admin_view(plugin()->webman->getPath() . '/views/store_profit_total_info.vue')->attrs([
                'ex_admin_filter' => $exAdminFilter,
                'api_url' => 'ex-admin/addons-webman-controller-ChannelStoreProfitReportController/totalInfo',
                'type' => 'ChannelStoreProfitReport',
                'department_id' => Admin::user()->department_id,
                'trans' => [
                    'panelHeader' => admin_trans('channel_store_profit.stats.panel_header'),
                    'loading' => admin_trans('channel_store_profit.stats.loading'),
                    'refresh' => admin_trans('channel_store_profit.stats.refresh'),
                    'loadError' => admin_trans('channel_store_profit.stats.load_error'),
                    'retry' => admin_trans('channel_store_profit.stats.retry'),
                    'clickToView' => admin_trans('channel_store_profit.stats.click_to_view'),
                    'loadFailedMsg' => admin_trans('channel_store_profit.stats.load_failed_msg'),
                ]
            ]));
        })->style(['background' => '#fff']);

        $grid->header($layout);
    }

    /**
     * 构建 Grid 列定义
     * @param Grid $grid
     */
    private function buildGridColumns(Grid $grid): void
    {
        $grid->column('id', 'ID')->width(80)->align('center');
        $grid->column('store_name', admin_trans('channel_store_profit.fields.store_name'))->width(150)->align('center');
        $grid->column('device_count', admin_trans('channel_store_profit.fields.device_count'))->width(100)->align('center');
        $grid->column('store_username', admin_trans('channel_store_profit.fields.store_username'))->width(120)->align('center');
        $grid->column('agent_name', admin_trans('channel_store_profit.fields.agent_name'))->width(120)->align('center');

        // 金额列
        foreach (self::AMOUNT_COLUMNS as $column) {
            $grid->column($column, admin_trans("channel_store_profit.fields.{$column}"))
                ->display(function ($value) {
                    return number_format(floatval($value), 2);
                })->width(120)->align('center');
        }

        // 利润（带颜色）
        $grid->column('total_profit', admin_trans('channel_store_profit.fields.total_profit'))
            ->display(function ($value) {
                $color = $value >= 0 ? '#3f8600' : '#cf1322';
                return Html::create(number_format(floatval($value), 2))->style(['color' => $color, 'fontWeight' => 'bold']);
            })->width(120)->align('center');

        // 比例列
        $grid->column('agent_commission', admin_trans('channel_store_profit.fields.agent_commission'))
            ->display(function ($value) { return $value . '%'; })->width(100)->align('center');

        $grid->column('agent_profit', admin_trans('channel_store_profit.fields.agent_profit'))
            ->display(function ($value) {
                $color = $value >= 0 ? '#1890ff' : '#fa8c16';
                return Html::create(number_format(floatval($value), 2))->style(['color' => $color, 'fontWeight' => 'bold']);
            })->width(120)->align('center');

        $grid->column('channel_commission', admin_trans('channel_store_profit.fields.channel_commission'))
            ->display(function ($value) { return $value . '%'; })->width(100)->align('center');

        $grid->column('channel_profit', admin_trans('channel_store_profit.fields.channel_profit'))
            ->display(function ($value) {
                $color = $value >= 0 ? '#52c41a' : '#f5222d';
                return Html::create(number_format(floatval($value), 2))->style(['color' => $color, 'fontWeight' => 'bold']);
            })->width(120)->align('center');

        // 备注（可编辑）
        $grid->column('remark', admin_trans('channel_store_profit.fields.remark'))
            ->editable(
                (new Editable)
                    ->textarea('remark')
                    ->showCount()
                    ->maxLength(500)
                    ->rows(3)
            )->width(200)->align('center')->ellipsis(true);
    }

    /**
     * 构建列表内汇总行（每页最后一行）
     *
     * 口径：仅当前分页页展示的数据，切片方式与 Arrays 驱动的分页保持一致
     *
     * @param SummaryGrid $grid
     * @param array $reportData 全量报表数据
     */
    private function buildPageSummary(SummaryGrid $grid, array $reportData): void
    {
        // 分页切片口径与 Arrays 驱动一致：ex_admin_page / ex_admin_size，缺省取分页组件默认值
        $page = max(1, (int)Request::input('ex_admin_page', 1));
        $size = max(1, (int)Request::input('ex_admin_size', Pagination::create()->attr('pageSize')));
        $pageData = array_slice($reportData, ($page - 1) * $size, $size);

        if (empty($pageData)) {
            return;
        }

        $totals = $this->summarizeColumns($pageData);

        $grid->summaryRow($this->buildSummaryRow($totals), ['agent_commission', 'channel_commission', 'remark']);
    }

    /**
     * 汇总当前页数据
     *
     * @param array $pageData 当前页报表数据
     * @return array 字段 => 当前页合计
     */
    private function summarizeColumns(array $pageData): array
    {
        $fields = array_merge(['device_count'], self::AMOUNT_COLUMNS, ['total_profit', 'agent_profit', 'channel_profit']);

        $totals = [];
        foreach ($fields as $field) {
            $total = '0';
            foreach ($pageData as $row) {
                $total = bcadd($total, (string)floatval($row[$field] ?? 0), 2);
            }
            // 设备数量是整数列
            $totals[$field] = $field === 'device_count' ? (int)$total : floatval($total);
        }

        return $totals;
    }

    /**
     * 列表内汇总行原始数据（ID=0、店家名称为「汇总」，其余字段为当前页合计）
     *
     * @param array $totals 字段 => 当前页合计
     * @return array
     */
    private function buildSummaryRow(array $totals): array
    {
        $row = [
            'id' => 0,
            'store_name' => admin_trans('channel_store_profit.summary.row_label'),
            'store_username' => '',
            'agent_name' => '',
        ];
        foreach ($totals as $field => $total) {
            $row[$field] = $total;
        }
        // 比例与备注没有合计含义，汇总行留白
        $row['agent_commission'] = '';
        $row['channel_commission'] = '';
        $row['remark'] = '';

        return $row;
    }

    /**
     * 构建筛选器
     * @param Grid $grid
     * @param array $storeOptions
     * @param array $agentOptions
     */
    private function buildGridFilter(Grid $grid, array $storeOptions, array $agentOptions): void
    {
        $grid->filter(function (Filter $filter) use ($storeOptions, $agentOptions) {
            $filter->eq()->select('agent_id')
                ->placeholder(admin_trans('channel_store_profit.filter.select_agent'))
                ->options(['' => admin_trans('channel_store_profit.filter.all_agents')] + $agentOptions)
                ->style(['width' => '250px']);

            $filter->eq()->select('store_id')
                ->placeholder(admin_trans('channel_store_profit.filter.select_store'))
                ->options(['' => admin_trans('channel_store_profit.filter.all_stores')] + $storeOptions)
                ->style(['width' => '300px']);

            $filter->eq()->select('shift')
                ->placeholder(admin_trans('channel_store_profit.filter.select_shift'))
                ->options([
                    '' => admin_trans('channel_store_profit.filter.all_shifts'),
                    'morning' => admin_trans('channel_store_profit.shift.morning'),
                    'afternoon' => admin_trans('channel_store_profit.shift.afternoon'),
                    'night' => admin_trans('channel_store_profit.shift.night'),
                ])
                ->style(['width' => '200px']);

            $filter->like()->text('remark')
                ->placeholder(admin_trans('channel_store_profit.filter.remark_placeholder'))
                ->style(['width' => '200px']);

            $filter->select('date_type')
                ->placeholder(admin_trans('machine_report.fields.date_type'))
                ->showSearch()
                ->dropdownMatchSelectWidth()
                ->style(['width' => '200px'])
                ->options([
                    1 => admin_trans('machine_report.date_type.1'),
                    2 => admin_trans('machine_report.date_type.2'),
                    3 => admin_trans('machine_report.date_type.3'),
                    4 => admin_trans('machine_report.date_type.4'),
                    5 => admin_trans('machine_report.date_type.5'),
                    6 => admin_trans('machine_report.date_type.6'),
                ]);

            $filter->form()->hidden('created_at_start');
            $filter->form()->hidden('created_at_end');
            $filter->form()->dateTimeRange('created_at_start', 'created_at_end', admin_trans('channel_store_profit.filter.time_range'))->placeholder([
                admin_trans('channel_store_profit.filter.start_time'),
                admin_trans('channel_store_profit.filter.end_time')
            ]);
        });
    }

    /**
     * 获取店家选项
     * @param int $departmentId
     * @return array
     */
    private function getStoreOptions(int $departmentId): array
    {
        return AdminUser::query()
            ->where('department_id', $departmentId)
            ->where('type', AdminUser::TYPE_STORE)
            ->where('status', 1)
            ->orderBy('id', 'desc')
            ->get(['id', 'nickname', 'username'])
            ->mapWithKeys(function ($store) {
                $label = $store->nickname ?: $store->username;
                $label .= " ({$store->username})";
                return [$store->id => $label];
            })
            ->toArray();
    }

    /**
     * 获取代理选项
     * @param int $departmentId
     * @return array
     */
    private function getAgentOptions(int $departmentId): array
    {
        return AdminUser::query()
            ->where('department_id', $departmentId)
            ->where('type', AdminUser::TYPE_AGENT)
            ->where('status', 1)
            ->orderBy('id', 'desc')
            ->get(['id', 'nickname', 'username'])
            ->mapWithKeys(function ($agent) {
                $label = $agent->nickname ?: $agent->username;
                $label .= " ({$agent->username})";
                return [$agent->id => $label];
            })
            ->toArray();
    }

    /**
     * 获取统计数据（异步接口）
     * @group channel
     * @auth true
     * @return \support\Response
     */
    public function totalInfo(): \support\Response
    {
        $request = Request::input();
        $exAdminFilter = $request['ex_admin_filter'] ?? [];
        $admin = Admin::user();

        $createdAtStart = $exAdminFilter['created_at_start'] ?? null;
        $createdAtEnd = $exAdminFilter['created_at_end'] ?? null;
        $dateType = $exAdminFilter['date_type'] ?? null;
        $selectedStoreId = $exAdminFilter['store_id'] ?? null;
        $selectedAgentId = $exAdminFilter['agent_id'] ?? null;
        $remarkKeyword = $exAdminFilter['remark'] ?? null;
        $selectedShift = $exAdminFilter['shift'] ?? null;

        // 查询店家
        $storesQuery = AdminUser::query()
            ->where('department_id', $admin->department_id)
            ->where('type', AdminUser::TYPE_STORE)
            ->where('status', 1);

        if (!empty($selectedAgentId)) {
            $storesQuery->where('parent_admin_id', $selectedAgentId);
        }
        if (!empty($selectedStoreId)) {
            $storesQuery->where('id', $selectedStoreId);
        }
        if (!empty($remarkKeyword)) {
            $storesQuery->where('remark', 'like', '%' . $remarkKeyword . '%');
        }

        $storeIds = $storesQuery->pluck('id')->toArray();

        if (empty($storeIds)) {
            return json([
                'code' => 200,
                'data' => $this->getEmptyStatsData()
            ]);
        }

        // 查询玩家
        $allPlayers = Player::query()
            ->whereIn('store_admin_id', $storeIds)
            ->where('is_promoter', 0)
            ->get(['id', 'store_admin_id']);

        $playersByStore = $allPlayers->groupBy('store_admin_id');
        $playerIdsByStore = [];
        foreach ($playersByStore as $storeId => $players) {
            $playerIdsByStore[$storeId] = $players->pluck('id')->toArray();
        }

        $shiftDateRange = $this->getShiftDateRange($selectedShift);

        // 批量查询
        $deliveryDataByStore = $this->batchQueryDeliveryData($playerIdsByStore, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);
        $ticketDataByStore = $this->batchQueryTicketData($storeIds, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);
        $redeemDataByStore = $this->batchQueryRedeemData($storeIds, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);
        $lotteryDataByStore = $this->batchQueryLotteryData($playerIdsByStore, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);
        $betDataByStore = $this->batchQueryBetData($storeIds, $selectedShift, $dateType, $createdAtStart, $createdAtEnd, $shiftDateRange);

        // 汇总统计
        $totalStats = [
            'total_income' => 0,
            'total_expense' => 0,
            'total_profit' => 0,
            'total_machine_put' => 0,
            'total_electronic_lottery' => 0,
            'total_slot_lottery' => 0,
            'total_steel_ball_lottery' => 0,
            'total_activity' => 0,
            'total_lottery_ticket_reward' => 0,
            'total_red_packet_reward' => 0,
            'total_spin_reward' => 0,
            'total_agent_profit' => 0,
            'total_channel_profit' => 0,
        ];

        foreach ($storeIds as $storeId) {
            $deliveryData = $deliveryDataByStore[$storeId] ?? null;
            $ticketData = $ticketDataByStore[$storeId] ?? null;
            $redeemData = $redeemDataByStore[$storeId] ?? null;
            $lotteryData = $lotteryDataByStore[$storeId] ?? null;
            $electronicLotteryAmount = floatval($lotteryData->electronic_lottery_amount ?? 0);
            $slotLotteryAmount = floatval($lotteryData->slot_lottery_amount ?? 0);
            $steelBallLotteryAmount = floatval($lotteryData->steel_ball_lottery_amount ?? 0);
            $betData = $betDataByStore[$storeId] ?? null;

            $rechargeAmount = floatval($deliveryData->recharge_amount ?? 0);
            $openScoreAmount = floatval($deliveryData->open_score_amount ?? 0);
            $withdrawAmount = floatval($deliveryData->withdraw_amount ?? 0);
            $machinePutPoint = floatval($deliveryData->machine_put_point ?? 0);
            $activityTotal = floatval($deliveryData->activity_total ?? 0);
            $lotteryTicketRewardAmount = floatval($deliveryData->lottery_ticket_reward_amount ?? 0);
            $redPacketRewardAmount = floatval($deliveryData->red_packet_reward_amount ?? 0);
            $spinRewardAmount = floatval($deliveryData->spin_reward_amount ?? 0);

            $ticketOpenScoreAmount = floatval($ticketData->ticket_open_score_amount ?? 0);
            $storageTicketPurchase = floatval($ticketData->storage_ticket_purchase ?? 0);
            $experienceCouponAmount = floatval($ticketData->experience_coupon_amount ?? 0);
            $welfareCouponAmount = floatval($ticketData->welfare_coupon_amount ?? 0);

            $ticketOpenScoreUsedAmount = floatval($redeemData->ticket_open_score_used_amount ?? 0);
            $redeemAmount = floatval($redeemData->redeem_amount ?? 0);
            $redeemMachineAmount = floatval($redeemData->redeem_machine_amount ?? 0);

            $ticketAmount = bcadd($experienceCouponAmount, $welfareCouponAmount, 2);
            $rechargeAmount = bcsub($rechargeAmount, $ticketAmount, 2);

            $totalIn = bcadd($rechargeAmount, $machinePutPoint, 2);
            $totalIncome = bcadd($openScoreAmount, $ticketOpenScoreAmount, 2);
            $totalExpense = bcadd($withdrawAmount, $redeemAmount, 2);
            $totalProfit = bcsub($totalIncome, $totalExpense, 2);

            $store = AdminUser::find($storeId);
            $agentCommission = floatval($store->agent_commission ?? 0);
            $agentProfit = bcmul($totalProfit, bcdiv($agentCommission, 100, 4), 2);
            $channelCommission = floatval($store->channel_commission ?? 0);
            $channelProfit = bcmul($totalProfit, bcdiv($channelCommission, 100, 4), 2);

            $totalStats['total_income'] = bcadd($totalStats['total_income'], $totalIncome, 2);
            $totalStats['total_expense'] = bcadd($totalStats['total_expense'], $totalExpense, 2);
            $totalStats['total_profit'] = bcadd($totalStats['total_profit'], $totalProfit, 2);
            $totalStats['total_machine_put'] = bcadd($totalStats['total_machine_put'], $machinePutPoint, 2);
            $totalStats['total_electronic_lottery'] = bcadd($totalStats['total_electronic_lottery'], $electronicLotteryAmount, 2);
            $totalStats['total_slot_lottery'] = bcadd($totalStats['total_slot_lottery'], $slotLotteryAmount, 2);
            $totalStats['total_steel_ball_lottery'] = bcadd($totalStats['total_steel_ball_lottery'], $steelBallLotteryAmount, 2);
            $totalStats['total_activity'] = bcadd($totalStats['total_activity'], $activityTotal, 2);
            $totalStats['total_lottery_ticket_reward'] = bcadd($totalStats['total_lottery_ticket_reward'], $lotteryTicketRewardAmount, 2);
            $totalStats['total_red_packet_reward'] = bcadd($totalStats['total_red_packet_reward'], $redPacketRewardAmount, 2);
            $totalStats['total_spin_reward'] = bcadd($totalStats['total_spin_reward'], $spinRewardAmount, 2);
            $totalStats['total_agent_profit'] = bcadd($totalStats['total_agent_profit'], $agentProfit, 2);
            $totalStats['total_channel_profit'] = bcadd($totalStats['total_channel_profit'], $channelProfit, 2);
        }

        $data = [
            ['title' => admin_trans('channel_store_profit.stats.total_income'), 'number' => floatval($totalStats['total_income']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_expense'), 'number' => floatval($totalStats['total_expense']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_profit'), 'number' => floatval($totalStats['total_profit']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_machine_put'), 'number' => floatval($totalStats['total_machine_put']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_electronic_lottery'), 'number' => floatval($totalStats['total_electronic_lottery']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_slot_lottery'), 'number' => floatval($totalStats['total_slot_lottery']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_steel_ball_lottery'), 'number' => floatval($totalStats['total_steel_ball_lottery']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_activity'), 'number' => floatval($totalStats['total_activity']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_lottery_ticket_reward'), 'number' => floatval($totalStats['total_lottery_ticket_reward']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_red_packet_reward'), 'number' => floatval($totalStats['total_red_packet_reward']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_spin_reward'), 'number' => floatval($totalStats['total_spin_reward']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_agent_profit'), 'number' => floatval($totalStats['total_agent_profit']), 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_channel_profit'), 'number' => floatval($totalStats['total_channel_profit']), 'prefix' => '', 'suffix' => ''],
        ];

        return json(['code' => 200, 'data' => $data]);
    }

    /**
     * 获取空统计数据
     * @return array
     */
    private function getEmptyStatsData(): array
    {
        return [
            ['title' => admin_trans('channel_store_profit.stats.total_income'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_expense'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_profit'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_machine_put'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_electronic_lottery'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_slot_lottery'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_steel_ball_lottery'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_activity'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_lottery_ticket_reward'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_red_packet_reward'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_spin_reward'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_agent_profit'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
            ['title' => admin_trans('channel_store_profit.stats.total_channel_profit'), 'number' => 0, 'prefix' => '', 'suffix' => ''],
        ];
    }
}
