<?php

namespace addons\webman\controller;

use addons\webman\Admin;
use addons\webman\model\GameType;
use addons\webman\model\Machine;
use addons\webman\model\MachineMedia;
use addons\webman\model\MachineProducer;
use addons\webman\model\MachineStrategy;
use addons\webman\model\VipLevel;
use app\service\MachineApiService;
use ExAdmin\ui\component\common\Button;
use ExAdmin\ui\component\common\Html;
use ExAdmin\ui\component\feedback\Alert;
use ExAdmin\ui\component\form\field\Switches;
use ExAdmin\ui\component\form\Form;
use ExAdmin\ui\component\grid\card\Card;
use ExAdmin\ui\component\grid\grid\Actions;
use ExAdmin\ui\component\grid\grid\Editable;
use ExAdmin\ui\component\grid\grid\Filter;
use ExAdmin\ui\component\grid\grid\Grid;
use ExAdmin\ui\component\grid\tabs\Tabs;
use ExAdmin\ui\component\grid\tag\Tag;
use ExAdmin\ui\support\Container;
use Illuminate\Support\Str;
use support\Cache;
use support\Log;

/**
 * 管理后台 - 线下机台管理
 * @group admin
 */
class AdminOfflineMachineController
{
    protected $model;

    public function __construct()
    {
        $this->model = plugin()->webman->config('database.machine_model');
    }

    /**
     * 线下机台列表
     * @group admin
     * @auth true
     */
    public function index(): Card
    {
        return Card::create(Tabs::create()
            ->pane(admin_trans('game_type.game_type.' . GameType::TYPE_SLOT), $this->slotList())
            ->pane(admin_trans('game_type.game_type.' . GameType::TYPE_STEEL_BALL), $this->steelBallList())
            ->type('card')
            ->destroyInactiveTabPane()
        );
    }

    /**
     * 斯洛机台列表
     * @group admin
     * @auth true
     * @return Grid
     */
    public function slotList(): Grid
    {
        return Grid::create(new $this->model(), function (Grid $grid) {
            $grid->title(admin_trans('offline_machine.title'));
            $grid->autoHeight();
            $grid->bordered(true);

            // 只显示线下斯洛机台
            // ✅ 确保 machine_source 和 control_type 字段被加载（用于 createServices 判断）
            $grid->model()
                ->where('machine_source', Machine::MACHINE_SOURCE_OFFLINE)
                ->where('type', GameType::TYPE_SLOT)
                ->with(['machineLabel', 'machineCategory', 'producer', 'channelMachines.storeAdmin', 'channelMachines.channel'])
                ->orderBy('sort')
                ->orderBy('id', 'desc');

            $this->buildGrid($grid, GameType::TYPE_SLOT);

            // 设置表单
            $grid->setForm()->drawer([$this, 'slotForm']);

            // 删除时清除缓存
            $grid->deling(function ($ids) {
                $machineList = Machine::query()->whereIn('id', $ids)->get(['domain', 'port', 'type']);
                foreach ($machineList as $machine) {
                    $cacheKey = sprintf('machine:domain:%s:port:%s:type:%s',
                        $machine->domain, $machine->port, $machine->type
                    );
                    Cache::delete($cacheKey);
                }
            });
        });
    }

    /**
     * 钢珠机台列表
     * @group admin
     * @auth true
     * @return Grid
     */
    public function steelBallList(): Grid
    {
        return Grid::create(new $this->model(), function (Grid $grid) {
            $grid->title(admin_trans('offline_machine.title'));
            $grid->autoHeight();
            $grid->bordered(true);

            // 只显示线下钢珠机台
            // ✅ 确保 machine_source 和 control_type 字段被加载（用于 createServices 判断）
            $grid->model()
                ->where('machine_source', Machine::MACHINE_SOURCE_OFFLINE)
                ->where('type', GameType::TYPE_STEEL_BALL)
                ->with(['machineLabel', 'machineCategory', 'producer', 'channelMachines.storeAdmin', 'channelMachines.channel'])
                ->orderBy('sort')
                ->orderBy('id', 'desc');

            $this->buildGrid($grid, GameType::TYPE_STEEL_BALL);

            // 设置表单
            $grid->setForm()->drawer([$this, 'steelBallForm']);

            // 删除时清除缓存
            $grid->deling(function ($ids) {
                $machineList = Machine::query()->whereIn('id', $ids)->get(['domain', 'port', 'type']);
                foreach ($machineList as $machine) {
                    $cacheKey = sprintf('machine:domain:%s:port:%s:type:%s',
                        $machine->domain, $machine->port, $machine->type
                    );
                    Cache::delete($cacheKey);
                }
            });
        });
    }

