<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\AdminUser;
use addons\webman\model\Channel;
use addons\webman\model\Currency;
use addons\webman\model\Game;
use addons\webman\model\GamePlatform;
use addons\webman\model\NationalInvite;
use addons\webman\model\NationalProfitRecord;
use addons\webman\model\OpenScoreSetting;
use addons\webman\model\Player;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\PlayerDisabledGame;
use addons\webman\model\PlayerLotteryRecord;
use addons\webman\model\PlayerMoneyEditLog;
use addons\webman\model\PlayerPlatformCash;
use addons\webman\model\PlayerRechargeRecord;
use addons\webman\model\PlayerWalletTransfer;
use addons\webman\model\TicketRecord;
use addons\webman\model\VipLevel;
use addons\webman\service\WalletService;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\common\Icon;
use ExAdmin\ui\component\form\Form;
use ExAdmin\ui\component\grid\avatar\Avatar;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\image\Image;
use ExAdmin\ui\component\grid\statistic\Statistic;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\component\layout\layout\Layout;
use ExAdmin\ui\component\layout\Row;
use ExAdmin\ui\response\Response;
use ExAdmin\ui\support\Container;
use ExAdmin\ui\support\Request;
use Exception;
use support\Db;
use support\Log;
use Webman\RedisQueue\Client as queueClient;

/**
 * 账变记录
 * @group channel
 */
class ChannelAgentController
{
    protected $model;

    protected $playerDeliveryRecord;

    protected $storeAgentShiftHandoverRecord;

    public function __construct()
    {
        $this->model = plugin()->webman->config('database.player_model');
        $this->storeAgentShiftHandoverRecord = plugin()->webman->config('database.store_agent_shift_handover_record_model');
        $this->playerDeliveryRecord = plugin()->webman->config('database.player_delivery_record_model');
    }

