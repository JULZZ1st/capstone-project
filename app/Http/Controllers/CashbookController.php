<?php

namespace App\Http\Controllers;

use App\Http\Requests\Cashbook\ReviewCashbookRequest;
use App\Http\Requests\Cashbook\StoreCashbookAdjustingEntryRequest;
use App\Http\Requests\Cashbook\StoreCashbookBankDepositRequest;
use App\Http\Requests\Cashbook\SubmitCashbookRequest;
use App\Http\Requests\Cashbook\UpdateCashbookBankDepositDocumentNameRequest;
use App\Models\BankLedgerEntry;
use App\Models\CashbookAdjustingEntry;
use App\Models\CashbookBankDeposit;
use App\Models\CashbookCertification;
use App\Models\Contribution;
use App\Models\SecurityActivityEvent;
use App\Models\Workspace;
use App\Services\Cashbook\CashbookService;
use App\Support\ActionIndicators\ActionIndicatorService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Carbon\Carbon;

class CashbookController extends Controller
{
    public function index(CashbookService $cashbook, ActionIndicatorService $indicators): View
    {
        $year = (int) request('year', now()->year);
        $month = (int) request('month', now()->month);
        abort_unless($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100, 422);
        return view('cashbook.index', [
            ...$cashbook->build($year, $month),
            'cashbookMonthStatuses' => $indicators->cashbookMonthStatuses(request()->user(), $year),
        ]);
    }

    public function createBankDeposit(): View
    {
        [$year, $month] = $this->selectedPeriod();
        $timezone = config('cashbook.timezone', 'Asia/Manila');
        $periodStart = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $today = Carbon::today($timezone);
        $depositDateMax = $periodEnd->lessThan($today) ? $periodEnd : $today;
        $depositDateDefault = $today->betweenIncluded($periodStart, $periodEnd)
            ? $today
            : ($today->lt($periodStart) ? $periodStart : $periodEnd);
        $cashbookService = app(CashbookService::class);
        $availableLocalCash = $cashbookService->availableLocalCash($depositDateMax);
        $cashDonationSources = $cashbookService->availableCashDonationSources($depositDateMax);

        return view('cashbook.bank-deposit', compact('year', 'month', 'periodStart', 'periodEnd', 'depositDateMax', 'depositDateDefault', 'availableLocalCash', 'cashDonationSources'));
    }

    public function createAdjustingEntry(): View
    {
        [$year, $month] = $this->selectedPeriod();
        $timezone = config('cashbook.timezone', 'Asia/Manila');
        $periodStart = Carbon::create($year, $month, 1, 0, 0, 0, $timezone)->startOfMonth();
        $periodEnd = $periodStart->copy()->endOfMonth();
        $today = Carbon::today($timezone);
        $transactionDateMax = $periodEnd->lessThan($today) ? $periodEnd : $today;
        $transactionDateDefault = $today->betweenIncluded($periodStart, $periodEnd)
            ? $today
            : ($today->lt($periodStart) ? $periodStart : $periodEnd);

        return view('cashbook.bank-adjustment', compact('year', 'month', 'periodStart', 'periodEnd', 'transactionDateMax', 'transactionDateDefault'));
    }

