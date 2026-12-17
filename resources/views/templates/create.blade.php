@extends('layouts.app')

@section('title', 'New Template')

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <x-page-header title="New Template" subtitle="Create a reusable document template and map the field schema for generation.">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" href="/templates">Back to Templates</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="/templates" class="space-y-6">
        @csrf

        <x-card title="Template Details">
            <div class="space-y-4">
                <x-input name="name" label="Name *" required :value="old('name')" placeholder="FAT Form A" />
                <x-select name="document_type" label="Document Type *" required>
                    <option value="">— pilih tipe dokumen —</option>
                    @foreach((array) config('documents.types', []) as $documentType)
                        <option value="{{ $documentType }}" {{ old('document_type') === $documentType ? 'selected' : '' }}>{{ $documentType }} — {{ config('documents.labels.'.$documentType, $documentType) }}</option>
                    @endforeach
                </x-select>
                <x-textarea name="template_content" label="Template Fields (JSON)" required class="min-h-[180px] font-mono" :value="old('template_content')" placeholder='{"field1": {"label": "Asset ID", "type": "text"}}'>
                    <div class="mt-2 rounded-lg border border-gray-200 bg-gray-50 p-3 dark:border-gray-700 dark:bg-gray-900/40">
                        <p class="text-theme-xs font-medium text-gray-600 dark:text-gray-300">Format yang digunakan</p>
                        <code class="mt-1 block whitespace-pre-wrap text-[11px] leading-5 text-gray-500 dark:text-gray-400">@verbatim{"asset_tag":{"label":"Asset Tag","type":"text","section":"C. Informasi Aset"}}@endverbatim</code>
                    </div>
                </x-textarea>
            </div>
        </x-card>

        <div class="flex flex-wrap items-center justify-end gap-3">
            <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">Create Template</x-button>
        </div>
    </form>
</div>
@endsection