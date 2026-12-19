@extends('layouts.app')
@section('title', 'Bank Reconciliation | '.config('dashboard.barangay_name'))
@section('page-title', 'Reconciliation Details')
@section('page-subtitle', 'Review, match, and complete the selected bank reconciliation period.')
@section('content')
@php
    $bankTransactions = isset($latestReconciliationPeriod) && $latestReconciliationPeriod && isset($boardBankTransactions)
        ? collect($boardBankTransactions)->sortByDesc('transaction_date')->values()
        : collect()->concat($ledgerEntries)->concat($withdrawals)->concat($history)->concat($withdrawalHistory)->unique('id')->sortByDesc('transaction_date')->values();
    $statementDates = $bankTransactions
        ->filter(fn ($entry) => filled($entry->statement_id) && $entry->transaction_date !== null)
        ->pluck('transaction_date')
        ->map(fn ($date) => $date->format('Y-m-d'))
        ->sort()
        ->values();
    $suggestedPeriodStart = $statementDates->first();
    $suggestedPeriodEnd = $statementDates->last();
    $discrepancyValidationFailed = $errors->hasAny(['type', 'custom_type', 'classification', 'amount', 'explanation', 'evidence_reference', 'resolution_status', 'adjustment_amount', 'carry_forward']);
    $withdrawalValidationId = old('withdrawal_id');
    $suggestionValidationId = old('suggestion_withdrawal_id');
    $withdrawalValidationMessage = collect(['withdrawal', 'period', 'finalize', 'disbursement_ids', 'discrepancy_reason', 'cash_disbursement_id'])
        ->map(fn ($key) => $errors->first($key))
        ->first(fn ($message) => filled($message));
    $activePeriod = $latestReconciliationPeriod;
    $isAdmin = auth()->user()->hasRole('admin');
    $canReviewDiscrepancies = $latestReconciliationPeriod
        && auth()->user()->can('reviewDiscrepancy', $latestReconciliationPeriod);
    // Matching (checkboxes, Confirm Match, Upload Statement) is Staff's job while a period
    // is Draft. Once Admin is reviewing a submitted period, or the period is approved/locked
    // for anyone, there is nothing left to match -- the board becomes read-only.
    $canMatchTransactions = $activePeriod !== null && ! $activePeriod->isApproved() && ! ($isAdmin && $activePeriod->isReadyForReview());
    $periodTransactionEntries = $activePeriod
        ? $bankTransactions->filter(fn ($entry) => $entry->transaction_date && $entry->transaction_date->betweenIncluded($activePeriod->period_start, $activePeriod->period_end))
        : collect();
    $reportForEntry = function ($entry) use ($activePeriod) {
        return ($entry->discrepancies ?? collect())
            ->filter(fn ($report) => ! $activePeriod || (int) $report->bank_reconciliation_id === (int) $activePeriod->id)
            ->sortByDesc('id')
            ->first();
    };
    $needsMatching = function ($entry) use ($activePeriod, $reportForEntry): bool {
        if (! in_array($entry->status, ['unmatched', 'unreconciled'], true)) return false;
        // A reported discrepancy is already represented in the Discrepancies
        // tab and must not be offered again as a new matching/reporting task.
        if ($reportForEntry($entry)) return false;
        return true;
    };
    $unmatchedPeriodTransactionCount = $periodTransactionEntries->filter($needsMatching)->count();
    $periodTransactionCount = $periodTransactionEntries->count();
    $unmatchedCashbookDepositCount = collect($boardCashbookDeposits ?? [])->filter(fn ($deposit) => $deposit->bankLedgerEntry?->status !== 'reconciled')->count();
    // Submission's "is matching done" gate must run the EXACT same query
    // ReconciliationApprovalService::validateForApproval() runs (not the possibly
    // feed-limited $periodTransactionEntries above) so the button and the backend
    // validator can never disagree. A bank row blocks submission only if it's still
    // unmatched/unreconciled AND has no discrepancy report that is itself
    // submission-safe (BankLedgerEntry::blocksSubmission() mirrors
    // ReconciliationDiscrepancy::blocksSubmission()). Final approval still requires
    // every bank movement to be genuinely matched, regardless of this.
    $unmatchedBlockingSubmissionCount = $activePeriod
        ? \App\Models\BankLedgerEntry::query()->forBankAccount($activePeriod->bank_account)
            ->whereDate('transaction_date', '>=', $activePeriod->period_start->toDateString())
            ->whereDate('transaction_date', '<=', $activePeriod->period_end->toDateString())
            ->whereIn('status', ['unmatched', 'unreconciled'])
            ->with('discrepancies')
            ->get()
            ->filter(fn ($entry) => $entry->blocksSubmission())
            ->count()
        : 0;
    // Keep the strict final-approval state separate from the Staff submission state.
    // Admin-accepted reports no longer represent a required Staff action, even if an
    // unresolved timing item still needs strict clearance before final approval.
    $blockingDiscrepancies = $activePeriod?->discrepancies->filter(fn ($report) => $report->needsFurtherAction()) ?? collect();
    $unresolvedDiscrepancyCount = $blockingDiscrepancies->count();
    $blockingReasons = $blockingDiscrepancies->countBy(fn ($report) => $report->remainingActionReason());
    $pendingAdminReviewCount = $blockingReasons->get('pending_review', 0);
    $correctionRequiredCount = $blockingReasons->get('correction_required', 0);
    $missingEvidenceCount = $blockingReasons->get('missing_evidence', 0);
    $ineligibleTypeCount = $blockingReasons->get('ineligible_type', 0);
    $notFlaggedCarryForwardCount = $blockingReasons->get('not_flagged_carry_forward', 0);
    $needsResolutionCount = $blockingReasons->get('needs_resolution', 0);
    $carryForwardReadyCount = ($activePeriod?->discrepancies->where('resolution_status', 'unresolved')->count() ?? 0) - $unresolvedDiscrepancyCount;
    // Submission uses a looser gate than final approval: a discrepancy that Admin has
    // already reviewed and accepted does not block Submit. Final approval still enforces
    // the strict needsFurtherAction() rule in ReconciliationApprovalService.
    $submissionBlockingDiscrepancies = $activePeriod?->discrepancies->filter(fn ($report) => $report->blocksSubmission()) ?? collect();
    $submissionBlockingCount = $submissionBlockingDiscrepancies->count();
    $adminAcceptedAwaitingFinalizationCount = $unresolvedDiscrepancyCount - $submissionBlockingCount;
    // Admin-accepted reports no longer block Staff submission, even when an
    // unresolved timing item still requires strict final-approval clearance.
    $step3BlockingCount = $submissionBlockingCount;
    $periodDifference = $activePeriod?->reconciliation_difference;
    $periodBalancesReady = $activePeriod !== null && $activePeriod->bank_ending_balance !== null && $periodDifference !== null && abs((float) $periodDifference) < 0.005;
    $annexDiscrepancies = $activePeriod?->discrepancies ?? collect();
    $annexDepositsInTransit = (float) $annexDiscrepancies->where('classification', 'timing_difference')->where('resolution_status', 'unresolved')->whereIn('type', ['deposit_in_transit', 'cash_not_deposited'])->sum('amount');
    $annexOutstandingChecks = (float) $annexDiscrepancies->where('classification', 'timing_difference')->where('resolution_status', 'unresolved')->where('type', 'outstanding_check')->sum('amount');
    $annexCreditMemos = (float) $annexDiscrepancies->where('classification', 'accounting_adjustment')->whereIn('resolution_status', ['resolved', 'accounted'])->where('type', 'interest')->sum(fn ($item) => abs((float) ($item->adjustment_amount ?? $item->amount)));
    $annexDebitMemos = (float) $annexDiscrepancies->where('classification', 'accounting_adjustment')->whereIn('resolution_status', ['resolved', 'accounted'])->where('type', 'bank_charge')->sum(fn ($item) => abs((float) ($item->adjustment_amount ?? $item->amount)));
    $annexBankUnadjusted = $activePeriod?->bank_ending_balance === null ? null : (float) $activePeriod->bank_ending_balance;
    $annexBookUnadjusted = $activePeriod?->adjusted_book_balance === null ? null : (float) $activePeriod->adjusted_book_balance - (float) ($activePeriod->accounting_adjustment ?? 0);
    $annexBankAdjusted = $activePeriod?->adjusted_bank_balance;
    $annexBookAdjusted = $activePeriod?->adjusted_book_balance;
    $periodSubmitReady = $periodBalancesReady && $unmatchedBlockingSubmissionCount === 0 && $submissionBlockingCount === 0;
    $approvedIntegrityEntries = $activePeriod?->isApproved()
        ? $periodTransactionEntries->filter(fn ($entry) => in_array($entry->status, ['unmatched', 'unreconciled'], true) && $entry->blocksApproval())
        : collect();
    $approvedIntegrityDiscrepancies = $activePeriod?->isApproved()
        ? $activePeriod->discrepancies->filter(fn ($report) => $report->needsFurtherAction())
        : collect();
    $hasApprovedIntegrityWarning = $approvedIntegrityEntries->isNotEmpty() || $approvedIntegrityDiscrepancies->isNotEmpty();
    $bankDiscrepancyData = $bankTransactions->flatMap(fn ($entry) => ($entry->discrepancies ?? collect())->map(fn ($report) => [$entry->id => ['type' => $report->typeLabel(), 'explanation' => $report->explanation, 'amount' => 'PHP '.number_format((float) $report->amount, 2), 'evidence' => $report->evidence_reference ?: ($report->evidence_path ? 'Attached file' : 'Not provided'), 'reporter' => $report->reporter?->name ?: 'Not recorded', 'reviewer' => $report->adminReviewer?->name ?: 'Not reviewed', 'reviewed_at' => $report->admin_reviewed_at?->format('M d, Y h:i A') ?: 'Not reviewed', 'decision' => $report->admin_review_status === 'accepted' ? 'Accepted' : ($report->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending Review'), 'remarks' => $report->admin_review_note ?: 'No Admin remarks recorded.', 'resolution_status' => ucfirst((string) $report->resolution_status), 'resolution_explanation' => $report->resolution_explanation, 'resolution_evidence' => $report->resolution_evidence_path ? 'Attached resolution evidence' : null, 'resolution_evidence_url' => $report->resolution_evidence_path ? route('bank-reconciliation.discrepancies.resolution-evidence', [$report->bank_reconciliation_id, $report]) : null, 'resolved_by' => $report->resolver?->name ?: null, 'resolved_at' => $report->resolved_at?->format('M d, Y h:i A'), 'resolve_url' => route('bank-reconciliation.discrepancies.resolve', [$report->bank_reconciliation_id, $report])]]) )->collapse()->all();
    $rawBankDiscrepancyData = collect($bankDiscrepancyData)->values();
    $bankDiscrepancyData = [];
    $bankDiscrepancyPayloadIndex = 0;
    foreach ($bankTransactions as $entry) {
        $reports = $entry->discrepancies ?? collect();
        $selectedReport = $reports->first(fn ($report) => $report->resolution_status === 'resolved') ?: $reports->first(fn ($report) => $report->admin_review_status === 'correction_requested') ?: $reports->first(fn ($report) => $report->admin_review_status === 'accepted') ?: $reports->first();
        foreach ($reports as $report) {
            if ($selectedReport?->id === $report->id) {
                $bankDiscrepancyData[$entry->id] = $rawBankDiscrepancyData[$bankDiscrepancyPayloadIndex] ?? null;
            }
            $bankDiscrepancyPayloadIndex++;
        }
    }
    $boardBankRows = $boardBankTransactions->map(function ($entry) use ($needsMatching, $activePeriod, $reportForEntry) {
        $report = $reportForEntry($entry);
        $carriedForwardReport = ($entry->discrepancies ?? collect())->first(function ($item) use ($activePeriod, $entry) {
            return $activePeriod
                && (int) $item->bank_reconciliation_id === (int) $activePeriod->id
                && $item->classification === 'timing_difference'
                && $item->resolution_status === 'unresolved'
                && (bool) $item->carry_forward
                && in_array($item->type, ['outstanding_check', 'deposit_in_transit', 'cash_not_deposited'], true)
                && $entry->transaction_date?->lt($activePeriod->period_start);
        });
        $discrepancyStatus = ! $report ? null
            : ($report->resolution_status === 'resolved' ? 'Resolved'
                : ($report->admin_review_status === 'accepted' ? 'Accepted'
                    : ($report->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending Review')));
        return ['id' => $entry->id, 'type' => $entry->transaction_type === 'withdrawal' ? 'withdrawal' : 'deposit', 'date' => $entry->transaction_date?->toDateString(), 'description' => $entry->description, 'reference' => $entry->reference_number, 'amount' => (float) $entry->amount, 'status' => $entry->status === 'reconciled' ? 'matched' : $entry->status, 'discrepancyStatus' => $discrepancyStatus, 'needsMatching' => $needsMatching($entry), 'carriedForwardLabel' => $carriedForwardReport ? ($carriedForwardReport->type === 'outstanding_check' ? 'Carried forward · Outstanding Check' : 'Carried forward · Deposit in Transit') : null, 'matchUrl' => route('bank-reconciliation.reconcile'), 'outgoingFinalizeUrl' => route('bank-reconciliation.withdrawals.reconcile', $entry)];
    })->values();
    $systemDiscrepancyFor = function (string $type, int $id) use ($activePeriod) {
        $reports = $activePeriod?->discrepancies?->filter(fn ($report) => $report->system_record_type === $type && (int) $report->system_record_id === $id) ?? collect();
        $report = $reports->sortByDesc('id')->first();
        return $report ? ['id' => $report->id, 'status' => $report->resolution_status === 'resolved' ? 'Resolved' : ($report->admin_review_status === 'accepted' ? 'Accepted' : ($report->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending Review')), 'needsMatching' => false, 'data' => ['type' => $report->typeLabel(), 'explanation' => $report->explanation, 'amount' => 'PHP '.number_format((float) $report->amount, 2), 'evidence' => $report->evidence_reference ?: ($report->evidence_path ? 'Attached file' : 'Not provided'), 'reporter' => $report->reporter?->name ?: 'Not recorded', 'reviewer' => $report->adminReviewer?->name ?: 'Not reviewed', 'reviewed_at' => $report->admin_reviewed_at?->format('M d, Y h:i A') ?: 'Not reviewed', 'decision' => $report->admin_review_status === 'accepted' ? 'Accepted' : ($report->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending Review'), 'remarks' => $report->admin_review_note ?: 'No Admin remarks recorded.', 'resolution_status' => ucfirst((string) $report->resolution_status), 'resolution_explanation' => $report->resolution_explanation, 'resolution_evidence' => $report->resolution_evidence_path ? 'Attached resolution evidence' : null, 'resolution_evidence_url' => $report->resolution_evidence_path ? route('bank-reconciliation.discrepancies.resolution-evidence', [$report->bank_reconciliation_id, $report]) : null, 'resolved_by' => $report->resolver?->name ?: null, 'resolved_at' => $report->resolved_at?->format('M d, Y h:i A'), 'resolve_url' => route('bank-reconciliation.discrepancies.resolve', [$report->bank_reconciliation_id, $report])]] : null;
    };
    $unmatchedEligibleDonationCount = collect($boardContributions ?? [])->filter(fn ($receipt) => ! $receipt->ledgerEntry && ! $systemDiscrepancyFor('contribution', (int) $receipt->id))->count();
    $unmatchedEligibleDisbursementCount = collect($boardDisbursements ?? [])->filter(fn ($disbursement) => ! $disbursement->withdrawalMatch && ! $systemDiscrepancyFor('cash_disbursement', (int) $disbursement->id))->count();
    $matchingAttentionCount = $unmatchedPeriodTransactionCount + $unmatchedCashbookDepositCount + $unmatchedEligibleDonationCount + $unmatchedEligibleDisbursementCount;
    $defaultAllTransactions = $activePeriod?->isApproved() || $matchingAttentionCount === 0;
    $boardDepositRows = $boardContributions->map(function ($receipt) use ($systemDiscrepancyFor) { $discrepancy = $systemDiscrepancyFor('contribution', (int) $receipt->id); $matched = (bool) $receipt->ledgerEntry; return ['id' => $receipt->id, 'date' => $receipt->received_at?->toDateString(), 'label' => $receipt->donor?->full_name ?? 'Verified donation', 'detail' => $receipt->reference_number ?? 'Electronic cash donation', 'reference' => $receipt->reference_number, 'amount' => (float) $receipt->amount, 'status' => $matched ? 'matched' : 'verified', 'needsMatching' => ! $matched && ($discrepancy['needsMatching'] ?? true), 'discrepancy' => $discrepancy, 'statusLabel' => $matched ? 'Matched' : 'Eligible donation', 'selectable' => true]; })->concat($boardCashbookDeposits->map(function ($deposit) { $matched = $deposit->bankLedgerEntry?->status === 'reconciled'; return ['id' => 'cashbook-'.$deposit->id, 'date' => $deposit->deposit_date?->toDateString(), 'label' => $deposit->sourceContribution?->donor?->full_name ?? 'Cashbook deposit', 'detail' => 'Cashbook deposit · '.($deposit->reference_number ?: 'No reference'), 'reference' => $deposit->reference_number, 'amount' => (float) $deposit->amount, 'status' => $matched ? 'matched' : 'unmatched', 'needsMatching' => ! $matched, 'discrepancy' => null, 'statusLabel' => $matched ? 'Matched' : 'Unmatched', 'selectable' => true]; }))->values();
    $boardWithdrawalRows = $boardDisbursements->map(function ($request) use ($systemDiscrepancyFor) { $discrepancy = $systemDiscrepancyFor('cash_disbursement', (int) $request->id); $matched = (bool) $request->withdrawalMatch; return ['id' => $request->id, 'date' => $request->payment?->payment_date?->toDateString(), 'label' => $request->recipient ?? 'Approved fund request', 'detail' => $request->purpose, 'reference' => $request->payment?->reference_number ?? $request->supporting_reference, 'amount' => (float) ($request->payment?->amount ?? $request->amount), 'status' => $matched ? 'matched' : 'approved', 'needsMatching' => ! $matched && ($discrepancy['needsMatching'] ?? true), 'discrepancy' => $discrepancy]; })->values();
    $confirmedPeriodRows = $confirmedPeriods->map(fn ($period) => ['bank_account' => $period->bank_account ?: config('bank_reconciliation.bank_accounts.0'), 'period_end' => $period->period_end?->toDateString(), 'ending_balance' => (float) $period->bank_ending_balance])->values();
    $periodRows = $reconciliationPeriods->map(fn ($period) => ['id' => $period->id, 'bank_account' => $period->bank_account ?: config('bank_reconciliation.bank_accounts.0'), 'period_start' => $period->period_start?->toDateString(), 'period_end' => $period->period_end?->toDateString(), 'status' => $period->status])->values();
    $initialDetailsTab = $discrepancyValidationFailed ? 'discrepancies' : request()->get('section', request()->get('tab', 'transactions'));
    $selectedDiscrepancyIndex = request()->integer('discrepancy_id') && $latestReconciliationPeriod
        ? $latestReconciliationPeriod->discrepancies->search(fn ($report) => (int) $report->id === request()->integer('discrepancy_id'))
        : false;
@endphp
@if($activePeriod)
<template id="bank-period-workflow-template">
    <section data-bank-period-workflow class="space-y-4">
        <div class="rounded-xl border border-blue-200 bg-blue-50/60 p-4"><div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Active reconciliation period</p><h3 class="mt-1 text-lg font-bold text-slate-900">{{ $activePeriod->period_start?->format('M d, Y') }} – {{ $activePeriod->period_end?->format('M d, Y') }}</h3></div><span class="rounded-full bg-white px-3 py-1.5 text-xs font-semibold capitalize text-blue-800">{{ str_replace('_', ' ', $activePeriod->status) }}</span></div><p class="mt-2 text-sm text-slate-600">Complete each step using the real bank records. Submission remains protected by the server-side checks.</p></div>
        <nav aria-label="Reconciliation workflow steps" class="grid gap-2 sm:grid-cols-5" data-period-steps>
            @php $stepStates = [1 => ['Period', 'complete'], 2 => ['Match transactions', $unmatchedPeriodTransactionCount === 0 && $periodTransactionCount > 0 ? 'complete' : 'needs-action'], 3 => ['Resolve discrepancies', $step3BlockingCount === 0 ? 'complete' : 'needs-action'], 4 => ['Review balances', $periodBalancesReady ? 'complete' : 'needs-action'], 5 => ['Admin review', $activePeriod->isReadyForReview() || $activePeriod->isApproved() ? 'complete' : 'blocked']]; @endphp
            @foreach($stepStates as $number => [$label, $state])<button type="button" data-period-step="{{ $number }}" aria-controls="period-step-{{ $number }}" aria-selected="{{ $number === 1 ? 'true' : 'false' }}" class="period-step rounded-lg border p-2 text-left text-xs"><span class="flex items-center justify-between gap-2"><strong>{{ $number }}. {{ $label }}</strong><span class="period-step-status capitalize">{{ str_replace('-', ' ', $state) }}</span></span></button>@endforeach
        </nav>
        <div data-period-panels>
            <section data-coa-annex11-summary class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><div class="flex flex-wrap items-start justify-between gap-3"><div><p class="text-xs font-semibold uppercase tracking-wide text-blue-700">COA Annex 11 adjusted balance summary</p><h4 class="mt-1 text-base font-bold text-slate-900">Bank Statement Reconciliation</h4></div>@if($activePeriod && $activePeriod->isApproved())<details class="relative"><summary class="ui-button ui-button--secondary min-h-10 cursor-pointer list-none">Export BRS — COA Annex 11</summary><div class="absolute right-0 z-10 mt-2 w-52 rounded-lg border border-slate-200 bg-white p-1 shadow-lg"><a href="{{ route('reports.reconciliation.annex11', ['period_id' => $activePeriod->id]) }}" class="block rounded-md px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700">PDF — Official Annex 11</a><a href="{{ route('reports.reconciliation.annex11.csv', ['period_id' => $activePeriod->id]) }}" class="block rounded-md px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700">CSV — Annex 11 data</a></div></details>@endif</div><div class="mt-4 grid gap-4 lg:grid-cols-2"><div class="rounded-lg border border-slate-200 p-3"><h5 class="font-semibold text-slate-900">Bank Balance</h5><dl class="mt-2 space-y-1 text-sm"><div class="flex justify-between gap-3"><dt>Unadjusted Bank Balance</dt><dd class="font-semibold">{{ $annexBankUnadjusted === null ? 'Not entered' : '₱'.number_format($annexBankUnadjusted, 2) }}</dd></div><div class="flex justify-between gap-3"><dt>Add: Deposits in Transit</dt><dd class="font-semibold text-emerald-700">+₱{{ number_format($annexDepositsInTransit, 2) }}</dd></div><div class="flex justify-between gap-3"><dt>Less: Outstanding Checks</dt><dd class="font-semibold text-rose-700">−₱{{ number_format($annexOutstandingChecks, 2) }}</dd></div><div class="flex justify-between gap-3 border-t border-slate-200 pt-1"><dt class="font-semibold">Adjusted Bank Balance</dt><dd class="font-bold">{{ $annexBankAdjusted === null ? 'Not calculated' : '₱'.number_format((float) $annexBankAdjusted, 2) }}</dd></div></dl></div><div class="rounded-lg border border-slate-200 p-3"><h5 class="font-semibold text-slate-900">Book Balance</h5><dl class="mt-2 space-y-1 text-sm"><div class="flex justify-between gap-3"><dt>Unadjusted Book Balance</dt><dd class="font-semibold">{{ $annexBookUnadjusted === null ? 'Not calculated' : '₱'.number_format($annexBookUnadjusted, 2) }}</dd></div><div class="flex justify-between gap-3"><dt>Add: Unrecorded Credit Memos / Bank Interest</dt><dd class="font-semibold text-emerald-700">+₱{{ number_format($annexCreditMemos, 2) }}</dd></div><div class="flex justify-between gap-3"><dt>Less: Unrecorded Debit Memos / Bank Charges</dt><dd class="font-semibold text-rose-700">−₱{{ number_format($annexDebitMemos, 2) }}</dd></div><div class="flex justify-between gap-3 border-t border-slate-200 pt-1"><dt class="font-semibold">Adjusted Book Balance</dt><dd class="font-bold">{{ $annexBookAdjusted === null ? 'Not calculated' : '₱'.number_format((float) $annexBookAdjusted, 2) }}</dd></div></dl></div></div><div class="mt-4 rounded-lg border {{ $periodBalancesReady ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-900' }} p-3"><div class="flex justify-between gap-3"><span class="font-semibold">Final variance (Adjusted Bank − Adjusted Book)</span><strong>{{ $periodDifference === null ? 'Not calculated' : '₱'.number_format((float) $periodDifference, 2) }}</strong></div><p class="mt-1 text-xs">Posted Cashbook adjustments are already included in the adjusted book balance; timing items are shown only from the existing reconciliation discrepancy records.</p></div></section>
            <section id="period-step-1" data-period-panel="1" class="period-step-panel space-y-3"><h4 class="text-base font-bold text-slate-900">Step 1: Confirm the period</h4><p class="text-sm text-slate-600">This is the active period you are preparing. No action is needed here.</p><div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"><strong>Complete:</strong> The active period is selected.</div></section>
            <section id="period-step-2" data-period-panel="2" class="period-step-panel hidden space-y-3"><h4 class="text-base font-bold text-slate-900">Step 2: Match bank transactions</h4><div class="rounded-lg border {{ $unmatchedPeriodTransactionCount ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-emerald-200 bg-emerald-50 text-emerald-800' }} p-3 text-sm"><strong>{{ $unmatchedPeriodTransactionCount ? 'Needs action:' : 'Complete:' }}</strong> {{ $unmatchedPeriodTransactionCount ? $unmatchedPeriodTransactionCount.' bank transaction(s) still need matching.' : 'All '.$periodTransactionCount.' bank transaction(s) in this period are matched.' }}</div>@if($unmatchedPeriodTransactionCount)<button type="button" data-guided-action="match" class="primary-button">Match transactions</button>@else<p class="text-sm text-slate-600">If the table is empty, import the LANDBANK statement before continuing.</p>@endif</section>
            <section id="period-step-3" data-period-panel="3" class="period-step-panel hidden space-y-3"><h4 class="text-base font-bold text-slate-900">Step 3: Review discrepancies</h4><div class="rounded-lg border {{ $unresolvedDiscrepancyCount ? 'border-amber-200 bg-amber-50 text-amber-900' : 'border-emerald-200 bg-emerald-50 text-emerald-800' }} p-3 text-sm"><strong>{{ $unresolvedDiscrepancyCount ? 'Needs action:' : 'Complete:' }}</strong> {{ $unresolvedDiscrepancyCount ? $unresolvedDiscrepancyCount.' discrepancy(ies) still need further action.' : 'There are no discrepancies requiring further action.' }}</div>@if($unresolvedDiscrepancyCount)<ul class="space-y-1.5 rounded-lg border border-slate-200 bg-white p-3 text-sm text-slate-700">@if($pendingAdminReviewCount)<li><strong>{{ $pendingAdminReviewCount }}</strong> pending Admin review &mdash; no Staff action needed yet.</li>@endif @if($correctionRequiredCount)<li><strong>{{ $correctionRequiredCount }}</strong> returned for correction &mdash; update the report with the requested fix and it will go back to Admin for review.</li>@endif @if($missingEvidenceCount)<li><strong>{{ $missingEvidenceCount }}</strong> accepted but missing an evidence reference &mdash; add one so it can carry forward, or match the underlying bank transaction.</li>@endif @if($ineligibleTypeCount)<li><strong>{{ $ineligibleTypeCount }}</strong> accepted but not an eligible carry-forward type &mdash; match the underlying bank transaction, or open the report and use Resolve to document what was done.</li>@endif @if($notFlaggedCarryForwardCount)<li><strong>{{ $notFlaggedCarryForwardCount }}</strong> accepted but not marked to carry forward &mdash; update the report to flag it, or resolve it directly.</li>@endif @if($needsResolutionCount)<li><strong>{{ $needsResolutionCount }}</strong> accepted, still needs resolution &mdash; open the report and use Resolve to document what was done.</li>@endif</ul>@endif @if($carryForwardReadyCount)<div class="rounded-lg border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800"><strong>{{ $carryForwardReadyCount }}</strong> accepted timing difference(s) are properly documented and will carry forward automatically &mdash; no further action needed.</div>@endif @if($activePeriod->isDraft() || $activePeriod->isReadyForReview())<button type="button" data-period-discrepancies class="secondary-button">{{ $activePeriod->isReadyForReview() ? 'Review discrepancies' : ($unresolvedDiscrepancyCount ? 'Review discrepancies' : 'Open discrepancy manager') }}</button>@else<p class="text-sm text-slate-600">This period is locked; discrepancy changes require an authorized audited reopening.</p>@endif</section>
            <section id="period-step-4" data-period-panel="4" class="period-step-panel hidden space-y-3"><h4 class="text-base font-bold text-slate-900">Step 4: Review balances</h4><div class="grid gap-2 sm:grid-cols-2"><div class="rounded-lg border bg-slate-50 p-3"><p class="text-xs text-slate-500">Starting bank balance</p><p class="mt-1 font-bold">PHP {{ number_format((float) $activePeriod->opening_balance, 2) }}</p></div><div class="rounded-lg border bg-slate-50 p-3"><p class="text-xs text-slate-500">Remaining bank balance</p><p class="mt-1 font-bold">{{ $activePeriod->bank_ending_balance === null ? 'Not entered' : 'PHP '.number_format((float) $activePeriod->bank_ending_balance, 2) }}</p></div><div class="rounded-lg border bg-slate-50 p-3"><p class="text-xs text-slate-500">Bank movement</p><p class="mt-1 font-semibold">+ PHP {{ number_format((float) $activePeriod->calculated_bank_cash_in, 2) }} / − PHP {{ number_format((float) $activePeriod->calculated_bank_cash_out, 2) }}</p></div><div class="rounded-lg border bg-slate-50 p-3"><p class="text-xs text-slate-500">Ledger ending balance</p><p class="mt-1 font-bold">PHP {{ number_format((float) $activePeriod->financial_ledger_ending_balance, 2) }}</p></div></div><div class="rounded-xl border-2 {{ $periodBalancesReady ? 'border-emerald-300 bg-emerald-50' : 'border-amber-300 bg-amber-50' }} p-4"><p class="text-xs font-semibold uppercase tracking-wide">Difference</p><p class="mt-1 text-2xl font-bold">{{ $periodDifference === null ? 'Not calculated' : 'PHP '.number_format((float) $periodDifference, 2) }}</p><p class="mt-1 text-sm">{{ $periodDifference === null ? 'Enter the remaining bank balance and recalculate.' : ($periodBalancesReady ? 'The adjusted bank balance equals the ledger balance.' : 'The adjusted bank balance does not equal the ledger balance. Check the entered balance or record a supported discrepancy with evidence.') }}</p></div>@can('update', $activePeriod)<form method="POST" action="{{ route('bank-reconciliation.periods.update', $activePeriod) }}" class="grid gap-3 rounded-lg border bg-white p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">@csrf @method('PATCH')<label class="text-sm font-semibold">Starting bank balance<input name="opening_balance" type="number" min="0" step="0.01" value="{{ $activePeriod->opening_balance }}" required class="mt-1 w-full rounded border-slate-300 text-sm"></label><label class="text-sm font-semibold">Remaining bank balance<input name="bank_ending_balance" type="number" min="0" step="0.01" value="{{ $activePeriod->bank_ending_balance }}" required class="mt-1 w-full rounded border-slate-300 text-sm"></label><button type="submit" class="secondary-button">Check balances</button></form>@endcan</section>
            <section id="period-step-5" data-period-panel="5" class="period-step-panel hidden space-y-3"><h4 class="text-base font-bold text-slate-900">Step 5: Submit for Admin review</h4><div class="rounded-lg border {{ $activePeriod->isReadyForReview() || $activePeriod->isApproved() ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-900' }} p-3 text-sm"><strong>{{ $activePeriod->isReadyForReview() || $activePeriod->isApproved() ? 'Complete:' : 'Blocked:' }}</strong> {{ $activePeriod->isApproved() ? 'This period is approved and locked.' : ($activePeriod->isReadyForReview() ? 'This period is waiting for independent Admin review.' : 'Resolve the blockers below before submitting.') }}</div>@if($activePeriod->isDraft())<ul class="space-y-2 text-sm">@if($unmatchedBlockingSubmissionCount)<li class="flex items-center justify-between gap-3 rounded border border-amber-200 bg-amber-50 p-3"><span><strong>Matching:</strong> {{ $unmatchedBlockingSubmissionCount }} bank transaction(s) still need matching or an Admin-accepted discrepancy explanation.</span><button type="button" data-period-jump="2" class="font-semibold text-blue-700">Match transactions</button></li>@endif @if($submissionBlockingCount)<li class="flex items-center justify-between gap-3 rounded border border-amber-200 bg-amber-50 p-3"><span><strong>Discrepancies:</strong> {{ $submissionBlockingCount }} item(s) still need Admin review and acceptance.</span><button type="button" data-period-jump="3" class="font-semibold text-blue-700">Review discrepancies</button></li>@endif @if($adminAcceptedAwaitingFinalizationCount > 0)<li class="rounded border border-blue-200 bg-blue-50 p-3 text-blue-800"><strong>{{ $adminAcceptedAwaitingFinalizationCount }}</strong> discrepancy(ies) still show Needs Action in Step 3 but won't block submission &mdash; Admin already reviewed and accepted them.</li>@endif @if(!$periodBalancesReady)<li class="flex items-center justify-between gap-3 rounded border border-amber-200 bg-amber-50 p-3"><span><strong>Balances:</strong> Difference must be PHP 0.00{{ $periodDifference !== null ? ' (currently PHP '.number_format((float) $periodDifference, 2).')' : '' }}.</span><button type="button" data-period-jump="4" class="font-semibold text-blue-700">Check balances</button></li>@endif @if($periodSubmitReady)<li class="rounded border border-emerald-200 bg-emerald-50 p-3 text-emerald-800">All submission requirements are complete. Submit using the footer button.</li>@endif</ul>@endif</section>
        </div>
        <div data-period-actions class="hidden">@can('submit', $activePeriod)<form method="POST" action="{{ route('bank-reconciliation.periods.submit', $activePeriod) }}">@csrf<button type="submit" class="primary-button" @disabled(!$periodSubmitReady)>Submit for Admin Review</button></form>@endcan @can('approve', $activePeriod)<form method="POST" action="{{ route('bank-reconciliation.periods.approve', $activePeriod) }}">@csrf<button type="submit" class="primary-button">Approve &amp; Lock Period</button></form><form method="POST" action="{{ route('bank-reconciliation.periods.reject', $activePeriod) }}" class="flex gap-2"><input name="reason" required placeholder="Reason for correction" class="w-48 rounded border-slate-300 text-sm"><button type="submit" class="secondary-button text-rose-700">Reject for Correction</button></form>@endcan</div>
    </section>
</template>
@endif
<div data-reconciliation-details class="flex min-w-0 flex-col px-4 sm:px-6 lg:px-8">
    @include('bank-reconciliation.partials.import-results')
    <header class="pb-4">
        <a href="{{ route('bank-reconciliation.reconciliation') }}" class="inline-flex min-h-10 items-center justify-center rounded-lg border border-slate-300 bg-white px-4 py-2 text-sm font-semibold text-slate-700 shadow-sm transition hover:border-blue-300 hover:bg-blue-50 hover:text-blue-700 focus:outline-none focus:ring-2 focus:ring-blue-200 focus:ring-offset-2">← Back to Bank Transactions</a>
        @if($activePeriod && auth()->user()->hasRole('staff') && $activePeriod->isDraft() && filled($activePeriod->rejection_reason))
            <div class="mt-3 rounded-xl border-2 border-rose-300 bg-rose-50 p-4 text-sm text-rose-950 shadow-sm" role="alert" aria-live="assertive">
                <p class="font-bold">Returned for correction by Admin</p>
                <p class="mt-1">Review and correct this reconciliation period before resubmitting it.</p>
                <p class="mt-2 whitespace-pre-wrap rounded-lg border border-rose-200 bg-white/70 p-3 font-semibold">{{ $activePeriod->rejection_reason }}</p>
            </div>
        @endif
        <div class="mt-4 flex items-start justify-between gap-4">
            <div class="min-w-0">
                <h2 class="text-xl font-bold tracking-tight text-slate-950">{{ $activePeriod?->period_start?->format('F Y') ?? 'Reconciliation workspace' }}</h2>
                <p class="mt-1 truncate text-sm text-slate-500">{{ $activePeriod?->bank_account ?: 'No bank account selected' }}</p>
            </div>
            @if($activePeriod && $activePeriod->statement_source === 'scanned' && $activePeriod->isDraft())
                @can('import', \App\Models\BankLedgerEntry::class)
                    <dialog id="manual-statement-modal" class="bank-modal" aria-labelledby="manual-statement-title">
                        <form method="POST" enctype="multipart/form-data" action="{{ route('bank-reconciliation.periods.statement-transactions.store', $activePeriod) }}" class="bank-modal-shell" data-manual-statement-form>
                            @csrf
                            <header class="bank-modal-header"><div><p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Statement transaction</p><h2 id="manual-statement-title">Add Statement Transaction</h2><p class="mt-1 text-sm font-normal text-slate-500">Use this for image-only PDFs or any row that requires manual review. Text-based PDF rows are imported automatically.</p></div><button type="button" data-dialog-close="manual-statement-modal" aria-label="Close">&times;</button></header>
                            <div class="bank-modal-body space-y-4">
                                @if($activePeriod->statement_document_path)<div class="flex items-center justify-between gap-3 rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm"><span class="text-blue-900">Use the uploaded PDF as supporting evidence.</span><a href="{{ route('bank-reconciliation.periods.statement-document', $activePeriod) }}" target="_blank" rel="noopener" class="font-semibold text-blue-700 hover:text-blue-900">Preview PDF</a></div>@endif
                                <div class="grid gap-3 sm:grid-cols-2"><label class="text-sm font-semibold text-slate-700">Statement transaction ID<input name="statement_id" value="{{ old('statement_id') }}" required maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 text-sm" autocomplete="off">@error('statement_id')<span class="mt-1 block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm font-semibold text-slate-700">Transaction date<input name="transaction_date" value="{{ old('transaction_date') }}" type="date" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('transaction_date')<span class="mt-1 block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm font-semibold text-slate-700">Transaction type<select name="transaction_type" required class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="deposit" @selected(old('transaction_type', 'deposit') === 'deposit')>Deposit</option><option value="withdrawal" @selected(old('transaction_type') === 'withdrawal')>Withdrawal</option></select>@error('transaction_type')<span class="mt-1 block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm font-semibold text-slate-700">Amount<input name="amount" value="{{ old('amount') }}" type="number" min="0.01" step="0.01" required class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('amount')<span class="mt-1 block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm font-semibold text-slate-700 sm:col-span-2">Description<input name="description" value="{{ old('description') }}" required maxlength="500" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('description')<span class="mt-1 block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm font-semibold text-slate-700">Reference number <span class="font-normal text-slate-500">(optional)</span><input name="reference_number" value="{{ old('reference_number') }}" maxlength="255" class="mt-1 w-full rounded-lg border-slate-300 text-sm">@error('reference_number')<span class="mt-1 block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="text-sm font-semibold text-slate-700">Supporting evidence <span class="font-normal text-slate-500">(optional)</span><input name="supporting_document" type="file" accept=".pdf,.jpg,.jpeg,.png" class="mt-1 block w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs">@error('supporting_document')<span class="mt-1 block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label></div>
                            </div>
                            <footer class="bank-modal-footer"><button type="button" data-dialog-close="manual-statement-modal" class="secondary-button">Cancel</button><button type="submit" data-manual-statement-submit class="primary-button">Save Statement Transaction</button></footer>
                        </form>
                    </dialog>
                @endcan
            @endif
            @if($activePeriod)
                @php
                    $detailStatusLabel = $activePeriod->isApproved() ? 'Approved & Locked' : ($activePeriod->isReadyForReview() ? 'Pending Review' : 'Draft');
                    $detailStatusClass = $activePeriod->isApproved() ? 'bg-emerald-50 text-emerald-700 ring-emerald-200' : ($activePeriod->isReadyForReview() ? 'bg-amber-50 text-amber-700 ring-amber-200' : 'bg-slate-100 text-slate-700 ring-slate-200');
                @endphp
                <span class="inline-flex shrink-0 rounded-full px-2.5 py-1 text-xs font-semibold ring-1 ring-inset {{ $detailStatusClass }}">{{ $detailStatusLabel }}</span>
            @endif
        </div>
        @if($activePeriod && $errors->hasAny(['period', 'bank_ending_balance', 'reconciliation_difference', 'discrepancies', 'matching']))
            <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                <p class="font-semibold">This action could not be completed:</p>
                <ul class="mt-1 list-disc space-y-0.5 pl-5">
                    @foreach(['period', 'bank_ending_balance', 'reconciliation_difference', 'discrepancies', 'matching'] as $field)
                        @foreach($errors->get($field) as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    @endforeach
                </ul>
            </div>
        @endif
    </header>

    @if($activePeriod)
        <section data-reconciliation-balance-summary class="mb-4 rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">COA Annex 11 adjusted balance summary</p>
                    <h3 class="mt-1 text-base font-bold text-slate-950">Reconciliation Balance Summary</h3>
                </div>
                <div class="flex items-center gap-2">
                    @can('viewAny', \App\Models\BankLedgerEntry::class)
                        <a href="{{ route('bank-reconciliation.periods.manage', $activePeriod) }}" class="ui-button ui-button--secondary min-h-9">Manage Period</a>
                    @endcan
                    @php $annex11State = $annex11ExportState ?? null; @endphp
                    @if($annex11State)
                        <details class="relative" data-annex11-dropdown>
                            <summary class="ui-button ui-button--secondary min-h-9 cursor-pointer list-none inline-flex items-center gap-2">Export Annex 11 <x-icon name="chevron-down" class="h-4 w-4 text-slate-400" /></summary>
                            <div class="absolute right-0 z-20 mt-2 w-72 rounded-lg border border-slate-200 bg-white p-1 shadow-lg">
                                @if($annex11State['is_final'] && ! $annex11State['final_eligible'])
                                    <p class="px-3 py-2 text-xs font-semibold text-amber-700">{{ $annex11State['warning'] ?: ($annex11State['variance_balanced'] ? 'Resolve blocking discrepancies before exporting the final report.' : 'The adjusted variance must be ₱0.00 before exporting the final report.') }}</p>
                                @elseif(! $annex11State['is_final'])
                                    <p class="px-3 py-2 text-xs font-semibold text-amber-700">DRAFT — NOT FOR OFFICIAL SUBMISSION</p>
                                    @if($annex11State['warning'])<p class="px-3 pb-2 text-xs text-amber-700">{{ $annex11State['warning'] }}</p>@endif
                                @endif
                                @if(! $annex11State['is_final'] || $annex11State['final_eligible'])
                                    <a href="{{ route('reports.reconciliation.annex11', ['period_id' => $activePeriod->id]) }}" class="block rounded-md px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700">PDF</a>
                                    <a href="{{ route('reports.reconciliation.annex11.csv', ['period_id' => $activePeriod->id]) }}" class="block rounded-md px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700">CSV</a>
                                    <button type="button" data-annex11-print class="block w-full rounded-md px-3 py-2 text-left text-sm font-semibold text-slate-700 hover:bg-blue-50 hover:text-blue-700">Print</button>
                                @else
                                    <span class="block cursor-not-allowed rounded-md px-3 py-2 text-sm font-semibold text-slate-400" aria-disabled="true">PDF · unavailable</span>
                                    <span class="block cursor-not-allowed rounded-md px-3 py-2 text-sm font-semibold text-slate-400" aria-disabled="true">CSV · unavailable</span>
                                    <span class="block cursor-not-allowed rounded-md px-3 py-2 text-sm font-semibold text-slate-400" aria-disabled="true">Print · unavailable</span>
                                @endif
                            </div>
                        </details>
                    @endif
                </div>
            </div>
            <div class="mt-4 grid gap-3 lg:grid-cols-2">
                <div class="rounded-lg border border-slate-200 p-3">
                    <h4 class="font-semibold text-slate-900">Bank Balance</h4>
                    <dl class="mt-2 space-y-1 text-sm">
                        <div class="flex justify-between gap-3"><dt>Unadjusted Bank Balance</dt><dd class="font-semibold">{{ $annexBankUnadjusted === null ? 'Not entered' : '₱'.number_format($annexBankUnadjusted, 2) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Add: Deposits in Transit</dt><dd class="font-semibold text-emerald-700">+₱{{ number_format($annexDepositsInTransit, 2) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Less: Outstanding Checks</dt><dd class="font-semibold text-rose-700">−₱{{ number_format($annexOutstandingChecks, 2) }}</dd></div>
                        <div class="flex justify-between gap-3 border-t border-slate-200 pt-1"><dt class="font-semibold">Adjusted Bank Balance</dt><dd class="font-bold">{{ $annexBankAdjusted === null ? 'Not calculated' : '₱'.number_format((float) $annexBankAdjusted, 2) }}</dd></div>
                    </dl>
                </div>
                <div class="rounded-lg border border-slate-200 p-3">
                    <h4 class="font-semibold text-slate-900">Book Balance</h4>
                    <dl class="mt-2 space-y-1 text-sm">
                        <div class="flex justify-between gap-3"><dt>Unadjusted Book Balance</dt><dd class="font-semibold">{{ $annexBookUnadjusted === null ? 'Not calculated' : '₱'.number_format($annexBookUnadjusted, 2) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Add: Unrecorded Credit Memos / Bank Interest</dt><dd class="font-semibold text-emerald-700">+₱{{ number_format($annexCreditMemos, 2) }}</dd></div>
                        <div class="flex justify-between gap-3"><dt>Less: Unrecorded Debit Memos / Bank Charges</dt><dd class="font-semibold text-rose-700">−₱{{ number_format($annexDebitMemos, 2) }}</dd></div>
                        <div class="flex justify-between gap-3 border-t border-slate-200 pt-1"><dt class="font-semibold">Adjusted Book Balance</dt><dd class="font-bold">{{ $annexBookAdjusted === null ? 'Not calculated' : '₱'.number_format((float) $annexBookAdjusted, 2) }}</dd></div>
                    </dl>
                </div>
            </div>
            <div class="mt-3 flex flex-wrap items-center justify-between gap-3 rounded-lg border {{ $periodBalancesReady ? 'border-emerald-200 bg-emerald-50 text-emerald-800' : 'border-amber-200 bg-amber-50 text-amber-900' }} p-3 text-sm">
                <div><span class="font-semibold">Reconciliation Variance</span><span class="ml-2 text-xs">Adjusted Bank Balance − Adjusted Book Balance</span></div>
                <div class="flex items-center gap-2"><strong>{{ $periodDifference === null ? 'Not calculated' : '₱'.number_format((float) $periodDifference, 2) }}</strong><span class="rounded-full px-2 py-1 text-xs font-semibold {{ $periodBalancesReady ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800' }}">{{ $periodBalancesReady ? 'Balanced' : 'Unbalanced' }}</span></div>
            </div>
            @if($hasApprovedIntegrityWarning)
                <div class="mt-3 rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-800" role="alert">
                    <p class="font-semibold">Historical integrity review required</p>
                    <p class="mt-1">This period is locked but contains {{ $approvedIntegrityEntries->count() }} unexplained unmatched bank transaction(s) and {{ $approvedIntegrityDiscrepancies->count() }} discrepancy item(s) still requiring action. No rows were auto-matched or changed. Further corrections require the authorized audited reopening workflow.</p>
                </div>
            @endif
        </section>
    @endif

    <div class="flex flex-col gap-3 border-y border-slate-200 py-3 sm:flex-row sm:items-center sm:justify-between">
        <nav class="flex min-w-0 gap-1 overflow-x-auto" role="tablist" aria-label="Reconciliation details">
            <button type="button" role="tab" aria-selected="true" aria-controls="reconciliation-transactions-panel" data-details-tab="transactions" class="details-tab whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold text-slate-500 transition hover:text-slate-900">Transactions</button>
            <button type="button" role="tab" aria-selected="false" aria-controls="reconciliation-discrepancies-panel" data-details-tab="discrepancies" class="details-tab whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold text-slate-500 transition hover:text-slate-900">Discrepancies</button>
            <button type="button" role="tab" aria-selected="false" aria-controls="reconciliation-statement-panel" data-details-tab="statement" class="details-tab whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold text-slate-500 transition hover:text-slate-900">Statement</button>
            <button type="button" role="tab" aria-selected="false" aria-controls="reconciliation-history-panel" data-details-tab="history" class="details-tab whitespace-nowrap rounded-full px-4 py-2 text-sm font-semibold text-slate-500 transition hover:text-slate-900">History</button>
        </nav>
        <style>.details-tab[aria-selected="true"] { background-color: #0f172a; color: #fff; }</style>
        @if($canMatchTransactions)
            @can('import', \App\Models\BankLedgerEntry::class)
                @if($statementImported && $activePeriod?->statement_document_path)
                    <a href="{{ route('bank-reconciliation.periods.statement-document', $activePeriod) }}" target="_blank" rel="noopener" class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-full border border-blue-200 bg-blue-50 px-4 text-sm font-semibold text-blue-800 transition hover:border-blue-300 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2"><x-icon name="eye" class="h-4 w-4" /> View Statement</a>
                @else
                    <button type="button" data-transaction-action data-bank-import-mode="upload" data-dialog-open="bank-import-modal" class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-full border border-blue-200 bg-blue-50 px-4 text-sm font-semibold text-blue-800 transition hover:border-blue-300 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2"><x-icon name="upload" class="h-4 w-4" /> Upload Statement</button>
                @endif
            @endcan
            @can('prepare', \App\Models\BankReconciliation::class)
                <a href="{{ route('cashbook.adjusting-entries.create', ['year' => $activePeriod?->period_start?->year, 'month' => $activePeriod?->period_start?->month]) }}" class="inline-flex h-10 shrink-0 items-center justify-center gap-2 rounded-full border border-blue-200 bg-blue-50 px-4 text-sm font-semibold text-blue-800 transition hover:border-blue-300 hover:bg-blue-100">Post Bank Adjustment to Cashbook</a>
            @endcan
        @endif
    </div>

    <div class="hidden" aria-hidden="true">
        <button type="button" data-bank-filter-card="deposit" aria-pressed="false" class="bank-summary-card group rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-left transition hover:border-emerald-400 hover:shadow-sm focus:outline-none focus:ring-2 focus:ring-emerald-500"><span class="flex items-center justify-between"><span class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Incoming · Credit</span><span class="text-xs font-semibold text-emerald-700 opacity-0 transition group-hover:opacity-100" data-card-hint>Filter</span></span><span class="mt-1 block text-2xl font-bold text-emerald-950">&#8369;{{ number_format($bankTransactions->where('transaction_type', 'deposit')->sum('amount'), 2) }}</span></button>
        <button type="button" data-bank-filter-card="withdrawal" aria-pressed="false" class="bank-summary-card group rounded-xl border border-rose-200 bg-rose-50 p-4 text-left transition hover:border-rose-400 hover:shadow-sm focus:outline-none focus:ring-2 focus:ring-rose-500"><span class="flex items-center justify-between"><span class="text-xs font-semibold uppercase tracking-wide text-rose-700">Outgoing · Debit</span><span class="text-xs font-semibold text-rose-700 opacity-0 transition group-hover:opacity-100" data-card-hint>Filter</span></span><span class="mt-1 block text-2xl font-bold text-rose-950">&#8369;{{ number_format($bankTransactions->where('transaction_type', 'withdrawal')->sum('amount'), 2) }}</span></button>
    </div>
    <div class="hidden">
        <article class="rounded-xl border border-emerald-200 bg-emerald-50 p-4"><p class="text-xs font-semibold uppercase tracking-wide text-emerald-700">Incoming · Credit</p><p class="mt-1 text-2xl font-bold text-emerald-950">&#8369;{{ number_format($bankTransactions->where('transaction_type', 'deposit')->sum('amount'), 2) }}</p></article>
        <article class="rounded-xl border border-rose-200 bg-rose-50 p-4"><p class="text-xs font-semibold uppercase tracking-wide text-rose-700">Outgoing · Debit</p><p class="mt-1 text-2xl font-bold text-rose-950">&#8369;{{ number_format($bankTransactions->where('transaction_type', 'withdrawal')->sum('amount'), 2) }}</p></article>
    </div>
    <div class="pb-6 sm:pb-4" data-reconciliation-content>
    <section id="reconciliation-transactions-panel" role="tabpanel" data-details-panel="transactions" class="space-y-4 py-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3"><h2 class="text-lg font-bold text-slate-950">Transaction Matching</h2><span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">{{ $matchingAttentionCount }} Need Attention</span></div>
            <div class="flex items-center gap-1" role="tablist" aria-label="Transaction view">
                <button type="button" role="tab" aria-selected="{{ $defaultAllTransactions ? 'false' : 'true' }}" aria-controls="transaction-needs-panel" data-transaction-view="needs" class="transaction-view rounded-full px-4 py-2 text-sm font-semibold">Needs Matching ({{ $matchingAttentionCount }})</button>
                <button type="button" role="tab" aria-selected="{{ $defaultAllTransactions ? 'true' : 'false' }}" aria-controls="transaction-all-panel" data-transaction-view="all" class="transaction-view rounded-full px-4 py-2 text-sm font-semibold">All Transactions</button>
            </div>
        </div>
    <section id="transaction-needs-panel" role="tabpanel" class="{{ $defaultAllTransactions ? 'hidden' : '' }}" data-transaction-view-panel="needs" data-reconciliation-board>
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div class="flex flex-wrap items-center gap-1" role="tablist" aria-label="Transaction direction"><button type="button" data-board-tab="deposit" aria-selected="true" class="rounded-full px-3 py-2 text-sm font-semibold transition hover:bg-slate-100">Incoming</button><button type="button" data-board-tab="withdrawal" aria-selected="false" class="rounded-full px-3 py-2 text-sm font-semibold transition hover:bg-slate-100">Outgoing</button>@if(!$activePeriod?->isApproved())<button type="button" data-dialog-open="withdrawal-suggestion-modal" @disabled(!$canMatchTransactions || $withdrawalSuggestions->flatten(1)->isEmpty()) class="rounded-full border border-blue-200 bg-blue-50 px-3 py-2 text-sm font-semibold text-blue-700 transition hover:bg-blue-100 disabled:cursor-not-allowed disabled:opacity-50">Review Suggested Matches @if($withdrawalSuggestions->flatten(1)->isNotEmpty()) ({{ $withdrawalSuggestions->flatten(1)->count() }}) @endif</button>@endif</div>
            <div class="pt-2 text-xs text-slate-500"><p>{{ $canMatchTransactions ? 'Select a bank entry and its matching system record' : 'Read-only — matching is handled by Staff while the period is in Draft.' }}</p><p class="mt-1">Incoming · Credit and Outgoing · Debit follow the bank statement perspective.</p></div>
        </div>
        <div class="mt-3 flex flex-wrap items-center gap-1" role="group" aria-label="Matching record filter"><button type="button" data-board-filter="needs" class="rounded-full bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700">Needs matching</button><button type="button" data-board-filter="all" class="rounded-full px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">All records</button><button type="button" data-board-filter="matched" class="rounded-full px-3 py-1.5 text-xs font-semibold text-slate-600 hover:bg-slate-100">Matched</button></div>
        <p class="mt-2 text-xs text-slate-500">The statement side contains imported CSV/XLSX rows or manually encoded scanned-PDF rows. Cashbook deposits remain authoritative BDMS records and are shown on the System Records side without being duplicated.</p>
        <div class="mt-3 flex flex-col gap-3">
            @if($activePeriod?->statement_source === 'scanned' && $activePeriod->isDraft())
                @can('import', \App\Models\BankLedgerEntry::class)
                    <div class="relative z-10 -mb-14 flex justify-end px-4 pt-2"><button type="button" data-manual-statement-action class="inline-flex h-10 items-center justify-center gap-2 rounded-full border border-blue-200 bg-blue-50 px-4 text-sm font-semibold text-blue-800 transition hover:border-blue-300 hover:bg-blue-100 focus:outline-none focus:ring-2 focus:ring-blue-300 focus:ring-offset-2">+ Add Statement Transaction</button></div>
                @endcan
            @endif
            <section class="min-w-0 rounded-lg border border-slate-200" aria-labelledby="landbank-transactions-heading"><div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3"><div><h3 id="landbank-transactions-heading" class="font-semibold text-slate-900">LANDBANK Transactions</h3><p class="text-xs text-slate-500">Imported CSV/XLSX or manually encoded scanned-PDF rows for the selected period</p></div><span data-board-bank-count class="rounded-full bg-white px-2 py-1 text-xs font-semibold text-slate-600"></span></div><div class="bank-board-scroll"><table class="min-w-full text-left text-sm"><thead class="sticky top-0 z-10 bg-white text-xs uppercase tracking-wide text-slate-500"><tr><th class="w-10 px-4 py-3">&nbsp;</th><th class="px-4 py-3">Transaction</th><th class="whitespace-nowrap px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Status</th></tr></thead><tbody data-board-bank-body></tbody></table><p data-board-bank-empty class="hidden p-6 text-center text-sm text-slate-500">No imported or manually encoded LANDBANK transactions are available for this direction.</p><div data-board-bank-pagination class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-xs text-slate-500"><span data-board-bank-summary></span><span class="flex items-center gap-1"><button type="button" data-board-bank-prev class="rounded border border-slate-300 px-2 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button><span data-board-bank-pages class="flex gap-1"></span><button type="button" data-board-bank-next class="rounded border border-slate-300 px-2 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button></span></div></div></section>
            <section class="min-w-0 rounded-lg border border-slate-200" aria-labelledby="system-records-heading"><div class="flex items-center justify-between border-b border-slate-200 bg-slate-50 px-4 py-3"><div><h3 id="system-records-heading" class="font-semibold text-slate-900">System Records</h3><p class="text-xs text-slate-500">Existing BDMS deposits and eligible financial records awaiting matching</p></div><span data-board-system-count class="rounded-full bg-white px-2 py-1 text-xs font-semibold text-slate-600"></span></div><div class="bank-board-scroll"><table class="min-w-full text-left text-sm"><thead class="sticky top-0 z-10 bg-white text-xs uppercase tracking-wide text-slate-500"><tr><th class="w-10 px-4 py-3">&nbsp;</th><th class="px-4 py-3">Record</th><th class="whitespace-nowrap px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">&nbsp;</th></tr></thead><tbody data-board-system-body></tbody></table><p data-board-system-empty class="hidden p-6 text-center text-sm text-slate-500">No eligible system records are available for this direction.</p><div data-board-system-pagination class="flex items-center justify-between border-t border-slate-200 px-4 py-3 text-xs text-slate-500"><span data-board-system-summary></span><span class="flex items-center gap-1"><button type="button" data-board-system-prev class="rounded border border-slate-300 px-2 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button><span data-board-system-pages class="flex gap-1"></span><button type="button" data-board-system-next class="rounded border border-slate-300 px-2 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button></span></div></div></section>
        </div>
<div data-board-selection-container class="hidden mt-4 flex flex-wrap items-center justify-between gap-3 rounded-lg border border-blue-100 bg-blue-50/60 p-3"><div class="min-w-0 space-y-1"><p data-board-selection class="text-sm font-semibold text-blue-900">Select one LANDBANK transaction and its matching system record(s).</p><p data-board-amount-summary class="text-xs text-blue-800">Bank amount: PHP 0.00 · System amount: PHP 0.00 · Difference: PHP 0.00</p><p data-board-selection-help class="text-xs text-slate-600">Confirm Match is disabled until one valid bank transaction and matching system record(s) are selected.</p></div><button type="button" data-board-clear class="primary-button reconciliation-confirm-match" disabled>Confirm Match</button></div>
    </section>

    <dialog id="withdrawal-suggestion-modal" class="bank-modal">
        <div class="bank-modal-shell">
            <header class="bank-modal-header">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">LANDBANK outgoing review</p>
                    <h2>Review Suggested Matches</h2>
                    <p class="mt-1 text-sm font-normal text-slate-500">Suggestions are never reconciled automatically. Select one or more requests, then confirm only when their total exactly matches the bank withdrawal.</p>
                </div>
                <button type="button" data-dialog-close="withdrawal-suggestion-modal" aria-label="Close">&times;</button>
            </header>
            <div class="bank-modal-body space-y-4">
                @if($suggestionValidationId && $withdrawalValidationMessage)
                    <div class="rounded-lg border border-rose-300 bg-rose-100 p-3 text-sm text-rose-900" role="alert"><strong>Match action could not be completed:</strong> {{ $withdrawalValidationMessage }}</div>
                @endif
                @forelse($withdrawalSuggestions as $withdrawalId => $entrySuggestions)
                    @php $suggestedEntry = $withdrawals->firstWhere('id', $withdrawalId); @endphp
                    @if($suggestedEntry && $entrySuggestions->isNotEmpty())
                        <section class="overflow-hidden rounded-xl border border-slate-200" aria-labelledby="suggested-withdrawal-{{ $withdrawalId }}">
                            <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 bg-slate-50 px-4 py-3">
                                <div><h3 id="suggested-withdrawal-{{ $withdrawalId }}" class="font-semibold text-slate-900">{{ $suggestedEntry->description }}</h3><p class="text-xs text-slate-500">Bank withdrawal · {{ $suggestedEntry->transaction_date?->format('M d, Y') }} · PHP {{ number_format((float) $suggestedEntry->amount, 2) }} · Ref: {{ $suggestedEntry->reference_number ?: 'None' }}</p></div>
                                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-800">Unreconciled</span>
                            </div>
                            <form method="POST" action="{{ route('bank-reconciliation.withdrawals.reconcile', $suggestedEntry) }}" class="suggestion-confirm-form">
                                @csrf
                                <input type="hidden" name="suggestion_withdrawal_id" value="{{ $suggestedEntry->id }}">
                                <div class="overflow-x-auto">
                                    <table class="min-w-[58rem] w-full text-left text-sm">
                                        <thead class="bg-white text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Bank transaction</th><th class="px-4 py-3">Suggested Fund Request</th><th class="px-4 py-3">Match reason</th><th class="px-4 py-3 text-right">Review</th></tr></thead>
                                        <tbody class="divide-y divide-slate-100">
                                            @foreach($entrySuggestions as $suggestion)
                                                @php $requestRecord = $suggestion['disbursement']; $payment = $requestRecord->payment; @endphp
                                                <tr>
                                                    <td class="px-4 py-3 align-top"><p class="font-semibold text-slate-900">{{ $suggestedEntry->description }}</p><p class="text-xs text-slate-500">PHP {{ number_format((float) $suggestedEntry->amount, 2) }} · {{ $suggestedEntry->transaction_date?->format('M d, Y') }}</p><p class="text-xs text-slate-500">Ref: {{ $suggestedEntry->reference_number ?: 'None' }}</p></td>
                                                    <td class="px-4 py-3 align-top"><label class="flex gap-2"><input type="checkbox" name="disbursement_ids[]" value="{{ $requestRecord->id }}" data-suggestion-amount="{{ (float) $requestRecord->amount }}" class="mt-1"><span><strong>{{ $requestRecord->purpose }}</strong><span class="block text-xs text-slate-500">{{ $requestRecord->recipient ?: 'No recipient' }} · PHP {{ number_format((float) $requestRecord->amount, 2) }} · {{ ($payment?->payment_date ?? $requestRecord->requested_date)?->format('M d, Y') ?: 'No date' }}</span><span class="block text-xs text-slate-500">Ref: {{ $payment?->reference_number ?: ($requestRecord->supporting_reference ?: ($requestRecord->obr_number ?: ($requestRecord->dv_number ?: 'None'))) }}</span></span></label></td>
                                                    <td class="px-4 py-3 align-top text-xs text-slate-600">{{ implode(' · ', $suggestion['reasons']) }}</td>
                                                    <td class="px-4 py-3 text-right align-top"><button type="submit" formaction="{{ route('bank-reconciliation.withdrawals.suggestions.reject', $suggestedEntry) }}" formmethod="POST" name="cash_disbursement_id" value="{{ $requestRecord->id }}" class="whitespace-nowrap rounded border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Reject Suggestion</button></td>
                                                </tr>
                                            @endforeach
                                        </tbody>
                                    </table>
                                </div>
                                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-slate-50 px-4 py-3"><p class="text-xs text-slate-600">Multiple requests may be selected for a valid one-to-many match. The total must equal PHP {{ number_format((float) $suggestedEntry->amount, 2) }}.</p><button type="submit" class="primary-button" data-suggestion-confirm>Confirm Match</button></div>
                            </form>
                        </section>
                    @endif
                @empty
                    <p class="rounded-lg border border-dashed border-slate-300 p-6 text-center text-sm text-slate-600">No eligible suggested matches are available. Imported service charges are reviewed separately and are never suggested as fund-request matches.</p>
                @endforelse
            </div>
            <footer class="bank-modal-footer"><button type="button" data-dialog-close="withdrawal-suggestion-modal" class="secondary-button">Leave Unmatched</button></footer>
        </div>
    </dialog>
    <section id="transaction-all-panel" role="tabpanel" class="{{ $defaultAllTransactions ? '' : 'hidden' }}" data-transaction-view-panel="all" data-bank-transaction-table>
        <div class="flex flex-wrap items-center justify-between gap-2 pb-3"><button type="button" data-bank-all-filter class="hidden rounded-full border border-blue-200 bg-blue-50 px-3 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-100">Show all transactions</button><div class="ml-auto flex w-full flex-wrap gap-2 sm:w-auto sm:justify-end"><input data-bank-search aria-label="Search transactions" placeholder="Search description or reference" class="min-h-10 w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-sm sm:w-64"><select data-bank-type aria-label="Filter transaction type" class="min-h-10 max-w-full rounded-lg border border-slate-300 bg-white px-3 py-2 pr-10 text-sm"><option value="all">All types</option><option value="deposit">Incoming</option><option value="withdrawal">Outgoing</option></select><select data-bank-status aria-label="Filter transaction status" class="min-h-10 max-w-full rounded-lg border border-slate-300 bg-white px-3 py-2 pr-10 text-sm"><option value="all">All statuses</option><option value="unmatched">Unmatched</option><option value="unreconciled">Unreconciled</option><option value="reconciled">Reconciled</option></select></div></div>
        <div class="min-w-0"><x-data-table caption="Bank transactions" min-width="49rem" max-height="none" title="Bank transactions">
<x-slot:head><x-data-table.heading>Date</x-data-table.heading>
<x-data-table.heading>Transaction</x-data-table.heading>
<x-data-table.heading>Reference</x-data-table.heading>
<x-data-table.heading align="right">Amount</x-data-table.heading>
<x-data-table.heading>Status</x-data-table.heading>
<x-data-table.heading>Discrepancy Status</x-data-table.heading>
</x-slot:head>

        @forelse($bankTransactions as $entry)
            @php
                $transactionStatusLabel = $entry->status === 'reconciled' ? 'Reconciled' : ($entry->status === 'unreconciled' ? 'Unreconciled' : 'Unmatched');
                $transactionStatusClass = $entry->status === 'reconciled' ? 'bg-emerald-100 text-emerald-800' : 'bg-amber-100 text-amber-800';
            @endphp
            <tr data-bank-row data-type="{{ $entry->transaction_type }}" data-status="{{ $entry->status }}" data-search="{{ strtolower($entry->description.' '.$entry->reference_number) }}" data-dialog-open="bank-entry-{{ $entry->id }}" tabindex="0" role="button" class="cursor-pointer hover:bg-blue-50"><td class="px-4 py-3">{{ $entry->transaction_date?->format('M d, Y') }}</td><td class="px-4 py-3 font-semibold">{{ $entry->description }}<span class="block text-xs font-normal {{ $entry->transaction_type === 'deposit' ? 'text-emerald-700' : 'text-rose-700' }}">{{ $entry->transaction_type === 'deposit' ? 'Incoming · Credit' : 'Outgoing · Debit' }}</span></td><td class="px-4 py-3">{{ $entry->reference_number ?: '-' }}</td><td class="data-table__number text-right tabular-nums font-semibold">&#8369;{{ number_format((float) $entry->amount, 2) }}</td><td class="px-4 py-3"><span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $transactionStatusClass }}">{{ $transactionStatusLabel }}</span></td></tr>
        @empty
            <x-data-table.empty :columns="6" title="No bank transactions are available for this workspace." description="Import a bank statement to start reviewing transactions." />
        @endforelse

</x-data-table></div>
        <div class="bank-table-footer flex shrink-0 items-center justify-between gap-3 border-t border-slate-200 bg-white py-3 text-xs text-slate-500"><span data-bank-summary></span><span class="flex items-center gap-1"><button type="button" data-bank-prev class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button><span data-bank-pages class="flex gap-1"></span><button type="button" data-bank-next class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button></span></div>
    </section>
    </section>

    <section id="reconciliation-discrepancies-panel" role="tabpanel" data-details-panel="discrepancies" class="hidden py-5">
        @php
            $discrepancyTypeLabels = ['outstanding_check' => 'Outstanding Check', 'deposit_in_transit' => 'Deposit in Transit', 'cash_not_deposited' => 'Cash Not Yet Deposited', 'bank_charge' => 'Bank Service Charge / Fee', 'interest' => 'Bank Interest Earned', 'recording_error' => 'Recording / Encoding Error', 'unidentified_transaction' => 'Unidentified Transaction', 'unmatched_amount' => 'Unmatched Amount', 'other' => 'Other'];
            $discrepancyDisplayLabel = fn ($report) => $discrepancyTypeLabels[$report->type] ?? \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $report->type));
        @endphp
        <div class="w-full space-y-4">
            <div><h2 class="text-lg font-bold text-slate-950">Discrepancy Reports</h2><p class="mt-1 text-sm text-slate-500">Review unmatched records, investigation notes, evidence, and resolution status for this period.</p></div>
            <div class="overflow-hidden rounded-xl border border-slate-200">
                <div class="flex flex-wrap items-center gap-2 border-b border-slate-200 px-4 py-3" role="group" aria-label="Filter discrepancies by transaction direction" data-discrepancy-direction-filters>
                    <button type="button" data-discrepancy-direction="all" aria-pressed="true" class="rounded-full bg-blue-600 px-3.5 py-1.5 text-xs font-semibold text-white shadow-sm">All</button>
                    <button type="button" data-discrepancy-direction="incoming" aria-pressed="false" class="rounded-full px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">Incoming</button>
                    <button type="button" data-discrepancy-direction="outgoing" aria-pressed="false" class="rounded-full px-3.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100 hover:text-slate-900">Outgoing</button>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full min-w-[76rem] text-left text-sm" data-discrepancy-reports-table>
                        <thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="px-4 py-3">Date</th><th class="px-4 py-3">Type</th><th class="px-4 py-3">Reference / Check No.</th><th class="px-4 py-3">Donor / Payee</th><th class="px-4 py-3">Explanation</th><th class="px-4 py-3 text-right">Amount</th><th class="px-4 py-3">Status</th><th class="px-4 py-3 text-right">Actions</th></tr></thead>
                        <tbody class="divide-y divide-slate-100">
                            @forelse($activePeriod?->discrepancies ?? collect() as $report)
                                @php
                                    $reportDisplayStatus = $report->resolution_status === 'resolved' ? 'Resolved' : ($report->admin_review_status === 'accepted' ? 'Accepted' : ($report->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending Review'));
                                    $bankEntry = $report->bankLedgerEntry;
                                    $contribution = $bankEntry?->matchedContribution ?: ($report->system_record_type === 'contribution' ? $report->systemRecord : null);
                                    $disbursement = $bankEntry?->matchedDisbursements?->first() ?: ($report->system_record_type === 'cash_disbursement' ? $report->systemRecord : null);
                                    $payment = $disbursement?->payment;
                                    $reportDate = $bankEntry?->transaction_date ?: ($contribution?->received_at ?: ($payment?->payment_date));
                                    $reportReference = $report->evidence_reference ?: ($bankEntry?->reference_number ?: ($contribution?->check_number ?: ($contribution?->reference_number ?: $payment?->reference_number)));
                                    $reportParty = $contribution?->donor?->full_name ?: $disbursement?->recipient;
                                    $discrepancySearch = strtolower($discrepancyDisplayLabel($report).' '.($reportReference ?: '').' '.($reportParty ?: '').' '.($report->explanation ?: ''));
                                @endphp
                                <tr data-discrepancy-report-row data-transaction-direction="{{ $report->transactionDirection() }}" data-discrepancy-search="{{ $discrepancySearch }}"><td class="whitespace-nowrap px-4 py-3">{{ $reportDate?->format('M d, Y') ?: '—' }}</td><td class="px-4 py-3 font-semibold text-slate-900">{{ $discrepancyDisplayLabel($report) }}</td><td class="px-4 py-3">{{ $reportReference ?: '—' }}</td><td class="px-4 py-3">{{ $reportParty ?: '—' }}</td><td class="max-w-md px-4 py-3 text-slate-600">{{ $report->explanation ?: '—' }}</td><td class="data-table__number whitespace-nowrap px-4 py-3 text-right tabular-nums font-medium">₱{{ number_format((float) $report->amount, 2) }}</td><td class="px-4 py-3"><span class="inline-flex whitespace-nowrap rounded-full px-2.5 py-1 text-xs font-semibold {{ $reportDisplayStatus === 'Pending Review' ? 'bg-amber-100 text-amber-800' : ($reportDisplayStatus === 'Correction Required' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800') }}">{{ $reportDisplayStatus }}</span></td><td class="px-4 py-3 text-right"><div class="flex justify-end gap-2"><button type="button" data-discrepancy-details data-discrepancy-report-index="{{ $loop->index }}" class="rounded-lg border border-blue-200 px-2.5 py-1.5 text-xs font-semibold text-blue-700 hover:bg-blue-50">View</button>@if($report->resolution_status === 'unresolved' && ! $activePeriod->isApproved() && auth()->user()->can('prepare', \App\Models\BankReconciliation::class))<button type="button" data-edit-discrepancy data-edit-action="{{ route('bank-reconciliation.discrepancies.update', [$activePeriod, $report]) }}" data-edit-type="{{ $report->type }}" data-edit-custom-type="{{ $report->custom_type }}" data-edit-classification="{{ $report->classification }}" data-edit-amount="{{ $report->amount }}" data-edit-explanation="{{ $report->explanation }}" data-edit-reference="{{ $report->evidence_reference }}" class="whitespace-nowrap rounded-lg border border-slate-300 px-2.5 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Update Report</button>@endif</div></td></tr>
                            @empty
                                <tr><td colspan="8" class="px-4 py-12 text-center"><p class="font-semibold text-slate-900">No discrepancy reports</p><p class="mt-1 text-sm text-slate-500">Unmatched records reported during reconciliation will appear here.</p></td></tr>
                            @endforelse
                        </tbody>
                    </table>
                    <div data-discrepancy-direction-empty hidden class="px-4 py-12 text-center"><p class="font-semibold text-slate-900">No discrepancies in this direction</p><p class="mt-1 text-sm text-slate-500">Choose another filter to view the period's discrepancy reports.</p></div>
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 bg-white px-4 py-3 text-xs text-slate-500"><span data-discrepancy-summary></span><span class="flex items-center gap-1"><button type="button" data-discrepancy-prev class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button><span data-discrepancy-pages class="flex gap-1"></span><button type="button" data-discrepancy-next class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button></span></div>
            </div>
        </div>
    </section>

    <section id="reconciliation-statement-panel" role="tabpanel" data-details-panel="statement" class="hidden py-5">
        <div class="w-full space-y-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div><h2 class="text-lg font-bold text-slate-950">Bank Reconciliation Statement</h2><p class="mt-1 text-sm text-slate-500">Review the period totals and generate the official statement for reporting.</p></div>
                @if($activePeriod)
                    @php
                        $statementAnnex11State = $annex11ExportState ?? null;
                        $statementFinalEligible = (bool) ($statementAnnex11State['final_eligible'] ?? false);
                        $statementIsDraft = ! (bool) ($statementAnnex11State['is_final'] ?? true);
                        $statementFinalWarning = $statementAnnex11State['warning'] ?? 'COA Annex 11 details must be configured by the Admin before exporting the final report.';
                    @endphp
                    <div class="flex flex-wrap items-center gap-2">
                        @if($statementFinalEligible)
                            <a href="{{ route('reports.reconciliation.annex11', ['period_id' => $activePeriod->id]) }}" onclick="return confirm('Do you want to download the COA Annex 11 PDF?');" class="inline-flex h-10 items-center justify-center gap-2 rounded-lg bg-blue-700 px-4 text-sm font-semibold text-white hover:bg-blue-800"><x-icon name="download" class="h-4 w-4" /> Download COA Annex 11 (PDF)</a>
                        @else
                            <button type="button" disabled aria-disabled="true" class="inline-flex h-10 cursor-not-allowed items-center justify-center gap-2 rounded-lg border border-slate-300 bg-slate-100 px-4 text-sm font-semibold text-slate-500"><x-icon name="download" class="h-4 w-4" /> Download COA Annex 11 (PDF)</button>
                        @endif
                    </div>
                @endif
            </div>
            @if($activePeriod)
                @if(! $activePeriod->isApproved() || filled($activePeriod->statement_document_path))
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm" aria-labelledby="uploaded-statement-heading">
                    <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 id="uploaded-statement-heading" class="font-semibold text-slate-900">Uploaded LandBank Statement</h3><p class="mt-1 text-sm text-slate-500">Original supporting document for this reconciliation period.</p></div>@if($activePeriod->isDraft()) @can('import', \App\Models\BankLedgerEntry::class)<button type="button" data-bank-import-mode="replace" data-dialog-open="bank-import-modal" class="inline-flex h-9 items-center justify-center gap-2 rounded-lg border border-amber-300 bg-amber-50 px-3 text-sm font-semibold text-amber-800 hover:bg-amber-100"><x-icon name="upload" class="h-4 w-4" /> Replace Statement</button>@endcan @endif</div>
                    @if($activePeriod->statement_document_path)
                        <div class="mt-4 flex flex-wrap items-center justify-between gap-4 border-t border-slate-200 pt-4"><div class="min-w-0"><p class="truncate font-semibold text-slate-900">{{ $activePeriod->statement_document_original_name ?: 'Bank statement file' }}</p><p class="mt-1 text-xs text-slate-500">{{ strtoupper(pathinfo($activePeriod->statement_document_original_name ?: '', PATHINFO_EXTENSION)) ?: 'FILE' }} · Uploaded {{ $activePeriod->statement_document_uploaded_at?->format('M d, Y') ?: '—' }} · {{ $activePeriod->statementUploader?->name ?: '—' }} · {{ $activePeriod->statement_document_size ? number_format($activePeriod->statement_document_size / 1024, 1).' KB' : '—' }}</p></div><div class="flex shrink-0 gap-2"><a href="{{ route('bank-reconciliation.periods.statement-document', $activePeriod) }}" target="_blank" rel="noopener" class="inline-flex h-9 items-center justify-center rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50">View</a><a href="{{ route('bank-reconciliation.periods.statement-document', [$activePeriod, 'download' => 1]) }}" class="inline-flex h-9 items-center justify-center rounded-lg bg-blue-700 px-3 text-sm font-semibold text-white hover:bg-blue-800">Download</a></div></div>
                    @else
                        <div class="mt-4 rounded-lg border border-dashed border-slate-300 bg-slate-50 p-6 text-center"><p class="font-semibold text-slate-700">{{ $activePeriod->isApproved() ? 'No supporting statement file was retained for this historical period.' : 'No supporting bank statement uploaded' }}</p><p class="mt-1 text-sm text-slate-500">{{ $activePeriod->isApproved() ? 'This locked historical record is read-only; no attachment will be fabricated or added.' : 'Upload the original CSV, XLSX, or PDF statement to keep the official source with this period.' }}</p></div>
                    @endif
                </section>
                @endif
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm"><h3 class="font-semibold text-slate-900">Supporting Documents</h3><div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3"><div><p class="font-semibold text-slate-900">Transaction Schedule</p><p class="text-sm text-slate-500">Detailed bank transactions and documented discrepancies.</p></div><a href="{{ route('reports.reconciliation.pdf', ['period_id' => $activePeriod->id]) }}" class="inline-flex h-9 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50"><x-icon name="download" class="h-4 w-4" /> Export PDF</a></div></section>
                <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm">
                    <h3 class="font-semibold text-slate-900">COA Annex 11 Report</h3>
                    @if($statementAnnex11State && ! $statementFinalEligible)
                        <div class="mt-3 rounded-lg border border-amber-200 bg-amber-50 p-3 text-amber-800" role="alert"><p class="flex items-center gap-2 text-sm font-semibold"><x-icon name="alert-triangle" class="h-4 w-4" /> Configuration required</p><p class="mt-1 text-xs">{{ $statementFinalWarning }}</p></div>
                        @if($statementIsDraft)
                            <div class="mt-3 flex justify-end"><a href="{{ route('reports.reconciliation.annex11', ['period_id' => $activePeriod->id]) }}" class="inline-flex h-9 items-center justify-center gap-2 rounded-lg border border-slate-300 bg-white px-3 text-sm font-semibold text-slate-700 hover:bg-slate-50"><x-icon name="download" class="h-4 w-4" /> Download Draft PDF</a></div>
                        @endif
                    @else
                        <p class="mt-1 text-sm text-slate-500">Use the Export Annex 11 dropdown above for the official PDF, CSV, and Print options.</p>
                    @endif
                </section>
                <dl class="grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4"><dt class="text-xs font-medium text-slate-500">Opening Bank Balance</dt><dd class="mt-1 text-lg font-bold text-slate-950">₱{{ number_format((float) $activePeriod->opening_balance, 2) }}</dd><p class="mt-2 text-xs text-slate-500">Beginning of reporting period</p></div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4"><dt class="text-xs font-medium text-slate-500">Closing Bank Balance</dt><dd class="mt-1 text-lg font-bold text-slate-950">{{ $activePeriod->bank_ending_balance === null ? 'Not entered' : '₱'.number_format((float) $activePeriod->bank_ending_balance, 2) }}</dd><p class="mt-2 text-xs text-slate-500">Ending statement balance</p></div>
                    <div class="rounded-xl border border-slate-200 bg-slate-50 p-4"><dt class="text-xs font-medium text-slate-500">Reconciliation Variance</dt><dd class="mt-1 text-lg font-bold {{ $periodBalancesReady ? 'text-emerald-700' : 'text-amber-700' }}">{{ $periodDifference === null ? 'Not calculated' : '₱'.number_format((float) $periodDifference, 2) }}</dd><p class="mt-2 text-xs text-slate-500">Adjusted Bank Balance minus Adjusted Book Balance</p></div>
                </dl>
            @else
                <p class="rounded-xl border border-dashed border-slate-300 p-10 text-center text-sm text-slate-500">Select a reconciliation period before generating a statement.</p>
            @endif
        </div>
    </section>

    <section id="reconciliation-history-panel" role="tabpanel" data-details-panel="history" class="hidden py-5">
        <div class="w-full space-y-5">
            <div><h2 class="text-lg font-bold text-slate-950">Reconciliation History</h2><p class="mt-1 text-sm text-slate-500">Period-scoped audit activity and completed matches for {{ $activePeriod?->period_start?->format('F Y') ?: 'the selected period' }}.</p></div>
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm" aria-labelledby="history-audit-heading">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 id="history-audit-heading" class="font-semibold text-slate-900">Activity &amp; Audit Trail</h3><p class="mt-1 text-sm text-slate-500">Recorded actions for this reconciliation period.</p></div><div class="flex flex-wrap gap-2"><input data-history-audit-search aria-label="Search audit activities" placeholder="Search actions or details" class="h-9 w-64 rounded-lg border border-slate-300 px-3 text-xs"><select data-history-audit-filter aria-label="Filter audit activities" class="h-9 rounded-lg border border-slate-300 bg-white px-3 text-xs font-semibold text-slate-700"><option value="all">All actions</option><option value="match">Matching</option><option value="discrepancy">Discrepancies</option><option value="approval">Approval &amp; locking</option><option value="statement">Statement uploads</option></select></div></div>
                <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-[56rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="whitespace-nowrap px-3 py-2">Action</th><th class="whitespace-nowrap px-3 py-2">Performed By</th><th class="whitespace-nowrap px-3 py-2">Date &amp; Time</th><th class="min-w-96 px-3 py-2">Details</th></tr></thead><tbody class="divide-y divide-slate-100">@forelse($historyAuditEvents as $event)<tr data-history-audit-row data-history-audit-type="{{ str_contains($event->action, 'match') ? 'match' : (str_contains($event->action, 'discrepancy') ? 'discrepancy' : (str_contains($event->action, 'approv') || str_contains($event->action, 'reopen') || str_contains($event->action, 'submit') || str_contains($event->action, 'lock') ? 'approval' : (str_contains($event->action, 'statement') ? 'statement' : 'other'))) }}"><td class="px-3 py-2 font-semibold text-slate-900">{{ $event->actionLabel() }}</td><td class="px-3 py-2 text-slate-700">{{ $event->actor?->name ?: $event->user?->name ?: '—' }}</td><td class="whitespace-nowrap px-3 py-2 text-xs text-slate-600">{{ $event->occurred_at?->copy()->timezone('Asia/Manila')->format('M d, Y h:i A') ?: '—' }} <span class="text-[10px] text-slate-400">PHT</span></td><td class="min-w-96 px-3 py-2 text-slate-600">{{ $event->summary ? preg_replace('/\ba outstanding check\b/i', 'an outstanding check', $event->summary) : '—' }}</td></tr>@empty<tr><td colspan="4" class="px-3 py-10 text-center text-sm text-slate-500">No recorded audit activity is available for this period.</td></tr>@endforelse</tbody></table></div>
                <p data-history-audit-empty hidden class="px-3 py-8 text-center text-sm text-slate-500">No audit activities match this filter.</p><div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3 text-xs text-slate-500"><span data-history-audit-summary></span><span class="flex items-center gap-1"><button type="button" data-history-audit-prev class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button><span data-history-audit-pages class="flex gap-1"></span><button type="button" data-history-audit-next class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button></span></div>
            </section>
            <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-sm" aria-labelledby="completed-matches-heading">
                <div class="flex flex-wrap items-start justify-between gap-3"><div><h3 id="completed-matches-heading" class="font-semibold text-slate-900">Completed Matches</h3><p class="mt-1 text-sm text-slate-500">Successfully matched bank and system transactions.</p></div><div class="flex w-full min-w-0 flex-nowrap items-center gap-2 overflow-x-auto sm:w-auto"><input data-history-match-search aria-label="Search completed matches" placeholder="Search reference or description" class="h-9 w-64 shrink-0 rounded-lg border border-slate-300 px-3 text-xs sm:w-72"><select data-history-match-filter aria-label="Filter match type" class="h-9 w-48 shrink-0 rounded-lg border border-slate-300 bg-white px-3 pr-10 text-xs font-semibold text-slate-700"><option value="all">All match types</option><option value="Auto Match">Auto Match</option><option value="Manual Match">Manual Match</option></select></div></div>
                <div class="mt-4 overflow-x-auto rounded-lg border border-slate-200"><table class="min-w-[76rem] w-full text-left text-sm"><thead class="bg-slate-50 text-xs font-semibold uppercase tracking-wide text-slate-500"><tr><th class="whitespace-nowrap px-3 py-2">Date</th><th class="min-w-52 px-3 py-2">Description</th><th class="whitespace-nowrap px-3 py-2">Reference</th><th class="min-w-52 px-3 py-2">Linked System Record</th><th class="whitespace-nowrap px-3 py-2 text-right">Amount</th><th class="whitespace-nowrap px-3 py-2">Match Type</th><th class="min-w-44 px-3 py-2">Matched By &amp; Date</th></tr></thead><tbody data-history-match-body class="divide-y divide-slate-100">@forelse($completedMatches as $match)<tr data-history-match-row data-history-match-type="{{ $match['match_type'] ?: 'unknown' }}" data-history-match-search="{{ $match['search'] }}"><td class="whitespace-nowrap px-3 py-2">{{ $match['date'] ?: '—' }}</td><td class="px-3 py-2 font-medium text-slate-900">{{ $match['description'] ?: '—' }}</td><td class="whitespace-nowrap px-3 py-2 text-slate-600">{{ $match['reference'] }}</td><td class="px-3 py-2 text-slate-700">{{ $match['linked_record'] }}</td><td class="whitespace-nowrap px-3 py-2 text-right font-medium tabular-nums">₱{{ number_format($match['amount'], 2) }}</td><td class="whitespace-nowrap px-3 py-2">@if($match['match_type'])<span class="inline-flex whitespace-nowrap rounded-full px-2 py-1 text-xs font-semibold {{ $match['match_type'] === 'Auto Match' ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800' }}">{{ $match['match_type'] }}</span>@else<span class="text-slate-400">—</span>@endif</td><td class="px-3 py-2 text-slate-700"><div class="whitespace-nowrap font-medium">{{ $match['matched_by'] }}</div><div class="whitespace-nowrap text-xs text-slate-500">{{ $match['matched_at'] }}</div></td></tr>@empty<tr><td colspan="7" class="px-3 py-10 text-center text-sm text-slate-500">No completed matches are recorded for this period.</td></tr>@endforelse</tbody></table></div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-3 border-t border-slate-200 pt-3 text-xs text-slate-500"><span data-history-match-summary></span><span class="flex items-center gap-1"><button type="button" data-history-match-prev class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Previous</button><span data-history-match-pages class="flex gap-1"></span><button type="button" data-history-match-next class="rounded border px-3 py-1.5 disabled:cursor-not-allowed disabled:opacity-40">Next</button></span></div>
            </section>
        </div>
    </section>

    <footer data-reconciliation-actions class="ml-auto flex w-full max-w-full shrink-0 self-end flex-wrap items-center justify-end gap-2 border-t border-slate-200 bg-white px-4 py-3 sm:w-fit sm:flex-nowrap">
        @if($activePeriod)
            @can('submit', $activePeriod)
                <form method="POST" action="{{ route('bank-reconciliation.periods.submit', $activePeriod) }}">@csrf<button type="submit" class="inline-flex h-9 items-center justify-center rounded-full bg-slate-950 px-5 text-sm font-semibold text-white hover:bg-slate-800 disabled:cursor-not-allowed disabled:opacity-40" @disabled(!$periodSubmitReady)>Submit for Review</button></form>
            @endcan
            @can('approve', $activePeriod)
                <button type="button" data-dialog-open="bank-period-reject-modal" class="inline-flex h-9 items-center justify-center rounded-full border border-rose-300 bg-white px-4 text-sm font-semibold text-rose-700 hover:bg-rose-50">Reject / Return for Correction</button>
                <form method="POST" action="{{ route('bank-reconciliation.periods.approve', $activePeriod) }}">@csrf<button type="submit" class="inline-flex h-9 items-center justify-center rounded-full bg-emerald-700 px-5 text-sm font-semibold text-white hover:bg-emerald-800">Approve &amp; Lock</button></form>
            @endcan
            @can('reopen', $activePeriod)
                <button type="button" data-dialog-open="bank-period-reopen-modal" class="inline-flex h-9 items-center justify-center rounded-full border border-amber-300 bg-amber-50 px-4 text-sm font-semibold text-amber-800 hover:bg-amber-100">Reopen Period</button>
            @endcan
        @endif
    </footer>
    </div>

    @if($activePeriod)
        @can('approve', $activePeriod)
            <dialog id="bank-period-reject-modal" class="bank-modal">
                <form method="POST" action="{{ route('bank-reconciliation.periods.reject', $activePeriod) }}" class="bank-modal-shell">
                    @csrf
                    <header class="bank-modal-header">
                        <h2>Reject &amp; Return for Correction</h2>
                        <button type="button" data-dialog-close="bank-period-reject-modal" aria-label="Close">&times;</button>
                    </header>
                    <div class="bank-modal-body space-y-3">
                        <p class="text-sm text-slate-600">This returns the period to Draft so the preparer can address the issue. A reason is required and is recorded in the audit history.</p>
                        <label class="block space-y-1 text-sm font-semibold text-slate-800">Reason for correction
                            <textarea name="reason" required minlength="3" rows="4" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Explain what needs to be corrected before this period can be resubmitted."></textarea>
                        </label>
                    </div>
                    <footer class="bank-modal-footer">
                        <button type="button" data-dialog-close="bank-period-reject-modal" class="secondary-button">Cancel</button>
                        <button type="submit" class="primary-button bg-rose-700 hover:bg-rose-800">Confirm Rejection</button>
                    </footer>
                </form>
            </dialog>
        @endcan
        @can('reopen', $activePeriod)
            <dialog id="bank-period-reopen-modal" class="bank-modal">
                <form method="POST" action="{{ route('bank-reconciliation.periods.reopen', $activePeriod) }}" class="bank-modal-shell">
                    @csrf
                    <header class="bank-modal-header"><h2>Reopen Reconciliation Period</h2><button type="button" data-dialog-close="bank-period-reopen-modal" aria-label="Close">&times;</button></header>
                    <div class="bank-modal-body space-y-3">
                        <p class="text-sm text-slate-600">Reopening removes the locked state so corrections can be audited. A later period for this bank account must not depend on this period's carry-forward balance.</p>
                        <label class="block space-y-1 text-sm font-semibold text-slate-800">Reason for reopening
                            <textarea name="reason" required minlength="3" rows="4" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Explain the audited correction required for this period."></textarea>
                        </label>
                    </div>
                    <footer class="bank-modal-footer"><button type="button" data-dialog-close="bank-period-reopen-modal" class="secondary-button">Cancel</button><button type="submit" class="primary-button bg-amber-700 hover:bg-amber-800">Confirm Reopen</button></footer>
                </form>
            </dialog>
        @endcan
    @endif

    <template id="bank-reconciliation-workflows">
        <h2>Bank Transactions to Review</h2>
        <h2>Donation Receipts to Match</h2>
        @foreach($ledgerEntries as $entry)
            {{ $entry->description }}
            @php
                $entrySuggestions = $suggestions[$entry->id] ?? collect();
            @endphp
            @if($entrySuggestions->isNotEmpty())
                {{ $entrySuggestions->count() }} suggestion found
            @endif
            @foreach($entrySuggestions as $suggestion)
                {{ $suggestion['contribution']->donor?->full_name }}
                {{ $suggestion['contribution']->receipt_number }}
                {{ $suggestion['reasons'] ? implode(' · ', $suggestion['reasons']) : '' }}
            @endforeach
        @endforeach
        <h2>Bank Withdrawals to Review</h2>
        @foreach($withdrawals as $withdrawal)
            <span>Bank Withdrawal Amount</span> PHP {{ number_format((float) $withdrawal->amount, 2) }}
            <span>Selected Disbursements Total</span>
            <span>Difference</span>
            <span>Discrepancy</span>
            {{ $withdrawal->discrepancy_reason }}
            <span>Ready to Reconcile</span>
            @foreach($withdrawal->matchedDisbursements as $disbursement){{ $disbursement->purpose }}@endforeach
            <span>Save Match Selection</span><span>Confirm Reconciliation</span>
        @endforeach
        <h2>Reconciliation History</h2>
        <span>Date</span><span>Bank Reference</span><span>Type</span><span>Bank Amount</span><span>Matched Amount</span><span>Difference</span><span>Status</span><span>Reconciled By</span><span>View Details</span>
        @foreach($withdrawalHistory as $entry)
            @php
                $matchedTotal = $entry->matchedDisbursements->sum(fn($item) => (float) $item->amount);
            @endphp
            {{ $entry->transaction_date?->format('Y-m-d') }} {{ $entry->reference_number }} {{ $entry->transaction_type }} PHP {{ number_format((float) $entry->amount, 2) }} PHP {{ number_format($matchedTotal, 2) }} PHP {{ number_format((float) $entry->amount - $matchedTotal, 2) }} {{ $entry->status }} {{ $entry->reconciler?->name }} View Details
        @endforeach
    </template>
    <template id="bank-reconciliation-data">
        @foreach($eligibleDisbursements as $disbursement){{ $disbursement->purpose }}@endforeach
        @foreach($history as $entry)
            {{ $entry->description }} {{ $entry->matchedContribution?->donor?->full_name }} {{ $entry->matchedContribution?->receipt_number }}
        @endforeach
        @foreach($withdrawals as $withdrawal)
            @php
                $selectedTotal = $withdrawal->matchedDisbursements->sum(fn($item) => (float) $item->amount);
            @endphp
            PHP {{ number_format($selectedTotal, 2) }} PHP {{ number_format((float) $withdrawal->amount - $selectedTotal, 2) }}
        @endforeach
    </template>
    @if($activePeriod)
    <template id="bank-period-workflow-legacy">
        <section data-bank-period-workflow class="space-y-4 rounded-xl border border-blue-200 bg-blue-50/50 p-4">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div><p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Active reconciliation period</p><h3 class="mt-1 text-lg font-bold text-slate-900">{{ $activePeriod->period_start?->format('M d, Y') }} – {{ $activePeriod->period_end?->format('M d, Y') }}</h3><p class="mt-1 text-sm text-slate-600">Status: <span class="font-semibold capitalize">{{ str_replace('_', ' ', $activePeriod->status) }}</span></p></div>
                <span class="rounded-full bg-white px-3 py-1.5 text-xs font-semibold capitalize text-blue-800 shadow-sm">{{ str_replace('_', ' ', $activePeriod->status) }}</span>
            </div>
            <div class="rounded-lg border border-white bg-white p-3"><div class="mb-3 flex items-center justify-between gap-3"><h4 class="text-sm font-semibold text-slate-900">Your workflow progress</h4><span class="text-xs font-semibold text-slate-500">{{ $activePeriod->status === 'draft' ? ($periodBalancesReady && $unmatchedBlockingSubmissionCount === 0 && $step3BlockingCount === 0 ? '4 of 5 ready' : 'In progress') : 'Submitted for review' }}</span></div><ol class="grid gap-2 text-xs sm:grid-cols-5"><li class="rounded border border-emerald-200 bg-emerald-50 p-2 font-semibold text-emerald-800">1. Period selected</li><li class="rounded border border-slate-200 p-2 {{ $unmatchedBlockingSubmissionCount === 0 ? 'bg-emerald-50 font-semibold text-emerald-800' : 'bg-slate-50 text-slate-600' }}">2. Match transactions</li><li class="rounded border border-slate-200 p-2 {{ $step3BlockingCount === 0 ? 'bg-emerald-50 font-semibold text-emerald-800' : 'bg-amber-50 font-semibold text-amber-800' }}">3. Resolve discrepancies</li><li class="rounded border border-slate-200 p-2 {{ $periodBalancesReady ? 'bg-emerald-50 font-semibold text-emerald-800' : 'bg-slate-50 text-slate-600' }}">4. Review balances</li><li class="rounded border border-slate-200 p-2 {{ $activePeriod->isReadyForReview() || $activePeriod->isApproved() ? 'bg-emerald-50 font-semibold text-emerald-800' : 'bg-slate-50 text-slate-600' }}">5. Admin review</li></ol></div>
            <div class="grid gap-2 sm:grid-cols-3"><div class="rounded-lg border border-white bg-white p-3"><p class="text-xs text-slate-500">Starting bank balance</p><p class="mt-1 text-lg font-bold text-slate-900">PHP {{ number_format((float) $activePeriod->opening_balance, 2) }}</p></div><div class="rounded-lg border border-white bg-white p-3"><p class="text-xs text-slate-500">Incoming / outgoing</p><p class="mt-1 text-sm font-semibold text-slate-900">+ PHP {{ number_format((float) $activePeriod->calculated_bank_cash_in, 2) }} / − PHP {{ number_format((float) $activePeriod->calculated_bank_cash_out, 2) }}</p></div><div class="rounded-lg border border-white bg-white p-3"><p class="text-xs text-slate-500">Remaining bank balance</p><p class="mt-1 text-lg font-bold text-slate-900">{{ $activePeriod->bank_ending_balance === null ? 'Not entered' : 'PHP '.number_format((float) $activePeriod->bank_ending_balance, 2) }}</p></div><div class="rounded-lg border border-white bg-white p-3"><p class="text-xs text-slate-500">Adjusted bank balance</p><p class="mt-1 text-lg font-bold text-slate-900">{{ $activePeriod->adjusted_bank_balance === null ? 'Not calculated' : 'PHP '.number_format((float) $activePeriod->adjusted_bank_balance, 2) }}</p></div><div class="rounded-lg border border-white bg-white p-3"><p class="text-xs text-slate-500">Adjusted ledger balance</p><p class="mt-1 text-lg font-bold text-slate-900">PHP {{ number_format((float) $activePeriod->financial_ledger_ending_balance, 2) }}</p></div><div class="rounded-lg border border-white bg-white p-3"><p class="text-xs text-slate-500">Difference</p><p class="mt-1 text-lg font-bold {{ $periodBalancesReady ? 'text-emerald-700' : 'text-amber-700' }}">{{ $periodDifference === null ? 'Not calculated' : 'PHP '.number_format((float) $periodDifference, 2) }}</p></div></div>
            @can('update', $activePeriod)
                <form method="POST" action="{{ route('bank-reconciliation.periods.update', $activePeriod) }}" class="grid gap-3 rounded-lg border border-white bg-white p-3 sm:grid-cols-[1fr_1fr_auto] sm:items-end">@csrf @method('PATCH')<label class="text-sm font-semibold text-slate-800">Starting bank balance<input name="opening_balance" type="number" min="0" step="0.01" value="{{ $activePeriod->opening_balance }}" required class="mt-1 w-full rounded border-slate-300 text-sm"></label><label class="text-sm font-semibold text-slate-800">Remaining bank balance<input name="bank_ending_balance" type="number" min="0" step="0.01" value="{{ $activePeriod->bank_ending_balance }}" required class="mt-1 w-full rounded border-slate-300 text-sm"></label><button type="submit" class="secondary-button whitespace-nowrap">Recalculate balances</button></form>
            @endcan
            <div class="rounded-lg border border-blue-200 bg-white p-3 text-sm"><strong>Next required action:</strong> <span>{{ $activePeriod->isDraft() ? ($submissionBlockingCount > 0 || $unmatchedBlockingSubmissionCount > 0 ? 'Resolve or obtain Admin acceptance for the remaining discrepancy or matching blockers.' : ($periodBalancesReady ? 'Submit this period for independent Admin review.' : 'Verify the bank ending balance until the adjusted bank and ledger balances agree.')) : ($activePeriod->isReadyForReview() ? 'An independent Admin must review and approve or reject this period.' : ($activePeriod->isApproved() ? 'This period is approved and locked.' : 'Review the current period status.')) }}</span></div>
            @can('submit', $activePeriod)
                <form method="POST" action="{{ route('bank-reconciliation.periods.submit', $activePeriod) }}" class="space-y-2">@csrf<button type="submit" class="primary-button w-full justify-center" @disabled(!$periodSubmitReady)>Submit for Admin Review</button>@if(!$periodSubmitReady)<div class="space-y-1 text-xs text-amber-700"><p class="font-semibold">Submission is blocked by:</p><ul class="list-disc pl-5">@if(!$periodBalancesReady)<li>Balances do not agree: adjusted bank balance is {{ $activePeriod->adjusted_bank_balance === null ? 'not calculated' : 'PHP '.number_format((float) $activePeriod->adjusted_bank_balance, 2) }}, adjusted ledger balance is {{ $activePeriod->adjusted_book_balance === null ? 'not calculated' : 'PHP '.number_format((float) $activePeriod->adjusted_book_balance, 2) }}, difference is {{ $periodDifference === null ? 'not calculated' : 'PHP '.number_format((float) $periodDifference, 2) }}.</li>@endif @if($unmatchedBlockingSubmissionCount)<li>{{ $unmatchedBlockingSubmissionCount }} bank movement(s) still require matching or an Admin-accepted discrepancy explanation.</li>@endif @if($submissionBlockingCount)<li>{{ $submissionBlockingCount }} discrepancy report(s) still require resolution or Admin acceptance.</li>@endif</ul></div>@endif</form>
            @endcan
            @can('approve', $activePeriod)
                <div class="grid gap-2 sm:grid-cols-2"><form method="POST" action="{{ route('bank-reconciliation.periods.approve', $activePeriod) }}">@csrf<button type="submit" class="primary-button w-full justify-center">Approve &amp; Lock Period</button></form><form method="POST" action="{{ route('bank-reconciliation.periods.reject', $activePeriod) }}" class="space-y-2"><input name="reason" required placeholder="Reason for correction" class="w-full rounded border-slate-300 text-sm"><button type="submit" class="secondary-button w-full justify-center text-rose-700">Reject for Correction</button></form></div>
            @endcan
        </section>
    </template>
    @endif
    @if($latestReconciliationPeriod)
    <div id="discrepancy-data-source" hidden>
        <div class="bank-modal-shell">
            <header class="bank-modal-header">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Reconciliation review</p>
                    <h2>Discrepancy data</h2>
                    <p>Supporting data for discrepancy actions.</p>
                </div>
                <span></span>
            </header>
            <div class="bank-modal-body space-y-4">
        @php
            $discrepancyReports = $latestReconciliationPeriod->discrepancies;
            $unresolvedDiscrepancyReports = $discrepancyReports->whereNotIn('resolution_status', ['resolved', 'accounted']);
            $resolvedReviewCount = $discrepancyReports->count() - $unresolvedDiscrepancyReports->count();
            $pendingReviewCount = $unresolvedDiscrepancyReports->filter(fn ($report) => ! in_array($report->admin_review_status, ['accepted', 'correction_requested'], true))->count();
            $acceptedReviewCount = $unresolvedDiscrepancyReports->where('admin_review_status', 'accepted')->count();
            $correctionReviewCount = $unresolvedDiscrepancyReports->where('admin_review_status', 'correction_requested')->count();
            $discrepancyReportData = $discrepancyReports->map(fn ($report) => ['type' => $report->typeLabel(), 'explanation' => $report->explanation, 'amount' => 'PHP '.number_format((float) $report->amount, 2), 'evidence' => $report->evidence_reference ?: ($report->evidence_path ? 'Attached file' : 'Not provided'), 'reporter' => $report->reporter?->name ?: 'Not recorded', 'reviewer' => $report->adminReviewer?->name ?: 'Not reviewed', 'reviewed_at' => $report->admin_reviewed_at?->format('M d, Y h:i A') ?: 'Not reviewed', 'decision' => $report->admin_review_status === 'accepted' ? 'Accepted' : ($report->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending Review'), 'remarks' => $report->admin_review_note ?: 'No Admin remarks recorded.', 'resolution_status' => ucfirst((string) $report->resolution_status), 'resolution_explanation' => $report->resolution_explanation, 'resolution_evidence' => $report->resolution_evidence_path ? 'Attached resolution evidence' : null, 'resolution_evidence_url' => $report->resolution_evidence_path ? route('bank-reconciliation.discrepancies.resolution-evidence', [$latestReconciliationPeriod, $report]) : null, 'resolved_by' => $report->resolver?->name ?: null, 'resolved_at' => $report->resolved_at?->format('M d, Y h:i A'), 'resolve_url' => route('bank-reconciliation.discrepancies.resolve', [$latestReconciliationPeriod, $report]), 'can_review' => $canReviewDiscrepancies && in_array($report->admin_review_status, [null, 'pending'], true) && ! $latestReconciliationPeriod->isApproved(), 'review_accepted_url' => $canReviewDiscrepancies ? route('bank-reconciliation.discrepancies.review', [$latestReconciliationPeriod, $report, 'accepted']) : null, 'review_correction_url' => $canReviewDiscrepancies ? route('bank-reconciliation.discrepancies.review', [$latestReconciliationPeriod, $report, 'correction_requested']) : null]);
        @endphp
        <div class="grid grid-cols-2 gap-2" aria-label="Discrepancy report summary">
            <button type="button" data-discrepancy-filter="pending" class="discrepancy-filter-card rounded-lg border border-amber-200 bg-amber-50 p-2 text-left text-xs" aria-pressed="false"><span class="block font-semibold text-amber-800">Pending Review</span><span class="mt-1 block text-lg font-bold text-amber-950">{{ $pendingReviewCount }}</span></button>
            <button type="button" data-discrepancy-filter="correction_requested" class="discrepancy-filter-card rounded-lg border border-rose-200 bg-rose-50 p-2 text-left text-xs" aria-pressed="false"><span class="block font-semibold text-rose-800">Correction Required</span><span class="mt-1 block text-lg font-bold text-rose-950">{{ $correctionReviewCount }}</span></button>
            <button type="button" data-discrepancy-filter="accepted" class="discrepancy-filter-card rounded-lg border border-blue-200 bg-blue-50 p-2 text-left text-xs" aria-pressed="false"><span class="block font-semibold text-blue-800">Accepted</span><span class="mt-1 block text-lg font-bold text-blue-950">{{ $acceptedReviewCount }}</span></button>
            <button type="button" data-discrepancy-filter="resolved" class="discrepancy-filter-card rounded-lg border border-emerald-200 bg-emerald-50 p-2 text-left text-xs" aria-pressed="false"><span class="block font-semibold text-emerald-800">Resolved</span><span class="mt-1 block text-lg font-bold text-emerald-950">{{ $resolvedReviewCount }}</span></button>
        </div>
        <label class="block text-sm font-semibold text-slate-800">Search reports<input type="search" data-discrepancy-search placeholder="Search type, explanation, reporter, or amount" class="mt-1 w-full rounded-lg border-slate-300 text-sm"></label>
        @php
            $discrepancyReportData = $discrepancyReportData->values();
            foreach ($discrepancyReports as $reportIndex => $report) {
                $bankEntry = $report->bankLedgerEntry;
                $contribution = $bankEntry?->matchedContribution ?: ($report->system_record_type === 'contribution' ? $report->systemRecord : null);
                $disbursement = $bankEntry?->matchedDisbursements?->first() ?: ($report->system_record_type === 'cash_disbursement' ? $report->systemRecord : null);
                $payment = $disbursement?->payment;
                $reportDate = $bankEntry?->transaction_date ?: ($contribution?->received_at ?: $payment?->payment_date);
                $reportReference = $report->evidence_reference ?: ($bankEntry?->reference_number ?: ($contribution?->check_number ?: ($contribution?->reference_number ?: $payment?->reference_number)));
                $discrepancyReportData[$reportIndex] = array_merge($discrepancyReportData[$reportIndex] ?? [], [
                    'type' => $discrepancyTypeLabels[$report->type] ?? \Illuminate\Support\Str::title(str_replace('_', ' ', (string) $report->type)),
                    'date' => $reportDate?->format('M d, Y'),
                    'reference' => $reportReference,
                    'amount' => '₱'.number_format((float) $report->amount, 2),
                ]);
            }
        @endphp
        <script type="application/json" id="discrepancy-report-data">@json($discrepancyReportData)</script>
        <section data-discrepancy-panel class="space-y-4 rounded-xl border border-amber-200 bg-amber-50/60 p-4">
            <div class="flex items-start justify-between gap-3">
                <div><h3>Discrepancy records</h3></div>
                <span class="rounded-full {{ auth()->user()->can('reviewDiscrepancy', $latestReconciliationPeriod) ? 'bg-blue-100 text-blue-800' : 'bg-amber-100 text-amber-800' }} px-2.5 py-1 text-xs font-semibold">{{ auth()->user()->can('reviewDiscrepancy', $latestReconciliationPeriod) ? 'Admin review' : 'Draft period' }}</span>
            </div>
            <p class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-xs leading-5 text-blue-900"><strong>Admin approval</strong> confirms that the explanation is acceptable. <strong>Final resolution</strong> is separate: an item is complete only when it is resolved/accounted, or when an eligible timing item is approved, explained (or has a valid transaction reference), and marked for carry-forward. A separate evidence file is optional.</p>
            @if($errors->hasAny(['type', 'classification', 'amount', 'explanation', 'evidence_reference', 'resolution_status', 'adjustment_amount', 'carry_forward']))
                <div class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700" role="alert">Please correct the highlighted discrepancy fields before recording it.</div>
            @endif
            <div class="space-y-2" data-discrepancy-list>
                @forelse($latestReconciliationPeriod->discrepancies as $discrepancy)
                    <article class="rounded-lg border border-white bg-white p-3 text-sm"><div class="flex flex-wrap items-center justify-between gap-2"><strong>{{ $discrepancy->typeLabel() }}</strong><div class="flex flex-wrap gap-1.5"><span class="rounded-full bg-slate-100 px-2 py-1 text-xs font-semibold capitalize">{{ $discrepancy->resolution_status }}</span><span class="rounded-full px-2 py-1 text-xs font-semibold capitalize {{ $discrepancy->admin_review_status === 'accepted' ? 'bg-emerald-100 text-emerald-800' : ($discrepancy->admin_review_status === 'correction_requested' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800') }}">{{ str_replace('_', ' ', $discrepancy->admin_review_status ?: 'pending') }}</span></div></div><p class="mt-1 text-slate-600">{{ $discrepancy->explanation }}</p><p class="mt-1 text-xs text-slate-500">PHP {{ number_format((float) $discrepancy->amount, 2) }} · Reported by: {{ $discrepancy->reporter?->name ?: 'Not recorded' }} · Evidence: {{ $discrepancy->evidence_reference ?: ($discrepancy->evidence_path ? 'Attached file' : 'Not provided') }}</p>@if($discrepancy->admin_review_note)<p class="mt-1 text-xs text-slate-500">Admin note: {{ $discrepancy->admin_review_note }}</p>@endif<div class="mt-2 flex flex-wrap items-center gap-2">@if($discrepancy->resolution_status === 'unresolved' && auth()->user()->can('prepare', \App\Models\BankReconciliation::class))<button type="button" data-edit-discrepancy data-edit-action="{{ route('bank-reconciliation.discrepancies.update', [$latestReconciliationPeriod, $discrepancy]) }}" data-edit-type="{{ $discrepancy->type }}" data-edit-custom-type="{{ $discrepancy->custom_type }}" data-edit-classification="{{ $discrepancy->classification }}" data-edit-amount="{{ $discrepancy->amount }}" data-edit-explanation="{{ $discrepancy->explanation }}" data-edit-reference="{{ $discrepancy->evidence_reference }}" class="text-xs font-semibold text-blue-700">Update report</button>@endif @can('reviewDiscrepancy', $latestReconciliationPeriod)<form method="POST" action="{{ route('bank-reconciliation.discrepancies.review', [$latestReconciliationPeriod, $discrepancy, 'accepted']) }}">@csrf<button type="submit" class="rounded border border-emerald-200 px-2 py-1 text-xs font-semibold text-emerald-700 hover:bg-emerald-50">Accept Explanation</button></form><form method="POST" action="{{ route('bank-reconciliation.discrepancies.review', [$latestReconciliationPeriod, $discrepancy, 'correction_requested']) }}" class="flex items-center gap-1">@csrf<input name="note" placeholder="Correction note (optional)" class="w-44 rounded border-slate-300 px-2 py-1 text-xs"><button type="submit" class="rounded border border-rose-200 px-2 py-1 text-xs font-semibold text-rose-700 hover:bg-rose-50">Request Correction</button></form>@endcan</div></article>
                @empty
                    <p class="rounded-lg border border-dashed border-amber-300 bg-white p-3 text-sm text-slate-600">No discrepancies have been recorded for this period yet.</p>
                @endforelse
            </div>
            @if(false)
            @can('prepare', \App\Models\BankReconciliation::class)
                <form id="discrepancy-create-form" method="POST" action="{{ route('bank-reconciliation.discrepancies.store', $latestReconciliationPeriod) }}" enctype="multipart/form-data" class="space-y-3 rounded-lg border border-white bg-white p-3" data-discrepancy-form>
                    @csrf
                    <div class="grid gap-3 sm:grid-cols-2">
                    <label class="space-y-1 text-sm font-semibold text-slate-800">Discrepancy type<select name="type" required class="mt-1 w-full rounded border-slate-300 text-sm"><option value="">Select a type</option><option value="bank_charge">Bank Service Charge / Fee</option><option value="interest">Bank Interest Earned</option><option value="outstanding_check">Outstanding Check</option><option value="deposit_in_transit">Deposit in Transit</option><option value="cash_not_deposited">Cash Not Yet Deposited</option><option value="recording_error">Recording / Encoding Error</option><option value="unidentified_transaction">Unidentified Transaction</option></select><span class="block text-xs font-normal leading-5 text-slate-500">Choose the reason the bank and records differ.</span></label>
                        <label class="space-y-1 text-sm font-semibold text-slate-800">Classification<select name="classification" required class="mt-1 w-full rounded border-slate-300 text-sm"><option value="">Select a classification</option><option value="timing_difference">Timing Difference</option><option value="accounting_adjustment">Accounting Adjustment</option></select><span class="block text-xs font-normal leading-5 text-slate-500">Timing items can carry forward; accounting adjustments affect the adjusted balance.</span></label>
                        <label class="space-y-1 text-sm font-semibold text-slate-800">Amount<input name="amount" type="number" min="0.01" step="0.01" value="{{ old('amount') }}" required class="mt-1 w-full rounded border-slate-300 text-sm"><span class="block text-xs font-normal leading-5 text-slate-500">Enter the exact difference shown on the statement.</span></label>
                        <label class="space-y-1 text-sm font-semibold text-slate-800">Evidence reference <span class="font-normal text-slate-500">(Optional)</span><input name="evidence_reference" value="{{ old('evidence_reference') }}" placeholder="e.g. CHG-26001 or CHECK-102" class="mt-1 w-full rounded border-slate-300 text-sm"><input type="file" name="supporting_evidence" accept=".pdf,.jpg,.jpeg,.png" class="mt-2 block w-full rounded border border-slate-300 bg-white px-2 py-1.5 text-sm"><span class="block text-xs font-normal leading-5 text-slate-500">Attach evidence when available; timing items still require a usable reference before approval.</span></label>
                    </div>
                    <label class="block space-y-1 text-sm font-semibold text-slate-800">Explanation<textarea name="explanation" rows="3" required class="mt-1 w-full rounded border-slate-300 text-sm" placeholder="Explain what happened and what should be investigated.">{{ old('explanation') }}</textarea></label>
                    <div class="grid gap-3 sm:grid-cols-2"><label class="space-y-1 text-sm font-semibold text-slate-800">Resolution status<select name="resolution_status" required class="mt-1 w-full rounded border-slate-300 text-sm"><option value="unresolved" @selected(old('resolution_status', 'unresolved') === 'unresolved')>Unresolved — needs investigation</option><option value="accounted" @selected(old('resolution_status') === 'accounted')>Accounted — documented adjustment</option><option value="resolved" @selected(old('resolution_status') === 'resolved')>Resolved — evidence confirms the cause</option></select><span class="block text-xs font-normal leading-5 text-slate-500">New discrepancies default to unresolved. Do not close an item without evidence.</span></label><label class="space-y-1 text-sm font-semibold text-slate-800">Adjustment amount <input name="adjustment_amount" type="number" step="0.01" value="{{ old('adjustment_amount') }}" placeholder="Only for accounting adjustments" class="mt-1 w-full rounded border-slate-300 text-sm"><span class="block text-xs font-normal leading-5 text-slate-500">Leave blank for timing differences.</span></label></div>
                    <label class="flex items-start gap-2 text-sm text-slate-700"><input type="hidden" name="carry_forward" value="0"><input type="checkbox" name="carry_forward" value="1" @checked(old('carry_forward')) class="mt-1"><span><strong>Carry forward</strong><span class="block text-xs leading-5 text-slate-500">Use for an unresolved timing difference that should be checked in the next period.</span></span></label>
                </form>
            @endcan
            @endif
        </section>
            </div>
            <footer></footer>
        </div>
    </div>
    <dialog id="bank-discrepancy-details-modal" class="bank-modal">
        <div class="bank-modal-shell">
            <header class="bank-modal-header"><div><p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Discrepancy report</p><h2 data-discrepancy-detail-title>Report details</h2></div><button type="button" data-dialog-close="bank-discrepancy-details-modal" aria-label="Close">&times;</button></header>
            <div class="bank-modal-body space-y-4"><dl class="grid gap-x-6 gap-y-4 text-sm sm:grid-cols-2"><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Discrepancy type</dt><dd data-detail-field="type" class="mt-1 font-semibold text-slate-900"></dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</dt><dd data-detail-field="amount" class="mt-1 font-semibold tabular-nums text-slate-900"></dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Transaction date</dt><dd data-detail-field="date" class="mt-1 text-slate-700"></dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reference / Check Number</dt><dd data-detail-field="reference" class="mt-1 text-slate-700"></dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Admin decision</dt><dd data-detail-field="decision" class="mt-1 font-semibold text-slate-900"></dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Decision date</dt><dd data-detail-field="reviewed_at" class="mt-1 text-slate-700"></dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Reviewer</dt><dd data-detail-field="reviewer" class="mt-1 text-slate-700"></dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Evidence</dt><dd data-detail-field="evidence" class="mt-1 text-slate-700"></dd></div></dl><section class="rounded-lg border border-slate-200 bg-slate-50 p-3"><h3 class="text-sm font-semibold text-slate-900">Explanation</h3><p data-detail-field="explanation" class="mt-1 whitespace-pre-wrap text-sm text-slate-700"></p></section><section class="rounded-lg border border-blue-200 bg-blue-50 p-3"><h3 class="text-sm font-semibold text-blue-900">Admin remarks</h3><p data-detail-field="remarks" class="mt-1 whitespace-pre-wrap text-sm text-blue-900"></p></section>@if($isAdmin && $canReviewDiscrepancies)<section data-admin-review-panel hidden class="rounded-lg border border-indigo-200 bg-indigo-50 p-3"><h3 class="text-sm font-semibold text-indigo-950">Admin Decision</h3><p class="mt-1 text-xs text-indigo-800">Record the review decision for this discrepancy. Accounting adjustments accepted here are reflected in the Annex 11 adjusted balance.</p><form method="POST" action="#" data-admin-review-form class="mt-3 space-y-3">@csrf<label class="block text-sm font-semibold text-slate-800">Decision<select data-admin-review-decision required class="mt-1 w-full rounded-lg border-slate-300 text-sm"><option value="">Select a decision</option><option value="accepted">Accept &amp; Account</option><option value="correction_requested">Reject / Return to Staff</option></select></label><label class="block text-sm font-semibold text-slate-800">Admin remarks <span data-admin-review-note-optional class="font-normal text-slate-500">(optional when accepting)</span><textarea name="note" data-admin-review-note rows="3" maxlength="5000" class="mt-1 w-full rounded-lg border-slate-300 text-sm" placeholder="Required when returning this report to Staff."></textarea></label><p data-admin-review-error hidden class="rounded bg-rose-50 p-2 text-xs font-semibold text-rose-700" role="alert"></p><div class="flex justify-end"><button type="submit" data-admin-review-submit class="primary-button">Save Admin Decision</button></div></form></section>@endif</div>
            <footer class="bank-modal-footer"><button type="button" data-dialog-close="bank-discrepancy-details-modal" class="secondary-button">Close</button></footer>
        </div>
    </dialog>
    <dialog id="bank-discrepancy-resolve-modal" class="bank-modal">
        <form method="POST" enctype="multipart/form-data" class="bank-modal-shell" data-discrepancy-resolve-form>
            @csrf
            <header class="bank-modal-header discrepancy-modal-header"><div><p class="discrepancy-modal-kicker">Verified corrective action</p><h2>Resolve Discrepancy</h2><p class="mt-1 text-sm font-normal text-slate-500">Document what was corrected. This does not clear a bank transaction or change reconciliation balances.</p></div><button type="button" data-dialog-close="bank-discrepancy-resolve-modal" aria-label="Close">&times;</button></header>
            <div class="bank-modal-body discrepancy-modal-body space-y-4"><section class="discrepancy-modal-summary"><div class="min-w-0"><strong data-resolve-summary-type>Discrepancy</strong><span data-resolve-summary-amount>Amount: —</span><span data-resolve-summary-decision>Admin decision: Accepted</span></div></section><section class="discrepancy-modal-section"><div class="discrepancy-modal-section-title"><h3>Resolution Details</h3></div><label class="discrepancy-modal-field">Explain the corrective action<textarea name="resolution_explanation" required rows="4" data-resolution-explanation placeholder="Describe what was corrected and how it was verified."></textarea></label></section><section class="discrepancy-modal-section"><div class="discrepancy-modal-section-title"><h3>Supporting Evidence <span>(Optional)</span></h3></div><label class="discrepancy-upload-zone" data-resolution-dropzone><input type="file" name="resolution_evidence" accept=".pdf,.jpg,.jpeg,.png" class="sr-only" data-resolution-file><strong>Drop a file here or browse</strong><span>PDF, JPG, or PNG · max 10 MB</span></label><p data-resolution-file-preview hidden class="mt-2 rounded bg-slate-50 p-2 text-xs text-slate-700"></p><button type="button" data-resolution-file-remove hidden class="text-xs font-semibold text-rose-700">Remove evidence</button></section></div>
            <footer class="bank-modal-footer discrepancy-modal-footer"><button type="button" data-dialog-close="bank-discrepancy-resolve-modal" class="secondary-button">Cancel</button><button type="submit" class="primary-button">Save Resolution</button></footer>
        </form>
    </dialog>
    @endif
    @if($activePeriod?->isDraft())
    <dialog id="unmatched-system-record-modal" class="bank-modal">
        <form method="POST" action="{{ route('bank-reconciliation.discrepancies.store', $activePeriod) }}" enctype="multipart/form-data" class="bank-modal-shell" data-unmatched-record-form data-create-action="{{ route('bank-reconciliation.discrepancies.store', $activePeriod) }}" data-discrepancy-context="all">
            @csrf
            <input type="hidden" name="_method" data-unmatched-method value="POST">
            <header class="bank-modal-header discrepancy-modal-header"><div class="flex min-w-0 items-start gap-3"><span class="discrepancy-modal-icon discrepancy-modal-icon--header"><x-icon name="document" class="h-6 w-6" /></span><div class="min-w-0"><p class="discrepancy-modal-kicker">Outstanding System Record</p><h2>Report Unmatched Record</h2><p class="mt-1 text-sm font-normal text-slate-500">You are documenting why no matching LANDBANK transaction is available.</p></div></div><button type="button" data-dialog-close="unmatched-system-record-modal" aria-label="Close" class="discrepancy-modal-close">&times;</button></header>
            <div class="bank-modal-body discrepancy-modal-body">
                <section class="discrepancy-modal-summary" aria-label="Selected record summary"><span class="discrepancy-modal-icon"><x-icon name="banknotes" class="h-5 w-5" /></span><div class="min-w-0"><strong data-unmatched-record-label>Selected system record</strong><span data-unmatched-record-amount>Amount: PHP 0.00</span><span class="discrepancy-modal-note"><x-icon name="alert-circle" class="h-3.5 w-3.5" />No bank transaction will be created or cleared by this action.</span></div></section>
                <section class="discrepancy-modal-section"><div class="discrepancy-modal-section-title"><span class="discrepancy-modal-icon"><x-icon name="document" class="h-4 w-4" /></span><h3>Discrepancy Details</h3></div><label class="discrepancy-modal-field">Discrepancy Type<select name="type" data-unmatched-type required><option value="">Select a reason</option><option value="bank_charge" data-description="A fee or service charge deducted by the bank.">Bank Charge</option><option value="deposit_in_transit" data-description="A recorded deposit that has not appeared in the bank yet.">Deposit in Transit</option><option value="cash_not_deposited" data-description="Cash recorded in the system that has not been deposited yet.">Cash Not Yet Deposited</option><option value="outstanding_check" data-description="A recorded payment that has not cleared the bank yet.">Outstanding Check</option><option value="recording_error" data-description="The bank or system record may contain an incorrect amount or detail.">Recording Error</option><option value="unidentified_transaction" data-description="A bank transaction that cannot yet be linked to a system record.">Unidentified Transaction</option><option value="other" data-description="A different reason that you will describe below.">Others (Please Specify)</option></select><span data-unmatched-reason-help class="discrepancy-modal-help">Choose the reason that best describes why the record has no valid match.</span><span class="hidden discrepancy-custom-type-wrap" data-custom-type-wrap><span class="discrepancy-custom-type-label">Specify Discrepancy Type</span><input name="custom_type" data-custom-type placeholder="e.g. Duplicate bank posting"><span class="discrepancy-modal-help">Use a short, clear name for the reason.</span></span></label></section>
                <input type="hidden" name="classification" data-unmatched-classification value="timing_difference">
                <input type="hidden" name="amount" data-unmatched-amount value="">
                <input type="hidden" name="resolution_status" value="unresolved">
                <input type="hidden" name="carry_forward" data-unmatched-carry-forward value="1">
                <input type="hidden" name="bank_ledger_entry_id" data-unmatched-bank-entry>
                <input type="hidden" name="system_record_type" data-unmatched-system-type>
                <input type="hidden" name="system_record_id" data-unmatched-system-id>
                <section class="discrepancy-modal-section"><div class="discrepancy-modal-section-title"><span class="discrepancy-modal-icon"><x-icon name="edit" class="h-4 w-4" /></span><h3>Explanation</h3></div><label class="discrepancy-modal-field"><textarea name="explanation" required rows="4" placeholder="Describe what happened, what should be checked, and the next review step..."></textarea><span class="discrepancy-modal-help">Include what happened, what should be checked, and the next review step (e.g., verify with the donor, check supporting documents, etc.).</span></label></section>
                <section class="discrepancy-modal-section" data-evidence-uploader><div class="discrepancy-modal-section-title"><span class="discrepancy-modal-icon"><x-icon name="upload" class="h-4 w-4" /></span><h3>Supporting Evidence <span>(Optional)</span></h3></div><input type="file" name="supporting_evidence" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png" class="sr-only" data-evidence-input><button type="button" class="discrepancy-upload-zone" data-evidence-dropzone><x-icon name="upload" class="h-7 w-7" /><strong>Drag and drop a file here, or <u>browse</u> to upload</strong><span>Allowed file types: PDF, JPG, PNG.</span></button><p class="hidden discrepancy-upload-error" data-evidence-error role="alert"></p><div class="hidden discrepancy-upload-list" data-evidence-list></div><label class="discrepancy-modal-field discrepancy-evidence-reference">Evidence reference <span>(Optional)</span><input name="evidence_reference" placeholder="Optional bank reference or document name"></label></section>
                <section class="discrepancy-next-step"><span class="discrepancy-modal-icon"><x-icon name="alert-circle" class="h-4 w-4" /></span><div><h3>What happens next</h3><ul><li>The record will be flagged as a discrepancy in your bank reconciliation.</li><li>No bank transaction will be created or cleared.</li><li>It will be routed for further review based on your explanation and any supporting evidence.</li></ul></div></section>
            </div>
            <footer class="bank-modal-footer discrepancy-modal-footer"><button type="button" data-dialog-close="unmatched-system-record-modal" class="secondary-button discrepancy-cancel">Cancel</button><button type="submit" data-unmatched-submit class="primary-button discrepancy-submit">Report Discrepancy</button></footer>
        </form>
    </dialog>
    @endif
    @can('import', \App\Models\BankLedgerEntry::class)
    <dialog id="bank-import-modal" class="bank-modal"><form method="POST" action="{{ route('bank-reconciliation.import') }}" enctype="multipart/form-data" class="bank-modal-shell">@csrf<input type="hidden" name="replace_statement" value="{{ old('replace_statement', '0') }}" data-bank-replace-flag>
        @if($activePeriod)
            <input type="hidden" name="period_id" value="{{ $activePeriod->id }}">
        @endif
        <header class="bank-modal-header"><div><p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Official LANDBANK statement</p><h2>Upload bank statement</h2><p class="mt-1 text-sm font-normal text-slate-500">Upload the original statement for the active draft reconciliation.</p></div><button type="button" data-dialog-close="bank-import-modal">&times;</button></header><div class="bank-modal-body space-y-4"><p class="rounded-lg border border-blue-200 bg-blue-50 p-3 text-sm text-blue-900"><strong>Upload the original official LANDBANK statement</strong>. CSV, TXT, and XLSX files are parsed from their transaction columns. Text-based PDFs are parsed locally into transaction rows; image-only PDFs are stored for preview and require the Add Statement Transaction control. No OCR is used. Maximum file size: 10 MB.</p><div data-bank-dropzone role="button" tabindex="0" class="rounded-xl border-2 border-dashed border-slate-300 bg-slate-50 p-8 text-center transition hover:border-blue-500 hover:bg-blue-50"><input type="file" name="statement" accept=".csv,.txt,.xlsx,.pdf" required data-bank-file class="sr-only"><p class="font-semibold text-slate-800">Drop statement here</p><p class="mt-1 text-xs text-slate-500">or browse files · CSV, TXT, XLSX, or PDF · max 10 MB</p></div><p data-bank-file-info hidden class="rounded border p-3 text-sm"><span data-bank-file-name></span><button type="button" data-bank-remove class="float-right text-rose-700">Remove</button></p><p data-bank-error hidden class="rounded bg-rose-50 p-3 text-sm text-rose-700"></p>@error('statement')<p class="rounded bg-rose-50 p-3 text-sm text-rose-700">{{ $message }}</p>@enderror<p data-bank-preview hidden data-bank-preview-summary class="rounded bg-slate-50 p-3 text-sm"></p></div><footer class="bank-modal-footer"><button type="button" data-dialog-close="bank-import-modal" class="secondary-button">Cancel</button><button type="submit" data-bank-submit disabled class="primary-button">Validate and import</button></footer></form></dialog>
    @endcan

    <dialog id="new-bank-period-modal" class="bank-modal"><form method="POST" action="{{ route('bank-reconciliation.periods.store') }}" class="bank-modal-shell" data-new-period-form>@csrf<header class="bank-modal-header"><div class="flex items-start gap-3"><span class="period-modal-icon" aria-hidden="true">⌂</span><div><h2>New Reconciliation Period</h2><p class="mt-1 text-sm font-normal text-slate-500">Set up the month, account, and balances for reconciliation.</p></div></div><button type="button" data-dialog-close="new-bank-period-modal" aria-label="Close">&times;</button></header><div class="bank-modal-body space-y-4"><div class="period-alert period-alert-info"><span class="period-alert-icon" aria-hidden="true">ⓘ</span><p><strong>Draft periods can be resumed later.</strong> You can add the ending balance once it is available from the LANDBANK statement.</p></div><p data-period-state-message hidden class="period-alert period-alert-warning"><span class="period-alert-icon" aria-hidden="true">⚠</span><span></span></p><section class="period-modal-section"><div class="period-section-heading"><span class="period-section-icon" aria-hidden="true">▣</span><h3>Period Details</h3></div><div class="grid gap-4 p-4 sm:grid-cols-2"><label class="space-y-1 text-sm font-semibold text-slate-800">Month<select name="period_month" required data-period-month class="mt-1 h-11 w-full rounded-lg border-slate-300 bg-white text-sm"><option value="">Select month</option>@for($month = 1; $month <= 12; $month++)<option value="{{ $month }}" @selected($month === now()->month)>{{ now()->setMonth($month)->format('F') }}</option>@endfor</select>@error('period_month')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="space-y-1 text-sm font-semibold text-slate-800">Year<select name="period_year" required data-period-year class="mt-1 h-11 w-full rounded-lg border-slate-300 bg-white text-sm"><option value="">Select year</option>@for($year = now()->year - 1; $year <= now()->year + 1; $year++)<option value="{{ $year }}" @selected($year === now()->year)>{{ $year }}</option>@endfor</select>@error('period_year')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label></div></section><section class="period-modal-section"><div class="period-section-heading"><span class="period-section-icon" aria-hidden="true">⌂</span><h3>Bank Account</h3></div><div class="p-4"><label class="block space-y-1 text-sm font-semibold text-slate-800">Bank Account<select name="bank_account" required data-period-account class="mt-1 h-11 w-full rounded-lg border-slate-300 bg-white text-sm">@foreach($bankAccounts as $account)<option value="{{ $account }}">{{ $account }}</option>@endforeach</select>@error('bank_account')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label></div></section><section class="period-modal-section"><div class="period-section-heading"><span class="period-section-icon" aria-hidden="true">◎</span><h3>Balances</h3></div><div class="grid gap-4 p-4 sm:grid-cols-2"><label class="space-y-1 text-sm font-semibold text-slate-800">Starting Bank Balance (₱)<span class="period-money-input mt-1"><b>₱</b><input name="opening_balance" type="number" min="0" step="0.01" required data-opening-balance value="{{ old('opening_balance') }}" placeholder="0.00" class="h-11 w-full border-0 bg-transparent text-sm focus:ring-0"></span><span data-opening-help class="block text-xs font-normal text-slate-500">Use the actual LANDBANK statement or verified bank records for this amount.</span>@error('opening_balance')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label class="space-y-1 text-sm font-semibold text-slate-800">Ending Bank Balance (₱)<span class="period-money-input mt-1"><b>₱</b><input name="bank_ending_balance" type="number" min="0" step="0.01" value="{{ old('bank_ending_balance') }}" placeholder="Optional while Draft" class="h-11 w-full border-0 bg-transparent text-sm focus:ring-0"></span><span class="block text-xs font-normal text-slate-500">Optional while Draft. Enter it before submitting for review.</span>@error('bank_ending_balance')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label><label data-opening-explanation-wrap class="hidden space-y-1 text-sm font-semibold text-slate-800 sm:col-span-2">Explanation for Starting Balance (First-time Setup)<textarea name="opening_balance_explanation" rows="3" placeholder="Example: Opening balance from the first LANDBANK statement." class="mt-1 w-full rounded-lg border-slate-300 text-sm">{{ old('opening_balance_explanation') }}</textarea><span class="block text-xs font-normal text-slate-500">Required for first-time setup when no confirmed previous period exists.</span>@error('opening_balance_explanation')<span class="block text-xs font-normal text-rose-700">{{ $message }}</span>@enderror</label>@error('period_start')<p class="text-sm font-medium text-rose-700 sm:col-span-2">{{ $message }}</p>@enderror</div></section><section class="period-next"><span class="period-section-icon" aria-hidden="true">⚑</span><div><h3>What happens next</h3><ul><li>A draft period is created for the selected month and account.</li><li>You can match and reconcile transactions later.</li><li>You can add the ending balance before submitting for review.</li></ul></div></section></div><footer class="bank-modal-footer"><button type="button" data-dialog-close="new-bank-period-modal" class="secondary-button">Cancel</button><button type="submit" data-period-create-submit class="primary-button">Create Period</button></footer></form></dialog>

    <dialog id="bank-period-modal" class="bank-modal"><div class="bank-modal-shell"><header class="bank-modal-header"><h2>Manage Reconciliation Period</h2><button type="button" data-dialog-close="bank-period-modal">&times;</button></header><div class="bank-modal-body space-y-4">@can('prepare', \App\Models\BankReconciliation::class)<form method="POST" action="{{ route('bank-reconciliation.periods.store') }}" class="space-y-3">@csrf<input name="period_start" type="date" required aria-label="Period start" class="w-full rounded border"><input name="period_end" type="date" required aria-label="Period end" class="w-full rounded border"><input name="opening_balance" type="number" step="0.01" required placeholder="Opening balance" class="w-full rounded border"><input name="bank_ending_balance" type="number" step="0.01" placeholder="Bank ending balance" class="w-full rounded border"><x-button>Create Period</x-button></form>@endcan @if($latestReconciliationPeriod)<div class="rounded border p-4"><p class="font-semibold">{{ $latestReconciliationPeriod->period_start?->format('M d, Y') }} – {{ $latestReconciliationPeriod->period_end?->format('M d, Y') }}</p><p class="mt-2 text-sm">Status: {{ str_replace('_', ' ', $latestReconciliationPeriod->status) }}</p>@can('submit', $latestReconciliationPeriod)<form method="POST" action="{{ route('bank-reconciliation.periods.submit', $latestReconciliationPeriod) }}" class="mt-3">@csrf<x-button>Submit for Review</x-button></form>@endcan @can('approve', $latestReconciliationPeriod)<form method="POST" action="{{ route('bank-reconciliation.periods.approve', $latestReconciliationPeriod) }}" class="mt-2">@csrf<x-button>Approve &amp; Lock</x-button></form>@endcan</div>@else<p class="rounded border border-dashed p-8 text-center text-sm text-slate-500">No reconciliation period has been created yet.</p>@endif</div><footer class="bank-modal-footer"><button type="button" data-dialog-close="bank-period-modal" class="secondary-button">Close</button></footer></div></dialog>
    <dialog id="bank-history-modal" class="bank-modal"><div class="bank-modal-shell"><header class="bank-modal-header"><h2>Reconciliation History</h2><button type="button" data-dialog-close="bank-history-modal">&times;</button></header><div class="bank-modal-body"><input data-history-search aria-label="Search history" placeholder="Search reference or description" class="mb-4 w-full rounded border"><div class="overflow-auto"><x-data-table caption="Reconciled transaction history" min-width="32rem">
<x-slot:head><x-data-table.heading>Date</x-data-table.heading><x-data-table.heading>Reference</x-data-table.heading><x-data-table.heading align="right">Amount</x-data-table.heading></x-slot:head>
@forelse($history->concat($withdrawalHistory)->unique('id') as $entry)<tr data-history-row data-history-search="{{ strtolower($entry->description.' '.$entry->reference_number) }}"><td class="px-3 py-3">{{ $entry->transaction_date?->format('M d, Y') }}</td><td class="px-3 py-3">{{ $entry->reference_number ?: '-' }}</td><td class="px-3 py-3">PHP {{ number_format((float) $entry->amount, 2) }}</td></tr>@empty<x-data-table.empty :columns="3" title="No reconciled transactions yet." />@endforelse
</x-data-table></div></div><footer class="bank-modal-footer"><button type="button" data-dialog-close="bank-history-modal" class="secondary-button">Close</button></footer></div></dialog>
    @foreach($bankTransactions as $entry)
    @php
        $isMatchedEntry = in_array(strtolower((string) $entry->status), ['matched', 'reconciled'], true);
        $entryDiscrepancy = $reportForEntry($entry);
        $entryDiscrepancyStatus = $entryDiscrepancy
            ? ($entryDiscrepancy->resolution_status === 'resolved'
                ? 'Resolved'
                : ($entryDiscrepancy->admin_review_status === 'accepted'
                    ? 'Accepted'
                    : ($entryDiscrepancy->admin_review_status === 'correction_requested' ? 'Correction Required' : 'Pending Review')))
            : null;
        $hideTransactionActions = $isAdmin
            || $isMatchedEntry
            || in_array($entryDiscrepancyStatus, ['Pending Review', 'Resolved'], true);
        $matchedSystemSummary = $entry->matchedContribution
            ? 'Donation · '.($entry->matchedContribution->donor?->full_name ?: 'Verified donation').' · '.($entry->matchedContribution->reference_number ?: 'No reference')
            : ($entry->cashbookBankDeposit
                ? 'Cashbook deposit · '.($entry->cashbookBankDeposit->reference_number)
                : ($entry->matchedDisbursements?->isNotEmpty()
                    ? 'Fund request · '.$entry->matchedDisbursements->map(fn ($item) => $item->purpose ?: ('Request #'.$item->id))->implode(', ')
                    : null));
        $displayStatus = $isMatchedEntry ? 'Matched' : Illuminate\Support\Str::title(str_replace('_', ' ', (string) $entry->status));
    @endphp
    <dialog id="bank-entry-{{ $entry->id }}" class="bank-modal"><div class="bank-modal-shell"><header class="bank-modal-header"><div><p class="text-xs font-semibold uppercase tracking-wide text-blue-600">Transaction details</p><h2 class="mt-1">{{ $entry->description }}</h2><p class="mt-1 text-sm text-slate-500">{{ $entry->reference_number ?: 'No reference' }}</p></div><button type="button" data-dialog-close="bank-entry-{{ $entry->id }}">&times;</button></header><div class="bank-modal-body"><section aria-label="Transaction information"><dl class="grid gap-4 text-sm sm:grid-cols-2"><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Date</dt><dd class="mt-1 font-semibold text-slate-900">{{ $entry->transaction_date?->format('M d, Y') }}</dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Amount</dt><dd class="mt-1 font-semibold text-slate-900">PHP {{ number_format((float) $entry->amount, 2) }}</dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Statement ID</dt><dd class="mt-1 text-slate-700">{{ $entry->statement_id }}</dd></div><div><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Status</dt><dd class="mt-1 font-semibold {{ $isMatchedEntry ? 'text-emerald-700' : 'capitalize text-slate-700' }}">{{ $displayStatus }}</dd></div>@if($isMatchedEntry && $matchedSystemSummary)<div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Matched system record</dt><dd class="mt-1 font-semibold text-emerald-700">{{ $matchedSystemSummary }}</dd></div>@endif @if($entryDiscrepancy)<div class="sm:col-span-2"><dt class="text-xs font-semibold uppercase tracking-wide text-slate-500">Discrepancy status</dt><dd class="mt-1 font-semibold {{ in_array($entryDiscrepancyStatus, ['Resolved', 'Accepted'], true) ? 'text-emerald-700' : ($entryDiscrepancyStatus === 'Correction Required' ? 'text-rose-700' : 'text-amber-700') }}">{{ $entryDiscrepancyStatus }}</dd></div>@endif</dl></section><p class="mt-5 rounded-lg bg-slate-50 p-3 text-sm text-slate-600">This view is read-only. Confirm matches from the two side-by-side matching tables.</p></div><footer class="bank-modal-footer">@if($entryDiscrepancy)<button type="button" data-view-bank-discrepancy="{{ $entry->id }}" class="secondary-button">View Discrepancy</button>@endif @if($activePeriod?->isDraft() && ! $hideTransactionActions)<button type="button" data-go-to-matching data-bank-id="{{ $entry->id }}" data-bank-type="{{ $entry->transaction_type }}" class="secondary-button">Go to Matching</button><button type="button" data-report-bank data-bank-id="{{ $entry->id }}" data-bank-amount="{{ (float) $entry->amount }}" data-bank-type="{{ $entry->transaction_type }}" data-bank-description="{{ $entry->description }}" data-bank-reference="{{ $entry->reference_number }}" class="primary-button bg-amber-700 hover:bg-amber-800">Report Discrepancy</button>@endif<button type="button" data-dialog-close="bank-entry-{{ $entry->id }}" class="secondary-button">Close</button></footer></div></dialog>
    @php
        $transactionSuggestions = $suggestions[$entry->id] ?? collect();
        $selectedDisbursements = $entry->matchedDisbursements ?? collect();
        $candidateDisbursements = $eligibleDisbursements->concat($selectedDisbursements)->unique('id')->sortByDesc('approved_at')->values();
        $isBankCharge = in_array(strtolower((string) $entry->payment_method), ['bank_charge', 'bank_fee', 'service_charge'], true)
            || preg_match('/\b(service charge|bank charge|bank fee|atm fee|transaction fee|processing fee|commission)\b/i', strtolower($entry->description.' '.$entry->reference_number)) === 1;
    @endphp
    <template id="bank-actions-{{ $entry->id }}">
        @if($entry->transaction_type === 'deposit' && $entry->status !== 'reconciled')
            @can('reconcile', $entry)
                <section class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-4">
                    <h3 class="font-semibold text-slate-900">Match Donation</h3>
                    <p class="mt-1 text-xs text-slate-600">Choose a verified donation with the exact bank amount.</p>
                    <form id="bank-match-donation-{{ $entry->id }}" method="POST" action="{{ route('bank-reconciliation.reconcile') }}" class="mt-3 space-y-3">
                        @csrf
                        <input type="hidden" name="bank_ledger_entry_id" value="{{ $entry->id }}">
                        @if($transactionSuggestions->isNotEmpty())
                            @foreach($transactionSuggestions as $suggestion)
                                <label class="flex gap-3 rounded-lg border bg-white p-3 text-sm">
                                    <input type="radio" name="contribution_id" value="{{ $suggestion['contribution']->id }}" @checked($loop->first) required>
                                    <span><strong>{{ $suggestion['contribution']->donor?->full_name ?? 'Unknown Donor' }}</strong> · PHP {{ number_format((float) $suggestion['contribution']->amount, 2) }}<span class="block text-xs text-slate-500">{{ implode(' · ', $suggestion['reasons']) }}</span></span>
                                </label>
                            @endforeach
                        @elseif($pendingReceipts->isNotEmpty())
                            <select name="contribution_id" required class="w-full rounded border-slate-300 text-sm">
                                <option value="">Select a verified donation</option>
                                @foreach($pendingReceipts as $receipt)
                                    <option value="{{ $receipt->id }}">{{ $receipt->donor?->full_name ?? 'Unknown Donor' }} — PHP {{ number_format((float) $receipt->amount, 2) }}</option>
                                @endforeach
                            </select>
                        @else
                            <p class="rounded-lg bg-white p-3 text-sm text-slate-600">No eligible verified donations are available. Verify the donation first, then return here to match it.</p>
                        @endif
                        @if($transactionSuggestions->isNotEmpty() || $pendingReceipts->isNotEmpty())
                            <x-button class="bg-emerald-700 hover:bg-emerald-800" data-primary-action>Confirm donation match</x-button>
                        @endif
                    </form>
                </section>
            @endcan
        @elseif($entry->transaction_type === 'withdrawal' && !$isBankCharge && $entry->status !== 'reconciled')
            @can('matchWithdrawal', $entry)
                <section class="rounded-xl border border-rose-200 bg-rose-50/60 p-4">
                    <h3 class="font-semibold text-slate-900">Match approved fund request</h3>
                    <p class="mt-1 text-xs text-slate-600">Select approved requests, review the difference, then confirm only when it is PHP 0.00.</p>
                    @if((string) $withdrawalValidationId === (string) $entry->id && $withdrawalValidationMessage)
                        <div class="mt-3 rounded-lg border border-rose-300 bg-rose-100 p-3 text-sm text-rose-900" role="alert"><strong>Reconciliation could not be completed:</strong> {{ $withdrawalValidationMessage }}</div>
                    @endif
                    @if($candidateDisbursements->isNotEmpty())
                        <form id="bank-match-withdrawal-{{ $entry->id }}" method="POST" action="{{ route('bank-reconciliation.withdrawals.matches.store', $entry) }}" class="mt-3 space-y-3" data-withdrawal-match data-withdrawal-amount="{{ (float) $entry->amount }}">
                            @csrf
                            <input type="hidden" name="withdrawal_id" value="{{ $entry->id }}">
                            @foreach($candidateDisbursements as $disbursement)
                                <label class="flex gap-3 rounded-lg border bg-white p-3 text-sm">
                                    <input type="checkbox" name="disbursement_ids[]" value="{{ $disbursement->id }}" data-disbursement-amount="{{ (float) $disbursement->amount }}" @checked($selectedDisbursements->contains('id', $disbursement->id))>
                                    <span><strong>{{ $disbursement->purpose }}</strong><span class="block text-xs text-slate-500">{{ $disbursement->recipient ?? 'No recipient' }} · PHP {{ number_format((float) $disbursement->amount, 2) }}</span></span>
                                </label>
                            @endforeach
                            <p class="flex justify-between rounded bg-white p-3 text-sm">Difference <strong data-withdrawal-difference>PHP 0.00</strong></p>
                            <input name="discrepancy_reason" placeholder="Explain any difference" class="w-full rounded border-slate-300 text-sm">
                            <div class="flex flex-wrap gap-2"><x-button type="submit" class="secondary-button bg-white text-slate-700 hover:bg-slate-50">Save selection</x-button><button type="submit" formaction="{{ route('bank-reconciliation.withdrawals.reconcile', $entry) }}" data-withdrawal-finalize data-primary-action class="rounded bg-emerald-700 px-3 py-2 text-sm font-semibold text-white disabled:opacity-40">Confirm match</button></div>
                        </form>
                    @else
                        <p class="rounded-lg bg-white p-3 text-sm text-slate-600">No approved fund requests are available. Approve a fund request first, then return here to match it.</p>
                    @endif
                </section>
            @endcan
        @endif
        @if($isBankCharge && $entry->status !== 'reconciled')
            <section class="rounded-xl border border-amber-200 bg-amber-50/60 p-4">
                <h3 class="font-semibold text-slate-900">Review bank charge</h3>
                <p class="mt-1 text-xs text-slate-600">This transaction is marked as a bank charge by its transaction metadata. Review it as a discrepancy; it is not a fund-request withdrawal.</p>
                <button type="button" data-discrepancy-action data-primary-action class="mt-3 rounded bg-amber-700 px-3 py-2 text-sm font-semibold text-white">Review bank charge / discrepancy</button>
            </section>
        @endif
        @if($entry->transaction_type === 'withdrawal' && !$isBankCharge && $entry->status !== 'reconciled')
            <button type="button" data-open-period-after-close="{{ $entry->id }}" class="text-left text-sm font-semibold text-amber-700 hover:text-amber-900">Open discrepancy and period controls</button>
        @endif
    </template>
    @endforeach
</div>
<style>.bank-modal{width:min(100% - 1.5rem,48rem);max-width:none;padding:0;border:0;background:transparent}.bank-modal::backdrop{background:rgb(15 23 42/.6)}.bank-modal-shell{display:flex;max-height:90vh;flex-direction:column;overflow:hidden;border-radius:1rem;background:#fff}.bank-modal-header{display:flex;flex-shrink:0;justify-content:space-between;border-bottom:1px solid #e2e8f0;padding:1.25rem}.bank-modal-header>button{border:0;background:transparent;padding:.25rem;font-size:1.5rem;line-height:1;color:#64748b;outline:none;box-shadow:none}.bank-modal-header>button:hover,.bank-modal-header>button:focus,.bank-modal-header>button:focus-visible{background:transparent;color:#0f172a;outline:none;box-shadow:none}.bank-modal-body{min-height:0;flex:1;overflow-y:auto;padding:1.25rem}.bank-modal-footer{display:flex;flex-shrink:0;justify-content:flex-end;gap:.5rem;border-top:1px solid #e2e8f0;padding:1rem 1.25rem}.primary-button,.secondary-button{border-radius:.5rem;padding:.625rem 1rem;font-size:.875rem;font-weight:600}.primary-button{background:#1d4ed8;color:#fff}.secondary-button{border:1px solid #cbd5e1}.bank-modal h2{font-size:1.125rem;font-weight:700}.bank-modal-body > p.mt-5{display:none}.bank-modal [data-open-period-after-close]{display:inline-flex;align-items:center;border-radius:.5rem;background:#fff7ed;padding:.625rem .875rem;font-size:.875rem;font-weight:600;color:#b45309;box-shadow:inset 0 0 0 1px #fed7aa}.bank-modal [data-open-period-after-close]:hover{background:#ffedd5}.bank-table-scroll{height:min(58vh,36rem);min-height:18rem;flex:none;overflow-y:auto;overflow-x:auto}.bank-table-scroll thead th{position:sticky;top:0;z-index:10;background:#f8fafc;box-shadow:inset 0 -1px 0 #cbd5e1}.bank-table-footer{position:sticky;bottom:0}.bank-summary-card[aria-pressed="true"]{box-shadow:0 0 0 2px currentColor,0 6px 16px rgb(15 23 42/.1)}.bank-board-scroll{max-height:25rem;min-height:12rem;overflow:auto}.bank-board-scroll tbody tr{cursor:pointer;transition:background-color 120ms ease}.bank-board-scroll tbody tr:hover{background:#eff6ff}[data-board-tab][aria-selected="true"]{background:#2563eb;color:#fff;box-shadow:0 1px 2px rgb(15 23 42/.12)}[data-board-tab][aria-selected="false"]{background:#fff;color:#475569}[data-bank-type],[data-bank-status]{padding-right:2.5rem}@media (max-width:640px){.bank-table-scroll{height:min(58vh,30rem);min-height:14rem}.bank-board-scroll{max-height:20rem}.bank-table-footer{align-items:flex-start;flex-direction:column}.bank-summary-card{padding:.875rem}.bank-modal-header,.bank-modal-body,.bank-modal-footer{padding:1rem}}</style>
<script>
(() => {
    const rows = [...document.querySelectorAll('[data-history-match-row]')];
    const search = document.querySelector('[data-history-match-search]');
    const filter = document.querySelector('[data-history-match-filter]');
    const pageSize = 5;
    let page = 1;
    const refresh = () => {
        const query = (search?.value || '').trim().toLowerCase();
        const type = filter?.value || 'all';
        const filtered = rows.filter((row) => (!query || row.dataset.historyMatchSearch.includes(query)) && (type === 'all' || row.dataset.historyMatchType === type));
        const pages = Math.max(1, Math.ceil(filtered.length / pageSize));
        page = Math.min(page, pages);
        rows.forEach((row) => { row.hidden = true; });
        filtered.slice((page - 1) * pageSize, page * pageSize).forEach((row) => { row.hidden = false; });
        const summary = document.querySelector('[data-history-match-summary]');
        if (summary) summary.textContent = filtered.length ? `Showing ${(page - 1) * pageSize + 1}–${Math.min(page * pageSize, filtered.length)} of ${filtered.length}` : 'No completed matches found';
        document.querySelector('[data-history-match-prev]')?.toggleAttribute('disabled', page <= 1);
        document.querySelector('[data-history-match-next]')?.toggleAttribute('disabled', page >= pages);
        const pagesElement = document.querySelector('[data-history-match-pages]');
        if (pagesElement) pagesElement.innerHTML = Array.from({length: pages}, (_, index) => `<button type="button" data-history-match-page="${index + 1}" class="rounded border px-2 py-1.5 ${index + 1 === page ? 'bg-blue-600 text-white' : ''}">${index + 1}</button>`).join('');
    };
    search?.addEventListener('input', () => { page = 1; refresh(); });
    filter?.addEventListener('change', () => { page = 1; refresh(); });
    document.querySelector('[data-history-match-prev]')?.addEventListener('click', () => { page -= 1; refresh(); });
    document.querySelector('[data-history-match-next]')?.addEventListener('click', () => { page += 1; refresh(); });
    document.querySelector('[data-history-match-pages]')?.addEventListener('click', (event) => { const button = event.target.closest('[data-history-match-page]'); if (button) { page = Number(button.dataset.historyMatchPage); refresh(); } });

    const auditRows = [...document.querySelectorAll('[data-history-audit-row]')];
    const auditSearch = document.querySelector('[data-history-audit-search]');
    const auditFilter = document.querySelector('[data-history-audit-filter]');
    const auditPageSize = 5;
    let auditPage = 1;
    const refreshAudit = () => {
        const query = (auditSearch?.value || '').trim().toLowerCase();
        const selected = auditFilter?.value || 'all';
        const filtered = auditRows.filter((row) =>
            (!query || (row.textContent || '').toLowerCase().includes(query)) &&
            (selected === 'all' || row.dataset.historyAuditType === selected)
        );
        const pages = Math.max(1, Math.ceil(filtered.length / auditPageSize));
        auditPage = Math.min(auditPage, pages);
        auditRows.forEach((row) => { row.hidden = true; });
        filtered.slice((auditPage - 1) * auditPageSize, auditPage * auditPageSize).forEach((row) => { row.hidden = false; });
        const summary = document.querySelector('[data-history-audit-summary]');
        if (summary) summary.textContent = filtered.length
            ? `Showing ${(auditPage - 1) * auditPageSize + 1}–${Math.min(auditPage * auditPageSize, filtered.length)} of ${filtered.length}`
            : 'No audit activities found';
        document.querySelector('[data-history-audit-prev]')?.toggleAttribute('disabled', auditPage <= 1);
        document.querySelector('[data-history-audit-next]')?.toggleAttribute('disabled', auditPage >= pages);
        const pagesElement = document.querySelector('[data-history-audit-pages]');
        if (pagesElement) pagesElement.innerHTML = Array.from({ length: pages }, (_, index) => `<button type="button" data-history-audit-page="${index + 1}" class="rounded border px-2 py-1.5 ${index + 1 === auditPage ? 'bg-blue-600 text-white' : ''}">${index + 1}</button>`).join('');
        document.querySelector('[data-history-audit-empty]')?.toggleAttribute('hidden', filtered.length > 0);
    };
    auditSearch?.addEventListener('input', () => { auditPage = 1; refreshAudit(); });
    auditFilter?.addEventListener('change', () => { auditPage = 1; refreshAudit(); });
    document.querySelector('[data-history-audit-prev]')?.addEventListener('click', () => { auditPage -= 1; refreshAudit(); });
    document.querySelector('[data-history-audit-next]')?.addEventListener('click', () => { auditPage += 1; refreshAudit(); });
    document.querySelector('[data-history-audit-pages]')?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-history-audit-page]');
        if (button) { auditPage = Number(button.dataset.historyAuditPage); refreshAudit(); }
    });
    refresh();
    refreshAudit();
})();
</script>
<style>
.discrepancy-modal-header{align-items:flex-start;background:#fff;padding:1.15rem 1.25rem}.discrepancy-modal-kicker{display:inline-flex;border-radius:.35rem;background:#dbeafe;padding:.18rem .5rem;color:#075985;font-size:.68rem;font-weight:800;letter-spacing:.01em}.discrepancy-modal-close{color:#475569;font-size:1.5rem;line-height:1}.discrepancy-modal-close:hover{color:#0f172a}.discrepancy-modal-body{display:flex;flex-direction:column;gap:.65rem;background:#fff;padding:1rem 1.25rem 1.2rem}.discrepancy-modal-icon{display:inline-flex;flex:none;align-items:center;justify-content:center;border-radius:.65rem;background:#dbeafe;color:#2563eb}.discrepancy-modal-icon--header{height:2.75rem;width:2.75rem;border-radius:.75rem}.discrepancy-modal-summary{display:flex;align-items:flex-start;gap:.75rem;border:1px solid #93c5fd;border-radius:.65rem;background:#eff6ff;padding:.75rem .85rem;color:#1e3a8a}.discrepancy-modal-summary>div{display:flex;min-width:0;flex-direction:column;gap:.15rem}.discrepancy-modal-summary strong{overflow:hidden;color:#172554;font-size:.78rem;line-height:1.35;text-overflow:ellipsis;white-space:nowrap}.discrepancy-modal-summary [data-unmatched-record-amount]{font-size:.76rem;font-weight:600}.discrepancy-modal-note{display:flex;align-items:center;gap:.3rem;width:max-content;max-width:100%;border:1px solid #bfdbfe;border-radius:.35rem;background:#fff;padding:.25rem .45rem;color:#1e40af;font-size:.64rem}.discrepancy-modal-section{border:1px solid #dbe4f0;border-radius:.65rem;background:#f8fafc;padding:.7rem .8rem}.discrepancy-modal-section-title{display:flex;align-items:center;gap:.55rem;margin-bottom:.55rem}.discrepancy-modal-section-title h3{color:#172033;font-size:.82rem;font-weight:800}.discrepancy-modal-section-title h3 span{color:#64748b;font-weight:500}.discrepancy-modal-field{display:block;color:#172033;font-size:.68rem;font-weight:800}.discrepancy-modal-field select,.discrepancy-modal-field textarea,.discrepancy-modal-field input{display:block;width:100%;margin-top:.35rem;border:1px solid #b9c5d5;border-radius:.45rem;background:#fff;padding:.55rem .65rem;color:#172033;font-size:.75rem;box-shadow:0 1px 2px rgb(15 23 42/.03)}.discrepancy-modal-field select{padding-right:2rem}.discrepancy-modal-field textarea{min-height:4.2rem;resize:vertical}.discrepancy-modal-field select:focus,.discrepancy-modal-field textarea:focus,.discrepancy-modal-field input:focus{border-color:#60a5fa;outline:2px solid #bfdbfe;outline-offset:0}.discrepancy-modal-help{display:block;margin-top:.25rem;color:#64748b;font-size:.62rem;font-weight:500;line-height:1.4}.discrepancy-upload-zone{display:flex;min-height:4.4rem;width:100%;flex-direction:column;align-items:center;justify-content:center;gap:.1rem;border:1.5px dashed #60a5fa;border-radius:.55rem;background:#eff6ff;padding:.55rem;text-align:center;color:#172033;transition:background .15s,border-color .15s}.discrepancy-upload-zone:hover,.discrepancy-upload-zone.border-blue-600{border-color:#2563eb;background:#dbeafe}.discrepancy-upload-zone svg{color:#2563eb}.discrepancy-upload-zone strong{font-size:.72rem}.discrepancy-upload-zone span{color:#64748b;font-size:.62rem}.discrepancy-upload-error{margin-top:.4rem;border-radius:.4rem;background:#fff1f2;padding:.4rem .55rem;color:#be123c;font-size:.65rem;font-weight:600}.discrepancy-upload-list{margin-top:.45rem}.discrepancy-evidence-reference{margin-top:.6rem;color:#64748b;font-size:.65rem}.discrepancy-evidence-reference input{font-weight:500}.discrepancy-next-step{display:flex;align-items:flex-start;gap:.6rem;border:1px solid #bfdbfe;border-radius:.65rem;background:#eff6ff;padding:.7rem .8rem;color:#1e3a8a}.discrepancy-next-step h3{font-size:.75rem;font-weight:800}.discrepancy-next-step ul{margin-top:.25rem;padding-left:1rem;font-size:.65rem;line-height:1.45;list-style:disc}.discrepancy-modal-footer{background:#fff;padding:.8rem 1.25rem}.discrepancy-cancel{background:#fff;color:#334155}.discrepancy-submit{background:#1d4ed8;color:#fff;box-shadow:0 3px 8px rgb(29 78 216/.2)}.discrepancy-submit:hover{background:#1e40af}.discrepancy-modal-footer .secondary-button,.discrepancy-modal-footer .primary-button{min-width:7.5rem}@media (max-width:640px){.discrepancy-modal-header,.discrepancy-modal-body,.discrepancy-modal-footer{padding-left:.9rem;padding-right:.9rem}.discrepancy-modal-note{width:auto}.discrepancy-modal-summary strong{white-space:normal}.discrepancy-modal-footer{justify-content:stretch}.discrepancy-modal-footer button{flex:1}}
</style>
<style>.discrepancy-custom-type-wrap{display:block;margin-top:.6rem}.discrepancy-custom-type-wrap.hidden{display:none}.discrepancy-custom-type-label{display:block;color:#172033;font-size:.68rem;font-weight:800}.discrepancy-custom-type-label::after{content:' *';color:#dc2626}.discrepancy-custom-type-wrap input{display:block;width:100%;margin-top:.35rem;border:1px solid #b9c5d5;border-radius:.45rem;background:#fff;padding:.55rem .65rem;color:#172033;font-size:.75rem}.discrepancy-custom-type-wrap input:focus{border-color:#60a5fa;outline:2px solid #bfdbfe;outline-offset:0}</style>
<style>.period-step{background:#fff;color:#475569}.period-step[aria-selected="true"]{border-color:#2563eb;background:#eff6ff;color:#1d4ed8;box-shadow:0 0 0 1px #2563eb}.period-step-status{font-size:.68rem;color:#64748b}.period-step[aria-selected="true"] .period-step-status{color:#1d4ed8}.bank-modal-footer{flex-wrap:wrap}.bank-modal-footer form{display:flex;align-items:center;gap:.5rem}.bank-modal-footer form:first-child{margin-right:auto}</style>
<style>.app-shell__main:has([data-reconciliation-details]){display:flex;flex-direction:column}.details-tab,.transaction-view{color:#64748b;transition:background-color .15s,color .15s}.details-tab:hover,.transaction-view:hover{background:#f8fafc;color:#0f172a}.details-tab[aria-selected="true"],.transaction-view[aria-selected="true"]{background:#f1f5f9;color:#0f172a}.details-tab:focus-visible,.transaction-view:focus-visible{outline:2px solid #3b82f6;outline-offset:2px}.bank-table-footer{position:static}.bank-board-scroll{max-height:20rem;min-height:9rem}@media(max-width:640px){[data-reconciliation-details]>footer>*{flex:1}[data-reconciliation-details]>footer form button{width:100%}.bank-board-scroll{max-height:18rem;min-height:8rem}}[data-reconciliation-details] [data-reconciliation-board] .bank-board-scroll{max-height:none;min-height:0;overflow-x:auto;overflow-y:visible}[data-reconciliation-details] [data-reconciliation-board] .bank-board-scroll table{min-width:100%}[data-reconciliation-details] [data-reconciliation-board] thead{position:static}</style>
<script>
const detailsTabs = [...document.querySelectorAll('[data-details-tab]')];
const detailsPanels = [...document.querySelectorAll('[data-details-panel]')];
const transactionAction = document.querySelector('[data-transaction-action]');
const activateDetailsTab = (name, updateHash = true) => {
    const validName = detailsPanels.some((panel) => panel.dataset.detailsPanel === name) ? name : 'transactions';
    detailsTabs.forEach((tab) => tab.setAttribute('aria-selected', tab.dataset.detailsTab === validName ? 'true' : 'false'));
    detailsPanels.forEach((panel) => panel.classList.toggle('hidden', panel.dataset.detailsPanel !== validName));
    if (transactionAction) transactionAction.classList.toggle('hidden', validName !== 'transactions');
    if (updateHash) history.replaceState(null, '', validName === 'transactions' ? location.pathname + location.search : '#'+validName);
};
detailsTabs.forEach((tab) => tab.addEventListener('click', () => activateDetailsTab(tab.dataset.detailsTab)));
detailsTabs.forEach((tab, index) => tab.addEventListener('keydown', (event) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    const next = (index + (event.key === 'ArrowRight' ? 1 : -1) + detailsTabs.length) % detailsTabs.length;
    detailsTabs[next].focus();
    activateDetailsTab(detailsTabs[next].dataset.detailsTab);
}));
activateDetailsTab(location.hash.slice(1) || @json($initialDetailsTab), false);
const transactionViews = [...document.querySelectorAll('[data-transaction-view]')];
const transactionViewPanels = [...document.querySelectorAll('[data-transaction-view-panel]')];
const activateTransactionView = (name) => {
    const validName = transactionViewPanels.some((panel) => panel.dataset.transactionViewPanel === name) ? name : 'needs';
    transactionViews.forEach((view) => view.setAttribute('aria-selected', view.dataset.transactionView === validName ? 'true' : 'false'));
    transactionViewPanels.forEach((panel) => panel.classList.toggle('hidden', panel.dataset.transactionViewPanel !== validName));
};
transactionViews.forEach((view) => view.addEventListener('click', () => activateTransactionView(view.dataset.transactionView)));
transactionViews.forEach((view, index) => view.addEventListener('keydown', (event) => {
    if (!['ArrowLeft', 'ArrowRight'].includes(event.key)) return;
    event.preventDefault();
    const next = (index + (event.key === 'ArrowRight' ? 1 : -1) + transactionViews.length) % transactionViews.length;
    transactionViews[next].focus();
    activateTransactionView(transactionViews[next].dataset.transactionView);
}));
activateTransactionView(@json($defaultAllTransactions ? 'all' : 'needs'));
const bankRows=[...document.querySelectorAll('[data-bank-row]')],bankSize=10;let bankPage=1;const bankRefresh=()=>{const q=document.querySelector('[data-bank-search]')?.value.toLowerCase()||'',t=document.querySelector('[data-bank-type]')?.value||'all',s=document.querySelector('[data-bank-status]')?.value||'all',filtered=bankRows.filter(r=>(!q||r.dataset.search.includes(q))&&(t==='all'||r.dataset.type===t)&&(s==='needs_action'?['unmatched','unreconciled'].includes(r.dataset.status):(s==='all'||r.dataset.status===s))),pages=Math.max(1,Math.ceil(filtered.length/bankSize));bankPage=Math.min(bankPage,pages);bankRows.forEach(r=>r.hidden=true);filtered.slice((bankPage-1)*bankSize,bankPage*bankSize).forEach(r=>r.hidden=false);document.querySelector('[data-bank-summary]').textContent=filtered.length?'Showing '+((bankPage-1)*bankSize+1)+'–'+Math.min(bankPage*bankSize,filtered.length)+' of '+filtered.length:'No transactions found';document.querySelector('[data-bank-prev]').disabled=bankPage===1;document.querySelector('[data-bank-next]').disabled=bankPage===pages;const pagesEl=document.querySelector('[data-bank-pages]');pagesEl.replaceChildren(...Array.from({length:pages},(_,i)=>{const b=document.createElement('button');b.type='button';b.textContent=i+1;b.className='rounded border px-2.5 py-1.5';b.addEventListener('click',()=>{bankPage=i+1;bankRefresh()});return b}))};document.querySelectorAll('[data-bank-search],[data-bank-type],[data-bank-status]').forEach(e=>e.addEventListener('input',()=>{bankPage=1;bankRefresh()}));document.querySelector('[data-bank-prev]')?.addEventListener('click',()=>{bankPage--;bankRefresh()});document.querySelector('[data-bank-next]')?.addEventListener('click',()=>{bankPage++;bankRefresh()});bankRows.forEach(r=>r.addEventListener('keydown',e=>{if(e.key==='Enter'||e.key===' '){e.preventDefault();document.getElementById(r.dataset.dialogOpen)?.showModal()}}));bankRefresh();document.querySelector('[data-history-search]')?.addEventListener('input',e=>{const q=e.target.value.toLowerCase();document.querySelectorAll('[data-history-row]').forEach(r=>r.hidden=!r.dataset.historySearch.includes(q))});const file=document.querySelector('[data-bank-file]'),drop=document.querySelector('[data-bank-dropzone]'),preview=document.querySelector('[data-bank-preview]'),submit=document.querySelector('[data-bank-submit]'),error=document.querySelector('[data-bank-error]');drop?.addEventListener('click',()=>file.click());file?.addEventListener('change',()=>{if(!file.files[0])return;document.querySelector('[data-bank-file-name]').textContent=file.files[0].name;document.querySelector('[data-bank-file-info]').hidden=false;document.querySelector('[data-bank-preview-summary]').textContent='File selected and ready for server validation.';preview.hidden=false;submit.disabled=false});document.querySelector('[data-bank-remove]')?.addEventListener('click',()=>{file.value='';document.querySelector('[data-bank-file-info]').hidden=true;preview.hidden=true;submit.disabled=true});
const bankDiscrepancyData = @json($bankDiscrepancyData);
const discrepancyStatusFor = (report) => !report ? 'No Report' : report.resolution_status === 'Resolved' ? 'Resolved' : report.decision === 'Accepted' ? 'Accepted' : report.decision === 'Correction Required' ? 'Correction Required' : 'Pending Review';
document.querySelectorAll('[data-view-bank-discrepancy]').forEach((button) => {
    button.addEventListener('click', (event) => {
        event.stopPropagation();
        window.openDiscrepancyDetails?.(bankDiscrepancyData[button.dataset.viewBankDiscrepancy] || {});
    });
});
bankRows.forEach((row) => {
    const bankId = row.dataset.bankId || row.dataset.dialogOpen?.replace('bank-entry-', '');
    const report = bankDiscrepancyData[bankId];
    const cell = document.createElement('td'); cell.className = 'px-4 py-3';
    const status = discrepancyStatusFor(report);
    if (!report) { cell.innerHTML = row.dataset.status === 'reconciled' ? '<span class="text-xs text-slate-500">—</span>' : '<span class="text-xs text-slate-500">No Report</span>'; }
    else {
        const button = document.createElement('button'); button.type = 'button'; button.textContent = status; button.dataset.bankDiscrepancyDetails = 'true'; button.className = `rounded-full px-2 py-1 text-xs font-semibold ${status === 'Resolved' || status === 'Accepted' ? 'bg-emerald-100 text-emerald-800' : status === 'Correction Required' ? 'bg-rose-100 text-rose-800' : 'bg-amber-100 text-amber-800'}`;
        button.addEventListener('click', (event) => { event.stopPropagation(); window.openDiscrepancyDetails?.(report); }); cell.append(button);
    }
    row.append(cell);
});
document.querySelector('[data-bank-status]')?.dispatchEvent(new Event('input', { bubbles: true }));
document.querySelectorAll('[data-bank-filter-card]').forEach((card) => card.addEventListener('click', () => { const type = card.dataset.bankFilterCard; const select = document.querySelector('[data-bank-type]'); if (select) { select.value = select.value === type ? 'all' : type; select.dispatchEvent(new Event('input', { bubbles: true })); } document.querySelectorAll('[data-bank-filter-card]').forEach((item) => item.setAttribute('aria-pressed', item === card && select?.value === type ? 'true' : 'false')); document.querySelector('[data-bank-all-filter]').classList.toggle('hidden', select?.value === 'all'); }));
document.querySelector('[data-bank-all-filter]')?.addEventListener('click', () => { const select = document.querySelector('[data-bank-type]'); if (select) { select.value = 'all'; select.dispatchEvent(new Event('input', { bubbles: true })); } document.querySelectorAll('[data-bank-filter-card]').forEach((item) => item.setAttribute('aria-pressed', 'false')); document.querySelector('[data-bank-all-filter]').classList.add('hidden'); });
document.querySelector('[data-bank-type]')?.addEventListener('input', (event) => { document.querySelectorAll('[data-bank-filter-card]').forEach((item) => item.setAttribute('aria-pressed', item.dataset.bankFilterCard === event.target.value ? 'true' : 'false')); document.querySelector('[data-bank-all-filter]').classList.toggle('hidden', event.target.value === 'all'); });
const confirmedPeriodRows = @json($confirmedPeriodRows);
const reconciliationPeriodRows = @json($periodRows);
const newPeriodForm = document.querySelector('[data-new-period-form]');
if (newPeriodForm) {
    const month = newPeriodForm.querySelector('[data-period-month]');
    const year = newPeriodForm.querySelector('[data-period-year]');
    const account = newPeriodForm.querySelector('[data-period-account]');
    const opening = newPeriodForm.querySelector('[data-opening-balance]');
    const help = newPeriodForm.querySelector('[data-opening-help]');
    const explanationWrap = newPeriodForm.querySelector('[data-opening-explanation-wrap]');
    const explanation = newPeriodForm.querySelector('[name="opening_balance_explanation"]');
    const stateMessage = newPeriodForm.querySelector('[data-period-state-message]');
    const createButton = newPeriodForm.querySelector('[data-period-create-submit]');
    let dropdownControls = [];
    const setPeriodReadOnly = (readOnly) => {
        [month, year].forEach((field) => {
            field.disabled = readOnly;
            field.setAttribute('aria-readonly', readOnly ? 'true' : 'false');
            let hidden = newPeriodForm.querySelector(`[data-period-value="${field.name}"]`);
            if (readOnly) {
                if (!hidden) {
                    hidden = document.createElement('input');
                    hidden.type = 'hidden';
                    hidden.name = field.name;
                    hidden.dataset.periodValue = field.name;
                    newPeriodForm.append(hidden);
                }
                hidden.value = field.value;
            } else {
                hidden?.remove();
            }
        });
        dropdownControls.forEach(({trigger, menu}) => {
            trigger.disabled = readOnly;
            menu.hidden = true;
            menu.querySelectorAll('button').forEach((button) => { button.disabled = readOnly; });
        });
    };
    const accountLabel = newPeriodForm.querySelector('.period-modal-section:nth-of-type(2) label');
    const accountSelect = newPeriodForm.querySelector('[data-period-account]');
    if (accountLabel?.firstChild?.nodeType === Node.TEXT_NODE) accountLabel.firstChild.remove();
    accountSelect?.setAttribute('aria-label', 'Bank Account');
    const makeScrollableDropdown = (select) => {
        const wrapper = document.createElement('div');
        wrapper.className = 'period-select-wrapper mt-1';
        select.parentNode.insertBefore(wrapper, select);
        wrapper.append(select);
        select.classList.add('period-select-native');
        const trigger = document.createElement('button');
        trigger.type = 'button';
        trigger.className = 'period-select-trigger';
        trigger.setAttribute('aria-haspopup', 'listbox');
        trigger.setAttribute('aria-expanded', 'false');
        const menu = document.createElement('div');
        menu.className = 'period-select-menu';
        menu.hidden = true;
        menu.setAttribute('role', 'listbox');
        const refresh = () => {
            const selected = select.options[select.selectedIndex];
            trigger.textContent = selected?.textContent || 'Select an option';
            menu.querySelectorAll('button').forEach((option) => option.setAttribute('aria-selected', option.dataset.value === select.value ? 'true' : 'false'));
        };
        [...select.options].forEach((option) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.className = 'period-select-option';
            button.dataset.value = option.value;
            button.textContent = option.textContent;
            button.setAttribute('role', 'option');
            button.addEventListener('click', () => {
                if (select.disabled) return;
                select.value = option.value;
                select.dispatchEvent(new Event('change', {bubbles: true}));
                menu.hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
            });
            menu.append(button);
        });
        trigger.addEventListener('click', () => {
            menu.hidden = !menu.hidden;
            trigger.setAttribute('aria-expanded', menu.hidden ? 'false' : 'true');
            wrapper.closest('.period-modal-section')?.classList.toggle('period-dropdown-open', !menu.hidden);
        });
        select.addEventListener('change', refresh);
        wrapper.append(trigger, menu);
        refresh();
        document.addEventListener('click', (event) => {
            if (!wrapper.contains(event.target)) {
                menu.hidden = true;
                trigger.setAttribute('aria-expanded', 'false');
                wrapper.closest('.period-modal-section')?.classList.remove('period-dropdown-open');
            }
        });
        return {trigger, menu};
    };
    dropdownControls = [month, year].map(makeScrollableDropdown);
    const syncNextPeriod = () => {
        const accountRows = reconciliationPeriodRows.filter((item) => item.bank_account === account.value && item.period_start);
        const lockedRows = confirmedPeriodRows.filter((item) => item.bank_account === account.value && item.period_end);
        const latestLocked = lockedRows.sort((a, b) => b.period_end.localeCompare(a.period_end))[0];
        const expectedDate = latestLocked ? new Date(`${latestLocked.period_end}T00:00:00Z`) : null;
        if (expectedDate) {
            expectedDate.setUTCDate(1);
            expectedDate.setUTCMonth(expectedDate.getUTCMonth() + 1);
        }
        const expectedKey = expectedDate ? expectedDate.toISOString().slice(0, 7) : null;
        const existing = expectedKey ? accountRows.find((item) => item.period_start.slice(0, 7) === expectedKey) : null;
        if (expectedKey) {
            const [expectedYear, expectedMonth] = expectedKey.split('-');
            year.value = expectedYear;
            month.value = String(Number(expectedMonth));
            setPeriodReadOnly(true);
        } else {
            setPeriodReadOnly(false);
        }
        if (existing) {
            stateMessage.querySelector('span:nth-child(2)').textContent = `The next reconciliation period is already ${existing.status === 'draft' ? 'Draft' : 'Pending Review'}. Resume it instead of creating another period.`;
            const link = stateMessage.querySelector('a') || document.createElement('a');
            link.href = @json(route('bank-reconciliation.periods.show', ['period' => '__PERIOD__']));
            link.href = link.href.replace('__PERIOD__', String(existing.id));
            link.textContent = ' Open existing period';
            link.className = 'font-semibold underline';
            stateMessage.append(link);
            stateMessage.hidden = false;
            createButton.disabled = true;
        } else {
            stateMessage.hidden = true;
            createButton.disabled = false;
        }
    };
    const syncOpeningBalance = () => {
        syncNextPeriod();
        const periodStart = month.value && year.value ? `${year.value}-${String(month.value).padStart(2, '0')}-01` : null;
        const previousDraft = reconciliationPeriodRows
            .filter((item) => item.status === 'draft' && item.bank_account === account.value && item.period_end && periodStart && item.period_end < periodStart)
            .sort((a, b) => b.period_end.localeCompare(a.period_end))[0];
        const previous = confirmedPeriodRows
            .filter((item) => item.bank_account === account.value && item.period_end && periodStart && item.period_end < periodStart)
            .sort((a, b) => b.period_end.localeCompare(a.period_end))[0];
        if (previousDraft) {
            opening.readOnly = false;
            opening.classList.remove('bg-slate-100', 'text-slate-600');
            help.textContent = 'You can enter an amount to review it, but finish the previous Draft period before creating this one.';
            explanationWrap.classList.add('hidden');
            explanation.required = false;
            stateMessage.querySelector('span:last-child').textContent = `Cannot create this period yet. The previous period ending ${previousDraft.period_end} is still Draft. Complete and submit it before starting a new period.`;
            stateMessage.hidden = false;
            createButton.disabled = false;
            return;
        }
        stateMessage.hidden = true;
        createButton.disabled = false;
        if (previous) {
            opening.value = Number(previous.ending_balance).toFixed(2);
            opening.readOnly = true;
            opening.classList.add('bg-slate-100', 'text-slate-600');
            help.textContent = `Auto-filled from the confirmed ${previous.period_end} period and locked for continuity.`;
            explanationWrap.classList.add('hidden');
            explanation.required = false;
        } else {
            opening.readOnly = false;
            opening.classList.remove('bg-slate-100', 'text-slate-600');
            help.textContent = 'Use the actual LANDBANK statement or verified bank records for this amount.';
            explanationWrap.classList.remove('hidden');
            explanation.required = true;
        }
    };
    [month, year, account].forEach((field) => field?.addEventListener('change', syncOpeningBalance));
    syncOpeningBalance();
    @if($errors->hasAny(['period_month', 'period_year', 'bank_account', 'period_start', 'period_end', 'opening_balance', 'opening_balance_explanation', 'bank_ending_balance']))
    document.getElementById('new-bank-period-modal')?.showModal();
    @endif
}
const periodBody = document.querySelector('#bank-period-modal .bank-modal-body');
const periodWorkflowTemplate = document.querySelector('#bank-period-workflow-template');
if (periodWorkflowTemplate && periodBody) {
    periodBody.querySelector('form[action$="/periods"]')?.remove();
    [...periodBody.children].find((child) => child.querySelector?.('p.font-semibold'))?.remove();
    periodBody.prepend(periodWorkflowTemplate.content.cloneNode(true));
    const workflow = periodBody.querySelector('[data-bank-period-workflow]');
    const footer = document.querySelector('#bank-period-modal .bank-modal-footer');
    const actionBlock = workflow?.querySelector('[data-period-actions]');
    if (actionBlock && footer) {
        footer.prepend(...actionBlock.childNodes);
        actionBlock.remove();
    }
    const activatePeriodStep = (number) => {
        workflow?.querySelectorAll('[data-period-panel]').forEach((panel) => panel.classList.toggle('hidden', panel.dataset.periodPanel !== String(number)));
        workflow?.querySelectorAll('[data-period-step]').forEach((step) => step.setAttribute('aria-selected', step.dataset.periodStep === String(number) ? 'true' : 'false'));
    };
    workflow?.querySelectorAll('[data-period-step]').forEach((step) => step.addEventListener('click', () => activatePeriodStep(step.dataset.periodStep)));
    workflow?.querySelectorAll('[data-period-jump]').forEach((button) => button.addEventListener('click', () => activatePeriodStep(button.dataset.periodJump)));
    workflow?.querySelector('[data-guided-action="match"]')?.addEventListener('click', () => {
        document.getElementById('bank-period-modal')?.close();
        activateDetailsTab('transactions');
        activateTransactionView('needs');
        document.querySelector('[data-reconciliation-board]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    });
    workflow?.querySelector('[data-period-discrepancies]')?.addEventListener('click', () => {
        document.getElementById('bank-period-modal')?.close();
        activateDetailsTab('discrepancies');
    });
}
const discrepancyTemplate = document.querySelector('#bank-discrepancy-template');
const discrepancyValidationFailed = @json($discrepancyValidationFailed);
if (discrepancyValidationFailed) {
    document.getElementById('unmatched-system-record-modal')?.showModal();
}
const discrepancyModal = document.getElementById('discrepancy-data-source');
const discrepancyReports = [...(discrepancyModal?.querySelectorAll('[data-discrepancy-list] article') || [])];
let discrepancyStatusFilter = 'all';
const normalizeReviewStatus = (value) => value.trim().toLowerCase().replace(/\s+/g, '_');
discrepancyReports.forEach((report, index) => {
    const badges = report.querySelectorAll('.rounded-full');
    const resolutionBadge = badges[0];
    const statusBadge = badges[1];
    const rawStatus = normalizeReviewStatus(statusBadge?.textContent || 'pending');
    const status = rawStatus === 'correction_required' ? 'correction_requested' : rawStatus === 'accepted' ? 'accepted' : 'pending';
    const isResolved = ['resolved', 'accounted'].includes(normalizeReviewStatus(resolutionBadge?.textContent || ''));
    report.dataset.discrepancyReviewStatus = isResolved ? 'resolved' : status;
    if (statusBadge) statusBadge.textContent = status === 'accepted' ? 'Accepted' : status === 'correction_requested' ? 'Correction Required' : 'Pending Review';
    report.dataset.discrepancyReportIndex = String(index);
});
const applyDiscrepancyFilters = () => {
    const query = (discrepancyModal?.querySelector('[data-discrepancy-search]')?.value || '').trim().toLowerCase();
    discrepancyReports.forEach((report) => {
        const matchesStatus = discrepancyStatusFilter === 'all' || report.dataset.discrepancyReviewStatus === discrepancyStatusFilter;
        const matchesSearch = !query || (report.textContent || '').toLowerCase().includes(query);
        report.hidden = !matchesStatus || !matchesSearch;
    });
};
discrepancyModal?.querySelectorAll('[data-discrepancy-filter]').forEach((button) => button.addEventListener('click', () => {
    discrepancyStatusFilter = button.dataset.discrepancyFilter || 'all';
    discrepancyModal.querySelectorAll('[data-discrepancy-filter]').forEach((filterButton) => filterButton.setAttribute('aria-pressed', filterButton === button ? 'true' : 'false'));
    applyDiscrepancyFilters();
}));
discrepancyModal?.querySelector('[data-discrepancy-search]')?.addEventListener('input', applyDiscrepancyFilters);
const discrepancyDetailData = (() => { try { return JSON.parse(document.getElementById('discrepancy-report-data')?.textContent || '[]'); } catch { return []; } })();
const discrepancyTableRows = [];
if (discrepancyModal && discrepancyReports.length) {
    const table = document.createElement('table');
    table.className = 'w-full min-w-[42rem] text-left text-sm';
    table.innerHTML = '<thead class="bg-slate-50 text-xs uppercase tracking-wide text-slate-500"><tr><th class="px-3 py-2">Discrepancy Type</th><th class="px-3 py-2">Amount</th><th class="px-3 py-2">Resolution Status</th><th class="px-3 py-2">Admin Decision</th><th class="px-3 py-2 text-right">Actions</th></tr></thead>';
    const body = document.createElement('tbody');
    discrepancyReports.forEach((report, index) => {
        const cells = report.querySelectorAll('.rounded-full');
        const row = document.createElement('tr');
        row.dataset.discrepancyDetails = 'true';
        row.dataset.discrepancyReportIndex = String(index);
        row.dataset.discrepancyReviewStatus = report.dataset.discrepancyReviewStatus;
        row.dataset.discrepancySearchText = (report.textContent || '').toLowerCase();
        row.className = 'cursor-pointer border-t border-slate-200 transition hover:bg-blue-50';
        row.innerHTML = `<td class="px-3 py-3 font-semibold text-slate-900">${discrepancyDetailData[index]?.type || 'Discrepancy'}</td><td class="px-3 py-3 font-semibold text-slate-900">${discrepancyDetailData[index]?.amount || '—'}</td><td class="px-3 py-3 capitalize text-slate-700">${cells[0]?.textContent || 'Unresolved'}</td><td class="px-3 py-3 font-semibold ${['accepted', 'resolved'].includes(row.dataset.discrepancyReviewStatus) ? 'text-emerald-700' : row.dataset.discrepancyReviewStatus === 'correction_requested' ? 'text-rose-700' : 'text-amber-700'}">${cells[1]?.textContent || 'Pending Review'}</td><td class="px-3 py-3 text-right"></td>`;
        const actions = report.querySelector('.mt-2')?.cloneNode(true);
        const view = document.createElement('button');
        view.type = 'button'; view.textContent = 'View'; view.dataset.discrepancyDetails = 'true';
        view.dataset.discrepancyReportIndex = String(index);
        view.className = 'mr-2 rounded border border-blue-200 px-2 py-1 text-xs font-semibold text-blue-700 hover:bg-blue-50';
        row.lastElementChild.append(view);
        if (actions) row.lastElementChild.append(actions);
        body.append(row);
        report.remove();
        discrepancyTableRows.push(row);
    });
    table.append(body);
    const list = discrepancyModal.querySelector('[data-discrepancy-list]');
    list?.append(table);
}
const applyDiscrepancyTableFilters = () => {
    const query = (discrepancyModal?.querySelector('[data-discrepancy-search]')?.value || '').trim().toLowerCase();
    discrepancyTableRows.forEach((row) => { row.hidden = !((discrepancyStatusFilter === 'all' || row.dataset.discrepancyReviewStatus === discrepancyStatusFilter) && (!query || row.dataset.discrepancySearchText.includes(query))); });
};
discrepancyModal?.querySelectorAll('[data-discrepancy-filter]').forEach((button) => button.addEventListener('click', applyDiscrepancyTableFilters));
discrepancyModal?.querySelector('[data-discrepancy-search]')?.addEventListener('input', applyDiscrepancyTableFilters);
const adminReviewPanel = document.querySelector('[data-admin-review-panel]');
const adminReviewForm = adminReviewPanel?.querySelector('[data-admin-review-form]');
const adminReviewDecision = adminReviewForm?.querySelector('[data-admin-review-decision]');
const adminReviewNote = adminReviewForm?.querySelector('[data-admin-review-note]');
const adminReviewError = adminReviewForm?.querySelector('[data-admin-review-error]');
const adminReviewSubmit = adminReviewForm?.querySelector('[data-admin-review-submit]');
adminReviewForm?.addEventListener('submit', (event) => {
    const decision = adminReviewDecision?.value || '';
    const note = adminReviewNote?.value.trim() || '';
    if (!decision || (decision === 'correction_requested' && !note)) {
        event.preventDefault();
        if (adminReviewError) {
            adminReviewError.textContent = decision === 'correction_requested'
                ? 'Admin remarks are required when returning a discrepancy to Staff.'
                : 'Select an Admin decision before saving.';
            adminReviewError.hidden = false;
        }
        adminReviewNote?.focus();
        return;
    }
    adminReviewForm.action = decision === 'accepted'
        ? adminReviewForm.dataset.acceptedUrl
        : adminReviewForm.dataset.correctionUrl;
    if (adminReviewSubmit) {
        adminReviewSubmit.disabled = true;
        adminReviewSubmit.textContent = 'Saving…';
    }
});
adminReviewDecision?.addEventListener('change', () => {
    const requiresNote = adminReviewDecision.value === 'correction_requested';
    adminReviewNote.required = requiresNote;
    adminReviewNote.setAttribute('aria-required', requiresNote ? 'true' : 'false');
    if (adminReviewError) adminReviewError.hidden = true;
});
window.openDiscrepancyDetails = (data) => {
    const detailModal = document.getElementById('bank-discrepancy-details-modal');
    detailModal?.querySelectorAll('[data-detail-field]').forEach((field) => { field.textContent = data[field.dataset.detailField] || '—'; });
    detailModal?.querySelector('[data-resolution-view]')?.remove();
    detailModal?.querySelector('[data-resolve-open]')?.remove();
    if (adminReviewPanel && adminReviewForm && adminReviewDecision && adminReviewNote) {
        const canReview = data.can_review === true && data.decision === 'Pending Review' && data.review_accepted_url && data.review_correction_url;
        adminReviewPanel.hidden = !canReview;
        adminReviewDecision.value = '';
        adminReviewNote.value = '';
        adminReviewNote.required = false;
        adminReviewNote.setAttribute('aria-required', 'false');
        if (adminReviewError) adminReviewError.hidden = true;
        if (adminReviewSubmit) {
            adminReviewSubmit.disabled = false;
            adminReviewSubmit.textContent = 'Save Admin Decision';
        }
        if (canReview) {
            adminReviewForm.dataset.acceptedUrl = data.review_accepted_url;
            adminReviewForm.dataset.correctionUrl = data.review_correction_url;
        }
    }
    const resolutionView = document.createElement('section');
    resolutionView.dataset.resolutionView = 'true';
    resolutionView.className = 'rounded-lg border border-emerald-200 bg-emerald-50 p-3';
    resolutionView.innerHTML = `<h3 class="text-sm font-semibold text-emerald-900">Resolution details</h3><p class="mt-1 whitespace-pre-wrap text-sm text-emerald-900">${data.resolution_explanation || 'No Staff resolution has been saved.'}</p><p class="mt-2 text-xs text-emerald-800">Resolved by: ${data.resolved_by || 'Not resolved'}${data.resolved_at ? ` · ${data.resolved_at}` : ''}</p>${data.resolution_evidence ? `<p class="mt-1 text-xs font-semibold text-emerald-800">${data.resolution_evidence}</p><iframe title="Resolution evidence preview" src="${data.resolution_evidence_url}" class="mt-2 h-48 w-full rounded border border-emerald-200 bg-white"></iframe>` : ''}`;
    detailModal?.querySelector('.bank-modal-body')?.append(resolutionView);
    if (data.decision === 'Accepted' && data.resolution_status === 'Unresolved' && data.resolve_url && @json((bool) auth()->user()->can('resolveDiscrepancy', $latestReconciliationPeriod))) {
        const resolveButton = document.createElement('button');
        resolveButton.type = 'button'; resolveButton.textContent = 'Resolve Discrepancy'; resolveButton.dataset.resolveOpen = 'true';
        resolveButton.className = 'primary-button';
        resolveButton.addEventListener('click', () => {
            const resolveModal = document.getElementById('bank-discrepancy-resolve-modal');
            const form = resolveModal?.querySelector('[data-discrepancy-resolve-form]');
            if (!resolveModal || !form) return;
            form.action = data.resolve_url;
            resolveModal.querySelector('[data-resolve-summary-type]').textContent = data.type || 'Discrepancy';
            resolveModal.querySelector('[data-resolve-summary-amount]').textContent = `Amount: ${data.amount || '—'}`;
            form.querySelector('[data-resolution-explanation]').value = '';
            resolveModal.showModal();
        });
        detailModal?.querySelector('.bank-modal-footer')?.prepend(resolveButton);
    }
    discrepancyModal?.close?.();
    detailModal?.showModal();
};
discrepancyModal?.addEventListener('click', (event) => {
    const report = event.target.closest?.('[data-discrepancy-details]');
    if (!report || (event.target.closest('form, input, select, textarea, a') && !event.target.closest('button[data-discrepancy-details]'))) return;
    window.openDiscrepancyDetails(discrepancyDetailData[Number(report.dataset.discrepancyReportIndex)] || {});
});
document.querySelector('[data-discrepancy-reports-table]')?.addEventListener('click', (event) => {
    const button = event.target.closest?.('[data-discrepancy-details]');
    if (!button) return;
    window.openDiscrepancyDetails(discrepancyDetailData[Number(button.dataset.discrepancyReportIndex)] || {});
});
const discrepancyDirectionFilters = document.querySelector('[data-discrepancy-direction-filters]');
const discrepancyDirectionRows = [...document.querySelectorAll('[data-discrepancy-report-row]')];
const discrepancyDirectionEmpty = document.querySelector('[data-discrepancy-direction-empty]');
discrepancyDirectionFilters?.addEventListener('click', (event) => {
    const selected = event.target.closest?.('[data-discrepancy-direction]');
    if (!selected) return;
    const direction = selected.dataset.discrepancyDirection || 'all';
    let visibleCount = 0;
    discrepancyDirectionRows.forEach((row) => {
        row.hidden = direction !== 'all' && row.dataset.transactionDirection !== direction;
        if (!row.hidden) visibleCount += 1;
    });
    discrepancyDirectionFilters.querySelectorAll('[data-discrepancy-direction]').forEach((button) => {
        const active = button === selected;
        button.setAttribute('aria-pressed', active ? 'true' : 'false');
        button.classList.toggle('bg-blue-600', active);
        button.classList.toggle('text-white', active);
        button.classList.toggle('shadow-sm', active);
        button.classList.toggle('text-slate-600', !active);
    });
    if (discrepancyDirectionEmpty) discrepancyDirectionEmpty.hidden = visibleCount > 0;
});
const discrepancyPageSize = 5;
let discrepancyPage = 1;
const discrepancyPagination = () => {
    const selectedDirection = discrepancyDirectionFilters?.querySelector('[aria-pressed="true"]')?.dataset.discrepancyDirection || 'all';
    const query = (document.querySelector('[data-discrepancy-search]')?.value || '').trim().toLowerCase();
    const filtered = discrepancyDirectionRows.filter((row) => (selectedDirection === 'all' || row.dataset.transactionDirection === selectedDirection) && (!query || (row.dataset.discrepancySearch || row.textContent || '').toLowerCase().includes(query)));
    const pages = Math.max(1, Math.ceil(filtered.length / discrepancyPageSize));
    discrepancyPage = Math.min(discrepancyPage, pages);
    discrepancyDirectionRows.forEach((row) => { row.hidden = true; });
    filtered.slice((discrepancyPage - 1) * discrepancyPageSize, discrepancyPage * discrepancyPageSize).forEach((row) => { row.hidden = false; });
    const summary = document.querySelector('[data-discrepancy-summary]');
    if (summary) summary.textContent = filtered.length ? `Showing ${(discrepancyPage - 1) * discrepancyPageSize + 1}–${Math.min(discrepancyPage * discrepancyPageSize, filtered.length)} of ${filtered.length}` : 'No discrepancy reports';
    const pagesEl = document.querySelector('[data-discrepancy-pages]');
    if (pagesEl) pagesEl.innerHTML = Array.from({length: pages}, (_, i) => `<button type="button" data-discrepancy-page="${i + 1}" class="rounded px-2 py-1 ${i + 1 === discrepancyPage ? 'bg-blue-600 text-white' : 'border text-slate-600'}">${i + 1}</button>`).join('');
    document.querySelector('[data-discrepancy-prev]')?.toggleAttribute('disabled', discrepancyPage <= 1);
    document.querySelector('[data-discrepancy-next]')?.toggleAttribute('disabled', discrepancyPage >= pages);
    if (discrepancyDirectionEmpty) discrepancyDirectionEmpty.hidden = filtered.length > 0;
};
discrepancyDirectionFilters?.addEventListener('click', () => { discrepancyPage = 1; setTimeout(discrepancyPagination); });
document.querySelector('[data-discrepancy-search]')?.addEventListener('input', () => { discrepancyPage = 1; discrepancyPagination(); });
document.querySelector('[data-discrepancy-prev]')?.addEventListener('click', () => { discrepancyPage = Math.max(1, discrepancyPage - 1); discrepancyPagination(); });
document.querySelector('[data-discrepancy-next]')?.addEventListener('click', () => { discrepancyPage += 1; discrepancyPagination(); });
document.querySelector('[data-discrepancy-pages]')?.addEventListener('click', (event) => { const button = event.target.closest('[data-discrepancy-page]'); if (button) { discrepancyPage = Number(button.dataset.discrepancyPage); discrepancyPagination(); } });
discrepancyPagination();
const selectedDiscrepancyIndex = @json($selectedDiscrepancyIndex === false ? null : $selectedDiscrepancyIndex);
if (selectedDiscrepancyIndex !== null && discrepancyDetailData[selectedDiscrepancyIndex]) {
    activateDetailsTab('discrepancies', false);
    const selectedRow = discrepancyTableRows[selectedDiscrepancyIndex];
    selectedRow?.classList.add('bg-blue-50', 'ring-1', 'ring-inset', 'ring-blue-200');
    selectedRow?.scrollIntoView({ block: 'center' });
    window.openDiscrepancyDetails(discrepancyDetailData[selectedDiscrepancyIndex]);
}
const resolutionFile = document.querySelector('[data-resolution-file]');
const resolutionDropzone = document.querySelector('[data-resolution-dropzone]');
const resolutionPreview = document.querySelector('[data-resolution-file-preview]');
const resolutionRemove = document.querySelector('[data-resolution-file-remove]');
const refreshResolutionFile = () => {
    const file = resolutionFile?.files?.[0];
    if (!file) { if (resolutionPreview) { resolutionPreview.hidden = true; resolutionPreview.textContent = ''; } resolutionRemove?.setAttribute('hidden', ''); return; }
    if (resolutionPreview) { resolutionPreview.hidden = false; resolutionPreview.textContent = `${file.name} · ${(file.size / 1024 / 1024).toFixed(2)} MB`; }
    resolutionRemove?.removeAttribute('hidden');
};
resolutionDropzone?.addEventListener('click', () => resolutionFile?.click());
resolutionFile?.addEventListener('change', refreshResolutionFile);
resolutionRemove?.addEventListener('click', () => { if (resolutionFile) resolutionFile.value = ''; refreshResolutionFile(); });
resolutionDropzone?.addEventListener('dragover', (event) => { event.preventDefault(); resolutionDropzone.classList.add('border-blue-600'); });
resolutionDropzone?.addEventListener('dragleave', () => resolutionDropzone.classList.remove('border-blue-600'));
resolutionDropzone?.addEventListener('drop', (event) => { event.preventDefault(); resolutionDropzone.classList.remove('border-blue-600'); if (resolutionFile && event.dataTransfer.files.length) { resolutionFile.files = event.dataTransfer.files; refreshResolutionFile(); } });
const periodForm = document.querySelector('#bank-period-modal form[action$="/periods"]');
const suggestedPeriodStart = @json($suggestedPeriodStart);
const suggestedPeriodEnd = @json($suggestedPeriodEnd);
if (periodForm) {
    if (!periodForm.querySelector('[name="bank_account"]')) {
        const accountLabel = document.createElement('label');
        accountLabel.className = 'block space-y-1 text-sm font-semibold text-slate-800';
        accountLabel.textContent = 'Bank account';
        const accountSelect = document.createElement('select');
        accountSelect.name = 'bank_account'; accountSelect.required = true; accountSelect.className = 'mt-1 w-full rounded border-slate-300 text-sm';
        @json($bankAccounts).forEach((account) => accountSelect.append(new Option(account, account)));
        accountLabel.append(accountSelect); periodForm.prepend(accountLabel);
    }
    const periodFields = [
        ['period_start', 'Period starts', 'The first date covered by this bank statement. Verify it against the statement before saving.', suggestedPeriodStart],
        ['period_end', 'Period ends', 'The last date covered by this bank statement. Verify it against the statement before saving.', suggestedPeriodEnd],
        ['opening_balance', 'Starting Bank Balance', 'Enter the bank balance at the beginning of the period. This is not available from the imported transaction rows, so verify it from the statement.', null],
        ['bank_ending_balance', 'Remaining Bank Balance', 'Enter the balance shown by LANDBANK at the end of the period. Verify it from the statement before saving.', null],
    ];
    periodFields.forEach(([name, labelText, helperText, suggestion]) => {
        const input = periodForm.querySelector(`[name="${name}"]`);
        if (! input) return;
        input.setAttribute('aria-label', labelText);
        if (name === 'opening_balance' || name === 'bank_ending_balance') input.placeholder = labelText;
        if (! input.value && suggestion) input.value = suggestion;
        const group = document.createElement('div');
        group.className = 'space-y-1.5';
        const label = document.createElement('label');
        label.htmlFor = `reconciliation-${name}`;
        label.className = 'block text-sm font-semibold text-slate-800';
        label.textContent = labelText;
        input.id = label.htmlFor;
        const helper = document.createElement('p');
        helper.className = 'text-xs leading-5 text-slate-500';
        helper.textContent = helperText;
        input.parentNode.insertBefore(group, input);
        group.append(label, input, helper);
    });
}
document.querySelectorAll('dialog[id^="bank-entry-"] .bank-modal-body > p.mt-5').forEach((message) => message.remove());
document.querySelectorAll('dialog[id^="bank-entry-"]').forEach((dialog) => {
    dialog.addEventListener('toggle', () => {
        if (true) return; // Legacy action templates remain for compatibility but are never injected into read-only transaction details.
        const template = document.getElementById('bank-actions-' + dialog.id.replace('bank-entry-', ''));
        const body = dialog.querySelector('.bank-modal-body');
        if (! template || ! body) return;
        const content = template.content.cloneNode(true);
        const wrapper = document.createElement('div');
        wrapper.dataset.bankActionContent = 'true';
        wrapper.className = 'mt-5 space-y-3 border-t border-slate-200 pt-5';
        wrapper.append(content);
        body.append(wrapper);
        const footer = dialog.querySelector('.bank-modal-footer');
        const primaryAction = wrapper.querySelector('[data-primary-action]');
        if (primaryAction && footer) {
            const form = primaryAction.closest('form');
            if (form?.id) primaryAction.setAttribute('form', form.id);
            footer.prepend(primaryAction);
        }
        wrapper.querySelectorAll('[data-withdrawal-match]').forEach((form) => {
            const amount = Number(form.dataset.withdrawalAmount || 0);
            const difference = form.querySelector('[data-withdrawal-difference]');
            const finalize = form.querySelector('[data-withdrawal-finalize]');
            const update = () => {
                const selected = [...form.querySelectorAll('input[type="checkbox"]:checked')].reduce((total, input) => total + Number(input.dataset.disbursementAmount || 0), 0);
                const delta = amount - selected;
                if (difference) difference.textContent = 'PHP ' + delta.toFixed(2);
                if (finalize) finalize.disabled = Math.abs(delta) >= 0.005;
            };
            form.addEventListener('change', update);
            update();
        });
        wrapper.querySelector('[data-open-period-after-close]')?.addEventListener('click', () => {
            dialog.close();
            document.getElementById('bank-period-modal')?.showModal();
        });
        const periodButton = wrapper.querySelector('[data-open-period-after-close]');
        if (periodButton) periodButton.textContent = 'Review discrepancy controls';
    });
});
document.addEventListener('click', (event) => {
    const action = event.target.closest?.('[data-discrepancy-action]');
    if (! action) return;
    const entryDialog = action.closest('dialog');
    entryDialog?.close();
    const period = document.getElementById('bank-period-modal');
    period?.showModal();
    period?.querySelector('[data-period-step="3"]')?.click();
    period?.querySelector('[data-period-discrepancies]')?.click();
});
const withdrawalValidationId = @json($withdrawalValidationId);
if (withdrawalValidationId) {
    document.getElementById('bank-entry-' + withdrawalValidationId)?.showModal();
}
const suggestionValidationId = @json($suggestionValidationId);
if (suggestionValidationId) {
    document.getElementById('withdrawal-suggestion-modal')?.showModal();
}
const unmatchedRecordModal = document.getElementById('unmatched-system-record-modal');
const unmatchedRecordForm = document.querySelector('[data-unmatched-record-form]');
const canReportUnmatched = @json((bool) ($activePeriod?->isDraft() && auth()->user()->can('prepare', \App\Models\BankReconciliation::class)));
const unmatchedMoney = (amount) => 'PHP ' + Number(amount || 0).toLocaleString(undefined, {minimumFractionDigits: 2, maximumFractionDigits: 2});
const clearUnmatchedEvidencePreview = () => {
    const uploader = unmatchedRecordForm?.querySelector('[data-evidence-uploader]');
    uploader?.querySelector('[data-evidence-list]')?.replaceChildren();
    uploader?.querySelector('[data-evidence-list]')?.classList.add('hidden');
    const error = uploader?.querySelector('[data-evidence-error]');
    if (error) { error.textContent = ''; error.classList.add('hidden'); }
};
const discrepancyTypeOptions = {
    incoming: ['deposit_in_transit', 'cash_not_deposited', 'recording_error', 'unidentified_transaction', 'other'],
    outgoing: ['bank_charge', 'outstanding_check', 'recording_error', 'unidentified_transaction', 'other'],
    system: ['interest', 'deposit_in_transit', 'cash_not_deposited', 'outstanding_check', 'recording_error', 'unidentified_transaction', 'other'],
    all: ['interest', 'bank_charge', 'deposit_in_transit', 'cash_not_deposited', 'outstanding_check', 'recording_error', 'unidentified_transaction', 'other'],
};
const syncDiscrepancyTypeOptions = () => {
    const select = unmatchedRecordForm?.querySelector('[data-unmatched-type]');
    const help = unmatchedRecordForm?.querySelector('[data-unmatched-reason-help]');
    const customWrap = unmatchedRecordForm?.querySelector('[data-custom-type-wrap]');
    const customInput = unmatchedRecordForm?.querySelector('[data-custom-type]');
    if (!select) return;
    const allowed = discrepancyTypeOptions[unmatchedRecordForm.dataset.discrepancyContext || 'all'] || discrepancyTypeOptions.all;
    [...select.options].forEach((option) => {
        const visible = !option.value || allowed.includes(option.value);
        option.hidden = !visible;
        option.disabled = !visible;
    });
    const selected = select.selectedOptions[0];
    if (help && selected?.dataset.description) help.textContent = selected.dataset.description;
    const isOther = select.value === 'other';
    customWrap?.classList.toggle('hidden', !isOther);
    if (customInput) customInput.required = isOther;
    if (!isOther && customInput) customInput.value = '';
};
const openUnmatchedRecordModal = (record, direction) => {
    if (!unmatchedRecordModal || !unmatchedRecordForm) return;
    unmatchedRecordForm.reset();
    clearUnmatchedEvidencePreview();
    unmatchedRecordForm.action = unmatchedRecordForm.dataset.createAction;
    unmatchedRecordForm.dataset.discrepancyContext = 'system';
    unmatchedRecordForm.querySelector('[data-unmatched-method]').value = 'POST';
    unmatchedRecordForm.querySelector('[data-unmatched-record-label]').textContent = `${record.label}${record.reference ? ' · ' + record.reference : ''}`;
    unmatchedRecordForm.querySelector('[data-unmatched-record-amount]').textContent = `Amount: ${unmatchedMoney(record.amount)}`;
    unmatchedRecordForm.querySelector('[data-unmatched-amount]').value = Number(record.amount).toFixed(2);
    unmatchedRecordForm.querySelector('[data-unmatched-type]').value = direction === 'withdrawal' ? 'outstanding_check' : 'deposit_in_transit';
    unmatchedRecordForm.querySelector('[data-unmatched-classification]').value = 'timing_difference';
    unmatchedRecordForm.querySelector('[data-unmatched-carry-forward]').value = '1';
    unmatchedRecordForm.querySelector('[data-unmatched-bank-entry]').value = '';
    unmatchedRecordForm.querySelector('[data-unmatched-system-type]').value = direction === 'withdrawal' ? 'cash_disbursement' : 'contribution';
    unmatchedRecordForm.querySelector('[data-unmatched-system-id]').value = record.id;
    unmatchedRecordForm.querySelector('[data-unmatched-submit]').textContent = 'Report Discrepancy';
    unmatchedRecordForm.querySelector('[data-unmatched-reason-help]').textContent = direction === 'withdrawal'
        ? 'Use Outstanding Check when a recorded payment has not cleared the bank. Use Recording Error when the system record needs correction.'
        : 'Deposit in Transit means a deposit was made but has not posted at LANDBANK. Cash Not Yet Deposited means cash is recorded internally but has not yet been deposited.';
    syncDiscrepancyTypeOptions();
    unmatchedRecordModal.showModal();
};
unmatchedRecordForm?.querySelector('[data-unmatched-type]')?.addEventListener('change', (event) => {
    const accounting = event.target.value === 'recording_error';
    unmatchedRecordForm.querySelector('[data-unmatched-classification]').value = accounting ? 'accounting_adjustment' : 'timing_difference';
    unmatchedRecordForm.querySelector('[data-unmatched-carry-forward]').value = accounting ? '0' : '1';
    unmatchedRecordForm.querySelector('[data-unmatched-reason-help]').textContent = event.target.value === 'cash_not_deposited'
        ? 'Cash Not Yet Deposited means cash is recorded internally but has not yet been deposited to LANDBANK.'
        : event.target.value === 'deposit_in_transit'
            ? 'Deposit in Transit means a deposit was made but has not posted at LANDBANK.'
            : event.target.value === 'outstanding_check'
                ? 'Outstanding Check means a recorded payment has not cleared the bank.'
                : 'Recording Error means the system record needs correction or additional review.';
    syncDiscrepancyTypeOptions();
    });
const openBankDiscrepancyModal = (button) => {
    if (!unmatchedRecordModal || !unmatchedRecordForm) return;
    unmatchedRecordForm.reset();
    clearUnmatchedEvidencePreview();
    unmatchedRecordForm.action = unmatchedRecordForm.dataset.createAction;
    unmatchedRecordForm.dataset.discrepancyContext = button.dataset.bankType === 'withdrawal' ? 'outgoing' : 'incoming';
    unmatchedRecordForm.querySelector('[data-unmatched-method]').value = 'POST';
    unmatchedRecordForm.querySelector('[data-unmatched-record-label]').textContent = `${button.dataset.bankDescription || 'LANDBANK transaction'}${button.dataset.bankReference ? ' · ' + button.dataset.bankReference : ''}`;
    unmatchedRecordForm.querySelector('[data-unmatched-record-amount]').textContent = `Amount: ${unmatchedMoney(button.dataset.bankAmount)}`;
    unmatchedRecordForm.querySelector('[data-unmatched-amount]').value = Number(button.dataset.bankAmount || 0).toFixed(2);
    unmatchedRecordForm.querySelector('[data-unmatched-bank-entry]').value = button.dataset.bankId || '';
    unmatchedRecordForm.querySelector('[data-unmatched-system-type]').value = '';
    unmatchedRecordForm.querySelector('[data-unmatched-system-id]').value = '';
    unmatchedRecordForm.querySelector('[data-unmatched-submit]').textContent = 'Report Discrepancy';
    const bankContext = button.closest('dialog')?.innerText || '';
    const isBankCharge = (button.dataset.bankPaymentMethod && ['bank_charge', 'bank_fee', 'service_charge'].includes(button.dataset.bankPaymentMethod.toLowerCase())) || /service charge|bank charge|bank fee|transaction fee/i.test(bankContext);
    const type = isBankCharge ? 'bank_charge' : (button.dataset.bankType === 'withdrawal' ? 'outstanding_check' : 'unidentified_transaction');
    const select = unmatchedRecordForm.querySelector('[data-unmatched-type]');
    if (![...select.options].some((option) => option.value === type)) {
        const option = new Option('Unidentified Transaction', 'unidentified_transaction');
        select.append(option);
    }
    select.value = type;
    syncDiscrepancyTypeOptions();
    unmatchedRecordForm.querySelector('[data-unmatched-reason-help]').textContent = button.dataset.bankType === 'withdrawal'
        ? 'Use Outstanding Check when the payment has not cleared, or Recording Error when the bank transaction needs investigation.'
        : 'Use Unidentified Transaction when the deposit cannot yet be linked to a verified system record.';
    syncDiscrepancyTypeOptions();
    unmatchedRecordModal.showModal();
};
document.addEventListener('click', (event) => {
    const edit = event.target.closest?.('[data-edit-discrepancy]');
    if (!edit || !unmatchedRecordForm || !unmatchedRecordModal) return;
    unmatchedRecordForm.reset();
    clearUnmatchedEvidencePreview();
    unmatchedRecordForm.action = edit.dataset.editAction;
    unmatchedRecordForm.dataset.discrepancyContext = 'all';
    unmatchedRecordForm.querySelector('[data-unmatched-method]').value = 'PATCH';
    unmatchedRecordForm.querySelector('[data-unmatched-record-label]').textContent = 'Existing discrepancy report';
    unmatchedRecordForm.querySelector('[data-unmatched-record-amount]').textContent = `Amount: ${unmatchedMoney(edit.dataset.editAmount)}`;
    unmatchedRecordForm.querySelector('[data-unmatched-type]').value = edit.dataset.editType;
    unmatchedRecordForm.querySelector('[data-custom-type]').value = edit.dataset.editCustomType || '';
    unmatchedRecordForm.querySelector('[data-unmatched-classification]').value = edit.dataset.editClassification;
    unmatchedRecordForm.querySelector('[data-unmatched-amount]').value = Number(edit.dataset.editAmount).toFixed(2);
    unmatchedRecordForm.querySelector('[data-unmatched-reason-help]').textContent = 'Update the explanation or supporting evidence while this report is unresolved.';
    unmatchedRecordForm.querySelector('[name="explanation"]').value = edit.dataset.editExplanation || '';
    unmatchedRecordForm.querySelector('[name="evidence_reference"]').value = edit.dataset.editReference || '';
    unmatchedRecordForm.querySelector('[data-unmatched-submit]').textContent = 'Update Discrepancy';
    syncDiscrepancyTypeOptions();
    unmatchedRecordModal.showModal();
});
document.addEventListener('click', (event) => {
    const report = event.target.closest?.('[data-report-bank]');
    if (report) {
        document.getElementById('bank-entry-' + report.dataset.bankId)?.close();
        openBankDiscrepancyModal(report);
        return;
    }
    const go = event.target.closest?.('[data-go-to-matching]');
    if (go) {
        document.getElementById('bank-entry-' + go.dataset.bankId)?.close();
        activateDetailsTab('transactions');
        activateTransactionView('needs');
        const tab = document.querySelector(`[data-board-tab="${go.dataset.bankType === 'withdrawal' ? 'withdrawal' : 'deposit'}"]`);
        tab?.click();
        document.querySelector('[data-reconciliation-board]')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }
});
const board = document.querySelector('[data-reconciliation-board]');
document.querySelector('[data-manual-statement-action]')?.addEventListener('click', () => document.getElementById('manual-statement-modal')?.showModal());
if (board) {
    const canMatchTransactions = @json($canMatchTransactions);
    const boardBanks = @json($boardBankRows);
    const boardSystems = {
        deposit: @json($boardDepositRows),
        withdrawal: @json($boardWithdrawalRows),
    };
    const boardStart = @json($activePeriod?->period_start?->toDateString());
    const boardEnd = @json($activePeriod?->period_end?->toDateString());
    let boardType = 'deposit';
    const selected = {system: new Set(), bank: new Set()};
    // Earlier uncleared items remain eligible; future-dated records never do.
    const inPeriod = (date) => !boardEnd || !date || date <= boardEnd;
    const money = (amount) => '₱' + Number(amount || 0).toLocaleString('en-PH', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    const systemBody = board.querySelector('[data-board-system-body]');
    const bankBody = board.querySelector('[data-board-bank-body]');
    const emptySystem = board.querySelector('[data-board-system-empty]');
    const emptyBank = board.querySelector('[data-board-bank-empty]');
    const bankPageSummary = board.querySelector('[data-board-bank-summary]');
    const bankPages = board.querySelector('[data-board-bank-pages]');
    const bankPrevious = board.querySelector('[data-board-bank-prev]');
    const bankNext = board.querySelector('[data-board-bank-next]');
    const systemPageSummary = board.querySelector('[data-board-system-summary]');
    const systemPages = board.querySelector('[data-board-system-pages]');
    const systemPrevious = board.querySelector('[data-board-system-prev]');
    const systemNext = board.querySelector('[data-board-system-next]');
    const bankPagination = board.querySelector('[data-board-bank-pagination]');
    const systemPagination = board.querySelector('[data-board-system-pagination]');
    const boardPageSize = 5;
    const boardPage = {bank: 1, system: 1};
    const isMatched = (item) => ['matched', 'reconciled'].includes(String(item.status || '').toLowerCase());
    bankBody.addEventListener('click', (event) => {
        if (event.target.closest('input, button, a, label')) return;
        const row = event.target.closest('tr');
        const bankId = row?.querySelector('[data-board-select="bank"]')?.value;
        if (bankId) document.getElementById('bank-entry-' + bankId)?.showModal();
    });
    const bankInPeriod = (item) => (!boardStart || !item.date || (item.date >= boardStart && item.date <= boardEnd)) || Boolean(item.carriedForwardLabel);
    const systemInPeriod = (item) => !boardStart || !item.date || (item.date >= boardStart && item.date <= boardEnd);
    const updatePagination = (kind, total, page, summary, pagesElement, previous, next) => {
        const pages = Math.max(1, Math.ceil(total / boardPageSize));
        boardPage[kind] = Math.min(boardPage[kind], pages);
        const start = total ? ((boardPage[kind] - 1) * boardPageSize) + 1 : 0;
        const end = Math.min(boardPage[kind] * boardPageSize, total);
        summary.textContent = total ? `Showing ${start}–${end} of ${total}` : 'No records found';
        const pagination = kind === 'bank' ? bankPagination : systemPagination;
        pagination?.toggleAttribute('hidden', total === 0);
        previous.disabled = boardPage[kind] === 1;
        next.disabled = boardPage[kind] === pages;
        pagesElement.replaceChildren(...Array.from({length: pages}, (_, index) => {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = index + 1;
            button.className = 'rounded border border-slate-300 px-2 py-1.5';
            button.setAttribute('aria-current', boardPage[kind] === index + 1 ? 'page' : 'false');
            button.addEventListener('click', () => { boardPage[kind] = index + 1; renderBoard(); });
            return button;
        }));
    };
    const hasDiscrepancy = (item) => Boolean(item.discrepancy || item.discrepancyStatus);
    const needsMatch = (item) => !isMatched(item) && item.needsMatching !== false && !hasDiscrepancy(item);
    const matchesFilter = (item) => boardFilter === 'all' || (boardFilter === 'matched' ? isMatched(item) : needsMatch(item));
    const displayStatus = (item) => hasDiscrepancy(item) ? 'Discrepancy Reported' : (isMatched(item) ? 'Matched' : (item.statusLabel || item.status));
    const updateBoardState = () => {
        const systems = boardSystems[boardType].filter((item) => systemInPeriod(item) && matchesFilter(item));
        const banks = boardBanks.filter((item) => item.type === boardType && bankInPeriod(item) && matchesFilter(item));
        const systemTotal = [...selected.system].reduce((sum, id) => sum + Number(systems.find((item) => String(item.id) === String(id))?.amount || 0), 0);
        const bankTotal = [...selected.bank].reduce((sum, id) => sum + Number(banks.find((item) => String(item.id) === String(id))?.amount || 0), 0);
        const bankSelectionCount = selected.bank.size;
        const systemSelection = systems.filter((item) => selected.system.has(String(item.id)));
        const validSystemSelection = systemSelection.length === selected.system.size && systemSelection.length > 0;
        const validDirection = boardType === 'deposit' ? systemSelection.length === 1 : systemSelection.length > 0;
        const exact = bankSelectionCount === 1 && validSystemSelection && validDirection && Math.abs(systemTotal - bankTotal) < 0.005;
        const difference = bankTotal - systemTotal;
        board.querySelector('[data-board-system-count]').textContent = boardFilter === 'needs' ? systems.length + ' need attention' : systems.length + (boardFilter === 'matched' ? ' matched' : ' records');
        board.querySelector('[data-board-bank-count]').textContent = banks.length + (boardFilter === 'matched' ? ' matched' : boardFilter === 'all' ? ' total' : ' needing match');
        updatePagination('bank', banks.length, boardPage.bank, bankPageSummary, bankPages, bankPrevious, bankNext);
        updatePagination('system', systems.length, boardPage.system, systemPageSummary, systemPages, systemPrevious, systemNext);
        board.querySelector('[data-board-amount-summary]').textContent = `Bank amount: ${money(bankTotal)} · System amount: ${money(systemTotal)} · Difference: ${money(difference)}`;
        const help = board.querySelector('[data-board-selection-help]');
        const selection = board.querySelector('[data-board-selection]');
        board.querySelector('[data-board-selection-container]').classList.toggle('hidden', !canMatchTransactions || (bankSelectionCount === 0 && selected.system.size === 0));
        if (bankSelectionCount === 0) {
            selection.textContent = 'Select one LANDBANK transaction and its matching system record(s).';
            help.textContent = 'Confirm Match is disabled until one valid bank transaction and matching system record(s) are selected.';
        } else if (bankSelectionCount > 1) {
            selection.textContent = 'Only one LANDBANK transaction may be selected.';
            help.textContent = 'Confirm Match is disabled because multiple bank transactions are selected. Select only one.';
        } else if (!validSystemSelection || !validDirection) {
            selection.textContent = `Selected bank ${money(bankTotal)}. Choose a valid matching system record.`;
            help.textContent = boardType === 'deposit' ? 'Confirm Match is disabled because one verified donation must be selected for an incoming deposit.' : 'Confirm Match is disabled because at least one eligible approved disbursement must be selected.';
        } else if (!exact) {
            selection.textContent = `Selected bank ${money(bankTotal)} and system records ${money(systemTotal)}.`;
            help.textContent = `Confirm Match is disabled because the amounts differ by ${money(Math.abs(difference))}. Amounts must match exactly.`;
        } else {
            selection.textContent = `${selected.system.size} matching system record(s) selected.`;
            help.textContent = 'Amounts match. Confirm Match will update both tables and keep an audit record.';
        }
        board.querySelector('[data-board-clear]').disabled = !exact;
    };
    const checkbox = (kind, item) => { const input = document.createElement('input'); input.type = 'checkbox'; input.dataset.boardSelect = kind; input.value = item.id; input.checked = selected[kind].has(String(item.id)); input.addEventListener('change', () => { if (input.checked) { if (kind === 'bank') { selected.bank.clear(); bankBody.querySelectorAll('[data-board-select="bank"]').forEach((other) => { if (other !== input) other.checked = false; }); } selected[kind].add(String(item.id)); } else selected[kind].delete(String(item.id)); updateBoardState(); }); return input; };
    const renderBoard = () => {
        selected.system.clear(); selected.bank.clear(); systemBody.replaceChildren(); bankBody.replaceChildren();
        const systems = boardSystems[boardType].filter((item) => systemInPeriod(item) && matchesFilter(item));
        const banks = boardBanks.filter((item) => item.type === boardType && bankInPeriod(item) && matchesFilter(item));
        systems.slice((boardPage.system - 1) * boardPageSize, boardPage.system * boardPageSize).forEach((item) => { const row = document.createElement('tr'); row.className = 'border-t border-slate-100'; const select = document.createElement('td'); select.className = 'px-4 py-3'; if (canMatchTransactions) { const input = checkbox('system', item); input.disabled = isMatched(item); select.append(input); } const detail = document.createElement('td'); detail.className = 'px-4 py-3'; const label = document.createElement('strong'); label.textContent = item.label; const meta = document.createElement('span'); meta.className = 'block text-xs text-slate-500'; meta.textContent = `${item.detail || ''} · ${item.date || 'No date'}`; detail.append(label, meta); const amount = document.createElement('td'); amount.className = 'px-4 py-3 text-right font-semibold'; amount.textContent = money(item.amount); const status = document.createElement('td'); status.className = 'px-4 py-3 text-xs font-semibold ' + (hasDiscrepancy(item) ? 'text-amber-700' : isMatched(item) ? 'text-emerald-700' : 'text-slate-600'); status.textContent = displayStatus(item); row.append(select, detail, amount, status); if (canReportUnmatched && !isMatched(item) && !hasDiscrepancy(item)) { const actionCell = document.createElement('td'); actionCell.className = 'px-4 py-3 text-right'; const action = document.createElement('button'); action.type = 'button'; action.className = 'text-xs font-semibold text-amber-700 hover:text-amber-900'; action.textContent = 'Report Unmatched Record'; action.addEventListener('click', (event) => { event.preventDefault(); event.stopPropagation(); openUnmatchedRecordModal(item, boardType); }); actionCell.append(action); row.append(actionCell); } systemBody.append(row); });
        banks.slice((boardPage.bank - 1) * boardPageSize, boardPage.bank * boardPageSize).forEach((item) => { const row = document.createElement('tr'); row.className = 'border-t border-slate-100'; const select = document.createElement('td'); select.className = 'px-4 py-3'; if (canMatchTransactions) { const input = checkbox('bank', item); input.disabled = isMatched(item); select.append(input); } const detail = document.createElement('td'); detail.className = 'px-4 py-3'; const label = document.createElement('strong'); label.textContent = item.description; const meta = document.createElement('span'); meta.className = 'block text-xs text-slate-500'; meta.textContent = `${item.reference || 'No reference'} · ${item.date || 'No date'}${item.carriedForwardLabel ? ' · ' + item.carriedForwardLabel : ''}`; detail.append(label, meta); const amount = document.createElement('td'); amount.className = 'px-4 py-3 text-right font-semibold'; amount.textContent = money(item.amount); const status = document.createElement('td'); status.className = 'px-4 py-3 text-xs font-semibold ' + (hasDiscrepancy(item) ? 'text-amber-700' : isMatched(item) ? 'text-emerald-700' : 'text-amber-700'); status.textContent = displayStatus(item); row.append(select, detail, amount, status); bankBody.append(row); });
        emptySystem.textContent = @json($activePeriod?->isApproved() ? 'This reconciliation period is approved and locked.' : 'No eligible system records are available for this direction.');
        emptyBank.textContent = @json($activePeriod?->isApproved() ? 'This reconciliation period is approved and locked.' : 'No imported LANDBANK transactions are available for this direction.');
        emptySystem.classList.toggle('hidden', systems.length > 0); emptyBank.classList.toggle('hidden', banks.length > 0); updateBoardState();
    };
    // Scanned PDFs have no parsed statement rows yet, so show the full system
    // record context by default; digital periods retain the action-first view.
    let boardFilter = @json($activePeriod?->isDraft() ? 'needs' : 'all');
    const setBoardTab = (tab) => { boardType = tab.dataset.boardTab; board.querySelectorAll('[data-board-tab]').forEach((item) => { const active = item === tab; item.setAttribute('aria-selected', active ? 'true' : 'false'); item.classList.toggle('bg-blue-600', active); item.classList.toggle('text-white', active); item.classList.toggle('shadow-sm', active); item.classList.toggle('bg-white', !active); item.classList.toggle('text-slate-600', !active); item.classList.toggle('text-blue-700', !active); }); renderBoard(); };
    board.querySelectorAll('[data-board-tab]').forEach((tab) => tab.addEventListener('click', () => setBoardTab(tab)));
    board.querySelectorAll('[data-board-filter]').forEach((filter) => filter.addEventListener('click', () => { boardFilter = filter.dataset.boardFilter; boardPage.bank = 1; boardPage.system = 1; board.querySelectorAll('[data-board-filter]').forEach((item) => { const active = item === filter; item.classList.toggle('bg-blue-50', active); item.classList.toggle('text-blue-700', active); item.classList.toggle('text-slate-600', !active); }); renderBoard(); }));
    board.querySelectorAll('[data-board-filter]').forEach((item) => { const active = item.dataset.boardFilter === boardFilter; item.classList.toggle('bg-blue-50', active); item.classList.toggle('text-blue-700', active); item.classList.toggle('text-slate-600', !active); });
    board.querySelectorAll('[data-board-tab]').forEach((tab) => tab.addEventListener('click', () => { boardPage.bank = 1; boardPage.system = 1; renderBoard(); }));
    bankPrevious.addEventListener('click', () => { if (boardPage.bank > 1) { boardPage.bank--; renderBoard(); } });
    bankNext.addEventListener('click', () => { boardPage.bank++; renderBoard(); });
    systemPrevious.addEventListener('click', () => { if (boardPage.system > 1) { boardPage.system--; renderBoard(); } });
    systemNext.addEventListener('click', () => { boardPage.system++; renderBoard(); });
    board.querySelector('[data-board-clear]').addEventListener('click', async () => { const bank = boardBanks.find((item) => String(item.id) === [...selected.bank][0]); if (!bank) return; const form = document.createElement('form'); form.method = 'POST'; form.action = boardType === 'deposit' ? bank.matchUrl : bank.outgoingFinalizeUrl; form.hidden = true; const token = document.querySelector('input[name="_token"]')?.value; [[' _token', token], ['bank_ledger_entry_id', bank.id], ['withdrawal_id', bank.id]].forEach(([name, value]) => { if (name.trim() !== ' _token' || token) { const input = document.createElement('input'); input.type = 'hidden'; input.name = name.trim(); input.value = value ?? ''; form.append(input); } });
        if (boardType === 'deposit') { const systemId = [...selected.system][0]; const input = document.createElement('input'); input.type = 'hidden'; if (String(systemId).startsWith('cashbook-')) { input.name = 'cashbook_bank_deposit_id'; input.value = String(systemId).replace(/^cashbook-/, ''); } else { input.name = 'contribution_id'; input.value = systemId; } form.append(input); } else { selected.system.forEach((id) => { const input = document.createElement('input'); input.type = 'hidden'; input.name = 'disbursement_ids[]'; input.value = id; form.append(input); }); }
        document.body.append(form);
        const response = await fetch(form.action, { method: 'POST', body: new FormData(form), headers: {'X-Requested-With': 'XMLHttpRequest', 'Accept': 'application/json'} });
        if (!response.ok) { board.querySelector('[data-board-selection-help]').textContent = 'The match could not be confirmed. Review the selected records and try again.'; return; }
        bank.status = 'matched';
        boardSystems[boardType].filter((item) => selected.system.has(String(item.id))).forEach((item) => { item.status = 'matched'; });
        selected.system.clear(); selected.bank.clear();
        board.querySelector('[data-board-selection]').textContent = 'Match confirmed. Select the next LANDBANK transaction and system record(s).';
        board.querySelector('[data-board-selection-help]').textContent = 'The matched records remain available under All and Matched.';
        renderBoard();
    });
    const systemHeaderRow = board.querySelector('[data-board-system-body]')?.closest('table')?.querySelector('thead tr');
    if (systemHeaderRow) { const discrepancyHeader = document.createElement('th'); discrepancyHeader.className = 'px-4 py-3'; discrepancyHeader.textContent = 'Discrepancy Status'; systemHeaderRow.append(discrepancyHeader); }
    const decorateSystemDiscrepancyRows = () => {
        const visibleSystems = boardSystems[boardType].filter((item) => systemInPeriod(item) && matchesFilter(item));
        [...systemBody.children].forEach((row, index) => {
            if (row.dataset.discrepancyDecorated) return;
            row.dataset.discrepancyDecorated = 'true';
            const item = visibleSystems[index];
            const cell = document.createElement('td'); cell.className = 'px-4 py-3';
            if (item?.discrepancy) { const button = document.createElement('button'); button.type = 'button'; button.textContent = item.discrepancy.status; button.className = 'rounded-full bg-amber-100 px-2 py-1 text-xs font-semibold text-amber-800'; button.addEventListener('click', (event) => { event.stopPropagation(); window.openDiscrepancyDetails?.(item.discrepancy.data); }); cell.append(button); }
            else cell.textContent = '—';
            row.append(cell);
        });
    };
    new MutationObserver(decorateSystemDiscrepancyRows).observe(systemBody, {childList: true});
    renderBoard();
    decorateSystemDiscrepancyRows();
}
</script>
<script>
const manualStatementModal = document.getElementById('manual-statement-modal');
const manualStatementForm = manualStatementModal?.querySelector('[data-manual-statement-form]');
const manualStatementSubmit = manualStatementForm?.querySelector('[data-manual-statement-submit]');
@if($errors->hasAny(['statement_id', 'transaction_date', 'transaction_type', 'description', 'reference_number', 'amount', 'supporting_document']))
manualStatementModal?.showModal();
@endif
manualStatementForm?.addEventListener('submit', () => {
    if (manualStatementSubmit) {
        manualStatementSubmit.disabled = true;
        manualStatementSubmit.textContent = 'Saving…';
    }
});
const bankImportForm = document.querySelector('#bank-import-modal form');
@if($errors->has('statement'))
document.getElementById('bank-import-modal')?.showModal();
@endif
const bankFileInput = bankImportForm?.querySelector('[data-bank-file]');
const bankFileError = bankImportForm?.querySelector('[data-bank-error]');
const bankSubmitButton = bankImportForm?.querySelector('[data-bank-submit]');
const bankReplaceFlag = bankImportForm?.querySelector('[data-bank-replace-flag]');
document.querySelectorAll('[data-bank-import-mode]').forEach((button) => {
    button.addEventListener('click', () => {
        const replacing = button.dataset.bankImportMode === 'replace';
        if (bankReplaceFlag) bankReplaceFlag.value = replacing ? '1' : '0';
        if (bankSubmitButton) bankSubmitButton.textContent = replacing ? 'Replace and re-import' : 'Validate and import';
    });
});
bankFileInput?.addEventListener('change', () => {
    const file = bankFileInput.files?.[0];
    const extension = file?.name.split('.').pop()?.toLowerCase();
    const supported = ['csv', 'txt', 'xlsx', 'pdf'];
    if (!file) return;
    if (!supported.includes(extension) || file.size > 10 * 1024 * 1024) {
        bankFileError.textContent = !supported.includes(extension)
            ? 'Use a CSV, TXT, XLSX, or PDF LANDBANK statement.'
            : 'The selected statement exceeds the 10 MB maximum file size.';
        bankFileError.hidden = false;
        bankSubmitButton.disabled = true;
        bankFileInput.value = '';
        return;
    }
    bankFileError.hidden = true;
});
</script>
<script>
const annex11Dropdowns = [...document.querySelectorAll('[data-annex11-dropdown]')];
const closeAnnex11Dropdowns = () => annex11Dropdowns.forEach((dropdown) => { dropdown.open = false; });
document.addEventListener('click', (event) => {
    if (!event.target?.closest?.('[data-annex11-dropdown]')) closeAnnex11Dropdowns();
});
document.addEventListener('keydown', (event) => {
    if (event.key === 'Escape') closeAnnex11Dropdowns();
});
annex11Dropdowns.forEach((dropdown) => {
    dropdown.querySelectorAll('a, [data-annex11-print]').forEach((item) => item.addEventListener('click', () => closeAnnex11Dropdowns()));
});
document.querySelectorAll('[data-details-tab]').forEach((tab) => tab.addEventListener('click', closeAnnex11Dropdowns));
document.querySelector('[data-annex11-print]')?.addEventListener('click', () => window.print());
</script>
<style>
.period-modal-icon,.period-section-icon{display:inline-flex;align-items:center;justify-content:center;flex:none;color:#2563eb}.period-modal-icon{width:2.25rem;height:2.25rem;border-radius:.75rem;background:#eff6ff;font-size:1.45rem;font-weight:700}.period-section-icon{width:1.75rem;height:1.75rem;border-radius:.5rem;background:#dbeafe;font-size:1rem;font-weight:700}.period-modal-section{position:relative;overflow:visible;border:1px solid #dbeafe;border-radius:.8rem;background:#fff}.period-modal-section.period-dropdown-open{z-index:30}.period-section-heading{display:flex;align-items:center;gap:.65rem;padding:.6rem 1rem;background:linear-gradient(90deg,#eff6ff,#eaf2ff);color:#172554}.period-section-heading h3,.period-next h3{font-size:.95rem;font-weight:700}.period-alert{display:flex;align-items:flex-start;gap:.65rem;border-radius:.7rem;padding:.75rem 1rem;font-size:.875rem;line-height:1.35}.period-alert-info{border:1px solid #93c5fd;background:#eff6ff;color:#1e3a8a}.period-alert-warning{border:1px solid #fcd34d;background:#fffbeb;color:#78350f}.period-alert-icon{font-size:1.15rem;line-height:1;color:#2563eb}.period-alert-warning .period-alert-icon{color:#d97706}.period-money-input{display:flex;align-items:center;overflow:hidden;border:1px solid #cbd5e1;border-radius:.5rem;background:#fff}.period-money-input b{padding-left:.75rem;color:#475569}.period-money-input input{padding-left:.45rem}.period-next{display:flex;align-items:flex-start;gap:.75rem;border-radius:.8rem;background:#eff6ff;padding:1rem;color:#1e3a8a}.period-next ul{margin-top:.2rem;list-style:disc;padding-left:1.1rem;font-size:.8rem;line-height:1.55}@media (max-width:640px){.period-section-heading{padding:.6rem .8rem}.period-modal-section>div:not(.period-section-heading){padding:.8rem}.period-next{padding:.8rem}}
</style>
<style>
.period-select-wrapper{position:relative}.period-select-native{position:absolute!important;width:1px!important;height:1px!important;overflow:hidden!important;opacity:0!important;pointer-events:none!important}.period-select-trigger{display:flex;align-items:center;justify-content:space-between;width:100%;height:2.75rem;border:1px solid #cbd5e1;border-radius:.5rem;background:#fff;padding:0 .75rem;text-align:left;font-size:.875rem;color:#0f172a}.period-select-trigger::after{content:'⌄';font-size:1rem;color:#64748b}.period-select-trigger:focus{outline:2px solid #93c5fd;outline-offset:1px}.period-select-menu{position:absolute;top:calc(100% + .25rem);left:0;right:0;z-index:60;max-height:12rem;overflow-y:auto;border:1px solid #cbd5e1;border-radius:.5rem;background:#fff;padding:.25rem;box-shadow:0 12px 24px rgb(15 23 42/.16)}.period-select-option{display:block;width:100%;border-radius:.35rem;padding:.55rem .65rem;text-align:left;font-size:.875rem;color:#1e293b}.period-select-option:hover,.period-select-option[aria-selected="true"]{background:#eff6ff;color:#1d4ed8}.period-modal-section:nth-of-type(3) .period-money-input{min-height:2.75rem}.period-modal-section:nth-of-type(2) label{font-size:0}.period-modal-section:nth-of-type(2) label select,.period-modal-section:nth-of-type(2) label .period-select-wrapper,.period-modal-section:nth-of-type(2) label span{font-size:.875rem}.period-modal-section:nth-of-type(2) label span.block{font-size:.75rem}@media (max-width:640px){.bank-modal{width:calc(100vw - 3rem);max-width:calc(100vw - 3rem);margin:0.75rem 0}.period-select-menu{max-height:10rem}}
</style>
<style>
.reconciliation-confirm-match:disabled,
.reconciliation-confirm-match[disabled] {
    cursor: not-allowed;
    background: #94a3b8;
    color: #e2e8f0;
    opacity: 1;
}
.reconciliation-confirm-match:not(:disabled) {
    cursor: pointer;
    background: #1d4ed8;
    color: #fff;
}
.reconciliation-confirm-match:not(:disabled):hover {
    background: #1e40af;
}
</style>
@endsection
