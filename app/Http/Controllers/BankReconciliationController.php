<?php

namespace App\Http\Controllers;

use App\Exceptions\DuplicateBankTransactionsException;
use App\Http\Requests\BankReconciliation\ImportBankStatementRequest;
use App\Http\Requests\BankReconciliation\CreateReconciliationPeriodRequest;
use App\Http\Requests\BankReconciliation\UpdateReconciliationPeriodRequest;
use App\Http\Requests\BankReconciliation\CreateReconciliationDiscrepancyRequest;
use App\Http\Requests\BankReconciliation\ReconciliationCorrectionRequest;
use App\Http\Requests\BankReconciliation\ReviewReconciliationDiscrepancyRequest;
use App\Http\Requests\BankReconciliation\ResolveReconciliationDiscrepancyRequest;
use App\Http\Requests\BankReconciliation\ReconcileLedgerEntryRequest;
use App\Http\Requests\BankReconciliation\StoreBankWithdrawalRequest;
use App\Http\Requests\BankReconciliation\StoreWithdrawalDisbursementMatchRequest;
use App\Http\Requests\BankReconciliation\RejectWithdrawalSuggestionRequest;
use App\Http\Requests\BankReconciliation\RecordManualBankStatementTransactionRequest;
use App\Http\Requests\BankReconciliation\UpdateChequeStatusRequest;
use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\CashDisbursement;
use App\Models\CashDisbursementPayment;
use App\Models\CashbookBankDeposit;
use App\Models\CashbookAdjustingEntry;
use App\Models\Contribution;
use App\Models\ReconciliationDiscrepancy;
use App\Models\BankMatchSuggestion;
use App\Models\SecurityActivityEvent;
use App\Services\BankReconciliation\ImportBankStatement;
use App\Services\BankReconciliation\LedgerMatchFinder;
use App\Services\BankReconciliation\MatchWithdrawalDisbursements;
use App\Services\BankReconciliation\WithdrawalMatchSuggestionFinder;
use App\Services\BankReconciliation\ReconcileLedgerEntry;
use App\Services\BankReconciliation\ReconciliationPeriodService;
use App\Services\BankReconciliation\ReconciliationPeriodGuard;
use App\Services\BankReconciliation\ReconciliationDiscrepancyService;
use App\Services\BankReconciliation\ReconciliationApprovalService;
use App\Services\BankReconciliation\UpdateChequeStatus;
use App\Services\Reports\Annex11ExportPolicy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\View\View;
use Illuminate\Pagination\LengthAwarePaginator;

class BankReconciliationController extends Controller
{
    public function depositsPage(): View
    {
        return $this->bankTransactionsPage('deposits');
    }

    public function withdrawalsPage(): View
    {
        return $this->bankTransactionsPage('withdrawals');
    }

    public function chequesPage(): View
    {
        return $this->bankTransactionsPage('cheques');
    }

    public function reconciliationPage(): View
    {
        return $this->bankTransactionsPage('reconciliation');
    }

    private function bankTransactionsPage(string $activeTab): View
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        $data = $this->bankTransactionsData();
        $allCheques = collect($data['chequeTransactions']);
        $allRows = collect($data['bankTransactions']);
        $type = $activeTab === 'withdrawals' ? 'Withdrawal' : 'Deposit';
        $filtered = $allRows->where('type', $type);
        $search = strtolower(trim((string) request('search', '')));
        $status = (string) request('status', '');
        $period = (string) request('period', '');
        $dateFrom = request('date_from');
        $dateTo = request('date_to');
        $filtered = $filtered
            ->when($search !== '', fn ($rows) => $rows->filter(fn (array $row): bool => str_contains($row['search'], $search)))
            ->when($status !== '', fn ($rows) => $rows->filter(fn (array $row): bool => strcasecmp($row['status'], $status) === 0))
            ->when($period !== '', fn ($rows) => $rows->filter(fn (array $row): bool => str_starts_with((string) $row['date'], $period)))
            ->when($dateFrom, fn ($rows) => $rows->filter(fn (array $row): bool => (string) $row['date'] >= $dateFrom))
            ->when($dateTo, fn ($rows) => $rows->filter(fn (array $row): bool => (string) $row['date'] <= $dateTo))
            ->sortByDesc('date')
            ->values();
        $page = max(1, (int) request('page', 1));
        $paginator = new LengthAwarePaginator($filtered->forPage($page, 5)->values(), $filtered->count(), 5, $page, [
            'path' => request()->url(), 'query' => request()->query(),
        ]);

        $chequeFiltered = $allCheques
            ->when(request('search'), fn ($rows, string $search) => $rows->filter(fn (array $row): bool => str_contains($row['search'], strtolower(trim($search)))))
            ->when(request('status'), fn ($rows, string $selected) => $rows->filter(fn (array $row): bool => strcasecmp($row['status'], $selected) === 0))
            ->when(request('period'), fn ($rows, string $selected) => $rows->filter(fn (array $row): bool => $selected === 'this-month'
                ? str_starts_with((string) $row['date'], now()->format('Y-m'))
                : ($selected === 'last-month' ? str_starts_with((string) $row['date'], now()->subMonth()->format('Y-m')) : (string) $row['period'] === $selected)))
            ->when(request('direction'), fn ($rows, string $selected) => $rows->where('direction', $selected))
            ->when(request('instrument_type'), fn ($rows, string $selected) => $rows->where('instrument_type', $selected))
            ->when(request('date_from'), fn ($rows, string $date) => $rows->filter(fn (array $row): bool => (string) $row['date'] >= $date))
            ->when(request('date_to'), fn ($rows, string $date) => $rows->filter(fn (array $row): bool => (string) $row['date'] <= $date))
            ->sortByDesc('date')
            ->values();
        $chequePage = max(1, (int) request('page', 1));
        $chequePaginator = new LengthAwarePaginator($chequeFiltered->forPage($chequePage, 5)->values(), $chequeFiltered->count(), 5, $chequePage, [
            'path' => request()->url(), 'query' => request()->query(),
        ]);
        $chequeKpis = [
            'pending' => $chequeFiltered->whereIn('status', ['Received', 'Deposited', 'Pending Clearance', 'Issued'])->count(),
            'cleared' => $chequeFiltered->where('status', 'Cleared')->count(),
            'unsuccessful' => $chequeFiltered->whereIn('status', ['Bounced', 'Cancelled'])->count(),
        ];

        $periodOptions = collect($data['bankPeriodOptions'])->map(fn (string $label, string $value): array => ['value' => $value, 'label' => $label])->values();
        $statusOptions = $allRows->where('type', $type)->pluck('status')->unique()->sort()->values();
        $reconciliationPeriods = BankReconciliation::query()->orderByDesc('period_end')->get();

