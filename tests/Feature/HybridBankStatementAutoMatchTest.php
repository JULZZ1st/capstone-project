<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\CashDisbursement;
use App\Models\Contribution;
use App\Models\Donor;
use App\Models\Role;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;
use ZipArchive;

class HybridBankStatementAutoMatchTest extends TestCase
{
    use RefreshDatabase;

    public function test_exact_incoming_reference_embedded_in_description_is_auto_confirmed_and_audited(): void
    {
        $staff = $this->userWithRole('staff');
        $this->actingAs($staff);
        $contribution = $this->contribution([
            'amount' => 2500,
            'reference_number' => '12345634',
            'received_at' => '2026-12-12',
            'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);
        $period = $this->period($staff);

        $this->import($staff, $period, "statement_id,description,reference_number,amount,transaction_date,transaction_type\nstmt-in-1,Deposit REF: 12345634,,2500,2026-12-12,deposit\n");

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-in-1',
            'status' => 'reconciled',
            'matched_contribution_id' => $contribution->id,
            'matched_by' => $staff->id,
        ]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_reconciliation_auto_matched',
            'actor_id' => $staff->id,
        ]);
    }

    public function test_amount_and_date_without_reference_remain_unmatched_for_suggested_review(): void
    {
        $staff = $this->userWithRole('staff');
        $this->actingAs($staff);
        $this->contribution([
            'amount' => 3000,
            'reference_number' => 'NO-AUTO-REF',
            'received_at' => '2026-12-12',
            'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);
        $period = $this->period($staff);

        $this->import($staff, $period, "statement_id,description,reference_number,amount,transaction_date,transaction_type\nstmt-partial-1,Deposit,,3000,2026-12-12,deposit\n");

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-partial-1',
            'status' => 'unmatched',
            'matched_contribution_id' => null,
        ]);
        $this->assertDatabaseMissing('security_activity_events', [
            'action' => 'bank_reconciliation_auto_matched',
        ]);
    }

    public function test_multiple_amount_date_candidates_are_left_for_manual_confirmation(): void
    {
        $staff = $this->userWithRole('staff');
        $this->actingAs($staff);
        $attributes = [
            'amount' => 4000,
            'reference_number' => 'AMB-1001',
            'received_at' => '2026-12-12',
            'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ];
        $this->contribution($attributes);
        $this->contribution(array_replace($attributes, ['reference_number' => 'AMB-1002']));
        $period = $this->period($staff);

        $this->import($staff, $period, "statement_id,description,reference_number,amount,transaction_date,transaction_type\nstmt-ambiguous-1,Deposit,,4000,2026-12-12,deposit\n");

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-ambiguous-1',
            'status' => 'unmatched',
            'matched_contribution_id' => null,
        ]);
    }

    public function test_exact_outgoing_payment_reference_embedded_in_description_is_auto_confirmed(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $this->actingAs($staff);
        $disbursement = CashDisbursement::query()->create([
            'amount' => 5000,
            'purpose' => 'Approved bank payment',
            'recipient' => 'Supplier',
            'requested_date' => '2026-12-13',
            'requested_by' => $staff->id,
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'status' => 'approved',
        ]);
        $disbursement->payment()->create([
            'payment_date' => '2026-12-13',
            'amount' => 5000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'PAY-5000',
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'released_by' => $staff->id,
            'released_at' => now(),
        ]);
        $period = $this->period($staff);

        $this->import($staff, $period, "statement_id,description,reference_number,amount,transaction_date,transaction_type\nstmt-out-1,Transfer REF: PAY-5000,,5000,2026-12-13,withdrawal\n");

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-out-1',
            'status' => 'reconciled',
        ]);
        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'cash_disbursement_id' => $disbursement->id,
        ]);
        $this->assertDatabaseHas('security_activity_events', [
            'action' => 'bank_reconciliation_auto_matched',
            'actor_id' => $staff->id,
        ]);
    }

    public function test_exact_check_number_embedded_in_description_is_auto_confirmed(): void
    {
        $staff = $this->userWithRole('staff');
        $admin = $this->userWithRole('admin');
        $this->actingAs($staff);
        $disbursement = CashDisbursement::query()->create([
            'amount' => 6000,
            'purpose' => 'Approved cheque payment',
            'recipient' => 'Supplier',
            'requested_date' => '2026-12-14',
            'requested_by' => $staff->id,
            'approved_by' => $admin->id,
            'approved_at' => now(),
            'status' => 'approved',
        ]);
        $disbursement->payment()->create([
            'payment_date' => '2026-12-14',
            'amount' => 6000,
            'payment_method' => 'check',
            'reference_number' => 'CHK-6000',
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'released_by' => $staff->id,
            'released_at' => now(),
        ]);
        $period = $this->period($staff);

        $this->import($staff, $period, "statement_id,description,reference_number,amount,transaction_date,transaction_type\nstmt-check-1,Check No. CHK-6000,,6000,2026-12-14,withdrawal\n");

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-check-1',
            'status' => 'reconciled',
        ]);
        $this->assertDatabaseHas('bank_withdrawal_disbursement_matches', [
            'cash_disbursement_id' => $disbursement->id,
        ]);
    }

    public function test_text_pdf_import_uses_the_same_exact_auto_match_rule(): void
    {
        $staff = $this->userWithRole('staff');
        $this->actingAs($staff);
        $contribution = $this->contribution([
            'amount' => 2500,
            'reference_number' => 'PDF-REF-1',
            'received_at' => '2026-12-12',
            'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);
        $period = $this->period($staff);
        $pdf = Pdf::loadHTML('<div>2026-12-12 Cash Deposit PDF-REF-1 2,500.00 102,500.00</div>')->output();

        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'statement' => UploadedFile::fake()->createWithContent('statement.pdf', $pdf),
        ])->assertRedirect();

        $this->assertDatabaseHas('bank_ledger_entries', [
            'status' => 'reconciled',
            'matched_contribution_id' => $contribution->id,
        ]);
    }

    public function test_xlsx_import_uses_the_same_exact_auto_match_rule(): void
    {
        $staff = $this->userWithRole('staff');
        $this->actingAs($staff);
        $contribution = $this->contribution([
            'amount' => 1750,
            'reference_number' => 'XLSX-REF-1',
            'received_at' => '2026-12-12',
            'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);
        $period = $this->period($staff);
        $upload = $this->xlsxUpload([
            'statement_id' => 'stmt-xlsx-1',
            'description' => 'Deposit REF: XLSX-REF-1',
            'reference_number' => '',
            'amount' => '1750',
            'transaction_date' => '2026-12-12',
            'transaction_type' => 'deposit',
        ]);

        try {
            $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
                'period_id' => $period->id,
                'statement' => $upload,
            ])->assertRedirect();
        } finally {
            @unlink($upload->getRealPath());
        }

        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'stmt-xlsx-1',
            'status' => 'reconciled',
            'matched_contribution_id' => $contribution->id,
        ]);
    }

    public function test_draft_replacement_reimports_and_auto_confirms_new_exact_matches(): void
    {
        $staff = $this->userWithRole('staff');
        $this->actingAs($staff);
        $period = $this->period($staff);
        $this->import($staff, $period, "statement_id,description,reference_number,amount,transaction_date,transaction_type\nold-statement,Old deposit,OLD-REF,1000,2026-12-05,deposit\n");
        $contribution = $this->contribution([
            'amount' => 2250,
            'reference_number' => 'REPLACE-REF',
            'received_at' => '2026-12-12',
            'reconciliation_bank_account' => config('bank_reconciliation.bank_accounts.0'),
        ]);

        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'replace_statement' => 1,
            'statement' => UploadedFile::fake()->createWithContent(
                'replacement.csv',
                "statement_id,description,reference_number,amount,transaction_date,transaction_type\nnew-statement,Deposit REF: REPLACE-REF,,2250,2026-12-12,deposit\n",
            ),
        ])->assertRedirect();

        $this->assertDatabaseMissing('bank_ledger_entries', ['statement_id' => 'old-statement']);
        $this->assertDatabaseHas('bank_ledger_entries', [
            'statement_id' => 'new-statement',
            'status' => 'reconciled',
            'matched_contribution_id' => $contribution->id,
        ]);
        $this->assertDatabaseHas('security_activity_events', ['action' => 'bank_statement_replaced']);
    }

    private function import(User $staff, BankReconciliation $period, string $csv): void
    {
        $this->actingAs($staff)->post(route('bank-reconciliation.import'), [
            'period_id' => $period->id,
            'statement' => UploadedFile::fake()->createWithContent('statement.csv', $csv),
        ])->assertRedirect();
    }

    private function xlsxUpload(array $values): UploadedFile
    {
        $headers = array_keys($values);
        $cells = [];
        foreach (array_merge($headers, array_values($values)) as $index => $value) {
            $column = chr(ord('A') + ($index % count($headers)));
            $row = $index < count($headers) ? 1 : 2;
            $escaped = htmlspecialchars((string) $value, ENT_XML1);
            $cells[$row][] = '<c r="'.$column.$row.'" t="inlineStr"><is><t>'.$escaped.'</t></is></c>';
        }
        $rows = collect($cells)->map(fn (array $row, int $number) => '<row r="'.$number.'">'.implode('', $row).'</row>')->implode('');
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'.$rows.'</sheetData></worksheet>';
        $path = tempnam(sys_get_temp_dir(), 'hybrid-bank-');
        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::OVERWRITE);
        $zip->addFromString('xl/worksheets/sheet1.xml', $xml);
        $zip->close();
        $content = file_get_contents($path);
        @unlink($path);

        return UploadedFile::fake()->createWithContent('statement.xlsx', $content);
    }

    private function period(User $staff): BankReconciliation
    {
        return BankReconciliation::query()->create([
            'date' => '2026-12-31',
            'period_start' => '2026-12-01',
            'period_end' => '2026-12-31',
            'opening_balance' => 100000,
            'bank_ending_balance' => 100000,
            'bank_account' => config('bank_reconciliation.bank_accounts.0'),
            'status' => 'draft',
            'prepared_by' => $staff->id,
        ]);
    }

    private function contribution(array $overrides = []): Contribution
    {
        $donor = Donor::query()->create([
            'donor_type' => 'individual',
            'full_name' => 'Auto Match Donor '.fake()->unique()->numberBetween(1, 99999),
            'address' => 'Barangay Hall',
            'contact_number' => '09170000000',
            'status' => 'active',
        ]);

        return Contribution::query()->create(array_merge([
            'donor_id' => $donor->id,
            'type' => 'cash',
            'status' => 'verified',
            'amount' => 1000,
            'payment_method' => 'bank_transfer',
            'reference_number' => 'AUTO-REF',
            'received_at' => '2026-12-12',
        ], $overrides));
    }

    private function userWithRole(string $role): User
    {
        $roleModel = Role::query()->firstOrCreate(['name' => $role], config("auth_defaults.roles.{$role}"));

        return User::factory()->create(['role_id' => $roleModel->id]);
    }
}
