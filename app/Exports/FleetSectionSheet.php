<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithCustomValueBinder;
use Maatwebsite\Excel\Concerns\WithEvents;
use Maatwebsite\Excel\Concerns\WithTitle;
use Maatwebsite\Excel\Events\AfterSheet;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Cell\DefaultValueBinder;

class FleetSectionSheet extends DefaultValueBinder implements FromArray, WithCustomValueBinder, WithEvents, WithTitle
{
    private const HEADING_ROW = 4;

    public function __construct(private array $document, private array $section, private int $index)
    {
    }

    public function title(): string
    {
        $name = preg_replace('/[\\\\\/\?\*\[\]:]/u', ' ', $this->section['title']);

        return mb_substr($this->index.' '.$name, 0, 31);
    }

    public function array(): array
    {
        $rows = [
            [$this->document['title'].' — '.$this->section['title']],
            [$this->document['subtitle'] ?? ''],
            [''],
            $this->section['headings'],
        ];

        if ($this->section['rows'] === []) {
            $rows[] = ['لا توجد بيانات'];
        }
        foreach ($this->section['rows'] as $row) {
            $rows[] = array_values($row);
        }
        if ($this->hasTotal()) {
            $rows[] = array_values($this->section['total']);
        }

        return $rows;
    }

    private function hasTotal(): bool
    {
        return ! empty($this->section['total']) && $this->section['rows'] !== [];
    }

    /** Text stays text, so phone numbers keep their leading zero. */
    public function bindValue(Cell $cell, $value)
    {
        if (is_string($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_STRING);

            return true;
        }

        return parent::bindValue($cell, $value);
    }

    public function registerEvents(): array
    {
        return [
            AfterSheet::class => function (AfterSheet $event) {
                $sheet = $event->sheet->getDelegate();
                $sheet->setRightToLeft(true);
                $last = Coordinate::stringFromColumnIndex(count($this->section['headings']));
                $heading = 'A'.self::HEADING_ROW.':'.$last.self::HEADING_ROW;

                $sheet->getStyle('A1')->getFont()->setBold(true)->setSize(13);
                $sheet->getStyle($heading)->getFont()->setBold(true);
                $sheet->getStyle($heading)->getFill()->setFillType('solid')->getStartColor()->setRGB('DCE6F1');

                $end = $sheet->getHighestRow();
                foreach ($this->section['formats'] ?? [] as $column => $decimals) {
                    $letter = Coordinate::stringFromColumnIndex($column + 1);
                    $format = '#,##0'.($decimals > 0 ? '.'.str_repeat('0', $decimals) : '');
                    $sheet->getStyle($letter.(self::HEADING_ROW + 1).':'.$letter.$end)->getNumberFormat()->setFormatCode($format);
                }
                if ($this->hasTotal()) {
                    $sheet->getStyle('A'.$end.':'.$last.$end)->getFont()->setBold(true);
                }
                foreach ($this->section['headings'] as $column => $label) {
                    $width = mb_strlen((string) $label);
                    foreach (array_merge($this->section['rows'], [$this->section['total'] ?? []]) as $row) {
                        $value = $row[$column] ?? '';
                        $width = max($width, mb_strlen(is_float($value) ? number_format($value, 3) : (string) $value));
                    }
                    $sheet->getColumnDimension(Coordinate::stringFromColumnIndex($column + 1))->setWidth(min(50, max(12, $width + 4)));
                }
                $sheet->freezePane('A'.(self::HEADING_ROW + 1));
            },
        ];
    }
}
