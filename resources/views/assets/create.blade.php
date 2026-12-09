@extends('layouts.app')

@section('title', 'Add Asset')
@section('header', 'Add Asset')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <x-page-header title="Add Asset" subtitle="Create a new inventory record with all essential hardware and ownership details.">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="route('assets.index')">Back to Assets</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="/assets" class="space-y-6" x-data="{ show: false }" x-init="show = true">
        @csrf

        <x-card title="Basic Information">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="asset_id" name="asset_id" label="Asset ID *" required :value="old('asset_id')" placeholder="e.g. LAPTOP-001" />
                <x-select id="company_id" name="company_id" label="Company *" required>
                    <option value="">Select company</option>
                    @foreach($companies as $company)
                        <option value="{{ $company->id }}" {{ old('company_id') == $company->id ? 'selected' : '' }}>{{ $company->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="category_id" name="category_id" label="Category *" required>
                    <option value="">Select category</option>
                    @foreach($categories as $category)
                        <option value="{{ $category->id }}" {{ old('category_id') == $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                    @endforeach
                </x-select>
                <x-select id="asset_status_id" name="asset_status_id" label="Status *" required>
                    <option value="">Select status</option>
                    @foreach($statuses as $status)
                        <option value="{{ $status->id }}" {{ old('asset_status_id') == $status->id ? 'selected' : '' }}>{{ $status->name }}</option>
                    @endforeach
                </x-select>
            </div>
        </x-card>

        <x-card title="Device Details">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="brand" name="brand" label="Brand *" required :value="old('brand')" />
                <x-input id="model" name="model" label="Model *" required :value="old('model')" />
                <x-input id="serial_number" name="serial_number" label="Serial Number *" required :value="old('serial_number')" />
                <x-input id="hostname" name="hostname" label="Hostname *" required :value="old('hostname')" />
                <x-select id="location_id" name="location_id" label="Location *" required>
                    <option value="">Select location</option>
                    @foreach($locations as $location)
                        <option value="{{ $location->id }}" {{ old('location_id') == $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                    @endforeach
                </x-select>
                <x-input id="purchase_year" type="number" name="purchase_year" label="Purchase Year" :value="old('purchase_year')" placeholder="e.g. 2024" />
                <x-input id="vendor" name="vendor" label="Vendor" :value="old('vendor')" />
                <x-input id="purchase_price" type="number" step="0.01" name="purchase_price" label="Purchase Price" :value="old('purchase_price')" />
            </div>
        </x-card>

        <x-card title="Network & Software">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="os_version" name="os_version" label="OS Version" :value="old('os_version')" />
                <x-input id="mac_address" name="mac_address" label="MAC Address" :value="old('mac_address')" placeholder="AA:BB:CC:DD:EE:FF" />
                <x-input id="static_ip" name="static_ip" label="Static IP" :value="old('static_ip')" />
                <x-select id="current_user_id" name="current_user_id" label="Current User">
                    <option value="">Select user</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" {{ old('current_user_id') == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                    @endforeach
                </x-select>
                <x-input id="software_license" name="software_license" label="Software License" :value="old('software_license')" />
                <x-input id="warranty_until" type="date" name="warranty_until" label="Warranty Until" :value="old('warranty_until')" />
                <x-select id="admin_it_pic" name="admin_it_pic" label="Admin IT PIC">
                    <option value="">Select user</option>
                    @foreach($users as $user)
                        <option value="{{ $user->id }}" {{ old('admin_it_pic') == $user->id ? 'selected' : '' }}>{{ $user->name }}</option>
                    @endforeach
                </x-select>
            </div>
        </x-card>

        <div class="flex justify-end gap-3">
            <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">Save Asset</x-button>
        </div>
    </form>
</div>
@endsection