<?php

namespace App\Services\Reports;

use App\Models\ContributionItem;
use App\Models\InventoryCategory;
use App\Models\InventoryItem;
use App\Models\InventoryMovementReturn;
use App\Models\InventoryStockMovement;
use App\Models\InventorySubcategory;
use App\Services\Inventory\InventoryStockBalance;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

class InventoryReportBuilder
{
    /**
     * Build a period report from verified donation items, inventory movements,
     * and individual return records.
     *
     * @param  array{search?: string|null, category?: string|null, status?: string|null, period_type?: string, year?: int, month?: int, date?: string, from?: string|null, to?: string|null}  $filters
     * @return array<string, mixed>
     */
    public function build(array $filters = []): array
    {
        [$periodStart, $periodEnd, $periodLabel] = $this->period($filters);

        $items = InventoryItem::query()
            ->with(['subcategory:id,inventory_category_id,key,label', 'subcategory.category:id,key,label'])
            ->search($filters['search'] ?? null)
            ->category($filters['category'] ?? null)
            ->status($filters['status'] ?? null)
            ->get();
        $itemIds = $items->modelKeys();
        $categoryLabels = InventoryCategory::query()->pluck('label', 'key')->all();
        $subcategoryLabels = InventorySubcategory::query()->pluck('label', 'key')->all();
        foreach ($items as $item) {
            $item->setAttribute('category_label', $categoryLabels[$item->category] ?? str($item->category)->replace('_', ' ')->title()->toString());
            $item->setAttribute('subcategory_label', $item->subcategory?->label ?? 'Unclassified');
        }

        $items = match ($filters['sort'] ?? null) {
            'highest' => $items->sortByDesc('current_quantity'),
            'lowest' => $items->sortBy('current_quantity'),
            'name_desc' => $items->sortByDesc('name', SORT_NATURAL | SORT_FLAG_CASE),
            default => $items->sortBy([['category', 'asc'], ['name', 'asc']]),
        };

        $verifiedDonations = ContributionItem::query()
            ->with(['contribution.donor', 'contribution.verifier', 'contribution.creator', 'inventoryItem.subcategory.category'])
            ->whereHas('contribution', fn ($query) => $query
                ->where('type', 'in_kind')
                ->where('status', 'verified')
                ->whereBetween('received_at', [$periodStart, $periodEnd]))
            ->get();

        // Include verified contribution stock-ins and other recorded movements.
        // Pending/rejected contribution stock-ins are excluded from official reports.
        $allMovements = InventoryStockMovement::query()
            ->whereIn('inventory_item_id', $itemIds)
            ->with([
                'inventoryItem:id,sku,name,category,inventory_subcategory_id,unit,base_unit,base_unit_factor',
                'inventoryItem.subcategory:id,key,label,inventory_category_id',
                'inventoryItem.subcategory.category:id,key,label',
                'creator:id,name,first_name,last_name',
                'contributionItem.contribution.donor',
            ])
            ->orderBy('id')
            ->get();

        $allReturns = InventoryMovementReturn::query()
            ->whereHas('stockMovement', fn ($query) => $query->whereIn('inventory_item_id', $itemIds))
            ->with([
                'stockMovement.inventoryItem:id,sku,name,category,inventory_subcategory_id,unit,base_unit,base_unit_factor',
                'stockMovement.inventoryItem.subcategory:id,key,label,inventory_category_id',
                'stockMovement.inventoryItem.subcategory.category:id,key,label',
                'stockMovement.creator:id,name,first_name,last_name',
                'creator:id,name,first_name,last_name',
            ])
            ->orderBy('returned_at')
            ->orderBy('id')
            ->get();

        $categorySummary = [];
        $receivedRows = [];
        $receivedTotals = [];
        $releasedTotals = [];
        $returnedTotals = [];

        foreach ($items as $item) {
            $this->addSummaryQuantity(
                $categorySummary,
                $item->category,
                $item->category_label,
                $item->subcategory?->key ?? 'unclassified',
                $item->subcategory_label,
                $item->name,
                $item->sku ?? '',
                $item->base_unit ?: $item->unit,
                'received',
                0,
            );
        }

        foreach ($verifiedDonations as $donationItem) {
            $item = $donationItem->inventoryItem;
            $quantity = $this->donationBaseQuantity($donationItem);
            $unit = $donationItem->base_unit ?: ($item?->base_unit ?: $item?->unit ?: $donationItem->unit);
            $categoryKey = $item?->category ?? $donationItem->category;
            $category = $categoryLabels[$categoryKey] ?? $categoryKey;
            $subcategoryKey = $item?->subcategory?->key ?? $donationItem->subcategory ?? 'unclassified';
            $subcategory = $item?->subcategory?->label
                ?? $subcategoryLabels[$donationItem->subcategory] ?? $donationItem->subcategory ?? 'Unclassified';
            $donorName = $donationItem->contribution?->donor?->full_name ?: 'Anonymous';
            $reference = $donationItem->contribution?->official_receipt_number
                ?: $donationItem->contribution?->reference_number
                ?: 'CON-'.$donationItem->contribution_id;
            $receivedAt = $donationItem->contribution?->received_at;
            $sku = $item?->sku ?? '';

            $this->addSummaryQuantity($categorySummary, $categoryKey, $category, $subcategoryKey, $subcategory, $donationItem->name, $sku, $unit, 'received', $quantity);
            $receivedTotals[$unit] = ($receivedTotals[$unit] ?? 0) + $quantity;
            $receivedRows[] = [
                'date' => $receivedAt,
                'reference' => $reference,
                'donor' => $donorName,
                'item' => $donationItem->name,
                'sku' => $sku,
                'category' => $category,
                'subcategory' => $subcategory,
                'quantity' => $quantity,
                'unit' => $unit,
                'status' => 'Verified',
                'recorded_by' => $donationItem->contribution?->verifier?->name
                    ?? $donationItem->contribution?->creator?->name ?? 'Unknown',
            ];
        }

        $returnRows = $this->returnRowsForPeriod($allReturns, $periodStart, $periodEnd, $categoryLabels, $subcategoryLabels);
        foreach ($returnRows as $row) {
            $this->addSummaryQuantity($categorySummary, $row['category_key'], $row['category'], $row['subcategory_key'], $row['subcategory'], $row['item'], $row['sku'], $row['unit'], 'returned', $row['quantity']);
            $returnedTotals[$row['unit']] = ($returnedTotals[$row['unit']] ?? 0) + $row['quantity'];
        }

        $balanceByItem = [];
        foreach ($items as $item) {
            $balanceByItem[$item->id] = [
                'item_id' => $item->id,
                'item' => $item->name,
                'sku' => $item->sku,
                'category' => $item->category_label,
                'subcategory' => $item->subcategory_label,
                'unit' => $item->base_unit ?: $item->unit,
                'opening' => 0.0,
                'closing' => 0.0,
                'current_available' => (float) $item->current_quantity,
                'total_stock' => (float) $item->total_quantity,
            ];
        }

        $movementRows = [];
        $releasedRows = [];
        $releaseNetByItem = [];
        foreach ($allMovements as $movement) {
            $item = $movement->inventoryItem;
            if (! $item || ! isset($balanceByItem[$item->id])) {
                continue;
            }
            $contribution = $movement->contributionItem?->contribution;
            if ($movement->movement_type === 'stock_in' && $movement->contribution_item_id && $contribution?->status !== 'verified') {
                continue;
            }
            $eventDate = $this->movementDate($movement);
            if (! $eventDate) {
                continue;
            }

            $delta = (float) $movement->quantity_after - (float) $movement->quantity_before;
            if ($eventDate->gt($periodEnd)) {
                $releaseNetByItem[$item->id]['after'] = ($releaseNetByItem[$item->id]['after'] ?? 0) + $delta;
            } elseif ($eventDate->betweenIncluded($periodStart, $periodEnd)) {
                $releaseNetByItem[$item->id]['during'] = ($releaseNetByItem[$item->id]['during'] ?? 0) + $delta;
            }

            if (! $eventDate->betweenIncluded($periodStart, $periodEnd)) {
                continue;
            }

            $factor = max((float) ($item->base_unit_factor ?: 1), 0.0001);
            $quantity = (float) $movement->quantity;
            if (! ($movement->movement_type === 'stock_in' && $movement->contribution_item_id)) {
                $quantity *= $factor;
            }
            $unit = $item->base_unit ?: $item->unit;
            $categoryKey = $item->category;
            $category = $categoryLabels[$categoryKey] ?? $categoryKey;
            $subcategoryKey = $item->subcategory?->key ?? 'unclassified';
            $subcategory = $item->subcategory?->label ?? 'Unclassified';
            $source = $movement->movement_type === 'stock_in' && $contribution
                ? ($contribution->donor?->full_name ?: 'Anonymous donor')
                : str($movement->reason)->replace('_', ' ')->title()->toString();
            $movementType = match ($movement->movement_type) {
                'stock_in' => 'Stock In',
                'stock_out' => 'Stock Out',
                'return' => 'Return',
                default => str($movement->movement_type)->replace('_', ' ')->title()->toString(),
            };
            $reference = $movement->movement_type === 'stock_in' && $contribution
                ? ($contribution->official_receipt_number ?: $contribution->reference_number ?: $movement->transaction_reference)
                : ($movement->transaction_reference ?: $movement->reference_number ?: 'MOV-'.$movement->id);
            $recordedBy = $movement->creator?->name
                ?: trim(($movement->creator?->first_name ?? '').' '.($movement->creator?->last_name ?? ''));
            $row = [
                'date' => $eventDate,
                'reference' => $reference,
                'item' => $item->name,
                'sku' => $item->sku,
                'category' => $category,
                'subcategory' => $subcategory,
                'movement_type' => $movementType,
                'quantity' => $quantity,
                'unit' => $unit,
                'balance' => (float) $movement->quantity_after,
                'purpose_source' => $source,
                'recorded_by' => $recordedBy ?: 'Unknown',
                'remarks' => $movement->remarks,
            ];
            $movementRows[] = $row;

            if ($movement->movement_type === 'stock_out') {
                $this->addSummaryQuantity($categorySummary, $categoryKey, $category, $subcategoryKey, $subcategory, $item->name, $item->sku, $unit, 'released', $quantity);
                $releasedTotals[$unit] = ($releasedTotals[$unit] ?? 0) + $quantity;
                $releasedRows[] = $row;
            }
        }

        foreach ($items as $item) {
            $balances = $releaseNetByItem[$item->id] ?? [];
            $closing = (float) $item->current_quantity - (float) ($balances['after'] ?? 0);
            $opening = $closing - (float) ($balances['during'] ?? 0);
            $balanceByItem[$item->id]['opening'] = round($opening, 4);
            $balanceByItem[$item->id]['closing'] = round($closing, 4);
        }

        $summary = InventoryItem::query()->active()->selectRaw(<<<'SQL'
            COUNT(*) as total_items,
            SUM(CASE WHEN current_quantity <= 0 THEN 1 ELSE 0 END) as out_of_stock,
            SUM(CASE WHEN current_quantity > 0 AND current_quantity <= minimum_reserve_quantity THEN 1 ELSE 0 END) as low_stock,
            SUM(CASE WHEN current_quantity > minimum_reserve_quantity THEN 1 ELSE 0 END) as in_stock
        SQL)->first();

        uasort($categorySummary, fn ($a, $b) => strcasecmp($a['label'], $b['label']));
        foreach ($categorySummary as &$category) {
            uasort($category['subcategories'], fn ($a, $b) => strcasecmp($a['label'], $b['label']));
            $categoryTotals = [];
            foreach ($category['subcategories'] as &$subcategory) {
                ksort($subcategory['items']);
                $subcategoryTotals = [];
                foreach ($subcategory['items'] as $summaryItem) {
                    $unit = $summaryItem['unit'];
                    foreach (['received', 'released', 'returned'] as $kind) {
                        $subcategoryTotals[$unit][$kind] = ($subcategoryTotals[$unit][$kind] ?? 0) + $summaryItem[$kind];
                        $categoryTotals[$unit][$kind] = ($categoryTotals[$unit][$kind] ?? 0) + $summaryItem[$kind];
                    }
                }
                $subcategory['totals'] = $subcategoryTotals;
            }
            unset($subcategory);
            $category['totals'] = $categoryTotals;
        }
        unset($category);

        usort($movementRows, fn ($a, $b) => $a['date'] <=> $b['date']);
        usort($releasedRows, fn ($a, $b) => $a['date'] <=> $b['date']);
        usort($receivedRows, fn ($a, $b) => $a['date'] <=> $b['date']);

        $currentAvailableByUnit = [];
        foreach ($items as $item) {
            $unit = $item->base_unit ?: $item->unit;
            $currentAvailableByUnit[$unit] = ($currentAvailableByUnit[$unit] ?? 0) + (float) $item->current_quantity;
        }

        return [
            'items' => $items,
            'summary' => $summary,
            'category_summary' => $categorySummary,
            'received_donations' => collect($receivedRows),
            'released_items' => collect($releasedRows),
            'returned_items' => $returnRows,
            'movements' => collect($movementRows),
            'balances' => collect(array_values($balanceByItem)),
            'movement_totals' => [
                'in_kind_received' => $this->totalsLabel($receivedTotals),
                'stock_in' => $this->totalsLabel($receivedTotals),
                'stock_out' => $this->totalsLabel($releasedTotals),
                'returned' => $this->totalsLabel($returnedTotals),
                'current_stock' => (float) $items->sum('current_quantity'),
                'current_available_stock' => $this->totalsLabel($currentAvailableByUnit),
                'total_stock' => (float) $items->sum('total_quantity'),
                'available_stock' => (float) collect($balanceByItem)->sum('closing'),
                'low_stock' => (int) InventoryItem::query()->active()->lowStock()->count(),
                'critical_stock' => (int) InventoryItem::query()->active()->criticalStock()->count(),
                'expired' => (int) InventoryItem::query()->expired()->count(),
            ],
            'period' => $periodStart,
            'period_end' => $periodEnd,
            'period_label' => $periodLabel,
            'generated_at' => now(),
            'filters' => $filters,
        ];
    }

