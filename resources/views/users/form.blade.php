@extends('layouts.app')

@section('title', $user ? 'Edit User' : 'New User')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <x-page-header :title="($user ? 'Edit' : 'New') . ' User'" :subtitle="$user ? 'Update profile, role and access details.' : 'Create a new system user with access and role information.'">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="route('users.index')">Back to Users</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ $user ? route('users.update', $user) : route('users.store') }}" class="space-y-6">
        @csrf
        @if($user)
            @method('PUT')
        @endif

        <x-card title="User Details">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input name="name" label="Name *" required :value="old('name', $user?->name)" />
                <x-input type="email" name="email" label="Email *" required :value="old('email', $user?->email)" />
                <x-select name="role" label="Role {{ auth()->user()->isAdmin() ? '*' : '(admin only)' }}" :required="auth()->user()->isAdmin()">
                    @foreach(\App\Models\User::ROLES as $role)
                        <option value="{{ $role }}" {{ (string) old('role', $user?->role ?? 'viewer') === $role ? 'selected' : '' }}>{{ ucfirst($role) }}</option>
                    @endforeach
                </x-select>
                <x-input name="department" label="Department" :value="old('department', $user?->department)" />
                <x-input name="job_title" label="Job Title" :value="old('job_title', $user?->job_title)" />
                @php($currentCompany = old('company', $user?->company))
                <x-select name="company" label="Company">
                    <option value="">- none -</option>
                    @foreach($companies as $company)
                        <option value="{{ $company }}" {{ (string) $currentCompany === $company ? 'selected' : '' }}>{{ $company }}</option>
                    @endforeach
                    {{-- A user saved before master data existed (or with a company
                         since renamed) must keep its value instead of silently
                         resetting to "none" the next time the form is saved. --}}
                    @if($currentCompany && ! $companies->contains($currentCompany))
                        <option value="{{ $currentCompany }}" selected>{{ $currentCompany }} (tidak ada di master data)</option>
                    @endif
                </x-select>
                @php($currentLocation = old('location_id', $user?->location_id))
                <x-select name="location_id" label="Location">
                    <option value="">- none -</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" @selected((string) $currentLocation === (string) $location->id)>{{ $location->name }}</option>
                    @endforeach
                </x-select>
                <x-input type="password" name="password" label="{{ $user ? 'New Password (leave blank to keep)' : 'Password * (min 8)' }}" :required="!$user" />
                <x-input type="password" name="password_confirmation" label="Confirm Password {{ $user ? '' : '*' }}" :required="!$user" />
            </div>
        </x-card>

        <x-card title="Status">
            @if($user)
                <label class="flex items-center gap-2.5 cursor-pointer">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" {{ old('is_active', $user->is_active) ? 'checked' : '' }}
                           class="h-4 w-4 rounded-[3px] border-[#D5D7DD] accent-[#4276E0]">
                    <span class="text-[13px] text-[#17181C] dark:text-gray-200">Active (inactive users are blocked from the system)</span>
                </label>
            @else
                <input type="hidden" name="is_active" value="1">
            @endif

            @error('password')
                <p class="mt-3 text-[13px] text-[#B42318]">{{ $message }}</p>
            @enderror
        </x-card>

        <div class="flex justify-end gap-3">
            <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">{{ $user ? 'Update User' : 'Create User' }}</x-button>
        </div>
    </form>
</div>
@endsection