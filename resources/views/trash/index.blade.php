@extends('layouts.app')

@section('title', 'Recycle Bin')

@section('content')
<x-page-header title="Recycle Bin" subtitle="Deleted assets and devices, kept until an admin restores or removes them for good." />

@if(session('success'))
    <div class="mb-5 rounded-lg border border-success-200 bg-success-50 px-4 py-3 dark:border-success-500/30 dark:bg-success-500/10">
        <p class="text-theme-sm text-success-700 dark:text-success-300">{{ session('success') }}</p>
    </div>
@endif

{{-- Archived assets --}}
<x-card class="mb-6 overflow-hidden">
    <h2 class="border-b border-gray-100 px-4 py-3 text-theme-sm font-semibold text-gray-900 dark:border-gray-800 dark:text-white">
        Archived assets
    </h2>

    @if($assets->isEmpty())
        <p class="px-4 py-6 text-theme-sm text-gray-400 dark:text-gray-500">Nothing here.</p>
    @else
        <div class="w-full overflow-x-auto">
            <table class="table-enterprise">
                <thead>
                    <tr>
                        <th>Asset</th>
                        <th>Brand / Model</th>
                        <th>Category</th>
                        <th>Company</th>
                        <th>Archived</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($assets as $asset)
                        <tr class="align-top">
                            <td class="min-w-[140px]">
                                <a href="{{ route('assets.show', $asset) }}" class="font-semibold text-brand-600 hover:underline dark:text-brand-400">{{ $asset->asset_id }}</a>
                                <p class="mt-0.5 text-theme-xs text-gray-500 dark:text-gray-400">{{ $asset->serial_number ?: '—' }}</p>
                            </td>
                            <td class="min-w-[130px] break-words">{{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) ?: '—' }}</td>
                            <td class="min-w-[100px]">{{ $asset->category?->name ?? '—' }}</td>
                            <td class="min-w-[120px] break-words">{{ $asset->company?->name ?? '—' }}</td>
                            <td class="whitespace-nowrap text-theme-xs text-gray-500 dark:text-gray-400">{{ $asset->updated_at?->diffForHumans(['locale' => 'en']) }}</td>
                            <td class="whitespace-nowrap text-right">
                                <div class="inline-flex items-center gap-2">
                                    <form method="POST" action="{{ route('trash.assets.restore', $asset) }}">
                                        @csrf
                                        <x-button type="submit" variant="secondary" size="sm">Restore</x-button>
                                    </form>
                                    @can('forceDelete', $asset)
                                        <form method="POST" action="{{ route('assets.force-destroy', $asset) }}"
                                              onsubmit="return confirm('Hapus permanen {{ $asset->asset_id }} beserta seluruh riwayatnya? Tindakan ini tidak bisa dibatalkan.');">
                                            @csrf
                                            @method('DELETE')
                                            <input type="hidden" name="confirm_asset_id" value="{{ $asset->asset_id }}">
                                            <x-button type="submit" variant="danger" size="sm">Hapus permanen</x-button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($assets->hasPages())
            <div class="border-t border-gray-100 px-4 dark:border-gray-800">
                {{ $assets->links('components.pagination') }}
            </div>
        @endif
    @endif
</x-card>

{{-- Revoked devices --}}
<x-card class="overflow-hidden">
    <h2 class="border-b border-gray-100 px-4 py-3 text-theme-sm font-semibold text-gray-900 dark:border-gray-800 dark:text-white">
        Revoked devices
    </h2>

    @if($devices->isEmpty())
        <p class="px-4 py-6 text-theme-sm text-gray-400 dark:text-gray-500">Nothing here.</p>
    @else
        <div class="w-full overflow-x-auto">
            <table class="table-enterprise">
                <thead>
                    <tr>
                        <th>Device</th>
                        <th>Hostname</th>
                        <th>User</th>
                        <th>Last seen</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($devices as $device)
                        <tr class="align-top">
                            <td class="min-w-[140px]">
                                <p class="font-semibold text-gray-900 dark:text-white">{{ $device->name }}</p>
                                <p class="mt-0.5 break-all text-theme-xs text-gray-500 dark:text-gray-400">{{ $device->device_id ?? '—' }}</p>
                            </td>
                            <td class="min-w-[120px] break-all">{{ $device->telemetry?->hostname ?? '—' }}</td>
                            <td class="min-w-[100px] break-words">{{ $device->telemetry?->logged_in_user ?? '—' }}</td>
                            <td class="whitespace-nowrap text-theme-xs text-gray-500 dark:text-gray-400">{{ $device->last_used_at?->diffForHumans(['locale' => 'en']) ?? 'never' }}</td>
                            <td class="whitespace-nowrap text-right">
                                <div class="inline-flex items-center gap-2">
                                    <form method="POST" action="{{ route('trash.devices.restore', $device) }}">
                                        @csrf
                                        <x-button type="submit" variant="secondary" size="sm">Restore</x-button>
                                    </form>
                                    <form method="POST" action="{{ route('agent.destroy', $device) }}"
                                          onsubmit="return confirm('Hapus permanen device {{ $device->name }}? Tindakan ini tidak bisa dibatalkan.');">
                                        @csrf
                                        <x-button type="submit" variant="danger" size="sm">Hapus permanen</x-button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
        @if($devices->hasPages())
            <div class="border-t border-gray-100 px-4 dark:border-gray-800">
                {{ $devices->links('components.pagination') }}
            </div>
        @endif
    @endif
</x-card>
@endsection