    private function period(array $filters): array
    {
        $periodType = $filters['period_type'] ?? 'monthly';
        if ($periodType === 'custom_range') {
            $start = Carbon::parse($filters['from'] ?? now()->startOfMonth()->toDateString())->startOfDay();
            $end = Carbon::parse($filters['to'] ?? now()->toDateString())->endOfDay();

            return [$start, $end, $start->format('M j, Y').' – '.$end->format('M j, Y')];
        }

        $year = (int) ($filters['year'] ?? now()->year);
        $month = (int) ($filters['month'] ?? now()->month);
        if ($periodType === 'quarterly') {
            $month = (int) (ceil($month / 3) * 3 - 2);
        }
        $start = match ($periodType) {
            'daily' => Carbon::parse($filters['date'] ?? now()->toDateString())->startOfDay(),
            'yearly' => Carbon::create($year, 1, 1)->startOfYear(),
            'quarterly' => Carbon::create($year, $month, 1)->startOfQuarter(),
            default => Carbon::create($year, $month, 1)->startOfMonth(),
        };
        $end = match ($periodType) {
            'daily' => $start->copy()->endOfDay(),
            'yearly' => $start->copy()->endOfYear(),
            'quarterly' => $start->copy()->endOfQuarter(),
            default => $start->copy()->endOfMonth(),
        };
        $label = match ($periodType) {
            'daily' => $start->format('F j, Y'),
            'yearly' => $start->format('Y'),
            'quarterly' => sprintf('Q%d %d', (int) ceil($month / 3), $year),
            default => $start->format('F Y'),
        };

        return [$start, $end, $label];
    }

