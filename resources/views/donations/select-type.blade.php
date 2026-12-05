@extends('layouts.app')

@section('title', 'Select Donation Type')
@section('page-title', 'Add Donation')
@section('page-subtitle', 'Choose the type of contribution you are recording.')

@section('content')
    <div class="mx-auto max-w-5xl space-y-6">
        <a href="{{ route('donations.index') }}" class="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
            <x-icon name="chevron-left" class="h-4 w-4" />
            Back to Donations Portal
        </a>

        <div class="grid gap-5 md:grid-cols-2">
            <a href="{{ route('donations.create.type', 'cash') }}" class="group flex min-h-80 flex-col rounded-2xl border-2 border-violet-200 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-violet-500 hover:shadow-lg focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-300 sm:p-8">
                <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-violet-100 text-violet-700 group-hover:bg-violet-600 group-hover:text-white">
                    <x-icon name="banknotes" class="h-8 w-8" />
                </span>
                <h2 class="mt-6 text-xl font-bold tracking-wide text-slate-950">MONETARY DONATION</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Financial contributions such as cash, bank transfers or deposits, checks, and other supported payment methods.</p>
                <p class="mt-3 text-xs leading-5 text-slate-500">Cash · Bank Transfer / Deposit · Check · Other payment methods</p>
                <span class="mt-auto inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-violet-700 px-5 text-sm font-semibold text-white group-hover:bg-violet-800">
                    Select Monetary Donation <x-icon name="chevron-right" class="h-4 w-4" />
                </span>
            </a>

            <a href="{{ route('donations.create.type', 'in_kind') }}" class="group flex min-h-80 flex-col rounded-2xl border-2 border-violet-200 bg-white p-6 shadow-sm transition hover:-translate-y-0.5 hover:border-violet-500 hover:shadow-lg focus-visible:outline-none focus-visible:ring-4 focus-visible:ring-violet-300 sm:p-8">
                <span class="flex h-16 w-16 items-center justify-center rounded-2xl bg-violet-100 text-violet-700 group-hover:bg-violet-600 group-hover:text-white">
                    <x-icon name="gift" class="h-8 w-8" />
                </span>
                <h2 class="mt-6 text-xl font-bold tracking-wide text-slate-950">NON-MONETARY DONATION</h2>
                <p class="mt-2 text-sm leading-6 text-slate-600">Physical goods and in-kind contributions received for community assistance and barangay programs.</p>
                <p class="mt-3 text-xs leading-5 text-slate-500">Food · Clothing · Medical · School · Hygiene · Baby supplies · Other goods</p>
                <span class="mt-auto inline-flex h-11 w-full items-center justify-center gap-2 rounded-lg bg-violet-700 px-5 text-sm font-semibold text-white group-hover:bg-violet-800">
                    Select Non-Monetary Donation <x-icon name="chevron-right" class="h-4 w-4" />
                </span>
            </a>
        </div>
    </div>
@endsection
