<?php

namespace addons\webman\model;

use addons\webman\traits\DataPermissions;
use addons\webman\traits\HasDateTimeFormatter;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * 店家交班记录模型
 *
 * @property int $id 主键ID
 * @property int $department_id 部门/渠道ID
 * @property int $bind_admin_user_id 绑定的管理员用户ID（代理/店家）
 * @property string $start_time 统计开始时间
 * @property string $end_time 统计结束时间
 * @property float $machine_amount 投钞金额（纸币金额）
 * @property int $machine_point 投钞点数
 * @property float $total_in 总收入（送分金额）
 * @property float $total_out 总支出（取分金额）
 * @property float $open_score_amount 开分金额汇总
 * @property float $ticket_open_score_amount 开票金额汇总
 * @property float $incoming_ticket_amount 入票金额汇总(原开票+后台核销)
 * @property float $redeem_amount 核销金额汇总(后台核销)
 * @property float $redeem_machine_amount 机台核销金额汇总(核销金额-入票用)
 * @property float $channel_withdrawal_amount 洗分金额汇总
 * @property float $ticket_redeem_amount 出卷金额汇总
 * @property float $ticket_unredeemed_amount 未核销汇总(出卷-核销)
 * @property float $experience_coupon_amount 体验券汇总
 * @property float $welfare_coupon_amount 福利券汇总
 * @property float $counter_ticket_amount 柜台开票金额
 * @property float $counter_redeem_amount 柜台核销金额（开分类型票后台核销）
 * @property float $storage_ticket_purchase 储值机购票金额（source_type=purchase）
 * @property float $storage_recharge 储值机储值金额（投钞类型，source=storage_recharge）
 * @property float $lottery_amount 彩金发放金额（TYPE_LOTTERY=13）
 * @property float $activity_bonus_amount 活动奖励金额（TYPE_ACTIVITY_BONUS=10）
 * @property float $lottery_ticket_reward_amount 摸奖券中奖奖励金额（TYPE_LOTTERY_TICKET_REWARD=33）
 * @property float $red_packet_reward_amount 红包墙奖励金额（TYPE_RED_PACKET_REWARD=41）
 * @property float $spin_reward_amount 轉數活動獎勵金額（TYPE_SPIN_REWARD=42）
 * @property float $electronic_game_bet_amount 电子游戏打码量
 * @property float $machine_bet_amount 机器打码量
 * @property float $machine_open_point_total 实体机台上分总计
 * @property float $machine_wash_point_total 实体机台下分总计
 * @property float $machine_profit_total 实体机台利润总计（上分-下分）
 * @property float $machine_score_total 实体机台得分总计
 * @property float $ticket_record_total_score 出票记录总金额
 * @property float $ticket_redeem_backend_used_score 核销记录后台使用金额
 * @property float $birthday_bonus_amount VIP生日礼金金额
 * @property float $upgrade_bonus_amount VIP升级礼金金额
 * @property float $activity_give_amount 活动外增金额（TYPE_ACTIVITY_GIVE=38）
 * @property float $total_profit_amount 总利润（总收入 - 总支出）
 * @property int $is_auto_shift 是否自动交班（0=手动交班，1=自动交班）
 * @property int $auto_shift_log_id 自动交班日志ID（关联 store_auto_shift_log.id，仅自动交班时有值）
 * @property int $user_id 审核人员ID（手动交班时的操作人）
 * @property string $user_name 审核人员名称
 * @property string $created_at 创建时间
 * @property string $updated_at 更新时间
 *
 * @property-read AdminUser $user 关联的审核人员（管理员）
 * @property-read AdminUser $bindAdminUser 关联的绑定管理员用户（代理/店家）
 * @property-read Channel $channel 关联的部门/渠道
 *
 * @package addons\webman\model
 */
class StoreAgentShiftHandoverRecord extends Model
{
    use HasDateTimeFormatter, DataPermissions;
    
    //数据权限字段
    protected $dataAuth = ['department_id' => 'department_id'];
    
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        
        $this->setTable(plugin()->webman->config('database.store_agent_shift_handover_record_table'));
    }
    
    /**
     * 管理员用户
     * @return BelongsTo
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(plugin()->webman->config('database.user_model'), 'user_id')->withTrashed();
    }
    
    /**
     * 渠道信息
     * @return BelongsTo
     */
    public function channel(): BelongsTo
    {
        return $this->belongsTo(plugin()->webman->config('database.channel_model'), 'department_id',
            'department_id')->withTrashed();
    }

    /**
     * 绑定的代理/店家
     * @return BelongsTo
     */
    public function bindAdminUser(): BelongsTo
    {
        return $this->belongsTo(AdminUser::class, 'bind_admin_user_id');
    }

    /**
     * 设备明细
     * @return HasMany
     */
    public function deviceDetails(): HasMany
    {
        return $this->hasMany(StoreShiftDeviceDetail::class, 'shift_record_id');
    }

    /**
     * 实体机台明细
     * @return HasMany
     */
    public function machineDetails(): HasMany
    {
        return $this->hasMany(StoreShiftMachineDetail::class, 'shift_record_id');
    }
}
