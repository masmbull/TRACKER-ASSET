{{--
    Body of every generated asset document.

    Two people, not four. The office's paper form names the sender and receiver
    once each; the old renderer printed a second differently-shaped party table
    on top of it. The role order and section letters follow the sheet for each
    variant, and the shared visual language lives in layout.blade.php so this
    partial only decides *what* is printed, never how it looks.
--}}
@php
    $variant = $variant ?? 'fat';

    $parties = $document['parties'] ?? [];
    $sender = (array) ($parties['sender'] ?? []);
    $receiver = (array) ($parties['receiver'] ?? []);
    $asset = $document['asset'] ?? [];
    $handover = $document['handover'] ?? [];
    $sign = $document['signatories'] ?? [];
    $kelengkapan = (array) ($document['kelengkapan'] ?? []);
    $kelengkapanDetail = (array) ($document['kelengkapan_detail'] ?? []);
    // Prefer the top-level `$copy` view var; fall back to the nested payload
    // copy DocumentGenerationService embeds. Without this, type-specific date
    // labels (REPAIR "Tanggal Penyerahan ke IT", etc.) silently fell back to
    // generic FAT wording on every generated PDF.
    $copyView = (array) ($copy ?? $document['copy'] ?? []);

    $blank = static fn ($v) => filled($v) ? $v : '-';

    // Which column is IT. The payload decides it from the people themselves, so
    // a return ("the employee hands it back, IT receives") does not print the
    // employee under a fixed "(IT)" caption. Defaults keep old payloads working.
    $senderIsIt = (bool) ($sender['is_it'] ?? true);
    $receiverIsIt = (bool) ($receiver['is_it'] ?? false);
    $partyRole = static fn (bool $isIt, string $letter, string $base) => [
        $letter.'. '.$base.($isIt ? ' (IT)' : ' (USER)'),
        $isIt ? 'Nama PIC IT' : 'Nama Karyawan',
    ];

    // [heading, name label, party data, asset letter, time letter, statement letter]
    $roles = [
        'fat' => [
            [...$partyRole($senderIsIt, 'A', 'INFORMASI PENYERAH'), $sender],
            [...$partyRole($receiverIsIt, 'B', 'INFORMASI PENERIMA'), $receiver],
            'C', 'D', 'E',
        ],
        'bast' => [
            [...$partyRole($receiverIsIt, 'A', 'INFORMASI PENERIMA ASET'), $receiver],
            [...$partyRole($senderIsIt, 'B', 'INFORMASI PENYERAH ASET'), $sender],
            'C', 'D', 'E',
        ],
        'assignment' => [
            ['A. INFORMASI YANG MENYERAHKAN', 'Nama Penyerah', $sender],
            ['B. INFORMASI PENERIMA', 'Nama Penerima', $receiver],
            'C', 'D', 'E',
        ],
        'repair' => [
            ['A. USER / PEMILIK PERANGKAT', 'Nama User', $receiver],
            ['B. PENERIMA PERANGKAT (IT)', 'Nama PIC IT', $sender],
            'C', 'D', 'E',
        ],
        'disposal' => [
            ['A. PIHAK PENGAJU', 'Nama Pengaju', $sender],
            ['B. PIHAK PENERIMA / VERIFIKATOR', 'Nama Verifikator', $receiver],
            'C', 'D', 'E',
        ],
        'jualbeli' => [
            ['A. INFORMASI PT PENJUAL', 'PIC Penjual', $sender],
            ['B. INFORMASI PT PEMBELI', 'PIC Pembeli', $receiver],
            'C', 'D', 'E',
        ],
    ];

    [$firstRole, $secondRole, $assetLetter, $timeLetter, $statementLetter] = $roles[$variant] ?? $roles['fat'];

    // Who signs in each column. The left column holds the receiver's data and
    // the right column the sender's, but "receiver" means different things per
    // document: on a REPAIR the user hands the device in and IT receives it, so
    // the FAT wording ("User / Penerima") would have both roles backwards.
    //
    // FAT and BAST name IT where IT actually stands: the caption used to be
    // fixed, so on a return the signature block said "IT / Penyerah" above the
    // employee and "User / Penerima" above the IT person.
    $signRoles = [
        'fat' => [
            $receiverIsIt ? 'IT / Penerima Aset' : 'User / Penerima Aset',
            $senderIsIt ? 'IT / Penyerah Aset' : 'User / Penyerah Aset',
        ],
        'bast' => [
            $receiverIsIt ? 'IT / Penerima Aset' : 'Penerima Aset (Karyawan)',
            $senderIsIt ? 'Penyerah Aset (PIC IT)' : 'Penyerah Aset (Karyawan)',
        ],
        'assignment' => ['Penerima', 'Penyerah'],
        'repair' => ['User / Pemilik Perangkat', 'IT / Penerima Perangkat'],
        'disposal' => ['Verifikator / Penerima', 'Pihak Pengaju'],
        'jualbeli' => ['PT Pembeli (PIC)', 'PT Penjual (PIC)'],
    ];
    [$receiverSignRole, $senderSignRole] = $signRoles[$variant] ?? $signRoles['fat'];

    $timeHeadings = [
        'fat' => 'WAKTU SERAH TERIMA',
        'bast' => 'WAKTU SERAH TERIMA',
        'repair' => 'WAKTU PERBAIKAN',
        'disposal' => 'WAKTU PENGHAPUSAN',
        'jualbeli' => 'WAKTU JUAL BELI',
        'assignment' => 'WAKTU SERAH TERIMA',
    ];
    $timeHeading = $timeHeadings[$variant] ?? 'WAKTU SERAH TERIMA';
    $checklistHeading = match ($variant) {
        'repair' => 'CHECKLIST PERBAIKAN',
        'disposal' => 'CHECKLIST PENGHAPUSAN',
        'bast' => 'CHECKLIST BAST',
        'jualbeli' => 'CHECKLIST JUAL BELI',
        default => 'CHECKLIST FAT',
    };
