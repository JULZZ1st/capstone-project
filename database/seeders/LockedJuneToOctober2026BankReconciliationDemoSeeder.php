<?php

namespace Database\Seeders;

use App\Models\BankLedgerEntry;
use App\Models\BankReconciliation;
use App\Models\Workspace;
use App\Support\Workspaces\WorkspaceContext;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use RuntimeException;

/**
 * Read-only verifier for the locked June–October 2026 capstone fixtures.
 *
 * Locked periods are deliberately never opened or mutated here. This makes the
 * seeder safe to repeat against a real workspace: it verifies that the existing
 * demo statement rows, donations, payments, and matches are complete, and fails
 * closed if a locked period needs data rather than inserting around the lock.
 */
class LockedJuneToOctober2026BankReconciliationDemoSeeder extends Seeder
{
    private const ACCOUNT = 'LANDBANK Barangay Operating Account';

    private const MONTHS = [
        'JUN26' => ['start' => '2026-06-01', 'end' => '2026-06-30', 'opening' => 100000.00, 'inflows' => 40500.00, 'outflows' => 14500.00, 'closing' => 126000.00, 'prefix' => 'CAPSTONE-JUN26-', 'count' => 4],
        'JUL26' => ['start' => '2026-07-01', 'end' => '2026-07-31', 'opening' => 126000.00, 'inflows' => 43500.00, 'outflows' => 18200.00, 'closing' => 151300.00, 'prefix' => 'CAPSTONE-JUL26-', 'count' => 4],
        'AUG26' => ['start' => '2026-08-01', 'end' => '2026-08-31', 'opening' => 151300.00, 'inflows' => 44500.00, 'outflows' => 21500.00, 'closing' => 174300.00, 'prefix' => 'CAPSTONE-AUG26-', 'count' => 4],
        'SEP26' => ['start' => '2026-09-01', 'end' => '2026-09-30', 'opening' => 174300.00, 'inflows' => 46500.00, 'outflows' => 22000.00, 'closing' => 198800.00, 'prefix' => 'DEMO-RECON-SEP-', 'count' => 4],
        'OCT26' => ['start' => '2026-10-01', 'end' => '2026-10-31', 'opening' => 198800.00, 'inflows' => 52000.00, 'outflows' => 49600.00, 'closing' => 201200.00, 'prefix' => null, 'count' => 10],
    ];

    public function run(): void
    {
        $workspace = Workspace::query()->where('slug', 'legacy')->firstOrFail();
        app(WorkspaceContext::class)->set($workspace);

        try {
            foreach (self::MONTHS as $key => $definition) {
                $this->verifyMonth($key, $definition, $workspace->id);
            }
        } finally {
            app(WorkspaceContext::class)->clear();
        }

        $this->command?->info('No records created or changed. All five locked demo periods were verified without bypassing reconciliation locks.');
    }

