<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\Activity;
use addons\webman\model\AdminUser;
use addons\webman\model\GameType;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\PlayerGameLog;
use addons\webman\model\PlayerMoneyEditLog;
use addons\webman\model\PlayerWalletTransfer;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\common\Icon;
use ExAdmin\ui\component\detail\Detail;
use ExAdmin\ui\component\echart\LineChart;
use ExAdmin\ui\component\grid\avatar\Avatar;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\FilterColumn;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\statistic\Statistic;
use ExAdmin\ui\component\grid\tabs\Tabs;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\component\layout\layout\Layout;
use ExAdmin\ui\component\layout\Row;
use ExAdmin\ui\response\Response;
use ExAdmin\ui\support\Container;
use ExAdmin\ui\support\Request;
use Illuminate\Support\Carbon;
use support\Db;

/**
 * 账变记录
 * @group channel
 */
class ChannelPlayerDeliveryRecordController
{
    protected $model;

    public function __construct()
    {
        $this->model = plugin()->webman->config('database.player_delivery_record_model');
    }

    /**
     * 玩家账变
     * @group channel
     * @auth true
     */
    public function index(): Grid
    {
        $storeOptions = $this->storeOptions();
        return Grid::create(new $this->model(), function (Grid $grid) use ($storeOptions) {
            $grid->title(admin_trans('player_delivery_record.title'));
            $grid->model()->with(['player', 'machine'])->orderBy('created_at', 'desc');
            $grid->autoHeight();
            $grid->bordered(true);
            $exAdminFilter = Request::input('ex_admin_filter', []);

            /**
             * 可见范围：主站不限，渠道限本渠道，代理限下级店家，店家限自己。
             * DataPermissions 全局作用域在 data_type=0 或无角色时不过滤，这里显式收口。
             */
            /** @var AdminUser $admin */
            $admin = Admin::user();
            if ($admin->type === AdminUser::TYPE_CHANNEL) {
                // 渠道：只看本渠道的账变记录
                $grid->model()->where('department_id', $admin->department_id);
            } elseif ($admin->type === AdminUser::TYPE_AGENT) {
                // 代理：查询所有下级店家的玩家记录
                $storeIds = $admin->childStores()->where('type', AdminUser::TYPE_STORE)->pluck('id');
                $grid->model()->whereHas('player', function ($query) use ($storeIds) {
                    $query->whereIn('store_admin_id', $storeIds);
                });
            } elseif ($admin->type === AdminUser::TYPE_STORE) {
                // 店家：查询自己的玩家记录
                $grid->model()->whereHas('player', function ($query) use ($admin) {
                    $query->where('store_admin_id', $admin->id);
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
            if (!empty($exAdminFilter['player']['uuid'])) {
                $grid->model()->whereHas('player', function ($query) use ($exAdminFilter) {
                    $query->where('uuid', $exAdminFilter['player']['uuid']);
                });
            }
            if (!empty($exAdminFilter['player']['phone'])) {
                $grid->model()->whereHas('player', function ($query) use ($exAdminFilter) {
                    $query->where('phone', $exAdminFilter['player']['phone']);
                });
            }
            if (!empty($exAdminFilter['store_id'])) {
                $grid->model()->whereHas('player', function ($query) use ($exAdminFilter) {
                    $query->where('store_admin_id', $exAdminFilter['store_id']);
                });
            }
            if (!empty($exAdminFilter['player']['recommend_player']['uuid'])) {
                $grid->model()->whereHas('player.recommend_player', function ($query) use ($exAdminFilter) {
                    $query->where('uuid', $exAdminFilter['player']['recommend_player']['uuid']);
                });
            }
            if (isset($exAdminFilter['search_type'])) {
                $grid->model()->whereHas('player', function ($query) use ($exAdminFilter) {
                    $query->where('is_test', $exAdminFilter['search_type']);
                });
            }
            if (!empty($exAdminFilter['search_source'])) {
                $searchSource = $exAdminFilter['search_source'];
                $grid->model()->where('source', $searchSource);
            }
            if (!empty($exAdminFilter['activity'])) {
                $target_id = PlayerMoneyEditLog::query()
                    ->leftJoin('activity_content','activity_content.id','player_money_edit_log.activity')
                    ->where('activity_id', $exAdminFilter['activity'])
                    ->pluck('player_money_edit_log.id')->toArray();
                $grid->model()->where('target', 'player_money_edit_log')->whereIn('target_id',$target_id);
            }
            // 类型下拉须并入统计查询：框架的 in 筛选规则要到渲染时才作用于列表，卡片在此之前取数
            if (!empty($exAdminFilter['type'])) {
                $grid->model()->whereIn('type', (array)$exAdminFilter['type']);
            }
            $query = clone $grid->model();
            $totalData = $query->selectRaw(
                'sum(if(`type`=' . PlayerDeliveryRecord::TYPE_PRESENT_IN . ',`amount`,0)) as total_in_amount, ' .
                'sum(if(`type`= ' . PlayerDeliveryRecord::TYPE_PRESENT_OUT . ',`amount`,0)) as total_out_amount, ' .
                'sum(if(`type`= ' . PlayerDeliveryRecord::TYPE_MACHINE . ',`amount`,0)) as total_machine_amount, ' .
                // 游戏点加减按「变更前→变更后」归一：amount 是幅度（提现/扣点/机台下分都存正数），
                // 单看 amount 正负会把扣减算成加点。
                'sum(if(`amount_after` > `amount_before`, abs(`amount`), 0)) as total_add_amount, ' .
                'sum(if(`amount_after` < `amount_before`, abs(`amount`), 0)) as total_sub_amount'
            )->first();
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
                            2))->prefix(admin_trans('common.total'))->valueStyle([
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

            // 游戏点加减卡片（加点 / 减点 / 净额）
            $statCard = function ($value, $label) {
                return Card::create([
                    Row::create()->column(Statistic::create()->value($value)->prefix($label)->valueStyle([
                        'font-size' => '14px',
                        'font-weight' => '500',
                        'text-align' => 'center'
                    ])),
                ])->bodyStyle([
                    'display' => 'flex',
                    'align-items' => 'center',
                    'height' => '30px',
                    'padding' => '0px'
                ])->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px']);
            };
            $layout->row(function (Row $row) use ($statCard, $totalData) {
                $row->gutter([10, 0]);
                $addAmount = floatval($totalData['total_add_amount'] ?? 0);
                $subAmount = floatval($totalData['total_sub_amount'] ?? 0);
                $row->column($statCard($addAmount, admin_trans('player_delivery_record.total_add_amount')), 8);
                $row->column($statCard($subAmount, admin_trans('player_delivery_record.total_sub_amount')), 8);
                $row->column($statCard($addAmount - $subAmount, admin_trans('player_delivery_record.total_net_amount')), 8);
            })->style(['background' => '#fff']);
            $grid->tools([$layout]);
            $grid->bordered();
            $grid->autoHeight();
            $grid->column('id', admin_trans('player_delivery_record.fields.id'))->align('center');
            $grid->column('player.uuid', admin_trans('player.fields.uuid'))->align('center');
            $grid->column('player.phone', admin_trans('player.fields.phone'))->display(function (
                $val,
                PlayerDeliveryRecord $data
            ) {
                $image = $data->player->avatar ? Avatar::create()->src(is_numeric($data->player->avatar) ? config('def_avatar.' . $data->player->avatar) : $data->player->avatar) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($data->player->phone)
                ]);
            })->align('center')->filter(
                FilterColumn::like()->text('player.phone')
            );
            $grid->column('player.name', admin_trans('player.fields.device_name'))->align('center');
            $grid->column('player.type', admin_trans('player.fields.type'))->display(function ($val, PlayerDeliveryRecord $data) {
                return Html::create()->content([
                    $data->player->is_test == 1 ? Tag::create(admin_trans('player.fields.is_test'))->color('red') : Tag::create(admin_trans('player.player'))->color('green')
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
                    case PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE:
                    case PlayerDeliveryRecord::TYPE_RECHARGE:
                    case PlayerDeliveryRecord::TYPE_WITHDRAWAL:
                    case PlayerDeliveryRecord::TYPE_WITHDRAWAL_BACK:
                    case PlayerDeliveryRecord::TYPE_REGISTER_PRESENT:
                    case PlayerDeliveryRecord::COIN_ADD:
                    case PlayerDeliveryRecord::COIN_DEDUCT:
                    case PlayerDeliveryRecord::TYPE_SPECIAL:
                    case PlayerDeliveryRecord::TYPE_MACHINE:
                        return Tag::create($translatedText)->color('red');
                    case PlayerDeliveryRecord::TYPE_PRESENT_IN:
                    case PlayerDeliveryRecord::TYPE_PRESENT_OUT:
                        return Tag::create($translatedText)->color('green');
                    case PlayerDeliveryRecord::TYPE_BET:
                    case PlayerDeliveryRecord::TYPE_CANCEL_BET:
                    case PlayerDeliveryRecord::TYPE_SETTLEMENT:
                    case PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS:
                    case PlayerDeliveryRecord::TYPE_RE_SETTLEMENT:
                        return Tag::create($translatedText)->color('blue');
                    case PlayerDeliveryRecord::TYPE_GIFT:
                        return Tag::create($translatedText)->color('pink');
                    case PlayerDeliveryRecord::TYPE_PREPAY:
                    case PlayerDeliveryRecord::TYPE_REFUND:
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
                    case PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS:
                    case PlayerDeliveryRecord::TYPE_VIP_UPGRADE_BONUS:
                    case PlayerDeliveryRecord::TYPE_VIP_DAILY_LOGIN_BONUS:
                    case PlayerDeliveryRecord::TYPE_LEADERBOARD_REWARD:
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
                    case PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD:
                    case PlayerDeliveryRecord::TYPE_SPIN_REWARD:
                        return Tag::create($translatedText)->color('orange');
                    case PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT:
                        /** @var PlayerWalletTransfer $playerWalletTransfer */
                        $playerWalletTransfer = PlayerWalletTransfer::query()->where('id', $data->target_id)->first();
                        return Tag::create($playerWalletTransfer->gamePlatform->name)->color('orange');
                    case PlayerDeliveryRecord::TYPE_AGENT_OUT:
                    case PlayerDeliveryRecord::TYPE_AGENT_IN:
                        return Tag::create($data->player->channel->name)->color('orange');
                    default:
                        return $translatedText ? Tag::create($translatedText)->color('gray') : '';
                }
            })->align('center');
            $grid->column('type', admin_trans('player_delivery_record.fields.type'))
                ->display(function ($value) {
                    if ($value === null || $value === '') {
                        return Html::create()->content(['']);
                    }
                    $label = admin_trans('player_delivery_record.type.' . $value);
                    return Html::create()->content([
                        Tag::create($label)->color(PlayerDeliveryRecord::typeColor((int)$value))
                    ]);
                })->align('center')->sortable();
            $grid->column('remark', admin_trans('player_withdraw_record.fields.remark'))->display(function ($value, PlayerDeliveryRecord $data) {
                $text = (string)$value;
                // 退款类型：在备注前增加机台名称
                if ((int)$data->type === PlayerDeliveryRecord::TYPE_REFUND) {
                    $machineName = (string)($data->machine_name ?: ($data->machine ? $data->machine->name : ''));
                    if ($machineName !== '') {
                        $text = trim($machineName . ' ' . $text);
                    }
                }
                return Html::create()->content([
                    Html::div()->content($text),
                ]);
            })->width('150px')->align('center');
            $grid->column('activity',admin_trans('activity.title'))->display(function ($activity,PlayerDeliveryRecord $data) {
                if($data->target == 'player_money_edit_log') {
                    $activityContent = PlayerMoneyEditLog::query()
                        ->leftJoin('activity_content', 'activity_content.id', '=', 'player_money_edit_log.activity')
                        ->select('activity_content.name','activity_content.activity_id')
                        ->where('player_money_edit_log.id', '=', $data->target_id)
                        ->first();
                    return Html::create()->content([
                        Html::div()->content($activity),
                        Html::create($activityContent->name)->style([
                            'cursor' => 'pointer',
                            'color' => 'rgb(24, 144, 255)'
                        ])->drawer(['addons-webman-controller-ActivityController', 'details'], ['id' => $activityContent->activity_id]),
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
                $name = admin_trans('player.player');
                if (in_array($data->type, [
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD,
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT,
                    PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE,
                    PlayerDeliveryRecord::TYPE_SPECIAL,
                ])) {
                    $name = $data->user_name ?? admin_trans('common.default.admin');
                }
                if ($data->type == PlayerDeliveryRecord::TYPE_MACHINE_DOWN && !empty($data->user_id)) {
                    $name = $data->user_name ?? admin_trans('common.default.admin');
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
            $grid->filter(function (Filter $filter) use ($storeOptions) {
                $filter->like()->text('player.uuid')->placeholder(admin_trans('player.fields.uuid'));
                $filter->like()->text('player.phone')->placeholder(admin_trans('player.fields.phone'));
                $filter->eq()->select('store_id')
                    ->placeholder(admin_trans('player_delivery_record.fields.store'))
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->options($storeOptions);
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
                        'leaderboard_reward' => admin_trans('message.target.leaderboard_reward'),
                        'reverse_children_cashback' => admin_trans('message.target.reverse_children_cashback'),
                        'red_packet' => admin_trans('message.target.red_packet'),
                        'spin_activity' => admin_trans('message.target.spin_reward'),
                    ]);
                $filter->select('search_type')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.type'))
                    ->options([
                        0 => admin_trans('player.player'),
                        1 => admin_trans('player.fields.is_test'),
                    ]);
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
                    ->options(PlayerDeliveryRecord::typeOptions())->when([
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD,
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT
                    ], function ($filter) {
                        $filter->eq()->select('activity')
                            ->showSearch()
                            ->style(['width' => '200px'])
                            ->dropdownMatchSelectWidth()
                            ->placeholder(admin_trans('activity_content.fields.name'))
                            ->remoteOptions(admin_url([$this, 'getActivity']));
                    });
            });
            $grid->expandFilter(false);
        });
    }

    /**
     * 门店选项，口径与 index() 的可见范围一致，保证列表里看得到的记录都能筛出来。
     * 含停用门店：停用不影响历史账变记录的可见性。
     * @return array
     */
    protected function storeOptions(): array
    {
        $admin = Admin::user();
        $query = AdminUser::query()->where('type', AdminUser::TYPE_STORE);

        if ($admin->type === AdminUser::TYPE_CHANNEL) {
            $query->where('department_id', $admin->department_id);
        } elseif ($admin->type === AdminUser::TYPE_AGENT) {
            $query->where('parent_admin_id', $admin->id);
        } elseif ($admin->type === AdminUser::TYPE_STORE) {
            $query->where('id', $admin->id);
        }

        return $query->orderBy('id', 'desc')
            ->get(['id', 'nickname', 'username'])
            ->mapWithKeys(function ($store) {
                $label = $store->nickname ?: $store->username;
                $label .= " ({$store->username})";
                return [$store->id => $label];
            })
            ->toArray();
    }

    /**
     * 机台信息
     * @param $data
     * @return Card
     */
    public function machineInfo($data): Card
    {
        $tabs = Tabs::create()
            ->pane(admin_trans('common.detail'), $this->detail($data))
            ->pane(admin_trans('common.chart'), $this->chart($data));
        return Card::create($tabs);
    }

    /**
     * 机台信息
     * @param $machine
     * @return Detail
     */
    public function detail($machine): Detail
    {
        return Detail::create($machine, function (Detail $detail) {
            $detail->item('id', admin_trans('machine.fields.id'));
            $detail->item('name', admin_trans('machine.fields.name'));
            $detail->item('code', admin_trans('machine.fields.code'))->span(2);
            $detail->item('picture_url', admin_trans('machine.fields.picture_url'))->image();
            $detail->item('odds_x', admin_trans('machine.fields.odds_x'));
            $detail->item('odds_y', admin_trans('machine.fields.odds_y'))->span(2);
            $detail->item('type', admin_trans('machine.fields.type'))->display(function ($val) {
                $color = 'orange';
                if ($val == GameType::TYPE_SLOT) {
                    $color = 'green';
                }
                return Tag::create(admin_trans('game_type.game_type.' . $val))->color($color);
            });
            $detail->item('created_at', admin_trans('machine.fields.created_at'));
            $detail->item('remark', admin_trans('machine.fields.remark'));
        });
    }

    /**
     * 机台趋势图
     * @param $data
     * @return LineChart
     */
    public function chart($data): LineChart
    {
        $range = Carbon::now()->subDays(15)->format('Y-m-d');
        $openPoint = PlayerGameLog::whereDate('created_at', '>=', $range)
            ->where('machine_id', $data['id'])
            ->groupBy('date')
            ->orderBy('date', 'DESC')
            ->get([
                DB::raw('Date(`created_at`) as date'),
                DB::raw('SUM(`open_point`) as value')
            ])
            ->toArray();
        $washPoint = PlayerGameLog::whereDate('created_at', '>=', $range)
            ->where('machine_id', $data['id'])
            ->groupBy('date')
            ->orderBy('date', 'DESC')
            ->get([
                DB::raw('Date(`created_at`) as date'),
                DB::raw('SUM(`wash_point`) as value')
            ])
            ->toArray();
        $openPoint = $openPoint ? array_column($openPoint, 'value', 'date') : [];
        $washPoint = $washPoint ? array_column($washPoint, 'value', 'date') : [];
        $xAxis = [];
        $openPointAxis = [];
        $washPointAxis = [];

        for ($i = 14; $i >= 0; $i--) {
            $date = Carbon::now()->subDays($i)->format('Y-m-d');
            $xAxis[] = $date;
            $openPointAxis[] = $openPoint[$date] ?? 0;
            $washPointAxis[] = $washPoint[$date] ?? 0;
        }

        return LineChart::create()
            ->height('280px')
            ->hideDateFilter()
            ->header(Html::create(admin_trans('machine.point_chart'))->tag('h2')->style(['text-align' => 'center']))
            ->xAxis($xAxis)
            ->data(admin_trans('machine.open_point_chart'), $openPointAxis)
            ->data(admin_trans('machine.wash_point_chart'), $washPointAxis);
    }
    public function getActivity()
    {
        $lang = Container::getInstance()->translator->getLocale();
        $list = Activity::query()->with(['activity_content' => function ($query) use ($lang) {
            $query->where('lang', $lang);
        }])->whereJsonContains('department_id', Admin::user()->department_id)
            ->get()->toArray();
        $data = [];
        /** @var Activity $activity */
        foreach ($list as $activity) {
            $data[] = [
                'value' => $activity['id'],
                'label' => isset($activity['activity_content'][0]['name']) ? $activity['activity_content'][0]['name'] : '',
            ];
        }

        return Response::success($data);
    }
}
