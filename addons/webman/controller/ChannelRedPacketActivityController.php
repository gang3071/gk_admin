<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\AdminUser;
use addons\webman\model\GamePlatform;
use addons\webman\model\GameType;
use addons\webman\model\MachineCategory;
use addons\webman\model\Player;
use addons\webman\model\RedPacketActivity;
use addons\webman\model\RedPacketChance;
use addons\webman\model\RedPacketPrizeConfig;
use addons\webman\model\RedPacketSlot;
use addons\webman\model\RedPacketWagerScope;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\response\Response;
use ExAdmin\ui\support\Request;
use support\Db;
use support\Log;

/**
 * 渠道後台 — 紅包牆活動管理
 * @group channel
 */
class ChannelRedPacketActivityController
{
    /**
     * 活動管理主頁（Vue 模式）
     * @auth true
     * @group channel
     */
    public function index()
    {
        $departmentId = Admin::user()->department_id;

        // 機台類別：只取鋼珠和斯洛，附帶 game_type 供前端分組
        $machineCategories = MachineCategory::where('status', 1)
            ->whereNull('deleted_at')
            ->whereHas('gameType', function ($q) {
                $q->whereIn('type', [GameType::TYPE_SLOT, GameType::TYPE_STEEL_BALL]);
            })
            ->with('gameType:id,type')
            ->get(['id', 'name', 'game_id'])
            ->map(fn($c) => [
                'id'        => $c->id,
                'name'      => $c->name,
                'game_type' => $c->gameType->type ?? 0,
            ])
            ->toArray();

        // 電子遊戲平台（排除停用與軟刪除）
        $gamePlatforms = GamePlatform::where('status', 1)
            ->whereNull('deleted_at')
            ->get(['id', 'name'])
            ->toArray();

        // 門店清單：店家沒有獨立的 AdminDepartment 記錄，以 AdminUser(type=4) 表示
        // 同一渠道下的店家共用渠道的 department_id
        $departments = AdminUser::where('type', AdminUser::TYPE_STORE)
            ->where('department_id', $departmentId)
            ->where('status', 1)
            ->whereNull('deleted_at')
            ->orderBy('id')
            ->get(['id', Db::raw("COALESCE(NULLIF(nickname,''), username) as name")])
            ->toArray();

        // 使用 admin_trans 包裝 red_packet 子鍵（避免傳 closure 到前端）
        $t = fn(string $k) => admin_trans('red_packet.' . $k);
        $trans = [
            'ex_admin_title'        => $t('title.main'),
            'tabActivity'           => $t('title.activity'),
            'tabRecords'            => $t('title.records'),
            'createActivity'        => $t('action.create'),
            'edit'                  => $t('action.edit'),
            'delete'                => $t('action.delete'),
            'generate'              => $t('action.generate'),
            'end'                   => $t('action.end'),
            'viewSlots'             => $t('action.view_slots'),
            'playerChances'         => $t('action.player_chances'),
            'addPrize'              => $t('action.add_prize'),
            'issueChance'           => $t('action.issue_chance'),
            'injectPrize'           => $t('action.inject_prize'),
            'markDelivered'         => $t('action.mark_delivered'),
            'saveWagerScope'        => $t('action.save_wager_scope'),
            'save'                  => admin_trans('common.save'),
            'cancel'                => admin_trans('common.cancel'),
            'confirm'               => admin_trans('common.confirm'),
            'refresh'               => admin_trans('common.refresh'),
            'loading'               => admin_trans('common.loading'),
            'statusAll'             => $t('ui.status_all'),
            'statusDraft'           => $t('status.draft'),
            'statusActive'          => $t('status.active'),
            'statusEnded'           => $t('status.ended'),
            'fieldName'             => $t('fields.name'),
            'fieldWagerPerChance'       => $t('fields.wager_per_chance'),
            'fieldMaxPendingChances'    => $t('fields.max_pending_chances'),
            'fieldTotalSlots'       => $t('fields.total_slots'),
            'fieldClaimedCount'     => $t('fields.claimed_count'),
            'fieldChanceIssued'     => $t('fields.chance_issued_count'),
            'fieldStartAt'          => $t('fields.start_at'),
            'fieldEndAt'            => $t('fields.end_at'),
            'fieldStatus'           => $t('fields.status'),
            'fieldGeneratedAt'      => $t('fields.generated_at'),
            'fieldCreatedAt'        => $t('fields.created_at'),
            'prizeType'             => $t('prize.type'),
            'prizeValue'            => $t('prize.value'),
            'prizeName'             => $t('prize.name'),
            'prizeQuantity'         => $t('prize.quantity'),
            'prizeSort'             => $t('prize.sort'),
            'prizeTypeBalance'      => $t('prize.type_balance'),
            'prizeTypePoints'       => $t('prize.type_points'),
            'prizeTypeLottery'      => $t('prize.type_lottery'),
            'prizeTypePhysical'     => $t('prize.type_physical'),
            'prizeTypeEmpty'        => $t('prize.type_empty'),
            'recordPlayerUuid'      => $t('record.player_uuid'),
            'recordPlayerName'      => $t('record.player_name'),
            'recordActivityName'    => $t('record.activity_name'),
            'recordPrizeType'       => $t('record.prize_type'),
            'recordPrizeValue'      => $t('record.prize_value'),
            'recordPrizeName'       => $t('record.prize_name'),
            'recordClaimedAt'       => $t('record.claimed_at'),
            'recordPhysical'        => $t('record.physical_delivered'),
            'recordSource'          => $t('record.source'),
            'wagerScopeHint'        => $t('wager_scope.hint'),
            'wagerScopeMachineCat'  => $t('wager_scope.machine_cat'),
            'wagerScopeGamePlatform'=> $t('wager_scope.game_platform'),
            'wagerScopeAllGames'    => $t('wager_scope.all_games'),
            'wagerScopeSelectGames' => $t('wager_scope.select_games'),
            'confirmDelete'         => $t('confirm.delete'),
            'confirmGenerate'       => $t('confirm.generate'),
            'confirmEnd'            => $t('confirm.end'),
            'confirmDeletePrize'    => $t('confirm.delete_prize_config'),
            'confirmMarkDelivered'  => $t('confirm.mark_delivered'),
            'msgActivityNotFound'   => $t('message.activity_not_found'),
            'msgConfigRequired'     => $t('message.config_required'),
            'msgQuantityMismatch'   => $t('message.quantity_mismatch'),
            'msgGenerateSuccess'    => $t('message.generate_success'),
            'msgEndSuccess'         => $t('message.end_success'),
            'msgSaveScopeSuccess'   => $t('message.save_scope_success'),
            'msgIssueChanceSuccess' => $t('message.issue_chance_success'),
            'msgInjectSuccess'      => $t('message.inject_success'),
            'msgMarkDeliveredSuccess'=> $t('message.mark_delivered_success'),
            'msgDeleteSuccess'      => $t('message.delete_success'),
            'errNameRequired'       => $t('error.name_required'),
            'errWagerRequired'      => $t('error.wager_per_chance_required'),
            'errTotalSlotsMin'      => $t('error.total_slots_min'),
            'errEndBeforeStart'     => $t('error.end_at_before_start_at'),
            'errScopeDeptRequired'   => $t('error.scope_dept_required'),
            'errScopeSourceRequired' => $t('error.scope_source_required'),
            'errPrizeValueRequired' => $t('error.prize_value_required'),
            'errPrizeQtyRequired'   => $t('error.prize_quantity_zero'),
            'phName'                => $t('placeholder.name'),
            'phWagerPerChance'          => $t('placeholder.wager_per_chance'),
            'phMaxPendingChances'       => $t('placeholder.max_pending_chances'),
            'phTotalSlots'          => $t('placeholder.total_slots'),
            'phPlayerUuid'          => $t('placeholder.player_uuid'),
            'phPrizeName'           => $t('placeholder.prize_name'),
            'errUuidRequired'           => $t('error.uuid_required'),
            'errInjectNoTargetTypes'    => $t('error.inject_no_target_types'),
            // ui 子群組
            'ui'                    => [
                'emptyTip'           => $t('ui.empty_tip'),
                'tooltipGenerated'   => $t('ui.tooltip_generated'),
                'menuScope'          => $t('ui.menu_scope'),
                'menuRecords'        => $t('ui.menu_records'),
                'progressLabel'      => $t('ui.progress_label'),
                'slotUnit'           => $t('ui.slot_unit'),
                'wagerLabel'         => $t('ui.wager_label'),
                'wagerUnit'          => $t('ui.wager_unit'),
                'wagerManual'        => $t('ui.wager_manual'),
                'slotCountLabel'     => $t('ui.slot_count_label'),
                'timeStart'          => $t('ui.time_start'),
                'timeImmediately'    => $t('ui.time_immediately'),
                'timeEnd'            => $t('ui.time_end'),
                'timePermanent'      => $t('ui.time_permanent'),
                'prizeLabel'         => $t('ui.prize_label'),
                'collapseBtn'        => $t('ui.collapse_btn'),
                'expandBtn'          => $t('ui.expand_btn'),
                'prizeShortfall'     => $t('ui.prize_shortfall'),
                'addBtn'             => $t('ui.add_btn'),
                'noPrizeConfig'      => $t('ui.no_prize_config'),
                'generatedBadge'     => $t('ui.generated_badge'),
                'bannerLabel'        => $t('ui.banner_label'),
                'bannerBtn'          => $t('ui.banner_btn'),
                'bannerHint'         => $t('ui.banner_hint'),
                'wagerZeroHint'         => $t('ui.wager_zero_hint'),
                'wagerTimeStartHint'    => $t('ui.wager_time_start_hint'),
                'wagerTimeEndHint'      => $t('ui.wager_time_end_hint'),
                'descLabel'          => $t('ui.desc_label'),
                'descHint'           => $t('ui.desc_hint'),
                'descDefaultBtn'     => $t('ui.desc_default_btn'),
                'descPlaceholder'    => $t('ui.desc_placeholder'),
                'startPlaceholder'   => $t('ui.start_placeholder'),
                'endPlaceholder'     => $t('ui.end_placeholder'),
                'prizeTypeLabel'     => $t('ui.prize_type_label'),
                'prizeValueLabel'    => $t('ui.prize_value_label'),
                'prizeQtyLabel'      => $t('ui.prize_qty_label'),
                'prizeNameLabel'     => $t('ui.prize_name_label'),
                'prizeSortLabel'     => $t('ui.prize_sort_label'),
                'prizeImageLabel'    => $t('ui.prize_image_label'),
                'prizeImageBtn'      => $t('ui.prize_image_btn'),
                'prizeImageHint'     => $t('ui.prize_image_hint'),
                'lotteryTicketHint'  => $t('ui.lottery_ticket_hint'),
                'scopeTitle'         => $t('ui.scope_title'),
                'scopeAlert'         => $t('ui.scope_alert'),
                'scopeDeptTitle'     => $t('ui.scope_dept_title'),
                'scopeDeptHint'      => $t('ui.scope_dept_hint'),
                'scopeNoDept'        => $t('ui.scope_no_dept'),
                'scopeSourceTitle'   => $t('ui.scope_source_title'),
                'scopeSourceHint'    => $t('ui.scope_source_hint'),
                'scopeMachineTitle'  => $t('ui.scope_machine_title'),
                'scopeSteelBall'     => $t('ui.scope_steel_ball'),
                'scopeSlotMachine'   => $t('ui.scope_slot_machine'),
                'scopePlatformTitle' => $t('ui.scope_platform_title'),
                'scopeNoSteelBall'   => $t('ui.scope_no_steel_ball'),
                'scopeNoSlot'        => $t('ui.scope_no_slot'),
                'scopeNoPlatform'    => $t('ui.scope_no_platform'),
                'issueChanceTitle'   => $t('ui.issue_chance_title'),
                'issueUuidLabel'     => $t('ui.issue_uuid_label'),
                'issueCountLabel'    => $t('ui.issue_count_label'),
                'countUnit'          => $t('ui.count_unit'),
                'recordSearchBtn'    => $t('ui.record_search_btn'),
                'recordResetBtn'     => $t('ui.record_reset_btn'),
                'recordDelivered'    => $t('ui.record_delivered'),
                'recordMarkBtn'      => $t('ui.record_mark_btn'),
                'colAction'          => $t('ui.col_action'),
                'saveSuccess'        => $t('ui.save_success'),
                'deleteSuccessMsg'   => $t('ui.delete_success_msg'),
                'opFailed'           => $t('ui.op_failed'),
                'loadFailed'         => $t('ui.load_failed'),
                'uploadSuccessBanner'=> $t('ui.upload_success_banner'),
                'uploadSuccessPrize' => $t('ui.upload_success_prize'),
                'imgTypeError'       => $t('ui.img_type_error'),
                'imgSizeError'       => $t('ui.img_size_error'),
                'tooltipAlreadyGen'  => $t('ui.tooltip_already_gen'),
                'tooltipQtyMismatch' => $t('ui.tooltip_qty_mismatch'),
                'tooltipScopeRequired' => $t('ui.tooltip_scope_required'),
                'recordTotalFmt'     => $t('ui.record_total_fmt'),
                'qtyMatch'           => $t('ui.qty_match'),
                'unitBalance'            => $t('ui.unit_balance'),
                'unitPoints'             => $t('ui.unit_points'),
                'unitTicket'             => $t('ui.unit_ticket'),
                'scopeDeptConflictAlert' => $t('ui.scope_dept_conflict_alert'),
                'scopeDeptConflictTip'   => $t('ui.scope_dept_conflict_tip'),
                'wagerStatusActive'      => $t('ui.wager_status_active'),
                'wagerStatusPending'     => $t('ui.wager_status_pending'),
                'wagerStatusEnded'       => $t('ui.wager_status_ended'),
                'scopeAllDept'           => $t('ui.scope_all_dept'),
                'scopeAllSource'         => $t('ui.scope_all_source'),
                'scopeDeptLabel'         => $t('ui.scope_dept_label'),
                'scopeSourceLabel'       => $t('ui.scope_source_label'),
                'scopeDeptCount'         => $t('ui.scope_dept_count'),
                'scopeSourceCount'       => $t('ui.scope_source_count'),
                'scopeCollapseBtn'       => $t('ui.scope_collapse_btn'),
                'scopeExpandBtn'         => $t('ui.scope_expand_btn'),
                'wallDrawerTitle'        => $t('ui.wall_drawer_title'),
                'wallPageInfo'           => $t('ui.wall_page_info'),
                'wallSlotAvailable'      => $t('ui.wall_slot_available'),
                'wallSlotClaimed'        => $t('ui.wall_slot_claimed'),
                'wallNotGenerated'       => $t('ui.wall_not_generated'),
                'wallPrev'               => $t('ui.wall_prev'),
                'wallNext'               => $t('ui.wall_next'),
                'chancesDrawerTitle'     => $t('ui.chances_drawer_title'),
                'chancesColPlayer'       => $t('ui.chances_col_player'),
                'chancesColTotal'        => $t('ui.chances_col_total'),
                'chancesColUsed'         => $t('ui.chances_col_used'),
                'chancesColPending'      => $t('ui.chances_col_pending'),
                'chancesNoData'          => $t('ui.chances_no_data'),
                'chancesRefresh'         => $t('ui.chances_refresh'),
                'chancesSearchPh'        => $t('ui.chances_search_ph'),
                'chancesStatPlayers'     => $t('ui.chances_stat_players'),
                'pendingUnlimited'           => $t('ui.pending_unlimited'),
                'injectTargetTypesLabel'     => $t('ui.inject_target_types_label'),
                'injectTargetTypesHint'      => $t('ui.inject_target_types_hint'),
                'injectNoAvailableTypes'     => $t('ui.inject_no_available_types'),
            ],
        ];

        return admin_view(plugin()->webman->getPath() . '/views/red_packet_wall.vue')
            ->attr('ex_admin_title', admin_trans('red_packet.title.main'))
            ->attr('ex_admin_description', admin_trans('red_packet.title.activity'))
            ->attrs([
                'department_id'      => $departmentId,
                'machine_categories' => $machineCategories,
                'game_platforms'     => $gamePlatforms,
                'departments'        => $departments,
                'trans'              => $trans,
            ]);
    }

