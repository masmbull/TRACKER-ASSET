@extends('layouts.app')

@section('title', 'Transfer Asset')
@section('header', 'Transfer Asset')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <x-page-header title="Transfer Asset" subtitle="Move this asset to a different user or location while keeping the assignment record complete.">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="'/assets/' . $asset->id">Back to Asset</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card title="Current Assignment">
        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            <div>
                <p class="text-theme-xs font-medium uppercase tracking-wide text-gray-500">Current User</p>
                <p class="mt-1 text-theme-sm font-semibold text-gray-800 dark:text-gray-200">{{ $asset->currentUser?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-theme-xs font-medium uppercase tracking-wide text-gray-500">Current Location</p>
                <p class="mt-1 text-theme-sm font-semibold text-gray-800 dark:text-gray-200">{{ $asset->location?->name ?? '—' }}</p>
            </div>
            <div>
                <p class="text-theme-xs font-medium uppercase tracking-wide text-gray-500">Company</p>
                <p class="mt-1 text-theme-sm font-semibold text-gray-800 dark:text-gray-200">{{ $asset->company?->name ?? '—' }}</p>
            </div>
        </div>
    </x-card>

    <form method="POST" action="/assets/{{ $asset->id }}/transfer" class="space-y-6">
        @csrf

        {{-- submitTransfer validates four required fields. The browser catches an
             empty box, but not a date the user typed wrong, and it certainly does
             not explain which of four selects was rejected. The layout banner says
             what is wrong; these say where, so nobody has to match "The to user
             field is required" against four identical-looking dropdowns. --}}
        <x-card title="Transfer Details">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="transfer_date" type="date" name="transfer_date" label="Transfer Date *" required :value="old('transfer_date', now()->toDateString())" />
                <x-input id="condition" name="condition" label="Condition" :value="old('condition')" placeholder="e.g. Good, Fair, Damaged" />
            </div>
        </x-card>

        <x-card title="Transfer To">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-select id="from_location_id" name="from_location_id" label="From Location *" required>
                    <option value="">Select location</option>
                    @foreach($locations as $location)
                        {{-- Defaults to where the asset actually is. Its two
                             siblings on this form already read old(); without
                             it a rejected transfer silently sent the asset
                             from somewhere the user never picked. --}}
                        <option value="{{ $location->id }}" {{ old('from_location_id', $asset->location_id) == $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="to_location_id" name="to_location_id" label="To Location *" required>
                    <option value="">Select location</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" {{ old('to_location_id') == $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="to_user_id" name="to_user_id" label="To User *" required>
                    <option value="">Select user</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" {{ old('to_user_id') == $user->id ? 'selected' : '' }}>{{ $user->name }} ({{ $user->email }})</option>
                    @endforeach
                </x-select>
                <x-input id="to_department" name="to_department" label="To Department" :value="old('to_department')" placeholder="e.g. Finance, HR" />
            </div>
        </x-card>

        <x-card title="Additional Notes">
            <div class="space-y-4">
                <x-textarea id="accessories" name="accessories" label="Accessories" rows="2" :value="old('accessories')" placeholder="Charger, bag, etc." />
                <x-textarea id="notes" name="notes" label="Notes" rows="2" :value="old('notes')" placeholder="Additional notes..." />
            </div>
            <p class="mt-4 text-theme-xs text-gray-500">Submitted by: <span class="font-medium text-gray-700 dark:text-gray-200">{{ Auth::user()?->name }}</span></p>
        </x-card>

        <div class="flex justify-end gap-3">
            <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">Submit Transfer</x-button>
        </div>
    </form>
</div>
@endsection