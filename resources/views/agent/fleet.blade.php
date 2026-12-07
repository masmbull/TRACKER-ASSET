@extends('layouts.app')

@section('title', 'Live Fleet')

@section('content')
<x-page-header title="Live Fleet" subtitle="Latest telemetry of every deployed device — battery wear, C: disk space, RAM, Wi-Fi and the logged-in Windows user.">
    <x-slot:actions>
        <div class="flex flex-wrap items-center gap-2">
            <form method="POST" action="{{ route('agent.scanAll') }}" data-modal-action>
                @csrf
                <x-button type="submit" variant="secondary" size="sm">
                    <x-fa-icon name="rotate" class="shrink-0" /> Scan All Devices
                </x-button>
            </form>
            <x-button type="button" variant="primary" size="sm" @click="$dispatch('open-modal', 'confirm-update-all-agents')">
                <x-fa-icon name="arrow-up" class="shrink-0" /> Update All Agents
            </x-button>
            {{-- One-time setup on the operator's own PC: lets the browser open
                 UltraViewer straight from the Remote result dialog. --}}
            <a href="{{ route('agent.remote.protocol') }}" download
               title="Install the tracker-remote protocol once on this PC so Remote opens UltraViewer automatically"
               class="inline-flex items-center gap-1.5 rounded-xl border border-gray-200 bg-white px-3 py-2 text-theme-xs font-medium text-gray-700 shadow-sm hover:bg-gray-50 hover:shadow-md transition-all duration-200 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300 dark:hover:bg-gray-800 group">
                <x-fa-icon name="computer" class="shrink-0 group-hover:rotate-12 transition-transform duration-200" /> <span class="group-hover:underline">Remote setup</span>
            </a>
        </div>
    </x-slot:actions>
</x-page-header>

<x-card class="mb-6">
    <div class="flex flex-wrap gap-2 text-theme-sm">
        <a href="{{ route('agent.index') }}" class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">Tokens</a>
        <a href="{{ route('agent.commands') }}" class="rounded-lg bg-gray-100 px-3 py-1.5 font-medium text-gray-700 hover:bg-gray-200 dark:bg-gray-800 dark:text-gray-300 dark:hover:bg-gray-700">Commands</a>
        <a href="{{ route('agent.fleet') }}" class="rounded-lg bg-brand-600 px-3 py-1.5 font-medium text-white">Live Fleet</a>
    </div>

    @if(session('success'))
        <div class="mt-4 rounded-xl border border-success-200 bg-success-50 px-4 py-3 text-theme-sm text-success-700 dark:border-success-500/20 dark:bg-success-500/10 dark:text-success-300">
            {{ session('success') }}
        </div>
    @endif
</x-card>

{{-- One summary line instead of five KPI cards. Each card held a big number
     and a sentence explaining it, which is a lot of ink for facts that are
     only glanceable; the numbers an operator acts on are still here, just
     without the card scaffolding. --}}
<div class="mb-4 flex flex-col items-start gap-2 text-theme-sm text-gray-600 sm:flex-row sm:flex-wrap sm:items-center sm:gap-x-4 sm:gap-y-2 dark:text-gray-300">
    <div class="flex items-center gap-2 font-semibold text-gray-800 dark:text-white">
        <span data-fleet-online>{{ $stats['online'] }}</span>/{{ $stats['devices'] }} online
        <span class="inline-block w-1.5 h-1.5 rounded-full {{ $stats['online'] > 0 ? 'bg-success-500 animate-pulse' : 'bg-gray-400' }}" aria-hidden="true"></span>
    </div>

    @if($stats['battery_alerts'] > 0)
        <x-badge variant="warning" class="animate-pulse">
            <x-fa-icon name="battery-low" class="shrink-0" />
            {{ $stats['battery_alerts'] }} battery
        </x-badge>
    @endif
    @if($stats['disk_alerts'] > 0)
        <x-badge variant="error">
            <x-fa-icon name="hard-drive" class="shrink-0" />
            {{ $stats['disk_alerts'] }} low disk
        </x-badge>
    @endif
    @if($stats['critical_alerts'] > 0)
        <x-badge variant="error" class="animate-pulse">
            <x-fa-icon name="circle-exclamation" class="shrink-0" />
            {{ $stats['critical_alerts'] }} critical
        </x-badge>
    @elseif($stats['security_alerts'] > 0)
        <x-badge variant="warning">
            <x-fa-icon name="triangle-exclamation" class="shrink-0" />
            {{ $stats['security_alerts'] }} findings
        </x-badge>
    @endif
    @if($stats['unregistered'] > 0)
        {{-- The one number that is work waiting on a person rather than on a
             machine. Placed here rather than in a KPI card because it is the
             only line on this page that implies an action. --}}
        <a href="{{ route('agent.fleet', ['unregistered' => 1]) }}"
           class="inline-flex items-center gap-1.5 rounded-xl border border-warning-200 bg-warning-50 px-3 py-2 text-theme-sm font-medium text-warning-700 shadow-sm hover:bg-warning-100 hover:shadow-md transition-all duration-200 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-600 dark:hover:bg-warning-500/5 group">
            <x-fa-icon name="user-plus" class="shrink-0 group-hover:rotate-12 transition-transform duration-200" />
            <span>{{ $stats['unregistered'] }} not on the register</span>
        </a>
    @endif
    @if($stats['pending_commands'] > 0)
        <x-badge variant="brand" class="animate-pulse">
            <x-fa-icon name="clipboard-list" class="shrink-0" />
            {{ $stats['pending_commands'] }} queued
        </x-badge>
    @endif
    @if($stats['battery_alerts'] === 0 && $stats['disk_alerts'] === 0 && $stats['security_alerts'] === 0)
            <x-badge variant="success">
                <x-fa-icon name="circle-check" class="shrink-0" />
                all clear
            </x-badge>
    @endif
