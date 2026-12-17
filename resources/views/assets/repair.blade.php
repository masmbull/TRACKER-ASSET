@extends('layouts.app')

@section('title', 'Add Repair')

@section('content')
<x-page-header :title="'Add Repair - ' . $asset->asset_id" subtitle="Record a new repair entry for this asset.">

</x-page-header>

<x-card title="Asset Info" class="mb-6">
    <dl class="grid grid-cols-2 gap-2">
        <dt class="font-medium">Hostname</dt><dd>{{ $asset->hostname }}</dd>
        <dt class="font-medium">Serial</dt><dd>{{ $asset->serial_number }}</dd>
        <dt class="font-medium">Brand/Model</dt><dd>{{ $asset->brand }} {{ $asset->model }}</dd>
        <dt class="font-medium">Current User</dt><dd>{{ $asset->currentUser?->name }}</dd>
        <dt class="font-medium">Location</dt><dd>{{ $asset->location?->name }}</dd>
        <dt class="font-medium">Status</dt><dd><x-badge variant="gray">{{ $asset->status?->name }}</x-badge></dd>
    </dl>
</x-card>

<form method="POST" action="/assets/{{ $asset->id }}/repair" class="space-y-6">
    @csrf

    {{-- The layout prints every validation error in one block above the form
         (app.blade.php, `@if($errors->any())`), so a rejected submit is never
         silent. What it cannot do is point at the offending input: a person
         looking at "The cost field must be a number" has to hunt for which
         "Cost" box that was. These per-field messages and the red border on the
         control itself close that gap - the summary says what is wrong, these
         say where. --}}
    @if($errors->any())
        <div class="rounded-lg border border-error-200 bg-error-50 px-4 py-3 text-sm text-error-700 dark:border-error-500/20 dark:bg-error-500/10 dark:text-error-300">
            <p class="font-semibold">Please fix the following before saving:</p>
            <ul class="mt-1 list-inside list-disc space-y-0.5">
                @foreach($errors->all() as $message)
                    <li>{{ $message }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <x-card>
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <x-input id="date" type="date" name="date" label="Repair Date *" required :value="old('date', now()->toDateString())" />
            <x-select id="status" name="status" label="Status">
                <option value="open" {{ old('status', 'open') === 'open' ? 'selected' : '' }}>Open</option>
                <option value="in_progress" {{ old('status') === 'in_progress' ? 'selected' : '' }}>In Progress</option>
                <option value="completed" {{ old('status') === 'completed' ? 'selected' : '' }}>Completed</option>
                <option value="cancelled" {{ old('status') === 'cancelled' ? 'selected' : '' }}>Cancelled</option>
            </x-select>
        </div>

        <x-textarea id="problem" name="problem" label="Problem *" required :value="old('problem')" />
        <x-textarea id="action" name="action" label="Action Taken" :value="old('action')" />

        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <x-input id="vendor" name="vendor" label="Vendor" :value="old('vendor')" />
            <x-input id="cost" type="number" step="0.01" name="cost" label="Cost (Rp)" :value="old('cost')" />
        </div>

        <x-textarea id="notes" name="notes" label="Notes" :value="old('notes')" />
    </x-card>

    <div class="flex flex-wrap items-center gap-2 pt-4">
        <x-button type="submit" variant="primary">Add Repair</x-button>
        <x-button type="button" variant="secondary" @click="window.history.back()">Cancel</x-button>
    </div>
</form>
@endsection