<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\grid\StorePlayerBehaviorExporter;
use addons\webman\model\GameType;
use addons\webman\model\PlayerBehaviorSummary;
use addons\webman\model\PlayerGameLog;
use addons\webman\model\PlayerLoginRecord;
use addons\webman\model\PlayerMachineDaily;
use addons\webman\model\PlayerPlatformDaily;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\detail\Detail;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tabs\Tabs;
use ExAdmin\ui\component\grid\ToolTip;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\support\Request;

/**
 * 店家後台 - 玩家行為分析
 * @group store
 */
class StorePlayerBehaviorController
{
    private $model;

    public function __construct()
    {
        $this->model = plugin()->webman->config('database.player_behavior_summary_model');
    }

    /**
     * 玩家行為分析列表
     * @auth true
     * @group store
     */
    public function index(): Card
    {
        $storeId = (int)Admin::user()->id;
        $counts = $this->model::query()
            ->where('store_admin_id', $storeId)
            ->selectRaw('behavior_tag, COUNT(*) as c')
            ->groupBy('behavior_tag')
            ->pluck('c', 'behavior_tag')
            ->all();
        $total = array_sum($counts);

        $tabs = Tabs::create()->destroyInactiveTabPane();
        $tabs->pane(admin_trans('player_behavior.tag.all') . ' (' . $total . ')', $this->list(null));
        $tabs->pane(admin_trans('player_behavior.tag.frequent') . ' (' . ($counts[1] ?? 0) . ')', $this->list(1));
        $tabs->pane(admin_trans('player_behavior.tag.high_value_lost') . ' (' . ($counts[2] ?? 0) . ')', $this->list(2));
        $tabs->pane(admin_trans('player_behavior.tag.dormant') . ' (' . ($counts[3] ?? 0) . ')', $this->list(3));
        $tabs->pane(admin_trans('player_behavior.tag.lost') . ' (' . ($counts[4] ?? 0) . ')', $this->list(4));
        $tabs->pane(admin_trans('player_behavior.tag.new_player') . ' (' . ($counts[5] ?? 0) . ')', $this->list(5));

        return Card::create($tabs);
    }