    // ── 活動 CRUD ────────────────────────────────────────────────────────────

    /**
     * 取得活動列表
     * @auth true
     * @group channel
     */
    public function getActivities()
    {
        $departmentId = Admin::user()->department_id;
        $status = Request::input('status', 'all');

        $query = RedPacketActivity::where('department_id', $departmentId);
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $activities = $query->orderBy('created_at', 'desc')->get();

        // 批量附加統計
        $activityIds = $activities->pluck('id')->toArray();
        $claimedCounts = RedPacketSlot::whereIn('activity_id', $activityIds)
            ->where('status', RedPacketSlot::STATUS_CLAIMED)
            ->select('activity_id', Db::raw('COUNT(*) as cnt'))
            ->groupBy('activity_id')
            ->pluck('cnt', 'activity_id')
            ->toArray();

        $prizeSummaries = RedPacketPrizeConfig::whereIn('activity_id', $activityIds)
            ->select('activity_id', Db::raw('SUM(quantity) as total_qty'), Db::raw('COUNT(*) as types'))
            ->groupBy('activity_id')
            ->get()
            ->keyBy('activity_id')
            ->toArray();

        // 批量載入 scope（用於面板顯示參與門店 / 遊戲來源）
        $allScopes = RedPacketWagerScope::whereIn('activity_id', $activityIds)->get();

        // 門店名稱 map（TYPE_DEPARTMENT ref_id = AdminUser.id）
        $deptRefIds = $allScopes->where('scope_type', RedPacketWagerScope::TYPE_DEPARTMENT)
            ->pluck('ref_id')->unique()->values()->toArray();
        $deptNames = $deptRefIds
            ? AdminUser::whereIn('id', $deptRefIds)
                ->get(['id', Db::raw("COALESCE(NULLIF(nickname,''), username) as name")])
                ->pluck('name', 'id')->toArray()
            : [];

        // 機台類別名稱 map
        $machineCatRefIds = $allScopes->where('scope_type', RedPacketWagerScope::TYPE_MACHINE_CATEGORY)
            ->pluck('ref_id')->unique()->values()->toArray();
        $machineCatNames = $machineCatRefIds
            ? MachineCategory::whereIn('id', $machineCatRefIds)
                ->pluck('name', 'id')->toArray()
            : [];

        // 電子平台名稱 map
        $platformRefIds = $allScopes->where('scope_type', RedPacketWagerScope::TYPE_GAME_PLATFORM)
            ->pluck('ref_id')->unique()->values()->toArray();
        $platformNames = $platformRefIds
            ? GamePlatform::whereIn('id', $platformRefIds)
                ->pluck('name', 'id')->toArray()
            : [];

        // 按 activity_id 分組 scope
        $scopesByActivity = $allScopes->groupBy('activity_id');

        $result = $activities->map(function ($activity) use (
            $claimedCounts, $prizeSummaries, $scopesByActivity,
            $deptNames, $machineCatNames, $platformNames
        ) {
            $arr = $activity->toArray();
            $arr['real_claimed_count'] = (int)($claimedCounts[$activity->id] ?? 0);
            $arr['prize_types_count']  = (int)($prizeSummaries[$activity->id]['types'] ?? 0);
            // 已生成的活動以 total_slots 為準，避免 injectPrize 導致 config 統計膨脹
            $arr['prize_total_qty'] = $activity->isGenerated()
                ? $activity->total_slots
                : (int)($prizeSummaries[$activity->id]['total_qty'] ?? 0);

            $scopes = $scopesByActivity[$activity->id] ?? collect();
            $arr['scope_departments'] = $scopes->where('scope_type', RedPacketWagerScope::TYPE_DEPARTMENT)
                ->map(fn($s) => ['id' => $s->ref_id, 'name' => $deptNames[$s->ref_id] ?? "#{$s->ref_id}"])
                ->values()->toArray();
            $arr['scope_machine_cats'] = $scopes->where('scope_type', RedPacketWagerScope::TYPE_MACHINE_CATEGORY)
                ->map(fn($s) => ['id' => $s->ref_id, 'name' => $machineCatNames[$s->ref_id] ?? "#{$s->ref_id}"])
                ->values()->toArray();
            $arr['scope_platforms'] = $scopes->where('scope_type', RedPacketWagerScope::TYPE_GAME_PLATFORM)
                ->map(fn($s) => ['id' => $s->ref_id, 'name' => $platformNames[$s->ref_id] ?? "#{$s->ref_id}"])
                ->values()->toArray();

            return $arr;
        });

        return Response::success($result->toArray());
    }

