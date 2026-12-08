<?php

namespace addons\webman\model;

use Illuminate\Database\Eloquent\Model;

/**
 * 玩家電子遊戲廠商日明細（由 gk_work 行為分析任務寫入，後台唯讀）
 *
 * @property int $id
 * @property int $player_id
 * @property string $stat_date
 * @property int $platform_id
 * @property int $game_cnt
 * @property float $bet_amt
 * @property float $win_amt
 *
 * @package addons\webman\model
 * @table player_platform_daily
 */
class PlayerPlatformDaily extends Model
{
    public $timestamps = false;

    protected $table = 'player_platform_daily';

    protected $guarded = [];

    protected $casts = [
        'player_id' => 'int',
        'platform_id' => 'int',
        'game_cnt' => 'int',
        'bet_amt' => 'float',
        'win_amt' => 'float',
    ];
}
