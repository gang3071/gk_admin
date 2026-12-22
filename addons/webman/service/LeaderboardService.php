<?php

namespace addons\webman\service;

use addons\webman\model\AdminUser;
use addons\webman\model\Leaderboard;
use addons\webman\model\LeaderboardEntry;
use addons\webman\model\Machine;
use addons\webman\model\Notice;
use addons\webman\model\Player;
use addons\webman\model\SystemSetting;
use Carbon\Carbon;
use support\Db;
use support\Log;
use Throwable;

/**
 * 排行榜服務
 *
 * 職責：
 * - 結算週榜 / 月榜（即時刷新當期 + 定案已結束的期；只算，不發錢）
 * - 結算 VIP 總榜（依 VIP 等級、同等級比分數；不發獎）
 * - 發放獎勵（發到錢包 + 寫錢包異動紀錄 + 寫玩家通知）
 *
 * 資料表：leaderboard、leaderboard_entry
 * 設定來源：system_setting（feature 以 leaderboard_ 開頭，content 為 JSON）
 *
 * 計分口徑（與後台一致）：
 * - 遊戲記錄：play_game_record，已結算＋未結算投注（settlement_status IN (0,1)）加總 bet
 * - 上下分報表：player_game_log，加總 chip_amount（打碼量，斯洛／鋼珠／漁機）
 *
 * 期間口徑：當期進行中（本週一08:00~下週一08:00 / 本月1號08:00~下月1號08:00）
 * - 每 30 分鐘刷新當期名次（settle_at 保持 NULL = 未定案）
 * - 期結束後定案（寫入 settle_at），發獎只處理已定案的期
 */
class LeaderboardService
{
    /** 榜單取前 N 名 */
    const SETTLE_TOP = 10;

    /** VIP 總榜：最低 VIP 等級（vip_level.sort） */
    const VIP_MIN_LEVEL = 5;

    /** VIP 總榜：取前 N 名 */
    const VIP_TOP = 10;

    /** VIP 總榜代碼 */
    const VIP_CODE_WEEKLY = 'vip_weekly';
    const VIP_CODE_MONTHLY = 'vip_monthly';

    /** 結算週榜（period_type=1） */
    public static function settleWeekly(): array
    {
        return self::settle(1);
    }

    /** 結算月榜（period_type=2） */
    public static function settleMonthly(): array
    {
        return self::settle(2);
    }

    /**
     * 結算指定週期的榜單（即時刷新當期 + 定案已結束的期；只算，不發錢）
     *
     * 每 30 分鐘執行：
     * - 刷新「進行中當期」的名次（settle_at 保持 NULL，未定案）
     * - 將「已結束且未定案」的期定案（寫入 settle_at），供發獎使用
     *
     * @param int $periodType 1=週榜 2=月榜
     * @return array ['refreshed'=>int, 'finalized'=>int, 'skipped'=>int, 'entries'=>int]
     */
    public static function settle(int $periodType): array
    {
        $now = Carbon::now('Asia/Taipei');
        [$start, $end, $periodKey] = self::currentPeriod($periodType, $now);

        $result = ['refreshed' => 0, 'finalized' => 0, 'skipped' => 0, 'entries' => 0];

        foreach (self::getSettings($periodType) as $setting) {
            $code = $setting['code'];

            // 1) 即時刷新「當期進行中」榜單（不改 settle_at）
            $exist = Leaderboard::query()
                ->where('code', $code)
                ->where('period_key', $periodKey)
                ->first();

            if ($exist && $exist->settle_at !== null) {
                // 已定案，不再覆蓋
                $result['skipped']++;
            } else {
                $result['entries'] += self::refreshBoard($exist, $setting, $periodType, $periodKey, $start, $end, $now);
                $result['refreshed']++;
            }

            // 2) 定案所有「已結束但未定案」的期
            $result['finalized'] += self::finalizeEnded($code, $now);
        }

        // 3) VIP 總榜（不依 system_setting，固定結算）
        // self::settleVip($periodType, $start, $end, $periodKey, $now);

        return $result;
    }

