<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\AdminUser;
use addons\webman\model\GameType;
use addons\webman\model\MachineCategory;
use addons\webman\model\MachineSpinActivity;
use addons\webman\model\MachineSpinActivityStore;
use addons\webman\model\PlayerSpinRewardRecord;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\response\Response;
use ExAdmin\ui\support\Request;
use support\Db;
use support\Log;

/**
 * 渠道後台 — 轉數獎勵活動管理
 * @group channel
 */
class ChannelMachineSpinActivityController
{
    /**
     * 活動管理主頁（Vue）
     * @auth true
     * @group channel
     */
    public function index()
    {
        $departmentId = (int)Admin::user()->department_id;

        // 機台類別（限 Slot / 鋼珠，含線上/線下 machine_source）
        $machineCategories = MachineCategory::where('status', 1)
            ->whereNull('deleted_at')
            ->whereHas('gameType', function ($q) {
                $q->whereIn('type', [GameType::TYPE_SLOT, GameType::TYPE_STEEL_BALL]);
            })
            ->with('gameType:id,type')
            ->orderBy('sort')
            ->orderBy('id')
            ->get(['id', 'name', 'game_id', 'machine_source'])
            ->map(fn($c) => [
                'id'             => (int)$c->id,
                'name'           => $c->name,
                'game_type'      => (int)($c->gameType->type ?? 0),
                'machine_source' => (int)($c->machine_source ?? 1),
            ])
            ->toArray();

        // 同渠道店家
        $stores = AdminUser::where('type', AdminUser::TYPE_STORE)
            ->where('department_id', $departmentId)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', 'nickname', 'username'])
            ->map(fn($s) => [
                'id'   => (int)$s->id,
                'name' => $s->nickname ?: $s->username,
            ])
            ->toArray();

        $t = fn(string $k) => admin_trans('spin_reward.' . $k);
        $trans = [
            'title'             => $t('title.main'),
            'createActivity'    => $t('action.create'),
            'edit'              => $t('action.edit'),
            'delete'            => $t('action.delete'),
            'enable'            => $t('action.enable'),
            'disable'           => $t('action.disable'),
            'refresh'           => $t('action.refresh'),
            'save'              => $t('action.save'),
            'cancel'            => $t('action.cancel'),
            'statusAll'         => $t('status.all'),
            'statusEnabled'     => $t('status.enabled'),
            'statusDisabled'    => $t('status.disabled'),
            'sourceOnline'      => $t('source.online'),
            'sourceOffline'     => $t('source.offline'),
            'rewardTypePoints'  => $t('reward_type.points'),
            'rewardTypeBalance' => $t('reward_type.balance'),
            'rewardTypeBoth'    => $t('reward_type.both'),
            'fieldName'         => $t('fields.name'),
            'fieldSource'       => $t('fields.machine_source'),
            'fieldCategory'     => $t('fields.machine_cate_id'),
            'fieldStores'       => $t('fields.stores'),
            'fieldStartTime'    => $t('fields.start_time'),
            'fieldEndTime'      => $t('fields.end_time'),
            'fieldThreshold'    => $t('fields.spin_threshold'),
            'fieldRewardType'   => $t('fields.reward_type'),
            'fieldRewardPoints' => $t('fields.reward_points'),
            'fieldRewardAmount' => $t('fields.reward_amount'),
            'fieldStatus'       => $t('fields.status'),
            'phName'            => $t('placeholder.name'),
            'phThreshold'       => $t('placeholder.spin_threshold'),
            'phPoints'          => $t('placeholder.reward_points'),
            'phAmount'          => $t('placeholder.reward_amount'),
            'ui' => [
                'unitPoints'     => $t('ui.unit_points'),
                'unitBalance'    => $t('ui.unit_balance'),
                'unitSpin'       => $t('ui.unit_spin'),
                'selectSource'   => $t('ui.select_source'),
                'selectCategory' => $t('ui.select_category'),
                'selectStores'   => $t('ui.select_stores'),
                'emptyTip'       => $t('ui.empty_tip'),
                'saveSuccess'    => $t('ui.save_success'),
                'deleteSuccess'  => $t('ui.delete_success'),
                'opFailed'       => $t('ui.op_failed'),
                'loadFailed'     => $t('ui.load_failed'),
                'confirmDelete'  => $t('ui.confirm_delete'),
                'confirmEnable'  => $t('ui.confirm_enable'),
                'confirmDisable' => $t('ui.confirm_disable'),
                'categoryHint'   => $t('ui.category_hint'),
                'thresholdHint'  => $t('ui.threshold_hint'),
                'rewardHint'     => $t('ui.reward_hint'),
                'storesHint'     => $t('ui.stores_hint'),
                'sourceLabel'    => $t('ui.source_label'),
                'categoryLabel'  => $t('ui.category_label'),
                'storesLabel'    => $t('ui.stores_label'),
                'thresholdLabel' => $t('ui.threshold_label'),
                'rewardLabel'    => $t('ui.reward_label'),
                'periodLabel'    => $t('ui.period_label'),
                'longTerm'       => $t('ui.long_term'),
                'immediate'      => $t('ui.immediate'),
                'storeCountFmt'  => $t('ui.store_count_fmt'),
            ],
        ];

        return admin_view(plugin()->webman->getPath() . '/views/machine_spin_activity.vue')
            ->attr('ex_admin_title', admin_trans('spin_reward.title.main'))
            ->attr('ex_admin_description', admin_trans('spin_reward.title.activity'))
            ->attrs([
                'department_id'      => $departmentId,
                'machine_categories' => $machineCategories,
                'stores'             => $stores,
                'trans'              => $trans,
            ]);
    }

