@extends('layouts.app')

@section('title', 'Add New Inventory Item')
@section('page-title', 'Add New Inventory Item')
@section('page-subtitle', 'Record donated goods and reserve levels.')

@section('content')
    @if ($errors->any())
        <x-alert type="error" class="mb-6">Please review the highlighted fields and try again.</x-alert>
    @endif

    <div class="space-y-6">
        <div>
            <a href="{{ route('inventory.index') }}" class="inline-flex h-10 items-center gap-2 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-700 shadow-sm transition hover:bg-slate-50">
                Back to In-Kind Inventory
            </a>
        </div>

        <form method="POST" action="{{ route('inventory.store') }}" class="ui-card overflow-hidden">
            @csrf

            <div class="px-5 py-5 sm:px-6">
                <x-inventory.item-form :categories="$categories" :units="$units" />
            </div>

            <div class="flex shrink-0 items-center justify-between gap-3 border-t border-slate-200 bg-slate-50/70 px-5 py-3.5 sm:px-6">
                <a href="{{ route('inventory.index') }}" class="ui-button ui-button--secondary w-auto px-4">Cancel</a>
                <x-button class="h-10 w-auto rounded-lg px-5">Save Inventory Item</x-button>
            </div>
        </form>
    </div>
@endsection
