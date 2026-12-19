<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ $title }}</title>
    <style>
        * { font-family: DejaVu Sans, sans-serif; }
        body { font-size: 9pt; color: #1f2937; margin: 0; }
        h1 { font-size: 15pt; margin: 0 0 2pt; }
        .meta { color: #6b7280; margin-bottom: 12pt; }
        table { width: 100%; border-collapse: collapse; }
        th { text-align: left; border-bottom: 1pt solid #6b7280; padding: 4pt; font-size: 8pt; text-transform: uppercase; color: #374151; }
        td { border-bottom: 0.5pt solid #e5e7eb; padding: 4pt; vertical-align: top; }
        .right { text-align: right; }
        .mono { font-family: DejaVu Sans Mono, monospace; }
        .section td { background: #f3f4f6; font-weight: bold; padding-top: 6pt; }
        .total td { border-top: 1pt solid #1f2937; border-bottom: 1.5pt double #1f2937; font-weight: bold; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="meta">{{ $tenantName }} · {{ $subtitle }}</div>

    <table>
        <thead>
            <tr>
                @foreach ($columns as $col)
                    <th class="{{ ($col['align'] ?? 'left') === 'right' ? 'right' : '' }}">{{ $col['label'] }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr class="{{ $row['kind'] ?? '' }}">
                    @foreach ($row['cells'] as $idx => $cell)
                        @php $align = ($columns[$idx]['align'] ?? 'left') === 'right' ? 'right mono' : ''; @endphp
                        <td class="{{ $align }}">{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
