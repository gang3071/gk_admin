<?php

namespace addons\webman\model;

use Illuminate\Database\Eloquent\Model;

/**
 * 玩家實體機台日明細（由 gk_work 行為分析任務寫入，後台唯讀）
 *
 * @property int $id
 * @property int $player_id
 * @property string $stat_date
 * @property int $machine_id
 * @property int $machine_type
 * @property int $use_cnt
 * @property float $open_amt
 *
 * @package addons\webman\model
 * @table player_machine_daily
 */
class PlayerMachineDaily extends Model
{
    public $timestamps = false;

    protected $table = 'player_machine_daily';

    protected $guarded = [];

    protected $casts = [
        'player_id' => 'int',
        'machine_id' => 'int',
        'machine_type' => 'int',
        'use_cnt' => 'int',
        'open_amt' => 'float',
    ];
}
