@extends('layouts.app')

@section('title', 'Audit Agents')

@section('content')
<x-page-header title="Audit Agents" subtitle="Download and deploy the audit agent to devices. The agent runs silently in the background and sends hardware scans automatically.">
    <x-slot:actions>
        <x-button variant="primary" size="sm" :href="route('agent.download.latest')"><x-icon name="download" class="h-4 w-4" /> Download Agent</x-button>
    </x-slot:actions>
</x-page-header>

{{-- ME-style page-level tab strip --}}
<div class="mb-6 border-b border-[#E3E4E9] dark:border-[#344054] overflow-x-auto">
    <nav class="flex">
        <a href="{{ route('agent.index') }}" class="ec-page-tab is-active" aria-current="page">Tokens</a>
        <a href="{{ route('agent.releases') }}" class="ec-page-tab">Releases</a>
        <a href="{{ route('agent.commands') }}" class="ec-page-tab">Commands</a>
        <a href="{{ route('agent.fleet') }}" class="ec-page-tab">Live Fleet</a>
    </nav>
</div>

{{-- Which build the download button is serving, and what it replaced.
     Without this the page says "latest" and means nothing verifiable: two
     different files carry that label, and nothing on screen distinguishes a
     fleet that took the update from one that never will. --}}
<div class="stagger grid grid-cols-1 md:grid-cols-3 gap-4 mb-6">
    <x-card title="Release Version" class="border-l-4 border-l-brand-500">
        <p class="text-[24px] font-bold text-[#17181C] dark:text-white">
            {{ $currentRelease?->version ?? 'not recorded' }}
        </p>
        <p class="mt-1 text-[12px] text-[#5A5F6B] dark:text-gray-400">
            {{ $currentRelease?->released_at?->diffForHumans() ?? 'Register one with: php artisan agent:release <version>' }}
        </p>
    </x-card>

    <x-card title="Previous Version">
        <p class="text-[24px] font-bold text-[#5A5F6B] dark:text-gray-400">
            {{ $previousRelease?->version ?? '—' }}
        </p>
        <p class="mt-1 text-[12px] text-[#5A5F6B] dark:text-gray-400">
            {{ $previousRelease?->released_at?->diffForHumans() ?? 'No earlier release on record' }}
        </p>
    </x-card>

    <x-card title="Fleet Status">
        @php
            $outdated = $tokens->filter(fn ($t) => $t->isOutdated() === true)->count();
            $unknown = $tokens->filter(fn ($t) => blank($t->agent_version))->count();
        @endphp
        <p class="text-[24px] font-bold {{ $outdated > 0 ? 'text-warning-600 dark:text-warning-400' : 'text-success-600 dark:text-success-400' }}">
            {{ $outdated }}<span class="text-[14px] font-normal text-[#5A5F6B]"> outdated</span>
        </p>
        <p class="mt-1 text-[12px] text-[#5A5F6B] dark:text-gray-400">{{ $unknown }} reporting no version</p>
    </x-card>
</div>

<div class="stagger grid grid-cols-1 gap-6">
    <x-card title="How to Deploy">
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
            @foreach([
                ['num' => 1, 'title' => 'Download Agent', 'body' => 'Click the button above to download the latest audit agent. A unique token is generated automatically.'],
                ['num' => 2, 'title' => 'Install on Device', 'body' => 'Run <code class="rounded-[3px] bg-[#F1F2F4] px-1.5 py-0.5 text-[12px] font-mono dark:bg-gray-800">TrackerAgent.exe</code> on the device. Zero config: the download already carries this server\'s address.'],
                ['num' => 3, 'title' => 'Agent Runs in Background', 'body' => 'After installation, the agent runs silently and reports telemetry. It is detected by serial number automatically.'],
            ] as $step)
            <div class="flex gap-3">
                <div class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[#4276E0] text-[12px] font-bold text-white">{{ $step['num'] }}</div>
                <div>
                    <p class="text-[13px] font-bold text-[#17181C] dark:text-white mb-1">{{ $step['title'] }}</p>
                    <p class="text-[13px] text-[#5A5F6B] dark:text-gray-400">{!! $step['body'] !!}</p>
                </div>
            </div>
            @endforeach
        </div>
    </x-card>

    <x-card title="Deployed Devices">
        <div class="overflow-x-auto">
            <x-table :headers="['Device', 'Agent Version', 'Status', 'Last Seen', 'Expires', 'Actions']">
                @forelse($tokens as $token)
                    <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-white/5 transition-colors">
                        <td class="py-3 px-4">
                            <div class="flex items-center gap-2.5">
                                <span class="flex h-7 w-7 items-center justify-center rounded-[3px] bg-[#EEF4FD] text-[#4276E0] dark:bg-brand-500/15 dark:text-brand-300">
                                    <x-icon name="laptop" class="h-4 w-4" />
                                </span>
                                <div>
                                    <p class="text-[13px] font-semibold text-[#17181C] dark:text-white">{{ $token->name }}</p>
                                    @if($token->device_id)
                                        <p class="text-[11px] font-mono text-[#98A2B3]">{{ $token->device_id }}</p>
                                    @endif
                                </div>
                            </div>
                        </td>
                        <td class="py-3 px-4">
                            @php $outdated = $token->isOutdated(); @endphp
                            <x-badge :variant="$outdated === true ? 'warning' : ($outdated === false ? 'success' : 'gray')">
                                {{ $token->versionLabel() }}
                                @if($outdated === true) · outdated @endif
                            </x-badge>
                        </td>
                        <td class="py-3 px-4">
                            @if($token->isUsable())
                                <x-badge variant="success" dot>Active</x-badge>
                            @else
                                <x-badge variant="error" dot>Revoked</x-badge>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-[13px] text-[#5A5F6B] dark:text-gray-400">
                            {{ $token->last_used_at?->diffForHumans() ?? 'Never' }}
                        </td>
                        <td class="py-3 px-4 text-[13px] text-[#5A5F6B] dark:text-gray-400">
                            {{ $token->expires_at?->format('Y-m-d') ?? 'Never' }}
                        </td>
                        <td class="py-3 px-4 text-right">
                            @if($token->isUsable())
                                <x-button variant="secondary" size="sm" :href="route('agent.download', $token)">
                                    <x-icon name="download" class="h-3.5 w-3.5" /> Download
                                </x-button>
                            @else
                                <span class="text-[12px] text-[#98A2B3]">Inactive</span>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="py-10 px-4 text-center text-[13px] text-[#5A5F6B] dark:text-gray-400">
                            No devices yet. Click <strong>Download Agent</strong> above to get started.
                        </td>
                    </tr>
                @endforelse
            </x-table>
        </div>
    </x-card>
</div>
@endsection