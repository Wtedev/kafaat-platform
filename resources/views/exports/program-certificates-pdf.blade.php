<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: ibmplexsansarabic; font-size: 8pt; color: #1f2a37; }
        .head { width: 100%; border-collapse: collapse; margin-bottom: 4mm; }
        .head td { border: 0; padding: 0; vertical-align: middle; }
        .eyebrow { font-size: 8pt; color: #6d6e71; margin: 0 0 1mm; }
        h1 { font-size: 15pt; margin: 0 0 1.5mm; color: #335483; font-weight: bold; }
        .meta { font-size: 8.5pt; color: #6d6e71; margin: 0; }
        .rule { height: 0.8mm; background: #335483; margin: 0 0 5mm; }
        table.data { width: 100%; border-collapse: collapse; }
        table.data th { background: #335483; color: #ffffff; font-weight: bold; text-align: right; padding: 2mm 1.5mm; border: 0.3pt solid #335483; }
        table.data td { padding: 1.8mm 1.5mm; border-bottom: 0.3pt solid #dfe5ee; text-align: right; vertical-align: top; }
        table.data tr.alt td { background: #f5f8fb; }
    </style>
</head>
<body>
    <table class="head">
        <tr>
            <td>
                <p class="eyebrow">تقرير الشهادات والحضور</p>
                <h1>{{ $program->title }}</h1>
                <p class="meta">عدد المتدربين: {{ en_num(count($rows)) }} &nbsp;|&nbsp; تاريخ الإصدار: {{ en_digits(ar_date($generatedAt, 'd MMMM y')) }}، الساعة {{ $generatedAt->format('H:i') }}</p>
            </td>
            <td style="text-align: left; width: 32mm;">
                <img src="{{ resource_path('images/pdf/kafaat-logo.png') }}" style="height: 19mm;" alt="">
            </td>
        </tr>
    </table>
    <div class="rule"></div>

    <table class="data">
        <thead>
            <tr>
                @foreach ($headings as $heading)
                    <th>{{ $heading }}</th>
                @endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rows as $i => $row)
                <tr @class(['alt' => $i % 2 === 1])>
                    @foreach ($row as $cell)
                        <td>{{ $cell }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
