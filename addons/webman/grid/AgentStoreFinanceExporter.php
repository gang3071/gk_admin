<?php

namespace addons\webman\grid;

use ExAdmin\ui\component\grid\grid\excel\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class AgentStoreFinanceExporter extends Excel
{
    /**
     * 合计行数据（machine_put_point / recharge_amount / withdraw_amount / profit）
     * @var array
     */
    protected $totals = [];

    /**
     * 设置合计行数据
     * @param array $totals
     * @return $this
     */
    public function totals(array $totals): self
    {
        $this->totals = $totals;
        return $this;
    }

    public function write(array $data, \Closure $finish = null)
    {
        $directory = public_path('storage');

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('無法創建文件目錄');
        }

        // 在数据行末尾追加合计行，并把 count 提前加一，
        // 让 finish（保存文件）在合计行写完之后才触发
        if (!empty($this->totals) && !empty($data)) {
            $data[] = [
                'id' => '',
                'store_name' => admin_trans('agent_store_profit.export.total'),
                'machine_put_point' => number_format(floatval($this->totals['machine_put_point'] ?? 0), 0),
                'recharge_amount' => number_format(floatval($this->totals['recharge_amount'] ?? 0), 0),
                'withdraw_amount' => number_format(floatval($this->totals['withdraw_amount'] ?? 0), 0),
                'profit' => number_format(floatval($this->totals['profit'] ?? 0), 0),
            ];
            $this->count(count($data));
        }

        parent::write($data, function ($export) use ($directory) {
            // 合计行样式必须在 save() 之前应用，否则不落盘
            if (!empty($this->totals)) {
                $row = $this->currentRow;
                $lastCol = Coordinate::stringFromColumnIndex(count($this->getColumns()));
                $this->sheet->getStyle('A' . $row . ':' . $lastCol . $row)->applyFromArray([
                    'font' => ['bold' => true],
                    'fill' => [
                        'fillType' => Fill::FILL_SOLID,
                        'startColor' => ['rgb' => 'F0F2F5'],
                    ],
                    'alignment' => [
                        'horizontal' => Alignment::HORIZONTAL_LEFT,
                        'vertical' => Alignment::VERTICAL_CENTER,
                    ],
                ]);
            }

            $savedPath = $export->save($directory);
            $file = '/storage/' . basename($savedPath);

            return $file;
        });
    }
}
