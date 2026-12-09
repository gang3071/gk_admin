<?php

namespace addons\webman\grid;

use ExAdmin\ui\component\grid\grid\excel\Excel;

/**
 * 玩家行為分析列表 CSV 匯出
 *
 * 固定匯出欄位，避免前端把「操作/勾選」等非資料欄位帶進匯出造成缺欄位錯誤。
 */
class StorePlayerBehaviorExporter extends Excel
{
    public function columns(array $columns)
    {
        $fixed = [
            'player.uuid' => admin_trans('player_behavior.fields.uuid'),
            'player.name' => admin_trans('player_behavior.fields.name'),
            'player_source' => admin_trans('player_behavior.fields.player_source'),
            'behavior_tag' => admin_trans('player_behavior.fields.behavior_tag'),
            'last_active_at' => admin_trans('player_behavior.fields.last_active_at'),
            'inactive_days' => admin_trans('player_behavior.fields.inactive_days'),
            'login_days_30d' => admin_trans('player_behavior.fields.login_days_30d'),
            'machine_cnt_30d' => admin_trans('player_behavior.fields.machine_cnt_30d'),
            'game_cnt_30d' => admin_trans('player_behavior.fields.game_cnt_30d'),
            'top_slot_cnt_machine_name' => admin_trans('player_behavior.fields.preferred_machine'),
            'top_cnt_platform_name' => admin_trans('player_behavior.fields.top_platform'),
            'player.created_at' => admin_trans('player_behavior.fields.register_at'),
        ];

        return parent::columns($fixed);
    }
}