    /**
     * 店家列表（AdminUser 表的店家账号）
     * 注意：这里查询的是管理账号（AdminUser TYPE_STORE），不是 Player
     * @group channel
     * @auth true
     */
    public function index(): Grid
    {
        /** @var AdminUser $admin */
        $admin = Admin::user();

        return Grid::create(new AdminUser(), function (Grid $grid) use ($admin) {
            $grid->title(admin_trans('channel_agent.store_management'));
            $grid->autoHeight();
            $grid->bordered(true);

            // 查询条件：店家类型 + 数据权限过滤
            $grid->model()
                ->join('admin_department as dept', 'admin_users.department_id', '=', 'dept.id')
                ->leftJoin('admin_users as parent_admin', 'admin_users.parent_admin_id', '=', 'parent_admin.id')
                ->where('admin_users.type', AdminUser::TYPE_STORE)
                ->select([
                    'admin_users.*',
                    'dept.name as department_name',
                    'dept.phone as department_phone',
                    'parent_admin.nickname as parent_agent_name',
                    'parent_admin.username as parent_agent_username'
                ]);

            // 根据账号类型过滤店家
            if ($admin->type === AdminUser::TYPE_AGENT) {
                // 代理：查询本代理下的店家
                $grid->model()->where('admin_users.parent_admin_id', $admin->id);
            } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
                // 渠道：查询同一部门下的所有店家
                $grid->model()->where('parent_admin.department_id', $admin->department_id);
            }

            $grid->model()->orderBy('admin_users.id', 'desc');

            // 获取店家选项列表用于筛选器下拉选择
            $storeOptionsQuery = AdminUser::query()
                ->where('type', AdminUser::TYPE_STORE)
                ->select(['id', 'username', 'nickname']);

            // 根据账号类型过滤店家
            if ($admin->type === AdminUser::TYPE_AGENT) {
                $storeOptionsQuery->where('parent_admin_id', $admin->id);
            } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
                $storeOptionsQuery->where('department_id', $admin->department_id);
            }

            $storeOptions = $storeOptionsQuery->get()
                ->mapWithKeys(function ($store) {
                    $label = $store->nickname ?: $store->username;
                    $label .= " ({$store->username})";
                    return [$store->id => $label];
                })
                ->toArray();

            $grid->column('id', 'ID')->width(80)->sortable()->align('center');

            $grid->column('nickname', admin_trans('channel_agent.fields.store_name'))->display(function ($val, $data) {
                $avatar = !empty($data['avatar'])
                    ? Avatar::create()->src(is_numeric($data['avatar']) ? config('def_avatar.' . $data['avatar']) : $data['avatar'])
                    : Avatar::create()->text(mb_substr($val ?? '', 0, 1));
                return Html::create()->content([
                    $avatar,
                    Html::div()->content($val)->style(['margin-left' => '8px'])
                ]);
            })->width(150);

            $grid->column('username', admin_trans('channel_agent.fields.login_account'))->width(120)->align('center');
            $grid->column('department_phone', admin_trans('channel_agent.fields.contact_phone'))->width(120)->align('center');

            $grid->column('parent_agent_name_display', admin_trans('admin.agent'))->display(function ($val, $data) {
                $agentName = $data['parent_agent_name'] ?: $data['parent_agent_username'];
                if (!empty($agentName)) {
                    return Tag::create($agentName)->color('blue');
                }
                return Tag::create(admin_trans('admin.unassigned'))->color('default');
            })->width(120)->align('center');

            $grid->column('department_name', admin_trans('channel_agent.fields.department_name'))->width(150)->ellipsis(true);

            // 分润比例
            $grid->column('agent_commission', admin_trans('channel_agent.fields.agent_commission'))->display(function ($value) {
                if (is_null($value) || $value === '') {
                    return Tag::create(admin_trans('channel_agent.tag.not_set'))->color('default');
                }
                return Tag::create($value . '%')->color('orange');
            })->width(100)->align('center');

            $grid->column('channel_commission', admin_trans('channel_agent.fields.channel_commission'))->display(function ($value) {
                if (is_null($value) || $value === '') {
                    return Tag::create(admin_trans('channel_agent.tag.not_set'))->color('default');
                }
                return Tag::create($value . '%')->color('blue');
            })->width(100)->align('center');

            $grid->column('status', admin_trans('channel_agent.fields.status'))->display(function ($value) {
                return match ($value) {
                    0 => Tag::create(admin_trans('channel_agent.tag.disabled'))->color('red'),
                    1 => Tag::create(admin_trans('channel_agent.tag.normal'))->color('green'),
                    default => '',
                };
            })->width(80)->align('center');

            $grid->column('created_at', admin_trans('channel_agent.fields.created_at'))->width(160)->align('center');

            $grid->filter(function (Filter $filter) use ($admin, $storeOptions) {
                // 店家下拉选择
                $filter->eq()->select('admin_users.id')
                    ->placeholder(admin_trans('channel_agent.filter.select_store'))
                    ->options(['' => admin_trans('public_msg.all')] + $storeOptions)
                    ->style(['width' => '300px']);

                $filter->eq()->select('admin_users.status')
                    ->placeholder(admin_trans('channel_agent.placeholder.status'))
                    ->options([
                        1 => admin_trans('channel_agent.status_options.normal'),
                        0 => admin_trans('channel_agent.status_options.disabled')
                    ])
                    ->style(['width' => '150px']);

                $filter->like()->text('admin_users.username')->placeholder(admin_trans('channel_agent.placeholder.login_account'));
                $filter->like()->text('admin_users.nickname')->placeholder(admin_trans('channel_agent.placeholder.store_name'));
                $filter->like()->text('dept.phone')->placeholder(admin_trans('channel_agent.placeholder.contact_phone'));

                // 代理筛选（仅渠道可用）
                if ($admin->type === AdminUser::TYPE_CHANNEL) {
                    $filter->eq()->select('admin_users.parent_admin_id')
                        ->showSearch()
                        ->style(['width' => '200px'])
                        ->dropdownMatchSelectWidth()
                        ->placeholder(admin_trans('admin.agent'))
                        ->remoteOptions(admin_url([
                            'addons-webman-controller-ChannelAgentController',
                            'getAgentOptionsForFilter'
                        ]));
                }

                $filter->between()->dateTimeRange('admin_users.created_at')
                    ->placeholder([admin_trans('channel_agent.placeholder.start_time'), admin_trans('channel_agent.placeholder.end_time')]);
            });

            $grid->actions(function (Actions $actions) {
                $actions->hideEdit();
                $actions->hideDel();
            });

            $grid->hideDelete();
            $grid->hideSelection();
            $grid->expandFilter(false);
        });
    }

    /**
     * 设备列表（普通玩家设备）
     * 注意：这里查询的是 Player 表中的普通玩家，不是推广员
     * @group channel
     * @auth true
     */
    public function machineList(): Grid
    {
        /** @var AdminUser $admin */
        $admin = Admin::user();

        // 预加载渠道的 VIP 等级列表
        $channelVipLevels = VipLevel::query()
            ->where('department_id', $admin->department_id)
            ->where('status', VipLevel::STATUS_ENABLED)
            ->orderBy('sort', 'asc')
            ->get(['id', 'name', 'sort', 'upgrade_bet_amount'])
            ->keyBy('sort');

        $page = Request::input('ex_admin_page', 1);
        $size = Request::input('ex_admin_size', 20);
        $requestFilter = Request::input('ex_admin_filter', []);
        $exAdminSortBy = Request::input('ex_admin_sort_by', '');
        $exAdminSortField = Request::input('ex_admin_sort_field', '');
        // 查询设备（Player 表中 is_promoter=0 的普通玩家）
        $query = Player::query()->with(['the_last_player_login_record', 'storeAdmin'])
            ->select([
                'player.*',
                'player_extend.recharge_amount',
                'player_extend.withdraw_amount',
                'player_extend.machine_put_point',
                'player_promoter.name as promoter_name',
                'store_admin.username as store_admin_username',
                'store_admin.nickname as store_admin_nickname',
                // VIP等级字段
                'vip_level.name as vip_level_name',
                'vip_level.sort as vip_level_sort',
                'vip_level.upgrade_bet_amount as current_upgrade_bet_amount',
                'vip_retain_period.period_bet_amount as period_bet_amount',
                // 彩金累计（子查询，用于排序）
                Db::raw('(SELECT COALESCE(SUM(amount), 0) FROM player_lottery_record WHERE player_lottery_record.player_id = player.id AND player_lottery_record.status = 1) as lottery_amount'),
                // 小计 = 开分 - 洗分（用于排序）
                Db::raw('(COALESCE(player_extend.recharge_amount, 0) - COALESCE(player_extend.withdraw_amount, 0)) as subtotal'),
            ])
            // 移除不必要的 channel JOIN（未在查询中使用）
            ->leftjoin('player_promoter', 'player.recommend_id', '=', 'player_promoter.player_id')
            ->leftjoin('admin_users as store_admin', 'player.store_admin_id', '=', 'store_admin.id')
            ->leftjoin('player_extend', 'player.id', '=', 'player_extend.player_id')
            // VIP等级关联
            ->leftjoin('vip_level', 'player.vip_level_id', '=', 'vip_level.id')
            // LEFT JOIN 保级周期（获取当前周期内打码量）
            ->leftJoin('player_vip_period as vip_retain_period', function ($join) {
                $join->on('player.id', '=', 'vip_retain_period.player_id')
                    ->on('player.vip_level_id', '=', 'vip_retain_period.vip_level_id')
                    ->where('vip_retain_period.period_type', '=', 'retain')
                    ->where('vip_retain_period.status', '=', 1);
            })
            ->where('player.type', Player::TYPE_PLAYER)
            ->where('player.is_promoter', 0);

        // 根据账号类型过滤设备
        if ($admin->type === AdminUser::TYPE_STORE) {
            // 店家：查询本店家下的设备
            $query->where('player.store_admin_id', $admin->id);
        } elseif ($admin->type === AdminUser::TYPE_AGENT) {
            // 代理：查询所有下级店家的设备
            $storeIds = $admin->childStores()
                ->where('type', AdminUser::TYPE_STORE)
                ->pluck('id')
                ->toArray();
            if (empty($storeIds)) {
                // 代理没有下级店家，返回空结果
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('player.store_admin_id', $storeIds);
            }
        } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
            // 渠道：查询同一部门下的所有设备
            $query->where('player.department_id', $admin->department_id);
        }

        if (!empty($requestFilter)) {
            // 设备ID筛选
            if (isset($requestFilter['player_id']) && $requestFilter['player_id'] !== '') {
                $query->where('player.id', $requestFilter['player_id']);
            }
            // VIP等级筛选
            if (isset($requestFilter['vip_level_id']) && $requestFilter['vip_level_id'] !== '') {
                $query->where('player.vip_level_id', $requestFilter['vip_level_id']);
            }
            if (!empty($requestFilter['created_at_start'])) {
                $query->where('player.created_at', '>=', $requestFilter['created_at_start']);
            }
            if (!empty($requestFilter['created_at_end'])) {
                $query->where('player.created_at', '<=', $requestFilter['created_at_end']);
            }
            // 推广员筛选（独立模块，保留）
            if (!empty($requestFilter['recommend_id'])) {
                $query->where('player.recommend_id', $requestFilter['recommend_id']);
            }
            // 店家筛选
            if (!empty($requestFilter['store_admin_id'])) {
                $query->where('player.store_admin_id', $requestFilter['store_admin_id']);
            }
            if (!empty($requestFilter['phone'])) {
                $query->where('player.phone', 'like', '%' . $requestFilter['phone'] . '%');
            }
            if (!empty($requestFilter['uuid'])) {
                $query->where('player.uuid', 'like', '%' . $requestFilter['uuid'] . '%');
            }
            if (!empty($requestFilter['name'])) {
                $query->where('player.name', 'like', '%' . $requestFilter['name'] . '%');
            }
        }
        $totalNum = clone $query;
        $total = $totalNum->count();

        // 处理特殊排序字段映射
        $sortFieldMapping = [
            'vip_level_name' => 'vip_level_sort',
        ];

        // 打码量排序：聚合 join 仅在按打码列排序时挂载（count 之后挂，保持 count 轻量），
        // 口径与页内批量统计一致（dataAuth 全局作用域自动生效）
        $sortNeedsElectronicBet = ($exAdminSortField === 'electronic_bet_amount' && $exAdminSortBy !== '');
        $sortNeedsMachineBet = ($exAdminSortField === 'machine_bet_amount' && $exAdminSortBy !== '');
        $sortNeedsTotalBet = ($exAdminSortField === 'total_bet_amount' && $exAdminSortBy !== '');

        if ($sortNeedsElectronicBet || $sortNeedsMachineBet || $sortNeedsTotalBet) {
            // 当前账号可见玩家集合（聚合 join 限定范围内 GROUP BY，避免全站聚合），与上方查询条件同口径
            $visiblePlayerIds = Player::query()
                ->select('id')
                ->where('type', Player::TYPE_PLAYER)
                ->where('is_promoter', 0);
            if ($admin->type === AdminUser::TYPE_STORE) {
                $visiblePlayerIds->where('store_admin_id', $admin->id);
            } elseif ($admin->type === AdminUser::TYPE_AGENT) {
                $storeIds = $admin->childStores()
                    ->where('type', AdminUser::TYPE_STORE)
                    ->pluck('id')
                    ->toArray();
                if (empty($storeIds)) {
                    $visiblePlayerIds->whereRaw('1 = 0');
                } else {
                    $visiblePlayerIds->whereIn('store_admin_id', $storeIds);
                }
            } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
                $visiblePlayerIds->where('department_id', $admin->department_id);
            }
        }
        if ($sortNeedsElectronicBet || $sortNeedsTotalBet) {
            $eleSub = \addons\webman\model\PlayGameRecord::query()
                ->selectRaw('player_id, COALESCE(SUM(bet), 0) as electronic_bet_amount')
                // 电子打码量：过滤结算状态为已取消的订单
                ->where('settlement_status', '!=', \addons\webman\model\PlayGameRecord::SETTLEMENT_STATUS_CANCELLED)
                ->whereIn('player_id', $visiblePlayerIds)
                ->groupBy('player_id');
            $query->leftJoinSub($eleSub, 'electronic_bet_stats', function ($join) {
                $join->on('player.id', '=', 'electronic_bet_stats.player_id');
            });
            $sortFieldMapping['electronic_bet_amount'] = 'electronic_bet_stats.electronic_bet_amount';
        }
        if ($sortNeedsMachineBet || $sortNeedsTotalBet) {
            $machineSub = \addons\webman\model\PlayerGameLog::query()
                ->selectRaw('player_id, COALESCE(SUM(chip_amount), 0) as machine_bet_amount')
                ->whereIn('player_id', $visiblePlayerIds)
                ->groupBy('player_id');
            $query->leftJoinSub($machineSub, 'machine_bet_stats', function ($join) {
                $join->on('player.id', '=', 'machine_bet_stats.player_id');
            });
            $sortFieldMapping['machine_bet_amount'] = 'machine_bet_stats.machine_bet_amount';
        }
        if ($sortNeedsTotalBet) {
            // 总打码 = 电子 + 机台（与列表展示口径一致）
            $sortFieldMapping['total_bet_amount'] = Db::raw('(COALESCE(electronic_bet_stats.electronic_bet_amount, 0) + COALESCE(machine_bet_stats.machine_bet_amount, 0))');
        }

        $actualSortField = $sortFieldMapping[$exAdminSortField] ?? $exAdminSortField;

        $list = $query->forPage($page, $size)
            ->when(!empty($exAdminSortField) && !empty($exAdminSortBy),
                function ($query) use ($actualSortField, $exAdminSortBy) {
                    $query->orderBy($actualSortField, $exAdminSortBy);
                }, function ($query) {
                    $query->orderBy('id', 'asc');
                })
            ->get()
            ->toArray();

        // 🚀 批量从 Redis 获取余额（优化性能）
        if (!empty($list)) {
            $playerIds = array_column($list, 'id');
            $balances = WalletService::getBatchBalance($playerIds, PlayerPlatformCash::PLATFORM_SELF);

            // 电子打码量（仅当前页；过滤结算状态为已取消的订单）
            $electronicBetByPlayer = \addons\webman\model\PlayGameRecord::query()
                ->whereIn('player_id', $playerIds)
                ->where('settlement_status', '!=', \addons\webman\model\PlayGameRecord::SETTLEMENT_STATUS_CANCELLED)
                ->groupBy('player_id')
                ->selectRaw('player_id, COALESCE(SUM(bet), 0) as total_bet')
                ->pluck('total_bet', 'player_id');

            // 机台打码量（仅当前页）
            $machineBetByPlayer = \addons\webman\model\PlayerGameLog::query()
                ->whereIn('player_id', $playerIds)
                ->groupBy('player_id')
                ->selectRaw('player_id, COALESCE(SUM(chip_amount), 0) as total_chip')
                ->pluck('total_chip', 'player_id');

            // 体验券：已领取/已使用（仅当前页批量补齐）
            $experienceByPlayer = TicketRecord::experienceStatsByPlayer($playerIds);
            $experienceTotalLimit = (int)(config('voucher.experience.total_limit') ?? 5);

            // 将 Redis 缓存余额合并到列表数据中，并修正精度
            foreach ($list as &$item) {
                $item['money'] = number_format($balances[$item['id']] ?? 0.0, 2, '.', '');
                // 打码量：电子 / 机台 / 总（电子 + 机台）
                $item['electronic_bet_amount'] = floatval($electronicBetByPlayer[$item['id']] ?? 0);
                $item['machine_bet_amount'] = floatval($machineBetByPlayer[$item['id']] ?? 0);
                $item['total_bet_amount'] = $item['electronic_bet_amount'] + $item['machine_bet_amount'];
                // 体验券：已领取 / 已使用 / 剩余可领取（= 总可领取 − 已领取，领完封顶为 0）
                $experienceStats = $experienceByPlayer[$item['id']] ?? ['claimed' => 0, 'used' => 0];
                $item['experience_claimed_count'] = $experienceStats['claimed'];
                $item['experience_used_count'] = $experienceStats['used'];
                $item['experience_remain_count'] = max(0, $experienceTotalLimit - $experienceStats['claimed']);
            }
            unset($item);
        }

        // 计算纯开分金额（扣除投钞后），用于展示
        foreach ($list as &$item) {
            $rechargeAmount = floatval($item['recharge_amount'] ?? 0);
            $machinePutPoint = floatval($item['machine_put_point'] ?? 0);
            $item['pure_recharge_amount'] = bcsub($rechargeAmount, $machinePutPoint, 2);
        }

        // 获取设备选项列表用于筛选器下拉选择
        $playerOptionsQuery = Player::query()
            ->where('type', Player::TYPE_PLAYER)
            ->where('is_promoter', 0)
            ->select(['id', 'name', 'uuid']);

        // 根据账号类型过滤设备
        if ($admin->type === AdminUser::TYPE_STORE) {
            $playerOptionsQuery->where('store_admin_id', $admin->id);
        } elseif ($admin->type === AdminUser::TYPE_AGENT) {
            $storeIds = $admin->childStores()
                ->where('type', AdminUser::TYPE_STORE)
                ->pluck('id')
                ->toArray();
            if (!empty($storeIds)) {
                $playerOptionsQuery->whereIn('store_admin_id', $storeIds);
            } else {
                $playerOptionsQuery->whereRaw('1 = 0');
            }
        } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
            $playerOptionsQuery->where('department_id', $admin->department_id);
        }

        $playerOptions = $playerOptionsQuery->orderBy('id', 'desc')
            ->get()
            ->mapWithKeys(function ($player) {
                $label = $player->name
                    ? "{$player->name} (ID: {$player->id})"
                    : "ID: {$player->id}";
                if ($player->uuid) {
                    $label .= " - {$player->uuid}";
                }
                return [$player->id => $label];
            })
            ->toArray();

        return Grid::create($list, function (Grid $grid) use ($admin, $total, $list, $playerOptions, $channelVipLevels) {
            $grid->title(admin_trans('player.title'));
            $grid->autoHeight();
            $grid->bordered(true);
            $grid->column('id', admin_trans('player.fields.id'))->fixed(true)->align('center');
            $grid->column('name', admin_trans('player.fields.device_name'))->display(function ($val, $data) {
                $image = !empty($data['avatar']) ? Avatar::create()->src(is_numeric($data['avatar']) ? config('def_avatar.' . $data['avatar']) : $data['avatar']) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($val)
                ]);
            })->width('100px')->ellipsis(true)->fixed(true)->align('center');
            $grid->column('uuid', admin_trans('player.fields.device_uuid'))->fixed(true)->ellipsis(true)->align('center');

            // VIP等级列
            $grid->column('vip_level_name', admin_trans('player.fields.vip_level'))
                ->display(function ($value, $data) use ($channelVipLevels) {
                    $levelName = $value;
                    if (empty($levelName)) {
                        $minLevel = $channelVipLevels->first();
                        $levelName = $minLevel ? $minLevel->name : '-';
                    }
                    if ($levelName === '-') {
                        return '-';
                    }

                    $currentSort = $data['vip_level_sort'] ?? 0;
                    if ($currentSort == 0) {
                        $minLevel = $channelVipLevels->first();
                        $currentSort = $minLevel ? $minLevel->sort : 0;
                    }
                    $nextLevel = $channelVipLevels->where('sort', '>', $currentSort)->first();

                    // 计算打码进度（使用当前周期内打码量，非累计总打码量）
                    $periodBetAmount = floatval($data['period_bet_amount'] ?? 0);
                    $currentUpgradeBet = floatval($data['current_upgrade_bet_amount'] ?? 0);

                    $progress = 0;
                    $progressText = '';
                    if ($currentUpgradeBet > 0) {
                        // 进度 = 周期内打码量 / 当前等级升级要求 * 100
                        $progress = min(100, max(0, ($periodBetAmount / $currentUpgradeBet) * 100));
                        $progressText = number_format($periodBetAmount, 0) . ' / ' . number_format($currentUpgradeBet, 0);
                    } elseif (!$nextLevel) {
                        // 已是最高等级
                        $progress = 100;
                        $progressText = admin_trans('player.fields.vip_max_level');
                    } else {
                        $progressText = number_format($periodBetAmount, 0);
                    }

                    $content = [
                        Tag::create($levelName)->color('purple'),
                        Html::div()->content([
                            Html::create($progressText)->style(['font-size' => '12px', 'color' => '#666']),
                        ]),
                    ];

                    if ($currentUpgradeBet > 0) {
                        $content[] = \ExAdmin\ui\component\feedback\Progress::create()
                            ->percent(round($progress, 1))
                            ->showInfo(false)
                            ->size('small')
                            ->style(['margin-top' => '4px', 'width' => '100px']);
                    }

                    return Html::create()->content($content)->style(['display' => 'flex', 'flex-direction' => 'column', 'align-items' => 'center']);
                })
                ->sortable()->align('center')->width(180);
            $grid->column('money',
                admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))->display(function (
                $val
            ) {
                return Tag::create($val)->color('orange');
            })->align('center');
            $grid->column('store_admin_name', admin_trans('admin.store'))->display(function ($val, $data) {
                $storeName = $data['store_admin_nickname'] ?: $data['store_admin_username'];
                if (!empty($storeName)) {
                    return Html::create()->content([
                        Tag::create($storeName)->color('blue')
                    ]);
                }
                return Html::create()->content([
                    Tag::create(admin_trans('admin.unassigned'))->color('default')
                ]);
            })->ellipsis(true)->align('center');
            // 体验券：已领取 / 已使用 / 剩余可领取（标签卡片；导出时输出纯文本）
            $grid->column('experience_claimed_count', admin_trans('player.fields.experience_ticket'))->display(function ($val, $data) {
                return Html::create()->content([
                    Tag::create(admin_trans('player.fields.experience_ticket_claimed') . ' ' . (int)($data['experience_claimed_count'] ?? 0))->color('green'),
                    Tag::create(admin_trans('player.fields.experience_ticket_used') . ' ' . (int)($data['experience_used_count'] ?? 0))->color('orange'),
                    Tag::create(admin_trans('player.fields.experience_ticket_remain') . ' ' . (int)($data['experience_remain_count'] ?? 0))->color('blue'),
                ])->style(['display' => 'inline-flex', 'gap' => '4px']);
            })->export(function ($val, $data) {
                return admin_trans('player.fields.experience_ticket_claimed') . ' ' . (int)($data['experience_claimed_count'] ?? 0)
                    . ' / ' . admin_trans('player.fields.experience_ticket_used') . ' ' . (int)($data['experience_used_count'] ?? 0)
                    . ' / ' . admin_trans('player.fields.experience_ticket_remain') . ' ' . (int)($data['experience_remain_count'] ?? 0);
            })->align('center')->width(230);
            $grid->column('recharge_amount', admin_trans('channel_agent.fields.recharge_amount'))->display(function ($value, $data) {
                // 累计开分需要扣除投钞金额（因为开分字段已包含投钞）
                $pureRecharge = $data['pure_recharge_amount'] ?? 0;
                return number_format(floatval($pureRecharge), 2);
            })->sortable()->width('100px')->align('center');
            $grid->column('withdraw_amount', admin_trans('channel_agent.fields.withdraw_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width('100px')->align('center');
            $grid->column('machine_put_point', admin_trans('channel_agent.fields.machine_put_point'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width('100px')->align('center');
            $grid->column('lottery_amount', admin_trans('channel_agent.fields.lottery_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width('100px')->align('center');
            // 打码量：电子（过滤已取消）/ 机台 / 总
            $grid->column('electronic_bet_amount', admin_trans('player.electronic_bet_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width('100px')->align('center');
            $grid->column('machine_bet_amount', admin_trans('player.machine_bet_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width('100px')->align('center');
            $grid->column('total_bet_amount', admin_trans('player.total_bet_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width('100px')->align('center');
            $grid->column('subtotal', admin_trans('channel_agent.fields.subtotal'))->display(function ($value) {
                $color = $value >= 0 ? '#3f8600' : '#cf1322';
                return Html::create(number_format(floatval($value), 2))->style(['color' => $color, 'fontWeight' => 'bold']);
            })->sortable()->width('100px')->align('center');
            $grid->column('status', admin_trans('player.fields.status'))->display(function ($value) {
                return match ($value) {
                    0 => Tag::create(admin_trans('admin.close'))->color('red'),
                    1 => Tag::create(admin_trans('admin.open'))->color('green'),
                    default => '',
                };
            })->ellipsis(true)->align('center');
            $grid->column('status_transfer',
                admin_trans('player.fields.status_transfer'))->display(function ($value) {
                return match ($value) {
                    0 => Tag::create(admin_trans('admin.close'))->color('red'),
                    1 => Tag::create(admin_trans('admin.open'))->color('green'),
                    default => '',
                };
            })->ellipsis(true)->align('center');
            $grid->column('status_offline_open', admin_trans('player.fields.status_offline_open'))->display(function (
                $value
            ) {
                return match ($value) {
                    0 => Tag::create(admin_trans('admin.close'))->color('red'),
                    1 => Tag::create(admin_trans('admin.open'))->color('green'),
                    default => '',
                };
            })->ellipsis(true)->align('center');
            $grid->column('status_baccarat', admin_trans('player.fields.status_baccarat'))->display(function ($value) {
                return match ($value) {
                    0 => Tag::create(admin_trans('admin.close'))->color('red'),
                    1 => Tag::create(admin_trans('admin.open'))->color('green'),
                    default => '',
                };
            })->ellipsis(true)->align('center');
            $grid->column('created_at', admin_trans('player.fields.created_at'))->ellipsis(true)->align('center');
            // VIP等级选项
            $vipLevelOptions = ['' => admin_trans('public_msg.all')];
            foreach ($channelVipLevels as $level) {
                $vipLevelOptions[$level->id] = $level->name;
            }

            $grid->filter(function (Filter $filter) use ($admin, $playerOptions, $vipLevelOptions) {
                // 设备下拉选择
                $filter->eq()->select('player_id')
                    ->placeholder(admin_trans('player.filter.select_device'))
                    ->options(['' => admin_trans('public_msg.all')] + $playerOptions)
                    ->style(['width' => '300px']);

                $filter->like()->text('name')->placeholder(admin_trans('player.fields.device_name'));
                $filter->like()->text('phone')->placeholder(admin_trans('player.fields.phone'));
                $filter->like()->text('uuid')->placeholder(admin_trans('player.fields.device_uuid'));

                // VIP等级筛选
                $filter->eq()->select('vip_level_id')
                    ->placeholder(admin_trans('player.fields.vip_level'))
                    ->options($vipLevelOptions);

                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
                // 店家筛选
                if ($admin->type === AdminUser::TYPE_AGENT) {
                    // 代理：显示下级店家筛选
                    $filter->eq()->select('store_admin_id')
                        ->showSearch()
                        ->style(['width' => '200px'])
                        ->dropdownMatchSelectWidth()
                        ->placeholder(admin_trans('admin.store'))
                        ->remoteOptions(admin_url([$this, 'getStoreOptions']));
                }
            });
            $grid->actions(function (Actions $actions, $data) {
                $actions->hideDel();
                $actions->hideEdit();
            });

            $grid->hideDelete();
            $grid->hideSelection();
            $grid->expandFilter(false);
            $grid->attr('is_mongo', true);
            $grid->attr('is_mongo_total', $total);
            $grid->attr('mongo_model', $list);
        });
    }

    /**
     * 玩家游戏列表（Grid方式，仅线下渠道）
     * @auth true
     * @param int $player_id
     * @return Grid
     */
    public function playerGameList(int $player_id): Grid
    {
        /** @var Player $player */
        $player = Player::query()->with('channel')->find($player_id);

        if (empty($player)) {
            // 返回空Grid并显示错误
            return Grid::create([], function (Grid $grid) {
                $grid->title(admin_trans('channel_agent.error_player_not_found'));
            });
        }

        // 只有线下渠道才支持游戏级别权限管理
        if ($player->channel->is_offline != 1) {
            return Grid::create([], function (Grid $grid) {
                $grid->title(admin_trans('channel_agent.error_offline_channel_only'));
            });
        }

        // 获取玩家所在渠道开启的游戏平台
        if (empty($player->channel->game_platform)) {
            return Grid::create([], function (Grid $grid) {
                $grid->title(admin_trans('channel_agent.error_no_game_platform'));
            });
        }

        $channelGamePlatformIds = json_decode($player->channel->game_platform, true);
        if (empty($channelGamePlatformIds)) {
            return Grid::create([], function (Grid $grid) {
                $grid->title(admin_trans('channel_agent.error_no_game_platform'));
            });
        }

        // 获取玩家已选择的游戏ID
        $selectedGameIds = PlayerDisabledGame::query()
            ->where('player_id', $player_id)
            ->where('status', 1)
            ->pluck('game_id')
            ->toArray();

        // 获取当前语言环境
        $lang = Container::getInstance()->translator->getLocale();

        return Grid::create(new Game(), function (Grid $grid) use ($player_id, $channelGamePlatformIds, $lang, $player) {
            $grid->title(admin_trans('channel_agent.game_permission.title', null, ['name' => $player->name]));
            $grid->model()->whereIn('platform_id', $channelGamePlatformIds)
                ->where('status', 1)
                ->with(['gamePlatform', 'gameContent' => function ($query) use ($lang) {
                    $query->where('lang', $lang);
                }])
                ->orderBy('platform_id', 'asc')
                ->orderBy('sort', 'desc')
                ->orderBy('id', 'desc');

            $grid->driver()->setPk('id');
            $exAdminFilter = Request::input('ex_admin_filter', []);
            $page = Request::input('ex_admin_page', 1);
            $size = Request::input('ex_admin_size', 50);
            $param = [
                'size' => $size,
                'page' => $page,
                'ex_admin_filter' => $exAdminFilter,
                'player_id' => $player_id,
            ];

            $grid->autoHeight();
            $grid->bordered(true);
            $grid->column('id', 'ID')->align('center')->width('80px');

            $grid->column('platform_id', admin_trans('channel_agent.fields.game_platform'))->display(function ($val, Game $data) {
                return Tag::create($data->gamePlatform->name ?? admin_trans('channel_agent.tag.unknown_platform'))->color('blue');
            })->align('center')->width('120px');

            $grid->column('game_content', admin_trans('channel_agent.fields.game_name'))->display(function ($val, Game $data) use ($lang) {
                $content = $data->gameContent ? $data->gameContent->where('lang', $lang)->first() : null;
                $gameName = $content->name ?? admin_trans('channel_agent.game.game_id') . ': ' . $data->id;

                if ($content && $content->picture) {
                    $image = Image::create()
                        ->width(50)
                        ->height(50)
                        ->style(['border-radius' => '50%', 'objectFit' => 'cover'])
                        ->src($content->picture);
                    return Html::create()->content([
                        $image,
                        Html::div()->content($gameName)->style(['margin-left' => '8px'])
                    ])->style(['display' => 'flex', 'align-items' => 'center']);
                }
                return $gameName;
            })->align('left');

            $grid->column('cate_id', admin_trans('channel_agent.fields.game_category'))->display(function ($val, Game $data) {
                return Tag::create(getGameTypeName($val))->color('green');
            })->align('center')->width('100px');

            $grid->column('is_hot', admin_trans('channel_agent.fields.is_hot'))->display(function ($val) {
                return $val == 1 ? Tag::create(admin_trans('channel_agent.tag.hot'))->color('red') : '';
            })->align('center')->width('80px');

            $grid->column('is_new', admin_trans('channel_agent.fields.is_new'))->display(function ($val) {
                return $val == 1 ? Tag::create(admin_trans('channel_agent.tag.new'))->color('orange') : '';
            })->align('center')->width('80px');

            $grid->column('sort', admin_trans('channel_agent.fields.sort'))->align('center')->width('80px');

            $grid->hideDelete();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });

            $grid->pagination()->pageSize(50);
            $grid->hideDeleteSelection();
            $grid->hideTrashed();

            $grid->tools(
                Button::create(admin_trans('channel_agent.button.save_selected_games'))
                    ->icon(Icon::create('fas fa-save'))
                    ->confirm(admin_trans('channel_agent.confirm.save_games'),
                        [
                            $this,
                            'savePlayerGames?' . http_build_query($param)
                        ])
                    ->gridBatch()->gridRefresh()
                    ->type('primary')
            );

            $grid->filter(function (Filter $filter) use ($channelGamePlatformIds) {
                $filter->eq()->select('platform_id')
                    ->placeholder(admin_trans('channel_agent.placeholder.game_platform'))
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->options(GamePlatform::query()
                        ->whereIn('id', $channelGamePlatformIds)
                        ->pluck('name', 'id')
                        ->toArray());

                $filter->eq()->select('is_hot')
                    ->placeholder(admin_trans('channel_agent.placeholder.is_hot'))
                    ->style(['width' => '120px'])
                    ->dropdownMatchSelectWidth()
                    ->options([
                        1 => admin_trans('channel_agent.game_options.hot_games'),
                        0 => admin_trans('channel_agent.game_options.normal_games')
                    ]);

                $filter->eq()->select('is_new')
                    ->placeholder(admin_trans('channel_agent.placeholder.is_new'))
                    ->style(['width' => '120px'])
                    ->dropdownMatchSelectWidth()
                    ->options([
                        1 => admin_trans('channel_agent.game_options.new_games'),
                        0 => admin_trans('channel_agent.game_options.old_games')
                    ]);
            });

            $grid->expandFilter(false);
        })->selection($selectedGameIds);
    }

    /**
     * 保存玩家游戏权限
     * @auth true
     * @param $selected
     * @param $player_id
     * @param $size
     * @param $page
     * @param array $ex_admin_filter
     * @return \ExAdmin\ui\response\Msg
     */
    public function savePlayerGames($selected, $player_id, $size, $page, array $ex_admin_filter = [])
    {
        if (!isset($selected)) {
            return message_error(admin_trans('common.please_select_games'));
        }

        /** @var Player $player */
        $player = Player::query()->with('channel')->find($player_id);

        if (empty($player)) {
            return message_error(admin_trans('common.player_not_exist'));
        }

        // 只有线下渠道才支持游戏级别权限管理
        if ($player->channel->is_offline != 1) {
            return message_error(admin_trans('common.offline_channel_feature_only'));
        }

        // 获取渠道允许的游戏平台
        $channelGamePlatformIds = json_decode($player->channel->game_platform, true);
        if (empty($channelGamePlatformIds)) {
            return message_error(admin_trans('common.channel_no_game_platform'));
        }

        // 验证选择的游戏
        $selectedGames = Game::query()->whereIn('id', $selected)->get();
        if ($selectedGames->isEmpty()) {
            return message_error(admin_trans('common.games_not_found'));
        }

        // 验证游戏是否都在渠道允许的范围内
        foreach ($selectedGames as $game) {
            if (!in_array($game->platform_id, $channelGamePlatformIds)) {
                return message_error(admin_trans('common.games_not_in_channel_scope'));
            }
        }

        // 处理筛选条件（如果有筛选，只删除筛选结果中未选中的）
        $filteredIds = [];
        $filterAdd = false;

        if (!empty($ex_admin_filter['platform_id']) || !empty($ex_admin_filter['cate_id']) ||
            isset($ex_admin_filter['is_hot']) || isset($ex_admin_filter['is_new'])) {

            $gameList = Game::query()
                ->whereIn('platform_id', $channelGamePlatformIds)
                ->where('status', 1)
                ->when(!empty($ex_admin_filter['platform_id']), function ($query) use ($ex_admin_filter) {
                    $query->where('platform_id', $ex_admin_filter['platform_id']);
                })
                ->when(!empty($ex_admin_filter['cate_id']), function ($query) use ($ex_admin_filter) {
                    $query->where('cate_id', $ex_admin_filter['cate_id']);
                })
                ->when(isset($ex_admin_filter['is_hot']), function ($query) use ($ex_admin_filter) {
                    $query->where('is_hot', $ex_admin_filter['is_hot']);
                })
                ->when(isset($ex_admin_filter['is_new']), function ($query) use ($ex_admin_filter) {
                    $query->where('is_new', $ex_admin_filter['is_new']);
                })
                ->orderBy('id', 'desc')
                ->forPage($page, $size)
                ->pluck('id')
                ->toArray();

            $filteredIds = array_diff($gameList, $selected);
            $filterAdd = true;
        }

        Db::beginTransaction();
        try {
            if ($filterAdd) {
                // 如果有筛选条件，只删除筛选结果中未选中的
                if (!empty($filteredIds)) {
                    PlayerDisabledGame::query()
                        ->where('player_id', $player_id)
                        ->whereIn('game_id', $filteredIds)
                        ->delete();
                }
            } else {
                // 没有筛选条件，清空该玩家所有游戏权限
                PlayerDisabledGame::query()
                    ->where('player_id', $player_id)
                    ->delete();
            }

            // 批量插入或更新选中的游戏
            $insertData = [];
            foreach ($selectedGames as $game) {
                $insertData[] = [
                    'player_id' => $player_id,
                    'game_id' => $game->id,
                    'platform_id' => $game->platform_id,
                    'status' => 1,
                    'created_at' => date('Y-m-d H:i:s'),
                    'updated_at' => date('Y-m-d H:i:s'),
                ];
            }

            if (!empty($insertData)) {
                PlayerDisabledGame::query()->upsert(
                    $insertData,
                    ['player_id', 'game_id'],
                    ['platform_id', 'status', 'updated_at']
                );
            }

            Db::commit();

            $count = count($selected);
            return message_success(admin_trans('common.game_permission_set_success', null, ['count' => $count]))->refresh();
        } catch (Exception $e) {
            Db::rollBack();
            Log::error('save_player_games', [$e->getMessage(), $e->getTrace()]);
            return message_error($e->getMessage() ?? admin_trans('channel_agent.error_save_failed'));
        }
    }

    /**
     * 玩家电子游戏管理（仅线下渠道）- 旧版本，保留用于兼容
     * @auth true
     * @param $id
     * @return Form
     */
    public function managePlayerElectronicGame($id): Form
    {
        /** @var Player $player */
        $player = Player::query()->with('channel')->find($id);

        if (empty($player)) {
            return Form::create([], function (Form $form) {
                $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . admin_trans('channel_agent.error_player_not_found') . '</font>'));
            });
        }

        // 只有线下渠道才支持游戏级别权限管理
        if ($player->channel->is_offline != 1) {
            return Form::create([], function (Form $form) {
                $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . admin_trans('channel_agent.error_offline_channel_only') . '</font>'));
            });
        }

        return Form::create([], function (Form $form) use ($player) {
            $form->hidden('player_id')->default($player->id);

            // 获取玩家所在渠道开启的游戏平台
            if (empty($player->channel->game_platform)) {
                $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . admin_trans('channel_agent.error_no_game_platform') . '</font>'));
                return;
            }

            $channelGamePlatformIds = json_decode($player->channel->game_platform, true);
            if (empty($channelGamePlatformIds)) {
                $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . admin_trans('channel_agent.error_no_game_platform') . '</font>'));
                return;
            }

            // 获取渠道开启的游戏平台列表
            $gamePlatformList = GamePlatform::query()
                ->where('status', 1)
                ->whereIn('id', $channelGamePlatformIds)
                ->orderBy('sort', 'desc')
                ->get();

            if ($gamePlatformList->isEmpty()) {
                $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . admin_trans('channel_agent.error_no_game_platform') . '</font>'));
                return;
            }

            // 获取当前语言环境
            $lang = Container::getInstance()->translator->getLocale();

            // 获取玩家已开启的游戏
            $playerDisabledGameIds = PlayerDisabledGame::query()
                ->where('player_id', $player->id)
                ->where('status', 1)
                ->pluck('game_id')
                ->toArray();

            $form->push(Html::markdown('><font size=1 color="#1890ff">' .
                admin_trans('channel_agent.game.tip_select_games') .
                '</font>'));

            // 按平台分组展示游戏
            foreach ($gamePlatformList as $platform) {
                // 获取该平台下的所有游戏
                $games = Game::query()
                    ->where('platform_id', $platform->id)
                    ->where('status', 1)
                    ->orderBy('sort', 'desc')
                    ->with(['gameContent' => function ($query) use ($lang) {
                        $query->where('lang', $lang);
                    }])
                    ->get();

                if ($games->isEmpty()) {
                    continue;
                }

                // 构建该平台的游戏选项列表
                $gameOptions = [];
                // 添加全选选项（使用特殊标识）
                $gameOptions["select_all_{$platform->id}"] = admin_trans('channel_agent.game.select_all_platform');

                foreach ($games as $game) {
                    $gameName = $game->gameContent->first()?->name ?? admin_trans('channel_agent.game.game_id') . ': ' . $game->id;
                    $gameOptions[$game->id] = $gameName;
                }

                // 获取该平台下玩家已选择的游戏
                $selectedGamesInPlatform = array_values(array_intersect(
                    array_keys($gameOptions),
                    $playerDisabledGameIds
                ));

                // 检查是否该平台所有游戏都已选中，如果是则自动勾选"全选"
                $allGameIds = $games->pluck('id')->toArray();
                $allSelected = !empty($allGameIds) &&
                    count(array_intersect($allGameIds, $playerDisabledGameIds)) === count($allGameIds);

                if ($allSelected) {
                    $selectedGamesInPlatform[] = "select_all_{$platform->id}";
                }

                $form->checkbox("games_{$platform->id}", admin_trans('channel_agent.game.game_list_title', null, ['platform' => $platform->name]))
                    ->options($gameOptions)
                    ->value(array_values($selectedGamesInPlatform));
            }

            $form->saving(function (Form $form) use ($player, $channelGamePlatformIds, $gamePlatformList) {
                $playerId = $form->input('player_id');

                // 收集所有选择的游戏
                $allSelectedGames = [];
                foreach ($gamePlatformList as $platform) {
                    $selectedGames = $form->input("games_{$platform->id}");
                    if (is_array($selectedGames)) {
                        // 检查是否选中了"全选"选项
                        $selectAllKey = "select_all_{$platform->id}";
                        if (in_array($selectAllKey, $selectedGames)) {
                            // 如果选中了全选，获取该平台所有游戏
                            $allGamesInPlatform = Game::query()
                                ->where('platform_id', $platform->id)
                                ->where('status', 1)
                                ->pluck('id')
                                ->toArray();

                            // 添加该平台所有游戏到选择列表
                            foreach ($allGamesInPlatform as $gameId) {
                                $allSelectedGames[] = [
                                    'game_id' => $gameId,
                                    'platform_id' => $platform->id
                                ];
                            }
                        } else {
                            // 没有全选，只添加手动选择的游戏
                            foreach ($selectedGames as $gameId) {
                                // 过滤掉全选标识
                                if ($gameId !== $selectAllKey && is_numeric($gameId)) {
                                    $allSelectedGames[] = [
                                        'game_id' => $gameId,
                                        'platform_id' => $platform->id
                                    ];
                                }
                            }
                        }
                    }
                }

                // 验证选择的游戏是否都在允许的平台范围内
                foreach ($allSelectedGames as $gameInfo) {
                    if (!in_array($gameInfo['platform_id'], $channelGamePlatformIds)) {
                        return message_error(admin_trans('common.game_platform_not_in_channel_scope'));
                    }
                }

                Db::beginTransaction();
                try {
                    // 获取所有需要处理的游戏
                    $allGames = Game::query()
                        ->where('status', 1)
                        ->whereIn('platform_id', $channelGamePlatformIds)
                        ->get();

                    foreach ($allGames as $game) {
                        /** @var PlayerDisabledGame $playerDisabledGame */
                        $playerDisabledGame = PlayerDisabledGame::query()
                            ->where('player_id', $playerId)
                            ->where('game_id', $game->id)
                            ->first();

                        // 检查该游戏是否在选择列表中
                        $shouldBeEnabled = false;
                        foreach ($allSelectedGames as $gameInfo) {
                            if ($gameInfo['game_id'] == $game->id) {
                                $shouldBeEnabled = true;
                                break;
                            }
                        }

                        if ($playerDisabledGame) {
                            // 更新现有记录的状态
                            $playerDisabledGame->status = $shouldBeEnabled ? 1 : 0;
                            $playerDisabledGame->save();
                        } elseif ($shouldBeEnabled) {
                            // 如果选中但没有记录，创建新记录
                            $newPlayerDisabledGame = new PlayerDisabledGame();
                            $newPlayerDisabledGame->player_id = $playerId;
                            $newPlayerDisabledGame->game_id = $game->id;
                            $newPlayerDisabledGame->platform_id = $game->platform_id;
                            $newPlayerDisabledGame->status = 1;
                            $newPlayerDisabledGame->save();
                        }
                    }

                    Db::commit();

                    $enabledCount = count($allSelectedGames);
                    return message_success(admin_trans('common.electronic_game_set_success', null, ['count' => $enabledCount]));
                } catch (Exception $e) {
                    Db::rollBack();
                    Log::error('manage_player_electronic_game', [$e->getMessage(), $e->getTrace()]);
                    return message_error($e->getMessage() ?? admin_trans('channel_agent.error_operation_failed'));
                }
            });

            $form->layout('vertical');
        });
    }

    /**
     * 玩家钱包
     * @auth true
     * @param $data
     * @return Form
     */
    public function presentNoPassword($data): Form
    {

        return Form::create([], function (Form $form) use ($data) {
            $form->hidden('id')->default($data['id']);

            // 获取当前店家账号信息（AdminUser）
            /** @var AdminUser $store */
            $store = Admin::user();

            // 货币符号映射
            $currencySymbols = [
                'CNY' => '¥',
                'USD' => '$',
                'VND' => '₫',
                'THB' => '฿',
                'KRW' => '₩',
                'JPY' => '¥',
                'TWD' => 'NT$',  // 新台币
            ];

            // 默认值（新台币）
            $currencySymbol = 'NT$';
            $ratio = 1;

            /** @var Channel $channel */
            $channel = Channel::query()->where('department_id', $store->department_id)->first();
            if ($channel) {
                /** @var Currency $currency */
                $currency = Currency::query()->where('identifying', $channel->currency ?? 'CNY')
                    ->where('status', 1)
                    ->whereNull('deleted_at')
                    ->first();

                if ($currency) {
                    $currencySymbol = $currencySymbols[$currency->identifying] ?? $currency->identifying;
                    $ratio = $currency->ratio ?? 1;
                }
            }

            // 店家不再有 PlayerPlatformCash，设为 null
            /** @var PlayerPlatformCash $machinePlatformCash */
            $machinePlatformCash = PlayerPlatformCash::query()->where('player_id', $data['id'])->first();

            $deviceMoneyAmount = bcdiv($machinePlatformCash->money ?? 0, $ratio, 2);
            $tipMessage = admin_trans('channel_agent.tip_device_balance', null, [
                '{balance}' => $deviceMoneyAmount,
                '{currency}' => $currencySymbol,
                '{points}' => $machinePlatformCash->money
            ]) . ' <br>' . admin_trans('channel_agent.tip_exchange_rate', null, [
                '{currency}' => $currencySymbol,
                '{ratio}' => $ratio
            ]);
            $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . $tipMessage . '</font>'));

            // 获取开分配置（使用 admin_user_id）
            /** @var OpenScoreSetting $openScoreSetting */
            $openScoreSetting = OpenScoreSetting::query()->where('admin_user_id', $store->id)->first();

            // 如果有开分配置，显示预设金额选项
            if ($openScoreSetting) {
                $presetOptions = ['0' => admin_trans('channel_agent.custom_amount')];

                for ($i = 1; $i <= 6; $i++) {
                    $scoreKey = 'score_' . $i;
                    if ($openScoreSetting->$scoreKey > 0) {
                        // 将游戏点数转换成货币金额显示
                        $moneyAmount = bcdiv($openScoreSetting->$scoreKey, $ratio, 2);
                        $presetOptions[$moneyAmount] = admin_trans('channel_agent.preset_amount') . " {$i}: {$currencySymbol}{$moneyAmount} ({$openScoreSetting->$scoreKey}" . admin_trans('channel_agent.points') . ")";
                    }
                }

                // 添加默认分数选项
                if ($openScoreSetting->default_scores > 0) {
                    $defaultMoney = bcdiv($openScoreSetting->default_scores, $ratio, 2);
                    $presetOptions[$defaultMoney] = admin_trans('channel_agent.default_amount') . ": {$currencySymbol}{$defaultMoney} ({$openScoreSetting->default_scores}" . admin_trans('channel_agent.points') . ")";
                }

                if (count($presetOptions) > 1) {
                    $form->select('preset_amount', admin_trans('channel_agent.quick_amount'))
                        ->options($presetOptions)
                        ->default('0')
                        ->required()
                        ->help(admin_trans('channel_agent.tip_select_preset', null, ['{currency}' => $currencySymbol, '{ratio}' => $ratio]))
                        ->when(['0'], function (Form $form) use ($deviceMoneyAmount, $currencySymbol, $ratio) {
                            // 当选择"自定义金额"时显示输入框
                            // 生成参考金额表
                            $referenceAmounts = [10, 50, 100, 500, 1000];
                            $referenceText = admin_trans('channel_agent.reference') . "：";
                            foreach ($referenceAmounts as $amount) {
                                $points = $amount * $ratio;
                                $referenceText .= " {$amount}{$currencySymbol}={$points}" . admin_trans('channel_agent.points');
                            }

                            $form->number('amount', admin_trans('channel_agent.recharge_amount'))
                                ->min(1)
                                ->max(10000000)
                                ->precision(2)
                                ->style(['width' => '100%'])
                                ->addonBefore("{$currencySymbol}")
                                ->help(admin_trans('channel_agent.tip_reference', null, [
                                    '{currency}' => $currencySymbol,
                                    '{balance}' => $deviceMoneyAmount,
                                    '{ratio}' => $ratio,
                                    '{reference}' => $referenceText
                                ]))
                                ->required();
                        });
                } else {
                    // 如果没有预设金额配置，直接显示输入框
                    $form->number('amount', admin_trans('channel_agent.recharge_amount'))
                        ->min(1)
                        ->max(10000000)
                        ->precision(2)
                        ->style(['width' => '100%'])
                        ->addonBefore("{$currencySymbol}")
                        ->help(admin_trans('channel_agent.device_balance') . ": {$currencySymbol}{$deviceMoneyAmount}，1{$currencySymbol} = {$ratio}" . admin_trans('channel_agent.points'))
                        ->required();

                    // 添加实时计算提示
                    $jsConversionPreview = admin_trans('channel_agent.js.conversion_preview');
                    $jsPleaseEnterAmount = admin_trans('channel_agent.js.please_enter_amount');
                    $jsPointsUnit = admin_trans('channel_agent.js.points_unit');
                    $jsExchangeRateLabel = admin_trans('channel_agent.js.exchange_rate_label');
                    $form->push(Html::markdown(
                        '><div style="margin-top:8px;padding:8px 12px;background:#f0f9ff;border:1px solid #bae6fd;border-radius:4px"><div style="font-size:14px;color:#0369a1"><strong>' . $jsConversionPreview . '</strong><span id="money-preview-2" style="color:#0c4a6e;font-weight:600">' . $jsPleaseEnterAmount . '</span><span style="margin:0 8px">→</span><span id="points-preview-2" style="color:#0ea5e9;font-weight:700;font-size:16px">0 ' . $jsPointsUnit . '</span></div><div style="font-size:12px;color:#64748b;margin-top:4px">' . $jsExchangeRateLabel . ' 1 ' . $currencySymbol . ' = ' . $ratio . ' ' . admin_trans('channel_agent.game_points') . '</div></div><script>(function(){var r=' . $ratio . ',s="' . $currencySymbol . '",pu="' . $jsPointsUnit . '",pea="' . $jsPleaseEnterAmount . '";function u(){setTimeout(function(){var i=document.querySelector("input[name=\'amount\']"),m=document.getElementById("money-preview-2"),p=document.getElementById("points-preview-2");i&&m&&p&&(i.addEventListener("input",function(){var v=parseFloat(this.value)||0,pts=Math.floor(v*r);v>0?(m.textContent=s+v.toFixed(2),p.textContent=pts.toLocaleString()+" "+pu,p.style.color="#0ea5e9"):(m.textContent=pea,p.textContent="0 "+pu,p.style.color="#94a3b8")}),i.value&&i.dispatchEvent(new Event("input")))},100)}document.readyState==="loading"?document.addEventListener("DOMContentLoaded",u):u()})();</script>'
                    ));
                }
            } else {
                // 如果没有开分配置，直接显示输入框
                $form->number('amount', admin_trans('channel_agent.recharge_amount'))
                    ->min(1)
                    ->max(10000000)
                    ->precision(2)
                    ->style(['width' => '100%'])
                    ->addonBefore("{$currencySymbol}")
                    ->help(admin_trans('channel_agent.device_balance') . ": {$currencySymbol}{$deviceMoneyAmount}，1{$currencySymbol} = {$ratio}" . admin_trans('channel_agent.points'))
                    ->required();
            }
            $form->textarea('remark', admin_trans('player.wallet.textarea'))->maxlength(255)->bindAttr('rows',
                4)->required();
            $form->saving(function (Form $form) {
                $acceptId = $form->input('id');
                $presetAmount = $form->input('preset_amount');
                $customAmount = $form->input('amount');
                $remark = $form->input('remark');

                // 确定最终使用的货币金额
                // 情况1: 有预设金额字段
                if ($presetAmount !== null) {
                    if ($presetAmount === '0') {
                        // 选择了自定义金额，使用输入框的值
                        if (!$customAmount) {
                            return message_error(admin_trans('channel_agent.error_amount_required'));
                        }
                        $moneyAmount = $customAmount;
                    } else {
                        // 选择了预设金额（已经是货币金额）
                        $moneyAmount = $presetAmount;
                    }
                } else {
                    // 情况2: 没有预设金额字段（没有配置或只有一个选项）
                    if (!$customAmount) {
                        return message_error(admin_trans('channel_agent.error_amount_required'));
                    }
                    $moneyAmount = $customAmount;
                }

                // 验证货币金额
                if (!is_numeric($moneyAmount) || $moneyAmount <= 0) {
                    return message_error(admin_trans('channel_agent.error_amount_invalid'));
                }

                // 获取店家账号信息（AdminUser）
                /** @var AdminUser $store */
                $store = Admin::user();

                // 获取设备玩家信息
                /** @var Player $devicePlayer */
                $devicePlayer = Player::where('id', $acceptId)->whereNull('deleted_at')->where('department_id',
                    $store->department_id)->first();
                if (empty($devicePlayer)) {
                    return message_error(admin_trans('channel_agent.error_device_not_found'));
                }

                // 检查设备账号状态
                if ($devicePlayer->status == 0) {
                    return message_error(trans('present_account_disabled', [], 'message'));
                }

                // 获取渠道信息
                /** @var Channel $channel */
                $channel = Channel::query()->where('department_id', $store->department_id)->first();
                if (empty($channel)) {
                    return message_error(trans('channel_not_found', [], 'message'));
                }
                if ($channel->recharge_status == 0) {
                    return message_error(trans('recharge_closed', [], 'message'));
                }

                // 获取货币配置
                /** @var Currency $currency */
                $currency = Currency::query()->where('identifying', $channel->currency)->where('status',
                    1)->whereNull('deleted_at')->select(['id', 'identifying', 'ratio'])->first();
                if (empty($currency)) {
                    return message_error(trans('currency_no_setting', [], 'message'));
                }

                // 将货币金额转换成游戏点数
                $money = $moneyAmount; // 用户输入的货币金额
                $scoreAmount = bcmul($money, $currency->ratio, 0); // 转换成游戏点数（整数）
                if ($scoreAmount <= 0) {
                    return message_error(admin_trans('common.invalid_game_points'));
                }
                // 开分逻辑
                DB::beginTransaction();
                try {
                    // ✅ 从 Redis 读取充值前余额
                    $beforeGameAmount = \addons\webman\service\WalletService::getBalance($devicePlayer->id);

                    // 生成充值订单
                    $playerRechargeRecord = new PlayerRechargeRecord();
                    $playerRechargeRecord->player_id = $devicePlayer->id;
                    $playerRechargeRecord->talk_user_id = $devicePlayer->talk_user_id;
                    $playerRechargeRecord->department_id = $devicePlayer->department_id;
                    $playerRechargeRecord->tradeno = createOrderNo();
                    $playerRechargeRecord->player_name = $devicePlayer->name ?? '';
                    $playerRechargeRecord->player_phone = $devicePlayer->phone ?? '';
                    $playerRechargeRecord->money = $money;
                    $playerRechargeRecord->inmoney = $money;
                    $playerRechargeRecord->currency = $currency->identifying;
                    $playerRechargeRecord->type = PlayerRechargeRecord::TYPE_ARTIFICIAL;
                    $playerRechargeRecord->point = $scoreAmount;
                    $playerRechargeRecord->status = PlayerRechargeRecord::STATUS_RECHARGED_SUCCESS;
                    $playerRechargeRecord->remark = admin_trans('channel_agent.remark_store_open_score') . ($remark ? "：{$remark}" : "");
                    $playerRechargeRecord->finish_time = date('Y-m-d H:i:s');
                    $playerRechargeRecord->user_id = Admin::user()->id;
                    $playerRechargeRecord->user_name = Admin::user()->name ?? '';
                    $playerRechargeRecord->save();

                    // ✅ 使用 WalletService 原子加款（主玩家充值）
                    $afterGameAmount = \addons\webman\service\WalletService::add($devicePlayer->id, $playerRechargeRecord->point);

                    // 更新玩家充值总额
                    $devicePlayer->player_extend->recharge_amount = bcadd($devicePlayer->player_extend->recharge_amount,
                        $playerRechargeRecord->point, 2);

                    // 全民代理首充返佣逻辑
                    if (isset($devicePlayer->national_promoter->status) && $devicePlayer->national_promoter->status == 0) {
                        $devicePlayer->national_promoter->created_at = $playerRechargeRecord->finish_time;
                        $devicePlayer->national_promoter->status = 1;
                        if (!empty($devicePlayer->recommend_id) && $devicePlayer->channel->national_promoter_status == 1) {
                            // 玩家上级推广员信息
                            /** @var Player $recommendPlayer */
                            $recommendPlayer = Player::query()->find($devicePlayer->recommend_id);
                            // 推广员为全民代理
                            if (!empty($recommendPlayer->national_promoter) && $recommendPlayer->is_promoter < 1) {
                                // 首充返佣金额
                                $rechargeRebate = $recommendPlayer->national_promoter->level_list->recharge_ratio;

                                // ✅ 从 Redis 读取推荐人余额（返佣前）
                                $beforeRechargeAmount = \addons\webman\service\WalletService::getBalance($recommendPlayer->id);

                                // ✅ 使用 WalletService 原子加款（推荐人返佣）
                                $afterRechargeAmount = \addons\webman\service\WalletService::add($recommendPlayer->id, $rechargeRebate);

                                // 写入首充金流明细
                                $playerDeliveryRecord = new PlayerDeliveryRecord;
                                $playerDeliveryRecord->player_id = $recommendPlayer->id;
                                $playerDeliveryRecord->department_id = $recommendPlayer->department_id;
                                $playerDeliveryRecord->target = $playerRechargeRecord->getTable();
                                $playerDeliveryRecord->target_id = $playerRechargeRecord->id;
                                $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_RECHARGE_REWARD;
                                $playerDeliveryRecord->source = 'national_promoter';
                                $playerDeliveryRecord->amount = $rechargeRebate;
                                $playerDeliveryRecord->amount_before = $beforeRechargeAmount;
                                $playerDeliveryRecord->amount_after = $afterRechargeAmount;  // ✅ 使用返回值
                                $playerDeliveryRecord->tradeno = $playerRechargeRecord->tradeno ?? '';
                                $playerDeliveryRecord->remark = $playerRechargeRecord->remark ?? '';
                                $playerDeliveryRecord->save();

                                // 首充成功之后全民代理邀请奖励
                                $recommendPlayer->national_promoter->invite_num = bcadd($recommendPlayer->national_promoter->invite_num, 1, 0);
                                $recommendPlayer->national_promoter->settlement_amount = bcadd($recommendPlayer->national_promoter->settlement_amount, $rechargeRebate, 2);
                                /** @var NationalInvite $national_invite */
                                $national_invite = NationalInvite::query()->where('min', '<=',
                                    $recommendPlayer->national_promoter->invite_num)
                                    ->where('max', '>=', $recommendPlayer->national_promoter->invite_num)->first();

                                if (!empty($national_invite) && $national_invite->interval > 0 && $recommendPlayer->national_promoter->invite_num % $national_invite->interval == 0) {
                                    $inviteMoney = $national_invite->money;

                                    // ✅ 从 Redis 读取推荐人余额（邀请奖励前）
                                    $amount_before = \addons\webman\service\WalletService::getBalance($recommendPlayer->id);

                                    // ✅ 使用 WalletService 原子加款（邀请奖励）
                                    $afterInviteAmount = \addons\webman\service\WalletService::add($recommendPlayer->id, $inviteMoney);

                                    // 写入金流明细
                                    $inviteDeliveryRecord = new PlayerDeliveryRecord;
                                    $inviteDeliveryRecord->player_id = $recommendPlayer->id;
                                    $inviteDeliveryRecord->department_id = $recommendPlayer->department_id;
                                    $inviteDeliveryRecord->target = $national_invite->getTable();
                                    $inviteDeliveryRecord->target_id = $national_invite->id;
                                    $inviteDeliveryRecord->type = PlayerDeliveryRecord::TYPE_NATIONAL_INVITE;
                                    $inviteDeliveryRecord->source = 'national_promoter';
                                    $inviteDeliveryRecord->amount = $inviteMoney;
                                    $inviteDeliveryRecord->amount_before = $amount_before;
                                    $inviteDeliveryRecord->amount_after = $afterInviteAmount;  // ✅ 使用返回值
                                    $inviteDeliveryRecord->tradeno = '';
                                    $inviteDeliveryRecord->remark = '';
                                    $inviteDeliveryRecord->save();
                                }
                                $recommendPlayer->push();

                                // 全民代理收益记录
                                $nationalProfitRecord = new NationalProfitRecord();
                                $nationalProfitRecord->uid = $playerRechargeRecord->player_id;
                                $nationalProfitRecord->recommend_id = $playerRechargeRecord->player->recommend_id;
                                $nationalProfitRecord->money = $rechargeRebate;
                                $nationalProfitRecord->type = 0;
                                $nationalProfitRecord->status = 1;
                                $nationalProfitRecord->save();
                            }
                        }
                    }

                    $devicePlayer->push();

                    // 写入充值金流明细
                    $rechargeDeliveryRecord = new PlayerDeliveryRecord;
                    $rechargeDeliveryRecord->player_id = $playerRechargeRecord->player_id;
                    $rechargeDeliveryRecord->department_id = $playerRechargeRecord->department_id;
                    $rechargeDeliveryRecord->target = $playerRechargeRecord->getTable();
                    $rechargeDeliveryRecord->target_id = $playerRechargeRecord->id;
                    $rechargeDeliveryRecord->type = PlayerDeliveryRecord::TYPE_RECHARGE;
                    $rechargeDeliveryRecord->source = 'artificial_recharge';
                    $rechargeDeliveryRecord->amount = $playerRechargeRecord->point;
                    $rechargeDeliveryRecord->amount_before = $beforeGameAmount;
                    $rechargeDeliveryRecord->amount_after = $afterGameAmount;
                    $rechargeDeliveryRecord->tradeno = $playerRechargeRecord->tradeno ?? '';
                    $rechargeDeliveryRecord->remark = $playerRechargeRecord->remark ?? '';
                    $rechargeDeliveryRecord->save();

                    DB::commit();
                } catch (Exception $e) {
                    DB::rollBack();
                    Log::error('store_open_score', [$e->getTrace()]);
                    return message_error($e->getMessage() ?? admin_trans('message.system_error'));
                }

                // 发送充值通知（发送游戏点数）
                queueClient::send('game-depositAmount', [
                    'player_id' => $devicePlayer->id,
                    'amount' => $scoreAmount
                ]);

                return message_success(admin_trans('channel_agent.success_open_score'));
            });
            $form->layout('vertical');
        });
    }

    /**
     * 获取推广员选项（用于筛选器）
     * 注意：这里获取的是玩家推广员（Player 表 is_promoter=1），不是店家/代理
     * @return mixed
     */
    public function getAgentOptions(): mixed
    {
        $request = Request::input();

        /** @var AdminUser $admin */
        $admin = Admin::user();

        // 查询下级推广员（Player 表中 is_promoter=1 的记录）
        $query = Player::query()
            ->where('is_promoter', 1)
            ->orderBy('created_at', 'desc');

        // 根据账号类型过滤
        if ($admin->type === AdminUser::TYPE_STORE) {
            // 店家：查询本店家下的推广员
            $query->where('store_admin_id', $admin->id);
        } elseif ($admin->type === AdminUser::TYPE_AGENT) {
            // 代理：查询所有下级店家的推广员
            $storeIds = $admin->childStores()
                ->where('type', AdminUser::TYPE_STORE)
                ->pluck('id')
                ->toArray();
            if (empty($storeIds)) {
                // 代理没有下级店家，返回空列表
                $query->whereRaw('1 = 0');
            } else {
                $query->whereIn('store_admin_id', $storeIds);
            }
        } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
            // 渠道：查询同一部门下的所有推广员
            $query->where('department_id', $admin->department_id);
        }

        if (!empty($request['search'])) {
            $query->where('name', 'like', '%' . $request['search'] . '%');
        }

        $promoterList = $query->get();
        $data = [];
        /** @var Player $promoter */
        foreach ($promoterList as $promoter) {
            $data[] = [
                'value' => $promoter->id,
                'label' => $promoter->name,
            ];
        }

        return Response::success($data);
    }

    /**
     * 获取代理选项（用于店家列表筛选）
     * 注意：这里获取的是代理账号（AdminUser TYPE_AGENT），不是 Player
     * @return Response
     */
    public function getAgentOptionsForFilter(): Response
    {
        /** @var AdminUser $admin */
        $admin = Admin::user();

        // 只有渠道账号可以调用此方法筛选代理
        if ($admin->type !== AdminUser::TYPE_CHANNEL) {
            return Response::success([]);
        }

        $agents = AdminUser::query()
            ->where('type', AdminUser::TYPE_AGENT)
            ->where('status', 1)
            ->where('department_id', $admin->department_id)
            ->select(['id', 'nickname', 'username'])
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($agent) {
                return [
                    'label' => $agent->nickname ?: $agent->username,
                    'value' => $agent->id,
                ];
            });

        return Response::success($agents);
    }

    /**
     * 账变记录
     * @group channel
     * @auth true
     */
    public function deliveryRecord(): Grid
    {
        return Grid::create(new $this->playerDeliveryRecord(), function (Grid $grid) {
            $grid->title(admin_trans('player_delivery_record.title'));
            $grid->model()->with(['player', 'player.storeAdmin', 'machine'])->orderBy('created_at', 'desc');
            $grid->autoHeight();
            $grid->bordered(true);
            $exAdminFilter = Request::input('ex_admin_filter', []);

            /** @var AdminUser $admin */
            $admin = Admin::user();

            // 根据账号类型过滤账变记录
            if ($admin->type === AdminUser::TYPE_STORE) {
                // 店家：查询本店家下的玩家账变记录
                $grid->model()->whereHas('player', function ($query) use ($admin) {
                    $query->where('store_admin_id', $admin->id);
                });
            } elseif ($admin->type === AdminUser::TYPE_AGENT) {
                // 代理：查询所有下级店家的玩家账变记录
                $storeIds = $admin->childStores()
                    ->where('type', AdminUser::TYPE_STORE)
                    ->pluck('id')
                    ->toArray();
                if (empty($storeIds)) {
                    // 代理没有下级店家，返回空结果
                    $grid->model()->whereRaw('1 = 0');
                } else {
                    $grid->model()->whereHas('player', function ($query) use ($storeIds) {
                        $query->whereIn('store_admin_id', $storeIds);
                    });
                }
            } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
                // 渠道：查询同一部门下的所有玩家账变记录
                $grid->model()->whereHas('player', function ($query) use ($admin) {
                    $query->where('department_id', $admin->department_id);
                });
            }
            if (!empty($exAdminFilter['created_at_start'])) {
                $grid->model()->where('created_at', '>=', $exAdminFilter['created_at_start']);
            }
            if (!empty($exAdminFilter['created_at_end'])) {
                $grid->model()->where('created_at', '<=', $exAdminFilter['created_at_end']);
            }
            if (!empty($exAdminFilter['platform_id'])) {
                $grid->model()->where('platform_id', $exAdminFilter['platform_id']);
            }
            if (!empty($exAdminFilter['player']['name'])) {
                $grid->model()->whereHas('player', function ($query) use ($exAdminFilter) {
                    $query->where('name', 'like', '%' . $exAdminFilter['player']['name'] . '%');
                });
            }
            if (!empty($exAdminFilter['player']['uuid'])) {
                $grid->model()->whereHas('player', function ($query) use ($exAdminFilter) {
                    $query->where('uuid', $exAdminFilter['player']['uuid']);
                });
            }
            // 店家筛选
            if (!empty($exAdminFilter['player']['store_admin_id'])) {
                $grid->model()->whereHas('player', function ($query) use ($exAdminFilter) {
                    $query->where('store_admin_id', $exAdminFilter['player']['store_admin_id']);
                });
            }
            if (!empty($exAdminFilter['search_source'])) {
                $searchSource = $exAdminFilter['search_source'];
                $grid->model()->where('source', $searchSource);
            }
            if (!empty($exAdminFilter['activity'])) {
                $target_id = PlayerMoneyEditLog::query()
                    ->leftJoin('activity_content', 'activity_content.id', 'player_money_edit_log.activity')
                    ->where('activity_id', $exAdminFilter['activity'])
                    ->pluck('player_money_edit_log.id')->toArray();
                $grid->model()->where('target', 'player_money_edit_log')->whereIn('target_id', $target_id);
            }
            $query = clone $grid->model();
            $totalData = $query->selectRaw('sum(if(`type`=' . PlayerDeliveryRecord::TYPE_PRESENT_IN . ',`amount`,0)) as total_in_amount, sum(if(`type`= ' . PlayerDeliveryRecord::TYPE_PRESENT_OUT . ',`amount`,0)) as total_out_amount, sum(if(`type`= ' . PlayerDeliveryRecord::TYPE_MACHINE . ',`amount`,0)) as total_machine_amount')->first();
            $layout = Layout::create();
            $layout->row(function (Row $row) use ($totalData) {
                $row->gutter([10, 0]);
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()->value(!empty($totalData['total_in_amount']) ? floatval($totalData['total_in_amount']) : 0)->prefix(admin_trans('player_delivery_record.total_in_amount'))->valueStyle([
                            'font-size' => '14px',
                            'font-weight' => '500',
                            'text-align' => 'center'
                        ])),
                    ])->bodyStyle([
                        'display' => 'flex',
                        'align-items' => 'center',
                        'height' => '30px',
                        'padding' => '0px'
                    ])->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px'])
                    , 4);
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()->value(!empty($totalData['total_out_amount']) ? floatval($totalData['total_out_amount']) : 0)->prefix(admin_trans('player_delivery_record.total_out_amount'))->valueStyle([
                            'font-size' => '14px',
                            'font-weight' => '500',
                            'text-align' => 'center'
                        ])),
                    ])->bodyStyle([
                        'display' => 'flex',
                        'align-items' => 'center',
                        'height' => '30px',
                        'padding' => '0px'
                    ])->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px'])
                    , 4);
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()->value(!empty($totalData['total_machine_amount']) ? floatval($totalData['total_machine_amount']) : 0)->prefix(admin_trans('player_delivery_record.total_machine_amount'))->valueStyle([
                            'font-size' => '14px',
                            'font-weight' => '500',
                            'text-align' => 'center'
                        ])),
                    ])->bodyStyle([
                        'display' => 'flex',
                        'align-items' => 'center',
                        'height' => '30px',
                        'padding' => '0px'
                    ])->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px'])
                    , 4);
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()->value(bcsub(bcadd(($totalData['total_machine_amount'] ?? 0),
                            ($totalData['total_in_amount'] ?? 0), 2), ($totalData['total_out_amount'] ?? 0),
                            2))->prefix(admin_trans('channel_agent.total'))->valueStyle([
                            'font-size' => '14px',
                            'font-weight' => '500',
                            'text-align' => 'center'
                        ])),
                    ])->bodyStyle([
                        'display' => 'flex',
                        'align-items' => 'center',
                        'height' => '30px',
                        'padding' => '0px'
                    ])->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px'])
                    , 4);
            })->style(['background' => '#fff']);
            $grid->tools([$layout]);
            $grid->bordered();
            $grid->autoHeight();
            $grid->column('id', admin_trans('player_delivery_record.fields.id'))->align('center');
            $grid->column('player.name', admin_trans('player.fields.device_name'))->align('center')->width(120);
            $grid->column('player.uuid', admin_trans('player.fields.device_uuid'))->align('center');
            $grid->column('player.storeAdmin.nickname', admin_trans('admin.store'))->display(function ($val, PlayerDeliveryRecord $data) {
                if (!empty($data->player->storeAdmin)) {
                    return Html::create()->content([
                        Tag::create($data->player->storeAdmin->nickname)->color('blue')
                    ]);
                }
                return Html::create()->content([
                    Tag::create(admin_trans('admin.unassigned'))->color('default')
                ]);
            })->align('center');
            $grid->column('source', admin_trans('player_delivery_record.fields.source'))->display(function (
                $val,
                PlayerDeliveryRecord $data
            ) {
                // 优先使用翻译，如果翻译不存在则使用原始值
                $transKey = 'message.target.' . $val;
                $translatedText = admin_trans($transKey);
                // 如果翻译不存在（返回的是翻译键本身），则使用原始值
                if ($translatedText === $transKey) {
                    $translatedText = $val;
                }

                switch ($data->type) {
                    case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD:
                    case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT:
                    case PlayerDeliveryRecord::TYPE_RECHARGE:
                    case PlayerDeliveryRecord::TYPE_WITHDRAWAL:
                    case PlayerDeliveryRecord::TYPE_WITHDRAWAL_BACK:
                    case PlayerDeliveryRecord::TYPE_REGISTER_PRESENT:
                    case PlayerDeliveryRecord::TYPE_SPECIAL:
                    case PlayerDeliveryRecord::TYPE_MACHINE:
                        return Tag::create($translatedText)->color('red');
                    case PlayerDeliveryRecord::TYPE_PRESENT_IN:
                    case PlayerDeliveryRecord::TYPE_PRESENT_OUT:
                        return Tag::create($translatedText)->color('green');
                    case PlayerDeliveryRecord::TYPE_BET:
                    case PlayerDeliveryRecord::TYPE_CANCEL_BET:
                    case PlayerDeliveryRecord::TYPE_SETTLEMENT:
                    case PlayerDeliveryRecord::TYPE_RE_SETTLEMENT:
                        return Tag::create($translatedText)->color('blue');
                    case PlayerDeliveryRecord::TYPE_GIFT:
                        return Tag::create($translatedText)->color('pink');
                    case PlayerDeliveryRecord::TYPE_PREPAY:
                        return Tag::create($translatedText)->color('cyan');
                    case PlayerDeliveryRecord::TYPE_REFUND:
                        // 机台上分失败退款时，显示机台代码（与上分/下分保持 orange 风格）
                        if ($data->machine) {
                            return Tag::create('退款-' . $data->machine->code)->color('orange')->style(['cursor' => 'pointer'])->modal([
                                $this,
                                'machineInfo'
                            ], ['data' => $data->machine->toArray()])->width('60%')->title($data->machine->code . ' ' . $data->machine->name);
                        }
                        return Tag::create($translatedText)->color('cyan');
                    case PlayerDeliveryRecord::TYPE_MACHINE_UP:
                    case PlayerDeliveryRecord::TYPE_MACHINE_DOWN:
                        if ($data->machine) {
                            return Tag::create($data->machine->code)->color('orange')->style(['cursor' => 'pointer'])->modal([
                                $this,
                                'machineInfo'
                            ],
                                ['data' => $data->machine->toArray()])->width('60%')->title($data->machine->code . ' ' . $data->machine->name);
                        }else{
                            return Tag::create($translatedText)->color('cyan');
                        }
                        break;
                    case PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS:
                    case PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD: // ⭐ 摸奖券奖励
                    case PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD:
                    case PlayerDeliveryRecord::TYPE_SPIN_REWARD:
                        return Tag::create($translatedText)->color('blue');
                    case PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS:
                    case PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS:
                    case PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS:
                        return Tag::create($translatedText)->color('#eb2f96');
                    case PlayerDeliveryRecord::TYPE_PROFIT:
                    case PlayerDeliveryRecord::TYPE_REVERSE_WATER:
                    case PlayerDeliveryRecord::TYPE_REVERSE_WATER_POOL:
                        return Tag::create($translatedText)->color('purple');
                    case PlayerDeliveryRecord::TYPE_GAME_PLATFORM_IN:
                        /** @var PlayerWalletTransfer $playerWalletTransfer */
                        $playerWalletTransfer = PlayerWalletTransfer::query()->where('id', $data->target_id)->first();
                        return Tag::create($playerWalletTransfer->gamePlatform->name)->color('purple');
                    case PlayerDeliveryRecord::TYPE_NATIONAL_INVITE:
                    case PlayerDeliveryRecord::TYPE_RECHARGE_REWARD:
                    case PlayerDeliveryRecord::TYPE_DAMAGE_REBATE:
                    case PlayerDeliveryRecord::TYPE_LOTTERY:
                    case PlayerDeliveryRecord::TYPE_CHILDREN_CASHBACK:
                        return Tag::create($translatedText)->color('orange');
                    case PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT:
                        /** @var PlayerWalletTransfer $playerWalletTransfer */
                        $playerWalletTransfer = PlayerWalletTransfer::query()->where('id', $data->target_id)->first();
                        return Tag::create($playerWalletTransfer->gamePlatform->name)->color('orange');
                    case PlayerDeliveryRecord::TYPE_AGENT_OUT:
                    case PlayerDeliveryRecord::TYPE_AGENT_IN:
                        return Tag::create($data->player->channel->name)->color('orange');
                    default:
                        return $translatedText ? Tag::create($translatedText)->color('default') : '';
                }
            })->align('center');
            $grid->column('type', admin_trans('player_delivery_record.fields.type'))
                ->display(function ($value, PlayerDeliveryRecord $data) {
                    switch ($value) {
                        case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD))->color('#2db7f5');
                            break;
                        case PlayerDeliveryRecord::TYPE_PRESENT_IN:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_PRESENT_IN))->color('#8D3514');
                            break;
                        case PlayerDeliveryRecord::TYPE_PRESENT_OUT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_PRESENT_OUT))->color('#f50');
                            break;
                        case PlayerDeliveryRecord::TYPE_MACHINE_UP:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MACHINE_UP))->color('#9FCC84');
                            break;
                        case PlayerDeliveryRecord::TYPE_MACHINE_DOWN:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MACHINE_DOWN))->color('#668A50');
                            break;
                        case PlayerDeliveryRecord::TYPE_RECHARGE:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RECHARGE))->color('#3C87C9');
                            break;
                        case PlayerDeliveryRecord::TYPE_WITHDRAWAL:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_WITHDRAWAL))->color('#C98341');
                            break;
                        case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT))->color('#108ee9');
                            break;
                        case PlayerDeliveryRecord::TYPE_WITHDRAWAL_BACK:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_WITHDRAWAL_BACK))->color('#CC6600');
                            break;
                        case PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS))->color('#CC6600');
                            break;
                        case PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD: // ⭐ 摸奖券奖励
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD))->color('#CC6600');
                            break;
                        case PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD: // ⭐ 红包墙奖励
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD))->color('#096dd9');
                            break;
                        case PlayerDeliveryRecord::TYPE_SPIN_REWARD: // 轉數活動獎勵
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_SPIN_REWARD))->color('#13c2c2');
                            break;
                        case PlayerDeliveryRecord::TYPE_REGISTER_PRESENT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REGISTER_PRESENT))->color('#CC6600');
                            break;
                        case PlayerDeliveryRecord::TYPE_PROFIT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_PROFIT))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_LOTTERY:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_LOTTERY))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT))->color('#CC6600');
                            break;
                        case PlayerDeliveryRecord::TYPE_GAME_PLATFORM_IN:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_GAME_PLATFORM_IN))->color('#108ee9');
                            break;
                        case PlayerDeliveryRecord::TYPE_NATIONAL_INVITE:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_NATIONAL_INVITE))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_RECHARGE_REWARD:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RECHARGE_REWARD))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_DAMAGE_REBATE:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_DAMAGE_REBATE))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_REVERSE_WATER:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REVERSE_WATER))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_REVERSE_WATER_POOL:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REVERSE_WATER_POOL))->color('#722ed1');
                            break;
                        case PlayerDeliveryRecord::TYPE_SPECIAL:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_SPECIAL))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_MACHINE:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MACHINE))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_AGENT_OUT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_AGENT_OUT))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_AGENT_IN:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_AGENT_IN))->color('#e8c521');
                            break;
                        case PlayerDeliveryRecord::TYPE_BET:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_BET))->color('#1890ff');
                            break;
                        case PlayerDeliveryRecord::TYPE_CANCEL_BET:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_CANCEL_BET))->color('#52c41a');
                            break;
                        case PlayerDeliveryRecord::TYPE_GIFT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_GIFT))->color('#eb2f96');
                            break;
                        case PlayerDeliveryRecord::TYPE_SETTLEMENT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_SETTLEMENT))->color('#13c2c2');
                            break;
                        case PlayerDeliveryRecord::TYPE_RE_SETTLEMENT:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RE_SETTLEMENT))->color('#722ed1');
                            break;
                        case PlayerDeliveryRecord::TYPE_PREPAY:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_PREPAY))->color('#fa8c16');
                            break;
                        case PlayerDeliveryRecord::TYPE_REFUND:
                            // 机台上分失败退款：标签加"机台"前缀以便区分
                            $label = admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REFUND);
                            if (!empty($data->machine_id)) {
                                $label = admin_trans('player_delivery_record.machine_refund');
                            }
                            $tag = Tag::create($label)->color('#a0d911');
                            break;
                        case PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD))->color('#CC6600');
                            break;
                        case PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD))->color('#096dd9');
                            break;
                        case PlayerDeliveryRecord::TYPE_SPIN_REWARD:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_SPIN_REWARD))->color('#13c2c2');
                            break;
                        case PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS))->color('#eb2f96');
                            break;
                        case PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS))->color('#722ed1');
                            break;
                        case PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS))->color('#eb2f96');
                            break;
                        case PlayerDeliveryRecord::TYPE_CHILDREN_CASHBACK:
                            $tag = Tag::create(admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_CHILDREN_CASHBACK))->color('#e8c521');
                            break;
                        default:
                            $tag = '';
                    }
                    return Html::create()->content([
                        $tag
                    ]);
                })->align('center')->sortable();
            $grid->column('remark', admin_trans('player_withdraw_record.fields.remark'))->display(function ($value) {
                return Html::create()->content([
                    Html::div()->content($value),
                ]);
            })->width('150px')->align('center');
            $grid->column('activity', admin_trans('activity.title'))->display(function (
                $activity,
                PlayerDeliveryRecord $data
            ) {
                if ($data->target == 'player_money_edit_log') {
                    $activityContent = PlayerMoneyEditLog::query()
                        ->leftJoin('activity_content', 'activity_content.id', '=', 'player_money_edit_log.activity')
                        ->select('activity_content.name', 'activity_content.activity_id')
                        ->where('player_money_edit_log.id', '=', $data->target_id)
                        ->first();
                    return Html::create()->content([
                        Html::div()->content($activity),
                        Html::create($activityContent->name)->style([
                            'cursor' => 'pointer',
                            'color' => 'rgb(24, 144, 255)'
                        ])->drawer(['addons-webman-controller-ActivityController', 'details'],
                            ['id' => $activityContent->activity_id]),
                    ]);
                }
            });
            $grid->column('amount', admin_trans('player_delivery_record.fields.amount'))->display(function (
                $val,
                PlayerDeliveryRecord $data
            ) {
                switch ($data->type) {
                    case PlayerDeliveryRecord::TYPE_PRESENT_OUT:
                    case PlayerDeliveryRecord::TYPE_MACHINE_UP:
                    case PlayerDeliveryRecord::TYPE_WITHDRAWAL:
                    case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT:
                    case PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT:
                    case PlayerDeliveryRecord::TYPE_AGENT_OUT:
                    case PlayerDeliveryRecord::TYPE_BET:
                    case PlayerDeliveryRecord::TYPE_GIFT:
                    case PlayerDeliveryRecord::TYPE_PREPAY:
                    case PlayerDeliveryRecord::COIN_DEDUCT:
                        return Html::create()->content(['-' . $val])->style(['color' => '#cd201f']);
                    case PlayerDeliveryRecord::TYPE_SPECIAL:
                        if ($data->amount_after < $data->amount_before) {
                            return Html::create()->content(['-' . $val])->style(['color' => '#cd201f']);
                        }
                        return Html::create()->content(['+' . $val])->style(['color' => 'green']);
                    case PlayerDeliveryRecord::TYPE_RE_SETTLEMENT:
                        // 重新结算根据金额正负显示
                        if ($val < 0) {
                            return Html::create()->content([$val])->style(['color' => '#cd201f']);
                        }
                        return Html::create()->content(['+' . $val])->style(['color' => 'green']);
                    default:
                        return Html::create()->content(['+' . $val])->style(['color' => 'green']);
                }
            })->align('center');
            $grid->column('amount_after', admin_trans('player_delivery_record.fields.amount_after'))->align('center');
            $grid->column('amount_before', admin_trans('player_delivery_record.fields.amount_before'))->align('center');
            $grid->column('user_name', admin_trans('player_delivery_record.fields.user_name'))->display(function (
                $val,
                PlayerDeliveryRecord $data
            ) {
                $name = admin_trans('channel_agent.player');
                if (in_array($data->type, [
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD,
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT,
                    PlayerDeliveryRecord::TYPE_SPECIAL,
                ])) {
                    $name = $data->user_name ?? admin_trans('channel_agent.admin');
                }
                if ($data->type == PlayerDeliveryRecord::TYPE_MACHINE_DOWN && !empty($data->user_id)) {
                    $name = $data->user_name ?? admin_trans('channel_agent.admin');
                }
                return Html::create()->content([
                    Html::div()->content($name),
                ]);
            });
            $grid->column('created_at',
                admin_trans('player_delivery_record.fields.created_at'))->sortable()->align('center');
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });
            $grid->filter(function (Filter $filter) use ($admin) {
                $filter->like()->text('player.name')->placeholder(admin_trans('player.fields.device_name'));
                $filter->like()->text('player.uuid')->placeholder(admin_trans('player.fields.device_uuid'));
                $filter->eq()->select('search_source')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player_delivery_record.fields.source'))
                    ->options([
                        'modified_amount_add' => admin_trans('message.target.modified_amount_add'),
                        'modified_amount_deduct' => admin_trans('message.target.modified_amount_deduct'),
                        'wallet_modify' => admin_trans('message.target.wallet_modify'),
                        'artificial_recharge' => admin_trans('message.target.artificial_recharge'),
                        'self_recharge' => admin_trans('message.target.self_recharge'),
                        'gb_recharge' => admin_trans('message.target.gb_recharge'),
                        'coin_recharge' => admin_trans('message.target.coin_recharge'),
                        'talk_recharge' => admin_trans('message.target.talk_recharge'),
                        'channel_withdrawal' => admin_trans('message.target.channel_withdrawal'),
                        'artificial_withdrawal' => admin_trans('message.target.artificial_withdrawal'),
                        'gb_withdrawal' => admin_trans('message.target.gb_withdrawal'),
                        'talk_withdrawal' => admin_trans('message.target.talk_withdrawal'),
                        'withdrawal_back' => admin_trans('message.target.withdrawal_back'),
                        'ticket_open_score' => admin_trans('message.target.ticket_open_score'),
                        'ticket_redeem' => admin_trans('message.target.ticket_redeem'),
                        'deposit_qr' => admin_trans('message.target.deposit_qr'),
                        'lottery_game' => admin_trans('message.target.lottery_game'),
                        'lottery_random' => admin_trans('message.target.lottery_random'),
                        'lottery_fixed' => admin_trans('message.target.lottery_fixed'),
                        'lottery_ticket_reward' => admin_trans('message.target.lottery_ticket_reward'),
                        'machine_up' => admin_trans('message.target.machine_up'),
                        'machine_down' => admin_trans('message.target.machine_down'),
                        'birthday_bonus' => admin_trans('message.target.birthday_bonus'),
                        'vip_upgrade_bonus' => admin_trans('message.target.vip_upgrade_bonus'),
                        'vip_daily_login_bonus' => admin_trans('message.target.vip_daily_login_bonus'),
                        'activity_bonus' => admin_trans('message.target.activity_bonus'),
                        'register_present' => admin_trans('message.target.register_present'),
                        'profit' => admin_trans('message.target.profit'),
                        'national_invite' => admin_trans('message.target.national_invite'),
                        'national_promoter' => admin_trans('message.target.national_promoter'),
                        'player_recharge_record' => admin_trans('message.target.player_recharge_record'),
                        'damage_rebate' => admin_trans('message.target.damage_rebate'),
                        'reverse_water' => admin_trans('message.target.reverse_water'),
                        'reverse_water_pool' => admin_trans('message.target.reverse_water_pool'),
                        'machine_put_coins' => admin_trans('message.target.machine_put_coins'),
                        'coin_add' => admin_trans('message.target.coin_add'),
                        'coin_deduct' => admin_trans('message.target.coin_deduct'),
                        'agent_in' => admin_trans('message.target.agent_in'),
                        'agent_out' => admin_trans('message.target.agent_out'),
                        'storage_recharge' => admin_trans('message.target.storage_recharge'),
                        'retry_refund' => admin_trans('message.target.retry_refund'),
                        'reverse_children_cashback' => admin_trans('message.target.reverse_children_cashback'),
                        'spin_activity' => admin_trans('message.target.spin_reward'),
                    ]);
                $filter->select('search_type')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('channel_agent.type'))
                    ->options([
                        0 => admin_trans('channel_agent.all'),
                        1 => admin_trans('channel_agent.player_type_store'),
                        2 => admin_trans('channel_agent.player_type_device'),
                    ]);

                // 店家筛选
                if ($admin->type === AdminUser::TYPE_AGENT) {
                    // 代理：显示下级店家筛选
                    $filter->eq()->select('player.store_admin_id')
                        ->showSearch()
                        ->style(['width' => '200px'])
                        ->dropdownMatchSelectWidth()
                        ->placeholder(admin_trans('admin.store'))
                        ->remoteOptions(admin_url([$this, 'getStoreOptions']));
                }

                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
                $filter->eq()->select('platform_id')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player_wallet_transfer.fields.platform_name'))
                    ->remoteOptions(admin_url([
                        'addons-webman-controller-GamePlatformController',
                        'getGamePlatformOptions'
                    ]));
                $filter->in()->select('type')
                    ->placeholder(admin_trans('player_delivery_record.fields.type'))
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->multiple()
                    ->options([
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD),
                        PlayerDeliveryRecord::TYPE_MACHINE_UP => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MACHINE_UP),
                        PlayerDeliveryRecord::TYPE_MACHINE_DOWN => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MACHINE_DOWN),
                        PlayerDeliveryRecord::TYPE_RECHARGE => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RECHARGE),
                        PlayerDeliveryRecord::TYPE_WITHDRAWAL => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_WITHDRAWAL),
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT),
                        PlayerDeliveryRecord::TYPE_LOTTERY => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_LOTTERY),
                        PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT),
                        PlayerDeliveryRecord::TYPE_GAME_PLATFORM_IN => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_GAME_PLATFORM_IN),
                        PlayerDeliveryRecord::TYPE_NATIONAL_INVITE => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_NATIONAL_INVITE),
                        PlayerDeliveryRecord::TYPE_RECHARGE_REWARD => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RECHARGE_REWARD),
                        PlayerDeliveryRecord::TYPE_DAMAGE_REBATE => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_DAMAGE_REBATE),
                        PlayerDeliveryRecord::TYPE_REVERSE_WATER => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REVERSE_WATER),
                        PlayerDeliveryRecord::TYPE_REVERSE_WATER_POOL => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REVERSE_WATER_POOL),
                        PlayerDeliveryRecord::TYPE_SPECIAL => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_SPECIAL),
                        PlayerDeliveryRecord::TYPE_MACHINE => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MACHINE),
                        PlayerDeliveryRecord::TYPE_BET => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_BET),
                        PlayerDeliveryRecord::TYPE_CANCEL_BET => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_CANCEL_BET),
                        PlayerDeliveryRecord::TYPE_GIFT => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_GIFT),
                        PlayerDeliveryRecord::TYPE_SETTLEMENT => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_SETTLEMENT),
                        PlayerDeliveryRecord::TYPE_RE_SETTLEMENT => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RE_SETTLEMENT),
                        PlayerDeliveryRecord::TYPE_PREPAY => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_PREPAY),
                        PlayerDeliveryRecord::TYPE_REFUND => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REFUND),
                        PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD),
                        PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD),
                        PlayerDeliveryRecord::TYPE_SPIN_REWARD => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_SPIN_REWARD),
                        PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS),
                        PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS),
                        PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS),
                        PlayerDeliveryRecord::TYPE_CHILDREN_CASHBACK => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_CHILDREN_CASHBACK),
                    ]);
            });
            $grid->expandFilter(false);
        });
    }

    /**
     * 交班报表
     * @group channel
     * @auth true
     */
    public function storeAgentShiftHandoverRecord(): Grid
    {
        return Grid::create(new $this->storeAgentShiftHandoverRecord(), function (Grid $grid) {
            $grid->title(admin_trans('channel_agent.shift_handover_record'));
            $grid->model()->where('bind_admin_user_id', Admin::user()->id)->orderBy('id', 'desc');
            if (!empty($exAdminFilter['created_at_start'])) {
                $grid->model()->where('created_at', '>=', $exAdminFilter['created_at_start']);
            }
            if (!empty($exAdminFilter['created_at_end'])) {
                $grid->model()->where('created_at', '<=', $exAdminFilter['created_at_end']);
            }
            $grid->autoHeight();
            $grid->bordered(true);
            $grid->column('id', 'ID')->fixed(true)->align('center');
            $grid->column('total_in', admin_trans('channel_agent.present_in'))->sortable()->align('center');
            $grid->column('total_out', admin_trans('channel_agent.present_out'))->sortable()->align('center');
            $grid->column('machine_point', admin_trans('channel_agent.machine_put'))->sortable()->align('center');
            $grid->column('total_profit_amount', admin_trans('channel_agent.total_profit_amount'))->sortable()->align('center');
            $grid->column('start_time', admin_trans('channel_agent.start_time'))->ellipsis(true)->align('center');
            $grid->column('end_time', admin_trans('channel_agent.end_time'))->ellipsis(true)->align('center');
            $grid->column('user_name', admin_trans('channel_agent.admin'))->align('center');
            $grid->column('created_at', admin_trans('channel_agent.created_at'))->ellipsis(true)->align('center');
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('user_name')->placeholder(admin_trans('channel_agent.admin'));
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });
            $grid->hideDelete();
            $grid->expandFilter(false);
        });
    }

    /**
     * 获取店家选项（用于筛选）
     * @auth true
     * @return Response
     */
    public function getStoreOptions(): Response
    {
        /** @var AdminUser $admin */
        $admin = Admin::user();

        $query = AdminUser::query()
            ->where('type', AdminUser::TYPE_STORE)
            ->where('status', AdminUser::STATUS_ENABLED);

        if ($admin->type === AdminUser::TYPE_AGENT) {
            // 代理：只显示自己的下级店家
            $query->where('parent_admin_id', $admin->id);
        } elseif ($admin->type === AdminUser::TYPE_CHANNEL) {
            // 渠道：显示所属渠道的所有店家
            $query->where('department_id', $admin->department_id);
        }

        $stores = $query->select(['id', 'username', 'nickname'])
            ->orderBy('id', 'desc')
            ->get()
            ->map(function ($store) {
                return [
                    'label' => $store->nickname ?: $store->username,
                    'value' => $store->id,
                ];
            });

        return Response::success($stores);
    }
}
