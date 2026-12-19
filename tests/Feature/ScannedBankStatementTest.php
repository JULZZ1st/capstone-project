<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\CashbookBankDeposit;
use App\Models\Role;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ScannedBankStatementTest extends TestCase
{
    use RefreshDatabase;

    public function test_image_only_pdf_is_stored_with_manual_encoding_fallback(): void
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
        $response->assertSessionHas('warning');
        $this->assertSame('scanned', $period->statement_source);
        $this->assertNotNull($period->statement_document_path);
        $this->assertSame(0, BankLedgerEntry::query()->count());
        Storage::disk('local')->assertExists($period->statement_document_path);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.statement-document', $period))
            ->assertOk()
            ->assertHeader('Content-Disposition', 'inline');

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('View Statement', false)
            ->assertSee('+ Add Statement Transaction', false)
            ->assertSee('Preview PDF', false)
            ->assertDontSee('Manual statement encoding', false);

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

    public function test_text_based_pdf_is_stored_and_rows_are_imported_for_matching(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $pdf = Pdf::loadHTML(implode('', [
            '<div>2026-12-12 Cash Deposit 123456 2,500.00 102,500.00</div>',
            '<div>2026-12-13 Check Payment CHK-7788 (1,000.00) 101,500.00</div>',
        ]))->output();

        $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 12,
            'period_year' => 2026,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'opening_balance' => 100000,
            'bank_ending_balance' => 101500,
            'opening_balance_explanation' => 'Opening balance for text PDF extraction test.',
            'statement_source' => 'scanned',
            'statement' => UploadedFile::fake()->createWithContent('landbank-december.pdf', $pdf),
        ])->assertRedirect();

        $period = BankReconciliation::query()->latest('id')->firstOrFail();
        $this->assertSame('scanned', $period->statement_source);
        Storage::disk('local')->assertExists($period->statement_document_path);
        $this->assertTrue(BankLedgerEntry::query()->whereDate('transaction_date', '2026-12-12')->where([
            'transaction_type' => 'deposit', 'description' => 'Cash Deposit',
            'reference_number' => '123456', 'amount' => 2500,
        ])->exists());
        $this->assertTrue(BankLedgerEntry::query()->whereDate('transaction_date', '2026-12-13')->where([
            'transaction_type' => 'withdrawal', 'description' => 'Check Payment',
            'reference_number' => 'CHK-7788', 'amount' => 1000,
        ])->exists());
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_statement_imported',
            'actor_id' => $staff->id,
        ]);
    }

    public function test_text_based_pdf_can_be_uploaded_to_an_existing_draft_period(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 100000, 'bank_ending_balance' => 102500,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'draft',
            'prepared_by' => $staff->id,
        ]);
        $pdf = Pdf::loadHTML('<div>2026-12-12 Deposit 123456 2,500.00 102,500.00</div>')->output();

        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'statement' => UploadedFile::fake()->createWithContent('landbank-upload.pdf', $pdf),
        ])->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id]));

        $period->refresh();
        $this->assertSame('scanned', $period->statement_source);
        Storage::disk('local')->assertExists($period->statement_document_path);
        $this->assertTrue(BankLedgerEntry::query()->where('statement_id', 'like', 'PDF-%')->exists());
    }

    public function test_draft_statement_can_be_replaced_and_unmatched_rows_are_reimported(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $initialCsv = "statement_id,description,reference_number,amount,transaction_date,transaction_type\nOLD-001,Old deposit,OLD-REF,1000,2026-12-05,deposit\n";

        $this->actingAs($staff)->post(route('bank-reconciliation.periods.store'), [
            'period_month' => 12, 'period_year' => 2026,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'opening_balance' => 100000, 'bank_ending_balance' => 101000,
            'opening_balance_explanation' => 'Opening balance for replacement test.',
            'statement_source' => 'digital',
            'statement' => UploadedFile::fake()->createWithContent('original.csv', $initialCsv),
        ])->assertRedirect();

        $period = BankReconciliation::query()->latest('id')->firstOrFail();
        $oldPath = $period->statement_document_path;
        $this->assertDatabaseHas('bank_ledger_entries', ['statement_id' => 'OLD-001', 'status' => 'unmatched']);

        $replacementCsv = "statement_id,description,reference_number,amount,transaction_date,transaction_type\nNEW-001,New deposit,NEW-REF,2500,2026-12-06,deposit\n";
        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'replace_statement' => 1,
            'statement' => UploadedFile::fake()->createWithContent('replacement.csv', $replacementCsv),
        ])->assertRedirect(route('bank-reconciliation.index', ['period_id' => $period->id]));

        $period->refresh();
        $this->assertNotSame($oldPath, $period->statement_document_path);
        Storage::disk('local')->assertMissing($oldPath);
        Storage::disk('local')->assertExists($period->statement_document_path);
        $this->assertDatabaseMissing('bank_ledger_entries', ['statement_id' => 'OLD-001']);
        $this->assertDatabaseHas('bank_ledger_entries', ['statement_id' => 'NEW-001', 'amount' => 2500]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_statement_replaced',
            'actor_id' => $staff->id,
        ]);
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertSee('Replace Statement', false);
    }

    public function test_statement_replacement_is_hidden_and_forbidden_after_draft(): void
    {
        Storage::fake('local');
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $path = 'bank-reconciliations/locked/statements/statement.csv';
        Storage::disk('local')->put($path, "statement_id,description,amount,transaction_date\nLOCKED-001,Locked,100,2026-12-05\n");
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 1000,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'status' => 'ready_for_review', 'prepared_by' => $staff->id,
            'statement_source' => 'digital', 'statement_document_path' => $path,
            'statement_document_original_name' => 'statement.csv',
            'statement_document_mime_type' => 'text/csv',
            'statement_document_uploaded_by' => $staff->id, 'statement_document_uploaded_at' => now(),
        ]);

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('View Statement', false)
            ->assertDontSee('Replace Statement', false);
        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id, 'replace_statement' => 1,
            'statement' => UploadedFile::fake()->createWithContent('replacement.csv', "statement_id,description,amount,transaction_date\nNEW-LOCKED,Nope,100,2026-12-06\n"),
        ])->assertForbidden();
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

        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('View Statement', false)
            ->assertDontSee('+ Add Statement Transaction', false);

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

    public function test_system_cashbook_deposits_are_not_rendered_as_statement_rows(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 3500,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'draft',
            'prepared_by' => $staff->id, 'statement_source' => 'scanned',
        ]);
        $deposit = CashbookBankDeposit::query()->create([
            'created_by' => $staff->id, 'deposit_date' => '2026-12-12', 'amount' => 2500,
            'reference_number' => '123456', 'bank_account' => $period->bank_account,
        ]);
        BankLedgerEntry::query()->create([
            'statement_id' => 'CASHBOOK-DEPOSIT-'.$deposit->id, 'description' => 'Cashbook deposit 123456',
            'reference_number' => '123456', 'amount' => 2500, 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'payment_method' => 'cash_deposit', 'status' => 'unmatched',
            'bank_account' => $period->bank_account, 'cashbook_bank_deposit_id' => $deposit->id,
        ]);

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period));

        preg_match('/const boardBanks = (\[.*?\]);/s', $response->getContent(), $bankMatches);
        preg_match('/deposit: (\[.*?\]),\s*withdrawal:/s', $response->getContent(), $systemMatches);
        $this->assertNotEmpty($bankMatches[1] ?? null);
        $this->assertNotEmpty($systemMatches[1] ?? null);
        $this->assertFalse(collect(json_decode($bankMatches[1], true, 512, JSON_THROW_ON_ERROR))->pluck('description')->contains('Cashbook deposit 123456'));
        $this->assertTrue(collect(json_decode($systemMatches[1], true, 512, JSON_THROW_ON_ERROR))->contains(fn ($row) => $row['id'] === 'cashbook-'.$deposit->id && $row['selectable'] === true));
        $response->assertSee('+ Add Statement Transaction', false);
        $response->assertSee('manual-statement-modal', false);
        $response->assertDontSee('Manual statement encoding', false);
        $response->assertSee('Needs Matching (1)', false);
        $response->assertSee('1 Need Attention', false);

        $admin = User::factory()->create(['role_id' => Role::query()->where('name', 'admin')->value('id')]);
        $this->actingAs($admin)->get(route('bank-reconciliation.periods.show', $period))
            ->assertOk()
            ->assertSee('+ Add Statement Transaction', false);
    }

    public function test_unmatched_cashbook_deposit_can_be_confirmed_from_the_incoming_matching_board(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 3500,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'draft',
            'prepared_by' => $staff->id,
        ]);
        $deposit = CashbookBankDeposit::query()->create([
            'created_by' => $staff->id, 'deposit_date' => '2026-12-12', 'amount' => 2500,
            'reference_number' => '123456', 'bank_account' => $period->bank_account,
        ]);
        $ledger = BankLedgerEntry::query()->create([
            'statement_id' => 'LANDBANK-STATEMENT-123456', 'description' => 'Cash deposit 123456',
            'reference_number' => '123456', 'amount' => 2500, 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'payment_method' => 'cash_deposit', 'status' => 'unmatched',
            'bank_account' => $period->bank_account, 'cashbook_bank_deposit_id' => $deposit->id,
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $ledger->id,
            'cashbook_bank_deposit_id' => $deposit->id,
        ])->assertRedirect(route('bank-reconciliation.reconciliation'));

        $this->assertSame(1, BankLedgerEntry::query()->count());
        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $ledger->id,
            'status' => 'reconciled',
            'cashbook_bank_deposit_id' => $deposit->id,
            'reconciled_by' => $staff->id,
        ]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_reconciliation_cashbook_matched',
            'actor_id' => $staff->id,
        ]);
    }

    public function test_cashbook_match_persists_after_confirm_and_reconciliation_page_reload(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 3500,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'draft',
            'prepared_by' => $staff->id,
        ]);
        $deposit = CashbookBankDeposit::query()->create([
            'created_by' => $staff->id, 'deposit_date' => '2026-12-12', 'amount' => 2500,
            'reference_number' => '123456', 'bank_account' => $period->bank_account,
        ]);
        $cashbookLedger = BankLedgerEntry::query()->create([
            'statement_id' => 'CASHBOOK-DEPOSIT-'.$deposit->id, 'description' => 'Cashbook deposit 123456',
            'reference_number' => '123456', 'amount' => 2500, 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'payment_method' => 'cash_deposit', 'status' => 'unmatched',
            'bank_account' => $period->bank_account, 'cashbook_bank_deposit_id' => $deposit->id,
        ]);
        $statementLedger = BankLedgerEntry::query()->create([
            'statement_id' => 'LANDBANK-STATEMENT-123456', 'description' => 'LANDBANK deposit REF 123456',
            'reference_number' => '123456', 'amount' => 2500, 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'payment_method' => 'cash_deposit', 'status' => 'unmatched',
            'bank_account' => $period->bank_account,
        ]);

        $this->actingAs($staff)->withHeaders(['Accept' => 'application/json'])->post(route('bank-reconciliation.reconcile'), [
            'bank_ledger_entry_id' => $statementLedger->id,
            'cashbook_bank_deposit_id' => $deposit->id,
        ])->assertOk()->assertJson(['status' => 'matched']);

        $this->assertDatabaseCount('cashbook_bank_deposits', 1);
        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $cashbookLedger->id,
            'statement_id' => 'LANDBANK-STATEMENT-123456',
            'status' => 'reconciled',
            'cashbook_bank_deposit_id' => $deposit->id,
            'matched_by' => $staff->id,
            'reconciled_by' => $staff->id,
        ]);
        $this->assertDatabaseMissing('bank_ledger_entries', ['id' => $statementLedger->id]);

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period));
        $response->assertOk();
        preg_match('/const boardBanks = (\[.*?\]);/s', $response->getContent(), $bankMatches);
        preg_match('/deposit: (\[.*?\]),\s*withdrawal:/s', $response->getContent(), $systemMatches);
        $banks = collect(json_decode($bankMatches[1] ?? '[]', true, 512, JSON_THROW_ON_ERROR));
        $systems = collect(json_decode($systemMatches[1] ?? '[]', true, 512, JSON_THROW_ON_ERROR));

        $this->assertTrue($banks->contains(fn ($row) => $row['id'] === $cashbookLedger->id && $row['status'] === 'matched'));
        $this->assertTrue($systems->contains(fn ($row) => $row['id'] === 'cashbook-'.$deposit->id && $row['status'] === 'matched'));
        $this->assertFalse($banks->contains(fn ($row) => $row['id'] === $statementLedger->id && $row['status'] !== 'matched'));
        $this->assertFalse($systems->contains(fn ($row) => $row['id'] === 'cashbook-'.$deposit->id && $row['status'] !== 'matched'));
    }

    public function test_transaction_board_filter_keeps_matched_rows_out_of_needs_matching(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 4500,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'draft',
            'prepared_by' => $staff->id,
        ]);
        $matchedDeposit = CashbookBankDeposit::query()->create([
            'created_by' => $staff->id, 'deposit_date' => '2026-12-10', 'amount' => 1000,
            'reference_number' => 'MATCHED-CASHBOOK', 'bank_account' => $period->bank_account,
        ]);
        $matchedLedger = BankLedgerEntry::query()->create([
            'statement_id' => 'LANDBANK-MATCHED', 'description' => 'Matched statement row',
            'reference_number' => 'MATCHED-CASHBOOK', 'amount' => 1000, 'transaction_date' => '2026-12-10',
            'transaction_type' => 'deposit', 'status' => 'reconciled', 'bank_account' => $period->bank_account,
            'cashbook_bank_deposit_id' => $matchedDeposit->id,
        ]);
        $unmatchedDeposit = CashbookBankDeposit::query()->create([
            'created_by' => $staff->id, 'deposit_date' => '2026-12-11', 'amount' => 1500,
            'reference_number' => 'UNMATCHED-CASHBOOK', 'bank_account' => $period->bank_account,
        ]);
        BankLedgerEntry::query()->create([
            'statement_id' => 'LANDBANK-UNMATCHED', 'description' => 'Unmatched statement row',
            'reference_number' => 'UNMATCHED-CASHBOOK', 'amount' => 1500, 'transaction_date' => '2026-12-11',
            'transaction_type' => 'deposit', 'status' => 'unmatched', 'bank_account' => $period->bank_account,
            'cashbook_bank_deposit_id' => $unmatchedDeposit->id,
        ]);

        $response = $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))->assertOk();
        preg_match('/const boardBanks = (\[.*?\]);/s', $response->getContent(), $bankMatches);
        preg_match('/deposit: (\[.*?\]),\s*withdrawal:/s', $response->getContent(), $systemMatches);
        $banks = collect(json_decode($bankMatches[1], true, 512, JSON_THROW_ON_ERROR));
        $systems = collect(json_decode($systemMatches[1], true, 512, JSON_THROW_ON_ERROR));

        $this->assertSame('matched', $banks->firstWhere('reference', 'MATCHED-CASHBOOK')['status'] ?? null);
        $this->assertTrue($banks->contains(fn ($row) => $row['status'] === 'unmatched'));
        $this->assertTrue($systems->contains(fn ($row) => $row['id'] === 'cashbook-'.$matchedDeposit->id && $row['status'] === 'matched'));
        $this->assertTrue($systems->contains(fn ($row) => $row['id'] === 'cashbook-'.$unmatchedDeposit->id && $row['status'] === 'unmatched'));
        $response->assertSee("const isMatched = (item) => ['matched', 'reconciled'].includes(String(item.status || '').toLowerCase());", false)
            ->assertSee("const matchesFilter = (item) => boardFilter === 'all' || (boardFilter === 'matched' ? isMatched(item) : needsMatch(item));", false)
            ->assertSee("systems.length + ' need attention'", false)
            ->assertSee("' needing match'", false);

        $content = $response->getContent();
        $modalStart = strpos($content, '<dialog id="bank-entry-'.$matchedLedger->id.'"');
        $modal = substr($content, $modalStart, strpos($content, '</dialog>', $modalStart) - $modalStart);
        $this->assertStringContainsString('>Matched</dd>', $modal);
        $this->assertStringContainsString('Cashbook deposit · MATCHED-CASHBOOK', $modal);
        $this->assertStringNotContainsString('Go to Matching', $modal);
        $this->assertStringNotContainsString('Report Discrepancy', $modal);
        $this->assertStringContainsString('Close', $modal);
    }

    public function test_text_pdf_dates_in_day_month_name_format_are_normalized(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 1300,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'draft',
            'prepared_by' => $staff->id,
        ]);
        $pdf = Pdf::loadHTML(implode('', [
            '<div>12-Dec-2026 Deposit REF-12 100.00 1,100.00</div>',
            '<div>17-Dec-2026 Deposit REF-17 200.00 1,300.00</div>',
        ]))->output();

        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'statement' => UploadedFile::fake()->createWithContent('december.pdf', $pdf),
        ])->assertRedirect();

        $this->assertTrue(BankLedgerEntry::query()->where('reference_number', 'REF-12')->whereDate('transaction_date', '2026-12-12')->exists());
        $this->assertTrue(BankLedgerEntry::query()->where('reference_number', 'REF-17')->whereDate('transaction_date', '2026-12-17')->exists());
    }

    public function test_manual_scanned_statement_reuses_and_audits_an_exact_cashbook_deposit(): void
    {
        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 3500,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'draft',
            'prepared_by' => $staff->id, 'statement_source' => 'scanned',
        ]);
        $deposit = CashbookBankDeposit::query()->create([
            'created_by' => $staff->id, 'deposit_date' => '2026-12-12', 'amount' => 2500,
            'reference_number' => '123456', 'bank_account' => $period->bank_account,
        ]);
        $ledger = BankLedgerEntry::query()->create([
            'statement_id' => 'CASHBOOK-DEPOSIT-'.$deposit->id, 'description' => 'Cashbook deposit 123456',
            'reference_number' => '123456', 'amount' => 2500, 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'payment_method' => 'cash_deposit', 'status' => 'unmatched',
            'bank_account' => $period->bank_account, 'cashbook_bank_deposit_id' => $deposit->id,
        ]);

        $payload = [
            'statement_id' => 'SCAN-DEC-123456', 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'description' => 'LANDBANK deposit from scanned statement',
            'reference_number' => '123456', 'amount' => 2500,
        ];
        $this->actingAs($staff)->post(route('bank-reconciliation.periods.statement-transactions.store', $period), $payload)->assertRedirect();

        $this->assertSame(1, BankLedgerEntry::query()->count());
        $this->assertDatabaseHas('bank_ledger_entries', [
            'id' => $ledger->id, 'statement_id' => 'SCAN-DEC-123456', 'status' => 'reconciled',
            'cashbook_bank_deposit_id' => $deposit->id, 'reconciled_by' => $staff->id,
        ]);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'bank_manual_statement_matched_cashbook_deposit']);

        $duplicateResponse = $this->actingAs($staff)->post(route('bank-reconciliation.periods.statement-transactions.store', $period), $payload)
            ->assertSessionHasErrors('statement_id');
        $this->actingAs($staff)->get(route('bank-reconciliation.periods.show', $period))
            ->assertSee('manualStatementModal?.showModal()', false);
        $this->assertSame(1, BankLedgerEntry::query()->count());
    }

    public function test_manual_statement_encoding_is_not_available_to_guests_or_locked_periods(): void
    {
        $period = BankReconciliation::query()->create([
            'date' => '2026-12-31', 'period_start' => '2026-12-01', 'period_end' => '2026-12-31',
            'opening_balance' => 1000, 'bank_ending_balance' => 1000,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'), 'status' => 'approved_locked',
            'locked_at' => now(), 'statement_source' => 'scanned',
        ]);

        $this->post(route('bank-reconciliation.periods.statement-transactions.store', $period), [
            'statement_id' => 'LOCKED-SCAN-001', 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'description' => 'Unauthorized', 'amount' => 100,
        ])->assertRedirect(route('login'));

        $staff = User::factory()->create(['role_id' => Role::query()->where('name', 'staff')->value('id')]);
        $this->actingAs($staff)->post(route('bank-reconciliation.periods.statement-transactions.store', $period), [
            'statement_id' => 'LOCKED-SCAN-001', 'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit', 'description' => 'Locked', 'amount' => 100,
        ])->assertForbidden();
        $this->assertDatabaseMissing('bank_ledger_entries', ['statement_id' => 'LOCKED-SCAN-001']);
    }

}