    /**
     * 取得「當期進行中」的期間
     *
     * 週榜：本週一 08:00 ~ 下週一 08:00（未到本週一 08:00 則仍屬上一期）
     * 月榜：本月 1 號 08:00 ~ 下月 1 號 08:00（未到本月 1 號 08:00 則仍屬上一期）
     *
     * @param int $periodType
     * @param Carbon $now
     * @return array [Carbon $start, Carbon $end, string $periodKey]
     */
    private static function currentPeriod(int $periodType, Carbon $now): array
    {
        if ($periodType === 1) {
            $start = $now->copy()->startOfWeek(Carbon::MONDAY)->setTime(8, 0, 0);
            if ($now->lt($start)) {
                $start = $start->subWeek();
            }
            $end = $start->copy()->addWeek();
            $periodKey = $start->format('Y-m-d');
        } else {
            $start = $now->copy()->startOfMonth()->setTime(8, 0, 0);
            if ($now->lt($start)) {
                $start = $start->subMonthNoOverflow();
            }
            $end = $start->copy()->addMonthNoOverflow();
            $periodKey = $start->format('Y-m');
        }

        return [$start, $end, $periodKey];
    }

    /**
     * 刷新（upsert）單一「進行中」榜單，覆蓋其名次，回傳名次筆數
     *
     * @param Leaderboard|null $exist 已存在的當期榜單（null=尚未建立）
     * @param array $setting
     * @param int $periodType
     * @param string $periodKey
     * @param Carbon $start
     * @param Carbon $end
     * @param Carbon $now
     * @return int
     */
    private static function refreshBoard($exist, array $setting, int $periodType, string $periodKey, Carbon $start, Carbon $end, Carbon $now): int
    {
        $ts = $now->format('Y-m-d H:i:s');

        if ($exist) {
            $leaderboardId = (int) $exist->id;
            Leaderboard::query()->where('id', $leaderboardId)->update([
                'name'         => $setting['name'],
                'period_type'  => $periodType,
                'scope_type'   => $setting['scope_type'],
                'start_at'     => $start->format('Y-m-d H:i:s'),
                'end_at'       => $end->format('Y-m-d H:i:s'),
                'threshold'    => sprintf('%.2f', $setting['threshold']),
                'prize_config' => json_encode($setting['prizes'], JSON_UNESCAPED_UNICODE),
                'updated_at'   => $ts,
            ]);
        } else {
            // settle_at 保持 NULL（未定案）
            $leaderboardId = Leaderboard::query()->insertGetId([
                'code'         => $setting['code'],
                'name'         => $setting['name'],
                'period_type'  => $periodType,
                'scope_type'   => $setting['scope_type'],
                'period_key'   => $periodKey,
                'start_at'     => $start->format('Y-m-d H:i:s'),
                'end_at'       => $end->format('Y-m-d H:i:s'),
                'threshold'    => sprintf('%.2f', $setting['threshold']),
                'prize_config' => json_encode($setting['prizes'], JSON_UNESCAPED_UNICODE),
                'entry_count'  => 0,
                'created_at'   => $ts,
                'updated_at'   => $ts,
            ]);
        }

        $rows = self::buildEntries($leaderboardId, $setting, $start, $end);
        self::replaceEntries($leaderboardId, $rows, $ts);

        return count($rows);
    }

    /**
     * 定案「已結束但未定案」的期：以該期期間重算最終名次並寫入 settle_at
     *
     * @param string $code
     * @param Carbon $now
     * @return int 定案筆數
     */
    private static function finalizeEnded(string $code, Carbon $now): int
    {
        $ts = $now->format('Y-m-d H:i:s');

        $boards = Leaderboard::query()
            ->where('code', $code)
            ->whereNull('settle_at')
            ->where('end_at', '<=', $ts)
            ->get();

        $count = 0;
        foreach ($boards as $lb) {
            $setting = [
                'code'       => (string) $lb->code,
                'name'       => (string) $lb->name,
                'period_type' => (int) $lb->period_type,
                'scope_type' => (int) $lb->scope_type,
                'threshold'  => (float) $lb->threshold,
                'prizes'     => json_decode((string) $lb->prize_config, true) ?: [],
            ];

            $start = Carbon::parse($lb->start_at);
            $end = Carbon::parse($lb->end_at);

            // 以定案的期間重算最終名次
            $rows = self::buildEntries((int) $lb->id, $setting, $start, $end);
            self::replaceEntries((int) $lb->id, $rows, $ts, $ts);

            $count++;
        }

        return $count;
    }

