<?php

namespace addons\webman\grid;

use ExAdmin\ui\component\grid\grid\excel\Excel;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

class AgentStoreFinanceExporter extends Excel
{
    /**
     * 需写成 int 数字单元格的统计列（导出后可直接用 Excel 统计函数）
     * @var array
     */
    protected $numericColumns = ['machine_put_point', 'recharge_amount', 'withdraw_amount', 'profit'];

    public function write(array $data, \Closure $finish = null)
    {
        $directory = public_path('storage');

        if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
            throw new \RuntimeException('無法創建文件目錄');
        }

        parent::write($data, function ($export) use ($directory) {
            // 统计列转数字单元格，必须在 save() 之前应用，否则不落盘
            $this->castNumericColumns();

            $savedPath = $export->save($directory);
            $file = '/storage/' . basename($savedPath);

            return $file;
        });
    }

    /**
     * 把统计列从展示字符串（千分位）改写成 int 数字单元格
     *
     * 通用 Excel::write 把所有单元格强制写成 TYPE_STRING，
     * 文本数字在 Excel 里无法参与 SUM 等统计函数，这里在保存前逐格改写。
     * 数字单元格套 #,##0 显示格式，观感与页面千分位一致。
     */
    protected function castNumericColumns(): void
    {
        $fields = array_keys($this->getColumns());

        foreach ($this->numericColumns as $field) {
            $index = array_search($field, $fields, true);
            if ($index === false) {
                continue;
            }

            $col = Coordinate::stringFromColumnIndex($index + 1);
            for ($row = 2; $row <= $this->currentRow; $row++) {
                $cell = $this->sheet->getCell($col . $row);
                $value = $cell->getValue();
                if ($value === null || $value === '') {
                    continue;
                }

                $number = str_replace(',', '', (string) $value);
                if (!is_numeric($number)) {
                    continue;
                }

                $cell->setValueExplicit((int) round((float) $number), DataType::TYPE_NUMERIC);
                $this->sheet->getStyle($col . $row)->getNumberFormat()->setFormatCode('#,##0');
            }
        }
    }
}
