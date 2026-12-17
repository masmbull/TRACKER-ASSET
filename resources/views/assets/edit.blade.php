@extends('layouts.app')

@section('title', 'Edit Asset')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <x-page-header :title="'Edit Asset ' . $asset->asset_id" subtitle="Update asset information and ownership details.">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="route('assets.show', $asset)">Back to Asset</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="/assets/{{ $asset->id }}" class="space-y-6">
        @csrf
        @method('PUT')

        {{-- Every field below can fail server-side (asset_id unique, brand/model/
             serial/hostname required). Without this the browser's `required`
             attribute is the only guard, so a duplicate Asset ID or an empty
             required field rejected by `$request->validate()` returns to this
             form with no message and the same values - the user resubmits and
             fails again, with nothing on screen saying why. --}}
        @if($errors->any())
            <div class="rounded-xl border border-error-200 bg-error-50 px-4 py-3 text-theme-sm text-error-700 dark:border-error-800/40 dark:bg-error-500/10 dark:text-error-400">
                <p class="font-semibold">Please fix the following before saving:</p>
                <ul class="mt-1 list-inside list-disc space-y-0.5">
                    @foreach($errors->all() as $message)
                        <li>{{ $message }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <x-card title="Basic Information">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="asset_id" name="asset_id" label="Asset ID *" required :value="old('asset_id', $asset->asset_id)" />
                <x-select id="company_id" name="company_id" label="Company *" required>
                    <option value="">Select</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}" {{ old('company_id', $asset->company_id) == $company->id ? 'selected' : '' }}>{{ $company->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="category_id" name="category_id" label="Category *" required>
                    <option value="">Select</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" {{ old('category_id', $asset->category_id) == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="asset_status_id" name="asset_status_id" label="Status *" required>
                    <option value="">Select</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status->id }}" {{ old('asset_status_id', $asset->asset_status_id) == $status->id ? 'selected' : '' }}>{{ $status->name }}</option>
                    @endforeach
                </x-select>
            </div>
        </x-card>

        <x-card title="Device Details">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="brand" name="brand" label="Brand *" required :value="old('brand', $asset->brand)" />
                <x-input id="model" name="model" label="Model *" required :value="old('model', $asset->model)" />
                <x-input id="serial_number" name="serial_number" label="Serial Number *" required :value="old('serial_number', $asset->serial_number)" />
                <x-input id="hostname" name="hostname" label="Hostname *" required :value="old('hostname', $asset->hostname)" />
                <x-select id="location_id" name="location_id" label="Location *" required>
                    <option value="">Select</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" {{ old('location_id', $asset->location_id) == $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                    @endforeach
                </x-select>
                <x-input id="purchase_year" type="number" name="purchase_year" label="Purchase Year" :value="old('purchase_year', $asset->purchase_year)" />
                <x-input id="vendor" name="vendor" label="Vendor" :value="old('vendor', $asset->vendor)" />
                <x-input id="purchase_price" type="number" step="0.01" name="purchase_price" label="Purchase Price" :value="old('purchase_price', $asset->purchase_price)" />
            </div>
        </x-card>

        <x-card title="Network & Software">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="os_version" name="os_version" label="OS Version" :value="old('os_version', $asset->os_version)" />
                <x-input id="mac_address" name="mac_address" label="MAC Address" :value="old('mac_address', $asset->mac_address)" />
                <x-input id="static_ip" name="static_ip" label="Static IP" :value="old('static_ip', $asset->static_ip)" />
                <x-select id="current_user_id" name="current_user_id" label="Current User">
                    <option value="">Select</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" {{ old('current_user_id', $asset->current_user_id) == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="admin_it_pic" name="admin_it_pic" label="Admin IT PIC">
                    <option value="">Select</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" {{ old('admin_it_pic', $asset->admin_it_pic) == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                    @endforeach
                </x-select>
            </div>
        </x-card>

        <x-card title="Notes">
            <div>
                <x-textarea id="repair_notes" name="repair_notes" label="Repair Notes" rows="4" :value="old('repair_notes', $asset->repair_notes)" />
            </div>
        </x-card>

        <div class="flex justify-end gap-3">
            <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">Update Asset</x-button>
        </div>
    </form>
</div>
@endsection