</div>
<x-card title="Active Devices" subtitle="Click any device to see everything it reports. Updates live — no need to refresh." data-fleet-refresh-url="{{ route('agent.fleet.refresh') }}">
    @if($activeDevices->isEmpty())
        <p class="py-8 text-center text-theme-sm text-gray-400">
            No active devices. Open <a href="{{ route('agent.index') }}" class="font-medium text-brand-500 hover:text-brand-600">Tokens</a> and download the agent to enrol a laptop.
        </p>
    @else

    {{-- Cards sit side by side instead of one full-width stack: a single
         column made every card as wide as the page and pushed the second
         device below the fold. Two columns from md, three from 2xl keeps
         each card scannable while the register grows without growing the
         scroll. Matches the revoked-devices grid below. --}}
    <section class="grid grid-cols-1 gap-3 md:grid-cols-2 2xl:grid-cols-3" aria-label="Active devices">
                @foreach($paginatedDevices as $device)
                    @php
                        $telemetry = $device->telemetry;
                        $fp = $device->fingerprint;
                        $audit = $telemetry?->asset_id ? ($latestAudits[$device->id] ?? null) : null;
                        $state = $deviceStates[$device->id]
                            ?? ['status' => 'revoked', 'reason' => null, 'agent_mode' => 'unknown'];
                        $status = $state['status'];
                        $deviceFindings = $findingsByToken[$device->id] ?? [];
                        $deviceOperation = $activeOperations->get($device->id);
                        $settledCommand = $lastSettled->get($device->id);
                        $settledMessage = is_array($settledCommand?->result)
                            ? ($settledCommand->result['message'] ?? null)
                            : null;
                        $isSettingUp = $deviceOperation !== null
                            && in_array($deviceOperation->command, ['install', 'update'], true);
                    @endphp
                    <article class="group relative grid min-w-0 grid-cols-2 gap-x-3 gap-y-2 rounded-2xl border border-gray-100 bg-white p-3 shadow-sm transition-all duration-300 hover:-translate-y-1 hover:border-brand-300/50 hover:shadow-md dark:border-gray-800/50 dark:bg-gray-900/50 dark:hover:border-brand-500/30 dark:hover:shadow-lg" x-data="{ actionsOpen: false, actionsUp: false }" :class="{ 'ring-1 ring-brand-500/30': actionsOpen }" data-fleet-device="{{ $device->id }}" data-device-usable="{{ $device->isUsable() ? 'true' : 'false' }}">
                        <div class="col-span-2 min-w-0 border-b border-gray-50 pb-2 mb-1 dark:border-gray-800">
                            <button type="button"
                                    class="text-left w-full group/card"
                                    @click="$dispatch('open-modal', 'device-{{ $device->id }}')">
                                <div class="flex min-w-0 items-center gap-2">
                                    <span class="block break-words text-theme-sm font-medium text-gray-800 group-hover/card:text-brand-600 dark:text-white dark:group-hover/card:text-brand-400 transition-colors duration-200">
                                        {{ $device->name }}
                                    </span>
                                    <span class="ml-auto inline-flex min-w-0 max-w-[55%] shrink truncate items-center gap-1 px-2 py-0.5 rounded-full bg-gray-100 text-theme-xs text-gray-500 dark:bg-gray-800 dark:text-gray-400">
                                        {{ $device->device_id }}
                                    </span>
                                </div>
                                <span class="mt-0.5 block break-all text-theme-xs text-gray-500 dark:text-gray-400">
                                    {{ $telemetry?->hostname ?? $device->device_id ?? '—' }}
                                    @if($telemetry?->logged_in_user)
                                        <span class="ml-1">·</span> {{ $telemetry->logged_in_user }}
                                    @endif
                                </span>
                                {{-- Admin capability --}}
                                <div class="mt-1 flex flex-wrap gap-1.5">
                                    @if($telemetry?->is_elevated === true)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-success-50 px-2 py-0.5 text-theme-xs font-medium text-success-700 dark:bg-success-500/10 dark:text-success-300" title="Agent runs with administrator rights — can run system-level scripts">
                                            <x-fa-icon name="user-shield" class="shrink-0" />
                                            admin
                                        </span>
                                    @elseif($telemetry?->is_elevated === false)
                                        <span class="inline-flex items-center gap-1.5 rounded-full bg-warning-50 px-2 py-0.5 text-theme-xs font-medium text-warning-700 dark:bg-warning-500/10 dark:text-warning-300" title="Agent runs as a standard user — system-level scripts will fail until it is elevated">
                                            <x-fa-icon name="user" class="shrink-0" />
                                            standard user
                                        </span>
                                    @endif
                                </div>
                            </button>
                        </div>
                        <div class="min-w-0">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"><x-fa-icon name="circle-dot" class="mr-1 text-[10px]" />Status</span>
                            {{-- Keep this branch flat so the Blade component compiles cleanly. --}}

                            {{-- The badge's text is owned by resources/js/app.js on
                                 every 15-second refresh (it replaces textContent), so
                                 these branches render plain text only — an icon inside
                                 would silently vanish on the next poll. --}}
                            @if($status === 'revoked')
                                {{-- max-w-full keeps the long "service active ·"
                                     label inside a narrow grid column instead of
                                     spilling over the neighbour cell; the text
                                     wraps and the pill grows vertically. --}}
                                <x-badge variant="error" :dot="true" class="max-w-full" data-fleet-status-badge>revoked</x-badge>
                            @elseif($status === 'online')
                                <x-badge variant="success" :dot="true" class="max-w-full" data-fleet-status-badge>online</x-badge>
                            @elseif($status === 'service')
                                {{-- A SYSTEM daemon answered, so the box is up but no
                                     per-user tray is running on it. Said plainly rather
                                     than as "online": the operator's next question is
                                     "is anybody signed in to that laptop?", and a green
                                     dot hides it. --}}
                                <x-badge variant="brand" :dot="true" class="max-w-full" data-fleet-status-badge>service active · tray not detected</x-badge>
                            @elseif(in_array($status, ['installing', 'updating'], true))
                                {{-- A machine mid-install has no telemetry yet, and
                                     "never scanned" reads as a fault with the machine
                                     rather than an install still running on it. --}}
                                <x-badge variant="gray" :dot="true" class="max-w-full" data-fleet-status-badge>{{ $status }}</x-badge>
                            @elseif($status === 'never scanned')
                                <x-badge variant="gray" :dot="true" class="max-w-full" data-fleet-status-badge>never scanned</x-badge>
                            @else
                                <x-badge variant="warning" :dot="true" class="max-w-full" data-fleet-status-badge>stale</x-badge>
                            @endif
                            <span class="mt-1 block text-theme-xs text-gray-500 dark:text-gray-400" data-fleet-reported-at>
                                {{ $telemetry?->reported_at ? $telemetry->reported_at->diffForHumans(['locale' => 'en']) : 'no report yet' }}
                            </span>

                            {{-- Why an offline device is offline, when the server can
                                 say. The controller only produces a reason for a
                                 device nobody has heard from, so a healthy machine -
                                 and a SYSTEM daemon that is reporting fine - gains no
                                 extra line. --}}
                            <span @class([
                                'mt-0.5 block max-w-[16rem] line-clamp-2 break-words text-theme-xs text-warning-600 dark:text-warning-300',
                                'hidden' => ($state['reason'] ?? null) === null,
                            ]) data-fleet-reason title="{{ $state['reason'] ?? '' }}">{{ $state['reason'] ?? '' }}</span>

                            {{-- The agent's own explanation of its last command.
                                 Previously this only survived as raw JSON on the
                                 Commands page; the device row said only "stale". --}}
                            <span @class([
                                'mt-0.5 block max-w-[16rem] line-clamp-2 break-words text-theme-xs text-gray-500 dark:text-gray-400',
                                'hidden' => blank($settledMessage) || $settledMessage === ($state['reason'] ?? null),
                            ]) data-fleet-result-message title="{{ $settledMessage ?? '' }}">{{ $settledMessage ?? '' }}</span>

                            {{-- Install and update progress. Without this a rollout is
                                 a blank wait: there is no way to tell a machine working
                                 through its first inventory from one that hung
                                 halfway, and the first inventory is the slow step.

                                 The wrapper is always rendered so the 15-second refresh
                                 can reveal and update a bar that started *after* the
                                 page was opened; only its visibility depends on the
                                 first paint. --}}
                            <div class="mt-1.5 w-full max-w-[16rem] {{ $isSettingUp ? '' : 'hidden' }}" data-fleet-operation>
                                {{-- The gear sits outside [data-fleet-operation-label]:
                                     the 15-second refresh assigns label.textContent,
                                     which would destroy any child node (the icon) it
                                     found inside. --}}
                                <div class="mb-1 flex items-center gap-1.5">
                                    <x-fa-icon name="gear" class="shrink-0 animate-spin text-gray-400 dark:text-gray-500" />
                                    <div @class([
                                        'min-w-0 break-words text-theme-xs',
                                        'text-gray-500 dark:text-gray-400' => ! $isSettingUp || ! $deviceOperation->isStalled(),
                                        'font-medium text-error-500' => $isSettingUp && $deviceOperation->isStalled(),
                                    ]) data-fleet-operation-label>{{ $isSettingUp ? $deviceOperation->progressLabel() : '' }}</div>
                                </div>
                                <div class="h-2 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                    <div @class([
                                        'h-full rounded-full transition-all duration-700 ease-out',
                                        'bg-brand-500' => ! $isSettingUp || ! $deviceOperation->isStalled(),
                                        'bg-error-500' => $isSettingUp && $deviceOperation->isStalled(),
                                    ]) data-fleet-operation-bar style="width: {{ $isSettingUp ? max($deviceOperation->progress ?? 2, 2) : 2 }}%"></div>
                                </div>
                            </div>
                        </div>
                        <div class="min-w-0">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"><x-fa-icon name="cube" class="mr-1 text-[10px]" />Agent version</span>
                            <div data-fleet-agent-version>
                            @php
                                $agentVersion = $device->agent_version;
                                $isOutdated = $device->isOutdated();
                                $versionLabel = $device->versionLabel();
                            @endphp
                            <div class="flex min-w-0 items-center gap-2">
                                <span class="inline-flex min-w-0 max-w-full items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-medium transition-all duration-300 hover:scale-[1.02]
                                    @if($isOutdated === true)
                                        bg-warning-50 text-warning-700 dark:bg-warning-500/10 dark:text-warning-400 border border-warning-200 dark:border-warning-500/20
                                    @elseif($isOutdated === false)
                                        bg-success-50 text-success-700 dark:bg-success-500/10 dark:text-success-400 border border-success-200 dark:border-success-500/20
                                    @else
                                        bg-gray-100 text-gray-500 dark:bg-gray-800 dark:text-gray-400 border border-gray-200 dark:border-gray-700
                                    @endif"
                                    title="{{ $isOutdated === true ? 'Outdated - Update available' : ($isOutdated === false ? 'Up to date' : 'Version unknown') }}">
                                    <x-fa-icon name="cube" class="shrink-0" />
                                    <span class="min-w-0 truncate font-mono" title="{{ $versionLabel }}">{{ $versionLabel }}</span>
                                    @if($isOutdated === true)
                                        <span class="animate-pulse flex h-1.5 w-1.5 shrink-0 rounded-full bg-warning-500" aria-hidden="true"></span>
                                    @elseif($isOutdated === false)
                                        <span class="flex h-1.5 w-1.5 shrink-0 rounded-full bg-success-500" aria-hidden="true"></span>
                                    @else
                                        <span class="flex h-1.5 w-1.5 shrink-0 rounded-full bg-gray-400" aria-hidden="true"></span>
                                    @endif
                                </span>
                                @if($device->isUsable() && $isOutdated === true)
                                    <x-row-action variant="warning" icon="refresh"
                                        @click="$dispatch('open-modal', 'confirm-update-agent-{{ $device->id }}')"
                                        title="Update to latest version"
                                        class="ml-1" />
                                @endif
                            </div>
                            </div>
                        </div>
                        <div class="min-w-0 text-theme-sm text-gray-700 dark:text-gray-300">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"><x-fa-icon name="battery-half" class="mr-1 text-[10px]" />Battery</span>
                            <div data-fleet-battery>
                            @if($telemetry?->battery_percent !== null)
                                <span @class([
                                    'font-medium',
                                    'text-error-500' => $telemetry->hasLowBattery() || $telemetry->hasWeakBattery(),
                                    'text-gray-700 dark:text-gray-300' => ! $telemetry->hasLowBattery() && ! $telemetry->hasWeakBattery(),
                                ])>{{ $telemetry->battery_percent }}%</span>
                                <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                    <div @class([
                                        'h-full rounded-full transition-all duration-700',
                                        'bg-success-500' => $telemetry->battery_percent > 50,
                                        'bg-warning-500' => $telemetry->battery_percent > 20 && $telemetry->battery_percent <= 50,
                                        'bg-error-500' => $telemetry->battery_percent <= 20,
                                    ]) style="width: {{ $telemetry->battery_percent }}%"></div>
                                </div>
                                <span class="block text-theme-xs text-gray-500 dark:text-gray-400">health {{ $telemetry->battery_health ?? '—' }}%</span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                            </div>
                        </div>
                        <div class="min-w-0 text-theme-sm text-gray-700 dark:text-gray-300">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400"><x-fa-icon name="hard-drive" class="mr-1 text-[10px]" />Disk</span>
                            <div data-fleet-disk>
                            @if($telemetry?->disk_free_percent !== null)
                                <span @class([
                                    'font-medium',
                                    'text-error-500' => $telemetry->hasLowDisk(),
                                    'text-gray-700 dark:text-gray-300' => ! $telemetry->hasLowDisk(),
                                ])>{{ round((float) $telemetry->disk_free_percent) }}%</span>
                                <div class="mt-1 h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                    <div @class([
                                        'h-full rounded-full transition-all duration-700',
                                        'bg-success-500' => $telemetry->disk_free_percent > 50,
                                        'bg-warning-500' => $telemetry->disk_free_percent > 20 && $telemetry->disk_free_percent <= 50,
                                        'bg-error-500' => $telemetry->disk_free_percent <= 20,
                                    ]) style="width: {{ round((float) $telemetry->disk_free_percent) }}%"></div>
                                </div>
                                <span class="block text-theme-xs text-gray-500 dark:text-gray-400">
                                    {{ number_format((float) $telemetry->disk_free_gb, 0) }} GB free
                                </span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                            </div>
                        </div>
                        <div class="min-w-0 text-theme-sm text-gray-700 dark:text-gray-300">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Remote</span>
                            @if($device->isUsable())
                                <form method="POST" action="{{ route('agent.remote', $device) }}" data-modal-action class="inline-flex items-center gap-1.5">
                                    @csrf
                                    <x-row-action type="submit" variant="info" icon="remote" title="Read UltraViewer ID/password and open remote session" class="p-1.5" />
                                </form>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </div>
                        <div class="min-w-0 text-theme-sm text-gray-700 dark:text-gray-300">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Privileges</span>
                            <div data-fleet-admin-elevated class="flex items-center gap-1.5">
                            @php
                                $elevated = $telemetry?->is_elevated ?? $fp?->is_elevated;
                            @endphp
                            {{-- Elevation is reported on every heartbeat, so telemetry
                                 is the live answer; the fingerprint has no such field. --}}
                            @if($elevated === true)
                                <span class="inline-flex items-center gap-1.5 font-medium text-success-600 dark:text-success-400">
                                    <x-fa-icon name="user-shield" class="shrink-0" />
                                    Admin Elevated
                                </span>
                            @elseif($elevated === false)
                                <span class="inline-flex items-center gap-1.5 font-medium text-gray-500 dark:text-gray-400">
                                    <x-fa-icon name="user" class="shrink-0" />
                                    Standard User
                                </span>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                            </div>
                        </div>
                        <div class="min-w-0">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Security</span>
                            @if($deviceFindings)
                                <x-badge :variant="collect($deviceFindings)->contains('severity', 'danger') ? 'error' : 'warning'" class="animate-pulse">
                                    <x-fa-icon name="triangle-exclamation" class="shrink-0" />
                                    {{ count($deviceFindings) }}
                                </x-badge>
                            @elseif($fp)
                                <x-badge variant="success">
                                    <x-fa-icon name="shield-halved" class="shrink-0" />
                                    secure
                                </x-badge>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </div>
                        <div class="min-w-0">
                            <span class="mb-0.5 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Register</span>
                            @if($telemetry?->asset_id !== null)
                                <a href="{{ route('assets.show', $telemetry->asset) }}"
                                   class="inline-flex items-center gap-1.5 text-theme-sm font-medium text-brand-500 hover:text-brand-600 whitespace-nowrap group">
                                    <x-fa-icon name="tag" class="shrink-0 group-hover:rotate-12 transition-transform duration-200" />
                                    {{ $telemetry->asset->asset_id }}
                                </a>
                            @elseif($device->isUsable())
                                <a href="{{ route('agent.promote', $device) }}"
                                   class="inline-flex items-center gap-1.5 text-theme-sm font-medium text-warning-600 hover:text-warning-700 whitespace-nowrap group">
                                    <x-fa-icon name="plus" class="shrink-0 group-hover:rotate-12 transition-transform duration-200" />
                                    Add to register
                                </a>
                                @if(($unmatchedScans[$device->id] ?? 0) > 0)
                                    <span class="ml-1 text-theme-xs text-gray-500 dark:text-gray-400">
                                        ({{ $unmatchedScans[$device->id] }} scan{{ ($unmatchedScans[$device->id] ?? 0) === 1 ? '' : 's' }} waiting)
                                    </span>
                                @endif
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </div>
                        <div class="col-span-2 flex min-w-0 items-center justify-between border-t border-gray-50 pt-2 dark:border-gray-800">
                            <span class="text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Actions</span>
                            <div class="flex items-center justify-end gap-1">
                                {{-- Primary action: Detail (always visible) --}}
                                <x-row-action variant="brand" icon="eye" @click="$dispatch('open-modal', 'device-{{ $device->id }}')" title="View details" class="p-1.5" />

                                @if($device->isUsable())
                                    {{-- Secondary actions in a dropdown --}}
                                    <div class="relative" @click.outside="actionsOpen = false">
                                        <button type="button"
                                                @click="
                                                    if (!actionsOpen) {
                                                        // Open upward when the card sits near the bottom of the
                                                        // viewport, so the last items are not pushed off-screen.
                                                        const room = window.innerHeight - $el.getBoundingClientRect().bottom;
                                                        actionsUp = room < 280;
                                                    }
                                                    actionsOpen = !actionsOpen;
                                                "
                                                class="inline-flex items-center justify-center rounded-lg p-1.5 text-gray-500 hover:text-brand-600 hover:bg-brand-50 dark:text-gray-400 dark:hover:bg-gray-800 transition-all duration-200"
                                                :class="{ 'rotate-90 bg-brand-50 text-brand-600 dark:bg-gray-800': actionsOpen }"
                                                aria-label="More actions"
                                                :aria-expanded="actionsOpen.toString()">
                                            <x-fa-icon name="ellipsis-vertical" class="h-4 w-4 transition-transform duration-300" />
                                        </button>

                                        <div x-show="actionsOpen"
                                             x-transition:enter="transition ease-out duration-200"
                                             x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                                             x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                                             x-transition:leave="transition ease-in duration-150"
                                             x-transition:leave-start="opacity-100 scale-100"
                                             x-transition:leave-end="opacity-0 scale-95"
                                             class="absolute left-1/2 -translate-x-1/2 max-w-full min-w-[14rem] max-h-[70vh] overflow-y-auto rounded-xl border border-gray-100 bg-white shadow-xl shadow-gray-200/50 ring-1 ring-black/5 dark:border-gray-700 dark:bg-gray-800 dark:shadow-gray-900/50 dark:ring-white/10 z-50 py-1.5"
                                             :style="actionsUp ? 'bottom: 100%; margin-bottom: 6px;' : 'top: 100%; margin-top: 6px;'"
                                             style="display: none;">
                                            <div class="px-3 py-1.5 text-theme-xs font-medium text-gray-500 dark:text-gray-400 uppercase tracking-wider">
                                                Actions
                                            </div>
                                            <hr class="my-1 border-gray-100 dark:border-gray-700" />

                                            @if($device->canBeWoken())
                                                <form method="POST" action="{{ route('agent.wake', $device) }}" data-modal-action class="block">
                                                    @csrf
                                                    <button type="submit"
                                                            class="w-full flex items-center gap-2.5 px-3 py-2 text-theme-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700 dark:text-gray-200 dark:hover:bg-gray-700/50 rounded-lg mx-0 transition-all duration-150 group">
                                                        <span class="inline-flex w-5 justify-center"><x-fa-icon name="sun" class="h-4 w-4 text-warning-500 group-hover:animate-pulse" /></span> Wake
                                                    </button>
                                                </form>
                                            @endif

                                            <button type="button"
                                                    @click="$dispatch('open-modal', 'power-agent-{{ $device->id }}'); actionsOpen = false"
                                                    class="w-full flex items-center gap-2.5 px-3 py-2 text-theme-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700 dark:text-gray-200 dark:hover:bg-gray-700/50 rounded-lg transition-all duration-150 group">
                                                <span class="inline-flex w-5 justify-center"><x-fa-icon name="power-off" class="h-4 w-4 text-error-500 group-hover:animate-pulse" /></span> Power
                                            </button>

                                            <form method="POST" action="{{ route('agent.scan', $device) }}" data-modal-action class="block">
                                                @csrf
                                                <button type="submit"
                                                        class="w-full flex items-center gap-2.5 px-3 py-2 text-theme-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700 dark:text-gray-200 dark:hover:bg-gray-700/50 rounded-lg transition-all duration-150 group">
                                                    <span class="inline-flex w-5 justify-center"><x-fa-icon name="magnifying-glass" class="h-4 w-4 text-brand-500 group-hover:animate-spin" /></span> Scan
                                                </button>
                                            </form>

                                            @if($device->isOutdated() === true)
                                                <button type="button"
                                                        @click="$dispatch('open-modal', 'confirm-update-agent-{{ $device->id }}'); actionsOpen = false"
                                                        class="w-full flex items-center gap-2.5 px-3 py-2 text-theme-sm text-warning-700 hover:bg-warning-50 dark:text-warning-300 dark:hover:bg-warning-500/10 rounded-lg transition-all duration-150 group">
                                                    <span class="inline-flex w-5 justify-center"><x-fa-icon name="arrow-up" class="h-4 w-4 group-hover:-translate-y-0.5 transition-transform duration-200" /></span> Update
                                                </button>
                                            @endif

                                            @if($telemetry?->is_elevated === false)
                                                <button type="button"
                                                        @click="$dispatch('open-modal', 'confirm-elevate-agent-{{ $device->id }}'); actionsOpen = false"
                                                        class="w-full flex items-center gap-2.5 px-3 py-2 text-theme-sm text-gray-700 hover:bg-brand-50 hover:text-brand-700 dark:text-gray-200 dark:hover:bg-gray-700/50 rounded-lg transition-all duration-150 group">
                                                    <span class="inline-flex w-5 justify-center"><x-fa-icon name="user-shield" class="h-4 w-4 text-success-500 group-hover:scale-110 transition-transform duration-200" /></span> Make admin
                                                </button>
                                            @endif

                                            <hr class="my-1 border-gray-100 dark:border-gray-700" />

                                            @php
                                                $operation = $activeOperations->get($device->id);
                                                $isUninstallRunning = $operation !== null
                                                    && $operation->command === 'uninstall'
                                                    && $operation->isRunning();
                                                $isUninstallQueued = $operation !== null
                                                    && $operation->command === 'uninstall'
                                                    && ! $operation->isRunning();
                                            @endphp

                                            @if($isUninstallRunning)
                                                <div class="px-3 py-2">
                                                    <div class="text-xs flex items-center gap-1.5 {{ $operation->isStalled() ? 'font-medium text-error-500' : 'text-gray-500 dark:text-gray-400' }}">
                                                        <x-fa-icon name="gear" class="shrink-0 animate-spin" />
                                                        {{ $operation->progressLabel() }}
                                                    </div>
                                                    <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800 mt-1.5">
                                                        <div class="h-full rounded-full transition-all duration-500 {{ $operation->isStalled() ? 'bg-error-500' : 'bg-brand-500' }}" style="width: {{ max($operation->progress ?? 5, 5) }}%"></div>
                                                    </div>
                                                </div>
                                            @elseif($isUninstallQueued)
                                                <div class="px-3 py-2 text-theme-sm text-warning-700 dark:text-warning-300">
                                                    <x-badge variant="warning" :dot="true" class="block">Uninstall queued</x-badge>
                                                </div>
                                            @else
                                                <button type="button"
                                                        @click="$dispatch('open-modal', 'uninstall-agent-{{ $device->id }}'); actionsOpen = false"
                                                        class="w-full flex items-center gap-2.5 px-3 py-2 text-theme-sm text-error-600 hover:bg-error-50 dark:text-error-400 dark:hover:bg-error-500/10 rounded-lg transition-all duration-150 group">
                                                    <span class="inline-flex w-5 justify-center"><x-fa-icon name="box-open" class="h-4 w-4 group-hover:-translate-x-0.5 transition-transform duration-200" /></span> Uninstall agent
                                                </button>
                                            @endif

                                            <button type="button"
                                                    @click.stop="$dispatch('open-modal', 'delete-agent-{{ $device->id }}'); actionsOpen = false"
                                                    class="w-full flex items-center gap-2.5 px-3 py-2 text-theme-sm text-error-600 hover:bg-error-50 dark:text-error-400 dark:hover:bg-error-500/10 rounded-lg transition-all duration-150 group">
                                                <span class="inline-flex w-5 justify-center"><x-fa-icon name="trash" class="h-4 w-4 group-hover:animate-pulse" /></span> Delete device
                                            </button>
                                        </div>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </article>
                @endforeach
    </section>
    @endif

    {{-- Page size is a dropdown rather than a bare number field: the useful
         values are a short fixed set, and a free-text box would invite
         nonsense the controller then has to reject. --}}
    <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-gray-100 pt-4 text-theme-xs dark:border-gray-800">
        <form method="GET" class="flex items-center gap-2">
            <label for="per_page" class="text-gray-500 dark:text-gray-400">Show</label>
            {{-- min-w, not px-2: a three-digit option plus the native dropdown
                 arrow does not fit in the padding this had, and the browser
                 clipped the last digit under the arrow. --}}
            <select id="per_page" name="per_page" onchange="this.form.submit()"
                    class="min-w-[4.5rem] rounded-lg border border-gray-300 bg-white py-1 pl-3 pr-8 text-gray-700 focus:border-brand-500 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">
                @foreach($pageSizes as $size)
                    <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
            <span class="text-gray-500 dark:text-gray-400">per page</span>
            @if(request()->query('per_page'))
                <a href="{{ route('agent.fleet') }}" class="text-brand-500 hover:text-brand-600">reset</a>
            @endif
        </form>

        <p class="text-gray-500 dark:text-gray-400">
            Showing {{ $paginatedDevices->firstItem() ?? 0 }}–{{ $paginatedDevices->lastItem() ?? 0 }}
            of {{ $paginatedDevices->total() }}
        </p>
    </div>

    <div class="mt-3">
        {{ $paginatedDevices->links() }}
    </div>

    {{-- One detail modal per device on this page. Everything the agent reports
         is here, in a wrapping grid, so the table above stays scannable without
         hiding a single reading. Rendered only for the current page: looping the
         whole collection would put every laptop's name in the HTML regardless of
         pagination. --}}
    @foreach($paginatedDevices as $device)
        @php
            $t = $device->telemetry;
            $fp = $device->fingerprint;
            $deviceFindings = $findingsByToken[$device->id] ?? [];
            $audit = $t?->asset_id ? ($latestAudits[$device->id] ?? null) : null;
        @endphp
        {{-- 5xl on desktop: three balanced columns of readings. On smaller
             screens the columns collapse to two, then one. --}}
        <x-modal id="device-{{ $device->id }}" title="{{ $device->name }}" maxWidth="full">
            <div class="pr-1">
                <div class="mb-3 flex flex-wrap items-center gap-2">
                @if($t?->asset_id !== null)
                    <a href="{{ route('assets.show', $t->asset) }}" class="text-theme-sm font-medium text-brand-500 hover:text-brand-600">
                        {{ $t->asset->asset_id }}
                    </a>
                @elseif($device->isUsable())
                    {{-- Also offered in the detail modal: an operator who opened a
                         device to look at its readings is exactly the person who
                         then decides whether it belongs on the register. --}}
                    <a href="{{ route('agent.promote', $device) }}"
                       class="text-theme-sm font-medium text-warning-600 hover:text-warning-700">
                        Add to register <x-fa-icon name="arrow-right" class="h-4 w-4" />
                    </a>
                @endif
                    @if($t?->hostname)
                        <span class="text-theme-xs text-gray-500 dark:text-gray-400">{{ $t->hostname }}</span>
                    @endif
                </div>

                @if($deviceFindings)
                    <div class="mb-4 flex flex-wrap gap-1">
                        @foreach($deviceFindings as $finding)
                            <x-badge :variant="$finding['severity'] === 'danger' ? 'error' : 'warning'">{{ $finding['label'] }}</x-badge>
                        @endforeach
                    </div>
                @endif

                {{-- Balanced newspaper columns: sections flow in reading order
                     (Device, Hardware, Storage...) and the browser equalises the
                     column heights. `break-inside-avoid` keeps a section from
                     splitting across a break, which is what the previous plain
                     CSS-columns attempt got wrong. --}}
                <div class="columns-1 gap-8 sm:columns-2 xl:columns-3">
                    @foreach(($rowsByDevice[$device->id] ?? []) as $section => $fields)
                        <section class="mb-5 break-inside-avoid">
                            <h4 class="mb-2 border-b border-gray-100 pb-1.5 text-theme-xs font-semibold uppercase tracking-wider text-gray-500 dark:border-gray-800 dark:text-gray-400">
                                {{ $section }}
                            </h4>
                            <dl class="space-y-1 text-theme-xs">
                                @foreach($fields as $label => $value)
                                    <div class="flex items-baseline gap-3">
                                        <dt class="w-24 shrink-0 text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                        <dd class="min-w-0 flex-1 break-words text-gray-800 dark:text-gray-200">
                                            {{ $value !== null && $value !== '' ? $value : '—' }}
                                        </dd>
                                    </div>
                                @endforeach
                            </dl>
                        </section>
                    @endforeach
                </div>

                {{-- Printers, as a compact list rather than a full table.
                     The inventory page has the detail; here an operator wants
                     only to know whether the machine can still reach its
                     printers, which is the count and the offline flag. --}}
                @if(($printersByFingerprint[$fp?->id] ?? collect())->isNotEmpty())
                    @php
                        $devicePrinters = $printersByFingerprint[$fp->id];
                    @endphp
                    <section class="mt-5 border-t border-gray-100 pt-3 dark:border-gray-800">
                        <h4 class="mb-2 text-theme-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Printers
                            @if($devicePrinters->where('is_offline', true)->isNotEmpty())
                                <span class="ml-1 rounded-full bg-warning-50 px-2 py-0.5 text-warning-600 dark:bg-warning-500/15 dark:text-warning-500">
                                    {{ $devicePrinters->where('is_offline', true)->count() }} offline
                                </span>
                            @endif
                        </h4>
                        <ul class="space-y-1 text-theme-xs">
                            @foreach($devicePrinters->sortBy('name') as $printer)
                                <li class="flex items-baseline gap-3">
                                    <span class="min-w-0 flex-1 break-words text-gray-800 dark:text-gray-200">
                                        {{ $printer->name }}
                                        @if($printer->is_default)
                                            <span class="ml-1 text-gray-400">(default)</span>
                                        @endif
                                    </span>
                                    <span class="shrink-0 text-gray-500 dark:text-gray-400">
                                        {{ $printer->is_network ? 'network' : 'local' }}
                                        @if($printer->is_offline)
                                            · offline
                                        @endif
                                        @if($printer->status_code !== null)
                                            · code {{ $printer->status_code }}
                                        @endif
                                        @if($printer->location)
                                            · {{ $printer->location }}
                                        @endif
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    </section>
                @endif

                @if($settledMessage)
                    <section class="mt-5 border-t border-gray-100 pt-3 dark:border-gray-800">
                        <h4 class="mb-2 text-theme-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Last agent report
                        </h4>
                        <p class="break-words text-theme-xs text-gray-700 dark:text-gray-200">{{ $settledMessage }}</p>
                    </section>
                @endif

                {{-- A labelled row cannot cover every sensor reading. Keep the raw
                     reports available so an unusual value is still recoverable,
                     without paying for thousands of software rows on page load. --}}
                @if(($rawByDevice[$device->id]['telemetry'] ?? null) || ($rawByDevice[$device->id]['fingerprint'] ?? null))
                    <details class="mt-5 border-t border-gray-100 pt-3 dark:border-gray-800">
                        <summary class="cursor-pointer text-theme-xs font-semibold uppercase tracking-wider text-gray-500 dark:text-gray-400">
                            Raw reported payload
                        </summary>
                        <div class="mt-3 grid gap-4 sm:grid-cols-2">
                            @if($rawByDevice[$device->id]['telemetry'] ?? null)
                                <div>
                                    <p class="mb-1 text-theme-xs font-medium text-gray-600 dark:text-gray-300">Telemetry</p>
                                    <pre class="max-h-64 overflow-auto rounded-lg bg-gray-50 p-2 text-theme-xs text-gray-700 dark:bg-gray-900 dark:text-gray-300">{{ $rawByDevice[$device->id]['telemetry'] }}</pre>
                                </div>
                            @endif
                            @if($rawByDevice[$device->id]['fingerprint'] ?? null)
                                <div>
                                    <p class="mb-1 text-theme-xs font-medium text-gray-600 dark:text-gray-300">Inventory</p>
                                    <pre class="max-h-64 overflow-auto rounded-lg bg-gray-50 p-2 text-theme-xs text-gray-700 dark:bg-gray-900 dark:text-gray-300">{{ $rawByDevice[$device->id]['fingerprint'] }}</pre>
                                </div>
                            @endif
                        </div>
                    </details>
                @endif

                @if($audit)
                    {{-- The agent reports a difference and stops there; it never
                         writes to the register, because a compromised laptop
                         could otherwise edit its own record. Accepting the scan
                         is a person's decision, and it is the second half of
                         "match / no match" that the fleet page was missing.

                         Only offered on MISMATCH. On a MATCH there is nothing to
                         apply, and on an INCOMPLETE scan the missing sensors are
                         not evidence of anything. --}}
                     <div class="mt-4 border-t border-gray-100 pt-3 dark:border-gray-800">
                            <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                                Last audit {{ $audit->result }} · {{ $audit->audit_date?->diffForHumans(['locale' => 'en']) }}
                                @if($fp?->collected_at)
                                    · inventory {{ $fp->collected_at->diffForHumans(['locale' => 'en']) }}
                                @endif
                            </p>

                            @if($audit->result === 'MISMATCH' && $audit->mismatches && $device->isUsable())
                            @can('update', $audit->asset)
                                <div class="mt-2 rounded-lg bg-warning-50 p-2.5 dark:bg-warning-500/10">
                                    <p class="text-theme-xs font-medium text-warning-800 dark:text-warning-300">
                                        The register disagrees with this machine
                                    </p>
                                    <ul class="mt-1 space-y-0.5">
                                        @foreach($audit->mismatches as $field => $values)
                                            <li class="text-theme-xs text-warning-700 dark:text-warning-300/90">
                                                <span class="font-medium">{{ str_replace('_', ' ', $field) }}:</span>
                                                {{ $values['registered'] }} → {{ $values['actual'] }}
                                            </li>
                                        @endforeach
                                    </ul>
                                    <form method="POST" action="{{ route('audit.apply-scan', $audit) }}" class="mt-2">
                                        @csrf
                                        <button type="submit" class="mt-2 inline-flex items-center justify-center rounded-lg px-2.5 py-1.5 text-theme-xs font-bold text-warning-700 transition-all duration-200 hover:bg-warning-100 active:scale-95 dark:text-warning-300 dark:hover:bg-warning-500/20">
                                            Update {{ $audit->asset->asset_id }} from this scan <x-fa-icon name="arrow-right" class="h-4 w-4" />
                                        </button>
                                    </form>
                                </div>
                            @else
                                <p class="mt-2 text-theme-xs text-warning-700 dark:text-warning-300">
                                    {{ count($audit->mismatches) }} field(s) differ.
                                    <a href="{{ route('assets.edit', $audit->asset) }}" class="font-medium underline">Edit the asset</a> to correct it.
                                </p>
                            @endcan
                        @endif
                    </div>
                @elseif($fp?->collected_at)
                    <p class="mt-4 border-t border-gray-100 pt-3 text-theme-xs text-gray-500 dark:border-gray-800 dark:text-gray-400">
                        Inventory {{ $fp->collected_at->diffForHumans(['locale' => 'en']) }}
                    </p>
                @endif
            </div>

            <x-slot:footer>
                <a href="{{ route('agent.fingerprint', $device) }}" class="inline-flex items-center gap-1.5 text-theme-sm font-medium text-brand-500 hover:text-brand-600 group">
                    <x-fa-icon name="list" class="shrink-0 group-hover:translate-x-0.5 transition-transform duration-200" />
                    Full inventory & software
                </a>
                <a href="{{ route('agent.download', $device) }}" class="inline-flex items-center gap-1.5 text-theme-sm font-medium text-gray-500 hover:text-gray-700 dark:text-gray-400 group">
                    <x-fa-icon name="download" class="shrink-0 group-hover:translate-y-0.5 transition-transform duration-200" />
                    Reinstall
                </a>
            </x-slot:footer>
        </x-modal>
    @endforeach

    {{-- Uninstall stays a separate dialog rather than living inside the detail
         modal: it deletes files on someone else's machine, and a confirmation
         that shares a surface with 36 read-only fields makes the one dangerous
         action easy to hit by accident. --}}
    @foreach($paginatedDevices as $device)
        @continue($pendingUninstalls->has($device->id))

        <x-modal id="uninstall-agent-{{ $device->id }}" title="Uninstall agent" maxWidth="md">
            <div class="space-y-4">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-error-50 text-error-500 dark:bg-error-500/15">
                        <x-fa-icon name="box-open" class="h-5 w-5" />
                    </span>
                    <p class="text-theme-sm text-gray-600 dark:text-gray-300">
                        Remove the agent from <span class="font-semibold text-gray-800 dark:text-white">{{ $device->name }}</span>?
                    </p>
                </div>

                <p class="text-theme-sm text-gray-600 dark:text-gray-300">
                    On its next poll — within 10 seconds — the agent deletes its autostart entry and its
                    program folder on that machine, then the token is revoked.
                </p>

                <div class="flex items-start gap-2.5 rounded-xl border border-warning-200 bg-warning-50 px-4 py-3 text-theme-sm text-warning-700 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-300">
                    <x-fa-icon name="triangle-exclamation" class="mt-0.5 shrink-0" />
                    <span>A machine that is currently offline will do this the next time it comes back online.
                    This cannot be undone from here.</span>
                </div>

                <form method="POST" action="{{ route('agent.uninstall', $device) }}" class="flex justify-end gap-3 pt-2" data-modal-action data-close-modal="uninstall-agent-{{ $device->id }}">
                    @csrf
                    <button type="button" @click="$dispatch('close-modal', 'uninstall-agent-{{ $device->id }}')" class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Cancel</button>
                    <x-button type="submit" variant="danger"><x-fa-icon name="box-open" class="shrink-0" /> Uninstall agent</x-button>
                </form>
            </div>
        </x-modal>

        <x-modal id="delete-agent-{{ $device->id }}" title="Delete device" maxWidth="md">
            <div class="space-y-4">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-error-50 text-error-500 dark:bg-error-500/15">
                        <x-fa-icon name="trash" class="h-5 w-5" />
                    </span>
                    <p class="text-theme-sm text-gray-600 dark:text-gray-300">Permanently remove <strong>{{ $device->name }}</strong> from the fleet? This cannot be undone.</p>
                </div>
                <form method="POST" action="{{ route('agent.destroy', $device) }}" class="flex justify-end gap-3 pt-2" data-modal-action data-close-modal="delete-agent-{{ $device->id }}">
                    @csrf
                    <button type="button" @click="$dispatch('close-modal', 'delete-agent-{{ $device->id }}')" class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Cancel</button>
                    <x-button type="submit" variant="danger"><x-fa-icon name="trash" class="shrink-0" /> Delete</x-button>
                </form>
            </div>
        </x-modal>
    @endforeach
