<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <link rel="icon" href="{{ asset('favicon.ico') }}" sizes="any">
    <title>@yield('title', config('dashboard.barangay_name'))</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="app-shell-body bg-slate-50 text-slate-900 antialiased">
    <div class="app-shell lg:flex">
        <x-app.sidebar />

        <div class="app-shell__content min-w-0 flex-1">
            <x-app.header
                :title="$title ?? trim($__env->yieldContent('page-title', 'Dashboard'))"
                :subtitle="$subtitle ?? trim($__env->yieldContent('page-subtitle', ''))"
            />

            <main class="app-shell__main min-w-0 w-full px-4 py-6 sm:px-5 lg:px-6">
                @yield('content')
            </main>
        </div>
    </div>

    @if (session('success') || session('status'))
        <div
            data-toast
            role="status"
            aria-live="polite"
            class="fixed right-4 top-4 z-[110] max-w-sm rounded-lg border border-emerald-200 bg-white px-4 py-3 text-sm font-medium text-emerald-800 shadow-lg ring-1 ring-black/5 transition duration-300 sm:right-6 sm:top-6"
        >
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-emerald-100 text-xs font-bold text-emerald-700">✓</span>
                <span>{{ session('success') ?? session('status') }}</span>
            </div>
        </div>
    @endif

    @if (session('error'))
        <div
            data-toast
            role="alert"
            aria-live="assertive"
            class="fixed right-4 top-4 z-[110] max-w-sm rounded-lg border border-rose-200 bg-white px-4 py-3 text-sm font-medium text-rose-800 shadow-lg ring-1 ring-black/5 transition duration-300 sm:right-6 sm:top-6"
        >
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-rose-100 text-xs font-bold text-rose-700">!</span>
                <span>{{ session('error') }}</span>
            </div>
        </div>
    @endif

    @if (session('warning'))
        <div
            data-toast
            role="alert"
            aria-live="assertive"
            class="fixed right-4 top-20 z-[110] max-w-sm rounded-lg border border-amber-200 bg-white px-4 py-3 text-sm font-medium text-amber-900 shadow-lg ring-1 ring-black/5 transition duration-300 sm:right-6"
        >
            <div class="flex items-start gap-3">
                <span class="mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full bg-amber-100 text-xs font-bold text-amber-700">!</span>
                <span>{{ session('warning') }}</span>
            </div>
        </div>
    @endif

    <dialog id="app-confirm-dialog" class="m-auto w-[min(360px,calc(100vw-2rem))] rounded-xl p-0 shadow-2xl backdrop:bg-slate-950/55" aria-labelledby="app-confirm-title">
        <div class="overflow-hidden bg-white">
            <header class="border-b border-slate-200 px-4 py-3">
                <h2 id="app-confirm-title" class="text-base font-bold text-slate-950">Please confirm</h2>
            </header>
            <div class="px-4 py-3">
                <p data-confirm-message class="text-sm leading-5 text-slate-600"></p>
            </div>
            <footer class="flex justify-end gap-2 border-t border-slate-200 bg-slate-50 px-4 py-2.5">
                <button type="button" data-confirm-cancel class="rounded-md border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-100">Cancel</button>
                <button type="button" data-confirm-ok class="rounded-md bg-blue-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-blue-800">OK</button>
            </footer>
        </div>
    </dialog>

    @stack('scripts')
</body>
</html>