    /**
     * 單一玩家的行為詳情
     * @auth true
     * @group store
     */
    public function detail(): Card
    {
        $playerId = (int)Request::input('player_id');
        $storeId = (int)Admin::user()->id;

        /** @var PlayerBehaviorSummary $summary */
        $summary = $this->model::query()
            ->with('player')
            ->where('player_id', $playerId)
            ->where('store_admin_id', $storeId)
            ->first();
        if (empty($summary)) {
            throw new \Exception(admin_trans('player_behavior.not_found'));
        }

        $since30 = date('Y-m-d', strtotime('-29 days'));

        $machineStats = PlayerMachineDaily::query()
            ->leftJoin('machine as m', 'm.id', '=', 'player_machine_daily.machine_id')
            ->leftJoin('machine_label as ml', 'ml.id', '=', 'm.label_id')
            ->where('player_machine_daily.player_id', $playerId)
            ->where('player_machine_daily.stat_date', '>=', $since30)
            ->groupBy('player_machine_daily.machine_id', 'player_machine_daily.machine_type', 'ml.name', 'm.code')
            ->selectRaw("player_machine_daily.machine_id, player_machine_daily.machine_type,
                COALESCE(NULLIF(ml.name, ''), NULLIF(m.code, ''), CAST(m.id AS CHAR)) as machine_name,
                SUM(player_machine_daily.use_cnt) as total_cnt, SUM(player_machine_daily.open_amt) as total_amt")
            ->orderBy('player_machine_daily.machine_type')
            ->orderByDesc('total_cnt')
            ->get();

        $platformStats = PlayerPlatformDaily::query()
            ->leftJoin('game_platform as gp', 'gp.id', '=', 'player_platform_daily.platform_id')
            ->where('player_platform_daily.player_id', $playerId)
            ->where('player_platform_daily.stat_date', '>=', $since30)
            ->groupBy('player_platform_daily.platform_id', 'gp.name')
            ->selectRaw("player_platform_daily.platform_id, COALESCE(gp.name, '') as platform_name,
                SUM(player_platform_daily.game_cnt) as total_cnt, SUM(player_platform_daily.bet_amt) as total_bet, SUM(player_platform_daily.win_amt) as total_win")
            ->orderByDesc('total_cnt')
            ->get();

        $loginRecords = PlayerLoginRecord::query()
            ->offDataAuth()
            ->where('player_id', $playerId)
            ->orderByDesc('created_at')
            ->limit(20)
            ->get(['created_at', 'ip', 'country_name', 'city_name']);

        $loginTotal = PlayerLoginRecord::query()->offDataAuth()->where('player_id', $playerId)->count();
        $lastLogin = PlayerLoginRecord::query()
            ->offDataAuth()
            ->where('player_id', $playerId)
            ->orderByDesc('created_at')
            ->first(['ip', 'country_name', 'city_name']);

        // 機台累計（全部時間），只查近30天有出現的機台，併到近30天清單
        $machineIds = $machineStats->pluck('machine_id')->unique()->filter()->values()->all();
        $machineAll = [];
        if (!empty($machineIds)) {
            $machineAll = PlayerGameLog::query()
                ->offDataAuth()
                ->join('machine', 'machine.id', '=', 'player_game_log.machine_id')
                ->join('machine_category', 'machine_category.id', '=', 'machine.cate_id')
                ->join('game_type', 'game_type.id', '=', 'machine_category.game_id')
                ->where('player_game_log.player_id', $playerId)
                ->where('player_game_log.open_point', '>', 0)
                ->where('player_game_log.is_system', 0)
                ->whereIn('player_game_log.machine_id', $machineIds)
                ->whereIn('game_type.type', [GameType::TYPE_SLOT, GameType::TYPE_STEEL_BALL])
                ->groupBy('player_game_log.machine_id', 'game_type.type')
                ->selectRaw('player_game_log.machine_id, game_type.type as machine_type,
                    COUNT(*) as total_cnt_all, SUM(player_game_log.open_point) as total_amt_all')
                ->get()
                ->keyBy(fn($row) => $row->machine_id . '|' . $row->machine_type);
        }

        foreach ($machineStats as $stat) {
            $key = $stat->machine_id . '|' . $stat->machine_type;
            $stat->total_cnt_all = (int)($machineAll[$key]->total_cnt_all ?? 0);
            $stat->total_amt_all = (float)($machineAll[$key]->total_amt_all ?? 0);
        }

        $machineHtml = $this->buildMachineHtml($machineStats);
        $platformHtml = $this->buildPlatformHtml($platformStats);
        $loginHtml = $this->buildLoginHtml($loginRecords);
        $machineTop3Html = $this->buildMachineTop3Html($machineStats);
        $platformTop3Html = $this->buildPlatformTop3Html($platformStats);

        $basicDetail = Detail::create($summary, function (Detail $detail) use ($loginTotal, $lastLogin) {
            $detail->item('player.uuid', admin_trans('player_behavior.fields.uuid'));
            $detail->item('player.name', admin_trans('player_behavior.fields.name'));
            $detail->item('player_source', admin_trans('player_behavior.fields.player_source'))
                ->display(fn($v) => $this->sourceText($v));
            $detail->item('behavior_tag', admin_trans('player_behavior.fields.behavior_tag'))
                ->display(fn($v) => $this->tagTag($v));
            $detail->item('player_created_at', admin_trans('player_behavior.fields.register_at'));
            $detail->item('last_active_at', admin_trans('player_behavior.fields.last_active_at'));
            $detail->item('inactive_days', admin_trans('player_behavior.fields.inactive_days'));
            $detail->item('login_days_30d', admin_trans('player_behavior.fields.login_days_30d'));
            $detail->item('machine_cnt_30d', admin_trans('player_behavior.fields.machine_cnt_30d'));
            $detail->item('game_cnt_30d', admin_trans('player_behavior.fields.game_cnt_30d'));
            $detail->item('login_total', admin_trans('player_behavior.fields.login_total'))
                ->display(fn() => $loginTotal);
            $detail->item('last_login_ip', admin_trans('player_behavior.fields.last_login_ip'))
                ->display(fn() => $lastLogin->ip ?? '');
            $detail->item('last_login_region', admin_trans('player_behavior.fields.last_login_region'))
                ->display(fn() => trim(($lastLogin->country_name ?? '') . ' ' . ($lastLogin->city_name ?? '')));
        });

        // 表格獨立成區塊，避免和上方欄位擠在同一列
        $sections = [
            admin_trans('player_behavior.fields.machine_top3') => $machineTop3Html,
            admin_trans('player_behavior.fields.machine_stats') => $machineHtml,
            admin_trans('player_behavior.fields.platform_top3') => $platformTop3Html,
            admin_trans('player_behavior.fields.platform_stats') => $platformHtml,
            admin_trans('player_behavior.fields.login_records') => $loginHtml,
        ];
        $sectionsHtml = '';
        foreach ($sections as $title => $tableHtml) {
            $sectionsHtml .= '<div style="margin-top:18px;">'
                . '<div style="font-weight:600;font-size:14px;margin-bottom:8px;text-align:center;">'
                . htmlspecialchars($title) . '</div>'
                . $tableHtml . '</div>';
        }

        return Card::create([
            $basicDetail,
            Html::raw($sectionsHtml),
        ])->bordered(false);
    }

    /**
     * 分群規則說明
     * @auth true
     * @group store
     */
    public function tagRule(): Detail
    {
        return Detail::create([], function (Detail $detail) {
            // 規則文字較長，改成單欄、上下排列，避免多欄擠在一起
            $detail->column(1)->layout('vertical')->bordered(true)->size('middle');

            $detail->item('intro', admin_trans('player_behavior.tag_rule.intro_label'))
                ->display(fn() => admin_trans('player_behavior.tag_rule.intro'));

            // 依實際判斷順序排列
            $rules = [
                2 => 'high_value_lost',
                1 => 'frequent',
                3 => 'dormant',
                4 => 'lost',
                5 => 'new_player',
                0 => 'normal',
            ];
            $order = 0;
            foreach ($rules as $tag => $tagKey) {
                $order++;
                $detail->item('rule_' . $tag, $order . '. ' . admin_trans('player_behavior.tag.' . $tagKey))
                    ->display(fn() => admin_trans('player_behavior.tag_rule.rule_' . $tag));
            }

            $detail->item('thresholds', admin_trans('player_behavior.tag_rule.thresholds_label'))
                ->display(fn() => admin_trans('player_behavior.tag_rule.thresholds'));
        });
    }

    public function list(?int $tag = null): Grid
    {
        $storeId = (int)Admin::user()->id;

        return Grid::create(new $this->model(), function (Grid $grid) use ($tag, $storeId) {
            $grid->title(admin_trans('player_behavior.title'));
            $grid->autoHeight();
            $grid->bordered(true);

            // 分群規則說明
            $grid->tools([
                Button::create(admin_trans('player_behavior.tag_rule.title'))
                    ->drawer([$this, 'tagRule'], [], 'get')
                    ->width('50%')
                    ->title(admin_trans('player_behavior.tag_rule.title')),
            ]);

            // 匯出 CSV
            $grid->export(new StorePlayerBehaviorExporter())->filename(date('YmdHis'))->xlsx();

            $grid->model()
                ->with(['player:id,uuid,name,phone,player_source,created_at'])
                ->where('store_admin_id', $storeId)
                ->orderBy('inactive_days', 'desc');

            if ($tag !== null) {
                $grid->model()->where('behavior_tag', $tag);
            }

            // 進階篩選
            $filterData = Request::input('ex_admin_filter', []);
            $applyRange = function (string $column, $values) use ($grid) {
                if (!is_array($values)) {
                    return;
                }
                if (isset($values[0]) && $values[0] !== '' && $values[0] !== null) {
                    $grid->model()->where($column, '>=', $values[0]);
                }
                if (isset($values[1]) && $values[1] !== '' && $values[1] !== null) {
                    $grid->model()->where($column, '<=', $values[1]);
                }
            };
            $rangeMap = [
                'inactive_days_custom' => 'inactive_days',
                'last_active_at_custom' => 'last_active_at',
                'login_days_30d_custom' => 'login_days_30d',
                'machine_cnt_30d_custom' => 'machine_cnt_30d',
                'game_cnt_30d_custom' => 'game_cnt_30d',
            ];
            foreach ($rangeMap as $key => $column) {
                if (isset($filterData[$key])) {
                    $applyRange($column, $filterData[$key]);
                }
            }
            if (isset($filterData['status_custom']) && $filterData['status_custom'] !== '' && $filterData['status_custom'] !== null) {
                $status = (int)$filterData['status_custom'];
                $grid->model()->whereHas('player', function ($query) use ($status) {
                    $query->where('status', $status);
                });
            }

            $grid->column('player.uuid', admin_trans('player_behavior.fields.uuid'))->align('center');
            $grid->column('player.name', admin_trans('player_behavior.fields.name'))->align('center');
            $grid->column('player_source', admin_trans('player_behavior.fields.player_source'))
                ->display(fn($v) => $this->sourceText($v))
                ->align('center');
            $grid->column('behavior_tag', admin_trans('player_behavior.fields.behavior_tag'))
                ->display(fn($v) => $this->tagTag($v))
                ->export(fn($v) => $this->tagOptions()[(int)$v] ?? (string)$v)
                ->align('center');
            $grid->column('last_active_at', admin_trans('player_behavior.fields.last_active_at'))->align('center');
            $grid->column('inactive_days', admin_trans('player_behavior.fields.inactive_days'))
                ->display(function ($v) {
                    $color = $v > 30 ? '#cf1322' : ($v >= 15 ? '#faad14' : '#3f8600');
                    return Html::create($v)->style(['color' => $color]);
                })
                ->export(fn($v) => (int)$v)
                ->align('center')->sortable();
            $grid->column('login_days_30d', admin_trans('player_behavior.fields.login_days_30d'))->align('center');
            $grid->column('machine_cnt_30d', admin_trans('player_behavior.fields.machine_cnt_30d'))->align('center');
            $grid->column('game_cnt_30d', admin_trans('player_behavior.fields.game_cnt_30d'))->align('center');
            $grid->column('top_slot_cnt_machine_name', admin_trans('player_behavior.fields.preferred_machine'))
                ->display(function ($value, $data) {
                    $slot = (int)($data['top_slot_cnt'] ?? 0);
                    $steel = (int)($data['top_steel_cnt'] ?? 0);
                    if ($slot === 0 && $steel === 0) {
                        return '-';
                    }
                    return $slot >= $steel
                        ? 'Slot（' . (($data['top_slot_cnt_machine_name'] ?? '') ?: '-') . '）'
                        : '鋼珠（' . (($data['top_steel_cnt_machine_name'] ?? '') ?: '-') . '）';
                })->align('center');
            $grid->column('top_cnt_platform_name', admin_trans('player_behavior.fields.top_platform'))->align('center');
            $grid->column('player.created_at', admin_trans('player_behavior.fields.register_at'))->align('center');

            $grid->filter(function (Filter $filter) {
                $filter->like()->text('player.uuid')->placeholder(admin_trans('player_behavior.fields.uuid'));
                $filter->like()->text('player.name')->placeholder(admin_trans('player_behavior.fields.name'));
                $filter->like()->text('player.phone')->placeholder(admin_trans('player_behavior.fields.phone'));
                $filter->eq()->select('player_source')
                    ->options([
                        1 => admin_trans('player_behavior.source.online'),
                        2 => admin_trans('player_behavior.source.offline'),
                    ])->placeholder(admin_trans('player_behavior.fields.player_source'));
                $filter->eq()->select('status_custom')
                    ->options([
                        1 => admin_trans('player_behavior.status.normal'),
                        0 => admin_trans('player_behavior.status.disabled'),
                    ])->placeholder(admin_trans('player_behavior.filter.status'));
                $filter->eq()->select('behavior_tag')
                    ->options($this->tagOptions())
                    ->placeholder(admin_trans('player_behavior.fields.behavior_tag'));

                // 數值區間
                $filter->between()->numberRange('inactive_days_custom', admin_trans('player_behavior.fields.inactive_days'))
                    ->placeholder([admin_trans('player_behavior.filter.min'), admin_trans('player_behavior.filter.max')]);
                $filter->between()->numberRange('login_days_30d_custom', admin_trans('player_behavior.fields.login_days_30d'))
                    ->placeholder([admin_trans('player_behavior.filter.min'), admin_trans('player_behavior.filter.max')]);
                $filter->between()->numberRange('machine_cnt_30d_custom', admin_trans('player_behavior.fields.machine_cnt_30d'))
                    ->placeholder([admin_trans('player_behavior.filter.min'), admin_trans('player_behavior.filter.max')]);
                $filter->between()->numberRange('game_cnt_30d_custom', admin_trans('player_behavior.fields.game_cnt_30d'))
                    ->placeholder([admin_trans('player_behavior.filter.min'), admin_trans('player_behavior.filter.max')]);

                // 日期範圍
                $filter->between()->dateTimeRange('last_active_at_custom', admin_trans('player_behavior.fields.last_active_at'))
                    ->placeholder([admin_trans('player_behavior.filter.start_time'), admin_trans('player_behavior.filter.end_time')]);
            });

            $grid->actions(function (Actions $actions, $data) {
                $actions->prepend(
                    Button::create(admin_trans('player_behavior.detail'))
                        ->drawer([$this, 'detail'], ['player_id' => $data['player_id']])
                        ->width('60%')
                );
                $actions->hideDel();
                $actions->hideEdit();
            });

            $grid->hideDelete();
            $grid->hideTrashed();
        });
    }

    private function sourceText($value): string
    {
        if ((int)$value === 1) {
            return admin_trans('player_behavior.source.online');
        }
        if ((int)$value === 2) {
            return admin_trans('player_behavior.source.offline');
        }
        return '-';
    }

    private function tagOptions(): array
    {
        return [
            0 => admin_trans('player_behavior.tag.normal'),
            1 => admin_trans('player_behavior.tag.frequent'),
            2 => admin_trans('player_behavior.tag.high_value_lost'),
            3 => admin_trans('player_behavior.tag.dormant'),
            4 => admin_trans('player_behavior.tag.lost'),
            5 => admin_trans('player_behavior.tag.new_player'),
        ];
    }

    private function tagTag($value)
    {
        $map = [
            1 => ['player_behavior.tag.frequent', '#52c41a'],
            2 => ['player_behavior.tag.high_value_lost', '#f5222d'],
            3 => ['player_behavior.tag.dormant', '#fa8c16'],
            4 => ['player_behavior.tag.lost', '#cf1322'],
            5 => ['player_behavior.tag.new_player', '#1890ff'],
            0 => ['player_behavior.tag.normal', 'default'],
        ];
        $tagId = isset($map[(int)$value]) ? (int)$value : 0;
        $item = $map[$tagId];
        $tag = Tag::create(admin_trans($item[0]))->color($item[1]);

        return ToolTip::create($tag)
            ->title(admin_trans('player_behavior.tag_rule.quick_' . $tagId))
            ->placement('top');
    }

    private function emptyHtml(): string
    {
        return '<div style="padding:8px 0;color:#999;">'
            . admin_trans('player_behavior.fields.no_data') . '</div>';
    }

    private function buildMachineTop3Html($rows): string
    {
        if (count($rows) === 0) {
            return $this->emptyHtml();
        }

        $byType = [1 => [], 2 => []];
        foreach ($rows as $row) {
            $type = (int)$row->machine_type;
            if (isset($byType[$type])) {
                $byType[$type][] = $row;
            }
        }

        $columns = [];
        foreach ([1 => 'Slot', 2 => '鋼珠'] as $type => $label) {
            $items = $byType[$type] ?? [];

            $byCnt = $items;
            usort($byCnt, function ($a, $b) {
                return [(int)$b->total_cnt, (int)$a->machine_id] <=> [(int)$a->total_cnt, (int)$b->machine_id];
            });
            $byAmt = $items;
            usort($byAmt, function ($a, $b) {
                return (float)$b->total_amt <=> (float)$a->total_amt;
            });

            $html = '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">';
            $html .= $this->top3Section($label . ' — ' . admin_trans('player_behavior.fields.use_cnt') . ' TOP3');
            $html .= $this->top3ColumnRow(admin_trans('player_behavior.fields.machine_name'), admin_trans('player_behavior.fields.use_cnt'));
            if (empty($byCnt)) {
                $html .= $this->top3EmptyRow();
            } else {
                foreach (array_slice($byCnt, 0, 3) as $row) {
                    $html .= $this->top3DataRow($row->machine_name, $row->total_cnt, false);
                }
            }

            $html .= $this->top3Section($label . ' — ' . admin_trans('player_behavior.fields.open_amt') . ' TOP3');
            $html .= $this->top3ColumnRow(admin_trans('player_behavior.fields.machine_name'), admin_trans('player_behavior.fields.open_amt'));
            if (empty($byAmt)) {
                $html .= $this->top3EmptyRow();
            } else {
                foreach (array_slice($byAmt, 0, 3) as $row) {
                    $html .= $this->top3DataRow($row->machine_name, $row->total_amt, true);
                }
            }
            $html .= '</table>';

            $columns[] = '<div style="flex:1 1 0;min-width:0;">' . $html . '</div>';
        }

        return '<div style="display:flex;gap:16px;align-items:flex-start;">' . implode('', $columns) . '</div>';
    }

    private function buildPlatformTop3Html($rows): string
    {
        $items = $rows instanceof \Illuminate\Support\Collection ? $rows->all() : $rows;
        if (empty($items)) {
            return $this->emptyHtml();
        }

        $byCnt = $items;
        usort($byCnt, function ($a, $b) {
            return (int)$b->total_cnt <=> (int)$a->total_cnt;
        });
        $byBet = $items;
        usort($byBet, function ($a, $b) {
            return (float)$b->total_bet <=> (float)$a->total_bet;
        });

        $html = '<table style="width:100%;border-collapse:collapse;table-layout:fixed;">';
        $html .= $this->top3Section(admin_trans('player_behavior.fields.game_cnt') . ' TOP3');
        $html .= $this->top3ColumnRow(admin_trans('player_behavior.fields.platform_name'), admin_trans('player_behavior.fields.game_cnt'));
        foreach (array_slice($byCnt, 0, 3) as $row) {
            $html .= $this->top3DataRow($row->platform_name, $row->total_cnt, false);
        }

        $html .= $this->top3Section(admin_trans('player_behavior.fields.bet_amt') . ' TOP3');
        $html .= $this->top3ColumnRow(admin_trans('player_behavior.fields.platform_name'), admin_trans('player_behavior.fields.bet_amt'));
        foreach (array_slice($byBet, 0, 3) as $row) {
            $html .= $this->top3DataRow($row->platform_name, $row->total_bet, true);
        }

        return $html . '</table>';
    }

    private function top3Section(string $title): string
    {
        return '<tr><th colspan="2" style="border:1px solid #ddd;padding:6px;background:#e8f4f8;text-align:center;font-weight:600;">'
            . htmlspecialchars($title) . '</th></tr>';
    }

    private function top3ColumnRow(string $nameTitle, string $valueTitle): string
    {
        return '<tr style="background:#f5f5f5;">'
            . '<th style="width:70%;border:1px solid #ddd;padding:6px;text-align:center;">' . htmlspecialchars($nameTitle) . '</th>'
            . '<th style="width:30%;border:1px solid #ddd;padding:6px;text-align:center;">' . htmlspecialchars($valueTitle) . '</th>'
            . '</tr>';
    }

    private function top3EmptyRow(): string
    {
        return '<tr><td colspan="2" style="border:1px solid #ddd;padding:6px;color:#999;">'
            . admin_trans('player_behavior.fields.no_data') . '</td></tr>';
    }

    private function top3DataRow(string $name, $value, bool $isMoney): string
    {
        $text = $isMoney ? number_format((float)$value, 2) : (string)(int)$value;
        return '<tr><td style="border:1px solid #ddd;padding:6px;word-break:break-all;">' . htmlspecialchars((string)$name)
            . '</td><td style="border:1px solid #ddd;padding:6px;text-align:left;">' . $text . '</td></tr>';
    }

    private function buildMachineHtml($rows): string
    {
        if (count($rows) === 0) {
            return $this->emptyHtml();
        }

        $html = '<table style="width:100%;border-collapse:collapse;">';
        $html .= '<tr style="background:#f5f5f5;"><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.machine_name') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.machine_type') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.use_cnt') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.open_amt') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.total_cnt_all') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.total_amt_all') . '</th></tr>';
        foreach ($rows as $row) {
            $type = $row->machine_type == 1 ? 'Slot' : '鋼珠';
            $html .= '<tr><td style="border:1px solid #ddd;padding:6px;">' . htmlspecialchars((string)$row->machine_name)
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . $type
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . (int)$row->total_cnt
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . number_format((float)$row->total_amt, 2)
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . (int)($row->total_cnt_all ?? 0)
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . number_format((float)($row->total_amt_all ?? 0), 2)
                . '</td></tr>';
        }
        return $html . '</table>';
    }

