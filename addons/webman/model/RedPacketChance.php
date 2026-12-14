<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RedPacketChance extends Model
{
    use HasDateTimeFormatter;

    const SOURCE_WAGER  = 'wager';
    const SOURCE_MANUAL = 'manual';

    protected $table = 'red_packet_chance';

    protected $fillable = [
        'activity_id', 'player_id', 'source', 'is_used', 'used_slot_id', 'used_at',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(RedPacketActivity::class, 'activity_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id');
    }

    public function usedSlot(): BelongsTo
    {
        return $this->belongsTo(RedPacketSlot::class, 'used_slot_id');
    }
}
