@extends('layouts.app')

@section('title', 'Reports')

@section('content')
<x-page-header title="Reports" subtitle="Asset inventory reports and analytics.">
    <x-slot:actions>
        <x-button variant="success" size="sm" :href="route('reports.export', request()->only(['company', 'location']))"><x-icon name="download" class="h-4 w-4" /> Export CSV</x-button>
    </x-slot:actions>
</x-page-header>

<x-card class="mb-6">
    <form method="GET" action="{{ route('reports.index') }}" class="flex flex-wrap items-end gap-3">
        <div class="min-w-[160px]">
            <label class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">Company</label>
            <x-select name="company">
                <option value="">All</option>
                @foreach($companies as $c)
                    <option value="{{ $c->id }}" {{ (string) request('company') === (string) $c->id ? 'selected' : '' }}>{{ $c->name }}</option>
                @endforeach
            </x-select>
        </div>
        <div class="min-w-[160px]">
            <label class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">Location</label>
            <x-select name="location">
                <option value="">All</option>
                @foreach($locations as $l)
                    <option value="{{ $l->id }}" {{ (string) request('location') === (string) $l->id ? 'selected' : '' }}>{{ $l->name }}</option>
                @endforeach
            </x-select>
        </div>
        <x-button type="submit" variant="primary" size="sm">Apply</x-button>
    </form>
</x-card>

<div class="ec-kpi-band stagger mb-6">
    <div class="ec-kpi ec-kpi-blue">
        <span class="ec-kpi-pill">{{ number_format($totalAssets) }}</span>
        <span class="ec-kpi-text">
            <span class="ec-kpi-label">Total Assets</span>
            <span class="ec-kpi-hint">In the register</span>
        </span>
    </div>
    <div class="ec-kpi ec-kpi-cream">
        <span class="ec-kpi-pill" style="font-size:14px;">Rp {{ number_format($totalValue, 0, ',', '.') }}</span>
        <span class="ec-kpi-text">
            <span class="ec-kpi-label">Purchase Value</span>
            <span class="ec-kpi-hint">Total recorded</span>
        </span>
    </div>
    <div class="ec-kpi ec-kpi-gray">
        <span class="ec-kpi-pill" style="font-size:14px;">Rp {{ number_format($repairCostThisYear, 0, ',', '.') }}</span>
        <span class="ec-kpi-text">
            <span class="ec-kpi-label">Repair Cost {{ now()->year }}</span>
            <span class="ec-kpi-hint">This year</span>
        </span>
    </div>
    <div class="ec-kpi ec-kpi-green">
        <span class="ec-kpi-pill">{{ $auditedLast12Months }}</span>
        <span class="ec-kpi-text">
            <span class="ec-kpi-label">Audited (12mo)</span>
            <span class="ec-kpi-hint">Never: {{ $neverAudited }}</span>
        </span>
    </div>
    <div class="ec-kpi" style="border-left:3px solid #F04438;">
        <span class="ec-kpi-pill" style="color:#B42318;">{{ $openMismatches }}</span>
        <span class="ec-kpi-text">
            <span class="ec-kpi-label">Open Mismatches</span>
            <span class="ec-kpi-hint">Needs review</span>
        </span>
    </div>
</div>

<div class="stagger grid grid-cols-1 md:grid-cols-2 gap-6">
    <x-card>
        <h2 class="text-lg font-semibold mb-4">Audit Coverage</h2>
        <dl class="space-y-2 text-theme-sm">
            <div class="flex items-center justify-between border-b border-gray-100 pb-2 dark:border-gray-800">
                <dt class="text-gray-600 dark:text-gray-300">Audited in the last 12 months</dt>
                <dd class="font-semibold text-gray-900 dark:text-white">{{ $auditedLast12Months }} of {{ $totalAssets }}</dd>
            </div>
            <div class="flex items-center justify-between border-b border-gray-100 pb-2 dark:border-gray-800">
                <dt class="text-gray-600 dark:text-gray-300">Never audited</dt>
                <dd class="font-semibold {{ $neverAudited > 0 ? 'text-warning-600 dark:text-warning-400' : 'text-gray-900 dark:text-white' }}">{{ $neverAudited }}</dd>
            </div>
            <div class="flex items-center justify-between border-b border-gray-100 pb-2 dark:border-gray-800">
                <dt class="text-gray-600 dark:text-gray-300">Open mismatches</dt>
                <dd class="font-semibold {{ $openMismatches > 0 ? 'text-error-600 dark:text-error-400' : 'text-gray-900 dark:text-white' }}">{{ $openMismatches }}</dd>
            </div>
            <div class="flex items-center justify-between">
                <dt class="text-gray-600 dark:text-gray-300">Coverage</dt>
                <dd class="font-semibold text-gray-900 dark:text-white">{{ $totalAssets > 0 ? round($auditedLast12Months / $totalAssets * 100) : 0 }}%</dd>
            </div>
        </dl>
    </x-card>

    @foreach([['Assets by Category', $byCategory], ['Assets by Status', $byStatus], ['Assets by Location', $byLocation], ['Assets by Company', $byCompany]] as $section)
        <x-card>
            <h2 class="text-lg font-semibold mb-4">{{ $section[0] }}</h2>
            <div class="overflow-x-auto">
                <x-table :headers="['Name', 'Assets', 'Value (Rp)']">
                    @forelse($section[1] as $row)
                        <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-white/5">
                            <td class="py-3 px-4">{{ $row->name }}</td>
                            <td class="py-3 px-4 text-right">{{ $row->total }}</td>
                            <td class="py-3 px-4 text-right">{{ number_format($row->value, 0, ',', '.') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="3" class="py-8 text-center text-gray-500 dark:text-gray-400">No data.</td></tr>
                    @endforelse
                </x-table>
            </div>
        </x-card>
    @endforeach
</div>
@endsection