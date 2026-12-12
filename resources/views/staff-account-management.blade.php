@extends('layouts.app')

@section('title', 'System Administration | '.config('dashboard.barangay_name'))
@section('page-title', 'System Administration')

@section('content')
    @php($createOpen = old('_modal') === 'create' && $errors->any())
    <div class="flex flex-col gap-5" data-system-admin-tabs>
        @if (session('created_staff_id'))
            @if ($createdStaff?->hasTemporaryPassword())
                <div class="rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-900" role="status">Generated password for <strong>{{ $createdStaff->email }}</strong>: <code id="created-staff-password" class="rounded bg-white px-2 py-1 font-mono text-sm">{{ $createdStaff->temporary_password }}</code> <button type="button" class="ui-button ui-button--secondary" data-copy-password="created-staff-password">Copy Password</button></div>
            @elseif ($createdStaff?->has_temporary_password_record)
                <x-alert type="warning" class="mb-0">Generated password unavailable</x-alert>
            @endif
        @endif
        @if ($personnel->contains(fn ($person) => $person->has_temporary_password_record && ! $person->hasTemporaryPassword()))
            <x-alert type="warning" class="mb-0">Generated password unavailable</x-alert>
        @endif
        @if ($errors->any())<x-alert type="error">Please review the highlighted account fields and try again.</x-alert>@endif

        <div class="order-1 overflow-hidden rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-4 pt-4 sm:px-5">
                <div class="flex flex-wrap items-center gap-2" role="tablist" aria-label="System administration sections">
                    <button id="staff-accounts-tab" type="button" role="tab" aria-selected="true" aria-controls="staff-accounts-panel" data-admin-tab="staff" class="admin-tab rounded-t-lg border-b-2 border-blue-700 px-3 py-3 text-sm font-semibold text-blue-700">Staff Accounts</button>
                    <button id="coa-settings-tab" type="button" role="tab" aria-selected="false" aria-controls="coa-settings-panel" data-admin-tab="coa" class="admin-tab rounded-t-lg border-b-2 border-transparent px-3 py-3 text-sm font-semibold text-slate-500 hover:text-slate-900">COA &amp; Report Settings</button>
                    <button id="security-trail-tab" type="button" role="tab" aria-selected="false" aria-controls="security-trail-panel" data-admin-tab="security" class="admin-tab rounded-t-lg border-b-2 border-transparent px-3 py-3 text-sm font-semibold text-slate-500 hover:text-slate-900">Security Activity Trail</button>
                </div>
            </div>
        </div>

        <section id="coa-settings-panel" role="tabpanel" hidden data-admin-panel="coa" class="order-2 rounded-xl border border-slate-200 bg-white p-5 shadow-sm sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <p class="text-xs font-semibold uppercase tracking-wide text-blue-700">Report configuration</p>
                    <h2 class="mt-1 text-base font-bold text-slate-950">COA Annex 11 identity and signatory</h2>
                    <p class="mt-1 max-w-3xl text-sm text-slate-500">These values appear on approved and locked Bank Reconciliation Statement exports. Leave a field blank when the official value is not available; the PDF will show a dash.</p>
                </div>
            </div>
            <form method="POST" action="{{ route('system-security.annex11-settings.update') }}" class="mt-5 space-y-4">
                @csrf @method('PATCH')
                <div class="grid gap-4 sm:grid-cols-2">
                    <label class="space-y-1 text-sm font-semibold text-slate-800">Telephone Number<input name="telephone_number" value="{{ old('telephone_number', $annex11Settings['telephone_number'] ?? '') }}" class="mt-1 h-10 w-full rounded-lg border-slate-300 text-sm" placeholder="Official barangay telephone number"></label>
                    <label class="space-y-1 text-sm font-semibold text-slate-800">Bank Branch<input name="bank_branch" value="{{ old('bank_branch', $annex11Settings['bank_branch'] ?? '') }}" class="mt-1 h-10 w-full rounded-lg border-slate-300 text-sm" placeholder="Configured bank branch"></label>
                    <label class="space-y-1 text-sm font-semibold text-slate-800">Current Account Number<input name="current_account_number" value="{{ old('current_account_number', $annex11Settings['current_account_number'] ?? '') }}" class="mt-1 h-10 w-full rounded-lg border-slate-300 text-sm" placeholder="Official current account number"></label>
                    <label class="space-y-1 text-sm font-semibold text-slate-800">City/Municipal Accountant<input name="city_municipal_accountant" value="{{ old('city_municipal_accountant', $annex11Settings['city_municipal_accountant'] ?? '') }}" class="mt-1 h-10 w-full rounded-lg border-slate-300 text-sm" placeholder="Configured accountant name"></label>
                </div>
                <div class="flex justify-end border-t border-slate-100 pt-4"><button type="submit" class="ui-button ui-button--primary">Save Annex 11 Settings</button></div>
            </form>
        </section>

        <section id="staff-accounts-panel" role="tabpanel" data-admin-panel="staff" class="order-1 rounded-xl border border-slate-200 bg-white shadow-sm">
            <div class="border-b border-slate-200 px-5 py-4"><h2 class="text-base font-bold text-slate-950">Staff Account Management</h2></div>
            <div class="staff-admin-toolbar flex flex-col gap-3 border-b border-slate-200 p-4 sm:flex-row sm:items-center sm:px-5">
                <form method="GET" action="{{ route('system-security.index') }}" class="staff-admin-filters grid min-w-0 flex-1 grid-cols-1 gap-3 sm:grid-cols-[minmax(18rem,1fr)_9rem_10rem]">
                    @foreach (request()->only(['action', 'search']) as $name => $value)
                        <input type="hidden" name="{{ $name }}" value="{{ $value }}">
                    @endforeach
                    <div class="relative min-w-0 sm:max-w-xs">
                        <x-icon name="search" class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" />
                        <input name="staff_search" type="search" value="{{ request('staff_search') }}" placeholder="Search staff by name or email" aria-label="Search staff accounts" autocomplete="off" class="block h-10 w-full rounded-lg border-slate-300 py-0 pl-9 pr-3 text-sm leading-5 shadow-sm focus:border-blue-500 focus:ring-blue-500" data-staff-account-search>
                    </div>
                    <div class="min-w-0">
                        <x-form.custom-select id="staff-role-filter" name="staff_role" :placeholder="request('staff_role') ? ucfirst(request('staff_role')) : 'All roles'" label="Filter staff by role" compact data-staff-account-filter>
                            <option value="" @selected(blank(request('staff_role')))>All roles</option>
                            <option value="admin" @selected(request('staff_role') === 'admin')>Admin</option>
                            <option value="staff" @selected(request('staff_role') === 'staff')>Staff</option>
                        </x-form.custom-select>
                    </div>
                    <div class="min-w-0">
                        <x-form.custom-select id="staff-status-filter" name="staff_status" :placeholder="request('staff_status') ? ucfirst(request('staff_status')) : 'All statuses'" label="Filter staff by status" compact data-staff-account-filter>
                            <option value="" @selected(blank(request('staff_status')))>All statuses</option>
                            <option value="active" @selected(request('staff_status') === 'active')>Active</option>
                            <option value="deactivated" @selected(request('staff_status') === 'deactivated')>Deactivated</option>
                        </x-form.custom-select>
                    </div>
                </form>
                <button type="button" class="ui-button ui-button--primary h-10 w-full shrink-0 py-0 sm:w-auto" data-dialog-open="create-staff-account-dialog"><x-icon name="plus" class="h-4 w-4" />Create Staff Account</button>
            </div>

            @if ($personnel->isEmpty())
                <x-dashboard.empty-state message="No Admin or Staff accounts match your search." class="p-8" />
            @else
                <x-data-table caption="Admin and staff accounts" min-width="48rem" max-height="none" class="staff-accounts-table rounded-none border-0 shadow-none">
                    <x-slot:head>
                        <x-data-table.heading>Name</x-data-table.heading><x-data-table.heading>Email</x-data-table.heading><x-data-table.heading class="staff-column--center">Role</x-data-table.heading><x-data-table.heading class="staff-column--center">Status</x-data-table.heading><x-data-table.heading class="staff-column--center">Actions</x-data-table.heading>
                    </x-slot:head>
                    @foreach ($personnel as $user)
                        @php($active = $user->status === config('auth_defaults.user_status'))
                        @php($manageable = auth()->user()?->id !== $user->id && app(\App\Support\Workspaces\WorkspaceAuthorizer::class)->canManageMember(auth()->user(), $user))
                        <tr>
                            <td><span class="font-semibold text-slate-950">{{ $user->name }}</span></td>
                            <td><span class="text-slate-700">{{ $user->email }}</span></td>
                            <td class="staff-column--center"><x-system-security.status-badge :label="$user->roleDisplayName()" tone="blue" /></td>
                            <td class="staff-column--center"><x-system-security.status-badge :label="$active ? 'Active' : 'Deactivated'" :tone="$active ? 'emerald' : 'slate'" /></td>
                            <td class="staff-column--center"><div class="data-table__actions"><details class="relative" data-account-actions><summary class="data-table__action h-9 cursor-pointer list-none" aria-label="Actions for {{ $user->name }}">Actions</summary><div class="absolute right-0 z-30 mt-1 w-44 rounded-lg border border-slate-200 bg-white p-1.5 text-left shadow-lg">
                                <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50" data-dialog-open="view-staff-{{ $user->id }}">View Details</button>
                                @if ($manageable)
                                    <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-semibold text-slate-700 hover:bg-slate-50" data-dialog-open="edit-staff-{{ $user->id }}">Edit Account</button>
                                    <button type="button" class="block w-full rounded-md px-3 py-2 text-left text-xs font-semibold {{ $active ? 'text-rose-700 hover:bg-rose-50' : 'text-emerald-700 hover:bg-emerald-50' }}" data-dialog-open="status-staff-{{ $user->id }}">{{ $active ? 'Deactivate Account' : 'Reactivate Account' }}</button>
                                @endif
                            </div></details></div></td>
                        </tr>
                    @endforeach
                </x-data-table>
            @endif
        </section>

        <section id="security-trail-panel" role="tabpanel" hidden data-admin-panel="security" class="order-3 rounded-xl border border-slate-200 bg-white shadow-sm">
            <x-system-security.section-header title="Security Activity Trail"><x-slot:actions><x-system-security.search-bar class="security-filter-bar w-full min-w-0 sm:max-w-none" :filters="$filters" :actions="$actionOptions" /></x-slot:actions></x-system-security.section-header>
            <div data-activity-loading hidden role="status" class="border-b border-blue-100 bg-blue-50 px-5 py-3 text-xs font-medium text-blue-800">
                <span class="inline-block h-3.5 w-3.5 animate-spin rounded-full border-2 border-blue-300 border-t-blue-700 align-[-2px]" aria-hidden="true"></span>
                Loading activity records...
            </div>
            <p data-activity-error hidden role="alert" class="border-b border-rose-100 bg-rose-50 px-5 py-3 text-sm text-rose-800"></p>
            <div id="security-activity-results" data-activity-results aria-live="polite" aria-busy="false">
                @include('system-security.partials.activity-results', ['activityEvents' => $activityEvents])
            </div>
        </section>
    </div>

    <dialog id="create-staff-account-dialog" class="m-auto w-[min(34rem,calc(100vw-2rem))] rounded-xl p-0 shadow-2xl backdrop:bg-slate-950/55" @if($createOpen) open @endif><form method="POST" action="{{ route('system-security.users.store') }}" class="bg-white">@csrf<header class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><div><h2 class="text-lg font-semibold text-slate-950">Create Staff Account</h2><p class="text-sm text-slate-500">New accounts receive Staff role permissions.</p></div><button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100" data-dialog-close="create-staff-account-dialog" aria-label="Close">&times;</button></header><div class="p-5"><x-system-security.staff-account-fields /></div></form></dialog>

    @foreach ($personnel as $user)
        <dialog id="view-staff-{{ $user->id }}" class="m-auto w-[min(30rem,calc(100vw-2rem))] rounded-xl p-0 shadow-2xl backdrop:bg-slate-950/55"><div class="bg-white"><header class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><h2 class="text-lg font-semibold text-slate-950">Account Details</h2><button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100" data-dialog-close="view-staff-{{ $user->id }}" aria-label="Close">&times;</button></header><dl class="grid gap-4 p-5 text-sm sm:grid-cols-2"><div><dt class="text-xs font-semibold text-slate-500">Name</dt><dd class="mt-1 font-medium text-slate-950">{{ $user->name }}</dd></div><div><dt class="text-xs font-semibold text-slate-500">Email</dt><dd class="mt-1 break-all text-slate-950">{{ $user->email }}</dd></div><div><dt class="text-xs font-semibold text-slate-500">Role</dt><dd class="mt-1 text-slate-950">{{ $user->roleDisplayName() }}</dd></div><div><dt class="text-xs font-semibold text-slate-500">Status</dt><dd class="mt-1 text-slate-950">{{ $user->status === config('auth_defaults.user_status') ? 'Active' : 'Deactivated' }}</dd></div><div class="sm:col-span-2"><dt class="text-xs font-semibold text-slate-500">Last login</dt><dd class="mt-1 text-slate-950">{{ $user->last_login_at?->format('M d, Y g:i A') ?? 'No recorded login' }}</dd></div><div class="sm:col-span-2" data-temporary-password-field data-temporary-password-url="{{ route('system-security.users.temporary-password', $user) }}"><dt class="text-xs font-semibold text-slate-500">Temporary Password</dt><dd class="mt-1 flex items-center gap-2"><input type="password" value="••••••••" readonly aria-label="Temporary Password" class="h-9 min-w-0 flex-1 rounded-lg border-slate-300 bg-slate-50 px-3 text-sm" data-temporary-password-value><button type="button" class="ui-button ui-button--secondary h-9 shrink-0 px-3 py-1 text-xs" data-temporary-password-toggle>Show</button></dd><p class="mt-1 text-xs text-slate-500" data-temporary-password-status>Available only while the account still requires a password change.</p></div></dl><footer class="flex justify-end border-t border-slate-200 px-5 py-3"><button type="button" class="ui-button ui-button--secondary" data-dialog-close="view-staff-{{ $user->id }}">Close</button></footer></div></dialog>
        @if ($manageable)
            <dialog id="edit-staff-{{ $user->id }}" class="m-auto w-[min(34rem,calc(100vw-2rem))] rounded-xl p-0 shadow-2xl backdrop:bg-slate-950/55" @if(old('_modal') === 'edit-'.$user->id && $errors->any()) open @endif><form method="POST" action="{{ route('system-security.users.update', $user) }}" class="bg-white">@csrf @method('PATCH')<header class="flex items-center justify-between border-b border-slate-200 px-5 py-4"><h2 class="text-lg font-semibold text-slate-950">Edit Staff Account</h2><button type="button" class="rounded-lg p-2 text-slate-400 hover:bg-slate-100" data-dialog-close="edit-staff-{{ $user->id }}" aria-label="Close">&times;</button></header><div class="p-5"><x-system-security.staff-account-fields :user="$user" :form-key="'edit-'.$user->id" /></div></form></dialog>
            <dialog id="status-staff-{{ $user->id }}" class="m-auto w-[min(30rem,calc(100vw-2rem))] rounded-xl p-0 shadow-2xl backdrop:bg-slate-950/55"><form method="POST" action="{{ route('system-security.users.toggle-status', $user) }}" class="bg-white">@csrf @method('PATCH')<header class="border-b border-slate-200 px-5 py-4"><h2 class="text-lg font-semibold text-slate-950">{{ $active ? 'Deactivate' : 'Reactivate' }} Staff Account</h2></header><div class="p-5 text-sm leading-6 text-slate-600"><p>Are you sure you want to {{ $active ? 'deactivate' : 'reactivate' }} <strong class="text-slate-950">{{ $user->name }}</strong>?</p><p class="mt-2">{{ $active ? 'Access will be blocked. Historical financial records and audit history remain unchanged.' : 'This restores the account’s system access.' }}</p></div><footer class="flex justify-end gap-3 border-t border-slate-200 bg-slate-50 px-5 py-4"><button type="button" class="ui-button ui-button--secondary" data-dialog-close="status-staff-{{ $user->id }}">Cancel</button><button type="submit" class="ui-button {{ $active ? 'ui-button--danger' : 'ui-button--primary' }}">{{ $active ? 'Deactivate' : 'Reactivate' }}</button></footer></form></dialog>
        @endif
    @endforeach
