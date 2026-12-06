<?php

namespace App\Services\Disbursements;

use App\Models\CashDisbursement;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecordDisbursementPayment
{
    public function handle(CashDisbursement $disbursement, array $data, User $releaser)
    {
        return DB::transaction(function () use ($disbursement, $data, $releaser) {
            $disbursement = CashDisbursement::query()->lockForUpdate()->findOrFail($disbursement->id);

            if ($disbursement->status !== 'approved' || $disbursement->isVoided()) {
                throw ValidationException::withMessages(['disbursement' => 'Only approved, active fund requests can be marked as disbursed.']);
            }

            if ($disbursement->payment()->exists() || $disbursement->payment_status === 'disbursed') {
                throw ValidationException::withMessages(['disbursement' => 'This fund request already has an actual payment recorded.']);
            }

            if ($data['payment_method'] !== 'bank_transfer' && $disbursement->withdrawalMatch()->lockForUpdate()->exists()) {
                throw ValidationException::withMessages([
                    'payment_method' => 'A bank-matched fund request must be paid by bank transfer.',
                ]);
            }

            $difference = abs((float) $data['amount'] - (float) $disbursement->amount);
            if ($difference >= 0.005) {
                throw ValidationException::withMessages(['amount' => 'The recorded payment must equal the approved request amount. Partial payments are not supported by the current workflow.']);
            }

            $payment = $disbursement->payment()->create([
                'bank_account' => in_array($data['payment_method'], ['bank_transfer', 'check'], true)
                    ? ($data['bank_account'] ?? config('bank_reconciliation.bank_accounts.0'))
                    : null,
                'payment_date' => $data['payment_date'],
                'amount' => $data['amount'],
                'payment_method' => $data['payment_method'],
                'instrument_type' => $data['payment_method'] === 'check' ? ($data['instrument_type'] ?? null) : null,
                'maturity_date' => $data['payment_method'] === 'check' && ($data['instrument_type'] ?? null) === 'pdc' ? ($data['maturity_date'] ?? null) : null,
                'reference_number' => $data['reference_number'] ?? null,
                'released_by' => $releaser->id,
                'released_at' => now(),
            ]);

            if (($data['supporting_document'] ?? null) !== null) {
                $document = $data['supporting_document'];
                $payment->forceFill([
                    'supporting_document_path' => $document->store('disbursements/payments/'.$payment->id, 'local'),
                    'supporting_document_original_name' => $document->getClientOriginalName(),
                    'supporting_document_mime_type' => $document->getMimeType(),
                    'supporting_document_size' => $document->getSize(),
                ])->save();
            }

            $disbursement->forceFill([
                'payment_status' => 'disbursed',
                'disbursed_at' => now(),
            ])->save();

            SecurityActivityEvent::query()->create([
                'user_id' => $disbursement->requested_by,
                'actor_id' => $releaser->id,
                'action' => 'disbursement_payment_recorded',
                'summary' => "{$releaser->name} recorded actual payment for fund request #{$disbursement->id}.",
                'metadata' => [
                    'disbursement_id' => $disbursement->id,
                    'payment_id' => $payment->id,
                    'amount' => $payment->amount,
                    'payment_date' => $payment->payment_date?->toDateString(),
                    'payment_method' => $payment->payment_method,
                    'reference_number' => $payment->reference_number,
                    'released_at' => $payment->released_at?->toIso8601String(),
                ],
                'ip_address' => request()->ip(),
                'occurred_at' => now(),
            ]);

            return $payment;
        });
    }
}
