@extends('layouts.app')

@section('title', 'Live Fleet')

@section('content')
<x-page-header title="Live Fleet" subtitle="Latest telemetry of every deployed device">
    <x-slot:actions>
        <x-button variant="secondary" size="sm" :href="route('agent.commands')"><x-icon name="eye" class="h-4 w-4" /> Commands</x-button>
    </x-slot:actions>
</x-page-header>

{{-- ME-style tab strip --}}
<div class="mb-5 overflow-x-auto border-b border-[#E3E4E9] dark:border-[#344054]">
    <nav class="flex">
        <a href="{{ route('agent.index') }}" class="ec-page-tab">Tokens</a>
        <a href="{{ route('agent.releases') }}" class="ec-page-tab">Releases</a>
        <a href="{{ route('agent.commands') }}" class="ec-page-tab">Commands</a>
        <a href="{{ route('agent.fleet') }}" class="ec-page-tab is-active" aria-current="page">Live Fleet</a>
    </nav>
</div>

{{-- Summary strip. One line of facts, not five cards: the list below is the
     page, and the counters only need to answer "how is the fleet doing". --}}
<div class="mb-4 flex flex-wrap items-center gap-x-6 gap-y-2 rounded-[4px] border border-[#E3E4E9] bg-white px-4 py-2.5 dark:border-[#344054] dark:bg-[#1D2939]">
    <span class="inline-flex items-center gap-1.5 text-theme-sm font-medium text-gray-900 dark:text-white">
        <span class="h-2 w-2 shrink-0 rounded-full bg-success-500 animate-pulse" aria-hidden="true"></span>
        <span><span data-fleet-online>{{ $stats['online'] }}</span>/{{ $stats['devices'] }} online</span>
    </span>

    @if($stats['battery_alerts'] > 0)
        <span class="inline-flex items-center gap-1.5 text-theme-sm text-error-500 dark:text-error-400">
            <span class="h-2 w-2 shrink-0 rounded-full bg-error-500" aria-hidden="true"></span>{{ $stats['battery_alerts'] }} battery
        </span>
    @endif

    @if($stats['disk_alerts'] > 0)
        <span class="inline-flex items-center gap-1.5 text-theme-sm text-error-500 dark:text-error-400">
            <span class="h-2 w-2 shrink-0 rounded-full bg-error-500" aria-hidden="true"></span>{{ $stats['disk_alerts'] }} low disk
        </span>
    @endif

    @if($stats['critical_alerts'] > 0)
        <span class="inline-flex items-center gap-1.5 text-theme-sm text-error-500 dark:text-error-400">
            <span class="h-2 w-2 shrink-0 rounded-full bg-error-500" aria-hidden="true"></span>{{ $stats['critical_alerts'] }} critical
        </span>
    @elseif($stats['security_alerts'] > 0)
        <span class="inline-flex items-center gap-1.5 text-theme-sm text-warning-500 dark:text-warning-400">
            <span class="h-2 w-2 shrink-0 rounded-full bg-warning-500" aria-hidden="true"></span>{{ $stats['security_alerts'] }} findings
        </span>
    @endif

    @if($stats['unregistered'] > 0)
        <a href="{{ route('agent.fleet', ['unregistered' => 1]) }}" class="inline-flex items-center gap-1.5 text-theme-sm text-warning-600 hover:underline dark:text-warning-400">
            <span class="h-2 w-2 shrink-0 rounded-full bg-warning-500" aria-hidden="true"></span>{{ $stats['unregistered'] }} not on the register
        </a>
    @endif

    @if($stats['pending_commands'] > 0)
        <span class="inline-flex items-center gap-1.5 text-theme-sm text-brand-600 dark:text-brand-400">
            <span class="h-2 w-2 shrink-0 rounded-full bg-brand-500 animate-pulse" aria-hidden="true"></span>{{ $stats['pending_commands'] }} queued
        </span>
    @endif

    @if($stats['battery_alerts'] === 0 && $stats['disk_alerts'] === 0 && $stats['security_alerts'] === 0)
        <span class="inline-flex items-center gap-1.5 text-theme-sm text-success-600 dark:text-success-400">
            <span class="h-2 w-2 shrink-0 rounded-full bg-success-500" aria-hidden="true"></span>all clear
        </span>
    @endif

    @if(request('unregistered'))
        <a href="{{ route('agent.fleet') }}" class="ml-auto inline-flex items-center gap-1 rounded-full border border-warning-300 bg-warning-50 px-2.5 py-0.5 text-theme-xs font-medium text-warning-700 hover:bg-warning-100 dark:border-warning-500/30 dark:bg-warning-500/10 dark:text-warning-400">
            filter: not on the register <x-icon name="close" class="h-3 w-3" />
        </a>
    @endif
