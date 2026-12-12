<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\CashbookBankDeposit;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class BankTransactionPagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_staff_can_open_dedicated_deposit_and_withdrawal_pages_with_server_filters(): void
    {
        $staff = $this->userWithRole('staff');
        $this->ledgerEntry(['statement_id' => 'DEP-PAGE-001', 'reference_number' => 'DEP-PAGE-001', 'description' => 'Donation deposit', 'transaction_date' => '2026-12-01', 'amount' => 1250, 'transaction_type' => 'deposit', 'status' => 'reconciled']);
        $this->ledgerEntry(['statement_id' => 'WD-PAGE-001', 'reference_number' => 'WD-PAGE-001', 'description' => 'Relief withdrawal', 'transaction_date' => '2026-12-02', 'amount' => 400, 'transaction_type' => 'withdrawal', 'status' => 'unreconciled']);

        $this->actingAs($staff)->get(route('bank-reconciliation.deposits', ['search' => 'Donation']))
            ->assertOk()->assertSee('Deposits')->assertSee('Total Deposits')->assertSee('Donation deposit')->assertSee('DEP-PAGE-001')->assertDontSee('Relief withdrawal')->assertDontSee('>Apply<')->assertSee('data-bank-auto-filter', false);
        $this->actingAs($staff)->get(route('bank-reconciliation.withdrawals', ['status' => 'For review']))
            ->assertOk()->assertSee('Withdrawals')->assertSee('Total Withdrawals')->assertSee('Relief withdrawal')->assertSee('WD-PAGE-001')->assertDontSee('Donation deposit')->assertDontSee('>Apply<')->assertSee('data-bank-auto-filter', false);
    }

    public function test_bank_transaction_navigation_routes_are_available_to_admin_and_staff(): void
    {
        foreach (['staff', 'admin'] as $role) {
            $user = $this->userWithRole($role);
            foreach (['deposits', 'withdrawals', 'cheques', 'reconciliation'] as $route) {
                $this->actingAs($user)->get(route('bank-reconciliation.'.$route))->assertOk();
            }
        }
    }

    public function test_legacy_tab_navigation_redirects_to_the_dedicated_pages(): void
    {
        $staff = $this->userWithRole('staff');
        foreach ([
            'deposits' => 'bank-reconciliation.deposits',
            'outgoing' => 'bank-reconciliation.withdrawals',
            'cheques' => 'bank-reconciliation.cheques',
            'reconciliation' => 'bank-reconciliation.reconciliation',
        ] as $tab => $routeName) {
            $this->actingAs($staff)->get(route('bank-reconciliation.index', ['tab' => $tab]))
                ->assertRedirect(route($routeName));
        }
    }

    public function test_cheque_tracker_uses_server_pagination_and_all_applicable_filters(): void
    {
        $staff = $this->userWithRole('staff');
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Pagination Donor', 'address' => 'Address', 'contact_number' => '09170000009', 'email' => 'pagination@example.test', 'status' => 'active']);
        for ($index = 1; $index <= 6; $index++) {
            Contribution::query()->create([
                'donor_id' => $donor->id,
                'created_by' => $staff->id,
                'type' => 'cash',
                'status' => 'verified',
                'amount' => 100 + $index,
                'payment_method' => 'pdc',
                'check_number' => 'PDC-PAGE-00'.$index,
                'check_date' => '2026-12-0'.$index,
                'received_at' => '2026-12-0'.$index.' 09:00:00',
                'instrument_type' => 'pdc',
                'maturity_date' => '2026-12-20',
            ]);
        }

        $this->actingAs($staff)->get(route('bank-reconciliation.cheques', [
            'page' => 2, 'instrument_type' => 'pdc', 'direction' => 'Incoming', 'status' => 'Received', 'search' => 'PDC-PAGE',
        ]))->assertOk()
            ->assertSee('Showing 6–6 of 6 records')
            ->assertSee('PDC-PAGE-001');
    }

    public function test_cheque_tracker_renders_persisted_pdc_classification_and_maturity_without_schedule_cards(): void
    {
        $staff = $this->userWithRole('staff');
        $donor = Donor::query()->create(['donor_type' => 'individual', 'full_name' => 'Rendered PDC Donor', 'address' => 'Address', 'contact_number' => '09170000010', 'email' => 'rendered-pdc@example.test', 'status' => 'active']);
        Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified', 'amount' => 2750,
            'payment_method' => 'check', 'instrument_type' => 'pdc', 'maturity_date' => '2026-12-20', 'check_number' => 'PDC-RENDER-001',
            'check_date' => '2026-12-05', 'received_at' => '2026-12-05 09:00:00',
        ]);

        $this->actingAs($staff)->get(route('bank-reconciliation.cheques'))
            ->assertOk()
            ->assertSee('Post-Dated Cheque (PDC)')
            ->assertSee('2026-12-20')
            ->assertDontSee('Instrument Schedule');
    }

    public function test_manual_withdrawal_stores_slip_audits_it_and_exposes_authorized_details_download(): void
    {
        Storage::fake('local');
        $staff = $this->userWithRole('staff');
        $slip = UploadedFile::fake()->create('withdrawal-slip.pdf', 20, 'application/pdf');

        $this->actingAs($staff)->post(route('bank-reconciliation.withdrawals.store'), [
            'transaction_date' => '2026-12-05',
            'reference_number' => 'WD-SLIP-001',
            'description' => 'Manual withdrawal with supporting slip',
            'amount' => 850.50,
            'supporting_document' => $slip,
        ])->assertRedirect(route('bank-reconciliation.index', ['tab' => 'outgoing']));

        $entry = BankLedgerEntry::query()->where('reference_number', 'WD-SLIP-001')->firstOrFail();
        $this->assertSame('withdrawal', $entry->transaction_type);
        $this->assertSame('withdrawal-slip.pdf', $entry->supporting_document_original_name);
        Storage::disk('local')->assertExists($entry->supporting_document_path);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'bank_withdrawal_recorded', 'actor_id' => $staff->id]);

        $this->actingAs($staff)->get(route('bank-reconciliation.withdrawals.show', $entry))
            ->assertOk()
            ->assertSee('withdrawal-slip.pdf')
            ->assertSee(route('bank-reconciliation.withdrawals.document', $entry), false);
        $this->actingAs($staff)->get(route('bank-reconciliation.withdrawals.document', [$entry, 'download' => 1]))
            ->assertDownload('withdrawal-slip.pdf');
    }

    public function test_manual_withdrawal_rejects_invalid_slip_without_creating_a_financial_record(): void
    {
        $admin = $this->userWithRole('admin');

        $this->actingAs($admin)->post(route('bank-reconciliation.withdrawals.store'), [
            'transaction_date' => '2026-12-05',
            'reference_number' => 'WD-SLIP-INVALID',
            'description' => 'Invalid document',
            'amount' => 100,
            'supporting_document' => UploadedFile::fake()->create('not-a-slip.txt', 2, 'text/plain'),
        ])->assertSessionHasErrors('supporting_document');

        $this->assertDatabaseMissing('bank_ledger_entries', ['reference_number' => 'WD-SLIP-INVALID']);
    }

    public function test_deposit_supporting_document_uses_original_filename_in_the_page_and_download(): void
    {
        Storage::fake('public');
        $staff = $this->userWithRole('staff');
        $donor = Donor::query()->create([
            'donor_type' => 'individual', 'full_name' => 'Deposit Slip Donor', 'address' => 'Address',
            'contact_number' => '09170000011', 'email' => 'deposit-slip@example.test', 'status' => 'active',
        ]);
        $contribution = Contribution::query()->create([
            'donor_id' => $donor->id, 'created_by' => $staff->id, 'type' => 'cash', 'status' => 'verified',
            'amount' => 1500, 'payment_method' => 'cash', 'reference_number' => 'DON-SLIP-001',
            'received_at' => '2026-12-05 09:00:00',
        ]);
        $file = UploadedFile::fake()->create('landbank_deposit_slips_demo.pdf', 20, 'application/pdf');

        $this->actingAs($staff)->post(route('cashbook.bank-deposits.store'), [
            'year' => 2026, 'month' => 12, 'deposit_date' => '2026-12-06', 'amount' => 750,
            'reference_number' => 'DEP-SLIP-001', 'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'source_contribution_id' => $contribution->id, 'supporting_document' => $file,
        ])->assertRedirect();

        $deposit = CashbookBankDeposit::query()->where('reference_number', 'DEP-SLIP-001')->firstOrFail();
        $this->assertSame('landbank_deposit_slips_demo.pdf', $deposit->supporting_document_original_name);
        Storage::disk('public')->assertExists($deposit->supporting_document_path);

        $this->actingAs($staff)->get(route('bank-reconciliation.deposits'))
            ->assertOk()
            ->assertSee('landbank_deposit_slips_demo.pdf')
            ->assertDontSee(basename($deposit->supporting_document_path))
            ->assertDontSee('Update display name')
            ->assertDontSee('Download')
            ->assertSee(route('bank-reconciliation.deposits.document', $deposit), false);

        $this->actingAs($staff)->get(route('bank-reconciliation.deposits.document-name.edit', $deposit))
            ->assertOk()
            ->assertSee('Verify the uploaded document first')
            ->assertSee('Save display name');

        $this->actingAs($staff)->get(route('bank-reconciliation.deposits.document', [$deposit, 'download' => 1]))
            ->assertDownload('landbank_deposit_slips_demo.pdf');

        $this->actingAs($staff)->patch(route('bank-reconciliation.deposits.document-name.update', $deposit), [
            'original_name' => 'landbank_deposit_slips_demo.pdf',
        ])->assertRedirect();
        $this->assertDatabaseHas('cashbook_bank_deposits', [
            'id' => $deposit->id,
            'supporting_document_original_name' => 'landbank_deposit_slips_demo.pdf',
        ]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'cashbook_bank_deposit_document_name_updated',
            'actor_id' => $staff->id,
        ]);
    }

    private function ledgerEntry(array $overrides = []): BankLedgerEntry
    {
        return BankLedgerEntry::query()->create(array_merge([
            'statement_id' => 'page-'.random_int(1000, 9999), 'description' => 'Bank movement', 'reference_number' => 'REF-'.random_int(1000, 9999),
            'amount' => 1000, 'transaction_date' => '2026-12-01', 'payment_method' => 'bank_transfer', 'status' => 'unmatched',
        ], $overrides));
    }

    private function userWithRole(string $role): User
    {
        return User::factory()->create(['role_id' => Role::query()->firstOrCreate(['name' => $role], config("auth_defaults.roles.{$role}"))->id]);
    }
}
