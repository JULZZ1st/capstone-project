@extends('layouts.guest')

@section('title', 'Change Password | Barangay Donation Platform')

@section('content')
    <x-auth-card>
        <div class="mb-6">
            <p class="text-sm font-semibold uppercase tracking-wide text-green-700">{{ auth()->user()->must_change_password ? 'Password update required' : 'Account settings' }}</p>
            <h1 class="mt-2 text-2xl font-bold text-slate-950">Change password</h1>
            <p class="mt-2 text-sm text-slate-600">Enter your current password, then choose a new password from 8 to 15 characters.</p>
        </div>

        @if ($errors->any())
            <x-alert type="error" class="mb-4">{{ $errors->first() }}</x-alert>
        @endif

        <form method="POST" action="{{ route('password.change.store') }}" class="space-y-4">
            @csrf
            <x-form.input name="current_password" label="Current Password" type="password" required autocomplete="current-password" />
            <x-form.input name="password" label="New password" type="password" required minlength="8" maxlength="15" autocomplete="new-password" />
            <x-form.input name="password_confirmation" label="Confirm new password" type="password" required minlength="8" maxlength="15" autocomplete="new-password" />
            <x-button>Save New Password</x-button>
        </form>
    </x-auth-card>
@endsection
