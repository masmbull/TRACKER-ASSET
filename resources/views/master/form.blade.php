@extends('layouts.app')

@section('title', ($record ? 'Edit' : 'New') . ' ' . $config['singular'])

@section('content')
<div class="mx-auto max-w-4xl space-y-6">
    <x-page-header :title="($record ? 'Edit' : 'New') . ' ' . $config['singular']" subtitle="Manage {{ strtolower($config['label']) }} configuration and values.">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="route('master.index', $type)">Back to List</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ $record ? route('master.update', [$type, $record->id]) : route('master.store', $type) }}" class="space-y-6">
        @csrf
        @if($record)
            @method('PUT')
        @endif

        <x-card title="{{ $config['label'] }} Details">
            <div class="space-y-4">
                @foreach($config['fields'] as $field => $definition)
                    <div>
                        @if(($definition['type'] ?? 'text') === 'select')
                            <x-select name="{{ $field }}" :label="$definition['label'] . (($definition['required'] ?? false) ? ' *' : '')" :required="($definition['required'] ?? false)">
                                @foreach($definition['options'] as $value => $label)
                                    <option value="{{ $value }}" {{ (string) old($field, $record?->$field ?? '') === (string) $value ? 'selected' : '' }}>{{ $label }}</option>
                                @endforeach
                            </x-select>
                        @elseif(($definition['type'] ?? 'text') === 'textarea')
                            <x-textarea name="{{ $field }}" :label="$definition['label'] . (($definition['required'] ?? false) ? ' *' : '')" :required="($definition['required'] ?? false)" class="min-h-[120px]" :value="old($field, $record?->$field ?? '')" />
                        @else
                            <x-input name="{{ $field }}" :label="$definition['label'] . (($definition['required'] ?? false) ? ' *' : '')" :required="($definition['required'] ?? false)" :value="old($field, $record?->$field ?? '')" />
                        @endif
                        @error($field)
                            <p class="mt-1 text-theme-xs text-error-500">{{ $message }}</p>
                        @enderror
                    </div>
                @endforeach
            </div>
        </x-card>

        <div class="flex justify-end gap-3">
            <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">{{ $record ? 'Update' : 'Create' }}</x-button>
        </div>
    </form>
</div>
@endsection