</x-card>

{{-- Revoked devices stay separate because no action can be queued for them. --}}
<x-card class="mt-6" title="Revoked Devices" subtitle="These agents can no longer reach the server. Nothing can be queued for them.">
    @if($revokedDevices->isEmpty())
        <p class="py-8 text-center text-theme-sm text-gray-400">No revoked devices.</p>
    @else
        <section class="grid grid-cols-1 gap-4 md:grid-cols-2 2xl:grid-cols-3" aria-label="Revoked devices">
            @foreach($revokedDevices as $device)
                @php
                    $telemetry = $device->telemetry;
                    $asset = $telemetry?->asset;
                @endphp
                <article class="grid min-w-0 grid-cols-2 gap-x-4 gap-y-3 rounded-2xl border border-gray-200 bg-white p-4 shadow-theme-xs transition duration-200 hover:-translate-y-0.5 hover:border-error-200 hover:shadow-theme-md dark:border-gray-800 dark:bg-gray-900/70 dark:hover:border-error-500/30" data-revoked-device-card>
                    <div class="col-span-2 min-w-0 border-b border-gray-100 pb-3 dark:border-gray-800">
                        <div class="flex items-center gap-2">
                            <span class="flex h-7 w-7 flex-shrink-0 items-center justify-center rounded-full bg-error-50 text-error-500 dark:bg-error-500/15">
                                <x-fa-icon name="ban" class="h-3.5 w-3.5" />
                            </span>
                            <p class="min-w-0 break-words font-medium text-gray-800 dark:text-gray-100">{{ $device->name }}</p>
                        </div>
                        <p class="mt-0.5 break-all pl-9 text-theme-xs text-gray-500 dark:text-gray-400">{{ $device->device_id ?? '—' }}</p>
                    </div>
                    <div class="min-w-0">
                        <span class="mb-1 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Hostname</span>
                        <p class="break-words text-theme-sm text-gray-600 dark:text-gray-300">{{ $telemetry?->hostname ?? '—' }}</p>
                    </div>
                    <div class="min-w-0">
                        <span class="mb-1 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Asset</span>
                        @if($asset)
                            <a href="{{ route('assets.show', $asset) }}" class="text-theme-sm font-medium text-brand-500 hover:text-brand-600">{{ $asset->asset_id }}</a>
                        @else
                            <span class="text-gray-400">—</span>
                        @endif
                    </div>
                    <div class="min-w-0">
                        <span class="mb-1 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Last seen</span>
                        <p class="text-theme-sm text-gray-600 dark:text-gray-300">{{ $device->last_used_at?->diffForHumans(['locale' => 'en']) ?? 'never' }}</p>
                    </div>
                    <div class="min-w-0">
                        <span class="mb-1 block text-theme-xs font-semibold uppercase tracking-wide text-gray-500 dark:text-gray-400">Status</span>
                        <x-badge variant="error" :dot="true">revoked</x-badge>
                    </div>
                    <div class="col-span-2 flex justify-end border-t border-gray-100 pt-3 dark:border-gray-800">
                        <x-row-action variant="danger" icon="trash" @click.stop="$dispatch('open-modal', 'delete-agent-{{ $device->id }}')">Delete</x-row-action>
                    </div>
                </article>
            @endforeach
        </section>
    @endif
