{{-- QR-only A4 print sheet.

     Deliberately not a web page with @media print: this is rendered by DomPDF
     into an already-sized A4 file, with only the QR symbols on it. No asset
     names, no label boxes, no browser print dialog to configure. --}}
@php
    $columns = 6;
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <style>
        @page { size: A4; margin: 10mm; }

        body {
            margin: 0;
            font-family: 'DejaVu Sans', sans-serif;
        }

        table.qr-sheet {
            width: 100%;
            border-collapse: collapse;
            table-layout: fixed;
        }

        table.qr-sheet tr {
            page-break-inside: avoid;
        }

        table.qr-sheet td {
            width: {{ round(100 / $columns, 4) }}%;
            height: 27mm;
            text-align: center;
            vertical-align: middle;
            page-break-inside: avoid;
        }

        img.qr-code {
            width: 25mm;
            height: 25mm;
        }
    </style>
</head>
<body>
    <table class="qr-sheet">
        @foreach(collect($codes)->chunk($columns) as $row)
            <tr>
                @foreach($row as $code)
                    <td><img class="qr-code" src="{{ $code['qrSrc'] }}" alt=""></td>
                @endforeach
                @if($row->count() < $columns)
                    @for($i = $row->count(); $i < $columns; $i++)
                        <td></td>
                    @endfor
                @endif
            </tr>
        @endforeach
    </table>
</body>
</html>
