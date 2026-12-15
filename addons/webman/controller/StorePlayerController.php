<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\grid\Driver\AlreadyPaginated;
use addons\webman\model\Channel;
use addons\webman\model\LevelList;
use addons\webman\model\Player;
use addons\webman\model\PlayerBetStatistics;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\PlayerExtend;
use addons\webman\model\PlayerIdCardBlacklist;
use addons\webman\model\PlayerLotteryRecord;
use addons\webman\model\PlayerMoneyEditLog;
use addons\webman\model\PlayerPlatformCash;
use addons\webman\model\PlayerRegisterRecord;
use addons\webman\model\PlayerWithdrawRecord;
use addons\webman\model\StoreAgentShiftHandoverRecord;
use addons\webman\model\TicketRecord;
use addons\webman\model\VipLevel;
use addons\webman\service\WalletService;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\detail\Detail;
use ExAdmin\ui\component\form\field\select\SelectOption;
use ExAdmin\ui\component\form\Form;
use ExAdmin\ui\component\form\Watch;
use ExAdmin\ui\component\grid\avatar\Avatar;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\component\layout\layout\Layout;
use ExAdmin\ui\component\layout\Row;
use ExAdmin\ui\response\Msg;
use ExAdmin\ui\support\Request;
use Illuminate\Support\Str;
use support\Db;

/**
 * 店机后台 - 设备列表
 * @group store
 */
class StorePlayerController
{
    /**
     * 设备列表
     * @auth true
     * @group store
     */
    public function index(): Grid
    {
        $admin = Admin::user();
        $storeAdminId = $admin->id;
        $departmentId = $admin->department_id;

        // 预加载渠道的 VIP 等级列表
        $channelVipLevels = VipLevel::query()
            ->where('department_id', $departmentId)
            ->where('status', VipLevel::STATUS_ENABLED)
            ->orderBy('sort', 'asc')
            ->get(['id', 'name', 'sort', 'upgrade_bet_amount'])
            ->keyBy('sort');

        // 调试信息（显示查询条件）
        if (request()->input('debug') == 1) {
            $count = Player::query()
                ->where('department_id', $departmentId)
                ->where('store_admin_id', $storeAdminId)
                ->where('is_promoter', 0)
                ->count();

            \support\Log::info(admin_trans('player.device_list_query_log'), [
                'admin_id' => $admin->id,
                'department_id' => $departmentId,
                'store_admin_id' => $storeAdminId,
                'player_count' => $count
            ]);
        }

        // 获取筛选条件
        $requestFilter = Request::input('ex_admin_filter', []);

        // 查询最后一次交班记录时间
        $lastShiftRecord = StoreAgentShiftHandoverRecord::query()
            ->where('bind_admin_user_id', $storeAdminId)
            ->orderBy('id', 'desc')
            ->first();
        $lastShiftTime = $lastShiftRecord ? $lastShiftRecord->end_time : null;

        // 查询条件：店家管理的玩家（设备）
        // 关闭数据权限，因为我们手动控制了权限（department_id + store_admin_id）
        $query = Player::query()
            ->leftJoin('player_extend', 'player.id', '=', 'player_extend.player_id')
            ->where('player.department_id', $departmentId)
            ->where('player.store_admin_id', $storeAdminId)
            ->where('player.is_promoter', 0);

        // 应用筛选条件
        if (!empty($requestFilter)) {
            if (isset($requestFilter['player_id']) && $requestFilter['player_id'] !== '') {
                $query->where('player.id', intval($requestFilter['player_id']));
            }
            // VIP等级筛选
            if (isset($requestFilter['vip_level_id']) && $requestFilter['vip_level_id'] !== '') {
                $query->where('player.vip_level_id', intval($requestFilter['vip_level_id']));
            }
            if (isset($requestFilter['status']) && $requestFilter['status'] !== '') {
                $query->where('player.status', intval($requestFilter['status']));
            }
            // 爆机状态筛选
            if (isset($requestFilter['is_crashed']) && $requestFilter['is_crashed'] !== '') {
                $crashedPlayerIds = PlayerPlatformCash::query()
                    ->where('platform_id', PlayerPlatformCash::PLATFORM_SELF)
                    ->where('is_crashed', intval($requestFilter['is_crashed']))
                    ->pluck('player_id')
                    ->toArray();
                if (!empty($crashedPlayerIds)) {
                    $query->whereIn('player.id', $crashedPlayerIds);
                } else {
                    // 无匹配结果，返回空
                    $query->whereRaw('1 = 0');
                }
            }
            if (!empty($requestFilter['phone'])) {
                $query->where('player.phone', 'like', '%' . addcslashes($requestFilter['phone'], '%_') . '%');
            }
            if (!empty($requestFilter['name'])) {
                $query->where('player.name', 'like', '%' . addcslashes($requestFilter['name'], '%_') . '%');
            }
            // 玩家名稱搜尋同時比對暱稱與真實姓名
            if (!empty($requestFilter['search_name'])) {
                $nameKeyword = '%' . addcslashes($requestFilter['search_name'], '%_') . '%';
                $query->where(function ($sub) use ($nameKeyword) {
                    $sub->where('player.name', 'like', $nameKeyword)
                        ->orWhere('player.real_name', 'like', $nameKeyword);
                });
            }
            if (!empty($requestFilter['created_at_start'])) {
                $query->where('player.created_at', '>=', $requestFilter['created_at_start']);
            }
            if (!empty($requestFilter['created_at_end'])) {
                $query->where('player.created_at', '<=', $requestFilter['created_at_end']);
            }
            if (isset($requestFilter['birthday_month']) && $requestFilter['birthday_month'] !== '') {
                $query->whereRaw('MONTH(player_extend.birthday) = ?', [intval($requestFilter['birthday_month'])]);
            }
        }

        $query = $query->select([
            'player.*',
            'player_extend.recharge_amount',
            'player_extend.withdraw_amount',
            'player_extend.machine_put_point',
            'player_extend.pending_cashback_amount',
            'player_extend.total_cashback_amount',
            'player_extend.pending_children_cashback_amount',
            'player_extend.total_children_cashback_amount',
            'player_extend.birthday',
            'recommend_promoter.uuid as recommend_promoter_uuid',
            'recommend_promoter.phone as recommend_promoter_phone',
            'recommend_promoter.name as recommend_promoter_name',
            // VIP等级字段
            'vip_level.name as vip_level_name',
            'vip_level.sort as vip_level_sort',
            'vip_level.upgrade_bet_amount as current_upgrade_bet_amount',
            'vip_retain_period.period_bet_amount as period_bet_amount',
            // 彩金累计（子查询，用于排序）
            Db::raw('(SELECT COALESCE(SUM(amount), 0) FROM player_lottery_record WHERE player_lottery_record.player_id = player.id AND player_lottery_record.status = 1) as lottery_amount'),
            // 摸奖券累计（子查询，用于排序）
            Db::raw('(SELECT COALESCE(SUM(amount), 0) FROM player_delivery_record WHERE player_delivery_record.player_id = player.id AND player_delivery_record.type = ' . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD . ') as lottery_ticket_reward_amount'),
            // 小计 = 开分 - 洗分（用于排序）
            Db::raw('(COALESCE(player_extend.recharge_amount, 0) - COALESCE(player_extend.withdraw_amount, 0)) as subtotal'),
        ])
            ->leftjoin('player as recommend_promoter', 'recommend_promoter.id', '=', 'player.recommend_id')
            // VIP等级关联
            ->leftjoin('vip_level', 'player.vip_level_id', '=', 'vip_level.id')
            // LEFT JOIN 保级周期（获取当前周期内打码量）
            ->leftJoin('player_vip_period as vip_retain_period', function ($join) {
                $join->on('player.id', '=', 'vip_retain_period.player_id')
                    ->on('player.vip_level_id', '=', 'vip_retain_period.vip_level_id')
                    ->where('vip_retain_period.period_type', '=', 'retain')
                    ->where('vip_retain_period.status', '=', 1);
            });

        // 处理特殊排序字段映射
        $exAdminSortField = Request::input('ex_admin_sort_field', '');
        $exAdminSortBy = Request::input('ex_admin_sort_by', '');
        $sortFieldMapping = [
            'vip_level_name' => 'vip_level_sort',
        ];

        // 打码量排序：聚合 join 仅在按打码列排序时挂载（count 之后挂，保持 count 轻量），
        // 口径与页内批量统计一致（dataAuth 全局作用域自动生效）
        $sortNeedsElectronicBet = ($exAdminSortField === 'electronic_bet_amount' && $exAdminSortBy !== '');
        $sortNeedsMachineBet = ($exAdminSortField === 'machine_bet_amount' && $exAdminSortBy !== '');
        $sortNeedsTotalBet = ($exAdminSortField === 'total_bet_amount' && $exAdminSortBy !== '');

        // SQL 层分页：count 去掉 select（相关子查询不参与 count），distinct 防止 vip_retain_period 一对多放大
        $playerCount = (clone $query)->toBase()->distinct()->count('player.id');

        // 本店玩家集合（聚合 join 限定范围内 GROUP BY，避免全站聚合）
        $storePlayerIds = Player::query()
            ->select('id')
            ->where('department_id', $departmentId)
            ->where('store_admin_id', $storeAdminId)
            ->where('is_promoter', 0);

        if ($sortNeedsElectronicBet || $sortNeedsTotalBet) {
            $eleSub = \addons\webman\model\PlayGameRecord::query()
                ->selectRaw('player_id, COALESCE(SUM(bet), 0) as electronic_bet_amount')
                // 电子打码量：过滤结算状态为已取消的订单
                ->where('settlement_status', '!=', \addons\webman\model\PlayGameRecord::SETTLEMENT_STATUS_CANCELLED)
                ->whereIn('player_id', $storePlayerIds)
                ->groupBy('player_id');
            if (!empty($requestFilter['stats_start_time'])) {
                $eleSub->where('created_at', '>=', $requestFilter['stats_start_time']);
            }
            if (!empty($requestFilter['stats_end_time'])) {
                $eleSub->where('created_at', '<=', $requestFilter['stats_end_time']);
            }
            $query->leftJoinSub($eleSub, 'electronic_bet_stats', function ($join) {
                $join->on('player.id', '=', 'electronic_bet_stats.player_id');
            });
            $sortFieldMapping['electronic_bet_amount'] = 'electronic_bet_stats.electronic_bet_amount';
        }
        if ($sortNeedsMachineBet || $sortNeedsTotalBet) {
            $machineSub = \addons\webman\model\PlayerGameLog::query()
                ->selectRaw('player_id, COALESCE(SUM(chip_amount), 0) as machine_bet_amount')
                ->whereIn('player_id', $storePlayerIds)
                ->groupBy('player_id');
            if (!empty($requestFilter['stats_start_time'])) {
                $machineSub->where('created_at', '>=', $requestFilter['stats_start_time']);
            }
            if (!empty($requestFilter['stats_end_time'])) {
                $machineSub->where('created_at', '<=', $requestFilter['stats_end_time']);
            }
            $query->leftJoinSub($machineSub, 'machine_bet_stats', function ($join) {
                $join->on('player.id', '=', 'machine_bet_stats.player_id');
            });
            $sortFieldMapping['machine_bet_amount'] = 'machine_bet_stats.machine_bet_amount';
        }
        if ($sortNeedsTotalBet) {
            // 总打码 = 电子 + 机台（与列表展示口径一致）
            $sortFieldMapping['total_bet_amount'] = Db::raw('(COALESCE(electronic_bet_stats.electronic_bet_amount, 0) + COALESCE(machine_bet_stats.machine_bet_amount, 0))');
        }

        $actualSortField = $sortFieldMapping[$exAdminSortField] ?? $exAdminSortField;

        $page = max(1, (int)Request::input('ex_admin_page', 1));
        $size = max(1, (int)Request::input('ex_admin_size', 20));

        // 只取当前页，后面的余额/班次批量查询也只作用于这一页
        $list = $query->when(!empty($exAdminSortField) && !empty($exAdminSortBy),
                function ($query) use ($actualSortField, $exAdminSortBy) {
                    $query->orderBy($actualSortField, $exAdminSortBy);
                }, function ($query) {
                    $query->orderBy('player.id', 'desc');
                })
            ->forPage($page, $size)
            ->get()
            ->toArray();

        // 🚀 批量从 Redis 获取余额和爆机状态（优化性能）
        if (!empty($list)) {
            $playerIds = array_column($list, 'id');
            $balances = WalletService::getBatchBalance($playerIds, PlayerPlatformCash::PLATFORM_SELF);
            $crashStatuses = WalletService::getBatchCrashStatus($playerIds, PlayerPlatformCash::PLATFORM_SELF);

            // 将 Redis 缓存数据合并到列表中，并修正精度
            foreach ($list as &$item) {
                $item['wallet_money'] = number_format($balances[$item['id']] ?? 0.0, 2, '.', '');
                $item['is_crashed'] = $crashStatuses[$item['id']] ?? 0;
            }
            unset($item);
        }

        // ✅ 性能优化：批量查询替代循环查询（解决N+1问题）
        if (!empty($list)) {
            $playerIds = array_column($list, 'id');
            $hasStatsTimeFilter = !empty($requestFilter['stats_start_time']) || !empty($requestFilter['stats_end_time']);

            // === 批量查询累计数据 ===
            if ($hasStatsTimeFilter) {
                // 批量查询筛选时间段内的财务记录
                // offDataAuth: 已通过 player_id 过滤，无需数据权限重复过滤
                $deliveryStatsQuery = PlayerDeliveryRecord::offDataAuth()
                    ->whereIn('player_id', $playerIds);

                if (!empty($requestFilter['stats_start_time'])) {
                    $deliveryStatsQuery->where('created_at', '>=', $requestFilter['stats_start_time']);
                }
                if (!empty($requestFilter['stats_end_time'])) {
                    $deliveryStatsQuery->where('created_at', '<=', $requestFilter['stats_end_time']);
                }

                $deliveryStatsByPlayer = $deliveryStatsQuery->selectRaw("
                    player_id,
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_MACHINE . " THEN `amount` ELSE 0 END) AS machine_put_point,
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_RECHARGE . " THEN `amount` ELSE 0 END) AS recharge_amount,
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " AND `withdraw_status` = " . PlayerWithdrawRecord::STATUS_SUCCESS . " THEN `amount` ELSE 0 END) AS withdraw_amount,
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD . " THEN `amount` ELSE 0 END) AS lottery_ticket_reward_amount,
                    SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD . " THEN `amount` ELSE 0 END) AS red_packet_reward_amount
                ")->groupBy('player_id')->get()->mapWithKeys(function ($item) {
                    return [$item->player_id => $item];
                })->toArray();

                // 批量查询筛选时间段内的彩金
                $lotteryQuery = PlayerLotteryRecord::query()
                    ->whereIn('player_id', $playerIds)
                    ->where('status', PlayerLotteryRecord::STATUS_COMPLETE);

                if (!empty($requestFilter['stats_start_time'])) {
                    $lotteryQuery->where('created_at', '>=', $requestFilter['stats_start_time']);
                }
                if (!empty($requestFilter['stats_end_time'])) {
                    $lotteryQuery->where('created_at', '<=', $requestFilter['stats_end_time']);
                }

                $lotteryByPlayer = $lotteryQuery->selectRaw('player_id, SUM(amount) as total_amount')
                    ->groupBy('player_id')->pluck('total_amount', 'player_id')->toArray();
            } else {
                // 没有时间筛选时，彩金和摸奖券已在 SQL 子查询中获取，无需重复查询
                $lotteryByPlayer = [];
                $lotteryTicketRewardByPlayer = [];
                $deliveryStatsByPlayer = [];
            }

            // === 批量查询当前未交班数据 ===
            // 批量查询当前班次财务数据
            // offDataAuth: 已通过 player_id 过滤，无需数据权限重复过滤
            $currentShiftDeliveryQuery = PlayerDeliveryRecord::offDataAuth()
                ->whereIn('player_id', $playerIds);

            if ($lastShiftTime) {
                $currentShiftDeliveryQuery->where('created_at', '>', $lastShiftTime);
            }

            $currentShiftDeliveryByPlayer = $currentShiftDeliveryQuery->selectRaw("
                player_id,
                SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_MACHINE . " THEN `amount` ELSE 0 END) AS current_machine_put_point,
                SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_RECHARGE . " THEN `amount` ELSE 0 END) AS current_total_income,
                SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " AND `withdraw_status` = " . PlayerWithdrawRecord::STATUS_SUCCESS . " THEN `amount` ELSE 0 END) AS current_total_outcome
            ")->groupBy('player_id')->get()->mapWithKeys(function ($item) {
                return [$item->player_id => $item];
            })->toArray();