@endphp

@foreach([$firstRole, $secondRole] as [$heading, $nameLabel, $party])
<table class="form">
    <tr><th class="section-head" colspan="2">{{ $heading }}</th></tr>
    <tr><td class="label">{{ $nameLabel }}</td><td>{{ $blank($party['name'] ?? null) }}</td></tr>
    <tr><td class="label">NIK / ID Karyawan</td><td>{{ $blank($party['employee_id'] ?? null) }}</td></tr>
    <tr><td class="label">Entitas / Cabang</td><td>{{ $blank($party['entity'] ?? null) }}</td></tr>
    <tr><td class="label">Divisi / Jabatan</td><td>{{ $blank($party['division'] ?? null) }}</td></tr>
    <tr><td class="label">Email</td><td>{{ $blank($party['email'] ?? null) }}</td></tr>
    <tr><td class="label">No. Telepon</td><td>{{ $blank($party['phone'] ?? null) }}</td></tr>
</table>
@endforeach

{{-- Asset identity and specification --}}
<table class="form">
    <tr><th class="section-head" colspan="2">{{ $assetLetter }}. INFORMASI ASET</th></tr>
    <tr><td class="label">Jenis Aset</td><td>{{ $blank(($asset['type'] ?? null) ?: ($asset['category'] ?? null)) }}</td></tr>
    <tr><td class="label">Brand &amp; Model</td><td>{{ $blank($asset['brand_model'] ?? null) }}</td></tr>
    <tr><td class="label">Serial Number</td><td>{{ $blank($asset['serial'] ?? null) }}</td></tr>
    <tr><td class="label">Asset Tag / Inventory Code</td><td>{{ $blank($asset['tag'] ?? null) }}</td></tr>
    <tr><td class="label">Processor</td><td>{{ $blank($asset['processor_detail'] ?? null) }}</td></tr>
    <tr><td class="label">RAM</td><td>{{ $blank($asset['ram_detail'] ?? null) }}</td></tr>
    <tr><td class="label">Storage / Kapasitas</td><td>{{ $blank($asset['storage_detail'] ?? null) }}</td></tr>
    @if(filled($asset['os_version'] ?? null))
        <tr><td class="label">Sistem Operasi</td><td>{{ $asset['os_version'] }}</td></tr>
    @endif
    @if(filled($document['notes'] ?? null))
        <tr><td class="label">Catatan</td><td>{{ $document['notes'] }}</td></tr>
    @endif
</table>

{{-- Physical completeness, two items per row to keep the sheet to one page --}}
@if($kelengkapan)
<table class="form completeness-grid">
    <tr><th class="section-head" colspan="4">KELENGKAPAN ASET</th></tr>
    @foreach(collect($kelengkapan)->chunk(2) as $chunk)
        <tr>
            @foreach($chunk as $item => $answer)
                <td class="label">{{ $item }}</td>
                <td>
                    {{ $answer === 'ada' ? 'Ada' : ($answer === 'tidak' ? 'Tidak Ada' : '-') }}
                    @if($answer === 'ada' && filled($kelengkapanDetail[$item] ?? null))
                        <span class="detail">- {{ $kelengkapanDetail[$item] }}</span>
                    @endif
                </td>
            @endforeach
            @if($chunk->count() === 1)
                <td class="label"></td><td></td>
            @endif
        </tr>
    @endforeach
</table>
@endif

