<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 玩家轉數獎勵當局 Session
 *
 * @property int    $id
 * @property int    $player_id
 * @property int    $machine_id
 * @property int    $activity_id
 * @property int    $spin_count
 * @property int    $reward_times
 * @property string $session_started_at
 * @property string $last_spin_at
 * @property string $ended_at
 * @property int    $end_reason
 * @property int    $status
 */
class PlayerSpinSession extends Model
{
    use HasDateTimeFormatter;

    protected $table = 'player_spin_session';

    public const STATUS_ACTIVE = 1;
    public const STATUS_ENDED  = 0;

    public const END_REASON_LEAVE   = 1;
    public const END_REASON_DOWN    = 2;
    public const END_REASON_OFFLINE = 3;

    protected $fillable = [
        'player_id',
        'machine_id',
        'activity_id',
        'spin_count',
        'reward_times',
        'session_started_at',
        'last_spin_at',
        'ended_at',
        'end_reason',
        'status',
    ];

    protected $casts = [
        'player_id'    => 'integer',
        'machine_id'   => 'integer',
        'activity_id'  => 'integer',
        'spin_count'   => 'integer',
        'reward_times' => 'integer',
        'end_reason'   => 'integer',
        'status'       => 'integer',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MachineSpinActivity::class, 'activity_id')->withTrashed();
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id');
    }

    public function machine(): BelongsTo
    {
        return $this->belongsTo(Machine::class, 'machine_id')->withTrashed();
    }
}