    /**
     * 結算 VIP 總榜（週/月）
     *
     * @param int $periodType
     * @param Carbon $start
     * @param Carbon $end
     * @param string $periodKey
     * @param Carbon $now
     * @return void
     */
    private static function settleVip(int $periodType, Carbon $start, Carbon $end, string $periodKey, Carbon $now): void
    {
        $code = $periodType === Leaderboard::PERIOD_TYPE_WEEK ? self::VIP_CODE_WEEKLY : self::VIP_CODE_MONTHLY;

        $exist = Leaderboard::query()
            ->where('code', $code)
            ->where('period_key', $periodKey)
            ->first();

        if (!$exist || $exist->settle_at === null) {
            self::refreshVipBoard($exist, $code, $periodType, $periodKey, $start, $end, $now);
        }

        self::finalizeVipEnded($code, $now);
    }

    /**
     * 刷新 VIP 總榜當期名次
     *
     * @param Leaderboard|null $exist
     * @param string $code
     * @param int $periodType
     * @param string $periodKey
     * @param Carbon $start
     * @param Carbon $end
     * @param Carbon $now
     * @return int
     */
    private static function refreshVipBoard($exist, string $code, int $periodType, string $periodKey, Carbon $start, Carbon $end, Carbon $now): int
    {
        $ts = $now->format('Y-m-d H:i:s');

        if ($exist) {
            $leaderboardId = (int) $exist->id;
            Leaderboard::query()->where('id', $leaderboardId)->update([
                'name'         => 'VIP總榜',
                'period_type'  => $periodType,
                'scope_type'   => Leaderboard::SCOPE_TYPE_ALL,
                'start_at'     => $start->format('Y-m-d H:i:s'),
                'end_at'       => $end->format('Y-m-d H:i:s'),
                'threshold'    => '0.00',
                'prize_config' => '[]',
                'updated_at'   => $ts,
            ]);
        } else {
            $leaderboardId = Leaderboard::query()->insertGetId([
                'code'         => $code,
                'name'         => 'VIP總榜',
                'period_type'  => $periodType,
                'scope_type'   => Leaderboard::SCOPE_TYPE_ALL,
                'period_key'   => $periodKey,
                'start_at'     => $start->format('Y-m-d H:i:s'),
                'end_at'       => $end->format('Y-m-d H:i:s'),
                'threshold'    => '0.00',
                'prize_config' => '[]',
                'entry_count'  => 0,
                'created_at'   => $ts,
                'updated_at'   => $ts,
            ]);
        }

        $rows = self::buildVipEntries($leaderboardId, $start, $end);
        self::replaceEntries($leaderboardId, $rows, $ts);

        return count($rows);
    }

    /**
     * 組出 VIP 總榜名次（不發獎）
     *
     * @param int $leaderboardId
     * @param Carbon $start
     * @param Carbon $end
     * @return array
     */
    private static function buildVipEntries(int $leaderboardId, Carbon $start, Carbon $end): array
    {
        $now = date('Y-m-d H:i:s');
        $rows = [];
        $rank = 0;

        foreach (self::queryVip($start, $end) as $r) {
            $rank++;
            $rows[] = [
                'leaderboard_id' => $leaderboardId,
                'player_id'      => (int) $r->player_id,
                'store_admin_id' => (int) $r->store_admin_id,
                'rank'           => $rank,
                'score'          => sprintf('%.2f', (float) $r->score),
                'prize_amount'   => '0.00',
                'grant_status'   => LeaderboardEntry::GRANT_STATUS_UNISSUED,
                'created_at'     => $now,
                'updated_at'     => $now,
            ];
        }

        return $rows;
    }

