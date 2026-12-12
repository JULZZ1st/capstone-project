<?php

namespace App\Http\Controllers;

use App\Http\Requests\Reports\ReportIndexRequest;
use App\Models\BankReconciliation;
use App\Services\Reports\Annex11PdfExporter;
use App\Services\Reports\Annex11ReportBuilder;
use App\Services\Reports\Annex11ExportPolicy;
use App\Services\Reports\AuditTrailReportBuilder;
use App\Services\Reports\DonorGivingSummaryPdfExporter;
use App\Services\Reports\DonorGivingSummaryReportBuilder;
use App\Services\Reports\FinancialLedgerCsvExporter;
use App\Services\Reports\FinancialLedgerPdfExporter;
use App\Services\Reports\FinancialLedgerReportBuilder;
use App\Services\Reports\InKindAuditCsvExporter;
use App\Services\Reports\InKindAuditPdfExporter;
use App\Services\Reports\InKindAuditReportBuilder;
use App\Services\Reports\InventoryReportBuilder;
use App\Services\Reports\InventoryReportPdfExporter;
use App\Services\Reports\ReconciliationReportBuilder;
use App\Services\Reports\ReportCsvExporter;
use App\Services\Reports\OperationalReportBuilder;
use App\Services\Cashbook\CashbookService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;
use App\Support\Authorization\ReportAccess;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ReportController extends Controller
{
    public function index(
        ReportIndexRequest $request,
        FinancialLedgerReportBuilder $builder,
        InventoryReportBuilder $inventoryBuilder,
        DonorGivingSummaryReportBuilder $donorSummaryBuilder,
        AuditTrailReportBuilder $auditBuilder,
        InKindAuditReportBuilder $inKindAuditBuilder,
        ReconciliationReportBuilder $reconciliationBuilder,
        Annex11ReportBuilder $annex11Builder,
        OperationalReportBuilder $operationalBuilder,
        CashbookService $cashbookBuilder,
        ReportAccess $access,
        Annex11ExportPolicy $annex11Policy
    ): View {
        $reportType = $request->reportType();
        $isCashbookReport = $request->query('tab') === 'cashbook' || $reportType === 'cashbook';
        if ($isCashbookReport) {
            $reportType = 'cashbook';
        }
        $tab = $request->tab();
        $access->authorize($request->user(), $tab);

        return view('reports.index', [
            'tab' => $tab,
            'reportType' => $reportType,
            'year' => $request->year(),
            'month' => $request->month(),
            'periodType' => $request->periodType(),
            'date' => $request->reportDate(),
            'quarter' => $request->quarter(),
            'periodLabel' => $request->periodLabel(),
            'from' => $request->from(),
            'to' => $request->to(),
            'search' => $request->search(),
            'sort' => $request->sort(),
            'status' => $request->status(),
            'transactionType' => $request->transactionType(),
            'bankAccount' => $request->bankAccount(),
            'report' => ($tab === 'financial' || ($tab === 'financial-ledgers' && $reportType !== 'cashbook')) ? $builder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort()) : null,
            'cashbookReport' => $isCashbookReport ? $cashbookBuilder->buildReport($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->bankAccount()) : null,
            'inventoryReport' => $tab === 'inventory' ? $inventoryBuilder->build([
                'year' => $request->year(), 'month' => $request->month(),
                'period_type' => $request->periodType(), 'date' => $request->reportDate(),
                'search' => $request->search(), 'sort' => $request->sort(),
            ]) : null,
            'auditReport' => $tab === 'audit' ? $auditBuilder->build($request->from(), $request->to(), $request->search(), $request->sort()) : null,
            'donorSummary' => $tab === 'philanthropy-roster'
                ? $donorSummaryBuilder->build([
                    'year' => $request->year(),
                    'month' => $request->month(),
                    'period_type' => $request->periodType(),
                    'date' => $request->reportDate(),
                    'search' => $request->search(),
                    'sort' => $request->sort(),
                ])
                : null,
            'inKindAudit' => $tab === 'in-kind-audits'
                ? $inKindAuditBuilder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort())
                : null,
            'reconciliationPeriods' => $reconciliationPeriods = BankReconciliation::query()->orderByDesc('period_end')->get(),
            'reconciliationReport' => $tab === 'reconciliation' && $reconciliationPeriods->isNotEmpty()
                ? $annex11Builder->build($request->periodId() ?? (int) $reconciliationPeriods->first()->id)
                : null,
            'operationalReport' => in_array($reportType, ['bank-transactions', 'cheque-pdc', 'fund-requests', 'donations'], true)
                ? $operationalBuilder->build($reportType, $request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->status(), $request->transactionType(), $request->instrument(), $request->direction(), $request->search())
                : null,
            'allowedTabs' => $access->allowedTabs($request->user()),
            'annex11ExportState' => $tab === 'reconciliation' && isset($reconciliationPeriods)
                ? $annex11Policy->state($reconciliationPeriods->firstWhere('id', $request->periodId() ?? $reconciliationPeriods->first()?->id))
                : null,
        ]);
    }

    private function authorizeReport(ReportIndexRequest $request, string $tab): void
    {
        app(ReportAccess::class)->authorize($request->user(), $tab);
    }

    public function cashbookSummaryCsv(ReportIndexRequest $request, CashbookService $cashbook, ReportCsvExporter $exporter): StreamedResponse
    {
        $this->authorizeReport($request, 'financial-ledgers');
        abort_if($request->periodType() === 'monthly', 404);
        $report = $cashbook->buildReport($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->bankAccount());
        $rows = $request->periodType() === 'yearly'
            ? $report['months']->map(fn (array $month) => [$month['month_label'], number_format($month['beginning_balance'], 2, '.', ''), number_format($month['total_cash_in'], 2, '.', ''), number_format($month['total_cash_out'], 2, '.', ''), number_format($month['ending_balance'], 2, '.', '')])
            : $report['rows']->map(fn (array $row) => [$row['date']->format('Y-m-d'), $row['particulars'], $row['reference'], number_format($row['external_inflow'], 2, '.', ''), number_format($row['external_outflow'], 2, '.', ''), number_format($row['combined_balance'], 2, '.', '')]);
        $headers = $request->periodType() === 'yearly' ? ['Month', 'Beginning Balance', 'Cash In', 'Cash Out', 'Ending Balance'] : ['Date', 'Particulars', 'Reference', 'Cash In', 'Cash Out', 'Ending Balance'];
        return $exporter->handle($rows, $headers, 'cashbook-'.$request->periodType().'-summary-'.$request->periodSuffix().'.csv');
    }

    public function cashbookSummaryPdf(ReportIndexRequest $request, CashbookService $cashbook): Response
    {
        $this->authorizeReport($request, 'financial-ledgers');
        abort_if($request->periodType() === 'monthly', 404);
        $report = $cashbook->buildReport($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->bankAccount());
        return Pdf::loadView('reports.pdf.cashbook-summary', ['report' => $report])->setPaper('a4', 'landscape')->download('cashbook-'.$request->periodType().'-summary-'.$request->periodSuffix().'.pdf');
    }

    public function financialLedgersCsv(
        ReportIndexRequest $request,
        FinancialLedgerReportBuilder $builder,
        FinancialLedgerCsvExporter $exporter
    ): StreamedResponse {
        $this->authorizeReport($request, 'financial-ledgers');
        $report = $builder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort());
        $filename = 'financial-ledger-report-'.$request->periodSuffix().'.csv';

        return $exporter->handle($report['ledger'], $filename);
    }

    public function financialLedgersPdf(
        ReportIndexRequest $request,
        FinancialLedgerReportBuilder $builder,
        FinancialLedgerPdfExporter $exporter
    ): Response {
        $this->authorizeReport($request, 'financial-ledgers');
        $report = $builder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort());
        $filename = 'financial-ledger-report-'.$request->periodSuffix().'.pdf';

        return $exporter->handle($report, $filename);
    }

    public function philanthropyRosterPdf(
        ReportIndexRequest $request,
        DonorGivingSummaryReportBuilder $builder,
        DonorGivingSummaryPdfExporter $exporter
    ): Response {
        $this->authorizeReport($request, 'philanthropy-roster');
        $donorSummary = $builder->build([
            'year' => $request->year(),
            'month' => $request->month(),
            'period_type' => $request->periodType(),
            'date' => $request->reportDate(),
            'search' => $request->search(),
            'sort' => $request->sort(),
        ]);
        $filename = 'donor-giving-summary-'.$request->periodSuffix().'.pdf';

        return $exporter->handle($donorSummary, $filename);
    }

    public function philanthropyRosterCsv(
        ReportIndexRequest $request,
        DonorGivingSummaryReportBuilder $builder,
        ReportCsvExporter $exporter
    ): StreamedResponse {
        $this->authorizeReport($request, 'philanthropy-roster');
        $report = $builder->build([
            'year' => $request->year(),
            'month' => $request->month(),
            'period_type' => $request->periodType(),
            'date' => $request->reportDate(),
            'search' => $request->search(),
            'sort' => $request->sort(),
        ]);
        $rows = $report['rows']->map(fn (array $row) => [
            $row['donor_name'], $row['email'], $row['phone'], $row['total_donation_count'],
            number_format($row['total_cash_donations'], 2, '.', ''),
            number_format($row['total_in_kind_donations'], 2, '.', ''),
            number_format($row['combined_donation_value'], 2, '.', ''),
            $row['first_donation_date'], $row['last_donation_date'],
        ]);

        return $exporter->handle($rows, [
            'Donor', 'Email', 'Phone', 'Contributions', 'Cash (PHP)', 'In-Kind Estimated (PHP)',
            'Combined Valuation (not cash)', 'First Gift', 'Last Gift',
        ], 'donor-giving-summary-'.$request->periodSuffix().'.csv');
    }

    public function financialCsv(
        ReportIndexRequest $request,
        FinancialLedgerReportBuilder $builder,
        ReportCsvExporter $exporter
    ): StreamedResponse {
        $this->authorizeReport($request, 'financial');
        $report = $builder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort());

        $rows = collect($report['ledger'])->map(fn (array $row) => [
            $row['entry_type'], $row['donor_name'], $row['purpose'],
            $row['payment_method_label'], number_format($row['amount'], 2, '.', ''),
            $row['received_at']->format('Y-m-d'), $row['status_label'],
        ]);

        return $exporter->handle($rows, ['Entry Type', 'Donor / Requester', 'Purpose', 'Payment Method', 'Amount (PHP)', 'Date', 'Status'], 'financial-report-'.$request->periodSuffix().'.csv');
    }

    public function financialPdf(
        ReportIndexRequest $request,
        FinancialLedgerReportBuilder $builder,
        FinancialLedgerPdfExporter $exporter
    ): Response {
        $this->authorizeReport($request, 'financial');
        $report = $builder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort());

        $filename = 'financial-report-'.$request->periodSuffix().'.pdf';

        return $exporter->handle($report, $filename);
    }

    public function inventoryCsv(
        ReportIndexRequest $request,
        InventoryReportBuilder $builder,
        ReportCsvExporter $exporter
    ): StreamedResponse {
        $this->authorizeReport($request, 'inventory');
        $report = $builder->build([
            'year' => $request->year(), 'month' => $request->month(),
            'period_type' => $request->periodType(), 'date' => $request->reportDate(),
            'search' => $request->search(), 'sort' => $request->sort(),
        ]);
        $rows = $report['items']->map(fn ($item) => [
            $item->sku, $item->name, $item->category, $item->base_unit ?? $item->unit, $item->current_quantity,
            $item->minimum_reserve_quantity, $item->stockStatus(), $item->expires_at?->toDateString(),
        ]);

        return $exporter->handle($rows, ['SKU', 'Item', 'Category', 'Base Unit', 'Current Stock', 'Minimum Reserve', 'Status', 'Expires'], 'inventory-report-'.$request->periodSuffix().'.csv');
    }

    public function inventoryPdf(
        ReportIndexRequest $request,
        InventoryReportBuilder $builder,
        InventoryReportPdfExporter $exporter
    ): Response {
        $this->authorizeReport($request, 'inventory');
        $report = $builder->build([
            'year' => $request->year(), 'month' => $request->month(),
            'period_type' => $request->periodType(), 'date' => $request->reportDate(),
            'search' => $request->search(), 'sort' => $request->sort(),
        ]);

        return $exporter->handle($report, 'inventory-report-'.$request->periodSuffix().'.pdf');
    }

    public function auditCsv(
        ReportIndexRequest $request,
        AuditTrailReportBuilder $builder,
        ReportCsvExporter $exporter
    ): StreamedResponse {
        $this->authorizeReport($request, 'audit');
        $report = $builder->build($request->from(), $request->to(), $request->search(), $request->sort());
        $rows = collect($report['events'])->map(fn (array $event) => [
            $event['user'], $event['action'], $event['module'], $event['occurred_at']?->format('Y-m-d H:i:s'), $event['summary'],
        ]);

        return $exporter->handle($rows, ['User', 'Action', 'Module', 'Date/Time', 'Details'], 'audit-trail-report.csv');
    }

    public function auditPdf(
        ReportIndexRequest $request,
        AuditTrailReportBuilder $builder
    ): Response {
        $this->authorizeReport($request, 'audit');
        $report = $builder->build($request->from(), $request->to(), $request->search(), $request->sort());

        $filename = 'audit-trail-report.pdf';

        return Pdf::loadView('reports.pdf.audit-trail', compact('report'))->setPaper('a4', 'landscape')->download($filename);
    }

    public function inKindAuditCsv(
        ReportIndexRequest $request,
        InKindAuditReportBuilder $builder,
        InKindAuditCsvExporter $exporter
    ): StreamedResponse {
        $this->authorizeReport($request, 'in-kind-audits');
        $report = $builder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort());
        return $exporter->handle($report['movements'], 'in-kind-inventory-audit-'.$request->periodSuffix().'.csv');
    }

    public function inKindAuditPdf(
        ReportIndexRequest $request,
        InKindAuditReportBuilder $builder,
        InKindAuditPdfExporter $exporter
    ): Response {
        $this->authorizeReport($request, 'in-kind-audits');
        $report = $builder->build($request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->search(), $request->sort());
        return $exporter->handle($report, 'in-kind-inventory-audit-'.$request->periodSuffix().'.pdf');
    }

    public function reconciliationCsv(ReportIndexRequest $request, ReconciliationReportBuilder $builder, ReportCsvExporter $exporter): StreamedResponse
    {
        $this->authorizeReport($request, 'reconciliation');
        $periodId = $request->periodId();
        abort_unless($periodId, 422, 'A reconciliation period is required.');
        $report = $builder->build($periodId);
        $rows = $report['entries']->map(fn ($entry) => [$entry->transaction_date->format('Y-m-d'), $entry->description, $entry->transaction_type, $entry->amount, $entry->status]);
        return $exporter->handle($rows, ['Date', 'Description', 'Type', 'Amount', 'Status'], 'bank-reconciliation-'.$report['period']->id.'.csv');
    }

    public function reconciliationPdf(ReportIndexRequest $request, ReconciliationReportBuilder $builder): Response
    {
        $this->authorizeReport($request, 'reconciliation');
        $periodId = $request->periodId();
        abort_unless($periodId, 422, 'A reconciliation period is required.');
        $report = $builder->build($periodId);
        return Pdf::loadView('reports.pdf.reconciliation', compact('report'))->setPaper('a4', 'landscape')->download('bank-reconciliation-'.$report['period']->id.'.pdf');
    }

    public function reconciliationAnnex11Pdf(ReportIndexRequest $request, Annex11ReportBuilder $builder, Annex11PdfExporter $exporter, Annex11ExportPolicy $policy): Response|RedirectResponse
    {
        $this->authorizeReport($request, 'reconciliation');
        $periodId = $request->periodId();
        abort_unless($periodId, 422, 'A reconciliation period is required.');
        $report = $builder->build($periodId);
        try {
            $policy->assertCanExport($report['period']);
        } catch (HttpException $exception) {
            return redirect()
                ->route('reports.index', ['tab' => 'reconciliation', 'period_id' => $periodId])
                ->with('error', $exception->getMessage());
        }
        return $exporter->handle($report, 'annex-11-bank-reconciliation-'.$report['period']->id.'.pdf');
    }

    public function reconciliationAnnex11Csv(ReportIndexRequest $request, Annex11ReportBuilder $builder, ReportCsvExporter $exporter, Annex11ExportPolicy $policy): StreamedResponse|RedirectResponse
    {
        $this->authorizeReport($request, 'reconciliation');
        $periodId = $request->periodId();
        abort_unless($periodId, 422, 'A reconciliation period is required.');
        $report = $builder->build($periodId);
        $period = $report['period'];
        try {
            $policy->assertCanExport($period);
        } catch (HttpException $exception) {
            return redirect()
                ->route('reports.index', ['tab' => 'reconciliation', 'period_id' => $periodId])
                ->with('error', $exception->getMessage());
        }
        $rows = collect([
            ['Certification', 'Reporting / certification date', $report['report_date'], null, null],
            ['Certification', 'Prepared by', $report['prepared_by'], null, null],
            ['Certification', 'Approved by', $period->approver?->name, null, null],
            ['Certification', 'Approved at', optional($period->approved_at)->toDateTimeString(), null, null],
            ['Bank Balance', 'Unadjusted Bank Balance', null, $report['bank_unadjusted'], null],
            ['Book Balance', 'Unadjusted Book Balance', $report['book_unadjusted'], null, null],
            ['Adjusted Balance', 'Adjusted Book Balance', $report['book_adjusted'], null, null],
            ['Adjusted Balance', 'Adjusted Bank Balance', null, $report['bank_adjusted'], null],
        ])->concat(collect($report['lines'])->map(fn ($line) => [
            'Reconciling Item',
            $line['label'],
            ($line['header'] ?? false) ? null : $line['book'],
            ($line['header'] ?? false) ? null : $line['bank'],
            ($line['header'] ?? false) ? null : $line['comment'],
        ]))
            ->push(['Variance', 'Adjusted Bank minus Adjusted Book', null, $report['bank_adjusted'] === null || $report['book_adjusted'] === null ? null : $report['bank_adjusted'] - $report['book_adjusted'], null]);

        return $exporter->handle($rows, ['Section', 'Particular', 'Book', 'Bank', 'Comment'], 'annex-11-bank-reconciliation-'.$period->id.'.csv');
    }

    public function operationalCsv(string $type, ReportIndexRequest $request, OperationalReportBuilder $builder, ReportCsvExporter $exporter): StreamedResponse
    {
        abort_unless(in_array($type, ['bank-transactions', 'cheque-pdc', 'fund-requests', 'donations'], true), 404);
        $this->authorizeReport($request, match ($type) {
            'bank-transactions', 'cheque-pdc' => 'reconciliation',
            'fund-requests', 'donations' => 'financial-ledgers',
            default => 'financial-ledgers',
        });
        $report = $builder->build($type, $request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->status(), $request->transactionType(), $request->instrument(), $request->direction(), $request->search());
        if ($type === 'bank-transactions') {
            $rows = $report['rows']->map(fn (array $row) => [$row['date']?->format('Y-m-d'), $row['description'], $row['linked_record'], ucfirst($row['type']), number_format($row['amount'], 2, '.', ''), $row['status'], $row['reconciliation_status']]);
        } elseif ($type === 'cheque-pdc') {
            $rows = $report['rows']->map(fn (array $row) => [$row['cheque_date']?->format('Y-m-d'), $row['maturity_date']?->format('Y-m-d'), $row['clearing_date']?->format('Y-m-d'), $row['reference'], $row['linked_record'], $row['instrument_label'], $row['type'], number_format($row['amount'], 2, '.', ''), $row['status']]);
        } else {
            $rows = $report['rows']->map(fn (array $row) => [$row['date']?->format('Y-m-d'), $row['reference'], $row['description'], $row['type'], number_format($row['amount'], 2, '.', ''), $row['status']]);
        }
        $rows = $rows instanceof \Illuminate\Support\Collection ? $rows : collect($rows);
        $headers = match ($type) {
            'bank-transactions' => ['Date', 'Description', 'Linked Record', 'Type', 'Amount (PHP)', 'Operational Status', 'Reconciliation Status'],
            'cheque-pdc' => ['Cheque Date', 'Maturity Date', 'Clearing Date', 'Reference', 'Linked Record', 'Instrument', 'Direction', 'Amount (PHP)', 'Status'],
            default => ['Date', 'Reference', 'Description', 'Type', 'Amount (PHP)', 'Status'],
        };
        return $exporter->handle($rows, $headers, $type.'-'.$request->periodSuffix().'.csv');
    }

    public function operationalPdf(string $type, ReportIndexRequest $request, OperationalReportBuilder $builder): Response
    {
        abort_unless(in_array($type, ['bank-transactions', 'cheque-pdc', 'fund-requests', 'donations'], true), 404);
        $this->authorizeReport($request, match ($type) {
            'bank-transactions', 'cheque-pdc' => 'reconciliation',
            default => 'financial-ledgers',
        });
        $report = $builder->build($type, $request->year(), $request->month(), $request->periodType(), $request->reportDate(), $request->status(), $request->transactionType(), $request->instrument(), $request->direction(), $request->search());
        $view = $type === 'cheque-pdc' ? 'reports.pdf.cheque-pdc' : 'reports.pdf.operational';
        return Pdf::loadView($view, ['report' => $report, 'title' => str_replace('-', ' ', ucfirst($type)), 'type' => $type])->setPaper('a4', 'landscape')->download($type.'-'.$request->periodSuffix().'.pdf');
    }

}