    private function donationBaseQuantity(ContributionItem $item): float
    {
        return round((float) ($item->equivalent_quantity
            ?? ((float) $item->quantity * (float) ($item->conversion_factor ?: 1))), 4);
    }

    private function addSummaryQuantity(array &$summary, string $categoryKey, string $category, string $subcategoryKey, string $subcategory, string $name, string $sku, string $unit, string $kind, float $quantity): void
    {
        $categoryKey = $categoryKey ?: 'other';
        $subcategoryKey = $subcategoryKey ?: 'unclassified';
        $itemKey = strtolower($name.'|'.$sku.'|'.$unit);
        $summary[$categoryKey] ??= ['label' => $category, 'subcategories' => []];
        $summary[$categoryKey]['subcategories'][$subcategoryKey] ??= ['label' => $subcategory, 'items' => []];
        $summary[$categoryKey]['subcategories'][$subcategoryKey]['items'][$itemKey] ??= [
            'item' => $name,
            'sku' => $sku,
            'unit' => $unit,
            'received' => 0.0,
            'released' => 0.0,
            'returned' => 0.0,
        ];
        $summary[$categoryKey]['subcategories'][$subcategoryKey]['items'][$itemKey][$kind] += $quantity;
    }

    private function movementDate(InventoryStockMovement $movement): ?Carbon
    {
        if ($movement->movement_type === 'stock_in' && $movement->contributionItem?->contribution?->received_at) {
            return Carbon::parse($movement->contributionItem->contribution->received_at);
        }

        $date = $movement->processed_at ?? $movement->created_at;

        return $date ? Carbon::parse($date) : null;
    }

