@extends('layouts.app')

@section('title', 'Transfer History')

@section('content')
<x-page-header title="Transfer History" subtitle="View all asset transfers and their status.">
    <x-slot:actions>
        {{-- Transfers are always started from an asset (there is no
             transfers.create route - the flow lives at
             /assets/{asset}/transfer), so the button walks the user to the
             register where they pick the asset. Linking it to a non-existent
             route made the whole page 500. --}}
        <x-button variant="secondary" size="sm" :href="route('assets.index')" title="Pick the asset you want to transfer">+ New Transfer</x-button>
    </x-slot:actions>
</x-page-header>

<x-card class="mb-6">
    <form method="GET" action="{{ route('transfers.index') }}" class="flex flex-wrap items-end gap-3">
        <div class="flex-1 min-w-[180px]">
            <label class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">Search</label>
            <x-input type="text" name="search" :value="request('search')" placeholder="Transfer #, Asset ID, Hostname, User…" />
        </div>
        <div class="min-w-[130px]">
            <label class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">Status</label>
            <x-select name="status">
                <option value="">All</option>
                <option value="approved" {{ request('status') === 'approved' ? 'selected' : '' }}>Approved</option>
                <option value="pending" {{ request('status') === 'pending' ? 'selected' : '' }}>Pending</option>
                <option value="rejected" {{ request('status') === 'rejected' ? 'selected' : '' }}>Rejected</option>
            </x-select>
        </div>
        <div>
            <label class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">From</label>
            <x-input type="date" name="from" :value="request('from')" />
        </div>
        <div>
            <label class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">To</label>
            <x-input type="date" name="to" :value="request('to')" />
        </div>
        <div class="flex items-center gap-2">
            <x-button type="submit" variant="primary" size="sm">Apply</x-button>
            <x-button type="button" variant="secondary" size="sm" @click="window.location.href='{{ route('transfers.index') }}'">Reset</x-button>
        </div>
    </form>
</x-card>

@if($transfers->count() > 0)
<x-table :headers="['Transfer #', 'Date', 'Asset', 'From', 'To', 'Submitted By', 'Status', 'Action']">
    @foreach($transfers as $transfer)
        @php($fatDocument = $transfer->documents->firstWhere('document_type', 'FAT'))
        <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-white/5">
            <td class="py-3 px-4">{{ $transfer->transfer_number }}</td>
            <td class="py-3 px-4">{{ $transfer->transfer_date?->format('Y-m-d') }}</td>
            <td class="py-3 px-4">
                <a href="{{ route('assets.show', $transfer->asset_id) }}" class="text-brand-600 hover:text-brand-700 dark:text-brand-400">
                    {{ $transfer->asset?->asset_id }}
                </a>
                <span class="text-xs text-gray-500 block dark:text-gray-400">{{ $transfer->asset?->brand }} {{ $transfer->asset?->model }}</span>
            </td>
            <td class="py-3 px-4">
                {{ $transfer->fromUser?->name }}
                <span class="text-xs text-gray-500 block dark:text-gray-400">{{ $transfer->fromLocation?->name }}</span>
            </td>
            <td class="py-3 px-4">
                {{ $transfer->toUser?->name }}
                <span class="text-xs text-gray-500 block dark:text-gray-400">{{ $transfer->toLocation?->name }}</span>
            </td>
            <td class="py-3 px-4">{{ $transfer->submitter?->name }}</td>
            <td class="py-3 px-4">
                @if($transfer->status === 'approved')
                    <x-badge variant="success">Approved</x-badge>
                @elseif($transfer->status === 'pending')
                    <x-badge variant="warning">Pending</x-badge>
                @elseif($transfer->status === 'rejected')
                    <x-badge variant="error">Rejected</x-badge>
                @else
                    <x-badge variant="gray">{{ $transfer->status }}</x-badge>
                @endif
            </td>
            <td class="py-3 px-4">
                <div class="flex items-center gap-3">
                    <a href="{{ route('assets.show', $transfer->asset_id) }}" class="text-brand-600 hover:text-brand-700 dark:text-brand-400">View Asset</a>
                    @if($fatDocument)
                        <a href="{{ route('documents.download', $fatDocument) }}" class="inline-flex items-center gap-1 text-theme-sm text-brand-500 hover:text-brand-600">
                            <x-icon name="download" class="h-4 w-4" /> FAT PDF
                        </a>
                    @endif
                </div>
            </td>
        </tr>
    @endforeach
</x-table>

{{ $transfers->links('components.pagination') }}
@else
<x-card class="text-center py-12">
    <p class="text-theme-sm text-gray-400">No transfers found.</p>
</x-card>
@endif
@endsection