</x-card>

@foreach($revokedDevices as $device)
    <x-modal id="delete-agent-{{ $device->id }}" title="Delete device" maxWidth="md">
        <div class="space-y-4">
            <div class="flex items-start gap-3">
                <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-error-50 text-error-500 dark:bg-error-500/15">
                    <x-fa-icon name="trash" class="h-5 w-5" />
                </span>
                <p class="text-theme-sm text-gray-600 dark:text-gray-300">Permanently remove <strong>{{ $device->name }}</strong> from the fleet? This cannot be undone.</p>
            </div>
            <form method="POST" action="{{ route('agent.destroy', $device) }}" class="flex justify-end gap-3 pt-2" data-modal-action data-close-modal="delete-agent-{{ $device->id }}">
                @csrf
                <button type="button" @click="$dispatch('close-modal', 'delete-agent-{{ $device->id }}')" class="inline-flex items-center justify-center rounded-lg border border-gray-300 bg-white px-4 py-2 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Cancel</button>
                <x-button type="submit" variant="danger"><x-fa-icon name="trash" class="shrink-0" /> Delete</x-button>
            </form>
        </div>
    </x-modal>
@endforeach

<x-modal id="confirm-update-all-agents" title="Update all agents" maxWidth="md">
    <div class="space-y-4">
        <div class="flex items-start gap-3">
            <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-500 dark:bg-brand-500/15">
                <x-fa-icon name="arrow-up" class="h-5 w-5" />
            </span>
            <p class="text-theme-sm text-gray-600 dark:text-gray-300">Outdated agents will download the update and restart. Devices already on the current release are skipped.</p>
        </div>
        <form method="POST" action="{{ route('agent.updateAll') }}" class="flex justify-end gap-3" data-modal-action data-close-modal="confirm-update-all-agents">
            @csrf
            <button type="button" @click="$dispatch('close-modal', 'confirm-update-all-agents')" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Cancel</button>
            <x-button type="submit" variant="primary"><x-fa-icon name="arrow-up" class="shrink-0" /> Update agents</x-button>
        </form>
    </div>
