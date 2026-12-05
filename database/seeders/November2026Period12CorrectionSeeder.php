<?php

namespace Database\Seeders;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\Contribution;
use App\Models\ReconciliationDiscrepancy;
use App\Models\User;
use App\Models\Workspace;
use App\Services\BankReconciliation\ReconcileLedgerEntry;
use App\Services\BankReconciliation\ReconciliationDiscrepancyService;
use App\Services\BankReconciliation\ReconciliationApprovalService;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Seeder;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Applies only the authorized correction workflow to the clearly marked November
 * demo period #12. It matches exact existing donations #15 and #12, never touches
 * unidentified deposit #56, and resubmits the period for independent Admin review.
 */
class November2026Period12CorrectionSeeder extends Seeder
{
    private const ACCOUNT = 'LANDBANK Barangay Operating Account';

    public function run(): void
    {
        $period = BankReconciliation::query()->findOrFail(12);
        if ($period->bank_account !== self::ACCOUNT || $period->period_start?->toDateString() !== '2026-11-01' || $period->period_end?->toDateString() !== '2026-11-30') {
            throw new RuntimeException('Refusing to operate on a non-November LANDBANK demo period.');
        }
        $staff = User::query()->findOrFail($period->prepared_by);
        $admin = User::query()->whereHas('role', fn ($query) => $query->where('name', 'admin'))->where('id', '!=', $staff->id)->firstOrFail();
        app(WorkspaceContext::class)->set(Workspace::query()->findOrFail($period->workspace_id));

        try {
            $approvals = app(ReconciliationApprovalService::class);
            if ($period->isApproved()) {
                $this->command?->info('Period #12 is already Approved & Locked; no correction changes were needed.');
                return;
            }
            $correctionReason = 'Authorized correction: matched verified donations and documented outstanding bank items before Admin review.';
            if ($period->isReadyForReview() && $period->rejection_reason !== $correctionReason) {
                $approvals->reject($period, $admin, $correctionReason);
                $period = $period->fresh();
            }
            if (! $period->isDraft() && ! $period->isReadyForReview()) {
                throw new RuntimeException('Period #12 must be Draft after the authorized correction step.');
            }

            $completedMatches = [];
            $blockedMatches = [];
            foreach ([[57, 15], [58, 12]] as [$entryId, $contributionId]) {
                $entry = BankLedgerEntry::query()->findOrFail($entryId);
                $contribution = Contribution::query()->findOrFail($contributionId);
                if ($entry->status === 'unmatched') {
                    $existingMatch = $contribution->ledgerEntry;
                    if ($existingMatch !== null && (int) $existingMatch->id !== (int) $entry->id) {
                        $this->command?->warn("Bank #{$entryId} was not matched: donation #{$contributionId} is already reconciled to bank #{$existingMatch->id}. No duplicate match was created.");
                        $blockedMatches[] = "#{$entryId}->#{$contributionId}";
                        continue;
                    }
                    app(ReconcileLedgerEntry::class)->handle($entry, $contribution, $staff);
                    $completedMatches[] = "#{$entryId}->#{$contributionId}";
                } elseif ($entry->status !== 'reconciled' || (int) $entry->matched_contribution_id !== $contribution->id) {
                    throw new RuntimeException("Refusing to overwrite bank transaction #{$entryId} or donation #{$contributionId}.");
                } else {
                    $completedMatches[] = "#{$entryId}->#{$contributionId}";
                }
            }

            foreach ([
                2 => 'DEMO-NOV26-LB-006',
                3 => 'DEMO-NOV26-LB-007',
                4 => 'DEMO-NOV26-LB-008',
            ] as $discrepancyId => $statementId) {
                $discrepancy = ReconciliationDiscrepancy::query()->findOrFail($discrepancyId);
                if ((int) $discrepancy->bank_reconciliation_id !== (int) $period->id) {
                    throw new RuntimeException("Refusing to operate on discrepancy #{$discrepancyId} outside period #12.");
                }
                if ($discrepancy->resolution_status === 'unresolved') {
                    app(ReconciliationDiscrepancyService::class)->resolve(
                        $period->fresh(),
                        $discrepancy,
                        "Reviewed CSV statement row {$statementId} against the November verified donation ledger; no eligible donation record exists for this demo deposit. The deposit remains unmatched and no financial match or adjustment was recorded.",
                        null,
                        $staff,
                    );
                }
            }

            if ($period->isDraft()) $approvals->submit($period->fresh(), $staff);
            $period = $period->fresh();
            $this->command?->info($period->isReadyForReview() ? 'Period #12 resubmitted for Admin Review.' : "Period #12 status: {$period->status}.");
            $this->command?->line('Legitimate matches completed: '.($completedMatches ? implode(', ', $completedMatches) : 'none').'.');
            if ($blockedMatches) $this->command?->line('Matches not completed because existing reconciliations must be preserved: '.implode(', ', $blockedMatches).'.');
            $this->command?->line('Bank #56 remains unmatched and discrepancy #2 remains unresolved for documented Staff action.');

            try {
                $approvals->approve($period->fresh(), $admin);
                $this->command?->info('Period #12 Approved & Locked.');
            } catch (ValidationException $exception) {
                $this->command?->warn('Approve & Lock correctly remains blocked for unresolved requirements:');
                foreach ($exception->errors() as $messages) {
                    foreach ($messages as $message) $this->command?->line(' - '.$message);
                }
            }
        } finally {
            app(WorkspaceContext::class)->clear();
        }
    }
}
