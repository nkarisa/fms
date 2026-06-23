<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 11px; color: #222; }
        h1 { font-size: 16px; margin-bottom: 2px; }
        .muted { color: #666; margin-bottom: 10px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { padding: 5px 8px; border-bottom: 1px solid #e0e0e0; }
        td.amount, th.amount { text-align: right; }
        tr.total td { font-weight: bold; border-top: 2px solid #333; }
    </style>
</head>
<body>
    <h1>Trial Balance</h1>
    <div class="muted">{{ $entityName }} &middot; as at {{ $asOf }} &middot; {{ $currency }}</div>

    <table>
        <thead>
            <tr><th>Code</th><th>Account</th><th class="amount">Debit</th><th class="amount">Credit</th></tr>
        </thead>
        <tbody>
            @foreach ($report['rows'] as $row)
                <tr>
                    <td>{{ $row['code'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="amount">{{ $row['debit'] }}</td>
                    <td class="amount">{{ $row['credit'] }}</td>
                </tr>
            @endforeach
            <tr class="total">
                <td colspan="2">TOTAL</td>
                <td class="amount">{{ $report['total_debit'] }}</td>
                <td class="amount">{{ $report['total_credit'] }}</td>
            </tr>
        </tbody>
    </table>
</body>
</html>
