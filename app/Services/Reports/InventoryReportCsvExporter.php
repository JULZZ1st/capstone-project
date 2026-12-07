<?php

namespace App\Services\Reports;

use Symfony\Component\HttpFoundation\StreamedResponse;

class InventoryReportCsvExporter
{
    /** @param array<string, mixed> $report */
    public function handle(array $report, string $filename): StreamedResponse
    {
        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, [config('dashboard.barangay_name'), 'Inventory Report']);
            fputcsv($handle, ['Reporting Period', $report['period_label']]);
            fputcsv($handle, ['Generated', $report['generated_at']->format('Y-m-d H:i:s')]);
            fputcsv($handle, []);

            fputcsv($handle, ['Movement Summary', 'Quantity by unit']);
            fputcsv($handle, ['Total Items Received', $report['movement_totals']['in_kind_received']]);
            fputcsv($handle, ['Total Items Released', $report['movement_totals']['stock_out']]);
            fputcsv($handle, ['Total Items Returned', $report['movement_totals']['returned']]);
            fputcsv($handle, ['Current Available Stock', $report['movement_totals']['current_available_stock']]);
            fputcsv($handle, []);

            fputcsv($handle, ['Category Summary Comparison']);
            fputcsv($handle, ['Category', 'Subcategory', 'Item', 'SKU', 'Received', 'Released', 'Returned', 'Unit']);
            foreach ($report['category_summary'] as $category) {
                foreach ($category['subcategories'] as $subcategory) {
                    foreach ($subcategory['items'] as $item) {
                        fputcsv($handle, [$category['label'], $subcategory['label'], $item['item'], $item['sku'], $item['received'], $item['released'], $item['returned'], $item['unit']]);
                    }
                    foreach ($subcategory['totals'] as $unit => $totals) {
                        fputcsv($handle, [$category['label'], 'SUBCATEGORY TOTAL · '.$subcategory['label'], '', '', $totals['received'], $totals['released'], $totals['returned'], $unit]);
                    }
                }
                foreach ($category['totals'] as $unit => $totals) {
                    fputcsv($handle, [$category['label'], 'CATEGORY TOTAL', '', '', $totals['received'], $totals['released'], $totals['returned'], $unit]);
                }
            }
            fputcsv($handle, []);

            fputcsv($handle, ['Opening and Closing Balances']);
            fputcsv($handle, ['Item', 'SKU', 'Category', 'Subcategory', 'Unit', 'Opening Available', 'Closing Available', 'Current Available', 'Total Stock', 'Borrowed']);
            foreach ($report['balances'] as $balance) {
                fputcsv($handle, [$balance['item'], $balance['sku'], $balance['category'], $balance['subcategory'], $balance['unit'], $balance['opening'], $balance['closing'], $balance['current_available'], $balance['total_stock'], $balance['borrowed']]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['Verified In-Kind Donations']);
            fputcsv($handle, ['Date', 'Donation Reference', 'Donor', 'Item', 'SKU', 'Category', 'Subcategory', 'Quantity', 'Unit', 'Verification Status', 'Recorded By']);
            foreach ($report['received_donations'] as $row) {
                fputcsv($handle, [$row['date']?->format('Y-m-d'), $row['reference'], $row['donor'], $row['item'], $row['sku'], $row['category'], $row['subcategory'], $row['quantity'], $row['unit'], $row['status'], $row['recorded_by']]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['Stock-Out / Released Items']);
            fputcsv($handle, ['Date', 'Movement Reference', 'Item', 'SKU', 'Category', 'Subcategory', 'Quantity', 'Unit', 'Purpose', 'Recorded By']);
            foreach ($report['released_items'] as $row) {
                fputcsv($handle, [$row['date']->format('Y-m-d H:i'), $row['reference'], $row['item'], $row['sku'], $row['category'], $row['subcategory'], $row['quantity'], $row['unit'], $row['purpose_source'], $row['recorded_by']]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['Returned Items']);
            fputcsv($handle, ['Return Reference', 'Original Stock-Out Reference', 'Date', 'Item', 'SKU', 'Category', 'Subcategory', 'Quantity Issued', 'Quantity Returned', 'Still Outstanding', 'Unit', 'Condition', 'Recorded By', 'Remarks']);
            foreach ($report['returned_items'] as $row) {
                fputcsv($handle, [$row['reference'], $row['original_reference'], $row['date']->format('Y-m-d'), $row['item'], $row['sku'], $row['category'], $row['subcategory'], $row['issued_quantity'], $row['quantity'], $row['outstanding_quantity'], $row['unit'], $row['condition'], $row['recorded_by'], $row['remarks']]);
            }
            fputcsv($handle, []);

            fputcsv($handle, ['Detailed Inventory Movements']);
            fputcsv($handle, ['Date', 'Reference No.', 'Item Name', 'SKU', 'Category', 'Subcategory', 'Movement Type', 'Quantity', 'Unit', 'Balance', 'Purpose / Source', 'Recorded By', 'Remarks']);
            foreach ($report['movements'] as $row) {
                fputcsv($handle, [$row['date']->format('Y-m-d H:i'), $row['reference'], $row['item'], $row['sku'], $row['category'], $row['subcategory'], $row['movement_type'], $row['quantity'], $row['unit'], $row['balance'], $row['purpose_source'], $row['recorded_by'], $row['remarks']]);
            }

            fclose($handle);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
