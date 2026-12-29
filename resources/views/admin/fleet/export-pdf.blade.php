<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="UTF-8">
    <title>{{ $document['title'] }}</title>
    <style>
        body { font-family: dejavusans, sans-serif; direction: rtl; text-align: right; font-size: 9pt; color: #222; }
        h1 { text-align: center; font-size: 16pt; margin: 0 0 4px; }
        .subtitle { text-align: center; color: #555; margin-bottom: 12px; }
        h2 { font-size: 11pt; margin: 14px 0 6px; color: #1f4e79; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #1f4e79; color: #fff; border: 1px solid #1f4e79; padding: 5px; text-align: center; }
        td { border: 1px solid #ccc; padding: 4px 5px; text-align: center; }
        tr.even td { background: #f6f8fb; }
        tr.total td { background: #dce6f1; font-weight: bold; }
        td.num { white-space: nowrap; }
    </style>
</head>
<body>
    <h1>{{ $document['title'] }}</h1>
    <div class="subtitle">{{ $document['subtitle'] ?? '' }}</div>

    @foreach($document['sections'] as $section)
        <h2>{{ $section['title'] }}</h2>
        <table>
            <thead>
                <tr>
                    @foreach($section['headings'] as $heading)
                        <th>{{ $heading }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @forelse($section['rows'] as $r => $row)
                    <tr class="{{ $r % 2 ? 'even' : '' }}">
                        @foreach($row as $c => $value)
                            <td class="{{ isset($section['formats'][$c]) ? 'num' : '' }}" @if(is_numeric($value)) dir="ltr" @endif>{{ \App\Services\FleetExportService::formatCell($section, $c, $value) }}</td>
                        @endforeach
                    </tr>
                @empty
                    <tr><td colspan="{{ count($section['headings']) }}">لا توجد بيانات</td></tr>
                @endforelse
                @if(! empty($section['total']) && $section['rows'] !== [])
                    <tr class="total">
                        @foreach($section['total'] as $c => $value)
                            <td class="{{ isset($section['formats'][$c]) ? 'num' : '' }}" @if(is_numeric($value)) dir="ltr" @endif>{{ $value === '' ? '' : \App\Services\FleetExportService::formatCell($section, $c, $value) }}</td>
                        @endforeach
                    </tr>
                @endif
            </tbody>
        </table>
    @endforeach
</body>
</html>