    /**
     * 儲存活動（新增/編輯）
     * @auth true
     * @group channel
     */
    public function saveActivity()
    {
        $data = Request::input();
        $departmentId = Admin::user()->department_id;

        if (empty($data['name'])) {
            return Response::success([], admin_trans('red_packet.error.name_required'), 400);
        }
        if (empty($data['total_slots']) || (int)$data['total_slots'] < 1) {
            return Response::success([], admin_trans('red_packet.error.total_slots_min'), 400);
        }
        if ((int)$data['total_slots'] > 10000) {
            return Response::success([], admin_trans('red_packet.error.total_slots_max'), 400);
        }
        if (isset($data['wager_per_chance']) && floatval($data['wager_per_chance']) < 0) {
            return Response::success([], admin_trans('red_packet.error.wager_per_chance_negative'), 400);
        }
        if (isset($data['start_at']) && isset($data['end_at'])
            && !empty($data['start_at']) && !empty($data['end_at'])
            && strtotime($data['end_at']) <= strtotime($data['start_at'])
        ) {
            return Response::success([], admin_trans('red_packet.error.end_at_before_start_at'), 400);
        }

        if (!empty($data['id'])) {
            // lockForUpdate 防止 generateSlots 在 isGenerated() 判斷與 save() 之間完成生成，
            // 導致 total_slots 被改成與已生成 slot 數不一致的值
            $activity = Db::transaction(function () use ($data, $departmentId) {
                $act = RedPacketActivity::where('id', $data['id'])
                    ->where('department_id', $departmentId)
                    ->lockForUpdate()
                    ->first();
                if (!$act) {
                    return null;
                }
                // 已生成的活動只能改名稱、時間、玩法說明、宣傳圖
                $act->name        = $data['name'];
                $act->description = $data['description'] ?? $act->description;
                $act->banner_url  = $data['banner_url']  ?? $act->banner_url;
                $act->start_at    = $data['start_at'] ?? $act->start_at;
                $act->end_at      = $data['end_at']   ?? $act->end_at;
                // max_pending_chances 是運行時配置，已生成後仍可修改
                if (array_key_exists('max_pending_chances', $data)) {
                    $act->max_pending_chances = max(0, (int)$data['max_pending_chances']);
                }
                if (!$act->isGenerated()) {
                    $act->wager_per_chance = $data['wager_per_chance'] ?? $act->wager_per_chance;
                    $act->total_slots      = (int)$data['total_slots'];
                }
                $act->save();
                return $act;
            });
            if (!$activity) {
                return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
            }
            // 修改活動後清除 gk_work 的活動列表快取，確保 end_at_ts 等欄位即時生效
            \support\Redis::del("gk_work:red_packet:active_dept:{$departmentId}");
        } else {
            $activity = RedPacketActivity::create([
                'department_id'       => $departmentId,
                'name'                => $data['name'],
                'description'         => $data['description'] ?? '',
                'banner_url'          => $data['banner_url'] ?? null,
                'wager_per_chance'    => $data['wager_per_chance'] ?? 0,
                'max_pending_chances' => max(0, (int)($data['max_pending_chances'] ?? 5)),
                'total_slots'         => (int)$data['total_slots'],
                'start_at'            => $data['start_at'] ?? null,
                'end_at'              => $data['end_at'] ?? null,
                'status'              => RedPacketActivity::STATUS_DRAFT,
            ]);
        }

        return Response::success($activity->toArray());
    }

