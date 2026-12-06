<?php

namespace App\Models;

use App\Models\Concerns\WorkspaceScoped;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashDisbursementPayment extends Model
{
    use WorkspaceScoped;

    protected $fillable = [
        'workspace_id',
        'bank_account',
        'cash_disbursement_id',
        'payment_date',
        'amount',
        'payment_method',
        'instrument_type',
        'maturity_date',
        'reference_number',
        'released_by',
        'released_at',
        'supporting_document_path', 'supporting_document_original_name', 'supporting_document_mime_type', 'supporting_document_size',
        'cheque_status', 'cheque_status_date', 'cheque_status_reference', 'cheque_status_explanation',
        'cheque_status_updated_by', 'cheque_status_updated_at',
        'cheque_status_document_path', 'cheque_status_document_original_name', 'cheque_status_document_mime_type',
        'cheque_status_document_size', 'cheque_status_document_uploaded_by', 'cheque_status_document_uploaded_at',
    ];

    protected function casts(): array
    {
        return [
            'payment_date' => 'date',
            'maturity_date' => 'date',
            'amount' => 'decimal:2',
            'released_at' => 'datetime',
            'cheque_status_date' => 'date',
            'cheque_status_updated_at' => 'datetime',
            'cheque_status_document_uploaded_at' => 'datetime',
        ];
    }

    public function disbursement(): BelongsTo
    {
        return $this->belongsTo(CashDisbursement::class, 'cash_disbursement_id');
    }

    public function releaser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'released_by');
    }

    public function scopeForBankAccount($query, ?string $bankAccount)
    {
        $primary = config('bank_reconciliation.bank_accounts.0');

        return $query->where(function ($query) use ($bankAccount, $primary) {
            $query->where('bank_account', $bankAccount);
            if ($bankAccount === $primary) {
                $query->orWhereNull('bank_account');
            }
        });
    }

    public function instrumentTypeLabel(): string
    {
        return match ($this->instrument_type) {
            'regular_cheque' => 'Regular Cheque',
            'pdc' => 'Post-Dated Cheque (PDC)',
            default => 'Not classified',
        };
    }
}