    private function buildPlatformHtml($rows): string
    {
        if (count($rows) === 0) {
            return $this->emptyHtml();
        }

        $html = '<table style="width:100%;border-collapse:collapse;">';
        $html .= '<tr style="background:#f5f5f5;"><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.platform_name') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.game_cnt') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.bet_amt') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.win_amt') . '</th></tr>';
        foreach ($rows as $row) {
            $html .= '<tr><td style="border:1px solid #ddd;padding:6px;">' . htmlspecialchars((string)$row->platform_name)
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . (int)$row->total_cnt
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . number_format((float)$row->total_bet, 2)
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . number_format((float)$row->total_win, 2)
                . '</td></tr>';
        }
        return $html . '</table>';
    }

    private function buildLoginHtml($rows): string
    {
        if (count($rows) === 0) {
            return $this->emptyHtml();
        }

        $html = '<table style="width:100%;border-collapse:collapse;">';
        $html .= '<tr style="background:#f5f5f5;"><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.login_at') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.ip') . '</th><th style="border:1px solid #ddd;padding:6px;">'
            . admin_trans('player_behavior.fields.region') . '</th></tr>';
        foreach ($rows as $row) {
            $region = trim(($row->country_name ?? '') . ' ' . ($row->city_name ?? ''));
            $html .= '<tr><td style="border:1px solid #ddd;padding:6px;white-space:nowrap;">' . htmlspecialchars((string)$row->created_at)
                . '</td><td style="border:1px solid #ddd;padding:6px;word-break:break-all;min-width:180px;">' . htmlspecialchars((string)$row->ip)
                . '</td><td style="border:1px solid #ddd;padding:6px;">' . htmlspecialchars($region)
                . '</td></tr>';
        }
        return $html . '</table>';
    }
}