@endsection

@push('scripts')
    <script>
        (() => {
            const root = document.querySelector('[data-system-admin-tabs]');
            if (!root) return;
            const tabs = [...root.querySelectorAll('[data-admin-tab]')];
            const panels = [...root.querySelectorAll('[data-admin-panel]')];
            const activate = (name, focus = false) => {
                tabs.forEach((tab) => {
                    const active = tab.dataset.adminTab === name;
                    tab.setAttribute('aria-selected', active ? 'true' : 'false');
                    tab.classList.toggle('border-blue-700', active);
                    tab.classList.toggle('text-blue-700', active);
                    tab.classList.toggle('border-transparent', !active);
                    tab.classList.toggle('text-slate-500', !active);
                    if (active && focus) tab.focus();
                });
                panels.forEach((panel) => { panel.hidden = panel.dataset.adminPanel !== name; });
            };
            tabs.forEach((tab, index) => {
                tab.addEventListener('click', () => activate(tab.dataset.adminTab));
                tab.addEventListener('keydown', (event) => {
                    if (!['ArrowRight', 'ArrowLeft', 'Home', 'End'].includes(event.key)) return;
                    event.preventDefault();
                    const next = event.key === 'Home' ? 0 : event.key === 'End' ? tabs.length - 1 : (index + (event.key === 'ArrowRight' ? 1 : -1) + tabs.length) % tabs.length;
                    activate(tabs[next].dataset.adminTab, true);
                });
            });
        })();

        document.querySelectorAll("dialog[id^='status-staff-']").forEach((dialog) => {
            const submit = dialog.querySelector('button[type="submit"]');
            const heading = dialog.querySelector('h2');
            const body = dialog.querySelector('form > div');

            if (!submit || !heading || !body) return;

            const isDeactivation = submit.textContent.trim() === 'Deactivate';
            heading.textContent = isDeactivation ? 'Deactivate Account' : 'Reactivate Account';
            submit.textContent = isDeactivation ? 'Confirm Deactivation' : 'Confirm Reactivation';
            body.innerHTML = isDeactivation
                ? '<p>Are you sure you want to deactivate this account? This user will no longer be able to log in.</p>'
                : '<p>Are you sure you want to reactivate this account?</p>';
        });
    </script>
@endpush
