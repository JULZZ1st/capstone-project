<?php

namespace Tests\Feature;

use App\Models\CashDisbursement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FundRequestAtomicityTest extends TestCase
{
    use RefreshDatabase;

    public function test_submitted_fund_request_cannot_be_edited(): void
    {
        [$staff, $fund] = $this->fund();
        $fund->update(['treasurer_certified_by' => $staff->id, 'treasurer_certified_at' => now()]);

        $this->actingAs($staff)->patch(route('disbursements.update', $fund), [
            'amount' => 2500, 'purpose' => 'Emergency supplies', 'recipient' => 'Community Pharmacy',
            'payee_address' => 'Poblacion', 'fund_source' => 'General Fund', 'requested_date' => '2026-11-01',
        ])->assertForbidden();

        $this->assertSame('1250.00', $fund->fresh()->amount);
        $this->assertNotNull($fund->fresh()->treasurer_certified_at);
    }

    private function fund(): array
    {
        $staff = User::factory()->create();

        return [$staff, CashDisbursement::create([
            'requested_by' => $staff->id, 'amount' => 1250, 'purpose' => 'Emergency supplies',
            'recipient' => 'Community Pharmacy', 'status' => 'pending',
        ])];
    }

    public function test_fund_requests_reject_fractional_cents_without_creating_a_record(): void
    {
        $this->actingAs(User::factory()->create())->postJson(route('disbursements.store'), [
            'amount' => '1250.001', 'purpose' => 'Emergency supplies', 'recipient' => 'Community Pharmacy',
            'payee_address' => 'Poblacion', 'fund_source' => 'General Fund', 'requested_date' => '2026-11-01',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('cash_disbursements', 0);
    }

    public function test_payments_reject_fractional_cents_without_recording_a_payment(): void
    {
        [$staff, $fund] = $this->fund();
        $fund->update(['status' => 'approved']);

        $this->actingAs($staff)->postJson(route('disbursements.payment.store', $fund), [
            'amount' => '1250.001', 'payment_date' => '2026-11-12', 'payment_method' => 'cash',
        ])->assertUnprocessable()->assertJsonValidationErrors('amount');

        $this->assertDatabaseCount('cash_disbursement_payments', 0);
    }

}
