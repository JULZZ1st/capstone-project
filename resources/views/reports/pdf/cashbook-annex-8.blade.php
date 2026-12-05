<!doctype html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: DejaVu Sans, sans-serif; font-size: 8px; color: #172033; }
        h1 { font-size: 15px; margin: 0 0 3px; }
        p { margin: 2px 0; }
        table { border-collapse: collapse; width: 100%; margin-top: 10px; }
        th, td { border: 1px solid #7d8795; padding: 4px; }
        th { text-align: center; background: #e9eef5; }
        .right { text-align: right; }
        .muted { color: #64748b; }
        .section { margin-top: 12px; }
    </style>
</head>
<body>
    <h1>Annex 8 - CASHBOOK</h1>
    <p>Barangay: {{ $report['barangay_name'] }}</p>
    <p>Barangay Treasurer: {{ $report['treasurer_name'] }}</p>
    <p>Calendar Year / Reporting Period: {{ $report['period_label'] }}</p>
    <table>
        <thead>
            <tr>
                <th rowspan="2">Date</th><th rowspan="2">Particulars</th><th rowspan="2">Reference</th>
                <th colspan="3">Cash in Local Treasury</th><th colspan="3">Cash in Bank</th>
                <th colspan="2">Cash Advance</th><th colspan="2">Petty Cash</th>
            </tr>
            <tr>
                <th>Collections</th><th>Deposits</th><th>Balance</th>
                <th>Deposits</th><th>Checks Issued / Bank Deductions</th><th>Balance</th>
                <th>Receipt / Disbursements</th><th>Balance</th>
                <th>Receipt / Replenishment (Payments)</th><th>Balance</th>
            </tr>
        </thead>
        <tbody>
            <tr>
                <td colspan="3"><strong>Beginning balance</strong></td><td></td><td></td>
                <td class="right">{{ number_format($report['beginning_local_balance'], 2) }}</td><td></td><td></td>
                <td class="right">{{ number_format($report['beginning_bank_balance'], 2) }}</td>
                <td class="muted">N/A</td><td class="muted">N/A</td><td class="muted">N/A</td><td class="muted">N/A</td>
            </tr>
            @foreach($report['rows'] as $row)
                <tr>
                    <td>{{ $row['date']->format('Y-m-d') }}</td><td>{{ $row['particulars'] }}</td><td>{{ $row['reference'] }}</td>
                    <td class="right">{{ $row['local_collection'] ? number_format($row['local_collection'], 2) : '-' }}</td>
                    <td class="right">{{ $row['local_deposit'] ? number_format($row['local_deposit'], 2) : '-' }}</td>
                    <td class="right">{{ number_format($row['local_balance'], 2) }}</td>
                    <td class="right">{{ $row['bank_deposit'] ? number_format($row['bank_deposit'], 2) : '-' }}</td>
                    <td class="right">{{ ($row['local_outflow'] + $row['bank_outflow']) ? number_format($row['local_outflow'] + $row['bank_outflow'], 2) : '-' }}</td>
                    <td class="right">{{ number_format($row['bank_balance'], 2) }}</td>
                    <td class="muted">N/A</td><td class="muted">N/A</td><td class="muted">N/A</td><td class="muted">N/A</td>
                </tr>
            @endforeach
            <tr>
                <td colspan="3"><strong>Ending balance</strong></td>
                <td class="right">{{ number_format($report['local_collections'], 2) }}</td>
                <td class="right">{{ number_format($report['local_deposits'], 2) }}</td>
                <td class="right"><strong>{{ number_format($report['ending_local_balance'], 2) }}</strong></td>
                <td class="right">{{ number_format($report['bank_deposits'], 2) }}</td>
                <td class="right">{{ number_format($report['bank_outflows'], 2) }}</td>
                <td class="right"><strong>{{ number_format($report['ending_bank_balance'], 2) }}</strong></td>
                <td class="muted">N/A</td><td class="muted">N/A</td><td class="muted">N/A</td><td class="muted">N/A</td>
            </tr>
        </tbody>
    </table>
    <p class="muted">Cash Advance and Petty Cash: N/A - these workflows are outside the currently supported system scope.</p>
    <div class="section">
        <strong>CERTIFICATION</strong>
        <p>I hereby certify that the foregoing is a correct and complete record of all my collections, deposits/remittances and balances of my accounts in the Cash - In Local Treasury, Cash in Bank, Cash Advances, and Petty Cash as of {{ $report['period_end']->format('F j, Y') }}.</p>
        <br><p>______________________________</p><p>{{ $report['treasurer_name'] }}</p><p>Barangay Treasurer</p>
        <p>Date: {{ $report['certification']?->certification_date?->format('F j, Y') ?: '________________' }}</p>
        <p class="muted">System verification status: {{ $report['certification']?->status ? str_replace('_', ' ', $report['certification']->status) : 'draft' }}. This status is not a legal signature.</p>
    </div>
</body>
</html>