    /**
     * 构建Grid列定义
     * @param Grid $grid
     * @param int $gameType
     */
    private function buildGrid(Grid $grid, int $gameType): void
    {
        $grid->column('id', 'ID')->width(80)->align('center')->fixed(true);

        $grid->column('cate_id', admin_trans('machine.fields.cate_id'))->display(function ($val, Machine $data) {
            return Html::create()->content([
                Tag::create(getGameTypeName($data->type)),
                $data->machineCategory->name ?? '',
            ]);
        })->width(150)->align('center');

        $grid->column('producer_id', admin_trans('machine.fields.producer_id'))->display(function ($val, Machine $data) {
            return !empty($data->producer->name) ? Tag::create($data->producer->name)->color('green') : '-';
        })->width(120)->align('center');

        $grid->column('control_type', admin_trans('machine.fields.control_type'))->display(function ($val) {
            return Tag::create(admin_trans('machine.control_type.' . $val))->color('orange');
        })->width(100)->align('center');

        $grid->column('name', admin_trans('machine.fields.name'))->display(function ($val, Machine $data) {
            return $data->machineLabel->name ?? '-';
        })->width(150)->align('center');

        $grid->column('code', admin_trans('machine.fields.code'))->width(120)->sortable();

        // 所属渠道
        $grid->column('channel', admin_trans('offline_machine.fields.channel'))
            ->display(function ($val, Machine $data) {
                $channelMachine = $data->channelMachines->first();
                if (!$channelMachine || !$channelMachine->channel) {
                    return Tag::create(admin_trans('offline_machine.status.unassigned'))->color('default');
                }
                return $channelMachine->channel->name;
            })->width(120);

        // 绑定店家
        $grid->column('store', admin_trans('offline_machine.fields.store'))
            ->display(function ($val, Machine $data) {
                $channelMachine = $data->channelMachines->first();
                if (!$channelMachine) {
                    return Tag::create(admin_trans('offline_machine.status.unassigned'))->color('default');
                }

                if (!$channelMachine->storeAdmin) {
                    return Tag::create(admin_trans('offline_machine.status.unbound'))->color('orange');
                }

                return Tag::create($channelMachine->storeAdmin->nickname ?: $channelMachine->storeAdmin->username)->color('blue');
            })->width(150);

        // 实时状态
        $onlineStatusCache = null;
        $grid->column('now_status', admin_trans('machine.fields.now_status'))
            ->display(function ($val, Machine $data) use (&$onlineStatusCache, $gameType) {
                // 首次调用时批量获取所有机台在线状态
                if ($onlineStatusCache === null) {
                    $onlineStatusCache = [];
                    try {
                        // 获取当前页所有机台ID
                        $allMachines = $this->model::query()
                            ->where('type', $gameType)
                            ->where('machine_source', Machine::MACHINE_SOURCE_OFFLINE)
                            ->get(['id']);
                        $machineIds = $allMachines->pluck('id')->toArray();

                        // 批量检查在线状态
                        if (!empty($machineIds)) {
                            $result = MachineApiService::getAllOnlineStatus(
                                departmentId: Admin::user()->department_id,
                                type: $gameType,
                                adminId: Admin::id(),
                                machineIds: $machineIds
                            );
                            if (is_array($result)) {
                                foreach ($result as $item) {
                                    if (isset($item['id']) && isset($item['online'])) {
                                        $onlineStatusCache[$item['id']] = $item['online'];
                                    }
                                }
                            }
                        }
                    } catch (\Exception $e) {
                        \support\Log::warning('Batch check offline machine online status failed', [
                            'error' => $e->getMessage()
                        ]);
                    }
                }

                // 从缓存中读取在线状态
                $machineStatus = ($onlineStatusCache[$data->id] ?? false) ? 'online' : 'offline';
                return admin_view(plugin()->webman->getPath() . '/views/machine_status.vue')->attrs([
                    'id' => $data->id,
                    'type' => Admin::user()->type == 1 ? 'admin' : 'channel',
                    'department_id' => Admin::user()->department_id,
                    'ws' => config('app.ws_url', ''),
                    'machine_status' => $machineStatus,
                ]);
            })
            ->width(100)->align('center');

        $grid->column('odds_x', admin_trans('machine.fields.odds_x'))
            ->editable(Editable::number('odds_x')->min(1)->precision(3))
            ->width(100)->align('center');

        $grid->column('odds_y', admin_trans('machine.fields.odds_y'))
            ->editable(Editable::number('odds_y')->min(1)->precision(3))
            ->width(100)->align('center');

        $grid->column('control_open_point', admin_trans('machine.fields.control_open_point'))
            ->editable(Editable::number('control_open_point')->min(1)->precision(0))
            ->width(120)->align('center');

        $grid->column('min_point', admin_trans('machine.fields.min_point'))->width(100)->align('center');
        $grid->column('max_point', admin_trans('machine.fields.max_point'))->width(100)->align('center');

        $grid->column('status', admin_trans('machine.fields.status'))->switch()->width(80)->align('center');
        $grid->column('is_use', admin_trans('machine.fields.is_use'))->switch()->width(80)->align('center');
        $grid->column('maintaining', admin_trans('machine.fields.maintaining'))->switch()->width(100)->align('center');
        $grid->column('is_high_setting', admin_trans('machine.fields.is_high_setting'))->switch()->width(100)->align('center');
        $grid->column('has_lock', admin_trans('machine.fields.has_lock'))->display(function (
            $val,
            Machine $data
        ) {
            try {
                // ✅ 诊断日志：检查 machine_source 字段是否被加载
                \support\Log::debug('[Grid has_lock] 机台数据检查', [
                    'machine_id' => $data->id,
                    'machine_code' => $data->code ?? 'N/A',
                    'type' => $data->type ?? 'NULL',
                    'control_type' => $data->control_type ?? 'NULL',
                    'machine_source' => $data->machine_source ?? 'NULL',
                    'has_attribute_machine_source' => isset($data->machine_source),
                    'attributes_keys' => array_keys($data->getAttributes()),
                ]);

                $service = \app\service\machine\MachineServices::createServices(
                    $data,
                    Container::getInstance()->translator->getLocale()
                );
                $hasLock = (int)($service->has_lock ?? 0);
            } catch (\Exception $e) {
                Log::error('创建机台服务失败', [
                    'machine_id' => $data->id ?? 'N/A',
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);
                $hasLock = 0;
            }

            return Switches::create(null, $hasLock)
                ->options([[1 => admin_trans('machine.lock')], [0 => admin_trans('machine.open')]])
                ->url('ex-admin/addons-webman-controller-MachineController/changeLock')
                ->field('has_lock')
                ->params([
                    'id' => [$data->id],
                ]);
        })->align('center');
        $grid->column('gaming', admin_trans('offline_machine.fields.gaming'))
            ->display(function ($val) {
                return $val == 1
                    ? Tag::create(admin_trans('offline_machine.status.gaming'))->color('processing')
                    : Tag::create(admin_trans('offline_machine.status.idle'))->color('default');
            })->width(100)->align('center');

        $grid->sortInput();

        $grid->column('created_at', admin_trans('common.created_at'))->width(170)->sortable()->align('center');

        $grid->column('remark', admin_trans('machine.fields.remark'))
            ->editable(Editable::textarea()->showCount()->rule(['max:250' => admin_trans('machine.remark_limit')]))
            ->display(function ($value, Machine $data) {
                return Str::of($data->remark)->limit(35, ' (...)');
            })->width('180px')->align('center');

        // ✅ 新增：操作按钮（解锁和归0）- 使用ExAdmin的Actions
        $grid->actions(function (Actions $action, Machine $data) use ($gameType) {
            // 编辑按钮
            if ($gameType == GameType::TYPE_SLOT) {
                $action->edit()->drawer([$this, 'slotForm']);
            } else {
                $action->edit()->drawer([$this, 'steelBallForm']);
            }

            // ✅ 指令测试按钮（独立按钮，所有线下机台显示）
            $action->prepend(
                Button::create('指令测试')
                    ->type('primary')
                    ->size('small')
                    ->modal([$this, 'commandTest'], [
                        'machine_id' => $data->id,
                        'game_type' => $gameType,
                        'control_type' => $data->control_type
                    ])
                    ->width('70%')
            );
        });

        // 筛选器
        $grid->filter(function (Filter $filter) use ($gameType) {
            $filter->like()->text('machineLabel.name')
                ->placeholder(admin_trans('machine.fields.name'));

            $filter->like()->text('code')
                ->placeholder(admin_trans('machine.fields.code'));

            $filter->eq()->select('control_type')
                ->placeholder(admin_trans('machine.fields.control_type'))
                ->showSearch()
                ->style(['width' => '150px'])
                ->dropdownMatchSelectWidth()
                ->options([
                    Machine::CONTROL_TYPE_MEI => admin_trans('machine.control_type.' . Machine::CONTROL_TYPE_MEI),
                    Machine::CONTROL_TYPE_SONG => admin_trans('machine.control_type.' . Machine::CONTROL_TYPE_SONG),
                ]);

            $filter->eq()->select('status')
                ->placeholder(admin_trans('machine.fields.status'))
                ->showSearch()
                ->style(['width' => '120px'])
                ->dropdownMatchSelectWidth()
                ->options([
                    '' => admin_trans('public_msg.all'),
                    1 => admin_trans('common.status.enable'),
                    0 => admin_trans('common.status.disable'),
                ]);

            $filter->eq()->select('gaming')
                ->placeholder(admin_trans('offline_machine.fields.gaming'))
                ->showSearch()
                ->style(['width' => '120px'])
                ->dropdownMatchSelectWidth()
                ->options([
                    '' => admin_trans('public_msg.all'),
                    1 => admin_trans('offline_machine.status.gaming'),
                    0 => admin_trans('offline_machine.status.idle'),
                ]);

            $filter->in()->cascaderSingle('cate_id')
                ->showSearch()
                ->style(['width' => '150px'])
                ->placeholder(admin_trans('machine.fields.cate_id'))
                ->options(getCateListOptions())
                ->multiple();

            $producerModel = plugin()->webman->config('database.machine_producer_model');
            $producerOptions = $producerModel::select(['id', 'name'])->pluck('name', 'id')->all();
            $filter->eq()->select('producer_id')
                ->placeholder(admin_trans('machine.fields.producer_id'))
                ->showSearch()
                ->style(['width' => '150px'])
                ->dropdownMatchSelectWidth()
                ->options($producerOptions);
        });

        $grid->expandFilter(false);
        $grid->hideDelete();
    }

    /**
     * 斯洛机台表单
     * @group admin
     * @auth true
     */
    public function slotForm(): Form
    {
        return $this->buildForm(GameType::TYPE_SLOT);
    }

    /**
     * 钢珠机台表单
     * @group admin
     * @auth true
     */
    public function steelBallForm(): Form
    {
        return $this->buildForm(GameType::TYPE_STEEL_BALL);
    }

    /**
     * 构建表单
     * @param int $gameType
     * @return Form
     */
    private function buildForm(int $gameType): Form
    {
        return Form::create(new $this->model(), function (Form $form) use ($gameType) {
            $form->title(admin_trans('offline_machine.title'));
            $form->hidden('type')->default($gameType);
            $form->hidden('machine_source')->default(Machine::MACHINE_SOURCE_OFFLINE);
            $form->hidden('is_live')->default(0);

            // 基本信息
            $form->row(function (Form $form) use ($gameType) {
                $form->column(function (Form $form) use ($gameType) {
                    // 机台类别
                    $form->cascaderSingle('cate_id', admin_trans('machine.fields.cate_id'))
                        ->style(['width' => '100%'])
                        ->options(getCateListOptions($form->isEdit() ? $form->driver()->get() : []))
                        ->required();

                    // 图片
                    $form->image('picture_url', admin_trans('machine.fields.picture_url'))
                        ->ext('jpg,png,jpeg')
                        ->fileSize('5m')
                        ->help(admin_trans('machine.help.picture_url_size'));
                })->span(12);

                $form->column(function (Form $form) use ($gameType) {
                    // 标签
                    $form->select('label_id', admin_trans('machine.fields.label_id'))
                        ->options($this->getMachineLabelOptions($gameType))
                        ->required();

                    // 机台编号
                    $form->text('code', admin_trans('machine.fields.code'))
                        ->maxlength(10)
                        ->required();
                })->span(12);
            });

            // 连接信息
            $form->row(function (Form $form) {
                $form->text('domain', admin_trans('machine.fields.domain'))
                    ->maxlength(255)
                    ->required()
                    ->span(11);

                $form->text('port', admin_trans('machine.fields.port'))
                    ->rule([
                        'regex:/^([1-9]|[1-9][0-9]{1,3}|[1-5][0-9]{4}|6[0-4][0-9]{3}|65[0-4][0-9]{2}|655[0-2][0-9]|6553[0-5])$/' => admin_trans('validator.machine_port'),
                    ])
                    ->maxlength(6)
                    ->required()
                    ->span(11)
                    ->style(['margin-left' => '10px']);
            });

            // 斯洛机台的开分卡配置
            if ($gameType == GameType::TYPE_SLOT) {
                $form->row(function (Form $form) {
                    $form->text('auto_card_domain', admin_trans('machine.fields.auto_card_domain'))
                        ->maxlength(255)
                        ->span(11);

                    $form->text('auto_card_port', admin_trans('machine.fields.auto_card_port'))
                        ->rule([
                            'regex:/^([1-9]|[1-9][0-9]{1,3}|[1-5][0-9]{4}|6[0-4][0-9]{3}|65[0-4][0-9]{2}|655[0-2][0-9]|6553[0-5])$/' => admin_trans('validator.machine_port'),
                        ])
                        ->maxlength(6)
                        ->span(11)
                        ->style(['margin-left' => '10px']);
                });
            }

            // 配置信息
            $form->row(function (Form $form) {
                $form->text('control_open_point', admin_trans('machine.fields.control_open_point'))
                    ->rule([
                        'integer' => admin_trans('validator.integer'),
                        'max:100000' => admin_trans('validator.max', null, ['{max}' => 100000]),
                        'min:1' => admin_trans('validator.min', null, ['{min}' => 1]),
                    ])
                    ->required()
                    ->span(11);

                $form->text('sort', admin_trans('machine_category.fields.sort'))
                    ->rule([
                        'integer' => admin_trans('validator.integer'),
                        'max:100000' => admin_trans('validator.max', null, ['{max}' => 100000]),
                        'min:0' => admin_trans('validator.min', null, ['{min}' => 0]),
                    ])
                    ->default($this->model::where('machine_source', Machine::MACHINE_SOURCE_OFFLINE)->max('sort') + 1)
                    ->span(11)
                    ->style(['margin-left' => '10px']);
            });

            // 工控类型 + 比值：Slot 机台使用联动，选择 SONG 显示预设比值下拉，选择 MEI 显示数字输入
            if ($gameType == GameType::TYPE_SLOT) {
                $openOptions = config('machine.song_offline.open_options', []);
                $oddsOptions = [];
                foreach ($openOptions as $key => $opt) {
                    $oddsOptions[$key] = strtr(admin_trans('machine.help.odds_ratio_option'), [
                        '{key}'    => $key,
                        '{score}'  => $opt['machine_score'],
                        '{points}' => $opt['min_player_amount'],
                    ]);
                }
                $existingModel = $form->isEdit() ? $form->driver()->get() : null;
                $currentRatio  = $form->isEdit()
                    ? (data_get($existingModel, 'odds_x') . ':' . data_get($existingModel, 'odds_y'))
                    : '1:1';

                $form->select('control_type', admin_trans('machine.fields.control_type'))
                    ->required()
                    ->options([
                        Machine::CONTROL_TYPE_MEI  => admin_trans('machine.control_type.' . Machine::CONTROL_TYPE_MEI),
                        Machine::CONTROL_TYPE_SONG => admin_trans('machine.control_type.' . Machine::CONTROL_TYPE_SONG),
                    ])
                    ->default(Machine::CONTROL_TYPE_MEI)
                    ->when(Machine::CONTROL_TYPE_SONG, function ($f) use ($oddsOptions, $currentRatio, $openOptions) {
                        // SONG 协议：从预设比值列表选择，saving() 负责解析为 odds_x/odds_y
                        $select = $f->select('odds_ratio', admin_trans('machine.fields.odds_ratio'))
                            ->options($oddsOptions)
                            ->default($currentRatio)
                            ->required();

                        // 根据当前选择的比值联动显示对应的 info 说明（info 条件 = control_type==SONG AND odds_ratio==ratio）
                        foreach ($openOptions as $ratio => $opt) {
                            $points = $opt['min_player_amount'];
                            $score  = $opt['machine_score'];
                            $msg    = strtr(admin_trans('machine.help.odds_ratio_info'), [
                                '{score}'  => $score,
                                '{points}' => $points,
                            ]);
                            $desc   = strtr(admin_trans('machine.help.odds_ratio_detail'), [
                                '{points}' => $points,
                            ]);
                            $select->when($ratio, function ($f2) use ($msg, $desc) {
                                $f2->push(
                                    Alert::create()
                                        ->type('info')
                                        ->showIcon(true)
                                        ->message(Html::raw('<span style="font-size:12px;">' . $msg . '</span>'))
                                        ->description(Html::raw('<span style="font-size:11px;">' . $desc . '</span>'))
                                );
                            });
                        }
                    })
                    ->when(Machine::CONTROL_TYPE_MEI, function ($f) {
                        // MEI 协议：自由输入 odds_x / odds_y（同一行）
                        $f->row(function (Form $f) {
                            $f->number('odds_x', admin_trans('machine.fields.odds_x'))
                                ->max(100000)->min(0.01)->precision(2)->required()
                                ->span(11)->style(['width' => '100%']);
                            $f->number('odds_y', admin_trans('machine.fields.odds_y'))
                                ->max(100000)->min(0.01)->precision(2)->required()
                                ->span(11)->style(['margin-left' => '10px', 'width' => '100%']);
                        });
                    });
            } else {
                // 钢珠机台：工控类型 + 自由输入比值（不联动）
                $form->select('control_type', admin_trans('machine.fields.control_type'))
                    ->required()
                    ->options([
                        Machine::CONTROL_TYPE_MEI  => admin_trans('machine.control_type.' . Machine::CONTROL_TYPE_MEI),
                        Machine::CONTROL_TYPE_SONG => admin_trans('machine.control_type.' . Machine::CONTROL_TYPE_SONG),
                    ])
                    ->default(Machine::CONTROL_TYPE_MEI);

                $form->row(function (Form $form) {
                    $form->number('odds_x', admin_trans('machine.fields.odds_x'))
                        ->max(100000)->min(0.01)->precision(2)->required()
                        ->span(11)->style(['width' => '100%']);
                    $form->number('odds_y', admin_trans('machine.fields.odds_y'))
                        ->max(100000)->min(0.01)->precision(2)->required()
                        ->span(11)->style(['margin-left' => '10px', 'width' => '100%']);
                });
            }

            $form->row(function (Form $form) {
                $form->text('min_point', admin_trans('machine.fields.min_point'))
                    ->rule([
                        'integer' => admin_trans('validator.integer'),
                        'max:100000' => admin_trans('validator.max', null, ['{max}' => 100000]),
                        'min:1' => admin_trans('validator.min', null, ['{min}' => 1]),
                    ])
                    ->required()
                    ->help(admin_trans('machine.help.min_point'))
                    ->span(11);

                $form->text('max_point', admin_trans('machine.fields.max_point'))
                    ->rule([
                        'integer' => admin_trans('validator.integer'),
                        'max:100000' => admin_trans('validator.max', null, ['{max}' => 100000]),
                        'min:1' => admin_trans('validator.min', null, ['{min}' => 1]),
                    ])
                    ->required()
                    ->help(admin_trans('machine.help.max_point'))
                    ->span(11)
                    ->style(['margin-left' => '10px']);
            });

            // 关联信息
            $form->row(function (Form $form) {
                // 攻略
                $form->selectTable('strategy_id', admin_trans('machine.fields.strategy_id'))
                    ->grid([MachineStrategyController::class, 'selectList'])
                    ->display(function ($ids, $data) {
                        if ($ids) {
                            $strategy = MachineStrategy::find($ids[0]);
                            return $strategy ? Html::div()->content(admin_trans('machine.select') . $strategy->name) : [];
                        } else if ($data['strategy_id']) {
                            $strategy = MachineStrategy::find($data['strategy_id']);
                            return $strategy ? Html::div()->content(admin_trans('machine.select') . $strategy->name) : [];
                        }
                        return [];
                    })
                    ->required()
                    ->span(11);

                // 厂商
                $options = MachineProducer::where('status', 1)
                    ->select(['id', 'name'])
                    ->pluck('name', 'id')
                    ->all();

                $form->select('producer_id', admin_trans('machine.fields.producer_id'))
                    ->options($options)
                    ->required()
                    ->span(11);
            });

            // 钢珠机台特有字段
            if ($gameType == GameType::TYPE_STEEL_BALL) {
                $form->text('correct_rate', admin_trans('machine.fields.correct_rate'))
                    ->maxlength(50);
            }

            // 其他配置
            $form->switch('is_special', admin_trans('machine.fields.is_special'))
                ->default(false);

            $vipOptions = [0 => admin_trans('machine.vip_level_no_limit')] +
                VipLevel::where('status', VipLevel::STATUS_ENABLED)
                    ->orderBy('sort')
                    ->pluck('name', 'id')
                    ->all();
            $form->select('min_vip_level_id', admin_trans('machine.fields.min_vip_level_id'))
                ->options($vipOptions)
                ->default(0)
                ->showSearch()
                ->dropdownMatchSelectWidth();

            $form->textarea('remark', admin_trans('machine.fields.remark'))
                ->maxlength(250)
                ->rows(3);

            // 保存前处理
            $form->saving(function (Form $form) use ($gameType) {
                // 确保是线下机台
                $form->input('machine_source', Machine::MACHINE_SOURCE_OFFLINE);
                $form->input('is_live', 0);
                $form->input('min_vip_level_id', (int)($form->input('min_vip_level_id') ?? 0));

                // SONG Slot 机台：从比值下拉解析 odds_x / odds_y（仅限 SONG 协议）
                $controlType = (int)$form->input('control_type');
                $oddsRatio   = $form->input('odds_ratio');
                if ($controlType === Machine::CONTROL_TYPE_SONG && $oddsRatio !== null) {
                    $options = config('machine.song_offline.open_options', []);
                    if (!isset($options[$oddsRatio])) {
                        throw new \InvalidArgumentException(
                            strtr(admin_trans('machine.help.invalid_odds_ratio'), ['{ratio}' => $oddsRatio])
                        );
                    }
                    $form->input('odds_x', $options[$oddsRatio]['odds_x']);
                    $form->input('odds_y', $options[$oddsRatio]['odds_y']);
                }
                $form->removeInput('odds_ratio'); // 虚拟字段，始终移除，不写入数据库
            });

            $form->saved(function (Form $form) {
                if ($form->driver()->model()->id) {
                    /** @var Machine $machine */
                    $machine = Machine::find($form->driver()->model()->id);

                    if ($machine) {
                        // 线下机台不允许配置直播流，删除可能存在的媒体配置
                        MachineMedia::where('machine_id', $machine->id)->delete();

                        // 更新缓存
                        $cacheKey = sprintf('machine:domain:%s:port:%s:type:%s',
                            $machine->domain, $machine->port, $machine->type
                        );
                        Cache::set($cacheKey, $machine, 3600);
                    }
                }

                return message_success(admin_trans('form.save_success'));
            });

            $form->actions()->hideResetButton();
            $form->layout('vertical');
            $form->labelWidth('150px');
        })->style(['margin-top' => '-30px']);
    }

    /**
     * 获取机台标签选项（按游戏类型过滤）
     */
    private function getMachineLabelOptions(int $gameType): array
    {
        // 直接使用全局 helper 函数，不按游戏类型过滤
        // 因为 MachineLabel 本身已经通过 cate_id 关联到具体分类
        // 在创建表单时通过 cascaderSingle 选择分类会自动过滤对应的标签
        return getMachineLabelOptions();
    }

    /**
     * 指令测试页面
     * @auth true
     */
    public function commandTest($machine_id, $game_type, $control_type)
    {
        // ✅ 参数从 modal() 的第二个参数传递过来，作为方法参数接收（不是 request()->get()）
        $machine = Machine::find($machine_id);
        if (!$machine) {
            Log::error('commandTest 机台不存在', ['machine_id' => $machine_id]);
            return message_error('机台不存在（ID: ' . $machine_id . '）');
        }

        // ✅ 根据机台类型获取对应的服务类（用于引用常量）
        $serviceClass = match([$machine->type, $machine->control_type, $machine->machine_source]) {
            // 线上机台
            [GameType::TYPE_SLOT, Machine::CONTROL_TYPE_MEI, Machine::MACHINE_SOURCE_ONLINE] => \app\service\machine\Slot::class,
            [GameType::TYPE_SLOT, Machine::CONTROL_TYPE_SONG, Machine::MACHINE_SOURCE_ONLINE] => \app\service\machine\SongSlot::class,
            [GameType::TYPE_STEEL_BALL, Machine::CONTROL_TYPE_MEI, Machine::MACHINE_SOURCE_ONLINE] => \app\service\machine\Jackpot::class,
            [GameType::TYPE_STEEL_BALL, Machine::CONTROL_TYPE_SONG, Machine::MACHINE_SOURCE_ONLINE] => \app\service\machine\SongJackpot::class,
            // 线下机台
            [GameType::TYPE_SLOT, Machine::CONTROL_TYPE_MEI, Machine::MACHINE_SOURCE_OFFLINE] => \app\service\machine\Slot::class,
            [GameType::TYPE_STEEL_BALL, Machine::CONTROL_TYPE_MEI, Machine::MACHINE_SOURCE_OFFLINE] => \app\service\machine\Jackpot::class,
            [GameType::TYPE_STEEL_BALL, Machine::CONTROL_TYPE_SONG, Machine::MACHINE_SOURCE_OFFLINE] => \app\service\machine\SongOfflineJackpot::class,
            [GameType::TYPE_SLOT, Machine::CONTROL_TYPE_SONG, Machine::MACHINE_SOURCE_OFFLINE] => \app\service\machine\SongOfflineSlot::class,
            default => \app\service\machine\Slot::class,
        };

        // 根据控制类型和游戏类型定义可用指令
        $commandList = [];

        // 小淞工控
        if ($control_type === Machine::CONTROL_TYPE_SONG) {
            if ($game_type == GameType::TYPE_SLOT) {
                // ✅ 小淞线下Slot（收账小卡协议 - GD 2026-07-30）- 使用服务类常量
                $commandList = [
                    '查询指令' => [
                        ['name' => '读取分数', 'cmd' => $serviceClass::READ_SCORE, 'desc' => 'EA C4 - 查询开分码表+洗分码表+开分卡分数+机台分数', 'danger' => false],
                        ['name' => '读取押分', 'cmd' => $serviceClass::READ_BET, 'desc' => 'EA D8 - 查询总押分数+总得分数', 'danger' => false],
                        ['name' => '读取状态', 'cmd' => $serviceClass::READ_STATUS, 'desc' => 'EA D4 - 查询开分状态+洗分状态+转数+回补次数', 'danger' => false],
                    ],
                    '登入登出' => [
                        ['name' => '登入', 'cmd' => $serviceClass::LOGIN, 'desc' => 'EA C3 - 玩家登入机台（必须登入才能上下分）', 'danger' => false],
                        ['name' => '登出', 'cmd' => $serviceClass::LOGOUT, 'desc' => 'EA C5 - 玩家登出机台', 'danger' => false],
                    ],
                    '资金操作' => [
//                        ['name' => '上分', 'cmd' => $serviceClass::OPEN_ANY_POINT, 'desc' => 'A5 XX C0 - 上分指令（300分/次，输入开分次数）', 'danger' => false, 'has_input' => true, 'input_label' => '次数', 'default_value' => 1],
                        ['name' => '下分', 'cmd' => $serviceClass::WASH_POINT, 'desc' => 'A5 00 C1 - 下分指令（全部洗分）', 'danger' => true],
                    ],
                    '管理指令' => [
                        ['name' => '清除历史记录', 'cmd' => $serviceClass::ALL_DOWN, 'desc' => 'EA DE - ⚠️ 清除开洗分账+回补数', 'danger' => true],
                        ['name' => '故排（归0机板）', 'cmd' => $serviceClass::CHECK, 'desc' => 'A3 70 05 E0 F8 CE - ⚠️ 归0机板（保持登入状态）', 'danger' => true],
                        ['name' => '清除開洗分旗標', 'cmd' => $serviceClass::SSR_SIGNAL, 'desc' => 'EA EC - 清除開分旗標（D2→D0）或洗分旗標（D6→D5），使機台可接受下次開洗分（新版協議）', 'danger' => false],
                    ],
                ];
            } else {
                // ✅ 小淞钢珠（线下版 - 46协议）- 使用服务类常量
                $commandList = [
                    '查询指令' => [
                        ['name' => '查询当前分', 'cmd' => $serviceClass::MACHINE_POINT, 'desc' => '46 CE A2 - 查询机台目前分数', 'danger' => false],
                        ['name' => '查询得分WIN', 'cmd' => $serviceClass::MACHINE_SCORE, 'desc' => '46 CE A5 - 查询机台目前得分WIN', 'danger' => false],
                        ['name' => '查询剩余转数', 'cmd' => $serviceClass::MACHINE_TURN, 'desc' => '46 CE A6 - 查询机台目前剩余转数', 'danger' => false],
                        ['name' => '查询累积转数', 'cmd' => $serviceClass::WIN_NUMBER, 'desc' => '46 CE A9 - 查询机台累积转数', 'danger' => false],
                        ['name' => '查询外部码表', 'cmd' => $serviceClass::QUERY_EXTERNAL_TABLE, 'desc' => '46 CE AC - 查询外部开洗分码表', 'danger' => false],
                        ['name' => '查询大赏灯', 'cmd' => $serviceClass::QUERY_REWARD_LIGHT, 'desc' => '46 CE B8 - 查询大赏灯状态', 'danger' => false],
                    ],
                    '开分洗分' => [
//                        ['name' => '开任意分', 'cmd' => $serviceClass::OPEN_ANY_POINT, 'desc' => '46 CA - 开任意分数（300的倍数）', 'danger' => false, 'has_input' => true, 'input_label' => '分数', 'default_value' => 300],
                        ['name' => '洗分清零', 'cmd' => $serviceClass::WASH_ZERO, 'desc' => '46 CC - ⚠️ 洗分并清零', 'danger' => true],
                    ],
                    '转数操作' => [
                        ['name' => '分转转数1次', 'cmd' => $serviceClass::POINT_TO_TURN, 'desc' => '46 CE C1 - 分数变转数1次（上转）', 'danger' => false],
                        ['name' => '分数全变转数', 'cmd' => $serviceClass::TURN_UP_ALL, 'desc' => '46 CE CB - 分数全部变为转数', 'danger' => false],
                        ['name' => '转数转分1次', 'cmd' => $serviceClass::TURN_TO_POINT, 'desc' => '46 CE CA - 转数→分数（下转一次）', 'danger' => false],
                        ['name' => '转数全换分数', 'cmd' => $serviceClass::TURN_DOWN_ALL, 'desc' => '46 CE C9 - 转数全部换回分数', 'danger' => false],
                        ['name' => 'WIN换回分数', 'cmd' => $serviceClass::SCORE_TO_POINT, 'desc' => '46 CE C8 - 得分WIN换回分数', 'danger' => false],
                    ],
                    '控制指令' => [
                        ['name' => '启动机台', 'cmd' => $serviceClass::AUTO_UP_TURN, 'desc' => '46 CE CD - 启动机台（开始游戏）', 'danger' => false],
                        ['name' => '停止机台', 'cmd' => $serviceClass::AUTO_STOP, 'desc' => '46 CE CE - 停止机台', 'danger' => false],
                        ['name' => '连发PUSH', 'cmd' => $serviceClass::PUSH_THREE, 'desc' => '46 CE B6 - 连发PUSH', 'danger' => false],
                        ['name' => '单发PUSH', 'cmd' => $serviceClass::PUSH_ONE, 'desc' => '46 CE B2 - 单发PUSH', 'danger' => false],
                    ],
                    '管理指令' => [
                        ['name' => '开机', 'cmd' => $serviceClass::MACHINE_OPEN, 'desc' => '46 CE BE - 开机', 'danger' => false],
                        ['name' => '关机', 'cmd' => $serviceClass::MACHINE_CLOSE, 'desc' => '46 CE BC - 关机', 'danger' => false],
                        ['name' => '故障排除', 'cmd' => $serviceClass::CHECK, 'desc' => '46 CF B4 - 故障排除', 'danger' => false],
                        ['name' => '清除外部码表', 'cmd' => $serviceClass::CLEAR_EXTERNAL_BUTTON, 'desc' => '46 CC B3 - ⚠️ 清除外部按钮码表', 'danger' => true],
                        ['name' => '清除押得数值', 'cmd' => $serviceClass::CLEAR_LOG, 'desc' => '46 CC BA - ⚠️ 清除押得数值', 'danger' => true],
                    ],
                ];
            }
        }
        // 双美工控
        else if ($control_type === Machine::CONTROL_TYPE_MEI) {
            if ($game_type == GameType::TYPE_SLOT) {
                // ✅ 双美Slot（标准A2协议）- 使用服务类常量
                // 注意：指令已去掉A2前缀，sendCmd会自动添加
                $commandList = [
                    '查询指令' => [
                        ['name' => '读取开分卡', 'cmd' => $serviceClass::READ_SCORE, 'desc' => 'A2 21 - 查询开分卡分数', 'danger' => false],
                        ['name' => '读取CREDIT2', 'cmd' => $serviceClass::READ_CREDIT2, 'desc' => 'A2 22 - 查询CREDIT2分数', 'danger' => false],
                        ['name' => '读取押分', 'cmd' => $serviceClass::READ_BET, 'desc' => 'A2 23 - 查询当前BET押分', 'danger' => false],
                        ['name' => '读取得分', 'cmd' => $serviceClass::READ_WIN, 'desc' => 'A2 24 - 查询当前WIN得分', 'danger' => false],
                        ['name' => '读取BB', 'cmd' => $serviceClass::READ_BB, 'desc' => 'A2 25 - 查询BB次数', 'danger' => false],
                        ['name' => '读取RB', 'cmd' => $serviceClass::READ_RB, 'desc' => 'A2 26 - 查询RB次数', 'danger' => false],
                        ['name' => '读取开分表', 'cmd' => $serviceClass::OPEN_TABLE, 'desc' => 'A2 27 - 查询开分表数据', 'danger' => false],
                        ['name' => '读取洗分表', 'cmd' => $serviceClass::WASH_TABLE, 'desc' => 'A2 28 - 查询洗分表数据', 'danger' => false],
                    ],
//                    '开分指令' => [
//                        ['name' => '开分一次', 'cmd' => $serviceClass::OPEN_ONE, 'desc' => 'A2 41 - 开分1次（100分）', 'danger' => false],
//                        ['name' => '开分10次', 'cmd' => $serviceClass::OPEN_TEN, 'desc' => 'A2 42 - 开分10次（1000分）', 'danger' => false],
//                        ['name' => '开分5次', 'cmd' => $serviceClass::OPEN_FIVE, 'desc' => 'A2 49 - 开分5次（500分）', 'danger' => false],
//                        ['name' => '开任意分', 'cmd' => $serviceClass::OPEN_ANY_POINT, 'desc' => 'A2 4A - 开任意分数（可输入）', 'danger' => false, 'has_input' => true, 'input_label' => '分数', 'default_value' => 100],
//                    ],
                    '控制指令' => [
                        ['name' => '移分ON', 'cmd' => $serviceClass::MOVE_POINT_ON, 'desc' => 'A2 45 - 开启移分功能', 'danger' => false],
                        ['name' => '移分OFF', 'cmd' => $serviceClass::MOVE_POINT_OFF, 'desc' => 'A2 46 - 关闭移分功能', 'danger' => false],
                    ],
                    '管理指令' => [
                        ['name' => '洗分', 'cmd' => $serviceClass::WASH_POINT, 'desc' => 'A2 44 - ⚠️ 洗分操作', 'danger' => true],
                        ['name' => '洗分清零', 'cmd' => $serviceClass::WASH_ZERO, 'desc' => 'A2 43 - ⚠️ 洗分并清零', 'danger' => true],
                        ['name' => '清除统计', 'cmd' => $serviceClass::ALL_DOWN, 'desc' => 'A2 47 - ⚠️ 清除BET/WIN/BB/RB统计', 'danger' => true],
                    ],
                ];
            } else {
                // ✅ 双美钢珠（Jackpot）- 使用服务类常量
                $commandList = [
                    '查询指令' => [
                        ['name' => '读取当前分', 'cmd' => $serviceClass::MACHINE_POINT, 'desc' => 'A2 21 - 读取机台当前分数', 'danger' => false],
                        ['name' => '读取得分', 'cmd' => $serviceClass::MACHINE_SCORE, 'desc' => 'A2 22 - 读取机台当前得分', 'danger' => false],
                        ['name' => '读取转数', 'cmd' => $serviceClass::MACHINE_TURN, 'desc' => 'A2 23 - 读取机台当前转数', 'danger' => false],
                        ['name' => '读取对奖次数', 'cmd' => $serviceClass::WIN_NUMBER, 'desc' => 'A2 24 - 读取中洞对奖次数', 'danger' => false],
                        ['name' => '读取总开分', 'cmd' => $serviceClass::READ_OPEN_POINT, 'desc' => 'A2 25 - 读取总开分', 'danger' => false],
                        ['name' => '读取总下分', 'cmd' => $serviceClass::READ_WASH_POINT, 'desc' => 'A2 26 - 读取总下分', 'danger' => false],
                        ['name' => '读取BB Rush', 'cmd' => $serviceClass::BB_RUSH, 'desc' => 'A2 2B - 读取BB Rush状态', 'danger' => false],
                    ],
//                    '开分指令' => [
//                        ['name' => '开分一次', 'cmd' => $serviceClass::OPEN_ONE, 'desc' => 'A2 41 - 开分1次（100分）', 'danger' => false],
//                        ['name' => '开分10次', 'cmd' => $serviceClass::OPEN_TEN, 'desc' => 'A2 42 - 开分10次（1000分）', 'danger' => false],
//                        ['name' => '开任意分', 'cmd' => $serviceClass::OPEN_ANY_POINT, 'desc' => 'A2 4A - 开任意分数（可输入）', 'danger' => false, 'has_input' => true, 'input_label' => '分数', 'default_value' => 100],
//                    ],
                    '转数操作' => [
                        ['name' => '自动上转', 'cmd' => $serviceClass::AUTO_UP_TURN, 'desc' => 'A2 45 - 自动上转（开始游戏）', 'danger' => false],
                        ['name' => '上转一次', 'cmd' => $serviceClass::POINT_TO_TURN, 'desc' => 'A2 49 - 分数转转数（上转一次）', 'danger' => false],
                        ['name' => '下转一次', 'cmd' => $serviceClass::TURN_TO_POINT, 'desc' => 'A2 48 - 转数转分数（下转一次）', 'danger' => false],
                        ['name' => '全部上转', 'cmd' => $serviceClass::TURN_UP_ALL, 'desc' => 'A2 4C - 全部上转', 'danger' => false],
                        ['name' => '全部下转', 'cmd' => $serviceClass::TURN_DOWN_ALL, 'desc' => 'A2 47 - 全部下转', 'danger' => false],
                    ],
                    '控制指令' => [
                        ['name' => '大赏灯切换', 'cmd' => $serviceClass::REWARD_SWITCH, 'desc' => 'A2 2D - 大赏灯切换', 'danger' => false],
                        ['name' => 'PUSH停止', 'cmd' => $serviceClass::PUSH . $serviceClass::PUSH_STOP, 'desc' => 'A2 2E 00 - 停止PUSH', 'danger' => false],
                        ['name' => 'PUSH 1下', 'cmd' => $serviceClass::PUSH . $serviceClass::PUSH_ONE, 'desc' => 'A2 2E 01 - PUSH 1下', 'danger' => false],
                        ['name' => 'PUSH 2Hz', 'cmd' => $serviceClass::PUSH . $serviceClass::PUSH_TWO, 'desc' => 'A2 2E 02 - PUSH 1秒2下', 'danger' => false],
                        ['name' => 'PUSH 5Hz', 'cmd' => $serviceClass::PUSH . $serviceClass::PUSH_THREE, 'desc' => 'A2 2E 03 - PUSH 1秒5下', 'danger' => false],
                    ],
                    '管理指令' => [
                        ['name' => '洗分清零', 'cmd' => $serviceClass::WASH_ZERO, 'desc' => 'A2 43 - ⚠️ 洗分并清零', 'danger' => true],
                        ['name' => '洗分留余数', 'cmd' => $serviceClass::WASH_ZERO_REMAINDER, 'desc' => 'A2 44 - ⚠️ 洗分清零留余数', 'danger' => true],
                        ['name' => '重置预备转数', 'cmd' => $serviceClass::RESET_READY_TURN, 'desc' => 'A2 46 - 重置预备转入的转数', 'danger' => false],
                        ['name' => '得分转分数', 'cmd' => $serviceClass::SCORE_TO_POINT, 'desc' => 'A2 4B - 得分转分数', 'danger' => false],
                        ['name' => '开保转', 'cmd' => $serviceClass::OP_3, 'desc' => 'A2 4D - 开 OP_3 个保转', 'danger' => false],
                        ['name' => '清除开赠要求', 'cmd' => $serviceClass::CLEAR_GIVE, 'desc' => 'A2 4E - 清除开赠要求', 'danger' => true],
                        ['name' => '清除历史记录', 'cmd' => $serviceClass::CLEAR_LOG, 'desc' => 'A2 4F - ⚠️ 清除历史记录', 'danger' => true],
                    ],
                ];
            }
        }

        // 检测机台 TCP 在线状态（与列表一致，通过 gk_work API 批量查询）
        $isOnline = false;
        try {
            $result = MachineApiService::getAllOnlineStatus(
                departmentId: Admin::user()->department_id,
                adminId: Admin::id(),
                machineIds: [$machine->id]
            );
            if (is_array($result)) {
                foreach ($result as $item) {
                    if (isset($item['id']) && $item['id'] == $machine->id) {
                        $isOnline = (bool)($item['online'] ?? false);
                    }
                }
            }
        } catch (\Exception $e) {
            Log::warning('检测机台在线状态失败', ['machine_id' => $machine->id, 'error' => $e->getMessage()]);
        }

        // 获取玩家信息
        $playerInfo = null;
        if ($machine->gaming_user_id && $machine->gamingPlayer) {
            $playerInfo = [
                'id' => $machine->gamingPlayer->id,
                'username' => $machine->gamingPlayer->username,
                'nickname' => $machine->gamingPlayer->nickname ?? $machine->gamingPlayer->username,
            ];
        }

        // 获取机台当前数据（使用 MachineApiService）
        $machineData = [];
        try {
            $statusResult = MachineApiService::getMachineStatus($machine->id);
            if (isset($statusResult['data'])) {
                $machineData = $statusResult['data'];
            }
        } catch (\Exception $e) {
            Log::warning('获取机台数据失败', ['machine_id' => $machine->id, 'error' => $e->getMessage()]);
        }

        return admin_view(plugin()->webman->getPath() . '/views/command_test.vue')->attrs([
            'machine_id' => $machine->id,
            'machine_code' => $machine->code,
            'machine_name' => $machine->machineLabel->name ?? '',
            'control_type' => $machine->control_type,
            'control_type_name' => admin_trans('machine.control_type.' . $machine->control_type),
            'game_type' => $machine->type,
            'game_type_name' => $machine->type == GameType::TYPE_SLOT ? 'Slot' : '钢珠',
            'is_online' => $isOnline,
            'is_gaming' => $machine->gaming == 1,
            'domain' => $machine->domain,
            'port' => $machine->port,
            'player_info' => $playerInfo,
            'machine_data' => $machineData,
            'command_list' => $commandList,
            // 多语言数据
            'lang' => [
                'danger_command_title' => admin_trans('offline_machine.command_test.danger_command_title'),
                'danger_command_content' => admin_trans('offline_machine.command_test.danger_command_content'),
                'danger_command_desc' => admin_trans('offline_machine.command_test.danger_command_desc'),
                'danger_command_confirm' => admin_trans('offline_machine.command_test.danger_command_confirm'),
                'cancel' => admin_trans('offline_machine.command_test.cancel'),
                'confirm' => admin_trans('offline_machine.command_test.confirm'),
                'success' => admin_trans('offline_machine.command_test.success'),
                'failed' => admin_trans('offline_machine.command_test.failed'),
                'request_failed' => admin_trans('offline_machine.command_test.request_failed'),
                'machine_status' => admin_trans('offline_machine.command_test.machine_status'),
                'player_status' => admin_trans('offline_machine.command_test.player_status'),
                'current_data' => admin_trans('offline_machine.command_test.current_data'),
                'idle' => admin_trans('offline_machine.command_test.idle'),
                'gaming' => admin_trans('offline_machine.command_test.gaming'),
                'player_name' => admin_trans('offline_machine.command_test.player_name'),
                'refresh' => admin_trans('offline_machine.command_test.refresh'),
                'refreshing' => admin_trans('offline_machine.command_test.refreshing'),
                'refresh_success' => admin_trans('offline_machine.command_test.refresh_success'),
                'no_player' => admin_trans('offline_machine.command_test.no_player'),
            ],
        ]);
    }

    /**
     * 发送指令（供指令测试页面调用）
     * @auth true
     */
    /**
     * 发送指令并等待解析回复（新增方法）
     *
     * 此方法会发送指令到机台，等待回复，并返回解析后的数据
     *
     * @return array
     */
    public function sendCommand()
    {
        try {
            $machineId = request()->post('machine_id');
            $cmd = request()->post('cmd');
            $cmdName = request()->post('cmd_name');
            $data = (int) request()->post('data', 0); // ✅ 指令参数（开任意分等需要）
            $timeout = (int) request()->post('timeout', 10); // 超时时间，默认10秒（增加容忍TCP分包延迟）

            if (!$machineId || !$cmd) {
                \support\Log::error('sendCommand 缺少必要参数', [
                    'machine_id' => $machineId,
                    'cmd' => $cmd,
                ]);
                return json(['code' => 0, 'msg' => '缺少必要参数', 'data' => []]);
            }

            // 查找机台
            $machine = Machine::find($machineId);
            if (!$machine) {
                \support\Log::error('sendCommand 机台不存在', [
                    'machine_id' => $machineId,
                ]);
                return json(['code' => 0, 'msg' => '机台不存在', 'data' => []]);
            }

            // 开分指令已停用（MEI: 41/42/49/4a；SONG Slot: a5；SONG 钢珠: 46ca）
            $blockedCmds = ['41', '42', '49', '4a', 'a5', '46ca'];
            if (in_array(strtolower($cmd), $blockedCmds)) {
                return json(['code' => 0, 'msg' => admin_trans('machine_action.open_score_disabled'), 'data' => []]);
            }

            // ✅ 小淞线下Slot特殊处理：上分指令输入次数需转换为分数
            // 条件：Slot机台 + 小淞工控 + 线下版 + 上分指令(a5)
            $originalData = $data;
            if ($machine->type == GameType::TYPE_SLOT
                && $machine->control_type == Machine::CONTROL_TYPE_SONG
                && $machine->machine_source == Machine::MACHINE_SOURCE_OFFLINE
                && $cmd === 'a5') {
                // 输入的是次数，需要转换为分数（300分/次，OPEN_UNIT=300）
                $data = $data * 300;

                \support\Log::info('小淞线下Slot上分次数转换', [
                    'machine_id' => $machineId,
                    'input_times' => $originalData,
                    'converted_score' => $data,
                ]);
            }

            // 记录日志
            \support\Log::info('线下机台指令测试（等待回复）', [
                'admin_id' => Admin::id(),
                'machine_id' => $machineId,
                'machine_code' => $machine->code,
                'cmd' => $cmd,
                'cmd_name' => $cmdName,
                'data' => $data,  // ✅ 记录参数值（已转换）
                'original_data' => $originalData,  // 记录原始输入
                'timeout' => $timeout,
            ]);

            // 调用 gk_work API 发送指令并等待解析回复
            $result = MachineApiService::executeAction(
                $machineId,
                'send_raw_cmd_with_reply', // 使用新的 action
                [
                    'cmd' => $cmd,
                    'data' => $data,  // ✅ 传递参数值（开任意分等需要）
                    'is_system' => 0,
                    'timeout' => $timeout,
                ],
                Admin::id()
            );

            if ($result['timeout'] ?? false) {
                return json([
                    'code' => 0,
                    'msg' => '指令发送成功，但等待回复超时',
                    'data' => array_merge(
                        ['cmd_name' => $cmdName],
                        is_array($result) ? $result : ['result' => $result]
                    )
                ]);
            }

            return json([
                'code' => 1,
                'msg' => '指令发送成功，已收到回复',
                'data' => array_merge(
                    ['cmd_name' => $cmdName],
                    is_array($result) ? $result : ['result' => $result]
                )
            ]);

        } catch (\Exception $e) {
            \support\Log::error('线下机台指令测试失败', [
                'admin_id' => Admin::id(),
                'machine_id' => request()->post('machine_id'),
                'cmd' => request()->post('cmd'),
                'error' => $e->getMessage(),
            ]);

            return json(['code' => 0, 'msg' => '指令发送失败: ' . $e->getMessage(), 'data' => []]);
        }
    }

    /**
     * 刷新机台数据（供指令测试页面调用）
     * @auth true
     */
    public function refreshMachineData()
    {
        try {
            $machineId = request()->post('machine_id');

            if (!$machineId) {
                return json(['code' => 0, 'msg' => '缺少机台ID', 'data' => []]);
            }

            // 查找机台
            $machine = Machine::with('gamingPlayer')->find($machineId);
            if (!$machine) {
                return json(['code' => 0, 'msg' => '机台不存在', 'data' => []]);
            }

            // 检测在线状态（与列表一致，通过 gk_work API 批量查询）
            $isOnline = false;
            try {
                $result = MachineApiService::getAllOnlineStatus(
                    departmentId: Admin::user()->department_id,
                    adminId: Admin::id(),
                    machineIds: [$machine->id]
                );
                if (is_array($result)) {
                    foreach ($result as $item) {
                        if (isset($item['id']) && $item['id'] == $machine->id) {
                            $isOnline = (bool)($item['online'] ?? false);
                        }
                    }
                }
            } catch (\Exception $e) {
                Log::warning('检测机台在线状态失败', ['machine_id' => $machine->id, 'error' => $e->getMessage()]);
            }

            // 获取玩家信息
            $playerInfo = null;
            if ($machine->gaming_user_id && $machine->gamingPlayer) {
                $playerInfo = [
                    'id' => $machine->gamingPlayer->id,
                    'username' => $machine->gamingPlayer->username,
                    'nickname' => $machine->gamingPlayer->nickname ?? $machine->gamingPlayer->username,
                ];
            }

            // 获取机台当前数据
            $machineData = [];
            try {
                $statusResult = MachineApiService::getMachineStatus($machine->id);
                if (isset($statusResult['data'])) {
                    $machineData = $statusResult['data'];
                }
            } catch (\Exception $e) {
                Log::warning('获取机台数据失败', ['machine_id' => $machine->id, 'error' => $e->getMessage()]);
            }

            return json([
                'code' => 1,
                'msg' => '刷新成功',
                'data' => [
                    'is_online' => $isOnline,
                    'is_gaming' => $machine->gaming == 1,
                    'player_info' => $playerInfo,
                    'machine_data' => $machineData,
                ]
            ]);

        } catch (\Exception $e) {
            Log::error('刷新机台数据失败', [
                'machine_id' => request()->post('machine_id'),
                'error' => $e->getMessage(),
            ]);
            return json(['code' => 0, 'msg' => '刷新失败: ' . $e->getMessage(), 'data' => []]);
        }
    }
}
