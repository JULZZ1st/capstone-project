@extends('layouts.app')

@section('title', 'Fund Requests')
@section('page-title', 'Fund Requests')

@section('content')
    <div class="space-y-4">
        <form method="GET" action="{{ route('disbursements.index') }}" class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
            <div class="min-w-0 lg:max-w-sm lg:flex-1">
                <div class="relative">
                    <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                    <input id="fund-request-search" name="search" type="search" value="{{ $fundRequestSearch }}" placeholder="Search Recipient / Payee" autocomplete="off" aria-label="Search Recipient / Payee" class="ui-control block h-10 w-full border-2 border-slate-300 bg-white py-2 pl-9 pr-3 shadow-sm transition placeholder:text-slate-400 focus:border-violet-500 focus:outline-none focus:ring-2 focus:ring-violet-500/20">
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <select id="fund-request-status" name="status" aria-label="Status" onchange="this.form.submit()" class="ui-control ui-select--compact h-10 w-56 py-2 sm:w-64">
                    <option value="">All statuses</option>
                    <option value="pending" @selected($fundRequestStatus === 'pending')>Pending Approval</option>
                    <option value="approved" @selected($fundRequestStatus === 'approved')>Approved — Ready for Release</option>
                    <option value="released" @selected($fundRequestStatus === 'released')>Released</option>
                    <option value="rejected" @selected($fundRequestStatus === 'rejected')>Rejected</option>
                    <option value="voided" @selected(in_array($fundRequestStatus, ['voided', 'cancelled'], true))>Voided</option>
                </select>
                <select id="fund-request-type" name="request_type" aria-label="Request type" onchange="this.form.submit()" class="ui-control ui-select--compact h-10 w-44 py-2">
                    <option value="">All request types</option>
                    <option value="emergency" @selected($fundRequestType === 'emergency')>Emergency</option>
                    <option value="non_emergency" @selected($fundRequestType === 'non_emergency')>Non-Emergency</option>
                </select>
                @can('create', \App\Models\CashDisbursement::class)
                    <a href="{{ route('disbursements.create') }}" class="ui-button ui-button--primary w-auto whitespace-nowrap">Create Fund Request</a>
                @endcan
            </div>
        </form>
        <div data-fund-request-results>
            <x-disbursements.table :disbursements="$disbursements" />
        </div>
    </div>
@endsection
