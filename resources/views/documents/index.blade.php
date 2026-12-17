@extends('layouts.app')

@section('title', 'Documents')

@section('content')
<x-page-header title="Documents" subtitle="FAT, BAST, perbaikan, penghapusan, dan jual beli — semua dokumen yang digenerate dari template.">
    <x-slot:actions>
        <div class="flex flex-wrap gap-2">
            @if($canGenerate)
                <x-button type="button" variant="primary" size="sm" @click="$dispatch('open-modal', 'create-document-modal')">Create Document</x-button>
            @endif
            <x-button variant="secondary" size="sm" :href="route('templates.index')">Templates</x-button>
            <span class="inline-flex items-center rounded-lg border border-gray-200 bg-white px-3 text-theme-xs font-semibold text-gray-600 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">{{ number_format($totalDocuments) }} created</span>
        </div>
    </x-slot:actions>
</x-page-header>

@if($canGenerate)
    <x-modal id="create-document-modal" title="Create document" maxWidth="lg">
        <div class="grid gap-4 md:grid-cols-2">
            <section class="flex flex-col gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                <div>
                    <h2 class="text-theme-sm font-semibold text-gray-800 dark:text-white">Blank document</h2>
                    <p class="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">Enter asset, recipient, and handover details manually.</p>
                </div>
                <x-button variant="primary" size="sm" :href="route('documents.generate.blank')">Create blank document</x-button>
            </section>

            <section class="flex flex-col gap-3 rounded-xl border border-gray-200 p-4 dark:border-gray-700">
                <div>
                    <h2 class="text-theme-sm font-semibold text-gray-800 dark:text-white">Use an existing asset</h2>
                    <p class="mt-1 text-theme-xs text-gray-500 dark:text-gray-400">Asset details will be prefilled from the register.</p>
                </div>
                @if($assets->isNotEmpty())
                    <form method="GET" action="{{ route('documents.create-new') }}" class="mt-auto space-y-3">
                        <div>
                            <label for="document-asset" class="mb-1.5 block text-theme-xs font-medium text-gray-700 dark:text-gray-300">Asset</label>
                            <x-select id="document-asset" name="asset_id" required>
                                <option value="">Select an asset</option>
                                @foreach($assets as $assetOption)
                                    <option value="{{ $assetOption->asset_id }}">{{ $assetOption->asset_id }} · {{ trim(($assetOption->brand ?? '').' '.($assetOption->model ?? '')) }}</option>
                                @endforeach
                            </x-select>
                        </div>
                        <x-button type="submit" variant="primary">Continue</x-button>
                    </form>
                @else
                    <p class="mt-auto text-theme-xs text-gray-500 dark:text-gray-400">No assets are available yet.</p>
                @endif
            </section>
        </div>
    </x-modal>
@endif

{{--
    The Documents tab on an asset answers "what does this one asset have?".
    This answers the other half: which documents exist at all. Without it the
    only route to a document was a direct link, so anything that left the browser
    tab was effectively gone from the UI - and "show me every BAST issued this
    quarter" had no answer.
--}}
<form method="GET" action="/documents" class="mb-6 flex flex-wrap items-end gap-3">
    <div class="flex-1 min-w-[220px]">
        <label for="q" class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">Search</label>
        <x-input type="text" id="q" name="q" :value="$search" placeholder="Document number, title or asset ID" />
    </div>

    <div class="min-w-[150px]">
        <label for="type" class="mb-1.5 block text-[12px] font-bold text-[#17181C] dark:text-gray-200">Type</label>
        <x-select id="type" name="type">
            <option value="">All types</option>
            @foreach($types as $available)
                <option value="{{ $available }}" {{ (string) $type === $available ? 'selected' : '' }}>
                    {{ $available }}{{ ($label = config('documents.labels.'.$available)) ? ' — '.$label : '' }}
                </option>
            @endforeach
        </x-select>
    </div>

    <div class="flex items-center gap-2">
        <x-button type="submit" variant="primary" size="sm">Filter</x-button>
        @if($search !== '' || $type)
            <a href="/documents" class="inline-flex items-center rounded-[4px] px-3 py-1.5 text-[12px] font-semibold text-[#5A5F6B] transition hover:text-[#17181C] dark:text-gray-400">Clear</a>
        @endif
    </div>
</form>

<x-card>
    @if($documents->count() > 0)
        <div class="overflow-x-auto">
            <x-table :headers="['Number', 'Type', 'Title', 'Asset', 'Penyerah', 'Penerima', 'Generated', 'By', '']">
                @foreach($documents as $document)
                    <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-white/5">
                        <td class="py-3 px-4">
                            {{-- The number opens the document in place. It used to
                                 navigate to a page whose only content was a
                                 browser-embedded PDF with its own download toolbar,
                                 which read as a file being downloaded rather than a
                                 record being reviewed. --}}
                            <x-document-preview :document="$document">
                                <button type="button" class="text-theme-sm font-medium text-brand-500 hover:text-brand-600">
                                    {{ $document->document_number }}
                                </button>
                            </x-document-preview>
                        </td>
                        <td class="py-3 px-4">
                            <x-badge variant="brand">{{ $document->document_type }}</x-badge>
                        </td>
                        <td class="py-3 px-4 text-theme-sm text-gray-600 dark:text-gray-400">{{ $document->title }}</td>
                        <td class="py-3 px-4 text-theme-sm">
                            @if($document->asset)
                                <a href="{{ route('assets.show', $document->asset) }}" class="text-brand-500 hover:text-brand-600">
                                    {{ $document->asset->asset_id }}
                                </a>
                            @else
                                <span class="text-gray-400">—</span>
                            @endif
                        </td>
                        <td class="py-3 px-4 text-theme-sm text-gray-600 dark:text-gray-400">
                            {{ $document->payload['parties']['sender']['name'] ?? '—' }}
                        </td>
                        <td class="py-3 px-4 text-theme-sm text-gray-600 dark:text-gray-400">
                            {{ $document->payload['parties']['receiver']['name'] ?? '—' }}
                        </td>
                        <td class="py-3 px-4 text-theme-sm text-gray-600 dark:text-gray-400">
                            {{ $document->generated_date?->format('d M Y') }}
                        </td>
                        <td class="py-3 px-4 text-theme-sm text-gray-600 dark:text-gray-400">
                            {{ $document->generator?->name ?? '—' }}
                        </td>
                        <td class="py-3 px-4 text-right">
                            <a href="{{ route('documents.download', $document) }}" class="text-theme-sm font-medium text-gray-600 hover:text-gray-900 dark:text-gray-300">
                                Download
                            </a>
                        </td>
                    </tr>
                @endforeach
            </x-table>
        </div>

        <div class="mt-4">
            {{ $documents->links('components.pagination') }}
        </div>
    @else
        {{-- An empty list means no documents match the current filters. --}}
        <div class="py-8 text-center">
            <p class="text-theme-sm text-gray-400">
                {{ ($search !== '' || $type) ? 'No documents match this filter.' : 'No documents yet.' }}
            </p>
            @unless($search !== '' || $type)
                <p class="mt-1 text-theme-xs text-gray-400">Create a blank document or open an asset and choose its Documents tab. Generated records will remain listed here.</p>
            @endunless
        </div>
    @endif
</x-card>
@endsection