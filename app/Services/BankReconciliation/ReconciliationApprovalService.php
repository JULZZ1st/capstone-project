<?php

namespace App\Services\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\ReconciliationDiscrepancy;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Services\Reports\Annex11ExportPolicy;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\Storage;

class ReconciliationApprovalService
{
    public function submit(BankReconciliation $period, User $actor): BankReconciliation
    {
        return DB::transaction(function () use ($period, $actor) {
            $period = BankReconciliation::query()->lockForUpdate()->findOrFail($period->id);
            if (! $period->isDraft() || (int) $period->prepared_by !== (int) $actor->id) {
                throw ValidationException::withMessages(['period' => 'Only the staff member who prepared this draft can submit it.']);
            }
            $this->validateForApproval($period, forSubmission: true);
            $period->forceFill(['status' => 'ready_for_review', 'submitted_at' => now()])->save();
            $this->audit($actor, 'bank_reconciliation_submitted', $period, "{$actor->name} submitted reconciliation period #{$period->id} for review.");
            return $period;
        });
    }

    public function approve(BankReconciliation $period, User $actor): BankReconciliation
    {
        return DB::transaction(function () use ($period, $actor) {
            $period = BankReconciliation::query()->lockForUpdate()->findOrFail($period->id);
            if (! $period->isReadyForReview() || (int) $period->prepared_by === (int) $actor->id) {
                throw ValidationException::withMessages(['period' => 'Only an independent administrator can approve this period.']);
            }
            $this->validateForApproval($period);
            $period->forceFill(['status' => 'approved_locked', 'approved_by' => $actor->id, 'approved_at' => now(), 'locked_by' => $actor->id, 'locked_at' => now(), 'annex11_configuration_snapshot' => app(Annex11ExportPolicy::class)->snapshotAtFinalization($period)])->save();
            $this->audit($actor, 'bank_reconciliation_approved', $period, "{$actor->name} approved and locked reconciliation period #{$period->id}.");
            return $period;
        });
    }

    public function reject(BankReconciliation $period, User $actor, string $reason): BankReconciliation
    {
        return DB::transaction(function () use ($period, $actor, $reason) {
            $period = BankReconciliation::query()->lockForUpdate()->findOrFail($period->id);
            if (! $period->isReadyForReview() || (int) $period->prepared_by === (int) $actor->id) {
                throw ValidationException::withMessages(['period' => 'Only an independent administrator can reject this period.']);
            }
            $period->forceFill(['status' => 'draft', 'rejection_reason' => $reason, 'correction_requested_by' => $actor->id, 'correction_requested_at' => now(), 'correction_count' => $period->correction_count + 1])->save();
            $this->audit($actor, 'bank_reconciliation_rejected', $period, "{$actor->name} returned reconciliation period #{$period->id} for correction: {$reason}");
            return $period;
        });
    }

    public function reopen(BankReconciliation $period, User $actor, string $reason): BankReconciliation
    {
        return DB::transaction(function () use ($period, $actor, $reason) {
            $period = BankReconciliation::query()->lockForUpdate()->findOrFail($period->id);
            if (! $period->isApproved()) throw ValidationException::withMessages(['period' => 'Only approved periods can be reopened.']);
            $hasSubsequentPeriod = BankReconciliation::query()
                ->where('id', '!=', $period->id)
                ->where(function ($query) use ($period) {
                    $query->where('bank_account', $period->bank_account);
                    if ($period->bank_account === config('bank_reconciliation.bank_accounts.0')) {
                        $query->orWhereNull('bank_account');
                    }
                })
                ->whereDate('period_start', '>', $period->period_end)
                ->exists();
            if ($hasSubsequentPeriod) {
                throw ValidationException::withMessages(['period' => 'This period cannot be reopened while a subsequent period exists for the same bank account. Safeguard the later period and its opening-balance carry-forward first.']);
            }
            $period->forceFill(['status' => 'draft', 'locked_by' => null, 'locked_at' => null, 'approved_by' => null, 'approved_at' => null, 'rejection_reason' => $reason, 'correction_requested_by' => $actor->id, 'correction_requested_at' => now(), 'correction_count' => $period->correction_count + 1])->save();
            $this->audit($actor, 'bank_reconciliation_reopened', $period, "{$actor->name} reopened locked reconciliation period #{$period->id}: {$reason}");
            return $period;
        });
    }

