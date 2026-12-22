<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class RedPacketActivity extends Model
{
    use SoftDeletes, HasDateTimeFormatter;

    const STATUS_DRAFT  = 'draft';
    const STATUS_ACTIVE = 'active';
    const STATUS_ENDED  = 'ended';

    protected $table = 'red_packet_activity';

    protected $fillable = [
        'department_id', 'name', 'description', 'banner_url', 'wager_per_chance',
        'max_pending_chances', 'total_slots',
        'claimed_count', 'chance_issued_count', 'start_at', 'end_at',
        'status', 'generated_at',
    ];

    protected $casts = [
        'wager_per_chance'    => 'decimal:2',
        'max_pending_chances' => 'integer',
    ];

    public function prizeConfigs(): HasMany
    {
        return $this->hasMany(RedPacketPrizeConfig::class, 'activity_id')->orderBy('sort');
    }

    public function slots(): HasMany
    {
        return $this->hasMany(RedPacketSlot::class, 'activity_id');
    }

    public function chances(): HasMany
    {
        return $this->hasMany(RedPacketChance::class, 'activity_id');
    }

    public function wagerScopes(): HasMany
    {
        return $this->hasMany(RedPacketWagerScope::class, 'activity_id');
    }

    public function isGenerated(): bool
    {
        return !empty($this->generated_at);
    }

    public static function getStatusText(string $status): string
    {
        return [
            self::STATUS_DRAFT  => '草稿',
            self::STATUS_ACTIVE => '進行中',
            self::STATUS_ENDED  => '已結束',
        ][$status] ?? $status;
    }
}