    /**
     * 取得活動列表
     * @auth true
     * @group channel
     */
    public function getActivities()
    {
        $departmentId = (int)Admin::user()->department_id;
        $status = Request::input('status', 'all');

        $query = MachineSpinActivity::where('department_id', $departmentId)
            ->with(['stores']);
        if ($status !== 'all' && in_array((string)$status, ['0', '1'], true)) {
            $query->where('status', (int)$status);
        }
        $activities = $query->orderByDesc('id')->get();

        $categoryIds = $activities->pluck('machine_cate_id')->unique()->values()->toArray();
        $categories = $categoryIds
            ? MachineCategory::whereIn('id', $categoryIds)->get(['id', 'name', 'machine_source'])->keyBy('id')
            : collect();

        $storeIds = $activities->flatMap(fn($a) => $a->stores->pluck('store_admin_id'))->unique()->values()->toArray();
        $storeNames = $storeIds
            ? AdminUser::whereIn('id', $storeIds)->get(['id', 'nickname', 'username'])
                ->mapWithKeys(fn($s) => [$s->id => ($s->nickname ?: $s->username)])->toArray()
            : [];

        // 每個活動已發獎次數 / 累計發放
        $activityIds = $activities->pluck('id')->toArray();
        $rewardStats = $activityIds
            ? PlayerSpinRewardRecord::whereIn('activity_id', $activityIds)
                ->selectRaw('activity_id, COUNT(*) AS reward_count, SUM(reward_points) AS points_sum, SUM(reward_amount) AS amount_sum')
                ->groupBy('activity_id')
                ->get()
                ->keyBy('activity_id')
                ->toArray()
            : [];

        $result = $activities->map(function ($a) use ($categories, $storeNames, $rewardStats) {
            $arr = $a->toArray();
            $cat = $categories->get($a->machine_cate_id);
            $arr['category_name'] = $cat->name ?? ('#' . $a->machine_cate_id);
            $arr['category_source'] = (int)($cat->machine_source ?? $a->machine_source);
            $arr['stores_info'] = $a->stores->map(fn($s) => [
                'id'   => (int)$s->store_admin_id,
                'name' => $storeNames[$s->store_admin_id] ?? ('#' . $s->store_admin_id),
            ])->values()->toArray();
            $arr['store_count'] = count($arr['stores_info']);
            $arr['reward_count'] = (int)($rewardStats[$a->id]['reward_count'] ?? 0);
            $arr['reward_points_sum'] = (float)($rewardStats[$a->id]['points_sum'] ?? 0);
            $arr['reward_amount_sum'] = (float)($rewardStats[$a->id]['amount_sum'] ?? 0);
            return $arr;
        });

        return Response::success($result->toArray());
    }

