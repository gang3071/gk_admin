<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\Player;
use addons\webman\model\PlayerPointsRecord;
use addons\webman\service\PlayerPointsService;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\form\Form;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\response\Msg;
use ExAdmin\ui\response\Response;
use ExAdmin\ui\support\Request;
use Exception;

/**
 * 代理 - 玩家积分管理控制器
 *
 * @author Claude Code
 * @date 2026-09-08
 * @group agent
 */
class AgentPlayerPointsController
{
    /**
     * 验证玩家权限（代理：只能访问绑定到该代理的玩家）
     */
    private function checkPlayerPermission(int $playerId): array|false
    {
        $admin = Admin::user();
        $player = Player::find($playerId);

        if (!$player) {
            return false;
        }

        // 代理：只能访问绑定到该代理的玩家
        if ($player->department_id != $admin->department_id || $player->agent_admin_id != $admin->id) {
            return false;
        }

        return [
            'department_id' => $admin->department_id,
            'agent_admin_id' => $admin->id,
        ];
    }

    /**
     * 积分变动记录列表
     * @auth true
     */
    public function index(array $params = []): Grid
    {
        $playerId = (int)(Request::input('player_id') ?? ($params['player_id'] ?? 0));
        $admin = Admin::user();

        // 获取参数
        $page = Request::input('ex_admin_page', 1);
        $size = Request::input('ex_admin_size', 20);
        $type = Request::input('ex_admin_filter.type');
        $uuid = Request::input('ex_admin_filter.uuid');

        if ($playerId) {
            // 指定 player_id：查询单一玩家（需通过权限验证）
            $permissionFilter = $this->checkPlayerPermission($playerId);
            if ($permissionFilter === false) {
                return Grid::create([], function (Grid $grid) {
                    $grid->title(admin_trans('player_points.records_title'));
                    $grid->quickSearch(admin_trans('player_points.message.permission_denied'));
                });
            }

            // 获取玩家信息与积分统计
            $player = Player::find($playerId);
            $pointsData = PlayerPointsService::getPlayerPoints($playerId);
        } else {
            // 未指定 player_id：查询本代理全部玩家的记录
            $permissionFilter = [
                'department_id' => $admin->department_id,
                'agent_admin_id' => $admin->id,
            ];
            $player = null;
            $pointsData = null;
        }

        // 查询数据（应用权限过滤）：指定 player_id 查单一玩家，否则查本代理全部玩家
        $result = PlayerPointsService::getRecords(
            $playerId,
            $page,
            $size,
            $type !== '' ? $type : null,
            $permissionFilter,
            $playerId === 0,
            $uuid !== '' ? $uuid : null
        );
        $records = $result['list'] ?? collect();
        if ($playerId === 0) {
            // 查询本代理全部玩家时补充玩家名称和 UUID，供列表显示
            $list = $records->map(function ($item) {
                $row = $item->toArray();
                $row['player_name'] = $item->player->name ?? ($item->player->account ?? '');
                $row['player_uuid'] = $item->player->uuid ?? '';
                return $row;
            })->toArray();
        } else {
            $playerUuid = $player->uuid ?? '';
            $list = $records->map(function ($item) use ($playerUuid) {
                $row = $item->toArray();
                $row['player_uuid'] = $playerUuid;
                return $row;
            })->toArray();
        }
        $total = $result['total'] ?? 0;

        return Grid::create($list, function (Grid $grid) use ($player, $pointsData, $total, $list, $playerId) {
            $grid->title(admin_trans('player_points.records_title'));
            $grid->autoHeight();
            $grid->bordered(true);
            $grid->hideDelete();

            // 设置分页数据
            $grid->attr('is_mongo', true);
            $grid->attr('is_mongo_total', $total);
            $grid->attr('mongo_model', $list);

            // 添加顶部统计卡片（仅指定单一玩家时显示）
            if ($player && $pointsData) {
                $grid->header(function () use ($player, $pointsData) {
                    return [
                        ['label' => admin_trans('player_points.statistics.player_account'), 'value' => $player->username ?? $player->name],
                        ['label' => admin_trans('player_points.statistics.available_points'), 'value' => $pointsData['available_points'], 'type' => 'success'],
                        ['label' => admin_trans('player_points.statistics.frozen_points'), 'value' => $pointsData['frozen_points'], 'type' => 'warning'],
                        ['label' => admin_trans('player_points.statistics.total_points'), 'value' => $pointsData['total_points'], 'type' => 'primary'],
                    ];
                });
            }

            // 列定义
            $grid->column('id', admin_trans('player_points.fields.id'))->width(80)->align('center');

            // 查询本代理全部玩家时，显示玩家信息
            if ($playerId === 0) {
                $grid->column('player_name', admin_trans('player_points.fields.player_name'))->width(160)->align('center');
            }
            $grid->column('player_uuid', admin_trans('player_points.fields.player_uuid'))->width(220)->align('center')->copyable();
            $grid->column('type_desc', admin_trans('player_points.fields.type'))->width(120)->align('center');
            $grid->column('points', admin_trans('player_points.fields.points'))
                ->width(120)
                ->align('center')
                ->display(function ($value) {
                    if ($value > 0) {
                        return Html::raw("<span style='color: #52c41a; font-weight: bold'>+{$value}</span>");
                    } elseif ($value < 0) {
                        return Html::raw("<span style='color: #ff4d4f; font-weight: bold'>{$value}</span>");
                    } else {
                        return Html::raw("<span>{$value}</span>");
                    }
                });
            $grid->column('points_before', admin_trans('player_points.fields.points_before'))->width(120)->align('center');
            $grid->column('points_after', admin_trans('player_points.fields.points_after'))->width(120)->align('center');
            $grid->column('remark', admin_trans('player_points.fields.remark'))->width(250);
            $grid->column('admin_name', admin_trans('player_points.fields.admin_name'))->width(120)->align('center')
                ->display(function ($val) {
                    // 系统发放（队列写入 admin_name='system'）显示为「系统」
                    return $val === 'system' ? admin_trans('admin.system') : $val;
                });
            $grid->column('admin_ip', admin_trans('player_points.fields.admin_ip'))->width(150)->align('center');
            $grid->column('created_at', admin_trans('player_points.fields.created_at'))->width(180)->align('center');

            // 筛选器
            $grid->filter(function (Filter $filter) {
                $filter->eq()->text('uuid')
                    ->style(['width' => '220px'])
                    ->placeholder(admin_trans('player_points.fields.player_uuid'));
                $filter->eq()->select('type')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player_points.fields.type'))
                    ->options([
                        PlayerPointsRecord::TYPE_BETTING_SUMMARY => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_BETTING_SUMMARY),
                        PlayerPointsRecord::TYPE_EXCHANGE => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_EXCHANGE),
                        PlayerPointsRecord::TYPE_EXPIRE => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_EXPIRE),
                        PlayerPointsRecord::TYPE_ADMIN_ADJUST => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_ADMIN_ADJUST),
                        PlayerPointsRecord::TYPE_ACTIVITY => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_ACTIVITY),
                        PlayerPointsRecord::TYPE_REFUND => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_REFUND),
                        PlayerPointsRecord::TYPE_POINTS_ADD => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_POINTS_ADD),
                        PlayerPointsRecord::TYPE_POINTS_DEDUCT => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_POINTS_DEDUCT),
                        PlayerPointsRecord::TYPE_POINTS_FREEZE    => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_POINTS_FREEZE),
                        PlayerPointsRecord::TYPE_POINTS_UNFREEZE  => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_POINTS_UNFREEZE),
                        PlayerPointsRecord::TYPE_TRANSFER_OUT        => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_TRANSFER_OUT),
                        PlayerPointsRecord::TYPE_TRANSFER_IN         => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_TRANSFER_IN),
                        PlayerPointsRecord::TYPE_STEEL_BALL_JACKPOT  => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_STEEL_BALL_JACKPOT),
                        PlayerPointsRecord::TYPE_PROMOTE_POINTS      => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_PROMOTE_POINTS),
                        PlayerPointsRecord::TYPE_RED_PACKET          => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_RED_PACKET),
                        PlayerPointsRecord::TYPE_SPIN_ACTIVITY       => admin_trans('player_points.type.' . PlayerPointsRecord::TYPE_SPIN_ACTIVITY),
                    ]);
            });
            $grid->expandFilter(false);

            $grid->actions(function (Actions $actions, $data) {
                $actions->hideDel();
            })->align('center');
        });
    }

    /**
     * 增加积分表单
     * @auth true
     */
    public function addPoints(): Form
    {
        $data = Request::input();
        // ExAdmin 提交時表單欄位包在 data 鍵內，需併入才能取得 player_id
        $data += (array)($data['data'] ?? []);

        // 验证权限
        if ($this->checkPlayerPermission($data['player_id'] ?? 0) === false) {
            return message_error(admin_trans('player_points.message.permission_denied'));
        }

        $player = Player::find($data['player_id']);
        if (!$player) {
            return message_error(admin_trans('player_points.message.player_not_found'));
        }

        return Form::create(new Player(), function (Form $form) use ($data, $player) {
            $form->labelWidth('120px');
            $form->hidden('player_id')->value($data['player_id']);
            $form->text('username', admin_trans('player_points.fields.player_name'))
                ->value($player->username ?? $player->name ?? '')
                ->disabled();
            $form->number('points', admin_trans('player_points.form.points_amount'))
                ->min(1)
                ->required();
            $form->textarea('remark', admin_trans('player_points.fields.remark'))
                ->required()
                ->placeholder(admin_trans('player_points.form.remark_placeholder'));

            $form->saving(function (Form $form) use ($data) {
                try {
                    $admin = Admin::user();
                    $adminInfo = [
                        'admin_id' => $admin['id'] ?? 0,
                        'admin_name' => $admin['nickname'] ?? admin_trans('admin.system'),
                        'admin_ip' => request()->getRealIp(),
                    ];

                    PlayerPointsService::addPoints(
                        (int)$data['player_id'],
                        abs((int)($data['points'] ?? 0)),
                        $data['remark'] ?? admin_trans('player_points.action.add_points'),
                        $adminInfo,
                        PlayerPointsRecord::TYPE_POINTS_ADD,
                        PlayerPointsRecord::SOURCE_POINTS
                    );
                    return message_success(admin_trans('player_points.message.add_success'));
                } catch (Exception $e) {
                    return message_error(admin_trans('player_points.message.add_failed') . '：' . $e->getMessage());
                }
            });
        });
    }

    /**
     * 扣除积分表单
     * @auth true
     */
    public function deductPoints(): Form
    {
        $data = Request::input();
        // ExAdmin 提交時表單欄位包在 data 鍵內，需併入才能取得 player_id
        $data += (array)($data['data'] ?? []);

        // 验证权限
        if ($this->checkPlayerPermission($data['player_id'] ?? 0) === false) {
            return message_error(admin_trans('player_points.message.permission_denied'));
        }

        $player = Player::find($data['player_id']);
        if (!$player) {
            return message_error(admin_trans('player_points.message.player_not_found'));
        }

        // 获取当前积分
        $pointsData = PlayerPointsService::getPlayerPoints($data['player_id']);
        $availablePoints = $pointsData['available_points'];

        return Form::create(new Player(), function (Form $form) use ($data, $player, $availablePoints) {
            $form->labelWidth('120px');
            $form->hidden('player_id')->value($data['player_id']);
            $form->text('username', admin_trans('player_points.fields.player_name'))
                ->value($player->username ?? $player->name ?? '')
                ->disabled();
            $form->text('current_points', admin_trans('player_points.form.current_points'))
                ->value($availablePoints)
                ->disabled();
            $form->number('points', admin_trans('player_points.form.points_amount'))
                ->min(1)
                ->max($availablePoints)
                ->required();
            $form->textarea('remark', admin_trans('player_points.fields.remark'))
                ->required()
                ->placeholder(admin_trans('player_points.form.remark_placeholder'));

            $form->saving(function (Form $form) use ($data) {
                try {
                    $admin = Admin::user();
                    $adminInfo = [
                        'admin_id' => $admin['id'] ?? 0,
                        'admin_name' => $admin['nickname'] ?? admin_trans('admin.system'),
                        'admin_ip' => request()->getRealIp(),
                    ];

                    PlayerPointsService::deductPoints(
                        (int)$data['player_id'],
                        abs((int)($data['points'] ?? 0)),
                        $data['remark'] ?? admin_trans('player_points.action.deduct_points'),
                        $adminInfo,
                        PlayerPointsRecord::TYPE_POINTS_DEDUCT,
                        PlayerPointsRecord::SOURCE_POINTS
                    );
                    return message_success(admin_trans('player_points.message.deduct_success'));
                } catch (Exception $e) {
                    return message_error(admin_trans('player_points.message.deduct_failed') . '：' . $e->getMessage());
                }
            });
        });
    }

    /**
     * 冻结积分表单
     * @auth true
     */
    public function freezePoints(): Form
    {
        $data = Request::input();
        // ExAdmin 提交時表單欄位包在 data 鍵內，需併入才能取得 player_id
        $data += (array)($data['data'] ?? []);

        // 验证权限
        if ($this->checkPlayerPermission($data['player_id'] ?? 0) === false) {
            return message_error(admin_trans('player_points.message.permission_denied'));
        }

        $player = Player::find($data['player_id']);
        if (!$player) {
            return message_error(admin_trans('player_points.message.player_not_found'));
        }

        // 获取当前积分
        $pointsData = PlayerPointsService::getPlayerPoints($data['player_id']);
        $availablePoints = $pointsData['available_points'];

        return Form::create(new Player(), function (Form $form) use ($data, $player, $availablePoints) {
            $form->labelWidth('120px');
            $form->hidden('player_id')->value($data['player_id']);
            $form->text('username', admin_trans('player_points.fields.player_name'))
                ->value($player->username ?? $player->name ?? '')
                ->disabled();
            $form->text('current_points', admin_trans('player_points.form.current_points'))
                ->value($availablePoints)
                ->disabled();
            $form->number('points', admin_trans('player_points.form.points_amount'))
                ->min(1)
                ->max($availablePoints)
                ->required();
            $form->textarea('remark', admin_trans('player_points.fields.remark'))
                ->required()
                ->placeholder(admin_trans('player_points.form.remark_placeholder'));

            $form->saving(function (Form $form) use ($data) {
                try {
                    $admin = Admin::user();
                    $adminInfo = [
                        'admin_id' => $admin['id'] ?? 0,
                        'admin_name' => $admin['nickname'] ?? admin_trans('admin.system'),
                        'admin_ip' => request()->getRealIp(),
                    ];

                    PlayerPointsService::freezePoints(
                        (int)$data['player_id'],
                        abs((int)($data['points'] ?? 0)),
                        $data['remark'] ?? admin_trans('player_points.action.freeze_points'),
                        $adminInfo,
                        PlayerPointsRecord::TYPE_POINTS_FREEZE,
                        PlayerPointsRecord::SOURCE_POINTS
                    );
                    return message_success(admin_trans('player_points.message.freeze_success'));
                } catch (Exception $e) {
                    return message_error(admin_trans('player_points.message.freeze_failed') . '：' . $e->getMessage());
                }
            });
        });
    }

    /**
     * 解冻积分表单
     * @auth true
     */
    public function unfreezePoints(): Form
    {
        $data = Request::input();
        // ExAdmin 提交時表單欄位包在 data 鍵內，需併入才能取得 player_id
        $data += (array)($data['data'] ?? []);

        // 验证权限
        if ($this->checkPlayerPermission($data['player_id'] ?? 0) === false) {
            return message_error(admin_trans('player_points.message.permission_denied'));
        }

        $player = Player::find($data['player_id']);
        if (!$player) {
            return message_error(admin_trans('player_points.message.player_not_found'));
        }

        // 获取当前积分
        $pointsData = PlayerPointsService::getPlayerPoints($data['player_id']);
        $frozenPoints = $pointsData['frozen_points'];

        return Form::create(new Player(), function (Form $form) use ($data, $player, $frozenPoints) {
            $form->labelWidth('120px');
            $form->hidden('player_id')->value($data['player_id']);
            $form->text('username', admin_trans('player_points.fields.player_name'))
                ->value($player->username ?? $player->name ?? '')
                ->disabled();
            $form->text('frozen_points', admin_trans('player_points.form.current_frozen_points'))
                ->value($frozenPoints)
                ->disabled();
            $form->number('points', admin_trans('player_points.form.points_amount'))
                ->min(1)
                ->max($frozenPoints)
                ->required();
            $form->textarea('remark', admin_trans('player_points.fields.remark'))
                ->required()
                ->placeholder(admin_trans('player_points.form.remark_placeholder'));

            $form->saving(function (Form $form) use ($data) {
                try {
                    $admin = Admin::user();
                    $adminInfo = [
                        'admin_id' => $admin['id'] ?? 0,
                        'admin_name' => $admin['nickname'] ?? admin_trans('admin.system'),
                        'admin_ip' => request()->getRealIp(),
                    ];

                    PlayerPointsService::unfreezePoints(
                        (int)$data['player_id'],
                        abs((int)($data['points'] ?? 0)),
                        $data['remark'] ?? admin_trans('player_points.action.unfreeze_points'),
                        $adminInfo,
                        PlayerPointsRecord::TYPE_POINTS_UNFREEZE,
                        PlayerPointsRecord::SOURCE_POINTS
                    );
                    return message_success(admin_trans('player_points.message.unfreeze_success'));
                } catch (Exception $e) {
                    return message_error(admin_trans('player_points.message.unfreeze_failed') . '：' . $e->getMessage());
                }
            });
        });
    }
}
