@extends('layouts.app')

@section('title', 'Device Scan — ' . $asset->asset_id)

@section('content')
<x-page-header :title="'Device Scan — ' . $asset->asset_id" subtitle="Replacement for the legacy EXE Scan button. <strong>Open this page on the device being audited</strong>, click Scan once, then submit. The browser reports only what it can truthfully read — serial / hostname / MAC can be typed from the device label below.">

</x-page-header>

<x-card class="mb-6">
    <div class="grid grid-cols-2 gap-2 text-sm mb-4">
        <div><span class="text-gray-500 dark:text-gray-400">Registered:</span> {{ $asset->brand }} {{ $asset->model }} · {{ $asset->serial_number }} · {{ $asset->hostname }}</div>
        <div><span class="text-gray-500 dark:text-gray-400">Registered OS / RAM / IP:</span> {{ $asset->os_version }} · {{ $asset->ram }} · {{ $asset->static_ip }}</div>
    </div>

    <x-button type="button" variant="primary" size="lg" onclick="scanDevice()">
        Scan Device (1 click)
    </x-button>
    <span id="scan-status" class="ml-3 text-sm text-success-600 font-semibold dark:text-success-400"></span>

    <div class="overflow-x-auto mt-4" id="scan-preview" style="display:none">
        <x-table :headers="['Field', 'Collected', 'Registered']">
            <tbody id="scan-rows"></tbody>
        </x-table>
    </div>
</x-card>

<form method="POST" action="{{ route('assets.audit.device.submit', $asset) }}" class="space-y-6">
    @csrf
    <input type="hidden" name="browser_os" id="browser_os">
    <input type="hidden" name="browser_ram" id="browser_ram">
    <input type="hidden" name="browser_processor" id="browser_processor">
    <input type="hidden" name="browser_storage" id="browser_storage">
    <input type="hidden" name="browser_gpu" id="browser_gpu">

    <x-card>
        <div class="bg-gray-50 border border-gray-200 rounded p-3 text-sm dark:bg-gray-900 dark:border-gray-700 mb-4">
            Browser sandbox <strong>cannot</strong> read serial / hostname / MAC. Type them from the
            device label if you verify them physically — leave empty to skip (they will not be compared).
        </div>

        <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
            {{-- These three read old() so a rejected submit keeps what was typed.
                 Without it, hitting a validation rule cleared the serial, hostname
                 and MAC but left Notes alone - the worst mix, because the form
                 looked partly filled and the user could not tell which half was
                 real. All three are capped at 255 server-side, so a long value
                 pasted from a label can legitimately be rejected. --}}
            <x-input id="manual_serial" name="manual_serial" label="Serial Number (from label)" :value="old('manual_serial')" placeholder="{{ $asset->serial_number }}" />
            <x-input id="manual_hostname" name="manual_hostname" label="Hostname" :value="old('manual_hostname')" placeholder="{{ $asset->hostname }}" />
            <x-input id="manual_mac" name="manual_mac" label="MAC Address" :value="old('manual_mac')" placeholder="{{ $asset->mac_address }}" />
        </div>

        <x-textarea id="notes" name="notes" label="Notes" rows="2" :value="old('notes')" />
    </x-card>

    <div class="flex flex-wrap items-center gap-2 pt-2">
        <x-button type="submit" variant="success">Submit Audit</x-button>
        <x-button type="button" variant="secondary" @click="window.location.href='{{ route('assets.audit', $asset) }}'">Manual Form</x-button>
        <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
    </div>
</form>

<script>
    const REGISTERED = {
        os_version: @json($asset->os_version),
        ram: @json($asset->ram),
        processor: @json($asset->processor),
        storage: @json($asset->storage),
        static_ip: @json($asset->static_ip),
    };

    async function scanDevice() {
        const status = document.getElementById('scan-status');
        status.textContent = 'Scanning…';

        const os = collectOs();
        const ram = navigator.deviceMemory ? navigator.deviceMemory + ' GB' : '';
        const processor = navigator.hardwareConcurrency ? navigator.hardwareConcurrency + ' threads' : '';
        const gpu = collectGpu();
        let storage = '';
        try {
            if (navigator.storage && navigator.storage.estimate) {
                const est = await navigator.storage.estimate();
                if (est && est.quota) {
                    storage = (est.quota / 1073741824).toFixed(0) + ' GB (approx)';
                }
            }
        } catch (e) {}

        document.getElementById('browser_os').value = os;
        document.getElementById('browser_ram').value = ram;
        document.getElementById('browser_processor').value = processor;
        document.getElementById('browser_storage').value = storage;
        document.getElementById('browser_gpu').value = gpu;

        const fields = [
            ['OS', os, REGISTERED.os_version],
            ['RAM', ram, REGISTERED.ram],
            ['Processor', processor, REGISTERED.processor],
            ['Storage', storage, REGISTERED.storage],
            ['GPU (device)', gpu, ''],
        ];

        const rows = fields.map(function (f) {
            const name = f[0], actual = f[1], reg = f[2];
            let badge = '<span class="text-gray-400">not collected</span>';
            if (actual && reg) {
                const token = (reg || '').split(/[ ,]/)[0];
                const hit = token && actual.toLowerCase().indexOf(token.toLowerCase()) >= 0;
                badge = hit
                    ? '<span class="text-green-600 font-semibold dark:text-green-400">match</span>'
                    : '<span class="text-gray-700 font-semibold dark:text-gray-100">differs</span>';
            } else if (actual) {
                badge = '<span class="text-gray-600 dark:text-gray-400">collected</span>';
            }
            return '<tr class="border-b border-gray-100 dark:border-gray-800">'
                + '<td class="py-3 px-4">' + name + '</td>'
                + '<td class="py-3 px-4">' + (actual || '—') + '</td>'
                + '<td class="py-3 px-4">' + (reg || '—') + ' ' + badge + '</td>'
                + '</tr>';
        }).join('');

        document.getElementById('scan-rows').innerHTML = rows;
        document.getElementById('scan-preview').style.display = '';
        status.textContent = 'Collected ' + fields.filter(function (f) { return f[1]; }).length + '/' + fields.length + ' fields.';
    }

    function collectOs() {
        const ua = navigator.userAgent;
        let os = '';
        const w = ua.match(/Windows NT ([\d.]+)/);
        if (w) { os = 'Windows ' + w[1]; }
        else if (/Mac OS X/.test(ua)) { os = (ua.match(/Mac OS X ([\d_.]+)/) || ['', ''])[0].replace(/_/g, '.'); }
        else if (/Linux/.test(ua)) { os = 'Linux'; }
        else { os = ua; }

        if (navigator.userAgentData && navigator.userAgentData.platformVersion && /Windows/.test(os)) {
            os = 'Windows 10.0.' + navigator.userAgentData.platformVersion;
        }
        return os;
    }

    function collectGpu() {
        try {
            const canvas = document.createElement('canvas');
            const gl = canvas.getContext('webgl') || canvas.getContext('experimental-webgl');
            const ext = gl.getExtension('WEBGL_debug_renderer_info');
            if (ext) { return gl.getParameter(ext.UNMASKED_RENDERER_WEBGL) || ''; }
        } catch (e) {}
        return '';
    }
</script>
@endsection