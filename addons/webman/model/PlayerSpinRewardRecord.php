<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 玩家轉數獎勵發放記錄
 *
 * @property int    $id
 * @property int    $player_id
 * @property int    $activity_id
 * @property int    $machine_id
 * @property int    $session_id
 * @property int    $spin_count_trigger
 * @property int    $reward_times
 * @property int    $reward_type
 * @property float  $reward_points
 * @property float  $reward_amount
 * @property int    $delivery_record_id
 * @property int    $points_record_id
 * @property string $created_at
 */
class PlayerSpinRewardRecord extends Model
{
    use HasDateTimeFormatter;

    protected $table = 'player_spin_reward_record';

    public const UPDATED_AT = null;

    protected $fillable = [
        'player_id',
        'activity_id',
        'machine_id',
        'session_id',
        'spin_count_trigger',
        'reward_times',
        'reward_type',
        'reward_points',
        'reward_amount',
        'delivery_record_id',
        'points_record_id',
        'created_at',
    ];

    protected $casts = [
        'player_id'          => 'integer',
        'activity_id'        => 'integer',
        'machine_id'         => 'integer',
        'session_id'         => 'integer',
        'spin_count_trigger' => 'integer',
        'reward_times'       => 'integer',
        'reward_type'        => 'integer',
        'reward_points'      => 'float',
        'reward_amount'      => 'float',
        'delivery_record_id' => 'integer',
        'points_record_id'   => 'integer',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MachineSpinActivity::class, 'activity_id')->withTrashed();
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id')->withTrashed();
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id')->withTrashed();
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(PlayerSpinSession::class, 'session_id');
    }
}
