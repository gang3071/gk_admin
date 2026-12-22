<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RedPacketPrizeConfig extends Model
{
    use HasDateTimeFormatter;

    const TYPE_BALANCE        = 'balance';
    const TYPE_POINTS         = 'points';
    const TYPE_LOTTERY_TICKET = 'lottery_ticket';
    const TYPE_PHYSICAL       = 'physical';
    const TYPE_EMPTY          = 'empty';

    protected $table = 'red_packet_prize_config';

    protected $fillable = [
        'activity_id', 'prize_type', 'prize_value', 'prize_name',
        'prize_description', 'prize_image', 'quantity', 'sort',
    ];

    protected $casts = [
        'prize_value' => 'decimal:2',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(RedPacketActivity::class, 'activity_id');
    }

    public static function getTypeText(string $type): string
    {
        return [
            self::TYPE_BALANCE        => '遊戲餘額',
            self::TYPE_POINTS         => '積分',
            self::TYPE_LOTTERY_TICKET => '摸獎券',
            self::TYPE_PHYSICAL       => '實體獎品',
            self::TYPE_EMPTY          => '空紅包',
        ][$type] ?? $type;
    }
}