    /**
     * 定案已結束的 VIP 總榜
     *
     * @param string $code
     * @param Carbon $now
     * @return int
     */
    private static function finalizeVipEnded(string $code, Carbon $now): int
    {
        $ts = $now->format('Y-m-d H:i:s');

        $boards = Leaderboard::query()
            ->where('code', $code)
            ->whereNull('settle_at')
            ->where('end_at', '<=', $ts)
            ->get();

        $count = 0;
        foreach ($boards as $lb) {
            $start = Carbon::parse($lb->start_at);
            $end = Carbon::parse($lb->end_at);

            $rows = self::buildVipEntries((int) $lb->id, $start, $end);
            self::replaceEntries((int) $lb->id, $rows, $ts, $ts);

            $count++;
        }

        return $count;
    }

    /**
     * 建立排行榜待領取通知（不直接入帳）
     *
     * 撈「已定案、未領取、有獎金」的名次，逐一建立通知並推 WS。
     *
     * @return array ['notified'=>int, 'failed'=>int]
     */
    public static function grant(array $codes): array
    {
        $now = Carbon::now('Asia/Taipei');
        $result = ['notified' => 0, 'failed' => 0];

        $entries = LeaderboardEntry::query()
            ->with(['leaderboard' => function ($q) {
                $q->select('id', 'code', 'name', 'period_key', 'settle_at');
            }])
            ->where('grant_status', LeaderboardEntry::GRANT_STATUS_UNISSUED)
            ->where('prize_amount', '>', 0)
            ->whereHas('leaderboard', function ($q) use ($codes) {
                $q->whereNotNull('settle_at');
                $q->whereIn('code', $codes);
            })
            ->orderBy('id')
            ->limit(500)
            ->get();

        $result['matched'] = $entries->count();

        foreach ($entries as $entry) {
            try {
                // 排程自動發放：無操作者、無IP
                if (self::grantOne($entry, $now, LeaderboardEntry::GRANT_WAY_AUTO, 0, '')) {
                    $result['notified']++;
                }
            } catch (Throwable $e) {
                $result['failed']++;
                Log::channel('leaderboard')->error('[排行榜發獎] 單筆發放失敗', [
                    'entry_id'  => $entry->id,
                    'player_id' => $entry->player_id,
                    'error'     => $e->getMessage(),
                ]);
            }
        }

        return $result;
    }

    // ========================================
    // 內部方法
    // ========================================

    /**
     * 讀取榜單設定（system_setting，feature 以 leaderboard_ 開頭）
     */
    private static function getSettings(int $periodType): array
    {
        $rows = SystemSetting::query()
            ->offDataAuth()
            ->where('feature', 'like', 'leaderboard_%')
            ->where('department_id', 0)
            ->where('status', 1)
            ->get();

        $result = [];
        foreach ($rows as $row) {
            $content = json_decode($row->content, true);
            if (!is_array($content)) {
                continue;
            }
            if ((int)($content['period_type'] ?? 0) !== $periodType) {
                continue;
            }
            $result[] = [
                'code'       => (string)($content['code'] ?? $row->feature),
                'name'       => (string)($content['name'] ?? ($content['code'] ?? $row->feature)),
                'period_type' => $periodType,
                'scope_type' => (int)($content['scope_type'] ?? 1),
                'threshold'  => (float)($content['threshold'] ?? 0),
                'prizes'     => $content['prizes'] ?? [],
            ];
        }
        return $result;
    }

