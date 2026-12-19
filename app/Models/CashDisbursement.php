<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CashDisbursement extends Model
{
    use HasFactory;
    use Concerns\WorkspaceScoped;

    protected $fillable = [
        'workspace_id',
        'amount',
        'purpose',
        'expense_category',
        'request_type',
        'emergency_category',
        'recipient',
        'payee_address',
        'province',
        'city_municipality',
        'barangay',
        'payee_tin',
        'fund_source',
        'obr_number',
        'dv_number',
        'treasurer_certified_by',
        'treasurer_certified_at',
        'treasurer_certification_notes',
        'requested_date',
        'notes',
        'supporting_reference',
        'requested_by',
        'approved_by',
        'status',
        'signed_voucher_status',
        'signed_voucher_request_reason',
        'signed_voucher_requested_by',
        'signed_voucher_requested_at',
        'payment_status',
        'disbursed_at',
        'approved_at',
        'rejected_at',
        'rejection_reason',
        'voided_at',
        'voided_by',
        'void_reason',
        'created_at',
        'updated_at',
    ];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'requested_date' => 'date',
            'treasurer_certified_at' => 'datetime',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
            'voided_at' => 'datetime',
            'signed_voucher_requested_at' => 'datetime',
            'disbursed_at' => 'datetime',
        ];
    }

    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function treasurerCertifier(): BelongsTo
    {
        return $this->belongsTo(User::class, 'treasurer_certified_by');
    }

    public function hasTreasurerCertification(): bool
    {
        return $this->treasurer_certified_at !== null && $this->treasurer_certified_by !== null;
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }

    public function withdrawalMatch(): HasOne
    {
        return $this->hasOne(BankWithdrawalDisbursementMatch::class);
    }

    public function vouchers(): HasMany
    {
        return $this->hasMany(DisbursementVoucher::class, 'cash_disbursement_id');
    }

    public function latestVoucher(): HasOne
    {
        return $this->hasOne(DisbursementVoucher::class, 'cash_disbursement_id')->latestOfMany();
    }

    public function payment(): HasOne
    {
        return $this->hasOne(CashDisbursementPayment::class, 'cash_disbursement_id');
    }

    public function paymentAmount(): float
    {
        return (float) ($this->payment?->amount ?? 0);
    }

    public function hasRecordedPayment(): bool
    {
        if ($this->relationLoaded('payment')) {
            return $this->payment !== null;
        }

        return $this->payment()->exists();
    }

    public function isReleased(): bool
    {
        return $this->status === 'approved' && $this->hasRecordedPayment();
    }

    /**
     * The user-facing status is derived from the persisted workflow state and
     * the authoritative payment record. Database values remain unchanged.
     */
    public function statusPresentation(): array
    {
        if ($this->isVoided()) {
            return [
                'label' => 'Voided',
                'classes' => 'bg-slate-100 text-slate-700 ring-slate-200',
            ];
        }

        return match ($this->status) {
            'pending' => [
                'label' => 'Pending Approval',
                'classes' => 'bg-amber-100 text-amber-800 ring-amber-200',
            ],
            'approved' => $this->isReleased()
                ? [
                    'label' => 'Released',
                    'classes' => 'bg-emerald-100 text-emerald-800 ring-emerald-200',
                ]
                : [
                    'label' => 'Approved — Ready for Release',
                    'classes' => 'bg-blue-100 text-blue-800 ring-blue-200',
                ],
            'rejected' => [
                'label' => 'Rejected',
                'classes' => 'bg-red-100 text-red-800 ring-red-200',
            ],
            default => [
                'label' => ucfirst(str_replace('_', ' ', (string) $this->status)),
                'classes' => 'bg-slate-100 text-slate-700 ring-slate-200',
            ],
        };
    }

    public function remainingBalance(): float
    {
        return max(0, (float) $this->amount - $this->paymentAmount());
    }

    public function hasSignedVoucherForApproval(): bool
    {
        $voucher = $this->latestVoucher;

        return $voucher?->document_type === 'signed_voucher'
            && in_array($voucher->review_status, ['pending_review', 'reviewed', 'approved'], true)
            && in_array($voucher->mime_type, ['application/pdf', 'image/jpeg', 'image/png'], true)
            && \Illuminate\Support\Facades\Storage::disk($voucher->disk)->exists($voucher->path);
    }

    public function hasReviewedVoucher(): bool
    {
        return $this->latestVoucher?->review_status === 'reviewed'
            && $this->latestVoucher->reviewed_at !== null;
    }

    public function scopeApprovedActive($query)
    {
        return $query
            ->where('status', 'approved')
            ->whereNull('voided_at');
    }

    public function scopeEligibleForWithdrawalMatching($query, ?int $withdrawalId = null, ?string $throughDate = null, ?string $bankAccount = null)
    {
        return $query->approvedActive()
            ->whereHas('payment', fn ($payment) => $payment->whereIn('payment_method', ['bank_transfer', 'check']))
            ->when($throughDate, fn ($query, $date) => $query->whereHas('payment', fn ($payment) => $payment->whereDate('payment_date', '<=', $date)))
            ->when($bankAccount, fn ($query, $account) => $query->whereHas('payment', fn ($payment) => $payment->forBankAccount($account)))
            ->where(function ($query) use ($withdrawalId) {
                $query->whereDoesntHave('withdrawalMatch');
                if ($withdrawalId !== null) {
                    $query->orWhereHas('withdrawalMatch', fn ($match) => $match->where('bank_ledger_entry_id', $withdrawalId));
                }
            });
    }

    public function isCancellable(): bool
    {
        return $this->status === 'approved'
            && ! $this->isVoided()
            && $this->payment_status !== 'disbursed'
            && ! $this->payment()->exists()
            && ! $this->withdrawalMatch()->exists();
    }

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isVoided(): bool
    {
        return $this->voided_at !== null;
    }
}
