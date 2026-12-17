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
        font-size: 9px;
        color: #1f2937;
        line-height: 1.35;
        margin: 0;
    }

    /* ---- Letterhead ----
       One compact band: MITO red accent, logo tile, the legal entities in a
       readable hierarchy, and the title with its own meta card. No unicode
       glyphs here - DejaVu Sans in Dompdf renders some of them as "?". */
    .letterhead {
        width: 100%; border-collapse: collapse;
        border-top: 4px solid #DC2626;
        border-bottom: 0;
        padding: 8px 0 0;
        margin-bottom: 0;
        background: #FFFFFF;
    }
    .letterhead-rule {
        height: 1px; margin: 5px 0 7px;
        background: #DC2626;
    }
    .letterhead td { border: 0; vertical-align: top; }
    .letterhead td.logo-cell {
        width: 78px; padding: 8px 10px; background: #DC2626;
        text-align: center; vertical-align: middle;
    }
    .logo-cell img {
        max-width: 58px; max-height: 40px; width: auto; height: auto;
        display: block; margin: 0 auto;
    }
    .letterhead td.entities { padding-left: 14px; vertical-align: middle; }
    /* One flat block: every entity in the letterhead reads with the same
       weight and size. The old split (one big bold "hero" line, the rest
       small) made the first name look like it mattered more than the others,
       which is not true of the group. */
    .entities .entity-name {
        font-size: 9px; line-height: 1.45;
        text-transform: uppercase; letter-spacing: .04em;
        font-weight: 600; color: #6B7280;
    }
    .entities .entity-name.company-name {
        font-size: 11px; line-height: 1.35;
        font-weight: 800; color: #111827; margin-bottom: 2px;
    }
    .entities .legal-group { margin: 0; }
    .footer-tagline {
        text-transform: uppercase; letter-spacing: .08em;
    }
    .letterhead td.doc-title {
        width: 40%; padding-right: 10px;
        text-align: right; vertical-align: middle;
    }
    .doc-title-content { display: inline-block; max-width: 100%; text-align: right; }
    .doc-title h1 {
        margin: 0 0 5px; padding-bottom: 4px; border-bottom: 2px solid #DC2626;
        font-size: 12px; font-weight: 800; color: #111827;
        text-transform: uppercase; letter-spacing: .03em;
    }
    /* Shrink-wrapped and pushed right, so label and value sit next to each
       other under the title instead of being flung to opposite ends of the
       column. The old width:100% left a ~100px hole between them. */
    .doc-meta {
        width: auto; max-width: 100%; margin-left: auto;
        border-collapse: collapse; border: 0; background: transparent;
    }
    .doc-meta td { border: 0; padding: 1.5px 0; font-size: 9px; line-height: 1.35; }
    .doc-meta td.meta-label { color: #6B7283; text-align: right; font-weight: 600; padding-right: 9px; }
    .doc-meta td.meta-value { color: #111827; text-align: right; font-weight: 700; }

    .intro {
        font-size: 8.2px; color: #4b5563; text-align: justify;
        border-left: 3px solid #DC2626; padding: 4px 0 4px 10px; margin-bottom: 10px;
        background: #f9fafb;
    }

    /* ---- Tables ----
       A form, not a spreadsheet: soft dividers, a quiet label column and one
       brand accent per section head. Heavy slate borders everywhere made the
       sheet read as a raw database dump. */
    table.form {
        width: 100%; border-collapse: collapse; margin-bottom: 6px;
        border: 1px solid #E4E7EC;
    }
    table.form th, table.form td {
        border: 1px solid #EAECF0; padding: 3.5px 8px;
        text-align: left; vertical-align: top; color: #101828;
    }
    table.form th.section-head {
        background: #F9FAFB; color: #101828;
        font-size: 8.4px; font-weight: 800; letter-spacing: .06em; text-transform: uppercase;
        padding: 3.5px 7px;
        border-color: #E4E7EC;
        border-left: 3px solid #DC2626;
    }
    table.form td.label {
        width: 33%; color: #475467; background: #FCFCFD; font-weight: 600;
        font-size: 7.9px; letter-spacing: .015em;
    }
    .pass { color: #047857; font-weight: bold; }
    .fail { color: #DC2626; font-weight: bold; }
    .statement { text-align: justify; line-height: 1.45; font-size: 8px; color: #344054; }
    .detail { color: #DC2626; font-size: 7.2px; font-style: italic; }
    .check-cell { width: 14%; text-align: center; font-size: 7.8px; }

    /* ---- Signatures ----
       The box is the part people actually sign, so it gets real space: role
       caption, room for the signature image, a dotted line, the name and the
       date - in that order, top to bottom. */
    .sign-grid { width: 100%; border-collapse: collapse; margin-top: 10px; }
    .sign-grid th {
        border: 1px solid #FECACA; background: #FEF2F2;
        font-weight: 800; text-align: center; font-size: 8.5px;
        text-transform: uppercase; letter-spacing: .08em; color: #B42318; padding: 4px;
    }
    .sign-grid td {
        border: 1px solid #E4E7EC; width: 50%; height: 108px;
        vertical-align: top; padding: 8px 12px 7px; background: #FFFFFF;
    }
    .sign-cell-role {
        font-size: 7.6px; font-weight: 700; color: #667085;
        text-transform: uppercase; letter-spacing: .04em;
    }
    .sign-cell-space { height: 38px; }
    .sign-cell-image { display: block; height: 36px; max-width: 100%; margin: 2px auto 0; }
    .sign-cell-line { border-bottom: 1px dotted #98A2B3; height: 1px; margin: 3px 0 5px; }
    .sign-cell-name { font-size: 9.5px; font-weight: 700; text-align: center; color: #101828; }
    .sign-cell-date { font-size: 7.5px; color: #667085; text-align: center; margin-top: 1px; }

    /* Footer stays on the single page. */
    .footer {
        margin-top: 6px; padding-top: 3px; border-top: 1px solid #e2e8f0;
        font-size: 7px; color: #94a3b8; text-align: center;
    }

    .document-form { font-size: 8.5px; line-height: 1.28; }
    .document-form .letterhead {
        /* The base rule promises a MITO red accent on the top edge; zeroing
           it here left every sheet with a plain white top and the accent
           existed only on paper. Keep the bottom edge off - the .letterhead-rule
           below the band already draws that line - and keep the band tight. */
        border-top: 4px solid #DC2626; border-bottom: 0;
        padding: 6px 0 0; margin-bottom: 0;
    }
    .document-form .letterhead td.logo-cell { width: 75px; padding: 8px; }
    .document-form .letterhead td.doc-title { width: 40%; padding-right: 7px; }
    .document-form .doc-title h1 {
        font-size: 12px; line-height: 1.2;
        padding-bottom: 3px; border-bottom: 2px solid #DC2626;
    }
    .document-form .intro { font-size: 8.6px; padding-top: 4px; padding-bottom: 4px; margin-bottom: 6px; }
    .document-form table.form { table-layout: fixed; margin-bottom: 5px; }
    .document-form table.form th,
    .document-form table.form td { padding: 3px 7px; line-height: 1.3; }
    .document-form table.form th.section-head {
        padding: 3px 6px; background: #F9FAFB; border-color: #E4E7EC;
        border-left: 3px solid #DC2626;
        font-size: 8.4px; line-height: 1.2;
    }
    .document-form table.form td.label { width: 34%; background: #FCFCFD; }
    .document-form table.form.completeness-grid td.label { width: 19%; }
    .document-form table.form.completeness-grid td:nth-child(2),
    .document-form table.form.completeness-grid td:nth-child(4) { width: 31%; }
    .document-form table.form.checklist-grid td.check-cell { width: 14%; }
    .document-form .statement { font-size: 8.2px; line-height: 1.25; }
    .document-form .sign-grid { margin-top: 6px; }
    .document-form .sign-grid th { padding: 3.5px; font-size: 8.5px; }
    .document-form .sign-grid td { height: 92px; padding: 7px 10px 6px; }
    .document-form .sign-cell-space { height: 32px; }
    .document-form .sign-cell-image { height: 30px; }
    .document-form .footer { margin-top: 4px; }
    .document-form .footer-accent {
        width: 48px; height: 2px; border-collapse: collapse; margin: 0 auto 4px;
    }
    .document-form .footer-accent td { height: 2px; padding: 0; border: 0; }
    .document-form .footer-accent .accent-red { width: 24px; background: #DC2626; }
    .document-form .footer-accent .accent-gray { width: 16px; background: #CBD5E1; }
    .document-form .footer-accent .accent-light { width: 8px; background: #E5E7EB; }
    .document-bast { font-size: 9px; line-height: 1.3; }
    .document-bast .doc-title h1 { font-size: 12.5px; }
    .document-bast table.form th,
    .document-bast table.form td { padding: 2px 6px; line-height: 1.25; }
    .document-bast table.form th.section-head {
        padding: 3px 6px; font-size: 8.8px; line-height: 1.2;
    }
    .document-bast .statement { font-size: 8.6px; line-height: 1.3; }
    .document-bast .sign-grid { margin-top: 5px; }
    .document-bast .sign-grid th { padding: 4px; font-size: 8.8px; }
    .document-bast .sign-grid td { height: 100px; padding: 7px 9px; }
    .document-bast .sign-cell-role { font-size: 8.5px; margin-bottom: 3px; }
    .document-bast .sign-cell-dashed { margin: 8px 0 6px; }
    .document-bast .sign-cell-image { height: 40px; }
    .document-bast .sign-cell-name { font-size: 9px; margin-top: 3px; }

    .section-head, table.form, .sign-grid, .sign-grid tr { page-break-inside: avoid; }
</style>
</head>
<body class="document-form {{ ($document['type'] ?? '') === 'BAST' ? 'document-bast' : '' }}">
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
    
    // Company name from the asset's company or fallback. The first letterhead
    // line is emphasised (see .company-name); it used to be pinned to the first
    // configured entity for BAST, so a BAST for another company showed
    // Mahakarya in bold while its owner sat small underneath. The emphasised
    // entity is now always the one the document belongs to.
    $companyName = (string) ($document['company'] ?? '')
        ?: (string) config('documents.entities.0', 'PT. MAHAKARYA SUKSES INDONESIA');
    
    // Entities list - exclude the main company name to avoid duplication
    $entities = array_values(array_filter((array) config('documents.entities', []), function($e) use ($companyName) {
        return strcasecmp($e, $companyName) !== 0;
    }));

    $introByType = [
        'FAT' => 'Formulir ini digunakan untuk mencatat penyerahan aset Teknologi Informasi dan perpindahan tanggung jawab penggunaan aset secara resmi.',
        'BAST' => 'Berita acara ini mencatat pemeriksaan bersama dan serah terima aset Teknologi Informasi beserta kondisi serta kelengkapannya.',
        'REPAIR' => 'Formulir ini mencatat penyerahan perangkat kepada Tim IT untuk pemeriksaan dan perbaikan.',
        'DISPOSAL' => 'Berita acara ini mencatat persetujuan dan proses penghapusan aset dari register serta penghapusan data.',
        'JUALBELI' => 'Berita acara ini mencatat jual beli aset Teknologi Informasi antara PT penjual dan PT pembeli beserta kondisi dan nilainya.',
    ];
    $documentIntro = $introByType[$document['type'] ?? 'FAT'] ?? 'Formulir resmi untuk mencatat dan mengontrol aset Teknologi Informasi milik perusahaan.';
@endphp

<table class="letterhead">
    <tr>
        <td class="logo-cell">
            <img src="{{ $logoUri }}" alt="{{ $companyName }}">
        </td>
        <td class="entities">
            <div class="legal-group">
                <div class="entity-name company-name">{{ $companyName }}</div>
                @foreach($entities as $entity)
                    <div class="entity-name legal">{{ $entity }}</div>
                @endforeach
            </div>
        </td>
        <td class="doc-title">
            <div class="doc-title-content">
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
            </div>
        </td>
    </tr>
</table>

<div class="letterhead-rule" aria-hidden="true"></div>

<div class="intro">
    {{ $documentIntro }}
</div>

@yield('content')



<div class="footer">
    Dokumen ini dihasilkan otomatis oleh {{ config('app.name') }} pada {{ now()->translatedFormat('d M Y H:i') }} WIB.
</div>
</body>
</html>
