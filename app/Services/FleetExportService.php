<?php

namespace App\Services;

use App\Exports\FleetDocumentExport;
use Maatwebsite\Excel\Facades\Excel;
use Mpdf\Mpdf;

/** Builds the Excel / PDF version of each fleet page from the page's own data. */
class FleetExportService
{
    public function download(array $document, string $format)
    {
        $name = trim(preg_replace('/[\\\\\/:*?"<>|]+/u', '-', $document['file']));

        if ($format === 'excel') {
            return Excel::download(new FleetDocumentExport($document), $name.'.xlsx');
        }

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => 'A4-L',
            'default_font' => 'dejavusans',
            'directionality' => 'rtl',
            'margin_left' => 8,
            'margin_right' => 8,
            'margin_top' => 10,
            'margin_bottom' => 12,
        ]);
        $mpdf->SetTitle($document['title']);
        $mpdf->SetFooter('{PAGENO} / {nbpg}');
        $mpdf->WriteHTML(view('admin.fleet.export-pdf', ['document' => $document])->render());

        return response($mpdf->Output('', 'S'), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => \Symfony\Component\HttpFoundation\HeaderUtils::makeDisposition(
                'attachment',
                $name.'.pdf',
                'fleet.pdf'
            ),
        ]);
    }

    public static function formatCell(array $section, int $column, $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }
        if (isset($section['formats'][$column]) && is_numeric($value)) {
            return number_format((float) $value, $section['formats'][$column]);
        }

        return (string) $value;
    }

    public function fleet(array $data): array
    {
        $report = $data['report'];
        $rows = $report['cars']->map(fn ($row) => [
            $row['car']->fleetLabel(),
            $row['car']->odometer ? (int) $row['car']->odometer : '',
            (float) $row['trip_amount'],
            (float) $row['driver_expenses'],
            round($row['maintenance'] + $row['parts'], 2),
            (float) $row['net'],
        ])->values()->all();
        $t = $report['totals'];

        return [
            'title' => 'أسطول الشركة',
            'subtitle' => 'تصفية شهر '.$data['month'],
            'file' => 'أسطول_الشركة_'.$data['month'],
            'sections' => [[
                'title' => 'سيارات الشركة',
                'headings' => ['العربية', 'العداد', 'نقلات الشهر', 'مصروف السواقين', 'صيانة وقطع', 'صافي الشهر'],
                'rows' => $rows,
                'total' => ['الإجمالي', '', (float) $t['trip_amount'], (float) $t['driver_expenses'], round($t['maintenance'] + $t['parts'], 2), (float) $t['net']],
                'formats' => [1 => 0, 2 => 2, 3 => 2, 4 => 2, 5 => 2],
            ]],
        ];
    }

    public function car(array $data): array
    {
        $row = $data['row'];
        $car = $data['car'];

        $trips = $data['trips']->map(fn ($trip) => [
            $trip->trip_date?->format('Y-m-d'),
            $trip->kindLabel().($trip->kind === 'container' ? ' (غير محسوبة)' : ''),
            $trip->driver?->name ?? '',
            $trip->destination ?? '',
            $trip->counterparty ?? '',
            (float) $trip->trip_amount,
            (float) ($trip->entries->firstWhere('kind', 'custody')?->amount ?? 0),
            $trip->odometer ? (int) $trip->odometer : '',
            $trip->notes ?? '',
        ])->values()->all();

        $policies = $row['policies']->map(fn ($policy) => [
            $this->policyDate($policy),
            (string) $policy->id,
            $policy->driver?->name ?? '',
            (float) ($policy->cost ?? 0),
            (float) ($policy->money_transfer?->value ?? 0),
            (float) $policy->car_expenses->sum('value'),
        ])->values()->all();

        $entries = $data['entries']->map(fn ($entry) => [
            $entry->entry_date?->format('Y-m-d'),
            $entry->driver?->name ?? '',
            $entry->kindLabel(),
            $entry->categoryLabel(),
            (float) $entry->amount,
            $entry->notes ?? '',
        ])->values()->all();

        $maintenance = $data['maintenances']->map(fn ($item) => [
            $item->maintained_at?->format('Y-m-d'),
            $item->title,
            $item->paid_from_custody ? 'من العهدة — '.($item->driver?->name ?? '') : 'على العربية',
            $item->odometer ? (int) $item->odometer : '',
            (float) $item->cost,
            $item->notes ?? '',
        ])->values()->all();

        $issues = $data['issues']->map(fn ($issue) => [
            $issue->issued_at?->format('Y-m-d'),
            $issue->part_name,
            (float) $issue->quantity,
            (float) $issue->total_cost,
        ])->values()->all();

        return [
            'title' => 'حساب العربية '.$car->fleetLabel(),
            'subtitle' => 'شهر '.$data['month'].' — العداد الحالي: '.($car->odometer ? number_format($car->odometer) : 'غير مسجّل'),
            'file' => 'حساب_العربية_'.$car->car_number.'_'.$data['month'],
            'sections' => [
                [
                    'title' => 'ملخص الشهر',
                    'headings' => ['قيمة النقلات', 'مصروف السواقين', 'صيانة', 'قطع غيار', 'صافي الشهر'],
                    'rows' => [[(float) $row['trip_amount'], (float) $row['driver_expenses'], (float) $row['maintenance'], (float) $row['parts'], (float) $row['net']]],
                    'formats' => [0 => 2, 1 => 2, 2 => 2, 3 => 2, 4 => 2],
                ],
                [
                    'title' => 'نقلات الأسطول',
                    'headings' => ['التاريخ', 'النوع', 'السواق', 'الوجهة', 'الطرف', 'القيمة', 'العهدة', 'العداد', 'ملاحظات'],
                    'rows' => $trips,
                    'total' => ['الإجمالي', '', '', '', '', (float) $row['trips']->sum('trip_amount'), $this->sum($trips, 6), '', ''],
                    'formats' => [5 => 2, 6 => 2, 7 => 0],
                ],
                [
                    'title' => 'بوالص التشغيل',
                    'headings' => ['التاريخ', 'رقم البوليصة', 'السواق', 'قيمة النقلة', 'العهدة', 'مصروف مسجّل'],
                    'rows' => $policies,
                    'total' => ['الإجمالي', '', '', $this->sum($policies, 3), $this->sum($policies, 4), $this->sum($policies, 5)],
                    'formats' => [3 => 2, 4 => 2, 5 => 2],
                ],
                [
                    'title' => 'حركات السواقين',
                    'headings' => ['التاريخ', 'السواق', 'الحركة', 'البند', 'المبلغ', 'ملاحظات'],
                    'rows' => $entries,
                    'formats' => [4 => 2],
                ],
                [
                    'title' => 'الصيانة',
                    'headings' => ['التاريخ', 'البيان', 'الدفع', 'العداد', 'التكلفة', 'ملاحظات'],
                    'rows' => $maintenance,
                    'total' => ['الإجمالي', '', '', '', $this->sum($maintenance, 4), ''],
                    'formats' => [3 => 0, 4 => 2],
                ],
                [
                    'title' => 'قطع الغيار',
                    'headings' => ['التاريخ', 'الصنف', 'الكمية', 'التكلفة'],
                    'rows' => $issues,
                    'total' => ['الإجمالي', '', '', $this->sum($issues, 3)],
                    'formats' => [2 => 3, 3 => 2],
                ],
            ],
        ];
    }

    public function report(array $report, string $label): array
    {
        $rows = [];
        $details = [];
        foreach ($report['cars'] as $row) {
            $car = $row['car']->fleetLabel();
            $rows[] = [$car, (float) $row['trip_amount'], (float) $row['driver_expenses'], (float) $row['maintenance'], (float) $row['parts'], (float) $row['net']];
            foreach ($row['trips'] as $trip) {
                $details[] = [$car, $trip->trip_date?->format('Y-m-d'), $trip->kindLabel(), $trip->driver?->name ?? '', trim($trip->destination.' '.$trip->counterparty), (float) $trip->trip_amount, ''];
            }
            foreach ($row['policies'] as $policy) {
                $details[] = [$car, $this->policyDate($policy), 'بوليصة '.$policy->id, $policy->driver?->name ?? '', '', (float) ($policy->cost ?? 0), (float) $policy->car_expenses->sum('value')];
            }
        }
        $t = $report['totals'];

        return [
            'title' => 'تصفية الأسطول',
            'subtitle' => $label.' — من '.$report['from'].' إلى '.$report['to'],
            'file' => 'تصفية_الأسطول_'.$report['from'].'_'.$report['to'],
            'sections' => [
                [
                    'title' => 'التصفية',
                    'headings' => ['العربية', 'قيمة النقلات', 'مصروف السواقين', 'الصيانة', 'قطع الغيار', 'الصافي'],
                    'rows' => $rows,
                    'total' => ['الإجمالي', (float) $t['trip_amount'], (float) $t['driver_expenses'], (float) $t['maintenance'], (float) $t['parts'], (float) $t['net']],
                    'formats' => [1 => 2, 2 => 2, 3 => 2, 4 => 2, 5 => 2],
                ],
                [
                    'title' => 'تفاصيل النقلات',
                    'headings' => ['العربية', 'التاريخ', 'النوع', 'السواق', 'الوجهة / الطرف', 'القيمة', 'مصروف البوليصة'],
                    'rows' => $details,
                    'total' => ['الإجمالي', '', '', '', '', $this->sum($details, 5), $this->sum($details, 6)],
                    'formats' => [5 => 2, 6 => 2],
                ],
            ],
        ];
    }

    public function drivers(array $data): array
    {
        $rows = $data['drivers']->map(fn ($driver) => [
            $driver->name,
            $driver->phonesText(),
            $data['driversReady'] ? ($driver->isCompanyOwned() ? 'سواق شركة' : 'سواق غريب') : '',
            (float) ($data['balances'][$driver->id] ?? 0),
        ])->values()->all();

        return [
            'title' => 'حسابات السواقين',
            'subtitle' => 'بتاريخ '.now()->toDateString(),
            'file' => 'حسابات_السواقين_'.now()->toDateString(),
            'sections' => [[
                'title' => 'حسابات السواقين',
                'headings' => ['السواق', 'الهاتف', 'النوع', 'المتبقي معه'],
                'rows' => $rows,
                'total' => ['الإجمالي', '', '', $this->sum($rows, 3)],
                'formats' => [3 => 2],
            ]],
        ];
    }

    public function driver(array $data): array
    {
        $driver = $data['driver'];
        $rows = $data['rows']->map(fn ($row) => [
            $row['date'],
            $row['kind_label'],
            $row['category_label'],
            $row['car_label'],
            (float) $row['amount'],
            empty($row['counts']) ? 'غير محسوبة' : 'محسوبة',
            (float) $row['after'],
            $row['notes'],
        ])->values()->all();

        return [
            'title' => 'كشف حساب السواق '.$driver->name,
            'subtitle' => 'المتبقي معه: '.number_format($data['balance'], 2).' ج.م — بتاريخ '.now()->toDateString(),
            'file' => 'كشف_حساب_السواق_'.$driver->name.'_'.now()->toDateString(),
            'sections' => [[
                'title' => 'حركات السواق',
                'headings' => ['التاريخ', 'الحركة', 'البند', 'العربية', 'المبلغ', 'الاحتساب', 'الرصيد بعده', 'ملاحظات'],
                'rows' => $rows,
                'total' => ['المتبقي معه', '', '', '', '', '', (float) $data['balance'], ''],
                'formats' => [4 => 2, 6 => 2],
            ]],
        ];
    }

    public function garage(array $data, $issues): array
    {
        $onHand = $data['onHand']->map(fn ($item) => [$item['part_name'], (float) $item['remaining_qty'], (float) $item['value']])->values()->all();
        $batches = $data['batches']->map(fn ($batch) => [
            $batch->purchased_at?->format('Y-m-d'),
            $batch->part_name,
            (float) $batch->quantity,
            (float) $batch->remaining_qty,
            (float) $batch->unit_cost,
            $batch->notes ?? '',
        ])->values()->all();
        $issued = $issues->map(fn ($issue) => [
            $issue->issued_at?->format('Y-m-d'),
            $issue->part_name,
            $issue->car?->fleetLabel() ?? '',
            (float) $issue->quantity,
            (float) $issue->total_cost,
            $issue->odometer ? (int) $issue->odometer : '',
        ])->values()->all();

        return [
            'title' => 'مخزن الجراج',
            'subtitle' => 'قيمة المخزن: '.number_format($data['garageValue'], 2).' ج.م — بتاريخ '.now()->toDateString(),
            'file' => 'مخزن_الجراج_'.now()->toDateString(),
            'sections' => [
                [
                    'title' => 'الرصيد في الجراج',
                    'headings' => ['الصنف', 'المتبقي', 'قيمة المتبقي'],
                    'rows' => $onHand,
                    'total' => ['الإجمالي', '', (float) $data['garageValue']],
                    'formats' => [1 => 3, 2 => 2],
                ],
                [
                    'title' => 'دفعات الشراء',
                    'headings' => ['التاريخ', 'الصنف', 'الكمية', 'المتبقي', 'تكلفة الوحدة', 'ملاحظات'],
                    'rows' => $batches,
                    'formats' => [2 => 3, 3 => 3, 4 => 2],
                ],
                [
                    'title' => 'حركة الصرف',
                    'headings' => ['التاريخ', 'الصنف', 'العربية', 'الكمية', 'التكلفة', 'العداد'],
                    'rows' => $issued,
                    'total' => ['الإجمالي', '', '', '', $this->sum($issued, 4), ''],
                    'formats' => [3 => 3, 4 => 2, 5 => 0],
                ],
            ],
        ];
    }

    private function policyDate($policy): string
    {
        return substr((string) ($policy->getRawOriginal('date') ?: $policy->getRawOriginal('created_at')), 0, 10);
    }

    private function sum(array $rows, int $column): float
    {
        return round(array_sum(array_map(fn ($row) => (float) ($row[$column] ?? 0), $rows)), 2);
    }
}
