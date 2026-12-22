<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\AdminUser;
use addons\webman\model\Leaderboard;
use addons\webman\model\LeaderboardEntry;
use addons\webman\service\LeaderboardService;
use Carbon\Carbon;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\common\Icon;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\statistic\Statistic;
use ExAdmin\ui\component\grid\tabs\Tabs;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\component\layout\layout\Layout;
use ExAdmin\ui\component\layout\Row;
use ExAdmin\ui\support\Request;

/**
 * 排行榜
 */
class StoreLeaderboardController
{
    protected $model;
    protected $modelEntry;

    public function __construct()
    {
        $this->model = plugin()->webman->config('database.leaderboard_model');
        $this->modelEntry = plugin()->webman->config('database.leaderboard_entry_model');
    }

    /**
     * 主頁
     * @auth true
     * @return Card
     */
    public function index(): Card
    {
        return Card::create(
            Tabs::create()
                ->pane(admin_trans('leaderboard.tab_game_weekly'), self::list(Leaderboard::PERIOD_TYPE_WEEK))
                ->pane(admin_trans('leaderboard.tab_game_monthly'), self::list(Leaderboard::PERIOD_TYPE_MONTH))
                ->pane(admin_trans('leaderboard.tab_steel_ball_weekly'), self::list(Leaderboard::PERIOD_TYPE_WEEK, true))
                ->type('card')
                ->destroyInactiveTabPane()
        );
    }

