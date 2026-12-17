@extends('layouts.app')

@section('title', 'Document Templates')

@section('content')
<x-page-header title="Document Templates" subtitle="Skema field untuk FAT, BAST, perbaikan, penghapusan, dan jual beli — pratinjau PDF memakai layout resmi yang sama saat generate.">
    <x-slot:actions>
        <x-button variant="primary" size="sm" :href="route('templates.create')">+ New Template</x-button>
    </x-slot:actions>
</x-page-header>

@if(session('success'))
    {{-- Rendered as a toast by the layout instead: the old banner duplicated it
         and pushed the table down on every redirect back here. --}}
    <div data-flash-toast="{{ session('success') }}" data-flash-type="success" class="hidden"></div>
@endif

<x-card>
    @if($templates->count() > 0)
        <div class="overflow-x-auto">
            <x-table :headers="['Name', 'Type', 'Fields', 'Status', 'Actions']">
                @foreach($templates as $template)
                    <tr class="border-b border-gray-100 dark:border-gray-800 hover:bg-gray-50 dark:hover:bg-white/5">
                        <td class="py-3 px-4">
                            <a href="{{ route('templates.show', $template) }}" class="text-theme-sm font-medium text-brand-500 hover:text-brand-600">{{ $template->name }}</a>
                            <p class="text-theme-xs text-gray-400">{{ $template->created_at?->diffForHumans() }}</p>
                        </td>
                        <td class="py-3 px-4">
                            <x-badge variant="brand">{{ $template->document_type }}</x-badge>
                        </td>
                        <td class="py-3 px-4 text-theme-sm text-gray-600 dark:text-gray-400">{{ is_array($template->template_content) ? count($template->template_content) : 0 }} fields</td>
                        <td class="py-3 px-4">
                            <x-button type="button" variant="{{ $template->is_active ? 'success' : 'gray' }}" size="sm" @click="$dispatch('open-modal', 'toggle-template-{{ $template->id }}')">
                                <span class="h-1.5 w-1.5 rounded-full bg-current mr-1.5"></span>{{ $template->is_active ? 'Active' : 'Inactive' }}
                            </x-button>
                        </td>
                        <td class="py-3 px-4">
                            <x-document-preview :document="\App\Models\Document::makePreview($template)" :auto-open="false" class="mr-3">
                                <x-button type="button" variant="ghost" size="sm">Preview</x-button>
                            </x-document-preview>
                            @if($template->is_active)
                                <x-button type="button" variant="brand" size="sm" @click="$dispatch('open-modal', 'use-template-{{ $template->id }}')">Use template</x-button>
                            @endif
                            <x-button type="button" variant="danger" size="sm" @click="$dispatch('open-modal', 'delete-template-{{ $template->id }}')">Delete</x-button>
                        </td>
                    </tr>
                @endforeach
            </x-table>
        </div>
    @else
        <p class="py-8 text-center text-theme-sm text-gray-400">No templates yet.</p>
    @endif
</x-card>

@foreach($templates as $template)
    <x-modal id="toggle-template-{{ $template->id }}" title="Toggle template status" maxWidth="md">
        <div class="space-y-4">
            <p class="text-theme-sm text-gray-600 dark:text-gray-300">
                Set template <span class="font-semibold text-gray-800 dark:text-white">{{ $template->name }}</span> to <span class="font-semibold">{{ $template->is_active ? 'Inactive' : 'Active' }}</span>?
            </p>

            <form method="POST" action="/templates/{{ $template->id }}/toggle" class="space-y-4">
                @csrf
                @method('PUT')

                <div class="flex justify-end gap-3 pt-2">
                    <x-button type="button" variant="secondary" size="sm" @click="$dispatch('close-modal', 'toggle-template-{{ $template->id }}')">Cancel</x-button>
                    <x-button type="submit" variant="primary">Confirm</x-button>
                </div>
            </form>
        </div>
    </x-modal>

    <x-modal id="delete-template-{{ $template->id }}" title="Delete template" maxWidth="md">
        <div class="space-y-4">
            <p class="text-theme-sm text-gray-600 dark:text-gray-300">Permanently delete <strong>{{ $template->name }}</strong>? This cannot be undone.</p>
            <form method="POST" action="/templates/{{ $template->id }}" class="flex justify-end gap-3 pt-2" data-modal-action data-close-modal="delete-template-{{ $template->id }}">
                @csrf
                @method('DELETE')
                <x-button type="button" variant="secondary" size="sm" @click="$dispatch('close-modal', 'delete-template-{{ $template->id }}')">Cancel</x-button>
                <x-button type="submit" variant="danger">Delete</x-button>
            </form>
        </div>
    </x-modal>

    @if($template->is_active)
        <x-modal id="use-template-{{ $template->id }}" title="Create document from template" maxWidth="md">
            <div class="space-y-4">
                <p class="text-theme-sm text-gray-600 dark:text-gray-300">Template <strong class="text-gray-900 dark:text-white">{{ $template->name }}</strong> · {{ $template->document_type }}. Choose an asset to continue to the document form.</p>
                @if($assets->isNotEmpty())
                    <form method="GET" data-template-launch action="/assets/0/documents/generate" class="space-y-4">
                        <input type="hidden" name="template_id" value="{{ $template->id }}">
                        <input type="hidden" name="document_type" value="{{ $template->document_type }}">
                        <div>
                            <label for="template-asset-{{ $template->id }}" class="mb-1.5 block text-theme-sm font-medium text-gray-700 dark:text-gray-300">Asset</label>
                            <x-select id="template-asset-{{ $template->id }}" data-asset-select required>
                                <option value="">Select an asset</option>
                                @foreach($assets as $asset)
                                    <option value="{{ $asset->id }}">{{ $asset->asset_id }} · {{ trim(($asset->brand ?? '').' '.($asset->model ?? '')) }}</option>
                                @endforeach
                            </x-select>
                        </div>
                        <div class="flex justify-end gap-3">
                            <x-button type="button" variant="secondary" size="sm" @click="$dispatch('close-modal', 'use-template-{{ $template->id }}')">Cancel</x-button>
                            <x-button type="submit" variant="primary">Continue</x-button>
                        </div>
                    </form>
                @else
                    <p class="text-theme-sm text-gray-500">No assets are available.</p>
                @endif
            </div>
        </x-modal>
    @endif
@endforeach
@endsection
