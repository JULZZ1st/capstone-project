<!doctype html>
<html>
<head><meta charset="utf-8"><style>body{font-family:DejaVu Sans,sans-serif;font-size:10px;color:#1e293b}h1{font-size:16px}table{width:100%;border-collapse:collapse}th,td{border:1px solid #cbd5e1;padding:5px;text-align:left}th{background:#f1f5f9}.right{text-align:right}</style></head>
<body>
<h1>{{ $title }}</h1>
<p>Period: {{ $report['period_label'] }} · Records: {{ $report['count'] }}</p>
<p>Cleared: PHP {{ number_format($report['summary']['cleared']['amount'], 2) }} · Pending / uncleared: PHP {{ number_format($report['summary']['pending']['amount'], 2) }} · Bounced / cancelled: PHP {{ number_format($report['summary']['unsuccessful']['amount'], 2) }}</p>
<table><thead><tr><th>Cheque Date</th><th>Clearing Date</th><th>Reference</th><th>Linked Record</th><th>Instrument</th><th>Direction</th><th class="right">Amount (PHP)</th><th>Status</th></tr></thead><tbody>
@forelse($report['rows'] as $row)
<tr><td>{{ optional($row['cheque_date'])->format('Y-m-d') }}</td><td>{{ optional($row['clearing_date'])->format('Y-m-d') ?: '—' }}</td><td>{{ $row['reference'] ?: '—' }}</td><td>{{ $row['linked_record'] ?: '—' }}</td><td>{{ $row['instrument_label'] }}</td><td>{{ $row['type'] }}</td><td class="right">{{ number_format($row['amount'], 2) }}</td><td>{{ $row['status'] }}</td></tr>
@empty
<tr><td colspan="8">No records found for the selected filters.</td></tr>
@endforelse
</tbody></table>
<h2>Instrument Maturity Schedule</h2>
<table><thead><tr><th>Reference</th><th>Instrument</th><th>Maturity Date</th></tr></thead><tbody>
@forelse($report['rows'] as $row)
<tr><td>{{ $row['reference'] ?: 'â€”' }}</td><td>{{ $row['instrument_label'] }}</td><td>{{ optional($row['maturity_date'])->format('Y-m-d') ?: 'Not recorded' }}</td></tr>
@empty
<tr><td colspan="3">No records found for the selected filters.</td></tr>
@endforelse
</tbody></table>
</body></html>
