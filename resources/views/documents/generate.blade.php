@extends('layouts.app')

@section('title', 'Generate Document')

@push('styles')
<link href="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.css" rel="stylesheet" />
@endpush

@section('content')
@php
    $formType = old('document_type', $selectedType);
    if (! in_array($formType, $types, true)) {
        $formType = $selectedType;
    }
    $formRole = old('operator_role', 'sender');
    $roleStatement = config('documents.copy.'.$formType.'.statement_'.$formRole);
    $formCopy = array_merge(
        (array) config('documents.copy.FAT', []),
        (array) config('documents.copy.'.$formType, []),
        filled($roleStatement) ? ['statement' => $roleStatement] : []
    );
@endphp
<div class="mx-auto max-w-6xl space-y-6">
    <x-page-header title="Generate Document" :subtitle="$asset ? $asset->asset_id . ' · ' . trim(($asset->brand ?? '') . ' ' . ($asset->model ?? '')) : 'Dokumen kosong — isi informasi secara manual.'">
        <x-slot:actions>
            <x-button variant="secondary" size="sm" :href="$asset ? route('assets.show', $asset) : route('documents.index')">{{ $asset ? 'Back to asset' : 'Back to documents' }}</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-card>
        {{-- Errors and success travel through the layout (global error box +
             toasts), so this page renders none of its own: the old boxes
             doubled every notice. --}}
        <div class="mb-6 rounded-[4px] border border-brand-100 bg-brand-50 px-4 py-3 dark:border-brand-500/20 dark:bg-brand-500/10">
            <p class="text-theme-sm font-medium text-brand-700 dark:text-brand-300">{{ $asset ? 'Data terisi otomatis dari registrasi aset. Tidak perlu copy/paste.' : 'Isi detail dokumen dan aset secara manual sebelum membuat PDF.' }}</p>
        </div>

        <form method="POST" enctype="multipart/form-data" action="{{ $asset ? route('documents.generate.store', $asset) : route('documents.generate.blank.store') }}" class="space-y-6">
            @csrf

            <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                <x-select name="document_type" id="document-type" label="Document Type *" required>
                    @foreach($types as $type)
                        @php
                            $typeCopy = array_merge(
                                (array) config('documents.copy.FAT', []),
                                (array) config('documents.copy.'.$type, [])
                            );
                        @endphp
                        <option value="{{ $type }}"
                                data-handover-label="{{ $typeCopy['handover_date'] ?? '' }}"
                                data-received-label="{{ $typeCopy['received_date'] ?? '' }}"
                                data-statement="{{ $typeCopy['statement'] ?? '' }}"
                                data-statement-sender="{{ $typeCopy['statement_sender'] ?? ($typeCopy['statement'] ?? '') }}"
                                data-statement-receiver="{{ $typeCopy['statement_receiver'] ?? ($typeCopy['statement'] ?? '') }}"
                                {{ $formType === $type ? 'selected' : '' }}>{{ $type }} — {{ config('documents.labels.'.$type, $type) }}</option>
                    @endforeach
                </x-select>

                <x-input type="date" name="document_date" label="Document Date" :value="old('document_date', now()->toDateString())" />
            </div>

            <x-select name="template_id" label="Template (opsional)">
                <option value="">None</option>
                @foreach($templates as $template)
                    <option value="{{ $template->id }}" data-document-type="{{ $template->document_type }}" @if($template->document_type !== $formType) hidden disabled @endif {{ (string) old('template_id', $selectedTemplateId ?? '') === (string) $template->id ? 'selected' : '' }}>
                        {{ $template->name }}
                    </option>
                @endforeach
            </x-select>

            {{-- The operator's side decides both signature names. Whichever
                 side is not chosen belongs to the employee in "Nama Karyawan
                 (User)" below, so the two columns can never both carry the
                 administrator's name. --}}
            <div id="party-role-card" class="rounded-[4px] border border-brand-100 bg-brand-50/60 p-4 dark:border-brand-500/20 dark:bg-brand-500/5" data-operator="{{ json_encode($operator ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) }}">
                <h3 class="mb-1 text-theme-base font-semibold text-gray-800 dark:text-white">Saya pada dokumen ini</h3>
                <p class="mb-3 text-theme-xs text-gray-600 dark:text-gray-400">Pilih peran Anda — data Anda dan tanda tangan akan terisi otomatis. Pihak satunya memakai nama karyawan di bawah.</p>
                <div class="grid grid-cols-1 gap-3 sm:grid-cols-2">
                    <label class="flex cursor-pointer items-center gap-3 rounded-[4px] border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                        <input type="radio" name="operator_role" value="sender" checked class="h-4 w-4 accent-brand-600">
                        <span class="text-theme-sm font-medium text-gray-700 dark:text-gray-200">Saya yang menyerahkan</span>
                    </label>
                    <label class="flex cursor-pointer items-center gap-3 rounded-[4px] border border-gray-200 bg-white px-4 py-3 dark:border-gray-700 dark:bg-gray-900">
                        <input type="radio" name="operator_role" value="receiver" class="h-4 w-4 accent-brand-600">
                        <span class="text-theme-sm font-medium text-gray-700 dark:text-gray-200">Saya yang menerima</span>
                    </label>
                </div>
                {{-- The two columns as they will be printed. Picking the wrong
                     side silently swapped IT and the employee on the signed PDF,
                     which was reported as "my name is under User but I am IT". --}}
                <div class="mt-3 flex flex-col gap-1 rounded-[4px] border border-gray-200 bg-white px-3 py-2 text-theme-xs text-gray-600 sm:flex-row sm:items-center sm:justify-between dark:border-gray-700 dark:bg-gray-900 dark:text-gray-300">
                    <span>Kolom Penyerah: <strong id="preview-sender" class="font-semibold text-gray-800 dark:text-white">—</strong></span>
                    <span>Kolom Penerima: <strong id="preview-receiver" class="font-semibold text-gray-800 dark:text-white">—</strong></span>
                </div>
            </div>

            @if($asset)
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <x-select name="transfer_id" label="Linked Transfer (optional)">
                        <option value="">None</option>
                        @foreach($transfers as $transfer)
                            <option value="{{ $transfer->id }}" {{ (string) old('transfer_id') === (string) $transfer->id ? 'selected' : '' }}>
                                {{ $transfer->transfer_number }} — {{ $transfer->fromUser?->name }} → {{ $transfer->toUser?->name }}
                            </option>
                        @endforeach
                    </x-select>
                    <x-input label="Status Aset" :value="$asset->status?->name ?? '—'" readonly />
                </div>
            @endif

            <x-card title="{{ $formType === 'JUALBELI' ? 'A. Informasi PT Penjual' : 'A. Informasi Yang Menyerahkan' }}" class="rounded-[4px] border border-gray-200 dark:border-gray-800">
                {{-- Prefilled from the register instead of from whoever happens to
                     be logged in.

                     The sender used to default to Auth::user() - the administrator
                     generating the document. On a transfer that named the IT
                     administrator as the person handing the laptop back, which is
                     not a small error on a form people sign. It now comes from
                     the assignment history: the person giving it back, or the IT
                     PIC for a brand new laptop where nobody is returning one. --}}
                @php
                    // The sender is resolved in the controller, by the same method
                    // that fills the PDF. Everything here reads from that one
                    // answer - re-deriving it in the template is what let the form
                    // and the document disagree about who was signing.
                    $defaultSenderName = $asset ? $senderName : ($operator['name'] ?? '');
                    $defaultSenderDepartment = $asset ? $senderDepartment : ($operator['division'] ?? '');
                    $defaultSenderEmail = $asset ? $senderEmail : ($operator['email'] ?? '');
                    // Server-side defaults mean the blank form is already filled
                    // before JS runs; the role toggle then only swaps the other
                    // party in when the operator changes their mind.
                    $senderEmployeeId = $asset ? ($senderUser?->employee_id ?? '') : ($operator['employee_id'] ?? '');
                    $senderEntityDefault = $asset ? ($asset?->company?->name ?? '') : ($operator['entity'] ?? '');
                @endphp
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <x-input name="signatory_menyerahkan" label="Nama Penyerah" :value="old('signatory_menyerahkan', $defaultSenderName ?? Auth::user()?->name)" />
                    <x-input name="sender_employee_id" label="NIK / ID Karyawan" :value="old('sender_employee_id', $senderEmployeeId)" />
                    <x-select name="sender_entity" label="{{ $formType === 'JUALBELI' ? 'Entitas PT Penjual *' : 'Entitas Penyerah *' }}" required>
                        <option value="">— pilih entitas —</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->name }}" {{ old('sender_entity', $senderEntityDefault) === $company->name ? 'selected' : '' }}>
                                {{ $company->name }}
                            </option>
                        @endforeach
                        {{-- A company entered before this feature existed, or
                             one that is no longer in master data, must not
                             silently disappear from its own document. --}}
                        @php
                            $currentSender = old('sender_entity', $senderEntityDefault);
                        @endphp
                        @if($currentSender && ! $companies->contains('name', $currentSender))
                            <option value="{{ $currentSender }}" selected>{{ $currentSender }} (tidak ada di master data)</option>
                        @endif
                    </x-select>
                    <x-input name="sender_division" label="Divisi / Jabatan" :value="old('sender_division', $defaultSenderDepartment ?? Auth::user()?->department ?? '')" />
                    <x-input type="email" name="sender_email" label="Email" :value="old('sender_email', $defaultSenderEmail ?? Auth::user()?->email)" />
                    <x-input name="sender_phone" label="No. Telepon" :value="old('sender_phone')" placeholder="N/A" />
                </div>
            </x-card>

            <x-card title="B. Informasi Yang Menerima" class="rounded-[4px] border border-gray-200 dark:border-gray-800">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <x-input name="signatory_menerima" label="Nama Penerima" :value="old('signatory_menerima', $asset?->currentUser?->name ?? '')" />
                    <x-input name="receiver_employee_id" label="NIK / ID Karyawan" :value="old('receiver_employee_id', $asset?->currentUser?->employee_id ?? '')" />
                    <x-select name="receiver_entity" label="{{ $formType === 'JUALBELI' ? 'Entitas PT Pembeli *' : 'Entitas Penerima *' }}" required>
                        <option value="">— pilih entitas —</option>
                        @foreach($companies as $company)
                            <option value="{{ $company->name }}" {{ old('receiver_entity') === $company->name ? 'selected' : '' }}>{{ $company->name }}</option>
                        @endforeach
                        @php($currentReceiver = old('receiver_entity'))
                        @if($currentReceiver && ! $companies->contains('name', $currentReceiver))
                            <option value="{{ $currentReceiver }}" selected>{{ $currentReceiver }} (tidak ada di master data)</option>
                        @endif
                    </x-select>
                    <x-input name="receiver_location" label="Cabang / Lokasi" :value="old('receiver_location', $asset?->location?->name ?? '')" />
                    <x-input name="receiver_division" label="Divisi / Jabatan" :value="old('receiver_division', $asset?->currentUser?->department ?? '')" />
                    <x-input type="email" name="receiver_email" label="Email" :value="old('receiver_email', $asset?->currentUser?->email ?? '')" />
                    <x-input type="tel" name="receiver_phone" label="No. Telepon" :value="old('receiver_phone')" />
                </div>
            </x-card>

            <x-card title="C. Informasi Aset" class="rounded-[4px] border border-gray-200 dark:border-gray-800">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <x-input name="asset_type" label="Jenis Aset" :value="old('asset_type', $asset?->category?->name ?? '')" />
                    <x-input name="asset_brand_model" label="Brand & Model" :value="old('asset_brand_model', trim(($asset?->brand ?? '') . ' ' . ($asset?->model ?? '')))" />
                    <x-input name="asset_serial_number" label="Serial Number" :value="old('asset_serial_number', $asset?->serial_number ?? '')" />
                    <x-input name="asset_tag" label="Asset Tag / Inventory Code" :value="old('asset_tag', $asset?->asset_id ?? '')" />
                    <x-input name="asset_processor" label="Processor" :value="old('asset_processor', $asset?->processor ?? '')" />
                    <x-input name="asset_ram" label="RAM" :value="old('asset_ram', $asset?->ram ?? '')" />
                    <x-input name="asset_storage" label="Storage / Kapasitas" :value="old('asset_storage', $asset?->storage ?? '')" placeholder="Contoh: 512 GB NVMe" />
                    <x-input name="asset_os_version" label="Sistem Operasi" :value="old('asset_os_version', $asset?->os_version ?? '')" />
                    <x-textarea name="notes" label="Catatan" rows="3" :value="old('notes')" class="md:col-span-2" />
                </div>

                {{-- Kelengkapan asset, item per item, the way the paper form asks.
                     A single free-text "Kelengkapan Asset" box could not record
                     "charger yes, mouse no" in any checkable way, and the printed
                     form asks each item as Ada / Tidak Ada. --}}
                @foreach($types as $completenessType)
                    @php($completenessItems = (array) config('documents.kelengkapan.'.$completenessType, []))
                    @if(!empty($completenessItems))
                        <div class="mt-4 border-t border-gray-100 pt-4 dark:border-gray-800" data-kelengkapan-type="{{ $completenessType }}" @if($completenessType !== $formType) hidden @endif>
                            <h4 class="mb-3 text-theme-sm font-semibold text-gray-800 dark:text-white">Kelengkapan Asset</h4>
                            <div class="space-y-2">
                                @foreach($completenessItems as $index => $item)
                                    @php($answer = $completenessType === $formType ? old("kelengkapan.{$index}", 'ada') : 'ada')
                                    @php($needsDetail = stripos($item, 'accessor') !== false || str_contains($item, 'Aksesoris'))
                                    <div class="flex flex-col gap-2 rounded-[4px] border border-gray-100 bg-gray-50 px-3 py-2.5 dark:border-gray-800 dark:bg-gray-900/50 md:flex-row md:items-center md:justify-between">
                                        <span class="text-theme-sm text-gray-700 dark:text-gray-300">{{ $item }}</span>
                                        <div class="flex flex-wrap items-center gap-3 text-theme-xs">
                                            @foreach(['ada' => 'Ada', 'tidak' => 'Tidak Ada'] as $value => $label)
                                                <label class="inline-flex items-center gap-1.5 text-gray-700 dark:text-gray-200">
                                                    <input type="radio" name="kelengkapan[{{ $index }}]" value="{{ $value }}" data-kelengkapan-radio="{{ $index }}" @if($completenessType !== $formType) disabled @endif {{ $answer === $value ? 'checked' : '' }}>
                                                    {{ $label }}
                                                </label>
                                            @endforeach
                                            @if($needsDetail)
                                                {{-- "Ada" alone says nothing about which accessories came in the
                                                     box. Ask for the detail only when the item is present. --}}
                                                <input type="text" name="kelengkapan_detail[{{ $index }}]"
                                                       value="{{ old("kelengkapan_detail.{$index}", '') }}"
                                                       data-kelengkapan-detail="{{ $index }}"
                                                       placeholder="Sebutkan aksesoris, mis. charger + mouse"
                                                       class="min-w-[220px] flex-1 rounded-lg border border-gray-200 bg-white px-3 py-1.5 text-theme-xs text-gray-700 focus:border-brand-300 focus:outline-none focus:ring-2 focus:ring-brand-500/10 dark:border-gray-700 dark:bg-gray-900 dark:text-gray-200 {{ $answer === 'ada' ? '' : 'hidden' }}"
                                                       @if($completenessType !== $formType) disabled @endif>
                                            @endif
                                        </div>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endif
                @endforeach
            </x-card>

            <x-card title="D. Waktu" class="rounded-[4px] border border-gray-200 dark:border-gray-800" id="timing-card">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-3">
                    <x-input type="date" name="handover_date" :label="$formCopy['handover_date']" id="handover-date-label" :value="old('handover_date', now()->toDateString())" />
                    <x-input type="date" name="received_date" :label="$formCopy['received_date']" id="received-date-label" :value="old('received_date')" />
                    <x-input name="purpose" label="Keperluan" :value="old('purpose')" placeholder="Alat Kerja Karyawan Baru" />
                </div>
                <div class="mt-4 grid grid-cols-1 gap-4 md:grid-cols-2" data-jualbeli-only @if($formType !== 'JUALBELI') hidden @endif>
                    <x-input name="sale_value" label="Nilai Jual *" :value="old('sale_value')" placeholder="Rp 5.000.000" />
                    <x-input name="receiver_location" label="Lokasi Serah Aset" :value="old('receiver_location', $asset?->location?->name ?? '')" placeholder="Head Office" />
                </div>
            </x-card>

            <x-card title="E. Pernyataan" class="rounded-[4px] border border-gray-200 dark:border-gray-800">
                <x-textarea name="statement" label="Pernyataan" rows="4" data-default-statement="{{ $formCopy['statement'] }}" :value="old('statement', $formCopy['statement'])" />
            </x-card>

            <x-card title="F. Tanda Tangan" class="rounded-[4px] border border-gray-200 dark:border-gray-800">
                <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
                    <div>
                        <x-input name="user_name" label="Nama Karyawan (User)" :value="old('user_name', $asset?->currentUser?->name ?? '')" placeholder="Nama karyawan pemegang aset" />
                        <p class="mt-1 text-theme-xs text-gray-500">Dipakai otomatis untuk kolom tanda tangan yang tidak Anda pilih di atas.</p>
                    </div>
                    <div>
                        <p class="mt-1 text-theme-xs text-gray-500">Hanya dua kolom: Penyerah dan Penerima. Nama diambil dari kolom A dan B — tidak ada kolom Mengetahui.</p>
                    </div>
                    <x-input type="date" name="signatory_menyerahkan_date" label="Tanggal tanda tangan penyerah" :value="old('signatory_menyerahkan_date', now()->toDateString())" />
                    <x-input type="date" name="signatory_menerima_date" label="Tanggal tanda tangan penerima" :value="old('signatory_menerima_date')" />
                    <div>
                        <label class="mb-1.5 block text-theme-xs font-medium text-gray-700 dark:text-gray-300">Gambar tanda tangan penyerah (opsional)</label>
                        <input type="file" name="signatory_image" accept="image/png,image/jpeg" class="block w-full text-theme-sm text-gray-600 file:mr-3 file:rounded file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-theme-xs file:font-semibold file:text-brand-700 dark:text-gray-300 dark:file:bg-brand-500/10 dark:file:text-brand-300">
                    </div>
                    <div>
                        <label class="mb-1.5 block text-theme-xs font-medium text-gray-700 dark:text-gray-300">Gambar tanda tangan penerima (opsional)</label>
                        <input type="file" name="signatory_receiver_image" accept="image/png,image/jpeg" class="block w-full text-theme-sm text-gray-600 file:mr-3 file:rounded file:border-0 file:bg-brand-50 file:px-3 file:py-2 file:text-theme-xs file:font-semibold file:text-brand-700 dark:text-gray-300 dark:file:bg-brand-500/10 dark:file:text-brand-300">
                    </div>
                </div>
            </x-card>

            @foreach($types as $checklistType)
                @php($checklistItems = (array) config('documents.checklists.'.$checklistType, []))
                @if(!empty($checklistItems))
                    <x-card title="Checklist {{ $checklistType }}" class="rounded-[4px] border border-gray-200 dark:border-gray-800" data-checklist-type="{{ $checklistType }}" :hidden="$checklistType !== $formType">
                        <div class="space-y-3">
                            @foreach($checklistItems as $index => $item)
                                @php($answer = $checklistType === $formType ? old("checklist.{$index}", 'pass') : 'pass')
                                <div class="flex flex-col gap-2 rounded-[4px] border border-gray-100 bg-gray-50 px-3 py-3 dark:border-gray-800 dark:bg-gray-900/50 md:flex-row md:items-center md:justify-between">
                                    <span class="text-theme-sm text-gray-700 dark:text-gray-300">{{ $item }}</span>
                                    <div class="flex gap-3 text-theme-xs">
                                        @foreach(['pass' => 'PASS', 'fail' => 'FAIL', 'na' => 'N/A'] as $value => $label)
                                            <label class="inline-flex items-center gap-1.5 text-gray-700 dark:text-gray-200">
                                                <input type="radio" name="checklist[{{ $index }}]" value="{{ $value }}" @if($checklistType !== $formType) disabled @endif {{ $answer === $value ? 'checked' : '' }}>
                                                {{ $label }}
                                            </label>
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    </x-card>
                @endif
            @endforeach

            <div class="flex justify-end gap-3 pt-2">
                <x-button type="button" variant="secondary" :href="$asset ? route('assets.show', $asset) : route('documents.index')">Cancel</x-button>
                <x-button type="submit" variant="primary">Generate &amp; Preview</x-button>
            </div>
        </form>
    </x-card>
