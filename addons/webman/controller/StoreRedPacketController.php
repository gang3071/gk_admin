<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\RedPacketSlot;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\support\Request;

/**
 * 門店後台 — 紅包牆中獎記錄（唯讀）
 * @group store
 */
class StoreRedPacketController
{
    /**
     * 中獎記錄列表
     * @auth true
     * @group store
     */
    public function index(): Grid
    {
        return Grid::create(new RedPacketSlot(), function (Grid $grid) {
            $admin = Admin::user();

            $grid->model()
                ->with(['player', 'activity'])
                ->where('status', RedPacketSlot::STATUS_CLAIMED)
                // 只顯示本渠道活動的記錄（防跨渠道資料洩漏）
                ->whereHas('activity', function ($q) use ($admin) {
                    $q->where('department_id', $admin->department_id);
                })
                // 門店只能看到自己店家玩家的中獎記錄
                ->whereHas('player', function ($q) use ($admin) {
                    $q->where('store_admin_id', $admin->id);
                })
                ->orderBy('claimed_at', 'desc');

            $grid->title(admin_trans('red_packet.title.records'));
            $grid->bordered(true);
            $grid->autoHeight();

            $filter = Request::input('ex_admin_filter', []);
            if (!empty($filter['player_uuid'])) {
                $uuid = '%' . addcslashes($filter['player_uuid'], '%_\\') . '%';
                $grid->model()->whereHas('player', function ($q) use ($uuid) {
                    $q->where('uuid', 'like', $uuid);
                });
            }
            if (!empty($filter['player_name'])) {
                $name = '%' . addcslashes($filter['player_name'], '%_\\') . '%';
                $grid->model()->whereHas('player', function ($q) use ($name) {
                    $q->where('name', 'like', $name);
                });
            }
            $allowedPrizeTypes = ['balance', 'points', 'lottery_ticket', 'physical', 'empty'];
            if (!empty($filter['prize_type']) && in_array($filter['prize_type'], $allowedPrizeTypes, true)) {
                $grid->model()->where('prize_type', $filter['prize_type']);
            }

            $grid->column('id', 'ID')->width(80)->align('center');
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
                $filter->like()->text('player_name')
                    ->placeholder(admin_trans('red_packet.record.player_name'));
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

            // 門店唯讀：所有操作隱藏
            $grid->hideAdd();
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });
        });
    }
}