    /**
     * Upsert 名次並刪除掉出排行的玩家
     *
     * 策略（無空窗期）：
     *  1. upsert 排名欄位（rank/score/store_admin_id）；prize_amount 只對未領獎的 entry 更新，
     *     已 CLAIMABLE/ISSUED 的 entry 保留原 prize_amount，避免領獎金額與通知不符
     *  2. 有新名次：刪除掉出排行的玩家；無新名次：清空此期全部 entries
     *  3. 更新 leaderboard 統計（entry_count / settle_at）
     *
     * @param int $leaderboardId
     * @param array $rows buildEntries / buildVipEntries 的結果
     * @param string $ts 操作時間戳
     * @param string|null $settleAt 定案時傳入，null 表示只是刷新當期
     * @throws Throwable
     */
    private static function replaceEntries(int $leaderboardId, array $rows, string $ts, ?string $settleAt = null): void
    {
        // buildEntries() 已在事務外完成計算，事務只包裹 DB 寫入，鎖時間極短
        Db::beginTransaction();
        try {
            if (!empty($rows)) {
                // 1a. 先 upsert 排名欄位，不含 prize_amount（保護已領獎 entry 的原始金額）
                LeaderboardEntry::query()->upsert(
                    $rows,
                    ['leaderboard_id', 'player_id'],
                    ['rank', 'store_admin_id', 'score', 'updated_at']
                );

                // 1b. 按 prize_amount 分組，只更新尚未領獎（UNISSUED）的 entry
                $groups = collect($rows)->groupBy('prize_amount');
                foreach ($groups as $prizeAmount => $group) {
                    LeaderboardEntry::query()
                        ->where('leaderboard_id', $leaderboardId)
                        ->whereIn('player_id', $group->pluck('player_id')->all())
                        ->where('grant_status', LeaderboardEntry::GRANT_STATUS_UNISSUED)
                        ->update(['prize_amount' => $prizeAmount, 'updated_at' => $ts]);
                }

                // 2a. 只刪除不在新名次的玩家
                LeaderboardEntry::query()
                    ->where('leaderboard_id', $leaderboardId)
                    ->whereNotIn('player_id', array_column($rows, 'player_id'))
                    ->delete();
            } else {
                // 2b. 無人達標：清空此期全部 entries
                LeaderboardEntry::query()
                    ->where('leaderboard_id', $leaderboardId)
                    ->delete();
            }

            // 3. 更新 leaderboard 統計
            $update = ['entry_count' => count($rows), 'updated_at' => $ts];
            if ($settleAt !== null) {
                $update['settle_at'] = $settleAt;
            }
            Leaderboard::query()->where('id', $leaderboardId)->update($update);

            Db::commit();
        } catch (Throwable $e) {
            Db::rollBack();
            throw $e;
        }
    }

    /**
     * 依範圍組出名次資料
     */
    private static function buildEntries(int $leaderboardId, array $setting, Carbon $start, Carbon $end): array
    {
        $rows = [];
        $isSteelBall = str_starts_with((string)($setting['code'] ?? ''), 'steel_ball_');

        if ((int)$setting['scope_type'] === Leaderboard::SCOPE_TYPE_STORE) {
            // 店內：每間店各自取前 N
            $records = $isSteelBall
                ? self::queryByStoreSteelBall($start, $end)
                : self::queryByStore($start, $end);
            foreach ($records as $r) {
                $rows[] = self::entryRow($leaderboardId, (int)$r->player_id, (int)$r->rn, (float)$r->score, $setting, (int)$r->store_admin_id);
            }
        } else {
            // 全站：全體取前 N
            $records = $isSteelBall
                ? self::queryOverallSteelBall($start, $end)
                : self::queryOverall($start, $end);
            $rank = 0;
            foreach ($records as $r) {
                $rank++;
                $rows[] = self::entryRow($leaderboardId, (int)$r->player_id, $rank, (float)$r->score, $setting, (int)$r->store_admin_id);
            }
        }

        return $rows;
    }

    /**
     * 組出名次單筆資料（含門檻判斷與獎金）
     */
    private static function entryRow(int $leaderboardId, int $playerId, int $rank, float $score, array $setting, int $storeAdminId): array
    {
        $prize = 0;
        if ($score >= (float)$setting['threshold']) {
            foreach ($setting['prizes'] as $p) {
                if ((int)($p['rank'] ?? 0) === $rank) {
                    $prize = (float)($p['amount'] ?? 0);
                    break;
                }
            }
        }

        $now = date('Y-m-d H:i:s');

        return [
            'leaderboard_id' => $leaderboardId,
            'player_id'      => $playerId,
            'store_admin_id' => $storeAdminId,
            'rank'           => $rank,
            'score'          => sprintf('%.2f', $score),
            'prize_amount'   => sprintf('%.2f', $prize),
            'grant_status'   => LeaderboardEntry::GRANT_STATUS_UNISSUED,
            'created_at'     => $now,
            'updated_at'     => $now,
        ];
    }

