<?php

namespace addons\webman\model;

use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 轉數獎勵活動參與店家
 *
 * @property int $id
 * @property int $activity_id
 * @property int $store_admin_id
 */
class MachineSpinActivityStore extends Model
{
    use HasDateTimeFormatter;

    protected $table = 'machine_spin_activity_store';

    protected $fillable = [
        'activity_id',
        'store_admin_id',
    ];

    protected $casts = [
        'activity_id'    => 'integer',
        'store_admin_id' => 'integer',
    ];

    public function activity(): BelongsTo
    {
        return $this->belongsTo(MachineSpinActivity::class, 'activity_id')->withTrashed();
    }

    public function storeAdmin(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'store_admin_id');
    }
}