    /**
     * 新增/編輯活動
     * @auth true
     * @group channel
     */
    public function saveActivity()
    {
        $data = Request::input();
        $departmentId = (int)Admin::user()->department_id;

        $id = (int)($data['id'] ?? 0);
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '') {
            return $this->fail('spin_reward.error.name_required');
        }
        if (mb_strlen($name) > 100) {
            return $this->fail('spin_reward.error.name_too_long');
        }

        $machineSource = (int)($data['machine_source'] ?? 0);
        if (!in_array($machineSource, [1, 2], true)) {
            return $this->fail('spin_reward.error.source_invalid');
        }

        $cateId = (int)($data['machine_cate_id'] ?? 0);
        $category = MachineCategory::whereNull('deleted_at')->find($cateId);
        if (!$category) {
            return $this->fail('spin_reward.error.category_invalid');
        }
        $gameType = (int)($category->gameType->type ?? 0);
        if (!in_array($gameType, [GameType::TYPE_SLOT, GameType::TYPE_STEEL_BALL], true)) {
            return $this->fail('spin_reward.error.category_invalid');
        }
        if ($category->machine_source !== null && (int)$category->machine_source !== $machineSource) {
            return $this->fail('spin_reward.error.category_source_mismatch');
        }

        $storeIds = $data['stores'] ?? ($data['store_ids'] ?? []);
        if (!is_array($storeIds)) {
            $storeIds = [];
        }
        $storeIds = array_values(array_unique(array_filter(array_map('intval', $storeIds))));
        if (empty($storeIds)) {
            return $this->fail('spin_reward.error.stores_required');
        }
        $validStoreCount = AdminUser::whereIn('id', $storeIds)
            ->where('type', AdminUser::TYPE_STORE)
            ->where('department_id', $departmentId)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->count();
        if ($validStoreCount !== count($storeIds)) {
            return $this->fail('spin_reward.error.stores_invalid');
        }

        $threshold = (int)($data['spin_threshold'] ?? 0);
        if ($threshold < 1 || $threshold > 1000000) {
            return $this->fail('spin_reward.error.threshold_invalid');
        }

        $rewardType = (int)($data['reward_type'] ?? 0);
        if (!in_array($rewardType, [
            MachineSpinActivity::REWARD_TYPE_POINTS,
            MachineSpinActivity::REWARD_TYPE_BALANCE,
            MachineSpinActivity::REWARD_TYPE_BOTH,
        ], true)) {
            return $this->fail('spin_reward.error.reward_type_invalid');
        }
        $rewardPoints = round((float)($data['reward_points'] ?? 0), 2);
        $rewardAmount = round((float)($data['reward_amount'] ?? 0), 2);
        if ($rewardPoints < 0 || $rewardAmount < 0) {
            return $this->fail('spin_reward.error.reward_value_invalid');
        }
        $needPoints = in_array($rewardType, [MachineSpinActivity::REWARD_TYPE_POINTS, MachineSpinActivity::REWARD_TYPE_BOTH], true);
        $needBalance = in_array($rewardType, [MachineSpinActivity::REWARD_TYPE_BALANCE, MachineSpinActivity::REWARD_TYPE_BOTH], true);
        if ($needPoints && $rewardPoints <= 0) {
            return $this->fail('spin_reward.error.reward_points_required');
        }
        if ($needBalance && $rewardAmount <= 0) {
            return $this->fail('spin_reward.error.reward_amount_required');
        }
        if (!$needPoints) {
            $rewardPoints = 0;
        }
        if (!$needBalance) {
            $rewardAmount = 0;
        }
        if ($rewardPoints > 1000000 || $rewardAmount > 1000000) {
            return $this->fail('spin_reward.error.reward_value_invalid');
        }

