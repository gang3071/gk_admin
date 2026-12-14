<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RedPacketSlot extends Model
{
    use HasDateTimeFormatter;

    const STATUS_AVAILABLE = 'available';
    const STATUS_CLAIMED   = 'claimed';

    protected $table = 'red_packet_slot';

    protected $fillable = [
        'activity_id', 'slot_index', 'prize_type', 'prize_value',
        'prize_name', 'prize_image', 'status', 'claimed_player_id',
        'claimed_at', 'physical_delivered', 'physical_delivered_at',
    ];

    protected $casts = [
        'prize_value'        => 'decimal:2',
        'physical_delivered' => 'boolean',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(RedPacketActivity::class, 'activity_id');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'claimed_player_id');
    }
}
