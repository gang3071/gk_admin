<?php

namespace addons\webman\grid;

use addons\webman\model\AdminDevice;
use addons\webman\model\PlayerDeliveryRecord;
use addons\webman\model\StoreAgentShiftHandoverRecord;
use addons\webman\model\StoreShiftDeviceDetail;
use addons\webman\model\StoreShiftMachineDetail;
use addons\webman\model\TicketRecord;
use ExAdmin\ui\component\grid\grid\excel\Excel;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ShiftReportExporter extends Excel
{
    /**
     * 导出文件保护密码（固定）：解锁工作表保护/活页簿结构用
     */
    protected const PROTECT_PASSWORD = '135790';

    // 跟踪已处理的记录数（用于判断是否完成）
    protected $processedRecords = 0;

    // 店家管理员ID（用于查询所有设备）
    protected $storeAdminId = null;

    // 存储每个设备的累计数据 [player_name => [...]]
    protected $deviceTotals = [];

    // 存储交班记录的ID和时间，用于导出汇总工作表
    protected $shiftSummary = [];

    // 汇总工作表数据（每个交班记录只保留总计，不含明细）
    protected $summaryRows = [];

    /**
     * 固定导出的16个列定义
     */
    protected array $availableColumns = [
        'player_name' => 'shift_handover.device_name',
        'player_phone' => 'shift_handover.device_number',
        'open_score_amount' => 'shift_handover.open_score_amount',
        'channel_withdrawal_amount' => 'shift_handover.channel_withdrawal_amount',
        'incoming_ticket_amount' => 'shift_handover.incoming_ticket_amount',
        'ticket_redeem_amount' => 'shift_handover.ticket_redeem_amount',
        'ticket_open_score_amount' => 'shift_handover.ticket_open_score_amount',
        'redeem_amount' => 'shift_handover.redeem_amount',
        'redeem_machine_amount' => 'shift_handover.redeem_machine_amount',
        'experience_coupon_amount' => 'shift_handover.experience_coupon_amount',
        'welfare_coupon_amount' => 'shift_handover.welfare_coupon_amount',
        'electronic_game_bet_amount' => 'shift_handover.electronic_game_bet_amount',
        'machine_bet_amount' => 'shift_handover.machine_bet_amount',
        'total_in' => 'shift_handover.total_in',
        'total_out' => 'shift_handover.total_out',
        'profit' => 'shift_handover.profit',
        'ticket_unredeemed_amount' => 'shift_handover.ticket_unredeemed_amount',
        'activity_give_amount' => 'shift_handover.activity_give_amount',
        'handover_balance' => 'shift_handover.handover_balance',
        'red_packet_reward_amount' => 'shift_handover.auto.red_packet_reward_amount',
        'spin_reward_amount' => 'shift_handover.auto.spin_reward_amount',
    ];

    // 用户选择的导出列
    protected $selectedColumns = [];

    /**
     * 设置要导出的列
     * @param array $columns 列名数组
     * @return $this
     */
    public function setSelectedColumns(array $columns): static
    {
        $this->selectedColumns = $columns;
        return $this;
    }

    /**
     * 获取所有可导出的列定义
     * @return array
     */
    public function getAvailableColumns(): array
    {
        $result = [];
        foreach ($this->availableColumns as $key => $translationKey) {
            $result[$key] = admin_trans($translationKey);
        }
        return $result;
    }

    /**
     * 获取当前选中的列（如果未选择则返回全部）
     * @return array
     */
    protected function getActiveColumns(): array
    {
        if (empty($this->selectedColumns)) {
            return array_keys($this->availableColumns);
        }
        return $this->selectedColumns;
    }

    public function columns(array $columns)
    {
        // 保存列配置，但不生成默认表头
        $this->columns = $columns;
        return $this;
    }

    /**
     * 根据列索引获取 Excel 列字母（A, B, ..., Z, AA, AB, ...）
     */
    protected function getColumnLetter(int $index): string
    {
        $letter = '';
        while ($index >= 0) {
            $letter = chr(65 + ($index % 26)) . $letter;
            $index = intdiv($index, 26) - 1;
        }
        return $letter;
    }

    /**
     * 获取列数据（支持设备信息和数值列）
     */
    protected function getColumnValue(string $column, array $deviceInfo, ?object $detail, array &$subtotal): mixed
    {
        return match ($column) {
            'player_name' => $deviceInfo['player_name'],
            'player_phone' => $deviceInfo['player_phone'],
            'open_score_amount' => $detail ? ($detail->open_score_amount ?? 0) : 0,
            'ticket_open_score_amount' => $detail ? ($detail->ticket_open_score_amount ?? 0) : 0,
            'incoming_ticket_amount' => $detail ? ($detail->incoming_ticket_amount ?? 0) : 0,
            'redeem_amount' => $detail ? ($detail->redeem_amount ?? 0) : 0,
            'redeem_machine_amount' => $detail ? ($detail->redeem_machine_amount ?? 0) : 0,
            'channel_withdrawal_amount' => $detail ? ($detail->channel_withdrawal_amount ?? 0) : 0,
            'ticket_redeem_amount' => $detail ? ($detail->ticket_redeem_amount ?? 0) : 0,
            // 未核销不计负数，小于 0 按 0 取值（明细展示与小计累加口径一致）
            'ticket_unredeemed_amount' => $detail ? max((float)($detail->ticket_unredeemed_amount ?? 0), 0) : 0,
            'experience_coupon_amount' => $detail ? ($detail->experience_coupon_amount ?? 0) : 0,
            'welfare_coupon_amount' => $detail ? ($detail->welfare_coupon_amount ?? 0) : 0,
            'electronic_game_bet_amount' => $detail ? $detail->electronic_game_bet_amount : 0,
            'machine_bet_amount' => $detail ? $detail->machine_bet_amount : 0,
            'total_in' => $detail ? $detail->total_in : 0,
            'total_out' => $detail ? $detail->total_out : 0,
            'profit' => $detail ? $detail->profit : 0,
            'activity_give_amount' => $detail ? ($detail->activity_give_amount ?? 0) : 0,
            // 当班余额（交班时快照；旧记录未记录为 null，导出显示为空）
            'handover_balance' => $detail ? $detail->handover_balance : 0,
            'red_packet_reward_amount' => $detail ? ($detail->red_packet_reward_amount ?? 0) : 0,
            'spin_reward_amount' => $detail ? ($detail->spin_reward_amount ?? 0) : 0,
            default => 0,
        };
    }

    /**
     * 格式化列值用于显示
     */
    protected function formatColumnValue(string $column, mixed $value): string
    {
        return match ($column) {
            'player_name', 'player_phone' => (string) $value,
            'machine_point' => number_format($value, 0),
            // 未核销不展示负数，数值小于 0 时展示为 0
            'ticket_unredeemed_amount' => number_format(max((float)$value, 0), 2),
            // 当班余额：未记录快照（旧交班记录）显示为空
            'handover_balance' => is_null($value) ? '' : number_format($value, 2),
            default => number_format($value, 2),
        };
    }

    /**
     * 检查一行数据是否全部为0（排除文本列）
     */
    protected function isAllZero(array $values, array $activeColumns): bool
    {
        foreach ($activeColumns as $column) {
            // 跳过文本列
            if (in_array($column, ['player_name', 'player_phone'])) {
                continue;
            }
            $value = $values[$column] ?? 0;
            if (bccomp($value, '0', 2) !== 0) {
                return false;
            }
        }
        return true;
    }

    /**
     * 交班记录标题行（交班ID + 交班时间），明细主表/汇总表/机台报表共用
     */
    protected function writeShiftTitleRow($sheet, int $row, string $titleText, string $lastColumnLetter): void
    {
        $sheet->setCellValue('A' . $row, $titleText);
        $sheet->mergeCells('A' . $row . ':' . $lastColumnLetter . $row);
        $sheet->getStyle('A' . $row)->applyFromArray([
            'font' => ['bold' => true, 'size' => 14],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F4F8']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
        ]);
        $sheet->getRowDimension($row)->setRowHeight(25);
    }

    /**
     * 当班余额说明行（红色备注：该余额为交班时记录的用户余额）
     */
    protected function writeBalanceNoteRow($sheet, int $row, $endTime, string $lastColumnLetter): void
    {
        $noteText = admin_trans('shift_handover.handover_balance_note', null, ['time' => (string)$endTime]);
        $sheet->setCellValue('A' . $row, $noteText);
        $sheet->mergeCells('A' . $row . ':' . $lastColumnLetter . $row);
        $sheet->getStyle('A' . $row)->getFont()->getColor()->setRGB('FF0000');
        $sheet->getStyle('A' . $row)->getFont()->setSize(11);
        $sheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
    }

    /**
     * 储值机购票/储值/小计行，明细主表与汇总表共用
     * A=储值机购票： B=购票  C=储值： D=储值  E=小计： F=小计
     */
    protected function writeStorageSummaryRow($sheet, int $row, $ticketAmount, $rechargeAmount): void
    {
        $subtotalValue = number_format($ticketAmount + $rechargeAmount, 2);
        $sheet->setCellValue('A' . $row, admin_trans('shift_handover.storage_ticket_purchase') . '：');
        $sheet->setCellValue('B' . $row, number_format($ticketAmount, 2));
        $sheet->setCellValue('C' . $row, admin_trans('shift_handover.storage_recharge') . '：');
        $sheet->setCellValue('D' . $row, number_format($rechargeAmount, 2));
        $sheet->setCellValue('E' . $row, admin_trans('shift_handover.subtotal') . '：');
        $sheet->setCellValue('F' . $row, $subtotalValue);
        $sheet->getStyle('A' . $row)->getFont()->setBold(true);
        $sheet->getStyle('C' . $row)->getFont()->setBold(true);
        $sheet->getStyle('E' . $row)->getFont()->setBold(true);
        $sheet->getStyle('E' . $row)->getFont()->getColor()->setRGB('1890ff');
        $sheet->getStyle('B' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('D' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('F' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
        $sheet->getStyle('F' . $row)->getFont()->setBold(true);
        $sheet->getStyle('F' . $row)->getFont()->getColor()->setRGB('1890ff');
        $sheet->getRowDimension($row)->setRowHeight(20);
    }

    public function write(array $data, \Closure $finish = null)
    {
        try {
            // 使用用户选择的列（如果未选择则使用全部列）
            $activeColumns = $this->getActiveColumns();
            $columnCount = count($activeColumns);
            $lastColumnLetter = $this->getColumnLetter($columnCount - 1);

            // 如果是第一次调用，初始化店家所有设备
            if ($this->processedRecords == 0) {
                // 明细主表工作表名称
                $this->sheet->setTitle(admin_trans('shift_handover.detail_sheet_title'));

                // 获取店家管理员ID
                if (!empty($data)) {
                    $firstRecordId = $data[0]['id'] ?? null;
                    if ($firstRecordId) {
                        $firstRecord = StoreAgentShiftHandoverRecord::find($firstRecordId);
                        if ($firstRecord && $firstRecord->bind_admin_user_id) {
                            $this->storeAdminId = $firstRecord->bind_admin_user_id;
                        }
                    }
                }

                // 初始化店家所有设备
                $this->initializeStoreDevices();

                // 从第1行开始写明细
                $this->currentRow = 1;
            }

            foreach ($data as $record) {
                // 从数据库查询原始记录（因为 parseColumn 后的数据没有所有字段）
                $recordId = $record['id'] ?? null;
                if (!$recordId) {
                    continue;
                }

                $originalRecord = StoreAgentShiftHandoverRecord::find($recordId);
                if (!$originalRecord) {
                    continue;
                }

                // 收集交班ID和时间用于汇总工作表
                $this->shiftSummary[] = [
                    'id' => $originalRecord->id,
                    'start_time' => $originalRecord->start_time,
                    'end_time' => $originalRecord->end_time,
                ];

                // 交班记录标题行（包含交班ID和时间）
                $titleText = admin_trans('shift_handover.shift_id') . ': ' . $originalRecord->id . '    ' .
                             admin_trans('shift_handover.shift_time') . ': ' . $originalRecord->start_time . ' ~ ' . $originalRecord->end_time;
                $this->writeShiftTitleRow($this->sheet, $this->currentRow, $titleText, $lastColumnLetter);
                $this->currentRow++;

                // 当班余额备注行（红色，位于明细表上方）：该余额为交班时记录的用户余额
                if (in_array('handover_balance', $activeColumns)) {
                    $this->writeBalanceNoteRow($this->sheet, $this->currentRow, $originalRecord->end_time, $lastColumnLetter);
                    $this->currentRow++;
                }

                // 储值机设备明细行（按出票/储值设备拆分，位于汇总行上方）
                $this->writeStorageDeviceRows($originalRecord);

                // 储值机购票、储值机储值、小计
                $this->writeStorageSummaryRow(
                    $this->sheet,
                    $this->currentRow,
                    $originalRecord->storage_ticket_purchase ?? 0,
                    $originalRecord->storage_recharge ?? 0
                );
                $this->currentRow++;

                // 获取设备明细
                $deviceDetails = StoreShiftDeviceDetail::where('shift_record_id', $originalRecord->id)->get();

                // 转换为以 player_id 为 key 的数组，方便查找
                $deviceDetailsMap = [];
                foreach ($deviceDetails as $detail) {
                    $deviceDetailsMap[$detail->player_id] = $detail;
                }

                // 总是显示设备明细表（即使没有数据）
                {
                    // 设备明细表头（基于选中的列）
                    $headerRow = $this->currentRow;
                    foreach ($activeColumns as $index => $column) {
                        $headerLabel = admin_trans($this->availableColumns[$column] ?? $column);
                        $this->sheet->setCellValueByColumnAndRow($index + 1, $this->currentRow, $headerLabel);
                    }

                    $this->sheet->getStyle('A' . $this->currentRow . ':' . $lastColumnLetter . $this->currentRow)->applyFromArray([
                        'font' => ['bold' => true, 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D0E8F2']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
                    ]);
                    $this->sheet->getRowDimension($this->currentRow)->setRowHeight(22);
                    $this->currentRow++;

                    // 小计数据（只初始化选中的列）
                    $subtotal = [];
                    foreach ($activeColumns as $column) {
                        if (!in_array($column, ['player_name', 'player_phone'])) {
                            $subtotal[$column] = 0;
                        }
                    }

                    // 设备明细数据 - 遍历所有设备（即使某些设备在本次交班中没有数据）
                    // 使用与初始化相同的排序逻辑（按 player_id 升序）
                    $sortedDevices = $this->deviceTotals;
                    ksort($sortedDevices); // 按 key (player_id) 升序排序

                    $detailStartRow = $this->currentRow;
                    $index = 0;
                    foreach ($sortedDevices as $playerId => $deviceInfo) {
                        // 检查该设备在本次交班记录中是否有数据
                        $detail = $deviceDetailsMap[$playerId] ?? null;

                        // 获取所有列的值
                        $rowValues = [];
                        foreach ($activeColumns as $column) {
                            $rowValues[$column] = $this->getColumnValue($column, $deviceInfo, $detail, $subtotal);
                        }

                        // 过滤全部为0的明细行
                        if ($this->isAllZero($rowValues, $activeColumns)) {
                            continue;
                        }

                        // 写入每列数据
                        foreach ($activeColumns as $colIndex => $column) {
                            $value = $rowValues[$column];
                            $formattedValue = $this->formatColumnValue($column, $value);
                            $this->sheet->setCellValueByColumnAndRow($colIndex + 1, $this->currentRow, $formattedValue);
                        }

                        // 数字列右对齐（跳过前两列文本）
                        if ($columnCount > 2) {
                            $this->sheet->getStyle($this->getColumnLetter(2) . $this->currentRow . ':' . $lastColumnLetter . $this->currentRow)
                                ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                        }

                        // 交替行背景色
                        $rowColor = $index % 2 == 0 ? 'FFFFFF' : 'F9F9F9';
                        $this->sheet->getStyle('A' . $this->currentRow . ':' . $lastColumnLetter . $this->currentRow)->applyFromArray([
                            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowColor]],
                            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E0E0E0']]]
                        ]);

                        // 利润颜色（如果利润列被选中）
                        if (in_array('profit', $activeColumns)) {
                            $profitColIndex = array_search('profit', $activeColumns);
                            $profitLetter = $this->getColumnLetter($profitColIndex);
                            $profit = $rowValues['profit'] ?? 0;
                            $profitColor = $profit >= 0 ? '3f8600' : 'cf1322';
                            $this->sheet->getStyle($profitLetter . $this->currentRow)->getFont()->getColor()->setRGB($profitColor);
                            $this->sheet->getStyle($profitLetter . $this->currentRow)->getFont()->setBold(true);
                        }

                        // 累加小计
                        foreach ($subtotal as $column => &$value) {
                            $value += $rowValues[$column] ?? 0;
                        }
                        unset($value);

                        $this->currentRow++;
                        $index++;
                    }

                    // 柜台行（柜台开票、柜台核销）
                    $counterTicketAmount = $originalRecord->counter_ticket_amount ?? 0;
                    $counterRedeemAmount = $originalRecord->counter_redeem_amount ?? 0;
                    $counterRowValues = [];
                    foreach ($activeColumns as $column) {
                        if ($column === 'player_name') {
                            $counterRowValues[$column] = admin_trans('shift_handover.counter');
                        } elseif ($column === 'player_phone') {
                            $counterRowValues[$column] = '-';
                        } elseif ($column === 'ticket_open_score_amount') {
                            // 柜台开票放到开票栏
                            $counterRowValues[$column] = $counterTicketAmount;
                        } elseif ($column === 'redeem_amount') {
                            // 柜台核销放到核销栏
                            $counterRowValues[$column] = $counterRedeemAmount;
                        } elseif ($column === 'total_in') {
                            // 总收入包含柜台开票
                            $counterRowValues[$column] = $counterTicketAmount;
                        } elseif ($column === 'total_out') {
                            // 总支出包含柜台核销
                            $counterRowValues[$column] = $counterRedeemAmount;
                        } elseif ($column === 'profit') {
                            // 利润 = 总收入 - 总支出
                            $counterRowValues[$column] = bcsub($counterTicketAmount, $counterRedeemAmount, 2);
                        } else {
                            $counterRowValues[$column] = 0;
                        }
                    }

                    // 写入柜台行
                    foreach ($activeColumns as $colIndex => $column) {
                        $value = $counterRowValues[$column];
                        $formattedValue = $this->formatColumnValue($column, $value);
                        $this->sheet->setCellValueByColumnAndRow($colIndex + 1, $this->currentRow, $formattedValue);
                    }

                    // 数字列右对齐
                    if ($columnCount > 2) {
                        $this->sheet->getStyle($this->getColumnLetter(2) . $this->currentRow . ':' . $lastColumnLetter . $this->currentRow)
                            ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
                    }

                    // 柜台行背景色
                    $this->sheet->getStyle('A' . $this->currentRow . ':' . $lastColumnLetter . $this->currentRow)->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E6F3FF']],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E0E0E0']]]
                    ]);

                    // 累加小计
                    foreach ($subtotal as $column => &$value) {
                        $value += $counterRowValues[$column] ?? 0;
                    }
                    unset($value);

                    $this->currentRow++;

                    // 小计行（只写加总数据，不显示小计标签）
                    foreach ($activeColumns as $colIndex => $column) {
                        if (in_array($column, ['player_name', 'player_phone'])) {
                            $this->sheet->setCellValueByColumnAndRow($colIndex + 1, $this->currentRow, '');
                        } else {
                            $value = $subtotal[$column] ?? 0;
                            $formattedValue = $this->formatColumnValue($column, $value);
                            $this->sheet->setCellValueByColumnAndRow($colIndex + 1, $this->currentRow, $formattedValue);
                        }
                    }

                    $this->sheet->getStyle('A' . $this->currentRow . ':' . $lastColumnLetter . $this->currentRow)->applyFromArray([
                        'font' => ['bold' => true, 'size' => 11],
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFE599']],
                        'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '999999']]]
                    ]);
                    $this->sheet->getStyle('A' . $this->currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                    // 小计利润颜色
                    if (in_array('profit', $activeColumns)) {
                        $profitColIndex = array_search('profit', $activeColumns);
                        $profitLetter = $this->getColumnLetter($profitColIndex);
                        $subtotalProfit = $subtotal['profit'] ?? 0;
                        $subtotalProfitColor = bccomp($subtotalProfit, '0', 2) >= 0 ? '3f8600' : 'cf1322';
                        $this->sheet->getStyle($profitLetter . $this->currentRow)->getFont()->getColor()->setRGB($subtotalProfitColor);
                    }

                    $this->currentRow++;
                }

                // 收集汇总工作表数据（只保留加总，不含会员/设备明细）
                $this->summaryRows[] = [
                    'id' => $originalRecord->id,
                    'start_time' => $originalRecord->start_time,
                    'end_time' => $originalRecord->end_time,
                    'storage_ticket_purchase' => $originalRecord->storage_ticket_purchase ?? 0,
                    'storage_recharge' => $originalRecord->storage_recharge ?? 0,
                    'subtotal' => $subtotal,
                ];

                // 空行分隔
                $this->currentRow += 2;

                // 递增已处理记录数
                $this->processedRecords++;

                // 更新缓存进度（基于已处理的记录数）
                $progress = $this->count > 0 ? floor($this->processedRecords / $this->count * 100) : 0;
                $this->cache->set([
                    'status' => 0,
                    'progress' => $progress
                ]);
                $this->cache->expiresAfter(60);
                $this->filesystemAdapter->save($this->cache);
            }

            // 在 foreach 循环外部检查是否所有记录都已处理完成
            if ($this->processedRecords >= $this->count) {
                // 设置列宽
                $this->setColumnWidths($activeColumns);

                // 创建机台报表工作表
                $this->createMachineReportSheet();

                // 创建汇总工作表（插入为第一个工作表）
                $this->createSummarySheet($activeColumns);

                // 打开文件默认显示汇总工作表
                $this->spreadsheet->setActiveSheetIndex(0);

                // 冻结首行
                $this->sheet->freezePane('A1');

                // 完成回调 - 只在所有数据处理完成后调用
                if ($finish) {
                    $result = call_user_func($finish, $this);
                    $this->cache->set([
                        'status' => 1,
                        'url' => $result
                    ]);
                    $this->cache->expiresAfter(60);
                    $this->filesystemAdapter->save($this->cache);
                }
            }
        } catch (\Throwable $e) {
            // 捕获异常并保存错误信息到缓存
            $this->cache->set([
                'status' => 2,
                'error' => $e->getMessage(),
                'file' => str_replace('D:\\gk_admin\\', '', $e->getFile()),
                'line' => $e->getLine(),
                'trace' => substr($e->getTraceAsString(), 0, 1000)
            ]);
            $this->cache->expiresAfter(60);
            $this->filesystemAdapter->save($this->cache);

            // 不要重新抛出，让错误信息保存在缓存中供前端显示
            return;
        }
    }

    /**
     * 初始化店家所有设备（分批加载，避免内存溢出）
     */
    protected function initializeStoreDevices()
    {
        if (!$this->storeAdminId) {
            return;
        }

        // 使用 chunk() 分批加载设备（每次200条）
        $playerModel = plugin()->webman->config('database.player_model');
        $playerModel::query()
            ->where('store_admin_id', $this->storeAdminId)
            ->select(['id', 'name', 'phone', 'uuid'])
            ->chunk(200, function ($devices) {
                // 初始化每个设备的累计数据结构（使用 player_id 作为唯一标识）
                foreach ($devices as $device) {
                    $deviceKey = $device->id; // 使用 player_id 作为唯一标识
                    $this->deviceTotals[$deviceKey] = [
                        'player_id' => $device->id,
                        'player_name' => $device->name,
                        'player_phone' => $device->phone ?? $device->uuid,
                    ];
                }

                // 显式释放
                $devices = null;
                unset($devices);
            });
    }

    /**
     * 储值机设备明细行：购票/储值按设备拆分
     *
     * 位于交班标题行与「储值机购票」汇总行之间，列位与汇总行一一对应：
     * A=设备名称  B=购票  C=储值：  D=储值  E=小计：  F=小计
     * 购票按 qr_ticket_record.issue_device_id 归属，储值按 player_delivery_record.device_id 归属，
     * 金额口径与交班统计（AutoShiftService）一致。
     */
    protected function writeStorageDeviceRows(StoreAgentShiftHandoverRecord $record): void
    {
        $startTime = $record->start_time;
        $endTime = $record->end_time;

        // 购票：按出票设备（issue_device_id）汇总
        $purchaseMap = [];
        $purchaseRows = TicketRecord::query()
            ->where('store_admin_id', $record->bind_admin_user_id)
            ->where('ticket_type', TicketRecord::TYPE_RECHARGE)
            ->whereIn('status', [
                TicketRecord::STATUS_NORMAL,
                TicketRecord::STATUS_BACKEND_USED,
                TicketRecord::STATUS_MACHINE_USED,
            ])
            ->where('source_type', TicketRecord::SOURCE_TYPE_PURCHASE)
            ->where('created_at', '>', $startTime)
            ->where('created_at', '<=', $endTime)
            ->groupBy('issue_device_id')
            ->selectRaw('issue_device_id, SUM(score) as total')
            ->get();
        foreach ($purchaseRows as $row) {
            $purchaseMap[(int)$row->issue_device_id] = (float)$row->total;
        }
        unset($purchaseRows);

        // 储值：按设备（device_id）汇总
        $rechargeMap = [];
        $rechargeRows = PlayerDeliveryRecord::query()
            ->join('player', 'player_delivery_record.player_id', '=', 'player.id')
            ->where('player.store_admin_id', $record->bind_admin_user_id)
            ->where('player.is_promoter', 0)
            ->where('player_delivery_record.type', PlayerDeliveryRecord::TYPE_MACHINE)
            ->where('player_delivery_record.source', 'storage_recharge')
            ->where('player_delivery_record.created_at', '>', $startTime)
            ->where('player_delivery_record.created_at', '<=', $endTime)
            ->groupBy('player_delivery_record.device_id')
            ->selectRaw('player_delivery_record.device_id as device_id, SUM(player_delivery_record.amount) as total')
            ->get();
        foreach ($rechargeRows as $row) {
            $rechargeMap[(int)$row->device_id] = (float)$row->total;
        }
        unset($rechargeRows);

        // 汇总两个来源涉及的设备（已知设备在前，未归属设备在后）
        $deviceIds = array_unique(array_merge(array_keys($purchaseMap), array_keys($rechargeMap)));
        usort($deviceIds, function ($a, $b) {
            if ($a === 0) {
                return 1;
            }
            if ($b === 0) {
                return -1;
            }
            return $a <=> $b;
        });
        if (empty($deviceIds)) {
            return;
        }

        $deviceNames = AdminDevice::query()->whereIn('id', $deviceIds)->pluck('device_name', 'id');

        $index = 0;
        foreach ($deviceIds as $deviceId) {
            $purchase = $purchaseMap[$deviceId] ?? 0;
            $recharge = $rechargeMap[$deviceId] ?? 0;
            if ($purchase == 0 && $recharge == 0) {
                continue;
            }

            $deviceName = $deviceNames[$deviceId] ?? admin_trans('shift_handover.unknown_device');
            $subtotal = bcadd((string)$purchase, (string)$recharge, 2);

            $this->sheet->setCellValue('A' . $this->currentRow, $deviceName);
            $this->sheet->setCellValue('B' . $this->currentRow, number_format($purchase, 2));
            $this->sheet->setCellValue('C' . $this->currentRow, admin_trans('shift_handover.storage_recharge_short') . '：');
            $this->sheet->setCellValue('D' . $this->currentRow, number_format($recharge, 2));
            $this->sheet->setCellValue('E' . $this->currentRow, admin_trans('shift_handover.subtotal') . '：');
            $this->sheet->setCellValue('F' . $this->currentRow, number_format((float)$subtotal, 2));

            // 与汇总行对齐：B/D/F 数字右对齐
            $this->sheet->getStyle('B' . $this->currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $this->sheet->getStyle('D' . $this->currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);
            $this->sheet->getStyle('F' . $this->currentRow)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

            // 交替行背景色，与设备明细表风格一致
            $rowColor = $index % 2 == 0 ? 'FFFFFF' : 'F9F9F9';
            $this->sheet->getStyle('A' . $this->currentRow . ':F' . $this->currentRow)->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowColor]],
            ]);

            $this->sheet->getRowDimension($this->currentRow)->setRowHeight(20);
            $this->currentRow++;
            $index++;
        }

        unset($deviceNames, $purchaseMap, $rechargeMap);
    }

    /**
     * 创建机台报表工作表（交班ID + 交班时间）
     */
    protected function createMachineReportSheet()
    {
        if (empty($this->shiftSummary)) {
            return;
        }

        // 创建新工作表
        $reportSheet = $this->spreadsheet->createSheet();
        $reportSheet->setTitle(admin_trans('shift_handover.machine_report_sheet_title'));

        // 斯洛类型列定义（全部列；押分栏取 pressure，自动交班已按斯洛口径写好）
        // 小計 = 上點 - 下點 - 彩金
        $slotColumns = [
            'machine_code' => admin_trans('shift_handover.machine_code'),
            'machine_name' => admin_trans('shift_handover.machine_name'),
            'open_point' => admin_trans('shift_handover.machine_open_point'),
            'wash_point' => admin_trans('shift_handover.machine_wash_point'),
            'lottery_amount' => admin_trans('shift_handover.machine_lottery'),
            'profit' => admin_trans('shift_handover.machine_profit'),
            'pressure' => admin_trans('shift_handover.machine_pressure'),
            'score' => admin_trans('shift_handover.machine_score'),
        ];

        // 钢珠类型列定义（简化列）
        $steelBallColumns = [
            'machine_code' => admin_trans('shift_handover.machine_code'),
            'machine_name' => admin_trans('shift_handover.machine_name'),
            'open_point' => admin_trans('shift_handover.machine_open_point'),
            'wash_point' => admin_trans('shift_handover.machine_wash_point'),
            'lottery_amount' => admin_trans('shift_handover.machine_lottery'),
            'profit' => admin_trans('shift_handover.machine_profit'),
            'pressure' => admin_trans('shift_handover.machine_pressure'),
        ];

        // 设置列宽（固定宽度，两种类型共用；A 栏宽度 20）
        $reportSheet->getColumnDimension('A')->setWidth(20);
        $reportSheet->getColumnDimension('B')->setWidth(18);
        $reportSheet->getColumnDimension('C')->setWidth(12);
        $reportSheet->getColumnDimension('D')->setWidth(12);
        $reportSheet->getColumnDimension('E')->setWidth(12);
        $reportSheet->getColumnDimension('F')->setWidth(12);
        $reportSheet->getColumnDimension('G')->setWidth(12);
        $reportSheet->getColumnDimension('H')->setWidth(12);

        $maxColLetter = 'H';
        $row = 1;

        foreach ($this->shiftSummary as $index => $item) {
            $timeRange = $item['start_time'] . ' ~ ' . $item['end_time'];

            // ===== 标题行：交班ID + 交班时间 =====
            $titleText = admin_trans('shift_handover.shift_id') . ': ' . $item['id'] . '    ' .
                         admin_trans('shift_handover.shift_time') . ': ' . $timeRange;
            $this->writeShiftTitleRow($reportSheet, $row, $titleText, $maxColLetter);
            $row++;

            // 查询该交班记录的实体机台明细
            $machineDetails = StoreShiftMachineDetail::where('shift_record_id', $item['id'])->get();

            if ($machineDetails->isEmpty()) {
                $row++;
                continue;
            }

            // 按类型分组：1=斯洛, 2=钢珠
            $grouped = $machineDetails->groupBy('type');

            // ===== 斯洛 (TYPE_SLOT = 1) =====
            if ($grouped->has(1)) {
                $slotDetails = $grouped->get(1);

                // 类型标题
                $reportSheet->setCellValue('A' . $row, admin_trans('shift_handover.machine_type_slot'));
                $reportSheet->mergeCells('A' . $row . ':' . $maxColLetter . $row);
                $reportSheet->getStyle('A' . $row)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 12],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D0E8F2']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
                ]);
                $reportSheet->getRowDimension($row)->setRowHeight(22);
                $row++;

                // 表头
                $colIndex = 1;
                foreach ($slotColumns as $header) {
                    $reportSheet->setCellValueByColumnAndRow($colIndex, $row, $header);
                    $colIndex++;
                }
                $reportSheet->getStyle('A' . $row . ':' . $maxColLetter . $row)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F4F8']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
                ]);
                $reportSheet->getRowDimension($row)->setRowHeight(22);
                $row++;

                // 数据行
                $slotSubtotal = ['open_point' => 0, 'wash_point' => 0, 'lottery_amount' => 0, 'profit' => 0, 'pressure' => 0, 'score' => 0];
                foreach ($slotDetails as $detailIndex => $detail) {
                    $lotteryAmount = (float)($detail->lottery_amount ?? 0);
                    $reportSheet->setCellValue('A' . $row, $detail->machine_code ?: '-');
                    $reportSheet->setCellValue('B' . $row, $detail->machine_name ?: '-');
                    $reportSheet->setCellValue('C' . $row, number_format($detail->open_point, 2));
                    $reportSheet->setCellValue('D' . $row, number_format($detail->wash_point, 2));
                    $reportSheet->setCellValue('E' . $row, number_format($lotteryAmount, 2));
                    $reportSheet->setCellValue('F' . $row, number_format($detail->profit, 2));
                    $reportSheet->setCellValue('G' . $row, number_format($detail->pressure, 2));
                    $reportSheet->setCellValue('H' . $row, number_format($detail->score, 2));

                    // 数字列右对齐
                    $reportSheet->getStyle('C' . $row . ':' . $maxColLetter . $row)
                        ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                    // 交替行背景色
                    $rowColor = $detailIndex % 2 == 0 ? 'FFFFFF' : 'F9F9F9';
                    $reportSheet->getStyle('A' . $row . ':' . $maxColLetter . $row)->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowColor]],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E0E0E0']]]
                    ]);

                    // 利润颜色
                    $profitColor = $detail->profit >= 0 ? '3f8600' : 'cf1322';
                    $reportSheet->getStyle('F' . $row)->getFont()->getColor()->setRGB($profitColor);
                    $reportSheet->getStyle('F' . $row)->getFont()->setBold(true);

                    // 累加小计
                    $slotSubtotal['open_point'] += $detail->open_point;
                    $slotSubtotal['wash_point'] += $detail->wash_point;
                    $slotSubtotal['lottery_amount'] += $lotteryAmount;
                    $slotSubtotal['profit'] += $detail->profit;
                    $slotSubtotal['pressure'] += $detail->pressure;
                    $slotSubtotal['score'] += $detail->score;

                    $row++;
                }

                // 小计行
                $reportSheet->setCellValue('A' . $row, admin_trans('shift_handover.subtotal'));
                $reportSheet->setCellValue('B' . $row, '');
                $reportSheet->setCellValue('C' . $row, number_format($slotSubtotal['open_point'], 2));
                $reportSheet->setCellValue('D' . $row, number_format($slotSubtotal['wash_point'], 2));
                $reportSheet->setCellValue('E' . $row, number_format($slotSubtotal['lottery_amount'], 2));
                $reportSheet->setCellValue('F' . $row, number_format($slotSubtotal['profit'], 2));
                $reportSheet->setCellValue('G' . $row, number_format($slotSubtotal['pressure'], 2));
                $reportSheet->setCellValue('H' . $row, number_format($slotSubtotal['score'], 2));

                $reportSheet->getStyle('A' . $row . ':' . $maxColLetter . $row)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFE599']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '999999']]]
                ]);
                $reportSheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                // 小计利润颜色
                $subtotalProfitColor = $slotSubtotal['profit'] >= 0 ? '3f8600' : 'cf1322';
                $reportSheet->getStyle('F' . $row)->getFont()->getColor()->setRGB($subtotalProfitColor);

                $row++;
            }

            // ===== 钢珠 (TYPE_STEEL_BALL = 2) =====
            if ($grouped->has(2)) {
                $steelBallDetails = $grouped->get(2);

                // 类型标题
                $reportSheet->setCellValue('A' . $row, admin_trans('shift_handover.machine_type_steel_ball'));
                $reportSheet->mergeCells('A' . $row . ':' . $maxColLetter . $row);
                $reportSheet->getStyle('A' . $row)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 12],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D0E8F2']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
                ]);
                $reportSheet->getRowDimension($row)->setRowHeight(22);
                $row++;

                // 表头（钢珠显示7列）
                $colIndex = 1;
                foreach ($steelBallColumns as $header) {
                    $reportSheet->setCellValueByColumnAndRow($colIndex, $row, $header);
                    $colIndex++;
                }
                $reportSheet->getStyle('A' . $row . ':G' . $row)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'E8F4F8']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
                ]);
                $reportSheet->getRowDimension($row)->setRowHeight(22);
                $row++;

                // 数据行
                $steelBallSubtotal = ['open_point' => 0, 'wash_point' => 0, 'lottery_amount' => 0, 'profit' => 0, 'pressure' => 0];
                foreach ($steelBallDetails as $detailIndex => $detail) {
                    $lotteryAmount = (float)($detail->lottery_amount ?? 0);
                    $reportSheet->setCellValue('A' . $row, $detail->machine_code ?: '-');
                    $reportSheet->setCellValue('B' . $row, $detail->machine_name ?: '-');
                    $reportSheet->setCellValue('C' . $row, number_format($detail->open_point, 2));
                    $reportSheet->setCellValue('D' . $row, number_format($detail->wash_point, 2));
                    $reportSheet->setCellValue('E' . $row, number_format($lotteryAmount, 2));
                    $reportSheet->setCellValue('F' . $row, number_format($detail->profit, 2));
                    $reportSheet->setCellValue('G' . $row, number_format($detail->pressure, 2));

                    // 数字列右对齐
                    $reportSheet->getStyle('C' . $row . ':G' . $row)
                        ->getAlignment()->setHorizontal(Alignment::HORIZONTAL_RIGHT);

                    // 交替行背景色
                    $rowColor = $detailIndex % 2 == 0 ? 'FFFFFF' : 'F9F9F9';
                    $reportSheet->getStyle('A' . $row . ':G' . $row)->applyFromArray([
                        'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $rowColor]],
                        'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'E0E0E0']]]
                    ]);

                    // 利润颜色
                    $profitColor = $detail->profit >= 0 ? '3f8600' : 'cf1322';
                    $reportSheet->getStyle('F' . $row)->getFont()->getColor()->setRGB($profitColor);
                    $reportSheet->getStyle('F' . $row)->getFont()->setBold(true);

                    // 累加小计
                    $steelBallSubtotal['open_point'] += $detail->open_point;
                    $steelBallSubtotal['wash_point'] += $detail->wash_point;
                    $steelBallSubtotal['lottery_amount'] += $lotteryAmount;
                    $steelBallSubtotal['profit'] += $detail->profit;
                    $steelBallSubtotal['pressure'] += $detail->pressure;

                    $row++;
                }

                // 小计行
                $reportSheet->setCellValue('A' . $row, admin_trans('shift_handover.subtotal'));
                $reportSheet->setCellValue('B' . $row, '');
                $reportSheet->setCellValue('C' . $row, number_format($steelBallSubtotal['open_point'], 2));
                $reportSheet->setCellValue('D' . $row, number_format($steelBallSubtotal['wash_point'], 2));
                $reportSheet->setCellValue('E' . $row, number_format($steelBallSubtotal['lottery_amount'], 2));
                $reportSheet->setCellValue('F' . $row, number_format($steelBallSubtotal['profit'], 2));
                $reportSheet->setCellValue('G' . $row, number_format($steelBallSubtotal['pressure'], 2));

                $reportSheet->getStyle('A' . $row . ':G' . $row)->applyFromArray([
                    'font' => ['bold' => true, 'size' => 11],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFE599']],
                    'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                    'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '999999']]]
                ]);
                $reportSheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

                // 小计利润颜色
                $subtotalProfitColor = $steelBallSubtotal['profit'] >= 0 ? '3f8600' : 'cf1322';
                $reportSheet->getStyle('F' . $row)->getFont()->getColor()->setRGB($subtotalProfitColor);

                $row++;
            }

            // 交班记录之间的空行
            $row += 2;
        }

        // 冻结首行
        $reportSheet->freezePane('A1');
    }

    /**
     * 创建汇总工作表（插入为第一个工作表，打开文件默认显示）
     * 沿用明细主表版式，但只保留加总：交班标题行 + 储值机购票/储值/小计 + 表头 + 小计行
     * 不含会员/储值机设备等明细行
     */
    protected function createSummarySheet(array $activeColumns = [])
    {
        if (empty($this->summaryRows)) {
            return;
        }

        if (empty($activeColumns)) {
            $activeColumns = $this->getActiveColumns();
        }
        $lastColumnLetter = $this->getColumnLetter(count($activeColumns) - 1);

        // 插入为第一个工作表
        $summarySheet = $this->spreadsheet->createSheet(0);
        $summarySheet->setTitle(admin_trans('shift_handover.summary_sheet_title'));

        $row = 1;
        foreach ($this->summaryRows as $item) {
            // 交班标题行（交班ID + 交班时间）
            $timeRange = $item['start_time'] . ' ~ ' . $item['end_time'];
            $titleText = admin_trans('shift_handover.shift_id') . ': ' . $item['id'] . '    ' .
                         admin_trans('shift_handover.shift_time') . ': ' . $timeRange;
            $this->writeShiftTitleRow($summarySheet, $row, $titleText, $lastColumnLetter);
            $row++;

            // 储值机购票、储值、小计
            $this->writeStorageSummaryRow($summarySheet, $row, $item['storage_ticket_purchase'], $item['storage_recharge']);
            $row++;

            // 表头（沿用明细主表列）
            foreach ($activeColumns as $index => $column) {
                $headerLabel = admin_trans($this->availableColumns[$column] ?? $column);
                $summarySheet->setCellValueByColumnAndRow($index + 1, $row, $headerLabel);
            }
            $summarySheet->getStyle('A' . $row . ':' . $lastColumnLetter . $row)->applyFromArray([
                'font' => ['bold' => true, 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'D0E8F2']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CCCCCC']]]
            ]);
            $summarySheet->getRowDimension($row)->setRowHeight(22);
            $row++;

            // 小计行（只留加总，不显示小计标签）
            foreach ($activeColumns as $colIndex => $column) {
                if (in_array($column, ['player_name', 'player_phone'])) {
                    $summarySheet->setCellValueByColumnAndRow($colIndex + 1, $row, '');
                } else {
                    $value = $item['subtotal'][$column] ?? 0;
                    $summarySheet->setCellValueByColumnAndRow($colIndex + 1, $row, $this->formatColumnValue($column, $value));
                }
            }

            $summarySheet->getStyle('A' . $row . ':' . $lastColumnLetter . $row)->applyFromArray([
                'font' => ['bold' => true, 'size' => 11],
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'FFE599']],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_RIGHT, 'vertical' => Alignment::VERTICAL_CENTER],
                'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_MEDIUM, 'color' => ['rgb' => '999999']]]
            ]);
            $summarySheet->getStyle('A' . $row)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);

            // 小计利润颜色
            if (in_array('profit', $activeColumns)) {
                $profitColIndex = array_search('profit', $activeColumns);
                $profitLetter = $this->getColumnLetter($profitColIndex);
                $subtotalProfit = $item['subtotal']['profit'] ?? 0;
                $subtotalProfitColor = bccomp($subtotalProfit, '0', 2) >= 0 ? '3f8600' : 'cf1322';
                $summarySheet->getStyle($profitLetter . $row)->getFont()->getColor()->setRGB($subtotalProfitColor);
            }

            $row++;

            // 空行分隔
            $row += 2;
        }

        // 列宽（与明细主表一致）
        $this->setColumnWidths($activeColumns, $summarySheet);

        // 冻结首行
        $summarySheet->freezePane('A1');
    }

    /**
     * 设置列宽（基于选中的列）
     * @param array $activeColumns 当前激活的列
     * @param \PhpOffice\PhpSpreadsheet\Worksheet\Worksheet|null $sheet 目标工作表（默认明细主表）
     */
    protected function setColumnWidths(array $activeColumns = [], $sheet = null)
    {
        $sheet = $sheet ?: $this->sheet;
        // 列宽度定义
        $columnWidths = [
            'player_name' => 12,
            'player_phone' => 15,
            'open_score_amount' => 12,
            'channel_withdrawal_amount' => 12,
            'incoming_ticket_amount' => 14,
            'ticket_redeem_amount' => 12,
            'ticket_open_score_amount' => 12,
            'redeem_amount' => 12,
            'redeem_machine_amount' => 12,
            'ticket_unredeemed_amount' => 12,
            'experience_coupon_amount' => 12,
            'welfare_coupon_amount' => 12,
            'handover_balance' => 12,
            'electronic_game_bet_amount' => 14,
            'machine_bet_amount' => 14,
            'total_in' => 14,
            'total_out' => 14,
            'profit' => 16,
        ];

        // 如果没有指定列，使用全部列
        if (empty($activeColumns)) {
            $activeColumns = array_keys($columnWidths);
        }

        // 根据选中的列设置宽度（A 栏固定宽度 20）
        foreach ($activeColumns as $index => $column) {
            $letter = $this->getColumnLetter($index);
            $width = $index === 0 ? 20 : ($columnWidths[$column] ?? 14);
            $sheet->getColumnDimension($letter)->setWidth($width);
        }
    }

    /**
     * 锁定所有工作表与活页簿结构（密码固定 123456）
     * 导出后在 Excel/WPS 中不可编辑，撤销工作表保护/解除结构锁定须输入密码
     */
    protected function lockSheets(): void
    {
        foreach ($this->spreadsheet->getAllSheets() as $sheet) {
            // 单元格默认 locked=true，启用保护后整表不可编辑
            $protection = $sheet->getProtection();
            $protection->setSheet(true);
            $protection->setPassword(self::PROTECT_PASSWORD);
        }
        // 活页簿结构一并锁定（不能新增/删除/重命名工作表）
        $security = $this->spreadsheet->getSecurity();
        $security->setLockStructure(true);
        $security->setWorkbookPassword(self::PROTECT_PASSWORD);
    }

    /**
     * 保存文件
     * @param string $path 保存目录
     * @return string|bool
     */
    public function save(string $path)
    {
        // 确保目录存在
        if (!is_dir($path)) {
            mkdir($path, 0755, true);
        }

        // 锁定所有工作表（含明细主表和机台报表）
        $this->lockSheets();

        return parent::save($path);
    }

    /**
     * 导出错误（带详细信息）
     * @param \Throwable $exception
     */
    public function exportErrorWithDetails(\Throwable $exception = null)
    {
        $data = ['status' => 2];

        if ($exception) {
            $data['error'] = $exception->getMessage();
            $data['file'] = $exception->getFile();
            $data['line'] = $exception->getLine();
            $data['trace'] = substr($exception->getTraceAsString(), 0, 2000);
        }

        $this->cache->set($data);
        $this->cache->expiresAfter(60);
        $this->filesystemAdapter->save($this->cache);
    }
}
