@extends('layouts.app')

@section('title', 'Update Deposit Document Name | '.config('dashboard.barangay_name'))
@section('page-title', 'Update Deposit Document Name')
@section('page-subtitle', 'Update display metadata only. The stored document and financial transaction will not change.')

@section('content')
    <div class="mx-auto max-w-2xl space-y-5">
        <a href="{{ route('bank-reconciliation.deposits') }}" class="inline-flex items-center text-sm font-semibold text-blue-700 hover:underline">&larr; Back to Deposits</a>
        <section class="rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-slate-500">Deposit {{ $deposit->reference_number }}</p>
                    <h2 class="mt-1 text-lg font-bold text-slate-950">Verify the uploaded document first</h2>
                </div>
                <a href="{{ $documentUrl }}" target="_blank" rel="noopener" class="ui-button ui-button--secondary">Open document</a>
            </div>
            <p class="mt-4 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-sm text-amber-900">Enter the original filename exactly as shown by the verified document. This changes display metadata only; it does not rename or replace the stored file.</p>
            <form method="POST" action="{{ route('bank-reconciliation.deposits.document-name.update', $deposit) }}" class="mt-5 space-y-4">
                @csrf
                @method('PATCH')
                <div>
                    <label for="original_name" class="block text-sm font-semibold text-slate-700">Original filename</label>
                    <input id="original_name" name="original_name" value="{{ old('original_name', $deposit->supporting_document_original_name) }}" maxlength="255" required class="mt-1.5 block h-10 w-full rounded-lg border border-slate-300 px-3 text-sm shadow-sm focus:border-blue-500 focus:ring-blue-500">
                    <p class="mt-1 text-xs text-slate-500">Path separators and control characters are not allowed.</p>
                    @error('original_name')<p class="mt-1 text-xs font-semibold text-rose-700">{{ $message }}</p>@enderror
                </div>
                <div class="flex justify-end gap-2 border-t border-slate-100 pt-4">
                    <a href="{{ route('bank-reconciliation.deposits') }}" class="ui-button ui-button--secondary">Cancel</a>
                    <button type="submit" class="ui-button ui-button--primary">Save display name</button>
                </div>
            </form>
        </section>
    </div>
@endsection
