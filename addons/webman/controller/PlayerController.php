<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\Activity;
use addons\webman\model\ActivityContent;
use addons\webman\model\AdminUser;
use addons\webman\model\Channel;
use addons\webman\model\ChannelFinancialRecord;
use addons\webman\model\ChannelRechargeMethod;
use addons\webman\model\GameType;
use addons\webman\model\LevelList;
use addons\webman\model\Machine;
use addons\webman\model\MachineKeepingLog;
use addons\webman\model\MachineKickLog;
use addons\webman\model\NationalInvite;
use addons\webman\model\NationalProfitRecord;
use addons\webman\model\NationalPromoter;
use addons\webman\model\Notice;
use addons\webman\model\PhoneSmsLog;
use addons\webman\model\Player;
use addons\webman\model\PlayerActivityPhaseRecord;
use addons\webman\model\PlayerActivityRecord;
use addons\webman\model\PlayerBank;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\PlayerExtend;
use addons\webman\model\PlayerGameLog;
use addons\webman\model\PlayerGamePlatform;
use addons\webman\model\PlayerGameRecord;
use addons\webman\model\PlayerLotteryRecord;
use addons\webman\model\PlayerMoneyEditLog;
use addons\webman\model\PlayerPlatformCash;
use addons\webman\model\PlayerPresentRecord;
use addons\webman\model\PlayerPromoter;
use addons\webman\model\PlayerRechargeRecord;
use addons\webman\model\PlayerRegisterRecord;
use addons\webman\model\PlayerTag;
use addons\webman\model\PlayerWashRecord;
use addons\webman\model\PlayerWithdrawRecord;
use addons\webman\model\PlayGameRecord;
use addons\webman\model\PromoterProfitGameRecord;
use addons\webman\model\PromoterProfitRecord;
use addons\webman\model\SystemSetting;
use addons\webman\model\TicketRecord;
use addons\webman\model\VipLevel;
use addons\webman\service\WalletService;
use app\exception\GameException;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\common\Icon;
use ExAdmin\ui\component\detail\Detail;
use ExAdmin\ui\component\form\field\select\SelectOption;
use ExAdmin\ui\component\form\field\Switches;
use ExAdmin\ui\component\form\Form;
use ExAdmin\ui\component\grid\avatar\Avatar;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Editable;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\FilterColumn;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\statistic\Statistic;
use ExAdmin\ui\component\grid\tabs\Tabs;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\component\grid\ToolTip;
use ExAdmin\ui\component\layout\Divider;
use ExAdmin\ui\component\layout\layout\Layout;
use ExAdmin\ui\component\layout\Row;
use ExAdmin\ui\response\Msg;
use ExAdmin\ui\response\Response;
use ExAdmin\ui\support\Container;
use ExAdmin\ui\support\Request;
use Exception;
use Illuminate\Support\Str;
use support\Cache;
use support\Db;
use support\Log;
use Webman\Push\PushException;

/**
 * 玩家
 */
class PlayerController
{
    protected $model;

    protected $playerTag;
    protected $playerActivityPhaseRecord;
    protected $playerLotteryRecord;
    protected $playerDeliveryRecord;
    private $gameLog;
    private $playerBank;
    private $withdraw;
    private $recharge;
    private $playGameRecord;

    public function __construct()
    {
        $this->model = plugin()->webman->config('database.player_model');
        $this->playerTag = plugin()->webman->config('database.player_tag_model');
        $this->gameLog = plugin()->webman->config('database.player_game_log_model');
        $this->withdraw = plugin()->webman->config('database.player_withdraw_record_model');
        $this->recharge = plugin()->webman->config('database.player_recharge_record_model');
        $this->playerActivityPhaseRecord = plugin()->webman->config('database.player_activity_phase_record_model');
        $this->playerLotteryRecord = plugin()->webman->config('database.player_lottery_record_model');
        $this->playerBetStatistics = \addons\webman\model\PlayerBetStatistics::class;
        $this->playerDeliveryRecord = plugin()->webman->config('database.player_delivery_record_model');
        $this->playerBank = plugin()->webman->config('database.player_bank_model');
        $this->playGameRecord = plugin()->webman->config('database.play_game_record_model');
    }

    /**
     * 调用 gk_work 游戏平台代理 API
     * @param string $endpoint API 端点路径
     * @param Player $player 玩家对象
     * @param array $data 请求数据
     * @param string $lang 语言
     * @return array API 响应数据
     * @throws \Exception
     */
    private function callGameProxyApi(string $endpoint, Player $player, array $data = [], string $lang = 'zh-CN'): array
    {
        $workerHost = env('GAME_PLATFORM_PROXY_HOST', '10.140.0.10');
        $workerPort = env('GAME_PLATFORM_PROXY_PORT', '8788');
        $proxyUrl = "http://{$workerHost}:{$workerPort}{$endpoint}";

        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $proxyUrl);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'X-Player-Id: ' . $player->id,
            'Accept: application/json',
            'Content-Type: application/json',
            'Accept-Language: ' . $lang,
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($curlError) {
            throw new \Exception(admin_trans('player.game_server_connection_failed') . ': ' . $curlError);
        }

        if ($httpCode !== 200) {
            throw new \Exception(admin_trans('player.game_server_http_error') . ': HTTP ' . $httpCode);
        }

        $result = json_decode($response, true);
        if (empty($result)) {
            throw new \Exception(admin_trans('player.game_server_response_error'));
        }

        if (isset($result['code']) && $result['code'] != 200) {
            throw new GameException($result['msg'] ?? admin_trans('player.game_operation_failed'));
        }

