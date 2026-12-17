@extends('layouts.app')

@section('title', $config['label'] . ' — Master Data')

@section('content')
@php
    $tabs = ['companies' => 'Companies', 'locations' => 'Locations', 'categories' => 'Categories', 'statuses' => 'Statuses'];
@endphp

<x-page-header :title="$config['label']" subtitle="Master Data">
    <x-slot:actions>
        <x-button variant="primary" size="sm" :href="route('master.create', $type)">+ Add</x-button>
    </x-slot:actions>
</x-page-header>

{{-- ME-style horizontal tab bar — matches the .ec-tab language from the top module bar --}}
<div class="ec-page-tabs mb-0" x-data="masterTabs('{{ $type }}')">
    <div class="flex items-center gap-0 border-b border-[#E3E4E9] dark:border-[#344054] overflow-x-auto">
        @foreach($tabs as $key => $label)
            <a href="{{ route('master.index', $key) }}"
               @click.prevent="go('{{ $key }}')"
               {{-- Only Alpine owns is-active. A server-side is-active here is
                    merged into, not replaced by, the :class binding, so the
                    first tab stayed underlined forever. --}}
               :class="current === '{{ $key }}' ? 'ec-page-tab is-active' : 'ec-page-tab'"
               class="ec-page-tab">
                {{ $label }}
            </a>
        @endforeach
        <span x-show="loading" x-cloak class="ml-3 text-[12px] text-[#98A2B3]">Loading…</span>
    </div>
</div>

<x-card>
    <div x-ref="panel">@include('master._panel')</div>
</x-card>
@endsection

@push('scripts')
<script>
    // The four master lists are the same table with a different model. Fetching
    // the panel fragment keeps the page, the scroll position and the search box
    // alive, which is what "no redirect, no loading screen" means in practice.
    document.addEventListener('alpine:init', () => {
        Alpine.data('masterTabs', (initial) => ({
            current: initial,
            loading: false,

            async go(key) {
                if (key === this.current) {
                    return;
                }

                this.loading = true;

                try {
                    const response = await fetch(route('master.index', key), {
                        headers: { 'X-Master-Fragment': '1' },
                        credentials: 'same-origin',
                    });

                    if (!response.ok) {
                        throw new Error('Failed to load ' + key);
                    }

                    const panel = this.$refs.panel;
                    panel.innerHTML = await response.text();

                    // The fragment carries its own Alpine nodes (delete dialogs),
                    // and innerHTML does not initialise them.
                    Alpine.initTree(panel);
                    window.initLiveFilters?.(panel);

                    this.current = key;
                    window.history.replaceState(null, '', route('master.index', key));
                } catch (error) {
                    window.showToast?.(error.message || 'Could not switch tab.', 'error');
                } finally {
                    this.loading = false;
                }
            },
        }));
    });

    // route() helper, because the tabs are the only place in this view that
    // needs a URL outside Blade.
    function route(name, key) {
        const map = {
            'companies': @json(route('master.index', 'companies')),
            'locations': @json(route('master.index', 'locations')),
            'categories': @json(route('master.index', 'categories')),
            'statuses': @json(route('master.index', 'statuses')),
        };

        return map[key] || @json(route('master.index', $type));
    }
</script>
@endpush