<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RedPacketWagerScope extends Model
{
    use HasDateTimeFormatter;

    const TYPE_MACHINE_CATEGORY = 'machine_category';
    const TYPE_GAME_PLATFORM    = 'game_platform';
    const TYPE_DEPARTMENT       = 'department';

    protected $table = 'red_packet_wager_scope';

    protected $fillable = [
        'activity_id', 'scope_type', 'ref_id', 'game_ids',
    ];

    protected $casts = [
        'game_ids' => 'array',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(RedPacketActivity::class, 'activity_id');
    }
}
