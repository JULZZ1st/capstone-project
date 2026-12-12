<?php

namespace App\Http\Requests\Reports;

use App\Http\Requests\Concerns\ReadsScalarInput;
use App\Support\Authorization\ReportAccess;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use App\Support\Workspaces\WorkspaceValidationRules;

class ReportIndexRequest extends FormRequest
{
    use ReadsScalarInput;

    public function authorize(): bool
    {
        if (! $this->user()) {
            return false;
        }

        $routeTab = [
            'reports.financial' => 'financial', 'reports.financial-ledgers' => 'financial-ledgers',
            'reports.inventory' => 'inventory', 'reports.inventory.csv' => 'inventory', 'reports.inventory.pdf' => 'inventory', 'reports.audit' => 'audit',
            'reports.reconciliation' => 'reconciliation', 'reports.in-kind-audits' => 'in-kind-audits',
            'reports.philanthropy-roster' => 'philanthropy-roster',
            'reports.cashbook.summary.csv' => 'financial-ledgers', 'reports.cashbook.summary.pdf' => 'financial-ledgers',
        ][$this->route()?->getName()] ?? null;

        $routeTypeTab = [
            'bank-transactions' => 'reconciliation', 'cheque-pdc' => 'reconciliation',
            'fund-requests' => 'financial-ledgers', 'donations' => 'financial-ledgers',
        ][$this->route('type')] ?? null;
        $tab = $routeTab ?? $this->scalarInput('tab') ?? $routeTypeTab;
        $tab = [
            'cashbook' => 'financial-ledgers', 'bank-transactions' => 'reconciliation',
            'cheque-pdc' => 'reconciliation', 'bank-reconciliation' => 'reconciliation',
            'fund-requests' => 'financial-ledgers', 'donations' => 'financial-ledgers', 'donor-report' => 'philanthropy-roster',
        ][$tab] ?? $tab;
        return app(ReportAccess::class)->can($this->user(), (string) ($tab ?: app(ReportAccess::class)->allowedTabs($this->user())->first()));
    }

    public function rules(): array
    {
        return [
            'tab' => ['nullable', Rule::in(['cashbook', 'bank-transactions', 'cheque-pdc', 'bank-reconciliation', 'fund-requests', 'donations', 'inventory', 'in-kind-audits', 'donor-report', 'financial', 'financial-ledgers', 'audit', 'philanthropy-roster', 'reconciliation'])],
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
            'month' => ['nullable', 'integer', 'min:1', 'max:12'],
            'quarter' => ['nullable', 'integer', 'min:1', 'max:4'],
            'period_type' => ['nullable', Rule::in(['daily', 'monthly', 'quarterly', 'yearly', 'custom_range'])],
            'date' => ['nullable', 'date'],
            'search' => ['nullable', 'string', 'max:255'],
            'sort' => ['nullable', Rule::in(['highest', 'lowest', 'most_contributions', 'latest', 'oldest', 'name_asc', 'name_desc'])],
            'status' => ['nullable', 'string', 'max:40'],
            'transaction_type' => ['nullable', Rule::in(['all', 'deposit', 'withdrawal', 'cheque', 'pdc'])],
            'instrument' => ['nullable', Rule::in(['all', 'regular_cheque', 'pdc'])],
            'direction' => ['nullable', Rule::in(['all', 'incoming', 'outgoing'])],
            'bank_account' => ['nullable', Rule::in(config('bank_reconciliation.bank_accounts', []))],
            'from' => ['nullable', 'date'],
            'to' => ['nullable', 'date', 'after_or_equal:from'],
            'period_id' => ['nullable', 'integer', WorkspaceValidationRules::exists('bank_reconciliations')],
        ];
    }

    public function withValidator($validator): void
    {
        $validator->after(function ($validator): void {
            $isInventoryReport = $this->scalarInput('tab') === 'inventory'
                || in_array($this->route()?->getName(), ['reports.inventory.csv', 'reports.inventory.pdf', 'reports.inventory'], true);
            if ($this->input('period_type') === 'custom_range' && ! $isInventoryReport) {
                $validator->errors()->add('period_type', 'Custom date ranges are available for the inventory report.');
            }
            if ($isInventoryReport && $this->input('period_type') === 'custom_range') {
                if (! $this->filled('from')) {
                    $validator->errors()->add('from', 'Select a start date for the inventory report.');
                }
                if (! $this->filled('to')) {
                    $validator->errors()->add('to', 'Select an end date for the inventory report.');
                }
            }
        });
    }

    public function tab(): string
    {
        return [
            'cashbook' => 'financial-ledgers',
            'bank-transactions' => 'reconciliation',
            'cheque-pdc' => 'reconciliation',
            'bank-reconciliation' => 'reconciliation',
            'fund-requests' => 'financial-ledgers',
            'donations' => 'financial-ledgers',
            'donor-report' => 'philanthropy-roster',
        ][$this->reportType()] ?? ($this->reportType() ?: (string) app(ReportAccess::class)->allowedTabs($this->user())->first());
    }

    public function reportType(): string
    {
        return (string) ($this->validated('tab') ?? 'cashbook');
    }

    public function year(): int
    {
        return (int) ($this->validated('year') ?? now()->year);
    }

    public function month(): int
    {
        if ($this->periodType() === 'quarterly') {
            return (($this->quarter() - 1) * 3) + 1;
        }

        return (int) ($this->validated('month') ?? now()->month);
    }

    public function quarter(): int
    {
        return (int) ($this->validated('quarter') ?? (int) ceil(now()->month / 3));
    }

    public function periodType(): string
    {
        return $this->validated('period_type') ?? 'monthly';
    }

    public function reportDate(): string
    {
        return (string) ($this->validated('date') ?? now()->toDateString());
    }

    public function periodLabel(): string
    {
        return match ($this->periodType()) {
            'daily' => Carbon::parse($this->reportDate())->format('F j, Y'),
            'yearly' => (string) $this->year(),
            'quarterly' => sprintf('Q%d %d', $this->quarter(), $this->year()),
            'custom_range' => Carbon::parse((string) $this->from())->format('F j, Y').' – '.Carbon::parse((string) $this->to())->format('F j, Y'),
            default => Carbon::create($this->year(), $this->month(), 1)->format('F Y'),
        };
    }

    public function periodSuffix(): string
    {
        return match ($this->periodType()) {
            'daily' => Carbon::parse($this->reportDate())->format('Y-m-d'),
            'yearly' => (string) $this->year(),
            'quarterly' => sprintf('%04d-Q%d', $this->year(), $this->quarter()),
            'custom_range' => Carbon::parse((string) $this->from())->format('Y-m-d').'-'.Carbon::parse((string) $this->to())->format('Y-m-d'),
            default => sprintf('%04d-%02d', $this->year(), $this->month()),
        };
    }

    public function search(): ?string
    {
        return $this->validated('search');
    }

    public function sort(): ?string
    {
        return $this->validated('sort');
    }

    public function from(): ?string
    {
        return $this->validated('from');
    }

    public function to(): ?string
    {
        return $this->validated('to');
    }

    public function periodId(): ?int { return $this->validated('period_id') ? (int) $this->validated('period_id') : null; }

    public function status(): ?string { return $this->validated('status'); }

    public function transactionType(): ?string { return $this->validated('transaction_type'); }

    public function instrument(): ?string { return $this->validated('instrument'); }

    public function direction(): ?string { return $this->validated('direction'); }

    public function bankAccount(): ?string { return $this->validated('bank_account'); }

}