    private function validateForApproval(BankReconciliation $period, bool $forSubmission = false): void
    {
        app(ReconciliationPeriodService::class)->recalculate($period->fresh());
        $period->refresh();
        $errors = [];
        if (filled($period->statement_source) && (blank($period->statement_document_path) || ! Storage::disk('local')->exists($period->statement_document_path))) {
            $errors['statement'] = 'The original bank statement supporting document is required before this period can be approved.';
        }
        if ($period->bank_ending_balance === null) $errors['bank_ending_balance'] = 'A raw bank ending balance is required.';
        if (abs((float) $period->reconciliation_difference) >= 0.005) {
            $errors['reconciliation_difference'] = sprintf(
                'Balance check failed: adjusted bank balance is PHP %s, adjusted ledger balance is PHP %s, difference is PHP %s.',
                number_format((float) $period->adjusted_bank_balance, 2),
                number_format((float) $period->adjusted_book_balance, 2),
                number_format((float) $period->reconciliation_difference, 2)
            );
        }
        $discrepancies = $period->discrepancies()->get();
        $blockingDiscrepancies = $discrepancies->filter(fn (ReconciliationDiscrepancy $discrepancy) => $forSubmission ? $discrepancy->blocksSubmission() : $discrepancy->needsFurtherAction());
        if ($blockingDiscrepancies->isNotEmpty()) {
            $errors['discrepancies'] = $blockingDiscrepancies->map(function (ReconciliationDiscrepancy $discrepancy) use ($forSubmission): string {
                $reason = match ($discrepancy->remainingActionReason()) {
                    'pending_review' => 'Admin review is still pending.',
                    'correction_required' => 'Admin requested correction.',
                    'ineligible_type' => 'Resolve or account for this item; its classification/type is not eligible for timing carry-forward.',
                    'missing_evidence' => 'Add a written explanation or valid transaction reference and mark it for carry-forward, or resolve/account for it.',
                    'not_flagged_carry_forward' => 'Mark the documented timing item for carry-forward, or resolve/account for it.',
                    default => 'Resolve or account for this item before approval.',
                };

                return sprintf(
                    'Discrepancy #%d (%s), PHP %s: %s',
                    $discrepancy->id,
                    $discrepancy->typeLabel(),
                    number_format((float) $discrepancy->amount, 2),
                    $reason
                );
            })->values()->all();
        }

        $unmatchedQuery = BankLedgerEntry::query()->forBankAccount($period->bank_account)->whereDate('transaction_date', '>=', $period->period_start->toDateString())->whereDate('transaction_date', '<=', $period->period_end->toDateString())->whereIn('status', ['unmatched', 'unreconciled'])->with('discrepancies');
        $blockingEntries = (clone $unmatchedQuery)->get()->filter(fn (BankLedgerEntry $entry) => $forSubmission ? $entry->blocksSubmission() : $entry->blocksApproval());
        if ($blockingEntries->isNotEmpty()) {
            $errors['matching'] = $blockingEntries->map(function (BankLedgerEntry $entry): string {
                $report = $entry->discrepancies->sortByDesc('id')->first();
                $detail = $report ? sprintf(
                    'linked discrepancy #%d: %s',
                    $report->id,
                    match ($report->remainingActionReason()) {
                        'ineligible_type' => 'match this transaction or resolve/account for the ineligible discrepancy type',
                        'missing_evidence' => 'add a written basis or valid transaction reference and carry it forward, or resolve/account for it',
                        'pending_review' => 'Admin review is still pending',
                        'correction_required' => 'Admin requested correction',
                        default => 'resolve or document the discrepancy',
                    }
                ) : 'no linked resolved/documented discrepancy';

                return sprintf(
                    'Bank transaction #%d (%s), PHP %s on %s: %s.',
                    $entry->id,
                    ucfirst((string) $entry->transaction_type),
                    number_format((float) $entry->amount, 2),
                    optional($entry->transaction_date)->format('M d, Y'),
                    $detail
                );
            })->values()->all();
        }
        if ($errors !== []) throw ValidationException::withMessages($errors);
    }

    private function audit(User $actor, string $action, BankReconciliation $period, string $summary): void
    {
        SecurityActivityEvent::query()->create(['actor_id' => $actor->id, 'action' => $action, 'summary' => $summary, 'metadata' => ['bank_reconciliation_id' => $period->id, 'status' => $period->status], 'occurred_at' => now()]);
    }
}