    /**
     * 榜單列表
     * @auth true
     * @param int $periodType
     * @param bool $isSteelBall
     * @return Grid
     */
    public function list(int $periodType, bool $isSteelBall = false): Grid
    {
        $storeAdminIds = [Admin::user()->id];

        return Grid::create(new $this->model, function (Grid $grid) use ($periodType, $isSteelBall, $storeAdminIds) {
            $grid->title(admin_trans('leaderboard.title'));
            $grid->hideDelete();
            $grid->hideSelection();

            $exAdminFilter = Request::input('ex_admin_filter', []);

            if (! empty($exAdminFilter['settle_at_start'])) {
                $grid->model()->where('settle_at', '>=', $exAdminFilter['settle_at_start']);
            }

            if (! empty($exAdminFilter['settle_at_end'])) {
                $grid->model()->where('settle_at', '<=', $exAdminFilter['settle_at_end']);
            }

            if ($isSteelBall) {
                $grid->model()->where('code', 'like', 'steel_ball_%');
            } else {
                $grid->model()->where('code', 'not like', 'steel_ball_%');
            }

            $grid->model()
                ->where('period_type', $periodType)
                ->where('scope_type', 3)
                ->orderBy('start_at', 'desc')
                ->withSum([
                    'items as unclaimed_prize_total' => function ($query) use ($storeAdminIds) {
                        $query->whereIn('store_admin_id', $storeAdminIds)
                            ->where('grant_status', '!=', LeaderboardEntry::GRANT_STATUS_ISSUED);
                    }
                ], 'prize_amount')
                ->withSum([
                    'items as claimed_prize_total' => function ($query) use ($storeAdminIds) {
                        $query->whereIn('store_admin_id', $storeAdminIds)
                            ->where('grant_status', LeaderboardEntry::GRANT_STATUS_ISSUED);
                    }
                ], 'prize_amount');

            $grid->expandFilter(false);
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('name')->placeholder(admin_trans('leaderboard.fields.name'));
                $filter->like()->text('period_key')->placeholder(admin_trans('leaderboard.fields.period_key'));

                $filter->form()->hidden('settle_at_start');
                $filter->form()->hidden('settle_at_end');
                $filter->form()->dateTimeRange('settle_at_start', 'settle_at_end', '')
                    ->placeholder([admin_trans('leaderboard.settle_at.start'), admin_trans('leaderboard.settle_at.end')]);
            });

            $leaderboardQuery = clone $grid->model();
            new \addons\webman\grid\Filter($leaderboardQuery, $grid->getFilter()->getRule());

            $totalData = LeaderboardEntry::query()
                ->whereIn('leaderboard_id', $leaderboardQuery->select('id'))
                ->whereIn('store_admin_id', $storeAdminIds)
                ->selectRaw('
                    SUM(IF(grant_status != 1, prize_amount, 0)) as unclaimed_prize_total,
                    SUM(IF(grant_status = 1, prize_amount, 0)) as claimed_prize_total
                ')
                ->first();

            $layout = Layout::create();
            $layout->style(['background' => '#fff'])->row(function (Row $row) use ($totalData) {
                $row->gutter([10, 0]);
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()
                            ->value((float) ($totalData->unclaimed_prize_total ?? 0))
                            ->prefix(admin_trans('leaderboard.unclaimed_prize'))
                            ->valueStyle(['font-size' => '14px', 'font-weight' => '500', 'text-align' => 'center'])),
                    ])
                    ->bodyStyle(['display' => 'flex', 'align-items' => 'center', 'height' => '30px', 'padding' => '0px'])
                    ->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px'])
                , 6);
                $row->column(
                    Card::create([
                        Row::create()->column(Statistic::create()
                            ->value((float) ($totalData->claimed_prize_total ?? 0))
                            ->prefix(admin_trans('leaderboard.claimed_prize'))
                            ->valueStyle(['font-size' => '14px', 'font-weight' => '500', 'text-align' => 'center'])),
                    ])
                    ->bodyStyle(['display' => 'flex', 'align-items' => 'center', 'height' => '30px', 'padding' => '0px'])
                    ->hoverable()->headStyle(['height' => '0px', 'border-bottom' => '0px', 'min-height' => '0px'])
                , 6);
            });
            $grid->tools([$layout]);

            $grid->column('id', admin_trans('leaderboard.fields.id'))->align('center');
            $grid->column('name', admin_trans('leaderboard.fields.name'))->align('center');
            $grid->column('period_key', admin_trans('leaderboard.fields.period_key'))->align('center');
            $grid->column('start_at', admin_trans('leaderboard.fields.start_at'))->align('center');
            $grid->column('end_at', admin_trans('leaderboard.fields.end_at'))->align('center');
            $grid->column('threshold', admin_trans('leaderboard.fields.threshold'))->align('center');
            $grid->column('settle_at', admin_trans('leaderboard.fields.settle_at'))->align('center');
            $grid->column('unclaimed_prize_total', admin_trans('leaderboard.fields.unclaimed_claimed_prize'))->align('center')
                ->display(function ($value, Leaderboard $data) {
                    $unclaimed = number_format((float) $data->unclaimed_prize_total, 2);
                    $claimed = number_format((float) $data->claimed_prize_total, 2);

                    return $unclaimed . ' / ' . $claimed;
                });

            $grid->actions(function (Actions $actions, $data) {
                $actions->hideDel();

                $actions->prepend(
                    Button::create(admin_trans('leaderboard_entry.title'))
                        ->type('primary')
                        ->icon(Icon::create('ProfileOutlined'))
                        ->modal([$this, 'detail'], ['id' => $data['id']])
                        ->width('80%')
                );
            });
        });
    }

    /**
     * 榜單詳情
     * @auth true
     * @param int $id
     * @return Grid
     */
    public function detail(int $id): Grid
    {
        // 發放人 ID -> 暱稱：只撈本詳情會出現的發放人（含已停用/軟刪，歷史發放人也要能顯示）
        $adminIds = LeaderboardEntry::query()
            ->where('leaderboard_id', $id)
            ->where('store_admin_id', Admin::user()->id)
            ->where('grant_admin_id', '>', 0)
            ->distinct()
            ->pluck('grant_admin_id');
        $admins = AdminUser::query()->withTrashed()
            ->whereIn('id', $adminIds)
            ->pluck('nickname', 'id')
            ->toArray();

        return Grid::create(new $this->modelEntry, function (Grid $grid) use ($id, $admins) {
            $grid->title(admin_trans('leaderboard_entry.title'));
            $grid->hideDelete();
            $grid->hideSelection();

            $grid->model()->where('leaderboard_id', $id)->where('store_admin_id', Admin::user()->id);
            $grid->model()->with('leaderboard')->orderBy('rank', 'asc');

            $grid->expandFilter(false);
            $grid->filter(function (Filter $filter) {
                $filter->like()->text('player.name')->placeholder(admin_trans('leaderboard_entry.fields.player_id'));
                $filter->eq()->select('grant_status')
                    ->showSearch()
                    ->style(['width' => '200px'])
                    ->dropdownMatchSelectWidth()
                    ->placeholder(admin_trans('leaderboard_entry.fields.grant_status'))
                    ->options(LeaderboardEntry::getGrantStatusDescription());
            });

            $grid->column('rank', admin_trans('leaderboard_entry.fields.rank'))->align('center');
            $grid->column('player.name', admin_trans('leaderboard_entry.fields.player_id'))->align('center');
            $grid->column('score', admin_trans('leaderboard_entry.fields.score'))->align('center');
            $grid->column('prize_amount', admin_trans('leaderboard_entry.fields.prize_amount'))->align('center');
            $grid->column('grant_status', admin_trans('leaderboard_entry.fields.grant_status'))->align('center')
                ->display(function ($value) {
                    switch ($value) {
                        case 0:
                            $tag = Tag::create(admin_trans('leaderboard_entry.grant_status.0'))->color('#ff4d4f');
                            break;

                        case 1:
                            $tag = Tag::create(admin_trans('leaderboard_entry.grant_status.1'))->color('#52c41a');
                            break;

                        case 2:
                            $tag = Tag::create(admin_trans('leaderboard_entry.grant_status.2'))->color('#faad14');
                            break;
                    }

                    return Html::create()->content([$tag]);
                });
            $grid->column('grant_time', admin_trans('leaderboard_entry.fields.grant_time'))->align('center');
            $grid->column('granted_at', admin_trans('leaderboard_entry.fields.granted_at'))->align('center');
            $grid->column('grant_way', admin_trans('leaderboard_entry.fields.grant_way'))->align('center')
                ->display(function ($value) {
                    $colors = [
                        LeaderboardEntry::GRANT_WAY_NONE   => '#ff4d4f',
                        LeaderboardEntry::GRANT_WAY_AUTO   => '#108ee9',
                        LeaderboardEntry::GRANT_WAY_MANUAL => '#fa8c16',
                    ];
                    $tag = Tag::create(admin_trans('leaderboard_entry.grant_way.' . (int) $value))
                        ->color($colors[(int) $value] ?? '#ff4d4f');

                    return Html::create()->content([$tag]);
                });
            $grid->column('grant_admin_id', admin_trans('leaderboard_entry.fields.grant_admin_id'))->align('center')
                ->display(function ($value) use ($admins) {
                    return (int) $value > 0 ? ($admins[$value] ?? '用戶遺失') . "(ID:{$value})" : '-';
                });
            $grid->column('grant_ip', admin_trans('leaderboard_entry.fields.grant_ip'))->align('center')
                ->display(function ($value) {
                    return $value !== '' ? $value : '-';
                });

            $grid->actions(function (Actions $actions, $data) {
                $actions->hideDel();
                // 手動派發按鈕已取消：派發統一由 LeaderboardGrantTask 自動執行
            });
        });
    }

    /**
     * 發放獎勵
     * @auth true
     * @param int $id
     */
    public static function grantOne(int $id)
    {
        $entry = LeaderboardEntry::query()
            ->with('leaderboard')
            ->find($id);

        if (
            ! $entry ||
            ! $entry->leaderboard ||
            ! $entry->leaderboard->settle_at ||
            $entry->grant_status != LeaderboardEntry::GRANT_STATUS_UNISSUED ||
            $entry->prize_amount <= 0
        ) {
            return message_error(admin_trans('leaderboard_entry.errorGrant'));
        }

        if ($entry->store_admin_id != Admin::user()->id) {
            return message_error(admin_trans('leaderboard_entry.errorGrantPermissions'));
        }

        // 手動發放：記錄操作者與操作IP
        $result = LeaderboardService::grantOne(
            $entry,
            Carbon::now('Asia/Taipei'),
            LeaderboardEntry::GRANT_WAY_MANUAL,
            (int) Admin::id(),
            (string) request()->getRealIp()
        );

        if (! $result) {
            return message_error(admin_trans('leaderboard_entry.errorGrant'));
        }

        return message_success(admin_trans('leaderboard_entry.successGrant'));
    }
}
