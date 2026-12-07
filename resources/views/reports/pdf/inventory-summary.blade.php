<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <title>Inventory Report · {{ $report['period_label'] }}</title>
    <style>
        @page { margin: 24px 26px; }
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 8px; color: #1e293b; }
        h1 { font-size: 17px; margin: 0 0 3px; }
        h2 { font-size: 11px; margin: 15px 0 6px; color: #0f172a; page-break-after: avoid; }
        .brand { color: #475569; font-size: 9px; margin-bottom: 3px; }
        .subtitle { color: #64748b; margin: 0 0 12px; }
        .summary { width: 100%; border-collapse: separate; border-spacing: 5px 0; margin: 0 -5px 12px; }
        .summary td { width: 25%; border: 1px solid #cbd5e1; background: #f8fafc; padding: 7px; vertical-align: top; }
        .summary b { display: block; color: #64748b; font-size: 7px; text-transform: uppercase; }
        .summary span { display: block; margin-top: 4px; font-size: 10px; font-weight: bold; }
        table.data { width: 100%; border-collapse: collapse; margin: 0 0 10px; page-break-inside: auto; }
        .data th, .data td { border: 1px solid #cbd5e1; padding: 4px 5px; text-align: left; vertical-align: top; }
        .data th { background: #f1f5f9; font-size: 7px; }
        .data tr { page-break-inside: avoid; }
        .right { text-align: right !important; white-space: nowrap; }
        .category { background: #ecfdf5; font-weight: bold; }
        .subcategory { background: #f8fafc; font-weight: bold; }
        .subtotal { font-weight: bold; background: #f1f5f9; }
        .muted { color: #64748b; }
    </style>
</head>
<body>
    <p class="brand">{{ config('dashboard.barangay_name') }}</p>
    <h1>Inventory Report</h1>
    <p class="subtitle">Reporting period: {{ $report['period_label'] }} · Generated {{ $report['generated_at']->format('M j, Y H:i') }}</p>

    <table class="summary">
        <tr>
            <td><b>Total Items Received</b><span>{{ $report['movement_totals']['in_kind_received'] }}</span></td>
            <td><b>Total Items Released</b><span>{{ $report['movement_totals']['stock_out'] }}</span></td>
            <td><b>Total Items Returned</b><span>{{ $report['movement_totals']['returned'] }}</span></td>
            <td><b>Current Available Stock</b><span>{{ $report['movement_totals']['current_available_stock'] }}</span></td>
        </tr>
    </table>

    <h2>Category Summary Comparison</h2>
    <table class="data">
        <thead><tr><th>Category / Subcategory / Item</th><th>SKU</th><th class="right">Received</th><th class="right">Released</th><th class="right">Returned</th><th>Unit</th></tr></thead>
        <tbody>
        @forelse ($report['category_summary'] as $category)
            <tr class="category"><td>{{ $category['label'] }}</td><td></td><td colspan="4"></td></tr>
            @foreach ($category['subcategories'] as $subcategory)
                <tr class="subcategory"><td colspan="6">{{ $subcategory['label'] }}</td></tr>
                @foreach ($subcategory['items'] as $item)
                    <tr><td>{{ $item['item'] }}</td><td>{{ $item['sku'] ?: '—' }}</td><td class="right">{{ number_format($item['received'], 2) }}</td><td class="right">{{ number_format($item['released'], 2) }}</td><td class="right">{{ number_format($item['returned'], 2) }}</td><td>{{ $item['unit'] }}</td></tr>
                @endforeach
                @foreach ($subcategory['totals'] as $unit => $totals)
                    <tr class="subtotal"><td colspan="2">Subtotal · {{ $subcategory['label'] }}</td><td class="right">{{ number_format($totals['received'], 2) }}</td><td class="right">{{ number_format($totals['released'], 2) }}</td><td class="right">{{ number_format($totals['returned'], 2) }}</td><td>{{ $unit }}</td></tr>
                @endforeach
            @endforeach
            @foreach ($category['totals'] as $unit => $totals)
                <tr class="subtotal"><td colspan="2">Total · {{ $category['label'] }}</td><td class="right">{{ number_format($totals['received'], 2) }}</td><td class="right">{{ number_format($totals['released'], 2) }}</td><td class="right">{{ number_format($totals['returned'], 2) }}</td><td>{{ $unit }}</td></tr>
            @endforeach
        @empty
            <tr><td colspan="6">No category activity was recorded for this period.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Opening and Closing Available Balances</h2>
    <table class="data">
        <thead><tr><th>Item</th><th>SKU</th><th>Category</th><th>Subcategory</th><th>Unit</th><th class="right">Opening</th><th class="right">Closing</th><th class="right">Current Available</th></tr></thead>
        <tbody>
        @forelse ($report['balances'] as $balance)
            <tr><td>{{ $balance['item'] }}</td><td>{{ $balance['sku'] }}</td><td>{{ $balance['category'] }}</td><td>{{ $balance['subcategory'] }}</td><td>{{ $balance['unit'] }}</td><td class="right">{{ number_format($balance['opening'], 2) }}</td><td class="right">{{ number_format($balance['closing'], 2) }}</td><td class="right">{{ number_format($balance['current_available'], 2) }}</td></tr>
        @empty
            <tr><td colspan="8">No inventory balances found.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Verified In-Kind Donations Received</h2>
    <table class="data">
        <thead><tr><th>Date</th><th>Donation Ref.</th><th>Donor</th><th>Item</th><th>SKU</th><th>Category</th><th>Subcategory</th><th class="right">Quantity</th><th>Unit</th><th>Status</th><th>Recorded By</th></tr></thead>
        <tbody>
        @forelse ($report['received_donations'] as $row)
            <tr><td>{{ $row['date']?->format('Y-m-d') }}</td><td>{{ $row['reference'] }}</td><td>{{ $row['donor'] }}</td><td>{{ $row['item'] }}</td><td>{{ $row['sku'] }}</td><td>{{ $row['category'] }}</td><td>{{ $row['subcategory'] }}</td><td class="right">{{ number_format($row['quantity'], 2) }}</td><td>{{ $row['unit'] }}</td><td>{{ $row['status'] }}</td><td>{{ $row['recorded_by'] }}</td></tr>
        @empty
            <tr><td colspan="11">No verified in-kind donations were received during this period.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Stock-Out / Released Items</h2>
    <table class="data">
        <thead><tr><th>Date</th><th>Movement Reference</th><th>Item / SKU</th><th>Category / Subcategory</th><th class="right">Quantity</th><th>Unit</th><th>Purpose</th><th>Responsible Staff</th></tr></thead>
        <tbody>
        @forelse ($report['released_items'] as $row)
            <tr><td>{{ $row['date']->format('Y-m-d') }}</td><td>{{ $row['reference'] }}</td><td>{{ $row['item'] }}<br><span class="muted">{{ $row['sku'] }}</span></td><td>{{ $row['category'] }}<br><span class="muted">{{ $row['subcategory'] }}</span></td><td class="right">{{ number_format($row['quantity'], 2) }}</td><td>{{ $row['unit'] }}</td><td>{{ $row['purpose_source'] }}</td><td>{{ $row['recorded_by'] }}</td></tr>
        @empty
            <tr><td colspan="8">No stock-out movements were recorded during this period.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Returned Items</h2>
    <table class="data">
        <thead><tr><th>Return Ref.</th><th>Original Issue Ref.</th><th>Date</th><th>Item / SKU</th><th>Category / Subcategory</th><th class="right">Issued</th><th class="right">Returned</th><th class="right">Outstanding</th><th>Unit</th><th>Condition</th><th>Recorded By</th><th>Remarks</th></tr></thead>
        <tbody>
        @forelse ($report['returned_items'] as $row)
            <tr><td>{{ $row['reference'] }}</td><td>{{ $row['original_reference'] }}</td><td>{{ $row['date']->format('Y-m-d') }}</td><td>{{ $row['item'] }}<br><span class="muted">{{ $row['sku'] }}</span></td><td>{{ $row['category'] }}<br><span class="muted">{{ $row['subcategory'] }}</span></td><td class="right">{{ number_format($row['issued_quantity'], 2) }}</td><td class="right">{{ number_format($row['quantity'], 2) }}</td><td class="right">{{ number_format($row['outstanding_quantity'], 2) }}</td><td>{{ $row['unit'] }}</td><td>{{ $row['condition'] }}</td><td>{{ $row['recorded_by'] }}</td><td>{{ $row['remarks'] }}</td></tr>
        @empty
            <tr><td colspan="12">No returns were recorded during this period.</td></tr>
        @endforelse
        </tbody>
    </table>

    <h2>Detailed Inventory Movements</h2>
    <table class="data">
        <thead><tr><th>Date</th><th>Reference</th><th>Item / SKU</th><th>Category / Subcategory</th><th>Movement</th><th class="right">Quantity</th><th>Unit</th><th class="right">Balance</th><th>Purpose / Source</th><th>Recorded By</th><th>Remarks</th></tr></thead>
        <tbody>
        @forelse ($report['movements'] as $row)
            <tr><td>{{ $row['date']->format('Y-m-d H:i') }}</td><td>{{ $row['reference'] }}</td><td>{{ $row['item'] }}<br><span class="muted">{{ $row['sku'] }}</span></td><td>{{ $row['category'] }}<br><span class="muted">{{ $row['subcategory'] }}</span></td><td>{{ $row['movement_type'] }}</td><td class="right">{{ number_format($row['quantity'], 2) }}</td><td>{{ $row['unit'] }}</td><td class="right">{{ number_format($row['balance'], 2) }}</td><td>{{ $row['purpose_source'] }}</td><td>{{ $row['recorded_by'] }}</td><td>{{ $row['remarks'] }}</td></tr>
        @empty
            <tr><td colspan="11">No inventory movements were recorded during this period.</td></tr>
        @endforelse
        </tbody>
    </table>
</body>
</html>
