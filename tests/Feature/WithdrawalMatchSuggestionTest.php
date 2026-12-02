<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\CashDisbursement;
use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Services\BankReconciliation\WithdrawalMatchSuggestionFinder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class WithdrawalMatchSuggestionTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_amount_reference_recipient_and_date_are_suggested_without_reconciling(): void
    {
        $user = User::factory()->create();
        $request = $this->approvedRequest($user, ['amount' => 1250, 'recipient' => 'Community Pharmacy', 'purpose' => 'Medicine supplies']);
        $request->payment()->create(['payment_date' => '2026-11-10', 'amount' => 1250, 'payment_method' => 'bank_transfer', 'reference_number' => 'DV-1250', 'released_by' => $user->id, 'released_at' => '2026-11-10 10:00:00']);
        $entry = $this->withdrawal(['amount' => 1250, 'transaction_date' => '2026-11-10', 'description' => 'Payment Community Pharmacy Medicine supplies', 'reference_number' => 'DV-1250']);

        $suggestions = app(WithdrawalMatchSuggestionFinder::class)->suggest($entry, CashDisbursement::query()->eligibleForWithdrawalMatching()->with('payment')->get());

        $this->assertCount(1, $suggestions);
        $this->assertContains('Exact amount matches', $suggestions->first()['reasons']);
        $this->assertSame('unreconciled', $entry->fresh()->status);
    }

    public function test_service_charges_and_rejected_pairs_are_not_suggested(): void
    {
        $user = User::factory()->create();
        $request = $this->approvedRequest($user, ['amount' => 25, 'purpose' => 'Office supplies']);
        $request->payment()->create(['payment_date' => '2026-11-10', 'amount' => 25, 'payment_method' => 'bank_transfer', 'reference_number' => 'REQ-25', 'released_by' => $user->id, 'released_at' => '2026-11-10 10:00:00']);
        $fee = $this->withdrawal(['amount' => 25, 'description' => 'LANDBANK service charge', 'payment_method' => 'service_charge']);

        $finder = app(WithdrawalMatchSuggestionFinder::class);
        $candidates = CashDisbursement::query()->eligibleForWithdrawalMatching()->with('payment')->get();
        $this->assertCount(0, $finder->suggest($fee, $candidates));

        $entry = $this->withdrawal(['amount' => 25, 'description' => 'Office supplies', 'reference_number' => 'REQ-25']);
        \App\Models\BankMatchSuggestion::query()->create(['bank_ledger_entry_id' => $entry->id, 'cash_disbursement_id' => $request->id, 'status' => 'rejected']);
        $this->assertCount(0, $finder->suggest($entry, $candidates));
    }

    public function test_equal_candidates_are_presented_as_ambiguous_suggestions(): void
    {
        $user = User::factory()->create();
        $first = $this->approvedRequest($user, ['amount' => 500, 'purpose' => 'Relief supplies']);
        $second = $this->approvedRequest($user, ['amount' => 500, 'purpose' => 'Relief supplies']);
        foreach ([$first, $second] as $request) {
            $request->payment()->create(['payment_date' => '2026-11-10', 'amount' => 500, 'payment_method' => 'bank_transfer', 'reference_number' => 'RELIEF-'.$request->id, 'released_by' => $user->id, 'released_at' => '2026-11-10 10:00:00']);
        }
        $entry = $this->withdrawal(['amount' => 500, 'description' => 'Relief supplies']);
        $candidates = CashDisbursement::query()->eligibleForWithdrawalMatching()->with('payment')->get();

        $this->assertCount(2, app(WithdrawalMatchSuggestionFinder::class)->suggest($entry, $candidates));
    }

    public function test_confirm_requires_exact_one_to_many_total_and_records_audit_event(): void
    {
        $admin = $this->admin();
        $first = $this->approvedRequest($admin, ['amount' => 400, 'purpose' => 'Relief goods']);
        $second = $this->approvedRequest($admin, ['amount' => 600, 'purpose' => 'Relief goods']);
        foreach ([$first, $second] as $request) {
            $request->payment()->create(['payment_date' => '2026-11-10', 'amount' => $request->amount, 'payment_method' => 'bank_transfer', 'reference_number' => 'RELIEF-'.$request->id, 'released_by' => $admin->id, 'released_at' => '2026-11-10 10:00:00']);
        }
        $entry = $this->withdrawal(['amount' => 1000, 'description' => 'Relief goods payment']);

        $this->actingAs($admin)->post(route('bank-reconciliation.withdrawals.reconcile', $entry), ['disbursement_ids' => [$first->id], 'discrepancy_reason' => 'Not the full withdrawal amount'])->assertSessionHasErrors('finalize');
        $this->assertSame('unreconciled', $entry->fresh()->status);

        $this->actingAs($admin)->post(route('bank-reconciliation.withdrawals.reconcile', $entry), ['disbursement_ids' => [$first->id, $second->id]])->assertRedirect();
        $this->assertSame('reconciled', $entry->fresh()->status);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'bank_reconciliation_withdrawal_matched']);
    }

    public function test_rejecting_a_suggestion_keeps_the_bank_entry_unreconciled(): void
    {
        $admin = $this->admin();
        $request = $this->approvedRequest($admin, ['amount' => 100, 'purpose' => 'Supplies']);
        $request->payment()->create(['payment_date' => '2026-11-10', 'amount' => 100, 'payment_method' => 'bank_transfer', 'reference_number' => 'SUP-1', 'released_by' => $admin->id, 'released_at' => '2026-11-10 10:00:00']);
        $entry = $this->withdrawal(['amount' => 100, 'description' => 'Supplies', 'reference_number' => 'SUP-1']);

        $this->actingAs($admin)->post(route('bank-reconciliation.withdrawals.suggestions.reject', $entry), ['cash_disbursement_id' => $request->id])->assertRedirect();
        $this->assertSame('unreconciled', $entry->fresh()->status);
        $this->assertDatabaseHas('bank_match_suggestions', ['bank_ledger_entry_id' => $entry->id, 'cash_disbursement_id' => $request->id, 'status' => 'rejected']);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'bank_reconciliation_suggestion_rejected']);
    }

    public function test_rejected_suggestion_is_absent_from_the_refreshed_reconciliation_page(): void
    {
        $admin = $this->admin();
        $period = BankReconciliation::query()->create([
            'date' => '2026-11-30', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 201200, 'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'draft',
        ]);
        $request = $this->approvedRequest($admin, ['amount' => 100, 'purpose' => 'Supplies']);
        $request->payment()->create(['payment_date' => '2026-11-10', 'amount' => 100, 'payment_method' => 'bank_transfer', 'reference_number' => 'SUP-REFRESH-1', 'released_by' => $admin->id, 'released_at' => '2026-11-10 10:00:00', 'bank_account' => 'LANDBANK Barangay Operating Account']);
        $entry = $this->withdrawal(['amount' => 100, 'description' => 'Supplies', 'reference_number' => 'SUP-REFRESH-1', 'bank_account' => 'LANDBANK Barangay Operating Account']);

        $this->actingAs($admin)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('suggestion-confirm-form', false);

        $this->actingAs($admin)->post(route('bank-reconciliation.withdrawals.suggestions.reject', $entry), [
            'cash_disbursement_id' => $request->id,
            'suggestion_withdrawal_id' => $entry->id,
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertDontSee('suggestion-confirm-form', false)
            ->assertSee('No eligible suggested matches are available.');
    }

    public function test_confirmed_suggestion_reconciles_the_withdrawal_and_removes_it_after_refresh(): void
    {
        $admin = $this->admin();
        $period = BankReconciliation::query()->create([
            'date' => '2026-11-30', 'period_start' => '2026-11-01', 'period_end' => '2026-11-30',
            'opening_balance' => 201200, 'bank_account' => 'LANDBANK Barangay Operating Account', 'status' => 'draft',
        ]);
        $request = $this->approvedRequest($admin, ['amount' => 100, 'purpose' => 'Supplies']);
        $request->payment()->create(['payment_date' => '2026-11-10', 'amount' => 100, 'payment_method' => 'bank_transfer', 'reference_number' => 'SUP-CONFIRM-1', 'released_by' => $admin->id, 'released_at' => '2026-11-10 10:00:00', 'bank_account' => 'LANDBANK Barangay Operating Account']);
        $entry = $this->withdrawal(['amount' => 100, 'description' => 'Supplies', 'reference_number' => 'SUP-CONFIRM-1', 'bank_account' => 'LANDBANK Barangay Operating Account']);

        $this->actingAs($admin)->post(route('bank-reconciliation.withdrawals.reconcile', $entry), [
            'disbursement_ids' => [$request->id],
            'suggestion_withdrawal_id' => $entry->id,
        ])->assertRedirect();

        $this->assertDatabaseHas('bank_ledger_entries', ['id' => $entry->id, 'status' => 'reconciled']);
        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', ['bank_ledger_entry_id' => $entry->id, 'cash_disbursement_id' => $request->id]);
        $this->actingAs($admin)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertDontSee('suggestion-confirm-form', false);
    }

    private function admin(): User
    {
        $role = Role::query()->firstOrCreate(['name' => 'admin'], ['display_name' => 'Admin', 'description' => 'Admin']);
        return User::factory()->create(['role_id' => $role->id]);
    }

    private function approvedRequest(User $user, array $attributes): CashDisbursement
    {
        return CashDisbursement::query()->create(array_merge([
            'amount' => 100, 'purpose' => 'Supplies', 'recipient' => 'Community Pharmacy',
            'requested_by' => $user->id, 'approved_by' => $user->id,
            'approved_at' => '2026-11-09', 'status' => 'approved',
        ], $attributes));
    }

    private function withdrawal(array $attributes): BankLedgerEntry
    {
        return BankLedgerEntry::query()->create(array_merge([
            'statement_id' => 'test-'.uniqid(), 'description' => 'Bank payment', 'amount' => 100,
            'transaction_date' => '2026-11-10', 'transaction_type' => 'withdrawal', 'status' => 'unreconciled',
        ], $attributes));
    }
}
