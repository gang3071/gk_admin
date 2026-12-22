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

        $result = parent::columns($fixed);

        // 加寬欄位，避免 UUID、時間、機台名稱等被截斷
        $widths = [
            'player.uuid' => 26,
            'player.name' => 20,
            'player_source' => 12,
            'behavior_tag' => 16,
            'last_active_at' => 22,
            'inactive_days' => 14,
            'login_days_30d' => 18,
            'machine_cnt_30d' => 18,
            'game_cnt_30d' => 18,
            'top_slot_cnt_machine_name' => 34,
            'top_cnt_platform_name' => 28,
            'player.created_at' => 22,
        ];
        $index = 1;
        foreach ($fixed as $field => $title) {
            $this->sheet->getColumnDimensionByColumn($index)->setWidth($widths[$field] ?? 18);
            $index++;
        }

        return $result;
    }
}
