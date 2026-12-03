<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\Export;
use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithStrictNullComparison;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;
use PhpOffice\PhpSpreadsheet\Style\Fill;

class ManagementReportSheet extends DefaultValueBinder implements Export, FromArray, WithCustomValueBinder, WithEvents, WithStrictNullComparison, WithTitle
{
    public function __construct(private string $name, private array $rows, private int $headerRow) {}

    public function title(): string
    {
        return $this->name;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function bindValue(Cell $cell, mixed $value): bool
    {
        // Never let titles, names, NIPs or formula-like input become Excel formulas.
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [AfterSheet::class => function (AfterSheet $event): void {
            $sheet = $event->sheet->getDelegate();
            $lastColumn = $sheet->getHighestColumn();
            $lastRow = $sheet->getHighestRow();
            foreach ([1, $this->headerRow] as $row) {
                $sheet->getStyle("A{$row}:{$lastColumn}{$row}")->applyFromArray([
                    'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '17365D']],
                    'alignment' => ['wrapText' => true],
                ]);
                $sheet->getRowDimension($row)->setRowHeight(30);
            }
            $sheet->freezePane('A'.($this->headerRow + 1));
            $sheet->setAutoFilter("A{$this->headerRow}:{$lastColumn}{$lastRow}");
            $sheet->getStyle("A1:{$lastColumn}{$lastRow}")->getAlignment()->setVertical('top');
            $sheet->getStyle('A2:B'.($this->headerRow - 1))->getAlignment()->setWrapText(true);
            $columns = Coordinate::columnIndexFromString($lastColumn);
            for ($index = 1; $index <= $columns; $index++) {
                $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index))->setAutoSize(true);
            }
            $sheet->calculateColumnWidths();
            for ($index = 1; $index <= $columns; $index++) {
                $dimension = $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($index));
                $dimension->setAutoSize(false)->setWidth(min(48, max(14, $dimension->getWidth())));
            }
        }];
    }
}
