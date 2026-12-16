<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\AdminDepartment;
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

        $trans = [
            'ex_admin_title'        => admin_trans('red_packet.title.main'),
            'tabActivity'           => admin_trans('red_packet.title.activity'),
            'tabRecords'            => admin_trans('red_packet.title.records'),
            'createActivity'        => admin_trans('red_packet.action.create'),
            'edit'                  => admin_trans('red_packet.action.edit'),
            'delete'                => admin_trans('red_packet.action.delete'),
            'generate'              => admin_trans('red_packet.action.generate'),
            'end'                   => admin_trans('red_packet.action.end'),
            'viewSlots'             => admin_trans('red_packet.action.view_slots'),
            'addPrize'              => admin_trans('red_packet.action.add_prize'),
            'issueChance'           => admin_trans('red_packet.action.issue_chance'),
            'markDelivered'         => admin_trans('red_packet.action.mark_delivered'),
            'saveWagerScope'        => admin_trans('red_packet.action.save_wager_scope'),
            'save'                  => admin_trans('common.save'),
            'cancel'                => admin_trans('common.cancel'),
            'confirm'               => admin_trans('common.confirm'),
            'refresh'               => admin_trans('common.refresh'),
            'loading'               => admin_trans('common.loading'),
            'statusDraft'           => admin_trans('red_packet.status.draft'),
            'statusActive'          => admin_trans('red_packet.status.active'),
            'statusEnded'           => admin_trans('red_packet.status.ended'),
            'fieldName'             => admin_trans('red_packet.fields.name'),
            'fieldWagerPerChance'   => admin_trans('red_packet.fields.wager_per_chance'),
            'fieldTotalSlots'       => admin_trans('red_packet.fields.total_slots'),
            'fieldClaimedCount'     => admin_trans('red_packet.fields.claimed_count'),
            'fieldChanceIssued'     => admin_trans('red_packet.fields.chance_issued_count'),
            'fieldStartAt'          => admin_trans('red_packet.fields.start_at'),
            'fieldEndAt'            => admin_trans('red_packet.fields.end_at'),
            'fieldStatus'           => admin_trans('red_packet.fields.status'),
            'fieldGeneratedAt'      => admin_trans('red_packet.fields.generated_at'),
            'fieldCreatedAt'        => admin_trans('red_packet.fields.created_at'),
            'prizeType'             => admin_trans('red_packet.prize.type'),
            'prizeValue'            => admin_trans('red_packet.prize.value'),
            'prizeName'             => admin_trans('red_packet.prize.name'),
            'prizeQuantity'         => admin_trans('red_packet.prize.quantity'),
            'prizeSort'             => admin_trans('red_packet.prize.sort'),
            'prizeTypeBalance'      => admin_trans('red_packet.prize.type_balance'),
            'prizeTypePoints'       => admin_trans('red_packet.prize.type_points'),
            'prizeTypeLottery'      => admin_trans('red_packet.prize.type_lottery'),
            'prizeTypePhysical'     => admin_trans('red_packet.prize.type_physical'),
            'prizeTypeEmpty'        => admin_trans('red_packet.prize.type_empty'),
            'recordPlayerUuid'      => admin_trans('red_packet.record.player_uuid'),
            'recordPlayerName'      => admin_trans('red_packet.record.player_name'),
            'recordActivityName'    => admin_trans('red_packet.record.activity_name'),
            'recordPrizeType'       => admin_trans('red_packet.record.prize_type'),
            'recordPrizeValue'      => admin_trans('red_packet.record.prize_value'),
            'recordPrizeName'       => admin_trans('red_packet.record.prize_name'),
            'recordClaimedAt'       => admin_trans('red_packet.record.claimed_at'),
            'recordPhysical'        => admin_trans('red_packet.record.physical_delivered'),
            'recordSource'          => admin_trans('red_packet.record.source'),
            'wagerScopeHint'        => admin_trans('red_packet.wager_scope.hint'),
            'wagerScopeMachineCat'  => admin_trans('red_packet.wager_scope.machine_cat'),
            'wagerScopeGamePlatform'=> admin_trans('red_packet.wager_scope.game_platform'),
            'wagerScopeAllGames'    => admin_trans('red_packet.wager_scope.all_games'),
            'wagerScopeSelectGames' => admin_trans('red_packet.wager_scope.select_games'),
            'confirmDelete'         => admin_trans('red_packet.confirm.delete'),
            'confirmGenerate'       => admin_trans('red_packet.confirm.generate'),
            'confirmEnd'            => admin_trans('red_packet.confirm.end'),
            'msgActivityNotFound'   => admin_trans('red_packet.message.activity_not_found'),
            'msgConfigRequired'     => admin_trans('red_packet.message.config_required'),
            'msgQuantityMismatch'   => admin_trans('red_packet.message.quantity_mismatch'),
            'msgGenerateSuccess'    => admin_trans('red_packet.message.generate_success'),
            'msgEndSuccess'         => admin_trans('red_packet.message.end_success'),
            'msgSaveScopeSuccess'   => admin_trans('red_packet.message.save_scope_success'),
            'msgIssueChanceSuccess' => admin_trans('red_packet.message.issue_chance_success'),
            'msgMarkDeliveredSuccess' => admin_trans('red_packet.message.mark_delivered_success'),
            'msgDeleteSuccess'      => admin_trans('red_packet.message.delete_success'),
            'errNameRequired'       => admin_trans('red_packet.error.name_required'),
            'errTotalSlotsMin'      => admin_trans('red_packet.error.total_slots_min'),
            'phName'                => admin_trans('red_packet.placeholder.name'),
            'phWagerPerChance'      => admin_trans('red_packet.placeholder.wager_per_chance'),
            'phTotalSlots'          => admin_trans('red_packet.placeholder.total_slots'),
            'phPlayerUuid'          => admin_trans('red_packet.placeholder.player_uuid'),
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

        $result = $activities->map(function ($activity) use ($claimedCounts, $prizeSummaries) {
            $arr = $activity->toArray();
            $arr['real_claimed_count'] = (int)($claimedCounts[$activity->id] ?? 0);
            $arr['prize_types_count']  = (int)($prizeSummaries[$activity->id]['types'] ?? 0);
            $arr['prize_total_qty']    = (int)($prizeSummaries[$activity->id]['total_qty'] ?? 0);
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
            $activity = RedPacketActivity::where('id', $data['id'])
                ->where('department_id', $departmentId)
                ->first();
            if (!$activity) {
                return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
            }
            // 已生成的活動只能改名稱、時間、玩法說明、宣傳圖
            $activity->name        = $data['name'];
            $activity->description = $data['description'] ?? $activity->description;
            $activity->banner_url  = $data['banner_url']  ?? $activity->banner_url;
            $activity->start_at    = $data['start_at'] ?? $activity->start_at;
            $activity->end_at      = $data['end_at']   ?? $activity->end_at;
            if (!$activity->isGenerated()) {
                $activity->wager_per_chance = $data['wager_per_chance'] ?? $activity->wager_per_chance;
                $activity->total_slots      = (int)$data['total_slots'];
            }
            $activity->save();
        } else {
            $activity = RedPacketActivity::create([
                'department_id'   => $departmentId,
                'name'            => $data['name'],
                'description'     => $data['description'] ?? '',
                'banner_url'      => $data['banner_url'] ?? null,
                'wager_per_chance'=> $data['wager_per_chance'] ?? 0,
                'total_slots'     => (int)$data['total_slots'],
                'start_at'        => $data['start_at'] ?? null,
                'end_at'          => $data['end_at'] ?? null,
                'status'          => RedPacketActivity::STATUS_DRAFT,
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

        $activity = RedPacketActivity::where('id', $id)
            ->where('department_id', $departmentId)
            ->first();
        if (!$activity) {
            return Response::success([], admin_trans('red_packet.message.activity_not_found'), 404);
        }
        if ($activity->status === RedPacketActivity::STATUS_ACTIVE) {
            return Response::success([], admin_trans('red_packet.message.cannot_delete_active'), 400);
        }

        try {
            $activity->delete();

            // 清除此活動相關的 Redis 快取
            \support\Redis::del("gk_work:red_packet:scope:{$id}");
            \support\Redis::del("gk_work:red_packet:active_dept:{$departmentId}");

            return Response::success([], admin_trans('red_packet.message.delete_success'));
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

        $configs = RedPacketPrizeConfig::where('activity_id', $activityId)
            ->orderBy('sort')
            ->get();

        return Response::success([
            'configs'      => $configs->toArray(),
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

        $configs = RedPacketPrizeConfig::where('activity_id', $activityId)->get();
        if ($configs->isEmpty()) {
            return Response::success([], admin_trans('red_packet.message.config_required'), 400);
        }

        $totalQty = $configs->sum('quantity');
        if ($totalQty != $activity->total_slots) {
            return Response::success([], sprintf(
                admin_trans('red_packet.message.quantity_mismatch'),
                $activity->total_slots
            ), 400);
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

            // 標記為已生成；若 start_at 已過（或未設定）則立即啟用，否則保持草稿等待開始
            $activity->generated_at = $now;
            $activity->status = (!$activity->start_at || $activity->start_at <= $now)
                ? RedPacketActivity::STATUS_ACTIVE
                : RedPacketActivity::STATUS_DRAFT;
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
     * 結束活動
     * @auth true
     * @group channel
     */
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
                return Response::success([], admin_trans('red_packet.message.already_ended'));
            }

            $activity->status = RedPacketActivity::STATUS_ENDED;
            $activity->end_at = date('Y-m-d H:i:s');
            $activity->save();

            Db::commit();
        } catch (\Exception $e) {
            Db::rollBack();
            Log::error('[RedPacket] endActivity error', ['id' => $activityId, 'error' => $e->getMessage()]);
            return Response::success([], $e->getMessage(), 500);
        }

        // commit 後才清快取
        \support\Redis::del("gk_work:red_packet:active_dept:{$departmentId}");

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
        return Response::success($scopes->toArray());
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

        Db::beginTransaction();
        try {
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
        return Grid::create(new RedPacketSlot(), function (Grid $grid) {
            $departmentId = Admin::user()->department_id;

            $grid->model()
                ->with(['player', 'activity'])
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

            $grid->column('id', 'ID')->width(80);
            $grid->column('activity.name', admin_trans('red_packet.record.activity_name'))->width(200);
            $grid->column('slot_index', '#')->width(80)->align('center');

            $grid->column('player.uuid', admin_trans('red_packet.record.player_uuid'))
                ->width(160)->align('center')->copy();
            $grid->column('player.name', admin_trans('red_packet.record.player_name'))
                ->width(120)->align('center');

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

            $grid->filter(function (Filter $filter) {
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
            });
            $grid->expandFilter(false);

            $grid->hideAdd();
            $grid->hideDeleteSelection();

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
            $now  = now()->toDateTimeString();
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

        // 只回傳 slot_index + status + prize_type（牆面展示用，不回傳獎品數值）
        $slots = RedPacketSlot::where('activity_id', $activityId)
            ->orderBy('slot_index')
            ->get(['slot_index', 'status', 'prize_type'])
            ->toArray();

        return Response::success([
            'slots'       => $slots,
            'total_slots' => $activity->total_slots,
        ]);
    }
}
