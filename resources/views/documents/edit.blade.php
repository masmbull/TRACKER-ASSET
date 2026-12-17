@extends('layouts.app')

@section('title', 'Edit ' . $document->document_number)

@section('content')
@php
    $parties = (array) ($payload['parties'] ?? []);
    $sender = (array) ($parties['sender'] ?? []);
    $receiver = (array) ($parties['receiver'] ?? []);
    $signatories = (array) ($payload['signatories'] ?? []);
    $handover = (array) ($payload['handover'] ?? []);
    $assetData = (array) ($payload['asset'] ?? []);
    $savedChecklist = (array) ($payload['checklist'] ?? []);
    $formType = old('document_type', $document->document_type);
@endphp

<div class="mx-auto max-w-5xl space-y-6">
    <x-page-header title="Edit document" :subtitle="$document->document_number . ' · the same number and file are overwritten — no new document is created.'">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="route('documents.preview', $document)">Back to preview</x-button>
        </x-slot:actions>
    </x-page-header>

    <form method="POST" action="{{ route('documents.update', $document) }}" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')

        <x-card title="Document">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-select name="document_type" label="Document type">
                    @foreach($types as $type)
                        <option value="{{ $type }}" {{ $formType === $type ? 'selected' : '' }}>{{ $type }}</option>
                    @endforeach
                </x-select>
                <x-input type="date" name="document_date" label="Document date" :value="old('document_date', $payload['date'] ?? '')" />
                <x-input name="title" label="Title" :value="old('title', $document->title)" />
                <x-input name="nomor_surat" label="Nomor surat" :value="old('nomor_surat', $payload['nomor_surat'] ?? '')" />
            </div>
        </x-card>

        <x-card title="A. Yang Menyerahkan">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input name="signatory_menyerahkan" label="Nama Penyerah" :value="old('signatory_menyerahkan', $sender['name'] ?? '')" />
                <x-input name="sender_employee_id" label="NIK / ID Karyawan" :value="old('sender_employee_id', $sender['employee_id'] ?? '')" />
                <x-select name="sender_entity" label="Entitas">
                    @foreach($companies as $company)
                        <option value="{{ $company->name }}" {{ old('sender_entity', $sender['entity'] ?? '') === $company->name ? 'selected' : '' }}>{{ $company->name }}</option>
                    @endforeach
                </x-select>
                <x-input name="sender_division" label="Divisi / Jabatan" :value="old('sender_division', $sender['division'] ?? '')" />
                <x-input type="email" name="sender_email" label="Email" :value="old('sender_email', $sender['email'] ?? '')" />
                <x-input name="sender_phone" label="No. Telepon" :value="old('sender_phone', $sender['phone'] ?? '')" />
            </div>
        </x-card>

        <x-card title="B. Yang Menerima">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input name="signatory_menerima" label="Nama Penerima" :value="old('signatory_menerima', $receiver['name'] ?? '')" />
                <x-input name="receiver_employee_id" label="NIK / ID Karyawan" :value="old('receiver_employee_id', $receiver['employee_id'] ?? '')" />
                <x-select name="receiver_entity" label="Entitas">
                    @foreach($companies as $company)
                        <option value="{{ $company->name }}" {{ old('receiver_entity', $receiver['entity'] ?? '') === $company->name ? 'selected' : '' }}>{{ $company->name }}</option>
                    @endforeach
                </x-select>
                <x-input name="receiver_division" label="Divisi / Jabatan" :value="old('receiver_division', $receiver['division'] ?? '')" />
                <x-input type="email" name="receiver_email" label="Email" :value="old('receiver_email', $receiver['email'] ?? '')" />
                <x-input name="receiver_phone" label="No. Telepon" :value="old('receiver_phone', $receiver['phone'] ?? '')" />
            </div>
        </x-card>

        <x-card title="C. Aset">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                @foreach([
                    'asset_type' => 'Jenis Aset',
                    'asset_brand_model' => 'Brand & Model',
                    'asset_serial_number' => 'Serial Number',
                    'asset_tag' => 'Asset Tag',
                    'asset_processor' => 'Processor',
                    'asset_ram' => 'RAM',
                    'asset_storage' => 'Storage / Kapasitas',
                    'asset_os_version' => 'Sistem Operasi',
                ] as $field => $label)
                    <x-input name="{{ $field }}" :label="$label" :value="old($field, $assetData[$field === 'asset_brand_model' ? 'brand_model' : ($field === 'asset_serial_number' ? 'serial' : substr($field, 6))] ?? '')" />
                @endforeach
            </div>
        </x-card>

        <x-card title="D. Waktu & Pernyataan">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input type="date" name="handover_date" label="Tanggal penyerahan" :value="old('handover_date', $handover['date'] ?? '')" />
                <x-input type="date" name="received_date" label="Tanggal diterima" :value="old('received_date', $handover['received_date'] ?? '')" />
                <x-input name="purpose" label="Keperluan" :value="old('purpose', $handover['purpose'] ?? '')" class="md:col-span-2" />
                <x-textarea name="statement" label="Pernyataan" rows="3" :value="old('statement', $payload['statement'] ?? '')" class="md:col-span-2" />
                <x-textarea name="notes" label="Catatan" rows="2" :value="old('notes', $payload['notes'] ?? '')" class="md:col-span-2" />
            </div>
        </x-card>

        <x-card title="E. Karyawan (User)">
            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-input name="user_name" label="Nama Karyawan (User)" :value="old('user_name', $payload['user_name'] ?? $receiver['name'] ?? '')" />
            </div>
            <p class="mt-2 text-theme-xs text-gray-500">Tanda tangan hanya dua kolom: Penyerah memakai nama di kolom A, Penerima memakai nama di kolom B. Tidak ada kolom Mengetahui.</p>
        </x-card>

        <div class="flex justify-end gap-3">
            <x-button variant="secondary" type="button" onclick="history.back()">Cancel</x-button>
            <x-button type="submit" variant="primary">Save &amp; regenerate PDF</x-button>
        </div>
    </form>
</div>
@endsection