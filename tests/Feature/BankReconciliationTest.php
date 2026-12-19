<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\CashDisbursement;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\ReconciliationDiscrepancy;
use App\Models\Role;
use App\Models\User;
use App\Services\BankReconciliation\LedgerMatchFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class BankReconciliationTest extends TestCase
{
    use RefreshDatabase;

    public function test_guest_is_redirected_from_bank_reconciliation_index(): void
    {
        $this->get(route('bank-reconciliation.index'))->assertRedirect(route('login'));
    }

    public function test_authorized_user_can_view_the_workspace(): void
    {
        $entry = $this->ledgerEntry(['description' => 'BDO OVER THE COUNTER ICTSI FND']);
        $contribution = $this->electronicContribution(['reference_number' => $entry->reference_number]);
        $period = $this->reconciliationPeriod();

        $response = $this->actingAs(User::factory()->create())->get(route('bank-reconciliation.index'));

        $response->assertOk();
        $response->assertSee('Bank Reconciliation');
        $response->assertDontSee('aria-label="Reconciliation summary"', false);
        $response->assertSee($period->period_start->format('M Y'));
        $response->assertSee(route('bank-reconciliation.periods.show', $period), false);
        $response->assertSee($entry->description);

        $details = $this->actingAs(User::factory()->create())->get(route('bank-reconciliation.periods.show', $period));
        $details->assertOk();
        $details->assertSee('Reconciliation Details');
        $details->assertSee($entry->description);
        $details->assertSee($contribution->donor->full_name);
        $details->assertSee('Discrepancy Status');
        $details->assertSee('No Report');
        $details->assertSee('data-details-tab="transactions"', false);
        $details->assertSee('data-details-tab="discrepancies"', false);
        $details->assertSee('data-details-tab="statement"', false);
        $details->assertSee('data-details-tab="history"', false);
        $details->assertSee('data-transaction-action', false);
        $details->assertSee('data-transaction-view="needs"', false);
        $details->assertSee('data-transaction-view="all"', false);
        $details->assertSee('data-transaction-view-panel="needs"', false);
        $details->assertSee('data-transaction-view-panel="all"', false);
        $details->assertSee(route('bank-reconciliation.periods.manage', $period), false);
        $details->assertSee('expectedDate.setUTCDate(1)', false);
        $details->assertDontSee('data-period-selector', false);
        $details->assertDontSee('h-[calc(100dvh-12rem)]', false);
    }

    public function test_new_period_modal_exposes_locked_balances_for_automatic_carry_forward(): void
    {
        $staff = $this->userWithRole('staff');
        BankReconciliation::query()->create([
            'date' => '2026-10-31', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'opening_balance' => 198800, 'bank_ending_balance' => 201200,
            'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'approved_locked',
        ]);

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.periods.create'));

        $response->assertOk();
        $response->assertSee('data-new-period-form', false);
        $response->assertSee('data-opening-balance', false);
        $response->assertSee('data-opening-explanation-wrap', false);
        $response->assertSee('Automatically carried forward from the locked period ending', false);
        $response->assertSee('201200', false);
        $response->assertSee('expectedNext.setUTCDate(1)', false);
    }

    public function test_reconciliation_details_all_transactions_are_scoped_to_period_and_bank_account(): void
    {
        $staff = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'opening_balance' => 1000,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'prepared_by' => $staff->id,
        ]);

        $this->ledgerEntry([
            'description' => 'November scoped transaction',
            'reference_number' => 'NOV-SCOPE-001',
            'transaction_date' => '2026-11-12',
            'bank_account' => 'LANDBANK Barangay Operating Account',
        ]);
        $this->ledgerEntry([
            'description' => 'October prior-period transaction',
            'reference_number' => 'OCT-SCOPE-001',
            'transaction_date' => '2026-10-25',
            'bank_account' => 'LANDBANK Barangay Operating Account',
        ]);
        $this->ledgerEntry([
            'description' => 'November other-account transaction',
            'reference_number' => 'OTHER-SCOPE-001',
            'transaction_date' => '2026-11-13',
            'bank_account' => 'LANDBANK Special Account',
        ]);

        $response = $this->actingAs($staff)
            ->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk();

        preg_match('/const boardBanks = (\[.*?\]);/s', $response->getContent(), $matches);
        $this->assertNotEmpty($matches[1] ?? null, 'The bank transaction board data was not rendered.');
        $boardRows = json_decode($matches[1], true, 512, JSON_THROW_ON_ERROR);
        $descriptions = collect($boardRows)->pluck('description');
        $this->assertTrue($descriptions->contains('November scoped transaction'));
        $this->assertFalse($descriptions->contains('October prior-period transaction'));
        $this->assertFalse($descriptions->contains('November other-account transaction'));
    }

    public function test_transaction_details_actions_are_hidden_for_admins_and_pending_or_resolved_discrepancies(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = $this->reconciliationPeriod($staff);
        $reportedEntry = $this->ledgerEntry([
            'description' => 'Reported transaction for modal',
            'reference_number' => 'MODAL-DISC-001',
            'transaction_date' => $period->period_start,
        ]);
        $openEntry = $this->ledgerEntry([
            'description' => 'Open transaction for modal',
            'reference_number' => 'MODAL-OPEN-001',
            'transaction_date' => $period->period_start,
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'bank_ledger_entry_id' => $reportedEntry->id,
            'type' => 'unidentified_transaction',
            'classification' => 'timing_difference',
            'amount' => $reportedEntry->amount,
            'explanation' => 'Pending Admin review for modal test.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);

        $modalFor = static function (string $content, int $entryId): string {
            $start = strpos($content, '<dialog id="bank-entry-'.$entryId.'"');
            $end = $start === false ? false : strpos($content, '</dialog>', $start);

            return $start === false || $end === false ? '' : substr($content, $start, $end - $start + strlen('</dialog>'));
        };

        $adminResponse = $this->actingAs($admin)->get(route('bank-reconciliation.periods.show', $period));
        $adminModal = $modalFor($adminResponse->getContent(), $reportedEntry->id);
        $this->assertStringNotContainsString('Go to Matching', $adminModal);
        $this->assertStringNotContainsString('Report Discrepancy', $adminModal);
        $this->assertStringContainsString('Pending Review', $adminModal);
        $this->assertStringContainsString('View Discrepancy', $adminModal);
        $this->assertStringContainsString('Close', $adminModal);

        $staffResponse = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period));
        $staffModal = $modalFor($staffResponse->getContent(), $reportedEntry->id);
        $this->assertStringNotContainsString('Go to Matching', $staffModal);
        $this->assertStringNotContainsString('Report Discrepancy', $staffModal);
        $this->assertStringContainsString('View Discrepancy', $staffModal);

        $discrepancy->update(['resolution_status' => 'resolved']);
        $resolvedResponse = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period));
        $resolvedModal = $modalFor($resolvedResponse->getContent(), $reportedEntry->id);
        $this->assertStringNotContainsString('Go to Matching', $resolvedModal);
        $this->assertStringNotContainsString('Report Discrepancy', $resolvedModal);
        $this->assertStringContainsString('Resolved', $resolvedModal);

        $openModal = $modalFor($staffResponse->getContent(), $openEntry->id);
        $this->assertStringContainsString('Go to Matching', $openModal);
        $this->assertStringContainsString('Report Discrepancy', $openModal);
    }

    public function test_needs_matching_hides_records_already_reported_as_discrepancies(): void
    {
        $staff = $this->userWithRole('staff');
        $period = $this->reconciliationPeriod($staff);
        $reportedBank = $this->ledgerEntry([
            'description' => 'Reported bank transaction',
            'reference_number' => 'REPORTED-BANK-001',
            'amount' => 1000,
        ]);
        $openBank = $this->ledgerEntry([
            'description' => 'Open bank transaction',
            'reference_number' => 'OPEN-BANK-001',
            'amount' => 1100,
        ]);
        $reportedContribution = $this->electronicContribution([
            'reference_number' => 'REPORTED-SYSTEM-001',
            'amount' => 1000,
        ]);
        $openContribution = $this->electronicContribution([
            'reference_number' => 'OPEN-SYSTEM-001',
            'amount' => 1100,
        ]);

        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'bank_ledger_entry_id' => $reportedBank->id,
            'type' => 'unidentified_transaction',
            'classification' => 'timing_difference',
            'amount' => 1000,
            'explanation' => 'Reported bank discrepancy for filter coverage.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'system_record_type' => 'contribution',
            'system_record_id' => $reportedContribution->id,
            'type' => 'deposit_in_transit',
            'classification' => 'timing_difference',
            'amount' => 1000,
            'explanation' => 'Reported system discrepancy for filter coverage.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))->assertOk();
        preg_match('/const boardBanks = (\[.*?\]);/s', $response->getContent(), $bankMatches);
        preg_match('/deposit: (\[.*?\]),\s*withdrawal:/s', $response->getContent(), $systemMatches);
        $banks = collect(json_decode($bankMatches[1] ?? '[]', true, 512, JSON_THROW_ON_ERROR));
        $systems = collect(json_decode($systemMatches[1] ?? '[]', true, 512, JSON_THROW_ON_ERROR));

        $this->assertFalse($banks->firstWhere('reference', 'REPORTED-BANK-001')['needsMatching'] ?? true);
        $this->assertTrue($banks->firstWhere('reference', 'OPEN-BANK-001')['needsMatching'] ?? false);
        $this->assertNotNull($banks->firstWhere('reference', 'REPORTED-BANK-001')['discrepancyStatus'] ?? null);
        $this->assertFalse($systems->firstWhere('reference', 'REPORTED-SYSTEM-001')['needsMatching'] ?? true);
        $this->assertTrue($systems->firstWhere('reference', 'OPEN-SYSTEM-001')['needsMatching'] ?? false);
        $this->assertNotNull($systems->firstWhere('reference', 'REPORTED-SYSTEM-001')['discrepancy']['id'] ?? null);

        $response->assertSee('Needs Matching (2)', false)
            ->assertSee('Reported bank discrepancy for filter coverage.', false)
            ->assertSee('Reported system discrepancy for filter coverage.', false)
            ->assertSee('Discrepancy Reported', false)
            ->assertSee('const hasDiscrepancy = (item) => Boolean(item.discrepancy || item.discrepancyStatus);', false)
            ->assertSee("!isMatched(item) && item.needsMatching !== false && !hasDiscrepancy(item)", false);
    }

    public function test_admin_accepted_discrepancies_are_complete_for_staff_submission_tracker(): void
    {
        $staff = $this->userWithRole('staff');
        $period = BankReconciliation::query()->create([
            'date' => '2026-11-30', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000, 'bank_ending_balance' => 1100,
            'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'draft', 'prepared_by' => $staff->id,
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'outstanding_check', 'classification' => 'timing_difference', 'amount' => 100,
            'explanation' => 'Issued check remains outstanding.', 'resolution_status' => 'unresolved',
            'admin_review_status' => 'accepted', 'admin_reviewed_by' => $this->userWithRole('admin')->id,
            'admin_reviewed_at' => now(), 'carry_forward' => true, 'adjustment_amount' => 0,
        ]);
        app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->recalculate($period);

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period));

        $response->assertOk();
        $response->assertSee('3. Resolve discrepancies', false);
        $response->assertSee('bg-emerald-50 font-semibold text-emerald-800">3. Resolve discrepancies', false);
        $response->assertDontSee('Submission is blocked by:', false);
    }

    public function test_incoming_matching_uses_documented_received_date_not_encoding_or_verification_time(): void
    {
        $staff = $this->userWithRole('staff');
        $entry = $this->ledgerEntry([
            'transaction_type' => 'deposit',
            'transaction_date' => '2026-09-10',
            'amount' => 1000,
            'reference_number' => 'DATE-TEST-001',
        ]);
        $contribution = $this->electronicContribution([
            'received_at' => '2026-09-10',
            'reference_number' => 'DATE-TEST-001',
            'amount' => 1000,
            'created_at' => '2026-09-20 09:00:00',
            'updated_at' => '2026-09-21 09:00:00',
            'verified_at' => '2026-09-22 09:00:00',
        ]);

        $suggestion = app(LedgerMatchFinder::class)
            ->suggest($entry, collect([$contribution]))
            ->first();

        $this->assertNotNull($suggestion);
        $this->assertContains('Transaction date is close to the donation date', $suggestion['reasons']);

        $this->actingAs($staff)->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ])->assertRedirect();

        $this->assertSame('reconciled', $entry->fresh()->status);
        $this->assertSame($contribution->id, $entry->fresh()->matched_contribution_id);
    }

    public function test_admin_sees_review_label_for_a_pending_review_period_after_staff_submits(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000, 'bank_ending_balance' => 1000,
            'prepared_by' => $staff->id,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.periods.submit', $period))->assertRedirect();
        $this->assertDatabaseHas('bank_reconciliations', ['id' => $period->id, 'status' => 'ready_for_review']);

        $response = $this->actingAs($admin)->get(route('bank-reconciliation.index'));
        $response->assertOk();
        $response->assertSee('Pending Review');
        $this->assertStringContainsString(
            'href="'.route('bank-reconciliation.periods.show', $period).'" class="font-semibold text-blue-700">Review →',
            $response->getContent()
        );
    }

    public function test_admin_sees_open_label_for_a_draft_period(): void
    {
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000,
        ]);

        $response = $this->actingAs($admin)->get(route('bank-reconciliation.index'));
        $response->assertOk();
        $response->assertSee('Draft');
        $this->assertStringContainsString(
            'href="'.route('bank-reconciliation.periods.show', $period).'" class="font-semibold text-blue-700">Open →',
            $response->getContent()
        );
    }

    public function test_admin_sees_view_label_for_an_approved_period(): void
    {
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000,
        ]);
        $period->forceFill(['status' => 'approved_locked'])->save();

        $response = $this->actingAs($admin)->get(route('bank-reconciliation.index'));
        $response->assertOk();
        $response->assertSee('Approved &amp; Locked', false);
        $this->assertStringContainsString(
            'href="'.route('bank-reconciliation.periods.show', $period).'" class="font-semibold text-blue-700">Open →',
            $response->getContent()
        );
    }

    public function test_staff_still_sees_open_label_regardless_of_period_status(): void
    {
        $staff = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000, 'bank_ending_balance' => 1000,
            'prepared_by' => $staff->id,
        ]);
        $this->actingAs($staff)->post(route('bank-reconciliation.periods.submit', $period))->assertRedirect();

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.index'));
        $response->assertOk();
        $response->assertSee('Pending Review');
        $this->assertStringContainsString(
            'href="'.route('bank-reconciliation.periods.show', $period).'" class="font-semibold text-blue-700">Open →',
            $response->getContent()
        );
    }

    public function test_admin_can_approve_a_valid_pending_period_from_manage_page(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'opening_balance' => 1000,
            'bank_ending_balance' => 1000,
            'prepared_by' => $staff->id,
        ]);
        $period->forceFill(['status' => 'ready_for_review', 'submitted_at' => now()])->save();
        $manageUrl = route('bank-reconciliation.periods.manage', $period);

        $this->actingAs($admin)->get($manageUrl)
            ->assertOk()
            ->assertSee('Approve &amp; Lock Period', false)
            ->assertSee('Reject for Correction')
            ->assertDontSee('This period is read-only because its current status does not allow changes for your role.');

        $this->actingAs($admin)->from($manageUrl)
            ->post(route('bank-reconciliation.periods.approve', $period))
            ->assertRedirect($manageUrl)
            ->assertSessionHas('success');

        $this->assertDatabaseHas('bank_reconciliations', [
            'id' => $period->id,
            'status' => 'approved_locked',
            'approved_by' => $admin->id,
            'locked_by' => $admin->id,
        ]);
    }

    public function test_manage_page_shows_the_exact_approval_prerequisite_error(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'opening_balance' => 1000,
            'bank_ending_balance' => 1000,
            'prepared_by' => $staff->id,
        ]);
        $period->forceFill([
            'status' => 'ready_for_review',
            'submitted_at' => now(),
            'statement_source' => 'scanned',
        ])->save();
        $manageUrl = route('bank-reconciliation.periods.manage', $period);

        $this->actingAs($admin)->from($manageUrl)
            ->post(route('bank-reconciliation.periods.approve', $period))
            ->assertRedirect($manageUrl)
            ->assertSessionHasErrors('statement');

        $this->actingAs($admin)->get($manageUrl)
            ->assertOk()
            ->assertSee('The reconciliation period could not be updated.')
            ->assertSee('The original bank statement supporting document is required before this period can be approved.')
            ->assertSee('role="alert"', false);
        $this->assertDatabaseHas('bank_reconciliations', [
            'id' => $period->id,
            'status' => 'ready_for_review',
        ]);
    }

    public function test_accept_and_accounted_linked_bank_entry_does_not_block_period_approval(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'opening_balance' => 10000,
            'bank_ending_balance' => 10000,
            'prepared_by' => $staff->id,
        ]);
        $entry = $this->withdrawalEntry([
            'amount' => 1200,
            'transaction_date' => '2026-10-10',
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'bank_ledger_entry_id' => $entry->id,
            'type' => 'outstanding_check',
            'classification' => 'timing_difference',
            'amount' => 1200,
            'explanation' => 'The check was issued but not yet shown on the statement.',
            'evidence_reference' => 'CHECK-APPROVAL-001',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
            'carry_forward' => false,
        ]);
        $period->forceFill(['status' => 'ready_for_review', 'submitted_at' => now()])->save();

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']))
            ->assertRedirect();

        $this->actingAs($admin)->post(route('bank-reconciliation.periods.approve', $period))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertDatabaseHas('bank_reconciliations', [
            'id' => $period->id,
            'status' => 'approved_locked',
        ]);
        $this->assertFalse($entry->fresh()->blocksApproval());
    }

    public function test_staff_sees_the_exact_admin_return_reason_on_reconciliation_details(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01',
            'period_end' => '2026-11-30',
            'opening_balance' => 1000,
            'prepared_by' => $staff->id,
        ]);
        $period->forceFill(['status' => 'ready_for_review', 'submitted_at' => now()])->save();
        $reason = 'Please correct the November ending balance and attach the signed bank statement.';

        $this->actingAs($admin)->post(route('bank-reconciliation.periods.reject', $period), [
            'reason' => $reason,
        ])->assertRedirect();

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Returned for correction by Admin')
            ->assertSee($reason)
            ->assertSee('role="alert"', false);
    }

    public function test_admin_overview_separates_pending_discrepancy_reviews_from_period_approvals(): void
    {
        $admin = $this->userWithRole('admin');
        $staff = $this->userWithRole('staff');
        $period = $this->reconciliationPeriod($staff);
        $period->update(['status' => 'ready_for_review']);
        $entry = $this->ledgerEntry([
            'description' => 'LANDBANK transfer requiring Admin review',
            'reference_number' => 'LBP-PENDING-REVIEW-001',
        ]);
        $pending = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'bank_ledger_entry_id' => $entry->id,
            'reported_by' => $staff->id,
            'type' => 'unidentified_transaction',
            'classification' => 'timing_difference',
            'amount' => 4321.50,
            'explanation' => 'Staff report awaiting an independent Admin decision.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);
        ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'recording_error',
            'classification' => 'accounting_adjustment',
            'amount' => 100,
            'explanation' => 'Already reviewed report.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'accepted',
            'admin_reviewed_by' => $admin->id,
            'admin_reviewed_at' => now(),
        ]);
        $secondPending = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'recording_error',
            'classification' => 'accounting_adjustment',
            'amount' => 200,
            'explanation' => 'Second report awaiting Admin review.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);

        $response = $this->actingAs($admin)->get(route('bank-reconciliation.index'));

        $response->assertOk()
            ->assertSee('View Pending Discrepancies (2)')
            ->assertSee(route('bank-reconciliation.discrepancies.pending'), false)
            ->assertDontSee('Pending Discrepancy Reviews')
            ->assertSee('LANDBANK transfer requiring Admin review');

        $pendingPage = $this->actingAs($admin)->get(route('bank-reconciliation.discrepancies.pending'));
        $pendingPage->assertOk()
            ->assertSee('Pending Discrepancy Reviews')
            ->assertSee('LANDBANK transfer requiring Admin review')
            ->assertSee('PHP 4,321.50')
            ->assertSee(route('bank-reconciliation.discrepancies.pending.show', $pending), false)
            ->assertDontSee('Already reviewed report.');

        $reviewPage = $this->actingAs($admin)->get(route('bank-reconciliation.discrepancies.pending.show', $pending));
        $reviewPage->assertOk()
            ->assertSee('Staff report awaiting an independent Admin decision.')
            ->assertSee('LANDBANK transfer requiring Admin review')
            ->assertSee('Accept Explanation')
            ->assertSee('Correction Required')
            ->assertSee('Correction reason');

        $this->actingAs($admin)->from(route('bank-reconciliation.discrepancies.pending.show', $pending))
            ->post(route('bank-reconciliation.discrepancies.review', [$period, $pending, 'correction_requested']), [
                'return_to' => 'pending_discrepancies',
            ])->assertSessionHasErrors('note');
        $this->assertDatabaseHas('reconciliation_discrepancies', ['id' => $pending->id, 'admin_review_status' => 'pending']);

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $pending, 'accepted']), [
            'return_to' => 'pending_discrepancies',
        ])->assertRedirect(route('bank-reconciliation.discrepancies.pending'));
        $updatedOverview = $this->actingAs($admin)->get(route('bank-reconciliation.index'));
        $updatedOverview->assertOk()
            ->assertViewHas('pendingDiscrepancyReviewCount', 1)
            ->assertDontSee('View Pending Discrepancies (1)')
            ->assertDontSee(route('bank-reconciliation.discrepancies.pending'), false)
            ->assertSee('LANDBANK transfer requiring Admin review');
        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $secondPending, 'accepted']), [
            'return_to' => 'pending_discrepancies',
        ])->assertRedirect(route('bank-reconciliation.discrepancies.pending'));
        $this->actingAs($admin)->get(route('bank-reconciliation.index'))
            ->assertViewHas('pendingDiscrepancyReviewCount', 0)
            ->assertDontSee('View Pending Discrepancies (0)')
            ->assertDontSee(route('bank-reconciliation.discrepancies.pending'), false);
        $this->actingAs($admin)->get(route('bank-reconciliation.discrepancies.pending'))
            ->assertOk()
            ->assertSee('No discrepancies are waiting for review');

        $this->actingAs($staff)->get(route('bank-reconciliation.index'))
            ->assertOk()
            ->assertDontSee('Pending Discrepancy Reviews');
        $this->actingAs($staff)->get(route('bank-reconciliation.discrepancies.pending'))->assertForbidden();
    }

    public function test_admin_can_accept_a_pending_discrepancy_from_the_report_details_modal(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'opening_balance' => 10000,
            'prepared_by' => $staff->id,
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'bank_charge',
            'classification' => 'accounting_adjustment',
            'amount' => 50,
            'adjustment_amount' => -50,
            'explanation' => 'LANDBANK charged a service fee.',
            'evidence_reference' => 'MODAL-ACCEPT-001',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);

        $this->actingAs($admin)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Admin Decision')
            ->assertSee('Accept &amp; Account', false)
            ->assertSee('Reject / Return to Staff')
            ->assertSee(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']), false);
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertDontSee('Accept &amp; Account', false);

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']), [
            'note' => 'Accepted and accounted in the reconciliation adjustment.',
        ])->assertRedirect();

        $saved = $discrepancy->fresh();
        $this->assertSame('accepted', $saved->admin_review_status);
        $this->assertSame($admin->id, $saved->admin_reviewed_by);
        $this->assertNotNull($saved->admin_reviewed_at);
        $this->assertSame('resolved', $saved->resolution_status);
        $this->assertSame(9950.0, (float) $period->fresh()->adjusted_book_balance);
        $this->assertDatabaseHas('security_activity_events', [
            'actor_id' => $admin->id,
            'action' => 'bank_reconciliation_discrepancy_reviewed',
        ]);
    }

    public function test_admin_can_return_a_pending_discrepancy_to_staff_from_the_report_details_modal(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = $this->reconciliationPeriod($staff);
        $discrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'unidentified_transaction',
            'classification' => 'timing_difference',
            'amount' => 1250,
            'explanation' => 'Missing supporting transaction evidence.',
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);

        $this->actingAs($admin)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Admin Decision')
            ->assertSee('Reject / Return to Staff');

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'correction_requested']))
            ->assertSessionHasErrors('note');

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'correction_requested']), [
            'note' => 'Please attach the missing bank advice and revise the explanation.',
        ])->assertRedirect();

        $saved = $discrepancy->fresh();
        $this->assertSame('correction_requested', $saved->admin_review_status);
        $this->assertSame($admin->id, $saved->admin_reviewed_by);
        $this->assertNotNull($saved->admin_reviewed_at);
        $this->assertSame('Please attach the missing bank advice and revise the explanation.', $saved->admin_review_note);
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Correction Required')
            ->assertDontSee('Accept &amp; Account', false);
        $this->assertDatabaseHas('security_activity_events', [
            'actor_id' => $admin->id,
            'action' => 'bank_reconciliation_discrepancy_reviewed',
        ]);
    }

    public function test_admin_overview_shows_a_clean_empty_discrepancy_review_state(): void
    {
        $response = $this->actingAs($this->userWithRole('admin'))->get(route('bank-reconciliation.index'));

        $response->assertOk()
            ->assertDontSee('View Pending Discrepancies (0)')
            ->assertDontSee(route('bank-reconciliation.discrepancies.pending'), false)
            ->assertDontSee('Pending Discrepancy Reviews');

        $this->actingAs($this->userWithRole('admin'))
            ->get(route('bank-reconciliation.discrepancies.pending'))
            ->assertOk()
            ->assertSee('No discrepancies are waiting for review')
            ->assertSee('data-pending-discrepancy-empty', false);
    }

    public function test_admin_can_open_polymorphic_discrepancy_sources_and_review_their_evidence(): void
    {
        Storage::fake(config('filesystems.default'));
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = $this->reconciliationPeriod($staff);
        $contribution = $this->electronicContribution(['reference_number' => 'MORPH-CONTRIBUTION-001']);
        $disbursement = $this->cashDisbursement(['purpose' => 'Morph map disbursement source']);
        $evidencePath = 'bank-reconciliation/discrepancies/morph-evidence.pdf';
        Storage::disk(config('filesystems.default'))->put($evidencePath, 'test evidence');

        $contributionDiscrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'deposit_in_transit',
            'classification' => 'timing_difference',
            'amount' => $contribution->amount,
            'explanation' => 'Contribution source explanation for Admin.',
            'evidence_reference' => 'MORPH-EVIDENCE-001',
            'evidence_path' => $evidencePath,
            'system_record_type' => 'contribution',
            'system_record_id' => $contribution->id,
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);
        $disbursementDiscrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'outstanding_check',
            'classification' => 'timing_difference',
            'amount' => $disbursement->amount,
            'explanation' => 'Disbursement source explanation for Admin.',
            'system_record_type' => 'cash_disbursement',
            'system_record_id' => $disbursement->id,
            'resolution_status' => 'unresolved',
            'admin_review_status' => 'pending',
        ]);

        $this->assertInstanceOf(Contribution::class, $contributionDiscrepancy->fresh()->systemRecord);
        $this->assertInstanceOf(CashDisbursement::class, $disbursementDiscrepancy->fresh()->systemRecord);
        $this->actingAs($admin)->get(route('bank-reconciliation.discrepancies.pending'))
            ->assertOk()
            ->assertSee('MORPH-CONTRIBUTION-001')
            ->assertSee('Morph map disbursement source');
        $this->actingAs($admin)->get(route('bank-reconciliation.discrepancies.pending.show', $contributionDiscrepancy))
            ->assertOk()
            ->assertSee('Contribution source explanation for Admin.')
            ->assertSee('MORPH-EVIDENCE-001')
            ->assertSee(route('bank-reconciliation.discrepancies.evidence', [$period, $contributionDiscrepancy]), false)
            ->assertSee('Accept Explanation')
            ->assertSee('Correction Required');
        $this->actingAs($admin)->get(route('bank-reconciliation.discrepancies.evidence', [$period, $contributionDiscrepancy]))
            ->assertOk();

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $contributionDiscrepancy, 'accepted']))
            ->assertRedirect();
        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $disbursementDiscrepancy, 'correction_requested']), [
            'note' => 'Please attach the cleared payment reference.',
        ])->assertRedirect();
        $this->assertDatabaseHas('reconciliation_discrepancies', ['id' => $contributionDiscrepancy->id, 'admin_review_status' => 'accepted']);
        $this->assertDatabaseHas('reconciliation_discrepancies', ['id' => $disbursementDiscrepancy->id, 'admin_review_status' => 'correction_requested']);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'bank_reconciliation_discrepancy_reviewed', 'actor_id' => $admin->id]);
    }

    public function test_staff_can_create_a_month_based_period_and_is_redirected_to_it(): void
    {
        $staff = $this->userWithRole('staff');

        $response = $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'opening_balance' => 25000,
            'bank_ending_balance' => 25000,
            'statement_source' => 'scanned',
            'statement' => UploadedFile::fake()->create('november.pdf', 10, 'application/pdf'),
            'opening_balance_explanation' => 'Opening balance taken from the initial LANDBANK statement.',
        ]);

        $period = \App\Models\BankReconciliation::query()->latest('id')->firstOrFail();

        $response->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id]));
        $this->assertSame('2026-11-01', $period->period_start->toDateString());
        $this->assertSame('2026-11-30', $period->period_end->toDateString());
        $this->assertSame('LANDBANK Barangay Operating Account', $period->bank_account);
        $this->assertSame('draft', $period->status);
    }

    public function test_direct_period_request_rejects_partial_month_dates(): void
    {
        $response = $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.periods.store'), [
            'period_start' => '2026-11-02',
            'period_end' => '2026-11-30',
            'opening_balance' => 25000,
            'opening_balance_explanation' => 'Opening balance from the LANDBANK statement.',
        ]);

        $response->assertSessionHasErrors('period_start');
        $this->assertDatabaseMissing('bank_reconciliations', ['period_start' => '2026-11-02']);
    }

    public function test_only_admin_can_reopen_an_approved_period_and_reason_is_audited(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = BankReconciliation::query()->create([
            'date' => '2026-11-30', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000, 'bank_ending_balance' => 1100,
            'status' => 'approved_locked', 'locked_at' => now(), 'prepared_by' => $staff->id,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.periods.reopen', $period), ['reason' => 'Staff must not reopen locked periods.'])
            ->assertForbidden();
        $this->actingAs($admin)->post(route('bank-reconciliation.periods.reopen', $period), ['reason' => 'Correct documented bank charge.'])
            ->assertRedirect();
        $this->assertDatabaseHas('bank_reconciliations', ['id' => $period->id, 'status' => 'draft']);
        $this->assertDatabaseHas('security_activity_events', ['actor_id' => $admin->id, 'action' => 'bank_reconciliation_reopened']);
    }

    public function test_periods_for_different_bank_accounts_do_not_overlap_each_other(): void
    {
        $service = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class);

        $service->create([
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 0, 'bank_account' => 'LANDBANK Barangay Operating Account',
        ]);

        $second = $service->create([
            'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 0, 'bank_account' => 'LANDBANK Special Account',
        ]);

        $this->assertSame('LANDBANK Special Account', $second->bank_account);
    }

    public function test_statement_import_can_target_the_selected_period(): void
    {
        $staff = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000, 'bank_account' => 'LANDBANK Barangay Operating Account', 'prepared_by' => $staff->id,
        ]);

        $response = $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'statement' => UploadedFile::fake()->createWithContent(
                'statement.csv',
                "statement_id,description,reference_number,amount,transaction_date,payment_method\nperiod-target-1,Period target,PERIOD-1,100,2026-11-05,bank_transfer\n",
            ),
        ]);

        $response->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id]));
        $this->assertDatabaseHas('bank_ledger_entries', ['statement_id' => 'period-target-1']);
    }

    public function test_manual_starting_balance_requires_an_explanation_when_no_confirmed_previous_period_exists(): void
    {
        $response = $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'opening_balance' => 25000,
        ]);

        $response->assertSessionHasErrors('opening_balance_explanation');
        $this->assertDatabaseMissing('bank_reconciliations', ['period_start' => '2026-11-01']);
    }

    public function test_confirmed_previous_period_allows_the_carried_forward_starting_balance(): void
    {
        $staff = $this->userWithRole('staff');
        \App\Models\BankReconciliation::query()->create([
            'date' => '2026-10-31', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'opening_balance' => 4000, 'bank_ending_balance' => 5250,
            'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'locked',
        ]);

        $response = $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'opening_balance' => 5250,
            'bank_ending_balance' => 5250,
            'statement_source' => 'scanned',
            'statement' => UploadedFile::fake()->create('november.pdf', 10, 'application/pdf'),
        ]);

        $response->assertRedirect();
        $period = \App\Models\BankReconciliation::query()->whereDate('period_start', '2026-11-01')->latest('id')->firstOrFail();
        $this->assertSame(5250.0, (float) $period->opening_balance);
    }

    public function test_tampered_carried_forward_starting_balance_is_rejected(): void
    {
        $staff = $this->userWithRole('staff');
        BankReconciliation::query()->create([
            'date' => '2026-10-31', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'opening_balance' => 4000, 'bank_ending_balance' => 5250,
            'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'approved_locked',
        ]);

        $response = $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'opening_balance' => 5249.99,
            'bank_ending_balance' => 5250,
            'statement_source' => 'scanned',
            'statement' => UploadedFile::fake()->create('november.pdf', 10, 'application/pdf'),
        ]);

        $response->assertSessionHasErrors('opening_balance');
        $this->assertDatabaseMissing('bank_reconciliations', ['period_start' => '2026-11-01']);
    }

    public function test_previous_locked_period_without_an_ending_balance_returns_a_clear_error(): void
    {
        $staff = $this->userWithRole('staff');
        BankReconciliation::query()->create([
            'date' => '2026-10-31', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'opening_balance' => 4000, 'bank_ending_balance' => null,
            'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'approved_locked',
        ]);

        $response = $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'opening_balance' => 4000,
            'bank_ending_balance' => 4000,
            'statement_source' => 'scanned',
            'statement' => UploadedFile::fake()->create('november.pdf', 10, 'application/pdf'),
            'opening_balance_explanation' => 'Temporary demo explanation.',
        ]);

        $response->assertSessionHasErrors([
            'opening_balance' => 'The previous locked period has no bank ending balance to carry forward.',
        ]);
        $this->assertDatabaseMissing('bank_reconciliations', ['period_start' => '2026-11-01']);
    }

    public function test_previous_draft_period_blocks_starting_a_new_period(): void
    {
        $staff = $this->userWithRole('staff');
        \App\Models\BankReconciliation::query()->create([
            'date' => '2026-10-31', 'period_start' => '2026-10-01', 'period_end' => '2026-10-31',
            'opening_balance' => 4000, 'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'draft',
            'prepared_by' => $staff->id,
        ]);

        $response = $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => 'LANDBANK Barangay Operating Account',
            'opening_balance' => 4000,
            'opening_balance_explanation' => 'Not used because the previous draft must be completed first.',
        ]);

        $response->assertSessionHasErrors('period_start');
    }

    public function test_treasurer_can_import_csv_bank_transactions(): void
    {
        $csv = "statement_id,description,reference_number,amount,transaction_date,payment_method\n".
            "stmt-100,GCash incoming,GC-100,1250.50,2026-09-05,gcash\n";

        $response = $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.import'), [
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ]);

        $response->assertRedirect(route('bank-reconciliation.reconciliation'));
        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-100',
            'reference_number' => 'GC-100',
            'status' => 'unmatched',
        ]);
    }

    public function test_treasurer_can_import_xlsx_rows_with_blank_cells(): void
    {
        $path = tempnam(sys_get_temp_dir(), 'bank-statement-');
        $zip = new ZipArchive();
        $this->assertNotFalse($path);
        $this->assertTrue($zip->open($path, ZipArchive::OVERWRITE));
        $zip->addFromString('xl/sharedStrings.xml', <<<'XML'
<sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>statement_id</t></si><si><t>description</t></si><si><t>reference_number</t></si><si><t>amount</t></si><si><t>transaction_date</t></si><si><t>stmt-xlsx-100</t></si><si><t>GCash deposit</t></si><si><t>2026-09-05</t></si></sst>
XML);
        $zip->addFromString('xl/worksheets/sheet1.xml', <<<'XML'
<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData><row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c><c r="D1" t="s"><v>3</v></c><c r="E1" t="s"><v>4</v></c></row><row r="2"><c r="A2" t="s"><v>5</v></c><c r="B2" t="s"><v>6</v></c><c r="D2"><v>1250.50</v></c><c r="E2" t="s"><v>7</v></c></row></sheetData></worksheet>
XML);
        $zip->close();
        $xlsx = file_get_contents($path);
        unlink($path);
        $this->assertNotFalse($xlsx);

        $response = $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.import'), [
            'statement' => UploadedFile::fake()->createWithContent('statement.xlsx', $xlsx),
        ]);

        $response->assertRedirect(route('bank-reconciliation.reconciliation'));
        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-xlsx-100',
            'description' => 'GCash deposit',
            'reference_number' => null,
            'amount' => 1250.50,
            'payment_method' => 'gcash',
        ]);
        $this->assertSame(
            '2026-09-05',
            BankLedgerEntry::query()->where('statement_id', 'stmt-xlsx-100')->firstOrFail()->transaction_date->toDateString(),
        );
    }

    public function test_duplicate_statement_ids_are_rejected_without_partial_import(): void
    {
        $this->ledgerEntry(['statement_id' => 'stmt-duplicate']);
        $csv = "statement_id,description,amount,transaction_date\n".
            "stmt-duplicate,Duplicate,100,2026-09-05\n".
            "stmt-new,New transaction,200,2026-09-05\n";

        $response = $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.import'), [
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ]);

        $response->assertSessionHasErrors('statement');
        $this->assertDatabaseMissing('bank_ledger_entries', ['statement_id' => 'stmt-new']);
    }

    public function test_staff_can_import_bank_transactions(): void
    {
        $response = $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.import'), [
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', "statement_id,description,amount,transaction_date\nstmt-1,Test,100,2026-09-05\n"),
        ]);

        $response->assertRedirect(route('bank-reconciliation.reconciliation'));
        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-1',
            'status' => 'unmatched',
        ]);
    }

    public function test_treasurer_can_manually_create_bank_withdrawal_for_review(): void
    {
        $treasurer = $this->userWithRole('staff');

        $response = $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.store'), [
            'transaction_date' => '2026-09-12',
            'reference_number' => 'WD-2026-001',
            'description' => 'ATM withdrawal for relief supplies',
            'amount' => 3500.75,
        ]);

        $response->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));
        $this->assertDatabaseHas('bank_ledger_entries', [
            'reference_number' => 'WD-2026-001',
            'description' => 'ATM withdrawal for relief supplies',
            'amount' => 3500.75,
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
        ]);
        $this->assertSame('2026-09-12', BankLedgerEntry::query()->firstOrFail()->transaction_date->toDateString());
    }

    public function test_admin_can_manually_create_bank_withdrawal_for_review(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post(route('bank-reconciliation.withdrawals.store'), [
            'transaction_date' => '2026-09-12',
            'reference_number' => 'WD-ADMIN-001',
            'description' => 'Counter withdrawal',
            'amount' => 1500,
        ])->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));

        $this->assertDatabaseHas('bank_ledger_entries', [
            'reference_number' => 'WD-ADMIN-001',
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
        ]);
    }

    public function test_imported_withdrawal_rows_appear_under_outgoing_review(): void
    {
        $treasurer = $this->userWithRole('staff');
        $csv = "statement_id,description,reference_number,amount,transaction_date,transaction_type\n".
            "stmt-wd-100,Bank withdrawal for supplies,WD-IMPORT-100,4200.00,2026-09-10,withdrawal\n";

        $this->actingAs($treasurer)->post(route('bank-reconciliation.import'), [
            'return_tab' => 'outgoing',
            'statement' => UploadedFile::fake()->createWithContent('withdrawals.csv', $csv),
        ])->assertRedirect(route('bank-reconciliation.withdrawals'));

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-wd-100',
            'reference_number' => 'WD-IMPORT-100',
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
        ]);

        $this->actingAs($treasurer)
            ->get(route('bank-reconciliation.withdrawals'))
            ->assertOk()
            ->assertSee('Withdrawals')
            ->assertSee('Bank withdrawal for supplies')
            ->assertSee('WD-IMPORT-100')
            ->assertSee('₱4,200.00')
            ->assertSee('For review');
    }

    public function test_duplicate_withdrawal_reference_date_amount_is_rejected(): void
    {
        $treasurer = $this->userWithRole('staff');
        $this->ledgerEntry([
            'statement_id' => 'withdrawal-existing',
            'reference_number' => 'WD-DUP-001',
            'amount' => 2000,
            'transaction_date' => '2026-09-12',
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
        ]);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.store'), [
            'transaction_date' => '2026-09-12',
            'reference_number' => 'WD-DUP-001',
            'description' => 'Duplicate withdrawal',
            'amount' => 2000,
        ])->assertSessionHasErrors('reference_number');

        $this->assertSame(1, BankLedgerEntry::query()->where('reference_number', 'WD-DUP-001')->count());
    }

    public function test_import_duplicate_withdrawal_reference_date_amount_is_rejected(): void
    {
        $treasurer = $this->userWithRole('staff');
        $this->ledgerEntry([
            'statement_id' => 'withdrawal-import-existing',
            'reference_number' => 'WD-IMPORT-DUP',
            'amount' => 3200,
            'transaction_date' => '2026-09-12',
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
        ]);
        $csv = "statement_id,description,reference_number,amount,transaction_date,transaction_type\n".
            "stmt-wd-new,Duplicate imported withdrawal,WD-IMPORT-DUP,3200.00,2026-09-12,withdrawal\n";

        $this->actingAs($treasurer)->post(route('bank-reconciliation.import'), [
            'return_tab' => 'outgoing',
            'statement' => UploadedFile::fake()->createWithContent('withdrawals.csv', $csv),
        ])->assertSessionHasErrors('statement');

        $this->assertDatabaseMissing('bank_ledger_entries', ['statement_id' => 'stmt-wd-new']);
    }

    public function test_staff_can_create_and_import_withdrawals_server_side(): void
    {
        $staff = $this->userWithRole('staff');
        $csv = "statement_id,description,reference_number,amount,transaction_date,transaction_type\n".
            "stmt-staff-import,Staff imported withdrawal,WD-STAFF-IMPORT,200,2026-09-12,withdrawal\n";

        $this->actingAs($staff)->post(route('bank-reconciliation.withdrawals.store'), [
            'transaction_date' => '2026-09-12',
            'reference_number' => 'WD-STAFF-001',
            'description' => 'Staff withdrawal',
            'amount' => 100,
        ])->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));

        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'return_tab' => 'outgoing',
            'statement' => UploadedFile::fake()->createWithContent('withdrawals.csv', $csv),
        ])->assertRedirect(route('bank-reconciliation.withdrawals'));

        $this->assertDatabaseHas('bank_ledger_entries', ['reference_number' => 'WD-STAFF-001']);
        $this->assertDatabaseHas('bank_ledger_entries', ['statement_id' => 'stmt-staff-import']);
    }

    public function test_one_bank_withdrawal_can_match_multiple_approved_disbursements_and_show_ready_when_balanced(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry(['amount' => 5000, 'reference_number' => 'WD-MATCH-READY']);
        $first = $this->cashDisbursement(['amount' => 2000, 'purpose' => 'Approved medicine payout']);
        $second = $this->cashDisbursement(['amount' => 3000, 'purpose' => 'Approved food payout']);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $withdrawal), [
            'disbursement_ids' => [$first->id, $second->id],
        ])->assertRedirect(route('bank-reconciliation.withdrawals'));

        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $first->id,
        ]);
        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $second->id,
        ]);

        $this->actingAs($treasurer)
            ->get(route('bank-reconciliation.withdrawals'))
            ->assertOk()
            ->assertSee('Withdrawals');
    }

    public function test_non_zero_withdrawal_match_difference_shows_discrepancy(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry(['amount' => 6000, 'reference_number' => 'WD-MATCH-DIFF']);
        $disbursement = $this->cashDisbursement(['amount' => 2500, 'purpose' => 'Partial approved payout']);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $withdrawal), [
            'disbursement_ids' => [$disbursement->id],
            'discrepancy_reason' => 'Bank fee was deducted before the disbursement cleared.',
        ])->assertRedirect(route('bank-reconciliation.withdrawals'));

        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $withdrawal->id,
            'discrepancy_amount' => 3500,
            'discrepancy_reason' => 'Bank fee was deducted before the disbursement cleared.',
            'status' => 'unreconciled',
        ]);

        $this->actingAs($treasurer)
            ->get(route('bank-reconciliation.withdrawals'))
            ->assertOk()
            ->assertSee('Withdrawals');
    }

    public function test_balanced_withdrawal_can_be_finalized(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry(['amount' => 5000, 'reference_number' => 'WD-FINALIZE']);
        $first = $this->cashDisbursement(['amount' => 2000]);
        $second = $this->cashDisbursement(['amount' => 3000]);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.reconcile', $withdrawal), [
            'disbursement_ids' => [$first->id, $second->id],
            'finalize' => 1,
        ])->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));

        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $withdrawal->id,
            'status' => 'reconciled',
            'reconciled_by' => $treasurer->id,
            'discrepancy_amount' => null,
            'discrepancy_reason' => null,
        ]);
        $this->assertNotNull(BankLedgerEntry::query()->findOrFail($withdrawal->id)->reconciled_at);
        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $first->id,
        ]);
        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $second->id,
        ]);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $withdrawal), [
            'disbursement_ids' => [$first->id],
        ])->assertSessionHasErrors('withdrawal');
    }

    public function test_unrelated_unresolved_period_discrepancy_does_not_block_balanced_withdrawal_reconciliation(): void
    {
        $treasurer = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-10-01',
            'period_end' => '2026-10-31',
            'opening_balance' => 10000,
            'bank_ending_balance' => 10000,
            'prepared_by' => $treasurer->id,
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'type' => 'bank_charge',
            'classification' => 'accounting_adjustment',
            'amount' => 50,
            'explanation' => 'Unrelated period-level bank charge under investigation.',
            'evidence_reference' => 'CHG-UNRELATED-001',
            'resolution_status' => 'unresolved',
            'adjustment_amount' => 0,
            'carry_forward' => false,
        ]);
        $withdrawal = $this->withdrawalEntry(['amount' => 5000, 'transaction_date' => '2026-10-05']);
        $disbursement = $this->cashDisbursement(['amount' => 5000]);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.reconcile', $withdrawal), [
            'withdrawal_id' => $withdrawal->id,
            'disbursement_ids' => [$disbursement->id],
            'finalize' => 1,
        ])->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));

        $this->assertDatabaseHas('bank_ledger_entries', ['id' => $withdrawal->id, 'status' => 'reconciled']);
        $this->assertDatabaseHas('reconciliation_discrepancies', ['id' => $discrepancy->id, 'resolution_status' => 'unresolved']);
    }

    public function test_finalized_withdrawal_history_has_details_and_is_read_only(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry([
            'amount' => 5000,
            'reference_number' => 'WD-HISTORY-001',
            'transaction_date' => '2026-09-13',
        ]);
        $disbursement = $this->cashDisbursement([
            'amount' => 5000,
            'purpose' => 'Finalized relief payout',
            'recipient' => 'Barangay Resident',
        ]);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.reconcile', $withdrawal), [
            'disbursement_ids' => [$disbursement->id],
            'finalize' => 1,
        ])->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));

        $historyResponse = $this->actingAs($treasurer)
            ->get(route('bank-reconciliation.withdrawals'))
            ->assertOk();

        $historyResponse->assertSee('Withdrawals');

        $this->actingAs($treasurer)
            ->get(route('bank-reconciliation.withdrawals.show', $withdrawal))
            ->assertOk()
            ->assertSee('Withdrawal Reconciliation Details')
            ->assertSee('Finalized relief payout')
            ->assertSee('WD-HISTORY-001')
            ->assertSee('PHP 5,000.00')
            ->assertSee('Matched Disbursements')
            ->assertSee('Reconciled By')
            ->assertSee('Reconciled At')
            ->assertSee($treasurer->name)
            ->assertSee('reconciled')
            ->assertDontSee('Save Match Selection')
            ->assertDontSee('Confirm Reconciliation');
    }

    public function test_discrepant_withdrawal_cannot_be_finalized(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry(['amount' => 6000, 'reference_number' => 'WD-FINALIZE-DIFF']);
        $disbursement = $this->cashDisbursement(['amount' => 2500]);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.reconcile', $withdrawal), [
            'disbursement_ids' => [$disbursement->id],
            'discrepancy_reason' => 'Pending liquidation.',
            'finalize' => 1,
        ])->assertSessionHasErrors('finalize');

        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $withdrawal->id,
            'status' => 'unreconciled',
            'reconciled_by' => null,
            'reconciled_at' => null,
        ]);
        $this->assertDatabaseMissing('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $disbursement->id,
        ]);
    }

    public function test_discrepancy_requires_an_explanation(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry(['amount' => 6000, 'reference_number' => 'WD-MATCH-REASON']);
        $disbursement = $this->cashDisbursement(['amount' => 2500]);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $withdrawal), [
            'disbursement_ids' => [$disbursement->id],
        ])->assertSessionHasErrors('discrepancy_reason');

        $this->assertDatabaseMissing('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $disbursement->id,
        ]);
        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $withdrawal->id,
            'status' => 'unreconciled',
            'discrepancy_amount' => null,
            'discrepancy_reason' => null,
        ]);
    }

    public function test_only_approved_active_unmatched_disbursements_are_selectable_for_withdrawal_matching(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry(['reference_number' => 'WD-ELIGIBLE']);
        $otherWithdrawal = $this->withdrawalEntry(['reference_number' => 'WD-OTHER']);
        $eligible = $this->cashDisbursement(['purpose' => 'Eligible approved disbursement']);
        $pending = $this->cashDisbursement(['purpose' => 'Pending hidden disbursement', 'status' => 'pending', 'approved_by' => null, 'approved_at' => null]);
        $rejected = $this->cashDisbursement(['purpose' => 'Rejected hidden disbursement', 'status' => 'rejected', 'approved_by' => null, 'approved_at' => null]);
        $voided = $this->cashDisbursement(['purpose' => 'Voided hidden disbursement', 'voided_at' => now(), 'voided_by' => $treasurer->id, 'void_reason' => 'Cancelled']);
        $alreadyMatched = $this->cashDisbursement(['purpose' => 'Already matched hidden disbursement']);
        $otherWithdrawal->matchedDisbursements()->sync([$alreadyMatched->id]);

        $response = $this->actingAs($treasurer)->get(route('bank-reconciliation.withdrawals'));

        $response->assertOk()
            ->assertSee('Eligible approved disbursement')
            ->assertDontSee('Pending hidden disbursement')
            ->assertDontSee('Rejected hidden disbursement')
            ->assertDontSee('Voided hidden disbursement');

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $withdrawal), [
            'disbursement_ids' => [$pending->id, $rejected->id, $voided->id, $alreadyMatched->id],
        ])->assertSessionHasErrors('disbursement_ids');

        $this->assertDatabaseMissing('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $pending->id,
        ]);
        $this->assertDatabaseMissing('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $eligible->id,
        ]);
    }

    public function test_same_disbursement_cannot_be_matched_to_more_than_one_withdrawal(): void
    {
        $treasurer = $this->userWithRole('staff');
        $firstWithdrawal = $this->withdrawalEntry(['reference_number' => 'WD-FIRST']);
        $secondWithdrawal = $this->withdrawalEntry(['reference_number' => 'WD-SECOND']);
        $disbursement = $this->cashDisbursement(['purpose' => 'Single-use approved payout']);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $firstWithdrawal), [
            'disbursement_ids' => [$disbursement->id],
        ])->assertRedirect(route('bank-reconciliation.withdrawals'));

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $secondWithdrawal), [
            'disbursement_ids' => [$disbursement->id],
        ])->assertSessionHasErrors('disbursement_ids');

        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $firstWithdrawal->id,
            'cash_disbursement_id' => $disbursement->id,
        ]);
        $this->assertDatabaseMissing('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $secondWithdrawal->id,
            'cash_disbursement_id' => $disbursement->id,
        ]);
    }

    public function test_already_reconciled_withdrawal_cannot_be_matched_again(): void
    {
        $treasurer = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry([
            'reference_number' => 'WD-RECONCILED',
            'status' => 'reconciled',
        ]);
        $disbursement = $this->cashDisbursement(['purpose' => 'Approved payout blocked by reconciled withdrawal']);

        $this->actingAs($treasurer)->post(route('bank-reconciliation.withdrawals.matches.store', $withdrawal), [
            'disbursement_ids' => [$disbursement->id],
        ])->assertSessionHasErrors('withdrawal');

        $this->assertDatabaseMissing('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $disbursement->id,
        ]);
    }

    public function test_matching_reference_number_surfaces_as_a_suggestion(): void
    {
        $entry = $this->ledgerEntry(['reference_number' => 'BDO-TRF-55419', 'amount' => 100000]);
        $contribution = $this->electronicContribution([
            'reference_number' => 'BDO-TRF-55419',
            'amount' => 100000,
            'received_at' => now()->subDays(30),
            'bank_deposit_date' => now()->toDateString(),
        ]);
        $this->electronicContribution(['reference_number' => 'UNRELATED-REF', 'amount' => 5000]);
        $period = $this->reconciliationPeriod();

        $response = $this->actingAs(User::factory()->create())->get(route('bank-reconciliation.periods.show', $period));

        $response->assertOk();
        $response->assertSee('1 suggestion found');
        $response->assertSee($contribution->donor->full_name);
        $response->assertSee($contribution->receipt_number);
        $response->assertSee('Transaction date is close to the recorded payment date');
    }

    public function test_check_number_and_check_date_can_suggest_a_bank_statement_match(): void
    {
        $reference = 'CHK-STATEMENT-8821';
        $entry = $this->ledgerEntry([
            'reference_number' => $reference,
            'amount' => 1850,
            'payment_method' => 'check',
            'transaction_date' => now()->toDateString(),
        ]);
        $contribution = $this->electronicContribution([
            'payment_method' => 'check',
            'reference_number' => null,
            'check_number' => $reference,
            'check_date' => now()->toDateString(),
            'amount' => 1850,
        ]);
        $period = $this->reconciliationPeriod();

        $response = $this->actingAs(User::factory()->create())->get(route('bank-reconciliation.periods.show', $period));

        $response->assertOk()
            ->assertSee('1 suggestion found')
            ->assertSee($contribution->donor->full_name)
            ->assertSee('Reference number matches')
            ->assertSee('Amount matches');
        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $entry->id,
            'status' => 'unmatched',
            'matched_contribution_id' => null,
        ]);
    }

    public function test_unverified_electronic_contributions_are_not_match_candidates(): void
    {
        $entry = $this->ledgerEntry(['reference_number' => 'UNVERIFIED-REF']);
        $contribution = $this->electronicContribution([
            'reference_number' => 'UNVERIFIED-REF',
            'status' => 'pending',
        ]);
        $period = $this->reconciliationPeriod();

        $response = $this->actingAs(User::factory()->create())->get(route('bank-reconciliation.periods.show', $period));

        $response->assertOk();
        $response->assertDontSee($contribution->donor->full_name);
        $response->assertSee($entry->description);
    }

    public function test_treasurer_can_reconcile_a_matched_entry(): void
    {
        $entry = $this->ledgerEntry(['reference_number' => 'GCSH-7741235', 'amount' => 5000]);
        $contribution = $this->electronicContribution(['reference_number' => 'GCSH-7741235', 'amount' => 5000]);
        $treasurer = $this->userWithRole('staff');

        $response = $this->actingAs($treasurer)->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ]);

        $response->assertRedirect(route('bank-reconciliation.reconciliation'));
        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $entry->id,
            'status' => 'reconciled',
            'matched_contribution_id' => $contribution->id,
            'matched_by' => $treasurer->id,
        ]);
    }

    public function test_reconciliation_is_recorded_in_the_security_audit_log(): void
    {
        $entry = $this->ledgerEntry(['reference_number' => 'GCSH-AUDIT', 'amount' => 2500]);
        $contribution = $this->electronicContribution(['reference_number' => 'GCSH-AUDIT', 'amount' => 2500]);
        $treasurer = $this->userWithRole('staff');

        $this->actingAs($treasurer)->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ]);

        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_reconciliation_matched',
            'actor_id' => $treasurer->id,
        ]);
    }

    public function test_bank_statement_import_is_recorded_in_the_security_audit_log(): void
    {
        $treasurer = $this->userWithRole('staff');
        $csv = "statement_id,description,reference_number,amount,transaction_date,payment_method\n".
            "stmt-audit,GCash incoming,GC-AUDIT,750.00,2026-09-05,gcash\n";

        $this->actingAs($treasurer)->post(route('bank-reconciliation.import'), [
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ]);

        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_statement_imported',
            'actor_id' => $treasurer->id,
        ]);
    }

    public function test_reconciled_transactions_appear_in_history(): void
    {
        $entry = $this->ledgerEntry(['reference_number' => 'GCSH-HISTORY']);
        $contribution = $this->electronicContribution(['reference_number' => 'GCSH-HISTORY']);
        $treasurer = $this->userWithRole('staff');

        $this->actingAs($treasurer)->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ]);
        $period = $this->reconciliationPeriod($treasurer);

        $this->actingAs($treasurer)
            ->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Reconciliation History')
            ->assertSee($contribution->receipt_number);
    }

    public function test_reconciled_entry_no_longer_appears_in_the_workspace(): void
    {
        $entry = $this->ledgerEntry(['reference_number' => 'GCSH-7741235', 'amount' => 5000]);
        $contribution = $this->electronicContribution(['reference_number' => 'GCSH-7741235', 'amount' => 5000]);

        $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ]);
        $period = $this->reconciliationPeriod();

        $response = $this->actingAs(User::factory()->create())->get(route('bank-reconciliation.periods.show', $period));

        $response->assertOk();
        $response->assertSee('Reconciliation History');
        $response->assertSee($entry->description);
        $response->assertSee($contribution->donor->full_name);
    }

    public function test_staff_can_reconcile_an_entry(): void
    {
        $entry = $this->ledgerEntry();
        $contribution = $this->electronicContribution();

        $response = $this->actingAs($this->userWithRole('staff'))->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ]);

        $response->assertRedirect(route('bank-reconciliation.reconciliation'));
        $this->assertDatabaseHas('bank_ledger_entries', ['id' => $entry->id, 'status' => 'reconciled']);
    }

    public function test_previous_uncleared_records_are_visible_and_future_records_are_excluded(): void
    {
        $staff = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000, 'prepared_by' => $staff->id,
        ]);
        $this->electronicContribution(['received_at' => '2026-10-20', 'reference_number' => 'PRIOR-UNCLEARED']);
        $this->electronicContribution(['received_at' => '2026-12-01', 'reference_number' => 'FUTURE-EXCLUDED']);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('PRIOR-UNCLEARED')
            ->assertDontSee('FUTURE-EXCLUDED');
    }

    public function test_bank_deposit_date_controls_donation_period_visibility_and_matching(): void
    {
        $staff = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 1000, 'prepared_by' => $staff->id,
        ]);
        $entry = $this->ledgerEntry([
            'reference_number' => 'DEPOSIT-DATE-001',
            'transaction_date' => '2026-11-15',
            'amount' => 1000,
        ]);
        $contribution = $this->electronicContribution([
            'reference_number' => 'DEPOSIT-DATE-001',
            'received_at' => '2026-12-01',
            'bank_deposit_date' => '2026-11-15',
            'amount' => 1000,
        ]);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee($contribution->receipt_number);

        $this->actingAs($staff)->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ])->assertRedirect(route('bank-reconciliation.reconciliation'));

        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $entry->id,
            'status' => 'reconciled',
            'matched_contribution_id' => $contribution->id,
        ]);
    }

    public function test_deposit_cannot_match_a_future_dated_contribution(): void
    {
        $staff = $this->userWithRole('staff');
        $entry = $this->ledgerEntry(['transaction_date' => '2026-10-05', 'amount' => 1000]);
        $contribution = $this->electronicContribution(['received_at' => '2026-10-06', 'amount' => 1000]);

        $this->actingAs($staff)->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $entry->id,
            'contribution_id' => $contribution->id,
        ])->assertSessionHasErrors('contribution_id');

        $this->assertDatabaseHas('bank_ledger_entries', ['id' => $entry->id, 'status' => 'unmatched']);
    }

    public function test_withdrawal_cannot_match_a_future_dated_payment(): void
    {
        $staff = $this->userWithRole('staff');
        $withdrawal = $this->withdrawalEntry(['transaction_date' => '2026-10-05', 'amount' => 1000]);
        $disbursement = $this->cashDisbursement(['amount' => 1000]);
        $disbursement->payment()->update(['payment_date' => '2026-10-06']);

        $this->actingAs($staff)->post(route('bank-reconciliation.withdrawals.reconcile', $withdrawal), [
            'disbursement_ids' => [$disbursement->id],
            'finalize' => 1,
        ])->assertSessionHasErrors('disbursement_ids');

        $this->assertDatabaseHas('bank_ledger_entries', ['id' => $withdrawal->id, 'status' => 'unreconciled']);
    }

    public function test_admin_can_review_staff_discrepancy_separately_from_period_approval(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'opening_balance' => 10000,
            'prepared_by' => $staff->id,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), [
            'type' => 'bank_charge',
            'classification' => 'accounting_adjustment',
            'amount' => 50,
            'explanation' => 'LANDBANK charged a service fee that needs Admin review.',
            'evidence_reference' => 'CHG-ADMIN-001',
            'resolution_status' => 'unresolved',
            'carry_forward' => 0,
        ])->assertRedirect();

        $discrepancy = ReconciliationDiscrepancy::query()->latest('id')->firstOrFail();
        $this->assertSame($staff->id, $discrepancy->reported_by);

        $this->actingAs($admin)
            ->get(route('bank-reconciliation.index', ['period_id' => $period->id]))
            ->assertOk()
            ->assertSee('Discrepancy Reports')
            ->assertSee('Actions')
            ->assertSee('View')
            ->assertDontSee('Manage Discrepancies')
            ->assertDontSee('data-dialog-open="bank-discrepancy-modal"', false)
            ->assertSee('LANDBANK charged a service fee that needs Admin review.')
            ->assertSee('CHG-ADMIN-001')
            ->assertSee($staff->name)
            ->assertDontSee('Update Report');

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']), [
            'note' => 'Explanation and evidence are sufficient for Admin review.',
        ])->assertRedirect();

        // Accounting-adjustment discrepancies have nothing left for Staff to add once Admin accepts
        // the explanation, so acceptance resolves them automatically.
        $this->assertDatabaseHas('reconciliation_discrepancies', [
            'id' => $discrepancy->id,
            'admin_review_status' => 'accepted',
            'admin_reviewed_by' => $admin->id,
            'resolution_status' => 'resolved',
            'resolved_by' => $admin->id,
        ]);
        $this->assertNotNull($discrepancy->fresh()->resolved_at);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_reconciliation_discrepancy_resolved',
            'actor_id' => $admin->id,
        ]);
        $this->assertSame('draft', $period->fresh()->status);
    }

    public function test_accepting_an_accounting_adjustment_discrepancy_folds_it_into_the_adjusted_book_balance(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'opening_balance' => 10000,
            'prepared_by' => $staff->id,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), [
            'type' => 'bank_charge',
            'classification' => 'accounting_adjustment',
            'amount' => 50,
            'explanation' => 'LANDBANK charged a service fee.',
            'evidence_reference' => 'CHG-AUTO-001',
            'resolution_status' => 'unresolved',
            'adjustment_amount' => -50,
            'carry_forward' => 0,
        ])->assertRedirect();
        $discrepancy = ReconciliationDiscrepancy::query()->latest('id')->firstOrFail();

        $this->assertSame(10000.0, (float) $period->fresh()->adjusted_book_balance);

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']))
            ->assertRedirect();

        $saved = $discrepancy->fresh();
        $this->assertSame('resolved', $saved->resolution_status);
        $this->assertSame($admin->id, $saved->resolved_by);
        $this->assertSame(9950.0, (float) $period->fresh()->adjusted_book_balance);
        $this->assertSame(-50.0, (float) $period->fresh()->accounting_adjustment);
    }

    public function test_accept_and_account_resolves_timing_discrepancy_and_its_linked_bank_entry(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'opening_balance' => 10000,
            'prepared_by' => $staff->id,
        ]);
        $entry = $this->withdrawalEntry([
            'amount' => 1200,
            'transaction_date' => '2026-09-10',
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), [
            'type' => 'outstanding_check',
            'classification' => 'timing_difference',
            'amount' => 1200,
            'explanation' => 'Check has not cleared the bank yet.',
            'evidence_reference' => 'CHECK-AUTO-001',
            'resolution_status' => 'unresolved',
            'carry_forward' => 1,
            'bank_ledger_entry_id' => $entry->id,
        ])->assertRedirect();
        $discrepancy = ReconciliationDiscrepancy::query()->latest('id')->firstOrFail();

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']))
            ->assertRedirect();

        // Accept & Account resolves the report and accounts its linked bank movement without
        // fabricating a contribution or disbursement match.
        $this->assertDatabaseHas('reconciliation_discrepancies', [
            'id' => $discrepancy->id,
            'admin_review_status' => 'accepted',
            'resolution_status' => 'accounted',
            'resolved_by' => $admin->id,
        ]);
        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $entry->id,
            'status' => 'reconciled',
            'matched_contribution_id' => null,
            'reconciled_by' => $admin->id,
        ]);
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Accepted');

        // The accepted/accounted report no longer blocks the period.
        $saved = $discrepancy->fresh();
        $this->assertFalse($saved->needsFurtherAction());
        $this->assertNull($saved->remainingActionReason());
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('There are no discrepancies requiring further action.')
            ->assertSee('Complete:')
            ->assertDontSee('discrepancy(ies) still need further action.');
    }

    public function test_accepted_timing_difference_with_written_explanation_needs_no_file_upload(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'opening_balance' => 10000, 'prepared_by' => $staff->id,
        ]);
        $missingEvidence = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id, 'reported_by' => $staff->id, 'type' => 'outstanding_check',
            'classification' => 'timing_difference', 'amount' => 1200, 'explanation' => 'Issued check not yet presented.',
            'resolution_status' => 'unresolved', 'admin_review_status' => 'pending', 'carry_forward' => true,
        ]);
        $ineligibleType = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id, 'reported_by' => $staff->id, 'type' => 'other', 'custom_type' => 'Unmatched LANDBANK row',
            'classification' => 'timing_difference', 'amount' => 500, 'explanation' => 'Bank row with no system record yet.',
            'evidence_reference' => 'OTHER-001', 'resolution_status' => 'unresolved', 'admin_review_status' => 'pending', 'carry_forward' => true,
        ]);

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $missingEvidence, 'accepted']))->assertRedirect();
        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $ineligibleType, 'accepted']))->assertRedirect();

        $this->assertNull($missingEvidence->fresh()->remainingActionReason());
        $this->assertNull($ineligibleType->fresh()->remainingActionReason());
        $this->assertSame('accounted', $missingEvidence->fresh()->resolution_status);
        $this->assertSame('accounted', $ineligibleType->fresh()->resolution_status);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('There are no discrepancies requiring further action.')
            ->assertDontSee('accepted but not an eligible carry-forward type');
    }

    public function test_unresolved_bank_discrepancy_is_hidden_from_needs_matching_during_review_and_correction(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-08-01', 'period_end' => '2026-08-31',
            'opening_balance' => 10000, 'prepared_by' => $staff->id,
        ]);
        $entry = $this->withdrawalEntry([
            'description' => 'Pending discrepancy LANDBANK row',
            'transaction_date' => '2026-08-12',
            'reference_number' => 'PENDING-DISC-001',
            'amount' => 175,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), [
            'type' => 'bank_charge', 'classification' => 'accounting_adjustment',
            'amount' => 175, 'explanation' => 'Awaiting Admin review of the reported bank charge.',
            'evidence_reference' => 'PENDING-DISC-001', 'bank_ledger_entry_id' => $entry->id,
            'resolution_status' => 'unresolved', 'adjustment_amount' => -175, 'carry_forward' => 0,
        ])->assertRedirect();

        $discrepancy = ReconciliationDiscrepancy::query()->where('bank_ledger_entry_id', $entry->id)->firstOrFail();
        $staffView = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period));
        $staffView->assertOk()
            ->assertSee('Pending discrepancy LANDBANK row')
            ->assertSee('PENDING-DISC-001')
            ->assertSee('Awaiting Admin review of the reported bank charge.')
            ->assertSee('Pending Review')
            ->assertSee('Actions')
            ->assertSee('View')
            ->assertSee('Update Report')
            ->assertDontSee('Manage Discrepancies')
            ->assertSee('"reference":"PENDING-DISC-001","amount":175,"status":"unreconciled","discrepancyStatus":"Pending Review","needsMatching":false', false)
            ->assertSee('"needsMatching":false', false)
            ->assertSee('unmatched');

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'correction_requested']), [
            'note' => 'Please correct the classification or match the transaction.',
        ])->assertRedirect();

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Correction Required')
            ->assertSee('"reference":"PENDING-DISC-001","amount":175,"status":"unreconciled","discrepancyStatus":"Correction Required","needsMatching":false', false);
        $this->assertSame('unreconciled', $entry->fresh()->status);
    }

    public function test_service_charge_cannot_be_classified_as_an_outstanding_check(): void
    {
        $staff = $this->userWithRole('staff');
        $period = $this->reconciliationPeriod($staff);
        $entry = $this->withdrawalEntry([
            'payment_method' => 'bank_charge',
            'description' => 'LANDBANK monthly service charge',
            'amount' => 125,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), [
            'type' => 'outstanding_check', 'classification' => 'timing_difference', 'amount' => 125,
            'explanation' => 'Service charge should be recorded as a bank fee.', 'evidence_reference' => 'FEE-125',
            'bank_ledger_entry_id' => $entry->id, 'resolution_status' => 'unresolved', 'carry_forward' => 0,
        ])->assertSessionHasErrors('type');

        $this->assertDatabaseMissing('reconciliation_discrepancies', ['bank_ledger_entry_id' => $entry->id]);
    }

    public function test_discrepancy_direction_filters_classify_bank_and_system_sources(): void
    {
        $staff = $this->userWithRole('staff');
        $period = $this->reconciliationPeriod($staff);
        $deposit = $this->ledgerEntry(['transaction_type' => 'deposit', 'transaction_date' => $period->period_start]);
        $withdrawal = $this->withdrawalEntry(['transaction_date' => $period->period_start]);
        $contribution = $this->electronicContribution(['received_at' => $period->period_start]);
        $disbursement = $this->cashDisbursement(['requested_date' => $period->period_start]);

        foreach ([
            ['explanation' => 'Incoming bank-side report', 'type' => 'deposit_in_transit', 'bank_ledger_entry_id' => $deposit->id],
            ['explanation' => 'Outgoing bank-side report', 'type' => 'outstanding_check', 'bank_ledger_entry_id' => $withdrawal->id],
            ['explanation' => 'Incoming system-record report', 'type' => 'deposit_in_transit', 'system_record_type' => 'contribution', 'system_record_id' => $contribution->id],
            ['explanation' => 'Outgoing system-record report', 'type' => 'outstanding_check', 'system_record_type' => 'cash_disbursement', 'system_record_id' => $disbursement->id],
        ] as $source) {
            $period->discrepancies()->create(array_merge([
                'reported_by' => $staff->id,
                'classification' => 'timing_difference',
                'amount' => 100,
                'resolution_status' => 'unresolved',
                'admin_review_status' => 'pending',
            ], $source));
        }

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period));
        $response->assertOk()
            ->assertSee('Filter discrepancies by transaction direction')
            ->assertSee('data-discrepancy-direction="all"', false)
            ->assertSee('data-discrepancy-direction="incoming"', false)
            ->assertSee('data-discrepancy-direction="outgoing"', false)
            ->assertSee('Incoming bank-side report')
            ->assertSee('Outgoing bank-side report')
            ->assertSee('Incoming system-record report')
            ->assertSee('Outgoing system-record report');

        $this->assertSame(2, substr_count($response->getContent(), 'data-transaction-direction="incoming"'));
        $this->assertSame(2, substr_count($response->getContent(), 'data-transaction-direction="outgoing"'));
    }

    public function test_staff_correction_resubmission_returns_discrepancy_to_admin_pending_review(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = $this->reconciliationPeriod($staff);
        $entry = $this->withdrawalEntry([
            'transaction_date' => $period->period_start->copy()->addDays(3),
            'reference_number' => 'CORRECTION-RESUBMIT-001',
            'amount' => 4321,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), [
            'type' => 'outstanding_check', 'classification' => 'timing_difference', 'amount' => 4321,
            'explanation' => 'Original Staff explanation.', 'evidence_reference' => 'ORIGINAL-EVIDENCE',
            'bank_ledger_entry_id' => $entry->id, 'resolution_status' => 'unresolved', 'carry_forward' => 1,
        ])->assertRedirect();
        $discrepancy = ReconciliationDiscrepancy::query()->where('bank_ledger_entry_id', $entry->id)->firstOrFail();

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'correction_requested']), [
            'note' => 'Attach the correct LANDBANK advice and clarify the outstanding payment.',
        ])->assertRedirect();

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Correction Required')
            ->assertSee('Attach the correct LANDBANK advice and clarify the outstanding payment.');

        $this->actingAs($staff)->patch(route('bank-reconciliation.discrepancies.update', [$period, $discrepancy]), [
            'type' => 'outstanding_check', 'classification' => 'timing_difference', 'amount' => 4321,
            'explanation' => 'Corrected Staff explanation with the requested payment details.',
            'evidence_reference' => 'CORRECTED-EVIDENCE', 'resolution_status' => 'unresolved', 'carry_forward' => 1,
        ])->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id, 'section' => 'discrepancies']));

        $saved = $discrepancy->fresh();
        $this->assertSame('pending', $saved->admin_review_status);
        $this->assertNull($saved->admin_reviewed_by);
        $this->assertNull($saved->admin_reviewed_at);
        $this->assertNull($saved->admin_review_note);
        $this->assertSame('Corrected Staff explanation with the requested payment details.', $saved->explanation);
        $this->assertSame('CORRECTED-EVIDENCE', $saved->evidence_reference);

        $event = \App\Models\SecurityActivityEvent::query()
            ->where('action', 'bank_reconciliation_discrepancy_updated')
            ->where('actor_id', $staff->id)
            ->latest('id')->firstOrFail();
        $this->assertSame('correction_requested', $event->metadata['resubmitted_from']);
        $this->assertSame('Attach the correct LANDBANK advice and clarify the outstanding payment.', $event->metadata['previous_admin_review_note']);

        $this->actingAs($admin)->get(route('bank-reconciliation.discrepancies.pending'))
            ->assertOk()
            ->assertSee('CORRECTION-RESUBMIT-001')
            ->assertSee(route('bank-reconciliation.discrepancies.pending.show', $saved), false);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.review', [$period, $saved, 'accepted']))
            ->assertForbidden();
        $this->assertSame('pending', $saved->fresh()->admin_review_status);
    }

    public function test_staff_cannot_review_a_discrepancy(): void
    {
        $staff = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'opening_balance' => 10000,
            'prepared_by' => $staff->id,
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id,
            'reported_by' => $staff->id,
            'type' => 'bank_charge',
            'classification' => 'accounting_adjustment',
            'amount' => 50,
            'explanation' => 'Needs review.',
            'resolution_status' => 'unresolved',
        ]);

        $this->actingAs($staff)
            ->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']))
            ->assertForbidden();
    }

    public function test_staff_can_report_an_unmatched_incoming_system_record_and_cannot_duplicate_it(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = $this->reconciliationPeriod($staff);
        $contribution = $this->electronicContribution([
            'reference_number' => 'SYSTEM-UNMATCHED-001',
            'amount' => 2450,
            'received_at' => $period->period_start->copy()->addDays(5),
        ]);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('SYSTEM-UNMATCHED-001')
            ->assertSee('Report Unmatched Record')
            ->assertSee('data-unmatched-record-form', false)
            ->assertSee('openUnmatchedRecordModal(item, boardType)', false);

        $payload = [
            'type' => 'deposit_in_transit',
            'classification' => 'timing_difference',
            'amount' => 2450,
            'explanation' => 'The verified donation has not appeared on the LANDBANK statement.',
            'evidence_reference' => 'SYSTEM-UNMATCHED-EVIDENCE-001',
            'system_record_type' => 'contribution',
            'system_record_id' => $contribution->id,
            'resolution_status' => 'unresolved',
            'carry_forward' => 1,
        ];

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), $payload)
            ->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id]));
        $this->assertDatabaseHas('reconciliation_discrepancies', [
            'bank_reconciliation_id' => $period->id,
            'system_record_type' => 'contribution',
            'system_record_id' => $contribution->id,
            'reported_by' => $staff->id,
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()
            ->where('system_record_type', 'contribution')
            ->where('system_record_id', $contribution->id)
            ->firstOrFail();
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('The verified donation has not appeared on the LANDBANK statement.')
            ->assertSee('Pending Review')
            ->assertSee('"reference":"SYSTEM-UNMATCHED-001","amount":2450,"status":"verified","needsMatching":false', false);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), $payload)
            ->assertSessionHasErrors('source');
        $this->assertSame(1, ReconciliationDiscrepancy::query()
            ->where('bank_reconciliation_id', $period->id)
            ->where('system_record_type', 'contribution')
            ->where('system_record_id', $contribution->id)
            ->count());

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']))
            ->assertRedirect();
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertSee('Accepted')
            ->assertSee('"reference":"SYSTEM-UNMATCHED-001","amount":2450,"status":"verified","needsMatching":false', false);

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'correction_requested']), [
            'note' => 'Please correct the report or complete the match.',
        ])->assertRedirect();
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertSee('Correction Required')
            ->assertSee('"reference":"SYSTEM-UNMATCHED-001","amount":2450,"status":"verified","needsMatching":false', false);

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'accepted']))
            ->assertRedirect();
        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.resolve', [$period, $discrepancy]), [
            'resolution_explanation' => 'Staff verified the supporting record; it remains available for later bank matching.',
        ])->assertRedirect();
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertSee('Resolved')
            ->assertSee('"reference":"SYSTEM-UNMATCHED-001","amount":2450,"status":"verified","needsMatching":false', false);
        $this->assertNull($contribution->fresh()->ledgerEntry);
    }

    public function test_staff_can_report_an_unmatched_outgoing_system_record_and_cannot_duplicate_it(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $period = $this->reconciliationPeriod($staff);
        $disbursement = $this->cashDisbursement([
            'purpose' => 'Unmatched medical assistance payout',
            'recipient' => 'Outgoing Test Recipient',
            'amount' => 3675,
            'requested_date' => $period->period_start->copy()->addDays(7),
        ]);
        $disbursement->payment()->update([
            'payment_date' => $period->period_start->copy()->addDays(8),
            'reference_number' => 'SYSTEM-OUTGOING-001',
        ]);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('Unmatched medical assistance payout')
            ->assertSee('SYSTEM-OUTGOING-001')
            ->assertSee('Report Unmatched Record')
            ->assertSee("openUnmatchedRecordModal(item, boardType)", false)
            ->assertSee("direction === 'withdrawal' ? 'cash_disbursement' : 'contribution'", false);

        $payload = [
            'type' => 'outstanding_check',
            'classification' => 'timing_difference',
            'amount' => 3675,
            'explanation' => 'The paid Fund Request has not appeared as a LANDBANK withdrawal.',
            'evidence_reference' => 'SYSTEM-OUTGOING-EVIDENCE-001',
            'system_record_type' => 'cash_disbursement',
            'system_record_id' => $disbursement->id,
            'resolution_status' => 'unresolved',
            'carry_forward' => 1,
        ];

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), $payload)
            ->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id]));
        $this->assertDatabaseHas('reconciliation_discrepancies', [
            'bank_reconciliation_id' => $period->id,
            'system_record_type' => 'cash_disbursement',
            'system_record_id' => $disbursement->id,
            'reported_by' => $staff->id,
            'admin_review_status' => 'pending',
            'resolution_status' => 'unresolved',
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()
            ->where('system_record_type', 'cash_disbursement')
            ->where('system_record_id', $disbursement->id)
            ->firstOrFail();

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('The paid Fund Request has not appeared as a LANDBANK withdrawal.')
            ->assertSee('Pending Review')
            ->assertSee('"reference":"SYSTEM-OUTGOING-001","amount":3675,"status":"approved","needsMatching":false', false);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.store', $period), $payload)
            ->assertSessionHasErrors('source');
        $this->assertSame(1, ReconciliationDiscrepancy::query()
            ->where('bank_reconciliation_id', $period->id)
            ->where('system_record_type', 'cash_disbursement')
            ->where('system_record_id', $disbursement->id)
            ->count());

        $this->actingAs($admin)->post(route('bank-reconciliation.discrepancies.review', [$period, $discrepancy, 'correction_requested']), [
            'note' => 'Please correct the report or match the payment.',
        ])->assertRedirect();
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertSee('Correction Required')
            ->assertSee('"reference":"SYSTEM-OUTGOING-001","amount":3675,"status":"approved","needsMatching":false', false);

        $this->assertNull($disbursement->fresh()->withdrawalMatch);
        $this->assertSame('approved', $disbursement->fresh()->status);
    }

    public function test_staff_can_resolve_an_admin_accepted_discrepancy_with_evidence(): void
    {
        $staff = $this->userWithRole('staff');
        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01', 'period_end' => '2026-09-30', 'opening_balance' => 10000, 'prepared_by' => $staff->id,
        ]);
        $discrepancy = ReconciliationDiscrepancy::query()->create([
            'bank_reconciliation_id' => $period->id, 'reported_by' => $staff->id, 'type' => 'bank_charge',
            'classification' => 'accounting_adjustment', 'amount' => 50, 'explanation' => 'Original explanation.',
            'resolution_status' => 'unresolved', 'admin_review_status' => 'accepted',
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.discrepancies.resolve', [$period, $discrepancy]), [
            'resolution_explanation' => 'Verified the bank advice and documented the correction.',
            'resolution_evidence' => UploadedFile::fake()->create('bank-advice.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $saved = $discrepancy->fresh();
        $this->assertSame('resolved', $saved->resolution_status);
        $this->assertSame('Verified the bank advice and documented the correction.', $saved->resolution_explanation);
        $this->assertSame($staff->id, $saved->resolved_by);
        $this->assertNotNull($saved->resolved_at);
        $this->assertNotNull($saved->resolution_evidence_path);
        $this->assertSame('accepted', $saved->admin_review_status);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'bank_reconciliation_discrepancy_resolved', 'actor_id' => $staff->id]);
        $this->actingAs($staff)->get(route('bank-reconciliation.index', ['period_id' => $period->id]))
            ->assertOk()->assertSee('Verified the bank advice and documented the correction.');
    }

    public function test_landbank_check_payment_can_be_explicitly_matched_and_finalized(): void
    {
        $staff = $this->userWithRole('staff');
        $check = $this->cashDisbursement(['amount' => 1250]);
        $check->payment()->update([
            'payment_method' => 'check',
            'reference_number' => 'CHK-1001',
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);
        $this->assertTrue(CashDisbursement::query()->eligibleForWithdrawalMatching()->whereKey($check->id)->exists());
        $withdrawal = $this->withdrawalEntry([
            'amount' => 1250,
            'reference_number' => 'CHK 1001',
            'transaction_date' => '2026-09-13',
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.withdrawals.reconcile', $withdrawal), [
            'disbursement_ids' => [$check->id],
            'finalize' => 1,
        ])->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));

        $this->assertDatabaseHas('bank_ledger_entries', ['id' => $withdrawal->id, 'status' => 'reconciled']);
        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $check->id,
        ]);
    }

    public function test_check_payment_reference_mismatch_stays_unreconciled(): void
    {
        $staff = $this->userWithRole('staff');
        $check = $this->cashDisbursement(['amount' => 1250]);
        $check->payment()->update([
            'payment_method' => 'check',
            'reference_number' => 'CHK-1001',
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);
        $withdrawal = $this->withdrawalEntry([
            'amount' => 1250,
            'reference_number' => 'CHK-9999',
            'transaction_date' => '2026-09-13',
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.withdrawals.reconcile', $withdrawal), [
            'disbursement_ids' => [$check->id],
            'finalize' => 1,
        ])->assertSessionHasErrors('disbursement_ids');

        $this->assertDatabaseHas('bank_ledger_entries', ['id' => $withdrawal->id, 'status' => 'unreconciled']);
        $this->assertDatabaseMissing('bank_withdrawal_disbursement_matches', [
            'bank_ledger_entry_id' => $withdrawal->id,
            'cash_disbursement_id' => $check->id,
        ]);
    }

    public function test_check_payments_are_included_in_financial_ledger_outflow(): void
    {
        $staff = $this->userWithRole('staff');
        $check = $this->cashDisbursement(['amount' => 1250, 'requested_date' => '2026-09-12']);
        $check->payment()->update([
            'payment_method' => 'check',
            'reference_number' => 'CHK-1002',
            'payment_date' => '2026-09-12',
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);

        $period = app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => '2026-09-01',
            'period_end' => '2026-09-30',
            'opening_balance' => 10000,
            'bank_ending_balance' => 8750,
            'prepared_by' => $staff->id,
        ]);

        $this->assertSame(1250.0, (float) $period->fresh()->financial_ledger_cash_out);
    }

    private function ledgerEntry(array $overrides = []): BankLedgerEntry
    {
        return BankLedgerEntry::query()->create(array_merge([
            'statement_id' => 'bt_'.random_int(1000, 9999),
            'description' => 'BDO OVER THE COUNTER ICTSI FND',
            'reference_number' => 'BDO-TRF-'.random_int(10000, 99999),
            'amount' => 1000,
            'transaction_date' => now()->toDateString(),
            'payment_method' => 'bank_transfer',
            'status' => 'unmatched',
        ], $overrides));
    }

    private function reconciliationPeriod(?User $preparer = null): \App\Models\BankReconciliation
    {
        return app(\App\Services\BankReconciliation\ReconciliationPeriodService::class)->create([
            'period_start' => now()->startOfMonth()->toDateString(),
            'period_end' => now()->endOfMonth()->toDateString(),
            'opening_balance' => 0,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'prepared_by' => $preparer?->id,
        ]);
    }

    private function withdrawalEntry(array $overrides = []): BankLedgerEntry
    {
        return $this->ledgerEntry(array_merge([
            'statement_id' => 'wd_'.random_int(1000, 9999),
            'description' => 'Bank withdrawal',
            'reference_number' => 'WD-'.random_int(10000, 99999),
            'amount' => 1000,
            'transaction_type' => 'withdrawal',
            'status' => 'unreconciled',
        ], $overrides));
    }

    private function cashDisbursement(array $overrides = []): CashDisbursement
    {
        $requester = $this->userWithRole('staff');
        $approver = $this->userWithRole('admin');

        $disbursement = CashDisbursement::query()->create(array_merge([
            'amount' => 1000,
            'purpose' => 'Approved cash assistance',
            'recipient' => 'Barangay Resident',
            'requested_date' => '2026-09-12',
            'requested_by' => $requester->id,
            'status' => 'approved',
            'approved_by' => $approver->id,
            'approved_at' => now(),
        ], $overrides));

        if ($disbursement->status === 'approved' && $disbursement->voided_at === null) {
            $disbursement->payment()->create([
                'payment_date' => $disbursement->requested_date?->toDateString() ?? now()->toDateString(),
                'amount' => $disbursement->amount,
                'payment_method' => 'bank_transfer',
                'reference_number' => 'PAY-'.random_int(10000, 99999),
                'released_by' => $requester->id,
                'released_at' => now(),
            ]);
        }

        return $disbursement;
    }

    private function electronicContribution(array $overrides = []): Contribution
    {
        $donor = Donor::query()->create([
            'donor_type' => 'individual',
            'full_name' => 'Enrique Razon',
            'address' => 'Brgy. San Jose',
            'contact_number' => '09171234567',
            'email' => 'donor'.random_int(1, 100000).'@example.com',
            'status' => config('donors.defaults.status'),
        ]);

        return Contribution::query()->create(array_merge([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 1000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'BDO-TRF-'.random_int(10000, 99999),
            'received_at' => now(),
        ], $overrides));
    }

    private function userWithRole(string $role): User
    {
        $roleModel = Role::query()->firstOrCreate(
            ['name' => $role],
            config("auth_defaults.roles.{$role}"),
        );

        return User::factory()->create(['role_id' => $roleModel->id]);
    }
}
