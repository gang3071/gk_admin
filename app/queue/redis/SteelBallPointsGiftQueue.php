<?php

namespace app\queue\redis;

use addons\webman\model\Machine;
use addons\webman\model\PlayerPointsRecord;
use addons\webman\model\StoreSetting;
use addons\webman\service\PlayerPointsService;
use support\Log;
use Webman\RedisQueue\Consumer;

class SteelBallPointsGiftQueue implements Consumer
{
    public $queue = 'steel-ball-points-gift';
    public $connection = 'default';

    public function consume($data): void
    {
        $playerId     = (int)($data['player_id'] ?? 0);
        $departmentId = (int)($data['department_id'] ?? 0);
        $storeAdminId = (int)($data['store_admin_id'] ?? 0);
        $score        = (int)($data['score'] ?? 0);
        $machineId    = (int)($data['machine_id'] ?? 0);

        if ($playerId <= 0 || $storeAdminId <= 0 || $score <= 0) {
            Log::warning('SteelBallPointsGiftQueue: 参数无效', $data);
            return;
        }

        $setting = StoreSetting::query()
            ->where('admin_user_id', $storeAdminId)
            ->where('feature', 'steel_ball_points_gift')
            ->first();

        if (!$setting || $setting->status != 1) {
            return;
        }

        $basePoints = (int)$setting->num;

        if ($basePoints <= 0) {
            return;
        }

        // 依機台比值換算：floor(配置值 * odds_x / odds_y)
        // 1:1→原值, 1:2→減半, 2:1→加倍；機台不存在或未配置比值則不送
        $machine = $machineId > 0 ? Machine::withTrashed()->find($machineId) : null;
        $oddsX   = (float)($machine->odds_x ?? 0);
        $oddsY   = (float)($machine->odds_y ?? 0);

        if (!$machine || $oddsX <= 0 || $oddsY <= 0) {
            Log::warning('SteelBallPointsGiftQueue: 機台不存在或未配置比值，跳過積分贈送', [
                'player_id'  => $playerId,
                'machine_id' => $machineId,
            ]);
            return;
        }

        $points = (int)floor($basePoints * $oddsX / $oddsY);

        try {
            $result = PlayerPointsService::addPoints(
                $playerId,
                $points,
                '鋼珠下珠贈送積分',
                ['admin_id' => 0, 'admin_name' => 'system', 'admin_ip' => ''],
                PlayerPointsRecord::TYPE_STEEL_BALL_JACKPOT,
                PlayerPointsRecord::SOURCE_STEEL_BALL
            );
            Log::info('SteelBallPointsGiftQueue: 积分赠送成功', [
                'player_id'     => $playerId,
                'machine_id'    => $machineId,
                'department_id' => $departmentId,
                'score'         => $score,
                'base_points'   => $basePoints,
                'odds'          => "{$oddsX}:{$oddsY}",
                'points'        => $points,
            ]);

            // 推送积分弹窗（ws，与 gk_api 积分转赠同消息结构）
            // 推送失败不影响业务
            try {
                sendSocketMessage('player-' . $playerId, [
                    'msg_type'         => 'player_points',
                    'player_id'        => $playerId,
                    'source'           => 'steel_ball_gift',
                    'points'           => $points,
                    'available_points' => (float)($result['available_points'] ?? 0),
                    'total_points'     => (float)($result['total_points'] ?? 0),
                    'remark'           => '鋼珠下珠贈送積分',
                    'timestamp'        => time(),
                ]);
            } catch (\Throwable $pushError) {
                Log::warning('SteelBallPointsGiftQueue: 积分弹窗推送失败', [
                    'player_id' => $playerId,
                    'error'     => $pushError->getMessage(),
                ]);
            }
        } catch (\Throwable $e) {
            Log::error('SteelBallPointsGiftQueue: 积分赠送失败', [
                'player_id' => $playerId,
                'score'     => $score,
                'error'     => $e->getMessage(),
            ]);
        }
    }
}
