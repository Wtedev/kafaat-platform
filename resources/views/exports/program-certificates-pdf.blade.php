<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: ibmplexsansarabic; font-size: 9pt; color: #1f2a37; }
        h1 { font-size: 14pt; margin: 0 0 2pt; color: #1f4e5f; }
        .meta { font-size: 8.5pt; color: #6b7280; margin: 0 0 8pt; }
        table { width: 100%; border-collapse: collapse; }
        th { background: #e8eef5; color: #1f3a5f; font-weight: bold; text-align: right; padding: 5pt 4pt; border: 0.5pt solid #d5dde8; }
        td { padding: 4pt; border: 0.5pt solid #e3e8ef; text-align: right; vertical-align: top; }
        tr:nth-child(even) td { background: #fafbfc; }
        .ltr { direction: ltr; }
    </style>
</head>
<body>
    <h1>الشهادات — {{ $program->title }}</h1>
    <p class="meta">عدد المتدربين: {{ en_num(count($rows)) }} · تاريخ التصدير: {{ en_digits(ar_date($generatedAt, 'd MMMM y')) }} {{ $generatedAt->format('H:i') }}</p>
    <table>
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $row)
                <tr>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