</div>

{{-- Device list --}}
<x-card class="overflow-hidden">
    <div class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-100 px-4 py-3 dark:border-gray-800">
        <p class="text-theme-sm text-gray-600 dark:text-gray-300">
            Showing {{ $paginatedDevices->firstItem() ?? 0 }}-{{ $paginatedDevices->lastItem() ?? 0 }} of {{ $paginatedDevices->total() }} devices
        </p>
        <form method="GET" action="{{ route('agent.fleet') }}" class="flex items-center gap-2">
            @foreach(request()->except(['per_page', 'page']) as $key => $value)
                @if(is_scalar($value))
                    <input type="hidden" name="{{ $key }}" value="{{ $value }}">
                @endif
            @endforeach
            <label for="per-page" class="text-theme-xs text-gray-500 dark:text-gray-400">Rows</label>
            <select id="per-page" name="per_page" onchange="this.form.submit()"
                    class="min-h-[30px] rounded-[4px] border border-[#D5D7DD] bg-white px-2 py-1 text-theme-xs text-[#17181C] dark:border-[#475467] dark:bg-[#182230] dark:text-white">
                @foreach($pageSizes as $size)
                    <option value="{{ $size }}" @selected($perPage === $size)>{{ $size }}</option>
                @endforeach
            </select>
        </form>
    </div>

    @if($activeDevices->isEmpty())
        <p class="px-4 py-10 text-center text-theme-sm text-gray-500 dark:text-gray-400">
            No active devices. Open <a href="{{ route('agent.index') }}" class="font-medium text-brand-600 hover:text-brand-500">Tokens</a> and download the agent to enrol a laptop.
        </p>
    @else
        <div class="w-full overflow-x-auto">
            <table class="table-enterprise">
                <thead>
                    <tr>
                        <th>Device</th>
                        <th>Status</th>
                        <th>Host / IP</th>
                        <th>Last seen</th>
                        <th>Health</th>
                        <th class="text-right">Actions</th>
                    </tr>
                </thead>
                <tbody>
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
                            $uninstallQueued = $pendingUninstalls->has($device->id)
                                || ($deviceOperation !== null && $deviceOperation->command === 'uninstall');
                            $rows = $rowsByDevice[$device->id] ?? [];
                            $raw = $rawByDevice[$device->id] ?? [];
                            $printers = $printersByFingerprint[$fp?->id] ?? collect();
                            $usable = $device->isUsable();
                        @endphp

                        <tr data-fleet-device="{{ $device->id }}" data-device-usable="{{ $usable ? 'true' : 'false' }}" class="align-top">
                            {{-- Device: identity plus the two facts that used to
                                 have their own columns. At this content width a
                                 separate User and OS column pushed the table
                                 past the viewport, and a column you have to
                                 scroll to read is a column that is cut off. --}}
                            <td class="min-w-[150px]">
                                <p class="font-semibold text-gray-900 dark:text-white">{{ $device->name }}</p>
                                <p class="break-all text-theme-xs text-gray-500 dark:text-gray-400">{{ $device->device_id ?? '—' }}</p>
                                <p class="mt-0.5 text-theme-xs text-gray-400 dark:text-gray-500">
                                    agent {{ $device->agent_version ?? '—' }}
                                    @if($device->isOutdated() === true)
                                        <x-badge variant="warning" size="xs">outdated</x-badge>
                                    @endif
                                </p>
                                <p class="mt-0.5 break-words text-theme-xs text-gray-600 dark:text-gray-300">{{ $telemetry?->logged_in_user ?? '—' }} · {{ $telemetry?->os ?? $fp?->windows_edition ?? '—' }}</p>
                                @if($telemetry !== null && $telemetry->asset_id === null)
                                    @php
                                        $scanCount = (int) ($unmatchedScans[$device->id] ?? 0);
                                    @endphp
                                    <div class="mt-1 flex flex-wrap items-center gap-2 text-theme-xs">
                                        <span class="text-warning-600 dark:text-warning-400">{{ $scanCount }} scan{{ $scanCount === 1 ? '' : 's' }} waiting</span>
                                        <a href="{{ route('agent.promote', $device) }}" class="font-medium text-brand-600 hover:underline dark:text-brand-400">Add to register</a>
                                    </div>
                                @endif
                            </td>

                            {{-- Status --}}
                            <td>
                                @if($status === 'revoked')
                                    <x-badge variant="error" size="xs">revoked</x-badge>
                                @elseif($status === 'online')
                                    <x-badge variant="success" size="xs">online</x-badge>
                                @elseif($status === 'service')
                                    <x-badge variant="brand" size="xs">service</x-badge>
                                @elseif(in_array($status, ['installing', 'updating'], true))
                                    <x-badge variant="gray" size="xs">{{ $status }}</x-badge>
                                @elseif($status === 'never scanned')
                                    <x-badge variant="gray" size="xs">never scanned</x-badge>
                                @else
                                    <x-badge variant="warning" size="xs">stale</x-badge>
                                @endif

                                @if($status === 'service')
                                    <p class="mt-1 text-theme-xs text-brand-600 dark:text-brand-400">service active · tray not detected</p>
                                @elseif($state['reason'])
                                    <p class="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">{{ $state['reason'] }}</p>
                                @endif

                                @if($deviceFindings !== [])
                                    <p class="mt-1 text-theme-xs text-error-500 dark:text-error-400">
                                        {{ count($deviceFindings) }} finding{{ count($deviceFindings) === 1 ? '' : 's' }}
                                    </p>
                                @endif

                                @if($deviceOperation !== null)
                                    <div data-fleet-operation="{{ $deviceOperation->id }}" class="mt-1.5 rounded-[3px] border border-brand-100 bg-brand-50/70 px-2 py-1 text-theme-xs text-brand-700 dark:border-brand-500/20 dark:bg-brand-500/10 dark:text-brand-300">
                                        <p class="font-semibold">{{ ucfirst($deviceOperation->command) }} {{ $deviceOperation->progress }}%</p>
                                        @if($deviceOperation->stage)
                                            <p>{{ $deviceOperation->stage }}</p>
                                        @endif
                                        <p>{{ $deviceOperation->progressLabel() }}</p>
                                    </div>
                                @else
                                    <div data-fleet-operation=""></div>
                                    @if($settledMessage)
                                        <p class="mt-1 text-theme-xs text-gray-400 dark:text-gray-500">{{ \Illuminate\Support\Str::limit($settledMessage, 80) }}</p>
                                    @endif
                                @endif
                            </td>

                            {{-- Host / IP --}}
                            <td class="min-w-[110px]">
                                <p class="break-all text-theme-sm text-gray-800 dark:text-white">{{ $telemetry?->hostname ?? '—' }}</p>
                                <p class="break-all text-theme-xs text-gray-500 dark:text-gray-400">{{ $telemetry?->ip_address ?? '—' }}</p>
                            </td>

                            {{-- Last seen --}}
                            <td class="min-w-[80px] text-theme-xs">
                                {{ $telemetry?->reported_at ? $telemetry->reported_at->diffForHumans(['locale' => 'en']) : 'no report yet' }}
                            </td>

                            {{-- Health --}}
                            <td class="min-w-[90px]">
                                <div class="space-y-1.5">
                                    <div>
                                        <div class="flex items-center justify-between text-theme-xs text-gray-500 dark:text-gray-400">
                                            <span>Battery</span>
                                            <span>{{ $telemetry?->battery_percent !== null ? $telemetry->battery_percent.'%' : '—' }}</span>
                                        </div>
                                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                            @if($telemetry?->battery_percent !== null)
                                                <div @class([
                                                    'h-full rounded-full bg-success-500' => $telemetry->battery_percent > 50,
                                                    'bg-warning-500' => $telemetry->battery_percent > 20 && $telemetry->battery_percent <= 50,
                                                    'bg-error-500' => $telemetry->battery_percent <= 20,
                                                ]) style="width: {{ max(2, (int) $telemetry->battery_percent) }}%"></div>
                                            @endif
                                        </div>
                                    </div>
                                    <div>
                                        <div class="flex items-center justify-between text-theme-xs text-gray-500 dark:text-gray-400">
                                            <span>Disk free</span>
                                            <span>{{ $telemetry?->disk_free_percent !== null ? round((float) $telemetry->disk_free_percent).'%' : '—' }}</span>
                                        </div>
                                        <div class="h-1.5 w-full overflow-hidden rounded-full bg-gray-100 dark:bg-gray-800">
                                            @if($telemetry?->disk_free_percent !== null)
                                                <div @class([
                                                    'h-full rounded-full bg-success-500' => $telemetry->disk_free_percent > 50,
                                                    'bg-warning-500' => $telemetry->disk_free_percent > 20 && $telemetry->disk_free_percent <= 50,
                                                    'bg-error-500' => $telemetry->disk_free_percent <= 20,
                                                ]) style="width: {{ max(2, round((float) $telemetry->disk_free_percent)) }}%"></div>
                                            @endif
                                        </div>
                                    </div>
                                </div>
                            </td>

                            {{-- Actions. One compact trigger per row; the menu is
                                 positioned fixed from the button's own rect, so the
                                 scrolling table cannot clip it. --}}
                            <td class="min-w-[64px] text-right">
                                <div x-data="{ open: false, top: 0, left: 0, toggle(event) { this.open = ! this.open; if (! this.open) return; const r = event.currentTarget.getBoundingClientRect(); this.top = Math.min(r.bottom + 4, window.innerHeight - 430); this.left = Math.max(8, r.right - 200); } }" @click.outside="open = false" class="inline-block">
                                    <button type="button" title="Actions" aria-label="Device actions"
                                            class="inline-flex h-7 w-7 items-center justify-center rounded-[3px] text-gray-500 hover:bg-gray-100 hover:text-gray-900 dark:text-gray-400 dark:hover:bg-gray-800 dark:hover:text-white"
                                            @click="toggle($event)"
                                            :aria-expanded="open.toString()">
                                        <x-icon name="more-vertical" class="h-4 w-4" />
                                    </button>

                                    <template x-teleport="body">
                                    <div x-show="open" x-cloak x-transition.opacity.duration.100ms
                                         @click.stop
                                         :style="`position: fixed; width: 200px; top: ${top}px; left: ${left}px;`"
                                         class="z-[60] rounded-[4px] border border-gray-200 bg-white py-1 shadow-theme-md dark:border-gray-700 dark:bg-gray-800">
                                        <button type="button"
                                                class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700"
                                                @click="open = false; $dispatch('open-modal', 'device-{{ $device->id }}')">
                                            <x-icon name="eye" class="h-3.5 w-3.5" /> Detail
                                        </button>

                                        @if($usable)
                                            <hr class="my-1 border-gray-100 dark:border-gray-700">

                                            @if($device->canBeWoken())
                                                <form method="POST" action="{{ route('agent.wake', $device) }}" data-modal-action>
                                                    @csrf
                                                    <button type="submit" class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700">
                                                        <x-icon name="sun" class="h-3.5 w-3.5" /> Wake
                                                    </button>
                                                </form>
                                            @endif

                                            <button type="button"
                                                    class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700"
                                                    @click="open = false; $dispatch('open-modal', 'power-agent-{{ $device->id }}')">
                                                <x-icon name="power" class="h-3.5 w-3.5" /> Power
                                            </button>

                                            <form method="POST" action="{{ route('agent.scan', $device) }}" data-modal-action>
                                                @csrf
                                                <button type="submit" class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700">
                                                    <x-icon name="search" class="h-3.5 w-3.5" /> Scan now
                                                </button>
                                            </form>

                                            @if($device->isOutdated() === true)
                                                <button type="button"
                                                        class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700"
                                                        @click="open = false; $dispatch('open-modal', 'confirm-update-agent-{{ $device->id }}')">
                                                    <x-icon name="install" class="h-3.5 w-3.5" /> Update agent
                                                </button>
                                            @endif

                                            @if($telemetry?->is_elevated === false)
                                                <button type="button"
                                                        class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700"
                                                        @click="open = false; $dispatch('open-modal', 'confirm-elevate-agent-{{ $device->id }}')">
                                                    <x-icon name="shield-plus" class="h-3.5 w-3.5" /> Make admin
                                                </button>
                                            @endif

                                            @php
                                                $remoteTools = $deviceStates[$device->id]['remote_tools'] ?? [];
                                            @endphp
                                            <div x-data="{ remoteOpen: false }">
                                                <button type="button"
                                                        class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700"
                                                        @click="remoteOpen = ! remoteOpen"
                                                        :aria-expanded="remoteOpen.toString()">
                                                    <x-icon name="remote" class="h-3.5 w-3.5" /> Remote
                                                    <span class="ml-auto text-gray-400" aria-hidden="true">›</span>
                                                </button>

                                                <div x-show="remoteOpen" x-cloak x-transition.opacity.duration.100ms class="ml-3 border-l border-gray-200 pl-1 dark:border-gray-600">
                                                    @foreach($remoteToolDefinitions as $toolKey => $remoteDefinition)
                                                        @php
                                                            $remoteInfo = $remoteTools[$toolKey] ?? ['state' => 'unknown', 'hint' => ''];
                                                            $stateDot = in_array($remoteInfo['state'], ['ready'], true)
                                                                ? 'bg-success-500'
                                                                : ($remoteInfo['state'] === 'unknown' ? 'bg-gray-300 dark:bg-gray-600' : 'bg-warning-500');
                                                            $stateText = [
                                                                'ready' => 'Ready',
                                                                'unknown' => 'Unscanned',
                                                                'missing' => 'Not found',
                                                                'unconfigured' => 'Setup needed',
                                                            ][$remoteInfo['state']] ?? 'Unscanned';
                                                        @endphp
                                                        <form method="POST" action="{{ route('agent.remote', $device) }}" data-modal-action @submit="remoteOpen = false">
                                                            @csrf
                                                            <input type="hidden" name="tool" value="{{ $toolKey }}">
                                                            <button type="submit" title="{{ $remoteInfo['hint'] }}"
                                                                    class="flex w-full items-center gap-2 px-2 py-1.5 text-theme-xs text-gray-700 hover:bg-gray-50 dark:text-gray-200 dark:hover:bg-gray-700">
                                                                <span class="h-1.5 w-1.5 shrink-0 rounded-full {{ $stateDot }}"></span>
                                                                <span class="flex-1 text-left">{{ $remoteDefinition['label'] }}</span>
                                                                <span class="shrink-0 text-theme-xs text-gray-400">{{ $stateText }}</span>
                                                            </button>
                                                        </form>
                                                    @endforeach
                                                </div>
                                            </div>

                                            <hr class="my-1 border-gray-100 dark:border-gray-700">

                                            @if($uninstallQueued)
                                                <span class="block px-3 py-1.5 text-theme-xs font-medium text-warning-600 dark:text-warning-400">Uninstall queued</span>
                                            @else
                                                <button type="button"
                                                        class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-error-600 hover:bg-error-50 dark:text-error-400 dark:hover:bg-error-500/10"
                                                        @click="open = false; $dispatch('open-modal', 'uninstall-agent-{{ $device->id }}')">
                                                    <x-icon name="trash" class="h-3.5 w-3.5" /> Uninstall agent
                                                </button>
                                            @endif

                                            <form method="POST" action="{{ route('agent.revoke', $device) }}" data-modal-action>
                                                @csrf
                                                <button type="submit" class="flex w-full items-center gap-2.5 px-3 py-1.5 text-theme-sm text-warning-600 hover:bg-warning-50 dark:text-warning-400 dark:hover:bg-warning-500/10">
                                                    <x-icon name="lock" class="h-3.5 w-3.5" /> Revoke (soft delete)
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="border-t border-gray-100 px-4 py-3 dark:border-gray-800">
            {{ $paginatedDevices->links('components.pagination') }}
        </div>
    @endif
