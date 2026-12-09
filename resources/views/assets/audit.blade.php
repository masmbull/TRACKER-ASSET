@extends('layouts.app')

@section('title', 'Audit Asset')

@section('content')
<x-page-header :title="'Audit Asset ' . $asset->asset_id" subtitle="Compare registered hardware against actual device data. The system computes MATCH / MISMATCH / INCOMPLETE automatically.">
    <x-slot:actions>
        <a href="{{ route('assets.audit.device', $asset) }}" class="inline-flex items-center gap-2 bg-brand-500 hover:bg-brand-600 text-white px-4 py-2.5 rounded-lg text-sm font-medium transition-colors">
            <x-icon name="cpu" class="h-4 w-4" />
            Device Scan (1 click)
        </a>
    </x-slot:actions>
</x-page-header>

<div class="mb-4 rounded-lg border border-brand-200 bg-brand-50 p-3 text-sm dark:border-brand-800 dark:bg-brand-500/10">
    <strong>Recommended:</strong> open the page on the device itself and use the
    <a href="{{ route('assets.audit.device', $asset) }}" class="text-brand-600 font-semibold hover:text-brand-700 dark:text-brand-400">Device Scan (1 click)</a>
    — browser auto-collects OS/RAM/CPU/GPU and compares automatically.
</div>

<x-card title="Registered Data" class="mb-6">
    <dl class="grid grid-cols-2 gap-2">
        <dt class="font-medium">Hostname</dt><dd>{{ $asset->hostname }}</dd>
        <dt class="font-medium">Serial Number</dt><dd>{{ $asset->serial_number }}</dd>
        <dt class="font-medium">Processor</dt><dd>{{ $asset->processor }}</dd>
        <dt class="font-medium">RAM</dt><dd>{{ $asset->ram }}</dd>
        <dt class="font-medium">Storage</dt><dd>{{ $asset->storage }}</dd>
        <dt class="font-medium">OS</dt><dd>{{ $asset->os_version }}</dd>
        <dt class="font-medium">MAC Address</dt><dd>{{ $asset->mac_address }}</dd>
        <dt class="font-medium">IP Address</dt><dd>{{ $asset->static_ip }}</dd>
    </dl>
</x-card>

@if($asset->audits->count() > 0)
<x-card title="Previous Audits" class="mb-6">
    <x-table :headers="['Date', 'Result', 'Mismatches', 'Auditor']">
        @foreach($asset->audits as $audit)
        <tr class="border-b border-gray-100 dark:border-gray-800">
            <td class="py-3 px-4">{{ $audit->audit_date->format('Y-m-d H:i') }}</td>
            <td class="py-3 px-4">
                <x-badge :variant="strtolower($audit->result)">
                    {{ $audit->result }}
                </x-badge>
            </td>
            <td class="py-3 px-4 text-xs">
                @if(!empty($audit->mismatches))
                    <ul class="list-disc ml-4">
                        @foreach($audit->mismatches as $field => $values)
                            <li><strong>{{ $field }}</strong>: registered "{{ $values['registered'] }}" / actual "{{ $values['actual'] }}"</li>
                        @endforeach
                    </ul>
                @else
                    <span class="text-gray-400">—</span>
                @endif
            </td>
            <td class="py-3 px-4">{{ $audit->auditor?->name }}</td>
        </tr>
        @endforeach
    </x-table>
</x-card>
@endif

<form method="POST" action="/assets/{{ $asset->id }}/audit" class="space-y-6">
    @csrf

    <x-card title="Enter Actual Device Data">
        <p class="text-sm text-gray-500 dark:text-gray-400 mb-4">The result (MATCH / MISMATCH / INCOMPLETE) is computed by the system from your input — it cannot be chosen manually.</p>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <x-input id="device_hostname" name="device_hostname" label="Device Hostname *" required :value="old('device_hostname', $asset->hostname)" />
            <x-input id="device_serial" name="device_serial" label="Device Serial Number *" required :value="old('device_serial', $asset->serial_number)" />
            <x-input id="device_brand" name="device_brand" label="Brand" :value="old('device_brand', $asset->brand)" />
            <x-input id="device_model" name="device_model" label="Model" :value="old('device_model', $asset->model)" />
            <x-input id="device_processor" name="device_processor" label="Processor" :value="old('device_processor')" />
            <x-input id="device_ram" name="device_ram" label="RAM" :value="old('device_ram')" />
            <x-input id="device_storage" name="device_storage" label="Storage" :value="old('device_storage')" />
            <x-input id="device_os" name="device_os" label="OS" :value="old('device_os')" />
            <x-input id="device_mac" name="device_mac" label="MAC Address" :value="old('device_mac', $asset->mac_address)" />
            <x-input id="device_ip" name="device_ip" label="IP Address" :value="old('device_ip', $asset->static_ip)" />
        </div>

        <x-textarea id="notes" name="notes" label="Notes" :value="old('notes')" />
    </x-card>

    <div class="flex flex-wrap items-center gap-2 pt-4">
        <x-button type="submit" variant="primary">Submit Audit</x-button>
        <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
    </div>
</form>
@endsection