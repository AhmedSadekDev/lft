<?php

namespace App\Exports;

use Maatwebsite\Excel\Concerns\FromArray;
use Maatwebsite\Excel\Concerns\WithHeadings;

class FleetPeriodExport implements FromArray, WithHeadings
{
    public function __construct(private array $report)
    {
    }

    public function array(): array
    {
        $rows = [];
        foreach ($this->report['cars'] as $row) {
            $rows[] = [
                $row['car']->fleetLabel(),
                $row['trip_amount'],
                $row['driver_expenses'],
                $row['maintenance'],
                $row['parts'],
                $row['net'],
            ];
        }
        $rows[] = [
            'الإجمالي',
            $this->report['totals']['trip_amount'],
            $this->report['totals']['driver_expenses'],
            $this->report['totals']['maintenance'],
            $this->report['totals']['parts'],
            $this->report['totals']['net'],
        ];

        return $rows;
    }

    public function headings(): array
    {
        return ['العربية', 'قيمة النقلات', 'مصروف السواقين', 'الصيانة', 'قطع الغيار', 'الصافي'];
    }
}
