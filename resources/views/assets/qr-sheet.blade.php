@extends('layouts.app')

@section('title', 'QR Labels')

@section('content')
{{--
    A run of labels, printable in one pass.

    Generating one code at a time means visiting every asset and opening every
    print dialog, which is how labels end up never being applied at all. This
    answers the question an operator actually has - "give me labels for the
    laptops in this branch" - and prints them in one go.

    The furniture is hidden from print on purpose: a sidebar and a header are
    noise on a sheet that gets cut up and stuck on laptops, and they push the
    grid onto a second sheet of paper for no reason.

    Every visual rule below is scoped to `.asset-qr-page`. Nothing here is a
    shared component style, so the dashboard, the asset pages and the modules
    that reuse `x-card` or `x-asset-label` keep the look they already have.
--}}
<div class="asset-qr-page">
    <div class="no-print">
        <x-page-header title="QR Labels" subtitle="Printable asset labels · MITO GROUP ASSETS. Each code opens the asset page when scanned.">
            <x-slot:actions>
                <x-button type="button" variant="primary" size="sm" id="custom-qr-open">
                    <x-icon name="plus" class="h-4 w-4" />
                    Generate QR
                </x-button>
                <x-button type="button" variant="secondary" size="sm" id="asset-lookup-open">
                    <x-icon name="search" class="h-4 w-4" />
                    Find asset
                </x-button>
            </x-slot:actions>
        </x-page-header>

        <section class="qr-panel qr-print-guide" role="note" aria-labelledby="qr-print-guide-title">
            <ol class="qr-print-steps">
                <li class="qr-print-step">
                    <span class="qr-print-step-icon" aria-hidden="true"><x-icon name="documents.index" class="h-5 w-5" /></span>
                    <div>
                        <p class="qr-print-step-number">Step 1</p>
                        <h3 class="qr-print-step-title">Choose the paper</h3>
                        <p class="qr-print-step-text">Use <strong>{{ config('assets.label.page_size', 'A4') }}</strong> paper with <strong>{{ config('assets.label.page_margin_mm', 10) }} mm</strong> margins. Adhesive label paper works best.</p>
                    </div>
                </li>
                <li class="qr-print-step">
                    <span class="qr-print-step-icon" aria-hidden="true"><x-icon name="settings" class="h-5 w-5" /></span>
                    <div>
                        <p class="qr-print-step-number">Step 2</p>
                        <h3 class="qr-print-step-title">Set print scale</h3>
                        <p class="qr-print-step-text">Choose <strong>100%</strong> scale and turn off <strong>Fit to page</strong>.</p>
                    </div>
                </li>
                <li class="qr-print-step">
                    <span class="qr-print-step-icon" aria-hidden="true"><x-icon name="assets.qr.sheet" class="h-5 w-5" /></span>
                    <div>
                        <p class="qr-print-step-number">Step 3</p>
                        <h3 class="qr-print-step-title">Check label size</h3>
                        <p class="qr-print-step-text">Each label is <strong>{{ config('assets.label.width_mm', 90) }} × {{ config('assets.label.height_mm', 30) }} mm</strong>, with {{ config('assets.label.gap_mm', 4) }} mm between labels.</p>
                    </div>
                </li>
                <li class="qr-print-step">
                    <span class="qr-print-step-icon" aria-hidden="true"><x-icon name="check" class="h-5 w-5" /></span>
                    <div>
                        <p class="qr-print-step-number">Step 4</p>
                        <h3 class="qr-print-step-title">Test alignment</h3>
                        <p class="qr-print-step-text">Print one sheet first and check the label alignment before printing more.</p>
                    </div>
                </li>
            </ol>
        </section>

        <div id="asset-lookup-modal" class="no-print fixed inset-0 z-[100000] {{ $errors->has('code') ? 'flex' : 'hidden' }} items-center justify-center bg-gray-950/60 p-4" role="presentation">
            <section class="w-full max-w-lg rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-gray-700 dark:bg-gray-900" role="dialog" aria-modal="true" aria-labelledby="asset-lookup-title" aria-describedby="asset-lookup-description">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                            <x-icon name="search" class="h-5 w-5" />
                        </span>
                        <div>
                            <h2 id="asset-lookup-title" class="text-lg font-semibold text-gray-900 dark:text-white">Scan or find an asset</h2>
                            <p id="asset-lookup-description" class="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">Scan a barcode or QR label, or enter an asset ID, serial number, or hostname.</p>
                        </div>
                    </div>
                    <button id="asset-lookup-close" type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10" aria-label="Close asset lookup" title="Close">
                        <x-icon name="close" class="h-5 w-5" />
                    </button>
                </div>
                <form id="asset-lookup-form" method="POST" action="{{ route('barcode.resolve') }}" class="mt-6 flex flex-col gap-4">
                    @csrf
                    <label for="qr-scan-code" class="text-sm font-medium text-gray-700 dark:text-gray-300">Scan or enter asset code</label>
                    <input type="text" id="qr-scan-code" name="code" value="{{ old('code') }}" required
                           placeholder="Scan or enter asset code"
                           class="qr-input qr-mono w-full">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p id="asset-lookup-error" class="qr-error {{ $errors->has('code') ? '' : 'hidden' }}" role="alert">
                            @error('code'){{ $message }}@enderror
                        </p>
                        <x-button type="submit" variant="primary">
                            <x-icon name="search" class="h-4 w-4" />
                            Find asset
                        </x-button>
                    </div>
                </form>
            </section>
        </div>

        <div id="custom-qr-create-modal" class="no-print fixed inset-0 z-[100000] hidden items-center justify-center bg-gray-950/60 p-4" role="presentation">
            <section class="w-full max-w-lg rounded-2xl border border-gray-200 bg-white p-6 shadow-2xl dark:border-gray-700 dark:bg-gray-900" role="dialog" aria-modal="true" aria-labelledby="custom-qr-create-title" aria-describedby="custom-qr-create-description">
                <div class="flex items-start justify-between gap-4">
                    <div class="flex items-start gap-3">
                        <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-xl bg-brand-50 text-brand-600 dark:bg-brand-500/10 dark:text-brand-300">
                            <x-icon name="assets.qr.sheet" class="h-5 w-5" />
                        </span>
                        <div>
                            <h2 id="custom-qr-create-title" class="text-lg font-semibold text-gray-900 dark:text-white">Create a QR code</h2>
                            <p id="custom-qr-create-description" class="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">Paste a link or type text. The generated code carries the MITO logo.</p>
                        </div>
                    </div>
                    <button id="custom-qr-create-close" type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10" aria-label="Close QR generator" title="Close">
                        <x-icon name="close" class="h-5 w-5" />
                    </button>
                </div>
                <form id="custom-qr-form" method="POST" action="{{ route('assets.qr.custom') }}" class="mt-6 flex flex-col gap-4" data-no-busy>
                    @csrf
                    <label for="qr-content" class="text-sm font-medium text-gray-700 dark:text-gray-300">Text or URL</label>
                    <textarea id="qr-content" name="content" rows="4" maxlength="500" required
                              placeholder="Paste a link or type text to encode"
                              class="qr-input qr-textarea w-full rounded-[10px] border border-gray-300 bg-white px-3 py-2 text-[13px] text-gray-900 placeholder:text-gray-400 focus:border-brand-500 focus:outline-none dark:border-gray-600 dark:bg-gray-800 dark:text-white"></textarea>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="qr-hint">Up to 500 characters.</p>
                        <x-button type="submit" variant="primary">
                            <x-icon name="assets.qr.sheet" class="h-4 w-4" />
                            Generate QR
                        </x-button>
                    </div>
                    <p id="custom-qr-error" class="qr-error hidden" role="alert"></p>
                </form>
            </section>
        </div>

        <div id="custom-qr-loading" class="no-print fixed inset-0 z-[100001] hidden items-center justify-center bg-gray-950/60 p-4" role="dialog" aria-modal="true" aria-labelledby="custom-qr-loading-title" aria-live="polite">
            <section class="flex w-full max-w-sm flex-col items-center rounded-xl bg-white p-8 text-center shadow-xl dark:bg-gray-900">
                <div class="h-11 w-11 animate-spin rounded-full border-4 border-brand-500 border-t-transparent" aria-hidden="true"></div>
                <h2 id="custom-qr-loading-title" class="mt-5 text-lg font-semibold text-gray-900 dark:text-white">Generating QR code</h2>
                <p class="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">This should only take a moment.</p>
            </section>
        </div>

        <div id="custom-qr-modal" class="no-print fixed inset-0 z-[100000] hidden items-center justify-center bg-gray-950/60 p-4" role="presentation">
            <section class="w-full max-w-md rounded-xl bg-white p-5 shadow-xl dark:bg-gray-900" role="dialog" aria-modal="true" aria-labelledby="custom-qr-modal-title">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <h2 id="custom-qr-modal-title" class="text-lg font-semibold text-gray-900 dark:text-white">Your QR code</h2>
                        <p class="mt-1 text-theme-sm text-gray-500 dark:text-gray-400">Scan it or download the SVG.</p>
                    </div>
                    <button id="custom-qr-close" type="button" class="flex h-9 w-9 shrink-0 items-center justify-center rounded-lg text-gray-500 hover:bg-gray-100 dark:text-gray-300 dark:hover:bg-white/10" aria-label="Close QR preview" title="Close">
                        <x-icon name="close" class="h-5 w-5" />
                    </button>
                </div>
                <div class="mt-5 flex justify-center rounded-lg border border-gray-200 bg-white p-4 dark:border-gray-700">
                    <img id="custom-qr-preview" class="h-auto w-full max-w-72" alt="Generated QR code with MITO logo">
                </div>
                <div class="mt-5 flex justify-end gap-2">
                    <x-button id="custom-qr-download" variant="secondary" href="#" download="mito-custom-qr.svg">Download SVG</x-button>
                    <x-button type="button" variant="primary" id="custom-qr-done">Done</x-button>
                </div>
            </section>
        </div>

        {{-- Filters are one wide bar rather than a card: the fields line up in a
             single row and the whole strip scrolls horizontally on small
             screens instead of stacking into five boxes. --}}
        <section class="qr-bar qr-filter-bar" aria-label="Filter labels">
            <form method="GET" action="/assets/qr" class="qr-bar-form">
                <div class="qr-field">
                    <label for="search">Search</label>
                    <input type="text" id="search" name="search" value="{{ request('search') }}" placeholder="Asset ID, serial, hostname, model" class="qr-input">
                </div>
                <div class="qr-field">
                    <label for="company">Company</label>
                    <select id="company" name="company" class="qr-select">
                        <option value="">All</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->id }}" {{ (string) request('company') === (string) $company->id ? 'selected' : '' }}>{{ $company->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="qr-field">
                    <label for="category">Category</label>
                    <select id="category" name="category" class="qr-select">
                        <option value="">All</option>
                        @foreach($categories as $category)
                            <option value="{{ $category->id }}" {{ (string) request('category') === (string) $category->id ? 'selected' : '' }}>{{ $category->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="qr-field">
                    <label for="location">Location</label>
                    <select id="location" name="location" class="qr-select">
                        <option value="">All</option>
                        @foreach($locations as $location)
                            <option value="{{ $location->id }}" {{ (string) request('location') === (string) $location->id ? 'selected' : '' }}>{{ $location->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="qr-field">
                    <label for="status">Status</label>
                    <select id="status" name="status" class="qr-select">
                        <option value="">All</option>
                        @foreach($statuses as $status)
                            <option value="{{ $status->id }}" {{ (string) request('status') === (string) $status->id ? 'selected' : '' }}>{{ $status->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="qr-bar-actions">
                    <x-button type="submit" variant="primary">Apply</x-button>
                    <a href="/assets/qr" class="qr-clear">Clear</a>
                </div>
            </form>
        </section>

        <section class="qr-bar qr-history" aria-labelledby="qr-history-title">
            <div class="qr-bar-head">
                <h2 id="qr-history-title" class="qr-panel-title">Generated QR history</h2>
                <span class="qr-counter" id="qr-history-count">{{ $qrHistory->total() }}</span>
            </div>
            <div class="qr-table-wrap">
                <table class="qr-table">
                    <thead>
                        <tr>
                            <th>Content</th>
                            <th>Created</th>
                            <th class="qr-ta-right">Download</th>
                        </tr>
                    </thead>
                    <tbody id="custom-qr-history">
                        @forelse($qrHistory as $history)
                            <tr data-history-id="{{ $history->id }}">
                                <td class="qr-cell-content" title="{{ $history->content }}">{{ $history->content }}</td>
                                <td class="qr-cell-date">{{ $history->created_at->format('Y-m-d H:i') }}</td>
                                <td class="qr-ta-right"><a href="{{ route('assets.qr.history.download', $history) }}" class="qr-link">Download SVG</a></td>
                            </tr>
                        @empty
                            <tr data-history-empty>
                                <td colspan="3" class="qr-cell-empty">Generated QR codes will appear here.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if($qrHistory->hasPages())
                <div class="qr-table-foot">{{ $qrHistory->links() }}</div>
            @endif
        </section>

        <p class="qr-summary">
            {{ $assets->total() }} {{ Str::plural('label', $assets->total()) }} &middot; showing {{ $assets->firstItem() }}&ndash;{{ $assets->lastItem() }}
            @if($assets->total() > config('assets.qr.sheet_size'))
                &middot; printed {{ config('assets.qr.sheet_size') }} at a time to keep the page quick and easy to handle
            @endif
        </p>

        {{-- A label printed from a machine whose base URL is still localhost encodes a
             dead address onto a sticker. The mistake is invisible until someone scans
             it days later, so it is shouted about here, before the print button. --}}
        @php($qrBase = rtrim((string) config('assets.qr.base_url'), '/'))
        @if($qrBase === '' || str_contains($qrBase, 'localhost') || str_contains($qrBase, '127.0.0.1'))
            <div class="qr-warning">
                <x-icon name="warning" class="mt-0.5 h-[18px] w-[18px] shrink-0" />
                <span>These labels would encode <code class="qr-code">{{ $qrBase ?: 'a relative URL' }}</code> — a phone that scans them cannot open that. Set <code class="qr-code">ASSET_QR_BASE_URL</code> to the address your fleet can reach before printing.</span>
            </div>
        @endif

    </div>

    {{-- Bulk actions stay a strip, not a card, so the eye goes straight from it
         into the labels it applies to. --}}
    <div class="qr-bulkbar no-print">
        <form id="bulk-label-form" method="GET" action="{{ route('assets.qr.print') }}" class="qr-bulkbar-form">
            @foreach(['search', 'company', 'category', 'location', 'status'] as $filter)
                <input type="hidden" name="{{ $filter }}" value="{{ request($filter) }}">
            @endforeach
            <label class="qr-bulkbar-check">
                <input type="checkbox" id="label-select-all" class="qr-checkbox">
                <span>Select all</span>
            </label>
            <span id="label-selection-count" class="qr-bulkbar-count">0 selected</span>
            <span class="qr-bulkbar-spacer"></span>
            <x-button type="submit" variant="primary" size="sm">Print selected</x-button>
            <x-button type="submit" variant="secondary" size="sm" formaction="{{ route('assets.qr.pdf') }}">Download PDF</x-button>
            {{-- An A4 PDF of QR codes only. The operator prints the PDF itself,
                 not this page through the browser's print dialog. --}}
            <x-button type="submit" variant="secondary" size="sm" formaction="{{ route('assets.qr.only.pdf') }}">QR saja (PDF A4)</x-button>
        </form>
    </div>

    {{-- The sticker card: the real 90x30mm label on the left, its identity on
         the right. The whole card is the select control - there is no separate
         button - and a selected card is highlighted. --}}
    <div class="label-grid qr-label-grid">
        @forelse($assets as $asset)
            <label class="label-item qr-label-card" title="Select {{ $asset->asset_id }} for printing">
                <input type="checkbox" name="ids[]" value="{{ $asset->id }}" form="bulk-label-form"
                       class="label-select qr-label-input" aria-label="Select {{ $asset->asset_id }} for printing">
                <span class="qr-label-check" aria-hidden="true"><x-icon name="check" class="h-3.5 w-3.5" /></span>
                <span class="qr-label-preview">
                    <x-asset-label :asset="$asset" :qr-src="route('assets.qr', [$asset, 'plain' => 1])" />
                </span>
                <span class="qr-label-meta">
                    <span class="qr-label-id">{{ $asset->asset_id }}</span>
                    <span class="qr-label-sub">{{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) !== '' ? trim(($asset->brand ?? '').' '.($asset->model ?? '')) : '—' }}</span>
                </span>
            </label>
        @empty
            <p class="qr-empty">
                {{ request()->anyFilled(['search', 'company', 'category', 'location', 'status']) ? 'No assets match this filter.' : 'No active assets to label yet.' }}
            </p>
        @endforelse
    </div>

    @if($assets->lastPage() > 1)
        <nav class="qr-pager no-print" aria-label="Label pages">
            <span class="qr-pager-info">
                {{ $assets->total() }} {{ Str::plural('label', $assets->total()) }} &middot; page {{ $assets->currentPage() }} of {{ $assets->lastPage() }}
            </span>
            {{ $assets->links() }}
        </nav>
    @endif
</div>

<script>
    const assetLookupModal = document.getElementById('asset-lookup-modal');
    const assetLookupOpenButton = document.getElementById('asset-lookup-open');
    const assetLookupCloseButton = document.getElementById('asset-lookup-close');
    const assetLookupInput = document.getElementById('qr-scan-code');
    const assetLookupError = document.getElementById('asset-lookup-error');
    const customQrForm = document.getElementById('custom-qr-form');
    const customQrCreateModal = document.getElementById('custom-qr-create-modal');
    const customQrOpenButton = document.getElementById('custom-qr-open');
    const customQrCreateClose = document.getElementById('custom-qr-create-close');
    const customQrModal = document.getElementById('custom-qr-modal');
    const customQrLoading = document.getElementById('custom-qr-loading');
    const customQrPreview = document.getElementById('custom-qr-preview');
    const customQrDownload = document.getElementById('custom-qr-download');
    const customQrError = document.getElementById('custom-qr-error');
    const customQrContent = document.getElementById('qr-content');
    let customQrObjectUrl = null;

    document.body.append(assetLookupModal, customQrCreateModal, customQrLoading, customQrModal);

    function openAssetLookupModal() {
        assetLookupModal.classList.remove('hidden');
        assetLookupModal.classList.add('flex');
        assetLookupInput.focus();
    }

    function closeAssetLookupModal(restoreFocus = true) {
        assetLookupModal.classList.add('hidden');
        assetLookupModal.classList.remove('flex');

        if (restoreFocus) {
            assetLookupOpenButton.focus();
        }
    }

    function openCustomQrCreateModal() {
        customQrError.classList.add('hidden');
        customQrCreateModal.classList.remove('hidden');
        customQrCreateModal.classList.add('flex');
        customQrContent.focus();
    }

    function closeCustomQrCreateModal(restoreFocus = true) {
        customQrCreateModal.classList.add('hidden');
        customQrCreateModal.classList.remove('flex');

        if (restoreFocus) {
            customQrOpenButton.focus();
        }
    }

    function closeCustomQrModal() {
        customQrModal.classList.add('hidden');
        customQrModal.classList.remove('flex');
        customQrPreview.removeAttribute('src');
        customQrDownload.setAttribute('href', '#');

        if (customQrObjectUrl) {
            URL.revokeObjectURL(customQrObjectUrl);
            customQrObjectUrl = null;
        }

        customQrOpenButton.focus();
    }

    assetLookupOpenButton.addEventListener('click', openAssetLookupModal);
    assetLookupCloseButton.addEventListener('click', () => closeAssetLookupModal());
    assetLookupModal.addEventListener('click', (event) => {
        if (event.target === assetLookupModal) {
            closeAssetLookupModal();
        }
    });
    assetLookupInput.addEventListener('input', () => assetLookupError.classList.add('hidden'));

    if (!assetLookupModal.classList.contains('hidden')) {
        assetLookupInput.focus();
    }

    customQrOpenButton.addEventListener('click', openCustomQrCreateModal);
    customQrCreateClose.addEventListener('click', () => closeCustomQrCreateModal());
    customQrCreateModal.addEventListener('click', (event) => {
        if (event.target === customQrCreateModal) {
            closeCustomQrCreateModal();
        }
    });

    customQrForm.addEventListener('submit', async (event) => {
        event.preventDefault();
        customQrError.classList.add('hidden');

        if (customQrObjectUrl) {
            URL.revokeObjectURL(customQrObjectUrl);
            customQrObjectUrl = null;
        }

        customQrLoading.classList.remove('hidden');
        customQrLoading.classList.add('flex');

        const submitButton = customQrForm.querySelector('button[type="submit"]');
        const originalLabel = submitButton.textContent;
        submitButton.disabled = true;
        submitButton.textContent = 'Generating...';

        try {
            const response = await fetch(customQrForm.action, {
                method: 'POST',
                body: new FormData(customQrForm),
                headers: { Accept: 'application/json, image/svg+xml' },
                credentials: 'same-origin',
                signal: AbortSignal.timeout(30000),
            });
            const contentType = response.headers.get('content-type') || '';

            if (!response.ok || !contentType.includes('image/svg+xml')) {
                let message = response.redirected
                    ? 'Your session expired. Sign in again, then retry.'
                    : 'Could not generate the QR code. Check the content and retry.';

                if (contentType.includes('application/json')) {
                    const details = await response.json();
                    message = details.errors?.content?.[0] || details.message || message;
                }

                throw new Error(message);
            }

            const svg = await response.blob();
            customQrObjectUrl = URL.createObjectURL(svg);
            customQrPreview.src = customQrObjectUrl;
            customQrDownload.href = customQrObjectUrl;
            const content = customQrContent.value;
            appendHistoryRow({
                id: response.headers.get('X-QR-History-Id'),
                content,
                createdAt: response.headers.get('X-QR-History-Created-At'),
                downloadUrl: response.headers.get('X-QR-History-Download'),
            });
            customQrForm.reset();
            closeCustomQrCreateModal(false);
            customQrLoading.classList.add('hidden');
            customQrLoading.classList.remove('flex');
            customQrModal.classList.remove('hidden');
            customQrModal.classList.add('flex');
            document.getElementById('custom-qr-close').focus();
        } catch (error) {
            customQrLoading.classList.add('hidden');
            customQrLoading.classList.remove('flex');
            customQrError.textContent = error.message;
            customQrError.classList.remove('hidden');
        } finally {
            submitButton.disabled = false;
            submitButton.textContent = originalLabel;
        }
    });

    function appendHistoryRow(history) {
        const tableBody = document.getElementById('custom-qr-history');
        tableBody.querySelector('[data-history-empty]')?.remove();

        const row = document.createElement('tr');
        row.dataset.historyId = history.id;

        const contentCell = document.createElement('td');
        contentCell.className = 'qr-cell-content';
        contentCell.textContent = history.content;
        contentCell.title = history.content;

        const createdCell = document.createElement('td');
        createdCell.className = 'qr-cell-date';
        createdCell.textContent = new Date(history.createdAt).toLocaleString();

        const downloadCell = document.createElement('td');
        downloadCell.className = 'qr-ta-right';
        const downloadLink = document.createElement('a');
        downloadLink.href = history.downloadUrl;
        downloadLink.className = 'qr-link';
        downloadLink.textContent = 'Download SVG';
        downloadCell.append(downloadLink);

        row.append(contentCell, createdCell, downloadCell);
        tableBody.prepend(row);
    }

    document.getElementById('custom-qr-close').addEventListener('click', closeCustomQrModal);
    document.getElementById('custom-qr-done').addEventListener('click', closeCustomQrModal);
    customQrModal.addEventListener('click', (event) => {
        if (event.target === customQrModal) {
            closeCustomQrModal();
        }
    });
    document.addEventListener('keydown', (event) => {
        if (event.key !== 'Escape') {
            return;
        }

        if (!customQrModal.classList.contains('hidden')) {
            closeCustomQrModal();
        } else if (!assetLookupModal.classList.contains('hidden')) {
            closeAssetLookupModal();
        } else if (!customQrCreateModal.classList.contains('hidden')) {
            closeCustomQrCreateModal();
        }
    });

    // Bulk selection. The checkboxes sit outside the form - one form wraps the
    // whole grid - so each one points at it with the form attribute.
    const labelSelectAll = document.getElementById('label-select-all');
    const labelChecks = [...document.querySelectorAll('.label-select')];
    const labelSelectionCount = document.getElementById('label-selection-count');

    const syncLabelSelection = () => {
        const selected = labelChecks.filter((box) => box.checked).length;

        if (labelSelectionCount) {
            labelSelectionCount.textContent = `${selected} selected`;
        }

        if (labelSelectAll) {
            labelSelectAll.checked = labelChecks.length > 0 && selected === labelChecks.length;
            labelSelectAll.indeterminate = selected > 0 && selected < labelChecks.length;
        }
    };

    labelChecks.forEach((box) => box.addEventListener('change', syncLabelSelection));

    labelSelectAll?.addEventListener('change', () => {
        labelChecks.forEach((box) => { box.checked = labelSelectAll.checked; });
        syncLabelSelection();
    });

    syncLabelSelection();
</script>

<style>
    /* ---------------------------------------------------------------------
       Page-scoped look. Every selector is prefixed with `.asset-qr-page`, so
       the dashboard, the asset pages and any other module that renders
       `x-card` or `x-asset-label` are untouched.
       --------------------------------------------------------------------- */
    .asset-qr-page {
        --qr-surface: #ffffff;
        --qr-surface-soft: #f9fafb;
        --qr-border: #e5e7eb;
        --qr-text: #111827;
        --qr-muted: #6b7280;
        --qr-accent: #dc2626;
        --qr-radius: 16px;
        --qr-shadow: 0 1px 2px rgba(16, 24, 40, .05);
        display: flex;
        flex-direction: column;
        gap: 12px;
        color: var(--qr-text);
    }

    /* The five cards are siblings inside one .no-print wrapper, so the flex
       gap on .asset-qr-page never applied between them and they touched. */
    .asset-qr-page > .no-print > .qr-panel + .qr-panel,
    .asset-qr-page > .no-print > .qr-panel + .qr-bar,
    .asset-qr-page > .no-print > .qr-bar + .qr-bar {
        margin-top: 16px;
    }

    .asset-qr-page .qr-filter-bar {
        margin-top: 16px;
    }

    .dark .asset-qr-page {
        --qr-surface: #111827;
        --qr-surface-soft: #1f2937;
        --qr-border: #1f2937;
        --qr-text: #f9fafb;
        --qr-muted: #9ca3af;
        --qr-shadow: none;
    }

    .asset-qr-page .qr-sr {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    /* Wide horizontal action panels ------------------------------------- */
    .asset-qr-page .qr-panel {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 16px;
        padding: 14px 20px;
        min-height: 84px;
        background: var(--qr-surface);
        border: 1px solid var(--qr-border);
        border-radius: var(--qr-radius);
        box-shadow: var(--qr-shadow);
    }

    .asset-qr-page .qr-print-guide {
        display: grid;
        grid-template-columns: minmax(0, 1fr);
        gap: 16px;
        align-items: stretch;
    }

    .asset-qr-page .qr-print-guide-heading {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .asset-qr-page .qr-print-steps {
        display: grid;
        grid-template-columns: repeat(4, minmax(0, 1fr));
        gap: 12px;
        margin: 0;
        padding: 0;
        list-style: none;
    }

    .asset-qr-page .qr-print-step {
        display: flex;
        align-items: flex-start;
        gap: 12px;
        min-width: 0;
        padding: 14px;
        border: 1px solid var(--qr-border);
        border-radius: 12px;
        background: var(--qr-surface-soft);
    }

    .asset-qr-page .qr-print-step-icon {
        display: grid;
        place-items: center;
        flex: 0 0 36px;
        width: 36px;
        height: 36px;
        border-radius: 10px;
        color: var(--qr-accent);
        background: color-mix(in srgb, var(--qr-accent) 10%, transparent);
    }

    .asset-qr-page .qr-print-step-number {
        margin: 0;
        color: var(--qr-accent);
        font-size: 10px;
        font-weight: 700;
        letter-spacing: .08em;
        text-transform: uppercase;
    }

    .asset-qr-page .qr-print-step-title {
        margin: 3px 0 0;
        color: var(--qr-text);
        font-size: 13px;
        font-weight: 650;
    }

    .asset-qr-page .qr-print-step-text {
        margin: 4px 0 0;
        color: var(--qr-muted);
        font-size: 12px;
        line-height: 1.5;
    }

    .asset-qr-page .qr-panel-intro {
        display: flex;
        align-items: center;
        gap: 12px;
        flex: 0 1 340px;
        min-width: 0;
    }

    .asset-qr-page .qr-panel-icon {
        display: grid;
        place-items: center;
        flex: 0 0 auto;
        width: 40px;
        height: 40px;
        border-radius: 12px;
        color: var(--qr-accent);
        background: color-mix(in srgb, var(--qr-accent) 10%, transparent);
    }

    .asset-qr-page .qr-panel-title {
        margin: 0;
        font-size: 15px;
        font-weight: 600;
        letter-spacing: -.01em;
        color: var(--qr-text);
    }

    .asset-qr-page .qr-panel-text {
        margin: 2px 0 0;
        font-size: 12.5px;
        line-height: 1.45;
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-panel-form {
        display: flex;
        flex: 1 1 420px;
        flex-wrap: wrap;
        align-items: center;
        gap: 10px;
        min-width: 0;
    }

    .asset-qr-page .qr-textarea {
        flex: 1 1 320px;
        min-height: 44px;
        max-height: 160px;
        resize: vertical;
    }

    .asset-qr-page .qr-hint {
        flex: 0 0 auto;
        margin: 0;
        font-size: 11.5px;
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-panel-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-left: auto;
    }

    .asset-qr-page .qr-mono {
        flex: 1 1 260px;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
    }

    .asset-qr-page .qr-error {
        margin: 0;
        font-size: 12.5px;
        color: var(--qr-accent);
    }

    /* Inputs ------------------------------------------------------------- */
    .asset-qr-page .qr-input,
    .asset-qr-page .qr-select {
        width: 100%;
        min-width: 0;
        padding: 9px 12px;
        font-size: 13px;
        line-height: 1.35;
        color: var(--qr-text);
        background: var(--qr-surface);
        border: 1px solid var(--qr-border);
        border-radius: 10px;
        transition: border-color .15s ease, box-shadow .15s ease;
    }

    .asset-qr-page .qr-input::placeholder {
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-input:focus,
    .asset-qr-page .qr-select:focus {
        outline: none;
        border-color: var(--qr-accent);
        box-shadow: 0 0 0 3px color-mix(in srgb, var(--qr-accent) 18%, transparent);
    }

    .asset-qr-page .qr-select {
        appearance: none;
        padding-right: 32px;
        background-image: linear-gradient(45deg, transparent 50%, var(--qr-muted) 50%),
                          linear-gradient(135deg, var(--qr-muted) 50%, transparent 50%);
        background-position: calc(100% - 18px) 52%, calc(100% - 13px) 52%;
        background-size: 5px 5px, 5px 5px;
        background-repeat: no-repeat;
    }

    .asset-qr-page .qr-checkbox {
        width: 16px;
        height: 16px;
        accent-color: var(--qr-accent);
        cursor: pointer;
    }

    /* Filter + history bars --------------------------------------------- */
    .asset-qr-page .qr-bar {
        padding: 14px 20px;
        background: var(--qr-surface);
        border: 1px solid var(--qr-border);
        border-radius: var(--qr-radius);
        box-shadow: var(--qr-shadow);
    }

    .asset-qr-page .qr-bar-form {
        display: flex;
        flex-wrap: wrap;
        align-items: flex-end;
        gap: 10px;
    }

    .asset-qr-page .qr-field {
        display: flex;
        flex: 1 1 140px;
        flex-direction: column;
        gap: 5px;
        min-width: 118px;
    }

    .asset-qr-page .qr-field > label {
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: .06em;
        text-transform: uppercase;
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-bar-actions {
        display: flex;
        align-items: center;
        gap: 10px;
        margin-left: auto;
    }

    .asset-qr-page .qr-clear {
        padding: 8px 4px;
        font-size: 12.5px;
        color: var(--qr-muted);
        text-decoration: none;
    }

    .asset-qr-page .qr-clear:hover {
        color: var(--qr-text);
    }

    .asset-qr-page .qr-bar-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        margin-bottom: 10px;
    }

    .asset-qr-page .qr-counter {
        padding: 2px 8px;
        font-size: 11.5px;
        font-weight: 600;
        color: var(--qr-muted);
        background: var(--qr-surface-soft);
        border: 1px solid var(--qr-border);
        border-radius: 999px;
    }

    .asset-qr-page .qr-table-wrap {
        overflow-x: auto;
    }

    .asset-qr-page .qr-table {
        width: 100%;
        border-collapse: collapse;
        font-size: 13px;
    }

    .asset-qr-page .qr-table th {
        padding: 0 8px 8px;
        font-size: 10.5px;
        font-weight: 700;
        letter-spacing: .06em;
        text-align: left;
        text-transform: uppercase;
        color: var(--qr-muted);
        border-bottom: 1px solid var(--qr-border);
    }

    .asset-qr-page .qr-table td {
        padding: 9px 8px;
        border-bottom: 1px solid var(--qr-border);
        vertical-align: middle;
    }

    .asset-qr-page .qr-table tbody tr:last-child td {
        border-bottom: 0;
    }

    .asset-qr-page .qr-cell-content {
        max-width: 32rem;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
        color: var(--qr-text);
    }

    .asset-qr-page .qr-cell-date {
        white-space: nowrap;
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-cell-empty {
        padding: 18px 8px;
        text-align: center;
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-ta-right {
        text-align: right;
    }

    .asset-qr-page .qr-link {
        font-weight: 600;
        color: var(--qr-accent);
        text-decoration: none;
    }

    .asset-qr-page .qr-link:hover {
        text-decoration: underline;
    }

    .asset-qr-page .qr-table-foot {
        margin-top: 10px;
    }

    .asset-qr-page .qr-summary {
        margin: 2px 2px 0;
        font-size: 12.5px;
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-warning {
        display: flex;
        align-items: flex-start;
        gap: 10px;
        padding: 12px 16px;
        font-size: 12.5px;
        line-height: 1.5;
        color: #b91c1c;
        background: #fef2f2;
        border: 1px solid #fecaca;
        border-radius: 12px;
    }

    .dark .asset-qr-page .qr-warning {
        color: #fca5a5;
        background: rgba(220, 38, 38, .12);
        border-color: rgba(220, 38, 38, .35);
    }

    .asset-qr-page .qr-code {
        padding: 1px 5px;
        font-family: ui-monospace, SFMono-Regular, Menlo, monospace;
        background: rgba(185, 28, 28, .1);
        border-radius: 5px;
    }

    /* Bulk bar ----------------------------------------------------------- */
    .asset-qr-page .qr-bulkbar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 14px;
        padding: 10px 20px;
        background: var(--qr-surface);
        border: 1px solid var(--qr-border);
        border-radius: var(--qr-radius);
        box-shadow: var(--qr-shadow);
    }

    .asset-qr-page .qr-bulkbar-form {
        display: flex;
        flex: 1 1 auto;
        flex-wrap: wrap;
        align-items: center;
        gap: 12px;
        min-width: 0;
    }

    .asset-qr-page .qr-bulkbar-check {
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-size: 12.5px;
        color: var(--qr-text);
        cursor: pointer;
    }

    .asset-qr-page .qr-bulkbar-count {
        font-size: 12.5px;
        color: var(--qr-muted);
    }

    .asset-qr-page .qr-bulkbar-spacer {
        flex: 1 1 auto;
    }

    .asset-qr-page .qr-print-link {
        padding: 6px 4px;
        font-size: 12.5px;
        font-weight: 500;
        color: var(--qr-muted);
        background: none;
        border: 0;
        cursor: pointer;
    }

    .asset-qr-page .qr-print-link:hover {
        color: var(--qr-text);
    }

    /* Label cards: the sticker itself, two per row ----------------------- */
    .asset-qr-page .label-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 24px;
    }

    .asset-qr-page .qr-label-card {
        position: relative;
        display: flex;
        align-items: center;
        gap: 14px;
        min-width: 0;
        padding: 12px 14px;
        text-align: left;
        cursor: pointer;
        background: var(--qr-surface);
        border: 1px solid var(--qr-border);
        border-radius: 14px;
        box-shadow: var(--qr-shadow);
        transition: border-color .15s ease, background-color .15s ease, transform .15s ease;
    }

    .asset-qr-page .qr-label-card:hover {
        border-color: color-mix(in srgb, var(--qr-accent) 45%, var(--qr-border));
        transform: translateY(-1px);
    }

    .asset-qr-page .qr-label-card:has(.qr-label-input:checked) {
        border-color: var(--qr-accent);
        background: color-mix(in srgb, var(--qr-accent) 7%, var(--qr-surface));
        box-shadow: 0 0 0 2px color-mix(in srgb, var(--qr-accent) 35%, transparent);
    }

    .asset-qr-page .qr-label-card:focus-within {
        outline: 2px solid var(--qr-accent);
        outline-offset: 2px;
    }

    /* The checkbox stays in the DOM for the bulk form and the keyboard, but
       the card itself is what you click. */
    .asset-qr-page .qr-label-input {
        position: absolute;
        width: 1px;
        height: 1px;
        padding: 0;
        margin: -1px;
        opacity: 0;
        overflow: hidden;
        clip: rect(0, 0, 0, 0);
        white-space: nowrap;
        border: 0;
    }

    .asset-qr-page .qr-label-check {
        position: absolute;
        top: 10px;
        right: 10px;
        display: none;
        place-items: center;
        width: 22px;
        height: 22px;
        color: #fff;
        background: var(--qr-accent);
        border-radius: 999px;
        box-shadow: 0 1px 4px rgba(0, 0, 0, .25);
    }

    .asset-qr-page .qr-label-card:has(.qr-label-input:checked) .qr-label-check {
        display: grid;
    }

    .asset-qr-page .qr-label-preview {
        flex: 0 0 auto;
        max-width: 100%;
    }

    .asset-qr-page .qr-label-meta {
        display: flex;
        flex: 1 1 auto;
        flex-direction: column;
        gap: 2px;
        min-width: 0;
    }

    .asset-qr-page .qr-label-id {
        display: block;
        overflow: hidden;
        font-size: 13px;
        font-weight: 700;
        color: var(--qr-text);
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .asset-qr-page .qr-label-sub {
        display: block;
        overflow: hidden;
        font-size: 11.5px;
        color: var(--qr-muted);
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .asset-qr-page .qr-empty {
        grid-column: 1 / -1;
        padding: 40px 12px;
        font-size: 13px;
        text-align: center;
        color: var(--qr-muted);
        background: var(--qr-surface);
        border: 1px dashed var(--qr-border);
        border-radius: 14px;
    }

    /* Pager --------------------------------------------------------------- */
    .asset-qr-page .qr-pager {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 10px 20px;
        background: var(--qr-surface);
        border: 1px solid var(--qr-border);
        border-radius: var(--qr-radius);
        box-shadow: var(--qr-shadow);
    }

    .asset-qr-page .qr-pager-info {
        font-size: 12.5px;
        color: var(--qr-muted);
    }

    @media (max-width: 1279px) {
        .asset-qr-page .label-grid {
            grid-template-columns: 1fr;
        }
    }

    @media (max-width: 1023px) {
        .asset-qr-page .qr-print-steps {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 640px) {
        .asset-qr-page .qr-panel {
            padding: 14px 16px;
        }

        .asset-qr-page .qr-print-steps {
            grid-template-columns: minmax(0, 1fr);
        }

        .asset-qr-page .qr-panel-intro {
            flex: 1 1 100%;
        }

        .asset-qr-page .qr-panel-form {
            flex: 1 1 100%;
        }

        .asset-qr-page .qr-panel-actions {
            margin-left: 0;
        }

        .asset-qr-page .qr-bar,
        .asset-qr-page .qr-bulkbar {
            padding: 12px 16px;
        }

        .asset-qr-page .qr-field {
            flex: 1 1 100%;
        }

        .asset-qr-page .qr-pager {
            padding: 10px 16px;
        }
    }

    @media print {
        @page {
            size: {{ config('assets.label.page_size', 'A4') }};
            margin: {{ config('assets.label.page_margin_mm', 10) }}mm;
        }
        .no-print { display: none !important; }
        body { background: #fff; }

        .asset-qr-page .label-grid {
            grid-template-columns: repeat(auto-fill, {{ config('assets.label.width_mm', 90) }}mm);
            gap: {{ config('assets.label.gap_mm', 4) }}mm;
        }

        .asset-qr-page .qr-label-card {
            display: block;
            padding: 0;
            background: none;
            border: 0;
            box-shadow: none;
            cursor: default;
        }

        .asset-qr-page .qr-label-check,
        .asset-qr-page .qr-label-meta {
            display: none !important;
        }

        .asset-label { box-shadow: none !important; }
    }
</style>
@endsection
