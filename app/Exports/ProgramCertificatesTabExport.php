<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\ShouldAutoSize;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;

/**
 * The certificates tab of a program as a right-to-left sheet.
 */
class ProgramCertificatesTabExport implements FromArray, ShouldAutoSize, WithEvents, WithHeadings, WithTitle
{
    /**
     * @param  list<string>  $headings
     * @param  list<list<string>>  $rows
     */
    public function __construct(
        private readonly array $headings,
        private readonly array $rows,
    ) {}

    public function headings(): array
    {
        return $this->headings;
    }

    public function array(): array
    {
        return $this->rows;
    }

    public function title(): string
    {
        return 'الشهادات';
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event): void {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);
                $sheet->getStyle('1:1')->getFont()->setBold(true);
                $sheet->freezePane('B2');

                // Source line under the table.
                $row = $sheet->getHighestRow() + 2;
                $sheet->setCellValue('A'.$row, 'وثيقة صادرة إلكترونياً من منصة جمعية كفاءات الأهلية — تاريخ الإصدار: '.now()->timezone((string) config('app.timezone'))->format('Y-m-d H:i'));
                // Merged so it does not widen the name column when columns auto-size.
                $sheet->mergeCells('A'.$row.':'.$sheet->getHighestColumn().$row);
                $sheet->getStyle('A'.$row)->getFont()->setItalic(true)->setSize(9)->getColor()->setARGB('FF6B7280');
            },
        ];
    }
}
