@php
    $fields = $row['fields'] ?? [];
    $cols = max(1, (int) ($row['cols'] ?? 2));
    $chunks = array_chunk($fields, $cols);
@endphp
@if(($row['title'] ?? '') !== '')
    <div class="title">{{ $row['title'] }}</div>
@endif
@if(count($chunks) > 0)
    <table class="rowtbl" style="margin-top: 2px;">
        @foreach($chunks as $chunk)
            <tr>
                @foreach($chunk as $field)
                    <td style="width: {{ round(100 / $cols, 2) }}%; padding: 1px 2px;">
                        <span class="muted">{{ $field[0] }}</span>
                        <span class="val" @if(!empty($field[2])) style="font-weight: bold;" @endif>{{ $field[1] }}</span>
                    </td>
                @endforeach
                @for($i = count($chunk); $i < $cols; $i++)
                    <td></td>
                @endfor
            </tr>
        @endforeach
    </table>
@endif
@if(!empty($row['note']))
    <div class="note" style="margin-top: 2px;"><b>ملاحظات:</b> {{ $row['note'] }}</div>
@endif
@if(!empty($row['has_image']))
    <div class="rcpt" style="margin-top: 2px;"><b>الإيصال:</b> مرفق في صفحات المرفقات</div>
@endif