</x-card>

{{-- Revoked devices --}}
<div class="mt-5">
    <x-card class="overflow-hidden">
        <h2 class="border-b border-gray-100 px-4 py-3 text-theme-sm font-semibold text-gray-900 dark:border-gray-800 dark:text-white">
            Revoked Devices
        </h2>
        @if($revokedDevices->isEmpty())
            <p class="px-4 py-5 text-theme-sm text-gray-400 dark:text-gray-500">No revoked devices.</p>
        @else
            <ul class="divide-y divide-gray-100 dark:divide-gray-800">
                @foreach($revokedDevices as $device)
                    <li data-revoked-device-card="{{ $device->id }}" class="flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                        <div class="flex min-w-0 items-center gap-2.5">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-error-50 text-error-600 dark:bg-error-500/20 dark:text-error-400">
                                <x-icon name="error" class="h-3.5 w-3.5" />
                            </span>
                            <div class="min-w-0">
                                <p class="break-words font-medium text-gray-900 dark:text-white">{{ $device->name }}</p>
                                <p class="break-all text-theme-xs text-gray-400 dark:text-gray-500">{{ $device->device_id ?? '—' }}</p>
                            </div>
                        </div>
                        <div class="flex items-center gap-3 text-theme-xs text-gray-400 dark:text-gray-500">
                            <span class="whitespace-nowrap">Last seen: {{ $device->last_used_at?->diffForHumans(['locale' => 'en']) ?? 'never' }}</span>
                            <x-badge variant="error" dot>revoked</x-badge>
                            <x-button type="button" variant="danger" size="sm" @click.stop="$dispatch('open-modal', 'delete-agent-{{ $device->id }}')">Delete</x-button>
                        </div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-card>
</div>

@include('agent.partials.fleet-modals')

@endsection