        return $result['data'] ?? [];
    }

    /**
     * 玩家列表
     * @auth true
     * @param int $id
     * @return Grid
     */
    public function index(int $id = 0): Grid
    {
        $page = Request::input('ex_admin_page', 1);
        $size = Request::input('ex_admin_size', 20);
        $requestFilter = Request::input('ex_admin_filter', []);
        $quickSearch = Request::input('quickSearch', '');
        $exAdminSortBy = Request::input('ex_admin_sort_by', '');
        $exAdminSortField = Request::input('ex_admin_sort_field', '');

        $query = Player::query()->with(['the_last_player_login_record'])
            ->select([
                'player.*',
                'player.player_source',
                'player_extend.email',
                'player_extend.line',
                'player_extend.recharge_amount',
                'player_extend.withdraw_amount',
                'player_extend.remark',
                'player_extend.present_out_amount',
                'player_extend.present_in_amount',
                'player_extend.third_recharge_amount',
                'player_extend.third_withdraw_amount',
                'player_extend.pending_cashback_amount',
                'player_extend.total_cashback_amount',
                'player_extend.pending_children_cashback_amount',
                'player_extend.total_children_cashback_amount',
                'channel.name as channel_name',
                'recommend_promoter.uuid as recommend_promoter_uuid',
                'recommend_promoter.phone as recommend_promoter_phone',
                'recommend_promoter.name as recommend_promoter_name',
                'national_promoter.pending_amount',
                'national_promoter.settlement_amount',
                'player_register_record.ip',
                'player_register_record.country_name',
                'player_register_record.city_name',
                'national_level.name as level_name',
                'level_list.level as level',
                'national_promoter.level as level_sort',
                // VIP等级：优先显示玩家自己的等级，没有则显示渠道最低等级
                DB::raw('COALESCE(vip_level.name, channel_min_vip_level.name) as vip_level_name'),
                // VIP等级排序字段（用于排序）
                DB::raw('COALESCE(vip_level.sort, channel_min_vip_level.sort) as vip_level_sort'),
                // 打码量相关字段
                'player.total_bet_amount',
                'vip_retain_period.period_bet_amount as period_bet_amount',
                DB::raw('COALESCE(vip_level.upgrade_bet_amount, channel_min_vip_level.upgrade_bet_amount) as current_upgrade_bet_amount'),
                'next_vip_level.upgrade_bet_amount as next_upgrade_bet_amount',
                // 积分字段
                'player_points.available_points',
                'player_points.frozen_points',
                'player_points.total_points',
            ])
            ->when(!empty($id), function ($query) use ($id) {
                $query->where('player.recommend_id', $id);
            })
            ->leftjoin('channel', 'player.department_id', '=', 'channel.department_id')
            ->leftjoin('player as recommend_promoter', 'recommend_promoter.id', '=', 'player.recommend_id')
            ->leftjoin('player_extend', 'player.id', '=', 'player_extend.player_id')
            ->leftjoin('player_points', 'player.id', '=', 'player_points.player_id')
            ->leftjoin('national_promoter', 'player.id', '=', 'national_promoter.uid')
            ->leftjoin('level_list', 'national_promoter.level', '=', 'level_list.id')
            ->leftjoin('national_level', 'national_level.id', '=', 'level_list.level_id')
            ->leftjoin('player_register_record', 'player.id', '=', 'player_register_record.player_id')
            ->leftjoin('vip_level', 'player.vip_level_id', '=', 'vip_level.id')
            // LEFT JOIN 渠道最低VIP等级（通过子查询预计算，使用原始SQL避免绑定参数问题）
            ->leftJoin(
                DB::raw('(SELECT department_id, MIN(sort) as min_sort FROM vip_level WHERE status = ' . VipLevel::STATUS_ENABLED . ' GROUP BY department_id) as channel_min_vip'),
                'player.department_id', '=', 'channel_min_vip.department_id'
            )
            ->leftJoin('vip_level as channel_min_vip_level', function ($join) {
                $join->on('channel_min_vip.department_id', '=', 'channel_min_vip_level.department_id')
                    ->on('channel_min_vip.min_sort', '=', 'channel_min_vip_level.sort');
            })
            // LEFT JOIN 下一等级（通过子查询获取当前等级的下一个等级）
            ->leftJoin(
                DB::raw('(SELECT vl.department_id, vl.sort, vl.upgrade_bet_amount FROM vip_level vl WHERE vl.status = ' . VipLevel::STATUS_ENABLED . ') as next_vip_level'),
                function ($join) {
                    $join->on('player.department_id', '=', 'next_vip_level.department_id')
                        ->whereRaw('next_vip_level.sort = (SELECT MIN(vl2.sort) FROM vip_level vl2 WHERE vl2.department_id = player.department_id AND vl2.sort > COALESCE(vip_level.sort, channel_min_vip_level.sort) AND vl2.status = ' . VipLevel::STATUS_ENABLED . ')');
                }
            )
            // LEFT JOIN 保级周期（获取当前周期内打码量）
            ->leftJoin('player_vip_period as vip_retain_period', function ($join) {
                $join->on('player.id', '=', 'vip_retain_period.player_id')
                    ->on('player.vip_level_id', '=', 'vip_retain_period.vip_level_id')
                    ->where('vip_retain_period.period_type', '=', 'retain')
                    ->where('vip_retain_period.status', '=', 1);
            })
            ->when(!empty($requestFilter['ip']), function ($query) {
                return $query->leftJoin('player_login_record as r', 'player.id', '=', 'r.player_id')
                    ->Join(DB::raw('( SELECT player_id, max( id ) AS id FROM player_login_record GROUP BY player_id) AS t'),
                        function ($join) {
                            $join->on('r.id', '=', 't.id');
                        }
                    );
            })
            ->where('player.type', Player::TYPE_PLAYER);
        if (!empty($quickSearch)) {
            $query->where([
                ['player.name', 'like', '%' . $quickSearch . '%', 'or'],
                ['player.phone', 'like', '%' . $quickSearch . '%', 'or'],
                ['player.uuid', 'like', '%' . $quickSearch . '%', 'or'],
            ]);
        }
        if (!empty($requestFilter)) {
            if (isset($requestFilter['search_type'])) {
                if ($requestFilter['search_type'] == 2) {
                    $query->where('player.is_test', 1);
                } elseif ($requestFilter['search_type'] == 1) {
                    $query->where('player.is_coin', 1);
                } else {
                    $query->where('player.is_test', 0);
                }
            }
            if (!empty($requestFilter['created_at_start'])) {
                $query->where('player.created_at', '>=', $requestFilter['created_at_start']);
            }
            if (!empty($requestFilter['created_at_end'])) {
                $query->where('player.created_at', '<=', $requestFilter['created_at_end']);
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
            if (!empty($requestFilter['real_name'])) {
                $query->where('player.real_name', 'like', '%' . $requestFilter['real_name'] . '%');
            }
            if (!empty($requestFilter['recommend_name'])) {
                $query->where([
                        ['recommend_promoter.name', 'like', '%' . $requestFilter['recommend_name'] . '%', 'or'],
                        ['recommend_promoter.phone', 'like', '%' . $requestFilter['recommend_name'] . '%', 'or'],
                        ['recommend_promoter.uuid', 'like', '%' . $requestFilter['recommend_name'] . '%', 'or']
                    ]
                );
            }
            if (isset($requestFilter['search_is_promoter']) && in_array($requestFilter['search_is_promoter'], [0, 1])) {
                $query->where('player.is_promoter', $requestFilter['search_is_promoter']);
            }
            if (!empty($requestFilter['search_player_source'])) {
                if ($requestFilter['search_player_source'] == 'offline') {
                    // 线下玩家
                    $query->where('player.player_source', Player::PLAYER_SOURCE_OFFLINE);
                } elseif ($requestFilter['search_player_source'] == 'online') {
                    // 线上玩家
                    $query->where('player.player_source', Player::PLAYER_SOURCE_ONLINE);
                }
            }
            if (!empty($requestFilter['email'])) {
                $query->where('player_extend.email', 'like', '%' . $requestFilter['email'] . '%');
            }
            if (!empty($requestFilter['line'])) {
                $query->where('player_extend.line', 'like', '%' . $requestFilter['line'] . '%');
            }
            if (!empty($requestFilter['remark'])) {
                $query->where('player_extend.remark', 'like', '%' . $requestFilter['remark'] . '%');
            }
            if (!empty($requestFilter['department_id'])) {
                $query->where('player.department_id', $requestFilter['department_id']);
            }
            if (!empty($requestFilter['ip'])) {
                $query->where('r.ip', 'like', '%' . $requestFilter['ip'] . '%');
            }
        }
        // ✅ 优化：直接使用 count() 而不是 get()->count()，避免加载所有数据到内存
        $total = $query->count();
        // 处理特殊排序字段映射
        $sortFieldMapping = [
            'vip_level_name' => 'vip_level_sort',
        ];

        // 打码量排序：聚合 join 仅在按打码列排序时挂载，口径与页内批量统计一致
        $sortNeedsElectronicBet = ($exAdminSortField === 'electronic_bet_amount' && $exAdminSortBy !== '');
        $sortNeedsMachineBet = ($exAdminSortField === 'machine_bet_amount' && $exAdminSortBy !== '');
        $sortNeedsTotalBet = ($exAdminSortField === 'total_bet_amount' && $exAdminSortBy !== '');

        if ($sortNeedsElectronicBet || $sortNeedsTotalBet) {
            $eleSub = PlayGameRecord::query()
                ->selectRaw('player_id, COALESCE(SUM(bet), 0) as electronic_bet_amount')
                // 电子打码量：过滤结算状态为已取消的订单
                ->where('settlement_status', '!=', PlayGameRecord::SETTLEMENT_STATUS_CANCELLED)
                ->whereIn('player_id', Player::query()->select('id')->where('type', Player::TYPE_PLAYER))
                ->groupBy('player_id');
            $query->leftJoinSub($eleSub, 'electronic_bet_stats', function ($join) {
                $join->on('player.id', '=', 'electronic_bet_stats.player_id');
            });
            $sortFieldMapping['electronic_bet_amount'] = 'electronic_bet_stats.electronic_bet_amount';
        }
        if ($sortNeedsMachineBet || $sortNeedsTotalBet) {
            $machineSub = PlayerGameLog::query()
                ->selectRaw('player_id, COALESCE(SUM(chip_amount), 0) as machine_bet_amount')
                ->whereIn('player_id', Player::query()->select('id')->where('type', Player::TYPE_PLAYER))
                ->groupBy('player_id');
            $query->leftJoinSub($machineSub, 'machine_bet_stats', function ($join) {
                $join->on('player.id', '=', 'machine_bet_stats.player_id');
            });
            $sortFieldMapping['machine_bet_amount'] = 'machine_bet_stats.machine_bet_amount';
        }
        if ($sortNeedsTotalBet) {
            // 总打码 = 电子 + 机台（与列表展示口径一致）
            $sortFieldMapping['total_bet_amount'] = DB::raw('(COALESCE(electronic_bet_stats.electronic_bet_amount, 0) + COALESCE(machine_bet_stats.machine_bet_amount, 0))');
        }

        $actualSortField = $sortFieldMapping[$exAdminSortField] ?? $exAdminSortField;

        $list = (clone $query)->forPage($page, $size)
            ->when(!empty($exAdminSortField) && !empty($exAdminSortBy),
                function ($query) use ($actualSortField, $exAdminSortBy) {
                    $query->orderBy($actualSortField, $exAdminSortBy);
                }, function ($query) {
                    $query->orderBy('player.id', 'desc');
                })
            ->get()
            ->toArray();

        // ✅ 优化：使用 WalletService 批量从 Redis 缓存获取余额（显示实时余额）
        if (!empty($list)) {
            $playerIds = array_column($list, 'id');
            $balances = WalletService::getBatchBalance($playerIds, PlayerPlatformCash::PLATFORM_SELF);

            // 电子打码量（仅当前页；过滤结算状态为已取消的订单）
            $electronicBetByPlayer = PlayGameRecord::query()
                ->whereIn('player_id', $playerIds)
                ->where('settlement_status', '!=', PlayGameRecord::SETTLEMENT_STATUS_CANCELLED)
                ->groupBy('player_id')
                ->selectRaw('player_id, COALESCE(SUM(bet), 0) as total_bet')
                ->pluck('total_bet', 'player_id');

            // 机台打码量（仅当前页）
            $machineBetByPlayer = PlayerGameLog::query()
                ->whereIn('player_id', $playerIds)
                ->groupBy('player_id')
                ->selectRaw('player_id, COALESCE(SUM(chip_amount), 0) as total_chip')
                ->pluck('total_chip', 'player_id');

            // 体验券：已领取/已使用（仅当前页批量补齐）
            $experienceByPlayer = TicketRecord::experienceStatsByPlayer($playerIds);
            $experienceTotalLimit = (int)(config('voucher.experience.total_limit') ?? 5);

            // 将 Redis 缓存余额合并到列表数据中（覆盖数据库余额）
            foreach ($list as &$item) {
                // 🔧 修复精度问题：格式化为保留2位小数
                $item['money'] = number_format($balances[$item['id']] ?? 0.0, 2, '.', '');
                // 移除数据库余额字段（仅用于排序）
                unset($item['db_money']);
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
        return Grid::create($list, function (Grid $grid) use ($total, $list) {
            $grid->title(admin_trans('player.title'));
            $grid->autoHeight();
            $grid->bordered(true);
            $grid->column('id', admin_trans('player.fields.id'))->fixed(true)->sortable()->align('center');
            $grid->column('phone', admin_trans('player.fields.phone'))->display(function ($val, $data) {
                $image = !empty($data['avatar']) ? Avatar::create()->src(is_numeric($data['avatar']) ? config('def_avatar.' . $data['avatar']) : $data['avatar']) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($val)
                ]);
            })->fixed(true)->align('center');
            $grid->column('uuid', admin_trans('player.fields.uuid'))->fixed(true)->ellipsis(true)->align('center');
            $grid->column('name', admin_trans('player.fields.name'))
                ->editable(
                    (new Editable)
                        ->textarea('name')
                        ->showCount()
                        ->rows(5)
                        ->rule(['max:50' => admin_trans('player.fields.name')])
                )->fixed(true)->ellipsis(true)->align('center');
            $grid->column('recommend_promoter_uuid', admin_trans('player.fields.recommend_promoter_name'))
                ->display(function ($value, $data) {
                    if (empty($data['recommend_id'])) {
                        if ($data['created_at'] < Player::PARENT_ONLINE_TIME) {
                            return '-';
                        }

                        return Button::create(admin_trans('player.bind_promoter'))->type('dashed')->size('small')
                            ->modal([$this, 'bindPromoter'], ['id' => $data['id']])->width('20%');
                    } else {
                        return Html::create(Str::of($value)->limit(20, ' (...)'))
                            ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
                            ->modal([$this, 'playerInfo'], ['player_id' => $data['recommend_id']])
                            ->width('60%')->title(admin_trans('player.fields.phone') . ':' . $data['recommend_promoter_phone']);
                    }
                })->fixed(true)->align('center')->width(80)->ellipsis(true);
            $grid->column('type', admin_trans('player.fields.type'))->display(function ($val, $data) {
                if ($data['is_test'] == 1) {
                    $tags[] = Tag::create(admin_trans('player.fields.is_test'))->color('red');
                } else {
                    $tags[] = Tag::create(admin_trans('player.player'))->color('green');
                }
                if ($data['is_coin'] == 1) {
                    $tags[] = Tag::create(admin_trans('player.coin_merchant'))->color('#3b5999');
                }
                if ($data['is_promoter'] == 1) {
                    $tags[] = Tag::create(admin_trans('player.promoter'))->color('purple');
                }
                return Html::create()->content($tags)->style(['display' => 'inline-flex', 'text-align' => 'center']);
            })->ellipsis(true)->width(200)->align('center');
            $grid->column('player_source', admin_trans('player.fields.player_source'))->display(function ($val, $data) {
                // 使用新的 player_source 字段判断线上/线下
                if ($val == Player::PLAYER_SOURCE_OFFLINE) {
                    return Tag::create(admin_trans('player.fields.player_source_offline'))->color('orange');
                } else {
                    return Tag::create(admin_trans('player.fields.player_source_online'))->color('blue');
                }
            })->ellipsis(true)->align('center');
            $grid->column('real_name', admin_trans('player.fields.real_name'))->display(function ($value) {
                return Str::of($value)->limit(20, ' (...)');
            })->editable(
                (new Editable)
                    ->textarea('real_name')
                    ->showCount()
                    ->rows(5)
                    ->rule(['max:50' => admin_trans('player.fields.real_name')])
            )->width('150px')->align('center');

            $grid->column('level_sort',
                admin_trans('national_promoter.level_list.name'))->display(function ($value, $data) {
                if (!empty($data['level_name'])) {
                    return $data['level_name'] . $data['level'];
                }
                return '';
            })->sortable();

            $grid->column('channel_name', admin_trans('player.fields.department_id'))->width('150px')->align('center');

            // VIP等级列：优先显示玩家自己的等级，没有则显示渠道最低等级
            $grid->column('vip_level_name', admin_trans('player.fields.vip_level'))
                ->display(function ($value, $data) {
                    $levelName = $value;
                    if (empty($levelName) && !empty($data['vip_level_id'])) {
                        $levelName = '-';
                    }
                    if (empty($levelName)) {
                        return '-';
                    }

                    // 计算打码进度（使用当前周期内打码量，非累计总打码量）
                    $periodBetAmount = floatval($data['period_bet_amount'] ?? 0);
                    $currentUpgradeBet = floatval($data['current_upgrade_bet_amount'] ?? 0);
                    $nextUpgradeBet = floatval($data['next_upgrade_bet_amount'] ?? 0);

                    // 计算进度百分比
                    $progress = 0;
                    $progressText = '';
                    if ($currentUpgradeBet > 0) {
                        // 进度 = 周期内打码量 / 当前等级升级要求 * 100
                        $progress = min(100, max(0, ($periodBetAmount / $currentUpgradeBet) * 100));
                        $progressText = number_format($periodBetAmount, 0) . ' / ' . number_format($currentUpgradeBet, 0);
                    } elseif ($nextUpgradeBet > 0) {
                        $progressText = number_format($periodBetAmount, 0) . ' / ' . number_format($nextUpgradeBet, 0);
                    } else {
                        // 已是最高等级
                        $progress = 100;
                        $progressText = admin_trans('player.fields.vip_max_level');
                    }

                    // 构建显示内容
                    $content = [
                        Tag::create($levelName)->color('purple'),
                        Html::div()->content([
                            Html::create($progressText)->style(['font-size' => '12px', 'color' => '#666']),
                        ]),
                    ];

                    // 添加进度条（有升级要求时显示）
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
            $grid->column('pending_amount',
                admin_trans('national_promoter.fields.pending_amount'))->ellipsis(true)->sortable()->align('center');
            $grid->column('settlement_amount',
                admin_trans('national_promoter.fields.settlement_amount'))->ellipsis(true)->sortable()->align('center');
            $grid->column('money',
                admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))->display(function (
                $val,
                $data
            ) {
                return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])->modal([
                    $this,
                    'playerRecord'
                ], ['id' => $data['id']])->width('70%')->title($data['name'] . ' ' . $data['uuid']);
            })->ellipsis(true)->align('center');
            // 积分列
            $grid->column('available_points', admin_trans('player_points.fields.available_points'))->display(function ($val) {
                return Tag::create($val ?? 0)->color('green');
            })->align('center')->width(100)->sortable();
            $grid->column('frozen_points', admin_trans('player_points.fields.frozen_points'))->display(function ($val) {
                return Tag::create($val ?? 0)->color('orange');
            })->align('center')->width(100)->sortable();
            $grid->column('total_points', admin_trans('player_points.fields.total_points'))->display(function ($val) {
                return Tag::create($val ?? 0)->color('blue');
            })->align('center')->width(100)->sortable();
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
            $grid->column('recharge_amount',
                admin_trans('player_extend.fields.recharge_amount'))->ellipsis(true)->sortable()->align('center');
            $grid->column('withdraw_amount',
                admin_trans('player_extend.fields.withdraw_amount'))->ellipsis(true)->sortable()->align('center');
            // 打码量：电子（过滤已取消）/ 机台 / 总
            $grid->column('electronic_bet_amount', admin_trans('player.electronic_bet_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width(120)->align('center');
            $grid->column('machine_bet_amount', admin_trans('player.machine_bet_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width(120)->align('center');
            $grid->column('total_bet_amount', admin_trans('player.total_bet_amount'))->display(function ($value) {
                return number_format(floatval($value), 2);
            })->sortable()->width(120)->align('center');
            $grid->column('remark', admin_trans('player_extend.fields.remark'))->display(function ($value) {
                return ToolTip::create(Str::of($value)->limit(30, ' (...)'))->title($value);
            })->editable(
                (new Editable)
                    ->textarea('remark')
                    ->showCount()
                    ->rows(5)
                    ->rule(['max:255' => admin_trans('player.fields.remark')])
            )->width('150px')->align('center');
            $grid->column('created_at', admin_trans('player.fields.created_at'))->display(function ($val, $data) {
                return Html::create()->content([
                    Html::div()->content(date('Y-m-d H:i:s', strtotime($val))),
                    Html::div()->content(!empty($data['ip']) ? $data['ip'] : ''),
                    Html::div()->content(!empty($data['country_name']) ? $data['country_name'] : ''),
                ]);
            })->ellipsis(true)->align('center');
            $grid->column('the_last_player_login_record.created_at',
                admin_trans('player.fields.login_at'))->display(function ($val, $data) {
                return Html::create()->content([
                    Html::div()->content(!empty($data['the_last_player_login_record']['ip']) ? date('Y-m-d H:i:s',
                        strtotime($data['the_last_player_login_record']['created_at'])) : ''),
                    Html::div()->content(!empty($data['the_last_player_login_record']['ip']) ? $data['the_last_player_login_record']['ip'] : ''),
                    Html::div()->content(!empty($data['the_last_player_login_record']['country_name']) ? $data['the_last_player_login_record']['country_name'] : ''),
                ]);
            })->ellipsis(true)->align('center');
            $grid->column('player_tag', admin_trans('player.fields.player_tag'))
                ->display(function ($value) {
                    return $this->handleTagIds($value);
                })
                ->editable(
                    Editable::checkboxTag()
                        ->options($this->getPlayerTagOptionsFilter())
                )->ellipsis(true)->align('center');

            $grid->column('status_national', admin_trans('player.fields.status_national'))
                ->display(function ($value,$data)use($grid) {
                    if($data['is_promoter'] == 0){
                        return Switches::create(null, $value)
                            ->options([[1 => admin_trans('admin.open')], [0 => admin_trans('admin.close')]])
                            ->url($grid->attr('url'))
                            ->field('status_national')
                            ->params([
                                'ex_admin_action' => 'update',
                                'ids' => [$data[$grid->driver()->getPk()]],
                            ]);
                    }else{
                        return '';
                    }

                })->ellipsis(true)->align('center');

            $grid->column('switch_shop',
                admin_trans('player.fields.switch_shop'))->switch()->ellipsis(true)->align('center');
            $grid->column('status_game_platform',
                admin_trans('player.fields.status_game_platform'))->switch()->ellipsis(true)->align('center');
            $grid->column('status_machine',
                admin_trans('player.fields.status_machine'))->switch()->ellipsis(true)->align('center');
            $grid->column('status_reverse_water',
                admin_trans('player.fields.status_reverse_water'))->switch()->ellipsis(true)->align('center');
            $grid->column('status', admin_trans('player.fields.status'))->switch()->ellipsis(true)->align('center');
            $grid->column('status_transfer',
                admin_trans('player.fields.status_transfer'))->switch()->ellipsis(true)->align('center');
            $grid->column('status_offline_open',
                admin_trans('player.fields.status_offline_open'))->switch()->ellipsis(true)->align('center');
            $grid->column('status_baccarat',
                admin_trans('player.fields.status_baccarat'))->switch()->ellipsis(true)->align('center');
            $grid->column('email', admin_trans('player_extend.fields.email'))->align('center')->ellipsis(true);
            $grid->column('line', admin_trans('player_extend.fields.line'))->align('center')->ellipsis(true);
            $grid->column('present_out_amount',
                admin_trans('player_extend.fields.present_out_amount'))->ellipsis(true)->sortable()->align('center');
            $grid->column('present_in_amount',
                admin_trans('player_extend.fields.present_in_amount'))->ellipsis(true)->sortable()->align('center');
            $grid->column('third_recharge_amount',
                admin_trans('player_extend.fields.third_recharge_amount'))->ellipsis(true)->sortable()->align('center');
            $grid->column('third_withdraw_amount',
                admin_trans('player_extend.fields.third_withdraw_amount'))->ellipsis(true)->sortable()->align('center');
            $grid->column('pending_cashback_amount',
                admin_trans('player_extend.fields.pending_cashback_amount'))->display(function ($val) {
                return $val > 0 ? Html::create()->content([number_format((float)$val, 4)])->style(['color' => '#fa8c16']) : '0.0000';
            })->sortable()->align('center');
            $grid->column('total_cashback_amount',
                admin_trans('player_extend.fields.total_cashback_amount'))->display(function ($val) {
                return $val > 0 ? Html::create()->content([number_format((float)$val, 4)])->style(['color' => 'green']) : '0.0000';
            })->sortable()->align('center');
            $grid->column('pending_children_cashback_amount', admin_trans('player_extend.fields.pending_children_cashback_amount'))
                ->display(function ($value) {
                    return $value > 0 ? Html::create()->content([number_format((float)$value, 5)])->style(['color' => '#fa8c16']) : '0.0000';
                })->sortable()->align('center');
            $grid->column('total_children_cashback_amount', admin_trans('player_extend.fields.total_children_cashback_amount'))
                ->display(function ($value) {
                    return $value > 0 ? Html::create()->content([number_format((float)$value, 5)])->style(['color' => 'green']) : '0.0000';
                })->sortable()->align('center');

            $grid->filter(function (Filter $filter) {
                $filter->like()->text('phone')->placeholder(admin_trans('player.fields.phone'));
                $filter->like()->text('uuid')->placeholder(admin_trans('player.fields.uuid'));
                $filter->like()->text('name')->placeholder(admin_trans('player.fields.name'));
                $filter->like()->text('recommend_name')->placeholder(admin_trans('player.fields.recommend_promoter_name'));
                $filter->like()->text('ip')->placeholder(admin_trans('player.login_ip'));
                $filter->like()->text('email')->placeholder(admin_trans('player_extend.fields.email'));
                $filter->like()->text('line')->placeholder(admin_trans('player_extend.fields.line'));
                $filter->like()->text('real_name')->placeholder(admin_trans('player.fields.real_name'));
                $filter->like()->text('remark')->placeholder(admin_trans('player_extend.fields.remark'));
                $filter->eq()->select('department_id')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.department_id'))
                    ->remoteOptions(admin_url(['addons-webman-controller-ChannelController', 'getDepartmentOptions']));
                $filter->select('search_type')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.type'))
                    ->options([
                        0 => admin_trans('player.player'),
                        1 => admin_trans('player.coin_merchant'),
                        2 => admin_trans('player.fields.is_test'),
                    ]);
                $filter->select('search_is_promoter')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.is_promoter'))
                    ->options([
                        0 => admin_trans('player.not_promoter'),
                        1 => admin_trans('player.promoter'),
                    ]);
                $filter->select('search_player_source')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.player_source'))
                    ->options([
                        'online' => admin_trans('player.fields.player_source_online'),
                        'offline' => admin_trans('player.fields.player_source_offline'),
                    ]);
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });
            $grid->hideDelete();
            $grid->expandFilter(false);
            $grid->tools([
                    $grid->addButton()->modal($this->form()),
                    Button::create(admin_trans('player.clear_test'))->style(['margin-left' => '8px'])->confirm(admin_trans('player.clear_test_msg'),
                        [$this, 'clearTest'])
                ]
            );
            $grid->actions(function (Actions $actions, $data) {
                $actions->edit()->modal($this->form())->width('60%');
                $dropdown = $actions->dropdown();
                $dropdown->prepend(admin_trans('admin.reset_password'), 'fas fa-key')
                    ->modal($this->resetPassword($data['id']));
                $dropdown->append(admin_trans('player.wallet.player_wallet'), 'MoneyCollectFilled')
                    ->modal($this->playerWallet([
                        'id' => $data['id'],
                        'money' => $data['money'] ?? 0,
                    ]))->width('600px');
                $dropdown->append(admin_trans('player.wallet.artificial_recharge'), 'TransactionOutlined')
                    ->modal($this->artificialRecharge([
                        'id' => $data['id'],
                        'money' => $data['machine_wallet']['money'] ?? 0,
                    ]))->width('600px')->title(Html::create(admin_trans('player.wallet.artificial_recharge'))->content(
                        ToolTip::create(Icon::create('QuestionCircleOutlined')->style([
                            'marginLeft' => '5px',
                            'cursor' => 'pointer'
                        ]))->title(admin_trans('player.wallet.artificial_recharge_tip'))
                    ));
                $dropdown->append(admin_trans('player.wallet.artificial_withdrawal'), 'PayCircleOutlined')
                    ->modal($this->artificialWithdrawal([
                        'id' => $data['id'],
                        'money' => $data['machine_wallet']['money'] ?? 0,
                    ]))->width('600px')->title(Html::create(admin_trans('player.wallet.artificial_withdrawal'))->content(
                        ToolTip::create(Icon::create('QuestionCircleOutlined')->style([
                            'marginLeft' => '5px',
                            'cursor' => 'pointer'
                        ]))->title(admin_trans('player.wallet.artificial_withdrawal_tip'))
                    ));
                $dropdown->append('打码统计', 'LineChartOutlined')
                    ->modal($this->betStatistics($data['id']))
                    ->width('1200px')
                    ->title('打码统计 - ' . $data['name']);
                $dropdown->append(admin_trans('player.player_bank'), 'BankFilled')
                    ->modal($this->playerBank($data['id']))
                    ->width('70%')
                    ->title(Html::create(admin_trans('player.player_bank'))
                        ->content(
                            ToolTip::create(Icon::create('BankFilled')->style([
                                'marginLeft' => '5px',
                                'cursor' => 'pointer'
                            ]))->title(admin_trans('player.player_bank'))
                        ));
                $dropdown->append(admin_trans('player.platform_accounts'), 'AppstoreFilled')
                    ->modal($this->platformAccountList($data['id']))
                    ->width('90%')
                    ->title($data['name'] . ' (' . $data['uuid'] . ') - ' . admin_trans('player.platform_accounts'));
                // 积分管理
                $dropdown->divider();
                $dropdown->append(admin_trans('player_points.action.view_records'), 'TransactionOutlined')
                    ->modal([PlayerPointsController::class, 'index'], ['player_id' => $data['id']])
                    ->width('90%')
                    ->title($data['name'] . ' (' . ($data['uuid'] ?? '') . ') - ' . admin_trans('player_points.records_title'));
                $dropdown->append(admin_trans('player_points.action.add_points'), 'PlusCircleOutlined')
                    ->modal([PlayerPointsController::class, 'addPoints'], ['player_id' => $data['id']])
                    ->width('600px')
                    ->title(admin_trans('player_points.form.add_points_title') . ' - ' . $data['name']);
                $dropdown->append(admin_trans('player_points.action.deduct_points'), 'MinusCircleOutlined')
                    ->modal([PlayerPointsController::class, 'deductPoints'], ['player_id' => $data['id']])
                    ->width('600px')
                    ->title(admin_trans('player_points.form.deduct_points_title') . ' - ' . $data['name']);
                $dropdown->append(admin_trans('player_points.action.freeze_points'), 'LockOutlined')
                    ->modal([PlayerPointsController::class, 'freezePoints'], ['player_id' => $data['id']])
                    ->width('600px')
                    ->title(admin_trans('player_points.form.freeze_points_title') . ' - ' . $data['name']);
                $dropdown->append(admin_trans('player_points.action.unfreeze_points'), 'UnlockOutlined')
                    ->modal([PlayerPointsController::class, 'unfreezePoints'], ['player_id' => $data['id']])
                    ->width('600px')
                    ->title(admin_trans('player_points.form.unfreeze_points_title') . ' - ' . $data['name']);
            });
            $grid->updateing(function ($ids, $data) {
                if (isset($ids[0]) && isset($data['player_extend'])) {
                    if (PlayerExtend::updateOrCreate(
                        ['player_id' => $ids[0]],
                        $data['player_extend']
                    )) {
                        return message_success(admin_trans('player.remark_edit_success'));
                    }
                }
                if (isset($ids[0]) && isset($data['remark'])) {
                    if (PlayerExtend::query()->where('player_id', $ids[0])->update(
                        ['remark' => $data['remark']]
                    )) {
                        return message_success(admin_trans('form.save_success'));
                    }
                }
                if (isset($ids[0]) && (isset($data['name']) || isset($data['real_name']) || isset($data['switch_shop']) || isset($data['status_game_platform']) || isset($data['status_baccarat']) || isset($data['status_offline_open']) || isset($data['status']) || isset($data['status_transfer']) || isset($data['status_national']) || isset($data['status_reverse_water']) || isset($data['status_machine']))) {
                    if (Player::query()->where('id', $ids[0])->update(
                        $data
                    )) {
                        return message_success(admin_trans('form.save_success'));
                    }
                }
                if (isset($ids[0]) && isset($data['player_tag'])) {
                    $playerTag = implode(',', $data['player_tag']);
                    if (Player::query()->where('id', $ids[0])->update(
                        ['player_tag' => $playerTag]
                    )) {
                        return message_success(admin_trans('form.save_success'));
                    }
                }
            });
            $grid->attr('is_mongo', true);
            $grid->attr('is_mongo_total', $total);
            $grid->attr('mongo_model', $list);
        });
    }

    /**
     * 处理标签
     * @param array $value
     * @return Html
     */
    public function handleTagIds(array $value): Html
    {
        $options = $this->getPlayerTagOptions($value);
        $html = Html::create();
        foreach ($options as $option) {
            $html->content(
                Tag::create($option)
                    ->color('success')
            );
        }
        return $html;
    }

    /**
     * 获取玩家标签选项(筛选id)
     * @param array $ids
     * @return array
     */
    public function getPlayerTagOptions(array $ids = []): array
    {
        $idsStr = json_encode($ids);
        $cacheKey = md5("player_tag_options_ids_$idsStr");
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        } else {
            if (!empty($ids)) {
                $data = (new PlayerTag())->whereIn('id', $ids)->select(['name', 'id'])->get()->toArray();
                $data = $data ? array_column($data, 'name', 'id') : [];
                Cache::set($cacheKey, $data, 24 * 60 * 60);

                return $data;
            }
            return [];
        }
    }

    /**
     * 获取玩家标签(筛选id)
     * @return array
     */
    public function getPlayerTagOptionsFilter(): array
    {
        $cacheKey = "doc_player_tag_options_filter";
        if (Cache::has($cacheKey)) {
            return Cache::get($cacheKey);
        } else {
            $data = (new PlayerTag())->select(['name', 'id'])->get()->toArray();
            $data = $data ? array_column($data, 'name', 'id') : [];
            Cache::set($cacheKey, $data, 24 * 60 * 60);

            return $data;
        }
    }

    /**
     * 玩家信息
     * @auth true
     * @return Form
     */
    public function form(): Form
    {
        $options = [];
        foreach (config('def_avatar') as $key => $item) {
            $options[$key] = Avatar::create()->style(['padding' => '1px'])->src($item)->shape('square');
        }
        return Form::create(new $this->model(), function (Form $form) use ($options) {
            $form->layout('vertical');
            if ($form->isEdit()) {
                $form->title(admin_trans('player.edit_player'));
                $form->labelWidth(120);
                $form->text('phone', admin_trans('player.fields.phone'))->maxlength(50)->disabled();
                $form->radio('def_avatar', admin_trans('player.def_avatar'))
                    ->default(1)
                    ->options($options);
                $form->text('name', admin_trans('player.fields.name'))->maxlength(50)->required();
                $form->text('real_name', admin_trans('player.fields.real_name'))->maxlength(50)->required();
                $form->text('player_extend.id_number', admin_trans('player_extend.fields.id_number'))->maxlength(50);
                $form->image('player_extend.id_card_front', admin_trans('player_extend.fields.id_card_front'))->ext('jpg,png,jpeg')->fileSize('5m');
                $form->image('player_extend.id_card_back', admin_trans('player_extend.fields.id_card_back'))->ext('jpg,png,jpeg')->fileSize('5m');
                $form->image('player_extend.personal_photo', admin_trans('player_extend.fields.personal_photo'))->ext('jpg,png,jpeg')->fileSize('5m');
                $form->text('player_extend.address', admin_trans('player_extend.fields.address'))->maxlength(255)->required();

                // 检查当年是否已发放生日礼金，已发放则禁止修改生日
                $playerId = $form->getKey();
                $hasBirthdayBonusThisYear = PlayerDeliveryRecord::query()
                    ->where('player_id', $playerId)
                    ->where('type', PlayerDeliveryRecord::TYPE_BIRTHDAY_BONUS)
                    ->whereYear('created_at', date('Y'))
                    ->exists();

                $birthdayField = $form->date('player_extend.birthday', admin_trans('player_extend.fields.birthday'))->required();
                if ($hasBirthdayBonusThisYear) {
                    $birthdayField->disabled()->help(admin_trans('player.help.birthday_disabled'));
                }

                $form->text('player_extend.line', admin_trans('player_extend.fields.line'))->maxlength(50)->required();
                $form->textarea('player_extend.remark', admin_trans('player_extend.fields.remark'))->maxlength(255)->required();
                $form->switch('is_test', admin_trans('player.fields.is_test'));
                $form->select('machine_play_num', admin_trans('player.fields.machine_play_num'))->options([
                    1 => 1, 2 => 2, 3 => 3, 4 => 4, 5 => 5
                ]);

                $form->saved(function () {
                    return message_success(admin_trans('player.save_player_info_success'));
                });
                $form->saving(function (Form $form) {
                    $orgData = $form->driver()->get();
                    /** @var Player $player */
                    $player = Player::find($orgData['id']);
                    if (empty($player)) {
                        return message_error(admin_trans('player.not_fount'));
                    }
                    DB::beginTransaction();
                    try {
                        $player->name = $form->input('name');
                        $player->real_name = $form->input('real_name');
                        $player->is_test = $form->input('is_test');
                        $player->machine_play_num = $form->input('machine_play_num');
                        $player->avatar = $form->input('def_avatar') ?? config('def_avatar.1');
                        $player->save();

                        PlayerExtend::query()->updateOrCreate(['player_id' => $orgData['id']], [
                            'id_number' => $form->input('player_extend.id_number'),
                            'id_card_front' => $form->input('player_extend.id_card_front'),
                            'id_card_back' => $form->input('player_extend.id_card_back'),
                            'personal_photo' => $form->input('player_extend.personal_photo'),
                            'address' => $form->input('player_extend.address'),
                            'birthday' => $form->input('player_extend.birthday'),
                            'email' => $form->input('player_extend.email'),
                            'line' => $form->input('player_extend.line'),
                            'remark' => $form->input('player_extend.remark'),
                        ]);
                        DB::commit();
                    } catch (\Exception $e) {
                        DB::rollBack();
                        return message_error($e->getMessage());
                    }
                    return message_success(admin_trans('player.save_player_info_success'));
                });
            } else {
                $form->title(admin_trans('player.add_player'));
                $form->labelWidth(120);
                $form->text('phone', admin_trans('player.fields.phone'))->maxlength(50)->required();
                $form->radio('def_avatar', admin_trans('player.def_avatar'))
                    ->default(1)
                    ->options($options);
                $form->text('name', admin_trans('player.fields.name'))->maxlength(50)->required();
                $form->text('real_name', admin_trans('player.fields.real_name'))->maxlength(50)->required();
                $form->select('country_code', admin_trans('player.fields.country_code'))->options([
                    PhoneSmsLog::COUNTRY_CODE_CH => PhoneSmsLog::COUNTRY_CODE_CH,
                    PhoneSmsLog::COUNTRY_CODE_TW => PhoneSmsLog::COUNTRY_CODE_TW,
                    PhoneSmsLog::COUNTRY_CODE_JP => PhoneSmsLog::COUNTRY_CODE_JP
                ])->required();

                // 渠道选择
                $form->select('department_id', admin_trans('player.fields.department_id'))
                    ->remoteOptions(admin_url([
                        'addons-webman-controller-ChannelController',
                        'getDepartmentOptions'
                    ]))
                    ->required()
                    ->load(
                        $form->select('agent_admin_id', admin_trans('player.fields.agent_admin_id'))
                            ->required()
                            ->placeholder(admin_trans('player.fields.agent_admin_id'))
                            ->load(
                                $form->select('store_admin_id', admin_trans('player.fields.store_admin_id'))
                                    ->required()
                                    ->placeholder(admin_trans('player.fields.store_admin_id'))
                                    ->load(
                                        $form->select('recommend_id', admin_trans('player.fields.recommend_promoter_name'))
                                            ->showSearch()
                                            ->optionFilterProp('search_text')
                                            ->placeholder(admin_trans('player.fields.recommend_promoter_name')),
                                        admin_url([$this, 'getParentOptions'])
                                    )
                                    ->event('change', ['recommend_id' => null], 'variable'),
                                admin_url([$this, 'getStoreOptions'])
                            )
                            ->event('change', ['store_admin_id' => null], 'variable'),
                        admin_url([$this, 'getAgentOptions'])
                    )
                    ->event('change', ['agent_admin_id' => null, 'store_admin_id' => null, 'recommend_id' => null,], 'variable');
                $form->text('player_extend.id_number', admin_trans('player_extend.fields.id_number'))->maxlength(50)->required();
                $form->image('player_extend.id_card_front', admin_trans('player_extend.fields.id_card_front'))->ext('jpg,png,jpeg')->fileSize('5m')->required();
                $form->image('player_extend.id_card_back', admin_trans('player_extend.fields.id_card_back'))->ext('jpg,png,jpeg')->fileSize('5m')->required();
                $form->image('player_extend.personal_photo', admin_trans('player_extend.fields.personal_photo'))->ext('jpg,png,jpeg')->fileSize('5m')->required();
                $form->text('player_extend.address', admin_trans('player_extend.fields.address'))->maxlength(255)->required();
                $form->date('player_extend.birthday', admin_trans('player_extend.fields.birthday'))->required();
                $form->text('player_extend.line', admin_trans('player_extend.fields.line'))->maxlength(50)->required();
                $form->textarea('player_extend.remark', admin_trans('player_extend.fields.remark'))->maxlength(255)->required();
                $form->switch('is_test', admin_trans('player.fields.is_test'));
                $form->password('password', admin_trans('player.new_password'))
                    ->rule([
                        'confirmed' => admin_trans('player.password_confim_validate'),
                        'min:6' => admin_trans('player.password_min_number')
                    ])
                    ->value('')
                    ->required();
                $form->password('password_confirmation', admin_trans('player.confim_password'))
                    ->required();

                $form->saved(function () {
                    return message_success(admin_trans('player.save_player_info_success'));
                });
                $form->saving(function (Form $form) {
                    if (!LevelList::query()->where('department_id', $form->input('department_id'))->orderBy('must_chip_amount')->exists()) {
                        return message_error(admin_trans('player.national_level_not_configure'));
                    }
                    $phone = $form->input('phone');
                    $player = Player::query()->where('phone', $phone)->first();
                    if (!empty($player)) {
                        return message_error(admin_trans('player.phone_has_register'));
                    }
                    /** @var Channel $channel */
                    $channel = Channel::where('department_id', $form->input('department_id'))->first();
                    if (empty($channel)) {
                        return jsonFailResponse(trans('channel_not_found', [], 'message'));
                    }

                    $parent = null;

                    if (! empty($form->input('recommend_id'))) {
                        $parent = Player::query()
                            ->where('id', $form->input('recommend_id'))
                            ->where('department_id', $channel->department_id)
                            ->when((int) $form->input('is_test') == 1, function ($query) {
                                $query->where('is_test', 1);
                            })
                            ->first();

                        $parent = Player::query()
                            ->where('id', $form->input('recommend_id'))
                            ->where('department_id', $channel->department_id)
                            ->first();

                        if (empty($parent)) {
                            return message_error(admin_trans('player.promoter_not_found'));
                        }

                        if ($parent->status == 0) {
                            return message_error(admin_trans('player.promoter_has_disable'));
                        }
                    }

                    DB::beginTransaction();
                    try {
                        $player = new Player();
                        $player->phone = $phone;
                        $player->name = $form->input('name');
                        $player->real_name = $form->input('real_name');
                        $player->avatar = $form->input('def_avatar') ?? config('def_avatar.1');
                        $player->country_code = $form->input('country_code');
                        $player->player_source = Player::PLAYER_SOURCE_ONLINE;
                        $player->type = Player::TYPE_PLAYER;
                        $player->currency = $channel->currency;
                        $player->is_test = $form->input('is_test') ?? 0;
                        $player->department_id = $channel->department_id;
                        $player->agent_admin_id = $form->input('agent_admin_id');
                        $player->store_admin_id = $form->input('store_admin_id');
                        $player->password = $form->input('password');
                        $player->uuid = generate15DigitUniqueId();
                        $player->recommend_code = createCode();
                        $player->recommend_id = $parent->id ?? 0;
                        $player->recommended_code = $parent->recommend_code ?? '';
                        $player->save();

                        //创建玩家全民代理身份
                        $national_promoter = new NationalPromoter;
                        $national_promoter->uid = $player->id;
                        $level_min = LevelList::where('department_id', $player->department_id)->orderBy('must_chip_amount')->first();
                        $national_promoter->level = $level_min->id;
                        $national_promoter->save();

                        // 创建玩家扩展信息（一次性传入扩展数据，避免二次更新）
                        addPlayerExtend($player, [
                            'id_number' => $form->input('player_extend.id_number'),
                            'id_card_front' => $form->input('player_extend.id_card_front'),
                            'id_card_back' => $form->input('player_extend.id_card_back'),
                            'personal_photo' => $form->input('player_extend.personal_photo'),
                            'address' => $form->input('player_extend.address'),
                            'birthday' => $form->input('player_extend.birthday'),
                            'email' => $form->input('player_extend.email'),
                            'line' => $form->input('player_extend.line'),
                            'remark' => $form->input('player_extend.remark'),
                        ]);

                        addRegisterRecord($player->id, PlayerRegisterRecord::TYPE_ADMIN, $player->department_id);

                        DB::commit();
                    } catch (\Exception $e) {
                        DB::rollBack();
                        return message_error($e->getMessage());
                    }
                    return message_success(admin_trans('player.save_player_info_success'));
                });
            }
        });
    }

    /**
     * 重置密码
     * @auth true
     * @param $id
     * @return Form
     */
    public function resetPassword($id): Form
    {
        return Form::create(new $this->model, function (Form $form) {
            $form->password('password', admin_trans('player.new_password'))
                ->rule([
                    'confirmed' => admin_trans('player.password_confim_validate'),
                    'min:6' => admin_trans('player.password_min_number')
                ])
                ->value('')
                ->required();
            $form->password('password_confirmation', admin_trans('player.confim_password'))
                ->required();
        });
    }

    /**
     * 玩家钱包
     * @auth true
     * @param $data
     * @return Form
     */
    public function playerWallet($data): Form
    {
        return Form::create(new $this->model, function (Form $form) use ($data) {
            $form->hidden('id')->default($data['id']);
            $form->row(function (Form $form) {
                $type = $form->getBindField('type');
                $form->radio('type', admin_trans('player.wallet.type'))
                    ->button()
                    ->disabled($form->isEdit())
                    ->default(PlayerMoneyEditLog::TYPE_INCREASE)
                    ->options([
                        admin_trans('player.wallet.deduct'),
                        admin_trans('player.wallet.increase'),
                    ])->required()->span(7);
                $form->hidden('type')->bindAttr('value', $type)
                    ->when(PlayerMoneyEditLog::TYPE_DEDUCT, function (Form $form) {
                        $form->select('deduct_action', admin_trans('player.wallet.action'))
                            ->remoteOptions(admin_url([$this, 'getTranOptions'],
                                ['type' => PlayerMoneyEditLog::TYPE_DEDUCT]))
                            ->required()->span(16)->style(['margin-left' => '22px'])
                            ->when(PlayerMoneyEditLog::ACTIVITY, function (Form $form) {
                                $form->select('activity', admin_trans('player.wallet.action'))
                                    ->remoteOptions(admin_url([$this, 'getActivity'],
                                        ['type' => PlayerMoneyEditLog::TYPE_INCREASE]))
                                    ->required()->span(16);
                            });
                    })->when(PlayerMoneyEditLog::TYPE_INCREASE, function (Form $form) {
                        $form->select('increase_action', admin_trans('player.wallet.action'))
                            ->remoteOptions(admin_url([$this, 'getTranOptions'],
                                ['type' => PlayerMoneyEditLog::TYPE_INCREASE]))
                            ->required()->span(16)->style(['margin-left' => '22px'])
                            ->when(PlayerMoneyEditLog::ACTIVITY, function (Form $form) {
                                $form->select('activity', admin_trans('player.wallet.action'))
                                    ->remoteOptions(admin_url([$this, 'getActivity'],
                                        ['type' => PlayerMoneyEditLog::TYPE_INCREASE]))
                                    ->required()->span(16);
                            });
                    });
            });
            $form->number('money',
                admin_trans('player.wallet.money'))->min(0)->max(100000000)->precision(2)->style(['width' => '100%'])->addonBefore(admin_trans('player.wallet.machine_wallet') . ' ' . $data['money'] ?? 0)->required();
            $form->textarea('remark', admin_trans('player.wallet.textarea'))->maxlength(255)->bindAttr('rows',
                4)->required();
            $form->actions()->hideResetButton();
            $form->saving(function (Form $form) use ($data) {
                $deliveryType = $form->input('type') == PlayerMoneyEditLog::TYPE_INCREASE ? PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD : PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT;
                return $this->store([
                    'id' => $form->input('id'),
                    'type' => $form->input('type'),
                    'deduct_action' => $form->input('deduct_action'),
                    'increase_action' => $form->input('increase_action'),
                    'money' => $form->input('money'),
                    'remark' => $form->input('remark'),
                    'activity' => $form->input('activity'),
                    'delivery_type' => $deliveryType,
                    'source' => 'wallet_modify'
                ]);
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
    public function increase($data): Form
    {
        return Form::create(new $this->model, function (Form $form) use ($data) {
            $form->hidden('id')->default($data['id']);
            $form->row(function (Form $form) {
                $type = $form->getBindField('type');
                $form->radio('type', admin_trans('player.wallet.type'))
                    ->button()
                    ->disabled($form->isEdit())
                    ->default(PlayerMoneyEditLog::TYPE_INCREASE)
                    ->options([
                        admin_trans('player.wallet.deduct'),
                        admin_trans('player.wallet.increase'),
                    ])->required()->span(7);
            });
            $form->number('money',
                admin_trans('player.wallet.money'))->min(0)->max(100000000)->precision(2)->style(['width' => '100%'])->addonBefore(admin_trans('player.wallet.machine_wallet') . ' ' . $data['money'] ?? 0)->required();
            $form->actions()->hideResetButton();
            $form->saving(function (Form $form) use ($data) {
                $type = $form->input('type');

                $deliveryType = $type == 1 ? PlayerDeliveryRecord::COIN_ADD : PlayerDeliveryRecord::COIN_DEDUCT;
                return $this->store([
                    'id' => $form->input('id'),
                    'type' => $form->input('type'),
                    'deduct_action' => PlayerMoneyEditLog::COIN_DEDUCT,
                    'increase_action' => PlayerMoneyEditLog::COIN_INCREASE,
                    'money' => $form->input('money'),
                    'remark' => $form->input('remark'),
                    'activity' => $form->input('activity'),
                    'delivery_type' => $deliveryType,
                    'source' => 'coin_modify'
                ]);
            });
            $form->layout('vertical');
        });
    }

    /**
     * 钱包操作
     * @param $data
     * @return Msg
     */
    public function store($data): Msg
    {
        try {
            DB::beginTransaction();
            playerManualSystem($data);
            DB::commit();
        } catch (\Exception $e) {
            echo $e->getMessage();
            DB::rollBack();
            return message_error(admin_trans('player.wallet.wallet_operation_failed'));
        }

        return message_success(admin_trans('player.wallet.wallet_operation_success'));
    }

    /**
     * 人工充值
     * @auth true
     * @param $data
     * @return Form
     */
    public function artificialRecharge($data): Form
    {
        return Form::create(new $this->model, function (Form $form) use ($data) {
            $form->number('point', admin_trans('player_recharge_record.fields.point'))
                ->min(0)
                ->max(100000000)
                ->precision(2)
                ->style(['width' => '100%'])
                ->addonBefore(admin_trans('player.wallet.machine_wallet') . ' ' . $data['money'] ?? 0)
                ->required();
            $form->number('money', admin_trans('player_recharge_record.fields.money'))
                ->min(0)
                ->max(100000000)
                ->precision(2)
                ->style(['width' => '100%']);
            $form->text('currency', admin_trans('player_recharge_record.fields.currency'))->maxlength(10);
            $form->textarea('remark',
                admin_trans('player_recharge_record.fields.remark'))->maxlength(255)->bindAttr('rows', 4);
            $form->layout('vertical');
            $form->hidden('id')->value($data['id']);
            $form->saving(function (Form $form) {
                /** @var Player $player */
                $player = Player::where('id', $form->input('id'))->whereNull('deleted_at')->first();
                if (empty($player)) {
                    return message_error(admin_trans('player.not_fount'));
                }
                if ($player->status == 0) {
                    return message_error(admin_trans('player.disable'));
                }
                DB::beginTransaction();
                try {
                    // ✅ 步骤 1: 获取 Redis 分布式锁（防止并发）
                    $lockKey = "player:balance:lock:{$player->id}";
                    $lock = \support\Redis::set($lockKey, 1, ['NX', 'EX' => 10]);
                    if (!$lock) {
                        return message_error('操作繁忙，请稍后重试');
                    }

                    try {
                        // ✅ 步骤 2: 从 Redis 读取当前余额（唯一可信源）
                        $beforeGameAmount = WalletService::getBalance($player->id);

                        // 生成订单
                        $playerRechargeRecord = new  PlayerRechargeRecord();
                        $playerRechargeRecord->player_id = $player->id;
                        $playerRechargeRecord->talk_user_id = $player->talk_user_id;
                        $playerRechargeRecord->department_id = $player->department_id;
                        $playerRechargeRecord->tradeno = createOrderNo();
                        $playerRechargeRecord->player_name = $player->name ?? '';
                        $playerRechargeRecord->player_phone = $player->phone ?? '';
                        $playerRechargeRecord->money = $form->input('money') ?? 0;
                        $playerRechargeRecord->inmoney = $form->input('money') ?? 0;
                        $playerRechargeRecord->currency = $form->input('currency') ?? '';
                        $playerRechargeRecord->type = PlayerRechargeRecord::TYPE_ARTIFICIAL;
                        $playerRechargeRecord->point = $form->input('point');
                        $playerRechargeRecord->status = PlayerRechargeRecord::STATUS_RECHARGED_SUCCESS;
                        $playerRechargeRecord->remark = $form->input('remark');
                        $playerRechargeRecord->finish_time = date('Y-m-d H:i:s');
                        $playerRechargeRecord->user_id = Admin::id() ?? 0;
                        $playerRechargeRecord->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : '';
                        $playerRechargeRecord->save();

                        $rechargeAmount = $playerRechargeRecord->point;

                        // ✅ 步骤 3: 使用 WalletService 原子性增加余额（自动同步数据库）
                        $newBalance = WalletService::atomicIncrement($player->id, $rechargeAmount);

                        $player->player_extend->recharge_amount = bcadd($player->player_extend->recharge_amount,
                            $playerRechargeRecord->point, 2);
                        if (isset($player->national_promoter->status) && $player->national_promoter->status == 0) {
                            $player->national_promoter->created_at = $playerRechargeRecord->finish_time;
                            $player->national_promoter->status = 1;
                            if (!empty($player->recommend_id) && $player->channel->national_promoter_status == 1) {
                                //玩家上级推广员信息
                                /** @var Player $recommendPlayer */
                                $recommendPlayer = Player::query()->find($player->recommend_id);
                                //推广员为全民代理
                                if(!empty($recommendPlayer->national_promoter) && $recommendPlayer->is_promoter < 1){
                                    //首充返佣金额
                                    $rechargeRebate = $recommendPlayer->national_promoter->level_list->recharge_ratio;

                                    // ✅ 推荐人奖励：使用 WalletService 原子性增加余额
                                    $beforeRechargeAmount = WalletService::getBalance($recommendPlayer->id);
                                    $recommendNewBalance = WalletService::atomicIncrement($recommendPlayer->id, $rechargeRebate);

                                    //寫入首充金流明細
                                    $playerDeliveryRecord = new PlayerDeliveryRecord;
                                    $playerDeliveryRecord->player_id = $recommendPlayer->id;
                                    $playerDeliveryRecord->department_id = $recommendPlayer->department_id;
                                    $playerDeliveryRecord->target = $playerRechargeRecord->getTable();
                                    $playerDeliveryRecord->target_id = $playerRechargeRecord->id;
                                    $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_RECHARGE_REWARD;
                                    $playerDeliveryRecord->source = 'national_promoter';
                                    $playerDeliveryRecord->amount = $rechargeRebate;
                                    $playerDeliveryRecord->amount_before = $beforeRechargeAmount;
                                    $playerDeliveryRecord->amount_after = $recommendNewBalance;
                                    $playerDeliveryRecord->tradeno = $playerRechargeRecord->tradeno ?? '';
                                    $playerDeliveryRecord->remark = $playerRechargeRecord->remark ?? '';
                                    $playerDeliveryRecord->save();

                                    //首冲成功之后全民代理邀请奖励
                                    $recommendPlayer->national_promoter->invite_num = bcadd($recommendPlayer->national_promoter->invite_num, 1, 0);
                                    $recommendPlayer->national_promoter->settlement_amount = bcadd($recommendPlayer->national_promoter->settlement_amount, $rechargeRebate, 2);
                                    /** @var NationalInvite $national_invite */
                                    $national_invite = NationalInvite::where('min', '<=',
                                        $recommendPlayer->national_promoter->invite_num)
                                        ->where('max', '>=', $recommendPlayer->national_promoter->invite_num)->first();

                                    if (!empty($national_invite) && $national_invite->interval > 0 && $recommendPlayer->national_promoter->invite_num % $national_invite->interval == 0) {
                                        $money = $national_invite->money;
                                        $amount_before = $recommendNewBalance;

                                        // ✅ 再次增加邀请奖励：使用 WalletService 原子性增加余额
                                        $inviteNewBalance = WalletService::atomicIncrement($recommendPlayer->id, $money);

                                        // 寫入金流明細
                                        $playerDeliveryRecord = new PlayerDeliveryRecord;
                                        $playerDeliveryRecord->player_id = $recommendPlayer->id;
                                        $playerDeliveryRecord->department_id = $recommendPlayer->department_id;
                                        $playerDeliveryRecord->target = $national_invite->getTable();
                                        $playerDeliveryRecord->target_id = $national_invite->id;
                                        $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_NATIONAL_INVITE;
                                        $playerDeliveryRecord->source = 'national_promoter';
                                        $playerDeliveryRecord->amount = $money;
                                        $playerDeliveryRecord->amount_before = $amount_before;
                                        $playerDeliveryRecord->amount_after = $inviteNewBalance;
                                        $playerDeliveryRecord->tradeno = '';
                                        $playerDeliveryRecord->remark = '';
                                        $playerDeliveryRecord->save();
                                    }
                                    $recommendPlayer->push();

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
                        $player->push();

                        //寫入金流明細
                        $playerDeliveryRecord = new PlayerDeliveryRecord;
                        $playerDeliveryRecord->player_id = $playerRechargeRecord->player_id;
                        $playerDeliveryRecord->department_id = $playerRechargeRecord->department_id;
                        $playerDeliveryRecord->target = $playerRechargeRecord->getTable();
                        $playerDeliveryRecord->target_id = $playerRechargeRecord->id;
                        $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_RECHARGE;
                        $playerDeliveryRecord->source = 'artificial_recharge';
                        $playerDeliveryRecord->amount = $playerRechargeRecord->point;
                        $playerDeliveryRecord->amount_before = $beforeGameAmount;
                        $playerDeliveryRecord->amount_after = $newBalance;  // ✅ 使用 Redis 计算的新值
                        $playerDeliveryRecord->tradeno = $playerRechargeRecord->tradeno ?? '';
                        $playerDeliveryRecord->remark = $playerRechargeRecord->remark ?? '';
                        $playerDeliveryRecord->save();

                        DB::commit();
                    } finally {
                        // ✅ 释放 Redis 锁（无论成功失败都要释放）
                        \support\Redis::del($lockKey);
                    }
                } catch (\Exception $e) {
                    DB::rollBack();
                    \support\Log::error('Admin recharge failed', [
                        'player_id' => $player->id ?? 0,
                        'error' => $e->getMessage(),
                    ]);
                    return message_error(admin_trans('player.artificial_recharge_error'));
                }
                return message_success(admin_trans('player.artificial_recharge_success'));
            });
        });
    }

    /**
     * 人工提现
     * @auth true
     * @param $data
     * @return Form
     */
    public function artificialWithdrawal($data): Form
    {
        return Form::create(new $this->model, function (Form $form) use ($data) {
            $form->number('point', admin_trans('player_withdraw_record.fields.point'))
                ->min(0)
                ->max(100000000)
                ->precision(2)
                ->style(['width' => '100%'])
                ->addonBefore(admin_trans('player.wallet.machine_wallet') . ' ' . $data['money'] ?? 0)
                ->required();
            $form->number('money', admin_trans('player_withdraw_record.fields.money'))
                ->min(0)
                ->max(100000000)
                ->precision(2)
                ->style(['width' => '100%']);
            $form->text('currency', admin_trans('player_withdraw_record.fields.currency'))->maxlength(10);
            $form->text('bank_name', admin_trans('player_withdraw_record.fields.bank_name'))->maxlength(50);
            $form->text('account', admin_trans('player_withdraw_record.fields.account'))->maxlength(50);
            $form->text('account_name', admin_trans('player_withdraw_record.fields.account_name'))->maxlength(50);
            $form->textarea('remark',
                admin_trans('player_withdraw_record.fields.remark'))->maxlength(255)->bindAttr('rows', 4);
            $form->layout('vertical');
            $form->hidden('id')->value($data['id']);
            $form->saving(function (Form $form) {
                /** @var Player $player */
                $player = Player::where('id', $form->input('id'))->whereNull('deleted_at')->first();
                if (empty($player)) {
                    return message_error(admin_trans('player.not_fount'));
                }
                if ($player->status == 0) {
                    return message_error(admin_trans('player.disable'));
                }
                // ✅ 从 Redis 读取实时余额进行检查
                if (WalletService::getBalance($player->id) < $form->input('point')) {
                    return message_error(admin_trans('player.insufficient_balance'));
                }
                DB::beginTransaction();
                try {
                    // ✅ 步骤 1: 获取 Redis 分布式锁
                    $lockKey = "player:balance:lock:{$player->id}";
                    $lock = \support\Redis::set($lockKey, 1, ['NX', 'EX' => 10]);
                    if (!$lock) {
                        return message_error('操作繁忙，请稍后重试');
                    }

                    try {
                        // ✅ 步骤 2: 从 Redis 读取当前余额（唯一可信源）
                        $beforeGameAmount = WalletService::getBalance($player->id);

                        // 生成订单
                        $playerWithdrawRecord = new PlayerWithdrawRecord();
                        $playerWithdrawRecord->player_id = $player->id;
                        $playerWithdrawRecord->talk_user_id = $player->talk_user_id;
                        $playerWithdrawRecord->department_id = $player->department_id;
                        $playerWithdrawRecord->tradeno = createOrderNo();
                        $playerWithdrawRecord->player_name = $player->name ?? '';
                        $playerWithdrawRecord->player_phone = $player->phone ?? '';
                        $playerWithdrawRecord->money = $form->input('money') ?? 0;
                        $playerWithdrawRecord->point = $form->input('point') ?? 0;
                        $playerWithdrawRecord->fee = 0;
                        $playerWithdrawRecord->inmoney = bcsub($playerWithdrawRecord->money, $playerWithdrawRecord->fee,
                            2); // 实际提现金额
                        $playerWithdrawRecord->currency = $form->input('currency') ?? 0;
                        $playerWithdrawRecord->bank_name = $form->input('bank_name') ?? 0;
                        $playerWithdrawRecord->account = $form->input('account') ?? 0;
                        $playerWithdrawRecord->account_name = $form->input('account_name') ?? 0;
                        $playerWithdrawRecord->type = PlayerWithdrawRecord::TYPE_ARTIFICIAL;
                        $playerWithdrawRecord->status = PlayerWithdrawRecord::STATUS_SUCCESS;
                        $playerWithdrawRecord->finish_time = date('Y-m-d H:i:s');
                        $playerWithdrawRecord->remark = $form->input('remark') ?? '';
                        $playerWithdrawRecord->save();

                        $withdrawAmount = $playerWithdrawRecord->point;

                        // ✅ 步骤 3: 使用 WalletService 原子性减少余额（带余额检查）
                        $result = \addons\webman\service\WalletService::atomicDecrement($player->id, $withdrawAmount);

                        if ($result['ok'] == 0) {
                            throw new \Exception('余额不足');
                        }

                        $newBalance = $result['balance'];

                        // ✅ WalletService 已自动同步数据库，无需手动同步
                        // 更新玩家统计
                        $player->player_extend->withdraw_amount = bcadd($player->player_extend->withdraw_amount,
                            $playerWithdrawRecord->point, 2);
                        $player->push();

                        //寫入金流明細
                        $playerDeliveryRecord = new PlayerDeliveryRecord;
                        $playerDeliveryRecord->player_id = $playerWithdrawRecord->player_id;
                        $playerDeliveryRecord->department_id = $playerWithdrawRecord->department_id;
                        $playerDeliveryRecord->target = $playerWithdrawRecord->getTable();
                        $playerDeliveryRecord->target_id = $playerWithdrawRecord->id;
                        $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_WITHDRAWAL;
                        $playerDeliveryRecord->withdraw_status = $playerWithdrawRecord->status;
                        $playerDeliveryRecord->source = 'artificial_withdrawal';
                        $playerDeliveryRecord->amount = $playerWithdrawRecord->point;
                        $playerDeliveryRecord->amount_before = $beforeGameAmount;
                        $playerDeliveryRecord->amount_after = $newBalance;  // ✅ 使用 Redis 计算的新值
                        $playerDeliveryRecord->tradeno = $playerWithdrawRecord->tradeno ?? '';
                        $playerDeliveryRecord->remark = $playerWithdrawRecord->remark ?? '';
                        $playerDeliveryRecord->save();

                        DB::commit();
                    } finally {
                        // ✅ 释放 Redis 锁
                        \support\Redis::del($lockKey);
                    }
                } catch (\Exception $e) {
                    DB::rollBack();
                    \support\Log::error('[Artificial Withdrawal] Failed', [
                        'player_id' => $player->id ?? 0,
                        'error' => $e->getMessage(),
                    ]);
                    return message_error(admin_trans('player.artificial_withdrawal_error'));
                }
                return message_success(admin_trans('player.artificial_withdrawal_success'));
            });
        });
    }

    /**
     * 玩家银行卡
     * @param $playerId
     * @auth true
     * @return Grid
     */
    public function playerBank($playerId = 0): Grid
    {
        return Grid::create(new $this->playerBank(), function (Grid $grid) use ($playerId) {
            $grid->model()->where('player_id', $playerId)->orderBy('created_at', 'desc');
            $grid->bordered();
            $grid->autoHeight();
            $grid->title(admin_trans('player_bank.title'));
            $grid->column('bank_name', admin_trans('player_bank.fields.bank_name'))->copy()->align('center');
            $grid->column('account', admin_trans('player_bank.fields.account'))->copy()->align('center');
            $grid->column('account_name', admin_trans('player_bank.fields.account_name'))->copy()->align('center');
            $grid->column('wallet_address', admin_trans('player_bank.fields.wallet_address'))->copy()->align('center');
            $grid->column('qr_code', admin_trans('player_bank.fields.qr_code'))->image()->align('center');
            $grid->column('type', admin_trans('player_bank.fields.type'))
                ->display(function ($val) {
                    switch ($val) {
                        case ChannelRechargeMethod::TYPE_USDT:
                            $tag = Tag::create(admin_trans('channel_recharge_method.type.' . $val))
                                ->color('#55acee');
                            break;
                        case ChannelRechargeMethod::TYPE_ALI:
                            $tag = Tag::create(admin_trans('channel_recharge_method.type.' . $val))
                                ->color('#3b5999');
                            break;
                        case ChannelRechargeMethod::TYPE_WECHAT:
                            $tag = Tag::create(admin_trans('channel_recharge_method.type.' . $val))
                                ->color('#87d068');
                            break;
                        case ChannelRechargeMethod::TYPE_BANK:
                            $tag = Tag::create(admin_trans('channel_recharge_method.type.' . $val))
                                ->color('#cd201f');
                            break;
                        default:
                            return '';
                    }
                    return $tag;
                })
                ->align('center');
            $grid->column('status', admin_trans('player_bank.fields.status'))->switch()->align('center');
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('account')->placeholder(admin_trans('channel_recharge_method.fields.account'));
            });
            $grid->hideSelection();
            $grid->hideDelete();
            $grid->hideTrashed();
            $grid->setForm()->drawer($this->playerBankForm($playerId));
            $grid->tools(
                $grid->addButton()->drawer($this->playerBankForm($playerId))
            );
        });
    }

    /**
     * 银行账户
     * @auth true
     * @param $playerId
     * @return Form
     */
    public function playerBankForm($playerId = 0): Form
    {
        return Form::create(new $this->playerBank(), function (Form $form) use ($playerId) {
            $form->title(admin_trans('slider.title'));
            $type = $form->getBindField('type');
            $form->select('type', admin_trans('player_bank.fields.type'))
                ->placeholder(admin_trans('player_bank.fields.type'))
                ->default(ChannelRechargeMethod::TYPE_BANK)
                ->disabled($form->isEdit())
                ->required()
                ->options([
                    ChannelRechargeMethod::TYPE_BANK => admin_trans('player_bank.type.' . ChannelRechargeMethod::TYPE_BANK),
                    ChannelRechargeMethod::TYPE_ALI => admin_trans('player_bank.type.' . ChannelRechargeMethod::TYPE_ALI),
                    ChannelRechargeMethod::TYPE_WECHAT => admin_trans('player_bank.type.' . ChannelRechargeMethod::TYPE_WECHAT),
                    ChannelRechargeMethod::TYPE_USDT => admin_trans('player_bank.type.' . ChannelRechargeMethod::TYPE_USDT),
                ]);
            $form->hidden('type')->bindAttr('value', $type)
                ->when(ChannelRechargeMethod::TYPE_BANK, function (Form $form) {
                    $form->text('bank_name', admin_trans('player_bank.fields.bank_name'))
                        ->maxlength(120)
                        ->required();
                    $form->text('account', admin_trans('player_bank.fields.account'))
                        ->maxlength(100)
                        ->required();
                    $form->text('account_name', admin_trans('player_bank.fields.account_name'))
                        ->maxlength(100)
                        ->required();
                })->when(ChannelRechargeMethod::TYPE_ALI, function (Form $form) {
                    $form->text('account', admin_trans('player_bank.fields.account'))
                        ->maxlength(100)
                        ->required();
                    $form->text('account_name', admin_trans('player_bank.fields.account_name'))
                        ->maxlength(100)
                        ->required();
                    $form->row(function (Form $form) {
                        $form->file('qr_code', admin_trans('player_bank.fields.qr_code'))
                            ->ext('jpg,png,jpeg')
                            ->type('image')
                            ->fileSize('1m')
                            ->required()
                            ->hideFinder()
                            ->paste();
                    })->style(['width' => '100%', 'margin-left' => '1px']);
                })->when(ChannelRechargeMethod::TYPE_WECHAT, function (Form $form) {
                    $form->text('account', admin_trans('player_bank.fields.account'))
                        ->maxlength(100)
                        ->required();
                    $form->text('account_name', admin_trans('player_bank.fields.account_name'))
                        ->maxlength(100)
                        ->required();
                    $form->row(function (Form $form) {
                        $form->file('qr_code', admin_trans('player_bank.fields.qr_code'))
                            ->ext('jpg,png,jpeg')
                            ->type('image')
                            ->fileSize('1m')
                            ->required()
                            ->hideFinder()
                            ->paste();
                    })->style(['width' => '100%', 'margin-left' => '1px']);
                })->when(ChannelRechargeMethod::TYPE_USDT, function (Form $form) {
                    $form->text('wallet_address',
                        admin_trans('player_bank.fields.wallet_address'))
                        ->required()
                        ->maxlength(250);
                    $form->row(function (Form $form) {
                        $form->file('qr_code', admin_trans('player_bank.fields.qr_code'))
                            ->ext('jpg,png,jpeg')
                            ->type('image')
                            ->fileSize('1m')
                            ->required()
                            ->hideFinder()
                            ->paste()
                            ->help(admin_trans('channel_recharge_setting.wallet_code_desc'));
                    })->style(['width' => '100%', 'margin-left' => '1px']);
                });
            $form->layout('vertical');
            $form->saving(function (Form $form) use ($playerId) {
                try {
                    if ($form->isEdit()) {
                        $id = $form->driver()->get('id');
                        /** @var PlayerBank $playerBank */
                        $playerBank = PlayerBank::find($id);
                    } else {
                        $playerBank = new PlayerBank();
                        $playerBank->player_id = $playerId;
                        $playerBank->type = $form->input('type');
                    }
                    $playerBank->bank_name = $form->input('bank_name') ?? '';
                    $playerBank->account_name = $form->input('account_name') ?? '';
                    $playerBank->wallet_address = $form->input('wallet_address');
                    $playerBank->qr_code = $form->input('qr_code');
                    $playerBank->account = $form->input('account');

                    $playerBank->save();
                } catch (\Exception $exception) {
                    return message_error(admin_trans('form.save_fail') . $exception->getMessage());
                }
                return message_success(admin_trans('form.save_success'));
            });
        });
    }

    /**
     * 綁定上級會員
     * @auth true
     * @param $id
     * @return Form|Msg
     */
    public function bindPromoter(int $id)
    {
        $player = Player::query()->find($id);

        if (empty($player)) {
            return message_error(admin_trans('player.player_not_found'));
        }

        if (! empty($player->recommend_id)) {
            return message_error(admin_trans('player.player_has_bind'));
        }

        if ($player->created_at < Player::PARENT_ONLINE_TIME) {
            return message_error(admin_trans('player.player_too_old'));
        }

        $channel = Channel::query()->where('department_id', $player->department_id)->first();

        if (empty($channel)) {
            return message_error(admin_trans('player.channel_not_found'));
        }

        return Form::create($player, function (Form $form) use ($player) {
            $form->push(Html::markdown('><font size=1 color="#ff4d4f">' . admin_trans('player.bind_promoter_confirm') . '</font>'));
            $options = Player::getParentTreeOptions($player->id, $player->store_admin_id, $player->is_test);
            $select = $form->select('recommend_id')->showSearch()->optionFilterProp('search_text');

            foreach ($options as $option) {
                $select->content(
                    SelectOption::create()
                        ->value($option['id'])
                        ->attr('search_text', $option['search_text'])
                        ->content($option['name'])
                );
            }

            $form->saving(function (Form $form) use ($player) {
                $parent = Player::query()
                    ->where('id', $form->input('recommend_id'))
                    ->where('store_admin_id', $player->store_admin_id)
                    ->first();

                if (empty($parent)) {
                    return message_error(admin_trans('player.promoter_not_found'));
                }

                if ($parent->status == 0) {
                    return message_error(admin_trans('player.promoter_has_disable'));
                }

                if ($parent->recommend_id == $player->id) {
                    return message_error(admin_trans('player.promoter_is_children'));
                }

                if ($parent->id == $player->id) {
                    return message_error(admin_trans('player.promoter_cant_be_self'));
                }

                $player->recommend_id = $parent->id;
                $player->recommended_code = $parent->recommend_code;
                $player->save();

                return message_success(admin_trans('player.action_success'));
            });
        });
    }

    // 单一钱包模式下不需要钱包转账功能
    // /** @var Player $changePlayer */
    // $playerGamePlatformList = PlayerGamePlatform::query()->whereIn('id', $selected)->get();
    // if (!$playerGamePlatformList) {
    // return message_error(admin_trans('player.not_fount'));
    // }
    // /** @var PlayerGamePlatform $playerGamePlatform */
    // foreach ($playerGamePlatformList as $playerGamePlatform) {
    // if ($playerGamePlatform->gamePlatform->status != 1) {
    // return message_error(admin_trans('player_game_platform.game_platform_disable'));
    // }
    // $lang = locale();
    // $lang = Str::replace('_', '-', $lang);
    // try {
    // $balanceData = $this->callGameProxyApi(
    // '/api/v1/get-balance',
    // $playerGamePlatform->player,
    // ['game_platform_id' => $playerGamePlatform->gamePlatform->id],
    // $lang
    // );
    // $amount = $balanceData['balance'] ?? 0;
    // } catch (\Exception $e) {
    // return message_error($e->getMessage());
    // }
    // if ($amount > 0) {
    // DB::beginTransaction();
    // try {
    // $player = $playerGamePlatform->player;
    // $gamePlatform = $playerGamePlatform->gamePlatform;
    // $playerWalletTransfer = new PlayerWalletTransfer();
    // $playerWalletTransfer->player_id = $player->id;
    // $playerWalletTransfer->parent_player_id = $player->recommend_id ?? 0;
    // $playerWalletTransfer->agent_player_id = $player->recommend_promoter->recommend_id ?? 0;
    // $playerWalletTransfer->platform_id = $gamePlatform->id;
    // $playerWalletTransfer->department_id = $player->department_id;
    // $playerWalletTransfer->type = PlayerWalletTransfer::TYPE_IN;
    // $playerWalletTransfer->game_amount = $amount;
    // $playerWalletTransfer->player_amount = $player->machine_wallet->money;
    // $playerWalletTransfer->tradeno = createOrderNo();
    // $result = $this->callGameProxyApi(
    // '/api/v1/wallet-transfer-in',
    // $player,
    // [
    // 'game_platform_id' => $gamePlatform->id,
    // 'amount' => $amount,
    // 'take_all' => 'true',
    // ],
    // $lang
    // );
    // $playerWalletTransfer->platform_no = $result['order_id'] ?? '';
    // $playerWalletTransfer->amount = $result['amount'] ?? $amount;
    // $beforeGameAmount = $player->machine_wallet->money;
    // 更新玩家统计
    // $player->machine_wallet->money = bcadd($player->machine_wallet->money,
    // $playerWalletTransfer->amount, 2);
    // $player->push();
    // $playerWalletTransfer->save();

    // $playerDeliveryRecord = new PlayerDeliveryRecord;
    // $playerDeliveryRecord->player_id = $player->id;
    // $playerDeliveryRecord->department_id = $player->department_id;
    // $playerDeliveryRecord->target = $playerWalletTransfer->getTable();
    // $playerDeliveryRecord->target_id = $playerWalletTransfer->id;
    // $playerDeliveryRecord->platform_id = $gamePlatform->id;
    // $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_GAME_PLATFORM_IN;
    // $playerDeliveryRecord->source = 'wallet_transfer_in';
    // $playerDeliveryRecord->amount = $playerWalletTransfer->amount;
    // $playerDeliveryRecord->amount_before = $beforeGameAmount;
    // $playerDeliveryRecord->amount_after = $player->machine_wallet->money;
    // $playerDeliveryRecord->tradeno = $target->tradeno ?? '';
    // $playerDeliveryRecord->remark = $target->remark ?? '';
    // $playerDeliveryRecord->user_id = Admin::id();
    // $playerDeliveryRecord->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : trans('system_automatic',
    // [], 'message');
    // $playerDeliveryRecord->save();

    // DB::commit();
    // } catch (Exception|GameException $e) {
    // DB::rollBack();
    // return message_error(admin_trans('player_game_platform.transfer_out_failed') . $e->getMessage());
    // }
    // }
    // }

    // return message_success(admin_trans('admin.success'));
    // }

    // if ($playerGamePlatform->gamePlatform->status != 1) {
    // return message_error(admin_trans('player_game_platform.game_platform_disable'));
    // }
    // $lang = locale();
    // $lang = Str::replace('_', '-', $lang);
    // try {
    // $balanceData = $this->callGameProxyApi(
    // '/api/v1/get-balance',
    // $playerGamePlatform->player,
    // ['game_platform_id' => $playerGamePlatform->gamePlatform->id],
    // $lang
    // );
    // $balance = $balanceData['balance'] ?? 0;
    // } catch (\Exception $e) {
    // return message_error($e->getMessage());
    // }
    // return Form::create([], function (Form $form) use ($id, $playerGamePlatform, $balance, $lang) {
    // $form->number('money',
    // admin_trans('player_game_platform.current_balance') . ': ' . $balance)->min(0)->max($balance)->precision(2)->style(['width' => '100%'])->addonBefore(admin_trans('player_game_platform.transfer_out_amount'));
    // $form->switch('take_all', admin_trans('player_game_platform.has_all_transfer_out'));
    // $form->actions()->hideResetButton();
    // $form->saving(function (Form $form) use ($playerGamePlatform, $balance, $lang) {
    // $amount = $form->input('money');
    // $takeAll = $form->input('take_all');
    // if ($takeAll == 0 && $amount > $balance) {
    // return message_error(trans('insufficient_wallet_balance', [], 'message'));
    // }
    // if ($takeAll == 1) {
    // if ($balance <= 0) {
    // return message_error(trans('insufficient_wallet_balance', [], 'message'));
    // }
    // $amount = $balance;
    // }
    // DB::beginTransaction();
    // try {
    // $player = $playerGamePlatform->player;
    // $gamePlatform = $playerGamePlatform->gamePlatform;
    // $playerWalletTransfer = new PlayerWalletTransfer();
    // $playerWalletTransfer->player_id = $player->id;
    // $playerWalletTransfer->parent_player_id = $player->recommend_id ?? 0;
    // $playerWalletTransfer->agent_player_id = $player->recommend_promoter->recommend_id ?? 0;
    // $playerWalletTransfer->platform_id = $gamePlatform->id;
    // $playerWalletTransfer->department_id = $player->department_id;
    // $playerWalletTransfer->type = PlayerWalletTransfer::TYPE_IN;
    // $playerWalletTransfer->game_amount = $balance;
    // $playerWalletTransfer->player_amount = $player->machine_wallet->money;
    // $playerWalletTransfer->tradeno = createOrderNo();
    // $result = $this->callGameProxyApi(
    // '/api/v1/wallet-transfer-in',
    // $player,
    // [
    // 'game_platform_id' => $gamePlatform->id,
    // 'amount' => $amount,
    // 'take_all' => $takeAll == 1 ? 'true' : 'false',
    // ],
    // $lang
    // );
    // $playerWalletTransfer->platform_no = $result['order_id'] ?? '';
    // $playerWalletTransfer->amount = $result['amount'] ?? $amount;
    // $beforeGameAmount = $player->machine_wallet->money;
    // 更新玩家统计
    // $player->machine_wallet->money = bcadd($player->machine_wallet->money,
    // $playerWalletTransfer->amount, 2);
    // $player->push();
    // $playerWalletTransfer->save();

    // $playerDeliveryRecord = new PlayerDeliveryRecord;
    // $playerDeliveryRecord->player_id = $player->id;
    // $playerDeliveryRecord->department_id = $player->department_id;
    // $playerDeliveryRecord->target = $playerWalletTransfer->getTable();
    // $playerDeliveryRecord->target_id = $playerWalletTransfer->id;
    // $playerDeliveryRecord->platform_id = $gamePlatform->id;
    // $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_GAME_PLATFORM_IN;
    // $playerDeliveryRecord->source = 'wallet_transfer_in';
    // $playerDeliveryRecord->amount = $playerWalletTransfer->amount;
    // $playerDeliveryRecord->amount_before = $beforeGameAmount;
    // $playerDeliveryRecord->amount_after = $player->machine_wallet->money;
    // $playerDeliveryRecord->tradeno = $target->tradeno ?? '';
    // $playerDeliveryRecord->remark = $target->remark ?? '';
    // $playerDeliveryRecord->user_id = Admin::id();
    // $playerDeliveryRecord->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : trans('system_automatic',
    // [], 'message');
    // $playerDeliveryRecord->save();

    // DB::commit();
    // } catch (Exception $e) {
    // DB::rollBack();
    // return message_error(admin_trans('player_game_platform.transfer_out_failed') . $e->getMessage());
    // } catch (GameException $e) {
    // DB::rollBack();
    // return message_error(admin_trans('player_game_platform.transfer_out_failed') . $e->getMessage());
    // }
    // return message_success(admin_trans('player_game_platform.transfer_out_success'));
    // });
    // $form->layout('vertical');
    // });
    // }

    // if ($playerGamePlatform->gamePlatform->status != 1) {
    // return message_error(admin_trans('player_game_platform.game_platform_disable'));
    // }
    // return Form::create([], function (Form $form) use ($id, $playerGamePlatform) {
    // $form->number('money',
    // admin_trans('player_game_platform.current_balance') . ': ' . $playerGamePlatform->player->machine_wallet->money)->min(0)->max($playerGamePlatform->player->machine_wallet->money)->precision(2)->style(['width' => '100%'])->addonBefore(admin_trans('player_game_platform.transfer_in_amount'));
    // $form->switch('take_all', admin_trans('player_game_platform.has_all_transfer_in'));
    // $form->actions()->hideResetButton();
    // $form->saving(function (Form $form) use ($playerGamePlatform) {
    // $amount = $form->input('money');
    // $takeAll = $form->input('take_all');
    // if ($takeAll == 0 && $amount > $playerGamePlatform->player->machine_wallet->money) {
    // return message_error(admin_trans('player_game_platform.insufficient_account_balance'));
    // }
    // if ($takeAll == 1) {
    // $amount = $playerGamePlatform->player->machine_wallet->money;
    // }
    // $lang = locale();
    // $lang = Str::replace('_', '-', $lang);
    // $player = $playerGamePlatform->player;
    // $gamePlatform = $playerGamePlatform->gamePlatform;
    // $balanceData = $this->callGameProxyApi(
    // '/api/v1/get-balance',
    // $player,
    // ['game_platform_id' => $gamePlatform->id],
    // $lang
    // );
    // $balance = $balanceData['balance'] ?? 0;
    // DB::beginTransaction();
    // try {
    // $playerWalletTransfer = new PlayerWalletTransfer();
    // $playerWalletTransfer->player_id = $player->id;
    // $playerWalletTransfer->parent_player_id = $player->recommend_id ?? 0;
    // $playerWalletTransfer->agent_player_id = $player->recommend_promoter->recommend_id ?? 0;
    // $playerWalletTransfer->platform_id = $gamePlatform->id;
    // $playerWalletTransfer->department_id = $player->department_id;
    // $playerWalletTransfer->type = PlayerWalletTransfer::TYPE_OUT;
    // $playerWalletTransfer->amount = abs($amount);
    // $playerWalletTransfer->game_amount = $balance;
    // $playerWalletTransfer->player_amount = $player->machine_wallet->money;
    // $playerWalletTransfer->tradeno = createOrderNo();
    // $result = $this->callGameProxyApi(
    // '/api/v1/wallet-transfer-out',
    // $player,
    // [
    // 'game_platform_id' => $gamePlatform->id,
    // 'amount' => $amount,
    // ],
    // $lang
    // );
    // $playerWalletTransfer->platform_no = $result['order_id'] ?? '';
    // $playerWalletTransfer->save();
    // $beforeGameAmount = $player->machine_wallet->money;
    // $player->machine_wallet->money = bcsub($player->machine_wallet->money,
    // $playerWalletTransfer->amount, 2);
    // $player->push();

    // $playerDeliveryRecord = new PlayerDeliveryRecord;
    // $playerDeliveryRecord->player_id = $player->id;
    // $playerDeliveryRecord->department_id = $player->department_id;
    // $playerDeliveryRecord->target = $playerWalletTransfer->getTable();
    // $playerDeliveryRecord->target_id = $playerWalletTransfer->id;
    // $playerDeliveryRecord->platform_id = $gamePlatform->id;
    // $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_GAME_PLATFORM_OUT;
    // $playerDeliveryRecord->source = 'wallet_transfer_out';
    // $playerDeliveryRecord->amount = $playerWalletTransfer->amount;
    // $playerDeliveryRecord->amount_before = $beforeGameAmount;
    // $playerDeliveryRecord->amount_after = $player->machine_wallet->money;
    // $playerDeliveryRecord->tradeno = $target->tradeno ?? '';
    // $playerDeliveryRecord->remark = $target->remark ?? '';
    // $playerDeliveryRecord->user_id = Admin::id();
    // $playerDeliveryRecord->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : trans('system_automatic',
    // [], 'message');
    // $playerDeliveryRecord->save();
    // DB::commit();
    // } catch (Exception $e) {
    // DB::rollBack();
    // return message_error(admin_trans('player_game_platform.transfer_in_failed') . $e->getMessage());
    // } catch (GameException $e) {
    // DB::rollBack();
    // return message_error(admin_trans('player_game_platform.transfer_in_failed') . $e->getMessage());
    // }
    // return message_success(admin_trans('player_game_platform.transfer_in_success'));
    // });
    // $form->layout('vertical');
    // });
    // }

    /**
     * 玩家标签修改保存
     * @return Form
     */
    public function playerTagForm(): Form
    {
        return Form::create(new $this->playerTag, function (Form $form) {
            $form->text('name', admin_trans('player.fields.tag_name'));
            $form->saving(function (Form $form) {
                if ($form->isEdit()) {
                    $id = $form->driver()->get('id');
                    /** @var PlayerTag $tag */
                    $tag = PlayerTag::find($id);
                    $tag->name = $form->input('name');
                    $tag->save();
                } else {
                    $tag = new PlayerTag();
                    $tag->name = $form->input('name');
                    $tag->save();
                }
                return message_success(admin_trans('form.save_success'))->refreshMenu();
            });
        });
    }

    /**
     * 钱包操作类型
     * @param $type
     * @return mixed
     */
    public function getTranOptions($type)
    {
        $options = [];
        if ($type == PlayerMoneyEditLog::TYPE_INCREASE) {
            $transactionType = [
                PlayerMoneyEditLog::ACTIVITY_GIVE,
                PlayerMoneyEditLog::TRIPLE_SEVEN_GIVE,
                PlayerMoneyEditLog::COMPOSITE_MACHINE_GIVE,
                PlayerMoneyEditLog::REAL_PERSON_GIVE,
                PlayerMoneyEditLog::ELECTRONIC_GIVE,
                PlayerMoneyEditLog::TESTING_MACHINE,
                PlayerMoneyEditLog::OTHER,
                PlayerMoneyEditLog::ACTIVITY,
                PlayerMoneyEditLog::SPECIAL,
            ];
        } else {
            $transactionType = [
                PlayerMoneyEditLog::ADMIN_DEDUCT,
                PlayerMoneyEditLog::ADMIN_DEDUCT_OTHER,
                PlayerMoneyEditLog::ACTIVITY,
                PlayerMoneyEditLog::SPECIAL,
            ];
        }

        foreach ($transactionType as $item) {
            $options[] = [
                'value' => $item,
                'label' => admin_trans('player.wallet.wallet_type.' . $item),
            ];
        }

        return Response::success($options);
    }

    /**
     * 获取活动列表
     * @return mixed
     */
    public function getActivity()
    {
        $list = Activity::query()
            ->where('status', 1)
            ->orderBy('sort', 'asc')
            ->whereNull('deleted_at')
            ->get();
        $lang = Container::getInstance()->translator->getLocale();
        $options = [];
        /** @var Activity $item */
        foreach ($list as $item) {
            /** @var ActivityContent $activityContent */
            $activityContent = $item->activity_content->where('lang', $lang)->first();
            $options[] = [
                'value' => $activityContent->id,
                'label' => $activityContent->name,
            ];
        }

        return Response::success($options);
    }

    /**
     * 切换玩家列表
     * @auth true
     */
    public function changePlayerList($machine_id): Grid
    {
        return Grid::create(new $this->model(), function (Grid $grid) use ($machine_id) {
            $grid->title(admin_trans('player.title'));
            $grid->autoHeight();
            $grid->model()->orderBy('created_at', 'desc');
            $grid->column('phone', admin_trans('player.fields.phone'))->align('center');
            $grid->column('uuid', admin_trans('player.fields.uuid'))->align('center');
            $grid->column('currency', admin_trans('player.fields.currency'))->align('center');
            $grid->column('email', admin_trans('player.fields.email'))->align('center');
            $grid->column('line', admin_trans('player.fields.line'))->align('center');
            $grid->column('status', admin_trans('player.fields.status'))->switch()->align('center');
            $grid->expandFilter(false);
            $grid->hideDelete();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });
            $grid->pagination()->pageSize(10);
            $grid->selectionType('radio');
            $grid->hideDeleteSelection();
            $grid->tools(
                Button::create(admin_trans('player.btn.change_player'))
                    ->icon(Icon::create('fas fa-user-plus'))
                    ->confirm(admin_trans('player.confirm.change_player_confirm'),
                        [$this, 'changePlayer?machine_id=' . $machine_id])
                    ->gridBatch()
            );
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('phone')->placeholder(admin_trans('player.fields.phone'));
                $filter->like()->text('uuid')->placeholder(admin_trans('player.fields.uuid'));
            });
        });
    }

    /**
     * 更改玩家
     * @param $selected
     * @param $machine_id
     * @return Msg
     * @throws PushException
     * @throws Exception
     */
    public function changePlayer($selected, $machine_id): Msg
    {
        if (!isset($selected[0])) {
            return message_error(admin_trans('player.not_fount'));
        }
        /** @var Player $changePlayer */
        $changePlayer = Player::find($selected[0]);
        if (!$changePlayer) {
            return message_error(admin_trans('player.not_fount'));
        }
        /** @var Machine $machine */
        $machine = Machine::find($machine_id);
        if ($changePlayer->id == $machine->gaming_user_id) {
            return message_error(admin_trans('player.player_no_change'));
        }

        // 统计玩家占用的机台数量（根据当前机台类型过滤）
        $selfMachineCount = Machine::where('gaming_user_id', $changePlayer->id)
            ->where('machine_source', $machine->machine_source)
            ->count();
        $machinePlayNum = $changePlayer->machine_play_num ?? 1;
        if ($changePlayer->type != 4 && $machinePlayNum <= $selfMachineCount) {
            return message_error(admin_trans('player.player_machine_limit', '',
                ['{machinePlayNum}' => $machinePlayNum]));
        }
        $machine->gaming_user_id = $changePlayer->id;
        $machine->gaming = 1;
        $machine->last_game_at = date('Y-m-d H:i:s');
        $machine->save();

        // 通过 API 获取机台状态
        $status = $this->getMachineStatusViaApi($machine);

        if ($machine->gaming_user_id != $changePlayer->id) {
            //斯洛 移分off
            if ($machine->type == GameType::TYPE_SLOT) {
                if (($status->move_point ?? 0) == 0 && $machine->control_type == Machine::CONTROL_TYPE_MEI) {
                    // 通过 API 发送移分指令
                    $cmdClass = match([$machine->type, $machine->control_type]) {
                        [GameType::TYPE_SLOT, Machine::CONTROL_TYPE_MEI] => \app\service\machine\Slot::class,
                        [GameType::TYPE_SLOT, Machine::CONTROL_TYPE_SONG] => \app\service\machine\SongSlot::class,
                        default => \app\service\machine\Slot::class,
                    };
                    \app\service\MachineApiService::sendCmd($machine->id, $cmdClass::MOVE_POINT_ON, 0, $changePlayer->id);
                }
                $playerScore = $status->player_score ?? 0;
                $playerPressure = $status->player_pressure ?? 0;
                if (empty($playerPressure)) {
                    \app\service\MachineApiService::updateMachineState($machine->id, 'player_pressure', $status->bet ?? 0);
                }
                if (empty($playerScore)) {
                    \app\service\MachineApiService::updateMachineState($machine->id, 'player_score', $status->win ?? 0);
                }
            }
            if ($machine->type == GameType::TYPE_STEEL_BALL) {
                \app\service\MachineApiService::updateMachineState($machine->id, 'player_win_number', 0);
            }
            //记录游戏局记录
            /** @var PlayerGameRecord $gameRecord */
            $gameRecord = PlayerGameRecord::where('machine_id', $machine->id)
                ->where('player_id', $changePlayer->id)
                ->where('status', PlayerGameRecord::STATUS_START)
                ->orderBy('created_at', 'desc')
                ->first();
            if (!empty($gameRecord)) {
                // 超过一天的数据更新为已完结
                if (time() - strtotime($gameRecord->updated_at) > 24 * 60 * 60 && $machine->gaming_user_id != $changePlayer->id) {
                    $gameRecord->status = PlayerGameRecord::STATUS_END;
                }
                $gameRecord->open_point = 0;
                $gameRecord->open_amount = 0;
                $gameRecord->give_amount = 0;
                $gameRecord->save();
            }
            createGameLog($gameRecord, $machine, $changePlayer, 0, 0, $changePlayer->machine_wallet->money, 0,
                $changePlayer->machine_wallet->money);
            $machine->last_game_at = date('Y-m-d H:i:s');
            $machine->gaming = 1;
            $machine->gaming_user_id = $changePlayer->id;
            $machine->last_point_at = date('Y-m-d H:i:s');
            $machine->save();

            // 通过 API 更新机台状态
            \app\service\MachineApiService::updateMachineState($machine->id, 'last_play_time', time());
            \app\service\MachineApiService::updateMachineState($machine->id, 'gaming', 1);
            \app\service\MachineApiService::updateMachineState($machine->id, 'gaming_user_id', $changePlayer->id);

            // 玩家上分后需剔除其他观看中玩家
            sendSocketMessage('group-' . $machine->id, [
                'msg_type' => 'machine_start',
                'machine_id' => $machine->id,
                'machine_name' => $machine->name,
                'machine_code' => $machine->code,
                'gaming_user_id' => $machine->gaming_user_id,
            ]);

            /** @var SystemSetting $setting */
            $setting = SystemSetting::where('feature', 'gift_keeping_minutes')->where('status', 1)->first();
            if (!empty($setting) && $setting->num >= 0) {
                $newKeepSeconds = bcmul($setting->num, 60);
                \app\service\MachineApiService::updateMachineState($machine->id, 'keep_seconds', $newKeepSeconds);

                // 发送增加保留时长消息
                sendSocketMessage('player-' . $machine->gaming_user_id . '-' . $machine->id, [
                    'msg_type' => 'player_machine_keeping',
                    'player_id' => $machine->gaming_user_id,
                    'machine_id' => $machine->id,
                    'keep_seconds' => $newKeepSeconds,
                    'keeping' => $status->keeping ?? 0
                ]);
                sendSocketMessage('player-' . $machine->gaming_user_id, [
                    'msg_type' => 'player_machine_keeping',
                    'player_id' => $machine->gaming_user_id,
                    'machine_id' => $machine->id,
                    'keep_seconds' => $newKeepSeconds,
                    'keeping' => $status->keeping ?? 0
                ]);
            }
        }

        return message_success(admin_trans('player.player_change_success'));
    }

    /**
     * 玩家记录
     * @param $id
     * @auth true
     * @return Card
     */
    public function playerRecord($id): Card
    {
        $tabs = Tabs::create()
            ->pane(admin_trans('player.player_recharge_record'), $this->rechargeRecord($id))
            ->pane(admin_trans('player.player_withdraw_record'), $this->withdrawalRecords($id))
            ->pane(admin_trans('player.player_game_record'), $this->gameRecord($id))
            ->pane(admin_trans('player.play_game_record'), $this->playGameRecord($id))
            ->pane(admin_trans('player.player_activity_phase_record'), $this->playerActivityPhaseRecord($id))
            ->pane(admin_trans('player.player_lottery_record'), $this->playerLotteryRecord($id))
            ->pane(admin_trans('player.player_delivery_record'), $this->playerDeliveryRecord($id));

        return Card::create($tabs);
    }

    /**
     * 充值记录
     * @param $id
     * @return Grid
     */
    public function rechargeRecord($id): Grid
    {
        return Grid::create(new $this->recharge(), function (Grid $grid) use ($id) {
            $grid->title(admin_trans('player_recharge_record.title'));
            $grid->bordered();
            $grid->autoHeight();
            $grid->model()->with(['channel', 'channel_recharge_setting'])
                ->where('player_id', $id)
                ->where('status', PlayerRechargeRecord::STATUS_RECHARGED_SUCCESS)
                ->orderBy('created_at', 'desc');
            $grid->column('id', admin_trans('player_recharge_record.fields.id'))->align('center');
            $grid->column('player_phone', admin_trans('player_recharge_record.fields.player_phone'))->display(function (
                $val,
                PlayerRechargeRecord $data
            ) {
                $image = (isset($data->player->avatar) && !empty($data->player->avatar)) ? Avatar::create()->src($data->player->avatar) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($val)
                ]);
            })->align('center');
            $grid->column('tradeno', admin_trans('player_recharge_record.fields.tradeno'))->copy()->align('center');
            $grid->column('talk_tradeno',
                admin_trans('player_recharge_record.fields.talk_tradeno'))->copy()->align('center');
            $grid->column('channel.name', admin_trans('player_recharge_record.fields.department_id'))->align('center');
            $grid->column('type', admin_trans('player_recharge_record.fields.type'))->display(function ($val) {
                switch ($val) {
                    case PlayerRechargeRecord::TYPE_THIRD:
                        return Tag::create(admin_trans('player_recharge_record.type.' . $val))
                            ->color('#55acee');
                    case PlayerRechargeRecord::TYPE_SELF:
                        return Tag::create(admin_trans('player_recharge_record.type.' . $val))
                            ->color('#3b5999');
                    case PlayerRechargeRecord::TYPE_ARTIFICIAL:
                    case PlayerRechargeRecord::TYPE_BUSINESS:
                        return Tag::create(admin_trans('player_recharge_record.type.' . $val))
                            ->color('#cd201f');
                    default:
                        return '';
                }
            })->align('center');
            $grid->column('money', admin_trans('player_recharge_record.fields.money'))->display(function (
                $val,
                PlayerRechargeRecord $data
            ) {
                return $val . ' ' . ($data->currency == 'TALK' ? 'Q币' : $data->currency);
            })->align('center');
            $grid->column('point', admin_trans('player_recharge_record.fields.point'))->align('center');
            $grid->column(function (Grid $grid) {
                $grid->column('channel_recharge_setting.bank_name',
                    admin_trans('channel_recharge_setting.fields.bank_name'))->copy()->align('center');
                $grid->column('channel_recharge_setting.sub_bank',
                    admin_trans('channel_recharge_setting.fields.sub_bank'))->copy()->align('center');
                $grid->column('channel_recharge_setting.name',
                    admin_trans('channel_recharge_setting.fields.name'))->copy()->align('center');
                $grid->column('channel_recharge_setting.account',
                    admin_trans('channel_recharge_setting.fields.account'))->copy()->align('center');
            }, admin_trans('channel_recharge_setting.recharge_setting_info'));
            $grid->column('status', admin_trans('player_recharge_record.fields.status'))->display(function () {
                return Tag::create(admin_trans('player_recharge_record.status_success'))->color('#87d068');
            })->align('center');
            $grid->column('finish_time',
                admin_trans('player_recharge_record.fields.finish_time'))->sortable()->align('center');
            $grid->column('created_at',
                admin_trans('player_recharge_record.fields.created_at'))->sortable()->align('center');
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });
            $grid->filter(function (Filter $filter) {
                $filter->eq()->select('type')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player_recharge_record.fields.type'))
                    ->options([
                        PlayerRechargeRecord::TYPE_THIRD => admin_trans('player_recharge_record.type.' . PlayerRechargeRecord::TYPE_THIRD),
                        PlayerRechargeRecord::TYPE_SELF => admin_trans('player_recharge_record.type.' . PlayerRechargeRecord::TYPE_SELF),
                        PlayerRechargeRecord::TYPE_BUSINESS => admin_trans('player_recharge_record.type.' . PlayerRechargeRecord::TYPE_BUSINESS),
                        PlayerRechargeRecord::TYPE_ARTIFICIAL => admin_trans('player_recharge_record.type.' . PlayerRechargeRecord::TYPE_ARTIFICIAL),
                    ]);
                $filter->like()->text('tradeno')->placeholder(admin_trans('player_recharge_record.fields.tradeno'));
                $filter->like()->text('talk_tradeno')->placeholder(admin_trans('player_recharge_record.fields.talk_tradeno'));
                $filter->between()->dateTimeRange('created_at')->placeholder([
                    admin_trans('player_recharge_record.fields.created_at'),
                    admin_trans('player_recharge_record.fields.created_at')
                ]);
                $filter->between()->dateTimeRange('finish_time')->placeholder([
                    admin_trans('player_recharge_record.fields.finish_time'),
                    admin_trans('player_recharge_record.fields.finish_time')
                ]);

            });
            $grid->expandFilter(false);
        });
    }

    /**
     * 提现记录
     * @param $id
     * @return Grid
     */
    public function withdrawalRecords($id): Grid
    {
        return Grid::create(new $this->withdraw(), function (Grid $grid) use ($id) {
            $grid->title(admin_trans('player_withdraw_record.title'));
            $grid->model()->with(['channel'])->where('player_id', $id)->where('status',
                PlayerWithdrawRecord::STATUS_SUCCESS)->orderBy('created_at', 'desc');
            $exAdminFilter = Request::input('ex_admin_filter', []);
            if (!empty($exAdminFilter)) {
                if (!empty($exAdminFilter['created_at_start'])) {
                    $grid->model()->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $grid->model()->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
                if (!empty($exAdminFilter['finish_time_start'])) {
                    $grid->model()->where('finish_time', '>=', $exAdminFilter['finish_time_start']);
                }
                if (!empty($exAdminFilter['finish_time_end'])) {
                    $grid->model()->where('finish_time', '<=', $exAdminFilter['finish_time_end']);
                }
            }
            $grid->bordered();
            $grid->autoHeight();
            $grid->column('id', admin_trans('player_withdraw_record.fields.id'))->align('center');
            $grid->column('player_phone', admin_trans('player_withdraw_record.fields.player_phone'))->display(function (
                $val,
                PlayerWithdrawRecord $data
            ) {
                $image = (isset($data->player->avatar) && !empty($data->player->avatar)) ? Avatar::create()->src($data->player->avatar) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($val)
                ]);
            })->align('center');
            $grid->column('tradeno', admin_trans('player_withdraw_record.fields.tradeno'))->copy()->align('center');
            $grid->column('talk_tradeno',
                admin_trans('player_withdraw_record.fields.talk_tradeno'))->copy()->align('center');
            $grid->column('money', admin_trans('player_withdraw_record.fields.money'))->display(function (
                $val,
                PlayerWithdrawRecord $data
            ) {
                return $val . ' ' . ($data->currency == 'TALK' ? 'Q币' : $data->currency);
            })->align('center');
            $grid->column('point', admin_trans('player_withdraw_record.fields.point'))->align('center');
            $grid->column(function (Grid $grid) {
                $grid->column('bank_name',
                    admin_trans('player_withdraw_record.fields.bank_name'))->copy()->align('center');
                $grid->column('account_name',
                    admin_trans('player_withdraw_record.fields.account_name'))->copy()->align('center');
                $grid->column('account', admin_trans('player_withdraw_record.fields.account'))->copy()->align('center');
            }, admin_trans('player_withdraw_record.player_bank'));
            $grid->column('type', admin_trans('player_withdraw_record.fields.type'))->display(function ($val) {
                switch ($val) {
                    case PlayerWithdrawRecord::TYPE_THIRD:
                        return Tag::create(admin_trans('player_withdraw_record.type.' . $val))
                            ->color('#55acee');
                    case PlayerWithdrawRecord::TYPE_SELF:
                        return Tag::create(admin_trans('player_withdraw_record.type.' . $val))
                            ->color('#3b5999');
                    case PlayerWithdrawRecord::TYPE_ARTIFICIAL:
                        return Tag::create(admin_trans('player_withdraw_record.type.' . $val))
                            ->color('#cd201f');
                    default:
                        return '';
                }
            })->align('center');
            $grid->column('status', admin_trans('player_withdraw_record.fields.status'))
                ->display(function () {
                    return Tag::create(admin_trans('player_withdraw_record.status.' . PlayerWithdrawRecord::STATUS_SUCCESS))->color('#87d068');
                })->align('center')->sortable();
            $grid->column('channel.name', admin_trans('player_present_record.fields.department_id'))->align('center');
            $grid->column('finish_time',
                admin_trans('player_withdraw_record.fields.finish_time'))->sortable()->align('center');
            $grid->column('created_at',
                admin_trans('player_withdraw_record.fields.created_at'))->sortable()->align('center');
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
                $actions->hideEdit();
            });
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('tradeno')->placeholder(admin_trans('player_withdraw_record.fields.tradeno'));
                $filter->like()->text('talk_tradeno')->placeholder(admin_trans('player_withdraw_record.fields.talk_tradeno'));
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
                $filter->form()->hidden('finish_time_start');
                $filter->form()->hidden('finish_time_end');
                $filter->form()->dateTimeRange('finish_time_start', 'finish_time_end', '')->placeholder([
                    admin_trans('player_withdraw_record.fields.finish_time'),
                    admin_trans('player_withdraw_record.fields.finish_time')
                ]);
            });
            $grid->expandFilter(false);
        });
    }

    /**
     * 游戏记录
     * @param $id
     * @return Grid
     */
    public function gameRecord($id): Grid
    {
        return Grid::create(new $this->gameLog(), function (Grid $grid) use ($id) {
            $grid->model()->with(['player', 'player.channel', 'machine'])->where('player_id',
                $id)->orderBy('created_at', 'desc');
            $quickSearch = Request::input('quickSearch', []);
            if (!empty($quickSearch)) {
                $grid->model()->whereHas('machine', function ($query) use ($quickSearch) {
                    $query->where([
                        ['name', 'like', '%' . $quickSearch . '%', 'or'],
                        ['code', 'like', '%' . $quickSearch . '%', 'or'],
                    ]);
                });
            }
            $grid->bordered();
            $grid->autoHeight();
            $grid->title(admin_trans('player_game_log.point_title'));
            $grid->column(function (Grid $grid) {
                $grid->column('player.phone', admin_trans('player.fields.phone'))->display(function (
                    $val,
                    PlayerGameLog $data
                ) {
                    return $data->player->phone;
                })->align('center');
                $grid->column('player.uuid', admin_trans('player.fields.uuid'))->display(function (
                    $val,
                    PlayerGameLog $data
                ) {
                    return $data->player->uuid;
                })->align('center');
                $grid->column('player.channel.name', admin_trans('player.fields.department_id'))->display(function (
                    $val,
                    PlayerGameLog $data
                ) {
                    return $data->player->channel->name;
                })->width('150px')->align('center');
            }, admin_trans('player_game_log.player_info'));
            $grid->column(function (Grid $grid) {
                $grid->column('machine.name', admin_trans('machine.fields.name'))->display(function (
                    $val,
                    PlayerGameLog $data
                ) {
                    if ($data->machine) {
                        return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])->modal([
                            'addons-webman-controller-PlayerDeliveryRecordController',
                            'machineInfo'
                        ],
                            ['data' => $data->machine->toArray()])->width('60%')->title($data->machine->code . ' ' . $data->machine->name);
                    }
                    return '';
                })->align('center');
                $grid->column('machine.code', admin_trans('machine.fields.code'))->display(function (
                    $val,
                    PlayerGameLog $data
                ) {
                    return $data->machine->code;
                })->align('center');
                $grid->column('odds', admin_trans('player_game_log.fields.odds'))->align('center');
            }, admin_trans('player_game_log.machine_info'));
            $grid->column(function (Grid $grid) {
                $grid->column('game_amount', admin_trans('player_game_log.fields.game_amount'))->display(function ($val
                ) {
                    return Html::create()->content([
                        $val > 0 ? '+' . $val : $val,
                    ])->style(['color' => ($val < 0 ? '#cd201f' : 'green')]);
                })->align('center');
                $grid->column('before_game_amount',
                    admin_trans('player_game_log.fields.before_game_amount'))->align('center');
                $grid->column('after_game_amount',
                    admin_trans('player_game_log.fields.after_game_amount'))->align('center');
            }, admin_trans('player_game_log.player_wallet_info'));
            $grid->column(function (Grid $grid) {
                $grid->column('open_point', admin_trans('player_game_log.fields.open_point'))->align('center');
                $grid->column('wash_point', admin_trans('player_game_log.fields.wash_point'))->align('center');
                $grid->column('pressure', admin_trans('player_game_log.fields.pressure'))->display(function ($val) {
                    return floatval($val);
                })->align('center');
                $grid->column('score', admin_trans('player_game_log.fields.score'))->display(function ($val) {
                    return floatval($val);
                })->align('center');
                $grid->column('turn_point', admin_trans('player_game_log.fields.turn_point'))->display(function ($val) {
                    return floatval($val);
                })->align('center');
            }, admin_trans('player_game_log.machine_data'));
            $grid->column('created_at', admin_trans('player_game_log.fields.create_at'))->align('center');
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('machine.name')->placeholder(admin_trans('machine.fields.name'));
                $filter->like()->text('machine.code')->placeholder(admin_trans('machine.fields.code'));
                $filter->between()->dateTimeRange('created_at')->placeholder([
                    admin_trans('player_game_log.fields.created_at_start'),
                    admin_trans('player_game_log.fields.created_at_end')
                ]);
            });
            $grid->expandFilter(false);
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
            })->align('center');
            $grid->hideDelete();
            $grid->hideSelection();
        });
    }

    /**
     * 电子游戏记录
     * @param $id
     * @return Grid
     */
    public function playGameRecord($id): Grid
    {
        return Grid::create(new $this->playGameRecord(), function (Grid $grid) use ($id) {
            $grid->title(admin_trans('play_game_record.title'));
            $grid->model()->where('player_id', $id);

            $exAdminFilter = Request::input('ex_admin_filter', []);

            // ✅ 添加结算状态筛选
            if (isset($exAdminFilter['settlement_status']) && $exAdminFilter['settlement_status'] !== '') {
                $grid->model()->where('settlement_status', $exAdminFilter['settlement_status']);
            }

            if (!empty($exAdminFilter['created_at_start'])) {
                $grid->model()->whereDate('created_at', '>=', $exAdminFilter['created_at_start']);
            }
            if (!empty($exAdminFilter['created_at_end'])) {
                $grid->model()->whereDate('created_at', '<=', $exAdminFilter['created_at_end']);
            }
            if (!empty($exAdminFilter['platform_id'])) {
                $grid->model()->where('platform_id', $exAdminFilter['platform_id']);
            }
            if (!empty($exAdminFilter['department_id'])) {
                $grid->model()->where('department_id', $exAdminFilter['department_id']);
            }
            if (!empty($exAdminFilter['game_code'])) {
                $grid->model()->where('game_code', $exAdminFilter['game_code']);
            }
            if (!empty($exAdminFilter['order_no'])) {
                $grid->model()->where('order_no', $exAdminFilter['order_no']);
            }

            // ✅ 分状态统计
            $baseQuery = PlayGameRecord::query()->where('player_id', $id);
            if (!empty($exAdminFilter['created_at_start'])) {
                $baseQuery->whereDate('created_at', '>=', $exAdminFilter['created_at_start']);
            }
            if (!empty($exAdminFilter['created_at_end'])) {
                $baseQuery->whereDate('created_at', '<=', $exAdminFilter['created_at_end']);
            }
            if (!empty($exAdminFilter['platform_id'])) {
                $baseQuery->where('platform_id', $exAdminFilter['platform_id']);
            }

            $settledData = (clone $baseQuery)->where('settlement_status', PlayGameRecord::SETTLEMENT_STATUS_SETTLED)
                ->selectRaw('sum(bet) as total_bet, sum(diff) as total_diff, count(*) as count')->first();
            $unsettledData = (clone $baseQuery)->where('settlement_status', PlayGameRecord::SETTLEMENT_STATUS_UNSETTLED)
                ->selectRaw('sum(bet) as total_bet, sum(diff) as total_diff, count(*) as count')->first();
            $cancelledData = (clone $baseQuery)->where('settlement_status', PlayGameRecord::SETTLEMENT_STATUS_CANCELLED)
                ->selectRaw('sum(bet) as total_bet, count(*) as count')->first();

            // 总投注/总盈亏 = 已结算 + 未结算
            $totalBet = floatval($settledData['total_bet'] ?? 0) + floatval($unsettledData['total_bet'] ?? 0);
            $totalDiff = floatval($settledData['total_diff'] ?? 0) + floatval($unsettledData['total_diff'] ?? 0);
            $totalCount = intval($settledData['count'] ?? 0) + intval($unsettledData['count'] ?? 0);

            $layout = Layout::create();
            $layout->row(function (Row $row) use ($settledData, $unsettledData, $cancelledData, $totalBet, $totalDiff, $totalCount) {
                $row->gutter([10, 0]);

                // 总投注统计（已结算 + 未结算）
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()
                            ->title('总投注')
                            ->value($totalBet)
                            ->suffix('(' . $totalCount . '笔)')
                            ->valueStyle(['color' => '#3f8600'])
                            ->style(['font-size' => '14px', 'text-align' => 'center'])),
                    ])->bodyStyle(['display' => 'flex', 'align-items' => 'center', 'height' => '72px'])
                    ->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px']), 6);

                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()
                            ->title('总盈亏')
                            ->value($totalDiff)
                            ->valueStyle(['color' => $totalDiff > 0 ? '#3f8600' : '#cf1322'])
                            ->style(['font-size' => '14px', 'text-align' => 'center'])),
                    ])->bodyStyle(['display' => 'flex', 'align-items' => 'center', 'height' => '72px'])
                    ->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px']), 6);

                // 未结算统计
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()
                            ->title('未结算投注')
                            ->value(!empty($unsettledData['total_bet']) ? floatval($unsettledData['total_bet']) : 0)
                            ->suffix('(' . ($unsettledData['count'] ?? 0) . '笔)')
                            ->valueStyle(['color' => '#faad14'])
                            ->style(['font-size' => '14px', 'text-align' => 'center'])),
                    ])->bodyStyle(['display' => 'flex', 'align-items' => 'center', 'height' => '72px'])
                    ->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px']), 6);

                // 已取消统计
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()
                            ->title('已取消投注')
                            ->value(!empty($cancelledData['total_bet']) ? floatval($cancelledData['total_bet']) : 0)
                            ->suffix('(' . ($cancelledData['count'] ?? 0) . '笔)')
                            ->valueStyle(['color' => '#8c8c8c'])
                            ->style(['font-size' => '14px', 'text-align' => 'center'])),
                    ])->bodyStyle(['display' => 'flex', 'align-items' => 'center', 'height' => '72px'])
                    ->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px']), 6);
            })->style(['background' => '#fff']);
            $grid->header($layout);
            $grid->autoHeight();
            $grid->bordered(true);
            $grid->hideAction();
            $grid->hideDelete();
            $grid->hideDeleteSelection();
            $grid->hideSelection();
            $grid->column('id', admin_trans('play_game_record.fields.id'))->fixed(true)->align('center');
            $grid->column('player.uuid', admin_trans('player.fields.uuid'))->display(function (
                $val,
                PlayGameRecord $data
            ) {
                $image = $data->player->avatar ? Avatar::create()->src(is_numeric($data->player->avatar) ? config('def_avatar.' . $data->player->avatar) : $data->player->avatar) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($data->player->uuid)
                ]);
            })->fixed(true)->align('center');
            $grid->column('player.type', admin_trans('player.fields.type'))->display(function ($val, PlayGameRecord $data) {
                return Html::create()->content([
                    $data->player->is_test == 1 ? Tag::create(admin_trans('player.fields.is_test'))->color('red') : Tag::create(admin_trans('player.player'))->color('green')
                ]);
            })->fixed(true)->align('center');
            $grid->column('channel.name', admin_trans('channel.fields.name'))->align('center');
            $grid->column('platform_name', admin_trans('game_platform.fields.name'))->display(function (
                $val,
                PlayGameRecord $data
            ) {
                return Html::create()->content([
                    Html::div()->content($data->gamePlatform->name),
                ]);
            })->align('center');
            $grid->column('order_no', admin_trans('play_game_record.fields.order_no'))->copy();
            $grid->column('game_code', admin_trans('play_game_record.fields.game_code'))->copy();
            $grid->column('bet', admin_trans('play_game_record.fields.bet'))->display(function ($val) {
                return Html::create()->content(['-' . $val])->style(['color' => '#cd201f']);
            })->sortable()->align('center');
            $grid->column('diff',
                admin_trans('play_game_record.fields.diff'))->display(function ($val) {
                if ((float)$val > 0) {
                    return Html::create()->content(['+', (float)$val])->style(['color' => 'green']);
                }
                return Html::create()->content([(float)$val])->style(['color' => '#cd201f']);
            })->sortable()->align('center');
            $grid->column('reward', admin_trans('play_game_record.fields.reward'))->display(function ($val) {
                return Html::create()->content(['+' . (float)$val])->style(['color' => 'green']);
            })->align('center');

            // ✅ 添加结算状态显示列
            $grid->column('settlement_status', '结算状态')->display(function ($val) {
                switch ($val) {
                    case PlayGameRecord::SETTLEMENT_STATUS_SETTLED:
                        return Tag::create('已结算')->color('success');
                    case PlayGameRecord::SETTLEMENT_STATUS_UNSETTLED:
                        return Tag::create('未结算')->color('warning');
                    case PlayGameRecord::SETTLEMENT_STATUS_CANCELLED:
                        return Tag::create('已取消')->color('default');
                    case PlayGameRecord::SETTLEMENT_STATUS_CONFIRM:
                        return Tag::create('确认')->color('processing');
                    default:
                        return Tag::create('未知')->color('error');
                }
            })->align('center');

            $grid->column('created_at', admin_trans('play_game_record.fields.create_at'))->align('center')->sortable();
            $grid->column('action_at', admin_trans('play_game_record.fields.action_at'))->align('center');
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('player.uuid')->placeholder(admin_trans('player.fields.uuid'));
                $filter->like()->text('order_no')->placeholder(admin_trans('play_game_record.fields.order_no'));
                $filter->like()->text('game_code')->placeholder(admin_trans('play_game_record.fields.game_code'));

                // ✅ 修改为结算状态筛选
                $filter->eq()->select('settlement_status')
                    ->placeholder('结算状态')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->options([
                        PlayGameRecord::SETTLEMENT_STATUS_UNSETTLED => '未结算',
                        PlayGameRecord::SETTLEMENT_STATUS_SETTLED => '已结算',
                        PlayGameRecord::SETTLEMENT_STATUS_CANCELLED => '已取消',
                        PlayGameRecord::SETTLEMENT_STATUS_CONFIRM => '确认'
                    ]);
                $filter->eq()->select('department_id')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('channel.fields.name'))
                    ->remoteOptions(admin_url(['addons-webman-controller-ChannelController', 'getDepartmentOptions']));
                $filter->eq()->select('platform_id')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('game_platform.fields.name'))
                    ->remoteOptions(admin_url([
                        'addons-webman-controller-GamePlatformController',
                        'getGamePlatformOptions'
                    ]));
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });
            $grid->expandFilter(false);
        });
    }

    /**
     * 活动奖励
     * @param $id
     * @return Grid
     */
    public function playerActivityPhaseRecord($id): Grid
    {
        return Grid::create(new $this->playerActivityPhaseRecord, function (Grid $grid) use ($id) {
            $lang = Container::getInstance()->translator->getLocale();
            $grid->title(admin_trans('promoter_profit_record.player_activity_phase_record_title'));
            $grid->model()
                ->where('player_id', $id)
                ->where('status', PlayerActivityPhaseRecord::STATUS_COMPLETE)
                ->orderBy('id', 'desc');
            $exAdminFilter = Request::input('ex_admin_filter', []);
            if (!empty($exAdminFilter)) {
                if (isset($exAdminFilter['created_at_start']) && !empty($exAdminFilter['created_at_start'])) {
                    $grid->model()->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (isset($exAdminFilter['created_at_end']) && !empty($exAdminFilter['created_at_end'])) {
                    $grid->model()->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
            }
            $grid->autoHeight();
            $grid->bordered(true);
            $grid->column('id', admin_trans('player_delivery_record.fields.id'))->align('center');
            $grid->column('name', admin_trans('activity_content.fields.name'))->display(function (
                $val,
                PlayerActivityPhaseRecord $data
            ) use ($lang) {
                /** @var ActivityContent $activityContent */
                $activityContent = $data->activity->activity_content->where('lang', $lang)->first();
                return Html::create($activityContent->name)->style([
                    'cursor' => 'pointer',
                    'color' => 'rgb(24, 144, 255)'
                ])->modal(['addons-webman-controller-ActivityController', 'details'],
                    ['id' => $data->activity_id])->width('60%');
            })->align('center');
            $grid->column('machine.name', admin_trans('machine.fields.name'))->display(function (
                $val,
                PlayerActivityPhaseRecord $data
            ) {
                if ($data->machine) {
                    return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])->modal([
                        'addons-webman-controller-PlayerDeliveryRecordController',
                        'machineInfo'
                    ],
                        ['data' => $data->machine->toArray()])->width('60%')->title($data->machine->code . ' ' . $data->machine->name);
                }
                return '';
            })->align('center');
            $grid->column('machine.code', admin_trans('machine.fields.code'))->display(function (
                $val,
                PlayerActivityPhaseRecord $data
            ) {
                return $data->machine->code ?? '';
            })->align('center');
            $grid->column('bonus', admin_trans('player_activity_phase_record.fields.bonus'))->display(function ($val) {
                return Html::create()->content([
                    '+' . floatval($val),
                ])->style(['color' => '#3b5999']);
            })->align('center');
            $grid->column('status', admin_trans('player_activity_phase_record.fields.status'))->display(function () {
                return Tag::create(admin_trans('player_activity_phase_record.status.' . PlayerActivityPhaseRecord::STATUS_COMPLETE))->color('orange');
            })->align('center');
            $grid->column('created_at',
                admin_trans('player_activity_phase_record.fields.created_at'))->align('center')->ellipsis(true);
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->hideTrashed();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
            });
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('activity_content.name')->placeholder(admin_trans('activity_content.fields.name'));
                $filter->like()->text('machine.name')->placeholder(admin_trans('machine.fields.name'));
                $filter->like()->text('machine.code')->placeholder(admin_trans('machine.fields.code'));
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });
        });
    }

    /**
     * 彩金奖励
     * @param $id
     * @return Grid
     */
    public function playerLotteryRecord($id): Grid
    {
        return Grid::create(new $this->playerLotteryRecord, function (Grid $grid) use ($id) {
            $grid->title(admin_trans('promoter_profit_record.player_lottery_record_title'));
            $grid->model()
                ->where('player_id', $id)
                ->where('status', PlayerLotteryRecord::STATUS_COMPLETE)
                ->orderBy('id', 'desc');
            $exAdminFilter = Request::input('ex_admin_filter', []);
            if (!empty($exAdminFilter)) {
                if (isset($exAdminFilter['audit_at_start']) && !empty($exAdminFilter['audit_at_start'])) {
                    $grid->model()->where('audit_at', '>=', $exAdminFilter['audit_at_start']);
                }
                if (isset($exAdminFilter['audit_at_end']) && !empty($exAdminFilter['audit_at_end'])) {
                    $grid->model()->where('audit_at', '<=', $exAdminFilter['audit_at_end']);
                }
            }
            $grid->autoHeight();
            $grid->expandFilter(false);
            $grid->bordered(true);
            $grid->column('id', admin_trans('promoter_profit_record.fields.id'))->align('center');
            $grid->column('lottery_name', admin_trans('player_lottery_record.fields.lottery_name'))->align('center');
            $grid->column('machine_code', admin_trans('player_lottery_record.fields.machine_code'))
                ->display(function ($val, PlayerLotteryRecord $data) {
                    return Tag::create($data->machine->code)->color('orange')->style(['cursor' => 'pointer'])->modal([
                        'addons-webman-controller-PlayerDeliveryRecordController',
                        'machineInfo'
                    ],
                        ['data' => $data->machine->toArray()])->width('60%')->title($data->machine->code . ' ' . $data->machine->name);
                })
                ->align('center');

            $grid->column('amount', admin_trans('promoter_profit_record.fields.total_amount'))->display(function ($val
            ) {
                return Html::create()->content([
                    '+' . floatval($val),
                ])->style(['color' => '#3b5999']);
            })->align('center');
            $grid->column('status', admin_trans('player_lottery_record.fields.status'))->display(function () {
                return Html::create()->content([
                    Tag::create(admin_trans('player_lottery_record.status.' . PlayerLotteryRecord::STATUS_COMPLETE))->color('#cd201f')
                ]);
            })->align('center');
            $grid->column('audit_at',
                admin_trans('player_lottery_record.fields.audit_at'))->fixed('right')->align('center');
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->hideTrashed();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
            });
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('lottery_name')->placeholder(admin_trans('player_lottery_record.fields.lottery_name'));
                $filter->like()->text('machine.name')->placeholder(admin_trans('machine.fields.name'));
                $filter->like()->text('machine.code')->placeholder(admin_trans('machine.fields.code'));
                $filter->form()->hidden('audit_at_start');
                $filter->form()->hidden('audit_at_end');
                $filter->form()->dateTimeRange('audit_at_start', 'audit_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });
        });
    }

    /**
     * 钱包操作
     * @param $id
     * @return Grid
     */
    public function playerDeliveryRecord($id): Grid
    {
        return Grid::create(new $this->playerDeliveryRecord, function (Grid $grid) use ($id) {
            $lang = Container::getInstance()->translator->getLocale();
            $grid->title(admin_trans('promoter_profit_record.player_activity_phase_record_title'));
            $grid->model()
                ->where('player_id', $id)
                ->whereIn('type', [
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD,
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT,
                    PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE,
                    PlayerDeliveryRecord::TYPE_REGISTER_PRESENT,
                    PlayerDeliveryRecord::TYPE_NATIONAL_INVITE,
                ])
                ->orderBy('id', 'desc');
            $exAdminFilter = Request::input('ex_admin_filter', []);
            if (!empty($exAdminFilter)) {
                if (!empty($exAdminFilter['created_at_start'])) {
                    $grid->model()->where('created_at', '>=', $exAdminFilter['created_at_start']);
                }
                if (!empty($exAdminFilter['created_at_end'])) {
                    $grid->model()->where('created_at', '<=', $exAdminFilter['created_at_end']);
                }
            }
            $grid->autoHeight();
            $grid->expandFilter(false);
            $grid->bordered(true);
            $grid->column('id', admin_trans('player_delivery_record.fields.id'))->align('center');
            $grid->column('source', admin_trans('player_delivery_record.fields.source'))->display(function (
                $val,
                PlayerDeliveryRecord $data
            ) use ($lang) {
                switch ($data->type) {
                    case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD:
                    case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT:
                    case PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE:
                    case PlayerDeliveryRecord::TYPE_REGISTER_PRESENT:
                    case PlayerDeliveryRecord::TYPE_NATIONAL_INVITE:
                        return Tag::create(trans($val, [], 'message', $lang))->color('red');
                    default:
                        return '';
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
            $grid->column('remark', admin_trans('player_withdraw_record.fields.remark'))->display(function ($value) {
                return Str::of($value)->limit(20, ' (...)');
            })->width('150px')->align('center');
            $grid->column('amount', admin_trans('promoter_profit_record.fields.total_amount'))->display(function (
                $val,
                PlayerDeliveryRecord $data
            ) {
                if ($data->amount == 0) {
                    return Html::create()->content([$val])->style(['color' => 'green']);
                }
                switch ($data->type) {
                    case PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT:
                        return Html::create()->content(['-' . $val])->style(['color' => '#cd201f']);
                    default:
                        return Html::create()->content(['+' . $val])->style(['color' => 'green']);
                }
            })->align('center');
            $grid->column('user_name', admin_trans('player_delivery_record.fields.user_name'))->display(function (
                $val,
                PlayerDeliveryRecord $data
            ) {
                $name = '--';
                if (in_array($data->type, [
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD,
                    PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT
                ])) {
                    $name = $data->user_name ?? admin_trans('common.administrator');
                }
                return Html::create()->content([
                    Html::div()->content($name),
                ]);
            });
            $grid->column('created_at',
                admin_trans('player_delivery_record.fields.created_at'))->align('center')->ellipsis(true);
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->hideTrashed();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
            });
            $grid->filter(function (Filter $filter) {
                $filter->eq()->select('type')
                    ->placeholder(admin_trans('player_delivery_record.fields.type'))
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->options([
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD),
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT),
                        PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_ACTIVITY_GIVE),
                        PlayerDeliveryRecord::TYPE_REGISTER_PRESENT => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_REGISTER_PRESENT),
                        PlayerDeliveryRecord::TYPE_NATIONAL_INVITE => admin_trans('player_delivery_record.type.' . PlayerDeliveryRecord::TYPE_NATIONAL_INVITE),
                    ]);
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });
        });
    }

    /**
     * 币商列表
     * @auth true
     * @return Grid
     */
    public function coinList(): Grid
    {
        return Grid::create(new $this->model(), function (Grid $grid) {
            $grid->title(admin_trans('player.coin_title'));
            $grid->model()->with(['player_extend', 'machine_wallet'])->where('is_coin', 1)->orderBy('created_at',
                'desc');
            $exAdminFilter = Request::input('ex_admin_filter', []);
            $searchTime = [];
            $where = [];
            $whereHas = [];
            $playerPresentIn = PlayerPresentRecord::query();
            $playerRechargeRecord = PlayerRechargeRecord::query();
            if (!empty($exAdminFilter['created_at_start'])) {
                $searchTime[] = $exAdminFilter['created_at_start'];
                $where[] = ['created_at', '>=', $exAdminFilter['created_at_start']];
            }
            if (!empty($exAdminFilter['created_at_end'])) {
                $searchTime[] = $exAdminFilter['created_at_end'];
                $where[] = ['created_at', '<=', $exAdminFilter['created_at_end']];
            }
            if(!empty($exAdminFilter['phone'])){
                $whereHas[] =['player',function ($query) use ($exAdminFilter) {
                    $query->where('phone', 'like', '%'.$exAdminFilter['phone'].'%');
                }];
                $playerPresentIn->whereHas('user',function ($query) use ($exAdminFilter) {
                    $query->where('phone', 'like', '%'.$exAdminFilter['phone'].'%');
                });
            }
            if(!empty($exAdminFilter['uuid'])){
                $whereHas[] =['player',function ($query) use ($exAdminFilter) {
                    $query->where('uuid', 'like', '%'.$exAdminFilter['uuid'].'%');
                }];
                $playerPresentIn->whereHas('user',function ($query) use ($exAdminFilter) {
                    $query->where('uuid', 'like', '%'.$exAdminFilter['uuid'].'%');
                });
            }
            if(!empty($exAdminFilter['name'])){
                $whereHas[] =['player',function ($query) use ($exAdminFilter) {
                    $query->where('name', 'like', '%'.$exAdminFilter['name'].'%');
                }];
                $playerPresentIn->whereHas('user',function ($query) use ($exAdminFilter) {
                    $query->where('name', 'like', '%'.$exAdminFilter['name'].'%');
                });
            }
            if(!empty($exAdminFilter['department_id'])){
                $whereHas[] =['player',function ($query) use ($exAdminFilter) {
                    $query->where('department_id', $exAdminFilter['department_id']);
                }];
                $playerPresentIn->whereHas('user',function ($query) use ($exAdminFilter) {
                    $query->where('department_id', $exAdminFilter['department_id']);
                });
            }

            $playerPresentOut = PlayerPresentRecord::query();

            foreach($whereHas as $has){
                $playerRechargeRecord->whereHas(...$has);
                $playerPresentOut->whereHas(...$has);
            }

            //统计卡
            $rechargeModel = $playerRechargeRecord->where($where)->where('status', PlayerRechargeRecord::STATUS_RECHARGED_SUCCESS)
                ->selectRaw('
                    sum(point) as total_point,
                    sum(money) as total_money
                ')->first()->toArray();

            $totalPresentOut = $playerPresentOut->where($where)->selectRaw('
                    sum(IF(type = ' . PlayerPresentRecord::TYPE_IN . ', amount,0)) as total_in
                ')->first()->toArray();

            $totalPresentIn = $playerPresentIn->where($where)->selectRaw('
                    sum(IF(type = ' . PlayerPresentRecord::TYPE_OUT . ', amount,0)) as total_out
                ')->first()->toArray();

            $totalData = [
                'total_point' => $rechargeModel['total_point'],
                'total_in' => $totalPresentOut['total_in'],
                'total_out' => $totalPresentIn['total_out']
            ];

            $layout = Layout::create();
            $layout->row(function (Row $row) use ($totalData) {
                $row->gutter([10, 0]);
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()->title(admin_trans('player_extend.fields.recharge_amount'))->value(!empty($totalData['total_point']) ? floatval($totalData['total_point']) : 0)->style([
                            'font-size' => '15px',
                            'text-align' => 'center'
                        ])->valueStyle([
                            'font-size' => '15px',
                            'text-align' => 'center'
                        ]), 8),
                        Divider::create()->type('vertical')->style(['height' => '3em']),
                        Row::create()->column(Statistic::create()->title(admin_trans('player_extend.fields.present_out_amount'))->value(!empty($totalData['total_out']) ? floatval($totalData['total_out']) : 0)->style([
                            'font-size' => '15px',
                            'text-align' => 'center'
                        ])->valueStyle([
                            'font-size' => '15px',
                            'text-align' => 'center'
                        ]), 8),
                        Divider::create()->type('vertical')->style(['height' => '3em']),
                        Row::create()->column(Statistic::create()->title(admin_trans('player_extend.fields.present_in_amount'))->value(!empty($totalData['total_in']) ? floatval($totalData['total_in']) : 0)->style([
                            'font-size' => '15px',
                            'text-align' => 'center'
                        ])->valueStyle([
                            'font-size' => '15px',
                            'text-align' => 'center'
                        ]), 8),
                    ])->bodyStyle([
                        'display' => 'flex',
                        'align-items' => 'center',
                        'height' => '72px'
                    ])->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px'])
                    , 8);
            })->style(['background' => '#fff']);
            $grid->header($layout);

            $grid->column('uuid', admin_trans('player.fields.uuid'))
                ->display(function ($val, Player $data) {
                    return Html::create()->content([
                        Html::div()->content($val),
                        $data->is_test == 1 ? Tag::create(admin_trans('player.fields.is_test'))->color('red') : ''
                    ]);
                })
                ->align('center')->filter(
                    FilterColumn::like()->text('uuid')
                );
            $grid->column('phone', admin_trans('player.fields.phone'))->display(function ($val, Player $data) {
                $image = $data->avatar ? Avatar::create()->src(is_numeric($data->avatar) ? config('def_avatar.' . $data->avatar) : $data->avatar) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($val),
                ]);
            })->align('center')->filter(
                FilterColumn::like()->text('phone')
            );
            $grid->column('name', admin_trans('player.fields.name'))->align('center')->filter(
                FilterColumn::like()->text('name')
            );
            $grid->column('player.channel.name', admin_trans('player.fields.department_id'))->display(function (
                $val,
                Player $data
            ) {
                return $data->channel->name;
            })->width('150px')->align('center');
            $grid->column('player_tag', admin_trans('player.fields.player_tag'))
                ->display(function ($value) {
                    return $this->handleTagIds($value);
                })
                ->editable(
                    Editable::checkboxTag()
                        ->options($this->getPlayerTagOptionsFilter())
                )->width('10%');
            $grid->column('is_coin', admin_trans('player.fields.type'))->display(function () {
                return Tag::create(admin_trans('player.coin_merchant'))
                    ->color('#3b5999');
            })->align('center');
            $grid->column('status_transfer', admin_trans('player.fields.status_transfer'))->display(function ($val) {
                return Tag::create(admin_trans('admin.open'))->color($val == 1 ? 'blue' : 'red');
            })->align('center');
            $grid->column('player_extend.coin_recharge_amount',
                admin_trans('player_extend.fields.recharge_amount'))->display(function ($val, Player $data) use (
                $searchTime
            ) {
                $playerRechargeRecord = $data->player_recharge_record->where('status',
                    PlayerRechargeRecord::STATUS_RECHARGED_SUCCESS);
                if ($playerRechargeRecord->isEmpty()) {
                    return 0;
                }
                $playerRechargeRecord->toQuery();
                if (!empty($searchTime[0])) {
                    $playerRechargeRecord = $playerRechargeRecord->where('created_at', '>=', $searchTime[0]);
                }
                if (!empty($searchTime[1])) {
                    $playerRechargeRecord = $playerRechargeRecord->where('created_at', '<=', $searchTime[1]);
                }
                return $playerRechargeRecord->sum('point');
            })->align('center');
            $grid->column('player_extend.coin_money',
                admin_trans('player.wallet.money'))->display(function ($val, Player $data) use (
                $searchTime
            ) {
                $playerRechargeRecord = $data->player_recharge_record->where('status',
                    PlayerRechargeRecord::STATUS_RECHARGED_SUCCESS);
                if ($playerRechargeRecord->isEmpty()) {
                    return 0;
                }
                $playerRechargeRecord->toQuery();
                if (!empty($searchTime[0])) {
                    $playerRechargeRecord = $playerRechargeRecord->where('created_at', '>=', $searchTime[0]);
                }
                if (!empty($searchTime[1])) {
                    $playerRechargeRecord = $playerRechargeRecord->where('created_at', '<=', $searchTime[1]);
                }
                return $playerRechargeRecord->sum('money')."({$data->channel->currency})";
            })->align('center');
            $grid->column('player_extend.present_out_amount',
                admin_trans('player_extend.fields.present_out'))->display(function ($val, Player $data) use ($searchTime
            ) {
                $presentOutRecord = $data->present_out->where('type', PlayerPresentRecord::TYPE_OUT);
                if ($presentOutRecord->isEmpty()) {
                    return 0;
                }
                $presentOutRecord = $presentOutRecord->toQuery();
                if (!empty($searchTime[0])) {
                    $presentOutRecord = $presentOutRecord->where('created_at', '>=', $searchTime[0]);
                }
                if (!empty($searchTime[1])) {
                    $presentOutRecord = $presentOutRecord->where('created_at', '<=', $searchTime[1]);
                }
                return $presentOutRecord->sum('amount');
            })->align('center');
            $grid->column('player_extend.present_in_amount',
                admin_trans('player_extend.fields.present_in'))->display(function ($val, Player $data) use ($searchTime
            ) {
                $presentInRecord = $data->present_in->where('type', PlayerPresentRecord::TYPE_IN);
                if ($presentInRecord->isEmpty()) {
                    return 0;
                }
                $presentInRecord = $presentInRecord->toQuery();
                if (!empty($searchTime[0])) {
                    $presentInRecord = $presentInRecord->where('created_at', '>=', $searchTime[0]);
                }
                if (!empty($searchTime[1])) {
                    $presentInRecord = $presentInRecord->where('created_at', '<=', $searchTime[1]);
                }
                return $presentInRecord->sum('amount');
            })->align('center');
            $grid->column('machine_wallet.money',
                admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))->display(function (
                $val,
                Player $data
            ) {
                return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])->modal([
                    $this,
                    'playerRecord'
                ], ['id' => $data->id])->width('85%')->title($data->name . ' ' . $data->uuid);
            })->align('center');
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('phone')->placeholder(admin_trans('player.fields.phone'));
                $filter->like()->text('uuid')->placeholder(admin_trans('player.fields.uuid'));
                $filter->like()->text('name')->placeholder(admin_trans('player.fields.name'));
                $filter->eq()->select('department_id')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.department_id'))
                    ->remoteOptions(admin_url(['addons-webman-controller-ChannelController', 'getDepartmentOptions']));
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });

            $grid->actions(function (Actions $actions, Player $data){
                $actions->edit()->modal($this->form())->width('60%');
                $actions->hideDel();
                $dropdown = $actions->dropdown();

                $dropdown->item(admin_trans('player.coin_recharge'), 'far fa-money-bill-alt')
                    ->modal($this->coinRecharge($data->id,
                        $data->currency))->title(admin_trans('player.coin_recharge_title', '',
                        ['{uuid}' => $data->uuid]));

                $dropdown->item(admin_trans('player.coin_artificial_withdraw'), 'far fa-money-bill-alt')
                    ->modal($this->coinWithdraw($data->id))->title(admin_trans('player.coin_artificial_withdraw', '',
                        ['{uuid}' => $data->uuid]));
                $actions->hideEdit();

            });

            $grid->hideDelete();
            $grid->expandFilter(false);
            $grid->hideAdd();
            $grid->hideSelection();
            $grid->hideTrashed();
        });
    }

    /**
     * 币商充值
     * @auth true
     * @param $id
     * @param $currency
     * @return Form
     */
    public function coinRecharge($id, $currency): Form
    {
        return Form::create([], function (Form $form) use ($id, $currency) {
            $select = $form->select('currency')
                ->options(plugin()->webman->config('currency'))
                ->value($currency)
                ->disabled();
            $form->popItem();
            $form->row(function (Form $form) use ($select) {
                $form->number('money')
                    ->placeholder(admin_trans('player.coin_recharge_money'))
                    ->addonAfter($select)
                    ->min(1)
                    ->max(100000000)
                    ->precision(2)
                    ->required()
                    ->span(13)
                    ->style(['width' => '101%']);
                $form->number('point')
                    ->placeholder(admin_trans('player.coin_recharge_point'))
                    ->min(1)
                    ->max(100000000)
                    ->precision(2)
                    ->required()
                    ->span(11)
                    ->style(['width' => '100%']);
            })->style(['width' => '84%', 'margin' => '0px 8%']);
            $form->textarea('remark')
                ->maxlength(250)
                ->showCount()
                ->rows(4)
                ->style(['width' => '84%', 'margin' => '0 auto']);
            $form->saving(function (Form $form) use ($id) {
                /** @var Player $player */
                $player = Player::where('id', $id)->whereNull('deleted_at')->first();
                if (empty($player)) {
                    return message_error(admin_trans('player.not_fount'));
                }
                if ($player->status == 0) {
                    return message_error(admin_trans('player.disable'));
                }
                DB::beginTransaction();
                try {
                    // ✅ 步骤 1: 获取 Redis 分布式锁
                    $lockKey = "player:balance:lock:{$player->id}";
                    $lock = \support\Redis::set($lockKey, 1, ['NX', 'EX' => 10]);
                    if (!$lock) {
                        return message_error('操作繁忙，请稍后重试');
                    }

                    try {
                        // ✅ 步骤 2: 从 Redis 读取当前余额（唯一可信源）
                        $beforeGameAmount = WalletService::getBalance($player->id);

                        // 生成订单
                        $playerRechargeRecord = new  PlayerRechargeRecord();
                        $playerRechargeRecord->player_id = $id;
                        $playerRechargeRecord->talk_user_id = $player->talk_user_id;
                        $playerRechargeRecord->department_id = $player->department_id;
                        $playerRechargeRecord->tradeno = createOrderNo();
                        $playerRechargeRecord->player_name = $player->name ?? '';
                        $playerRechargeRecord->player_phone = $player->phone ?? '';
                        $playerRechargeRecord->money = $form->input('money')??0;
                        $playerRechargeRecord->inmoney = $form->input('money')??0;
                        $playerRechargeRecord->currency = $form->input('currency');
                        $playerRechargeRecord->type = PlayerRechargeRecord::TYPE_BUSINESS;
                        $playerRechargeRecord->point = $form->input('point');
                        $playerRechargeRecord->status = PlayerRechargeRecord::STATUS_RECHARGED_SUCCESS;
                        $playerRechargeRecord->remark = $form->input('remark');
                        $playerRechargeRecord->finish_time = date('Y-m-d H:i:s');
                        $playerRechargeRecord->user_id = Admin::id() ?? 0;
                        $playerRechargeRecord->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : '';
                        $playerRechargeRecord->save();

                        $rechargeAmount = $playerRechargeRecord->point;

                        // ✅ 步骤 3: 使用 WalletService 原子性增加余额（自动同步数据库）
                        $newBalance = \addons\webman\service\WalletService::atomicIncrement($player->id, $rechargeAmount);

                        // ✅ WalletService 已自动同步数据库，无需手动同步
                        $player->player_extend->recharge_amount = bcadd($player->player_extend->recharge_amount,
                            $playerRechargeRecord->point, 2);
                        $player->player_extend->coin_recharge_amount = bcadd($player->player_extend->coin_recharge_amount,
                            $playerRechargeRecord->point, 2);
                        $player->push();

                        //寫入金流明細
                        $playerDeliveryRecord = new PlayerDeliveryRecord;
                        $playerDeliveryRecord->player_id = $playerRechargeRecord->player_id;
                        $playerDeliveryRecord->department_id = $playerRechargeRecord->department_id;
                        $playerDeliveryRecord->target = $playerRechargeRecord->getTable();
                        $playerDeliveryRecord->target_id = $playerRechargeRecord->id;
                        $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_RECHARGE;
                        $playerDeliveryRecord->source = 'coin_recharge';
                        $playerDeliveryRecord->amount = $playerRechargeRecord->point;
                        $playerDeliveryRecord->amount_before = $beforeGameAmount;
                        $playerDeliveryRecord->amount_after = $newBalance;  // ✅ 使用 Redis 计算的新值
                        $playerDeliveryRecord->tradeno = $playerRechargeRecord->tradeno ?? '';
                        $playerDeliveryRecord->remark = $playerRechargeRecord->remark ?? '';
                        $playerDeliveryRecord->save();

                        $tradeno = date('YmdHis') . rand(10000, 99999);
                        $playerMoneyEditLog = new PlayerMoneyEditLog;
                        $playerMoneyEditLog->player_id = $player->id;
                        $playerMoneyEditLog->department_id = $player->department_id;
                        $playerMoneyEditLog->type = PlayerMoneyEditLog::TYPE_INCREASE;
                        $playerMoneyEditLog->action = PlayerMoneyEditLog::COIN_RECHARGE;
                        $playerMoneyEditLog->tradeno = $tradeno;
                        $playerMoneyEditLog->currency = $player->currency;
                        $playerMoneyEditLog->money = $playerRechargeRecord->point;
                        $playerMoneyEditLog->inmoney = $playerRechargeRecord->inmoney;
                        $playerMoneyEditLog->remark = $form->input('remark') ?? '';
                        $playerMoneyEditLog->user_id = Admin::id() ?? 0;
                        $playerMoneyEditLog->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : admin_trans('message.system_automatic');
                        $playerMoneyEditLog->origin_money = $beforeGameAmount;
                        $playerMoneyEditLog->after_money = $newBalance;  // ✅ 使用 Redis 计算的新值
                        $playerMoneyEditLog->save();

                        DB::commit();
                    } finally {
                        // ✅ 释放 Redis 锁
                        \support\Redis::del($lockKey);
                    }
                } catch (\Exception $e) {
                    DB::rollBack();
                    Log::error('[Coin Recharge] Failed', [
                        'player_id' => $player->id ?? 0,
                        'error' => $e->getMessage(),
                    ]);
                    return message_error(admin_trans('player.coin_recharge_error'));
                }
                return message_success(admin_trans('player.coin_recharge_success'));
            });
        });
    }

    /**
     * 币商提现
     * @auth true
     * @param $id
     * @return Form
     */
    public function coinWithdraw($id): Form
    {
        return Form::create(new $this->model, function (Form $form) use ($id) {
            $form->number('point', admin_trans('player_withdraw_record.fields.point'))
                ->min(0)
                ->max(100000000)
                ->precision(2)
                ->style(['width' => '100%'])
                ->required();
            $form->number('money', admin_trans('player_withdraw_record.fields.money'))
                ->min(0)
                ->max(100000000)
                ->precision(2)
                ->style(['width' => '100%']);
            $form->textarea('remark', admin_trans('player_withdraw_record.fields.remark'))->maxlength(255)
                ->bindAttr('rows', 4)
                ->required();
            $form->layout('vertical');
            $form->saving(function (Form $form) use ($id) {
                /** @var Player $player */
                $player = Player::where('id', $id)->whereNull('deleted_at')->first();
                if (empty($player)) {
                    return message_error(admin_trans('player.not_fount'));
                }
                if ($player->status == 0) {
                    return message_error(admin_trans('player.disable'));
                }
                // ✅ 从 Redis 读取实时余额进行检查
                if (WalletService::getBalance($player->id) < $form->input('point')) {
                    return message_error(admin_trans('player.insufficient_balance'));
                }
                DB::beginTransaction();
                try {
                    // ✅ 从 Redis 读取提现前余额
                    $beforeGameAmount = \addons\webman\service\WalletService::getBalance($player->id);

                    // 生成订单
                    $playerWithdrawRecord = new PlayerWithdrawRecord();
                    $playerWithdrawRecord->player_id = $player->id;
                    $playerWithdrawRecord->talk_user_id = $player->talk_user_id;
                    $playerWithdrawRecord->department_id = $player->department_id;
                    $playerWithdrawRecord->tradeno = createOrderNo();
                    $playerWithdrawRecord->player_name = $player->name ?? '';
                    $playerWithdrawRecord->player_phone = $player->phone ?? '';
                    $playerWithdrawRecord->money = $form->input('money') ?? 0;
                    $playerWithdrawRecord->point = $form->input('point') ?? 0;
                    $playerWithdrawRecord->fee = 0;
                    $playerWithdrawRecord->inmoney = bcsub($playerWithdrawRecord->money, $playerWithdrawRecord->fee,
                        2); // 实际提现金额
                    $playerWithdrawRecord->type = PlayerWithdrawRecord::TYPE_COIN;
                    $playerWithdrawRecord->bank_type = ChannelRechargeMethod::TYPE_COIN;
                    $playerWithdrawRecord->status = PlayerWithdrawRecord::STATUS_SUCCESS;
                    $playerWithdrawRecord->finish_time = date('Y-m-d H:i:s');
                    $playerWithdrawRecord->remark = $form->input('remark') ?? '';
                    $playerWithdrawRecord->user_id = Admin::id() ?? 0;
                    $playerWithdrawRecord->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : admin_trans('message.system_automatic');
                    $playerWithdrawRecord->save();

                    // ✅ 使用 WalletService 原子扣款
                    $afterGameAmount = \addons\webman\service\WalletService::deduct($player->id, $playerWithdrawRecord->point);

                    // 更新玩家统计
                    $player->player_extend->withdraw_amount = bcadd($player->player_extend->withdraw_amount,
                        $playerWithdrawRecord->point, 2);
                    $player->push();
                    //寫入金流明細
                    $playerDeliveryRecord = new PlayerDeliveryRecord;
                    $playerDeliveryRecord->player_id = $playerWithdrawRecord->player_id;
                    $playerDeliveryRecord->department_id = $playerWithdrawRecord->department_id;
                    $playerDeliveryRecord->target = $playerWithdrawRecord->getTable();
                    $playerDeliveryRecord->target_id = $playerWithdrawRecord->id;
                    $playerDeliveryRecord->type = PlayerDeliveryRecord::TYPE_WITHDRAWAL;
                    $playerDeliveryRecord->withdraw_status = $playerWithdrawRecord->status;
                    $playerDeliveryRecord->source = 'artificial_withdrawal';
                    $playerDeliveryRecord->amount = $playerWithdrawRecord->point;
                    $playerDeliveryRecord->amount_before = $beforeGameAmount;
                    $playerDeliveryRecord->amount_after = $afterGameAmount;  // ✅ 使用返回值
                    $playerDeliveryRecord->tradeno = $playerWithdrawRecord->tradeno ?? '';
                    $playerDeliveryRecord->remark = $playerWithdrawRecord->remark ?? '';
                    $playerDeliveryRecord->save();
                    $tradeno = date('YmdHis') . rand(10000, 99999);

                    $playerMoneyEditLog = new PlayerMoneyEditLog;
                    $playerMoneyEditLog->player_id = $player->id;
                    $playerMoneyEditLog->department_id = $player->department_id;
                    $playerMoneyEditLog->type = PlayerMoneyEditLog::TYPE_DEDUCT;
                    $playerMoneyEditLog->action = PlayerMoneyEditLog::COIN_WITHDRAWAL;
                    $playerMoneyEditLog->tradeno = $tradeno;
                    $playerMoneyEditLog->currency = $player->currency;
                    $playerMoneyEditLog->money = $playerWithdrawRecord->point;
                    $playerMoneyEditLog->inmoney = bcsub($playerWithdrawRecord->money, $playerWithdrawRecord->fee, 2);
                    $playerMoneyEditLog->remark = $form->input('remark') ?? '';
                    $playerMoneyEditLog->user_id = Admin::id() ?? 0;
                    $playerMoneyEditLog->user_name = !empty(Admin::user()) ? Admin::user()->toArray()['username'] : admin_trans('message.system_automatic');
                    $playerMoneyEditLog->origin_money = $beforeGameAmount;
                    $playerMoneyEditLog->after_money = $afterGameAmount;  // ✅ 使用返回值
                    $playerMoneyEditLog->save();
                    DB::commit();
                } catch (\Exception $e) {
                    DB::rollBack();
                    return message_error(admin_trans('player.artificial_withdrawal_error'));
                }
                return message_success(admin_trans('player.artificial_withdrawal_success'));
            });
        });
    }

    /**
     * 清理测试数据
     * @return Msg
     */
    public function clearTest(): Msg
    {
        try {
            DB::beginTransaction();
            $testPlayerIds = Player::query()
                ->where('is_test', 1)
                ->withTrashed()
                ->pluck('id')
                ->toArray();
            if (!empty($testPlayerIdsArray)) {
                // 更新扩展数据
                PlayerExtend::query()
                    ->whereIn('id', $testPlayerIds)
                    ->update([
                        'recharge_amount' => 0,
                        'withdraw_amount' => 0,
                        'present_in_amount' => 0,
                        'present_out_amount' => 0,
                        'third_recharge_amount' => 0,
                        'third_withdraw_amount' => 0,
                        'coin_recharge_amount' => 0,
                    ]);
                // 清理玩家游戏记录
                PlayerGameRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 每局游戏记录
                PlayerGameLog::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 玩家gift数据
                PlayerGiftRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家彩金
                PlayerLotteryRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家赠点
                PlayerPresentRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家充值
                PlayerRechargeRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家充值
                PlayerWithdrawRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家推广
                PromoterProfitGameRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->orWhereIn('promoter_player_id', $testPlayerIds)
                    ->forceDelete();
                PromoterProfitRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->orWhereIn('promoter_player_id', $testPlayerIds)
                    ->orWhereIn('source_player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家下分
                PlayerWashRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家保留
                MachineKeepingLog::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家踢出
                MachineKickLog::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家消息
                Notice::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家短信
                PhoneSmsLog::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家活动领取
                PlayerActivityPhaseRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家活动记录
                PlayerActivityRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
                // 清理玩家活动账变
                PlayerDeliveryRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->whereIn('type', [
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_ADD, // (管理后台)加点
                        PlayerDeliveryRecord::TYPE_PRESENT_IN,
                        PlayerDeliveryRecord::TYPE_PRESENT_OUT,
                        PlayerDeliveryRecord::TYPE_MACHINE_UP,
                        PlayerDeliveryRecord::TYPE_MACHINE_DOWN,
                        PlayerDeliveryRecord::TYPE_RECHARGE,
                        PlayerDeliveryRecord::TYPE_WITHDRAWAL,
                        PlayerDeliveryRecord::TYPE_MODIFIED_AMOUNT_DEDUCT,
                        PlayerDeliveryRecord::TYPE_WITHDRAWAL_BACK,
                        PlayerDeliveryRecord::TYPE_ACTIVITY_BONUS,
                        PlayerDeliveryRecord::TYPE_LOTTERY_TICKET_REWARD, // ⭐ 摸奖券奖励
                        PlayerDeliveryRecord::TYPE_RED_PACKET_REWARD,
                        PlayerDeliveryRecord::TYPE_SPIN_REWARD,
                        PlayerDeliveryRecord::TYPE_REGISTER_PRESENT,
                        PlayerDeliveryRecord::TYPE_PROFIT,
                        PlayerDeliveryRecord::TYPE_LOTTERY,
                    ])
                    ->forceDelete();
                // 清理渠道财务数据
                ChannelFinancialRecord::query()
                    ->whereIn('player_id', $testPlayerIds)
                    ->forceDelete();
            }
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            return message_error(admin_trans('player.action_error'));
        }

        return message_success(admin_trans('player.action_success'));
    }

    /**
     * 玩家详情
     * @param $player_id
     * @return Detail
     */
    public function playerInfo(int $player_id): Detail
    {
        $player = Player::find($player_id);

        return Detail::create($player, function (Detail $detail) {
            $detail->item('phone', admin_trans('player.fields.phone'));
            $detail->item('uuid', admin_trans('player.fields.uuid'));
            $detail->item('name', admin_trans('player.fields.name'));
            $detail->item('vipLevel.name', admin_trans('player.fields.vip_level'))
                ->display(function ($value) {
                    $content = Tag::create($value ?? '--')->color('purple');
                    return Html::create()->content([$content])->style(['display' => 'flex', 'flex-direction' => 'column', 'align-items' => 'center']);
                });
            $detail->item('vipLevel.children_cashback_ratio', admin_trans('vip_level.fields.children_cashback_ratio'))
                ->display(function ($value) {
                    return floatval($value) . ' %';
                });
            $detail->item('recommend_player.name', admin_trans('player.fields.recommend_promoter_name'))
                ->display(function ($value, Player $data) {
                    if (empty($data->recommend_player)) {
                        return '--';
                    }

                    return Html::create(Str::of($value)->limit(20, ' (...)'))
                        ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
                        ->modal([$this, 'playerInfo'], ['player_id' => $data->recommend_player->id])
                        ->width('60%')->title(admin_trans('player.fields.phone') . ':' . $data->recommend_player->phone);
                });
            $detail->item('address', admin_trans('player_extend.fields.address'));
            $detail->item('line', admin_trans('player_extend.fields.line'));
            $detail->item('email', admin_trans('player_extend.fields.email'));
            $detail->item('created_at', admin_trans('player.fields.created_at'))
                ->display(function ($value) {
                    return date('Y-m-d H:i:s', strtotime($value));
                });
            $detail->item('the_last_player_login_record.created_at', admin_trans('player.fields.player_login_record'))
                ->display(function ($value) {
                    return $value ? date('Y-m-d H:i:s', strtotime($value)) : '';
                });
            // $detail->item('machine_wallet.money', admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))
            //     ->display(function ($val, Player $data) {
            //         return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])
            //             ->modal([$this, 'playerRecord'], ['id' => $data->id])->width('70%')->title($data->name . ' ' . $data->uuid);
            //     });
            // $detail->item('id', admin_trans('player.title'))
            //     ->display(function ($value) {
            //         return Html::create(admin_trans('machine_operation_log.view'))
            //             ->style(['cursor' => 'pointer', 'color' => 'rgb(24, 144, 255)'])
            //             ->modal([$this, 'promoterPlayers'], ['id' => $value])
            //             ->width('80%')->title(admin_trans('player.title'));
            //     });
        })->bordered();
    }

    /**
     * 直系玩家
     * @param $id
     * @return Grid
     */
    public function promoterPlayers($id): Grid
    {
        return Grid::create(new $this->model(), function (Grid $grid) use ($id) {
            $grid->title(admin_trans('player.title'));
            $requestFilter = Request::input('ex_admin_filter', []);
            $grid->model()->where('recommend_id', $id)->orderBy('created_at', 'desc');
            if (!empty($requestFilter['search_type'])) {
                $grid->model()->where('is_coin', $requestFilter['search_type']);
            }
            if (!empty($requestFilter['created_at_start'])) {
                $grid->model()->where('created_at', '>=', $requestFilter['created_at_start']);
            }
            if (!empty($requestFilter['created_at_end'])) {
                $grid->model()->where('created_at', '<=', $requestFilter['created_at_end']);
            }
            $grid->autoHeight();
            $grid->bordered();
            $grid->column('id', admin_trans('player.fields.id'))->ellipsis(true)->align('center')->fixed(true);
            $grid->column('phone', admin_trans('player.fields.phone'))->display(function ($val, Player $data) {
                $image = $data->avatar ? Avatar::create()->src(is_numeric($data->avatar) ? config('def_avatar.' . $data->avatar) : $data->avatar) : Avatar::create()->icon(Icon::create('UserOutlined'));
                return Html::create()->content([
                    $image,
                    Html::div()->content($val),
                ]);
            })->ellipsis(true)->fixed(true)->align('center')->filter(
                FilterColumn::like()->text('phone')
            );
            $grid->column('name', admin_trans('player.fields.name'))->ellipsis(true)->align('center')->fixed(true);
            $grid->column('uuid', admin_trans('player.fields.uuid'))->ellipsis(true)->align('center');
            $grid->column('player_extend.email', admin_trans('player_extend.fields.email'))->align('center');
            $grid->column('type', admin_trans('player.fields.type'))->display(function ($val, Player $data) {
                $tags[] = Tag::create(admin_trans('player.player'))->color('green');
                if ($data->is_coin == 1) {
                    $tags[] = Tag::create(admin_trans('player.coin_merchant'))->color('#3b5999');
                }
                if ($data->is_promoter == 1) {
                    $tags[] = Tag::create(admin_trans('player.promoter'))->color('purple');
                }
                return Html::create()->content($tags)->style(['display' => 'inline-flex', 'text-align' => 'center']);
            })->ellipsis(true)->width(200)->align('center');
            $grid->column('status', admin_trans('player.fields.status'))->display(function ($val) {
                return Tag::create(admin_trans('public_msg.status.' . $val))->color($val == 0 ? 'orange' : 'cyan');
            })->align('center')->ellipsis(true);
            $grid->column('machine_wallet.money',
                admin_trans('player_platform_cash.platform_name.' . PlayerPlatformCash::PLATFORM_SELF))->display(function (
                $val,
                Player $data
            ) {
                return Tag::create($val)->color('orange')->style(['cursor' => 'pointer'])->modal([
                    $this,
                    'playerRecord'
                ], ['id' => $data->id])->width('70%')->title($data->name . ' ' . $data->uuid);
            })->ellipsis(true)->align('center');
            $grid->column('created_at', admin_trans('player.fields.created_at'))->display(function (
                $val,
            ) {
                return Html::create()->content([
                    Html::div()->content(date('Y-m-d H:i:s', strtotime($val))),
                ]);
            })->ellipsis(true)->align('center');
            $grid->column('the_last_player_login_record.created_at',
                admin_trans('player.fields.player_login_record'))->display(function ($val, Player $data) {
                return Html::create()->content([
                    Html::div()->content($val ? date('Y-m-d H:i:s', strtotime($val)) : ''),
                ]);
            })->ellipsis(true)->align('center');
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('phone')->placeholder(admin_trans('player.fields.phone'));
                $filter->like()->text('uuid')->placeholder(admin_trans('player.fields.uuid'));
                $filter->like()->text('name')->placeholder(admin_trans('player.fields.name'));
                $filter->like()->text('player_extend.email')->placeholder(admin_trans('player_extend.fields.email'));
                $filter->select('search_type')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('player.fields.type'))
                    ->options([
                        0 => admin_trans('player.player'),
                        1 => admin_trans('player.coin_merchant'),
                    ]);
                $filter->form()->hidden('created_at_start');
                $filter->form()->hidden('created_at_end');
                $filter->form()->dateTimeRange('created_at_start', 'created_at_end', '')->placeholder([
                    admin_trans('public_msg.created_at_start'),
                    admin_trans('public_msg.created_at_end')
                ]);
            });
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->hideTrashed();
            $grid->actions(function (Actions $actions) {
                $actions->hideDel();
            });
        });
    }

    /**
     * 第三方游戏平台账号列表
     * @auth true
     * @param int $playerId 玩家ID
     * @return Grid
     */
    public function platformAccountList(int $playerId = 0): Grid
    {
        return Grid::create(new PlayerGamePlatform(), function (Grid $grid) use ($playerId) {
            $grid->title(admin_trans('player_platform_account.title'));
            $grid->autoHeight();
            $grid->bordered(true);

            // 关联查询玩家信息和游戏平台信息
            $grid->model()->with(['player', 'gamePlatform'])->orderBy('platform_id', 'asc');

            // 如果指定了玩家ID，只显示该玩家的账号
            if ($playerId > 0) {
                $grid->model()->where('player_id', $playerId);
            }

            // 筛选处理
            $exAdminFilter = Request::input('ex_admin_filter', []);

            // 平台ID筛选
            if (!empty($exAdminFilter['platform_id'])) {
                $grid->model()->where('platform_id', $exAdminFilter['platform_id']);
            }

            // 状态筛选
            if (isset($exAdminFilter['status']) && $exAdminFilter['status'] !== '') {
                $grid->model()->where('status', $exAdminFilter['status']);
            }

            // 定义列
            $grid->column('id', 'ID')->width(80)->align('center')->sortable();

            $grid->column('gamePlatform.name', admin_trans('player_platform_account.fields.platform_name'))
                ->display(function ($val, PlayerGamePlatform $data) {
                    $color = '#1890ff';
                    return Tag::create($val ?: admin_trans('player_platform_account.unknown_platform'))->color($color);
                })
                ->width(150)->align('center');

            $grid->column('player_code', admin_trans('player_platform_account.fields.player_code'))
                ->width(150)->align('center')->copy();

            $grid->column('player_name', admin_trans('player_platform_account.fields.player_name'))
                ->width(150)->align('center');

            $grid->column('status', admin_trans('player_platform_account.fields.status'))
                ->display(function ($val) {
                    return match ($val) {
                        0 => Tag::create(admin_trans('player_platform_account.status.locked'))->color('red'),
                        1 => Tag::create(admin_trans('player_platform_account.status.normal'))->color('green'),
                        default => Tag::create(admin_trans('player_platform_account.status.unknown'))->color('default'),
                    };
                })
                ->width(100)->align('center');

            $grid->column('created_at', admin_trans('player_platform_account.fields.created_at'))
                ->width(160)->align('center')->sortable();

            // 筛选器
            $grid->filter(function (Filter $filter) use ($playerId) {
                // 游戏平台筛选（始终显示，可以筛选特定玩家在特定平台的账号）
                $filter->eq()->select('platform_id')
                    ->placeholder(admin_trans('player_platform_account.fields.platform_name'))
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->remoteOptions(admin_url([
                        'addons-webman-controller-GamePlatformController',
                        'getGamePlatformOptions'
                    ]));

                $filter->eq()->select('status')
                    ->placeholder(admin_trans('player_platform_account.fields.status'))
                    ->options([
                        1 => admin_trans('player_platform_account.status.normal'),
                        0 => admin_trans('player_platform_account.status.locked'),
                    ])
                    ->style(['width' => '150px']);
            });

            $grid->hideAction();
            $grid->hideDelete();
            $grid->hideSelection();
            $grid->hideAdd();
            $grid->expandFilter(false);
        });
    }

    /**
     * 获取代理商列表（按渠道筛选）
     * @auth true
     * @return Response
     */
    public function getAgentOptions(): Response
    {
        $request = Request::input();
        $data = $request['data'] ?? [];
        $departmentId = $request['value'] ?? $data['department_id'] ?? '';
        $optionsField = $request['optionsField'] ?? 'agent_admin_id';

        if (empty($departmentId)) {
            return Response::success([$optionsField => []]);
        }

        $adminUserModel = plugin()->webman->config('database.user_model');
        $agents = $adminUserModel::query()
            ->where('type', AdminUser::TYPE_AGENT)
            ->where('department_id', $departmentId)
            ->where('status', 1)
            ->orderBy('id', 'asc')
            ->get(['id', 'username', 'nickname']);

        $options = [];
        foreach ($agents as $agent) {
            $options[] = [
                'value' => $agent->id,
                'label' => $agent->nickname ?: $agent->username ?: '代理商#' . $agent->id,
            ];
        }

        return Response::success([$optionsField => $options]);
    }

    /**
     * 获取店家列表（按代理商筛选）
     * @auth true
     * @return Response
     */
    public function getStoreOptions(): Response
    {
        $request = Request::input();
        $data = $request['data'] ?? [];
        $agentId = $request['value'] ?? $data['agent_admin_id'] ?? '';
        $optionsField = $request['optionsField'] ?? 'store_admin_id';

        if (empty($agentId)) {
            return Response::success([$optionsField => []]);
        }

        $adminUserModel = plugin()->webman->config('database.user_model');
        $stores = $adminUserModel::query()
            ->where('type', AdminUser::TYPE_STORE)
            ->where('parent_admin_id', $agentId)
            ->where('status', 1)
            ->orderBy('id', 'asc')
            ->get(['id', 'username', 'nickname']);

        $options = [];
        foreach ($stores as $store) {
            $options[] = [
                'value' => $store->id,
                'label' => $store->nickname ?: $store->username ?: '店家#' . $store->id,
            ];
        }

        return Response::success([$optionsField => $options]);
    }

    /**
     * 獲取上級會員名單（按門店篩選）
     * @return Response
     */
    public function getParentOptions(): Response
    {
        $request = Request::input();
        $data = $request['data'] ?? [];
        $storeId = (int) ($request['value'] ?? $data['store_admin_id'] ?? 0);
        $optionsField = $request['optionsField'] ?? 'recommend_id';

        if ($storeId <= 0) {
            return Response::success([$optionsField => []]);
        }

        $players = Player::getParentTreeOptions(-1, $storeId, ($data['is_test'] ?? 0) == 1);
        $options = [];

        foreach ($players as $player) {
            $options[] = [
                'value' => $player['id'],
                'label' => $player['name'],
                'search_text' => $player['search_text']
            ];
        }

        return Response::success([$optionsField => $options]);
    }

    /**
     * 通过 API 获取机台状态
     *
     * @param Machine $machine 机台对象
     * @param string $lang 语言
     * @return object 返回一个包含机台状态的对象
     */
    private function getMachineStatusViaApi(Machine $machine, string $lang = 'zh_CN')
    {
        try {
            $result = \app\service\MachineApiService::getMachineStatus($machine->id, $lang);

            // 将 API 返回的数据转换为对象，模拟 MachineServices 的返回格式
            $status = new \stdClass();

            // 从 machine_info 中提取数据
            if (isset($result['machine_info'])) {
                foreach ($result['machine_info'] as $key => $value) {
                    $status->$key = $value;
                }
            }

            // 从 cache_data 中提取数据
            if (isset($result['cache_data'])) {
                foreach ($result['cache_data'] as $key => $value) {
                    // 移除前缀
                    $cleanKey = str_replace('machine_tcp_data_cache_' . $machine->id . '_', '', $key);
                    $status->$cleanKey = $value;
                }
            }

            return $status;
        } catch (\Exception $e) {
            \support\Log::error('Get machine status via API failed', [
                'machine_id' => $machine->id,
                'error' => $e->getMessage()
            ]);
            // 返回一个空对象，避免后续代码报错
            return new \stdClass();
        }
    }

    /**
     * 查看打码统计
     * @auth true
     * @param int $playerId
     */
    public function betStatistics(int $playerId)
    {
        // ✅ 准备翻译对象
        $trans = [
            'loading' => admin_trans('player.loading'),
            'today_bet' => admin_trans('player.today_bet'),
            'week_bet' => admin_trans('player.week_bet'),
            'month_bet' => admin_trans('player.month_bet'),
            'machine_bet' => admin_trans('player.machine_bet'),
            'game_bet' => admin_trans('player.game_bet'),
            'bet_amount_unit' => admin_trans('player.bet_amount_unit'),
            'bet_trend_15days' => admin_trans('player.bet_trend_15days'),
            'month_bet_distribution' => admin_trans('player.month_bet_distribution'),
            'load_failed' => admin_trans('player.load_failed'),
            'unknown_error' => admin_trans('common.unknown_error'),
        ];

        return \ExAdmin\ui\component\layout\Space::create()
            ->style(['width' => '100%', 'display' => 'block'])
            ->content(admin_view(plugin()->webman->getPath() . '/views/player_bet_statistics.vue')->attrs([
                'player-id' => $playerId,
                'trans' => $trans,  // ✅ 传递翻译对象
            ]));
    }

    /**
     * 获取玩家打码统计数据
     * @auth true
     * @param int $playerId
     * @return \support\Response
     */
    public function getBetStatisticsData(int $playerId): \support\Response
    {
        try {
            // 以每天 08:00 為業務日分界點（與 API 券領取邏輯一致）
            $now = time();
            $today8am = strtotime(date('Y-m-d') . ' 08:00:00');
            $isAfter8am = $now >= $today8am;
            $todayStatDate = $isAfter8am ? date('Y-m-d') : date('Y-m-d', strtotime('-1 day'));
            $statDateTs    = strtotime($todayStatDate);

            // 30s 快取，避免前端輪詢頻繁打 DB
            $cacheKey = "bet_stats_admin_player_{$playerId}_{$todayStatDate}";
            $cached   = \support\Cache::get($cacheKey);
            if ($cached !== null) {
                return jsonSuccessResponse('', $cached);
            }

            // 今日業務日時間範圍
            $todayStart = $todayStatDate . ' 08:00:00';
            $todayEnd   = date('Y-m-d', strtotime('+1 day', $statDateTs)) . ' 08:00:00';

            // 今日 machine：PlayerGameLog.chip_amount 時間範圍（與 API 一致）
            // withoutGlobalScope('dataAuth')：查特定 player_id 時不需要 department 過濾，
            // 否則管理員的資料權限 scope 會導致跨渠道玩家的打碼量顯示為 0
            $todayMachineAmount = (float) \addons\webman\model\PlayerGameLog::withoutGlobalScope('dataAuth')
                ->where('player_id', $playerId)
                ->where('created_at', '>=', $todayStart)
                ->where('created_at', '<',  $todayEnd)
                ->sum('chip_amount');

            // 今日 game：先查 PlayerBetStatistics daily，fallback PlayGameRecord（與 API 一致）
            $todayGameStat   = $this->playerBetStatistics::where('player_id', $playerId)
                ->where('stat_type', 'game')->where('dimension', 'daily')
                ->where('stat_date', $todayStatDate)->first();
            $todayGameAmount = $todayGameStat
                ? floatval($todayGameStat->bet_amount)
                : (float) \addons\webman\model\PlayGameRecord::withoutGlobalScope('dataAuth')
                    ->where('player_id', $playerId)
                    ->where('created_at', '>=', $todayStart)
                    ->where('created_at', '<',  $todayEnd)
                    ->sum('bet');

            // 本週：ISO 週內各業務日 daily 記錄加總 + 今日即時數據
            $dayOfWeek        = (int) date('N', $statDateTs); // 1=Mon ... 7=Sun
            $weekMonday       = date('Y-m-d', strtotime('-' . ($dayOfWeek - 1) . ' days', $statDateTs));
            $weekDates        = [];
            for ($i = 0; $i < 7; $i++) {
                $weekDates[] = date('Y-m-d', strtotime("+{$i} days", strtotime($weekMonday)));
            }
            $weekHistoryDates = array_values(array_diff($weekDates, [$todayStatDate]));
            $weekHistory      = $this->playerBetStatistics::where('player_id', $playerId)
                ->where('dimension', 'daily')->whereIn('stat_date', $weekHistoryDates)
                ->selectRaw('stat_type, SUM(bet_amount) as total')->groupBy('stat_type')
                ->pluck('total', 'stat_type');
            $weekMachineAmount = (float)($weekHistory['machine'] ?? 0) + $todayMachineAmount;
            $weekGameAmount    = (float)($weekHistory['game']    ?? 0) + $todayGameAmount;

            // 本月：當前業務月第一天至今日前的 daily 記錄加總 + 今日即時數據
            $monthStart   = date('Y-m-01', $statDateTs);
            $monthHistory = $this->playerBetStatistics::where('player_id', $playerId)
                ->where('dimension', 'daily')
                ->where('stat_date', '>=', $monthStart)
                ->where('stat_date', '<',  $todayStatDate)
                ->selectRaw('stat_type, SUM(bet_amount) as total')->groupBy('stat_type')
                ->pluck('total', 'stat_type');
            $monthMachineAmount = (float)($monthHistory['machine'] ?? 0) + $todayMachineAmount;
            $monthGameAmount    = (float)($monthHistory['game']    ?? 0) + $todayGameAmount;

            // 15天折線圖：今日用 DB 即時查詢，歷史從 player_bet_statistics 表讀取
            $dailyTrend = ['dates' => [], 'machine' => [], 'game' => []];

            $last15Days = [];
            for ($i = 14; $i >= 0; $i--) {
                $last15Days[] = date('Y-m-d', strtotime("-{$i} days", $statDateTs));
            }

            $historyDates = array_values(array_filter($last15Days, fn($date) => $date !== $todayStatDate));
            $historyData  = $this->playerBetStatistics::where('player_id', $playerId)
                ->where('dimension', 'daily')->whereIn('stat_date', $historyDates)
                ->get()->keyBy(fn($item) => $item->stat_date . '_' . $item->stat_type);

            foreach ($last15Days as $date) {
                $dailyTrend['dates'][] = date('m-d', strtotime($date));
                if ($date === $todayStatDate) {
                    $dailyTrend['machine'][] = $todayMachineAmount;
                    $dailyTrend['game'][]    = $todayGameAmount;
                } else {
                    $dailyTrend['machine'][] = isset($historyData[$date . '_machine']) ? floatval($historyData[$date . '_machine']->bet_amount) : 0;
                    $dailyTrend['game'][]    = isset($historyData[$date . '_game'])    ? floatval($historyData[$date . '_game']->bet_amount)    : 0;
                }
            }

            $result = [
                'today' => [
                    'machine' => $todayMachineAmount,
                    'game'    => $todayGameAmount,
                    'total'   => $todayMachineAmount + $todayGameAmount,
                ],
                'week' => [
                    'machine' => $weekMachineAmount,
                    'game'    => $weekGameAmount,
                    'total'   => $weekMachineAmount + $weekGameAmount,
                ],
                'month' => [
                    'machine' => $monthMachineAmount,
                    'game'    => $monthGameAmount,
                    'total'   => $monthMachineAmount + $monthGameAmount,
                ],
                'dailyTrend' => $dailyTrend,
            ];
            \support\Cache::set($cacheKey, $result, 30);
            return jsonSuccessResponse('', $result);
        } catch (\Exception $e) {
            return jsonFailResponse($e->getMessage());
        }
    }

}
