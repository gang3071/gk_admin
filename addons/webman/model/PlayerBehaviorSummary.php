<?php

namespace addons\webman\model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 玩家行為彙總（每日由 gk_work PlayerBehaviorDailyJob 更新）
 *
 * @property int player_id
 * @property int store_admin_id
 * @property int department_id
 * @property int player_source
 * @property string last_active_at
 * @property int inactive_days
 * @property int behavior_tag
 *
 * @package addons\webman\model
 * @table player_behavior_summary
 */
class PlayerBehaviorSummary extends Model
{
    public $timestamps = false;

    /** 主鍵 */
    protected $primaryKey = 'player_id';

    public $incrementing = false;

    protected $guarded = [];

    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->setTable(plugin()->webman->config('database.player_behavior_summary_table'));
    }

    /**
     * 玩家
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id')->withTrashed();
    }

    /**
     * 店家管理員
     */
    public function storeAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'store_admin_id');
    }
}
