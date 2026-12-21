<?php
/**
 * 矫正 store_shift_machine_detail 表存量数据的上下分口径
 *
 * 问题：之前 open_point/wash_point 使用的是 player_game_log.open_point/wash_point 字段，
 *       正确口径应为 game_amount CASE WHEN 计算（玩家钱包点数口径），
 *       且 ChannelIndexController 旧版本未保存 chip_amount、pressure 也需重算。
 *
 * 修复字段：open_point, wash_point, pressure, chip_amount, score, lottery_amount, profit
 *
 * 用法：php scripts/fix_shift_machine_detail_caliber.php [--dry-run]
 */

$dryRun = in_array('--dry-run', $argv ?? [], true);

if ($dryRun) {
    echo "[DRY RUN 模式] 只统计，不写入数据库\n\n";
}

// 加载 .env（兼容带引号的值）
if (file_exists(__DIR__ . '/../.env')) {
    $lines = file(__DIR__ . '/../.env', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) {
            continue;
        }
        [$name, $value] = explode('=', $line, 2);
        $_ENV[trim($name)] = trim(trim($value), "\"'");
    }
}

$host     = $_ENV['DB_HOST']     ?? '127.0.0.1';
$port     = $_ENV['DB_PORT']     ?? 3306;
$database = $_ENV['DB_DATABASE'] ?? '';
$username = $_ENV['DB_USERNAME'] ?? '';
$password = $_ENV['DB_PASSWORD'] ?? '';
$prefix   = $_ENV['DB_PREFIX']   ?? '';

// 表名（带前缀）
$tDetail   = $prefix . 'store_shift_machine_detail';
$tShift    = $prefix . 'store_agent_shift_handover_record';
$tPlayer   = $prefix . 'player';
$tGameLog  = $prefix . 'player_game_log';
$tLottery  = $prefix . 'player_lottery_record';

try {
    $pdo = new PDO(
        "mysql:host={$host};port={$port};dbname={$database};charset=utf8mb4",
        $username,
        $password,
        [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION, PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC]
    );
} catch (PDOException $e) {
    echo "数据库连接失败: " . $e->getMessage() . "\n";
    exit(1);
}

echo "=== 矫正 store_shift_machine_detail 上下分口径 ===\n";
echo "时间: " . date('Y-m-d H:i:s') . "\n";
echo "表前缀: " . ($prefix ?: '(无)') . "\n\n";

