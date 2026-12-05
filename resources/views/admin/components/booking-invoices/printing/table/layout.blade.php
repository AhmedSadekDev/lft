@php
    $tableTitle = $table_title_override
        ?? (($is_attachments ?? false) ? 'الايصالات' : 'تفاصيل الفاتورة');
    $isBw = !empty($bw);
    $accent = '#1E5A8C';
    $theadBg = '#fff';
    $theadColor = '#000';
    $borderColor = $isBw ? '#1E5A8C' : $accent;
    $rowContext = $row_context ?? null;
@endphp
<table style="display: table; width: 100%; margin-top: 0.2rem; border-spacing: 0; border: 1px solid {{ $borderColor }}; border-radius: 4px; overflow: hidden;">
    <thead style="background: {{ $theadBg }}; color: {{ $theadColor }}; font-family: 'Cairo', sans-serif; font-size: 0.7rem; vertical-align: middle; border-bottom: 1px solid {{ $borderColor }};">
        <tr>
            <th style="padding: 5px 8px; text-align: center; font-weight: 700; border-right: 1px solid {{ $borderColor }}; width: 50px;">م</th>
            <th style="padding: 5px 8px; text-align: start; font-weight: 700; border-right: 1px solid {{ $borderColor }};">{{ $tableTitle }}</th>
            <th style="padding: 5px 8px; text-align: center; font-weight: 700; width: 110px;">التكلفة</th>
        </tr>
    </thead>
    <tbody style="font-family: 'Cairo', sans-serif; font-size: 0.7rem; text-align: center; vertical-align: middle;">
        @if(!empty($empty_message) && (isset($items) && count($items) === 0))
            <tr>
                <td style="padding: 10px 8px; border-bottom: 1px solid {{ $borderColor }};">1</td>
                <td style="padding: 10px 8px; text-align: center; border-bottom: 1px solid {{ $borderColor }}; color: #6c757d;">لا توجد بنود</td>
                <td style="padding: 10px 8px; border-bottom: 1px solid {{ $borderColor }};">-</td>
            </tr>
        @else
        @foreach ($items ?? [] as $key => $item)
            @if ($item instanceof \App\Models\BookingContainer)
                @include('admin.components.booking-invoices.printing.table.container-row', [
                    'booking_container' => $item,
                    'key' => $key + 1,
                ])
            @endif
            @if ($item instanceof \App\Models\BookingService)
                @include('admin.components.booking-invoices.printing.table.service-row', [
                    'booking_service' => $item,
                    'key' => $key + 1,
                    'row_context' => $rowContext,
                ])
            @endif
            @if (is_object($item) && isset($item->type) && $item->type === 'grouped_receipt')
                @include('admin.components.booking-invoices.printing.table.grouped-receipt-row', [
                    'groupedService' => $item,
                    'key' => $key + 1,
                ])
            @endif
            @if (is_object($item) && isset($item->type) && $item->type === 'agent_expense_attachment' && isset($item->expense))
                @include('admin.components.booking-invoices.printing.table.agent-expense-receipt-row', [
                    'expense' => $item->expense,
                    'key' => $key + 1,
                    'row_context' => $rowContext,
                ])
            @endif
        @endforeach
        @endif
    </tbody>
</table>
