<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 摸奖券活动打码范围配置
 *
 * ref_id 为多态外键，语义由 scope_type 决定：
 * - department       → admin_users.id（门店，type=4）
 * - machine_category → machine_category.id
 * - game_platform    → game_platform.id
 *
 * 活动无任何 scope 记录时视为「全部打码均计算」（存量活动兜底口径）。
 */
class LotteryTicketWagerScope extends Model
{
    use HasDateTimeFormatter;

    const TYPE_MACHINE_CATEGORY = 'machine_category';
    const TYPE_GAME_PLATFORM    = 'game_platform';
    const TYPE_DEPARTMENT       = 'department';

    protected $table = 'lottery_ticket_wager_scope';

    protected $fillable = [
        'activity_id', 'scope_type', 'ref_id', 'game_ids',
    ];

    protected $casts = [
        'game_ids' => 'array',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(LotteryTicketActivity::class, 'activity_id');
    }
}
