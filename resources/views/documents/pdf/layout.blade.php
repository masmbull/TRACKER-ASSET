<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="utf-8">
{{--
    Shared A4 shell for every generated document.

    The office's paper form is a single sheet: a compact letterhead, a titled
    cover band, then the body sections and one signature block. This shell owns
    only that chrome - the body is rendered by the type template. Keeping the
    density deliberate (8-10 px, tight rows, no spacer rows) is what lets the
    whole form fit on one A4 page instead of spilling a signature onto page two.
--}}
<style>
    @page { size: A4 portrait; margin: 10mm 11mm; }
    * { box-sizing: border-box; }
    body {
        font-family: DejaVu Sans, sans-serif;
        font-size: 8.5px;
        color: #1f2937;
        line-height: 1.3;
        margin: 0;
    }

    /* ---- Letterhead ----
       Professional letterhead: logo, company name, legal entities, document title.
       Improved hierarchy and spacing for a clean official look. */
    .letterhead {
        width: 100%; border-collapse: collapse;
        border-top: 3px solid #7f1d1d;
        border-bottom: 2px solid #b91c1c;
        padding: 10px 0 12px;
        margin-bottom: 12px;
        background: #fafafa;
    }
    .letterhead td { border: 0; padding: 0; vertical-align: middle; }
    .logo-cell { width: 72px; padding: 8px 10px; background: #7f1d1d; text-align: center; }
    .logo-cell img { width: 56px; height: auto; display: block; margin: 0 auto; filter: drop-shadow(0 2px 4px rgba(0,0,0,0.2)); }
    .entities { padding-left: 14px; }
    .entities .company-name {
        font-size: 11px; font-weight: 800; color: #111827;
        text-transform: uppercase; letter-spacing: .02em; line-height: 1.3;
        margin-bottom: 3px;
    }
    .entities .company-name::before { content: "[*] "; color: #7f1d1d; font-size: 9px; }
    .entities .legal {
        font-size: 8px; font-weight: 600; line-height: 1.4; color: #374151;
    }
    .entities .legal::before { content: ">> "; color: #b91c1c; font-weight: 800; }
    .entities .tagline {
        margin-top: 5px; font-size: 7.2px; color: #6b7280;
        text-transform: uppercase; letter-spacing: .08em;
    }
    .entities .tagline::before { content: "> "; color: #b91c1c; }
    .doc-title { text-align: right; width: 40%; padding-right: 10px; }
    .doc-title .badge {
        display: inline-block; margin-bottom: 4px; padding: 2px 8px;
        border: 1px solid #fecaca; background: #fef2f2;
        font-size: 7px; font-weight: 800; color: #7f1d1d;
        text-transform: uppercase; letter-spacing: .08em;
    }
    .doc-title .badge::before { content: "[#] "; font-size: 6px; }
    .doc-title h1 {
        margin: 0 0 5px; padding-bottom: 4px; border-bottom: 2px solid #b91c1c;
        font-size: 12px; font-weight: 800; color: #111827;
        text-transform: uppercase; letter-spacing: .03em;
    }
    .doc-title h1::before { content: "[=] "; color: #7f1d1d; }
    .doc-meta { width: 100%; border-collapse: collapse; border: 1px solid #d1d5db; background: #f9fafb; }
    .doc-meta td { border: 0; padding: 2px 8px; font-size: 7.8px; line-height: 1.4; }
    .doc-meta td.meta-label { width: 28%; color: #6b7280; text-align: left; font-weight: 600; }
    .doc-meta td.meta-value { color: #111827; text-align: right; font-weight: 700; }

    .intro {
        font-size: 8.2px; color: #4b5563; text-align: justify;
        border-left: 3px solid #b91c1c; padding: 4px 0 4px 10px; margin-bottom: 10px;
        background: #f9fafb;
    }

    /* ---- Tables ---- */
    table.form { width: 100%; border-collapse: collapse; margin-bottom: 5px; }
    table.form th, table.form td {
        border: 1px solid #cbd5e1; padding: 2px 6px;
        text-align: left; vertical-align: top;
    }
    table.form th.section-head {
        background: #eef2f7; color: #1e293b;
        font-size: 8.5px; font-weight: 800; letter-spacing: .04em; text-transform: uppercase;
        padding: 3px 6px; border-color: #94a3b8;
    }
    table.form td.label { width: 33%; color: #475569; background: #f8fafc; font-weight: 600; }
    .pass { color: #047857; font-weight: bold; }
    .fail { color: #b91c1c; font-weight: bold; }
    .statement { text-align: justify; line-height: 1.35; font-size: 8px; }
    .detail { color: #b91c1c; font-size: 7.2px; font-style: italic; }
    .check-cell { width: 14%; text-align: center; font-size: 7.8px; }

    /* ---- Signatures ---- */
    .sign-grid { width: 100%; border-collapse: collapse; margin-top: 8px; }
    .sign-grid th {
        border: 1px solid #94a3b8; background: #eef2f7;
        font-weight: 800; text-align: center; font-size: 8.5px;
        text-transform: uppercase; letter-spacing: .04em; color: #1e293b; padding: 4px;
    }
    .sign-grid td { border: 1px solid #94a3b8; width: 33.33%; height: 110px; vertical-align: top; padding: 8px 10px; }
    .sign-cell-role { font-size: 8.5px; font-weight: 700; color: #334155; margin-bottom: 4px; }
    .sign-cell-dashed { border-bottom: 1px dashed #94a3b8; margin: 10px 0 6px; height: 1px; }
    .sign-cell-name { font-size: 9.5px; font-weight: 700; text-align: center; color: #111827; margin-top: 4px; }
    .sign-cell-date { font-size: 7.5px; color: #64748b; text-align: center; }
    .sign-cell-image { display: block; height: 42px; max-width: 100%; margin: 4px auto; }

    /* Footer stays on the single page. */
    .footer {
        margin-top: 6px; padding-top: 3px; border-top: 1px solid #e2e8f0;
        font-size: 7px; color: #94a3b8; text-align: center;
    }
    .section-head, table.form, .sign-grid, .sign-grid tr { page-break-inside: avoid; }
</style>
</head>
<body>
@php
    // Handle logo: use company logo if available and file exists, else default MITO logo
    $logoPath = $document['company_logo'] ?? null;
    $logoFile = null;
    
    if ($logoPath) {
        // Try multiple possible paths
        $possiblePaths = [
            public_path($logoPath),                                    // public/images/...
            storage_path('app/public/' . $logoPath),                   // storage/app/public/...
            public_path('storage/' . $logoPath),                       // public/storage/... (symlink)
        ];
        
        foreach ($possiblePaths as $path) {
            if (is_file($path)) {
                $logoFile = $path;
                break;
            }
        }
    }
    
    // Fallback to default logo
    if (! $logoFile) {
        $logoFile = public_path('images/mito-logo-pdf.png');
    }
    
    $logoUri = 'data:image/png;base64,'.base64_encode(file_get_contents($logoFile));
    
    // Company name from asset's company or fallback
    $companyName = $document['company'] ?? 'PT. MAHAKARYA SUKSES INDONESIA';
    
    // Entities list - exclude the main company name to avoid duplication
    $entities = array_values(array_filter((array) config('documents.entities', []), function($e) use ($companyName) {
        return strcasecmp($e, $companyName) !== 0;
    }));
@endphp

<table class="letterhead">
    <tr>
        <td class="logo-cell"><img src="{{ $logoUri }}" alt="{{ $companyName }}"></td>
        <td class="entities">
            <div class="company-name">{{ $companyName }}</div>
            @if(count($entities) > 0)
                @foreach($entities as $entity)
                    <div class="legal">{{ $entity }}</div>
                @endforeach
            @endif
            <div class="tagline">IT Asset Management | Formulir Terkendali</div>
        </td>
        <td class="doc-title">
            <span class="badge">Formulir Resmi</span>
            <h1>@yield('title')</h1>
            <table class="doc-meta">
                <tr>
                    <td class="meta-label">No.</td>
                    <td class="meta-value">{{ $document['number'] }}</td>
                </tr>
                <tr>
                    <td class="meta-label">Tanggal</td>
                    <td class="meta-value">{{ $document['date_long'] ?? $document['date'] }}</td>
                </tr>
                @if(filled($document['nomor_surat'] ?? null) && $document['nomor_surat'] !== $document['number'])
                    <tr>
                        <td class="meta-label">No. Surat</td>
                        <td class="meta-value">{{ $document['nomor_surat'] }}</td>
                    </tr>
                @endif
            </table>
        </td>
    </tr>
</table>

<div class="intro">
    Form ini dibuat secara resmi untuk mencatat, mengontrol, dan memonitor proses peminjaman aset Teknologi Informasi milik perusahaan, yang dipinjam oleh karyawan untuk keperluan operasional, proyek, atau kegiatan resmi perusahaan.
</div>

@yield('content')

<div class="footer">
    Dokumen ini dihasilkan otomatis oleh {{ config('app.name') }} pada {{ now()->translatedFormat('d M Y H:i') }} WIB.
</div>
</body>
</html>