    public function storeBankDeposit(StoreCashbookBankDepositRequest $request, CashbookService $cashbook): RedirectResponse
    {
        $data = $request->validated();

        $deposit = DB::transaction(function () use ($request, $data, $cashbook): CashbookBankDeposit {
            Workspace::query()->lockForUpdate()->findOrFail(app(\App\Support\Workspaces\WorkspaceContext::class)->requireId());

            if ((float) $data['amount'] > $cashbook->availableLocalCash($data['deposit_date'])) {
                throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'The deposit cannot exceed available undeposited Local Treasury cash.']);
            }

            $source = Contribution::query()->lockForUpdate()->whereKey($data['source_contribution_id'])->where('type', 'cash')->where('status', 'verified')->where('payment_method', 'cash')->whereNull('voided_at')->whereDate('received_at', '<=', $data['deposit_date'])->first();
            if (! $source) {
                throw \Illuminate\Validation\ValidationException::withMessages(['source_contribution_id' => 'Select a verified cash donation received on or before the deposit date.']);
            }
            $allocated = (float) CashbookBankDeposit::query()->where('source_contribution_id', $source->id)->whereDate('deposit_date', '<=', $data['deposit_date'])->sum('amount');
            if ((float) $data['amount'] > max(0, (float) $source->amount - $allocated)) {
                throw \Illuminate\Validation\ValidationException::withMessages(['amount' => 'The deposit exceeds the selected donation’s remaining undeposited amount.']);
            }
            $document = $request->file('supporting_document');
            $path = $document?->store('cashbook/deposits', 'public');
            $deposit = CashbookBankDeposit::query()->create([
                ...$data,
                'created_by' => $request->user()->id,
                'supporting_document_path' => $path,
                'supporting_document_original_name' => $document?->getClientOriginalName(),
                'supporting_document_mime_type' => $document?->getMimeType(),
                'supporting_document_size' => $document?->getSize(),
            ]);
            $ledger = BankLedgerEntry::query()->create([
                'bank_account' => $deposit->bank_account,
                'statement_id' => 'CASHBOOK-DEPOSIT-'.$deposit->id,
                'description' => 'Cashbook deposit '.$deposit->reference_number,
                'reference_number' => $deposit->reference_number,
                'amount' => $deposit->amount,
                'transaction_date' => $deposit->deposit_date,
                'transaction_type' => 'deposit',
                'payment_method' => 'cash_deposit',
                'status' => 'unmatched',
                'cashbook_bank_deposit_id' => $deposit->id,
                'notes' => $deposit->remarks,
            ]);
            SecurityActivityEvent::query()->create([
                'actor_id' => $request->user()->id, 'action' => 'cashbook_bank_deposit_created',
                'summary' => $request->user()->name.' recorded bank deposit '.$deposit->reference_number,
                'metadata' => ['cashbook_bank_deposit_id' => $deposit->id, 'bank_ledger_entry_id' => $ledger->id, 'source_contribution_id' => $source->id, 'amount' => $deposit->amount],
                'occurred_at' => now(),
            ]);
            return $deposit;
        });

        return $this->cashbookRedirect($request, $deposit->deposit_date)->with('success', 'Bank deposit recorded.');
    }

    public function storeAdjustingEntry(StoreCashbookAdjustingEntryRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $data['bank_account'] ??= config('bank_reconciliation.bank_accounts.0');
        $data['adjustment_type'] ??= match ($data['direction']) {
            'inflow' => 'bank_interest', 'outflow' => 'bank_charge', default => 'manual',
        };
        if (! in_array($data['adjustment_type'], ['bank_interest', 'bank_charge', 'bank_tax', 'manual'], true)) {
            return back()->withErrors(['adjustment_type' => 'Select a supported bank adjustment type.'])->withInput();
        }
        $data['direction'] = $data['adjustment_type'] === 'bank_interest' ? 'inflow' : ($data['adjustment_type'] === 'manual' ? $data['direction'] : 'outflow');
        $entry = DB::transaction(function () use ($request, $data): CashbookAdjustingEntry {
            Workspace::query()->lockForUpdate()->findOrFail(app(\App\Support\Workspaces\WorkspaceContext::class)->requireId());
            $entry = CashbookAdjustingEntry::query()->create([...$data, 'created_by' => $request->user()->id, 'evidence_path' => $request->file('supporting_evidence')?->store('cashbook/adjustments', 'public')]);
            SecurityActivityEvent::query()->create([
                'actor_id' => $request->user()->id, 'action' => 'cashbook_adjusting_entry_created',
                'summary' => $request->user()->name.' recorded cashbook adjustment '.$entry->reference_number,
                'metadata' => ['cashbook_adjusting_entry_id' => $entry->id, 'amount' => $entry->amount, 'adjustment_type' => $entry->adjustment_type],
                'occurred_at' => now(),
            ]);
            return $entry;
        });
        return $this->cashbookRedirect($request, $entry->transaction_date)->with('success', 'Bank adjustment recorded.');
    }

    public function submit(SubmitCashbookRequest $request): RedirectResponse
    {
        $year = (int) $request->input('year'); $month = (int) $request->input('month');
        $certification = CashbookCertification::query()->firstOrNew(['year' => $year, 'month' => $month]);
        abort_if($certification->exists && $certification->isLocked(), 422, 'A verified Cashbook cannot be changed.');
        $today = Carbon::today(config('cashbook.timezone', 'Asia/Manila'));
        $certification->forceFill(['status' => 'pending_verification', 'prepared_by' => $request->user()->id, 'submitted_at' => now(), 'remarks' => $request->input('remarks'), 'treasurer_name' => config('cashbook.treasurer_name'), 'certification_date' => $request->input('certification_date') ?: $today->toDateString(), 'returned_by' => null, 'returned_at' => null])->save();
        $this->audit($request, 'cashbook_submitted', "submitted Cashbook {$year}-{$month}", ['cashbook_certification_id' => $certification->id]);
        return back()->with('success', 'Cashbook submitted for Admin verification.');
    }

    public function verify(ReviewCashbookRequest $request, CashbookCertification $certification): RedirectResponse
    {
        abort_unless($certification->status === 'pending_verification', 422, 'Only pending Cashbooks can be verified.');
        $certification->forceFill(['status' => 'verified', 'verified_by' => $request->user()->id, 'verified_at' => now(), 'remarks' => $request->input('remarks') ?: $certification->remarks])->save();
        $this->audit($request, 'cashbook_verified', "verified Cashbook {$certification->year}-{$certification->month}", ['cashbook_certification_id' => $certification->id]);
        return back()->with('success', 'Cashbook verified and locked.');
    }

    public function returnForCorrection(ReviewCashbookRequest $request, CashbookCertification $certification): RedirectResponse
    {
        abort_unless($certification->status === 'pending_verification', 422, 'Only pending Cashbooks can be returned.');
        $certification->forceFill(['status' => 'returned_for_correction', 'returned_by' => $request->user()->id, 'returned_at' => now(), 'remarks' => $request->input('remarks')])->save();
        $this->audit($request, 'cashbook_returned_for_correction', "returned Cashbook {$certification->year}-{$certification->month} for correction", ['cashbook_certification_id' => $certification->id]);
        return back()->with('success', 'Cashbook returned for correction.');
    }

    public function exportCsv(CashbookService $cashbook): StreamedResponse
    {
        $bankAccount = request('bank_account');
        abort_unless(blank($bankAccount) || in_array($bankAccount, config('bank_reconciliation.bank_accounts', []), true), 422);
        $report = $cashbook->build((int) request('year', now()->year), (int) request('month', now()->month), $bankAccount ?: null);
        return response()->streamDownload(function () use ($report): void {
            $handle = fopen('php://output', 'wb');
            fputcsv($handle, [$report['barangay_name'], 'COA Annex 8 - Cashbook', $report['period_label'], 'Barangay Treasurer: '.$report['treasurer_name']]);
            fputcsv($handle, ['Date', 'Particulars', 'Reference No.', 'Local Treasury Collections', 'Local Treasury Deposits', 'Local Treasury Balance', 'Bank Deposits', 'Checks Issued / Bank Deductions', 'Bank Balance', 'Cash Advance Receipt / Disbursements', 'Cash Advance Balance', 'Petty Cash Receipt / Replenishment (Payments)', 'Petty Cash Balance']);
            fputcsv($handle, ['Beginning balance', '', '', '', '', number_format($report['beginning_local_balance'], 2, '.', ''), '', '', number_format($report['beginning_bank_balance'], 2, '.', ''), 'N/A', 'N/A', 'N/A', 'N/A']);
            foreach ($report['rows'] as $row) {
                fputcsv($handle, [$row['date']->format('Y-m-d'), $row['particulars'], $row['reference'], $this->csv($row['local_collection']), $this->csv($row['local_deposit']), $this->csv($row['local_balance']), $this->csv($row['bank_deposit']), $this->csv($row['bank_outflow']), $this->csv($row['bank_balance']), 'N/A', 'N/A', 'N/A', 'N/A']);
            }
            fputcsv($handle, ['Ending balance', '', '', $this->csv($report['local_collections']), $this->csv($report['local_deposits']), $this->csv($report['ending_local_balance']), $this->csv($report['bank_deposits']), $this->csv($report['bank_outflows']), $this->csv($report['ending_bank_balance']), 'N/A', 'N/A', 'N/A', 'N/A']);
            fputcsv($handle, ['Certification', 'I hereby certify that the foregoing is a correct and complete record of all my collections, deposits/remittances and balances of my accounts in the Cash - In Local Treasury, Cash in Bank, Cash Advances, and Petty Cash as of '.$report['period_end']->format('F j, Y').'.']);
            fclose($handle);
        }, 'cashbook-annex-8-'.$report['year'].'-'.$report['month'].'.csv', ['Content-Type' => 'text/csv']);
    }

    public function exportPdf(CashbookService $cashbook)
    {
        $bankAccount = request('bank_account');
        abort_unless(blank($bankAccount) || in_array($bankAccount, config('bank_reconciliation.bank_accounts', []), true), 422);
        $report = $cashbook->build((int) request('year', now()->year), (int) request('month', now()->month), $bankAccount ?: null);
        return Pdf::loadView('reports.pdf.cashbook-annex-8', ['report' => $report])->setPaper('a4', 'landscape')->download('cashbook-annex-8-'.$report['year'].'-'.$report['month'].'.pdf');
    }

    public function bankDepositDocument(CashbookBankDeposit $deposit)
    {
        abort_unless((int) $deposit->workspace_id === (int) app(\App\Support\Workspaces\WorkspaceContext::class)->requireId(), 404);
        abort_unless(filled($deposit->supporting_document_path), 404);

        $storage = Storage::disk('public');
        abort_unless($storage->exists($deposit->supporting_document_path), 404);

        $filename = str_replace(['\\', '"'], '', basename($deposit->supporting_document_original_name ?: 'deposit-supporting-document'));
        $download = request()->boolean('download');

        return $storage->response(
            $deposit->supporting_document_path,
            $filename,
            ['Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"'],
        );
    }

    public function editBankDepositDocumentName(CashbookBankDeposit $deposit): View
    {
        abort_unless((int) $deposit->workspace_id === (int) app(\App\Support\Workspaces\WorkspaceContext::class)->requireId(), 404);
        abort_unless(filled($deposit->supporting_document_path), 404);
        abort_unless(Storage::disk('public')->exists($deposit->supporting_document_path), 404);

        return view('cashbook.bank-deposit-document-name', [
            'deposit' => $deposit,
            'documentUrl' => route('bank-reconciliation.deposits.document', $deposit),
        ]);
    }

    public function updateBankDepositDocumentName(UpdateCashbookBankDepositDocumentNameRequest $request, CashbookBankDeposit $deposit): RedirectResponse
    {
        abort_unless((int) $deposit->workspace_id === (int) app(\App\Support\Workspaces\WorkspaceContext::class)->requireId(), 404);
        abort_unless(filled($deposit->supporting_document_path), 404);

        $storage = Storage::disk('public');
        abort_unless($storage->exists($deposit->supporting_document_path), 404);

        $oldName = $deposit->supporting_document_original_name;
        $newName = $request->validated('original_name');
        $deposit->forceFill(['supporting_document_original_name' => $newName])->save();
        $this->audit($request, 'cashbook_bank_deposit_document_name_updated', 'updated the display filename for bank deposit '.$deposit->reference_number, [
            'cashbook_bank_deposit_id' => $deposit->id,
            'old_original_name' => $oldName,
            'new_original_name' => $newName,
        ]);

        return back()->with('success', 'Supporting document display filename updated.');
    }

    private function csv(float $value): string { return number_format($value, 2, '.', ''); }

    private function selectedPeriod(): array
    {
        $year = (int) request('year', now()->year);
        $month = (int) request('month', now()->month);
        abort_unless($month >= 1 && $month <= 12 && $year >= 2000 && $year <= 2100, 422);
        return [$year, $month];
    }

    private function cashbookRedirect(Request $request, Carbon $fallback): RedirectResponse
    {
        $year = (int) $request->input('year', $fallback->year);
        $month = (int) $request->input('month', $fallback->month);
        if ($year < 2000 || $year > 2100 || $month < 1 || $month > 12) {
            $year = $fallback->year;
            $month = $fallback->month;
        }
        return redirect()->route('cashbook.index', ['year' => $year, 'month' => $month]);
    }

    private function audit(Request $request, string $action, string $summary, array $metadata): void { SecurityActivityEvent::query()->create(['actor_id' => $request->user()->id, 'action' => $action, 'summary' => $request->user()->name.' '.$summary, 'metadata' => $metadata, 'occurred_at' => now()]); }
}