</x-modal>

@foreach($paginatedDevices as $device)
    @if($device->isUsable())
        <x-modal id="power-agent-{{ $device->id }}" title="Power — {{ $device->name }}" maxWidth="md">
            <div class="mb-4 flex items-start gap-3 rounded-xl border border-warning-200 bg-warning-50 p-3 dark:border-warning-500/20 dark:bg-warning-500/10">
                <span class="flex h-9 w-9 flex-shrink-0 items-center justify-center rounded-full bg-warning-100 text-warning-600 dark:bg-warning-500/20 dark:text-warning-400">
                    <x-fa-icon name="triangle-exclamation" class="h-4 w-4 animate-pulse" />
                </span>
                <div class="text-sm text-warning-700 dark:text-warning-300">
                    <strong class="font-semibold">Warning:</strong> This will execute a power action on the device.
                    The device will restart, shut down, or log off, and all unsaved work will be lost.
                    This action cannot be undone.
                </div>
            </div>
            <form method="POST" action="{{ route('agent.power', $device) }}" class="space-y-4" data-modal-action data-close-modal="power-agent-{{ $device->id }}">
                @csrf
                <p class="text-theme-sm text-gray-600 dark:text-gray-300">
                    Ask <span class="font-semibold text-gray-800 dark:text-white">{{ $device->name }}</span> to restart, shut down, or log out the signed-in user.
                </p>

                <div class="grid grid-cols-1 gap-2 sm:grid-cols-3">
                    <label class="group flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-3 text-theme-sm text-gray-700 transition-all duration-200 hover:border-brand-400 hover:shadow-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:has-[:checked]:border-brand-500/50 dark:has-[:checked]:bg-brand-500/10">
                        <input type="radio" name="action" value="restart" class="h-4 w-4 text-brand-600 focus:ring-brand-500" required>
                        <x-fa-icon name="rotate-right" class="text-brand-500" />
                        <span>Restart</span>
                    </label>
                    <label class="group flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-3 text-theme-sm text-gray-700 transition-all duration-200 hover:border-brand-400 hover:shadow-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:has-[:checked]:border-brand-500/50 dark:has-[:checked]:bg-brand-500/10">
                        <input type="radio" name="action" value="shutdown" class="h-4 w-4 text-brand-600 focus:ring-brand-500">
                        <x-fa-icon name="power-off" class="text-error-500" />
                        <span>Shut down</span>
                    </label>
                    <label class="group flex cursor-pointer items-center gap-2 rounded-xl border border-gray-200 bg-white px-3 py-3 text-theme-sm text-gray-700 transition-all duration-200 hover:border-brand-400 hover:shadow-sm has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50 has-[:checked]:shadow-sm dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200 dark:has-[:checked]:border-brand-500/50 dark:has-[:checked]:bg-brand-500/10">
                        <input type="radio" name="action" value="logoff" class="h-4 w-4 text-brand-600 focus:ring-brand-500">
                        <x-fa-icon name="right-from-bracket" class="text-warning-500" />
                        <span>Log off</span>
                    </label>
                </div>

                <label for="delay-{{ $device->id }}" class="block text-theme-sm font-medium text-gray-700 dark:text-gray-300">
                    Delay (seconds)
                    <input type="number" name="delay_seconds" id="delay-{{ $device->id }}"
                           value="60" min="0" max="3600"
                           class="mt-1 w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-theme-sm text-gray-900 focus:border-brand-500 focus:ring-brand-500 dark:border-gray-700 dark:bg-gray-800 dark:text-white">
                </label>
                <p class="text-theme-xs text-gray-500 dark:text-gray-400">
                    Default 60 seconds, so anyone at the machine sees the Windows warning before it happens. Set 0 for immediate.
                </p>

                <div class="flex justify-end gap-3">
                    <button type="button" @click="$dispatch('close-modal', 'power-agent-{{ $device->id }}')" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Cancel</button>
                    <x-button type="submit" variant="warning">Apply</x-button>
                </div>
            </form>
        </x-modal>
    @endif