    /**
     * 刪除活動
     * @auth true
     * @group channel
     */
    public function deleteActivity()
    {
        $id = Request::input('id');
        $departmentId = Admin::user()->department_id;

        try {
            // 狀態檢查與刪除操作置於同一事務並加 lockForUpdate，
            // 防止 generateSlots() 在狀態檢查通過後將 draft 活動改為 active，
            // 導致正在進行中的活動資料被意外清除
            Db::transaction(function () use ($id, $departmentId) {
                $activity = RedPacketActivity::where('id', $id)
                    ->where('department_id', $departmentId)
                    ->lockForUpdate()
                    ->first();
                if (!$activity) {
                    throw new \RuntimeException('activity_not_found');
                }
                if ($activity->status === RedPacketActivity::STATUS_ACTIVE) {
                    throw new \RuntimeException('cannot_delete_active');
                }
                // 按依賴順序清理子表（機會、格子、獎品配置、打碼範圍）
                RedPacketChance::where('activity_id', $id)->delete();
                RedPacketSlot::where('activity_id', $id)->delete();
                RedPacketPrizeConfig::where('activity_id', $id)->delete();
                RedPacketWagerScope::where('activity_id', $id)->delete();
                // 軟刪除活動本體
                $activity->delete();
            });

            // commit 後才清快取
            \support\Redis::del("gk_work:red_packet:scope:{$id}");
            \support\Redis::del("gk_work:red_packet:active_dept:{$departmentId}");

            return Response::success([], admin_trans('red_packet.message.delete_success'));
        } catch (\RuntimeException $e) {
            if ($e->getMessage() === 'activity_not_found') {
                return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
            }
            if ($e->getMessage() === 'cannot_delete_active') {
                return Response::success([], admin_trans('red_packet.message.cannot_delete_active'), 400);
            }
            throw $e;
        } catch (\Exception $e) {
            Log::error('[RedPacket] deleteActivity error', ['id' => $id, 'error' => $e->getMessage()]);
            return Response::success([], $e->getMessage(), 500);
        }
    }

    // ── 獎品配置 ─────────────────────────────────────────────────────────────

    /**
     * 取得指定活動的獎品配置
     * @auth true
     * @group channel
     */
    public function getPrizeConfigs()
    {
        $activityId   = Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }

        // 已生成後從實際 slot 資料取分佈，避免 injectPrize 後 config 統計膨脹
        if ($activity->isGenerated()) {
            $slotRows = Db::table('red_packet_slot')
                ->where('activity_id', $activityId)
                ->select('prize_type', 'prize_value', 'prize_name', 'prize_image',
                    Db::raw('COUNT(*) as quantity'))
                ->groupBy('prize_type', 'prize_value', 'prize_name', 'prize_image')
                ->orderBy('prize_type')
                ->get();
            $configs = $slotRows->values()->map(function ($row, $i) {
                return array_merge((array)$row, ['id' => 'slot_' . $i]);
            })->toArray();
        } else {
            $configs = RedPacketPrizeConfig::where('activity_id', $activityId)
                ->orderBy('sort')
                ->get()->toArray();
        }

