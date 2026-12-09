{{--
    Every dialog the fleet rows open. The action buttons only dispatch
    `open-modal` events with these ids, so a missing modal is a dead button -
    which is exactly what happened when the fleet page was redesigned: Detail,
    Power, Update, Elevate, Uninstall and Delete all pointed at nothing.

    Kept outside the scrolling table on purpose: a dialog anchored inside an
    overflow container gets clipped by it.
--}}

{{-- Per-device dialogs for the devices on this page --}}
@foreach($paginatedDevices as $device)
    @php
        $telemetry = $device->telemetry;
        $fp = $device->fingerprint;
        $state = $deviceStates[$device->id] ?? ['status' => 'revoked', 'reason' => null];
        $rows = $rowsByDevice[$device->id] ?? [];
        $raw = $rawByDevice[$device->id] ?? [];
        $printers = $printersByFingerprint[$fp?->id] ?? collect();
        $deviceFindings = $findingsByToken[$device->id] ?? [];
        $audit = $telemetry?->asset_id ? ($latestAudits[$device->id] ?? null) : null;
        $usable = $device->isUsable();
        $uninstallQueued = $pendingUninstalls->has($device->id)
            || ($activeOperations->get($device->id)?->command === 'uninstall');
    @endphp

    {{-- Detail --}}
    <x-modal id="device-{{ $device->id }}" title="{{ $device->name }}" maxWidth="full">
        <div class="space-y-3 text-theme-xs">
            <div class="flex flex-wrap items-center gap-2">
                @if($state['status'] === 'online')
                    <x-badge variant="success">online</x-badge>
                @elseif($state['status'] === 'service')
                    <x-badge variant="brand">service</x-badge>
                @elseif($state['status'] === 'revoked')
                    <x-badge variant="error">revoked</x-badge>
                @elseif($state['status'] === 'never scanned')
                    <x-badge variant="gray">never scanned</x-badge>
                @else
                    <x-badge variant="warning">{{ $state['status'] }}</x-badge>
                @endif
                <x-badge variant="gray">agent {{ $device->agent_version ?? '—' }}</x-badge>
                @if($telemetry?->is_elevated === true)
                    <x-badge variant="success">elevated</x-badge>
                @elseif($telemetry?->is_elevated === false)
                    <x-badge variant="warning">not elevated</x-badge>
                @endif
                @if($telemetry?->reported_at)
                    <span class="text-theme-xs text-gray-500 dark:text-gray-400">last report {{ $telemetry->reported_at->diffForHumans(['locale' => 'en']) }}</span>
                @endif
            </div>

            @if($state['reason'])
                <p class="rounded-[4px] border border-warning-200 bg-warning-50 px-3 py-2 text-theme-sm text-warning-700 dark:border-warning-500/20 dark:bg-warning-500/10 dark:text-warning-400">
                    {{ $state['reason'] }}
                </p>
            @endif

            @if($deviceFindings !== [])
                <div class="rounded-[4px] border border-error-200 bg-error-50/60 px-3 py-2.5 dark:border-error-500/20 dark:bg-error-500/10">
                    <p class="mb-1.5 text-theme-xs font-bold uppercase tracking-wide text-error-600 dark:text-error-400">Security findings</p>
                    <ul class="flex flex-wrap gap-1.5">
                        @foreach($deviceFindings as $finding)
                            <li>
                                <x-badge variant="{{ ($finding['severity'] ?? '') === 'danger' ? 'error' : 'warning' }}" size="xs">{{ $finding['label'] }}</x-badge>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            @foreach($rows as $section => $fields)
                @if(collect($fields)->filter(fn ($v) => $v !== null && $v !== '')->isNotEmpty())
                    <section>
                        <h3 class="mb-1 border-b border-gray-100 pb-0.5 text-[10px] font-bold uppercase tracking-wide text-gray-500 dark:border-gray-800 dark:text-gray-400">{{ $section }}</h3>
                        <dl class="grid grid-cols-1 gap-x-6 gap-y-1 sm:grid-cols-2 xl:grid-cols-3">
                            @foreach($fields as $label => $value)
                                @if($value !== null && $value !== '')
                                    <div class="flex min-w-0 justify-between gap-4 border-b border-dashed border-gray-100 py-0.5 dark:border-gray-800">
                                        <dt class="shrink-0 text-gray-500 dark:text-gray-400">{{ $label }}</dt>
                                        <dd class="min-w-0 break-words text-right font-medium text-gray-800 dark:text-gray-200">{{ is_array($value) ? implode(', ', $value) : $value }}</dd>
                                    </div>
                                @endif
                            @endforeach
                        </dl>
                    </section>
                @endif
            @endforeach

            @if($audit)
                <section>
                    <h3 class="mb-1 border-b border-gray-100 pb-0.5 text-[10px] font-bold uppercase tracking-wide text-gray-500 dark:border-gray-800 dark:text-gray-400">Last audit</h3>
                    <p class="text-gray-700 dark:text-gray-300">
                        {{ $audit->result ?? '—' }}
                        @if($audit->audit_date)
                            · {{ \Illuminate\Support\Carbon::parse($audit->audit_date)->format('d M Y') }}
                        @endif
                    </p>
                </section>
            @endif

            @if($printers->isNotEmpty())
                <section>
                    <h3 class="mb-1 border-b border-gray-100 pb-0.5 text-[10px] font-bold uppercase tracking-wide text-gray-500 dark:border-gray-800 dark:text-gray-400">Printers</h3>
                    <ul class="list-inside list-disc text-gray-700 dark:text-gray-300">
                        @foreach($printers as $printer)
                            <li>{{ $printer->name }}@if($printer->is_offline) <span class="text-theme-xs text-warning-600">(offline)</span>@endif</li>
                        @endforeach
                    </ul>
                </section>
            @endif

            @if(($raw['telemetry'] ?? null) || ($raw['fingerprint'] ?? null))
                <details class="rounded-[4px] border border-gray-200 dark:border-gray-700">
                    <summary class="cursor-pointer px-3 py-2 text-theme-sm font-semibold text-gray-700 dark:text-gray-200">Raw agent report</summary>
                    <div class="space-y-3 border-t border-gray-200 p-3 dark:border-gray-700">
                        @if($raw['telemetry'] ?? null)
                            <div>
                                <p class="mb-1 text-theme-xs font-bold uppercase tracking-wide text-gray-400">Telemetry</p>
                                <pre class="max-h-40 overflow-auto rounded bg-gray-50 p-2 text-[11px] leading-relaxed dark:bg-gray-900">{{ $raw['telemetry'] }}</pre>
                            </div>
                        @endif
                        @if($raw['fingerprint'] ?? null)
                            <div>
                                <p class="mb-1 text-theme-xs font-bold uppercase tracking-wide text-gray-400">Fingerprint</p>
                                <pre class="max-h-40 overflow-auto rounded bg-gray-50 p-2 text-[11px] leading-relaxed dark:bg-gray-900">{{ $raw['fingerprint'] }}</pre>
                            </div>
                        @endif
                    </div>
                </details>
            @endif
        </div>

        <x-slot:footer>
            <x-button type="button" variant="secondary" @click="$dispatch('close-modal', 'device-{{ $device->id }}')">Close</x-button>
            @if($fp)
                <x-button variant="primary" :href="route('agent.fingerprint', $device)">Full inventory</x-button>
            @endif
        </x-slot:footer>
    </x-modal>

    @if($usable)
        {{-- Power --}}
        <x-modal id="power-agent-{{ $device->id }}" title="Power action - {{ $device->name }}" maxWidth="md">
            <form method="POST" action="{{ route('agent.power', $device) }}" data-modal-action data-close-modal="power-agent-{{ $device->id }}" class="space-y-4">
                @csrf
                <p class="text-theme-sm text-gray-600 dark:text-gray-300">The agent on this device runs the action. A device that is offline cannot be reached.</p>
                <div class="space-y-2">
                    @foreach(['restart' => 'Restart', 'shutdown' => 'Shut down', 'logoff' => 'Sign out'] as $value => $label)
                        <label class="flex cursor-pointer items-center gap-2.5 rounded-[4px] border border-gray-200 px-3 py-2 hover:bg-gray-50 dark:border-gray-700 dark:hover:bg-gray-800">
                            <input type="radio" name="action" value="{{ $value }}" @checked($value === 'restart') class="h-4 w-4 accent-brand-600">
                            <span class="text-theme-sm text-gray-800 dark:text-gray-200">{{ $label }}</span>
                        </label>
                    @endforeach
                </div>
                <div>
                    <label for="delay-{{ $device->id }}" class="mb-1 block text-theme-xs font-bold text-gray-600 dark:text-gray-300">Delay (seconds, optional)</label>
                    <input id="delay-{{ $device->id }}" type="number" name="delay_seconds" min="0" max="3600" value="0"
                           class="w-full rounded-[4px] border border-[#D5D7DD] bg-white px-3 py-2 text-theme-sm dark:border-[#475467] dark:bg-[#182230] dark:text-white">
                </div>
                <div class="flex justify-end gap-2 pt-1">
                    <x-button type="button" variant="secondary" @click="$dispatch('close-modal', 'power-agent-{{ $device->id }}')">Cancel</x-button>
                    <x-button type="submit" variant="danger">Run action</x-button>
                </div>
            </form>
        </x-modal>

        {{-- Update agent --}}
        <x-modal id="confirm-update-agent-{{ $device->id }}" title="Update agent - {{ $device->name }}" maxWidth="md">
            <form method="POST" action="{{ route('agent.updateOne', $device) }}" data-modal-action data-close-modal="confirm-update-agent-{{ $device->id }}" class="space-y-4">
                @csrf
                <p class="text-theme-sm text-gray-600 dark:text-gray-300">The agent will download and install the current release, then restart itself. Telemetry may pause for a minute.</p>
                <div class="flex justify-end gap-2">
                    <x-button type="button" variant="secondary" @click="$dispatch('close-modal', 'confirm-update-agent-{{ $device->id }}')">Cancel</x-button>
                    <x-button type="submit" variant="primary">Update agent</x-button>
                </div>
            </form>
        </x-modal>

        {{-- Elevate --}}
        <x-modal id="confirm-elevate-agent-{{ $device->id }}" title="Make admin - {{ $device->name }}" maxWidth="md">
            <form method="POST" action="{{ route('agent.elevate', $device) }}" data-modal-action data-close-modal="confirm-elevate-agent-{{ $device->id }}" class="space-y-4">
                @csrf
                <p class="text-theme-sm text-gray-600 dark:text-gray-300">The agent restarts with administrator rights so it can read every sensor and run elevated commands.</p>
                <div class="flex justify-end gap-2">
                    <x-button type="button" variant="secondary" @click="$dispatch('close-modal', 'confirm-elevate-agent-{{ $device->id }}')">Cancel</x-button>
                    <x-button type="submit" variant="primary">Request admin</x-button>
                </div>
            </form>
        </x-modal>

        {{-- Uninstall: only while none is already queued for this device, or
             the page would offer a second uninstall next to the "queued" note. --}}
        @if(! $uninstallQueued)
        <x-modal id="uninstall-agent-{{ $device->id }}" title="Uninstall agent - {{ $device->name }}" maxWidth="md">
            <form method="POST" action="{{ route('agent.uninstall', $device) }}" data-modal-action data-close-modal="uninstall-agent-{{ $device->id }}" class="space-y-4">
                @csrf
                <div class="rounded-[4px] border border-error-200 bg-error-50/60 px-3 py-2.5 text-theme-sm text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400">
                    <p class="font-semibold">Remove the agent from {{ $device->name }}?</p>
                    <p class="mt-1">The agent deletes its autostart entry and stops reporting. This cannot be undone without reinstalling it on the device.</p>
                </div>
                <div class="flex justify-end gap-2">
                    <x-button type="button" variant="secondary" @click="$dispatch('close-modal', 'uninstall-agent-{{ $device->id }}')">Cancel</x-button>
                    <x-button type="submit" variant="danger">Uninstall agent</x-button>
                </div>
            </form>
        </x-modal>
        @endif
    @endif
@endforeach

{{-- Delete device: only the devices on this page plus the revoked list, so a
     device on page 2 does not leak its name into page 1's markup. --}}
@foreach($paginatedDevices->getCollection()->concat($revokedDevices) as $device)
    <x-modal id="delete-agent-{{ $device->id }}" title="Delete device - {{ $device->name }}" maxWidth="md">
        <form method="POST" action="{{ route('agent.destroy', $device) }}" data-modal-action data-close-modal="delete-agent-{{ $device->id }}" class="space-y-4">
            @csrf
            <div class="rounded-[4px] border border-error-200 bg-error-50/60 px-3 py-2.5 text-theme-sm text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-400">
                <p class="font-semibold">Delete this device and its command history?</p>
                <p class="mt-1">The token is removed from the fleet. This cannot be undone.</p>
            </div>
            <div class="flex justify-end gap-2">
                <x-button type="button" variant="secondary" @click="$dispatch('close-modal', 'delete-agent-{{ $device->id }}')">Cancel</x-button>
                <x-button type="submit" variant="danger">Delete device</x-button>
            </div>
        </form>
    </x-modal>
@endforeach
