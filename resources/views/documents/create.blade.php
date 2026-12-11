@extends('layouts.app')

@section('title', 'Add Document')

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css" rel="stylesheet" />
@endpush

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <x-page-header :title="'Add Document - ' . $asset->asset_id" subtitle="Create a new document record for this asset and attach the related template metadata.">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="'/assets/' . $asset->id">Back to Asset</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card title="Asset Info">
        <dl class="grid grid-cols-1 gap-3 md:grid-cols-2">
            <div>
                <dt class="text-theme-xs font-medium uppercase tracking-wide text-gray-500">Asset ID</dt>
                <dd class="mt-1 text-theme-sm text-gray-800 dark:text-gray-200">{{ $asset->asset_id }}</dd>
            </div>
            <div>
                <dt class="text-theme-xs font-medium uppercase tracking-wide text-gray-500">Company</dt>
                <dd class="mt-1 text-theme-sm text-gray-800 dark:text-gray-200">{{ $asset->company?->name }}</dd>
            </div>
            <div>
                <dt class="text-theme-xs font-medium uppercase tracking-wide text-gray-500">Category</dt>
                <dd class="mt-1 text-theme-sm text-gray-800 dark:text-gray-200">{{ $asset->category?->name }}</dd>
            </div>
            <div>
                <dt class="text-theme-xs font-medium uppercase tracking-wide text-gray-500">Status</dt>
                <dd class="mt-1"><x-badge variant="gray">{{ $asset->status?->name }}</x-badge></dd>
            </div>
        </dl>
    </x-card>

    <form method="POST" action="/assets/{{ $asset->id }}/documents" class="space-y-6">
        @csrf

        <x-card title="Document Details">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input id="document_type" name="document_type" label="Document Type *" required :value="old('document_type')" placeholder="FAT, BAST, Transfer, etc." />
                <x-input id="document_number" name="document_number" label="Document Number *" required :value="old('document_number')" />
                <x-input id="title" name="title" label="Title *" required :value="old('title')" class="md:col-span-2" />
                <x-select id="template_id" name="template_id" label="Template">
                    <option value="">None</option>
                    @foreach($templates as $template)
                        <option value="{{ $template->id }}" {{ (string) old('template_id') === (string) $template->id ? 'selected' : '' }}>{{ $template->name }} ({{ $template->document_type }})</option>
                    @endforeach
                </x-select>
                <x-input id="generated_date" type="date" name="generated_date" label="Generated Date" :value="old('generated_date', now()->toDateString())" />
                <x-input id="file_path" name="file_path" label="File Path *" required :value="old('file_path')" placeholder="/storage/docs/..." />
                <x-input id="file_type" name="file_type" label="File Type *" required :value="old('file_type')" placeholder="pdf, docx, etc." />
                <x-input id="penyerah" name="penyerah" label="Penyerah (IT) *" required :value="old('penyerah')" placeholder="Nama Penyerah" />
                <x-input id="penerima" name="penerima" label="Penerima (User) *" required :value="old('penerima')" placeholder="Nama Penerima" />
                <x-input id="user_name" name="user_name" label="USER / Nama *" required :value="old('user_name')" placeholder="Nama User" />
                <x-input id="tangan_tangan" name="tangan_tangan" label="Tangan Tangan" :value="old('tangan_tangan')" placeholder="Contoh: SE, MENGETAHUI, dan sebagainya" help="* Kolom ini bisa dihapus jika tidak relevan" />
                <div class="md:col-span-2 mb-3">
                    <p class="text-theme-xs text-gray-500 dark:text-gray-400">* Kolom MENGETAHUI di atas bisa dihapus jika tidak relevan untuk dokumen ini</p>
                </div>
                <x-select id="status" name="status" label="Status" class="md:col-span-2">
                    <option value="draft">Draft</option>
                    <option value="final">Final</option>
                </x-select>
            </div>
        </x-card>

        <div class="flex justify-end gap-3">
            <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">Create Document</x-button>
        </div>
    </form>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof window.flatpickr === 'function') {
            window.flatpickr('input[type="date"]', {
                dateFormat: 'Y-m-d',
            });
        }
    });
</script>
@endpush

@endsection