</div>

@push('scripts')
<script src="https://cdn.jsdelivr.net/npm/flatpickr@4.6.13/dist/flatpickr.min.js"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const typeSelect = document.getElementById('document-type');
        const templateSelect = document.querySelector('select[name="template_id"]');
        const handoverLabel = document.getElementById('handover-date-label');
        const receivedLabel = document.getElementById('received-date-label');
        const statement = document.querySelector('textarea[name="statement"]');
        let previousDefaultStatement = statement?.dataset.defaultStatement ?? '';
        const currentRole = () => document.querySelector('input[name="operator_role"]:checked')?.value || 'sender';
        const roleStatementOf = (option) => {
            const role = currentRole() === 'receiver' ? 'Receiver' : 'Sender';
            return option?.dataset['statement'+role] || option?.dataset.statement || '';
        };
        const applyStatement = () => {
            const next = roleStatementOf(typeSelect?.selectedOptions[0]);
            if (statement && (!statement.value.trim() || statement.value === previousDefaultStatement)) {
                statement.value = next;
            }
            previousDefaultStatement = next;
        };

        const syncDocumentType = () => {
            const selectedOption = typeSelect?.selectedOptions[0];
            if (!selectedOption) return;

            const selectedType = selectedOption.value;
            document.querySelectorAll('[data-kelengkapan-type]').forEach((group) => {
                const active = group.dataset.kelengkapanType === selectedType;
                group.hidden = !active;
                group.querySelectorAll('input').forEach((input) => {
                    input.disabled = !active;
                });
            });
            document.querySelectorAll('[data-checklist-type]').forEach((group) => {
                const active = group.dataset.checklistType === selectedType;
                group.hidden = !active;
                group.querySelectorAll('input').forEach((input) => {
                    input.disabled = !active;
                });
            });

            document.querySelectorAll('[data-jualbeli-only]').forEach((group) => {
                group.hidden = selectedType !== 'JUALBELI';
                group.querySelectorAll('input').forEach((input) => {
                    input.disabled = selectedType !== 'JUALBELI';
                });
            });

            if (templateSelect) {
                Array.from(templateSelect.options).forEach((option) => {
                    if (!option.value) return;
                    const hidden = option.dataset.documentType !== selectedType;
                    option.hidden = hidden;
                    option.disabled = hidden;
                });
                if (templateSelect.selectedOptions[0]?.disabled) {
                    templateSelect.value = '';
                }
            }

            if (handoverLabel) handoverLabel.textContent = selectedOption.dataset.handoverLabel ?? '';
            if (receivedLabel) receivedLabel.textContent = selectedOption.dataset.receivedLabel ?? '';

            applyStatement();
        };

        typeSelect?.addEventListener('change', syncDocumentType);
        syncDocumentType();

        // Accessories with "Ada" need to say which accessories. Show the free
        // text only for that item, and only inside the active document type.
        const syncKelengkapanDetails = (radio) => {
            const group = radio?.closest('[data-kelengkapan-type]');
            const detail = group?.querySelector(`[data-kelengkapan-detail="${radio.dataset.kelengkapanRadio}"]`);
            if (detail) {
                detail.classList.toggle('hidden', radio.value !== 'ada');
                if (radio.value !== 'ada') detail.value = '';
            }
        };
        document.querySelectorAll('input[data-kelengkapan-radio]').forEach((radio) => {
            if (radio.checked) syncKelengkapanDetails(radio);
            radio.addEventListener('change', () => {
                if (radio.checked) syncKelengkapanDetails(radio);
            });
        });

        // Blank document: the operator says which side of the FAT they are, and
        // that side is filled from their profile. The other side stays blank so
        // the other person is typed rather than silently copied from the admin.
        const roleCard = document.getElementById('party-role-card');
        if (roleCard) {
            const operator = (() => {
                try { return JSON.parse(roleCard.dataset.operator || '{}'); }
                catch (e) { return {}; }
            })();

            const fill = (prefix, nameField, onlyEmpty) => {
                const fields = {
                    [nameField]: operator.name,
                    [`${prefix}_employee_id`]: operator.employee_id,
                    [`${prefix}_division`]: operator.division,
                    [`${prefix}_email`]: operator.email,
                [`${prefix}_location`]: operator.location,
                };

                Object.entries(fields).forEach(([name, value]) => {
                    const input = document.querySelector(`[name="${name}"]`);
                    if (input && value && (!onlyEmpty || !input.value.trim())) {
                        input.value = value;
                    }
                });

                const entity = document.querySelector(`[name="${prefix}_entity"]`);
                if (entity && operator.entity) {
                    let option = Array.from(entity.options).find((o) => o.value === operator.entity);
                    if (!option) {
                        option = new Option(operator.entity, operator.entity);
                        entity.add(option);
                    }
                    if (!onlyEmpty || !entity.value) {
                        entity.value = operator.entity;
                    }
                }
            };

            // The side that is NOT chosen must be empty. Otherwise both
            // signature boxes silently carry the administrator's name.
            const clear = (prefix, nameField) => {
                [`${prefix}_employee_id`, `${prefix}_division`, `${prefix}_email`, `${prefix}_phone`, `${prefix}_location`, nameField]
                    .forEach((name) => {
                        const input = document.querySelector(`[name="${name}"]`);
                        if (input) input.value = '';
                    });
                const entity = document.querySelector(`[name="${prefix}_entity"]`);
                if (entity) entity.value = '';
            };

            const setField = (name, value) => {
                const input = document.querySelector(`[name="${name}"]`);
                if (input) input.value = value ?? '';
            };

            const checkedRole = () => roleCard.querySelector('input[name="operator_role"]:checked')?.value || 'sender';

            // Mirror the two signature columns of the PDF, so the operator sees
            // the swap before signing rather than after: the document is printed
            // from these exact two values.
            const updatePreview = () => {
                const read = (name) => document.querySelector(`[name="${name}"]`)?.value.trim() || '—';
                const sender = document.getElementById('preview-sender');
                const receiver = document.getElementById('preview-receiver');
                if (sender) sender.textContent = read('signatory_menyerahkan');
                if (receiver) receiver.textContent = read('signatory_menerima');
            };

            ['signatory_menyerahkan', 'signatory_menerima'].forEach((name) => {
                document.querySelector(`[name="${name}"]`)?.addEventListener('input', updatePreview);
            });

            // The employee always takes the side the operator did not choose.
            // Both signature names then come from the A/B party fields, so a
            // change of role can never leave the administrator's name on both.
            const syncEmployee = () => {
                const employeeName = document.querySelector('[name="user_name"]')?.value.trim() || '';
                setField(checkedRole() === 'sender' ? 'signatory_menerima' : 'signatory_menyerahkan', employeeName);
            };

            const applyRole = (role, onlyEmpty) => {
                if (role === 'sender') {
                    fill('sender', 'signatory_menyerahkan', onlyEmpty);
                    if (!onlyEmpty) {
                        clear('receiver', 'signatory_menerima');
                        syncEmployee();
                    }
                } else {
                    fill('receiver', 'signatory_menerima', onlyEmpty);
                    if (!onlyEmpty) {
                        clear('sender', 'signatory_menyerahkan');
                        syncEmployee();
                    }
                }

                if (!onlyEmpty) applyStatement();
                updatePreview();
            };

            applyRole(checkedRole(), true);
            updatePreview();

            roleCard.querySelectorAll('input[name="operator_role"]').forEach((radio) => {
                radio.addEventListener('change', () => {
                    if (radio.checked) applyRole(radio.value, false);
                });
            });

            document.querySelector('[name="user_name"]')?.addEventListener('input', () => {
                // Runs on the blank form too, where there is no role picker: the
            // employee typed into user_name still fills the opposite signature
            // box instead of leaving both empty.
            syncEmployee();
                updatePreview();
            });
        }

        if (typeof window.flatpickr === 'function') {
            window.flatpickr('input[type="date"]', {
                dateFormat: 'Y-m-d',
            });
        }
    });
</script>
@endpush

@endsection