        $startTime = $this->normalizeDateTime($data['start_time'] ?? null);
        $endTime = $this->normalizeDateTime($data['end_time'] ?? null);
        if ($startTime === false || $endTime === false) {
            return $this->fail('spin_reward.error.time_invalid');
        }
        if ($startTime && $endTime && strtotime($endTime) <= strtotime($startTime)) {
            return $this->fail('spin_reward.error.end_time_invalid');
        }

        $status = (int)($data['status'] ?? 0) === 1 ? 1 : 0;

        Db::beginTransaction();
        try {
            if ($id > 0) {
                /** @var MachineSpinActivity|null $activity */
                $activity = MachineSpinActivity::where('id', $id)
                    ->where('department_id', $departmentId)
                    ->lockForUpdate()
                    ->first();
                if (!$activity) {
                    Db::rollBack();
                    return Response::success([], admin_trans('spin_reward.message.activity_not_found'), 404);
                }
            } else {
                $activity = new MachineSpinActivity();
                $activity->department_id = $departmentId;
                $activity->created_by = (int)Admin::id();
            }

            if ($status === 1 && $this->hasConflict($departmentId, $cateId, $startTime, $endTime, $storeIds, $id)) {
                Db::rollBack();
                return $this->fail('spin_reward.error.conflict_activity');
            }

            $activity->name            = $name;
            $activity->machine_cate_id = $cateId;
            $activity->machine_source  = $machineSource;
            $activity->spin_threshold  = $threshold;
            $activity->reward_type     = $rewardType;
            $activity->reward_points   = $rewardPoints;
            $activity->reward_amount   = $rewardAmount;
            $activity->start_time      = $startTime;
            $activity->end_time        = $endTime;
            $activity->status          = $status;
            $activity->save();

            // 同步參與店家
            MachineSpinActivityStore::where('activity_id', $activity->id)->delete();
            foreach ($storeIds as $storeId) {
                MachineSpinActivityStore::create([
                    'activity_id'    => $activity->id,
                    'store_admin_id' => $storeId,
                ]);
            }

            Db::commit();
            return Response::success($activity->toArray());
        } catch (\Throwable $e) {
            Db::rollBack();
            Log::error('[MachineSpinActivity] saveActivity error', [
                'id'    => $id,
                'error' => $e->getMessage(),
            ]);
            return Response::success([], admin_trans('spin_reward.error.save_failed'), 500);
        }
    }

    /**
     * 快速啟用/停用活動
     * @auth true
     * @group channel
     */
    public function toggleStatus()
    {
        $id = (int)Request::input('id');
        $status = (int)Request::input('status');
        $departmentId = (int)Admin::user()->department_id;
        if (!in_array($status, [0, 1], true)) {
            return $this->fail('spin_reward.error.status_invalid');
        }

        Db::beginTransaction();
        try {
            /** @var MachineSpinActivity|null $activity */
            $activity = MachineSpinActivity::where('id', $id)
                ->where('department_id', $departmentId)
                ->lockForUpdate()
                ->first();
            if (!$activity) {
                Db::rollBack();
                return Response::success([], admin_trans('spin_reward.message.activity_not_found'), 404);
            }
            if ($status === 1) {
                $activityStoreIds = MachineSpinActivityStore::where('activity_id', $activity->id)
                    ->pluck('store_admin_id')->map(fn($v) => (int)$v)->toArray();
                if ($this->hasConflict(
                    $departmentId,
                    (int)$activity->machine_cate_id,
                    $activity->start_time,
                    $activity->end_time,
                    $activityStoreIds,
                    (int)$activity->id
                )) {
                    Db::rollBack();
                    return $this->fail('spin_reward.error.conflict_activity');
                }
            }
            $activity->status = $status;
            $activity->save();
            Db::commit();
            return Response::success(['status' => $status], admin_trans('spin_reward.message.status_success'));
        } catch (\Throwable $e) {
            Db::rollBack();
            Log::error('[MachineSpinActivity] toggleStatus error', ['id' => $id, 'error' => $e->getMessage()]);
            return Response::success([], admin_trans('spin_reward.error.save_failed'), 500);
        }
    }

    /**
     * 刪除活動（軟刪除；即使啟用中或已有贈送記錄也允許刪除，歷史記錄透過 withTrashed 保留）
     * @auth true
     * @group channel
     */
    public function deleteActivity()
    {
        $id = (int)Request::input('id');
        $departmentId = (int)Admin::user()->department_id;

        Db::beginTransaction();
        try {
            /** @var MachineSpinActivity|null $activity */
            $activity = MachineSpinActivity::where('id', $id)
                ->where('department_id', $departmentId)
                ->lockForUpdate()
                ->first();
            if (!$activity) {
                Db::rollBack();
                return Response::success([], admin_trans('spin_reward.message.activity_not_found'), 404);
            }
            // 軟刪除活動（即使有贈送記錄也允許，歷史記錄透過關係 withTrashed 保留）
            MachineSpinActivityStore::where('activity_id', $activity->id)->delete();
            $activity->delete();
            Db::commit();
            return Response::success([], admin_trans('spin_reward.message.delete_success'));
        } catch (\Throwable $e) {
            Db::rollBack();
            Log::error('[MachineSpinActivity] deleteActivity error', ['id' => $id, 'error' => $e->getMessage()]);
            return Response::success([], admin_trans('spin_reward.error.save_failed'), 500);
        }
    }

    /**
     * 贈送記錄（渠道後台）
     * @auth true
     * @group channel
     */
    public function records(): Grid
    {
        $departmentId = (int)Admin::user()->department_id;
        $storeOptions = $this->storeOptions();
        $activityOptions = MachineSpinActivity::where('department_id', $departmentId)
            ->orderByDesc('id')
            ->pluck('name', 'id')
            ->toArray();
        $categories = MachineCategory::whereHas('gameType', function ($q) {
            $q->whereIn('type', [GameType::TYPE_SLOT, GameType::TYPE_STEEL_BALL]);
        })->pluck('name', 'id')->toArray();
        $categoryNames = $categories;
        $sourceNames = [1 => admin_trans('spin_reward.source.online'), 2 => admin_trans('spin_reward.source.offline')];
        $rewardTypeNames = [
            MachineSpinActivity::REWARD_TYPE_POINTS  => admin_trans('spin_reward.reward_type.points'),
            MachineSpinActivity::REWARD_TYPE_BALANCE => admin_trans('spin_reward.reward_type.balance'),
            MachineSpinActivity::REWARD_TYPE_BOTH    => admin_trans('spin_reward.reward_type.both'),
        ];

        return Grid::create(new PlayerSpinRewardRecord(), function (Grid $grid) use (
            $departmentId,
            $storeOptions,
            $activityOptions,
            $categoryNames,
            $sourceNames,
            $rewardTypeNames
        ) {
            $grid->model()
                ->with(['player.storeAdmin', 'activity', 'machine.machineLabel'])
                ->whereIn('activity_id', MachineSpinActivity::withTrashed()
                    ->where('department_id', $departmentId)
                    ->select('id'))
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
            if (!empty($filter['activity_id'])) {
                $grid->model()->where('activity_id', (int)$filter['activity_id']);
            }
            if (!empty($filter['store_id'])) {
                $grid->model()->whereHas('player', fn($q) => $q->where('store_admin_id', (int)$filter['store_id']));
            }
            if (!empty($filter['reward_type']) && isset($rewardTypeNames[(int)$filter['reward_type']])) {
                $grid->model()->where('reward_type', (int)$filter['reward_type']);
            }
            if (!empty($filter['machine_code'])) {
                $code = '%' . addcslashes($filter['machine_code'], '%_\\') . '%';
                $grid->model()->whereHas('machine', fn($q) => $q->where('code', 'like', $code));
            }
            if (!empty($filter['machine_cate_id'])) {
                $grid->model()->whereHas('activity', fn($q) => $q->where('machine_cate_id', (int)$filter['machine_cate_id']));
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
            $grid->column('store_name', admin_trans('spin_reward.record.store'))
                ->width(130)->align('center')
                ->display(function ($val, PlayerSpinRewardRecord $row) {
                    $store = $row->player->storeAdmin ?? null;
                    if (!$store) return '-';
                    return $store->nickname ?: $store->username;
                });
            $grid->column('machine_info', admin_trans('spin_reward.record.machine'))
                ->width(180)
                ->display(function ($val, PlayerSpinRewardRecord $row) {
                    $m = $row->machine;
                    if (!$m) return '-';
                    $label = $m->machineLabel->name ?? '';
                    return $m->code . ($label ? ' · ' . $label : '');
                });
            $grid->column('machine_cate_info', admin_trans('spin_reward.record.machine_category'))
                ->width(140)->align('center')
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

            $grid->filter(function (Filter $filter) use (
                $storeOptions,
                $activityOptions,
                $categories,
                $rewardTypeNames
            ) {
                $filter->like()->text('player_uuid')->placeholder(admin_trans('spin_reward.record.player_uuid'));
                $filter->like()->text('player_name')->placeholder(admin_trans('spin_reward.record.player_name'));
                $filter->eq()->select('activity_id')->showSearch()
                    ->placeholder(admin_trans('spin_reward.record.activity_name'))
                    ->options($activityOptions);
                $filter->eq()->select('store_id')->showSearch()
                    ->placeholder(admin_trans('spin_reward.record.store'))
                    ->options($storeOptions);
                $filter->eq()->select('machine_cate_id')
                    ->placeholder(admin_trans('spin_reward.record.machine_category'))
                    ->options($categories);
                $filter->like()->text('machine_code')->placeholder(admin_trans('spin_reward.record.machine_code'));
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

    private function hasConflict(
        int $departmentId,
        int $cateId,
        ?string $startTime,
        ?string $endTime,
        array $storeIds,
        int $excludeId = 0
    ): bool {
        $storeIds = array_values(array_unique(array_filter(array_map('intval', $storeIds))));
        if (empty($storeIds)) {
            return false;
        }

        $effectiveStart = $startTime ?: date('Y-m-d H:i:s');
        $query = MachineSpinActivity::query()
            ->where('department_id', $departmentId)
            ->where('machine_cate_id', $cateId)
            ->where('status', MachineSpinActivity::STATUS_ENABLED)
            // 同一機台類別 + 同一家門店只能同時開啟一個活動
            ->whereHas('stores', function ($q) use ($storeIds) {
                $q->whereIn('store_admin_id', $storeIds);
            });
        if ($excludeId > 0) {
            $query->where('id', '!=', $excludeId);
        }
        if ($endTime !== null) {
            $query->where(function ($q) use ($endTime) {
                $q->whereNull('start_time')->orWhere('start_time', '<', $endTime);
            });
        }
        $query->where(function ($q) use ($effectiveStart) {
            $q->whereNull('end_time')->orWhere('end_time', '>', $effectiveStart);
        });
        return $query->exists();
    }

    private function normalizeDateTime($value)
    {
        if ($value === null || $value === '') {
            return null;
        }
        if (is_string($value)) {
            $ts = strtotime($value);
            if ($ts === false) {
                return false;
            }
            return date('Y-m-d H:i:s', $ts);
        }
        return false;
    }

    private function fail(string $langKey, int $status = 400)
    {
        return Response::success([], admin_trans($langKey), $status);
    }

    private function storeOptions(): array
    {
        $admin = Admin::user();
        return AdminUser::where('type', AdminUser::TYPE_STORE)
            ->where('department_id', $admin->department_id)
            ->whereNull('deleted_at')
            ->orderByDesc('id')
            ->get(['id', 'nickname', 'username'])
            ->mapWithKeys(function ($store) {
                $label = ($store->nickname ?: $store->username) . " ({$store->username})";
                return [$store->id => $label];
            })
            ->toArray();
    }
}
