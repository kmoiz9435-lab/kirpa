<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $title }}</title>
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #1f2937; margin: 16px; }
        h1 { font-size: 16px; margin: 0 0 4px 0; }
        .meta { font-size: 10px; color: #6b7280; margin-bottom: 12px; }
        .summary { margin-bottom: 12px; padding: 8px; background: #f3f4f6; border-radius: 4px; }
        .summary span { display: inline-block; margin-right: 18px; font-weight: bold; }
        table { width: 100%; border-collapse: collapse; margin-top: 8px; }
        th, td { border: 1px solid #d1d5db; padding: 5px 7px; text-align: left; }
        th { background: #f9fafb; font-weight: bold; font-size: 10px; text-transform: uppercase; }
        .num { text-align: right; }
    </style>
</head>
<body>
    <h1>{{ $title }}</h1>
    <div class="meta">Generated: {{ now()->format('d M Y, h:i A') }}</div>

    @if (! empty($summary))
        <div class="summary">
            @foreach ($summary as $k => $v)
                <span>{{ ucfirst(str_replace('_', ' ', $k)) }}: {{ is_numeric($v) ? number_format((float) $v, 2) : $v }}</span>
            @endforeach
        </div>
    @endif

    <table>
        <thead>
            <tr>
                @foreach ($columns as $label)
                    <th>{{ $label }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @forelse ($rows as $row)
                <tr>
                    @foreach (array_keys($columns) as $key)
                        @php $val = is_array($row) ? ($row[$key] ?? '') : ($row->$key ?? ''); @endphp
                        <td class="{{ is_numeric($val) ? 'num' : '' }}">
                            {{ is_numeric($val) ? number_format((float) $val, 2) : $val }}
                        </td>
                    @endforeach
                </tr>
            @empty
                <tr>
                    <td colspan="{{ max(1, count($columns)) }}">No records found.</td>
                </tr>
            @endforelse
        </tbody>
    </table>
</body>
</html>
