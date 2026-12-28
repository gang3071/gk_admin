<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\LotteryTicketActivity;
use addons\webman\model\LotteryTicketRecord;
use addons\webman\model\LotteryTicketWagerScope;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\detail\Detail;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\support\Request;

/**
 * 店家后台-摸奖券活动管理
 * @group store
 */
class StoreLotteryTicketActivityController
{
    /**
     * 摸奖券活动列表
     * @auth true
     * @group store
     * @return Grid
     */
    public function index(): Grid
    {
        return Grid::create(new LotteryTicketActivity(), function (Grid $grid) {
            // 获取当前店家管理员信息
            $admin = Admin::user();
            $departmentId = $admin->department_id;

            // 数据权限过滤：只显示当前店家所属渠道的活动
            $grid->model()->where('department_id', $departmentId);

            // 打码范围过滤：只显示参与门店覆盖本店的活动（无参与门店范围 = 全部门店，存量兜底）
            self::applyStoreVisibility($grid->model(), (int)$admin->id);

            $grid->title(admin_trans('lottery_ticket.title.main'));
            $grid->bordered(true);
            $grid->autoHeight();

            // 获取筛选条件
            $requestFilter = Request::input('ex_admin_filter', []);

            // 筛选条件
            if (!empty($requestFilter['activity_name'])) {
                $grid->model()->where('name', 'like', '%' . $requestFilter['activity_name'] . '%');
            }
            if (isset($requestFilter['status']) && $requestFilter['status'] !== '') {
                $grid->model()->where('status', $requestFilter['status']);
            }
            if (!empty($requestFilter['start_time'])) {
                $grid->model()->where('start_time', '>=', $requestFilter['start_time']);
            }
            if (!empty($requestFilter['end_time'])) {
                $grid->model()->where('end_time', '<=', $requestFilter['end_time']);
            }

            // 排序
            $grid->model()->orderBy('created_at', 'desc');

            // 列定义
            $grid->column('id', admin_trans('lottery_ticket.fields.id'))
                ->width(80)->align('center')->fixed(true);

            $grid->column('name', admin_trans('lottery_ticket.fields.activity_name'))
                ->width(200)->align('left')->fixed(true);

            $grid->column('start_time', admin_trans('lottery_ticket.fields.start_time'))
                ->width(160)->align('center');

            $grid->column('end_time', admin_trans('lottery_ticket.fields.end_time'))
                ->width(160)->align('center');

            $grid->column('status', admin_trans('lottery_ticket.fields.status'))
                ->width(100)->align('center')
                ->display(function ($val) {
                    $statusMap = [
                        LotteryTicketActivity::STATUS_NOT_STARTED => ['text' => admin_trans('lottery_ticket.status.not_started'), 'color' => 'default'],
                        LotteryTicketActivity::STATUS_ONGOING => ['text' => admin_trans('lottery_ticket.status.ongoing'), 'color' => 'processing'],
                        LotteryTicketActivity::STATUS_PENDING_DRAW => ['text' => admin_trans('lottery_ticket.status.pending_draw'), 'color' => 'warning'],  // ⭐ 新增
                        LotteryTicketActivity::STATUS_DRAWING => ['text' => admin_trans('lottery_ticket.status.drawing'), 'color' => 'purple'],  // ⭐ 新增
                        LotteryTicketActivity::STATUS_ENDED => ['text' => admin_trans('lottery_ticket.status.ended'), 'color' => 'success'],
                        LotteryTicketActivity::STATUS_CLOSED => ['text' => admin_trans('lottery_ticket.status.closed'), 'color' => 'error'],
                    ];
                    $config = $statusMap[$val] ?? ['text' => $val, 'color' => 'default'];
                    return Tag::create($config['text'])->color($config['color']);
                });

            // ⭐ 已发最大券号 - 当前已发放的最大券号（如：000123）
            $grid->column('max_ticket_no', admin_trans('lottery_ticket.fields.max_ticket_no'))
                ->width(120)->align('center')
                ->display(function ($val, LotteryTicketActivity $data) {
                    // 查询当前活动的最大券号（从 lottery_ticket 表中查询）
                    $maxTicket = \addons\webman\model\LotteryTicket::where('activity_id', $data->id)
                        ->orderBy('ticket_no', 'desc')
                        ->value('ticket_no');

                    if ($maxTicket) {
                        // ✅ 保留6位格式显示（如：000123）
                        return Tag::create($maxTicket)->color('blue');
                    } else {
                        return Tag::create('000000')->color('default');
                    }
                });

            // ⭐ 已派奖数量 - 统计已发放的中奖记录
            $grid->column('pending_count', admin_trans('lottery_ticket.fields.pending_count'))
                ->width(100)->align('center')
                ->display(function ($val, LotteryTicketActivity $data) {
                    // 统计已发放的有奖金记录（排除未中奖和0元奖）
                    $count = LotteryTicketRecord::where('activity_id', $data->id)
                        ->where('status', LotteryTicketRecord::STATUS_CLAIMED)
                        ->where('prize_type', '!=', LotteryTicketRecord::PRIZE_TYPE_EMPTY)
                        ->where('prize_amount', '>', 0)
                        ->count();
                    return $count > 0 ? Tag::create($count)->color('success') : Tag::create('0')->color('default');
                });

            $grid->column('created_at', admin_trans('lottery_ticket.fields.created_at'))
                ->width(160)->align('center');

            // 筛选器
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('activity_name')
                    ->placeholder(admin_trans('lottery_ticket.fields.activity_name'));

                $filter->eq()->select('status')
                    ->placeholder(admin_trans('lottery_ticket.fields.status'))
                    ->options([
                        LotteryTicketActivity::STATUS_NOT_STARTED => admin_trans('lottery_ticket.status.not_started'),
                        LotteryTicketActivity::STATUS_ONGOING => admin_trans('lottery_ticket.status.ongoing'),
                        LotteryTicketActivity::STATUS_PENDING_DRAW => admin_trans('lottery_ticket.status.pending_draw'),  // ⭐ 新增
                        LotteryTicketActivity::STATUS_DRAWING => admin_trans('lottery_ticket.status.drawing'),  // ⭐ 新增
                        LotteryTicketActivity::STATUS_ENDED => admin_trans('lottery_ticket.status.ended'),
                        LotteryTicketActivity::STATUS_CLOSED => admin_trans('lottery_ticket.status.closed'),
                    ]);

                $filter->form()->dateRange('start_time', 'end_time', admin_trans('lottery_ticket.filter.time_range'))
                    ->placeholder([
                        admin_trans('lottery_ticket.fields.start_time'),
                        admin_trans('lottery_ticket.fields.end_time')
                    ]);
            });
            $grid->expandFilter(false);

            // 店家后台只读：隐藏删除和选择
            $grid->hideDelete();
            $grid->hideSelection();

            // 操作栏 - 只显示查看按钮
            $grid->actions(function (Actions $actions, LotteryTicketActivity $data) {
                $actions->prepend(
                    Button::create(admin_trans('lottery_ticket.action.view_detail'))
                        ->type('link')
                        ->size('small')
                        ->modal(['addons-webman-controller-StoreLotteryTicketActivityController', 'getActivityDetail'], ['id' => $data->id])
                        ->width('800px')
                );

                $actions->hideEdit();
                $actions->hideDel();
            });
        });
    }

    /**
     * 获取活动详情（抽屉显示）
     * @auth true
     * @group store
     * @return Detail
     */
    public function getActivityDetail(int $id): Detail
    {
        $activity = LotteryTicketActivity::with(['prizeLevels', 'vipConfigs.vipLevel'])->find($id);

        if (!$activity) {
            throw new \Exception(admin_trans('lottery_ticket.message.activity_not_found'));
        }

        // 检查权限
        if ($activity->department_id != Admin::user()->department_id) {
            throw new \Exception(admin_trans('common.no_permission'));
        }

        // 打码范围：参与门店未覆盖本店的活动不可见（与列表口径一致）
        if (!self::applyStoreVisibility(LotteryTicketActivity::where('id', $id), (int)Admin::user()->id)->exists()) {
            throw new \Exception(admin_trans('common.no_permission'));
        }

        return Detail::create($activity, function (Detail $detail) use ($activity) {
            $detail->item('name', admin_trans('lottery_ticket.fields.activity_name'));
            $detail->item('start_time', admin_trans('lottery_ticket.fields.start_time'));
            $detail->item('end_time', admin_trans('lottery_ticket.fields.end_time'));
            $detail->item('status', admin_trans('lottery_ticket.fields.status'))
                ->display(function ($val) use ($activity) {
                    $statusMap = [
                        LotteryTicketActivity::STATUS_NOT_STARTED => admin_trans('lottery_ticket.status.not_started'),
                        LotteryTicketActivity::STATUS_ONGOING => admin_trans('lottery_ticket.status.ongoing'),
                        LotteryTicketActivity::STATUS_PENDING_DRAW => admin_trans('lottery_ticket.status.pending_draw'),  // ⭐ 新增
                        LotteryTicketActivity::STATUS_DRAWING => admin_trans('lottery_ticket.status.drawing'),  // ⭐ 新增
                        LotteryTicketActivity::STATUS_ENDED => admin_trans('lottery_ticket.status.ended'),
                        LotteryTicketActivity::STATUS_CLOSED => admin_trans('lottery_ticket.status.closed'),
                    ];
                    return $statusMap[$val] ?? $val;
                });

            // 奖品等级配置
            $detail->item('prize_config', admin_trans('lottery_ticket.fields.prize_level_config'))
                ->display(function ($val, LotteryTicketActivity $data) {
                    if (!$data->prizeLevels || count($data->prizeLevels) == 0) {
                        return '-';
                    }
                    $lines = [];
                    foreach ($data->prizeLevels->sortBy('level_rank') as $level) {
                        $remaining = $level->prize_count - $level->won_count;
                        $lines[] = $level->level_name . '：NT$' . number_format($level->prize_amount, 2) . '（剩余' . $remaining . '/' . $level->prize_count . '）';
                    }
                    return implode("\n", $lines);
                });

            // VIP打码配置
            $detail->item('vip_bet_config', admin_trans('lottery_ticket.fields.vip_level'))
                ->display(function ($val, LotteryTicketActivity $data) {
                    if (!$data->vipConfigs || count($data->vipConfigs) == 0) {
                        return '-';
                    }
                    $lines = [];
                    foreach ($data->vipConfigs->sortBy('vip_level_id') as $config) {
                        $vipName = $config->vipLevel ? $config->vipLevel->level_name : 'VIP' . $config->vip_level_id;
                        $lines[] = $vipName . '：打码NT$' . number_format($config->bet_amount_required, 2) . ' 获得' . $config->ticket_count . '张券';
                    }
                    return implode("\n", $lines);
                });
        })->bordered()->layout('vertical');
    }

    /**
     * 按打码范围的「参与门店」维度过滤出对本店可见的活动（列表与详情共用同一口径）
     *
     * 与 ChannelLotteryTicketActivityController::checkActivityTimeConflict 的门店集合口径一致：
     * - 无 department scope 记录（存量兜底）→ 覆盖全部门店，可见
     * - 有 department scope → 本店（ref_id = AdminUser.id，门店 type=4）必须命中
     * 打码来源维度（machine_category / game_platform）只决定哪些打码计入门槛，不影响活动可见性。
     *
     * @param \Illuminate\Database\Eloquent\Builder $query LotteryTicketActivity 查询
     * @param int $storeAdminId 本店管理员 ID
     * @return \Illuminate\Database\Eloquent\Builder
     */
    private static function applyStoreVisibility($query, int $storeAdminId)
    {
        return $query->where(function ($q) use ($storeAdminId) {
            $q->whereDoesntHave('wagerScopes', function ($s) {
                    $s->where('scope_type', LotteryTicketWagerScope::TYPE_DEPARTMENT);
                })
                ->orWhereHas('wagerScopes', function ($s) use ($storeAdminId) {
                    $s->where('scope_type', LotteryTicketWagerScope::TYPE_DEPARTMENT)
                        ->where('ref_id', $storeAdminId);
                });
        });
    }
}
