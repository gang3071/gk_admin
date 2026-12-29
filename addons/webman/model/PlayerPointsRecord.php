<?php

namespace addons\webman\model;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * 玩家积分变动记录模型
 *
 * @property int $id
 * @property int $player_id
 * @property int $department_id
 * @property int $type
 * @property string $source
 * @property float $points
 * @property float $points_before
 * @property float $points_after
 * @property string $remark
 * @property int|null $admin_id
 * @property string|null $admin_name
 * @property string|null $admin_ip
 * @property string $created_at
 */
class PlayerPointsRecord extends Model
{
    protected $table = 'player_points_record';

    public $timestamps = false;

    // 类型常量
    const TYPE_BETTING_SUMMARY = 1;  // 打码汇总
    const TYPE_EXCHANGE = 2;         // 兑换消耗
    const TYPE_EXPIRE = 3;           // 过期扣除
    const TYPE_ADMIN_ADJUST = 4;     // 后台调整
    const TYPE_ACTIVITY = 5;         // 活动奖励
    const TYPE_REFUND = 6;           // 订单退款
    const TYPE_POINTS_ADD = 7;       // 增加积分
    const TYPE_POINTS_DEDUCT = 8;    // 扣除积分
    const TYPE_POINTS_FREEZE = 9;    // 冻结积分
    const TYPE_POINTS_UNFREEZE = 10; // 解冻积分
    const TYPE_TRANSFER_OUT = 11;    // 积分转赠（送出）
    const TYPE_TRANSFER_IN = 12;     // 积分转赠（收入）
    const TYPE_STEEL_BALL_JACKPOT = 13; // 钢珠下珠赠送积分
    const TYPE_PROMOTE_POINTS = 14;  // 推广积分（上级收入）
    const TYPE_PROMOTE_DEDUCT = 15;  // 推广积分抽成（下级扣除）
    const TYPE_RED_PACKET = 16;     // 紅包牆積分獎勵
    const TYPE_SPIN_ACTIVITY = 17;  // 轉數獎勵活動積分

    // 来源常量
    const SOURCE_BETTING_SUMMARY = 'betting_summary';
    const SOURCE_EXCHANGE = 'exchange';
    const SOURCE_EXPIRE = 'expire';
    const SOURCE_ADMIN = 'admin';
    const SOURCE_ACTIVITY = 'activity';
    const SOURCE_REFUND = 'refund';
    const SOURCE_POINTS = 'points';
    const SOURCE_STEEL_BALL = 'steel_ball';
    const SOURCE_PROMOTE_POINTS = 'children_points'; // 推广积分
    const SOURCE_RED_PACKET = 'red_packet';          // 紅包牆
    const SOURCE_SPIN_ACTIVITY = 'spin_activity';    // 轉數獎勵活動

    protected $fillable = [
        'player_id',
        'department_id',
        'type',
        'source',
        'points',
        'points_before',
        'points_after',
        'remark',
        'admin_id',
        'admin_name',
        'admin_ip',
        'batch_id',
        'created_at',
    ];

    protected $casts = [
        'player_id' => 'integer',
        'department_id' => 'integer',
        'type' => 'integer',
        'points' => 'float',
        'points_before' => 'float',
        'points_after' => 'float',
        'admin_id' => 'integer',
    ];

    protected $appends = ['type_desc'];

    /**
     * 类型描述
     */
    public function getTypeDescAttribute(): string
    {
        $types = [
            self::TYPE_BETTING_SUMMARY => admin_trans('player_points.type.' . self::TYPE_BETTING_SUMMARY),
            self::TYPE_EXCHANGE => admin_trans('player_points.type.' . self::TYPE_EXCHANGE),
            self::TYPE_EXPIRE => admin_trans('player_points.type.' . self::TYPE_EXPIRE),
            self::TYPE_ADMIN_ADJUST => admin_trans('player_points.type.' . self::TYPE_ADMIN_ADJUST),
            self::TYPE_ACTIVITY => admin_trans('player_points.type.' . self::TYPE_ACTIVITY),
            self::TYPE_REFUND => admin_trans('player_points.type.' . self::TYPE_REFUND),
            self::TYPE_POINTS_ADD => admin_trans('player_points.type.' . self::TYPE_POINTS_ADD),
            self::TYPE_POINTS_DEDUCT => admin_trans('player_points.type.' . self::TYPE_POINTS_DEDUCT),
            self::TYPE_POINTS_FREEZE    => admin_trans('player_points.type.' . self::TYPE_POINTS_FREEZE),
            self::TYPE_POINTS_UNFREEZE  => admin_trans('player_points.type.' . self::TYPE_POINTS_UNFREEZE),
            self::TYPE_TRANSFER_OUT     => admin_trans('player_points.type.' . self::TYPE_TRANSFER_OUT),
            self::TYPE_TRANSFER_IN          => admin_trans('player_points.type.' . self::TYPE_TRANSFER_IN),
            self::TYPE_STEEL_BALL_JACKPOT   => admin_trans('player_points.type.' . self::TYPE_STEEL_BALL_JACKPOT),
            self::TYPE_PROMOTE_POINTS       => admin_trans('player_points.type.' . self::TYPE_PROMOTE_POINTS),
            self::TYPE_PROMOTE_DEDUCT       => admin_trans('player_points.type.' . self::TYPE_PROMOTE_DEDUCT),
            self::TYPE_RED_PACKET           => admin_trans('player_points.type.' . self::TYPE_RED_PACKET),
            self::TYPE_SPIN_ACTIVITY        => admin_trans('player_points.type.' . self::TYPE_SPIN_ACTIVITY),
        ];

        return $types[$this->type] ?? admin_trans('admin.unknown', [], 'Unknown');
    }

    /**
     * 关联玩家
     */
    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'player_id', 'id');
    }
}
