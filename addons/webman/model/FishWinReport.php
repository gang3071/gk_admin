<?php

namespace addons\webman\model;

use Illuminate\Database\Eloquent\Model;

/**
 * Class FishWinReport
 * @property int    id
 * @property string batch_id      批次号（唯一，幂等键）
 * @property int    machine_id    machine 表主键
 * @property string machine_code  机台编号
 * @property int    seat          炮台编号（1-8）
 * @property int    player_id     玩家 ID
 * @property int    report_start  批次起始时间戳
 * @property int    report_end    批次结束时间戳
 * @property int    chip_amount   本批次发炮总押注（分）
 * @property int    win_amount    本批次总中奖分数
 * @property int    shot_count    发炮次数
 * @property int    win_count     中奖次数
 * @property string shots         发炮明细 JSON
 * @property string wins          中奖明细 JSON
 * @property string created_at
 * @package addons\webman\model
 */
class FishWinReport extends Model
{
    protected $table      = 'fish_win_report';
    public    $timestamps = false; // 只有 created_at，无 updated_at

    protected $casts = [
        'shots' => 'array',
        'wins'  => 'array',
    ];
}