    /**
     * 以 CTE 預先按玩家聚合分數（每人一行），供全站榜 / 店內榜共用
     *
     * 使用 CTE 的好處：
     *  - UNION ALL 兩表分別 GROUP BY 後再合計，結果每人只有 1 行
     *  - 後續 JOIN player 和 ROW_NUMBER() 處理的都是已聚合的小集合
     *  - 避免外層查詢再做一次 GROUP BY + SUM
     *
     * @return string  CTE 片段（WITH player_scores AS (...)）
     */
    private static function scoreCte(): string
    {
        return "WITH player_scores AS (
                    SELECT player_id, SUM(score) AS score
                    FROM (
                        SELECT r.player_id, SUM(r.bet) AS score
                        FROM play_game_record r
                        WHERE r.created_at >= ? AND r.created_at < ?
                          AND r.settlement_status IN (0, 1)
                        GROUP BY r.player_id
                        UNION ALL
                        SELECT g.player_id, SUM(g.chip_amount) AS score
                        FROM player_game_log g
                        WHERE g.created_at >= ? AND g.created_at < ?
                        GROUP BY g.player_id
                    ) sub
                    GROUP BY player_id
                    HAVING score > 0
                )";
    }

    /**
     * 全站排行（取前 N）
     * CTE 預聚合後 JOIN player，不需要外層 GROUP BY
     */
    private static function queryOverall(Carbon $start, Carbon $end): array
    {
        $sql = self::scoreCte() . "
                SELECT ps.player_id, p.store_admin_id, ps.score
                FROM player_scores ps
                JOIN player p ON p.id = ps.player_id
                    AND p.deleted_at IS NULL
                    AND p.store_admin_id > 0
                ORDER BY ps.score DESC, ps.player_id ASC
                LIMIT " . self::SETTLE_TOP;

        return Db::select($sql, self::scoreBindings($start, $end));
    }

    /**
     * 店內排行（每間店各自取前 N）
     * CTE 預聚合後每人只有 1 行，ROW_NUMBER() 工作集最小
     */
    private static function queryByStore(Carbon $start, Carbon $end): array
    {
        $sql = self::scoreCte() . "
                SELECT store_admin_id, player_id, score, rn FROM (
                    SELECT p.store_admin_id, ps.player_id, ps.score,
                           ROW_NUMBER() OVER (PARTITION BY p.store_admin_id ORDER BY ps.score DESC, ps.player_id ASC) AS rn
                    FROM player_scores ps
                    JOIN player p ON p.id = ps.player_id
                        AND p.deleted_at IS NULL
                        AND p.store_admin_id > 0
                ) ranked
                WHERE rn <= " . self::SETTLE_TOP . "
                ORDER BY store_admin_id ASC, rn ASC";

        return Db::select($sql, self::scoreBindings($start, $end));
    }

    /**
     * 計分 CTE 的綁定參數（start, end 各兩次，對應 play_game_record + player_game_log）
     *
     * @param Carbon $start
     * @param Carbon $end
     * @return array
     */
    private static function scoreBindings(Carbon $start, Carbon $end): array
    {
        $startAt = $start->format('Y-m-d H:i:s');
        $endAt = $end->format('Y-m-d H:i:s');

        return [$startAt, $endAt, $startAt, $endAt];
    }

    // ========================================
    // 鋼珠排行榜專用查詢（計分來源：machine_lottery_record.lottery_win）
    // ========================================

    /**
     * 取鋼珠機台 ID 列表（type=2），供查詢使用
     * machine 數量少且穩定，直接用 IN 替代 JOIN，讓 MySQL 命中覆蓋索引
     *
     * @return int[]
     */
    private static function steelBallMachineIds(): array
    {
        return Machine::query()->where('type', 2)->pluck('id')->all();
    }

    /**
     * 鋼珠計分 CTE（以 machine_id IN 替代 JOIN machine，省一次關聯）
     * machine_id 為整數，直接內嵌 IN 清單，無 SQL 注入風險
     *
     * @param int[] $machineIds
     * @return string CTE 片段（WITH steel_ball_scores AS (...)）
     */
    private static function steelBallScoreCte(array $machineIds): string
    {
        $in = implode(',', array_map('intval', $machineIds));
        return "WITH steel_ball_scores AS (
                    SELECT r.player_id, SUM(r.lottery_win) AS score
                    FROM machine_lottery_record r
                    WHERE r.created_at >= ? AND r.created_at < ?
                      AND r.machine_id IN ({$in})
                      AND r.lottery_win > 0
                    GROUP BY r.player_id
                )";
    }

    /**
     * 鋼珠計分 CTE 的綁定參數（start, end 各一次）
     */
    private static function steelBallScoreBindings(Carbon $start, Carbon $end): array
    {
        return [
            $start->format('Y-m-d H:i:s'),
            $end->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * 鋼珠全站排行（取前 N）
     * CTE 預聚合後每人一行，無需外層 GROUP BY
     */
    private static function queryOverallSteelBall(Carbon $start, Carbon $end): array
    {
        $machineIds = self::steelBallMachineIds();
        if (empty($machineIds)) {
            return [];
        }

        $sql = self::steelBallScoreCte($machineIds) . "
                SELECT sbs.player_id, p.store_admin_id, sbs.score
                FROM steel_ball_scores sbs
                JOIN player p ON p.id = sbs.player_id
                    AND p.deleted_at IS NULL
                    AND p.store_admin_id > 0
                ORDER BY sbs.score DESC, sbs.player_id ASC
                LIMIT " . self::SETTLE_TOP;

        return Db::select($sql, self::steelBallScoreBindings($start, $end));
    }

    /**
     * 鋼珠店內排行（每間店各自取前 N）
     * CTE 預聚合後每人一行，ROW_NUMBER() 工作集最小
     */
    private static function queryByStoreSteelBall(Carbon $start, Carbon $end): array
    {
        $machineIds = self::steelBallMachineIds();
        if (empty($machineIds)) {
            return [];
        }

        $sql = self::steelBallScoreCte($machineIds) . "
                SELECT store_admin_id, player_id, score, rn FROM (
                    SELECT p.store_admin_id, sbs.player_id, sbs.score,
                           ROW_NUMBER() OVER (PARTITION BY p.store_admin_id ORDER BY sbs.score DESC, sbs.player_id ASC) AS rn
                    FROM steel_ball_scores sbs
                    JOIN player p ON p.id = sbs.player_id
                        AND p.deleted_at IS NULL
                        AND p.store_admin_id > 0
                ) ranked
                WHERE rn <= " . self::SETTLE_TOP . "
                ORDER BY store_admin_id ASC, rn ASC";

        return Db::select($sql, self::steelBallScoreBindings($start, $end));
    }

    /**
     * VIP 總榜排行（依 VIP 等級、同等級比分數，取前 N）
     *
     * 沒有打碼量的 VIP 也會列入，分數為 0：
     *  - scoreCte() 以 HAVING > 0 過濾有分玩家
     *  - LEFT JOIN 後無分數的 VIP 仍出現（ps.score IS NULL → COALESCE 0）
     *  - 無 GROUP BY：player 為主表（每人一行），CTE ≤1 行/人，LEFT JOIN 保持一行
     *
     * 注意：CTE 物化為臨時表，player_id 無額外索引；LEFT JOIN 依賴 MySQL 8.0.18+
     * 的 hash join（預設啟用），低於此版本需評估 VIP 玩家數 × CTE 行數的效能。
     *
     * @param Carbon $start
     * @param Carbon $end
     * @return array
     */
    private static function queryVip(Carbon $start, Carbon $end): array
    {
        $sql = self::scoreCte() . "
                SELECT p.id AS player_id, p.store_admin_id, COALESCE(ps.score, 0) AS score
                FROM player p
                JOIN vip_level vl ON vl.id = p.vip_level_id
                LEFT JOIN player_scores ps ON ps.player_id = p.id
                WHERE vl.sort >= ?
                  AND p.status = 1 AND p.deleted_at IS NULL AND p.store_admin_id > 0
                ORDER BY vl.sort DESC, COALESCE(ps.score, 0) DESC, p.id ASC
                LIMIT " . self::VIP_TOP;

        $bindings = array_merge(self::scoreBindings($start, $end), [self::VIP_MIN_LEVEL]);

        return Db::select($sql, $bindings);
    }

    /**
     * 建立待領取通知（不直接入帳）
     *
     * 發放資訊（方式／發放人／IP）隨發放動作寫入 entry：
     * - 自動發放（排程）：grant_way=AUTO、admin_id=0、ip=''
     * - 手動發放（後台按鈕）：grant_way=MANUAL、admin_id=操作者、ip=操作者IP
     *
     * @param LeaderboardEntry $entry
     * @param Carbon $now
     * @param int $grantWay 發放方式（LeaderboardEntry::GRANT_WAY_*）
     * @param int $grantAdminId 發放人 admin_users.id（自動發放=0）
     * @param string $grantIp 發放IP（自動發放為空）
     * @return bool 是否新建了通知
     */
    public static function grantOne(
        $entry,
        Carbon $now,
        int $grantWay = LeaderboardEntry::GRANT_WAY_AUTO,
        int $grantAdminId = 0,
        string $grantIp = ''
    ): bool {
        $playerId = (int)$entry->player_id;
        $amount = (float)$entry->prize_amount;
        $ts = $now->format('Y-m-d H:i:s');

        // 兩條路徑都把發放資訊落到 entry：誰在什麼方式下把這筆變成待領取
        // grant_time=發放時間（本次發放動作）；granted_at 是玩家領取時間，由領取流程寫入
        $grantInfo = [
            'grant_status'    => LeaderboardEntry::GRANT_STATUS_CLAIMABLE,
            'grant_way'       => $grantWay,
            'grant_admin_id'  => $grantAdminId,
            'grant_ip'        => $grantIp,
            'grant_time'      => $ts,
            'updated_at'      => $ts,
        ];

        $exists = Notice::query()
            ->where('type', Notice::TYPE_LEADERBOARD_REWARD)
            ->where('source_id', (int)$entry->id)
            ->where('player_id', $playerId)
            ->exists();
        if ($exists) {
            LeaderboardEntry::query()->where('id', $entry->id)->update($grantInfo);
            return false;
        }

        $player = Player::query()->where('id', $playerId)->first(['id', 'department_id']);
        $departmentId = (int)($player->department_id ?? 0);
        $leaderboardName = $entry->leaderboard->name ?? '';
        $periodKey = (string)($entry->leaderboard->period_key ?? '');

        // 發放人快照（手動發放=後台操作者；自動發放=空）
        $adminName = '';
        if ($grantAdminId > 0) {
            $adminName = (string) (AdminUser::query()->where('id', $grantAdminId)->value('nickname') ?? '');
        }

        $payload = [
            'entry_id'         => (int)$entry->id,
            'amount'           => $amount,
            'rank'             => (int)$entry->rank,
            'leaderboard_name' => $leaderboardName,
            'period_key'       => $periodKey,
            'admin_id'         => $grantAdminId,
            'admin_name'       => $adminName,
            'text'             => sprintf(
                '恭喜獲得「%s」%s 期第%d名，獎勵 %s，請點擊領取',
                $leaderboardName,
                $periodKey !== '' ? $periodKey : '-',
                (int)$entry->rank,
                number_format($amount, 2, '.', '')
            ),
        ];

        $notice = new Notice();
        $notice->department_id = $departmentId;
        $notice->player_id = $playerId;
        $notice->source_id = (int)$entry->id;
        $notice->type = Notice::TYPE_LEADERBOARD_REWARD;
        $notice->receiver = Notice::RECEIVER_PLAYER;
        $notice->is_private = 1;
        $notice->status = 0;
        $notice->title = '排行榜獎勵';
        $notice->content = json_encode($payload, JSON_UNESCAPED_UNICODE);
        $notice->created_at = $ts;
        $notice->updated_at = $ts;
        $notice->save();

        LeaderboardEntry::query()->where('id', $entry->id)->update($grantInfo);

        sendSocketMessage('player-' . $playerId, [
            'msg_type'         => 'leaderboard_reward',
            'player_id'        => $playerId,
            'notice_id'        => (int)$notice->id,
            'entry_id'         => (int)$entry->id,
            'notice_type'      => Notice::TYPE_LEADERBOARD_REWARD,
            'notice_title'     => $notice->title,
            'notice_content'   => $payload['text'],
            'amount'           => $amount,
            'leaderboard_name' => $leaderboardName,
            'rank'             => (int)$entry->rank,
            'notice_num'       => Notice::query()
                ->where('player_id', $playerId)
                ->where('status', 0)
                ->count('*'),
        ]);

        return true;
    }
}