        return Response::success([
            'configs'      => $configs,
            'total_slots'  => $activity->total_slots,
            'is_generated' => $activity->isGenerated(),
        ]);
    }

    /**
     * 儲存獎品配置（新增/編輯）
     * @auth true
     * @group channel
     */
    public function savePrizeConfig()
    {
        $data         = Request::input();
        $departmentId = Admin::user()->department_id;
        $activityId   = $data['activity_id'] ?? null;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }
        if ($activity->isGenerated()) {
            return Response::success([], admin_trans('red_packet.message.already_generated'), 400);
        }

        $allowedTypes = [
            RedPacketPrizeConfig::TYPE_BALANCE,
            RedPacketPrizeConfig::TYPE_POINTS,
            RedPacketPrizeConfig::TYPE_LOTTERY_TICKET,
            RedPacketPrizeConfig::TYPE_PHYSICAL,
            RedPacketPrizeConfig::TYPE_EMPTY,
        ];
        if (!in_array($data['prize_type'] ?? '', $allowedTypes)) {
            return Response::success([], admin_trans('red_packet.error.invalid_prize_type'), 400);
        }
        if (empty($data['quantity']) || (int)$data['quantity'] < 1) {
            return Response::success([], admin_trans('red_packet.error.prize_quantity_zero'), 400);
        }
        $valueRequired = [
            RedPacketPrizeConfig::TYPE_BALANCE,
            RedPacketPrizeConfig::TYPE_POINTS,
            RedPacketPrizeConfig::TYPE_LOTTERY_TICKET,
        ];
        if (in_array($data['prize_type'], $valueRequired, true) && floatval($data['prize_value'] ?? 0) <= 0) {
            return Response::success([], admin_trans('red_packet.error.prize_value_required'), 400);
        }

        $payload = [
            'activity_id'      => $activityId,
            'prize_type'       => $data['prize_type'],
            'prize_value'      => $data['prize_value'] ?? 0,
            'prize_name'       => $data['prize_name'] ?? '',
            'prize_description'=> $data['prize_description'] ?? '',
            'prize_image'      => $data['prize_image'] ?? '',
            'quantity'         => (int)$data['quantity'],
            'sort'             => (int)($data['sort'] ?? 0),
        ];

        if (!empty($data['id'])) {
            $config = RedPacketPrizeConfig::where('id', $data['id'])
                ->where('activity_id', $activityId)
                ->first();
            if (!$config) {
                return Response::success([], admin_trans('red_packet.error.prize_config_not_found'), 404);
            }
            $config->update($payload);
        } else {
            $config = RedPacketPrizeConfig::create($payload);
        }

        return Response::success($config->toArray());
    }

    /**
     * 刪除獎品配置
     * @auth true
     * @group channel
     */
    public function deletePrizeConfig()
    {
        $id           = Request::input('id');
        $departmentId = Admin::user()->department_id;

        $config = RedPacketPrizeConfig::with('activity')->find($id);
        if (!$config || !$config->activity || $config->activity->department_id != $departmentId) {
            return Response::success([], admin_trans('red_packet.error.no_permission'), 403);
        }
        if ($config->activity->isGenerated()) {
            return Response::success([], admin_trans('red_packet.message.cannot_delete_generated'), 400);
        }

        $config->delete();
        return Response::success([], admin_trans('red_packet.message.delete_success'));
    }

    // ── 生成紅包 ─────────────────────────────────────────────────────────────

    /**
     * 生成紅包格子（Fisher-Yates 洗牌）
     * @auth true
     * @group channel
     */
    public function generateSlots()
    {
        $activityId   = Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        // 快速前置校驗（無鎖），減少不必要的事務開銷
        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }
        if ($activity->isGenerated()) {
            return Response::success([], admin_trans('red_packet.message.generate_duplicate'), 400);
        }

        // 前置快速校驗（無鎖），減少不必要的事務開銷
        $preConfigs = RedPacketPrizeConfig::where('activity_id', $activityId)->get();
        if ($preConfigs->isEmpty()) {
            return Response::success([], admin_trans('red_packet.message.config_required'), 400);
        }

        // 打碼範圍必填校驗：至少一間參與門店 + 至少一個打碼來源（機台類別或遊戲平台）
        $scopeDept = RedPacketWagerScope::where('activity_id', $activityId)
            ->where('scope_type', RedPacketWagerScope::TYPE_DEPARTMENT)
            ->exists();
        $scopeSource = RedPacketWagerScope::where('activity_id', $activityId)
            ->whereIn('scope_type', [RedPacketWagerScope::TYPE_MACHINE_CATEGORY, RedPacketWagerScope::TYPE_GAME_PLATFORM])
            ->exists();
        if (!$scopeDept || !$scopeSource) {
            return Response::success([], admin_trans('red_packet.message.scope_required'), 400);
        }

        $now = date('Y-m-d H:i:s');

        Db::beginTransaction();
        try {
            // 事務內再次以 FOR UPDATE 鎖定，防止並發雙重生成（TOCTOU）
            $activity = RedPacketActivity::where('id', $activityId)
                ->where('department_id', $departmentId)
                ->lockForUpdate()
                ->first();

            if (!$activity || $activity->isGenerated()) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.generate_duplicate'), 400);
            }

            // 鎖定後重新讀取獎品配置，防止並發 savePrizeConfig 在鎖前修改數量
            $configs  = RedPacketPrizeConfig::where('activity_id', $activityId)->get();
            $totalQty = $configs->sum('quantity');
            if ($totalQty != $activity->total_slots) {
                Db::rollBack();
                return Response::success([], sprintf(
                    admin_trans('red_packet.message.quantity_mismatch'),
                    $activity->total_slots
                ), 400);
            }

            // 刪除舊的 slot（重新生成場景）
            RedPacketSlot::where('activity_id', $activityId)->delete();

            // 建立 prize pool 陣列
            $pool = [];
            foreach ($configs as $cfg) {
                for ($i = 0; $i < $cfg->quantity; $i++) {
                    $pool[] = [
                        'prize_type'  => $cfg->prize_type,
                        'prize_value' => $cfg->prize_value,
                        'prize_name'  => $cfg->prize_name,
                        'prize_image' => $cfg->prize_image,
                    ];
                }
            }

            // Fisher-Yates 洗牌
            $count = count($pool);
            for ($i = $count - 1; $i > 0; $i--) {
                $j = random_int(0, $i);
                [$pool[$i], $pool[$j]] = [$pool[$j], $pool[$i]];
            }

            // 批量插入（分批，避免超大 SQL）
            $batchSize = 200;
            $rows      = [];
            foreach ($pool as $index => $item) {
                $rows[] = [
                    'activity_id' => $activityId,
                    'slot_index'  => $index + 1,
                    'prize_type'  => $item['prize_type'],
                    'prize_value' => $item['prize_value'],
                    'prize_name'  => $item['prize_name'],
                    'prize_image' => $item['prize_image'],
                    'status'      => RedPacketSlot::STATUS_AVAILABLE,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ];
                if (count($rows) >= $batchSize) {
                    Db::table('red_packet_slot')->insert($rows);
                    $rows = [];
                }
            }
            if (!empty($rows)) {
                Db::table('red_packet_slot')->insert($rows);
            }

            // 標記為已生成並立即啟用活動（不判斷開始時間；start_at 僅決定打碼累積起點）
            // 不再做渠道層級衝突攔截——不同門店可同時有不同活動；衝突由 saveWagerScopes() 在門店 scope 層級管理
            $activity->generated_at = $now;
            $activity->status = RedPacketActivity::STATUS_ACTIVE;
            $activity->save();

            Db::commit();

            // Redis 操作在 commit 後執行，避免 rollback 造成快取狀態錯誤
            \support\Redis::del("gk_work:red_packet:active_dept:{$departmentId}");

            return Response::success([
                'total_slots' => $activity->total_slots,
                'generated_at'=> $now,
            ], admin_trans('red_packet.message.generate_success'));

        } catch (\Exception $e) {
            Db::rollBack();
            Log::error('[RedPacket] generateSlots error', ['activity_id' => $activityId, 'error' => $e->getMessage()]);
            return Response::success([], $e->getMessage(), 500);
        }
    }

    /**
     * 向進行中活動注入額外獎項（中途加入大獎）
     * @auth true
     * @group channel
     */
    public function injectPrize()
    {
        $data         = Request::input();
        $departmentId = Admin::user()->department_id;
        $activityId   = (int)($data['activity_id'] ?? 0);

        $allowedTypes = [
            RedPacketPrizeConfig::TYPE_BALANCE,
            RedPacketPrizeConfig::TYPE_POINTS,
            RedPacketPrizeConfig::TYPE_LOTTERY_TICKET,
            RedPacketPrizeConfig::TYPE_PHYSICAL,
            RedPacketPrizeConfig::TYPE_EMPTY,
        ];
        if (!in_array($data['prize_type'] ?? '', $allowedTypes)) {
            return Response::success([], admin_trans('red_packet.error.invalid_prize_type'), 400);
        }
        $quantity = (int)($data['quantity'] ?? 0);
        if ($quantity < 1) {
            return Response::success([], admin_trans('red_packet.error.prize_quantity_zero'), 400);
        }
        $valueRequired = [
            RedPacketPrizeConfig::TYPE_BALANCE,
            RedPacketPrizeConfig::TYPE_POINTS,
            RedPacketPrizeConfig::TYPE_LOTTERY_TICKET,
        ];
        if (in_array($data['prize_type'], $valueRequired, true) && floatval($data['prize_value'] ?? 0) <= 0) {
            return Response::success([], admin_trans('red_packet.error.prize_value_required'), 400);
        }

        Db::beginTransaction();
        try {
            $activity = RedPacketActivity::where('id', $activityId)
                ->where('department_id', $departmentId)
                ->lockForUpdate()
                ->first();

            if (!$activity) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
            }
            if ($activity->status !== RedPacketActivity::STATUS_ACTIVE) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.error.inject_not_active'), 400);
            }

            $prizeType  = $data['prize_type'];
            $prizeValue = floatval($data['prize_value'] ?? 0);
            $prizeName  = $data['prize_name'] ?? '';
            $prizeImage = $data['prize_image'] ?? '';

            // 隨機選取 N 個未領取的 slot（不足時取全部），可依指定類型篩選
            $targetTypes = array_values(array_filter((array)($data['target_prize_types'] ?? [])));
            $slotQuery = Db::table('red_packet_slot')
                ->where('activity_id', $activityId)
                ->where('status', RedPacketSlot::STATUS_AVAILABLE);
            if (!empty($targetTypes)) {
                $slotQuery->whereIn('prize_type', $targetTypes);
            }
            $slotIds = $slotQuery->inRandomOrder()
                ->limit($quantity)
                ->pluck('id')
                ->toArray();

            if (empty($slotIds)) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.error.no_available_slots'), 400);
            }

            $actual = count($slotIds); // 實際替換數量（可能少於請求數）

            // 替換選中 slot 的獎品內容（total_slots 不變）
            Db::table('red_packet_slot')
                ->whereIn('id', $slotIds)
                ->update([
                    'prize_type'  => $prizeType,
                    'prize_value' => $prizeValue,
                    'prize_name'  => $prizeName,
                    'prize_image' => $prizeImage,
                    'updated_at'  => date('Y-m-d H:i:s'),
                ]);

            Db::commit();

            return Response::success([
                'replaced'    => $actual,
                'total_slots' => $activity->total_slots,
            ], admin_trans('red_packet.message.inject_success'));

        } catch (\Exception $e) {
            Db::rollBack();
            Log::error('[RedPacket] injectPrize error', ['activity_id' => $activityId, 'error' => $e->getMessage()]);
            return Response::success([], $e->getMessage(), 500);
        }
    }

    /**
     * 取得活動可替換的獎項類型（依 slot 庫存分組）
     * @auth true
     * @group channel
     */
    public function getAvailablePrizeTypes()
    {
        $activityId   = (int)Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();

        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }

        $available = RedPacketSlot::STATUS_AVAILABLE;
        $types = Db::table('red_packet_slot')
            ->where('activity_id', $activityId)
            ->select(
                'prize_type',
                Db::raw('COUNT(*) as total_count'),
                Db::raw("SUM(CASE WHEN status = '{$available}' THEN 1 ELSE 0 END) as available_count")
            )
            ->groupBy('prize_type')
            ->get()
            ->toArray();

        return Response::success(['types' => $types]);
    }

    /**
     * 結束活動
     * @auth true
     * @group channel
     */
    /**
     * 啟用草稿活動（已生成紅包但尚未開始者）
     * @auth true
     * @group channel
     */
    public function activateActivity()
    {
        $activityId   = Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        Db::beginTransaction();
        try {
            $activity = RedPacketActivity::where('id', $activityId)
                ->where('department_id', $departmentId)
                ->lockForUpdate()
                ->first();
            if (!$activity) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
            }
            if ($activity->status !== RedPacketActivity::STATUS_DRAFT) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.activate_not_draft'), 400);
            }
            if (!$activity->generated_at) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.activate_not_generated'), 400);
            }

            $activity->status = RedPacketActivity::STATUS_ACTIVE;
            $activity->save();

            Db::commit();
        } catch (\Exception $e) {
            Db::rollBack();
            Log::error('[RedPacket] activateActivity error', ['id' => $activityId, 'error' => $e->getMessage()]);
            return Response::success([], $e->getMessage(), 500);
        }

        \support\Redis::del("gk_work:red_packet:active_dept:{$departmentId}");

        return Response::success([], admin_trans('red_packet.message.activate_success'));
    }

    public function endActivity()
    {
        $activityId   = Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        Db::beginTransaction();
        try {
            $activity = RedPacketActivity::where('id', $activityId)
                ->where('department_id', $departmentId)
                ->lockForUpdate()
                ->first();
            if (!$activity) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
            }
            if ($activity->status === RedPacketActivity::STATUS_DRAFT) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.cannot_end_draft'), 400);
            }
            if ($activity->status === RedPacketActivity::STATUS_ENDED) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.already_ended'), 400);
            }

            $activity->status = RedPacketActivity::STATUS_ENDED;
            // 僅當尚未設定或原定時間尚未到達時才覆蓋，保留提前結束的歷史記錄
            if (!$activity->end_at || $activity->end_at > date('Y-m-d H:i:s')) {
                $activity->end_at = date('Y-m-d H:i:s');
            }
            $activity->save();

            // 作廢該活動所有未使用次數，防止活動結束後次數殘留可被誤用
            RedPacketChance::where('activity_id', $activityId)
                ->where('is_used', 0)
                ->delete();

            Db::commit();
        } catch (\Exception $e) {
            Db::rollBack();
            Log::error('[RedPacket] endActivity error', ['id' => $activityId, 'error' => $e->getMessage()]);
            return Response::success([], $e->getMessage(), 500);
        }

        // commit 後才清快取
        \support\Redis::del("gk_work:red_packet:active_dept:{$departmentId}");
        \support\Redis::del("gk_work:red_packet:scope:{$activityId}");

        return Response::success([], admin_trans('red_packet.message.end_success'));
    }

    // ── 打碼來源範圍 ─────────────────────────────────────────────────────────

    /**
     * 取得打碼來源範圍
     * @auth true
     * @group channel
     */
    public function getWagerScopes()
    {
        $activityId   = Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }

        $scopes = RedPacketWagerScope::where('activity_id', $activityId)->get();

        // 找出已被其他進行中活動設為門店 scope 的 AdminUser.id（ref_id）
        // 衝突判斷依據：scope_type=department 且關聯活動 status=active 且非本活動
        $conflictedDeptIds = RedPacketWagerScope::where('scope_type', RedPacketWagerScope::TYPE_DEPARTMENT)
            ->whereHas('activity', function ($q) use ($activityId) {
                $q->where('status', RedPacketActivity::STATUS_ACTIVE)
                  ->where('id', '!=', $activityId);
            })
            ->pluck('ref_id')
            ->unique()
            ->values()
            ->map(fn($id) => (int) $id)
            ->toArray();

        return Response::success([
            'scopes'                   => $scopes->toArray(),
            'conflicted_department_ids' => $conflictedDeptIds,
        ]);
    }

    /**
     * 儲存打碼來源範圍（全量替換）
     * @auth true
     * @group channel
     */
    public function saveWagerScopes()
    {
        $activityId   = Request::input('activity_id');
        $scopes       = Request::input('scopes', []);
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }

        $allowedScopeTypes = [
            RedPacketWagerScope::TYPE_MACHINE_CATEGORY,
            RedPacketWagerScope::TYPE_GAME_PLATFORM,
            RedPacketWagerScope::TYPE_DEPARTMENT,
        ];

        foreach ($scopes as $i => $scope) {
            if (!in_array($scope['scope_type'] ?? '', $allowedScopeTypes, true)) {
                return Response::success([], sprintf(admin_trans('red_packet.error.scope_type_invalid'), $i + 1), 400);
            }
            if (!isset($scope['ref_id']) || intval($scope['ref_id']) <= 0) {
                return Response::success([], sprintf(admin_trans('red_packet.error.ref_id_invalid'), $i + 1), 400);
            }
        }

        // 必填校驗：參與門店至少一間；打碼來源（機台類別 + 遊戲平台）合計至少一個
        $hasDept   = false;
        $hasSource = false;
        foreach ($scopes as $scope) {
            $type = $scope['scope_type'] ?? '';
            if ($type === RedPacketWagerScope::TYPE_DEPARTMENT) {
                $hasDept = true;
            } elseif ($type === RedPacketWagerScope::TYPE_MACHINE_CATEGORY
                || $type === RedPacketWagerScope::TYPE_GAME_PLATFORM) {
                $hasSource = true;
            }
        }
        if (!$hasDept) {
            return Response::success([], admin_trans('red_packet.error.scope_dept_required'), 400);
        }
        if (!$hasSource) {
            return Response::success([], admin_trans('red_packet.error.scope_source_required'), 400);
        }

        Db::beginTransaction();
        try {
            // 門店 scope 衝突檢查移入事務內，避免兩個並發請求同時通過衝突檢查後雙重插入
            foreach ($scopes as $scope) {
                if (($scope['scope_type'] ?? '') !== RedPacketWagerScope::TYPE_DEPARTMENT) {
                    continue;
                }
                $targetDeptId = intval($scope['ref_id']);
                $hasConflict  = RedPacketWagerScope::where('scope_type', RedPacketWagerScope::TYPE_DEPARTMENT)
                    ->where('ref_id', $targetDeptId)
                    ->whereHas('activity', function ($q) use ($activityId) {
                        $q->where('status', RedPacketActivity::STATUS_ACTIVE)
                          ->where('id', '!=', $activityId);
                    })
                    ->lockForUpdate()
                    ->exists();
                if ($hasConflict) {
                    Db::rollBack();
                    return Response::success([], admin_trans('red_packet.error.dept_scope_conflict', ['dept_id' => $targetDeptId]), 400);
                }
            }

            RedPacketWagerScope::where('activity_id', $activityId)->delete();

            foreach ($scopes as $scope) {
                RedPacketWagerScope::create([
                    'activity_id' => $activityId,
                    'scope_type'  => $scope['scope_type'],
                    'ref_id'      => intval($scope['ref_id']),
                    'game_ids'    => $scope['game_ids'] ?? null,
                ]);
            }

            Db::commit();

            // commit 後才清快取，避免事務失敗時遺留無效快取失效狀態
            \support\Redis::del("gk_work:red_packet:scope:{$activityId}");

            return Response::success([], admin_trans('red_packet.message.save_scope_success'));
        } catch (\Exception $e) {
            Db::rollBack();
            return Response::success([], $e->getMessage(), 500);
        }
    }

    // ── 中獎記錄 ─────────────────────────────────────────────────────────────

    /**
     * 中獎記錄頁面
     * @auth true
     * @group channel
     */
    public function records(): Grid
    {
        $storeOptions = $this->storeOptions();

        return Grid::create(new RedPacketSlot(), function (Grid $grid) use ($storeOptions) {
            $departmentId = Admin::user()->department_id;

            $grid->model()
                ->with(['player.storeAdmin', 'activity'])
                ->whereHas('activity', function ($q) use ($departmentId) {
                    $q->where('department_id', $departmentId);
                })
                ->where('status', RedPacketSlot::STATUS_CLAIMED)
                ->orderBy('claimed_at', 'desc');

            $grid->title(admin_trans('red_packet.title.records'));
            $grid->bordered(true);
            $grid->autoHeight();

            // 搜尋過濾
            $filter = Request::input('ex_admin_filter', []);
            if (!empty($filter['player_uuid'])) {
                $uuid = '%' . addcslashes($filter['player_uuid'], '%_\\') . '%';
                $grid->model()->whereHas('player', function ($q) use ($uuid) {
                    $q->where('uuid', 'like', $uuid);
                });
            }
            if (!empty($filter['activity_name'])) {
                $name = '%' . addcslashes($filter['activity_name'], '%_\\') . '%';
                $grid->model()->whereHas('activity', function ($q) use ($name) {
                    $q->where('name', 'like', $name);
                });
            }
            $allowedPrizeTypes = ['balance', 'points', 'lottery_ticket', 'physical', 'empty'];
            if (!empty($filter['prize_type']) && in_array($filter['prize_type'], $allowedPrizeTypes, true)) {
                $grid->model()->where('prize_type', $filter['prize_type']);
            }
            if (!empty($filter['store_id'])) {
                $grid->model()->whereHas('player', function ($q) use ($filter) {
                    $q->where('store_admin_id', $filter['store_id']);
                });
            }

            $grid->column('id', 'ID')->width(80);
            $grid->column('activity.name', admin_trans('red_packet.record.activity_name'))->width(200);
            $grid->column('slot_index', '#')->width(80)->align('center');

            $grid->column('player.uuid', admin_trans('red_packet.record.player_uuid'))
                ->width(160)->align('center')->copy();
            $grid->column('player.name', admin_trans('red_packet.record.player_name'))
                ->width(120)->align('center');
            $grid->column('player.storeAdmin.nickname', admin_trans('player_delivery_record.fields.store'))
                ->width(130)->align('center')
                ->display(function ($val, RedPacketSlot $row) {
                    $store = $row->player->storeAdmin ?? null;
                    if (!$store) return '-';
                    return ($store->nickname ?: $store->username);
                });

            $grid->column('prize_type', admin_trans('red_packet.record.prize_type'))
                ->width(120)->align('center')
                ->display(function ($val) {
                    $map = [
                        'balance'        => [admin_trans('red_packet.prize.type_balance'), 'green'],
                        'points'         => [admin_trans('red_packet.prize.type_points'), 'blue'],
                        'lottery_ticket' => [admin_trans('red_packet.prize.type_lottery'), 'purple'],
                        'physical'       => [admin_trans('red_packet.prize.type_physical'), 'orange'],
                        'empty'          => [admin_trans('red_packet.prize.type_empty'), 'default'],
                    ];
                    [$text, $color] = $map[$val] ?? [$val, 'default'];
                    return Tag::create($text)->color($color);
                });

            $grid->column('prize_value', admin_trans('red_packet.record.prize_value'))
                ->width(100)->align('center')
                ->display(function ($val, $row) {
                    if ($row->prize_type === 'empty') return '-';
                    return $val > 0 ? Tag::create(number_format($val, 2))->color('red') : '-';
                });

            $grid->column('prize_name', admin_trans('red_packet.record.prize_name'))->width(150);

            $grid->column('claimed_at', admin_trans('red_packet.record.claimed_at'))
                ->width(160)->align('center');

            $grid->column('physical_delivered', admin_trans('red_packet.record.physical_delivered'))
                ->width(100)->align('center')
                ->display(function ($val, RedPacketSlot $row) {
                    if ($row->prize_type !== 'physical') return '-';
                    return $val
                        ? Tag::create(admin_trans('red_packet.record.delivered'))->color('success')
                        : Tag::create(admin_trans('red_packet.record.pending'))->color('warning');
                });

            $grid->filter(function (Filter $filter) use ($storeOptions) {
                $filter->like()->text('player_uuid')
                    ->placeholder(admin_trans('red_packet.placeholder.player_uuid'));
                $filter->like()->text('activity_name')
                    ->placeholder(admin_trans('red_packet.record.activity_name'));
                $filter->eq()->select('prize_type')
                    ->placeholder(admin_trans('red_packet.record.prize_type'))
                    ->options([
                        'balance'        => admin_trans('red_packet.prize.type_balance'),
                        'points'         => admin_trans('red_packet.prize.type_points'),
                        'lottery_ticket' => admin_trans('red_packet.prize.type_lottery'),
                        'physical'       => admin_trans('red_packet.prize.type_physical'),
                        'empty'          => admin_trans('red_packet.prize.type_empty'),
                    ]);
                if (!empty($storeOptions)) {
                    $filter->eq()->select('store_id')
                        ->showSearch()
                        ->style(['width' => '200px'])
                        ->dropdownMatchSelectWidth()
                        ->placeholder(admin_trans('player_delivery_record.fields.store'))
                        ->options($storeOptions);
                }
            });
            $grid->expandFilter(false);

            $grid->hideAdd();
            $grid->hideDelete();
            $grid->hideSelection();

            $grid->actions(function (Actions $actions, $row) {
                $actions->hideDel();
                $actions->hideEdit();
                // 實體獎品：標記已寄出
                if (($row['prize_type'] ?? '') === 'physical' && !($row['physical_delivered'] ?? false)) {
                    $actions->prepend(
                        \ExAdmin\ui\component\common\Button::create(admin_trans('red_packet.action.mark_delivered'))
                            ->type('link')
                            ->size('small')
                            ->confirm(admin_trans('red_packet.confirm.mark_delivered'), [$this, 'markPhysicalDelivered'], ['id' => $row['id']])
                            ->gridRefresh()
                    );
                }
            });
        });
    }

    /**
     * 標記實體獎品已寄出
     * @auth true
     * @group channel
     */
    public function markPhysicalDelivered()
    {
        $id           = Request::input('id');
        $departmentId = Admin::user()->department_id;

        $slot = RedPacketSlot::with('activity')->find($id);
        if (!$slot || !$slot->activity || $slot->activity->department_id != $departmentId) {
            return Response::success([], admin_trans('red_packet.error.no_permission'), 403);
        }
        if ($slot->prize_type !== RedPacketPrizeConfig::TYPE_PHYSICAL) {
            return Response::success([], admin_trans('red_packet.error.no_permission'), 403);
        }
        if ($slot->physical_delivered) {
            return Response::success([], admin_trans('red_packet.message.mark_delivered_success'));
        }

        $slot->physical_delivered    = true;
        $slot->physical_delivered_at = date('Y-m-d H:i:s');
        $slot->save();

        return Response::success([], admin_trans('red_packet.message.mark_delivered_success'));
    }

    /**
     * 後台手動補發機會
     * @auth true
     * @group channel
     */
    public function issueChance()
    {
        $activityId  = Request::input('activity_id');
        $playerUuid  = Request::input('player_uuid');
        $count       = min(100, max(1, (int)Request::input('count', 1)));
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }
        if ($activity->status !== RedPacketActivity::STATUS_ACTIVE) {
            return Response::success([], admin_trans('red_packet.message.issue_chance_active_only'), 400);
        }

        $player = Player::where('department_id', $departmentId)
            ->where('uuid', $playerUuid)
            ->first();
        if (!$player) {
            return Response::success([], admin_trans('red_packet.error.player_not_found'), 404);
        }

        Db::beginTransaction();
        try {
            // 事務內重讀並鎖定活動，防止 endActivity() 在此期間完成導致向已結束活動補發機會
            $activityLocked = RedPacketActivity::where('id', $activityId)
                ->where('department_id', $departmentId)
                ->lockForUpdate()
                ->first();
            if (!$activityLocked || $activityLocked->status !== RedPacketActivity::STATUS_ACTIVE) {
                Db::rollBack();
                return Response::success([], admin_trans('red_packet.message.issue_chance_active_only'), 400);
            }

            $now  = date('Y-m-d H:i:s');
            $rows = [];
            for ($i = 0; $i < $count; $i++) {
                $rows[] = [
                    'activity_id' => $activityId,
                    'player_id'   => $player->id,
                    'source'      => RedPacketChance::SOURCE_MANUAL,
                    'is_used'     => 0,
                    'created_at'  => $now,
                    'updated_at'  => $now,
                ];
            }
            Db::table('red_packet_chance')->insert($rows);

            RedPacketActivity::where('id', $activityId)
                ->increment('chance_issued_count', $count);

            Db::commit();

            // 推送可用紅包機會數量變更 WebSocket 通知
            try {
                $available = Db::table('red_packet_chance')
                    ->where('activity_id', $activityId)
                    ->where('player_id', $player->id)
                    ->where('is_used', 0)
                    ->count();

                sendSocketMessage('player-' . $player->id, [
                    'msg_type'          => 'red_packet_chances',
                    'player_id'         => $player->id,
                    'available_chances' => $available,
                    'timestamp'         => time(),
                ]);
            } catch (\Exception $e) {
                // WS 推送失敗不影響主流程
            }

            return Response::success([], admin_trans('red_packet.message.issue_chance_success'));
        } catch (\Exception $e) {
            Db::rollBack();
            return Response::success([], $e->getMessage(), 500);
        }
    }

    /**
     * 取得指定活動的中獎記錄（分頁）
     * @auth true
     * @group channel
     */
    public function getActivityRecords()
    {
        $activityId   = Request::input('activity_id');
        $page         = max(1, (int)Request::input('page', 1));
        $pageSize     = min(50, max(10, (int)Request::input('page_size', 20)));
        $playerUuid   = Request::input('player_uuid', '');
        $prizeType    = Request::input('prize_type', '');
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }

        $query = RedPacketSlot::with('player')
            ->where('activity_id', $activityId)
            ->where('status', RedPacketSlot::STATUS_CLAIMED);

        if ($playerUuid) {
            $uuidPattern = '%' . addcslashes($playerUuid, '%_\\') . '%';
            $query->whereHas('player', fn($q) => $q->where('uuid', 'like', $uuidPattern));
        }
        $allowedPrizeTypes = ['balance', 'points', 'lottery_ticket', 'physical', 'empty'];
        if ($prizeType && in_array($prizeType, $allowedPrizeTypes, true)) {
            $query->where('prize_type', $prizeType);
        }

        $total   = $query->count();
        $records = $query->orderBy('claimed_at', 'desc')
            ->offset(($page - 1) * $pageSize)
            ->limit($pageSize)
            ->get();

        $list = $records->map(fn($slot) => [
            'id'                 => $slot->id,
            'slot_index'         => $slot->slot_index,
            'player_uuid'        => $slot->player->uuid ?? '-',
            'player_name'        => $slot->player->name ?? '-',
            'prize_type'         => $slot->prize_type,
            'prize_value'        => $slot->prize_value,
            'prize_name'         => $slot->prize_name ?? '',
            'claimed_at'         => $slot->claimed_at,
            'physical_delivered' => (bool)$slot->physical_delivered,
        ]);

        return Response::success([
            'list'      => $list,
            'total'     => $total,
            'page'      => $page,
            'page_size' => $pageSize,
        ]);
    }

    /**
     * 取得紅包牆格子概覽（slot 狀態分佈）
     * @auth true
     * @group channel
     */
    public function getSlots()
    {
        $activityId   = Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }

        $slots = RedPacketSlot::where('activity_id', $activityId)
            ->orderBy('slot_index')
            ->get(['slot_index', 'status', 'prize_type', 'prize_value', 'prize_name', 'prize_image', 'claimed_at'])
            ->toArray();

        return Response::success([
            'slots'       => $slots,
            'total_slots' => $activity->total_slots,
        ]);
    }

    /**
     * 取得各玩家選包次數統計
     * @auth true
     * @group channel
     */
    public function getPlayerChances()
    {
        $activityId   = Request::input('activity_id');
        $departmentId = Admin::user()->department_id;

        $activity = RedPacketActivity::where('id', $activityId)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }

        $rows = Db::table('red_packet_chance')
            ->where('activity_id', $activityId)
            ->select(
                'player_id',
                Db::raw('COUNT(*) as total'),
                Db::raw('SUM(is_used) as used'),
                Db::raw('SUM(CASE WHEN is_used=0 THEN 1 ELSE 0 END) as pending')
            )
            ->groupBy('player_id')
            ->orderByDesc('pending')
            ->orderByDesc('total')
            ->get();

        $playerIds = $rows->pluck('player_id')->filter()->values()->toArray();
        $players   = $playerIds
            ? Player::whereIn('id', $playerIds)->get(['id', 'uuid', 'name'])->keyBy('id')
            : collect();

        $result = $rows->map(function ($row) use ($players) {
            $p = $players[$row->player_id] ?? null;
            return [
                'player_id'   => $row->player_id,
                'player_uuid' => $p ? $p->uuid : "#{$row->player_id}",
                'player_name' => $p ? $p->name : '',
                'total'       => (int)$row->total,
                'used'        => (int)$row->used,
                'pending'     => (int)$row->pending,
            ];
        });

        return Response::success([
            'players' => $result->values()->toArray(),
            'total'   => $result->count(),
        ]);
    }

    /**
     * 上傳紅包牆圖片（宣傳圖 / 實體獎品圖）
     * 存儲路徑：red_packet/{Ymd}/{filename}
     * @auth true
     * @group channel
     */
    public function uploadImage()
    {
        try {
            $file = Request::file('file');
            if (!$file) {
                return Response::success([], admin_trans('red_packet.error.invalid_file'), 400);
            }

            $extension    = strtolower($file->getClientOriginalExtension());
            $allowedTypes = ['jpg', 'jpeg', 'png'];
            if (!in_array($extension, $allowedTypes)) {
                return Response::success([], admin_trans('red_packet.error.invalid_image_type'), 400);
            }

            $mimeType     = $file->getMimeType();
            $allowedMimes = ['image/jpeg', 'image/jpg', 'image/png'];
            if (!in_array($mimeType, $allowedMimes)) {
                return Response::success([], admin_trans('red_packet.error.invalid_image_type'), 400);
            }

            if ($file->getSize() > 5 * 1024 * 1024) {
                return Response::success([], admin_trans('red_packet.error.file_too_large'), 400);
            }

            $filename  = time() . '_' . uniqid() . '.' . $extension;
            $cloudPath = 'red_packet/' . date('Ymd') . '/' . $filename;
            $storage   = \addons\webman\filesystem\Filesystem::disk('google_oss');
            $result    = $storage->put($cloudPath, file_get_contents($file->getPathname()), [
                'metadata' => [
                    'contentType' => $mimeType,
                    'cacheControl' => 'public, max-age=31536000',
                ],
            ]);

            if ($result) {
                return Response::success(['url' => $storage->url($cloudPath)]);
            }
            return Response::success([], admin_trans('red_packet.error.upload_failed'), 400);

        } catch (\Exception $e) {
            Log::error('[RedPacket] uploadImage error', ['error' => $e->getMessage()]);
            return Response::success([], $e->getMessage(), 500);
        }
    }

    private function storeOptions(): array
    {
        $admin = Admin::user();
        return AdminUser::query()
            ->where('type', AdminUser::TYPE_STORE)
            ->where('department_id', $admin->department_id)
            ->orderBy('id', 'desc')
            ->get(['id', 'nickname', 'username'])
            ->mapWithKeys(function ($store) {
                $label = ($store->nickname ?: $store->username) . " ({$store->username})";
                return [$store->id => $label];
            })
            ->toArray();
    }
}