{{-- Acceptance / setup / condition checklist, two per row --}}
@if(!empty($document['checklist']))
<table class="form checklist-grid">
    <tr><th class="section-head" colspan="4">{{ $checklistHeading ?? 'CHECKLIST' }}</th></tr>
    @foreach(collect($document['checklist'])->chunk(2) as $chunk)
        <tr>
            @foreach($chunk as $check)
                @php
                    $result = $check['result'] ?? 'na';
                @endphp
                <td>{{ $check['item'] }}</td>
                <td class="check-cell {{ $result === 'fail' ? 'fail' : ($result === 'pass' ? 'pass' : '') }}">
                    {{ ['pass' => 'YA / PASS', 'fail' => 'TIDAK / FAIL', 'na' => 'N/A'][$result] ?? 'N/A' }}
                </td>
            @endforeach
            @if($chunk->count() === 1)
                <td></td><td></td>
            @endif
        </tr>
    @endforeach
</table>
@endif

{{-- Timing --}}
<table class="form">
    <tr><th class="section-head" colspan="2">{{ $timeLetter }}. {{ $timeHeading }}</th></tr>
    <tr><td class="label">{{ $copyView['handover_date'] ?? 'Tanggal Penyerahan' }}</td><td>{{ $blank($handover['date_long'] ?? ($handover['date'] ?? null)) }}</td></tr>
    <tr><td class="label">{{ $copyView['received_date'] ?? 'Tanggal Diterima' }}</td><td>{{ $blank($handover['received_long'] ?? ($handover['received_date'] ?? null)) }}</td></tr>
    {{-- The form asks for a "Keperluan" on every document; without this row the
         answer was collected, stored in the payload and never printed. --}}
    @if(filled($handover['purpose'] ?? null))
        <tr><td class="label">Keperluan</td><td>{{ $handover['purpose'] }}</td></tr>
    @endif
    @if($variant === 'jualbeli')
        <tr><td class="label">Nilai Jual</td><td>{{ $blank($document['sale_value'] ?? null) }}</td></tr>
    @endif
    @if(filled($document['location'] ?? null))
        <tr><td class="label">Lokasi</td><td>{{ $document['location'] }}</td></tr>
    @endif
</table>

{{-- Statement / legal clause --}}
@php
    // `??` alone let an empty string through, so the clause section printed
    // blank - the one part of the sheet that carries legal weight.
    $statementText = trim((string) ($document['statement'] ?? '')) ?: trim((string) ($copyView['statement'] ?? ''));
@endphp
<table class="form">
    <tr><th class="section-head" colspan="2">{{ $statementLetter }}. PERNYATAAN / KLAUSUL</th></tr>
    <tr><td class="statement" colspan="2">{{ $statementText !== '' ? $statementText : '-' }}</td></tr>
</table>

{{-- Signatures. The two columns follow the same A/B order as the party
     sections above, so the first name read in the table is the first box
     signed: BAST and REPAIR open with the receiver, the others with the
     sender. The names themselves come from the role the operator picked -
     "Saya yang menyerahkan" fills the sender box, "Saya yang menerima" the
     receiver box - never from the signed-in administrator by default. --}}
@php
    $receiverCell = [
        'role' => $receiverSignRole,
        'image' => $document['receiver_signature_image_data'] ?? null,
        'name' => $sign['menerima'] ?? $receiver['name'] ?? null,
        'date' => $sign['menerima_date'] ?? null,
    ];
    $senderCell = [
        'role' => $senderSignRole,
        'image' => $document['signature_image_data'] ?? null,
        'name' => $sign['menyerahkan'] ?? $sender['name'] ?? null,
        'date' => $sign['menyerahkan_date'] ?? null,
    ];
    $signCells = in_array($variant, ['bast', 'repair'], true)
        ? [$receiverCell, $senderCell]
        : [$senderCell, $receiverCell];

    // A box with no date is normal - the operator often leaves it blank - but
    // printing "-" under a name reads as a broken field. The document's own
    // date is the honest fallback: it is the date this handover is recorded on.
    $fallbackSignDate = $document['signature_date'] ?? null;
@endphp
<table class="sign-grid">
    <tr>
        <th colspan="2">TANDA TANGAN DAN PENERIMAAN</th>
    </tr>
    <tr>
        @foreach($signCells as $cell)
            <td>
                <div class="sign-cell-role">{{ $cell['role'] }}</div>
                <div class="sign-cell-space">
                    @if(!empty($cell['image']))
                        <img class="sign-cell-image" src="{{ $cell['image'] }}" alt="">
                    @endif
                </div>
                <div class="sign-cell-line"></div>
                <div class="sign-cell-name">{{ $blank($cell['name']) }}</div>
                <div class="sign-cell-date">{{ $cell['date'] ?: $fallbackSignDate }}</div>
            </td>
        @endforeach
    </tr>
</table>
