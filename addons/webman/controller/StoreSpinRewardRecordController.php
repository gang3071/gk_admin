<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\MachineCategory;
use addons\webman\model\MachineSpinActivity;
use addons\webman\model\PlayerSpinRewardRecord;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\support\Request;

/**
 * 門店後台 — 轉數獎勵贈送記錄（唯讀）
 * @group store
 */
class StoreSpinRewardRecordController
{
    /**
     * 贈送記錄列表
     * @auth true
     * @group store
     */
    public function index(): Grid
    {
        $admin = Admin::user();
        $categoryNames = MachineCategory::pluck('name', 'id')->toArray();
        $sourceNames = [1 => admin_trans('spin_reward.source.online'), 2 => admin_trans('spin_reward.source.offline')];
        $rewardTypeNames = [
            MachineSpinActivity::REWARD_TYPE_POINTS  => admin_trans('spin_reward.reward_type.points'),
            MachineSpinActivity::REWARD_TYPE_BALANCE => admin_trans('spin_reward.reward_type.balance'),
            MachineSpinActivity::REWARD_TYPE_BOTH    => admin_trans('spin_reward.reward_type.both'),
        ];

        return Grid::create(new PlayerSpinRewardRecord(), function (Grid $grid) use (
            $admin,
            $categoryNames,
            $sourceNames,
            $rewardTypeNames
        ) {
            $grid->model()
                ->with(['player.storeAdmin', 'activity', 'machine.machineLabel'])
                // 只顯示本渠道活動（含已軟刪除活動）、且玩家屬於本門店的記錄
                ->whereIn('activity_id', MachineSpinActivity::withTrashed()
                    ->where('department_id', $admin->department_id)
                    ->select('id'))
                ->whereHas('player', function ($q) use ($admin) {
                    $q->where('store_admin_id', $admin->id);
                })
                ->orderByDesc('id');

            $grid->title(admin_trans('spin_reward.title.records'));
            $grid->bordered(true);
            $grid->autoHeight();

            $filter = Request::input('ex_admin_filter', []);
            if (!empty($filter['player_uuid'])) {
                $uuid = '%' . addcslashes($filter['player_uuid'], '%_\\') . '%';
                $grid->model()->whereHas('player', fn($q) => $q->where('uuid', 'like', $uuid));
            }
            if (!empty($filter['player_name'])) {
                $name = '%' . addcslashes($filter['player_name'], '%_\\') . '%';
                $grid->model()->whereHas('player', fn($q) => $q->where('name', 'like', $name));
            }
            if (!empty($filter['activity_name'])) {
                $name = '%' . addcslashes($filter['activity_name'], '%_\\') . '%';
                $grid->model()->whereHas('activity', fn($q) => $q->where('name', 'like', $name));
            }
            if (!empty($filter['reward_type']) && isset($rewardTypeNames[(int)$filter['reward_type']])) {
                $grid->model()->where('reward_type', (int)$filter['reward_type']);
            }
            if (!empty($filter['created_at_start'])) {
                $grid->model()->where('player_spin_reward_record.created_at', '>=', $filter['created_at_start']);
            }
            if (!empty($filter['created_at_end'])) {
                $grid->model()->where('player_spin_reward_record.created_at', '<=', $filter['created_at_end']);
            }

            $grid->column('id', 'ID')->width(80)->align('center');
            $grid->column('activity.name', admin_trans('spin_reward.record.activity_name'))->width(180);
            $grid->column('player.uuid', admin_trans('spin_reward.record.player_uuid'))->width(150)->align('center')->copy();
            $grid->column('player.name', admin_trans('spin_reward.record.player_name'))->width(110)->align('center');
            $grid->column('machine_info', admin_trans('spin_reward.record.machine'))
                ->width(180)
                ->display(function ($val, PlayerSpinRewardRecord $row) {
                    $m = $row->machine;
                    if (!$m) return '-';
                    $label = $m->machineLabel->name ?? '';
                    return $m->code . ($label ? ' · ' . $label : '');
                });
            $grid->column('machine_cate_info', admin_trans('spin_reward.record.machine_category'))
                ->width(150)->align('center')
                ->display(function ($val, PlayerSpinRewardRecord $row) use ($categoryNames, $sourceNames) {
                    $catId = (int)($row->activity->machine_cate_id ?? 0);
                    $name = $categoryNames[$catId] ?? ('#' . $catId);
                    $source = (int)($row->activity->machine_source ?? 0);
                    return $name . '（' . ($sourceNames[$source] ?? '-') . '）';
                });
            $grid->column('spin_count_trigger', admin_trans('spin_reward.record.spin_count_trigger'))->width(110)->align('center');
            $grid->column('reward_times', admin_trans('spin_reward.record.reward_times'))->width(100)->align('center');
            $grid->column('reward_type', admin_trans('spin_reward.record.reward_type'))
                ->width(120)->align('center')
                ->display(function ($val) use ($rewardTypeNames) {
                    $map = [
                        MachineSpinActivity::REWARD_TYPE_POINTS  => 'blue',
                        MachineSpinActivity::REWARD_TYPE_BALANCE => 'green',
                        MachineSpinActivity::REWARD_TYPE_BOTH    => 'purple',
                    ];
                    return Tag::create($rewardTypeNames[(int)$val] ?? (string)$val)->color($map[(int)$val] ?? 'default');
                });
            $grid->column('reward_points', admin_trans('spin_reward.record.reward_points'))
                ->width(100)->align('center')
                ->display(fn($val) => $val > 0 ? number_format((float)$val, 2) : '-');
            $grid->column('reward_amount', admin_trans('spin_reward.record.reward_amount'))
                ->width(100)->align('center')
                ->display(fn($val) => $val > 0 ? number_format((float)$val, 2) : '-');
            $grid->column('created_at', admin_trans('spin_reward.record.created_at'))->width(160)->align('center');

            $grid->filter(function (Filter $filter) use ($rewardTypeNames) {
                $filter->like()->text('player_uuid')->placeholder(admin_trans('spin_reward.record.player_uuid'));
                $filter->like()->text('player_name')->placeholder(admin_trans('spin_reward.record.player_name'));
                $filter->like()->text('activity_name')->placeholder(admin_trans('spin_reward.record.activity_name'));
                $filter->eq()->select('reward_type')
                    ->placeholder(admin_trans('spin_reward.record.reward_type'))
                    ->options($rewardTypeNames);
                $filter->form()->dateRange('created_at_start', 'created_at_end', admin_trans('spin_reward.record.time_range'))
                    ->placeholder([admin_trans('spin_reward.record.start_time'), admin_trans('spin_reward.record.end_time')]);
            });
            $grid->expandFilter(false);

            $grid->hideAdd();
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });
            $grid->export();
        });
    }
}
