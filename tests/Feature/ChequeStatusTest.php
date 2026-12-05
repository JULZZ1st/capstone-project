<?php

namespace Tests\Feature;

use App\Models\CashDisbursement;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ChequeStatusTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_update_source_cheque_status_without_creating_accounting_postings(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Cheque Donor', 'address' => 'Address', 'contact_number' => '09170000000', 'email' => 'cheque@example.test', 'status' => 'active']);
        $incoming = Contribution::query()->create(['donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 1000, 'payment_method' => 'check', 'check_number' => 'IN-001', 'check_date' => '2026-11-10', 'received_at' => '2026-11-10 09:00:00']);
        $disbursement = CashDisbursement::query()->create(['amount' => 500, 'purpose' => 'Cheque expense', 'requested_by' => $staff->id, 'approved_by' => $staff->id, 'approved_at' => '2026-11-10 09:00:00', 'status' => 'approved']);
        $outgoing = $disbursement->payment()->create(['payment_date' => '2026-11-10', 'amount' => 500, 'payment_method' => 'check', 'reference_number' => 'OUT-001', 'released_by' => $staff->id, 'released_at' => now()]);

        $this->actingAs($staff)->get(route('bank-reconciliation.cheques.outgoing.edit', $outgoing))->assertOk()->assertSee('Back to Bank Transactions');
        $this->actingAs($staff)->post(route('bank-reconciliation.cheques.incoming.status', $incoming), ['status' => 'Pending Clearance', 'status_date' => '2026-11-11', 'status_reference' => 'BANK-ADVICE-001', 'explanation' => 'Bank advice confirms the cheque is not yet cleared.'])->assertRedirect(route('bank-reconciliation.index').'#cheques');
        $this->actingAs($staff)->post(route('bank-reconciliation.cheques.outgoing.status', $outgoing), ['status' => 'Pending Clearance', 'status_date' => '2026-11-11', 'status_reference' => 'BANK-ADVICE-002', 'explanation' => 'Issued cheque remains outstanding.'])->assertRedirect(route('bank-reconciliation.index').'#cheques');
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