            // 批量查询当前班次彩金
            $currentShiftLotteryQuery = PlayerLotteryRecord::query()
                ->whereIn('player_id', $playerIds)
                ->where('status', PlayerLotteryRecord::STATUS_COMPLETE);

            if ($lastShiftTime) {
                $currentShiftLotteryQuery->where('created_at', '>', $lastShiftTime);
            }

            $currentShiftLotteryByPlayer = $currentShiftLotteryQuery->selectRaw('player_id, SUM(amount) as total_amount')
                ->groupBy('player_id')->pluck('total_amount', 'player_id')->toArray();

            // 批量查询当前班次电子游戏打码量
            $currentElectronicGameBetQuery = \addons\webman\model\PlayGameRecord::query()
                ->whereIn('player_id', $playerIds)
                ->when($lastShiftTime, function ($query) use ($lastShiftTime) {
                    $query->where('created_at', '>', $lastShiftTime);
                });

            $currentElectronicGameBetByPlayer = $currentElectronicGameBetQuery->selectRaw('player_id, SUM(bet) as total_bet')
                ->groupBy('player_id')->pluck('total_bet', 'player_id')->toArray();

            // 批量查询当前班次机器打码量
            $currentMachineBetQuery = \addons\webman\model\PlayerGameLog::query()
                ->whereIn('player_id', $playerIds)
                ->when($lastShiftTime, function ($query) use ($lastShiftTime) {
                    $query->where('created_at', '>', $lastShiftTime);
                });

            $currentMachineBetByPlayer = $currentMachineBetQuery->selectRaw('player_id, SUM(chip_amount) as total_chip')
                ->groupBy('player_id')->pluck('total_chip', 'player_id')->toArray();

            // 批量查询当前班次摸奖券
            $currentLotteryTicketRewardQuery = PlayerDeliveryRecord::offDataAuth()
                ->whereIn('player_id', $playerIds)
                ->where('type', PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD)
                ->when($lastShiftTime, function ($query) use ($lastShiftTime) {
                    $query->where('created_at', '>', $lastShiftTime);
                });

            $currentLotteryTicketRewardByPlayer = $currentLotteryTicketRewardQuery->selectRaw('player_id, SUM(amount) as total_amount')
                ->groupBy('player_id')->pluck('total_amount', 'player_id')->toArray();

            // 批量查询当前班次红包墙奖励
            $currentRedPacketRewardQuery = PlayerDeliveryRecord::offDataAuth()
                ->whereIn('player_id', $playerIds)
                ->where('type', PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD)
                ->when($lastShiftTime, function ($query) use ($lastShiftTime) {
                    $query->where('created_at', '>', $lastShiftTime);
                });

