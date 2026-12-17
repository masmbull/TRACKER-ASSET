@extends('layouts.app')

@section('title', 'Remote Session Details')

@section('content')
<div class="flex flex-col gap-4">
    <x-page-header title="Remote Session Details" subtitle="Session {{ $session->id }}">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" @click="$dispatch('close-modal')">
                <x-icon name="x" class="h-4 w-4" /> Close
            </x-button>
        </x-slot:actions>
    </x-page-header>

    @if(!$session)
        <div class="p-6 text-center text-gray-600 dark:text-gray-300">
            <span class="text-6xl mb-3">🖥️</span>
            <p>Session not found</p>
        </div>
    @else
        <div class="grid grid-cols-1 lg:grid-cols-2 gap-6">
            <div>
                <h3 class="text-theme-sm font-semibold text-gray-900 dark:text-white">Session Information</h3>
                <p><strong>SID:</strong> <span class="font-mono text-theme-xs">{{ $session->uuid }}</span></p>
                <p><strong>Role:</strong> <span class="px-2 py-0.5 rounded text-sm font-medium 
                    {{ $session->role === 'controller' ? 'text-brand-600' : 'text-gray-600' }}">
                    {{ ucfirst($session->role) }}</span></p>
                <p><strong>View Only:</strong> {{ $session->view_only ? 'Yes' : 'No' }}</p>
                <p><strong>Active:</strong> {{ $session->isActive() ? '<span class="px-2 py-0.5 rounded text-sm text-green-600">Yes</span>' : '<span class="px-2 py-0.5 rounded text-sm text-red-500">No</span>' }}</p>
                @if($session->expires_at)
                    <p><strong>Expires At:</strong> {{ $session->expires_at->format('Y-m-d H:i:s') }}</p>
                @endif
                <p><strong>IP Address:</strong> {{ $session->ip_address ?? '—' }}</p>
                <p><strong>User Agent:</strong> {{ $session->user_agent ?? '—' }}</p>
                <p><strong>Created At:</strong> {{ $session->created_at->format('Y-m-d H:i:s') }}</p>
            </div>

            <div>
                <h3 class="text-theme-sm font-semibold text-gray-900 dark:text-white">Asset</h3>
                @if($session->asset)
                    <p><strong>Asset ID:</strong> {{ $session->asset->asset_id }}</p>
                    <p><strong>Hostname:</strong> {{ $session->asset->hostname }}</p>
                    <p><strong>Company:</strong> {{ $session->asset->company?->name ?? '—' }}</p>
                @else
                    <p><strong>Asset:</strong> —</p>
                @endif

                <h3 class="text-theme-sm font-semibold text-gray-900 dark:text-white mt-4">Agent API Token</h3>
                @if($session->agentApiToken)
                    <p><strong>Token Name:</strong> {{ $session->agentApiToken->name }}</p>
                    <p><strong>Is Active:</strong> {{ $session->agentApiToken->isUsable() ? 'Yes' : 'No' }}</p>
                @else
                    <p><strong>Agent Token:</strong> —</p>
                @endif
            </div>
        </div>

        <div class="mt-6">
            <h3 class="text-theme-sm font-semibold text-gray-900 dark:text-white">Session Events</h3>

            @if($session->events->isEmpty())
                <p class="text-theme-sm text-gray-500 dark:text-gray-400">No events recorded.</p>
            @else
                <div class="overflow-x-auto">
                    <table class="table-enterprise w-full">
                        <thead>
                            <tr>
                                <th>Type</th>
                                <th>Detail</th>
                                <th>Created At</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach($session->events as $event)
                                <tr class="align-top border-b py-2 dark:border-gray-700">
                                    <td class="text-theme-sm font-medium text-gray-600 dark:text-gray-300">
                                        {{ ucfirst($event->event_type) }}
                                    </td>
                                    <td class="text-theme-xs text-gray-500 dark:text-gray-400 whitespace-nowrap">
                                        @if($event->detail)
                                            {{ Str::limit($event->detail, 100) }}
                                        @else
                                            —
                                        @endif
                                    </td>
                                    <td class="text-theme-xs text-gray-500 dark:text-gray-400">
                                        {{ $event->created_at->diffForHumans(['locale' => 'en']) }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

        <div class="mt-6">
            <h3 class="text-theme-sm font-semibold text-gray-900 dark:text-white">Actions</h3>

            <div class="space-y-3">
                @if($session->isActive())
                    <div>
                        <x-button variant="primary" size="sm" :href="route('remote-sessions.viewer', $session)">
                            <x-icon name="remote" class="h-4 w-4" /> Open Viewer
                        </x-button>
                    </div>
                @endif

                {{-- Both actions answer with a redirect for these plain forms;
                     the policy decides who sees them, exactly as the controller
                     enforces it on the POST. --}}
                @if(auth()->user()?->can('rotate', $session))
                    <form method="POST" action="{{ route('remote-sessions.rotate', $session) }}">
                        @csrf
                        <button type="submit" class="flex items-center gap-2 px-4 py-2 rounded border border-brand-500 bg-brand-100 text-brand-600 hover:bg-brand-50 dark:border-brand-400 dark:hover:bg-brand-200 dark:text-brand-400 dark:hover:text-brand-500">
                            <x-icon name="rotate-cw" class="h-4 w-4" /> Rotate Token
                        </button>
                    </form>
                @endif

                @if(auth()->user()?->can('revoke', $session) && $session->isActive())
                    <form method="POST" action="{{ route('remote-sessions.revoke', $session) }}">
                        @csrf
                        <button type="submit" onclick="return confirm('Cabut sesi ini? Penonton yang sedang terhubung akan terputus.')" class="flex items-center gap-2 px-4 py-2 rounded border border-red-500 bg-red-100 text-red-600 hover:bg-red-50 dark:border-red-400 dark:hover:bg-red-200 dark:text-red-400 dark:hover:text-red-500">
                            <x-icon name="trash" class="h-4 w-4" /> Revoke Session
                        </button>
                    </form>
                @endif

                @if(!auth()->user()?->can('rotate', $session))
                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">Only admins and support can manage this session.</p>
                @endif
            </div>
        </div>
    @endif
</div>
@endsection