        return view('bank-reconciliation.transactions', [
            'activeTab' => $activeTab, 'rows' => $paginator, 'filteredTotal' => (float) $filtered->sum('amount'),
            'filteredCount' => $filtered->count(), 'periodOptions' => $periodOptions, 'statusOptions' => $statusOptions,
            'reconciliationPeriods' => $reconciliationPeriods, 'bankTransactionTotals' => $data['bankTransactionTotals'],
            'chequeTransactions' => $activeTab === 'cheques' ? $chequePaginator : $allCheques,
            'chequeKpis' => $chequeKpis,
        ]);
    }

    public function createPeriodPage(): View
    {
        Gate::authorize('prepare', BankReconciliation::class);
        $periods = BankReconciliation::query()->orderByDesc('period_end')->get();

        return view('bank-reconciliation.create-period', [
            'bankAccounts' => config('bank_reconciliation.bank_accounts', []),
            'periodRows' => $periods->map(fn ($period) => [
                'id' => $period->id,
                'bank_account' => $period->bank_account ?: config('bank_reconciliation.bank_accounts.0'),
                'period_start' => $period->period_start?->toDateString(),
                'period_end' => $period->period_end?->toDateString(),
                'status' => $period->status,
            ])->values(),
            'confirmedPeriods' => $periods->whereIn('status', ['locked', 'approved_locked'])
                ->whereNotNull('bank_ending_balance')->values(),
        ]);
    }

    public function managePeriodPage(BankReconciliation $period): View
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);

        return view('bank-reconciliation.manage-period', [
            'period' => $period,
            'bankAccounts' => config('bank_reconciliation.bank_accounts', []),
        ]);
    }

    public function index(LedgerMatchFinder $matchFinder, WithdrawalMatchSuggestionFinder $withdrawalMatchFinder, Annex11ExportPolicy $annex11Policy): View|RedirectResponse
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);

        if (! request()->has('period_id') && request()->has('tab')) {
            $legacyTab = (string) request('tab');
            $dedicatedRoute = match ($legacyTab) {
                'outgoing', 'withdrawals' => 'bank-reconciliation.withdrawals',
                'cheques' => 'bank-reconciliation.cheques',
                'reconciliation' => 'bank-reconciliation.reconciliation',
                default => 'bank-reconciliation.deposits',
            };

            return redirect()->route($dedicatedRoute, request()->except('tab'));
        }

        if (! request()->hasAny(['period_id', 'tab'])) {
            $reconciliationPeriods = BankReconciliation::query()
                ->withCount(['discrepancies as unresolved_discrepancies_count' => fn ($query) => $query->where('resolution_status', 'unresolved')])
                ->orderByDesc('period_end')
                ->get();
            $pendingDiscrepancyReviewCount = 0;

            if (request()->user()->hasRole('admin')) {
                $pendingDiscrepancyQuery = ReconciliationDiscrepancy::query()
                    ->where(function ($query) {
                        $query->whereNull('admin_review_status')
                            ->orWhere('admin_review_status', 'pending');
                    });

                $pendingDiscrepancyReviewCount = (clone $pendingDiscrepancyQuery)->count();
            }

            return view('bank-reconciliation.index', [
                'bankAccounts' => config('bank_reconciliation.bank_accounts', []),
                'reconciliationPeriods' => $reconciliationPeriods,
                'periodRows' => $reconciliationPeriods->map(fn ($period) => [
                    'id' => $period->id,
                    'bank_account' => $period->bank_account ?: config('bank_reconciliation.bank_accounts.0'),
                    'period_start' => $period->period_start?->toDateString(),
                    'period_end' => $period->period_end?->toDateString(),
                    'status' => $period->status,
                ])->values(),
                'confirmedPeriods' => BankReconciliation::query()
                    ->whereIn('status', ['locked', 'approved_locked'])
                    ->whereNotNull('bank_ending_balance')
                    ->whereNotNull('period_end')
                    ->orderByDesc('period_end')
                    ->get(['bank_account', 'period_end', 'bank_ending_balance']),
                'draftPeriodCount' => $reconciliationPeriods->where('status', 'draft')->count(),
                'pendingReviewCount' => $reconciliationPeriods->where('status', 'ready_for_review')->count(),
                'approvedPeriodCount' => $reconciliationPeriods->filter->isApproved()->count(),
                'pendingDiscrepancyReviewCount' => $pendingDiscrepancyReviewCount,
                ...$this->bankTransactionsData(),
                'annex11ExportState' => null,
            ]);
        }

        $selectedPeriod = request()->integer('period_id')
            ? BankReconciliation::query()->with(['statementUploader', 'discrepancies.reporter', 'discrepancies.adminReviewer', 'discrepancies.resolver', 'discrepancies.bankLedgerEntry.matchedContribution.donor', 'discrepancies.bankLedgerEntry.matchedDisbursements.payment', 'discrepancies.systemRecord'])->findOrFail(request()->integer('period_id'))
            : null;
        $activePeriod = $selectedPeriod ?: BankReconciliation::query()->with(['statementUploader', 'discrepancies.reporter', 'discrepancies.adminReviewer', 'discrepancies.resolver', 'discrepancies.bankLedgerEntry.matchedContribution.donor', 'discrepancies.bankLedgerEntry.matchedDisbursements.payment', 'discrepancies.systemRecord'])->latest('period_end')->first();
        $confirmedPeriods = BankReconciliation::query()
            ->whereIn('status', ['locked', 'approved_locked'])
            ->whereNotNull('bank_ending_balance')
            ->whereNotNull('period_end')
            ->orderByDesc('period_end')
            ->get(['bank_account', 'period_end', 'bank_ending_balance']);
        $reconciliationPeriods = BankReconciliation::query()->orderByDesc('period_end')->get();

        $ledgerEntries = BankLedgerEntry::query()
            ->incoming()
            ->needsReview()
            ->when($activePeriod, fn ($query, $period) => $query
                ->forBankAccount($period->bank_account)
                ->whereDate('transaction_date', '<=', $period->period_end))
            ->with(['discrepancies.reporter', 'discrepancies.adminReviewer', 'discrepancies.resolver'])
            ->latest('transaction_date')
            ->limit(config('bank_reconciliation.limits.feed'))
            ->get();

        $withdrawals = BankLedgerEntry::query()
            ->withdrawalsToReview()
            ->when($activePeriod, fn ($query, $period) => $query
                ->forBankAccount($period->bank_account)
                ->whereDate('transaction_date', '<=', $period->period_end))
            ->with(['matchedDisbursements.requester:id,name,first_name,last_name', 'discrepancies.reporter', 'discrepancies.adminReviewer', 'discrepancies.resolver'])
            ->latest('transaction_date')
            ->limit(config('bank_reconciliation.limits.feed'))
            ->get();

        $eligibleDisbursements = CashDisbursement::query()
            ->eligibleForWithdrawalMatching(
                throughDate: $activePeriod?->period_end?->toDateString(),
                bankAccount: $activePeriod?->bank_account,
            )
            ->with('requester:id,name,first_name,last_name')
            ->latest('approved_at')
            ->get();

        $pendingReceipts = Contribution::query()
            ->eligibleForReconciliation()
            ->when($activePeriod, fn ($query, $period) => $query
                ->forReconciliationBankAccount($period->bank_account)
                ->whereReconciliationDateOnOrBefore($period->period_end))
            ->with('donor:id,full_name')
            ->latest('received_at')
            ->limit(config('bank_reconciliation.limits.pending_receipts'))
            ->get();

        $historyPeriod = request()->integer('period_id') ? $activePeriod : null;

        $history = BankLedgerEntry::query()
            ->where('status', 'reconciled')
            ->when($historyPeriod, function ($query, $period) {
                $query->forBankAccount($period->bank_account)
                    ->where(function ($query) use ($period) {
                        $query->whereBetween('transaction_date', [$period->period_start, $period->period_end])
                            ->orWhereHas('discrepancies', fn ($discrepancies) => $discrepancies->where('bank_reconciliation_id', $period->id));
                    });
            })
            ->with([
                'matchedContribution.donor:id,full_name',
                'matcher:id,first_name,last_name,name',
                'discrepancies.reporter', 'discrepancies.adminReviewer', 'discrepancies.resolver',
            ])
            ->latest('matched_at')
            ->limit(config('bank_reconciliation.limits.history', 20))
            ->get();

        $withdrawalHistory = BankLedgerEntry::query()
            ->where('transaction_type', 'withdrawal')
            ->where('status', 'reconciled')
            ->when($historyPeriod, function ($query, $period) {
                $query->forBankAccount($period->bank_account)
                    ->where(function ($query) use ($period) {
                        $query->whereBetween('transaction_date', [$period->period_start, $period->period_end])
                            ->orWhereHas('discrepancies', fn ($discrepancies) => $discrepancies->where('bank_reconciliation_id', $period->id));
                    });
            })
            ->with([
                'matchedDisbursements.payment',
                'reconciler:id,first_name,last_name,name',
                'discrepancies.reporter', 'discrepancies.adminReviewer', 'discrepancies.resolver',
            ])
            ->latest('reconciled_at')
            ->limit(config('bank_reconciliation.limits.history', 20))
            ->get();

        $completedMatches = $history->concat($withdrawalHistory)->unique('id')->sortByDesc(fn ($entry) => $entry->matched_at ?: $entry->reconciled_at)->values()->map(function (BankLedgerEntry $entry) use ($historyPeriod): array {
            $linked = $entry->matchedContribution
                ? 'Donation · '.($entry->matchedContribution->reference_number ?: 'Donation #'.$entry->matchedContribution->id)
                : $entry->matchedDisbursements->map(fn ($request) => 'Fund Request · '.($request->obr_number ?: $request->dv_number ?: 'Request #'.$request->id))->implode(', ');
            $carryForward = $historyPeriod && $entry->discrepancies->first(fn ($item) => (int) $item->bank_reconciliation_id === (int) $historyPeriod->id && $item->carry_forward);

            return [
                'date' => $entry->transaction_date?->format('M d, Y'),
                'description' => $carryForward ? 'Carried forward · '.$entry->description : $entry->description,
                'reference' => $entry->reference_number ?: '—',
                'linked_record' => $linked ?: '—',
                'amount' => (float) $entry->amount,
                'match_type' => ($entry->matched_by || $entry->reconciled_by) ? 'Manual Match' : null,
                'matched_by' => $entry->matcher?->name ?: $entry->reconciler?->name ?: '—',
                'matched_at' => ($matchedAt = $entry->matched_at ?: $entry->reconciled_at)
                    ? $matchedAt->copy()->timezone('Asia/Manila')->format('M d, Y h:i A').' PHT'
                    : '—',
                'search' => strtolower(implode(' ', array_filter([$entry->description, $entry->reference_number, $linked]))),
            ];
        });

        $historyAuditEvents = SecurityActivityEvent::query()
            ->with(['actor:id,first_name,last_name,name', 'user:id,first_name,last_name,name'])
            ->when($historyPeriod, function ($query, $period) use ($history, $withdrawalHistory) {
                $entryIds = $history->concat($withdrawalHistory)->pluck('id')->filter()->values();
                $query->where(function ($query) use ($period, $entryIds) {
                    $query->whereJsonContains('metadata->period_id', $period->id)
                        ->orWhereJsonContains('metadata->bank_reconciliation_id', $period->id);
                    foreach ($entryIds as $entryId) {
                        $query->orWhereJsonContains('metadata->bank_ledger_entry_id', $entryId);
                    }
                });
            }, fn ($query) => $query->whereRaw('1 = 0'))
            ->latest('occurred_at')
            ->get();

        $suggestions = $ledgerEntries->mapWithKeys(
            fn (BankLedgerEntry $entry) => [$entry->id => $matchFinder->suggest($entry, $pendingReceipts)]
        );
        $withdrawalSuggestions = $withdrawals->mapWithKeys(
            fn (BankLedgerEntry $entry) => [$entry->id => $withdrawalMatchFinder->suggest($entry, $eligibleDisbursements)]
        )->filter(fn ($suggestions) => $suggestions->isNotEmpty());
        $boardBankTransactions = $activePeriod
            ? BankLedgerEntry::query()
                ->forBankAccount($activePeriod->bank_account)
                // System-posted Cashbook and cheque-clearance rows are not
                // statement rows. They remain in the authoritative ledger and
                // All Transactions view, but are shown as System Records here.
                ->where(function ($query) {
                    $query->whereNull('statement_id')
                        ->orWhere(function ($query) {
                            $query->where('statement_id', 'not like', 'CASHBOOK-DEPOSIT-%')
                                ->where('statement_id', 'not like', 'CHEQUE-CLEARANCE-%');
                        });
                })
                ->where(function ($query) use ($activePeriod) {
                    $query->whereBetween('transaction_date', [$activePeriod->period_start, $activePeriod->period_end])
                        ->orWhereHas('discrepancies', function ($discrepancies) use ($activePeriod) {
                            $discrepancies
                                ->where('bank_reconciliation_id', $activePeriod->id)
                                ->where('classification', 'timing_difference')
                                ->where('resolution_status', 'unresolved')
                                ->where('carry_forward', true)
                                ->whereIn('type', ['outstanding_check', 'deposit_in_transit', 'cash_not_deposited']);
                        });
                })
                ->with(['matchedContribution.donor', 'cashbookBankDeposit.sourceContribution.donor', 'matchedDisbursements.payment', 'discrepancies'])
                ->orderBy('transaction_date')
                ->get()
            : collect();
        $boardCashbookDeposits = $activePeriod
            ? CashbookBankDeposit::query()
                ->where('bank_account', $activePeriod->bank_account)
                ->whereBetween('deposit_date', [$activePeriod->period_start, $activePeriod->period_end])
                ->with(['sourceContribution.donor:id,full_name', 'bankLedgerEntry'])
                ->orderBy('deposit_date')
                ->get()
            : collect();
        $boardContributions = Contribution::query()->where('type', 'cash')->whereIn('payment_method', config('donations.electronic_payment_methods'))->where('status', 'verified')->whereNull('voided_at')->with(['donor:id,full_name', 'ledgerEntry'])->when($activePeriod, fn ($query, $period) => $query
            ->forReconciliationBankAccount($period->bank_account)
            ->whereReconciliationDateOnOrBefore($period->period_end)
            ->where(function ($query) use ($period) {
                $query->whereReconciliationDateBetween($period->period_start, $period->period_end)
                    ->orWhereDoesntHave('ledgerEntry');
            }))->orderBy('received_at')->get();
        $boardDisbursements = CashDisbursement::query()
            ->approvedActive()
            ->whereHas('payment', fn ($payment) => $payment->whereIn('payment_method', ['bank_transfer', 'check']))
            ->with(['requester:id,first_name,last_name,name', 'withdrawalMatch', 'payment'])
            ->when($activePeriod, fn ($query, $period) => $query
                ->whereHas('payment', fn ($payment) => $payment
                    ->forBankAccount($period->bank_account)
                    ->whereDate('payment_date', '<=', $period->period_end))
                ->where(function ($query) use ($period) {
                    $query->whereHas('payment', fn ($payment) => $payment->whereDate('payment_date', '>=', $period->period_start))
                        ->orWhereDoesntHave('withdrawalMatch');
                }))
            ->orderBy('approved_at')
            ->get();

        return view('bank-reconciliation.details', [
            'bankAccounts' => config('bank_reconciliation.bank_accounts', []),
            'latestReconciliationPeriod' => $activePeriod,
            'statementImported' => $activePeriod !== null && (filled($activePeriod->statement_document_path) || $this->statementAlreadyImported($activePeriod)),
            'reconciliationPeriods' => $reconciliationPeriods,
            'confirmedPeriods' => $confirmedPeriods,
            'ledgerEntries' => $ledgerEntries,
            'pendingReceipts' => $pendingReceipts,
            'suggestions' => $suggestions,
            'withdrawalSuggestions' => $withdrawalSuggestions,
            'unreconciledFeedCount' => BankLedgerEntry::query()->incoming()->needsReview()->count(),
            'pendingReceiptsCount' => Contribution::query()->eligibleForReconciliation()->count(),
            'withdrawals' => $withdrawals,
            'eligibleDisbursements' => $eligibleDisbursements,
            'withdrawalsToReviewCount' => BankLedgerEntry::query()->withdrawalsToReview()->count(),
            'history' => $history,
            'withdrawalHistory' => $withdrawalHistory,
            'completedMatches' => $completedMatches,
            'historyAuditEvents' => $historyAuditEvents,
            'boardBankTransactions' => $boardBankTransactions,
            'boardContributions' => $boardContributions,
            'boardCashbookDeposits' => $boardCashbookDeposits,
            'boardDisbursements' => $boardDisbursements,
            'annex11ExportState' => $activePeriod ? $annex11Policy->state($activePeriod) : null,
        ]);
    }

    /**
     * Read-only aggregation for the Bank Transactions landing page. The linked
     * authoritative records remain the source of truth; this method never posts
     * or mutates Cashbook, Fund Request, cheque, or ledger records.
     */
    private function bankTransactionsData(): array
    {
        $ledgerEntries = BankLedgerEntry::query()
            ->with(['cashbookBankDeposit.sourceContribution.donor', 'matchedContribution.donor', 'matchedDisbursements.payment'])
            ->orderByDesc('transaction_date')
            ->get();

        $deposits = $ledgerEntries->filter(fn (BankLedgerEntry $entry) => $entry->transaction_type !== 'withdrawal')
            ->map(function (BankLedgerEntry $entry): array {
                $record = $entry->cashbookBankDeposit ?: $entry->matchedContribution;
                $source = $entry->cashbookBankDeposit?->sourceContribution?->donor?->full_name
                    ?: $entry->matchedContribution?->donor?->full_name
                    ?: ($entry->cashbookBankDeposit ? 'Cashbook deposit' : 'Direct bank donation');

                return [
                    'date' => $entry->transaction_date?->format('Y-m-d'),
                    'type' => 'Deposit',
                    'reference' => $entry->reference_number ?: $entry->statement_id,
                    'purpose' => $entry->cashbook_bank_deposit_id
                        ? 'Cashbook deposit'.($entry->cashbookBankDeposit?->remarks ? ' — '.$entry->cashbookBankDeposit->remarks : '')
                        : ($entry->matchedContribution ? 'Direct bank donation'.($entry->description ? ' — '.$entry->description : '') : ($entry->description ?: 'Bank deposit')),
                    'linked' => $entry->matchedContribution?->reference_number
                        ?: $entry->cashbookBankDeposit?->sourceContribution?->reference_number
                        ?: ($entry->cashbookBankDeposit?->reference_number ?: null),
                    'linkedUrl' => ($entry->matchedContribution?->id ?: $entry->cashbookBankDeposit?->sourceContribution?->id)
                        ? route('donations.show', $entry->matchedContribution ?: $entry->cashbookBankDeposit->sourceContribution)
                        : null,
                    'amount' => (float) $entry->amount,
                    'status' => $entry->matchedContribution?->payment_method === 'check' && $entry->matchedContribution?->cheque_status === 'Cleared'
                        ? 'Cleared'
                        : ($entry->cashbook_bank_deposit_id ? 'Deposited' : ($entry->matchedContribution?->status === 'verified' ? 'Verified' : 'Deposited')),
                    'supportingDocument' => $entry->cashbookBankDeposit?->supporting_document_path
                        ? ($entry->cashbookBankDeposit->supporting_document_original_name ?: 'Supporting document')
                        : null,
                    'supportingDocumentUrl' => $entry->cashbookBankDeposit?->supporting_document_path
                        ? route('bank-reconciliation.deposits.document', $entry->cashbookBankDeposit)
                        : null,
                    'search' => strtolower(implode(' ', array_filter([$entry->reference_number, $entry->description, $source]))),
                ];
            });

        // Direct verified electronic donations that have not yet been imported
        // into the bank statement still belong in the transaction view. The
        // no-ledger guard prevents a second row when statement matching already
        // linked the donation to its authoritative BankLedgerEntry.
        $directDonations = Contribution::query()
            ->with('donor')
            ->where('type', 'cash')
            ->whereIn('payment_method', config('donations.electronic_payment_methods'))
            ->where('status', 'verified')
            ->whereNull('voided_at')
            ->whereDoesntHave('ledgerEntry')
            ->get()
            ->map(fn (Contribution $contribution): array => [
                'date' => $contribution->reconciliationDate()?->format('Y-m-d'),
                'type' => 'Deposit',
                'reference' => $contribution->reconciliationReference() ?: 'Donation #'.$contribution->id,
                'purpose' => $contribution->purpose_name ?: 'Direct bank donation',
                'linked' => $contribution->reference_number ?: 'Donation #'.$contribution->id,
                'linkedUrl' => route('donations.show', $contribution),
                'amount' => (float) $contribution->amount,
                'status' => 'Verified',
                'supportingDocument' => null,
                'search' => strtolower(implode(' ', array_filter([$contribution->reconciliationReference(), $contribution->purpose_name, $contribution->donor?->full_name]))),
            ]);

        $deposits = $deposits->concat($directDonations);

        $ledgerWithdrawals = $ledgerEntries->filter(fn (BankLedgerEntry $entry): bool => $entry->transaction_type === 'withdrawal')
            ->map(function (BankLedgerEntry $entry): array {
                $request = $entry->matchedDisbursements->first();
                return [
                    'date' => $entry->transaction_date?->format('Y-m-d'), 'type' => 'Withdrawal',
                    'reference' => $entry->reference_number ?: $entry->statement_id,
                    'purpose' => $entry->description ?: ($request?->purpose ?: 'Bank withdrawal'),
                    'linked' => $request?->obr_number ?: ($request?->dv_number ?: ($request ? 'Fund Request #'.$request->id : null)),
                    'linkedUrl' => $request ? route('disbursements.show', $request) : null,
                    'detailsUrl' => route('bank-reconciliation.withdrawals.show', $entry),
                    'amount' => (float) $entry->amount,
                    'status' => $entry->status === 'reconciled' ? 'Reconciled' : 'For review',
                    'supportingDocument' => $entry->supporting_document_original_name,
                    'search' => strtolower(implode(' ', array_filter([$entry->reference_number, $entry->description, $request?->purpose, $request?->recipient]))),
                ];
            });
        $matchedDisbursementIds = $ledgerEntries->flatMap(fn (BankLedgerEntry $entry) => $entry->matchedDisbursements->pluck('id'))->unique();
        $withdrawals = CashDisbursementPayment::query()
            ->with('disbursement')
            ->whereIn('payment_method', ['bank_transfer', 'check'])
            ->orderByDesc('payment_date')
            ->get()
            ->reject(fn (CashDisbursementPayment $payment): bool => $matchedDisbursementIds->contains($payment->cash_disbursement_id))
            ->map(function (CashDisbursementPayment $payment): array {
                $request = $payment->disbursement;
                return [
                    'date' => $payment->payment_date?->format('Y-m-d'),
                    'type' => 'Withdrawal',
                    'reference' => $payment->reference_number ?: ($request?->dv_number ?: $request?->supporting_reference ?: '—'),
                    'purpose' => $request?->purpose ?: 'Released disbursement',
                    'linked' => $request?->obr_number ?: ($request?->dv_number ?: 'Fund Request #'.$request?->id),
                    'amount' => (float) $payment->amount,
                    'status' => 'Released',
                    'supportingDocument' => $payment->supporting_document_original_name,
                    'search' => strtolower(implode(' ', array_filter([$payment->reference_number, $request?->purpose, $request?->recipient]))),
                ];
            });

        $adjustments = CashbookAdjustingEntry::query()
            ->orderByDesc('transaction_date')
            ->get()
            ->map(fn (CashbookAdjustingEntry $entry): array => [
                'date' => $entry->transaction_date?->format('Y-m-d'),
                'type' => $entry->isInflow() ? 'Deposit' : 'Withdrawal',
                'reference' => $entry->reference_number,
                'purpose' => 'Bank adjustment — '.$entry->description,
                'linked' => null,
                'linkedUrl' => null,
                'amount' => (float) $entry->amount,
                'status' => 'Posted',
                'supportingDocument' => null,
                'search' => strtolower(implode(' ', array_filter([$entry->reference_number, $entry->description, $entry->explanation]))),
            ]);

        $withdrawals = $ledgerWithdrawals->concat($withdrawals);
        $transactions = $deposits->concat($withdrawals)->concat($adjustments)->sortByDesc('date')->values();
        $reportingPeriods = $transactions->pluck('date')
            ->filter()
            ->map(fn (string $date): string => substr($date, 0, 7))
            ->merge(BankReconciliation::query()->pluck('period_start')->filter()->map(fn ($date): string => \Carbon\Carbon::parse($date)->format('Y-m')))
            ->unique()
            ->sortDesc()
            ->values();
        $cashbook = app(\App\Services\Cashbook\CashbookService::class);
        $bankAccount = config('bank_reconciliation.bank_accounts.0');
        $bankPeriodMetrics = $reportingPeriods->mapWithKeys(function (string $period) use ($cashbook, $bankAccount): array {
            [$year, $month] = array_map('intval', explode('-', $period));
            $report = $cashbook->build($year, $month, $bankAccount);
            return [$period => [
                'deposits' => (float) $report['bank_deposits'],
                'withdrawals' => (float) $report['bank_outflows'],
                'balance' => (float) $report['ending_bank_balance'],
                'opening_balance' => (float) $report['beginning_bank_balance'],
            ]];
        })->all();
        $allDeposits = (float) collect($bankPeriodMetrics)->sum('deposits');
        $allWithdrawals = (float) collect($bankPeriodMetrics)->sum('withdrawals');
        $latestMetric = $reportingPeriods->first() ? ($bankPeriodMetrics[$reportingPeriods->first()] ?? null) : null;
        $bankPeriodMetrics['all'] = [
            'deposits' => $allDeposits,
            'withdrawals' => $allWithdrawals,
            'balance' => (float) ($latestMetric['balance'] ?? ($allDeposits - $allWithdrawals)),
            'opening_balance' => (float) ($reportingPeriods->last() && isset($bankPeriodMetrics[$reportingPeriods->last()]) ? $bankPeriodMetrics[$reportingPeriods->last()]['opening_balance'] : 0),
        ];
        foreach ([now()->format('Y-m'), now()->subMonth()->format('Y-m')] as $shortcutPeriod) {
            if (isset($bankPeriodMetrics[$shortcutPeriod])) {
                continue;
            }
            [$year, $month] = array_map('intval', explode('-', $shortcutPeriod));
            $report = $cashbook->build($year, $month, $bankAccount);
            $bankPeriodMetrics[$shortcutPeriod] = [
                'deposits' => (float) $report['bank_deposits'],
                'withdrawals' => (float) $report['bank_outflows'],
                'balance' => (float) $report['ending_bank_balance'],
                'opening_balance' => (float) $report['beginning_bank_balance'],
            ];
        }
        $checks = collect();

        Contribution::query()->with(['donor', 'ledgerEntry'])->where('type', 'cash')->whereIn('payment_method', ['check', 'cheque', 'pdc'])->whereNull('voided_at')->orderByDesc('check_date')->get()->each(function (Contribution $contribution) use ($checks): void {
            $status = app(UpdateChequeStatus::class)->currentStatusFor($contribution, 'incoming');
            $checks->push([
                'id' => $contribution->id, 'record_type' => 'incoming',
                'direction' => 'Incoming', 'date' => ($contribution->check_date ?: $contribution->received_at)?->format('Y-m-d'),
                'number' => $contribution->check_number ?: '—', 'amount' => (float) $contribution->amount,
                'instrument_type' => $contribution->instrument_type, 'instrument_label' => $contribution->instrumentTypeLabel(), 'maturity_date' => $contribution->maturity_date?->format('Y-m-d'),
                'linked' => $contribution->reference_number ?: 'Donation #'.$contribution->id, 'status' => $status,
                'search' => strtolower(implode(' ', array_filter([$contribution->check_number, $contribution->donor?->full_name, $contribution->reference_number, $contribution->instrumentTypeLabel(), $contribution->maturity_date?->format('Y-m-d')]))), 'period' => ($contribution->check_date ?: $contribution->received_at)?->format('Y-m'),
            ]);
        });

        CashDisbursementPayment::query()->with('disbursement')->whereIn('payment_method', ['check', 'cheque', 'pdc'])->orderByDesc('payment_date')->get()->each(function (CashDisbursementPayment $payment) use ($checks): void {
            $checks->push([
                'direction' => 'Outgoing', 'date' => $payment->payment_date?->format('Y-m-d'), 'number' => $payment->reference_number ?: '—',
                'amount' => (float) $payment->amount, 'linked' => $payment->disbursement?->dv_number ?: 'Fund Request #'.$payment->cash_disbursement_id,
                'instrument_type' => $payment->instrument_type, 'instrument_label' => $payment->instrumentTypeLabel(), 'maturity_date' => $payment->maturity_date?->format('Y-m-d'),
                'status' => app(UpdateChequeStatus::class)->currentStatusFor($payment, 'outgoing'),
                'search' => strtolower(implode(' ', array_filter([$payment->reference_number, $payment->disbursement?->purpose, $payment->disbursement?->recipient, $payment->instrumentTypeLabel(), $payment->maturity_date?->format('Y-m-d')]))), 'period' => $payment->payment_date?->format('Y-m'), 'id' => $payment->id, 'record_type' => 'outgoing',
            ]);
        });

        return [
            'bankTransactions' => $transactions,
            'bankTransactionTotals' => [
                'deposits' => $allDeposits, 'withdrawals' => $allWithdrawals,
                'balance' => (float) ($latestMetric['balance'] ?? ($allDeposits - $allWithdrawals)),
            ],
            'bankPeriodOptions' => $reportingPeriods->mapWithKeys(fn (string $period): array => [$period => \Carbon\Carbon::createFromFormat('Y-m', $period)->format('F Y')])->all(),
            'bankPeriodMetrics' => $bankPeriodMetrics,
            'chequeTransactions' => $checks->sortByDesc('date')->values(),
        ];
    }

    public function updateIncomingChequeStatus(UpdateChequeStatusRequest $request, Contribution $contribution, ReconciliationPeriodGuard $periodGuard, UpdateChequeStatus $updater): RedirectResponse
    {
        abort_unless($contribution->type === 'cash' && in_array($contribution->payment_method, ['check', 'cheque', 'pdc'], true) && $contribution->voided_at === null, 404);
        $periodGuard->assertMutableDate($request->validated('status_date'));
        $updater->incoming($contribution, $request->validated(), $request->user());
        return redirect()->route('bank-reconciliation.cheques')->with('success', 'Incoming cheque status updated and audited.');
    }

    public function updateOutgoingChequeStatus(UpdateChequeStatusRequest $request, CashDisbursementPayment $payment, ReconciliationPeriodGuard $periodGuard, UpdateChequeStatus $updater): RedirectResponse
    {
        abort_unless(in_array($payment->payment_method, ['check', 'cheque', 'pdc'], true), 404);
        $periodGuard->assertMutableDate($request->validated('status_date'));
        $updater->outgoing($payment, $request->validated(), $request->user());
        return redirect()->route('bank-reconciliation.cheques')->with('success', 'Outgoing cheque status updated and audited.');
    }

    public function incomingChequeStatusPage(Contribution $contribution, UpdateChequeStatus $updater): View
    {
        Gate::authorize('import', BankLedgerEntry::class);
        abort_unless($contribution->type === 'cash' && in_array($contribution->payment_method, ['check', 'cheque', 'pdc'], true) && $contribution->voided_at === null, 404);

        return view('bank-reconciliation.update-cheque-status', [
            'direction' => 'Incoming',
            'recordType' => 'incoming',
            'record' => $contribution,
            'instrumentLabel' => $contribution->instrumentTypeLabel(),
            'maturityDate' => $contribution->maturity_date?->toDateString(),
            'amount' => (float) $contribution->amount,
            'currentStatus' => $updater->currentStatusFor($contribution, 'incoming'),
            'availableStatuses' => $updater->availableStatusesFor($contribution, 'incoming'),
            'chequeNumber' => $contribution->check_number ?: '—',
            'statusDate' => $contribution->check_date?->toDateString() ?: now()->toDateString(),
            'formAction' => route('bank-reconciliation.cheques.incoming.status', $contribution),
        ]);
    }

    public function outgoingChequeStatusPage(CashDisbursementPayment $payment, UpdateChequeStatus $updater): View
    {
        Gate::authorize('import', BankLedgerEntry::class);
        abort_unless(in_array($payment->payment_method, ['check', 'cheque', 'pdc'], true), 404);

        return view('bank-reconciliation.update-cheque-status', [
            'direction' => 'Outgoing',
            'recordType' => 'outgoing',
            'record' => $payment,
            'instrumentLabel' => $payment->instrumentTypeLabel(),
            'maturityDate' => $payment->maturity_date?->toDateString(),
            'amount' => (float) $payment->amount,
            'currentStatus' => $updater->currentStatusFor($payment, 'outgoing'),
            'availableStatuses' => $updater->availableStatusesFor($payment, 'outgoing'),
            'chequeNumber' => $payment->reference_number ?: '—',
            'statusDate' => $payment->payment_date?->toDateString() ?: now()->toDateString(),
            'formAction' => route('bank-reconciliation.cheques.outgoing.status', $payment),
        ]);
    }

    public function incomingChequeDetails(Contribution $contribution): View
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless($contribution->type === 'cash' && in_array($contribution->payment_method, ['check', 'cheque', 'pdc'], true) && $contribution->voided_at === null, 404);

        return $this->chequeDetailsView($contribution, 'Incoming');
    }

    public function outgoingChequeDetails(CashDisbursementPayment $payment): View
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless(in_array($payment->payment_method, ['check', 'cheque', 'pdc'], true), 404);

        return $this->chequeDetailsView($payment, 'Outgoing');
    }

    public function incomingChequeStatusDocument(Contribution $contribution)
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless($contribution->type === 'cash' && in_array($contribution->payment_method, ['check', 'cheque', 'pdc'], true) && $contribution->voided_at === null, 404);

        return $this->chequeDocumentResponse($contribution);
    }

    public function outgoingChequeStatusDocument(CashDisbursementPayment $payment)
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless($payment->payment_method === 'check', 404);

        return $this->chequeDocumentResponse($payment);
    }

    private function chequeDetailsView(Contribution|CashDisbursementPayment $record, string $direction): View
    {
        $isIncoming = $direction === 'Incoming';
        $status = $record->cheque_status ?: ($isIncoming
            ? ($record->ledgerEntry?->status === 'reconciled' ? 'Cleared' : ($record->bank_deposit_date ? 'Deposited' : 'Received'))
            : ($record->disbursement?->withdrawalMatch()->exists() ? 'Cleared' : 'Issued'));
        $cashbookLedger = $isIncoming ? $record->ledgerEntry : null;
        $events = SecurityActivityEvent::query()
            ->with('actor')
            ->where('action', 'cheque_status_updated')
            ->where('metadata->direction', strtolower($direction))
            ->where('metadata->record_id', $record->id)
            ->orderBy('occurred_at')
            ->get();

        return view('bank-reconciliation.cheque-details', [
            'direction' => $direction,
            'chequeNumber' => $isIncoming ? ($record->check_number ?: '—') : ($record->reference_number ?: '—'),
            'date' => ($isIncoming ? $record->check_date : $record->payment_date)?->format('Y-m-d'),
            'amount' => (float) $record->amount,
            'instrumentLabel' => $record->instrumentTypeLabel(),
            'maturityDate' => $record->maturity_date?->format('Y-m-d'),
            'status' => $status,
            'cashbookPostingStatus' => $cashbookLedger ? 'Posted to Cashbook' : ($status === 'Cleared' ? 'Posting unavailable' : 'Not posted until cleared'),
            'cashbookReference' => $cashbookLedger?->reference_number ?: $cashbookLedger?->statement_id,
            'cashbookAccount' => $cashbookLedger?->bank_account,
            'linkedUrl' => $isIncoming ? route('donations.show', $record) : route('disbursements.show', $record->cash_disbursement_id),
            'linkedLabel' => $isIncoming ? ($record->reference_number ?: 'Donation #'.$record->id) : ($record->disbursement?->dv_number ?: 'Fund Request #'.$record->cash_disbursement_id),
            'events' => $events,
            'document' => filled($record->cheque_status_document_path) ? [
                'name' => $record->cheque_status_document_original_name ?: 'Cheque supporting document',
                'mime' => $record->cheque_status_document_mime_type,
                'preview' => $isIncoming ? route('bank-reconciliation.cheques.incoming.document', $record) : route('bank-reconciliation.cheques.outgoing.document', $record),
                'download' => ($isIncoming ? route('bank-reconciliation.cheques.incoming.document', $record) : route('bank-reconciliation.cheques.outgoing.document', $record)).'?download=1',
            ] : null,
        ]);
    }

    private function chequeDocumentResponse(Contribution|CashDisbursementPayment $record)
    {
        abort_unless(filled($record->cheque_status_document_path), 404);
        $storage = Storage::disk('local');
        abort_unless($storage->exists($record->cheque_status_document_path), 404);
        abort_unless(in_array($record->cheque_status_document_mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true), 415);
        $filename = str_replace(['\\', '"'], '', basename($record->cheque_status_document_original_name ?: 'cheque-document'));
        $disposition = request()->boolean('download') ? 'attachment' : 'inline';

        return $storage->response($record->cheque_status_document_path, $filename, [
            'Content-Disposition' => $disposition.'; filename="'.$filename.'"; filename*=UTF-8\'\''.rawurlencode($filename),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    public function pendingDiscrepancies(): View
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless(request()->user()->hasRole('admin'), 403);

        $pendingDiscrepancyReviews = ReconciliationDiscrepancy::query()
            ->where(function ($query) {
                $query->whereNull('admin_review_status')
                    ->orWhere('admin_review_status', 'pending');
            })
            ->with(['period', 'bankLedgerEntry', 'systemRecord'])
            ->latest('id')
            ->paginate(15);

        return view('bank-reconciliation.pending-discrepancies', [
            'pendingDiscrepancyReviews' => $pendingDiscrepancyReviews,
            'pendingDiscrepancyReviewCount' => $pendingDiscrepancyReviews->total(),
        ]);
    }

    public function reviewPendingDiscrepancy(ReconciliationDiscrepancy $discrepancy): View
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless(request()->user()->hasRole('admin'), 403);

        $discrepancy->load(['period', 'reporter', 'bankLedgerEntry', 'systemRecord']);
        $period = $discrepancy->period;
        abort_unless($period && request()->user()->can('reviewDiscrepancy', $period), 403);
        abort_unless(! in_array($discrepancy->admin_review_status, ['accepted', 'correction_requested'], true), 404);

        return view('bank-reconciliation.review-pending-discrepancy', [
            'discrepancy' => $discrepancy,
            'period' => $period,
        ]);
    }

    public function details(BankReconciliation $period, LedgerMatchFinder $matchFinder, WithdrawalMatchSuggestionFinder $withdrawalMatchFinder, Annex11ExportPolicy $annex11Policy): View
    {
        request()->merge(['period_id' => $period->getKey()]);

        return $this->index($matchFinder, $withdrawalMatchFinder, $annex11Policy);
    }

    public function createPeriod(CreateReconciliationPeriodRequest $request, ReconciliationPeriodService $periods, ImportBankStatement $importer): RedirectResponse
    {
        $data = $request->validated();
        if (filled($data['opening_balance_explanation'] ?? null)) {
            $data['notes'] = $data['notes'] ?? $data['opening_balance_explanation'];
        }
        $statement = $request->file('statement');
        $statementSource = $data['statement_source'] ?? ($statement && strtolower($statement->getClientOriginalExtension()) === 'pdf' ? 'scanned' : null);
        unset($data['opening_balance_explanation'], $data['statement'], $data['statement_source']);
        $period = $periods->create([...$data, 'prepared_by' => $request->user()->id]);
        $successMessage = 'Reconciliation period created and calculated from current records.';
        $warningMessage = null;

        if ($statement !== null && $statementSource === 'scanned') {
            $path = $statement->store('bank-reconciliations/'.$period->id.'/statements', 'local');
            $period->forceFill(['statement_source' => 'scanned', 'statement_document_path' => $path, 'statement_document_original_name' => $statement->getClientOriginalName(), 'statement_document_mime_type' => $statement->getMimeType(), 'statement_document_size' => $statement->getSize(), 'statement_document_uploaded_by' => $request->user()->id, 'statement_document_uploaded_at' => now()])->save();
            \App\Models\SecurityActivityEvent::query()->create(['actor_id' => $request->user()->id, 'action' => 'bank_statement_document_uploaded', 'summary' => "{$request->user()->name} uploaded a scanned bank statement for reconciliation period #{$period->id}.", 'metadata' => ['period_id' => $period->id, 'source' => 'scanned', 'original_name' => $statement->getClientOriginalName()], 'occurred_at' => now()]);
            try {
                $count = $importer->handle($statement, $request->user(), $period);
            } catch (DuplicateBankTransactionsException $exception) {
                $this->recordDuplicateImportAudit($request->user(), $period, $exception);
                return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id])
                    ->withErrors($exception->errors())
                    ->with('bank_import_results', [
                        'rows_submitted' => $exception->rowsSubmitted,
                        'duplicates_detected' => count($exception->duplicates),
                        'records_imported' => 0,
                        'duplicates' => $exception->duplicates,
                    ]);
            }
            $result = $importer->result();
            if ($count > 0) {
                $successMessage = "Reconciliation period created and {$count} transaction(s) extracted from the PDF.";
            } elseif (! $result['pdf_text_extracted']) {
                $successMessage = 'Reconciliation period created. The PDF is stored securely for preview.';
                $warningMessage = 'No selectable text was found in the PDF. Use + Add Statement Transaction to encode the reviewed rows manually; no OCR transaction rows were created.';
            } else {
                $successMessage = 'Reconciliation period created. The PDF is stored securely for preview, but no transaction rows could be parsed.';
                $warningMessage = 'Review the PDF and use + Add Statement Transaction to encode its rows manually.';
            }
        } elseif ($statement !== null) {
            try {
                $importer->handle($statement, $request->user(), $period);
            } catch (DuplicateBankTransactionsException $exception) {
                $this->recordDuplicateImportAudit($request->user(), $period, $exception);
                return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id])
                    ->withErrors($exception->errors())
                    ->with('bank_import_results', [
                        'rows_submitted' => $exception->rowsSubmitted,
                        'duplicates_detected' => count($exception->duplicates),
                        'records_imported' => 0,
                        'duplicates' => $exception->duplicates,
                    ]);
            }
            $path = $statement->store('bank-reconciliations/'.$period->id.'/statements', 'local');
            $period->forceFill(['statement_source' => 'digital', 'statement_document_path' => $path, 'statement_document_original_name' => $statement->getClientOriginalName(), 'statement_document_mime_type' => $statement->getMimeType(), 'statement_document_size' => $statement->getSize(), 'statement_document_uploaded_by' => $request->user()->id, 'statement_document_uploaded_at' => now()])->save();
        }

        return redirect()
            ->route('bank-reconciliation.index', ['period_id' => $period->id])
            ->with('success', $successMessage)
            ->with('warning', $warningMessage);
    }

    public function statementDocument(BankReconciliation $period)
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless(filled($period->statement_document_path), 404);
        $storage = Storage::disk('local');
        abort_unless($storage->exists($period->statement_document_path), 404);
        $download = request()->boolean('download');
        $filename = addslashes($period->statement_document_original_name ?: 'bank-statement');

        return $storage->response(
            $period->statement_document_path,
            $filename,
            $download ? ['Content-Disposition' => 'attachment; filename="'.$filename.'"'] : ['Content-Disposition' => 'inline']
        );
    }

    public function storeManualStatementTransaction(RecordManualBankStatementTransactionRequest $request, BankReconciliation $period, ReconciliationPeriodGuard $periodGuard): RedirectResponse
    {
        abort_unless($period->isDraft() && $period->statement_source === 'scanned', 403);
        $data = $request->validated();
        $periodGuard->assertMutableDate($data['transaction_date']);
        abort_unless(\Carbon\Carbon::parse($data['transaction_date'])->betweenIncluded($period->period_start, $period->period_end), 422);

        DB::transaction(function () use ($data, $request, $period): void {
            // FormRequest uniqueness validation covers the normal path. Recheck
            // under a lock so concurrent submissions cannot create two statement
            // rows with the same identifier.
            if (BankLedgerEntry::query()->where('statement_id', $data['statement_id'])->lockForUpdate()->exists()) {
                throw ValidationException::withMessages(['statement_id' => 'This statement transaction has already been recorded.']);
            }

            // Cashbook deposits already own an authoritative bank-ledger row.
            // When a scanned statement identifies that exact incoming deposit,
            // update and reconcile that row in place instead of creating a
            // duplicate financial transaction.
            if ($data['transaction_type'] === 'deposit') {
                $cashbookDeposit = CashbookBankDeposit::query()
                    ->where('bank_account', $period->bank_account)
                    ->whereDate('deposit_date', $data['transaction_date'])
                    ->where('amount', (float) $data['amount'])
                    ->where('reference_number', $data['reference_number'] ?? null)
                    ->lockForUpdate()
                    ->first();
                $cashbookLedger = $cashbookDeposit?->bankLedgerEntry()->lockForUpdate()->first();

                if ($cashbookLedger && \Illuminate\Support\Str::startsWith((string) $cashbookLedger->statement_id, 'CASHBOOK-DEPOSIT-')) {
                    $cashbookLedger->forceFill([
                        'statement_id' => $data['statement_id'],
                        'description' => $data['description'],
                        'reference_number' => $data['reference_number'] ?? $cashbookLedger->reference_number,
                        'status' => 'reconciled',
                        'reconciled_by' => $request->user()->id,
                        'reconciled_at' => now(),
                        'matched_at' => now(),
                    ])->save();

                    SecurityActivityEvent::query()->create([
                        'actor_id' => $request->user()->id,
                        'action' => 'bank_manual_statement_matched_cashbook_deposit',
                        'summary' => "{$request->user()->name} matched a manually encoded statement deposit to Cashbook deposit #{$cashbookDeposit->id}.",
                        'metadata' => [
                            'bank_ledger_entry_id' => $cashbookLedger->id,
                            'cashbook_bank_deposit_id' => $cashbookDeposit->id,
                            'period_id' => $period->id,
                            'statement_id' => $data['statement_id'],
                            'amount' => $cashbookLedger->amount,
                        ],
                        'occurred_at' => now(),
                    ]);

                    return;
                }
            }

            $duplicateQuery = BankLedgerEntry::query()
                ->where('transaction_type', $data['transaction_type'])
                ->whereDate('transaction_date', $data['transaction_date'])
                ->where('amount', (float) $data['amount']);
            $duplicate = filled($data['reference_number'] ?? null)
                ? $duplicateQuery->where('reference_number', $data['reference_number'])->lockForUpdate()->first()
                : $duplicateQuery->where('description', $data['description'])->lockForUpdate()->first();
            if ($duplicate) {
                throw ValidationException::withMessages(['statement_id' => 'A statement transaction with the same type, date, amount, and reference already exists.']);
            }

            $entry = BankLedgerEntry::query()->create([
                'statement_id' => $data['statement_id'],
                'transaction_date' => $data['transaction_date'],
                'transaction_type' => $data['transaction_type'],
                'description' => $data['description'],
                'reference_number' => $data['reference_number'] ?? null,
                'amount' => $data['amount'],
                'bank_account' => $period->bank_account,
                'status' => $data['transaction_type'] === 'withdrawal' ? 'unreconciled' : 'unmatched',
            ]);

            if ($data['transaction_type'] === 'withdrawal' && $request->hasFile('supporting_document')) {
                $document = $request->file('supporting_document');
                $entry->forceFill([
                    'supporting_document_path' => $document->store('bank-reconciliation/withdrawals/'.$entry->id, 'local'),
                    'supporting_document_original_name' => $document->getClientOriginalName(),
                    'supporting_document_mime_type' => $document->getMimeType(),
                    'supporting_document_size' => $document->getSize(),
                ])->save();
            }

            SecurityActivityEvent::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'bank_manual_transaction_recorded',
                'summary' => "{$request->user()->name} recorded a manual bank {$entry->transaction_type} for reconciliation.",
                'metadata' => [
                    'bank_ledger_entry_id' => $entry->id,
                    'period_id' => $period->id,
                    'transaction_type' => $entry->transaction_type,
                    'supporting_document' => $entry->supporting_document_original_name,
                ],
                'occurred_at' => now(),
            ]);
        });

        return back()->with('success', 'Manual bank statement transaction recorded for matching review.');
    }

    public function submitPeriod(BankReconciliation $period, ReconciliationApprovalService $approvals): RedirectResponse
    {
        Gate::authorize('submit', $period);
        $approvals->submit($period, request()->user());
        return back()->with('success', 'Reconciliation period submitted for independent review.');
    }

    public function updatePeriod(UpdateReconciliationPeriodRequest $request, BankReconciliation $period, ReconciliationPeriodService $periods): RedirectResponse
    {
        Gate::authorize('update', $period);
        $periods->updateBalances($period, $request->validated());
        return back()->with('success', 'Draft reconciliation balances updated and recalculated.');
    }

    public function approvePeriod(BankReconciliation $period, ReconciliationApprovalService $approvals): RedirectResponse
    {
        Gate::authorize('approve', $period);
        $approvals->approve($period, request()->user());
        return back()->with('success', 'Reconciliation period approved and locked.');
    }

    public function rejectPeriod(ReconciliationCorrectionRequest $request, BankReconciliation $period, ReconciliationApprovalService $approvals): RedirectResponse
    {
        Gate::authorize('reject', $period);
        $approvals->reject($period, $request->user(), $request->validated('reason'));
        return back()->with('success', 'Reconciliation period returned for correction.');
    }

    public function reopenPeriod(ReconciliationCorrectionRequest $request, BankReconciliation $period, ReconciliationApprovalService $approvals): RedirectResponse
    {
        Gate::authorize('reopen', $period);
        $approvals->reopen($period, $request->user(), $request->validated('reason'));
        return back()->with('success', 'Reconciliation period reopened under an audited correction workflow.');
    }

    public function createDiscrepancy(CreateReconciliationDiscrepancyRequest $request, BankReconciliation $period, ReconciliationDiscrepancyService $discrepancies): RedirectResponse
    {
        $data = $request->validated();
        $data['custom_type'] = $data['type'] === 'other' ? trim((string) ($data['custom_type'] ?? '')) : null;
        $data['reported_by'] = $request->user()->id;
        abort_unless((int) $period->workspace_id === (int) app(WorkspaceContext::class)->requireId(), 404);
        if (! empty($data['bank_ledger_entry_id'])) {
            $entry = BankLedgerEntry::query()->whereKey($data['bank_ledger_entry_id'])->firstOrFail();
            abort_unless($entry->workspace_id === $period->workspace_id && $entry->transaction_date?->between($period->period_start, $period->period_end), 422);
            if ($entry->status === 'reconciled') {
                throw ValidationException::withMessages(['bank_ledger_entry_id' => 'A reconciled bank transaction cannot receive a new discrepancy report.']);
            }
        }
        if (! empty($data['system_record_type']) && ! empty($data['system_record_id'])) {
            $record = $data['system_record_type'] === 'contribution'
                ? Contribution::query()->findOrFail($data['system_record_id'])
                : CashDisbursement::query()->findOrFail($data['system_record_id']);
            abort_unless($record->workspace_id === $period->workspace_id, 422);
        }
        unset($data['supporting_evidence']);
        $data['adjustment_amount'] = $data['classification'] === 'accounting_adjustment'
            ? (float) ($data['adjustment_amount'] ?? 0)
            : 0;
        $data['carry_forward'] = $data['classification'] === 'timing_difference' && $request->boolean('carry_forward');
        $discrepancies->create($period, $data, $request->user(), $request->file('supporting_evidence'));

        return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id])->with('success', 'Unmatched record reported for investigation.');
    }

    public function updateDiscrepancy(CreateReconciliationDiscrepancyRequest $request, BankReconciliation $period, ReconciliationDiscrepancy $discrepancy, ReconciliationDiscrepancyService $discrepancies): RedirectResponse
    {
        abort_unless((int) $period->workspace_id === (int) app(WorkspaceContext::class)->requireId(), 404);
        $data = $request->validated();
        $data['custom_type'] = $data['type'] === 'other' ? trim((string) ($data['custom_type'] ?? '')) : null;
        $data['adjustment_amount'] = $data['classification'] === 'accounting_adjustment' ? (float) ($data['adjustment_amount'] ?? 0) : 0;
        $data['carry_forward'] = $data['classification'] === 'timing_difference' && $request->boolean('carry_forward');
        unset($data['supporting_evidence'], $data['bank_ledger_entry_id'], $data['system_record_type'], $data['system_record_id']);
        $discrepancies->update($period, $discrepancy, $data, $request->user(), $request->file('supporting_evidence'));
        return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id, 'section' => 'discrepancies'])->with('success', 'Discrepancy report updated and resubmitted for Admin review.');
    }

    public function reviewDiscrepancy(ReviewReconciliationDiscrepancyRequest $request, BankReconciliation $period, ReconciliationDiscrepancy $discrepancy, string $decision, ReconciliationDiscrepancyService $discrepancies): RedirectResponse
    {
        Gate::authorize('reviewDiscrepancy', $period);
        abort_unless((int) $period->workspace_id === (int) app(WorkspaceContext::class)->requireId(), 404);

        $discrepancies->review($period, $discrepancy, $decision, $request->validated('note'), $request->user());

        if ($request->validated('return_to') === 'pending_discrepancies') {
            return redirect()->route('bank-reconciliation.discrepancies.pending')
                ->with('success', $decision === 'accepted' ? 'Discrepancy explanation accepted.' : 'Correction requested from Staff.');
        }

        return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id])
            ->with('success', $decision === 'accepted' ? 'Discrepancy explanation accepted for Admin review.' : 'Correction requested from Staff for this discrepancy.');
    }

    public function resolveDiscrepancy(ResolveReconciliationDiscrepancyRequest $request, BankReconciliation $period, ReconciliationDiscrepancy $discrepancy, ReconciliationDiscrepancyService $discrepancies): RedirectResponse
    {
        Gate::authorize('resolveDiscrepancy', $period);
        abort_unless((int) $period->workspace_id === (int) app(WorkspaceContext::class)->requireId(), 404);
        $discrepancies->resolve($period, $discrepancy, $request->validated('resolution_explanation'), null, $request->user(), $request->file('resolution_evidence'));
        return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id])->with('success', 'Discrepancy resolution saved.');
    }

    public function discrepancyResolutionEvidence(BankReconciliation $period, ReconciliationDiscrepancy $discrepancy)
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless((int) $period->workspace_id === (int) app(WorkspaceContext::class)->requireId(), 404);
        abort_unless((int) $discrepancy->bank_reconciliation_id === (int) $period->id && filled($discrepancy->resolution_evidence_path), 404);
        $storage = Storage::disk('local');
        abort_unless($storage->exists($discrepancy->resolution_evidence_path), 404);
        return $storage->response($discrepancy->resolution_evidence_path);
    }

    public function discrepancyEvidence(BankReconciliation $period, ReconciliationDiscrepancy $discrepancy)
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless((int) $discrepancy->bank_reconciliation_id === (int) $period->id && filled($discrepancy->evidence_path), 404);
        $storage = Storage::disk(config('filesystems.default'));
        abort_unless($storage->exists($discrepancy->evidence_path), 404);

        return $storage->response($discrepancy->evidence_path);
    }

    public function withdrawalDetails(BankLedgerEntry $withdrawal): View
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);

        abort_unless($withdrawal->isWithdrawal(), 404);
        abort_unless((int) $withdrawal->workspace_id === (int) app(WorkspaceContext::class)->requireId(), 404);

        $withdrawal->load([
            'matchedDisbursements',
            'reconciler:id,first_name,last_name,name',
        ]);

        return view('bank-reconciliation.withdrawal-details', [
            'withdrawal' => $withdrawal,
            'matchedTotal' => $withdrawal->matchedDisbursements->sum(fn ($disbursement) => (float) $disbursement->amount),
        ]);
    }

    public function withdrawalDocument(BankLedgerEntry $withdrawal)
    {
        Gate::authorize('viewAny', BankLedgerEntry::class);
        abort_unless($withdrawal->isWithdrawal(), 404);
        abort_unless((int) $withdrawal->workspace_id === (int) app(WorkspaceContext::class)->requireId(), 404);
        abort_unless(filled($withdrawal->supporting_document_path), 404);

        $storage = Storage::disk('local');
        abort_unless($storage->exists($withdrawal->supporting_document_path), 404);
        $filename = addslashes($withdrawal->supporting_document_original_name ?: 'withdrawal-supporting-document');
        $download = request()->boolean('download');

        return $storage->response(
            $withdrawal->supporting_document_path,
            $filename,
            ['Content-Disposition' => ($download ? 'attachment' : 'inline').'; filename="'.$filename.'"'],
        );
    }

    public function import(ImportBankStatementRequest $request, ImportBankStatement $importer): RedirectResponse
    {
        $period = $request->integer('period_id')
            ? BankReconciliation::query()->findOrFail($request->integer('period_id'))
            : null;
        if ($period !== null && $request->boolean('replace_statement')) {
            return $this->replaceDraftStatement($request, $period, $importer);
        }
        if ($period !== null) {
            abort_unless($period->isDraft(), 403);

            if ($this->statementAlreadyImported($period)) {
                throw ValidationException::withMessages([
                    'statement' => 'A bank statement has already been imported for this reconciliation period.',
                ]);
            }
        }
        try {
            $count = $importer->handle($request->file('statement'), $request->user(), $period);
        } catch (DuplicateBankTransactionsException $exception) {
            $this->recordDuplicateImportAudit($request->user(), $period, $exception);
            $returningToWithdrawals = $request->input('return_tab') === 'outgoing';
            $routeParameters = $returningToWithdrawals && $period !== null ? ['tab' => 'outgoing'] : [];
            if ($period !== null) {
                $routeParameters['period_id'] = $period->id;
            }

            return redirect()->route($period !== null ? 'bank-reconciliation.index' : ($returningToWithdrawals ? 'bank-reconciliation.withdrawals' : 'bank-reconciliation.reconciliation'), $routeParameters)
                ->withErrors($exception->errors())
                ->with('bank_import_results', [
                    'rows_submitted' => $exception->rowsSubmitted,
                    'duplicates_detected' => count($exception->duplicates),
                    'records_imported' => 0,
                    'duplicates' => $exception->duplicates,
                ]);
        }
        if ($period !== null) {
            $statement = $request->file('statement');
            $path = $statement->store('bank-reconciliations/'.$period->id.'/statements', 'local');
            $period->forceFill([
                'statement_source' => strtolower($statement->getClientOriginalExtension()) === 'pdf' ? 'scanned' : 'digital',
                'statement_document_path' => $path,
                'statement_document_original_name' => $statement->getClientOriginalName(),
                'statement_document_mime_type' => $statement->getMimeType(),
                'statement_document_size' => $statement->getSize(),
                'statement_document_uploaded_by' => $request->user()->id,
                'statement_document_uploaded_at' => now(),
            ])->save();
        }
        $returningToWithdrawals = $request->input('return_tab') === 'outgoing';
        $routeParameters = $returningToWithdrawals && $period !== null
            ? ['tab' => 'outgoing']
            : [];
        if ($period !== null) {
            $routeParameters['period_id'] = $period->id;
        }

        $result = $importer->result();
        $successMessage = "{$count} bank transaction(s) imported successfully.";
        $warningMessage = null;
        if (strtolower($request->file('statement')->getClientOriginalExtension()) === 'pdf' && $count === 0) {
            $successMessage = 'The PDF was stored successfully for preview.';
            $warningMessage = ! $result['pdf_text_extracted']
                ? 'No selectable text was found in the PDF. Use + Add Statement Transaction to encode the reviewed rows manually; no OCR transaction rows were created.'
                : 'No transaction rows could be parsed from the PDF. Use + Add Statement Transaction to encode the reviewed rows manually.';
        }

        $response = redirect()
            ->route($period !== null ? 'bank-reconciliation.index' : ($returningToWithdrawals ? 'bank-reconciliation.withdrawals' : 'bank-reconciliation.reconciliation'), $routeParameters)
            ->with('success', $successMessage);
        if ($warningMessage !== null) {
            $response->with('warning', $warningMessage);
        }

        return $response;
    }

    private function replaceDraftStatement(ImportBankStatementRequest $request, BankReconciliation $period, ImportBankStatement $importer): RedirectResponse
    {
        abort_unless($period->isDraft(), 403);
        abort_unless(filled($period->statement_document_path), 422);

        $statement = $request->file('statement');
        $oldPath = $period->statement_document_path;
        $oldOriginalName = $period->statement_document_original_name;
        $newPath = null;
        $removedEvidencePaths = [];

        try {
            [$count, $result] = DB::transaction(function () use ($request, $period, $importer, $statement, $oldPath, $oldOriginalName, &$newPath, &$removedEvidencePaths): array {
                $rows = BankLedgerEntry::query()
                    ->forBankAccount($period->bank_account)
                    ->whereBetween('transaction_date', [$period->period_start, $period->period_end])
                    ->whereNotNull('statement_id')
                    ->where('statement_id', 'not like', 'CASHBOOK-DEPOSIT-%')
                    ->where('statement_id', 'not like', 'CHEQUE-CLEARANCE-%')
                    ->whereIn('status', ['unmatched', 'unreconciled'])
                    ->whereNull('matched_contribution_id')
                    ->whereDoesntHave('matchedDisbursements')
                    ->lockForUpdate()
                    ->get();

                $removedEvidencePaths = $rows->pluck('supporting_document_path')->filter()->values()->all();
                $removedCount = $rows->count();
                $rows->each->delete();

                $count = $importer->handle($statement, $request->user(), $period, true);
                $newPath = $statement->store('bank-reconciliations/'.$period->id.'/statements', 'local');
                $period->forceFill([
                    'statement_source' => strtolower($statement->getClientOriginalExtension()) === 'pdf' ? 'scanned' : 'digital',
                    'statement_document_path' => $newPath,
                    'statement_document_original_name' => $statement->getClientOriginalName(),
                    'statement_document_mime_type' => $statement->getMimeType(),
                    'statement_document_size' => $statement->getSize(),
                    'statement_document_uploaded_by' => $request->user()->id,
                    'statement_document_uploaded_at' => now(),
                ])->save();

                SecurityActivityEvent::query()->create([
                    'actor_id' => $request->user()->id,
                    'action' => 'bank_statement_replaced',
                    'summary' => "{$request->user()->name} replaced the draft bank statement for reconciliation period #{$period->id}.",
                    'metadata' => [
                        'period_id' => $period->id,
                        'previous_document_path' => $oldPath,
                        'previous_document_original_name' => $oldOriginalName,
                        'replacement_document_original_name' => $statement->getClientOriginalName(),
                        'cleared_unmatched_rows' => $removedCount,
                        'imported_count' => $count,
                    ],
                    'occurred_at' => now(),
                ]);

                return [$count, $importer->result()];
            });
        } catch (DuplicateBankTransactionsException $exception) {
            if ($newPath !== null) {
                Storage::disk('local')->delete($newPath);
            }
            $this->recordDuplicateImportAudit($request->user(), $period, $exception);

            return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id])
                ->withErrors($exception->errors())
                ->with('bank_import_results', [
                    'rows_submitted' => $exception->rowsSubmitted,
                    'duplicates_detected' => count($exception->duplicates),
                    'records_imported' => 0,
                    'duplicates' => $exception->duplicates,
                ]);
        } catch (ValidationException $exception) {
            if ($newPath !== null) {
                Storage::disk('local')->delete($newPath);
            }

            return redirect()->route('bank-reconciliation.index', ['period_id' => $period->id])
                ->withErrors($exception->errors())
                ->with('error', 'The replacement statement was not applied. The previous draft statement and imported rows were preserved.');
        } catch (\Throwable $exception) {
            if ($newPath !== null) {
                Storage::disk('local')->delete($newPath);
            }
            throw $exception;
        }

        if ($oldPath !== $newPath) {
            Storage::disk('local')->delete($oldPath);
        }
        foreach ($removedEvidencePaths as $path) {
            Storage::disk('local')->delete($path);
        }

        $result = $result ?? [];
        $successMessage = "Draft bank statement replaced. {$count} transaction(s) imported.";
        $warningMessage = null;
        if (strtolower($statement->getClientOriginalExtension()) === 'pdf' && $count === 0 && ! ($result['pdf_text_extracted'] ?? false)) {
            $successMessage = 'Draft bank statement replaced and stored for preview.';
            $warningMessage = 'No selectable text was found in the PDF. Use + Add Statement Transaction to encode the reviewed rows manually; no OCR transaction rows were created.';
        }

        $response = redirect()
            ->route('bank-reconciliation.index', ['period_id' => $period->id])
            ->with('success', $successMessage);
        if ($warningMessage !== null) {
            $response->with('warning', $warningMessage);
        }

        return $response;
    }

    private function statementAlreadyImported(BankReconciliation $period): bool
    {
        if (filled($period->statement_document_path)) {
            return true;
        }

        $hasImportEvent = \App\Models\SecurityActivityEvent::query()
            ->where('action', 'bank_statement_imported')
            ->whereJsonContains('metadata->period_id', $period->id)
            ->exists();

        if ($hasImportEvent) {
            return true;
        }

        return BankLedgerEntry::query()
            ->forBankAccount($period->bank_account)
            ->whereNotNull('statement_id')
            ->where('statement_id', 'not like', 'CASHBOOK-DEPOSIT-%')
            ->where('statement_id', 'not like', 'CHEQUE-CLEARANCE-%')
            ->whereBetween('transaction_date', [
                $period->period_start->toDateString(),
                $period->period_end->toDateString(),
            ])
            ->exists();
    }

    private function recordDuplicateImportAudit($user, ?BankReconciliation $period, DuplicateBankTransactionsException $exception): void
    {
        SecurityActivityEvent::query()->create([
            'actor_id' => $user->id,
            'action' => 'bank_statement_import_rejected_duplicates',
            'summary' => "{$user->name} rejected a bank statement import because duplicate transactions were detected.",
            'metadata' => [
                'rows_submitted' => $exception->rowsSubmitted,
                'duplicates_detected' => count($exception->duplicates),
                'period_id' => $period?->id,
                'duplicates' => $exception->duplicates,
            ],
            'occurred_at' => now(),
        ]);
    }

    public function storeWithdrawal(StoreBankWithdrawalRequest $request, ReconciliationPeriodGuard $periodGuard): RedirectResponse
    {
        $data = $request->validated();
        $periodGuard->assertMutableDate($data['transaction_date']);

        DB::transaction(function () use ($data, $request): void {
            $entry = BankLedgerEntry::query()->create([
                'bank_account' => $data['bank_account'] ?? config('bank_reconciliation.bank_accounts.0'),
                'statement_id' => $this->withdrawalStatementId($data),
                'description' => $data['description'],
                'reference_number' => $data['reference_number'],
                'amount' => $data['amount'],
                'transaction_date' => $data['transaction_date'],
                'transaction_type' => 'withdrawal',
                'status' => 'unreconciled',
            ]);

            if ($request->hasFile('supporting_document')) {
                $document = $request->file('supporting_document');
                $entry->forceFill([
                    'supporting_document_path' => $document->store('bank-reconciliation/withdrawals/'.$entry->id, 'local'),
                    'supporting_document_original_name' => $document->getClientOriginalName(),
                    'supporting_document_mime_type' => $document->getMimeType(),
                    'supporting_document_size' => $document->getSize(),
                ])->save();
            }

            SecurityActivityEvent::query()->create([
                'actor_id' => $request->user()->id,
                'action' => 'bank_withdrawal_recorded',
                'summary' => "{$request->user()->name} recorded a bank withdrawal for review.",
                'metadata' => [
                    'bank_ledger_entry_id' => $entry->id,
                    'reference_number' => $entry->reference_number,
                    'amount' => $entry->amount,
                    'transaction_date' => $entry->transaction_date?->toDateString(),
                    'supporting_document' => $entry->supporting_document_original_name,
                ],
                'occurred_at' => now(),
            ]);
        });

        return redirect()
            ->route('bank-reconciliation.index', ['tab' => 'outgoing'])
            ->with('success', 'Bank withdrawal entry recorded for review.');
    }

    public function storeWithdrawalMatches(StoreWithdrawalDisbursementMatchRequest $request, BankLedgerEntry $withdrawal, MatchWithdrawalDisbursements $matcher): RedirectResponse
    {
        Gate::authorize('matchWithdrawal', $withdrawal);
        $matcher->handle($withdrawal, $request->disbursementIds(), $request->user(), $request->validated('discrepancy_reason'));

        return redirect()
            ->route('bank-reconciliation.withdrawals')
            ->with('success', 'Withdrawal match selection updated.');
    }

    public function rejectWithdrawalSuggestion(RejectWithdrawalSuggestionRequest $request, BankLedgerEntry $withdrawal): RedirectResponse
    {
        $id = (int) $request->validated('cash_disbursement_id');
        BankMatchSuggestion::query()->updateOrCreate(
            ['bank_ledger_entry_id' => $withdrawal->id, 'cash_disbursement_id' => $id],
            ['status' => 'rejected', 'score' => 0, 'match_reasons' => [], 'reviewed_by' => $request->user()->id, 'reviewed_at' => now()],
        );

        \App\Models\SecurityActivityEvent::query()->create([
            'actor_id' => $request->user()->id,
            'action' => 'bank_reconciliation_suggestion_rejected',
            'summary' => "{$request->user()->name} rejected a suggested fund-request match for bank ledger entry #{$withdrawal->id}.",
            'metadata' => ['bank_ledger_entry_id' => $withdrawal->id, 'cash_disbursement_id' => $id],
            'occurred_at' => now(),
        ]);

        return back()->with('success', 'Suggestion rejected. The bank transaction remains unreconciled.');
    }

    public function finalizeWithdrawal(StoreWithdrawalDisbursementMatchRequest $request, BankLedgerEntry $withdrawal, MatchWithdrawalDisbursements $matcher): RedirectResponse
    {
        Gate::authorize('matchWithdrawal', $withdrawal);
        $matcher->handle($withdrawal, $request->disbursementIds(), $request->user(), $request->validated('discrepancy_reason'), true);

        return redirect()
            ->route('bank-reconciliation.index', ['tab' => 'outgoing'])
            ->with('success', 'Match confirmed successfully. The bank transaction and disbursement records were updated.');
    }

    public function reconcile(ReconcileLedgerEntryRequest $request, ReconcileLedgerEntry $reconciler): RedirectResponse|\Illuminate\Http\JsonResponse
    {
        $data = $request->validated();

        $entry = BankLedgerEntry::findOrFail($data['bank_ledger_entry_id']);
        if (filled($data['cashbook_bank_deposit_id'] ?? null)) {
            $reconciler->handleCashbookDeposit(
                $entry,
                CashbookBankDeposit::findOrFail($data['cashbook_bank_deposit_id']),
                $request->user(),
            );
        } else {
            $reconciler->handle($entry, Contribution::findOrFail($data['contribution_id']), $request->user());
        }

        if ($request->expectsJson()) {
            return response()->json(['status' => 'matched']);
        }

        return redirect()
            ->route('bank-reconciliation.reconciliation')
            ->with('success', 'Match confirmed successfully. The bank transaction and system record were updated.');
    }

    private function withdrawalStatementId(array $data): string
    {
        return 'withdrawal-'.sha1(implode('|', [
            $data['transaction_date'],
            $data['reference_number'],
            number_format((float) $data['amount'], 2, '.', ''),
        ]));
    }
}