            $currentRedPacketRewardByPlayer = $currentRedPacketRewardQuery->selectRaw('player_id, SUM(amount) as total_amount')
                ->groupBy('player_id')->pluck('total_amount', 'player_id')->toArray();

            // 批量查询电子打码量（过滤结算状态为已取消的订单；支持统计时间筛选）
            $electronicBetQuery = \addons\webman\model\PlayGameRecord::query()
                ->whereIn('player_id', $playerIds)
                ->where('settlement_status', '!=', \addons\webman\model\PlayGameRecord::SETTLEMENT_STATUS_CANCELLED);
            if (!empty($requestFilter['stats_start_time'])) {
                $electronicBetQuery->where('created_at', '>=', $requestFilter['stats_start_time']);
            }
            if (!empty($requestFilter['stats_end_time'])) {
                $electronicBetQuery->where('created_at', '<=', $requestFilter['stats_end_time']);
            }
            $electronicBetByPlayer = $electronicBetQuery->selectRaw('player_id, SUM(bet) as total_bet')
                ->groupBy('player_id')->pluck('total_bet', 'player_id')->toArray();

            // 批量查询机台打码量（支持统计时间筛选）
            $machineBetQuery = \addons\webman\model\PlayerGameLog::query()
                ->whereIn('player_id', $playerIds);
            if (!empty($requestFilter['stats_start_time'])) {
                $machineBetQuery->where('created_at', '>=', $requestFilter['stats_start_time']);
            }
            if (!empty($requestFilter['stats_end_time'])) {
                $machineBetQuery->where('created_at', '<=', $requestFilter['stats_end_time']);
            }
            $machineBetByPlayer = $machineBetQuery->selectRaw('player_id, SUM(chip_amount) as total_chip')
                ->groupBy('player_id')->pluck('total_chip', 'player_id')->toArray();

            // 体验券：已领取/已使用（仅当前页批量补齐）
            $experienceByPlayer = TicketRecord::experienceStatsByPlayer($playerIds);
            $experienceTotalLimit = (int)(config('voucher.experience.total_limit') ?? 5);

