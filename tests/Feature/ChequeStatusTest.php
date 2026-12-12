<?php

namespace Tests\Feature;

use App\Models\CashDisbursement;
use App\Models\BankLedgerEntry;
use App\Models\CashbookCertification;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use App\Services\BankReconciliation\UpdateChequeStatus;
use App\Services\BankReconciliation\ClearIncomingCheque;
use App\Services\Cashbook\CashbookService;
use App\Services\Reports\OperationalReportBuilder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChequeStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_pdc_instrument_and_maturity_are_persisted_and_early_clearance_is_rejected(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'PDC Donor', 'address' => 'Address', 'contact_number' => '09170000002', 'email' => 'pdc@example.test', 'status' => 'active']);
        $incoming = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1200,
            'payment_method' => 'check', 'instrument_type' => 'pdc', 'maturity_date' => '2026-12-15', 'check_number' => 'PDC-001',
            'check_date' => '2026-12-01', 'received_at' => '2026-12-01 09:00:00',
        ]);

        $this->assertDatabaseHas('contributions', ['id' => $incoming->id, 'instrument_type' => 'pdc']);
        $this->assertSame('2026-12-15', $incoming->fresh()->maturity_date?->toDateString());
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(UpdateChequeStatus::class)->incoming($incoming, [
            'status' => 'Deposited', 'status_date' => '2026-12-10', 'status_reference' => 'BANK-TOO-EARLY', 'explanation' => 'Attempt before maturity.',
        ], $staff);
    }

    public function test_clearing_incoming_cheque_creates_one_cashbook_bank_ledger_and_updates_available_cash(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Cleared Donor', 'address' => 'Address', 'contact_number' => '09170000003', 'email' => 'cleared@example.test', 'status' => 'active']);
        $incoming = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1500, 'payment_method' => 'check', 'instrument_type' => 'regular_cheque', 'check_number' => 'CLR-001', 'check_date' => '2026-12-01', 'received_at' => '2026-12-01 09:00:00', 'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0')]);
        $updater = app(UpdateChequeStatus::class);

        $updater->incoming($incoming, ['status' => 'Deposited', 'status_date' => '2026-12-02', 'status_reference' => 'DEP-001', 'explanation' => 'Deposit evidence recorded.'], $staff);
        $updater->incoming($incoming->fresh(), ['status' => 'Cleared', 'status_date' => '2026-12-03', 'status_reference' => 'CLR-REF-001', 'explanation' => 'Bank advice confirms clearance.'], $staff);

        $this->assertDatabaseCount('bank_ledger_entries', 1);
        $this->assertDatabaseHas('bank_ledger_entries', ['matched_contribution_id' => $incoming->id, 'transaction_type' => 'deposit', 'status' => 'reconciled']);
        $this->assertSame('2026-12-03', BankLedgerEntry::query()->firstOrFail()->transaction_date->toDateString());
        $report = app(CashbookService::class)->build(2026, 12, config('bank_reconciliation.bank_accounts.0'));
        $this->assertSame(1500.0, (float) $report['total_cash_in']);
        $this->assertSame('Cleared incoming cheque', $report['rows']->first()['source']);
        $bankReport = app(OperationalReportBuilder::class)->build('bank-transactions', 2026, 12);
        $this->assertSame(1500.0, (float) $bankReport['summary']['deposits']);
        $this->assertSame('Cleared', $bankReport['rows']->first()['status']);
    }

    public function test_repeated_clearance_linking_is_idempotent_and_reuses_an_existing_bank_deposit(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Linked Donor', 'address' => 'Address', 'contact_number' => '09170000004', 'email' => 'linked@example.test', 'status' => 'active']);
        $incoming = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1750, 'payment_method' => 'check', 'instrument_type' => 'regular_cheque', 'check_number' => 'LINK-001', 'check_date' => '2026-12-04', 'received_at' => '2026-12-04 09:00:00', 'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0')]);
        $existing = BankLedgerEntry::query()->create(['bank_account' => config('bank_reconciliation.bank_accounts.0'), 'statement_id' => 'STATEMENT-LINK-001', 'description' => 'Imported cheque clearance', 'reference_number' => 'LINK-001', 'amount' => 1750, 'transaction_date' => '2026-12-05', 'transaction_type' => 'deposit', 'status' => 'unmatched']);
        $incoming->forceFill(['cheque_status' => 'Cleared', 'cheque_status_date' => '2026-12-05'])->save();

        $service = app(ClearIncomingCheque::class);
        $data = ['status_date' => '2026-12-05', 'status_reference' => 'LINK-REF-001', 'explanation' => 'Existing bank deposit linked.'];
        $first = $service->handle($incoming->fresh(), $data, $staff);
        $second = $service->handle($incoming->fresh(), $data, $staff);

        $this->assertSame($existing->id, $first->id);
        $this->assertSame($existing->id, $second->id);
        $this->assertDatabaseCount('bank_ledger_entries', 1);
    }

    public function test_clearing_is_rejected_for_a_locked_cashbook_period_and_rolls_back_status(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Locked Donor', 'address' => 'Address', 'contact_number' => '09170000005', 'email' => 'locked@example.test', 'status' => 'active']);
        $incoming = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 900, 'payment_method' => 'check', 'instrument_type' => 'regular_cheque', 'check_number' => 'LOCK-001', 'check_date' => '2026-11-20', 'received_at' => '2026-11-20 09:00:00']);
        CashbookCertification::query()->create(['year' => 2026, 'month' => 11, 'status' => 'verified']);

        $this->expectException(\Illuminate\Validation\ValidationException::class);
        app(UpdateChequeStatus::class)->incoming($incoming, ['status' => 'Cleared', 'status_date' => '2026-11-25', 'status_reference' => 'LOCKED-001', 'explanation' => 'Should be rejected by the verified Cashbook.'], $staff);

        $this->assertDatabaseHas('contributions', ['id' => $incoming->id, 'cheque_status' => null]);
        $this->assertDatabaseCount('bank_ledger_entries', 0);
    }

    public function test_staff_can_update_source_cheque_status_without_creating_accounting_postings(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Cheque Donor', 'address' => 'Address', 'contact_number' => '09170000000', 'email' => 'cheque@example.test', 'status' => 'active']);
        $incoming = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1000, 'payment_method' => 'check', 'check_number' => 'IN-001', 'check_date' => '2026-11-10', 'received_at' => '2026-11-10 09:00:00']);
        $disbursement = CashDisbursement::query()->create(['amount' => 500, 'purpose' => 'Cheque expense', 'requested_by' => $staff->id, 'approved_by' => $staff->id, 'approved_at' => '2026-11-10 09:00:00', 'status' => 'approved']);
        $outgoing = $disbursement->payment()->create(['payment_date' => '2026-11-10', 'amount' => 500, 'payment_method' => 'check', 'reference_number' => 'OUT-001', 'released_by' => $staff->id, 'released_at' => now()]);

        $this->actingAs($staff)->get(route('bank-reconciliation.cheques.outgoing.edit', $outgoing))->assertOk()->assertSee('Back to Bank Transactions');
        $this->actingAs($staff)->post(route('bank-reconciliation.cheques.incoming.status', $incoming), ['status' => 'Pending Clearance', 'status_date' => '2026-11-11', 'status_reference' => 'BANK-ADVICE-001', 'explanation' => 'Bank advice confirms the cheque is not yet cleared.'])->assertRedirect(route('bank-reconciliation.cheques'));
        $this->actingAs($staff)->post(route('bank-reconciliation.cheques.outgoing.status', $outgoing), ['status' => 'Pending Clearance', 'status_date' => '2026-11-11', 'status_reference' => 'BANK-ADVICE-002', 'explanation' => 'Issued cheque remains outstanding.'])->assertRedirect(route('bank-reconciliation.cheques'));
        $this->actingAs($staff)->get(route('bank-reconciliation.cheques.outgoing.details', $outgoing))->assertOk()->assertSee('Status Transition History')->assertSee('Pending Clearance');

        $this->assertDatabaseHas('contributions', ['id' => $incoming->id, 'cheque_status' => 'Pending Clearance']);
        $this->assertDatabaseHas('cash_disbursement_payments', ['id' => $outgoing->id, 'cheque_status' => 'Pending Clearance']);
        $this->assertSame(2, SecurityActivityEvent::query()->where('action', 'cheque_status_updated')->count());
        $this->assertDatabaseCount('bank_ledger_entries', 0);
    }

    public function test_status_update_accepts_a_supported_document_and_rejects_invalid_transition(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Document Donor', 'address' => 'Address', 'contact_number' => '09170000001', 'email' => 'document@example.test', 'status' => 'active']);
        $incoming = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1000, 'payment_method' => 'check', 'check_number' => 'IN-DOC-001', 'check_date' => '2026-11-10', 'received_at' => '2026-11-10 09:00:00']);

        $this->actingAs($staff)->post(route('bank-reconciliation.cheques.incoming.status', $incoming), [
            'status' => 'Deposited', 'status_date' => '2026-11-11', 'status_reference' => 'DEPOSIT-001',
            'explanation' => 'Deposit slip attached.', 'supporting_document' => UploadedFile::fake()->create('deposit-slip.pdf', 20, 'application/pdf'),
        ])->assertRedirect();

        $incoming->refresh();
        Storage::disk('local')->assertExists($incoming->cheque_status_document_path);
        $this->assertSame('deposit-slip.pdf', $incoming->cheque_status_document_original_name);
        $this->actingAs($staff)->get(route('bank-reconciliation.cheques.incoming.details', $incoming))->assertOk()->assertSee('deposit-slip.pdf')->assertSee('Deposited');
        $this->actingAs($staff)->get(route('bank-reconciliation.cheques.incoming.document', $incoming))->assertOk();

        $this->actingAs($staff)->post(route('bank-reconciliation.cheques.incoming.status', $incoming), [
            'status' => 'Issued', 'status_date' => '2026-11-12', 'status_reference' => 'INVALID', 'explanation' => 'Invalid direction.',
        ])->assertSessionHasErrors('status');
    }
}
