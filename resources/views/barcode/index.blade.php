@extends('layouts.app')

@section('title', 'Barcode Scan')

@section('content')
<x-page-header title="Barcode / QR Scan" subtitle="Point the scanner at the asset label and submit — or type the barcode, QR value, Asset ID, serial number or hostname manually.">

</x-page-header>

<x-card class="max-w-xl">
    <form method="POST" action="{{ route('barcode.resolve') }}" class="flex flex-wrap items-center gap-2">
        @csrf
        <x-input name="code" :value="old('code')" required autofocus placeholder="Scan here…" class="flex-1 font-mono" />
        <x-button type="submit" variant="primary">Find</x-button>
    </form>

    @error('code')
        <p class="mt-3 text-theme-sm text-error-500 dark:text-error-400">{{ $message }}</p>
    @enderror

    <div class="mt-4 text-theme-xs text-gray-500 dark:text-gray-400">
        <p class="font-medium mb-1">Supported lookups</p>
        <ul class="list-disc ml-5 space-y-0.5">
            <li>Barcode / QR code value</li>
            <li>Asset ID</li>
            <li>Serial number</li>
            <li>Hostname</li>
        </ul>
        <p class="mt-2">Check-in, check-out, transfer and audit continue through the asset detail page so every movement is recorded in the assignment history.</p>
    </div>
</x-card>
@endsection