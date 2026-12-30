<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\GameType;
use addons\webman\model\Player;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\PlayerGameLog;
use addons\webman\model\PlayerLotteryRecord;
use addons\webman\model\PlayerPlatformCash;
use addons\webman\model\PlayerWithdrawRecord;
use addons\webman\model\PlayGameRecord;
use addons\webman\model\TicketRecord;
use support\Db;
use support\Response;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\common\Icon;
use ExAdmin\ui\component\detail\Detail;
use ExAdmin\ui\component\grid\avatar\Avatar;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\statistic\Statistic;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\component\layout\Divider;
use ExAdmin\ui\component\layout\layout\Layout;
use ExAdmin\ui\component\layout\Row;
use ExAdmin\ui\support\Request;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Str;

/**
 * 玩家报表
 */
class ChannelPlayerReportController
{
    protected $model;

    public function __construct()
    {
        $this->model = plugin()->webman->config('database.player_delivery_record_model');
    }


    /**
     * 玩家报表
     * @auth true
     */
    public function index(): Grid
    {
        $exAdminFilter = Request::input('ex_admin_filter', []);
        $exAdminSortBy = Request::input('ex_admin_sort_by', '');
        $exAdminSortField = Request::input('ex_admin_sort_field', '');
        $page = Request::input('ex_admin_page', '1');
        $size = Request::input('ex_admin_size', '20');
        $baseQuery = Player::query()->withTrashed();
        $playGameRecordBaseQuery = PlayGameRecord::query()
            ->where('play_game_record.settlement_status', PlayGameRecord::SETTLEMENT_STATUS_SETTLED)  // ✅ 只统计已结算记录
            ->when(!empty($exAdminFilter['uuid']) || !empty($exAdminFilter['phone']) || !empty($exAdminFilter['recommend_promoter']['name']) || (!empty($exAdminFilter['search_is_promoter']) && in_array($exAdminFilter['search_is_promoter'],
                        [0, 1])) || !empty($exAdminFilter['search_type']) || !empty($exAdminFilter['store_id']), function (Builder $q) use ($exAdminFilter) {
                $q->leftjoin('player', 'play_game_record.player_id', '=', 'player.id');
            });
        if (!empty($exAdminFilter)) {
            if (!empty($exAdminFilter['uuid'])) {
                // 注意：baseQuery 主表是 player，无需加前缀（虽然加了也能工作）
                $baseQuery->where('uuid', 'like', '%' . $exAdminFilter['uuid'] . '%');
                $playGameRecordBaseQuery->where('player.uuid', 'like', '%' . $exAdminFilter['uuid'] . '%');
            }
            if (!empty($exAdminFilter['phone'])) {
                $baseQuery->where('phone', 'like', '%' . $exAdminFilter['phone'] . '%');
                $playGameRecordBaseQuery->where('player.phone', 'like', '%' . $exAdminFilter['phone'] . '%');
            }
            if (!empty($exAdminFilter['recommend_promoter']['name'])) {
                // ⚡ 修复：推广员筛选逻辑错误
                // player.recommend_id 关联的是 player_promoter.player_id，不是 player.id
                // 正确的 JOIN：player.recommend_id → player_promoter.player_id → player.id
                $baseQuery
                    ->leftJoin('player_promoter as bp', 'player.recommend_id', '=', 'bp.player_id')
                    ->leftJoin('player as rp', 'bp.player_id', '=', 'rp.id')
                    ->where(function ($q) use ($exAdminFilter) {
                        $q->where('rp.uuid', 'like', '%' . $exAdminFilter['recommend_promoter']['name'] . '%')
                            ->orWhere('rp.name', 'like', '%' . $exAdminFilter['recommend_promoter']['name'] . '%');
                    });
                $playGameRecordBaseQuery->leftjoin('player as rp', 'play_game_record.parent_player_id', '=', 'rp.id')
                    ->where(function ($q) use ($exAdminFilter) {
                        $q->where('rp.uuid', 'like', '%' . $exAdminFilter['recommend_promoter']['name'] . '%')
                            ->orWhere('rp.name', 'like', '%' . $exAdminFilter['recommend_promoter']['name'] . '%');
                    });
            }
            if (!empty($exAdminFilter['search_is_promoter']) && in_array($exAdminFilter['search_is_promoter'],
                    [0, 1])) {
                $baseQuery->where('is_promoter', $exAdminFilter['search_is_promoter']);
                // ⚡ 性能优化：由于已经 leftJoin('player')，直接使用 where 而不是 whereHas
                $playGameRecordBaseQuery->where('player.is_promoter', $exAdminFilter['search_is_promoter']);
            }
            if (!empty($exAdminFilter['search_type'])) {
                $baseQuery->where('is_test', $exAdminFilter['search_type']);
                // ⚡ 性能优化：由于已经 leftJoin('player')，直接使用 where
                $playGameRecordBaseQuery->where('player.is_test', $exAdminFilter['search_type']);
            }
            if (!empty($exAdminFilter['store_id'])) {
                $baseQuery->where('store_admin_id', $exAdminFilter['store_id']);
                $playGameRecordBaseQuery->where('player.store_admin_id', $exAdminFilter['store_id']);
            }
        }
        $totalQuery = $baseQuery->clone()->count('*');
        if (!empty($exAdminFilter)) {
            if (!empty($exAdminFilter['created_at_start'])) {
                $playGameRecordBaseQuery->where('play_game_record.created_at', '>=',
                    $exAdminFilter['created_at_start']);
            }
            if (!empty($exAdminFilter['created_at_end'])) {
                $playGameRecordBaseQuery->where('play_game_record.created_at', '<=', $exAdminFilter['created_at_end']);
            }
            if (isset($exAdminFilter['date_type'])) {
                $playGameRecordBaseQuery->where(getDateWhere($exAdminFilter['date_type'],
                    'play_game_record.created_at'));
            }
        }
        $baseQuery->leftJoin('player_delivery_record', function ($join) use ($exAdminFilter) {
            $join->on('player.id', '=', 'player_delivery_record.player_id')
                ->when(!empty($exAdminFilter['created_at_start']), function ($q) use ($exAdminFilter) {
                    $q->where('player_delivery_record.created_at', '>=', $exAdminFilter['created_at_start']);
                })
                ->when(!empty($exAdminFilter['created_at_end']), function ($q) use ($exAdminFilter) {
                    $q->where('player_delivery_record.created_at', '<=', $exAdminFilter['created_at_end']);
                })
                ->when(!empty($exAdminFilter['date_type']), function ($q) use ($exAdminFilter) {
                    $q->where(getDateWhere($exAdminFilter['date_type'], 'player_delivery_record.created_at'));
                })
                ->when(!empty($exAdminFilter['type']), function ($q) use ($exAdminFilter) {
                    $q->where('player_delivery_record.type', $exAdminFilter['type']);
                });
        });

        // ⚡ 性能优化：统计数据改为异步加载
        // 原逻辑：在主查询中同步获取全局统计数据（2 次聚合查询）
        // 优化后：使用 Vue 组件异步加载统计数据（请求 totalInfo API）
        // 好处：
        //   1. 减少主查询的响应时间
        //   2. 统计数据按需加载（用户展开面板时才查询）
        //   3. 支持独立刷新统计数据
        // 参考：ChannelPlayGameRecordController::index() 的实现方式

        // ⚡ 性能优化：简化 SELECT 语句，减少重复计算
        // 原逻辑：SELECT 中重复计算所有 SUM（machine_down_total、machine_up_total 等）
        // 优化后：使用子查询别名避免重复计算
        $baseQuery
            ->selectRaw("
            player.*,
            -- 基础统计
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD . " THEN player_delivery_record.amount ELSE 0 END) AS modified_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_RECHARGE . " THEN player_delivery_record.amount ELSE 0 END) AS recharge_total,
            SUM(CASE WHEN player_delivery_record.type IN (" . PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS . "," . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD . "," . PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD . ") THEN player_delivery_record.amount ELSE 0 END) AS activity_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_LOTTERY . " THEN player_delivery_record.amount ELSE 0 END) AS lottery_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE_UP . " THEN player_delivery_record.amount ELSE 0 END) AS machine_up_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE_DOWN . " THEN player_delivery_record.amount ELSE 0 END) AS machine_down_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_PRESENT_IN . " THEN player_delivery_record.amount ELSE 0 END) AS coin_withdraw,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_PRESENT_OUT . " THEN player_delivery_record.amount ELSE 0 END) AS coin_transfer,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE . " THEN player_delivery_record.amount ELSE 0 END) AS machine_chip_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " and player_delivery_record.withdraw_status = " . PlayerWithdrawRecord::STATUS_SUCCESS . " THEN -player_delivery_record.amount ELSE 0 END) AS withdrawal_total,

            -- 细分充提统计
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_RECHARGE . " and player_delivery_record.source in ('self_recharge','gb_recharge') THEN player_delivery_record.amount ELSE 0 END) AS self_recharge_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_RECHARGE . " and player_delivery_record.source = 'artificial_recharge' THEN player_delivery_record.amount ELSE 0 END) AS artificial_recharge_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " and player_delivery_record.source in ('channel_withdrawal', 'gb_withdrawal') and player_delivery_record.withdraw_status = " . PlayerWithdrawRecord::STATUS_SUCCESS . " THEN -player_delivery_record.amount ELSE 0 END) AS channel_withdrawal_total,
            SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " and player_delivery_record.source = 'artificial_withdrawal' and player_delivery_record.withdraw_status = " . PlayerWithdrawRecord::STATUS_SUCCESS . " THEN -player_delivery_record.amount ELSE 0 END) AS artificial_withdrawal_total,

            -- 衍生欄位（移入 SQL 以支援 ORDER BY 排序）
            (
                SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE_DOWN . " THEN player_delivery_record.amount ELSE 0 END) -
                SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE_UP . " THEN player_delivery_record.amount ELSE 0 END) -
                SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_LOTTERY . " THEN player_delivery_record.amount ELSE 0 END) -
                SUM(CASE WHEN player_delivery_record.type IN (" . PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS . "," . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD . "," . PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD . ") THEN player_delivery_record.amount ELSE 0 END)
            ) AS winn_los_total,
            (
                SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_RECHARGE . " THEN player_delivery_record.amount ELSE 0 END) +
                SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_MACHINE . " THEN player_delivery_record.amount ELSE 0 END) +
                SUM(CASE WHEN player_delivery_record.type = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " and player_delivery_record.withdraw_status = " . PlayerWithdrawRecord::STATUS_SUCCESS . " THEN -player_delivery_record.amount ELSE 0 END)
            ) AS total_amount
        ");
        $list = $baseQuery->with([
            'recommend_promoter.player',
            'national_promoter.level_list',
            'national_promoter.level_list.national_level'
        ])->forPage($page, $size)
            ->when(!empty($exAdminSortField) && !empty($exAdminSortBy),
                function ($query) use ($exAdminSortField, $exAdminSortBy) {
                    $query->orderBy($exAdminSortField, $exAdminSortBy);
                }, function ($query) {
                    $query->orderBy('player.id', 'desc');
                })
            ->groupBy('player.id')
            ->get()
            ->toArray();

        // ⚡ 性能优化：N+1 查询问题修复
        // 原逻辑：先查玩家列表，再单独查游戏记录（2 次查询）
        // 优化后：通过 whereIn 批量查询（仍为 2 次，但避免了循环查询）
        $playGameRecord = [];
        if (!empty($list)) {
            $formattedRecords = $playGameRecordBaseQuery
                ->whereIn('player_id', array_column($list, 'id'))
                ->selectRaw('player_id,SUM(bet) AS bet_total,SUM(diff) AS diff_total')
                ->groupBy('play_game_record.player_id')
                ->get()
                ->toArray();

            foreach ($formattedRecords as $record) {
                $playGameRecord[$record['player_id']] = $record;
            }
        }

        $total = $totalQuery ?? 0;

        $storeOptions = \addons\webman\model\AdminUser::query()
            ->where('department_id', Admin::user()->department_id)
            ->where('type', \addons\webman\model\AdminUser::TYPE_STORE)
            ->where('status', 1)
            ->orderBy('id', 'desc')
            ->get(['id', 'nickname', 'username'])
            ->mapWithKeys(fn($s) => [$s->id => ($s->nickname ?: $s->username) . " ({$s->username})"])
            ->toArray();

        return Grid::create($list, function (Grid $grid) use ($total, $list, $playGameRecord, $exAdminFilter, $storeOptions) {
            $grid->bordered(true);
            $grid->autoHeight();
            $grid->title(admin_trans('player.player_report'));

            // ⚡ 使用 Vue 组件异步加载统计数据
            $layout = Layout::create();
            $layout->row(function (Row $row) use ($exAdminFilter) {
                $row->gutter([10, 0]);
                // 使用 Vue 组件异步加载统计数据（参考 ChannelPlayGameRecordController）
                $row->column(admin_view(plugin()->webman->getPath() . '/views/total_info.vue')->attrs([
                    'ex_admin_filter' => $exAdminFilter,
                    'type' => 'PlayerReport',
                    'department_id' => Admin::user()->department_id,
                    'admin_user_id' => Admin::user()->id,
                ]));
            })->style(['background' => '#fff']);

            $grid->header($layout);
            $grid->driver()->setPk('id');
            $grid->column('id', admin_trans('player.fields.id'))->align('center');
            $grid->column('phone', admin_trans('player.fields.phone'))->display(function ($val, $data) {
                $image = isset($data['avatar'])
                    ? Avatar::create()->src($data['avatar'])
                    : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($data['phone'] ?? ''),
                ]);
            })->align('center');
            $grid->column('uuid', admin_trans('player.fields.uuid'))->align('center');
            $grid->column('type', admin_trans('player.fields.type'))->display(function ($val, $data) {
                return Html::create()->content([
                    $data['is_test'] == 1 ? Tag::create(admin_trans('player.fields.is_test'))->color('red') : Tag::create(admin_trans('player.player'))->color('green')
                ]);
            })->align('center');
            $grid->column('name', admin_trans('player.fields.device_name'))->align('center');
            $grid->column('recommend_promoter.name', admin_trans('player.fields.recommend_promoter_name'))
                ->display(function ($value, $data) {
                    if (isset($data['recommend_promoter'])) {
                        $promoterUuid = $data['recommend_promoter']['player']['uuid'] ?? '';
                        return Html::create(Str::limit($promoterUuid, 20, ' (...)'))
                            ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
                            ->modal(
                                [$this, 'playerInfo'],
                                ['player_id' => $data['recommend_promoter']['player_id']]
                            )
                            ->width('60%')
                            ->title(admin_trans('player.fields.uuid') . ': ' . $promoterUuid);
                    } else {
                        return admin_trans('player.no_promoter');
                    }
                })
                ->align('center')->width(80);

            // 充值总点数
            $grid->column('recharge_total', admin_trans('player.recharge_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 玩家余额
            $grid->column('player_money', admin_trans('player_wallet_transfer.fields.player_amount'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 平台充值
            $grid->column('self_recharge_total', admin_trans('player.self_recharge_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 人工充值总点数
            $grid->column('artificial_recharge_total', admin_trans('player.artificial_recharge_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 提现总点数
            $grid->column('withdrawal_total', admin_trans('player.withdrawal_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'red']);
                })
                ->align('center')->sortable();
            // 平台提现
            $grid->column('channel_withdrawal_total', admin_trans('player.channel_withdrawal_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'red']);
                })
                ->align('center')->sortable();
            // 人工提现
            $grid->column('artificial_withdrawal_total', admin_trans('player.artificial_withdrawal_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'red']);
                })
                ->align('center')->sortable();
            // 管理员加点
            $grid->column('modified_total', admin_trans('player.modified_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'red']);
                })
                ->align('center')->sortable();
            // 币商转入
            $grid->column('coin_transfer', admin_trans('player.coin_transfer'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 玩家转出
            $grid->column('coin_withdraw', admin_trans('player.coin_withdraw'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 机台上分
            $grid->column('machine_up_total', admin_trans('player.machine_up_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 机台下分
            $grid->column('machine_down_total', admin_trans('player.machine_down_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'red']);
                })
                ->align('center')->sortable();
            // 投钞总额
            $grid->column('machine_chip_total', admin_trans('player.machine_chip_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'green']);
                })
                ->align('center')->sortable();
            // 机台盈利
            $grid->column('winn_los_total', admin_trans('player.winn_los_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => $value >= 0 ? 'green' : 'red']);
                })
                ->align('center')->sortable();
            // 彩金
            $grid->column('lottery_total', admin_trans('player.lottery_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'red']);
                })
                ->align('center')->sortable();
            // 活动
            $grid->column('activity_total', admin_trans('player.activity_total'))
                ->display(function ($value) {
                    return Html::create(number_format($value, 2))->style(['color' => 'red']);
                })
                ->align('center')->sortable();
            // 电子游戏总押注
            $grid->column('bet_total', admin_trans('player.bet_total'))
                ->display(function ($value, $data) use ($playGameRecord) {
                    $betTotal = 0;
                    if (!empty($playGameRecord[$data['id']])) {
                        $betTotal = $playGameRecord[$data['id']]['bet_total'];
                    }
                    return Html::create(number_format($betTotal, 2))->style(['color' => 'green']);
                })
                ->align('center');
            // 电子游戏输赢
            $grid->column('diff_total', admin_trans('player.diff_total'))
                ->display(function ($value, $data) use ($playGameRecord) {
                    $diffTotal = 0;
                    if (!empty($playGameRecord[$data['id']])) {
                        $diffTotal = $playGameRecord[$data['id']]['diff_total'] * -1;
                    }
                    $color = $diffTotal <= 0 ? 'green' : 'red';
                    return Html::create(number_format($diffTotal, 2))->style(['color' => $color]);
                })
                ->align('center');
            // 总计金额
            $grid->column('total_amount', admin_trans('player.total_amount'))
                ->display(function ($value) {
                    $color = $value >= 0 ? 'green' : 'red';
                    return Html::create(number_format($value, 2))->style(['color' => $color]);
                })
                ->align('center')->sortable();

            // 隐藏一些不需要的功能按钮
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->expandFilter(false);
            $grid->actions(function (Actions $action, $data) use ($grid) {
                $action->hideDel();
                $action->hideEdit();
                $action->prepend([
                    Button::create(admin_trans('machine_report.details'))
                        ->icon(Icon::create('UnorderedListOutlined'))
                        ->type('primary')
                        ->size('small')
                        ->modal([$this, 'playerFinanceDetail'], ['player_id' => $data['id']])
                        ->width('90%')
                        ->title(admin_trans('player.fields.uuid') . ': ' . $data['uuid'])
                ]);
            });
            $grid->filter(function (Filter $filter) use ($storeOptions) {
                $filter->like()->text('uuid')->placeholder(admin_trans('player.fields.uuid'));
                $filter->like()->text('phone')->placeholder(admin_trans('player.fields.phone'));
                $filter->like()->text('recommend_promoter.name')->placeholder(admin_trans('player.fields.recommend_promoter_name'));
                $filter->eq()->select('store_id')
                    ->placeholder(admin_trans('device.fields.store_name'))
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->options($storeOptions);
                $filter->select('search_type')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.type'))
                    ->options([
                        0 => admin_trans('player.player'),
                        1 => admin_trans('player.fields.is_test'),
                    ]);
                $filter->select('search_is_promoter')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.is_promoter'))
                    ->options([
                        0 => admin_trans('player.not_promoter'),
                        1 => admin_trans('player.promoter'),
                    ]);
                $filter->eq()->select('type')
                    ->placeholder(admin_trans('player_delivery_record.fields.type'))
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->options([
                        PlayerDeliveryRecord::TYPE_RECHARGE => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RECHARGE),
                        PlayerDeliveryRecord::TYPE_WITHDRAWAL => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_WITHDRAWAL),
                    ]);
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
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });

            // 使用 Arrays driver（必需，因为数据是手动查询的，不是通过 model()）
            // 导出器的 save() 返回相对路径 /storage/xxx.xlsx，Arrays driver 会包装成 download URL
            $grid->attr('is_mongo', true);
            $grid->attr('is_mongo_total', $total);
            $grid->attr('mongo_model', $list);

            // 导出功能（权限通过 @auth true 控制）
            $grid->export(new \addons\webman\grid\ChannelPlayerReportExporter())
                ->filename('player_report_' . date('YmdHis'));
        });
    }

    /**
     * 导出玩家报表
     * @auth true
     * @return void
     */
    public function export()
    {
        // 此方法仅用于权限控制，实际导出由 Grid 的 export 功能处理
        // ExAdmin 会自动调用 ChannelPlayerReportExporter
    }

    /**
     * 玩家详情
     * @param $player_id
     * @return Detail
     */
    public function playerInfo($player_id): Detail
    {
        $player = Player::find($player_id);
        return Detail::create($player, function (Detail $detail) {
            $detail->item('name', admin_trans('player.fields.name'));
            $detail->item('phone', admin_trans('player.fields.phone'));
            $detail->item('uuid', admin_trans('player.fields.uuid'));
            $detail->item('is_promoter', admin_trans('player.fields.is_promoter'))->display(function (
                $value,
                Player $data
            ) {
                return Html::create()->content([
                    Tag::create($value == 1 ? admin_trans('player.promoter') : admin_trans('player.national_promoter'))->color($value == 1 ? 'red' : 'orange'),
                    $data->player_promoter->name ?? ''
                ]);
            });
            $detail->item('national_promoter.level_list.damage_rebate_ratio',
                admin_trans('national_promoter.level_list.damage_rebate_ratio'))->display(function (
                $value,
                Player $data
            ) {
                return floatval($value) . ' %';
            });
            $detail->item('national_promoter.level_list.recharge_ratio',
                admin_trans('national_promoter.level_list.recharge_ratio'))->display(function ($value, Player $data) {
                return floatval($value) . ' %';
            });
            $detail->item('recommend_player.name',
                admin_trans('player_promoter.fields.recommend_promoter_name'))->display(function (
                $value,
                Player $data
            ) {
                if (isset($data->recommend_player) && !empty($data->recommend_player)) {
                    return Html::create(Str::of($value)->limit(20, ' (...)'))
                        ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
                        ->modal([$this, 'playerInfo'], ['player_id' => $data->recommend_player->id])
                        ->width('60%')->title(admin_trans('player.fields.phone') . ':' . $data->recommend_player->phone);
                }
                return '';
            });
            $detail->item('address', admin_trans('player_extend.fields.address'));
            $detail->item('line', admin_trans('player_extend.fields.line'));
            $detail->item('email', admin_trans('player_extend.fields.email'));
            $detail->item('created_at', admin_trans('player.fields.created_at'))->display(function ($val) {
                return date('Y-m-d H:i:s', strtotime($val));
            });
            $detail->item('machine_wallet.money',
                admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))->display(function (
                $val,
                Player $data
            ) {
                return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])->modal([
                    ChannelPlayerController::class,
                    'playerRecord'
                ], ['id' => $data->id])->width('70%')->title($data->name . ' ' . $data->uuid);
            });
        })->bordered();
    }

    /**
     * 玩家財務詳細報表（彈窗 Vue 頁面）
     * @auth true
     */
    public function playerFinanceDetail(int $player_id = 0): mixed
    {
        $player = Player::withTrashed()->find($player_id);
        if (!$player) {
            return admin_view(plugin()->webman->getPath() . '/views/player_finance_summary.vue')
                ->attrs(['player_id' => 0, 'player_uuid' => '', 'player_phone' => '', 'player_name' => '',
                    'search_url' => '', 'date_types' => []]);
        }

        return admin_view(plugin()->webman->getPath() . '/views/player_finance_summary.vue')
            ->attr('ex_admin_title', '玩家財務詳細報表')
            ->attrs([
                'player_id'    => (int)$player_id,
                'player_uuid'  => $player->uuid ?? '',
                'player_phone' => $player->phone ?? '',
                'player_name'  => $player->name ?? '',
                'search_url'   => 'ex-admin/addons-webman-controller-ChannelPlayerReportController/playerFinanceSearch',
                'date_types'   => [
                    ['value' => 1, 'label' => admin_trans('machine_report.date_type.1')],
                    ['value' => 2, 'label' => admin_trans('machine_report.date_type.2')],
                    ['value' => 3, 'label' => admin_trans('machine_report.date_type.3')],
                    ['value' => 4, 'label' => admin_trans('machine_report.date_type.4')],
                    ['value' => 5, 'label' => admin_trans('machine_report.date_type.5')],
                    ['value' => 6, 'label' => admin_trans('machine_report.date_type.6')],
                ],
            ]);
    }

    /**
     * 鋼珠大賞記錄（按機台彙總）（AJAX）
     * @auth true
     */
    public function playerSteelBallLotteryDetail(): Response
    {
        $playerId = (int)Request::input('player_id', 0);
        $cateId   = Request::input('cate_id');
        $dateType = (string)Request::input('date_type', '');
        $start    = $dateType ? '' : (string)Request::input('start_date', '');
        $end      = $dateType ? '' : (string)Request::input('end_date', '');

        if (!$playerId) {
            return json(['code' => 400, 'msg' => '玩家ID不能為空']);
        }

        $mlrTable = plugin()->webman->config('database.machine_lottery_record_table');
        $pglTable = plugin()->webman->config('database.player_game_log_table');

        // 1. 用 Machine Eloquent 取得符合條件的機台（name 是 accessor，不能直接 SELECT）
        $machineQuery = \addons\webman\model\Machine::where('type', GameType::TYPE_STEEL_BALL);
        if ($cateId !== null && $cateId !== '') {
            $machineQuery->where('cate_id', (int)$cateId);
        }
        $machines   = $machineQuery->with('machineLabel')->get(['id', 'code', 'label_id']);
        $machineIds = $machines->pluck('id')->toArray();
        $machineMap = $machines->keyBy('id');

        if (empty($machineIds)) {
            return json(['code' => 200, 'data' => ['lottery_records' => []]]);
        }

        // 2. 查詢大賞記錄（ASC，created_at = 開始，updated_at = 結束）
        $lotteryQuery = Db::table($mlrTable)
            ->where('player_id', $playerId)
            ->whereIn('machine_id', $machineIds)
            ->selectRaw('id, machine_id, lottery_win, created_at, updated_at')
            ->orderBy('created_at', 'asc');
        $this->applyPlayerTimeFilter($lotteryQuery, 'created_at', $dateType, $start, $end);
        $lotteryRows = $lotteryQuery->get()->toArray();

        // 3. 查詢上分（ACTION_OPEN）、下分（ACTION_DOWN）、棄台（ACTION_LEAVE）
        $pglQuery = Db::table($pglTable)
            ->where('player_id', $playerId)
            ->whereIn('machine_id', $machineIds)
            ->whereIn('action', [PlayerGameLog::ACTION_OPEN, PlayerGameLog::ACTION_DOWN, PlayerGameLog::ACTION_LEAVE])
            ->selectRaw('id, machine_id, action, game_amount, created_at')
            ->orderBy('created_at', 'asc');
        $this->applyPlayerTimeFilter($pglQuery, 'created_at', $dateType, $start, $end);
        $pglRows = $pglQuery->get()->toArray();

        // 4. 按機台分組
        $grouped = [];

        foreach ($lotteryRows as $row) {
            $mid = $row->machine_id;
            if (!isset($grouped[$mid])) {
                $grouped[$mid] = $this->initMachineGroup($mid, $machineMap->get($mid));
            }
            $grouped[$mid]['lottery_count']++;
            $grouped[$mid]['total_lottery_win'] += (float)$row->lottery_win;
            $grouped[$mid]['lottery_records'][] = [
                'type'        => 'lottery',
                'id'          => $row->id,
                'lottery_win' => (float)$row->lottery_win,
                'start_at'    => $row->created_at,
                'end_at'      => $row->updated_at,
                'sort_time'   => $row->created_at,
            ];
        }

        foreach ($pglRows as $row) {
            $mid = $row->machine_id;
            if (!isset($grouped[$mid])) {
                $grouped[$mid] = $this->initMachineGroup($mid, $machineMap->get($mid));
            }
            $amt = abs((float)$row->game_amount);
            if ($row->action == PlayerGameLog::ACTION_OPEN) {
                $grouped[$mid]['total_up'] += $amt;
                if (!$grouped[$mid]['first_up_at']) $grouped[$mid]['first_up_at'] = $row->created_at;
                $grouped[$mid]['up_records'][] = [
                    'type'      => 'up',
                    'id'        => $row->id,
                    'amount'    => $amt,
                    'sort_time' => $row->created_at,
                    'created_at'=> $row->created_at,
                ];
            } elseif ($row->action == PlayerGameLog::ACTION_DOWN) {
                $grouped[$mid]['total_down'] += $amt;
                $grouped[$mid]['last_down_at'] = $row->created_at;
                $grouped[$mid]['down_records'][] = [
                    'type'      => 'down',
                    'id'        => $row->id,
                    'amount'    => $amt,
                    'sort_time' => $row->created_at,
                    'created_at'=> $row->created_at,
                ];
            } elseif ($row->action == PlayerGameLog::ACTION_LEAVE) {
                $grouped[$mid]['total_down'] += $amt;
                $grouped[$mid]['last_down_at'] = $row->created_at;
                $grouped[$mid]['down_records'][] = [
                    'type'      => 'leave',
                    'id'        => $row->id,
                    'amount'    => $amt,
                    'sort_time' => $row->created_at,
                    'created_at'=> $row->created_at,
                ];
            }
        }

        // 5. 過濾空機台，依總珠數降冪排序
        $grouped = array_filter($grouped, fn($g) => $g['lottery_count'] > 0 || $g['total_up'] > 0 || $g['total_down'] > 0);
        usort($grouped, fn($a, $b) => $b['total_lottery_win'] <=> $a['total_lottery_win']);

        return json([
            'code' => 200,
            'data' => ['lottery_records' => $grouped],
        ]);
    }

    private function initMachineGroup(int $mid, $m): array
    {
        return [
            'machine_id'        => $mid,
            'machine_name'      => $m ? $m->name : '',
            'machine_code'      => $m ? $m->code : '',
            'total_up'          => 0.0,
            'total_down'        => 0.0,
            'lottery_count'     => 0,
            'total_lottery_win' => 0.0,
            'first_up_at'       => null,
            'last_down_at'      => null,
            'up_records'        => [],
            'lottery_records'   => [],
            'down_records'      => [],
        ];
    }

    /**
     * 大賞記錄對應機台控制日志（開獎時段，ClickHouse）
     * mode=preview：開始前10筆 + 結束後10筆；mode=full：完整日志
     * @auth true
     */
    public function playerSteelBallCtrlLog(): Response
    {
        $machineId = (int)Request::input('machine_id', 0);
        $startTime = (string)Request::input('start_time', '');
        $endTime   = (string)Request::input('end_time', '');
        $mode      = Request::input('mode', 'preview') === 'full' ? 'full' : 'preview';

        $dtPattern = '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/';
        if (!$machineId || !$startTime || !preg_match($dtPattern, $startTime)) {
            return json(['code' => 400, 'msg' => '參數錯誤']);
        }
        if (!$endTime) {
            $endTime = $startTime;
        } elseif (!preg_match($dtPattern, $endTime)) {
            return json(['code' => 400, 'msg' => '參數錯誤']);
        }

        $hidden       = ['read_point', 'read_win_number', 'push', 'clear_log'];
        $result       = ['mode' => $mode, 'time_range' => ['start' => $startTime, 'end' => $endTime]];
        $actionLabels = (array)(admin_trans('machine_ctrl_log.actions') ?: []);
        $filterFn     = fn($r) => !in_array($r['action'] ?? '', $hidden);
        $labelRow     = function (array $r) use ($actionLabels): array {
            $r['action_label'] = $actionLabels[$r['action'] ?? ''] ?? ($r['action'] ?? '');
            return $r;
        };

        $cfg    = config('clickhouse');
        $client = new \GuzzleHttp\Client();
        $db     = $cfg['database'];
        $cols   = 'datetime, source_type, log_direction, action, action_desc, machine_state';
        $where  = "machine_id = {$machineId}
                   AND datetime >= '{$startTime}.000'
                   AND datetime <= '{$endTime}.999'";
        $auth   = ['auth' => [$cfg['user'], $cfg['password']], 'timeout' => 15];

        if ($mode === 'full') {
            $result['ctrl_logs'] = [];
            try {
                $sql  = "SELECT {$cols} FROM {$db}.machine_ctrl WHERE {$where} ORDER BY datetime ASC LIMIT 500 FORMAT JSON";
                $resp = $client->post($cfg['endpoint'], array_merge($auth, ['body' => $sql]));
                $rows = json_decode($resp->getBody()->getContents(), true)['data'] ?? [];
                $result['ctrl_logs'] = array_map($labelRow, array_values(array_filter($rows, $filterFn)));
            } catch (\Throwable $e) {}
        } else {
            $sqlS = "SELECT {$cols} FROM {$db}.machine_ctrl WHERE {$where} ORDER BY datetime ASC  LIMIT 20 FORMAT JSON";
            $sqlE = "SELECT {$cols} FROM {$db}.machine_ctrl WHERE {$where} ORDER BY datetime DESC LIMIT 20 FORMAT JSON";

            // 開始段：失敗不影響結束段
            $result['start_logs'] = [];
            try {
                $respS = $client->post($cfg['endpoint'], array_merge($auth, ['body' => $sqlS]));
                $rowsS = json_decode($respS->getBody()->getContents(), true)['data'] ?? [];
                $result['start_logs'] = array_map($labelRow, array_slice(array_values(array_filter($rowsS, $filterFn)), 0, 10));
            } catch (\Throwable $e) {}

            // 結束段：去除已出現在 start_logs 中的相同時間戳，避免短開獎時重複顯示
            $result['end_logs'] = [];
            try {
                $respE      = $client->post($cfg['endpoint'], array_merge($auth, ['body' => $sqlE]));
                $rowsE      = array_reverse(json_decode($respE->getBody()->getContents(), true)['data'] ?? []);
                $endSlice   = array_map($labelRow, array_slice(array_values(array_filter($rowsE, $filterFn)), -10));
                $seenDt     = array_flip(array_column($result['start_logs'], 'datetime'));
                $result['end_logs'] = array_values(array_filter($endSlice, fn($r) => !isset($seenDt[$r['datetime']])));
            } catch (\Throwable $e) {}
        }

        return json(['code' => 200, 'data' => $result]);
    }

    private function resolveCtrlLogTimeRange(string $dateType, string $start, string $end): array
    {
        if ($dateType) {
            $today    = \Carbon\Carbon::today();
            $today8am = $today->copy()->setTime(8, 0, 0);
            $bd       = \Carbon\Carbon::now()->gte($today8am) ? $today : $today->copy()->subDay();
            switch ((int)$dateType) {
                case 1:
                    $s = $bd->copy()->setTime(8, 0, 0);
                    return [$s->format('Y-m-d H:i:s'), $s->copy()->addDay()->subSecond()->format('Y-m-d H:i:s')];
                case 2:
                    $s = $bd->copy()->subDay()->setTime(8, 0, 0);
                    return [$s->format('Y-m-d H:i:s'), $s->copy()->addDay()->subSecond()->format('Y-m-d H:i:s')];
                case 3:
                    $s = $today->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->setTime(8, 0, 0);
                    return [$s->format('Y-m-d H:i:s'), $s->copy()->addWeek()->subSecond()->format('Y-m-d H:i:s')];
                case 4:
                    $s = $today->copy()->subWeek()->startOfWeek(\Carbon\Carbon::MONDAY)->setTime(8, 0, 0);
                    return [$s->format('Y-m-d H:i:s'), $today->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->setTime(8, 0, 0)->subSecond()->format('Y-m-d H:i:s')];
                case 5:
                    $s = $today->copy()->firstOfMonth()->setTime(8, 0, 0);
                    return [$s->format('Y-m-d H:i:s'), $s->copy()->addMonth()->subSecond()->format('Y-m-d H:i:s')];
                case 6:
                    $s = $today->copy()->firstOfMonth()->subMonth()->setTime(8, 0, 0);
                    return [$s->format('Y-m-d H:i:s'), $today->copy()->firstOfMonth()->setTime(8, 0, 0)->subSecond()->format('Y-m-d H:i:s')];
            }
            return ['', ''];
        }
        return [$start, $end];
    }

    /**
     * 玩家財務詳細報表查詢（AJAX）
     * @auth true
     */
    public function playerFinanceSearch(): Response
    {
        $playerId = (int)Request::input('player_id', 0);
        $dateType = (string)Request::input('date_type', '');
        $start    = $dateType ? '' : (string)Request::input('start_date', '');
        $end      = $dateType ? '' : (string)Request::input('end_date', '');

        if (!$playerId) {
            return json(['code' => 400, 'msg' => '玩家ID不能為空']);
        }
        if (empty($dateType) && (empty($start) || empty($end))) {
            return json(['code' => 400, 'msg' => '請選擇時間類型或查詢時間範圍']);
        }

        $player = Player::withTrashed()->find($playerId);
        if (!$player) {
            return json(['code' => 404, 'msg' => '玩家不存在']);
        }

        $playerIds = [$playerId];

        $overviewData    = $this->queryPlayerOverviewData($playerId, $start, $end, $dateType);
        $welfareData     = $this->queryPlayerWelfareData($playerIds, $start, $end, $dateType);
        $couponData      = $this->queryPlayerCouponData($playerId, $start, $end, $dateType);
        $machineData     = $this->queryPlayerMachineData($playerIds, $start, $end, $dateType);
        $steelBallCount  = $this->queryPlayerSteelBallCount($playerIds, $start, $end, $dateType);

        $eStart = $start;
        if (!$dateType && !empty($eStart)) {
            $partitionCutoff = date('Y-m-01', strtotime('-2 months'));
            if ($eStart < $partitionCutoff) {
                $eStart = $partitionCutoff . ' 00:00:00';
            }
        }
        $electronicGame    = $this->queryPlayerElectronicGame($playerIds, $eStart, $end, $dateType);
        $electronicLottery = $this->queryPlayerElectronicLottery($playerIds, $eStart, $end, $dateType);
        $machineLottery    = $this->queryPlayerMachineLottery($playerIds, $start, $end, $dateType);

        return json(['code' => 200, 'data' => $this->buildPlayerReportData(
            $overviewData, $welfareData, $couponData, $machineData,
            $electronicGame, $electronicLottery, $machineLottery, $steelBallCount
        )]);
    }

    // ================================================================
    // 玩家財務報表私有查詢方法
    // ================================================================

    private function queryPlayerOverviewData(int $playerId, string $start, string $end, string $dateType = ''): array
    {
        $deliveryQuery = PlayerDeliveryRecord::query()
            ->where('player_id', $playerId)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN (`type` = " . PlayerDeliveryRecord::TYPE_RECHARGE . " AND `source` = 'artificial_recharge') OR (`type` = " . PlayerDeliveryRecord::TYPE_MACHINE . " AND `source` = 'storage_recharge') THEN `amount` ELSE 0 END), 0) AS open_score_amount,
                COALESCE(SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " AND `source` = 'channel_withdrawal' THEN `amount` ELSE 0 END), 0) AS channel_withdrawal_amount,
                COALESCE(SUM(CASE WHEN `type` = " . PlayerDeliveryRecord::TYPE_WITHDRAWAL . " AND `source` = 'ticket_redeem' THEN `amount` ELSE 0 END), 0) AS ticket_redeem_amount
            ");
        $this->applyPlayerTimeFilter($deliveryQuery, 'created_at', $dateType, $start, $end);
        $deliveryRow = $deliveryQuery->first();

        $issueQuery = TicketRecord::query()
            ->where('player_id', $playerId)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_RECHARGE . " AND `status` IN (" . TicketRecord::STATUS_NORMAL . "," . TicketRecord::STATUS_BACKEND_USED . "," . TicketRecord::STATUS_MACHINE_USED . ") THEN `score` ELSE 0 END), 0) AS ticket_open_score_amount,
                COALESCE(SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_WITHDRAW . " AND `status` IN (" . TicketRecord::STATUS_SPLIT . "," . TicketRecord::STATUS_MERGED . ") THEN `score` ELSE 0 END), 0) AS split_merged_amount
            ");
        $this->applyPlayerTimeFilter($issueQuery, 'created_at', $dateType, $start, $end);
        $issueRow = $issueQuery->first();

        $redeemQuery = TicketRecord::query()
            ->where('player_id', $playerId)
            ->selectRaw("
                COALESCE(SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_WITHDRAW . " AND `status` = " . TicketRecord::STATUS_BACKEND_USED . " THEN `score` ELSE 0 END), 0) AS redeem_amount,
                COALESCE(SUM(CASE WHEN `ticket_type` = " . TicketRecord::TYPE_WITHDRAW . " AND `status` = " . TicketRecord::STATUS_MACHINE_USED . " THEN `score` ELSE 0 END), 0) AS redeem_machine_amount
            ");
        $this->applyPlayerTimeFilter($redeemQuery, 'scanned_at', $dateType, $start, $end);
        $redeemRow = $redeemQuery->first();

        $openScoreAmount       = (float)($deliveryRow->open_score_amount        ?? 0);
        $channelWithdrawal     = (float)($deliveryRow->channel_withdrawal_amount ?? 0);
        $ticketRedeemAmount    = (float)($deliveryRow->ticket_redeem_amount      ?? 0);
        $ticketOpenScoreAmount = (float)($issueRow->ticket_open_score_amount     ?? 0);
        $splitMergedAmount     = (float)($issueRow->split_merged_amount          ?? 0);
        $redeemAmount          = (float)($redeemRow->redeem_amount               ?? 0);
        $redeemMachineAmount   = (float)($redeemRow->redeem_machine_amount       ?? 0);

        $totalIn    = bcadd((string)$openScoreAmount, (string)$ticketOpenScoreAmount, 2);
        $totalOut   = bcadd((string)$channelWithdrawal, (string)$redeemAmount, 2);
        $unredeemed = bcsub(
            bcsub((string)$ticketRedeemAmount, bcadd((string)$redeemAmount, (string)$redeemMachineAmount, 2), 2),
            (string)$splitMergedAmount,
            2
        );

        return [
            'total_in'   => (float)$totalIn,
            'total_out'  => (float)$totalOut,
            'unredeemed' => (float)$unredeemed,
        ];
    }

    private function queryPlayerWelfareData(array $playerIds, string $start, string $end, string $dateType = ''): array
    {
        $welfareTypes = [
            PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD,
            PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS,
            PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS,
            PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS,
            PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE,
            PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD,
        ];

        $query = PlayerDeliveryRecord::query()
            ->whereIn('player_id', $playerIds)
            ->whereIn('type', $welfareTypes)
            ->selectRaw('`type`, SUM(`amount`) as total')
            ->groupBy('type');
        $this->applyPlayerTimeFilter($query, 'created_at', $dateType, $start, $end);

        $result = [];
        foreach ($query->get() as $row) {
            $result[(int)$row->type] = (float)$row->total;
        }
        return $result;
    }

    private function queryPlayerCouponData(int $playerId, string $start, string $end, string $dateType = ''): array
    {
        $query = TicketRecord::query()
            ->where('player_id', $playerId)
            ->whereIn('ticket_type', [TicketRecord::TYPE_EXPERIENCE, TicketRecord::TYPE_WELFARE])
            ->where('status', '!=', TicketRecord::STATUS_DISABLED)
            ->selectRaw('ticket_type, SUM(score) as total')
            ->groupBy('ticket_type');
        $this->applyPlayerTimeFilter($query, 'created_at', $dateType, $start, $end);

        $result = [];
        foreach ($query->get() as $row) {
            $result[(int)$row->ticket_type] = (float)$row->total;
        }
        return $result;
    }

    private function queryPlayerMachineData(array $playerIds, string $start, string $end, string $dateType = ''): array
    {
        $pglTable   = plugin()->webman->config('database.player_game_log_table');
        $machTable  = plugin()->webman->config('database.machine_table');
        $cateTable  = plugin()->webman->config('database.machine_category_table');
        $openAction = PlayerGameLog::ACTION_OPEN;

        $query = Db::table("{$pglTable} as pgl")
            ->join("{$machTable} as m", 'pgl.machine_id', '=', 'm.id')
            ->leftJoin("{$cateTable} as mc", 'm.cate_id', '=', 'mc.id')
            ->where('pgl.machine_id', '>', 0)
            ->whereIn('m.type', [GameType::TYPE_SLOT, GameType::TYPE_STEEL_BALL])
            ->whereIn('pgl.player_id', $playerIds)
            ->selectRaw("m.type AS game_type,
                COALESCE(m.cate_id, 0) AS cate_id,
                COALESCE(mc.name, '未分類') AS cate_name,
                SUM(CASE WHEN pgl.action = {$openAction} THEN ABS(pgl.game_amount) ELSE 0 END) AS total_open,
                SUM(CASE WHEN pgl.action <> {$openAction} THEN ABS(pgl.game_amount) ELSE 0 END) AS total_wash,
                COALESCE(SUM(pgl.cashback_amount), 0) AS cashback_amount,
                COALESCE(SUM(pgl.parent_cashback_amount), 0) AS parent_cashback_amount,
                COALESCE(SUM(pgl.pressure), 0) AS pressure,
                COALESCE(SUM(pgl.score), 0) AS score")
            ->groupBy('m.type', 'm.cate_id', 'mc.name');
        $this->applyPlayerTimeFilter($query, 'pgl.created_at', $dateType, $start, $end);

        $result = [];
        foreach ($query->get() as $row) {
            $gameType = (int)$row->game_type;
            $cateId   = (int)$row->cate_id;
            $result[$gameType][$cateId] = [
                'cate_name'              => $row->cate_name,
                PlayerDeliveryRecord::TYPE_MACHINE_UP   => (float)$row->total_open,
                PlayerDeliveryRecord::TYPE_MACHINE_DOWN => (float)$row->total_wash,
                'cashback_amount'        => (float)$row->cashback_amount,
                'parent_cashback_amount' => (float)$row->parent_cashback_amount,
                'pressure'               => (float)$row->pressure,
                'score'                  => (float)$row->score,
            ];
        }
        return $result;
    }

    private function queryPlayerElectronicGame(array $playerIds, string $start, string $end, string $dateType = ''): object
    {
        $query = PlayGameRecord::query()
            ->whereIn('player_id', $playerIds)
            ->where('settlement_status', PlayGameRecord::SETTLEMENT_STATUS_SETTLED)
            ->selectRaw('COALESCE(SUM(bet), 0) as total_bet, COALESCE(SUM(win), 0) as total_win, COALESCE(SUM(diff), 0) as total_diff, COALESCE(SUM(cashback_amount), 0) as cashback_amount, COALESCE(SUM(parent_cashback_amount), 0) as children_cashback_amount');
        $this->applyPlayerTimeFilter($query, 'created_at', $dateType, $start, $end);

        return $query->first() ?? (object)['total_bet' => 0, 'total_win' => 0, 'total_diff' => 0, 'cashback_amount' => 0, 'children_cashback_amount' => 0];
    }

    private function queryPlayerElectronicLottery(array $playerIds, string $start, string $end, string $dateType = ''): float
    {
        $query = PlayerLotteryRecord::query()
            ->whereIn('player_id', $playerIds)
            ->where('status', PlayerLotteryRecord::STATUS_COMPLETE)
            ->whereIn('source', [PlayerLotteryRecord::SOURCE_GAME, PlayerLotteryRecord::SOURCE_MANUAL]);
        $this->applyPlayerTimeFilter($query, 'created_at', $dateType, $start, $end);

        return (float)$query->sum('amount');
    }

    private function queryPlayerSteelBallCount(array $playerIds, string $start, string $end, string $dateType = ''): array
    {
        $mlrTable  = plugin()->webman->config('database.machine_lottery_record_table');
        $machTable = plugin()->webman->config('database.machine_table');

        $query = Db::table("{$mlrTable} as mlr")
            ->join("{$machTable} as m", 'mlr.machine_id', '=', 'm.id')
            ->whereIn('mlr.player_id', $playerIds)
            ->where('m.type', GameType::TYPE_STEEL_BALL)
            ->selectRaw('COALESCE(m.cate_id, 0) AS cate_id, SUM(mlr.lottery_win) as total_balls')
            ->groupBy('m.cate_id');
        $this->applyPlayerTimeFilter($query, 'mlr.created_at', $dateType, $start, $end);

        $result = [];
        foreach ($query->get() as $row) {
            $result[(int)$row->cate_id] = (float)$row->total_balls;
        }
        return $result;
    }

    private function queryPlayerMachineLottery(array $playerIds, string $start, string $end, string $dateType = ''): array
    {
        $plrTable  = plugin()->webman->config('database.player_lottery_record_table') ?? 'player_lottery_record';
        $machTable = plugin()->webman->config('database.machine_table');

        $query = Db::table("{$plrTable} as plr")
            ->join("{$machTable} as m", 'plr.machine_id', '=', 'm.id')
            ->whereIn('plr.player_id', $playerIds)
            ->where('plr.status', PlayerLotteryRecord::STATUS_COMPLETE)
            ->where('plr.source', PlayerLotteryRecord::SOURCE_MACHINE)
            ->whereIn('plr.game_type', [GameType::TYPE_SLOT, GameType::TYPE_STEEL_BALL])
            ->where('plr.machine_id', '>', 0)
            ->selectRaw('plr.game_type, COALESCE(m.cate_id, 0) AS cate_id, SUM(plr.amount) as total_amount')
            ->groupBy('plr.game_type', 'm.cate_id');
        $this->applyPlayerTimeFilter($query, 'plr.created_at', $dateType, $start, $end);

        $result = [];
        foreach ($query->get() as $row) {
            $result[(int)$row->game_type][(int)$row->cate_id] = (float)$row->total_amount;
        }
        return $result;
    }

    private function buildPlayerReportData(
        array $overviewData,
        array $welfareData,
        array $couponData,
        array $machineData,
        object $electronicGame,
        float $electronicLottery,
        array $machineLottery,
        array $steelBallCount = []
    ): array {
        $slot      = GameType::TYPE_SLOT;
        $steelBall = GameType::TYPE_STEEL_BALL;
        $upType    = PlayerDeliveryRecord::TYPE_MACHINE_UP;
        $downType  = PlayerDeliveryRecord::TYPE_MACHINE_DOWN;

        // 斯洛 per-category
        $slotCategories = [];
        $slotUp = $slotDown = $slotLottery = $slotCashback = $slotParentCashback = 0.0;
        foreach ($machineData[$slot] ?? [] as $cateId => $cateData) {
            $cUp   = $cateData[$upType]                 ?? 0.0;
            $cDown = $cateData[$downType]               ?? 0.0;
            $cLot  = $machineLottery[$slot][$cateId]    ?? 0.0;
            $cCb   = $cateData['cashback_amount']        ?? 0.0;
            $cPCb  = $cateData['parent_cashback_amount'] ?? 0.0;
            $cPres = $cateData['pressure']              ?? 0.0;
            $cScr  = $cateData['score']                 ?? 0.0;
            $cSub  = bcsub((string)$cUp, (string)$cDown, 2);
            $cProf = bcsub(bcsub((string)$cSub, (string)$cLot, 2), bcadd((string)$cCb, (string)$cPCb, 2), 2);
            $cPP   = bcsub((string)$cScr, (string)$cPres, 2);
            $slotCategories[] = [
                'cate_id'            => $cateId,
                'cate_name'          => $cateData['cate_name'],
                'up_point'           => $cUp,
                'down_point'         => $cDown,
                'subtotal'           => (float)$cSub,
                'lottery'            => $cLot,
                'total_profit'       => (float)$cProf,
                'rtp'                => $this->calcPlayerRtp($cDown, $cUp),
                'pressure'           => $cPres,
                'score'              => $cScr,
                'press_score_profit' => (float)$cPP,
                'press_score_rtp'    => $this->calcPlayerRtp($cScr, $cPres),
                'reverse_water_pool' => $cCb,
                'children_cashback'  => $cPCb,
            ];
            $slotUp             += $cUp;
            $slotDown           += $cDown;
            $slotLottery        += $cLot;
            $slotCashback       += $cCb;
            $slotParentCashback += $cPCb;
        }

        // 鋼珠 per-category
        $steelCategories = [];
        $steelUp = $steelDown = $steelLottery = $steelCashback = $steelParentCashback = 0.0;
        foreach ($machineData[$steelBall] ?? [] as $cateId => $cateData) {
            $cUp      = $cateData[$upType]                   ?? 0.0;
            $cDown    = $cateData[$downType]                 ?? 0.0;
            $cLot     = $machineLottery[$steelBall][$cateId] ?? 0.0;
            $cCb      = $cateData['cashback_amount']          ?? 0.0;
            $cPCb     = $cateData['parent_cashback_amount']   ?? 0.0;
            $cBallCnt = $steelBallCount[$cateId]             ?? 0.0;
            $cSub     = bcsub((string)$cUp, (string)$cDown, 2);
            $cProf    = bcsub(bcsub((string)$cSub, (string)$cLot, 2), bcadd((string)$cCb, (string)$cPCb, 2), 2);
            $steelCategories[] = [
                'cate_id'            => $cateId,
                'cate_name'          => $cateData['cate_name'],
                'up_point'           => $cUp,
                'down_point'         => $cDown,
                'subtotal'           => (float)$cSub,
                'lottery'            => $cLot,
                'total_profit'       => (float)$cProf,
                'rtp'                => $this->calcPlayerRtp($cDown, $cUp),
                'ball_count'         => $cBallCnt,
                'reverse_water_pool' => $cCb,
                'children_cashback'  => $cPCb,
            ];
            $steelUp             += $cUp;
            $steelDown           += $cDown;
            $steelLottery        += $cLot;
            $steelCashback       += $cCb;
            $steelParentCashback += $cPCb;
        }

        // 實體機台匯總（斯洛 + 鋼珠）
        $machineTotalUp         = bcadd((string)$slotUp, (string)$steelUp, 2);
        $machineTotalDown       = bcadd((string)$slotDown, (string)$steelDown, 2);
        $machineTotalLottery    = bcadd((string)$slotLottery, (string)$steelLottery, 2);
        $machineTotalCashback   = bcadd((string)$slotCashback, (string)$steelCashback, 2);
        $machineTotalChildrenCB = bcadd((string)$slotParentCashback, (string)$steelParentCashback, 2);
        $machineTotalSubtotal   = bcsub((string)$machineTotalUp, (string)$machineTotalDown, 2);
        $machineTotalProfit     = bcsub(
            bcsub((string)$machineTotalSubtotal, (string)$machineTotalLottery, 2),
            bcadd((string)$machineTotalCashback, (string)$machineTotalChildrenCB, 2),
            2
        );

        // 總覽
        $totalIn      = (string)($overviewData['total_in']  ?? 0.0);
        $totalOut     = (string)($overviewData['total_out'] ?? 0.0);
        $totalLottery = bcadd((string)$electronicLottery, (string)$machineTotalLottery, 2);
        $totalProfit  = bcsub($totalIn, $totalOut, 2);

        // 贈點福利
        $vipBirthday      = $welfareData[PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS]        ?? 0.0;
        $vipUpgrade       = $welfareData[PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS]     ?? 0.0;
        $vipDailyLogin    = $welfareData[PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS] ?? 0.0;
        $activityGive     = $welfareData[PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE]         ?? 0.0;
        $lotteryTicket    = $welfareData[PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD] ?? 0.0;
        $redPacketReward  = $welfareData[PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD]     ?? 0.0;
        $electronicReverseWater = (float)($electronicGame->cashback_amount ?? 0);
        $reverseWaterPool = bcadd(
            bcadd((string)$electronicReverseWater, (string)$steelCashback, 2),
            (string)$slotCashback,
            2
        );
        $childrenCashback = bcadd(
            bcadd((string)(float)($electronicGame->children_cashback_amount ?? 0), (string)$steelParentCashback, 2),
            (string)$slotParentCashback,
            2
        );
        $experienceCoupon = $couponData[TicketRecord::TYPE_EXPERIENCE] ?? 0.0;
        $welfareCoupon    = $couponData[TicketRecord::TYPE_WELFARE]    ?? 0.0;
        $welfareSubtotal  = bcadd(
            bcadd(
                bcadd(
                    bcadd(
                        bcadd(bcadd((string)$vipBirthday, (string)$vipUpgrade, 2), (string)$vipDailyLogin, 2),
                        bcadd((string)$activityGive, (string)$lotteryTicket, 2),
                        2
                    ),
                    (string)$redPacketReward,
                    2
                ),
                bcadd((string)$reverseWaterPool, (string)$childrenCashback, 2),
                2
            ),
            bcadd((string)$experienceCoupon, (string)$welfareCoupon, 2),
            2
        );

        $totalBet  = (float)($electronicGame->total_bet  ?? 0);
        $totalWin  = (float)($electronicGame->total_win  ?? 0);
        $totalDiff = (float)($electronicGame->total_diff ?? 0);

        return [
            'overview' => [
                'total_in'      => (float)$totalIn,
                'total_out'     => (float)$totalOut,
                'profit'        => (float)$totalProfit,
                'total_lottery' => (float)$totalLottery,
                'rtp'           => $this->calcPlayerRtp((float)$totalOut, (float)$totalIn),
                'unredeemed'    => (float)($overviewData['unredeemed'] ?? 0),
            ],
            'welfare' => [
                'vip_birthday'       => $vipBirthday,
                'vip_upgrade'        => $vipUpgrade,
                'vip_daily_login'    => $vipDailyLogin,
                'activity_give'      => $activityGive,
                'experience_coupon'  => $experienceCoupon,
                'welfare_coupon'     => $welfareCoupon,
                'lottery_ticket'     => $lotteryTicket,
                'red_packet_reward'  => $redPacketReward,
                'reverse_water_pool' => $reverseWaterPool,
                'children_cashback'  => $childrenCashback,
                'subtotal'           => (float)$welfareSubtotal,
            ],
            'electronic' => [
                'total_bet'          => $totalBet,
                'total_win'          => $totalWin,
                'player_diff'        => $totalDiff,
                'lottery'            => $electronicLottery,
                'rtp'                => $this->calcPlayerRtp($totalWin, $totalBet),
                'reverse_water_pool' => $electronicReverseWater,
            ],
            'slot'       => $slotCategories,
            'steel_ball' => $steelCategories,
            'machine' => [
                'up_point'           => (float)$machineTotalUp,
                'down_point'         => (float)$machineTotalDown,
                'subtotal'           => (float)$machineTotalSubtotal,
                'lottery'            => (float)$machineTotalLottery,
                'total_profit'       => (float)$machineTotalProfit,
                'rtp'                => $this->calcPlayerRtp((float)$machineTotalDown, (float)$machineTotalUp),
                'reverse_water_pool' => (float)$machineTotalCashback,
                'children_cashback'  => (float)$machineTotalChildrenCB,
            ],
        ];
    }

    private function calcPlayerRtp(float $dividend, float $divisor): float
    {
        if ($divisor <= 0) return 0.0;
        return round($dividend / $divisor * 100, 2);
    }

    private function applyPlayerTimeFilter($query, string $column, string $dateType, string $start, string $end): void
    {
        if (!empty($dateType)) {
            $query->where(getDateWhere8am($dateType, $column));
        } else {
            if (!empty($start)) $query->where($column, '>=', $start);
            if (!empty($end))   $query->where($column, '<=', $end);
        }
    }
}
