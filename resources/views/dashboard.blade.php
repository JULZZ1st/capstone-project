@extends('layouts.app')

@section('title', 'Dashboard | '.config('dashboard.barangay_name'))
@section('page-title', 'Dashboard')

@section('content')
    @php
        $summary = $dashboard['summary'];
        $greetingUser = auth()->user();
        $greetingName = $greetingUser?->hasRole('admin')
            ? 'Admin'
            : ($greetingUser?->last_name ?: $greetingUser?->name ?: 'there');
    @endphp

    <div class="space-y-6">
        <div class="flex flex-col gap-4 rounded-2xl border border-slate-200 bg-white p-5 shadow-sm sm:flex-row sm:items-center sm:justify-between">
            <div>
                <p class="text-sm text-slate-500">{{ now()->format('l, F j, Y') }}</p>
                <h2 class="mt-1 text-2xl font-bold text-slate-950">Welcome back, {{ $greetingName }}! <span aria-hidden="true">👋</span></h2>
                <p class="mt-1 text-sm text-slate-500">Here's what's happening across donation operations today.</p>
            </div>
            <a href="{{ route('dashboard') }}" class="inline-flex items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 py-2.5 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                <x-icon name="refresh" class="h-4 w-4" />
                Refresh
            </a>
        </div>

        <section class="grid gap-4 sm:grid-cols-2 xl:grid-cols-5" aria-label="Dashboard summary">
            <x-dashboard.summary-card label="Total Cash Ledger" :value="'₱'.number_format((float) $summary['total_cash_ledger'], 2)" description="Verified cash donations." icon="wallet" tone="positive" :href="route('donations.index', ['type' => 'cash'])" />
            <x-dashboard.summary-card label="Actual Payments Released" :value="'₱'.number_format((float) $dashboard['disbursements']['total_disbursed'], 2)" description="Recorded payments for approved requests." icon="banknotes" tone="warning" :href="route('disbursements.index')" />
            <x-dashboard.summary-card label="Pending Cash Verification" :value="number_format($summary['pending_cash_verification'])" description="Cash entries awaiting audit." icon="clock" tone="warning" :href="route('donations.index', ['type' => 'cash', 'status' => 'pending'])" />
            <x-dashboard.summary-card label="In-Kind Batches" :value="number_format($summary['in_kind_batches'])" description="Inventory records currently tracked." icon="cube" tone="info" :href="route('inventory.index')" />
            <x-dashboard.summary-card label="Registered Donors" :value="number_format($summary['registered_donors'])" description="Donor profiles available." icon="users" tone="purple" :href="route('donors.index')" />
        </section>

        <section class="grid items-stretch gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Recent activity">
            <x-dashboard.panel title="Recent Donations" subtitle="Latest donation records." icon="heart" tone="rose" class="flex h-full min-h-0 flex-col">
                <div class="max-h-72 min-h-0 flex-1 overflow-y-auto pr-1" data-dashboard-scroll-list>
                    @if ($dashboard['recent_donations']->isEmpty())
                        <x-dashboard.empty-state icon="heart" message="No donations recorded yet." action="{{ route('donations.index') }}" action-label="View Donations" />
                    @else
                        <ul class="divide-y divide-slate-100">
                            @foreach ($dashboard['recent_donations'] as $donation)
                                <li>
                                    @php($donationModalId = 'dashboard-donation-'.$donation->id)
                                    <button type="button" data-dialog-open="{{ $donationModalId }}" class="flex w-full items-center gap-3 rounded-lg px-2 py-3 text-left transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-500 first:pt-0 last:pb-0">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-semibold text-blue-700">{{ strtoupper(substr((string) ($donation->donor?->full_name ?? '?'), 0, 1)) }}</span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-medium text-slate-950">{{ $donation->donor?->full_name ?? 'Unknown donor' }}</span>
                                            <span class="block truncate text-xs text-slate-600">{{ config("donations.types.{$donation->type}") }} · {{ optional($donation->received_at ?? $donation->created_at)->format('M d, Y') }}</span>
                                        </span>
                                        @if ($donation->type === 'cash')
                                            <span class="shrink-0 text-xs font-semibold text-slate-950"><x-format.currency :value="$donation->amount" /></span>
                                        @else
                                            <span class="shrink-0 text-xs font-semibold text-slate-950">{{ number_format($donation->items_count) }} item(s)</span>
                                        @endif
                                    </button>
                                    <x-dashboard.activity-detail-modal :id="$donationModalId" title="{{ $donation->donor?->full_name ?? 'Unknown donor' }}" subtitle="{{ config("donations.types.{$donation->type}") }} contribution" event="Recent donation" :details="['Donation ID' => '#'.str_pad((string) $donation->id, 5, '0', STR_PAD_LEFT), 'Status' => ucfirst($donation->status ?? 'Recorded'), 'Amount / Items' => $donation->type === 'cash' ? '₱'.number_format((float) $donation->amount, 2) : number_format($donation->items_count).' item(s)']" :date="$donation->received_at ?? $donation->created_at" />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </x-dashboard.panel>

            <x-dashboard.panel title="Recent Requests" subtitle="Latest fund requests." icon="banknotes" tone="info" class="flex h-full min-h-0 flex-col">
                <div class="max-h-72 min-h-0 flex-1 overflow-y-auto pr-1" data-dashboard-scroll-list>
                    @if ($dashboard['disbursements']['recent']->isEmpty())
                        <x-dashboard.empty-state icon="banknotes" message="No requests have been recorded yet." action="{{ route('disbursements.index') }}" action-label="View Requests" />
                    @else
                        <ul class="divide-y divide-slate-100">
                            @foreach ($dashboard['disbursements']['recent'] as $request)
                                <li>
                                    @php($requestModalId = 'dashboard-request-'.$request->id)
                                    <button type="button" data-dialog-open="{{ $requestModalId }}" class="flex w-full items-start gap-3 rounded-lg px-2 py-3 text-left transition hover:bg-slate-50 focus:outline-none focus:ring-2 focus:ring-blue-500 first:pt-0 last:pb-0">
                                        <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-blue-100 text-xs font-semibold text-blue-700">₱</span>
                                        <span class="min-w-0 flex-1">
                                            <span class="block truncate text-sm font-medium text-slate-950" title="{{ $request->purpose }}">{{ $request->purpose }}</span>
                                            <span class="block truncate text-xs text-slate-600">{{ $request->requester->name }} · {{ ucfirst($request->status) }}</span>
                                        </span>
                                        <span class="shrink-0 text-xs font-semibold text-slate-950"><x-format.currency :value="$request->amount" /></span>
                                    </button>
                                    <x-dashboard.activity-detail-modal :id="$requestModalId" :title="$request->purpose" subtitle="Fund request" event="Recent request" :details="['Request ID' => '#'.$request->id, 'Requester' => $request->requester->name, 'Status' => ucfirst($request->status), 'Amount' => '₱'.number_format((float) $request->amount, 2)]" :date="$request->created_at" />
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </x-dashboard.panel>

            <x-dashboard.panel title="System Log Activity" subtitle="Recent operational records." icon="terminal" tone="info" class="flex h-full min-h-0 flex-col">
                <div class="max-h-72 min-h-0 flex-1 overflow-y-auto pr-1" data-dashboard-scroll-list>
                    <x-dashboard.activity-list :items="$dashboard['system_log_activity']" />
                </div>
            </x-dashboard.panel>
        </section>
    </div>
@endsection