    private function returnRowsForPeriod(Collection $returns, Carbon $start, Carbon $end, array $categoryLabels, array $subcategoryLabels): Collection
    {
        $cumulativeByLoan = [];
        $rows = [];

        foreach ($returns as $return) {
            $loan = $return->stockMovement;
            $item = $loan?->inventoryItem;
            if (! $loan || ! $item) {
                continue;
            }
            $loanId = (int) $loan->id;
            $cumulativeByLoan[$loanId] = ($cumulativeByLoan[$loanId] ?? 0) + (float) $return->quantity;
            $date = Carbon::parse($return->returned_at);
            if (! $date->betweenIncluded($start, $end)) {
                continue;
            }
            $factor = max((float) ($item->base_unit_factor ?: 1), 0.0001);
            $rows[] = [
                'date' => $date,
                'reference' => $return->reference_number ?: 'RET-'.$return->id,
                'original_reference' => $loan->transaction_reference ?: $loan->reference_number ?: 'MOV-'.$loan->id,
                'item' => $item->name,
                'sku' => $item->sku,
                'category' => $categoryLabels[$item->category] ?? $item->category,
                'category_key' => $item->category,
                'subcategory' => $item->subcategory?->label ?? 'Unclassified',
                'subcategory_key' => $item->subcategory?->key ?? 'unclassified',
                'issued_quantity' => round((float) $loan->quantity * $factor, 4),
                'quantity' => round((float) $return->quantity * $factor, 4),
                'outstanding_quantity' => round(max(0, (float) $loan->quantity - $cumulativeByLoan[$loanId]) * $factor, 4),
                'unit' => $item->base_unit ?: $item->unit,
                'condition' => ucfirst($return->item_condition ?? 'good'),
                'recorded_by' => $return->creator?->name
                    ?: trim(($return->creator?->first_name ?? '').' '.($return->creator?->last_name ?? '')) ?: 'Unknown',
                'remarks' => $return->remarks,
            ];
        }

        return collect($rows);
    }

    private function totalsLabel(array $totals): string
    {
        if ($totals === []) {
            return '0';
        }

        ksort($totals);

        return collect($totals)
            ->map(fn (float $quantity, string $unit): string => number_format($quantity, 2).' '.$unit)
            ->implode(' · ');
    }
}
