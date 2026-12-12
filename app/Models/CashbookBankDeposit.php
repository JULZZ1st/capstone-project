<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class CashbookBankDeposit extends Model
{
    use Concerns\WorkspaceScoped;

    protected $fillable = ['workspace_id', 'created_by', 'source_contribution_id', 'deposit_date', 'amount', 'reference_number', 'bank_account', 'remarks', 'supporting_document_path', 'supporting_document_original_name', 'supporting_document_mime_type', 'supporting_document_size'];

    protected function casts(): array { return ['deposit_date' => 'date', 'amount' => 'decimal:2']; }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function sourceContribution(): BelongsTo { return $this->belongsTo(Contribution::class, 'source_contribution_id'); }
    public function bankLedgerEntry(): HasOne { return $this->hasOne(BankLedgerEntry::class); }
}
