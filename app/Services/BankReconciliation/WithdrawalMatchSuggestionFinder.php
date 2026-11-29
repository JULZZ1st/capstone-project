<?php

namespace App\Services\BankReconciliation;

use App\Models\BankLedgerEntry;
use App\Models\BankMatchSuggestion;
use App\Models\CashDisbursement;
use Illuminate\Support\Collection;

class WithdrawalMatchSuggestionFinder
{
    public function suggest(BankLedgerEntry $entry, Collection $candidates): Collection
    {
        if (! $entry->isWithdrawal() || $entry->isReconciled() || $this->isBankFee($entry)) {
            return collect();
        }

        $rejected = BankMatchSuggestion::query()
            ->where('bank_ledger_entry_id', $entry->id)
            ->where('status', 'rejected')
            ->pluck('cash_disbursement_id')
            ->all();

        return $candidates
            ->reject(fn (CashDisbursement $request) => in_array($request->id, $rejected, true))
            ->map(fn (CashDisbursement $request) => $this->score($entry, $request))
            ->filter(fn (array $result) => $result['score'] >= (int) config('bank_reconciliation.matching.withdrawal_minimum_score', 25))
            ->sortByDesc('score')
            ->values();
    }

    public function isBankFee(BankLedgerEntry $entry): bool
    {
        $method = strtolower((string) $entry->payment_method);
        $text = strtolower(trim($entry->description.' '.$entry->reference_number));

        return in_array($method, ['bank_charge', 'bank_fee', 'service_charge'], true)
            || preg_match('/\b(service charge|bank charge|bank fee|atm fee|transaction fee|processing fee|commission)\b/i', $text) === 1;
    }

    private function score(BankLedgerEntry $entry, CashDisbursement $request): array
    {
        $score = 0;
        $reasons = [];
        $payment = $request->payment;
        $text = strtolower(trim($entry->description.' '.$entry->reference_number));

        if ($this->amountMatches($entry->amount, $request->amount)) {
            $score += 50;
            $reasons[] = 'Exact amount matches';
        }

        $reference = collect([$payment?->reference_number, $request->supporting_reference, $request->obr_number, $request->dv_number])
            ->filter()
            ->first(fn (string $value) => $this->containsReference($text, $value));
        if ($reference) {
            $score += 35;
            $reasons[] = 'Reference number matches';
        }

        if ($this->containsText($text, $request->recipient)) {
            $score += 15;
            $reasons[] = 'Recipient matches';
        }

        if ($this->purposeMatches($text, $request->purpose)) {
            $score += 15;
            $reasons[] = 'Purpose matches';
        }

        $date = $payment?->payment_date ?? $request->requested_date;
        if ($date && $entry->transaction_date && abs($entry->transaction_date->diffInDays($date)) <= (int) config('bank_reconciliation.matching.date_window_days', 5)) {
            $score += 15;
            $reasons[] = 'Relevant date is within the matching window';
        }

        return ['disbursement' => $request, 'score' => $score, 'reasons' => $reasons];
    }

    private function amountMatches(mixed $bank, mixed $request): bool
    {
        return $bank !== null && $request !== null && bccomp((string) $bank, (string) $request, 2) === 0;
    }

    private function containsReference(string $text, string $reference): bool
    {
        $normalized = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $reference));
        return $normalized !== '' && str_contains(strtoupper(preg_replace('/[^a-zA-Z0-9]/', '', $text)), $normalized);
    }

    private function containsText(string $text, ?string $value): bool
    {
        $value = trim((string) $value);
        return $value !== '' && str_contains($text, strtolower($value));
    }

    private function purposeMatches(string $text, ?string $purpose): bool
    {
        $words = preg_split('/\s+/', strtolower(trim((string) $purpose)), -1, PREG_SPLIT_NO_EMPTY);
        $words = array_filter($words, fn (string $word) => strlen($word) >= 4);
        return count($words) > 0 && count(array_filter($words, fn (string $word) => str_contains($text, $word))) >= min(2, count($words));
    }
}