    private function verifyMonth(string $key, array $definition, int $workspaceId): void
    {
        $period = BankReconciliation::query()->where('workspace_id', $workspaceId)
            ->where('bank_account', self::ACCOUNT)
            ->whereDate('period_start', $definition['start'])
            ->whereDate('period_end', $definition['end'])
            ->first();

        if ($period === null) {
            throw new RuntimeException("{$key}: period is missing; refusing to create data because the requested sequence is locked/demo-controlled.");
        }
        if (! $period->isApproved()) {
            throw new RuntimeException("{$key}: period #{$period->id} is not Approved & Locked; refusing to mutate it from this verifier.");
        }
        if (! $this->isMarkedDemo($period)) {
            throw new RuntimeException("{$key}: period #{$period->id} is not clearly marked demo data; refusing to touch it.");
        }

        $this->assertMoney($period->opening_balance, $definition['opening'], "{$key} opening balance");
        $this->assertMoney($period->bank_ending_balance, $definition['closing'], "{$key} closing balance");
        $this->assertMoney($period->calculated_bank_cash_in, $definition['inflows'], "{$key} inflows");
        $this->assertMoney($period->calculated_bank_cash_out, $definition['outflows'], "{$key} outflows");

        $entries = BankLedgerEntry::query()->where('workspace_id', $workspaceId)
            ->whereDate('transaction_date', '>=', $definition['start'])
            ->whereDate('transaction_date', '<=', $definition['end'])
            ->where(function ($query) use ($key, $definition) {
                if ($key === 'OCT26') {
                    $query->where('statement_id', 'like', 'SAMPLE-BANK-%')
                        ->orWhere('statement_id', 'like', 'DEMO-RECON-OCT-%');
                } else {
                    $query->where('statement_id', 'like', $definition['prefix'].'%');
                }
            })
            ->with(['matchedContribution', 'matchedDisbursements.payment'])
            ->orderBy('id')
            ->get();

        if ($entries->count() !== $definition['count']) {
            throw new RuntimeException("{$key}: expected {$definition['count']} marked demo bank rows, found {$entries->count()}; refusing to insert into locked period #{$period->id}.");
        }
        if ($entries->contains(fn (BankLedgerEntry $entry) => $entry->status !== 'reconciled')) {
            throw new RuntimeException("{$key}: every marked demo bank row must be reconciled; refusing to alter locked period #{$period->id}.");
        }

        foreach ($entries as $entry) {
            if ($entry->transaction_type === 'deposit') {
                $contribution = $entry->matchedContribution;
                if ($contribution === null || $contribution->status !== 'verified' || ! filled($entry->reference_number)
                    || ! $this->sameMoney($entry->amount, $contribution->amount)
                    || ($contribution->received_at !== null && $contribution->received_at->toDateString() > $entry->transaction_date->toDateString())) {
                    throw new RuntimeException(sprintf(
                        '%s: bank deposit #%d does not satisfy its verified donation match (bank ref %s, donation ref %s, bank amount PHP %s, donation amount PHP %s, bank date %s, received date %s).',
                        $key, $entry->id, $entry->reference_number ?: 'none', $contribution?->reference_number ?: 'none',
                        number_format((float) $entry->amount, 2), number_format((float) ($contribution?->amount ?? 0), 2),
                        $entry->transaction_date?->toDateString() ?: 'none', $contribution?->received_at?->toDateString() ?: 'none'
                    ));
                }
                continue;
            }

            $matches = $entry->matchedDisbursements;
            if ($matches->count() !== 1) {
                throw new RuntimeException("{$key}: bank withdrawal #{$entry->id} must have exactly one matched paid Fund Request.");
            }
            $payment = $matches->first()->payment;
            if ($payment === null || $payment->payment_method !== 'bank_transfer' || ! $this->sameMoney($entry->amount, $payment->amount)
                || (string) $entry->reference_number !== (string) $payment->reference_number
                || Carbon::parse($payment->payment_date)->toDateString() !== Carbon::parse($entry->transaction_date)->toDateString()) {
                throw new RuntimeException("{$key}: bank withdrawal #{$entry->id} does not exactly match its paid Fund Request payment.");
            }
        }

        $this->command?->line(sprintf(
            '%s | period #%d | verified %d bank rows (%d deposits, %d withdrawals) | opening PHP %s | inflows PHP %s | outflows PHP %s | closing PHP %s | status Approved & Locked | created 0 | changed 0',
            $key, $period->id, $entries->count(), $entries->where('transaction_type', 'deposit')->count(), $entries->where('transaction_type', 'withdrawal')->count(),
            number_format($definition['opening'], 2), number_format($definition['inflows'], 2), number_format($definition['outflows'], 2), number_format($definition['closing'], 2)
        ));
    }

    private function isMarkedDemo(BankReconciliation $period): bool
    {
        $notes = strtoupper((string) $period->notes);
        return str_contains($notes, 'CAPSTONE SAMPLE DATA') || str_contains($notes, 'DEMO-RECON-JUL-OCT-2026');
    }

    private function sameMoney(mixed $left, mixed $right): bool
    {
        return abs((float) $left - (float) $right) < 0.005;
    }

    private function assertMoney(mixed $actual, float $expected, string $label): void
    {
        if (! $this->sameMoney($actual, $expected)) {
            throw new RuntimeException("{$label} mismatch: expected PHP ".number_format($expected, 2).', found PHP '.number_format((float) $actual, 2).'.');
        }
    }
}
