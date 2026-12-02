@props(['user' => null, 'formKey' => 'create'])

@php($restoreInput = old('_modal') === $formKey)
<input type="hidden" name="_modal" value="{{ $formKey }}">
<div class="space-y-2">
    @foreach (['first_name' => 'First name', 'last_name' => 'Last name', 'email' => 'Email'] as $field => $label)
        <x-form.input :name="$field" :id="'staff-'.$formKey.'-'.$field" :label="$label"
            :type="$field === 'email' ? 'email' : 'text'" :value="$user?->getAttribute($field)"
            :use-old="$restoreInput" required class="text-sm" />
    @endforeach
    @if ($user)
        <div>
            <x-form.label :for="'staff-'.$formKey.'-role'">Role</x-form.label>
            <div id="staff-{{ $formKey }}-role" class="mt-1 rounded border border-slate-200 bg-slate-50 px-2 py-1 text-sm text-slate-700">{{ $user->roleDisplayName() }}</div>
        </div>
    @endif
    @if(! $user)
        <x-form.input name="password" :id="'staff-'.$formKey.'-password'" label="Initial password" type="password" :use-old="$restoreInput" required />
        <x-form.input name="password_confirmation" :id="'staff-'.$formKey.'-password-confirmation'" label="Confirm password" type="password" :use-old="$restoreInput" required />
    @endif
    <div class="mt-2 flex justify-end">
        <button type="submit" class="rounded bg-emerald-600 px-3 py-1.5 text-xs font-bold text-white">{{ $user ? 'Save' : 'Create' }}</button>
    </div>
</div>