@endforeach

@foreach($paginatedDevices as $device)
    @if($device->isUsable() && $device->isOutdated() === true)
        <x-modal id="confirm-update-agent-{{ $device->id }}" title="Update agent" maxWidth="md">
            <div class="space-y-4">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-brand-50 text-brand-500 dark:bg-brand-500/15">
                        <x-fa-icon name="arrow-up" class="h-5 w-5" />
                    </span>
                    <p class="text-theme-sm text-gray-600 dark:text-gray-300">Update <span class="font-semibold text-gray-800 dark:text-white">{{ $device->name }}</span>? It will download the latest agent and restart.</p>
                </div>
                <form method="POST" action="{{ route('agent.updateOne', $device) }}" class="flex justify-end gap-3" data-modal-action data-close-modal="confirm-update-agent-{{ $device->id }}">
                    @csrf
                    <button type="button" @click="$dispatch('close-modal', 'confirm-update-agent-{{ $device->id }}')" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Cancel</button>
                    <x-button type="submit" variant="warning"><x-fa-icon name="arrow-up" class="shrink-0" /> Update agent</x-button>
                </form>
            </div>
        </x-modal>
    @endif
@endforeach

@foreach($paginatedDevices as $device)
    @if($device->isUsable() && $device->telemetry?->is_elevated === false)
        <x-modal id="confirm-elevate-agent-{{ $device->id }}" title="Make this agent an administrator" maxWidth="md">
            <div class="space-y-4">
                <div class="flex items-start gap-3">
                    <span class="flex h-10 w-10 flex-shrink-0 items-center justify-center rounded-full bg-success-50 text-success-500 dark:bg-success-500/15">
                        <x-fa-icon name="user-shield" class="h-5 w-5" />
                    </span>
                    <p class="text-theme-sm text-gray-600 dark:text-gray-300">
                        Ask <span class="font-semibold text-gray-800 dark:text-white">{{ $device->name }}</span>
                        to become a system service, so it can run machine-level scripts (USB disable, registry writes).
                    </p>
                </div>
                <div class="flex items-start gap-2.5 rounded-lg bg-warning-50 px-3 py-2 text-theme-xs text-warning-700 dark:bg-warning-500/10 dark:text-warning-300">
                    <x-fa-icon name="circle-info" class="mt-0.5 shrink-0" />
                    <span>Someone must be at that machine to approve the Windows administrator prompt. Until it is approved, the agent stays a standard user.</span>
                </div>
                <form method="POST" action="{{ route('agent.elevate', $device) }}" class="flex justify-end gap-3" data-modal-action data-close-modal="confirm-elevate-agent-{{ $device->id }}">
                    @csrf
                    <button type="button" @click="$dispatch('close-modal', 'confirm-elevate-agent-{{ $device->id }}')" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-theme-sm font-medium text-gray-700 hover:bg-gray-50 dark:border-gray-700 dark:bg-gray-800 dark:text-gray-200">Cancel</button>
                    <x-button type="submit" variant="primary"><x-fa-icon name="user-shield" class="shrink-0" /> Request admin</x-button>
                </form>
            </div>
        </x-modal>
    @endif
@endforeach

{{-- Live card updates are written by resources/js/app.js. These inert templates
     let that script reuse the shared icon markup instead of carrying its own
     copy of the paths, so a 15-second refresh cannot drift from the style the
     server rendered on first paint. --}}
<template id="fleet-icon-access"><x-fa-icon name="user-shield" class="h-3.5 w-3.5" /></template>
<template id="fleet-icon-users"><x-fa-icon name="user" class="h-3.5 w-3.5" /></template>
<template id="fleet-icon-refresh"><x-fa-icon name="rotate" class="h-3.5 w-3.5" /></template>
<template id="fleet-icon-cube"><x-fa-icon name="cube" class="h-3.5 w-3.5" /></template>

@endsection


