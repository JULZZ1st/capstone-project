<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScannedBankStatementTest extends TestCase
{
    use RefreshDatabase;

    public function test_scanned_pdf_is_stored_and_not_parsed_as_transactions(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);

        $response = $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'opening_balance' => 25000,
            'bank_ending_balance' => 24500,
            'opening_balance_explanation' => 'Opening balance from the scanned LandBank statement.',
            'statement_source' => 'scanned',
            'statement' => UploadedFile::fake()->create('landbank-november.pdf', 20, 'application/pdf'),
        ]);

        $period = BankReconciliation::query()->latest('id')->firstOrFail();
        $response->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id]));
        $this->assertSame('scanned', $period->statement_source);
        $this->assertNotNull($period->statement_document_path);
        $this->assertSame(0, BankLedgerEntry::query()->count());
        Storage::disk('local')->assertExists($period->statement_document_path);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.statement-document', $period))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline');

        $this->actingAs($staff)->post(route('bank-reconciliation.periods.statement-transactions.store', $period), [
            'statement_id' => 'MANUAL-SCAN-001',
            'transaction_date' => '2026-11-15',
            'transaction_type' => 'deposit',
            'description' => 'Manual deposit from scanned statement',
            'reference_number' => 'SCAN-DEP-001',
            'amount' => 1250,
        ])->assertRedirect();

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'MANUAL-SCAN-001',
            'status' => 'unmatched',
            'amount' => 1250,
        ]);
    }

    public function test_legacy_xls_is_rejected_with_conversion_guidance(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);

        $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'opening_balance' => 25000,
            'bank_ending_balance' => 24500,
            'opening_balance_explanation' => 'Opening balance for validation test.',
            'statement_source' => 'digital',
            'statement' => UploadedFile::fake()->create('legacy.xls', 20, 'application/vnd.ms-excel'),
        ])->assertSessionHasErrors('statement');

        $this->assertStringContainsString('Convert', session('errors')->get('statement')[0]);
        $this->assertSame(0, BankReconciliation::query()->count());
    }

    public function test_digital_csv_ending_balance_is_carried_into_the_period_when_consistent(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $csv = "statement_id,description,amount,transaction_date,transaction_type,ending_balance\nCSV-001,Deposit,1000,2026-11-05,deposit,24600\nCSV-002,Fee,50,2026-11-06,withdrawal,24600\n";

        $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 11,
            'period_year' => 2026,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'opening_balance' => 23650,
            'opening_balance_explanation' => 'Opening balance for digital statement test.',
            'statement_source' => 'digital',
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ])->assertRedirect();

        $period = BankReconciliation::query()->latest('id')->firstOrFail();
        $this->assertDatabaseHas('bank_reconciliations', [
            'id' => $period->id,
            'bank_ending_balance' => 24600.00,
            'statement_source' => 'digital',
            'statement_document_original_name' => 'statement.csv',
            'statement_document_mime_type' => 'text/csv',
            'statement_document_uploaded_by' => $staff->id,
        ]);
        Storage::disk('local')->assertExists($period->statement_document_path);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.statement-document', $period, false).'?download=1')
            ->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="statement.csv"');
    }

    public function test_locked_period_rejects_statement_replacement(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 1000,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'status' => 'approved_locked', 'prepared_by' => $staff->id, 'locked_at' => now(),
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'statement' => UploadedFile::fake()->createWithContent('replacement.csv', "statement_id,description,amount,transaction_date\nLOCKED-1,Should be rejected,100,2026-12-05\n"),
        ])->assertForbidden();

        $this->assertDatabaseMissing('bank_ledger_entries', ['statement_id' => 'LOCKED-1']);
    }
}
