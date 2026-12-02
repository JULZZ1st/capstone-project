<?php

namespace Database\Seeders;

use App\Models\CashDisbursement;
use Illuminate\Database\Seeder;
use RuntimeException;

class FundRequestSampleDataSeeder extends Seeder
{
    public function run(): void
    {
        $updates = [
            'TEST-NOV26-DISBURSEMENT-001' => ['recipient' => 'Maria Lourdes Santos', 'purpose' => 'Procurement of relief goods for barangay distribution - TEST DATA'],
            'TEST-NOV26-DISBURSEMENT-002' => ['recipient' => 'Roberto Dela Cruz', 'purpose' => 'Purchase of medicines and first-aid supplies for the community health program - TEST DATA'],
            'TEST-NOV26-DISBURSEMENT-003' => ['recipient' => 'Ana Mae Villanueva', 'purpose' => 'Emergency response materials for disaster preparedness - TEST DATA'],
            'TEST-NOV26-DISBURSEMENT-004' => ['recipient' => 'Jose Miguel Ramos', 'purpose' => 'Nutrition program food packs for barangay children - TEST DATA'],
            'TEST-NOV26-DISBURSEMENT-005' => ['recipient' => 'Carlo Benjamin Reyes', 'purpose' => 'Purchase of barangay office equipment - TEST DATA'],
            'SAMPLE-FUND-001' => ['recipient' => 'Nestor Villarama', 'purpose' => 'Livelihood starter kits for 12 qualified families'],
            'SAMPLE-FUND-002' => ['recipient' => 'Celia Mae Navarro', 'purpose' => 'Emergency food packs for senior citizens'],
            'SAMPLE-FUND-003' => ['recipient' => 'Ramon Dela Peña', 'purpose' => 'Tarpaulins and repair materials after heavy rain'],
            'SAMPLE-FUND-004' => ['recipient' => 'Leah Grace Mendoza', 'purpose' => 'First-aid and over-the-counter medicines'],
            'SAMPLE-FUND-005' => ['recipient' => 'Mark Anthony Soriano', 'purpose' => 'School supplies for the community learning hub'],
            'SAMPLE-FUND-006' => ['recipient' => 'Diana Rose Bautista', 'purpose' => 'Additional sound system rental for barangay assembly'],
            'SAMPLE-FUND-007' => ['recipient' => 'Edgar Luis Aquino', 'purpose' => 'Replacement storage labels and bins'],
            'SAMPLE-FUND-008' => ['recipient' => 'Patricia Anne Flores', 'purpose' => 'Community garden seedling procurement'],
        ];

        $changed = 0;
        foreach ($updates as $reference => $attributes) {
            $record = CashDisbursement::query()->withoutGlobalScopes()->where('supporting_reference', $reference)->first();
            if ($record === null) continue;
            if (! str_contains(strtolower((string) $record->notes), 'sample') && ! str_contains(strtolower((string) $record->notes), 'test data')) {
                throw new RuntimeException('Refusing to update non-sample fund request '.$reference.'.');
            }
            if ($record->recipient !== $attributes['recipient'] || $record->purpose !== $attributes['purpose']) {
                $record->forceFill($attributes)->save();
                $changed++;
                $this->command?->line("CHANGED | cash_disbursements #{$record->id} ({$reference})");
            }
        }

        $legacySamples = CashDisbursement::query()->withoutGlobalScopes()
            ->whereNull('supporting_reference')
            ->where('notes', 'like', 'SAMPLE DATA ONLY%')
            ->orderBy('id')
            ->get();
        $legacyUpdates = [
            ['recipient' => 'Liza Mae Navarro', 'purpose' => 'Emergency food assistance for displaced families'],
            ['recipient' => 'Eduardo Manalo', 'purpose' => 'Medical assistance for an indigent resident'],
            ['recipient' => 'Grace Ann Bautista', 'purpose' => 'Transportation assistance for hospital referral'],
        ];
        foreach ($legacySamples->values() as $index => $record) {
            if (! isset($legacyUpdates[$index])) break;
            $attributes = $legacyUpdates[$index];
            if ($record->recipient !== $attributes['recipient'] || $record->purpose !== $attributes['purpose']) {
                $record->forceFill($attributes)->save();
                $changed++;
                $this->command?->line("CHANGED | cash_disbursements #{$record->id} (legacy sample)");
            }
        }

        $this->command?->info("Updated {$changed} clearly marked sample fund requests.");
    }
}
