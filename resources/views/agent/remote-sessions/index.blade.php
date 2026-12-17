@extends('layouts.app')

@section('title', 'Remote Sessions')

@section('content')
<div class="flex flex-col gap-4">
    <x-page-header title="Remote Sessions" subtitle="Active and historical remote desktop sessions">
        <x-slot:actions>
            {{-- No create form here: a session only exists once a device asks
                 for one, which happens from Live Fleet or the asset page. --}}
            <x-button variant="primary" size="sm" :href="route('agent.fleet')">
                <x-icon name="plus" class="h-4 w-4" /> Start from Live Fleet
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if($sessions->isEmpty())
        <div class="p-6 text-center text-gray-600 dark:text-gray-300">
            <span class="text-6xl mb-3">🖥️</span>
            <p>No remote sessions found</p>
            <p class="text-theme-sm">Start a new session from the Live Fleet or asset detail page.</p>
        </div>
    @else
        <div class="overflow-x-auto">
            <table class="table-enterprise w-full">
                <thead>
                    <tr>
                        <th class="text-left">Asset</th>
                        <th class="text-left">SID</th>
                        <th class="text-left">Role</th>
                        <th class="text-left">View Only</th>
                        <th class="text-left">Active</th>
                        <th class="text-left">Expires</th>
                        <th class="text-left">Created</th>
                        <th class="text-left">Events</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach($sessions as $session)
                        <tr class="align-top border-b py-3 dark:border-gray-700">
                            <td class="font-medium text-gray-900 dark:text-white">
                                {{ $session->asset?->asset_id ?? '—' }}
                                @if($session->asset)
                                    <br><span class="text-theme-xs text-gray-500 dark:text-gray-400">{{ $session->asset->hostname }}</span>
                                @endif
                            </td>
                            <td class="text-theme-sm text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                {{-- The sid, not the row secret: this is the key
                                     the gateway signs and logs against, while
                                     session_token never leaves the server. --}}
                                <span title="{{ $session->uuid }}">{{ Str::limit($session->uuid, 8) }}…</span>
                            </td>
                            <td>
                                <span class="px-2 py-0.5 rounded text-theme-sm font-medium 
                                    {{ $session->role === 'controller' ? 'text-brand-600' : 'text-gray-600' }}">
                                    {{ ucfirst($session->role) }}
                                </span>
                            </td>
                            <td>
                                @if($session->view_only)
                                    <span class="px-2 py-0.5 rounded text-sm text-green-600">Yes</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-sm text-gray-500">No</span>
                                @endif
                            </td>
                            <td>
                                @if($session->isActive())
                                    <span class="px-2 py-0.5 rounded text-sm text-green-600">Yes</span>
                                @else
                                    <span class="px-2 py-0.5 rounded text-sm text-red-500">No</span>
                                @endif
                            </td>
                            <td class="text-theme-xs text-gray-500 dark:text-gray-400">
                                {{ $session->expires_at?->diffForHumans(['locale' => 'en']) ?? '—' }}
                            </td>
                            <td class="text-theme-xs text-gray-500 dark:text-gray-400">
                                {{ $session->created_at?->diffForHumans(['locale' => 'en']) ?? '—' }}
                            </td>
                            <td class="text-theme-xs text-gray-500 dark:text-gray-400">
                                {{ $session->events->count() }}
                            </td>
                            <td class="text-right whitespace-nowrap">
                                <a href="{{ route('remote-sessions.show', $session) }}" class="text-theme-sm text-gray-700 hover:text-brand-600 dark:text-gray-200 dark:hover:text-brand-400">
                                    <x-icon name="eye" class="h-3.5 w-3.5" /> View
                                </a>
                                @if($session->isActive())
                                    <a href="{{ route('remote-sessions.viewer', $session) }}" class="ml-3 text-theme-sm text-brand-600 hover:text-brand-700 dark:text-brand-400 dark:hover:text-brand-300">
                                        <x-icon name="remote" class="h-3.5 w-3.5" /> Viewer
                                    </a>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection