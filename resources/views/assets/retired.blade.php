@extends('layouts.app')

@section('title', 'Retired & Disposed Assets')

@section('content')
<x-page-header title="Retired & Disposed Assets" subtitle="View and manage retired or disposed assets.">
    <x-slot:actions>
        @can('export-assets')
            <x-button variant="success" size="sm" :href="route('assets.export', ['archived' => 'include'] + request()->only('search'))">Export Excel</x-button>
        @endcan
    </x-slot:actions>
</x-page-header>

<x-card class="mb-6" padding="p-4">
    <form method="GET" action="{{ route('assets.retired') }}" class="flex items-center gap-3">
        <x-input name="search" :value="request('search')" placeholder="Search by Asset ID, Serial, Hostname, User..." class="flex-1" />
        <x-button type="submit" variant="secondary">Search</x-button>
        <x-button type="button" variant="outline" @click="window.location.href='{{ route('assets.retired') }}'">Reset</x-button>
    </form>
</x-card>

@if($assets->count() > 0)
<x-card padding="p-0">
    <x-table :headers="['Asset ID', 'Category', 'Brand/Model', 'Serial', 'Location', 'Last User', 'Status', 'Retired', 'Action']">
        @foreach($assets as $asset)
        <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-white/5 transition-colors">
            <td class="py-3 px-4">{{ $asset->asset_id }}</td>
            <td class="py-3 px-4">{{ $asset->category?->name }}</td>
            <td class="py-3 px-4">{{ $asset->brand }} {{ $asset->model }}</td>
            <td class="py-3 px-4">{{ $asset->serial_number }}</td>
            <td class="py-3 px-4">{{ $asset->location?->name }}</td>
            <td class="py-3 px-4">{{ $asset->currentUser?->name }}</td>
            <td class="py-3 px-4">
                @if($asset->status?->name === 'Retired')
                    <x-badge variant="gray">Retired</x-badge>
                @else
                    <x-badge variant="error">Disposed</x-badge>
                @endif
            </td>
            <td class="py-3 px-4 text-xs text-gray-500 dark:text-gray-400">{{ $asset->retire_date?->format('Y-m-d') }}</td>
            <td class="py-3 px-4">
                <x-button variant="ghost" size="sm" :href="route('assets.show', $asset)">View</x-button>
            </td>
        </tr>
        @endforeach
    </x-table>
</x-card>

<div class="mt-4">
    {{ $assets->links() }}
</div>
@else
<x-card class="text-center py-8">
    No retired or disposed assets found.
</x-card>
@endif
@endsection