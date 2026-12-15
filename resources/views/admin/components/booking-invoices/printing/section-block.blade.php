@php
    $isBw = !empty($bw);
    $border = $border_color ?? '#1E5A8C';
    $titleColor = '#000';
    $tableTitle = $table_title ?? ($group['label'] ?? 'التفاصيل');
    $hideTitle = !empty($hide_title);
    $rowContext = $row_context ?? ($group['section'] ?? null);
@endphp
{{-- Do NOT use page-break-inside:avoid here: tall invoices (many containers)
     get pushed to page 2 and leave page 1 looking blank (letterhead only). --}}
<div class="invoice-section-block" style="margin-bottom: 16px; padding: 10px; border: 1px solid {{ $border }}; border-radius: 6px;">
    @if(!$hideTitle)
        <div style="background: #fff; color: {{ $titleColor }}; padding: 8px 12px; border-radius: 6px; margin-bottom: 8px; border: 1px solid {{ $border }}; display: flex; justify-content: space-between; align-items: center;">
            <strong style="font-family: 'Cairo', sans-serif; font-size: 14px;">{{ $section_title ?? ($group['label'] ?? '') }}</strong>
            <span style="font-family: 'Cairo', sans-serif; font-size: 12px; font-weight: 700;">{{ $group['number'] ?? '' }}</span>
        </div>
    @else
        <div style="margin-bottom: 8px; text-align: left; direction: ltr;">
            <span style="font-family: 'Cairo', sans-serif; font-size: 12px; font-weight: 700; color: #333;">{{ $group['number'] ?? '' }}</span>
        </div>
    @endif

    @include('admin.components.booking-invoices.printing.table.layout', [
        'items' => $group['items'] ?? collect(),
        'is_attachments' => ($group['section'] ?? '') !== 'tax',
        'empty_message' => ($group['items'] ?? collect())->isEmpty(),
        'table_title_override' => $tableTitle,
        'bw' => $isBw,
        'row_context' => $rowContext,
    ])

    @if(($group['items'] ?? collect())->isNotEmpty() || ($group['section'] ?? '') === 'tax')
        @include('admin.components.booking-invoices.printing.section-totals', [
            'group' => $group,
            'show_vat' => ($group['section'] ?? '') === 'tax',
            'border_color' => $border,
            'accent_color' => $border,
            'total_label' => ($group['section'] ?? '') === 'tax' ? 'إجمالي الفاتورة' : 'الإجمالي الفرعي',
        ])
    @endif
</div>
