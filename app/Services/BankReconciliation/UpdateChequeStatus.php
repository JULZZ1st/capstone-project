<?php

namespace App\Services\BankReconciliation;

use App\Models\Contribution;
use App\Models\CashDisbursementPayment;
use App\Models\SecurityActivityEvent;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Carbon;

class UpdateChequeStatus
{
    private const TRANSITIONS = [
        'Received' => ['Deposited', 'Pending Clearance', 'Cancelled'],
        'Deposited' => ['Pending Clearance', 'Cleared', 'Bounced', 'Cancelled'],
        'Pending Clearance' => ['Cleared', 'Bounced', 'Cancelled'],
        'Issued' => ['Pending Clearance', 'Cleared', 'Bounced', 'Cancelled'],
    ];

    public function __construct(private readonly ClearIncomingCheque $clearIncomingCheque)
    {
    }

    public function incoming(Contribution $contribution, array $data, User $user): Contribution
    {
        return DB::transaction(fn () => $this->update($contribution->newQuery()->lockForUpdate()->findOrFail($contribution->id), $data, $user, 'incoming'));
    }

    public function outgoing(CashDisbursementPayment $payment, array $data, User $user): CashDisbursementPayment
    {
        return DB::transaction(fn () => $this->update($payment->newQuery()->lockForUpdate()->findOrFail($payment->id), $data, $user, 'outgoing'));
    }

    public function currentStatusFor(Contribution|CashDisbursementPayment $record, string $direction): string
    {
        return $this->currentStatus($record, $direction);
    }

    public function availableStatusesFor(Contribution|CashDisbursementPayment $record, string $direction): array
    {
        $current = $this->currentStatus($record, $direction);
        $directionMismatch = $direction === 'incoming'
            ? $current === 'Issued'
            : in_array($current, ['Received', 'Deposited'], true);

        return $directionMismatch ? [] : (self::TRANSITIONS[$current] ?? []);
    }

    private function update(Contribution|CashDisbursementPayment $record, array $data, User $user, string $direction): Contribution|CashDisbursementPayment
    {
        $current = $this->currentStatus($record, $direction);
        $next = $data['status'];
        $directionMismatch = $direction === 'incoming'
            ? $current === 'Issued' || $next === 'Issued'
            : in_array($current, ['Received', 'Deposited'], true) || in_array($next, ['Received', 'Deposited'], true);
        if ($directionMismatch) {
            throw ValidationException::withMessages(['status' => 'The selected status is not valid for this cheque direction.']);
        }
        if ($record->instrument_type === 'pdc'
            && in_array($next, ['Deposited', 'Pending Clearance', 'Cleared'], true)
            && $record->maturity_date !== null
            && Carbon::parse($data['status_date'])->lt($record->maturity_date)) {
            throw ValidationException::withMessages(['status_date' => 'A Post-Dated Cheque cannot be deposited or cleared before its maturity date.']);
        }
        if (! in_array($next, self::TRANSITIONS[$current] ?? [], true)) {
            throw ValidationException::withMessages(['status' => "The cheque cannot move from {$current} to {$next}. Final statuses require an audited correction workflow."]);
        }

        $record->forceFill([
            'cheque_status' => $next,
            'cheque_status_date' => $data['status_date'],
            'cheque_status_reference' => $data['status_reference'],
            'cheque_status_explanation' => $data['explanation'],
            'cheque_status_updated_by' => $user->id,
            'cheque_status_updated_at' => now(),
        ])->save();

        $document = $data['supporting_document'] ?? null;
        if ($document !== null) {
            $path = $document->store('bank-reconciliations/cheques/'.$direction.'/'.$record->id, 'local');
            if (! is_string($path) || $path === '') {
                throw new \RuntimeException('The cheque status document could not be stored.');
            }

            $record->forceFill([
                'cheque_status_document_path' => $path,
                'cheque_status_document_original_name' => $document->getClientOriginalName(),
                'cheque_status_document_mime_type' => $document->getMimeType(),
                'cheque_status_document_size' => $document->getSize(),
                'cheque_status_document_uploaded_by' => $user->id,
                'cheque_status_document_uploaded_at' => now(),
            ])->save();
        }

        if ($direction === 'incoming' && $next === 'Cleared') {
            $this->clearIncomingCheque->handle($record, $data, $user);
        }

        SecurityActivityEvent::query()->create([
            'actor_id' => $user->id,
            'action' => 'cheque_status_updated',
            'summary' => "{$user->name} changed ".(preg_match('/^[aeiou]/i', $direction) ? 'an' : 'a')." {$direction} cheque from {$current} to {$next}.",
            'metadata' => ['direction' => $direction, 'record_id' => $record->id, 'from' => $current, 'to' => $next, 'status_date' => $data['status_date'], 'reference' => $data['status_reference'], 'explanation' => $data['explanation'], 'supporting_document' => $document?->getClientOriginalName()],
            'occurred_at' => now(),
        ]);

        return $record;
    }

    private function currentStatus(Contribution|CashDisbursementPayment $record, string $direction): string
    {
        if (filled($record->cheque_status)) return $record->cheque_status;
        if ($direction === 'incoming') return $record->ledgerEntry?->status === 'reconciled' ? 'Cleared' : ($record->bank_deposit_date ? 'Deposited' : 'Received');
        return $record->disbursement?->withdrawalMatch()->exists() ? 'Cleared' : 'Issued';
    }
}
