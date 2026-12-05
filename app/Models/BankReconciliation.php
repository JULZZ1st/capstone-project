<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BankReconciliation extends Model
{
    use HasFactory;
    use Concerns\WorkspaceScoped;

    protected $fillable = [
        'workspace_id',
        'bank_account',
        'date',
        'period_start',
        'period_end',
        'opening_balance',
        'book_opening_balance',
        'bank_ending_balance',
        'cash_in',
        'cash_out',
        'calculated_bank_cash_in',
        'calculated_bank_cash_out',
        'financial_ledger_cash_in',
        'financial_ledger_cash_out',
        'closing_balance',
        'financial_ledger_ending_balance',
        'reconciliation_difference',
        'accounting_adjustment',
        'adjusted_bank_balance',
        'adjusted_book_balance',
        'unresolved_discrepancy_amount',
        'status',
        'prepared_by', 'submitted_at', 'approved_by', 'approved_at', 'rejection_reason',
        'correction_requested_by', 'correction_requested_at', 'correction_count',
        'locked_by',
        'locked_at',
        'calculated_at',
        'notes',
        'statement_source', 'statement_document_path', 'statement_document_original_name',
        'statement_document_mime_type', 'statement_document_size', 'statement_document_uploaded_by',
        'statement_document_uploaded_at',
        'annex11_configuration_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'date' => 'date',
            'period_start' => 'date',
            'period_end' => 'date',
            'opening_balance' => 'decimal:2',
            'book_opening_balance' => 'decimal:2',
            'bank_ending_balance' => 'decimal:2',
            'cash_in' => 'decimal:2',
            'cash_out' => 'decimal:2',
            'calculated_bank_cash_in' => 'decimal:2',
            'calculated_bank_cash_out' => 'decimal:2',
            'financial_ledger_cash_in' => 'decimal:2',
            'financial_ledger_cash_out' => 'decimal:2',
            'closing_balance' => 'decimal:2',
            'financial_ledger_ending_balance' => 'decimal:2',
            'reconciliation_difference' => 'decimal:2',
            'accounting_adjustment' => 'decimal:2',
            'adjusted_bank_balance' => 'decimal:2',
            'adjusted_book_balance' => 'decimal:2',
            'unresolved_discrepancy_amount' => 'decimal:2',
            'locked_at' => 'datetime',
            'calculated_at' => 'datetime',
            'submitted_at' => 'datetime',
            'approved_at' => 'datetime',
            'correction_requested_at' => 'datetime',
            'statement_document_uploaded_at' => 'datetime',
            'annex11_configuration_snapshot' => 'array',
        ];
    }

    public function isLocked(): bool
    {
        return in_array($this->status, ['locked', 'approved_locked'], true) || $this->locked_at !== null;
    }

    public function discrepancies()
    {
        return $this->hasMany(ReconciliationDiscrepancy::class);
    }

    public function preparer() { return $this->belongsTo(User::class, 'prepared_by'); }
    public function statementUploader() { return $this->belongsTo(User::class, 'statement_document_uploaded_by'); }
    public function approver() { return $this->belongsTo(User::class, 'approved_by'); }

    public function isDraft(): bool { return $this->status === 'draft'; }
    public function isReadyForReview(): bool { return $this->status === 'ready_for_review'; }
    public function isApproved(): bool { return $this->status === 'approved_locked' || $this->isLocked(); }
}
