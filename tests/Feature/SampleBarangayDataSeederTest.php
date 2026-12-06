<?php

namespace Tests\Feature;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\Role;
use App\Models\User;
use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceContext;
use Database\Seeders\SampleBarangayDataSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use ReflectionMethod;
use Tests\TestCase;

class SampleBarangayDataSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_sample_reconciliation_totals_follow_dated_bank_entries_and_carry_forward(): void
    {
        $workspace = Workspace::query()->create([
            'name' => 'Sample Workspace',
            'slug' => 'sample-workspace',
            'status' => 'active',
        ]);
        $adminRole = Role::query()->firstOrCreate(['name' => 'admin'], [
            'display_name' => 'Administrator',
            'description' => 'Administrator',
        ]);
        $admin = User::factory()->create(['role_id' => $adminRole->id]);
        app(WorkspaceContext::class)->set($workspace);

        $approvedEnd = now()->subDays(5);
        $approvedStart = $approvedEnd->copy()->startOfMonth();
        $bankAccount = config('bank_reconciliation.bank_accounts.0');

        BankLedgerEntry::query()->create([
            'bank_account' => $bankAccount,
            'statement_id' => 'sample-regression-deposit',
            'description' => 'Sample deposit',
            'amount' => 12000,
            'transaction_date' => $approvedEnd->toDateString(),
            'transaction_type' => 'deposit',
            'status' => 'reconciled',
        ]);
        BankLedgerEntry::query()->create([
            'bank_account' => $bankAccount,
            'statement_id' => 'sample-regression-withdrawal',
            'description' => 'Sample withdrawal',
            'amount' => 2500,
            'transaction_date' => $approvedEnd->toDateString(),
            'transaction_type' => 'withdrawal',
            'status' => 'reconciled',
        ]);

        $method = new ReflectionMethod(SampleBarangayDataSeeder::class, 'seedReconciliationPeriods');
        $method->invoke(new SampleBarangayDataSeeder(), $workspace->id, $admin->id);

        $approved = BankReconciliation::query()->where('notes', 'SAMPLE-RECON-approved')->firstOrFail();
        $draft = BankReconciliation::query()->where('notes', 'SAMPLE-RECON-draft')->firstOrFail();

        $this->assertSame(12000.0, (float) $approved->calculated_bank_cash_in);
        $this->assertSame(2500.0, (float) $approved->calculated_bank_cash_out);
        $this->assertSame(259500.0, (float) $approved->bank_ending_balance);
        $this->assertSame(259500.0, (float) $draft->opening_balance);
        $this->assertSame((float) $approved->bank_ending_balance, (float) $draft->opening_balance);
    }
}