            // === 合并数据到列表 ===
            foreach ($list as &$item) {
                $playerId = $item['id'];

                // 累计数据
                if ($hasStatsTimeFilter) {
                    // 有时间筛选：从账变记录统计
                    $stats = $deliveryStatsByPlayer[$playerId] ?? null;
                    $item['machine_put_point'] = floatval($stats['machine_put_point'] ?? 0);
                    $item['recharge_amount'] = floatval($stats['recharge_amount'] ?? 0);
                    $item['withdraw_amount'] = floatval($stats['withdraw_amount'] ?? 0);
                    $item['lottery_ticket_reward_amount'] = floatval($stats['lottery_ticket_reward_amount'] ?? 0);
                    $item['red_packet_reward_amount'] = floatval($stats['red_packet_reward_amount'] ?? 0);
                    $item['lottery_amount'] = floatval($lotteryByPlayer[$playerId] ?? 0);
                } else {
                    // 无时间筛选：使用 SQL 子查询结果（已在 select 中获取）
                    // lottery_amount 和 lottery_ticket_reward_amount 已从 SQL 子查询获取
                }

                // 计算累计小计
                $rechargeAmount = floatval($item['recharge_amount'] ?? 0);
                $machinePutPoint = floatval($item['machine_put_point'] ?? 0);
                $withdrawAmount = floatval($item['withdraw_amount'] ?? 0);
                $lotteryAmount = floatval($item['lottery_amount'] ?? 0);

                $incomeTotal = bcadd($rechargeAmount, $machinePutPoint, 2);

                if ($hasStatsTimeFilter) {
                    // 有时间筛选：从账变记录统计，TYPE_RECHARGE和TYPE_MACHINE是分开的
                    // 小计 = (开分 + 投钞) - 洗分
                    $item['subtotal'] = bcsub($incomeTotal, $withdrawAmount, 2);
                    $item['pure_recharge_amount'] = $rechargeAmount;
                } else {
                    // 无时间筛选：使用player_extend累计数据，recharge_amount已包含投钞
                    // 小计 = 开分 - 洗分
                    $item['subtotal'] = bcsub($rechargeAmount, $withdrawAmount, 2);
                    $item['pure_recharge_amount'] = bcsub($rechargeAmount, $machinePutPoint, 2);
                }

                // 当前未交班数据
                $currentStats = $currentShiftDeliveryByPlayer[$playerId] ?? null;
                $item['current_machine_put_point'] = floatval($currentStats['current_machine_put_point'] ?? 0);
                $item['current_total_income'] = floatval($currentStats['current_total_income'] ?? 0);
                $item['current_total_outcome'] = floatval($currentStats['current_total_outcome'] ?? 0);
                $item['current_lottery_amount'] = floatval($currentShiftLotteryByPlayer[$playerId] ?? 0);
                $item['current_lottery_ticket_reward'] = floatval($currentLotteryTicketRewardByPlayer[$playerId] ?? 0);
                $item['current_red_packet_reward'] = floatval($currentRedPacketRewardByPlayer[$playerId] ?? 0);
                $item['current_electronic_game_bet'] = floatval($currentElectronicGameBetByPlayer[$playerId] ?? 0);
                $item['current_machine_bet'] = floatval($currentMachineBetByPlayer[$playerId] ?? 0);

                // 打码量：电子（过滤已取消）/ 机台 / 总（电子 + 机台）
                $item['electronic_bet_amount'] = floatval($electronicBetByPlayer[$playerId] ?? 0);
                $item['machine_bet_amount'] = floatval($machineBetByPlayer[$playerId] ?? 0);
                $item['total_bet_amount'] = $item['electronic_bet_amount'] + $item['machine_bet_amount'];

                // 计算当前未交班总利润 = (开分 + 投钞) - 洗分
                // 注意：current_total_outcome 只包含洗分(TYPE_WITHDRAWAL)，不包含彩金
                // 彩金、摸奖券奖励只用于展示，不参与利润计算（已经发放给客户，客户洗分会洗掉）
                $item['current_total_profit'] = bcsub(
                    bcadd($item['current_total_income'], $item['current_machine_put_point'], 2),
                    $item['current_total_outcome'],
                    2
                );

                // 体验券：已领取 / 已使用 / 剩余可领取（= 总可领取 − 已领取，领完封顶为 0）
                $experienceStats = $experienceByPlayer[$item['id']] ?? ['claimed' => 0, 'used' => 0];
                $item['experience_claimed_count'] = $experienceStats['claimed'];
                $item['experience_used_count'] = $experienceStats['used'];
                $item['experience_remain_count'] = max(0, $experienceTotalLimit - $experienceStats['claimed']);
            }
            unset($item);
        }

        // 筛选下拉需要全部玩家（与分页无关），只取轻量字段
        $playerOptions = Player::query()
            ->where('department_id', $departmentId)
            ->where('store_admin_id', $storeAdminId)
            ->where('is_promoter', 0)
            ->get(['id', 'name', 'uuid'])
            ->mapWithKeys(function ($item) {
                $label = $item->name ? "{$item->name} (ID: {$item->id})" : "ID: {$item->id}";
                if (!empty($item->uuid)) {
                    $label .= " - {$item->uuid}";
                }
                return [$item->id => $label];
            })
            ->toArray();

        return Grid::create(new AlreadyPaginated($list, $playerCount), function (Grid $grid) use ($storeAdminId, $departmentId, $admin, $playerCount, $list, $playerOptions, $requestFilter, $channelVipLevels) {
            $grid->title(admin_trans('player.title'));
            $grid->autoHeight();
            $grid->bordered(true);

            // 设置分页
            $grid->pagination()->pageSize(20);
            $grid->pagination()->showSizeChanger(true);
            $grid->pagination()->pageSizeOptions(['20', '50', '100', '200']);

            // 添加统计信息面板
            $layout = Layout::create();
            $layout->row(function (Row $row) use ($requestFilter) {
                $row->gutter([10, 0]);
                $row->column(admin_view(plugin()->webman->getPath() . '/views/total_info.vue')->attrs([
                    'ex_admin_filter' => $requestFilter,
                    'type' => 'StorePlayer',
                ]));
            })->style(['background' => '#fff']);

            $grid->header($layout);

            // 添加玩家按钮
            $grid->tools([
                Button::create(admin_trans('player.add_player'))
                    ->type('primary')
                    ->modal($this->form())
                    ->width('60%')
            ]);

            $grid->column('id', admin_trans('player.fields.id'))->display(function ($value) {
                return Html::create($value)->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500',
                    'color' => '#606266'
                ]);
            })->width(70)->sortable()->align('center')->fixed(true);

            $grid->column('name', admin_trans('player.fields.device_name'))->display(function ($val, $data) {
                $avatar = !empty($data['avatar'])
                    ? Avatar::create()->src(is_numeric($data['avatar']) ? config('def_avatar.' . $data['avatar']) : $data['avatar'])->size(32)
                    : Avatar::create()->content(mb_substr($val ?: 'U', 0, 1))->size(32);
                return Html::create()->content([
                    $avatar,
                    Html::div()->content($val ?: admin_trans('player.unnamed'))->style([
                        'marginLeft' => '8px',
                        'fontSize' => '13px',
                        'fontWeight' => '500',
                        'color' => '#303133',
                        'whiteSpace' => 'nowrap',
                        'overflow' => 'hidden',
                        'textOverflow' => 'ellipsis'
                    ])
                ])->style([
                    'display' => 'flex',
                    'alignItems' => 'center'
                ]);
            })->width(150)->fixed(true);

            $grid->column('real_name', admin_trans('player.fields.real_name'))->display(function ($value) {
                return Html::create($value ?: '-')->style([
                    'fontSize' => '13px'
                ]);
            })->width(110)->align('center');

            $grid->column('phone', admin_trans('player.fields.phone'))->display(function ($value) {
                return Html::create($value ?: '-')->style([
                    'fontSize' => '13px'
                ]);
            })->width(110)->align('center');

            $grid->column('birthday', admin_trans('player_extend.fields.birthday'))->display(function ($value) {
                return $value ? date('m-d', strtotime($value)) : '-';
            })->width(80)->align('center');

            $grid->column('recommend_promoter_uuid', admin_trans('player.fields.recommend_promoter_name'))
                ->display(function ($value, $data) {
                    if (empty($data['recommend_id'])) {
                        if ($data['created_at'] < Player::PARENT_ONLINE_TIME) {
                            return '-';
                        }

                        return Button::create(admin_trans('player.bind_promoter'))->type('dashed')->size('small')
                            ->modal([$this, 'bindPromoter'], ['id' => $data['id']])->width('20%');
                    } else {
                        return Html::create(Str::of($value)->limit(20, ' (...)'))
                            ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
                            ->modal([$this, 'playerInfo'], ['player_id' => $data['recommend_id']])
                            ->width('60%')->title(admin_trans('player.fields.phone') . ':' . $data['recommend_promoter_phone']);
                    }
                })->align('center')->ellipsis(true);

            $grid->column('player_source', admin_trans('player.fields.player_source'))->display(function ($value) {
                return match ($value) {
                    Player::PLAYER_SOURCE_ONLINE => Tag::create(admin_trans('player.fields.player_source_online'))->color('blue'),
                    Player::PLAYER_SOURCE_OFFLINE => Tag::create(admin_trans('player.fields.player_source_offline'))->color('orange'),
                    default => Tag::create('-')->color('default'),
                };
            })->width(90)->align('center');

            // VIP等级列
            $grid->column('vip_level_name', admin_trans('player.fields.vip_level'))
                ->display(function ($value, $data) use ($channelVipLevels) {
                    $levelName = $value;
                    if (empty($levelName)) {
                        $minLevel = $channelVipLevels->first();
                        $levelName = $minLevel ? $minLevel->name : '-';
                    }
                    if ($levelName === '-') {
                        return '-';
                    }

                    $currentSort = $data['vip_level_sort'] ?? 0;
                    if ($currentSort == 0) {
                        $minLevel = $channelVipLevels->first();
                        $currentSort = $minLevel ? $minLevel->sort : 0;
                    }
                    $nextLevel = $channelVipLevels->where('sort', '>', $currentSort)->first();

                    // 计算打码进度（使用当前周期内打码量，非累计总打码量）
                    $periodBetAmount = floatval($data['period_bet_amount'] ?? 0);
                    $currentUpgradeBet = floatval($data['current_upgrade_bet_amount'] ?? 0);

                    $progress = 0;
                    $progressText = '';
                    if ($currentUpgradeBet > 0) {
                        // 进度 = 周期内打码量 / 当前等级升级要求 * 100
                        $progress = min(100, max(0, ($periodBetAmount / $currentUpgradeBet) * 100));
                        $progressText = number_format($periodBetAmount, 0) . ' / ' . number_format($currentUpgradeBet, 0);
                    } elseif (!$nextLevel) {
                        // 已是最高等级
                        $progress = 100;
                        $progressText = admin_trans('player.fields.vip_max_level');
                    } else {
                        $progressText = number_format($periodBetAmount, 0);
                    }

                    $content = [
                        Tag::create($levelName)->color('purple'),
                        Html::div()->content([
                            Html::create($progressText)->style(['font-size' => '12px', 'color' => '#666']),
                        ]),
                    ];

                    if ($currentUpgradeBet > 0) {
                        $content[] = \ExAdmin\ui\component\feedback\Progress::create()
                            ->percent(round($progress, 1))
                            ->showInfo(false)
                            ->size('small')
                            ->style(['margin-top' => '4px', 'width' => '100px']);
                    }

                    return Html::create()->content($content)->style(['display' => 'flex', 'flex-direction' => 'column', 'align-items' => 'center']);
                })
                ->sortable()->width(180)->align('center');

            $grid->column('wallet_money', admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))->display(function ($value) {
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->width(110)->align('center');

            $grid->column('is_crashed', admin_trans('player.is_crashed'))->display(function ($val, $data) {
                if ($val == 1) {
                    return Tag::create(admin_trans('player.crashed'))->color('red');
                } else {
                    return Tag::create(admin_trans('player.normal'))->color('green');
                }
            })->width(90)->align('center');

            // 体验券：已领取 / 已使用 / 剩余可领取（标签卡片；导出时输出纯文本）
            $grid->column('experience_claimed_count', admin_trans('player.fields.experience_ticket'))->display(function ($val, $data) {
                return Html::create()->content([
                    Tag::create(admin_trans('player.fields.experience_ticket_claimed') . ' ' . (int)($data['experience_claimed_count'] ?? 0))->color('green'),
                    Tag::create(admin_trans('player.fields.experience_ticket_used') . ' ' . (int)($data['experience_used_count'] ?? 0))->color('orange'),
                    Tag::create(admin_trans('player.fields.experience_ticket_remain') . ' ' . (int)($data['experience_remain_count'] ?? 0))->color('blue'),
                ])->style(['display' => 'inline-flex', 'gap' => '4px']);
            })->export(function ($val, $data) {
                return admin_trans('player.fields.experience_ticket_claimed') . ' ' . (int)($data['experience_claimed_count'] ?? 0)
                    . ' / ' . admin_trans('player.fields.experience_ticket_used') . ' ' . (int)($data['experience_used_count'] ?? 0)
                    . ' / ' . admin_trans('player.fields.experience_ticket_remain') . ' ' . (int)($data['experience_remain_count'] ?? 0);
            })->align('center')->width(230);

            $grid->column('recharge_amount', admin_trans('player.total_recharge_amount'))->display(function ($value, $data) {
                // 累计开分需要扣除投钞金额（因为开分字段已包含投钞）
                $pureRecharge = $data['pure_recharge_amount'] ?? 0;
                return Html::create(number_format(floatval($pureRecharge), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->sortable()->width(110)->align('center');

            $grid->column('machine_put_point', admin_trans('player.total_machine_put_point'))->display(function ($value) {
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->sortable()->width(110)->align('center');

            $grid->column('withdraw_amount', admin_trans('player.total_withdraw_amount'))->display(function ($value) {
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->sortable()->width(110)->align('center');

            // 打码量：电子（过滤已取消）/ 机台 / 总
            $grid->column('electronic_bet_amount', admin_trans('player.electronic_bet_amount'))->display(function ($value) {
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->sortable()->width(110)->align('center');
            $grid->column('machine_bet_amount', admin_trans('player.machine_bet_amount'))->display(function ($value) {
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->sortable()->width(110)->align('center');
            $grid->column('total_bet_amount', admin_trans('player.total_bet_amount'))->display(function ($value) {
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->sortable()->width(110)->align('center');


            $grid->column('lottery_amount', admin_trans('player.total_lottery_amount'))->display(function ($value) {
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500'
                ]);
            })->sortable()->width(110)->align('center');

            $grid->column('pending_cashback_amount',
                admin_trans('player_extend.fields.pending_cashback_amount'))->display(function ($val) {
                return Html::create(number_format(floatval($val ?? 0), 4))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500',
                    'color' => '#fa8c16'
                ]);
            })->sortable()->width(110)->align('center');

            $grid->column('total_cashback_amount',
                admin_trans('player_extend.fields.total_cashback_amount'))->display(function ($val) {
                return Html::create(number_format(floatval($val ?? 0), 4))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500',
                    'color' => 'green'
                ]);
            })->sortable()->width(110)->align('center');

            $grid->column('pending_children_cashback_amount', admin_trans('player_extend.fields.pending_children_cashback_amount'))
                ->display(function ($value) {
                    return $value > 0 ? Html::create()->content([number_format((float)$value, 5)])->style(['color' => '#fa8c16']) : '0.0000';
                })->sortable()->align('center');
            $grid->column('total_children_cashback_amount', admin_trans('player_extend.fields.total_children_cashback_amount'))
                ->display(function ($value) {
                    return $value > 0 ? Html::create()->content([number_format((float)$value, 5)])->style(['color' => 'green']) : '0.0000';
                })->sortable()->align('center');

            $grid->column('lottery_ticket_reward_amount', admin_trans('player.total_lottery_ticket_reward_amount'))->display(function ($value) {
                return Html::create(number_format(floatval($value ?? 0), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => '500',
                    'color' => '#E6A23C'
                ]);
            })->sortable()->width(110)->align('center');

            $grid->column('subtotal', admin_trans('player.subtotal'))->display(function ($value) {
                $color = $value >= 0 ? '#3f8600' : '#cf1322';
                return Html::create(number_format(floatval($value), 2))->style([
                    'fontSize' => '13px',
                    'fontWeight' => 'bold',
                    'color' => $color
                ]);
            })->sortable()->width(110)->align('center');

            // === 当前未交班数据列（合并显示） ===
            $grid->column('current_shift_stats', admin_trans('player.current_shift_stats'))->display(function ($value, $data) {
                $profitColor = $data['current_total_profit'] >= 0 ? '#3f8600' : '#cf1322';

                return Html::div()->content([
                    // 投钞点数
                    Html::div()->content([
                        Html::create(admin_trans('shift_handover.machine_put_point') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_machine_put_point']), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#303133'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 总收入
                    Html::div()->content([
                        Html::create(admin_trans('shift_handover.total_in') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_total_income']), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#67C23A'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 总支出
                    Html::div()->content([
                        Html::create(admin_trans('shift_handover.total_out') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_total_outcome']), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#F56C6C'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 彩金
                    Html::div()->content([
                        Html::create(admin_trans('shift_handover.lottery_amount') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_lottery_amount']), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#E6A23C'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 摸奖券
                    Html::div()->content([
                        Html::create(admin_trans('shift_handover.lottery_ticket_reward_amount_short') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_lottery_ticket_reward'] ?? 0), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#E6A23C'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 红包墙奖励
                    Html::div()->content([
                        Html::create(admin_trans('shift_handover.auto.red_packet_reward_amount') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_red_packet_reward'] ?? 0), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#E6A23C'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 电子游戏打码量
                    Html::div()->content([
                        Html::create(admin_trans('data_center.electronic_game_bet_amount') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_electronic_game_bet'] ?? 0), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#E6A23C'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 机器打码量
                    Html::div()->content([
                        Html::create(admin_trans('data_center.machine_bet_amount') . ': ')->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_machine_bet'] ?? 0), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => '#F56C6C'
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center']),

                    // 总利润
                    Html::div()->content([
                        Html::create(admin_trans('shift_handover.label.total_profit'))->style([
                            'fontSize' => '11px',
                            'color' => '#666',
                            'display' => 'inline-block',
                            'width' => '60px',
                            'textAlign' => 'left'
                        ]),
                        Html::create(number_format(floatval($data['current_total_profit']), 2))->style([
                            'fontSize' => '11px',
                            'fontWeight' => '500',
                            'color' => $profitColor
                        ])
                    ])->style(['marginBottom' => '2px', 'display' => 'flex', 'alignItems' => 'center'])
                ])->style([
                    'padding' => '6px 8px',
                    'backgroundColor' => '#f0f9ff',
                    'borderRadius' => '4px',
                    'lineHeight' => '1.4',
                    'minWidth' => '150px'
                ]);
            })->width(170)->help(admin_trans('player.current_shift_help'));

            $grid->column('status', admin_trans('player.fields.status'))->display(function ($value) {
                return match ($value) {
                    0 => Tag::create(admin_trans('admin.close'))->color('red'),
                    1 => Tag::create(admin_trans('admin.open'))->color('green'),
                    default => Tag::create(admin_trans('admin.unknown'))->color('default'),
                };
            })->width(70)->align('center');

            $grid->column('created_at', admin_trans('player.fields.created_at'))->display(function ($value) {
                return Html::create($value)->style([
                    'fontSize' => '12px',
                    'color' => '#606266'
                ]);
            })->width(150)->align('center');

            // VIP等级选项
            $vipLevelOptions = ['' => admin_trans('public_msg.all')];
            foreach ($channelVipLevels as $level) {
                $vipLevelOptions[$level->id] = $level->name;
            }

            $grid->filter(function (Filter $filter) use ($playerOptions, $vipLevelOptions) {
                // 设备下拉选择
                $filter->eq()->select('player_id')
                    ->placeholder(admin_trans('player.filter.select_device'))
                    ->options(['' => admin_trans('public_msg.all')] + $playerOptions)
                    ->style(['width' => '300px']);

                // VIP等级筛选
                $filter->eq()->select('vip_level_id')
                    ->placeholder(admin_trans('player.fields.vip_level'))
                    ->options($vipLevelOptions)
                    ->style(['width' => '150px']);

                // 统计时间范围筛选（影响累计数据）
                $filter->form()->hidden('stats_start_time');
                $filter->form()->hidden('stats_end_time');
                $filter->form()->dateTimeRange('stats_start_time', 'stats_end_time', '')
                    ->placeholder([
                        admin_trans('player.stats_start_time'),
                        admin_trans('player.stats_end_time')
                    ])
                    ->help(admin_trans('player.stats_time_range_help'));

                $filter->eq()->select('status')
                    ->placeholder(admin_trans('player.fields.status'))
                    ->options([
                        1 => admin_trans('admin.open'),
                        0 => admin_trans('admin.close')
                    ])
                    ->style(['width' => '150px']);

                $filter->eq()->select('is_crashed')
                    ->placeholder(admin_trans('player.is_crashed'))
                    ->options([
                        '' => admin_trans('public_msg.all'),
                        0 => admin_trans('player.normal'),
                        1 => admin_trans('player.crashed')
                    ])
                    ->style(['width' => '150px']);

                $filter->like()->text('phone')->placeholder(admin_trans('player.fields.phone'));
                // 玩家名稱搜尋同時比對暱稱與真實姓名
                $filter->like()->text('search_name')->placeholder(
                    admin_trans('player.fields.device_name') . '/' . admin_trans('player.fields.real_name')
                );

                // 生日月份筛选
                $monthOptions = ['' => admin_trans('public_msg.all')];
                for ($m = 1; $m <= 12; $m++) {
                    $monthOptions[$m] = $m . admin_trans('public_msg.month_unit');
                }
                $filter->eq()->select('birthday_month')
                    ->placeholder(admin_trans('player_extend.fields.birthday_month'))
                    ->options($monthOptions)
                    ->style(['width' => '150px']);

                // 设备注册时间范围筛选
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')
                    ->placeholder([
                        admin_trans('player.device_created_start_time'),
                        admin_trans('player.device_created_end_time')
                    ]);
            });
            $grid->expandFilter(false);

            $grid->actions(function ($actions, $data) use ($admin) {
                // 打码统计按钮
                if (Admin::check(StorePlayerController::class, 'betStatistics', 'get')) {
                    $actions->prepend(
                        Button::create(admin_trans('player.bet_statistics_button'))
                            ->modal($this->betStatistics($data['id']))
                            ->width('1200px')
                            ->title(admin_trans('player.bet_statistics_title', null, ['name' => $data['name']]))
                            ->size('small')
                    );
                }

                $actions->edit()->modal($this->form())->width('60%');

                // 积分管理
                $dropdown = $actions->dropdown();
                if (Admin::check(StorePlayerController::class, 'playerWallet', 'get')) {
                    $dropdown->append(admin_trans('player.wallet.activity_give'), 'MoneyCollectFilled')
                        ->modal($this->playerWallet([
                            'id' => $data['id'],
                            'money' => $data['wallet_money'] ?? 0,
                        ]))->width('600px')
                        ->title(admin_trans('player.wallet.activity_give') . ' - ' . $data['name']);
                }
                if (Admin::check(StorePlayerPointsController::class, 'index', 'get')) {
                    $dropdown->append(admin_trans('player_points.action.view_records'), 'TransactionOutlined')
                        ->modal([StorePlayerPointsController::class, 'index'], ['player_id' => $data['id']])
                        ->width('90%')
                        ->title($data['name'] . ' (ID:' . $data['id'] . ') - ' . admin_trans('player_points.records_title'));
                }
                if (Admin::check(StorePlayerPointsController::class, 'addPoints', 'post')) {
                    $dropdown->append(admin_trans('player_points.action.add_points'), 'PlusCircleOutlined')
                        ->modal([StorePlayerPointsController::class, 'addPoints'], ['player_id' => $data['id']])
                        ->width('600px')
                        ->title(admin_trans('player_points.form.add_points_title') . ' - ' . $data['name']);
                }
                if (Admin::check(StorePlayerPointsController::class, 'deductPoints', 'post')) {
                    $dropdown->append(admin_trans('player_points.action.deduct_points'), 'MinusCircleOutlined')
                        ->modal([StorePlayerPointsController::class, 'deductPoints'], ['player_id' => $data['id']])
                        ->width('600px')
                        ->title(admin_trans('player_points.form.deduct_points_title') . ' - ' . $data['name']);
                }
                if (Admin::check(StorePlayerPointsController::class, 'freezePoints', 'post')) {
                    $dropdown->append(admin_trans('player_points.action.freeze_points'), 'LockOutlined')
                        ->modal([StorePlayerPointsController::class, 'freezePoints'], ['player_id' => $data['id']])
                        ->width('600px')
                        ->title(admin_trans('player_points.form.freeze_points_title') . ' - ' . $data['name']);
                }
                if (Admin::check(StorePlayerPointsController::class, 'unfreezePoints', 'post')) {
                    $dropdown->append(admin_trans('player_points.action.unfreeze_points'), 'UnlockOutlined')
                        ->modal([StorePlayerPointsController::class, 'unfreezePoints'], ['player_id' => $data['id']])
                        ->width('600px')
                        ->title(admin_trans('player_points.form.unfreeze_points_title') . ' - ' . $data['name']);
                }

                $actions->hideDel();
                $actions->detail()->modal($this->viewForm())->width('60%');
            });

            $grid->hideDelete();
            $grid->hideDeleteSelection();
            $grid->attr('is_mongo', true);
            $grid->attr('is_mongo_total', $playerCount);
            $grid->attr('mongo_model', $list);

            // 如果没有数据，显示提示信息
            if ($playerCount == 0) {
                $grid->emptyText(admin_trans('player.no_device_data'));
            }
        });
    }

    /**
     * 添加/编辑玩家表单
     * @auth true
     * @group store
     * @return Form
     */
    public function form(): Form
    {
        $options = [];
        foreach (config('def_avatar') as $key => $item) {
            $options[$key] = Avatar::create()->style(['padding' => '1px'])->src($item)->shape('square');
        }
        return Form::create(new Player(), function (Form $form) use ($options) {
            $form->layout('vertical');
            if ($form->isEdit()) {
                // ========== 编辑模式 ==========
                $form->title(admin_trans('player.edit_player'));
                $orgData = $form->driver()->get();

                // 加载 player_extend 扩展数据
                $playerExtend = PlayerExtend::query()->where('player_id', $orgData['id'])->first();

                $form->text('phone', admin_trans('player.fields.phone'))->maxlength(50)->disabled();
                $form->radio('def_avatar', admin_trans('player.def_avatar'))
                    ->default(1)
                    ->options($options);
                $form->text('name', admin_trans('player.fields.name'))->maxlength(50)->required();
                $form->text('real_name', admin_trans('player.fields.real_name'))->maxlength(50)->required();
                $form->text('id_number', admin_trans('player_extend.fields.id_number'))
                    ->maxlength(50)->required()
                    ->default($playerExtend->id_number ?? '');
                $form->desc('blacklist_warning_msg', '')->default('');
                $form->image('id_card_front', admin_trans('player_extend.fields.id_card_front'))
                    ->ext('jpg,png,jpeg')->fileSize('5m')
                    ->default($playerExtend->id_card_front ?? '');
                $form->image('id_card_back', admin_trans('player_extend.fields.id_card_back'))
                    ->ext('jpg,png,jpeg')->fileSize('5m')
                    ->default($playerExtend->id_card_back ?? '');
                $form->image('personal_photo', admin_trans('player_extend.fields.personal_photo'))
                    ->ext('jpg,png,jpeg')->fileSize('5m')
                    ->default($playerExtend->personal_photo ?? '');
                $form->text('address', admin_trans('player_extend.fields.address'))
                    ->maxlength(255)->required()
                    ->default($playerExtend->address ?? '');
                $form->date('birthday', admin_trans('player_extend.fields.birthday'))
                    ->required()
                    ->default($playerExtend->birthday ?? '');
                $form->text('line', admin_trans('player_extend.fields.line'))
                    ->maxlength(50)->required()
                    ->default($playerExtend->line ?? '');
                $form->textarea('remark', admin_trans('player_extend.fields.remark'))
                    ->maxlength(255)
                    ->default($playerExtend->remark ?? '');

                $form->saved(function () {
                    return message_success(admin_trans('player.save_player_info_success'));
                });
                $form->saving(function (Form $form) {
                    $orgData = $form->driver()->get();
                    $player = Player::find($orgData['id']);

                    if (empty($player)) {
                        return message_error(admin_trans('player.not_fount'));
                    }

                    $idNumber = $form->input('id_number');
                    if (!empty($idNumber) && PlayerIdCardBlacklist::where('id_number', $idNumber)->exists()) {
                        return message_error(admin_trans('player_blacklist.error.id_number_in_blacklist'));
                    }

                    DB::beginTransaction();
                    try {
                        // 更新 Player 主表
                        $player->name = $form->input('name');
                        $player->real_name = $form->input('real_name');
                        $player->avatar = $form->input('def_avatar') ?? config('def_avatar.1');
                        $player->save();

                        // 更新 PlayerExtend 扩展表
                        PlayerExtend::query()->updateOrCreate(
                            ['player_id' => $orgData['id']],
                            [
                                'id_number' => $form->input('id_number'),
                                'id_card_front' => $form->input('id_card_front'),
                                'id_card_back' => $form->input('id_card_back'),
                                'personal_photo' => $form->input('personal_photo'),
                                'address' => $form->input('address'),
                                'birthday' => $form->input('birthday'),
                                'email' => $form->input('email'),
                                'line' => $form->input('line'),
                                'remark' => $form->input('remark'),
                            ]
                        );

                        DB::commit();
                    } catch (\Exception $e) {
                        DB::rollBack();
                        return message_error($e->getMessage());
                    }

                    return message_success(admin_trans('player.save_player_info_success'));
                });
            } else {
                // ========== 新增模式 ==========
                $form->title(admin_trans('player.add_player'));
                $form->text('phone', admin_trans('player.fields.phone'))->maxlength(50)->required();
                $form->radio('def_avatar', admin_trans('player.def_avatar'))
                    ->default(1)
                    ->options($options);

                $options = Player::getParentTreeOptions(-1, Admin::user()->id);
                $select = $form->select('recommend_id', admin_trans('player.bind_promoter'))->showSearch()->optionFilterProp('search_text');

                foreach ($options as $option) {
                    $select->content(
                        SelectOption::create()
                            ->value($option['id'])
                            ->attr('search_text', $option['search_text'])
                            ->content($option['name'])
                    );
                }

                $form->text('name', admin_trans('player.fields.name'))->maxlength(50)->required();
                $form->text('real_name', admin_trans('player.fields.real_name'))->maxlength(50)->required();
                $form->text('id_number', admin_trans('player_extend.fields.id_number'))->maxlength(50)->required();
                $form->desc('blacklist_warning_msg', '')->default('');
                $form->image('id_card_front', admin_trans('player_extend.fields.id_card_front'))->ext('jpg,png,jpeg')->fileSize('5m')->required();
                $form->image('id_card_back', admin_trans('player_extend.fields.id_card_back'))->ext('jpg,png,jpeg')->fileSize('5m')->required();
                $form->image('personal_photo', admin_trans('player_extend.fields.personal_photo'))->ext('jpg,png,jpeg')->fileSize('5m')->required();
                $form->text('address', admin_trans('player_extend.fields.address'))->maxlength(255)->required();
                $form->date('birthday', admin_trans('player_extend.fields.birthday'))->required();
                $form->text('line', admin_trans('player_extend.fields.line'))->maxlength(50)->required();
                $form->textarea('remark', admin_trans('player_extend.fields.remark'))->maxlength(255)->required();
                $form->password('password', admin_trans('player.new_password'))
                    ->rule([
                        'confirmed' => admin_trans('player.password_confim_validate'),
                        'min:6' => admin_trans('player.password_min_number')
                    ])
                    ->value('')
                    ->required();
                $form->password('password_confirmation', admin_trans('player.confim_password'))
                    ->required();

                $form->saved(function () {
                    return message_success(admin_trans('player.save_player_info_success'));
                });
                $form->saving(function (Form $form) {
                    $admin = Admin::user();
                    $phone = $form->input('phone');
                    $password = $form->input('password');
                    $departmentId = $admin->department_id;

                    // 检查全民代理等级是否配置（同步自总后台逻辑）
                    if (!LevelList::query()->where('department_id', $departmentId)->orderBy('must_chip_amount')->exists()) {
                        return message_error(admin_trans('player.national_level_not_configure'));
                    }

                    $existingPlayer = Player::query()->where('phone', $phone)->first();
                    if (!empty($existingPlayer)) {
                        return message_error(admin_trans('player.phone_has_register'));
                    }

                    $idNumber = $form->input('id_number');
                    if (!empty($idNumber) && PlayerIdCardBlacklist::where('id_number', $idNumber)->exists()) {
                        return message_error(admin_trans('player_blacklist.error.id_number_in_blacklist'));
                    }

                    // 验证渠道是否存在（同步自总后台逻辑）
                    /** @var Channel $channel */
                    $channel = Channel::where('department_id', $departmentId)->first();
                    if (empty($channel)) {
                        return message_error(trans('channel_not_found', [], 'message'));
                    }

                    $parent = null;

                    if (! empty($form->input('recommend_id'))) {
                        $parent = Player::query()
                            ->where('id', $form->input('recommend_id'))
                            ->where('store_admin_id', Admin::user()->id)
                            ->first();

                        if (empty($parent)) {
                            return message_error(admin_trans('player.promoter_not_found'));
                        }

                        if ($parent->status == 0) {
                            return message_error(admin_trans('player.promoter_has_disable'));
                        }
                    }

                    DB::beginTransaction();
                    try {
                        $player = new Player();
                        $player->phone = $phone;
                        $player->name = $form->input('name');
                        $player->real_name = $form->input('real_name');
                        $player->avatar = $form->input('def_avatar') ?? config('def_avatar.1');
                        // 店机后台固定值：国家代码86、线上来源
                        $player->country_code = '86';
                        $player->player_source = Player::PLAYER_SOURCE_ONLINE;
                        $player->type = Player::TYPE_PLAYER;
                        $player->currency = $channel->currency;
                        $player->department_id = $departmentId;
                        // 店机后台特有：绑定到当前店机管理员及其上级代理
                        $player->store_admin_id = $admin->id;
                        $player->agent_admin_id = $admin->parent_admin_id ?? 0;
                        $player->password = $password;
                        $player->uuid = generate15DigitUniqueId();
                        $player->recommend_code = createCode();
                        $player->recommend_id = $parent->id ?? 0;
                        $player->recommended_code = $parent->recommend_code ?? '';
                        $player->save();

                        // 创建玩家扩展信息（一次性传入扩展数据，避免二次更新）
                        addPlayerExtend($player, [
                            'id_number' => $form->input('id_number'),
                            'id_card_front' => $form->input('id_card_front'),
                            'id_card_back' => $form->input('id_card_back'),
                            'personal_photo' => $form->input('personal_photo'),
                            'address' => $form->input('address'),
                            'birthday' => $form->input('birthday'),
                            'email' => $form->input('email'),
                            'line' => $form->input('line'),
                            'remark' => $form->input('remark'),
                        ]);

                        // 创建注册记录（同步自总后台逻辑）
                        addRegisterRecord($player->id, PlayerRegisterRecord::TYPE_ADMIN, $departmentId);

                        DB::commit();
                    } catch (\Exception $e) {
                        DB::rollBack();
                        return message_error($e->getMessage());
                    }
                    return message_success(admin_trans('player.save_player_info_success'));
                });
            }

            $form->watch([
                'id_number' => function ($value, Watch $watch) {
                    $value = trim($value ?? '');
                    if (empty($value)) {
                        $watch->set('blacklist_warning_msg', '');
                        return;
                    }
                    $record = PlayerIdCardBlacklist::where('id_number', $value)->first();
                    if ($record) {
                        $msg = htmlspecialchars(admin_trans('player_blacklist.error.id_number_in_blacklist'));
                        if (!empty($record->remark)) {
                            $msg .= ' — ' . htmlspecialchars(admin_trans('player_blacklist.fields.remark')) . ': ' . htmlspecialchars($record->remark);
                        }
                        $html = '<div style="display:flex;align-items:flex-start;gap:8px;padding:10px 14px;background:#fff2f0;border:1px solid #ffccc7;border-radius:6px;color:#ff4d4f;font-size:14px;line-height:1.5;margin:4px 0 8px;">'
                            . '<span style="font-size:16px;flex-shrink:0;">⚠</span>'
                            . '<span>' . $msg . '</span>'
                            . '</div>';
                        $watch->set('blacklist_warning_msg', $html);
                    } else {
                        $watch->set('blacklist_warning_msg', '');
                    }
                }
            ]);
        });
    }

    /**
     * 查看玩家详情（只读）
     * @auth true
     * @group store
     * @return Form
     */
    public function viewForm(): Form
    {
        return Form::create(new Player(), function (Form $form) {
            $form->title(admin_trans('player.details'));
            $form->actions(function ($action) {
                $action->hide();
            });
            $form->row(function (Form $form) {
                $form->column(function (Form $form) {
                    $form->desc('id', admin_trans('player.fields.id'));
                    $form->desc('name', admin_trans('player.fields.name'));
                    $form->desc('phone', admin_trans('player.fields.phone'));
                    $form->desc('uuid', admin_trans('player.fields.uuid'));
                    $avatarVal = $form->input('avatar');
                    $nameVal = $form->input('name') ?: admin_trans('player.unnamed');
                    $src = !empty($avatarVal)
                        ? (is_numeric($avatarVal) ? config('def_avatar.' . $avatarVal) : $avatarVal)
                        : '';
                    $avatarHtml = $src
                        ? '<img src="' . $src . '" style="width:40px;height:40px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:8px" />'
                        : '<span style="display:inline-block;width:40px;height:40px;border-radius:50%;background:#ccc;text-align:center;line-height:40px;color:#fff;margin-right:8px">'
                        . mb_substr($nameVal, 0, 1) . '</span>';
                    $form->desc('avatar', admin_trans('player.fields.avatar'))
                        ->value($avatarHtml . '<span>' . e($nameVal) . '</span>');
                    $form->desc('player_source', admin_trans('player.fields.player_source'))
                        ->value(match ($form->input('player_source')) {
                            Player::PLAYER_SOURCE_ONLINE => admin_trans('player.fields.player_source_online'),
                            Player::PLAYER_SOURCE_OFFLINE => admin_trans('player.fields.player_source_offline'),
                            default => '-',
                        });
                    $form->desc('status', admin_trans('player.fields.status'))
                        ->value($form->input('status') == 1 ? admin_trans('admin.open') : admin_trans('admin.close'));
                    $form->desc('is_test', admin_trans('player.fields.is_test'))
                        ->value($form->input('is_test') == 1 ? admin_trans('player.promoter') : admin_trans('player.not_test'));
                    $form->desc('created_at', admin_trans('player.fields.created_at'))
                        ->value($form->input('created_at') ? date('Y-m-d H:i:s', strtotime($form->input('created_at'))) : '');
                })->span(12);

                $form->column(function (Form $form) {
                    $form->desc('player_extend.id_number', admin_trans('player_extend.fields.id_number'));
                    $idCardFront = $form->input('player_extend.id_card_front');
                    $idCardBack = $form->input('player_extend.id_card_back');
                    $personalPhoto = $form->input('player_extend.personal_photo');
                    $form->desc('player_extend.id_card_front', admin_trans('player_extend.fields.id_card_front'))
                        ->value($idCardFront ? '<img src="' . $idCardFront . '" style="max-width:120px;max-height:80px;border-radius:4px;object-fit:cover" />' : '-');
                    $form->desc('player_extend.id_card_back', admin_trans('player_extend.fields.id_card_back'))
                        ->value($idCardBack ? '<img src="' . $idCardBack . '" style="max-width:120px;max-height:80px;border-radius:4px;object-fit:cover" />' : '-');
                    $form->desc('player_extend.personal_photo', admin_trans('player_extend.fields.personal_photo'))
                        ->value($personalPhoto ? '<img src="' . $personalPhoto . '" style="max-width:120px;max-height:80px;border-radius:4px;object-fit:cover" />' : '-');
                    $form->desc('player_extend.address', admin_trans('player_extend.fields.address'));
                    $form->desc('player_extend.birthday', admin_trans('player_extend.fields.birthday'));
                    $form->desc('player_extend.email', admin_trans('player_extend.fields.email'));
                    $form->desc('player_extend.line', admin_trans('player_extend.fields.line'));
                    $form->desc('player_extend.remark', admin_trans('player_extend.fields.remark'));
                })->span(12);
            });
        });
    }

    /**
     * 活动外增（店机后台：只填金额和备注，类型/操作固定为加点-活动外增）
     * @auth true
     * @group store
     * @param $data
     * @return Form
     */
    public function playerWallet($data): Form
    {
        return Form::create(new Player(), function (Form $form) use ($data) {
            $form->hidden('id')->default($data['id']);
            $form->number('money',
                admin_trans('player.wallet.money'))->min(0)->max(60000)->precision(2)->style(['width' => '100%'])->addonBefore(admin_trans('player.wallet.machine_wallet') . ' ' . ($data['money'] ?? 0))->required();
            $form->textarea('remark', admin_trans('player.wallet.textarea'))->maxlength(255)->bindAttr('rows',
                4)->required();
            $form->actions()->hideResetButton();
            $form->saving(function (Form $form) use ($data) {
                // 店机权限：只能操作本店玩家
                if ($this->checkPlayerPermission((int)$form->input('id')) === false) {
                    return message_error(admin_trans('player.wallet.player_error'));
                }
                // 类型固定为加点，操作固定为活动外增
                return $this->store([
                    'id' => $form->input('id'),
                    'type' => PlayerMoneyEditLog::TYPE_INCREASE,
                    'deduct_action' => null,
                    'increase_action' => PlayerMoneyEditLog::ACTIVITY_GIVE,
                    'money' => $form->input('money'),
                    'remark' => $form->input('remark'),
                    'activity' => null,
                    'delivery_type' => PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE,
                    'source' => 'wallet_modify'
                ]);
            });
            $form->layout('vertical');
        });
    }

    /**
     * 钱包操作
     * @auth true
     * @group store
     * @param $data
     * @return Msg
     */
    public function store($data): Msg
    {
        try {
            Db::beginTransaction();
            playerManualSystem($data);
            Db::commit();
        } catch (\Exception $e) {
            Db::rollBack();
            return message_error(admin_trans('player.wallet.wallet_operation_failed'));
        }
        return message_success(admin_trans('player.wallet.wallet_operation_success'));
    }

    /**
     * 验证玩家权限（门店：只能操作绑定到该门店的玩家）
     */
    private function checkPlayerPermission(int $playerId): array|false
    {
        $admin = Admin::user();
        $player = Player::find($playerId);

        if (!$player) {
            return false;
        }

        if ($player->department_id != $admin->department_id || $player->store_admin_id != $admin->id) {
            return false;
        }

        return [
            'department_id' => $admin->department_id,
            'store_admin_id' => $admin->id,
        ];
    }

    /**
     * 查看打码统计
     * @auth true
     * @group store
     * @param int $playerId
     */
    public function betStatistics(int $playerId)
    {
        // 准备翻译对象
        $trans = [
            'loading' => admin_trans('player.loading'),
            'today_bet' => admin_trans('player.today_bet'),
            'week_bet' => admin_trans('player.week_bet'),
            'month_bet' => admin_trans('player.month_bet'),
            'machine_bet' => admin_trans('player.machine_bet'),
            'game_bet' => admin_trans('player.game_bet'),
            'bet_amount_unit' => admin_trans('player.bet_amount_unit'),
            'bet_trend_15days' => admin_trans('player.bet_trend_15days'),
            'month_bet_distribution' => admin_trans('player.month_bet_distribution'),
            'load_failed' => admin_trans('player.load_failed'),
            'unknown_error' => admin_trans('common.unknown_error'),
        ];

        return \ExAdmin\ui\component\layout\Space::create()
            ->style(['width' => '100%', 'display' => 'block'])
            ->content(admin_view(plugin()->webman->getPath() . '/views/player_bet_statistics.vue')->attrs([
                'player-id' => $playerId,
                'trans' => $trans,
            ]));
    }

    /**
     * 获取玩家打码统计数据
     * @auth true
     * @group store
     * @param int $playerId
     * @return \support\Response
     */
    public function getBetStatisticsData(int $playerId): \support\Response
    {
        try {
            // 以每天 08:00 為業務日分界點（與 API 券領取邏輯一致）
            $now = time();
            $today8am = strtotime(date('Y-m-d') . ' 08:00:00');
            $isAfter8am = $now >= $today8am;
            $todayStatDate = $isAfter8am ? date('Y-m-d') : date('Y-m-d', strtotime('-1 day'));
            $statDateTs    = strtotime($todayStatDate);

            // 30s 快取，避免前端輪詢頻繁打 DB
            $cacheKey = "bet_stats_store_player_{$playerId}_{$todayStatDate}";
            $cached   = \support\Cache::get($cacheKey);
            if ($cached !== null) {
                return json(['code' => 0, 'data' => $cached]);
            }

            // 今日業務日時間範圍
            $todayStart = $todayStatDate . ' 08:00:00';
            $todayEnd   = date('Y-m-d', strtotime('+1 day', $statDateTs)) . ' 08:00:00';

            // 今日 machine：PlayerGameLog.chip_amount 時間範圍（與 API 一致）
            // withoutGlobalScope('dataAuth')：查特定 player_id 時不需要 department 過濾
            $todayMachineAmount = (float) \addons\webman\model\PlayerGameLog::withoutGlobalScope('dataAuth')
                ->where('player_id', $playerId)
                ->where('created_at', '>=', $todayStart)
                ->where('created_at', '<',  $todayEnd)
                ->sum('chip_amount');

            // 今日 game：先查 PlayerBetStatistics daily，fallback PlayGameRecord（與 API 一致）
            $todayGameStat   = PlayerBetStatistics::where('player_id', $playerId)
                ->where('stat_type', 'game')->where('dimension', 'daily')
                ->where('stat_date', $todayStatDate)->first();
            $todayGameAmount = $todayGameStat
                ? floatval($todayGameStat->bet_amount)
                : (float) \addons\webman\model\PlayGameRecord::withoutGlobalScope('dataAuth')
                    ->where('player_id', $playerId)
                    ->where('created_at', '>=', $todayStart)
                    ->where('created_at', '<',  $todayEnd)
                    ->sum('bet');

            // 本週：ISO 週內各業務日 daily 記錄加總 + 今日即時數據
            $dayOfWeek        = (int) date('N', $statDateTs);
            $weekMonday       = date('Y-m-d', strtotime('-' . ($dayOfWeek - 1) . ' days', $statDateTs));
            $weekDates        = [];
            for ($i = 0; $i < 7; $i++) {
                $weekDates[] = date('Y-m-d', strtotime("+{$i} days", strtotime($weekMonday)));
            }
            $weekHistoryDates = array_values(array_diff($weekDates, [$todayStatDate]));
            $weekHistory      = PlayerBetStatistics::where('player_id', $playerId)
                ->where('dimension', 'daily')->whereIn('stat_date', $weekHistoryDates)
                ->selectRaw('stat_type, SUM(bet_amount) as total')->groupBy('stat_type')
                ->pluck('total', 'stat_type');
            $weekMachineAmount = (float)($weekHistory['machine'] ?? 0) + $todayMachineAmount;
            $weekGameAmount    = (float)($weekHistory['game']    ?? 0) + $todayGameAmount;

            // 本月：當前業務月第一天至今日前的 daily 記錄加總 + 今日即時數據
            $monthStart   = date('Y-m-01', $statDateTs);
            $monthHistory = PlayerBetStatistics::where('player_id', $playerId)
                ->where('dimension', 'daily')
                ->where('stat_date', '>=', $monthStart)
                ->where('stat_date', '<',  $todayStatDate)
                ->selectRaw('stat_type, SUM(bet_amount) as total')->groupBy('stat_type')
                ->pluck('total', 'stat_type');
            $monthMachineAmount = (float)($monthHistory['machine'] ?? 0) + $todayMachineAmount;
            $monthGameAmount    = (float)($monthHistory['game']    ?? 0) + $todayGameAmount;

            // 15天折線圖：今日用 DB 即時查詢，歷史從 player_bet_statistics 表讀取
            $dailyTrend = ['dates' => [], 'machine' => [], 'game' => []];

            $last15Days = [];
            for ($i = 14; $i >= 0; $i--) {
                $last15Days[] = date('Y-m-d', strtotime("-{$i} days", $statDateTs));
            }

            $historyDates = array_values(array_filter($last15Days, fn($date) => $date !== $todayStatDate));
            $historyData  = PlayerBetStatistics::where('player_id', $playerId)
                ->where('dimension', 'daily')->whereIn('stat_date', $historyDates)
                ->get()->keyBy(fn($item) => $item->stat_date . '_' . $item->stat_type);

            foreach ($last15Days as $date) {
                $dailyTrend['dates'][] = date('m-d', strtotime($date));
                if ($date === $todayStatDate) {
                    $dailyTrend['machine'][] = round($todayMachineAmount, 2);
                    $dailyTrend['game'][]    = round($todayGameAmount, 2);
                } else {
                    $dailyTrend['machine'][] = isset($historyData[$date . '_machine']) ? round($historyData[$date . '_machine']->bet_amount, 2) : 0;
                    $dailyTrend['game'][]    = isset($historyData[$date . '_game'])    ? round($historyData[$date . '_game']->bet_amount, 2)    : 0;
                }
            }

            $result = [
                'today' => [
                    'machine' => round($todayMachineAmount, 2),
                    'game'    => round($todayGameAmount, 2),
                    'total'   => round($todayMachineAmount + $todayGameAmount, 2),
                ],
                'week' => [
                    'machine' => round($weekMachineAmount, 2),
                    'game'    => round($weekGameAmount, 2),
                    'total'   => round($weekMachineAmount + $weekGameAmount, 2),
                ],
                'month' => [
                    'machine' => round($monthMachineAmount, 2),
                    'game'    => round($monthGameAmount, 2),
                    'total'   => round($monthMachineAmount + $monthGameAmount, 2),
                ],
                'daily_trend' => $dailyTrend,
            ];
            \support\Cache::set($cacheKey, $result, 30);
            return json(['code' => 0, 'data' => $result]);
        } catch (\Exception $e) {
            \support\Log::error('获取打码统计数据失败', [
                'player_id' => $playerId,
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return json([
                'code' => 500,
                'msg' => $e->getMessage(),
            ]);
        }
    }

    /**
     * 綁定上級會員
     * @auth true
     * @group store
     * @param $id
     * @return Form|Msg
     */
    public function bindPromoter(int $id)
    {
        $player = Player::query()->find($id);

        if (empty($player)) {
            return message_error(admin_trans('player.player_not_found'));
        }

        if (! empty($player->recommend_id)) {
            return message_error(admin_trans('player.player_has_bind'));
        }

        if ($player->created_at < Player::PARENT_ONLINE_TIME) {
            return message_error(admin_trans('player.player_too_old'));
        }

        $channel = Channel::query()->where('department_id', $player->department_id)->first();

        if (empty($channel)) {
            return message_error(admin_trans('player.channel_not_found'));
        }

        return Form::create($player, function (Form $form) use ($player) {
            $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . admin_trans('player.bind_promoter_confirm') . '</font>'));
            $options = Player::getParentTreeOptions($player->id, $player->store_admin_id, $player->is_test);
            $select = $form->select('recommend_id')->showSearch()->optionFilterProp('search_text');

            foreach ($options as $option) {
                $select->content(
                    SelectOption::create()
                        ->value($option['id'])
                        ->attr('search_text', $option['search_text'])
                        ->content($option['name'])
                );
            }

            $form->saving(function (Form $form) use ($player) {
                $parent = Player::query()
                    ->where('id', $form->input('recommend_id'))
                    ->where('store_admin_id', $player->store_admin_id)
                    ->first();

                if (empty($parent)) {
                    return message_error(admin_trans('player.promoter_not_found'));
                }

                if ($parent->status == 0) {
                    return message_error(admin_trans('player.promoter_has_disable'));
                }

                if ($parent->recommend_id == $player->id) {
                    return message_error(admin_trans('player.promoter_is_children'));
                }

                if ($parent->id == $player->id) {
                    return message_error(admin_trans('player.promoter_cant_be_self'));
                }

                $player->recommend_id = $parent->id;
                $player->recommended_code = $parent->recommend_code;
                $player->save();

                return message_success(admin_trans('player.action_success'));
            });
        });
    }

    /**
     * 玩家详情
     * @auth true
     * @group store
     * @param $player_id
     * @return Detail
     */
    public function playerInfo(int $player_id): Detail
    {
        $player = Player::find($player_id);

        return Detail::create($player, function (Detail $detail) {
            $detail->item('phone', admin_trans('player.fields.phone'));
            $detail->item('uuid', admin_trans('player.fields.uuid'));
            $detail->item('name', admin_trans('player.fields.name'));
            $detail->item('vipLevel.name', admin_trans('player.fields.vip_level'))
                ->display(function ($value) {
                    $content = Tag::create($value ?? '--')->color('purple');
                    return Html::create()->content([$content])->style(['display' => 'flex', 'flex-direction' => 'column', 'align-items' => 'center']);
                });
            $detail->item('vipLevel.children_cashback_ratio', admin_trans('vip_level.fields.children_cashback_ratio'))
                ->display(function ($value) {
                    return floatval($value) . ' %';
                });
            $detail->item('recommend_player.name', admin_trans('player.fields.recommend_promoter_name'))
                ->display(function ($value, Player $data) {
                    if (empty($data->recommend_player)) {
                        return '--';
                    }

                    return Html::create(Str::of($value)->limit(20, ' (...)'))
                        ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
                        ->modal([$this, 'playerInfo'], ['player_id' => $data->recommend_player->id])
                        ->width('60%')->title(admin_trans('player.fields.phone') . ':' . $data->recommend_player->phone);
                });
            $detail->item('address', admin_trans('player_extend.fields.address'));
            $detail->item('line', admin_trans('player_extend.fields.line'));
            $detail->item('email', admin_trans('player_extend.fields.email'));
            $detail->item('created_at', admin_trans('player.fields.created_at'))
                ->display(function ($value) {
                    return date('Y-m-d H:i:s', strtotime($value));
                });
            $detail->item('the_last_player_login_record.created_at', admin_trans('player.fields.player_login_record'))
                ->display(function ($value) {
                    return $value ? date('Y-m-d H:i:s', strtotime($value)) : '';
                });
            // $detail->item('machine_wallet.money', admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))
            //     ->display(function ($val, Player $data) {
            //         return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])
            //             ->modal([$this, 'playerRecord'], ['id' => $data->id])->width('70%')->title($data->name . ' ' . $data->uuid);
            //     });
            // $detail->item('id', admin_trans('player.title'))
            //     ->display(function ($value) {
            //         return Html::create(admin_trans('machine_operation_log.view'))
            //             ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
            //             ->modal([$this, 'promoterPlayers'], ['id' => $value])
            //             ->width('80%')->title(admin_trans('player.title'));
            //     });
        })->bordered();
    }
}
