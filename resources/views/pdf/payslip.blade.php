<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 12px; color: #222; }
        h1 { font-size: 18px; margin-bottom: 2px; }
        .muted { color: #666; }
        table { width: 100%; border-collapse: collapse; margin-top: 12px; }
        th, td { padding: 6px 8px; border-bottom: 1px solid #ddd; }
        td.amount, th.amount { text-align: right; }
        tr.net td { font-weight: bold; border-top: 2px solid #333; }
        .section { margin-top: 4px; color: #888; text-transform: uppercase; font-size: 10px; }
    </style>
</head>
<body>
    <h1>Payslip</h1>
    <div class="muted">
        {{ $employeeName }} &middot; {{ $period }}<br>
        Currency: {{ $currency }}
    </div>

    <table>
        <thead>
            <tr><th>Item</th><th class="amount">Amount</th></tr>
        </thead>
        <tbody>
            @foreach ($lines as $line)
                <tr @class(['net' => $line['type'] === 'net'])>
                    <td>{{ $line['label'] }}</td>
                    <td class="amount">{{ $line['amount'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
</body>
</html>