// 1. 获取所有交班记录（附带时间范围）
$shiftRecords = $pdo->query("
    SELECT DISTINCT
        d.shift_record_id,
        r.start_time,
        r.end_time,
        r.department_id,
        r.bind_admin_user_id
    FROM {$tDetail} d
    INNER JOIN {$tShift} r ON r.id = d.shift_record_id
    ORDER BY d.shift_record_id ASC
")->fetchAll();

$total = count($shiftRecords);
echo "共找到 {$total} 条交班记录\n\n";

$totalDetailUpdated = 0;
$totalDetailSkipped = 0;
$shiftProcessed = 0;

foreach ($shiftRecords as $shift) {
    $shiftRecordId   = (int)$shift['shift_record_id'];
    $startTime       = $shift['start_time'];
    $endTime         = $shift['end_time'];
    $departmentId    = (int)$shift['department_id'];
    $bindAdminUserId = (int)$shift['bind_admin_user_id'];

    $shiftProcessed++;
    echo "[{$shiftProcessed}/{$total}] shift_record_id={$shiftRecordId}  ({$startTime} ~ {$endTime})\n";

    // 2. 获取该店家的玩家 ID
    $stmt = $pdo->prepare("
        SELECT id FROM {$tPlayer}
        WHERE department_id = ? AND store_admin_id = ? AND is_promoter = 0
    ");
    $stmt->execute([$departmentId, $bindAdminUserId]);
    $playerIds = $stmt->fetchAll(PDO::FETCH_COLUMN);

    if (empty($playerIds)) {
        echo "    无玩家，跳过\n";
        continue;
    }

    $in = implode(',', array_fill(0, count($playerIds), '?'));

    // 3. 用正确口径重新聚合 player_game_log（ACTION_OPEN=1）
    //    pressure：斯洛(type=1)取 SUM(pressure)，钢珠(type=2)取 SUM(chip_amount)
    $stmt = $pdo->prepare("
        SELECT
            machine_id,
            type,
            COALESCE(SUM(CASE WHEN action = 1 THEN ABS(game_amount) ELSE 0 END), 0) AS open_point,
            COALESCE(SUM(CASE WHEN action != 1 THEN ABS(game_amount) ELSE 0 END), 0) AS wash_point,
            COALESCE(SUM(pressure), 0) AS pressure,
            COALESCE(SUM(chip_amount), 0) AS chip_amount,
            COALESCE(SUM(score), 0) AS score
        FROM {$tGameLog}
        WHERE player_id IN ({$in})
          AND created_at > ?
          AND created_at <= ?
          AND machine_id > 0
        GROUP BY machine_id, type
    ");
    $stmt->execute(array_merge($playerIds, [$startTime, $endTime]));
    $logMap = [];
    foreach ($stmt->fetchAll() as $row) {
        $logMap[$row['machine_id'] . '_' . $row['type']] = $row;
    }

    // 4. 重新聚合彩金（STATUS_COMPLETE=3，TYPE_SLOT=1，TYPE_STEEL_BALL=2）
    $stmt = $pdo->prepare("
        SELECT
            machine_id,
            game_type,
            COALESCE(SUM(amount), 0) AS total_amount
        FROM {$tLottery}
        WHERE player_id IN ({$in})
          AND created_at > ?
          AND created_at <= ?
          AND status = 3
          AND game_type IN (1, 2)
        GROUP BY machine_id, game_type
    ");
    $stmt->execute(array_merge($playerIds, [$startTime, $endTime]));
    $lotteryMap = [];
    foreach ($stmt->fetchAll() as $row) {
        $lotteryMap[$row['machine_id'] . '_' . $row['game_type']] = (float)$row['total_amount'];
    }

    // 5. 更新该交班记录的各机台明细（每个 shift 一个事务）
    $stmt = $pdo->prepare("
        SELECT id, machine_id, type, lottery_amount
        FROM {$tDetail}
        WHERE shift_record_id = ?
    ");
    $stmt->execute([$shiftRecordId]);
    $details = $stmt->fetchAll();

    $shiftUpdated = 0;

    // 预编译 UPDATE（移到循环外，避免每行重复 prepare）
    $updateStmt = $dryRun ? null : $pdo->prepare("
        UPDATE {$tDetail}
        SET open_point = ?, wash_point = ?, pressure = ?,
            chip_amount = ?, score = ?, lottery_amount = ?, profit = ?
        WHERE id = ?
    ");

    if (!$dryRun) {
        $pdo->beginTransaction();
    }

    try {
        foreach ($details as $detail) {
            $key  = $detail['machine_id'] . '_' . $detail['type'];
            $type = (int)$detail['type'];

            if (!isset($logMap[$key])) {
                // 该机台在此班次内无游戏日志，全部归零
                // （生产代码遇到无日志时不会创建该行，归零是最保守的修正）
                $openPoint = $washPoint = $pressure = $chipAmount = $score = $lotteryAmount = $profit = 0.0;
                $totalDetailSkipped++;
                echo "    [WARN] id={$detail['id']} machine_id={$detail['machine_id']} 无日志匹配，归零\n";
            } else {
                $log           = $logMap[$key];
                $openPoint     = (float)$log['open_point'];
                $washPoint     = (float)$log['wash_point'];
                $chipAmount    = (float)$log['chip_amount'];
                $score         = (float)$log['score'];
                // 与生产代码一致：无彩金记录时为 0，不保留旧值
                $lotteryAmount = $lotteryMap[$key] ?? 0.0;
                // 斯洛(type=1)押分取 pressure，钢珠(type=2)押分取 chip_amount
                $pressure      = ($type === 2) ? $chipAmount : (float)$log['pressure'];
                // 与生产代码保持一致，使用 bcsub 精确计算
                $profit        = (float)bcsub(bcsub((string)$openPoint, (string)$washPoint, 2), (string)$lotteryAmount, 2);
            }

            if (!$dryRun) {
                $updateStmt->execute([
                    $openPoint, $washPoint, $pressure,
                    $chipAmount, $score, $lotteryAmount, $profit,
                    $detail['id'],
                ]);
            }

            $shiftUpdated++;
            $totalDetailUpdated++;
        }

        if (!$dryRun) {
            $pdo->commit();
        }
    } catch (Throwable $e) {
        if (!$dryRun) {
            $pdo->rollBack();
        }
        echo "    !! 事务失败，已回滚: " . $e->getMessage() . "\n";
        continue;
    }

    echo "    更新 {$shiftUpdated} / " . count($details) . " 条\n";
}

echo "\n=== 完成 ===\n";
echo "时间: " . date('Y-m-d H:i:s') . "\n";
echo "总更新明细: {$totalDetailUpdated} 条\n";
echo "总跳过明细（无游戏日志匹配）: {$totalDetailSkipped} 条\n";
if ($dryRun) {
    echo "\n[DRY RUN] 以上为模拟统计，未实际写入。去掉 --dry-run 参数后重新运行以执行更新。\n";
}
